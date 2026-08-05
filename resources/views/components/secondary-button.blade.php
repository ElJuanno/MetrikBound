{{-- .btn-secondary, como el resto del producto. --}}
<button {{ $attributes->merge(['type' => 'button', 'class' => 'btn-secondary disabled:opacity-25']) }}>
    {{ $slot }}
</button>
