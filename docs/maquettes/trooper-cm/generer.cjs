// Maquette « Créer un post » avec Trooper community manager (04/12/2026, Sam : « dans le module créer un post il faut un
// assistant (Trooper community manager) qui propose en quelques clics le type de post, les gabarits et les informations
// nécessaires ; fais-moi le full mock-up en screenshot »). L'assistant est l'agent community manager de Troop (poste
// MET-26, consultant_BO/trooper). Données réelles seulement : la caisse de Halle (../chiffres/chiffres.json), ses gammes
// et ses produits de fêtes (fetes.json), lus dans l'API TF Buddy par des GET en lecture seule ; rien n'est codé.
// `node generer.cjs` dans ce dossier, `SEUL=3-infos` pour un écran.
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const D = JSON.parse(fs.readFileSync(path.join(ICI, '../chiffres/chiffres.json'), 'utf8'))
const F = JSON.parse(fs.readFileSync(path.join(ICI, 'fetes.json'), 'utf8'))

const nl = (n, dec = 0) => n.toLocaleString('de-DE', { minimumFractionDigits: dec, maximumFractionDigits: dec })
const prix = (v) => (v ? v.toLocaleString('fr-FR', { minimumFractionDigits: 2 }) + ' €' : '')
const P = (id) => F.produits.find((p) => p.id === id)
const LOGO = 'file://' + path.join(ICI, '../../../public/img/logo.png')
const CM = 'cm-content.svg'

// Novembre à Halle : croissants et passages en caisse par jour de la semaine (chiffres.json › novembre).
const NOV = (() => {
  const j = D.novembre.filter((x) => x.tickets > 0)
  const total = j.reduce((a, x) => a + x.croissant, 0)
  const m = j.reduce((a, x) => (x.croissant > a.croissant ? x : a))
  const parJour = (wd) => { const x = D.novembre.filter((y) => new Date(y.date + 'T12:00:00Z').getUTCDay() === wd); return Math.round(x.reduce((a, y) => a + y.tickets, 0) / x.length) }
  return { total, moy: Math.round(total / j.length), max: m.croissant, maxJour: Number(m.date.slice(8, 10)), samedi: parJour(6), dimanche: parJour(0) }
})()

const MENU = ['Calendrier', 'Vues et abonnés', 'Suivi de ma boutique', 'Commentaires', 'Messages privés', 'Avis Google', 'Créer un post']
const rail = () =>
  '<aside class="rail"><div class="tete"><img src="' + LOGO + '"><div class="t">ESPACE BOUTIQUE</div><div class="b">' + F.boutique.nom + '</div></div>'
  + '<nav class="menu"><div class="grp">MES RÉSEAUX</div>' + MENU.map((t) => '<div class="ent' + (t === 'Créer un post' ? ' on' : '') + '">' + t + '</div>').join('')
  + '<div class="grp">ACTIONS DU RÉSEAU</div><div class="ent">Publicités et opérations</div><div class="ent">Grille Instagram</div></nav></aside>'

const ETAPES = ['Quoi publier', 'Le visuel', 'Les infos', 'Quand']
const etapes = (cur) => '<div class="card etapes">' + ETAPES.map((t, i) => '<span class="etape ' + (i < cur ? 'fait' : i === cur ? 'cur' : '') + '"><span class="rond">' + (i < cur ? '✓' : i + 1) + '</span>' + t + '</span>' + (i < ETAPES.length - 1 ? '<span class="trait' + (i < cur ? ' fait' : '') + '"></span>' : '')).join('') + '</div>'
const page = (legende, cur, gauche, droite, largeur = 360) =>
  '<div class="esp">' + rail() + '<main class="corps">'
  + '<div class="haut"><div><div class="legende-v">Maquette · ' + legende + '</div><h1>Créer un post</h1></div><span class="sp"></span>'
  + '<span class="seg"><b class="on">Avec Trooper</b><b>Moi-même (l’éditeur actuel)</b></span></div>'
  + etapes(cur) + '<div class="pub" style="grid-template-columns:minmax(0,1fr) ' + largeur + 'px"><div class="gauche">' + gauche + '</div><div class="gauche">' + droite + '</div></div></main></div>'
const trooper = (texte) => '<div class="tr"><img class="portrait" src="' + CM + '"><div class="dit"><div class="nom">Trooper · community manager</div>' + texte + '</div></div>'
const nav = (suite) => '<div class="cta"><span class="btn">Retour</span>' + suite + '</div>'
const fb = (img, texte, quand, lien = true) =>
  '<div class="card apercu"><div class="sec-t">Aperçu · Facebook</div><div class="fb"><div class="h"><span class="av"></span><span>L’Atelier By ' + F.boutique.nom + '<span class="gris">' + quand + '</span></span></div>'
  + (texte ? '<div class="t">' + texte + '</div>' : '<div class="t gris">Le texte arrive à l’étape « Les infos ».</div>')
  + '<img src="' + img + '">' + (lien ? '<div class="lien-fb">WEBSHOP.ATELIERBY.BE<b>L’Atelier By · ' + F.boutique.nom + '</b></div>' : '') + '</div></div>'

const TEXTE_1 = 'Proeverij in onze winkel in Halle! Elke zaterdag en zondag om 11:00 kunt u onze kerststronken en galettes komen proeven. Tot 15 januari, tot dan!'
const TEXTE_CHIFFRE = 'In november gingen er ' + nl(NOV.total) + ' croissants over de toonbank: gemiddeld ' + nl(NOV.moy) + ' per dag, met een record van ' + nl(NOV.max) + ' op zondag ' + NOV.maxJour + ' november. Bedankt!'
const buche = P(4100007), sint = P(4100017), per = F.periodes

const ECRANS = {
  // 1 · Trooper ouvre « Créer un post » avec ses propositions de la semaine, tirées des vraies données de la boutique.
  '1-propositions': () => page('Trooper community manager', 0,
    trooper('Bonjour Halle ! Voilà ce que je publierais cette semaine. Choisissez : je prépare le visuel, le texte et l’heure, vous n’avez plus qu’à relire.')
    + '<div class="props">'
    + [['degustation-annonce-4x5', 'Un événement · demain 11:00', 'Proeverij : kerststronken en galettes', 'Dans vos tâches depuis aujourd’hui : dégustation de bûches et de galettes, le samedi et le dimanche à 11:00.', true],
      ['sinterklaas-produit-4x5', 'Une fête · dimanche', 'Sinterklaas komt zondag', 'Dimanche 6/12. Vos Sinterklaas en chocolat et en massepain, ' + prix(sint.prix) + ', sont en vente jusqu’au ' + per['9'].au + '.'],
      ['buche-produit-4x5', 'Un produit', buche.nl.replace(' - 4/6 personen', '') + ', ' + prix(buche.prix), 'Gamme « ' + per['8'].nom + ' », en vente jusqu’au ' + per['8'].au + ' : trois bûches, finies en boutique.'],
      ['../../chiffres/rendus/g-grand', 'Un chiffre de votre caisse', nl(NOV.total) + ' croissants in november', 'Votre caisse : ' + nl(NOV.moy) + ' par jour en moyenne, record de ' + nl(NOV.max) + ' le dimanche ' + NOV.maxJour + '/11.']]
      .map(([img, type, titre, pq, on]) => '<div class="pc' + (on ? ' on' : '') + '"><img src="rendus/' + img + '.jpg"><div class="corps-p"><span class="type">' + type + '</span><span class="titre">' + titre + '</span><span class="pourquoi">' + pq + '</span><span class="act"><span class="btn' + (on ? ' pri' : '') + '">Préparer</span><span class="lien">Voir le visuel</span></span></div></div>').join('')
    + '</div>'
    + '<div class="card sec"><div class="sec-t">Autre chose ?</div><div class="puces">' + ['Un produit', 'Une offre du réseau', 'Un chiffre de ma caisse', 'Une annonce : horaires, fermeture', 'Ma boutique, mon équipe', 'Un modèle du réseau'].map((t) => '<span class="puce">' + t + '</span>').join('') + '</div>'
    + '<div class="saisie"><span class="champ">Ou dites-le-moi : « une photo de la nouvelle vitrine », « nos horaires de Noël »…</span><span class="btn">Dicter</span><span class="btn pri">Envoyer</span></div></div>',
    '<div class="card"><div class="sec-t" style="margin-bottom:4px">Ce que Trooper a lu</div><div class="sources">'
    + [['Votre caisse (TF Buddy)', 'jusqu’au 03/12'], ['Vos gammes en vente', 'Saint-Nicolas, Noël & Nouvel An, Épiphanie'], ['Vos tâches', 'Période de Fêtes, depuis le 04/12'], ['Votre calendrier de posts', 'module Social'], ['Les campagnes du réseau', 'module Marketing']]
      .map(([a, b]) => '<div class="l"><span>' + a + '</span><span class="gris">' + b + '</span></div>').join('') + '</div></div>'
    + '<div class="pied">Il ne lit que votre boutique. Les chiffres viennent de la caisse : il ne les invente pas. Rien ne part sans votre clic, et le post suit les règles du réseau (délai, nombre de posts par semaine, validation).</div>', 330),

  // 2 · Le visuel : les modèles de l'agent (annonce, produit) et le visuel de post du réseau (VisuelPost), déjà remplis.
  '2-visuel': () => page('Trooper community manager', 1,
    '<div class="card sec"><div class="resume"><span class="gris">Votre post</span><span>Proeverij : kerststronken en galettes</span><span class="gris">samedi et dimanche à 11:00</span><span class="sp"></span><span class="lien">Changer</span></div></div>'
    + trooper('Pour une dégustation, je partirais de <b>l’annonce</b> : l’heure en grand et la façade de votre boutique, en néerlandais puis en français. La bûche seule ou votre visuel de post marchent aussi.')
    + '<div class="card sec outil"><div class="sec-t" style="color:var(--accent)">Le visuel</div><div class="vign4">'
    + [['degustation-annonce-4x5', 'L’annonce', 'modèle de Trooper', 'l’heure en grand, la façade, NL puis FR', true],
      ['buche-produit-4x5', 'Le produit', 'modèle de Trooper', 'la bûche détourée, le prix en pastille'],
      ['reseau-abricot', 'Votre visuel de post', 'Abricot', 'la photo, l’heure dans l’encadré de l’offre'],
      ['reseau-epure', 'Votre visuel de post', 'Épuré', 'les mêmes places, sur le fond Crème']]
      .map(([k, n, s, d, on]) => '<div class="vg' + (on ? ' on' : '') + '"><img src="rendus/' + k + '.jpg"><span class="src">' + s + '</span><span class="n">' + n + '</span><span class="d">' + d + '</span></div>').join('') + '</div>'
    + '<div class="sec-t" style="margin-top:4px">Le format</div><div class="puces"><span class="puce on">Post 4:5</span><span class="puce">Story 9:16</span><span class="puce">Post + story</span>'
    + '<span class="sp" style="flex:1"></span><span class="coche on"><i>✓</i>Et l’affiche A4 pour le comptoir <span class="gris">la même annonce, en PDF</span></span></div></div>'
    + nav('<span class="btn">Essayer une autre</span><span class="btn pri">Continuer</span>'),
    fb('rendus/degustation-annonce-4x5.jpg', '', 'Brouillon')),

  // 3 · Les infos : seulement ce qui manque, prérempli ; Trooper signale ce qui ne colle pas (dates, prix absent).
  '3-infos': () => page('Trooper community manager', 2,
    trooper('Il me manque quatre réponses ; j’ai prérempli ce que j’ai trouvé. Une chose ne colle pas : vos tâches vont jusqu’au <b>' + F.taches.fin.slice(0, 5) + '</b>, mais les bûches et la galette ne sont en vente que jusqu’au <b>' + per['8'].au + '</b>.')
    + '<div class="card sec">'
    + '<div class="q"><span class="n">1</span><span class="t">Jusqu’à quand ?</span><div class="r"><div class="puces"><span class="puce on">Jusqu’au 15 janvier</span><span class="puce">Jusqu’au 31 janvier</span><span class="puce">Sans date de fin</span></div><span class="note">15 janvier : la fin des gammes « ' + per['8'].nom + ' » et « ' + per['10'].nom + ' » dans TF Buddy. 31 janvier : la fin de la Période de Fêtes dans vos tâches.</span></div></div>'
    + '<div class="q"><span class="n">2</span><span class="t">Qu’est-ce qu’on goûte ?</span><div class="r"><div class="prods">'
    + [4100007, 4100011, 6700147, 4100013].map((id) => { const p = P(id); return '<div class="prod on"><img src="' + p.photo + '"><span>' + p.nl.replace(/ [-–] 4\/6 personen/, '') + '</span><span class="gris">' + (p.prix ? prix(p.prix) : 'prix non renseigné') + '</span></div>' }).join('')
    + '</div><span class="note">Le prix de la bûche praliné & noisettes n’est pas renseigné sur votre webshop : je ne l’écris nulle part.</span></div></div>'
    + '<div class="q"><span class="n">3</span><span class="t">Le texte <span class="gris">votre Page publie en néerlandais</span></span><div class="r"><div class="textes">'
    + [TEXTE_1, 'Welke kerststronk komt dit jaar op tafel? Chocolade, cheesecake & frambozen of praliné & hazelnoot: kom ze proeven, elk weekend om 11:00.', 'Elk weekend om 11:00: proeverij van kerststronken en galettes in Halle. Bestellen kan ook op onze webshop.']
      .map((t, i) => '<div class="texte' + (i === 0 ? ' on' : '') + '"><i></i><span>' + t + '</span></div>').join('')
    + '</div><div class="puces"><span class="lien">D’autres phrases</span><span class="gris">·</span><span class="lien">Écrire moi-même</span><span class="gris">·</span><span class="lien">Voir en français</span></div></div></div>'
    + '<div class="q"><span class="n">4</span><span class="t">Le lien</span><div class="r"><div class="puces"><span class="puce on">Votre webshop : commander une bûche</span><span class="puce">Pas de lien</span></div></div></div>'
    + '</div>' + nav('<span class="btn pri">Continuer</span>'),
    fb('rendus/degustation-annonce-4x5.jpg', TEXTE_1, 'Brouillon')),

  // 4 · Quand : une heure proposée et sa raison (les jours forts de la caisse), le récapitulatif, un clic.
  '4-quand': () => page('Trooper community manager', 3,
    trooper('Je le programmerais <b>samedi 05/12 à 08:00</b>, trois heures avant la première dégustation, puis chaque samedi à la même heure. Le week-end est votre plus gros moment : <b>' + NOV.samedi + '</b> passages en caisse par samedi et <b>' + NOV.dimanche + '</b> par dimanche en novembre.')
    + '<div class="card"><table class="recap">'
    + [['Quand', 'samedi 05/12 à 08:00', 'Changer'], ['Répéter', 'chaque samedi jusqu’au 09/01 : 6 posts', 'Changer'], ['Où', 'Facebook, votre Page <span class="off">· Instagram : le compte du réseau, réservé au siège</span>', ''],
      ['Format', 'post 4:5', 'Changer'], ['Le texte', '« ' + TEXTE_1.slice(0, 36) + '… » <span class="gris">· néerlandais</span>', 'Changer'], ['Le lien', F.boutique.webshop, ''], ['L’affiche A4', 'prête, pour le comptoir', 'Télécharger le PDF']]
      .map(([a, b, c]) => '<tr><td>' + a + '</td><td>' + b + '</td><td class="num"><span class="lien">' + c + '</span></td></tr>').join('') + '</table></div>'
    + '<div class="cta"><span class="btn">Une autre proposition</span><span class="btn">Ouvrir dans l’éditeur</span><span class="btn pri">Programmer les 6 posts</span></div>'
    + '<div class="pied">Les posts suivent les règles du réseau : délai, nombre de posts par semaine, validation si le réseau la demande. Ils arrivent dans votre calendrier, où vous pouvez en annuler un ou toute la série. « Ouvrir dans l’éditeur » ouvre l’éditeur actuel, tout rempli.</div>',
    fb('rendus/degustation-annonce-4x5.jpg', TEXTE_1, 'Programmé · samedi 05/12 à 08:00')),

  // 5 · L'autre chemin : la proposition « chiffre » ouvre les gabarits chiffre du design system (§14).
  '5-chiffre': () => page('Trooper community manager · la proposition « chiffre »', 1,
    '<div class="card sec"><div class="resume"><span class="gris">Votre post</span><span><span class="fort">' + nl(NOV.total) + '</span> croissants in november</span><span class="gris">gemiddeld ' + nl(NOV.moy) + ' per dag · record ' + nl(NOV.max) + ' op zondag ' + NOV.maxJour + ' november</span><span class="sp"></span><span class="lien">Changer</span></div></div>'
    + trooper('Pour un chiffre, le <b>Grand chiffre</b> : il se lit en une seconde. Le duel croissant ou chocoladekoek fait réagir ; le classement montre vos trois premières viennoiseries.')
    + '<div class="card sec outil"><div class="sec-t" style="color:var(--accent)">Le visuel</div><div class="vign4">'
    + [['g-grand', 'Grand chiffre', 'gabarit chiffre', 'le chiffre en grand, ce qu’il compte, la source', true],
      ['g-question', 'Question et chiffre', 'gabarit chiffre', '« Croissant of chocoladekoek? » et l’écart'],
      ['g-classement', 'Classement', 'gabarit chiffre', 'le top 3 du rayon, produits détourés'],
      ['v-epure', 'Votre visuel de post', 'Épuré', 'la photo, le chiffre dans les textes']]
      .map(([k, n, s, d, on]) => '<div class="vg' + (on ? ' on' : '') + '"><img src="../chiffres/rendus/' + k + '.jpg"><span class="src">' + s + '</span><span class="n">' + n + '</span><span class="d">' + d + '</span></div>').join('') + '</div></div>'
    + nav('<span class="btn pri">Continuer</span>')
    + '<div class="pied">Les chiffres sont lus dans votre caisse (API TF Buddy), jamais tapés : ' + nl(NOV.total) + ' croissants du 01 au 30/11. Le chiffre d’affaires et le panier ne se publient pas.</div>',
    fb('../chiffres/rendus/g-grand.jpg', TEXTE_CHIFFRE, 'Brouillon', false)),
}

// 6 · Le parcours : les quatre écrans de la dégustation, et ce que le franchisé clique.
const PARCOURS = () => '<div class="parcours"><h2>De l’idée au post programmé : quatre clics si les propositions vont</h2>'
  + '<div class="sous gris">La dégustation des fêtes à Halle, de bout en bout. Trooper propose, prépare et préremplit ; le franchisé choisit et valide.</div>'
  + [['1-propositions', '<b>1 clic</b> · « Préparer » sur la dégustation'], ['2-visuel', '<b>1 clic</b> · l’annonce est déjà choisie : « Continuer »'],
    ['3-infos', '<b>1 clic</b> · les réponses sont préremplies : « Continuer »'], ['4-quand', '<b>1 clic</b> · « Programmer les 6 posts »']]
    .map(([k, t]) => '<div class="e"><img src="' + k + '.png"><span class="clic">' + t + '</span></div>').join('') + '</div>'

;(async () => {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 })
  const tout = { ...ECRANS, '6-parcours': PARCOURS }
  for (const nom of Object.keys(tout)) {
    if (process.env.SEUL && process.env.SEUL !== nom) continue
    fs.writeFileSync(path.join(ICI, nom + '.html'), '<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="maquette.css"><body>' + tout[nom]() + '</body>')
    await p.goto('file://' + path.join(ICI, nom + '.html'), { waitUntil: 'networkidle' })
    await p.evaluate(() => document.fonts.ready)
    await (nom === '6-parcours' ? p.locator('.parcours') : p.locator('body')).screenshot({ path: path.join(ICI, nom + '.png') })
    console.log(nom + '.png')
  }
  await b.close()
})()
