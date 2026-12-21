import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'
import path from 'node:path'

export default defineConfig({
  plugins: [vue()],
  envDir: path.resolve(__dirname, 'tests/fixtures/vitest-env'),
  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'resources/js'),
    },
  },
  test: {
    environment: 'node',
    include: ['resources/js/**/*.test.ts'],
    exclude: ['resources/js/archive/**', '**/node_modules/**'],
  },
})
