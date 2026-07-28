import { describe, expect, it } from 'vitest';
import { HANDLES, resizeBox } from '../resize';

/**
 * El redimensionado por esquinas es donde se cuelan los errores de signo: una
 * manija del oeste que suma en vez de restar mueve el bloque en lugar de
 * agrandarlo, y a simple vista "casi funciona".
 */

const caja = { x: 100, y: 100, w: 200, h: 100 };

describe('manijas', () => {
  it('son las ocho de la brujula', () => {
    expect(HANDLES).toHaveLength(8);
    expect(HANDLES).toEqual(expect.arrayContaining(['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w']));
  });

  it('una manija desconocida no toca la caja', () => {
    expect(resizeBox('centro', caja, 50, 50)).toEqual(caja);
  });
});

describe('bordes', () => {
  it('el este solo cambia el ancho', () => {
    expect(resizeBox('e', caja, 60, 999)).toEqual({ x: 100, y: 100, w: 260, h: 100 });
  });

  it('el sur solo cambia el alto', () => {
    expect(resizeBox('s', caja, 999, 40)).toEqual({ x: 100, y: 100, w: 200, h: 140 });
  });

  it('el oeste mueve x y cambia el ancho en sentido contrario', () => {
    // arrastrar 50 a la derecha achica 50 y corre el bloque
    expect(resizeBox('w', caja, 50, 0)).toEqual({ x: 150, y: 100, w: 150, h: 100 });
  });

  it('el norte mueve y hacia arriba al agrandar', () => {
    expect(resizeBox('n', caja, 0, -30)).toEqual({ x: 100, y: 70, w: 200, h: 130 });
  });
});

describe('esquinas', () => {
  it('la sureste crece en los dos ejes sin mover el origen', () => {
    expect(resizeBox('se', caja, 40, 20)).toEqual({ x: 100, y: 100, w: 240, h: 120 });
  });

  it('la noroeste mueve origen y tamano a la vez', () => {
    expect(resizeBox('nw', caja, -20, -10)).toEqual({ x: 80, y: 90, w: 220, h: 110 });
  });

  it('la noreste mueve solo y', () => {
    expect(resizeBox('ne', caja, 30, -10)).toEqual({ x: 100, y: 90, w: 230, h: 110 });
  });
});

describe('minimos', () => {
  it('no baja del minimo por mas que se arrastre', () => {
    const r = resizeBox('se', caja, -9999, -9999);

    expect(r.w).toBe(96);
    expect(r.h).toBe(40);
  });

  it('al topar el minimo desde el oeste, el borde derecho queda quieto', () => {
    const r = resizeBox('w', caja, 9999);

    // derecha original = 300; con ancho minimo 96 -> x = 204
    expect(r.x + r.w).toBe(300);
    expect(r.w).toBe(96);
  });

  it('al topar el minimo desde el norte, el borde inferior queda quieto', () => {
    const r = resizeBox('n', caja, 0, 9999);

    expect(r.y + r.h).toBe(200);
    expect(r.h).toBe(40);
  });

  it('respeta minimos personalizados', () => {
    const r = resizeBox('se', caja, -9999, -9999, { minW: 150, minH: 80 });

    expect(r).toMatchObject({ w: 150, h: 80 });
  });
});

describe('proporcion con shift', () => {
  it('mantiene la relacion original en una esquina', () => {
    // 200x100 = 2:1; al llevar el ancho a 300 el alto debe ir a 150
    const r = resizeBox('se', caja, 100, 5, { keepRatio: true });

    expect(r.w / r.h).toBeCloseTo(2, 5);
    expect(r).toMatchObject({ w: 300, h: 150 });
  });

  it('manda el eje que mas se movio', () => {
    const r = resizeBox('se', caja, 5, 100, { keepRatio: true });

    expect(r).toMatchObject({ w: 400, h: 200 });
  });

  it('no aplica proporcion en los bordes rectos', () => {
    const r = resizeBox('e', caja, 100, 0, { keepRatio: true });

    expect(r.h).toBe(100);
  });
});

describe('limites de la hoja', () => {
  it('no se redimensiona hacia afuera por la izquierda', () => {
    const r = resizeBox('w', { x: 10, y: 100, w: 200, h: 100 }, -500, 0);

    expect(r.x).toBe(0);
    expect(r.x + r.w).toBe(210);
  });

  it('no se redimensiona hacia afuera por arriba', () => {
    const r = resizeBox('n', { x: 100, y: 10, w: 200, h: 100 }, 0, -500);

    expect(r.y).toBe(0);
    expect(r.y + r.h).toBe(110);
  });
});
