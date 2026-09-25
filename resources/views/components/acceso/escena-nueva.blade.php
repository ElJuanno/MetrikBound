{{-- Escena de "crear cuenta": una hoja en blanco que se arma sola.

     Los bloques caen uno a uno mientras el cronometro salta de tiempo en
     tiempo hasta 1:58, se pulsa Publicar y cae el sello. Es la promesa del
     titular —«tu primera encuesta, en dos minutos»— contada sin palabras.

     Sin animar se ve el ultimo fotograma: la hoja completa, 1:58 y el sello.
     Decorativo: aria-hidden en <x-acceso>. --}}
<div class="w-full max-w-md">
    <div class="escena-tarjeta overflow-hidden">
        <div class="flex items-center gap-3 bg-[#0c1315] px-4 py-2.5 text-[12px] text-slate-200">
            <span class="h-3.5 w-3.5 rounded-sm bg-accent-600"></span>
            <span>Encuesta nueva</span>
            <span class="ml-auto font-mono text-slate-400"><span class="escena-reloj"><span>
                <span>0:00</span><span>0:24</span><span>0:51</span><span>1:12</span><span>1:40</span><span>1:58</span>
            </span></span></span>
            <span class="escena-publicar rounded-md bg-white px-2.5 py-1 font-semibold text-slate-950">Publicar</span>
        </div>

        <div class="relative min-h-[330px] px-6 pb-8 pt-6">
            <div class="escena-cae-1 -mx-6 -mt-6 mb-6 flex items-center justify-between bg-slate-900 px-6 py-4 text-white">
                <span class="text-sm font-semibold">Clima del equipo</span>
                <span class="rounded-full bg-white px-2.5 py-1 text-[9px] font-semibold tracking-[.1em] text-slate-900">EQUIPO</span>
            </div>

            <div class="escena-cae-2">
                <div class="flex items-baseline gap-2">
                    <span class="font-mono text-base text-slate-300">01</span>
                    <p class="text-[13px] font-semibold text-slate-950">¿Cómo te sientes este mes?</p>
                </div>
                <div class="mt-2.5 flex gap-1.5">
                    @foreach([1, 2, 3, 4, 5] as $n)
                        <span class="grid h-7 flex-1 place-items-center rounded-md border border-slate-200 text-xs text-slate-500">{{ $n }}</span>
                    @endforeach
                </div>
            </div>

            <div class="escena-cae-3 mt-5">
                <div class="flex items-baseline gap-2">
                    <span class="font-mono text-base text-slate-300">02</span>
                    <p class="text-[13px] font-semibold text-slate-950">¿Recomendarías trabajar aquí?</p>
                </div>
                <div class="mt-2.5 grid grid-cols-2 gap-1.5 text-xs">
                    <span class="rounded-md border border-slate-200 py-1.5 text-center">Sí</span>
                    <span class="rounded-md border border-slate-200 py-1.5 text-center">No</span>
                </div>
            </div>

            <div class="escena-cae-4 mt-5">
                <div class="flex items-baseline gap-2">
                    <span class="font-mono text-base text-slate-300">03</span>
                    <p class="text-[13px] font-semibold text-slate-950">¿Qué cambiarías?</p>
                </div>
                <div class="mt-2.5 h-10 rounded-md border border-slate-200"></div>
            </div>

            <span class="escena-sello absolute bottom-6 right-6 rounded-md px-3 py-1.5 font-mono text-xs uppercase tracking-[.12em]">Publicada</span>
        </div>
    </div>
</div>
