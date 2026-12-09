// Exporte les diapositives de gabarits.html en JPEG 1080 × 1350 (Instagram 4:5) et la planche d'aperçu.
// Usage, à la racine du dépôt :  node docs/design-system/carrousel-bilan/exporter.mjs
// Sert le dépôt sur un port local le temps de l'export (les masques CSS des illustrations refusent file://).
import { createServer } from 'node:http'
import { readFile, mkdir } from 'node:fs/promises'
import { extname, join, normalize, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'
import { createRequire } from 'node:module'

const require = createRequire(import.meta.url)
const { chromium } = require('playwright')

const ici = dirname(fileURLToPath(import.meta.url))
const racine = normalize(join(ici, '../../..'))
const types = { '.html': 'text/html; charset=utf-8', '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp', '.otf': 'font/otf', '.ttf': 'font/ttf', '.js': 'text/javascript' }

const serveur = createServer(async (req, res) => {
  const chemin = normalize(join(racine, decodeURIComponent(new URL(req.url, 'http://x').pathname)))
  if (!chemin.startsWith(racine)) return res.writeHead(403).end()
  try {
    res.writeHead(200, { 'content-type': types[extname(chemin)] || 'application/octet-stream' }).end(await readFile(chemin))
  } catch {
    res.writeHead(404).end()
  }
})
await new Promise((ok) => serveur.listen(0, '127.0.0.1', ok))
const base = `http://127.0.0.1:${serveur.address().port}/docs/design-system/carrousel-bilan/gabarits.html`

const sortie = join(ici, 'rendu')
await mkdir(sortie, { recursive: true })
const navigateur = await chromium.launch()
try {
  const page = await navigateur.newPage({ viewport: { width: 1080, height: 1350 }, deviceScaleFactor: 1 })
  await page.goto(base, { waitUntil: 'networkidle' })
  const n = await page.evaluate(() => document.querySelectorAll('.planche__case').length)
  const noms = await page.evaluate(() => CARROUSEL.diapos.map((d) => d.gabarit))
  for (let i = 1; i <= n; i++) {
    await page.goto(`${base}?slide=${i}`, { waitUntil: 'networkidle' })
    await page.evaluate(() => document.fonts.ready)
    const f = join(sortie, `${String(i).padStart(2, '0')}-${noms[i - 1]}.jpg`)
    await page.locator('.diapo').screenshot({ path: f, type: 'jpeg', quality: 92 })
    console.log(f)
  }
  const apercu = await navigateur.newPage({ viewport: { width: 1440, height: 980 }, deviceScaleFactor: 1 })
  await apercu.goto(base, { waitUntil: 'networkidle' })
  await apercu.evaluate(() => document.fonts.ready)
  await apercu.locator('.planche').screenshot({ path: join(sortie, 'apercu.jpg'), type: 'jpeg', quality: 90 })
  console.log(join(sortie, 'apercu.jpg'))
} finally {
  await navigateur.close()
  serveur.close()
}
