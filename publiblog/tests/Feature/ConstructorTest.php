<?php

namespace Tests\Feature;

use App\Builder\DesignRepository;
use App\Builder\PageImporter;
use App\Builder\Sanitizer;
use App\Jobs\PublishArticle;
use App\Models\Article;
use App\Models\Blog;
use App\Models\Deployment;
use App\Models\Design;
use App\Models\User;
use App\Services\ArticleService;
use App\Services\BlogRegenerator;
use App\Services\SsiManager;
use App\Services\TemplateValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractsWithBlogs;
use Tests\TestCase;

/** Constructor visual: diseño guardado como datos, publicado y convertido en las páginas del blog. */
class ConstructorTest extends TestCase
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

    private function published(string $title, int $day, string $body = '<h2>Uno</h2><p>x</p><h2>Dos</h2><p>y</p>'): Article
    {
        $service = app(ArticleService::class);
        $article = $service->createDraft($this->blog->fresh());
        $service->save($article, $this->chooseCategory($this->blog, 'cocina') + [
            'title' => $title, 'body_html' => $body,
            'published_at' => sprintf('2026-11-%02dT09:00', $day), 'version' => $article->version,
        ]);
        PublishArticle::dispatchSync($article->id);

        return $article->fresh();
    }

    private function remote(string $path): string
    {
        return file_get_contents($this->remoteDir.'/'.$path);
    }

    private function designs(): DesignRepository
    {
        return app(DesignRepository::class);
    }

    private function design(): array
    {
        return $this->designs()->draft($this->blog->fresh());
    }

    private function payload(array $design): string
    {
        return base64_encode(json_encode($design));
    }

    private function save(array $design, int $lock = 0): TestResponse
    {
        return $this->actingAs($this->user)->putJson(route('design.update', $this->blog), ['payload' => $this->payload($design), 'lock_version' => $lock]);
    }

    private function publishDesign(?array $design = null): void
    {
        $lock = Design::where('blog_id', $this->blog->id)->value('lock_version') ?? 0;
        $this->designs()->saveDraft($this->blog->fresh(), $design ?? $this->design(), (int) $lock);
        $this->designs()->publish($this->blog->fresh(), $this->user->id);
    }

    private function regenerate(): Deployment
    {
        $regenerator = app(BlogRegenerator::class);

        return $regenerator->runAll($regenerator->start($this->blog->fresh()));
    }

    /** El nombre del CSS que enlaza una página. */
    private function cssOf(string $html): string
    {
        $this->assertSame(1, preg_match('#href="/blog/(_assets/design-[0-9a-f]{8}\.css)"#', $html, $m), 'la página enlaza su CSS');

        return $m[1];
    }

    /** Todos los bloques de una plantilla, por referencia, para modificarlos en las pruebas. */
    private function mapWidgets(array $design, string $template, callable $change): array
    {
        foreach ($design['templates'][$template]['sections'] as &$section) {
            foreach ($section['columns'] as &$column) {
                $column['widgets'] = array_values(array_filter(array_map($change, $column['widgets'])));
            }
        }

        return $design;
    }

    public function test_the_default_design_passes_the_template_validator(): void
    {
        $this->assertSame([], app(TemplateValidator::class)->validate('constructor'));
        $this->assertSame([], app(Sanitizer::class)->problems($this->design()));
    }

    public function test_the_sanitizer_keeps_only_what_the_schema_allows(): void
    {
        $clean = app(Sanitizer::class)->normalize([
            'theme' => ['colorText' => 'red;}body{display:none', 'fontBody' => 'Arial;background:url(x)', 'contentWidth' => '900',
                'css' => 'a{}</style><script>x</script>', 'stylesheets' => "https://x.com/a.css\njavascript:alert(1)", 'inventado' => 1],
            'templates' => ['post' => ['sections' => [['id' => '"><script>', 'settings' => ['tag' => 'script'], 'columns' => [[
                'style' => ['desktop' => ['color' => '#fff', 'fontSize' => '2rem', 'width' => 'calc(1px)', 'backgroundImage' => 'x") ;a{', 'noexiste' => '1']],
                'widgets' => [
                    ['type' => 'button', 'settings' => ['url' => 'javascript:alert(1)', 'variant' => 'raro', 'text' => 'Ir']],
                    ['type' => 'html', 'settings' => ['code' => '<?php echo 1; ?><!--#exec cmd="ls" --><p>ok</p>']],
                    ['type' => 'post-grid'], // no vale en un artículo
                    ['type' => 'no-existe'],
                ],
            ]]]]]],
        ]);

        $this->assertSame('', $clean['theme']['colorText']);
        $this->assertSame('', $clean['theme']['fontBody']);
        $this->assertSame('900px', $clean['theme']['contentWidth']);
        $this->assertStringNotContainsString('</', $clean['theme']['css']);
        $this->assertSame(['https://x.com/a.css'], $clean['theme']['stylesheets']);
        $this->assertArrayNotHasKey('inventado', $clean['theme']);

        $section = $clean['templates']['post']['sections'][0];
        $this->assertMatchesRegularExpression('/^n[a-z0-9]{4,16}$/', $section['id']);
        $this->assertSame('div', $section['settings']['tag']);
        $this->assertSame(['color' => '#fff', 'fontSize' => '2rem'], $section['columns'][0]['style']['desktop']);

        $widgets = $section['columns'][0]['widgets'];
        $this->assertSame(['button', 'html'], array_column($widgets, 'type'));
        $this->assertSame('', $widgets[0]['settings']['url']);
        $this->assertSame('solid', $widgets[0]['settings']['variant']);
        $this->assertStringNotContainsString('<?', $widgets[1]['settings']['code']);
        $this->assertStringNotContainsString('<!--#', $widgets[1]['settings']['code']);

        $this->assertSame($clean, app(Sanitizer::class)->normalize($clean), 'normalizar dos veces da lo mismo');
    }

    public function test_it_reports_what_prevents_publishing(): void
    {
        $design = $this->mapWidgets($this->design(), 'post', fn ($w) => $w['type'] === 'post-title' ? null : $w);
        $design['templates']['footer']['sections'][0]['columns'][0]['widgets'][] = ['type' => 'html', 'settings' => ['code' => '<div><h1>Marca</h1>']];

        $problems = app(Sanitizer::class)->problems(app(Sanitizer::class)->normalize($design));
        $all = implode("\n", $problems);

        $this->assertStringContainsString('falta el bloque «Título del artículo»', $all);
        $this->assertStringContainsString('no puede llevar <h1>', $all);
        $this->assertStringContainsString('las etiquetas <div> no están equilibradas', $all);
    }

    public function test_publishing_a_design_regenerates_the_pages_with_it(): void
    {
        $article = $this->published('Mi receta', 3);
        $this->assertStringNotContainsString('pb-body', $this->remote('cocina/mi-receta.html'));

        $this->publishDesign();
        $blog = $this->blog->fresh();
        $this->assertSame('constructor', $blog->template);
        $this->assertSame('demoblog', Design::where('blog_id', $blog->id)->value('previous_template'));

        $deployment = $this->regenerate();
        $this->assertSame(Deployment::STATUS_OK, $deployment->status);
        $this->assertSame(0, $deployment->failed_items);

        $page = $this->remote('cocina/mi-receta.html');
        $this->assertStringContainsString('<body class="pb-body pb-post">', $page);
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $page));
        $this->assertStringContainsString('<h1>Mi receta</h1>', $page);
        $this->assertStringContainsString('<meta name="blog-article-id" content="'.$article->public_id.'">', $page);
        $this->assertStringContainsString('<link rel="canonical" href="https://cliente-a.com/blog/cocina/mi-receta/">', $page);
        $this->assertStringContainsString('application/ld+json', $page);
        $this->assertStringContainsString('type="text/markdown"', $page);
        $this->assertStringContainsString('<h2 id="uno">Uno</h2>', $page);
        $this->assertStringContainsString('href="#dos"', $page);
        $this->assertStringContainsString('pb-w-post-content', $page);
        $this->assertStringNotContainsString('data-pb-node', $page, 'las marcas del editor no se publican');

        $css = $this->remote($this->cssOf($page));
        $this->assertStringContainsString('.pb-ndef', $css);
        $this->assertStringContainsString('--pb-accent:#4f46e5', $css);

        $list = $this->remote('index.html');
        $this->assertStringContainsString('<h1>Cliente A</h1>', $list);
        $this->assertStringContainsString('href="https://cliente-a.com/blog/cocina/mi-receta/"', $list);
        $this->assertSame($this->cssOf($page), $this->cssOf($list));
        $this->assertStringContainsString('<h1>Cocina</h1>', $this->remote('cocina/index.html'));
    }

    public function test_a_new_publication_keeps_the_previous_css_for_pages_not_yet_regenerated(): void
    {
        $this->published('Uno', 1);
        $this->publishDesign();
        $this->regenerate();
        $first = $this->cssOf($this->remote('cocina/uno.html'));

        $design = $this->design();
        $design['theme']['colorAccent'] = '#ff0000';
        $this->publishDesign($design);
        $this->regenerate();
        $second = $this->cssOf($this->remote('cocina/uno.html'));

        $this->assertNotSame($first, $second);
        $this->assertStringContainsString('--pb-accent:#ff0000', $this->remote($second));
        $this->assertFileExists($this->remoteDir.'/'.$first);
        $this->assertSame([1, 2], Design::first()->versions()->orderBy('number')->pluck('number')->all());
    }

    public function test_an_article_published_with_the_builder_uses_the_published_design_not_the_draft(): void
    {
        $this->publishDesign();

        $design = $this->design();
        $design['templates']['footer']['sections'][0]['columns'][0]['widgets'][0]['settings']['html'] = '<p>SOLO EN BORRADOR</p>';
        $this->designs()->saveDraft($this->blog->fresh(), $design, 1);

        $this->published('Nuevo', 2);

        $page = $this->remote('cocina/nuevo.html');
        $this->assertStringContainsString('pb-body', $page);
        $this->assertStringNotContainsString('SOLO EN BORRADOR', $page);
        $this->assertFileExists($this->remoteDir.'/'.$this->cssOf($page));
    }

    public function test_free_html_is_published_as_written_and_text_is_escaped(): void
    {
        $this->published('Peligro <b>"</b>', 1);
        $design = $this->design();
        $widgets = &$design['templates']['header']['sections'][0]['columns'][0]['widgets'];
        $widgets[] = ['type' => 'html', 'settings' => ['code' => '<div class="mia"><script>var a={b:{c:1}};</script></div>']];
        $widgets[] = ['type' => 'heading', 'settings' => ['text' => '<script>alert(1)</script>']];

        $this->save($design)->assertOk()->assertJson(['problems' => []]);
        $this->actingAs($this->user)->postJson(route('design.publish', $this->blog), ['lock_version' => 1])->assertOk();
        $this->regenerate();

        $page = $this->remote('index.html');
        $this->assertStringContainsString('<div class="mia"><script>var a={b:{c:1}};</script></div>', $page);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $page);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $page);
    }

    public function test_the_editor_saves_and_detects_a_conflict(): void
    {
        $design = $this->design();
        $design['theme']['titleSuffix'] = '| Marca';

        $this->save($design)->assertOk()->assertJson(['lockVersion' => 1]);
        $this->save($design, 0)->assertStatus(409);
        $this->save($design, 1)->assertOk()->assertJson(['lockVersion' => 2]);
        $this->actingAs($this->user)->putJson(route('design.update', $this->blog), ['payload' => 'no-es-un-diseño', 'lock_version' => 2])->assertStatus(422);

        $this->assertSame('demoblog', $this->blog->fresh()->template, 'guardar no publica nada');
    }

    public function test_publishing_from_the_editor_checks_the_design_and_queues_the_regeneration(): void
    {
        Queue::fake();
        $broken = $this->mapWidgets($this->design(), 'archive', fn ($w) => $w['type'] === 'pagination' ? null : $w);
        $this->save($broken)->assertOk();

        $this->actingAs($this->user)->postJson(route('design.publish', $this->blog), ['lock_version' => 1])
            ->assertStatus(422)->assertJsonFragment(['message' => 'No se puede publicar todavía.']);
        $this->assertSame('demoblog', $this->blog->fresh()->template);

        $this->save($this->designs()->published($this->blog), 1)->assertOk();
        $this->actingAs($this->user)->postJson(route('design.publish', $this->blog), ['lock_version' => 2])
            ->assertOk()->assertJson(['redirect' => route('blogs.show', $this->blog)]);

        $this->assertSame('constructor', $this->blog->fresh()->template);
        $this->assertDatabaseHas('deployments', ['blog_id' => $this->blog->id, 'action' => 'regenerate', 'status' => 'queued']);
    }

    public function test_the_preview_renders_the_draft_with_editor_marks_without_saving_it(): void
    {
        $this->published('Real', 4);
        $design = $this->design();
        $design['theme']['colorAccent'] = '#00ff00';
        $request = fn (array $extra) => $this->actingAs($this->user)->postJson(route('design.preview', $this->blog), $extra + ['payload' => $this->payload($design)]);

        $post = $request(['active' => 'post', 'page' => 'post'])->assertOk()->json('html');
        $this->assertStringContainsString('data-pb-kind="widget"', $post);
        $this->assertStringContainsString('<h1>Real</h1>', $post);
        $this->assertStringContainsString('--pb-accent:#00ff00', $post);

        $list = $request(['active' => 'archive', 'page' => 'archive', 'category' => 'cocina'])->assertOk()->json('html');
        $this->assertStringContainsString('<h1>Cocina</h1>', $list);
        $this->assertStringContainsString('pb-pages', $list);

        $this->assertDatabaseCount('designs', 0);
    }

    public function test_the_preview_works_in_a_blog_without_articles(): void
    {
        $html = $this->actingAs($this->user)->postJson(route('design.preview', $this->blog), ['payload' => $this->payload($this->design()), 'active' => 'archive', 'page' => 'archive'])
            ->assertOk()->json('html');

        $this->assertStringContainsString('Artículo de ejemplo 1', $html);
    }

    public function test_the_builder_screen_is_only_for_the_superadmin(): void
    {
        $this->actingAs($this->user)->get(route('design.edit', $this->blog))->assertOk()->assertSee('pb-boot', false);

        $editor = User::factory()->create(['role' => 'blog_user']);
        $editor->blogs()->attach($this->blog->id, ['role' => 'editor']);
        $this->actingAs($editor)->get(route('design.edit', $this->blog))->assertForbidden();
        $this->actingAs($editor)->putJson(route('design.update', $this->blog), [])->assertForbidden();
    }

    public function test_images_uploaded_to_the_design_reach_the_server(): void
    {
        $url = $this->actingAs($this->user)->post(route('design.media.store', $this->blog), ['image' => UploadedFile::fake()->image('Mi Logo.png', 120, 40)], ['Accept' => 'application/json'])
            ->assertOk()->json('url');

        $this->assertMatchesRegularExpression('#^/blog/_assets/media/[0-9a-f]{8}-Mi-Logo\.png$#', $url);
        $this->actingAs($this->user)->get(route('design.media', [$this->blog, basename($url)]))->assertOk();
        $this->actingAs($this->user)->get(route('design.media', [$this->blog, '..%2F.env']))->assertNotFound();

        $design = $this->design();
        $design['templates']['header']['sections'][0]['columns'][0]['widgets'][0]['settings']['src'] = $url;
        $this->publishDesign($design);
        $this->published('Con logo', 1);

        $this->assertFileExists($this->remoteDir.'/'.substr($url, strlen('/blog/')));
        $this->assertStringContainsString('<img src="'.$url.'"', $this->remote('cocina/con-logo.html'));
    }

    public function test_it_works_with_shared_header_and_footer(): void
    {
        $this->publishDesign();
        $this->published('Uno', 1);
        $result = app(SsiManager::class)->enable($this->blog->fresh(), $this->user);
        $this->assertTrue($result['ok'], $result['message']);
        $this->regenerate();

        $this->assertStringContainsString('<!--#include virtual="/blog/_inc/header.html" -->', $this->remote('cocina/uno.html'));
        $this->assertStringContainsString('pb-menu', $this->remote('_inc/header.html'));
        $this->assertStringContainsString('© Cliente A', $this->remote('_inc/footer.html'));
    }

    public function test_a_previous_publication_can_be_recovered_and_the_old_template_restored(): void
    {
        Queue::fake();
        $this->publishDesign();
        $design = $this->design();
        $design['theme']['colorAccent'] = '#ff0000';
        $this->publishDesign($design);

        $this->actingAs($this->user)->postJson(route('design.restore', $this->blog), ['number' => 1])->assertOk()
            ->assertJsonPath('design.theme.colorAccent', '#4f46e5');
        $this->assertSame('#ff0000', $this->designs()->published($this->blog->fresh())['theme']['colorAccent'], 'recuperar no publica');

        $this->actingAs($this->user)->post(route('design.deactivate', $this->blog))->assertRedirect(route('blogs.show', $this->blog));
        $this->assertSame('demoblog', $this->blog->fresh()->template);
        $this->assertDatabaseCount('designs', 1);
        $this->actingAs($this->user)->get(route('blogs.show', $this->blog))->assertOk()->assertSee('Abrir el constructor');
    }

    public function test_an_imported_header_is_published_as_in_the_clients_web(): void
    {
        $design = $this->design();
        $design['theme']['colorAccent'] = '';
        $design['templates']['header']['sections'] = [['settings' => ['full' => true], 'columns' => [['widgets' => [
            ['type' => 'html', 'settings' => ['code' => '<header class="cab"><a href="/">Marca</a></header>']],
        ]]]]];
        $this->publishDesign($design);
        $this->published('Uno', 1);

        $page = $this->remote('cocina/uno.html');
        $this->assertMatchesRegularExpression('#<body class="pb-body pb-post">\s*<header class="cab"><a href="/">Marca</a></header>\s*<main>#', $page);

        $css = $this->remote($this->cssOf($page));
        $this->assertStringNotContainsString('.pb-w a{', $css);
        $this->assertStringNotContainsString(':where(.pb-w:not(.pb-w-html)) a{', $css, 'sin color principal no se pintan los enlaces');
    }

    public function test_a_wrapper_opened_in_the_header_and_closed_in_the_footer_is_valid(): void
    {
        $design = $this->design();
        $section = fn (string $code) => [['settings' => ['full' => true], 'columns' => [['widgets' => [['type' => 'html', 'settings' => ['code' => $code]]]]]]];
        $design['templates']['header']['sections'] = $section('<div class="pagina"><header>x</header>');
        $design['templates']['footer']['sections'] = $section('<footer>y</footer></div>');
        $design['theme']['headerOffset'] = '90';
        $this->save($design)->assertOk()->assertJson(['problems' => []]);
        $this->publishDesign($design);
        $this->published('Uno', 1);

        $page = $this->remote('cocina/uno.html');
        $this->assertMatchesRegularExpression('#<div class="pagina"><header>x</header>\s*<main>.*</main>\s*<footer>y</footer></div>#s', $page);
        $this->assertStringContainsString('body.pb-body>main{padding-top:90px}', $this->remote($this->cssOf($page)));

        // Si la cabecera lleva envoltorios del constructor, la etiqueta abierta sí rompería la página.
        $design['templates']['header']['sections'][0]['style'] = ['desktop' => ['background' => '#fff']];
        $problems = app(Sanitizer::class)->problems(app(Sanitizer::class)->normalize($design));
        $this->assertStringContainsString('las etiquetas <div> no están equilibradas', implode("\n", $problems));
    }

    public function test_a_page_of_the_clients_web_is_split_into_styles_header_and_footer(): void
    {
        $html = '<!doctype html><html><head><link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=X&amp;display=swap">'
            .'<link rel="icon" href="/favicon.png"><style>.a{color:red}</style><script src="a.js"></script>'
            .'<script type="application/ld+json">{"@type":"Product"}</script></head><body class="x">'
            .'<svg><symbol id="i"></symbol></svg><header><a href="contacto.html">Contacto</a><img src="../img/logo.png"></header>'
            .'<main><h1>Una página</h1></main><footer><a href="#arriba">Arriba</a><a href="https://otra.com/">Otra</a></footer><script src="app.js"></script></body></html>';

        $result = app(PageImporter::class)->import($this->blog, $html);

        $this->assertSame(['https://cliente-a.com/styles.css', 'https://fonts.googleapis.com/css2?family=X&display=swap'], $result['stylesheets']);
        $this->assertSame('/favicon.png', $result['favicon']);
        $this->assertSame('.a{color:red}', $result['css']);
        $this->assertSame('<script src="https://cliente-a.com/a.js"></script>', $result['headHtml']);
        $this->assertStringStartsWith('<svg>', $result['header']);
        $this->assertStringContainsString('href="https://cliente-a.com/contacto.html"', $result['header']);
        $this->assertStringContainsString('src="https://cliente-a.com/img/logo.png"', $result['header']);
        $this->assertStringContainsString('href="#arriba"', $result['footer']);
        $this->assertStringContainsString('src="https://cliente-a.com/app.js"', $result['footer']);
        $this->assertStringNotContainsString('<h1>', $result['header'].$result['footer']);

        $this->actingAs($this->user)->postJson(route('design.import', $this->blog), ['payload' => base64_encode($html)])->assertOk()->assertJson($result);
        $this->actingAs($this->user)->postJson(route('design.import', $this->blog), ['payload' => base64_encode('<p>suelto</p>')])->assertStatus(422);
    }
}
