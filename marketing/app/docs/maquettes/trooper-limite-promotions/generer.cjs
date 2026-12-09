// Maquette « Trooper : 3 promotions au plus parmi ses 8 propositions » (05/12/2026). Site en ligne, Halle, lecture seule :
// aucun post n'est programmé (POST /franchise/posts bloqué), l'agent ne reçoit aucun message.
// Après : la réponse de GET /franchise/trooper est remplacée par le choix proposé, calculé par le code de Trooper sur les
// données réelles de Halle (gammes et caisse lues dans TF Buddy, promotions lues sur le site en ligne) : APRES=<fichier.json>,
// hors du dépôt (il contient les ventes de la boutique).
const { chromium } = require('playwright')
const fs = require('fs'); const path = require('path')
const ici = (f) => path.join(__dirname, f)
async function ouvrir(b, apres) {
  const p = await b.newPage({ viewport: { width: 1440, height: 1240 }, locale: 'fr-BE', timezoneId: 'Europe/Brussels', deviceScaleFactor: 2 })
  await p.route('**/franchise/posts**', (r) => (r.request().method() === 'GET' ? r.continue() : r.abort()))
  await p.route('**/franchise/assistant/**', (r) => (r.request().method() === 'GET' ? r.continue() : r.abort()))
  if (apres) await p.route(/\/franchise\/trooper\?/, (r) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(apres) }))
  await p.goto('http://185.180.206.46/marketing/franchise/', { waitUntil: 'networkidle', timeout: 60000 })
  await p.getByText('Créer un post', { exact: true }).first().click()
  await p.waitForFunction(() => /combien de posts/i.test(document.body.innerText), null, { timeout: 120000 })
  await p.getByRole('button', { name: 'Ses propositions', exact: true }).click()
  await p.waitForFunction(() => /quoi publier/i.test(document.body.innerText) && !document.body.innerText.includes('Lecture…'), null, { timeout: 180000 })
  await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(3000)
  return p
}
;(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'] })
  const a = await ouvrir(b, null)
  await a.screenshot({ path: ici('1-avant.png') })
  const p = await ouvrir(b, JSON.parse(fs.readFileSync(process.env.APRES, 'utf8')))
  // Le dépôt est public : les chiffres de la caisse de la boutique sont masqués (CAISSE=visible pour les voir).
  if (process.env.CAISSE !== 'visible') await p.evaluate(() => {
    for (const c of document.querySelectorAll('.ftr__prop')) {
      if (!/caisse/i.test(c.querySelector('.ftr__type')?.textContent || '')) continue
      c.style.position = 'relative'
      const m = document.createElement('div')
      m.textContent = 'Votre caisse : la carte du produit le plus vendu le mois dernier (chiffres masqués, le dépôt est public)'
      Object.assign(m.style, { position: 'absolute', inset: '0', background: '#EFE8DC', borderRadius: '8px', display: 'flex', alignItems: 'center',
        justifyContent: 'center', textAlign: 'center', padding: '18px', font: '500 13px system-ui', color: '#6B645A' })
      c.appendChild(m)
    }
  })
  await p.screenshot({ path: ici('2-apres.png') })
  const pl = await b.newPage({ viewport: { width: 2960, height: 1300 }, deviceScaleFactor: 1 })
  const img = (f) => 'data:image/png;base64,' + fs.readFileSync(ici(f)).toString('base64')
  await pl.setContent(`<body style="margin:0;background:#F5EFE4;font:600 26px system-ui;color:#1C1A17;display:flex;gap:40px;padding:30px">
    <div><div style="margin-bottom:14px">Avant · en ligne, 05/12/2026</div><img src="${img('1-avant.png')}" style="width:1440px;border:1px solid #e6e0d8"></div>
    <div><div style="margin-bottom:14px">Après · maquette : 3 promotions au plus</div><img src="${img('2-apres.png')}" style="width:1440px;border:1px solid #e6e0d8"></div></body>`)
  await pl.screenshot({ path: ici('planche.png'), fullPage: true })
  await b.close()
})()
