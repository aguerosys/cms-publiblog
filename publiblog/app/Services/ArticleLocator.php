<?php

namespace App\Services;

use App\Models\Blog;

/**
 * Dónde vive un artículo en el servidor del cliente y qué URL tiene. Depende del formato de URL del blog:
 *
 *   con categoría   archivo {categoria-principal}/{slug}.html   URL /blog/{categoria-principal}/{slug}/
 *   sin categoría   archivo {slug}.html                         URL /blog/{slug}/
 *
 * El archivo se guarda en articles.remote_path. La URL va sin extensión y termina en «/» (la sirve una única
 * regla del .htaccess; sin la barra, redirige con un 301). La «ruta pública» (publicPath, redirecciones) es la
 * misma dirección sin las barras de los extremos. Junto a cada .html va su versión en Markdown (`slug.md`),
 * que es un archivo más: el servidor lo sirve tal cual.
 *
 * Los artículos anteriores a las categorías están en la raíz como `000123-slug.html` y su URL es
 * `/blog/slug/`; siguen funcionando hasta que se republican (ver HtaccessManager).
 */
class ArticleLocator
{
    /** Ruta pública válida: segmentos a-z0-9 con guiones, separados por «/». Nunca texto libre en el .htaccess. */
    public const PATH_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*(?:\/[a-z0-9]+(?:-[a-z0-9]+)*)*$/';

    /** Máximo de URLs antiguas que se recuerdan por artículo. */
    public const MAX_REDIRECTS = 50;

    public static function file(string $categorySlug, string $slug): string
    {
        return "{$categorySlug}/{$slug}.html";
    }

    /** Dirección completa de un artículo a partir de su ruta pública: siempre termina en «/». */
    public static function url(Blog $blog, string $path): string
    {
        $path = trim($path, '/');

        return $blog->blogUrl().'/'.($path !== '' ? $path.'/' : '');
    }

    /** Versión en Markdown de un artículo: el mismo archivo con extensión .md, junto al .html (`cocina/mi-articulo.md`). */
    public static function markdownFile(string $file): string
    {
        return preg_replace('/\.html$/', '.md', $file);
    }

    /** Dirección pública del .md de un archivo ya conocido: https://dominio.com/blog/cocina/mi-articulo.md */
    public static function markdownUrl(Blog $blog, string $file): string
    {
        return $blog->blogUrl().'/'.self::markdownFile($file);
    }

    /**
     * Archivo que le corresponde según su JSON y el formato del blog (categoría principal = la primera), o null
     * si falta el slug o, con la categoría en la URL, si el JSON no tiene categorías.
     */
    public static function fileFromJson(array $json, Blog $blog): ?string
    {
        $slug = $json['slug'] ?? null;

        if (! is_string($slug) || $slug === '') {
            return null;
        }

        if ($blog->usesFlatUrls()) {
            return "{$slug}.html";
        }

        $category = $json['categories'][0]['slug'] ?? null;

        return is_string($category) && $category !== '' ? self::file($category, $slug) : null;
    }

    /**
     * ¿Es un archivo del formato anterior a las categorías (en la raíz, `000123-slug.html`)? Con `$slug`, un
     * artículo sin categoría en la URL cuyo slug empieza por seis cifras no se confunde con uno antiguo.
     */
    public static function isLegacy(string $file, ?string $slug = null): bool
    {
        return $file !== $slug.'.html' && preg_match('/^\d{6}-[a-z0-9-]+\.html$/', $file) === 1;
    }

    /** Ruta pública (relativa a /blog/) de un archivo ya publicado. */
    public static function publicPath(string $file, ?string $slug = null): string
    {
        $name = preg_replace('/\.html$/', '', $file);

        if (self::isLegacy($file, $slug)) {
            return preg_replace('/^\d{6}-/', '', $name);
        }

        return $name;
    }

    public static function isValidPath(string $path): bool
    {
        return preg_match(self::PATH_PATTERN, $path) === 1;
    }

    /**
     * Ruta antigua (relativa a /blog/) de una URL de la web anterior, si se puede redirigir desde este
     * /blog/.htaccess: mismo dominio y dentro del prefijo del blog. Si no, null.
     */
    public static function redirectSource(Blog $blog, string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (! $parts || empty($parts['host']) || empty($parts['path'])) {
            return null;
        }

        $strip = fn (string $host) => preg_replace('/^www\./', '', strtolower($host));
        $own = parse_url((string) $blog->base_url, PHP_URL_HOST);

        if (! $own || $strip($parts['host']) !== $strip($own)) {
            return null;
        }

        $prefix = trim((string) config('publiblog.public_prefix'), '/');
        $path = trim(rawurldecode($parts['path']), '/');

        if (! str_starts_with($path, $prefix.'/')) {
            return null;
        }

        $rest = substr($path, strlen($prefix) + 1);

        return self::isValidPath($rest) ? $rest : null;
    }
}
