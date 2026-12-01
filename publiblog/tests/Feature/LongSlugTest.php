<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Blog;
use App\Services\BlogRegenerator;
use App\Services\BlogVerifier;
use App\Services\CategoryService;
use App\Services\Import\WordPressImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithBlogs;
use Tests\TestCase;

/** Direcciones de WordPress de más de 80 caracteres: se conservan, y las que se importaron recortadas se recuperan. */
class LongSlugTest extends TestCase
{
    use InteractsWithBlogs, RefreshDatabase;

    private const LONG = 'aumenta-eficiencia-y-la-satisfaccion-del-cliente-con-los-chatbots-en-whatsapp-business';

    private const SHORT = 'aumenta-eficiencia-y-la-satisfaccion-del-cliente-con-los-chatbots-en-whatsapp-bu';

    private Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBlogs();
        $this->blog = $this->makeBlog(['url_format' => Blog::URL_FLAT]);
        $this->fakeVerification();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        $this->tearDownBlogs();
        parent::tearDown();
    }

    /** Importa y publica dos entradas: una de dirección larga y otra que la enlaza. */
    private function migrate(): void
    {
        $item = fn (int $id, string $slug, string $body) => "<item><title>Entrada {$id}</title><link>https://cliente-a.com/blog/{$slug}/</link>"
            ."<content:encoded><![CDATA[{$body}]]></content:encoded><wp:post_id>{$id}</wp:post_id>"
            .'<wp:post_date_gmt>2024-03-15 08:30:00</wp:post_date_gmt>'
            ."<wp:post_name>{$slug}</wp:post_name><wp:status>publish</wp:status><wp:post_type>post</wp:post_type>"
            .'<category domain="category" nicename="blog"><![CDATA[Blog]]></category></item>';
        $file = tempnam(sys_get_temp_dir(), 'wxr');
        file_put_contents($file, '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" '
            .'xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">'
            .'<channel><link>https://cliente-a.com/blog</link>'
            .$item(1, self::LONG, '<p>Larga</p>')
            .$item(2, 'corta', '<p><a href="https://cliente-a.com/blog/'.self::LONG.'/">sigue</a></p>')
            .'</channel></rss>');

        app(WordPressImporter::class)->import($this->blog, $file);
        @unlink($file);

        $regenerator = app(BlogRegenerator::class);
        Article::query()->update(['import_publish' => true]);
        $regenerator->runAll($regenerator->startImport($this->blog));
    }

    /** Como se importaba antes: recortando a 80 caracteres. */
    private function migrateWithTheOldLimit(): Article
    {
        config(['publiblog.slug_max_length' => 80]);
        $this->migrate();
        config(['publiblog.slug_max_length' => 200]);

        return Article::where('source_ref', 'wp:1')->sole();
    }

    private function remote(string $path): string
    {
        return file_get_contents($this->remoteDir.'/'.$path);
    }

    public function test_the_import_keeps_a_long_wordpress_address(): void
    {
        $this->migrate();
        $article = Article::where('source_ref', 'wp:1')->sole();

        $this->assertSame(self::LONG, $article->slug);
        $this->assertSame(self::LONG.'.html', $article->remote_path);
        $this->assertStringContainsString('<link rel="canonical" href="https://cliente-a.com/blog/'.self::LONG.'/">', $this->remote(self::LONG.'.html'));
        $this->assertStringContainsString('href="/blog/'.self::LONG.'/"', $this->remote('corta.html'));
    }

    public function test_the_longest_address_fits_with_the_longest_category_folder(): void
    {
        $this->blog->update(['url_format' => Blog::URL_CATEGORY]);
        $category = app(CategoryService::class)->create($this->blog, ['name' => 'X', 'slug' => str_repeat('c', 120)]);
        $slug = str_repeat('a', 200);

        $article = app(\App\Services\ArticleService::class)->createDraft($this->blog);
        app(\App\Services\ArticleService::class)->save($article, [
            'title' => 'Largo', 'slug' => $slug, 'body_html' => '<p>x</p>', 'category_ids' => [$category->id],
            'primary_category_id' => $category->id, 'version' => $article->version,
        ]);
        \App\Jobs\PublishArticle::dispatchSync($article->id);

        $this->assertSame(80, strlen($category->slug));
        $this->assertSame($category->slug.'/'.$slug.'.html', $article->fresh()->remote_path);
        $this->assertFileExists($this->remoteDir.'/'.$article->fresh()->remote_path);
    }

    public function test_truncated_addresses_are_restored_with_a_redirect(): void
    {
        $article = $this->migrateWithTheOldLimit();
        $this->assertSame(self::SHORT, $article->slug);
        $this->assertFileExists($this->remoteDir.'/'.self::SHORT.'.html');

        // La simulación no cambia nada.
        $this->artisan('blog:restore-wp-slugs', ['blog' => $this->blog->id, '--dry-run' => true])
            ->expectsOutputToContain('se cambiarían 1 direcciones')->assertSuccessful();
        $this->assertSame(self::SHORT, $article->fresh()->slug);

        $this->artisan('blog:restore-wp-slugs', ['blog' => $this->blog->id])
            ->expectsOutputToContain(self::LONG)->expectsOutputToContain('Publicado:')->assertSuccessful();

        $article->refresh();
        $this->assertSame(self::LONG, $article->slug);
        $this->assertSame(self::LONG.'.html', $article->remote_path);
        $this->assertSame(Article::STATUS_PUBLISHED, $article->status);
        $this->assertFalse($article->hasUnpublishedChanges());
        $this->assertSame(self::LONG, app(\App\Services\ArticleStorage::class)->readJson($this->blog->id, $article->public_id)['slug']);
        $this->assertSame(self::LONG, app(\App\Services\ArticleStorage::class)->readLiveJson($this->blog->id, $article->public_id)['slug']);
        $this->assertFileExists($this->remoteDir.'/'.self::LONG.'.html');
        $this->assertFileDoesNotExist($this->remoteDir.'/'.self::SHORT.'.html');
        $this->assertStringContainsString('RewriteRule ^'.self::SHORT.'/?$ https://cliente-a.com/blog/'.self::LONG.'/ [R=301,L]', $this->remote('.htaccess'));
        $this->assertStringContainsString('https://cliente-a.com/blog/'.self::LONG.'/</loc>', $this->remote('sitemap.xml'));
        $this->assertStringNotContainsString(self::SHORT.'/<', $this->remote('sitemap.xml'));
        $this->assertStringContainsString('https://cliente-a.com/blog/'.self::LONG.'/"', $this->remote('index.html'));
        // El enlace desde la otra entrada se importó recortado: sigue llevando al artículo por la redirección.
        $this->assertStringContainsString('href="/blog/'.self::SHORT.'/"', $this->remote('corta.html'));
        $this->assertNull($this->blog->fresh()->pages_stale_at);

        $verify = app(BlogVerifier::class);
        $this->assertSame(0, $verify->runAll($verify->start($this->blog->fresh()))->failed_items);

        // Repetirlo no hace nada.
        $this->artisan('blog:restore-wp-slugs', ['blog' => $this->blog->id])
            ->expectsOutputToContain('No hay direcciones recortadas')->assertSuccessful();
    }

    public function test_an_address_that_is_taken_is_left_alone(): void
    {
        $article = $this->migrateWithTheOldLimit();
        Article::create(['blog_id' => $this->blog->id, 'public_id' => '000099', 'slug' => self::LONG]);

        $this->artisan('blog:restore-wp-slugs', ['blog' => $this->blog->id])
            ->expectsOutputToContain('ya está en uso')->assertSuccessful();

        $this->assertSame(self::SHORT, $article->fresh()->slug);
    }
}
