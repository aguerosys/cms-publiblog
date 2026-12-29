<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    @php $pageMode = ($boot['mode'] ?? null) === 'page'; @endphp
    <title>{{ $pageMode ? 'Página «'.$boot['pageTitle'].'»' : 'Diseño' }} · {{ $blog->name }} · Publiblog</title>
    @vite(['resources/js/builder.js'])
</head>
<body class="bx">
<header class="bx-top">
    <div class="bx-brand">
        @if($pageMode)
            <a href="{{ $boot['urls']['blog'] }}" title="Volver a las páginas">← Páginas</a>
            <span>{{ $blog->domain }} · {{ $boot['pageTitle'] }}</span>
        @else
            <a href="{{ route('blogs.show', $blog) }}" title="Volver al blog">← {{ $blog->name }}</a>
            <span>{{ $blog->domain }}</span>
        @endif
    </div>
    <nav class="bx-tabs" data-tabs></nav>
    <div class="bx-actions">
        <div class="bx-group">
            <button type="button" data-device="desktop">Escritorio</button>
            <button type="button" data-device="tablet">Tablet</button>
            <button type="button" data-device="mobile">Móvil</button>
        </div>
        <div class="bx-group">
            <button type="button" data-undo title="Deshacer (Ctrl+Z)">↶</button>
            <button type="button" data-redo title="Rehacer (Ctrl+Y)">↷</button>
        </div>
        <span class="bx-status" data-status></span>
        <button type="button" data-history>Historial</button>
        <button type="button" data-save>Guardar borrador</button>
        <button type="button" class="bx-primary" data-publish>Publicar</button>
    </div>
</header>

<div class="bx-main">
    <aside class="bx-side" data-side></aside>
    <section class="bx-stage">
        <div class="bx-stagebar">
            @unless($pageMode)
                <label data-page-wrap>Ver en
                    <select data-page>
                        <option value="post">Un artículo</option>
                        <option value="archive">El listado</option>
                    </select>
                </label>
                <label data-article-wrap>Artículo <select data-article></select></label>
                <label data-category-wrap>Listado <select data-category></select></label>
            @endunless
            <span class="bx-hint">Haz clic en un elemento para editarlo; arrastra los bloques desde la izquierda.</span>
        </div>
        <div class="bx-canvas" data-canvas>
            {{-- Sin «allow-scripts»: el HTML libre del cliente nunca se ejecuta dentro del panel. --}}
            <iframe title="Vista previa" data-frame sandbox="allow-same-origin"></iframe>
        </div>
    </section>
</div>

<dialog class="bx-dialog" data-dialog></dialog>

<script type="application/json" id="pb-boot">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
</body>
</html>
