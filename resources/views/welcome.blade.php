<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MetrikBound | Encuestas claras para tomar decisiones</title>
    {{-- SVG primero para quien lo soporta; los PNG son el respaldo, y el de
         iOS tiene que ser PNG si o si porque ahi el SVG se ignora. --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-metrikbound.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    {{-- Un <meta> solo acepta un literal: no hay clase ni var() que valga.
         El valor es el del cromo (--ink, slate-950). Antes era un azul
         (#2f6feb) que ya no existe en ninguna escala del producto. --}}
    <meta name="theme-color" content="#141c1e">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="text-slate-950 antialiased">
    <header class="sticky top-0 z-40 border-b border-slate-200 bg-white/90 backdrop-blur">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 sm:px-6 lg:px-8">
            <a href="{{ route('welcome') }}" class="flex items-center gap-3">
                <x-logo nombre class="w-36" />
            </a>
            <nav class="hidden items-center gap-6 text-sm font-semibold text-slate-600 md:flex">
                <a href="#producto" class="hover:text-slate-950">Producto</a>
                <a href="#plantillas" class="hover:text-slate-950">Plantillas</a>
                <a href="#flujo" class="hover:text-slate-950">Flujo</a>
            </nav>
            <div class="flex items-center gap-2">
                <a href="{{ route('login') }}" class="btn-secondary px-4 py-2">Entrar</a>
                <a href="{{ route('register') }}" class="btn-primary px-4 py-2">Crear cuenta</a>
            </div>
        </div>
    </header>

    <main>
        <section class="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-[minmax(0,1fr)_500px] lg:px-8 lg:py-20">
            <div class="flex flex-col justify-center">
                <div class="page-kicker w-fit">
                    <span class="h-2 w-2 rounded-full bg-slate-400"></span>
                    Encuestas con diseño propio
                </div>
                <h1 class="display-title mt-5">
                    Una encuesta que no parece un formulario.
                </h1>
                <p class="mt-5 max-w-xl text-base leading-7 text-slate-600">
                    Acomoda cada bloque donde quieras sobre la hoja, elige tamaño y márgenes,
                    y comparte un enlace. Lo que armas es lo que ve quien responde.
                </p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('register') }}" class="btn-primary">Crear mi primera encuesta</a>
                    <a href="{{ route('login') }}" class="btn-secondary">Ya tengo cuenta</a>
                </div>
            </div>

            <div class="card p-4">
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                        <div>
                            <p class="label-eyebrow">Encuesta activa</p>
                            <p class="mt-1 font-semibold text-slate-950">Satisfaccion del cliente</p>
                        </div>
                        <span class="badge-gray">Publicada</span>
                    </div>

                    <div class="mt-4 space-y-3 rounded-lg bg-white p-4">
                        <p class="text-sm font-semibold text-slate-900">1. Que tan fácil fue completar tu compra?</p>
                        <div class="grid grid-cols-5 gap-2">
                            @foreach([1,2,3,4,5] as $score)
                                <div class="flex h-10 items-center justify-center rounded-lg border {{ $score === 4 ? 'border-slate-300 bg-slate-50 text-slate-700' : 'border-slate-200 bg-white text-slate-500' }} text-sm font-semibold">{{ $score }}</div>
                            @endforeach
                        </div>
                        <p class="pt-3 text-sm font-semibold text-slate-900">2. Que deberiamos mejorar?</p>
                        <div class="h-24 rounded-lg border border-slate-200 bg-slate-50"></div>
                    </div>

                    <div class="mt-4 grid grid-cols-3 gap-3">
                        <div class="rounded-lg bg-white p-3">
                            <p class="text-xs text-slate-500">Respuestas</p>
                            <p class="mt-1 text-2xl font-semibold">128</p>
                        </div>
                        <div class="rounded-lg bg-white p-3">
                            <p class="text-xs text-slate-500">Promedio</p>
                            <p class="mt-1 text-2xl font-semibold">4.6</p>
                        </div>
                        <div class="rounded-lg bg-white p-3">
                            <p class="text-xs text-slate-500">Tiempo</p>
                            <p class="mt-1 text-2xl font-semibold">3m</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="plantillas" class="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
            @php
                $homeTemplates = collect(\App\Http\Controllers\SurveyController::availableTemplates())
                    ->only(['customer_satisfaction', 'event_registration', 'product_feedback', 'market_research', 'course_evaluation', 'post_purchase']);
            @endphp

            <div class="grid gap-8 lg:grid-cols-[430px_minmax(0,1fr)] lg:items-start">
                <div class="lg:sticky lg:top-24">
                    <div class="page-kicker">Plantillas personalizadas</div>
                    <h2 class="mt-4 text-3xl font-semibold leading-tight tracking-[-0.02em] text-slate-950 sm:text-4xl">
                        Prueba nuestras plantillas listas para adaptar.
                    </h2>
                    <p class="mt-4 text-base leading-8 text-slate-600">
                        Empieza con estructuras reales para clientes, eventos, producto, mercado, cursos y post-compra. Cada plantilla ya trae preguntas y opciones listas para editar en el builder.
                    </p>
                    <div class="mt-7 flex flex-col gap-3 sm:flex-row lg:flex-col xl:flex-row">
                        <a href="{{ route('register') }}" class="btn-primary">Usar una plantilla</a>
                        <a href="{{ route('login') }}" class="btn-secondary">Ver plantillas</a>
                    </div>

                    <div class="mt-8 card">
                        <p class="label-eyebrow">Incluyen</p>
                        <div class="mt-4 grid grid-cols-3 gap-3">
                            <div>
                                <p class="text-2xl font-semibold text-slate-950">10</p>
                                <p class="mt-1 text-xs font-semibold text-slate-500">plantillas</p>
                            </div>
                            <div>
                                <p class="text-2xl font-semibold text-slate-950">60+</p>
                                <p class="mt-1 text-xs font-semibold text-slate-500">preguntas</p>
                            </div>
                            <div>
                                <p class="text-2xl font-semibold text-slate-950">1 clic</p>
                                <p class="mt-1 text-xs font-semibold text-slate-500">para crear</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid gap-5 md:grid-cols-2">
                    @foreach($homeTemplates as $template)
                        {{-- El color no identificaba nada: cada plantilla traia
                             un hexadecimal propio del catalogo (diez tonos que
                             no pertenecen a ninguna escala) para tenir el
                             cuadro del icono y una mancha decorativa en la
                             esquina. Quien identifica la plantilla es su titulo
                             y su icono. --}}
                        <article class="group card alza p-6">
                            <div class="flex items-start justify-between gap-4">
                                <div class="icon-chip h-12 w-12 text-sm font-semibold">
                                    {{ $template['icon'] }}
                                </div>
                                <span class="badge-gray">{{ $template['tag'] }}</span>
                            </div>

                            <h3 class="mt-6 text-base font-semibold text-slate-950">{{ $template['title'] }}</h3>
                            <p class="mt-3 text-sm leading-7 text-slate-600">{{ $template['description'] }}</p>

                            <div class="mt-6 flex items-center justify-between border-t border-slate-100 pt-5">
                                <span class="text-sm font-semibold text-slate-500">{{ count($template['questions']) }} preguntas</span>
                                <span class="text-sm font-semibold text-slate-700 transition group-hover:translate-x-1">Probar</span>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section id="producto" class="border-y border-slate-200 bg-white">
            <div class="mx-auto grid max-w-7xl gap-4 px-4 py-12 sm:px-6 md:grid-cols-3 lg:px-8">
                @foreach([
                    ['title' => 'Lienzo, no formulario', 'desc' => 'Posicionás cada bloque libremente sobre una hoja A4, A3, carta u oficio. Deshacer, alinear, distribuir y zoom, como en un editor de diseño.'],
                    ['title' => '45 tipos de bloque', 'desc' => 'Texto largo, matriz, ranking, NPS, estrellas, archivos, tablas y listas. Con lógica condicional para mostrar preguntas según lo que respondan.'],
                    ['title' => 'Exámenes y resultados', 'desc' => 'Puntaje automático con corrección, promedio y aprobados. Exportás todo a CSV y compartís los resultados sin dar acceso a editar.'],
                ] as $item)
                    <article class="rounded-lg border border-slate-200 bg-slate-50 p-6">
                        <h2 class="text-base font-semibold text-slate-950">{{ $item['title'] }}</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $item['desc'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        <section id="flujo" class="bg-slate-950 px-4 py-20 text-white sm:px-6 lg:px-8">
            <div class="mx-auto max-w-7xl">
                <div class="grid gap-10 lg:grid-cols-[420px_minmax(0,1fr)] lg:items-center">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wide text-accent-300">Flujo simple</p>
                        <h2 class="mt-4 text-3xl font-semibold leading-tight tracking-[-0.02em] sm:text-4xl">
                            De una idea a respuestas listas para decidir.
                        </h2>
                        <p class="mt-5 text-base leading-8 text-slate-300">
                            MetrikBound ordena el proceso completo: eliges una plantilla, publicas el enlace y revisas resultados sin cambiar de herramienta.
                        </p>
                        <a href="{{ route('register') }}" class="mt-7 inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-5 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-slate-100">
                            Empezar el flujo
                        </a>
                    </div>

                    <div class="relative">
                        <div class="absolute left-8 top-12 hidden h-[calc(100%-96px)] w-px bg-white/15 md:block"></div>
                        <div class="space-y-5">
                            @foreach([
                                ['num' => '01', 'title' => 'Elige o crea', 'desc' => 'Parte desde cero o usa una plantilla con preguntas ya pensadas para tu caso.', 'meta' => 'Plantillas listas'],
                                ['num' => '02', 'title' => 'Personaliza y publica', 'desc' => 'Ajusta textos, opciones y acceso. Luego comparte un enlace publico o con registro.', 'meta' => 'Link compartible'],
                                ['num' => '03', 'title' => 'Analiza respuestas', 'desc' => 'Consulta conteos, promedios y respuestas abiertas para entender que esta pasando.', 'meta' => 'Datos claros'],
                            ] as $step)
                                {{-- La profundidad la hace el escalon de
                                     superficie mas el filo de 1px; la sombra
                                     se reserva para lo que de verdad flota. --}}
                                <article class="relative grid gap-4 rounded-lg border border-white/10 bg-white/[0.06] p-5 backdrop-blur sm:grid-cols-[56px_minmax(0,1fr)_150px] sm:items-center">
                                    {{-- El numero va en trazo, no relleno: el
                                         acento marca, no pinta superficies. --}}
                                    <div class="relative z-10 flex h-14 w-14 items-center justify-center rounded-lg border border-accent-400 text-sm font-semibold text-accent-400">
                                        {{ $step['num'] }}
                                    </div>
                                    <div>
                                        <h3 class="text-base font-semibold">{{ $step['title'] }}</h3>
                                        <p class="mt-2 text-sm leading-6 text-slate-300">{{ $step['desc'] }}</p>
                                    </div>
                                    <div class="rounded-lg border border-white/10 bg-slate-950/50 p-4">
                                        {{-- Sobre oscuro el gris del rotulo va al reves --}}
                                        <p class="label-eyebrow text-slate-400">Salida</p>
                                        <p class="mt-2 text-sm font-semibold text-accent-400">{{ $step['meta'] }}</p>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
