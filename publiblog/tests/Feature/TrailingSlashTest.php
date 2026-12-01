<?php

namespace Tests\Feature;

use App\Jobs\PublishArticle;
use App\Models\Article;
use App\Models\Blog;
use App\Services\ArticleService;
use App\Services\BlogRegenerator;
use App\Services\BlogVerifier;
use App\Services\HtaccessManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithBlogs;
use Tests\TestCase;

/** Las direcciones de los artículos terminan en «/»: páginas, enlaces, sitemap, reglas y paso desde las antiguas. */
class TrailingSlashTest extends TestCase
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

    private function published(string $title, int $day, string $body = '<p>x</p>'): Article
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

    public function test_every_published_address_ends_with_a_slash(): void
    {
        $first = $this->published('Primero', 1);
        $this->published('Segundo', 2);
        $url = 'https://cliente-a.com/blog/cocina/primero/';

        $this->assertSame($url, $first->setRelation('blog', $this->blog->fresh())->url());
        $this->assertSame('cocina/primero.html', $first->remote_path); // el archivo no cambia

        $page = $this->remote('cocina/primero.html');
        $this->assertStringContainsString('<link rel="canonical" href="'.$url.'">', $page);
        $this->assertStringContainsString('<meta property="og:url" content="'.$url.'">', $page);
        $this->assertStringNotContainsString('/blog/cocina/primero"', $page);
        $this->assertStringContainsString('href="'.$url.'"', $this->remote('index.html'));
        $this->assertStringContainsString('href="'.$url.'"', $this->remote('cocina/index.html'));

        preg_match_all('#<loc>([^<]+)</loc>#', $this->remote('sitemap.xml'), $m);
        $this->assertContains($url, $m[1]);
        foreach ($m[1] as $loc) {
            $this->assertStringEndsWith('/', $loc);
        }
    }

    public function test_the_rules_add_the_slash_before_serving_the_file(): void
    {
        $lines = app(HtaccessManager::class)->baseLines($this->blog);
        $text = implode("\n", $lines);

        $this->assertStringContainsString("RewriteCond %{REQUEST_FILENAME}.html -f\nRewriteRule ^(.*[^/])$ https://cliente-a.com/blog/$1/ [R=301,L]", $text);
        $this->assertStringContainsString("RewriteCond %{REQUEST_FILENAME}.html -f\nRewriteRule ^(.+)/$ $1.html [END]", $text);
        // La regla anterior, que quitaba la barra, no puede quedar: las dos juntas harían un bucle.
        $this->assertNotContains('RewriteRule ^(.+)/$ https://cliente-a.com/blog/$1 [R=301,L]', $lines);
    }

    public function test_links_between_articles_point_to_the_address_with_slash(): void
    {
        $this->published('Primero', 1);
        $second = $this->published('Segundo', 2,
            '<p><a href="/blog/cocina/primero">uno</a> <a href="https://cliente-a.com/blog/cocina/primero#parte">dos</a> '
            .'<a href="/blog/cocina/primero/">tres</a> <a href="/blog/cocina/primero?ref=1">cuatro</a> '
            .'<a href="/blog/cocina/no-existe">cinco</a> <a href="/blog/otra/primero">seis</a> '
            .'<a href="https://otra.com/blog/cocina/primero">siete</a> <a href="/blog/pagina/2">ocho</a> '
            .'<a href="/blog/img/2026/foto.pdf">nueve</a></p>');

        $page = $this->remote($second->remote_path);

        foreach ([
            '/blog/cocina/primero/', 'https://cliente-a.com/blog/cocina/primero/#parte', '/blog/cocina/primero/?ref=1',
            '/blog/cocina/no-existe', '/blog/otra/primero', 'https://otra.com/blog/cocina/primero', '/blog/pagina/2',
            '/blog/img/2026/foto.pdf',
        ] as $href) {
            $this->assertStringContainsString('href="'.$href.'"', $page);
        }
        $this->assertStringNotContainsString('href="/blog/cocina/primero"', $page);
    }

    public function test_regeneration_writes_the_new_rules_before_the_pages(): void
    {
        $this->published('Uno', 1);
        $this->published('Dos', 2);
        file_put_contents($this->remoteDir.'/.htaccess', "# BEGIN publiblog\nRewriteEngine On\nRewriteRule ^(.+)/$ https://cliente-a.com/blog/$1 [R=301,L]\n# END publiblog\n");
        config(['publiblog.regenerate_batch' => 1]);

        $regenerator = app(BlogRegenerator::class);
        $deployment = $regenerator->start($this->blog->fresh());

        $this->assertNotNull($regenerator->runBatch($deployment)); // solo el primer lote
        $this->assertStringContainsString('RewriteRule ^(.+)/$ $1.html [END]', $this->remote('.htaccess'));
        $this->assertStringNotContainsString('RewriteRule ^(.+)/$ https://', $this->remote('.htaccess'));
    }

    public function test_regenerating_updates_a_blog_published_without_the_slash(): void
    {
        $article = $this->published('Antiguo', 1);
        $article->forceFill(['redirects' => ['vieja/antiguo']])->saveQuietly();

        // El servidor tal como quedaba antes: páginas sin la barra y la regla que la quitaba.
        $page = str_replace('/cocina/antiguo/"', '/cocina/antiguo"', $this->remote('cocina/antiguo.html'));
        file_put_contents($this->remoteDir.'/cocina/antiguo.html', $page);
        file_put_contents($this->remoteDir.'/.htaccess', "# BEGIN publiblog\nRewriteEngine On\nRewriteRule ^(.+)/$ https://cliente-a.com/blog/$1 [R=301,L]\n# END publiblog\n");
        $article->forceFill(['published_hash' => hash('sha256', $page), 'content_hash' => hash('sha256', $page)])->saveQuietly();

        $regenerator = app(BlogRegenerator::class);
        $regenerator->runAll($regenerator->start($this->blog->fresh()));

        $this->assertStringContainsString('<link rel="canonical" href="https://cliente-a.com/blog/cocina/antiguo/">', $this->remote('cocina/antiguo.html'));
        $htaccess = $this->remote('.htaccess');
        $this->assertStringNotContainsString('RewriteRule ^(.+)/$ https://', $htaccess);
        $this->assertStringContainsString('RewriteRule ^vieja/antiguo/?$ https://cliente-a.com/blog/cocina/antiguo/ [R=301,L]', $htaccess);
        $this->assertFalse($article->fresh()->hasUnpublishedChanges());

        $verify = app(BlogVerifier::class);
        $this->assertSame(0, $verify->runAll($verify->start($this->blog->fresh()))->failed_items);
    }
}
