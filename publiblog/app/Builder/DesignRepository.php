<?php

namespace App\Builder;

use App\Models\Blog;
use App\Models\Design;
use App\Models\DesignVersion;
use App\Services\SitePartials;
use App\Services\TemplateAssets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Guarda y publica los diseños, y sabe qué archivos hay que subir al servidor del cliente. */
class DesignRepository
{
    /** Cuántas publicaciones conservan su CSS en el servidor: las páginas aún sin regenerar siguen usando el suyo. */
    public const KEEP_CSS = 3;

    public const MEDIA_PATTERN = '/^[a-f0-9]{8}-[A-Za-z0-9._-]+\.(png|jpe?g|webp)$/i';

    public function __construct(private Sanitizer $sanitizer, private Renderer $renderer)
    {
    }

    public function find(Blog $blog): ?Design
    {
        return $blog->exists ? Design::where('blog_id', $blog->id)->first() : null;
    }

    /** Con lo que se generan las páginas. Sin nada publicado, el diseño de partida. */
    public function published(Blog $blog): array
    {
        return $this->sanitizer->normalize($this->find($blog)?->published ?? DefaultDesign::for($blog));
    }

    /** Lo que se está editando. */
    public function draft(Blog $blog): array
    {
        return $this->sanitizer->normalize($this->find($blog)?->draft ?? DefaultDesign::for($blog));
    }

    /**
     * @param  int  $lockVersion  versión que tenía el borrador al abrirlo
     *
     * @throws DesignConflict
     */
    public function saveDraft(Blog $blog, array $data, int $lockVersion): Design
    {
        $clean = $this->sanitizer->normalize($data);

        return DB::transaction(function () use ($blog, $clean, $lockVersion) {
            $design = Design::where('blog_id', $blog->id)->lockForUpdate()->first();

            if (($design?->lock_version ?? 0) !== $lockVersion) {
                throw new DesignConflict('El diseño se ha guardado desde otra pestaña o por otra persona. Recarga el editor.');
            }

            $design ??= new Design(['blog_id' => $blog->id]);
            $design->draft = $clean;
            $design->lock_version = $lockVersion + 1;
            $design->save();

            return $design;
        });
    }

    /** Publica el borrador guardado y hace que el blog use el constructor. No sube nada: eso lo hace la regeneración. */
    public function publish(Blog $blog, ?int $userId = null): Design
    {
        return DB::transaction(function () use ($blog, $userId) {
            $design = Design::where('blog_id', $blog->id)->lockForUpdate()->first()
                ?? Design::create(['blog_id' => $blog->id, 'draft' => $this->draft($blog)]);

            $design->published = $design->draft;
            $design->published_at = now();

            if ($blog->template !== Schema::TEMPLATE) {
                $design->previous_template = $blog->template;
                $blog->template = Schema::TEMPLATE;
            }

            $design->save();
            $design->versions()->create([
                'number' => (int) $design->versions()->max('number') + 1,
                'data' => $design->published,
                'user_id' => $userId,
            ]);

            $blog->pages_stale_at = now();
            $blog->save();

            return $design;
        });
    }

    /** El borrador pasa a ser el de una publicación anterior (no se publica solo). */
    public function restore(Blog $blog, int $number): Design
    {
        $design = $this->find($blog);
        $version = $design?->versions()->where('number', $number)->first();

        if (! $version) {
            throw new RuntimeException('Esa versión no existe.');
        }

        return $this->saveDraft($blog, $version->data, $design->lock_version);
    }

    /** Vuelve a la plantilla que tenía el blog antes del constructor. El diseño se conserva. */
    public function deactivate(Blog $blog): string
    {
        $template = $this->find($blog)?->previous_template ?: 'demoblog';

        if ($blog->ssi_enabled && ! SitePartials::templateSupports($template)) {
            throw new RuntimeException("La plantilla «{$template}» no admite la cabecera y el pie compartidos: desactiva SSI antes.");
        }

        $blog->template = $template;
        $blog->pages_stale_at = now();
        $blog->save();

        return $template;
    }

    /** Huella de lo publicado (para avisar de que las páginas llevan un diseño anterior). */
    public function publishedHash(Blog $blog): string
    {
        return sha1((string) json_encode($this->find($blog)?->published));
    }

    /** @return array<string,string> ruta relativa a /blog/ => contenido: el CSS de las últimas publicaciones y las imágenes subidas */
    public function files(Blog $blog): array
    {
        $designs = [$this->published($blog)];

        if ($design = $this->find($blog)) {
            $previous = DesignVersion::where('design_id', $design->id)->orderByDesc('number')->limit(self::KEEP_CSS)->get();

            foreach ($previous as $version) {
                $designs[] = $this->sanitizer->normalize($version->data);
            }
        }

        $files = [];

        foreach ($designs as $data) {
            $files[$this->renderer->cssFile($data)] = $this->renderer->css($data);
        }

        foreach ($this->media($blog) as $name) {
            $files[TemplateAssets::DIR.'/media/'.$name] = Storage::disk('blogs')->get($this->mediaPath($blog, $name));
        }

        return $files;
    }

    /** @return list<string> */
    public function media(Blog $blog): array
    {
        $names = array_map('basename', Storage::disk('blogs')->files("{$blog->id}/design"));

        return array_values(array_filter($names, fn ($n) => preg_match(self::MEDIA_PATTERN, $n) === 1));
    }

    public function mediaPath(Blog $blog, string $name): string
    {
        return "{$blog->id}/design/{$name}";
    }
}
