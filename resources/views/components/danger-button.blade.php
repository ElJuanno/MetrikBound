{{-- Confirmar algo irreversible es el unico sitio donde el acento rellena
     en vez de trazar, y por eso usa el 700: es el tono pensado para llevar
     texto blanco encima. Antes era rose/red-600 con versalitas, es decir el
     mismo color con otro nombre y otra forma. --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex min-h-10 items-center justify-center gap-2 rounded-md bg-accent-700 px-4 py-2 text-sm font-medium text-white transition-colors duration-150 hover:bg-accent-800']) }}>
    {{ $slot }}
</button>
