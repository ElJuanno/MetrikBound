import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import {
    GUION,
    CICLOS_MAXIMOS,
    iniciarPortada,
    iniciarGuion,
    iniciarPasos,
    prepararOdometro,
    rodar,
} from '../portada.js';

vi.mock('../bootstrap', () => ({}));
vi.mock('alpinejs', () => ({ default: { start() {} } }));

const { cargarPortada } = await import('../app.js');

/*
 * La portada en pequeno: el mismo markup que welcome.blade.php en lo que
 * portada.js toca.
 */
const HTML = `
<main data-portada>
  <p><span class="portada-odometro">11</span> plantillas listas · <span class="portada-odometro">52</span> tipos de bloque</p>
  <div class="portada-editor" data-portada-guion aria-hidden="true">
    <span class="portada-estado"><i></i><span data-portada-estado>Guardado</span></span>
    <div class="portada-seleccion"><span class="portada-medida"><b data-portada-x>x 20</b> · w 62%</span></div>
    <span class="portada-escribe">Que los envíos lleguen antes.</span>
  </div>
  <div data-portada-pasos>
    <div class="portada-indice">
      <a href="#paso-disena" class="portada-pestana">Diseña.</a>
      <a href="#paso-califica" class="portada-pestana">Califica.</a>
      <a href="#paso-entiende" class="portada-pestana">Entiende.</a>
    </div>
    <div class="portada-escenario">
      <figure id="paso-disena" class="portada-paso"></figure>
      <figure id="paso-califica" class="portada-paso"></figure>
      <figure id="paso-entiende" class="portada-paso"></figure>
    </div>
  </div>
</main>`;

function crearEntorno({ reducido = false, conObservador = true } = {}) {
    const vigilados = new Set();
    let callback = null;

    class ObservadorFalso {
        constructor(cb) { callback = cb; }
        observe(el) { vigilados.add(el); }
        unobserve(el) { vigilados.delete(el); }
        disconnect() { vigilados.clear(); }
    }

    const win = {
        matchMedia: (q) => ({ matches: reducido && q.includes('reduce') }),
        setTimeout: (fn, ms) => setTimeout(fn, ms),
        clearTimeout: (t) => clearTimeout(t),
        requestAnimationFrame: (fn) => setTimeout(() => fn(Date.now()), 16),
        cancelAnimationFrame: (t) => clearTimeout(t),
        performance: { now: () => 1234 },
    };
    if (conObservador) win.IntersectionObserver = ObservadorFalso;

    const ver = (el, si = true) => callback([{ target: el, isIntersecting: si }]);
    return { win, ver, vigilados };
}

const editor = () => document.querySelector('[data-portada-guion]');
const escribe = () => document.querySelector('.portada-escribe');

beforeEach(() => {
    vi.useFakeTimers();
    document.body.innerHTML = HTML;
});

afterEach(() => {
    vi.useRealTimers();
});

const duracionCiclo = GUION.reduce((t, [, ms]) => t + ms, 0);

describe('sin movimiento', () => {
    it('con menos movimiento pedido no arranca el guion ni el odometro', () => {
        const { win } = crearEntorno({ reducido: true });
        const r = iniciarPortada(document, win);

        expect(r.guion).toBeNull();
        expect(editor().hasAttribute('data-guion')).toBe(false);
        expect(editor().dataset.estado).toBeUndefined();
        expect(document.querySelector('.portada-odometro').textContent).toBe('11');
        expect(escribe().textContent).toBe('Que los envíos lleguen antes.');
    });

    it('con menos movimiento las pestanas funcionan, pero no avanzan solas', () => {
        const { win } = crearEntorno({ reducido: true });
        const { pasos } = iniciarPortada(document, win);
        const raiz = document.querySelector('[data-portada-pasos]');

        expect(pasos).not.toBeNull();
        expect(raiz.classList.contains('es-pestanas')).toBe(true);
        expect(raiz.classList.contains('autoavance')).toBe(false);
        expect(document.querySelectorAll('.portada-paso.anima')).toHaveLength(0);
    });

    it('sin IntersectionObserver no se mueve nada solo', () => {
        const { win } = crearEntorno({ conObservador: false });
        const r = iniciarPortada(document, win);

        expect(r.guion).toBeNull();
        expect(editor().dataset.estado).toBeUndefined();
    });
});

describe('el guion del editor', () => {
    it('no empieza hasta que el editor se ve', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);

        expect(editor().hasAttribute('data-guion')).toBe(true);
        expect(editor().dataset.estado).toBeUndefined();
        expect(editor().classList.contains('en-pausa')).toBe(true);

        ver(editor());
        expect(editor().dataset.estado).toBe('limpia');
        expect(editor().classList.contains('en-pausa')).toBe(false);
    });

    it('recorre los estados en orden', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);
        ver(editor());

        const vistos = [];
        for (const [nombre, ms] of GUION) {
            vistos.push(editor().dataset.estado);
            expect(editor().dataset.estado).toBe(nombre);
            vi.advanceTimersByTime(ms);
        }
        expect(vistos).toEqual(GUION.map(([n]) => n));
        // Vuelve a empezar
        expect(editor().dataset.estado).toBe('limpia');
    });

    it('al pausar borra el estado y deja el HTML servido, sin fotograma a medias', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);
        ver(editor());
        // A mitad del tecleo
        vi.advanceTimersByTime(450 + 650 + 1000 + 550 + 900);
        expect(editor().dataset.estado).toBe('responde');
        expect(escribe().textContent).not.toBe('Que los envíos lleguen antes.');

        ver(editor(), false);

        expect(editor().dataset.estado).toBeUndefined();
        expect(escribe().textContent).toBe('Que los envíos lleguen antes.');
        expect(escribe().classList.contains('tecleando')).toBe(false);
        expect(document.querySelector('[data-portada-estado]').textContent).toBe('Guardado');
        expect(document.querySelector('[data-portada-x]').textContent).toBe('x 20');
        expect(editor().classList.contains('en-pausa')).toBe(true);

        // Y en pausa no avanza
        vi.advanceTimersByTime(duracionCiclo * 2);
        expect(editor().dataset.estado).toBeUndefined();
    });

    it('termina de escribir la frase exacta', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);
        ver(editor());

        vi.advanceTimersByTime(450 + 650 + 1000 + 550);
        expect(editor().dataset.estado).toBe('responde');
        expect(escribe().textContent).toBe('');

        vi.advanceTimersByTime(3000);
        expect(editor().dataset.estado).toBe('guarda');
        expect(escribe().textContent).toBe('Que los envíos lleguen antes.');
    });

    it('la barra dice Editando, Guardando… y vuelve a Guardado', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);
        const etiqueta = document.querySelector('[data-portada-estado]');
        ver(editor());

        expect(etiqueta.textContent).toBe('Editando');
        vi.advanceTimersByTime(450 + 650 + 1000 + 550 + 3000);
        expect(etiqueta.textContent).toBe('Guardando…');
        vi.advanceTimersByTime(600);
        expect(etiqueta.textContent).toBe('Guardado');
    });

    it('la medida del inspector termina en la x real del bloque', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);
        const x = document.querySelector('[data-portada-x]');
        ver(editor());

        expect(x.textContent).toBe('x 54');
        vi.advanceTimersByTime(450 + 650 + 1000 + 100);
        expect(x.textContent).toBe('x 20');
    });

    it('el raton encima lo pausa sin congelar los tiradores', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);
        ver(editor());

        editor().dispatchEvent(new Event('pointerenter'));
        expect(editor().dataset.estado).toBeUndefined();
        expect(editor().classList.contains('en-pausa')).toBe(false);

        editor().dispatchEvent(new Event('pointerleave'));
        expect(editor().dataset.estado).toBe('limpia');
    });

    it('con la pestana oculta se para', () => {
        const { win, ver } = crearEntorno();
        const { guion } = iniciarPortada(document, win);
        ver(editor());

        guion.oculta(true);
        expect(editor().dataset.estado).toBeUndefined();
        guion.oculta(false);
        expect(editor().dataset.estado).toBe('limpia');
    });

    it(`se detiene tras ${CICLOS_MAXIMOS} vueltas en el estado final`, () => {
        const { win, ver } = crearEntorno();
        const { guion } = iniciarPortada(document, win);
        ver(editor());

        vi.advanceTimersByTime(duracionCiclo * CICLOS_MAXIMOS + 10);
        expect(guion.terminado).toBe(true);
        expect(editor().dataset.estado).toBeUndefined();
        expect(escribe().textContent).toBe('Que los envíos lleguen antes.');

        // Salir y volver a la vista no lo resucita
        ver(editor(), false);
        ver(editor());
        expect(editor().dataset.estado).toBeUndefined();
    });

    it('iniciarGuion se puede usar suelto', () => {
        const { win } = crearEntorno();
        const g = iniciarGuion(editor(), document, win);
        g.visible(true);
        expect(g.estado).toBe('limpia');
        g.reposar();
        expect(g.estado).toBeUndefined();
    });
});

describe('el odometro', () => {
    it('deja la cifra real para el lector y columnas ocultas', () => {
        const el = document.querySelector('.portada-odometro');
        const plan = prepararOdometro(el, document);

        expect(plan.texto).toBe('11');
        expect(el.querySelector('.sr-only').textContent).toBe('11');
        expect(el.querySelector('.odo').getAttribute('aria-hidden')).toBe('true');
        expect(el.querySelectorAll('.odo-col')).toHaveLength(2);
        expect(el.querySelector('.odo-col').style.getPropertyValue('--d')).toBe('1');
    });

    it('al terminar devuelve el texto plano original', () => {
        const { win } = crearEntorno();
        const el = document.querySelectorAll('.portada-odometro')[1];
        rodar(el, document, win, 1600);

        expect(el.querySelector('.odo')).not.toBeNull();
        vi.advanceTimersByTime(1600);
        expect(el.innerHTML).toBe('52');
        expect(el.classList.contains('odo-parte')).toBe(false);
    });

    it('no toca lo que no es una cifra entera', () => {
        const el = document.createElement('span');
        el.textContent = '7,5';
        expect(prepararOdometro(el, document)).toBeNull();
        expect(el.textContent).toBe('7,5');
    });

    it('rueda al verse, no antes', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);
        const el = document.querySelector('.portada-odometro');

        vi.advanceTimersByTime(2000);
        expect(el.textContent).toBe('11');

        ver(el);
        vi.advanceTimersByTime(600);
        expect(el.querySelector('.odo')).not.toBeNull();
        vi.advanceTimersByTime(1600);
        expect(el.textContent).toBe('11');
    });
});

describe('las pestanas', () => {
    const raiz = () => document.querySelector('[data-portada-pasos]');
    const pestanas = () => [...document.querySelectorAll('.portada-pestana')];
    const paneles = () => [...document.querySelectorAll('.portada-paso')];

    it('marcan un panel activo y son pestanas de verdad', () => {
        const { win } = crearEntorno();
        iniciarPasos(raiz(), document, win);

        expect(document.querySelector('.portada-indice').getAttribute('role')).toBe('tablist');
        expect(pestanas().map((p) => p.getAttribute('aria-selected'))).toEqual(['true', 'false', 'false']);
        expect(pestanas()[1].getAttribute('aria-controls')).toBe('paso-califica');
        expect(paneles()[1].getAttribute('aria-labelledby')).toBe(pestanas()[1].id);
        expect(paneles().filter((p) => p.classList.contains('activo'))).toHaveLength(1);
        expect(raiz().classList.contains('es-pestanas')).toBe(true);
    });

    it('avanzan cuando se llena la barra de la pestana activa', () => {
        const { win } = crearEntorno();
        const pasos = iniciarPasos(raiz(), document, win);

        const fin = new Event('animationend');
        fin.animationName = 'portada-avance';
        pestanas()[0].dispatchEvent(fin);
        expect(pasos.activo).toBe(1);

        // Una animacion de otra cosa no cuenta
        const otra = new Event('animationend');
        otra.animationName = 'portada-traza';
        pestanas()[1].dispatchEvent(otra);
        expect(pasos.activo).toBe(1);
    });

    it('un clic toma el control: cambia y deja de avanzar solo', () => {
        const { win } = crearEntorno();
        const pasos = iniciarPasos(raiz(), document, win);

        pestanas()[2].dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(pasos.activo).toBe(2);
        expect(raiz().classList.contains('autoavance')).toBe(false);

        const fin = new Event('animationend');
        fin.animationName = 'portada-avance';
        pestanas()[2].dispatchEvent(fin);
        expect(pasos.activo).toBe(2);
    });

    it('las flechas mueven la pestana', () => {
        const { win } = crearEntorno();
        const pasos = iniciarPasos(raiz(), document, win);

        pestanas()[0].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }));
        expect(pasos.activo).toBe(2);
        expect(document.activeElement).toBe(pestanas()[2]);
    });

    it('la escena solo se anima mientras la seccion se ve', () => {
        const { win, ver } = crearEntorno();
        iniciarPortada(document, win);

        expect(document.querySelectorAll('.anima')).toHaveLength(0);
        expect(raiz().classList.contains('en-pausa')).toBe(true);
        ver(raiz());
        expect(paneles()[0].classList.contains('anima')).toBe(true);
        expect(raiz().classList.contains('en-pausa')).toBe(false);
    });
});

describe('app.js', () => {
    it('solo carga el modulo de la portada donde hay portada', async () => {
        const importar = vi.fn(() => Promise.resolve({ iniciarPortada: () => 'ok' }));
        expect(await cargarPortada(document, crearEntorno().win, importar)).toBe('ok');

        document.body.innerHTML = '<main></main>';
        importar.mockClear();
        expect(cargarPortada(document, crearEntorno().win, importar)).toBeNull();
        expect(importar).not.toHaveBeenCalled();
    });

    it('si el modulo no carga, la portada se queda como esta', async () => {
        const importar = () => Promise.reject(new Error('red'));
        expect(await cargarPortada(document, crearEntorno().win, importar)).toBeNull();
        expect(escribe().textContent).toBe('Que los envíos lleguen antes.');
    });
});
