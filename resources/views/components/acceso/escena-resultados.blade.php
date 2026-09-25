{{-- Escena de "entrar": lo que paso mientras no estabas.

     Tus resultados sobre la mesa, llega una respuesta, el contador rueda de 10
     a 11 y su barra crece. Los numeros son los de una encuesta de satisfaccion
     de prueba con diez entregas, mas la que llega; se marca como ejemplo.

     Sin animar se ve el ultimo fotograma: la respuesta ya llegada, 11 y la
     barra ya crecida. Decorativo: aria-hidden en <x-acceso>. --}}
@php
    $barras = [['Excelente', 60, true], ['Muy buena', 40, false], ['Buena', 40, false], ['Regular', 40, false], ['Mala', 20, false]];
@endphp
<div class="relative w-full max-w-md">
    <div class="escena-tarjeta p-6">
        <p class="text-sm font-semibold text-slate-950">Satisfacción del cliente</p>

        <div class="mt-5 grid grid-cols-3 divide-x divide-slate-100 border-y border-slate-100">
            <div class="py-3 pr-3">
                <p class="label-eyebrow">Respuestas</p>
                <p class="mt-1 flex font-mono text-2xl leading-none text-slate-950"><span>1</span><span class="escena-digito"><span><span>0</span><span>1</span></span></span></p>
            </div>
            <div class="px-3 py-3">
                <p class="label-eyebrow">Aperturas</p>
                <p class="mt-1 font-mono text-2xl text-slate-950">13</p>
            </div>
            <div class="py-3 pl-3">
                <p class="label-eyebrow">Hoy</p>
                <p class="mt-1 font-mono text-2xl text-slate-950">+1</p>
            </div>
        </div>

        <p class="mt-5 text-[13px] font-semibold text-slate-900">¿Cómo calificarías la calidad del producto?</p>
        <div class="mt-3 space-y-2">
            @foreach($barras as [$opcion, $ancho, $nueva])
                <div class="{{ $nueva ? 'escena-fila-nueva' : '' }} -mx-2 grid grid-cols-[80px_minmax(0,1fr)] items-center gap-3 rounded px-2 py-0.5 text-xs">
                    <span class="text-slate-600">{{ $opcion }}</span>
                    <span class="h-2 rounded-full bg-slate-100">
                        <span class="{{ $nueva ? 'escena-barra-nueva' : '' }} block h-full rounded-full bg-slate-800" style="width: {{ $nueva ? 80 : $ancho }}%"></span>
                    </span>
                </div>
            @endforeach
        </div>

        {{-- Abajo y no arriba: arriba lo tapaba el aviso de la respuesta nueva --}}
        <p class="mt-5 font-mono text-[10px] uppercase tracking-[.08em] text-slate-500">Ejemplo</p>
    </div>

    {{-- La respuesta que llega --}}
    <div class="escena-aviso absolute -right-6 -top-6 flex items-center gap-3 rounded-lg bg-white px-4 py-3">
        <span class="escena-punto h-2.5 w-2.5 flex-none rounded-full bg-ok-600"></span>
        <div class="text-xs">
            <p class="font-semibold text-slate-950">Nueva respuesta</p>
            <p class="text-slate-500">Marcos eligió «Excelente» · ahora</p>
        </div>
    </div>
</div>
