/* Les chiffres › Rapports › Jour : avant / après (16/12/2026, point 4 de la maquette export-ventes-jour : le même fichier
 * que l'e-mail du matin, à télécharger depuis Rapports › Jour). Le vrai dashboard (site assemblé servi en local) ; toutes
 * les réponses sont FICTIVES et posées ici (rien n'est lu ni écrit en ligne). L'« après » pose sur la page d'aujourd'hui
 * ce que le code ajoutera (apres.js).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/rapports-jour-export/capturer.cjs avant|apres|aujourdhui|planche */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, QUOI = process.argv[2] || 'avant';
const JOUR = QUOI === 'aujourdhui' ? '2026-12-16' : '2026-12-15';
const R = JSON.parse(require('fs').readFileSync(path.join(OUT, '..', 'export-ventes-jour', 'resume.json'), 'utf8'));
// Le résumé du jour (FICTIF), à la forme de GET /dashboard/rapports/jour (rptCorrections, rapports_tfb.php).
const r2 = x => Math.round(x * 100) / 100;
const avantB = R.ca + 9.6, ht = R.ht;
const JOURD = { ok: true, date: JOUR, corrections: {
  avant: { brut: r2(avantB), tva: r2(avantB - ht - 0.6), net: r2(ht + 0.6) },
  creees: { brut: -9.6, tva: null, net: null }, annulees: { brut: 0, tva: null, net: null }, effet: { brut: -9.6, tva: null, net: null },
  apres: { brut: R.ca, tva: r2(R.ca - ht), net: ht },
  nCreees: 1, nAnnulees: 0, modes: [{ mode: 'Espèces', creees: -9.6, annulees: 0, effet: -9.6 }], tvaDe: 'rapport', tvaSans: null } };
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: QUOI === 'planche' ? 1 : 2, locale: 'fr-BE' });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/acces/moi') { return r.fulfill({ json: { mode: 'ouvert', connecte: true, role: 'siege', nom: 'Banc', shops: null, source: 'ouvert', cockpit: '/', fermeture: false, siege: true, compte: null } }); }
    if (pa === '/dashboard/rapports/jour') { return r.fulfill({ json: Object.assign({}, JOURD, { date: u.searchParams.get('date') || JOUR }) }); }
    return r.fulfill({ json: {} });
  });
  const p = await ctx.newPage();
  if (QUOI === 'planche') {
    await p.setViewportSize({ width: 2300, height: 1000 });
    await p.goto('file://' + path.join(OUT, 'planche.html')); await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(OUT, '0-planche-avant-apres.png'), fullPage: true });
    console.log('✓ 0-planche-avant-apres.png'); await b.close(); return;
  }
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=rapports&rj=' + JOUR, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.rpt-fichiers', { timeout: 90000 });
  await p.waitForSelector('.rpt-2', { timeout: 30000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);
  if (QUOI !== 'avant') {
    await p.evaluate(([j, f]) => { window.EXJ = { jour: j, fichier: f }; }, [JOUR, R.fichier.replace('2026-12-15', JOUR)]);
    await p.addScriptTag({ path: path.join(OUT, 'apres.js') });
    await p.waitForTimeout(300);
  }
  const zone = await p.$('main') || p;
  await zone.screenshot({ path: path.join(OUT, QUOI + '-jour.png') });
  console.log('✓', QUOI + '-jour.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
