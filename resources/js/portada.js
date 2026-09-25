/*
 * Portada: el editor en miniatura, las pestanas de «Diseña. Califica.
 * Entiende.» y el odometro de las cifras del catalogo.
 *
 * Lo carga app.js solo cuando la pagina tiene [data-portada], con un
 * import() aparte: el resto de paginas publicas no lo descarga.
 *
 * La regla de oro de app.css vale aqui igual: todo lo que este modulo mueve
 * esta escrito en el HTML en su estado final. El guion escribe data-estado
 * en el editor y lo BORRA al pausar, asi que una pausa nunca deja un
 * fotograma a medias; el odometro devuelve el texto plano al terminar; las
 * pestanas marcan un panel .activo antes de ocultar los demas. Si algo de
 * esto falla a mitad, lo que queda es la pagina sin animar.
 *
 * Las funciones reciben `doc` y `win` para poder probarlas con un
 * observador y unos temporizadores falsos.
 */

// [estado, milisegundos]. El reposo largo es a proposito: una demo que no
// para de moverse marea; esta cuenta algo y se queda quieta un rato.
export const GUION = [
    ['limpia', 450],
    ['acerca', 650],
    ['arrastra', 1000],
    ['suelta', 550],
    ['responde', 3000],
    ['guarda', 700],
    ['reposo', 4200],
];

// Un bucle eterno en una pestana olvidada no le ensena nada a nadie
export const CICLOS_MAXIMOS = 6;

// El bloque sale 34px a la derecha y encaja a 20px del borde de la hoja
const X_SALIDA = 54;
const X_FINAL = 20;

const AVANCE_PESTANA = 'portada-avance';

function movimientoPermitido(win) {
    return !(win.matchMedia && win.matchMedia('(prefers-reduced-motion: reduce)').matches);
}

/**
 * Pausa por motivos: se reanuda solo cuando no queda ninguno. Asi "fuera de
 * pantalla" y "pestana oculta" no se pisan entre si.
 */
function motivosDePausa(alCambiar) {
    const motivos = new Set();
    return {
        poner(m) {
            const antes = motivos.size;
            motivos.add(m);
            if (!antes && motivos.size) alCambiar(true);
        },
        quitar(m) {
            if (!motivos.delete(m)) return;
            if (!motivos.size) alCambiar(false);
        },
        get pausado() { return motivos.size > 0; },
    };
}

/*
 * El guion del editor.
 */
export function iniciarGuion(editor, doc, win) {
    const escribe = editor.querySelector('.portada-escribe');
    const estado = editor.querySelector('[data-portada-estado]');
    const medidaX = editor.querySelector('[data-portada-x]');

    const textoEscribe = escribe ? escribe.textContent : '';
    const textoEstado = estado ? estado.textContent : '';
    const textoMedida = medidaX ? medidaX.textContent : '';

    let temporizadores = [];
    let fotograma = null;
    let ciclos = 0;
    let terminado = false;
    let enMarcha = false;

    const despues = (ms, fn) => {
        temporizadores.push(win.setTimeout(fn, ms));
    };

    const decir = (texto) => {
        if (estado) estado.textContent = texto;
    };

    // El ultimo fotograma: exactamente el HTML servido
    const reposar = () => {
        temporizadores.forEach((t) => win.clearTimeout(t));
        temporizadores = [];
        if (fotograma !== null && win.cancelAnimationFrame) win.cancelAnimationFrame(fotograma);
        fotograma = null;
        delete editor.dataset.estado;
        if (escribe) {
            escribe.textContent = textoEscribe;
            escribe.classList.remove('tecleando');
        }
        if (medidaX) medidaX.textContent = textoMedida;
        decir(textoEstado);
        enMarcha = false;
    };

    // Los tiradores del hero laten en fase con los del logo, que empezaron
    // con la pagina: se descuenta lo que el logo ya lleva de vuelta.
    const enFase = () => {
        const ahora = doc.timeline?.currentTime ?? win.performance?.now?.() ?? 0;
        editor.style.setProperty('--fase', `${-(Number(ahora) % 3200).toFixed(0)}ms`);
    };

    const arrastrar = (duracion) => {
        if (!medidaX || !win.requestAnimationFrame) return;
        let inicio = null;
        const paso = (ahora) => {
            if (inicio === null) inicio = ahora;
            const t = Math.min(1, (ahora - inicio) / duracion);
            // Entrada y salida suaves, como el transform
            const e = t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2;
            const x = Math.round(X_SALIDA - (X_SALIDA - X_FINAL) * e);
            medidaX.textContent = t >= 1 ? textoMedida : `x ${x}`;
            fotograma = t >= 1 ? null : win.requestAnimationFrame(paso);
        };
        fotograma = win.requestAnimationFrame(paso);
    };

    // Letra a letra, con el ritmo irregular de alguien que escribe: una
    // pausa tras el espacio y otra mas larga tras la coma o el punto.
    const teclear = () => {
        if (!escribe) return;
        let n = 0;
        escribe.classList.add('tecleando');
        const tecla = () => {
            n += 1;
            escribe.textContent = textoEscribe.slice(0, n);
            if (n >= textoEscribe.length) {
                escribe.textContent = textoEscribe;
                escribe.classList.remove('tecleando');
                return;
            }
            const letra = textoEscribe[n - 1];
            let espera = 45 + Math.random() * 35;
            if (letra === ' ') espera += 110;
            if (letra === ',' || letra === '.') espera += 200;
            despues(espera, tecla);
        };
        despues(450, tecla);
    };

    const alEntrar = {
        limpia() {
            if (escribe) escribe.textContent = '';
            if (medidaX) medidaX.textContent = `x ${X_SALIDA}`;
            decir('Editando');
        },
        arrastra() { arrastrar(1000); },
        responde() { teclear(); },
        guarda() {
            // Si el tecleo no llego al final, se completa: nunca se guarda
            // una frase a medias
            if (escribe) {
                escribe.textContent = textoEscribe;
                escribe.classList.remove('tecleando');
            }
            decir('Guardando…');
            despues(500, () => decir(textoEstado));
        },
        reposo() { enFase(); },
    };

    const entrar = (i) => {
        const [nombre, ms] = GUION[i];
        editor.dataset.estado = nombre;
        alEntrar[nombre]?.();
        despues(ms, () => {
            if (i + 1 < GUION.length) {
                entrar(i + 1);
                return;
            }
            ciclos += 1;
            if (ciclos >= CICLOS_MAXIMOS) {
                terminado = true;
                reposar();
                return;
            }
            entrar(0);
        });
    };

    const pausa = motivosDePausa((pausado) => {
        if (pausado) {
            reposar();
        } else if (!terminado && !enMarcha) {
            enMarcha = true;
            entrar(0);
        }
    });
    // Solo fuera de pantalla o con la pestana oculta se congelan tambien
    // los tiradores y el caret; con el raton encima siguen latiendo.
    const fuera = new Set();
    const ponerFuera = (m) => {
        fuera.add(m);
        editor.classList.add('en-pausa');
        pausa.poner(m);
    };
    const quitarFuera = (m) => {
        fuera.delete(m);
        editor.classList.toggle('en-pausa', fuera.size > 0);
        pausa.quitar(m);
    };

    editor.dataset.guion = '';
    enFase();
    // Hasta que el observador diga que se ve, esta en pausa
    ponerFuera('fuera');

    editor.addEventListener('pointerenter', () => pausa.poner('raton'));
    editor.addEventListener('pointerleave', () => pausa.quitar('raton'));

    return {
        visible(si) { if (si) quitarFuera('fuera'); else ponerFuera('fuera'); },
        oculta(si) { if (si) ponerFuera('oculta'); else quitarFuera('oculta'); },
        get estado() { return editor.dataset.estado; },
        get terminado() { return terminado; },
        reposar,
    };
}

/*
 * Odometro: cada digito rueda una vuelta entera mas su valor, asi tambien
 * el 1 se mueve. La cifra real va en un .sr-only; las columnas son
 * aria-hidden. Al terminar vuelve el texto plano original.
 */
export function prepararOdometro(el, doc) {
    const texto = el.textContent.trim();
    if (!/^\d+$/.test(texto)) return null;

    const sr = doc.createElement('span');
    sr.className = 'sr-only';
    sr.textContent = texto;

    const columnas = doc.createElement('span');
    columnas.className = 'odo';
    columnas.setAttribute('aria-hidden', 'true');

    [...texto].forEach((digito, i) => {
        const col = doc.createElement('span');
        col.className = 'odo-col';
        col.style.setProperty('--d', digito);
        // Rueda primero la ultima cifra, como un contador mecanico
        col.style.setProperty('--i', String(texto.length - 1 - i));
        const tira = doc.createElement('span');
        for (let v = 0; v < 20; v += 1) {
            const cifra = doc.createElement('span');
            cifra.textContent = String(v % 10);
            tira.append(cifra);
        }
        col.append(tira);
        columnas.append(col);
    });

    el.textContent = '';
    el.append(sr, columnas);
    el.classList.add('odo-parte');

    return {
        texto,
        restaurar() {
            el.textContent = texto;
            el.classList.remove('odo-parte');
        },
    };
}

export function rodar(el, doc, win, duracion = 1600) {
    const plan = prepararOdometro(el, doc);
    if (!plan) return null;
    // Dos fotogramas: el primero pinta las columnas en 0, el segundo suelta
    // la transicion hacia la cifra
    const soltar = () => el.classList.remove('odo-parte');
    if (win.requestAnimationFrame) {
        win.requestAnimationFrame(() => win.requestAnimationFrame(soltar));
    } else {
        soltar();
    }
    win.setTimeout(plan.restaurar, duracion);
    return plan;
}

/*
 * Pestanas. Funcionan tambien con menos movimiento pedido (son la forma de
 * leer la seccion), pero entonces no avanzan solas.
 */
export function iniciarPasos(raiz, doc, win, { movimiento = true } = {}) {
    const indice = raiz.querySelector('.portada-indice');
    const pestanas = [...raiz.querySelectorAll('.portada-pestana')];
    const paneles = pestanas.map((p) => doc.getElementById((p.getAttribute('href') || '').replace(/^#/, '')));
    if (!indice || !pestanas.length || paneles.some((p) => !p)) return null;

    let activo = 0;
    let seVe = false;
    let autoavance = movimiento;

    indice.setAttribute('role', 'tablist');
    indice.setAttribute('aria-label', 'Cómo funciona');
    pestanas.forEach((p, i) => {
        p.setAttribute('role', 'tab');
        if (!p.id) p.id = `pestana-${paneles[i].id}`;
        p.setAttribute('aria-controls', paneles[i].id);
        paneles[i].setAttribute('role', 'tabpanel');
        paneles[i].setAttribute('aria-labelledby', p.id);
    });

    const animar = () => {
        paneles.forEach((panel, i) => panel.classList.toggle('anima', movimiento && seVe && i === activo));
    };

    const mostrar = (i) => {
        activo = (i + pestanas.length) % pestanas.length;
        pestanas.forEach((p, j) => {
            const si = j === activo;
            p.setAttribute('aria-selected', si ? 'true' : 'false');
            p.tabIndex = si ? 0 : -1;
        });
        paneles.forEach((panel, j) => panel.classList.toggle('activo', j === activo));
        animar();
    };

    // Primero un panel activo, despues ocultar el resto
    mostrar(0);
    raiz.classList.add('es-pestanas');

    const tomarElControl = () => {
        autoavance = false;
        raiz.classList.remove('autoavance');
    };

    pestanas.forEach((p, i) => {
        p.addEventListener('click', (e) => {
            e.preventDefault();
            tomarElControl();
            mostrar(i);
        });
        p.addEventListener('keydown', (e) => {
            const destino = { ArrowRight: activo + 1, ArrowLeft: activo - 1, Home: 0, End: pestanas.length - 1 }[e.key];
            if (destino === undefined) return;
            e.preventDefault();
            tomarElControl();
            mostrar(destino);
            pestanas[activo].focus();
        });
        // La barra de avance es el ::after de la pestana: cuando se llena,
        // toca la siguiente. Solo se escucha la de la pestana activa.
        p.addEventListener('animationend', (e) => {
            if (!autoavance || e.animationName !== AVANCE_PESTANA || i !== activo) return;
            mostrar(activo + 1);
        });
    });

    const pausa = motivosDePausa((pausado) => raiz.classList.toggle('en-pausa', pausado));
    if (autoavance) {
        pausa.poner('fuera');
        raiz.classList.add('en-pausa', 'autoavance');
    }

    return {
        visible(si) {
            seVe = si;
            if (si) pausa.quitar('fuera'); else pausa.poner('fuera');
            // La escena activa se anima al verse, no mientras nadie mira
            if (si) animar();
        },
        oculta(si) { if (si) pausa.poner('oculta'); else pausa.quitar('oculta'); },
        mostrar,
        get activo() { return activo; },
    };
}

/**
 * Arranca la portada. Devuelve lo que ha puesto en marcha, para los tests.
 */
export function iniciarPortada(doc = document, win = window) {
    const movimiento = movimientoPermitido(win);
    const hayObservador = typeof win.IntersectionObserver === 'function';

    const pasosRaiz = doc.querySelector('[data-portada-pasos]');
    const pasos = pasosRaiz ? iniciarPasos(pasosRaiz, doc, win, { movimiento: movimiento && hayObservador }) : null;

    // Sin observador no hay forma de saber que se ve: nada se mueve solo
    if (!movimiento || !hayObservador) return { guion: null, pasos, odometros: [] };

    const editor = doc.querySelector('[data-portada-guion]');
    const guion = editor ? iniciarGuion(editor, doc, win) : null;
    const odometros = [...doc.querySelectorAll('.portada-odometro')];
    const rodados = new WeakSet();

    const observador = new win.IntersectionObserver((entradas) => {
        for (const entrada of entradas) {
            const el = entrada.target;
            if (el === editor) guion?.visible(entrada.isIntersecting);
            else if (el === pasosRaiz) pasos?.visible(entrada.isIntersecting);
            else if (entrada.isIntersecting && !rodados.has(el)) {
                rodados.add(el);
                observador.unobserve(el);
                // Despues de que el titular termine de subir
                win.setTimeout(() => rodar(el, doc, win), 500);
            }
        }
    }, { threshold: 0.25 });

    if (editor) observador.observe(editor);
    if (pasosRaiz) observador.observe(pasosRaiz);
    odometros.forEach((el) => observador.observe(el));

    doc.addEventListener('visibilitychange', () => {
        const oculta = doc.visibilityState === 'hidden';
        guion?.oculta(oculta);
        pasos?.oculta(oculta);
    });

    return { guion, pasos, odometros, observador };
}
