<?php

namespace Tests\Feature;

use App\Exceptions\PublishException;
use App\Jobs\PublishArticle;
use App\Jobs\RunBulkArticles;
use App\Models\Activity;
use App\Models\Article;
use App\Models\Blog;
use App\Models\Deployment;
use App\Models\User;
use App\Services\ArticleService;
use App\Services\BlogRegenerator;
use App\Services\BulkArticles;
use App\Services\PublishDispatcher;
use App\Services\Remote\RemoteFilesystemFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToWriteFile;
use Tests\Support\InteractsWithBlogs;
use Tests\TestCase;

/** Listado de artículos ordenable y acciones masivas: publicar, pasar a borrador y eliminar. */
class BulkArticlesTest extends TestCase
{
    use InteractsWithBlogs, RefreshDatabase;

    private Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBlogs();
        $this->blog = $this->makeBlog();
        $this->fakeVerification();
    }

    protected function tearDown(): void
    {
        $this->tearDownBlogs();
        parent::tearDown();
    }

    private function draft(string $title, int $day = 1, bool $withCategory = true, ?Blog $blog = null): Article
    {
        $blog ??= $this->blog;
        $service = app(ArticleService::class);
        $article = $service->createDraft($blog);
        $service->save($article, ($withCategory ? $this->chooseCategory($blog) : []) + [
            'title' => $title, 'body_html' => "<p>Cuerpo de {$title}</p>", 'excerpt' => "Extracto de {$title}",
            'published_at' => sprintf('2026-11-%02dT09:00', $day), 'version' => $article->version,
        ]);

        return $article->fresh();
    }

    private function published(string $title, int $day = 1): Article
    {
        $article = $this->draft($title, $day);
        PublishArticle::dispatchSync($article->id);

        return $article->fresh();
    }

    /** Envía el formulario del listado (la cola de las pruebas se ejecuta en el momento). */
    private function bulk(string $action, array $articles, ?User $user = null, array $extra = [])
    {
        return $this->actingAs($user ?? $this->admin())->post(route('articles.bulk', $this->blog), $extra + [
            'bulk_action' => $action,
            'ids' => array_map(fn (Article $a) => $a->id, $articles),
        ]);
    }

    private function exists(string $path): bool
    {
        return is_file($this->remoteDir.'/'.$path);
    }

    private function remote(string $path): string
    {
        return file_get_contents($this->remoteDir.'/'.$path);
    }

    private function operation(): Deployment
    {
        return Deployment::whereNull('article_id')->where('action', 'like', 'bulk_%')->latest('id')->firstOrFail();
    }

    // ───────── ordenar ─────────

    public function test_list_can_be_sorted_by_id_title_status_and_date_in_both_directions(): void
    {
        $this->draft('Bananas', 20);
        $this->published('Álamo', 5);
        $this->draft('Cerezas', 10);
        $untitled = app(ArticleService::class)->createDraft($this->blog); // sin título ni fecha

        $titles = fn (array $query) => $this->actingAs($this->admin())
            ->get(route('articles.index', ['blog' => $this->blog] + $query))
            ->assertOk()->viewData('articles')->getCollection()->map(fn (Article $a) => $a->title ?? '(sin)')->all();

        $this->assertSame(['(sin)', 'Cerezas', 'Álamo', 'Bananas'], $titles([]));
        $this->assertSame(['Bananas', 'Álamo', 'Cerezas', '(sin)'], $titles(['sort' => 'id', 'dir' => 'asc']));
        // La ordenación ignora acentos y mayúsculas; lo que no tiene valor va al final en los dos sentidos.
        $this->assertSame(['Álamo', 'Bananas', 'Cerezas', '(sin)'], $titles(['sort' => 'title']));
        $this->assertSame(['Cerezas', 'Bananas', 'Álamo', '(sin)'], $titles(['sort' => 'title', 'dir' => 'desc']));
        $this->assertSame(['Bananas', 'Cerezas', 'Álamo', '(sin)'], $titles(['sort' => 'date']));
        $this->assertSame(['Álamo', 'Cerezas', 'Bananas', '(sin)'], $titles(['sort' => 'date', 'dir' => 'asc']));
        $this->assertSame('Álamo', $titles(['sort' => 'status', 'dir' => 'desc'])[0]);
        $this->assertSame('Álamo', $titles(['sort' => 'status'])[3]);
        $this->assertNotNull($untitled->id);
    }

    public function test_sort_keeps_the_filter_and_ignores_unknown_values(): void
    {
        $this->draft('Uno');

        $html = $this->actingAs($this->admin())
            ->get(route('articles.index', ['blog' => $this->blog, 'status' => 'draft', 'sort' => 'title']))
            ->assertOk()->getContent();

        $this->assertStringContainsString(e(route('articles.index', ['blog' => $this->blog, 'status' => 'draft', 'sort' => 'title', 'dir' => 'desc'])), $html);
        $this->assertStringContainsString(e(route('articles.index', ['blog' => $this->blog, 'status' => 'published', 'sort' => 'title'])), $html);
        $this->assertStringContainsString('aria-sort="ascending"', $html);

        $this->actingAs($this->admin())
            ->get(route('articles.index', $this->blog).'?sort=password&dir=;drop&status[]=x')
            ->assertOk()->assertViewHas('sort', 'id')->assertViewHas('dir', 'desc');
    }

    // ───────── publicar ─────────

    public function test_bulk_publish_uploads_the_articles_and_updates_the_site(): void
    {
        $a = $this->draft('Uno', 1);
        $b = $this->draft('Dos', 2);

        $this->bulk('publish', [$a, $b])->assertRedirect(route('articles.index', $this->blog))
            ->assertSessionHas('status', 'En cola para publicar: 2.');

        foreach ([$a->fresh(), $b->fresh()] as $article) {
            $this->assertSame(Article::STATUS_PUBLISHED, $article->status);
            $this->assertNull($article->bulk_deployment_id);
            $this->assertNotNull($article->first_published_at);
            $this->assertTrue($this->exists($article->remote_path));
            $this->assertSame('publish', $article->lastDeployment->action);
            $this->assertStringContainsString($article->title, $this->remote('index.html'));
            $this->assertStringContainsString($article->publicPath(), $this->remote('sitemap.xml'));
        }

        $this->assertTrue($this->exists('.htaccess'));
        $operation = $this->operation();
        $this->assertSame(Deployment::STATUS_OK, $operation->status);
        $this->assertSame([2, 2, 0], [$operation->total_items, $operation->done_items, $operation->failed_items]);
        $this->assertSame(2, Activity::where('event', 'article.published')->count());
        $this->assertSame(1, Activity::where('event', 'blog.bulk_completed')->count());
    }

    public function test_incomplete_article_stays_draft_and_does_not_stop_the_rest(): void
    {
        $bad = $this->draft('Sin categoría', 1, withCategory: false);
        $good = $this->draft('Completo', 2);

        $this->bulk('publish', [$bad, $good]);

        $this->assertSame(Article::STATUS_DRAFT, $bad->fresh()->status);
        $this->assertNull($bad->fresh()->bulk_deployment_id);
        $this->assertSame(Article::STATUS_PUBLISHED, $good->fresh()->status);
        $this->assertSame(Deployment::STATUS_ERROR, $this->operation()->status);
        $this->assertSame(1, $this->operation()->failed_items);

        $this->actingAs($this->admin())->get(route('articles.index', $this->blog))
            ->assertSee('terminada con errores')->assertSee('Sin categoría')->assertSee('categoría (elige al menos una', false);
    }

    public function test_publishing_skips_what_is_already_published(): void
    {
        $a = $this->published('Ya está');
        $before = Deployment::count();

        $this->bulk('publish', [$a])->assertSessionHas('status', 'Sin cambios porque ya estaban publicados: 1.');

        $this->assertSame($before, Deployment::count());
    }

    public function test_first_publication_of_an_imported_entry_redirects_its_wordpress_url(): void
    {
        $a = $this->draft('Importada');
        $path = "{$this->blog->id}/articles/{$a->shard()}/{$a->public_id}.json";
        $json = json_decode(Storage::disk('blogs')->get($path), true);
        $json['import'] = ['source' => 'wordpress', 'wp_id' => '9', 'url' => 'https://cliente-a.com/blog/url-vieja/'];
        Storage::disk('blogs')->put($path, json_encode($json));
        $a->forceFill(['import_publish' => true])->save();

        $this->bulk('publish', [$a]);

        $this->assertContains('url-vieja', $a->fresh()->redirects);
        $this->assertFalse($a->fresh()->import_publish);
        $this->assertStringContainsString('RewriteRule ^url-vieja/?$', $this->remote('.htaccess'));
    }

    // ───────── pasar a borrador ─────────

    public function test_bulk_draft_removes_from_the_site_but_keeps_the_article(): void
    {
        $a = $this->published('Fuera', 1);
        $b = $this->published('Queda', 2);
        $file = $a->remote_path;
        $path = $a->publicPath();

        $this->bulk('draft', [$a])->assertSessionHas('status', 'En cola para pasar a borrador: 1.');

        $a->refresh();
        $this->assertSame(Article::STATUS_DRAFT, $a->status);
        $this->assertNull($a->remote_path);
        $this->assertNull($a->live_summary);
        $this->assertNotNull($a->first_published_at); // la URL sigue fijada
        $this->assertNull($a->deleted_at);
        $this->assertFalse($this->exists($file));
        $this->assertStringNotContainsString('Fuera', $this->remote('index.html'));
        $this->assertStringNotContainsString($path, $this->remote('sitemap.xml'));
        $this->assertStringContainsString('Queda', $this->remote('index.html'));
        $this->assertTrue($this->exists($b->remote_path));
        $this->assertSame('draft', $a->lastDeployment->action);
        $this->assertSame(1, Activity::where('event', 'article.drafted')->count());

        // Se puede volver a publicar y recupera la misma URL, sin redirigirse a sí mismo.
        $this->bulk('publish', [$a]);
        $a->refresh();
        $this->assertSame($file, $a->remote_path);
        $this->assertTrue($this->exists($file));
        $this->assertSame([], $a->redirects);
        $this->assertSame('update', $a->lastDeployment->action);
    }

    public function test_url_of_a_withdrawn_article_redirects_if_it_returns_in_another_category(): void
    {
        $a = $this->published('Mudanza');
        $old = $a->publicPath();
        $this->bulk('draft', [$a]);

        $service = app(ArticleService::class);
        $a->refresh();
        $service->save($a, $this->chooseCategory($this->blog, 'recetas') + [
            'title' => 'Mudanza', 'body_html' => '<p>x</p>', 'version' => $a->version,
        ]);
        $this->bulk('publish', [$a]);

        $a->refresh();
        $this->assertStringStartsWith('recetas/', $a->remote_path);
        $this->assertContains($old, $a->redirects);
        $this->assertStringContainsString('RewriteRule ^'.$old.'/?$', $this->remote('.htaccess'));
    }

    // ───────── eliminar ─────────

    public function test_bulk_delete_removes_published_articles_and_drafts(): void
    {
        $live = $this->published('Publicado', 1);
        $draft = $this->draft('Borrador', 2);
        $file = $live->remote_path;

        $this->bulk('delete', [$live, $draft])
            ->assertSessionHas('status', 'En cola para eliminar: 1. Eliminados: 1.');

        $this->assertSoftDeleted($live);
        $this->assertSoftDeleted($draft);
        $this->assertFalse($this->exists($file));
        $this->assertStringNotContainsString('Publicado', $this->remote('index.html'));
        $this->assertNotNull(Article::withTrashed()->find($live->id)->deleted_at);
        $this->assertSame(2, Activity::where('event', 'article.unpublished')->count());
        $this->assertFileExists(Storage::disk('blogs')->path("{$this->blog->id}/articles/{$live->shard()}/{$live->public_id}.json"));
    }

    public function test_deleting_drafts_needs_neither_connection_nor_queue(): void
    {
        $this->blog->update(['status' => Blog::STATUS_PENDING]);
        $a = $this->draft('Uno');
        Queue::fake();

        $this->bulk('delete', [$a])->assertSessionHas('status', 'Eliminados: 1.');

        $this->assertSoftDeleted($a);
        Queue::assertNothingPushed();
    }

    // ───────── selección, permisos y protecciones ─────────

    public function test_select_all_applies_to_the_filter_but_not_to_articles_created_later(): void
    {
        $this->published('Publicado');
        $a = $this->draft('Uno');
        $b = $this->draft('Dos');
        $maxId = $b->id;
        $later = $this->draft('Creado después');

        $this->bulk('delete', [], extra: ['all' => '1', 'status' => 'draft', 'max_id' => $maxId])
            ->assertRedirect(route('articles.index', ['blog' => $this->blog, 'status' => 'draft']));

        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);
        $this->assertNotSoftDeleted($later);
        $this->assertSame(2, Article::count());
    }

    public function test_work_is_split_into_batches_that_each_leave_the_site_consistent(): void
    {
        config(['publiblog.bulk_batch' => 2]);
        $articles = [$this->draft('A1', 1), $this->draft('A2', 2), $this->draft('A3', 3)];
        Queue::fake();
        $this->bulk('publish', $articles);
        Queue::assertPushed(RunBulkArticles::class, 1);

        $bulk = app(BulkArticles::class);
        $operation = $this->operation();
        $this->assertSame(Deployment::STATUS_QUEUED, $operation->status);
        $this->assertTrue(PublishDispatcher::isBusy($articles[2]->fresh()));

        $this->assertTrue($bulk->runBatch($operation));
        $this->assertSame(2, $operation->fresh()->done_items);
        $this->assertStringContainsString('A2', $this->remote('index.html'));
        $this->assertStringNotContainsString('A3', $this->remote('index.html'));

        $this->assertFalse($bulk->runBatch($operation->fresh()));
        $this->assertSame(Deployment::STATUS_OK, $operation->fresh()->status);
        $this->assertStringContainsString('A3', $this->remote('index.html'));
    }

    public function test_articles_in_a_running_operation_are_protected(): void
    {
        $a = $this->draft('Uno');
        $b = $this->published('Dos');
        Queue::fake();
        $this->bulk('publish', [$a]);

        // No se puede eliminar ni publicar suelto lo que la operación está a punto de tratar…
        $this->actingAs($this->admin())->delete(route('articles.destroy', [$this->blog, $a]))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted($a);

        // …ni lanzar otra acción masiva sobre el servidor mientras tanto, ni regenerar el blog.
        $this->bulk('draft', [$b])->assertSessionHas('error');
        $this->assertSame(Article::STATUS_PUBLISHED, $b->fresh()->status);
        $this->assertTrue(app(BlogRegenerator::class)->isRunning($this->blog));

        $this->bulk('delete', [$a])->assertSessionHas('status', 'Omitidos por tener otra operación en curso: 1.');

        $this->actingAs($this->admin())->get(route('articles.edit', [$this->blog, $a]))
            ->assertOk()->assertSee('acción masiva en curso');
        $this->actingAs($this->admin())->get(route('articles.index', $this->blog))
            ->assertOk()->assertSee('Publicación masiva')->assertSee('data-autorefresh', false)->assertSee('En cola');
    }

    public function test_connection_problem_aborts_and_frees_the_pending_articles(): void
    {
        $a = $this->draft('Uno');
        Queue::fake();
        $this->bulk('publish', [$a]);
        $this->blog->update(['status' => Blog::STATUS_HOSTKEY_CHANGED]);

        $this->assertFalse(app(BulkArticles::class)->runBatch($operation = $this->operation()));

        $this->assertSame(Deployment::STATUS_ERROR, $operation->fresh()->status);
        $this->assertSame('blocked', $operation->fresh()->error_code);
        $this->assertSame(Article::STATUS_DRAFT, $a->fresh()->status);
        $this->assertNull($a->fresh()->bulk_deployment_id);
        $this->assertFalse(app(BlogRegenerator::class)->isRunning($this->blog));
    }

    public function test_busy_blog_makes_the_batch_wait_instead_of_failing(): void
    {
        $a = $this->draft('Uno');
        Queue::fake();
        $this->bulk('publish', [$a]);
        config(['publiblog.publish.lock_wait' => 0]);
        $lock = Cache::lock("blog:{$this->blog->id}", 30);
        $this->assertTrue($lock->get());

        try {
            app(BulkArticles::class)->runBatch($this->operation());
            $this->fail('Debía lanzar LOCK_TIMEOUT');
        } catch (PublishException $e) {
            $this->assertSame(PublishException::LOCK_TIMEOUT, $e->errorCode);
        }

        $this->assertSame(Deployment::STATUS_QUEUED, $this->operation()->status);
        $this->assertNotNull($a->fresh()->bulk_deployment_id);
        $lock->release();
    }

    /** El «servidor» rechaza escribir o borrar las rutas que contengan $needle. */
    private function failOn(string $needle): void
    {
        $dir = $this->remoteDir;

        $this->app->bind(RemoteFilesystemFactory::class, fn () => new class($dir, $needle) extends RemoteFilesystemFactory {
            public function __construct(private string $dir, private string $needle)
            {
            }

            public function make(Blog $blog): FilesystemOperator
            {
                return new Filesystem(new class($this->dir, $this->needle) extends LocalFilesystemAdapter {
                    public function __construct(string $dir, private string $needle)
                    {
                        parent::__construct($dir);
                    }

                    public function write(string $path, string $contents, Config $config): void
                    {
                        if (str_contains($path, $this->needle)) {
                            throw UnableToWriteFile::atLocation($path, 'Permission denied');
                        }

                        parent::write($path, $contents, $config);
                    }

                    public function delete(string $path): void
                    {
                        if (str_contains($path, $this->needle)) {
                            throw UnableToDeleteFile::atLocation($path, 'Permission denied');
                        }

                        parent::delete($path);
                    }
                });
            }
        });
    }

    private function restoreServer(): void
    {
        $this->app->bind(RemoteFilesystemFactory::class, fn () => new RemoteFilesystemFactory());
    }

    public function test_failed_publication_marks_only_that_article(): void
    {
        $a = $this->draft('Terco', 1);
        $b = $this->draft('Normal', 2);
        $this->failOn('terco');

        $this->bulk('publish', [$a, $b]);

        $this->assertSame(Article::STATUS_ERROR, $a->fresh()->status);
        $this->assertNull($a->fresh()->bulk_deployment_id);
        $this->assertSame('permission', $a->fresh()->lastDeployment->error_code);
        $this->assertSame(Article::STATUS_PUBLISHED, $b->fresh()->status);
        $this->assertStringNotContainsString('Terco', $this->remote('index.html'));
    }

    public function test_failed_removal_keeps_the_article_published_and_retry_withdraws_it(): void
    {
        $a = $this->published('Terco', 1);
        $b = $this->published('Normal', 2);
        $this->failOn('terco');

        $this->bulk('draft', [$a, $b]);

        $this->assertSame(Article::STATUS_PUBLISHED, $a->fresh()->status);
        $this->assertNotNull($a->fresh()->remote_path);
        $this->assertSame(['draft', 'error'], [$a->fresh()->lastDeployment->action, $a->fresh()->lastDeployment->status]);
        $this->assertStringContainsString('Terco', $this->remote('index.html'));
        $this->assertSame(Article::STATUS_DRAFT, $b->fresh()->status);

        // Reintentar un «paso a borrador» retira el artículo (no lo vuelve a publicar).
        $this->restoreServer();
        $this->actingAs($this->admin())->get(route('articles.edit', [$this->blog, $a]))->assertSee('Reintentar');
        $this->actingAs($this->admin())->post(route('articles.retry', [$this->blog, $a]))
            ->assertRedirect(route('articles.edit', [$this->blog, $a]));

        $this->assertSame(Article::STATUS_DRAFT, $a->fresh()->status);
        $this->assertNull($a->fresh()->remote_path);
    }

    public function test_failed_deletion_keeps_the_article_and_retry_deletes_it(): void
    {
        $a = $this->published('Terco');
        $this->failOn('terco');

        $this->bulk('delete', [$a]);

        $this->assertNotSoftDeleted($a);
        $this->assertSame(Article::STATUS_ERROR, $a->fresh()->status);

        $this->restoreServer();
        $this->actingAs($this->admin())->post(route('articles.retry', [$this->blog, $a]));

        $this->assertSoftDeleted($a);
    }

    public function test_validation_of_the_request(): void
    {
        $a = $this->draft('Uno');

        $this->bulk('publish', [])->assertSessionHas('error', 'Selecciona al menos un artículo.');
        $this->bulk('borrar-todo', [$a])->assertSessionHas('error');
        $this->bulk('delete', [], extra: ['all' => '1'])->assertSessionHas('status', 'No había nada que cambiar.');
        $this->assertNotSoftDeleted($a);
    }

    public function test_users_only_act_on_their_own_blogs(): void
    {
        $other = $this->makeBlog(['name' => 'Cliente B', 'domain' => 'cliente-b.com', 'base_url' => 'https://cliente-b.com']);
        $foreign = $this->draft('Ajeno', 1, blog: $other);
        $user = User::factory()->create(['role' => 'blog_user']);
        $this->blog->users()->attach($user, ['role' => 'editor']);

        // Un ID de otro blog metido en el formulario no se toca…
        $this->bulk('delete', [$foreign], $user)->assertSessionHas('status', 'No había nada que cambiar.');
        // …y sin acceso al blog no se puede enviar nada.
        $this->actingAs($user)->post(route('articles.bulk', $other), ['bulk_action' => 'delete', 'ids' => [$foreign->id]])
            ->assertStatus(404);

        $this->assertNotNull(Article::withoutGlobalScopes()->find($foreign->id));
        $this->assertNull(Article::withoutGlobalScopes()->find($foreign->id)->deleted_at);

        // En el suyo sí puede.
        $own = $this->draft('Propio');
        $this->bulk('delete', [$own], $user);
        $this->assertSoftDeleted($own);
    }
}
