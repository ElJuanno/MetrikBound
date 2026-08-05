/**
 * Lo que le falta a un examen antes de repartir el enlace.
 *
 * Gemelo de app/Support/QuizChecklist.php: mismos codigos, mismo blockId,
 * misma gravedad y el mismo orden. Los dos leen
 * tests/fixtures/quiz-checklist.json y ninguno lo genera, asi que cuando uno
 * deriva falla solo su suite y eso dice que mitad se movio.
 *
 * Avisa, no bloquea: publicar un borrador a medias es una decision del autor,
 * y bloquear la unica accion que cierra el trabajo es peor que el aviso.
 *
 * Cualquier cambio aqui debe replicarse en app/Support/QuizChecklist.php.
 */

/** Tipos cuya clave tiene un dominio conocido y comprobable. */
const CON_OPCIONES = ['q_radio', 'q_check', 'q_select'];

const NUMERICOS = ['q_scale', 'q_stars', 'q_numeric'];

/**
 * Tipos que no se pueden comparar solos.
 *
 * "Nilo", "el Nilo" y "río Nilo" son la misma respuesta correcta y la
 * comparacion exacta solo acierta la primera, asi que estos se corrigen a
 * mano. Gemelo de QuizGrader::esTextoLibre().
 */
const TEXTO_LIBRE = ['q_text', 'q_textarea'];

/** Rotulo corto de cada codigo, para el chip de la barra. */
export const ETIQUETA_CORTA = {
  sin_clave: 'sin clave',
  clave_fuera_de_opciones: 'con la clave fuera de las opciones',
  clave_no_numerica: 'con la clave sin número',
  clave_fuera_de_rango: 'con la clave fuera de rango',
  fecha_mal_formada: 'con la fecha mal escrita',
  puntuada_condicionada: 'puntuada y condicionada',
  examen_sin_preguntas: 'sin preguntas puntuadas',
};

export function esTextoLibre(kind) {
  return TEXTO_LIBRE.includes(kind);
}

/* ------------------------------------------------------------------ *
 * Conversiones con la misma forma que las de PHP
 *
 * El gemelo compara contra la misma fixture, asi que los bordes tienen que
 * coincidir tambien: PHP convierte '' y 'abc' a 0.0 mientras JS los lleva a 0
 * y a NaN. Con NaN, la comparacion `puntos <= 0` da false y una pregunta con
 * los puntos escritos a mano entraria en el examen en un lado y no en el otro.
 * ------------------------------------------------------------------ */

/** (float) de PHP. */
function aNumero(valor) {
  if (typeof valor === 'number') return Number.isFinite(valor) ? valor : 0;
  if (typeof valor === 'boolean') return valor ? 1 : 0;
  if (typeof valor !== 'string') return 0;

  const n = parseFloat(valor);

  return Number.isFinite(n) ? n : 0;
}

/**
 * is_numeric() de PHP: los numeros y las cadenas que lo son, nada mas.
 *
 * Number() acepta '0x1A' y las cadenas vacias, que para PHP no son numeros; el
 * patron es lo unico que da la misma respuesta en los dos lados.
 */
function esNumerico(valor) {
  if (typeof valor === 'number') return Number.isFinite(valor);
  if (typeof valor !== 'string') return false;

  return /^[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?$/.test(valor.trim());
}

/** empty() de PHP, que tambien considera vacios el 0 y la cadena '0'. */
function vacioPhp(valor) {
  return valor === undefined
    || valor === null
    || valor === false
    || valor === ''
    || valor === '0'
    || valor === 0
    || (Array.isArray(valor) && valor.length === 0);
}

/** (bool) de PHP. */
function aBooleano(valor) {
  return !vacioPhp(valor);
}

function sinEtiquetas(texto) {
  return String(texto).replace(/<[^>]*>/g, '');
}

/** 5 y no 5.0: la escala se lee como la escribio el autor. */
function cifra(n) {
  return n.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
}

function aviso(codigo, blockId, pregunta, mensaje, gravedad) {
  return { codigo, blockId, pregunta, mensaje, gravedad };
}

function enunciado(block) {
  const props = block?.props ?? {};

  return sinEtiquetas(props.html ?? props.label ?? '').trim();
}

/**
 * Revisa el examen y devuelve los avisos, del mas grave al menos.
 *
 * @param {Array} blocks bloques de builder_state
 * @param {Object|null} settings settings_json de la encuesta
 * @returns {Array<{codigo: string, blockId: ?string, pregunta: string, mensaje: string, gravedad: string}>}
 */
export function revisarExamen(blocks, settings = null) {
  const avisos = [];

  const declarado = aBooleano(settings?.quiz?.enabled ?? false);
  let puntuadas = 0;

  (Array.isArray(blocks) ? blocks : []).forEach((block) => {
    const kind = String(block?.kind ?? '');

    if (!kind.startsWith('q_')) return;

    const props = block?.props ?? {};
    const puntos = aNumero(props.points ?? 0);

    if (puntos <= 0) return;

    puntuadas++;

    const id = block?.id ?? null;
    const pregunta = enunciado(block);
    const clave = props.correct ?? null;
    const vacia = clave === null || clave === '' || (Array.isArray(clave) && clave.length === 0);

    // 1. Puntos sin clave. En texto libre no es un fallo: se corrige a mano.
    //    En el resto, la pregunta no la acierta nadie nunca.
    if (vacia) {
      if (!esTextoLibre(kind)) {
        avisos.push(aviso(
          'sin_clave',
          id,
          pregunta,
          'Tiene puntos pero no has marcado cuál es la respuesta correcta: nadie va a acertarla.',
          'alta'
        ));
      }

      return;
    }

    // 2. La clave tiene que estar entre las opciones declaradas. Se rompe sola
    //    al renombrar una opcion despues de elegirla.
    if (CON_OPCIONES.includes(kind)) {
      const opciones = (Array.isArray(props.options) ? props.options : []).map(String);
      const elegidas = Array.isArray(clave) ? clave : [clave];

      for (const valor of elegidas) {
        if (!opciones.includes(String(valor))) {
          avisos.push(aviso(
            'clave_fuera_de_opciones',
            id,
            pregunta,
            `La respuesta correcta («${valor}») ya no está entre las opciones.`,
            'alta'
          ));
          break;
        }
      }
    }

    // 3. Rango: una clave de 10 en una escala de 1 a 5 no se alcanza.
    if (NUMERICOS.includes(kind)) {
      const min = aNumero(props.min ?? 1);
      const max = kind === 'q_stars'
        ? aNumero(props.stars ?? 5)
        : aNumero(props.max ?? 5);

      if (!esNumerico(clave)) {
        avisos.push(aviso(
          'clave_no_numerica',
          id,
          pregunta,
          `La respuesta correcta tiene que ser un número entre ${cifra(min)} y ${cifra(max)}.`,
          'alta'
        ));
      } else if (aNumero(clave) < min || aNumero(clave) > max) {
        avisos.push(aviso(
          'clave_fuera_de_rango',
          id,
          pregunta,
          `La respuesta correcta (${clave}) queda fuera del rango ${cifra(min)}–${cifra(max)}.`,
          'alta'
        ));
      }
    }

    // 4. Fecha: el formato que compara el navegador es aaaa-mm-dd.
    if (kind === 'q_date' && !/^\d{4}-\d{2}-\d{2}$/.test(String(clave))) {
      avisos.push(aviso(
        'fecha_mal_formada',
        id,
        pregunta,
        'La fecha correcta tiene que escribirse como aaaa-mm-dd.',
        'alta'
      ));
    }

    // 5. Puntuada pero escondida tras una condicion: quien no cumpla la
    //    condicion no la ve y aun asi le cuenta en el maximo.
    if (!vacioPhp(props.condition?.blockId)) {
      avisos.push(aviso(
        'puntuada_condicionada',
        id,
        pregunta,
        'Solo se muestra si se cumple una condición, pero suma al total: quien no la vea parte con esos puntos perdidos.',
        'media'
      ));
    }
  });

  // 6. Declarado como examen y sin nada que calificar.
  if (declarado && puntuadas === 0) {
    avisos.push(aviso(
      'examen_sin_preguntas',
      null,
      '',
      'Está marcada como examen pero ninguna pregunta tiene puntos: todo el mundo sacaría 0 de 0.',
      'alta'
    ));
  }

  // Las graves primero, conservando el orden de la hoja dentro de cada grupo:
  // el autor recorre la lista de arriba abajo.
  const orden = { alta: 0, media: 1, baja: 2 };

  return avisos
    .map((a, i) => ({ a, i }))
    .sort((x, y) => (orden[x.a.gravedad] - orden[y.a.gravedad]) || (x.i - y.i))
    .map(({ a }) => a);
}

/* ------------------------------------------------------------------ *
 * Gemelos de QuizGrader
 *
 * El resumen necesita las mismas dos respuestas que da el servidor: si esto
 * es un examen, y cuantos puntos vale. Repetirlas aqui con otro criterio
 * mostraria en la barra un total distinto del que se va a calificar.
 * ------------------------------------------------------------------ */

/** Gemelo de QuizGrader::cuentaParaLaNota(). */
function cuentaParaLaNota(block) {
  const kind = String(block?.kind ?? '');

  if (!kind.startsWith('q_')) return false;

  const props = block?.props ?? {};

  if (aNumero(props.points ?? 0) <= 0) return false;

  // El texto libre puntuado cuenta aunque no tenga clave: lo corrige una
  // persona despues. Si no entrara en el maximo, dar puntos a mano produciria
  // una nota mayor que el total.
  if (esTextoLibre(kind)) return true;

  const clave = props.correct;

  return clave !== undefined
    && clave !== null
    && clave !== ''
    && !(Array.isArray(clave) && clave.length === 0);
}

/** Gemelo de QuizGrader::hasScoredQuestions(). */
export function hayPreguntasPuntuadas(blocks) {
  return (Array.isArray(blocks) ? blocks : []).some(cuentaParaLaNota);
}

/** Gemelo de QuizGrader::totalPoints(). */
export function totalDePuntos(blocks) {
  let total = 0;

  (Array.isArray(blocks) ? blocks : []).forEach((block) => {
    if (cuentaParaLaNota(block)) total += aNumero(block.props.points);
  });

  return total;
}

/**
 * Gemelo de QuizGrader::isQuiz(): responde a "se declaro como examen".
 *
 * El ajuste explicito manda si esta puesto, para poder apagarlo aunque haya
 * preguntas puntuadas.
 */
export function esExamen(settings, blocks = []) {
  const declarado = settings?.quiz?.enabled;

  if (declarado !== undefined && declarado !== null) return aBooleano(declarado);

  return hayPreguntasPuntuadas(blocks);
}

/** Cuenta y puntos, para el chip de la barra del editor. */
export function resumenExamen(blocks, settings = null) {
  let puntuadas = 0;

  (Array.isArray(blocks) ? blocks : []).forEach((block) => {
    if (!String(block?.kind ?? '').startsWith('q_')) return;

    if (aNumero(block?.props?.points ?? 0) > 0) puntuadas++;
  });

  return {
    esExamen: esExamen(settings, blocks),
    preguntas: puntuadas,
    puntos: totalDePuntos(blocks),
    avisos: revisarExamen(blocks, settings).length,
  };
}
