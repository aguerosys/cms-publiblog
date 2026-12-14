<a href="{{ $s['url'] !== '' ? $s['url'] : $blog->base_url.'/' }}">@if($s['src'] !== '')<img src="{{ $s['src'] }}" alt="{{ $blog->name }}">@else{{ $blog->name }}@endif</a>
