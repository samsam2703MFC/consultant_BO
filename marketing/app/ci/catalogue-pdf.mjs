// Le PDF d'un catalogue, page par page (une page A5 par feuille du PDF, format fini, « proof »), depuis sa page
// d'impression publique et un lien signé. Usage : node catalogue-pdf.mjs <base /marketing> <liens.tsv> <dossier>
// liens.tsv : LIEN<TAB>id<TAB>lang<TAB>jeton<TAB>nom (sortie de api/bin/liens-impression-boutique.php).
import { chromium } from 'playwright'
import { readFileSync, mkdirSync, statSync } from 'node:fs'

const [base, liste, dossier] = process.argv.slice(2)
mkdirSync(dossier, { recursive: true })
const lignes = readFileSync(liste, 'utf8').split('\n').filter((l) => l.startsWith('LIEN\t'))
const browser = await chromium.launch()
let ko = 0
for (const ligne of lignes) {
  const [, id, lang, jeton, nom] = ligne.split('\t')
  const page = await browser.newPage()
  const url = `${base.replace(/\/$/, '')}/catalogue/?t=${encodeURIComponent(jeton)}&mode=proof&imprimer=0&lang=${lang}`
  try {
    await page.goto(url, { waitUntil: 'networkidle', timeout: 120000 })
    await page.waitForSelector('.cat-sheet', { timeout: 120000 })
    await page.evaluate(async () => {
      await document.fonts.ready
      await Promise.all([...document.images].map((img) => img.complete ? null : new Promise((r) => { img.onload = img.onerror = r })))
    })
    await page.waitForTimeout(1500)
    const feuilles = await page.locator('.cat-sheet').count()
    const chemin = `${dossier}/${nom}.pdf`
    await page.pdf({ path: chemin, preferCSSPageSize: true, printBackground: true })
    console.log(`#${id} ${lang} : ${feuilles} pages → ${chemin} (${Math.round(statSync(chemin).size / 1024)} Ko)`)
  } catch (e) {
    ko++
    const msg = await page.locator('.cat-print__msg').textContent().catch(() => null)
    console.log(`#${id} ${lang} : ÉCHEC ${msg ?? e.message}`)
  }
  await page.close()
}
await browser.close()
if (!lignes.length) console.log('Aucun lien : aucun catalogue retenu.')
process.exit(ko ? 1 : 0)
