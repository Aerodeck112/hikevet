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
    build: {
        // Telefoanele echipei sunt resetate si fara cont Google, deci raman cu WebView-ul din fabrica (uneori Chrome 6x-8x
        // pe Android 10-12). Codul se transforma pentru browsere din 2018 incoace, altfel pagina /flux ramane alba.
        target: ['chrome64', 'edge79', 'firefox67', 'safari12'],
        cssTarget: ['chrome64', 'safari12'],
    },
});
