/* Demande de Sam du 05/12/2026 : « ↻ Relire » relit tout l'Opérationnel, photos comprises.
 * La planche avant / après : l'écran ne change pas (le même bouton), ce qui change est ce que le clic relit. Elle se
 * fabrique à partir des deux mesures (avant.json, apres.json : mesurer.cjs) ; aucun chiffre n'y est écrit à la main, sauf
 * les lectures de la page Tâches (autres-pages.cjs), passées en arguments.
 *   node panel/docs/maquettes/relire-tout/generer.cjs <Tâches rouverte, avant> <Tâches rouverte, après>
 * Image : planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path');
const OUT = __dirname, lit = f => JSON.parse(fs.readFileSync(path.join(OUT, f), 'utf8'));
const [T_AVANT, T_APRES] = process.argv.slice(2).map(Number);
const A = lit('avant.json').clic1, B = lit('apres.json').clic1, B2 = lit('apres.json').clic2;

/* Chaque lecture de la page, dans l'ordre de l'écran, avec son nom à l'écran. */
const NOMS = [
  ['/exploitation/jour', 'Objectif et ventes du jour'],
  ['/ventes/stats', 'Ventes par heure et par produit'],
  ['/dashboard/caisse/resume-jour', 'Résumé de caisse du jour'],
  ['/exploitation/canaux', 'Canaux de vente'],
  ['/exploitation/promos', 'Promotions du jour'],
  ['/production/flux/suivi', 'Cuissons et suivi de la production'],
  ['/exploitation/invendus', 'Invendus'],
  ['/ventes/stock', 'Stock'],
  ['/ventes/commandes', 'Commandes clients'],
  ['/pwa/tasks', 'Tâches du jour'],
  ['/pwa/tasks/photos', 'Photos du contrôle qualité'],
  ['/pwa/tasks/nc', 'Non-conformités'],
  ['/exploitation/notes', 'Note du jour'],
  ['/soir/revue', 'Revue du soir'],
  ['/coffre/magasin', 'Coffre-fort'],
  ['/formation/continue/magasin', 'Dossier de formation'],
  ['/exploitation/periode', 'Frise des jours (deux mois)'],
  ['/ventes/mensuel', 'Ventes des 30 derniers mois'],
  ['/marketing/avis', 'Note Google'],
  ['/meta', 'Seuils du réseau'],
];
const duree = s => s >= 120 ? Math.round(s / 60) + ' min' : s + ' s';
const de = (L, p) => L.filter(x => x.p === p);
const inconnues = [...new Set(A.concat(B).map(x => x.p))].filter(p => !NOMS.some(([q]) => q === p));
if (inconnues.length) { throw new Error('Lecture sans nom : ' + inconnues.join(', ')); }

const GARDE_RESULTAT = { '/exploitation/jour': 180, '/exploitation/periode': 300 };
let changees = 0;
const lignes = NOMS.map(([p, nom]) => {
  const a = de(A, p), b = de(B, p);
  let avant, ca = '', garde = 0;
  if (!a.length) { avant = 'pas relues'; ca = 'ko'; }
  else {
    const m = /[?&]_cache=(\d+)/.exec(a[0].q);
    // Le Résultat se garde côté serveur sans `_cache` (rcServi) : le jour trois minutes (ep_exploitation_jour), le mois
    // en cours cinq minutes et un mois clos une heure (ep_exploitation_periode).
    garde = m ? +m[1] : (GARDE_RESULTAT[p] || 0);
    avant = garde ? 'relu, réponse gardée jusqu’à ' + duree(garde) + (p === '/exploitation/periode' ? ' (1 h pour un mois clos)' : '') : 'relu, sans réponse gardée';
    if (garde) { ca = 'at'; }
  }
  // « Calcul neuf » ne se dit que là où il change quelque chose : une lecture que le serveur gardait, ou pas relue.
  const neuf = b.length > 0 && b.every(x => /[?&]rafraichir=1/.test(x.q)) && (garde > 0 || !a.length);
  if (neuf) { changees++; }
  const apres = !b.length ? 'pas relu' : (neuf ? (a.length ? 'relu, calcul neuf' : 'relues, liens neufs') : 'relu comme aujourd’hui');
  return `<tr><td>${nom}</td><td class="${ca}">${avant}</td><td class="${neuf ? 'ok' : ''}">${apres}</td></tr>`;
}).join('');
const n = L => L.length, neufs = L => L.filter(x => /[?&]rafraichir=1/.test(x.q)).length;

const html = `<!doctype html><meta charset="utf-8"><style>
  body{margin:0;padding:28px 32px 30px;background:#efebe6;font:15px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b;width:980px}
  h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 20px}
  table{border-collapse:collapse;width:100%;background:#fff;border:1px solid #cfc8c0;border-radius:6px}
  th,td{text-align:left;padding:7px 14px;border-bottom:1px solid #ece6df;font-size:14.5px} tr:last-child td{border-bottom:0}
  th{font-size:12.5px;letter-spacing:.04em;text-transform:uppercase;color:#777;font-weight:600}
  td.ko{color:#b3261e;font-weight:600} td.at{color:#8a6a12} td.ok{color:#1d7a46;font-weight:600}
  tfoot td{font-weight:650;border-top:1px solid #cfc8c0;background:#faf8f5}
  h2{font-size:16px;margin:24px 0 8px} p{margin:0 0 6px} .n{color:#555;font-size:14px}</style>
  <h1>« ↻ Relire » sur l’Opérationnel : ce qu’un clic relit</h1>
  <p class="q">L’écran ne change pas : le même bouton, au même endroit. Mesuré sur le vrai code du dashboard, devant un serveur simulé.</p>
  <table><thead><tr><th>Bloc de la page</th><th>Aujourd’hui</th><th>Proposé</th></tr></thead><tbody>${lignes}</tbody>
  <tfoot><tr><td>Un clic</td><td>${n(A)} lectures, ${A.filter(x => /[?&]_cache=/.test(x.q) || GARDE_RESULTAT[x.p]).length} par une réponse gardée</td><td>${n(B)} lectures, ${changees} blocs relus pour de bon</td></tr></tfoot></table>
  <h2>Les autres pages</h2>
  <table><thead><tr><th>Après un clic sur « ↻ Relire »</th><th>Aujourd’hui</th><th>Proposé</th></tr></thead><tbody>
  <tr><td>Ouvrir Tâches, déjà lue avant le clic</td><td class="${T_AVANT ? '' : 'ko'}">${T_AVANT} lecture${T_AVANT > 1 ? 's' : ''} : les chiffres d’avant restent</td><td class="ok">${T_APRES} lectures : la page se relit une fois</td></tr>
  <tr><td>Deuxième clic dans la même minute</td><td>${n(lit('avant.json').clic2)} lectures</td><td>${n(B2)} lectures, ${neufs(B2)} en calcul neuf : comme aujourd’hui</td></tr></tbody></table>
  <h2>Ce qui ne change pas</h2>
  <p class="n">La relecture automatique de l’Opérationnel, toutes les deux minutes, reste celle d’aujourd’hui : sans les photos, avec les réponses gardées.</p>
  <p class="n">La ligne « panel : connexion API refusée (HTTP 401) » reste tant que TF Buddy refuse le compte consultant : relire ne ramène pas les photos, corriger le compte oui.</p>`;

(async () => {
  const b = await pw.chromium.launch();
  const p = await (await b.newContext({ viewport: { width: 1044, height: 300 }, deviceScaleFactor: 2 })).newPage();
  await p.setContent(html); await p.waitForTimeout(200);
  await p.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true });
  console.log('✓ planche.png');
  await b.close();
})();
