<?php

namespace App\Builder;

use App\Models\Blog;

/**
 * El diseño del que parte un blog. Los identificadores son fijos: el nombre del CSS depende del diseño y
 * tiene que salir igual cada vez que se genera.
 */
class DefaultDesign
{
    public static function for(Blog $blog): array
    {
        $n = 0;
        $id = function () use (&$n) {
            return 'ndef'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
        };
        $widget = fn (string $type, array $settings = [], array $style = []) => ['id' => $id(), 'type' => $type, 'settings' => $settings, 'style' => ['desktop' => $style]];
        $column = fn (array $widgets, array $style = [], array $mobile = []) => ['id' => $id(), 'style' => ['desktop' => $style, 'mobile' => $mobile], 'widgets' => $widgets];
        $section = fn (array $columns, array $style = [], array $settings = [], array $mobile = []) => ['id' => $id(), 'settings' => $settings, 'style' => ['desktop' => $style, 'mobile' => $mobile], 'columns' => $columns];
        $narrow = ['maxWidth' => '820px'];

        return [
            'v' => Schema::VERSION,
            'theme' => [
                'colorAccent' => '#4f46e5',
                'colorText' => '#1f2937',
                'colorHeading' => '#111827',
                'colorBackground' => '#ffffff',
                'fontBody' => "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
                'fontSize' => '17px',
                'contentWidth' => '1140px',
            ],
            'templates' => [
                'header' => ['sections' => [
                    $section([
                        // En móvil, logo y botón «Menú» siguen en la misma fila.
                        $column([$widget('logo')], ['width' => '30%'], ['width' => '60%']),
                        $column([$widget('menu', [], ['textAlign' => 'right'])], ['width' => '70%'], ['width' => '40%']),
                    ], ['paddingTop' => '18px', 'paddingBottom' => '18px', 'verticalAlign' => 'center', 'borderWidth' => '0 0 1px 0'], ['tag' => 'header']),
                ]],
                'post' => ['sections' => [
                    $section([$column([
                        $widget('breadcrumbs'),
                        $widget('category'),
                        $widget('post-title'),
                        $widget('post-meta'),
                        $widget('featured-image'),
                    ], ['width' => '75%'])], ['paddingTop' => '40px']),
                    $section([
                        $column([$widget('toc')], ['width' => '26%']),
                        $column([$widget('post-content'), $widget('divider'), $widget('share')], ['width' => '64%']),
                    ], ['paddingTop' => '40px', 'paddingBottom' => '64px', 'gap' => '56px']),
                ]],
                'archive' => ['sections' => [
                    $section([$column([
                        $widget('breadcrumbs'),
                        $widget('archive-title'),
                        $widget('archive-description'),
                        $widget('category-menu'),
                    ])], ['paddingTop' => '40px']),
                    $section([$column([$widget('post-grid'), $widget('pagination')])], ['paddingTop' => '32px', 'paddingBottom' => '64px']),
                ]],
                'footer' => ['sections' => [
                    $section([$column([$widget('text', ['html' => '<p>© '.e($blog->name).'</p>'], ['textAlign' => 'center'])])],
                        ['paddingTop' => '24px', 'paddingBottom' => '24px', 'background' => '#f3f4f6'], ['tag' => 'footer']),
                ]],
            ],
        ];
    }
}
