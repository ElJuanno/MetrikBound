<x-acceso titulo="Verifica tu correo" :lineas="['Revisa tu', 'correo.']" marca="correo"
          bajada="Te enviamos un enlace para confirmar tu dirección. Si no te llegó, te mandamos otro.">
    @if (session('status') == 'verification-link-sent')
        <p class="mb-6 border-l-2 border-ok-600 pl-3 text-sm text-ok-700" role="status">Listo: te enviamos un enlace nuevo al correo con el que te registraste.</p>
    @endif

    <form method="POST" action="{{ route('verification.send') }}" data-envio>
        @csrf
        <button type="submit" class="btn-primary portada-cta w-full" data-enviando="Enviando…">Enviarme otro enlace <span class="portada-flecha" aria-hidden="true">→</span></button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-8 text-sm text-slate-600">
        @csrf
        ¿No es tu cuenta?
        <button type="submit" class="text-slate-950 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">Salir</button>
    </form>
</x-acceso>
