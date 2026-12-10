<?php

namespace App\Services;

use App\Exceptions\PublishException;
use App\Jobs\RunBulkArticles;
use App\Models\Article;
use App\Models\Blog;
use App\Models\Deployment;
use App\Models\User;
use App\Services\Remote\RemoteErrorMapper;
use App\Services\Remote\RemoteFilesystemFactory;
use App\Services\Remote\RemoteWriter;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use League\Flysystem\FilesystemOperator;
use Throwable;

/**
 * Acciones masivas sobre los artículos seleccionados: publicar, pasar a borrador o eliminar.
 *
 *  - Lo que no toca el servidor (eliminar un borrador que nunca se subió, por ejemplo) se hace al momento.
 *  - El resto va a la cola, por lotes: una conexión por lote y el .htaccess, el listado y el sitemap una vez
 *    por lote (no una vez por artículo). Cada lote deja la web coherente.
 *  - Cada artículo pendiente lleva `bulk_deployment_id`: es a la vez la lista de trabajo y la marca de
 *    «ocupado». Al tratarlo se le quita, así que repetir un lote no repite artículos.
 *  - Un fallo de un artículo no detiene al resto; un fallo de conexión sí, y los pendientes quedan libres.
 */
class BulkArticles
{
    public const PUBLISH = 'publish';
    public const DRAFT = 'draft';
    public const DELETE = 'delete';

    /** Acción elegida => acción del despliegue que hace el seguimiento. */
    public const ACTIONS = [
        self::PUBLISH => 'bulk_publish',
        self::DRAFT => 'bulk_draft',
        self::DELETE => 'bulk_delete',
    ];

    private const CONNECTION_CODES = [
        PublishException::AUTH, PublishException::HOSTKEY, PublishException::BLOCKED,
        PublishException::CONNECT, PublishException::TIMEOUT,
    ];

    public function __construct(
        private RemoteFilesystemFactory $remote,
        private ArticleStorage $storage,
        private ArticleRenderer $renderer,
        private HtaccessManager $htaccess,
        private ListingBuilder $listing,
        private ArticleService $articles,
        private ArticlePublisher $publisher,
        private BlogRegenerator $regenerator,
    ) {
    }

    /**
     * Reparte la selección: lo que no necesita cambiar se omite, lo local se aplica ya y lo que toca el
     * servidor se encola. Si algo impide trabajar con el servidor no se cambia nada.
     *
     * @param  Collection<int,Article>  $selected  artículos de ese blog
     * @return array{done:int, queued:int, unchanged:int, busy:int, deployment:?Deployment}
     *
     * @throws PublishException BLOCKED
     */
    public function start(Blog $blog, string $action, Collection $selected, ?User $user = null): array
    {
        if (! isset(self::ACTIONS[$action])) {
            throw new \InvalidArgumentException("Acción desconocida: {$action}");
        }

        $local = collect();
        $remote = collect();
        $unchanged = 0;
        $busy = 0;

        foreach ($selected as $article) {
            $article->setRelation('blog', $blog);
            $onServer = $article->remote_path !== null;

            if (PublishDispatcher::isBusy($article)) {
                $busy++;
            } elseif ($action === self::PUBLISH) {
                $article->status === Article::STATUS_PUBLISHED ? $unchanged++ : $remote->push($article);
            } elseif ($onServer) {
                $remote->push($article);
            } elseif ($action === self::DELETE) {
                $local->push($article);
            } elseif ($article->status !== Article::STATUS_DRAFT || $article->import_publish) {
                $local->push($article);
            } else {
                $unchanged++;
            }
        }

        $deployment = null;

        // Un solo arranque a la vez por blog: dos pestañas no deben crear dos operaciones solapadas.
        $guard = Cache::lock("bulk-start:{$blog->id}", 60);

        if (! $guard->get()) {
            throw PublishException::make(PublishException::BLOCKED, 'Se está preparando otra acción masiva. Inténtalo en un momento.');
        }

        try {
            if ($remote->isNotEmpty()) {
                if (! $blog->canPublish()) {
                    throw PublishException::make(PublishException::BLOCKED, 'Antes hay que dejar la conexión del blog en estado correcto.');
                }

                if ($this->regenerator->isRunning($blog)) {
                    throw PublishException::make(PublishException::BLOCKED, 'Ya hay una acción masiva, importación o regeneración en curso en este blog. Espera a que termine.');
                }
            }

            foreach ($local as $article) {
                $this->applyLocal($action, $article, $user);
            }

            if ($remote->isNotEmpty()) {
                $deployment = Deployment::create([
                    'blog_id' => $blog->id,
                    'article_id' => null,
                    'action' => self::ACTIONS[$action],
                    'status' => Deployment::STATUS_QUEUED,
                    'template_version' => $blog->template_version,
                    'total_items' => $remote->count(),
                    'triggered_by' => $user?->id,
                ]);

                // Sin tocar updated_at (no es una edición). Una importación pendiente no debe volver a publicarlos.
                Article::whereKey($remote->pluck('id')->all())->toBase()
                    ->update(['bulk_deployment_id' => $deployment->id, 'import_publish' => false]);

                ActivityLogger::record('blog.bulk_started', $blog, details: [
                    'bulk' => $action, 'articles' => $deployment->total_items,
                ], userId: $user?->id);
            }
        } finally {
            $guard->release();
        }

        if ($deployment) {
            RunBulkArticles::dispatch($deployment->id);
        }

        return [
            'done' => $local->count(),
            'queued' => $remote->count(),
            'unchanged' => $unchanged,
            'busy' => $busy,
            'deployment' => $deployment,
        ];
    }

    /**
     * Trata el siguiente lote.
     *
     * @return bool si quedan artículos pendientes
     *
     * @throws PublishException LOCK_TIMEOUT si otra publicación tiene el blog bloqueado
     */
    public function runBatch(Deployment $deployment): bool
    {
        if (in_array($deployment->status, [Deployment::STATUS_OK, Deployment::STATUS_ERROR], true)) {
            return false;
        }

        @set_time_limit((int) config('publiblog.publish.time_limit'));

        $blog = Blog::findOrFail($deployment->blog_id);
        $lock = Cache::lock("blog:{$blog->id}", (int) config('publiblog.publish.lock_ttl'));

        try {
            $lock->block((int) config('publiblog.publish.lock_wait'));
        } catch (LockTimeoutException $e) {
            throw PublishException::make(PublishException::LOCK_TIMEOUT, null, $e);
        }

        try {
            if ($deployment->status === Deployment::STATUS_QUEUED) {
                $deployment->forceFill(['status' => Deployment::STATUS_RUNNING, 'started_at' => now()])->save();
            }

            // Las categorías pueden haberse renombrado entre un lote y otro.
            $this->renderer->forgetCategoryNames();
            $this->publisher->guardBlog($blog);
            $fs = $this->remote->make($blog->fresh());

            // Con cabecera y pie compartidos, los fragmentos tienen que estar antes que los artículos que los usan.
            if ($deployment->action === self::ACTIONS[self::PUBLISH] && $blog->ssi_enabled && ! $deployment->done_items) {
                $this->syncSite($fs, $blog, $deployment);
            }

            $batch = $this->pending($deployment)->with(['blog', 'lastDeployment'])->orderBy('id')
                ->limit(max(1, (int) config('publiblog.bulk_batch')))->get();

            foreach ($batch as $article) {
                $this->process($fs, $blog, $article, $deployment);
            }

            $this->syncSite($fs, $blog, $deployment);

            if ($this->pending($deployment)->exists()) {
                $deployment->save();

                return true;
            }

            $this->finalize($blog, $deployment);

            return false;
        } catch (Throwable $e) {
            $error = RemoteErrorMapper::map($e);
            $this->publisher->logFailure($blog, null, $error, $e);
            $this->publisher->applyBlogStatus($blog, $error);
            $this->fail($deployment, $error);

            return false;
        } finally {
            $lock->release();
        }
    }

    /** Detiene la operación; los artículos que no llegaron a tratarse quedan libres y sin cambios. */
    public function fail(Deployment $deployment, PublishException $error): void
    {
        $deployment->forceFill([
            'status' => Deployment::STATUS_ERROR,
            'error_code' => $error->errorCode,
            'error_message' => $error->getMessage(),
            'finished_at' => now(),
        ])->save();

        $this->pending($deployment)->toBase()->update(['bulk_deployment_id' => null]);
    }

    private function pending(Deployment $deployment)
    {
        return Article::where('blog_id', $deployment->blog_id)->where('bulk_deployment_id', $deployment->id);
    }

    /** Cambios que no necesitan el servidor: el artículo nunca llegó a subirse. */
    private function applyLocal(string $action, Article $article, ?User $user): void
    {
        if ($action === self::DELETE) {
            $this->publisher->unpublish($article, $user);

            return;
        }

        $article->timestamps = false;
        $article->forceFill(['status' => Article::STATUS_DRAFT, 'import_publish' => false])->save();
        $this->articles->syncMeta($article);

        ActivityLogger::record('article.drafted', article: $article, userId: $user?->id);
    }

    /** Un artículo del lote: hace el trabajo y deja su resultado en el historial del artículo. */
    private function process(FilesystemOperator $fs, Blog $blog, Article $article, Deployment $deployment): void
    {
        $action = array_search($deployment->action, self::ACTIONS, true);
        $article->timestamps = false;

        $record = new Deployment([
            'blog_id' => $blog->id,
            'article_id' => $article->id,
            'parent_id' => $deployment->id,
            'action' => match ($action) {
                self::PUBLISH => $article->first_published_at ? 'update' : 'publish',
                self::DRAFT => 'draft',
                default => 'unpublish',
            },
            'status' => Deployment::STATUS_OK,
            'files_count' => 0,
            'template_version' => $blog->template_version,
            'started_at' => now(),
            'triggered_by' => $deployment->triggered_by,
        ]);

        $error = null;

        try {
            match ($action) {
                self::PUBLISH => $this->publish($fs, $blog, $article, $record),
                self::DRAFT => $this->withdraw($fs, $article, $record),
                default => $this->remove($fs, $article, $record),
            };
        } catch (Throwable $e) {
            $error = RemoteErrorMapper::map($e);

            // Un problema de conexión afecta a todos los artículos: se corta y se informa una vez.
            if (in_array($error->errorCode, self::CONNECTION_CODES, true)) {
                throw $error;
            }

            if ($error->errorCode !== PublishException::VALIDATION) {
                $this->publisher->logFailure($blog, $article, $error, $e);
            }

            // Se descarta lo que quedara a medias en memoria: manda lo que está guardado.
            $article->refresh()->setRelation('blog', $blog);
            $article->timestamps = false;

            $record->forceFill([
                'status' => Deployment::STATUS_ERROR,
                'error_code' => $error->errorCode,
                'error_message' => $error->getMessage(),
            ]);

            // Un artículo incompleto sigue como estaba; uno que no se pudo retirar sigue publicado.
            if ($action !== self::DRAFT && $error->errorCode !== PublishException::VALIDATION) {
                $article->status = Article::STATUS_ERROR;
            }

            $deployment->failed_items++;
        }

        $record->finished_at = now();
        $record->save();

        $article->forceFill(['last_deployment_id' => $record->id, 'bulk_deployment_id' => null])->save();
        $this->articles->syncMeta($article);

        $deployment->done_items++;
        $deployment->files_count += $record->files_count;
        $deployment->save();

        $event = $error ? 'article.publish_failed' : match ($record->action) {
            'unpublish' => 'article.unpublished',
            'draft' => 'article.drafted',
            'update' => 'article.updated',
            default => 'article.published',
        };

        ActivityLogger::record($event, article: $article, details: array_filter([
            'action' => $record->action,
            'error_code' => $error?->errorCode,
            'error' => $error?->getMessage(),
        ]), userId: $deployment->triggered_by);
    }

    private function publish(FilesystemOperator $fs, Blog $blog, Article $article, Deployment $record): void
    {
        $json = $this->articles->assertPublishable($article);
        $html = $this->renderer->render($blog, $json);
        $hash = $this->renderer->hash($html);
        $this->storage->writeHtml($blog->id, $article->public_id, $html);

        $record->files_count += $this->publisher->uploadMedia($fs, $blog, $json);
        $this->publisher->place($fs, $article, $json, $html, $record);

        $this->storage->writePublishedJson($blog->id, $article->public_id, $json);
        $this->articles->syncLive($article, $json);

        $article->forceFill([
            'status' => Article::STATUS_PUBLISHED,
            'first_published_at' => $article->first_published_at ?? now(),
            'content_hash' => $hash,
            'published_hash' => $hash,
            'remote_state' => 'ok',
            'remote_checked_at' => now(),
        ])->save();
    }

    /** Pasar a borrador: sale de la web y se conserva en el panel, listo para volver a publicarse. */
    private function withdraw(FilesystemOperator $fs, Article $article, Deployment $record): void
    {
        if ($article->remote_path !== null) {
            $record->files_count += RemoteWriter::remove($fs, $article->remote_path) ? 1 : 0;
            $record->files_count += RemoteWriter::remove($fs, ArticleLocator::markdownFile($article->remote_path)) ? 1 : 0;

            // Si al volver a publicarlo cambia de categoría, la URL que tenía redirige a la nueva.
            // Mientras sea borrador no se escribe ninguna regla.
            $article->addRedirect(ArticleLocator::publicPath($article->remote_path, $article->slug));
        }

        $this->articles->clearLive($article);

        $article->forceFill([
            'status' => Article::STATUS_DRAFT,
            'remote_path' => null,
            'published_hash' => null,
            'remote_state' => null,
            'remote_checked_at' => null,
        ])->save();
    }

    private function remove(FilesystemOperator $fs, Article $article, Deployment $record): void
    {
        if ($article->remote_path !== null) {
            $record->files_count += RemoteWriter::remove($fs, $article->remote_path) ? 1 : 0;
            $record->files_count += RemoteWriter::remove($fs, ArticleLocator::markdownFile($article->remote_path)) ? 1 : 0;
        }

        $this->articles->clearLive($article);
        $article->forceFill(['status' => Article::STATUS_DRAFT, 'remote_path' => null, 'published_hash' => null])->save();
        $article->delete();
    }

    /** Reglas .htaccess, listado y sitemap según lo que hay publicado ahora; solo sube lo que cambió. */
    private function syncSite(FilesystemOperator $fs, Blog $blog, Deployment $deployment): void
    {
        $applied = $this->htaccess->apply($fs, $this->htaccess->buildBlock($blog));
        $deployment->files_count += $applied['changed'] ? 1 : 0;

        $this->listing->sync($fs, $blog, onChange: function () use ($deployment) {
            $deployment->files_count++;
        });
    }

    private function finalize(Blog $blog, Deployment $deployment): void
    {
        if ($blog->status !== Blog::STATUS_ACTIVE) {
            $blog->forceFill(['status' => Blog::STATUS_ACTIVE])->save();
        }

        // Primera referencia de la plantilla: a partir de aquí el panel avisa si cambia.
        if ($blog->template_hash === null) {
            $blog->forceFill(['template_hash' => TemplateFingerprint::for($blog)])->save();
        }

        $failed = $deployment->failed_items;

        ActivityLogger::record('blog.bulk_completed', $blog, details: [
            'bulk' => array_search($deployment->action, self::ACTIONS, true),
            'articles' => $deployment->done_items,
            'failed' => $failed,
            'files' => $deployment->files_count,
        ], userId: $deployment->triggered_by);

        $deployment->forceFill([
            'status' => $failed ? Deployment::STATUS_ERROR : Deployment::STATUS_OK,
            'error_code' => $failed ? PublishException::INCOMPLETE : null,
            'error_message' => $failed ? "{$failed} artículos no se pudieron procesar." : null,
            'finished_at' => now(),
        ])->save();
    }
}
