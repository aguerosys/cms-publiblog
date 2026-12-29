<nav aria-label="Migas de pan">
<ol class="pb-crumbs">
<li><a href="{{ $blog->base_url }}/">{{ $s['home'] !== '' ? $s['home'] : $blog->name }}</a></li>
@isset($page)
<li aria-current="page">{{ $page->title }}</li>
@elseif(isset($article))
<li><a href="/{{ config('publiblog.public_prefix') }}/">{{ $s['blog'] ?: 'Blog' }}</a></li>
@if($article->category)
<li><a href="{{ $article->category->url }}">{{ $article->category->name }}</a></li>
@endif
<li aria-current="page">{{ $article->title }}</li>
@else
@if($category)
<li><a href="/{{ config('publiblog.public_prefix') }}/">{{ $s['blog'] ?: 'Blog' }}</a></li>
<li aria-current="page">{{ $category->name }}</li>
@else
<li aria-current="page">{{ $s['blog'] ?: 'Blog' }}</li>
@endif
@endisset
</ol>
</nav>
