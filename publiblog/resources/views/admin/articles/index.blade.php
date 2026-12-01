@extends('admin.layouts.app')

@section('title', 'Artículos · '.$blog->name)

@php
    // Enlaces del listado: conservan el filtro y el orden, y no repiten lo que ya es el valor por defecto.
    $listUrl = fn (?string $filter, string $by, string $direction) => route('articles.index', ['blog' => $blog] + array_filter([
        'status' => $filter,
        'sort' => $by === 'id' ? null : $by,
        'dir' => $direction === $sorts[$by] ? null : $direction,
    ]));

    $running = $operation && in_array($operation->status, ['queued', 'running'], true);
@endphp

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">Artículos de {{ $blog->name }}</h1>
        <form method="POST" action="{{ route('articles.store', $blog) }}">
            @csrf
            <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Nuevo artículo</button>
        </form>
    </div>

    @if($operation)
        @php
            $labels = ['bulk_publish' => 'Publicación masiva', 'bulk_draft' => 'Retirada masiva a borrador', 'bulk_delete' => 'Eliminación masiva', 'import' => 'Publicación de la importación'];
            $total = max(1, (int) $operation->total_items);
            $pct = min(100, (int) round($operation->done_items / $total * 100));
        @endphp
        <div class="mb-6 rounded-md border px-4 py-3 text-sm {{ $running ? 'border-indigo-200 bg-indigo-50 text-indigo-900' : ($operation->status === 'error' ? 'border-red-200 bg-red-50 text-red-800' : 'border-green-200 bg-green-50 text-green-800') }}"
             @if($running) data-autorefresh @endif>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-medium">
                    {{ $labels[$operation->action] }}:
                    {{ ['queued' => 'en cola', 'running' => 'en curso', 'ok' => 'terminada', 'error' => 'terminada con errores'][$operation->status] }}
                </span>
                <span>{{ $operation->done_items }}/{{ $operation->total_items }} artículos @if($operation->failed_items) · {{ $operation->failed_items }} con error @endif</span>
            </div>

            @if($running)
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-white">
                    <div class="h-full bg-indigo-600" style="width: {{ $pct }}%"></div>
                </div>
                <p class="mt-2 text-xs">
                    La página se actualiza sola mientras no tengas artículos marcados.
                    @if($operation->status === 'queued' && $operation->created_at->lt(now()->subMinutes(2)))
                        <strong>Lleva más de dos minutos en cola: comprueba que la tarea programada del servidor está activa.</strong>
                    @endif
                </p>
            @elseif($operation->status === 'error')
                <p class="mt-1">{{ $operation->error_message }}
                    @if($operation->done_items < $operation->total_items) Los artículos que faltaban no se han tocado: puedes volver a seleccionarlos. @endif
                    @if($operation->error_code !== 'incomplete') Si el listado de la web no quedó al día, se corrige con la siguiente publicación o con «Regenerar blog». @endif
                </p>
                @if($failures->isNotEmpty())
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach($failures as $failure)
                            <li>
                                @if($failure->article)
                                    <a href="{{ route('articles.edit', [$blog, $failure->article]) }}" class="font-medium underline">{{ $failure->article->title ?: 'Sin título' }}</a>:
                                @endif
                                {{ $failure->error_message }}
                            </li>
                        @endforeach
                    </ul>
                    @if($operation->failed_items > $failures->count())<p class="mt-1 text-xs">Se muestran los primeros {{ $failures->count() }}.</p>@endif
                @endif
            @endif
        </div>
    @endif

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        @foreach([null => 'Todos', 'draft' => 'Borradores', 'published' => 'Publicados', 'error' => 'Con error'] as $key => $label)
            <a href="{{ $listUrl($key ?: null, $sort, $dir) }}"
               class="rounded-full px-3 py-1 {{ ($status ?: null) === ($key ?: null) ? 'bg-gray-900 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:bg-gray-100' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if($articles->isEmpty())
        <div class="rounded-lg border border-dashed border-gray-300 bg-white p-10 text-center text-gray-500">{{ $status ? 'No hay artículos con este estado.' : 'No hay artículos todavía.' }}</div>
    @else
        <form method="POST" action="{{ route('articles.bulk', $blog) }}" data-bulk
              data-blog="«{{ $blog->name }}» ({{ $blog->domain }})" data-total="{{ $articles->total() }}">
            @csrf
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="sort" value="{{ $sort }}">
            <input type="hidden" name="dir" value="{{ $dir }}">
            <input type="hidden" name="max_id" value="{{ $maxId }}">
            <input type="hidden" name="all" value="1" disabled data-bulk-all>

            <div class="mb-3 flex flex-wrap items-center gap-3 text-sm">
                <select name="bulk_action" aria-label="Acción para los artículos seleccionados" data-bulk-action
                        class="rounded-md border border-gray-300 bg-white py-2 pl-3 pr-8 text-sm text-gray-700">
                    <option value="">Cambiar los seleccionados…</option>
                    <option value="publish">Publicar</option>
                    <option value="draft">Pasar a borrador</option>
                    <option value="delete">Eliminar</option>
                </select>
                <button disabled data-bulk-submit class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50">Aplicar</button>
                <span class="text-gray-500" data-bulk-count aria-live="polite">Ninguno seleccionado</span>
                <button type="button" hidden data-bulk-select-all class="text-indigo-600 underline hover:text-indigo-800">Seleccionar los {{ $articles->total() }} de este filtro</button>
                <button type="button" hidden data-bulk-clear class="text-gray-600 underline hover:text-gray-900">Quitar selección</button>
            </div>

            <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="w-10 px-4 py-3"><input type="checkbox" data-bulk-page aria-label="Seleccionar todos los de esta página" class="h-4 w-4 rounded border-gray-300"></th>
                            @foreach(['id' => 'ID', 'title' => 'Título', 'status' => 'Estado', 'date' => 'Fecha'] as $key => $label)
                                <th class="px-4 py-3" @if($sort === $key) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    <a href="{{ $listUrl($status, $key, $sort === $key ? ($dir === 'asc' ? 'desc' : 'asc') : $sorts[$key]) }}"
                                       class="inline-flex items-center gap-1 uppercase hover:text-gray-900 {{ $sort === $key ? 'font-bold text-gray-900' : '' }}">
                                        {{ $label }}
                                        <span aria-hidden="true">{{ $sort === $key ? ($dir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                                    </a>
                                </th>
                            @endforeach
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($articles as $article)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3"><input type="checkbox" name="ids[]" value="{{ $article->id }}" data-bulk-item aria-label="Seleccionar «{{ $article->title ?: 'Sin título' }}»" class="h-4 w-4 rounded border-gray-300"></td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $article->public_id }}</td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('articles.edit', [$blog, $article]) }}" class="font-medium hover:underline">{{ $article->title ?: 'Sin título' }}</a>
                                    @if($article->slug)<div class="text-xs text-gray-400">/blog/{{ $article->slug }}/</div>@endif
                                </td>
                                <td class="px-4 py-3">@include('admin.partials.article-status', ['article' => $article])</td>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-500">{{ $article->published_at?->setTimezone($blog->timezone)->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if($article->status === 'published')
                                        <a href="{{ $article->url() }}" target="_blank" rel="noopener" class="text-xs text-indigo-600 hover:underline">Ver</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </form>
        <div class="mt-4">{{ $articles->links() }}</div>
    @endif
@endsection
