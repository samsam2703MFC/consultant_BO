/* Visio : lien partagé, sujets du helpdesk, compte rendu PDF — maquettes du 18/12/2026, à valider par Sam avant tout code.
 * maquette.html dessine les écrans APRÈS (HTML statique sur les jetons de docs/DESIGN_SYSTEM.md) ; les AVANT sont les captures du
 * code réel déjà faites pour les lots 1 à 3 des visites (../types-visite/). Tout est local, aucune requête ne sort.
 * Sorties : apres-N.png (un écran), cote-N.png (avant | après), compte-rendu-exemple.pdf (le PDF de l'écran 5, en A4).
 * Régénérer : node consultant/docs/maquettes/visio-sujets/generer.js   (Playwright requis) */
const { chromium } = require('playwright');
const path = require('path');
const D = __dirname, URL_ = 'file://' + path.join(D, 'maquette.html');
const COTES = [
  [1, '../types-visite/reel-etape2-visio.png', 'Cockpit › Visites › Créer une visite, étape 2 en visio'],
  [2, '../types-visite/lot3/reel-courriel.png', 'Le courriel de l’ordre du jour'],
  [3, '../types-visite/lot2/reel-page-franchise.png', 'La page que le lien ouvre'],
  ['3b', '../types-visite/lot2/reel-page-franchise.png', 'La page pendant la visio'],
  [4, '../types-visite/lot3/reel-bureau-visio.png', 'La visio au bureau'],
];
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1400, height: 1000 }, deviceScaleFactor: 2 });
  await p.goto(URL_); await p.evaluate(() => document.fonts.ready);
  for (const n of [1, 2, 3, '3b', 4, 5, 6, 7, 8]) await p.locator('#e' + n).screenshot({ path: path.join(D, `apres-${n}.png`) });
  for (const [n, avant, titre] of COTES) {
    const c = await b.newPage({ viewport: { width: 2400, height: 800 }, deviceScaleFactor: 1 });
    const f = path.join(D, '_cote.html'); require('fs').writeFileSync(f, `<html><body style="margin:0;padding:24px;background:#efe9e1;font:15px Helvetica,Arial,sans-serif;color:#1c1a17">
      <div style="font-size:20px;margin:0 0 14px">${titre}</div>
      <div id="c" style="display:grid;grid-template-columns:1fr 1fr;gap:28px;align-items:start;width:2352px">
        <div><div style="margin:0 0 8px;color:#7a736a;letter-spacing:.1em">AVANT · le code d’aujourd’hui</div><img style="width:100%;border:1px solid #d8d0c4" src="file://${path.join(D, avant)}"></div>
        <div><div style="margin:0 0 8px;color:#8D1D2C;letter-spacing:.1em">APRÈS · maquette</div><img style="width:100%;border:1px solid #d8d0c4" src="file://${path.join(D, 'apres-' + n + '.png')}"></div>
      </div></body></html>`);
    await c.goto('file://' + f); await c.waitForLoadState('load'); require('fs').unlinkSync(f);
    await c.screenshot({ path: path.join(D, `cote-${n}.png`), fullPage: true });
    await c.close();
  }
  // Le PDF : l'écran 5 seul, en A4 sans marge (le gabarit porte ses propres marges).
  await p.addStyleTag({ content: '@page{size:A4;margin:0} body{padding:0;background:#fff} .ecran{display:none;margin:0} #e5{display:block}' });
  await p.pdf({ path: path.join(D, 'compte-rendu-exemple.pdf'), format: 'A4', printBackground: true, margin: { top: 0, right: 0, bottom: 0, left: 0 } });
  await b.close();
  console.log('ok');
})();
