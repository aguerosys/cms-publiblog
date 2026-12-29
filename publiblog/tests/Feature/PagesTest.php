<?php

namespace Tests\Feature;

use App\Builder\DesignConflict;
use App\Builder\DesignRepository;
use App\Builder\PageRepository;
use App\Builder\Sanitizer;
use App\Exceptions\PublishException;
use App\Models\Article;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Design;
use App\Models\Page;
use App\Models\User;
use App\Services\ArticleService;
use App\Services\BlogRegenerator;
use App\Services\CategoryService;
use App\Services\ListingBuilder;
use App\Services\PagePublisher;
use App\Services\SlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\InteractsWithBlogs;
use Tests\TestCase;

/** Páginas del constructor: se crean, se editan con el mismo editor, se publican en /blog/{dirección}/ y se retiran. */
class PagesTest extends TestCase
{
    use InteractsWithBlogs, RefreshDatabase;

    private Blog $blog;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBlogs();
        $this->blog = $this->makeBlog();
        $this->user = $this->admin();
        $this->fakeVerification();
    }

    protected function tearDown(): void
    {
        $this->tearDownBlogs();
        parent::tearDown();
    }

    private function repo(): PageRepository
    {
        return app(PageRepository::class);
    }

    private function publisher(): PagePublisher
    {
        return app(PagePublisher::class);
    }

    /** El blog pasa a usar el constructor y sube sus archivos de diseño. */
    private function activateConstructor(): void
    {
        $designs = app(DesignRepository::class);
        $blog = $this->blog->fresh();
        $designs->saveDraft($blog, $designs->draft($blog), (int) (Design::where('blog_id', $blog->id)->value('lock_version') ?? 0));
        $designs->publish($this->blog->fresh(), $this->user->id);
        $regenerator = app(BlogRegenerator::class);
        $regenerator->runAll($regenerator->start($this->blog->fresh()));
        $this->blog = $this->blog->fresh();
    }

    private function makePage(string $title = 'Quiénes somos', ?string $slug = null): Page
    {
        return $this->repo()->create($this->blog->fresh(), $title, $slug);
    }

    private function remoteHas(string $path): bool
    {
        return is_file($this->remoteDir.'/'.$path);
    }

    private function remote(string $path): string
    {
        return file_get_contents($this->remoteDir.'/'.$path);
    }

    private function editor(Page $page, callable $change): array
    {
        $editor = $this->repo()->forEditor($page);
        $change($editor);

        return $editor;
    }

    public function test_a_new_page_starts_with_a_title_and_text_and_is_publishable(): void
    {
        $page = $this->makePage();

        $this->assertSame('quienes-somos', $page->slug);
        $this->assertSame(Page::STATUS_DRAFT, $page->status);
        $this->assertFalse($page->isLive());
        $this->assertSame([], $this->repo()->problems($page));

        $types = [];
        foreach ($page->draft['sections'] as $section) {
            foreach ($section['columns'] as $column) {
                foreach ($column['widgets'] as $widget) {
                    $types[] = $widget['type'];
                }
            }
        }
        $this->assertContains('page-title', $types);
        $this->assertContains('text', $types);
    }

    public function test_only_the_superadmin_manages_pages(): void
    {
        $page = $this->makePage();
        $editor = User::factory()->create(['role' => 'blog_user']);
        $editor->blogs()->attach($this->blog->id, ['role' => 'editor']);

        $this->actingAs($editor)->get(route('pages.index', $this->blog))->assertForbidden();
        $this->actingAs($editor)->get(route('pages.edit', [$this->blog, $page]))->assertForbidden();
        $this->actingAs($editor)->postJson(route('pages.publish', [$this->blog, $page]), ['lock_version' => 0])->assertForbidden();

        $this->actingAs($this->user)->get(route('pages.index', $this->blog))->assertOk()->assertSee('Quiénes somos');
        $this->actingAs($this->user)->get(route('pages.edit', [$this->blog, $page]))->assertOk()->assertSee('pb-boot', false);
    }

    public function test_pages_are_created_from_the_panel_and_slug_errors_come_back_to_the_form(): void
    {
        $this->actingAs($this->user)->post(route('pages.store', $this->blog), ['title' => 'Contacto'])
            ->assertRedirect(route('pages.edit', [$this->blog, Page::first()]));
        $this->assertSame('contacto', Page::first()->slug);

        $this->actingAs($this->user)->from(route('pages.index', $this->blog))
            ->post(route('pages.store', $this->blog), ['title' => 'Otra', 'slug' => 'contacto'])
            ->assertRedirect(route('pages.index', $this->blog))->assertSessionHasErrors('slug');
        $this->assertSame(1, Page::count());
    }

    public function test_a_page_address_cannot_collide_with_anything_in_the_blog(): void
    {
        Category::create(['blog_id' => $this->blog->id, 'slug' => 'cocina', 'name' => 'Cocina']);
        $article = app(ArticleService::class)->createDraft($this->blog->fresh());
        $article->forceFill(['slug' => 'receta-uno'])->save();
        $this->makePage('Contacto');

        foreach (['cocina' => 'categoría', 'receta-uno' => 'artículo', 'contacto' => 'Ya existe', 'index' => 'reservada', 'category' => 'reservada', 'Mala Direccion!!' => null] as $slug => $words) {
            try {
                $this->repo()->create($this->blog->fresh(), 'Otra', $slug);
                $this->assertNull($words, "«{$slug}» debía rechazarse");
            } catch (RuntimeException $e) {
                $this->assertNotNull($words);
                $this->assertStringContainsString($words, $e->getMessage());
            }
        }

        // El hueco de la categoría oculta (en el formato sin categoría) es el propio blog.
        $flat = $this->makeBlog(['name' => 'B', 'domain' => 'b.com', 'base_url' => 'https://b.com', 'url_format' => Blog::URL_FLAT]);
        $this->expectException(RuntimeException::class);
        $this->repo()->create($flat, 'Blog', $flat->hiddenCategorySlug());
    }

    public function test_categories_and_flat_articles_cannot_take_a_page_address(): void
    {
        $this->makePage('Contacto');

        $this->assertTrue(app(CategoryService::class)->collidesWithArticle($this->blog->fresh(), 'contacto'));
        $this->assertNotSame('contacto', app(CategoryService::class)->uniqueSlug($this->blog->fresh(), 'Contacto'));

        $this->actingAs($this->user)->post(route('categories.store', $this->blog), ['name' => 'Contacto', 'slug' => 'contacto'])
            ->assertSessionHasErrors('slug');

        $flat = $this->makeBlog(['name' => 'B', 'domain' => 'b.com', 'base_url' => 'https://b.com', 'url_format' => Blog::URL_FLAT]);
        $this->repo()->create($flat, 'Contacto');
        $slugs = app(SlugService::class);
        $this->assertTrue($slugs->isCategorySlug($flat, 'contacto'));
        $this->assertNotSame('contacto', $slugs->unique($flat, 'Contacto'));
        // Con la categoría en la dirección no chocan: el artículo vive en /blog/{categoria}/{slug}/.
        $this->assertFalse($slugs->isCategorySlug($this->blog->fresh(), 'contacto'));
    }

    public function test_the_draft_is_saved_cleaned_and_guarded_by_the_lock_version(): void
    {
        $page = $this->makePage();
        $editor = $this->editor($page, function (array &$e) {
            $e['meta']['title'] = 'Sobre nosotros';
            $e['meta']['slug'] = 'Sobre Nosotros';
            $e['meta']['meta_description'] = 'Quiénes somos y qué hacemos.';
            // Un listado de artículos no vale en una página: se descarta.
            $e['templates']['page']['sections'][1]['columns'][0]['widgets'][] = ['type' => 'post-grid', 'settings' => []];
        });

        $problems = $this->repo()->saveDraft($page, $editor, 0);

        $this->assertSame([], $problems);
        $page->refresh();
        $this->assertSame('Sobre nosotros', $page->title);
        $this->assertSame('sobre-nosotros', $page->slug);
        $this->assertSame(1, $page->lock_version);
        $this->assertStringNotContainsString('post-grid', json_encode($page->draft));

        $this->expectException(DesignConflict::class);
        $this->repo()->saveDraft($page, $editor, 0);
    }

    public function test_a_page_without_its_title_block_cannot_be_published(): void
    {
        $page = $this->makePage();
        $editor = $this->editor($page, function (array &$e) {
            $e['templates']['page']['sections'][0]['columns'][0]['widgets'] = [];
        });
        $this->repo()->saveDraft($page, $editor, 0);

        $this->assertNotSame([], $this->repo()->problems($page->refresh()));
    }

    public function test_the_save_endpoint_returns_conflicts_and_slug_errors_as_json(): void
    {
        $page = $this->makePage();
        $other = $this->makePage('Contacto');
        $url = route('pages.update', [$this->blog, $page]);
        $send = fn (array $editor, int $lock) => $this->actingAs($this->user)->putJson($url, ['payload' => base64_encode(json_encode($editor)), 'lock_version' => $lock]);

        $bad = $this->editor($page, function (array &$e) use ($other) { $e['meta']['slug'] = $other->slug; });
        $send($bad, 0)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Ya existe'));

        $ok = $this->editor($page, function (array &$e) { $e['meta']['title'] = 'Nuevo título'; });
        $send($ok, 0)->assertOk()->assertJsonPath('lockVersion', 1)->assertJsonPath('design.meta.title', 'Nuevo título');
        $send($ok, 0)->assertStatus(409);
    }

    public function test_publishing_puts_the_page_on_the_server_with_its_styles_and_in_the_sitemap(): void
    {
        $this->activateConstructor();
        $page = $this->makePage('Quiénes somos');
        $editor = $this->editor($page, function (array &$e) {
            $e['templates']['page']['sections'][0]['columns'][0]['widgets'][1]['style']['desktop']['color'] = '#ff0000';
            $e['meta']['meta_description'] = 'Somos un equipo.';
        });
        $this->repo()->saveDraft($page, $editor, 0);

        $this->publisher()->publish($page->refresh(), $this->user);

        $page->refresh();
        $this->assertTrue($page->isLive());
        $this->assertSame(Page::STATUS_PUBLISHED, $page->status);
        $this->assertNotNull($page->published_at);
        $this->assertSame(1, $page->versions()->count());

        $html = $this->remote('quienes-somos.html');
        $this->assertStringContainsString('<meta name="blog-page-id" content="'.$page->id.'">', $html);
        $this->assertStringContainsString('<h1>Quiénes somos</h1>', $html);
        $this->assertStringContainsString('content="Somos un equipo."', $html);
        $this->assertStringContainsString('rel="canonical" href="https://cliente-a.com/blog/quienes-somos/"', $html);
        $this->assertStringContainsString('#ff0000', $html, 'los estilos propios de la página van en la misma página');
        $this->assertMatchesRegularExpression('#href="/blog/_assets/design-[0-9a-f]{8}\.css"#', $html);
        $this->assertStringContainsString('"@type":"WebPage"', str_replace(' ', '', $html));
        $this->assertStringNotContainsString('<?php', $html);

        $this->assertStringContainsString('https://cliente-a.com/blog/quienes-somos/', $this->remote('sitemap.xml'));

        // El servidor la sirve como /blog/quienes-somos/ (la regla genérica del .htaccess), sin tocarlo.
        $this->assertSame(200, \Illuminate\Support\Facades\Http::get('https://cliente-a.com/blog/quienes-somos/')->status());
    }

    public function test_a_noindex_page_is_published_but_stays_out_of_the_sitemap(): void
    {
        $this->activateConstructor();
        $page = $this->makePage('Aviso legal');
        $this->repo()->saveDraft($page, $this->editor($page, function (array &$e) { $e['meta']['noindex'] = true; }), 0);

        $this->publisher()->publish($page->refresh(), $this->user);

        $this->assertStringContainsString('noindex', $this->remote('aviso-legal.html'));
        $this->assertStringNotContainsString('/aviso-legal/', $this->remote('sitemap.xml'));
    }

    public function test_the_blog_must_use_the_constructor_to_publish_a_page(): void
    {
        $page = $this->makePage();

        try {
            $this->publisher()->publish($page, $this->user);
            $this->fail('debía rechazar la publicación');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('constructor', $e->getMessage());
        }

        $this->assertFalse($page->refresh()->isLive());
        $this->assertFalse($this->remoteHas('quienes-somos.html'));

        $this->actingAs($this->user)->postJson(route('pages.publish', [$this->blog, $page]), ['lock_version' => $page->lock_version])
            ->assertStatus(422)->assertJsonPath('problems.0', fn ($m) => str_contains($m, 'constructor'));
    }

    public function test_the_publish_endpoint_rejects_a_stale_editor_and_redirects_to_the_list_on_success(): void
    {
        $this->activateConstructor();
        $page = $this->makePage();
        $url = route('pages.publish', [$this->blog, $page]);

        $this->actingAs($this->user)->postJson($url, ['lock_version' => 5])->assertStatus(409);
        $this->actingAs($this->user)->postJson($url, ['lock_version' => 0])->assertOk()->assertJsonPath('redirect', route('pages.index', $this->blog));
        $this->assertTrue($this->remoteHas('quienes-somos.html'));
    }

    public function test_the_address_of_a_live_page_cannot_change_but_it_can_after_unpublishing(): void
    {
        $this->activateConstructor();
        $page = $this->makePage();
        $this->publisher()->publish($page, $this->user);

        $page->refresh();
        $this->repo()->saveDraft($page, $this->editor($page, function (array &$e) { $e['meta']['slug'] = 'otra-direccion'; $e['meta']['title'] = 'Nosotros'; }), $page->lock_version);
        $page->refresh();
        $this->assertSame('quienes-somos', $page->slug);
        $this->assertSame('Nosotros', $page->title);
        $this->assertTrue($page->hasUnpublishedChanges());

        // Lo publicado no cambia hasta publicar de nuevo.
        $this->assertStringContainsString('<h1>Quiénes somos</h1>', $this->remote('quienes-somos.html'));

        $this->publisher()->unpublish($page, $this->user);
        $page->refresh();
        $this->repo()->saveDraft($page, $this->editor($page, function (array &$e) { $e['meta']['slug'] = 'otra-direccion'; }), $page->lock_version);
        $this->assertSame('otra-direccion', $page->refresh()->slug);
    }

    public function test_unpublishing_removes_the_file_and_the_sitemap_entry_but_keeps_the_draft(): void
    {
        $this->activateConstructor();
        $page = $this->makePage();
        $this->publisher()->publish($page, $this->user);
        $this->assertTrue($this->remoteHas('quienes-somos.html'));

        $this->publisher()->unpublish($page->refresh(), $this->user);

        $this->assertFalse($this->remoteHas('quienes-somos.html'));
        $this->assertStringNotContainsString('quienes-somos', $this->remote('sitemap.xml'));
        $page->refresh();
        $this->assertFalse($page->isLive());
        $this->assertNotNull($page->draft);
    }

    public function test_deleting_a_live_page_takes_it_off_the_server(): void
    {
        $this->activateConstructor();
        $page = $this->makePage();
        $this->publisher()->publish($page, $this->user);

        $this->actingAs($this->user)->delete(route('pages.destroy', [$this->blog, $page]))->assertRedirect(route('pages.index', $this->blog));

        $this->assertFalse($this->remoteHas('quienes-somos.html'));
        $this->assertSame(0, Page::count());
    }

    public function test_a_failed_verification_rolls_the_page_back_and_cleans_the_server(): void
    {
        $this->activateConstructor();
        $this->blog->forceFill(['verify_http' => true])->save();
        $page = $this->makePage();
        $this->fakeVerification(500);

        try {
            $this->publisher()->publish($page->refresh(), $this->user);
            $this->fail('debía fallar la verificación');
        } catch (PublishException $e) {
            $this->assertSame(PublishException::VERIFY, $e->errorCode);
        }

        $page->refresh();
        $this->assertFalse($page->isLive());
        $this->assertNotNull($page->last_error);
        $this->assertSame(0, $page->versions()->count(), 'el historial solo guarda lo que llegó a la web');
        $this->assertFalse($this->remoteHas('quienes-somos.html'), 'el servidor no se queda con una página a medias');

        // Reintentar, ya con el servidor bien, funciona y limpia el error.
        $this->fakeVerification();
        $this->publisher()->publish($page->refresh(), $this->user);
        $this->assertNull($page->refresh()->last_error);
        $this->assertTrue($this->remoteHas('quienes-somos.html'));
    }

    public function test_publishing_a_new_design_regenerates_the_live_pages(): void
    {
        $this->activateConstructor();
        $page = $this->makePage();
        $this->publisher()->publish($page, $this->user);
        $before = $this->remote('quienes-somos.html');

        $designs = app(DesignRepository::class);
        $design = $designs->draft($this->blog->fresh());
        $design['theme']['colorAccent'] = '#123456';
        $designs->saveDraft($this->blog->fresh(), $design, (int) Design::where('blog_id', $this->blog->id)->value('lock_version'));
        $designs->publish($this->blog->fresh(), $this->user->id);
        $regenerator = app(BlogRegenerator::class);
        $regenerator->runAll($regenerator->start($this->blog->fresh()));

        $after = $this->remote('quienes-somos.html');
        $this->assertNotSame($before, $after, 'la página enlaza el CSS nuevo del diseño');
        $this->assertStringContainsString('#123456', file_get_contents($this->remoteDir.'/'.$this->cssLink($after)));
    }

    public function test_a_page_that_cannot_be_generated_keeps_its_last_good_copy(): void
    {
        $this->activateConstructor();
        $page = $this->makePage();
        $this->publisher()->publish($page, $this->user);
        $good = $this->remote('quienes-somos.html');

        // Lo publicado queda ilegible para el generador: la página no se retira de la web.
        Page::whereKey($page->id)->update(['published' => json_encode(['title' => 'X', 'slug' => 'quienes-somos', 'sections' => 'roto'])]);
        $files = app(ListingBuilder::class)->build($this->blog->fresh());

        $this->assertArrayHasKey('quienes-somos.html', $files);
        $this->assertNotSame('', $files['quienes-somos.html']);
        $this->assertSame($good, $this->remote('quienes-somos.html'));
    }

    public function test_pages_are_not_generated_when_the_blog_leaves_the_constructor(): void
    {
        $this->activateConstructor();
        $page = $this->makePage();
        $this->publisher()->publish($page, $this->user);

        app(DesignRepository::class)->deactivate($this->blog->fresh());
        $regenerator = app(BlogRegenerator::class);
        $regenerator->runAll($regenerator->start($this->blog->fresh()));

        $this->assertFalse($this->remoteHas('quienes-somos.html'));
        $this->assertTrue($page->refresh()->isLive(), 'se conserva en el CMS y vuelve al reactivar el constructor');
    }

    public function test_duplicating_creates_an_unpublished_copy_with_another_address(): void
    {
        $page = $this->makePage();

        $this->actingAs($this->user)->post(route('pages.duplicate', [$this->blog, $page]))->assertRedirect();

        $copy = Page::where('id', '!=', $page->id)->first();
        $this->assertSame('Copia de Quiénes somos', $copy->title);
        $this->assertSame('copia-de-quienes-somos', $copy->slug);
        $this->assertFalse($copy->isLive());
        $this->assertSame($page->draft['sections'], $copy->draft['sections']);
    }

    public function test_an_earlier_publication_can_be_recovered_as_the_draft(): void
    {
        $this->activateConstructor();
        $page = $this->makePage();
        $this->publisher()->publish($page, $this->user);
        $page->refresh();
        $this->repo()->saveDraft($page, $this->editor($page, function (array &$e) { $e['meta']['title'] = 'Título cambiado'; }), $page->lock_version);
        $this->publisher()->publish($page->refresh(), $this->user);
        $this->assertSame(2, $page->versions()->count());

        $this->actingAs($this->user)->postJson(route('pages.restore', [$this->blog, $page]), ['number' => 1])
            ->assertOk()->assertJsonPath('design.meta.title', 'Quiénes somos');

        $this->assertSame('Quiénes somos', $page->refresh()->title);
        $this->assertStringContainsString('Título cambiado', $this->remote('quienes-somos.html'), 'recuperar no publica solo');
    }

    public function test_the_page_preview_uses_the_editor_content(): void
    {
        $page = $this->makePage();
        $editor = $this->editor($page, function (array &$e) { $e['meta']['title'] = 'Título en vivo'; });

        $this->actingAs($this->user)->postJson(route('pages.preview', [$this->blog, $page]), ['payload' => base64_encode(json_encode($editor))])
            ->assertOk()->assertJsonPath('html', fn ($h) => str_contains($h, 'Título en vivo') && str_contains($h, 'data-pb-node'));
    }

    public function test_the_page_editor_never_sees_article_only_blocks(): void
    {
        $schema = \App\Builder\Schema::forEditor();

        $this->assertSame('page', $schema['pageTemplate']);
        $this->assertContains('page', $schema['widgets']['page-title']['in']);
        $this->assertNotContains('page', $schema['widgets']['post-grid']['in']);
        $this->assertNotContains('page', $schema['widgets']['post-content']['in']);
        $this->assertContains('page', $schema['widgets']['text']['in']);
    }

    /** Ruta del CSS del diseño que enlaza una página. */
    private function cssLink(string $html): string
    {
        $this->assertSame(1, preg_match('#href="/blog/(_assets/design-[0-9a-f]{8}\.css)"#', $html, $m));

        return $m[1];
    }
}
