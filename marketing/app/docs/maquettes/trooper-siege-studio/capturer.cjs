// Maquette « Trooper du siège par le studio » (17/12/2026, Sam : « le niveau visuel est 10 fois plus bas que celui du community
// manager du shop », « fais-le passer par le studio », « pour avoir une voie unique à développer »). Rien n'est codé.
//
// AVANT : le visuel que Trooper du siège publie aujourd'hui (rendu serveur, socVisModele) — capture de Sam en ligne
// (avant-en-ligne.png) et le même rendu, ici, pour la bûche chocolat de Halle (NL) et de Corbais (FR) (banc/serveur-*.jpg).
// APRÈS : les MÊMES réglages (socVisReglages : modèle « Produit du jour », produit, prix, langue de la Page) dessinés par le
// studio du siège (StudioVisuel, celui de « Moi-même »), par harness.html servi par `npx vite` dans marketing/app.
// Le produit est réel (TF Buddy, lu par le proxy) ; la photo est celle du webshop, et sa version détourée est faite ICI par un
// remplissage du fond uni (banc/buche-detouree.png) — en ligne, le détourage est celui du studio (remove.bg), comme chez le magasin.
//
//   php banc/reglages.php "<nom NL>" (COCKPIT_DB_NAME=…_test) puis node capturer.cjs
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname

;(async () => {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1200, height: 700 } })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  // La bibliothèque d'export du studio est servie par l'API Social (public/vendor), ici sur :8090.
  await p.route('**/marketing/social/vendor/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', ''))
    r.fulfill({ status: res.status, contentType: 'application/javascript', body: await res.text() })
  })
  p.on('console', (m) => { if (m.type() === 'error') console.log('console', m.text()) })
  await p.goto('http://127.0.0.1:5173/docs/maquettes/trooper-siege-studio/harness.html', { waitUntil: 'networkidle' })
  await p.waitForFunction(() => window.__pret === true, null, { timeout: 30000 })
  await p.waitForTimeout(1500)
  for (const id of ['4', '2', '4d', '2d']) {
    const d = await p.evaluate((id) => window.__studio[id].toImage({ jpeg: true, pixelRatio: 1, quality: 0.92 }), id)
    fs.writeFileSync(path.join(ICI, `studio-${id}.jpg`), Buffer.from(d.split(',')[1], 'base64'))
  }
  const i = (f) => 'data:image/' + (f.endsWith('png') ? 'png' : 'jpeg') + ';base64,' + fs.readFileSync(path.join(ICI, f)).toString('base64')
  const q = await b.newPage({ viewport: { width: 1600, height: 900 } })
  await q.setContent(`<style>body{font:14px system-ui;margin:24px;background:#f6f3ee;color:#2b2622}h1{font-size:20px;margin:0 0 6px}p{margin:0 0 18px;color:#6b625a}
    .l{display:grid;grid-template-columns:repeat(4,1fr);gap:18px;margin-bottom:22px}figure{margin:0}figcaption{font-weight:600;margin:0 0 6px}
    img{width:100%;border:1px solid #ddd6cc;border-radius:8px;display:block}.t{font-size:15px;font-weight:700;margin:14px 0 8px}</style>
    <h1>Trooper du siège : le visuel passe par le studio</h1><p>Mêmes réglages (modèle « Produit du jour », bûche chocolat, prix et langue de chaque Page) ; seul le moteur de rendu change.</p>
    <div class="t">Avant · rendu serveur (aujourd’hui en ligne)</div>
    <div class="l"><figure><figcaption>Halle · NL</figcaption><img src="${i('banc/serveur-4.jpg')}"></figure><figure><figcaption>Corbais · FR</figcaption><img src="${i('banc/serveur-2.jpg')}"></figure>
      <figure style="grid-column:span 2"><figcaption>La capture en ligne</figcaption><img src="${i('avant-en-ligne.png')}"></figure></div>
    <div class="t">Après · le studio du siège (celui de « Moi-même »)</div>
    <div class="l"><figure><figcaption>Halle · NL · photo du webshop</figcaption><img src="${i('studio-4.jpg')}"></figure><figure><figcaption>Corbais · FR · photo du webshop</figcaption><img src="${i('studio-2.jpg')}"></figure>
      <figure><figcaption>Halle · NL · photo détourée</figcaption><img src="${i('studio-4d.jpg')}"></figure><figure><figcaption>Corbais · FR · photo détourée</figcaption><img src="${i('studio-2d.jpg')}"></figure></div>`)
  await q.waitForTimeout(400)
  await q.screenshot({ path: path.join(ICI, 'planche.png'), fullPage: true })
  await b.close()
  console.log('ok')
})().catch((e) => { console.error(e); process.exit(1) })
