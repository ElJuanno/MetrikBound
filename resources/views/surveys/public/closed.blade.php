<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $survey->title }} — MetrikBound</title>
    {{-- SVG primero para quien lo soporta; los PNG son el respaldo, y el de
         iOS tiene que ser PNG si o si porque ahi el SVG se ignora. --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-metrikbound.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    <meta name="theme-color" content="#2f6feb">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
{{-- Sin fondo propio: el body ya toma --surface-muted del sistema. Antes esta
     pagina traia su propio gris, parecido pero no igual al del resto. --}}
<body class="grid min-h-screen place-items-center p-6 text-slate-950 antialiased">
    <main class="card w-full max-w-md p-8 text-center">
        <x-logo class="mx-auto h-7 w-auto" />

        {{-- Un tilde diria "listo, saliste bien". Quien llega tarde no completo
             nada: el simbolo tiene que ser neutro. --}}
        <div class="mx-auto mt-6 flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-lg text-slate-600" aria-hidden="true">
            {{ $motivo === 'todavia' ? '◷' : '—' }}
        </div>

        <h1 class="mt-4 text-lg font-semibold tracking-[-0.01em] text-slate-950">
            {{ $motivo === 'todavia' ? 'Todavía no está abierta' : 'Esta encuesta ya cerró' }}
        </h1>

        <p class="mt-1 text-sm text-slate-600">{{ $survey->title }}</p>

        {{-- Decir cuando: quien llega temprano necesita saber si vale la pena
             volver, y quien llega tarde, que no fue un error suyo. --}}
        @if($motivo === 'todavia' && $survey->starts_at)
            <p class="mt-6 border-t border-slate-200 pt-4 text-sm text-slate-600">
                Abre el <strong class="font-semibold text-slate-950">{{ $survey->starts_at->translatedFormat('j \d\e F \d\e Y') }}</strong>
                a las <strong class="font-semibold text-slate-950">{{ $survey->starts_at->format('H:i') }}</strong>
            </p>
        @elseif($motivo === 'cerrada' && $survey->ends_at)
            <p class="mt-6 border-t border-slate-200 pt-4 text-sm text-slate-600">
                Cerró el <strong class="font-semibold text-slate-950">{{ $survey->ends_at->translatedFormat('j \d\e F \d\e Y') }}</strong>
                a las <strong class="font-semibold text-slate-950">{{ $survey->ends_at->format('H:i') }}</strong>
            </p>
        @endif

        <p class="mt-6 text-xs text-slate-500">Si necesitas responderla, escribe a quien te compartió el enlace.</p>
    </main>
</body>
</html>
