{{-- .btn-primary, como el resto del producto. Este iba en gray-800 con
     versalitas y tracking ancho: era el unico boton del producto que gritaba
     y encima en una escala que la configuracion no define. --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'btn-primary']) }}>
    {{ $slot }}
</button>
