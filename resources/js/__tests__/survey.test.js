import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
  PREFIJO_BORRADOR,
  almacenDeSesion,
  bloqueRespondido,
  borrarBorrador,
  claveBorrador,
  guardarBorrador,
  iniciar,
  leerBorrador,
  mensajeFalta,
  mensajeInvalido,
  progresoDeHojas,
  progresoDeRespuestas,
  restaurarFormulario,
  serializarFormulario,
  textoRespondidas,
} from '../survey.js';

/** Un almacen en memoria con la misma interfaz que sessionStorage. */
function almacenFalso() {
  const datos = new Map();
  return {
    getItem: (k) => (datos.has(k) ? datos.get(k) : null),
    setItem: (k, v) => datos.set(k, String(v)),
    removeItem: (k) => datos.delete(k),
    datos,
  };
}

/** Lo que pasa en modo privado o con el almacenamiento bloqueado. */
const almacenQueFalla = {
  getItem() { throw new Error('SecurityError'); },
  setItem() { throw new Error('QuotaExceededError'); },
  removeItem() { throw new Error('SecurityError'); },
};

describe('avance por hojas', () => {
  it('dice en que hoja se esta y cuanto se avanzo', () => {
    expect(progresoDeHojas([0, 1, 2], 1)).toEqual({
      posicion: 2, total: 3, fraccion: 2 / 3, texto: 'Hoja 2 de 3',
    });
  });

  it('cuenta solo las hojas activas: una condicion que vacia una hoja baja el total', () => {
    // La hoja 1 quedo vacia: la 2 es ahora la segunda de dos
    expect(progresoDeHojas([0, 2], 2).texto).toBe('Hoja 2 de 2');
    expect(progresoDeHojas([0, 2], 2).fraccion).toBe(1);
  });

  it('no se rompe sin hojas activas ni con una hoja fuera de la lista', () => {
    expect(progresoDeHojas([], 0).texto).toBe('Hoja 1 de 1');
    expect(progresoDeHojas([0, 1], 5).posicion).toBe(1);
  });
});

describe('avance por respuestas', () => {
  it('cuenta las respondidas entre las visibles', () => {
    const r = progresoDeRespuestas([
      { visible: true, respondida: true },
      { visible: true, respondida: false },
      { visible: true, respondida: true },
      { visible: true, respondida: false },
    ]);

    expect(r.respondidas).toBe(2);
    expect(r.total).toBe(4);
    expect(r.fraccion).toBe(0.5);
    expect(r.texto).toBe('2 de 4 respondidas');
  });

  it('lo que una condicion esconde no cuenta ni arriba ni abajo', () => {
    const r = progresoDeRespuestas([
      { visible: true, respondida: true },
      { visible: false, respondida: false },
    ]);

    expect(r.texto).toBe('1 de 1 respondida');
    expect(r.fraccion).toBe(1);
  });

  it('sin preguntas la fraccion es cero, no NaN', () => {
    expect(progresoDeRespuestas([]).fraccion).toBe(0);
  });

  it('concuerda en singular', () => {
    expect(textoRespondidas(0, 1)).toBe('0 de 1 respondida');
    expect(textoRespondidas(3, 6)).toBe('3 de 6 respondidas');
  });
});

describe('cuando una pregunta esta respondida', () => {
  const radio = (name, checked = false) => ({ type: 'radio', name, checked, value: 'x' });

  it('un grupo de radios necesita uno marcado', () => {
    expect(bloqueRespondido([radio('a'), radio('a')])).toBe(false);
    expect(bloqueRespondido([radio('a'), radio('a', true)])).toBe(true);
  });

  it('la matriz necesita todas sus filas, no una', () => {
    const matriz = [radio('a[0]', true), radio('a[0]'), radio('a[1]'), radio('a[1]')];
    expect(bloqueRespondido(matriz)).toBe(false);

    matriz[3].checked = true;
    expect(bloqueRespondido(matriz)).toBe(true);
  });

  it('las casillas con una marcada basta', () => {
    expect(bloqueRespondido([{ type: 'checkbox', checked: false }, { type: 'checkbox', checked: true }])).toBe(true);
    expect(bloqueRespondido([{ type: 'checkbox', checked: false }])).toBe(false);
  });

  it('el texto con solo espacios no es una respuesta', () => {
    expect(bloqueRespondido([{ type: 'text', value: '   ' }])).toBe(false);
    expect(bloqueRespondido([{ type: 'text', value: 'Nilo' }])).toBe(true);
    expect(bloqueRespondido([{ type: 'select-one', value: '' }])).toBe(false);
  });

  it('el ranking siempre trae valor: solo cuenta si la persona lo toco', () => {
    const ranking = [{ type: 'hidden', value: '1' }, { type: 'hidden', value: '2' }];
    expect(bloqueRespondido(ranking, false)).toBe(false);
    expect(bloqueRespondido(ranking, true)).toBe(true);
    expect(bloqueRespondido([{ type: 'range', value: '1' }], false)).toBe(false);
  });

  it('un bloque sin campos no esta respondido', () => {
    expect(bloqueRespondido([], true)).toBe(false);
  });
});

describe('avisos junto a la pregunta', () => {
  it('cada tipo de control pide lo suyo, en espanol', () => {
    expect(mensajeFalta([{ type: 'radio', name: 'a' }])).toBe('Elige una respuesta para continuar.');
    expect(mensajeFalta([{ type: 'select-one', name: 'a' }])).toBe('Elige una respuesta para continuar.');
    expect(mensajeFalta([{ type: 'checkbox', name: 'a[]' }])).toBe('Marca al menos una opción para continuar.');
    expect(mensajeFalta([{ type: 'radio', name: 'a[0]' }, { type: 'radio', name: 'a[1]' }]))
      .toBe('Responde todas las filas para continuar.');
    expect(mensajeFalta([{ type: 'text', name: 'a' }])).toBe('Escribe tu respuesta para continuar.');
    expect(mensajeFalta([{ type: 'file', name: 'a' }])).toBe('Adjunta un archivo para continuar.');
    expect(mensajeFalta([{ type: 'date', name: 'a' }])).toBe('Elige una fecha para continuar.');
  });

  it('un correo mal escrito da un ejemplo en vez del texto del navegador', () => {
    expect(mensajeInvalido({ type: 'email', validity: { typeMismatch: true } }))
      .toBe('Escribe un correo válido, como nombre@correo.com.');
    expect(mensajeInvalido({ type: 'text', validity: {} })).toBe('Revisa esta respuesta.');
  });
});

describe('borrador local', () => {
  it('la clave es la ruta del envio, igual con URL absoluta o relativa', () => {
    expect(claveBorrador('http://localhost/s/abc/submit')).toBe(`${PREFIJO_BORRADOR}/s/abc/submit`);
    expect(claveBorrador('/s/abc/submit')).toBe(`${PREFIJO_BORRADOR}/s/abc/submit`);
  });

  it('guarda y lee de vuelta', () => {
    const a = almacenFalso();
    expect(guardarBorrador(a, 'k', { 'answers[0]': ['Sí'] }, 123)).toBe(true);
    expect(leerBorrador(a, 'k')).toEqual({ v: 1, t: 123, campos: { 'answers[0]': ['Sí'] } });

    expect(borrarBorrador(a, 'k')).toBe(true);
    expect(leerBorrador(a, 'k')).toBeNull();
  });

  it('un borrador vacio se borra en vez de guardarse', () => {
    const a = almacenFalso();
    guardarBorrador(a, 'k', { 'answers[0]': ['x'] });
    guardarBorrador(a, 'k', {});
    expect(a.datos.has('k')).toBe(false);
  });

  it('lo corrupto o de otra version se ignora', () => {
    const a = almacenFalso();
    a.setItem('k', '{no es json');
    expect(leerBorrador(a, 'k')).toBeNull();

    a.setItem('k', JSON.stringify({ v: 9, campos: {} }));
    expect(leerBorrador(a, 'k')).toBeNull();

    a.setItem('k', JSON.stringify({ v: 1, campos: null }));
    expect(leerBorrador(a, 'k')).toBeNull();
  });

  it('en modo privado nada lanza: la encuesta sigue', () => {
    expect(() => guardarBorrador(almacenQueFalla, 'k', { a: ['1'] })).not.toThrow();
    expect(guardarBorrador(almacenQueFalla, 'k', { a: ['1'] })).toBe(false);
    expect(leerBorrador(almacenQueFalla, 'k')).toBeNull();
    expect(borrarBorrador(almacenQueFalla, 'k')).toBe(false);
    expect(guardarBorrador(null, 'k', { a: ['1'] })).toBe(false);
  });

  it('si el navegador no deja ni leer sessionStorage, se trabaja sin el', () => {
    const win = {};
    Object.defineProperty(win, 'sessionStorage', { get() { throw new Error('SecurityError'); } });
    expect(almacenDeSesion(win)).toBeNull();
  });
});

/* ------------------------------------------------------------------ */
/* Con el DOM: el HTML que dibuja show.blade.php, reducido             */
/* ------------------------------------------------------------------ */

const PREGUNTA_RADIO = (i, id, { obligatoria = false } = {}) => `
  <div class="s-block" data-block-id="${id}" data-question="${i}" ${obligatoria ? 'data-obligatoria="1"' : ''}>
    <div role="radiogroup" aria-label="Pregunta ${id}">
      <label class="q-opt"><input type="radio" name="answers[${i}]" value="Sí" ${obligatoria ? 'required' : ''}><span>Sí</span></label>
      <label class="q-opt"><input type="radio" name="answers[${i}]" value="No" ${obligatoria ? 'required' : ''}><span>No</span></label>
    </div>
  </div>`;

function montar({ hojas, extra = '' }) {
  const varias = hojas.length > 1;

  document.body.innerHTML = `
    <form action="/s/tok/submit" data-encuesta data-borrador="http://localhost/s/tok/submit">
      <input type="hidden" name="_token" value="secreto">
      <div class="progreso" data-progreso>
        <span data-progreso-hoja>${varias ? `Hoja 1 de ${hojas.length}` : 'Tu avance'}</span>
        <span data-progreso-cuenta></span>
        <div role="progressbar" data-progreso-barra><span class="progreso-relleno"></span></div>
      </div>
      <div class="borrador-aviso" data-borrador-aviso hidden tabindex="-1">
        <span data-borrador-texto>Recuperamos lo que habías respondido.</span>
        <button type="button" data-borrador-descartar>Empezar de cero</button>
      </div>
      <p data-anuncio></p>
      <div class="survey-sheet">
        ${hojas.map((contenido, p) => `
          <div class="survey-page" data-page="${p}" ${p > 0 ? 'hidden' : ''}>
            ${varias ? `<h2 tabindex="-1" data-hoja-titulo>Hoja ${p + 1} de ${hojas.length}</h2>` : ''}
            ${contenido}
          </div>`).join('')}
      </div>
      ${varias ? `
        <div class="page-nav">
          <button type="button" data-nav="prev">Atrás</button>
          <span data-nav-hoja></span>
          <button type="button" data-nav="next">Siguiente</button>
        </div>` : ''}
      <div class="submit-wrap">
        <button type="submit" data-enviar><span data-enviar-texto>Enviar respuestas</span></button>
      </div>
      ${extra}
    </form>`;

  return document.querySelector('form');
}

const marcar = (selector) => {
  const el = document.querySelector(selector);
  el.checked = true;
  el.dispatchEvent(new Event('change', { bubbles: true }));
};

const enviar = (form) => {
  const e = new Event('submit', { cancelable: true, bubbles: true });
  form.dispatchEvent(e);
  return e;
};

describe('la pagina publica', () => {
  beforeEach(() => {
    sessionStorage.clear();
  });

  afterEach(() => {
    document.body.innerHTML = '';
  });

  it('en una sola hoja, la barra avanza con cada pregunta respondida', () => {
    montar({ hojas: [PREGUNTA_RADIO(0, 'a') + PREGUNTA_RADIO(1, 'b')] });
    iniciar(document, window);

    const barra = document.querySelector('[data-progreso-barra]');
    expect(barra.getAttribute('aria-valuenow')).toBe('0');
    expect(document.querySelector('[data-progreso-cuenta]').textContent).toBe('0 de 2 respondidas');

    marcar('input[name="answers[0]"][value="No"]');

    expect(barra.getAttribute('aria-valuenow')).toBe('50');
    expect(barra.getAttribute('aria-valuetext')).toBe('1 de 2 respondidas');
    expect(document.querySelector('.progreso-relleno').style.getPropertyValue('--avance')).toBe('0.5');
    expect(document.querySelector('[data-progreso-hoja]').textContent).toBe('Tu avance');
  });

  it('una obligatoria sin responder frena Siguiente y se marca junto a la pregunta', () => {
    montar({ hojas: [PREGUNTA_RADIO(0, 'a', { obligatoria: true }), PREGUNTA_RADIO(1, 'b')] });
    const api = iniciar(document, window);

    document.querySelector('[data-nav="next"]').click();

    const bloque = document.querySelector('[data-question="0"]');
    expect(api.estado().actual).toBe(0);
    expect(bloque.classList.contains('falta')).toBe(true);

    // El aviso esta DENTRO del bloque, no solo arriba de la pagina
    const aviso = bloque.querySelector('.q-error');
    expect(aviso.textContent).toBe('Elige una respuesta para continuar.');
    expect(bloque.querySelector('input').getAttribute('aria-invalid')).toBe('true');
    expect(bloque.querySelector('[role="radiogroup"]').getAttribute('aria-describedby')).toContain(aviso.id);

    // Y el foco fue a la pregunta
    expect(bloque.contains(document.activeElement)).toBe(true);
  });

  it('responder quita el aviso al momento, sin esperar a otro intento', () => {
    montar({ hojas: [PREGUNTA_RADIO(0, 'a', { obligatoria: true }), PREGUNTA_RADIO(1, 'b')] });
    iniciar(document, window);

    document.querySelector('[data-nav="next"]').click();
    marcar('input[name="answers[0]"][value="Sí"]');

    const bloque = document.querySelector('[data-question="0"]');
    expect(bloque.classList.contains('falta')).toBe(false);
    expect(bloque.querySelector('.q-error')).toBeNull();
    expect(bloque.querySelector('input').hasAttribute('aria-invalid')).toBe(false);
  });

  it('al cambiar de hoja el foco va al titulo de la hoja nueva y la barra dice cual es', () => {
    montar({ hojas: [PREGUNTA_RADIO(0, 'a'), PREGUNTA_RADIO(1, 'b'), PREGUNTA_RADIO(2, 'c')] });
    const api = iniciar(document, window);

    document.querySelector('[data-nav="next"]').click();

    const hoja2 = document.querySelector('[data-page="1"]');
    expect(api.estado().actual).toBe(1);
    expect(hoja2.hidden).toBe(false);
    expect(document.activeElement).toBe(hoja2.querySelector('[data-hoja-titulo]'));
    expect(document.querySelector('[data-progreso-hoja]').textContent).toBe('Hoja 2 de 3');
    expect(document.querySelector('[data-progreso-barra]').getAttribute('aria-valuenow')).toBe('67');
  });

  it('Enter en una hoja que no es la ultima avanza en vez de entregar', () => {
    const form = montar({ hojas: [PREGUNTA_RADIO(0, 'a'), PREGUNTA_RADIO(1, 'b')] });
    const api = iniciar(document, window);

    const e = enviar(form);

    expect(e.defaultPrevented).toBe(true);
    expect(api.estado().actual).toBe(1);
    expect(api.estado().enviando).toBe(false);
  });

  it('al enviar con una obligatoria vacia en otra hoja, vuelve a esa hoja', () => {
    const form = montar({ hojas: [PREGUNTA_RADIO(0, 'a', { obligatoria: true }), PREGUNTA_RADIO(1, 'b')] });
    const api = iniciar(document, window);

    // Llega a la ultima respondiendo y luego desmarca la primera
    marcar('input[name="answers[0]"][value="Sí"]');
    document.querySelector('[data-nav="next"]').click();
    const primera = document.querySelector('input[name="answers[0]"][value="Sí"]');
    primera.checked = false;

    const e = enviar(form);

    expect(e.defaultPrevented).toBe(true);
    expect(api.estado().actual).toBe(0);
    expect(document.querySelector('[data-question="0"]').classList.contains('falta')).toBe(true);
  });

  it('el boton de enviar muestra el envio y no deja entregar dos veces', () => {
    const form = montar({ hojas: [PREGUNTA_RADIO(0, 'a')] });
    iniciar(document, window);

    const primera = enviar(form);
    const boton = document.querySelector('[data-enviar]');

    expect(primera.defaultPrevented).toBe(false);
    expect(boton.disabled).toBe(true);
    expect(boton.getAttribute('aria-busy')).toBe('true');
    expect(document.querySelector('[data-enviar-texto]').textContent).toBe('Enviando…');

    expect(enviar(form).defaultPrevented).toBe(true);
  });

  it('recargar a mitad no pierde las respuestas, y avisa de que las recupero', () => {
    montar({ hojas: [PREGUNTA_RADIO(0, 'a') + PREGUNTA_RADIO(1, 'b')] });
    iniciar(document, window);

    marcar('input[name="answers[1]"][value="No"]');
    window.dispatchEvent(new Event('pagehide'));

    const guardado = JSON.parse(sessionStorage.getItem(claveBorrador('/s/tok/submit')));
    expect(guardado.campos).toEqual({ 'answers[1]': ['No'] });
    // El token CSRF no se guarda
    expect(JSON.stringify(guardado)).not.toContain('secreto');

    // "Recarga": el mismo HTML, sin nada marcado
    montar({ hojas: [PREGUNTA_RADIO(0, 'a') + PREGUNTA_RADIO(1, 'b')] });
    iniciar(document, window);

    expect(document.querySelector('input[name="answers[1]"][value="No"]').checked).toBe(true);
    expect(document.querySelector('[data-borrador-aviso]').hidden).toBe(false);
    expect(document.querySelector('[data-progreso-cuenta]').textContent).toBe('1 de 2 respondidas');
  });

  it('empezar de cero borra el borrador y el formulario', () => {
    montar({ hojas: [PREGUNTA_RADIO(0, 'a')] });
    sessionStorage.setItem(claveBorrador('/s/tok/submit'), JSON.stringify({ v: 1, campos: { 'answers[0]': ['Sí'] } }));
    iniciar(document, window);

    document.querySelector('[data-borrador-descartar]').click();

    expect(document.querySelector('input[value="Sí"]').checked).toBe(false);
    expect(sessionStorage.getItem(claveBorrador('/s/tok/submit'))).toBeNull();
    expect(document.querySelector('[data-borrador-texto]').textContent).toBe('Listo: empiezas de cero.');
  });

  it('la pantalla de cierre borra el borrador de esa encuesta', () => {
    sessionStorage.setItem(claveBorrador('/s/tok/submit'), JSON.stringify({ v: 1, campos: { a: ['1'] } }));
    document.body.innerHTML = '<div data-borrador-enviado="http://localhost/s/tok/submit"></div>';

    expect(iniciar(document, window)).toBeNull();
    expect(sessionStorage.getItem(claveBorrador('/s/tok/submit'))).toBeNull();
  });

  it('sin sessionStorage la encuesta se contesta igual', () => {
    const form = montar({ hojas: [PREGUNTA_RADIO(0, 'a')] });
    const win = new Proxy(window, {
      get(target, prop) {
        if (prop === 'sessionStorage') throw new Error('SecurityError');
        const v = Reflect.get(target, prop, target);
        return typeof v === 'function' ? v.bind(target) : v;
      },
    });

    expect(() => iniciar(document, win)).not.toThrow();
    marcar('input[value="Sí"]');
    expect(enviar(form).defaultPrevented).toBe(false);
  });
});

describe('serializar y restaurar', () => {
  afterEach(() => {
    document.body.innerHTML = '';
  });

  const formulario = () => {
    document.body.innerHTML = `
      <form>
        <input type="hidden" name="_token" value="x">
        <input type="hidden" name="mode" value="anon">
        <div class="s-block" data-question="0">
          <input type="checkbox" name="answers[0][]" value="A">
          <input type="checkbox" name="answers[0][]" value="B">
          <input type="checkbox" name="answers[0][]" value="C">
        </div>
        <div class="s-block" data-question="1"><input type="text" name="answers[1]"></div>
        <div class="s-block" data-question="2">
          <select name="answers[2]"><option value="">—</option><option value="Uno">Uno</option></select>
        </div>
        <div class="s-block" data-question="3"><input type="file" name="answers[3]"></div>
        <div class="s-block" data-question="4">
          <div class="rank-list">
            <div class="rank-item"><span class="rank-pos">1</span>Rojo<input type="hidden" name="answers[4][0]" value="1"></div>
            <div class="rank-item"><span class="rank-pos">2</span>Azul<input type="hidden" name="answers[4][1]" value="2"></div>
          </div>
        </div>
      </form>`;

    return document.querySelector('form');
  };

  it('solo guarda respuestas, y el ranking solo si se toco', () => {
    const form = formulario();
    form.querySelector('[value="A"]').checked = true;
    form.querySelector('[value="C"]').checked = true;
    form.querySelector('[name="answers[1]"]').value = 'Nilo';

    expect(serializarFormulario(form)).toEqual({
      'answers[0][]': ['A', 'C'],
      'answers[1]': ['Nilo'],
    });

    form.querySelector('[data-question="4"]').dataset.tocado = '1';
    expect(serializarFormulario(form)['answers[4][0]']).toEqual(['1']);
  });

  it('restaura casillas, texto, select y el orden del ranking', () => {
    const form = formulario();

    const n = restaurarFormulario(form, {
      'answers[0][]': ['B', 'C'],
      'answers[1]': ['Nilo'],
      'answers[2]': ['Uno'],
      'answers[4][0]': ['2'],
      'answers[4][1]': ['1'],
      'answers[99]': ['de una version anterior'],
    });

    expect(n).toBe(6);
    expect([...form.querySelectorAll('[name="answers[0][]"]')].map((c) => c.checked)).toEqual([false, true, true]);
    expect(form.querySelector('[name="answers[1]"]').value).toBe('Nilo');
    expect(form.querySelector('[name="answers[2]"]').value).toBe('Uno');

    // Azul quedo primero: el orden es la respuesta, no solo el valor oculto
    const items = [...form.querySelectorAll('.rank-item')];
    expect(items[0].textContent).toContain('Azul');
    expect(items[0].querySelector('.rank-pos').textContent).toBe('1');
    expect(form.querySelector('[data-question="4"]').dataset.tocado).toBe('1');
  });
});
