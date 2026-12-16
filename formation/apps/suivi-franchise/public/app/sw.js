/* L'Atelier By — app d'ouverture du franchisé : service worker (rappels J-7 / J-1 / matin).
   Le push arrive sans contenu : on lit les textes du jour chez le CRM (cookie de la session
   posé à la connexion par PIN), dans la langue du franchisé. */
self.addEventListener('install', () => { self.skipWaiting() })
self.addEventListener('activate', (e) => { e.waitUntil(self.clients.claim()) })

self.addEventListener('push', (event) => {
  event.waitUntil((async () => {
    let titre = 'Mon ouverture'
    let corps = ''
    try {
      const r = await fetch('../api/app/notif', { credentials: 'include', cache: 'no-store' })
      if (r.ok) { const d = await r.json(); if (d.titre) titre = d.titre; corps = (d.textes || []).join('\n') }
    } catch (_) { /* hors ligne : notification générique */ }
    await self.registration.showNotification(titre, {
      body: corps || "L'Atelier By", icon: '../img/icone-192.png', badge: '../img/icone-192.png', tag: 'ouverture', renotify: true,
    })
  })())
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((cs) => {
    for (const c of cs) { if ('focus' in c) return c.focus() }
    if (self.clients.openWindow) return self.clients.openWindow('./')
  }))
})
