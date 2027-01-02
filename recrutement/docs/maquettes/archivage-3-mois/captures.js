/* Rend maquette.html et en fait une image. node captures.js */
const { chromium } = require('playwright')
;(async () => {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1400, height: 760 }, deviceScaleFactor: 2 })
  await p.goto('file://' + __dirname + '/maquette.html')
  await p.waitForTimeout(600)
  await p.locator('.duo').screenshot({ path: __dirname + '/maquette.png' })
  await b.close()
})()
