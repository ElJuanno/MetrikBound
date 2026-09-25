@extends('layouts.app')
@section('title', 'Detalle de resultados')

@section('content')
@php
    // responseCount, latestResponse y hasRegistered llegan del controlador ya
    // filtrados: $responses es una pagina, no la coleccion entera.
    $questionCount = count($questions);
    $answeredQuestions = collect($stats)->where('total_responses', '>', 0)->count();
    $filtrado = ! $filtro->vacio();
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
    $decimal = fn ($v, $d = 1) => rtrim(rtrim(number_format((float) $v, $d, ',', ''), '0'), ',');

    // Lo que hay dentro de «Más filtros», para decir cuantos estan puestos
    // sin tener que abrirlo.
    $avanzados = count(array_filter(
        $chips,
        fn ($c) => ! in_array($c['clave'], ['periodo'], true)
    ));

    $agrupacionAutomatica = ! array_key_exists('agrupar', $consulta);
@endphp

<div class="page-shell space-y-6">
    <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <a href="{{ route('results.index') }}" class="text-sm font-semibold text-slate-700 hover:text-slate-800">Volver a resultados</a>
            <h1 class="page-title">{{ $survey->title }}</h1>
            <p class="page-subtitle">
                {{ $survey->status === 'published' ? 'Publicada' : 'En borrador' }} ·
                {{ $survey->response_mode === 'registered' ? 'Requiere registro' : 'Anónima' }} ·
                {{ $answeredQuestions }} de {{ $questionCount }} preguntas con datos
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if($survey->share_token)
                <a href="{{ route('surveys.public.show', $survey->share_token) }}?mode=anonymous" target="_blank" class="btn-secondary">
                    Ver encuesta
                </a>
            @endif
            @if($totalSinFiltro > 0)
                {{-- El CSV lleva el filtro que se esta mirando: descargar
                     "las de marzo" y recibir dos años no es lo que se pidio. --}}
                <a href="{{ $csvUrl }}" class="btn-secondary">{{ $filtrado ? 'Descargar CSV filtrado' : 'Descargar CSV' }}</a>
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

    @if(session('success'))
        <p class="card aparece py-3 text-sm text-slate-700" role="status">{{ session('success') }}</p>
    @endif

    @unless($esDueno)
        <p class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
            Estás viendo los resultados de una encuesta compartida contigo. No puedes editarla.
        </p>
    @endunless

    {{-- ============================================================ filtros
         Pegada arriba (.pegajoso): al bajar por las preguntas sigue a la
         vista lo que se esta mirando. En movil no se pega: con los selects
         partidos en dos filas mide 210px, y debajo de la cabecera grafito,
         que ya esta pegada, se comeria media pantalla. --}}
    @if($totalSinFiltro > 0)
        <form method="GET" action="{{ route('results.show', $survey) }}" id="filtros"
              class="pegajoso -mx-4 px-4 py-3 max-lg:relative max-lg:top-auto sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8 2xl:-mx-10 2xl:px-10"
              role="search" aria-label="Filtrar respuestas">
            @if($filtro->respuestaBloque !== null)
                <input type="hidden" name="bloque" value="{{ $filtro->respuestaBloque }}">
                <input type="hidden" name="valor" value="{{ $filtro->respuestaValor }}">
            @endif

            <div class="flex flex-wrap items-end gap-x-3 gap-y-2">
                <label class="min-w-[10rem] flex-1 text-xs font-medium text-slate-500 sm:flex-none">
                    Periodo
                    <select name="periodo" class="input mt-1 py-1.5" data-periodo>
                        @foreach(\App\Support\FiltroRespuestas::PERIODOS as $valor => $texto)
                            <option value="{{ $valor }}" @selected($filtro->periodo === $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="min-w-[10rem] flex-1 text-xs font-medium text-slate-500 sm:flex-none">
                    Agrupar
                    <select name="agrupar" class="input mt-1 py-1.5" data-envia>
                        <option value="" @selected($agrupacionAutomatica)>
                            Automático ({{ mb_strtolower(\App\Support\FiltroRespuestas::GRANULARIDADES[$serie['agrupacion']]) }})
                        </option>
                        @foreach(\App\Support\FiltroRespuestas::GRANULARIDADES as $valor => $texto)
                            <option value="{{ $valor }}" @selected(! $agrupacionAutomatica && $serie['agrupacion'] === $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </label>

                {{-- El resto flota en un panel: abierto en linea empujaria la
                     pagina entera hacia abajo desde una barra pegada. --}}
                <details class="group" data-desplegable>
                    <summary class="btn-secondary min-h-0 cursor-pointer list-none py-1.5 [&::-webkit-details-marker]:hidden">
                        Más filtros
                        @if($avanzados > 0)
                            <span class="badge-primary px-1.5 py-0 tabular-nums">{{ $avanzados }}</span>
                        @endif
                        <svg class="h-3.5 w-3.5 transition-transform duration-150 group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                    </summary>

                    <div class="card absolute inset-x-4 top-full z-40 mt-2 max-h-[70vh] overflow-y-auto p-5 shadow-menu sm:inset-x-6 lg:inset-x-8 lg:max-w-3xl">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <fieldset>
                                <legend class="label-eyebrow">Fechas concretas</legend>
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <label class="text-xs text-slate-500">Desde
                                        <input type="date" name="desde" class="input mt-1 py-1.5" data-fecha
                                               value="{{ $filtro->desde?->format('Y-m-d') }}">
                                    </label>
                                    <label class="text-xs text-slate-500">Hasta
                                        <input type="date" name="hasta" class="input mt-1 py-1.5" data-fecha
                                               value="{{ $filtro->hasta?->format('Y-m-d') }}">
                                    </label>
                                </div>
                            </fieldset>

                            <fieldset>
                                <legend class="label-eyebrow">Temporada</legend>
                                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1.5">
                                    @foreach(\App\Support\FiltroRespuestas::NOMBRE_TEMPORADA as $valor => $texto)
                                        <label class="flex items-center gap-1.5 text-sm text-slate-700">
                                            <input type="checkbox" name="temporada[]" value="{{ $valor }}" class="rounded-sm border-slate-300 text-slate-900"
                                                   @checked(in_array($valor, $filtro->temporadas, true))>
                                            {{ $texto }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>

                            <fieldset>
                                <legend class="label-eyebrow">Día de la semana</legend>
                                <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1.5">
                                    @foreach(\App\Support\FiltroRespuestas::DIAS as $valor => $texto)
                                        <label class="flex items-center gap-1.5 text-sm text-slate-700" title="{{ $texto }}">
                                            <input type="checkbox" name="dia[]" value="{{ $valor }}" class="rounded-sm border-slate-300 text-slate-900"
                                                   @checked(in_array($valor, $filtro->diasSemana, true))>
                                            {{ mb_substr($texto, 0, 3) }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>

                            <fieldset>
                                <legend class="label-eyebrow">Hora de entrega</legend>
                                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1.5">
                                    @foreach(\App\Support\FiltroRespuestas::FRANJAS as $valor => [$ini, $fin, $texto])
                                        <label class="flex items-center gap-1.5 text-sm text-slate-700">
                                            <input type="checkbox" name="franja[]" value="{{ $valor }}" class="rounded-sm border-slate-300 text-slate-900"
                                                   @checked(in_array($valor, $filtro->franjas, true))>
                                            {{ $texto }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>

                            <label class="text-xs font-medium text-slate-500">
                                Quién respondió
                                <select name="quien" class="input mt-1 py-1.5">
                                    <option value="">Todas las respuestas</option>
                                    <option value="registrados" @selected($filtro->identificacion === 'registrados')>Con cuenta</option>
                                    <option value="anonimos" @selected($filtro->identificacion === 'anonimos')>Anónimas</option>
                                </select>
                            </label>

                            <label class="text-xs font-medium text-slate-500">
                                Dispositivo
                                <select name="dispositivo" class="input mt-1 py-1.5">
                                    <option value="">Cualquiera</option>
                                    <option value="movil" @selected($filtro->dispositivo === 'movil')>Móvil</option>
                                    <option value="escritorio" @selected($filtro->dispositivo === 'escritorio')>Escritorio</option>
                                </select>
                            </label>

                            @if($quiz)
                                <label class="text-xs font-medium text-slate-500">
                                    Nota
                                    <select name="nota" class="input mt-1 py-1.5">
                                        <option value="">Todas</option>
                                        <option value="aprobados" @selected($filtro->nota === 'aprobados')>Aprobadas (desde {{ $quiz['corte'] }}%)</option>
                                        <option value="suspensos" @selected($filtro->nota === 'suspensos')>Suspensas</option>
                                        <option value="sin_corregir" @selected($filtro->nota === 'sin_corregir')>Sin corregir</option>
                                    </select>
                                </label>

                                <fieldset>
                                    <legend class="text-xs font-medium text-slate-500">Nota entre</legend>
                                    <div class="mt-1 flex items-center gap-2 text-sm text-slate-600">
                                        <input type="number" name="nota_min" min="0" max="100" placeholder="0" aria-label="Nota mínima en %"
                                               class="input w-20 py-1.5 text-center tabular-nums" value="{{ $filtro->notaMin }}">
                                        y
                                        <input type="number" name="nota_max" min="0" max="100" placeholder="100" aria-label="Nota máxima en %"
                                               class="input w-20 py-1.5 text-center tabular-nums" value="{{ $filtro->notaMax }}">
                                        %
                                    </div>
                                </fieldset>
                            @endif
                        </div>

                        <div class="mt-5 flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                            <a href="{{ route('results.show', $survey) }}" class="btn-ghost">Quitar todos</a>
                            <button type="submit" class="btn-primary">Aplicar filtros</button>
                        </div>
                    </div>
                </details>

                <button type="submit" class="btn-secondary min-h-0 py-1.5" data-sin-js>Aplicar</button>

                <p class="ml-auto self-center text-sm text-slate-600" aria-live="polite">
                    @if($filtrado)
                        <span class="font-semibold tabular-nums text-slate-950">{{ $responseCount }}</span>
                        de <span class="tabular-nums">{{ $totalSinFiltro }}</span> respuestas
                    @else
                        <span class="font-semibold tabular-nums text-slate-950">{{ $totalSinFiltro }}</span>
                        {{ $totalSinFiltro === 1 ? 'respuesta' : 'respuestas' }} en total
                    @endif
                </p>
            </div>

            {{-- Lo puesto, en palabras, y cada cosa se quita sola --}}
            @if($chips)
                <ul class="mt-2.5 flex flex-wrap items-center gap-1.5" aria-label="Filtros activos">
                    @foreach($chips as $chip)
                        <li>
                            <a href="{{ $chip['url'] }}" class="badge-gray transition-colors duration-150 hover:bg-slate-200">
                                {{ $chip['texto'] }}
                                <span aria-hidden="true" class="text-slate-500">×</span>
                                <span class="sr-only">(quitar este filtro)</span>
                            </a>
                        </li>
                    @endforeach
                    @if(count($chips) > 1)
                        <li><a href="{{ route('results.show', array_merge(['survey' => $survey], array_intersect_key($consulta, ['agrupar' => 1]))) }}" class="px-1 text-xs font-medium text-slate-600 underline-offset-2 hover:underline">Quitar todos</a></li>
                    @endif
                </ul>
            @endif
        </form>
    @endif

    @if($totalSinFiltro > 0 && $responseCount === 0)
        {{-- ================================================ filtro vacio
             Decir que filtro lo dejo vacio: sin esto, una pagina en blanco
             tras filtrar se lee como "la encuesta no tiene datos". --}}
        <section class="card aparece border-dashed p-8 text-center" data-estado-vacio>
            <h2 class="text-base font-semibold text-slate-950">Ninguna respuesta cumple estos filtros</h2>
            <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">
                Hay {{ $totalSinFiltro }} {{ $totalSinFiltro === 1 ? 'respuesta' : 'respuestas' }} en total.
                Esto es lo que las deja fuera:
            </p>
            <ul class="mx-auto mt-5 max-w-md divide-y divide-slate-100 text-left">
                @foreach($culpables as $c)
                    <li class="flex items-center justify-between gap-4 py-2.5">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-slate-900">{{ $c['texto'] }}</p>
                            <p class="text-xs text-slate-500">
                                @if($c['quedarian'] > 0)
                                    Sin este filtro quedarían {{ $c['quedarian'] }}.
                                @else
                                    Quitarlo solo no basta: los demás también dejan 0.
                                @endif
                            </p>
                        </div>
                        <a href="{{ $c['url'] }}" class="btn-secondary min-h-0 shrink-0 py-1.5">Quitar</a>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('results.show', $survey) }}" class="btn-primary mt-5">Quitar todos los filtros</a>
        </section>
    @else
        {{-- ================================================ cifras --}}
        <section class="aparece-lista grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-slate-200 bg-slate-200 sm:grid-cols-4" aria-label="Resumen">
            @php
                $cifras = [
                    ['Respuestas', $responseCount, true,
                        $filtrado
                            ? 'de '.$totalSinFiltro.' en total'
                            : ($tasa['porcentaje'] !== null ? $tasa['porcentaje'].'% de quienes la abrieron' : null)],
                    // Abrir y no responder es el dato que faltaba: sin el, cero
                    // respuestas no distingue "nadie recibio el enlace" de "lo
                    // abrieron y se fueron", y cada caso pide lo contrario.
                    ['Aperturas',
                        $tasa['sinDatos'] ? '—' : $tasa['aperturas'],
                        ! $tasa['sinDatos'],
                        $tasa['sinDatos']
                            ? 'se cuentan desde hoy'
                            : ($filtrado ? 'total, sin filtrar' : ($tasa['abandonos'] > 0 ? $tasa['abandonos'].' sin responder' : null))],
                    ['Preguntas', $questionCount, true, $answeredQuestions.' con datos'],
                    ['Última', $latestResponse?->completed_at?->diffForHumans() ?? '—', false, $latestResponse?->completed_at?->format('d/m/Y H:i')],
                ];
            @endphp
            @foreach($cifras as [$etiqueta, $valor, $cuenta, $pie])
                <div class="bg-white px-4 py-3 sm:px-5 sm:py-4">
                    <p class="label-eyebrow">{{ $etiqueta }}</p>
                    <p class="mt-2 truncate text-2xl font-semibold tabular-nums text-slate-950">
                        @if($cuenta && is_int($valor))
                            <span class="cuenta" data-hasta="{{ $valor }}">{{ $valor }}</span>
                        @else
                            {{ $valor }}
                        @endif
                    </p>
                    <p class="mt-1 h-4 truncate text-xs text-slate-500">{{ $pie }}</p>
                </div>
            @endforeach
        </section>

        @if($totalSinFiltro === 0)
            <section class="card aparece border-dashed p-10 text-center">
                <h2 class="text-base font-semibold text-slate-950">Aún no hay respuestas</h2>
                <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">Cuando alguien responda, aquí verás cuándo llegan, cómo se reparte cada pregunta y las respuestas abiertas.</p>
                @if($survey->share_token)
                    <a href="{{ route('surveys.public.show', $survey->share_token) }}?mode=anonymous" target="_blank" class="btn-primary mt-5">Abrir encuesta</a>
                @endif
            </section>
        @else
            {{-- ============================================ tiempo y nota --}}
            <div class="grid gap-6 {{ $quiz && $quiz['total'] > 0 ? 'lg:grid-cols-5' : '' }}">
                <section class="card aparece p-5 {{ $quiz && $quiz['total'] > 0 ? 'lg:col-span-3' : '' }}" aria-labelledby="titulo-serie">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <h2 id="titulo-serie" class="text-base font-semibold text-slate-950">Respuestas en el tiempo</h2>
                        <p class="text-xs text-slate-500">
                            {{ \App\Support\FiltroRespuestas::GRANULARIDADES[$serie['agrupacion']] }}
                            · haz clic en una columna para ver solo ese periodo
                        </p>
                    </div>
                    @if($serie['aviso'])
                        <p class="mt-1 text-xs text-slate-500">{{ \Illuminate\Support\Str::ucfirst($serie['aviso']) }}</p>
                    @endif

                    @if($serie['columnas'])
                        <x-grafica.columnas class="mt-5" alto="h-24 sm:h-28" :columnas="$serie['columnas']"
                            :descripcion="'Respuestas '.mb_strtolower(\App\Support\FiltroRespuestas::GRANULARIDADES[$serie['agrupacion']])" />
                    @else
                        <p class="mt-4 text-sm text-slate-500">Estas respuestas no tienen fecha de entrega.</p>
                    @endif
                </section>

                @if($quiz && $quiz['total'] > 0)
                    @php
                        $cerca = abs($quiz['porcentaje'] - $quiz['corte']) < 22;
                    @endphp
                    <section class="card aparece p-5 lg:col-span-2" aria-labelledby="titulo-nota">
                        <h2 id="titulo-nota" class="sr-only">Notas del examen</h2>
                        <div class="flex flex-wrap items-start gap-x-8 gap-y-3">
                            <div>
                                <p class="label-eyebrow">Promedio</p>
                                <p class="mt-1 text-3xl font-semibold text-slate-950"><span class="cuenta" data-hasta="{{ $quiz['porcentaje'] }}">{{ $quiz['porcentaje'] }}</span>%</p>
                                <p class="mt-1 text-sm text-slate-500">
                                    {{ $decimal($quiz['promedio'], 2) }} de {{ $decimal($quiz['maximo'], 2) }} puntos
                                </p>
                            </div>

                            <div>
                                <p class="label-eyebrow">Aprobados</p>
                                <p class="mt-1 text-3xl font-semibold text-slate-950"><span class="cuenta" data-hasta="{{ $quiz['aprobados'] }}">{{ $quiz['aprobados'] }}</span><span class="text-lg text-slate-500">/{{ $quiz['total'] }}</span></p>
                                <p class="mt-1 text-sm text-slate-500">Con {{ $quiz['corte'] }}% o más</p>
                            </div>
                        </div>

                        {{-- Reparto de notas: diez tramos de 10 puntos, con la
                             media y el corte marcados encima. --}}
                        <x-grafica.columnas class="mt-4" alto="h-20" :columnas="$quiz['reparto']"
                            descripcion="Reparto de notas por tramos de 10 puntos"
                            :marcas="[
                                ['posicion' => $quiz['porcentaje'], 'texto' => 'media '.$quiz['porcentaje'].'%', 'tono' => 'acento'],
                                ['posicion' => $quiz['corte'], 'texto' => 'corte '.$quiz['corte'].'%', 'tono' => 'tinta', 'fila' => $cerca ? 1 : 0],
                            ]" />
                    </section>
                @endif
            </div>

            {{-- ============================================ preguntas
                 El indice va DESPUES de la lista en el HTML: en movil se pega
                 abajo, y un sticky bottom solo se pega si su sitio natural
                 queda por debajo de la pantalla. En escritorio la rejilla lo
                 sube a la columna de la izquierda y se pega arriba. --}}
            {{-- minmax(0,1fr) y no 1fr: la fila del indice en movil no parte linea,
                 y con 1fr la columna crecia hasta su ancho entero (1284px) y
                 arrastraba las tarjetas fuera de la pantalla. --}}
            <div class="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[13rem_minmax(0,1fr)]">
                <ol class="aparece-lista space-y-4 lg:col-start-2 lg:row-start-1">
                    @foreach($stats as $position => $stat)
                        @php
                            $typeLabel = $questionTypes[$stat['kind']] ?? $stat['kind'];
                            $n = (int) $stat['total_responses'];
                            $filas = $stat['data'] ?? [];

                            // Lo mas elegido en palabras. En empate se dice que
                            // es empate: nombrar solo a la primera mentiria.
                            $resumen = null;
                            if ($stat['forma'] === 'barras' && $n > 0 && ($stat['unidad'] ?? null) !== 'pts') {
                                $tope = max(array_column($filas, 'count') ?: [0]);
                                $ganadoras = array_values(array_filter($filas, fn ($f) => $f['count'] === $tope && $tope > 0));
                                if (count($ganadoras) === 1) {
                                    $resumen = 'Lo más elegido: «'.$ganadoras[0]['label'].'», '.$decimal($ganadoras[0]['percentage']).'%';
                                } elseif (count($ganadoras) > 1) {
                                    $resumen = 'Empate entre '.count($ganadoras).' opciones con '.$tope.' cada una';
                                }
                            }

                            $filtraEsta = $filtro->respuestaBloque !== null && $filtro->respuestaBloque === $stat['block_id'];
                        @endphp

                        <li id="pregunta-{{ $stat['index'] }}" data-pregunta class="card scroll-mt-32 p-4 sm:p-5">
                            <div class="flex items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <p class="flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                                        <span class="font-mono tabular-nums text-slate-700">{{ $position + 1 }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ $typeLabel }}</span>
                                        {{-- En movil la cifra va aqui y no en su columna: la
                                             columna le robaba ancho al titulo y lo partia en
                                             una linea mas en cada tarjeta. --}}
                                        <span class="tabular-nums sm:hidden">· {{ $n }} {{ $n === 1 ? 'respuesta' : 'respuestas' }}</span>
                                        @if($filtraEsta)
                                            <span class="badge-primary py-0.5">Filtrando por «{{ $filtro->respuestaValor }}»</span>
                                        @endif
                                    </p>
                                    <h2 class="mt-1 text-base font-semibold leading-snug text-slate-950">{{ $stat['question'] }}</h2>
                                    @if($resumen)
                                        <p class="mt-0.5 text-sm text-slate-500">{{ $resumen }}</p>
                                    @endif
                                </div>
                                <p class="hidden shrink-0 text-right leading-tight sm:block">
                                    <span class="cuenta block text-xl font-semibold tabular-nums text-slate-950" data-hasta="{{ $n }}">{{ $n }}</span>
                                    <span class="text-xs text-slate-500">{{ $n === 1 ? 'respuesta' : 'respuestas' }}</span>
                                </p>
                            </div>

                            <div class="mt-4">
                                @if($n === 0)
                                    <p class="rounded-md border border-dashed border-slate-300 px-4 py-3 text-sm text-slate-500">
                                        {{ $filtrado ? 'Nadie la respondió entre las respuestas filtradas.' : 'Todavía nadie respondió esta pregunta.' }}
                                    </p>
                                @elseif($stat['forma'] === 'barras')
                                    <x-grafica.barras :filas="$filas" :total="$n" :unidad="$stat['unidad'] ?? null" />
                                @elseif($stat['forma'] === 'histograma')
                                    @php
                                        $cuantos = count($filas);
                                        $saltoEje = max(1, (int) ceil($cuantos / 12));
                                        $columnas = [];
                                        foreach ($filas as $i => $f) {
                                            $columnas[] = [
                                                'etiqueta' => $f['label'],
                                                'corta' => ($i % $saltoEje === 0 || $i === $cuantos - 1) ? $f['label'] : '',
                                                'n' => $f['count'],
                                                'pista' => $f['label'].': '.$f['count'].' '.($f['count'] === 1 ? 'respuesta' : 'respuestas').' · '.$decimal($f['percentage']).'%',
                                                'href' => $f['href'] ?? null,
                                            ];
                                        }
                                        // La media se marca en su sitio del eje, entre
                                        // columnas si cae entre dos valores.
                                        $posMedia = $cuantos > 0
                                            ? (($stat['average'] - $stat['min']) + 0.5) / $cuantos * 100
                                            : 0;
                                    @endphp
                                    <div class="flex items-end gap-4">
                                        <div class="w-20 shrink-0 sm:w-28">
                                            @if(isset($stat['nps']))
                                                <p class="label-eyebrow">NPS</p>
                                                <p class="mt-1 text-3xl font-semibold tabular-nums text-slate-950">{{ $stat['nps'] > 0 ? '+' : '' }}{{ $stat['nps'] }}</p>
                                                <p class="mt-1 text-xs text-slate-500">media {{ $decimal($stat['average']) }}</p>
                                            @else
                                                <p class="label-eyebrow">Media</p>
                                                <p class="mt-1 text-3xl font-semibold tabular-nums text-slate-950">{{ $decimal($stat['average']) }}</p>
                                                <p class="mt-1 text-xs text-slate-500">de {{ $stat['min'] }} a {{ $stat['max'] }}</p>
                                            @endif
                                        </div>
                                        <x-grafica.columnas class="min-w-0 flex-1" alto="h-24" :columnas="$columnas"
                                            :descripcion="'Reparto de respuestas de '.$stat['min'].' a '.$stat['max']"
                                            :marcas="[['posicion' => $posMedia, 'texto' => 'media '.$decimal($stat['average']), 'tono' => 'acento']]" />
                                    </div>
                                @else
                                    @php
                                        $primeras = array_slice($filas, 0, 3);
                                        $resto = array_slice($filas, 3);
                                    @endphp
                                    <ul class="divide-y divide-slate-100 border-y border-slate-100">
                                        @foreach($primeras as $respuesta)
                                            <x-grafica.respuesta-abierta :respuesta="$respuesta" :stat="$stat" :survey="$survey" :es-dueno="$esDueno" />
                                        @endforeach
                                    </ul>

                                    {{-- El resto en la misma tarjeta, sin recargar, y con su
                                         propio scroll: diez respuestas abiertas eran 1344px
                                         de pagina. --}}
                                    @if($resto)
                                        <details class="group mt-2">
                                            <summary class="inline-flex cursor-pointer list-none items-center gap-1 rounded-md py-1 text-sm font-medium text-accent-700 hover:underline [&::-webkit-details-marker]:hidden">
                                                <span class="group-open:hidden">Ver las {{ $n }}</span>
                                                <span class="hidden group-open:inline">Ver solo 3</span>
                                                <svg class="h-3.5 w-3.5 transition-transform duration-150 group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                            </summary>
                                            <ul class="scrollbar-thin mt-1 max-h-96 divide-y divide-slate-100 overflow-y-auto border-b border-slate-100 pr-1">
                                                @foreach($resto as $respuesta)
                                                    <x-grafica.respuesta-abierta :respuesta="$respuesta" :stat="$stat" :survey="$survey" :es-dueno="$esDueno" />
                                                @endforeach
                                            </ul>
                                            @if($stat['truncated'] ?? false)
                                                <p class="mt-2 text-xs text-slate-500">
                                                    Se muestran las primeras {{ count($filas) }} de {{ $n }}.
                                                    @if($esDueno && ($stat['correccion_manual'] ?? false))
                                                        {{-- Aquí no caben todas, y las que faltan son justo las
                                                             que no se podían corregir desde ningún sitio. --}}
                                                        <a href="{{ route('results.corregir', $survey) }}" class="font-semibold text-accent-700 hover:underline">Corregirlas todas</a>
                                                    @else
                                                        El CSV las trae todas.
                                                    @endif
                                                </p>
                                            @endif
                                        </details>
                                    @endif
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>

                @if(count($stats) > 1)
                    <nav aria-label="Ir a una pregunta"
                         class="sticky bottom-0 z-20 -mx-4 border-t border-slate-200 bg-slate-50 px-4 py-2 sm:-mx-6 sm:px-6 lg:top-28 lg:bottom-auto lg:col-start-1 lg:row-start-1 lg:mx-0 lg:self-start lg:border-0 lg:bg-transparent lg:p-0">
                        <p class="label-eyebrow hidden lg:block">Preguntas</p>
                        <ol class="scrollbar-thin flex gap-1 overflow-x-auto lg:mt-2 lg:flex-col lg:overflow-visible" data-indice>
                            @foreach($stats as $position => $stat)
                                <li class="shrink-0">
                                    <a href="#pregunta-{{ $stat['index'] }}"
                                       class="flex items-baseline gap-2 rounded-md border-l-2 border-transparent px-2 py-1.5 text-sm text-slate-600 transition-colors duration-150 hover:bg-white hover:text-slate-900 aria-[current=true]:border-accent-600 aria-[current=true]:bg-white aria-[current=true]:text-slate-950">
                                        <span class="font-mono text-xs tabular-nums text-slate-500">{{ $position + 1 }}</span>
                                        <span class="max-w-[11rem] truncate lg:max-w-none lg:whitespace-normal lg:line-clamp-2">{{ $stat['question'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ol>
                    </nav>
                @endif
            </div>

            {{-- En un examen la tabla se dibuja aunque nadie se haya identificado:
                 antes solo aparecía con respuestas registradas, así que en un
                 examen anónimo no se veía la nota de nadie. --}}
            @if($hasRegistered || $quiz)
                <section class="card aparece p-5" aria-labelledby="titulo-personas">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 id="titulo-personas" class="text-base font-semibold text-slate-950">Quiénes respondieron</h2>
                        <p class="text-xs text-slate-500 tabular-nums">{{ $responses->total() }} {{ $responses->total() === 1 ? 'entrega' : 'entregas' }}</p>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $hasRegistered ? 'Personas identificadas que contestaron esta encuesta.' : 'Cada entrega y su nota. Nadie se identificó, así que se numeran por entrega.' }}
                    </p>

                    {{-- Con su propio scroll y la cabecera pegada: cincuenta filas
                         eran dos pantallas de pagina para llegar al final. --}}
                    <div class="scrollbar-thin mt-4 max-h-[28rem] overflow-auto rounded-md border border-slate-100">
                        <table class="w-full text-left text-sm">
                            <thead class="sticky top-0 z-10 bg-slate-100 text-xs text-slate-600">
                                <tr>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Nombre</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Correo</th>
                                    @if($quiz)
                                        <th scope="col" class="px-3 py-2.5 font-medium">Nota</th>
                                    @endif
                                    <th scope="col" class="px-3 py-2.5 font-medium">Fecha</th>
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
                                        <tr class="hover:bg-slate-50">
                                            <td class="px-3 py-2.5 font-semibold text-slate-950">{{ $rName ?? ($rEmail ? '-' : $rAnonimo) }}</td>
                                            <td class="px-3 py-2.5 text-slate-600">{{ $rEmail ?? '-' }}</td>
                                            @if($quiz)
                                                {{-- La nota de cada persona: sin esto la pagina daba el
                                                     promedio del grupo y no habia forma de saber quien
                                                     saco que. --}}
                                                @php
                                                    $pct = $resp->max_score > 0
                                                        ? (int) round($resp->score / $resp->max_score * 100)
                                                        : null;
                                                @endphp
                                                <td class="px-3 py-2.5">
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
                                            <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs tabular-nums text-slate-500">{{ $resp->completed_at ? $resp->completed_at->format('d/m/Y H:i') : '-' }}</td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($responses->hasPages())
                        <div class="mt-4">
                            {{ $responses->links() }}
                        </div>
                    @endif
                </section>
            @endif
        @endif
    @endif

    {{-- ==================================================== ajustes
         Al final y plegados. Iban antes que los datos: quien abria
         resultados atravesaba 936px de formularios para ver una sola
         respuesta. Se abren solos si uno de ellos volvio con un error, que
         si no quedaria escondido. --}}
    @if($esDueno)
        @php
            $conError = $errors->hasAny(['gracias', 'starts_at', 'ends_at', 'email', 'pass_mark', 'show_score', 'show_answers']);
            $ventana = $survey->hasClosed()
                ? 'Cerrada'
                : ($survey->isScheduled() ? 'Abre el '.$survey->starts_at->format('d/m') : ($survey->ends_at ? 'Abierta hasta el '.$survey->ends_at->format('d/m') : 'Sin fecha límite'));
            $partesResumen = array_filter([
                $quiz ? 'Aprueba con '.$quiz['corte'].'%' : null,
                ! empty($survey->settings_json['gracias']) ? 'Cierre propio' : 'Cierre por defecto',
                $ventana,
                $colaboradores->isNotEmpty() ? $colaboradores->count().' con acceso' : null,
            ]);
        @endphp
        <details id="ajustes" class="card-flush group scroll-mt-24" @if($conError) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-xl px-5 py-4 hover:bg-slate-50 [&::-webkit-details-marker]:hidden">
                <div class="min-w-0">
                    <h2 class="text-base font-semibold text-slate-950">Ajustes de la encuesta</h2>
                    <p class="mt-0.5 truncate text-sm text-slate-500">{{ implode(' · ', $partesResumen) }}</p>
                </div>
                <svg class="h-4 w-4 shrink-0 text-slate-500 transition-transform duration-150 group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
            </summary>

            <div class="divide-y divide-slate-100 border-t border-slate-100">
                @if($quiz)
                    <section class="px-5 py-5">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <h3 class="text-sm font-semibold text-slate-950">Al terminar el examen</h3>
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

                <section class="px-5 py-5">
                    <h3 class="text-sm font-semibold text-slate-950">Mensaje de cierre</h3>
                    <p class="mt-1 text-sm text-slate-500">
                        Lo que lee la persona justo después de enviar. Es la única pantalla
                        que se lee con atención garantizada: sirve para decir qué pasa ahora.
                    </p>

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

                <section class="px-5 py-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-950">Ventana de respuestas</h3>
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

                <section class="px-5 py-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-950">Compartir resultados</h3>
                            <p class="mt-1 text-sm text-slate-500">
                                Quien agregues podrá ver y exportar las respuestas, pero no editar la encuesta.
                            </p>
                        </div>

                        <form method="POST" action="{{ route('collaborators.store', $survey) }}" class="flex flex-wrap gap-2">
                            @csrf
                            <input type="email" name="email" required placeholder="correo@ejemplo.com"
                                   class="input w-64" value="{{ old('email') }}" aria-label="Correo de la persona">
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
            </div>
        </details>
    @endif
</div>

{{--
    Comportamiento de la barra de filtros e indice. Todo es mejora: sin JS el
    formulario se envia con «Aplicar», los anclas saltan y los desplegables
    son <details> nativos.
--}}
<script>
    (() => {
        const form = document.getElementById('filtros');

        if (form) {
            // Con JS los selects de arriba aplican al cambiar; el boton
            // «Aplicar» sobra y se esconde.
            form.querySelectorAll('[data-sin-js]').forEach((b) => b.remove());

            form.querySelectorAll('[data-envia]').forEach((sel) => {
                sel.addEventListener('change', () => form.requestSubmit());
            });

            // Un atajo de periodo manda sobre las fechas sueltas: si se
            // quedaran en el formulario, viajarian en la URL sin hacer nada.
            const periodo = form.querySelector('[data-periodo]');
            const panel = form.querySelector('[data-desplegable]');

            periodo?.addEventListener('change', () => {
                if (periodo.value === 'personalizado') {
                    panel.open = true;
                    form.querySelector('[data-fecha]')?.focus();
                    return;
                }
                form.querySelectorAll('[data-fecha]').forEach((i) => { i.value = ''; });
                form.requestSubmit();
            });

            // Escribir una fecha es elegir «Fechas concretas»
            form.querySelectorAll('[data-fecha]').forEach((i) => {
                i.addEventListener('change', () => { if (i.value) periodo.value = 'personalizado'; });
            });

            // El panel flotante se cierra al pinchar fuera o con Escape
            document.addEventListener('click', (e) => {
                if (panel?.open && ! panel.contains(e.target)) panel.open = false;
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && panel?.open) {
                    panel.open = false;
                    panel.querySelector('summary')?.focus();
                }
            });
        }

        // Indice: marca la pregunta que se esta leyendo
        const enlaces = new Map(
            [...document.querySelectorAll('[data-indice] a')].map((a) => [a.getAttribute('href').slice(1), a])
        );

        if (enlaces.size && 'IntersectionObserver' in window) {
            const marcar = (id) => {
                enlaces.forEach((a, clave) => a.setAttribute('aria-current', clave === id ? 'true' : 'false'));
                const activo = enlaces.get(id);
                // En movil el indice es una fila con scroll: la activa se
                // trae a la vista sin mover la pagina.
                const fila = activo?.closest('[data-indice]');
                if (activo && fila && fila.scrollWidth > fila.clientWidth) {
                    fila.scrollTo({ left: activo.offsetLeft - 16, behavior: 'smooth' });
                }
            };

            const obs = new IntersectionObserver((entradas) => {
                const visibles = entradas.filter((e) => e.isIntersecting)
                    .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
                if (visibles[0]) marcar(visibles[0].target.id);
            }, { rootMargin: '-20% 0px -60% 0px' });

            document.querySelectorAll('[data-pregunta]').forEach((el) => obs.observe(el));
        }
    })();
</script>
@endsection
