/*
 * Captures de Vendre › Concurrence (29/12/2026), ordinateur et téléphone, sur le banc (panel/docs/maquettes/clients-panel/banc).
 *   node captures.cjs <donnees.json> <dossier de sortie> [adresse du banc]
 * donnees.json : { nom, produits, ventes, concurrents, releves, comparatif, photos?, familles? } ; celui du dépôt
 * (donnees-fictives.json) ne porte que des enseignes et des prix INVENTÉS : jamais de vrais relevés ici, le dépôt est public.
 */
const { chromium } = require('playwright'), fs = require('fs'), path = require('path');
const [, , fD, O, BASE = 'http://127.0.0.1:8750'] = process.argv;
const D = JSON.parse(fs.readFileSync(fD)), SHOP = 3;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64url'), T = Math.floor(Date.now() / 1000);
const J = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: SHOP, shop: SHOP, id_owner: 57 }) + '.banc-magasin';
const bm = { shop: SHOP, lu: '2026-12-29 18:00', releves: D.releves, referentiel: [], concurrents: D.concurrents, parCp: null, familles: D.familles || {}, kpi: null, produits: [], comparatif: D.comparatif, erreur: null };
const Ph = D.photos || { nos: {}, eux: [] };
const image = f => ({ contentType: 'image/jpeg', body: fs.readFileSync(path.resolve(path.dirname(fD), f)) });
(async () => {
  const b = await chromium.launch(), errs = [];
  const page = async (w, h, q, mobile) => {
    const c = await b.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels', isMobile: !!mobile, hasTouch: !!mobile });
    await c.addInitScript(([j, t]) => localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })), [J, T]);
    await c.route('**/*', r => /^https?:\/\/127\.0\.0\.1[:/]|^data:|^blob:/.test(r.request().url()) ? r.fallback() : r.abort());
    await c.route('**/api/cockpit/**', r => {
      const u = new URL(r.request().url()), p = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (p === '/acces/moi') { return r.fulfill({ json: { connecte: true, role: 'franchise', nom: 'Banc', shops: [String(SHOP)] } }); }
      if (p === '/benchmarks/magasin') { return r.fulfill({ json: bm }); }
      if (p === '/analyse/produits') { return r.fulfill({ json: { bornes: [], produits: D.ventes } }); }
      if (p === '/exploitation/promos-magasin/produits') { return r.fulfill({ json: { produits: D.produits } }); }
      if (p === '/dashboard/concurrents/nos-photos') { return r.fulfill({ json: { ok: true, photos: Object.fromEntries(Object.keys(Ph.nos).map(k => [k, BASE + '/api/cockpit/banc-photo/' + k])) } }); }
      if (p.startsWith('/banc-photo/')) { return r.fulfill(image(Ph.nos[p.slice(12)])); }
      if (p === '/dashboard/concurrents/photos') { return r.fulfill({ json: { ok: true, photos: Ph.eux.map((x, i) => ({ id: i + 1, concurrent: x.concurrent, produit: x.produit })) } }); }
      if (p === '/dashboard/concurrents/photo' && r.request().method() === 'GET') { return r.fulfill(image(Ph.eux[+u.searchParams.get('id') - 1].f)); }
      return r.fallback();
    });
    const p = await c.newPage(); p.on('pageerror', e => errs.push(e.message));
    await p.goto(BASE + '/dashboard/index.html?shop=3&vue=concurrence' + q, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('.bmc', { timeout: 25000 }); await p.waitForTimeout(1500);
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
    return p;
  };
  const nom = p => p.evaluate(n => { const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); let t; while ((t = w.nextNode())) { t.data = t.data.replace(/Magasin 3/g, n); } }, D.nom);
  const prise = async (p, f, o) => { await nom(p); await p.screenshot(Object.assign({ path: path.join(O, f) }, o)); };
  await Promise.all([
    (async () => {
      const p = await page(1440, 900, '');
      console.log('ordinateur : bas du tableau', await p.evaluate(() => [Math.round(document.querySelector('.bmc').getBoundingClientRect().bottom), document.documentElement.scrollWidth]));
      await prise(p, '1-ordinateur.png');
      await p.click('tr[data-bmp]:nth-child(3)'); await p.click('[data-bmphoto]'); await p.waitForTimeout(300); await prise(p, '2-ordinateur-photo.png');
      await p.click('.bmc-o [data-bmform]'); await p.waitForTimeout(300); await prise(p, '3-ordinateur-releve.png');
      if (D.familles) { await p.click('[data-bmf=cougnou]'); await p.waitForTimeout(300); await prise(p, '4-ordinateur-cougnou.png'); }
      await p.setViewportSize({ width: 1024, height: 768 }); await p.click('[data-bmf=top]'); await p.waitForTimeout(400);
      console.log('1024 : largeur', await p.evaluate(() => document.documentElement.scrollWidth));
    })(),
    (async () => {
      const p = await page(390, 844, '&bmf=sandwiches', true);
      console.log('téléphone : largeur', await p.evaluate(() => document.documentElement.scrollWidth));
      await prise(p, '5-telephone-liste.png');
      await p.tap('tr[data-bmp]'); await p.waitForTimeout(500); console.log('fiche', p.url().split('?')[1]); await prise(p, '6-telephone-produit.png');
      await p.tap('[data-bmretour]'); await p.waitForTimeout(300); console.log('retour', await p.locator('tr[data-bmp]').count());
      await p.tap('[data-mbplus]'); await p.waitForTimeout(400); await prise(p, '7-telephone-plus.png');
    })(),
  ]);
  console.log(errs.length ? 'ERREURS ' + errs.join(' | ') : 'sans erreur'); await b.close();
})().catch(e => { console.error(e); process.exit(1); });
