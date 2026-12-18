// Maquette « carte du post : changer les textes, placer le texte, photo ou animation » (18/12/2026, Sam devant
// Créer un post › Trooper : « 1. changer les textes 2. des templates de positionnement de texte 3. à ce niveau décider si le
// post est une photo ou une animation (templates d'animation) »). Rien n'est codé.
//
// L'AVANT est l'écran en ligne (Marketing › Créer un post › Trooper), servi en local : base marketing_test, l'API Social
// réelle derrière le banc ../trooper-siege-tous-magasins/banc/router.php (Troop simulé) sur :8090, l'API du Marketing sur
// :8000 (MAR_DEV_AUTH=1), `npx vite --port 5173` dans marketing/app.
// L'APRÈS pose dans cette même carte (mêmes classes, mêmes styles) les réglages proposés ; le visuel est celui du banc
// (banc/rendre.php : les briques du moteur) et l'animation, les MP4 de rendre-animations.cjs.
//
//   node capturer.cjs avant | apres | film | tout
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const MODE = process.argv[2] || 'tout'
const b64 = (f, t) => `data:${t};base64,` + fs.readFileSync(path.join(ICI, 'img', f)).toString('base64')

async function ouvrir(b, video) {
  const p = await b.newPage({ viewport: { width: 1440, height: 3200 }, deviceScaleFactor: video ? 1 : 2, locale: 'fr-BE',
    ...(video ? { viewport: { width: 1440, height: 1400 }, recordVideo: { dir: path.join(ICI, 'film-tmp'), size: { width: 1440, height: 1400 } } } : {}) })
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
  await p.waitForFunction(() => document.querySelectorAll('.tsg__visuel img').length >= 3 && !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente'), null, { timeout: 90000 })
  await p.waitForTimeout(500)
  return p
}

// Les réglages proposés, posés dans la première carte (Halle, en néerlandais). `etat` : { mode, pos, anim, langue }.
async function poser(p, etat, medias) {
  await p.evaluate(({ etat, medias }) => {
    const carte = document.querySelector('.tsg__carte')
    carte.querySelectorAll('.mq').forEach((e) => e.remove())
    const el = (html) => { const t = document.createElement('template'); t.innerHTML = html.trim(); const n = t.content.firstChild; n.classList.add('mq'); return n }
    const seg = (items, on, aria) => `<span class="tsg__seg" role="group" aria-label="${aria}">${items.map(([id, nom, off]) =>
      `<button type="button" data-v="${id}" class="${id === on ? 'is-on' : ''}" ${off ? 'disabled title="' + off + '"' : ''}>${nom}</button>`).join('')}</span>`
    const style = el(`<style>
      .mq.tsg__rang .tsg__seg { flex: 1 1 100% }
      .mq .tsg__puces button.is-off { opacity: .45; cursor: default }
      .mq.tsg__ph .champ { display: grid; grid-template-columns: 58px 1fr; align-items: center; gap: 6px; margin-top: 6px }
      .mq.tsg__ph .champ small { font-size: 11.5px; color: var(--muted) }
      .mq.tsg__ph .champ input { font: inherit; font-size: 12px; border: 1px solid var(--line); border-radius: 6px; padding: 4px 7px; width: 100%; box-sizing: border-box; color: var(--ink); background: #fff; min-width: 0 }
      .mq.tsg__ph .champ input.is-change { border-color: var(--accent) }
      .mq.tsg__ph .h .tsg__seg { flex: 0 0 96px; margin-left: auto }
      .mq.tsg__ph .h .tsg__seg button { padding: 3px 10px }
      .tsg__visuel video { display: block; width: 100%; height: 100%; object-fit: cover }
    </style>`)
    carte.appendChild(style)
    // 1. Le visuel : la photo du banc, ou l'animation qui tourne.
    const v = carte.querySelector('.tsg__visuel')
    v.innerHTML = etat.mode === 'animation'
      ? `<video src="${medias.video}" autoplay muted loop playsinline></video>`
      : `<img src="${medias.image}" alt="">`
    const mises = carte.querySelector('.tsg__mises')
    // 2. Photo ou animation, au-dessus de la mise en page.
    mises.before(el(`<div class="tsg__rang"><small>Le post</small>${seg([['photo', 'Photo'], ['animation', 'Animation']], etat.mode, 'Photo ou animation')}</div>`))
    if (etat.mode === 'animation') {
      const anims = [['entree', 'Le texte entre'], ['zoom', 'Zoom sur le produit'], ['prix', 'Le prix apparaît'], ['defile', 'Les produits défilent']]
      mises.before(el(`<div class="tsg__rang"><small>Animation · 6 à 8 s, en vidéo sur la Page</small><div class="tsg__puces">${anims.map(([id, nom]) =>
        `<button type="button" class="${id === etat.anim ? 'is-on' : id === 'defile' ? 'is-off' : ''}"${id === 'defile' && etat.anim !== 'defile' ? ' title="Avec « Plusieurs d’une catégorie »"' : ''}>${nom}</button>`).join('')}</div></div>`))
      // Le défilement montre plusieurs produits : « Plusieurs d'une catégorie » (les trois bûches du banc).
      if (etat.anim === 'defile') carte.querySelectorAll('[aria-label="Un produit ou plusieurs"] button').forEach((x, i) => x.classList.toggle('is-on', i === 1))
    }
    // 3. La place du texte, sous la mise en page.
    mises.after(el(`<div class="tsg__rang"><small>Le texte</small>${seg([['haut', 'En haut'], ['gauche', 'À gauche'], ['bas', 'En bas']], etat.pos, 'Place du texte')}</div>`))
    // 4. Les textes du visuel, sous le fond : ceux de Trooper, à changer ; FR ou NL selon la Page regardée.
    const T = {
      nl: { accroche: 'Vandaag in de etalage', titre: 'Kerststronk chocolade', bandeau: 'In de etalage · open 7u00-19u00', pied: 'Auguste Demaeghtlaan 227 · 1500 Halle' },
      fr: { accroche: 'Aujourd’hui en vitrine', titre: 'Bûche chocolat', bandeau: 'En vitrine · ouvert de 7 h à 19 h', pied: 'Auguste Demaeghtlaan 227 · 1500 Halle' },
    }[etat.langue]
    const champ = (id, nom, max) => `<label class="champ"><small>${nom}</small><input value="${T[id]}" maxlength="${max}" class="${etat.change === id ? 'is-change' : ''}"></label>`
    carte.querySelector('.tsg__fonds').after(el(`<div class="tsg__ph">
      <div class="h"><small>Les textes du visuel</small>${seg([['fr', 'FR'], ['nl', 'NL']], etat.langue, 'Langue')}</div>
      ${champ('accroche', 'Accroche', 40)}${champ('titre', 'Titre', 45)}${champ('bandeau', 'Bandeau', 48)}${champ('pied', 'Pied', 60)}
      <div class="n"><span>${etat.change ? 'Titre changé : le visuel se redessine' : 'Les textes de Trooper ; tu peux les changer'}</span><span>NL pour Halle</span></div>
    </div>`))
  }, { etat, medias })
  await p.waitForTimeout(400)
}

;(async () => {
  const b = await chromium.launch()
  if (MODE === 'avant' || MODE === 'tout') {
    const p = await ouvrir(b)
    await p.screenshot({ path: path.join(ICI, 'avant-1-cartes.png'), fullPage: true })
    await p.locator('.tsg__carte').first().screenshot({ path: path.join(ICI, 'avant-2-carte.png') })
    await p.close()
  }
  if (MODE === 'apres' || MODE === 'tout') {
    const p = await ouvrir(b)
    const carte = p.locator('.tsg__carte').first()
    const image = (pos) => ({ image: b64(`texte-${pos}.jpg`, 'image/jpeg') })
    await poser(p, { mode: 'photo', pos: 'haut', langue: 'nl', change: 'titre' }, image('haut'))
    await carte.screenshot({ path: path.join(ICI, 'apres-1-textes.png') })
    await poser(p, { mode: 'photo', pos: 'gauche', langue: 'nl' }, image('gauche'))
    await carte.screenshot({ path: path.join(ICI, 'apres-2-gauche.png') })
    await poser(p, { mode: 'photo', pos: 'bas', langue: 'nl' }, image('bas'))
    await carte.screenshot({ path: path.join(ICI, 'apres-3-bas.png') })
    // L'animation : l'image arrêtée à 5 s pour la capture.
    await poser(p, { mode: 'animation', pos: 'haut', anim: 'prix', langue: 'nl' }, { video: b64('anim-prix.mp4', 'video/mp4') })
    await p.evaluate(() => new Promise((r) => { const v = document.querySelector('.tsg__visuel video'); v.pause(); v.currentTime = 5; v.onseeked = r }))
    await carte.screenshot({ path: path.join(ICI, 'apres-4-animation.png') })
    await p.close()
  }
  if (MODE === 'film' || MODE === 'tout') {
    // La carte en Animation, les quatre modèles l'un après l'autre (vidéo de l'écran, en MP4).
    const p = await ouvrir(b, true)
    const carte = p.locator('.tsg__carte').first()
    for (const anim of ['entree', 'zoom', 'prix', 'defile']) {
      await poser(p, { mode: 'animation', pos: 'haut', anim, langue: 'nl' }, { video: b64(`anim-${anim}.mp4`, 'video/mp4') })
      await carte.evaluate((c) => c.scrollIntoView({ block: 'start' }))
      await p.waitForTimeout(anim === 'defile' ? 8200 : 6200)
    }
    const v = p.video()
    await p.close()
    const webm = await v.path()
    const box = { x: 0, y: 0 }
    require('child_process').execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-i', webm, '-c:v', 'libx264', '-crf', '22', '-pix_fmt', 'yuv420p',
      '-movflags', '+faststart', path.join(ICI, 'apres-5-animations.mp4')])
    fs.rmSync(path.join(ICI, 'film-tmp'), { recursive: true, force: true })
  }
  await b.close()
})()
