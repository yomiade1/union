import { copyFileSync, mkdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// The Inter files used when theme.font is `inter` (ThemeCss adds their @font-face rules).
const interFiles = ['latin', 'latin-ext', 'vietnamese'].map((subset) => `inter-${subset}-wght-normal.woff2`);

function copyInter() {
    return {
        name: 'copy-inter',
        apply: 'build',
        buildStart() {
            mkdirSync('public/fonts', { recursive: true });
            for (const file of interFiles) {
                copyFileSync(`node_modules/@fontsource-variable/inter/files/${file}`, `public/fonts/${file}`);
            }
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/filament/admin/theme.css'],
            refresh: true,
        }),
        tailwindcss(),
        copyInter(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
