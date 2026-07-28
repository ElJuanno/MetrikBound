/**
 * Resolver de estilos de bloque.
 *
 * Equivalente exacto de App\Support\BlockStyles (PHP). El editor y la encuesta
 * publicada renderizan con motores distintos, asi que cada propiedad de estilo
 * nueva se agrega aqui y en su gemelo PHP, y no repartida por cada tipo de
 * bloque en los dos renderizadores.
 *
 * Cualquier cambio aqui debe replicarse en app/Support/BlockStyles.php.
 */

const SHADOWS = {
  none: 'none',
  sm: '0 1px 3px rgba(15,23,42,.12)',
  md: '0 6px 18px rgba(15,23,42,.14)',
  lg: '0 18px 40px rgba(15,23,42,.18)',
};

function num(value, fallback) {
  const parsed = Number(value);
  return Number.isFinite(parsed) ? parsed : fallback;
}

/**
 * Fondo del bloque: color plano o degradado si props.gradient esta activo.
 */
export function resolveBackground(props = {}) {
  if (!props.bg) return '';

  if (props.gradient && props.gradientTo) {
    const angle = num(props.gradientAngle, 135);
    return `linear-gradient(${angle}deg, ${props.bg}, ${props.gradientTo})`;
  }

  return props.bg;
}

/**
 * Declaraciones CSS comunes a cualquier bloque, como pares [propiedad, valor].
 * Se devuelven pares en vez de una cadena para que el editor pueda aplicarlas
 * con el.style sin volver a parsear.
 */
export function resolveBoxStyle(props = {}) {
  const out = [];

  const radius = num(props.radius, 0);
  if (radius > 0) out.push(['border-radius', `${radius}px`]);

  const padding = props.padding;
  if (padding !== undefined && padding !== null && padding !== '') {
    out.push(['padding', `${num(padding, 0)}px`]);
  }

  const shadow = SHADOWS[props.shadow] || null;
  if (shadow && shadow !== 'none') out.push(['box-shadow', shadow]);

  const lineHeight = num(props.lineHeight, 0);
  if (lineHeight > 0) out.push(['line-height', String(lineHeight)]);

  const letterSpacing = props.letterSpacing;
  if (letterSpacing !== undefined && letterSpacing !== null && letterSpacing !== '') {
    out.push(['letter-spacing', `${num(letterSpacing, 0)}px`]);
  }

  if (props.bold) out.push(['font-weight', '800']);
  if (props.italic) out.push(['font-style', 'italic']);
  if (props.underline) out.push(['text-decoration', 'underline']);

  const background = resolveBackground(props);
  if (background) out.push(['background', background]);

  return out;
}

/** Misma informacion como cadena CSS, para inyectar en un atributo style. */
export function resolveBoxStyleString(props = {}) {
  return resolveBoxStyle(props)
    .map(([prop, value]) => `${prop}:${value}`)
    .join(';');
}

/**
 * Aplica el estilo a un elemento del editor, limpiando lo que ya no aplica
 * (el DOM se reutiliza entre renders, no se recrea).
 */
const MANAGED_PROPERTIES = [
  'border-radius',
  'padding',
  'box-shadow',
  'line-height',
  'letter-spacing',
  'font-weight',
  'font-style',
  'text-decoration',
  'background',
];

export function applyBoxStyle(el, props = {}) {
  if (!el) return;

  const resolved = new Map(resolveBoxStyle(props));

  MANAGED_PROPERTIES.forEach((property) => {
    if (resolved.has(property)) {
      el.style.setProperty(property, resolved.get(property));
    } else {
      el.style.removeProperty(property);
    }
  });
}

export const SHADOW_PRESETS = SHADOWS;
