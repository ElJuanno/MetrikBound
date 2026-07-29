<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $survey->title }} — MetrikBound</title>
    @vite(['resources/css/app.css'])
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            background: #f2f3f5;
            font-family: Inter, -apple-system, 'Segoe UI', Roboto, sans-serif;
        }

        .aviso {
            width: 100%;
            max-width: 420px;
            padding: 32px;
            border: 1px solid #e3e6e9;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 1px 2px rgba(20,23,26,.06);
            text-align: center;
        }

        .aviso-icono {
            width: 44px;
            height: 44px;
            margin: 0 auto 18px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: #eff1f3;
            font-size: 19px;
            color: #5b636d;
        }

        .aviso-titulo { margin: 0; font-size: 18px; font-weight: 600; color: #14171a; letter-spacing: -.01em; }
        .aviso-nombre { margin: 6px 0 0; font-size: 14px; color: #5b636d; }
        .aviso-fecha { margin: 18px 0 0; padding-top: 16px; border-top: 1px solid #eff1f3; font-size: 13px; color: #767e88; }
        .aviso-fecha strong { color: #14171a; font-weight: 600; }
    </style>
</head>
<body>
    <div class="aviso">
        <div class="aviso-icono">{{ $motivo === 'todavia' ? '◷' : '✓' }}</div>

        <h1 class="aviso-titulo">
            {{ $motivo === 'todavia' ? 'Todavía no está abierta' : 'Esta encuesta ya cerró' }}
        </h1>

        <p class="aviso-nombre">{{ $survey->title }}</p>

        {{-- Decir CUANDO: quien llega tarde o temprano necesita saber si vale
             la pena volver. --}}
        @if($motivo === 'todavia' && $survey->starts_at)
            <p class="aviso-fecha">
                Abre el <strong>{{ $survey->starts_at->format('d/m/Y') }}</strong>
                a las <strong>{{ $survey->starts_at->format('H:i') }}</strong>
            </p>
        @elseif($motivo === 'cerrada' && $survey->ends_at)
            <p class="aviso-fecha">
                Cerró el <strong>{{ $survey->ends_at->format('d/m/Y') }}</strong>
                a las <strong>{{ $survey->ends_at->format('H:i') }}</strong>
            </p>
        @endif
    </div>
</body>
</html>
