import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'node:path';

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: { '@': path.resolve(__dirname, 'src') },
  },
  base: '/postman/dist/',
  build: {
    outDir: path.resolve(__dirname, '../dist'),
    emptyOutDir: true,
    manifest: 'manifest.json',
    rollupOptions: {
      input: path.resolve(__dirname, 'src/main.tsx'),
      output: {
        // Split Monaco out of the initial bundle. The editor lazy-loads
        // via React.lazy, so this chunk is fetched on-demand the first
        // time MonacoArea mounts (raw body editor or response viewer).
        manualChunks: {
          monaco: ['monaco-editor', '@monaco-editor/react'],
        },
      },
    },
  },
  server: {
    port: 5173,
  },
});
