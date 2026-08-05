<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'MetrikBound')</title>
    {{-- SVG primero para quien lo soporta; los PNG son el respaldo, y el de
         iOS tiene que ser PNG si o si porque ahi el SVG se ignora. --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-metrikbound.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    {{-- Un <meta> solo acepta un literal: no hay clase ni var() que valga.
         El valor es el del cromo (--ink, slate-950), que es lo que el
         navegador tiene justo debajo en movil. Antes era un azul (#2f6feb)
         que ya no existe en ninguna escala del producto. --}}
    <meta name="theme-color" content="#141c1e">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{--
    El mueble es oscuro y el documento es claro: son dos materiales y tienen
    que verse distintos. La barra lateral y la cabecera de movil son grafito
    (slate-950); el contenido sigue sobre --surface-muted con tarjetas
    blancas. La frontera entre los dos es lo que dice de un vistazo que
    estas mirando una hoja apoyada en una mesa.
--}}
<body class="min-h-screen text-slate-950 antialiased">
    <div class="min-h-screen lg:pl-[280px]">
        <aside class="fixed inset-y-0 left-0 z-50 hidden w-[280px] border-r border-slate-800 bg-slate-950 text-white lg:flex lg:flex-col">
            <div class="border-b border-slate-800 px-6 py-5">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                    <x-logo nombre cromo class="w-40" />
                </a>
            </div>

            {{-- Sobre grafito la accion principal se invierte: el blanco es
                 lo que mas destaca aqui, y asi el acento no se gasta en un
                 boton permanente. --}}
            <div class="px-4 py-5">
                <a href="{{ route('surveys.create') }}" class="flex items-center justify-between rounded-md bg-white px-4 py-2.5 text-sm font-medium text-slate-950 transition-colors duration-150 hover:bg-slate-100">
                    <span>Nueva encuesta</span>
                    <span class="text-lg leading-none">+</span>
                </a>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-6">
                @php
                    // Antes cada seccion tenia un punto de un color distinto
                    // (ambar, esmeralda, dos grises) sin que el color dijera
                    // nada. El icono si identifica la seccion; el color no.
                    //
                    // El contador solo aparece cuando hay algo que atender:
                    // un "0" permanente es ruido, no informacion.
                    $links = [
                        ['route' => 'dashboard', 'active' => 'dashboard', 'label' => 'Panel', 'icono' => 'panel'],
                        ['route' => 'surveys.index', 'active' => 'surveys.*', 'label' => 'Encuestas', 'icono' => 'encuestas', 'contador' => $navBorradores ?? null],
                        ['route' => 'templates.index', 'active' => 'templates.*', 'label' => 'Plantillas', 'icono' => 'plantillas'],
                        ['route' => 'results.index', 'active' => 'results.*', 'label' => 'Resultados', 'icono' => 'resultados'],
                    ];

                    // Cuenta va abajo del todo: no es una seccion de trabajo,
                    // y arriba dejaba media barra lateral en blanco.
                    $linksPie = [
                        ['route' => 'profile.edit', 'active' => 'profile.*', 'label' => 'Cuenta', 'icono' => 'cuenta'],
                    ];

                    // .nav-link pone la geometria; el color lo pone aqui
                    // porque la barra es grafito y las variantes -active/
                    // -inactive de app.css estan pintadas para fondo claro.
                    //
                    // El acento marca la pagina donde estas como filete de
                    // 2px, no como relleno: rellenar la fila de bermellon
                    // la convertiria en un boton. El inactivo va en
                    // slate-400 (7.07:1 sobre el panel) y el filete
                    // transparente para que el texto no se mueva 2px al
                    // cambiar de seccion.
                    $claseNav = fn (bool $activo) => $activo
                        ? 'nav-link border-l-2 border-accent-600 bg-slate-900 text-white'
                        : 'nav-link border-l-2 border-transparent text-slate-400 hover:bg-slate-900 hover:text-white';
                @endphp

                @foreach($links as $link)
                    @php($activo = request()->routeIs($link['active']))
                    <a href="{{ route($link['route']) }}" class="{{ $claseNav($activo) }}" @if($activo) aria-current="page" @endif>
                        <x-icono :nombre="$link['icono']" class="h-[18px] w-[18px] shrink-0" />
                        <span class="flex-1">{{ $link['label'] }}</span>
                        @if(($link['contador'] ?? 0) > 0)
                            <span class="badge bg-slate-800 text-white tabular-nums">{{ $link['contador'] }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            {{-- El bloque de usuario estaba arriba a la derecha, en una barra
                 que ademas repetia el titulo de la pagina. Aqui llena el hueco
                 de la barra lateral y deja limpia la parte de arriba. --}}
            <div class="mt-auto border-t border-slate-800 p-3">
                @foreach($linksPie as $link)
                    @php($activo = request()->routeIs($link['active']))
                    <a href="{{ route($link['route']) }}" class="{{ $claseNav($activo) }}" @if($activo) aria-current="page" @endif>
                        <x-icono :nombre="$link['icono']" class="h-[18px] w-[18px] shrink-0" />
                        <span class="flex-1">{{ $link['label'] }}</span>
                    </a>
                @endforeach

                @auth
                    <div class="mt-2 flex items-center gap-3 rounded-lg px-3 py-2">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs font-semibold text-slate-400">
                            {{ strtoupper(substr(auth()->user()->name ?? auth()->user()->email ?? 'U', 0, 1)) }}
                        </div>
                        <div class="min-w-0 flex-1 leading-tight">
                            <p class="truncate text-sm font-semibold text-white">{{ auth()->user()->name ?? 'Usuario' }}</p>
                            <p class="truncate text-xs capitalize text-slate-400">{{ auth()->user()->plan ?? 'free' }}</p>
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="btn-ghost px-2 text-xs text-slate-400 hover:bg-slate-900 hover:text-white" title="Cerrar sesión">Salir</button>
                        </form>
                    </div>
                @endauth
            </div>
        </aside>

        <div class="min-w-0">
            {{-- Solo en movil. En escritorio esta barra repetia el titulo de
                 la pagina, que ya esta en el <h1>, mas una bajada de folleto;
                 quitarla devuelve ~70px de alto y saca ruido de arriba. --}}
            {{-- Grafito igual que la barra lateral: en movil esta cabecera
                 es el mismo mueble, y dejarla blanca partia el producto en
                 dos aspectos segun el ancho de pantalla. --}}
            <header class="sticky top-0 z-40 bg-slate-950 text-white lg:hidden">
                <div class="flex items-center justify-between gap-4 px-4 py-3 sm:px-6">
                    <a href="{{ route('dashboard') }}">
                        <x-logo nombre cromo class="w-32" />
                    </a>

                    @auth
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="btn-secondary border-slate-800 bg-transparent px-4 py-2 text-slate-400 hover:bg-slate-900 hover:text-white">Salir</button>
                        </form>
                    @endauth
                </div>

                {{-- Envuelve en vez de recortar: son cinco enlaces cortos y la barra con
                     scroll horizontal se cortaba sin ningun indicio de que seguia. --}}
                {{-- En movil no hay barra lateral, asi que Cuenta tiene que
                     venir aqui: si no, no habria forma de llegar a ella. --}}
                <nav class="flex flex-wrap gap-2 border-t border-slate-800 px-4 py-2 sm:px-6 lg:hidden">
                    @foreach(array_merge($links ?? [], $linksPie ?? []) as $link)
                        <a href="{{ route($link['route']) }}" class="rounded-full px-3 py-1.5 text-xs font-semibold {{ request()->routeIs($link['active']) ? 'bg-white text-slate-950' : 'bg-slate-900 text-slate-400' }}">
                            {{ $link['label'] }}
                        </a>
                    @endforeach
                </nav>
            </header>

            <main class="px-4 py-8 sm:px-6 lg:px-8 lg:py-9 2xl:px-10">
                @isset($slot)
                    {{ $slot }}
                @else
                    @yield('content')
                @endisset
            </main>
        </div>
    </div>
</body>
</html>
