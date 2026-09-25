@props(['serie', 'titulo' => 'Respuestas por día'])

@php
    // Columnas por dia, en HTML y no en SVG: cada columna es su propia caja,
    // asi que el tooltip, el area de toque y el crecimiento desde la linea
    // base son CSS y no geometria recalculada.
    //
    // Antes esto era un sparkline de 14 puntos sin ejes, sin numeros y sin
    // nada al pasar el raton: se veia una forma y no se podia leer ningun dia.
    $dias = collect($serie ?: [])->values();
    $n = $dias->count();
    $max = (int) $dias->max('total');

    // Techo minimo de 4: con una respuesta suelta y techo 1, esa columna
    // llenaba la grafica entera y un dia tranquilo parecia un pico.
    $techo = max($max, 4);

    // Una sola etiqueta directa: el dia mas alto (el ultimo si empatan).
    // Un numero sobre cada columna es ruido.
    $indiceMax = $max > 0 ? $dias->keys()->filter(fn ($i) => $dias[$i]['total'] === $max)->last() : null;

    $hoy = now()->startOfDay();
    $fechaLarga = function ($fecha) use ($hoy) {
        return $fecha->isSameDay($hoy) ? 'Hoy' : ucfirst($fecha->isoFormat('ddd D [de] MMM'));
    };
    $respuestas = fn (int $n) => $n.' '.($n === 1 ? 'respuesta' : 'respuestas');
@endphp

@if($n)
    <figure {{ $attributes->merge(['class' => 'w-full']) }}>
        {{-- La version visual va oculta al lector de pantalla: su equivalente
             es la tabla de abajo, que dice lo mismo dia por dia. --}}
        <div class="relative h-28" aria-hidden="true">
            <div class="flex h-full items-end gap-[2px] border-b border-slate-300">
                @foreach($dias as $i => $dia)
                    @php
                        $alto = $dia['total'] > 0 ? max(4, round($dia['total'] / $techo * 100, 1)) : 0;
                        // El tooltip no puede salirse de la tarjeta: en los
                        // bordes se ancla al lado de dentro.
                        $ancla = $i < 4 ? 'left-0' : ($i > $n - 5 ? 'right-0' : 'left-1/2 -translate-x-1/2');
                    @endphp
                    {{-- La columna entera es el area de raton, no la barra:
                         un dia con una respuesta mide 4px y no se puede apuntar. --}}
                    <div class="group relative flex h-full min-w-0 flex-1 items-end justify-center" data-dia="{{ $dia['fecha']->toDateString() }}">
                        <span class="absolute inset-x-0 bottom-0 top-0 rounded-t-[4px] bg-slate-100 opacity-0 transition-opacity duration-100 group-hover:opacity-100"></span>
                        @if($alto > 0)
                            <span class="crece-y relative block w-full max-w-[18px] rounded-t-[4px] bg-slate-700" style="height: {{ $alto }}%" data-serie></span>
                        @endif
                        @if($i === $indiceMax)
                            <span class="pointer-events-none absolute left-1/2 -translate-x-1/2 font-mono text-[11px] leading-none text-slate-700" style="bottom: calc({{ $alto }}% + 4px)">{{ $dia['total'] }}</span>
                        @endif
                        <span class="pointer-events-none invisible absolute z-10 {{ $ancla }} whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-xs text-white opacity-0 shadow-menu transition-opacity duration-100 group-hover:visible group-hover:opacity-100" style="bottom: calc({{ $alto }}% + {{ $i === $indiceMax ? 20 : 6 }}px)">
                            {{ $fechaLarga($dia['fecha']) }} · <span class="font-mono">{{ $respuestas($dia['total']) }}</span>
                        </span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="mt-1.5 flex justify-between font-mono text-[11px] text-slate-500" aria-hidden="true">
            <span>{{ $dias->first()['fecha']->isoFormat('D MMM') }}</span>
            <span>{{ $dias[intdiv($n, 2)]['fecha']->isoFormat('D MMM') }}</span>
            <span>Hoy</span>
        </div>

        <table class="sr-only">
            <caption>{{ $titulo }}</caption>
            <thead><tr><th scope="col">Día</th><th scope="col">Respuestas</th></tr></thead>
            <tbody>
                @foreach($dias as $dia)
                    <tr><th scope="row">{{ $fechaLarga($dia['fecha']) }}</th><td>{{ $dia['total'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </figure>
@endif
