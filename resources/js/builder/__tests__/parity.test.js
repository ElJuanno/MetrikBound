import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { resolveBoxStyleString } from '../styles';
import { pageSize, pageBackground } from '../page';

/**
 * Paridad con los resolvers PHP.
 *
 * Los archivos de tests/fixtures los leen ESTE test y su gemelo en PHP
 * (tests/Feature/ResolverParityTest.php). Ninguno de los dos genera el
 * esperado: los dos lo comparan contra el mismo archivo, asi que si un lado
 * cambia de comportamiento, su test falla y el otro sigue verde. Eso apunta
 * exactamente a cual de los dos derivo.
 */

function fixture(nombre) {
  return JSON.parse(readFileSync(resolve(process.cwd(), 'tests/fixtures', nombre), 'utf8'));
}

describe('estilos de bloque coinciden con App\\Support\\BlockStyles', () => {
  const casos = fixture('block-styles.json');

  it('la fixture no esta vacia', () => {
    expect(casos.length).toBeGreaterThan(10);
  });

  it.each(casos.map((c, i) => [i, c]))('caso %i: %j', (_i, caso) => {
    expect(resolveBoxStyleString(caso.props, caso.kind ?? null)).toBe(caso.esperado);
  });
});

describe('hoja coincide con App\\Support\\PageStyles', () => {
  const casos = fixture('page-styles.json');

  it.each(casos.map((c, i) => [i, c]))('caso %i: %j', (_i, caso) => {
    const { w, h } = pageSize(caso.page);

    expect(`${w}x${h}`).toBe(caso.tamano);
    expect(pageBackground(caso.page)).toBe(caso.fondo);
  });
});
