/* L'Atelier By — application de formation : service worker minimal (installation sur l'écran
   d'accueil). Rien n'est mis en cache : les validations doivent toujours partir au serveur. */
self.addEventListener('install', () => { self.skipWaiting() })
self.addEventListener('activate', (e) => { e.waitUntil(self.clients.claim()) })
self.addEventListener('fetch', () => { /* réseau seulement */ })
