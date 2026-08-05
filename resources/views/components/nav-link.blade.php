@props(['active'])

@php
// El acento marca la pagina donde estas como filete, no como relleno. Antes
// el filete era indigo-400 y el texto gray-*: `indigo` es un alias que ya
// resuelve al acento y `gray` es la escala de fabrica, que la configuracion
// no define.
$classes = ($active ?? false)
            ? 'inline-flex items-center border-b-2 border-accent-600 px-1 pt-1 text-sm font-medium leading-5 text-slate-950 transition-colors duration-150 focus:outline-none'
            : 'inline-flex items-center border-b-2 border-transparent px-1 pt-1 text-sm font-medium leading-5 text-slate-500 transition-colors duration-150 hover:border-slate-300 hover:text-slate-700 focus:border-slate-300 focus:text-slate-700 focus:outline-none';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
