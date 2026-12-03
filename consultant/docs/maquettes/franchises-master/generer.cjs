/* Franchisés Master — les données des maquettes (donnees.js).
 *
 *   node generer.cjs <codes_postaux.geojson> <cpBelgique.data.ts>
 *
 * Les deux fichiers viennent du CRM (dépôt atelier-espace-candidat : app/crm/web/public/geo/codes_postaux.geojson,
 * app/crm/web/src/cpBelgique.data.ts) : les MÊMES contours de codes postaux que la zone de chalandise d'un emplacement.
 * Les ventes viennent de sources.json (API TF Buddy, lue le 03/12/2026).
 *
 * Réel : les magasins, leurs codes postaux, leur CA HT mensuel, le taux « assistance » de leur fiche TF Buddy.
 * Inventé pour la maquette : les Masters (noms fictifs), leurs zones, les zones de chalandise des magasins (le CRM
 * n'est pas lu ici : cercle de 8 km autour du code postal du magasin), les notes Google, les tâches, les objectifs,
 * les budgets et les visites.
 */
const fs = require('fs');
const path = require('path');

const [geoFichier, cpFichier] = process.argv.slice(2);
if (!geoFichier || !cpFichier) { console.error('usage : node generer.cjs <codes_postaux.geojson> <cpBelgique.data.ts>'); process.exit(1); }
const ICI = __dirname;
const geo = JSON.parse(fs.readFileSync(geoFichier, 'utf8'));
const src = JSON.parse(fs.readFileSync(path.join(ICI, 'sources.json'), 'utf8'));

/* --- les communes : « cp|province|commune[|localités] » ---------------------------------------------------- */
const t = fs.readFileSync(cpFichier, 'utf8');
const provinces = JSON.parse(t.match(/PROVINCES_BE = (\[[^\]]*\])/)[1]);
const infoCp = {};
for (const l of t.match(/CP_BE = "([^"]*)"/)[1].split(';')) {
  const [cp, p, commune] = l.split('|');
  if (!infoCp[cp]) { infoCp[cp] = { commune, province: provinces[+p] }; }
}

/* --- la projection : un rectangle du centre du pays -------------------------------------------------------- */
const BOX = { lat0: 50.315, lat1: 50.835, lng0: 4.06, lng1: 4.99 };
const LARG = 760;
const COS = Math.cos(((BOX.lat0 + BOX.lat1) / 2) * Math.PI / 180);
const S = LARG / ((BOX.lng1 - BOX.lng0) * COS);
const HAUT = Math.round((BOX.lat1 - BOX.lat0) * S);
const px = (lng, lat) => [+((lng - BOX.lng0) * COS * S).toFixed(1), +((BOX.lat1 - lat) * S).toFixed(1)];
const km = (a, b) => { const r = Math.PI / 180, h = Math.sin((b[0] - a[0]) * r / 2) ** 2 + Math.cos(a[0] * r) * Math.cos(b[0] * r) * Math.sin((b[1] - a[1]) * r / 2) ** 2; return 2 * 6371 * Math.asin(Math.sqrt(h)); };

function centre(g) {
  const anneaux = g.type === 'Polygon' ? [g.coordinates[0]] : g.coordinates.map((p) => p[0]);
  let A = 0, X = 0, Y = 0;
  for (const r of anneaux) for (let i = 0; i < r.length - 1; i++) { const [x0, y0] = r[i], [x1, y1] = r[i + 1], c = x0 * y1 - x1 * y0; A += c; X += (x0 + x1) * c; Y += (y0 + y1) * c; }
  return [Y / (3 * A), X / (3 * A)];
}
const polys = (g) => (g.type === 'Polygon' ? [g.coordinates] : g.coordinates);
const chemin = (g) => polys(g).map((p) => p.map((r) => 'M' + r.map(([lng, lat]) => px(lng, lat).join(' ')).join('L') + 'Z').join('')).join('');

const contours = geo.features.map((f) => ({ cp: String(f.properties.postcode), g: f.geometry, c: centre(f.geometry) }))
  .filter((c) => /^\d{4}$/.test(c.cp));
const visibles = contours.filter((c) => c.c[0] > BOX.lat0 - 0.08 && c.c[0] < BOX.lat1 + 0.08 && c.c[1] > BOX.lng0 - 0.12 && c.c[1] < BOX.lng1 + 0.12);
const parCp = Object.fromEntries(contours.map((c) => [c.cp, c]));

/** Le bord extérieur d'un ensemble de codes (même calcul que bordZone du CRM) : les côtés qu'un seul code porte. */
function bord(cps) {
  const cle = (p) => p[0].toFixed(6) + ',' + p[1].toFixed(6);
  const cotes = new Map();
  for (const cp of cps) for (const p of polys(parCp[cp].g)) for (const r of p) for (let i = 0; i < r.length - 1; i++) {
    const ka = cle(r[i]), kb = cle(r[i + 1]), k = ka < kb ? ka + '|' + kb : kb + '|' + ka;
    const x = cotes.get(k); if (x) { x.n++; } else { cotes.set(k, { n: 1, a: r[i], b: r[i + 1] }); }
  }
  return [...cotes.values()].filter((x) => x.n === 1).map((x) => 'M' + px(...x.a).join(' ') + 'L' + px(...x.b).join(' ')).join('');
}

/* --- les magasins : réels ------------------------------------------------------------------------------------- */
const mag = {};
for (const m of src.magasins) {
  const pleins = m.mois.filter((x) => x.caHt > 0);
  const med = pleins.map((x) => x.caHt).sort((a, b) => a - b)[Math.floor(pleins.length / 2)];
  const complets = pleins.filter((x) => x.caHt > med * 0.4);        // le mois d'ouverture (Halle, février) n'en est pas un
  const nov = m.mois.find((x) => x.mois === '2026-11');
  const ytd = m.mois.filter((x) => x.mois >= '2026-01').reduce((s, x) => s + x.caHt, 0);
  const c = parCp[m.cp].c;
  mag[m.nom] = { id: m.id, nom: m.nom, cp: m.cp, commune: infoCp[m.cp]?.commune, societe: m.societe, c, xy: px(c[1], c[0]),
    caMoyen: Math.round(complets.reduce((s, x) => s + x.caHt, 0) / complets.length), moisMoyenne: complets.length,
    premierMois: complets[0].mois, caNov: nov.caHt, caAnnee: ytd, tauxTfb: m.tauxAssistanceTfb,
    serie: m.mois.map((x) => x.caHt) };
}

/* --- les zones de chalandise des magasins : inventées (le CRM, lu par son API une fois codé) -------------------- */
for (const m of Object.values(mag)) {
  m.chalandise = contours.filter((c) => km(m.c, c.c) <= 8).map((c) => c.cp).sort();
  m.chalandiseBord = bord(m.chalandise);
}

/* --- les Masters : inventés -------------------------------------------------------------------------------------- */
const zoneA = contours.filter((c) => +c.cp >= 5000 && +c.cp < 8000 && km([50.50, 4.50], c.c) <= 15).map((c) => c.cp);
for (const cp of ['5030', '5031', '5032']) { if (!zoneA.includes(cp) && parCp[cp]) { zoneA.push(cp); } }   // Gembloux, ajoutée « à la main »
const zoneB = contours.filter((c) => +c.cp >= 1300 && +c.cp < 1500).map((c) => c.cp);
const origine = (zone, cp) => (zone === 'A' ? (['5030', '5031', '5032'].includes(cp) ? 'commune' : 'cercle') : 'province');
const masters = [
  { id: 'A', nom: 'Thomas Lambert', court: 'Th. Lambert', region: 'Charleroi – Sambre – Gembloux', couleur: '#8D1D2C', fond: 'rgba(141,29,44,.16)', taux: 1.5, depuis: '2026-09',
    cps: zoneA.sort(), magasins: ['Gosselies', 'Sombreffe'] },
  { id: 'B', nom: 'Claire Verhaegen', court: 'C. Verhaegen', region: 'Brabant wallon', couleur: '#4B3C8C', fond: 'rgba(75,60,140,.14)', taux: 1.5, depuis: '2026-11',
    cps: zoneB.sort(), magasins: ['Corbais'] }
];
for (const ms of masters) {
  ms.bord = bord(ms.cps);
  ms.liste = ms.cps.map((cp) => ({ cp, commune: infoCp[cp]?.commune || '', origine: origine(ms.id, cp) }));
  // Le cheptel se DÉDUIT : les magasins dont le code postal est dans la zone.
  ms.magasins = Object.values(mag).filter((m) => ms.cps.includes(m.cp)).map((m) => m.nom);
}
for (const m of Object.values(mag)) { const ms = masters.find((x) => x.cps.includes(m.cp)); m.master = ms ? ms.id : null; }

/* --- les critères de novembre : inventés (seuils proposés, à régler) ------------------------------------------------
   Chaque critère a sa grille de paliers, réglable : le premier palier atteint donne son pourcentage de la part du
   critère ; sous le dernier palier, 0. Tâches (Sam, 03/12/2026) : 100 % faites → toute la part, 90 % → 90 %,
   80 % → 80 %. Les trois autres restent en tout ou rien (un seul palier), en attendant sa décision. */
const CRITERES = [
  { k: 'google', nom: 'Google', poids: 30, mesure: 'note Google', unite: '', paliers: [[4.5, 100]] },
  { k: 'taches', nom: 'Tâches', poids: 30, mesure: 'tâches faites', unite: ' %', paliers: [[100, 100], [90, 90], [80, 80]] },
  { k: 'objectif', nom: 'Objectif', poids: 30, mesure: 'CA du mois / objectif', unite: ' %', paliers: [[100, 100]] },
  { k: 'visites', nom: 'Visites', poids: 10, mesure: 'visites du cadre faites', unite: ' %', paliers: [[100, 100]] }
];
const palier = (c, v) => { for (const [seuil, p] of c.paliers) { if (v >= seuil) { return p; } } return 0; };
const notes = {
  Gosselies: { google: 4.6, avis: 312, taches: 100, objectifNov: 60000, visites: [2, 2], budgetAn: 650000 },
  Sombreffe: { google: 4.3, avis: 188, taches: 91, objectifNov: 61000, visites: [1, 1], budgetAn: 610000 },
  Corbais: { google: 4.7, avis: 540, taches: 84, objectifNov: 150000, visites: [0, 1], budgetAn: 1800000 },
  Halle: { google: 4.4, avis: 96, taches: 88, objectifNov: 58000, visites: [2, 2], budgetAn: 560000 }
};
/* Les demandes de la marque en novembre (inventé) : tâches attendues, et celles restées pas faites, par nom. « Faite » =
   rendue dans le panel (photo, note du consultant ou statut fait), comme la compte con_tache_jour (Contrôle des tâches). */
const demandes = {
  Gosselies: { attendues: 124, manquees: [] },
  Sombreffe: { attendues: 123, manquees: [['Relevé des températures du soir', 5], ['Photo du comptoir à l’ouverture', 4], ['Nettoyage de la trancheuse', 2]] },
  Corbais: { attendues: 124, manquees: [['Photo du comptoir à l’ouverture', 9], ['Étiquetage des allergènes', 6], ['Relevé des températures du soir', 5]] },
  Halle: { attendues: 121, manquees: [['Relevé des températures du soir', 8], ['Photo de la vitrine', 7]] }
};
for (const [nom, n] of Object.entries(notes)) {
  const m = mag[nom];
  m.google = n.google; m.avis = n.avis; m.visites = n.visites;
  m.demandes = demandes[nom]; m.demandes.pasFaites = m.demandes.manquees.reduce((s, x) => s + x[1], 0);
  m.demandes.faites = m.demandes.attendues - m.demandes.pasFaites;
  m.taches = Math.round(m.demandes.faites / m.demandes.attendues * 100);
  if (m.taches !== n.taches) { throw new Error(nom + ' : tâches ' + m.taches + ' % au lieu de ' + n.taches); }
  m.objectifNov = n.objectifNov; m.objectifPct = Math.round(m.caNov / n.objectifNov * 100);
  m.budgetAn = n.budgetAn; m.budgetAuNov = Math.round(n.budgetAn * 11 / 12); m.budgetPct = Math.round(m.caAnnee / m.budgetAuNov * 100);
  const val = { google: n.google, taches: n.taches, objectif: m.objectifPct, visites: Math.round(n.visites[0] / n.visites[1] * 100) };
  m.obtenu = {}; m.points = {};
  for (const c of CRITERES) { m.obtenu[c.k] = palier(c, val[c.k]); m.points[c.k] = c.poids * m.obtenu[c.k] / 100; }
  m.ok = Object.fromEntries(CRITERES.map((c) => [c.k, m.obtenu[c.k] === 100]));
  m.part = CRITERES.reduce((s, c) => s + m.points[c.k], 0);
  const ms = masters.find((x) => x.id === m.master);
  if (ms) { m.redevanceMax = Math.round(m.caNov * ms.taux / 100); m.redevance = Math.round(m.caNov * ms.taux / 100 * m.part / 100); }
}
/* --- les actions fantômes : la valeur du cheptel et du réseau (méthode à choisir : un multiple du CA HT annuel) ----- */
const VALEUR = { multiple: 0.7, primePourMille: 1 };
for (const m of Object.values(mag)) { m.ca12 = m.caMoyen * 12; m.valeur = Math.round(m.ca12 * VALEUR.multiple); }
const valeurReseau = Object.values(mag).reduce((s, m) => s + m.valeur, 0);
VALEUR.reseau = valeurReseau; VALEUR.ca12 = Object.values(mag).reduce((s, m) => s + m.ca12, 0);
VALEUR.prime = Math.round(valeurReseau * VALEUR.primePourMille / 1000);
for (const ms of masters) {
  const ms_ = ms.magasins.map((n) => mag[n]);
  ms.valeurCheptel = ms_.reduce((s, m) => s + m.valeur, 0);
  ms.partReseau = Math.round(ms.valeurCheptel / valeurReseau * 100);
  ms.prime = VALEUR.prime;
  ms.caNov = ms_.reduce((s, m) => s + m.caNov, 0);
  ms.caMoyen = ms_.reduce((s, m) => s + m.caMoyen, 0);
  ms.redevanceMax = ms_.reduce((s, m) => s + m.redevanceMax, 0);
  ms.redevance = ms_.reduce((s, m) => s + m.redevance, 0);
}

/* --- quelques repères sur la carte --------------------------------------------------------------------------------- */
const reperes = [['Charleroi', 50.411, 4.444], ['Namur', 50.467, 4.867], ['Wavre', 50.717, 4.601], ['Nivelles', 50.598, 4.328],
  ['Gembloux', 50.561, 4.692], ['Fleurus', 50.483, 4.550], ['Braine-l’Alleud', 50.683, 4.368], ['Jodoigne', 50.725, 4.870], ['Bruxelles', 50.846, 4.352]]
  .map(([n, lat, lng]) => ({ n, xy: px(lng, lat) }));

const D = {
  lu: src.lu_le, mois: '2026-11', largeur: LARG, hauteur: HAUT,
  fond: visibles.map((c) => ({ cp: c.cp, d: chemin(c.g), commune: infoCp[c.cp]?.commune || '' })),
  masters, magasins: Object.values(mag), criteres: CRITERES, reperes, valeur: VALEUR
};
fs.writeFileSync(path.join(ICI, 'donnees.js'), '/* GÉNÉRÉ par generer.cjs — ne pas modifier à la main. */\nwindow.FM = ' + JSON.stringify(D) + ';\n');
console.log('valeur du réseau', VALEUR.reseau, 'prime 1 ‰', VALEUR.prime, masters.map((m) => m.id + ' cheptel ' + m.valeurCheptel + ' (' + m.partReseau + ' %)').join(' · '));
console.log('donnees.js :', D.fond.length, 'codes postaux ·', masters.map((m) => m.id + ' ' + m.cps.length + ' codes, ' + m.magasins.join('+') + ', ' + m.redevance + ' / ' + m.redevanceMax + ' €').join(' · '));
for (const m of Object.values(mag)) { console.log(m.nom, m.cp, 'moy', m.caMoyen, '(' + m.moisMoyenne + ' mois)', 'nov', m.caNov, 'obj', m.objectifPct + '%', 'budget', m.budgetPct + '%', 'part', m.part, 'red', m.redevance, '/', m.redevanceMax, 'chal', m.chalandise.length, 'master', m.master); }
