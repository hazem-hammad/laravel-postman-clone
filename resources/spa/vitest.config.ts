import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import path from 'node:path';

export default defineConfig({
  plugins: [react()],
  resolve: { alias: { '@': path.resolve(__dirname, 'src') } },
  test: {
    environment: 'happy-dom',
    setupFiles: ['./src/test-setup.ts'],
    globals: true,
    // v0.7.8 — Playwright owns `tests/visual/`. Excluding it here keeps
    // `npm test -- --run` strictly a Vitest workload; the visual harness
    // is driven through `npm run test:visual` instead.
    exclude: ['**/node_modules/**', '**/dist/**', 'tests/visual/**'],
  },
});
