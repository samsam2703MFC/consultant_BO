/* « Le Modèle alimente le Plan » (doublon 3 de l'audit du 03/12/2026) — avant / après.
 * L'application Production (/production/) du site assemblé servi en local ; ses lectures (plan, clôture) sont lues en
 * production, en lecture seule ; rien n'est écrit. « avant » sert production.js du dernier commit, « après » celui du
 * dépôt. Dans « après », le Modèle de la semaine de TF Buddy est SIMULÉ (quantités FICTIVES ajoutées à la réponse du
 * plan, le compte du magasin simulé) et la réponse de la clôture aussi : la maquette montre l'écran, pas TF Buddy.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/modele-alimente-plan/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), { execSync } = require('child_process');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', MODE = process.argv[2] === 'avant' ? 'avant' : 'apres';
const RACINE = path.resolve(__dirname, '../../../..');
const JS_AVANT = MODE === 'avant' ? execSync('git show HEAD:panel/public/production/production.js', { cwd: RACINE }) : null;
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const page = async (sansCompte, cloture) => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (MODE === 'apres' && !sansCompte) { await ctx.addInitScript(() => { window.DashTfb = { entetes: () => Promise.resolve({ 'X-TFB-Jeton': 'maquette' }) }; }); }
    if (JS_AVANT) { await ctx.route('**/production/production.js*', r => r.fulfill({ contentType: 'application/javascript', body: JS_AVANT })); }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (m !== 'GET') {
        if (MODE === 'apres' && /\/production\/flux\/cloture/.test(pa)) { return r.fulfill({ json: cloture }); }
        return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } });
      }
      try {
        const res = await fetch(PROD + pa, { signal: AbortSignal.timeout(60000) });
        let corps = Buffer.from(await res.arrayBuffer());
        if (MODE === 'apres' && /^\/production\/flux\/plan/.test(pa) && res.status === 200) {
          const d = JSON.parse(corps.toString());
          if (sansCompte) { d.modele = { lu: false }; }
          else {
            // FICTIF : 9 produits au Modèle de la semaine, leur quantité du jour.
            let n = 0;
            for (const l of d.lignes || []) { if (n < 9 && l.groupe === 'Viennoiserie') { l.modele = Math.max(0, Math.round((l.prevJ || l.total || 0) * 1.1)); n++; } }
            d.modele = { lu: true, produits: n, remplis: n };
          }
          corps = Buffer.from(JSON.stringify(d));
        }
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: corps });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    return p;
  };
  const photo = async (p, nom, plein) => { await p.waitForTimeout(500); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const ouvrir = async (p, pg, date) => {
    await p.goto(`http://127.0.0.1:8098/production/?shop=3&page=${pg}&date=${date}`, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('.pf-intro', { timeout: 120000 });
    await p.evaluate(() => document.fonts.ready);
  };
  // 1. Le Plan de production : d'où vient la prévision.
  let p = await page(false);
  await ouvrir(p, 'plan', '2026-12-03');
  await photo(p, MODE + '-1-plan');
  // 2. Les paramètres : les obligatoires (le minimum par défaut).
  await ouvrir(p, 'params', '2026-12-03');
  await photo(p, MODE + '-2-parametres');
  // 3. La Clôture : l'intro, puis l'enregistrement.
  const ok = { ok: true, report: 18, jete: 7, comptes: 34, tfbuddy: { etat: 'valide', n: 34, texte: 'Rapprochement de TF Buddy validé (34 produits), avec les comptages de la clôture.' } };
  p = await page(false, ok);
  await ouvrir(p, 'cloture', '2026-12-02');
  await photo(p, MODE + '-3-cloture');
  if (MODE === 'apres') {
    await p.click('[data-cloturer]'); await p.waitForTimeout(800);
    await p.evaluate(() => window.scrollTo(0, 0));
    await photo(p, 'apres-4-cloture-validee');
    const inc = { ok: true, report: 18, jete: 7, comptes: 30, tfbuddy: { etat: 'incomplet', n: 2, texte: 'Le rapprochement de TF Buddy reste ouvert : 2 produits sans comptage ou à recompter (Ballon, Pistolet). Il se valide dans Production › Retours.' } };
    p = await page(false, inc);
    await ouvrir(p, 'cloture', '2026-12-02');
    await p.click('[data-cloturer]'); await p.waitForTimeout(800);
    await p.evaluate(() => window.scrollTo(0, 0));
    await photo(p, 'apres-5-cloture-incomplete');
    p = await page(true);
    await ouvrir(p, 'plan', '2026-12-03');
    await photo(p, 'apres-6-plan-sans-compte');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
