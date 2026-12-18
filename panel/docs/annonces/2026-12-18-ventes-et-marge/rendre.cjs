/* La fiche A4 du franchisé en PDF : fiche-a4.html → Ventes-et-marge-mode-d-emploi.pdf (Chromium, A4, le pied de page). */
const path = require('path');
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage();
  await p.goto('file://' + path.join(__dirname, 'fiche-a4.html'));
  await p.waitForTimeout(800);
  await p.evaluate(() => document.fonts.ready);
  const pied = '<div style="width:100%;font-size:7px;color:#7a736a;padding:0 14mm;display:flex;justify-content:space-between;font-family:Arial">'
    + '<span>L’Atelier By · Dashboard magasin · Rapports › Ventes et marge · mis en ligne le 18/12/2026</span>'
    + '<span>Écrans du Magasin démo, chiffres fictifs · page <span class="pageNumber"></span> / <span class="totalPages"></span></span></div>';
  await p.pdf({ path: path.join(__dirname, 'Ventes-et-marge-mode-d-emploi.pdf'), format: 'A4', printBackground: true, preferCSSPageSize: true,
    displayHeaderFooter: true, headerTemplate: '<span></span>', footerTemplate: pied });
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
