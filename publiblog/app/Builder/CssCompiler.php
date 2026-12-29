<?php

namespace App\Builder;

/**
 * El CSS de un diseño: la base de los bloques, los estilos globales y las reglas de cada nodo por dispositivo.
 * Recibe un diseño ya normalizado (los valores están validados). El orden importa: lo de después gana.
 */
class CssCompiler
{
    public const TABLET = 1024;

    public const MOBILE = 767;

    private const BUTTON_KEYS = ['color', 'background', 'backgroundImage', 'borderWidth', 'borderColor', 'borderRadius', 'shadow',
        'fontFamily', 'fontSize', 'fontWeight', 'letterSpacing', 'textTransform', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft'];

    private const IMAGE_KEYS = ['borderWidth', 'borderColor', 'borderRadius', 'shadow'];

    private const SHADOWS = [
        'none' => 'none',
        'sm' => '0 1px 3px rgba(0,0,0,.12)',
        'md' => '0 6px 18px rgba(0,0,0,.12)',
        'lg' => '0 18px 48px rgba(0,0,0,.18)',
    ];

    public function compile(array $design): string
    {
        $theme = $design['theme'];
        $queries = $this->emptyQueries();

        foreach ($design['templates'] as $template) {
            $this->collect($queries, $template['sections']);
        }

        $css = "/* Generado por Publiblog (constructor). No editar: se sobrescribe al publicar el diseño. */\n"
            .$this->variables($theme)
            .file_get_contents(__DIR__.'/base.css')
            .$this->themeRules($theme)
            .$this->headerSpace($theme)
            .$this->media($queries);

        return $theme['css'] !== '' ? $css."\n/* CSS propio */\n".$theme['css']."\n" : $css;
    }

    /**
     * Solo las reglas de los nodos de una página: lo demás (la base, los estilos globales, la cabecera y el pie)
     * ya está en el CSS del diseño. Va en el propio HTML de la página, tras la hoja del diseño.
     *
     * @param  list<array>  $sections  ya normalizadas
     */
    public function compilePage(array $sections): string
    {
        $queries = $this->emptyQueries();
        $this->collect($queries, $sections);

        return $this->media($queries);
    }

    /** @return array{desktop:string,columns:string,tablet:string,mobile:string} */
    private function emptyQueries(): array
    {
        return ['desktop' => '', 'columns' => '', 'tablet' => '', 'mobile' => ''];
    }

    /** @param  array<string,string>  $queries */
    private function collect(array &$queries, array $sections): void
    {
        foreach ($sections as $section) {
            $this->node($queries, $section, 'section');

            foreach ($section['columns'] as $column) {
                $this->node($queries, $column, 'column');

                foreach ($column['widgets'] as $widget) {
                    $this->node($queries, $widget, 'widget');
                    $this->widgetExtras($queries, $widget);
                }
            }
        }
    }

    /** @param  array<string,string>  $queries */
    private function media(array $queries): string
    {
        return $queries['desktop']
            // El ancho de columna de escritorio no se aplica en móvil: allí van una debajo de otra salvo que se indique otro.
            .($queries['columns'] !== '' ? '@media (min-width:'.(self::MOBILE + 1)."px){\n".$queries['columns']."}\n" : '')
            .($queries['tablet'] !== '' ? '@media (max-width:'.self::TABLET."px){\n".$queries['tablet']."}\n" : '')
            .($queries['mobile'] !== '' ? '@media (max-width:'.self::MOBILE."px){\n".$queries['mobile']."}\n" : '');
    }

    private function variables(array $theme): string
    {
        $vars = ['--pb-accent' => $theme['colorAccent'] ?: '#4f46e5', '--pb-width' => $theme['contentWidth'] ?: '1140px'];

        return ':root{'.implode(';', array_map(fn ($k, $v) => "{$k}:{$v}", array_keys($vars), $vars))."}\n";
    }

    /** Solo lo que se ha rellenado: lo vacío lo hereda de las hojas de estilo de la web. */
    private function themeRules(array $theme): string
    {
        $rule = fn (string $selector, array $declarations) => ($declarations = array_filter($declarations, fn ($v) => $v !== ''))
            ? $selector.'{'.implode(';', array_map(fn ($k, $v) => "{$k}:{$v}", array_keys($declarations), $declarations))."}\n"
            : '';

        $headings = ['font-family' => $theme['fontHeading'], 'color' => $theme['colorHeading']];

        // Con tan poca especificidad a propósito: lo que se elija en un bloque concreto tiene que ganar.
        return $rule('body.pb-body', ['font-family' => $theme['fontBody'], 'font-size' => $theme['fontSize'], 'color' => $theme['colorText'], 'background-color' => $theme['colorBackground']])
            // Sin color principal, los enlaces quedan como los pinte la web.
            .$rule(':where(.pb-w:not(.pb-w-html)) a', ['color' => $theme['colorAccent']])
            .$rule('.pb-w-post-title,.pb-w-archive-title,.pb-w-page-title,.pb-w-heading', $headings)
            .$rule(':where(.pb-w-post-content,.pb-w-text,.pb-grid) :is(h2,h3,h4)', $headings);
    }

    /** Una cabecera fija queda por encima de la página: se le reserva su alto antes del contenido. */
    private function headerSpace(array $theme): string
    {
        $css = $theme['headerOffset'] !== '' ? "body.pb-body>main{padding-top:{$theme['headerOffset']}}\n" : '';

        return $theme['headerOffsetMobile'] !== ''
            ? $css.'@media (max-width:'.self::MOBILE."px){body.pb-body>main{padding-top:{$theme['headerOffsetMobile']}}}\n"
            : $css;
    }

    /** @param  array<string,string>  $queries */
    private function node(array &$queries, array $node, string $kind): void
    {
        $definitions = Schema::styles();
        $selector = '.pb-'.$node['id'];
        $type = $node['type'] ?? null;

        foreach (Schema::DEVICES as $device) {
            $byTarget = [];

            foreach ($node['style'][$device] as $key => $value) {
                $target = $definitions[$key]['target'] ?? '';

                // El aspecto de un botón o de una imagen es el del propio botón o imagen, no el de su caja.
                if ($type === 'button' && in_array($key, self::BUTTON_KEYS, true)) {
                    $target = ' a.pb-btn';
                } elseif (in_array($type, ['image', 'featured-image'], true) && in_array($key, self::IMAGE_KEYS, true)) {
                    $target = ' img';
                }

                if ($kind === 'column' && $key === 'width') {
                    // El ancho de una columna descuenta su parte de la separación.
                    $basis = str_ends_with($value, '%') ? "calc({$value} - var(--pb-gap,32px) * ".round(1 - (float) $value / 100, 4).')' : $value;
                    $queries[$device === 'desktop' ? 'columns' : $device] .= ".pb-wrap>{$selector}{flex:0 0 {$basis}}\n";

                    continue;
                }

                if ($kind === 'section' && in_array($key, ['gap', 'verticalAlign'], true)) {
                    $declaration = $key === 'gap' ? "--pb-gap:{$value}" : "align-items:{$value}";
                    $byTarget['>.pb-wrap'][] = $declaration;

                    continue;
                }

                // En un bloque o columna (apilan en vertical) la alineación «vertical» reparte el contenido.
                if ($key === 'verticalAlign' && $kind === 'column') {
                    $byTarget[''][] = 'justify-content:'.$value;

                    continue;
                }

                $byTarget[$target] = array_merge($byTarget[$target] ?? [], $this->declarations($key, $definitions[$key]['css'], $value));

                // Menús, migas y demás son filas flexibles: «text-align» no las mueve.
                if ($key === 'textAlign' && $value !== 'justify') {
                    $byTarget[''][] = '--pb-justify:'.['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'][$value];
                }
            }

            // Un ancho máximo menor que su hueco: la sección se centra; el bloque, según su alineación.
            if (isset($node['style'][$device]['maxWidth']) && $kind !== 'column') {
                $align = $node['style'][$device]['textAlign'] ?? $node['style']['desktop']['textAlign'] ?? null;

                if ($kind === 'section') {
                    array_push($byTarget[''], 'margin-left:auto', 'margin-right:auto');
                } elseif ($align === 'center' || $align === 'right') {
                    array_push($byTarget[''], 'width:100%', 'margin-left:auto', 'margin-right:'.($align === 'center' ? 'auto' : '0'));
                }
            }

            foreach ($byTarget as $target => $declarations) {
                $queries[$device] .= $selector.$target.'{'.implode(';', $declarations)."}\n";
            }
        }
    }

    /** @return list<string> */
    private function declarations(string $key, string $property, string $value): array
    {
        return match ($key) {
            'backgroundImage' => ["background-image:url(\"{$value}\")", 'background-size:cover', 'background-position:center'],
            'borderWidth' => ["border-width:{$value}", 'border-style:solid'],
            'shadow' => ['box-shadow:'.self::SHADOWS[$value]],
            default => ["{$property}:{$value}"],
        };
    }

    /** @param  array{desktop:string,tablet:string,mobile:string}  $queries */
    private function widgetExtras(array &$queries, array $widget): void
    {
        $s = $widget['settings'];
        $selector = '.pb-'.$widget['id'];

        if ($widget['type'] === 'post-grid') {
            $queries['desktop'] .= "{$selector} .pb-grid{grid-template-columns:repeat({$s['columns']},minmax(0,1fr))}\n";
            $queries['tablet'] .= "{$selector} .pb-grid{grid-template-columns:repeat({$s['columnsTablet']},minmax(0,1fr))}\n";
            $queries['mobile'] .= "{$selector} .pb-grid{grid-template-columns:repeat({$s['columnsMobile']},minmax(0,1fr))}\n";

            if ($s['ratio'] !== 'auto') {
                $queries['desktop'] .= "{$selector} .pb-card-img img{aspect-ratio:{$s['ratio']};object-fit:cover}\n";
            }
        }

        if ($widget['type'] === 'spacer') {
            $queries['desktop'] .= "{$selector}{height:{$s['height']}px}\n";
        }

        if ($widget['type'] === 'logo') {
            $queries['desktop'] .= "{$selector} img{height:{$s['height']}px;width:auto}\n";
        }
    }
}
