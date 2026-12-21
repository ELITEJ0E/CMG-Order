import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

/**
 * Helper tests run in Node. A component test names its own browser-like environment with `// @vitest-environment jsdom`
 * on its first line, and mounts the component with `@vue/test-utils`.
 */
export default defineConfig({ plugins: [vue()] });
