/* Maquette « l'équipe en menu déroulant » (10/12/2026) : photographie maquette.html servie depuis la racine du dépôt.
 *   python3 -m http.server 8131 --bind 127.0.0.1 --directory <racine du dépôt>
 *   node panel/docs/maquettes/assistant-equipe-menu/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const p = await b.newPage({ viewport: { width: 1680, height: 860 }, deviceScaleFactor: 2 });
  for (const [etat, nom] of [['choisi', 'apres-1-agent-ouvert'], ['ouvert', 'apres-2-menu-deroule']]) {
    await p.goto('http://127.0.0.1:8131/panel/docs/maquettes/assistant-equipe-menu/maquette.html?etat=' + etat);
    await p.waitForFunction(() => [...document.images].every(i => i.complete && i.naturalWidth > 0));
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(__dirname, nom + '.png') });
    console.log('✓', nom);
  }
  await b.close();
})();
