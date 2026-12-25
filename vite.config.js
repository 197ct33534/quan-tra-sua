import { readdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                ...readdirSync('resources/css/themes').map((file) => `resources/css/themes/${file}`),
                'resources/js/app.js',
                'resources/css/admin.css',
                'resources/js/admin.js',
                'resources/js/labels.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
