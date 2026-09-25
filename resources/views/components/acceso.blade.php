@props([
    // Lo que va en la pestana del navegador
    'titulo',
    // El titular, una linea por elemento: entra linea a linea como el de la portada
    'lineas' => [],
    // Un trozo del titular que se subraya con el trazo del corrector
    'marca' => null,
    'bajada' => null,
    // Lo que se anima en la mesa: el editor (por defecto), los resultados que
    // se mueven mientras no estabas (entrar) o una hoja que se arma sola
    // (crear cuenta). Cada puerta cuenta una cosa distinta del producto.
    'escena' => 'editor',
])
{{-- Las seis pantallas de acceso comparten esto. Antes habia dos diseños a la
     vez: entrar y crear cuenta con un panel oscuro de tres cajas genericas, y
     las otras cuatro con la plantilla de Breeze tal cual. Ahora es la portada:
     el formulario a un lado y el editor vivo al otro. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $titulo }} · MetrikBound</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-metrikbound.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    <meta name="theme-color" content="#141c1e">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen text-slate-950 antialiased">
    {{-- data-portada: app.js carga el guion del editor, el mismo de la portada --}}
    <main data-portada class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <section class="relative flex min-h-screen flex-col px-5 py-6 sm:px-10 lg:px-14">
            <div class="portada-fondo pointer-events-none absolute inset-0" aria-hidden="true"></div>

            <a href="{{ route('welcome') }}" class="relative w-fit" aria-label="MetrikBound, inicio">
                <x-logo nombre class="w-36" />
            </a>

            <div class="relative mx-auto flex w-full max-w-sm flex-1 flex-col justify-center py-10">
                <h1 class="display-title text-[2rem] leading-[1.1] sm:text-[2.6rem]">
                    @foreach($lineas as $i => $linea)
                        @php
                            $partes = $marca && str_contains($linea, $marca)
                                ? explode($marca, $linea, 2)
                                : null;
                        @endphp
                        <span class="portada-linea" style="--i: {{ $i }}"><span>@if($partes){{ $partes[0] }}<span class="portada-marcada">{{ $marca }}<svg class="portada-subraya" viewBox="0 0 200 12" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path pathLength="1" d="M3 8.5C42 4 88 10.5 128 6.5S183 4.5 197 7.5"/></svg></span>{{ $partes[1] }}@else{{ $linea }}@endif</span></span>
                    @endforeach
                </h1>

                @if($bajada)
                    <p class="mt-4 text-base leading-7 text-slate-600">{{ $bajada }}</p>
                @endif

                <div class="mt-8">
                    {{ $slot }}
                </div>
            </div>

            <p class="relative font-mono text-xs text-slate-500">© {{ now()->year }} MetrikBound · Hoja A4, 210 × 297 mm</p>
        </section>

        {{-- Decorativo: el mismo editor de la portada, trabajando mientras se
             entra. En un telefono sobra y se quita: ahi solo cuenta el
             formulario. --}}
        <aside class="acceso-mesa relative hidden items-center justify-center overflow-hidden p-12 lg:flex" aria-hidden="true">
            @if($escena === 'resultados')
                <x-acceso.escena-resultados />
            @elseif($escena === 'nueva')
                <x-acceso.escena-nueva />
            @else
                <div class="w-full max-w-xl">
                    <x-portada.editor />
                </div>
            @endif
        </aside>
    </main>
</body>
</html>
