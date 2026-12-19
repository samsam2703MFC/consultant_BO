// L'heure en 24 h (18/12/2026, Sam : « mettre le date picker en format 24:00 »). Capture la tête des cartes de Créer un
// post › Trooper (siège) sur un navigateur réglé en anglais, là où le champ natif affichait « 11:00 AM ».
// Même banc que ../posts-en-lignes-fr-nl/capturer.cjs.   node capturer.cjs avant|apres
const { chromium } = require('playwright')
const path = require('path')
const F = process.argv[2] || 'apres'
;(async () => {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 2400 }, deviceScaleFactor: 2, locale: 'en-US' })
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) })
  })
  await p.goto('http://127.0.0.1:5173/?ecran=social-post', { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '3', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 3; k++) await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__carte .fcm__carte-tete')
  await p.waitForTimeout(800)
  const r = await p.locator('.tsg__cartes').boundingBox()
  const t = await p.locator('.tsg__carte .fcm__carte-tete').first().boundingBox()
  await p.screenshot({ path: path.join(__dirname, F + '.png'), clip: { x: r.x - 8, y: t.y - 12, width: r.width + 16, height: t.height + 24 } })
  if (F === 'apres') console.log(await p.locator('select.tsg__heure').first().evaluate((s) => [...s.options].map((o) => o.value).join(' ')))
  await b.close()
})().catch((e) => { console.error(e); process.exit(1) })
