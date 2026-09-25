<x-acceso titulo="Confirma tu contraseña" :lineas="['Confirma que', 'eres tú.']" marca="eres tú"
          bajada="Es una zona protegida: escribe tu contraseña para seguir.">
    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-6" data-envio>
        @csrf

        <x-acceso.campo nombre="password" etiqueta="Contraseña" tipo="password" autocompletar="current-password" enfocar />

        <button type="submit" class="btn-primary portada-cta w-full" data-enviando="Comprobando…">Seguir <span class="portada-flecha" aria-hidden="true">→</span></button>
    </form>
</x-acceso>
