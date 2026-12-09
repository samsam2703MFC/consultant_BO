// Maquette « Créer un post commence toujours par l'agent Trooper » (04/12/2026). Site en ligne, lecture seule :
// aucun post n'est programmé (POST /franchise/posts bloqué), l'agent ne reçoit aucun message.
const { chromium } = require('playwright')
const path = require('path')
const ici = (f) => path.join(__dirname, f)
async function ouvrir(b) {
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, locale: 'fr-BE', timezoneId: 'Europe/Brussels', deviceScaleFactor: 2 })
  await p.route('**/franchise/posts**', (r) => (r.request().method() === 'GET' ? r.continue() : r.abort()))
  await p.route('**/franchise/assistant/**', (r) => (r.request().method() === 'GET' ? r.continue() : r.abort()))
  await p.goto('http://185.180.206.46/marketing/franchise/', { waitUntil: 'networkidle', timeout: 60000 })
  await p.getByText('Créer un post', { exact: true }).first().click()
  await p.waitForFunction(() => !document.body.innerText.includes('Lecture…'), null, { timeout: 180000 })
  await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(2500)
  return p
}
;(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'] })
  // Avant : « Créer un post » s'ouvre sur « Avec Trooper » (ses propositions) ; le chat est dans « Planifier la semaine ».
  const a = await ouvrir(b)
  await a.screenshot({ path: ici('1-avant.png') })
  // Après : il s'ouvre sur l'agent Trooper (le chat : combien de posts, quels jours) ; ses propositions viennent ensuite.
  const p = await ouvrir(b)
  await p.getByRole('button', { name: 'Planifier la semaine', exact: true }).first().click()
  await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(4000)
  await p.evaluate(() => {
    const seg = document.querySelector('.seg')
    const [tr, sem, moi] = [...seg.querySelectorAll('button')]
    sem.textContent = 'Trooper'
    tr.textContent = 'Ses propositions'
    seg.insertBefore(sem, tr)
    for (const x of [sem, tr, moi]) x.classList.toggle('is-on', x === sem)
    const qui = document.querySelector('.fcm__qui'); if (qui) qui.textContent = 'Trooper · community manager'
  })
  await p.waitForTimeout(400)
  await p.screenshot({ path: ici('2-apres.png') })
  // La planche : avant / après côte à côte.
  const pl = await b.newPage({ viewport: { width: 2960, height: 1100 }, deviceScaleFactor: 1 })
  const img = (f) => 'data:image/png;base64,' + require('fs').readFileSync(ici(f)).toString('base64')
  await pl.setContent(`<body style="margin:0;background:#F5EFE4;font:600 26px system-ui;color:#1C1A17;display:flex;gap:40px;padding:30px">
    <div><div style="margin-bottom:14px">Avant · en ligne, 04/12/2026</div><img src="${img('1-avant.png')}" style="width:1440px;border:1px solid #e6e0d8"></div>
    <div><div style="margin-bottom:14px">Après · maquette</div><img src="${img('2-apres.png')}" style="width:1440px;border:1px solid #e6e0d8"></div></body>`)
  await pl.screenshot({ path: ici('planche.png'), fullPage: true })
  await b.close()
})()
