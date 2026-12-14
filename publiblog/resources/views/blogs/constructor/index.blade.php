<!DOCTYPE html>
<html lang="{{ $blog->locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@builderTitle</title>
<meta name="description" content="{{ $seo->meta_description }}">
<link rel="canonical" href="{{ $seo->canonical }}">
@if($pagination->prev_url)
<link rel="prev" href="{{ $pagination->prev_url }}">
@endif
@if($pagination->next_url)
<link rel="next" href="{{ $pagination->next_url }}">
@endif
<meta name="robots" content="index, follow, max-image-preview:large">
<meta property="og:type" content="website">
<meta property="og:locale" content="{{ str_replace('-', '_', $blog->locale) }}">
<meta property="og:site_name" content="{{ $blog->name }}">
<meta property="og:title" content="{{ $seo->meta_title }}">
<meta property="og:description" content="{{ $seo->meta_description }}">
<meta property="og:url" content="{{ $seo->canonical }}">
@builderHead
@structuredData
</head>
<body class="pb-body pb-archive">
@siteHeader
<main>
@builderContent('archive')
</main>
@siteFooter
</body>
</html>
