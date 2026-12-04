// Maquette « Mes chiffres » (04/12/2026, Sam : « mettre les chiffres dispo dans une bibliothèque où le franchisé
// accède (fais une maquette screenshot) »). Les chiffres sont ceux de Halle, lus dans l'API TF Buddy (chiffres.json,
// GET en lecture seule) ; rien n'est codé. `node generer.cjs` à la racine du dossier, `SEUL=2-mes-chiffres` pour un écran.
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const D = JSON.parse(fs.readFileSync(path.join(ICI, 'chiffres.json'), 'utf8'))

const nl = (n, dec = 0) => n.toLocaleString('de-DE', { minimumFractionDigits: dec, maximumFractionDigits: dec }) // 16.513 · 4,6
const date = (iso) => iso.slice(8, 10) + '.' + iso.slice(5, 7)
const pct = (a, b) => (b ? a / b * 100 : 0).toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' %'
const bas = (s) => s.charAt(0).toLowerCase() + s.slice(1)

const LOGO = 'file://' + path.join(ICI, '../../../public/img/logo.png')
const MENU_AVANT = ['Calendrier', 'Vues et abonnés', 'Suivi de ma boutique', 'Commentaires', 'Messages privés', 'Avis Google', 'Créer un post']
const ACTIONS = ['Publicités et opérations', 'Grille Instagram']

const rail = (apres, actif) =>
  '<aside class="rail"><div class="tete"><img src="' + LOGO + '"><div class="t">ESPACE BOUTIQUE</div><div class="b">' + D.boutique.nom + '</div></div>'
  + '<nav class="menu"><div class="grp">MES RÉSEAUX</div>'
  + [...MENU_AVANT, ...(apres ? ['Mes chiffres'] : [])].map((t) => '<div class="ent' + (t === actif ? ' on' : '') + (apres && t === 'Mes chiffres' && !actif ? ' neuf' : '') + '">' + t + '</div>').join('')
  + '<div class="grp">ACTIONS DU RÉSEAU</div>' + ACTIONS.map((t) => '<div class="ent">' + t + '</div>').join('') + '</nav></aside>'

const k = D.kpis
const ESSENTIEL = [
  ['Passages en caisse', nl(k.tickets), nl(k.tickets) + ' keer aan de kassa'],
  ['Produits vendus', nl(k.produits), nl(k.produits) + ' producten verkocht'],
  ['Produits par passage', nl(k.parTicket, 1), 'Gemiddeld ' + nl(k.parTicket, 1) + ' producten per bezoek'],
]
const top = (groupe, n, cat) => D.produits.filter((p) => (!groupe || p.groupe === groupe) && (!cat || p.categorie === cat)).slice(0, n)
const totalGroupe = (groupe) => (groupe ? D.groupes.find((g) => g.nom === groupe).pieces : D.totalPieces)
// Un duel n'oppose que des noms de produits : pas de portion (« 1/4 », « 1/2 »), ce que le code devra écarter aussi.
const duel = (groupe, cat, libelle) => {
  const [a, b] = top(groupe, 2, cat)
  return { groupe: libelle || groupe || 'Tout', a, b, ecart: a.pieces - b.pieces }
}
const DUELS = [duel('Viennoiserie'), duel(null), duel('Boulangerie', 'Pain', 'Pains')]

const ECRANS = {
  '1-avant-apres': () =>
    '<div class="planche"><div><div class="legende">Avant</div>' + rail(false, '') + '</div>'
    + '<div><div class="legende">Après · une entrée « Mes chiffres »</div>' + rail(true, '') + '</div></div>',

  '2-mes-chiffres': () =>
    '<div class="esp">' + rail(true, 'Mes chiffres') + '<main class="corps">'
    + '<div class="top"><div><div class="k">' + D.boutique.nom + ' · caisse TF Buddy</div><h1>Mes chiffres</h1>'
    + '<div class="sous">Du ' + date(D.du) + ' au ' + date(D.au) + '.' + D.au.slice(0, 4) + ' · votre boutique seulement · prêts à copier dans un post</div></div>'
    + '<span class="sp"></span>'
    + '<span class="seg">' + ['Depuis l’ouverture', '2026', 'Novembre', '30 jours', 'Dates…'].map((t, i) => '<b class="' + (i === 0 ? 'on' : '') + '">' + t + '</b>').join('') + '</span>'
    + '<span class="seg">' + ['NL', 'FR'].map((t, i) => '<b class="' + (i === 0 ? 'on' : '') + '">' + t + '</b>').join('') + '</span></div>'

    + '<div class="card"><div class="ttl"><h2>L’essentiel</h2></div><table>'
    + '<tr><th>Chiffre</th><th class="num">Valeur</th><th>Phrase prête</th><th></th></tr>'
    + ESSENTIEL.map(([l, v, p]) => '<tr><td>' + l + '</td><td class="num fort">' + v + '</td><td class="phrase">« ' + p + ' »</td><td class="num"><span class="lien">Copier</span> &nbsp; <span class="lien">Créer un post</span></td></tr>').join('')
    + '</table></div>'

    + '<div class="deux"><div class="card"><div class="ttl"><h2>Les plus vendus</h2><span class="sp"></span>'
    + '<span class="seg">' + ['Tout', 'Viennoiserie', 'Boulangerie', 'Tartes', 'Pâtisserie', 'Biscuiterie'].map((t, i) => '<b class="' + (i === 0 ? 'on' : '') + '">' + t + '</b>').join('') + '</span></div>'
    + '<table><tr><th></th><th></th><th>Produit</th><th class="num">Pièces</th><th class="num">Part</th><th></th></tr>'
    + top(null, 10).map((p, i) => '<tr><td class="rang">' + (i + 1) + '</td><td style="width:44px">' + (p.photo ? '<img class="mini" src="' + p.photo + '">' : '<span class="mini"></span>') + '</td>'
      + '<td>' + p.nl + (p.nl !== p.fr ? ' <span class="gris">· ' + p.fr + '</span>' : '') + '</td><td class="num fort">' + nl(p.pieces) + '</td><td class="num gris">' + pct(p.pieces, totalGroupe(null)) + '</td>'
      + '<td class="num"><span class="lien">Copier</span></td></tr>').join('')
    + '</table></div>'

    + '<div class="card"><div class="ttl"><h2>Les duels</h2><span class="sp"></span><span class="gris">les deux premiers d’un rayon</span></div>'
    + DUELS.map((d) => '<div class="duel"><span class="gris">' + d.groupe + '</span><span class="q">' + d.a.nl + ' of ' + bas(d.b.nl) + '?</span>'
      + '<span class="v"><span class="fort">' + nl(d.ecart) + ' stuks verschil</span><span class="gris">' + nl(d.a.pieces) + ' / ' + nl(d.b.pieces) + '</span><span class="sp"></span><span class="lien">Copier</span></span></div>').join('')
    + '</div></div>'

    + '<div class="pied">Les chiffres sont lus à la caisse (API TF Buddy) pour cette boutique seulement, au jour d’hier. Le chiffre d’affaires et le panier moyen n’y sont pas : ils ne se publient pas. « Créer un post » ouvre l’éditeur avec la phrase dans le texte.</div>'
    + '</main></div>',
}

;(async () => {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 })
  for (const nom of Object.keys(ECRANS)) {
    if (process.env.SEUL && process.env.SEUL !== nom) continue
    fs.writeFileSync(path.join(ICI, nom + '.html'), '<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="maquette.css"><body>' + ECRANS[nom]() + '</body>')
    await p.goto('file://' + path.join(ICI, nom + '.html'), { waitUntil: 'networkidle' })
    await p.evaluate(() => document.fonts.ready)
    const el = nom === '1-avant-apres' ? p.locator('.planche') : p.locator('body')
    await el.screenshot({ path: path.join(ICI, nom + '.png') })
    console.log(nom + '.png')
  }
  await b.close()
})()
