<?php

namespace App\Services;

use App\Builder\DesignRepository;
use App\Builder\Schema;
use App\Models\Article;
use App\Models\Blog;
use App\Models\Category;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Convierte el JSON del artículo (contrato v1) en el HTML estático final usando la
 * plantilla Blade del blog. Las plantillas solo ven los campos del contrato:
 * article, seo y blog.
 */
class ArticleRenderer
{
    public const COMMENT = '<!-- Generado por Publiblog. No editar a mano: los cambios se pierden en la siguiente publicación. -->';

    /** Velocidad de lectura para el «tiempo de lectura» (palabras por minuto). */
    public const WORDS_PER_MINUTE = 200;

    /** @var array<int,array<string,string>> blog_id => [slug => nombre] */
    private array $names = [];

    /** @var array<int,array> blog_id => diseño publicado del constructor */
    private array $designs = [];

    /** Diseño que sustituye al publicado mientras dura withDesign() (vista previa y validación). */
    private ?array $override = null;

    public function __construct(private HtmlSanitizer $sanitizer)
    {
    }

    public function render(Blog $blog, array $json): string
    {
        $view = $this->viewName($blog, 'article');
        $data = $this->data($blog, $json);

        $html = view($view, $data + [
            '__pb' => $this->context($blog),
            '__ld' => app(StructuredData::class)->article($blog, $data['article'], $data['seo']),
        ])->render();

        return $this->withGeneratedComment($this->withMarkdownAlternate($html, $blog, $json));
    }

    /**
     * Una página del constructor (/blog/{slug}/). `$page` es el borrador o lo publicado: { id, title, slug,
     * meta_title, meta_description, noindex, sections }. Solo existe con la plantilla del constructor.
     */
    public function renderPage(Blog $blog, array $page): string
    {
        $view = $this->viewName($blog, 'page');
        $data = $this->pageData($blog, $page);

        // Los bloques de la página viajan en el contexto: es lo que el constructor pinta en lugar de una plantilla del diseño.
        $context = $this->context($blog);
        $context->pageSections = $page['sections'] ?? [];

        $html = view($view, $data + [
            '__pb' => $context,
            '__ld' => app(StructuredData::class)->page($blog, $data['page'], $data['seo']),
        ])->render();

        return $this->withGeneratedComment($html);
    }

    /** @return array{page: object, seo: object, blog: object} */
    public function pageData(Blog $blog, array $page): array
    {
        $title = trim((string) ($page['title'] ?? ''));
        $url = ArticleLocator::url($blog, (string) ($page['slug'] ?? ''));
        $description = trim((string) ($page['meta_description'] ?? ''));

        // Sin descripción propia, el principio del texto de la página.
        if ($description === '') {
            $text = '';

            foreach (app(\App\Builder\Sanitizer::class)->sectionWidgets($page['sections'] ?? []) as $widget) {
                if ($widget['type'] === 'text') {
                    $text .= ' '.preg_replace('#</(?:p|h[1-6]|li|blockquote)>|<br\b[^>]*>#i', '$0 ', $widget['settings']['html']);
                }
            }

            $description = Str::limit(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 155, '…');
        }

        return [
            'page' => (object) [
                'id' => (string) ($page['id'] ?? ''),
                'title' => $title,
                'slug' => (string) ($page['slug'] ?? ''),
                'url' => $url,
                'noindex' => (bool) ($page['noindex'] ?? false),
            ],
            'seo' => (object) [
                'meta_title' => trim((string) ($page['meta_title'] ?? '')) ?: $title,
                'meta_description' => $description,
                'canonical' => $url,
            ],
            'blog' => $this->blogData($blog),
        ];
    }

    /**
     * Enlaza la versión en Markdown desde el <head>: <link rel="alternate" type="text/markdown">. Lo añade el CMS,
     * no la plantilla, para que ninguna plantilla (propia o futura) tenga que acordarse de ello.
     */
    private function withMarkdownAlternate(string $html, Blog $blog, array $json): string
    {
        $file = ArticleLocator::fileFromJson($json, $blog);

        if ($file === null || stripos($html, '</head>') === false || str_contains($html, 'type="text/markdown"')) {
            return $html;
        }

        $tag = '<link rel="alternate" type="text/markdown" href="'.e(ArticleLocator::markdownUrl($blog, $file)).'">';

        return preg_replace_callback('#</head>#i', fn () => $tag."\n</head>", $html, 1) ?? $html;
    }

    /**
     * Lo que el listado necesita de un artículo publicado, en un formato que se guarda en
     * `articles.live_summary`: así construir el listado no obliga a abrir cada JSON.
     *
     * @return array{title:string,excerpt:string,published_at:string,featured_image:?array,categories:list<string>,reading_minutes:int}
     */
    public function summaryData(Blog $blog, array $json): array
    {
        $a = $this->data($blog, $json)['article'];

        return [
            'title' => $a->title,
            'excerpt' => $a->excerpt,
            'published_at' => $a->published_at->toIso8601String(),
            'featured_image' => $a->featured_image ? (array) $a->featured_image : null,
            'categories' => array_map(fn ($c) => $c->slug, $a->categories),
            'reading_minutes' => $a->reading_minutes,
        ];
    }

    /**
     * Elemento del listado (contrato de `index`): title, url, excerpt, published_at, featured_image,
     * category (la principal) y categories.
     *
     * @param  array<string,object>  $categoryMap  slug => objeto categoría (name, slug, url) de este blog
     */
    public function summaryObject(Blog $blog, string $url, array $summary, array $categoryMap): object
    {
        $tz = $blog->timezone ?: 'UTC';
        $locale = $blog->locale ?: 'es';

        $categories = [];

        foreach ($summary['categories'] ?? [] as $slug) {
            if (isset($categoryMap[$slug])) {
                $categories[] = $categoryMap[$slug];
            }
        }

        return (object) [
            'title' => (string) ($summary['title'] ?? ''),
            'url' => $url,
            'excerpt' => (string) ($summary['excerpt'] ?? ''),
            'published_at' => CarbonImmutable::parse($summary['published_at'])->setTimezone($tz)->locale($locale),
            'featured_image' => ! empty($summary['featured_image']) ? (object) $summary['featured_image'] : null,
            'category' => $categories[0] ?? null,
            'categories' => $categories,
            // Los artículos publicados antes de que existiera el dato no lo tienen hasta que se regeneran: la plantilla lo comprueba.
            'reading_minutes' => isset($summary['reading_minutes']) ? (int) $summary['reading_minutes'] : null,
        ];
    }

    /** slug => nombre actual de las categorías del blog (si el blog aún no existe en la base de datos, vacío). */
    public function categoryNames(Blog $blog): array
    {
        if (! $blog->exists) {
            return [];
        }

        return $this->names[$blog->id] ??= Category::withoutGlobalScopes()
            ->where('blog_id', $blog->id)->pluck('name', 'slug')->all();
    }

    public function forgetCategoryNames(): void
    {
        $this->names = [];
        $this->designs = [];
    }

    /**
     * Genera con otro diseño del constructor sin publicarlo.
     *
     * @param  array{design:array, edit?:bool, mask?:bool, active?:string}  $options
     */
    public function withDesign(array $options, Closure $callback): mixed
    {
        $previous = $this->override;
        $this->override = $options;

        try {
            return $callback();
        } finally {
            $this->override = $previous;
        }
    }

    /**
     * Página del listado /blog/ o, con $category, de /blog/{categoria}/. $pagination: current, total,
     * prev_url, next_url. $categories es el menú de categorías con artículos (name, slug, url, count).
     *
     * @param  list<object>  $articles
     * @param  list<object>  $categories
     */
    public function renderIndex(Blog $blog, array $articles, int $page, int $total, ?object $category = null, array $categories = []): string
    {
        $view = $this->viewName($blog, 'index');
        $base = $category ? $blog->blogUrl().'/'.$category->slug : $blog->blogUrl();
        $locale = $blog->locale ?: 'es';

        $pageUrl = fn (int $n) => $n === 1 ? $base.'/' : $base.'/pagina/'.$n.'/';
        $title = ($category ? "{$category->name} · {$blog->name}" : $blog->name).($page > 1 ? " · Página {$page}" : '');

        $description = $category
            ? (trim((string) ($category->description ?? '')) ?: "Artículos de {$category->name} en {$blog->name}")
            : "Artículos de {$blog->name}";

        $seo = (object) [
            'meta_title' => $title,
            'meta_description' => Str::limit($description, 155, '…').($page > 1 ? " Página {$page}." : ''),
            'canonical' => $pageUrl($page),
        ];

        $html = view($view, [
            '__pb' => $this->context($blog),
            '__ld' => app(StructuredData::class)->index($blog, $articles, $category, $seo),
            'articles' => $articles,
            'category' => $category,
            'categories' => $categories,
            'pagination' => (object) [
                'current' => $page,
                'total' => $total,
                'prev_url' => $page > 1 ? $pageUrl($page - 1) : null,
                'next_url' => $page < $total ? $pageUrl($page + 1) : null,
                'pages' => $this->pageWindow($page, $total, $pageUrl),
            ],
            'seo' => $seo,
            'blog' => $this->blogData($blog),
        ])->render();

        return $this->withGeneratedComment($html);
    }

    /**
     * Números de página para pintar «1 … 4 5 [6] 7 8 … 20»: la primera, la última y dos a cada lado de la actual.
     * Cada elemento: gap (true = «…»), number, url y current. Un listado de una sola página devuelve solo la 1.
     *
     * @param  callable(int):string  $pageUrl
     * @return list<object>
     */
    public function pageWindow(int $current, int $total, callable $pageUrl): array
    {
        $numbers = array_unique(array_merge([1, $total], range(max(1, $current - 2), min($total, $current + 2))));
        sort($numbers);

        $pages = [];
        $previous = 0;

        foreach ($numbers as $n) {
            if ($previous && $n > $previous + 1) {
                $pages[] = (object) ['gap' => true, 'number' => null, 'url' => null, 'current' => false];
            }

            $pages[] = (object) ['gap' => false, 'number' => $n, 'url' => $pageUrl($n), 'current' => $n === $current];
            $previous = $n;
        }

        return $pages;
    }

    public function hash(string $html): string
    {
        return hash('sha256', $html);
    }

    public function viewName(Blog $blog, string $name): string
    {
        if (! preg_match('/^[a-z0-9_-]+$/', (string) $blog->template)) {
            throw new RuntimeException("Plantilla no válida: {$blog->template}");
        }

        $view = "blogs.{$blog->template}.{$name}";

        if (! view()->exists($view)) {
            throw new RuntimeException("No existe la plantilla {$view}");
        }

        return $view;
    }

    /** @return array{article: object, seo: object, blog: object} */
    public function data(Blog $blog, array $json): array
    {
        $tz = $blog->timezone ?: 'UTC';
        $locale = $blog->locale ?: 'es';

        $slug = (string) ($json['slug'] ?? '');

        // Categorías del artículo: la primera es la principal y, si el blog la lleva en la URL, la forma. Un JSON
        // anterior a las categorías no tiene ninguna y conserva su URL /blog/slug.
        $names = $this->categoryNames($blog);
        $categories = [];
        $hidden = $blog->hiddenCategorySlug(); // la que es el propio blog no se muestra

        foreach ($json['categories'] ?? [] as $c) {
            if (! empty($c['slug']) && $c['slug'] !== $hidden) {
                $categories[] = (object) [
                    'name' => (string) ($names[$c['slug']] ?? $c['name'] ?? $c['slug']),
                    'slug' => (string) $c['slug'],
                    'url' => $blog->blogUrl().'/'.$c['slug'].'/',
                ];
            }
        }

        $primary = $categories[0] ?? null;
        $url = ArticleLocator::url($blog, ($primary && ! $blog->usesFlatUrls() ? $primary->slug.'/' : '').$slug);
        $body = $this->currentLinks($blog, $this->sanitizer->sanitize($json['body_html'] ?? '', $blog));
        [$body, $toc] = app(TableOfContents::class)->apply($body); // ids en <h2>/<h3> e índice de los <h2>
        // Un espacio tras cada bloque antes de quitar las etiquetas: si no, el extracto pega «frase.Título».
        $spaced = preg_replace('#</(?:p|h[1-6]|li|blockquote|tr|td|th|figcaption|div)>|<br\b[^>]*>#i', '$0 ', $body);
        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        $excerpt = trim((string) ($json['excerpt'] ?? '')) !== '' ? trim($json['excerpt']) : Str::limit($plain, 160, '…');

        $words = (int) preg_match_all('/[\p{L}\p{N}]+(?:[\'’-][\p{L}\p{N}]+)*/u', $plain);
        $readingMinutes = max(1, (int) ceil($words / self::WORDS_PER_MINUTE));

        $published = CarbonImmutable::parse($json['published_at'] ?? now())->setTimezone($tz)->locale($locale);
        $updated = CarbonImmutable::parse($json['updated_at'] ?? $json['published_at'] ?? now())->setTimezone($tz)->locale($locale);

        $featured = null;
        if (! empty($json['featured_image']['file'])) {
            $f = $json['featured_image'];
            $featured = (object) [
                'url' => '/'.config('publiblog.public_prefix').'/'.ltrim($f['file'], '/'),
                'alt' => (string) ($f['alt'] ?? ''),
                'width' => $f['width'] ?? null,
                'height' => $f['height'] ?? null,
            ];
        }

        $author = trim((string) ($json['author']['name'] ?? '')) !== ''
            ? (object) ['name' => trim($json['author']['name'])]
            : null;

        $seo = $json['seo'] ?? [];
        $title = (string) ($json['title'] ?? '');

        return [
            'article' => (object) [
                'public_id' => (string) ($json['public_id'] ?? ''),
                'title' => $title,
                'slug' => $slug,
                'url' => $url,
                'excerpt' => $excerpt,
                'published_at' => $published,
                'updated_at' => $updated,
                'author' => $author,
                'featured_image' => $featured,
                'category' => $primary,
                'categories' => $categories,
                'reading_minutes' => $readingMinutes,
                'word_count' => $words,
                'toc' => $toc,
                'body_html' => $body,
            ],
            'seo' => (object) [
                'meta_title' => trim((string) ($seo['meta_title'] ?? '')) ?: $title,
                'meta_description' => trim((string) ($seo['meta_description'] ?? '')) ?: Str::limit($excerpt, 155, '…'),
                // Siempre la dirección actual: la guardada en el JSON puede ser de antes de cambiar el formato de URL.
                'canonical' => $url,
            ],
            'blog' => $this->blogData($blog),
        ];
    }

    /**
     * Los enlaces del cuerpo a otros artículos del blog salen apuntando directamente a su dirección, sin pasar por
     * una redirección: con la barra final y, si la URL no lleva la categoría, sin el /{categoria} del formato
     * anterior. El contenido guardado no se toca. Solo se cambian los que son de verdad un artículo del blog (y,
     * con dos tramos, de una categoría suya).
     */
    private function currentLinks(Blog $blog, string $html): string
    {
        if (! $blog->exists) {
            return $html;
        }

        $prefix = '/'.trim((string) config('publiblog.public_prefix'), '/');
        $pattern = '#(\shref="(?:'.preg_quote($blog->blogUrl(), '#').'|'.preg_quote($prefix, '#').'))/(?:([a-z0-9-]+)/)?([a-z0-9-]+)/?(?=["?\#])#';

        if (! preg_match_all($pattern, $html, $links)) {
            return $html;
        }

        $categories = $this->categoryNames($blog);
        $articles = Article::where('blog_id', $blog->id)->whereIn('slug', array_unique($links[3]))->pluck('slug')->flip();

        return preg_replace_callback($pattern, function (array $m) use ($blog, $categories, $articles) {
            [$link, $start, $category, $slug] = $m;

            if (! $articles->has($slug) || ($category !== '' && ! isset($categories[$category]))) {
                return $link;
            }

            return $start.'/'.($category !== '' && ! $blog->usesFlatUrls() ? $category.'/' : '').$slug.'/';
        }, $html) ?? $html;
    }

    /** Los datos del blog que ve la plantilla (contrato: name, domain, base_url, locale). */
    public function blogData(Blog $blog): object
    {
        return (object) [
            'name' => $blog->name,
            'domain' => $blog->domain,
            'base_url' => rtrim($blog->base_url, '/'),
            'locale' => $blog->locale ?: 'es',
        ];
    }

    /**
     * Para las directivas de las plantillas: qué plantilla es, si el blog comparte cabecera y pie por SSI y,
     * con el constructor, el diseño con el que se pinta.
     */
    public function context(Blog $blog): object
    {
        $context = ['template' => (string) $blog->template, 'ssi' => (bool) $blog->ssi_enabled];

        if ($blog->template === Schema::TEMPLATE) {
            $context += $this->override
                ?? ['design' => $this->designs[(int) $blog->id] ??= app(DesignRepository::class)->published($blog)];
        }

        return (object) $context;
    }

    private function withGeneratedComment(string $html): string
    {
        if (preg_match('/^\s*<!doctype[^>]*>/i', $html, $m)) {
            return $m[0]."\n".self::COMMENT.substr($html, strlen($m[0]));
        }

        return self::COMMENT."\n".$html;
    }
}
