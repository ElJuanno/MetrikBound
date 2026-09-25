@props(['paginador'])

{{--
    Paginacion de los listados, en espanol y con los botones del sistema.

    La de Laravel escribia "Showing 1 to 20 of 36 results" en mitad de una
    pantalla en espanol (lang/es.json no traduce esas cadenas) y pintaba sus
    botones en el gris de Tailwind, fuera de la escala del producto.
--}}

@if($paginador && $paginador->hasPages())
    <nav {{ $attributes->merge(['class' => 'flex items-center justify-between gap-3 border-t border-slate-100 px-5 py-3']) }} aria-label="Paginación">
        <p class="text-xs text-slate-500">
            <span class="font-mono tabular-nums">{{ $paginador->firstItem() }}–{{ $paginador->lastItem() }}</span>
            de <span class="font-mono tabular-nums">{{ $paginador->total() }}</span>
        </p>
        <div class="flex items-center gap-2">
            @if($paginador->onFirstPage())
                <span class="btn-secondary min-h-9 cursor-not-allowed opacity-50" aria-disabled="true">Anterior</span>
            @else
                <a href="{{ $paginador->previousPageUrl() }}" class="btn-secondary min-h-9" rel="prev">Anterior</a>
            @endif
            <span class="font-mono text-xs tabular-nums text-slate-500">{{ $paginador->currentPage() }} / {{ $paginador->lastPage() }}</span>
            @if($paginador->hasMorePages())
                <a href="{{ $paginador->nextPageUrl() }}" class="btn-secondary min-h-9" rel="next">Siguiente</a>
            @else
                <span class="btn-secondary min-h-9 cursor-not-allowed opacity-50" aria-disabled="true">Siguiente</span>
            @endif
        </div>
    </nav>
@endif
