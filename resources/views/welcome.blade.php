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
    $titular = ['Una', 'encuesta', 'que', 'no', 'parece', 'un', 'formulario.'];
@endphp

    {{-- Sin "relative": pisaria el sticky de .pegajoso. Un elemento sticky ya
         sirve de referencia a la barra de avance, que va en absolute. --}}
    <header class="pegajoso z-40 border-b border-slate-200">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
            {{-- En un telefono de 320px el logotipo completo y los dos botones no
                 caben en una fila: ahi va solo el simbolo. --}}
            <a href="{{ route('welcome') }}" aria-label="MetrikBound, inicio" class="shrink-0">
                <x-logo class="h-7 sm:hidden" />
                <x-logo nombre class="hidden w-36 sm:block" />
            </a>
            <nav class="hidden items-center gap-7 text-sm text-slate-600 md:flex" aria-label="Secciones">
                <a href="#como-funciona" class="hover:text-slate-950">Cómo funciona</a>
                <a href="#plantillas" class="hover:text-slate-950">Plantillas</a>
            </nav>
            <div class="flex items-center gap-2">
                <a href="{{ route('login') }}" class="btn-ghost">Entrar</a>
                <a href="{{ route('register') }}" class="btn-primary">Crear cuenta</a>
            </div>
        </div>
        {{-- Cuanto llevas leido. Solo existe donde el navegador sabe atar una
             animacion al scroll; en los demas no se dibuja nada. --}}
        <div class="portada-progreso" aria-hidden="true"></div>
    </header>

    <main>
        {{-- Hero: el titular dice que esto no es un formulario, asi que al lado
             va la prueba — el editor tal cual. --}}
        <section class="relative overflow-hidden">
            <div class="portada-fondo pointer-events-none absolute inset-0" aria-hidden="true"></div>

            <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pb-20 pt-14 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:pb-28 lg:pt-24">
                <div>
                    {{-- Palabra a palabra. El lector de pantalla recibe la frase
                         entera, no siete palabras sueltas. --}}
                    <h1 class="display-title">
                        <span class="sr-only">{{ implode(' ', $titular) }}</span>
                        @foreach($titular as $i => $palabra)
                            <span class="portada-palabra" style="--i: {{ $i }}" aria-hidden="true">{{ $palabra }}</span>
                        @endforeach
                    </h1>
                    <p class="aparece mt-5 max-w-md text-base leading-7 text-slate-600">
                        Coloca cada bloque donde quieras sobre una hoja y comparte el enlace.
                    </p>
                    <div class="aparece mt-8 flex flex-col gap-3 sm:flex-row">
                        <a href="{{ route('register') }}" class="btn-primary">Crear mi primera encuesta <span class="portada-flecha" aria-hidden="true">→</span></a>
                        <a href="#como-funciona" class="btn-secondary">Cómo funciona</a>
                    </div>
                    <ul class="aparece-lista mt-10 flex flex-wrap gap-x-8 gap-y-3 text-sm">
                        <li><span class="cuenta font-mono text-slate-950" data-hasta="{{ $totalPlantillas }}">{{ $totalPlantillas }}</span> <span class="text-slate-500">plantillas listas</span></li>
                        <li><span class="cuenta font-mono text-slate-950" data-hasta="{{ $totalBloques }}">{{ $totalBloques }}</span> <span class="text-slate-500">tipos de bloque</span></li>
                        <li class="text-slate-500">exámenes con nota automática</li>
                    </ul>
                </div>

                {{-- Decorativo: lo describe el texto de al lado. Aqui pasa lo que
                     hace el producto, en orden: un bloque llega a su sitio y la
                     regla lo mide, se elige una opcion, se escribe una respuesta,
                     y despues todo queda flotando en calma. --}}
                <div class="aparece portada-editor" aria-hidden="true">
                    <div class="portada-barra">
                        <span class="h-4 w-4 rounded-sm bg-accent-600"></span>
                        <span class="truncate">Satisfacción del cliente</span>
                        <span class="ml-auto font-mono text-[10.5px] uppercase tracking-[.06em] text-accent-400">Guardado</span>
                    </div>
                    <div class="portada-cuerpo">
                        <div class="portada-rail"><span></span><span></span><span></span><span></span></div>
                        <div class="portada-mesa">
                            <div class="portada-regla"></div>
                            <div class="portada-regla-v"></div>
                            <div class="portada-eco"></div>

                            <div class="portada-hoja">
                                <div class="flex items-center justify-between bg-slate-900 px-5 py-4 text-white">
                                    <span class="text-[15px] font-semibold">Satisfacción del cliente</span>
                                    <span class="rounded-full bg-white px-2.5 py-1 text-[9px] font-semibold tracking-[.1em] text-slate-900">CLIENTES</span>
                                </div>

                                <div class="px-5 pt-5">
                                    <div class="flex items-baseline gap-2">
                                        <span class="font-mono text-lg text-slate-300">01</span>
                                        <p class="text-[13px] font-semibold">¿Cómo calificarías la atención recibida?</p>
                                    </div>
                                    <div class="mt-3 flex gap-1.5">
                                        @foreach([1, 2, 3, 4, 5] as $n)
                                            <span class="grid h-8 flex-1 place-items-center rounded-md border text-xs {{ $n === 4 ? 'portada-elige border-accent-600 bg-accent-50 text-slate-950' : 'border-slate-200 text-slate-500' }}">{{ $n }}</span>
                                        @endforeach
                                    </div>
                                </div>

                                <div class="portada-seleccion mx-5 mt-6 w-[62%]">
                                    <i></i><i></i><i></i><i></i>
                                    <div class="flex items-baseline gap-2">
                                        <span class="font-mono text-lg text-slate-300">02</span>
                                        <p class="text-[13px] font-semibold">¿Volverías a comprarnos?</p>
                                    </div>
                                    <div class="mt-3 grid grid-cols-2 gap-1.5 text-xs">
                                        <span class="rounded-md border border-slate-200 py-2 text-center">Sí</span>
                                        <span class="rounded-md border border-slate-200 py-2 text-center">No</span>
                                    </div>
                                    <svg class="portada-cursor" viewBox="0 0 24 24" fill="#141c1e" stroke="#fff" stroke-width="1.5" stroke-linejoin="round">
                                        <path d="M4 3l15 7-6.5 2L10 19z"/>
                                    </svg>
                                </div>

                                <div class="px-5 pt-6">
                                    <div class="flex items-baseline gap-2">
                                        <span class="font-mono text-lg text-slate-300">03</span>
                                        <p class="text-[13px] font-semibold">¿Qué deberíamos mejorar?</p>
                                    </div>
                                    <div class="mt-3 rounded-md border border-slate-200 px-3 py-3 text-xs text-slate-700">
                                        <span class="portada-escribe">Que los envíos lleguen antes.</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Tres tarjetas, una linea cada una. La pieza que se anima es la
             explicacion; el texto solo le pone nombre. --}}
        <section id="como-funciona" class="scroll-mt-20 border-t border-slate-200 bg-white">
            <div class="mx-auto max-w-6xl px-4 py-20 sm:px-6">
                <h2 class="aparece text-center text-3xl font-semibold tracking-[-0.02em] sm:text-4xl">Diseña. Califica. Entiende.</h2>

                <div class="aparece-lista mt-12 grid gap-5 md:grid-cols-3">
                    {{-- Diseñar: un bloque llega y se alinea; la guia se dibuja al encajar --}}
                    <div class="card alza">
                        <div class="relative h-40 rounded-lg bg-slate-900 p-4" aria-hidden="true">
                            <div class="relative h-full rounded-sm bg-white p-3">
                                <div class="portada-guia absolute bottom-0 left-[22px] top-0 border-l border-dashed border-accent-600"></div>
                                <div class="ml-2 h-9 rounded border border-slate-200"></div>
                                <div class="portada-alinea ml-2 mt-3 h-9 w-4/5 rounded border border-slate-200 outline outline-[1.5px] outline-offset-2 outline-accent-600"></div>
                                <p class="portada-alinea-texto mt-3 text-right font-mono text-[10px] text-accent-700">alineado</p>
                            </div>
                        </div>
                        <h3 class="mt-5 text-base font-semibold">Diseña</h3>
                        <p class="mt-1 text-sm text-slate-600">Cada bloque donde tú lo pongas, sobre una hoja real.</p>
                    </div>

                    {{-- Calificar: el anillo se llena y las marcas aparecen una a una --}}
                    <div class="card alza">
                        <div class="flex h-40 items-center gap-4 rounded-lg bg-slate-50 p-4" aria-hidden="true">
                            <div class="portada-anillo grid h-20 w-20 flex-none place-items-center rounded-full">
                                <div class="grid h-16 w-16 place-items-center rounded-full bg-white font-mono text-base"><span><span class="cuenta" data-hasta="75">75</span>%</span></div>
                            </div>
                            <ul class="space-y-2 text-xs text-slate-700">
                                <li class="flex items-center gap-2"><span class="portada-marca bg-ok-600" style="--i: 0">✓</span>París</li>
                                <li class="flex items-center gap-2"><span class="portada-marca bg-ok-600" style="--i: 1">✓</span>Portugal</li>
                                <li class="flex items-center gap-2"><span class="portada-marca bg-accent-700" style="--i: 2">✕</span>7</li>
                                <li class="flex items-center gap-2"><span class="portada-marca bg-white text-slate-600 ring-[1.5px] ring-inset ring-slate-500" style="--i: 3">…</span>el Nilo</li>
                            </ul>
                        </div>
                        <h3 class="mt-5 text-base font-semibold">Califica</h3>
                        <p class="mt-1 text-sm text-slate-600">La nota sale sola; lo dudoso te lo pasa a ti.</p>
                    </div>

                    {{-- Entender: barras que crecen y la tasa que cuenta --}}
                    <div class="card alza">
                        <div class="h-40 rounded-lg bg-slate-50 p-4" aria-hidden="true">
                            <div class="space-y-2">
                                @foreach([90, 60, 60, 30] as $ancho)
                                    <span class="block h-2.5 rounded-full bg-slate-200">
                                        <span class="crece-x block h-full rounded-full bg-slate-800" style="width: {{ $ancho }}%"></span>
                                    </span>
                                @endforeach
                            </div>
                            <p class="mt-5 font-mono text-2xl"><span class="cuenta" data-hasta="77">77</span>%</p>
                            <p class="text-xs text-slate-500">de quienes abrieron, respondieron</p>
                        </div>
                        <h3 class="mt-5 text-base font-semibold">Entiende</h3>
                        <p class="mt-1 text-sm text-slate-600">Filtra por mes, temporada o día y mira qué cambia.</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- Plantillas en una cinta que pasa sola y se para al pasar el raton.
             Con menos movimiento pedido es una fila que se envuelve. La copia
             solo existe para cerrar el bucle y no la lee el lector de pantalla. --}}
        <section id="plantillas" class="scroll-mt-20 overflow-hidden border-t border-slate-200 py-20">
            <div class="aparece mx-auto flex max-w-6xl flex-wrap items-end justify-between gap-4 px-4 sm:px-6">
                <h2 class="text-3xl font-semibold tracking-[-0.02em] sm:text-4xl">{{ $totalPlantillas }} plantillas para empezar</h2>
                <a href="{{ route('register') }}" class="btn-secondary">Usar una <span class="portada-flecha" aria-hidden="true">→</span></a>
            </div>

            <div class="portada-cinta mt-10 px-4">
                <div class="portada-cinta-pista">
                    @foreach([false, true] as $copia)
                        @foreach($plantillas as $t)
                            <a href="{{ route('register') }}" class="card alza block w-64 shrink-0 p-5"
                               @if($copia) data-copia aria-hidden="true" tabindex="-1" @endif>
                                <span class="badge-gray">{{ $t['tag'] ?? 'Plantilla' }}</span>
                                <p class="mt-3 text-sm font-semibold text-slate-950">{{ $t['title'] }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ count($t['questions'] ?? []) }} preguntas</p>
                            </a>
                        @endforeach
                    @endforeach
                </div>
            </div>
        </section>

        <section class="bg-slate-950 text-white">
            <div class="aparece mx-auto flex max-w-6xl flex-col items-start justify-between gap-6 px-4 py-16 sm:px-6 md:flex-row md:items-center">
                <h2 class="text-3xl font-semibold tracking-[-0.02em]">Tu primera encuesta, en dos minutos.</h2>
                <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-white px-5 text-sm font-semibold text-slate-950 transition hover:bg-slate-100">Crear cuenta <span class="portada-flecha" aria-hidden="true">→</span></a>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-8 text-sm text-slate-500 sm:px-6">
            <x-logo class="h-6" />
            <p>© {{ now()->year }} MetrikBound</p>
            <div class="flex gap-5">
                <a href="{{ route('login') }}" class="hover:text-slate-950">Entrar</a>
                <a href="{{ route('register') }}" class="hover:text-slate-950">Crear cuenta</a>
            </div>
        </div>
    </footer>
</body>
</html>
