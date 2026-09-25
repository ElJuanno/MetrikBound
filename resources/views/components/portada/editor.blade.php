{{-- El editor en miniatura: la misma pieza en la portada y en las pantallas de
     acceso, para que no haya dos dibujos del producto que se separen. Lo anima
     portada.js cuando la pagina lleva [data-portada]. --}}
{{-- Decorativo: lo describe el texto de al lado. portada.js lo
     recorre en bucle por estados (limpia, acerca, arrastra,
     suelta, responde, guarda, reposo) escribiendo data-estado.
     Aqui no se escribe ninguno: sin JS, con menos movimiento o
     en pausa, se ve el ultimo fotograma, completo y quieto. --}}
<div class="portada-editor" data-portada-guion aria-hidden="true">
    <div class="portada-barra">
        <span class="h-4 w-4 rounded-sm bg-accent-600"></span>
        <span class="truncate">Satisfacción del cliente</span>
        <span class="portada-estado ml-auto font-mono text-[10.5px] uppercase tracking-[.06em] text-slate-400"><i></i><span data-portada-estado>Guardado</span></span>
    </div>
    <div class="portada-cuerpo">
        <div class="portada-rail"><span></span><span></span><span></span><span></span></div>
        <div class="portada-mesa">
            <div class="portada-regla">
                @for($mm = 0; $mm <= 240; $mm += 20)
                    <span style="left: {{ $mm / 10 * 24 }}px">{{ $mm }}</span>
                @endfor
            </div>
            <div class="portada-regla-v"></div>
            <div class="portada-eco"></div>

            <div class="portada-hoja">
                <div class="flex items-center justify-between bg-slate-900 px-5 py-4 text-white">
                    <span class="text-[13px] font-semibold sm:text-[15px]">Satisfacción del cliente</span>
                    <span class="rounded-full bg-white px-2.5 py-1 text-[9px] font-semibold tracking-[.1em] text-slate-900">CLIENTES</span>
                </div>

                {{-- La guia que se enciende al soltar el bloque: su borde izquierdo --}}
                <span class="portada-guia-v"></span>

                <div class="px-5 pt-5">
                    <div class="flex items-baseline gap-2">
                        <span class="font-mono text-lg text-slate-300">01</span>
                        <p class="text-[13px] font-semibold">¿Cómo calificarías la atención recibida?</p>
                    </div>
                    <div class="mt-3 flex gap-1.5">
                        @foreach([1, 2, 3, 4, 5] as $n)
                            <span class="grid h-8 flex-1 place-items-center rounded-md border text-xs {{ $n === 4 ? 'portada-elige border-accent-600 bg-accent-50 text-slate-950' : 'border-slate-200 text-slate-500' }}">{{ $n }}</span>
                        @endforeach
                    </div>
                </div>

                <div class="portada-seleccion mx-5 mt-6 w-[62%]">
                    <i></i><i></i><i></i><i></i>
                    {{-- Lo que diria el inspector: la misma x y el mismo ancho que marca la regla --}}
                    <span class="portada-medida"><b data-portada-x>x 20</b><span class="hidden sm:inline"> · w 62%</span></span>
                    <div class="flex items-baseline gap-2">
                        <span class="font-mono text-lg text-slate-300">02</span>
                        <p class="text-[13px] font-semibold">¿Volverías a comprarnos?</p>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-1.5 text-xs">
                        <span class="rounded-md border border-slate-200 py-2 text-center">Sí</span>
                        <span class="rounded-md border border-slate-200 py-2 text-center">No</span>
                    </div>
                    <svg class="portada-cursor" viewBox="0 0 24 24" fill="#141c1e" stroke="#fff" stroke-width="1.5" stroke-linejoin="round">
                        <path d="M4 3l15 7-6.5 2L10 19z"/>
                    </svg>
                </div>

                {{-- En un telefono sobra: el editor tiene que caber sobre el pliegue --}}
                <div class="hidden px-5 pt-6 sm:block">
                    <div class="flex items-baseline gap-2">
                        <span class="font-mono text-lg text-slate-300">03</span>
                        <p class="text-[13px] font-semibold">¿Qué deberíamos mejorar?</p>
                    </div>
                    <div class="mt-3 rounded-md border border-slate-200 px-3 py-3 text-xs text-slate-700">
                        <span class="portada-escribe">Que los envíos lleguen antes.</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
