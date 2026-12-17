// L'écran CODÉ de la maquette « posts Instagram du siège » (17/12/2026, Sam : « Coder la maquette ») : Marketing ›
// Créer un post › Trooper, Instagram allumé ; chaque carte montre le post Instagram du magasin regardé (son modèle, ses
// images, son texte et ses règles). Servi en local : l'API Social réelle derrière le banc
// ../trooper-siege-tous-magasins/banc/router.php (Troop simulé, base *_test seulement) sur :8090, l'API du Marketing sur
// :8000, `npx vite --port 5173` dans marketing/app. Rien n'est programmé.
//
//   node capturer-code.cjs → code-1-carte.png (Halle, NL), code-2-carrousel.png, code-3-texte.png (lien + hashtags)
const { chromium } = require('playwright')
const path = require('path')
const ICI = __dirname
const PAGE = 'http://127.0.0.1:5173/?ecran=social-post'

async function main() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 3200 }, deviceScaleFactor: 2, locale: 'fr-BE' })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() })
  })
  const pret = async () => {
    await p.waitForFunction(() => document.querySelectorAll('.tsg__visuel img').length >= 2 && !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente')
      && document.querySelectorAll('.tsg__ig').length >= 2, null, { timeout: 90000 })
    await p.waitForTimeout(400)
  }
  await p.goto(PAGE, { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '2', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 2; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__cartes')
  await pret()
  const carte = p.locator('.tsg__carte').first()
  await carte.screenshot({ path: path.join(ICI, 'code-1-carte.png') })

  // Le carrousel : les images dans l'ordre, le texte qui le dit.
  await carte.locator('.tsg__ig-modeles button', { hasText: 'Carrousel' }).click()
  await p.waitForFunction(() => document.querySelectorAll('.tsg__carte')[0]?.querySelectorAll('.tsg__ig-images img').length >= 3, null, { timeout: 90000 })
  await p.waitForTimeout(400)
  await carte.locator('.tsg__ig').screenshot({ path: path.join(ICI, 'code-2-carrousel.png') })

  // Un texte retouché avec un lien et six hashtags : les règles le disent (la programmation le refusera).
  const zone = carte.locator('.tsg__ig textarea')
  await zone.fill('Notre croissant du matin, tout chaud.\nCommandez sur https://latelierby.be\n\n#a #b #c #d #e #f')
  await zone.blur()
  await p.waitForFunction(() => document.querySelector('.tsg__carte .tsg__ig-regles li.is-ko'), null, { timeout: 60000 })
  await p.waitForTimeout(300)
  await carte.locator('.tsg__ig').screenshot({ path: path.join(ICI, 'code-3-texte.png') })
  await b.close()
}
main().catch((e) => { console.error(e); process.exit(1) })
