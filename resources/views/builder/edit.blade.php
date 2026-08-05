@extends('layouts.builder')

@section('title', 'Builder — '.$survey->title)
@section('subtitle', $survey->title)

{{-- El layout carga el catalogo de fuentes del documento (googleFontsUrl),
     que no incluye las del cromo. Sin esto, builder.css pide IBM Plex Sans y
     el navegador dibuja la del sistema: exactamente el error que ya se pago
     una vez con Inter — nada parece roto, solo menos cuidado. --}}
@push('styles')
  <link href="{{ \App\Support\BuilderFonts::interfazUrl() }}" rel="stylesheet">
@endpush

@section('content')

@php
    // Marcas dibujadas del cromo. Mismo trazo que el componente <x-icono>:
    // caja de 24, sin relleno, currentColor y 1.7 de grosor.
    //
    // Antes eran glifos sueltos de la fuente del sistema (⚙, ▢, ◫, ⇤, ☷).
    // Cada sistema los dibuja distinto, varios ni siquiera existen fuera del
    // suyo y ninguno hereda el peso ni el color del texto que acompanan.
    $marca = fn (string $trazo, int $px = 20) => '<svg width="'.$px.'" height="'.$px.'" viewBox="0 0 24 24"'
        .' fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"'
        .' aria-hidden="true">'.$trazo.'</svg>';
@endphp

<div class="builderApp">
  <aside class="rail">
    <div class="railBtn active" data-tab="text">
      <div class="railIcon">{!! $marca('<path d="M5 6.5V5h14v1.5M12 5v14M9 19h6"/>') !!}</div>
      <div class="railLabel">Texto</div>
    </div>

    <div class="railBtn" data-tab="questions">
      <div class="railIcon">{!! $marca('<circle cx="12" cy="12" r="9"/><path d="M9.6 9.4a2.5 2.5 0 0 1 4.8 1c0 1.7-2.4 2-2.4 3.5M12 16.9v.2"/>') !!}</div>
      <div class="railLabel">Preguntas</div>
    </div>

    <div class="railBtn" data-tab="media">
      <div class="railIcon">{!! $marca('<rect x="3" y="3" width="8" height="8" rx="1.5"/><circle cx="17.5" cy="7" r="4"/><path d="M7 13.5 11.5 21h-9Z"/>') !!}</div>
      <div class="railLabel">Elementos</div>
    </div>

    <div class="railBtn" data-tab="templates">
      <div class="railIcon">{!! $marca('<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M9 9v11"/>') !!}</div>
      <div class="railLabel">Plantillas</div>
    </div>

    {{-- Un pliego con su guia de margenes dentro: es exactamente lo que esta
         pestana ajusta. --}}
    <div class="railBtn" data-tab="page">
      <div class="railIcon">{!! $marca('<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 6.5h8v11H8Z" stroke-dasharray="2 2.6"/>') !!}</div>
      <div class="railLabel">Hoja</div>
    </div>
  </aside>

  <aside class="leftPanel">
    <div class="leftHead">
      <h3 class="panelTitle" id="leftTitle">Herramientas</h3>
      <p class="panelSub" id="leftSub">Haz clic en un bloque para añadirlo, o arrástralo a la hoja.</p>
    </div>

    {{-- Con 51 bloques repartidos en pestañas, encontrar "firma" o "NPS"
         era cuestion de memoria. Filtra la pestaña activa por nombre. --}}
    <div class="paletteSearch">
      <input id="paletteSearch" type="search" placeholder="Buscar bloque…" autocomplete="off">
    </div>

    <div id="tab_text" class="tab">
      {{-- La paleta se genera desde resources/js/builder/catalog.js --}}
      <div class="toolGrid" id="palette_text"></div>
    </div>

    <div id="tab_questions" class="tab" style="display:none;">
      {{-- La paleta se genera desde resources/js/builder/catalog.js --}}
      <div class="toolGrid" id="palette_questions"></div>
    </div>

    <div id="tab_media" class="tab" style="display:none;">
      {{-- La paleta se genera desde resources/js/builder/catalog.js --}}
      <div class="toolGrid" id="palette_media"></div>
    </div>

    <div id="tab_page" class="tab" style="display:none;">
      <div class="leftHead">
        <h3 class="panelTitle" style="margin-bottom:2px;">Hoja</h3>
        <p class="panelSub">Configuración visual de la hoja.</p>
      </div>

      <div class="field">
        <label>Tamaño</label>
        <select id="pagePreset">
          <option value="a4">A4 — 210 × 297 mm</option>
          <option value="a3">A3 — 297 × 420 mm</option>
          <option value="letter">Carta — 216 × 279 mm</option>
          <option value="legal">Oficio — 216 × 356 mm</option>
        </select>
      </div>

      <div class="field">
        <label>Orientación</label>
        <div class="styleToggleRow">
          <label class="styleToggle"><input type="radio" name="pageOri" value="portrait" checked><span>Vertical</span></label>
          <label class="styleToggle"><input type="radio" name="pageOri" value="landscape"><span>Horizontal</span></label>
        </div>
      </div>

      <div class="field">
        <label>Márgenes <span class="mini" id="pageMarginVal">20 mm</span></label>
        <div class="rangeRow">
          <input id="pageMargin" type="range" min="0" max="40" step="1" value="20">
        </div>
        <p class="fieldHint">Se dibujan como guía; no mueven los bloques.</p>
      </div>

      <div class="field">
        <label>Fondo</label>
        <div class="styleToggleRow">
          <label class="styleToggle"><input type="radio" name="pageBgType" value="solid" checked><span>Sólido</span></label>
          <label class="styleToggle"><input type="radio" name="pageBgType" value="gradient"><span>Degradado</span></label>
        </div>
        <div class="styleToggleRow" style="margin-top:8px;">
          <input id="pageBgC1" type="color" value="#ffffff" style="flex:1;min-width:0;height:34px;padding:2px;">
          <input id="pageBgC2" type="color" value="#ebf3f4" style="flex:1;min-width:0;height:34px;padding:2px;">
        </div>
      </div>

      <div class="field">
        <label>Tamaño real <span class="mini" id="pageSizeVal">794 × 1123 px</span></label>
      </div>
    </div>

    <div id="tab_templates" class="tab" style="display:none;">
      <div class="leftHead">
        <h3 class="panelTitle" style="margin-bottom:2px;">Plantillas</h3>
        <p class="panelSub">Reemplazan el contenido actual de la hoja.</p>
      </div>

      {{-- Lo llena renderTemplateList() desde templates.js --}}
      <div class="templateGrid" id="templateGrid"></div>
    </div>
  </aside>

  <main class="canvasWrap" id="canvasWrap">
    {{-- Pestañas de página. Las llena renderPageTabs() en main.js. --}}
    <div class="pageTabs" id="pageTabs"></div>

    <div class="canvasBg"></div>

    <div class="paper" id="paper">
      <div class="marginGuide" id="marginGuide"></div>
      <div class="guideLine v" id="gV"></div>
      <div class="guideLine h" id="gH"></div>
    </div>
  </main>

  <aside class="rightPanel">
    {{-- Los ajustes del examen vivian en la pagina de Resultados, a la que solo
         se llega despues de publicar: la nota de corte y "qué ve quien
         responde" se elegian cuando el enlace ya estaba repartido. Aqui son
         parte de armar la encuesta, y por eso salen del mismo panel donde se
         edita todo lo demas — que debajo de 1360px ya es un cajon que entra
         desde la derecha.

         Se guarda por fetch: recargar el editor perderia la seleccion, el zoom
         y la pagina abierta. --}}
    <div class="propCard" id="examenPanel" style="margin-bottom:14px;" hidden>
      <h3 class="propTitle">Examen</h3>
      <p class="propSub" id="examenPanelResumen">Ninguna pregunta tiene puntos todavía.</p>

      <div class="field">
        <label for="examenPassMark">Nota de corte <span class="mini">% para aprobar</span></label>
        <input id="examenPassMark" type="number" min="1" max="100" step="1" style="width:90px;">
        <p class="fieldHint">Quien responde lo ve junto a su nota: sin el número, un 65 no dice si aprobó.</p>
      </div>

      <div class="field">
        <label>Intentos</label>
        <div class="toggleRow">
          <span>Un solo intento</span>
          <input type="checkbox" id="examenUnIntento">
        </div>
        <p class="fieldHint">Cada persona entrega una vez. Sin esto, quien vuelva a abrir el enlace responde de nuevo.</p>
      </div>

      <div class="field">
        <label>Qué ve quien responde al entregar</label>
        <div class="toggleRow">
          <span>Su nota</span>
          <input type="checkbox" id="examenVerNota">
        </div>
        <div class="toggleRow" style="margin-top:8px;">
          <span>Qué falló y por qué</span>
          <input type="checkbox" id="examenVerRespuestas">
        </div>
        {{-- Son dos decisiones distintas: la nota se suele querer mostrar y la
             clave casi nunca, porque quien entrega una vez se la lleva. --}}
        <p class="fieldHint">Lo segundo incluye la respuesta correcta y tu comentario de cada pregunta. Quien entregue una vez se lleva la clave y puede pasarla, así que decídelo antes de repartir el enlace.</p>
      </div>

      <div class="field">
        <label>Revisión</label>
        {{-- La llena revisarExamen() desde resources/js/builder/examen.js --}}
        <div id="examenAvisos"></div>
      </div>

      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
        {{-- El guardado es por fetch y no recarga: sin este acuse, nada
             confirma que el cambio llegó. --}}
        <span class="mini" id="examenGuardado" role="status"></span>
        <button type="button" class="shareWarnBtn" id="examenCerrar" style="width:auto;margin:0;">Cerrar</button>
      </div>
    </div>

    <div class="propHead">
      <h3 class="propTitle">Propiedades</h3>
      <p class="propSub" id="propHint">Selecciona un bloque para editar su contenido y estilo.</p>
    </div>

    <div id="props" class="propCard" style="display:none;">
      <div class="field">
        <label>Contenido</label>
        <textarea class="textarea" id="propText" placeholder="Escribe aquí..." spellcheck="false"></textarea>
      </div>

      <details class="propGroup" data-grupo="texto" open>
        <summary>Texto</summary>

      <div class="row2">
        <div class="field">
          <label>Fuente</label>
          <select class="select" id="propFont"></select>
        </div>
        <div class="field">
          <label>Tamaño</label>
          <select class="select" id="propSize"></select>
        </div>
      </div>

      <div class="row2">
        <div class="field">
          <label>Color texto (bloque)</label>
          <div class="colorChip" id="propColorBtn">
            <input class="colorNative" id="propColor" type="color" value="#141c1e">
            <span class="colorSwatch" id="propColorSw"></span>
            <span class="colorText" id="propColorTxt">#141c1e</span>
          </div>
        </div>

        <div class="field">
          <label>Fondo bloque</label>
          <div class="colorChip" id="propBgBtn">
            <input class="colorNative" id="propBg" type="color" value="#ffffff">
            <span class="colorSwatch" id="propBgSw"></span>
            <span class="colorText" id="propBgTxt">#ffffff</span>
          </div>
        </div>
      </div>

      <div class="field" id="propOptColorWrap" style="display:none;">
        <label>Color letra (opciones)</label>
        <div class="colorChip" id="propOptColorBtn">
          <input class="colorNative" id="propOptColor" type="color" value="#141c1e">
          <span class="colorSwatch" id="propOptColorSw"></span>
          <span class="colorText" id="propOptColorTxt">#141c1e</span>
        </div>
        <div class="mini" style="margin-top:8px;">Aplica a Radio / Checkbox / Combo box.</div>
      </div>

      <div class="field">
        <label>Alineación</label>
        <div class="seg" id="propAlign">
          <button type="button" data-align="left" class="active">Izq</button>
          <button type="button" data-align="center">Centro</button>
          <button type="button" data-align="right">Der</button>
        </div>
      </div>

{{-- Estilo del bloque. Los controles se enlazan solos desde la tabla
           STYLE_CONTROLS de render.js: agregar uno es agregar una fila alli. --}}
      <div class="field">
        <label>Estilo de texto</label>
        <div class="styleToggleRow">
          <label class="styleToggle"><input id="propBold" type="checkbox"><span style="font-weight:600;">B</span></label>
          <label class="styleToggle"><input id="propItalic" type="checkbox"><span style="font-style:italic;">I</span></label>
          <label class="styleToggle"><input id="propUnderline" type="checkbox"><span style="text-decoration:underline;">U</span></label>
        </div>
      </div>

<div class="field">
        <label>Interlineado</label>
        <div class="rangeRow">
          <input id="propLineHeight" type="range" min="1" max="3" step="0.05" value="1.5" data-default="1.5">
          <span class="mini" id="propLineHeightVal">1.5</span>
        </div>
      </div>

<div class="field">
        <label>Espaciado de letras</label>
        <div class="rangeRow">
          <input id="propLetterSpacing" type="range" min="-2" max="12" step="0.5" value="0" data-default="0">
          <span class="mini" id="propLetterSpacingVal">0px</span>
        </div>
      </div>


      </details>

      <details class="propGroup" data-grupo="aspecto" open>
        <summary>Aspecto</summary>

      <div class="field">
        <label>Transparencia</label>
        <div class="rangeRow">
          <input id="propAlpha" type="range" min="0" max="100" value="100">
          <span class="mini" id="propAlphaVal">100%</span>
        </div>
      </div>

            <div class="field">
        <label>Redondeo</label>
        <div class="rangeRow">
          <input id="propRadius" type="range" min="0" max="48" value="0" data-default="0">
          <span class="mini" id="propRadiusVal">0px</span>
        </div>
      </div>

      <div class="field">
        <label>Relleno interno</label>
        <div class="rangeRow">
          <input id="propPadding" type="range" min="0" max="64" value="0" data-default="0">
          <span class="mini" id="propPaddingVal">0px</span>
        </div>
      </div>

      <div class="field">
        <label>Sombra</label>
        <select id="propShadow" data-default="none">
          <option value="none">Sin sombra</option>
          <option value="sm">Suave</option>
          <option value="md">Media</option>
          <option value="lg">Pronunciada</option>
        </select>
      </div>

                  <div class="field">
        <label>Degradado de fondo</label>
        <div class="styleToggleRow">
          <label class="styleToggle" style="flex:0 0 auto;"><input id="propGradient" type="checkbox"><span>On</span></label>
          <input id="propGradientTo" type="color" value="#d14628" style="flex:1;min-width:0;height:34px;padding:2px;">
        </div>
        <div class="rangeRow" style="margin-top:8px;">
          <input id="propGradientAngle" type="range" min="0" max="360" value="135" data-default="135">
          <span class="mini" id="propGradientAngleVal">135deg</span>
        </div>
      </div>

      {{-- Examen: solo tiene sentido en bloques de pregunta. --}}
      </details>

      <details class="propGroup" data-grupo="examen" open>
        <summary>Examen y lógica</summary>

      <div class="field quizField" id="quizWrap" style="display:none;">
        <label>Examen</label>

        <div class="rangeRow">
          <input id="quizPoints" type="number" min="0" step="1" placeholder="Puntos" style="width:90px;">
          <span class="mini">puntos</span>
        </div>

        {{-- La clave se elige donde el tipo tiene dominio conocido: el input
             cambia de type según la pregunta (número con su min/max, fecha,
             lista de opciones). Escrita a mano salían claves como "5
             estrellas" o "12/03/2026", que no acierta nadie. --}}
        <div id="quizCorrectWrap" style="margin-top:8px;">
          <select id="quizCorrectSelect" style="display:none;"></select>
          <input id="quizCorrect" type="text" placeholder="Respuesta correcta">
          <p class="fieldHint" id="quizCorrectHint"></p>
        </div>

        <input id="quizFeedback" type="text" placeholder="Comentario al corregir (opcional)" style="margin-top:8px;">
        <p class="fieldHint">Con 0 puntos o sin respuesta correcta, la pregunta no entra en la nota.</p>

        {{-- Segunda entrada al panel: el chip de la barra vive en .topCenter,
             que desaparece por debajo de 1180px. --}}
        <button type="button" class="shareWarnBtn" id="quizAbrirPanel">Ajustes del examen…</button>
      </div>

      {{-- Lógica condicional. La lista de preguntas la llena render.js con las
           demás preguntas de la hoja. --}}
      <div class="field condField">
        <label>Mostrar solo si…</label>

        <select id="condBlock">
          <option value="">Siempre visible</option>
        </select>

        <div id="condDetail" style="display:none;">
          <select id="condOperator" style="margin-top:8px;">
            <option value="equals">es igual a</option>
            <option value="not_equals">no es igual a</option>
            <option value="contains">contiene</option>
            <option value="greater">es mayor que</option>
            <option value="less">es menor que</option>
            <option value="answered">tiene respuesta</option>
            <option value="empty">está vacía</option>
          </select>

          <div id="condValueWrap" style="margin-top:8px;">
            <select id="condValueSelect" style="display:none;"></select>
            <input id="condValue" type="text" placeholder="Valor">
          </div>

          <p class="fieldHint" id="condHint"></p>
        </div>
      </div>

      <div class="toggleRow">
        <span>Requerida</span>
        <input type="checkbox" id="propRequired">
      </div>

      </details>

      <details class="propGroup" data-grupo="bloque" open>
        <summary>Ajustes del bloque</summary>

      <div class="field" id="propOptionsWrap" style="display:none;">
        <label>Opciones (una por línea)</label>
        <textarea class="textarea" id="propOptions" placeholder="Opción 1&#10;Opción 2&#10;Opción 3"></textarea>
      </div>

      <!-- Propiedades de separador -->
      <div id="propDividerWrap" style="display:none;">
        <div class="field">
          <label>Color de línea</label>
          <div class="colorChip" id="propDividerColorBtn">
            <input class="colorNative" id="propDividerColor" type="color" value="#d9e1e3">
            <span class="colorSwatch" id="propDividerColorSw"></span>
            <span class="colorText" id="propDividerColorTxt">#d9e1e3</span>
          </div>
        </div>
        <div class="field">
          <label>Grosor</label>
          <div class="rangeRow">
            <input id="propDividerThickness" type="range" min="1" max="8" value="2">
            <span class="mini" id="propDividerThicknessVal">2px</span>
          </div>
        </div>
      </div>

      <!-- Propiedades de highlight box -->
      <div id="propHighlightWrap" style="display:none;">
        <div class="field">
          <label>Color de borde</label>
          <div class="colorChip" id="propBorderColorBtn">
            <input class="colorNative" id="propBorderColor" type="color" value="#d14628">
            <span class="colorSwatch" id="propBorderColorSw"></span>
            <span class="colorText" id="propBorderColorTxt">#d14628</span>
          </div>
        </div>
      </div>

      <!-- Propiedades de quote -->
      <div id="propQuoteWrap" style="display:none;">
        <div class="field">
          <label>Color de acento</label>
          <div class="colorChip" id="propQuoteColorBtn">
            <input class="colorNative" id="propQuoteColor" type="color" value="#d14628">
            <span class="colorSwatch" id="propQuoteColorSw"></span>
            <span class="colorText" id="propQuoteColorTxt">#d14628</span>
          </div>
        </div>
      </div>

      <!-- Propiedades de callout -->
      <div id="propCalloutWrap" style="display:none;">
        <div class="row2">
          {{-- Vacío dibuja la marca de la casa, un lápiz de corrector. El
               campo queda para quien quiera poner la suya. --}}
          <div class="field">
            <label>Marca</label>
            <input class="input" id="propCalloutIcon" type="text" value="" maxlength="4" placeholder="Automática" style="text-align:center;font-size:18px;">
          </div>
          <div class="field">
            <label>Título</label>
            <input class="input" id="propCalloutTitle" type="text" value="Nota" placeholder="Nota">
          </div>
        </div>
        <div class="field">
          <label>Color de borde</label>
          <div class="colorChip" id="propCalloutColorBtn">
            <input class="colorNative" id="propCalloutColor" type="color" value="#d14628">
            <span class="colorSwatch" id="propCalloutColorSw"></span>
            <span class="colorText" id="propCalloutColorTxt">#d14628</span>
          </div>
        </div>
      </div>

      <!-- Propiedades de number_heading -->
      <div id="propNumberWrap" style="display:none;">
        <div class="row2">
          <div class="field">
            <label>Número</label>
            <input class="input" id="propSectionNumber" type="text" value="01" maxlength="4" style="text-align:center;font-weight:600;">
          </div>
          <div class="field">
            <label>Color número</label>
            <div class="colorChip" id="propNumberColorBtn">
              <input class="colorNative" id="propNumberColor" type="color" value="#d14628">
              <span class="colorSwatch" id="propNumberColorSw"></span>
              <span class="colorText" id="propNumberColorTxt">#d14628</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Propiedades de formas decorativas -->
      <div id="propShapeWrap" style="display:none;">
        <div class="field">
          <label>Color de forma</label>
          <div class="colorChip" id="propShapeColorBtn">
            <input class="colorNative" id="propShapeColor" type="color" value="#d14628">
            <span class="colorSwatch" id="propShapeColorSw"></span>
            <span class="colorText" id="propShapeColorTxt">#d14628</span>
          </div>
        </div>
        <div class="field" id="propShapeBorderWrap">
          <label>Borde</label>
          <div class="row2">
            <div class="colorChip" id="propShapeBorderColorBtn">
              <input class="colorNative" id="propShapeBorderColor" type="color" value="#d14628">
              <span class="colorSwatch" id="propShapeBorderColorSw"></span>
              <span class="colorText" id="propShapeBorderColorTxt">#d14628</span>
            </div>
            <div class="rangeRow">
              <input id="propShapeBorderWidth" type="range" min="0" max="10" value="0">
              <span class="mini" id="propShapeBorderWidthVal">0px</span>
            </div>
          </div>
        </div>
        <div class="field">
          <label>Rotación</label>
          <div class="rangeRow">
            <input id="propShapeRotation" type="range" min="0" max="360" value="0">
            <span class="mini" id="propShapeRotationVal">0°</span>
          </div>
        </div>
      </div>

      <!-- Propiedades de campos de formulario -->
      <div id="propFieldWrap" style="display:none;">
        <div class="field">
          <label>Color de línea</label>
          <div class="colorChip" id="propFieldLineColorBtn">
            <input class="colorNative" id="propFieldLineColor" type="color" value="#141c1e">
            <span class="colorSwatch" id="propFieldLineColorSw"></span>
            <span class="colorText" id="propFieldLineColorTxt">#141c1e</span>
          </div>
        </div>
        <div class="field" id="propFieldLineWidthWrap">
          <label>Ancho de línea</label>
          <div class="rangeRow">
            <input id="propFieldLineWidth" type="range" min="50" max="400" value="200">
            <span class="mini" id="propFieldLineWidthVal">200px</span>
          </div>
        </div>
        <div class="field">
          <label>Grosor de línea</label>
          <div class="rangeRow">
            <input id="propFieldLineThickness" type="range" min="1" max="5" value="1">
            <span class="mini" id="propFieldLineThicknessVal">1px</span>
          </div>
        </div>
      </div>

      <!-- Selector de estilo visual para preguntas -->
      <div id="propVisualStyleWrap" style="display:none;">
        <div class="field">
          <label>Estilo visual</label>
          <div class="seg" id="propVisualStyle">
            <button type="button" data-style="modern" class="active">Moderno</button>
            <button type="button" data-style="document">Documento</button>
          </div>
          <div class="mini" style="margin-top:8px;">Moderno: UI interactiva. Documento: estilo impreso.</div>
        </div>
      </div>

      </details>
    </div>

    <div class="propCard" style="margin-top:14px;">
      <div class="field">
        <label>Modo de vista</label>
        <div class="seg" id="viewModeToggle">
          <button type="button" data-mode="block" class="active">Editar</button>
          <button type="button" data-mode="clean">Vista Final</button>
        </div>
        <div class="mini" style="margin-top:8px;">Cambia entre modo edición o vista final lista para imprimir.</div>
      </div>
    </div>
  </aside>
</div>

<div id="alignBar" class="alignBar">
  <span class="alignCount" id="alignCount">0 seleccionados</span>
  <span class="alignSep"></span>
  {{-- Cada marca dibuja la operacion: el eje contra el que se alinea, y dos
       cajas colocandose. Los glifos anteriores (⇤ ⤒ ☷) no decian nada de eso
       y varios ni se dibujaban fuera de un sistema. --}}
  <button type="button" data-align="left"   title="Alinear a la izquierda">{!! $marca('<path d="M4 4v16"/><rect x="7" y="6.5" width="12" height="4" rx="1"/><rect x="7" y="13.5" width="7" height="4" rx="1"/>', 17) !!}</button>
  <button type="button" data-align="center" title="Centrar horizontalmente">{!! $marca('<path d="M12 3v18"/><rect x="5" y="6.5" width="14" height="4" rx="1"/><rect x="8.5" y="13.5" width="7" height="4" rx="1"/>', 17) !!}</button>
  <button type="button" data-align="right"  title="Alinear a la derecha">{!! $marca('<path d="M20 4v16"/><rect x="5" y="6.5" width="12" height="4" rx="1"/><rect x="10" y="13.5" width="7" height="4" rx="1"/>', 17) !!}</button>
  <span class="alignSep"></span>
  <button type="button" data-align="top"    title="Alinear arriba">{!! $marca('<path d="M4 4h16"/><rect x="6.5" y="7" width="4" height="12" rx="1"/><rect x="13.5" y="7" width="4" height="7" rx="1"/>', 17) !!}</button>
  <button type="button" data-align="middle" title="Centrar verticalmente">{!! $marca('<path d="M3 12h18"/><rect x="6.5" y="5" width="4" height="14" rx="1"/><rect x="13.5" y="8.5" width="4" height="7" rx="1"/>', 17) !!}</button>
  <button type="button" data-align="bottom" title="Alinear abajo">{!! $marca('<path d="M4 20h16"/><rect x="6.5" y="5" width="4" height="12" rx="1"/><rect x="13.5" y="10" width="4" height="7" rx="1"/>', 17) !!}</button>
  <span class="alignSep"></span>
  <button type="button" data-distribute="horizontal" title="Distribuir horizontalmente (3 o más)">{!! $marca('<path d="M4 4v16M20 4v16"/><rect x="9.5" y="7" width="5" height="10" rx="1"/>', 17) !!}</button>
  <button type="button" data-distribute="vertical"   title="Distribuir verticalmente (3 o más)">{!! $marca('<path d="M4 4h16M4 20h16"/><rect x="7" y="9.5" width="10" height="5" rx="1"/>', 17) !!}</button>
</div>

<div id="builderContextMenu" class="builderContextMenu" style="display:none;">
  <button type="button" data-action="duplicate">Duplicar <span class="ctxKey">Ctrl+D</span></button>
  <button type="button" data-action="front">Traer al frente</button>
  <button type="button" data-action="back">Enviar atrás</button>
  <button type="button" data-action="lock" id="ctxLockBtn">Bloquear</button>
  <button type="button" data-action="delete" class="danger">Eliminar <span class="ctxKey">Supr</span></button>
</div>

<script>
  window.__SURVEY_ID__ = @json($survey->id);
  window.__BUILDER_STATE__ = @json($builderState);
  window.__AUTOSAVE_URL__ = @json(route('builder.autosave', ['survey' => $survey->id]));
  window.__BUILDER_TEMPLATES_URL__ = @json(route('builder.templates'));
  window.__CSRF__ = @json(csrf_token());

  {{-- Ajustes del examen: la ruta ya existia (la usa el formulario de
       Resultados) y el panel del editor escribe contra ella.

       Los valores salen de QuizGrader, no de settings_json en crudo, para que
       el panel arranque mostrando exactamente el corte con el que se va a
       calificar y no un 60 supuesto. --}}
  @php
      // El arreglo se arma aqui y no dentro de @json(...): con varias lineas y
      // comentarios dentro, el analizador de argumentos de Blade no encontraba
      // el cierre del corchete y la vista entera dejaba de compilar — el editor
      // devolvia 500 para cualquier encuesta.
      $__examen = [
          'passMark' => \App\Support\QuizGrader::passMark($survey->settings_json),
          'showScore' => \App\Support\QuizGrader::showsScore($survey->settings_json),
          'showAnswers' => \App\Support\QuizGrader::showsAnswers($survey->settings_json),
          // La columna guarda lo contrario: un solo intento es no permitir varios.
          'singleAttempt' => ! $survey->allow_multiple_responses,
          // null = nadie lo declaro y manda lo que digan las preguntas.
          'enabled' => $survey->settings_json['quiz']['enabled'] ?? null,
      ];
  @endphp
  window.__EXAMEN_URL__ = @json(route('surveys.quizSettings', $survey));
  window.__EXAMEN_AJUSTES__ = @json($__examen);

  window.addEventListener('DOMContentLoaded', () => {
    const myLogoUrl = @json(asset('images/logo-metrikbound.svg'));
    window.dispatchEvent(new CustomEvent('builder:setLogo', { detail: { dataUrl: myLogoUrl } }));

    const propColor = document.getElementById('propColor');
    const propBg = document.getElementById('propBg');
    const propOptColor = document.getElementById('propOptColor');

    const propColorSw = document.getElementById('propColorSw');
    const propColorTxt = document.getElementById('propColorTxt');
    const propBgSw = document.getElementById('propBgSw');
    const propBgTxt = document.getElementById('propBgTxt');
    const propOptColorSw = document.getElementById('propOptColorSw');
    const propOptColorTxt = document.getElementById('propOptColorTxt');

    const propAlpha = document.getElementById('propAlpha');
    const propAlphaVal = document.getElementById('propAlphaVal');

    if (propColor) {
      propColor.addEventListener('input', () => {
        if (propColorSw) propColorSw.style.background = propColor.value;
        if (propColorTxt) propColorTxt.textContent = propColor.value;
      });
      propColor.dispatchEvent(new Event('input'));
    }

    if (propBg) {
      propBg.addEventListener('input', () => {
        if (propBgSw) propBgSw.style.background = propBg.value;
        if (propBgTxt) propBgTxt.textContent = propBg.value;
      });
      propBg.dispatchEvent(new Event('input'));
    }

    if (propOptColor) {
      propOptColor.addEventListener('input', () => {
        if (propOptColorSw) propOptColorSw.style.background = propOptColor.value;
        if (propOptColorTxt) propOptColorTxt.textContent = propOptColor.value;
      });
      propOptColor.dispatchEvent(new Event('input'));
    }

    if (propAlpha && propAlphaVal) {
      propAlpha.addEventListener('input', () => {
        propAlphaVal.textContent = `${propAlpha.value}%`;
      });
    }

    // Toggle de modo de vista (bloques vs limpio)
    const viewModeToggle = document.getElementById('viewModeToggle');
    const paper = document.getElementById('paper');
    
    if (viewModeToggle && paper) {
      // Cargar preferencia guardada
      const savedMode = localStorage.getItem('builderViewMode') || 'block';
      
      if (savedMode === 'clean') {
        paper.classList.add('clean-mode');
        document.querySelectorAll('.block').forEach(block => {
          block.classList.add('clean-view');
        });
        viewModeToggle.querySelector('[data-mode="clean"]').classList.add('active');
        viewModeToggle.querySelector('[data-mode="block"]').classList.remove('active');
      }

      viewModeToggle.addEventListener('click', (e) => {
        const btn = e.target.closest('button');
        if (!btn) return;

        const mode = btn.dataset.mode;
        
        // Actualizar botones activos
        viewModeToggle.querySelectorAll('button').forEach(b => {
          b.classList.toggle('active', b === btn);
        });

        // Aplicar o quitar clase clean-view a todos los bloques
        const allBlocks = paper.querySelectorAll('.block');
        
        if (mode === 'clean') {
          paper.classList.add('clean-mode');
          allBlocks.forEach(block => {
            block.classList.add('clean-view');
          });
        } else {
          paper.classList.remove('clean-mode');
          allBlocks.forEach(block => {
            block.classList.remove('clean-view');
          });
        }

        // Guardar preferencia
        localStorage.setItem('builderViewMode', mode);

        // La marca de puntos es ayuda del editor y no puede quedarse en la
        // vista final: renderCanvas la vuelve a decidir con el modo ya puesto.
        window.renderCanvas && window.renderCanvas();
      });

      // Observar nuevos bloques agregados
      const observer = new MutationObserver((mutations) => {
        const currentMode = localStorage.getItem('builderViewMode') || 'block';
        if (currentMode === 'clean') {
          mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
              if (node.classList && node.classList.contains('block')) {
                node.classList.add('clean-view');
              }
            });
          });
        }
      });

      observer.observe(paper, { childList: true });
    }

    // Manejar clics en previsualizaciones de estilos
    // Los estilos de texto ahora son entradas del catalogo (catalog.js).

    // ── Helpers para color chips de nuevos controles ──
    function bindColorChip(inputId, swatchId, textId, propKey, extraFn) {
      const input = document.getElementById(inputId);
      const swatch = document.getElementById(swatchId);
      const text = document.getElementById(textId);
      if (!input) return;

      input.addEventListener('input', () => {
        if (swatch) swatch.style.background = input.value;
        if (text) text.textContent = input.value;
        if (window.updateBlock && window.getSelectedBlock) {
          const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
          if (!block) return;
          const patch = { props: {} };
          patch.props[propKey] = input.value;
          window.updateBlock(block.id, patch);
          if (extraFn) extraFn(block, input.value);
          if (window.renderCanvas) window.renderCanvas();
          if (window.selectBlockById) window.selectBlockById(block.id);
          if (window.builderAutosave) window.builderAutosave();
          if (window.builderPersistSelected) window.builderPersistSelected();
        }
      });
      input.dispatchEvent(new Event('input'));
    }

    // Separador: color de línea
    const propDividerColor = document.getElementById('propDividerColor');
    const propDividerColorSw = document.getElementById('propDividerColorSw');
    const propDividerColorTxt = document.getElementById('propDividerColorTxt');
    if (propDividerColor) {
      propDividerColor.addEventListener('input', () => {
        if (propDividerColorSw) propDividerColorSw.style.background = propDividerColor.value;
        if (propDividerColorTxt) propDividerColorTxt.textContent = propDividerColor.value;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { dividerColor: propDividerColor.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
      propDividerColor.dispatchEvent(new Event('input'));
    }

    // Separador: grosor
    const propDividerThickness = document.getElementById('propDividerThickness');
    const propDividerThicknessVal = document.getElementById('propDividerThicknessVal');
    if (propDividerThickness) {
      propDividerThickness.addEventListener('input', () => {
        if (propDividerThicknessVal) propDividerThicknessVal.textContent = `${propDividerThickness.value}px`;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { dividerThickness: Number(propDividerThickness.value) } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }

    // Highlight: color de borde
    const propBorderColor = document.getElementById('propBorderColor');
    const propBorderColorSw = document.getElementById('propBorderColorSw');
    const propBorderColorTxt = document.getElementById('propBorderColorTxt');
    if (propBorderColor) {
      propBorderColor.addEventListener('input', () => {
        if (propBorderColorSw) propBorderColorSw.style.background = propBorderColor.value;
        if (propBorderColorTxt) propBorderColorTxt.textContent = propBorderColor.value;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { borderColor: propBorderColor.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
      propBorderColor.dispatchEvent(new Event('input'));
    }

    // Quote: color de acento
    const propQuoteColor = document.getElementById('propQuoteColor');
    const propQuoteColorSw = document.getElementById('propQuoteColorSw');
    const propQuoteColorTxt = document.getElementById('propQuoteColorTxt');
    if (propQuoteColor) {
      propQuoteColor.addEventListener('input', () => {
        if (propQuoteColorSw) propQuoteColorSw.style.background = propQuoteColor.value;
        if (propQuoteColorTxt) propQuoteColorTxt.textContent = propQuoteColor.value;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { quoteColor: propQuoteColor.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
      propQuoteColor.dispatchEvent(new Event('input'));
    }

    // Callout: ícono
    const propCalloutIcon = document.getElementById('propCalloutIcon');
    if (propCalloutIcon) {
      propCalloutIcon.addEventListener('input', () => {
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { calloutIcon: propCalloutIcon.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }

    // Callout: título
    const propCalloutTitle = document.getElementById('propCalloutTitle');
    if (propCalloutTitle) {
      propCalloutTitle.addEventListener('input', () => {
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { calloutTitle: propCalloutTitle.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }

    // Callout: color de borde
    const propCalloutColor = document.getElementById('propCalloutColor');
    const propCalloutColorSw = document.getElementById('propCalloutColorSw');
    const propCalloutColorTxt = document.getElementById('propCalloutColorTxt');
    if (propCalloutColor) {
      propCalloutColor.addEventListener('input', () => {
        if (propCalloutColorSw) propCalloutColorSw.style.background = propCalloutColor.value;
        if (propCalloutColorTxt) propCalloutColorTxt.textContent = propCalloutColor.value;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { borderColor: propCalloutColor.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
      propCalloutColor.dispatchEvent(new Event('input'));
    }

    // Number heading: número
    const propSectionNumber = document.getElementById('propSectionNumber');
    if (propSectionNumber) {
      propSectionNumber.addEventListener('input', () => {
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { sectionNumber: propSectionNumber.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }

    // Number heading: color de número
    const propNumberColor = document.getElementById('propNumberColor');
    const propNumberColorSw = document.getElementById('propNumberColorSw');
    const propNumberColorTxt = document.getElementById('propNumberColorTxt');
    if (propNumberColor) {
      propNumberColor.addEventListener('input', () => {
        if (propNumberColorSw) propNumberColorSw.style.background = propNumberColor.value;
        if (propNumberColorTxt) propNumberColorTxt.textContent = propNumberColor.value;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { numberColor: propNumberColor.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
      propNumberColor.dispatchEvent(new Event('input'));
    }

    // Template insertion
    document.querySelectorAll('.template-card').forEach((card) => {
      card.addEventListener('click', async () => {
        const templateId = card.dataset.template;
        if (!templateId) return;

        // Dynamically import templates module
        const { insertTemplate } = await import('/resources/js/builder/templates.js');
        
        const success = await insertTemplate(templateId);
        if (success) {
          // Switch to text tab to see the result
          const textTab = document.querySelector('[data-tab="text"]');
          if (textTab) textTab.click();
        }
      });
    });

    // ── Propiedades de formas decorativas ──
    const propShapeColor = document.getElementById('propShapeColor');
    const propShapeColorSw = document.getElementById('propShapeColorSw');
    const propShapeColorTxt = document.getElementById('propShapeColorTxt');
    if (propShapeColor) {
      propShapeColor.addEventListener('input', () => {
        if (propShapeColorSw) propShapeColorSw.style.background = propShapeColor.value;
        if (propShapeColorTxt) propShapeColorTxt.textContent = propShapeColor.value;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { bg: propShapeColor.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
      propShapeColor.dispatchEvent(new Event('input'));
    }

    const propShapeBorderColor = document.getElementById('propShapeBorderColor');
    const propShapeBorderColorSw = document.getElementById('propShapeBorderColorSw');
    const propShapeBorderColorTxt = document.getElementById('propShapeBorderColorTxt');
    if (propShapeBorderColor) {
      propShapeBorderColor.addEventListener('input', () => {
        if (propShapeBorderColorSw) propShapeBorderColorSw.style.background = propShapeBorderColor.value;
        if (propShapeBorderColorTxt) propShapeBorderColorTxt.textContent = propShapeBorderColor.value;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { borderColor: propShapeBorderColor.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
      propShapeBorderColor.dispatchEvent(new Event('input'));
    }

    const propShapeBorderWidth = document.getElementById('propShapeBorderWidth');
    const propShapeBorderWidthVal = document.getElementById('propShapeBorderWidthVal');
    if (propShapeBorderWidth) {
      propShapeBorderWidth.addEventListener('input', () => {
        if (propShapeBorderWidthVal) propShapeBorderWidthVal.textContent = `${propShapeBorderWidth.value}px`;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { borderWidth: Number(propShapeBorderWidth.value) } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }

    const propShapeRotation = document.getElementById('propShapeRotation');
    const propShapeRotationVal = document.getElementById('propShapeRotationVal');
    if (propShapeRotation) {
      propShapeRotation.addEventListener('input', () => {
        if (propShapeRotationVal) propShapeRotationVal.textContent = `${propShapeRotation.value}°`;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { rotation: Number(propShapeRotation.value) } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }

    // ── Propiedades de campos de formulario ──
    const propFieldLineColor = document.getElementById('propFieldLineColor');
    const propFieldLineColorSw = document.getElementById('propFieldLineColorSw');
    const propFieldLineColorTxt = document.getElementById('propFieldLineColorTxt');
    if (propFieldLineColor) {
      propFieldLineColor.addEventListener('input', () => {
        if (propFieldLineColorSw) propFieldLineColorSw.style.background = propFieldLineColor.value;
        if (propFieldLineColorTxt) propFieldLineColorTxt.textContent = propFieldLineColor.value;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { lineColor: propFieldLineColor.value } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
      propFieldLineColor.dispatchEvent(new Event('input'));
    }

    const propFieldLineWidth = document.getElementById('propFieldLineWidth');
    const propFieldLineWidthVal = document.getElementById('propFieldLineWidthVal');
    if (propFieldLineWidth) {
      propFieldLineWidth.addEventListener('input', () => {
        if (propFieldLineWidthVal) propFieldLineWidthVal.textContent = `${propFieldLineWidth.value}px`;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { lineWidth: Number(propFieldLineWidth.value) } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }

    const propFieldLineThickness = document.getElementById('propFieldLineThickness');
    const propFieldLineThicknessVal = document.getElementById('propFieldLineThicknessVal');
    if (propFieldLineThickness) {
      propFieldLineThickness.addEventListener('input', () => {
        if (propFieldLineThicknessVal) propFieldLineThicknessVal.textContent = `${propFieldLineThickness.value}px`;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;
        window.updateBlock && window.updateBlock(block.id, { props: { lineThickness: Number(propFieldLineThickness.value) } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }

    // ── Selector de estilo visual para preguntas ──
    const propVisualStyle = document.getElementById('propVisualStyle');
    if (propVisualStyle) {
      propVisualStyle.addEventListener('click', (e) => {
        const btn = e.target.closest('button');
        if (!btn) return;
        
        const style = btn.dataset.style;
        const block = window.getSelectedBlock ? window.getSelectedBlock() : null;
        if (!block) return;

        // Actualizar botones activos
        propVisualStyle.querySelectorAll('button').forEach(b => {
          b.classList.toggle('active', b === btn);
        });

        window.updateBlock && window.updateBlock(block.id, { props: { visualStyle: style } });
        window.rebuildBlock && window.rebuildBlock(block.id);
        window.builderAutosave && window.builderAutosave();
        window.builderPersistSelected && window.builderPersistSelected();
      });
    }
  });
</script>
@endsection
