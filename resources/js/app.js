import './bootstrap';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

/*
 * Movimiento al hacer scroll.
 *
 * Las clases las pone la vista (.aparece, .aparece-lista, .crece-x,
 * .crece-y, .cuenta, .pegajoso) y el aspecto vive en app.css. Aqui solo se
 * decide CUANDO: un unico IntersectionObserver marca cada elemento la
 * primera vez que entra en pantalla y deja de vigilarlo.
 *
 * El orden importa para la regla de oro de app.css (nada queda invisible
 * esperando un evento que no llega):
 *   1. Si no hay IntersectionObserver o se pidio menos movimiento, no se
 *      toca nada: el contenido ya esta pintado en su sitio.
 *   2. <html> recibe .con-movimiento; sin esa clase, .por-ver no oculta.
 *   3. Lo que ya esta en pantalla entra en ese mismo instante, sin pasar
 *      por .por-ver: esperar al primer aviso del observador lo dejaria un
 *      fotograma en blanco.
 *   4. Lo que esta mas abajo recibe .por-ver y se vigila. Solo lo que el
 *      observador vigila puede estar oculto.
 *
 * Las funciones reciben `doc` y `win` para poder probarlas con un
 * observador falso; en la pagina son document y window.
 */

export const SELECTOR_MOVIMIENTO = '.aparece, .aparece-lista, .crece-x, .crece-y, .cuenta';

// Si no se puede leer el token de app.css, el mismo valor que declara.
const DURACION_POR_DEFECTO = 320;

/**
 * Duracion en ms de un token de tiempo de app.css ("320ms" o "0.32s").
 */
export function leerDuracion(win, doc, token = '--mov-largo') {
    try {
        const crudo = win.getComputedStyle(doc.documentElement).getPropertyValue(token).trim();
        const numero = parseFloat(crudo);
        if (!Number.isFinite(numero)) return DURACION_POR_DEFECTO;
        return /ms$/.test(crudo) ? numero : (/s$/.test(crudo) ? numero * 1000 : numero);
    } catch {
        return DURACION_POR_DEFECTO;
    }
}

/*
 * .cuenta
 *
 * El texto del elemento YA es la cifra final (sin JS se lee bien) y
 * data-hasta la da en formato maquina ("1234.5"). Hay que animar sin
 * cambiar el formato que la vista eligio: "1.234,5", "68 %", "12 de 16",
 * "4,5". Por eso no se reformatea con Intl: es-ES no agrupa los numeros de
 * cuatro cifras ("1234") y la vista podria haberlo hecho ("1.234"); a
 * mitad de cuenta el numero cambiaria de aspecto. Se copian los
 * separadores que ya estan en el texto.
 *
 * Solo se anima el nodo de texto que contiene la cifra, asi un
 * <span class="cuenta">68<small>%</small></span> conserva su <small>.
 * Si ninguna cifra del texto cuadra con data-hasta, no se anima: mejor
 * quieto que contando hacia un numero que no es el que se lee.
 */

const CIFRA = /\d+(?:[.,  ]\d+)*/g;

// Las dos lecturas posibles de "1.234" o "4,5": el ultimo separador es la
// coma decimal, o todos son de miles.
function lecturas(token) {
    const grupos = token.split(/[.,  ]/);
    const separadores = token.match(/[.,  ]/g) || [];
    const opciones = [];

    const ultimo = separadores[separadores.length - 1];
    if (ultimo === ',' || ultimo === '.') {
        const fraccion = grupos[grupos.length - 1];
        const entero = grupos.slice(0, -1).join('');
        const miles = separadores.slice(0, -1);
        // Los de miles tienen que ser todos iguales y distintos del decimal
        if (miles.every((s) => s === miles[0] && s !== ultimo)) {
            opciones.push({
                valor: Number(`${entero}.${fraccion}`),
                decimales: fraccion.length,
                sepDecimal: ultimo,
                sepMiles: miles[0] || '',
            });
        }
    }

    if (separadores.every((s) => s === separadores[0]) && grupos.slice(1).every((g) => g.length === 3)) {
        opciones.push({
            valor: Number(grupos.join('')),
            decimales: 0,
            sepDecimal: ',',
            sepMiles: separadores[0] || '',
        });
    }

    return opciones;
}

/**
 * Prepara la cuenta de un elemento: que nodo de texto, que trozo de el y
 * con que formato. Devuelve null si no hay nada que cuadre.
 */
export function prepararCuenta(el) {
    const crudoHasta = el.getAttribute('data-hasta');
    const hasta = crudoHasta === null || crudoHasta.trim() === '' ? NaN : Number(crudoHasta);

    const recorrido = el.ownerDocument.createTreeWalker(el, 4 /* NodeFilter.SHOW_TEXT */);
    for (let nodo = recorrido.nextNode(); nodo; nodo = recorrido.nextNode()) {
        const original = nodo.nodeValue;
        for (const m of original.matchAll(CIFRA)) {
            const opciones = lecturas(m[0]);
            // Sin data-hasta se lee como es-ES: la coma es el decimal.
            const elegida = Number.isFinite(hasta)
                ? opciones.find((o) => Math.abs(o.valor - Math.abs(hasta)) <= 0.5 * 10 ** -o.decimales + 1e-9)
                : (opciones.find((o) => o.sepDecimal === ',' && o.decimales > 0 && m[0].includes(','))
                    ?? opciones.find((o) => o.decimales === 0));

            if (elegida) {
                return {
                    nodo,
                    original,
                    antes: original.slice(0, m.index),
                    despues: original.slice(m.index + m[0].length),
                    ...elegida,
                    valor: Number.isFinite(hasta) ? Math.abs(hasta) : elegida.valor,
                };
            }
        }
    }

    return null;
}

/**
 * Escribe n con los decimales y separadores del texto original.
 */
export function formatearCuenta(n, { decimales, sepDecimal, sepMiles }) {
    const [entero, fraccion] = Math.abs(n).toFixed(decimales).split('.');
    const agrupado = sepMiles ? entero.replace(/\B(?=(\d{3})+(?!\d))/g, sepMiles) : entero;
    return fraccion ? `${agrupado}${sepDecimal}${fraccion}` : agrupado;
}

/**
 * Cuenta de 0 al valor final y termina escribiendo exactamente el texto
 * original, no el ultimo fotograma: el redondeo intermedio podria dejar
 * "67,9" donde la vista escribio "68,0".
 *
 * El primer 0 se escribe dentro del primer fotograma, no antes: si el
 * navegador no llega a pintar (pestana en segundo plano), el texto sigue
 * siendo el original y nunca un 0 congelado.
 */
export function contar(el, win, duracion) {
    const plan = prepararCuenta(el);
    // De 0 a 0 no hay nada que contar
    if (!plan || plan.valor === 0) return false;

    let inicio = null;
    const paso = (ahora) => {
        // Otro script puede reescribir la cifra a mitad de cuenta (el
        // contador de pendientes de la mesa de correccion lo hace al
        // corregir): el nodo que se animaba ya no esta en la pagina y
        // seguir escribiendo en el no sirve de nada.
        if (!plan.nodo.isConnected) return;
        if (inicio === null) inicio = ahora;
        const t = duracion > 0 ? Math.min(1, (ahora - inicio) / duracion) : 1;
        if (t >= 1) {
            plan.nodo.nodeValue = plan.original;
            return;
        }
        // Salida cubica: la misma sensacion que --mov-salida, rapido y se posa
        const avance = 1 - (1 - t) ** 3;
        plan.nodo.nodeValue = plan.antes + formatearCuenta(plan.valor * avance, plan) + plan.despues;
        win.requestAnimationFrame(paso);
    };
    win.requestAnimationFrame(paso);
    return true;
}

/*
 * .pegajoso
 *
 * position: sticky no avisa de cuando se pega, y la sombra solo tiene
 * sentido pegada. Se compara su borde superior con su propio `top` en cada
 * scroll, agrupado en un fotograma. No depende de la preferencia de
 * movimiento: la sombra no es una animacion.
 */
function vigilarPegajosos(doc, win) {
    // La cabecera grafito del layout es sticky en movil; la barra pegajosa
    // se coloca debajo de ella midiendola, porque su alto cambia con la
    // fila de enlaces que envuelve. En escritorio esta oculta y mide 0.
    const cabecera = doc.querySelector('body header.sticky');
    if (cabecera && win.ResizeObserver) {
        const medir = () => doc.documentElement.style.setProperty('--cabecera-alto', `${cabecera.offsetHeight}px`);
        new win.ResizeObserver(medir).observe(cabecera);
        medir();
    }

    const barras = [...doc.querySelectorAll('.pegajoso')];
    if (!barras.length) return;

    let pendiente = false;
    const revisar = () => {
        pendiente = false;
        // Primero todas las lecturas y despues todas las escrituras, para
        // no forzar un layout por barra.
        const pegadas = barras.map((b) => {
            const estilo = win.getComputedStyle(b);
            // Una barra que la vista deja en relative (la de filtros en movil)
            // no esta pegada aunque su borde quede arriba: marcarla le ponia la
            // sombra de "pegada" a algo que se va con el scroll.
            if (estilo.position !== 'sticky') return false;
            const tope = parseFloat(estilo.top) || 0;
            return (win.scrollY || 0) > 0 && b.getBoundingClientRect().top <= tope + 0.5;
        });
        barras.forEach((b, i) => b.classList.toggle('pegado', pegadas[i]));
    };

    win.addEventListener('scroll', () => {
        if (pendiente) return;
        pendiente = true;
        win.requestAnimationFrame(revisar);
    }, { passive: true });
    revisar();
}

/**
 * Arranca todo. Devuelve el observador, o null si no se anima nada.
 */
export function iniciarMovimiento(doc = document, win = window) {
    vigilarPegajosos(doc, win);

    if (typeof win.IntersectionObserver !== 'function') return null;
    if (win.matchMedia && win.matchMedia('(prefers-reduced-motion: reduce)').matches) return null;

    // Una pestana abierta en segundo plano no pinta fotogramas, y sin
    // fotogramas el observador no entrega nada: esconder el contenido a la
    // espera de un aviso que no llega es justo lo que no puede pasar. La
    // entrada tampoco la veria nadie, asi que se carga sin animar.
    if (doc.visibilityState === 'hidden') return null;

    const html = doc.documentElement;
    const duracionCuenta = leerDuracion(win, doc);
    const reclamados = new WeakSet();

    const marcarVisto = (el) => {
        el.classList.remove('por-ver');
        el.classList.add('visto');
        if (el.classList.contains('cuenta')) contar(el, win, duracionCuenta);
    };

    let entregas = 0;

    const observador = new win.IntersectionObserver((entradas) => {
        entregas += 1;
        for (const entrada of entradas) {
            if (!entrada.isIntersecting) continue;
            observador.unobserve(entrada.target);
            marcarVisto(entrada.target);
        }
    // Sin margen negativo: con uno, un elemento pegado al final de una
    // pagina que ya no puede bajar mas nunca cruzaria la linea y se quedaria
    // oculto. Basta un pixel a la vista.
    }, { threshold: 0 });

    const reclamar = (raiz) => {
        const candidatos = [];
        if (raiz.matches?.(SELECTOR_MOVIMIENTO)) candidatos.push(raiz);
        if (raiz.querySelectorAll) candidatos.push(...raiz.querySelectorAll(SELECTOR_MOVIMIENTO));
        const nuevos = candidatos.filter((el) => !reclamados.has(el));
        if (!nuevos.length) return;

        const alto = win.innerHeight || 0;
        const ancho = win.innerWidth || 0;
        const aLaVista = nuevos.map((el) => {
            const r = el.getBoundingClientRect();
            return (r.width > 0 || r.height > 0)
                && r.bottom > 0 && r.top < alto && r.right > 0 && r.left < ancho;
        });

        nuevos.forEach((el, i) => {
            reclamados.add(el);
            if (aLaVista[i]) {
                marcarVisto(el);
            } else {
                el.classList.add('por-ver');
                observador.observe(el);
            }
        });
    };

    html.classList.add('con-movimiento');
    reclamar(doc);

    // Vigilante: el observador entrega un primer aviso por cada elemento que
    // se le da, este o no a la vista. Si pasado un momento no ha entregado
    // ninguno, no esta funcionando (pestana ocultada justo al cargar, un
    // navegador que lo tiene roto) y se ensena todo tal cual, sin animar.
    const temporizar = typeof win.setTimeout === 'function' ? win.setTimeout.bind(win) : globalThis.setTimeout;

    temporizar(() => {
        if (entregas > 0) return;
        const pendientes = doc.querySelectorAll('.por-ver');
        if (!pendientes.length) return;
        observador.disconnect();
        pendientes.forEach((el) => {
            el.classList.remove('por-ver');
            el.classList.add('visto');
        });
    }, 1500);

    // Lo que Alpine o un fetch pinta despues tambien entra al verse. Si esto
    // faltara, no pasaria nada grave: sin .por-ver se ve igual, solo que sin
    // animar.
    if (typeof win.MutationObserver === 'function' && doc.body) {
        new win.MutationObserver((cambios) => {
            for (const cambio of cambios) {
                for (const nodo of cambio.addedNodes) {
                    if (nodo.nodeType === 1) reclamar(nodo);
                }
            }
        }).observe(doc.body, { childList: true, subtree: true });
    }

    return observador;
}

/**
 * La portada trae su propio modulo (el editor en miniatura, las pestanas y
 * el odometro). Va en un import() aparte para que ninguna otra pagina
 * publica lo descargue: Vite lo compila como un trozo separado.
 */
export function cargarPortada(doc = document, win = window, importar = () => import('./portada.js')) {
    if (!doc.querySelector('[data-portada]')) return null;
    return importar()
        .then(({ iniciarPortada }) => iniciarPortada(doc, win))
        // Si no carga, la portada ya esta completa y quieta en el HTML
        .catch(() => null);
}

/**
 * Mostrar u ocultar la contraseña.
 *
 * El boton viene con hidden desde el servidor: sin JS no haria nada, y un
 * boton que no responde es peor que no tenerlo. Aqui se destapa y se
 * engancha. Escribir la contraseña a ciegas en un movil es donde mas se
 * equivoca la gente.
 */
export function iniciarVerContrasena(doc = document) {
    const botones = [...doc.querySelectorAll('[data-ver-contrasena]')];

    botones.forEach((boton) => {
        const campo = doc.getElementById(boton.dataset.verContrasena);
        if (!campo) return;

        boton.hidden = false;
        boton.addEventListener('click', () => {
            const ver = campo.type === 'password';
            campo.type = ver ? 'text' : 'password';
            boton.setAttribute('aria-pressed', String(ver));
            boton.setAttribute('aria-label', ver ? 'Ocultar contraseña' : 'Mostrar contraseña');
            campo.focus();
        });
    });

    return botones.length;
}

/**
 * El boton de enviar dice que esta pasando y no se puede pulsar dos veces.
 *
 * Sin esto, con la red lenta se pulsaba otra vez "Crear cuenta" y el segundo
 * envio llegaba con el correo ya registrado: la persona veia un error sobre
 * una cuenta que acababa de crear. El evento submit solo salta si el
 * formulario es valido, asi que un campo vacio no deja el boton bloqueado.
 */
export function iniciarEnvio(doc = document, win = window) {
    const formularios = [...doc.querySelectorAll('form[data-envio]')];

    formularios.forEach((form) => {
        form.addEventListener('submit', () => {
            const boton = form.querySelector('[type=submit]');
            if (!boton) return;
            if (!boton.dataset.original) boton.dataset.original = boton.textContent;
            boton.disabled = true;
            boton.setAttribute('aria-busy', 'true');
            if (boton.dataset.enviando) boton.textContent = boton.dataset.enviando;
        });
    });

    // Volver atras desde la pagina siguiente restaura la pagina de la cache
    // tal cual, con el boton bloqueado: se devuelve a su estado.
    win.addEventListener?.('pageshow', () => {
        formularios.forEach((form) => {
            const boton = form.querySelector('[type=submit]');
            if (!boton) return;
            boton.disabled = false;
            boton.removeAttribute('aria-busy');
            if (boton.dataset.original) boton.textContent = boton.dataset.original;
        });
    });

    return formularios.length;
}

if (typeof window !== 'undefined' && typeof document !== 'undefined') {
    const arrancar = () => {
        iniciarMovimiento();
        cargarPortada();
        iniciarVerContrasena();
        iniciarEnvio();
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', arrancar);
    } else {
        arrancar();
    }
}
