<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $survey->title }} — MetrikBound</title>
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/survey.js'])

    {{-- Mismas fuentes que el builder para que la encuesta se vea igual --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    {{-- Solo las familias que este documento usa, no el catalogo entero --}}
    <link href="{{ \App\Support\BuilderFonts::googleFontsUrl(\App\Support\BuilderFonts::usedIn($state)) }}" rel="stylesheet">
    {{-- El cromo de la pagina (botones, pasos, avisos) va en Inter como el
         resto del producto; la linea de arriba trae las fuentes que eligio
         quien armo la encuesta, que son otra cosa. --}}
    <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 0;
            min-height: 100vh;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            /* El fondo del sistema. Era #f2f3f5, un gris casi igual pero no el
               mismo: la hoja salia sobre otra mesa que el resto del producto. */
            background: var(--surface-muted, #f2f8fa);
        }

        /* La barra de avance va pegada arriba: sin esto, al saltar al campo
           que falta, la pregunta quedaba debajo de la barra. */
        html { scroll-padding-top: 76px; }

        .survey-wrap {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 48px 20px 80px;
        }

        /* Marca de agua */
        .watermark {
            position: fixed;
            bottom: 18px;
            right: 24px;
            font-size: 12px;
            font-weight: 700;
            color: rgba(15,23,42,.24);
            letter-spacing: .04em;
            pointer-events: none;
            user-select: none;
            z-index: 100;
        }

        /* Hoja */
        .survey-sheet {
            position: relative;
            width: var(--sheet-w, 794px);
            min-height: var(--sheet-h, 1123px);
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e3e6e9;
            /* Dos capas: un trazo de contacto y una sombra larga y suave. Con
               una sola de 1px la hoja no se despegaba del fondo y la pagina se
               leia como un documento plano en vez de como papel. */
            box-shadow: 0 1px 2px rgba(20,23,26,.05),
                        0 14px 34px -14px rgba(20,23,26,.18);
            overflow: visible;
        }

        /* Marca de agua en la hoja */
        .sheet-watermark {
            position: absolute;
            bottom: 18px;
            right: 24px;
            font-size: 11px;
            font-weight: 700;
            color: rgba(15,23,42,.12);
            letter-spacing: .06em;
            pointer-events: none;
            user-select: none;
        }

        /* Botón enviar */
        .submit-wrap {
            margin-top: 32px;
            text-align: center;
        }

        .submit-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            min-height: 48px;
            padding: 14px 36px;
            background: #141c1e;
            color: #fff;
            font-family: 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif;
            font-size: 14px;
            font-weight: 600;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background-color .15s ease, transform .12s ease;
            letter-spacing: 0;
        }

        .submit-btn:hover { background: #2b3639; }
        .submit-btn:active { transform: scale(.98); }

        /* Enviando: el boton dice lo que pasa y no admite un segundo toque.
           Sin esto, una conexion lenta invitaba a pulsar otra vez y la
           segunda entrega chocaba con la de "una respuesta por persona". */
        .submit-giro { display: none; }

        .submit-btn[aria-busy="true"] { cursor: progress; background: #2b3639; }
        .submit-btn[aria-busy="true"] .submit-marca { display: none; }

        .submit-btn[aria-busy="true"] .submit-giro {
            display: block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255,255,255,.35);
            border-top-color: #fff;
            border-radius: 50%;
            animation: giro .7s linear infinite;
        }

        @keyframes giro { to { transform: rotate(360deg); } }

        /* Alertas */
        .alert {
            width: var(--sheet-w, 794px);
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 14px;
            font-weight: 600;
        }

        /* Blanco con trazo de estado, no un relleno verde: el verde del
           sistema es una marca de estado, y el mensaje de cierre lo escribe
           el autor para que se lea, no para que brille. */
        .alert-success {
            max-width: 100%;
            padding: 20px 22px;
            background: #fff;
            color: #141c1e;
            border: 1px solid #dde5e7;
            border-left: 3px solid #357d4d;
            font-size: 15.5px;
            font-weight: 500;
            line-height: 1.6;
        }

        .alert-error {
            max-width: 100%;
            background: #fff;
            color: #8f1c13;
            border: 1px solid #f1d3cf;
            border-left: 3px solid #b42318;
        }

        /* Despues de entregar: la hoja no vuelve a aparecer vacia debajo del
           "gracias", que se leia como si el envio no hubiera llegado. */
        .cierre-acciones {
            width: var(--sheet-w, 794px);
            max-width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px 20px;
            margin-top: 4px;
            font-family: 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif;
        }

        .cierre-nota { margin: 0; font-size: 13.5px; color: #4d595c; }
        .cierre-acciones .page-btn { text-decoration: none; display: inline-flex; align-items: center; }

        /* Entrega de prueba del dueno.
           Va arriba del todo y a lo ancho de la hoja: es lo unico que separa
           esta pantalla de la que ve quien responde de verdad, y una entrega
           de prueba que se leyo como buena ya no se distingue nunca. Un texto
           chico al pie no serviria.

           Cromo oscuro sobre una pagina clara, y el bermellon solo como trazo:
           esto es una nota nuestra al autor, no parte de su documento, y el
           salto de superficie lo dice sin tener que explicarlo. */
        .aviso-prueba {
            width: var(--sheet-w, 794px);
            max-width: 100%;
            display: flex;
            align-items: flex-start;
            gap: 13px;
            padding: 15px 20px;
            margin-bottom: 18px;
            border-radius: 10px;
            border-left: 3px solid #d14628;
            background: #141c1e;
            color: #95a1a4;
            font-size: 13.5px;
            line-height: 1.55;
            box-shadow: 0 1px 2px rgba(20,23,26,.10),
                        0 14px 30px -18px rgba(20,23,26,.55);
        }

        .aviso-prueba-marca {
            flex: 0 0 auto;
            width: 26px;
            height: 26px;
            display: grid;
            place-items: center;
            border-radius: 7px;
            background: rgba(209,70,40,.16);
            color: #f08269;
        }

        /* min-width para que el texto largo parta en vez de estirar la cinta */
        .aviso-prueba-texto { min-width: 0; }

        .aviso-prueba strong {
            display: block;
            font-size: 15px;
            font-weight: 600;
            letter-spacing: -.01em;
            color: #fff;
            margin-bottom: 2px;
        }

        /* Inputs interactivos */
        .q-input {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid rgba(15,23,42,.12);
            border-radius: 8px;
            outline: none;
            font-family: inherit;
            font-size: 14px;
            background: #fff;
            transition: border-color .15s, box-shadow .15s;
        }

        .q-input:focus {
            border-color: #d14628;
            box-shadow: 0 0 0 3px rgba(209,70,40,.14);
        }

        .q-select {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid rgba(15,23,42,.12);
            border-radius: 8px;
            outline: none;
            font-family: inherit;
            font-size: 14px;
            background: #fff;
            cursor: pointer;
            transition: border-color .15s;
        }

        .q-select:focus {
            border-color: #d14628;
            box-shadow: 0 0 0 3px rgba(209,70,40,.14);
        }

        /* Si/No, escala, numerica y NPS: botones que son radios.

           El radio va con .visualmente-oculto y no con display:none: asi
           sigue en el orden de tabulacion, las flechas cambian la opcion y el
           lector de pantalla lo anuncia. Con display:none doce de los
           veintiocho campos de la encuesta de satisfaccion no se podian
           contestar sin raton.

           El estado elegido sale de :has(input:checked) y no de una clase
           puesta por JS al hacer clic: con teclado no hay clic, y la clase
           nunca llegaba. */
        .yesno-btn,
        .scale-label {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1.5px solid #8a9699;
            background: #fff;
            color: #141c1e;
            font-weight: 600;
            cursor: pointer;
            user-select: none;
            transition: background-color .16s ease, border-color .16s ease, color .16s ease, transform .12s ease;
        }

        .yesno-btn { flex: 1; height: 44px; border-radius: 8px; }

        .scale-label {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            font-size: 13px;
            font-variant-numeric: tabular-nums;
        }

        @media (hover: hover) {
            .yesno-btn:hover,
            .scale-label:hover { border-color: #141c1e; background: #f2f8fa; }
        }

        .yesno-btn:active,
        .scale-label:active { transform: scale(.96); }

        /* Tinta llena: es la respuesta de la persona, la marca mas fuerte
           de la hoja. 17:1 contra el blanco. */
        .yesno-btn:has(input:checked),
        .scale-label:has(input:checked) {
            background: #141c1e;
            border-color: #141c1e;
            color: #fff;
            animation: acuse .22s cubic-bezier(.22, 1, .36, 1);
        }

        .yesno-btn:has(input:focus-visible),
        .scale-label:has(input:focus-visible) {
            outline: 2px solid #d14628;
            outline-offset: 2px;
        }

        /* Estrellas. El relleno bermellon da 4.55:1 sobre blanco; el ambar
           de antes daba 1.67 y la estrella vacia 1.39, asi que la puntuacion
           elegida casi no se distinguia de la vacia. */
        .estrellas { display: flex; gap: 6px; margin-top: 10px; justify-content: center; }

        .star-label {
            position: relative;
            cursor: pointer;
            border-radius: 8px;
            line-height: 0;
        }

        .star-icon {
            width: 32px;
            height: 32px;
            fill: #fff;
            stroke: #7d8a8d;
            stroke-width: 1.4;
            stroke-linejoin: round;
            transition: fill .15s ease, stroke .15s ease, transform .15s ease;
        }

        /* La elegida y todas las anteriores */
        .star-label:has(input:checked) .star-icon,
        .star-label:has(~ .star-label input:checked) .star-icon { fill: #d14628; stroke: #d14628; }

        .star-label:has(input:checked) .star-icon { animation: acuse .24s cubic-bezier(.22, 1, .36, 1); }

        /* Al pasar el raton se previsualiza la puntuacion; solo con raton,
           porque en tactil el hover se queda pegado despues del toque. */
        @media (hover: hover) {
            .estrellas:hover .star-label .star-icon { fill: #fff; stroke: #7d8a8d; }
            .estrellas:hover .star-label:hover .star-icon,
            .estrellas:hover .star-label:has(~ .star-label:hover) .star-icon { fill: #d14628; stroke: #d14628; }
            .estrellas .star-label:hover .star-icon { transform: scale(1.12); }
        }

        .star-label:has(input:focus-visible) {
            outline: 2px solid #d14628;
            outline-offset: 2px;
        }

        /* Acuse de la eleccion: un pulso corto, para que el gesto tenga
           respuesta sin que la hoja se mueva. */
        @keyframes acuse {
            0%   { transform: scale(.94); }
            100% { transform: none; }
        }

        /* Marca redonda del recuadro con titulo */
        .callout-mark {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            font-size: 12px;
            font-weight: 700;
            font-style: normal;
            line-height: 1;
            flex: 0 0 auto;
        }

        /* Opciones: fila con area propia, estado hover y seleccion visible.
           Antes eran texto suelto con un radio nativo al lado. */
        .q-opt {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 11px 13px;
            border: 1px solid #e3e6e9;
            border-radius: 8px;
            background: #fff;
            cursor: pointer;
            /* La sombra tambien transiciona: era la unica propiedad del
               estado elegido que aparecia de golpe. */
            transition: border-color .16s ease, background-color .16s ease, box-shadow .16s ease;
        }

        @media (hover: hover) {
            .q-opt:hover {
                border-color: #a9b5b8;
                background: #fbfdfd;
            }
        }

        /* Despues del hover a proposito: la seleccion tiene que ganar aunque
           el puntero este encima. Trazo bermellon, que es como el sistema
           marca lo elegido; el azul de antes era de otro producto. */
        .q-opt:has(input:checked),
        .q-opt:hover:has(input:checked) {
            border-color: #d14628;
            background: #fff;
            /* Un segundo trazo en vez de un borde mas grueso: engordar el
               borde mueve el texto un pixel al marcar y la fila da un salto. */
            box-shadow: inset 0 0 0 1px #d14628;
        }

        .q-opt:has(input:checked) > span { color: #141c1e; }

        /* Solo la marca que acaba de elegirse late: el pulso es el acuse. */
        .q-opt input:checked {
            animation: acuse .2s cubic-bezier(.22, 1, .36, 1);
        }

        /* El foco se ve en la fila entera, pero solo con teclado: con
           :focus-within cada clic de raton dejaba un anillo alrededor. */
        .q-opt:has(input:focus-visible) {
            outline: 2px solid #d14628;
            outline-offset: 2px;
        }

        .q-opt input[type="radio"],
        .q-opt input[type="checkbox"] {
            width: 17px;
            height: 17px;
            accent-color: #d14628;
            flex: 0 0 auto;
            margin: 0;
        }

        /* La matriz y el deslizador usan controles nativos: la misma marca. */
        .s-block input[type="radio"],
        .s-block input[type="checkbox"],
        .s-block input[type="range"] { accent-color: #d14628; }

        /* Etiqueta de pregunta: mismo ritmo que en el editor */
        .q-label {
            display: block;
            font-weight: 600;
            line-height: 1.35;
            letter-spacing: -.01em;
            margin-bottom: 12px;
        }

        /* Se lee, no se ve: lo que necesita el lector de pantalla y estorba
           en pantalla. La tecnica del rectangulo de 1px es la unica que
           ningun navegador saca del arbol de accesibilidad. */
        .visualmente-oculto {
            position: absolute;
            width: 1px; height: 1px;
            padding: 0; margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        .q-req { color: #b42318; margin-left: 2px; }

        /* Posicion de cada bloque por variables, para que el modo movil pueda
           sobrescribirla: un style inline no lo permitiria. */
        .s-block {
            position: absolute;
            left: var(--x);
            top: var(--y);
            width: var(--w);
            /* Minimo, no fijo: con height la pregunta que no entraba en su
               caja se dibujaba encima de la siguiente, tambien para quien
               responde. El alto del editor sigue siendo el piso. */
            min-height: var(--h, 0);
            height: auto;
            padding: 16px;
            background: transparent;
            border: none;
            overflow: visible;
        }

        /* Las formas decorativas si tienen alto exacto: ahi el alto es la
           figura y no una caja de contenido. */
        .s-block.s-decor { height: var(--h, auto); min-height: 0; }

        .s-block.s-flush { padding: 0; }

        .empty-survey {
            margin: 28px auto 0;
            max-width: 420px;
            padding: 28px 24px;
            border: 1px solid #e3e6e9;
            border-radius: 14px;
            background: #fff;
            text-align: center;
        }

        .empty-survey-title { margin: 0; font-size: 15px; font-weight: 600; color: #14171a; }
        .empty-survey-text { margin: 6px 0 0; font-size: 13px; line-height: 1.6; color: #656d77; }

        /* Borrador recuperado. Nota del producto, no del documento: cromo en
           Plex, trazo bermellon al margen como toda marca nuestra. */
        .borrador-aviso {
            width: var(--sheet-w, 794px);
            max-width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px 16px;
            margin: 0 0 14px;
            padding: 11px 14px 11px 16px;
            border: 1px solid #dde5e7;
            border-left: 3px solid #d14628;
            border-radius: 8px;
            background: #fff;
            font-family: 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif;
            font-size: 13.5px;
            color: #141c1e;
            animation: hojaEntra .3s cubic-bezier(.22, 1, .36, 1) both;
        }

        .borrador-aviso[hidden] { display: none; }
        .borrador-aviso:focus { outline: none; }

        .borrador-descartar {
            border: none;
            background: none;
            padding: 4px 2px;
            font: inherit;
            font-weight: 600;
            color: #ac371c;
            text-decoration: underline;
            text-underline-offset: 3px;
            cursor: pointer;
        }

        @media (prefers-reduced-motion: reduce) {
            .borrador-aviso { animation: none; }
        }

        /* Pasos */
        .survey-page[hidden] { display: none; }

        /* La hoja nueva entra, no aparece de golpe: sin transicion el cambio
           se leia como un parpadeo y no se notaba que era otra hoja. El
           sentido acompana al gesto: hacia delante sube, hacia atras baja. */
        .survey-page.hoja-entra { animation: hojaEntra .3s cubic-bezier(.22, 1, .36, 1) both; }
        .survey-page.hoja-entra.hacia-atras { animation-name: hojaVuelve; }

        @keyframes hojaEntra {
            from { opacity: 0; transform: translateY(10px); }
            to   { opacity: 1; transform: none; }
        }

        @keyframes hojaVuelve {
            from { opacity: 0; transform: translateY(-10px); }
            to   { opacity: 1; transform: none; }
        }

        .survey-sheet { scroll-margin-top: 76px; }

        /* Avance, pegado arriba.

           Antes el unico indicador era un contador de pasos debajo de la hoja, a
           1.203px de altura en una pantalla de 800: nadie lo veia hasta
           terminar la hoja. Y una encuesta de una sola hoja no decia nada.
           Ahora: con varias hojas la barra mide hojas; con una, preguntas
           respondidas. Una sola medida por barra. */
        .progreso {
            position: sticky;
            top: 0;
            z-index: 40;
            width: var(--sheet-w, 794px);
            max-width: 100%;
            margin: 0 0 14px;
            padding: 11px 2px 12px;
            background: rgba(242, 248, 250, .94);
            -webkit-backdrop-filter: saturate(1.3) blur(8px);
            backdrop-filter: saturate(1.3) blur(8px);
            font-family: 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif;
        }

        .progreso-fila {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 8px;
            font-size: 12.5px;
            line-height: 1.2;
        }

        .progreso-hoja { font-weight: 600; color: #141c1e; }

        .progreso-cuenta {
            font-family: 'IBM Plex Mono', ui-monospace, monospace;
            font-size: 12px;
            color: #4d595c;
            font-variant-numeric: tabular-nums;
        }

        /* Pista y relleno: la tinta contra la pista da 12.8:1, muy por
           encima del 3:1 que pide un grafico con significado. */
        .progreso-pista {
            position: relative;
            height: 4px;
            border-radius: 4px;
            background: #d5e0e3;
            overflow: hidden;
        }

        /* scaleX y no width: se anima en la GPU y no recalcula la pagina en
           cada respuesta. */
        .progreso-relleno {
            position: absolute;
            inset: 0;
            border-radius: 4px;
            background: #141c1e;
            transform: scaleX(var(--avance, 0));
            transform-origin: left center;
            transition: transform .45s cubic-bezier(.22, 1, .36, 1);
        }

        .page-nav {
            width: var(--sheet-w, 794px);
            display: flex;
            align-items: center;
            gap: 16px;
            margin-top: 24px;
            font-family: 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif;
        }

        .page-nav-hoja {
            flex: 1;
            text-align: center;
            font-family: 'IBM Plex Mono', ui-monospace, monospace;
            font-size: 12px;
            color: #4d595c;
        }

        .page-btn {
            min-height: 44px;
            padding: 10px 20px;
            border: 1px solid #c5d0d3;
            border-radius: 8px;
            background: #fff;
            font-family: 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif;
            font-size: 13.5px;
            font-weight: 600;
            color: #141c1e;
            cursor: pointer;
            transition: background-color .15s, border-color .15s, transform .12s;
        }

        .page-btn:hover:not(:disabled) { background: #f2f8fa; border-color: #8a9699; }
        .page-btn:active:not(:disabled) { transform: scale(.98); }
        .page-btn:disabled { opacity: .4; cursor: default; }
        .page-btn.primary { background: #141c1e; border-color: #141c1e; color: #fff; }
        .page-btn.primary:hover:not(:disabled) { background: #2b3639; }

        @media (max-width: 860px) {
            .page-nav { width: 100%; }
            .progreso { width: 100%; }
        }

        /* Quien pidio menos movimiento ve los cambios de estado sin viaje. */
        @media (prefers-reduced-motion: reduce) {
            .survey-page.hoja-entra,
            .yesno-btn:has(input:checked),
            .scale-label:has(input:checked),
            .star-label:has(input:checked) .star-icon,
            .q-opt input:checked,
            .s-block.falta::before { animation: none !important; }

            .progreso-relleno,
            .q-opt,
            .yesno-btn,
            .scale-label,
            .star-icon { transition: none !important; }

            .estrellas .star-label:hover .star-icon,
            .yesno-btn:active,
            .scale-label:active,
            .submit-btn:active,
            .page-btn:active:not(:disabled) { transform: none; }

            /* El giro se cambia por el texto, que ya dice "Enviando" */
            .submit-btn[aria-busy="true"] .submit-giro { animation: none; border-top-color: rgba(255,255,255,.35); }
        }

        /* Resultado del examen */
        .quiz-card {
            width: var(--sheet-w, 794px);
            max-width: 100%;
            display: flex;
            align-items: flex-start;
            gap: 28px;
            padding: 26px 28px;
            margin-bottom: 20px;
            border: 1px solid #dde5e7;
            border-radius: 12px;
            background: #fff;
        }

        /* Una sola cifra se dice con un numero grande, no con un grafico: el
           anillo de antes era una dona azul que solo repetia el porcentaje
           escrito en su centro. */
        .quiz-pct {
            flex: 0 0 auto;
            margin: 0;
            font-family: 'IBM Plex Mono', ui-monospace, monospace;
            font-size: 52px;
            font-weight: 500;
            line-height: 1;
            letter-spacing: -.03em;
            color: #141c1e;
            font-variant-numeric: tabular-nums;
        }

        .quiz-pct small { font-size: 22px; font-weight: 400; color: #4d595c; margin-left: 2px; }

        .quiz-body { min-width: 0; }
        .quiz-title { margin: 0; font-size: 18px; font-weight: 600; color: #14171a; letter-spacing: -.01em; }
        .quiz-score { margin: 3px 0 0; font-size: 13.5px; color: #5b636d; }
        /* El corte acompana a la nota, no compite con ella */
        .quiz-corte { white-space: nowrap; color: #6b737d; }

        .quiz-detail { list-style: none; margin: 14px 0 0; padding: 0; display: flex; flex-direction: column; gap: 7px; }

        .quiz-detail li {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            font-size: 13px;
            color: #464d56;
        }

        .quiz-mark {
            flex: 0 0 auto;
            width: 18px; height: 18px;
            display: grid; place-items: center;
            border-radius: 50%;
            font-size: 11px;
            color: #fff;
        }

        .quiz-detail li.ok .quiz-mark { background: #357d4d; }
        .quiz-detail li.bad .quiz-mark { background: #ac371c; }
        /* Pendiente no es fallo: contorno, no relleno, para que no se lea
           como un ✕ de otro color. */
        .quiz-detail li.rev .quiz-mark { background: #fff; color: #4d595c; box-shadow: inset 0 0 0 1.5px #5e6a6d; }
        .quiz-feedback { display: block; margin-top: 2px; color: #656d77; font-style: normal; font-size: 12.5px; }
        .quiz-q { display: block; color: #14171a; font-weight: 600; margin-bottom: 1px; }

        @media (max-width: 860px) {
            .quiz-card { flex-direction: column; gap: 14px; padding: 22px 20px; }
            .quiz-pct { font-size: 44px; }
        }

        /* Archivo */
        .q-file {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px dashed #cfd4d9;
            border-radius: 8px;
            background: #fbfcfd;
            font-family: inherit;
            font-size: 13.5px;
            cursor: pointer;
        }

        .q-file:hover { border-color: #8a9699; }
        .q-file:focus { outline: none; border-color: #d14628; box-shadow: 0 0 0 3px rgba(209,70,40,.14); }
        .q-file-hint { margin: 6px 0 0; font-size: 11.5px; color: #767e88; }

        /* Bloque escondido por una condicion */
        .s-block.is-hidden { display: none !important; }

        /* Error de validacion bajo la pregunta */
        .q-error {
            margin: 8px 0 0;
            font-size: 12.5px;
            font-weight: 500;
            color: #b42318;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .q-error::before {
            content: '';
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: currentColor;
            flex: 0 0 auto;
        }

        /* Obligatoria sin responder al intentar avanzar o enviar.

           El aviso va junto a la pregunta y no solo arriba: con la hoja de
           1.123px, un mensaje en la cabecera quedaba a una pantalla de
           distancia del sitio que habia que arreglar. Un trazo rojo al
           margen marca la pregunta sin mover nada de la hoja. */
        .s-block.falta::before {
            content: '';
            position: absolute;
            left: 2px;
            top: 14px;
            bottom: 14px;
            width: 3px;
            border-radius: 3px;
            background: #b42318;
            transform-origin: top center;
            animation: marcaFalta .3s cubic-bezier(.22, 1, .36, 1);
        }

        @keyframes marcaFalta {
            from { transform: scaleY(0); }
            to   { transform: none; }
        }

        /* Ranking arrastrable */
        .rank-item {
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid #e3e6e9;
            border-radius: 8px;
            padding: 10px 12px;
            background: #fff;
            cursor: grab;
            user-select: none;
            transition: border-color .15s, background-color .15s;
        }

        .rank-item:hover { border-color: #cfd4d9; }
        .rank-item.dragging { opacity: .45; cursor: grabbing; }
        .rank-item.over { border-color: #d14628; background: #fff; box-shadow: inset 0 0 0 1px #d14628; }
        .rank-item:focus-visible { outline: 2px solid #d14628; outline-offset: 2px; }

        .rank-pos {
            width: 24px;
            height: 24px;
            flex-shrink: 0;
            display: grid;
            place-items: center;
            border-radius: 6px;
            background: #eff1f3;
            font-size: 12px;
            font-weight: 600;
            color: #5b636d;
        }

        .rank-grip { color: #cfd4d9; font-size: 15px; letter-spacing: 1px; }

        /* En pantallas chicas el lienzo libre no sirve: una hoja de 794 px
           obliga a scroll horizontal. Los bloques pasan a flujo vertical en
           orden de lectura, que es el mismo con el que ya llegan ordenados
           (por y, luego x). */
        @media (max-width: 860px) {
            .survey-wrap { padding: 20px 14px 60px; }

            .survey-sheet {
                width: 100%;
                min-height: 0;
                padding: 22px 18px 28px;
                border-radius: 10px;
            }

            .s-block {
                position: static;
                width: 100%;
                height: auto;
                /* En flujo el alto del lienzo ya no significa nada: aqui manda
                   el contenido y el margen de abajo da el ritmo. Sin esto,
                   min-height seguia aplicando el alto del editor y un badge de
                   29px se dibujaba dentro de una caja de 120: cada bloque
                   arrastraba entre 42 y 87px de aire vacio y la pagina perdia
                   toda jerarquia — todo pesaba igual. */
                min-height: 0;
                padding: 0;
                margin: 0 0 22px;
            }

            /* Salvo donde el alto es la figura y no una caja de contenido:
               las bandas y las imagenes se aplastarian sin el. */
            .s-block.s-flush { min-height: var(--h, 0); }

            .s-block.s-decor { display: none; }

            /* En flujo el bloque es estatico: el trazo necesita un ancla, y
               relative no mueve nada. Va al margen de la hoja. */
            .s-block.falta { position: relative; }
            .s-block.falta::before { left: -11px; top: 2px; bottom: 2px; }

            .alert { width: 100%; }

            .sheet-watermark, .watermark { display: none; }

            /* La matriz no entra: se lee por filas */
            .s-block table { display: block; overflow-x: auto; }

            /* Con el dedo 36px se queda corto: 40 es el minimo que no hace
               fallar el toque entre dos numeros vecinos. */
            .scale-label { height: 40px; min-width: 40px; }
        }
    </style>
</head>
<body>
<div class="survey-wrap">
    {{-- La hoja pinta el titulo como bloque de diseño, asi que la pagina no
         tenia ningun <h1>: un lector de pantalla no anunciaba de que encuesta
         se trata, y saltar por encabezados no llevaba a ninguna parte. Se lee
         y no se ve, porque el titulo ya esta dibujado arriba. --}}
    <h1 class="visualmente-oculto">{{ $survey->title }}</h1>

@php
    $page = $state['page'] ?? [];
    $pageWidth = 794;
    $pageHeight = 1123;

    $bg = '#ffffff';
    if (($page['bg']['type'] ?? null) === 'solid' && !empty($page['bg']['color'])) {
        $bg = $page['bg']['color'];
    }

    // El enunciado de cada pregunta, resuelto igual que en resultados y en
    // el CSV. Nombra los controles de las preguntas sin texto propio.
    $__enunciados = \App\Support\Enunciado::mapa($state['blocks'] ?? []);

    // Recien entregada: se muestra el cierre y no la hoja otra vez. Volver a
    // pintar el formulario vacio debajo del "gracias" se leia como si el
    // envio no hubiera llegado, e invitaba a mandarlo de nuevo.
    $__enviada = session()->has('success') || session()->has('quiz_result');
    $__urlEnvio = route('surveys.public.submit', $survey->share_token);
    $__modo = request()->get('mode');
    $__urlOtraVez = route('surveys.public.show', $survey->share_token)
        .($__modo ? '?mode='.urlencode((string) $__modo) : '');
    $__preguntas = collect($nodes)->filter(fn ($n) => str_starts_with($n['kind'] ?? '', 'q_'))->count();
@endphp

    @if(session('entrega_de_prueba'))
        {{-- Quien acaba de entregar es el dueno probando su propia encuesta:
             se corrigio en memoria y no se guardo nada. Va antes que la nota y
             que el mensaje de cierre porque despues ya es tarde: una entrega
             de prueba que se lee como buena no se distingue nunca mas. --}}
        <div class="aviso-prueba" role="status">
            <span class="aviso-prueba-marca" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
            </span>
            <span class="aviso-prueba-texto">
                <strong>Entrega de prueba: no se guarda.</strong>
                Es tu encuesta y la estás probando, así que esta respuesta no cuenta
                en los resultados. Se corrige igual, para que veas exactamente lo
                mismo que verá quien responda.
            </span>
        </div>
    @endif

    @if(session('success'))
        {{-- El autor escribe este mensaje: se limpia otra vez al pintarlo, no
             solo al guardarlo, para que ninguna via de escritura futura pueda
             saltarse la lista blanca. --}}
        @php $gracias = \App\Support\SafeHtml::clean(session('success')); @endphp
        <div class="alert alert-success">{!! $gracias !!}</div>
    @endif

    @if(session('quiz_result'))
        @php $__q = session('quiz_result'); @endphp
        <div class="quiz-card aparece">
            {{-- El texto ya es la cifra final: sin JS o sin movimiento se lee
                 igual, y .cuenta solo anima el camino desde cero. --}}
            <p class="quiz-pct"><span class="cuenta" data-hasta="{{ $__q['percentage'] }}">{{ $__q['percentage'] }}</span><small>%</small></p>

            @php
                // La misma nota de corte que cuenta los aprobados en resultados.
                // Estaba en 50 aqui y en 60 alli: un 55 aprobaba en esta
                // pantalla y no en la del autor.
                $__corte = \App\Support\QuizGrader::passMark($survey->settings_json);
                $__aprobado = \App\Support\QuizGrader::aprueba($__q['percentage'], $survey->settings_json);
            @endphp

            <div class="quiz-body">
                <h2 class="quiz-title">
                    @if($__q['percentage'] >= 90) Excelente
                    @elseif($__q['percentage'] >= 70) Muy bien
                    @elseif($__aprobado) Aprobado
                    @else Hay que repasar @endif
                </h2>
                <p class="quiz-score">
                    {{ rtrim(rtrim(number_format($__q['score'], 2, ',', ''), '0'), ',') }}
                    de
                    {{ rtrim(rtrim(number_format($__q['max'], 2, ',', ''), '0'), ',') }} puntos
                    {{-- Saber el corte es parte de entender la nota: sin el, un
                         65 no dice si aprobo o no. --}}
                    <span class="quiz-corte">· se aprueba con {{ $__corte }}%</span>
                </p>

                @if(!empty($__q['detalle']))
                    <ul class="quiz-detail aparece-lista">
                        @foreach($__q['detalle'] as $d)
                            {{-- Tres estados, no dos: una respuesta escrita que no coincide
                                 con la clave ("el Nilo") no esta mal, esta sin revisar. Marcarla
                                 con ✕ le decia a quien respondio que fallo cuando la nota todavia
                                 puede subir. --}}
                            @php $__rev = !$d['correcta'] && !empty($d['pendiente']); @endphp
                            <li class="{{ $d['correcta'] ? 'ok' : ($__rev ? 'rev' : 'bad') }}">
                                <span class="quiz-mark">{{ $d['correcta'] ? '✓' : ($__rev ? '…' : '✕') }}</span>
                                <span>
                                    @if(!empty($d['pregunta']))
                                        <strong class="quiz-q">{{ \Illuminate\Support\Str::limit($d['pregunta'], 70) }}</strong>
                                    @endif
                                    {{ $d['correcta'] ? 'Correcta' : ($__rev ? 'Pendiente de revisar: la corrige una persona' : 'Incorrecta') }}
                                    @if(!$d['correcta'] && !$__rev)
                                        — esperado: <strong>{{ is_array($d['esperado']) ? implode(', ', $d['esperado']) : $d['esperado'] }}</strong>
                                    @endif
                                    @if(!empty($d['feedback']))
                                        <em class="quiz-feedback">{{ $d['feedback'] }}</em>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    @endif

    @if($__enviada)
        {{-- survey.js borra el borrador local al ver esta marca: la entrega
             llego, y lo que quedara guardado ya no es de nadie. --}}
        <div class="cierre-acciones aparece" data-borrador-enviado="{{ $__urlEnvio }}">
            <p class="cierre-nota">Ya puedes cerrar esta pestaña.</p>
            @if(session('entrega_de_prueba'))
                <a class="page-btn" href="{{ $__urlOtraVez }}">Probar otra vez</a>
            @elseif($survey->allow_multiple_responses)
                <a class="page-btn" href="{{ $__urlOtraVez }}">Enviar otra respuesta</a>
            @endif
        </div>
    @else

    @if($errors->any())
        <div class="alert alert-error" role="alert">
            {{ $errors->count() === 1 ? $errors->first() : 'Revisa '.$errors->count().' respuestas marcadas abajo.' }}
        </div>
    @endif

    <form action="{{ $__urlEnvio }}" method="POST" enctype="multipart/form-data"
          data-encuesta data-borrador="{{ $__urlEnvio }}">
        @csrf
        @if(request()->has('mode'))
            <input type="hidden" name="mode" value="{{ request()->get('mode') }}">
        @endif

        @if($__preguntas > 0)
            @php
                $__totalHojas = count(\App\Support\SurveyPages::group($nodes));
                $__varias = $__totalHojas > 1;
            @endphp
            {{-- Avance pegado arriba. Con varias hojas mide hojas; con una,
                 preguntas respondidas. El valor inicial ya es correcto sin JS;
                 survey.js lo mueve al avanzar y al responder. --}}
            <div class="progreso pegajoso" data-progreso>
                <div class="progreso-fila">
                    <span class="progreso-hoja" data-progreso-hoja>{{ $__varias ? 'Hoja 1 de '.$__totalHojas : 'Tu avance' }}</span>
                    <span class="progreso-cuenta" data-progreso-cuenta>0 de {{ $__preguntas }} {{ $__preguntas === 1 ? 'respondida' : 'respondidas' }}</span>
                </div>
                <div class="progreso-pista" role="progressbar" aria-label="Avance de la encuesta"
                     aria-valuemin="0" aria-valuemax="100"
                     aria-valuenow="{{ $__varias ? round(100 / $__totalHojas) : 0 }}"
                     aria-valuetext="{{ $__varias ? 'Hoja 1 de '.$__totalHojas : '0 de '.$__preguntas.' respondidas' }}"
                     data-progreso-barra>
                    <span class="progreso-relleno" style="--avance: {{ $__varias ? round(1 / $__totalHojas, 4) : 0 }};"></span>
                </div>
            </div>

            {{-- Aparece solo si survey.js recupera respuestas guardadas en esta
                 pestana: recargar por accidente ya no borra lo contestado. --}}
            <div class="borrador-aviso" data-borrador-aviso role="status" tabindex="-1" hidden>
                <span data-borrador-texto>Recuperamos lo que habías respondido antes de recargar.</span>
                <button type="button" class="borrador-descartar" data-borrador-descartar>Empezar de cero</button>
            </div>

            {{-- Anuncios del formulario para lector de pantalla: cuantas
                 preguntas faltan al intentar enviar. --}}
            <p class="visualmente-oculto" data-anuncio role="status" aria-live="polite"></p>
        @endif

        @php $__pg = \App\Support\PageStyles::size($state["page"] ?? null); @endphp
    <div class="survey-sheet" style="--sheet-w:{{ $__pg["w"] }}px;--sheet-h:{{ $__pg["h"] }}px;background:{{ \App\Support\PageStyles::background($state["page"] ?? null) }};">
            <!-- Marca de agua en la hoja -->
            <div class="sheet-watermark">MetrikBound.com</div>
            @php $__paginas = \App\Support\SurveyPages::group($nodes); @endphp
            @foreach($__paginas as $__p => $__nodosPagina)
            <div class="survey-page" data-page="{{ $__p }}" @if($__p > 0) hidden @endif>
            @if(count($__paginas) > 1)
                {{-- Destino del foco al cambiar de hoja. Sin el, el foco se
                     quedaba en el boton de la hoja anterior, que ya no existe:
                     caia al <body> y un lector de pantalla no anunciaba nada.
                     survey.js corrige el total cuando una condicion vacia una
                     hoja. --}}
                <h2 class="visualmente-oculto" tabindex="-1" data-hoja-titulo>Hoja {{ $loop->iteration }} de {{ count($__paginas) }}</h2>
            @endif
            @foreach($__nodosPagina as $i => $node)
                @php
                    $kind = $node['kind'] ?? '';
                    $props = $node['props'] ?? [];
                    $originalIndex = $node['originalIndex'] ?? $i;
                    
                    // Obtener el texto/título del bloque
                    // El autor escribe este HTML y aqui se muestra sin escapar
                    // a gente que no lo conoce: pasa por la lista blanca.
                    //
                    // Cadena vacia cuenta como "sin texto": "?? " solo atrapa
                    // null, y las plantillas mandan '' a proposito porque el
                    // enunciado vive en el encabezado numerado. Antes eso
                    // pintaba una etiqueta vacia, o la palabra "Pregunta"
                    // cuando el valor era null — un marcador de posicion
                    // publicado a quien responde.
                    $textoCrudo = trim((string) ($props['html'] ?? $props['label'] ?? ''));
                    $tieneTexto = $textoCrudo !== '';
                    $html = \App\Support\SafeHtml::clean($textoCrudo);

                    // Nombre accesible cuando la pregunta no trae texto propio.
                    // Las plantillas ponen el enunciado en el encabezado
                    // numerado; sin esto el grupo de opciones apuntaba a una
                    // etiqueta vacia y el lector de pantalla no decia de que
                    // pregunta era. Enunciado resuelve igual que resultados.
                    $etiquetaGrupo = $tieneTexto ? '' : ($__enunciados[$originalIndex] ?? '');
                    // Los controles sin <label> propia se nombran con el mismo
                    // enunciado (aria-label): el campo de texto del examen de
                    // geografia no tenia ningun nombre accesible.

                    $x = $node['x'] ?? 0;
                    $y = $node['y'] ?? 0;
                    $w = $node['w'] ?? 320;
                    // Sin alto declarado no se inventa uno: 120 era una
                    // constante arbitraria que no describe a ningun bloque.
                    $h = $node['h'] ?? null;

                    $required = !empty($props['required']);
                    $inputName = "answers[".$originalIndex."]";
                    $options = $props['options'] ?? [];
                    $fontSize = $props['fontSize'] ?? 14;
                    $align = $props['align'] ?? 'left';
                    $color = $props['color'] ?? '#0f172a';
                    $fontFamily = \App\Support\BuilderFonts::cssStack($props['font'] ?? null);
                    // radius, sombra, padding, interlineado, negrita, degradado...
                    $boxStyle = \App\Support\BlockStyles::boxString($props, $kind);
                @endphp

                @php
                    // Determinar si el bloque necesita padding
                    $noPadding = in_array($kind, ['header_band', 'footer_band', 'shape_rect', 'shape_triangle', 'shape_diagonal', 'img']);
                    
                    // Determinar si el bloque necesita altura fija
                    $needsHeight = !in_array($kind, ['q_radio', 'q_check', 'q_select', 'q_text', 'q_yesno', 'q_stars', 'q_numeric', 'q_date', 'q_scale']);
                    
                    // Obtener rotación si existe
                    $rotation = $props['rotation'] ?? 0;
                @endphp

                @php
                    // Las formas son decoracion posicionada: en flujo vertical
                    // se convertirian en recuadros sueltos, asi que se ocultan.
                    $decorativo = str_starts_with($kind, 'shape_');
                @endphp
                {{-- Cada pregunta es un grupo con nombre. Antes solo los grupos de
                     opcion unica y multiple lo tenian, y solo cuando la pregunta venia
                     de plantilla: una pregunta creada en el editor, con su texto
                     propio, dibujaba la etiqueta sin id y sin for, y la lista, la
                     fecha, las estrellas, la escala o el texto quedaban sin nombre
                     accesible. Nombrar el envoltorio lo cubre para todos los tipos. --}}
                <div class="s-block{{ $noPadding ? ' s-flush' : '' }}{{ $decorativo ? ' s-decor' : '' }}"
                     data-block-id="{{ $node['id'] ?? '' }}"
                     @if(!empty($props['condition']))
                        data-condition="{{ json_encode($props['condition']) }}"
                     @endif
                     @if(str_starts_with($kind, 'q_'))data-question="{{ $originalIndex }}" role="group" @if($tieneTexto)aria-labelledby="etq-{{ $originalIndex }}"@elseif($etiquetaGrupo !== '')aria-label="{{ $etiquetaGrupo }}"@endif @endif
                     @if(str_starts_with($kind, 'q_') && $required)data-obligatoria="1"@endif
                     style="
                    --x: {{ $x }}px;
                    --y: {{ $y }}px;
                    --w: {{ $w }}px;
                    @if($needsHeight && $h)--h: {{ $h }}px;@endif
                    font-family: {{ $fontFamily }};
                    {{ $boxStyle }}
                ">
                    @if($kind === 'title')
                        <div style="
                            font-size: {{ $fontSize * 1.6 }}px;
                            font-weight: 900;
                            line-height: 1.12;
                            text-align: {{ $align }};
                            color: {{ $color }};
                            letter-spacing: -0.45px;
                        ">
                            {!! $html !!}
                        </div>

                    @elseif($kind === 'text')
                        <div style="
                            font-size: {{ $fontSize }}px;
                            line-height: 1.65;
                            text-align: {{ $align }};
                            color: {{ $color }};
                        ">
                            {!! $html !!}
                        </div>

                    @elseif(str_starts_with($kind, 'divider'))
                        @php
                            // El tipo trae la variante en el nombre (divider_dots);
                            // 'divider' a secas la trae en sus props.
                            $variant = $props['dividerVariant']
                                ?? ($kind === 'divider' ? 'simple' : substr($kind, 8));
                            $dividerColor = $props['dividerColor'] ?? '#cbd5e1';
                            $thickness = $props['dividerThickness'] ?? 2;
                        @endphp
                        @if($variant === 'simple')
                            <div style="
                                height: {{ $thickness }}px;
                                background: {{ $dividerColor }};
                                border-radius: 999px;
                                margin: 8px 0;
                            "></div>
                        @elseif($variant === 'gradient')
                            <div style="
                                height: {{ $thickness }}px;
                                background: linear-gradient(90deg, transparent, {{ $dividerColor }}, transparent);
                                border-radius: 999px;
                                margin: 8px 0;
                            "></div>
                        @elseif($variant === 'dashed')
                            <div style="
                                height: {{ $thickness }}px;
                                background: repeating-linear-gradient(90deg, {{ $dividerColor }} 0, {{ $dividerColor }} 8px, transparent 8px, transparent 14px);
                                border-radius: 999px;
                                margin: 8px 0;
                            "></div>
                        @elseif($variant === 'double')
                            <div style="margin: 8px 0;">
                                <div style="height: {{ $thickness }}px; background: {{ $dividerColor }}; border-radius: 999px;"></div>
                                <div style="height: {{ max(1, $thickness - 1) }}px; background: {{ $dividerColor }}; border-radius: 999px; opacity: 0.5; margin-top: 3px;"></div>
                            </div>
                        @elseif($variant === 'dots')
                            <div style="margin: 8px 0; border-top: {{ $thickness }}px dotted {{ $dividerColor }};"></div>
                        @elseif($variant === 'text' && trim(strip_tags((string) $html)) !== '')
                            <div style="display: flex; align-items: center; gap: 12px; margin: 8px 0;">
                                <div style="flex: 1; height: {{ $thickness }}px; background: {{ $dividerColor }}; border-radius: 999px;"></div>
                                <span style="font-size: {{ $fontSize }}px; font-weight: 700; color: {{ $color ?: '#64748b' }};">{!! $html !!}</span>
                                <div style="flex: 1; height: {{ $thickness }}px; background: {{ $dividerColor }}; border-radius: 999px;"></div>
                            </div>
                        @else
                            <div style="height: {{ $thickness }}px; background: {{ $dividerColor }}; border-radius: 999px; margin: 8px 0;"></div>
                        @endif

                    @elseif($kind === 'img')
                        @if(!empty($props['img']))
                            <div style="
                                width: 100%;
                                height: 100%;
                                border-radius: 8px;
                                overflow: hidden;
                                display: flex;
                                align-items: center;
                                justify-content: center;
                            ">
                                <img src="{{ $props['img'] }}" alt="Imagen" style="
                                    width: 100%;
                                    height: 100%;
                                    object-fit: contain;
                                    display: block;
                                ">
                            </div>
                        @endif

                    @elseif($kind === 'q_text')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        <input
                            type="text"
                            name="{{ $inputName }}"
                            placeholder="{{ $props['placeholder'] ?? 'Escribe tu respuesta' }}"
                            {{ $required ? 'required' : '' }}
                            class="q-input"
                            @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif
                        >

                    @elseif($kind === 'q_radio')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        {{-- role + aria-labelledby: sin esto el lector de pantalla
                             lee las opciones sueltas, sin decir de que pregunta son. --}}
                        <div role="radiogroup" @if($tieneTexto)aria-labelledby="etq-{{ $originalIndex }}"@elseif($etiquetaGrupo !== '')aria-label="{{ $etiquetaGrupo }}"@endif
                             style="display:flex; flex-direction:column; gap:10px; margin-top:8px;">
                            @foreach($options as $option)
                                <label class="q-opt" style="font-size:{{ $fontSize }}px;">
                                    <input type="radio" name="{{ $inputName }}" value="{{ $option }}" {{ $required ? 'required' : '' }}>
                                    <span>{{ $option }}</span>
                                </label>
                            @endforeach
                        </div>

                    @elseif($kind === 'q_check')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        <div role="group" @if($tieneTexto)aria-labelledby="etq-{{ $originalIndex }}"@elseif($etiquetaGrupo !== '')aria-label="{{ $etiquetaGrupo }}"@endif
                             style="display:flex; flex-direction:column; gap:10px; margin-top:8px;">
                            @foreach($options as $option)
                                <label class="q-opt" style="font-size:{{ $fontSize }}px;">
                                    <input type="checkbox" name="{{ $inputName }}[]" value="{{ $option }}">
                                    <span>{{ $option }}</span>
                                </label>
                            @endforeach
                        </div>

                    @elseif($kind === 'q_select')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        <select
                            name="{{ $inputName }}"
                            {{ $required ? 'required' : '' }}
                            class="q-select"
                            @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif
                        >
                            <option value="" disabled selected>Selecciona una opción</option>
                            @foreach($options as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>

                    @elseif($kind === 'q_date')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        <input
                            type="date"
                            name="{{ $inputName }}"
                            {{ $required ? 'required' : '' }}
                            class="q-input"
                            @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif
                        >

                    @elseif($kind === 'q_scale')
                        @php
                            $min = (int)($props['min'] ?? 1);
                            $max = (int)($props['max'] ?? 5);
                        @endphp

                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        <div role="radiogroup" @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;">
                            @for($r = $min; $r <= $max; $r++)
                                <label class="scale-label">
                                    <input type="radio" name="{{ $inputName }}" value="{{ $r }}" class="visualmente-oculto" {{ $required ? 'required' : '' }}>
                                    <span>{{ $r }}</span>
                                </label>
                            @endfor
                        </div>

                    @elseif($kind === 'q_yesno')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        <div role="radiogroup" @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif style="display:flex; gap:10px; margin-top:10px;">
                            <label class="yesno-btn yes">
                                <input type="radio" name="{{ $inputName }}" value="Sí" class="visualmente-oculto" {{ $required ? 'required' : '' }}>
                                <span>Sí</span>
                            </label>
                            <label class="yesno-btn no">
                                <input type="radio" name="{{ $inputName }}" value="No" class="visualmente-oculto" {{ $required ? 'required' : '' }}>
                                <span>No</span>
                            </label>
                        </div>

                    @elseif($kind === 'q_stars')
                        @php
                            $stars = (int)($props['stars'] ?? 5);
                        @endphp

                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        <div class="estrellas" role="radiogroup" @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif>
                            @for($s = 1; $s <= $stars; $s++)
                                <label class="star-label">
                                    {{-- Oculto a la vista pero no al teclado: con display:none
                                         el input sale del orden de tabulacion y del arbol de
                                         accesibilidad, asi que la puntuacion no se podia dar
                                         sin raton ni anunciar en un lector de pantalla. --}}
                                    <input type="radio" name="{{ $inputName }}" value="{{ $s }}"
                                           class="visualmente-oculto"
                                           aria-label="{{ $s }} {{ $s === 1 ? 'estrella' : 'estrellas' }}"
                                           {{ $required ? 'required' : '' }}>
                                    {{-- Relleno y trazo salen del CSS: el estilo en linea de
                                         antes le ganaba a cualquier estado. --}}
                                    <svg class="star-icon" aria-hidden="true" viewBox="0 0 24 24">
                                        <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                    </svg>
                                </label>
                            @endfor
                        </div>

                    @elseif($kind === 'q_numeric')
                        @php
                            $min = (int)($props['min'] ?? 1);
                            $max = (int)($props['max'] ?? 10);
                            $range = $max - $min + 1;
                        @endphp

                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px; color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif

                        @if($range <= 15)
                            <div role="radiogroup" @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif style="display:flex; gap:6px; flex-wrap:wrap; margin-top:10px;">
                                @for($n = $min; $n <= $max; $n++)
                                    <label class="scale-label numeric-btn">
                                        <input type="radio" name="{{ $inputName }}" value="{{ $n }}" class="visualmente-oculto" {{ $required ? 'required' : '' }}>
                                        <span>{{ $n }}</span>
                                    </label>
                                @endfor
                            </div>
                        @else
                            <div style="margin-top:10px;">
                                <input 
                                    type="range" 
                                    name="{{ $inputName }}" 
                                    min="{{ $min }}" 
                                    max="{{ $max }}" 
                                    value="{{ $min }}"
                                    {{ $required ? 'required' : '' }}
                                    @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif
                                    style="width:100%;"
                                    oninput="this.nextElementSibling.querySelector('output').textContent = this.value"
                                >
                                {{-- El del medio es el valor elegido: antes era un
                                     span igual a los extremos y no se distinguia. --}}
                                <div style="display:flex;justify-content:space-between;margin-top:8px;font-size:13px;color:#4d595c;font-weight:600;">
                                    <span>{{ $min }}</span>
                                    <output style="color:#141c1e;">{{ $min }}</output>
                                    <span>{{ $max }}</span>
                                </div>
                            </div>
                        @endif

                    {{-- Estos cinco se dibujaban en el editor y no aqui, asi que
                         el autor los veia en su lienzo y quien respondia recibia
                         una pagina sin titulos de seccion, sin avisos y sin
                         numeracion. La cadena de @elseif no tiene rama por
                         defecto: un tipo no contemplado no falla, no pinta. --}}
                    @elseif(str_starts_with($kind, 'highlight'))
                        @php
                            // Estos respaldos son gemelos de los de render.js: cuando el
                            // bloque no trae la propiedad, el editor y esta pagina tienen
                            // que dibujar lo mismo. Antes aqui habia doce hexadecimales de
                            // fabrica de Tailwind y cuatro emoji, y en el editor los tokens
                            // nuevos: el mismo bloque salia gris en el lienzo y azul indigo
                            // publicado, con emoji donde el editor pone una marca trazada.
                            //
                            // El sistema tiene un acento y un verde de estado, no cuatro
                            // tintes: las variantes se distinguen por su marca y por el
                            // peso del filete. El filete porta significado, asi que ninguno
                            // baja de 3:1 sobre su fondo.
                            $variantes = [
                                'highlight_success' => ['hecho', '#357d4d', '#1b422a', '#eaf8ed'],
                                'highlight_warning' => ['atencion', '#d14628', '#6d2212', '#fff1ed'],
                                'highlight_danger' => ['alto', '#ac371c', '#3d1109', '#fff1ed'],
                            ];
                            $porTipo = $variantes[$kind] ?? null;
                            $porProp = ['info' => null, 'success' => $variantes['highlight_success'],
                                        'warning' => $variantes['highlight_warning'], 'danger' => $variantes['highlight_danger']];
                            $v = $porTipo ?? ($porProp[$props['boxVariant'] ?? 'info'] ?? null) ?? ['informacion', '#5e6a6d', '#141c1e', '#ebf3f4'];
                            [$hMarca, $hBorde, $hTexto, $hFondo] = $v;

                            // Las marcas se dibujan con el mismo trazo que el resto del
                            // producto. Un emoji se ve distinto en cada sistema y rompe la
                            // tipografia de la hoja.
                            //
                            // Se guardan como datos de camino, no como HTML: asi salen
                            // escapados y no hace falta ningun render crudo. El guardia de
                            // esta vista exige que todo render sin escapar venga de
                            // SafeHtml, y tenerlo absoluto vale mas que ahorrar tres lineas.
                            $trazos = [
                                'informacion' => ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'M12 11v5', 'M12 8h.01'],
                                'hecho' => ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'm8.5 12.5 2.5 2.5 4.5-5'],
                                'atencion' => ['M12 4 3 19h18L12 4z', 'M12 10v4', 'M12 17h.01'],
                                'alto' => ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'M12 7v6', 'M12 16h.01'],
                            ];
                        @endphp
                        <div style="border-left:4px solid {{ $props['borderColor'] ?? $hBorde }}; background:{{ $props['bg'] ?? $hFondo }}; border-radius:0 10px 10px 0; padding:12px 14px; display:flex; gap:10px; align-items:flex-start;">
                            <svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none"
                                 stroke="{{ $props['borderColor'] ?? $hBorde }}" stroke-width="1.7"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 style="flex-shrink:0; margin-top:2px;">
                                @foreach($trazos[$hMarca] as $d)
                                    <path d="{{ $d }}"/>
                                @endforeach
                            </svg>
                            <div style="font-size:{{ $fontSize }}px; color:{{ $props['color'] ?? $hTexto }}; line-height:1.6;">{!! $html !!}</div>
                        </div>

                    @elseif($kind === 'quote')
                        {{-- La comilla va como columna del flex y no en
                             position:absolute: la vista publica no puede tener
                             posicionamiento absoluto suelto, que es lo que le
                             impide al modo movil recolocar los bloques. --}}
                        <div style="border-left:4px solid {{ $props['quoteColor'] ?? '#d14628' }}; padding:12px 18px; display:flex; gap:10px; align-items:flex-start;">
                            <span aria-hidden="true" style="font-size:34px; line-height:.8; color:{{ $props['quoteColor'] ?? '#d14628' }}; opacity:.25; flex-shrink:0;">&ldquo;</span>
                            <span style="font-size:{{ $fontSize }}px; color:{{ $props['color'] ?? '#334155' }}; line-height:1.7; font-style:italic;">{!! $html !!}</span>
                        </div>

                    @elseif($kind === 'document_note')
                        <div style="font-size:{{ $fontSize }}px; color:{{ $props['color'] ?? '#64748b' }}; line-height:1.6; font-style:italic;">{!! $html !!}</div>

                    @elseif($kind === 'field_line' || $kind === 'field_date_line')
                        @php
                            $lineaColor = $props['lineColor'] ?? '#0f172a';
                            $lineaGrosor = (int) ($props['lineThickness'] ?? 1);
                            $lineaAncho = (int) ($props['lineWidth'] ?? 200);
                        @endphp
                        <div style="display:flex; align-items:flex-end; gap:10px;">
                            <span style="font-size:{{ $fontSize }}px; font-weight:600; color:{{ $color }}; white-space:nowrap;">{!! $html !!}</span>
                            {{-- Linea para escribir a mano: la encuesta tambien se imprime --}}
                            <span style="flex:0 1 {{ $lineaAncho }}px; border-bottom:{{ $lineaGrosor }}px solid {{ $lineaColor }}; height:{{ round($fontSize * 1.2) }}px;"></span>
                        </div>

                    @elseif($kind === 'field_signature')
                        @php
                            $lineaColor = $props['lineColor'] ?? '#0f172a';
                            $lineaGrosor = (int) ($props['lineThickness'] ?? 1);
                        @endphp
                        <div style="display:flex; flex-direction:column; gap:8px;">
                            <span style="font-size:{{ $fontSize }}px; font-weight:600; color:{{ $color }};">{!! $html !!}</span>
                            <span style="display:block; width:100%; border-bottom:{{ $lineaGrosor }}px solid {{ $lineaColor }}; min-height:34px;"></span>
                        </div>

                    @elseif($kind === 'number_heading')
                        @php
                            $num = $props['sectionNumber'] ?? '01';
                            $numColor = $props['numberColor'] ?? '#d14628';
                        @endphp
                        <div style="display:flex; align-items:center; gap:16px;">
                            <div style="font-size:42px; font-weight:900; line-height:1; color:{{ $numColor }}; opacity:.25; letter-spacing:-2px; flex-shrink:0; font-variant-numeric:tabular-nums;">{{ $num }}</div>
                            <div style="font-size:{{ $fontSize }}px; font-weight:800; color:{{ $props['color'] ?? '#0f172a' }};">{!! $html !!}</div>
                        </div>

                    @elseif($kind === 'callout' || $kind === 'callout_tip')
                        @php
                            // Sin emoji por defecto: se ve distinto en cada sistema y rompe
                            // la tipografia de la hoja. Vacio significa "dibuja la marca",
                            // igual que en el editor; si el autor escribe algo (una letra,
                            // un emoji suyo), manda lo que escribio.
                            $icono = trim((string) ($props['calloutIcon'] ?? ''));
                            $titulo = $props['calloutTitle'] ?? 'Nota';
                            $borde = $props['borderColor'] ?? '#d14628';
                            $fondo = $props['bg'] ?? '#f2f8fa';
                        @endphp
                        <div style="border:1.5px solid {{ $borde }}; border-radius:14px; background:{{ $fondo }}; overflow:hidden;">
                            <div style="display:flex; align-items:center; gap:8px; padding:10px 14px; border-bottom:1px solid {{ $borde }}20; background:{{ $borde }}10;">
                                {{-- Marca redonda: las plantillas mandan una letra suelta
                                     ("i") y sin caja se leia como un signo perdido al lado
                                     del titulo. Con el circulo, tanto una letra como un
                                     emoji quedan como icono. --}}
                                <span class="callout-mark" aria-hidden="true"
                                      style="background:{{ $borde }}1a; color:{{ $borde }};">
                                    @if($icono !== '')
                                        {{ $icono }}
                                    @else
                                        {{-- Lapiz de corrector: la marca del producto para
                                             "esto es una nota del autor". --}}
                                        <svg viewBox="0 0 24 24" width="12" height="12" fill="none"
                                             stroke="currentColor" stroke-width="1.9"
                                             stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M4 20h4L19 9a2.1 2.1 0 0 0-3-3L5 17v3z"/>
                                            <path d="M15 6.5 17.5 9"/>
                                        </svg>
                                    @endif
                                </span>
                                <strong style="font-size:13px; color:{{ $borde }};">{{ $titulo }}</strong>
                            </div>
                            <div style="padding:12px 14px; font-size:{{ $fontSize }}px; color:{{ $props['color'] ?? '#1e293b' }}; line-height:1.6;">{!! $html !!}</div>
                        </div>

                    @elseif($kind === 'badge' || $kind === 'badge_solid')
                        @php
                            $variante = $props['badgeVariant'] ?? ($kind === 'badge_solid' ? 'solid' : 'pill');
                            $solido = $variante === 'solid';
                            $borde = $props['borderColor'] ?? '#fecabe';
                        @endphp
                        <div style="display:flex; justify-content:{{ ($props['align'] ?? 'center') === 'left' ? 'flex-start' : (($props['align'] ?? '') === 'right' ? 'flex-end' : 'center') }};">
                            <span style="
                                display:inline-flex; align-items:center; justify-content:center;
                                padding:6px 14px;
                                border-radius:{{ $solido ? '10px' : '999px' }};
                                border:{{ $solido ? 'none' : '1.5px solid '.$borde }};
                                background:{{ $props['bg'] ?? '#fff1ed' }};
                                color:{{ $props['color'] ?? '#ac371c' }};
                                font-size:{{ $fontSize }}px; font-weight:700; letter-spacing:.02em;
                            ">{!! $html !!}</span>
                        </div>

                    @elseif($kind === 'footer_band')
                        <div style="
                            width:100%; height:100%;
                            display:flex; align-items:center; justify-content:center;
                            padding:16px;
                            background:{{ $props['bg'] ?? '#3f73c9' }};
                            color:{{ $props['color'] ?? '#ffffff' }};
                            font-size:{{ $fontSize }}px; font-weight:700;
                        ">{!! $html !!}</div>

                    @elseif($kind === 'header_band')
                        @php
                            $bgColor = $props['bg'] ?? '#3f73c9';
                            $textColor = $props['color'] ?? '#ffffff';
                            $rotation = $props['rotation'] ?? 0;
                        @endphp
                        <div style="
                            width: 100%;
                            height: 100%;
                            background: {{ $bgColor }};
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            padding: 20px;
                            font-size: {{ $fontSize }}px;
                            font-weight: 900;
                            color: {{ $textColor }};
                            text-align: center;
                            letter-spacing: 0.5px;
                            transform: rotate({{ $rotation }}deg);
                        ">
                            {!! $html !!}
                        </div>

                    @elseif($kind === 'footer_band')
                        @php
                            $bgColor = $props['bg'] ?? '#3f73c9';
                            $rotation = $props['rotation'] ?? 0;
                        @endphp
                        <div style="
                            width: 100%;
                            height: 100%;
                            background: {{ $bgColor }};
                            transform: rotate({{ $rotation }}deg);
                        "></div>

                    @elseif($kind === 'shape_rect')
                        @php
                            $bgColor = $props['bg'] ?? '#3f73c9';
                            $borderColor = $props['borderColor'] ?? '#3f73c9';
                            $borderWidth = $props['borderWidth'] ?? 0;
                            $rotation = $props['rotation'] ?? 0;
                        @endphp
                        <div style="
                            width: 100%;
                            height: 100%;
                            background: {{ $bgColor }};
                            border: {{ $borderWidth }}px solid {{ $borderColor }};
                            border-radius: 8px;
                            transform: rotate({{ $rotation }}deg);
                        "></div>

                    @elseif($kind === 'shape_triangle')
                        @php
                            $bgColor = $props['bg'] ?? '#3f73c9';
                            $rotation = $props['rotation'] ?? 0;
                        @endphp
                        <div style="
                            width: 100%;
                            height: 100%;
                            transform: rotate({{ $rotation }}deg);
                        ">
                            <svg viewBox="0 0 100 100" style="width:100%;height:100%;" preserveAspectRatio="none">
                                <polygon points="50,10 90,90 10,90" fill="{{ $bgColor }}" />
                            </svg>
                        </div>

                    @elseif($kind === 'shape_diagonal')
                        @php
                            $bgColor = $props['bg'] ?? '#3f73c9';
                            $rotation = $props['rotation'] ?? 0;
                        @endphp
                        <div style="
                            width: 100%;
                            height: 100%;
                            transform: rotate({{ $rotation }}deg);
                        ">
                            <svg viewBox="0 0 100 100" style="width:100%;height:100%;" preserveAspectRatio="none">
                                <polygon points="0,0 100,0 100,100" fill="{{ $bgColor }}" />
                            </svg>
                        </div>

                    @elseif($kind === 'q_textarea')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px;color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif
                        <textarea name="{{ $inputName }}" class="q-input" rows="{{ (int)($props['rows'] ?? 4) }}"
                                  placeholder="{{ $props['placeholder'] ?? 'Escribe tu respuesta' }}"
                                  style="resize:vertical;" {{ $required ? 'required' : '' }}@if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif></textarea>

                    @elseif($kind === 'q_email' || $kind === 'q_phone')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px;color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif
                        <input type="{{ $kind === 'q_email' ? 'email' : 'tel' }}" name="{{ $inputName }}" class="q-input"
                               placeholder="{{ $props['placeholder'] ?? ($kind === 'q_email' ? 'nombre@correo.com' : '+54 11 1234 5678') }}"
                               {{ $required ? 'required' : '' }}@if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif>

                    @elseif($kind === 'q_file')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px;color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif
                        <input type="file" name="{{ $inputName }}" class="q-file"
                               accept="{{ \App\Support\AnswerFiles::accept() }}"
                               {{ $required ? 'required' : '' }}@if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif>
                        <p class="q-file-hint">
                            {{ $props['hint'] ?? 'PDF, imagen o documento' }} ·
                            hasta {{ round(\App\Support\AnswerFiles::maxKb() / 1024) }} MB
                        </p>

                    @elseif($kind === 'q_nps')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px;color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif
                        <div role="radiogroup" @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif style="display:flex;gap:4px;margin-top:8px;">
                            @for($n = 0; $n <= 10; $n++)
                                <label class="scale-label" style="flex:1;min-width:0;">
                                    <input type="radio" name="{{ $inputName }}" value="{{ $n }}" class="visualmente-oculto" {{ $required ? 'required' : '' }}>
                                    <span>{{ $n }}</span>
                                </label>
                            @endfor
                        </div>
                        <div style="display:flex;justify-content:space-between;margin-top:6px;font-size:11px;color:#4d595c;">
                            <span>{{ $props['labelLow'] ?? 'Nada probable' }}</span>
                            <span>{{ $props['labelHigh'] ?? 'Muy probable' }}</span>
                        </div>

                    @elseif($kind === 'q_matrix')
                        @php
                            $cols = $props['options'] ?? [];
                            $matrixRows = $props['rows'] ?? [];
                        @endphp
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px;color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif
                        <table @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif style="width:100%;border-collapse:collapse;">
                            <thead>
                                <tr>
                                    <th></th>
                                    @foreach($cols as $col)
                                        <th style="padding:6px 4px;font-size:11px;font-weight:600;color:#5b636d;text-align:center;">{{ $col }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($matrixRows as $rowIndex => $rowLabel)
                                    <tr>
                                        <td style="padding:8px 8px 8px 0;font-size:{{ $fontSize }}px;">{{ $rowLabel }}</td>
                                        @foreach($cols as $col)
                                            <td style="text-align:center;padding:8px 4px;">
                                                {{-- una respuesta por fila: el nombre lleva el indice de fila.
                                                     Cada radio dice fila y columna: suelto en una
                                                     celda, el lector solo anunciaba "boton de opcion". --}}
                                                <input type="radio" name="{{ $inputName }}[{{ $rowIndex }}]" value="{{ $col }}"
                                                       aria-label="{{ $rowLabel }}: {{ $col }}"
                                                       {{ $required ? 'required' : '' }}>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                    @elseif($kind === 'q_ranking')
                        @if($tieneTexto)
                        <label class="q-label" id="etq-{{ $originalIndex }}" style="font-size:{{ $fontSize * 1.15 }}px;color:{{ $color }};">
                            {!! $html !!} @if($required)<span class="q-req" aria-hidden="true">*</span><span class="visualmente-oculto"> (obligatoria)</span>@endif
                        </label>
                        @endif
                        {{-- Arrastrar para ordenar. Las posiciones las renumera el JS
                             al soltar, asi que nunca puede haber dos iguales. --}}
                        <div class="rank-list" role="list" @if($etiquetaGrupo !== '') aria-label="{{ $etiquetaGrupo }}"@endif style="display:flex;flex-direction:column;gap:8px;">
                            @foreach(($props['options'] ?? []) as $optIndex => $opt)
                                <div class="rank-item" role="listitem" draggable="true">
                                    <span class="rank-pos">{{ $optIndex + 1 }}</span>
                                    <span style="font-size:{{ $fontSize }}px;flex:1;">{{ $opt }}</span>
                                    <span class="rank-grip" aria-hidden="true">⠿</span>
                                    <input type="hidden" name="{{ $inputName }}[{{ $optIndex }}]" value="{{ $optIndex + 1 }}">
                                </div>
                            @endforeach
                        </div>

                    @elseif($kind === 'list' || $kind === 'list_numbered')
                        @php $numbered = $kind === 'list_numbered' || ($props['listVariant'] ?? $node['variant'] ?? '') === 'number'; @endphp
                        <div style="display:flex;flex-direction:column;gap:7px;">
                            @foreach(($props['options'] ?? []) as $i => $item)
                                <div style="display:flex;align-items:flex-start;gap:10px;">
                                    @if($numbered)
                                        <span style="font-size:{{ $fontSize }}px;font-weight:600;color:{{ $props['markerColor'] ?? '#2456c4' }};min-width:18px;">{{ $i + 1 }}.</span>
                                    @else
                                        <span style="width:6px;height:6px;border-radius:50%;background:{{ $props['markerColor'] ?? '#2456c4' }};margin-top:{{ round($fontSize * 0.45) }}px;flex-shrink:0;"></span>
                                    @endif
                                    <span style="font-size:{{ $fontSize }}px;color:{{ $color }};line-height:1.55;">{{ $item }}</span>
                                </div>
                            @endforeach
                        </div>

                    @elseif($kind === 'table')
                        @php $cols = $props['options'] ?? []; $tableRows = $props['rows'] ?? []; @endphp
                        <table style="width:100%;border-collapse:collapse;font-size:{{ $fontSize }}px;color:{{ $color }};">
                            <thead>
                                <tr>
                                    @foreach($cols as $col)
                                        <th style="text-align:left;padding:7px 10px;border:1px solid #cfd4d9;background:#f7f8f9;font-weight:600;">{{ $col }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($tableRows as $row)
                                    <tr>
                                        @foreach($cols as $ci => $col)
                                            <td style="padding:7px 10px;border:1px solid #cfd4d9;">{{ $row[$ci] ?? '' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                    @elseif($kind === 'kpi')
                        <div style="font-size:{{ round($fontSize * 2.6) }}px;font-weight:600;line-height:1.05;color:{{ $props['kpiColor'] ?? '#14171a' }};">
                            {{ $props['kpiValue'] ?? '0' }}
                        </div>
                        <div style="margin-top:4px;font-size:{{ $fontSize }}px;color:{{ $color }};">{!! $html !!}</div>

                    @elseif($kind === 'spacer')
                        {{-- separacion vertical: no dibuja nada --}}

                    @endif

                    @error('answers.'.$originalIndex)
                        <p class="q-error">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
            </div>
            @endforeach
        </div>{{-- /survey-sheet --}}

        @if(count($__paginas) > 1)
            {{-- El avance vive en la barra pegada de arriba; aqui abajo queda
                 solo una referencia discreta junto a los botones. --}}
            <div class="page-nav" data-total="{{ count($__paginas) }}">
                <button type="button" class="page-btn" data-nav="prev">Atrás</button>
                <span class="page-nav-hoja" data-nav-hoja aria-hidden="true">Hoja 1 de {{ count($__paginas) }}</span>
                <button type="button" class="page-btn primary" data-nav="next">Siguiente</button>
            </div>
        @endif

        {{-- Una encuesta recien creada no tiene bloques. Antes esto abria una
             hoja en blanco con un boton de enviar debajo: parecia que la vista
             previa estaba rota, cuando lo que faltaban eran preguntas. --}}
        @if(count($nodes) === 0)
            <div class="empty-survey">
                <p class="empty-survey-title">Esta encuesta todavía no tiene preguntas</p>
                <p class="empty-survey-text">
                    Quien la creó todavía la está armando. Vuelve a intentarlo en un rato.
                </p>
            </div>
        @else
            <div class="submit-wrap">
                <button type="submit" class="submit-btn" data-enviar>
                    <svg class="submit-marca" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    <span class="submit-giro" aria-hidden="true"></span>
                    <span data-enviar-texto>Enviar respuestas</span>
                </button>
            </div>
        @endif
    </form>
    @endif{{-- /$__enviada --}}

    <!-- Marca de agua flotante -->
    <div class="watermark">MetrikBound.com</div>

</div>{{-- /survey-wrap --}}

{{-- Escala, si/no, numerica y estrellas ya no llevan script: su estado
     elegido sale de :has(input:checked) en el CSS. El script de antes ponia
     una clase al hacer clic, y con teclado no hay clic. --}}
<script>
/* Ranking: arrastrar para ordenar.
   Los inputs ocultos guardan la posicion de cada opcion y se renumeran
   despues de cada movimiento, asi que dos opciones nunca comparten puesto. */
document.querySelectorAll('.rank-list').forEach((list) => {
    let dragged = null;

    // Tras cada movimiento se avisa con un change: el orden es una
    // respuesta como cualquier otra, y el avance y el borrador local lo
    // escuchan en el formulario.
    const renumber = () => {
        [...list.querySelectorAll('.rank-item')].forEach((item, i) => {
            item.querySelector('.rank-pos').textContent = i + 1;
            item.querySelector('input[type="hidden"]').value = i + 1;
        });
        list.dispatchEvent(new Event('change', { bubbles: true }));
    };

    list.addEventListener('dragstart', (e) => {
        dragged = e.target.closest('.rank-item');
        if (!dragged) return;
        dragged.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
    });

    list.addEventListener('dragend', () => {
        dragged?.classList.remove('dragging');
        list.querySelectorAll('.over').forEach((n) => n.classList.remove('over'));
        dragged = null;
        renumber();
    });

    list.addEventListener('dragover', (e) => {
        e.preventDefault();
        const target = e.target.closest('.rank-item');
        if (!target || !dragged || target === dragged) return;

        list.querySelectorAll('.over').forEach((n) => n.classList.remove('over'));
        target.classList.add('over');

        const rect = target.getBoundingClientRect();
        const despues = e.clientY > rect.top + rect.height / 2;
        target.parentNode.insertBefore(dragged, despues ? target.nextSibling : target);
    });

    list.addEventListener('drop', (e) => e.preventDefault());

    // Teclado: las flechas mueven el elemento enfocado
    list.querySelectorAll('.rank-item').forEach((item) => {
        item.tabIndex = 0;
        item.addEventListener('keydown', (e) => {
            if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
            e.preventDefault();
            const hermano = e.key === 'ArrowUp' ? item.previousElementSibling : item.nextElementSibling;
            if (!hermano) return;
            list.insertBefore(e.key === 'ArrowUp' ? item : hermano, e.key === 'ArrowUp' ? hermano : item);
            renumber();
            item.focus();
        });
    });
});
</script>

</body>
</html>
