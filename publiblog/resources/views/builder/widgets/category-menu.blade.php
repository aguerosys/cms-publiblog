@if(count($categories))
<nav aria-label="Categorías">
<ul class="pb-catmenu">
<li><a href="/{{ config('publiblog.public_prefix') }}/"@if(! $category) aria-current="page"@endif>{{ $s['all'] ?: 'Todas' }}</a></li>
@foreach($categories as $item)
<li><a href="{{ $item->url }}"@if($category && $category->slug === $item->slug) aria-current="page"@endif>{{ $item->name }}</a></li>
@endforeach
</ul>
</nav>
@endif
