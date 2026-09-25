<x-acceso titulo="Nueva contraseña" :lineas="['Elige una', 'contraseña nueva.']" marca="nueva">
    <form method="POST" action="{{ route('password.store') }}" class="space-y-6" data-envio>
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <x-acceso.campo nombre="email" etiqueta="Correo" tipo="email" autocompletar="username" :valor="$request->email" />
        <x-acceso.campo nombre="password" etiqueta="Contraseña nueva" tipo="password" autocompletar="new-password" pista="Mínimo 8 caracteres." enfocar />
        <x-acceso.campo nombre="password_confirmation" etiqueta="Repite la contraseña" tipo="password" autocompletar="new-password" />

        <button type="submit" class="btn-primary portada-cta w-full" data-enviando="Guardando…">Guardar y entrar <span class="portada-flecha" aria-hidden="true">→</span></button>
    </form>
</x-acceso>
