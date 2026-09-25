import { describe, it, expect, beforeEach, vi } from 'vitest';

// app.js arranca Alpine y axios al importarse; aqui solo interesa el
// movimiento, asi que se sustituyen por piezas vacias.
vi.mock('../bootstrap', () => ({}));
vi.mock('alpinejs', () => ({ default: { start() {} } }));

const {
    iniciarMovimiento,
    prepararCuenta,
    formatearCuenta,
    contar,
    leerDuracion,
} = await import('../app.js');

/*
 * Un IntersectionObserver falso: guarda lo que vigila y deja que el test
 * decida cuando algo "entra en pantalla".
 */
function crearEntorno({ reducido = false, conObservador = true, alto = 800 } = {}) {
    const vigilados = new Set();
    let aviso = null;
    const fotogramas = [];

    class ObservadorFalso {
        constructor(cb) { aviso = cb; }
        observe(el) { vigilados.add(el); }
        unobserve(el) { vigilados.delete(el); }
        disconnect() { vigilados.clear(); }
    }

    const win = {
        innerHeight: alto,
        innerWidth: 1200,
        scrollY: 0,
        matchMedia: (q) => ({ matches: reducido && q.includes('reduce') }),
        requestAnimationFrame: (cb) => { fotogramas.push(cb); return fotogramas.length; },
        getComputedStyle: (el) => window.getComputedStyle(el),
        addEventListener: () => {},
        MutationObserver: window.MutationObserver,
    };
    if (conObservador) win.IntersectionObserver = ObservadorFalso;

    return {
        win,
        vigilados,
        entra(el) { aviso([{ target: el, isIntersecting: true }]); },
        // Avanza el reloj de requestAnimationFrame hasta que no quede nada
        correrFotogramas(pasoMs = 16, tope = 500) {
            let t = 0;
            for (let i = 0; i < tope && fotogramas.length; i++) {
                const cola = fotogramas.splice(0);
                t += pasoMs;
                cola.forEach((cb) => cb(t));
            }
        },
        fotogramasPendientes: () => fotogramas.length,
    };
}

// jsdom no hace layout: getBoundingClientRect devuelve ceros. Para simular
// algo ya visible al cargar se le da una caja dentro de la ventana.
function ponerCaja(el, { top = 100, height = 40 } = {}) {
    el.getBoundingClientRect = () => ({ top, bottom: top + height, left: 0, right: 300, width: 300, height });
}

beforeEach(() => {
    document.documentElement.className = '';
    document.documentElement.removeAttribute('style');
    document.body.innerHTML = `
        <section class="aparece" id="a">Tarjeta</section>
        <ul class="aparece-lista" id="l"><li>1</li><li>2</li></ul>
        <div class="crece-x" id="x"></div>
        <div class="crece-y" id="y"></div>
        <p class="cuenta" id="c" data-hasta="1234.5">1.234,5</p>
    `;
});

describe('regla de oro: nada queda oculto sin un observador que lo destape', () => {
    it('al importar app.js en un entorno sin IntersectionObserver (jsdom) no marca el documento', () => {
        expect(typeof window.IntersectionObserver).toBe('undefined');
        expect(document.documentElement.classList.contains('con-movimiento')).toBe(false);
    });

    it('sin IntersectionObserver no oculta nada', () => {
        const { win } = crearEntorno({ conObservador: false });
        expect(iniciarMovimiento(document, win)).toBeNull();
        expect(document.documentElement.classList.contains('con-movimiento')).toBe(false);
        expect(document.querySelectorAll('.por-ver')).toHaveLength(0);
    });

    it('con prefers-reduced-motion no anima nada ni cuenta', () => {
        const entorno = crearEntorno({ reducido: true });
        expect(iniciarMovimiento(document, entorno.win)).toBeNull();
        expect(document.documentElement.classList.contains('con-movimiento')).toBe(false);
        expect(document.querySelectorAll('.por-ver, .visto')).toHaveLength(0);
        expect(entorno.fotogramasPendientes()).toBe(0);
        expect(document.getElementById('c').textContent).toBe('1.234,5');
    });

    it('solo oculta lo que el observador esta vigilando', () => {
        const entorno = crearEntorno();
        iniciarMovimiento(document, entorno.win);
        const ocultos = [...document.querySelectorAll('.por-ver')];
        expect(ocultos.length).toBe(5);
        ocultos.forEach((el) => expect(entorno.vigilados.has(el)).toBe(true));
    });
});

describe('observador', () => {
    it('marca el documento y deja cada elemento esperando', () => {
        const entorno = crearEntorno();
        iniciarMovimiento(document, entorno.win);
        expect(document.documentElement.classList.contains('con-movimiento')).toBe(true);
        for (const id of ['a', 'l', 'x', 'y', 'c']) {
            expect(document.getElementById(id).classList.contains('por-ver')).toBe(true);
        }
    });

    it('al entrar en pantalla lo marca como visto una sola vez y deja de vigilarlo', () => {
        const entorno = crearEntorno();
        iniciarMovimiento(document, entorno.win);
        const a = document.getElementById('a');

        entorno.entra(a);
        expect(a.classList.contains('visto')).toBe(true);
        expect(a.classList.contains('por-ver')).toBe(false);
        expect(entorno.vigilados.has(a)).toBe(false);
        // Los demas siguen esperando
        expect(entorno.vigilados.has(document.getElementById('x'))).toBe(true);
    });

    it('lo que ya se ve al cargar entra sin pasar por .por-ver', () => {
        const a = document.getElementById('a');
        ponerCaja(a, { top: 50 });
        const entorno = crearEntorno();
        iniciarMovimiento(document, entorno.win);
        expect(a.classList.contains('visto')).toBe(true);
        expect(a.classList.contains('por-ver')).toBe(false);
        expect(entorno.vigilados.has(a)).toBe(false);
    });

    it('lo que esta por debajo del pliegue espera', () => {
        const a = document.getElementById('a');
        ponerCaja(a, { top: 1400 });
        const entorno = crearEntorno({ alto: 800 });
        iniciarMovimiento(document, entorno.win);
        expect(a.classList.contains('por-ver')).toBe(true);
    });

    it('lo que se pinta despues tambien se vigila', async () => {
        const entorno = crearEntorno();
        iniciarMovimiento(document, entorno.win);
        const nuevo = document.createElement('div');
        nuevo.className = 'aparece';
        document.body.appendChild(nuevo);
        // MutationObserver avisa en una microtarea
        await Promise.resolve();
        expect(nuevo.classList.contains('por-ver')).toBe(true);
        expect(entorno.vigilados.has(nuevo)).toBe(true);
    });
});

describe('.cuenta', () => {
    it('cuenta desde 0 y termina exactamente en el texto original', () => {
        const entorno = crearEntorno();
        iniciarMovimiento(document, entorno.win);
        const c = document.getElementById('c');

        const vistos = [];
        const original = entorno.win.requestAnimationFrame;
        entorno.win.requestAnimationFrame = (cb) => original((t) => { cb(t); vistos.push(c.textContent); });

        entorno.entra(c);
        // Antes del primer fotograma el texto sigue siendo el original
        expect(c.textContent).toBe('1.234,5');
        entorno.correrFotogramas();

        expect(c.textContent).toBe('1.234,5');
        expect(vistos[0]).toBe('0,0');
        // A mitad de cuenta conserva decimal y separador de miles
        expect(vistos.some((v) => /^\d{1,3}(\.\d{3})*,\d$/.test(v) && v !== '1.234,5')).toBe(true);
    });

    it('conserva el texto y los elementos que rodean la cifra', () => {
        document.body.innerHTML = '<span class="cuenta" id="p" data-hasta="68">68 <small>%</small> de aprobados</span>';
        const entorno = crearEntorno();
        iniciarMovimiento(document, entorno.win);
        const p = document.getElementById('p');
        const html = p.innerHTML;
        entorno.entra(p);
        entorno.correrFotogramas();
        expect(p.innerHTML).toBe(html);
        expect(p.querySelector('small')).not.toBeNull();
    });

    it('se detiene si otro script reescribe la cifra a mitad de cuenta', () => {
        document.body.innerHTML = '<span class="cuenta" id="n" data-hasta="7">7</span>';
        const entorno = crearEntorno();
        const n = document.getElementById('n');
        contar(n, entorno.win, 320);
        entorno.correrFotogramas(16, 3);
        n.textContent = '6';
        entorno.correrFotogramas();
        expect(n.textContent).toBe('6');
        expect(entorno.fotogramasPendientes()).toBe(0);
    });

    it('un cero no se anima', () => {
        document.body.innerHTML = '<span class="cuenta" id="z" data-hasta="0">0</span>';
        const entorno = crearEntorno();
        expect(contar(document.getElementById('z'), entorno.win, 320)).toBe(false);
    });

    it('elige la cifra que cuadra con data-hasta cuando hay varias', () => {
        document.body.innerHTML = '<p id="q" data-hasta="16">12 de 16</p>';
        const plan = prepararCuenta(document.getElementById('q'));
        expect(plan.antes).toBe('12 de ');
        expect(plan.valor).toBe(16);
    });

    it('no anima si ninguna cifra cuadra con data-hasta', () => {
        document.body.innerHTML = '<p id="q" data-hasta="99">12 de 16</p>';
        expect(prepararCuenta(document.getElementById('q'))).toBeNull();
        const entorno = crearEntorno();
        expect(contar(document.getElementById('q'), entorno.win, 320)).toBe(false);
        expect(entorno.fotogramasPendientes()).toBe(0);
    });

    it('distingue "1.234" de miles de "4,5" decimal', () => {
        document.body.innerHTML = '<p id="m" data-hasta="1234">1.234</p><p id="d" data-hasta="4.5">4,5</p>';
        expect(prepararCuenta(document.getElementById('m'))).toMatchObject({ valor: 1234, decimales: 0, sepMiles: '.' });
        expect(prepararCuenta(document.getElementById('d'))).toMatchObject({ valor: 4.5, decimales: 1, sepDecimal: ',' });
    });

    it('sin data-hasta lee la cifra como es-ES', () => {
        document.body.innerHTML = '<p id="e">3,75 pts</p>';
        expect(prepararCuenta(document.getElementById('e'))).toMatchObject({ valor: 3.75, decimales: 2, despues: ' pts' });
    });

    it('formatea con los separadores del original, no con los de Intl', () => {
        const plan = { decimales: 1, sepDecimal: ',', sepMiles: '.' };
        expect(formatearCuenta(1234.5, plan)).toBe('1.234,5');
        expect(formatearCuenta(999.94, plan)).toBe('999,9');
        expect(formatearCuenta(0, plan)).toBe('0,0');
        expect(formatearCuenta(1234, { decimales: 0, sepDecimal: ',', sepMiles: '' })).toBe('1234');
    });
});

describe('duracion', () => {
    it('lee el token de app.css en ms o en s', () => {
        document.documentElement.style.setProperty('--mov-largo', '320ms');
        expect(leerDuracion(window, document)).toBe(320);
        document.documentElement.style.setProperty('--mov-largo', '0.4s');
        expect(leerDuracion(window, document)).toBe(400);
        document.documentElement.style.removeProperty('--mov-largo');
        expect(leerDuracion(window, document)).toBe(320);
    });
});

describe('salvaguardas: nada se queda escondido esperando al observador', () => {
  it('con la pestana oculta al cargar no esconde nada', async () => {
    const { iniciarMovimiento } = await import('../app.js');
    document.body.innerHTML = '<div class="aparece" style="height:10px"></div>';
    Object.defineProperty(document, 'visibilityState', { value: 'hidden', configurable: true });
    window.IntersectionObserver = class { observe() {} unobserve() {} disconnect() {} };

    iniciarMovimiento(document, window);

    expect(document.querySelector('.aparece').classList.contains('por-ver')).toBe(false);
    Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
  });

  it('si el observador nunca responde, a los 1,5 s se ensena todo', async () => {
    vi.useFakeTimers();
    const { iniciarMovimiento } = await import('../app.js');
    document.documentElement.className = '';
    document.body.innerHTML = '<div id="lejos" class="aparece"></div>';
    // Fuera de la vista: queda observado
    document.getElementById('lejos').getBoundingClientRect = () => ({ top: 5000, bottom: 5010, left: 0, right: 10, width: 10, height: 10 });
    window.IntersectionObserver = class { observe() {} unobserve() {} disconnect() {} };

    iniciarMovimiento(document, window);
    expect(document.getElementById('lejos').classList.contains('por-ver')).toBe(true);

    vi.advanceTimersByTime(1600);
    expect(document.getElementById('lejos').classList.contains('por-ver')).toBe(false);
    vi.useRealTimers();
  });
});
