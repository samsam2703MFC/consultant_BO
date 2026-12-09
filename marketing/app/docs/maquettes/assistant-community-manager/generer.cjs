// Maquette « Le community manager de Troop dans Créer un post » (04/12/2026, Sam : « il me faut un vrai agent Troop
// community manager avec ses humeurs et compagnie dans l'assistant de création de post », puis « l'assistant doit demander
// combien de posts générer, pour quels jours, clic sur le calendrier (avec un max de 3 semaines) »).
// Rien n'est codé. Les visuels sont ceux du dessin serveur (api/social/src/visuel.php) avec les vrais modèles du réseau et de
// vrais produits de Corbais (TF Buddy, shop 2, prix et photos du webshop lus le 04/12/2026). Les portraits sont ceux du
// community manager de Troop (consultant_BO, trooper/public/trooper/metiers/).
// Lancer : node docs/maquettes/assistant-community-manager/generer.cjs (Playwright).
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const ICI = __dirname;

const ONGLETS = ['Calendrier', 'Vues et abonnés', 'Suivi', 'Commentaires', 'Messages', 'Avis Google', 'Créer un post', 'Publicités', 'Instagram'];
const tete = (posts) => '<div class="top"><div><div class="k">Atelier By Berlo - Corbais</div><h1>Réseaux sociaux</h1></div><span class="sp"></span>'
  + '<span class="btn">Rechercher</span><span class="btn">Notifications</span></div>'
  + '<div class="card quota"><div class="l1"><span class="n">' + posts + '</span><div><div><b>post cette semaine, sur 3 permis</b></div>'
  + '<div class="s">Tous les jours, 07:00–20:00 · au moins 24 h à l’avance</div></div></div>'
  + '<div class="l2">À corriger <span class="pt"><i></i>Avis Google · 1 à traiter</span></div></div>'
  + '<div class="onglets">' + ONGLETS.map(o => '<span class="' + (o === 'Créer un post' ? 'on' : '') + '">' + o + '</span>').join('') + '</div>';
const mode = (cm) => '<div><span class="seg"><b class="' + (cm ? 'on' : '') + '">Avec le community manager</b><b class="' + (cm ? '' : 'on') + '">Moi-même, pas à pas</b></span></div>';
const page = (titre, corps) => '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>' + titre + '</title><link rel="stylesheet" href="maquette.css"></head><body><div class="app">' + corps + '</div></body></html>';

const cm = (h, humeur, bulle, extra = '') => '<div class="card cm"><img class="portrait" src="cm-' + h + '.svg" alt="">'
  + '<div class="qui">Le community manager</div><div class="hum ' + h.slice(0, 2).toLowerCase() + '">' + humeur + '</div>'
  + '<div class="bulle">' + bulle + '</div>' + extra
  + '<div class="dire"><span class="champ">Réponds-lui, ou parle…</span><span class="btn">🎙</span><span class="btn">Envoyer</span></div>'
  + '<div class="pourquoi">Son humeur suit la semaine de la boutique (la jauge du community manager de Troop) : posts faits sur le quota, '
  + 'messages et avis à traiter, retards, note Google. Son ton suit son humeur.</div></div>';

// --- 0 · Avant : l'écran d'aujourd'hui (étape 1 du pas-à-pas) ---------------------------------------------------------
const ETAPES = ['Modèle', 'Produit & offre', 'Texte & lien', 'Visuel', 'Date & publication'];
const avant = page('Avant', tete(0)
  + '<div class="card etapes">' + ETAPES.map((e, i) => '<span class="etape' + (i === 0 ? ' cur' : '') + '"><span class="rond">' + (i + 1) + '</span>' + e + '</span>').join('<span class="trait"></span>') + '</div>'
  + '<div class="corps"><div class="gauche"><div class="card bloc"><div class="etiq">Le modèle du réseau</div>'
  + '<div><span class="seg"><b class="on">Produit du jour</b><b>Promotion en %</b><b>Offre spéciale</b><b>Événement en boutique</b><b>Nouveau en vitrine</b></span></div>'
  + '<div class="desc">Mettre un produit de votre vitrine en avant, à son prix. <span style="color:var(--green)">publication directe</span></div></div>'
  + '<div class="nav"><span class="note">Étape 1 sur 5</span><span class="btn">Suivant : Produit & offre →</span></div></div>'
  + '<div class="droite"><div class="nav"><span class="etiq">Aperçu · charte du réseau</span><span class="btn">Sur téléphone</span></div>'
  + '<div class="card fb"><div class="tete"><span class="av"></span><div><div class="nom">L’Atelier By Corbais</div><div class="qd">sam. 5 déc. à 18:45 · Public</div></div></div>'
  + '<div class="tx">: € chez L’Atelier By Corbais. Ouvert 6h00-18h30.</div>'
  + '<div class="vis"><span class="lg">L’ATELIER</span><span class="ey">AUJOURD’HUI EN VITRINE</span><span class="ti">PRODUIT DU JOUR</span></div>'
  + '<div class="pied"><span>J’aime</span><span>Commenter</span><span>Partager</span></div></div></div></div>');

// --- 1 · Après : il demande combien de posts et quels jours ----------------------------------------------------------
// Fenêtre : du vendredi 4/12 (aujourd'hui, 18:35) au vendredi 25/12 (3 semaines). Le premier créneau permis : samedi 5/12
// à 18:35 (24 h à l'avance, avant 20:00). Choisis : dimanche 6, mercredi 9, samedi 12.
const J = ['lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim'];
const choisis = { 6: '08:00', 9: '07:30', 12: '08:00' };
const jour = (d, mois, avecHeures) => {
  const date = new Date(2026, mois, d);
  const n = date.getDate(); const dec = date.getMonth() === 11;
  const cle = dec ? n : -n;
  let cls = 'd', sous = '';
  if (!dec || n < 5) { cls += ' off'; sous = dec && n === 4 ? 'aujourd’hui' : ''; }
  else if (n > 25) { cls += ' off'; sous = n === 26 ? 'au-delà' : ''; }
  else if (choisis[cle]) { cls += ' on'; sous = avecHeures ? choisis[cle] : '✓'; }
  else if (n === 5) { sous = 'dès 19:00'; }
  if (dec && n === 4) cls += ' auj';
  return '<div class="' + cls + '"><span>' + n + (n === 1 ? ' déc.' : '') + '</span><small>' + sous + '</small></div>';
};
const calendrier = (avecHeures) => {
  let h = '<div class="cal">' + J.map(j => '<div class="j">' + j + '</div>').join('');
  const lundis = [[30, 10], [7, 11], [14, 11], [21, 11]];
  const sem = avecHeures ? ['Cette semaine : 1 sur 3', 'Semaine du 7 : 2 sur 3', 'Semaine du 14 : 0 sur 3', 'Semaine du 21 : 0 sur 3']
    : ['Cette semaine : 0 sur 3 · 1 choisi', 'Semaine du 7 : 0 sur 3 · 2 choisis', 'Semaine du 14 : 0 sur 3', 'Semaine du 21 : 0 sur 3'];
  lundis.forEach(([d, m], i) => {
    h += '<div class="sem">' + sem[i] + '</div>';
    for (let k = 0; k < 7; k++) h += jour(d + k, m, avecHeures);
  });
  return h + '</div>';
};
const apres1 = page('Après · les questions', tete(0) + mode(true)
  + '<div class="corps"><div class="gauche">'
  + '<div class="card bloc"><div class="etiq">1 · Combien de posts je te prépare ?</div><div class="puces">'
  + [1, 2, 3, 4, 5, 6, 7, 8, 9].map(n => '<span class="puce' + (n === 3 ? ' on' : '') + '">' + n + '</span>').join('')
  + '</div><div class="note">3 par semaine au plus (règle du réseau), sur trois semaines.</div></div>'
  + '<div class="card bloc"><div class="etiq">2 · Pour quels jours ? Touche-les dans le calendrier</div>' + calendrier(false)
  + '<div class="note">3 jours choisis sur 3 · jusqu’au vendredi 25 décembre (trois semaines) · tous les jours, de 7 h à 20 h, 24 h à l’avance. '
  + 'L’heure, je la propose ; tu la changes ensuite.</div></div>'
  + '<div class="card bloc"><div class="etiq">3 · Une idée en tête ? (facultatif)</div>'
  + '<div class="champ">Saint-Nicolas, les bûches, une promo sur le cougnou…</div>'
  + '<div class="puces"><span class="puce on">Laisse-moi choisir</span><span class="puce">Saint-Nicolas (dim. 6)</span><span class="puce">Les bûches de Noël</span><span class="puce">Mes promotions TF Buddy en cours</span></div></div>'
  + '<div class="nav"><span class="note">Rien n’est programmé avant que tu valides.</span><span class="btn pri">Prépare mes 3 posts</span></div>'
  + '</div><div class="droite">'
  + cm('H4-pas-content', 'Pas content · 0 post sur 3 cette semaine, 1 avis Google à traiter',
    'Zéro post cette semaine à Corbais, et un avis Google qui attend. On rattrape : dis-moi combien de posts et quels jours, je m’occupe du reste.')
  + '</div></div>');

// --- 2 · Après : ses propositions ------------------------------------------------------------------------------------
const PROPS = [
  ['Dim. 6 déc.', '08:00', 'Offre spéciale', 'visuel-1-melocake.jpg', '2+1 sur Melocake – Boîte de 6 chez L’Atelier By Corbais, du 06/12 au 08/12 !'],
  ['Mer. 9 déc.', '07:30', 'Promotion en %', 'visuel-2-cougnou.jpg', '-20 % sur Cougnou Nature chez L’Atelier By Corbais, du 09/12 au 10/12. Ouvert 6h00-18h30.'],
  ['Sam. 12 déc.', '08:00', 'Produit du jour', 'visuel-3-buche.jpg', 'Bûche Praliné & Noisettes : 19,90 € chez L’Atelier By Corbais. Ouvert 6h00-18h30.'],
];
const apres2 = page('Après · ses propositions', tete(0) + mode(true)
  + '<div class="corps"><div class="gauche">'
  + '<div class="card bloc"><div class="nav"><span class="etiq">Tes 3 posts · à relire</span><span class="btn lien">Changer le nombre ou les jours</span></div>'
  + '<div class="props">' + PROPS.map(([d, h, m, img, tx]) => '<div class="card prop"><div class="qd"><b>' + d + '</b><span>' + h + ' · Facebook</span></div>'
    + '<div class="mod">Modèle « ' + m + ' »</div><img src="' + img + '" alt=""><div class="tx">' + tx + '</div>'
    + '<div class="act"><span class="btn">Modifier</span><span class="btn">Autre idée</span><span class="btn">Retirer</span></div></div>').join('') + '</div>'
  + '<div class="note">« Modifier » ouvre le pas-à-pas déjà rempli (produit, offre, texte, visuel, date). Les prix sont ceux de Corbais.</div></div>'
  + '<div class="nav"><span class="note">Programmés comme les autres : 3 par semaine, 24 h à l’avance, validation du réseau si le modèle la demande.</span>'
  + '<span style="display:flex;gap:8px"><span class="btn">Tout refaire</span><span class="btn pri">Programmer les 3 posts</span></span></div>'
  + '</div><div class="droite">'
  + cm('H4-pas-content', 'Pas content · 0 post sur 3 cette semaine, 1 avis Google à traiter',
    'Dimanche, c’est la Saint-Nicolas : Melocake en 2+1. Mercredi, le cougnou à -20 % pour lancer la saison. Samedi, la bûche praliné. Change ce que tu veux, puis programme.')
  + '</div></div>');

// --- 3 · Après : programmés, son humeur change ------------------------------------------------------------------------
const apres3 = page('Après · programmés', tete(1) + mode(true)
  + '<div class="corps"><div class="gauche">'
  + '<div class="card bloc"><div class="etiq">Programmés</div>'
  + PROPS.map(([d, h, m, img, tx]) => '<div style="display:grid;grid-template-columns:64px 140px 1fr auto;gap:12px;align-items:center;border-top:1px solid #F0EBE4;padding-top:10px">'
    + '<img src="' + img + '" style="width:64px;border-radius:6px"><span><b>' + d + '</b><br><span class="note">' + h + ' · Facebook</span></span>'
    + '<span class="note" style="color:var(--ink)">' + tx + '</span><span style="color:var(--green);font-size:12px">Programmé</span></div>').join('')
  + '<div class="nav"><span class="note">Ils sont dans le calendrier de la boutique, comme ceux faits à la main.</span><span class="btn">Voir le calendrier</span></div></div>'
  + '<div class="card bloc">' + calendrier(true) + '</div>'
  + '</div><div class="droite">'
  + cm('H3-neutre', 'Neutre · 1 post sur 3 cette semaine, 1 avis Google à traiter',
    'Un post cette semaine, deux la suivante : on tient le cap. Reste l’avis Google à traiter ; on y répond ensemble ?',
    '<div class="puces"><span class="puce on">Répondre à l’avis</span><span class="puce">Plus tard</span></div>')
  + '</div></div>');

const ECRANS = { '0-avant': avant, '1-apres-questions': apres1, '2-apres-propositions': apres2, '3-apres-programmes': apres3 };
(async () => {
  for (const [n, html] of Object.entries(ECRANS)) fs.writeFileSync(path.join(ICI, n + '.html'), html);
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });
  for (const n of Object.keys(ECRANS)) {
    await p.goto('file://' + path.join(ICI, n + '.html'));
    await p.evaluate(() => document.fonts.ready);
    await p.screenshot({ path: path.join(ICI, n + '.png'), fullPage: true });
  }
  // La planche : avant | après (les questions) | après (ses propositions), côte à côte.
  const planche = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><link rel="stylesheet" href="maquette.css"><style>'
    + 'body{padding:20px}.pl{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;width:2280px}.pl h2{font-size:18px;margin:0 0 8px}.pl img{width:100%;border:1px solid var(--line);border-radius:10px}'
    + '</style></head><body><div class="pl">'
    + [['0-avant', 'Avant · « Créer un post » aujourd’hui'], ['1-apres-questions', 'Après · le community manager demande'], ['2-apres-propositions', 'Après · ses propositions']]
      .map(([f, t]) => '<div><h2>' + t + '</h2><img src="' + f + '.png"></div>').join('') + '</div></body></html>';
  fs.writeFileSync(path.join(ICI, 'planche.html'), planche);
  await p.setViewportSize({ width: 2320, height: 900 });
  await p.goto('file://' + path.join(ICI, 'planche.html'));
  await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(ICI, 'planche.png'), fullPage: true });
  await b.close();
})();
