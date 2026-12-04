/* « Appels d'offres », avant / après (04/12/2026) : le vrai dashboard (site assemblé servi en local), magasin 3, Achats
 * branché sur le banc (TF Buddy simulé, données FICTIVES ; la table et la boîte du magasin : appels_sim.php, aucun e-mail
 * ne part). « Avant » : le même écran avec achats.js tel qu'il est sur la branche par défaut.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/appels-offres/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), { execSync } = require('child_process');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const AVANT = process.env.AVANT_REF || 'origin/claude/new-session-deedox';
(async () => {
  await fetch('http://127.0.0.1:8099/banc/achats-raz'); await fetch('http://127.0.0.1:8099/banc/appels-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [];
  const page = async avant => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    if (avant) {
      const vieux = execSync(`git show ${AVANT}:panel/public/dashboard/achats.js`, { cwd: path.join(__dirname, '../../../..'), maxBuffer: 1e8 });
      await ctx.route('**/dashboard/achats.js*', r => r.fulfill({ status: 200, contentType: 'application/javascript', body: vieux }));
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      const banc = /^\/(dashboard\/(achats|tfb)|fournisseurs\/reclamations\?)/.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(60000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
    return p;
  };
  const photo = async (q, nom) => { await q.mouse.move(5, 5); await q.waitForTimeout(400); await q.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const lu = async q => { await q.waitForSelector('.ach-module .ach', { timeout: 60000 }); await q.waitForFunction(() => !document.querySelector('.ach-module .ach-fil') && !/Lecture /.test((document.querySelector('.ach-module .ach') || {}).textContent || ''), null, { timeout: 60000 }); };
  const ouvrir = async (q, ao) => {
    await q.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=matieres' + (ao ? '&ao=' + ao : ''), { waitUntil: 'domcontentloaded' });
    await q.waitForSelector('#db-rail', { timeout: 90000 });
    await q.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await lu(q); await q.evaluate(() => document.fonts.ready);
  };

  // Avant : trois onglets, pas d'appel d'offres.
  const a = await page(true);
  await ouvrir(a, 'fournisseurs'); await photo(a, 'avant');

  // Après : l'onglet, vide ; un brouillon préparé ; relu (quantités, un fournisseur des environs ajouté) ; envoyé ; la liste.
  const p = await page(false);
  await ouvrir(p, 'appels');
  await p.fill('#ach-ao-mots', 'pommes, fraises, beurre'); await photo(p, 'apres-1-onglet');
  await p.click('.ach-module [data-act="ao-preparer"]'); await p.waitForSelector('.ach-module [data-act="ao-sur"]', { timeout: 60000 }); await lu(p);
  await photo(p, 'apres-2-brouillon');
  await p.fill('.ach-module [data-champ="aoQ"][data-id="0"]', '12'); await p.fill('.ach-module [data-champ="aoQ"][data-id="1"]', '4');
  await p.fill('.ach-module [data-champ="aoNom"]', 'Maraîcher du coin'); await p.fill('.ach-module [data-champ="aoEmail"]', 'contact@maraicher.example');
  await p.click('.ach-module [data-act="ao-dest-plus"]');
  await p.click('.ach-module [data-act="ao-enregistrer"]'); await p.waitForSelector('.ach-module .ach-msg.ach-ok', { timeout: 30000 }); await lu(p);
  await p.evaluate(() => window.scrollTo(0, 0)); await photo(p, 'apres-3-relu');
  await p.click('.ach-module [data-act="ao-sur"]'); await p.waitForSelector('.ach-module [data-act="ao-envoyer"]');
  await p.evaluate(() => document.querySelector('.ach-module [data-act="ao-envoyer"]').scrollIntoView({ block: 'end' })); await photo(p, 'apres-4-confirmer');
  await p.click('.ach-module [data-act="ao-envoyer"]'); await p.waitForSelector('.ach-module .ach-msg.ach-ok', { timeout: 60000 }); await lu(p);
  await p.evaluate(() => window.scrollTo(0, 0)); await photo(p, 'apres-5-envoye');
  await p.click('.ach-module [data-act="ao-fermer"]'); await lu(p); await photo(p, 'apres-6-liste');
  // Le rail : « Aller à une page… » trouve l'onglet.
  const envois = require('fs').existsSync(require('os').tmpdir() + '/banc-apo-envois.json') ? JSON.parse(require('fs').readFileSync(require('os').tmpdir() + '/banc-apo-envois.json', 'utf8')) : [];
  console.log('envois notés par le banc :', envois.map(e => e.a[0].adresse).join(', '));
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
