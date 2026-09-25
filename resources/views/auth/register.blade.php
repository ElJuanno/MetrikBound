<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear cuenta - MetrikBound</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen text-slate-950 antialiased">
    <main class="grid min-h-screen xl:grid-cols-[minmax(0,1fr)_580px]">
        <section class="hidden bg-slate-950 p-12 text-white xl:flex xl:flex-col xl:justify-between">
            <a href="{{ route('welcome') }}"><x-logo cromo class="h-12 w-auto text-white" /></a>
            <div>
                <p class="text-sm font-semibold uppercase tracking-wide text-accent-300">Empieza gratis</p>
                <h1 class="display-title mt-4 text-white">Crea un espacio para preguntar y medir.</h1>
                <div class="mt-8 grid max-w-xl grid-cols-2 gap-3">
                    @foreach(['Encuestas publicas', 'Registro opcional', 'Resultados claros', 'Plantillas listas'] as $item)
                        <div class="rounded-lg border border-white/10 bg-white/5 p-4 text-sm font-semibold">{{ $item }}</div>
                    @endforeach
                </div>
            </div>
            <p class="text-sm text-slate-400">Listo para tu primera encuesta.</p>
        </section>

        <section class="flex items-center justify-center px-4 py-10 sm:px-6 lg:py-14">
            <div class="w-full max-w-md">
                <div class="mb-8 xl:hidden">
                    <a href="{{ route('welcome') }}"><x-logo nombre class="w-40" /></a>
                </div>

                <div class="card p-6 sm:p-9">
                    <div class="page-kicker">Registro</div>
                    <h1 class="page-title mt-3">Crear cuenta</h1>
                    <p class="page-subtitle">
                        @if(session('message'))
                            {{ session('message') }}
                        @else
                            Crea tu workspace y empieza a construir encuestas en minutos.
                        @endif
                    </p>

                    @if ($errors->any())
                        <div class="mt-5 space-y-1 border-l-2 border-accent-600 pl-4 text-sm text-accent-700">
                            @foreach ($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    @endif

                    <form method="POST" action="{{ route('register') }}" class="mt-7 space-y-5">
                        @csrf
                        <div>
                            <label for="name" class="mb-2 block text-sm font-semibold text-slate-800">Nombre</label>
                            <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus class="input" placeholder="Juan Perez">
                        </div>

                        <div>
                            <label for="email" class="mb-2 block text-sm font-semibold text-slate-800">Correo</label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required class="input" placeholder="tu@correo.com">
                        </div>

                        <div>
                            <label for="password" class="mb-2 block text-sm font-semibold text-slate-800">Contraseña</label>
                            <input id="password" name="password" type="password" required class="input" placeholder="Minimo 8 caracteres">
                        </div>

                        <div>
                            <label for="password_confirmation" class="mb-2 block text-sm font-semibold text-slate-800">Confirmar contraseña</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" required class="input" placeholder="Repite tu contraseña">
                        </div>

                        <button type="submit" class="btn-primary w-full">Crear cuenta</button>
                    </form>

                    {{-- Solo si Google esta configurado: sin GOOGLE_CLIENT_ID la redireccion sale sin
                         client_id y Google responde con un error 400. El boton mandaba a todo el
                         mundo a una pagina de error. --}}
                    @if(config('services.google.client_id'))
                    <a href="{{ route('auth.google') }}" class="btn-secondary mt-4 w-full">Continuar con Google</a>
                    @endif

                    <p class="mt-6 text-center text-sm text-slate-600">
                        ¿Ya tienes cuenta?
                        <a href="{{ route('login') }}" class="font-semibold text-slate-700">Iniciar sesión</a>
                    </p>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
