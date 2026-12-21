import { resolve } from 'node:path';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

/**
 * Component and helper tests: a Vue component mounted alone with its props, or a helper in `resources/js/*.ts`, with no
 * server, database or browser. The other levels, and what each sees: `tests/ui/README.md`, "Test levels".
 */
export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: {
            '@': resolve(import.meta.dirname, 'resources/js'),
            '@test': resolve(import.meta.dirname, 'tests/vitest'),
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.ts'],
        setupFiles: ['tests/vitest/setup.ts'],
    },
});
