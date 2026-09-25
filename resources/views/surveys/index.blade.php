@extends('layouts.app')
@section('title', 'Encuestas')

@section('content')
@php
    // El controlador sigue pasando $surveys (diez por fecha de creacion). La
    // lista de verdad sale de aqui: ordenada por ultima actividad, con
    // busqueda y filtro por estado, entera si es corta y paginada si no.
    $listado ??= \App\Support\ActividadEncuestas::listado(
        \App\Models\Survey::where('user_id', auth()->id()),
        request()
    );

    $plural = fn (int $n, string $uno, string $varios) => $n.' '.($n === 1 ? $uno : $varios);
@endphp

<div class="page-shell">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="page-title">Encuestas <span class="page-title-soft">y borradores</span></h1>
            <p class="mt-1 text-sm text-slate-500">
                @if($listado['total'] === 0)
                    Aquí aparecerá cada encuesta que crees, con su estado y sus respuestas.
                @else
                    {{ $plural($listado['total'], 'encuesta', 'encuestas') }}, la que tuvo actividad más reciente primero.
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('templates.index') }}" class="btn-secondary">Desde plantilla</a>
            <a href="{{ route('surveys.create') }}" class="btn-primary">Nueva encuesta</a>
        </div>
    </div>

    @if($listado['total'] === 0)
        {{-- Un hueco con un "+" no dice que viene despues. --}}
        <section class="card aparece">
            <h2 class="text-base font-semibold text-slate-950">Todavía no tienes encuestas</h2>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-600">
                Crea una en blanco o parte de una plantilla. Se edita arrastrando bloques sobre una hoja A4,
                se guarda sola mientras trabajas y no recibe respuestas hasta que la publiques.
            </p>
            <div class="mt-5 flex flex-wrap gap-2">
                <a href="{{ route('surveys.create') }}" class="btn-primary">Crear primera encuesta</a>
                <a href="{{ route('templates.index') }}" class="btn-secondary">Ver plantillas</a>
            </div>
        </section>
    @else
        <section class="card-flush aparece">
            <x-filtro-encuestas :listado="$listado" :accion="route('surveys.index')" class="rounded-t-xl" />

            <div class="hidden grid-cols-[minmax(0,1fr)_150px_160px_236px] gap-4 border-b border-slate-100 bg-slate-50 px-5 py-2 text-xs font-medium text-slate-500 lg:grid">
                <span>Encuesta</span>
                <span>Respuestas</span>
                <span>Última actividad</span>
                <span class="sr-only">Acciones</span>
            </div>

            <ul class="aparece-lista divide-y divide-slate-100" data-lista>
                @foreach($listado['filas'] as $f)
                    @php($s = $f['survey'])
                    <li class="relative grid [&[hidden]]:hidden has-[details[open]]:z-30 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-5 py-3 lg:grid-cols-[minmax(0,1fr)_150px_160px_236px]"
                        data-titulo="{{ \App\Support\ActividadEncuestas::normalizar($s->title) }}"
                        data-estado="{{ $f['estado'] }}"
                        data-examen="{{ $f['examen'] ? 1 : 0 }}"
                        @unless($f['coincide']) hidden @endunless>
                        <div class="min-w-0">
                            {{-- Un examen y una encuesta se administran distinto:
                                 nota de corte, una sola entrega, correccion. --}}
                            <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 lg:flex-nowrap">
                                <a href="{{ route('builder.edit', $s) }}" class="max-w-full truncate text-sm font-semibold text-slate-950 hover:underline">{{ $s->title }}</a>
                                <x-estado-encuesta :survey="$s" class="shrink-0" />
                                @if($f['examen'])
                                    <span class="badge-primary shrink-0">Examen</span>
                                @endif
                            </div>
                            {{-- En movil las columnas no existen: la fila lleva
                                 su resumen en una linea. --}}
                            <p class="mt-0.5 text-xs text-slate-500 lg:hidden">
                                {{ $plural($f['respuestas'], 'respuesta', 'respuestas') }}
                                @if($f['actividad']) · {{ $f['porRespuesta'] ? 'respuesta' : 'editada' }} {{ $f['actividad']->diffForHumans() }} @endif
                            </p>
                        </div>

                        <div class="hidden text-xs text-slate-500 lg:block">
                            <p><span class="font-mono text-sm tabular-nums text-slate-950">{{ $f['respuestas'] }}</span></p>
                            @if($f['tasa'] !== null)
                                <p title="{{ min($f['respuestas'], $f['aperturas']) }} de {{ $plural($f['aperturas'], 'apertura', 'aperturas') }}">{{ $f['tasa'] }}% de quien abrió</p>
                            @elseif($f['estado'] === 'borrador')
                                <p>Sin publicar</p>
                            @endif
                        </div>

                        <p class="hidden text-xs text-slate-500 lg:block">
                            @if($f['actividad'])
                                {{ $f['porRespuesta'] ? 'Respuesta' : 'Editada' }}
                                <time datetime="{{ $f['actividad']->toIso8601String() }}" title="{{ $f['actividad']->isoFormat('D [de] MMMM [de] YYYY, HH:mm') }}">{{ $f['actividad']->diffForHumans() }}</time>
                            @endif
                        </p>

                        <div class="flex items-center justify-end gap-1">
                            <a href="{{ route('builder.edit', $s) }}" class="btn-secondary min-h-9 px-3">Editar</a>
                            <a href="{{ route('results.show', $s) }}" class="btn-ghost hidden sm:inline-flex">Resultados</a>

                            {{-- Lo que se usa menos va en un menu: la fila tenia tres
                                 botones grandes y caia a dos lineas en un portatil. --}}
                            <details class="relative" data-menu>
                                <summary class="btn-ghost cursor-pointer list-none px-2 [&::-webkit-details-marker]:hidden" aria-label="Más acciones para {{ $s->title }}">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                                </summary>
                                <div class="absolute right-0 z-30 mt-1 w-52 rounded-2xl bg-white p-1.5 text-sm shadow-menu">
                                    <a href="{{ route('results.show', $s) }}" class="flex rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-50 sm:hidden">Resultados</a>
                                    @if($s->status === 'published' && $s->share_token)
                                        {{-- Para compartir: enlace limpio. Para mirarla el autor,
                                             vista previa, que no guarda lo que se entregue. --}}
                                        <button type="button" class="flex w-full rounded-lg px-3 py-2 text-left text-slate-700 hover:bg-slate-50" data-copiar="{{ $s->getPublicUrl() }}">Copiar enlace</button>
                                        <a href="{{ route('surveys.public.show', $s->share_token) }}?mode=anonymous" target="_blank" rel="noopener" class="flex rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-50">Vista previa</a>
                                    @endif
                                    <form method="POST" action="{{ route('surveys.duplicate', $s) }}">
                                        @csrf
                                        <button type="submit" class="flex w-full rounded-lg px-3 py-2 text-left text-slate-700 hover:bg-slate-50">Duplicar</button>
                                    </form>
                                    <button type="button" class="flex w-full rounded-lg px-3 py-2 text-left text-accent-700 hover:bg-accent-50"
                                            data-eliminar="{{ route('surveys.destroy', $s) }}" data-titulo-eliminar="{{ $s->title }}">Eliminar…</button>
                                </div>
                            </details>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="px-5 py-10 text-center" data-sin-coincidencias @if($listado['visibles'] > 0) hidden @endif>
                <p class="text-sm font-semibold text-slate-950">Ninguna encuesta coincide con el filtro</p>
                <p class="mt-1 text-sm text-slate-600">Prueba con otra palabra del título o mira todas.</p>
                <a href="{{ route('surveys.index') }}" class="btn-secondary mt-4" data-quitar-filtros>Quitar filtros</a>
            </div>

            <x-paginacion-lista :paginador="$listado['paginador']" />
        </section>
    @endif
</div>

{{-- <dialog> nativo: atrapa el foco, cierra con Escape y devuelve el foco al
     boton que lo abrio, cosas que el div anterior no hacia. --}}
<dialog id="dialogoEliminar" class="w-[calc(100%-2rem)] max-w-md rounded-2xl p-6 shadow-menu backdrop:bg-slate-950/50" aria-labelledby="dialogoEliminarTitulo">
    <h2 id="dialogoEliminarTitulo" class="text-lg font-semibold text-slate-950">Eliminar encuesta</h2>
    <p class="mt-2 text-sm leading-6 text-slate-600">Vas a eliminar «<span data-nombre class="font-semibold"></span>» junto con sus respuestas y archivos. Esta acción no se puede deshacer.</p>
    <div class="mt-6 flex gap-3">
        <form method="dialog" class="flex-1"><button class="btn-secondary w-full" autofocus>Cancelar</button></form>
        <form method="POST" class="flex-1" data-formulario-eliminar>
            @csrf
            @method('DELETE')
            <button type="submit" class="w-full rounded-md bg-accent-700 px-4 py-2.5 text-sm font-medium text-white transition-colors duration-150 hover:bg-accent-800">Eliminar</button>
        </form>
    </div>
</dialog>
<p class="sr-only" aria-live="polite" id="avisoCopia"></p>

<script>
(function () {
    // Un solo menu abierto a la vez, y se cierra al pulsar fuera o Escape.
    document.addEventListener('click', (e) => {
        document.querySelectorAll('details[data-menu][open]').forEach((d) => {
            if (!d.contains(e.target)) d.removeAttribute('open');
        });
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        document.querySelectorAll('details[data-menu][open]').forEach((d) => {
            d.removeAttribute('open');
            d.querySelector('summary').focus();
        });
    });

    const dialogo = document.getElementById('dialogoEliminar');
    document.addEventListener('click', async (e) => {
        const eliminar = e.target.closest('[data-eliminar]');
        if (eliminar) {
            dialogo.querySelector('[data-nombre]').textContent = eliminar.dataset.tituloEliminar;
            dialogo.querySelector('[data-formulario-eliminar]').action = eliminar.dataset.eliminar;
            eliminar.closest('details')?.removeAttribute('open');
            dialogo.showModal();
            return;
        }

        const copiar = e.target.closest('[data-copiar]');
        if (!copiar) return;
        try {
            await navigator.clipboard.writeText(copiar.dataset.copiar);
            const antes = copiar.textContent;
            copiar.textContent = 'Copiado';
            document.getElementById('avisoCopia').textContent = 'Enlace copiado';
            setTimeout(() => { copiar.textContent = antes; copiar.closest('details')?.removeAttribute('open'); }, 1200);
        } catch (_) {
            // Sin permiso de portapapeles: el enlace a la vista para copiarlo a mano.
            window.prompt('Copia el enlace:', copiar.dataset.copiar);
        }
    });

    // Clic en el fondo oscuro cierra, como cerraba el modal anterior. Se mide
    // contra la caja porque el relleno del propio <dialog> tambien es el
    // <dialog> como target, y un clic ahi no deberia cerrarlo.
    dialogo.addEventListener('click', (e) => {
        const r = dialogo.getBoundingClientRect();
        const fuera = e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        if (e.target === dialogo && fuera) dialogo.close();
    });
})();
</script>
@endsection
