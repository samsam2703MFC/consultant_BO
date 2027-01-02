const { chromium } = require('playwright')
const F = 'file://' + __dirname + '/index.html'
const D = __dirname + '/'

// Glisser-déposer au pointeur : la maquette écoute pointerdown/move/up.
async function glisser(p, depuis, vers) {
  const a = await p.locator(depuis).first().boundingBox()
  const b = await p.locator(vers).first().boundingBox()
  if (!a || !b) throw new Error('introuvable : ' + depuis + ' ou ' + vers)
  await p.mouse.move(a.x + a.width / 2, a.y + a.height / 2)
  await p.mouse.down()
  await p.mouse.move(a.x + a.width / 2 + 8, a.y + a.height / 2 + 8, { steps: 3 })
  await p.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 12 })
  await p.mouse.up()
  await p.waitForTimeout(120)
}

;(async () => {
  const nav = await chromium.launch()
  const p = await nav.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 })
  const erreurs = []
  p.on('pageerror', (e) => erreurs.push('ERREUR ' + e.message))
  p.on('console', (m) => { if (m.type() === 'error') erreurs.push('CONSOLE ' + m.text()) })
  await p.goto(F); await p.waitForTimeout(250)

  // 1 · l'année : déplacer une période d'un mois vide
  const avant = await p.locator('.vue.is-on .js-dit').textContent()
  await glisser(p, '.case[data-titre="Halloween"]', '.frise__mois[data-mois="4"]')
  const apres = await p.locator('.vue.is-on .js-dit').textContent()
  console.log('1 · période déplacée :', avant !== apres ? 'OUI' : 'NON — rien n’a bougé')
  console.log('   l’agent dit :', apres.slice(0, 120))

  // 2 · l'année : décaler une gamme
  await glisser(p, '.case--gamme[data-titre="Gamme des fêtes"]', '.frise__mois[data-mois="10"]')
  console.log('2 · gamme décalée :', (await p.locator('.vue.is-on .js-dit').textContent()).slice(0, 130))
  await p.screenshot({ path: D + '1-annee.png', fullPage: true })

  // 3 · le trimestre : glisser un produit et une promo sur une période
  await p.locator('.sidebar__item[data-vue="trimestre"]').click(); await p.waitForTimeout(200)
  const zones = await p.locator('.per__zone').count()
  await glisser(p, '.jeton[data-titre="Crêpes"]', '.per__zone[data-periode="valentin"]')
  console.log('3 · produit déposé :', (await p.locator('.vue.is-on .js-dit').textContent()).slice(0, 120))
  await glisser(p, '.jeton[data-titre="Menu de midi"]', '.per__zone[data-periode="galette"]')
  console.log('4 · promo déposée :', (await p.locator('.vue.is-on .js-dit').textContent()).slice(0, 180))
  console.log('   zones de dépôt :', zones)
  await p.screenshot({ path: D + '2-trimestre.png', fullPage: true })

  // 4 · le rétro-planning : changer l'échéance d'une pièce
  await p.locator('.sidebar__item[data-vue="retro"]').click(); await p.waitForTimeout(200)
  await glisser(p, '.piece[data-titre="Bâche vitrine"]', '.col[data-delai="2"]')
  console.log('5 · pièce déplacée :', (await p.locator('.vue.is-on .js-dit').textContent()).slice(0, 160))
  await p.screenshot({ path: D + '3-retro.png', fullPage: true })

  // 5 · l'assistant
  await p.locator('#btnAssistant').click(); await p.waitForTimeout(150)
  for (let i = 0; i < 4; i++) { await p.locator('#modale [data-pas="1"]').click(); await p.waitForTimeout(120) }
  await p.screenshot({ path: D + '4-assistant.png' })
  await p.locator('#modale [data-pas="1"]').click(); await p.waitForTimeout(150)
  console.log('6 · assistant :', (await p.locator('.vue.is-on .js-dit').textContent()).slice(0, 110))
  console.log('   modale refermée :', await p.locator('#modale').isHidden() ? 'OUI' : 'NON')

  console.log(erreurs.length ? '\nERREURS :\n' + erreurs.join('\n') : '\nAucune erreur de page.')
  await nav.close()
})()
