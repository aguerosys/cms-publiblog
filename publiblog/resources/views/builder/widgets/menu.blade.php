@if(count($s['links']))
<nav class="pb-menu{{ $s['collapse'] ? ' pb-menu-collapse' : '' }}">
@if($s['collapse'])
<input class="pb-menu-toggle" type="checkbox" id="pbm-{{ $w['id'] }}">
<label class="pb-menu-btn" for="pbm-{{ $w['id'] }}">Menú</label>
@endif
<ul>
@foreach($s['links'] as $link)
<li><a href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>
@endforeach
</ul>
</nav>
@endif
