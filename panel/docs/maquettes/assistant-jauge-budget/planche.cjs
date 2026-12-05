/* La planche avant / après : les captures de capturer.cjs l'une sous l'autre, avec leur légende. node planche.cjs */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const L = [['avant', 'Avant · aujourd’hui : aucun budget à l’écran'], ['apres-1-arrivee', 'Après · à l’arrivée : ce qui reste du budget du mois'], ['apres-2-survol', 'Après · au survol : ce qui a été utilisé'],
  ['apres-3-bientot-epuise', 'Après · sous 20 % : le reste passe en or'], ['apres-4-epuise', 'Après · épuisé : la question est fermée jusqu’au 1ᵉʳ du mois, les « à faire » restent']];
const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(__dirname, n + '.png')).toString('base64');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1480, height: 800 }, deviceScaleFactor: 2 });
  await p.setContent(`<body style="margin:0;padding:20px;background:#fff;font:400 15px/1.4 system-ui,sans-serif;color:#222">${L.map(([n, t]) => `<p style="margin:14px 0 6px">${t}</p><img src="${img(n)}" style="width:1440px;display:block;border:1px solid #ddd">`).join('')}</body>`);
  await p.screenshot({ path: path.join(__dirname, 'planche.png'), fullPage: true }); await b.close(); console.log('✓ planche');
})();
