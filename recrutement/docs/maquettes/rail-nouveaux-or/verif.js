/**
 * Contrôle du codé (02/01/2027) : le rail rendu EXACTEMENT comme Rail.tsx (mêmes balises, aucun style en plus),
 * avec le seul styles.css du CRM — c'est la règle ajoutée qui colore, ou rien. node verif.js → verif.png
 */
const fs = require('fs'); const path = require('path'); const { chromium } = require('playwright')
const gen = fs.readFileSync(path.join(__dirname, 'generer.js'), 'utf8')
// On reprend les fonctions de la maquette sans ses options : eval du module, puis rendu nu.
const mod = { exports: {} }
const src = gen.replace(/fs\.writeFileSync[\s\S]*$/, 'module.exports = { rail }')
new Function('module', 'require', '__dirname', src)(mod, require, __dirname)
const { rail } = mod.exports
const cas = [
  ['Un autre écran ouvert · 7 nouveaux, 2 questionnaires', rail('parcours', '', { nouveaux: 7, questionnaires: 2 })],
  ['« Nouveaux » ouvert', rail('nouveaux', '', { nouveaux: 7, questionnaires: 2 })],
  ['« Questionnaires » ouvert', rail('questionnaires', '', { nouveaux: 7, questionnaires: 2 })],
  ['Aucun nouveau, aucun questionnaire', rail('parcours', '', { nouveaux: 0, questionnaires: 0 })],
]
fs.writeFileSync(path.join(__dirname, 'verif.html'), `<!doctype html><html lang="fr"><head><meta charset="utf-8">
<title>Contrôle — rail du Recrutement</title>
<link rel="stylesheet" href="../../../app/crm/web/src/styles.css">
<link rel="stylesheet" href="../../../app/crm/web/src/rail.css">
<style>body{margin:0;padding:24px;background:#F1ECE4;font-family:'Gotham UI',system-ui,sans-serif}
.g{display:flex;gap:18px;align-items:flex-start}.c h2{font-size:12px;font-weight:400;color:#5c5852;margin:0 0 8px;width:246px}
.sidebar.rail{position:static;height:auto;border-radius:10px;overflow:hidden;box-shadow:0 1px 2px rgba(34,34,34,.05)}
.rail .rail__groupes{overflow:visible}</style></head><body><div class="g">
${cas.map(([t, r]) => `<section class="c"><h2>${t}</h2>${r}</section>`).join('')}
</div></body></html>`)
;(async () => {
  const nav = await chromium.launch()
  const page = await nav.newPage({ viewport: { width: 1200, height: 1100 }, deviceScaleFactor: 2 })
  await page.goto('file://' + path.join(__dirname, 'verif.html'))
  await page.waitForTimeout(900)
  await page.screenshot({ path: path.join(__dirname, 'verif.png'), fullPage: true })
  await nav.close(); console.log('verif.png')
})()
