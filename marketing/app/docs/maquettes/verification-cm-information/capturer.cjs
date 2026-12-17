// Maquette « La vérification du community manager de la marque, pour information » (17/12/2026, Sam : « faire le même
// pour l'agent community manager de marque (les mêmes adaptations) », après la charte de l'Assistant IA du dashboard,
// panel/docs/maquettes/cm-charte-information). Les vrais composants (src/views/social/VerificationCm.tsx) sur un banc
// (banc/index.html, servi par `npx vite` à la racine de marketing/app), l'API simulée ici. Le cas : le post de Corbais.
//
//   node capturer.cjs avant    l'écran tel qu'il est (le community manager ne connaît pas la fiche du magasin)
//   node capturer.cjs apres    la maquette : les mêmes écrans, retouchés dans le navigateur
//   node capturer.cjs code     après le code : les écrans tels que le code les rend, sans retouche
//   node capturer.cjs planche  avant | après, côte à côte
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const MODE = process.argv[2] || 'avant'
const BANC = 'http://127.0.0.1:5173/docs/maquettes/verification-cm-information/banc/index.html'

const TEXTE = 'Les bûches sont disponibles en magasin dès vendredi 18 décembre. Chocolat, praliné & noisettes ou cheesecake & fruits des bois - passion : trois bûches pour 4 à 6 personnes, à 24,90 € chacune. Nous vous accueillons chez nous, Grand Route 20, 1435 Corbais, de 6h00 à 18h30 🍐'
const SANS_ADRESSE = 'Les bûches sont disponibles en magasin dès vendredi 18 décembre. Chocolat, praliné & noisettes ou cheesecake & fruits des bois - passion : trois bûches pour 4 à 6 personnes, à 24,90 € chacune. Nous vous accueillons chez nous 🍐'
const avant = MODE === 'avant'
const C = (cle, libelle, ok, gravite, detail) => ({ cle, libelle, ok, gravite: ok === true ? null : gravite, detail })
const CONTROLES = [
  C('logo', 'Logo et couleurs de la marque', true, null, 'Visuel composé au gabarit de la marque : logo et couleurs en place.'),
  C('typo', 'Typographies de la charte', true, null, 'Typographies du gabarit de la marque.'),
  C('prix', 'Prix et promotions dans les règles du réseau', true, null, '24,90 € : le prix des trois bûches au catalogue (TF Buddy).'),
  C('dates', 'Dates et gammes en vente', true, null, 'Dans la période de la gamme « Fêtes de fin d’année » (jusqu’au 15/01).'),
  C('langue', 'Langue de la Page', true, null, 'Page de Corbais : français. Le texte est en français.'),
  C('photo', 'Photo nette et bien cadrée', false, 'mineure', 'Image 960 × 1200 px : 1080 px de côté au moins.'),
  avant
    ? C('ton', 'Ton et orthographe', false, 'majeure', 'L’adresse et les heures d’ouverture (Grand Route 20, 1435 Corbais, de 6h00 à 18h30) ne peuvent pas être vérifiées : à retirer.')
    : C('ton', 'Ton et orthographe', true, null, 'Vouvoiement, ton de la marque. Adresse et heures conformes à la fiche du magasin (Grand Route 20, 1435 Corbais · 6h00 – 18h30).'),
  C('liens', 'Pas de lien ni de mention externe', true, null, 'Aucun lien ni mention.'),
]
const MISSION = {
  id: 41, postId: 'troop-20261217-corbais', declencheur: 'emission', source: 'trooper', etat: 'faite', verdict: 'a_corriger',
  gravite: avant ? 'majeure' : 'mineure', points: avant ? 2 : 1, controles: CONTROLES,
  correction: avant
    ? { texte: SANS_ADRESSE, texteNl: '', raisons: ['Adresse et heures retirées : elles ne peuvent pas être vérifiées.'], avant: { texte: TEXTE, texteNl: '' } }
    : null,
  resume: avant
    ? 'J’ai relu ce post à son émission. 2 points à corriger avant de le publier : photo nette et bien cadrée ; ton et orthographe. Je vous propose le texte corrigé ci-dessous.'
    : 'J’ai relu ce post à son émission, avec la fiche du magasin. Un point signalé, à votre appréciation : photo nette et bien cadrée.',
  ia: 'claude', suite: null, suiteLe: null, suitePar: null, erreur: null, demandeLe: '2026-12-17 09:12:00', faiteLe: '2026-12-17 09:13:00',
}
const VUE = { post: { id: MISSION.postId, source: 'trooper', enPortee: true, existe: true, aJour: true }, verification: MISSION, enCours: false,
  missions: [MISSION], prochainePasse: '2026-12-21 08:00', mode: 'conseiller', ia: true }
const LIBELLES = Object.fromEntries(CONTROLES.map((c) => [c.cle, c.libelle]))
const REGLAGES = { reglages: { emission: true, hebdo: true, jour: 1, heure: '08:00', portee: { trooper: true, siege: true, franchise: false },
  mode: 'conseiller', controles: Object.fromEntries(CONTROLES.map((c) => [c.cle, true])), rapport: true, adresses: ['marketing@atelierby.be'] },
  controles: LIBELLES, prochainePasse: '2026-12-21 08:00', dernierePasse: { le: '2026-12-14 08:00', posts: 9, aCorriger: 2, jusqua: '2026-12-28' }, ia: true, mail: true,
  qui: 'Trooper · community manager de la marque' }
const L = (postId, date, heure, titre, page, verdict, gravite, motifs, premier) => ({ postId, date, heure, statut: 'Programmé', titre, page, image: null, source: 'trooper',
  verdict, gravite, points: motifs.length, controles: 8, motifs, premier, correction: verdict !== 'conforme' && avant, suite: null, suiteLe: null, declencheur: 'emission' })
const SEMAINE = { du: '2026-12-14', au: '2026-12-20', qui: REGLAGES.qui,
  message: avant ? 'Cette semaine, j’ai relu 3 posts à leur émission. 2 sont à corriger.' : 'Cette semaine, j’ai relu 3 posts à leur émission. 1 point signalé, à votre appréciation.',
  tuiles: { relus: 3, conformes: avant ? 1 : 2, aCorriger: avant ? 2 : 1, corriges: 0 },
  lignes: [
    L('troop-20261217-corbais', '2026-12-18', '09:00', 'Les bûches de fêtes', 'Corbais', 'a_corriger', avant ? 'majeure' : 'mineure', avant ? ['Photo', 'Ton'] : ['Photo'], 'Image 960 × 1200 px'),
    L('troop-20261216-halle', '2026-12-19', '10:30', 'Proeverij kerststronken', 'Halle', avant ? 'a_corriger' : 'conforme', avant ? 'majeure' : null, avant ? ['Ton'] : [], avant ? 'Adresse non vérifiable' : null),
    L('troop-20261215-wavre', '2026-12-20', '08:30', 'Galettes des rois', 'Wavre', 'conforme', null, [], null),
  ] }

// La maquette : ce que le code rendra, posé sur les vrais composants.
async function retoucher(p, vue) {
  await p.evaluate((vue) => {
    const txt = (el, t) => { if (el) el.textContent = t }
    const etat = (el, t, couleur) => { if (!el) return; const s = document.createElement('span'); s.className = 'vcm-etat'; s.style.cssText = `font-size:13px;font-weight:600;color:${couleur}`; s.textContent = t; el.replaceWith(s) }
    const ORANGE = 'var(--prize-ink)'
    const VERT = 'var(--green)'
    if (vue === 'post') {
      const t = document.querySelector('.vcm-titre'); if (t) t.innerHTML = 'Vérification du community manager <span style="font-weight:400;color:var(--muted)">· pour information</span>'
      etat(document.querySelector('.vcm-tete .vcm-bd'), 'Un point signalé, à votre appréciation', ORANGE)
      document.querySelectorAll('.vcm-sev').forEach((s) => { if (!['conforme', 'non vérifié'].includes(s.textContent)) { s.textContent = 'signalé'; s.style.color = ORANGE } })
      const notes = [...document.querySelectorAll('.vcm-note')]
      txt(notes[notes.length - 1], 'Pour information : le community manager signale et propose une correction ; il ne retient aucun post.')
    }
    if (vue === 'reglages') {
      const carte = [...document.querySelectorAll('.vcm-carte')].find((c) => c.textContent.includes('Si un post n’est pas conforme'))
      if (carte) carte.innerHTML = '<span class="vcm-titre">Si un post n’est pas conforme</span><div class="vcm-note" style="margin-top:8px">Pour information : le post garde sa date ; le community manager signale et propose une correction, sur l’écran du post et dans le rapport. Il ne retient aucun post. Le PDG confirme comme avant.</div>'
    }
    if (vue === 'rapport') {
      document.querySelectorAll('.vcm-tuile .vcm-etiquette').forEach((e) => { if (e.textContent === 'À corriger') e.textContent = 'Signalés' })
      document.querySelectorAll('.vcm-table-carte .vcm-bd:not(.vcm-bd--src)').forEach((b) => etat(b, b.textContent === 'Conforme' ? 'Conforme' : 'Signalé', b.textContent === 'Conforme' ? VERT : ORANGE))
    }
  }, vue)
}

async function capturer() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1240, height: 900 }, deviceScaleFactor: 2 })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/api/v1/social/verifications/**', (r) => {
    const u = r.request().url()
    const corps = u.includes('/reglages') ? REGLAGES : u.includes('/semaine') ? SEMAINE : VUE
    r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(corps) })
  })
  const dossier = path.join(ICI, MODE === 'code' ? 'code' : MODE)
  fs.mkdirSync(dossier, { recursive: true })
  for (const vue of ['post', 'reglages', 'rapport']) {
    await p.goto(BANC + '?vue=' + vue, { waitUntil: 'networkidle' })
    await p.waitForSelector('.vcm-carte')
    if (MODE === 'apres') await retoucher(p, vue)
    await p.waitForTimeout(300)
    const boite = await p.locator('#banc > div').boundingBox()
    await p.screenshot({ path: path.join(dossier, vue + '.png'), clip: boite })
    console.log(MODE, vue, 'ok')
  }
  await b.close()
}

async function planche() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1800, height: 900 }, deviceScaleFactor: 1 })
  const img = (m, v) => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, m, v + '.png')).toString('base64')
  const droite = fs.existsSync(path.join(ICI, 'code')) && process.argv[3] === 'code' ? 'code' : 'apres'
  const bloc = (v, titre) => `<h2>${titre}</h2><div class="l"><figure><figcaption>Avant</figcaption><img src="${img('avant', v)}"></figure><figure><figcaption>Après</figcaption><img src="${img(droite, v)}"></figure></div>`
  await p.setContent(`<style>body{font:14px system-ui;margin:24px;background:#f6f3ee;color:#2b2622}h1{font-size:20px}h2{font-size:16px;margin:28px 0 8px}
    .l{display:grid;grid-template-columns:1fr 1fr;gap:24px;align-items:start}figure{margin:0}figcaption{font-weight:600;margin-bottom:6px}img{width:100%;border:1px solid #ddd6cc;border-radius:8px;background:#fff}</style>
    <h1>Vérification du community manager de la marque · pour information, avec la fiche du magasin</h1>
    ${bloc('post', '1 · L’écran du post (Trooper, Corbais)')}${bloc('reglages', '2 · Contrôle des posts › Vérification automatique')}${bloc('rapport', '3 · Rapport de la semaine')}`)
  await p.waitForTimeout(500)
  await p.screenshot({ path: path.join(ICI, droite === 'code' ? 'planche-code.png' : 'planche.png'), fullPage: true })
  await b.close()
}

;(MODE === 'planche' ? planche() : capturer()).catch((e) => { console.error(e); process.exit(1) })
