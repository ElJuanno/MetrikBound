import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { evaluate, isVisible, visibleIds } from '../conditions';

const casos = JSON.parse(
  readFileSync(resolve(process.cwd(), 'tests/fixtures/conditions.json'), 'utf8')
);

describe('evaluador de condiciones (fixture compartida con PHP)', () => {
  it.each(casos.map((c) => [c.caso, c]))('%s', (_n, caso) => {
    expect(evaluate(caso.condicion, caso.respuestas)).toBe(caso.visible);
  });
});

describe('visibilidad de bloques', () => {
  const bloques = [
    { id: 'a', props: {} },
    { id: 'b', props: { condition: { blockId: 'a', operator: 'equals', value: 'Sí' } } },
    { id: 'c', props: { condition: { blockId: 'a', operator: 'equals', value: 'No' } } },
  ];

  it('un bloque sin condicion siempre se ve', () => {
    expect(isVisible(bloques[0], {})).toBe(true);
  });

  it('muestra solo la rama que corresponde', () => {
    expect(visibleIds(bloques, { a: 'Sí' })).toEqual(['a', 'b']);
    expect(visibleIds(bloques, { a: 'No' })).toEqual(['a', 'c']);
  });

  it('sin respuesta no muestra ninguna rama de igualdad', () => {
    expect(visibleIds(bloques, {})).toEqual(['a']);
  });
});
