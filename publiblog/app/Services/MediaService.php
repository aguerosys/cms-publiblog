<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Blog;
use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Imágenes: subida, validación por contenido, recodificación con GD (elimina EXIF y
 * cualquier carga escondida), reducción de tamaño y conversión entre las rutas de
 * vista previa del CMS y las rutas públicas definitivas.
 */
class MediaService
{
    /**
     * Ruta de una imagen dentro de /blog/: img/{año}/{artículo}-{hash8}/{nombre original}. La carpeta permite
     * conservar el nombre sin que dos «imagen.jpg» se pisen. Las anteriores van sin carpeta:
     * img/{año}/{artículo}-{n}-{hash8}.{ext}. Esta expresión admite las dos.
     */
    public const PATH_PATTERN = 'img/\d{4}/(?:\d{6,}-[0-9a-f]{8}/)?[A-Za-z0-9._-]+';

    private const MAX_PIXELS = 60_000_000;

    private const MAX_NAME_LENGTH = 150;

    /**
     * Comprueba que es una imagen admitida y la devuelve recodificada (sin EXIF ni cargas ocultas) y reducida.
     *
     * @return array{0:string,1:string,2:int,3:int} binario, extensión, ancho, alto
     */
    public function reencode(UploadedFile $file): array
    {
        $cfg = config('publiblog.images');

        if (! $file->isValid()) {
            throw new InvalidArgumentException('La imagen no se pudo subir.');
        }

        if ($file->getSize() > self::maxUploadBytes()) {
            throw new InvalidArgumentException('La imagen supera el tamaño máximo permitido ('.self::humanBytes(self::maxUploadBytes()).').');
        }

        $bytes = (string) @file_get_contents($file->getRealPath());
        $mime = $this->detectMime($bytes);

        if (! in_array($mime, $cfg['mimes'], true)) {
            throw new InvalidArgumentException('Solo se admiten imágenes JPEG, PNG y WebP.');
        }

        $info = @getimagesizefromstring($bytes);

        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('La imagen no es válida o es demasiado grande.');
        }

        if ($mime === 'image/webp' && ! function_exists('imagewebp')) {
            throw new InvalidArgumentException('Este servidor no soporta WebP.');
        }

        return $this->recode($bytes, $mime, $cfg);
    }

    /** @param  string|null  $originalName  nombre que traía el archivo, si no es el del propio $file */
    public function store(Blog $blog, Article $article, UploadedFile $file, ?string $originalName = null): Media
    {
        [$binary, $ext, $width, $height] = $this->reencode($file);

        $sha = hash('sha256', $binary);
        $name = self::fileName($originalName ?? $file->getClientOriginalName(), $ext);
        $path = now()->format('Y').'/'.$article->public_id.'-'.substr($sha, 0, 8).'/'.$name;

        $local = "{$blog->id}/media/{$path}";
        Storage::disk('blogs')->put($local, $binary);

        // El mismo archivo otra vez en el mismo artículo (p. ej. portada y cuerpo): es la misma imagen.
        if ($existing = Media::where('blog_id', $blog->id)->where('remote_path', "img/{$path}")->first()) {
            $existing->forceFill(['created_at' => now()])->save(); // se acaba de subir: la limpieza vuelve a contar la gracia

            return $existing;
        }

        return Media::create([
            'blog_id' => $blog->id,
            'article_id' => $article->id,
            'local_path' => $local,
            'remote_path' => "img/{$path}",
            'mime' => $ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg'),
            'sha256' => $sha,
            'width' => $width,
            'height' => $height,
            'bytes' => strlen($binary),
        ]);
    }

    /**
     * El nombre original, cambiando solo lo que una URL o el servidor no admiten: espacios y símbolos pasan a
     * guion, las letras acentuadas pierden el acento y una doble extensión ejecutable («foto.php.jpg») deja de
     * serlo. La extensión se conserva salvo que no corresponda al contenido real.
     *
     * @param  string  $ext  extensión que corresponde al contenido: jpg, png o webp
     */
    public static function fileName(string $original, string $ext): string
    {
        $name = Str::ascii(basename(str_replace('\\', '/', $original)));
        $dot = strrpos($name, '.');
        $base = $dot === false ? $name : substr($name, 0, $dot);
        $given = $dot === false ? '' : substr($name, $dot + 1);

        if (in_array(strtolower($given), $ext === 'jpg' ? ['jpg', 'jpeg'] : [$ext], true)) {
            $ext = $given;
        } elseif (! in_array(strtolower($given), ['', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'tif', 'tiff', 'avif', 'heic'], true)) {
            $base = $name; // lo que seguía al punto no era una extensión de imagen: es parte del nombre
        }

        $base = preg_replace(['/^[^A-Za-z0-9_-]+|[^A-Za-z0-9_-]+$/', '/[^A-Za-z0-9._-]+/'], ['', '-'], $base) ?? '';
        $base = preg_replace('/\.(?=(?:php\d?|phtml|phar|pht|shtml?|x?html?|m?js|cgi|pl|py|sh|aspx?|jsp|svg)(?![A-Za-z0-9]))/i', '-', $base) ?? '';
        $base = rtrim(substr($base, 0, self::MAX_NAME_LENGTH), '.');

        return ($base !== '' ? $base : 'imagen').'.'.$ext;
    }

    /** Tipo real por el contenido, nunca por la extensión ni por el tipo que declara el navegador. */
    private function detectMime(string $bytes): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string) finfo_buffer($finfo, $bytes);
        finfo_close($finfo);

        return $mime;
    }

    /** @return array{0:string,1:string,2:int,3:int} binario, extensión, ancho, alto */
    private function recode(string $bytes, string $mime, array $cfg): array
    {
        $this->raiseMemory();

        $image = @imagecreatefromstring($bytes);

        if (! $image) {
            throw new InvalidArgumentException('La imagen no se pudo procesar.');
        }

        if ($mime === 'image/jpeg') {
            $image = $this->applyExifOrientation($image, $bytes);
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $max = $cfg['max_side'];

        if (max($w, $h) > $max) {
            $ratio = $max / max($w, $h);
            $scaled = imagescale($image, max(1, (int) round($w * $ratio)), max(1, (int) round($h * $ratio)), IMG_BICUBIC);

            if ($scaled) {
                $image = $scaled;
                $w = imagesx($image);
                $h = imagesy($image);
            }
        }

        ob_start();

        if ($mime === 'image/png') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagepng($image, null, 9);
            $ext = 'png';
        } elseif ($mime === 'image/webp') {
            imagepalettetotruecolor($image);
            imagewebp($image, null, $cfg['quality']);
            $ext = 'webp';
        } else {
            imageinterlace($image, true);
            imagejpeg($image, null, $cfg['quality']);
            $ext = 'jpg';
        }

        $binary = (string) ob_get_clean();

        return [$binary, $ext, $w, $h];
    }

    private function applyExifOrientation(\GdImage $image, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle !== 0 && ($rotated = imagerotate($image, $angle, 0))) {
            return $rotated;
        }

        return $image;
    }

    private function raiseMemory(): void
    {
        $limit = ini_get('memory_limit');

        if ($limit !== '-1' && $this->bytes($limit) < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }
    }

    /** Tamaño máximo de subida efectivo: el menor entre la configuración y los límites de PHP del hosting. */
    public static function maxUploadBytes(): int
    {
        $limits = [(int) config('publiblog.images.max_upload_kb') * 1024];

        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = self::iniBytes((string) ini_get($key));

            if ($bytes > 0) {
                $limits[] = $bytes;
            }
        }

        return min($limits);
    }

    public static function iniBytes(string $value): int
    {
        $n = (int) $value;

        return match (strtolower(substr(trim($value), -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    public static function humanBytes(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024).' KB';
    }

    private function bytes(string $value): int
    {
        $n = (int) $value;

        return match (strtolower(substr(trim($value), -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /**
     * Vista previa → ruta pública: sustituye src="/blogs/1/media/5" por /blog/img/2026/…
     * y añade width y height para evitar saltos de maquetación.
     */
    public function toPublic(string $html, Blog $blog): string
    {
        return preg_replace_callback('#<img\b[^>]*>#i', function (array $m) use ($blog) {
            $tag = $m[0];

            if (! preg_match('#\ssrc=(["\'])(.*?)\1#i', $tag, $src)
                || ! preg_match('#^/blogs/(\d+)/media/(\d+)$#', $src[2], $ids)
                || (int) $ids[1] !== $blog->id) {
                return $tag;
            }

            $media = Media::where('blog_id', $blog->id)->find((int) $ids[2]);

            if (! $media) {
                return '';
            }

            $tag = preg_replace('#\s(?:src|width|height)=(["\']).*?\1#i', '', $tag);

            return preg_replace(
                '#\s*/?>$#',
                sprintf(' src="%s" width="%d" height="%d">', e($media->publicPath()), $media->width, $media->height),
                $tag
            );
        }, $html) ?? $html;
    }

    /** Ruta pública → vista previa protegida, para cargar el cuerpo en el editor. */
    public function toEditor(string $html, Blog $blog): string
    {
        $paths = $this->publicPathsIn($html);

        if ($paths === []) {
            return $html;
        }

        $prefix = '/'.config('publiblog.public_prefix').'/';
        $media = Media::where('blog_id', $blog->id)
            ->whereIn('remote_path', array_map(fn ($p) => substr($p, strlen($prefix)), $paths))
            ->get()
            ->keyBy(fn (Media $m) => $m->publicPath());

        return preg_replace_callback(
            $this->publicPathRegex(),
            fn (array $m) => isset($media[$m[0]]) ? $media[$m[0]]->previewUrl() : $m[0],
            $html
        ) ?? $html;
    }

    /**
     * Rutas remotas (img/2026/archivo.jpg) que usa un artículo: cuerpo + destacada.
     *
     * @return list<string>
     */
    public function referencedPaths(array $article): array
    {
        $prefix = '/'.config('publiblog.public_prefix').'/';
        $remote = array_map(fn ($p) => substr($p, strlen($prefix)), $this->publicPathsIn($article['body_html'] ?? ''));

        if (! empty($article['featured_image']['file'])) {
            $remote[] = $article['featured_image']['file'];
        }

        return array_values(array_unique($remote));
    }

    /** Imágenes del blog que el artículo usa (cuerpo + destacada). */
    public function usedMedia(Blog $blog, array $article): Collection
    {
        $remote = $this->referencedPaths($article);

        if ($remote === []) {
            return collect();
        }

        return Media::where('blog_id', $blog->id)->whereIn('remote_path', array_unique($remote))->get();
    }

    /** @return list<string> */
    private function publicPathsIn(string $html): array
    {
        preg_match_all($this->publicPathRegex(), $html, $m);

        return array_values(array_unique($m[0]));
    }

    private function publicPathRegex(): string
    {
        return '#/'.preg_quote(config('publiblog.public_prefix'), '#').'/'.self::PATH_PATTERN.'#';
    }
}
