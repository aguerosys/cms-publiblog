<div class="pb-share">
@if($s['label'] !== '')
<span>{{ $s['label'] }}</span>
@endif
@if($s['whatsapp'])
<a href="https://wa.me/?text={{ rawurlencode($article->title.' '.$article->url) }}" target="_blank" rel="noopener nofollow">WhatsApp</a>
@endif
@if($s['facebook'])
<a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($article->url) }}" target="_blank" rel="noopener nofollow">Facebook</a>
@endif
@if($s['x'])
<a href="https://twitter.com/intent/tweet?url={{ rawurlencode($article->url) }}&amp;text={{ rawurlencode($article->title) }}" target="_blank" rel="noopener nofollow">X</a>
@endif
@if($s['linkedin'])
<a href="https://www.linkedin.com/sharing/share-offsite/?url={{ rawurlencode($article->url) }}" target="_blank" rel="noopener nofollow">LinkedIn</a>
@endif
</div>
