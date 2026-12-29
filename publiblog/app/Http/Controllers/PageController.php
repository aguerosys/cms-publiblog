<?php

namespace App\Http\Controllers;

use App\Builder\DesignConflict;
use App\Builder\DesignRepository;
use App\Builder\PageRepository;
use App\Builder\Preview;
use App\Builder\Sanitizer;
use App\Builder\Schema;
use App\Models\Blog;
use App\Models\Page;
use App\Services\ActivityLogger;
use App\Services\BlogRegenerator;
use App\Services\PagePublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** Páginas del constructor visual (solo superadmin): crear, editar con el mismo editor y publicar. */
class PageController extends Controller
{
    public function __construct(
        private PageRepository $pages,
        private DesignRepository $designs,
        private Sanitizer $sanitizer,
        private PagePublisher $publisher,
    ) {
    }

    public function index(Blog $blog): View
    {
        return view('admin.pages.index', [
            'blog' => $blog,
            'pages' => Page::where('blog_id', $blog->id)->orderBy('title')->get(),
            'active' => $blog->template === Schema::TEMPLATE,
        ]);
    }

    public function store(Request $request, Blog $blog): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:'.PageRepository::SLUG_MAX],
        ]);

        try {
            $page = $this->pages->create($blog, $data['title'], $data['slug'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['slug' => $e->getMessage()]);
        }

        ActivityLogger::record('page.created', $blog, details: ['page' => $page->id], subject: $page->title);

        return redirect()->route('pages.edit', [$blog, $page]);
    }

    public function edit(Blog $blog, Page $page): View
    {
        $page->setRelation('blog', $blog);

        return view('admin.design.edit', [
            'blog' => $blog,
            'boot' => [
                'mode' => 'page',
                'pageId' => $page->id,
                'pageTitle' => $page->title,
                'pageUrl' => $page->url($blog),
                'pageBase' => $blog->blogUrl().'/',
                'live' => $page->isLive(),
                'baseUrl' => rtrim((string) $blog->base_url, '/').'/',
                'design' => $this->pages->forEditor($page),
                'lockVersion' => $page->lock_version,
                'active' => $blog->template === Schema::TEMPLATE,
                'dirtyPublished' => $page->hasUnpublishedChanges(),
                'schema' => Schema::forEditor(),
                'articles' => [],
                'categories' => [],
                'versions' => $this->versions($page, $blog),
                'urls' => [
                    'preview' => route('pages.preview', [$blog, $page]),
                    'save' => route('pages.update', [$blog, $page]),
                    'publish' => route('pages.publish', [$blog, $page]),
                    'restore' => route('pages.restore', [$blog, $page]),
                    'import' => null,
                    'media' => route('design.media.store', $blog),
                    'blog' => route('pages.index', $blog),
                ],
            ],
        ]);
    }

    public function preview(Request $request, Blog $blog, Page $page, Preview $preview): JsonResponse
    {
        $data = $request->validate(['payload' => ['required', 'string']]);
        $editor = $this->decode($data['payload']);
        $meta = is_array($editor['meta'] ?? null) ? $editor['meta'] : [];

        $design = $blog->template === Schema::TEMPLATE ? $this->designs->published($blog) : $this->designs->draft($blog);

        return response()->json(['html' => $preview->page($blog, $design, [
            'id' => (string) $page->id,
            'title' => trim((string) ($meta['title'] ?? '')) ?: (string) $page->title,
            // La dirección de una página publicada no cambia; en un borrador se ve la que se está escribiendo.
            'slug' => $page->isLive() ? (string) $page->slug : trim((string) ($meta['slug'] ?? $page->slug)),
            'meta_title' => $meta['meta_title'] ?? null,
            'meta_description' => $meta['meta_description'] ?? null,
            'noindex' => filter_var($meta['noindex'] ?? false, FILTER_VALIDATE_BOOL),
            'sections' => $this->sanitizer->normalizePage(['sections' => $editor['templates'][Schema::PAGE]['sections'] ?? []])['sections'],
        ])]);
    }

    public function update(Request $request, Blog $blog, Page $page): JsonResponse
    {
        $data = $request->validate(['payload' => ['required', 'string'], 'lock_version' => ['required', 'integer', 'min:0']]);
        $page->setRelation('blog', $blog);

        try {
            $problems = $this->pages->saveDraft($page, $this->decode($data['payload']), (int) $data['lock_version']);
        } catch (DesignConflict $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'lockVersion' => $page->lock_version,
            'design' => $this->pages->forEditor($page),
            'problems' => $problems,
        ]);
    }

    public function publish(Request $request, Blog $blog, Page $page): JsonResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $page->setRelation('blog', $blog);

        if ($page->lock_version !== (int) $data['lock_version']) {
            return response()->json(['message' => 'La página cambió desde que abriste el editor. Recarga la página.'], 409);
        }

        return $this->run($request, $blog, $page, 'publish');
    }

    public function restore(Request $request, Blog $blog, Page $page): JsonResponse
    {
        $data = $request->validate(['number' => ['required', 'integer', 'min:1']]);
        $page->setRelation('blog', $blog);

        try {
            $page = $this->pages->restore($page, (int) $data['number']);
        } catch (DesignConflict|RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['lockVersion' => $page->lock_version, 'design' => $this->pages->forEditor($page)]);
    }

    public function unpublish(Request $request, Blog $blog, Page $page): RedirectResponse
    {
        $page->setRelation('blog', $blog);
        $response = $this->run($request, $blog, $page, 'unpublish');

        return $response->getStatusCode() === 200
            ? redirect()->route('pages.index', $blog)->with('status', "«{$page->title}» ya no está en la web. El borrador se conserva.")
            : redirect()->route('pages.index', $blog)->with('error', $response->getData(true)['message'] ?? 'No se pudo retirar la página.');
    }

    public function duplicate(Blog $blog, Page $page): RedirectResponse
    {
        $page->setRelation('blog', $blog);
        $copy = $this->pages->duplicate($page);
        ActivityLogger::record('page.created', $blog, details: ['page' => $copy->id, 'copy_of' => $page->id], subject: $copy->title);

        return redirect()->route('pages.edit', [$blog, $copy])->with('status', 'Copia creada. Aún no está publicada.');
    }

    public function destroy(Request $request, Blog $blog, Page $page): RedirectResponse
    {
        $page->setRelation('blog', $blog);
        $title = $page->title;

        try {
            $this->publisher->delete($page, $request->user());
        } catch (RuntimeException $e) {
            return redirect()->route('pages.index', $blog)->with('error', $e->getMessage());
        }

        return redirect()->route('pages.index', $blog)->with('status', "«{$title}» se borró.");
    }

    /** Publica o retira, y traduce los fallos a respuestas que el editor y el listado saben mostrar. */
    private function run(Request $request, Blog $blog, Page $page, string $action): JsonResponse
    {
        if (app(BlogRegenerator::class)->isRunning($blog)) {
            return response()->json(['message' => 'Hay una regeneración en curso, una importación o una acción masiva. Espera a que termine.'], 409);
        }

        if ($action === 'publish') {
            $problems = $this->publisher->blockers($page);

            if ($problems) {
                return response()->json(['message' => 'No se puede publicar todavía.', 'problems' => array_values(array_unique($problems))], 422);
            }
        }

        try {
            $action === 'publish' ? $this->publisher->publish($page, $request->user()) : $this->publisher->unpublish($page, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if ($action === 'publish') {
            $request->session()->flash('status', "«{$page->title}» está publicada: {$page->url($blog)}");

            return response()->json(['redirect' => route('pages.index', $blog)]);
        }

        return response()->json(['ok' => true]);
    }

    /** El editor manda la página en base64, igual que el diseño: un cortafuegos no rechaza el guardado por llevar HTML. */
    private function decode(string $payload): array
    {
        $json = base64_decode($payload, true);
        $data = $json === false ? null : json_decode($json, true, 64);
        abort_unless(is_array($data), 422, 'La página no se pudo leer.');

        return $data;
    }

    /** @return list<array{number:int,date:string,user:string}> */
    private function versions(Page $page, Blog $blog): array
    {
        return $page->versions()->with('user')->orderByDesc('number')->limit(PageRepository::KEEP_VERSIONS)->get()
            ->map(fn ($v) => [
                'number' => $v->number,
                'date' => $v->created_at->setTimezone($blog->timezone ?: 'UTC')->format('d/m/Y H:i'),
                'user' => $v->user?->name ?? '',
            ])->all();
    }
}
