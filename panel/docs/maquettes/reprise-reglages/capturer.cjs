/* La reprise du panel TF Buddy, part F (04/12/2026, audit panel/docs/audit-reprise-2026-12-04/F-marketing-support-reglages.md) :
 * captures AVANT (le code de départ, 8e1d31cc) et APRÈS (ce code), au banc, données FICTIVES.
 * Le vrai dashboard (site assemblé servi en local), magasin 3 ; les routes des modules touchés (frais, réglages, boutique,
 * campagnes, assistance, compte TF Buddy) vont au banc (TF Buddy simulé : frais_sim.php, reglages_sim.php…) ; le reste est
 * lu en production, en lecture seule (toute écriture hors banc est refusée par le script).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8361 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8362 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   PHASE=apres SITE=8361 BANC=8362 node panel/docs/maquettes/reprise-reglages/capturer.cjs
 *   (AVANT : le même script sur une copie du commit de départ, PHASE=avant SITE=8363 BANC=8364) */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const PHASE = process.env.PHASE || 'apres', SITE = process.env.SITE || '8361', BANCP = process.env.BANC || '8362';
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:' + BANCP + '/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
const jeton = shop => 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop, sub: 57 }) + '.banc-magasin';
const AU_BANC = /^\/(exploitation\/frais|dashboard\/(reglages|tfb|boutique|campagnes|supports|assistance))/;
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  for (const r of ['frais', 'reglages', 'boutique', 'assistance', 'campagnes']) { await fetch('http://127.0.0.1:' + BANCP + '/banc/' + r + '-raz'); }
  const err = [];
  const contexte = async shopJeton => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (shopJeton) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [jeton(shopJeton), T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = AU_BANC.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j && banc) { h['X-TFB-Jeton'] = j; }   // le jeton du banc ne part jamais en production (elle répondrait « session expirée »)
        const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    p.on('dialog', d => d.accept());
    p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
    return p;
  };
  let p = await contexte(3);
  const photo = async (nom, plein) => {
    await p.waitForTimeout(500);
    const t = await p.evaluate(() => document.body.innerText + document.body.innerHTML);
    if (/LEURRE|onerror|javascript:alert/.test(t)) { err.push('leurre visible dans ' + nom); }
    await p.screenshot({ path: path.join(OUT, PHASE + '-' + nom + '.png'), fullPage: !!plein }); console.log('✓', PHASE + '-' + nom);
  };
  const ouvrir = async (q, sel) => {
    await p.goto('http://127.0.0.1:' + SITE + '/dashboard/?shop=3&' + q, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector(sel, { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };
  const vers = async sel => { await p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -70); } }, sel); };
  const apres = PHASE === 'apres';

  /* ── 1. Frais (bloquants 1-3, gênant 6, E18) ────────────────────────────────────────────── */
  await ouvrir('vue=frais', '.fx .fx-t');
  // Le mois en cours, puis novembre (le tableau du panel) ; le ‹ › ne va pas au-delà du mois en cours (avant).
  await photo('1-frais-decembre');
  await p.click('[data-frm="-1"]'); await p.waitForSelector('.fx .fx-t'); await p.waitForTimeout(600);
  await vers(apres ? '.frl' : '.fx-aj');
  await photo('1b-frais-novembre-lignes');
  if (apres) {
    // Modifier une ligne : l'électricité, sa date et son montant.
    await p.click('.frl [data-frl="modifier"][data-id="403"]'); await p.waitForSelector('.frl tr.frl-ed');
    await p.fill('.frl tr.frl-ed [data-frlf="montant"]', '428,15'); await p.fill('.frl tr.frl-ed [data-frlf="date"]', '2026-11-14');
    await photo('1c-frais-modifier');
    await p.click('.frl tr.frl-ed [data-frl="enregistrer"]'); await p.waitForSelector('.frl .frl-msg.ok', { timeout: 30000 }); await p.waitForTimeout(800); await vers('.frl');
    await photo('1d-frais-modifie');
    // Supprimer une ligne (confirmation acceptée) : les frais bancaires.
    await p.click('.frl [data-frl="supprimer"][data-id="406"]'); await p.waitForSelector('.frl .frl-msg.ok', { timeout: 30000 }); await p.waitForTimeout(800); await vers('.frl');
    await photo('1e-frais-supprime');
    // Janvier 2027 (un mois futur), puis décembre : « Copier du mois précédent » (confirmation acceptée).
    await p.click('[data-frm="1"]'); await p.waitForTimeout(400); await p.click('[data-frm="1"]'); await p.waitForTimeout(400);
    await p.click('[data-frm="1"]'); await p.waitForSelector('.fx .frl'); await p.waitForTimeout(600);
    await photo('1f-frais-janvier-futur');
    await p.click('[data-frm="-1"]'); await p.waitForSelector('.fx .frl'); await p.waitForTimeout(600); await vers('.frl');
    await p.click('.frl [data-frl="copier"]'); await p.waitForSelector('.frl .frl-msg.ok', { timeout: 30000 }); await p.waitForTimeout(900); await vers('.frl');
    await photo('1g-frais-decembre-copie');
    // Le formulaire d'ajout : la date choisie (le jour du mois).
    await vers('.fx-aj'); await photo('1h-frais-ajout-jour');
    // Sans compte TF Buddy du magasin : les lignes se lisent, les gestes demandent le compte.
    const p0 = p; p = await contexte(null); await ouvrir('vue=frais', '.fx .fx-t'); await vers('.frl'); await photo('1i-frais-sans-compte'); await p.context().close(); p = p0;
  } else {
    await vers('.fx-aj'); await photo('1h-frais-ajout-jour');
  }

  /* ── 2. Modèles d'e-mail (E4) ───────────────────────────────────────────────────────────── */
  await ouvrir('vue=reglages&rg=modeles', '.rgl-apercu');
  await photo('2-modele-facture');
  if (apres) {
    // Mettre en gras un mot du complément, puis enregistrer : la mise en forme repart telle quelle.
    await p.evaluate(() => { const e = document.querySelector('[data-f="modele-complement"]'); e.focus(); const r = document.createRange(); const t = e.querySelector('p').lastChild; r.selectNodeContents(e.querySelector('p span')); const s = getSelection(); s.removeAllRanges(); s.addRange(r); });
    await p.click('[data-act="mef"][data-v="bold"]');
    await p.click('[data-act="modele-ok"]'); await p.waitForSelector('.cai-msg.cai-ok', { timeout: 30000 });
    await photo('2b-modele-enregistre');
  }

  /* ── 3. Assistance : pièces acceptées, base de connaissance ─────────────────────────────── */
  await ouvrir('vue=assistance&as=demandes', '.ast-module .cai-tete');
  await p.waitForSelector('.ast-module table', { timeout: 60000 });
  await p.click('[data-act="nouvelle"]'); await p.waitForSelector('.ast-form', { timeout: 30000 }); await vers('.ast-joindre');
  await photo('3-assistance-pieces');
  if (apres) {
    await p.click('.cai-tabs [data-v="savoir"]'); await p.waitForSelector('.ast-savoir', { timeout: 30000 });
    await photo('3b-base-connaissance');
    await p.selectOption('[data-f="filtre.kcat"]', { index: 1 }); await p.waitForTimeout(300);
    await photo('3c-base-connaissance-categorie');
  }

  /* ── 4. E17 : le compte TF Buddy d'un autre magasin (le jeton du magasin 5 sur l'écran du magasin 3) ────── */
  p = await contexte(5);
  await ouvrir('vue=boutique', '.btq-module .cai-tete'); await p.waitForTimeout(1500);
  await photo('4-boutique-jeton-autre-magasin');
  await ouvrir('vue=marketing&mk=campagnes', '#db-rail'); await p.waitForTimeout(4000);
  await vers('.cpg-module, .cpg');
  await photo('4b-campagnes-jeton-autre-magasin');

  await b.close();
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); process.exitCode = 1; }
})();
