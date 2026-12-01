<?php

namespace Tests\Feature;

use App\Jobs\PublishArticle;
use App\Models\Article;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Deployment;
use App\Services\ArticleService;
use App\Services\BlogRegenerator;
use App\Services\BlogVerifier;
use App\Services\CategoryService;
use App\Services\Import\WordPressImporter;
use App\Services\SlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithBlogs;
use Tests\TestCase;

/** Formato de URL sin categoría (/blog/{slug}): paso desde /blog/{categoria}/{slug} y migración desde WordPress. */
class FlatUrlTest extends TestCase
{
    use InteractsWithBlogs, RefreshDatabase;

    private Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBlogs();
        $this->blog = $this->makeBlog(['posts_per_page' => 2]);
        $this->fakeVerification();
    }

    protected function tearDown(): void
    {
        $this->tearDownBlogs();
        parent::tearDown();
    }

    private function draft(string $title, int $day = 1, string $category = 'blog', ?string $body = null): Article
    {
        $service = app(ArticleService::class);
        $article = $service->createDraft($this->blog->fresh());
        $service->save($article, $this->chooseCategory($this->blog, $category) + [
            'title' => $title, 'body_html' => $body ?? "<p>Cuerpo de {$title}</p>",
            'published_at' => sprintf('2026-11-%02dT09:00', $day), 'version' => $article->version,
        ]);

        return $article->fresh();
    }

    private function published(string $title, int $day = 1, string $category = 'blog', ?string $body = null): Article
    {
        $article = $this->draft($title, $day, $category, $body);
        PublishArticle::dispatchSync($article->id);

        return $article->fresh();
    }

    private function remote(string $path): string
    {
        return file_get_contents($this->remoteDir.'/'.$path);
    }

    private function exists(string $path): bool
    {
        return file_exists($this->remoteDir.'/'.$path);
    }

    private function formData(array $overrides = []): array
    {
        return $overrides + [
            'name' => $this->blog->name, 'domain' => $this->blog->domain, 'base_url' => $this->blog->base_url,
            'remote_dir' => $this->blog->remote_dir, 'locale' => 'es', 'timezone' => 'Europe/Madrid', 'template' => 'demoblog',
            'posts_per_page' => 2, 'sftp_auth' => 'local', 'verify_http' => '0', 'url_format' => 'flat',
        ];
    }

    private function toFlat(): void
    {
        $this->blog->update(['url_format' => Blog::URL_FLAT]);
        $this->blog->refresh();
    }

    private function regenerate(): Deployment
    {
        $regenerator = app(BlogRegenerator::class);

        return $regenerator->runAll($regenerator->start($this->blog->fresh()));
    }

    public function test_switching_the_format_and_regenerating_moves_every_article_with_redirects(): void
    {
        $first = $this->published('Primero', 1);
        $second = $this->published('Segundo', 2, 'blog',
            '<p><a href="/blog/blog/primero">uno</a> <a href="https://cliente-a.com/blog/blog/primero/#parte">dos</a> '
            .'<a href="/blog/blog/no-existe">tres</a> <a href="https://otra.com/blog/blog/primero">cuatro</a></p>');
        $third = $this->published('Tercero', 3, 'ventas');
        $this->assertSame('blog/primero.html', $first->remote_path);
        $this->assertTrue($this->exists('blog/index.html'));

        $this->actingAs($this->admin())->put(route('blogs.update', $this->blog), $this->formData())
            ->assertRedirect(route('blogs.show', $this->blog))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Regenerar blog'));
        $this->assertNotNull($this->blog->fresh()->pages_stale_at);

        $d = $this->regenerate();

        $this->assertSame(Deployment::STATUS_OK, $d->status, (string) $d->error_message);
        $this->assertNull($this->blog->fresh()->pages_stale_at);

        // Archivos en la raíz; no queda rastro de la carpeta «blog» y «ventas» conserva solo su listado.
        foreach ([$first, $second, $third] as $article) {
            $article->refresh();
            $this->assertSame($article->slug.'.html', $article->remote_path);
            $this->assertTrue($this->exists($article->remote_path));
            $this->assertSame('https://cliente-a.com/blog/'.$article->slug.'/', $article->setRelation('blog', $this->blog->fresh())->url());
        }
        $this->assertFalse($this->exists('blog'));
        $this->assertFalse($this->exists('ventas/tercero.html'));
        $this->assertTrue($this->exists('ventas/index.html'));

        // Redirecciones desde las direcciones anteriores.
        $htaccess = $this->remote('.htaccess');
        $this->assertStringContainsString('RewriteRule ^blog/primero/?$ https://cliente-a.com/blog/primero/ [R=301,L]', $htaccess);
        $this->assertStringContainsString('RewriteRule ^ventas/tercero/?$ https://cliente-a.com/blog/tercero/ [R=301,L]', $htaccess);

        // Canónica, datos estructurados, listado y sitemap con la dirección nueva; la categoría «blog» no se ve.
        $page = $this->remote('primero.html');
        $this->assertStringContainsString('<link rel="canonical" href="https://cliente-a.com/blog/primero/">', $page);
        $this->assertStringNotContainsString('/blog/blog', $page);
        $all = $this->remote('index.html').$this->remote('pagina/2/index.html').$this->remote('sitemap.xml').$this->remote('ventas/index.html');
        $this->assertStringNotContainsString('/blog/blog', $all);
        $this->assertStringContainsString('https://cliente-a.com/blog/tercero/', $all);
        $this->assertStringContainsString('https://cliente-a.com/blog/ventas/', $this->remote('sitemap.xml'));

        // Los enlaces entre artículos apuntan directos; lo que no es un artículo propio no se toca.
        $links = $this->remote('segundo.html');
        $this->assertStringContainsString('href="/blog/primero/"', $links);
        $this->assertStringContainsString('href="https://cliente-a.com/blog/primero/#parte"', $links);
        $this->assertStringContainsString('href="/blog/blog/no-existe"', $links);
        $this->assertStringContainsString('href="https://otra.com/blog/blog/primero"', $links);

        // La comprobación del servidor no encuentra diferencias.
        $verify = app(BlogVerifier::class);
        $this->assertSame(0, $verify->runAll($verify->start($this->blog->fresh()))->failed_items);
    }

    public function test_switching_back_restores_the_category_folders_and_redirects(): void
    {
        $this->toFlat();
        $a = $this->published('Vuelta', 1, 'ventas');
        $this->assertSame('vuelta.html', $a->remote_path);

        $this->blog->update(['url_format' => Blog::URL_CATEGORY]);
        $this->regenerate();

        $a->refresh();
        $this->assertSame('ventas/vuelta.html', $a->remote_path);
        $this->assertFalse($this->exists('vuelta.html'));
        $this->assertSame(['vuelta'], $a->redirects);
        $this->assertStringNotContainsString('category/', $this->remote('.htaccess'));
    }

    public function test_new_publications_use_the_flat_address_and_pass_the_url_check(): void
    {
        $this->blog->update(['url_format' => Blog::URL_FLAT, 'verify_http' => true]);

        $a = $this->published('Directo', 1);

        $this->assertSame(Article::STATUS_PUBLISHED, $a->status, (string) $a->lastDeployment?->error_message);
        $this->assertSame('directo.html', $a->remote_path);
        $this->assertSame([], $a->redirects ?? []);
        $this->assertStringNotContainsString('RewriteRule ^directo', $this->remote('.htaccess'));
        $this->assertStringContainsString('RewriteRule ^category/(?:[^/]+/)*([a-z0-9-]+)/?$ https://cliente-a.com/blog/$1/ [R=301,L]', $this->remote('.htaccess'));
    }

    public function test_a_slug_that_starts_with_six_digits_is_not_mistaken_for_an_old_article(): void
    {
        $this->toFlat();

        $a = $this->published('150000 clientes', 1);

        $this->assertSame('150000-clientes.html', $a->remote_path);
        $this->assertSame('150000-clientes', $a->publicPath());
        $this->assertStringContainsString('https://cliente-a.com/blog/150000-clientes/', $this->remote('sitemap.xml'));
        $this->assertStringNotContainsString('^clientes', $this->remote('.htaccess'));
    }

    public function test_articles_and_categories_cannot_share_an_address(): void
    {
        $this->toFlat();
        $this->chooseCategory($this->blog, 'ventas');
        $slugs = app(SlugService::class);

        // Un título igual a una categoría recibe un sufijo; «blog» (el propio blog) tampoco vale.
        $this->assertSame('ventas-2', $this->draft('Ventas', 1)->slug);
        $this->assertSame('blog-2', $this->draft('Blog', 2)->slug);
        $this->assertTrue($slugs->isCategorySlug($this->blog, 'ventas'));

        // Una categoría nueva no puede pisar un artículo, pero «blog» sí se puede crear.
        $this->draft('Marketing', 3);
        $this->actingAs($this->admin())->post(route('categories.store', $this->blog), ['name' => 'X', 'slug' => 'marketing'])
            ->assertSessionHasErrors('slug');
        $this->assertSame('marketing-2', app(CategoryService::class)->uniqueSlug($this->blog, 'Marketing'));

        // El editor no deja escribir el slug de una categoría.
        $a = $this->draft('Libre', 4);
        $this->actingAs($this->admin())->put(route('articles.update', [$this->blog, $a]), [
            'title' => 'Libre', 'slug' => 'ventas', 'version' => $a->version, 'action' => 'draft',
        ])->assertSessionHasErrors('slug');

        // Con la categoría en la URL no hay conflicto.
        $this->blog->update(['url_format' => Blog::URL_CATEGORY]);
        $this->assertFalse($slugs->isCategorySlug($this->blog->fresh(), 'ventas'));
    }

    public function test_the_format_cannot_change_while_an_article_has_the_address_of_a_category(): void
    {
        $this->chooseCategory($this->blog, 'ventas');
        $this->published('Ventas', 1);

        $this->actingAs($this->admin())->put(route('blogs.update', $this->blog), $this->formData())
            ->assertSessionHasErrors('url_format');

        $this->assertFalse($this->blog->fresh()->usesFlatUrls());
    }

    public function test_the_panel_explains_the_format(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('blogs.edit', $this->blog))->assertSee('/blog/articulo/ (sin la categoría)');

        $this->toFlat();
        $a = $this->draft('Texto', 1);

        $this->get(route('articles.edit', [$this->blog, $a]))->assertSee('la categoría no forma parte de la URL');
        $this->get(route('categories.index', $this->blog))->assertSee('Es el propio blog');
        // Guardar el blog sin mandar el formato lo conserva.
        $this->put(route('blogs.update', $this->blog), array_diff_key($this->formData(), ['url_format' => 1]))->assertSessionHasNoErrors();
        $this->assertTrue($this->blog->fresh()->usesFlatUrls());
    }

    public function test_wordpress_import_keeps_the_original_addresses(): void
    {
        $this->toFlat();
        Storage::fake('local');
        $item = fn (int $id, string $slug, string $body) => "<item><title>Entrada {$id}</title><link>https://cliente-a.com/blog/{$slug}/</link>"
            ."<content:encoded><![CDATA[{$body}]]></content:encoded><wp:post_id>{$id}</wp:post_id>"
            .'<wp:post_date_gmt>2024-03-15 08:30:00</wp:post_date_gmt>'
            ."<wp:post_name>{$slug}</wp:post_name><wp:status>publish</wp:status><wp:post_type>post</wp:post_type>"
            .'<category domain="category" nicename="blog"><![CDATA[Blog]]></category></item>';
        $file = tempnam(sys_get_temp_dir(), 'wxr');
        file_put_contents($file, '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" '
            .'xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">'
            .'<channel><link>https://cliente-a.com/blog</link>'
            .$item(1, 'mi-entrada', '<p>Hola <a href="https://cliente-a.com/blog/otra-entrada/">sigue</a></p>')
            .$item(2, 'otra-entrada', '<p>Adiós</p>')
            .'</channel></rss>');

        app(WordPressImporter::class)->import($this->blog, $file);
        @unlink($file);

        $regenerator = app(BlogRegenerator::class);
        Article::query()->update(['import_publish' => true]);
        $regenerator->runAll($regenerator->startImport($this->blog));

        $this->assertSame(['mi-entrada.html', 'otra-entrada.html'], Article::orderBy('slug')->pluck('remote_path')->all());
        $this->assertStringContainsString('href="/blog/otra-entrada/"', $this->remote('mi-entrada.html'));
        // La dirección es la misma que en WordPress: ninguna redirección por artículo y ninguna carpeta «blog».
        $this->assertStringNotContainsString('^mi-entrada', $this->remote('.htaccess'));
        $this->assertFalse($this->exists('blog'));
        $this->assertSame(['blog'], Category::pluck('slug')->all());
    }
}
