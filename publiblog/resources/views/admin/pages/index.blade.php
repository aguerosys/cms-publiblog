@extends('admin.layouts.app')

@section('title', 'Páginas · '.$blog->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Páginas</h1>
            <p class="text-sm text-gray-500">{{ $blog->name }} · {{ $blog->domain }}</p>
        </div>
        <a href="{{ route('blogs.show', $blog) }}" class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm hover:bg-gray-50">Volver al blog</a>
    </div>

    <p class="mb-4 text-sm text-gray-600">
        Páginas sueltas del sitio (por ejemplo «Quiénes somos» o «Contacto») que se diseñan con el mismo editor y viven dentro del blog:
        <span class="font-mono">{{ $blog->blogUrl() }}/<em>dirección</em>/</span>. Usan la cabecera, el pie y los estilos del diseño del blog.
    </p>

    @unless($active)
        <div class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Este blog todavía no usa el constructor visual: puedes preparar páginas, pero solo se pueden publicar cuando el diseño del blog esté publicado
            (<a href="{{ route('design.edit', $blog) }}" class="underline">abrir el constructor</a>).
        </div>
    @endunless

    <section class="mb-6 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="mb-3 font-semibold">Nueva página</h2>
        <form method="POST" action="{{ route('pages.store', $blog) }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <label class="text-sm">
                <span class="mb-1 block text-gray-600">Título</span>
                <input type="text" name="title" value="{{ old('title') }}" required maxlength="200" class="w-72 rounded-md border border-gray-300 px-3 py-2">
            </label>
            <label class="text-sm">
                <span class="mb-1 block text-gray-600">Dirección (opcional)</span>
                <input type="text" name="slug" value="{{ old('slug') }}" maxlength="{{ \App\Builder\PageRepository::SLUG_MAX }}" placeholder="se genera del título" class="w-60 rounded-md border border-gray-300 px-3 py-2 font-mono text-sm">
            </label>
            <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Crear y abrir el editor</button>
        </form>
    </section>

    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
            <tr>
                <th class="px-4 py-3">Título</th>
                <th class="px-4 py-3">Dirección</th>
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3">Modificada</th>
                <th class="px-4 py-3"></th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
            @foreach($pages as $page)
                @php $page->setRelation('blog', $blog); @endphp
                <tr>
                    <td class="px-4 py-3 font-medium">{{ $page->title }}</td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-600">
                        @if($page->isLive())
                            <a href="{{ $page->url($blog) }}" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">/{{ $page->published['slug'] ?? $page->slug }}/</a>
                        @else
                            /{{ $page->slug }}/
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if($page->isLive())
                            <span class="rounded bg-green-50 px-2 py-0.5 text-xs text-green-800">En la web</span>
                            @if($page->hasUnpublishedChanges())<span class="ml-1 rounded bg-amber-50 px-2 py-0.5 text-xs text-amber-800">Cambios sin publicar</span>@endif
                            @if($page->noindex)<span class="ml-1 rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600">No indexar</span>@endif
                        @else
                            <span class="rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600">Borrador</span>
                        @endif
                        @if($page->last_error)<div class="mt-1 text-xs text-red-700">Último intento fallido: {{ $page->last_error }}</div>@endif
                    </td>
                    <td class="px-4 py-3 text-gray-600">{{ $page->updated_at?->setTimezone($blog->timezone ?: 'UTC')->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <a href="{{ route('pages.edit', [$blog, $page]) }}" class="text-indigo-700 hover:underline">Editar</a>
                        <form method="POST" action="{{ route('pages.duplicate', [$blog, $page]) }}" class="ml-3 inline">
                            @csrf
                            <button class="text-indigo-700 hover:underline">Duplicar</button>
                        </form>
                        @if($page->isLive())
                            <form method="POST" action="{{ route('pages.unpublish', [$blog, $page]) }}" class="ml-3 inline"
                                  onsubmit="return confirm({{ \Illuminate\Support\Js::from('«'.$page->title.'» dejará de estar en la web (el borrador se conserva). ¿Retirarla?') }})">
                                @csrf
                                <button class="text-amber-700 hover:underline">Retirar</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('pages.destroy', [$blog, $page]) }}" class="ml-3 inline"
                              onsubmit="return confirm({{ \Illuminate\Support\Js::from('¿Borrar «'.$page->title.'»'.($page->isLive() ? ' y quitarla de la web' : '').'? No se puede deshacer.') }})">
                            @csrf
                            @method('DELETE')
                            <button class="text-red-700 hover:underline">Borrar</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            @if($pages->isEmpty())
                <tr>
                    <td colspan="5" class="px-4 py-6 text-center text-gray-500">Este blog aún no tiene páginas.</td>
                </tr>
            @endif
            </tbody>
        </table>
    </div>
@endsection
