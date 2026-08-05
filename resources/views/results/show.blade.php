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
        'q_radio' => 'Opción única',
        'q_check' => 'Selección múltiple',
        'q_select' => 'Lista desplegable',
        'q_yesno' => 'Sí / No',
        'q_scale' => 'Escala',
        'q_numeric' => 'Número',
        'q_stars' => 'Estrellas',
        'q_date' => 'Fecha',
        'q_textarea' => 'Texto largo',
        'q_email' => 'Correo',
        'q_phone' => 'Teléfono',
        'q_nps' => 'NPS 0-10',
        'q_matrix' => 'Matriz',
        'q_ranking' => 'Ranking',
        'q_file' => 'Archivo',
    ];
@endphp

<div class="page-shell">
    <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <a href="{{ route('results.index') }}" class="text-sm font-semibold text-slate-700 hover:text-slate-800">Volver a resultados</a>
            <h1 class="page-title">{{ $survey->title }}</h1>
            <p class="page-subtitle">{{ $survey->description ?: 'Resultados recibidos para esta encuesta.' }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if($survey->share_token)
                <a href="{{ route('surveys.public.show', $survey->share_token) }}?mode=anonymous" target="_blank" class="btn-secondary">
                    Ver encuesta
                </a>
            @endif
            @if($responseCount > 0)
                <a href="{{ route('results.export', $survey) }}" class="btn-secondary">Descargar CSV</a>
            @endif
            {{-- Aquí abajo solo se ven las primeras 200 respuestas de cada
                 pregunta abierta; la pantalla de corrección las pagina todas,
                 que es la única forma de llegar a la 201. --}}
            @if($esDueno && $correccion['preguntas'] > 0)
                <a href="{{ route('results.corregir', $survey) }}" class="btn-secondary">Corregir a mano{{ $correccion['sinRevisar'] > 0 ? ' · '.$correccion['sinRevisar'].' sin revisar' : '' }}</a>
            @endif
            @if($esDueno)
                <a href="{{ route('builder.edit', $survey) }}" class="btn-primary">Editar encuesta</a>
            @endif
        </div>
    </div>

    @if($quiz && $quiz['total'] > 0)
        <section class="card p-6">
            <div class="flex flex-wrap items-center gap-8">
                <div>
                    <p class="label-eyebrow">Promedio</p>
                    <p class="mt-1 text-3xl font-semibold text-slate-950">{{ $quiz['porcentaje'] }}%</p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ rtrim(rtrim(number_format($quiz['promedio'], 2, ',', ''), '0'), ',') }}
                        de {{ rtrim(rtrim(number_format($quiz['maximo'], 2, ',', ''), '0'), ',') }} puntos
                    </p>
                </div>

                <div>
                    <p class="label-eyebrow">Aprobados</p>
                    <p class="mt-1 text-3xl font-semibold text-slate-950">{{ $quiz['aprobados'] }}<span class="text-lg text-slate-500">/{{ $quiz['total'] }}</span></p>
                    <p class="mt-1 text-sm text-slate-500">Con {{ $quiz['corte'] }}% o más</p>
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
            ['Respuestas', $responseCount, $tasa['porcentaje'] !== null ? $tasa['porcentaje'].'% de quienes la abrieron' : null],
            // Abrir y no responder es el dato que faltaba: sin el, cero
            // respuestas no distingue "nadie recibio el enlace" de "lo
            // abrieron y se fueron", y cada caso pide lo contrario.
            ['Aperturas',
                $tasa['sinDatos'] ? '—' : $tasa['aperturas'],
                $tasa['sinDatos'] ? 'se cuentan desde hoy' : ($tasa['abandonos'] > 0 ? $tasa['abandonos'].' sin responder' : null)],
            ['Preguntas', $questionCount, $answeredQuestions.' con datos'],
            ['Última', $latestResponse?->completed_at?->diffForHumans() ?? '—', $latestResponse?->completed_at?->format('d/m/Y H:i')],
        ] as [$etiqueta, $valor, $pie])
            <div class="bg-white px-5 py-4">
                <p class="label-eyebrow">{{ $etiqueta }}</p>
                <p class="mt-2 truncate text-2xl font-semibold tabular-nums text-slate-950">{{ $valor }}</p>
                <p class="mt-1 h-4 truncate text-xs text-slate-500">{{ $pie }}</p>
            </div>
        @endforeach
    </section>

    @if($esDueno && $quiz)
        <section class="card">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-950">Al terminar el examen</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Qué ve quien responde justo después de entregar.
                    </p>
                </div>

                <form method="POST" action="{{ route('surveys.quizSettings', $survey) }}" class="flex flex-wrap items-center gap-5">
                    @csrf @method('PUT')
                    @php
                        $q = $survey->settings_json['quiz'] ?? [];
                        $verNota = $q['showScore'] ?? true;
                        $verClave = $q['showAnswers'] ?? false;
                    @endphp

                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="hidden" name="show_score" value="0">
                        <input type="checkbox" name="show_score" value="1" @checked($verNota)>
                        Su nota
                    </label>

                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="hidden" name="show_answers" value="0">
                        <input type="checkbox" name="show_answers" value="1" @checked($verClave)>
                        Qué falló y por qué
                    </label>

                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        Se aprueba con
                        <input type="number" name="pass_mark" min="1" max="100" class="input w-20"
                               value="{{ old('pass_mark', $quiz['corte']) }}">
                        %
                    </label>

                    <button type="submit" class="btn-secondary">Guardar</button>
                </form>
            </div>

            {{-- Quien entrega una vez se lleva la clave: conviene decirlo
                 antes de que reparta el enlace, no despues. --}}
            <p class="mt-3 text-xs text-slate-500">
                Mostrar qué falló incluye la respuesta correcta y tu comentario de cada pregunta.
                Quien entregue una vez se lleva la clave, así que en un examen con nota déjalo apagado
                hasta que todos hayan contestado.
            </p>
        </section>
    @endif

    @if($esDueno)
        <section class="card">
            <div>
                <h2 class="text-base font-semibold text-slate-950">Mensaje de cierre</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Lo que lee la persona justo después de enviar. Es la única pantalla
                    que se lee con atención garantizada: sirve para decir qué pasa ahora.
                </p>
            </div>

            <form method="POST" action="{{ route('surveys.cierre', $survey) }}" class="mt-4">
                @csrf @method('PUT')

                <label for="gracias" class="sr-only">Mensaje de cierre</label>
                <textarea id="gracias" name="gracias" rows="2"
                          maxlength="{{ \App\Http\Controllers\SurveyCierreController::LARGO_MAXIMO }}"
                          class="input w-full"
                          placeholder="{{ \App\Http\Controllers\SurveyCierreController::POR_DEFECTO }}"
                          >{{ old('gracias', $survey->settings_json['gracias'] ?? '') }}</textarea>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">
                        Si lo dejas vacío se muestra «{{ \App\Http\Controllers\SurveyCierreController::POR_DEFECTO }}».
                    </p>
                    <button type="submit" class="btn-secondary">Guardar</button>
                </div>

                @error('gracias')
                    <p class="mt-2 border-l-2 border-accent-600 pl-3 text-xs text-accent-700">{{ $message }}</p>
                @enderror
            </form>
        </section>

        <section class="card">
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
                <p class="mt-3 border-l-2 border-accent-600 pl-3 text-sm text-accent-700">{{ $message }}</p>
            @enderror
        </section>

        <section class="card">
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
                <p class="mt-3 border-l-2 border-accent-600 pl-3 text-sm text-accent-700">{{ $message }}</p>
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
                                <button type="submit" class="btn-ghost px-3 py-1.5 text-slate-500 hover:bg-accent-50 hover:text-accent-700">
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
            Estás viendo los resultados de una encuesta compartida contigo. No puedes editarla.
        </p>
    @endif

    @if($responses->isEmpty())
        <section class="rounded-lg border border-dashed border-slate-300 bg-white p-10 text-center">
            <h2 class="text-base font-semibold text-slate-950">Aún no hay respuestas</h2>
            <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">Cuando alguien responda, aquí verás porcentajes, promedios y respuestas abiertas por pregunta.</p>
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

                <section class="card-flush overflow-hidden">
                    <div class="border-b border-slate-100 bg-slate-50/70 p-6">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge-gray">Pregunta {{ $position + 1 }}</span>
                                    <span class="badge-primary">{{ $typeLabel }}</span>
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
                            <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 text-sm text-slate-500">Todavía nadie respondió esta pregunta.</p>
                        @elseif($isChoice)
                            @if($topOption)
                                <div class="mb-5 rounded-lg bg-slate-50 p-4">
                                    <p class="text-sm font-semibold text-slate-900">Respuesta mas elegida</p>
                                    <p class="mt-1 text-lg font-semibold text-accent-700">{{ $topOption['label'] }} <span class="text-sm font-semibold text-slate-700">({{ $topOption['percentage'] }}%)</span></p>
                                </div>
                            @endif

                            <div class="space-y-4">
                                @foreach($stat['data'] as $option)
                                    <div>
                                        <div class="mb-2 flex items-center justify-between gap-4 text-sm">
                                            <span class="font-semibold text-slate-900">{{ $option['label'] }}</span>
                                            <span class="shrink-0 font-semibold text-slate-700">{{ $option['count'] }} resp. · {{ $option['percentage'] }}%</span>
                                        </div>
                                        <div class="h-3 rounded-full bg-slate-100">
                                            <div class="h-3 rounded-full bg-accent-600" style="width: {{ $option['percentage'] }}%"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @elseif($isNumber)
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start">
                                <div class="card lg:w-52">
                                    <p class="label-eyebrow">Promedio</p>
                                    <p class="mt-2 text-5xl font-semibold tabular-nums text-accent-700">{{ $stat['average'] }}</p>
                                    <p class="mt-2 text-sm text-slate-600">sobre la escala configurada.</p>
                                </div>

                                <div class="grid flex-1 grid-cols-2 gap-3 sm:grid-cols-5 lg:grid-cols-10">
                                    @foreach($stat['data'] as $scale)
                                        <div class="card p-3 text-center">
                                            <p class="label-eyebrow">{{ $scale['label'] }}</p>
                                            <p class="mt-2 text-2xl font-semibold text-slate-950">{{ $scale['count'] }}</p>
                                            <p class="mt-1 text-xs font-semibold text-slate-500">{{ $scale['percentage'] }}%</p>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            @if($stat['truncated'] ?? false)
                                <p class="mb-3 rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                    Se muestran las primeras {{ count($stat['data']) }} de {{ $stat['total_responses'] }} respuestas.
                                    @if($esDueno && ($stat['correccion_manual'] ?? false))
                                        {{-- Aquí no caben todas, y las que faltan son justo las
                                             que no se podían corregir desde ningún sitio. --}}
                                        <a href="{{ route('results.corregir', $survey) }}" class="font-semibold text-accent-700 hover:underline">Corregirlas todas</a>
                                    @endif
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
                                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                                            @if(isset($answer['date']))
                                                <p class="label-eyebrow">{{ \Carbon\Carbon::parse($answer['date'])->format('d/m/Y H:i') }}</p>
                                            @else
                                                <span></span>
                                            @endif

                                            {{-- Correccion a mano. La automatica compara el texto tal
                                                 cual, y nadie escribe "Nilo", "el Nilo" y "rio Nilo"
                                                 igual siendo las tres correctas. --}}
                                            @if($esDueno && ($stat['correccion_manual'] ?? false))
                                                <form method="POST"
                                                      action="{{ route('results.grade', [$survey, $answer['answer_id']]) }}"
                                                      class="flex items-center gap-2">
                                                    @csrf @method('PUT')
                                                    <label class="text-xs text-slate-500" for="nota-{{ $answer['answer_id'] }}">Puntos</label>
                                                    <input id="nota-{{ $answer['answer_id'] }}"
                                                           type="number" name="awarded_points"
                                                           min="0" max="{{ $stat['points'] }}" step="0.5"
                                                           value="{{ $answer['awarded_points'] ?? 0 }}"
                                                           class="input w-20 text-center tabular-nums">
                                                    <span class="text-xs text-slate-500">de {{ rtrim(rtrim(number_format($stat['points'], 2, ',', ''), '0'), ',') }}</span>
                                                    @if(($stat['sin_clave'] ?? false) && empty($answer['graded_at']))
                                                        <span class="badge-warning">Sin revisar</span>
                                                    @endif
                                                    <button type="submit" class="btn-secondary px-3 py-1.5 text-xs">Guardar</button>
                                                </form>
                                            @endif
                                        </div>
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

        {{-- En un examen la tabla se dibuja aunque nadie se haya identificado:
             antes solo aparecía con respuestas registradas, así que en un
             examen anónimo no se veía la nota de nadie. --}}
        @if($hasRegistered || $quiz)
            <section class="card p-6">
                <h2 class="text-lg font-semibold text-slate-950">Quiénes respondieron</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $hasRegistered ? 'Personas identificadas que contestaron esta encuesta.' : 'Cada entrega y su nota. Nadie se identificó, así que se numeran por entrega.' }}
                </p>

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="py-3 pr-4">Nombre</th>
                                <th class="py-3 pr-4">Correo</th>
                                @if($quiz)
                                    <th class="py-3 pr-4">Nota</th>
                                @endif
                                <th class="py-3 pr-4">Fecha</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($responses as $resp)
                                @php
                                    $rName  = $resp->user?->name  ?? ($resp->meta_json['user_name']  ?? null);
                                    $rEmail = $resp->user?->email ?? ($resp->meta_json['user_email'] ?? null);
                                    // Sin nombre no hay forma de referirse a una entrega, y en un
                                    // examen hay que poder hablar de la nota de alguien.
                                    $rAnonimo = 'Anónimo #'.$resp->id;
                                    $sinRevisar = $pendientesPorEntrega[$resp->id] ?? 0;
                                @endphp
                                @if($rName || $rEmail || $quiz)
                                    <tr>
                                        <td class="py-3 pr-4 font-semibold text-slate-950">{{ $rName ?? ($rEmail ? '-' : $rAnonimo) }}</td>
                                        <td class="py-3 pr-4 text-slate-600">{{ $rEmail ?? '-' }}</td>
                                        @if($quiz)
                                            {{-- La nota de cada persona: sin esto la pagina daba el
                                                 promedio del grupo y no habia forma de saber quien
                                                 saco que. --}}
                                            @php
                                                $pct = $resp->max_score > 0
                                                    ? (int) round($resp->score / $resp->max_score * 100)
                                                    : null;
                                            @endphp
                                            <td class="py-3 pr-4">
                                                @if($resp->max_score > 0)
                                                    <span class="{{ \App\Support\QuizGrader::aprueba($pct, $survey->settings_json) ? 'badge-success' : 'badge-gray' }} tabular-nums">
                                                        {{ rtrim(rtrim(number_format((float) $resp->score, 2, ',', ''), '0'), ',') }}
                                                        / {{ rtrim(rtrim(number_format((float) $resp->max_score, 2, ',', ''), '0'), ',') }}
                                                        · {{ $pct }}%
                                                    </span>
                                                @else
                                                    <span class="text-slate-500">—</span>
                                                @endif

                                                {{-- Una nota provisional que no dice que es provisional
                                                     es una nota mal dada: hasta que se revise el texto
                                                     libre, ese número todavía puede subir. --}}
                                                @if($sinRevisar > 0)
                                                    <span class="ml-1 whitespace-nowrap text-xs text-slate-500 tabular-nums">
                                                        quedan {{ rtrim(rtrim(number_format((float) $sinRevisar, 2, ',', ''), '0'), ',') }} puntos por revisar
                                                    </span>
                                                @endif
                                            </td>
                                        @endif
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
