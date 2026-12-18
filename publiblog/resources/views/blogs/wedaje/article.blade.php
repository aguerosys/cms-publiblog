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
  <meta name="blog-article-id" content="{{ $article->public_id }}">
  <meta name="theme-color" content="#009ee0">

  <meta property="og:locale" content="es_ES">
  <meta property="og:type" content="article">
  <meta property="og:site_name" content="{{ $blog->name }}">
  <meta property="og:title" content="{{ $seo->meta_title }}">
  <meta property="og:description" content="{{ $seo->meta_description }}">
  <meta property="og:url" content="{{ $seo->canonical }}">
  @if($article->featured_image)
  <meta property="og:image" content="{{ $blog->base_url }}{{ $article->featured_image->url }}">
  <meta name="twitter:card" content="summary_large_image">
  @endif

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

  <section class="portada-interior portada-interior--blog" aria-labelledby="titulo-articulo">
    <div class="contenedor portada-interior__contenido">
      <p class="portada-interior__antetitulo">@if($article->category){{ $article->category->name }}@else Blog de Hoswedaje @endif</p>
      <h1 class="portada-interior__lema portada-interior__lema--post" id="titulo-articulo">{{ $article->title }}</h1>
    </div>
  </section>

  @if($article->category)
  <nav class="migas breadcrumb" aria-label="Migas de pan">
    <div class="contenedor">
      <ol>
        <li><a href="/">Inicio</a></li>
        <li><a href="/blog/">Blog</a></li>
        <li><a href="{{ $article->category->url }}">{{ $article->category->name }}</a></li>
      </ol>
    </div>
  </nav>
  @endif

  <article class="seccion seccion--compacta post" aria-labelledby="titulo-articulo">
    <div class="contenedor post__contenedor @if(count($article->toc) > 1) post--con-indice @endif">

      <header class="post__cabecera">
        <p class="post__meta">
          <time datetime="{{ $article->published_at->toIso8601String() }}">{{ $article->published_at->translatedFormat('j \d\e F \d\e Y') }}</time>
          @if($article->author)<span class="post__separador" aria-hidden="true">·</span> <span>Por {{ $article->author->name }}</span>@endif
          <span class="post__separador" aria-hidden="true">·</span> <span>{{ $article->reading_minutes }} min de lectura</span>
        </p>
        @if($article->featured_image)
        <figure class="post__imagen">
          <img src="{{ $article->featured_image->url }}" alt="{{ $article->featured_image->alt }}" width="{{ $article->featured_image->width }}" height="{{ $article->featured_image->height }}" fetchpriority="high">
        </figure>
        @endif
      </header>

      @if(count($article->toc) > 1)
      <aside class="post__lateral">
        <nav class="indice post__indice" aria-label="Índice del artículo">
          <p class="indice__titulo">En este artículo</p>
          <ol>
            @foreach($article->toc as $entrada)
            <li class="indice__nivel-{{ $entrada->level }}"><a href="#{{ $entrada->id }}">{{ $entrada->text }}</a></li>
            @endforeach
          </ol>
          <p class="post__indice-volver"><a href="/blog/">← Todas las noticias</a></p>
        </nav>
      </aside>
      @endif

      <div class="post__principal">
        <div class="post-body">
{!! $article->body_html !!}
        </div>

        @if(count($article->categories) > 0)
        <nav class="post__categorias" aria-label="Categorías del artículo">
          <span class="post__categorias-titulo">Categorías:</span>
          <ul class="cats cats--compacto">
            @foreach($article->categories as $cat)
            <li><a href="{{ $cat->url }}">{{ $cat->name }}</a></li>
            @endforeach
          </ul>
        </nav>
        @endif

        <p class="post__volver">
          <a class="boton boton--azul" href="/blog/"><svg aria-hidden="true"><use href="#i-flecha"/></svg>Ver todas las noticias</a>
        </p>
      </div>

    </div>
  </article>

</main>

@siteFooter
</body>
</html>
