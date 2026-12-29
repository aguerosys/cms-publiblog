<?php

namespace App\Builder;

use App\Models\Article;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Media;
use App\Services\ArticleRenderer;
use App\Services\ArticleStorage;
use Carbon\CarbonImmutable;

/**
 * La vista previa del editor: la página entera generada con el borrador, usando un artículo y un listado reales
 * del blog (o de ejemplo si todavía no hay). Las imágenes que aún no están en la web se sirven desde el CMS.
 */
class Preview
{
    public function __construct(private ArticleRenderer $renderer, private ArticleStorage $storage)
    {
    }

    public function html(Blog $blog, array $design, string $page, string $active, ?string $publicId = null, ?string $categorySlug = null): string
    {
        $preview = clone $blog;
        $preview->template = Schema::TEMPLATE;
        $preview->ssi_enabled = false;

        $html = $this->renderer->withDesign(['design' => $design, 'edit' => true, 'active' => $active], fn () => $page === 'archive'
            ? $this->archive($preview, $categorySlug)
            : $this->renderer->render($preview, $this->article($blog, $publicId)));

        return $this->localImages($blog, $html);
    }

    /**
     * Una página del constructor tal como quedaría. Cabecera, pie y estilos son los del diseño que se pasa
     * (el publicado, o el borrador si el blog todavía no usa el constructor); el contenido, el de la página.
     *
     * @param  array{id?:string,title:string,slug:string,meta_title:?string,meta_description:?string,noindex:bool,sections:array}  $page
     */
    public function page(Blog $blog, array $design, array $page): string
    {
        $preview = clone $blog;
        $preview->template = Schema::TEMPLATE;
        $preview->ssi_enabled = false;

        $page['id'] = (string) ($page['id'] ?? '0');
        $page['slug'] = $page['slug'] !== '' ? $page['slug'] : 'pagina';

        $html = $this->renderer->withDesign(['design' => $design, 'edit' => true, 'active' => Schema::PAGE], fn () => $this->renderer->renderPage($preview, $page));

        return $this->localImages($blog, $html);
    }

    private function article(Blog $blog, ?string $publicId): array
    {
        $query = Article::where('blog_id', $blog->id)->whereNotNull('slug');
        $article = $publicId ? (clone $query)->where('public_id', $publicId)->first() : $query->latest('published_at')->first();
        $json = $article ? $this->storage->readJson($blog->id, $article->public_id) : null;

        if (! $json || trim((string) ($json['title'] ?? '')) === '') {
            return self::sampleArticle();
        }

        $json['categories'] = $json['categories'] ?? [];

        return $json;
    }

    private function archive(Blog $blog, ?string $categorySlug): string
    {
        $objects = Category::where('blog_id', $blog->id)->orderBy('name')->get()
            ->mapWithKeys(fn (Category $c) => [$c->slug => (object) [
                'name' => $c->name, 'slug' => $c->slug, 'description' => $c->description, 'url' => $c->url($blog),
            ]])->all();

        $category = $categorySlug ? ($objects[$categorySlug] ?? null) : null;
        $perPage = max(1, (int) $blog->posts_per_page);

        $articles = Article::where('blog_id', $blog->id)->whereNotNull('remote_path')->whereNotNull('live_summary')
            ->when($category, fn ($q) => $q->whereHas('liveCategories', fn ($c) => $c->where('slug', $category->slug)))
            ->latest('published_at')->limit($perPage)->get();

        $items = $articles->map(function (Article $a) use ($blog, $objects) {
            $a->setRelation('blog', $blog);

            return $this->renderer->summaryObject($blog, $a->url(), $a->live_summary, $objects);
        })->all();

        $menu = array_values($objects);

        if (! $items) {
            $items = $this->sampleItems($blog);
        }

        if (! $menu) {
            $menu = [(object) ['name' => 'Categoría de ejemplo', 'slug' => 'ejemplo', 'description' => '', 'url' => $blog->blogUrl().'/ejemplo/']];
        }

        // Tres páginas ficticias: así se puede dar estilo a la paginación aunque el blog tenga pocos artículos.
        return $this->renderer->renderIndex($blog, $items, 2, 3, $category, $menu);
    }

    public static function sampleArticle(): array
    {
        return [
            'public_id' => '000000',
            'title' => 'Título de ejemplo para ver cómo queda un artículo',
            'slug' => 'articulo-de-ejemplo',
            'categories' => [['slug' => 'ejemplo', 'name' => 'Categoría de ejemplo']],
            'excerpt' => 'Un extracto de ejemplo.',
            'author' => ['name' => 'Autora de ejemplo'],
            'published_at' => '2026-01-15T10:00:00+00:00',
            'body_html' => '<p>Este es el primer párrafo del artículo de ejemplo, con <strong>texto destacado</strong> y <a href="#">un enlace</a>.</p>'
                .'<h2>Primer apartado</h2><p>Texto del primer apartado. Sirve para ver el interlineado y el ancho de lectura.</p>'
                .'<ul><li>Primer elemento de la lista</li><li>Segundo elemento</li></ul>'
                .'<h2>Segundo apartado</h2><blockquote><p>Una cita dentro del artículo.</p></blockquote><h3>Un subapartado</h3><p>Más texto.</p>',
        ];
    }

    /** @return list<object> */
    private function sampleItems(Blog $blog): array
    {
        return array_map(fn (int $i) => (object) [
            'title' => "Artículo de ejemplo {$i}",
            'url' => $blog->blogUrl().'/articulo-de-ejemplo/',
            'excerpt' => 'Un extracto de ejemplo para ver cómo queda la tarjeta en el listado.',
            'published_at' => CarbonImmutable::parse('2026-01-1'.$i)->locale($blog->locale ?: 'es'),
            'featured_image' => null,
            'category' => (object) ['name' => 'Categoría', 'slug' => 'ejemplo', 'url' => $blog->blogUrl().'/ejemplo/'],
            'categories' => [],
            'reading_minutes' => 3,
        ], range(1, 6));
    }

    private function localImages(Blog $blog, string $html): string
    {
        $prefix = preg_quote(trim((string) config('publiblog.public_prefix'), '/'), '#');

        $html = (string) preg_replace_callback(
            '#(?<=")/'.$prefix.'/_assets/media/([A-Za-z0-9._-]+)(?=")#',
            fn (array $m) => route('design.media', [$blog, $m[1]]),
            $html,
        );

        if (! preg_match_all('#(?<=src=")/'.$prefix.'/(img/[^"?]+)(?=")#', $html, $found)) {
            return $html;
        }

        $media = Media::where('blog_id', $blog->id)->whereIn('remote_path', $found[1])->get()->keyBy('remote_path');

        return (string) preg_replace_callback(
            '#(?<=src=")/'.$prefix.'/(img/[^"?]+)(?=")#',
            fn (array $m) => isset($media[$m[1]]) ? route('media.show', [$blog, $media[$m[1]]]) : $m[0],
            $html,
        );
    }
}
