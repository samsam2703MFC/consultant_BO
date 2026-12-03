/* Les captures du CODE des QR codes (03/12/2026) : le vrai dashboard (site assemblé servi en local, lectures GET relayées
 * vers la production, aucune écriture), magasin 3, Marketing › QR codes. La route /dashboard/marketing/qr-codes n'est pas
 * encore en production : elle est servie par le vrai code (banc_qr.php → panel/src/qr_magasin.php), sur la réputation
 * que rend la production. Les PNG téléchargés par les boutons sont gardés (code-png-*.png).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/qr-codes-marketing/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), os = require('os'), { execFileSync } = require('child_process');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', SHOP = 3;
(async () => {
  const rep = path.join(os.tmpdir(), 'qr-reputation-' + process.pid + '.json');
  fs.writeFileSync(rep, await (await fetch(PROD + '/marketing/avis', { signal: AbortSignal.timeout(30000) })).text());
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', acceptDownloads: true, permissions: ['clipboard-read', 'clipboard-write'] });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error') { err.push('console : ' + m.text()); } });
  let qrAppels = 0;
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/dashboard/marketing/qr-codes') {
      qrAppels++;
      const shop = u.searchParams.get('shop') || '';
      return r.fulfill({ status: 200, contentType: 'application/json', body: execFileSync('php', [path.join(__dirname, 'banc_qr.php'), rep, shop]).toString() });
    }
    try {
      const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const ajuster = async () => { for (let i = 0; i < 4; i++) { const need = await p.evaluate(() => { let t = 0;
      document.querySelectorAll('#db-rail, #db-rail *').forEach(e => { if (e.scrollHeight > e.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(e).overflowY)) { t = Math.max(t, e.scrollHeight - e.clientHeight); } });
      return t ? Math.ceil(window.innerHeight + t + 8) : 0; }); if (!need) { break; } await p.setViewportSize({ width: 1440, height: need }); await p.waitForTimeout(400); } };
  const shot = async nom => { await ajuster(); await p.mouse.move(1430, 5); await p.waitForTimeout(150); const h = p.viewportSize().height; await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: h } }); console.log('✓', nom); };

  // On arrive par le rail : Mon marketing, puis l'entrée « QR codes ».
  await p.goto(`http://127.0.0.1:8098/dashboard/?shop=${SHOP}&vue=marketing`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 }); await p.waitForTimeout(6000);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('#db-rail [data-vue="qr"]');
  await p.waitForSelector('.qrm-carte .qrm-qr svg', { timeout: 30000 }); await p.waitForTimeout(500);
  console.log('adresse :', new URL(p.url()).search, '· appels de la route :', qrAppels);
  console.log('titre :', await p.evaluate(() => (document.querySelector('#dash h1') || {}).textContent));
  console.log('liens :', JSON.stringify(await p.$$eval('.qrm-url', a => a.map(x => x.href))));
  await shot('code-1-page');

  // Les deux PNG de chaque carte, par les boutons.
  const fichiers = [];
  for (const k of ['webshop', 'maps', 'avis']) {
    for (const f of ['legende', 'seul']) {
      const [dl] = await Promise.all([p.waitForEvent('download', { timeout: 20000 }), p.click(`[data-qrm-png="${k}"][data-format="${f}"]`)]);
      const nom = dl.suggestedFilename(); await dl.saveAs(path.join(OUT, 'code-png-' + nom)); fichiers.push(nom);
    }
  }
  console.log('PNG :', fichiers.join(', '));
  // Copier le lien.
  await p.click('[data-qrm-copier="avis"]'); await p.waitForTimeout(200);
  console.log('copié :', await p.evaluate(() => navigator.clipboard.readText()), '·', await p.textContent('[data-qrm-copier="avis"]'));
  await shot('code-2-lien-copie');
  // « ↻ Relire » relit les liens ; une autre page puis le retour garde l'élément sans relire.
  const avant = qrAppels;
  await p.click('#db-rail [data-vue="bon"]'); await p.waitForTimeout(1500);
  await p.click('#db-rail [data-vue="qr"]'); await p.waitForSelector('.qrm-carte .qrm-qr svg'); await p.waitForTimeout(300);
  console.log('retour sur la page : appels en plus', qrAppels - avant);

  // Un magasin sans fiche Google : le webshop seul, les deux autres cartes disent pourquoi.
  fs.writeFileSync(rep, JSON.stringify({ cible: 4.6, magasins: [{ id: String(SHOP), nom: 'Atelier by Max & Sandra - Gosselies', ville: 'Gosselies', placeId: null, url: null, note: null, avis: 0 }] }));
  await p.evaluate(() => window.DashQr.relire()); await p.waitForTimeout(1200);
  await shot('code-3-sans-fiche');
  console.log('erreurs', err.length ? err : 'aucune');
  fs.unlinkSync(rep);
  await b.close();
})();
