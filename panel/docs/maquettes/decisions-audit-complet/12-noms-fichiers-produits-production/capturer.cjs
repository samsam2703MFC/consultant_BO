/* Décision 12 de l'audit complet du 05/12/2026 (part 4, le reste d'A2) : le nom de fichier de l'original de TF Buddy pour
 * les documents des Produits et de la Production. Aujourd'hui l'original a son propre nom ; proposé : le nom du composé,
 * suffixé « _TF-Buddy » (la règle déjà en place à la Caisse et aux Factures).
 * Point sans écran : l'avant / après est le fichier téléchargé. Les noms sont LUS au banc (l'en-tête Content-Disposition
 * de chaque document, composé puis `original=1`), TF Buddy simulé, magasin 3, données FICTIVES ; le nom proposé est
 * calculé depuis le nom du composé lu. Rien ne sort de 127.0.0.1. Les dates des noms sont celles du jour de la capture.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 \
 *     php -S 127.0.0.1:8740 panel/docs/maquettes/clients-panel/banc/banc.php &            (depuis la racine du dépôt)
 *   node panel/docs/maquettes/decisions-audit-complet/12-noms-fichiers-produits-production/capturer.cjs
 * Images : avant.png (les noms d'aujourd'hui), apres.png (les noms proposés, même tableau), planche.png (les deux, en colonnes).
 * Après le code (décision de Sam : sans « TF Buddy » dans le nom) : `ETAPE=code node …/capturer.cjs` relit les noms au
 * banc et fait code.png seule (le même tableau, l'original lu ; plus la Caisse et les Factures par le récapitulatif du mois,
 * Ventes et marge et les mouvements de stock, qui suivent la même règle). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8740', CODE = process.env.ETAPE === 'code';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { throw new Error('le banc seulement (127.0.0.1)'); }
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const jour = d => new Date(Date.now() + d * 864e5).toISOString().slice(0, 10);
// [numéro du document dans l'audit, libellé, module, paramètres, vrai si hors de la liste de la décision]
const DOCS = [
  ['11', 'Liste des prix, en français', 'produits', { type: 'tarifs' }],
  ['12', 'Prix entreprises, en français', 'produits', { type: 'tarifs', public: 'b2b' }],
  ['12', 'Prix entreprises, en néerlandais', 'produits', { type: 'tarifs', public: 'b2b', lang: 'nl' }],
  ['13', 'Période de vente', 'produits', { type: 'periode', id: 14 }],
  ['15', 'Pertes', 'produits', { type: 'pertes', du: jour(-29), au: jour(0) }, true],
  ['16', 'Pertes, détail', 'produits', { type: 'pertes-detail', du: jour(-29), au: jour(0) }],
  ['17', 'Liste de production', 'production', { type: 'liste', date: jour(0) }],
];
// Après le code : les autres originaux qui ont un composé (même règle), et un original sans composé (il garde son nom).
if (CODE) {
  DOCS.push(['—', 'Mouvements de stock (CSV)', 'produits', { type: 'mouvements', du: jour(-29), au: jour(0) }],
    ['—', 'Factures du mois', 'factures', { type: 'recap', periode: jour(-30).slice(0, 7) }],
    ['—', 'Ventes et marge', 'rapports', { type: 'marge-pdf', du: jour(-29), au: jour(0) }],
    ['—', 'Liste des prix, en italien (sans composé)', 'produits', { type: 'tarifs', lang: 'it' }]);
}

/** Le nom de fichier qu'une route du banc donne (Content-Disposition), et si le document est composé (X-Document). */
async function nom(mod, q, original) {
  const r = await fetch(BASE + '/api/cockpit/dashboard/' + mod + '/document?' + new URLSearchParams(Object.assign({ shop: 3 }, q, original ? { original: 1 } : {})), { headers: { 'X-TFB-Jeton': JETON } });
  await r.arrayBuffer();
  const m = /filename="([^"]+)"/.exec(r.headers.get('content-disposition') || '');
  if (!r.ok || !m) { throw new Error(mod + ' ' + JSON.stringify(q) + (original ? ' (original)' : '') + ' : HTTP ' + r.status + ', pas de nom de fichier'); }
  if (!original && r.headers.get('x-document') !== 'compose' && !(CODE && (q.type === 'mouvements' || q.lang === 'it'))) { throw new Error(mod + ' ' + JSON.stringify(q) + ' : pas un document composé'); }
  return m[1];
}

const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const CSS = `body{margin:0;background:#fff;font:14px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
  .b{padding:20px 24px 18px} h2{font-size:15px;margin:0 0 12px;font-weight:650}
  table{border-collapse:collapse} th{font-weight:400;font-size:12.5px;color:#7a736a;text-align:left;padding:0 22px 6px 0;border-bottom:1px solid #d9d2c8;vertical-align:bottom;white-space:nowrap}
  th b{display:block;font-weight:650;font-size:14px;color:#2b2b2b}
  td{padding:7px 22px 7px 0;border-bottom:1px solid #eee9e2;vertical-align:top;white-space:nowrap} td.d{color:#2b2b2b} td.d span{color:#7a736a}
  td.f{font:12.5px/1.55 ui-monospace,Menlo,Consolas,monospace} td.f b{font-weight:700} .g{color:#7a736a}
  p.n{margin:12px 0 0;color:#7a736a;font-size:13px;white-space:normal}`;
/** Le nom proposé, le suffixe en gras. */
const propose = f => esc(f.replace(/\.pdf$/, '')) + '<b>_TF-Buddy</b>.pdf';
const doc = l => `<td class="d">${l.n === '—' ? '' : l.n + ' · '}${esc(l.t)}${l.hors ? ' <span>(même code que 16)</span>' : ''}</td>`;

async function image(b, html, largeur, sortie, dsf) {
  const ctx = await b.newContext({ viewport: { width: largeur, height: 60 }, deviceScaleFactor: dsf });
  await ctx.route('**/*', r => /^(data|about):/.test(r.request().url()) ? r.continue() : r.abort());   // rien ne sort
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(150);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const L = [];
  for (const [n, t, mod, q, hors] of DOCS) {
    const l = { n, t, hors: !!hors, compose: await nom(mod, q, false), original: await nom(mod, q, true) };
    l.propose = l.compose.replace(/\.pdf$/, '') + '_TF-Buddy.pdf';
    L.push(l); console.log((n + ' ' + t).padEnd(38), l.compose, '|', l.original, '=>', l.propose);
  }
  // Aujourd'hui : deux documents différents sous le même nom d'original ? (compté sur ce qui est lu, rien d'écrit en dur)
  const par = {}; L.forEach(l => { (par[l.original] = par[l.original] || []).push(l); });
  const doubles = Object.values(par).filter(g => new Set(g.map(l => l.compose)).size > 1 && new Set(g.map(l => l.n + l.t.split(',')[0])).size > 1);
  const noteAvant = doubles.length ? 'Le même nom pour deux documents différents : ' + doubles.map(g => g.map(l => l.n + ' (' + l.t.toLowerCase() + ')').join(' et ')).join(' ; ') + '.' : '';
  const unique = new Set(L.map(l => l.propose)).size === L.length;
  const noteApres = unique ? 'Un nom par document ; composé et original se rangent côte à côte.' : '';
  const table = (titre, col, cell, note) => `<!doctype html><meta charset="utf-8"><style>${CSS}</style><div class="b"><h2>${titre}</h2>
    <table><thead><tr><th>Document</th><th>Le composé</th><th>${col}</th></tr></thead><tbody>
    ${L.map(l => `<tr>${doc(l)}<td class="f g">${esc(l.compose)}</td><td class="f">${cell(l)}</td></tr>`).join('')}</tbody></table>${note ? `<p class="n">${note}</p>` : ''}</div>`;
  const b = await pw.chromium.launch();
  const W = 1180;
  if (CODE) {
    // Le même tableau que apres.png, l'original LU au banc après le code. Un nom en double serait dit sous le tableau.
    L.forEach(l => { if (/sans composé/.test(l.t)) { l.compose = '—'; } });
    const avec = L.filter(l => l.compose !== '—'), memes = avec.filter(l => l.original === l.compose).length, n = avec.length;
    const noteCode = `L’original part sous le nom du composé pour ${memes} documents sur ${n} ; la liste des prix en italien, sans composé, garde le sien.`
      + (new Set(L.map(l => l.original)).size === L.length ? ' Un nom par document.' : ' Des noms en double.');
    await image(b, table('Codé : le fichier téléchargé', 'L’original de TF Buddy', l => esc(l.original), noteCode), W, 'code.png', 2);
    await b.close(); return;
  }
  await image(b, table('Aujourd’hui : le fichier téléchargé', 'L’original de TF Buddy', l => esc(l.original), noteAvant), W, 'avant.png', 2);
  await image(b, table('Proposé : le fichier téléchargé', 'L’original de TF Buddy', l => propose(l.compose), noteApres), W, 'apres.png', 2);
  // La planche : un seul tableau, « Aujourd'hui » et « Proposé » en colonnes voisines.
  const html = `<!doctype html><meta charset="utf-8"><style>${CSS}
    body{background:#efebe6;padding:26px 30px 30px;font-size:15px} h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 18px;font-size:15px;max-width:1500px}
    .c{display:inline-block;background:#fff;border:1px solid #cfc8c0;border-radius:6px;padding:18px 2px 16px 22px} td,th{font-size:inherit} td.f{font-size:13px} th{font-size:13px} th b{font-size:16px}</style>
    <h1>12 · Produits et Production : le nom de fichier de l’original de TF Buddy</h1>
    <p class="q">Proposé : la règle de la Caisse et des Factures, le nom du composé suffixé « _TF-Buddy ». Le nom du composé ne change pas. Noms lus au banc (données fictives) ; la date est celle du jour.</p>
    <div class="c"><table><thead><tr><th>Document</th><th>Le composé (ne change pas)</th><th><b>Aujourd’hui</b>l’original de TF Buddy</th><th><b>Proposé</b>l’original de TF Buddy</th></tr></thead><tbody>
    ${L.map(l => `<tr>${doc(l)}<td class="f g">${esc(l.compose)}</td><td class="f">${esc(l.original)}</td><td class="f">${propose(l.compose)}</td></tr>`).join('')}</tbody></table>
    ${noteAvant ? `<p class="n">Aujourd’hui, ${noteAvant.charAt(0).toLowerCase() + noteAvant.slice(1)}</p>` : ''}</div>`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 60 }, deviceScaleFactor: 1 });
  await ctx.route('**/*', r => /^(data|about):/.test(r.request().url()) ? r.continue() : r.abort());
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(150);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.querySelector('.c').getBoundingClientRect().right + 30)), height: 60 });
  await p.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
