/* Captures « avant » (18/12/2026) : le vrai cockpit (site assemblé servi en local), Recettes à corriger, sur les réponses
 * du faux panel de consultant/bin/tests_verification_correction.php (VRC_FIXTURES).
 *   php shared/bin/assembler_public.php <site> ; php -S 127.0.0.1:8099 -t <site> <site>/router.php
 *   node consultant/docs/maquettes/cout-incomplet/capturer-avant.cjs <fixtures> */
const fs = require('fs'), path = require('path');
const pw = require('playwright');
const FX = process.argv[2]; const D = __dirname; const BASE = process.env.MQ_BASE || 'http://127.0.0.1:8099/';
const J = n => JSON.parse(fs.readFileSync(path.join(FX, n + '.json'), 'utf8'));
const META = { reseau: { nom: 'L’Atelier by', sousTitre: '' }, utilisateur: { initiales: 'SV', nom: '', role: 'CEO' }, aujourdhui: '2026-12-18', dateLabel: 'vendredi 18 décembre 2026', periodeLabel: 'Décembre 2026',
  exercice: 2026, moisLabels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'], seuils: { food: 32, labour: 33, overhead: 13.5, royalties: 3, financieres: 2.2, caEtp: 13000 },
  contribOuverture: 0, notes: {}, familles: [], reportTypes: [] };
const DEPLIER = 'html,body,#app,.shell,.workspace,.workspace__main,.app__body{height:auto!important;max-height:none!important;overflow:visible!important}';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const p = await b.newPage({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 2 });
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()); const ch = u.pathname.replace(/^.*\/api\/cockpit/, ''); const m = r.request().method();
    const rep = v => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(v) });
    if (ch === '/acces/moi') { return rep({ mode: 'console', connecte: true, role: 'siege', nom: 'Sam', shops: null, source: 'console' }); }
    if (ch === '/auth/status') { return rep({ setup: true, authed: true, disabled: true }); }
    if (ch === '/meta') { return rep(META); }
    if (ch === '/verification/recettes') { return rep(J('recettes')); }
    if (ch === '/verification/recettes/registre') { return rep(J('registre')); }
    if (m === 'GET') { return rep({}); }
    return rep({ ok: true });
  });
  await p.goto(BASE + 'index.html#/verification/recettes', { waitUntil: 'networkidle' });
  await p.waitForSelector('[data-screen="verification-recettes"] .vr-t', { timeout: 20000 });
  await p.evaluate(() => document.fonts.ready);
  await p.addStyleTag({ content: DEPLIER }); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(D, 'avant-cockpit-recettes.png'), clip: { x: 0, y: 0, width: 1440, height: 1100 } });
  if (err.length) { console.log('erreurs :', err); }
  await b.close();
})();
