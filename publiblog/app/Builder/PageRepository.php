<?php

namespace App\Builder;

use App\Models\Article;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Page;
use App\Services\SlugService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Guarda las páginas del constructor y las deja listas para publicar. No sube nada: eso lo hace PagePublisher.
 *
 * Una página es { v, sections } más sus datos (título, dirección, SEO). Para el editor viaja con la forma de un
 * diseño — { theme: {}, templates: { page: { sections } }, meta: {…} } — así reutiliza todo su estado (deshacer,
 * cambios sin guardar, guardado con control de versión).
 */
class PageRepository
{
    /** Largo máximo de la dirección de una página. */
    public const SLUG_MAX = 80;

    /** Direcciones que el servidor usa para otra cosa dentro de /blog/ (además de las reservadas de la configuración). */
    private const RESERVED = ['category', 'page', 'llms', 'robots', 'feed'];

    public const KEEP_VERSIONS = 30;

    public function __construct(private Sanitizer $sanitizer, private SlugService $slugs)
    {
    }

    /** @return array{title:string,slug:string,meta_title:string,meta_description:string,noindex:bool} */
    public function meta(Page $page): array
    {
        return [
            'title' => (string) $page->title,
            'slug' => (string) $page->slug,
            'meta_title' => (string) $page->meta_title,
            'meta_description' => (string) $page->meta_description,
            'noindex' => (bool) $page->noindex,
        ];
    }

    /** La página tal como la edita el constructor. */
    public function forEditor(Page $page): array
    {
        return [
            'v' => Schema::VERSION,
            'theme' => [],
            'templates' => [Schema::PAGE => ['sections' => $this->sanitizer->normalizePage($page->draft ?? [])['sections']]],
            'meta' => $this->meta($page),
        ];
    }

    /** Una página nueva con un diseño de partida: migas, título y un texto. */
    public function create(Blog $blog, string $title, ?string $slug = null): Page
    {
        $title = trim($title);
        $slug = $this->slugs->normalize($slug ?: $title, self::SLUG_MAX);

        if (($error = $this->slugError($blog, $slug)) !== null) {
            throw new RuntimeException($error);
        }

        return Page::create([
            'blog_id' => $blog->id,
            'title' => mb_substr($title, 0, 200),
            'slug' => $slug,
            'status' => Page::STATUS_DRAFT,
            'draft' => $this->starter(),
        ]);
    }

    /** Una copia de la página, sin publicar, con otro título y otra dirección. */
    public function duplicate(Page $page): Page
    {
        $title = mb_substr('Copia de '.$page->title, 0, 200);
        $slug = $this->uniqueSlug($page->blog, $title);

        return Page::create([
            'blog_id' => $page->blog_id,
            'title' => $title,
            'slug' => $slug,
            'meta_title' => $page->meta_title,
            'meta_description' => $page->meta_description,
            'noindex' => $page->noindex,
            'status' => Page::STATUS_DRAFT,
            'draft' => $this->sanitizer->normalizePage($page->draft ?? []),
        ]);
    }

    /**
     * Guarda el borrador. `$editor` es lo que manda el editor (ver forEditor); se limpia todo.
     *
     * @return list<string> avisos que no impiden guardar pero sí publicar (se muestran en el editor)
     *
     * @throws DesignConflict si el borrador cambió desde que se abrió
     * @throws RuntimeException si el título o la dirección no valen
     */
    public function saveDraft(Page $page, array $editor, int $lockVersion): array
    {
        $sections = $this->sanitizer->normalizePage(['sections' => $editor['templates'][Schema::PAGE]['sections'] ?? []]);
        $meta = is_array($editor['meta'] ?? null) ? $editor['meta'] : [];

        DB::transaction(function () use ($page, $sections, $meta, $lockVersion) {
            $locked = Page::whereKey($page->id)->lockForUpdate()->first();

            if (! $locked || $locked->lock_version !== $lockVersion) {
                throw new DesignConflict('La página se ha guardado desde otra pestaña o por otra persona. Recarga el editor.');
            }

            $locked->title = mb_substr(trim((string) ($meta['title'] ?? '')) ?: $locked->title, 0, 200);
            $locked->meta_title = $this->nullable($meta['meta_title'] ?? '', 200);
            $locked->meta_description = $this->nullable($meta['meta_description'] ?? '', 320);
            $locked->noindex = filter_var($meta['noindex'] ?? false, FILTER_VALIDATE_BOOL);

            // Una página en la web conserva su dirección: cambiarla dejaría la antigua en un 404 sin redirección.
            if (! $locked->isLive() && isset($meta['slug'])) {
                $slug = $this->slugs->normalize((string) $meta['slug'], self::SLUG_MAX);

                if (($error = $this->slugError($locked->blog, $slug, $locked)) !== null) {
                    throw new RuntimeException($error);
                }

                $locked->slug = $slug;
            }

            $locked->draft = $sections;
            $locked->lock_version = $lockVersion + 1;

            if ($locked->status === Page::STATUS_ERROR && ! $locked->isLive()) {
                $locked->status = Page::STATUS_DRAFT;
            }

            $locked->save();
            $page->setRawAttributes($locked->getAttributes(), true);
        });

        return $this->problems($page);
    }

    /**
     * Lo que impide publicar la página tal como está guardada.
     *
     * @return list<string>
     */
    public function problems(Page $page): array
    {
        $problems = [];

        if (trim((string) $page->title) === '') {
            $problems[] = 'La página necesita un título (Ajustes de la página).';
        }

        if (($error = $this->slugError($page->blog, (string) $page->slug, $page)) !== null) {
            $problems[] = $error;
        }

        return [...$problems, ...$this->sanitizer->pageProblems($this->sanitizer->normalizePage($page->draft ?? []))];
    }

    /** Lo que se publica: el borrador con sus datos. */
    public function snapshot(Page $page): array
    {
        return [
            'id' => (string) $page->id,
            'title' => (string) $page->title,
            'slug' => (string) $page->slug,
            'meta_title' => $page->meta_title,
            'meta_description' => $page->meta_description,
            'noindex' => (bool) $page->noindex,
            'sections' => $this->sanitizer->normalizePage($page->draft ?? [])['sections'],
        ];
    }

    /** La página publicada, lista para generar (normalizada otra vez por si el esquema cambió). */
    public function live(Page $page): array
    {
        $snapshot = $page->published ?? [];

        return [
            'id' => (string) $page->id,
            'title' => (string) ($snapshot['title'] ?? $page->title),
            'slug' => (string) ($snapshot['slug'] ?? $page->slug),
            'meta_title' => $snapshot['meta_title'] ?? null,
            'meta_description' => $snapshot['meta_description'] ?? null,
            'noindex' => (bool) ($snapshot['noindex'] ?? false),
            'sections' => $this->sanitizer->normalizePage($snapshot)['sections'],
        ];
    }

    /** El borrador pasa a ser el de una publicación anterior (no se publica solo). */
    public function restore(Page $page, int $number): Page
    {
        $version = $page->versions()->where('number', $number)->first();

        if (! $version) {
            throw new RuntimeException('Esa versión no existe.');
        }

        $data = $version->data;

        // La dirección de una página en la web no cambia: se recupera el contenido y los datos, no la dirección.
        $editor = [
            'templates' => [Schema::PAGE => ['sections' => $this->sanitizer->normalizePage($data)['sections']]],
            'meta' => [
                'title' => $data['title'] ?? $page->title,
                'slug' => $page->isLive() ? $page->slug : ($data['slug'] ?? $page->slug),
                'meta_title' => $data['meta_title'] ?? '',
                'meta_description' => $data['meta_description'] ?? '',
                'noindex' => $data['noindex'] ?? false,
            ],
        ];

        $this->saveDraft($page, $editor, $page->lock_version);

        return $page->refresh();
    }

    /** Guarda lo que se acaba de publicar en el historial y poda el más antiguo. */
    public function remember(Page $page, ?int $userId): void
    {
        $page->versions()->create([
            'number' => (int) $page->versions()->max('number') + 1,
            'data' => $page->published,
            'user_id' => $userId,
        ]);

        $old = $page->versions()->orderByDesc('number')->skip(self::KEEP_VERSIONS)->take(PHP_INT_MAX)->pluck('id');

        if ($old->isNotEmpty()) {
            $page->versions()->whereIn('id', $old)->delete();
        }
    }

    /** @return string|null por qué no vale esa dirección, o null si vale */
    public function slugError(Blog $blog, string $slug, ?Page $ignore = null): ?string
    {
        if (! $this->slugs->isValid($slug, self::SLUG_MAX)) {
            return 'La dirección solo puede llevar letras, números y guiones.';
        }

        if ($this->slugs->isReserved($slug) || in_array($slug, self::RESERVED, true) || $slug === $blog->hiddenCategorySlug()) {
            return "«{$slug}» es una palabra reservada.";
        }

        if (Category::withoutGlobalScopes()->where('blog_id', $blog->id)->where('slug', $slug)->exists()) {
            return "«{$slug}» ya es la carpeta de una categoría. Elige otra dirección.";
        }

        if (Article::withoutGlobalScopes()->withTrashed()->where('blog_id', $blog->id)->where('slug', $slug)->exists()) {
            return "«{$slug}» ya es la dirección de un artículo. Elige otra.";
        }

        if (Page::where('blog_id', $blog->id)->where('slug', $slug)->when($ignore, fn ($q) => $q->where('id', '!=', $ignore->id))->exists()) {
            return "Ya existe una página con la dirección «{$slug}».";
        }

        return null;
    }

    /** Una dirección libre a partir de un texto. */
    public function uniqueSlug(Blog $blog, string $text): string
    {
        $base = $this->slugs->normalize($text, self::SLUG_MAX) ?: 'pagina-nueva';
        $candidate = $base;
        $n = 2;

        while ($this->slugError($blog, $candidate) !== null) {
            $suffix = '-'.$n++;
            $candidate = rtrim(substr($base, 0, self::SLUG_MAX - strlen($suffix)), '-').$suffix;
        }

        return $candidate;
    }

    private function nullable(mixed $value, int $max): ?string
    {
        $value = mb_substr(trim((string) (is_scalar($value) ? $value : '')), 0, $max);

        return $value === '' ? null : $value;
    }

    /** El diseño de partida de una página nueva. Identificadores propios: no se pueden repetir los del diseño del blog. */
    private function starter(): array
    {
        $id = fn () => 'n'.bin2hex(random_bytes(4));
        $widget = fn (string $type, array $settings = []) => ['id' => $id(), 'type' => $type, 'settings' => $settings];
        $column = fn (array $widgets, array $style = []) => ['id' => $id(), 'style' => ['desktop' => $style], 'widgets' => $widgets];
        $section = fn (array $columns, array $style) => ['id' => $id(), 'style' => ['desktop' => $style], 'columns' => $columns];

        return $this->sanitizer->normalizePage(['sections' => [
            $section([$column([$widget('breadcrumbs'), $widget('page-title')])], ['paddingTop' => '40px']),
            $section([$column([$widget('text', ['html' => '<p>Escribe aquí el contenido de la página.</p>'])], ['maxWidth' => '820px'])], ['paddingTop' => '24px', 'paddingBottom' => '64px']),
        ]]);
    }
}
