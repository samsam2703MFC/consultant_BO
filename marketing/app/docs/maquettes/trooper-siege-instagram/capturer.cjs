// Maquette « Instagram dans les posts du siège » (17/12/2026, Sam : « ajouter Instagram aux posts du siège »). Rien n'est codé.
//
// L'AVANT est l'écran codé et en ligne (Marketing › Créer un post, Trooper du siège), servi en local par l'API Social
// réelle et le banc ../trooper-siege-tous-magasins/banc/router.php (Troop simulé, base *_test seulement), `npx vite`
// dans marketing/app et l'API du Marketing sur :8000. L'APRÈS est le même écran, où seuls les ajouts proposés sont posés
// dans la page : « Sur quels réseaux ? », « Facebook + Instagram » sur chaque carte, la ligne des réseaux du magasin vu,
// le compte des publications. Les comptes Instagram (Halle, Corbais oui ; Sombreffe non) sont des exemples.
//
//   node capturer.cjs code → 5-code-trooper.png, 6-code-propositions.png, planche-code.png : l'écran CODÉ (même banc, qui relie
//   un compte Instagram à Halle et à Corbais).
//   node capturer.cjs   → 1-avant-trooper.png, 2-avant-propositions.png, 3-apres-trooper.png, 4-apres-propositions.png, planche.png
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const PAGE = 'http://127.0.0.1:5173/?ecran=social-post'
const IG = { Halle: true, Corbais: true, Sombreffe: false }

async function questions(p) {
  await p.goto(PAGE, { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '3', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 3; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await p.fill('.fpub__bloc input.fpub__champ', 'Les viennoiseries du week-end')
  await p.waitForTimeout(300)
}
async function propositions(p) {
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__cartes')
  await p.locator('.fcm__carte').nth(1).getByRole('button', { name: /Corbais/ }).click()
  await p.locator('.fcm__carte').nth(2).getByRole('button', { name: /Sombreffe/ }).click()
  await p.waitForFunction(() => document.querySelectorAll('img.tsg__visuel').length >= 3 && !document.querySelector('.tsg__visuel.is-attente'), null, { timeout: 30000 })
  await p.waitForTimeout(400)
}

async function main() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() })
  })
  // Avant
  await questions(p)
  await p.screenshot({ path: path.join(ICI, '1-avant-trooper.png') })
  await propositions(p)
  await p.screenshot({ path: path.join(ICI, '2-avant-propositions.png'), fullPage: true })
  // Après
  await questions(p)
  await p.evaluate(() => {
    const mag = [...document.querySelectorAll('.fpub__bloc')].find((s) => s.textContent.includes('Pour quels magasins'))
    const s = document.createElement('section')
    s.className = 'card fpub__bloc maquette-reseaux'
    s.innerHTML = '<span class="fpub__etiquette">Sur quels réseaux ?</span><div class="fpub__puces">'
      + '<button type="button" class="fpub__puce is-on">Facebook</button><button type="button" class="fpub__puce is-on">Instagram</button></div>'
      + '<span class="muted fpub__petit">Instagram part sur le compte de chaque magasin. Sombreffe n’en a pas : Facebook seulement.</span>'
    mag.after(s)
  })
  await p.waitForTimeout(300)
  await p.screenshot({ path: path.join(ICI, '3-apres-trooper.png') })
  await p.evaluate(() => document.querySelector('.maquette-reseaux')?.remove())
  await propositions(p)
  await p.evaluate((IG) => {
    document.querySelectorAll('.fcm__carte').forEach((c) => {
      c.querySelectorAll('.fpub__petit').forEach((x) => { if (/· Facebook$/.test(x.textContent)) x.textContent = x.textContent.replace('· Facebook', '· Facebook + Instagram') })
      const vu = c.querySelector('.tsg__magasin.is-on')?.textContent.replace(/\s*·.*$/, '').trim()
      const t = c.querySelector('.fcm__texte')
      if (!vu || !t) return
      const l = document.createElement('span')
      l.className = 'muted fpub__petit'
      l.textContent = IG[vu] ? `${vu} : Facebook et Instagram` : `${vu} : Facebook seulement, pas de compte Instagram relié`
      t.after(l)
    })
    const go = [...document.querySelectorAll('button')].find((x) => /^Programmer les/.test(x.textContent))
    if (go) go.textContent = 'Programmer les 3 posts · 15 publications'
  }, IG)
  await p.waitForTimeout(300)
  await p.screenshot({ path: path.join(ICI, '4-apres-propositions.png'), fullPage: true })
  // Planche
  const q = await b.newPage({ viewport: { width: 1800, height: 900 } })
  const i = (f) => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f)).toString('base64')
  await q.setContent(`<style>body{font:14px system-ui;margin:24px;background:#f6f3ee;color:#2b2622}h1{font-size:20px}.l{display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px}
    figure{margin:0}figcaption{font-weight:600;margin:10px 0 6px}img{width:100%;border:1px solid #ddd6cc;border-radius:8px}</style>
    <h1>Créer un post du siège · Instagram en plus de Facebook</h1>
    <div class="l"><figure><figcaption>Avant · Trooper</figcaption><img src="${i('1-avant-trooper.png')}"></figure><figure><figcaption>Après · « Sur quels réseaux ? »</figcaption><img src="${i('3-apres-trooper.png')}"></figure></div>
    <div class="l"><figure><figcaption>Avant · Facebook seulement, 9 publications</figcaption><img src="${i('2-avant-propositions.png')}"></figure><figure><figcaption>Après · Facebook + Instagram, 15 publications</figcaption><img src="${i('4-apres-propositions.png')}"></figure></div>`)
  await q.waitForTimeout(400)
  await q.screenshot({ path: path.join(ICI, 'planche.png'), fullPage: true })
  await b.close()
  console.log('ok')
}
async function code() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() })
  })
  await questions(p)
  await p.screenshot({ path: path.join(ICI, '5-code-trooper.png') })
  await propositions(p)
  await p.screenshot({ path: path.join(ICI, '6-code-propositions.png'), fullPage: true })
  const q = await b.newPage({ viewport: { width: 1800, height: 900 } })
  const i = (f) => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f)).toString('base64')
  await q.setContent(`<style>body{font:14px system-ui;margin:24px;background:#f6f3ee;color:#2b2622}h1{font-size:20px}.l{display:grid;grid-template-columns:1fr 1fr;gap:24px}
    figure{margin:0}figcaption{font-weight:600;margin:10px 0 6px}img{width:100%;border:1px solid #ddd6cc;border-radius:8px}</style>
    <h1>Codé · Créer un post du siège · Facebook + Instagram</h1>
    <div class="l"><figure><figcaption>Trooper · « Sur quels réseaux ? »</figcaption><img src="${i('5-code-trooper.png')}"></figure><figure><figcaption>Ses propositions · les réseaux de chaque magasin</figcaption><img src="${i('6-code-propositions.png')}"></figure></div>`)
  await q.waitForTimeout(400)
  await q.screenshot({ path: path.join(ICI, 'planche-code.png'), fullPage: true })
  await b.close()
  console.log('code ok')
}

;(process.argv[2] === 'code' ? code() : main()).catch((e) => { console.error(e); process.exit(1) })
