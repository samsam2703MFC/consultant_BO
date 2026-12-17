// Maquette « magasin sans Instagram » (17/12/2026, Sam : « retire Instagram des autres modules du magasin »). L'espace
// boutique de Halle tel qu'il est (« avant »), puis le même écran où seuls les retraits proposés sont faits dans la page
// (« après »). Servi en local : l'API Social réelle derrière ./banc/router.php (base *_test seulement, Halle avec sa Page
// et un compte Instagram marqués reliés) sur :8090, `npx vite --port 5173` dans marketing/app. Rien n'est programmé.
//
//   node capturer.cjs → 1-menu-*.png, 2-calendrier-*.png, 3-moi-meme-*.png, 4-propositions-*.png, 5-messages-avant.png,
//                       6-grille-avant.png
const { chromium } = require('playwright')
const path = require('path')
const ICI = __dirname
const BASE = 'http://127.0.0.1:5173/franchise/'

// Les retraits de l'« après », posés dans la page : rien d'autre ne change.
function retirer({ cacher = [], remplacer = [] }) {
  const tous = [...document.querySelectorAll('body *')]
  for (const t of cacher) {
    const el = tous.filter((e) => e.innerText?.trim() === t && e.offsetParent).sort((a, b) => a.innerText.length - b.innerText.length || b.querySelectorAll('*').length - a.querySelectorAll('*').length)
    // l'élément cliquable ou la ligne qui le porte
    for (const e of el.slice(0, 1)) (e.closest('button, a, li, label') || e).style.display = 'none'
  }
  for (const i of document.querySelectorAll('input[placeholder*="instagram" i], textarea[placeholder*="instagram" i]')) i.placeholder = 'https://www.facebook.com/…'
  const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
  for (let n = w.nextNode(); n; n = w.nextNode()) for (const [a, b] of remplacer) if (n.nodeValue.includes(a)) n.nodeValue = n.nodeValue.split(a).join(b)
}

async function main() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() })
  })
  await p.route(/127\.0\.0\.1:5173\/franchise\/(calendrier|publier|messages|instagram)/, async (r) => {
    const res = await fetch('http://127.0.0.1:5173/franchise/index.html')
    r.fulfill({ status: 200, contentType: 'text/html', body: await res.text() })
  })
  const aller = async (pg) => { await p.goto(BASE + pg + (pg.includes('?') ? '&' : '?') + 'shop=4', { waitUntil: 'networkidle' }); await p.waitForTimeout(1200) }
  const shot = async (nom, opts = {}) => {
    if (nom.includes('apres')) {
      const reste = (await p.evaluate(() => document.body.innerText + '\n' + [...document.querySelectorAll('[placeholder]')].map((e) => e.placeholder).join('\n'))).split('\n').filter((l) => /instagram/i.test(l))
      if (reste.length) console.log(nom, 'garde :', reste)
    }
    return p.screenshot({ path: path.join(ICI, nom), fullPage: true, ...opts })
  }
  const menu = ['Messages privés', 'Grille Instagram']

  // 1 et 2 : le menu et le calendrier
  await aller('calendrier')
  await p.locator('.esp-rail').screenshot({ path: path.join(ICI, '1-menu-avant.png') })
  await shot('2-calendrier-avant.png')
  await p.evaluate(retirer, { cacher: [...menu, 'Instagram (lu chez Meta)'], remplacer: [[' · Facebook et Instagram', ' · Facebook'], ['Facebook et Instagram', 'Facebook'], [' (et de l’Instagram)', '']] })
  await p.locator('.esp-rail').screenshot({ path: path.join(ICI, '1-menu-apres.png') })
  await shot('2-calendrier-apres.png')

  // 3 : Créer un post › Moi-même, étape 5 (où et quand), aperçu à droite
  await aller('publier')
  await p.getByRole('button', { name: 'Moi-même', exact: true }).click()
  await p.waitForTimeout(600)
  for (let k = 0; k < 4; k++) { await p.getByRole('button', { name: /^Suivant/ }).first().click(); await p.waitForTimeout(500) }
  await shot('3-moi-meme-avant.png')
  await p.evaluate(retirer, { cacher: [...menu, 'Instagram'], remplacer: [[' et d’Instagram', '']] })
  await p.evaluate(retirer, { cacher: ['Instagram'] })
  await shot('3-moi-meme-apres.png')

  // 4 : Créer un post › Ses propositions
  await aller('publier')
  await p.getByRole('button', { name: 'Ses propositions', exact: true }).click()
  await p.waitForTimeout(2500)
  await shot('4-propositions-avant.png')
  await p.evaluate(retirer, { cacher: menu, remplacer: [['Partager un lien Instagram ou Facebook', 'Partager un lien Facebook'], ['PARTAGER UN LIEN INSTAGRAM OU FACEBOOK', 'PARTAGER UN LIEN FACEBOOK']] })
  await shot('4-propositions-apres.png')

  // 5 et 6 : les deux pages qui partent entières
  await aller('messages')
  await shot('5-messages-avant.png')
  await aller('instagram')
  await shot('6-grille-avant.png')
  await b.close()
}
main().catch((e) => { console.error(e); process.exit(1) })
