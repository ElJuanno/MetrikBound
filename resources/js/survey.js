/**
 * Runtime de la encuesta publicada: lógica condicional y pasos.
 *
 * Las dos cosas van acopladas a propósito. Una condición puede vaciar una
 * página entera, y ese paso no debe existir para quien responde: vería una
 * hoja en blanco con un botón de Siguiente sin haber contestado nada.
 *
 * El evaluador es el mismo que usa el editor, y su gemelo PHP valida con las
 * mismas reglas: las tres capas coinciden por construcción.
 */
import { evaluate } from './builder/conditions.js';
import { nextNonEmpty, resolveCurrentPage } from './builder/pages.js';

function iniciar() {
  const form = document.querySelector('form');
  if (!form) return;

  const paginas = [...document.querySelectorAll('.survey-page')];
  const nav = document.querySelector('.page-nav');
  const enviar = document.querySelector('.submit-wrap');

  const condicionales = [...document.querySelectorAll('.s-block[data-condition]')].map((el) => ({
    el,
    condicion: JSON.parse(el.dataset.condition),
  }));

  if (!condicionales.length && paginas.length < 2) return;

  const btnPrev = nav?.querySelector('[data-nav="prev"]');
  const btnNext = nav?.querySelector('[data-nav="next"]');
  const etiqueta = document.getElementById('pageLabel');
  const barra = document.getElementById('pageBar');

  let actual = 0;

  /** Respuestas actuales del formulario, indexadas por block id. */
  const respuestas = () => {
    const mapa = {};

    document.querySelectorAll('.s-block[data-block-id][data-question]').forEach((el) => {
      const campos = [...form.querySelectorAll(`[name^="answers[${el.dataset.question}]"]`)];

      const puestos = campos.filter((c) =>
        c.type === 'radio' || c.type === 'checkbox' ? c.checked : c.value !== ''
      );

      if (!puestos.length) return;

      mapa[el.dataset.blockId] =
        puestos.length === 1 ? puestos[0].value : puestos.map((c) => c.value);
    });

    return mapa;
  };

  /** Un campo que no se ve no puede frenar el envío con su required nativo. */
  const ajustarRequired = (raiz, visible, marca) => {
    raiz.querySelectorAll('input, select, textarea').forEach((campo) => {
      if (!visible) {
        if (campo.required) campo.dataset[marca] = '1';
        campo.required = false;
      } else if (campo.dataset[marca]) {
        campo.required = true;
      }
    });
  };

  /** Aplica las condiciones y devuelve las páginas que quedan con contenido. */
  const aplicarCondiciones = () => {
    const actuales = respuestas();

    condicionales.forEach(({ el, condicion }) => {
      const visible = evaluate(condicion, actuales);

      el.classList.toggle('is-hidden', !visible);
      ajustarRequired(el, visible, 'wasRequired');
    });

    if (paginas.length < 2) return [0];

    // Una página cuenta si le queda al menos un bloque a la vista
    return paginas
      .map((pag, i) => ({
        i,
        tiene: [...pag.querySelectorAll('.s-block')].some(
          (b) => !b.classList.contains('is-hidden')
        ),
      }))
      .filter((p) => p.tiene)
      .map((p) => p.i);
  };

  const pintarPasos = (activas) => {
    if (!nav || paginas.length < 2) return;

    actual = resolveCurrentPage(activas, actual);

    paginas.forEach((pag, i) => {
      const visible = i === actual;
      pag.hidden = !visible;
      ajustarRequired(pag, visible, 'pageRequired');
    });

    const posicion = activas.indexOf(actual) + 1;
    const hayAnterior = nextNonEmpty(activas, actual, -1) !== null;
    const haySiguiente = nextNonEmpty(activas, actual, 1) !== null;

    if (btnPrev) btnPrev.disabled = !hayAnterior;
    if (btnNext) btnNext.style.display = haySiguiente ? '' : 'none';
    if (enviar) enviar.style.display = haySiguiente ? 'none' : '';

    // El total cambia si una condición vacía un paso: se muestra el real
    if (etiqueta) etiqueta.textContent = `Paso ${posicion} de ${activas.length}`;
    if (barra) barra.style.width = `${(posicion / Math.max(activas.length, 1)) * 100}%`;

    // Con un solo paso activo la navegación sobra
    nav.style.display = activas.length > 1 ? '' : 'none';
  };

  const refrescar = () => pintarPasos(aplicarCondiciones());

  const irA = (direccion) => {
    const activas = aplicarCondiciones();
    const destino = nextNonEmpty(activas, actual, direccion);

    if (destino === null) return;

    if (direccion > 0) {
      // Se valida el paso actual antes de avanzar, para no descubrir cinco
      // errores recién al final
      const malo = [...paginas[actual].querySelectorAll('input, select, textarea')].find(
        (c) => !c.checkValidity()
      );

      if (malo) {
        malo.reportValidity();
        return;
      }
    }

    actual = destino;
    pintarPasos(activas);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  btnNext?.addEventListener('click', () => irA(1));
  btnPrev?.addEventListener('click', () => irA(-1));

  form.addEventListener('change', refrescar);
  form.addEventListener('input', refrescar);

  // Si el servidor devolvió errores, arrancar donde estén
  const conError = document.querySelector('.q-error');
  if (conError) {
    const i = paginas.findIndex((p) => p.contains(conError));
    if (i > -1) actual = i;
  }

  refrescar();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', iniciar);
} else {
  iniciar();
}
