import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
                // Colour-theme fonts (tech / lux / professional). Not
                // preloaded: browsers fetch a face only once a theme uses it.
                bunny('Space Grotesk', {
                    weights: [400, 500, 600],
                    preload: false,
                }),
                bunny('DM Sans', { weights: [400, 500, 600], preload: false }),
                bunny('Playfair Display', {
                    weights: [500, 600, 700],
                    preload: false,
                }),
                bunny('Inter', { weights: [400, 500, 600], preload: false }),
            ],
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ],
});
