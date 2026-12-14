@if($pagination->total > 1)
<nav aria-label="Paginación">
<ul class="pb-pages">
@if($pagination->prev_url)
<li><a href="{{ $pagination->prev_url }}" rel="prev">{{ $s['prev'] }}</a></li>
@endif
@if($s['numbers'])
@foreach($pagination->pages as $page)
@if($page->gap)
<li><span class="pb-gap">…</span></li>
@elseif($page->current)
<li><span aria-current="page">{{ $page->number }}</span></li>
@else
<li><a href="{{ $page->url }}">{{ $page->number }}</a></li>
@endif
@endforeach
@endif
@if($pagination->next_url)
<li><a href="{{ $pagination->next_url }}" rel="next">{{ $s['next'] }}</a></li>
@endif
</ul>
</nav>
@endif
