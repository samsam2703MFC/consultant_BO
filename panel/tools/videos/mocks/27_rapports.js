/* Les chiffres › Rapports (vue=rapports), l'onglet Ventes et marge : les routes lues par panel/public/dashboard/rapports.js,
 * aux formes de panel/src/rapports_tfb.php (ep_rapports_marge, ep_rapports_document).
 *   GET /dashboard/rapports/marge?shop=&du=&au=        la période : résumé, groupes, produits (la liste à plat), joursMax
 *   GET /dashboard/rapports/document?type=marge-…      les fichiers : l'A4 en grand (une page composée), le reste en octets
 * Tout est FICTIF (donnees/, écrit par donnees/generer_rapports.php depuis le banc des rapports) : le Magasin démo, des
 * produits et des montants inventés. */
'use strict';
const fs = require('fs');
const path = require('path');

const SEMAINE = JSON.parse(fs.readFileSync(path.join(__dirname, 'donnees/rapports-marge-semaine.json'), 'utf8'));
const A4 = path.join(__dirname, 'donnees/rapports-a4-jour.html');

module.exports = function (m, p, q) {
  if (m === 'GET' && p === '/dashboard/rapports/marge') {
    return Object.assign({}, SEMAINE, { du: q.get('du') || SEMAINE.du, au: q.get('au') || SEMAINE.au });
  }
  if (m === 'GET' && p === '/dashboard/rapports/document' && /^marge-/.test(q.get('type') || '')) {
    const t = q.get('type');
    if (t === 'marge-a4' || t === 'marge-pdf') {
      // À l'écran (l'aperçu des documents), la page A4 garde une marge : le PDF l'aurait par son gabarit.
      const html = fs.readFileSync(A4, 'utf8').replace('</head>', '<style>@media screen{html{background:#fff}body{max-width:780px;margin:28px auto;padding:0 36px}}</style></head>');
      return { __body: html, type: 'text/html; charset=utf-8', headers: { 'X-Document': 'compose' } };
    }
    if (t === 'marge-xlsx') {
      return { __body: Buffer.from('PK fictif'), type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        headers: { 'Content-Disposition': 'attachment; filename="Ventes-et-marge-Magasin-demo.xlsx"' } };
    }
    return { __body: 'Produit;Vendus\n', type: 'text/csv; charset=utf-8', headers: { 'Content-Disposition': 'attachment; filename="Ventes-et-marge-Magasin-demo.csv"' } };
  }
  return undefined;
};
