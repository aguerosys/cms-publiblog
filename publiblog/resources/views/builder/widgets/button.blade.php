@if($s['text'] !== '')
<a class="pb-btn pb-btn-{{ $s['variant'] }}" href="{{ $s['url'] !== '' ? $s['url'] : '#' }}"@if($s['newTab']) target="_blank" rel="noopener"@endif>{{ $s['text'] }}</a>
@endif
