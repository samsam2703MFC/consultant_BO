// Vérification EN LIGNE de « Toutes les pages, une par une » (17/12/2026, Sam : « vérifie en ligne avec le catalogue de
// Corbais »). Ouvre la vraie page d'impression avec un lien signé, en &mode=pages (PDF numéroté) puis &mode=jpg (ZIP),
// relève ce que la page dit, les folios, les photos relayées et les erreurs. Rien n'est écrit (la page ne fait que lire).
// Usage : node catalogue-pages-verif.mjs <base /marketing> <liens.tsv> <dossier>
import { chromium } from 'playwright'
import { readFileSync, mkdirSync, statSync } from 'node:fs'

const [base, liste, dossier] = process.argv.slice(2)
mkdirSync(dossier, { recursive: true })
const lignes = readFileSync(liste, 'utf8').split('\n').filter((l) => l.startsWith('LIEN\t'))
const browser = await chromium.launch()
let ko = 0
const dire = (s) => console.log(s)

for (const ligne of lignes) {
  const [, id, lang, jeton, nom] = ligne.split('\t')
  const lien = (mode) => `${base.replace(/\/$/, '')}/catalogue/?t=${encodeURIComponent(jeton)}&mode=${mode}&lang=${lang}`

  // 1. PDF, une page par feuille, numérotée.
  {
    const ctx = await browser.newContext()
    const page = await ctx.newPage()
    const erreurs = []
    page.on('pageerror', (e) => erreurs.push(e.message))
    page.on('console', (m) => { if (m.type() === 'error') erreurs.push('console: ' + m.text()) })
    await page.addInitScript(() => { window.print = () => { window.__imprime = true } })
    try {
      await page.goto(lien('pages'), { waitUntil: 'networkidle', timeout: 120000 })
      await page.waitForFunction(() => window.__imprime === true, null, { timeout: 180000 })
      const feuilles = await page.locator('.cat-sheet').count()
      const folios = await page.$$eval('.cat-folio', (e) => e.map((x) => x.textContent).join(','))
      const barre = await page.locator('.cat-print__bar span').first().textContent().catch(() => '')
      const casses = await page.$$eval('.cat-sheet img', (l) => l.filter((i) => !i.complete || i.naturalWidth === 0).length)
      await page.emulateMedia({ media: 'print' })
      const chemin = `${dossier}/${nom}-pages.pdf`
      await page.pdf({ path: chemin, preferCSSPageSize: true, printBackground: true })
      dire(`#${id} ${lang} PDF : barre « ${barre} »`)
      dire(`  ${feuilles} feuilles, folios ${folios || '(aucun)'}, images non chargées ${casses}, ${Math.round(statSync(chemin).size / 1024)} Ko`)
      dire(`  erreurs JS : ${erreurs.length ? erreurs.join(' | ') : 'aucune'}`)
      if (!feuilles || !folios || casses || erreurs.length) ko++
    } catch (e) {
      ko++
      dire(`#${id} ${lang} PDF : ÉCHEC ${e.message} ; ${erreurs.join(' | ')}`)
    }
    await ctx.close()
  }

  // 2. Images JPG, un ZIP.
  {
    const ctx = await browser.newContext({ acceptDownloads: true })
    const page = await ctx.newPage()
    const erreurs = []
    const relais = { n: 0, ko: [] }
    page.on('pageerror', (e) => erreurs.push(e.message))
    page.on('console', (m) => { if (m.type() === 'error') erreurs.push('console: ' + m.text()) })
    page.on('response', (r) => {
      if (!r.url().includes('/catalogue-prints/') || !r.url().includes('/images?')) return
      relais.n++
      if (r.status() !== 200) relais.ko.push(`${r.status()} ${decodeURIComponent(r.url().split('u=')[1] || '').slice(0, 90)}`)
    })
    try {
      const dl = page.waitForEvent('download', { timeout: 300000 })
      await page.goto(lien('jpg'), { timeout: 120000 })
      const d = await dl
      const chemin = `${dossier}/${nom}-pages-jpg.zip`
      await d.saveAs(chemin)
      const barre = await page.locator('.cat-print__bar span').first().textContent().catch(() => '')
      dire(`#${id} ${lang} JPG : barre « ${barre} »`)
      dire(`  fichier « ${d.suggestedFilename()} », ${Math.round(statSync(chemin).size / 1024)} Ko`)
      dire(`  photos relayées : ${relais.n}, en échec : ${relais.ko.length}${relais.ko.length ? ' — ' + relais.ko.join(' ; ') : ''}`)
      dire(`  erreurs JS : ${erreurs.length ? erreurs.join(' | ') : 'aucune'}`)
      if (relais.ko.length || erreurs.length || /manqu/i.test(barre || '')) ko++
    } catch (e) {
      ko++
      const msg = await page.locator('.cat-print__bar').textContent().catch(() => null)
      dire(`#${id} ${lang} JPG : ÉCHEC ${msg ?? ''} ${e.message} ; ${erreurs.join(' | ')}`)
    }
    await ctx.close()
  }
}
await browser.close()
if (!lignes.length) dire('Aucun lien : aucun catalogue retenu.')
process.exit(ko ? 1 : 0)
