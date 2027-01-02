// Maquette « Le marketing par le calendrier de l'année » (01/01/2027, demande de Sam). Rien n'est codé.
//
// L'AVANT est fait des écrans RÉELS du Marketing (`npx vite` dans marketing/app, port 5173). Le module n'a pas de
// base ici : ses routes répondent vide, par interception. On voit donc la vraie coque, le vrai rail et le vrai
// calendrier — sans données. C'est assumé : ce qui est montré, c'est la STRUCTURE, pas le contenu.
//
// L'APRÈS est posé DANS cette même page : même rail (réécrit), même en-tête, mêmes styles.
//
//   node capturer.cjs avant | apres | planche | tout
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')

const ICI = __dirname
const DEPOT = path.resolve(ICI, '../../../../..')
const MKT = 'http://127.0.0.1:5173/'
const MODE = process.argv[2] || 'tout'
const L = 1440

const { CSS, ECRANS, RAIL_APRES } = require('./mk.cjs')

// Les portraits réels des postes de Troop (trooper/public/trooper/metiers/).
const portrait = (f) => 'data:image/svg+xml;base64,' + fs.readFileSync(path.join(DEPOT, 'trooper/public/trooper/metiers', f)).toString('base64')
const MKT22 = portrait('trooper_M04-direction_MET-22_specialiste-marketing_H3-neutre.svg')
const CM26 = portrait('trooper_M04-direction_MET-26_community-manager_H3-neutre.svg')

const SESSION = { authenticated: true, via: 'dev', label: 'L’Atelier By', role: 'BRAND_ADMIN', portails: [] }
const VIDE = (p) =>
  /\/session$/.test(p) ? SESSION
  : /\/google$/.test(p) ? { reputation: { reseau: null, boutiques: [] }, fiches: [], avis: [] }
  : /\/social\/state$/.test(p) ? { posts: [], ads: [], shops: [], brand: { name: 'L’Atelier By', langs: ['fr', 'nl'] } }
  : /calendriers$/.test(p) ? { posts: [], newsletters: [] }
  : /references$/.test(p) ? { shops: [], levers: [], types: [], kpis: [] }
  : /campaigns$|brands$/.test(p) ? []
  : {}

async function page(b, h = 1000) {
  const p = await b.newPage({ viewport: { width: L, height: h }, deviceScaleFactor: 2 })
  await p.route('**/api/v1/**', (r) =>
    r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(VIDE(new URL(r.request().url()).pathname)) }))

  return p
}

/** Pose la feuille de la maquette, réécrit le rail et le titre, remplace le corps de la page. */
async function poser(p, cle, { rail, titre, sousTitre, actif }) {
  await p.evaluate(({ css, html, rail, titre, sousTitre, actif }) => {
    const st = document.createElement('style'); st.textContent = css; document.head.appendChild(st)

    // ── le rail : on garde les VRAIES entrées (leur icône, leur style) et on les range autrement
    const groupes = [...document.querySelectorAll('.sidebar__group')]
    if (groupes.length && rail) {
      const parNom = new Map()
      for (const it of document.querySelectorAll('.sidebar__item')) {
        const t = (it.querySelector('.sidebar__item-label')?.textContent || '').trim()
        if (t && !parNom.has(t)) parNom.set(t, it)
      }
      const manquants = []
      const neufs = rail.map(([libelle, items]) => {
        const g = document.createElement('div')
        g.className = 'sidebar__group'
        const tete = document.createElement('div')
        tete.className = 'sidebar__group-label'
        tete.textContent = libelle
        g.appendChild(tete)
        for (const [nom, source] of items) {
          const base = parNom.get(source)
          if (!base) { manquants.push(source); continue }
          const e = base.cloneNode(true)
          e.querySelector('.sidebar__item-label').textContent = nom
          e.className = 'sidebar__item' + (nom === actif ? ' is-active' : '')
          g.appendChild(e)
        }

        return g
      })
      const parent = groupes[0].parentElement
      for (const g of groupes) g.remove()
      for (const g of neufs) parent.appendChild(g)
      if (manquants.length) console.warn('entrées du rail introuvables : ' + manquants.join(', '))
    }

    // ── l'en-tête
    const t = document.querySelector('.topbar__titre')
    if (t && titre) {
      const h1 = t.querySelector('h1')
      if (h1) h1.textContent = titre
      const kick = t.querySelector('span, p, div')
      if (kick && kick !== h1 && sousTitre) kick.textContent = sousTitre
    }

    // ── le corps
    const corps = document.querySelector('main.app__body')
    if (corps) corps.innerHTML = '<div class="mc">' + html + '</div>'
  }, { css: CSS, html: ECRANS[cle].replaceAll('__PORTRAIT_MKT__', MKT22).replaceAll('__PORTRAIT_CM__', CM26), rail, titre, sousTitre, actif })
  await p.waitForTimeout(400)
}

// [clé de l'écran, fichier, titre, sur-titre, hauteur, entrée allumée du rail]
const APRES = [
  ['annee', '3-apres-annee.png', 'Calendrier de l’année', 'VUE RÉSEAU', 960, 'Calendrier de l’année'],
  ['trimestre', '4-apres-campagne-du-trimestre.png', 'Campagne commerciale', 'HIVER 2026 – 2027', 1240, 'Campagne commerciale'],
  ['agent', '5-apres-agent-pose-le-trimestre.png', 'Poser le trimestre', 'COMMUNITY MANAGER', 1010, 'Campagne commerciale'],
  ['operation', '6-apres-une-operation.png', 'Galette des rois', 'OPÉRATION · HIVER 26‑27 · S7', 1010, 'Opérations'],
  ['lot', '7-apres-le-lot.png', 'Lots à valider', 'OPÉRATION · GALETTE DES ROIS', 940, 'Lots à valider'],
  ['retour', '8-apres-retour-par-operation.png', 'Retour par opération', 'OPÉRATION · GALETTE DES ROIS', 940, 'Retour par opération'],
  ['agents', '9-apres-qui-fait-quoi.png', 'Agents IA & droits', 'ADMINISTRATION', 1000, 'Agents IA & droits'],
]

async function avant(b) {
  for (const [ecran, fichier, h] of [['calendar', '1-avant-calendrier-marketing.png', 1000], ['social-cal', '2-avant-calendrier-editorial.png', 1000]]) {
    const p = await page(b, h)
    await p.goto(MKT + '?ecran=' + ecran, { waitUntil: 'load' })
    await p.waitForTimeout(2200)
    await p.screenshot({ path: path.join(ICI, fichier) })
    await p.close()
    console.log('avant  ·', fichier)
  }
}

async function apres(b) {
  for (const [cle, fichier, titre, sousTitre, h, actif] of APRES) {
    const p = await page(b, h)
    await p.goto(MKT + '?ecran=calendar', { waitUntil: 'load' })
    await p.waitForTimeout(1800)
    await poser(p, cle, { rail: RAIL_APRES, titre, sousTitre, actif })
    await p.screenshot({ path: path.join(ICI, fichier) })
    await p.close()
    console.log('après  ·', fichier)
  }
}

/** La planche : l'avant et l'après côte à côte, à la même échelle. */
async function planche(b) {
  const fichiers = ['1-avant-calendrier-marketing.png', '3-apres-annee.png', '4-apres-campagne-du-trimestre.png', '6-apres-une-operation.png']
  const titres = ['AVANT · Calendrier marketing (2 mois, ce qui est déjà prévu)', 'APRÈS · L’année, quatre trimestres',
    'APRÈS · La campagne du trimestre, le chef d’orchestre', 'APRÈS · Une opération, la même structure pour toutes']
  const imgs = fichiers.map((f) => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f)).toString('base64'))
  const p = await b.newPage({ viewport: { width: 2000, height: 1400 }, deviceScaleFactor: 1 })
  await p.setContent(`<!doctype html><meta charset="utf-8"><style>
    body{margin:0;background:#faf7f2;font:13px/1.4 system-ui,sans-serif;color:#1c1a17}
    .g{display:grid;grid-template-columns:1fr 1fr;gap:26px;padding:26px}
    figure{margin:0}
    figcaption{font-size:13px;color:#5c5852;padding:0 0 8px;letter-spacing:.01em}
    img{width:100%;display:block;border:1px solid #e6e0d8;border-radius:10px}
  </style><div class="g">${imgs.map((s, i) => `<figure><figcaption>${titres[i]}</figcaption><img src="${s}"></figure>`).join('')}</div>`)
  await p.waitForTimeout(500)
  await p.screenshot({ path: path.join(ICI, 'planche.png'), fullPage: true })
  await p.close()
  console.log('planche · planche.png')
}

;(async () => {
  const b = await chromium.launch()
  if (MODE === 'avant' || MODE === 'tout') await avant(b)
  if (MODE === 'apres' || MODE === 'tout') await apres(b)
  if (MODE === 'planche' || MODE === 'tout') await planche(b)
  await b.close()
})()
