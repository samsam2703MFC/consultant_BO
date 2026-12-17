// L'écran CODÉ (17/12/2026) : Trooper du siège dont les visuels passent par le studio. Banc local, PAS du module : l'API
// Social réelle sur :8090 avec le banc ../trooper-siege-tous-magasins/banc/router.php (Troop simulé, base *_test
// seulement ; la bûche du webshop en premier produit), `npx vite` dans marketing/app. La photo détourée est servie par
// ce banc (pas de clé remove.bg en local), AVEC ses marges transparentes, pour vérifier que l'écran la rogne.
//
//   node capturer-code.cjs <photo-détourée-avec-marges.png>
//   → 7-code-propositions.png, 8-code-programme.png, export-*.jpg (les images envoyées à « Programmer »), planche-code.png
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const PAGE = 'http://127.0.0.1:5173/?ecran=social-post'
const DETOUREE = process.argv[2]

async function main() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  const envois = []
  // Les fichiers servis par l'API Social (bibliothèque d'export, illustrations du catalogue) : le dossier public de :8090.
  await p.route(/\/marketing\/social\/(vendor|img)\//, async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', ''))
    r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'text/javascript', body: Buffer.from(await res.arrayBuffer()) })
  })
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    if (u.pathname.endsWith('/media/webshop/detouree')) {
      if (!DETOUREE) return r.fulfill({ status: 409, contentType: 'application/json', body: '{"error":"détourage non configuré"}' })
      return r.fulfill({ status: 200, contentType: 'image/png', body: fs.readFileSync(DETOUREE) })
    }
    if (u.pathname.endsWith('/siege/assistant/posts')) envois.push(JSON.parse(r.request().postData() || '{}'))
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) })
  })

  await p.goto(PAGE, { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '2', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 2; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await p.fill('.fpub__bloc input.fpub__champ', 'La bûche de Noël')
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__cartes')
  await p.locator('.fcm__carte').nth(1).getByRole('button', { name: /Corbais/ }).click()
  await p.waitForFunction(() => document.querySelectorAll('.tsg__studio').length >= 2 && !document.querySelector('.tsg__visuel.is-attente'), null, { timeout: 60000 })
  await p.waitForTimeout(1200)
  await p.screenshot({ path: path.join(ICI, '7-code-propositions.png'), fullPage: true })

  await p.getByRole('button', { name: /^Programmer/ }).click()
  await p.waitForFunction(() => !document.querySelector('.btn.is-busy'), null, { timeout: 120000 })
  await p.waitForTimeout(600)
  await p.screenshot({ path: path.join(ICI, '8-code-programme.png'), fullPage: true })
  const exportes = []
  for (const e of envois) {
    for (const pr of e.propositions || []) {
      for (const v of pr.visuels || []) {
        const f = `export-${pr.jour}-${v.magasins.join('-')}.jpg`
        fs.writeFileSync(path.join(ICI, f), Buffer.from(String(v.image).split(',')[1] || '', 'base64'))
        exportes.push([f, `${pr.jour} · magasins ${v.magasins.join(', ')}`])
      }
    }
  }
  console.log('envoyés :', exportes.map((x) => x[1]).join(' | '))

  const q = await b.newPage({ viewport: { width: 1800, height: 900 } })
  const i = (f) => `data:image/${f.endsWith('.png') ? 'png' : 'jpeg'};base64,` + fs.readFileSync(path.join(ICI, f)).toString('base64')
  await q.setContent(`<style>body{font:14px system-ui;margin:24px;background:#f6f3ee;color:#2b2622}h1{font-size:20px}h2{font-size:16px;margin:22px 0 8px}
    .l{display:grid;grid-template-columns:1fr 1fr;gap:24px}.e{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}
    figure{margin:0}figcaption{font-weight:600;margin:10px 0 6px}img{width:100%;border:1px solid #ddd6cc;border-radius:8px}</style>
    <h1>Codé · Trooper du siège · le visuel passe par le studio</h1>
    <div class="l"><figure><figcaption>Ses propositions · Halle en NL, Corbais en FR</figcaption><img src="${i('7-code-propositions.png')}"></figure>
    <figure><figcaption>Programmé</figcaption><img src="${i('8-code-programme.png')}"></figure></div>
    <h2>Les images envoyées à « Programmer » (une par groupe de magasins : langue et prix)</h2>
    <div class="e">${exportes.map(([f, t]) => `<figure><figcaption>${t}</figcaption><img src="${i(f)}"></figure>`).join('')}</div>`)
  await q.waitForTimeout(400)
  await q.screenshot({ path: path.join(ICI, 'planche-code.png'), fullPage: true })
  await b.close()
  console.log('code ok')
}

main().catch((e) => { console.error(e); process.exit(1) })
