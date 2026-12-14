@if($s['src'] !== '')
@if($s['url'] !== '')
<a href="{{ $s['url'] }}"><img src="{{ $s['src'] }}" alt="{{ $s['alt'] }}" loading="lazy" decoding="async"></a>
@else
<img src="{{ $s['src'] }}" alt="{{ $s['alt'] }}" loading="lazy" decoding="async">
@endif
@endif
