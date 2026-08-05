<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo') — MetrikBound</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-metrikbound.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    {{-- Un <meta> solo acepta un literal: no hay clase ni var() que valga.
         El valor es el del cromo (--ink, slate-950). Antes era un azul
         (#2f6feb) que ya no existe en ninguna escala del producto. --}}
    <meta name="theme-color" content="#141c1e">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center p-6 text-slate-950 antialiased">
    <main class="card w-full max-w-md p-8 text-center">
        {{-- El componente y no el archivo suelto: el SVG de public/images
             lleva el azul viejo horneado dentro, asi que la pagina de error
             era la unica del producto que seguia pintando la marca en un
             color que ya no existe. --}}
        <div class="flex justify-center">
            <x-logo class="h-7" />
        </div>

        {{-- El numero no es el mensaje: se deja de apoyo, en pequeño. --}}
        <div class="mx-auto mt-6 flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-sm font-semibold text-slate-500" aria-hidden="true">
            @yield('codigo')
        </div>

        <h1 class="mt-4 text-lg font-semibold tracking-[-0.01em] text-slate-950">@yield('titulo')</h1>

        <p class="mt-2 text-sm leading-6 text-slate-600">@yield('explicacion')</p>

        {{-- Siempre una salida: una pagina de error sin salida deja a la
             persona con el boton de atras como unica opcion. --}}
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            @auth
                <a href="{{ route('dashboard') }}" class="btn-primary">Ir al panel</a>
            @else
                <a href="{{ route('welcome') }}" class="btn-primary">Ir al inicio</a>
            @endauth
        </div>
    </main>
</body>
</html>
