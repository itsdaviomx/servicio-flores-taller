import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

// Dentro de Docker, Vite escucha en todas las interfaces del contenedor y el
// navegador se conecta por localhost (puerto publicado en compose.yaml).
const inDocker = process.env.VITE_IN_DOCKER === 'true';

export default defineConfig({
    plugins: [
        laravel({
            // Dos entradas: el cliente del portal no descarga la app interna.
            input: ['resources/js/admin/main.tsx', 'resources/js/portal/main.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
    server: {
        ...(inDocker && { host: '0.0.0.0', hmr: { host: 'localhost' } }),
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
