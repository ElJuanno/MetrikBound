@props([
    'nombre',
    'etiqueta',
    'tipo' => 'text',
    'valor' => null,
    // Sin autocomplete, los gestores de contraseñas rellenan a ciegas o no
    // rellenan: username/current-password al entrar, new-password al crearla.
    'autocompletar' => null,
    'pista' => null,
    'requerido' => true,
    'enfocar' => false,
])
@php
    $id = $attributes->get('id', $nombre);
    $error = $errors->first($nombre);
    $esContrasena = $tipo === 'password';
    // El error va junto a su campo y enlazado a el: antes salian todos
    // amontonados arriba del formulario, sin decir de que campo era cada uno.
    $describe = $error ? $id.'-error' : ($pista ? $id.'-pista' : null);
@endphp
{{-- El campo se selecciona como un bloque del editor al recibir el foco:
     contorno bermellon y cuatro tiradores (resources/css/app.css). --}}
<div class="acceso-campo" @if($error) data-error @endif>
    <i></i><i></i><i></i><i></i>

    <label for="{{ $id }}" class="mb-1.5 block text-sm font-medium text-slate-800">{{ $etiqueta }}</label>

    <div class="relative">
        <input id="{{ $id }}"
               name="{{ $nombre }}"
               type="{{ $tipo }}"
               @unless($esContrasena) value="{{ old($nombre, $valor) }}" @endunless
               @if($autocompletar) autocomplete="{{ $autocompletar }}" @endif
               @if($requerido) required @endif
               @if($enfocar) autofocus @endif
               @if($error) aria-invalid="true" @endif
               @if($describe) aria-describedby="{{ $describe }}" @endif
               class="input {{ $esContrasena ? 'pr-11' : '' }}">

        @if($esContrasena)
            {{-- Oculto hasta que app.js lo active: sin JS no haria nada y
                 un boton que no responde es peor que no tenerlo. --}}
            <button type="button" class="acceso-ver" data-ver-contrasena="{{ $id }}"
                    aria-label="Mostrar contraseña" aria-pressed="false" hidden>
                <svg class="acceso-ojo-abierto h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg class="acceso-ojo-cerrado h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.4 10.4 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4"/><path d="M6.6 6.6A16.8 16.8 0 0 0 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
            </button>
        @endif
    </div>

    @if($error)
        <p id="{{ $id }}-error" class="mt-1.5 border-l-2 border-accent-600 pl-2 text-sm text-accent-700">{{ $error }}</p>
    @elseif($pista)
        <p id="{{ $id }}-pista" class="mt-1.5 text-xs text-slate-500">{{ $pista }}</p>
    @endif
</div>
