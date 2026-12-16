import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import { fileURLToPath } from 'node:url'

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
    // Trois pages : le CRM (index.html), l'app d'ouverture du franchisé (app/index.html → public/app/)
    // l'application de formation (formation/index.html → public/formation/ : formateurs et candidats)
    // et la tablette du magasin (manuel/index.html → public/manuel/).
    rollupOptions: {
      input: {
        main: fileURLToPath(new URL('./index.html', import.meta.url)),
        app: fileURLToPath(new URL('./app/index.html', import.meta.url)),
        // La tablette du magasin : le Manuel opératoire (manuel/index.html → public/manuel/).
        manuel: fileURLToPath(new URL('./manuel/index.html', import.meta.url)),
        formation: fileURLToPath(new URL('./formation/index.html', import.meta.url)),
      },
    },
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
