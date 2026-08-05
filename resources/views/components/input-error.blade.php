@props(['messages'])

{{--
    El error se dice con filete y palabra, no con relleno.

    Convivian rose-600 y red-600 para el mismo rol, a veces en el
    mismo archivo. Los dos alias resuelven al acento, asi que el color ya era
    el mismo: lo que faltaba era una sola forma. Es esta, y el resto de las
    vistas la repite igual.
--}}
@if ($messages)
    <ul {{ $attributes->merge(['class' => 'space-y-1 border-l-2 border-accent-600 ps-3 text-sm text-accent-700']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
