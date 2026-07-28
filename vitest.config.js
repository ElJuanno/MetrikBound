import { defineConfig } from 'vite';

/**
 * Config aparte de vite.config.js a proposito: la de build usa
 * laravel-vite-plugin, que aca no hace falta y solo agrega ruido.
 *
 * Los tests corren con jsdom porque render.js manipula el DOM directamente.
 */
export default defineConfig({
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/__tests__/**/*.test.js'],
        globals: false,
        restoreMocks: true,
    },
});
