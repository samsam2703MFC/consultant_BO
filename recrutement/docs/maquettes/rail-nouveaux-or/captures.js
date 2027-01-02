/** Captures de apres.html : la planche entière et chaque colonne. node captures.js */
const { chromium } = require('playwright')
const path = require('path')

;(async () => {
  const nav = await chromium.launch()
  const page = await nav.newPage({ viewport: { width: 2400, height: 1200 }, deviceScaleFactor: 2 })
  await page.goto('file://' + path.join(__dirname, 'apres.html'))
  await page.waitForTimeout(1200)
  const noms = ['avant', 'option-a', 'option-b', 'option-c']
  const cols = await page.$$('.col')
  for (let i = 0; i < cols.length; i++) await cols[i].screenshot({ path: path.join(__dirname, noms[i] + '.png') })
  await page.screenshot({ path: path.join(__dirname, 'maquette.png'), fullPage: true })
  await nav.close()
  console.log('captures : ' + noms.join(', ') + ', maquette')
})()
