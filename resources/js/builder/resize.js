/**
 * Redimensionado desde las 8 manijas.
 *
 * Funcion pura: recibe la caja inicial y el desplazamiento del puntero, y
 * devuelve la caja nueva. No toca el DOM ni el store, asi que la aritmetica
 * —que es donde se cuelan los errores de signo— se puede testear sola.
 *
 * Las manijas siguen la brujula: nw, n, ne, e, se, s, sw, w.
 */

export const HANDLES = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];

export const HANDLE_CURSORS = {
  nw: 'nwse-resize', se: 'nwse-resize',
  ne: 'nesw-resize', sw: 'nesw-resize',
  n: 'ns-resize', s: 'ns-resize',
  e: 'ew-resize', w: 'ew-resize',
};

const MIN_W = 96;
const MIN_H = 40;

/**
 * @param {string} handle  una de HANDLES
 * @param {{x:number,y:number,w:number,h:number}} start  caja al empezar
 * @param {number} dx  desplazamiento del puntero, en unidades de hoja
 * @param {number} dy
 * @param {{minW?:number, minH?:number, keepRatio?:boolean}} opts
 * @returns {{x:number,y:number,w:number,h:number}}
 */
export function resizeBox(handle, start, dx, dy, opts = {}) {
  const minW = opts.minW ?? MIN_W;
  const minH = opts.minH ?? MIN_H;

  if (!HANDLES.includes(handle)) {
    return { ...start };
  }

  const mueveIzquierda = handle.includes('w');
  const mueveArriba = handle.includes('n');
  const tocaX = mueveIzquierda || handle.includes('e');
  const tocaY = mueveArriba || handle.includes('s');

  let { x, y, w, h } = start;

  if (tocaX) {
    w = mueveIzquierda ? start.w - dx : start.w + dx;
  }

  if (tocaY) {
    h = mueveArriba ? start.h - dy : start.h + dy;
  }

  // Shift en una esquina conserva la proporcion original
  if (opts.keepRatio && tocaX && tocaY && start.w > 0 && start.h > 0) {
    const ratio = start.w / start.h;

    // Manda el lado que mas crecio, para que el gesto siga al puntero
    if (Math.abs(w - start.w) >= Math.abs(h - start.h)) {
      h = w / ratio;
    } else {
      w = h * ratio;
    }
  }

  // Al topar el minimo, el borde OPUESTO al que se arrastra queda quieto
  if (w < minW) w = minW;
  if (h < minH) h = minH;

  if (mueveIzquierda) x = start.x + start.w - w;
  if (mueveArriba) y = start.y + start.h - h;

  // La hoja empieza en 0,0: no se redimensiona hacia afuera por arriba
  if (x < 0) {
    w += x;
    x = 0;
  }

  if (y < 0) {
    h += y;
    y = 0;
  }

  return {
    x: Math.round(x),
    y: Math.round(y),
    w: Math.round(Math.max(w, minW)),
    h: Math.round(Math.max(h, minH)),
  };
}
