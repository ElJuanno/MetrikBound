import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * Sistema visual: neutro editorial.
 *
 * Un solo acento y una escala de grises fria. Las vistas ya usan clases
 * `teal-*` y `slate-*` por todos lados, asi que en vez de reescribir cientos
 * de clases se redefinen las dos escalas: cambiar el acento del producto es
 * cambiar estos valores.
 *
 * `sky` y `violet` se colapsan sobre el acento a proposito, para que ninguna
 * vista pueda meter un tercer color por descuido.
 */
const accent = {
    50: '#eef4ff',
    100: '#dce8ff',
    200: '#bed4ff',
    300: '#92b6ff',
    400: '#5e8ff8',
    500: '#3a6ff0',
    600: '#2f6feb',
    700: '#2456c4',
    800: '#22489c',
    900: '#1f3f7d',
    950: '#17284d',
};

const neutral = {
    50: '#f7f8f9',
    100: '#eff1f3',
    200: '#e3e6e9',
    300: '#cfd4d9',
    400: '#a2aab3',
    // 4.93:1 sobre la superficie hundida, la peor del sistema.
    // El #767e88 anterior daba 3.63 y es el color de cada etiqueta.
    500: '#656d77',
    600: '#5b636d',
    700: '#464d56',
    800: '#2e343b',
    900: '#1c2126',
    950: '#14171a',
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
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                accent,
                teal: accent,
                sky: accent,
                violet: accent,
                indigo: accent,
                slate: neutral,
            },
            borderRadius: {
                // Los controles vivian en 6px dentro de tarjetas de 18: el
                // salto se veia. Subidos a 10, el canto del boton acompana al
                // de la tarjeta que lo contiene.
                sm: '8px',
                md: '10px',
                lg: '14px',
                xl: '18px',
                '2xl': '22px',
                '3xl': '26px',
            },
            boxShadow: {
                sm: '0 1px 2px rgb(20 23 26 / 0.06)',
                DEFAULT: '0 1px 2px rgb(20 23 26 / 0.06)',
                md: '0 2px 6px rgb(20 23 26 / 0.07)',
                lg: '0 6px 20px rgb(20 23 26 / 0.08)',
                xl: '0 12px 32px rgb(20 23 26 / 0.10)',
            },
        },
    },

    plugins: [forms],
};
