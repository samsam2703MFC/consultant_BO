/* L'Atelier By — Suivi recrutement. Service worker minimal : rend l'app
   installable sur l'écran d'accueil, mais ne met RIEN en cache — chaque
   ouverture recharge les données en direct depuis la base. */
self.addEventListener('install', () => { self.skipWaiting() })
self.addEventListener('activate', (e) => { e.waitUntil(self.clients.claim()) })
