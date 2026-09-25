<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MetrikBound | Encuestas y exámenes que no parecen formularios</title>
    <meta name="description" content="Diseña encuestas y exámenes sobre una hoja A4, colocando cada bloque donde quieras. Nota automática, filtros por periodo y resultados que se entienden.">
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
    $destacadas = collect($plantillas)->only([
        'examen_conocimientos', 'customer_satisfaction', 'event_registration',
        'course_evaluation', 'product_feedback', 'post_purchase',
    ]);
@endphp

    <header class="pegajoso z-40 border-b border-slate-200">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
            {{-- En un telefono de 320px el logotipo completo y los dos botones no
                 caben en una fila: ahi va solo el simbolo. --}}
            <a href="{{ route('welcome') }}" aria-label="MetrikBound, inicio" class="shrink-0">
                <x-logo class="h-7 sm:hidden" />
                <x-logo nombre class="hidden w-36 sm:block" />
            </a>
            <nav class="hidden items-center gap-7 text-sm text-slate-600 md:flex" aria-label="Secciones">
                <a href="#disenar" class="hover:text-slate-950">Diseñar</a>
                <a href="#calificar" class="hover:text-slate-950">Calificar</a>
                <a href="#entender" class="hover:text-slate-950">Entender</a>
                <a href="#plantillas" class="hover:text-slate-950">Plantillas</a>
            </nav>
            <div class="flex items-center gap-2">
                <a href="{{ route('login') }}" class="btn-ghost">Entrar</a>
                <a href="{{ route('register') }}" class="btn-primary">Crear cuenta</a>
            </div>
        </div>
    </header>

    <main>
        {{-- Hero: el titular dice que esto no es un formulario, asi que al lado
             va la prueba — el editor tal cual, no una tarjeta de "dashboard".
             Antes enseñaba justo un formulario dentro de una tarjeta. --}}
        <section class="relative overflow-hidden">
            <div class="portada-fondo pointer-events-none absolute inset-0" aria-hidden="true"></div>

            <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pb-16 pt-12 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:pb-24 lg:pt-20">
                <div class="aparece">
                    <p class="label-eyebrow">Encuestas y exámenes sobre una hoja</p>
                    <h1 class="display-title mt-4">Una encuesta que no parece un formulario.</h1>
                    <p class="mt-5 max-w-xl text-base leading-7 text-slate-600">
                        Colocas cada bloque donde quieras sobre una hoja A4, como en un editor de diseño.
                        Compartes un enlace. Lo que ves al armarla es exactamente lo que ve quien responde.
                    </p>
                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        <a href="{{ route('register') }}" class="btn-primary">Crear mi primera encuesta <span class="portada-flecha" aria-hidden="true">→</span></a>
                        <a href="#disenar" class="btn-secondary">Ver cómo funciona</a>
                    </div>
                    <ul class="mt-10 flex flex-wrap gap-x-8 gap-y-3 text-sm">
                        <li><span class="cuenta font-mono text-slate-950" data-hasta="{{ $totalPlantillas }}">{{ $totalPlantillas }}</span> <span class="text-slate-500">plantillas listas</span></li>
                        <li><span class="cuenta font-mono text-slate-950" data-hasta="{{ $totalBloques }}">{{ $totalBloques }}</span> <span class="text-slate-500">tipos de bloque</span></li>
                        <li class="text-slate-500">nota automática en el servidor</li>
                    </ul>
                </div>

                {{-- Decorativo: lo describe el texto de al lado, asi que para el
                     lector de pantalla es ruido. --}}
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
                                            <span class="grid h-8 flex-1 place-items-center rounded-md border text-xs {{ $n === 4 ? 'border-accent-600 bg-accent-50 text-slate-950' : 'border-slate-200 text-slate-500' }}">{{ $n }}</span>
                                        @endforeach
                                    </div>
                                </div>

                                {{-- El bloque que se esta colocando: un cursor lo arrastra
                                     hasta su sitio y la regla de arriba marca el tramo
                                     que ocupa. Despues laten los tiradores, como el logo. --}}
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
                                    <div class="mt-3 h-14 rounded-md border border-slate-200"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Tres momentos del producto, cada uno con su pieza real al lado.
             Sustituyen a la rejilla de tres cajas iguales y a los pasos
             numerados sobre fondo oscuro, que decian lo mismo sin enseñar nada. --}}
        <section id="disenar" class="scroll-mt-20 border-t border-slate-200 bg-white">
            <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-20 sm:px-6 lg:grid-cols-2">
                <div class="aparece">
                    <p class="label-eyebrow">Diseñar</p>
                    <h2 class="mt-3 text-3xl font-semibold leading-tight tracking-[-0.02em] sm:text-4xl">Cada bloque, donde tú lo pongas.</h2>
                    <p class="mt-4 text-base leading-7 text-slate-600">
                        Hojas A4, carta u oficio. Guías que aparecen al alinear, deshacer, varias páginas y
                        lógica condicional para mostrar una pregunta según lo que respondieron antes.
                    </p>
                    <ul class="aparece-lista mt-6 space-y-2 text-sm text-slate-700">
                        <li>{{ $totalBloques }} tipos de bloque: escala, NPS, matriz, ranking, estrellas, archivos…</li>
                        <li>La encuesta se reparte sola en hojas cuando no cabe en una.</li>
                        <li>Lo que armas es lo que se publica: sin vista previa que mienta.</li>
                    </ul>
                </div>

                {{-- Un bloque llega y se alinea con el de arriba: la guia bermellon
                     se dibuja cuando encajan, la misma que pinta el editor. --}}
                <div class="aparece rounded-[14px] bg-slate-900 p-8" aria-hidden="true">
                    <div class="relative mx-auto max-w-sm rounded-sm bg-white p-6 shadow-pliego">
                        <div class="portada-guia absolute bottom-0 left-[46px] top-0 border-l border-dashed border-accent-600"></div>
                        <div class="ml-5 rounded border border-slate-200 p-3 text-xs">
                            <p class="font-semibold text-slate-900">Nombre completo</p>
                            <div class="mt-2 h-7 rounded border border-slate-200"></div>
                        </div>
                        <div class="portada-alinea ml-5 mt-4 w-4/5 rounded border border-slate-200 p-3 text-xs outline outline-[1.5px] outline-offset-2 outline-accent-600">
                            <p class="font-semibold text-slate-900">Correo</p>
                            <div class="mt-2 h-7 rounded border border-slate-200"></div>
                        </div>
                        <p class="portada-alinea-texto mt-4 text-right font-mono text-[10.5px] text-accent-700">alineado a la izquierda</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="calificar" class="scroll-mt-20 border-t border-slate-200">
            <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-20 sm:px-6 lg:grid-cols-2">
                {{-- La tarjeta que recibe quien entrega un examen, con los tres
                     estados reales: acierto, fallo y pendiente de revisar. El
                     anillo se llena y las marcas aparecen de una en una. --}}
                <div class="aparece card order-2 lg:order-1" aria-hidden="true">
                    <div class="flex items-center gap-5">
                        <div class="portada-anillo grid h-20 w-20 flex-none place-items-center rounded-full">
                            <div class="grid h-16 w-16 place-items-center rounded-full bg-white font-mono text-lg text-slate-950"><span><span class="cuenta" data-hasta="75">75</span>%</span></div>
                        </div>
                        <div>
                            <p class="text-base font-semibold">Aprobado</p>
                            <p class="text-sm text-slate-500">9 de 12 puntos · se aprueba con 60%</p>
                        </div>
                    </div>
                    <ul class="mt-6 space-y-3 text-sm">
                        <li class="flex gap-3"><span class="portada-marca bg-ok-600" style="--i: 0">✓</span><span><b class="font-semibold">¿Capital de Francia?</b> — París</span></li>
                        <li class="flex gap-3"><span class="portada-marca bg-ok-600" style="--i: 1">✓</span><span><b class="font-semibold">¿Cuáles son países?</b> — Portugal, Marruecos</span></li>
                        <li class="flex gap-3"><span class="portada-marca bg-accent-700" style="--i: 2">✕</span><span><b class="font-semibold">¿Cuántos continentes hay?</b> — esperado: 5</span></li>
                        <li class="flex gap-3"><span class="portada-marca bg-white text-slate-600 ring-[1.5px] ring-inset ring-slate-500" style="--i: 3">…</span><span><b class="font-semibold">¿Qué río pasa por Egipto?</b> — «el Nilo»: pendiente de revisar</span></li>
                    </ul>
                </div>

                <div class="aparece order-1 lg:order-2">
                    <p class="label-eyebrow">Calificar</p>
                    <h2 class="mt-3 text-3xl font-semibold leading-tight tracking-[-0.02em] sm:text-4xl">Exámenes que se corrigen solos, y lo dudoso te lo pasan a ti.</h2>
                    <p class="mt-4 text-base leading-7 text-slate-600">
                        Pones puntos y respuesta correcta; la nota se calcula en el servidor, así que la clave
                        nunca viaja al navegador de quien responde. Tú eliges la nota de corte.
                    </p>
                    <p class="mt-4 text-base leading-7 text-slate-600">
                        «Nilo», «el Nilo» y «río Nilo» son la misma respuesta: lo que no coincide exactamente
                        no se da por malo, queda pendiente para que lo revises con un toque.
                    </p>
                </div>
            </div>
        </section>

        <section id="entender" class="scroll-mt-20 border-t border-slate-200 bg-white">
            <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-20 sm:px-6 lg:grid-cols-2">
                <div class="aparece">
                    <p class="label-eyebrow">Entender</p>
                    <h2 class="mt-3 text-3xl font-semibold leading-tight tracking-[-0.02em] sm:text-4xl">Pregúntale cosas a tus respuestas.</h2>
                    <p class="mt-4 text-base leading-7 text-slate-600">
                        Filtra por mes, temporada, día de la semana, franja horaria o dispositivo. Pulsa una barra
                        y toda la página pasa a mostrar solo a quienes respondieron eso.
                    </p>
                    <p class="mt-4 text-base leading-7 text-slate-600">
                        Cuánta gente abrió el enlace y no respondió, la nota de cada persona, y todo exportable a CSV
                        con el mismo filtro que estás viendo.
                    </p>
                </div>

                {{-- Resultados de verdad en pequeño: chips de filtro y barras de
                     una sola serie, en el orden en que el autor puso las opciones. --}}
                <div class="aparece card" aria-hidden="true">
                    <div class="aparece-lista flex flex-wrap gap-2">
                        <span class="badge-gray">Verano ×</span>
                        <span class="badge-gray">Desde el móvil ×</span>
                    </div>
                    <p class="mt-5 text-sm font-semibold">¿Cómo calificarías la calidad del producto?</p>
                    @php($barras = [['Excelente', 3], ['Muy buena', 2], ['Buena', 2], ['Regular', 2], ['Mala', 1]])
                    <div class="mt-4 space-y-2.5">
                        @foreach($barras as [$opcion, $n])
                            <div class="grid grid-cols-[88px_minmax(0,1fr)_28px] items-center gap-3 text-sm">
                                <span class="text-slate-600">{{ $opcion }}</span>
                                <span class="h-2.5 rounded-full bg-slate-100">
                                    <span class="crece-x block h-full rounded-full bg-slate-800" style="width: {{ $n * 30 }}%"></span>
                                </span>
                                <span class="text-right font-mono text-slate-950">{{ $n }}</span>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-6 flex items-baseline gap-2 border-t border-slate-100 pt-4">
                        <span class="font-mono text-2xl text-slate-950"><span class="cuenta" data-hasta="77">77</span>%</span>
                        <span class="text-sm text-slate-500">de quienes abrieron el enlace respondieron</span>
                    </div>
                </div>
            </div>
        </section>

        <section id="plantillas" class="scroll-mt-20 border-t border-slate-200">
            <div class="mx-auto max-w-6xl px-4 py-20 sm:px-6">
                <div class="aparece flex flex-wrap items-end justify-between gap-6">
                    <div>
                        <p class="label-eyebrow">Plantillas</p>
                        <h2 class="mt-3 text-3xl font-semibold leading-tight tracking-[-0.02em] sm:text-4xl">Empieza con {{ $totalPlantillas }} ya repartidas en hojas.</h2>
                    </div>
                    <a href="{{ route('register') }}" class="btn-secondary">Crear cuenta para usarlas</a>
                </div>

                {{-- La tarjeta entera es el enlace: antes decia "Probar" en un
                     texto que no llevaba a ninguna parte. --}}
                <div class="aparece-lista mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($destacadas as $t)
                        <a href="{{ route('register') }}" class="card alza group block">
                            <span class="badge-gray">{{ $t['tag'] ?? 'Plantilla' }}</span>
                            <h3 class="mt-4 text-base font-semibold text-slate-950">{{ $t['title'] }}</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600">{{ $t['description'] }}</p>
                            <p class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4 text-sm">
                                <span class="text-slate-500">{{ count($t['questions'] ?? []) }} preguntas</span>
                                <span class="text-slate-950">Usar <span class="portada-flecha" aria-hidden="true">→</span></span>
                            </p>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="bg-slate-950 text-white">
            <div class="aparece mx-auto flex max-w-6xl flex-col items-start justify-between gap-6 px-4 py-16 sm:px-6 md:flex-row md:items-center">
                <div>
                    <h2 class="text-3xl font-semibold leading-tight tracking-[-0.02em]">Tu primera encuesta, en dos minutos.</h2>
                    <p class="mt-2 text-slate-400">Empiezas desde una plantilla o desde una hoja en blanco.</p>
                </div>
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
