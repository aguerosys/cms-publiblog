@if($s['code'] !== '')
@if($mask)
<div data-pb-raw></div>
@else
{{-- HTML del propio equipo (solo superadmin): se publica tal cual; es texto, nunca se ejecuta como PHP. --}}
{!! $s['code'] !!}
@endif
@endif
