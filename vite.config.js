import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/site.css', 'resources/js/site.js', 'resources/css/admin.css', 'resources/css/flux.css', 'resources/js/flux.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
