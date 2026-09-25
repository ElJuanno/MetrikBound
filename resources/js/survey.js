/**
 * Runtime de la encuesta publicada.
 *
 * Aqui vive todo lo que pasa entre que alguien abre el enlace y entrega:
 * logica condicional, hojas, avance, validacion junto a la pregunta, borrador
 * local y el estado de envio.
 *
 * Condiciones y hojas van acopladas a proposito. Una condicion puede vaciar
 * una hoja entera, y ese paso no debe existir para quien responde: veria una
 * hoja en blanco con un boton de Siguiente sin haber contestado nada. El
 * evaluador es el mismo que usa el editor, y su gemelo PHP valida con las
 * mismas reglas: las tres capas coinciden por construccion.
 *
 * Lo que se puede separar del DOM esta exportado y tiene sus tests en
 * resources/js/__tests__/survey.test.js.
 */
import { evaluate } from './builder/conditions.js';
import { nextNonEmpty, resolveCurrentPage } from './builder/pages.js';

/* ------------------------------------------------------------------ */
/* Avance                                                              */
/* ------------------------------------------------------------------ */

/**
 * Posicion en las hojas que quedan activas.
 *
 * El total es el de las activas, no el de las que dibujo el servidor: si una
 * condicion vacia una hoja, "Hoja 2 de 3" pasa a ser "de 2".
 *
 * @param {number[]} activas indices de hoja con contenido
 * @param {number} actual
 */
export function progresoDeHojas(activas, actual) {
  const total = Math.max(activas.length, 1);
  const posicion = Math.max(activas.indexOf(actual), 0) + 1;

  return {
    posicion,
    total,
    fraccion: posicion / total,
    texto: `Hoja ${posicion} de ${total}`,
  };
}

/** "3 de 6 respondidas" — con concordancia cuando hay una sola. */
export function textoRespondidas(respondidas, total) {
  return `${respondidas} de ${total} ${total === 1 ? 'respondida' : 'respondidas'}`;
}

/**
 * Cuantas preguntas visibles estan respondidas.
 *
 * Las escondidas por una condicion no cuentan ni arriba ni abajo: no se le
 * puede pedir a nadie que conteste lo que no ve.
 *
 * @param {Array<{visible: boolean, respondida: boolean}>} estados
 */
export function progresoDeRespuestas(estados) {
  const visibles = estados.filter((e) => e.visible);
  const respondidas = visibles.filter((e) => e.respondida).length;
  const total = visibles.length;

  return {
    respondidas,
    total,
    fraccion: total ? respondidas / total : 0,
    texto: textoRespondidas(respondidas, total),
  };
}

/**
 * Si un bloque de pregunta tiene respuesta, a partir de sus campos.
 *
 * Los radios se agrupan por nombre y hacen falta todos los grupos: en la
 * matriz cada fila es un grupo, y una matriz con una fila contestada no esta
 * respondida. El ranking (campos ocultos) y el deslizador (range) siempre
 * llevan un valor aunque nadie los toque, asi que solo cuentan si la persona
 * interactuo con ellos.
 *
 * @param {Array<{type: string, name?: string, checked?: boolean, value?: string}>} campos
 * @param {boolean} tocado
 */
export function bloqueRespondido(campos, tocado = false) {
  const radios = campos.filter((c) => c.type === 'radio');

  if (radios.length) {
    const grupos = new Map();
    radios.forEach((r) => grupos.set(r.name, (grupos.get(r.name) || false) || !!r.checked));

    return [...grupos.values()].every(Boolean);
  }

  const casillas = campos.filter((c) => c.type === 'checkbox');
  if (casillas.length) return casillas.some((c) => c.checked);

  const escritos = campos.filter((c) => !['hidden', 'range'].includes(c.type));
  if (escritos.length) return escritos.some((c) => String(c.value ?? '').trim() !== '');

  return campos.length > 0 && tocado;
}

/**
 * El aviso que va junto a una pregunta obligatoria sin responder.
 *
 * Se escribe aqui y no se toma de validationMessage: ese texto lo pone el
 * navegador en su idioma, y en un Chrome en ingles la encuesta decia
 * "Please select one of these options" en mitad de una hoja en espanol.
 */
export function mensajeFalta(campos) {
  const tipos = new Set(campos.map((c) => c.type));
  const gruposRadio = new Set(campos.filter((c) => c.type === 'radio').map((c) => c.name));

  if (tipos.has('file')) return 'Adjunta un archivo para continuar.';
  if (tipos.has('checkbox')) return 'Marca al menos una opción para continuar.';
  if (gruposRadio.size > 1) return 'Responde todas las filas para continuar.';
  if (tipos.has('radio') || tipos.has('select-one')) return 'Elige una respuesta para continuar.';
  if (tipos.has('date')) return 'Elige una fecha para continuar.';
  if (tipos.has('hidden')) return 'Ordena las opciones para continuar.';

  return 'Escribe tu respuesta para continuar.';
}

/** El aviso para un campo con valor pero mal formado. */
export function mensajeInvalido(campo) {
  const v = campo.validity || {};

  if (v.typeMismatch && campo.type === 'email') return 'Escribe un correo válido, como nombre@correo.com.';
  if (v.typeMismatch) return 'Revisa el formato de esta respuesta.';
  if (v.tooLong) return 'La respuesta es demasiado larga.';
  if (v.rangeUnderflow || v.rangeOverflow) return 'El valor está fuera del rango permitido.';

  return 'Revisa esta respuesta.';
}

/* ------------------------------------------------------------------ */
/* Borrador local                                                      */
/* ------------------------------------------------------------------ */

/*
 * Se guarda en sessionStorage, no en localStorage: vive lo que la pestana y
 * se va con ella. Protege de la recarga por accidente, que es el caso real,
 * sin dejar respuestas de una persona en un ordenador compartido.
 *
 * Cada acceso va en try/catch: en modo privado, con el almacenamiento
 * bloqueado o lleno, getItem/setItem lanzan, y la encuesta tiene que poder
 * contestarse igual.
 */
export const PREFIJO_BORRADOR = 'mb:borrador:';

/** La clave es la ruta del envio, que lleva el token: una por encuesta. */
export function claveBorrador(url) {
  let ruta = String(url || '');

  try {
    ruta = new URL(ruta, 'http://x').pathname;
  } catch {
    // una URL rara se usa tal cual: sigue siendo unica por encuesta
  }

  return PREFIJO_BORRADOR + ruta;
}

/** sessionStorage, o null si el navegador no deja ni tocarlo. */
export function almacenDeSesion(win = globalThis.window) {
  try {
    return win?.sessionStorage ?? null;
  } catch {
    return null;
  }
}

export function leerBorrador(almacen, clave) {
  try {
    const crudo = almacen?.getItem(clave);
    if (!crudo) return null;

    const datos = JSON.parse(crudo);

    if (!datos || datos.v !== 1 || typeof datos.campos !== 'object' || datos.campos === null) {
      return null;
    }

    return datos;
  } catch {
    return null;
  }
}

/** @returns {boolean} si quedo guardado */
export function guardarBorrador(almacen, clave, campos, ahora = Date.now()) {
  try {
    if (!almacen) return false;

    // Nada que guardar: se borra en vez de dejar un borrador vacio que
    // luego anunciaria "recuperamos tus respuestas" sin haber ninguna.
    if (!Object.keys(campos).length) {
      almacen.removeItem(clave);
      return true;
    }

    almacen.setItem(clave, JSON.stringify({ v: 1, t: ahora, campos }));
    return true;
  } catch {
    return false;
  }
}

export function borrarBorrador(almacen, clave) {
  try {
    almacen?.removeItem(clave);
    return true;
  } catch {
    return false;
  }
}

/** Solo lo que es respuesta: ni el token CSRF ni el modo de vista previa. */
const esCampoDeRespuesta = (el) => typeof el.name === 'string' && el.name.startsWith('answers[');

/**
 * Las respuestas del formulario como {nombre: [valores]}.
 *
 * Los archivos no se guardan: un navegador no deja volver a poner un fichero
 * en un input. Ranking y deslizador solo si la persona los toco, por la
 * misma razon que en bloqueRespondido().
 */
export function serializarFormulario(form) {
  const campos = {};

  [...form.elements].forEach((el) => {
    if (!esCampoDeRespuesta(el) || el.disabled) return;
    if (['file', 'submit', 'button', 'reset'].includes(el.type)) return;
    if ((el.type === 'hidden' || el.type === 'range') && !el.closest('[data-tocado]')) return;
    if ((el.type === 'radio' || el.type === 'checkbox') && !el.checked) return;
    if (el.type !== 'radio' && el.type !== 'checkbox' && el.type !== 'hidden' && String(el.value).trim() === '') return;

    (campos[el.name] ||= []).push(el.value);
  });

  return campos;
}

/**
 * Devuelve las respuestas guardadas a sus campos.
 *
 * Lo que ya no existe (el autor cambio la encuesta entre medias) se ignora en
 * vez de romper. El ranking se reordena en el DOM segun las posiciones
 * guardadas, porque su respuesta es el orden y no solo el valor oculto.
 *
 * @returns {number} cuantos campos se restauraron
 */
export function restaurarFormulario(form, campos) {
  let restaurados = 0;

  [...form.elements].forEach((el) => {
    if (!esCampoDeRespuesta(el) || !(el.name in campos)) return;
    if (el.type === 'file') return;

    const valores = campos[el.name].map(String);

    if (el.type === 'radio' || el.type === 'checkbox') {
      const marcar = valores.includes(el.value);
      if (marcar) restaurados++;
      el.checked = marcar;
      return;
    }

    el.value = valores[0] ?? '';
    restaurados++;

    if (el.type === 'hidden' || el.type === 'range') {
      el.closest('.s-block')?.setAttribute('data-tocado', '1');
    }

    // El deslizador pinta su valor con un oninput propio
    if (el.type === 'range') el.dispatchEvent(new Event('input', { bubbles: false }));
  });

  form.querySelectorAll('.rank-list').forEach((lista) => {
    const items = [...lista.querySelectorAll('.rank-item')];
    const posicion = (item) => Number(item.querySelector('input[type="hidden"]')?.value) || 0;

    items
      .slice()
      .sort((a, b) => posicion(a) - posicion(b))
      .forEach((item, i) => {
        lista.appendChild(item);
        const marca = item.querySelector('.rank-pos');
        if (marca) marca.textContent = String(i + 1);
      });
  });

  return restaurados;
}

/* ------------------------------------------------------------------ */
/* Pagina                                                              */
/* ------------------------------------------------------------------ */

const sinMovimiento = (win) => {
  try {
    return !!win.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  } catch {
    return false;
  }
};

/** Campos de respuesta de un bloque de pregunta. */
const camposDe = (bloque) =>
  [...bloque.querySelectorAll('input, select, textarea')].filter(esCampoDeRespuesta);

const describir = (c) => ({ type: c.type, name: c.name, checked: c.checked, value: c.value });

export function iniciar(doc = document, win = window) {
  const almacen = almacenDeSesion(win);

  // Pantalla de cierre: la entrega llego, el borrador ya no es de nadie.
  const enviada = doc.querySelector('[data-borrador-enviado]');
  if (enviada) borrarBorrador(almacen, claveBorrador(enviada.dataset.borradorEnviado));

  const form = doc.querySelector('form[data-encuesta]');
  if (!form) return null;

  const clave = claveBorrador(form.dataset.borrador || form.getAttribute('action'));

  // La validacion la hace este script para poder poner el aviso junto a la
  // pregunta. Se desactiva la nativa desde aqui y no en el HTML: sin JS, el
  // navegador sigue validando por su cuenta.
  form.noValidate = true;

  const paginas = [...form.querySelectorAll('.survey-page')];
  const varias = paginas.length > 1;
  const nav = form.querySelector('.page-nav');
  const envio = form.querySelector('.submit-wrap');
  const btnEnviar = form.querySelector('[data-enviar]');
  const textoEnviar = form.querySelector('[data-enviar-texto]');
  const btnPrev = nav?.querySelector('[data-nav="prev"]');
  const btnNext = nav?.querySelector('[data-nav="next"]');
  const navHoja = nav?.querySelector('[data-nav-hoja]');
  const hoja = form.querySelector('.survey-sheet');

  const progHoja = form.querySelector('[data-progreso-hoja]');
  const progCuenta = form.querySelector('[data-progreso-cuenta]');
  const progBarra = form.querySelector('[data-progreso-barra]');
  const progRelleno = progBarra?.querySelector('.progreso-relleno');
  const anuncio = form.querySelector('[data-anuncio]');
  const aviso = form.querySelector('[data-borrador-aviso]');

  const preguntas = [...form.querySelectorAll('.s-block[data-question]')];

  const condicionales = [...form.querySelectorAll('.s-block[data-condition]')].map((el) => {
    let condicion = null;

    try {
      condicion = JSON.parse(el.dataset.condition);
    } catch {
      // una condicion ilegible deja el bloque a la vista, como el servidor
    }

    return { el, condicion };
  });

  let actual = 0;
  let activas = [0];
  let enviando = false;

  const visible = (bloque) => !bloque.classList.contains('is-hidden');
  const respondido = (bloque) => bloqueRespondido(camposDe(bloque).map(describir), !!bloque.dataset.tocado);

  /** Respuestas actuales del formulario, indexadas por block id. */
  const respuestas = () => {
    const mapa = {};

    preguntas.forEach((el) => {
      const puestos = camposDe(el).filter((c) =>
        c.type === 'radio' || c.type === 'checkbox' ? c.checked : c.value !== ''
      );

      if (!puestos.length || !el.dataset.blockId) return;

      mapa[el.dataset.blockId] = puestos.length === 1 ? puestos[0].value : puestos.map((c) => c.value);
    });

    return mapa;
  };

  /** Un campo que no se ve no puede frenar el envio con su required nativo. */
  const ajustarRequired = (raiz, esVisible, marca) => {
    raiz.querySelectorAll('input, select, textarea').forEach((campo) => {
      if (!esVisible) {
        if (campo.required) campo.dataset[marca] = '1';
        campo.required = false;
      } else if (campo.dataset[marca]) {
        campo.required = true;
      }
    });
  };

  /** Aplica las condiciones y devuelve las hojas que quedan con contenido. */
  const aplicarCondiciones = () => {
    if (condicionales.length) {
      const actuales = respuestas();

      condicionales.forEach(({ el, condicion }) => {
        const ve = condicion ? evaluate(condicion, actuales) : true;

        el.classList.toggle('is-hidden', !ve);
        ajustarRequired(el, ve, 'wasRequired');
      });
    }

    if (!varias) return [0];

    // Una hoja cuenta si le queda al menos un bloque a la vista
    return paginas
      .map((pag, i) => ({ i, tiene: [...pag.querySelectorAll('.s-block')].some(visible) }))
      .filter((p) => p.tiene)
      .map((p) => p.i);
  };

  const pintarProgreso = () => {
    const r = progresoDeRespuestas(preguntas.map((b) => ({ visible: visible(b), respondida: respondido(b) })));
    const h = progresoDeHojas(activas, actual);

    // Con varias hojas la barra mide hojas; con una, respuestas. Una sola
    // medida por barra: mezclar las dos en el mismo trazo no se lee.
    const fraccion = varias ? h.fraccion : r.fraccion;
    const texto = varias ? h.texto : r.texto;

    if (progHoja && varias) progHoja.textContent = h.texto;
    if (progCuenta) progCuenta.textContent = r.texto;
    if (navHoja) navHoja.textContent = h.texto;

    if (progBarra) {
      progBarra.setAttribute('aria-valuenow', String(Math.round(fraccion * 100)));
      progBarra.setAttribute('aria-valuetext', texto);
    }

    progRelleno?.style.setProperty('--avance', String(Math.round(fraccion * 10000) / 10000));
  };

  const pintarPasos = () => {
    if (!varias) return;

    actual = resolveCurrentPage(activas, actual);

    paginas.forEach((pag, i) => {
      const ve = i === actual;
      pag.hidden = !ve;
      ajustarRequired(pag, ve, 'pageRequired');

      const titulo = pag.querySelector('[data-hoja-titulo]');
      const n = activas.indexOf(i);
      if (titulo && n > -1) titulo.textContent = `Hoja ${n + 1} de ${activas.length}`;
    });

    const hayAnterior = nextNonEmpty(activas, actual, -1) !== null;
    const haySiguiente = nextNonEmpty(activas, actual, 1) !== null;

    // Atras se esconde sin mover a Siguiente: visibility conserva el hueco
    if (btnPrev) btnPrev.style.visibility = hayAnterior ? '' : 'hidden';
    if (btnNext) btnNext.style.display = haySiguiente ? '' : 'none';
    if (envio) envio.style.display = haySiguiente ? 'none' : '';

    // Con un solo paso activo la navegacion sobra
    if (nav) nav.style.display = activas.length > 1 ? '' : 'none';
  };

  const refrescar = () => {
    activas = aplicarCondiciones();
    pintarPasos();
    pintarProgreso();
  };

  /* --- Avisos junto a la pregunta --------------------------------- */

  const idAviso = (bloque) => `falta-${bloque.dataset.question}`;

  const describidos = (bloque) => [
    ...camposDe(bloque).filter((c) => c.type !== 'hidden'),
    ...bloque.querySelectorAll('[role="radiogroup"], [role="group"], [role="list"]'),
  ];

  const marcarFalta = (bloque, mensaje) => {
    bloque.classList.add('falta');

    let p = bloque.querySelector('.q-error[data-falta]');
    if (!p) {
      p = doc.createElement('p');
      p.className = 'q-error';
      p.dataset.falta = '1';
      p.id = idAviso(bloque);
      bloque.appendChild(p);
    }
    p.textContent = mensaje;

    describidos(bloque).forEach((el) => {
      if (el.matches('input, select, textarea')) el.setAttribute('aria-invalid', 'true');
      const ids = new Set((el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
      ids.add(p.id);
      el.setAttribute('aria-describedby', [...ids].join(' '));
    });
  };

  const limpiarFalta = (bloque) => {
    if (!bloque.classList.contains('falta') && !bloque.querySelector('.q-error')) return;

    bloque.classList.remove('falta');
    // Tambien el aviso del servidor: una vez arreglada, la pregunta no
    // puede seguir diciendo que falta.
    bloque.querySelectorAll('.q-error').forEach((p) => p.remove());

    describidos(bloque).forEach((el) => {
      el.removeAttribute('aria-invalid');
      const ids = (el.getAttribute('aria-describedby') || '')
        .split(/\s+/)
        .filter((id) => id && id !== idAviso(bloque));
      if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
      else el.removeAttribute('aria-describedby');
    });
  };

  /** Que le falta a una pregunta, o null si esta bien. */
  const problemaDe = (bloque) => {
    if (!visible(bloque)) return null;

    const campos = camposDe(bloque);
    const obligatoria = bloque.dataset.obligatoria === '1' || campos.some((c) => c.required);

    if (obligatoria && !respondido(bloque)) return mensajeFalta(campos.map(describir));

    // Con valor pero mal formado (un correo sin arroba)
    const malo = campos.find((c) => c.type !== 'hidden' && c.value !== '' && !c.checkValidity());

    return malo ? mensajeInvalido(malo) : null;
  };

  const revisar = (bloques) =>
    bloques.map((bloque) => ({ bloque, mensaje: problemaDe(bloque) })).filter((p) => p.mensaje);

  const irAlBloque = (bloque) => {
    const campo =
      camposDe(bloque).find((c) => c.type !== 'hidden' && c.checked) ||
      camposDe(bloque).find((c) => c.type !== 'hidden') ||
      bloque.querySelector('.rank-item');

    campo?.focus({ preventScroll: true });
    bloque.scrollIntoView?.({ behavior: sinMovimiento(win) ? 'auto' : 'smooth', block: 'center' });
  };

  const anunciar = (texto) => {
    if (!anuncio) return;
    // Vaciar primero: repetir el mismo texto no volveria a leerse
    anuncio.textContent = '';
    win.setTimeout(() => {
      anuncio.textContent = texto;
    }, 60);
  };

  const mostrarProblemas = (problemas) => {
    problemas.forEach(({ bloque, mensaje }) => marcarFalta(bloque, mensaje));

    const n = problemas.length;
    anunciar(n === 1 ? 'Falta responder una pregunta.' : `Faltan ${n} preguntas por responder.`);

    const primero = problemas[0].bloque;
    const suHoja = paginas.findIndex((p) => p.contains(primero));

    if (varias && suHoja > -1 && suHoja !== actual) {
      cambiarHoja(suHoja, suHoja > actual ? 1 : -1, false);
    }

    irAlBloque(primero);
  };

  /* --- Cambio de hoja --------------------------------------------- */

  const cambiarHoja = (destino, direccion, enfocarTitulo = true) => {
    actual = destino;
    pintarPasos();
    pintarProgreso();

    const pag = paginas[actual];

    if (pag && !sinMovimiento(win)) {
      pag.classList.remove('hoja-entra', 'hacia-atras');
      // Forzar el reflujo reinicia la animacion si se vuelve rapido
      void pag.offsetWidth;
      pag.classList.add('hoja-entra');
      pag.classList.toggle('hacia-atras', direccion < 0);
      pag.addEventListener('animationend', () => pag.classList.remove('hoja-entra', 'hacia-atras'), { once: true });
    }

    if (!enfocarTitulo) return;

    hoja?.scrollIntoView?.({ behavior: sinMovimiento(win) ? 'auto' : 'smooth', block: 'start' });

    // Sin mover el foco, se quedaba en el boton de la hoja anterior, que
    // desaparece: caia al <body> y el lector de pantalla no decia nada.
    pag?.querySelector('[data-hoja-titulo]')?.focus({ preventScroll: true });
  };

  const irA = (direccion) => {
    activas = aplicarCondiciones();
    const destino = nextNonEmpty(activas, actual, direccion);

    if (destino === null) return;

    if (direccion > 0) {
      // Se valida la hoja antes de avanzar, para no descubrir cinco
      // errores recien al final
      const problemas = revisar(preguntas.filter((b) => paginas[actual]?.contains(b)));

      if (problemas.length) {
        mostrarProblemas(problemas);
        return;
      }
    }

    cambiarHoja(destino, direccion);
  };

  /* --- Borrador --------------------------------------------------- */

  let temporizador = null;

  const guardarYa = () => {
    win.clearTimeout(temporizador);
    guardarBorrador(almacen, clave, serializarFormulario(form));
  };

  const guardarLuego = () => {
    win.clearTimeout(temporizador);
    temporizador = win.setTimeout(guardarYa, 300);
  };

  /* --- Eventos ---------------------------------------------------- */

  const alCambiar = (e) => {
    const bloque = e.target.closest?.('.s-block');

    if (bloque) {
      bloque.dataset.tocado = '1';
      // La correccion se reconoce en cuanto ocurre, no al volver a enviar
      if (bloque.classList.contains('falta') || bloque.querySelector('.q-error')) {
        if (!problemaDe(bloque)) limpiarFalta(bloque);
      }
    }

    refrescar();
    guardarLuego();
  };

  form.addEventListener('change', alCambiar);
  form.addEventListener('input', alCambiar);

  btnNext?.addEventListener('click', () => irA(1));
  btnPrev?.addEventListener('click', () => irA(-1));

  form.addEventListener('submit', (e) => {
    if (enviando) {
      e.preventDefault();
      return;
    }

    activas = aplicarCondiciones();

    // Enter en un campo de una hoja que no es la ultima: avanza, no entrega
    if (varias && nextNonEmpty(activas, actual, 1) !== null) {
      e.preventDefault();
      irA(1);
      return;
    }

    const problemas = revisar(preguntas);

    if (problemas.length) {
      e.preventDefault();
      mostrarProblemas(problemas);
      return;
    }

    enviando = true;
    // Se guarda antes de salir: si el servidor devuelve errores, al volver
    // las respuestas siguen ahi. Se borra cuando llega la pantalla de cierre.
    guardarYa();

    if (btnEnviar) {
      btnEnviar.setAttribute('aria-busy', 'true');
      btnEnviar.disabled = true;
    }
    if (textoEnviar) textoEnviar.textContent = 'Enviando…';
  });

  // Volver con el boton Atras del navegador restaura la pagina de la cache
  // tal como quedo: con el boton bloqueado en "Enviando…".
  win.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    enviando = false;
    btnEnviar?.removeAttribute('aria-busy');
    if (btnEnviar) btnEnviar.disabled = false;
    if (textoEnviar) textoEnviar.textContent = 'Enviar respuestas';
  });

  win.addEventListener('pagehide', guardarYa);

  /* --- Arranque --------------------------------------------------- */

  const errorServidor = form.querySelector('.q-error');
  const borrador = leerBorrador(almacen, clave);
  const restaurados = borrador ? restaurarFormulario(form, borrador.campos) : 0;

  // El servidor no devuelve las respuestas al fallar la validacion: sin el
  // borrador, un error en la pregunta 9 vaciaba las otras ocho.
  if (restaurados > 0 && !errorServidor && aviso) {
    aviso.hidden = false;
  }

  aviso?.querySelector('[data-borrador-descartar]')?.addEventListener('click', () => {
    borrarBorrador(almacen, clave);
    form.reset();
    // reset() devuelve el deslizador a su minimo pero no repinta su valor
    form.querySelectorAll('input[type="range"]').forEach((r) => r.dispatchEvent(new Event('input')));
    preguntas.forEach((b) => {
      delete b.dataset.tocado;
      limpiarFalta(b);
    });

    // El ranking vuelve al orden en que lo puso el autor
    form.querySelectorAll('.rank-list').forEach((lista) => {
      const indice = (item) => Number((item.querySelector('input[type="hidden"]')?.name.match(/\[(\d+)\]$/) || [])[1]) || 0;
      [...lista.querySelectorAll('.rank-item')]
        .sort((a, b) => indice(a) - indice(b))
        .forEach((item, i) => {
          lista.appendChild(item);
          item.querySelector('.rank-pos').textContent = String(i + 1);
          item.querySelector('input[type="hidden"]').value = String(i + 1);
        });
    });

    const texto = aviso.querySelector('[data-borrador-texto]');
    if (texto) texto.textContent = 'Listo: empiezas de cero.';
    aviso.querySelector('[data-borrador-descartar]')?.remove();
    aviso.focus({ preventScroll: true });

    refrescar();
  });

  // Si el servidor devolvio errores, arrancar en la hoja donde esten y
  // marcarlos igual que los del navegador
  if (errorServidor) {
    const i = paginas.findIndex((p) => p.contains(errorServidor));
    if (i > -1) actual = i;

    form.querySelectorAll('.q-error').forEach((p) => p.closest('.s-block')?.classList.add('falta'));
  }

  refrescar();

  return { refrescar, irA, estado: () => ({ actual, activas: [...activas], enviando }) };
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => iniciar());
  } else {
    iniciar();
  }
}
