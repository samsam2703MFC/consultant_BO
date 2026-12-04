/* « La graisse des documents » (04/12/2026) : chaque document composé du dashboard magasin, rendu par le moteur du cockpit
 * (rapPdfRendu, wkhtmltopdf 0.12.6.1 patché, le même qu'en production) sur le banc (TF Buddy simulé, magasin 3, données
 * fictives), avant puis après la correction des polices ; puis une planche par document, avant | après.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/documents-graisse/capturer.cjs rendre <dossier-avant>    (le code d'aujourd'hui)
 *   node panel/docs/maquettes/documents-graisse/capturer.cjs rendre <dossier-A>        (proposition.diff appliqué)
 *   node panel/docs/maquettes/documents-graisse/capturer.cjs rendre <dossier-B>        (proposition-B.diff appliqué)
 *   node panel/docs/maquettes/documents-graisse/capturer.cjs planches <dossier-avant> <dossier-A> <dossier-B>
 * Les PDF restent dans les dossiers donnés (hors dépôt) ; seules les planches sont écrites ici. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../..'), BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const jour = d => new Date(Date.now() + d * 864e5).toISOString().slice(0, 10);
const moisPasse = (() => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() - 1); return d.toISOString().slice(0, 7); })();
// [fichier, titre, module du banc ou null (extras.php), paramètres, page montrée]
const DOCS = [
  ['01-facture', 'Facture', 'factures', { type: 'facture', id: 6002 }],
  ['02-facture-en', 'Facture (anglais ; le néerlandais reste l’original de TF Buddy)', 'factures', { type: 'facture', id: 6014, lang: 'en' }],
  ['03-note-de-credit', 'Note de crédit', 'factures', { type: 'correction', id: 7001, facture: 6002 }],
  ['04-factures-du-mois', 'Factures du mois', 'factures', { type: 'recap', periode: moisPasse }],
  ['05-correction-de-vente', 'Correction de vente', 'caisse', { type: 'correction', id: 91 }],
  ['06-controle-caisse', 'Contrôle de la caisse', 'caisse', { type: 'controle', du: jour(-6), au: jour(0) }],
  ['07-bon-de-commande', 'Bon de commande', 'achats', { type: 'commande', id: 502 }],
  ['08-demande-d-achat', 'Demande d’achat', 'achats', { type: 'demande', id: 366 }],
  ['09-inventaire', 'Inventaire', 'achats', { type: 'inventaire', id: 612 }],
  ['10-tarif-fournisseur', 'Tarif fournisseur', 'achats', { type: 'tarif', id: 11 }],
  ['11-liste-des-prix', 'Liste des prix', 'produits', { type: 'tarifs' }],
  ['12-liste-des-prix-b2b-nl', 'Liste des prix entreprises (néerlandais)', 'produits', { type: 'tarifs', public: 'b2b', lang: 'nl' }],
  ['13-periode', 'Période de vente', 'produits', { type: 'periode', id: 14 }],
  ['14-periodes', 'Périodes de vente', 'produits', { type: 'periodes', ids: '14,15' }],
  ['15-pertes', 'Pertes', 'produits', { type: 'pertes', du: jour(-29), au: jour(0) }],
  ['16-pertes-detail', 'Pertes · détail', 'produits', { type: 'pertes-detail', du: jour(-29), au: jour(0) }],
  ['17-liste-de-production', 'Liste de production', 'production', { type: 'liste', date: jour(0) }],
  ['18-fiche-de-production', 'Fiche de production', 'preparation', { type: 'production', date: jour(0) }],
  ['19-fiches-de-preparation', 'Fiches de préparation', 'preparation', { type: 'fiches', date: jour(0) }],
  ['20-objectifs-du-mois', 'Objectifs du mois', 'rapports', { type: 'objectifs', mois: moisPasse }],
  ['21-ventes-par-produit', 'Ventes par produit', null],
  ['22-rapport-du-mois-page-refaite', 'Rapport du mois, page refaite (page 2 ici, 5 en vrai)', null, null, 2],
  ['23-factures-reportees', 'Factures reportées (document seul)', null],
];
const [mode, A, B, C] = process.argv.slice(2);

async function rendre(dir) {
  fs.mkdirSync(dir, { recursive: true });
  for (const [nom, , mod, q] of DOCS) {
    if (!mod) { continue; }
    const r = await fetch(BANC + '/dashboard/' + mod + '/document?' + new URLSearchParams(Object.assign({ shop: 3 }, q)), { headers: { 'X-TFB-Jeton': JETON } });
    const b = Buffer.from(await r.arrayBuffer());
    if (!r.ok || b.subarray(0, 4).toString() !== '%PDF') { console.log('✗', nom, r.status, b.subarray(0, 120).toString()); continue; }
    fs.writeFileSync(path.join(dir, nom + '.pdf'), b);
  }
  console.log(execFileSync('php', [path.join(__dirname, 'extras.php'), dir], { cwd: RACINE }).toString().trim());
  for (const [nom, , , , page] of DOCS) {
    const f = path.join(dir, nom + '.pdf'); if (!fs.existsSync(f)) { continue; }
    const p = String(page || 1);
    execFileSync('pdftoppm', ['-png', '-r', '150', '-f', p, '-l', p, '-singlefile', f, path.join(dir, nom)]);
    const polices = execFileSync('pdffonts', ['-f', p, '-l', p, f]).toString().split('\n').slice(2).map(l => l.split(/\s+/)[0]).filter(Boolean).map(n => n.replace(/^[A-Z]{6}\+/, ''));
    fs.writeFileSync(path.join(dir, nom + '.polices.json'), JSON.stringify([...new Set(polices)]));
    console.log('✓', nom, [...new Set(polices)].join(', '));
  }
}

async function planches(avant, apresA, apresB) {
  const b = await pw.chromium.launch();
  const p = await b.newPage({ viewport: { width: 2100, height: 1000 }, deviceScaleFactor: 1 });
  const img = f => 'data:image/png;base64,' + fs.readFileSync(f).toString('base64');
  const pol = f => fs.existsSync(f) ? JSON.parse(fs.readFileSync(f, 'utf8')).join(', ') : '?';
  for (const [nom, titre] of DOCS) {
    const cols = [['Avant (en ligne aujourd’hui)', avant, '#8D1D2C'], ['A · texte Light, accents Medium (design system des documents)', apresA, '#3f7a52'],
      ['B · texte Medium, accents en gras', apresB, '#3f7a52']];
    if (cols.some(([, d]) => !fs.existsSync(path.join(d, nom + '.png')))) { console.log('✗', nom, 'image manquante'); continue; }
    const col = (lab, f, pf, coul) => `<div class="c"><div class="lab" style="color:${coul}">${lab}</div><div class="pol">polices du PDF : ${pol(pf)}</div>
      <div class="page"><img src="${img(f)}"></div><div class="zoom"><img src="${img(f)}"></div></div>`;
    await p.setContent(`<!doctype html><html><head><meta charset="utf-8"><style>
      body{margin:0;background:#f2efea;font:14px/1.4 system-ui,sans-serif;color:#1c1a17;padding:22px 26px}
      h1{font-size:19px;margin:0 0 4px} .s{color:#6b5f52;margin:0 0 16px}
      .g{display:grid;grid-template-columns:1fr 1fr 1fr;gap:24px} .lab{font-weight:600;font-size:16px} .pol{font-size:12px;color:#6b5f52;margin:2px 0 8px}
      .page{background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18)} .page img{width:100%;display:block}
      .zoom{margin-top:14px;height:300px;overflow:hidden;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18)} .zoom img{width:280%;display:block;transform:translate(-3%,-19%)}
    </style></head><body><h1>${titre}</h1><p class="s">Le même document, mêmes données fictives (banc), rendu par wkhtmltopdf comme en production. Dessous : le corps de la page, agrandi.</p>
      <div class="g">${cols.map(([lab, d, c]) => col(lab, path.join(d, nom + '.png'), path.join(d, nom + '.polices.json'), c)).join('')}</div></body></html>`);
    await p.waitForTimeout(150);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true });
    console.log('✓ planche', nom);
  }
  await b.close();
}

(async () => {
  if (mode === 'rendre' && A) { await rendre(path.resolve(A)); }
  else if (mode === 'planches' && A && B && C) { await planches(path.resolve(A), path.resolve(B), path.resolve(C)); }
  else { console.log('usage : capturer.cjs rendre <dossier> | planches <avant> <A> <B>'); process.exitCode = 2; }
})();
