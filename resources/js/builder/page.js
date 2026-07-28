import { PRESETS_MM, DEFAULT_PAGE_STATE } from './config';

/**
 * Resolver de la hoja: tamano, orientacion, margenes y fondo.
 *
 * Gemelo de App\Support\PageStyles. El estado de hoja se guardaba en
 * builder_state desde el principio pero no lo leia nadie: la hoja estaba fija
 * en 794x1123 tanto en el editor como en la encuesta publica.
 *
 * Cualquier cambio aca debe replicarse en app/Support/PageStyles.php.
 */

// 96 dpi: 1mm = 96/25.4 px. A4 (210x297mm) da 794x1123, que es exactamente
// el tamano que estaba hardcodeado.
const PX_POR_MM = 96 / 25.4;

export function mmAPx(mm) {
  return Math.round(Number(mm || 0) * PX_POR_MM);
}

/** @returns {{wMm:number,hMm:number,w:number,h:number}} */
export function pageSize(page) {
  const estado = page || DEFAULT_PAGE_STATE;
  const preset = PRESETS_MM[estado.preset] || PRESETS_MM.a4;

  let wMm = Number(estado.w) || preset.w;
  let hMm = Number(estado.h) || preset.h;

  // El preset manda: w/h guardados solo valen si el preset es 'custom'
  if (estado.preset !== 'custom') {
    wMm = preset.w;
    hMm = preset.h;
  }

  if (estado.ori === 'landscape') {
    [wMm, hMm] = [hMm, wMm];
  }

  return { wMm, hMm, w: mmAPx(wMm), h: mmAPx(hMm) };
}

export function pageBackground(page) {
  const bg = (page || DEFAULT_PAGE_STATE).bg || {};
  const c1 = bg.c1 || '#ffffff';

  if (bg.type === 'gradient' && bg.c2) {
    return `linear-gradient(${bg.dir || '135deg'}, ${c1}, ${bg.c2})`;
  }

  return c1;
}

export function pageMargins(page) {
  const m = (page || DEFAULT_PAGE_STATE).margins || {};

  return {
    top: mmAPx(m.top ?? 20),
    right: mmAPx(m.right ?? 20),
    bottom: mmAPx(m.bottom ?? 20),
    left: mmAPx(m.left ?? 20),
  };
}

/**
 * Aplica la hoja al elemento del lienzo. Los margenes se dibujan como guia
 * punteada, no como padding: los bloques se posicionan en absoluto y no deben
 * desplazarse al cambiar el margen.
 */
export function applyPageToPaper(paper, page) {
  if (!paper) return;

  const { w, h } = pageSize(page);
  const m = pageMargins(page);

  paper.style.width = `${w}px`;
  paper.style.minHeight = `${h}px`;
  paper.style.background = pageBackground(page);

  paper.style.setProperty('--margin-top', `${m.top}px`);
  paper.style.setProperty('--margin-right', `${m.right}px`);
  paper.style.setProperty('--margin-bottom', `${m.bottom}px`);
  paper.style.setProperty('--margin-left', `${m.left}px`);
}
