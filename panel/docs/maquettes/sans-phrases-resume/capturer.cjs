/* Retirer les phrases de résumé (« Décembre 2026 : 4 magasins comparés par TF Buddy… ») de tout le dashboard (18/12/2026).
 * Avant / après au banc (TF Buddy simulé, données FICTIVES) : le vrai dashboard assemblé, toutes les routes servies par le banc.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/sans-phrases-resume/capturer.cjs avant|apres
 * « apres » sans le code : la maquette cache les phrases de résumé (.cai-res et .ach-res tirés d'un résumé chiffré). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BANC = 'http://127.0.0.1:8099/api/cockpit', MODE = process.argv[2] || 'avant', MAQ = process.argv[3] === 'maquette';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57, sub: 12 }) + '.banc-magasin';
const ECRANS = [
  ['1-rapports-reseau', 'vue=rapports&rp=reseau', '.rpt-module .cai'],
  ['2-rapports-efficacite', 'vue=rapports&rp=efficacite', '.rpt-module .cai'],
  ['3-rapports-objectifs', 'vue=rapports&rp=objectifs', '.rpt-module .cai'],
  ['4-caisse-tickets', 'vue=caisse', '.cai'],
  ['5-factures-emises', 'vue=factures&fa=emises', '.cai'],
  ['6-produits-tarifs', 'vue=produits&pr=tarifs', '.cai'],
  ['7-achats-stock', 'vue=stock', '.ach'],
  // Ce qui reste (code seulement) : l'heure limite de la Préparation, l'état du rapprochement, le PDF du tarif.
  ['8-commandes-preparation', 'vue=commandes', '#db-rail', '[data-act="vue"][data-v="preparation"]'],
  ['9-production-retours', 'vue=production&pf=retours', '.cai'],
  ['10-matieres-tarifs', 'vue=matieres&ao=tarifs', '.ach'],
];
const SEUL = process.env.ECRANS ? process.env.ECRANS.split(',') : null;
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(r.request().url()) || /^(data|blob):/.test(r.request().url()) ? r.continue() : r.abort());
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search;
    if (pa.startsWith('/acces/moi')) { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const h = {}; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      const res = await fetch(BANC + pa, { headers: h, signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => console.log('  erreur de page :', e.message));
  for (const [nom, q, sel, clic] of ECRANS) {
    if (SEUL ? !SEUL.some(x => nom.startsWith(x)) : MODE !== 'code' && clic !== undefined) { continue; }
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&' + q, { waitUntil: 'domcontentloaded' });
    try { await p.waitForSelector('#db-rail', { timeout: 30000 }); await p.waitForSelector(sel, { timeout: 30000 }); } catch (e) { console.log('✗', nom, e.message.split('\n')[0]); continue; }
    if (clic) { await p.waitForSelector(clic, { timeout: 30000 }); await p.click(clic); await p.waitForTimeout(4000); }
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' + (MAQ ? '.cai-res:not(.red-etat), .ach-res { display: none !important; }' : '') });
    await p.waitForTimeout(2500);
    const n = await p.$$eval('.cai-res, .ach-res', l => l.filter(e => e.offsetParent).map(e => e.innerText.slice(0, 140)));
    const top = await p.$eval(sel, e => Math.max(0, e.getBoundingClientRect().top + scrollY - 20)).catch(() => 0);
    await p.evaluate(y => scrollTo(0, y), top);
    await p.screenshot({ path: path.join(OUT, `${MODE}-${nom}.png`) });
    console.log('✓', nom, JSON.stringify(n));
  }
  await b.close();
})();
