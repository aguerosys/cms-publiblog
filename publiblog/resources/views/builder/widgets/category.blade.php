@if($article->category)
<a href="{{ $article->category->url }}">{{ $article->category->name }}</a>
@endif
