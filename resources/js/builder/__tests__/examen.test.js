import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { resumenExamen, revisarExamen } from '../examen';
import { cacheDom, renderBlockElement, renderCanvas } from '../render';
import { replaceState } from '../store';

/**
 * Paridad con App\Support\QuizChecklist.
 *
 * Mismo patron que parity.test.js: la fixture no la genera ninguno de los dos
 * lados, los dos la afirman. Cuando uno deriva falla solo su suite, y eso dice
 * que mitad se movio.
 */

function fixture(nombre) {
  return JSON.parse(readFileSync(resolve(process.cwd(), 'tests/fixtures', nombre), 'utf8'));
}

const casos = fixture('quiz-checklist.json');

describe('la revisión del examen coincide con App\\Support\\QuizChecklist', () => {
  it('la fixture no esta vacia', () => {
    expect(casos.length).toBeGreaterThan(10);
  });

  it.each(casos.map((c, i) => [i, c._nota, c]))('caso %i: %s', (_i, _nota, caso) => {
    // Se comparan las tres cosas que los dos lados tienen que producir igual.
    // El texto del mensaje se deja fuera a proposito: es copia visible y
    // cambiarlo no puede romper la paridad.
    const obtenido = revisarExamen(caso.blocks, caso.settings ?? null).map((a) => ({
      codigo: a.codigo,
      blockId: a.blockId,
      gravedad: a.gravedad,
    }));

    expect(obtenido).toEqual(caso.esperado);
  });
});

describe('cada aviso llega escrito para quien lo va a leer', () => {
  it.each(casos.map((c, i) => [i, c]))('caso %i', (_i, caso) => {
    revisarExamen(caso.blocks, caso.settings ?? null).forEach((av) => {
      expect(av.mensaje.trim()).not.toBe('');
      expect(av.mensaje).not.toContain('undefined');
      expect(av.mensaje).not.toContain('NaN');

      // En espanol y de cara a quien lo lee, no un codigo
      expect(av.mensaje).toMatch(/[a-záéíóúñ]{4,}/);
    });
  });
});

describe('resumenExamen', () => {
  it('cuenta las preguntas puntuadas y suma solo las que entran en la nota', () => {
    const blocks = [
      { id: 'a', kind: 'q_radio', props: { points: 4, correct: 'x', options: ['x'] } },
      { id: 'b', kind: 'q_text', props: { points: 6 } },
      { id: 'c', kind: 'q_text', props: {} },
      { id: 'd', kind: 'text', props: { points: 99 } },
    ];

    expect(resumenExamen(blocks, null)).toEqual({
      esExamen: true,
      preguntas: 2,
      puntos: 10,
      avisos: 0,
    });
  });

  it('una encuesta sin puntos no es un examen', () => {
    const blocks = [{ id: 'a', kind: 'q_text', props: { html: '¿Tu nombre?' } }];

    expect(resumenExamen(blocks, null).esExamen).toBe(false);
  });

  it('el ajuste explicito apaga el examen aunque haya preguntas puntuadas', () => {
    const blocks = [{ id: 'a', kind: 'q_radio', props: { points: 4, correct: 'x', options: ['x'] } }];

    expect(resumenExamen(blocks, { quiz: { enabled: false } }).esExamen).toBe(false);
  });

  // La pregunta puntuada y sin clave cuenta en el resumen pero no en los
  // puntos: es exactamente el caso que el aviso "sin clave" senala.
  it('la pregunta sin clave se cuenta pero no suma', () => {
    const blocks = [{ id: 'a', kind: 'q_radio', props: { points: 4, correct: '', options: ['x'] } }];

    const resumen = resumenExamen(blocks, null);

    expect(resumen.preguntas).toBe(1);
    expect(resumen.puntos).toBe(0);
    expect(resumen.avisos).toBe(1);
  });
});

/**
 * Lo que el examen deja ver sin abrir nada.
 *
 * Revisar 30 preguntas abriendo el inspector 30 veces es lo que estos dos
 * dibujos evitan, asi que se prueban: la marca del bloque y el chip de la
 * barra.
 */
describe('el examen se lee en la hoja y en la barra', () => {
  function montarEditor() {
    document.body.innerHTML = `
      <div class="builderApp">
        <button id="examenChip" hidden>
          <span id="examenTexto"></span><span id="examenAvisosChip"></span>
        </button>
        <div id="paper"></div>
        <div id="examenPanel" hidden>
          <p id="examenPanelResumen"></p>
          <div id="examenAvisos"></div>
        </div>
      </div>`;

    cacheDom();
  }

  function pregunta(props) {
    return { id: 'b1', kind: 'q_radio', x: 0, y: 0, w: 300, h: 120, props: { options: ['A', 'B'], ...props } };
  }

  function marcaDe(block) {
    montarEditor();

    return renderBlockElement(block).querySelector('[data-marca-puntos]');
  }

  it('la pregunta puntuada dibuja sus puntos', () => {
    const marca = marcaDe(pregunta({ html: '¿Cuál?', points: 10, correct: 'A' }));

    expect(marca?.textContent).toContain('10 pts');
    expect(marca?.textContent).not.toContain('sin clave');
  });

  it('la que tiene puntos y no clave lo dice ahi mismo', () => {
    const marca = marcaDe(pregunta({ html: '¿Cuál?', points: 10, correct: '' }));

    expect(marca?.textContent).toContain('10 pts');
    expect(marca?.textContent).toContain('sin clave');
  });

  // No esta mal: esta sin corregir, y la corrige una persona despues.
  it('el texto libre puntuado no reclama clave', () => {
    const marca = marcaDe({ id: 'b1', kind: 'q_textarea', x: 0, y: 0, w: 300, h: 120, props: { points: 8 } });

    expect(marca?.textContent).toContain('8 pts');
    expect(marca?.textContent).not.toContain('sin clave');
  });

  it('sin puntos no hay marca', () => {
    expect(marcaDe(pregunta({ html: '¿Cuál?', points: 0 }))).toBeNull();
  });

  it('el chip cuenta preguntas, puntos y avisos', () => {
    montarEditor();

    replaceState({
      v: 2,
      page: null,
      blocks: [
        { id: 'b1', kind: 'q_radio', x: 0, y: 0, w: 300, h: 120, props: { html: '¿Una?', options: ['A'], points: 10, correct: 'A' } },
        { id: 'b2', kind: 'q_radio', x: 0, y: 200, w: 300, h: 120, props: { html: '¿Otra?', options: ['A'], points: 5, correct: '' } },
      ],
    });

    renderCanvas();

    // La sin clave cuenta como pregunta pero no suma puntos: es justo lo que
    // el aviso senala, y el chip tiene que decir las dos cosas a la vez.
    expect(document.getElementById('examenChip').hidden).toBe(false);
    expect(document.getElementById('examenTexto').textContent).toBe('Examen · 2 preguntas · 10 pts');
    expect(document.getElementById('examenAvisosChip').textContent).toBe(' · 1 sin clave');
  });

  it('sin ninguna pregunta puntuada el chip no se enciende', () => {
    montarEditor();

    replaceState({
      v: 2,
      page: null,
      blocks: [{ id: 'b1', kind: 'q_text', x: 0, y: 0, w: 300, h: 120, props: { html: '¿Tu nombre?' } }],
    });

    renderCanvas();

    expect(document.getElementById('examenChip').hidden).toBe(true);
  });
});
