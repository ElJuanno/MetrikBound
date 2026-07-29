import { describe, expect, it } from 'vitest';
import {
  blocksOfPage, compactPages, groupIntoPages, nextNonEmpty,
  nonEmptyPages, pageCount, pageOf, resolveCurrentPage,
} from '../pages';

const b = (id, page) => ({ id, props: page === undefined ? {} : { page } });

describe('pagina de un bloque', () => {
  it('sin props.page cae en la primera', () => {
    expect(pageOf(b('a'))).toBe(0);
    expect(pageOf({})).toBe(0);
    expect(pageOf(null)).toBe(0);
  });

  it('ignora valores invalidos en vez de romper', () => {
    expect(pageOf(b('a', -3))).toBe(0);
    expect(pageOf(b('a', 'dos'))).toBe(0);
    expect(pageOf(b('a', 1.5))).toBe(0);
  });

  it('respeta un entero valido', () => {
    expect(pageOf(b('a', 2))).toBe(2);
  });
});

describe('cantidad de paginas', () => {
  it('siempre hay al menos una, incluso sin bloques', () => {
    expect(pageCount([])).toBe(1);
  });

  it('una encuesta vieja sin props.page tiene una sola', () => {
    expect(pageCount([b('a'), b('b')])).toBe(1);
  });

  it('cuenta hasta la mayor', () => {
    expect(pageCount([b('a', 0), b('b', 2)])).toBe(3);
  });
});

describe('bloques por pagina', () => {
  const blocks = [b('a', 0), b('b', 1), b('c'), b('d', 1)];

  it('agrupa por indice', () => {
    expect(blocksOfPage(blocks, 0).map((x) => x.id)).toEqual(['a', 'c']);
    expect(blocksOfPage(blocks, 1).map((x) => x.id)).toEqual(['b', 'd']);
  });

  it('una pagina inexistente da vacio', () => {
    expect(blocksOfPage(blocks, 9)).toEqual([]);
  });
});

describe('agrupar sin huecos', () => {
  it('salta las paginas vacias en vez de mostrar un paso en blanco', () => {
    // no hay nada en la 1: el resultado tiene dos grupos, no tres
    const grupos = groupIntoPages([b('a', 0), b('b', 2)]);

    expect(grupos).toHaveLength(2);
    expect(grupos[1].map((x) => x.id)).toEqual(['b']);
  });

  it('sin bloques devuelve una pagina vacia', () => {
    expect(groupIntoPages([])).toEqual([[]]);
  });
});

describe('renumerar', () => {
  it('deja las paginas consecutivas desde cero', () => {
    expect(compactPages([b('a', 0), b('b', 2), b('c', 5)])).toEqual([
      { id: 'b', page: 1 },
      { id: 'c', page: 2 },
    ]);
  });

  it('no devuelve nada si ya estan compactas', () => {
    expect(compactPages([b('a', 0), b('b', 1)])).toEqual([]);
  });
});

describe('paginas con contenido (condiciones + paginas)', () => {
  const bloques = [
    { id: 'a', props: { page: 0 } },
    { id: 'b', props: { page: 1 } },
    { id: 'c', props: { page: 1 } },
    { id: 'd', props: { page: 2 } },
  ];

  const todosVisibles = () => true;

  it('con todo visible, todas las paginas cuentan', () => {
    expect(nonEmptyPages(bloques, todosVisibles)).toEqual([0, 1, 2]);
  });

  it('una pagina cuyos bloques se escondieron desaparece', () => {
    // se esconden b y c, que son toda la pagina 1
    const visible = (x) => !['b', 'c'].includes(x.id);

    expect(nonEmptyPages(bloques, visible)).toEqual([0, 2]);
  });

  it('alcanza un bloque visible para que la pagina siga contando', () => {
    const visible = (x) => x.id !== 'b';

    expect(nonEmptyPages(bloques, visible)).toEqual([0, 1, 2]);
  });

  it('salta la pagina vacia al avanzar', () => {
    expect(nextNonEmpty([0, 2], 0, 1)).toBe(2);
    expect(nextNonEmpty([0, 2], 2, -1)).toBe(0);
  });

  it('devuelve null cuando no hay hacia donde ir', () => {
    expect(nextNonEmpty([0, 2], 2, 1)).toBeNull();
    expect(nextNonEmpty([0, 2], 0, -1)).toBeNull();
  });

  it('se queda donde esta si la pagina sigue teniendo contenido', () => {
    expect(resolveCurrentPage([0, 1, 2], 1)).toBe(1);
  });

  it('si la pagina actual se vacio, avanza a la siguiente con contenido', () => {
    expect(resolveCurrentPage([0, 2], 1)).toBe(2);
  });

  it('si no hay siguiente, retrocede', () => {
    expect(resolveCurrentPage([0, 1], 2)).toBe(1);
  });

  it('sin ninguna pagina activa no rompe', () => {
    expect(resolveCurrentPage([], 3)).toBe(0);
  });
});
