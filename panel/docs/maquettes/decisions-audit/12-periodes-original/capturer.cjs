/* Décision 12 (audit fonctionnel du 04/12/2026, part 5, C5) : l'original TF Buddy du PDF de plusieurs périodes. Le panel le
 * demande en POST (`/shops/{s}/product-availability-periods/products/document`, `{ids:[…]}`) ; le dashboard ne compose que le
 * sien. Avant : le vrai écran au banc (Périodes, deux périodes cochées, la visionneuse). Après : le bouton « Original TF Buddy »
 * ajouté dans la page (DOM), puis ce qu'il ouvrirait : la page 1 de `tfb-periode-8-sans-magasin.png`, le PDF d'une période que
 * TF Buddy rend sans le magasin (GET de lecture seule, 04/12/2026, `/product-availability-periods/8/products/document`) :
 * la spécification dit que le PDF groupé ignore le magasin. AUCUN POST n'est fait vers TF Buddy. Données du banc FICTIVES.
 * Depuis la racine du dépôt :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8763 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/12-periodes-original/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8763';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    // Le banc n'a pas le moteur PDF du cockpit : la pièce composée y sort en page HTML ; sans l'impression automatique.
    if (pa === '/dashboard/produits/document' && !u.searchParams.has('format')) { u.searchParams.set('format', 'html'); return r.continue({ url: u.toString() }); }
    return r.continue();
  });
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=produits&pr=periodes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.pdt-module [data-act="pfiltre"]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  await p.click('.pdt-module [data-act="pfiltre"][data-v="toutes"]'); await p.waitForTimeout(400);
  for (const id of [14, 19]) { await p.check(`.pdt-module [data-champ="pcoche"][data-id="${id}"]`); await p.waitForTimeout(200); }
  await p.click('.pdt-module [data-act="periodes-pdf"]');
  await p.waitForSelector('#db-doc .doc-cadre', { timeout: 60000 }); await p.waitForTimeout(2500);
  // La page HTML du banc (le PDF au cockpit), avec les marges de la page A4 (14 mm) que le PDF aurait ; une seule fois.
  const ajuster = () => p.evaluate(() => { const f = document.querySelector('#db-doc iframe.doc-cadre'); const d = f && f.contentDocument;
    if (!d || !d.body || d.body.dataset.mq) { return; } d.body.dataset.mq = '1'; d.body.style.padding = '18px 44px 24px'; });
  // Le cadrage : la visionneuse seule, à taille réelle (la page derrière est la même dans les trois images).
  const photo = async nom => { await ajuster(); await p.waitForTimeout(400); const r = await p.$eval('#db-doc .doc-modale', e => { const x = e.getBoundingClientRect(); return { x: x.x, y: x.y, width: x.width, height: x.height }; });
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: Math.max(0, r.x - 12), y: Math.max(0, r.y - 12), width: r.width + 24, height: r.height + 24 } }); console.log('✓', nom, Math.round(r.width) + '×' + Math.round(r.height)); };

  // `node capturer.cjs quiche avant|apres` : les quiches de la pièce composée (le prix entier, vu en passant, corrigé le
  // 04/12/2026 : `pdtCorpsPeriode`), la visionneuse cadrée sur leur groupe ; rien d'autre.
  if (process.argv[2] === 'quiche') {
    await ajuster();
    await p.evaluate(() => { const f = document.querySelector('#db-doc .doc-cadre'), d = f.contentDocument;
      const g = [...d.querySelectorAll('tr.grp td')].find(x => /quiches/i.test(x.textContent)); d.body.style.paddingBottom = f.clientHeight + 'px';
      f.contentWindow.scrollTo(0, g.getBoundingClientRect().top + f.contentWindow.scrollY - 30); });
    const r = await p.$eval('#db-doc .doc-modale', e => { const x = e.getBoundingClientRect(); return { x: x.x, y: x.y, width: x.width }; });
    await p.screenshot({ path: path.join(OUT, 'quiche-' + (process.argv[3] || 'avant') + '.png'), clip: { x: r.x - 12, y: r.y - 12, width: r.width + 24, height: 420 } });
    console.log('✓ quiche-' + (process.argv[3] || 'avant'));
    await b.close(); return;
  }
  // Avant : la pièce composée seule (Imprimer, Télécharger, Fermer).
  await photo('avant');
  // Après : « Original TF Buddy » à sa place habituelle, comme pour une période seule.
  await p.evaluate(() => {
    const a = document.querySelector('#db-doc .doc-act');
    a.insertAdjacentHTML('afterbegin', '<button type="button" class="btn btn--ghost btn--sm" id="mq-orig">Original TF Buddy</button>');
  });
  await photo('apres');
  // Ce qu'il ouvrirait : le PDF groupé de TF Buddy, qui ignore le magasin — sans ses prix (« Pas de prix »).
  await p.evaluate(src => {
    document.querySelector('#mq-orig').textContent = 'Notre version';
    const t = document.querySelector('#db-doc .doc-t span'); if (t) { t.textContent = 'availability_periods_with_products.pdf · original TF Buddy'; }
    const c = document.querySelector('#db-doc .doc-cadre');
    const d = document.createElement('div'); d.className = c.className; d.style.cssText = 'overflow:auto;background:#e9e6e1;display:flex;justify-content:center;padding:18px 0';
    d.innerHTML = '<img src="' + src + '" style="width:900px;height:auto;box-shadow:0 2px 10px rgba(0,0,0,.15);background:#fff">';
    c.replaceWith(d);
  }, img('tfb-periode-8-sans-magasin.png'));
  await photo('apres-original');

  // La planche : avant | après | ce qu'il ouvrirait.
  const W = (await p.$eval('#db-doc .doc-modale', e => e.getBoundingClientRect().width)) + 24;
  const col = (t, f) => `<div style="width:${W}px"><div style="margin:0 0 12px">${t}</div><img src="${img(f)}" style="display:block;border:1px solid #d9d4cc"></div>`;
  const q = await (await b.newContext({ deviceScaleFactor: 1 })).newPage(); await q.setViewportSize({ width: Math.ceil(3 * W + 4 * 24), height: 900 });
  await q.setContent(`<html><body style="margin:0;background:#f4f1ec;font:600 20px/1.3 system-ui,sans-serif;color:#2b2b2b"><div style="display:flex;gap:24px;padding:20px 24px">
    ${col('Avant · le PDF de deux périodes, composé seul', 'avant.png')}
    ${col('Après · « Original TF Buddy » en haut, comme pour une période seule', 'apres.png')}
    ${col('Ce qu’il ouvrirait · TF Buddy ignore le magasin dans ce PDF : « Pas de prix » partout', 'apres-original.png')}</div>
    <div style="padding:0 24px 20px;font:400 16px/1.5 ui-monospace,Menlo,monospace;color:#555">Requête de l’original (jamais envoyée ici) : POST /api/v1/shops/3/product-availability-periods/products/document · {"ids":[14,19]} → un PDF.
    La colonne de droite est le PDF d’une période tel que TF Buddy le rend sans magasin (GET, période 8, 04/12/2026).</div></body></html>`);
  await q.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche');
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
