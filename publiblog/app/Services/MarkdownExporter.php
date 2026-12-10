<?php

namespace App\Services;

use App\Models\Blog;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Support\Str;

/**
 * Versión en Markdown de los artículos y el índice `llms.txt` del blog: una representación alternativa del
 * mismo contenido, pensada para buscadores de IA y para cualquiera que prefiera texto limpio.
 *
 *   mi-articulo.md   cabecera YAML (título, descripción, URL, fechas, autor, categorías, imagen) + `# Título` + cuerpo
 *   llms.txt         índice con un enlace al .md de cada artículo (formato de llmstxt.org)
 *
 * El cuerpo sale del mismo HTML ya saneado que la página (con los mismos enlaces internos), así que solo hay que
 * convertir las etiquetas que el editor permite: párrafos, títulos, listas, tablas, citas, imágenes, enlaces y
 * negrita/cursiva. Los enlaces y las imágenes relativos (`/blog/img/…`) se escriben con la dirección completa,
 * porque el .md se lee fuera de su página.
 */
class MarkdownExporter
{
    /** Etiquetas que forman un bloque propio (no van dentro de una línea de texto). */
    private const BLOCKS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'hr', 'table', 'figure', 'figcaption'];

    private string $base = '';

    private string $pageUrl = '';

    public function __construct(private ArticleRenderer $renderer)
    {
    }

    /** El .md de un artículo a partir de su JSON publicado. */
    public function article(Blog $blog, array $json): string
    {
        $data = $this->renderer->data($blog, $json);
        $a = $data['article'];

        $base = rtrim((string) $blog->base_url, '/');

        $front = [
            'title' => $a->title,
            'description' => $data['seo']->meta_description,
            'url' => $a->url,
            'date' => $a->published_at->toIso8601String(),
            'updated' => $a->updated_at->toIso8601String(),
            'author' => $a->author?->name,
            'categories' => array_map(fn ($c) => $c->name, $a->categories),
            'image' => $a->featured_image ? $base.$a->featured_image->url : null,
            'language' => $blog->locale ?: 'es',
        ];

        $lines = ['---'];

        foreach ($front as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $lines[] = $key.': '.json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $lines[] = '---';

        $title = trim(preg_replace('/\s+/u', ' ', $a->title));
        $body = $this->fromHtml($a->body_html, $base, $a->url);

        return implode("\n", $lines)."\n\n".($title !== '' ? '# '.$this->escape($title)."\n\n" : '').($body !== '' ? $body."\n" : '');
    }

    /**
     * Índice `llms.txt`: un apartado por categoría y, en cada uno, un enlace al .md de cada artículo.
     *
     * @param  list<array{title:string,url:string,excerpt:string,category:?string}>  $items  ya ordenados (los más nuevos primero)
     */
    public function llms(Blog $blog, array $items): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $blog->name));

        $out = [
            '# '.$name,
            '',
            "> Artículos de {$name} ({$blog->blogUrl()}/). Cada artículo está también en Markdown.",
        ];

        $groups = [];

        foreach ($items as $item) {
            $groups[(string) ($item['category'] ?? '')][] = $item;
        }

        // Categorías por nombre; los artículos sin categoría, en «Artículos» al final (o solos si no hay ninguna).
        $uncategorised = $groups[''] ?? [];
        unset($groups['']);
        uksort($groups, fn ($x, $y) => strcasecmp($x, $y));

        if ($uncategorised) {
            $groups = $groups + ['' => $uncategorised];
        }

        foreach ($groups as $category => $list) {
            $out[] = '';
            $out[] = '## '.($category !== '' ? $category : 'Artículos');
            $out[] = '';

            foreach ($list as $item) {
                $title = str_replace(['[', ']'], ['\\[', '\\]'], trim(preg_replace('/\s+/u', ' ', $item['title'])));
                $excerpt = trim(preg_replace('/\s+/u', ' ', (string) $item['excerpt']));

                $out[] = '- ['.($title !== '' ? $title : $item['url']).']('.$this->destination($item['url']).')'
                    .($excerpt !== '' ? ': '.Str::limit($excerpt, 200, '…') : '');
            }
        }

        return implode("\n", $out)."\n";
    }

    /** Convierte el HTML saneado del editor en Markdown. $base y $pageUrl completan los enlaces relativos. */
    public function fromHtml(string $html, string $base = '', string $pageUrl = ''): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        $this->base = rtrim($base, '/');
        $this->pageUrl = $pageUrl;

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);

        $markdown = $body ? $this->blocks($body) : '';

        return trim(preg_replace("/\n{3,}/", "\n\n", $markdown));
    }

    /** Los hijos de un nodo como bloques separados por una línea en blanco. */
    private function blocks(DOMNode $parent): string
    {
        $out = [];
        $inline = '';

        $flush = function () use (&$out, &$inline) {
            $text = trim($inline);

            if ($text !== '') {
                $out[] = $this->escapeLineStart($text);
            }

            $inline = '';
        };

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && in_array($node->tagName, self::BLOCKS, true)) {
                $flush();
                $markdown = $this->block($node);

                if (trim($markdown) !== '') {
                    $out[] = $markdown;
                }
            } else {
                $inline .= $this->inline($node);
            }
        }

        $flush();

        return implode("\n\n", $out);
    }

    private function block(DOMElement $el): string
    {
        $tag = $el->tagName;

        if (preg_match('/^h([1-6])$/', $tag, $m)) {
            $text = $this->flat($this->inlineChildren($el));

            return $text !== '' ? str_repeat('#', (int) $m[1]).' '.$text : '';
        }

        return match ($tag) {
            'p' => $this->escapeLineStart(trim($this->inlineChildren($el))),
            'ul', 'ol' => $this->listing($el),
            'blockquote' => $this->quote($this->blocks($el)),
            'hr' => '---',
            'table' => $this->table($el),
            'figcaption' => ($text = $this->flat($this->inlineChildren($el))) !== '' ? '*'.$text.'*' : '',
            default => $this->blocks($el), // div, figure
        };
    }

    private function quote(string $markdown): string
    {
        if (trim($markdown) === '') {
            return '';
        }

        return implode("\n", array_map(fn ($line) => $line === '' ? '>' : '> '.$line, explode("\n", $markdown)));
    }

    private function listing(DOMElement $list): string
    {
        $ordered = $list->tagName === 'ol';
        $number = 1;
        $items = [];

        foreach ($list->childNodes as $li) {
            if (! $li instanceof DOMElement || $li->tagName !== 'li') {
                continue;
            }

            $marker = $ordered ? ($number++).'. ' : '- ';
            $indent = str_repeat(' ', strlen($marker));
            $text = '';
            $nested = [];

            foreach ($li->childNodes as $child) {
                if ($child instanceof DOMElement && in_array($child->tagName, ['ul', 'ol'], true)) {
                    $nested[] = $this->listing($child);
                } elseif ($child instanceof DOMElement && in_array($child->tagName, self::BLOCKS, true)) {
                    $text .= ' '.$this->flat($this->block($child));
                } else {
                    $text .= $this->inline($child);
                }
            }

            $lines = explode("\n", trim($text));
            $item = $marker.array_shift($lines);

            foreach ($lines as $line) {
                $item .= "\n".$indent.ltrim($line);
            }

            foreach ($nested as $sub) {
                $item .= "\n".preg_replace('/^/m', $indent, $sub);
            }

            $items[] = rtrim($item);
        }

        return implode("\n", $items);
    }

    private function table(DOMElement $table): string
    {
        $rows = [];

        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];

            foreach ($tr->childNodes as $cell) {
                if (! $cell instanceof DOMElement || ! in_array($cell->tagName, ['th', 'td'], true)) {
                    continue;
                }

                $cells[] = str_replace('|', '\\|', $this->flat($this->inlineChildren($cell)));

                for ($i = 1; $i < (int) $cell->getAttribute('colspan'); $i++) {
                    $cells[] = '';
                }
            }

            if ($cells) {
                $rows[] = $cells;
            }
        }

        if (! $rows) {
            return '';
        }

        $columns = max(array_map('count', $rows));
        $line = fn (array $cells) => '| '.implode(' | ', array_pad($cells, $columns, '')).' |';

        $out = [$line(array_shift($rows)), $line(array_fill(0, $columns, '---'))];

        foreach ($rows as $row) {
            $out[] = $line($row);
        }

        return implode("\n", $out);
    }

    private function inlineChildren(DOMNode $node): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            $out .= $this->inline($child);
        }

        return $out;
    }

    private function inline(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return $this->escape(preg_replace('/\s+/u', ' ', (string) $node->nodeValue));
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        switch ($node->tagName) {
            case 'strong':
            case 'b':
                return $this->around($this->inlineChildren($node), fn ($t) => '**'.$t.'**');

            case 'em':
            case 'i':
                return $this->around($this->inlineChildren($node), fn ($t) => '*'.$t.'*');

            case 'br':
                return "  \n";

            case 'a':
                $href = trim($node->getAttribute('href'));
                $text = $this->inlineChildren($node);

                if ($href === '') {
                    return $text;
                }

                $title = trim($node->getAttribute('title'));
                $target = $this->destination($this->absolute($href)).($title !== '' ? ' "'.str_replace('"', '\\"', $title).'"' : '');

                return $this->around($text, fn ($t) => '['.$t.']('.$target.')');

            case 'img':
                $src = trim($node->getAttribute('src'));

                if ($src === '') {
                    return '';
                }

                $alt = str_replace(['[', ']'], ['\\[', '\\]'], trim(preg_replace('/\s+/u', ' ', $node->getAttribute('alt'))));

                return '!['.$alt.']('.$this->destination($this->absolute($src)).')';

            default:
                return $this->inlineChildren($node);
        }
    }

    /** Aplica $wrap al texto sin sus espacios de los extremos (Markdown no admite «** texto **»); vacío, no escribe nada. */
    private function around(string $inner, callable $wrap): string
    {
        preg_match('/^(\s*)(.*?)(\s*)$/su', $inner, $m);

        return trim($m[2]) === '' ? $inner : $m[1].$wrap($m[2]).$m[3];
    }

    private function escape(string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]<>])/', '\\\\$1', $text);
    }

    /** Evita que un párrafo que empieza como «# », «- » o «1. » se lea como título o lista. */
    private function escapeLineStart(string $text): string
    {
        return preg_replace_callback('/^(#{1,6}(?=\s)|[-+](?=\s)|(\d+)(?=[.)]\s))/m', function (array $m) {
            return isset($m[2]) && $m[2] !== '' ? $m[2].'\\' : '\\'.$m[1];
        }, $text);
    }

    private function absolute(string $url): string
    {
        if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $url)) {
            return $url;
        }

        if (str_starts_with($url, '#')) {
            return $this->pageUrl.$url;
        }

        return str_starts_with($url, '/') ? $this->base.$url : $url;
    }

    private function destination(string $url): string
    {
        return str_replace([' ', '(', ')', '<', '>'], ['%20', '%28', '%29', '%3C', '%3E'], $url);
    }

    private function flat(string $text): string
    {
        return trim(preg_replace('/\s*\n\s*/', ' ', $text));
    }
}
