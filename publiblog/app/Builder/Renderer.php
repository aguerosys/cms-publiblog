<?php

namespace App\Builder;

use App\Services\TemplateAssets;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pinta un diseño del constructor. Es el único que lo hace: la vista previa del editor y las páginas que se
 * publican salen de aquí.
 *
 * El contexto lo prepara ArticleRenderer: design (normalizado), edit (marcas para el editor), active (plantilla
 * que se está editando) y mask (el validador no revisa el HTML libre).
 */
class Renderer
{
    /** @var array<string,string> huella del diseño => CSS */
    private array $css = [];

    public function __construct(private CssCompiler $compiler)
    {
    }

    public function css(array $design): string
    {
        return $this->css[sha1((string) json_encode($design))] ??= $this->compiler->compile($design);
    }

    /** Ruta (relativa a /blog/) del CSS de un diseño: el nombre cambia con el contenido, así no hay cachés viejas. */
    public function cssFile(array $design): string
    {
        return TemplateAssets::DIR.'/design-'.substr(sha1($this->css($design)), 0, 8).'.css';
    }

    /** Lo que el diseño añade al <head>: las hojas de la web, el CSS del diseño, el favicon y el código propio. */
    public function head(?object $context): string
    {
        $design = $this->design($context);
        $theme = $design['theme'];
        $out = [];

        foreach ($theme['stylesheets'] as $href) {
            $out[] = '<link rel="stylesheet" href="'.e($href).'">';
        }

        // Una página lleva además las reglas de sus propios bloques, en el mismo HTML. En el editor, todo junto
        // en una sola etiqueta: así la vista previa la sustituye entera al editar.
        $page = ! empty($context->pageSections) ? $this->compiler->compilePage($context->pageSections) : '';

        if (! empty($context->edit)) {
            $out[] = "<style>\n".$this->css($design).$page.'</style>';
        } else {
            $out[] = '<link rel="stylesheet" href="/'.trim((string) config('publiblog.public_prefix'), '/').'/'.$this->cssFile($design).'">';

            if ($page !== '') {
                $out[] = "<style>\n".$page.'</style>';
            }
        }

        if ($theme['favicon'] !== '') {
            $out[] = '<link rel="icon" href="'.e($theme['favicon']).'">';
        }

        if ($theme['headHtml'] !== '' && empty($context->mask)) {
            $out[] = $theme['headHtml'];
        }

        return implode("\n", $out);
    }

    /** El <title>: con el texto añadido del diseño, sin repetir la marca si el título ya la lleva. */
    public function pageTitle(?object $context, string $title, string $brand): string
    {
        $suffix = $this->design($context)['theme']['titleSuffix'];

        if ($suffix === '' || ($brand !== '' && Str::contains(Str::lower($title), Str::lower($brand)))) {
            return $title;
        }

        return $title.' '.ltrim($suffix);
    }

    /**
     * El contenido de una plantilla del diseño.
     *
     * @param  array<string,mixed>  $vars  las variables de la vista (blog, article, articles…)
     */
    public function content(?object $context, string $template, array $vars): string
    {
        $design = $this->design($context);
        $editing = ! empty($context->edit) && ($context->active ?? null) === $template;
        $data = array_intersect_key($vars, array_flip(['blog', 'article', 'page', 'seo', 'articles', 'category', 'categories', 'pagination']))
            + ['edit' => $editing, 'mask' => ! empty($context->mask)];

        $out = '';

        // Una página no es una plantilla del diseño: sus bloques viajan con ella.
        $sections = $template === Schema::PAGE ? ($context->pageSections ?? []) : ($design['templates'][$template]['sections'] ?? []);

        foreach ($sections as $section) {
            $out .= $this->section($section, $data);
        }

        // Una plantilla sin nada que enseñar sigue pudiendo recibir bloques en el editor.
        if ($editing && $out === '') {
            $out = '<div class="pb-empty" data-pb-root>Esta parte está vacía. Añade una sección.</div>';
        }

        return $out;
    }

    private function section(array $section, array $data): string
    {
        // «HTML libre» solo y sin ajustes (la cabecera y el pie importados): se publica sin envoltorios, con la
        // misma estructura que en la web del cliente (sus selectores y su «position: sticky» siguen funcionando).
        if (! $data['edit'] && Sanitizer::isPlainHtml($section)) {
            return implode("\n", array_map(
                fn (array $widget) => trim(view('builder.widgets.html', $data + ['s' => $widget['settings'], 'w' => $widget])->render()),
                $section['columns'][0]['widgets'],
            ))."\n";
        }

        $columns = '';

        foreach ($section['columns'] as $column) {
            $inner = '';

            foreach ($column['widgets'] as $widget) {
                $inner .= $this->widget($widget, $data);
            }

            // Una columna sin nada (p. ej. el índice en un artículo sin apartados) no ocupa sitio.
            if ($inner === '' && ! $data['edit'] && $this->isBare($column)) {
                continue;
            }

            $columns .= '<div'.$this->attributes($column, 'pb-col', $data, 'column').'>'.$inner.'</div>';
        }

        if ($columns === '') {
            return '';
        }

        $tag = $section['settings']['tag'];
        $class = 'pb-sec'.($section['settings']['full'] ? ' pb-full' : '');

        return "<{$tag}".$this->attributes($section, $class, $data, 'section')."><div class=\"pb-wrap\">{$columns}</div></{$tag}>\n";
    }

    private function widget(array $widget, array $data): string
    {
        $inner = trim(view('builder.widgets.'.$widget['type'], $data + ['s' => $widget['settings'], 'w' => $widget])->render());

        if ($inner === '') {
            if (! $data['edit']) {
                return '';
            }

            $label = Schema::widgets()[$widget['type']]['label'];
            $inner = '<div class="pb-empty">'.e($label).': sin nada que mostrar aquí</div>';
        }

        return '<div'.$this->attributes($widget, 'pb-w pb-w-'.$widget['type'], $data, 'widget').'>'.$inner.'</div>';
    }

    /** ¿Columna sin ajustes que la hagan visible por sí sola? */
    private function isBare(array $node): bool
    {
        foreach ($node['style'] as $values) {
            if (array_intersect(array_keys($values), ['background', 'backgroundImage', 'borderWidth', 'minHeight'])) {
                return false;
            }
        }

        return true;
    }

    private function attributes(array $node, string $class, array $data, string $kind): string
    {
        $advanced = $node['advanced'];
        $classes = [$class, 'pb-'.$node['id']];

        if ($custom = trim((string) preg_replace('/[^A-Za-z0-9_\- ]+/', ' ', $advanced['cssClass']))) {
            $classes[] = $custom;
        }

        // En el editor nada se oculta: hay que poder seleccionarlo.
        if (! $data['edit']) {
            foreach (['hideDesktop' => 'pb-hide-d', 'hideTablet' => 'pb-hide-t', 'hideMobile' => 'pb-hide-m'] as $key => $hide) {
                if ($advanced[$key]) {
                    $classes[] = $hide;
                }
            }
        }

        $out = ' class="'.e(implode(' ', $classes)).'"';

        if ($anchor = trim((string) preg_replace('/[^A-Za-z0-9_\-]+/', '-', $advanced['anchor']), '-')) {
            $out .= ' id="'.e($anchor).'"';
        }

        return $data['edit'] ? $out.' data-pb-node="'.e($node['id']).'" data-pb-kind="'.$kind.'"' : $out;
    }

    private function design(?object $context): array
    {
        if (empty($context->design)) {
            throw new RuntimeException('La plantilla del constructor solo se puede generar desde Publiblog.');
        }

        return $context->design;
    }
}
