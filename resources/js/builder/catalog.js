/**
 * Catalogo de la paleta.
 *
 * Antes cada herramienta era ~10 lineas de HTML de vista previa escritas a
 * mano en edit.blade.php: 375 lineas para 35 bloques, y la vista previa podia
 * quedar distinta del bloque real. Ahora la paleta se genera de aqui y la
 * miniatura la dibuja el mismo renderizador que el lienzo, asi que no pueden
 * desincronizarse.
 *
 * Agregar un bloque a la paleta = una entrada aca.
 *
 *   kind    clave en BLOCK_DEFAULTS (config.js)
 *   label   nombre visible
 *   group   subtitulo dentro de la pestana
 *   preset  props que pisan las de BLOCK_DEFAULTS (variantes de estilo)
 *   span    2 para ocupar el ancho completo de la grilla
 */

export const PALETTE = {
  text: [
    { group: 'Títulos y texto' },
    { kind: 'title', label: 'Título', span: 2, preset: { html: 'Título principal', fontSize: 32 } },
    { kind: 'title', label: 'Título serif', preset: { html: 'Título serif', fontSize: 26, font: 'merriweather' } },
    { kind: 'title', label: 'Subtítulo', preset: { html: 'Subtítulo', fontSize: 20, color: '#5b636d' } },
    { kind: 'text', label: 'Párrafo', preset: { html: 'Un párrafo para describir o explicar algo.', fontSize: 14 } },
    { kind: 'text', label: 'Nota', preset: { html: 'Nota o aclaración.', fontSize: 12, color: '#656d77' } },

    { group: 'Listas y datos' },
    { kind: 'list', label: 'Lista', preset: {} },
    { kind: 'list_numbered', label: 'Lista numerada', preset: {} },
    { kind: 'table', label: 'Tabla', span: 2, preset: {} },
    { kind: 'kpi', label: 'Dato destacado', preset: {} },
    { kind: 'spacer', label: 'Espacio', preset: {} },

    { group: 'Separadores' },
    { kind: 'divider', label: 'Línea', span: 2 },
    { kind: 'divider_double', label: 'Doble' },
    { kind: 'divider_dashed', label: 'Punteada' },
    { kind: 'divider_gradient', label: 'Degradada' },
    { kind: 'divider_dots', label: 'Puntos' },
    { kind: 'divider_text', label: 'Con texto', span: 2 },

    { group: 'Destacados' },
    { kind: 'highlight_box', label: 'Info' },
    { kind: 'highlight_success', label: 'Éxito' },
    { kind: 'highlight_warning', label: 'Aviso' },
    { kind: 'highlight_danger', label: 'Alerta' },
    { kind: 'callout', label: 'Recuadro con título' },
    { kind: 'callout_tip', label: 'Consejo' },
    { kind: 'quote', label: 'Cita', span: 2 },
    { kind: 'badge', label: 'Etiqueta' },
    { kind: 'badge_solid', label: 'Etiqueta sólida' },
    { kind: 'number_heading', label: 'Sección numerada', span: 2 },
  ],

  questions: [
    { group: 'Respuesta corta' },
    { kind: 'q_text', label: 'Texto', span: 2 },
    { kind: 'q_textarea', label: 'Texto largo', span: 2 },
    { kind: 'q_email', label: 'Correo' },
    { kind: 'q_phone', label: 'Teléfono' },
    { kind: 'q_date', label: 'Fecha' },
    { kind: 'q_file', label: 'Archivo', span: 2 },

    { group: 'Elegir' },
    { kind: 'q_radio', label: 'Opción única', span: 2 },
    { kind: 'q_check', label: 'Casillas', span: 2 },
    { kind: 'q_select', label: 'Desplegable', span: 2 },
    { kind: 'q_yesno', label: 'Sí / No', span: 2 },

    { group: 'Medir' },
    { kind: 'q_stars', label: 'Estrellas', span: 2 },
    { kind: 'q_scale', label: 'Escala 1-5', span: 2 },
    { kind: 'q_numeric', label: 'Escala numérica', span: 2 },
    { kind: 'q_nps', label: 'NPS 0-10', span: 2 },

    { group: 'Avanzadas' },
    { kind: 'q_matrix', label: 'Matriz', span: 2 },
    { kind: 'q_ranking', label: 'Ranking', span: 2 },
  ],

  media: [
    { group: 'Imagen' },
    { kind: 'img', label: 'Imagen', span: 2 },

    { group: 'Formas' },
    { kind: 'shape_rect', label: 'Rectángulo' },
    { kind: 'shape_triangle', label: 'Triángulo' },
    { kind: 'shape_diagonal', label: 'Diagonal', span: 2 },

    { group: 'Bandas' },
    { kind: 'header_band', label: 'Encabezado', span: 2 },
    { kind: 'footer_band', label: 'Pie', span: 2 },

    { group: 'Campos de formulario' },
    { kind: 'field_line', label: 'Línea para completar', span: 2 },
    { kind: 'field_date_line', label: 'Fecha con línea' },
    { kind: 'field_signature', label: 'Firma' },
    { kind: 'document_note', label: 'Nota al pie', span: 2 },
  ],
};

/** Entradas reales (sin los separadores de grupo) de una pestaña. */
export function paletteEntries(tab) {
  return (PALETTE[tab] || []).filter((e) => e.kind);
}

/** Todas las entradas del catálogo, de todas las pestañas. */
export function allPaletteEntries() {
  return Object.keys(PALETTE).flatMap(paletteEntries);
}
