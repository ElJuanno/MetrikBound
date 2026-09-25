<x-acceso escena="resultados" titulo="Entrar" :lineas="['Vuelve a tus', 'encuestas.']" marca="encuestas">
    @if (session('status'))
        <p class="mb-6 border-l-2 border-ok-600 pl-3 text-sm text-ok-700" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('login') }}" class="space-y-6" data-envio>
        @csrf

        <x-acceso.campo nombre="email" etiqueta="Correo" tipo="email" autocompletar="username" enfocar />
        <x-acceso.campo nombre="password" etiqueta="Contraseña" tipo="password" autocompletar="current-password" />

        <div class="flex items-center justify-between gap-3 text-sm">
            <label class="inline-flex items-center gap-2 text-slate-600">
                <input type="checkbox" name="remember" class="rounded border-slate-300 text-slate-900 focus:ring-accent-600">
                Recordarme
            </label>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="text-slate-700 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">¿Olvidaste tu contraseña?</a>
            @endif
        </div>

        <button type="submit" class="btn-primary portada-cta w-full" data-enviando="Entrando…">Entrar <span class="portada-flecha" aria-hidden="true">→</span></button>
    </form>

    {{-- Solo si Google esta configurado: sin GOOGLE_CLIENT_ID la redireccion sale sin
         client_id y Google responde con un error 400. --}}
    @if(config('services.google.client_id'))
        <a href="{{ route('auth.google') }}" class="btn-secondary mt-3 w-full">Continuar con Google</a>
    @endif

    <p class="mt-8 text-sm text-slate-600">
        ¿No tienes cuenta?
        <a href="{{ route('register') }}" class="text-slate-950 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">Crear una</a>
    </p>
</x-acceso>
