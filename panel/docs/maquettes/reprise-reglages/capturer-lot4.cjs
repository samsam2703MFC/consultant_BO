/* La reprise du panel TF Buddy, part F, lot 4 « le confort » (04/12/2026, audit panel/docs/audit-reprise-2026-12-04/
 * F-marketing-support-reglages.md, confort 9 à 16) : captures AVANT (le code de départ, 0195dc5f) et APRÈS (ce code), au
 * banc, données FICTIVES. Le vrai dashboard (site assemblé servi en local), magasin 3 ; les routes des modules touchés vont
 * au banc (TF Buddy simulé : boutique_sim.php, reglages_sim.php, assistance_sim.php, banc.php pour les demandes hors zone) ;
 * le reste est lu en production, en lecture seule (toute écriture hors banc est refusée par le script).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8563 -t <site> <site>/router.php &
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8564 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   PHASE=apres SITE=8563 BANC=8564 node panel/docs/maquettes/reprise-reglages/capturer-lot4.cjs
 *   (AVANT : le même script sur une copie du commit de départ, avec les simulateurs de ce commit, PHASE=avant SITE=8561 BANC=8562) */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const PHASE = process.env.PHASE || 'apres', SITE = process.env.SITE || '8563', BANCP = process.env.BANC || '8564';
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:' + BANCP + '/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
const JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, sub: 57 }) + '.banc-magasin';
const AU_BANC = /^\/dashboard\/(reglages|tfb|boutique|assistance|bureaux-dev|clients|livraison)/;
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  for (const r of ['reglages-raz', 'boutique-raz', 'assistance-raz', 'hors-zone-raz', 'livraison-raz', 'boutique-stripe-reprise']) { await fetch('http://127.0.0.1:' + BANCP + '/banc/' + r); }
  const err = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: 'http://127.0.0.1:' + SITE });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    const banc = AU_BANC.test(pa);
    if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j && banc) { h['X-TFB-Jeton'] = j; }   // le jeton du banc ne part jamais en production
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message + ' — ' + (e.stack || '').split('\n').slice(1, 4).join(' | ')));
  p.on('dialog', d => d.accept());
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async nom => {
    await p.waitForTimeout(500);
    const t = await p.evaluate(() => document.body.innerText + document.body.innerHTML);
    if (/LEURRE|onerror|javascript:alert|GEBABEBB|BE00 0000/.test(t)) { err.push('leurre ou banque visible dans ' + nom); }
    await p.screenshot({ path: path.join(OUT, 'lot4-' + PHASE + '-' + nom + '.png') }); console.log('✓', 'lot4-' + PHASE + '-' + nom);
  };
  const ouvrir = async (q, sel) => {
    await p.goto('http://127.0.0.1:' + SITE + '/dashboard/?shop=3&' + q, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector(sel, { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(600);
  };
  const vers = async sel => { await p.evaluate(s => { const e = typeof s === 'string' ? document.querySelector(s) : null; if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -70); } }, sel); };
  const apres = PHASE === 'apres';

  /* ── 1. Livraison › Bureaux : les demandes hors zone (confort 9) ───────────────────────────── */
  await ouvrir('vue=bureaux', '.pcl-hz-st');
  await p.evaluate(() => { const e = [...document.querySelectorAll('.pcl-tz')].find(x => /Demandes hors zone/.test(x.textContent)); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -80); } });
  await photo('1-hors-zone');
  if (apres) {
    await p.click('.pcl-hz-filtres [data-act="hz-f"][data-v="toutes"]'); await p.waitForTimeout(400);
    await p.evaluate(() => { const e = document.querySelector('.pcl-hz-filtres'); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -160); } });
    await photo('1b-hors-zone-toutes');
    await p.fill('#pcl-hzq', 'fleur'); await p.waitForTimeout(400);
    await photo('1c-hors-zone-recherche');
  }

  /* ── 2. Assistance › Réunions : de groupe / individuelles (confort 10) ─────────────────────── */
  await ouvrir('vue=assistance&as=reunions', '.ast-reus, .ast-sec');
  await photo('2-reunions');
  if (apres) { await p.click('[data-act="mfiltre"][data-v="group"]'); await p.waitForTimeout(400); await photo('2b-reunions-groupe'); }

  /* ── 3. Réglages › Mon profil : la fiche du magasin (confort 11) ───────────────────────────── */
  await ouvrir('vue=reglages&rg=profil', '.rgl-moi');
  await photo('3-profil');

  /* ── 4. Réglages › Modèles : le polonais (confort 15) ──────────────────────────────────────── */
  await ouvrir('vue=reglages&rg=modeles', '.rgl-apercu');
  if (apres) { await p.selectOption('[data-f="modele-langue"]', 'pl'); await p.waitForSelector('.rgl-apercu', { timeout: 30000 }); await p.waitForTimeout(800); }
  await photo('4-modele-langue');

  /* ── 5. Boutique › Réglages : fuseau, créneaux, restrictions (confort 12, 13, 16) ──────────── */
  await ouvrir('vue=boutique&bo=reglages', '.btq-bloc[data-bloc="collect"]');
  // Le retrait de 11:00 à 14:15, créneaux d'une heure, « Créer selon les horaires ».
  await p.fill('.btq-bloc[data-bloc="collect"] [data-b="collect.debut"]', '11:00');
  await p.fill('.btq-bloc[data-bloc="collect"] [data-b="collect.fin"]', '14:15');
  await p.fill('.btq-bloc[data-bloc="collect"] [data-b="collect.duree"]', '60');
  await p.click('.btq-bloc[data-bloc="collect"] [data-act="cr-generer"]'); await p.waitForTimeout(400);
  await vers('.btq-bloc[data-bloc="collect"]');
  await photo('5-creneaux');
  // Le fuseau : une zone hors d'Europe (après) ; la liste d'avant n'a que l'Europe.
  const n = await p.evaluate(() => document.querySelectorAll('[data-b="fuseau"] option').length);
  console.log('  fuseaux proposés :', n);
  if (apres) { await p.selectOption('[data-b="fuseau"]', 'America/Toronto'); }
  await vers('.btq-bloc[data-bloc="fuseau"]');
  await photo('6-fuseau');
  // Les restrictions de retrait : chercher « pain » dans les produits.
  await vers('.btq-bloc[data-bloc="restrictions"]');
  if (apres) { await p.fill('.btq-rs-q', 'pain'); await p.waitForTimeout(300); }
  await photo('7-restrictions');
  if (apres) {
    // La liste ouverte n'est pas une capture possible (menu natif) : les éléments visibles, écrits dans la console.
    const vus = await p.evaluate(() => [...document.querySelectorAll('[data-rs="cible"] option')].filter(o => o.value && !o.hidden).map(o => o.textContent));
    console.log('  éléments visibles pour « pain » :', vus.join(' · '));
  }

  /* ── 6. Boutique › Paiements : copier les détails pour le support (confort 14) ─────────────── */
  await ouvrir('vue=boutique&bo=paiements', '.btq-stripe');
  await photo('8-stripe');
  if (apres) { await p.click('[data-act="stripe-copier"]'); await p.waitForTimeout(500); await photo('8b-stripe-copie'); console.log('  presse-papiers :', JSON.stringify(await p.evaluate(() => navigator.clipboard.readText()))); }

  await b.close();
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); process.exitCode = 1; }
})();
