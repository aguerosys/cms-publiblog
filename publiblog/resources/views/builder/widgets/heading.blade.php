@if($s['text'] !== '')
<{{ $s['level'] }} class="pb-h-{{ $s['level'] }}">@if($s['url'] !== '')<a href="{{ $s['url'] }}">{{ $s['text'] }}</a>@else{{ $s['text'] }}@endif</{{ $s['level'] }}>
@endif
