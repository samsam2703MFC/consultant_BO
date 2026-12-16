import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// Build output goes to ../public so the whole thing deploys under one document
// root (public/ = PWA, public/api/ = PHP). During dev, /api is proxied to the
// PHP built-in server.
export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: '../public',
    emptyOutDir: true,
  },
  server: {
    port: 5177,
    proxy: {
      '/api': { target: 'http://127.0.0.1:8087', changeOrigin: true },
    },
  },
})
