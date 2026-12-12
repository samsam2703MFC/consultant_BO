import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import { fileURLToPath } from 'node:url'

// Deux entrées : l'application du franchisé (app/) et celle des formateurs (formation/).
// Sorties dans dist/ ; construire.sh les range dans formation/public/suivi-franchise/.
// Pas d'horodatage : le construit doit être reproductible (verifier.sh).
export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: 'dist',
    assetsDir: 'apps-assets',
    emptyOutDir: true,
    rollupOptions: {
      input: {
        app: fileURLToPath(new URL('./app/index.html', import.meta.url)),
        formation: fileURLToPath(new URL('./formation/index.html', import.meta.url)),
      },
    },
  },
})
