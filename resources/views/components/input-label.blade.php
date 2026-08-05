@props(['value'])

{{-- El mismo rotulo de campo que escriben a mano las pantallas de acceso y
     la de nueva encuesta. Iba en gray-700, y `gray` es la escala de
     fabrica de Tailwind: tailwind.config.js no la redefine, asi que era el
     unico gris del producto que no habia elegido nadie. --}}
<label {{ $attributes->merge(['class' => 'mb-2 block text-sm font-semibold text-slate-800']) }}>
    {{ $value ?? $slot }}
</label>
