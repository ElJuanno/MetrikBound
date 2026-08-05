<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">

  <title>@yield('title', config('app.name').' — Builder')</title>
  {{-- SVG primero para quien lo soporta; los PNG son el respaldo, y el de
         iOS tiene que ser PNG si o si porque ahi el SVG se ignora. --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-metrikbound.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    <meta name="theme-color" content="#2f6feb">

  {{-- Fuentes: catalogo unico en config/builder.php.
       El script va antes de @vite: config.js lee __BUILDER_FONTS__ al evaluarse. --}}
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="{{ \App\Support\BuilderFonts::googleFontsUrl() }}" rel="stylesheet">
  <script>window.__BUILDER_FONTS__ = @json(\App\Support\BuilderFonts::forJavascript());</script>

  {{-- builder.css despues de app.css: sus tokens pisan a los de Tailwind --}}
  @vite([
    'resources/css/app.css',
    'resources/css/builder.css',
    'resources/js/app.js',
    'resources/js/builder.js',
  ])

  {{-- Estilos del aviso, que es markup nuevo de este mismo archivo. Los
       colores salen de los tokens de builder.css, no de hexes propios, para
       que el aviso siga al tema del cromo en vez de quedarse aparte. --}}
  <style>
    /* Flota sobre el editor en vez de empujarlo hacia abajo: .builderApp mide
       calc(100vh - 78px) contando solo la barra superior, asi que una franja
       con altura propia dejaria el pie del editor fuera de la pantalla. */
    .avisoEditor{
      position:fixed;
      top:88px;
      left:50%;
      transform:translateX(-50%);
      z-index:130;
      max-width:min(760px, calc(100vw - 36px));
      display:flex;
      align-items:center;
      gap:10px;
      padding:10px 12px;
      border-radius:var(--r-flota, 14px);
      box-shadow:var(--flota, 0 14px 30px -12px rgba(0,0,0,.45));
      background:var(--bg2);
      color:var(--ink);
      font-size:12.5px;
    }

    .avisoEditor[hidden]{ display:none; }

    /* Con la barra superior en tres filas, un top fijo caeria encima */
    @media (max-width: 860px){
      .avisoEditor{
        position:static;
        transform:none;
        max-width:100%;
        border-radius:0;
      }
    }

    .avisoPunto{
      width:9px;
      height:9px;
      flex:0 0 auto;
      border-radius:999px;
      background:var(--good);
    }

    .avisoEditor[data-tono="error"] .avisoPunto{ background:var(--danger); }

    .avisoTexto{ font-weight:600; }

    .avisoEnlace{
      flex:1 1 240px;
      min-width:0;
      max-width:520px;
      padding:6px 9px;
      border:1px solid var(--line);
      border-radius:5px;
      /* El enlace es un campo de solo lectura: se hunde, no se levanta */
      background:var(--bg);
      color:var(--muted);
      font-size:12px;
    }

    .avisoCopiar,
    .avisoCerrar{
      border:1px solid var(--line);
      background:var(--panel2);
      color:var(--ink);
      border-radius:5px;
      padding:6px 11px;
      font-size:12px;
      font-weight:600;
      cursor:pointer;
    }

    .avisoCerrar{
      margin-left:auto;
      padding:6px 10px;
      line-height:1;
    }

    .publicarForm{
      display:flex;
      margin:0;
    }
  </style>

  @stack('styles')
</head>
<body>
  <div class="builderShell">
    <header class="builderTopbar">
      <div class="topLeft">
        <div class="brandBadge">
          <div class="brandDot"></div>
          <div class="brandText">
            <div class="brandTitle">@yield('subtitle', 'Builder')</div>
            <div class="brandSub">Editor visual de encuestas</div>
          </div>
        </div>
      </div>

      <div class="topCenter">
        <div class="zoomWrap">
          <label for="builderZoom">Zoom</label>
          <input id="builderZoom" type="range" min="25" max="200" step="5" value="100">
          <div class="zoomVal" id="builderZoomVal">100%</div>
        </div>

        {{-- Se enciende solo cuando alguna pregunta lleva puntos. Sin esto,
             ponias la clave de correccion y nada te confirmaba que la
             encuesta hubiera pasado a ser un examen. --}}
        <div class="examenChip" id="examenChip" hidden>
          <span class="examenPunto"></span>
          <span id="examenTexto">Examen</span>
        </div>

        <div class="cloudStatus">
          <span class="cloudDot" id="cloudDot"></span>
          <span class="cloudText" id="cloudText">Guardado</span>
          <span class="cloudTime" id="cloudTime">ahora</span>
        </div>
      </div>

      <div class="topRight">
        <button type="button" class="topBtn" id="themeToggle">Oscuro</button>

        <a href="{{ url()->previous() }}" class="topBtn" style="text-decoration:none;">Volver</a>

        @if(isset($survey) && !empty($survey->share_token) && \Illuminate\Support\Facades\Route::has('surveys.public.show'))
          <a href="{{ route('surveys.public.show', $survey->share_token) }}?mode=anonymous" target="_blank" class="topBtn" style="text-decoration:none;">
            Vista previa
          </a>
        @else
          <button type="button" class="topBtn" onclick="alert('Esta encuesta aún no tiene token público disponible.')">
            Vista previa
          </button>
        @endif

        <div class="shareWrap">
          <button type="button" class="topBtn" id="shareToggle">Compartir</button>

          <div class="shareMenu" id="shareMenu">
            <div class="shareMenuTitle">¿Cómo deseas compartir?</div>

            <button type="button" class="shareModeBtn active" data-mode="anonymous">
              Responder de forma anónima
              <div class="shareModeSub">No se solicita inicio de sesión para contestar.</div>
            </button>

            <button type="button" class="shareModeBtn" data-mode="registered">
              Responder con registro
              <div class="shareModeSub">El usuario debe iniciar sesión antes de responder.</div>
            </button>

            <div class="shareLine"></div>

            <label class="shareLabel">Enlace público</label>
            <input id="shareLinkOutput" class="shareInput" type="text" readonly>

            <button type="button" class="shareCopyBtn" id="copyShareLink">Copiar enlace</button>

            @if(isset($survey) && $survey->status !== 'published')
              {{-- Al dueno el enlace le abre igual, porque ?mode= saltea el
                   chequeo de estado. A nadie mas: lo prueba, le funciona, lo
                   reparte y recien ahi se entera de que no abria. --}}
              <div class="shareWarn">
                <strong>Todavía es un borrador.</strong>
                Este enlace te funciona a ti, pero a nadie más hasta que la publiques.
                <form method="POST" action="{{ route('surveys.publish', $survey) }}" data-publicar>
                  @csrf
                  <button type="submit" class="shareWarnBtn">Publicar ahora</button>
                </form>
              </div>
            @elseif(isset($survey) && ! $survey->isAcceptingResponses())
              <div class="shareWarn">
                <strong>{{ $survey->hasClosed() ? 'La encuesta ya cerró.' : 'Todavía no abrió.' }}</strong>
                Está publicada, pero fuera de su ventana de respuestas no recibe nada.
              </div>
            @endif
          </div>
        </div>

        @if(isset($survey))
          {{-- Publicar vivia dentro del menu Compartir: para poner una encuesta
               en el aire habia que abrir un menu que promete otra cosa. El
               envio lo retrasa main.js hasta que el autosave termina. --}}
          <form method="POST" action="{{ route('surveys.publish', $survey) }}" data-publicar class="publicarForm">
            @csrf
            <button type="submit" class="topBtn primary" id="publicarBtn">
              {{ $survey->status === 'published' ? 'Publicar cambios' : 'Publicar' }}
            </button>
          </form>
        @endif
      </div>
    </header>

    @php
      $avisoTexto = session('success') ?? session('error');
      $avisoEnlace = session('enlacePublico');
    @endphp

    {{-- publish() vuelve al editor con el aviso en sesion, y hasta ahora este
         layout no leia session(): publicabas y la pantalla quedaba igual, sin
         confirmacion y sin el enlace que acababa de empezar a funcionar. --}}
    {{-- role="status" para que el aviso se anuncie al aparecer: el color del
         punto no es informacion para quien no lo ve. --}}
    <div class="avisoEditor" id="avisoEditor" role="status" data-tono="{{ session('error') ? 'error' : 'ok' }}" @if(! $avisoTexto) hidden @endif>
      <span class="avisoPunto" aria-hidden="true"></span>
      <span class="avisoTexto" id="avisoTexto">{{ $avisoTexto }}</span>

      @if($avisoEnlace)
        <input class="avisoEnlace" id="avisoEnlace" type="text" readonly value="{{ $avisoEnlace }}" aria-label="Enlace público de la encuesta">
        <button type="button" class="avisoCopiar" id="avisoCopiar">Copiar enlace</button>
      @endif

      <button type="button" class="avisoCerrar" id="avisoCerrar" aria-label="Cerrar el aviso">&times;</button>
    </div>

    <div class="builderViewport">
      @yield('content')
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const root = document.body;
      const themeToggle = document.getElementById('themeToggle');
      const savedTheme = localStorage.getItem('builder_theme') || 'light';

      if (savedTheme === 'dark') {
        root.setAttribute('data-theme', 'dark');
        if (themeToggle) themeToggle.textContent = 'Claro';
      }

      if (themeToggle) {
        themeToggle.addEventListener('click', () => {
          const isDark = root.getAttribute('data-theme') === 'dark';

          if (isDark) {
            root.removeAttribute('data-theme');
            localStorage.setItem('builder_theme', 'light');
            themeToggle.textContent = 'Oscuro';
          } else {
            root.setAttribute('data-theme', 'dark');
            localStorage.setItem('builder_theme', 'dark');
            themeToggle.textContent = 'Claro';
          }
        });
      }

      // El zoom lo maneja resources/js/builder/main.js: ahi tambien se
      // convierten las coordenadas del raton, que es lo que antes faltaba
      // (arrastrar con zoom != 100% movia el bloque a distinta velocidad).

      const shareToggle = document.getElementById('shareToggle');
      const shareMenu = document.getElementById('shareMenu');
      const shareLinkOutput = document.getElementById('shareLinkOutput');
      const copyShareLink = document.getElementById('copyShareLink');
      const shareButtons = document.querySelectorAll('.shareModeBtn');

      let shareMode = 'anonymous';

      function buildShareUrl() {
        @if(isset($survey) && !empty($survey->share_token) && \Illuminate\Support\Facades\Route::has('surveys.public.show'))
          const base = `{{ route('surveys.public.show', $survey->share_token) }}`;
        @elseif(isset($survey))
          const base = `{{ url('/s/'.($survey->share_token ?? 'sin-token')) }}`;
        @else
          const base = window.location.href;
        @endif

        const url = new URL(base, window.location.origin);
        url.searchParams.set('mode', shareMode);
        return url.toString();
      }

      function refreshShareLink() {
        if (shareLinkOutput) {
          shareLinkOutput.value = buildShareUrl();
        }
      }

      if (shareToggle && shareMenu) {
        shareToggle.addEventListener('click', (e) => {
          e.stopPropagation();
          shareMenu.classList.toggle('show');
          refreshShareLink();
        });
      }

      shareButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
          shareMode = btn.dataset.mode || 'anonymous';
          shareButtons.forEach((b) => b.classList.remove('active'));
          btn.classList.add('active');
          refreshShareLink();
        });
      });

      if (copyShareLink) {
        copyShareLink.addEventListener('click', async () => {
          try {
            await navigator.clipboard.writeText(shareLinkOutput.value);
            const old = copyShareLink.textContent;
            copyShareLink.textContent = 'Enlace copiado';
            setTimeout(() => copyShareLink.textContent = old, 1200);
          } catch (e) {
            shareLinkOutput.select();
            document.execCommand('copy');
          }
        });
      }

      document.addEventListener('click', (e) => {
        if (!e.target.closest('.shareWrap') && shareMenu) {
          shareMenu.classList.remove('show');
        }
      });

      // Aviso de sesion: el enlace se copia desde aquí porque es lo primero
      // que se hace tras publicar, y buscarlo otra vez en Compartir sobra.
      const avisoEditor = document.getElementById('avisoEditor');
      const avisoEnlace = document.getElementById('avisoEnlace');
      const avisoCopiar = document.getElementById('avisoCopiar');
      const avisoCerrar = document.getElementById('avisoCerrar');

      if (avisoCopiar && avisoEnlace) {
        avisoCopiar.addEventListener('click', async () => {
          try {
            await navigator.clipboard.writeText(avisoEnlace.value);
          } catch (e) {
            avisoEnlace.select();
            document.execCommand('copy');
          }

          const antes = avisoCopiar.textContent;
          avisoCopiar.textContent = 'Enlace copiado';
          setTimeout(() => avisoCopiar.textContent = antes, 1200);
        });
      }

      if (avisoCerrar && avisoEditor) {
        avisoCerrar.addEventListener('click', () => avisoEditor.hidden = true);
      }

      refreshShareLink();
    });
  </script>

  @stack('scripts')
</body>
</html>
