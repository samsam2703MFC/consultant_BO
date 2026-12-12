/* L'Atelier By — service worker (Web Push). Notification à l'arrivée d'un e-mail. */
self.addEventListener('install', (e) => { self.skipWaiting() })
self.addEventListener('activate', (e) => { e.waitUntil(self.clients.claim()) })

self.addEventListener('push', (event) => {
  let title = "L'Atelier By"
  let body = 'Nouvel e-mail reçu.'
  try { if (event.data) { const d = event.data.json(); if (d.title) title = d.title; if (d.body) body = d.body } } catch (_) { /* payload vide */ }
  event.waitUntil(self.registration.showNotification(title, {
    body, icon: 'img/logo.png', badge: 'img/logo.png', tag: 'crm-mail', renotify: true,
  }))
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((cs) => {
    for (const c of cs) { if ('focus' in c) return c.focus() }
    if (self.clients.openWindow) return self.clients.openWindow('./')
  }))
})
