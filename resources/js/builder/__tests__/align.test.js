import { describe, expect, it } from 'vitest';
import { align, bounds, distribute } from '../align';

/**
 * Alinear y distribuir son aritmetica pura, y es justo el tipo de codigo donde
 * un signo cambiado pasa desapercibido: el resultado "se ve casi bien".
 */

const b = (id, x, y, w = 100, h = 50) => ({ id, x, y, w, h });

describe('caja envolvente', () => {
  it('cubre a todos los bloques', () => {
    expect(bounds([b('a', 0, 0, 100, 50), b('c', 200, 100, 50, 20)])).toEqual({
      x1: 0, y1: 0, x2: 250, y2: 120, cx: 125, cy: 60,
    });
  });

  it('devuelve null sin bloques', () => {
    expect(bounds([])).toBeNull();
  });
});

describe('alinear', () => {
  const grupo = [b('a', 10, 10, 100, 50), b('b', 200, 80, 60, 30)];

  it('no hace nada con menos de dos bloques', () => {
    expect(align([b('a', 0, 0)], 'left')).toEqual([]);
  });

  it('a la izquierda usa el borde izquierdo del grupo', () => {
    expect(align(grupo, 'left')).toEqual([{ id: 'b', x: 10 }]);
  });

  it('a la derecha alinea los bordes derechos', () => {
    // el grupo termina en 260; 'a' mide 100 -> x = 160
    expect(align(grupo, 'right')).toEqual([{ id: 'a', x: 160 }]);
  });

  it('centrado usa el centro del grupo, no el de la hoja', () => {
    // centro = (10 + 260) / 2 = 135
    expect(align(grupo, 'center')).toEqual([
      { id: 'a', x: 85 },
      { id: 'b', x: 105 },
    ]);
  });

  it('arriba y abajo trabajan sobre el eje vertical', () => {
    expect(align(grupo, 'top')).toEqual([{ id: 'b', y: 10 }]);
    expect(align(grupo, 'bottom')).toEqual([{ id: 'a', y: 60 }]);
  });

  it('solo devuelve los bloques que se mueven', () => {
    const yaAlineados = [b('a', 40, 0), b('b', 40, 80)];
    expect(align(yaAlineados, 'left')).toEqual([]);
  });

  it('ignora un modo desconocido', () => {
    expect(align(grupo, 'diagonal')).toEqual([]);
  });
});

describe('distribuir', () => {
  it('necesita al menos tres bloques', () => {
    expect(distribute([b('a', 0, 0), b('b', 100, 0)], 'horizontal')).toEqual([]);
  });

  it('deja huecos iguales y no mueve los extremos', () => {
    // tres de 100 entre x=0 y x=500: ocupan 300, quedan 200 en 2 huecos = 100
    const cambios = distribute([b('a', 0, 0), b('b', 130, 0), b('c', 400, 0)], 'horizontal');

    expect(cambios).toEqual([{ id: 'b', x: 200 }]);
  });

  it('reparte el espacio libre y no los centros', () => {
    // anchos distintos: 50, 200, 50 entre 0 y 600. Libre = 600-300 = 300 -> 150
    const cambios = distribute(
      [b('a', 0, 0, 50), b('b', 100, 0, 200), b('c', 550, 0, 50)],
      'horizontal'
    );

    expect(cambios).toEqual([{ id: 'b', x: 200 }]);
  });

  it('funciona en vertical', () => {
    const cambios = distribute(
      [b('a', 0, 0, 100, 40), b('b', 0, 50, 100, 40), b('c', 0, 300, 100, 40)],
      'vertical'
    );

    expect(cambios).toEqual([{ id: 'b', y: 150 }]);
  });

  it('ordena por posicion, no por el orden recibido', () => {
    const desordenado = [b('c', 400, 0), b('a', 0, 0), b('b', 130, 0)];

    expect(distribute(desordenado, 'horizontal')).toEqual([{ id: 'b', x: 200 }]);
  });
});
