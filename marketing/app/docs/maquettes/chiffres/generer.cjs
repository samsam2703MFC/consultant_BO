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


// Novembre 2026 : les jours de la caisse (chiffres.json › novembre).
const JOURS_FR = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
const JOURS_NL = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag']
const novembre = () => {
  const j = D.novembre.filter((x) => x.tickets > 0)
  const total = j.reduce((a, x) => a + x.croissant, 0)
  const m = j.reduce((a, x) => (x.croissant > a.croissant ? x : a))
  const d = new Date(m.date + 'T12:00:00Z'), n = d.getUTCDate()
  return { total, moy: Math.round(total / j.length), max: m.croissant, maxJourFr: JOURS_FR[d.getUTCDay()] + ' ' + n + ' novembre', maxJourNl: JOURS_NL[d.getUTCDay()] + ' ' + n + ' november' }
}
// « Créer un post » du franchisé, étape Texte & lien, avec l'outil de la variante et l'aperçu.
const pagePost = (variante, titreOutil, outil, phrase) =>
  '<div class="esp">' + rail(false, 'Créer un post') + '<main class="corps">'
  + '<div><div class="legende-v">Maquette · variante ' + variante + '</div><h1>Créer un post</h1></div>'
  + '<div class="card etapes">' + ['Modèle', 'Produit & offre', 'Texte & lien', 'Visuel', 'Date & publication'].map((t, i) => '<span class="etape ' + (i < 2 ? 'fait' : i === 2 ? 'cur' : '') + '"><span class="rond">' + (i < 2 ? '✓' : i + 1) + '</span>' + t + '</span>' + (i < 4 ? '<span class="trait' + (i < 2 ? ' fait' : '') + '"></span>' : '')).join('') + '</div>'
  + '<div class="pub"><div class="gauche">'
  + '<div class="card sec"><div class="sec-t">Votre phrase <span class="gris">sans lien, sans @ ni # · le réseau gère les liens et les comptes</span></div><div class="champ ok">' + phrase.replace(/^« | »$/g, '') + '</div></div>'
  + '<div class="card sec outil"><div class="sec-t" style="color:var(--accent)">' + titreOutil + '</div>' + outil + '</div>'
  + '<div class="card sec"><div class="sec-t">Lien du post</div><div class="puces"><span class="puce on">Le lien du modèle</span><span class="puce">Votre webshop</span><span class="puce">Pas de lien</span></div></div>'
  + '</div><div class="card apercu"><div class="sec-t">Aperçu · charte du réseau</div><div class="post"><div class="h"><i></i>L’Atelier By · ' + D.boutique.nom + '</div>'
  + '<div class="img"><img src="' + (D.produits.find((p) => p.id === 1610006) || {}).photo + '"></div>'
  + '<div class="c"><b>latelierby</b> <span class="neuf">' + phrase.replace(/^« | »$/g, '') + '</span> <span class="gris">+ le texte du modèle du réseau</span></div></div></div></div>'
  + '</main></div>'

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

  // ---- Variantes du 04/12/2026 (Sam : « ça doit être dans le marketing, sous la forme d'une chat box ou list box où il
  // demande le volume, ou d'un assistant qui lui demande s'il veut la moyenne, le max… quelle combinaison il veut ») ----
  '3-a-conversation': () => pagePost('A — une conversation', 'Demandez un chiffre de votre boutique', (() => {
    const N = novembre()
    return '<div class="fil">'
      + '<div class="bulle moi">Combien de croissants on a vendu en novembre ?</div>'
      + '<div class="bulle lui"><span><span class="chiffre">' + nl(N.total) + '</span> croissants en novembre 2026 <span class="gris">· caisse de Halle, du 01 au 30.11</span></span>'
      + '<div class="prop"><span class="phrase">« In november gingen er ' + nl(N.total) + ' croissants over de toonbank. »</span><span class="lien">Utiliser</span></div>'
      + '<div class="prop"><span class="phrase">« ' + nl(N.total) + ' croissants in één maand. »</span><span class="lien">Utiliser</span></div></div>'
      + '<div class="bulle moi">Et le meilleur jour ?</div>'
      + '<div class="bulle lui"><span>Le <b>' + N.maxJourFr + '</b> : <span class="chiffre">' + nl(N.max) + '</span> croissants <span class="gris">· la moyenne du mois est de ' + nl(N.moy) + ' par jour</span></span>'
      + '<div class="prop"><span class="phrase">« Record: ' + nl(N.max) + ' croissants op ' + N.maxJourNl + '. »</span><span class="lien">Utiliser</span></div></div>'
      + '<div class="puces"><span class="gris">Ensuite :</span>' + ['La moyenne par jour ?', 'Comparé à octobre ?', 'Et les chocoladekoeken ?', 'Le meilleur jour de la semaine ?'].map((t) => '<span class="puce">' + t + '</span>').join('') + '</div>'
      + '<div class="saisie"><span class="champ">Posez votre question : un produit, un rayon, une période…</span><span class="btn pri">Demander</span></div>'
      + '</div><div class="pied">L’assistant comprend la question ; les chiffres, lui ne les invente pas : ils viennent de la caisse (API TF Buddy).</div>'
  })(), '« In november gingen er ' + nl(novembre().total) + ' croissants over de toonbank. »'),

  '4-b-listes': () => pagePost('B — des listes à choisir', 'Composez votre chiffre', (() => {
    const o = D.mois.find((m) => m.mois === '2026-10'), sp = D.mois.find((m) => m.mois === '2026-09')
    const e = o.croissant - sp.croissant
    const opts = [['Combien', [['Le total', 'volume', true], ['Le nombre de passages en caisse', '']]], ['En moyenne', [['La moyenne par jour', ''], ['La moyenne par mois', ''], ['La moyenne par jour de la semaine', '']]],
      ['Le plus, le moins', [['Le meilleur jour', 'max'], ['Le meilleur mois', 'max'], ['Le jour le plus calme', 'min']]], ['Entre produits', [['Le classement', 'top 3'], ['L’écart entre deux produits', '']]]]
    return '<div class="phrase-l"><span class="rel"><span class="sel ouvert">Le total</span><div class="liste">'
      + opts.map(([g, os]) => '<div class="g">' + g + '</div>' + os.map(([t, n, on]) => '<div class="o' + (on ? ' on' : '') + '">' + t + (n ? '<span class="gris">' + n + '</span>' : '') + '</div>').join('')).join('')
      + '</div></span> de <span class="sel">Croissant</span> sur <span class="sel">Octobre 2026</span> comparé à <span class="sel">Septembre 2026</span></div>'
      + '<div style="height:575px"></div>'
      + '<table><tr><th>Période</th><th class="num">Croissants</th><th></th></tr>'
      + '<tr><td>Octobre 2026</td><td class="num fort">' + nl(o.croissant) + '</td><td></td></tr>'
      + '<tr><td>Septembre 2026</td><td class="num">' + nl(sp.croissant) + '</td><td class="num plus">+' + nl(e) + ' · +' + (e / sp.croissant * 100).toLocaleString('fr-FR', { maximumFractionDigits: 1 }) + ' %</td></tr></table>'
      + '<div class="prop"><span class="phrase">« In oktober ' + nl(o.croissant) + ' croissants: ' + nl(e) + ' meer dan in september. »</span><span class="lien">Utiliser</span> <span class="lien">Sur le visuel</span></div>'
      + '<div class="pied">Chiffres de la caisse de Halle (API TF Buddy), au jour d’hier. Une baisse ne se met pas en phrase : on la voit, on ne la publie pas.</div>'
  })(), '« In oktober ' + nl(D.mois.find((m) => m.mois === '2026-10').croissant) + ' croissants: ' + nl(D.mois.find((m) => m.mois === '2026-10').croissant - D.mois.find((m) => m.mois === '2026-09').croissant) + ' meer dan in september. »'),

  '5-c-assistant': () => pagePost('C — un assistant qui pose les questions', 'Trouver un chiffre pour ce post', (() => {
    const N = novembre()
    const coche = (t, on, n) => '<span class="coche' + (on ? ' on' : '') + '"><i>' + (on ? '✓' : '') + '</i>' + t + (n ? ' <span class="gris">' + n + '</span>' : '') + '</span>'
    return '<div class="q"><span class="n">1</span><span class="t">Sur quoi ?</span><div class="r"><div class="puces">' + ['Un produit', 'Un rayon', 'Toute la boutique'].map((t, i) => '<span class="puce' + (i === 0 ? ' on' : '') + '">' + t + '</span>').join('') + '</div><span class="champ" style="max-width:320px">Croissant</span></div></div>'
      + '<div class="q"><span class="n">2</span><span class="t">Quels chiffres ? <span class="gris">plusieurs à la fois</span></span><div class="r"><div class="coches">'
      + [['Le total', true, 'volume'], ['Le jour le plus calme', false, 'min'], ['La moyenne par jour', true], ['Le meilleur jour de la semaine', false], ['Le meilleur jour', true, 'max'], ['Le classement dans son rayon', false], ['Le meilleur mois', false, 'max'], ['Comparé à la période d’avant', false]].map(([t, on, n]) => coche(t, on, n)).join('') + '</div></div></div>'
      + '<div class="q"><span class="n">3</span><span class="t">Sur quelle période ?</span><div class="r"><div class="puces">' + ['Novembre', 'Depuis l’ouverture', '2026', '30 derniers jours', 'Dates…'].map((t, i) => '<span class="puce' + (i === 0 ? ' on' : '') + '">' + t + '</span>').join('') + '</div></div></div>'
      + '<div class="resultat"><table><tr><td>Total</td><td class="num fort">' + nl(N.total) + '</td></tr><tr><td>Moyenne par jour</td><td class="num fort">' + nl(N.moy) + '</td></tr><tr><td>Meilleur jour</td><td class="num"><span class="fort">' + nl(N.max) + '</span> <span class="gris">· ' + N.maxJourFr + '</span></td></tr></table>'
      + '<div class="prop"><span class="phrase">« In november gingen er ' + nl(N.total) + ' croissants over de toonbank: gemiddeld ' + nl(N.moy) + ' per dag, met een record van ' + nl(N.max) + ' op ' + N.maxJourNl + '. »</span><span class="lien">Utiliser</span></div>'
      + '<div class="prop"><span class="phrase gris">ou une phrase par chiffre, ou seulement le chiffre sur le visuel</span><span class="lien">Autres phrases</span></div></div>'
  })(), '« In november gingen er ' + nl(novembre().total) + ' croissants over de toonbank: gemiddeld ' + nl(novembre().moy) + ' per dag, met een record van ' + nl(novembre().max) + ' op ' + novembre().maxJourNl + '. »'),

  // ---- Le chiffre sur le visuel (Sam, 04/12/2026 : « ça doit sûrement se mettre visuellement comme le design system des
  // posts le permet »). Les images de rendus/ sont dessinées par les vrais moteurs : VisuelPost (le visuel des posts
  // franchisés) et Montages.bilan (les gabarits chiffrés du §14), avec les chiffres de novembre de Halle. ----
  '6-visuel': () => '<div class="esp">' + rail(false, 'Créer un post') + '<main class="corps">'
    + '<div><div class="legende-v">Maquette · le chiffre sur le visuel</div><h1>Créer un post</h1></div>'
    + '<div class="card etapes">' + ['Modèle', 'Produit & offre', 'Texte & lien', 'Visuel', 'Date & publication'].map((t, i) => '<span class="etape ' + (i < 3 ? 'fait' : i === 3 ? 'cur' : '') + '"><span class="rond">' + (i < 3 ? '✓' : i + 1) + '</span>' + t + '</span>' + (i < 4 ? '<span class="trait' + (i < 3 ? ' fait' : '') + '"></span>' : '')).join('') + '</div>'
    + '<div class="pub" style="grid-template-columns:minmax(0,1fr) 420px"><div class="gauche">'
    + '<div class="card sec"><div class="sec-t">Le chiffre de votre post <span class="gris">choisi à l’étape Texte & lien</span><span class="sp"></span><span class="lien" style="text-transform:none;letter-spacing:0">Modifier</span></div>'
    + '<div class="resume"><span><span class="fort">1.793</span> croissants</span><span class="gris">novembre 2026</span><span>moyenne <b style="font-weight:700">60</b> par jour</span><span>record <b style="font-weight:700">131</b>, dimanche 22/11</span></div></div>'
    + '<div class="card sec outil"><div class="sec-t" style="color:var(--accent)">Mettre le chiffre sur le visuel</div>'
    + '<div class="sec-t">Les gabarits chiffre du design system <span class="gris">le chiffre est l’image</span></div><div class="vign">'
    + [['g-grand', 'Grand chiffre', 'Noir · le chiffre en Vank Abricot, ce qu’il compte dessous, la source en bas', true],
      ['g-question', 'Question et chiffre', 'Abricot · un duel : « Croissant of chocoladekoek? », l’écart en Ruby', false],
      ['g-classement', 'Classement', 'Ruby · le top 3 du rayon, avec les produits détourés', false]].map(([k, n, d, on]) => '<div class="vg' + (on ? ' on' : '') + '"><img src="rendus/' + k + '.jpg"><span class="n">' + n + '</span><span class="d">' + d + '</span></div>').join('') + '</div>'
    + '<div class="sec-t" style="margin-top:6px">Dans le visuel du modèle <span class="gris">la photo reste, le chiffre prend les textes</span></div><div class="vign">'
    + [['v-epure', 'Épuré', 'titre « 1.793 croissants », phrase « gemiddeld 60 per dag », le record dans l’encadré de l’offre'],
      ['v-ruby', 'Ruby', 'les mêmes places, sur le fond Ruby'],
      ['v-plein', 'Plein cadre', 'sur la photo de la boutique']].map(([k, n, d]) => '<div class="vg"><img src="rendus/' + k + '.jpg"><span class="n">' + n + '</span><span class="d">' + d + '</span></div>').join('') + '</div>'
    + '<div class="pied">Les gabarits ne sont proposés qu’avec un chiffre qui leur va : « Question et chiffre » demande un écart entre deux produits, « Classement » un top 3. Le réseau choisit, modèle par modèle, lesquels le franchisé peut prendre.</div></div>'
    + '</div><div class="card apercu"><div class="sec-t">Aperçu · charte du réseau</div><img class="grand" src="rendus/g-grand.jpg">'
    + '<div class="gris">Le texte du post : « In november gingen er 1.793 croissants over de toonbank: gemiddeld 60 per dag. » + le texte du modèle</div></div></div>'
    + '</main></div>',

  '7-planche': () => '<div class="planche6"><h3>Gabarits chiffre du design system (Montages.bilan, une image)</h3>'
    + [['g-grand', 'Grand chiffre'], ['g-question', 'Question et chiffre'], ['g-classement', 'Classement']].map(([k, n]) => '<div class="vg"><img src="rendus/' + k + '.jpg"><span class="n">' + n + '</span></div>').join('')
    + '<h3>Le visuel des posts franchisés (VisuelPost), le chiffre dans ses textes</h3>'
    + [['v-epure', 'Épuré'], ['v-ruby', 'Ruby'], ['v-plein', 'Plein cadre']].map(([k, n]) => '<div class="vg"><img src="rendus/' + k + '.jpg"><span class="n">' + n + '</span></div>').join('') + '</div>',
}

;(async () => {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 })
  for (const nom of Object.keys(ECRANS)) {
    if (process.env.SEUL && process.env.SEUL !== nom) continue
    fs.writeFileSync(path.join(ICI, nom + '.html'), '<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="maquette.css"><body>' + ECRANS[nom]() + '</body>')
    await p.goto('file://' + path.join(ICI, nom + '.html'), { waitUntil: 'networkidle' })
    await p.evaluate(() => document.fonts.ready)
    const el = nom === '1-avant-apres' ? p.locator('.planche') : nom === '7-planche' ? p.locator('.planche6') : p.locator('body')
    await el.screenshot({ path: path.join(ICI, nom + '.png') })
    console.log(nom + '.png')
  }
  await b.close()
})()
