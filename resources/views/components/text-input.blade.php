@props(['disabled' => false])

{{-- .input es el campo del sistema: mismo borde, mismo alto y el anillo de
     foco en el acento. Antes traia su propio borde gris de fabrica y un foco
     gris, de modo que el mismo formulario tenia dos tipos de campo segun si
     la vista usaba el componente o escribia la clase. --}}
<input {{ $disabled ? 'disabled' : '' }} {!! $attributes->merge(['class' => 'input']) !!}>
