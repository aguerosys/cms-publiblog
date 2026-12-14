@if(! count($articles))
<p>{{ $s['empty'] }}</p>
@else
<div class="pb-grid">
@foreach($articles as $item)
<article class="pb-card{{ $s['layout'] === 'row' ? ' pb-card-row' : '' }}">
@if($s['image'] && $item->featured_image)
<a class="pb-card-img" href="{{ $item->url }}" tabindex="-1" aria-hidden="true"><img src="{{ $item->featured_image->url }}" alt="{{ $item->featured_image->alt }}"@if($item->featured_image->width ?? null) width="{{ $item->featured_image->width }}"@endif @if($item->featured_image->height ?? null) height="{{ $item->featured_image->height }}"@endif loading="lazy" decoding="async"></a>
@endif
<div>
@if($s['category'] && $item->category)
<a class="pb-card-cat" href="{{ $item->category->url }}">{{ $item->category->name }}</a>
@endif
<h2><a href="{{ $item->url }}">{{ $item->title }}</a></h2>
@if($s['excerpt'] && $item->excerpt !== '')
<p>{{ $item->excerpt }}</p>
@endif
@if($s['date'] || ($s['reading'] && $item->reading_minutes))
<div class="pb-card-meta">
@if($s['date'])
<time datetime="{{ $item->published_at->toIso8601String() }}">{{ $item->published_at->isoFormat('LL') }}</time>
@endif
@if($s['reading'] && $item->reading_minutes)
<span>{{ $item->reading_minutes }} min de lectura</span>
@endif
</div>
@endif
@if($s['more'] !== '')
<a class="pb-card-more" href="{{ $item->url }}" aria-label="{{ $s['more'] }}: {{ $item->title }}">{{ $s['more'] }}</a>
@endif
</div>
</article>
@endforeach
</div>
@endif
