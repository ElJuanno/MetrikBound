import { FONT_LIST, SIZE_LIST } from './config';
import { applyBoxStyle, contenidoPintaSuFondo } from './styles';
import { HANDLES } from './resize';
import { OPERATORS } from './conditions';
import { ETIQUETA_CORTA, resumenExamen, revisarExamen } from './examen';

// Ocho manijas por bloque. El data-handle lo lee main.js para saber que
// borde se esta arrastrando.
const RESIZE_HANDLES = HANDLES.map(
  (h) => `<div class="rz rz-${h}" data-handle="${h}"></div>`
).join('');
import {
  getBlockById,
  getBlocks,
  getSelectedBlock,
  getSelectedId,
  getState,
  setSelectedId,
  updateBlock
} from './store';

function qs(id) {
  return document.getElementById(id);
}

export const dom = {
  paper: null,
  canvasWrap: null,
  props: null,
  propHint: null,
  propText: null,
  propFont: null,
  propSize: null,
  propColor: null,
  propBg: null,
  propOptions: null,
  propRequired: null,
  propAlign: null,
  propAlpha: null,
  propAlphaVal: null,
  propOptColor: null,
  propOptionsWrap: null,
  propOptColorWrap: null,
};

export function cacheDom() {
  dom.paper = qs('paper');
  dom.canvasWrap = qs('canvasWrap');
  dom.props = qs('props');
  dom.propHint = qs('propHint');
  dom.propText = qs('propText');
  dom.propFont = qs('propFont');
  dom.propSize = qs('propSize');
  dom.propColor = qs('propColor');
  dom.propBg = qs('propBg');
  dom.propOptions = qs('propOptions');
  dom.propRequired = qs('propRequired');
  dom.propAlign = qs('propAlign');
  dom.propAlpha = qs('propAlpha');
  dom.propAlphaVal = qs('propAlphaVal');
  dom.propOptColor = qs('propOptColor');
  dom.propOptionsWrap = qs('propOptionsWrap');
  dom.propOptColorWrap = qs('propOptColorWrap');
}

export function fillFontsAndSizes() {
  if (dom.propFont) {
    dom.propFont.innerHTML = FONT_LIST
      .map((f) => `<option value="${f.k}">${f.n}</option>`)
      .join('');
  }

  if (dom.propSize) {
    dom.propSize.innerHTML = SIZE_LIST
      .map((s) => `<option value="${s}">${s}</option>`)
      .join('');
    dom.propSize.value = '14';
  }
}

function escapeHtml(str) {
  return String(str ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;');
}

/**
 * Marcas dibujadas, en el mismo trazo que el componente <x-icono>: caja de
 * 24, sin relleno, currentColor y 1.7 de grosor.
 *
 * Antes esto era un objeto con emoji. Un emoji lo dibuja el sistema
 * operativo: cambia de forma en cada maquina, trae su propio color pase lo
 * que pase con el del bloque, y su caja no se alinea con la linea de texto
 * que acompana. Una marca propia dice lo mismo, hereda el color y se ve igual
 * en todas partes.
 */
const TRAZOS = {
  informacion: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.4M12 7.6v.2"/>',
  hecho: '<circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
  atencion: '<path d="M12 4.6 21.2 19.4H2.8Z"/><path d="M12 10.2v3.6M12 16.6v.2"/>',
  alto: '<circle cx="12" cy="12" r="9"/><path d="m9.2 9.2 5.6 5.6M14.8 9.2l-5.6 5.6"/>',
  lapiz: '<path d="M4 20h4L18 10a2.1 2.1 0 0 0-3-3L5 17v3Z"/><path d="m13.5 6.5 3 3"/>',
};

function marca(nombre, tamano = 18) {
  const trazo = TRAZOS[nombre] || TRAZOS.informacion;

  return `<svg width="${tamano}" height="${tamano}" viewBox="0 0 24 24" fill="none"`
    + ` stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"`
    + ` aria-hidden="true" style="flex-shrink:0;display:block;">${trazo}</svg>`;
}

function rgbToHex(rgb) {
  if (!rgb || rgb === 'transparent') return '#ffffff';
  const m = rgb.match(/\d+/g);
  if (!m) return '#ffffff';

  const r = Number(m[0]).toString(16).padStart(2, '0');
  const g = Number(m[1]).toString(16).padStart(2, '0');
  const b = Number(m[2]).toString(16).padStart(2, '0');

  return `#${r}${g}${b}`;
}

function setColorChip(buttonId, swatchId, textId, hex) {
  const btn = qs(buttonId);
  const sw = qs(swatchId);
  const txt = qs(textId);

  if (btn) btn.style.borderColor = hex;
  if (sw) sw.style.background = hex;
  if (txt) txt.textContent = hex;
}

function getBlockText(block, fallback = '') {
  return block?.props?.html || fallback;
}

/*
 * Colores del documento en hexadecimal.
 *
 * Al dibujar se usan los tokens — var(--ink), var(--doc-acento) — porque asi
 * la hoja y la miniatura siguen a builder.css. Pero el inspector vuelca el
 * mismo valor en un <input type="color">, y ese control solo entiende hex.
 * Esta tabla es esa traduccion, y sus valores son exactamente los que .paper
 * declara en builder.css: si se separan, el control y el dibujo empiezan a
 * decir cosas distintas.
 */
const HEX_DOC = {
  tinta: '#141c1e',       // --ink
  tintaSuave: '#4d595c',  // el gris de lectura
  filo: '#d9e1e3',        // --line
  acento: '#d14628',      // --doc-acento
};

function getBlockTextColor(block) {
  return block?.props?.color || HEX_DOC.tinta;
}

function getOptionsColor(block) {
  return block?.props?.optColor || block?.props?.color || HEX_DOC.tintaSuave;
}

export function applyFont(el, key) {
  const f = FONT_LIST.find((x) => x.k === key) || FONT_LIST[0];
  el.style.fontFamily = f.css;
}

export function applyFontSize(el, block) {
  const n = Math.max(6, Math.min(120, Number(block.props.fontSize || 14)));
  el.style.fontSize = `${n}px`;

  if (block.kind === 'title') {
    const t = el.querySelector('.tTitle');
    if (t) t.style.fontSize = `${Math.round(n * 1.6)}px`;
  }

  if (block.kind === 'text') {
    const p = el.querySelector('.tText');
    if (p) p.style.fontSize = `${n}px`;
  }

  if (block.kind.startsWith('q_')) {
    const q = el.querySelector('.qLabel');
    if (q) q.style.fontSize = `${Math.round(n * 1.15)}px`;

    el.querySelectorAll('.opt').forEach((o) => {
      o.style.fontSize = `${n}px`;
    });

    const select = el.querySelector('.fakeSelect');
    if (select) select.style.fontSize = `${n}px`;
  }
}

export function applyAlpha(el, alpha) {
  const a = Math.max(0, Math.min(100, Number(alpha ?? 100)));
  el.style.opacity = (a / 100).toFixed(2);
}

function applyContentScale(el, block) {
  const content = el.querySelector('.blockContent');
  if (!content) return;

  const baseW = Number(block.props?.fitBaseW || block.w || el.offsetWidth || 1);
  const baseH = Number(block.props?.fitBaseH || block.h || el.offsetHeight || 1);
  const currentW = Number(block.w || el.offsetWidth || baseW);
  const currentH = Number(block.h || el.offsetHeight || baseH);

  const widthScale = baseW > 0 ? currentW / baseW : 1;
  const heightScale = block.h && baseH > 0 ? currentH / baseH : 1;
  const scale = Math.max(0.35, Math.min(1, widthScale, heightScale));

  content.style.transform = `scale(${scale})`;
  content.style.width = scale < 1 ? `${100 / scale}%` : '100%';
  content.style.height = scale < 1 && block.h ? `${100 / scale}%` : '';
}

export function applyOptionsColor(el, hex) {
  if (!hex) {
    el.style.removeProperty('--optColor');
    return;
  }

  el.style.setProperty('--optColor', hex);
}

export function toggleRequiredUI(el, block) {
  const tag = el.querySelector('[data-req]');
  if (!tag) return;
  tag.classList.toggle('show', !!block.props.required);
}

export function renderOptions(el, block) {
  const list = el.querySelector('.optlist');
  if (!list) return;

  const opts = Array.isArray(block.props.options) && block.props.options.length
    ? block.props.options
    : ['Opción 1', 'Opción 2', 'Opción 3'];

  const icon = block.kind === 'q_radio'
    ? '<span class="dotRadio"></span>'
    : '<span class="boxCheck"></span>';

  const color = getOptionsColor(block);

  list.innerHTML = opts.map((o) => `
    <div class="opt" style="color:${color}">
      ${icon}
      <span>${escapeHtml(o)}</span>
    </div>
  `).join('');

  applyOptionsColor(el, color);
}

export function renderSelect(el, block) {
  const select = el.querySelector('.fakeSelect');
  if (!select) return;

  const opts = Array.isArray(block.props.options) && block.props.options.length
    ? block.props.options
    : ['Opción 1', 'Opción 2', 'Opción 3'];

  const color = getOptionsColor(block);

  select.innerHTML = [
    '<option selected disabled>Selecciona una opción</option>',
    ...opts.map((o) => `<option>${escapeHtml(o)}</option>`)
  ].join('');

  select.style.color = color;
}

export function renderImage(el, dataUrl) {
  const box = el.querySelector('[data-imgbox]');
  if (!box) return;

  if (!dataUrl) {
    box.innerHTML = `<div class="imgHint">Click para elegir imagen</div>`;
    box.style.borderStyle = 'dashed';
    return;
  }

  box.innerHTML = `<img src="${dataUrl}" alt="Imagen" style="width:100%;height:100%;object-fit:contain;">`;
  box.style.borderStyle = 'solid';
}

function buildBlockInnerHtml(block) {
  const textColor = getBlockTextColor(block);

  if (block.kind === 'title') {
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="tTitle editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Título'))}</div>
    `;
  }

  if (block.kind === 'text') {
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="tText editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Escribe un texto aquí…'))}</div>
    `;
  }

  if (block.kind === 'divider') {
    const variant = block.props.dividerVariant || block.variant || 'simple';
    const color = block.props.dividerColor || 'var(--line)';
    const thickness = block.props.dividerThickness || 2;
    const label = block.props.html || '';

    if (variant === 'double') {
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div style="display:flex;flex-direction:column;gap:4px;padding:6px 0;">
          <div style="height:${thickness}px;border-radius:999px;background:${color};"></div>
          <div style="height:${Math.max(1,thickness-1)}px;border-radius:999px;background:${color};opacity:.5;"></div>
        </div>
      `;
    }

    if (variant === 'dashed') {
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div style="padding:6px 0;">
          <div style="height:${thickness}px;border-radius:999px;background:repeating-linear-gradient(90deg,${color} 0,${color} 10px,transparent 10px,transparent 18px);"></div>
        </div>
      `;
    }

    if (variant === 'gradient') {
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div style="padding:6px 0;">
          <div style="height:${thickness}px;border-radius:999px;background:linear-gradient(90deg,transparent,${color},transparent);"></div>
        </div>
      `;
    }

    if (variant === 'text') {
      const textColor = block.props.color || 'var(--muted)';
      const fontSize = block.props.fontSize || 13;
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div style="display:flex;align-items:center;gap:12px;padding:4px 0;">
          <div style="flex:1;height:${thickness}px;background:${color};border-radius:999px;"></div>
          <div class="editable" contenteditable="true" style="white-space:nowrap;font-size:${fontSize}px;font-weight:700;color:${textColor};letter-spacing:.04em;">${escapeHtml(label || 'Sección')}</div>
          <div style="flex:1;height:${thickness}px;background:${color};border-radius:999px;"></div>
        </div>
      `;
    }

    if (variant === 'dots') {
      const dotColor = block.props.dividerColor || 'var(--line-strong)';
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div style="display:flex;align-items:center;justify-content:center;gap:8px;padding:8px 0;">
          <div style="width:6px;height:6px;border-radius:50%;background:${dotColor};"></div>
          <div style="width:6px;height:6px;border-radius:50%;background:${dotColor};opacity:.6;"></div>
          <div style="width:6px;height:6px;border-radius:50%;background:${dotColor};opacity:.35;"></div>
        </div>
      `;
    }

    // simple (default)
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="padding:6px 0;">
        <div style="height:${thickness}px;border-radius:999px;background:${color};"></div>
      </div>
    `;
  }

  if (block.kind === 'highlight_box') {
    // El sistema tiene un solo acento y un verde de estado: no hay un ambar
    // ni un azul de "informacion". Los cuatro recuadros se distinguen por su
    // marca dibujada y por el peso del filete, no por cuatro tintes
    // inventados para la ocasion.
    const TONOS = {
      // El filete porta significado (distingue la variante), asi que necesita
      // 3:1 como minimo. --line-strong es color de borde decorativo y sobre
      // --soft-2 da 1.44:1: el recuadro mas comun se quedaba sin marca visible.
      // --muted da 4.96:1 sobre ese fondo y 5.59 sobre el papel.
      info: { marca: 'informacion', borde: 'var(--muted)', fondo: 'var(--soft-2)', tinta: 'var(--ink)' },
      success: { marca: 'hecho', borde: 'var(--doc-ok)', fondo: 'var(--doc-ok-suave)', tinta: 'var(--doc-ok-tinta)' },
      warning: { marca: 'atencion', borde: 'var(--doc-acento)', fondo: 'var(--doc-acento-suave)', tinta: 'var(--doc-acento-tinta)' },
      danger: { marca: 'alto', borde: 'var(--doc-acento)', fondo: 'var(--doc-acento-suave)', tinta: 'var(--doc-acento-tinta)' },
    };

    const tono = TONOS[block.props.boxVariant] || TONOS.info;
    const borderColor = block.props.borderColor || tono.borde;
    const textColor = block.props.color || tono.tinta;
    const bgColor = block.props.bg || tono.fondo;
    const fontSize = block.props.fontSize || 14;

    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="border-left:4px solid ${borderColor};border-radius:0 var(--r-caja) var(--r-caja) 0;background:${bgColor};padding:14px 16px;display:flex;gap:12px;align-items:flex-start;">
        <span style="color:${borderColor};margin-top:1px;">${marca(tono.marca)}</span>
        <div class="editable" contenteditable="true" style="font-size:${fontSize}px;color:${textColor};line-height:1.6;font-weight:500;flex:1;">${escapeHtml(getBlockText(block, 'Texto destacado aquí'))}</div>
      </div>
    `;
  }

  if (block.kind === 'quote') {
    const quoteColor = block.props.quoteColor || 'var(--doc-acento)';
    const textColor = block.props.color || 'var(--ink)';
    const fontSize = block.props.fontSize || 16;
    const fontFamily = (FONT_LIST.find(f => f.k === (block.props.font || 'merriweather'))?.css) || 'Merriweather, serif';

    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="border-left:4px solid ${quoteColor};padding:12px 20px;position:relative;">
        <div style="position:absolute;top:-4px;left:14px;font-size:48px;line-height:1;color:${quoteColor};opacity:.25;font-family:Georgia,serif;pointer-events:none;">"</div>
        <div class="editable" contenteditable="true" style="font-size:${fontSize}px;color:${textColor};line-height:1.7;font-style:italic;font-family:${fontFamily};position:relative;z-index:1;">${escapeHtml(getBlockText(block, 'Escribe aquí tu cita o texto destacado.'))}</div>
      </div>
    `;
  }

  if (block.kind === 'badge') {
    const badgeVariant = block.props.badgeVariant || 'pill';
    const textColor = block.props.color || 'var(--doc-acento-tinta)';
    const bgColor = block.props.bg || 'var(--doc-acento-suave)';
    const borderColor = block.props.borderColor || 'rgba(209,70,40,.30)';
    const fontSize = block.props.fontSize || 13;

    const borderRadius = badgeVariant === 'solid' ? 'var(--r-caja)' : '999px';
    const border = badgeVariant === 'solid' ? 'none' : `1.5px solid ${borderColor}`;

    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="display:inline-flex;align-items:center;justify-content:center;">
        <div class="editable" contenteditable="true" style="display:inline-block;padding:6px 18px;border-radius:${borderRadius};border:${border};background:${bgColor};color:${textColor};font-size:${fontSize}px;font-weight:800;letter-spacing:.04em;white-space:nowrap;">${escapeHtml(getBlockText(block, 'Etiqueta'))}</div>
      </div>
    `;
  }

  if (block.kind === 'callout') {
    const title = block.props.calloutTitle || 'Nota';
    const borderColor = block.props.borderColor || 'var(--doc-acento)';
    const bgColor = block.props.bg || 'var(--soft)';
    const textColor = block.props.color || 'var(--ink)';
    const fontSize = block.props.fontSize || 14;

    // La marca del autor se escapa: es texto que el escribe. Solo cuando no
    // puso ninguna se dibuja la nuestra, un lapiz de corrector.
    const icono = block.props.calloutIcon
      ? `<span style="font-size:16px;line-height:1;">${escapeHtml(block.props.calloutIcon)}</span>`
      : marca('lapiz', 16);

    // color-mix y no el sufijo hexadecimal de alfa: borderColor puede ser un
    // var(--…), y "var(--doc-acento)20" no es un color.
    const filete = `color-mix(in oklab, ${borderColor} 22%, transparent)`;
    const fondoTitulo = `color-mix(in oklab, ${borderColor} 10%, transparent)`;

    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="border:1.5px solid ${borderColor};border-radius:var(--r-flota);background:${bgColor};overflow:hidden;">
        <div style="display:flex;align-items:center;gap:8px;padding:10px 14px;border-bottom:1px solid ${filete};background:${fondoTitulo};color:${borderColor};">
          ${icono}
          <span style="font-size:13px;font-weight:700;color:${borderColor};">${escapeHtml(title)}</span>
        </div>
        <div class="editable" contenteditable="true" style="padding:12px 14px;font-size:${fontSize}px;color:${textColor};line-height:1.65;">${escapeHtml(getBlockText(block, 'Escribe aquí el contenido del recuadro.'))}</div>
      </div>
    `;
  }

  if (block.kind === 'number_heading') {
    const num = block.props.sectionNumber || '01';
    const numColor = block.props.numberColor || 'var(--doc-acento)';
    const textColor = block.props.color || 'var(--ink)';
    const fontSize = block.props.fontSize || 18;

    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="display:flex;align-items:center;gap:16px;">
        <div style="font-size:42px;font-weight:900;line-height:1;color:${numColor};opacity:.25;letter-spacing:-2px;flex-shrink:0;font-variant-numeric:tabular-nums;">${escapeHtml(num)}</div>
        <div class="editable" contenteditable="true" style="font-size:${fontSize}px;font-weight:800;color:${textColor};line-height:1.25;flex:1;">${escapeHtml(getBlockText(block, 'Título de sección'))}</div>
      </div>
    `;
  }

  if (block.kind === 'q_radio') {
    const visualStyle = block.props.visualStyle || 'modern';
    
    if (visualStyle === 'document') {
      const opts = Array.isArray(block.props.options) && block.props.options.length
        ? block.props.options
        : ['Opción 1', 'Opción 2', 'Opción 3'];
      const optColor = getOptionsColor(block);
      
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div class="qLabel editable" contenteditable="true" style="color:${textColor};font-weight:600;">${escapeHtml(getBlockText(block, '¿Cuál opción describe mejor tu caso?'))}</div>
        <div class="reqTag" data-req>Requerida</div>
        <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
          ${opts.map((o) => `
            <div style="display:flex;align-items:center;gap:10px;">
              <span style="width:12px;height:12px;border-radius:50%;border:2px solid ${optColor};flex-shrink:0;"></span>
              <span style="font-size:14px;color:${optColor};">${escapeHtml(o)}</span>
            </div>
          `).join('')}
        </div>
      `;
    }
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, '¿Cuál opción describe mejor tu caso?'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div class="optlist"></div>
    `;
  }

  if (block.kind === 'q_check') {
    const visualStyle = block.props.visualStyle || 'modern';
    
    if (visualStyle === 'document') {
      const opts = Array.isArray(block.props.options) && block.props.options.length
        ? block.props.options
        : ['Opción 1', 'Opción 2', 'Opción 3'];
      const optColor = getOptionsColor(block);
      
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div class="qLabel editable" contenteditable="true" style="color:${textColor};font-weight:600;">${escapeHtml(getBlockText(block, 'Selecciona todas las que apliquen'))}</div>
        <div class="reqTag" data-req>Requerida</div>
        <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
          ${opts.map((o) => `
            <div style="display:flex;align-items:center;gap:10px;">
              <span style="width:12px;height:12px;border-radius:3px;border:2px solid ${optColor};flex-shrink:0;"></span>
              <span style="font-size:14px;color:${optColor};">${escapeHtml(o)}</span>
            </div>
          `).join('')}
        </div>
      `;
    }
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Selecciona todas las que apliquen'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div class="optlist"></div>
    `;
  }

  if (block.kind === 'q_select') {
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Elige una opción de la lista'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <select class="fakeSelect"></select>
    `;
  }

  if (block.kind === 'q_scale') {
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Escala 1–5'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div class="scale">${[1, 2, 3, 4, 5].map((n) => `<span>${n}</span>`).join('')}</div>
    `;
  }

  if (block.kind === 'q_date') {
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Fecha'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div class="dateRow">
        <div class="dateBox">Día</div>
        <div class="dateBox">Mes</div>
        <div class="dateBox">Año</div>
      </div>
    `;
  }

  if (block.kind === 'q_yesno') {
    const visualStyle = block.props.visualStyle || 'modern';
    
    if (visualStyle === 'document') {
      const optColor = getOptionsColor(block);
      
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div class="qLabel editable" contenteditable="true" style="color:${textColor};font-weight:600;">${escapeHtml(getBlockText(block, '¿Estás de acuerdo?'))}</div>
        <div class="reqTag" data-req>Requerida</div>
        <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
          <div style="display:flex;align-items:center;gap:10px;">
            <span style="width:12px;height:12px;border-radius:50%;border:2px solid ${optColor};flex-shrink:0;"></span>
            <span style="font-size:14px;color:${optColor};">Sí</span>
          </div>
          <div style="display:flex;align-items:center;gap:10px;">
            <span style="width:12px;height:12px;border-radius:50%;border:2px solid ${optColor};flex-shrink:0;"></span>
            <span style="font-size:14px;color:${optColor};">No</span>
          </div>
        </div>
      `;
    }
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, '¿Estás de acuerdo?'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div style="display:flex;gap:10px;margin-top:10px;">
        <div style="flex:1;height:38px;border-radius:12px;border:2px solid var(--line);display:grid;place-items:center;font-size:13px;font-weight:800;color:var(--ink);background:linear-gradient(135deg,rgba(34,197,94,.08),rgba(34,197,94,.04));">Sí</div>
        <div style="flex:1;height:38px;border-radius:12px;border:2px solid var(--line);display:grid;place-items:center;font-size:13px;font-weight:800;color:var(--ink);background:linear-gradient(135deg,rgba(239,68,68,.08),rgba(239,68,68,.04));">No</div>
      </div>
    `;
  }

  if (block.kind === 'q_text') {
    const visualStyle = block.props.visualStyle || 'modern';
    
    if (visualStyle === 'document') {
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div class="qLabel editable" contenteditable="true" style="color:${textColor};font-weight:600;">${escapeHtml(getBlockText(block, 'Pregunta'))}</div>
        <div class="reqTag" data-req>Requerida</div>
        <div style="margin-top:8px;border-bottom:1px solid ${textColor};padding-bottom:20px;"></div>
      `;
    }
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Pregunta'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div class="fakeInput"></div>
    `;
  }

  if (block.kind === 'q_stars') {
    const stars = block.props.stars || 5;
    // El dorado se queda literal a proposito: es el mismo valor que pinta
    // surveys/public/show.blade.php, y el editor tiene que ensenar lo que se
    // va a publicar. Se mueve cuando se mueva alli.
    const starSvg = '<svg style="width:24px;height:24px;fill:#fbbf24;" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>';
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Califica tu experiencia'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div style="display:flex;gap:6px;margin-top:10px;justify-content:center;">
        ${starSvg.repeat(stars)}
      </div>
    `;
  }

  if (block.kind === 'q_numeric') {
    const min = block.props.min || 1;
    const max = block.props.max || 10;
    const range = max - min + 1;
    
    if (range <= 15) {
      const buttons = [];
      for (let i = min; i <= max; i++) {
        buttons.push(`<span>${i}</span>`);
      }
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Del 1 al 10, ¿cómo lo evaluarías?'))}</div>
        <div class="reqTag" data-req>Requerida</div>
        <div class="scale">${buttons.join('')}</div>
      `;
    } else {
      return `
        <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
        <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Del 1 al 10, ¿cómo lo evaluarías?'))}</div>
        <div class="reqTag" data-req>Requerida</div>
        <div style="margin-top:10px;">
          <input type="range" min="${min}" max="${max}" value="${min}" style="width:100%;accent-color:var(--doc-acento);">
          <div style="display:flex;justify-content:space-between;margin-top:6px;font-size:12px;color:var(--muted);">
            <span>${min}</span>
            <span>${max}</span>
          </div>
        </div>
      `;
    }
  }

  if (block.kind === 'img') {
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="imgBox" data-imgbox>
        <div class="imgHint">Click para elegir imagen</div>
      </div>
    `;
  }

  // Decorative shapes
  if (block.kind === 'shape_rect') {
    const bgColor = block.props.bg || 'var(--doc-acento)';
    const borderColor = block.props.borderColor || 'var(--doc-acento)';
    const borderWidth = block.props.borderWidth || 0;
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="width:100%;height:100%;background:${bgColor};border:${borderWidth}px solid ${borderColor};border-radius:8px;"></div>
    `;
  }

  if (block.kind === 'shape_triangle') {
    const bgColor = block.props.bg || 'var(--doc-acento)';
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="width:100%;height:100%;position:relative;">
        <svg viewBox="0 0 100 100" style="width:100%;height:100%;" preserveAspectRatio="none">
          <polygon points="50,10 90,90 10,90" fill="${bgColor}" />
        </svg>
      </div>
    `;
  }

  if (block.kind === 'shape_diagonal') {
    const bgColor = block.props.bg || 'var(--doc-acento)';
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="width:100%;height:100%;position:relative;overflow:hidden;">
        <svg viewBox="0 0 100 100" style="width:100%;height:100%;" preserveAspectRatio="none">
          <polygon points="0,0 100,0 100,100" fill="${bgColor}" />
        </svg>
      </div>
    `;
  }

  if (block.kind === 'header_band') {
    const bgColor = block.props.bg || 'var(--doc-acento)';
    const textColor = block.props.color || 'var(--papel)';
    const fontSize = block.props.fontSize || 18;
    const text = getBlockText(block, 'FORMATO DE ENCUESTA');
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="width:100%;height:100%;background:${bgColor};display:flex;align-items:center;justify-content:center;padding:20px;">
        <div class="editable" contenteditable="true" style="font-size:${fontSize}px;font-weight:900;color:${textColor};text-align:center;letter-spacing:0.5px;">${escapeHtml(text)}</div>
      </div>
    `;
  }

  if (block.kind === 'footer_band') {
    const bgColor = block.props.bg || 'var(--doc-acento)';
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="width:100%;height:100%;background:${bgColor};border-radius:0 0 8px 8px;"></div>
    `;
  }

  // Form fields
  if (block.kind === 'field_line') {
    const label = getBlockText(block, 'Campo:');
    const lineColor = block.props.lineColor || 'var(--ink)';
    const lineWidth = block.props.lineWidth || 200;
    const lineThickness = block.props.lineThickness || 1;
    const fontSize = block.props.fontSize || 14;
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="display:flex;align-items:center;gap:8px;">
        <div class="editable" contenteditable="true" style="font-size:${fontSize}px;font-weight:600;color:${textColor};white-space:nowrap;">${escapeHtml(label)}</div>
        <div style="width:${lineWidth}px;height:${lineThickness}px;background:${lineColor};flex-shrink:0;"></div>
      </div>
    `;
  }

  if (block.kind === 'field_signature') {
    const label = getBlockText(block, 'Firma:');
    const lineColor = block.props.lineColor || 'var(--ink)';
    const lineThickness = block.props.lineThickness || 1;
    const fontSize = block.props.fontSize || 14;
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="display:flex;flex-direction:column;gap:8px;">
        <div class="editable" contenteditable="true" style="font-size:${fontSize}px;font-weight:600;color:${textColor};">${escapeHtml(label)}</div>
        <div style="width:100%;height:${lineThickness}px;background:${lineColor};margin-top:auto;"></div>
      </div>
    `;
  }

  if (block.kind === 'field_date_line') {
    const label = getBlockText(block, 'Fecha:');
    const lineColor = block.props.lineColor || 'var(--ink)';
    const lineWidth = block.props.lineWidth || 150;
    const lineThickness = block.props.lineThickness || 1;
    const fontSize = block.props.fontSize || 14;
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div style="display:flex;align-items:center;gap:8px;">
        <div class="editable" contenteditable="true" style="font-size:${fontSize}px;font-weight:600;color:${textColor};white-space:nowrap;">${escapeHtml(label)}</div>
        <div style="width:${lineWidth}px;height:${lineThickness}px;background:${lineColor};flex-shrink:0;"></div>
      </div>
    `;
  }

  if (block.kind === 'document_note') {
    const fontSize = block.props.fontSize || 12;
    const noteColor = block.props.color || 'var(--muted)';
    
    return `
      <div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>
      <div class="editable" contenteditable="true" style="font-size:${fontSize}px;color:${noteColor};line-height:1.6;font-style:italic;">${escapeHtml(getBlockText(block, 'Nota del documento'))}</div>
    `;
  }

  const handle = '<div class="blockTopRow"><div class="handleDot" title="Arrastra"></div></div>';
  const fs = Number(block.props.fontSize) || 14;

  if (block.kind === 'q_textarea' || block.kind === 'q_email' || block.kind === 'q_phone') {
    const placeholder = {
      q_textarea: 'Escribe tu respuesta',
      q_email: 'nombre@correo.com',
      q_phone: '+54 11 1234 5678',
    }[block.kind];

    const label = {
      q_textarea: 'Cuéntanos con tus palabras',
      q_email: 'Correo electrónico',
      q_phone: 'Teléfono',
    }[block.kind];

    const height = block.kind === 'q_textarea' ? `${Math.max(2, Number(block.props.rows) || 4) * 22}px` : '38px';

    return `
      ${handle}
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, label))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div style="margin-top:8px;border:1px solid var(--line-strong);border-radius:8px;background:#fff;
                  height:${height};padding:9px 12px;font-size:${fs}px;color:color-mix(in oklab, var(--muted) 68%, transparent);">
        ${escapeHtml(block.props.placeholder || placeholder)}
      </div>
    `;
  }

  if (block.kind === 'q_file') {
    return `
      ${handle}
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Adjunta un archivo'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div style="margin-top:8px;border:1.5px dashed var(--line-strong);border-radius:8px;
                  padding:18px;text-align:center;background:var(--soft);">
        <div style="font-size:${fs}px;font-weight:600;color:var(--ink);">Elegir archivo</div>
        <div style="margin-top:3px;font-size:11.5px;color:var(--muted);">${escapeHtml(block.props.hint || 'PDF, imagen o documento')}</div>
      </div>
    `;
  }

  if (block.kind === 'q_nps') {
    const cells = Array.from({ length: 11 }, (_, i) => `
      <div style="flex:1;min-width:0;height:32px;display:grid;place-items:center;border:1px solid var(--line-strong);
                  border-radius:6px;font-size:12px;font-weight:600;color:${getOptionsColor(block)};">${i}</div>
    `).join('');

    return `
      ${handle}
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, '¿Qué tan probable es que nos recomiendes?'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div style="margin-top:10px;display:flex;gap:4px;">${cells}</div>
      <div style="display:flex;justify-content:space-between;margin-top:6px;font-size:11px;color:var(--muted);">
        <span>${escapeHtml(block.props.labelLow || 'Nada probable')}</span>
        <span>${escapeHtml(block.props.labelHigh || 'Muy probable')}</span>
      </div>
    `;
  }

  if (block.kind === 'q_matrix') {
    const cols = Array.isArray(block.props.options) && block.props.options.length
      ? block.props.options : ['Malo', 'Bueno'];
    const rows = Array.isArray(block.props.rows) && block.props.rows.length
      ? block.props.rows : ['Fila 1'];
    const optColor = getOptionsColor(block);

    const head = cols.map((c) => `
      <th style="padding:6px 4px;font-size:11px;font-weight:600;color:var(--muted);text-align:center;">${escapeHtml(c)}</th>
    `).join('');

    const body = rows.map((r) => `
      <tr>
        <td style="padding:7px 8px 7px 0;font-size:${fs}px;color:${optColor};">${escapeHtml(r)}</td>
        ${cols.map(() => `
          <td style="text-align:center;padding:7px 4px;">
            <span style="display:inline-block;width:13px;height:13px;border-radius:50%;border:2px solid ${optColor};"></span>
          </td>
        `).join('')}
      </tr>
    `).join('');

    return `
      ${handle}
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Valora cada aspecto'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <table style="width:100%;border-collapse:collapse;margin-top:8px;">
        <thead><tr><th></th>${head}</tr></thead>
        <tbody>${body}</tbody>
      </table>
    `;
  }

  if (block.kind === 'q_ranking') {
    const opts = Array.isArray(block.props.options) && block.props.options.length
      ? block.props.options : ['Opción 1', 'Opción 2'];
    const optColor = getOptionsColor(block);

    return `
      ${handle}
      <div class="qLabel editable" contenteditable="true" style="color:${textColor}">${escapeHtml(getBlockText(block, 'Ordena según tu prioridad'))}</div>
      <div class="reqTag" data-req>Requerida</div>
      <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
        ${opts.map((o, i) => `
          <div style="display:flex;align-items:center;gap:10px;border:1px solid var(--line);border-radius:8px;padding:7px 10px;background:#fff;">
            <span style="width:20px;height:20px;border-radius:5px;background:var(--soft-2);display:grid;place-items:center;
                         font-size:11px;font-weight:600;color:var(--muted);flex-shrink:0;">${i + 1}</span>
            <span style="font-size:${fs}px;color:${optColor};flex:1;">${escapeHtml(o)}</span>
            <span style="color:var(--line-strong);font-size:14px;letter-spacing:1px;">⣿</span>
          </div>
        `).join('')}
      </div>
    `;
  }

  if (block.kind === 'list') {
    const items = Array.isArray(block.props.options) && block.props.options.length
      ? block.props.options : ['Primer punto'];
    const numbered = (block.props.listVariant || block.variant) === 'number';
    const marker = block.props.markerColor || 'var(--doc-acento)';

    return `
      ${handle}
      <div style="display:flex;flex-direction:column;gap:7px;">
        ${items.map((it, i) => `
          <div style="display:flex;align-items:flex-start;gap:10px;">
            ${numbered
              ? `<span style="font-size:${fs}px;font-weight:600;color:${marker};min-width:18px;">${i + 1}.</span>`
              : `<span style="width:6px;height:6px;border-radius:50%;background:${marker};margin-top:${Math.round(fs * 0.45)}px;flex-shrink:0;"></span>`}
            <span style="font-size:${fs}px;color:${textColor};line-height:1.55;">${escapeHtml(it)}</span>
          </div>
        `).join('')}
      </div>
    `;
  }

  if (block.kind === 'table') {
    const cols = Array.isArray(block.props.options) && block.props.options.length
      ? block.props.options : ['Columna'];
    const rows = Array.isArray(block.props.rows) ? block.props.rows : [];

    return `
      ${handle}
      <table style="width:100%;border-collapse:collapse;font-size:${fs}px;color:${textColor};">
        <thead>
          <tr>${cols.map((c) => `
            <th style="text-align:left;padding:7px 10px;border:1px solid var(--line-strong);background:var(--soft);
                       font-weight:600;font-size:${fs}px;">${escapeHtml(c)}</th>`).join('')}</tr>
        </thead>
        <tbody>
          ${rows.map((r) => `
            <tr>${cols.map((_, i) => `
              <td style="padding:7px 10px;border:1px solid var(--line-strong);">${escapeHtml((r || [])[i] ?? '')}</td>`).join('')}</tr>
          `).join('')}
        </tbody>
      </table>
    `;
  }

  if (block.kind === 'kpi') {
    return `
      ${handle}
      <div style="font-size:${Math.round(fs * 2.6)}px;font-weight:600;line-height:1.05;color:${block.props.kpiColor || 'var(--ink)'};">
        ${escapeHtml(block.props.kpiValue || '0')}
      </div>
      <div class="editable" contenteditable="true" style="margin-top:4px;font-size:${fs}px;color:${block.props.color || 'var(--muted)'};">
        ${escapeHtml(getBlockText(block, 'Indicador'))}
      </div>
    `;
  }

  if (block.kind === 'spacer') {
    return `
      ${handle}
      <div style="height:100%;min-height:24px;border:1px dashed var(--line-strong);border-radius:6px;
                  display:grid;place-items:center;font-size:11px;color:var(--muted);">Espacio</div>
    `;
  }

  return `
    ${handle}
    <div class="tText editable" contenteditable="true">Bloque</div>
  `;
}

/* ------------------------------------------------------------------ *
 * Marca de puntos sobre el bloque
 *
 * Revisar un examen de 30 preguntas obligaba a abrir el inspector 30 veces
 * para ver cuanto valia cada una y si le faltaba la clave. Dibujado en la
 * esquina del bloque, se mira la hoja y ya esta.
 *
 * Es cromo del editor: no viaja en builder_state ni se publica, y en "Vista
 * Final" desaparece con el resto de las ayudas.
 * ------------------------------------------------------------------ */

const ESTILO_MARCA_PUNTOS = [
  'position:absolute',
  'top:-10px',
  'right:8px',
  'z-index:5',
  'display:inline-flex',
  'align-items:center',
  'gap:7px',
  'height:19px',
  'padding:0 7px',
  'border-radius:var(--r-micro)',
  'background:var(--soft)',
  'box-shadow:inset 0 0 0 1px var(--line)',
  "font-family:'IBM Plex Mono',ui-monospace,monospace",
  'font-size:10px',
  'font-weight:500',
  'line-height:1',
  'letter-spacing:.02em',
  'color:var(--muted)',
  'white-space:nowrap',
  // No se puede agarrar: el bloque de debajo tiene que seguir arrastrandose
  'pointer-events:none',
].join(';');

/** Puntos de la pregunta, y si le falta la clave, dicho en bermellon. */
function marcarPuntos(el, block) {
  const existente = el.querySelector('[data-marca-puntos]');
  const props = block.props || {};
  const puntos = Number(props.points || 0);
  const limpio = dom.paper?.classList.contains('clean-mode');

  if (!String(block.kind || '').startsWith('q_') || !(puntos > 0) || limpio) {
    existente?.remove();

    return;
  }

  const clave = props.correct;
  const sinClave = clave === undefined || clave === null || clave === ''
    || (Array.isArray(clave) && clave.length === 0);

  // El texto libre sin clave no es un fallo: lo corrige una persona despues.
  const falta = sinClave && !['q_text', 'q_textarea'].includes(block.kind);

  const marca = existente || document.createElement('div');

  if (!existente) {
    marca.dataset.marcaPuntos = 'si';
    marca.setAttribute('aria-hidden', 'true');
    marca.style.cssText = ESTILO_MARCA_PUNTOS;
    el.appendChild(marca);
  }

  marca.innerHTML = `<span>${cifraPuntos(puntos)} pts</span>`
    + (falta ? '<span style="color:var(--doc-acento-tinta);">sin clave</span>' : '');
}

export function renderBlockElement(block) {
  const el = document.createElement('div');
  el.className = 'block';
  el.dataset.id = block.id;
  el.dataset.kind = block.kind;

  el.style.left = `${block.x}px`;
  el.style.top = `${block.y}px`;
  el.style.width = `${block.w}px`;

  const fixedHeightKinds = ['shape_rect', 'shape_triangle', 'shape_diagonal', 'header_band', 'footer_band', 'field_signature'];
  
  if (fixedHeightKinds.includes(block.kind)) {
    // En una forma o una banda el alto es la geometria, no una caja alrededor
    el.style.height = `${block.h || 200}px`;
    el.style.minHeight = '';
  } else {
    // Minimo, no fijo. Con alto fijo el contenido que no entraba seguia
    // pintandose fuera de la caja y quedaba encima del bloque de abajo: una
    // pregunta de 120px con cuatro opciones necesita 284 y se comia a la
    // siguiente. El alto declarado sigue mandando el tamano minimo.
    el.style.height = 'auto';
    el.style.minHeight = block.h ? `${block.h}px` : '';
  }

  el.style.zIndex = String(block.z || 1);
  el.style.textAlign = block.props.align || 'left';
  applyBoxStyle(el, block.props, block.kind);

  if (block.kind === 'divider') {
    el.style.minWidth = '280px';
    el.style.paddingBottom = '14px';
  }

  // Agregar handle de rotación solo a formas decorativas
  const shapeKinds = ['shape_rect', 'shape_triangle', 'shape_diagonal', 'header_band', 'footer_band'];
  
  if (shapeKinds.includes(block.kind)) {
    // Para formas, envolver el contenido en un wrapper rotado y agregar handle fuera
    const rotation = block.props?.rotation || 0;
    
    el.innerHTML = `
      <div class="shapeContent" style="width:100%;height:100%;transform:rotate(${rotation}deg);transform-origin:center center;">
        ${buildBlockInnerHtml(block)}
      </div>
      ${RESIZE_HANDLES}
      <div class="rotateHandle" title="Rotar"></div>
    `;
  } else {
    el.innerHTML = `
      <div class="blockContent">
        ${buildBlockInnerHtml(block)}
      </div>
      ${RESIZE_HANDLES}
    `;
  }

  if (block.locked) {
    el.classList.add('locked');
  }

  // Aplicar modo de vista guardado
  const savedMode = localStorage.getItem('builderViewMode') || 'block';
  if (savedMode === 'clean') {
    el.classList.add('clean-view');
  }

  if (block.props.color) {
    el.style.color = block.props.color;
  }

  // El fondo lo pinta el contenido en badge y recuadro: pintarlo tambien en
  // la caja deja un rectangulo opaco alrededor de la pastilla.
  if (block.props.bg && !contenidoPintaSuFondo(block.kind)) {
    el.style.background = block.props.bg;
  }

  applyFont(el, block.props.font || 'system');
  applyFontSize(el, block);
  applyAlpha(el, block.props.alpha ?? 100);
  applyContentScale(el, block);
  toggleRequiredUI(el, block);

  if (block.kind === 'q_radio' || block.kind === 'q_check') {
    renderOptions(el, block);
  }

  if (block.kind === 'q_select') {
    renderSelect(el, block);
  }

  if (block.kind === 'img') {
    renderImage(el, block.props.img);
  }

  marcarPuntos(el, block);

  return el;
}

/* ------------------------------------------------------------------ *
 * El examen: chip de la barra, panel de ajustes y revision previa
 *
 * El recuento y los avisos salen de examen.js, gemelo de
 * App\Support\QuizChecklist: lo que se lee aqui es lo que va a calificar el
 * servidor, no una segunda cuenta con otro criterio.
 * ------------------------------------------------------------------ */

/**
 * Ajustes vivos del examen.
 *
 * Arrancan de window.__EXAMEN_AJUSTES__ (que los saca de QuizGrader, no de
 * settings_json en crudo) y se quedan en memoria: el panel guarda por fetch y
 * la pagina no se recarga, asi que este objeto es lo unico que sabe el estado
 * actual mientras dura la sesion de edicion.
 */
const ajustesExamen = {
  passMark: 60,
  showScore: true,
  showAnswers: false,
  singleAttempt: false,
  enabled: null,
};

let ajustesLeidos = false;

function leerAjustesExamen() {
  if (ajustesLeidos) return ajustesExamen;

  ajustesLeidos = true;
  Object.assign(ajustesExamen, window.__EXAMEN_AJUSTES__ || {});

  return ajustesExamen;
}

/**
 * Los settings con la forma que espera examen.js: {quiz:{enabled}}.
 *
 * enabled null significa que nadie lo declaro, y entonces manda lo que digan
 * las preguntas — la misma regla que QuizGrader::isQuiz().
 */
function settingsExamen() {
  return { quiz: { enabled: leerAjustesExamen().enabled } };
}

/** 5 y no 5.0: los puntos se leen como los escribio el autor. */
function cifraPuntos(n) {
  return Number.isInteger(n) ? String(n) : String(Math.round(n * 100) / 100);
}

/**
 * Los avisos, resumidos en las tres palabras que caben en el chip.
 *
 * Cuando todos son del mismo tipo se nombra ("1 sin clave"); mezclados, se
 * cuentan. Nombrar solo el primero de una mezcla diria que el resto es de esa
 * clase, que es peor que no decir nada.
 */
function resumenDeAvisos(avisos) {
  if (!avisos.length) return '';

  const codigos = new Set(avisos.map((a) => a.codigo));

  if (codigos.size === 1) {
    return ` · ${avisos.length} ${ETIQUETA_CORTA[avisos[0].codigo] || 'con avisos'}`;
  }

  return ` · ${avisos.length} avisos`;
}

/** Refresca el chip de la barra y, si esta abierto, el panel. */
function actualizarChipExamen() {
  const chip = document.getElementById('examenChip');
  const texto = document.getElementById('examenTexto');
  const avisosChip = document.getElementById('examenAvisosChip');
  if (!chip || !texto) return;

  const bloques = getBlocks();
  const settings = settingsExamen();
  const resumen = resumenExamen(bloques, settings);

  // La misma pregunta que responde el servidor: "¿esto es un examen?". Asi se
  // enciende tambien cuando esta declarado y todavia vacio — que es justo el
  // estado que hay que avisar — y se apaga si el autor lo apago a mano, aunque
  // queden puntos escritos.
  chip.hidden = !resumen.esExamen;

  if (chip.hidden) {
    if (!document.getElementById('examenPanel')?.hidden) cerrarPanelExamen();

    return;
  }

  texto.textContent = resumen.preguntas === 0
    ? 'Examen · sin preguntas puntuadas'
    : `Examen · ${resumen.preguntas} ${resumen.preguntas === 1 ? 'pregunta' : 'preguntas'} · ${cifraPuntos(resumen.puntos)} pts`;

  if (avisosChip) {
    // Con 0 preguntas el texto base ya lo dice; repetirlo sobra.
    avisosChip.textContent = resumen.preguntas === 0
      ? ''
      : resumenDeAvisos(revisarExamen(bloques, settings));
  }

  if (!document.getElementById('examenPanel')?.hidden) actualizarPanelExamen();
}

/** Avisos de la revision, con un enlace a la pregunta que los provoca. */
let avisosPintados = [];

function pintarAvisosExamen() {
  const cont = document.getElementById('examenAvisos');
  if (!cont) return;

  avisosPintados = revisarExamen(getBlocks(), settingsExamen());

  if (!avisosPintados.length) {
    cont.innerHTML = '<p class="fieldHint" style="margin:0;">Sin avisos: el examen se puede repartir.</p>';

    return;
  }

  cont.innerHTML = avisosPintados
    .map((aviso, i) => `
      <div class="shareWarn"${i === 0 ? ' style="margin-top:0;"' : ''}>
        <strong>${escapeHtml(aviso.pregunta || 'Toda la encuesta')}</strong>
        ${escapeHtml(aviso.mensaje)}
        ${aviso.blockId ? `<button type="button" class="shareWarnBtn" data-aviso="${i}">Ir a la pregunta</button>` : ''}
      </div>
    `)
    .join('');
}

function actualizarPanelExamen() {
  const resumen = resumenExamen(getBlocks(), settingsExamen());
  const linea = document.getElementById('examenPanelResumen');

  if (linea) {
    linea.textContent = resumen.preguntas === 0
      ? 'Ninguna pregunta tiene puntos todavía: así, todo el mundo sacaría 0 de 0.'
      : `${resumen.preguntas} ${resumen.preguntas === 1 ? 'pregunta puntuada' : 'preguntas puntuadas'} · ${cifraPuntos(resumen.puntos)} puntos en total.`;
  }

  pintarAvisosExamen();
}

/** Lleva la seleccion a la pregunta del aviso, abriendo su hoja si hace falta. */
function irAlBloque(id) {
  const bloque = getBlockById(id);
  if (!bloque) return;

  // Cambiar de hoja es cosa de main.js; la pestana es la unica puerta que deja
  // abierta, y pulsarla hace exactamente lo mismo que haria el autor.
  const pagina = Number(bloque.props?.page || 0);
  const pestana = document.querySelectorAll('#pageTabs .pageTab')[pagina];

  if (pestana && !pestana.classList.contains('active')) pestana.click();

  selectBlockById(id);

  dom.paper
    ?.querySelector(`.block[data-id="${id}"]`)
    ?.scrollIntoView({ block: 'center', inline: 'center' });
}

function abrirPanelExamen() {
  const panel = document.getElementById('examenPanel');
  if (!panel) return;

  panel.hidden = false;
  document.getElementById('examenChip')?.setAttribute('aria-expanded', 'true');

  // Debajo de 1360px el inspector es un cajon que solo entra con esta clase.
  document.querySelector('.builderApp')?.classList.add('editandoBloque');

  sincronizarPanelExamen();
  actualizarPanelExamen();

  panel.scrollIntoView({ block: 'nearest' });
  document.getElementById('examenPassMark')?.focus();
}

function cerrarPanelExamen() {
  const panel = document.getElementById('examenPanel');
  if (!panel) return;

  panel.hidden = true;

  const chip = document.getElementById('examenChip');
  chip?.setAttribute('aria-expanded', 'false');

  // Sin bloque seleccionado el cajon se retira; con uno, sigue haciendo falta.
  if (!getSelectedId()) document.querySelector('.builderApp')?.classList.remove('editandoBloque');

  if (chip && !chip.hidden) chip.focus();
}

/** Vuelca los ajustes en sus controles. Reflejar no es editar: no guarda. */
function sincronizarPanelExamen() {
  const ajustes = leerAjustesExamen();

  const corte = document.getElementById('examenPassMark');
  const unIntento = document.getElementById('examenUnIntento');
  const verNota = document.getElementById('examenVerNota');
  const verClave = document.getElementById('examenVerRespuestas');

  if (corte) corte.value = String(ajustes.passMark ?? 60);
  if (unIntento) unIntento.checked = !!ajustes.singleAttempt;
  if (verNota) verNota.checked = !!ajustes.showScore;
  if (verClave) verClave.checked = !!ajustes.showAnswers;
}

function decirGuardado(texto) {
  const estado = document.getElementById('examenGuardado');
  if (estado) estado.textContent = texto;
}

let guardadoPendiente = null;

/**
 * Guarda contra surveys.quizSettings sin recargar.
 *
 * POST con _method=PUT en vez de PUT a secas: es el camino que Laravel tiene
 * mas trillado para un cuerpo de formulario, y el editor no puede permitirse
 * que el guardado dependa de como se parsee php://input.
 */
async function guardarAjustesExamen() {
  const url = window.__EXAMEN_URL__;
  if (!url) return;

  const corte = document.getElementById('examenPassMark');
  const unIntento = document.getElementById('examenUnIntento');
  const verNota = document.getElementById('examenVerNota');
  const verClave = document.getElementById('examenVerRespuestas');

  // Se acota aqui tambien: con 0 aprueba una hoja en blanco y por encima de
  // 100 no aprueba nadie. El servidor lo rechaza igual; esto evita el viaje.
  const valor = Math.max(1, Math.min(100, Math.round(Number(corte?.value || 60)) || 60));
  if (corte) corte.value = String(valor);

  decirGuardado('Guardando…');

  try {
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-CSRF-TOKEN': window.__CSRF__,
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: new URLSearchParams({
        _method: 'PUT',
        pass_mark: String(valor),
        show_score: verNota?.checked ? '1' : '0',
        show_answers: verClave?.checked ? '1' : '0',
        single_attempt: unIntento?.checked ? '1' : '0',
      }),
    });

    if (!res.ok) {
      decirGuardado('No se pudo guardar');

      return;
    }

    Object.assign(ajustesExamen, {
      passMark: valor,
      showScore: !!verNota?.checked,
      showAnswers: !!verClave?.checked,
      singleAttempt: !!unIntento?.checked,
    });

    decirGuardado('Guardado');
  } catch (e) {
    decirGuardado('No se pudo guardar');
  }
}

function guardarAjustesExamenPronto() {
  clearTimeout(guardadoPendiente);
  guardadoPendiente = setTimeout(guardarAjustesExamen, 400);
}

function bindPanelExamen() {
  const chip = document.getElementById('examenChip');

  chip?.addEventListener('click', () => {
    if (document.getElementById('examenPanel')?.hidden) abrirPanelExamen();
    else cerrarPanelExamen();
  });

  document.getElementById('quizAbrirPanel')?.addEventListener('click', abrirPanelExamen);
  document.getElementById('examenCerrar')?.addEventListener('click', cerrarPanelExamen);

  ['examenPassMark', 'examenUnIntento', 'examenVerNota', 'examenVerRespuestas'].forEach((id) => {
    const el = document.getElementById(id);
    if (!el) return;

    el.addEventListener('change', guardarAjustesExamenPronto);
  });

  document.getElementById('examenAvisos')?.addEventListener('click', (e) => {
    const boton = e.target.closest('[data-aviso]');
    if (!boton) return;

    const aviso = avisosPintados[Number(boton.dataset.aviso)];
    if (aviso?.blockId) irAlBloque(aviso.blockId);
  });

  sincronizarPanelExamen();
}

/* ------------------------------------------------------------------ *
 * Regla en milimetros
 *
 * El mismo modelo que page.js: 96 dpi, 1mm = 96/25.4 px. Los milimetros que
 * se leen salen de la medida real de la hoja, no de un dibujo aproximado, y
 * por eso A4 marca 210 y no 209 ni 211.
 *
 * Las dos reglas viven DENTRO de #paper, en coordenadas negativas. Asi
 * heredan su transform y quedan pegadas al pliego a cualquier zoom sin una
 * sola linea de codigo que siga al zoom — que es justo donde este editor se
 * habia equivocado antes con el raton.
 *
 * No lleva marcas de corte: aqui no se imprime nada, y unas marcas de corte
 * afirmarian un troquelado que no ocurre.
 * ------------------------------------------------------------------ */

const PX_POR_MM = 96 / 25.4;

// Marca cada 5mm, cifra cada 10mm. Mas fino no se lee; mas grueso deja de
// servir para situar un bloque.
const PASO_MARCA_MM = 5;
const PASO_CIFRA_MM = 10;

function construirRegla(eje, largoPx) {
  const lado = eje === 'h' ? 'left' : 'top';
  const partes = [];

  for (let mm = 0; mm * PX_POR_MM <= largoPx; mm += PASO_MARCA_MM) {
    const pos = (mm * PX_POR_MM).toFixed(2);
    const mayor = mm % PASO_CIFRA_MM === 0;

    partes.push(`<span class="reglaMarca${mayor ? ' mayor' : ''}" style="${lado}:${pos}px"></span>`);

    // El cero se calla: las dos reglas se cruzan ahi y las cifras chocarian.
    if (mayor && mm > 0) {
      partes.push(`<span class="reglaCifra" style="${lado}:${pos}px">${mm}</span>`);
    }
  }

  partes.push('<span class="reglaEco"></span><span class="reglaCota"></span>');

  return partes.join('');
}

// Ancho x alto con el que estan dibujadas las marcas: cambiar de A4 a oficio
// las rehace, y mover un bloque no.
let medidaDibujada = '';

export function dibujarReglas() {
  if (!dom.paper) return;

  let reglaH = dom.paper.querySelector('.reglaH');
  let reglaV = dom.paper.querySelector('.reglaV');

  if (!reglaH) {
    reglaH = document.createElement('div');
    reglaH.className = 'regla reglaH';
    // Decoracion de un lienzo que se maneja con el raton: no tiene nada que
    // anunciarle a un lector de pantalla.
    reglaH.setAttribute('aria-hidden', 'true');
    dom.paper.appendChild(reglaH);
  }

  if (!reglaV) {
    reglaV = document.createElement('div');
    reglaV.className = 'regla reglaV';
    reglaV.setAttribute('aria-hidden', 'true');
    dom.paper.appendChild(reglaV);
  }

  // offsetWidth/offsetHeight y no getBoundingClientRect: el segundo viene
  // multiplicado por el zoom, y la regla se dibuja en unidades de hoja.
  const ancho = dom.paper.offsetWidth;
  const alto = dom.paper.offsetHeight;
  const medida = `${ancho}x${alto}`;

  if (medida === medidaDibujada) return;

  medidaDibujada = medida;
  reglaH.innerHTML = construirRegla('h', ancho);
  reglaV.innerHTML = construirRegla('v', alto);
}

function pintarTramo(regla, eje, inicio, largo) {
  const eco = regla.querySelector('.reglaEco');
  const cota = regla.querySelector('.reglaCota');
  if (!eco || !cota) return;

  const centro = inicio + largo / 2;

  if (eje === 'h') {
    eco.style.left = `${inicio}px`;
    eco.style.width = `${largo}px`;
    cota.style.left = `${centro}px`;
  } else {
    eco.style.top = `${inicio}px`;
    eco.style.height = `${largo}px`;
    cota.style.top = `${centro}px`;
  }

  cota.textContent = `${Math.round(largo / PX_POR_MM)} mm`;
  regla.classList.add('conEco');
}

/**
 * El eco: la regla marca en bermellon el tramo que ocupa lo seleccionado.
 *
 * Se mide el DOM y no el modelo por dos razones: durante un arrastre main.js
 * mueve el elemento y el modelo se pone al dia un cuadro despues, y un bloque
 * con alto null solo sabe cuanto ocupa una vez dibujado.
 */
function actualizarEcoRegla() {
  const reglaH = dom.paper?.querySelector('.reglaH');
  const reglaV = dom.paper?.querySelector('.reglaV');
  if (!reglaH || !reglaV) return;

  const seleccion = [...dom.paper.querySelectorAll('.block.selected')]
    // offsetParent null = esta en otra pagina y no se esta dibujando
    .filter((el) => el.offsetParent !== null);

  if (!seleccion.length) {
    reglaH.classList.remove('conEco');
    reglaV.classList.remove('conEco');
    return;
  }

  let x1 = Infinity;
  let y1 = Infinity;
  let x2 = -Infinity;
  let y2 = -Infinity;

  seleccion.forEach((el) => {
    x1 = Math.min(x1, el.offsetLeft);
    y1 = Math.min(y1, el.offsetTop);
    x2 = Math.max(x2, el.offsetLeft + el.offsetWidth);
    y2 = Math.max(y2, el.offsetTop + el.offsetHeight);
  });

  pintarTramo(reglaH, 'h', x1, x2 - x1);
  pintarTramo(reglaV, 'v', y1, y2 - y1);
}

/**
 * Arrastrar y redimensionar no vuelven a dibujar el lienzo: main.js mueve el
 * elemento y ya. Sin esto la regla marcaria donde estaba el bloque y no donde
 * esta, que es exactamente cuando hace falta mirarla.
 */
function vigilarEcoRegla() {
  if (!dom.paper || dom.paper.dataset.regla === 'si') return;
  dom.paper.dataset.regla = 'si';

  dom.paper.addEventListener('mousedown', () => {
    // Una lectura por cuadro y no una por evento de raton: medir el DOM
    // obliga al navegador a recalcular el layout, y el raton dispara mucho
    // mas seguido de lo que la pantalla se refresca.
    let pedido = null;

    const seguir = () => {
      if (pedido !== null) return;

      pedido = requestAnimationFrame(() => {
        pedido = null;
        actualizarEcoRegla();
      });
    };

    const soltar = () => {
      if (pedido !== null) cancelAnimationFrame(pedido);
      document.removeEventListener('mousemove', seguir);
      document.removeEventListener('mouseup', soltar);
      actualizarEcoRegla();
    };

    document.addEventListener('mousemove', seguir);
    document.addEventListener('mouseup', soltar);
  });
}

/**
 * Guia sobre la hoja cuando la pagina actual no tiene bloques.
 *
 * Una encuesta nueva era una A4 en blanco sin ninguna pista: la primera
 * accion posible no se veia por ningun lado. Solo existe en el editor y no
 * forma parte del estado, asi que no se guarda ni se publica.
 */
function actualizarGuiaVacia() {
  if (!dom.paper) return;

  const hayBloques = dom.paper.querySelector('.block') !== null;
  let guia = dom.paper.querySelector('.canvasHint');

  if (hayBloques) {
    guia?.remove();
    return;
  }

  if (!guia) {
    guia = document.createElement('div');
    guia.className = 'canvasHint';
    guia.innerHTML = `
      <div class="hintCard">
        <strong>La hoja está vacía</strong>
        <p>Haz clic en un bloque del panel izquierdo para añadirlo,
        o arrástralo hasta aquí. En <b>Plantillas</b> hay encuestas ya armadas.</p>
      </div>
    `;
    dom.paper.appendChild(guia);
  }
}

export function renderCanvas() {
  if (!dom.paper) return;

  const state = getState();
  const storeBlocks = state.blocks;
  const selectedId = getSelectedId();

  // Construir mapa de elementos existentes en el DOM
  const existingEls = new Map();
  dom.paper.querySelectorAll('.block[data-id]').forEach((el) => {
    existingEls.set(el.dataset.id, el);
  });

  // Construir set de ids que deben existir
  const storeIds = new Set(storeBlocks.map((b) => b.id));

  // 1. Eliminar bloques que ya no están en el store
  existingEls.forEach((el, id) => {
    if (!storeIds.has(id)) {
      el.remove();
      existingEls.delete(id);
    }
  });

  // 2. Agregar o actualizar bloques
  storeBlocks.forEach((block) => {
    const existing = existingEls.get(block.id);

    if (!existing) {
      // Bloque nuevo: crear y agregar
      const el = renderBlockElement(block);
      dom.paper.appendChild(el);
    } else {
      // Bloque existente: actualizar solo propiedades de layout sin re-crear el DOM
      _patchBlockEl(existing, block);
    }

    // Sincronizar clase selected
    const el = existingEls.get(block.id) || dom.paper.querySelector(`.block[data-id="${block.id}"]`);
    if (el) {
      el.classList.toggle('selected', block.id === selectedId);
    }
  });

  actualizarChipExamen();
  actualizarGuiaVacia();
  dibujarReglas();
  vigilarEcoRegla();
  actualizarEcoRegla();
}

/**
 * Actualiza un bloque existente en el DOM reconstruyendo su innerHTML completo.
 * Usar cuando cambian props que afectan la estructura interna (texto, opciones, variante).
 */
export function rebuildBlock(id) {
  if (!dom.paper) return;
  const block = getBlockById(id);
  if (!block) return;

  const el = dom.paper.querySelector(`.block[data-id="${id}"]`);
  if (!el) {
    // No existe aún, renderCanvas lo creará
    renderCanvas();
    return;
  }

  // Agregar handle de rotación solo a formas decorativas
  const shapeKinds = ['shape_rect', 'shape_triangle', 'shape_diagonal', 'header_band', 'footer_band'];

  if (shapeKinds.includes(block.kind)) {
    // Para formas, envolver el contenido en un wrapper rotado y agregar handle fuera
    const rotation = block.props?.rotation || 0;
    
    el.innerHTML = `
      <div class="shapeContent" style="width:100%;height:100%;transform:rotate(${rotation}deg);transform-origin:center center;">
        ${buildBlockInnerHtml(block)}
      </div>
      ${RESIZE_HANDLES}
      <div class="rotateHandle" title="Rotar"></div>
    `;
  } else {
    // Reconstruir innerHTML preservando el elemento
    el.innerHTML = `
      <div class="blockContent">
        ${buildBlockInnerHtml(block)}
      </div>
      ${RESIZE_HANDLES}
    `;
  }

  // Re-aplicar todos los estilos
  el.style.left = `${block.x}px`;
  el.style.top = `${block.y}px`;
  el.style.width = `${block.w}px`;
  el.style.zIndex = String(block.z || 1);
  el.style.textAlign = block.props.align || 'left';
  applyBoxStyle(el, block.props, block.kind);

  const fixedHeightKinds = ['shape_rect', 'shape_triangle', 'shape_diagonal', 'header_band', 'footer_band', 'field_signature'];
  
  if (fixedHeightKinds.includes(block.kind)) {
    // En una forma o una banda el alto es la geometria, no una caja alrededor
    el.style.height = `${block.h || 200}px`;
    el.style.minHeight = '';
  } else {
    // Minimo, no fijo. Con alto fijo el contenido que no entraba seguia
    // pintandose fuera de la caja y quedaba encima del bloque de abajo: una
    // pregunta de 120px con cuatro opciones necesita 284 y se comia a la
    // siguiente. El alto declarado sigue mandando el tamano minimo.
    el.style.height = 'auto';
    el.style.minHeight = block.h ? `${block.h}px` : '';
  }

  if (block.props.color) {
    el.style.color = block.props.color;
  } else {
    el.style.removeProperty('color');
  }

  // background, radius, sombra, padding, interlineado, etc.
  applyBoxStyle(el, block.props, block.kind);

  applyFont(el, block.props.font || 'system');
  applyFontSize(el, block);
  applyAlpha(el, block.props.alpha ?? 100);
  applyContentScale(el, block);
  toggleRequiredUI(el, block);

  if (block.kind === 'q_radio' || block.kind === 'q_check') {
    renderOptions(el, block);
  }
  if (block.kind === 'q_select') {
    renderSelect(el, block);
  }
  if (block.kind === 'img') {
    renderImage(el, block.props.img);
  }

  // rebuildBlock rehace el innerHTML entero, asi que la marca se va con el
  marcarPuntos(el, block);

  // Restaurar modo de vista
  const savedMode = localStorage.getItem('builderViewMode') || 'block';
  if (savedMode === 'clean') el.classList.add('clean-view');

  // Restaurar selección
  const selectedId = getSelectedId();
  el.classList.toggle('selected', block.id === selectedId);
}

/** Parche ligero: solo actualiza layout/estilos sin tocar innerHTML */
/**
 * Pone un color en un control del inspector sin que cuente como edicion.
 *
 * Los <input type=color> del inspector viven dentro de un .colorChip junto a
 * una muestra (id + 'Sw') y un rotulo con el hexadecimal (id + 'Txt'). El
 * listener de edit.blade.php los actualiza y ademas escribe en el modelo, asi
 * que no sirve para reflejar: aqui se hace la mitad visual y nada mas.
 */
function reflejarColor(id, valor) {
  const input = document.getElementById(id);

  if (!input) return;

  input.value = valor;

  const muestra = document.getElementById(`${id}Sw`);
  const rotulo = document.getElementById(`${id}Txt`);

  if (muestra) muestra.style.background = valor;
  if (rotulo) rotulo.textContent = valor;
}

function _patchBlockEl(el, block) {
  el.style.left = `${block.x}px`;
  el.style.top = `${block.y}px`;
  el.style.width = `${block.w}px`;
  el.style.zIndex = String(block.z || 1);
  el.style.textAlign = block.props.align || 'left';

  const fixedHeightKinds = ['shape_rect', 'shape_triangle', 'shape_diagonal', 'header_band', 'footer_band', 'field_signature'];
  
  if (fixedHeightKinds.includes(block.kind)) {
    // En una forma o una banda el alto es la geometria, no una caja alrededor
    el.style.height = `${block.h || 200}px`;
    el.style.minHeight = '';
  } else {
    // Minimo, no fijo. Con alto fijo el contenido que no entraba seguia
    // pintandose fuera de la caja y quedaba encima del bloque de abajo: una
    // pregunta de 120px con cuatro opciones necesita 284 y se comia a la
    // siguiente. El alto declarado sigue mandando el tamano minimo.
    el.style.height = 'auto';
    el.style.minHeight = block.h ? `${block.h}px` : '';
  }

  if (block.props.color) {
    el.style.color = block.props.color;
  } else {
    el.style.removeProperty('color');
  }

  if (block.props.bg && !contenidoPintaSuFondo(block.kind)) {
    el.style.background = block.props.bg;
  } else {
    el.style.removeProperty('background');
  }

  applyFont(el, block.props.font || 'system');
  applyFontSize(el, block);
  applyAlpha(el, block.props.alpha ?? 100);
  applyContentScale(el, block);
  toggleRequiredUI(el, block);

  if (block.kind === 'q_radio' || block.kind === 'q_check') {
    renderOptions(el, block);
  }
  if (block.kind === 'q_select') {
    renderSelect(el, block);
  }

  marcarPuntos(el, block);
}

export function clearSelectionUI() {
  dom.paper?.querySelectorAll('.block.selected').forEach((el) => el.classList.remove('selected'));
  setSelectedId(null);

  if (dom.props) dom.props.style.display = 'none';
  if (dom.propHint) dom.propHint.textContent = 'Selecciona un bloque para editar.';

  // En pantallas angostas el panel es un cajon: sin seleccion, se retira. Con
  // los ajustes del examen abiertos no, porque viven en el mismo cajon y
  // cerrarlo al soltar la seleccion los haria desaparecer a media edicion.
  if (document.getElementById('examenPanel')?.hidden !== false) {
    document.querySelector('.builderApp')?.classList.remove('editandoBloque');
  }

  actualizarEcoRegla();
}

export function selectBlockById(id) {
  const block = getBlockById(id);
  if (!block) return;

  setSelectedId(id);

  dom.paper?.querySelectorAll('.block.selected').forEach((el) => el.classList.remove('selected'));

  const el = dom.paper?.querySelector(`.block[data-id="${id}"]`);
  if (el) el.classList.add('selected');

  if (dom.props) dom.props.style.display = 'block';
  if (dom.propHint) dom.propHint.textContent = 'Edita el bloque seleccionado.';

  document.querySelector('.builderApp')?.classList.add('editandoBloque');

  actualizarEcoRegla();

  if (dom.propText) dom.propText.value = block.props.html || '';
  if (dom.propFont) dom.propFont.value = block.props.font || 'system';
  if (dom.propSize) dom.propSize.value = String(block.props.fontSize || 14);

  const blockColor = block.props.color || (el ? rgbToHex(getComputedStyle(el).color) : HEX_DOC.tinta);
  const blockBg = block.props.bg || (el ? rgbToHex(getComputedStyle(el).backgroundColor) : '#ffffff');

  if (dom.propColor) dom.propColor.value = blockColor;
  if (dom.propBg) dom.propBg.value = blockBg;
  if (dom.propRequired) dom.propRequired.checked = !!block.props.required;
  syncStyleControls(block);
  syncConditionControls(block);
  syncQuizControls(block);

  if (dom.propAlpha) dom.propAlpha.value = String(block.props.alpha ?? 100);
  if (dom.propAlphaVal) dom.propAlphaVal.textContent = `${block.props.alpha ?? 100}%`;
  if (dom.propOptColor) dom.propOptColor.value = block.props.optColor || blockColor;

  setColorChip('propColorBtn', 'propColorSw', 'propColorTxt', blockColor);
  setColorChip('propBgBtn', 'propBgSw', 'propBgTxt', blockBg);
  setColorChip('propOptColorBtn', 'propOptColorSw', 'propOptColorTxt', block.props.optColor || blockColor);

  if (dom.propAlign) {
    dom.propAlign.querySelectorAll('button').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.align === (block.props.align || 'left'));
    });
  }

  if (['q_radio', 'q_check', 'q_select'].includes(block.kind)) {
    if (dom.propOptionsWrap) dom.propOptionsWrap.style.display = 'block';
    if (dom.propOptColorWrap) dom.propOptColorWrap.style.display = 'block';
    if (dom.propOptions) {
      dom.propOptions.value = Array.isArray(block.props.options)
        ? block.props.options.join('\n')
        : '';
    }
  } else {
    if (dom.propOptionsWrap) dom.propOptionsWrap.style.display = 'none';
    if (dom.propOptColorWrap) dom.propOptColorWrap.style.display = 'none';
    if (dom.propOptions) dom.propOptions.value = '';
  }

  // Paneles específicos de nuevos bloques decorativos
  const dividerWrap = document.getElementById('propDividerWrap');
  const highlightWrap = document.getElementById('propHighlightWrap');
  const quoteWrap = document.getElementById('propQuoteWrap');
  const calloutWrap = document.getElementById('propCalloutWrap');
  const numberWrap = document.getElementById('propNumberWrap');
  const shapeWrap = document.getElementById('propShapeWrap');
  const fieldWrap = document.getElementById('propFieldWrap');
  const visualStyleWrap = document.getElementById('propVisualStyleWrap');

  if (dividerWrap) dividerWrap.style.display = block.kind === 'divider' ? 'block' : 'none';
  if (highlightWrap) highlightWrap.style.display = block.kind === 'highlight_box' ? 'block' : 'none';
  if (quoteWrap) quoteWrap.style.display = block.kind === 'quote' ? 'block' : 'none';
  if (calloutWrap) calloutWrap.style.display = block.kind === 'callout' ? 'block' : 'none';
  if (numberWrap) numberWrap.style.display = block.kind === 'number_heading' ? 'block' : 'none';

  // Mostrar propiedades de formas para bloques decorativos
  const shapeKinds = ['shape_rect', 'shape_triangle', 'shape_diagonal', 'header_band', 'footer_band'];
  if (shapeWrap) shapeWrap.style.display = shapeKinds.includes(block.kind) ? 'block' : 'none';

  // Mostrar propiedades de campos para bloques de formulario
  const fieldKinds = ['field_line', 'field_signature', 'field_date_line', 'document_note'];
  if (fieldWrap) fieldWrap.style.display = fieldKinds.includes(block.kind) ? 'block' : 'none';

  // Mostrar selector de estilo visual para preguntas
  const questionKinds = ['q_text', 'q_radio', 'q_check', 'q_yesno'];
  if (visualStyleWrap) visualStyleWrap.style.display = questionKinds.includes(block.kind) ? 'block' : 'none';

  // Sincronizar valores de controles específicos
  //
  // Reflejar el estado del bloque en el inspector NO es una edicion. Estos
  // controles se sincronizaban disparando un evento 'input', y ese evento es
  // el mismo que escucha edit.blade.php para llamar a updateBlock() y al
  // autosave: seleccionar un bloque que nunca se toco le escribia el color de
  // respaldo en builder_state y lo guardaba. Silencioso, porque no hubo
  // edicion, e imposible de deshacer sin darse cuenta.
  //
  // reflejarColor() hace lo unico que hacia falta del listener — poner el
  // valor y pintar la muestra y su rotulo — sin tocar el modelo.
  if (block.kind === 'divider') {
    const dc = document.getElementById('propDividerColor');
    const dt = document.getElementById('propDividerThickness');
    const dtv = document.getElementById('propDividerThicknessVal');
    reflejarColor('propDividerColor', block.props.dividerColor || HEX_DOC.filo);
    if (dt) { dt.value = String(block.props.dividerThickness || 2); }
    if (dtv) dtv.textContent = `${block.props.dividerThickness || 2}px`;
  }

  if (block.kind === 'highlight_box') {
    const bc = document.getElementById('propBorderColor');
    reflejarColor('propBorderColor', block.props.borderColor || HEX_DOC.acento);
  }

  if (block.kind === 'quote') {
    const qc = document.getElementById('propQuoteColor');
    reflejarColor('propQuoteColor', block.props.quoteColor || HEX_DOC.acento);
  }

  if (block.kind === 'callout') {
    const ci = document.getElementById('propCalloutIcon');
    const ct = document.getElementById('propCalloutTitle');
    const cc = document.getElementById('propCalloutColor');
    // Vacio significa que se usa la marca de la casa: ese respaldo lo pone
    // buildBlockInnerHtml, no este control.
    if (ci) ci.value = block.props.calloutIcon || '';
    if (ct) ct.value = block.props.calloutTitle || 'Nota';
    reflejarColor('propCalloutColor', block.props.borderColor || HEX_DOC.acento);
  }

  if (block.kind === 'number_heading') {
    const sn = document.getElementById('propSectionNumber');
    const nc = document.getElementById('propNumberColor');
    if (sn) sn.value = block.props.sectionNumber || '01';
    reflejarColor('propNumberColor', block.props.numberColor || HEX_DOC.acento);
  }

  // Sincronizar propiedades de formas
  if (shapeKinds.includes(block.kind)) {
    const sc = document.getElementById('propShapeColor');
    const sbc = document.getElementById('propShapeBorderColor');
    const sbw = document.getElementById('propShapeBorderWidth');
    const sbwv = document.getElementById('propShapeBorderWidthVal');
    const sr = document.getElementById('propShapeRotation');
    const srv = document.getElementById('propShapeRotationVal');
    const sbwrap = document.getElementById('propShapeBorderWrap');

    reflejarColor('propShapeColor', block.props.bg || HEX_DOC.acento);
    reflejarColor('propShapeBorderColor', block.props.borderColor || HEX_DOC.acento);
    if (sbw) sbw.value = String(block.props.borderWidth || 0);
    if (sbwv) sbwv.textContent = `${block.props.borderWidth || 0}px`;
    if (sr) sr.value = String(block.props.rotation || 0);
    if (srv) srv.textContent = `${block.props.rotation || 0}°`;

    // Solo mostrar controles de borde para shape_rect
    if (sbwrap) sbwrap.style.display = block.kind === 'shape_rect' ? 'block' : 'none';
  }

  // Sincronizar propiedades de campos
  if (fieldKinds.includes(block.kind)) {
    const flc = document.getElementById('propFieldLineColor');
    const flw = document.getElementById('propFieldLineWidth');
    const flwv = document.getElementById('propFieldLineWidthVal');
    const flt = document.getElementById('propFieldLineThickness');
    const fltv = document.getElementById('propFieldLineThicknessVal');
    const flwwrap = document.getElementById('propFieldLineWidthWrap');

    reflejarColor('propFieldLineColor', block.props.lineColor || HEX_DOC.tinta);
    if (flw) flw.value = String(block.props.lineWidth || 200);
    if (flwv) flwv.textContent = `${block.props.lineWidth || 200}px`;
    if (flt) flt.value = String(block.props.lineThickness || 1);
    if (fltv) fltv.textContent = `${block.props.lineThickness || 1}px`;

    // Solo mostrar control de ancho para field_line y field_date_line
    if (flwwrap) flwwrap.style.display = ['field_line', 'field_date_line'].includes(block.kind) ? 'block' : 'none';
  }

  // Sincronizar selector de estilo visual para preguntas
  if (questionKinds.includes(block.kind)) {
    const vs = document.getElementById('propVisualStyle');
    if (vs) {
      const currentStyle = block.props.visualStyle || 'modern';
      vs.querySelectorAll('button').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.style === currentStyle);
      });
    }
  }
}


/* ------------------------------------------------------------------ *
 * Controles de estilo
 *
 * Tabla declarativa: agregar una propiedad de estilo es agregar una fila
 * aqui y su control en el blade. La aplicacion visual la resuelve
 * styles.js (y su gemelo PHP para la encuesta publicada).
 * ------------------------------------------------------------------ */

const STYLE_CONTROLS = [
  { id: 'propRadius', prop: 'radius', event: 'input', cast: Number, output: 'propRadiusVal', suffix: 'px' },
  { id: 'propPadding', prop: 'padding', event: 'input', cast: Number, output: 'propPaddingVal', suffix: 'px' },
  { id: 'propLineHeight', prop: 'lineHeight', event: 'input', cast: Number, output: 'propLineHeightVal', suffix: '' },
  { id: 'propLetterSpacing', prop: 'letterSpacing', event: 'input', cast: Number, output: 'propLetterSpacingVal', suffix: 'px' },
  { id: 'propShadow', prop: 'shadow', event: 'change', cast: String },
  { id: 'propBold', prop: 'bold', event: 'change', checkbox: true },
  { id: 'propItalic', prop: 'italic', event: 'change', checkbox: true },
  { id: 'propUnderline', prop: 'underline', event: 'change', checkbox: true },
  { id: 'propGradient', prop: 'gradient', event: 'change', checkbox: true },
  { id: 'propGradientTo', prop: 'gradientTo', event: 'input', cast: String },
  { id: 'propGradientAngle', prop: 'gradientAngle', event: 'input', cast: Number, output: 'propGradientAngleVal', suffix: 'deg' },
];

function styleControlValue(control, el) {
  if (control.checkbox) return el.checked;
  return control.cast ? control.cast(el.value) : el.value;
}

function bindStyleControls() {
  STYLE_CONTROLS.forEach((control) => {
    const el = document.getElementById(control.id);
    if (!el) return;

    el.addEventListener(control.event, () => {
      const block = getSelectedBlock();
      if (!block) return;

      const value = styleControlValue(control, el);

      updateBlock(block.id, { props: { [control.prop]: value } });

      if (control.output) {
        const out = document.getElementById(control.output);
        if (out) out.textContent = `${el.value}${control.suffix || ''}`;
      }

      const node = dom.paper?.querySelector(`.block[data-id="${block.id}"]`);
      if (node) applyBoxStyle(node, block.props, block.kind);

      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  });
}

/** Refleja en los controles el estado del bloque seleccionado. */
function syncStyleControls(block) {
  STYLE_CONTROLS.forEach((control) => {
    const el = document.getElementById(control.id);
    if (!el) return;

    const value = block.props?.[control.prop];

    if (control.checkbox) {
      el.checked = !!value;
    } else if (value === undefined || value === null || value === '') {
      el.value = el.dataset.default ?? '';
    } else {
      el.value = String(value);
    }

    if (control.output) {
      const out = document.getElementById(control.output);
      if (out) out.textContent = `${el.value}${control.suffix || ''}`;
    }
  });
}

/* ------------------------------------------------------------------ *
 * Lógica condicional
 * ------------------------------------------------------------------ */

// Operadores que no necesitan un valor con qué comparar
const OPERADORES_SIN_VALOR = ['answered', 'empty'];

function etiquetaDe(block) {
  const texto = (block.props?.html || '').replace(/<[^>]*>/g, '').trim();

  return texto ? texto.slice(0, 42) : block.kind;
}

/** Opciones declaradas del bloque objetivo, para ofrecer un select. */
function opcionesDe(block) {
  if (!block) return [];
  if (block.kind === 'q_yesno') return ['Sí', 'No'];

  return Array.isArray(block.props?.options)
    ? block.props.options.filter((o) => typeof o === 'string')
    : [];
}

function leerCondicion() {
  const blockId = document.getElementById('condBlock')?.value || '';

  if (!blockId) return null;

  const operator = document.getElementById('condOperator')?.value || 'equals';

  if (OPERADORES_SIN_VALOR.includes(operator)) {
    return { blockId, operator };
  }

  const select = document.getElementById('condValueSelect');
  const usaSelect = select && select.style.display !== 'none';
  const value = usaSelect ? select.value : document.getElementById('condValue')?.value || '';

  return { blockId, operator, value };
}

/** Refleja en el panel la condición del bloque seleccionado. */
export function syncConditionControls(block) {
  const selBloque = document.getElementById('condBlock');
  if (!selBloque || !block) return;

  const condicion = block.props?.condition || null;

  // Solo se puede condicionar contra OTRAS preguntas
  const candidatos = getBlocks().filter(
    (b) => b.kind.startsWith('q_') && String(b.id) !== String(block.id)
  );

  selBloque.innerHTML =
    '<option value="">Siempre visible</option>' +
    candidatos
      .map((b) => `<option value="${b.id}">${escapeHtml(etiquetaDe(b))}</option>`)
      .join('');

  selBloque.value = condicion?.blockId || '';

  const detalle = document.getElementById('condDetail');
  const hint = document.getElementById('condHint');

  if (!condicion?.blockId) {
    if (detalle) detalle.style.display = 'none';
    if (hint) hint.textContent = candidatos.length ? '' : 'Agrega otra pregunta para poder condicionar este bloque.';
    return;
  }

  if (detalle) detalle.style.display = 'block';

  const selOp = document.getElementById('condOperator');
  if (selOp) selOp.value = condicion.operator || 'equals';

  const objetivo = getBlockById(condicion.blockId);
  const opciones = opcionesDe(objetivo);
  const select = document.getElementById('condValueSelect');
  const input = document.getElementById('condValue');
  const sinValor = OPERADORES_SIN_VALOR.includes(condicion.operator);

  const wrap = document.getElementById('condValueWrap');
  if (wrap) wrap.style.display = sinValor ? 'none' : 'block';

  if (opciones.length && select && input) {
    // Con opciones declaradas se elige de una lista: escribir el valor a mano
    // es la forma mas facil de que la condicion no coincida nunca.
    select.innerHTML = opciones.map((o) => `<option value="${escapeHtml(o)}">${escapeHtml(o)}</option>`).join('');
    select.value = condicion.value ?? opciones[0];
    select.style.display = '';
    input.style.display = 'none';
  } else if (select && input) {
    select.style.display = 'none';
    input.style.display = '';
    input.value = condicion.value ?? '';
  }

  if (hint) {
    hint.textContent = objetivo
      ? `Se mostrará cuando «${etiquetaDe(objetivo)}» ${OPERATORS[condicion.operator] || ''}`.trim()
      : 'La pregunta referida ya no existe.';
  }
}

/**
 * Que control acepta la clave, segun lo que la pregunta puede recibir.
 *
 * Escrita a mano salian claves como "5 estrellas" o "12/03/2026": guardadas
 * tal cual, y sin acertarlas nadie jamas. Los limites son los mismos que mira
 * examen.js — si el control ofreciera otro rango, el editor dejaria escribir
 * una clave que su propia revision marca como fuera de rango.
 */
function controlDeClave(block) {
  const props = block.props || {};

  if (block.kind === 'q_date') {
    return { tipo: 'date', ayuda: 'Se guarda como aaaa-mm-dd, que es lo que compara el corrector.' };
  }

  if (block.kind === 'q_stars') {
    const max = Number(props.stars ?? 5);

    return { tipo: 'number', min: 1, max, ayuda: `Un número entre 1 y ${max}.` };
  }

  if (block.kind === 'q_scale' || block.kind === 'q_numeric') {
    const min = Number(props.min ?? 1);
    const max = Number(props.max ?? 5);

    return { tipo: 'number', min, max, ayuda: `Un número entre ${min} y ${max}.` };
  }

  return { tipo: 'text', ayuda: '' };
}

/** Campos de examen: puntos, respuesta correcta y comentario. */
function syncQuizControls(block) {
  const wrap = document.getElementById('quizWrap');
  if (!wrap || !block) return;

  const esPregunta = block.kind.startsWith('q_');
  wrap.style.display = esPregunta ? 'block' : 'none';

  if (!esPregunta) return;

  const puntos = document.getElementById('quizPoints');
  if (puntos) puntos.value = block.props?.points ?? '';

  const feedback = document.getElementById('quizFeedback');
  if (feedback) feedback.value = block.props?.feedback ?? '';

  const opciones = opcionesDe(block);
  const select = document.getElementById('quizCorrectSelect');
  const input = document.getElementById('quizCorrect');
  const ayuda = document.getElementById('quizCorrectHint');
  const correcta = block.props?.correct;

  // El input se reconfigura en cada seleccion: un type="date" heredado de la
  // pregunta anterior no aceptaria el texto de esta.
  const control = controlDeClave(block);

  if (input) {
    input.type = control.tipo;
    input.placeholder = control.tipo === 'text' ? 'Respuesta correcta' : '';

    if (control.tipo === 'number') {
      input.min = String(control.min);
      input.max = String(control.max);
      input.step = '1';
    } else {
      input.removeAttribute('min');
      input.removeAttribute('max');
      input.removeAttribute('step');
    }
  }

  if (ayuda) ayuda.textContent = opciones.length ? '' : control.ayuda;

  if (opciones.length && select && input) {
    // Con opciones declaradas se elige: escribirla a mano es la forma mas
    // facil de que la clave nunca coincida.
    //
    // En las de casillas se eligen varias. Con un select de una sola, la
    // clave quedaba con un unico valor mientras el corrector exige que
    // coincida el conjunto entero: una pregunta de seleccion multiple con
    // puntos era imposible de acertar.
    const varias = block.kind === 'q_check';

    select.multiple = varias;
    select.size = varias ? Math.min(opciones.length, 5) : 0;

    const marcadas = Array.isArray(correcta) ? correcta.map(String) : [String(correcta ?? '')];

    select.innerHTML = opciones
      .map((o) => `<option value="${escapeHtml(o)}"${marcadas.includes(String(o)) ? ' selected' : ''}>${escapeHtml(o)}</option>`)
      .join('');

    if (!varias) {
      select.value = marcadas[0] ?? '';
    }

    select.style.display = '';
    input.style.display = 'none';
  } else if (select && input) {
    select.style.display = 'none';
    input.style.display = '';

    const texto = Array.isArray(correcta) ? correcta.join(', ') : correcta ?? '';

    input.value = texto;

    // El navegador vacia todo valor que el tipo no acepta: una clave heredada
    // como "5 estrellas" o "12/03/2026" — justo las que este control existe
    // para evitar — desaparecia del campo al asignarla. Desde ahi, editar
    // cualquier otra cosa del panel leia el campo vacio y guardaba correct: ''
    // con autosave. La clave del autor se borraba sola, sin que la tocara.
    //
    // Si no sobrevive, el campo vuelve a texto y la enseña: se puede leer y
    // arreglar. La revision del examen ya avisa de que ese formato no vale.
    if (input.value === '' && String(texto) !== '') {
      input.type = 'text';
      input.value = texto;

      if (ayuda) {
        ayuda.textContent = 'Esta respuesta no tiene el formato que espera la pregunta. Corrígela para que pueda acertarse.';
      }
    }
  }
}

function bindQuizControls() {
  ['quizPoints', 'quizCorrect', 'quizCorrectSelect', 'quizFeedback'].forEach((id) => {
    const el = document.getElementById(id);
    if (!el) return;

    el.addEventListener('change', () => {
      const block = getSelectedBlock();
      if (!block) return;

      const select = document.getElementById('quizCorrectSelect');
      const usaSelect = select && select.style.display !== 'none';
      const varias = block.kind === 'q_check';

      let correcta;

      if (usaSelect && varias) {
        // Todas las marcadas, no solo la primera
        correcta = [...select.selectedOptions].map((o) => o.value);
      } else if (usaSelect) {
        correcta = select.value;
      } else {
        const campo = document.getElementById('quizCorrect');
        const crudo = campo?.value || '';

        if (campo?.type === 'number') {
          // Numero y no cadena: es lo que compara el corrector, y con '' se
          // guarda vacio en vez de un 0 que si contaria como clave puesta.
          correcta = crudo === '' ? '' : Number(crudo);
        } else if (varias) {
          // Sin opciones declaradas se escriben separadas por coma
          correcta = crudo.split(',').map((v) => v.trim()).filter(Boolean);
        } else {
          correcta = crudo;
        }
      }

      updateBlock(block.id, {
        props: {
          points: Number(document.getElementById('quizPoints')?.value || 0),
          correct: correcta,
          feedback: document.getElementById('quizFeedback')?.value || '',
        },
      });

      // El chip y la marca del lienzo leen el modelo: sin esto la hoja seguiria
      // diciendo los puntos de antes hasta el siguiente render completo.
      const nodo = dom.paper?.querySelector(`.block[data-id="${block.id}"]`);
      if (nodo) marcarPuntos(nodo, getBlockById(block.id));

      actualizarChipExamen();

      window.builderAutosave?.();
    });
  });
}

function bindConditionControls() {
  const ids = ['condBlock', 'condOperator', 'condValue', 'condValueSelect'];

  ids.forEach((id) => {
    const el = document.getElementById(id);
    if (!el) return;

    el.addEventListener('change', () => {
      const block = getSelectedBlock();
      if (!block) return;

      updateBlock(block.id, { props: { condition: leerCondicion() } });
      syncConditionControls(getBlockById(block.id));

      window.builderAutosave?.();
    });
  });
}

export function bindInspector() {
  bindConditionControls();
  bindQuizControls();
  bindPanelExamen();

  bindStyleControls();

  if (dom.propText) {
    dom.propText.addEventListener('input', () => {
      const block = getSelectedBlock();
      if (!block) return;

      updateBlock(block.id, {
        props: { html: dom.propText.value },
      });

      // Solo actualizar el editable directamente, sin re-render
      const editable = dom.paper?.querySelector(`.block[data-id="${block.id}"] .editable`);
      if (editable) editable.innerText = dom.propText.value;

      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }

  if (dom.propFont) {
    dom.propFont.addEventListener('change', () => {
      const block = getSelectedBlock();
      if (!block) return;
      updateBlock(block.id, { props: { font: dom.propFont.value } });
      rebuildBlock(block.id);
      selectBlockById(block.id);
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }

  if (dom.propSize) {
    dom.propSize.addEventListener('change', () => {
      const block = getSelectedBlock();
      if (!block) return;
      updateBlock(block.id, { props: { fontSize: Number(dom.propSize.value) } });
      rebuildBlock(block.id);
      selectBlockById(block.id);
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }

  if (dom.propColor) {
    dom.propColor.addEventListener('input', () => {
      const block = getSelectedBlock();
      if (!block) return;
      updateBlock(block.id, { props: { color: dom.propColor.value } });
      setColorChip('propColorBtn', 'propColorSw', 'propColorTxt', dom.propColor.value);
      rebuildBlock(block.id);
      selectBlockById(block.id);
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }

  if (dom.propBg) {
    dom.propBg.addEventListener('input', () => {
      const block = getSelectedBlock();
      if (!block) return;
      updateBlock(block.id, { props: { bg: dom.propBg.value } });
      setColorChip('propBgBtn', 'propBgSw', 'propBgTxt', dom.propBg.value);
      rebuildBlock(block.id);
      selectBlockById(block.id);
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }

  if (dom.propAlpha) {
    dom.propAlpha.addEventListener('input', () => {
      const block = getSelectedBlock();
      if (!block) return;
      updateBlock(block.id, { props: { alpha: Number(dom.propAlpha.value) } });
      if (dom.propAlphaVal) dom.propAlphaVal.textContent = `${dom.propAlpha.value}%`;
      // Alpha solo afecta opacity — parche directo sin rebuild
      const el = dom.paper?.querySelector(`.block[data-id="${block.id}"]`);
      if (el) applyAlpha(el, Number(dom.propAlpha.value));
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }

  if (dom.propRequired) {
    dom.propRequired.addEventListener('change', () => {
      const block = getSelectedBlock();
      if (!block) return;
      updateBlock(block.id, { props: { required: dom.propRequired.checked } });
      // Solo toggle el tag de requerida
      const el = dom.paper?.querySelector(`.block[data-id="${block.id}"]`);
      if (el) toggleRequiredUI(el, getBlockById(block.id));
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }

  if (dom.propOptions) {
    // Permitir Enter y Backspace libremente — solo detener propagación para
    // que el keydown del builder (Delete = borrar bloque) no interfiera
    dom.propOptions.addEventListener('keydown', (e) => {
      e.stopPropagation();
    });

    dom.propOptions.addEventListener('input', () => {
      const block = getSelectedBlock();
      if (!block) return;
      if (!['q_radio', 'q_check', 'q_select'].includes(block.kind)) return;

      // Dividir por líneas pero NO filtrar vacías todavía —
      // el usuario puede estar en medio de escribir una nueva línea
      const lines = dom.propOptions.value.split(/\r?\n/);

      // Solo guardar las líneas que tienen contenido (sin trim agresivo)
      // pero preservar el estado del textarea tal cual
      const arr = lines.map((s) => s.trim()).filter((s) => s.length > 0);

      // Si no hay ninguna opción con contenido, no forzar nada —
      // dejar el bloque con las opciones anteriores hasta que el usuario escriba algo
      if (arr.length === 0) return;

      updateBlock(block.id, {
        h: null,
        props: { options: arr },
      });

      rebuildBlock(block.id);
      // No llamar selectBlockById aquí para no mover el foco del textarea
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });

    // Al perder el foco: si el textarea quedó vacío, restaurar las opciones actuales
    dom.propOptions.addEventListener('blur', () => {
      const block = getSelectedBlock();
      if (!block) return;
      if (!['q_radio', 'q_check', 'q_select'].includes(block.kind)) return;

      const arr = dom.propOptions.value
        .split(/\r?\n/)
        .map((s) => s.trim())
        .filter((s) => s.length > 0);

      if (arr.length === 0) {
        // Restaurar lo que tenía el bloque
        const current = block.props?.options;
        if (Array.isArray(current) && current.length > 0) {
          dom.propOptions.value = current.join('\n');
        } else {
          dom.propOptions.value = 'Opción 1';
          updateBlock(block.id, { props: { options: ['Opción 1'] } });
          rebuildBlock(block.id);
        }
      }
    });
  }

  if (dom.propOptColor) {
    dom.propOptColor.addEventListener('input', () => {
      const block = getSelectedBlock();
      if (!block) return;
      if (!['q_radio', 'q_check', 'q_select'].includes(block.kind)) return;
      updateBlock(block.id, { props: { optColor: dom.propOptColor.value } });
      setColorChip('propOptColorBtn', 'propOptColorSw', 'propOptColorTxt', dom.propOptColor.value);
      rebuildBlock(block.id);
      selectBlockById(block.id);
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }

  if (dom.propAlign) {
    dom.propAlign.addEventListener('click', (e) => {
      const btn = e.target.closest('button');
      if (!btn) return;
      const block = getSelectedBlock();
      if (!block) return;
      updateBlock(block.id, { props: { align: btn.dataset.align } });
      // Alineación: solo cambiar textAlign directamente
      const el = dom.paper?.querySelector(`.block[data-id="${block.id}"]`);
      if (el) el.style.textAlign = btn.dataset.align;
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    });
  }
}

export function pickImageForBlock(blockId) {
  const block = getBlockById(blockId);
  if (!block) return;

  const input = document.createElement('input');
  input.type = 'file';
  input.accept = 'image/*';

  input.onchange = () => {
    const file = input.files?.[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = () => {
      updateBlock(block.id, { props: { img: reader.result } });
      rebuildBlock(block.id);
      selectBlockById(block.id);
      window.builderAutosave?.();
      window.builderPersistSelected?.();
    };

    reader.readAsDataURL(file);
  };

  input.click();
}
