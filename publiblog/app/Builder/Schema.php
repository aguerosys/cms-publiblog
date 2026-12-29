<?php

namespace App\Builder;

/**
 * Definición del constructor visual: qué bloques hay, qué ajustes tiene cada uno y qué estilos se pueden tocar.
 * Es la única fuente: el saneador valida contra ella, el compilador de CSS la usa y el editor genera sus
 * formularios a partir de ella.
 *
 * Un diseño es: { v, theme, templates: { post, archive, header, footer } }, y cada plantilla
 * { sections: [ { id, settings, style, advanced, columns: [ { id, style, advanced, widgets: [
 *   { id, type, settings, style, advanced } ] } ] } ] }.
 */
class Schema
{
    /** Nombre de la plantilla (blogs.template) que genera las páginas con el diseño del constructor. */
    public const TEMPLATE = 'constructor';

    public const VERSION = 1;

    /**
     * Las páginas (p. ej. «Quiénes somos») no son una plantilla del diseño: cada una es su propio documento
     * { v, sections } con la misma estructura. Usa la cabecera, el pie y los estilos globales del diseño.
     */
    public const PAGE = 'page';

    public const TEMPLATES = [
        'post' => 'Artículo',
        'archive' => 'Categoría y listado',
        'header' => 'Cabecera',
        'footer' => 'Pie',
    ];

    public const DEVICES = ['desktop', 'tablet', 'mobile'];

    public const SECTION_TAGS = ['div', 'section', 'header', 'footer', 'nav', 'aside', 'main', 'article'];

    public const LIMITS = ['sections' => 40, 'columns' => 6, 'widgets' => 60, 'code' => 200_000, 'text' => 5_000, 'css' => 100_000, 'links' => 30];

    /**
     * Bloques. `in` = en qué plantillas se pueden usar. `fields` = ajustes de contenido.
     *
     * @return array<string,array{label:string,group:string,in:list<string>,fields:array<string,array<string,mixed>>}>
     */
    public static function widgets(): array
    {
        $all = array_keys(self::TEMPLATES);
        $every = [...$all, self::PAGE];
        $crumbs = ['post', 'archive', self::PAGE];

        $text = fn (string $label, string $default = '') => ['type' => 'text', 'label' => $label, 'default' => $default];
        $bool = fn (string $label, bool $default = true) => ['type' => 'bool', 'label' => $label, 'default' => $default];
        $select = fn (string $label, array $options, string $default) => ['type' => 'select', 'label' => $label, 'options' => $options, 'default' => $default];
        $number = fn (string $label, int $default, int $min, int $max) => ['type' => 'number', 'label' => $label, 'default' => $default, 'min' => $min, 'max' => $max];
        $url = fn (string $label, string $default = '') => ['type' => 'url', 'label' => $label, 'default' => $default];

        return [
            // ---------- Artículo ----------
            'post-title' => ['label' => 'Título del artículo', 'group' => 'Artículo', 'in' => ['post'], 'fields' => []],
            'post-content' => ['label' => 'Contenido del artículo', 'group' => 'Artículo', 'in' => ['post'], 'fields' => []],
            'featured-image' => ['label' => 'Imagen destacada', 'group' => 'Artículo', 'in' => ['post'], 'fields' => []],
            'post-meta' => ['label' => 'Autor, fecha y lectura', 'group' => 'Artículo', 'in' => ['post'], 'fields' => [
                'author' => $bool('Mostrar autor'),
                'date' => $bool('Mostrar fecha'),
                'reading' => $bool('Mostrar tiempo de lectura'),
                'updated' => $bool('Mostrar fecha de actualización', false),
            ]],
            'category' => ['label' => 'Categoría', 'group' => 'Artículo', 'in' => ['post'], 'fields' => []],
            'breadcrumbs' => ['label' => 'Migas de pan', 'group' => 'Navegación', 'in' => $crumbs, 'fields' => [
                'home' => $text('Texto del enlace a la web (vacío: nombre del blog)'),
                'blog' => $text('Texto del enlace al blog', 'Blog'),
            ]],
            'toc' => ['label' => 'Tabla de contenidos', 'group' => 'Artículo', 'in' => ['post'], 'fields' => [
                'title' => $text('Título', 'Tabla de contenidos'),
                'sticky' => $bool('Fija al hacer scroll'),
            ]],
            'share' => ['label' => 'Compartir', 'group' => 'Artículo', 'in' => ['post'], 'fields' => [
                'label' => $text('Texto', 'Compartir:'),
                'whatsapp' => $bool('WhatsApp'),
                'facebook' => $bool('Facebook'),
                'x' => $bool('X'),
                'linkedin' => $bool('LinkedIn'),
            ]],

            // ---------- Página ----------
            'page-title' => ['label' => 'Título de la página', 'group' => 'Página', 'in' => [self::PAGE], 'fields' => []],

            // ---------- Categoría y listado ----------
            'archive-title' => ['label' => 'Título del listado', 'group' => 'Listado', 'in' => ['archive'], 'fields' => [
                'text' => $text('Título del listado general (vacío: nombre del blog). En una categoría sale su nombre.'),
            ]],
            'archive-description' => ['label' => 'Descripción', 'group' => 'Listado', 'in' => ['archive'], 'fields' => [
                'text' => ['type' => 'textarea', 'label' => 'Descripción del listado general. En una categoría sale la suya.', 'default' => ''],
            ]],
            'category-menu' => ['label' => 'Menú de categorías', 'group' => 'Listado', 'in' => ['archive'], 'fields' => [
                'all' => $text('Texto de «todas»', 'Todas'),
            ]],
            'post-grid' => ['label' => 'Rejilla de artículos', 'group' => 'Listado', 'in' => ['archive'], 'fields' => [
                'columns' => $number('Columnas en escritorio', 3, 1, 6),
                'columnsTablet' => $number('Columnas en tablet', 2, 1, 4),
                'columnsMobile' => $number('Columnas en móvil', 1, 1, 2),
                'layout' => $select('Tarjeta', ['card' => 'Imagen arriba', 'row' => 'Imagen al lado'], 'card'),
                'ratio' => $select('Proporción de la imagen', ['16/9' => '16:9', '4/3' => '4:3', '1/1' => 'Cuadrada', 'auto' => 'Original'], '16/9'),
                'image' => $bool('Imagen'),
                'category' => $bool('Categoría'),
                'excerpt' => $bool('Extracto'),
                'date' => $bool('Fecha'),
                'reading' => $bool('Tiempo de lectura', false),
                'more' => $text('Texto de «leer más» (vacío: sin enlace)', 'Leer artículo'),
                'empty' => $text('Texto si no hay artículos', 'Todavía no hay artículos.'),
            ]],
            'pagination' => ['label' => 'Paginación', 'group' => 'Listado', 'in' => ['archive'], 'fields' => [
                'prev' => $text('Texto de «anterior»', 'Anterior'),
                'next' => $text('Texto de «siguiente»', 'Siguiente'),
                'numbers' => $bool('Números de página'),
            ]],

            // ---------- Básicos ----------
            'heading' => ['label' => 'Título', 'group' => 'Básicos', 'in' => $every, 'fields' => [
                'text' => $text('Texto', 'Escribe un título'),
                'level' => $select('Nivel', ['h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'p' => 'Párrafo'], 'h2'),
                'url' => $url('Enlace'),
            ]],
            'text' => ['label' => 'Texto', 'group' => 'Básicos', 'in' => $every, 'fields' => [
                'html' => ['type' => 'rich', 'label' => 'Texto (admite <p>, <strong>, <em>, <a>, listas)', 'default' => '<p>Escribe aquí tu texto.</p>'],
            ]],
            'image' => ['label' => 'Imagen', 'group' => 'Básicos', 'in' => $every, 'fields' => [
                'src' => ['type' => 'image', 'label' => 'Imagen (URL o subir)', 'default' => ''],
                'alt' => $text('Texto alternativo'),
                'url' => $url('Enlace'),
            ]],
            'button' => ['label' => 'Botón', 'group' => 'Básicos', 'in' => $every, 'fields' => [
                'text' => $text('Texto', 'Saber más'),
                'url' => $url('Enlace', '#'),
                'variant' => $select('Estilo', ['solid' => 'Relleno', 'outline' => 'Borde'], 'solid'),
                'newTab' => $bool('Abrir en otra pestaña', false),
            ]],
            'menu' => ['label' => 'Menú', 'group' => 'Básicos', 'in' => $every, 'fields' => [
                'links' => ['type' => 'links', 'label' => 'Enlaces', 'default' => [['label' => 'Inicio', 'url' => '/'], ['label' => 'Blog', 'url' => '/blog/']]],
                'collapse' => $bool('En móvil, botón «Menú»'),
            ]],
            'logo' => ['label' => 'Logo', 'group' => 'Básicos', 'in' => ['header', 'footer'], 'fields' => [
                'src' => ['type' => 'image', 'label' => 'Imagen (vacío: nombre del blog)', 'default' => ''],
                'url' => $url('Enlace (vacío: la web)'),
                'height' => $number('Alto en píxeles', 40, 16, 200),
            ]],
            'divider' => ['label' => 'Separador', 'group' => 'Básicos', 'in' => $every, 'fields' => []],
            'spacer' => ['label' => 'Espacio', 'group' => 'Básicos', 'in' => $every, 'fields' => [
                'height' => $number('Alto en píxeles', 32, 4, 400),
            ]],
            'html' => ['label' => 'HTML libre', 'group' => 'Básicos', 'in' => $every, 'fields' => [
                'code' => ['type' => 'code', 'label' => 'HTML de la web del cliente (se publica tal cual)', 'default' => ''],
            ]],
        ];
    }

    /**
     * Estilos editables, con un valor por dispositivo. `css` = propiedad; `target` = selector añadido al del nodo.
     *
     * @return array<string,array{label:string,group:string,type:string,css:string,target?:string,options?:array<string,string>}>
     */
    public static function styles(): array
    {
        $s = fn (string $label, string $group, string $type, string $css, array $extra = []) => ['label' => $label, 'group' => $group, 'type' => $type, 'css' => $css] + $extra;
        $align = ['left' => 'Izquierda', 'center' => 'Centro', 'right' => 'Derecha', 'justify' => 'Justificado'];

        return [
            'color' => $s('Color del texto', 'Texto', 'color', 'color'),
            'linkColor' => $s('Color de los enlaces', 'Texto', 'color', 'color', ['target' => ' a']),
            'headingColor' => $s('Color de los títulos', 'Texto', 'color', 'color', ['target' => ' :is(h1,h2,h3,h4)']),
            'textAlign' => $s('Alineación', 'Texto', 'enum', 'text-align', ['options' => $align]),
            'fontFamily' => $s('Tipografía', 'Texto', 'font', 'font-family'),
            'fontSize' => $s('Tamaño', 'Texto', 'length', 'font-size'),
            'fontWeight' => $s('Grosor', 'Texto', 'enum', 'font-weight', ['options' => ['300' => 'Fina', '400' => 'Normal', '500' => 'Media', '600' => 'Seminegrita', '700' => 'Negrita', '800' => 'Extra']]),
            'lineHeight' => $s('Interlineado', 'Texto', 'number', 'line-height'),
            'letterSpacing' => $s('Espaciado de letras', 'Texto', 'length', 'letter-spacing'),
            'textTransform' => $s('Mayúsculas', 'Texto', 'enum', 'text-transform', ['options' => ['none' => 'Como está', 'uppercase' => 'MAYÚSCULAS', 'capitalize' => 'Cada Palabra']]),

            'background' => $s('Color de fondo', 'Fondo y borde', 'color', 'background-color'),
            'backgroundImage' => $s('Imagen de fondo (URL)', 'Fondo y borde', 'image', 'background-image'),
            'borderWidth' => $s('Grosor del borde', 'Fondo y borde', 'length', 'border-width'),
            'borderColor' => $s('Color del borde', 'Fondo y borde', 'color', 'border-color'),
            'borderRadius' => $s('Redondeo', 'Fondo y borde', 'length', 'border-radius'),
            'shadow' => $s('Sombra', 'Fondo y borde', 'enum', 'box-shadow', ['options' => ['none' => 'Sin sombra', 'sm' => 'Suave', 'md' => 'Media', 'lg' => 'Grande']]),

            'marginTop' => $s('Margen arriba', 'Espaciado', 'length', 'margin-top'),
            'marginBottom' => $s('Margen abajo', 'Espaciado', 'length', 'margin-bottom'),
            'paddingTop' => $s('Relleno arriba', 'Espaciado', 'length', 'padding-top'),
            'paddingRight' => $s('Relleno derecha', 'Espaciado', 'length', 'padding-right'),
            'paddingBottom' => $s('Relleno abajo', 'Espaciado', 'length', 'padding-bottom'),
            'paddingLeft' => $s('Relleno izquierda', 'Espaciado', 'length', 'padding-left'),

            'width' => $s('Ancho (columnas: en %)', 'Tamaño', 'length', 'width'),
            'maxWidth' => $s('Ancho máximo', 'Tamaño', 'length', 'max-width'),
            'minHeight' => $s('Alto mínimo', 'Tamaño', 'length', 'min-height'),
            'gap' => $s('Separación entre elementos', 'Tamaño', 'length', 'gap'),
            'verticalAlign' => $s('Alineación vertical', 'Tamaño', 'enum', 'align-items', ['options' => ['flex-start' => 'Arriba', 'center' => 'Centro', 'flex-end' => 'Abajo', 'stretch' => 'Estirar']]),
        ];
    }

    /** Ajustes propios de una sección (no son estilos por dispositivo). */
    public static function sectionFields(): array
    {
        return [
            'tag' => ['type' => 'select', 'label' => 'Etiqueta HTML', 'default' => 'div', 'options' => array_combine(self::SECTION_TAGS, self::SECTION_TAGS)],
            'full' => ['type' => 'bool', 'label' => 'Ancho completo (sin el máximo del contenido)', 'default' => false],
        ];
    }

    /** Ajustes avanzados de cualquier nodo. */
    public static function advancedFields(): array
    {
        return [
            'cssClass' => ['type' => 'text', 'label' => 'Clases CSS (las de la web del cliente)', 'default' => ''],
            'anchor' => ['type' => 'text', 'label' => 'ID (ancla)', 'default' => ''],
            'hideDesktop' => ['type' => 'bool', 'label' => 'Ocultar en escritorio', 'default' => false],
            'hideTablet' => ['type' => 'bool', 'label' => 'Ocultar en tablet', 'default' => false],
            'hideMobile' => ['type' => 'bool', 'label' => 'Ocultar en móvil', 'default' => false],
        ];
    }

    /** Estilos globales del diseño. */
    public static function themeFields(): array
    {
        $f = fn (string $type, string $label, mixed $default = '') => ['type' => $type, 'label' => $label, 'default' => $default];

        return [
            'stylesheets' => $f('urls', 'Hojas de estilo de la web (una URL por línea)', []),
            'favicon' => $f('url', 'Favicon (URL)'),
            'titleSuffix' => $f('text', 'Texto que sigue al título de cada página (p. ej. « | Blog Marca»)'),
            'fontBody' => $f('font', 'Tipografía del texto (vacío: la de la web)'),
            'fontHeading' => $f('font', 'Tipografía de los títulos'),
            'fontSize' => $f('length', 'Tamaño base del texto'),
            'colorText' => $f('color', 'Color del texto'),
            'colorHeading' => $f('color', 'Color de los títulos'),
            'colorAccent' => $f('color', 'Color principal (enlaces y botones)', '#4f46e5'),
            'colorBackground' => $f('color', 'Color de fondo'),
            'contentWidth' => $f('length', 'Ancho máximo del contenido', '1140px'),
            'headerOffset' => $f('length', 'Espacio para una cabecera fija (su alto)'),
            'headerOffsetMobile' => $f('length', 'El mismo espacio en móvil (vacío: igual)'),
            'css' => $f('css', 'CSS propio'),
            'headHtml' => $f('code', 'Código al final del <head> (analítica, etc.)'),
        ];
    }

    /** Lo que el editor necesita para pintar sus formularios. */
    public static function forEditor(): array
    {
        return [
            'templates' => self::TEMPLATES,
            'pageTemplate' => self::PAGE,
            'widgets' => self::widgets(),
            'styles' => self::styles(),
            'section' => self::sectionFields(),
            'advanced' => self::advancedFields(),
            'theme' => self::themeFields(),
            'limits' => self::LIMITS,
        ];
    }
}
