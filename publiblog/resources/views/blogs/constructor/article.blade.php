<!DOCTYPE html>
<html lang="{{ $blog->locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@builderTitle</title>
<meta name="description" content="{{ $seo->meta_description }}">
<link rel="canonical" href="{{ $seo->canonical }}">
<meta name="blog-article-id" content="{{ $article->public_id }}">
<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
@if($article->author)
<meta name="author" content="{{ $article->author->name }}">
@endif
<meta property="og:type" content="article">
<meta property="og:locale" content="{{ str_replace('-', '_', $blog->locale) }}">
<meta property="og:site_name" content="{{ $blog->name }}">
<meta property="og:title" content="{{ $seo->meta_title }}">
<meta property="og:description" content="{{ $seo->meta_description }}">
<meta property="og:url" content="{{ $seo->canonical }}">
@if($article->featured_image)
<meta property="og:image" content="{{ $blog->base_url }}{{ $article->featured_image->url }}">
@if($article->featured_image->width)
<meta property="og:image:width" content="{{ $article->featured_image->width }}">
@endif
@if($article->featured_image->height)
<meta property="og:image:height" content="{{ $article->featured_image->height }}">
@endif
<link rel="preload" as="image" href="{{ $article->featured_image->url }}">
@endif
<meta property="article:published_time" content="{{ $article->published_at->toIso8601String() }}">
<meta property="article:modified_time" content="{{ $article->updated_at->toIso8601String() }}">
@if($article->category)
<meta property="article:section" content="{{ $article->category->name }}">
@endif
<meta name="twitter:card" content="summary_large_image">
@builderHead
@structuredData
</head>
<body class="pb-body pb-post">
@siteHeader
<main>
<article>
@builderContent('post')
</article>
</main>
@siteFooter
</body>
</html>
