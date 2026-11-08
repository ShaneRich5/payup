import { fileURLToPath } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

/**
 * Storybook's own Vite config. The app's vite.config.ts relies on the Laravel
 * and Inertia plugins, which expect to run inside a Laravel app, so stories
 * get just React, Tailwind and the `@/` alias.
 */
export default defineConfig({
    plugins: [react(), tailwindcss()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('../resources/js', import.meta.url)),
        },
    },
});
