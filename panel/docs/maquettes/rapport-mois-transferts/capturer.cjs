/* Rapport du mois de TF Buddy : la page « Document de transfert » (04/12/2026, Sam, sur une capture de la page 5 / 5 :
 * « cette page dans le rapport mensuel doit être retravaillée comme les autres au design system »).
 * Maquette seule : rien n'est codé. Données FICTIVES (magasin, factures, clients, montants). L'avant imite la page telle
 * que TF Buddy la rend (police à empattements, en-têtes rouges, une ligne par article) ; les après prennent le gabarit
 * des pages 1 à 4 du même PDF (en-tête L'Atelier, « Document de caisse », filet Ruby, tableaux légers).
 *   node panel/docs/maquettes/rapport-mois-transferts/capturer.cjs        (depuis la racine du dépôt)
 * Images : avant.png, apres-A.png (les lignes de TF Buddy), apres-B.png (une ligne par facture, date et taux), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname;
const LOGO = 'data:image/png;base64,' + fs.readFileSync(path.join(__dirname, '../../../../shared/public/assets/img/logo.png')).toString('base64');
const MAG = { nom: 'Atelier by Exemple - Ville', rue: 'Rue Fictive 1', cp: '0000 Ville', tva: 'BE0000.000.000' };
// Les lignes telles que TF Buddy les donne (une par article) : [facture, client, vente, mois source, mois cible, taux, HT, TTC].
const L = [
  ['260501', '', '2026-10-07', '2026-10', '2026-11', 6, 21.70, 23.00], ['260501', '', '2026-10-07', '2026-10', '2026-11', 6, 70.75, 75.00],
  ['260512', 'Bureau Fictif Bêta', '2026-10-01', '2026-10', '2026-11', 6, 2.36, 2.50], ['260512', 'Bureau Fictif Bêta', '2026-10-01', '2026-10', '2026-11', 6, 2.83, 3.00],
  ['260512', 'Bureau Fictif Bêta', '2026-10-01', '2026-10', '2026-11', 6, 1.98, 2.10],
  ...[12.50, 12.50, 14.00, 12.50, 12.50, 25.00, 14.00].map(t => ['260513', 'Société Fictive Alpha', '2026-10-01', '2026-10', '2026-11', 6, Math.round(t / 1.06 * 100) / 100, t]),
];
const somme = (A, i) => Math.round(A.reduce((s, x) => s + x[i], 0) * 100) / 100;
const HT = somme(L, 6), TTC = somme(L, 7), TVA = Math.round((TTC - HT) * 100) / 100;
const pt = v => v.toFixed(2), eur = v => v.toLocaleString('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/ | /g, ' ') + ' €';
const jj = d => d.split('-').reverse().join('/');
const pied = n => `<div class="pied"><span>${MAG.nom} · ${MAG.rue}, ${MAG.cp} · TVA ${MAG.tva}</span><span>Page ${n} / 5</span></div>`;

/** AVANT : la page de TF Buddy (FreeSerif, en-têtes Ruby sur fond crème, points décimaux, une ligne par article). */
function avant() {
  return `<style>
    body{margin:0;background:#fff}.pg{width:794px;height:1123px;box-sizing:border-box;padding:46px 53px 0;position:relative;font-family:FreeSerif,'Liberation Serif',serif;color:#111}
    h1{font-size:21px;margin:0 0 10px} p{margin:0 0 9px;font-size:14px} h3{font-size:15px;margin:22px 0 8px}
    table{width:100%;border-collapse:collapse;font-size:13px;margin-top:14px} th{background:#f3eee9;color:#8b1e2d;text-align:left;padding:7px 6px;font-weight:700}
    td{padding:6px 6px 8px;vertical-align:top} .r{text-align:right} .c{color:#555;font-size:12.5px}
    .note{font-style:italic;font-size:11.5px;margin-top:26px}
    .pied{position:absolute;left:53px;right:53px;bottom:26px;border-top:1px solid #ddd;padding-top:8px;display:flex;justify-content:space-between;font:8.5px 'Liberation Sans',Arial,sans-serif;color:#888}</style>
    <div class="pg"><h1>Document de transfert - entrees de facturation</h1><p>Mois: 2026-11</p><p>Factures émises ce mois-ci pour des ventes des mois précédents.</p>
    <p style="margin-top:14px">${MAG.nom} - ${MAG.rue}, ${MAG.cp} - ${MAG.tva}</p>
    <h3>Résumé</h3><p style="font-size:13px">Total HT : ${pt(HT)} | TVA : ${pt(TVA)} | Total TTC : ${pt(TTC)}</p><p style="font-size:13px">Factures : 3 | Transactions : 3</p>
    <table><tr><th>Facture / Client</th><th>Vente</th><th>Mois source</th><th>Mois cible</th><th>TVA</th><th class="r">HT</th><th class="r">TTC</th></tr>
    ${L.map(x => `<tr><td><b>${x[0]}</b>${x[1] ? `<br><span class="c">${x[1].toUpperCase()}</span>` : ''}</td><td>${x[2]}</td><td>${x[3]}</td><td>${x[4]}</td><td>${x[5]}</td><td class="r">${pt(x[6])}</td><td class="r">${pt(x[7])}</td></tr>`).join('')}</table>
    <table style="margin-top:34px"><tr><th>Taux de TVA</th><th class="r">Base HT</th><th class="r">Montant TVA</th></tr><tr><td>6</td><td class="r">${pt(HT)}</td><td class="r">${pt(TVA)}</td></tr></table>
    <p class="note">Note : ce document est informatif et ne modifie pas le document de caisse, les totaux de caisse ni les fichiers CSV.</p>${pied(5)}</div>`;
}

/** APRÈS : le gabarit des pages 1 à 4. `grouper` : une ligne par facture, date de vente et taux (variante B). */
function apres(grouper) {
  let R = L.map(x => ({ f: x[0], c: x[1], v: x[2], t: x[5], ht: x[6], ttc: x[7] }));
  if (grouper) {
    const G = new Map();
    R.forEach(r => { const k = r.f + '|' + r.v + '|' + r.t; const g = G.get(k); if (g) { g.ht += r.ht; g.ttc += r.ttc; g.n++; } else { G.set(k, Object.assign({ n: 1 }, r)); } });
    R = [...G.values()];
  }
  const ligne = r => `<tr><td>${r.f}${r.c ? `<div class="sous">${r.c}</div>` : ''}</td><td>${jj(r.v)}</td><td class="r">${r.t} %</td>
    <td class="r">${eur(r.ht)}</td><td class="r">${eur(r.ttc - r.ht)}</td><td class="r">${eur(r.ttc)}</td></tr>`;
  return `<style>
    body{margin:0;background:#fff}.pg{width:794px;height:1123px;box-sizing:border-box;padding:52px 53px 0;position:relative;font-family:Helvetica,'Liberation Sans',Arial,sans-serif;color:#222}
    .tete{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:2.5px solid #8b1e2d;padding-bottom:9px}
    .tete img{height:30px}.tete .d{text-align:right}.tete b{display:block;font-size:15px;letter-spacing:.06em}.tete span{font-size:10px;color:#777}
    h2{font-size:15.5px;font-weight:400;margin:30px 0 2px}.aide{font-size:10px;color:#666;margin:0 0 10px}
    .chif{display:grid;grid-template-columns:repeat(4,1fr);border-top:1px solid #ddd;border-bottom:1px solid #ddd;padding:12px 0 10px;margin:14px 0 6px}
    .chif small{display:block;font-size:8.5px;letter-spacing:.14em;color:#888;text-transform:uppercase}.chif b{font-size:12.5px}
    table{width:100%;border-collapse:collapse;font-size:11.5px}th{font-weight:400;font-size:8.5px;letter-spacing:.12em;text-transform:uppercase;color:#888;text-align:left;padding:4px 0 5px;border-bottom:1px solid #ccc}
    td{padding:5px 0 6px;border-bottom:1px solid #eee;vertical-align:top}.r{text-align:right}th.r{text-align:right}
    .sous{font-size:9.5px;color:#888;margin-top:1px}tr.tot td{border-bottom:none;border-top:1px solid #ccc;font-weight:700}
    .note{font-size:9.5px;color:#888;margin-top:22px}
    .pied{position:absolute;left:53px;right:53px;bottom:26px;border-top:1px solid #ddd;padding-top:8px;display:flex;justify-content:space-between;font-size:8.5px;color:#888}</style>
    <div class="pg"><div class="tete"><img src="${LOGO}"><div class="d"><b>DOCUMENT DE CAISSE</b><span>Novembre 2026 · édité le 04/12/2026</span></div></div>
    <h2>Factures reportées sur ce mois</h2><p class="aide">Factures émises en novembre 2026 pour des ventes des mois précédents.</p>
    <div class="chif"><div><small>Factures</small><b>3</b></div><div><small>Tickets</small><b>3</b></div><div><small>Total HTVA</small><b>${eur(HT)}</b></div><div><small>Total TVAC</small><b>${eur(TTC)}</b></div></div>
    <h2 style="margin-top:22px">Détail</h2><p class="aide">${grouper ? 'Une ligne par facture, date de vente et taux de TVA.' : 'Une ligne par article facturé, comme TF Buddy les donne.'}</p>
    <table><tr><th>Facture</th><th>Vente du</th><th class="r">Taux</th><th class="r">Base HTVA</th><th class="r">TVA</th><th class="r">Total TVAC</th></tr>
    ${R.map(ligne).join('')}<tr class="tot"><td>Total</td><td></td><td></td><td class="r">${eur(HT)}</td><td class="r">${eur(TVA)}</td><td class="r">${eur(TTC)}</td></tr></table>
    <h2>TVA par taux</h2>
    <table style="margin-top:8px"><tr><th>Taux</th><th class="r">Base HTVA</th><th class="r">TVA</th><th class="r">Total TVAC</th></tr>
    <tr><td>Ventes à 6 %</td><td class="r">${eur(HT)}</td><td class="r">${eur(TVA)}</td><td class="r">${eur(TTC)}</td></tr></table>
    <p class="note">Montants informatifs : ils ne modifient ni ce document de caisse, ni ses totaux, ni les fichiers CSV.</p>${pied(5)}</div>`;
}

async function planche(b) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const C = [['avant.png', 'Avant', 'la page 5 telle que TF Buddy la rend'], ['apres-A.png', 'Après A', 'au gabarit des pages 1 à 4, les lignes de TF Buddy'],
    ['apres-B.png', 'Après B (proposé)', 'au gabarit des pages 1 à 4, une ligne par facture']];
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px}.q{color:#555;margin:0 0 22px}.r{display:flex;gap:24px}.c{flex:0 0 476px}.t{font-weight:650;font-size:16px;margin:0 0 2px}.s{color:#666;font-size:13px;margin:0 0 8px}
    img{display:block;width:476px;border:1px solid #cfc8c0;background:#fff}</style>
    <h1>Rapport du mois : la page des factures reportées</h1><p class="q">Données fictives. Les pages 1 à 4 ne changent pas.</p>
    <div class="r">${C.map(c => `<div class="c"><p class="t">${c[1]}</p><p class="s">${c[2]}</p><img src="${img(c[0])}"></div>`).join('')}</div>`;
  const p = await (await b.newContext({ viewport: { width: 1540, height: 400 }, deviceScaleFactor: 1 })).newPage();
  await p.setContent(html); await p.waitForTimeout(200); await p.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche.png');
}

(async () => {
  const b = await pw.chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 794, height: 1123 }, deviceScaleFactor: 1 });
  for (const [f, h] of [['avant.png', avant()], ['apres-A.png', apres(false)], ['apres-B.png', apres(true)]]) {
    const p = await ctx.newPage(); await p.setContent('<!doctype html><meta charset="utf-8">' + h); await p.waitForTimeout(200);
    await p.screenshot({ path: path.join(OUT, f) }); console.log('✓', f); await p.close();
  }
  await planche(b);
  await b.close();
})();
