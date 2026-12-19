// Les quatre modèles d'animation de la maquette (18/12/2026) : le visuel du moteur (img/texte-haut.svg, img/defile-haut.svg,
// dessinés par banc/rendre.php), ses éléments animés par CSS, rendus image par image dans Chromium puis en MP4 H.264
// 1080 × 1350 (4:5, le format du post), 30 i/s. Plus une bande de quatre instants par modèle (img/instant-*.jpg).
//   node rendre-animations.cjs            (SEUL=prix pour un modèle)
const { chromium } = require('playwright')
const { spawn } = require('child_process')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const IMG = path.join(ICI, 'img')
const W = 1080, H = 1350, FPS = 30
const E = 'cubic-bezier(.2,.7,.2,1)'
// Un modèle : son dessin, sa durée, ses règles CSS (les animations sont pilotées à l'image près, voir plus bas).
const MODELES = {
  entree: { svg: 'texte-haut.svg', duree: 6, css: `
    #accroche { animation: monte .7s ${E} .3s both }
    #titre { animation: monte .8s ${E} .7s both }
    .prix { animation: pop .5s cubic-bezier(.3,1.6,.5,1) 1.8s both }
    #bandeau { animation: monte .6s ${E} 2.3s both }` },
  zoom: { svg: 'texte-haut.svg', duree: 7, css: `
    .photo { transform-box: fill-box; transform-origin: center; animation: zoom 6.5s ${E} 0s both }
    #accroche, #titre { animation: parait .8s ease 1s both }
    .prix { animation: pop .5s cubic-bezier(.3,1.6,.5,1) 2.6s both }
    #bandeau { animation: parait .6s ease 3s both }` },
  prix: { svg: 'texte-haut.svg', duree: 6, css: `
    .prix { animation: pop .6s cubic-bezier(.3,1.6,.5,1) 1s both, battement .6s ease 3s 1, battement2 .6s ease 4.8s 1 }` },
  defile: { svg: 'defile-haut.svg', duree: 8, css: `
    #produit0 { animation: passe1 8s linear 0s both }
    #produit1 { animation: passe2 8s linear 0s both }
    #produit2 { animation: passe3 8s linear 0s both }` },
}
// Les polices de la marque, celles que rsvg-convert reçoit (api/social/public/fonts), sous les noms du dessin.
const POLICES = path.join(ICI, '../../../api/social/public/fonts')
const police = (nom, f) => `@font-face { font-family: '${nom}'; src: url(data:font/${f.endsWith('otf') ? 'otf' : 'ttf'};base64,${fs.readFileSync(path.join(POLICES, f)).toString('base64')}) }`
const FONTES = [['GC VANK', 'GC_Vank.ttf'], ['Gotham Light', 'Gotham_Light.otf'], ['Gotham Medium', 'Gotham_Medium.otf'],
  ['Playwrite DE VA Light', 'PlaywriteDEVA-Light.ttf']].map(([n, f]) => police(n, f)).join('\n')
const IMAGES_CLES = `
  @keyframes monte { from { opacity: 0; transform: translateY(40px) } to { opacity: 1; transform: none } }
  @keyframes parait { from { opacity: 0 } to { opacity: 1 } }
  @keyframes pop { 0% { opacity: 0; transform: scale(0) } 100% { opacity: 1; transform: scale(1) } }
  @keyframes battement { 50% { transform: scale(1.12) } }
  @keyframes battement2 { 50% { transform: scale(1.12) } }
  @keyframes zoom { from { transform: scale(1.3) } to { transform: scale(1) } }
  /* Trois produits, 8 s : chacun entre par la droite, reste, sort par la gauche (2,67 s chacun). */
  @keyframes passe1 { 0%, 28% { transform: none; opacity: 1 } 33.3%, 100% { transform: translateX(-1080px); opacity: 1 } }
  @keyframes passe2 { 0%, 28% { transform: translateX(1080px) } 33.3%, 61.6% { transform: none } 66.6%, 100% { transform: translateX(-1080px) } }
  @keyframes passe3 { 0%, 61.6% { transform: translateX(1080px) } 66.6%, 100% { transform: none } }`

async function rendre(b, nom, m) {
  const svg = fs.readFileSync(path.join(IMG, m.svg), 'utf8').replace(/^<\?xml[^>]*>\s*/, '')
  const p = await b.newPage({ viewport: { width: W, height: H }, deviceScaleFactor: 1 })
  await p.setContent(`<!DOCTYPE html><html><head><style>html,body{margin:0;background:#fff}svg{display:block}
    ${FONTES} ${IMAGES_CLES} ${m.css} * { animation-play-state: paused !important }</style></head><body>${svg}</body></html>`)
  await p.evaluate(async () => { await Promise.all([...document.fonts].map((f) => f.load())); await document.fonts.ready })
  const t = async (s) => {
    await p.evaluate((ms) => { for (const a of document.getAnimations()) a.currentTime = ms }, s * 1000)
    await p.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))))
  }
  const sortie = path.join(IMG, `anim-${nom}.mp4`)
  const ff = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(FPS), '-i', '-',
    '-vf', 'format=yuv420p', '-c:v', 'libx264', '-preset', 'slow', '-crf', '20', '-maxrate', '4M', '-bufsize', '8M',
    '-r', String(FPS), '-movflags', '+faststart', sortie], { stdio: ['pipe', 'inherit', 'inherit'] })
  const n = Math.round(m.duree * FPS)
  for (let i = 0; i < n; i++) {
    await t(i / FPS)
    const img = await p.screenshot({ type: 'png' })
    if (!ff.stdin.write(img)) await new Promise((r) => ff.stdin.once('drain', r))
  }
  ff.stdin.end()
  await new Promise((r) => ff.on('close', r))
  // La bande : quatre instants, pour la planche.
  const instants = { entree: [0.5, 1.1, 2.0, 5], zoom: [0.2, 1.4, 3, 6.5], prix: [0.6, 1.3, 3.3, 5.5], defile: [1.2, 2.75, 4.5, 7] }[nom]
  for (const [k, s] of instants.entries()) { await t(s); await p.screenshot({ path: path.join(IMG, `instant-${nom}-${k}.jpg`), type: 'jpeg', quality: 88 }) }
  await p.close()
  console.log(sortie, n, 'images')
}
;(async () => {
  const b = await chromium.launch()
  for (const [nom, m] of Object.entries(MODELES)) if (!process.env.SEUL || process.env.SEUL === nom) await rendre(b, nom, m)
  await b.close()
})()
