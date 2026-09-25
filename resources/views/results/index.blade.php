@extends('layouts.app')
@section('title', 'Resultados')

@section('content')
@php
    // Propias y compartidas conmigo, igual que ResultsController::index(). La
    // lista sale de ActividadEncuestas para ordenarse por ultima actividad y
    // traer aperturas y tasa, que el controlador no calcula.
    $usuarioId = auth()->id();
    $baseResultados = \App\Models\Survey::where(function ($q) use ($usuarioId) {
        $q->where('surveys.user_id', $usuarioId)
            ->orWhereHas('collaborators', fn ($c) => $c->where('user_id', $usuarioId));
    });

    $listado ??= \App\Support\ActividadEncuestas::listado($baseResultados, request());
    $totales ??= \App\Support\ActividadEncuestas::totales($baseResultados);

    $plural = fn (int $n, string $uno, string $varios) => $n.' '.($n === 1 ? $uno : $varios);
@endphp

<div class="page-shell">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="page-title">Resultados <span class="page-title-soft">de tus encuestas</span></h1>
            <p class="mt-1 text-sm text-slate-500">
                @if($listado['total'] === 0)
                    Las respuestas de cada encuesta que publiques se reúnen aquí.
                @else
                    Abre una encuesta para ver sus respuestas pregunta por pregunta.
                @endif
            </p>
        </div>
    </div>

    @if($listado['total'] === 0)
        <section class="card aparece">
            <h2 class="text-base font-semibold text-slate-950">Aún no hay nada que analizar</h2>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-600">
                Crea una encuesta, publícala y comparte su enlace. Cada respuesta aparece aquí en cuanto llega,
                con gráficas por pregunta y la exportación a CSV.
            </p>
            <div class="mt-5 flex flex-wrap gap-2">
                <a href="{{ route('surveys.create') }}" class="btn-primary">Crear encuesta</a>
                <a href="{{ route('templates.index') }}" class="btn-secondary">Ver plantillas</a>
            </div>
        </section>
    @else
        {{-- Tres cifras en una franja, no tres tarjetas de 150px: son contexto
             para la lista, no el contenido de la pantalla. --}}
        <section class="card aparece grid grid-cols-3 gap-x-4 py-5 sm:gap-x-6">
            <div>
                <p class="label-eyebrow">Respuestas</p>
                <p class="cuenta mt-1 font-mono text-2xl font-semibold tabular-nums text-slate-950" data-hasta="{{ $totales['respuestas'] }}">{{ $totales['respuestas'] }}</p>
            </div>
            <div>
                <p class="label-eyebrow" title="Veces que alguien distinto abrió un enlace público">Aperturas</p>
                <p class="cuenta mt-1 font-mono text-2xl font-semibold tabular-nums text-slate-950" data-hasta="{{ $totales['aperturas'] }}">{{ $totales['aperturas'] }}</p>
            </div>
            <div>
                <p class="label-eyebrow">Con respuestas</p>
                <p class="cuenta mt-1 font-mono text-2xl font-semibold tabular-nums text-slate-950" data-hasta="{{ $totales['conRespuestas'] }}">{{ $totales['conRespuestas'] }}</p>
                <p class="text-xs text-slate-500">de {{ $plural($listado['total'], 'encuesta', 'encuestas') }}</p>
            </div>
        </section>

        @if($totales['respuestas'] === 0)
            {{-- Todas en cero: el paso siguiente es repartir el enlace, y
                 cada fila publicada ya trae el boton para copiarlo. --}}
            <p class="rounded-lg border border-dashed border-slate-300 px-5 py-3 text-sm text-slate-600">
                Ninguna encuesta tiene respuestas todavía. Copia el enlace de una publicada y compártelo;
                los borradores no aceptan respuestas hasta que los publiques.
            </p>
        @endif

        <section class="card-flush aparece" style="--i: 1">
            <x-filtro-encuestas :listado="$listado" :accion="route('results.index')" id="buscarResultados" class="rounded-t-xl" />

            <div class="hidden grid-cols-[minmax(0,1fr)_220px_150px_200px] gap-4 border-b border-slate-100 bg-slate-50 px-5 py-2 text-xs font-medium text-slate-500 lg:grid">
                <span>Encuesta</span>
                <span>Respuestas y tasa</span>
                <span>Última respuesta</span>
                <span class="sr-only">Acciones</span>
            </div>

            <ul class="aparece-lista divide-y divide-slate-100" data-lista>
                @foreach($listado['filas'] as $f)
                    @php
                        $s = $f['survey'];
                        $propia = (int) $s->user_id === (int) $usuarioId;
                        $ultimaRespuesta = $s->ultima_respuesta ? \Illuminate\Support\Carbon::parse($s->ultima_respuesta) : null;
                    @endphp
                    <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-5 py-3 [&[hidden]]:hidden lg:grid-cols-[minmax(0,1fr)_220px_150px_200px]"
                        data-titulo="{{ \App\Support\ActividadEncuestas::normalizar($s->title) }}"
                        data-estado="{{ $f['estado'] }}"
                        data-examen="{{ $f['examen'] ? 1 : 0 }}"
                        @unless($f['coincide']) hidden @endunless>
                        <div class="min-w-0">
                            <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 lg:flex-nowrap">
                                <a href="{{ route('results.show', $s) }}" class="max-w-full truncate text-sm font-semibold text-slate-950 hover:underline">{{ $s->title }}</a>
                                <x-estado-encuesta :survey="$s" class="shrink-0" />
                                @if($f['examen'])
                                    <span class="badge-primary shrink-0">Examen</span>
                                @endif
                                {{-- Solo lectura: se ven las respuestas, no se edita
                                     ni se invita a nadie. --}}
                                @unless($propia)
                                    <span class="badge-gray shrink-0">Compartida</span>
                                @endunless
                            </div>
                            <p class="mt-0.5 text-xs text-slate-500 lg:hidden">
                                {{ $plural($f['respuestas'], 'respuesta', 'respuestas') }}@if($f['tasa'] !== null) · {{ $f['tasa'] }}% de quien abrió @endif
                                @if($ultimaRespuesta) · última {{ $ultimaRespuesta->diffForHumans() }} @endif
                            </p>
                        </div>

                        <div class="hidden min-w-0 lg:block">
                            <div class="flex items-center gap-3">
                                <span class="w-8 text-right font-mono text-sm tabular-nums text-slate-950">{{ $f['respuestas'] }}</span>
                                @if($f['tasa'] !== null)
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                                        <div class="crece-x h-full rounded-full bg-slate-700" style="width: {{ $f['tasa'] }}%"></div>
                                    </div>
                                    <span class="w-10 text-right font-mono text-xs tabular-nums text-slate-700" title="{{ min($f['respuestas'], $f['aperturas']) }} de {{ $plural($f['aperturas'], 'apertura', 'aperturas') }}">{{ $f['tasa'] }}%</span>
                                @else
                                    <span class="text-xs text-slate-500">
                                        @if($f['sinDatos']) Aperturas sin registrar
                                        @elseif($f['estado'] === 'borrador') Sin publicar
                                        @else Nadie abrió el enlace aún
                                        @endif
                                    </span>
                                @endif
                            </div>
                        </div>

                        <p class="hidden text-xs text-slate-500 lg:block">
                            @if($ultimaRespuesta)
                                <time datetime="{{ $ultimaRespuesta->toIso8601String() }}" title="{{ $ultimaRespuesta->isoFormat('D [de] MMMM [de] YYYY, HH:mm') }}">{{ ucfirst($ultimaRespuesta->diffForHumans()) }}</time>
                            @else
                                Sin respuestas
                            @endif
                        </p>

                        <div class="flex items-center justify-end gap-1">
                            <a href="{{ route('results.show', $s) }}" class="btn-secondary min-h-9 whitespace-nowrap px-3">Ver resultados</a>
                            @if($f['respuestas'] > 0)
                                <a href="{{ route('results.export', $s) }}" class="btn-ghost hidden sm:inline-flex" title="Descargar todas las respuestas en CSV">CSV</a>
                            @elseif($propia && $f['estado'] === 'publicada')
                                {{-- Sin respuestas el CSV sale vacio; lo que sirve es
                                     el enlace para que empiecen a llegar. --}}
                                <button type="button" class="btn-ghost px-2" data-copiar="{{ $s->getPublicUrl() }}" title="Copiar enlace para compartir" aria-label="Copiar enlace de {{ $s->title }}">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>
                                </button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="px-5 py-10 text-center" data-sin-coincidencias @if($listado['visibles'] > 0) hidden @endif>
                <p class="text-sm font-semibold text-slate-950">Ninguna encuesta coincide con el filtro</p>
                <p class="mt-1 text-sm text-slate-600">Prueba con otra palabra del título o mira todas.</p>
                <a href="{{ route('results.index') }}" class="btn-secondary mt-4" data-quitar-filtros>Quitar filtros</a>
            </div>

            <x-paginacion-lista :paginador="$listado['paginador']" />
        </section>
    @endif

    <p class="sr-only" aria-live="polite" id="avisoCopia"></p>
</div>

<script>
document.addEventListener('click', async function (e) {
    const boton = e.target.closest('[data-copiar]');
    if (!boton) return;
    try {
        await navigator.clipboard.writeText(boton.dataset.copiar);
        // Es un icono: el aviso cambia su color y su titulo, y el lector de
        // pantalla lo oye por la region viva.
        document.getElementById('avisoCopia').textContent = 'Enlace copiado';
        boton.classList.add('text-ok-700');
        boton.title = 'Copiado';
        setTimeout(() => { boton.classList.remove('text-ok-700'); boton.title = 'Copiar enlace para compartir'; }, 1800);
    } catch (_) {
        // Sin permiso de portapapeles: el enlace a la vista para copiarlo a mano.
        window.prompt('Copia el enlace:', boton.dataset.copiar);
    }
});
</script>
@endsection
