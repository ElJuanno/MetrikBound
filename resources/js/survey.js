/**
 * Runtime de la encuesta publicada: lógica condicional y pasos.
 *
 * Importa el MISMO evaluador que usa el editor, y su gemelo PHP valida con las
 * mismas reglas: las tres capas coinciden por construcción, no por repetir la
 * regla tres veces.
 */
import { evaluate } from './builder/conditions.js';

/**
 * Paginado.
 *
 * El envío sigue siendo uno solo: las páginas son agrupación visual y todos
 * los campos viajan juntos. Así no hay estado parcial que guardar ni
 * respuestas a medias si alguien abandona en el paso 2.
 */
function iniciarPasos() {
  const paginas = [...document.querySelectorAll('.survey-page')];
  const nav = document.querySelector('.page-nav');

  if (paginas.length < 2 || !nav) return;

  const form = document.querySelector('form');
  const btnPrev = nav.querySelector('[data-nav="prev"]');
  const btnNext = nav.querySelector('[data-nav="next"]');
  const enviar = document.querySelector('.submit-wrap');
  const etiqueta = document.getElementById('pageLabel');
  const barra = document.getElementById('pageBar');

  let actual = 0;

  const mostrar = (i) => {
    actual = Math.max(0, Math.min(i, paginas.length - 1));

    paginas.forEach((pag, idx) => {
      const visible = idx === actual;
      pag.hidden = !visible;

      // Un campo de otro paso no puede frenar el envío con su required
      // nativo: el navegador se queja de un control que no se ve.
      pag.querySelectorAll('input, select, textarea').forEach((campo) => {
        if (!visible) {
          if (campo.required) campo.dataset.pageRequired = '1';
          campo.required = false;
        } else if (campo.dataset.pageRequired) {
          campo.required = true;
        }
      });
    });

    btnPrev.disabled = actual === 0;

    const ultimo = actual === paginas.length - 1;
    btnNext.style.display = ultimo ? 'none' : '';
    if (enviar) enviar.style.display = ultimo ? '' : 'none';

    if (etiqueta) etiqueta.textContent = `Paso ${actual + 1} de ${paginas.length}`;
    if (barra) barra.style.width = `${((actual + 1) / paginas.length) * 100}%`;

    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  btnNext.addEventListener('click', () => {
    // Se valida el paso actual antes de avanzar, para no descubrir cinco
    // errores recién al final
    const campos = [...paginas[actual].querySelectorAll('input, select, textarea')];
    const malo = campos.find((c) => !c.checkValidity());

    if (malo) {
      malo.reportValidity();
      return;
    }

    mostrar(actual + 1);
  });

  btnPrev.addEventListener('click', () => mostrar(actual - 1));

  // Si el servidor devolvió errores, arrancar en el primer paso que los tenga
  const conError = document.querySelector('.q-error');
  const pagInicial = conError ? paginas.findIndex((p) => p.contains(conError)) : 0;

  mostrar(pagInicial > 0 ? pagInicial : 0);
}

function iniciar() {
  const condicionales = [...document.querySelectorAll('.s-block[data-condition]')].map((el) => ({
    el,
    condicion: JSON.parse(el.dataset.condition),
  }));

  if (!condicionales.length) return;

  const form = document.querySelector('form');
  if (!form) return;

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

  const refrescar = () => {
    const actuales = respuestas();

    condicionales.forEach(({ el, condicion }) => {
      const visible = evaluate(condicion, actuales);

      el.classList.toggle('is-hidden', !visible);

      // Un campo escondido no puede frenar el envio con su required nativo
      el.querySelectorAll('input, select, textarea').forEach((campo) => {
        if (!visible) {
          if (campo.required) campo.dataset.wasRequired = '1';
          campo.required = false;
        } else if (campo.dataset.wasRequired) {
          campo.required = true;
        }
      });
    });
  };

  form.addEventListener('change', refrescar);
  form.addEventListener('input', refrescar);
  refrescar();
}

function arrancar() {
  iniciar();
  iniciarPasos();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', arrancar);
} else {
  arrancar();
}
