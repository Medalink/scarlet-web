import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/class.css',
                'resources/css/class-section.css',
                'resources/css/dungeons.css',
                'resources/css/tailwind.css',
                'resources/css/sessions.css',
                'resources/css/player.css',
                'resources/css/armory.css',
                'resources/css/talent-frame.css',
                'resources/css/landing.css',
                'resources/css/download.css',
                'resources/js/landing.js',
                'resources/js/download.js',
                'resources/js/sc.js',
                'resources/js/map/design.js',
                'resources/js/scene.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    worker: {
        format: 'es',
    },
    build: {
        rollupOptions: {
            output: {
                manualChunks: (id) => (id.includes('node_modules/three/') ? 'three' : undefined),
            },
        },
    },
    resolve: {
        preserveSymlinks: true,
    },
    server: {
        host: '0.0.0.0',
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
