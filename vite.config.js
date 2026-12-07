import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

export default defineConfig({
  server: {
    host: '127.0.0.1',
    strictPort: true,
    proxy: {
      '/api.php': {
        target: 'http://localhost',
        changeOrigin: true,
        rewrite: path => `/ServiceStore${path}`,
        cookiePathRewrite: '/'
      }
    },
    cors: {
      origin: ['http://localhost', 'http://127.0.0.1']
    }
  },
  build: {
    outDir: 'assets/dist',
    emptyOutDir: true,
    manifest: true,
    modulePreload: {
      polyfill: false
    },
    rollupOptions: {
      input: fileURLToPath(new URL('./assets/js/app.js', import.meta.url))
    }
  }
});
