import { SAVE_DEBOUNCE, SNAP } from './config';
import { createBlockModel } from './blocks';
import { getTemplateList, insertTemplate, loadRemoteTemplates } from './templates';
import { PALETTE } from './catalog';
import { align, distribute } from './align';
import { resizeBox } from './resize';
import { blocksOfPage, pageCount, pageOf } from './pages';
import { applyPageToPaper, pageSize } from './page';
import {
  addBlockToStore,
  exportStateSnapshot,
  getBlockById,
  getBlocks,
  getSelectedBlock,
  getSelectedBlocks,
  getSelectedId,
  getSelectedIds,
  isSelected,
  setSelectedIds,
  toggleSelectedId,
  getState,
  setPage,
  nextZ,
  pushHistory,
  redo,
  removeBlock,
  replaceState,
  resetHistory,
  setSelectedId,
  undo,
  updateBlock,
} from './store';
import {
  bindInspector,
  cacheDom,
  clearSelectionUI,
  dom,
  fillFontsAndSizes,
  pickImageForBlock,
  rebuildBlock,
  renderBlockElement,
  renderCanvas,
  selectBlockById,
  dibujarReglas,
} from './render';

let saveTimer = null;
// Promesa del POST que esta viajando ahora mismo, o null si no hay ninguno.
let guardadoEnVuelo = null;
// Se escribio algo que todavia no llego al servidor.
let cambiosSinGuardar = false;
let initialized = false;
let draggedToolType = null;
let draggedToolPreset = null;

const DRAG_MIME = 'application/x-builder-block';

function setCloud(state, savedAt = null) {
  const cloudText = document.getElementById('cloudText');
  const cloudDot = document.getElementById('cloudDot');
  const cloudTime = document.getElementById('cloudTime');

  if (!cloudText || !cloudDot || !cloudTime) return;

  if (state === 'saving') {
    cloudText.textContent = 'Guardando…';
    cloudDot.style.background = '#f59e0b';
    cloudDot.style.boxShadow = '0 0 0 4px rgba(245,158,11,.18)';
    cloudTime.textContent = '...';
    return;
  }

  if (state === 'error') {
    cloudText.textContent = 'Error';
    cloudDot.style.background = '#ef4444';
    cloudDot.style.boxShadow = '0 0 0 4px rgba(239,68,68,.18)';
    cloudTime.textContent = 'reintenta';
    return;
  }

  cloudText.textContent = 'Guardado';
  cloudDot.style.background = '#10b981';
  cloudDot.style.boxShadow = '0 0 0 4px rgba(16,185,129,.18)';
  cloudTime.textContent = savedAt || 'ahora';
}

async function autosaveNow() {
  // La bandera baja antes de sacar la foto: si alguien escribe mientras el
  // POST viaja, vuelve a subir y ese cambio entra en la vuelta siguiente en
  // vez de darse por guardado con una foto que no lo incluia.
  cambiosSinGuardar = false;

  try {
    const payload = {
      builder_state: exportStateSnapshot(),
    };

    const res = await fetch(window.__AUTOSAVE_URL__, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': window.__CSRF__,
        Accept: 'application/json',
      },
      body: JSON.stringify(payload),
    });

    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }

    const data = await res.json();
    setCloud('saved', data?.saved_at || null);
  } catch (error) {
    // Lo que no llego al servidor sigue pendiente: el aviso de salida y el
    // siguiente flush tienen que enterarse, o el fallo pasa desapercibido.
    cambiosSinGuardar = true;
    console.error('Autosave error:', error);
    setCloud('error');
  }
}

/**
 * Lanza el POST y deja constancia de que hay uno viajando.
 *
 * El testigo se compara antes de anularlo. Con una variable unica, el .finally
 * de CUALQUIER peticion la ponia a null: si el temporizador saltaba mientras
 * un POST anterior seguia viajando — o sea, en cuanto la conexion se pone
 * lenta, que es justo cuando esto importa — el primero en responder borraba el
 * testigo del segundo. A partir de ahi tieneCambiosSinGuardar() decia que no
 * quedaba nada, flushAutosave() volvia de inmediato sin esperarlo, y publicar
 * navegaba cancelando ese POST: la misma perdida de datos, otra vez y en
 * silencio. Tambien dejaba mudo el aviso de cerrar la pestana.
 */
function lanzarGuardado() {
  // Las escrituras se encadenan, no se cruzan: dos POST en vuelo pueden
  // llegar en orden invertido y dejar guardada la foto vieja. Encadenar tiene
  // ademas la ventaja de que el snapshot se toma al empezar cada una, asi que
  // la segunda manda el estado mas nuevo, no el que habia cuando se pidio.
  const anterior = guardadoEnVuelo ?? Promise.resolve();

  const propia = anterior
    .catch(() => {})
    .then(() => autosaveNow())
    .finally(() => {
      // Solo el ultimo que se registro puede retirar el testigo
      if (guardadoEnVuelo === propia) {
        guardadoEnVuelo = null;
      }
    });

  guardadoEnVuelo = propia;

  return propia;
}

function autosaveDebounced() {
  setCloud('saving');
  cambiosSinGuardar = true;
  clearTimeout(saveTimer);
  saveTimer = setTimeout(() => {
    saveTimer = null;
    lanzarGuardado();
  }, SAVE_DEBOUNCE);
}

/**
 * Queda trabajo escrito que el servidor todavia no tiene.
 *
 * Cuenta tambien el POST en vuelo: si la pestana se cierra mientras viaja, la
 * peticion se cancela y ese cambio no llego a ninguna parte.
 */
export function tieneCambiosSinGuardar() {
  return cambiosSinGuardar || guardadoEnVuelo !== null;
}

/**
 * Guarda ahora, sin esperar al temporizador del autosave.
 *
 * El autosave es debounced: escribes una clave de correccion, pulsas Publicar
 * antes de que salte y esa clave no se guarda nunca — publish() rehace la
 * proyeccion desde el builder_state que hay en la base, que es el anterior.
 * Se pierde trabajo de verdad y en silencio. Quien publica espera esta
 * promesa, asi que el POST sale antes que la publicacion.
 */
export async function flushAutosave() {
  clearTimeout(saveTimer);
  saveTimer = null;

  // Un POST ya en vuelo lleva la foto de antes del ultimo cambio: se le espera
  // y despues se manda el estado de ahora. lanzarGuardado() encadena, asi que
  // esta espera no es la unica que impide que dos escrituras se crucen.
  if (guardadoEnVuelo) {
    await guardadoEnVuelo;
  }

  if (!cambiosSinGuardar) return;

  await lanzarGuardado();
}

window.builderAutosave = autosaveDebounced;
window.builderFlushAutosave = flushAutosave;
window.builderTieneCambiosSinGuardar = tieneCambiosSinGuardar;

/**
 * Cerrar la pestana con el temporizador corriendo tira lo ultimo escrito.
 *
 * Se registra al cargar el modulo y no en init() porque el estado del autosave
 * vive aqui: si init() no llega a correr no hay nada que perder tampoco.
 */
window.addEventListener('beforeunload', (evento) => {
  if (!tieneCambiosSinGuardar()) return;

  evento.preventDefault();
  // El navegador pinta su propio texto, pero sin asignar returnValue no
  // muestra nada en absoluto.
  evento.returnValue = '';
});

function clamp(value, min, max) {
  return Math.min(Math.max(value, min), max);
}

/* ------------------------------------------------------------------ *
 * Zoom del lienzo
 * ------------------------------------------------------------------ */

const ZOOM_STEPS = [0.25, 0.5, 0.75, 1, 1.25, 1.5, 2];

let zoom = 1;

export function getZoom() {
  return zoom;
}

/**
 * Al escalar la hoja con transform, getBoundingClientRect devuelve medidas ya
 * escaladas. Todo el calculo de arrastre trabaja en coordenadas de la hoja,
 * asi que hay que dividir los deltas del raton por este factor.
 */
function toPaperUnits(pixels) {
  return pixels / zoom;
}

function applyZoom(next) {
  zoom = clamp(next, ZOOM_STEPS[0], ZOOM_STEPS[ZOOM_STEPS.length - 1]);

  if (dom.paper) {
    dom.paper.style.transform = `scale(${zoom})`;
    dom.paper.style.transformOrigin = 'top center';
  }

  const percent = Math.round(zoom * 100);

  const input = document.getElementById('builderZoom');
  if (input) input.value = String(percent);

  const label = document.getElementById('builderZoomVal');
  if (label) label.textContent = `${percent}%`;
}

function zoomBy(direction) {
  const current = ZOOM_STEPS.findIndex((s) => Math.abs(s - zoom) < 0.001);
  const index = current === -1 ? ZOOM_STEPS.indexOf(1) : current;

  applyZoom(ZOOM_STEPS[clamp(index + direction, 0, ZOOM_STEPS.length - 1)]);
}

function bindZoom() {
  // Control ya presente en layouts/builder.blade.php
  document
    .getElementById('builderZoom')
    ?.addEventListener('input', (e) => applyZoom(Number(e.target.value || 100) / 100));

  // Ctrl + rueda, como en cualquier editor gráfico
  dom.canvasWrap?.addEventListener(
    'wheel',
    (e) => {
      if (!e.ctrlKey) return;
      e.preventDefault();
      zoomBy(e.deltaY < 0 ? 1 : -1);
    },
    { passive: false }
  );

  applyZoom(1);
}

function getPaperRect() {
  if (!dom.paper) return null;
  return dom.paper.getBoundingClientRect();
}

function isInsidePaper(clientX, clientY) {
  const rect = getPaperRect();
  if (!rect) return false;

  return (
    clientX >= rect.left &&
    clientX <= rect.right &&
    clientY >= rect.top &&
    clientY <= rect.bottom
  );
}

function getPaperDropPosition(clientX, clientY, blockEl = null) {
  if (!dom.paper) return { x: 80, y: 120 };

  const rect = dom.paper.getBoundingClientRect();
  const blockWidth = blockEl?.offsetWidth || 260;
  const blockHeight = blockEl?.offsetHeight || 110;

  // rect viene escalado por el zoom; el modelo guarda coordenadas sin escalar
  const paperWidth = toPaperUnits(rect.width);
  const paperHeight = toPaperUnits(rect.height);

  const x = clamp(
    toPaperUnits(clientX - rect.left) - blockWidth / 2,
    20,
    Math.max(20, paperWidth - blockWidth - 20)
  );

  const y = clamp(
    toPaperUnits(clientY - rect.top) - 20,
    20,
    Math.max(20, paperHeight - blockHeight - 20)
  );

  return { x, y };
}

/* ------------------------------------------------------------------ *
 * Snapping y guías de alineación
 * ------------------------------------------------------------------ */

// Distancia en px a la que un borde se "pega" a otro.
const SNAP_TOLERANCE = 6;

// Miniaturas de la paleta
const THUMB_HEIGHT = 104;
const THUMB_PADDING = 8;
// Escala a la que se apunta. Cuanto mas alta, mas angosto se dibuja el bloque
// y menos hay que encogerlo: el texto queda legible en vez de diminuto.
const THUMB_TARGET_SCALE = 0.8;
// Piso del ancho de render. Con 160 el bloque no entraba en una tarjeta de
// ~100px y habia que bajarlo a 0.55, que es donde el texto deja de leerse.
const THUMB_MIN_RENDER_WIDTH = 118;

function clearSnapGuides() {
  dom.paper?.querySelectorAll('.snapGuide').forEach((g) => g.remove());
}

function drawSnapGuides(guides) {
  clearSnapGuides();
  if (!dom.paper) return;

  guides.forEach((guide) => {
    const el = document.createElement('div');
    el.className = `snapGuide ${guide.axis}`;

    if (guide.axis === 'v') {
      el.style.left = `${guide.pos}px`;
    } else {
      el.style.top = `${guide.pos}px`;
    }

    dom.paper.appendChild(el);
  });
}

/**
 * Devuelve las líneas contra las que puede alinearse el bloque activo:
 * bordes y centro de la hoja, y bordes y centro del resto de bloques.
 */
function collectSnapLines(activeId, paperW, paperH) {
  const vertical = [0, paperW / 2, paperW];
  const horizontal = [0, paperH / 2, paperH];

  getBlocks().forEach((other) => {
    if (String(other.id) === String(activeId)) return;

    const ox = Number(other.x || 0);
    const oy = Number(other.y || 0);
    const ow = Number(other.w || 0);
    const oh = Number(other.h || 0);

    vertical.push(ox, ox + ow / 2, ox + ow);
    horizontal.push(oy, oy + oh / 2, oy + oh);
  });

  return { vertical, horizontal };
}

/**
 * Ajusta x/y al punto de anclaje más cercano. Si no hay ninguno dentro de la
 * tolerancia cae en la rejilla de SNAP para que nada quede en píxeles sueltos.
 */
function applySnap(activeId, x, y, w, h, paperW, paperH) {
  const { vertical, horizontal } = collectSnapLines(activeId, paperW, paperH);
  const guides = [];

  let bestX = { delta: SNAP_TOLERANCE + 1, value: x, line: null };
  let bestY = { delta: SNAP_TOLERANCE + 1, value: y, line: null };

  // Cada borde del bloque (inicio, centro, fin) puede engancharse
  [
    { offset: 0 },
    { offset: w / 2 },
    { offset: w },
  ].forEach(({ offset }) => {
    vertical.forEach((line) => {
      const delta = Math.abs(x + offset - line);
      if (delta <= SNAP_TOLERANCE && delta < bestX.delta) {
        bestX = { delta, value: line - offset, line };
      }
    });
  });

  [
    { offset: 0 },
    { offset: h / 2 },
    { offset: h },
  ].forEach(({ offset }) => {
    horizontal.forEach((line) => {
      const delta = Math.abs(y + offset - line);
      if (delta <= SNAP_TOLERANCE && delta < bestY.delta) {
        bestY = { delta, value: line - offset, line };
      }
    });
  });

  const snappedX = bestX.line !== null ? bestX.value : Math.round(x / SNAP) * SNAP;
  const snappedY = bestY.line !== null ? bestY.value : Math.round(y / SNAP) * SNAP;

  if (bestX.line !== null) guides.push({ axis: 'v', pos: bestX.line });
  if (bestY.line !== null) guides.push({ axis: 'h', pos: bestY.line });

  return { x: snappedX, y: snappedY, guides };
}








/**
 * Antes esto mandaba un PUT por bloque a las tablas normalizadas. Ahora todo
 * el estado viaja en el autosave de builder_state, que es la fuente de verdad;
 * se conserva el nombre porque lo llaman los scripts en linea de edit.blade.
 */
function persistBlockDebounced() {
  autosaveDebounced();
}

window.builderPersistBlock = persistBlockDebounced;
window.builderPersistSelected = autosaveDebounced;


async function deleteSelectedBlock() {
  const ids = [...getSelectedIds()];
  if (!ids.length) return;

  pushHistory('delete', true);

  ids.forEach((id) => removeBlock(id));

  renderCanvas();
  clearSelectionUI();
  pintarSeleccion();
  autosaveDebounced();
}


/**
 * Crea un bloque nuevo a partir de otro. Lo usan duplicar y pegar.
 * `source` puede ser un bloque del store o una copia del portapapeles.
 */
async function cloneBlockFrom(source, offsetX = 24, offsetY = 24) {
  if (!source) return null;

  const clone = createBlockModel(source.kind, (source.x || 80) + offsetX, (source.y || 120) + offsetY);

  updateBlock(clone.id, {
    // createBlockModel toma la variante por defecto del kind, no la del origen
    variant: source.variant ?? null,
    w: source.w,
    h: source.h,
    locked: false,
    props: {
      ...source.props,
      options: Array.isArray(source.props?.options) ? [...source.props.options] : source.props?.options,
    },
  });

  addBlockToStore(clone);
  renderCanvas();
  setSelectedId(clone.id);
  selectBlockById(clone.id);

  autosaveDebounced();

  return clone;
}

async function duplicateBlock(localBlockId) {
  const original = getBlockById(localBlockId);
  if (!original) return;

  pushHistory('duplicate', true);

  await cloneBlockFrom(original);
}

/* ------------------------------------------------------------------ *
 * Orden de capas y bloqueo
 * ------------------------------------------------------------------ */

function bringToFront(localBlockId) {
  const block = getBlockById(localBlockId);
  if (!block) return;

  pushHistory('z-order', true);
  updateBlock(localBlockId, { z: nextZ() });
  renderCanvas();
  autosaveDebounced();
}

function sendToBack(localBlockId) {
  const block = getBlockById(localBlockId);
  if (!block) return;

  const minZ = getBlocks().reduce((min, b) => Math.min(min, Number(b.z || 0)), Number.MAX_SAFE_INTEGER);

  pushHistory('z-order', true);
  updateBlock(localBlockId, { z: minZ - 1 });
  renderCanvas();
  autosaveDebounced();
}

function toggleLock(localBlockId) {
  const block = getBlockById(localBlockId);
  if (!block) return;

  pushHistory('lock', true);
  updateBlock(localBlockId, { locked: !block.locked });
  renderCanvas();
  autosaveDebounced();
}

/* ------------------------------------------------------------------ *
 * Panel de plantillas
 * ------------------------------------------------------------------ */

function renderTemplateCards(grid) {
  grid.innerHTML = '';

  getTemplateList().forEach((template) => {
    const card = document.createElement('button');
    card.type = 'button';
    card.className = 'templateCard';
    card.dataset.templateId = template.id;

    const title = document.createElement('h4');
    title.textContent = template.name;

    const desc = document.createElement('p');
    desc.textContent = template.description || '';

    const meta = document.createElement('span');
    meta.className = 'templateCardMeta';
    meta.textContent = `${template.blocks?.length ?? 0} bloques`;

    card.append(title, desc, meta);
    grid.appendChild(card);
  });
}

/** Se llama al abrir la pestaña: trae el catálogo del servidor una sola vez. */
async function ensureTemplatesLoaded() {
  const grid = document.getElementById('templateGrid');
  if (!grid || grid.dataset.loaded === 'true') return;

  grid.dataset.loaded = 'true';

  await loadRemoteTemplates();
  renderTemplateCards(grid);
}

function bindTemplates() {
  const grid = document.getElementById('templateGrid');
  if (!grid || grid.dataset.bound === 'true') return;

  grid.dataset.bound = 'true';

  renderTemplateCards(grid);

  grid.addEventListener('click', async (e) => {
    const card = e.target.closest('.templateCard');
    if (!card) return;

    card.disabled = true;

    try {
      await insertTemplate(card.dataset.templateId);
    } catch (error) {
      console.error('Error insertando plantilla:', error);
      setCloud('error');
    } finally {
      card.disabled = false;
    }
  });
}

/* ------------------------------------------------------------------ *
 * Paleta generada desde el catálogo
 * ------------------------------------------------------------------ */

/**
 * Dibuja la miniatura con el renderizador real y la escala para que entre en
 * la tarjeta. Asi la paleta nunca miente sobre como se ve el bloque.
 */
function buildToolThumb(entry) {
  const thumb = document.createElement('div');
  thumb.className = 'toolThumb';

  let model;
  try {
    model = createBlockModel(entry.kind, 0, 0);
  } catch {
    return thumb;
  }

  if (entry.preset) {
    Object.assign(model.props, entry.preset);
  }

  const node = renderBlockElement(model);

  // Es una miniatura: sin interacción, sin controles de bloque
  node.style.position = 'static';
  // El ancho de render se fija despues, cuando se conoce el de la tarjeta
  node.style.width = `${model.w || 360}px`;
  node.style.height = model.h ? `${model.h}px` : 'auto';
  node.style.pointerEvents = 'none';
  node.classList.add('isThumb');
  node.querySelectorAll('[contenteditable]').forEach((n) => n.removeAttribute('contenteditable'));
  node.querySelectorAll('.blockTopRow, .rz, .rotateHandle, .reqTag').forEach((n) => n.remove());

  const stage = document.createElement('div');
  stage.className = 'toolThumbStage';
  stage.appendChild(node);
  thumb.appendChild(stage);

  // La escala depende del ancho real de la tarjeta, que no se conoce hasta que
  // el panel tiene layout. Medir una sola vez en un rAF daba 0 en las pestanas
  // todavia ocultas y la miniatura quedaba en scale(0), es decir invisible.
  // Con ResizeObserver se recalcula en cuanto la tarjeta tiene ancho de verdad.
  const ajustar = () => {
    const disponible = thumb.clientWidth - THUMB_PADDING * 2;
    const alto = THUMB_HEIGHT - THUMB_PADDING * 2;

    if (disponible <= 0) return false;

    // Se renderiza mas angosto en vez de encoger un bloque ancho: asi el texto
    // envuelve y llena la miniatura. Escalar 360px a 121 dejaba los parrafos
    // en 5px de alto, tecnicamente visibles pero ilegibles.
    const anchoRender = Math.max(THUMB_MIN_RENDER_WIDTH, Math.min(model.w || 360, disponible / THUMB_TARGET_SCALE));
    node.style.width = `${Math.round(anchoRender)}px`;

    // scrollWidth, no offsetWidth: un titulo que no envuelve pinta mas ancho
    // que su propia caja, y encajar por offsetWidth lo cortaba igual
    // ("Subtitulo" quedaba en "Subtitu").
    const w = Math.max(node.offsetWidth, node.scrollWidth) || anchoRender;
    const h = Math.max(node.offsetHeight, node.scrollHeight) || model.h || 80;

    // El ancho encaja exacto y no se amplia nunca.
    //
    // Antes habia un piso de escala: cuando el encaje natural quedaba por
    // debajo ganaba el piso, el bloque se dibujaba mas grande que su caja y
    // overflow:hidden lo cortaba. Centrado, ademas, cortaba por los dos
    // lados: "Titulo principal" se leia "Titulo princip". Una palabra
    // partida a la mitad no se lee como recorte, se lee como error.
    const scale = Math.min(disponible / w, 1);

    // Ojo: transform no afecta al layout, asi que la caja del escenario va en
    // unidades SIN escalar. Ponerla ya escalada la encogia y despues la
    // transform la reducia otra vez: el texto se salia de su propia caja y
    // overflow:hidden lo cortaba ("Subtitulo" quedaba en "Subtitu").
    stage.style.transform = `scale(${scale})`;
    stage.style.width = `${w}px`;

    // El recorte vertical tambien en unidades sin escalar
    const altoDisponibleSinEscalar = alto / scale;
    const recortado = h > altoDisponibleSinEscalar + 1;
    stage.style.height = `${Math.min(h, altoDisponibleSinEscalar)}px`;
    thumb.classList.toggle('isCropped', recortado);

    return true;
  };

  if (typeof ResizeObserver === 'function') {
    const observer = new ResizeObserver(() => {
      if (ajustar()) observer.disconnect();
    });
    observer.observe(thumb);
  }

  requestAnimationFrame(ajustar);

  return thumb;
}

/**
 * Recuerda que secciones del inspector quedaron plegadas.
 *
 * Misma convencion que builder_theme y builderViewMode: localStorage, por
 * navegador. La clave es data-grupo y no el titulo visible, para que
 * renombrar una cabecera no pierda la preferencia. Se guarda la lista de
 * cerradas: si aparece una seccion nueva, arranca abierta.
 */
function bindGruposInspector() {
  const CLAVE = 'builder_grupos_cerrados';

  let cerrados;
  try {
    cerrados = JSON.parse(localStorage.getItem(CLAVE)) || [];
  } catch {
    cerrados = [];
  }

  document.querySelectorAll('details.propGroup[data-grupo]').forEach((grupo) => {
    if (cerrados.includes(grupo.dataset.grupo)) grupo.open = false;

    grupo.addEventListener('toggle', () => {
      const conjunto = new Set(cerrados);

      if (grupo.open) {
        conjunto.delete(grupo.dataset.grupo);
      } else {
        conjunto.add(grupo.dataset.grupo);
      }

      cerrados = [...conjunto];
      localStorage.setItem(CLAVE, JSON.stringify(cerrados));
    });
  });
}

function bindPaletteSearch() {
  const input = document.getElementById('paletteSearch');
  if (!input) return;

  input.addEventListener('input', () => {
    const consulta = input.value.trim().toLowerCase();

    document.querySelectorAll('.toolGrid').forEach((grid) => {
      let grupoActual = null;
      let grupoTieneVisibles = false;

      [...grid.children].forEach((hijo) => {
        if (hijo.classList.contains('sectionLabel')) {
          // Al llegar a un titulo nuevo se decide el anterior
          if (grupoActual) grupoActual.style.display = grupoTieneVisibles ? '' : 'none';
          grupoActual = hijo;
          grupoTieneVisibles = false;
          return;
        }

        const nombre = (hijo.textContent || '').toLowerCase();
        const visible = consulta === '' || nombre.includes(consulta);
        hijo.style.display = visible ? '' : 'none';
        if (visible) grupoTieneVisibles = true;
      });

      if (grupoActual) grupoActual.style.display = grupoTieneVisibles ? '' : 'none';
    });
  });
}

function renderPalette(tab) {
  const grid = document.getElementById(`palette_${tab}`);
  if (!grid || grid.dataset.rendered === 'true') return;

  grid.dataset.rendered = 'true';

  (PALETTE[tab] || []).forEach((entry) => {
    if (entry.group) {
      const label = document.createElement('div');
      label.className = 'sectionLabel';
      label.style.gridColumn = 'span 2';
      label.textContent = entry.group;
      grid.appendChild(label);
      return;
    }

    const card = document.createElement('div');
    card.className = 'toolCard tool';
    card.setAttribute('draggable', 'true');
    card.dataset.type = entry.kind;
    if (entry.preset) card.dataset.preset = JSON.stringify(entry.preset);
    if (entry.span === 2) card.style.gridColumn = 'span 2';

    const name = document.createElement('div');
    name.className = 'styleName';
    name.textContent = entry.label;

    card.append(buildToolThumb(entry), name);
    grid.appendChild(card);
  });

  bindTools();
}

/* ------------------------------------------------------------------ *
 * Configuracion de la hoja
 * ------------------------------------------------------------------ */

function refrescarHoja() {
  const page = getState().page;

  applyPageToPaper(dom.paper, page);

  // Las reglas se dibujan al tamano de la hoja: cambiar de A4 a oficio, o de
  // vertical a horizontal, dejaba las marcas y las cifras de la hoja anterior
  // sobre la nueva hasta que otra cosa provocara un render del lienzo.
  dibujarReglas();

  const { w, h, wMm, hMm } = pageSize(page);
  const salida = document.getElementById('pageSizeVal');
  if (salida) salida.textContent = `${w} × ${h} px — ${wMm} × ${hMm} mm`;
}

function leerHojaDelPanel() {
  const page = getState().page || {};
  const margen = Number(document.getElementById('pageMargin')?.value ?? 20);

  return {
    ...page,
    preset: document.getElementById('pagePreset')?.value || 'a4',
    ori: document.querySelector('input[name="pageOri"]:checked')?.value || 'portrait',
    unit: 'mm',
    margins: { top: margen, right: margen, bottom: margen, left: margen },
    bg: {
      type: document.querySelector('input[name="pageBgType"]:checked')?.value || 'solid',
      c1: document.getElementById('pageBgC1')?.value || '#ffffff',
      c2: document.getElementById('pageBgC2')?.value || '#e8eefc',
      dir: page.bg?.dir || '135deg',
      mosaic: page.bg?.mosaic || 'none',
    },
  };
}

/** Vuelca el estado guardado en los controles, al abrir el editor. */
function sincronizarPanelHoja() {
  const page = getState().page || {};

  const preset = document.getElementById('pagePreset');
  if (preset) preset.value = page.preset || 'a4';

  const ori = document.querySelector(`input[name="pageOri"][value="${page.ori || 'portrait'}"]`);
  if (ori) ori.checked = true;

  const margen = document.getElementById('pageMargin');
  const margenVal = document.getElementById('pageMarginVal');
  if (margen) {
    margen.value = String(page.margins?.top ?? 20);
    if (margenVal) margenVal.textContent = `${margen.value} mm`;
  }

  const tipo = document.querySelector(`input[name="pageBgType"][value="${page.bg?.type || 'solid'}"]`);
  if (tipo) tipo.checked = true;

  const c1 = document.getElementById('pageBgC1');
  if (c1 && page.bg?.c1) c1.value = page.bg.c1;

  const c2 = document.getElementById('pageBgC2');
  if (c2 && page.bg?.c2) c2.value = page.bg.c2;
}

function bindPageSettings() {
  const controles = ['pagePreset', 'pageMargin', 'pageBgC1', 'pageBgC2'];
  const radios = ['pageOri', 'pageBgType'];

  const alCambiar = (label) => {
    pushHistory(label);
    setPage(leerHojaDelPanel());
    refrescarHoja();

    const margen = document.getElementById('pageMargin');
    const margenVal = document.getElementById('pageMarginVal');
    if (margen && margenVal) margenVal.textContent = `${margen.value} mm`;

    autosaveDebounced();
  };

  controles.forEach((id) => {
    const el = document.getElementById(id);
    el?.addEventListener('input', () => alCambiar('hoja'));
    el?.addEventListener('change', () => alCambiar('hoja'));
  });

  radios.forEach((name) => {
    document.querySelectorAll(`input[name="${name}"]`).forEach((el) => {
      el.addEventListener('change', () => alCambiar('hoja'));
    });
  });

  sincronizarPanelHoja();
  refrescarHoja();
}

/* ------------------------------------------------------------------ *
 * Multi-seleccion
 * ------------------------------------------------------------------ */

/** Refleja selectedIds en el DOM y muestra la barra de alineacion. */
function pintarSeleccion() {
  dom.paper?.querySelectorAll('.block').forEach((el) => {
    el.classList.toggle('selected', isSelected(el.dataset.id));
  });

  const barra = document.getElementById('alignBar');
  if (!barra) return;

  const n = getSelectedIds().length;

  barra.classList.toggle('show', n >= 2);
  barra.querySelectorAll('[data-distribute]').forEach((b) => {
    b.disabled = n < 3;
  });

  const cuenta = document.getElementById('alignCount');
  if (cuenta) cuenta.textContent = `${n} seleccionados`;
}

/**
 * Aplica un cambio de posicion calculado por align.js.
 * Las funciones son puras y devuelven solo lo que se mueve, asi que un grupo
 * ya alineado no genera paso de historial.
 */
function aplicarCambios(cambios, etiqueta) {
  if (!cambios.length) return;

  pushHistory(etiqueta, true);

  cambios.forEach(({ id, ...pos }) => updateBlock(id, pos));

  renderCanvas();
  filtrarLienzoPorPagina();
  pintarSeleccion();
  autosaveDebounced();
}

/** Los bloques sin alto fijo miden lo que ocupan en pantalla. */
function conMedidas(bloques) {
  return bloques.map((b) => {
    if (b.h) return b;

    const el = dom.paper?.querySelector(`.block[data-id="${b.id}"]`);

    return { ...b, measuredH: el?.offsetHeight || 0 };
  });
}

function bindAlignBar() {
  const barra = document.getElementById('alignBar');
  if (!barra) return;

  barra.addEventListener('click', (e) => {
    const btn = e.target.closest('button');
    if (!btn || btn.disabled) return;

    const bloques = conMedidas(getSelectedBlocks());

    if (btn.dataset.align) {
      aplicarCambios(align(bloques, btn.dataset.align), 'alinear');
    } else if (btn.dataset.distribute) {
      aplicarCambios(distribute(bloques, btn.dataset.distribute), 'distribuir');
    }
  });
}

/** Marco de seleccion arrastrando sobre la hoja vacia. */
function bindMarquee() {
  if (!dom.paper) return;

  let marco = null;
  let ini = null;

  const rectDe = (a, b) => ({
    x1: Math.min(a.x, b.x), y1: Math.min(a.y, b.y),
    x2: Math.max(a.x, b.x), y2: Math.max(a.y, b.y),
  });

  dom.paper.addEventListener('mousedown', (e) => {
    // Solo desde el fondo de la hoja: sobre un bloque manda el arrastre
    if (e.target !== dom.paper || e.button !== 0) return;

    const rect = dom.paper.getBoundingClientRect();
    ini = { x: toPaperUnits(e.clientX - rect.left), y: toPaperUnits(e.clientY - rect.top) };

    marco = document.createElement('div');
    marco.className = 'selectionMarquee';
    dom.paper.appendChild(marco);

    const mover = (ev) => {
      const actual = {
        x: toPaperUnits(ev.clientX - rect.left),
        y: toPaperUnits(ev.clientY - rect.top),
      };
      const r = rectDe(ini, actual);

      Object.assign(marco.style, {
        left: `${r.x1}px`, top: `${r.y1}px`,
        width: `${r.x2 - r.x1}px`, height: `${r.y2 - r.y1}px`,
      });

      // Se selecciona lo que INTERSECTA, no lo contenido por completo:
      // exigir contencion total obliga a barrer de mas.
      const dentro = getBlocks().filter((b) => {
        const el = dom.paper.querySelector(`.block[data-id="${b.id}"]`);
        const h = b.h || el?.offsetHeight || 0;

        return b.x < r.x2 && b.x + (b.w || 0) > r.x1 && b.y < r.y2 && b.y + h > r.y1;
      });

      setSelectedIds(dentro.map((b) => b.id));
      pintarSeleccion();
    };

    const soltar = () => {
      document.removeEventListener('mousemove', mover);
      document.removeEventListener('mouseup', soltar);
      marco?.remove();
      marco = null;
      ini = null;
    };

    document.addEventListener('mousemove', mover);
    document.addEventListener('mouseup', soltar);
  });
}

/* ------------------------------------------------------------------ *
 * Paginas del editor
 * ------------------------------------------------------------------ */

let paginaActual = 0;

export function getPaginaActual() {
  return paginaActual;
}

/** El lienzo muestra solo los bloques de la pagina abierta. */
function filtrarLienzoPorPagina() {
  dom.paper?.querySelectorAll('.block').forEach((el) => {
    const bloque = getBlockById(el.dataset.id);

    el.style.display = bloque && pageOf(bloque) !== paginaActual ? 'none' : '';
  });
}

function renderPageTabs() {
  const cont = document.getElementById('pageTabs');
  if (!cont) return;

  const bloques = getBlocks();
  const total = Math.max(pageCount(bloques), paginaActual + 1);

  cont.innerHTML = '';

  for (let i = 0; i < total; i++) {
    const tab = document.createElement('button');
    tab.type = 'button';
    tab.className = `pageTab${i === paginaActual ? ' active' : ''}`;
    tab.innerHTML = `<span>Página ${i + 1}</span><span class="pageCount">${blocksOfPage(bloques, i).length}</span>`;
    tab.addEventListener('click', () => irAPagina(i));
    cont.appendChild(tab);
  }

  const add = document.createElement('button');
  add.type = 'button';
  add.className = 'pageTabAdd';
  add.title = 'Agregar página';
  add.textContent = '+';
  add.addEventListener('click', () => irAPagina(total));
  cont.appendChild(add);
}

function irAPagina(i) {
  paginaActual = Math.max(0, i);

  clearSelectionUI();
  renderPageTabs();
  filtrarLienzoPorPagina();
}

function bindTools() {
  document.querySelectorAll('.tool').forEach((tool) => {
    // Skip if already bound
    if (tool.dataset.dragBound === 'true') return;
    tool.dataset.dragBound = 'true';
    
    tool.setAttribute('draggable', 'true');

    tool.addEventListener('dragstart', (e) => {
      const kind = tool.dataset.type || null;
      draggedToolType = kind;
      draggedToolPreset = tool.dataset.preset ? JSON.parse(tool.dataset.preset) : null;

      if (e.dataTransfer) {
        e.dataTransfer.setData(DRAG_MIME, kind || '');
        e.dataTransfer.setData('text/plain', kind || '');
        e.dataTransfer.effectAllowed = 'copy';
      }

      tool.classList.add('is-dragging');
    });

    tool.addEventListener('click', async () => {
      const kind = tool.dataset.type;
      if (!kind) return;

      let model;
      try {
        model = createBlockModel(kind, 0, 0);
      } catch (err) {
        console.error('Error creando bloque:', err);
        return;
      }

      if (tool.dataset.preset) {
        Object.assign(model.props, JSON.parse(tool.dataset.preset));
      }

      model.props.page = paginaActual;

      // Centrado horizontal y debajo de lo ya colocado
      const usado = getBlocks().reduce((max, b) => Math.max(max, (b.y || 0) + (b.h || 90)), 0);
      const paperW = dom.paper ? toPaperUnits(dom.paper.getBoundingClientRect().width) : 794;

      model.x = Math.max(20, Math.round((paperW - (model.w || 360)) / 2));
      model.y = Math.min(usado + 24, 1000);

      pushHistory('add', true);
      addBlockToStore(model);
      renderCanvas();
      setSelectedId(model.id);
      selectBlockById(model.id);

      autosaveDebounced();
    });

    tool.addEventListener('dragend', () => {
      draggedToolType = null;
      draggedToolPreset = null;
      tool.classList.remove('is-dragging');
      dom.paper?.classList.remove('drag-over');
    });
  });
}

function bindPaperDrop() {
  if (!dom.paper || !dom.canvasWrap) return;

  const allowDrop = (e) => {
    e.preventDefault();
    e.stopPropagation();

    if (e.dataTransfer) {
      e.dataTransfer.dropEffect = 'copy';
    }

    if (isInsidePaper(e.clientX, e.clientY)) {
      dom.paper.classList.add('drag-over');
    } else {
      dom.paper.classList.remove('drag-over');
    }
  };

  const clearDropHover = () => {
    dom.paper.classList.remove('drag-over');
  };

  const performDrop = async (e) => {
    e.preventDefault();
    e.stopPropagation();
    dom.paper.classList.remove('drag-over');

    if (!isInsidePaper(e.clientX, e.clientY)) return;

    const kind =
      draggedToolType ||
      e.dataTransfer?.getData(DRAG_MIME) ||
      e.dataTransfer?.getData('text/plain');

    if (!kind) {
      console.warn('No se detectó el tipo de bloque al soltar.');
      return;
    }

    let temp;
    try {
      temp = createBlockModel(kind, 80, 120);
    } catch (err) {
      console.error('Error creando bloque:', err);
      return;
    }

    if (draggedToolPreset) {
      Object.assign(temp.props, draggedToolPreset);
    }

    temp.props.page = paginaActual;

    pushHistory('add', true);

    addBlockToStore(temp);
    renderCanvas();

    const blockEl = dom.paper.querySelector(`.block[data-id="${temp.id}"]`);
    const pos = getPaperDropPosition(e.clientX, e.clientY, blockEl);

    updateBlock(temp.id, { x: pos.x, y: pos.y });
    renderCanvas();
    setSelectedId(temp.id);
    selectBlockById(temp.id);

    autosaveDebounced();
  };

  dom.canvasWrap.addEventListener('dragover', allowDrop);
  dom.paper.addEventListener('dragover', allowDrop);

  dom.canvasWrap.addEventListener('drop', performDrop);
  dom.paper.addEventListener('drop', performDrop);

  dom.canvasWrap.addEventListener('dragleave', clearDropHover);
  dom.paper.addEventListener('dragleave', clearDropHover);

  document.addEventListener('dragover', (e) => {
    if (draggedToolType) {
      e.preventDefault();
    }
  });

  document.addEventListener('drop', (e) => {
    if (draggedToolType && !e.target.closest('#paper') && !e.target.closest('#canvasWrap')) {
      e.preventDefault();
      dom.paper?.classList.remove('drag-over');
    }
  });

  dom.paper.addEventListener('mousedown', (e) => {
    if (e.button === 2) return;
    if (e.target === dom.paper) {
      clearSelectionUI();
    }
  });
}

function bindBlockInteractions() {
  if (!dom.paper) return;

  let activeId = null;
  let mode = null;
  let startX = 0;
  let startY = 0;
  let startLeft = 0;
  let startTop = 0;
  let startWidth = 0;
  let startHeight = 0;
  let rafId = null;
  let currentX = 0;
  let currentY = 0;
  let startFitBaseW = 0;
  let startFitBaseH = 0;
  let altPressed = false;
  let shiftPressed = false;
  // Posiciones al empezar el gesto, para mover el grupo sin acumular error
  let inicioGrupo = [];
  let resizeHandle = 'se';
  let startBox = null;
  // Un click simple no debe generar un paso de historial: solo se guarda
  // cuando el gesto llega a mover algo.
  let gestureDirty = false;

  function markGesture(label) {
    if (gestureDirty) return;
    gestureDirty = true;
    pushHistory(label, true);
  }

  function setInteractionLock(locked) {
    document.body.style.userSelect = locked ? 'none' : '';
    document.body.style.cursor = locked ? (mode === 'resize' ? 'nwse-resize' : 'grabbing') : '';
  }

  function applyLiveContentScale(blockEl, width, height) {
    const content = blockEl?.querySelector('.blockContent');
    if (!content) return;

    const widthScale = startFitBaseW > 0 ? width / startFitBaseW : 1;
    const heightScale = height && startFitBaseH > 0 ? height / startFitBaseH : 1;
    const scale = Math.max(0.35, Math.min(1, widthScale, heightScale));

    content.style.transform = `scale(${scale})`;
    content.style.width = scale < 1 ? `${100 / scale}%` : '100%';
    content.style.height = scale < 1 && height ? `${100 / scale}%` : '';
  }

  function onMove(e) {
    if (!activeId || !mode) return;

    // Guardar posición del mouse
    currentX = e.clientX;
    currentY = e.clientY;
    altPressed = e.altKey;
    shiftPressed = e.shiftKey;

    // Cancelar frame anterior si existe
    if (rafId) {
      cancelAnimationFrame(rafId);
    }

    // Usar requestAnimationFrame para sincronizar con el refresh rate
    rafId = requestAnimationFrame(() => {
      const block = getBlockById(activeId);
      const blockEl = dom.paper.querySelector(`.block[data-id="${activeId}"]`);
      if (!block || !blockEl) return;

      // Deltas en unidades de la hoja, no de pantalla
      const dx = toPaperUnits(currentX - startX);
      const dy = toPaperUnits(currentY - startY);

      if (dx !== 0 || dy !== 0) markGesture(mode);

      if (mode === 'move') {
        const paperRect = dom.paper.getBoundingClientRect();
        const paperW = toPaperUnits(paperRect.width);
        const paperH = toPaperUnits(paperRect.height);
        const blockW = blockEl.offsetWidth || block.w || 260;
        const blockH = blockEl.offsetHeight || block.h || 100;

        const rawX = clamp(startLeft + dx, 0, Math.max(0, paperW - blockW));
        const rawY = clamp(startTop + dy, 0, Math.max(0, paperH - blockH));

        // Alt desactiva el imán, como en Canva
        const snapped = altPressed
          ? { x: rawX, y: rawY, guides: [] }
          : applySnap(activeId, rawX, rawY, blockW, blockH, paperW, paperH);

        const newX = clamp(snapped.x, 0, Math.max(0, paperW - blockW));
        const newY = clamp(snapped.y, 0, Math.max(0, paperH - blockH));

        // Aplicar directamente sin transform
        blockEl.style.left = `${newX}px`;
        blockEl.style.top = `${newY}px`;
        blockEl.classList.add('dragging');

        drawSnapGuides(snapped.guides);

        // Actualizar el modelo inmediatamente
        updateBlock(activeId, { x: newX, y: newY });

        // El resto del grupo se mueve el mismo delta que el bloque arrastrado
        if (inicioGrupo.length > 1) {
          const dxReal = newX - startLeft;
          const dyReal = newY - startTop;

          inicioGrupo.forEach((otro) => {
            if (otro.id === activeId) return;

            updateBlock(otro.id, {
              x: Math.max(0, otro.x + dxReal),
              y: Math.max(0, otro.y + dyReal),
            });

            const el = dom.paper.querySelector(`.block[data-id="${otro.id}"]`);
            if (el) {
              el.style.left = `${Math.max(0, otro.x + dxReal)}px`;
              el.style.top = `${Math.max(0, otro.y + dyReal)}px`;
            }
          });
        }
      }

      if (mode === 'resize' && startBox) {
        const caja = resizeBox(resizeHandle, startBox, dx, dy, { keepRatio: shiftPressed });

        // El divisor no tiene alto propio: solo se estira a lo ancho
        const esDivisor = block.kind === 'divider';

        updateBlock(activeId, {
          x: caja.x,
          y: caja.y,
          w: caja.w,
          h: esDivisor ? null : caja.h,
          props: {
            fitBaseW: startFitBaseW,
            fitBaseH: startFitBaseH,
          },
        });

        blockEl.style.left = `${caja.x}px`;
        blockEl.style.top = `${caja.y}px`;
        blockEl.style.width = `${caja.w}px`;
        blockEl.style.height = esDivisor ? 'auto' : `${caja.h}px`;

        applyLiveContentScale(blockEl, caja.w, esDivisor ? null : caja.h);
      }
    });
  }

  function onUp() {
    gestureDirty = false;
    startBox = null;

    if (rafId) {
      cancelAnimationFrame(rafId);
      rafId = null;
    }

    clearSnapGuides();

    if (activeId) {
      const blockEl = dom.paper.querySelector(`.block[data-id="${activeId}"]`);
      if (blockEl) {
        blockEl.classList.remove('dragging');
      }
      
      persistBlockDebounced(activeId, 250);
      autosaveDebounced();
    }

    activeId = null;
    mode = null;
    setInteractionLock(false);
    document.removeEventListener('mousemove', onMove);
    document.removeEventListener('mouseup', onUp);
  }

  dom.paper.addEventListener('mousedown', (e) => {
    const blockEl = e.target.closest('.block');
    if (!blockEl) return;

    const id = blockEl.dataset.id;
    const block = getBlockById(id);
    if (!block) return;

    // Editable text - detener aquí
    if (e.target.closest('.editable')) {
      setSelectedId(id);
      selectBlockById(id);
      return;
    }

    // Manijas de redimensionado
    if (e.target.classList.contains('rz')) {
      if (block.locked) return;

      activeId = id;
      mode = 'resize';
      resizeHandle = e.target.dataset.handle || 'se';
      startX = e.clientX;
      startY = e.clientY;
      startWidth = block.w || blockEl.offsetWidth;
      startHeight = block.h || blockEl.offsetHeight;
      startBox = {
        x: block.x || 0,
        y: block.y || 0,
        w: startWidth,
        h: block.h || blockEl.offsetHeight,
      };
      startFitBaseW = block.props?.fitBaseW || startWidth;
      startFitBaseH = block.props?.fitBaseH || startHeight;

      setSelectedId(id);
      selectBlockById(id);
      blockEl.classList.add('dragging');
      setInteractionLock(true);

      document.addEventListener('mousemove', onMove);
      document.addEventListener('mouseup', onUp);
      e.preventDefault();
      e.stopPropagation();
      return;
    }

    // Handle de rotación
    if (e.target.classList.contains('rotateHandle')) {
      if (block.locked) return;

      activeId = id;
      mode = 'rotate';
      
      const rect = blockEl.getBoundingClientRect();
      const centerX = rect.left + rect.width / 2;
      const centerY = rect.top + rect.height / 2;
      
      const startAngle = Math.atan2(e.clientY - centerY, e.clientX - centerX) * (180 / Math.PI);
      const currentRotation = block.props?.rotation || 0;

      setSelectedId(id);
      selectBlockById(id);

      const onRotate = (moveEvent) => {
        const currentBlock = getBlockById(id);
        if (!currentBlock) return;

        markGesture('rotate');

        const angle = Math.atan2(moveEvent.clientY - centerY, moveEvent.clientX - centerX) * (180 / Math.PI);
        let newRotation = currentRotation + (angle - startAngle);
        
        // Normalizar entre 0 y 360
        newRotation = ((newRotation % 360) + 360) % 360;
        
        updateBlock(id, { 
          props: { 
            ...currentBlock.props,
            rotation: Math.round(newRotation) 
          } 
        });
        rebuildBlock(id);
      };

      const onRotateEnd = () => {
        document.removeEventListener('mousemove', onRotate);
        document.removeEventListener('mouseup', onRotateEnd);
        persistBlockDebounced(id, 250);
        autosaveDebounced();
      };

      document.addEventListener('mousemove', onRotate);
      document.addEventListener('mouseup', onRotateEnd);
      e.preventDefault();
      e.stopPropagation();
      return;
    }

    if (block.locked) {
      setSelectedId(id);
      selectBlockById(id);
      return;
    }

    // Shift o Ctrl agregan a la seleccion; un clic normal la reemplaza
    if (e.shiftKey || e.ctrlKey || e.metaKey) {
      toggleSelectedId(id);
      pintarSeleccion();
      e.preventDefault();
      e.stopPropagation();
      return;
    }

    if (!isSelected(id)) {
      setSelectedIds([id]);
    }

    pintarSeleccion();

    // Modo de arrastre (para todos los bloques, incluyendo imágenes)
    activeId = id;
    mode = 'move';
    startX = e.clientX;
    startY = e.clientY;
    startLeft = block.x || 0;
    startTop = block.y || 0;
    inicioGrupo = getSelectedBlocks().map((b) => ({ id: b.id, x: b.x || 0, y: b.y || 0 }));

    setSelectedId(id);
    selectBlockById(id);
    blockEl.classList.add('dragging');
    setInteractionLock(true);

    document.addEventListener('mousemove', onMove);
    document.addEventListener('mouseup', onUp);

    e.preventDefault();
    e.stopPropagation();
  });

  // Doble click en imagen para cambiarla
  dom.paper.addEventListener('dblclick', (e) => {
    const blockEl = e.target.closest('.block');
    if (!blockEl) return;

    const id = blockEl.dataset.id;
    const block = getBlockById(id);
    if (!block) return;

    // Solo para bloques de imagen
    if (block.kind === 'img' && e.target.closest('[data-imgbox]')) {
      pickImageForBlock(id);
      e.preventDefault();
      e.stopPropagation();
    }
  });

  // Fase de captura: corre antes del handler de abajo, con el estado todavía
  // sin modificar, que es justo lo que hay que guardar en el historial.
  dom.paper.addEventListener(
    'input',
    (e) => {
      if (e.target.closest('.editable')) pushHistory('text');
    },
    true
  );

  dom.paper.addEventListener('input', (e) => {
    const editable = e.target.closest('.editable');
    if (!editable) return;

    const blockEl = editable.closest('.block');
    if (!blockEl) return;

    const id = blockEl.dataset.id;

    updateBlock(id, {
      props: {
        html: editable.innerText,
      },
    });

    if (getSelectedId() === id) {
      const propText = document.getElementById('propText');
      if (propText) propText.value = editable.innerText;
    }

    persistBlockDebounced(id, 500);
    autosaveDebounced();
  });
}

/* ------------------------------------------------------------------ *
 * Deshacer / rehacer, portapapeles y atajos
 * ------------------------------------------------------------------ */

// Portapapeles interno: no se toca el del sistema.
let clipboardBlock = null;

function restoreAfterHistory(changed) {
  if (!changed) return;

  renderCanvas();
  clearSelectionUI();
  autosaveDebounced();
}

/**
 * Deshacer solo reescribe builder_state, que es la fuente de verdad. Las
 * filas de survey_blocks quedan como estaban; ya divergen por diseño y la
 * vista publica no las lee.
 */
function doUndo() {
  restoreAfterHistory(undo());
}

function doRedo() {
  restoreAfterHistory(redo());
}

function nudgeSelected(dx, dy) {
  const block = getSelectedBlock();
  if (!block || block.locked) return;

  pushHistory('nudge');

  updateBlock(block.id, {
    x: Math.max(0, Math.round((block.x || 0) + dx)),
    y: Math.max(0, Math.round((block.y || 0) + dy)),
  });

  renderCanvas();
  persistBlockDebounced(block.id, 400);
  autosaveDebounced();
}

async function pasteBlock() {
  if (!clipboardBlock) return;

  pushHistory('paste', true);

  // Cada pegado se desplaza un poco más para que no se apilen invisibles
  clipboardBlock.pasteCount = (clipboardBlock.pasteCount || 0) + 1;
  const offset = 24 * clipboardBlock.pasteCount;

  await cloneBlockFrom(clipboardBlock, offset, offset);
}

function bindKeyboard() {
  document.addEventListener('keydown', async (e) => {
    const inEditable =
      document.activeElement &&
      (document.activeElement.isContentEditable ||
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName));

    const withMeta = e.ctrlKey || e.metaKey;
    const key = e.key.toLowerCase();

    // Mientras se escribe, Ctrl+Z lo maneja el navegador sobre el texto
    if (withMeta && !inEditable) {
      if (key === 'z' && !e.shiftKey) {
        e.preventDefault();
        doUndo();
        return;
      }

      if (key === 'y' || (key === 'z' && e.shiftKey)) {
        e.preventDefault();
        doRedo();
        return;
      }

      if (key === 'v') {
        e.preventDefault();
        await pasteBlock();
        return;
      }
    }

    const selectedId = getSelectedId();
    if (!selectedId || inEditable) return;

    if (withMeta && key === 'c') {
      e.preventDefault();
      const block = getBlockById(selectedId);
      clipboardBlock = block ? JSON.parse(JSON.stringify(block)) : null;
      return;
    }

    if (withMeta && key === 'd') {
      e.preventDefault();
      await duplicateBlock(selectedId);
      return;
    }

    if (e.key === 'Escape') {
      clearSelectionUI();
      return;
    }

    const step = e.shiftKey ? 10 : 1;

    if (e.key === 'ArrowLeft') {
      e.preventDefault();
      nudgeSelected(-step, 0);
      return;
    }

    if (e.key === 'ArrowRight') {
      e.preventDefault();
      nudgeSelected(step, 0);
      return;
    }

    if (e.key === 'ArrowUp') {
      e.preventDefault();
      nudgeSelected(0, -step);
      return;
    }

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      nudgeSelected(0, step);
      return;
    }

    if (e.key === 'Delete' || e.key === 'Backspace') {
      e.preventDefault();
      await deleteSelectedBlock();
    }
  });
}

function bindContextMenu() {
  const menu = document.getElementById('builderContextMenu');
  if (!menu || !dom.paper) return;

  let targetBlockId = null;

  function hideMenu() {
    menu.style.display = 'none';
    targetBlockId = null;
  }

  function showMenu(x, y, blockId) {
    targetBlockId = blockId;
    menu.style.display = 'block';
    menu.style.left = `${x}px`;
    menu.style.top = `${y}px`;
  }

  dom.paper.addEventListener('contextmenu', (e) => {
    const blockEl = e.target.closest('.block');
    if (!blockEl) return;

    e.preventDefault();

    const id = blockEl.dataset.id;
    setSelectedId(id);
    selectBlockById(id);

    // El botón refleja el estado actual del bloque
    const lockBtn = document.getElementById('ctxLockBtn');
    if (lockBtn) {
      lockBtn.textContent = getBlockById(id)?.locked ? 'Desbloquear' : 'Bloquear';
    }

    showMenu(e.clientX, e.clientY, id);
  });

  document.addEventListener('click', () => hideMenu());
  document.addEventListener('scroll', () => hideMenu(), true);
  window.addEventListener('resize', () => hideMenu());

  menu.addEventListener('click', async (e) => {
    const btn = e.target.closest('button');
    if (!btn || !targetBlockId) return;

    const action = btn.dataset.action;
    const blockId = targetBlockId;
    hideMenu();

    if (action === 'delete') {
      await deleteSelectedBlock();
      return;
    }

    if (action === 'duplicate') {
      await duplicateBlock(blockId);
      return;
    }

    if (action === 'front') {
      bringToFront(blockId);
      return;
    }

    if (action === 'back') {
      sendToBack(blockId);
      return;
    }

    if (action === 'lock') {
      toggleLock(blockId);
    }
  });
}

/**
 * Historial para el panel de propiedades sin tocar render.js: se escucha en
 * fase de captura, así que el snapshot se toma antes de que los handlers del
 * inspector modifiquen el bloque.
 */
function bindInspectorHistory() {
  const panel = document.getElementById('props');
  if (!panel) return;

  panel.addEventListener('input', () => pushHistory('inspector'), true);
  panel.addEventListener('change', () => pushHistory('inspector'), true);
}

function bindTabs() {
  const railBtns = document.querySelectorAll('.railBtn');
  const leftTitle = document.getElementById('leftTitle');
  const leftSub = document.getElementById('leftSub');

  function showTab(key) {
    document.querySelectorAll('.tab').forEach((t) => {
      t.style.display = 'none';
    });

    const activeTab = document.getElementById(`tab_${key}`);
    if (activeTab) activeTab.style.display = 'block';

    railBtns.forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === key);
    });

    if (!leftTitle || !leftSub) return;

    if (key === 'text') {
      leftTitle.textContent = 'Herramientas';
      leftSub.textContent = 'Arrastra al documento.';
    } else if (key === 'questions') {
      leftTitle.textContent = 'Preguntas';
      leftSub.textContent = 'Componentes de encuesta listos.';
    } else if (key === 'media') {
      leftTitle.textContent = 'Media';
      leftSub.textContent = 'Coloca imágenes y formas.';
    } else if (key === 'templates') {
      leftTitle.textContent = 'Plantillas';
      leftSub.textContent = 'Inserta plantillas prediseñadas.';
    } else {
      leftTitle.textContent = 'Hoja';
      leftSub.textContent = 'Configuración visual de la hoja.';
    }

    // La paleta de cada pestaña se dibuja la primera vez que se abre
    if (PALETTE[key]) renderPalette(key);
    bindTools();

    if (key === 'templates') {
      ensureTemplatesLoaded();
    }
  }

  railBtns.forEach((btn) => {
    btn.addEventListener('click', () => showTab(btn.dataset.tab));
  });
}

/**
 * Escribe en la barra de aviso del editor, la misma que pinta el mensaje de
 * sesion tras publicar. Sin esto, un guardado fallido al publicar dejaba el
 * boton muerto y ninguna explicacion.
 */
function mostrarAviso(texto, tono = 'ok') {
  const aviso = document.getElementById('avisoEditor');
  if (!aviso) return;

  const cuerpo = document.getElementById('avisoTexto');
  if (cuerpo) cuerpo.textContent = texto;

  aviso.dataset.tono = tono;
  aviso.hidden = false;
}

/**
 * Publicar sale despues del guardado, nunca a la par.
 *
 * publish() rehace la proyeccion desde el builder_state que hay en la base: si
 * el POST del autosave todavia no salio, se publica la version anterior. El
 * formulario es real, asi que sin JS se envia igual; aqui solo se retrasa.
 */
function bindPublicar() {
  document.querySelectorAll('form[data-publicar]').forEach((form) => {
    form.addEventListener('submit', async (evento) => {
      evento.preventDefault();

      const boton = form.querySelector('button[type="submit"]');
      const textoOriginal = boton ? boton.textContent : null;

      if (boton) {
        boton.disabled = true;
        boton.textContent = 'Guardando…';
      }

      await flushAutosave();

      if (tieneCambiosSinGuardar()) {
        // Publicar ahora congelaria una version vieja sin decirlo.
        if (boton) {
          boton.disabled = false;
          boton.textContent = textoOriginal;
        }

        mostrarAviso(
          'No se pudo guardar el último cambio, así que no se publicó. Revisa la conexión y vuelve a intentarlo.',
          'error'
        );

        return;
      }

      if (boton) boton.textContent = 'Publicando…';

      // submit() del elemento no vuelve a disparar este manejador
      form.submit();
    });
  });
}

function init() {
  if (initialized || window.__BUILDER_MAIN_INIT__) return;
  initialized = true;
  window.__BUILDER_MAIN_INIT__ = true;

  cacheDom();
  if (!dom.paper) return;

  replaceState(window.__BUILDER_STATE__ || { v: 2, page: null, blocks: [] });

  fillFontsAndSizes();
  bindInspector();
  bindInspectorHistory();
  renderPalette('text');
  bindTools();
  bindTemplates();
  bindPaperDrop();
  bindBlockInteractions();
  bindKeyboard();
  bindContextMenu();
  bindTabs();
  bindZoom();
  bindPaletteSearch();
  bindGruposInspector();
  bindPageSettings();
  bindMarquee();
  bindAlignBar();
  bindPublicar();

  renderCanvas();
  renderPageTabs();
  filtrarLienzoPorPagina();
  resetHistory();
  setCloud('saved');

  // Exponer funciones globalmente para el código de estilos
  window.updateBlock = updateBlock;
  window.renderCanvas = renderCanvas;
  window.rebuildBlock = rebuildBlock;
  window.selectBlockById = selectBlockById;
  window.addBlockToStore = addBlockToStore;
  window.createBlockModel = createBlockModel;
  window.getSelectedBlock = getSelectedBlock;
}

document.addEventListener('DOMContentLoaded', init);
