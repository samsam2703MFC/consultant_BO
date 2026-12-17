// Les images de la maquette « modèles Instagram du siège » (17/12/2026) : chaque modèle à sa taille réelle, la grille du
// profil, la partie Instagram de la carte du siège et la planche. Serveur local à la racine de marketing/app :
//   python3 -m http.server 8091   puis   node capturer.cjs
const { chromium } = require('playwright')
const path = require('path')
const URL0 = 'http://127.0.0.1:8091/docs/maquettes/siege-instagram-modeles/gabarits.html'
async function main() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1080, height: 1350 }, deviceScaleFactor: 1 })
  const prendre = async (q, nom, el) => {
    await p.goto(URL0 + (q ? '?diapo=' + q : ''), { waitUntil: 'networkidle' })
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300)
    await p.locator(el).first().screenshot({ path: path.join(__dirname, nom), type: nom.endsWith('.jpg') ? 'jpeg' : 'png', ...(nom.endsWith('.jpg') ? { quality: 90 } : {}) })
  }
  for (const [q, nom] of [['edito', 'ig-1-editorial.jpg'], ['carrousel-1', 'ig-2-carrousel-1.jpg'], ['carrousel-2', 'ig-2-carrousel-2.jpg'], ['carrousel-3', 'ig-2-carrousel-3.jpg'], ['annonce', 'ig-3-annonce.jpg']])
    await prendre(q, nom, '.diapo')
  await prendre('grille', 'grille-profil.png', '.grille')
  await p.setViewportSize({ width: 1140, height: 1400 })
  await prendre('carte', 'carte-instagram.png', '.carte')
  await p.setViewportSize({ width: 1300, height: 1100 })
  await prendre('', 'planche.png', '.planche')
  await b.close()
}
main().catch((e) => { console.error(e); process.exit(1) })
