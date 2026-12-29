<?php

namespace App\Services;

use App\Builder\PageRepository;
use App\Builder\Schema;
use App\Exceptions\PublishException;
use App\Models\Blog;
use App\Models\Page;
use App\Models\User;
use App\Services\Remote\RemoteErrorMapper;
use App\Services\Remote\RemoteFilesystemFactory;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use League\Flysystem\FilesystemOperator;
use RuntimeException;
use Throwable;

/**
 * Publica y retira las páginas del constructor.
 *
 * Una página publicada es un archivo más del conjunto que genera `ListingBuilder` (`{slug}.html`): publicar es
 * guardar lo publicado en la base de datos y sincronizar el blog; retirar es quitarla del conjunto, y la
 * sincronización borra el archivo del servidor. Así las regeneraciones (diseño nuevo, plantilla, forzar) la
 * mantienen al día sin tocar nada más.
 *
 * Si el servidor falla, lo guardado en la base de datos vuelve a como estaba: lo que dice el panel es siempre lo
 * que hay en la web (o lo que habrá en la próxima sincronización) y se puede reintentar sin riesgo.
 */
class PagePublisher
{
    public function __construct(
        private RemoteFilesystemFactory $remote,
        private PageRepository $pages,
        private ListingBuilder $listing,
        private ArticlePublisher $articles,
    ) {
    }

    /**
     * @return list<string> problemas que impiden publicar (vacío = se puede)
     */
    public function blockers(Page $page): array
    {
        $blog = $page->blog;
        $problems = [];

        if ($blog->template === null || $blog->template !== Schema::TEMPLATE) {
            $problems[] = 'El blog no usa el constructor visual: publica el diseño del blog primero.';
        }

        if (! $blog->canPublish()) {
            $problems[] = 'El blog no puede publicar ahora (revisa la conexión en su ficha).';
        }

        return [...$problems, ...$this->pages->problems($page)];
    }

    /** Publica la página (o su cambio) en la web. */
    public function publish(Page $page, ?User $user = null): Page
    {
        $problems = $this->blockers($page);

        if ($problems !== []) {
            throw new RuntimeException(implode(' ', $problems));
        }

        $wasLive = $page->isLive();

        $this->locked($page->blog, function (FilesystemOperator $fs) use ($page, $user) {
            $before = $page->only(['published', 'status', 'published_at', 'last_error']);

            $version = null;

            DB::transaction(function () use ($page, $user, &$version) {
                $page->forceFill([
                    'published' => $this->pages->snapshot($page),
                    'status' => Page::STATUS_PUBLISHED,
                    'published_at' => now(),
                    'last_error' => null,
                ])->save();
                $this->pages->remember($page, $user?->id);
                $version = $page->versions()->orderByDesc('number')->value('id');
            });

            try {
                $this->listing->sync($fs, $page->blog);
                $this->verify($page);
            } catch (Throwable $e) {
                $this->rollback($page, $before, $fs, $e, $version);

                throw $e;
            }
        });

        ActivityLogger::record($wasLive ? 'page.updated' : 'page.published', $page->blog, details: ['page' => $page->id, 'url' => $page->url()], subject: $page->title, userId: $user?->id);

        return $page->refresh();
    }

    /** Retira la página de la web; el borrador se conserva. */
    public function unpublish(Page $page, ?User $user = null): Page
    {
        if (! $page->isLive()) {
            return $page;
        }

        $this->locked($page->blog, function (FilesystemOperator $fs) use ($page) {
            $before = $page->only(['published', 'status', 'published_at', 'last_error']);

            $page->forceFill(['published' => null, 'status' => Page::STATUS_DRAFT, 'published_at' => null, 'last_error' => null])->save();

            try {
                $this->listing->sync($fs, $page->blog);
            } catch (Throwable $e) {
                $this->rollback($page, $before, $fs, $e);

                throw $e;
            }
        });

        ActivityLogger::record('page.unpublished', $page->blog, details: ['page' => $page->id], subject: $page->title, userId: $user?->id);

        return $page->refresh();
    }

    /** Borra la página; si está en la web, la retira antes. */
    public function delete(Page $page, ?User $user = null): void
    {
        $this->unpublish($page, $user);

        $blog = $page->blog;
        $title = $page->title;
        $id = $page->id;

        $page->delete();

        ActivityLogger::record('page.deleted', $blog, details: ['page' => $id], subject: $title, userId: $user?->id);
    }

    /**
     * Ejecuta el trabajo con el blog bloqueado y conectado. Los fallos de conexión se traducen a un mensaje
     * entendible y, si hace falta, el blog queda marcado (credenciales o huella).
     *
     * @param  callable(FilesystemOperator): void  $work
     */
    private function locked(Blog $blog, callable $work): void
    {
        @set_time_limit((int) config('publiblog.publish.time_limit'));

        $lock = Cache::lock("blog:{$blog->id}", (int) config('publiblog.publish.lock_ttl'));
        $acquired = false;

        try {
            $this->articles->guardBlog($blog);

            try {
                $lock->block((int) config('publiblog.publish.lock_wait'));
                $acquired = true;
            } catch (LockTimeoutException $e) {
                throw PublishException::make(PublishException::LOCK_TIMEOUT, null, $e);
            }

            $work($this->remote->make($blog->fresh()));
        } catch (RuntimeException $e) {
            // Los problemas de validación ya llevan un mensaje en español, listo para mostrar.
            if (! $e instanceof PublishException && $this->isOwn($e)) {
                throw $e;
            }

            throw $this->translate($blog, $e);
        } catch (Throwable $e) {
            throw $this->translate($blog, $e);
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    private function isOwn(RuntimeException $e): bool
    {
        return get_class($e) === RuntimeException::class;
    }

    private function translate(Blog $blog, Throwable $e): PublishException
    {
        $error = RemoteErrorMapper::map($e);

        if (! in_array($error->errorCode, [PublishException::VALIDATION, PublishException::LOCK_TIMEOUT], true)) {
            $this->articles->logFailure($blog, null, $error, $e);
        }

        $this->articles->applyBlogStatus($blog, $error);

        return $error;
    }

    /**
     * Devuelve la base de datos a como estaba y vuelve a sincronizar el servidor, para que no se quede con una
     * versión a medias. Si la sincronización también falla se anota: la próxima la corrige.
     *
     * @param  array<string,mixed>  $before
     */
    private function rollback(Page $page, array $before, FilesystemOperator $fs, Throwable $cause, ?int $version = null): void
    {
        $failure = RemoteErrorMapper::map($cause);

        $page->forceFill($before)->forceFill(['last_error' => $failure->getMessage()])->save();

        // El historial guarda lo publicado de verdad: la entrada de este intento se quita.
        if ($version !== null) {
            $page->versions()->whereKey($version)->delete();
        }

        try {
            $this->listing->sync($fs, $page->blog);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Comprueba que la dirección pública responde con esta página. */
    private function verify(Page $page): void
    {
        $blog = $page->blog;

        if (! $blog->verify_http) {
            return;
        }

        $url = $page->url($blog).'?_pb='.time();

        try {
            $response = Http::timeout((int) config('publiblog.publish.verify_timeout'))
                ->withUserAgent('Publiblog/1.0 (verificación de publicación)')
                ->get($url);
        } catch (Throwable $e) {
            throw PublishException::make(PublishException::VERIFY, '('.$page->url($blog).' no responde)', $e);
        }

        if ($response->status() !== 200) {
            throw PublishException::make(PublishException::VERIFY, "(HTTP {$response->status()})");
        }

        if (! str_contains($response->body(), '<meta name="blog-page-id" content="'.$page->id.'">')) {
            throw PublishException::make(PublishException::VERIFY, '(la dirección responde, pero no es esta página: ¿hay algo más con esa dirección?)');
        }

        if ($blog->ssi_enabled && str_contains($response->body(), '<!--#include')) {
            throw PublishException::make(PublishException::VERIFY, '(el servidor no está ejecutando las inclusiones SSI: la página saldría sin cabecera ni pie)');
        }
    }
}
