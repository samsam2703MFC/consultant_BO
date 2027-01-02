// Maquette « L'agent qui monte la campagne publicitaire : le Spécialiste marketing, pas le Community manager »
// (01/01/2027, correction de Sam : « l'agent IA responsable marketing, pas le community manager. Le community
// manager rédige les posts et crée les designs suivant le design system. Le marketing décide quoi, quand et combien »).
//
// Rien n'est codé : ces images montrent ce que le changement ferait à l'écran.
//
// Ce qui est RÉEL ici : le balisage et le CSS des vrais composants, lus dans le dépôt —
//   src/views/social/panneau-cm.css, src/views/social/nouvelle-pub.css, les boutons de src/styles/global.css,
//   les portraits de Troop (trooper/public/trooper/metiers/) et la police Gotham du module.
// Ce qui est un EXEMPLE : les noms des publications proposées et les magasins cochés (le réseau en caisse :
//   Halle, Corbais, Sombreffe, Gosselies).
//
//   node capturer.cjs        → les trois images
const { chromium } = require('playwright')
const http = require('http')
const fs = require('fs')
const path = require('path')

const ICI = __dirname
const RACINE = path.resolve(ICI, '../../../../..')          // le dépôt
const APP = path.join(RACINE, 'marketing/app')
const PORTRAITS = path.join(RACINE, 'trooper/public/trooper/metiers')
const PORT = 4321

const lire = (p) => fs.readFileSync(p, 'utf8')
const b64 = (p) => fs.readFileSync(p).toString('base64')

/* ——— les deux agents ——— */
const AGENTS = {
  avant: {
    portrait: 'trooper_M04-direction_MET-26_community-manager_H3-neutre.svg',
    sous: 'Community manager · publicité',
    chemin: 'Partir d’une idée, avec le community manager',
    bouton: 'Avec le community manager',
    etape4: 'Je choisis le visuel à l’étape 4',
    titre: 'AVANT — en ligne aujourd’hui',
  },
  apres: {
    portrait: 'trooper_M04-direction_MET-22_specialiste-marketing_H3-neutre.svg',
    sous: 'Spécialiste marketing · publicité',
    chemin: 'Partir d’une idée, avec le spécialiste marketing',
    bouton: 'Avec le spécialiste marketing',
    etape4: 'Le community manager fait le visuel (étape 4)',
    titre: 'APRÈS — proposé',
  },
}

const TOKENS = `
:root { --ink:#1c1a17; --muted:#6e675e; --line:#e6e0d8; --paper:#faf7f2; --accent:#8D1D2C; --chip:#EDE7DE;
        --table-head:#FBF9F5; --muted-2:#5c5852; --faint:#767067; }
@font-face { font-family:'Gotham'; src:url('/marketing/app/public/fonts/Gotham_Medium.otf') format('opentype'); font-weight:400; }
@font-face { font-family:'Gotham'; src:url('/marketing/app/public/fonts/Gotham_Regular.otf') format('opentype'); font-weight:700; }
* { box-sizing:border-box; }
body { margin:0; background:var(--paper); color:var(--ink); font:400 14px/1.45 'Gotham', system-ui, sans-serif; }
h1,h2,h3,b,strong { font-weight:500; }
.page { width:980px; padding:22px 24px; display:flex; flex-direction:column; gap:14px; }
.barre { display:flex; align-items:center; gap:8px; }
.barre h1 { font-size:20px; margin:0; }
.barre .sp { flex:1; }
.npub__carte h2 { font-size:16px; margin:0; }
.npub__carte p { margin:0; }
.btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:36px; margin:0; padding:7px 16px;
  border:1px solid var(--line); border-radius:8px; background:#fff; color:var(--ink);
  font:400 13px/1.2 'Gotham', system-ui, sans-serif; white-space:nowrap; cursor:pointer; }
.btn--primary { background:var(--accent); border-color:var(--accent); color:#fff; }
`

/* La page : la barre de « Publicités Meta », l'entrée « Par quoi commencez-vous ? », et le panneau de l'agent. */
function ecran(v) {
  const a = AGENTS[v]
  const portrait = 'data:image/svg+xml;base64,' + b64(path.join(PORTRAITS, a.portrait))
  return `<!doctype html><html lang="fr"><head><meta charset="utf-8">
<style>${TOKENS}</style>
<style>${lire(path.join(APP, 'src/views/social/nouvelle-pub.css'))}</style>
<style>${lire(path.join(APP, 'src/views/social/panneau-cm.css'))}</style>
</head><body>
<div class="page">
  <div class="barre">
    <h1>Publicités Meta</h1><span class="sp"></span>
    <button class="btn">Pause auto</button>
    <button class="btn">Récupérer les campagnes Meta</button>
    <button class="btn">${a.bouton}</button>
    <button class="btn btn--primary">Nouvelle publicité</button>
  </div>

  <section class="npub__carte">
    <h2>Par quoi commencez-vous ?</h2>
    <p class="npub__petit">Trois chemins, le même assistant ensuite — tout reste modifiable jusqu’à l’envoi.</p>
    <div class="npub__pq">
      <span class="npub__pq-t">Pour qui</span>
      <div class="npub__pq-ch">
        <button class="npub__pq-b">Un magasin</button>
        <button class="npub__pq-b">Plusieurs magasins</button>
        <button class="npub__pq-b is-on">La marque</button>
      </div>
      <p class="npub__petit">La marque parle au nom du réseau, sur son compte publicitaire ; un magasin parle depuis sa Page, avec sa zone et sa langue.</p>
    </div>
    <div class="npub__chemins">
      <button class="npub__chemin"><span class="npub__chemin-n">1</span><b>Reprendre une campagne</b>
        <span>Une des vôtres, ou une de l’agence. L’assistant se remplit ; vous changez ce que vous voulez.</span>
        <span class="npub__petit">5 campagnes disponibles</span></button>
      <button class="npub__chemin"><span class="npub__chemin-n">2</span><b>Copier telle quelle chez Meta</b>
        <span>La campagne entière recopiée, en pause. Fidèle au détail près, mais hors des contrôles du module.</span>
        <span class="npub__petit">copie fidèle · un clic</span></button>
      <button class="npub__chemin"><span class="npub__chemin-n">3</span><b>${a.chemin}</b>
        <span>Il pose quelques questions, puis propose tout : objectif, public, budget par magasin, textes FR et NL.</span>
        <span class="npub__petit npub__bordeaux">conseillé si vous partez de zéro</span></button>
    </div>
  </section>
</div>

<aside class="cmp">
  <div class="cmp-tete">
    <img src="${portrait}" alt="">
    <div><b>Nouvelle campagne</b><small>${a.sous}</small></div>
    <span class="sp"></span><button class="x">×</button>
  </div>
  <div class="cmp-connu">
    <div>Pour qui : <b>La marque</b></div>
    <div>Magasins : <b>Halle, Corbais, Sombreffe, Gosselies</b></div>
    <div>Elle doit : <b>Faire venir en boutique</b></div>
  </div>
  <div class="cmp-fil">
    <div class="cmp-q">On met en avant quoi ?
      <div class="cmp-ch">
        <button class="cmp-b">Galette des rois · 29 déc.</button>
        <button class="cmp-b">Bonne année · 1er janv.</button>
        <button class="cmp-b">${a.etape4}</button>
      </div>
      <div class="cmp-note">Vos publications parues sur toutes les Pages visées. Une pub faite d’une publication existante garde ses mentions et ses partages.</div>
    </div>
  </div>
  <button class="cmp-lien">Laisser tomber</button>
</aside>
</body></html>`
}

/* La planche : les deux écrans côte à côte, et ce qui change. */
function planche() {
  const img = (f) => 'data:image/png;base64,' + b64(path.join(ICI, f))
  const col = (v, f, lignes) => `<div class="c"><div class="t">${AGENTS[v].titre}</div>
    <img src="${img(f)}">
    <div class="zoom"><img src="data:image/svg+xml;base64,${b64(path.join(PORTRAITS, AGENTS[v].portrait))}" alt="">
      <div><b>Nouvelle campagne</b><small>${AGENTS[v].sous}</small></div></div>
    <ul>${lignes.map((l) => `<li>${l}</li>`).join('')}</ul></div>`
  return `<!doctype html><html lang="fr"><head><meta charset="utf-8"><style>${TOKENS}
  body { padding:22px; }
  .p { display:grid; grid-template-columns:1fr 1fr; gap:18px; }
  .c { display:flex; flex-direction:column; gap:8px; min-width:0; }
  .c img { width:100%; border:1px solid var(--line); border-radius:10px; display:block; }
  .t { font-size:13px; color:var(--muted-2); letter-spacing:.04em; text-transform:uppercase; }
  .zoom { display:flex; align-items:center; gap:16px; border:1px solid var(--line); border-radius:10px; background:#fff; padding:14px 18px; }
  .zoom img { width:86px; height:86px; flex:none; }
  .zoom b { display:block; font-size:24px; font-weight:500; }
  .zoom small { display:block; color:var(--muted); font-size:16px; margin-top:4px; }
  ul { margin:0; padding-left:18px; font-size:12.5px; color:var(--muted-2); line-height:1.6; }
  h1 { font-size:18px; margin:0 0 14px; }
  .pied { margin-top:14px; font-size:12.5px; color:var(--muted-2); }
  </style></head><body>
  <h1>Qui monte la campagne publicitaire — Community manager (MET‑26) ou Spécialiste marketing (MET‑22)</h1>
  <div class="p">
    ${col('avant', '1-avant-community-manager.png', [
      'Le portrait et le nom du <b>Community manager (MET‑26)</b>.',
      '« Avec le community manager » dans la barre de Publicités Meta.',
      '« Partir d’une idée, avec le community manager » (chemin 3).',
      'Sans visuel : « Je choisis le visuel à l’étape 4 » — rien ne dit qui le fait.',
      'La campagne créée porte <code>parAgent: MET‑26</code> et le journal dit « Community manager ».',
    ])}
    ${col('apres', '2-apres-specialiste-marketing.png', [
      'Le portrait et le nom du <b>Spécialiste marketing (MET‑22)</b>.',
      '« Avec le spécialiste marketing » dans la barre.',
      '« Partir d’une idée, avec le spécialiste marketing » (chemin 3).',
      'Sans visuel : « Le community manager fait le visuel (étape 4) » — la main passe à lui.',
      'La campagne créée porte <code>parAgent: MET‑22</code> et le journal dit « Spécialiste marketing ».',
    ])}
  </div>
  <p class="pied">Le reste ne bouge pas : les sept questions, la création <b>en pause</b> chez Meta, le siège seul,
  les contrôles du module. Le Community manager garde les posts, les stories et les visuels (design system).</p>
  </body></html>`
}

async function main() {
  // Les pages sont SERVIES (et pas posées par setContent) pour que la police Gotham du module se charge.
  const serveur = http.createServer((req, res) => {
    const url = decodeURIComponent(req.url.split('?')[0])
    const html = (h) => { res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' }); res.end(h) }
    if (url === '/ecran/avant') { return html(ecran('avant')) }
    if (url === '/ecran/apres') { return html(ecran('apres')) }
    if (url === '/planche') { return html(planche()) }
    const f = path.join(RACINE, url)
    if (!f.startsWith(RACINE) || !fs.existsSync(f) || fs.statSync(f).isDirectory()) { res.writeHead(404); return res.end() }
    res.writeHead(200, { 'content-type': f.endsWith('.otf') ? 'font/otf' : 'application/octet-stream' })
    res.end(fs.readFileSync(f))
  }).listen(PORT)

  const b = await chromium.launch()
  const tirer = async (url, fichier, w, h, pleine = false) => {
    const p = await b.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 2 })
    await p.goto(`http://127.0.0.1:${PORT}${url}`, { waitUntil: 'networkidle' })
    await p.evaluate(() => document.fonts.ready)
    await p.screenshot({ path: path.join(ICI, fichier), fullPage: pleine })
    await p.close()
    console.log(fichier)
  }
  await tirer('/ecran/avant', '1-avant-community-manager.png', 1440, 560)
  await tirer('/ecran/apres', '2-apres-specialiste-marketing.png', 1440, 560)
  await tirer('/planche', 'planche.png', 1600, 420, true)
  await b.close()
  serveur.close()
}

main()
