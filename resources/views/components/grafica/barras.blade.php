@props(['filas' => [], 'total' => 0, 'unidad' => null])

{{--
    Distribucion de opciones: barras HORIZONTALES, en el orden en que el
    autor puso las opciones. Ordenarlas por votos cambiaria el sitio de cada
    opcion segun el dato y la escala (Excelente…Mala) dejaria de leerse.

    Una sola serie, un solo color, y la ganadora no se pinta distinta: el
    largo ya dice cual es. La barra es slate-800 (#2c3638): 12.41:1 sobre la
    tarjeta blanca y 11.03:1 sobre su carril slate-100. El carril es rejilla
    (1.13:1): no significa nada por si solo y por eso puede no llegar a 3:1.

    La lista ES el equivalente legible: cada fila lleva la opcion y sus
    numeros como texto. La barra es aria-hidden, y el tooltip tambien, porque
    repite lo que la fila ya dice.
--}}
@php
    $total = (int) $total;
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',');
@endphp

<ul {{ $attributes->merge(['class' => 'aparece-lista space-y-0.5']) }}>
    @foreach($filas as $fila)
        @php
            $n = (int) ($fila['count'] ?? 0);
            $pct = max(0, min(100, (float) ($fila['percentage'] ?? 0)));
            $enlace = $fila['href'] ?? null;

            $cifra = $unidad === 'pts'
                ? $n.' pts'
                : $n.' · '.$fmt($pct).'%';

            $pista = $unidad === 'pts'
                ? '«'.$fila['label'].'» suma '.$n.' puntos de ranking'
                : '«'.$fila['label'].'»: '.$n.' de '.$total.' · '.$fmt($pct).'%';
        @endphp
        <li>
            <{{ $enlace ? 'a' : 'div' }}
                @if($enlace) href="{{ $enlace }}" @endif
                class="group relative -mx-2 grid grid-cols-[minmax(0,5fr)_minmax(0,4fr)_auto] items-center gap-x-3 rounded-md px-2 py-1.5 outline-offset-0 transition-colors duration-150 hover:bg-slate-50 focus-visible:bg-slate-50 sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)_auto]">
                {{-- En una sola fila tambien en movil: con la barra en un
                     renglon aparte, cinco opciones median 90px mas. La
                     etiqueta larga parte en dos lineas en vez de cortarse. --}}
                <span class="line-clamp-2 break-words text-sm leading-5 text-slate-800" title="{{ $fila['label'] }}">{{ $fila['label'] }}</span>

                {{-- Extremo de datos redondeado 4px, cuadrado contra la base --}}
                <span class="relative h-2.5 bg-slate-100" aria-hidden="true">
                    <span class="crece-x absolute inset-y-0 left-0 rounded-r-[4px] bg-slate-800 transition-colors duration-150 group-hover:bg-slate-950"
                          style="width: {{ $pct }}%"></span>
                </span>

                <span class="whitespace-nowrap text-right text-xs tabular-nums text-slate-600">{{ $cifra }}</span>

                @if($enlace)
                    <span class="sr-only">. Ver solo a quienes respondieron esto</span>
                @endif

                <span class="pointer-events-none absolute bottom-full left-2 z-30 mb-1 max-w-[calc(100%-1rem)] rounded-md bg-slate-950 px-2.5 py-1.5 text-xs leading-snug text-white opacity-0 shadow-menu transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100"
                      aria-hidden="true">
                    {{ $pista }}
                    @if($enlace)
                        <span class="mt-0.5 block text-slate-400">Clic para ver solo a quienes respondieron esto</span>
                    @endif
                </span>
            </{{ $enlace ? 'a' : 'div' }}>
        </li>
    @endforeach
</ul>
