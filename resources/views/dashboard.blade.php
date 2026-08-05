@extends('layouts.app')

@section('title', 'Panel de encuestas')

@section('content')
@php
    $totalResponses = max($responsesCount, 0);
    $responseRateHint = $surveysCount > 0 ? round($responsesCount / max($surveysCount, 1), 1) : 0;
    $publishedPercent = $surveysCount > 0 ? round(($publishedCount / $surveysCount) * 100) : 0;
@endphp

<div class="page-shell">
    {{-- Encabezado compacto: un panel de trabajo se corre del camino.
         Antes habia un hero con copy de landing y un recuadro "Estado del
         workspace" que no informaba nada. --}}
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Panel <span class="page-title-soft">de encuestas</span></h1>
            <p class="mt-1 text-sm text-slate-500">
                @if($surveysCount === 0)
                    Crea tu primera encuesta para empezar.
                @else
                    {{ $surveysCount }} {{ $surveysCount === 1 ? 'encuesta' : 'encuestas' }},
                    {{ $totalResponses }} {{ $totalResponses === 1 ? 'respuesta' : 'respuestas' }} recibidas.
                @endif
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('templates.index') }}" class="btn-secondary">Desde plantilla</a>
            <a href="{{ route('surveys.create') }}" class="btn-primary">Nueva encuesta</a>
        </div>
    </div>

    {{-- Respuestas va aparte y mas grande: es la unica cifra que se mueve
         sola. Las otras tres cambian solo cuando el usuario hace algo. --}}
    <section class="grid gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,2fr)]">
        <div class="card entra flex flex-col justify-between">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="label-eyebrow">Respuestas</p>
                    <p class="mt-2 text-4xl font-semibold tabular-nums tracking-[-0.02em] text-slate-950">{{ $totalResponses }}</p>
                </div>
                <span class="icon-chip"><x-icono nombre="resultados" class="h-[18px] w-[18px]" /></span>
            </div>

            <div class="mt-5 flex flex-wrap items-end justify-between gap-4">
                <div class="flex items-center gap-2">
                    @if($variacion !== null)
                        <span class="{{ $variacion >= 0 ? 'delta-up' : 'delta-down' }}">
                            <span aria-hidden="true">{{ $variacion >= 0 ? '↑' : '↓' }}</span>
                            {{ abs($variacion) }}%
                        </span>
                        <span class="text-xs text-slate-500">vs. semana anterior</span>
                    @else
                        {{-- Sin semana previa con datos, un porcentaje seria inventado --}}
                        <span class="text-xs text-slate-500">
                            {{ array_sum($serie) }} en los últimos 14 días
                        </span>
                    @endif
                </div>

                <x-sparkline :serie="$serie" class="h-9 w-28" />
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            @foreach([
                ['Encuestas', $surveysCount, null, 'encuestas'],
                ['Publicadas', $publishedCount, $surveysCount > 0 ? $publishedPercent.'% del total' : null, 'publicada'],
                ['Borradores', $draftCount, null, 'borrador'],
            ] as [$etiqueta, $valor, $pie, $icono])
                <div class="card entra flex flex-col justify-between" style="--i: {{ $loop->index + 1 }}">
                    <div class="flex items-start justify-between gap-3">
                        <p class="label-eyebrow">{{ $etiqueta }}</p>
                        <span class="icon-chip h-8 w-8"><x-icono :nombre="$icono" class="h-4 w-4" /></span>
                    </div>
                    <div class="mt-5">
                        <p class="text-4xl font-semibold tabular-nums tracking-[-0.02em] text-slate-950">{{ $valor }}</p>
                        <p class="mt-1.5 h-4 text-xs text-slate-500">{{ $pie }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- El corte estaba en 2xl (1536px): en un portatil de 1280 el lateral
         caia debajo y dejaba media pantalla vacia. --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_320px] 2xl:grid-cols-[minmax(0,1fr)_380px]">
        <section class="card-flush">
            <div class="flex flex-col gap-3 border-b border-slate-100 p-6 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="label-eyebrow">Trabajo reciente</p>
                    <h2 class="mt-1 text-base font-semibold text-slate-950">Encuestas en movimiento</h2>
                </div>
                <a href="{{ route('surveys.index') }}" class="btn-secondary">Ver todas</a>
            </div>

            <div class="p-6">
                @if($recentSurveys->isEmpty())
                    <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-8 text-center">
                        <div class="icon-chip mx-auto h-14 w-14">
                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5h6M9 9h6M9 13h3M7 3h10a2 2 0 012 2v14l-4-2-4 2-4-2-4 2V5a2 2 0 012-2z"/>
                            </svg>
                        </div>
                        <h3 class="mt-4 text-lg font-semibold text-slate-950">Todavía no hay encuestas</h3>
                        <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">
                            Empieza con una pregunta clara. Luego podrás agregar opciones, publicarla y revisar respuestas aquí.
                        </p>
                        <a href="{{ route('surveys.create') }}" class="btn-primary mt-5">
                            Crear primera encuesta
                        </a>
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach($recentSurveys as $survey)
                            <article class="flex flex-col gap-4 py-4 first:pt-0 last:pb-0 lg:flex-row lg:items-center lg:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="truncate text-base font-semibold text-slate-950">{{ $survey->title }}</h3>
                                        <x-estado-encuesta :survey="$survey" />
                                        {{-- Publicada dice si acepta respuestas; esto dice
                                             si ademas pone nota. Son dos cosas distintas y
                                             el panel solo contaba la primera. --}}
                                        @if(\App\Support\QuizGrader::isQuiz($survey->settings_json, $survey->builder_state['blocks'] ?? []))
                                            <span class="badge-primary">Examen</span>
                                        @endif
                                    </div>

                                    <p class="mt-2 text-sm leading-6 text-slate-600">
                                        {{ $survey->description ? Str::limit($survey->description, 115) : 'Sin descripción. Agrega contexto para que el objetivo de la encuesta sea claro.' }}
                                    </p>

                                    <div class="mt-3 flex flex-wrap gap-3 text-xs text-slate-500">
                                        <span>{{ $survey->responses_count }} respuestas</span>
                                        <span>Actualizada {{ $survey->updated_at?->diffForHumans() }}</span>
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-wrap gap-2">
                                    <a href="{{ route('builder.edit', $survey) }}" class="btn-secondary">Editar</a>
                                    @if($survey->status === 'published' && $survey->share_token)
                                        {{-- ?mode=anonymous porque desde aqui el autor viene a
                                             mirar su propia encuesta, no a responderla: asi lo
                                             que entregue cuenta como prueba y no se guarda.
                                             Sin el parametro, probar el examen propio metia una
                                             fila real en el promedio y en los aprobados. --}}
                                        <a href="{{ route('surveys.public.show', $survey->share_token) }}?mode=anonymous" target="_blank" class="btn-primary">
                                            Abrir
                                        </a>
                                    @endif
                                    <button
                                        onclick="confirmDelete({{ $survey->id }}, '{{ addslashes($survey->title) }}')"
                                        class="btn-secondary px-3 py-2 text-accent-700 hover:bg-accent-50"
                                        aria-label="Eliminar encuesta"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                        </svg>
                                    </button>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <aside class="space-y-6">

            <section class="card">
                <p class="label-eyebrow">Acciones rapidas</p>
                <div class="mt-4 grid gap-2">
                    <a href="{{ route('surveys.create') }}" class="flex items-center justify-between rounded-lg border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:border-slate-300 hover:bg-slate-50">
                        Crear encuesta
                        <span class="text-slate-500" aria-hidden="true">&rsaquo;</span>
                    </a>
                    <a href="{{ route('templates.index') }}" class="flex items-center justify-between rounded-lg border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:border-slate-300 hover:bg-slate-50">
                        Usar plantilla
                        <span class="text-slate-500" aria-hidden="true">&rsaquo;</span>
                    </a>
                    <a href="{{ route('results.index') }}" class="flex items-center justify-between rounded-lg border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:border-slate-300 hover:bg-slate-50">
                        Ver respuestas
                        <span class="text-slate-500" aria-hidden="true">&rsaquo;</span>
                    </a>
                </div>
            </section>
        </aside>
    </div>
</div>

<div id="deleteModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4 backdrop-blur-sm">
    <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-2xl">
        <div class="flex items-start gap-4">
            <div class="icon-chip h-11 w-11 bg-accent-50 text-accent-700">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5 19h14L12 5 5 19z"/>
                </svg>
            </div>
            <div>
                <h3 class="text-lg font-semibold text-slate-950">Eliminar encuesta</h3>
                <p class="mt-2 text-sm leading-6 text-slate-600">
                    Vas a eliminar "<span id="deleteSurveyTitle" class="font-semibold"></span>". Esta accion no se puede deshacer.
                </p>
            </div>
        </div>

        <div class="mt-6 flex gap-3">
            <button onclick="closeDeleteModal()" class="btn-secondary flex-1 rounded-lg">Cancelar</button>
            <form id="deleteForm" method="POST" class="flex-1">
                @csrf
                @method('DELETE')
                <button type="submit" class="w-full rounded-md bg-accent-700 px-4 py-2.5 text-sm font-medium text-white transition-colors duration-150 hover:bg-accent-800">
                    Eliminar
                </button>
            </form>
        </div>
    </div>
</div>

<script>
function confirmDelete(surveyId, surveyTitle) {
    document.getElementById('deleteSurveyTitle').textContent = surveyTitle;
    document.getElementById('deleteForm').action = `/surveys/${surveyId}`;
    document.getElementById('deleteModal').classList.remove('hidden');
    document.getElementById('deleteModal').classList.add('flex');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
    document.getElementById('deleteModal').classList.remove('flex');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeDeleteModal();
    }
});

document.getElementById('deleteModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeDeleteModal();
    }
});
</script>
@endsection
