/* Maquette « après » (18/12/2026) : maquette.html et tiroir.html posés dans le vrai cockpit (site assemblé servi en
 * local, Recettes à corriger sur les réponses du faux panel de tests_verification_correction.php).
 *   node consultant/docs/maquettes/cout-incomplet/maquette.cjs <fixtures> */
const fs = require('fs'), path = require('path'), pw = require('playwright');
const FX = process.argv[2], D = __dirname, BASE = process.env.MQ_BASE || 'http://127.0.0.1:8099/';
const J = n => JSON.parse(fs.readFileSync(path.join(FX, n + '.json'), 'utf8'));
const META = { reseau: { nom: 'L’Atelier by', sousTitre: '' }, utilisateur: { initiales: 'SV', nom: '', role: 'CEO' }, aujourdhui: '2026-12-18', dateLabel: 'vendredi 18 décembre 2026', periodeLabel: 'Décembre 2026',
  exercice: 2026, moisLabels: [], seuils: {}, contribOuverture: 0, notes: {}, familles: [], reportTypes: [] };
const DEPLIER = 'html,body,#app,.shell,.workspace,.workspace__main,.app__body{height:auto!important;max-height:none!important;overflow:visible!important}';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const p = await b.newPage({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 2 });
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()); const ch = u.pathname.replace(/^.*\/api\/cockpit/, '');
    const rep = v => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(v) });
    if (ch === '/acces/moi') { return rep({ mode: 'console', connecte: true, role: 'siege', nom: 'Sam', shops: null, source: 'console' }); }
    if (ch === '/auth/status') { return rep({ setup: true, authed: true, disabled: true }); }
    if (ch === '/meta') { return rep(META); }
    if (ch === '/verification/recettes') { return rep(J('recettes')); }
    return rep({});
  });
  await p.goto(BASE + 'index.html#/verification/recettes', { waitUntil: 'networkidle' });
  await p.waitForSelector('[data-screen="verification-recettes"] .vr-t', { timeout: 20000 });
  await p.evaluate(h => { document.querySelector('[data-screen="verification-recettes"]').innerHTML = h; }, fs.readFileSync(path.join(D, 'maquette.html'), 'utf8'));
  await p.evaluate(() => document.fonts.ready);
  await p.addStyleTag({ content: DEPLIER }); await p.waitForTimeout(400);
  await p.screenshot({ path: path.join(D, 'apres-1-cockpit-cout-incomplet.png'), fullPage: true });
  await p.addStyleTag({ content: 'html,body{height:950px!important;overflow:hidden!important}' });
  await p.evaluate(() => scrollTo(0, 0));
  await p.evaluate(h => { const d = document.createElement('div'); d.innerHTML = h; document.body.appendChild(d); }, fs.readFileSync(path.join(D, 'tiroir.html'), 'utf8'));
  await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(D, 'apres-2-cockpit-emballage.png') });
  await b.close();
})();
