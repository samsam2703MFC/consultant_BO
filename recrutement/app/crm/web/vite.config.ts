import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// Build output goes to ../public so the whole thing can be deployed under one
// document root (public/ = SPA, public/api/ = PHP). During dev, /api is proxied
// to the PHP built-in server.
export default defineConfig({
  plugins: [react()],
  base: './',
  // Horodatage de la compilation, affiché en bas des Paramètres. Sans lui, un
  // navigateur qui garde l'ancien fichier en cache est indiscernable d'un
  // déploiement qui n'a pas eu lieu — et on cherche la panne au mauvais endroit.
  define: { __BUILD_AT__: JSON.stringify(new Date().toISOString()) },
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
