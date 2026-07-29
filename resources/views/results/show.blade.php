@extends('layouts.app')
@section('title', 'Detalle de resultados')

@section('content')
@php
    // responseCount, latestResponse y hasRegistered llegan del controlador:
    // $responses ahora es una pagina, no la coleccion entera.
    $questionCount = count($questions);
    $answeredQuestions = collect($stats)->where('total_responses', '>', 0)->count();
    $questionTypes = [
        'q_text' => 'Texto abierto',
        'q_radio' => 'Opcion unica',
        'q_check' => 'Seleccion multiple',
        'q_select' => 'Lista desplegable',
        'q_yesno' => 'Si / No',
        'q_scale' => 'Escala',
        'q_numeric' => 'Numero',
        'q_stars' => 'Estrellas',
        'q_date' => 'Fecha',
        'q_textarea' => 'Texto largo',
        'q_email' => 'Correo',
        'q_phone' => 'Telefono',
        'q_nps' => 'NPS 0-10',
        'q_matrix' => 'Matriz',
        'q_ranking' => 'Ranking',
        'q_file' => 'Archivo',
    ];
@endphp

<div class="page-shell">
    <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <a href="{{ route('results.index') }}" class="text-sm font-bold text-slate-700 hover:text-slate-800">Volver a resultados</a>
            <h1 class="page-title">{{ $survey->title }}</h1>
            <p class="page-subtitle">{{ $survey->description ?: 'Resultados recibidos para esta encuesta.' }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if($survey->share_token)
                <a href="{{ route('surveys.public.show', $survey->share_token) }}?mode=anonymous" target="_blank" class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 hover:border-slate-200 hover:text-slate-700">
                    Ver encuesta
                </a>
            @endif
            @if($responseCount > 0)
                <a href="{{ route('results.export', $survey) }}" class="btn-secondary">Descargar CSV</a>
            @endif
            @if($esDueno)
                <a href="{{ route('builder.edit', $survey) }}" class="btn-primary">Editar encuesta</a>
            @endif
        </div>
    </div>

    @if($quiz && $quiz['total'] > 0)
        <section class="rounded-lg border border-slate-200 bg-white p-6">
            <div class="flex flex-wrap items-center gap-8">
                <div>
                    <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">Promedio</p>
                    <p class="mt-1 text-3xl font-semibold text-slate-950">{{ $quiz['porcentaje'] }}%</p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ rtrim(rtrim(number_format($quiz['promedio'], 2, ',', ''), '0'), ',') }}
                        de {{ rtrim(rtrim(number_format($quiz['maximo'], 2, ',', ''), '0'), ',') }} puntos
                    </p>
                </div>

                <div>
                    <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">Aprobados</p>
                    <p class="mt-1 text-3xl font-semibold text-slate-950">{{ $quiz['aprobados'] }}<span class="text-lg text-slate-400">/{{ $quiz['total'] }}</span></p>
                    <p class="mt-1 text-sm text-slate-500">Con 60% o más</p>
                </div>

                <div class="min-w-[180px] flex-1">
                    <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-accent-600" style="width: {{ $quiz['porcentaje'] }}%"></div>
                    </div>
                </div>
            </div>
        </section>
    @endif

    <section class="grid gap-px overflow-hidden rounded-lg border border-slate-200 bg-slate-200 sm:grid-cols-4">
        @foreach([
            ['Respuestas', $responseCount, null],
            ['Preguntas', $questionCount, null],
            ['Con datos', $answeredQuestions, $questionCount > 0 ? 'de '.$questionCount : null],
            ['Última', $latestResponse?->completed_at?->diffForHumans() ?? '—', $latestResponse?->completed_at?->format('d/m/Y H:i')],
        ] as [$etiqueta, $valor, $pie])
            <div class="bg-white px-5 py-4">
                <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">{{ $etiqueta }}</p>
                <p class="mt-2 truncate text-2xl font-semibold tabular-nums text-slate-950">{{ $valor }}</p>
                <p class="mt-1 h-4 truncate text-xs text-slate-400">{{ $pie }}</p>
            </div>
        @endforeach
    </section>

    @if($esDueno)
                <a href="{{ route('builder.edit', $survey) }}" class="btn-primary">Editar encuesta</a>
            @endif
        </div>
    </div>

    @if($quiz && $quiz['total'] > 0)
        <section class="rounded-lg border border-slate-200 bg-white p-6">
            <div class="flex flex-wrap items-center gap-8">
                <div>
                    <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">Promedio</p>
                    <p class="mt-1 text-3xl font-semibold text-slate-950">{{ $quiz['porcentaje'] }}%</p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ rtrim(rtrim(number_format($quiz['promedio'], 2, ',', ''), '0'), ',') }}
                        de {{ rtrim(rtrim(number_format($quiz['maximo'], 2, ',', ''), '0'), ',') }} puntos
                    </p>
                </div>

                <div>
                    <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">Aprobados</p>
                    <p class="mt-1 text-3xl font-semibold text-slate-950">{{ $quiz['aprobados'] }}<span class="text-lg text-slate-400">/{{ $quiz['total'] }}</span></p>
                    <p class="mt-1 text-sm text-slate-500">Con 60% o más</p>
                </div>

                <div class="min-w-[180px] flex-1">
                    <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-accent-600" style="width: {{ $quiz['porcentaje'] }}%"></div>
                    </div>
                </div>
            </div>
        </section>
    @endif

    <section class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));">
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">Respuestas</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-950">{{ $responseCount }}</p>
                </div>
                <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-slate-50 text-sm font-semibold text-slate-700">R</div>
            </div>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">Preguntas</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-950">{{ $questionCount }}</p>
                </div>
                <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-slate-50 text-sm font-semibold text-slate-700">P</div>
            </div>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">Con datos</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-950">{{ $answeredQuestions }}</p>
                </div>
                <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-emerald-50 text-sm font-semibold text-emerald-700">D</div>
            </div>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <div class="flex items-center justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-[.1em] text-slate-500">Ultima respuesta</p>
                    <p class="mt-2 truncate text-lg font-semibold text-slate-950">{{ $latestResponse?->completed_at?->diffForHumans() ?? 'Sin respuestas' }}</p>
                    @if($latestResponse?->completed_at)
                        <p class="mt-1 text-sm text-slate-500">{{ $latestResponse->completed_at->format('d/m/Y H:i') }}</p>
                    @endif
                </div>
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-sm font-semibold text-amber-700">U</div>
            </div>
        </div>
    </section>

    @if($esDueno)
        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-950">Ventana de respuestas</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        @if($survey->hasClosed())
                            Cerrada el {{ $survey->ends_at->format('d/m/Y H:i') }}. Ya no acepta respuestas.
                        @elseif($survey->isScheduled())
                            Abre el {{ $survey->starts_at->format('d/m/Y H:i') }}.
                        @elseif($survey->ends_at)
                            Abierta hasta el {{ $survey->ends_at->format('d/m/Y H:i') }}.
                        @else
                            Sin fecha límite: acepta respuestas mientras esté publicada.
                        @endif
                    </p>
                </div>

                <form method="POST" action="{{ route('surveys.schedule', $survey) }}" class="flex flex-wrap items-end gap-2">
                    @csrf @method('PUT')
                    <label class="text-xs font-medium text-slate-500">
                        Abre
                        <input type="datetime-local" name="starts_at" class="input mt-1 w-52"
                               value="{{ old('starts_at', $survey->starts_at?->format('Y-m-d\TH:i')) }}">
                    </label>
                    <label class="text-xs font-medium text-slate-500">
                        Cierra
                        <input type="datetime-local" name="ends_at" class="input mt-1 w-52"
                               value="{{ old('ends_at', $survey->ends_at?->format('Y-m-d\TH:i')) }}">
                    </label>
                    <button type="submit" class="btn-secondary">Guardar</button>
                </form>
            </div>

            @error('ends_at')
                <p class="mt-3 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-950">Compartir resultados</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Quien agregues podrá ver y exportar las respuestas, pero no editar la encuesta.
                    </p>
                </div>

                <form method="POST" action="{{ route('collaborators.store', $survey) }}" class="flex flex-wrap gap-2">
                    @csrf
                    <input type="email" name="email" required placeholder="correo@ejemplo.com"
                           class="input w-64" value="{{ old('email') }}">
                    <button type="submit" class="btn-secondary">Dar acceso</button>
                </form>
            </div>

            @error('email')
                <p class="mt-3 text-sm text-red-600">{{ $message }}</p>
            @enderror

            @if($colaboradores->isNotEmpty())
                <ul class="mt-4 divide-y divide-slate-100 border-t border-slate-100">
                    @foreach($colaboradores as $c)
                        <li class="flex items-center justify-between gap-4 py-2.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-900">{{ $c->name }}</p>
                                <p class="truncate text-xs text-slate-500">{{ $c->email }}</p>
                            </div>
                            <form method="POST" action="{{ route('collaborators.destroy', [$survey, $c]) }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="rounded-md px-3 py-1.5 text-sm font-medium text-slate-500 transition hover:bg-red-50 hover:text-red-600">
                                    Quitar
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @else
        <p class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
            Estás viendo los resultados de una encuesta compartida con vos. No podés editarla.
        </p>
    @endif

    @if($responses->isEmpty())
        <section class="rounded-lg border border-dashed border-slate-300 bg-white p-10 text-center">
            <h2 class="text-base font-semibold text-slate-950">Aun no hay respuestas</h2>
            <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">Cuando alguien responda, aqui veras porcentajes, promedios y respuestas abiertas por pregunta.</p>
            @if($survey->share_token)
                <a href="{{ route('surveys.public.show', $survey->share_token) }}?mode=anonymous" target="_blank" class="btn-primary mt-5">Abrir encuesta</a>
            @endif
        </section>
    @else
        {{-- Metadatos en una linea: antes eran tres recuadros que repetian
             lo que ya se ve arriba. --}}
        <p class="text-sm text-slate-500">
            {{ $survey->status === 'published' ? 'Publicada' : 'En borrador' }} ·
            {{ $survey->response_mode === 'registered' ? 'Requiere registro' : 'Anónima' }} ·
            {{ $answeredQuestions }} de {{ $questionCount }} preguntas con datos
        </p>

        <div class="space-y-5">
            @foreach($stats as $position => $stat)
                @php
                    $typeLabel = $questionTypes[$stat['kind']] ?? $stat['kind'];
                    $topOption = collect($stat['data'] ?? [])->sortByDesc('count')->first();
                    // Los tipos que producen barras label/count/percentage van
                    // por isChoice; los que ademas tienen promedio, por isNumber.
                    $isChoice = in_array($stat['kind'], ['q_radio', 'q_check', 'q_select', 'q_yesno', 'q_matrix', 'q_ranking'], true);
                    $isNumber = in_array($stat['kind'], ['q_scale', 'q_numeric', 'q_stars', 'q_nps'], true);
                @endphp

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                    <div class="border-b border-slate-100 bg-slate-50/70 p-6">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-500">Pregunta {{ $position + 1 }}</span>
                                    <span class="rounded-full bg-slate-50 px-3 py-1 text-xs font-semibold text-slate-700">{{ $typeLabel }}</span>
                                </div>
                                <h2 class="mt-3 text-xl font-semibold leading-7 text-slate-950">{{ $stat['question'] }}</h2>
                            </div>
                            <div class="shrink-0 text-left sm:text-right">
                                <p class="text-2xl font-semibold text-slate-950">{{ $stat['total_responses'] }}</p>
                                <p class="text-sm font-semibold text-slate-500">respuestas</p>
                            </div>
                        </div>
                    </div>

                    <div class="p-6">
                        @if($stat['total_responses'] === 0)
                            <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 text-sm text-slate-500">Todavia nadie respondio esta pregunta.</p>
                        @elseif($isChoice)
                            @if($topOption)
                                <div class="mb-5 rounded-lg bg-slate-50 p-4">
                                    <p class="text-sm font-bold text-slate-900">Respuesta mas elegida</p>
                                    <p class="mt-1 text-lg font-semibold text-teal-950">{{ $topOption['label'] }} <span class="text-sm font-bold text-slate-700">({{ $topOption['percentage'] }}%)</span></p>
                                </div>
                            @endif

                            <div class="space-y-4">
                                @foreach($stat['data'] as $option)
                                    <div>
                                        <div class="mb-2 flex items-center justify-between gap-4 text-sm">
                                            <span class="font-bold text-slate-900">{{ $option['label'] }}</span>
                                            <span class="shrink-0 font-semibold text-slate-700">{{ $option['count'] }} resp. · {{ $option['percentage'] }}%</span>
                                        </div>
                                        <div class="h-3 rounded-full bg-slate-100">
                                            <div class="h-3 rounded-full bg-slate-400" style="width: {{ $option['percentage'] }}%"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @elseif($isNumber)
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start">
                                <div class="rounded-lg bg-slate-950 p-5 text-white lg:w-52">
                                    <p class="text-sm font-bold text-slate-300">Promedio</p>
                                    <p class="mt-2 text-5xl font-semibold">{{ $stat['average'] }}</p>
                                    <p class="mt-2 text-sm text-slate-300">sobre la escala configurada.</p>
                                </div>

                                <div class="grid flex-1 grid-cols-2 gap-3 sm:grid-cols-5 lg:grid-cols-10">
                                    @foreach($stat['data'] as $scale)
                                        <div class="rounded-lg border border-slate-200 bg-white p-3 text-center">
                                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ $scale['label'] }}</p>
                                            <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $scale['count'] }}</p>
                                            <p class="mt-1 text-xs font-bold text-slate-500">{{ $scale['percentage'] }}%</p>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            @if($stat['truncated'] ?? false)
                                <p class="mb-3 rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                    Se muestran las primeras {{ count($stat['data']) }} de {{ $stat['total_responses'] }} respuestas.
                                </p>
                            @endif
                            <div class="grid gap-3">
                                @forelse($stat['data'] as $answer)
                                    <article class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                                        @php $__file = $stat['kind'] === 'q_file' ? \App\Support\AnswerFiles::decode($answer['value']) : null; @endphp
                                        @if($__file)
                                            <a href="{{ route('results.file', [$survey, $answer['answer_id']]) }}"
                                               class="text-sm font-semibold text-accent-700 hover:underline">
                                                {{ $__file['name'] }}
                                            </a>
                                            <span class="ml-2 text-xs text-slate-500">{{ \App\Support\AnswerFiles::humanSize($__file['size'] ?? 0) }}</span>
                                        @else
                                            <p class="text-sm leading-6 text-slate-800">{{ $answer['value'] ?: '(Sin respuesta)' }}</p>
                                        @endif
                                        @if(isset($answer['date']))
                                            <p class="mt-3 text-xs font-bold uppercase tracking-wide text-slate-400">{{ \Carbon\Carbon::parse($answer['date'])->format('d/m/Y H:i') }}</p>
                                        @endif
                                    </article>
                                @empty
                                    <p class="text-sm text-slate-500">No hay respuestas para esta pregunta.</p>
                                @endforelse
                            </div>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>

        @if($hasRegistered)
            <section class="rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-slate-950">Respondentes registrados</h2>
                <p class="mt-1 text-sm text-slate-500">Personas identificadas que contestaron esta encuesta.</p>

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="py-3 pr-4">Nombre</th>
                                <th class="py-3 pr-4">Correo</th>
                                <th class="py-3 pr-4">Fecha</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($responses as $resp)
                                @php
                                    $rName  = $resp->user?->name  ?? ($resp->meta_json['user_name']  ?? null);
                                    $rEmail = $resp->user?->email ?? ($resp->meta_json['user_email'] ?? null);
                                @endphp
                                @if($rName || $rEmail)
                                    <tr>
                                        <td class="py-3 pr-4 font-bold text-slate-950">{{ $rName ?? '-' }}</td>
                                        <td class="py-3 pr-4 text-slate-600">{{ $rEmail ?? '-' }}</td>
                                        <td class="py-3 pr-4 text-slate-500">{{ $resp->completed_at ? $resp->completed_at->format('d/m/Y H:i') : '-' }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($responses->hasPages())
                    <div class="mt-5">
                        {{ $responses->links() }}
                    </div>
                @endif
            </section>
        @endif
    @endif
</div>
@endsection
