<x-acceso escena="nueva" titulo="Crear cuenta" :lineas="['Tu primera encuesta,', 'en dos minutos.']" marca="dos minutos">
    @if (session('message'))
        <p class="mb-6 border-l-2 border-ok-600 pl-3 text-sm text-ok-700" role="status">{{ session('message') }}</p>
    @endif

    <form method="POST" action="{{ route('register') }}" class="space-y-6" data-envio>
        @csrf

        <x-acceso.campo nombre="name" etiqueta="Nombre" autocompletar="name" enfocar />
        <x-acceso.campo nombre="email" etiqueta="Correo" tipo="email" autocompletar="email" />
        <x-acceso.campo nombre="password" etiqueta="Contraseña" tipo="password" autocompletar="new-password" pista="Mínimo 8 caracteres." />
        <x-acceso.campo nombre="password_confirmation" etiqueta="Repite la contraseña" tipo="password" autocompletar="new-password" />

        <button type="submit" class="btn-primary portada-cta w-full" data-enviando="Creando tu cuenta…">Crear cuenta <span class="portada-flecha" aria-hidden="true">→</span></button>
    </form>

    {{-- Solo si Google esta configurado: sin GOOGLE_CLIENT_ID la redireccion sale sin
         client_id y Google responde con un error 400. --}}
    @if(config('services.google.client_id'))
        <a href="{{ route('auth.google') }}" class="btn-secondary mt-3 w-full">Continuar con Google</a>
    @endif

    <p class="mt-8 text-sm text-slate-600">
        ¿Ya tienes cuenta?
        <a href="{{ route('login') }}" class="text-slate-950 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">Entrar</a>
    </p>
</x-acceso>
