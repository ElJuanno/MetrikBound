import { describe, expect, it, beforeEach } from 'vitest';
import {
  addBlockToStore,
  canRedo,
  canUndo,
  getBlocks,
  pushHistory,
  redo,
  removeBlock,
  replaceState,
  resetHistory,
  undo,
  updateBlock,
} from '../store';

/**
 * Historial del editor.
 *
 * Estas comprobaciones se venian escribiendo a mano en cada sesion y
 * borrandose despues. Aca quedan: el historial es la unica red de seguridad
 * del editor, porque Supr borra un bloque en el acto.
 */

function bloque(id, x = 0) {
  return { id, kind: 'title', x, y: 0, w: 100, h: 40, z: 1, props: { html: id } };
}

function estadoCon(...ids) {
  replaceState({ v: 2, page: null, blocks: ids.map((id) => bloque(id)) });
  resetHistory();
}

describe('historial', () => {
  beforeEach(() => estadoCon('a'));

  it('arranca sin nada que deshacer ni rehacer', () => {
    expect(canUndo()).toBe(false);
    expect(canRedo()).toBe(false);
  });

  it('deshace y rehace el alta de un bloque', () => {
    pushHistory('add', true);
    addBlockToStore(bloque('b'));
    expect(getBlocks()).toHaveLength(2);

    expect(undo()).toBe(true);
    expect(getBlocks()).toHaveLength(1);

    expect(redo()).toBe(true);
    expect(getBlocks()).toHaveLength(2);
  });

  it('deshace un movimiento', () => {
    pushHistory('move', true);
    updateBlock('a', { x: 999 });
    expect(getBlocks()[0].x).toBe(999);

    undo();
    expect(getBlocks()[0].x).toBe(0);
  });

  it('recupera un bloque borrado', () => {
    pushHistory('delete', true);
    removeBlock('a');
    expect(getBlocks()).toHaveLength(0);

    undo();
    expect(getBlocks()).toHaveLength(1);
  });

  it('agrupa una rafaga de tecleo en un solo paso', () => {
    // Tres pulsaciones seguidas con la misma etiqueta = un paso
    for (const texto of ['h', 'ho', 'hol']) {
      pushHistory('text');
      updateBlock('a', { props: { html: texto } });
    }

    undo();

    expect(getBlocks()[0].props.html).toBe('a');
    expect(canUndo()).toBe(false);
  });

  it('no agrupa cuando se fuerza el paso', () => {
    pushHistory('text', true);
    updateBlock('a', { props: { html: 'uno' } });
    pushHistory('text', true);
    updateBlock('a', { props: { html: 'dos' } });

    undo();
    expect(getBlocks()[0].props.html).toBe('uno');
    undo();
    expect(getBlocks()[0].props.html).toBe('a');
  });

  it('un cambio nuevo descarta el rehacer pendiente', () => {
    pushHistory('move', true);
    updateBlock('a', { x: 1 });
    undo();
    expect(canRedo()).toBe(true);

    pushHistory('move', true);
    updateBlock('a', { x: 2 });
    expect(canRedo()).toBe(false);
  });

  it('no crece sin limite', () => {
    for (let i = 0; i < 80; i++) {
      pushHistory(`paso${i}`, true);
      updateBlock('a', { x: i });
    }

    let pasos = 0;
    while (undo()) pasos++;

    expect(pasos).toBeLessThanOrEqual(60);
  });

  it('undo y redo devuelven false cuando no hay nada', () => {
    expect(undo()).toBe(false);
    expect(redo()).toBe(false);
  });
});
