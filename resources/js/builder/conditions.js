/**
 * Lógica condicional: mostrar u ocultar un bloque según una respuesta previa.
 *
 * MetrikBound no tiene secciones, así que "saltar a la sección Y" no aplica.
 * En un lienzo lo que encaja es condicionar la visibilidad de cada bloque.
 *
 * La condición vive en props.condition del bloque:
 *   { blockId, operator, value }
 *
 * Gemelo de App\Support\ConditionEvaluator. Los casos compartidos están en
 * tests/fixtures/conditions.json y los asserta este lado y el de PHP.
 */

export const OPERATORS = {
  equals: 'es igual a',
  not_equals: 'no es igual a',
  contains: 'contiene',
  greater: 'es mayor que',
  less: 'es menor que',
  answered: 'tiene respuesta',
  empty: 'está vacía',
};

function vacio(valor) {
  if (valor === null || valor === undefined) return true;
  if (Array.isArray(valor)) return valor.filter((v) => v !== null && v !== '').length === 0;

  return String(valor).trim() === '';
}

/** Las casillas y la matriz llegan como lista; se comparan por pertenencia. */
function lista(valor) {
  if (Array.isArray(valor)) return valor.map(String);

  if (typeof valor === 'string' && valor.startsWith('[')) {
    try {
      const p = JSON.parse(valor);
      if (Array.isArray(p)) return p.map(String);
    } catch {
      /* no era JSON: se trata como escalar */
    }
  }

  return [String(valor)];
}

/**
 * Evalúa una condición contra las respuestas actuales.
 *
 * @param {{blockId: string, operator: string, value?: string}} condicion
 * @param {Record<string, any>} respuestas  blockId => valor
 */
export function evaluate(condicion, respuestas) {
  if (!condicion || !condicion.blockId || !condicion.operator) return true;

  const valor = respuestas?.[condicion.blockId];
  const esperado = condicion.value ?? '';

  switch (condicion.operator) {
    case 'answered':
      return !vacio(valor);

    case 'empty':
      return vacio(valor);

    case 'equals':
      return !vacio(valor) && lista(valor).includes(String(esperado));

    case 'not_equals':
      // Sin responder todavía no contradice nada: se muestra
      return vacio(valor) || !lista(valor).includes(String(esperado));

    case 'contains':
      return !vacio(valor)
        && lista(valor).some((v) => v.toLowerCase().includes(String(esperado).toLowerCase()));

    case 'greater':
      return !vacio(valor) && Number(valor) > Number(esperado);

    case 'less':
      return !vacio(valor) && Number(valor) < Number(esperado);

    default:
      // Un operador desconocido no debe esconder contenido
      return true;
  }
}

/** Un bloque sin condición siempre se ve. */
export function isVisible(block, respuestas) {
  return evaluate(block?.props?.condition, respuestas);
}

/**
 * Ids de los bloques visibles con las respuestas dadas.
 *
 * Una sola pasada: no se encadenan condiciones sobre condiciones a propósito,
 * porque encadenar abre la puerta a ciclos y a reglas imposibles de depurar.
 */
export function visibleIds(blocks, respuestas) {
  return blocks.filter((b) => isVisible(b, respuestas)).map((b) => b.id);
}
