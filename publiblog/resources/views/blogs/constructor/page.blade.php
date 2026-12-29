<!DOCTYPE html>
<html lang="{{ $blog->locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@builderTitle</title>
@if($seo->meta_description !== '')
<meta name="description" content="{{ $seo->meta_description }}">
@endif
<link rel="canonical" href="{{ $seo->canonical }}">
<meta name="blog-page-id" content="{{ $page->id }}">
<meta name="robots" content="{{ $page->noindex ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' }}">
<meta property="og:type" content="website">
<meta property="og:locale" content="{{ str_replace('-', '_', $blog->locale) }}">
<meta property="og:site_name" content="{{ $blog->name }}">
<meta property="og:title" content="{{ $seo->meta_title }}">
@if($seo->meta_description !== '')
<meta property="og:description" content="{{ $seo->meta_description }}">
@endif
<meta property="og:url" content="{{ $seo->canonical }}">
<meta name="twitter:card" content="summary">
@builderHead
@structuredData
</head>
<body class="pb-body pb-page">
@siteHeader
<main>
@builderContent('page')
</main>
@siteFooter
</body>
</html>
