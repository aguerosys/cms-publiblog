@php($description = $category ? ($category->description ?? '') : $s['text'])
@if(trim((string) $description) !== '')
<p>{{ $description }}</p>
@endif
