import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

// The SPA and the API share one origin: in development Vite proxies /api, /sanctum and /up to Laravel.
const backend = process.env.AVANTA_BACKEND_URL ?? 'http://127.0.0.1:8000';

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    proxy: {
      '/api': backend,
      '/sanctum': backend,
      '/up': backend,
    },
  },
  build: {
    sourcemap: false,
    // Own folder for built files, so nginx can send /spa-assets/ to the SPA without clashing with the old app's
    // /css, /js and /images during the strangler phase (docs/adr/0003).
    assetsDir: 'spa-assets',
  },
});
