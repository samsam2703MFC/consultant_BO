/* « Les documents au design system » (03/12/2026) : chaque pièce du dashboard magasin composée au gabarit A4 (version A,
 * panel/src/doc_magasin.php), rendue par le banc (TF Buddy simulé, magasin 3, données fictives) puis mise en images
 * (pdftoppm, page 1) ; et l'aperçu au dashboard (doc.js), ouvert depuis Factures › Émises.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/documents/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), { execFileSync } = require('child_process');
const OUT = __dirname, BANC = 'http://127.0.0.1:8099/api/cockpit', PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const jour = d => new Date(Date.now() + d * 864e5).toISOString().slice(0, 10);
const moisPasse = (() => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() - 1); return d.toISOString().slice(0, 7); })();
const DOCS = [
  ['doc-1-facture', 'factures', { type: 'facture', id: 6002 }],
  ['doc-2-facture-nl', 'factures', { type: 'facture', id: 6014, lang: 'nl' }],
  ['doc-3-note-de-credit', 'factures', { type: 'correction', id: 7001, facture: 6002 }],
  ['doc-4-factures-du-mois', 'factures', { type: 'recap', periode: moisPasse }],
  ['doc-5-correction-de-vente', 'caisse', { type: 'correction', id: 92 }],
  ['doc-6-controle-caisse', 'caisse', { type: 'controle', du: jour(-6), au: jour(0) }],
  ['doc-7-bon-de-commande', 'achats', { type: 'commande', id: 502 }],
  ['doc-8-demande-d-achat', 'achats', { type: 'demande', id: 366 }],
  ['doc-9-inventaire', 'achats', { type: 'inventaire', id: 612 }],
  ['doc-10-tarif-fournisseur', 'achats', { type: 'tarif', id: 11 }],
  ['doc-11-liste-des-prix', 'produits', { type: 'tarifs' }],
  ['doc-12-liste-des-prix-b2b-nl', 'produits', { type: 'tarifs', public: 'b2b', lang: 'nl' }],
  ['doc-13-periode', 'produits', { type: 'periode', id: 14 }],
  ['doc-14-pertes', 'produits', { type: 'pertes', du: jour(-29), au: jour(0) }],
];
(async () => {
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'docs-'));
  for (const [nom, mod, q] of DOCS) {
    const r = await fetch(BANC + '/dashboard/' + mod + '/document?' + new URLSearchParams(Object.assign({ shop: 3 }, q)), { headers: { 'X-TFB-Jeton': JETON } });
    const b = Buffer.from(await r.arrayBuffer());
    if (!r.ok || b.subarray(0, 4).toString() !== '%PDF') { console.log('✗', nom, r.status, b.subarray(0, 120).toString()); continue; }
    const f = path.join(tmp, nom + '.pdf'); fs.writeFileSync(f, b);
    execFileSync('pdftoppm', ['-png', '-r', '110', '-f', '1', '-l', '1', '-singlefile', f, path.join(OUT, nom)]);
    console.log('✓', nom, r.headers.get('x-document') || 'original');
  }

  // L'aperçu au dashboard : Factures › Émises, le PDF d'une facture.
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    const banc = /^\/dashboard\/(factures|tfb)/.test(pa);
    const h = {}; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
    let res; try { res = await fetch((banc ? BANC : PROD) + pa, { headers: h, signal: AbortSignal.timeout(30000) }); } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    const hd = {}; for (const k of ['content-type', 'content-disposition', 'x-document']) { if (res.headers.get(k)) { hd[k] = res.headers.get(k); } }
    return r.fulfill({ status: res.status, headers: hd, body: Buffer.from(await res.arrayBuffer()) });
  });
  const p = await ctx.newPage();
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=factures&fa=emises', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-act="fpdf"]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  // Chromium sans écran n'affiche pas un PDF dans une page : pour la capture seulement, le cadre montre l'image de la page 1
  // de cette même pièce (pdftoppm), là où le navigateur montre son visionneur de PDF.
  const voir = async original => {
    const u = await p.evaluate(() => document.querySelector('#db-doc .doc-cadre').src);
    const id = await p.evaluate(() => document.querySelector('[data-act="fpdf"]').dataset.id);
    const r = await fetch(BANC + '/dashboard/factures/document?' + new URLSearchParams(Object.assign({ shop: 3, type: 'facture', id }, original ? { original: 1 } : {})), { headers: { 'X-TFB-Jeton': JETON } });
    const f = path.join(tmp, 'apercu.pdf'); fs.writeFileSync(f, Buffer.from(await r.arrayBuffer()));
    execFileSync('pdftoppm', ['-png', '-r', '130', '-f', '1', '-l', '1', '-singlefile', f, path.join(tmp, 'apercu')]);
    const img = 'data:image/png;base64,' + fs.readFileSync(path.join(tmp, 'apercu.png')).toString('base64');
    await p.evaluate(([src, u]) => { const c = document.querySelector('#db-doc .doc-cadre'); c.removeAttribute('src'); c.dataset.blob = u;
      c.srcdoc = '<body style="margin:0;background:#f2efea;text-align:center"><img src="' + src + '" style="width:760px;margin:24px auto;box-shadow:0 1px 4px rgba(0,0,0,.18)"></body>'; }, [img, u]);
    await p.waitForTimeout(600);
  };
  await p.click('[data-act="fpdf"] >> nth=0');
  await p.waitForSelector('#db-doc .doc-cadre', { timeout: 60000 }); await voir(false);
  await p.screenshot({ path: path.join(OUT, 'doc-0-apercu.png') }); console.log('✓ doc-0-apercu');
  await p.click('#db-doc [data-doc="original"]'); await p.waitForSelector('#db-doc .doc-cadre', { timeout: 60000 }); await voir(true);
  await p.screenshot({ path: path.join(OUT, 'doc-0b-apercu-original.png') }); console.log('✓ doc-0b-apercu-original');
  await b.close();
  fs.rmSync(tmp, { recursive: true, force: true });
  if (err.length) { console.log('Erreurs :', err); process.exitCode = 1; }
})();
