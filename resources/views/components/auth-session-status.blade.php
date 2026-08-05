@props(['status'])

{{-- Mismo gesto que el error, en verde de estado: filete y palabra. El
     relleno de color se reserva para el boton de confirmar. --}}
@if ($status)
    <div {{ $attributes->merge(['class' => 'border-l-2 border-ok-600 ps-3 text-sm font-medium text-ok-700']) }}>
        {{ $status }}
    </div>
@endif
