/* Jamais de bande sur le bord d'une vignette (04/12/2026, Sam : « retire les bandes de couleur sur les bords des vignettes
 * (ne jamais en mettre) ») — avant / après sur la carte « Marge de l'offre » (Vendre › Offres), au banc du Spécialiste vente
 * (../offres-agent-commercial/banc_agent.php, port 8402). Données FICTIVES. L'avant sert l'ancienne feuille offres.css
 * (OFFRES_CSS_AVANT : `git show <commit d'avant>:panel/public/dashboard/offres.css > fichier`), l'après la feuille du dépôt.
 *   BANC_PASS=… OFFRES_CSS_AVANT=/chemin/offres-avant.css node panel/docs/maquettes/sans-bandes/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname, B = process.env.BANC || 'http://127.0.0.1:8402';
const MDP = process.env.BANC_PASS || '', AVANT = process.env.OFFRES_CSS_AVANT || '';
let ko = 0;
const verifie = (nom, ok, d) => { if (!ok) { ko++; } console.log((ok ? '  ok  ' : '  KO  ') + nom + (!ok && d ? ' — ' + d : '')); };

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-server=direct://', '--proxy-bypass-list=*', '--lang=fr-BE'] });
  const prendre = async (nom, cssAvant) => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
    await ctx.request.post(B + '/api/cockpit/dashboard/boite/ouvrir', { data: { shop: '3', motDePasse: MDP } });
    const p = await ctx.newPage();
    if (cssAvant) { await p.route('**/dashboard/offres.css', r => r.fulfill({ contentType: 'text/css', body: fs.readFileSync(cssAvant, 'utf8') })); }
    await p.goto(B + '/banc/');
    await p.waitForSelector('.of-marge .of-eyebrow');
    await p.waitForTimeout(500);
    const bord = await p.$eval('.of-marge', e => { const s = getComputedStyle(e); return [s.borderLeftWidth, s.borderLeftColor, s.borderTopColor]; });
    const box = await p.$eval('#of-detail', e => { e.scrollIntoView({ block: 'start' }); const r = e.getBoundingClientRect(); return { x: r.x, y: r.y, width: r.width, height: Math.min(r.height, 900) }; });
    await p.waitForTimeout(250);
    const r = await p.$eval('#of-detail', e => { const q = e.getBoundingClientRect(); return { x: q.x, y: Math.max(0, q.y), width: q.width, height: Math.min(q.height, 930 - Math.max(0, q.y)) }; });
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: r });
    console.log('✓', nom, '— bord gauche de la carte :', bord.join(' / '));
    await ctx.close();
    return bord;
  };
  if (AVANT) { const a = await prendre('avant-marge', AVANT); verifie('avant : une bande de 3 px à gauche, d’une autre couleur que le filet', a[0] === '3px' && a[1] !== a[2], a.join(' / ')); }
  const p = await prendre('apres-marge', '');
  verifie('après : le même filet de 1 px tout autour, pas de bande', p[0] === '1px' && p[1] === p[2], p.join(' / '));
  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vérifié');
  process.exit(ko ? 1 : 0);
})();
