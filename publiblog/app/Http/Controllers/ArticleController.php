<?php

namespace App\Http\Controllers;

use App\Exceptions\PublishException;
use App\Exceptions\VersionConflictException;
use App\Http\Requests\ArticleRequest;
use App\Models\Activity;
use App\Models\Article;
use App\Models\Blog;
use App\Models\Deployment;
use App\Models\Media;
use App\Services\ArticleService;
use App\Services\BulkArticles;
use App\Services\MediaService;
use App\Services\PublishDispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ArticleController extends Controller
{
    /** Columnas por las que se puede ordenar el listado => sentido al pulsarlas la primera vez. */
    private const SORTS = ['id' => 'desc', 'title' => 'asc', 'status' => 'asc', 'date' => 'desc'];

    public function __construct(private ArticleService $articles, private PublishDispatcher $dispatcher)
    {
    }

    public function index(Request $request, Blog $blog): View
    {
        Gate::authorize('view', $blog);

        ['status' => $status, 'sort' => $sort, 'dir' => $dir] = $this->listFilters($request);

        $query = $this->filtered($blog, $status)->with(['lastDeployment', 'bulkDeployment']);

        // Los artículos sin título o sin fecha van siempre al final, en los dos sentidos.
        match ($sort) {
            'title' => $query->orderByRaw('title is null')->orderBy('title', $dir),
            'status' => $query->orderBy('status', $dir),
            'date' => $query->orderByRaw('published_at is null')->orderBy('published_at', $dir),
            default => null,
        };

        // El ID desempata: sin un orden total, la paginación podría repetir o saltarse filas.
        $articles = $query->orderBy('public_id', $sort === 'id' ? $dir : 'desc')->paginate(25)->withQueryString();
        $articles->getCollection()->each->setRelation('blog', $blog);

        // Acción masiva o importación en marcha, o recién terminada: su avance y sus fallos.
        $operation = Deployment::where('blog_id', $blog->id)
            ->whereNull('article_id')
            ->whereIn('action', ['import', ...array_values(BulkArticles::ACTIONS)])
            ->where(fn ($q) => $q->whereIn('status', [Deployment::STATUS_QUEUED, Deployment::STATUS_RUNNING])
                ->orWhere('finished_at', '>', now()->subMinutes(15)))
            ->latest('id')
            ->first();

        return view('admin.articles.index', [
            'blog' => $blog,
            'articles' => $articles,
            'status' => $status,
            'sort' => $sort,
            'dir' => $dir,
            'sorts' => self::SORTS,
            'maxId' => (int) $blog->articles()->max('id'),
            'operation' => $operation,
            'failures' => $operation && $operation->failed_items
                ? Deployment::with('article')->where('parent_id', $operation->id)->where('status', Deployment::STATUS_ERROR)->orderBy('id')->limit(10)->get()
                : collect(),
        ]);
    }

    /** Publica, pasa a borrador o elimina los artículos marcados (o todos los del filtro). */
    public function bulk(Request $request, Blog $blog, BulkArticles $bulk): RedirectResponse
    {
        Gate::authorize('write', $blog);

        $filters = $this->listFilters($request);
        $back = redirect()->route('articles.index', ['blog' => $blog] + array_filter([
            'status' => $filters['status'],
            'sort' => $filters['sort'] === 'id' ? null : $filters['sort'],
            'dir' => $filters['dir'] === self::SORTS[$filters['sort']] ? null : $filters['dir'],
        ]));

        $action = $request->input('bulk_action');

        if (! is_string($action) || ! isset(BulkArticles::ACTIONS[$action])) {
            return $back->with('error', 'Elige qué quieres hacer con los artículos seleccionados.');
        }

        $all = $request->boolean('all');
        $ids = array_filter(array_map('intval', (array) $request->input('ids', [])));

        if (! $all && ! $ids) {
            return $back->with('error', 'Selecciona al menos un artículo.');
        }

        // «Todos los del filtro» llega hasta el último que existía al cargar la página: uno creado después no entra.
        $selected = $this->filtered($blog, $all ? $filters['status'] : null)
            ->with(['lastDeployment', 'bulkDeployment'])
            ->when($all,
                fn ($q) => $q->where('id', '<=', (int) $request->input('max_id')),
                fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('id')
            ->get();

        try {
            $result = $bulk->start($blog, $action, $selected, $request->user());
        } catch (PublishException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('status', $this->bulkMessage($action, $result));
    }

    /** "Nuevo artículo": abre un borrador en blanco con su ID público ya asignado. */
    public function store(Request $request, Blog $blog): RedirectResponse
    {
        Gate::authorize('write', $blog);

        try {
            $article = $this->articles->createDraft($blog, $request->user());
        } catch (PublishException $e) {
            report($e);

            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('articles.edit', [$blog, $article]);
    }

    public function edit(Blog $blog, Article $article): View
    {
        Gate::authorize('view', $article);

        $article->setRelation('blog', $blog);
        $json = $this->articles->load($article);

        $featured = null;
        if (! empty($json['featured_image']['file'])) {
            $featured = Media::where('blog_id', $blog->id)->where('remote_path', $json['featured_image']['file'])->first();
        }

        // Categorías del blog y las que tiene el borrador (puede no tener ninguna: la elige quien edita).
        $categories = $blog->categories()->orderBy('name')->get();
        $chosen = collect($json['categories'] ?? [])->pluck('slug')->map(fn ($slug) => $categories->firstWhere('slug', $slug)?->id)->filter()->values();

        return view('admin.articles.edit', [
            'blog' => $blog,
            'article' => $article,
            'json' => $json,
            'categories' => $categories,
            'selectedCategoryIds' => $chosen->all(),
            'primaryCategoryId' => $chosen->first(),
            'featured' => $featured,
            'maxUploadBytes' => MediaService::maxUploadBytes(),
            'deployments' => $article->deployments()->latest('id')->limit(8)->get(),
            'activity' => Activity::with('user')->where('article_id', $article->id)->latest('id')->limit(10)->get(),
            'publishedAtInput' => $article->published_at?->setTimezone($blog->timezone)->format('Y-m-d\TH:i')
                ?? now($blog->timezone)->format('Y-m-d\TH:i'),
        ]);
    }

    public function update(ArticleRequest $request, Blog $blog, Article $article): RedirectResponse
    {
        $article->setRelation('blog', $blog);

        try {
            $this->articles->save($article, $request->validated(), $request->user(), $request->boolean('force'));
        } catch (VersionConflictException $e) {
            return back()->withInput()->with('conflict', true)
                ->with('error', 'Otra persona guardó este artículo mientras lo editabas. Si continúas, sobrescribirás sus cambios.');
        } catch (PublishException $e) {
            // local_io: el estado del artículo no cambia y el detalle queda en el log.
            report($e);

            return back()->withInput()->with('error', $e->getMessage());
        }

        if (! $request->isPublish()) {
            return redirect()->route('articles.edit', [$blog, $article])->with('status', 'Borrador guardado.');
        }

        return $this->publish($blog, $article, $request);
    }

    /** Reintentar vuelve a ejecutar el trabajo completo: los pasos remotos son idempotentes. */
    public function retry(Request $request, Blog $blog, Article $article): RedirectResponse
    {
        Gate::authorize('update', $article);

        $article->setRelation('blog', $blog);

        // Si lo que falló fue una eliminación, reintentar es eliminar, no volver a publicar.
        if ($article->lastDeployment?->action === 'unpublish') {
            return $this->destroy($request, $blog, $article);
        }

        // Y si fue pasarlo a borrador, es volver a retirarlo.
        if ($article->lastDeployment?->action === 'draft') {
            $back = redirect()->route('articles.edit', [$blog, $article]);

            try {
                $result = app(BulkArticles::class)->start($blog, BulkArticles::DRAFT, new Collection([$article]), $request->user());
            } catch (PublishException $e) {
                return $back->with('error', $e->getMessage());
            }

            return $back->with('status', $this->bulkMessage(BulkArticles::DRAFT, $result));
        }

        return $this->publish($blog, $article, $request);
    }

    public function destroy(Request $request, Blog $blog, Article $article): RedirectResponse
    {
        Gate::authorize('delete', $article);

        try {
            $queued = $this->dispatcher->unpublish($article, $request->user());
        } catch (PublishException $e) {
            return redirect()->route('articles.edit', [$blog, $article])->with('error', $e->getMessage());
        }

        if ($queued) {
            return redirect()->route('articles.edit', [$blog, $article])
                ->with('status', 'Eliminación en cola. La página se actualizará sola cuando termine.');
        }

        $deployment = Deployment::where('article_id', $article->id)->latest('id')->first();

        if ($deployment?->status === Deployment::STATUS_ERROR) {
            return redirect()->route('articles.edit', [$blog, $article])->with('error', $deployment->error_message);
        }

        return redirect()->route('articles.index', $blog)->with('status', 'Artículo eliminado. El JSON se conserva en el CMS.');
    }

    /** @return array{status:?string, sort:string, dir:string} filtro y orden del listado, ya validados */
    private function listFilters(Request $request): array
    {
        $status = $request->input('status');
        $sort = $request->input('sort');
        $sort = is_string($sort) && isset(self::SORTS[$sort]) ? $sort : 'id';
        $dir = $request->input('dir');

        return [
            'status' => in_array($status, ['draft', 'published', 'error'], true) ? $status : null,
            'sort' => $sort,
            'dir' => in_array($dir, ['asc', 'desc'], true) ? $dir : self::SORTS[$sort],
        ];
    }

    private function filtered(Blog $blog, ?string $status): HasMany
    {
        return $blog->articles()->when($status, fn ($q) => $q->where('status', $status));
    }

    /** @param array{done:int, queued:int, unchanged:int, busy:int} $result */
    private function bulkMessage(string $action, array $result): string
    {
        $parts = [];

        if ($result['queued']) {
            $verb = [BulkArticles::PUBLISH => 'publicar', BulkArticles::DRAFT => 'pasar a borrador', BulkArticles::DELETE => 'eliminar'][$action];
            $parts[] = "En cola para {$verb}: {$result['queued']}.";
        }

        if ($result['done']) {
            $parts[] = ($action === BulkArticles::DELETE ? 'Eliminados: ' : 'Pasados a borrador: ').$result['done'].'.';
        }

        if ($result['unchanged']) {
            $reason = $action === BulkArticles::PUBLISH ? 'ya estaban publicados' : 'ya eran borradores';
            $parts[] = "Sin cambios porque {$reason}: {$result['unchanged']}.";
        }

        if ($result['busy']) {
            $parts[] = "Omitidos por tener otra operación en curso: {$result['busy']}.";
        }

        return $parts ? implode(' ', $parts) : 'No había nada que cambiar.';
    }

    private function publish(Blog $blog, Article $article, Request $request): RedirectResponse
    {
        try {
            $queued = $this->dispatcher->publish($article, $request->user());
        } catch (PublishException $e) {
            return redirect()->route('articles.edit', [$blog, $article])->with('error', $e->getMessage());
        }

        if ($queued) {
            return redirect()->route('articles.edit', [$blog, $article])
                ->with('status', 'Publicación en cola. La página se actualizará sola cuando termine.');
        }

        $article->refresh();
        $deployment = $article->lastDeployment;

        if ($deployment?->status === Deployment::STATUS_OK) {
            return redirect()->route('articles.edit', [$blog, $article])
                ->with('status', 'Publicado: '.$article->url());
        }

        return redirect()->route('articles.edit', [$blog, $article])
            ->with('error', $deployment?->error_message ?? 'No se pudo publicar.')
            ->with('retry', $deployment?->error_code);
    }
}
