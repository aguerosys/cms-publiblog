<?php

namespace App\Builder;

use App\Services\HtmlSanitizer;

/**
 * Deja un diseño exactamente en la forma del esquema: descarta lo desconocido y rechaza los valores que no sean
 * del tipo esperado. Lo que sale de aquí es lo único que se guarda y lo único que se pinta: ningún texto del
 * editor llega al CSS sin pasar por su patrón, y todo el contenido se escapa al generar (salvo «HTML libre»,
 * que es HTML del propio equipo y se publica tal cual, sin PHP ni directivas del servidor).
 */
class Sanitizer
{
    private const COLOR = '/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*[0-9.,%\s\/]+\)|hsla?\(\s*[0-9.,%\s\/deg]+\)|transparent|inherit|currentColor|var\(--[A-Za-z0-9_-]+\))$/';

    private const LENGTH = '/^(0|auto|-?(\d+|\d*\.\d+)(px|em|rem|%|vw|vh|ch)|var\(--[A-Za-z0-9_-]+\))$/';

    private const FONT = '/^[A-Za-z0-9 ,\'"_-]{1,120}$/';

    private const URL = '~^(https?://|/|#|mailto:|tel:)[^\s"\'<>`\\\\]*$|^(?![a-z][a-z0-9+.-]*:)[A-Za-z0-9._/?=&%#-]+$~i';

    private const IMAGE = '~^(https?://|/)[^\s"\'()<>`\\\\]+$~i';

    public function __construct(private HtmlSanitizer $html)
    {
    }

    /** @return array{v:int,theme:array,templates:array} */
    public function normalize(array $design): array
    {
        $ids = [];
        $templates = [];

        foreach (array_keys(Schema::TEMPLATES) as $name) {
            $sections = $design['templates'][$name]['sections'] ?? [];
            $templates[$name] = ['sections' => []];

            foreach (array_slice(array_values(is_array($sections) ? $sections : []), 0, Schema::LIMITS['sections']) as $section) {
                if (is_array($section)) {
                    $templates[$name]['sections'][] = $this->section($name, $section, $ids);
                }
            }
        }

        return ['v' => Schema::VERSION, 'theme' => $this->fields(Schema::themeFields(), $design['theme'] ?? []), 'templates' => $templates];
    }

    /**
     * Una página del constructor ({ v, sections }): con la misma estructura y reglas que una plantilla del diseño.
     *
     * @return array{v:int,sections:list<array>}
     */
    public function normalizePage(array $page): array
    {
        $ids = [];
        $sections = [];
        $given = is_array($page['sections'] ?? null) ? array_values($page['sections']) : [];

        foreach (array_slice($given, 0, Schema::LIMITS['sections']) as $section) {
            if (is_array($section)) {
                $sections[] = $this->section(Schema::PAGE, $section, $ids);
            }
        }

        return ['v' => Schema::VERSION, 'sections' => $sections];
    }

    /**
     * Lo que impide publicar una página (ya normalizada): su título, una sola vez, y un HTML libre que no la rompa.
     *
     * @return list<string>
     */
    public function pageProblems(array $page): array
    {
        $problems = [];
        $titles = 0;

        foreach ($this->sectionWidgets($page['sections'] ?? []) as $widget) {
            if ($widget['type'] === 'page-title') {
                $titles++;
            }

            if ($widget['type'] === 'html') {
                foreach ([...$this->codeProblems($widget['settings']['code']), ...$this->balanceProblems($widget['settings']['code'])] as $problem) {
                    $problems[] = 'Bloque «HTML libre»: '.$problem;
                }
            }
        }

        if ($titles === 0) {
            $problems[] = 'Falta el bloque «Título de la página».';
        } elseif ($titles > 1) {
            $problems[] = 'El bloque «Título de la página» solo puede estar una vez.';
        }

        return $problems;
    }

    /**
     * Lo que impide publicar un diseño (ya normalizado): cada página necesita sus piezas obligatorias.
     *
     * @return list<string>
     */
    public function problems(array $design): array
    {
        $problems = [];
        $count = [];

        // Cabecera y pie «HTML libre» sin envoltorios se publican tal cual: una etiqueta que se abre en la cabecera y
        // se cierra en el pie (el contenedor de toda la página, muy habitual) está bien. Se revisan juntos.
        $pair = $this->plainCode($design, 'header') !== null && $this->plainCode($design, 'footer') !== null;

        if ($pair) {
            foreach ($this->balanceProblems($this->plainCode($design, 'header')."\n".$this->plainCode($design, 'footer')) as $problem) {
                $problems[] = 'Cabecera y pie, bloques «HTML libre»: '.$problem;
            }
        }

        foreach (array_keys(Schema::TEMPLATES) as $name) {
            $count[$name] = [];

            foreach ($this->widgetsOf($design, $name) as $widget) {
                $count[$name][$widget['type']] = ($count[$name][$widget['type']] ?? 0) + 1;

                if ($widget['type'] === 'html') {
                    $balanced = $pair && in_array($name, ['header', 'footer'], true) ? [] : $this->balanceProblems($widget['settings']['code']);

                    foreach ([...$this->codeProblems($widget['settings']['code']), ...$balanced] as $problem) {
                        $problems[] = Schema::TEMPLATES[$name].', bloque «HTML libre»: '.$problem;
                    }
                }
            }
        }

        $once = ['post' => ['post-title' => 'Título del artículo', 'post-content' => 'Contenido del artículo'],
            'archive' => ['archive-title' => 'Título del listado', 'post-grid' => 'Rejilla de artículos', 'pagination' => 'Paginación']];

        foreach ($once as $name => $required) {
            foreach ($required as $type => $label) {
                $n = $count[$name][$type] ?? 0;

                if ($n === 0) {
                    $problems[] = Schema::TEMPLATES[$name].": falta el bloque «{$label}».";
                } elseif ($n > 1) {
                    $problems[] = Schema::TEMPLATES[$name].": el bloque «{$label}» solo puede estar una vez.";
                }
            }
        }

        return $problems;
    }

    /**
     * ¿Es una sección que solo lleva «HTML libre», sin ningún ajuste? Se publica sin envoltorios, con la misma
     * estructura que en la web del cliente.
     */
    public static function isPlainHtml(array $section): bool
    {
        $untouched = fn (array $node) => ! array_filter($node['style']) && ! array_filter($node['advanced']);
        $column = $section['columns'][0];

        return $section['settings'] === ['tag' => 'div', 'full' => true]
            && count($section['columns']) === 1
            && $untouched($section) && $untouched($column)
            && $column['widgets']
            && ! array_filter($column['widgets'], fn (array $w) => $w['type'] !== 'html' || ! $untouched($w));
    }

    /** El código de una plantilla formada solo por secciones de «HTML libre» sin ajustes, o null si no lo es. */
    private function plainCode(array $design, string $template): ?string
    {
        $sections = $design['templates'][$template]['sections'] ?? [];

        foreach ($sections as $section) {
            if (! self::isPlainHtml($section)) {
                return null;
            }
        }

        return implode("\n", array_map(fn (array $w) => $w['settings']['code'], iterator_to_array($this->widgetsOf($design, $template), false)));
    }

    /** @return iterable<array> todos los bloques de una plantilla */
    public function widgetsOf(array $design, string $template): iterable
    {
        yield from $this->sectionWidgets($design['templates'][$template]['sections'] ?? []);
    }

    /** @return iterable<array> todos los bloques de una lista de secciones */
    public function sectionWidgets(array $sections): iterable
    {
        foreach ($sections as $section) {
            foreach ($section['columns'] ?? [] as $column) {
                yield from $column['widgets'] ?? [];
            }
        }
    }

    /** @return list<string> */
    private function codeProblems(string $code): array
    {
        $problems = [];

        // Un <h1> aquí rompería la regla de un único título por página.
        if (preg_match('/<h1[\s>\/]/i', $code)) {
            $problems[] = 'no puede llevar <h1> (el título de la página lo pone su bloque).';
        }

        if (preg_match('/<\/?(html|head|body)[\s>]/i', $code)) {
            $problems[] = 'es un fragmento: quita <html>, <head> y <body>.';
        }

        return $problems;
    }

    /** Etiquetas sin cerrar descuadran toda la página. @return list<string> */
    private function balanceProblems(string $code): array
    {
        $problems = [];
        $markup = preg_replace(['#<script\b[^>]*>.*?</script>#is', '#<style\b[^>]*>.*?</style>#is', '/<!--.*?-->/s'], '', $code);

        foreach (['div', 'section', 'header', 'footer', 'nav', 'main', 'ul', 'a', 'svg', 'form'] as $tag) {
            $open = preg_match_all('/<'.$tag.'(?=[\s>])(?![^>]*\/>)/i', $markup);
            $close = preg_match_all('/<\/'.$tag.'\s*>/i', $markup);

            if ($open !== $close) {
                $problems[] = "las etiquetas <{$tag}> no están equilibradas ({$open} abiertas, {$close} cerradas).";
            }
        }

        foreach (['script', 'style'] as $tag) {
            if (preg_match_all('/<'.$tag.'[\s>]/i', $code) !== preg_match_all('/<\/'.$tag.'\s*>/i', $code)) {
                $problems[] = "hay un <{$tag}> sin cerrar.";
            }
        }

        return $problems;
    }

    private function section(string $template, array $section, array &$ids): array
    {
        $columns = [];

        foreach (array_slice(array_values(is_array($section['columns'] ?? null) ? $section['columns'] : []), 0, Schema::LIMITS['columns']) as $column) {
            if (! is_array($column)) {
                continue;
            }

            $widgets = [];

            foreach (array_slice(array_values(is_array($column['widgets'] ?? null) ? $column['widgets'] : []), 0, Schema::LIMITS['widgets']) as $widget) {
                $definition = is_array($widget) && is_string($widget['type'] ?? null) ? (Schema::widgets()[$widget['type']] ?? null) : null;

                // Un bloque que no existe o que no vale en esta plantilla se descarta.
                if (! $definition || ! in_array($template, $definition['in'], true)) {
                    continue;
                }

                $widgets[] = ['id' => $this->id($widget['id'] ?? null, $ids), 'type' => $widget['type'],
                    'settings' => $this->fields($definition['fields'], $widget['settings'] ?? []),
                    'style' => $this->style($widget['style'] ?? []),
                    'advanced' => $this->fields(Schema::advancedFields(), $widget['advanced'] ?? [])];
            }

            $columns[] = ['id' => $this->id($column['id'] ?? null, $ids), 'style' => $this->style($column['style'] ?? []),
                'advanced' => $this->fields(Schema::advancedFields(), $column['advanced'] ?? []), 'widgets' => $widgets];
        }

        if (! $columns) {
            $columns[] = ['id' => $this->id(null, $ids), 'style' => $this->style([]),
                'advanced' => $this->fields(Schema::advancedFields(), []), 'widgets' => []];
        }

        return ['id' => $this->id($section['id'] ?? null, $ids),
            'settings' => $this->fields(Schema::sectionFields(), $section['settings'] ?? []),
            'style' => $this->style($section['style'] ?? []),
            'advanced' => $this->fields(Schema::advancedFields(), $section['advanced'] ?? []),
            'columns' => $columns];
    }

    /** Identificadores únicos y con forma fija: forman parte de nombres de clase CSS. */
    private function id(mixed $id, array &$used): string
    {
        if (! is_string($id) || ! preg_match('/^n[a-z0-9]{4,16}$/', $id) || isset($used[$id])) {
            do {
                $id = 'n'.bin2hex(random_bytes(4));
            } while (isset($used[$id]));
        }

        $used[$id] = true;

        return $id;
    }

    /** @return array{desktop:array,tablet:array,mobile:array} */
    private function style(mixed $style): array
    {
        $clean = [];

        foreach (Schema::DEVICES as $device) {
            $clean[$device] = [];
            $values = is_array($style) && is_array($style[$device] ?? null) ? $style[$device] : [];

            foreach (Schema::styles() as $key => $definition) {
                if (! isset($values[$key]) || ! is_scalar($values[$key])) {
                    continue;
                }

                $value = $this->value($definition['type'], trim((string) $values[$key]), $definition);

                if ($value !== '') {
                    $clean[$device][$key] = $value;
                }
            }
        }

        return $clean;
    }

    private function fields(array $definitions, mixed $values): array
    {
        $values = is_array($values) ? $values : [];
        $clean = [];

        foreach ($definitions as $key => $definition) {
            $default = $definition['default'] ?? '';
            $given = array_key_exists($key, $values) ? $values[$key] : $default;

            $clean[$key] = match ($definition['type']) {
                'bool' => filter_var($given, FILTER_VALIDATE_BOOL),
                'number' => is_numeric($given)
                    ? (int) max($definition['min'], min($definition['max'], (int) $given))
                    : $default,
                'select' => is_scalar($given) && isset($definition['options'][(string) $given]) ? (string) $given : $default,
                'links' => $this->links($given),
                'urls' => array_values(array_filter(array_map(
                    fn ($u) => $this->value('url', trim((string) $u)),
                    array_slice(is_array($given) ? $given : preg_split('/\R/', (string) $given), 0, 15),
                ))),
                'code' => $this->code((string) (is_scalar($given) ? $given : '')),
                'rich' => $this->html->sanitize(mb_substr((string) (is_scalar($given) ? $given : ''), 0, Schema::LIMITS['text'])),
                'css' => $this->css((string) (is_scalar($given) ? $given : '')),
                default => $this->value($definition['type'], trim((string) (is_scalar($given) ? $given : '')), $definition),
            };
        }

        return $clean;
    }

    private function value(string $type, string $value, array $definition = []): string
    {
        $value = mb_substr($value, 0, Schema::LIMITS['text']);

        if ($value === '') {
            return '';
        }

        return match ($type) {
            'color' => preg_match(self::COLOR, $value) ? $value : '',
            // Un número sin unidad son píxeles.
            'length' => preg_match(self::LENGTH, is_numeric($value) && $value !== '0' ? $value.'px' : $value)
                ? (is_numeric($value) && $value !== '0' ? $value.'px' : $value) : '',
            'number' => is_numeric($value) && $value >= 0 && $value <= 10 ? $value : '',
            'font' => preg_match(self::FONT, $value) && substr_count($value, '"') % 2 === 0 && substr_count($value, "'") % 2 === 0 ? $value : '',
            'url' => preg_match(self::URL, $value) ? $value : '',
            'image' => preg_match(self::IMAGE, $value) ? $value : '',
            'enum' => isset($definition['options'][$value]) ? $value : '',
            default => $value,
        };
    }

    /** @return list<array{label:string,url:string}> */
    private function links(mixed $links): array
    {
        $clean = [];

        foreach (array_slice(is_array($links) ? array_values($links) : [], 0, Schema::LIMITS['links']) as $link) {
            if (! is_array($link)) {
                continue;
            }

            $label = mb_substr(trim((string) ($link['label'] ?? '')), 0, 120);

            if ($label !== '') {
                $clean[] = ['label' => $label, 'url' => $this->value('url', trim((string) ($link['url'] ?? ''))) ?: '#'];
            }
        }

        return $clean;
    }

    /** HTML del equipo, tal cual, sin nada que el servidor pueda ejecutar (PHP o directivas SSI). */
    private function code(string $code): string
    {
        $code = substr($code, 0, Schema::LIMITS['code']);

        do {
            $before = $code;
            $code = str_ireplace(['<?', '<!--#'], '', $code);
        } while ($code !== $before);

        return mb_scrub(trim($code), 'UTF-8');
    }

    private function css(string $css): string
    {
        $css = substr($css, 0, Schema::LIMITS['css']);

        do {
            $before = $css;
            $css = str_ireplace(['</', '<!'], '', $css);
        } while ($css !== $before);

        return mb_scrub(trim($css), 'UTF-8');
    }
}
