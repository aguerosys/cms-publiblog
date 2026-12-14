<?php

namespace App\Builder;

use App\Models\Blog;
use RuntimeException;

/**
 * «Importar desde una página de la web»: a partir del HTML de una página interior del cliente saca las hojas de
 * estilo, el favicon, la cabecera (todo lo que hay antes de <main>) y el pie (todo lo que hay después). El HTML
 * se recorta del original, sin reescribirlo; solo las direcciones relativas pasan a absolutas, porque las
 * páginas del blog viven en otra carpeta.
 */
class PageImporter
{
    /** @return array{stylesheets:list<string>, favicon:string, css:string, headHtml:string, header:string, footer:string} */
    public function import(Blog $blog, string $html): array
    {
        $base = rtrim((string) $blog->base_url, '/').'/';

        if (! preg_match('/<body\b[^>]*>/i', $html, $body, PREG_OFFSET_CAPTURE)) {
            throw new RuntimeException('Pega la página completa (con su <head> y su <body>).');
        }

        $head = substr($html, 0, $body[0][1]);
        $content = substr($html, $body[0][1] + strlen($body[0][0]));
        $content = preg_replace('#</body\s*>.*$#is', '', $content);

        [$header, $footer] = $this->split($content);

        $stylesheets = [];
        $favicon = '';

        preg_match_all('/<link\b[^>]*>/i', $head, $links);

        foreach ($links[0] as $tag) {
            $rel = strtolower($this->attribute($tag, 'rel'));
            $href = $this->absolute($this->attribute($tag, 'href'), $base);

            if ($href === '') {
                continue;
            }

            if (str_contains($rel, 'stylesheet')) {
                $stylesheets[] = $href;
            } elseif ($favicon === '' && ($rel === 'icon' || $rel === 'shortcut icon')) {
                $favicon = $href;
            }
        }

        preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $head, $styles);

        return [
            'stylesheets' => array_values(array_unique($stylesheets)),
            'favicon' => $favicon,
            'css' => trim(implode("\n", $styles[1])),
            'headHtml' => $this->absolutize($this->scripts($head), $base),
            'header' => $this->absolutize(trim($header), $base),
            'footer' => $this->absolutize(trim($footer), $base),
        ];
    }

    /** Los scripts del <head> (analítica, utilidades de la web), sin los datos estructurados de esa página concreta. */
    private function scripts(string $head): string
    {
        $head = (string) preg_replace('/<!--.*?-->/s', '', $head);
        preg_match_all('#<script\b([^>]*)>.*?</script>#is', $head, $found, PREG_SET_ORDER);

        return implode("\n", array_map(
            fn (array $m) => $m[0],
            array_filter($found, fn (array $m) => stripos($m[1], 'ld+json') === false),
        ));
    }

    /** @return array{0:string,1:string} cabecera y pie */
    private function split(string $content): array
    {
        $open = stripos($content, '<main');
        $close = strripos($content, '</main>');

        if ($open !== false && $close !== false && $close > $open) {
            return [substr($content, 0, $open), substr($content, $close + strlen('</main>'))];
        }

        $headerEnd = stripos($content, '</header>');
        $footerStart = strripos($content, '<footer');

        if ($headerEnd === false && $footerStart === false) {
            throw new RuntimeException('No se encuentra ni <main>, ni <header>, ni <footer>: no se puede saber qué es la cabecera y qué el pie.');
        }

        return [
            $headerEnd === false ? '' : substr($content, 0, $headerEnd + strlen('</header>')),
            $footerStart === false ? '' : substr($content, $footerStart),
        ];
    }

    private function attribute(string $tag, string $name): string
    {
        return preg_match('/\b'.$name.'\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m)
            ? html_entity_decode(trim(implode('', array_slice($m, 1))), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : '';
    }

    private function absolutize(string $html, string $base): string
    {
        return (string) preg_replace_callback(
            '/(\s(?:href|src|action|poster)\s*=\s*)("|\')(.*?)\2/is',
            fn (array $m) => $m[1].$m[2].$this->absolute($m[3], $base).$m[2],
            $html,
        );
    }

    /** Las direcciones de raíz (/x), anclas y absolutas valen tal cual; las relativas se resuelven contra la web. */
    private function absolute(string $url, string $base): string
    {
        if ($url === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//|/|#|\?)~i', $url)) {
            return $url;
        }

        return $base.preg_replace('#^(\.\.?/)+#', '', $url);
    }
}
