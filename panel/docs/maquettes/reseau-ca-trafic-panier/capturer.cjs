/* Avant / après de « Le magasin face au réseau » (31/12/2026) : le CA, le trafic et le panier moyen comparés aux
 * autres magasins. Le vrai dashboard assemblé, toutes les routes servies par le banc (TF Buddy simulé, FICTIF).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/reseau-ca-trafic-panier/capturer.cjs
 * « avant-1 » : l'onglet Réseau tel qu'il est, le compte TF Buddy du magasin connecté.
 * « avant-2 » : le même onglet SANS ce compte — ce que voit aujourd'hui un franchisé qui ne s'est pas connecté à TF Buddy.
 * « apres-1/2/3 » : la maquette (maquette.html), au bureau et au téléphone. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57, sub: 12 }) + '.banc-magasin';

async function contexte(b, { jeton }) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  if (jeton) {
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  }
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
  return ctx;
}

async function ecran(ctx, nom) {
  const p = await ctx.newPage();
  p.on('pageerror', e => console.log('  erreur de page :', e.message));
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=rapports&rp=reseau', { waitUntil: 'domcontentloaded' });
  try { await p.waitForSelector('#db-rail', { timeout: 30000 }); await p.waitForSelector('.rpt-module .cai', { timeout: 30000 }); }
  catch (e) { console.log('✗', nom, e.message.split('\n')[0]); await p.close(); return; }
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(2500);
  const top = await p.$eval('.rpt-module .cai', e => Math.max(0, e.getBoundingClientRect().top + scrollY - 20)).catch(() => 0);
  await p.evaluate(y => scrollTo(0, y), top);
  await p.screenshot({ path: path.join(OUT, nom + '.png') });
  console.log('✓', nom);
  await p.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  let ctx = await contexte(b, { jeton: true }); await ecran(ctx, 'avant-1-reseau-connecte'); await ctx.close();
  ctx = await contexte(b, { jeton: false }); await ecran(ctx, 'avant-2-reseau-sans-compte-tfb'); await ctx.close();
  // La maquette : le contenu construit sur les VRAIS chiffres (construire.cjs → maquette.json), posé dans la vraie page
  // à la place de l'onglet actuel — même rail, même barre, même CSS.
  const MAQ = require(path.join(OUT, 'maquette.json'));
  ctx = await contexte(b, { jeton: true });
  for (const [cle, nom] of [['mois', 'apres-1-reseau-mois'], ['annee', 'apres-2-reseau-annee']]) {
    const p = await ctx.newPage();
    p.on('pageerror', e => console.log('  erreur de page :', e.message));
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=rapports&rp=reseau', { waitUntil: 'domcontentloaded' });
    try { await p.waitForSelector('#db-rail', { timeout: 30000 }); await p.waitForSelector('.rpt-module .cai', { timeout: 30000 }); }
    catch (e) { console.log('✗', nom, e.message.split('\n')[0]); await p.close(); continue; }
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' + MAQ.style });
    await p.waitForTimeout(2000);
    await p.evaluate(h => { document.querySelector('.rpt-module .cai').innerHTML = h; }, MAQ[cle]);
    await p.waitForTimeout(500);
    const top = await p.$eval('.rpt-module .cai', e => Math.max(0, e.getBoundingClientRect().top + scrollY - 20)).catch(() => 0);
    await p.evaluate(y => scrollTo(0, y), top);
    await p.screenshot({ path: path.join(OUT, nom + '.png') });
    console.log('✓', nom);
    await p.close();
  }
  await ctx.close();
  await b.close();
})();
