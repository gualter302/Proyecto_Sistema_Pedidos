import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    // El dev server corre dentro del contenedor "vite"; estas opciones permiten
    // que el navegador de Windows lo alcance en localhost:5174.
    server: {
        host: '0.0.0.0',
        port: 5174,
        strictPort: true,
        origin: 'http://localhost:5174',
        cors: true, // los subdominios (pizzeria.localhost:8002) cargan los assets desde aquí
        hmr: {
            host: 'localhost',
            port: 5174,
        },
        watch: {
            usePolling: true, // necesario para detectar cambios sobre carpetas de Windows
            interval: 1000,
            ignored: ['**/vendor/**', '**/node_modules/**', '**/storage/**', '**/public/**'],
        },
    },
});
