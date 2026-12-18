<!doctype html>
<html lang="{{ $blog->locale }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <script>document.documentElement.classList.add('js');</script>
  <title>{{ $seo->meta_title }}</title>
  <meta name="description" content="{{ $seo->meta_description }}">
  <link rel="canonical" href="{{ $seo->canonical }}">
  @if($pagination->prev_url)
  <link rel="prev" href="{{ $pagination->prev_url }}">
  @endif
  @if($pagination->next_url)
  <link rel="next" href="{{ $pagination->next_url }}">
  @endif

  <meta name="theme-color" content="#C94A08">
  <link rel="icon" href="/favicon.ico" sizes="any">
  <link rel="icon" type="image/png" sizes="192x192" href="/assets/img/comun/icono-192.png">
  <link rel="apple-touch-icon" href="/apple-touch-icon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bree+Serif&amp;family=Roboto+Slab:wght@400;700&amp;family=Roboto:wght@400;700&amp;display=swap">
  <link rel="stylesheet" href="/styles.css">
  <link rel="stylesheet" href="@templateAsset('blog.css')">
  <script src="/main.js" defer></script>
  <script src="/cookies.js" defer></script>
  @structuredData
</head>
<body>
@siteHeader
<main id="contenido">
  <section class="hero hero--simple degradado" aria-labelledby="titulo-pagina">
    <div class="hero__burbujas" aria-hidden="true"></div>
    <div class="hero__contenido contenedor">
      <nav class="miga breadcrumb" aria-label="Ruta de navegación">
        <ol>
          <li><a href="/">Inicio</a></li>
          @if($category)
          <li><a href="/blog/">Blog</a></li>
          <li aria-current="page">{{ $category->name }}</li>
          @else
          <li aria-current="page">Blog</li>
          @endif
        </ol>
      </nav>
      <h1 class="hero__titulo-simple" id="titulo-pagina">@if($category){{ $category->name }}@else Blog @endif</h1>
      @if($category && $category->description)
      <p class="blog-descripcion">{{ $category->description }}</p>
      @endif
    </div>
    <div class="divisor divisor--abajo" aria-hidden="true"></div>
  </section>

  <section class="seccion" aria-label="Artículos">
    <div class="contenedor">
      @if(count($categories) > 0)
      <nav class="blog-filtros cats" aria-label="Categorías">
        <a href="/blog/"@if(!$category) aria-current="page"@endif>Todas</a>
        @foreach($categories as $cat)
        <a href="{{ $cat->url }}"@if($category && $category->slug == $cat->slug) aria-current="page"@endif>{{ $cat->name }}</a>
        @endforeach
      </nav>
      @endif

      @if(count($articles) > 0)
      <ul class="blog__rejilla">
        @foreach($articles as $item)
        <li class="tarjeta-articulo">
          @if($item->featured_image)
          <img class="tarjeta-articulo__imagen" src="{{ $item->featured_image->url }}" width="{{ $item->featured_image->width }}" height="{{ $item->featured_image->height }}" loading="lazy" decoding="async" alt="{{ $item->featured_image->alt }}">
          @endif
          <div class="tarjeta-articulo__cuerpo">
            <p class="articulo-meta">
              @if($item->category)
              <span class="etiqueta-categoria">{{ $item->category->name }}</span>
              @endif
              <span><time datetime="{{ $item->published_at->toIso8601String() }}">{{ $item->published_at->translatedFormat('j \d\e F \d\e Y') }}</time></span>
              @if($item->reading_minutes)
              <span>{{ $item->reading_minutes }} min de lectura</span>
              @endif
            </p>
            <h2 class="tarjeta-articulo__titulo"><a class="tarjeta-articulo__enlace" href="{{ $item->url }}">{{ $item->title }}</a></h2>
            <p class="tarjeta-articulo__extracto">{{ $item->excerpt }}</p>
            <span class="tarjeta-articulo__leer" aria-hidden="true">Leer »</span>
          </div>
        </li>
        @endforeach
      </ul>
      @else
      <p class="blog-vacio">Todavía no hay artículos.</p>
      @endif

      @if($pagination->total > 1)
      <nav class="paginacion" aria-label="Paginación">
        @if($pagination->prev_url)
        <a href="{{ $pagination->prev_url }}" rel="prev" aria-label="Página anterior">‹</a>
        @endif
        @foreach($pagination->pages as $p)
        @if($p->gap)
        <span class="paginacion__hueco" aria-hidden="true">…</span>
        @else
        @if($p->current)
        <span aria-current="page">{{ $p->number }}</span>
        @else
        <a href="{{ $p->url }}">{{ $p->number }}</a>
        @endif
        @endif
        @endforeach
        @if($pagination->next_url)
        <a href="{{ $pagination->next_url }}" rel="next" aria-label="Página siguiente">›</a>
        @endif
      </nav>
      @endif
    </div>
  </section>
</main>
@siteFooter
</body>
</html>
