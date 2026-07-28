/**
 * Alinear y distribuir.
 *
 * Funciones puras: reciben bloques y devuelven las posiciones nuevas. No tocan
 * el store ni el DOM, asi que se pueden testear sin navegador y el que aplica
 * los cambios decide como registrarlos en el historial.
 *
 * Cada bloque de entrada necesita { id, x, y, w, h }.
 */

function ancho(b) {
  return Number(b.w) || 0;
}

function alto(b) {
  // Un bloque sin alto fija su tamaño al contenido; para alinear se usa lo
  // medido en pantalla si viene, y si no un valor razonable.
  return Number(b.h) || Number(b.measuredH) || 0;
}

/** Caja que envuelve a todos los bloques. */
export function bounds(blocks) {
  if (!blocks.length) return null;

  const x1 = Math.min(...blocks.map((b) => b.x));
  const y1 = Math.min(...blocks.map((b) => b.y));
  const x2 = Math.max(...blocks.map((b) => b.x + ancho(b)));
  const y2 = Math.max(...blocks.map((b) => b.y + alto(b)));

  return { x1, y1, x2, y2, cx: (x1 + x2) / 2, cy: (y1 + y2) / 2 };
}

/**
 * Alinea contra la caja envolvente del grupo.
 *
 * @param {string} modo  left|center|right|top|middle|bottom
 * @returns {Array<{id: string, x?: number, y?: number}>} solo lo que cambia
 */
export function align(blocks, modo) {
  if (blocks.length < 2) return [];

  const caja = bounds(blocks);
  const cambios = [];

  for (const b of blocks) {
    const nuevo = {};

    switch (modo) {
      case 'left':
        nuevo.x = caja.x1;
        break;
      case 'center':
        nuevo.x = Math.round(caja.cx - ancho(b) / 2);
        break;
      case 'right':
        nuevo.x = caja.x2 - ancho(b);
        break;
      case 'top':
        nuevo.y = caja.y1;
        break;
      case 'middle':
        nuevo.y = Math.round(caja.cy - alto(b) / 2);
        break;
      case 'bottom':
        nuevo.y = caja.y2 - alto(b);
        break;
      default:
        return [];
    }

    const cambio = {};
    if (nuevo.x !== undefined && nuevo.x !== b.x) cambio.x = nuevo.x;
    if (nuevo.y !== undefined && nuevo.y !== b.y) cambio.y = nuevo.y;

    if (Object.keys(cambio).length) cambios.push({ id: b.id, ...cambio });
  }

  return cambios;
}

/**
 * Reparte el espacio entre el primero y el ultimo dejando huecos iguales.
 *
 * Se distribuye el ESPACIO LIBRE, no los centros: con bloques de distinto
 * tamaño, repartir centros deja huecos visualmente desparejos.
 *
 * @param {string} eje  horizontal|vertical
 */
export function distribute(blocks, eje) {
  if (blocks.length < 3) return [];

  const horizontal = eje === 'horizontal';
  const medida = horizontal ? ancho : alto;
  const coord = horizontal ? 'x' : 'y';

  const orden = [...blocks].sort((a, b) => a[coord] - b[coord]);

  const inicio = orden[0][coord];
  const ultimo = orden[orden.length - 1];
  const fin = ultimo[coord] + medida(ultimo);

  const ocupado = orden.reduce((suma, b) => suma + medida(b), 0);
  const hueco = (fin - inicio - ocupado) / (orden.length - 1);

  const cambios = [];
  let cursor = inicio;

  orden.forEach((b, i) => {
    // Los extremos no se mueven
    if (i > 0 && i < orden.length - 1) {
      const valor = Math.round(cursor);
      if (valor !== b[coord]) cambios.push({ id: b.id, [coord]: valor });
    }

    cursor += medida(b) + hueco;
  });

  return cambios;
}

export const ALIGN_MODES = ['left', 'center', 'right', 'top', 'middle', 'bottom'];
