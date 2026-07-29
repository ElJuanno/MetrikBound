@props(['serie'])

@php
    // SVG a mano, sin libreria: son catorce puntos y meter una dependencia de
    // graficos en la pagina del panel costaria mas que dibujarlos.
    $valores = array_values(array_map('intval', $serie ?: []));
    $n = count($valores);
    $max = $n ? max($valores) : 0;

    // viewBox fijo con preserveAspectRatio="none": el SVG se estira al tamano
    // que le den las clases sin que haya que recalcular coordenadas.
    $ancho = 100;
    $alto = 32;
    $margen = 3;

    $puntos = [];

    for ($i = 0; $i < $n; $i++) {
        $x = $n > 1 ? ($i / ($n - 1)) * $ancho : $ancho / 2;
        // Con todo en cero la linea va al medio, no pegada abajo: pegada
        // abajo se lee como una caida y no como "todavia no hay nada".
        $y = $max > 0
            ? $alto - $margen - ($valores[$i] / $max) * ($alto - 2 * $margen)
            : $alto / 2;
        $puntos[] = round($x, 2).','.round($y, 2);
    }

    $linea = implode(' ', $puntos);
    $area = $n ? "0,$alto ".$linea." $ancho,$alto" : '';
    $id = 'spark'.substr(md5($linea), 0, 6);
@endphp

@if($n)
    <svg {{ $attributes->merge(['class' => 'h-8 w-24']) }} viewBox="0 0 {{ $ancho }} {{ $alto }}"
         preserveAspectRatio="none" fill="none" role="img"
         aria-label="Respuestas de los ultimos {{ $n }} dias">
        <defs>
            <linearGradient id="{{ $id }}" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="currentColor" stop-opacity=".18" />
                <stop offset="100%" stop-color="currentColor" stop-opacity="0" />
            </linearGradient>
        </defs>
        <polygon points="{{ $area }}" fill="url(#{{ $id }})" class="text-accent-600" />
        <polyline points="{{ $linea }}" stroke="currentColor" stroke-width="1.75"
                  stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"
                  class="text-accent-600" />
    </svg>
@endif
