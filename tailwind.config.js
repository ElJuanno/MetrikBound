import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * Sistema visual: mesa de correccion.
 *
 * MetrikBound no es una app de formularios: es una mesa donde se corrige un
 * pliego. El cromo — barra, rail, inspector, barra lateral — es grafito; la
 * hoja A4 y las tarjetas de contenido son la unica superficie blanca de la
 * pantalla. El acento es bermellon de corrector y aparece solo donde algo se
 * selecciona, se marca o se corrige: nunca rellena una superficie grande.
 *
 * La escala anterior era la de Tailwind con otro nombre: `slate` redefinido
 * encima y `teal`/`sky`/`violet`/`indigo` apuntando todos al mismo objeto,
 * mientras cien hexadecimales de fabrica (#0f172a, #6366f1, #64748b) seguian
 * escritos a mano en las vistas, esquivando esta configuracion entera.
 *
 * Los alias se conservan porque las vistas los usan por todas partes, pero
 * ahora resuelven a una escala medida: cada gris de texto del 500 para arriba
 * pasa AA sobre las tres superficies claras, y eso lo comprueba
 * tests/Unit/DesignSystemTest.php con la aritmetica WCAG de verdad.
 */

/**
 * Neutros. Frios y ligeramente verdosos: el gris del grafito, no el azul de
 * Tailwind. Del 500 hacia arriba son colores de texto y todos pasan AA sobre
 * blanco, sobre #f2f8fa y sobre #ebf3f4. Del 400 hacia abajo son superficies
 * y bordes, y no se usan nunca como texto sobre claro.
 */
const neutral = {
    50: '#f2f8fa',   // fondo de contenido claro
    100: '#ebf3f4',  // superficie hundida: cabecera de tabla, campo desactivado
    200: '#d9e1e3',  // borde de tarjeta y separador de fila
    300: '#c3cdcf',  // borde de input
    400: '#95a1a4',  // texto secundario SOBRE CROMO OSCURO (7.07:1 sobre el panel)
    500: '#5e6a6d',  // el gris critico: toda etiqueta. 4.96:1 en la peor superficie
    600: '#4d595c',  // cuerpo de texto en claro (7.24:1)
    700: '#3d494b',  // enfasis medio e iconos (9.32:1)
    800: '#2c3638',  // filo fuerte del cromo
    900: '#1e2729',  // MESA: el lienzo donde se apoya el pliego
    950: '#141c1e',  // PANEL-ALTO: grupo abierto, pestana activa, boton primario
};

/**
 * Bermellon de corrector. Un solo acento, y casi siempre como trazo: el 600 es
 * contorno de seleccion y anillo de foco, el 700 es el unico que rellena (y
 * solo en el boton de confirmar). Los tonos 300 y 400 existen porque sobre el
 * cromo oscuro hay que subir la luminosidad para que el acento se lea.
 */
const accent = {
    50: '#fff1ed',
    100: '#fee2db',
    200: '#fecabe',
    300: '#f9a996',  // enlace dentro del cromo oscuro (9.95:1)
    400: '#f08269',  // acento de lectura en cromo: chip, valor activo (7.24:1)
    500: '#e45d3f',
    600: '#d14628',  // trazo: seleccion, tirador, foco sobre el papel (4.55:1)
    700: '#ac371c',  // texto de acento en claro (6.33:1 sobre blanco)
    800: '#872a16',
    900: '#6d2212',
    950: '#3d1109',
};

/**
 * Verde de estado. No es un segundo acento: solo dice publicada / aprobado.
 * Nunca se usa para accion ni para navegacion.
 */
const ok = {
    50: '#eaf8ed',
    100: '#d3f0da',
    200: '#a9e0b8',
    300: '#88d29d',
    400: '#6cc185',  // estado dentro del cromo oscuro (8.58:1)
    500: '#4a9b64',
    600: '#357d4d',  // icono y texto de estado en claro (5.01:1)
    700: '#2a6a3f',  // texto sobre su propio fondo suave (5.92:1)
    800: '#215333',
    900: '#1b422a',
    950: '#0d2415',
};

export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                // Cromo y app: IBM Plex Sans. Se reconoce a 13px, que es donde
                // vive un inspector de 40 campos, y no es la mediana de
                // cualquier interfaz reciente.
                sans: ['IBM Plex Sans', ...defaultTheme.fontFamily.sans],
                // Las cifras tienen familia, no una feature: coordenadas,
                // milimetros, zoom, nota del examen, contadores.
                mono: ['IBM Plex Mono', ...defaultTheme.fontFamily.mono],
                // El documento sigue siendo Inter. Asi la frontera cromo/
                // documento existe de verdad, y las encuestas ya publicadas no
                // se repintan al cambiar el cromo.
                papel: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                accent,
                ok,
                // Alias heredados: cientos de clases teal-*/sky-*/violet-*/
                // indigo-* en las vistas. Resuelven al acento para que ninguna
                // pueda meter un color de fuera por descuido.
                teal: accent,
                sky: accent,
                violet: accent,
                indigo: accent,
                slate: neutral,
                // red y rose convivian para el MISMO rol de error, a cuarenta
                // lineas de distancia en el mismo archivo. Ahora son el acento:
                // el bermellon ya es el color de "algo esta mal", y el error se
                // dice con filete y palabra, no con relleno.
                red: accent,
                rose: accent,
                emerald: ok,
                green: ok,
            },
            borderRadius: {
                // Cinco escalones atados al tamano de la caja, no un valor
                // global. La escala anterior (8/10/14/18/22/26) era una serie
                // generada: +2 y luego cuatro veces +4, que ningun ojo pide.
                //
                // Los saltos de 2px abajo son los que se ven cuando un chip de
                // 18px y un input de 28px estan uno al lado del otro; de 10
                // para arriba el ojo ya no distingue 12 de 14, asi que se salta.
                sm: '3px',        // micro: tirador, casilla, muestra de color
                DEFAULT: '5px',   // controles de 24-28px
                md: '5px',        // el mas usado en las vistas
                lg: '7px',        // controles de 32-36px y filas
                xl: '10px',       // contenedores: .card, panel, tabla
                '2xl': '14px',    // lo que flota: popover, menu, modal
                '3xl': '14px',
            },
            boxShadow: {
                // La profundidad la hace el escalon de superficie mas un filo
                // de 1px; la sombra queda para lo que de verdad esta por encima
                // de algo. Antes habia nueve declaraciones en tres archivos
                // para tres roles reales, dos identicas byte a byte, y los
                // tramos medio y alto no los invocaba nadie.
                none: 'none',
                // Unica sombra del tema claro: menus y modales.
                menu: '0 0 0 1px rgb(30 39 41 / 0.08), 0 10px 24px -12px rgb(30 39 41 / 0.28)',
                // La hoja apoyada en la mesa. Unica sombra grande del producto,
                // y esta justificada porque es lo unico que se apoya de verdad.
                pliego: '0 0 0 1px rgb(6 12 14 / 0.55), 0 1px 1px rgb(6 12 14 / 0.5), 0 24px 40px -24px rgb(6 12 14 / 0.8)',
                arrastre: '0 8px 18px -6px rgb(6 12 14 / 0.55)',
                // Alias: las vistas piden shadow-sm/md/lg/xl/2xl por todas
                // partes. En claro una tarjeta estatica no lleva sombra sino
                // borde, asi que los tramos bajos son un filo y los altos la
                // sombra de menu. Ninguna vista se queda sin nada.
                sm: '0 0 0 1px rgb(30 39 41 / 0.06)',
                DEFAULT: '0 0 0 1px rgb(30 39 41 / 0.06)',
                md: '0 0 0 1px rgb(30 39 41 / 0.08), 0 10px 24px -12px rgb(30 39 41 / 0.28)',
                lg: '0 0 0 1px rgb(30 39 41 / 0.08), 0 10px 24px -12px rgb(30 39 41 / 0.28)',
                xl: '0 0 0 1px rgb(30 39 41 / 0.08), 0 10px 24px -12px rgb(30 39 41 / 0.28)',
                '2xl': '0 0 0 1px rgb(30 39 41 / 0.08), 0 10px 24px -12px rgb(30 39 41 / 0.28)',
            },
        },
    },

    plugins: [forms],
};
