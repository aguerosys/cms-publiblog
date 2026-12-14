<p class="pb-meta">
@if($s['author'] && $article->author)
<span>Por <strong>{{ $article->author->name }}</strong></span>
@endif
@if($s['date'])
<time datetime="{{ $article->published_at->toIso8601String() }}">{{ $article->published_at->isoFormat('LL') }}</time>
@endif
@if($s['updated'] && $article->updated_at->format('Y-m-d') !== $article->published_at->format('Y-m-d'))
<span>Actualizado el {{ $article->updated_at->isoFormat('LL') }}</span>
@endif
@if($s['reading'])
<span>{{ $article->reading_minutes }} min de lectura</span>
@endif
</p>
