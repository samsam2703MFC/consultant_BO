/* Le rendu HTML → PDF de la capture du code (code.php) : Chromium par Playwright, le pied de TF Buddy en pied de page.
 *   node rendre.cjs page.html sortie.pdf "texte du pied" "Page n / N" */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const [, , html, sortie, gauche, droite] = process.argv;
const esc = s => String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;');
(async () => {
  const b = await pw.chromium.launch(); const p = await b.newPage();
  await p.goto('file://' + html);
  // Les boîtes de marge @page du gabarit (pied de Chromium) sont retirées : le pied est celui de TF Buddy.
  await p.addStyleTag({ content: '@page{margin:14mm 14mm 18mm;@bottom-left{content:none}@bottom-right{content:none}}' });
  await p.pdf({ path: sortie, format: 'A4', printBackground: true, displayHeaderFooter: true, headerTemplate: '<span></span>',
    footerTemplate: `<div style="width:100%;margin:0 14mm;border-top:1px solid #e6e0d8;padding-top:2.4mm;display:flex;justify-content:space-between;font:8.5px Helvetica,Arial,sans-serif;color:#8a8178"><span>${esc(gauche)}</span><span>${esc(droite)}</span></div>`,
    margin: { top: '14mm', bottom: '18mm', left: '14mm', right: '14mm' } });
  await b.close();
})();
