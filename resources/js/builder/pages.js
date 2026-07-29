/**
 * Paginas de la encuesta.
 *
 * Un bloque pertenece a una pagina por su props.page (entero, 0 por defecto).
 * Se eligio eso en vez de reestructurar builder_state.blocks en un arbol de
 * paginas: es aditivo, no necesita migracion y no toca nada de lo que ya
 * depende de la lista plana —respuestas por block_id, validacion, CSV y
 * condiciones siguen funcionando sin enterarse.
 *
 * Gemelo de App\Support\SurveyPages.
 */

export function pageOf(block) {
  const n = Number(block?.props?.page);

  return Number.isInteger(n) && n >= 0 ? n : 0;
}

/** Cuantas paginas hay: siempre al menos una. */
export function pageCount(blocks) {
  return blocks.reduce((max, b) => Math.max(max, pageOf(b) + 1), 1);
}

export function blocksOfPage(blocks, page) {
  return blocks.filter((b) => pageOf(b) === page);
}

/**
 * Agrupa en paginas consecutivas, sin huecos.
 *
 * Si alguien borra todos los bloques de la pagina 1, la 2 pasa a ser la 1:
 * dejar una pagina vacia en el medio le mostraria al encuestado un paso en
 * blanco.
 *
 * @returns {Array<Array<object>>}
 */
export function groupIntoPages(blocks) {
  const usadas = [...new Set(blocks.map(pageOf))].sort((a, b) => a - b);

  if (!usadas.length) return [[]];

  return usadas.map((p) => blocksOfPage(blocks, p));
}

/**
 * Renumera para que las paginas queden 0..n-1 sin huecos.
 *
 * @returns {Array<{id: string, page: number}>} solo lo que cambia
 */
export function compactPages(blocks) {
  const usadas = [...new Set(blocks.map(pageOf))].sort((a, b) => a - b);
  const nuevo = new Map(usadas.map((p, i) => [p, i]));

  return blocks
    .filter((b) => nuevo.get(pageOf(b)) !== pageOf(b))
    .map((b) => ({ id: b.id, page: nuevo.get(pageOf(b)) }));
}
