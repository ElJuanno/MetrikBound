<x-acceso titulo="Recuperar la contraseña" :lineas="['¿Olvidaste tu', 'contraseña?']" marca="contraseña"
          bajada="Escribe tu correo y te enviamos un enlace para elegir una nueva.">
    @if (session('status'))
        <p class="mb-6 border-l-2 border-ok-600 pl-3 text-sm text-ok-700" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="space-y-6" data-envio>
        @csrf

        <x-acceso.campo nombre="email" etiqueta="Correo" tipo="email" autocompletar="email" enfocar />

        <button type="submit" class="btn-primary portada-cta w-full" data-enviando="Enviando…">Enviarme el enlace <span class="portada-flecha" aria-hidden="true">→</span></button>
    </form>

    <p class="mt-8 text-sm text-slate-600">
        ¿Te acordaste?
        <a href="{{ route('login') }}" class="text-slate-950 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">Volver a entrar</a>
    </p>
</x-acceso>
