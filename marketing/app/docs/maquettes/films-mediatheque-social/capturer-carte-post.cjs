// Maquette « le film de la médiathèque, repris dans le Social » (01/01/2027, Sam : « récupérer des morceaux de film dans
// la médiathèque et des illustrations dynamiques dans la médiathèque, pouvoir générer via la médiathèque des posts » et
// « que je puis générer dans le social des posts et des animations et des mini-films en fonction des films de la
// médiathèque »). Spec §9. RIEN N'EST CODÉ : l'après est posé dans l'écran réel, avec ses classes et ses styles.
//
// L'AVANT est l'écran en ligne (Marketing › Créer un post › Trooper), servi en local : base marketing_test, l'API Social
// réelle derrière le banc ../trooper-siege-tous-magasins/banc/router.php sur :8090, l'API du Marketing sur :8000
// (MAR_DEV_AUTH=1 MAR_DEV_USER_ID=1), `npx vite --port 5173` dans marketing/app.
//
//   node capturer.cjs
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const IMG = path.join(ICI, 'img')

async function ouvrir(b) {
  const p = await b.newPage({ viewport: { width: 1440, height: 2300 }, deviceScaleFactor: 2, locale: 'fr-BE' })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) })
  })
  await p.goto('http://127.0.0.1:5173/?ecran=social-post', { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '3', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 3; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__cartes')
  await p.waitForFunction(() => document.querySelectorAll('.tsg__visuel img').length >= 3
    && !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente'), null, { timeout: 120000 })
  await p.waitForTimeout(600)
  return p
}

// Ce que la maquette propose, posé dans les vraies cartes (mêmes classes, mêmes styles).
const APRES = (instants) => {
  const FILMS = [['cerise', 'Cerise au crayon · 4,0 s'], ['tarte', 'Tarte qui tremble · 4,0 s'],
    ['pomme', 'Pomme au crayon · 4,0 s'], ['biscuits', 'Biscuits qui tremblent · 4,0 s'],
    ['morceau', 'Lunch au bureau, morceau · 3,0 s']]
  const el = (html) => { const t = document.createElement('template'); t.innerHTML = html.trim()
    const n = t.content.firstChild; n.classList.add('mq'); n.dataset.neuf = '1'; return n }
  const style = document.createElement('style')
  style.textContent = `
    [data-neuf]{outline:2px solid #2E6E4E;outline-offset:2px;border-radius:8px}
    .mq .mq-bande{display:flex;gap:6px;flex-wrap:wrap}
    .mq .mq-bande button{padding:0;border:2px solid transparent;border-radius:6px;background:none;cursor:pointer;line-height:0}
    .mq .mq-bande button.is-on{border-color:var(--accent)}
    .mq .mq-bande img{width:52px;height:92px;object-fit:cover;border-radius:4px;display:block}
    .mq .mq-note{font-size:11.5px;color:var(--muted);margin-top:4px;display:block}`
  document.head.append(style)

  const cartes = [...document.querySelectorAll('.tsg__carte')]

  // --- Carte 1 : « Un post » — un instant du film devient le FOND du visuel. -------------------
  const c1 = cartes[0]
  const rang1 = [...c1.querySelectorAll('.tsg__rang')].find((r) => r.querySelector('small')?.textContent.trim() === 'Le post')
  if (rang1) {
    const seg = rang1.querySelector('.tsg__seg')
    ;[...seg.children].forEach((b) => b.classList.remove('is-on'))
    const film = document.createElement('button')
    film.type = 'button'; film.className = 'is-on'; film.textContent = 'Film'; film.dataset.neuf = '1'
    seg.append(film)
    seg.dataset.neuf = '1'
    rang1.after(el(`<div class="tsg__rang">
      <small>Le film</small>
      <div class="tsg__puces" role="group" aria-label="Un film de la médiathèque">
        ${FILMS.map(([id, nom], i) => `<button type="button" class="${i === 0 ? 'is-on' : ''}">${nom}</button>`).join('')}
        <button type="button">Dans la médiathèque…</button>
      </div>
      <span class="muted fpub__petit">Les mini-films, les illustrations animées et les morceaux de la médiathèque. Le film est un décor : s'il montre un produit, il ne sert pas de fond.</span>
    </div>`))
    const rangFilm = rang1.nextElementSibling
    rangFilm.after(el(`<div class="tsg__rang">
      <small>L'instant</small>
      <div class="mq-bande" role="group" aria-label="L’instant du film">
        ${instants.map((src, i) => `<button type="button" class="${i === 2 ? 'is-on' : ''}"><img src="${src}" alt=""></button>`).join('')}
      </div>
      <span class="mq-note">L'image choisie est déposée dans la médiathèque, étiquetée « image-de-film », avec son instant (2,4 s).</span>
    </div>`))
  }

  // --- Carte 2 : « Une animation » — le film glisse SOUS le dessin animé. ---------------------
  const c2 = cartes[1]
  const rang2 = [...c2.querySelectorAll('.tsg__rang')].find((r) => r.querySelector('small')?.textContent.trim() === 'Le post')
  if (rang2) {
    const seg = rang2.querySelector('.tsg__seg')
    const film = document.createElement('button')
    film.type = 'button'; film.textContent = 'Film'; film.dataset.neuf = '1'; seg.append(film)
    ;[...seg.children].forEach((b, i) => b.classList.toggle('is-on', i === 1))
    seg.dataset.neuf = '1'
    rang2.after(el(`<div class="tsg__rang">
      <small>Le décor</small>
      <span class="tsg__seg" role="group" aria-label="Le décor de l’animation">
        <button type="button">Aucun</button>
        <button type="button" class="is-on">Un film de la médiathèque</button>
      </span>
      <div class="tsg__puces" role="group" aria-label="Le film du décor" style="margin-top:6px">
        ${FILMS.map(([id, nom], i) => `<button type="button" class="${i === 1 ? 'is-on' : ''}">${nom}</button>`).join('')}
      </div>
      <span class="muted fpub__petit">Le film passe sous le dessin animé, comme la régie pose une vidéo sous un trait. En vidéo sur la Page Facebook ; Instagram garde la photo.</span>
    </div>`))
  }

  // --- Carte 3 : la règle, dite à l'écran. ---------------------------------------------------
  const c3 = cartes[2]
  const rang3 = [...c3.querySelectorAll('.tsg__rang')].find((r) => r.querySelector('small')?.textContent.trim() === 'Le post')
  if (rang3) {
    const seg = rang3.querySelector('.tsg__seg')
    const film = document.createElement('button')
    film.type = 'button'; film.textContent = 'Film'; film.disabled = true
    film.title = 'Aucun film de la médiathèque ne va avec ce produit'; film.dataset.neuf = '1'
    seg.append(film); seg.dataset.neuf = '1'
    rang3.after(el(`<div class="tsg__rang">
      <small>Le film</small>
      <span class="muted fpub__petit">Rien dans la médiathèque pour l'instant : un film se dépose depuis la régie (Marketing en magasin › Mini-films), ou s'y monte à partir de deux à quatre morceaux.</span>
    </div>`))
  }
}

;(async () => {
  const b = await chromium.launch()
  const p = await ouvrir(b)
  const cartes = p.locator('.tsg__cartes')
  // Les cartes sont très hautes : on garde le haut, là où tout se joue (le visuel et les réglages).
  const clip = async (nom) => {
    const r = await cartes.boundingBox()
    await p.screenshot({ path: path.join(ICI, nom), clip: { x: r.x, y: r.y, width: r.width, height: Math.min(r.height, 1180) } })
  }
  await clip('6-carte-post-avant.png')
  const instants = fs.readdirSync(IMG).filter((f) => /^instant-\d\.jpg$/.test(f)).sort()
    .map((f) => 'data:image/jpeg;base64,' + fs.readFileSync(path.join(IMG, f)).toString('base64'))
  await p.evaluate(APRES, instants)
  await p.waitForTimeout(400)
  await clip('7-carte-post-apres.png')
  console.log('ok')
  await b.close()
})()
