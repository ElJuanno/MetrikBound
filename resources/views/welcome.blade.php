<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MetrikBound | Encuestas y exámenes que no parecen formularios</title>
    <meta name="description" content="Diseña encuestas y exámenes sobre una hoja A4, colocando cada bloque donde quieras. Nota automática y resultados que se entienden.">
    {{-- SVG primero para quien lo soporta; los PNG son el respaldo, y el de
         iOS tiene que ser PNG si o si porque ahi el SVG se ignora. --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-metrikbound.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    {{-- Un <meta> solo acepta un literal: no hay clase ni var() que valga.
         El valor es el del cromo (--ink, slate-950). --}}
    <meta name="theme-color" content="#141c1e">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="text-slate-950 antialiased">
@php
    // Cifras de verdad, no escritas a mano: la portada decia "10 plantillas"
    // cuando ya habia 11 y "45 tipos de bloque" cuando la paleta tiene 52.
    $plantillas = \App\Http\Controllers\SurveyController::availableTemplates();
    $totalPlantillas = count($plantillas);
    $totalBloques = substr_count(
        (string) @file_get_contents(resource_path('js/builder/catalog.js')),
        '{ kind: '
    );

    // La entrega de ejemplo de «Califica» sale de la plantilla de examen del
    // catalogo: sus preguntas, sus puntos y una nota que cuadra con ellos.
    // Una persona acierta todo menos la de opcion desplegable y deja el
    // texto libre por corregir. Si la plantilla cambia, la cuenta cambia
    // con ella; el anillo de "75%" que habia antes no cuadraba con nada.
    $examen = $plantillas['examen_conocimientos'] ?? ['title' => 'Examen de conocimientos', 'questions' => []];
    $preguntasExamen = $examen['questions'] ?? [];
    $puntos = fn ($q) => (int) ($q['points'] ?? 0);
    $acertada = $preguntasExamen[0] ?? ['label' => '¿Cuál es la capital de Australia?', 'points' => 2, 'correct' => 'Camberra'];
    $fallada = collect($preguntasExamen)->firstWhere('kind', 'q_select') ?? ['label' => '¿En qué año pisó la Luna el primer ser humano?', 'points' => 2, 'options' => ['1961']];
    $porCorregir = collect($preguntasExamen)->firstWhere('kind', 'q_text') ?? ['label' => '¿Por qué flota el hielo?', 'points' => 3];
    $puntosExamen = array_sum(array_map($puntos, $preguntasExamen)) ?: 14;
    $notaEjemplo = $puntosExamen - $puntos($fallada) - $puntos($porCorregir);
    $respuestaFallada = collect($fallada['options'] ?? [])->first(fn ($o) => $o !== ($fallada['correct'] ?? null)) ?? '1961';
    $restantes = max(0, count($preguntasExamen) - 3);
@endphp

    <header class="pegajoso z-40 border-b border-slate-200">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
            {{-- En un telefono de 320px el logotipo completo y los dos botones no
                 caben en una fila: ahi va solo el simbolo. --}}
            <a href="{{ route('welcome') }}" aria-label="MetrikBound, inicio" class="shrink-0">
                <x-logo class="h-7 sm:hidden" />
                <x-logo nombre class="hidden w-36 sm:block" />
            </a>
            <div class="flex items-center gap-2">
                <a href="{{ route('login') }}" class="btn-ghost">Entrar</a>
                <a href="{{ route('register') }}" class="btn-primary">Crear cuenta</a>
            </div>
        </div>
    </header>

    {{-- data-portada: app.js carga portada.js solo si lo encuentra. Todo lo
         que ese modulo mueve esta ya escrito aqui en su estado final. --}}
    <main data-portada>
        <section class="relative overflow-hidden">
            <div class="portada-fondo pointer-events-none absolute inset-0" aria-hidden="true"></div>

            <div class="relative mx-auto grid max-w-6xl items-center gap-8 px-4 pb-14 pt-8 sm:px-6 sm:pt-12 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:gap-12 lg:pb-24 lg:pt-20">
                <div>
                    {{-- Dos lineas que suben desde su mascara. Es texto normal:
                         el lector de pantalla lo lee de una vez. --}}
                    <h1 class="display-title text-[2rem] sm:text-5xl">
                        <span class="portada-linea" style="--i: 0"><span>Encuestas y <span class="portada-marcada">exámenes<svg class="portada-subraya" viewBox="0 0 200 12" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path pathLength="1" d="M3 8.5C42 4 88 10.5 128 6.5S183 4.5 197 7.5"/></svg></span></span></span>
                        <span class="portada-linea" style="--i: 1"><span>que no parecen formularios.</span></span>
                    </h1>
                    <p class="mt-4 max-w-md text-base leading-7 text-slate-600 sm:mt-5">
                        Coloca cada bloque donde quieras sobre una hoja A4. Las respuestas llegan corregidas y se filtran por fecha.
                    </p>
                    <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3 sm:mt-8">
                        <a href="{{ route('register') }}" class="btn-primary portada-cta w-full sm:w-auto">Crear mi primera encuesta <span class="portada-flecha" aria-hidden="true">→</span></a>
                        {{-- Solo si Google esta configurado: sin GOOGLE_CLIENT_ID la redireccion sale sin
                             client_id y Google responde con un error 400. El boton mandaba a todo el
                             mundo a una pagina de error. --}}
                        @if(config('services.google.client_id'))
                        <a href="{{ route('auth.google') }}" class="text-sm font-medium text-slate-700 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">o continúa con Google</a>
                        @endif
                    </div>
                    {{-- Las dos unicas cifras de la pagina, y las dos salen del
                         catalogo. portada.js las hace rodar como un contador;
                         sin JS se leen tal cual. --}}
                    <p class="mt-6 font-mono text-[13px] text-slate-500 sm:mt-8">
                        <span class="portada-odometro text-slate-950">{{ $totalPlantillas }}</span> plantillas listas
                        <span aria-hidden="true">·</span>
                        <span class="portada-odometro text-slate-950">{{ $totalBloques }}</span> tipos de bloque
                    </p>
                </div>

                <x-portada.editor />
                </div>
            </div>
        </section>

        {{-- «Diseña. Califica. Entiende.» es el indice. Sin JS son tres anclas
             y las tres escenas se ven una al lado de otra; portada.js las
             convierte en pestanas que avanzan solas mientras la seccion se ve. --}}
        <section id="como-funciona" class="scroll-mt-20 border-t border-slate-200 bg-white">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20" data-portada-pasos>
                <h2 class="sr-only">Cómo funciona</h2>
                <div class="portada-indice flex flex-wrap gap-x-5 gap-y-1 text-3xl font-semibold tracking-[-0.02em] sm:text-4xl">
                    <a href="#paso-disena" class="portada-pestana">Diseña.</a>
                    <a href="#paso-califica" class="portada-pestana">Califica.</a>
                    <a href="#paso-entiende" class="portada-pestana">Entiende.</a>
                </div>

                <div class="portada-escenario mt-10 grid gap-8 md:grid-cols-3">
                    {{-- Diseñar: el bloque sale de la paleta y encaja en la guia --}}
                    <figure id="paso-disena" class="portada-paso">
                        <div class="portada-mesita" aria-hidden="true">
                            <div class="portada-paleta">
                                <span class="es-origen"></span><span></span><span></span>
                            </div>
                            <div class="portada-hojita p-3.5">
                                <div class="portada-guia"></div>
                                <div class="portada-bloque">
                                    <i class="w-2/5"></i><i class="w-4/5"></i>
                                </div>
                                <div class="portada-bloque portada-alinea mt-3 w-4/5">
                                    <i class="w-1/2"></i>
                                    <span class="mt-2 grid grid-cols-3 gap-1"><b></b><b></b><b></b></span>
                                </div>
                                <p class="portada-alinea-texto mt-3 text-right font-mono text-[10px] text-slate-500">x 24 · y 96</p>
                            </div>
                        </div>
                        <figcaption class="portada-pie-paso">Cada bloque donde tú lo pongas, sobre una hoja A4.</figcaption>
                    </figure>

                    {{-- Calificar: una entrega de la plantilla de examen, con sus cuentas --}}
                    <figure id="paso-califica" class="portada-paso">
                        <div class="portada-mesita" aria-hidden="true">
                            <div class="portada-hojita">
                                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                                    <span class="text-[13px] font-semibold">{{ $examen['title'] }}</span>
                                    <span class="portada-nota whitespace-nowrap font-mono text-[13px] tabular-nums"><span class="text-slate-950">{{ $notaEjemplo }}</span><span class="text-slate-500"> / {{ $puntosExamen }} pts</span></span>
                                </div>
                                <ol class="divide-y divide-slate-100 text-xs">
                                    <li class="flex items-start gap-3 px-4 py-2.5">
                                        <svg class="portada-trazo mt-0.5 h-4 w-4 flex-none text-ok-600" viewBox="0 0 20 20" style="--i: 0"><path pathLength="1" d="M4 10.5l4 4 8-9"/></svg>
                                        <span class="min-w-0"><span class="block font-medium">{{ $acertada['label'] }}</span><span class="text-slate-600">{{ is_array($acertada['correct'] ?? null) ? implode(', ', $acertada['correct']) : ($acertada['correct'] ?? '') }}</span></span>
                                        <span class="ml-auto whitespace-nowrap font-mono text-slate-500">{{ $puntos($acertada) }}/{{ $puntos($acertada) }}</span>
                                    </li>
                                    <li class="flex items-start gap-3 px-4 py-2.5">
                                        <svg class="portada-trazo mt-0.5 h-4 w-4 flex-none text-accent-600" viewBox="0 0 20 20" style="--i: 1"><path pathLength="1" d="M5.5 5l9 10"/><path pathLength="1" d="M14.5 5.5l-9 9"/></svg>
                                        <span class="min-w-0"><span class="block font-medium">{{ $fallada['label'] }}</span><span class="text-slate-600">{{ $respuestaFallada }}</span></span>
                                        <span class="ml-auto whitespace-nowrap font-mono text-slate-500">0/{{ $puntos($fallada) }}</span>
                                    </li>
                                    <li class="flex items-start gap-3 px-4 py-2.5">
                                        <span class="portada-pendiente mt-0.5 h-4 w-4 flex-none rounded-full border-[1.5px] border-dashed border-slate-500"></span>
                                        <span class="min-w-0"><span class="block font-medium">{{ $porCorregir['label'] }}</span><span class="text-slate-600">«Porque al congelarse ocupa más espacio.»</span></span>
                                        <span class="ml-auto whitespace-nowrap font-mono text-slate-500">?/{{ $puntos($porCorregir) }}</span>
                                    </li>
                                </ol>
                                <p class="border-t border-slate-100 px-4 py-2.5 text-xs text-slate-500">Y {{ $restantes }} preguntas más, todas bien.</p>
                            </div>
                        </div>
                        <figcaption class="portada-pie-paso">La nota sale sola; lo dudoso te lo pasa a ti.</figcaption>
                    </figure>

                    {{-- Entender: se elige un filtro y las barras se redistribuyen --}}
                    <figure id="paso-entiende" class="portada-paso">
                        <div class="portada-mesita" aria-hidden="true">
                            <div class="portada-hojita p-4">
                                <div class="flex flex-wrap gap-1.5 text-[11px]">
                                    <span class="portada-chip">Todo el tiempo</span>
                                    <span class="portada-chip es-elegido">Últimos 30 días</span>
                                    <span class="portada-chip">Primavera</span>
                                </div>
                                <p class="mt-4 text-[13px] font-semibold">¿Cómo calificarías la atención recibida?</p>
                                <div class="mt-3 space-y-2">
                                    @foreach([5 => [.45, .85], 4 => [.6, .55], 3 => [.5, .3], 2 => [.3, .14], 1 => [.22, .08]] as $nota => [$antes, $despues])
                                        <div class="flex items-center gap-2">
                                            <span class="w-3 font-mono text-[11px] text-slate-500">{{ $nota }}</span>
                                            <span class="portada-carril"><span class="portada-barra-r" style="--i: {{ $loop->index }}; --antes: {{ $antes }}; --despues: {{ $despues }}"></span></span>
                                        </div>
                                    @endforeach
                                </div>
                                <p class="mt-3 text-right font-mono text-[10px] text-slate-500">Ejemplo</p>
                            </div>
                        </div>
                        <figcaption class="portada-pie-paso">Filtra por fecha, temporada o día de la semana y mira qué cambia.</figcaption>
                    </figure>
                </div>
            </div>
        </section>

        {{-- Cuatro plantillas quietas: se eligen de un vistazo. La miniatura
             dibuja una raya por pregunta real, y al pasar el raton la hoja
             queda seleccionada como en el lienzo. --}}
        <section id="plantillas" class="scroll-mt-20 border-t border-slate-200 py-16 lg:py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <h2 class="text-3xl font-semibold tracking-[-0.02em] sm:text-4xl">Empieza por una plantilla</h2>

                <div class="aparece-lista mt-8 grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-5">
                    @foreach(array_slice($plantillas, 0, 4, true) as $t)
                        <a href="{{ route('register') }}" class="card alza portada-plantilla block p-4">
                            <span class="portada-mini" aria-hidden="true">
                                <span class="portada-mini-banda"></span>
                                @foreach(range(1, max(1, min(count($t['questions'] ?? []), 7))) as $q)
                                    <i></i>
                                @endforeach
                                <b></b><b></b><b></b><b></b>
                            </span>
                            <span class="mt-4 block text-sm font-semibold text-slate-950">{{ $t['title'] }}</span>
                            <span class="mt-1 block text-xs text-slate-500">{{ count($t['questions'] ?? []) }} preguntas @if(! empty($t['examen']))· <span class="text-accent-700">se califica sola</span>@endif</span>
                        </a>
                    @endforeach
                </div>

                <div class="mt-10 flex flex-col items-start gap-4 border-t border-slate-200 pt-8 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-lg text-slate-700">O empieza con la hoja en blanco.</p>
                    <a href="{{ route('register') }}" class="btn-primary portada-cta">Crear mi primera encuesta <span class="portada-flecha" aria-hidden="true">→</span></a>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-8 sm:px-6">
            <x-logo class="h-6" />
            <p class="font-mono text-xs text-slate-500">© {{ now()->year }} MetrikBound · Hoja A4, 210 × 297 mm</p>
        </div>
    </footer>
</body>
</html>
