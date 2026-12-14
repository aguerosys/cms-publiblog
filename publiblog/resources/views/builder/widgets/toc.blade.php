@if(count($article->toc) > 1)
<nav class="{{ $s['sticky'] ? 'pb-toc-sticky' : '' }}" aria-label="{{ $s['title'] ?: 'Índice' }}">
@if($s['title'] !== '')
<p class="pb-toc-title">{{ $s['title'] }}</p>
@endif
<ol>
@foreach($article->toc as $heading)
<li><a href="#{{ $heading->id }}">{{ $heading->text }}</a></li>
@endforeach
</ol>
</nav>
@endif
