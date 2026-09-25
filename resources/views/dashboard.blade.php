@extends('layouts.app')

@section('title', 'Panel de encuestas')

@section('content')
@php
    $plural = fn (int $n, string $uno, string $varios) => $n.' '.($n === 1 ? $uno : $varios);

    // El siguiente paso cuando no llega nada: compartir lo que ya esta
    // publicado o publicar lo que sigue en borrador. Un "0" solo no dice que
    // hacer con el.
    $publicadaReciente = $recientes->first(fn ($f) => $f['estado'] === 'publicada');
    $borradorReciente = $recientes->first(fn ($f) => $f['estado'] === 'borrador');

    $filasEstado = array_filter([
        ['Publicadas', $conteos['publicada']],
        $conteos['programada'] > 0 ? ['Programadas', $conteos['programada']] : null,
        $conteos['cerrada'] > 0 ? ['Cerradas', $conteos['cerrada']] : null,
        ['Borradores', $conteos['borrador']],
        $conteos['examen'] > 0 ? ['De ellas, exámenes', $conteos['examen']] : null,
    ]);
@endphp

<div class="page-shell">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Panel <span class="page-title-soft">de encuestas</span></h1>
            <p class="mt-1 text-sm text-slate-500">
                @if($surveysCount === 0)
                    Todavía no hay nada que medir: empieza por una encuesta.
                @else
                    {{ $plural($surveysCount, 'encuesta', 'encuestas') }},
                    {{ $plural($responsesCount, 'respuesta recibida', 'respuestas recibidas') }} en total.
                @endif
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('templates.index') }}" class="btn-secondary">Desde plantilla</a>
            <a href="{{ route('surveys.create') }}" class="btn-primary">Nueva encuesta</a>
        </div>
    </div>

    @if($surveysCount === 0)
        {{-- Sin encuestas, una grafica vacia y tres ceros no ensenan nada.
             Lo util es el camino: que se hace primero y que se vera aqui. --}}
        <section class="card aparece">
            <p class="label-eyebrow">Primeros pasos</p>
            <ol class="aparece-lista mt-4 grid gap-4 md:grid-cols-3">
                @foreach([
                    ['Crea la encuesta', 'En blanco o desde una plantilla; se arma arrastrando bloques sobre la hoja.'],
                    ['Publícala y comparte el enlace', 'Solo las publicadas aceptan respuestas. El enlace se copia desde el editor o desde aquí.'],
                    ['Vuelve a este panel', 'Verás las respuestas día a día, cuánta gente abrió el enlace y cuánta respondió.'],
                ] as [$paso, $detalle])
                    <li class="flex gap-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-slate-300 font-mono text-xs text-slate-700">{{ $loop->iteration }}</span>
                        <div>
                            <p class="text-sm font-semibold text-slate-950">{{ $paso }}</p>
                            <p class="mt-1 text-sm leading-6 text-slate-600">{{ $detalle }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
            <div class="mt-6 flex flex-wrap gap-2">
                <a href="{{ route('surveys.create') }}" class="btn-primary">Crear primera encuesta</a>
                <a href="{{ route('templates.index') }}" class="btn-secondary">Ver plantillas</a>
            </div>
        </section>
    @else
        <section class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
            {{-- Respuestas va aparte y mas grande: es la unica cifra que se
                 mueve sola. Las demas cambian solo cuando el autor hace algo. --}}
            <div class="card aparece">
                <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                    <div>
                        <p class="label-eyebrow">Respuestas · últimos {{ $dias }} días</p>
                        <div class="mt-2 flex flex-wrap items-baseline gap-3">
                            <p class="cuenta font-mono text-4xl font-semibold tabular-nums tracking-[-0.02em] text-slate-950" data-hasta="{{ $periodo }}">{{ $periodo }}</p>
                            @if($variacion !== null)
                                <span class="{{ $variacion >= 0 ? 'delta-up' : 'delta-down' }}">
                                    <span aria-hidden="true">{{ $variacion >= 0 ? '↑' : '↓' }}</span>
                                    {{ abs($variacion) }}%
                                    <span class="sr-only">{{ $variacion >= 0 ? 'más' : 'menos' }}</span>
                                </span>
                                <span class="text-xs text-slate-500">vs. los {{ $dias }} días anteriores</span>
                            @endif
                        </div>
                    </div>
                    <div class="sm:text-right">
                        <p class="label-eyebrow">Aperturas del enlace</p>
                        <p class="cuenta mt-2 font-mono text-2xl font-semibold tabular-nums text-slate-950" data-hasta="{{ $aperturas }}">{{ $aperturas }}</p>
                    </div>
                </div>

                <div class="mt-5">
                    @if($periodo > 0)
                        <x-sparkline :serie="$serie" titulo="Respuestas por día, últimos {{ $dias }} días" />
                    @else
                        {{-- Mismo alto que la grafica: que no salte la tarjeta
                             el dia que llega la primera respuesta. --}}
                        <div class="flex h-[134px] flex-col items-start justify-center gap-3 rounded-lg border border-dashed border-slate-300 px-5">
                            <p class="text-sm text-slate-600">
                                Ninguna respuesta en los últimos {{ $dias }} días.
                                @if($publicadaReciente)
                                    El siguiente paso es que el enlace llegue a alguien.
                                @elseif($borradorReciente)
                                    Solo las encuestas publicadas aceptan respuestas.
                                @endif
                            </p>
                            @if($publicadaReciente)
                                {{-- Enlace para compartir, no para abrirlo el autor:
                                     va limpio, sin modo de vista previa. --}}
                                <button type="button" class="btn-secondary" data-copiar="{{ $publicadaReciente['survey']->getPublicUrl() }}">
                                    Copiar enlace de «{{ Str::limit($publicadaReciente['survey']->title, 40) }}»
                                </button>
                            @elseif($borradorReciente)
                                <a href="{{ route('builder.edit', $borradorReciente['survey']) }}" class="btn-secondary">
                                    Terminar y publicar «{{ Str::limit($borradorReciente['survey']->title, 40) }}»
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            {{-- En movil la cifra y su desglose van lado a lado: apilados
                 eran 300px de tarjeta para cinco numeros. --}}
            <div class="card aparece flex gap-8 lg:block" style="--i: 1">
                <div>
                    <p class="label-eyebrow">Encuestas</p>
                    <p class="cuenta mt-2 font-mono text-4xl font-semibold tabular-nums tracking-[-0.02em] text-slate-950" data-hasta="{{ $surveysCount }}">{{ $surveysCount }}</p>
                </div>
                <dl class="min-w-0 flex-1 divide-y divide-slate-100 text-sm lg:mt-4">
                    @foreach($filasEstado as [$etiqueta, $valor])
                        <div class="flex items-center justify-between py-2">
                            <dt class="text-slate-600">{{ $etiqueta }}</dt>
                            <dd class="font-mono tabular-nums text-slate-950">{{ $valor }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <section class="card-flush aparece" style="--i: 2" aria-labelledby="actividadTitulo">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 id="actividadTitulo" class="text-base font-semibold text-slate-950">Actividad por encuesta</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Lo último que pasó primero: una respuesta nueva sube la encuesta arriba.</p>
                </div>
                <a href="{{ route('surveys.index') }}" class="btn-ghost shrink-0">Ver todas ({{ $surveysCount }})</a>
            </div>

            {{-- Cinco columnas solo desde xl: suman 714px y a 1024 con la barra lateral
                 quedan unos 638, asi que el titulo se aplastaba a 0px y salia scroll
                 horizontal. Por debajo va la fila compacta de dos columnas. --}}
            <div class="hidden grid-cols-[minmax(0,1fr)_100px_200px_150px_200px] gap-4 border-b border-slate-100 bg-slate-50 px-5 py-2 text-xs font-medium text-slate-500 xl:grid">
                <span>Encuesta</span>
                <span class="text-right">Respuestas</span>
                <span>Tasa de respuesta</span>
                <span>Última actividad</span>
                <span class="sr-only">Acciones</span>
            </div>

            <ul class="aparece-lista divide-y divide-slate-100">
                @foreach($recientes as $f)
                    @php($s = $f['survey'])
                    <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-5 py-3 xl:grid-cols-[minmax(0,1fr)_100px_200px_150px_200px]">
                        <div class="min-w-0">
                            <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 xl:flex-nowrap">
                                <a href="{{ route('builder.edit', $s) }}" class="max-w-full truncate text-sm font-semibold text-slate-950 hover:underline">{{ $s->title }}</a>
                                <x-estado-encuesta :survey="$s" class="shrink-0" />
                                {{-- Publicada dice si acepta respuestas; esto dice
                                     si ademas pone nota. Son dos cosas distintas. --}}
                                @if($f['examen'])
                                    <span class="badge-primary shrink-0">Examen</span>
                                @endif
                            </div>
                            {{-- En movil las columnas no existen: la fila lleva su
                                 resumen en una linea en vez de apilar cinco celdas. --}}
                            <p class="mt-0.5 text-xs text-slate-500 xl:hidden">
                                {{ $plural($f['respuestas'], 'respuesta', 'respuestas') }}@if($f['tasa'] !== null) · {{ $f['tasa'] }}% de quien abrió @endif
                                @if($f['actividad']) · {{ $f['porRespuesta'] ? 'respuesta' : 'editada' }} {{ $f['actividad']->diffForHumans() }} @endif
                            </p>
                        </div>

                        <p class="hidden text-right text-sm xl:block">
                            <span class="font-mono tabular-nums text-slate-950">{{ $f['respuestas'] }}</span>
                            <span class="sr-only">{{ $f['respuestas'] === 1 ? 'respuesta' : 'respuestas' }}</span>
                        </p>

                        <div class="hidden min-w-0 text-xs text-slate-500 xl:block">
                            @if($f['tasa'] !== null)
                                <div class="flex items-center gap-2">
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                                        <div class="crece-x h-full rounded-full bg-slate-700" style="width: {{ $f['tasa'] }}%"></div>
                                    </div>
                                    <span class="w-10 text-right font-mono text-sm tabular-nums text-slate-950">{{ $f['tasa'] }}%</span>
                                </div>
                                <p class="mt-0.5">{{ min($f['respuestas'], $f['aperturas']) }} de {{ $plural($f['aperturas'], 'apertura', 'aperturas') }}</p>
                            @elseif($f['sinDatos'])
                                {{-- Respondida antes de que se contaran las aperturas:
                                     un 0% seria un numero roto, no un dato. --}}
                                <p>Aperturas sin registrar</p>
                            @elseif($f['estado'] === 'borrador')
                                <p>Sin publicar</p>
                            @else
                                <p>Nadie abrió el enlace aún</p>
                            @endif
                        </div>

                        <p class="hidden text-xs text-slate-500 xl:block">
                            @if($f['actividad'])
                                {{ $f['porRespuesta'] ? 'Respuesta' : 'Editada' }}
                                <time datetime="{{ $f['actividad']->toIso8601String() }}" title="{{ $f['actividad']->isoFormat('D [de] MMMM [de] YYYY, HH:mm') }}">{{ $f['actividad']->diffForHumans() }}</time>
                            @endif
                        </p>

                        <div class="flex items-center justify-end gap-1">
                            <a href="{{ route('builder.edit', $s) }}" class="btn-ghost">Editar</a>
                            <a href="{{ route('results.show', $s) }}" class="btn-ghost hidden sm:inline-flex">Resultados</a>
                            @if($f['estado'] === 'publicada')
                                {{-- Icono y no texto: con tres palabras la fila caia a dos lineas. --}}
                                <button type="button" class="btn-ghost px-2" data-copiar="{{ $s->getPublicUrl() }}" data-copiar-icono title="Copiar enlace para compartir" aria-label="Copiar enlace de {{ $s->title }}">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>
                                </button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <p class="sr-only" aria-live="polite" id="avisoCopia"></p>
</div>

<script>
// Copiar el enlace publico sin abrir el editor: es lo que se hace despues de
// publicar, y hasta ahora obligaba a entrar al builder a buscarlo.
document.addEventListener('click', async function (e) {
    const boton = e.target.closest('[data-copiar]');
    if (!boton) return;

    const url = boton.dataset.copiar;
    let ok = false;
    try {
        await navigator.clipboard.writeText(url);
        ok = true;
    } catch (_) {
        // Sin permiso de portapapeles (http, iframe): se deja el enlace a la
        // vista para copiarlo a mano, que es mejor que fallar en silencio.
        window.prompt('Copia el enlace:', url);
    }

    if (ok) {
        document.getElementById('avisoCopia').textContent = 'Enlace copiado';
        // El boton de icono cambia su titulo y su color; el de texto, el texto.
        if (boton.hasAttribute('data-copiar-icono')) {
            boton.classList.add('text-ok-700');
            boton.title = 'Copiado';
            setTimeout(() => { boton.classList.remove('text-ok-700'); boton.title = 'Copiar enlace para compartir'; }, 1800);
        } else {
            const antes = boton.textContent;
            boton.textContent = 'Copiado';
            setTimeout(() => { boton.textContent = antes; }, 1800);
        }
    }
});
</script>
@endsection
