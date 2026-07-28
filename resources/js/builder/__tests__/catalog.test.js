import { describe, expect, it } from 'vitest';
import { PALETTE, allPaletteEntries } from '../catalog';
import { BLOCK_DEFAULTS } from '../config';
import { createBlockModel } from '../blocks';
import { renderBlockElement } from '../render';

/**
 * La paleta se genera desde el catalogo y la miniatura la dibuja el mismo
 * renderizador del lienzo. Si una entrada apunta a un kind inexistente o su
 * renderizador revienta, la tarjeta sale vacia y no lo nota nadie hasta que
 * alguien mira la pantalla. Eso ya paso una vez.
 */

const entradas = allPaletteEntries();

describe('catalogo de la paleta', () => {
  it('tiene entradas en las tres pestanas', () => {
    expect(Object.keys(PALETTE)).toEqual(expect.arrayContaining(['text', 'questions', 'media']));
    expect(entradas.length).toBeGreaterThan(40);
  });

  it('cada entrada apunta a un kind declarado en BLOCK_DEFAULTS', () => {
    const huerfanas = entradas.filter((e) => !BLOCK_DEFAULTS[e.kind]).map((e) => e.kind);

    expect(huerfanas).toEqual([]);
  });

  it('cada entrada tiene etiqueta', () => {
    expect(entradas.filter((e) => !e.label).map((e) => e.kind)).toEqual([]);
  });
});

describe('renderizado de cada entrada', () => {
  it.each(entradas.map((e) => [`${e.kind} (${e.label})`, e]))('%s se dibuja', (_nombre, entrada) => {
    const modelo = createBlockModel(entrada.kind, 0, 0);

    if (entrada.preset) Object.assign(modelo.props, entrada.preset);

    const nodo = renderBlockElement(modelo);
    document.body.appendChild(nodo);

    // Umbral bajo a proposito: solo detecta el render vacio, no juzga el diseno
    expect(nodo.innerHTML.trim().length).toBeGreaterThan(40);

    nodo.remove();
  });
});

describe('bloques de pregunta', () => {
  const preguntas = Object.keys(BLOCK_DEFAULTS).filter((k) => BLOCK_DEFAULTS[k].kind.startsWith('q_'));

  it('todos exponen la etiqueta editable y la marca de requerido', () => {
    const sinEstructura = [];

    for (const kind of preguntas) {
      const nodo = renderBlockElement(createBlockModel(kind, 0, 0));

      if (!nodo.querySelector('.qLabel') || !nodo.querySelector('[data-req]')) {
        sinEstructura.push(kind);
      }
    }

    expect(sinEstructura).toEqual([]);
  });
});
