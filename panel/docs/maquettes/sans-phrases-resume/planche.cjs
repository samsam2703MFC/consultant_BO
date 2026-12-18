/* La planche avant / après : chaque écran recadré sur sa zone de contenu (sans le rail), avant à gauche, après à droite. */
const pw = require('playwright'), fs = require('fs'), path = require('path');
const N = ['1-rapports-reseau', '2-rapports-efficacite', '3-rapports-objectifs', '4-caisse-tickets', '5-factures-emises', '6-produits-tarifs', '7-achats-stock'];
const T = { '1-rapports-reseau': 'Rapports › Réseau', '2-rapports-efficacite': 'Rapports › Efficacité', '3-rapports-objectifs': 'Rapports › Objectifs', '4-caisse-tickets': 'Caisse › Tickets', '5-factures-emises': 'Factures › Émises', '6-produits-tarifs': 'Produits › Tarifs', '7-achats-stock': 'Achats › Stock' };
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(__dirname, f)).toString('base64');
const html = `<html><body style="margin:0;padding:28px;background:#f7f3ed;font:15px system-ui;color:#2b2b2b">
<h1 style="font-weight:400;margin:0 0 6px">Retirer les phrases de résumé au-dessus des tableaux</h1>
<p style="margin:0 0 22px;color:#777">Avant à gauche, après à droite · banc, données FICTIVES · 18/12/2026</p>
${N.map(n => `<h2 style="font-weight:500;font-size:16px;margin:24px 0 8px">${T[n]}</h2><div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
<div style="overflow:hidden;height:520px;border:1px solid #e3ddd5;border-radius:8px"><img src="${img('avant-' + n + '.png')}" style="width:211%;margin-left:-35.5%"></div>
<div style="overflow:hidden;height:520px;border:1px solid #e3ddd5;border-radius:8px"><img src="${img('apres-' + n + '.png')}" style="width:211%;margin-left:-35.5%"></div></div>`).join('')}
</body></html>`;
(async () => { const b = await pw.chromium.launch(); const p = await b.newPage({ viewport: { width: 1500, height: 900 } }); await p.setContent(html); await p.waitForTimeout(500); await p.screenshot({ path: path.join(__dirname, 'planche.png'), fullPage: true }); await b.close(); console.log('planche.png'); })();
