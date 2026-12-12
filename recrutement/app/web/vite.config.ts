import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// Build output goes to ../public so the whole thing can be deployed under one
// document root (public/ = SPA, public/api/ = PHP). During dev, /api is proxied
// to the PHP built-in server.
export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: '../public',
    emptyOutDir: true,
  },
  server: {
    port: 5173,
    proxy: {
      '/api': {
        target: process.env.API_TARGET || 'http://127.0.0.1:8899',
        changeOrigin: true,
      },
    },
  },
})
