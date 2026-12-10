<?php

namespace Tests\Feature;

use App\Jobs\PublishArticle;
use App\Jobs\UnpublishArticle;
use App\Models\Article;
use App\Models\Blog;
use App\Services\ArticleService;
use App\Services\BlogRegenerator;
use App\Services\BlogVerifier;
use App\Services\HtaccessManager;
use App\Services\MarkdownExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithBlogs;
use Tests\TestCase;

/** Cada artículo publicado tiene su versión en Markdown junto al HTML, y el blog un índice llms.txt. */
class MarkdownTest extends TestCase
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

    private function published(string $title, int $day, string $body = '<p>x</p>', string $category = 'cocina'): Article
    {
        $service = app(ArticleService::class);
        $article = $service->createDraft($this->blog->fresh());
        $service->save($article, $this->chooseCategory($this->blog, $category) + [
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

    private function exists(string $path): bool
    {
        return is_file($this->remoteDir.'/'.$path);
    }

    public function test_the_editor_html_becomes_markdown(): void
    {
        $html = '<h2>Título &amp; <em>más</em></h2>'
            .'<p>Hola <strong>mundo</strong> con <a href="/blog/img/2026/x.pdf" title="PDF">enlace</a> y snake_case * estrella.</p>'
            .'<ul><li>Uno</li><li>Dos<ul><li>Dos A</li></ul></li></ul>'
            .'<ol><li>Primero</li><li>Segundo</li></ol>'
            .'<blockquote><p>Cita</p></blockquote><hr>'
            .'<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1</td><td>x | y</td></tr></tbody></table>'
            .'<figure><img src="/blog/img/2026/foto.jpg" alt="Foto"><figcaption>Pie</figcaption></figure>'
            .'<p>Línea<br>siguiente</p><p>1. no es una lista</p>';

        $markdown = app(MarkdownExporter::class)->fromHtml($html, 'https://cliente-a.com', 'https://cliente-a.com/blog/x/');

        $this->assertSame(implode("\n", [
            '## Título & *más*',
            '',
            'Hola **mundo** con [enlace](https://cliente-a.com/blog/img/2026/x.pdf "PDF") y snake\\_case \\* estrella.',
            '',
            '- Uno',
            '- Dos',
            '  - Dos A',
            '',
            '1. Primero',
            '2. Segundo',
            '',
            '> Cita',
            '',
            '---',
            '',
            '| A | B |',
            '| --- | --- |',
            '| 1 | x \\| y |',
            '',
            '![Foto](https://cliente-a.com/blog/img/2026/foto.jpg)',
            '',
            '*Pie*',
            '',
            'Línea  ',
            'siguiente',
            '',
            '1\\. no es una lista',
        ]), $markdown);
    }

    public function test_publishing_writes_the_markdown_next_to_the_html_and_links_it(): void
    {
        $article = $this->published('Mi receta', 3, '<p>Texto con <a href="/blog/cocina/otra">enlace</a></p><h2>Parte</h2><p>Fin</p>');

        $this->assertSame('cocina/mi-receta.html', $article->remote_path);
        $markdown = $this->remote('cocina/mi-receta.md');

        $this->assertStringStartsWith("---\ntitle: \"Mi receta\"\n", $markdown);
        $this->assertStringContainsString('url: "https://cliente-a.com/blog/cocina/mi-receta/"', $markdown);
        $this->assertStringContainsString('date: "2026-11-03T09:00:00+01:00"', $markdown);
        $this->assertStringContainsString('categories: ["Cocina"]', $markdown);
        $this->assertStringContainsString('language: "es"', $markdown);
        $this->assertStringContainsString("---\n\n# Mi receta\n\nTexto con [enlace](https://cliente-a.com/blog/cocina/otra)\n\n## Parte\n\nFin\n", $markdown);

        $page = $this->remote('cocina/mi-receta.html');
        $this->assertSame(1, substr_count($page, '<link rel="alternate" type="text/markdown" href="https://cliente-a.com/blog/cocina/mi-receta.md">'));
        $this->assertLessThan(strpos($page, '</head>'), strpos($page, 'type="text/markdown"'));
    }

    public function test_the_htaccess_serves_md_files_as_utf8_text(): void
    {
        $this->published('Uno', 1);
        $ht = $this->remote('.htaccess');

        $this->assertStringContainsString("AddType text/markdown .md\nAddCharset UTF-8 .md .txt\nRewriteEngine On", $ht);
        $this->assertContains('AddType text/markdown .md', app(HtaccessManager::class)->baseLines($this->blog));
    }

    public function test_llms_txt_indexes_the_markdown_of_every_article_by_category(): void
    {
        $this->published('Primero', 1);
        $this->published('Segundo', 2);
        $this->published('Viaje a [Roma]', 3, '<p>Una escapada</p>', 'viajes');

        $llms = $this->remote('llms.txt');

        $this->assertStringStartsWith("# Cliente A\n\n> Artículos de Cliente A (https://cliente-a.com/blog/). Cada artículo está también en Markdown.\n", $llms);
        $this->assertStringContainsString("## Cocina\n\n- [Segundo](https://cliente-a.com/blog/cocina/segundo.md): x\n- [Primero](https://cliente-a.com/blog/cocina/primero.md): x\n", $llms);
        $this->assertStringContainsString("## Viajes\n\n- [Viaje a \\[Roma\\]](https://cliente-a.com/blog/viajes/viaje-a-roma.md): Una escapada\n", $llms);
        $this->assertLessThan(strpos($llms, '## Viajes'), strpos($llms, '## Cocina'));
    }

    public function test_a_blog_without_category_in_the_url_lists_everything_under_articles(): void
    {
        $this->blog->update(['url_format' => Blog::URL_FLAT]);
        $article = $this->published('Plano', 1, '<p>Texto</p>', 'blog'); // la categoría «blog» es el propio blog

        $this->assertSame('plano.html', $article->remote_path);
        $markdown = $this->remote('plano.md');
        $this->assertStringContainsString('url: "https://cliente-a.com/blog/plano/"', $markdown);
        $this->assertStringNotContainsString('categories:', $markdown);

        $this->assertStringContainsString("## Artículos\n\n- [Plano](https://cliente-a.com/blog/plano.md): Texto\n", $this->remote('llms.txt'));
    }

    public function test_unpublishing_removes_the_markdown_and_its_llms_line(): void
    {
        $a = $this->published('Fuera', 1);
        $this->published('Queda', 2);

        UnpublishArticle::dispatchSync($a->id);

        $this->assertFalse($this->exists('cocina/fuera.html'));
        $this->assertFalse($this->exists('cocina/fuera.md'));
        $this->assertTrue($this->exists('cocina/queda.md'));
        $this->assertStringNotContainsString('fuera.md', $this->remote('llms.txt'));
        $this->assertStringContainsString('queda.md', $this->remote('llms.txt'));
    }

    public function test_bulk_draft_and_delete_remove_the_markdown(): void
    {
        $draft = $this->published('Borrador', 1);
        $gone = $this->published('Eliminar', 2);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('articles.bulk', $this->blog), ['bulk_action' => 'draft', 'ids' => [$draft->id]]);
        $this->actingAs($admin)->post(route('articles.bulk', $this->blog), ['bulk_action' => 'delete', 'ids' => [$gone->id]]);

        $this->assertFalse($this->exists('cocina/borrador.md'));
        $this->assertFalse($this->exists('cocina/eliminar.md'));
        $this->assertFalse(is_dir($this->remoteDir.'/cocina'), 'no quedan carpetas vacías');
    }

    public function test_changing_the_category_moves_the_markdown_with_the_page(): void
    {
        $a = $this->published('Se muda', 1);
        $this->assertTrue($this->exists('cocina/se-muda.md'));

        $service = app(ArticleService::class);
        $service->save($a, $this->chooseCategory($this->blog, 'viajes') + [
            'title' => 'Se muda', 'body_html' => '<p>x</p>', 'published_at' => '2026-11-01T09:00', 'version' => $a->version,
        ]);
        PublishArticle::dispatchSync($a->id);

        $this->assertFalse($this->exists('cocina/se-muda.md'));
        $this->assertTrue($this->exists('viajes/se-muda.md'));
        $this->assertStringContainsString('url: "https://cliente-a.com/blog/viajes/se-muda/"', $this->remote('viajes/se-muda.md'));
    }

    public function test_regenerating_adds_the_markdown_to_a_blog_published_before_it_existed(): void
    {
        $a = $this->published('Antiguo', 1);

        // Como estaba el servidor antes: sin el .md y con la página sin el enlace.
        unlink($this->remoteDir.'/cocina/antiguo.md');
        $old = preg_replace('#\s*<link rel="alternate" type="text/markdown"[^>]*>#', '', $this->remote('cocina/antiguo.html'));
        file_put_contents($this->remoteDir.'/cocina/antiguo.html', $old);
        $a->forceFill(['published_hash' => hash('sha256', $old), 'content_hash' => hash('sha256', $old)])->saveQuietly();

        // Y sin el índice llms.txt: el manifiesto de lo subido no lo conoce.
        $manifestPath = "{$this->blog->id}/build/manifest.json";
        $manifest = json_decode(Storage::disk('blogs')->get($manifestPath), true);
        $this->assertArrayHasKey('llms.txt', $manifest);
        unset($manifest['llms.txt']);
        Storage::disk('blogs')->put($manifestPath, json_encode($manifest));
        unlink($this->remoteDir.'/llms.txt');

        $regenerator = app(BlogRegenerator::class);
        $regenerator->runAll($regenerator->start($this->blog->fresh()));

        $this->assertTrue($this->exists('cocina/antiguo.md'));
        $this->assertStringContainsString('type="text/markdown"', $this->remote('cocina/antiguo.html'));
        $this->assertStringContainsString('antiguo.md', $this->remote('llms.txt'));
    }

    public function test_verification_reports_a_missing_markdown_and_regenerating_the_problems_restores_it(): void
    {
        $a = $this->published('Uno', 1);
        $this->published('Dos', 2);
        unlink($this->remoteDir.'/cocina/uno.md');

        $verifier = app(BlogVerifier::class);
        $result = $verifier->runAll($verifier->start($this->blog->fresh()));

        $this->assertSame(1, $result->failed_items);
        $this->assertSame('no_markdown', $a->fresh()->remote_state);

        $regenerator = app(BlogRegenerator::class);
        $regenerator->runAll($regenerator->start($this->blog->fresh(), onlyProblems: true));

        $this->assertTrue($this->exists('cocina/uno.md'));
        $this->assertSame('ok', $a->fresh()->remote_state);
    }
}
