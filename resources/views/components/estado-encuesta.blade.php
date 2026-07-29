@props(['survey'])

@php
    // Cuatro estados, no dos. Publicada fuera de ventana no acepta nada, y
    // eso tiene que verse distinto a publicada y abierta.
    if ($survey->status !== 'published') {
        [$texto, $clase] = ['Borrador', 'badge-gray'];
    } elseif ($survey->hasClosed()) {
        [$texto, $clase] = ['Cerrada', 'badge-gray'];
    } elseif ($survey->isScheduled()) {
        [$texto, $clase] = ['Programada', 'badge-warning'];
    } else {
        [$texto, $clase] = ['Publicada', 'badge-success'];
    }
@endphp

<span {{ $attributes->merge(['class' => $clase]) }}>{{ $texto }}</span>
