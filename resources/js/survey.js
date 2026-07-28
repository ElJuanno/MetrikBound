/**
 * Runtime de la encuesta publicada.
 *
 * Solo lógica condicional por ahora. Importa el MISMO evaluador que usa el
 * editor, y su gemelo PHP valida con las mismas reglas: las tres capas
 * coinciden por construcción, no por repetir la regla tres veces.
 */
import { evaluate } from './builder/conditions.js';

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

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', iniciar);
} else {
  iniciar();
}
