// Maquette « Créer et copier une campagne publicitaire, avec le Community manager » (01/01/2027, demande de Sam).
// Rien n'est codé.
//
// L'AVANT est fait des écrans RÉELS du Marketing, servis en local :
//   - `npx vite` (5173) dans marketing/app ;
//   - l'API Social (php -S 127.0.0.1:8090 -t public dans api/social, SOCIAL_SANS_CONNEXION=1), relayée ici
//     sous /marketing/social, sur une base MariaDB de test montée par la recette (bin/tests.php, 1281 ok).
//   - le réseau vient de la VRAIE API TF Buddy (GET /public/shops) : Halle, Corbais, Sombreffe, Gosselies ;
//   - les campagnes de l'agence sont posées avec leurs NOMS et DÉPENSES réels, lus chez Meta le 01/01/2027.
//
//   node capturer.cjs avant | apres | planche | tout
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')

const ICI = __dirname
const MKT = 'http://127.0.0.1:5173/'
const MODE = process.argv[2] || 'tout'

async function relaisSocial(p) {
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search, {
      method: r.request().method(), headers: { 'content-type': 'application/json' }, body: r.request().postData() || undefined,
    })
    await r.fulfill({ status: res.status, headers: { 'content-type': res.headers.get('content-type') || 'application/json' }, body: Buffer.from(await res.arrayBuffer()) })
  })
}

async function page(b, h = 1100) {
  const p = await b.newPage({ viewport: { width: 1440, height: h }, deviceScaleFactor: 2 })
  await relaisSocial(p)
  return p
}

const { CSS, ECRANS } = require('./mk.cjs')
const PORTRAIT = 'data:image/svg+xml;base64,' + fs.readFileSync(path.join(ICI, 'img/cm-neutre.svg')).toString('base64')

// Pose la maquette DANS la vraie page : même rail, même en-tête, même fil des étapes.
async function poser(p, cle, etape) {
  await p.evaluate(({ css, html, etape }) => {
    const st = document.createElement('style'); st.textContent = css; document.head.appendChild(st)
    const corps = document.querySelector('.npub__corps')
    if (corps) { corps.innerHTML = '<div class="npub__col" style="max-width:none">' + html + '</div>' }
    // le fil des étapes : l'entrée est avant l'étape 1
    document.querySelectorAll('.npub__etapes li, .npub__fil li, nav li').forEach((li, i) => {
      li.classList.toggle('is-on', i === etape - 1)
    })
  }, { css: CSS, html: ECRANS[cle].replace('__PORTRAIT__', PORTRAIT), etape })
  await p.waitForTimeout(350)
}

async function apres(b) {
  const ecrans = [['options', '3-apres-trois-options.png', 1, 1180],
                  ['reprendre', '4-apres-reprendre.png', 1, 1240],
                  ['agent', '5-apres-community-manager.png', 1, 1100],
                  ['creee', '6-apres-creee-en-pause.png', 1, 1140]]
  for (const [cle, fichier, etape, h] of ecrans) {
    const p = await page(b, h)
    await p.goto(MKT + '?ecran=social-ads&new=1', { waitUntil: 'networkidle' })
    await p.waitForTimeout(1200)
    await poser(p, cle, etape)
    await p.screenshot({ path: path.join(ICI, fichier), fullPage: false })
    console.log(fichier)
    await p.close()
  }
}


async function planche(b) {
  const img = (f) => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f)).toString('base64')
  const vue = (f, t, sous) => `<figure><img src="${img(f)}"><figcaption><b>${t}</b><span>${sous}</span></figcaption></figure>`
  const html = `<!doctype html><meta charset=utf-8><style>
    body{margin:0;background:#EFEAE2;font:14px/1.45 ui-sans-serif,system-ui,sans-serif;color:#1c1a17;padding:30px}
    h1{font-size:21px;margin:0 0 4px}
    p.intro{margin:0 0 26px;color:#6e675e;font-size:13.5px}
    h2{font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#6e675e;margin:26px 0 12px;font-weight:600}
    .r{display:grid;grid-template-columns:1fr 1fr;gap:18px}
    .r3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:18px}
    figure{margin:0}
    img{width:100%;display:block;border:1px solid #d9d2c8;border-radius:10px;background:#fff}
    figcaption{margin-top:8px;font-size:12.5px;line-height:1.4}
    figcaption b{display:block}
    figcaption span{color:#6e675e}
  </style>
  <h1>Créer et copier une campagne publicitaire, avec le Community manager</h1>
  <p class="intro">Maquette du 1<sup>er</sup> janvier 2027 — rien n’est codé. L’avant est l’écran réel, servi en local ; l’après pose la proposition dans cette même page.</p>
  <h2>Avant — ce que l’écran fait aujourd’hui</h2>
  <div class="r">
    ${vue('1-avant-publicites.png', 'Publicités Meta', 'Les dix campagnes de l’agence, en złotys, « compte publicitaire impayé ». Aucune ne se duplique.')}
    ${vue('2-avant-assistant.png', 'Nouvelle publicité · étape 1', '« Repartir d’une pub existante » → « Aucune pub créée ici » : la liste ignore les campagnes de l’agence.')}
  </div>
  <h2>Après — la proposition</h2>
  <div class="r3">
    ${vue('3-apres-trois-options.png', '1 · Par quoi commencez-vous ?', 'Pour un magasin, plusieurs, ou la marque ; puis trois chemins.')}
    ${vue('4-apres-reprendre.png', '2 · Reprendre une campagne', 'Celles de l’agence deviennent reprenables. Ce que Meta ne rend pas est écrit en rouge.')}
    ${vue('5-apres-community-manager.png', '3 · Avec le Community manager', 'MET-26 pose une question à la fois et remplit l’assistant.')}
  </div>
  <h2>Après — ce que l’agent rend</h2>
  <div class="r">
    ${vue('6-apres-creee-en-pause.png', '4 · C’est créé, en pause', 'Choix de Sam : l’agent crée chez Meta, en pause. C’est le siège qui réveille.')}
    <div></div>
  </div>`
  const p = await b.newPage({ viewport: { width: 1700, height: 1200 }, deviceScaleFactor: 1.5 })
  await p.setContent(html, { waitUntil: 'networkidle' })
  await p.screenshot({ path: path.join(ICI, 'planche.png'), fullPage: true })
  console.log('planche.png')
  await p.close()
}

async function avant(b) {
  // 1 · l'écran Publicités, avec les campagnes récupérées de Meta
  let p = await page(b, 1180)
  await p.goto(MKT + '?ecran=social-ads', { waitUntil: 'networkidle' })
  await p.waitForTimeout(1500)
  await p.screenshot({ path: path.join(ICI, '1-avant-publicites.png'), fullPage: false })
  console.log('1-avant-publicites.png')

  // 2 · l'assistant « Nouvelle publicité », étape 1 : « Repartir d'une pub existante »
  await p.goto(MKT + '?ecran=social-ads&new=1', { waitUntil: 'networkidle' })
  await p.waitForTimeout(1500)
  await p.screenshot({ path: path.join(ICI, '2-avant-assistant.png'), fullPage: false })
  console.log('2-avant-assistant.png')
  await p.close()
}

;(async () => {
  const b = await chromium.launch()
  if (MODE === 'avant' || MODE === 'tout') await avant(b)
  if (MODE === 'apres' || MODE === 'tout') await apres(b)
  if (MODE === 'planche' || MODE === 'tout') await planche(b)
  await b.close()
})()
