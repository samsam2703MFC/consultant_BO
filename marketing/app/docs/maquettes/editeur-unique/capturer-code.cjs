// L'écran CODÉ de la maquette « éditeur unique » (17/12/2026, Sam : « Coder la maquette ») : Marketing › Créer un post ›
// Trooper, la carte du dashboard du magasin. Servi en local : l'API Social réelle derrière le banc
// ../trooper-siege-tous-magasins/banc/router.php (Troop simulé, base *_test seulement) sur :8090, l'API du Marketing sur
// :8000, `npx vite --port 5173` dans marketing/app. Rien n'est programmé.
//
//   node capturer-code.cjs → code-1-cartes.png, code-2-carte.png, code-3-promo.png, code-4-plusieurs.png,
//                            code-5-selection.png (Halle, NL), code-6-corbais.png
const { chromium } = require('playwright')
const path = require('path')
const ICI = __dirname
const PAGE = 'http://127.0.0.1:5173/?ecran=social-post'

async function main() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 1100 }, deviceScaleFactor: 2, locale: 'fr-BE' })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() })
  })
  const pret = async () => {
    await p.waitForFunction(() => document.querySelectorAll('.tsg__visuel img').length >= 3 && !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente'), null, { timeout: 60000 })
    await p.waitForTimeout(400)
  }
  await p.goto(PAGE, { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '3', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 3; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__cartes')
  await pret()
  await p.screenshot({ path: path.join(ICI, 'code-1-cartes.png'), fullPage: true })

  const carte = p.locator('.tsg__carte').first()
  await carte.screenshot({ path: path.join(ICI, 'code-2-carte.png') })

  // Promo ▾ (les promotions et les menus de TF Buddy pour ce produit), s'il y en a.
  const promo = carte.locator('.tsg__promo')
  if ((await promo.count()) && (await promo.isEnabled())) {
    await promo.click()
    await p.waitForTimeout(200)
    await carte.screenshot({ path: path.join(ICI, 'code-3-promo.png') })
    await promo.click()
  } else console.log('Promo : aucune promotion ni menu lus pour ce produit')

  // « Plusieurs d'une catégorie » : la Viennoiserie, deux produits.
  const c2 = p.locator('.tsg__carte').nth(1)
  await c2.getByRole('button', { name: /^Plusieurs/ }).click()
  await c2.locator('.tsg__choix select').waitFor()
  await c2.locator('.tsg__choix select').selectOption('Viennoiserie')
  for (const nom of ['Brioche', 'Croissant au beurre']) {
    const x = c2.locator('.tsg__puces button', { hasText: nom })
    if (!(await x.getAttribute('class'))?.includes('is-on')) await x.click()
  }
  await c2.screenshot({ path: path.join(ICI, 'code-4-plusieurs.png') })
  await c2.getByRole('button', { name: /^Garder ces/ }).click()
  await pret()
  await c2.screenshot({ path: path.join(ICI, 'code-5-selection.png') })

  // Corbais : le même post, en français et à son prix (Halle, le premier, est en néerlandais).
  await c2.locator('.tsg__magasin', { hasText: 'Corbais' }).click()
  await pret()
  await c2.screenshot({ path: path.join(ICI, 'code-6-corbais.png') })
  await b.close()
}
main().catch((e) => { console.error(e); process.exit(1) })
