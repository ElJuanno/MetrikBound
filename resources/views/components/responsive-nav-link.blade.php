@props(['active'])

@php
// Mismo criterio que nav-link: filete de acento para la pagina activa y la
// escala de neutros del sistema para el resto.
$classes = ($active ?? false)
            ? 'block w-full border-l-4 border-accent-600 bg-slate-50 py-2 pe-4 ps-3 text-start text-base font-medium text-slate-800 transition-colors duration-150 focus:bg-slate-100 focus:outline-none'
            : 'block w-full border-l-4 border-transparent py-2 pe-4 ps-3 text-start text-base font-medium text-slate-600 transition-colors duration-150 hover:border-slate-300 hover:bg-slate-50 hover:text-slate-800 focus:border-slate-300 focus:bg-slate-50 focus:text-slate-800 focus:outline-none';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
