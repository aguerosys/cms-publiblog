<!doctype html>
<html lang="{{ $blog->locale }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <script>document.documentElement.classList.add('js');</script>
  <title>{{ $seo->meta_title }}</title>
  <meta name="description" content="{{ $seo->meta_description }}">
  <link rel="canonical" href="{{ $seo->canonical }}">
  <meta name="blog-article-id" content="{{ $article->public_id }}">
  <meta property="og:title" content="{{ $seo->meta_title }}">
  <meta property="og:description" content="{{ $seo->meta_description }}">
  <meta property="og:url" content="{{ $seo->canonical }}">
  <meta property="og:type" content="article">
  <meta property="og:site_name" content="{{ $blog->name }}">
  @if($article->featured_image)
  <meta property="og:image" content="{{ $blog->base_url }}{{ $article->featured_image->url }}">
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
    <div class="hero__contenido contenedor post-cabecera">
      <nav class="miga breadcrumb" aria-label="Ruta de navegación">
        <ol>
          <li><a href="/">Inicio</a></li>
          <li><a href="/blog/">Blog</a></li>
          @if($article->category)
          <li><a href="{{ $article->category->url }}">{{ $article->category->name }}</a></li>
          @endif
          <li aria-current="page">{{ $article->title }}</li>
        </ol>
      </nav>
      <p class="articulo-meta">
        @if($article->category)
        <span class="etiqueta-categoria">{{ $article->category->name }}</span>
        @endif
        <span><time datetime="{{ $article->published_at->toIso8601String() }}">{{ $article->published_at->translatedFormat('j \d\e F \d\e Y') }}</time></span>
        <span>{{ $article->reading_minutes }} min de lectura</span>
        @if($article->author)
        <span>Por {{ $article->author->name }}</span>
        @endif
      </p>
      <h1 class="post-cabecera__titulo" id="titulo-pagina">{{ $article->title }}</h1>
      @if($article->excerpt)
      <p class="post-cabecera__entradilla">{{ $article->excerpt }}</p>
      @endif
    </div>
    <div class="divisor divisor--abajo" aria-hidden="true"></div>
  </section>

  <div class="contenedor">
    @if($article->featured_image)
    <div class="post-imagen">
      <img src="{{ $article->featured_image->url }}" width="{{ $article->featured_image->width }}" height="{{ $article->featured_image->height }}" decoding="async" fetchpriority="high" alt="{{ $article->featured_image->alt }}">
    </div>
    @endif
    <div class="post-disposicion @if(count($article->toc) > 1) post-disposicion--con-indice @endif">
      @if(count($article->toc) > 1)
      <nav class="post-indice" aria-labelledby="indice-titulo">
        <h2 id="indice-titulo">Contenido</h2>
        <ol>
          @foreach($article->toc as $entrada)
          <li><a href="#{{ $entrada->id }}">{{ $entrada->text }}</a></li>
          @endforeach
        </ol>
      </nav>
      @endif
      <article class="post-contenido">
        <div class="post-body">
          {!! $article->body_html !!}
        </div>

        @if(count($article->categories) > 0)
        <p class="post-categorias"><span>Categorías:</span>
          @foreach($article->categories as $cat)
          <a href="{{ $cat->url }}">{{ $cat->name }}</a>
          @endforeach
        </p>
        @endif

        <div class="caja-cta">
          <h2>¿Quieres aplicar esto a tu web?</h2>
          <p>Te ayudamos a convertir estas ideas en resultados para tu negocio.</p>
          <a class="boton boton--blanco" href="#contacto">Solicita una auditoría gratuita</a>
        </div>
      </article>
    </div>
  </div>
</main>
@siteFooter
</body>
</html>
