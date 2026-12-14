@if($article->featured_image)
<figure><img src="{{ $article->featured_image->url }}" alt="{{ $article->featured_image->alt }}"@if($article->featured_image->width) width="{{ $article->featured_image->width }}"@endif @if($article->featured_image->height) height="{{ $article->featured_image->height }}"@endif fetchpriority="high" decoding="async"></figure>
@endif
