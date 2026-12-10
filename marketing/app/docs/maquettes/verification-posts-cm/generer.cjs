// Maquette « Vérification des posts par le community manager de marque » (09/12/2026, Sam : « le community manager
// Trooper (agent dans la marque) doit vérifier les posts, une fois par semaine ou à chaque fois que Trooper émet un post
// (mission) »). L'agent = le poste MET-26 de Troop (consultant_BO/trooper), le même que l'assistant « Créer un post ».
// Le post montré est SUPPOSÉ (le serveur n'est pas joignable d'ici) : la dégustation de Halle, texte NL avec deux
// écarts pour montrer la vérification. Gammes et dates réelles : ../trooper-cm/fetes.json. Rien n'est codé.
// `node generer.cjs` dans ce dossier, `SEUL=1-post-verifie` pour un écran.
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const F = JSON.parse(fs.readFileSync(path.join(ICI, '../trooper-cm/fetes.json'), 'utf8'))
const LOGO = 'file://' + path.join(ICI, '../../../public/img/logo.png')
const R = (n) => '../trooper-cm/rendus/' + n + '.jpg'
const per = F.periodes

// Le rail du siège marketing : les deux groupes de navigation.ts qui portent les posts.
const MENU = [['RÉSEAUX SOCIAUX', ['Calendrier éditorial', 'Créer un post', 'Repost automatique', 'Grille Instagram', 'Publicités Meta']],
  ['BOUTIQUES', ['Bilan des boutiques', 'Avis & fiches Google', 'Contrôle des posts', 'Espace franchisé']]]
const rail = (on) => '<aside class="rail"><div class="tete"><img src="' + LOGO + '"><div class="t">MARKETING</div><div class="b">Siège · réseau</div></div><nav class="menu">'
  + MENU.map(([g, l]) => '<div class="grp">' + g + '</div>' + l.map((t) => '<div class="ent' + (t === on ? ' on' : '') + '">' + t + '</div>').join('')).join('') + '</nav></aside>'
const page = (legende, on, titre, droiteHaut, contenu) => '<div class="esp">' + rail(on) + '<main class="corps">'
  + '<div class="haut"><div><div class="legende-v">Maquette · ' + legende + '</div><h1>' + titre + '</h1></div><span class="sp"></span>' + (droiteHaut || '') + '</div>' + contenu + '</main></div>'
const trooper = (texte, img = 'cm-content.svg') => '<div class="tr"><img class="portrait" src="' + img + '"><div class="dit"><div class="nom">Trooper · community manager de la marque</div>' + texte + '</div></div>'
const inter = (on) => '<span class="inter' + (on ? ' on' : '') + '"></span>'
const fb = (texte, quand) => '<div class="card apercu"><div class="sec-t">Aperçu · Facebook</div><div class="fb"><div class="h"><span class="av"></span><span>L’Atelier By ' + F.boutique.nom + '<span class="gris">' + quand + '</span></span></div>'
  + '<div class="t">' + texte + '</div><img src="' + R('degustation-annonce-4x5') + '"><div class="lien-fb">WEBSHOP.ATELIERBY.BE<b>L’Atelier By · ' + F.boutique.nom + '</b></div></div></div>'

// Le post supposé (Trooper, Halle, NL) : une remise hors des règles du réseau et une date après la fin des gammes.
const AVANT = 'Proeverij in onze winkel in Halle! Elke zaterdag en zondag om 11:00 kunt u onze kerststronken en galettes komen proeven, <del>met -20% op alle kerststronken</del>. Tot <del>31 januari</del>, tot dan!'
const APRES = 'Proeverij in onze winkel in Halle! Elke zaterdag en zondag om 11:00 kunt u onze kerststronken en galettes komen proeven. Tot <ins>15 januari</ins>, tot dan!'
const SEC = 'Proeverij in onze winkel in Halle! Elke zaterdag en zondag om 11:00 kunt u onze kerststronken en galettes komen proeven, met -20% op alle kerststronken. Tot 31 januari, tot dan!'

const CTRL = [
  ['ok', 'Logo et couleurs de la marque', 'Gabarit « Annonce » de la marque, logo en place.'],
  ['ok', 'Typographies de la charte', 'Gotham, titre et texte du gabarit.'],
  ['ko', 'Prix et promotions dans les règles du réseau', '<b>« -20% op alle kerststronken »</b> : aucune promotion du réseau ne couvre les bûches à Halle (Campagnes › Offres). À retirer, ou à créer d’abord comme offre.', 'majeure'],
  ['ko', 'Dates et gammes', '<b>« Tot 31 januari »</b> : les gammes « ' + per['8'].nom + ' » et « ' + per['10'].nom + ' » finissent le ' + per['8'].au + '. Après, plus de bûches ni de galettes en vente.', 'majeure'],
  ['ok', 'Langue de la Page', 'Page de ' + F.boutique.nom + ' : néerlandais. Le texte est en néerlandais.'],
  ['ok', 'Photo nette et bien cadrée', 'Visuel 4:5, net, produit au centre.'],
  ['ok', 'Ton et orthographe', 'Vouvoiement (« u »), ton de la marque.'],
  ['ok', 'Pas de lien ni de mention externe', 'Seul le lien du webshop de la boutique.'],
]
const ligneCtrl = ([e, t, d, g]) => '<div class="l"><span class="i' + (e === 'ko' ? ' ko' : '') + '">' + (e === 'ok' ? '✓' : '!') + '</span><div>' + t + '<div class="d">' + d + '</div></div>'
  + '<span>' + (g ? '<span class="bd ko w">' + g + '</span>' : '<span class="bd ok w">conforme</span>') + '</span></div>'

const ECRANS = {
  // 1 · L'écran du post (social-post) : la carte de vérification, ouverte d'office quand le community manager a parlé.
  '1-post-verifie': () => page('écran « Créer un post » · un post de Trooper', 'Créer un post', 'Post · Proeverij kerststronken en galettes',
    '<span class="bd or">À confirmer par le PDG</span><span class="btn">Programmer</span><span class="btn pri">Publier</span>',
    '<div class="pub" style="grid-template-columns:minmax(0,1fr) 380px"><div class="gauche">'
    + '<div class="card sec"><div class="ttl"><h2>Vérification du community manager</h2><span class="sp"></span><span class="bd ko">À corriger · majeure</span></div>'
    + trooper('J’ai relu ce post à son émission. <b>Deux points à corriger</b> avant de le publier : une remise qui n’existe pas dans les offres du réseau, et une date qui dépasse la fin des gammes. Je vous propose le texte corrigé ci-dessous.', 'cm-H4-pas-content.svg')
    + '<div class="ctrl">' + CTRL.map(ligneCtrl).join('') + '</div></div>'
    + '<div class="card sec"><div class="sec-t">Correction proposée</div><div class="diff"><div class="c"><div class="k">Texte du post</div>' + AVANT + '</div><div class="c"><div class="k">Texte corrigé</div>' + APRES + '</div></div>'
    + '<div class="cta"><span class="btn">Garder tel quel</span><span class="btn">Modifier moi-même</span><span class="btn pri">Appliquer la correction</span></div>'
    + '<div class="pied">Le community manager conseille : il ne publie rien et ne bloque rien. Appliquer la correction remplace le texte ; le post repart en vérification.</div></div>'
    + '</div><div class="gauche">' + fb(SEC, 'Programmé · samedi 12/12 à 09:00')
    + '<div class="card"><div class="sec-t">Mission de vérification</div><table class="mission"><tr><td>Mission</td><td>Trooper · vérification du post troop-20261208-…</td></tr>'
    + '<tr><td>Déclenchée</td><td>Post émis par Trooper · 08/12 à 08:39</td></tr><tr><td>Faite</td><td>08/12 à 08:40 · 8 contrôles</td></tr>'
    + '<tr><td>Prochaine passe</td><td>Lundi 14/12 à 08:00 (hebdomadaire)</td></tr></table><div class="cta" style="margin-top:8px"><span class="btn">↻ Revérifier</span></div></div>'
    + '</div></div>'),

  // 2 · Les réglages de la mission, dans « Contrôle des posts » (social-ctrl) : quand, quoi, et ce que fait un écart.
  '2-mission-reglages': () => page('« Contrôle des posts » · onglet Vérification automatique', 'Contrôle des posts', 'Contrôle des posts', '',
    '<div class="onglets"><span>Posts à contrôler</span><span class="on">Vérification automatique</span><span>Rapport de la semaine</span></div>'
    + '<div class="pub" style="grid-template-columns:minmax(0,1fr) 400px"><div class="gauche">'
    + '<div class="card">' + trooper('Je suis le community manager de la marque (poste MET-26). Chaque vérification est une mission Trooper : vous la retrouvez dans ses missions, avec ce que j’ai relu.') + '</div>'
    + '<div class="card sec"><div class="sec-t">Quand vérifier</div><div class="reg">'
    + '<div class="l"><div><span class="rq">À chaque post émis</span><span class="gris">Une mission dès qu’un post est créé ou programmé, avant qu’il parte.</span></div>' + inter(true) + '</div>'
    + '<div class="l"><div><span class="rq">Une passe chaque semaine</span><span class="gris">Tous les posts programmés des 14 jours suivants, relus d’un coup : une gamme ou une offre a pu changer depuis.</span></div>' + inter(true) + '</div>'
    + '<div class="l"><div><span class="rq">Jour et heure de la passe</span></div><div class="puces"><span class="puce on">Lundi</span><span class="puce">Mardi</span><span class="puce">…</span><span class="champ ok" style="min-height:0;padding:6px 10px">08:00</span></div></div>'
    + '</div></div>'
    + '<div class="card sec"><div class="sec-t">Quels posts</div><div class="puces"><span class="puce on">Posts de Trooper</span><span class="puce on">Posts du siège (éditeur)</span><span class="puce">Posts des franchisés</span></div></div>'
    + '<div class="card sec"><div class="sec-t">Si un post n’est pas conforme</div><div class="textes">'
    + '<div class="texte on"><i></i><div><b>Conseiller</b> · le post garde sa date ; la correction est proposée sur l’écran du post et dans le rapport. Le PDG confirme comme avant.</div></div>'
    + '<div class="texte"><i></i><div><b>Bloquer</b> · un écart majeur ou bloquant retient la publication jusqu’à ce que le post soit corrigé ou accepté tel quel.</div></div>'
    + '</div></div></div><div class="gauche">'
    + '<div class="card sec"><div class="sec-t">Ce qui est contrôlé</div><div class="reg">'
    + ['Logo et couleurs de la marque', 'Typographies de la charte', 'Prix et promotions dans les règles du réseau', 'Dates et gammes en vente', 'Langue de la Page', 'Photo nette et bien cadrée', 'Ton et orthographe', 'Pas de lien ni de mention externe']
      .map((t, i) => '<div class="l"><span>' + t + (i === 3 || i === 4 ? ' <span class="bd gr">nouveau</span>' : '') + '</span>' + inter(true) + '</div>').join('')
    + '</div><div class="pied">Les six premières sont les règles du contrôle manuel. « Dates et gammes » lit les périodes des gammes ; « Langue de la Page » lit la langue de chaque Page.</div></div>'
    + '<div class="card sec"><div class="sec-t">Rapport</div><div class="reg"><div class="l"><div><span class="rq">Envoyer le rapport de la passe</span><span class="gris">Par e-mail, après la passe du lundi</span></div>' + inter(true) + '</div></div>'
    + '<div class="champ">Adresses du siège (« Prévenir… »)</div></div>'
    + '<div class="cta"><span class="btn pri">Enregistrer</span></div></div></div>'),

  // 3 · Le rapport de la passe hebdomadaire (et des missions de la semaine), dans « Contrôle des posts ».
  '3-rapport-hebdo': () => {
    const L = [
      ['degustation-annonce-4x5', 'Sa 12/12 09:00', 'Halle', 'Proeverij kerststronken en galettes', 'Trooper', ['ko', 'À corriger · majeure'], '2 points · prix, dates', 'Correction proposée'],
      ['sinterklaas-produit-4x5', 'Di 13/12 10:00', 'Halle', 'Sinterklaas in chocolade en marsepein', 'Trooper', ['ko', 'À corriger · majeure'], 'Gamme « ' + per['9'].nom + ' » finie le ' + per['9'].au, 'Retirer le post ?'],
      ['buche-produit-4x5', 'Ma 15/12 08:30', 'Halle', 'Kerststronk, 4/6 personen', 'Trooper', ['ok', 'Conforme'], '8 contrôles', '—'],
      ['reseau-abricot', 'Me 16/12 12:00', 'Réseau', 'Nos fêtes en boutique', 'Siège', ['or', 'À corriger · mineure'], 'Orthographe · 1 mot', 'Corrigé le 14/12'],
      ['reseau-epure', 'Je 17/12 18:00', 'Réseau', 'Commandez votre bûche', 'Siège', ['ok', 'Conforme'], '8 contrôles', '—'],
    ]
    return page('« Contrôle des posts » · onglet Rapport de la semaine', 'Contrôle des posts', 'Contrôle des posts', '<span class="btn">⬇ Exporter</span>',
      '<div class="onglets"><span>Posts à contrôler</span><span>Vérification automatique</span><span class="on">Rapport de la semaine</span></div>'
      + '<div class="card">' + trooper('Passe du lundi 14/12 à 08:00 : j’ai relu <b>5 posts programmés</b> jusqu’au 28/12. Deux sont à corriger avant samedi, dont un Sinterklaas qui tomberait après la fin de sa gamme.') + '</div>'
      + '<div class="tuiles">' + [['Posts relus', '5'], ['Conformes', '2'], ['À corriger', '3'], ['Corrigés', '1']].map(([k, v]) => '<div class="tuile"><div class="k">' + k + '</div><div class="v">' + v + '</div></div>').join('') + '</div>'
      + '<div class="card"><table class="tab-r"><tr><th></th><th>Publication</th><th>Page</th><th>Post</th><th>Source</th><th>Verdict</th><th>Points</th><th>Suite</th><th></th></tr>'
      + L.map(([img, q, p, t, s, [c, v], pts, suite]) => '<tr><td><img class="mini4" src="' + R(img) + '"></td><td style="white-space:nowrap">' + q + '</td><td>' + p + '</td><td>' + t + '</td><td>' + s + '</td><td><span class="bd ' + c + '" style="width:150px">' + v + '</span></td><td class="gris">' + pts + '</td><td class="gris">' + suite + '</td><td><span class="lien">Ouvrir ›</span></td></tr>').join('')
      + '</table></div><div class="pied">Les exemples de ce tableau sont supposés (maquette). Chaque ligne ouvre l’écran du post avec la vérification. Les missions « à chaque post » de la semaine y sont aussi.</div>')
  },
}

const PARCOURS = () => '<div class="parcours"><h2>Le community manager de la marque vérifie les posts : à chaque post émis, et chaque lundi</h2>'
  + '<div class="sous gris">Maquette du 09/12/2026 · le post de Halle est supposé (le serveur n’est pas joignable d’ici)</div>'
  + [['2-mission-reglages', '<b>1.</b> Le siège règle la mission une fois : à chaque post émis + une passe le lundi, ce qui est contrôlé, conseiller ou bloquer.'],
    ['1-post-verifie', '<b>2.</b> Trooper émet un post : une mission de vérification le relit aussitôt. Écart = verdict, points, texte corrigé ; un clic l’applique.'],
    ['3-rapport-hebdo', '<b>3.</b> Le lundi, la passe relit les posts programmés et envoie le rapport. Chaque ligne ouvre le post.']]
    .map(([n, t]) => '<div class="e"><img src="' + n + '.png"><div class="clic">' + t + '</div></div>').join('') + '</div>'

;(async () => {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 })
  const tout = { ...ECRANS, '4-parcours': PARCOURS }
  for (const nom of Object.keys(tout)) {
    if (process.env.SEUL && process.env.SEUL !== nom) continue
    fs.writeFileSync(path.join(ICI, nom + '.html'), '<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="maquette.css"><body>' + tout[nom]() + '</body>')
    await p.goto('file://' + path.join(ICI, nom + '.html'))
    await p.waitForTimeout(400)
    await (nom === '4-parcours' ? p.locator('.parcours') : p.locator('body')).screenshot({ path: path.join(ICI, nom + '.png') })
    console.log(nom)
  }
  await b.close()
})()
