import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// The PHP server serves the built SPA from server/public/app/ and injects
// <base href="{install path}/"> so assets resolve under any sub-directory.
export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: '../server/public/app',
    emptyOutDir: true,
    chunkSizeWarningLimit: 1500,
  },
  server: {
    port: 5173,
    headers: {
      'Cross-Origin-Opener-Policy': 'same-origin',
      'Cross-Origin-Embedder-Policy': 'credentialless',
    },
    proxy: {
      '/api': 'http://127.0.0.1:8080',
      '/auth': 'http://127.0.0.1:8080',
      '/media': 'http://127.0.0.1:8080',
      '/github': 'http://127.0.0.1:8080',
    },
  },
  test: {
    environment: 'node',
  },
});
