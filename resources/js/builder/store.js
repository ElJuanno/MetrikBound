import { DEFAULT_PAGE_STATE } from './config';

function clone(obj) {
  return JSON.parse(JSON.stringify(obj));
}

export const BuilderStore = {
  state: {
    v: 2,
    page: clone(DEFAULT_PAGE_STATE),
    blocks: [],
    // selectedIds es la seleccion real; selectedId es el ultimo tocado y lo
    // usa el inspector, que edita un bloque por vez.
    selectedIds: [],
    selectedId: null,
    zCounter: 10,
  },
};

export function getState() {
  return BuilderStore.state;
}

export function getBlocks() {
  return BuilderStore.state.blocks;
}

export function getBlockById(id) {
  return getBlocks().find((b) => String(b.id) === String(id)) || null;
}

export function getBlockByDbId(dbId) {
  return getBlocks().find((b) => String(b.dbId) === String(dbId)) || null;
}

export function setBlocks(blocks) {
  BuilderStore.state.blocks = Array.isArray(blocks) ? blocks : [];
}

export function setPage(page) {
  BuilderStore.state.page = page ? clone(page) : clone(DEFAULT_PAGE_STATE);
}

export function setSelectedId(id) {
  BuilderStore.state.selectedId = id;
  BuilderStore.state.selectedIds = id === null ? [] : [id];
}

export function getSelectedIds() {
  return BuilderStore.state.selectedIds;
}

export function getSelectedBlocks() {
  return BuilderStore.state.selectedIds
    .map((id) => getBlockById(id))
    .filter(Boolean);
}

export function setSelectedIds(ids) {
  const unicos = [...new Set(ids.map(String))];

  BuilderStore.state.selectedIds = unicos;
  BuilderStore.state.selectedId = unicos.length ? unicos[unicos.length - 1] : null;
}

/** Agrega o quita un bloque de la seleccion (shift o ctrl + clic). */
export function toggleSelectedId(id) {
  const actual = BuilderStore.state.selectedIds;
  const clave = String(id);

  setSelectedIds(
    actual.includes(clave) ? actual.filter((x) => x !== clave) : [...actual, clave]
  );
}

export function isSelected(id) {
  return BuilderStore.state.selectedIds.includes(String(id));
}

export function getSelectedId() {
  return BuilderStore.state.selectedId;
}

export function getSelectedBlock() {
  return getBlockById(BuilderStore.state.selectedId);
}

export function clearSelectedId() {
  BuilderStore.state.selectedId = null;
  BuilderStore.state.selectedIds = [];
}

export function setVersion(v) {
  BuilderStore.state.v = v || 2;
}

export function nextZ() {
  BuilderStore.state.zCounter += 1;
  return BuilderStore.state.zCounter;
}

export function syncZCounterFromBlocks() {
  const maxZ = getBlocks().reduce((max, b) => Math.max(max, Number(b.z || 0)), 10);
  BuilderStore.state.zCounter = maxZ;
}

export function addBlockToStore(block) {
  BuilderStore.state.blocks.push(block);
  syncZCounterFromBlocks();
  return block;
}

export function updateBlock(id, patch) {
  const block = getBlockById(id);
  if (!block || !patch) return null;

  const prevProps = { ...(block.props || {}) };
  const { props, ...rest } = patch;

  Object.assign(block, rest);

  if (props) {
    block.props = {
      ...prevProps,
      ...props,
    };
  }

  return block;
}

export function removeBlock(id) {
  const idx = getBlocks().findIndex((b) => String(b.id) === String(id));
  if (idx === -1) return false;

  BuilderStore.state.blocks.splice(idx, 1);

  BuilderStore.state.selectedIds = BuilderStore.state.selectedIds.filter(
    (x) => x !== String(id)
  );

  if (BuilderStore.state.selectedId === id) {
    BuilderStore.state.selectedId = BuilderStore.state.selectedIds.at(-1) ?? null;
  }

  return true;
}

export function migrateBuilderState(state) {
  if (!state) return null;

  const migrated = clone(state);

  // Ensure version
  if (!migrated.v) {
    migrated.v = 1;
  }

  // Migrate from v1 to v2
  if (migrated.v === 1) {
    // Add default visualStyle to question blocks
    if (Array.isArray(migrated.blocks)) {
      migrated.blocks.forEach((block) => {
        if (['q_text', 'q_radio', 'q_check', 'q_yesno'].includes(block.kind)) {
          if (!block.props) block.props = {};
          if (!block.props.visualStyle) {
            block.props.visualStyle = 'modern';
          }
        }
      });
    }

    // Ensure page object exists
    if (!migrated.page) {
      migrated.page = clone(DEFAULT_PAGE_STATE);
    }

    // Update version
    migrated.v = 2;
  }

  return migrated;
}

export function replaceState(newState) {
  const migratedState = migrateBuilderState(newState);
  
  BuilderStore.state.v = migratedState?.v || 2;
  BuilderStore.state.page = migratedState?.page ? clone(migratedState.page) : clone(DEFAULT_PAGE_STATE);
  BuilderStore.state.blocks = Array.isArray(migratedState?.blocks) ? clone(migratedState.blocks) : [];
  BuilderStore.state.selectedId = null;
  BuilderStore.state.selectedIds = [];
  syncZCounterFromBlocks();
}

export function exportStateSnapshot() {
  return clone({
    v: BuilderStore.state.v,
    page: BuilderStore.state.page,
    blocks: BuilderStore.state.blocks,
  });
}

/* ------------------------------------------------------------------ *
 * Historial (deshacer / rehacer)
 * ------------------------------------------------------------------ */

const HISTORY_LIMIT = 60;

// Dos cambios seguidos del mismo tipo dentro de esta ventana cuentan como uno
// solo: escribir en un bloque no debe generar un paso por tecla.
const COALESCE_MS = 600;

const history = {
  past: [],
  future: [],
  lastLabel: null,
  lastAt: 0,
};

function applySnapshot(snapshot) {
  BuilderStore.state.v = snapshot.v || 2;
  BuilderStore.state.page = snapshot.page ? clone(snapshot.page) : clone(DEFAULT_PAGE_STATE);
  BuilderStore.state.blocks = Array.isArray(snapshot.blocks) ? clone(snapshot.blocks) : [];
  BuilderStore.state.selectedId = null;
  BuilderStore.state.selectedIds = [];
  syncZCounterFromBlocks();
}

/**
 * Guarda el estado ACTUAL antes de modificarlo. Llamar justo antes de cada
 * mutacion, no despues.
 *
 * @param {string} label  agrupa cambios continuos (escribir, arrastrar)
 * @param {boolean} force ignora el agrupamiento
 */
export function pushHistory(label = 'edit', force = false) {
  const now = Date.now();

  if (!force && label === history.lastLabel && now - history.lastAt < COALESCE_MS) {
    history.lastAt = now;
    return;
  }

  history.past.push(exportStateSnapshot());

  if (history.past.length > HISTORY_LIMIT) {
    history.past.shift();
  }

  history.future.length = 0;
  history.lastLabel = label;
  history.lastAt = now;
}

export function undo() {
  if (history.past.length === 0) return false;

  history.future.push(exportStateSnapshot());
  applySnapshot(history.past.pop());

  history.lastLabel = null;

  return true;
}

export function redo() {
  if (history.future.length === 0) return false;

  history.past.push(exportStateSnapshot());
  applySnapshot(history.future.pop());

  history.lastLabel = null;

  return true;
}

export function canUndo() {
  return history.past.length > 0;
}

export function canRedo() {
  return history.future.length > 0;
}

export function resetHistory() {
  history.past.length = 0;
  history.future.length = 0;
  history.lastLabel = null;
  history.lastAt = 0;
}