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
    <meta name="theme-color" content="#2f6feb">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen text-slate-950 antialiased">
    <div class="min-h-screen lg:pl-[280px]">
        <aside class="fixed inset-y-0 left-0 z-50 hidden w-[280px] border-r border-slate-200 bg-white lg:flex lg:flex-col">
            <div class="border-b border-slate-100 px-6 py-5">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                    <x-logo nombre class="w-40" />
                </a>
            </div>

            <div class="px-4 py-5">
                <a href="{{ route('surveys.create') }}" class="flex items-center justify-between rounded-md bg-slate-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-slate-800">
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
                        ['route' => 'profile.edit', 'active' => 'profile.*', 'label' => 'Cuenta', 'icono' => 'cuenta'],
                    ];
                @endphp

                @foreach($links as $link)
                    @php($activo = request()->routeIs($link['active']))
                    <a href="{{ route($link['route']) }}" class="{{ $activo ? 'nav-link-active' : 'nav-link-inactive' }}" @if($activo) aria-current="page" @endif>
                        <x-icono :nombre="$link['icono']" class="h-[18px] w-[18px] shrink-0" />
                        <span class="flex-1">{{ $link['label'] }}</span>
                        @if(($link['contador'] ?? 0) > 0)
                            <span class="badge-gray tabular-nums">{{ $link['contador'] }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

        </aside>

        <div class="min-w-0">
            <header class="sticky top-0 z-40 border-b border-slate-200 bg-white/90 backdrop-blur">
                <div class="flex items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-10">
                    <div class="flex min-w-0 items-center gap-3">
                        <a href="{{ route('dashboard') }}" class="lg:hidden">
                            <x-logo nombre class="w-32" />
                        </a>
                        <div class="hidden min-w-0 lg:block">
                            <p class="truncate text-sm font-semibold text-slate-950">@yield('title', 'Panel')</p>
                            <p class="text-xs text-slate-500">Encuestas, respuestas y decisiones en un solo lugar</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        @auth
                            <div class="card-flush hidden items-center gap-3 px-3 py-2 sm:flex">
                                <div class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600">
                                    {{ strtoupper(substr(auth()->user()->name ?? auth()->user()->email ?? 'U', 0, 1)) }}
                                </div>
                                <div class="leading-tight">
                                    <p class="max-w-[150px] truncate text-sm font-semibold text-slate-950">{{ auth()->user()->name ?? 'Usuario' }}</p>
                                    <p class="text-xs capitalize text-slate-500">{{ auth()->user()->plan ?? 'free' }}</p>
                                </div>
                            </div>

                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn-secondary px-4 py-2">Salir</button>
                            </form>
                        @endauth
                    </div>
                </div>

                {{-- Envuelve en vez de recortar: son cinco enlaces cortos y la barra con
                     scroll horizontal se cortaba sin ningun indicio de que seguia. --}}
                <nav class="flex flex-wrap gap-2 border-t border-slate-100 px-4 py-2 sm:px-6 lg:hidden">
                    @foreach($links ?? [] as $link)
                        <a href="{{ route($link['route']) }}" class="rounded-full px-3 py-1.5 text-xs font-semibold {{ request()->routeIs($link['active']) ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600' }}">
                            {{ $link['label'] }}
                        </a>
                    @endforeach
                </nav>
            </header>

            <main class="px-4 py-8 sm:px-6 lg:px-10 lg:py-10">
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
