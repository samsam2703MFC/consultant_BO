/* Frais fixes, les écrans codés (05/12/2026) : le vrai cockpit et le vrai dashboard (site assemblé servi en local), l'API
 * doublée ici — aucune lecture en ligne, aucune écriture. Les réponses viennent de `code-donnees.json` : ce que les vraies
 * routes rendent (GET /frais-fixes, GET /exploitation/frais) devant un TF Buddy doublé qui porte les postes et montants
 * d'exemple de la maquette v3 ; seul le CA hors TVA de novembre 2026 est réel.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node consultant/docs/maquettes/frais-fixes/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BASE = 'http://127.0.0.1:8098/', D = require('./code-donnees.json');
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  let cockpit = D.brouillon;
  await p.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/acces/moi') { return r.fulfill({ json: { mode: 'console', connecte: true, role: 'siege', nom: 'Sam', shops: null, source: 'console' } }); }
    if (pa === '/auth/status') { return r.fulfill({ json: { setup: true, authed: true } }); }
    if (pa === '/frais-fixes') { return r.fulfill({ json: cockpit }); }
    if (pa === '/exploitation/frais') { return r.fulfill({ json: D.magasin }); }
    return r.fulfill({ json: {} });
  });
  const shot = async (nom, sel) => {
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);
    // La page du cockpit défile dans son cadre : la fenêtre prend la hauteur du contenu, le temps de la capture.
    await p.setViewportSize({ width: 1600, height: 1000 });
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, ...[...document.querySelectorAll('*')].filter(e => e.scrollHeight > e.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(e).overflowY)).map(e => e.scrollHeight + e.getBoundingClientRect().top)));
    await p.setViewportSize({ width: 1600, height: Math.min(6000, Math.ceil(h) + 20) }); await p.waitForTimeout(300);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom);
  };
  const onglet = async t => { await p.evaluate(x => { const o = [...document.querySelectorAll('.frf-onglets button')].find(e => e.textContent.trim() === x); if (o) { o.click(); } }, t); await p.waitForTimeout(500); };
  // Le cockpit : la structure en brouillon, puis publiée (un magasin, le réseau).
  await p.goto(BASE + '#/verification/frais-fixes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-screen="frais-fixes"] .frf-t', { timeout: 60000 });
  await shot('code-a-structure');
  cockpit = D.publie;
  await p.reload({ waitUntil: 'domcontentloaded' }); await p.waitForSelector('[data-screen="frais-fixes"] .frf-onglets', { timeout: 60000 });
  await onglet('Halle'); await shot('code-c-magasin');
  await onglet('Réseau'); await shot('code-d-reseau');
  // Le dashboard du magasin : Trésorerie › Frais, le compte TF Buddy du magasin connecté (une session factice dans le navigateur).
  await p.goto(BASE + 'dashboard/?shop=4', { waitUntil: 'domcontentloaded' });
  await p.evaluate(() => localStorage.setItem('tfb-magasin:4', JSON.stringify({ acces: 'capture', expireSession: Math.floor(Date.now() / 1000) + 3600 })));
  await p.goto(BASE + 'dashboard/?shop=4&vue=frais', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.frs', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => { const m = [...document.querySelectorAll('[data-frm]')].find(e => e.dataset.frm === '-1'); if (m) { m.click(); } });
  await p.waitForTimeout(1500); await p.waitForSelector('.frs');
  await shot('code-b-franchise');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
