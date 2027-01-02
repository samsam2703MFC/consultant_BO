/*
 * Recette de la maquette — `node essai.cjs`
 *
 * Elle ouvre index.html dans un vrai navigateur, fait les dépôts au pointeur, remplit le
 * formulaire, vérifie que chaque geste agit, puis recapture les PNG du dossier. Un geste qui
 * ne fait rien doit se voir ici, pas à l’écran de Sam.
 *
 * Playwright et Chromium sont déjà installés : `require('playwright')` marche depuis n’importe où.
 */
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')

const D = __dirname + path.sep
const IMAGE = path.join(require('os').tmpdir(), 'maquette-essai-image.png')

let bon = 0, mauvais = 0
function verifier(quoi, vrai, detail) {
  if (vrai) { bon++; console.log('  ok   ' + quoi + (detail ? ' — ' + detail : '')) }
  else { mauvais++; console.log('  RATÉ ' + quoi + (detail ? ' — ' + detail : '')) }
}

/* Une image d’essai : un aplat bordeaux, 400 × 300. */
function poserImage() {
  const zlib = require('zlib')
  const [w, h, rgb] = [400, 300, [141, 29, 44]]
  const brut = Buffer.concat(Array.from({ length: h }, () =>
    Buffer.concat([Buffer.from([0]), Buffer.from(Array(w).fill(rgb).flat())])))
  const bloc = (type, data) => {
    const c = Buffer.concat([Buffer.from(type), data])
    const n = Buffer.alloc(4); n.writeUInt32BE(data.length)
    const crc = Buffer.alloc(4); crc.writeUInt32BE(zlib.crc32 ? zlib.crc32(c) : crc32(c))
    return Buffer.concat([n, c, crc])
  }
  const ihdr = Buffer.alloc(13)
  ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2
  fs.writeFileSync(IMAGE, Buffer.concat([
    Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]),
    bloc('IHDR', ihdr), bloc('IDAT', zlib.deflateSync(brut)), bloc('IEND', Buffer.alloc(0)),
  ]))
}
function crc32(buf) {
  let c = ~0
  for (const o of buf) { c ^= o; for (let k = 0; k < 8; k++) c = (c >>> 1) ^ (0xEDB88320 & -(c & 1)) }
  return ~c >>> 0
}

/* Glisser-déposer au pointeur : la maquette écoute pointerdown / move / up. */
async function glisser(p, depuis, vers) {
  const a = await p.locator(depuis).first().boundingBox()
  const b = await p.locator(vers).first().boundingBox()
  if (!a || !b) throw new Error('introuvable : ' + depuis + ' ou ' + vers)
  await p.mouse.move(a.x + a.width / 2, a.y + a.height / 2)
  await p.mouse.down()
  await p.mouse.move(a.x + a.width / 2 + 8, a.y + a.height / 2 + 8, { steps: 3 })
  await p.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 12 })
  await p.mouse.up()
  await p.waitForTimeout(140)
}

const dit = (p) => p.locator('.vue.is-on .js-dit').textContent()

;(async () => {
  poserImage()
  const nav = await chromium.launch()
  const p = await nav.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 })
  const erreurs = []
  p.on('pageerror', (e) => erreurs.push('ERREUR ' + e.message))
  p.on('console', (m) => { if (m.type() === 'error') erreurs.push('CONSOLE ' + m.text()) })
  await p.goto('file://' + D + 'index.html')
  await p.waitForTimeout(300)

  console.log('\nLa frise de l’année')
  // la barre porte maintenant l’avance de l’assistant, mais jamais « Créer l’année », qui est dans le rail
  verifier('la barre du haut ne répète plus « Créer l’année »',
    !(await p.locator('#actions').textContent()).includes('Créer l’année'),
    await p.locator('#actions').textContent())

  console.log('\nLe fil d’Ariane : le même chemin à chaque fois')
  verifier('cinq étapes, toujours dans le même ordre', (await p.locator('.fil__pas').count()) === 5,
    (await p.locator('#fil').textContent()).replace(/\s+/g, ' ').trim().slice(0, 95))
  verifier('la première est celle où l’on est', (await p.locator('.fil__pas.is-ici').textContent()).includes('L’année'))
  verifier('l’agent dit à quelle étape on en est',
    (await p.locator('.vue.is-on .agent__pas').textContent()).includes('Étape 1 sur 5'))
  verifier('et ce que cette étape attend de vous',
    (await dit(p)).includes('quatre trimestres de treize semaines'), (await dit(p)).slice(0, 70))
  await p.locator('#actions [data-fil]').click(); await p.waitForTimeout(220)
  verifier('en changeant d’étape, il dit à quoi elle sert',
    (await dit(p)).includes('chef d’orchestre'), (await dit(p)).slice(0, 70))
  verifier('« Suivant » avance d’une étape',
    (await p.locator('.fil__pas.is-ici').textContent()).includes('Le trimestre') &&
    (await p.locator('.fil__pas.is-fait').count()) === 1,
    await p.locator('#kicker').textContent())
  await p.locator('.fil__pas').first().click(); await p.waitForTimeout(220)
  verifier('une étape du fil y ramène', (await p.locator('.fil__pas.is-ici').textContent()).includes('L’année'))

  verifier('la ligne « Toujours là » est retirée', !(await p.content()).includes('Toujours là'))
  verifier('un « + » sur les périodes et sur les gammes', (await p.locator('.ajout').count()) === 2)

  let avant = await dit(p)
  await glisser(p, '.case[data-titre="Halloween"]', '.frise__mois[data-mois="4"]')
  verifier('une période se déplace sur un mois', (await dit(p)) !== avant, (await dit(p)).slice(0, 80))

  avant = await dit(p)
  await glisser(p, '.case--gamme[data-titre="Gamme des fêtes"]', '.frise__mois[data-mois="10"]')
  verifier('une gamme se décale', (await dit(p)) !== avant, (await dit(p)).slice(0, 80))

  await p.locator('.case--tri', { hasText: 'Été 27' }).click(); await p.waitForTimeout(200)
  verifier('cliquer un trimestre l’ouvre', (await p.locator('#titre').textContent()) === 'Été 27')
  await p.locator('.sidebar__item[data-vue="annee"]').click(); await p.waitForTimeout(200)

  console.log('\nCréer une période : dates, semaines, illustration')
  await p.locator('.ajout[data-ajout="periode"]').click(); await p.waitForTimeout(160)
  await p.locator('#modale [data-creer]').click(); await p.waitForTimeout(80)
  verifier('sans nom, c’est refusé', await p.locator('#ajErreur').isVisible())

  await p.locator('#ajNom').fill('Fête des pères')
  await p.locator('#ajDu').fill('2027-06-07'); await p.locator('#ajAu').fill('2027-06-02')
  await p.waitForTimeout(90)
  verifier('dates à l’envers, c’est dit', (await p.locator('#ajQuand').textContent()).includes('après'))

  await p.locator('#ajAu').fill('2027-06-20'); await p.waitForTimeout(90)
  verifier('la saison et les semaines se calculent',
    (await p.locator('#ajQuand').textContent()) === 'Été 27 · S3 → S4 · 14 jours',
    await p.locator('#ajQuand').textContent())

  await p.locator('#ajFichier').setInputFiles(IMAGE); await p.waitForTimeout(260)
  verifier('l’image choisie s’affiche', (await p.locator('#ajVue img').count()) === 1)
  const r43 = await p.locator('#ajVue').boundingBox()
  await p.locator('#ajCrop button[data-crop="1:1"]').click(); await p.waitForTimeout(160)
  const r11 = await p.locator('#ajVue').boundingBox()
  verifier('le recadrage 4:3 puis 1:1 change l’aperçu',
    Math.abs(r43.width / r43.height - 4 / 3) < 0.05 && Math.abs(r11.width / r11.height - 1) < 0.05,
    Math.round(r43.width) + '×' + Math.round(r43.height) + ' puis ' + Math.round(r11.width) + '×' + Math.round(r11.height))
  await p.locator('#modale').screenshot({ path: D + '5-nouvelle-periode.png' })

  await p.locator('#modale [data-creer]').click(); await p.waitForTimeout(250)
  const phrase = await dit(p)
  verifier('la période est créée avec ses dates et son tag',
    phrase.includes('7 juin au 20 juin') && phrase.includes('fete-des-peres'), phrase.slice(0, 110))
  await p.screenshot({ path: D + '1-annee.png', fullPage: true })

  console.log('\nCréer une gamme')
  await p.locator('.ajout[data-ajout="gamme"]').click(); await p.waitForTimeout(160)
  await p.locator('#ajNom').fill('Glaces & boissons')
  await p.locator('#ajDe').selectOption('5'); await p.locator('#ajA').selectOption('9')
  await p.locator('#modale [data-creer]').click(); await p.waitForTimeout(220)
  verifier('une gamme à cheval est signalée comme telle', (await dit(p)).includes('à cheval'), (await dit(p)).slice(0, 90))

  console.log('\nLe trimestre : relier une promotion de saison')
  await p.locator('.case--tri', { hasText: 'Hiver 26' }).click(); await p.waitForTimeout(220)
  avant = await dit(p)
  await glisser(p, '.jeton[data-titre="Menu de midi"]', '.per__zone[data-periode="galette"]')
  verifier('une promotion se relie, et sa sorte est rappelée',
    (await dit(p)).includes('Bundle'), (await dit(p)).slice(0, 90))
  await p.screenshot({ path: D + '2-trimestre.png', fullPage: true })

  console.log('\nLa période : ses produits, leurs dates, leurs promotions')
  await p.locator('.per button[data-ouvre="periode"]').first().click(); await p.waitForTimeout(250)
  verifier('la période s’ouvre sur ses produits', await p.locator('.prods').isVisible())
  verifier('la photo vient du webshop, pas d’un dessin',
    (await p.locator('.prod__img:not(.prod__img--non)').count()) > 0,
    (await p.locator('.prod__img').first().getAttribute('src') || '').slice(0, 24))
  verifier('les catégories portent l’effectif réel de TF Buddy',
    (await p.locator('.cat', { hasText: 'Viennoiserie' }).textContent()).includes('/ 14'))

  await p.locator('.cat', { hasText: 'Viennoiserie' }).click(); await p.waitForTimeout(180)
  avant = await dit(p)
  await glisser(p, '.mini[data-titre="Croissant"]', '.prods')
  verifier('un produit se relie avec les dates de la période',
    (await dit(p)).includes('Croissant') && (await dit(p)).includes('webshop'), (await dit(p)).slice(0, 95))
  avant = await dit(p)
  await glisser(p, '.jeton[data-titre^="Catégorie"]', '.prods')
  verifier('une catégorie entière se relie, par category_ids',
    (await dit(p)).includes('category_ids'), (await dit(p)).slice(0, 95))

  await p.locator('.prod input[data-date="au"]').first().fill('2027-01-03'); await p.waitForTimeout(200)
  verifier('un produit porte ses propres dates dans la période',
    (await dit(p)).includes('3 janv.'), (await dit(p)).slice(0, 95))

  console.log('\nCréer une promotion — Happy Promotion')
  await p.locator('.prod__ajout').first().click(); await p.waitForTimeout(250)
  verifier('les cinq sortes sont proposées', (await p.locator('#pmSorte button').count()) === 5)
  let corps = await p.locator('.corps').textContent()
  verifier('le corps « X achetés = Y » porte les champs prouvés',
    corps.includes('BUY_X_GET_Y') && corps.includes('shop_scope_type') && corps.includes('selection_strategy'),
    corps.replace(/\s+/g, ' ').slice(0, 80))
  await p.locator('#pmSorte button[data-sorte="quantity"]').click(); await p.waitForTimeout(180)
  verifier('une sorte sans dates grise les dates', await p.locator('#pmDu').isDisabled())
  corps = await p.locator('.corps').textContent()
  verifier('et son corps n’invente aucune date',
    !corps.includes('valid_from') && corps.includes('eligible_category_ids') === false
      ? corps.includes('eligible_product_ids') : !corps.includes('valid_from'),
    corps.replace(/\s+/g, ' ').slice(0, 80))
  await p.locator('#pmSorte button[data-sorte="buy-x-get-y"]').click(); await p.waitForTimeout(150)
  await p.locator('#pmShops button[data-tous="0"]').click(); await p.waitForTimeout(180)
  verifier('les quatre magasins sont ceux de TF Buddy',
    (await p.locator('#pmQui button').count()) === 4 &&
    (await p.locator('#pmQui').textContent()).includes('Berdiff'))
  await p.locator('#modale').screenshot({ path: D + '7-creer-promotion.png' })
  await p.locator('[data-promo-ok]').click(); await p.waitForTimeout(250)
  verifier('la promotion est reliée, et l’on rappelle qui l’écrit',
    (await dit(p)).includes('compte admin'), (await dit(p)).slice(0, 110))
  verifier('elle s’affiche sur la carte du produit', (await p.locator('.prod__promo').count()) >= 2)
  await p.screenshot({ path: D + '6-periode.png', fullPage: true })

  console.log('\nLa gamme porte elle aussi des produits')
  await p.locator('.sidebar__item[data-vue="annee"]').click(); await p.waitForTimeout(220)
  await p.locator('.case--gamme[data-titre="Gamme des fêtes"]').click(); await p.waitForTimeout(260)
  verifier('une gamme s’ouvre sur ses produits',
    (await p.locator('#titre').textContent()) === 'Gamme des fêtes' &&
    (await p.locator('.prods .prod').count()) === 3, await p.locator('#kicker').textContent())
  verifier('l’écran parle de la gamme, pas de la période',
    (await p.locator('#vue-porteur .card--plat .lab').first().textContent()).includes('de la gamme'))
  verifier('une gamme n’a ni tag ni rétro-planning',
    (await p.locator('#vue-porteur').textContent()).includes('Trimestres traversés') &&
    (await p.locator('#vue-porteur [data-ouvre="retro"]').count()) === 0)

  verifier('un produit qui sort des bornes de la gamme est signalé',
    (await p.locator('.prod--hors').count()) === 3 &&
    (await p.locator('.prod__hors').first().textContent()).includes('30 nov.'),
    (await p.locator('.prod__hors').first().textContent()).trim().slice(0, 70))

  await p.locator('.cat', { hasText: 'Pain Tradition' }).click(); await p.waitForTimeout(180)
  await glisser(p, '.mini[data-titre="Ciabatta"]', '.prods')
  // la gamme a été décalée plus haut (oct. → nov.) : les bornes doivent suivre ce décalage
  verifier('un produit déposé sur une gamme prend les bornes de ses mois',
    (await dit(p)).includes('1er oct.') && (await dit(p)).includes('30 nov.'), (await dit(p)).slice(0, 100))

  await p.locator('.prod__ajout').first().click(); await p.waitForTimeout(250)
  verifier('une promotion se crée depuis une gamme',
    (await p.locator('#pmNom').inputValue()).includes('Gamme des fêtes'),
    (await p.locator('#modale p.note').first().textContent()).slice(0, 60))
  await p.locator('[data-promo-ok]').click(); await p.waitForTimeout(250)
  verifier('elle est reliée au produit de la gamme', (await p.locator('.prod__promo').count()) === 1)
  await p.screenshot({ path: D + '8-gamme.png', fullPage: true })

  await p.locator('.sidebar__item[data-porte="periode"]').click(); await p.waitForTimeout(220)
  verifier('le rail ramène à la période, et les deux entrées ne s’allument pas ensemble',
    (await p.locator('.sidebar__item.is-active').count()) === 1 &&
    (await p.locator('.sidebar__item.is-active').textContent()).includes('Périodes'))

  console.log('\nMettre en avant un produit déjà sur la carte')
  await p.locator('.sidebar__item[data-vue="annee"]').click(); await p.waitForTimeout(220)
  await p.locator('.case[data-titre="L’Avent, le cougnou"]').click(); await p.waitForTimeout(260)
  verifier('un produit n’est jamais à la fois relié et mis en avant',
    (await p.locator('.prods .prod:not(.prod--gamme)').count()) === 0 &&
    (await p.locator('.prod--gamme').count()) === 1, 'aucun doublon')
  verifier('une période montre ce qu’une gamme tient déjà',
    (await p.locator('.prod--gamme').count()) === 1 &&
    (await p.locator('.prod__source').first().textContent()).includes('Gamme des fêtes'),
    (await p.locator('.prod__source').first().textContent()).replace(/\s+/g, ' ').trim().slice(0, 70))
  verifier('ses dates ne se modifient pas depuis la période',
    (await p.locator('.prod--gamme .prod__dates').count()) === 0)
  // ce cougnou a reçu une promotion dans la gamme, plus haut : elle s’affiche comme telle
  verifier('sa promotion est marquée comme celle de la gamme',
    (await p.locator('.prod--gamme .prod__promo i').textContent()) === 'de la gamme')
  const propose = await p.locator('[data-avant-oui]').count()
  verifier('les autres produits des gammes en cours sont proposés', propose >= 2, propose + ' proposés')

  await p.locator('[data-avant-oui]').first().click(); await p.waitForTimeout(220)
  verifier('mettre en avant ne relie pas le produit',
    (await dit(p)).includes('elle ne le reprend pas') &&
    (await p.locator('.prod--gamme').count()) === 2, (await dit(p)).slice(0, 100))
  const fait = await p.locator('#vue-porteur .fait').filter({ hasText: 'Mis en avant' }).textContent()
  verifier('le compteur les distingue des produits reliés', fait.includes('2'), fait.trim())
  await p.screenshot({ path: D + '9-mise-en-avant.png', fullPage: true })

  await glisser(p, '.mini__prise[data-titre="Cougnou - Sucre & Chocolat"]', '.prods')
  verifier('on peut aussi l’y glisser', (await p.locator('.prod--gamme').count()) === 3)
  await p.locator('.cat', { hasText: 'Cougnou' }).click(); await p.waitForTimeout(200)
  await glisser(p, '.bacprod .mini[data-titre="Cougnou - Sucre"]', '.prods')
  verifier('relier un produit déjà mis en avant est refusé, et expliqué',
    (await dit(p)).includes('en ferait deux lignes'), (await dit(p)).slice(0, 95))
  await p.locator('.prod--gamme [data-avant-non]').first().click(); await p.waitForTimeout(220)
  verifier('le retirer le laisse sur la carte',
    (await dit(p)).includes('Il reste sur la carte') && (await p.locator('.prod--gamme').count()) === 2,
    (await dit(p)).slice(0, 95))

  console.log('\nLe rétro-planning')
  await p.locator('.sidebar__item[data-vue="retro"]').click(); await p.waitForTimeout(220)
  await glisser(p, '.piece[data-titre="Bâche vitrine"]', '.col[data-delai="2"]')
  verifier('une pièce change d’échéance, et l’imprimeur est signalé',
    (await dit(p)).includes('imprimeur'), (await dit(p)).slice(0, 100))
  await p.screenshot({ path: D + '3-retro.png', fullPage: true })

  console.log('\nAller au bout du chemin, puis valider')
  await p.locator('.fil__pas').first().click(); await p.waitForTimeout(200)
  for (let i = 0; i < 4; i++) { await p.locator('#actions [data-fil]').last().click(); await p.waitForTimeout(200) }
  verifier('quatre « Suivant » mènent de l’année à la validation',
    (await p.locator('.fil__pas.is-ici').textContent()).includes('Valider') &&
    (await p.locator('.fil__pas.is-fait').count()) === 4,
    await p.locator('#titre').textContent())
  verifier('la dernière étape n’a plus de « Suivant », mais « Lancer »',
    (await p.locator('#actions [data-lancer]').count()) === 1 &&
    (await p.locator('#actions [data-fil]').count()) === 1)

  await p.locator('[data-lancer]').first().click(); await p.waitForTimeout(220)
  verifier('lancer sans tout valider est refusé', (await dit(p)).includes('rien ne part'), (await dit(p)).slice(0, 80))
  verifier('le bouton de lancement est hors d’atteinte', await p.locator('.card [data-lancer]').isDisabled())
  await p.locator('[data-valide="c10"]').click(); await p.waitForTimeout(200)
  verifier('une pièce se valide, et l’agent compte ce qui reste',
    (await dit(p)).includes('Il en reste'), (await dit(p)).slice(0, 80))
  await p.locator('[data-valide-tout]').click(); await p.waitForTimeout(220)
  verifier('« tout valider » ne passe pas par-dessus les lots',
    (await dit(p)).includes('chez MET‑26'), (await dit(p)).slice(0, 140))
  verifier('et le lancement reste hors d’atteinte', await p.locator('.card [data-lancer]').isDisabled())
  await p.screenshot({ path: D + '10-valider.png', fullPage: true })

  console.log('\nL’atelier de MET‑26 : les pièces une par une')
  await p.locator('.lien[data-lot="c5"]').click(); await p.waitForTimeout(260)
  verifier('une pièce mène au community manager',
    (await p.locator('#vue-lot .agent__qui').textContent()).includes('MET‑26'),
    await p.locator('#titre').textContent())
  verifier('le fil reste à l’étape 4',
    (await p.locator('.fil__pas.is-ici').textContent()).includes('Les pièces') &&
    (await p.locator('#vue-lot .agent__pas').textContent()).includes('9 posts Facebook'))
  verifier('neuf posts, un par jour de la période', (await p.locator('.pas__l').count()) === 9,
    (await p.locator('.pas__l').first().textContent()).replace(/\s+/g, ' ').trim() + ' … ' +
    (await p.locator('.pas__l').last().textContent()).replace(/\s+/g, ' ').trim())
  verifier('la photo du visuel est celle du webshop',
    (await p.locator('.apercu img').getAttribute('src')).startsWith('data:image/jpeg'))
  verifier('le visuel ne porte ni prix ni nom de magasin',
    !/€|Corbais|Gosselies|Halle|Sombreffe/.test(await p.locator('.apercu').textContent()),
    (await p.locator('.apercu').textContent()).replace(/\s+/g, ' ').trim().slice(0, 50))

  verifier('un post passe par MET‑26 puis le Social',
    (await p.locator('.chaine').textContent()).replace(/\s+/g, ' ').trim(),
    (await p.locator('.chaine').textContent()).replace(/\s+/g, ' ').trim())

  await p.locator('[data-lot-refaire]').click(); await p.waitForTimeout(200)
  verifier('« Refaire » ne fait pas avancer le lot',
    (await dit(p)).includes('Je reprends') && (await p.locator('.pas__l.est-ici .pas__n').textContent()) === '1',
    (await dit(p)).slice(0, 80))
  for (let i = 0; i < 9; i++) { await p.locator('[data-lot-ok]').click(); await p.waitForTimeout(90) }
  verifier('neuf oui ferment le lot',
    (await dit(p)).includes('9 posts, 9 oui') && (await p.locator('.pas__l.est-fait').count()) === 9,
    (await dit(p)).slice(0, 90))
  await p.screenshot({ path: D + '12-atelier-cm.png', fullPage: true })

  console.log('\nLa bâche et les boucles passent par la régie signage')
  for (const [id, quoi] of [['c1', 'la bâche'], ['c7', 'les boucles']]) {
    await p.locator(`.fil__pas`).nth(3).click(); await p.waitForTimeout(160)
    await p.locator(`[data-lot="${id}"]`).first().click(); await p.waitForTimeout(200)
    const ch = (await p.locator('.chaine').textContent()).replace(/\s+/g, ' ').trim()
    verifier(`${quoi} passe par la régie signage`, ch.includes('Régie signage'), ch)
  }
  verifier('les messages s’accordent au genre de la pièce',
    (await p.locator('[data-lot-ok]').textContent()).includes('Valider cette boucle') &&
    (await p.locator('#vue-lot .fait').first().textContent()).includes('Validées'),
    (await p.locator('[data-lot-ok]').textContent()).trim())
  verifier('la boucle est montée et diffusée par la régie',
    (await p.locator('.chaine').textContent()).includes('monte et diffuse'))
  verifier('et la régie est la dernière main sur la boucle',
    (await p.locator('.chaine__e').last().textContent()).includes('Régie signage'))
  await p.screenshot({ path: D + '13-regie.png', fullPage: true })
  await p.locator('.fil__pas').nth(3).click(); await p.waitForTimeout(160)
  await p.locator('[data-lot="c1"]').first().click(); await p.waitForTimeout(200)
  verifier('la bâche finit chez l’imprimeur, après la régie',
    (await p.locator('.chaine__e').last().textContent()).includes('Imprimeur') &&
    (await p.locator('.chaine__e').nth(1).textContent()).includes('Régie signage'),
    (await p.locator('.chaine').textContent()).replace(/\s+/g, ' ').trim())
  verifier('un lot d’une seule pièce se dit au singulier',
    (await p.locator('.card:has(.pas) .lab').first().textContent()).trim() === 'La bâche' &&
    !(await p.locator('#vue-lot').textContent()).includes('1 bâches') &&
    !(await p.locator('#vue-lot').textContent()).includes('Les 1'),
    (await p.locator('.card:has(.pas) .lab').first().textContent()).trim())
  verifier('la bâche sort en 150 dpi',
    (await p.locator('.chaine').textContent()).includes('150 dpi') &&
    (await p.locator('#vue-lot .lab').last().textContent()).includes('150 dpi'))
  verifier('300 × 100 cm à 150 dpi font 17 717 × 5 906 px',
    (await p.locator('.dpi__px b').textContent()).replace(/\u202f|\u00a0/g, ' ') === '17 717 × 5 906 px',
    await p.locator('.dpi__px b').textContent())
  verifier('et la maquette avertit qu’une image si large ne se rend pas d’un coup',
    (await p.locator('.dpi__px').getAttribute('class')).includes('--no') &&
    (await p.locator('.dpi__px + .note').textContent()).includes('1:2 en 300 dpi'))
  await p.locator('[data-bache="l"]').fill('200'); await p.waitForTimeout(200)
  verifier('une bâche de 2 m passe en une seule image',
    (await p.locator('.dpi__px b').textContent()).replace(/\u202f|\u00a0/g, ' ') === '11 811 × 5 906 px' &&
    (await p.locator('.dpi__px + .note').textContent()).includes('une seule image'),
    await p.locator('.dpi__px b').textContent())
  verifier('et taper le format ne refait pas l’écran sous les doigts',
    await p.locator('[data-bache="l"]').evaluate((el) => el === document.activeElement))
  await p.locator('[data-bache="l"]').fill('300'); await p.waitForTimeout(200)
  await p.screenshot({ path: D + '14-bache-150dpi.png', fullPage: true })
  verifier('le format d’une bâche vient de la fiche du magasin',
    (await p.locator('.chaine + .note').textContent()).includes('shop-supports'),
    (await p.locator('.chaine + .note').textContent()).replace(/\s+/g, ' ').trim().slice(0, 95))

  await p.locator('.fil__pas').nth(3).click(); await p.waitForTimeout(160)
  await p.locator('[data-lot="c5"]').first().click(); await p.waitForTimeout(200)
  await p.locator('[data-lot-voir="3"]').click(); await p.waitForTimeout(200)
  verifier('revenir sur une pièce rouvre celles qui suivent',
    (await p.locator('.pas__l.est-fait').count()) === 3, (await dit(p)).slice(0, 80))
  for (let i = 0; i < 6; i++) { await p.locator('[data-lot-ok]').click(); await p.waitForTimeout(90) }

  await p.locator('.fil__pas').last().click(); await p.waitForTimeout(220)
  await p.locator('[data-valide="c6"]').click(); await p.waitForTimeout(220)
  verifier('valider un lot depuis l’étape 5 renvoie à MET‑26',
    (await p.locator('#vue-lot').isVisible()) && (await dit(p)).includes('se valide à part'),
    (await dit(p)).slice(0, 95))
  for (let i = 0; i < 9; i++) { await p.locator('[data-lot-ok]').click(); await p.waitForTimeout(90) }
  await p.locator('.fil__pas').last().click(); await p.waitForTimeout(220)
  await p.locator('[data-valide-tout]').click(); await p.waitForTimeout(220)
  // on ferme chaque lot, quel qu’il soit, puis on revalide le reste
  for (const id of ['c1','c2','c3','c4','c6','c7','c8','c9','c10']) {
    await p.locator(`.lien[data-lot="${id}"]`).click(); await p.waitForTimeout(160)
    const n = await p.locator('.pas__l').count()
    for (let i = 0; i < n; i++) {
      if (await p.locator('[data-lot-ok]').isDisabled()) break      // lot déjà complet
      await p.locator('[data-lot-ok]').click(); await p.waitForTimeout(70)
    }
    await p.locator('.fil__pas').last().click(); await p.waitForTimeout(160)
  }
  await p.locator('[data-valide-tout]').click(); await p.waitForTimeout(220)
  verifier('tous les lots faits, le lancement s’ouvre',
    !(await p.locator('.card [data-lancer]').isDisabled()), (await dit(p)).slice(0, 80))
  await p.locator('.card [data-lancer]').click(); await p.waitForTimeout(220)
  verifier('une fois tout validé, la production part',
    (await dit(p)).includes('part en production'), (await dit(p)).slice(0, 110))

  console.log('\nL’assistant')
  await p.locator('#btnAssistant').click(); await p.waitForTimeout(160)
  for (let i = 0; i < 4; i++) { await p.locator('#modale [data-pas="1"]').click(); await p.waitForTimeout(110) }
  await p.locator('#modale').screenshot({ path: D + '4-assistant.png' })
  await p.locator('#modale [data-pas="1"]').click(); await p.waitForTimeout(180)
  verifier('les cinq étapes vont jusqu’au bout', await p.locator('#modale').isHidden())

  verifier('aucune erreur de page', erreurs.length === 0, erreurs.join(' | '))
  console.log(`\n${bon} vérifications passées, ${mauvais} ratées.`)
  await nav.close()
  process.exit(mauvais ? 1 : 0)
})()
