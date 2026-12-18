<!doctype html>
<html lang="{{ $blog->locale }}" class="no-js">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <script>document.documentElement.className = document.documentElement.className.replace('no-js', 'js');</script>
  <title>{{ $seo->meta_title }}</title>
  <meta name="description" content="{{ $seo->meta_description }}">
  <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
  <link rel="canonical" href="{{ $seo->canonical }}">
  @if($pagination->prev_url)
  <link rel="prev" href="{{ $pagination->prev_url }}">
  @endif
  @if($pagination->next_url)
  <link rel="next" href="{{ $pagination->next_url }}">
  @endif
  <meta name="theme-color" content="#009ee0">

  <meta property="og:locale" content="es_ES">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="{{ $blog->name }}">
  <meta property="og:title" content="{{ $seo->meta_title }}">
  <meta property="og:description" content="{{ $seo->meta_description }}">
  <meta property="og:url" content="{{ $seo->canonical }}">

  <link rel="icon" href="/assets/img/favicon-32.png" sizes="32x32" type="image/png">
  <link rel="icon" href="/assets/img/icono-192.png" sizes="192x192" type="image/png">
  <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&amp;display=swap">

  <link rel="stylesheet" href="/assets/css/styles.css">
  <link rel="stylesheet" href="@templateAsset('blog.css')">
  <script src="/assets/js/cookies.js" defer></script>
  <script src="/assets/js/main.js" defer></script>

  @structuredData
</head>
<body>
@siteHeader

<main id="contenido">

  <section class="portada-interior portada-interior--blog" aria-labelledby="titulo-blog">
    <div class="contenedor portada-interior__contenido">
      <p class="portada-interior__antetitulo">Blog de Hoswedaje</p>
      <h1 class="portada-interior__lema" id="titulo-blog">@if($category){{ $category->name }}@else Las noticias del “wecindario” @endif</h1>
      @if($category)
      @if($category->description)
      <p class="portada-interior__descripcion">{{ $category->description }}</p>
      @endif
      @endif
    </div>
  </section>

  @if($category)
  <nav class="migas breadcrumb" aria-label="Migas de pan">
    <div class="contenedor">
      <ol>
        <li><a href="/">Inicio</a></li>
        <li><a href="/blog/">Blog</a></li>
        <li><span aria-current="page">{{ $category->name }}</span></li>
      </ol>
    </div>
  </nav>
  @endif

  <section class="seccion seccion--compacta blog-listado" aria-labelledby="titulo-blog">
    <div class="contenedor">

      @if(count($categories) > 0)
      <nav class="cats-menu" aria-label="Categorías del blog">
        <ul class="cats">
          <li><a href="/blog/"@if(!$category) aria-current="page"@endif>Todas</a></li>
          @foreach($categories as $cat)
          <li><a href="{{ $cat->url }}"@if($category)@if($category->slug == $cat->slug) aria-current="page"@endif @endif>{{ $cat->name }}</a></li>
          @endforeach
        </ul>
      </nav>
      @endif

      <ul class="blog__lista blog-tarjetas">
        @forelse($articles as $item)
        <li>
          <article class="entrada">
            @if($item->featured_image)
            <a class="entrada__imagen" href="{{ $item->url }}" tabindex="-1" aria-hidden="true">
              <img src="{{ $item->featured_image->url }}" alt="" width="{{ $item->featured_image->width }}" height="{{ $item->featured_image->height }}" loading="lazy">
            </a>
            @endif
            <div class="entrada__cuerpo">
              <h2 class="entrada__titulo"><a href="{{ $item->url }}">{{ $item->title }}</a></h2>
              <p class="entrada__meta">
                <time datetime="{{ $item->published_at->toIso8601String() }}">{{ $item->published_at->translatedFormat('j \d\e F \d\e Y') }}</time>
                @if($item->category)<span aria-hidden="true">|</span> <a href="{{ $item->category->url }}">{{ $item->category->name }}</a>@endif
                @if($item->reading_minutes)<span aria-hidden="true">·</span> {{ $item->reading_minutes }} min @endif
              </p>
              @if($item->excerpt)
              <p class="entrada__resumen">{{ $item->excerpt }}</p>
              @endif
              <p class="entrada__mas"><a href="{{ $item->url }}">Leer más<span class="solo-lectores">: {{ $item->title }}</span><svg aria-hidden="true"><use href="#i-flecha"/></svg></a></p>
            </div>
          </article>
        </li>
        @empty
        <li class="blog-listado__vacio">Todavía no hay artículos. Vuelve pronto.</li>
        @endforelse
      </ul>

      @if($pagination->total > 1)
      <nav class="paginacion" aria-label="Paginación">
        <ul>
          @if($pagination->prev_url)
          <li><a class="paginacion__flecha paginacion__flecha--anterior" href="{{ $pagination->prev_url }}" rel="prev"><svg aria-hidden="true"><use href="#i-flecha"/></svg>Anterior</a></li>
          @endif
          @foreach($pagination->pages as $pagina)
          @if($pagina->gap)
          <li><span class="paginacion__hueco" aria-hidden="true">…</span></li>
          @else
          @if($pagina->current)
          <li><span class="paginacion__numero" aria-current="page"><span class="solo-lectores">Página </span>{{ $pagina->number }}</span></li>
          @else
          <li><a class="paginacion__numero" href="{{ $pagina->url }}"><span class="solo-lectores">Página </span>{{ $pagina->number }}</a></li>
          @endif
          @endif
          @endforeach
          @if($pagination->next_url)
          <li><a class="paginacion__flecha" href="{{ $pagination->next_url }}" rel="next">Siguiente<svg aria-hidden="true"><use href="#i-flecha"/></svg></a></li>
          @endif
        </ul>
      </nav>
      @endif

    </div>
  </section>

</main>

@siteFooter
</body>
</html>
