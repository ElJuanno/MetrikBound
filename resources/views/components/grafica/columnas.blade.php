@props([
    'columnas' => [],
    'marcas' => [],
    'alto' => 'h-32',
    'descripcion' => null,
])

{{--
    Columnas verticales ancladas a una sola linea base. Sirve para la serie en
    el tiempo, para el histograma de una escala y para el reparto de notas:
    las tres son "cuantos hay en cada tramo", con el tramo en el eje X.

    Cada columna recibe: etiqueta (larga, para el tooltip), corta (la del
    eje, vacia si no toca), n, pista (la frase del tooltip) y href (opcional:
    pinchar filtra).

    Decisiones de lectura:
    - Un solo eje, y sin numeros en el eje Y: se etiqueta SOLO la columna mas
      alta, que es la que da la escala. Un numero encima de cada columna es
      ruido que nadie lee; todos estan en el tooltip y en la lista legible.
    - La columna mas alta llega al 82% del alto, no al 100%: arriba tiene que
      caber su propia etiqueta sin salirse del grafico.
    - Las marcas (media, corte) son anotaciones, no datos: bermellon como un
      trazo de corrector sobre la tinta. accent-600 da 4.55:1 sobre blanco,
      por encima del 3:1 que pide un grafico con significado.
    - La zona sensible de cada columna es la franja entera de arriba abajo,
      no la barra: una columna de 2px o vacia tambien tiene tooltip.
    - La <ol> es el equivalente legible: cada columna lleva su frase en
      sr-only. Las barras, el eje y el tooltip son aria-hidden.
--}}
@php
    $total = count($columnas);
    $maximo = $total ? max(array_map(fn ($c) => (int) $c['n'], $columnas)) : 0;
    $etiquetado = false;

    $fmtPos = fn ($p) => max(0, min(100, (float) $p));
@endphp

<figure {{ $attributes->merge(['class' => 'relative min-w-0']) }}>
    @if($descripcion)
        <figcaption class="sr-only">{{ $descripcion }}</figcaption>
    @endif

    <div class="relative {{ $alto }} {{ $marcas ? 'mt-6' : '' }} border-b border-slate-300">
        <ol class="absolute inset-0 flex items-end gap-[2px]">
            @foreach($columnas as $i => $c)
                @php
                    $n = (int) $c['n'];
                    $h = $maximo > 0 ? $n / $maximo * 82 : 0;
                    $esMax = ! $etiquetado && $maximo > 0 && $n === $maximo;
                    if ($esMax) { $etiquetado = true; }
                    $enlace = $c['href'] ?? null;
                    // El tooltip se coloca contra la <ol>, no contra la
                    // columna, y se abre hacia dentro: en la mitad izquierda
                    // crece a la derecha desde su columna y al reves, con
                    // medio grafico de ancho como mucho. Asi no puede salirse
                    // del grafico; anclado a la columna, en un movil de 280px
                    // empujaba la pagina 50px a la derecha.
                    $lado = $i < $total / 2
                        ? 'left: '.round($i / max(1, $total) * 100, 2).'%'
                        : 'right: '.round(($total - $i - 1) / max(1, $total) * 100, 2).'%';
                @endphp
                <li class="flex h-full min-w-0 flex-1">
                    <{{ $enlace ? 'a' : 'span' }}
                        @if($enlace) href="{{ $enlace }}" @endif
                        class="group flex h-full w-full flex-col items-center justify-end rounded-t-sm outline-offset-0 transition-colors duration-150 hover:bg-slate-100/60 focus-visible:bg-slate-100/60">
                        @if($esMax)
                            <span class="mb-0.5 text-[11px] leading-none tabular-nums text-slate-700" aria-hidden="true">{{ $n }}</span>
                        @endif
                        <span class="crece-y block w-full max-w-[24px] rounded-t-[4px] bg-slate-800 transition-colors duration-150 group-hover:bg-slate-950"
                              style="height: {{ round($h, 2) }}%;{{ $n > 0 ? ' min-height: 2px;' : '' }}"
                              aria-hidden="true"></span>
                        <span class="sr-only">{{ $c['pista'] }}</span>

                        <span style="{{ $lado }}" class="pointer-events-none absolute bottom-full z-30 mb-1 w-max max-w-[min(14rem,50%)] rounded-md bg-slate-950 px-2.5 py-1.5 text-xs leading-snug text-white opacity-0 shadow-menu transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100"
                              aria-hidden="true">
                            {{ $c['pista'] }}
                            @if($enlace)
                                <span class="mt-0.5 block text-slate-400">Clic para filtrar</span>
                            @endif
                        </span>
                    </{{ $enlace ? 'a' : 'span' }}>
                </li>
            @endforeach
        </ol>

        @foreach($marcas as $m)
            @php
                $pos = $fmtPos($m['posicion']);
                // La etiqueta de la marca se alinea hacia dentro en los
                // bordes para no salirse del grafico. 'fila' la baja un
                // renglon cuando dos marcas caen cerca y se pisarian.
                $alinear = $pos < 18 ? 'left-0' : ($pos > 82 ? 'right-0' : 'left-1/2 -translate-x-1/2');
                $trazo = ($m['tono'] ?? 'acento') === 'acento' ? 'border-accent-600' : 'border-slate-500';
            @endphp
            <div class="pointer-events-none absolute -top-5 bottom-0 z-10 w-0 border-l-2 {{ $trazo }}"
                 style="left: {{ round($pos, 2) }}%" aria-hidden="true">
                <span class="absolute {{ $alinear }} whitespace-nowrap bg-white px-1 text-[11px] leading-none text-slate-700"
                      style="top: {{ ((int) ($m['fila'] ?? 0)) * 14 - 2 }}px">{{ $m['texto'] }}</span>
            </div>
        @endforeach
    </div>

    {{-- Eje X: unas pocas etiquetas, en su columna. La primera y la ultima se
         alinean hacia dentro; centradas, se salian del grafico. --}}
    <div class="relative mt-1 h-4" aria-hidden="true">
        @foreach($columnas as $i => $c)
            @if(($c['corta'] ?? '') !== '')
                @php
                    $centro = ($i + 0.5) / max(1, $total) * 100;
                    // Con pocas columnas cada etiqueta va centrada bajo la
                    // suya; con muchas, los extremos se meten hacia dentro
                    // porque una fecha es mas ancha que su columna.
                    $sitio = $total > 12 && $i === 0
                        ? 'left: 0'
                        : ($total > 12 && $i === $total - 1 ? 'right: 0' : 'left: '.round($centro, 2).'%; transform: translateX(-50%)');
                @endphp
                <span class="absolute top-0 whitespace-nowrap text-[11px] leading-4 tabular-nums text-slate-500" style="{{ $sitio }}">{{ $c['corta'] }}</span>
            @endif
        @endforeach
    </div>
</figure>
