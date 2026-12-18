// Maquette « un post par ligne, le français et le néerlandais côte à côte » (18/12/2026, Sam devant Créer un post ›
// Trooper : « je préfère avoir les vignettes latérales, un post par ligne, avec le texte en français (pour tous les
// magasins en français) et le texte en néerlandais pour tous les magasins néerlandais, avec une visualisation du post en
// français et une visualisation en néerlandais »). Rien n'est codé.
//
// L'AVANT est l'écran en ligne servi en local (comme ../carte-post-textes-animation/capturer.cjs : base marketing_test,
// API Social réelle derrière ../trooper-siege-tous-magasins/banc/router.php sur :8090, API du Marketing sur :8000,
// `npx vite --port 5173`). L'APRÈS réordonne ces mêmes cartes en lignes : les visuels FR et NL sont ceux du vrai moteur
// (POST /siege/assistant/apercu, un magasin de chaque langue), les textes ceux de chaque langue, les réglages sont les
// vrais éléments de la carte déplacés.
//
//   node capturer.cjs avant | apres | tout
const { chromium } = require('playwright')
const path = require('path')
const ICI = __dirname
const MODE = process.argv[2] || 'tout'

async function ouvrir(b) {
  const p = await b.newPage({ viewport: { width: 1440, height: 2400 }, deviceScaleFactor: 2, locale: 'fr-BE' })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    if (u.pathname.endsWith('/siege/assistant/apercu') && r.request().postData()) {
      const pr = JSON.parse(r.request().postData()).proposition
      global.PROPS = { ...(global.PROPS || {}), [pr.jour]: pr }
    }
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) })
  })
  await p.goto('http://127.0.0.1:5173/?ecran=social-post', { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '3', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 3; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__cartes')
  await p.waitForFunction(() => document.querySelectorAll('.tsg__visuel img').length >= 3 && !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente'), null, { timeout: 90000 })
  await p.waitForTimeout(500)
  return p
}

async function cadre(p, fichier) {
  const haut = await p.locator('.tsg__cartes').evaluate((e) => e.getBoundingClientRect().top + window.scrollY)
  const bas = await p.locator('.tsg__cartes').evaluate((e) => e.getBoundingClientRect().bottom + window.scrollY)
  const g = await p.locator('.tsg__cartes').evaluate((e) => { const r = e.getBoundingClientRect(); return [r.left, r.width] })
  await p.setViewportSize({ width: 1440, height: Math.ceil(bas) + 40 })
  await p.screenshot({ path: path.join(ICI, fichier), clip: { x: Math.max(0, g[0] - 16), y: Math.max(0, haut - 16), width: g[1] + 32, height: bas - haut + 32 } })
}

;(async () => {
  const b = await chromium.launch()
  if (MODE === 'avant' || MODE === 'tout') {
    const p = await ouvrir(b)
    await cadre(p, 'avant.png')
    console.log(await p.locator('.tsg__carte').first().evaluate((c) => [...c.children].map((x) => x.className + ' | ' + (x.textContent || '').slice(0, 40)).join('\n')))
    await p.close()
  }
  if (MODE === 'apres' || MODE === 'tout') {
    const p = await ouvrir(b)
    await require('./apres.cjs')(p)
    await cadre(p, 'apres.png')
    await p.close()
  }
  await b.close()
})().catch((e) => { console.error(e); process.exit(1) })
