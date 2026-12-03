/* « Marketing › Boutique en ligne », le code (03/12/2026, module 9 du transfert de TF Buddy) : le vrai dashboard (site
 * assemblé servi en local), magasin 3, les routes du module branchées sur le banc (TF Buddy simulé : boutique_sim.php,
 * SOCIÉTÉS ET ADRESSES FICTIVES), avec le compte du magasin connecté ; le reste est lu en production, en lecture seule.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/boutique-tfb/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/boutique-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(boutique|tfb)/.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push('console : ' + m.text()); } });
    return p;
  };
  let p = await contexte(true);
  const photo = async (nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const ouvrir = async vue => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.waitForSelector('.btq-module .cai-tete', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
  };

  const bloc = async (id, haut) => { await p.evaluate(([i, h]) => { const e = document.querySelector('.btq-bloc[data-bloc="' + i + '"]'); const y = e.getBoundingClientRect().top + window.scrollY - (h || 70); window.scrollTo(0, y); }, [id, haut]); };
  const attendreMsg = async b => p.waitForSelector('.btq-bloc[data-bloc="' + b + '"] .btq-pied .cai-aide', { timeout: 30000 });

  // Réglages : le haut de la page (retrait, livraison), puis la page entière.
  await ouvrir('boutique');
  await p.waitForSelector('.btq-bloc[data-bloc="collect"]', { timeout: 60000 });
  await photo('code-1-reglages');
  await photo('code-1b-reglages-page-entiere', true);
  // Créer les créneaux selon les horaires, puis enregistrer : TF Buddy refuse de retirer un créneau qui sert à une restriction.
  await p.fill('[data-b="collect.duree"]', '90');
  await p.click('[data-act="cr-generer"][data-mode="collect"]');
  await photo('code-2-creneaux-prepares');
  await p.click('.btq-bloc[data-bloc="collect"] [data-act="enregistrer"]'); await attendreMsg('collect');
  await photo('code-3-creneau-utilise');
  // Remettre les créneaux de départ (relire), ajouter une exception et la livraison ouverte.
  await p.click('[data-act="relire"]').catch(() => {});
  await ouvrir('boutique'); await p.waitForSelector('.btq-bloc[data-bloc="exceptions"]', { timeout: 60000 });
  await bloc('exceptions');
  await p.click('[data-act="ex-ajout"]');
  const n = await p.$$eval('.btq-ex tbody tr', L => L.length);
  await p.fill('[data-b="exceptions.' + (n - 1) + '.date"]', new Date().getFullYear() + '-12-20');
  await p.selectOption('[data-b="exceptions.' + (n - 1) + '.type"]', 'custom');
  await p.fill('[data-b="exceptions.' + (n - 1) + '.motif"]', 'Dimanche avant Noël : ouvert');
  await p.selectOption('[data-b="exceptions.' + (n - 1) + '.retrait"]', '1');
  await p.fill('[data-b="exceptions.' + (n - 1) + '.retraitDebut"]', '08:00'); await p.fill('[data-b="exceptions.' + (n - 1) + '.retraitFin"]', '13:00');
  await p.click('.btq-bloc[data-bloc="exceptions"] [data-act="enregistrer"]'); await attendreMsg('exceptions');
  await bloc('exceptions');
  await photo('code-4-exceptions');
  // Les restrictions de retrait : modifier une règle.
  await bloc('restrictions');
  await p.click('.btq-bloc[data-bloc="restrictions"] [data-act="rs-modif"]');
  await p.fill('[data-rs="heure"]', '15:00');
  await bloc('restrictions');
  await photo('code-5-restriction-modifier');
  await p.click('.btq-bloc[data-bloc="restrictions"] [data-act="enregistrer"]'); await attendreMsg('restrictions');
  // Réductions et boîte e-mail : le mot de passe part à TF Buddy, il ne reste pas dans la page.
  await bloc('remises');
  await p.fill('[data-b="remises.0.pourcent"]', '15'); await p.fill('[data-b="remises.0.minimum"]', '30');
  await p.click('.btq-bloc[data-bloc="remises"] [data-act="enregistrer"]'); await attendreMsg('remises');
  await p.fill('[data-mdp]', 'mot-de-passe-FICTIF');
  await p.click('.btq-bloc[data-bloc="mail"] [data-act="enregistrer"]'); await attendreMsg('mail');
  const fuite = await p.evaluate(() => document.documentElement.outerHTML.includes('mot-de-passe-FICTIF') || document.documentElement.outerHTML.includes('LEURRE-SMTP'));
  if (fuite) { err.push('le mot de passe SMTP est resté dans la page'); }
  await bloc('remises');
  await photo('code-6-reductions-boite');
  // Paiements.
  await p.click('.btq [data-act="onglet"][data-v="paiements"]'); await p.waitForSelector('.btq-stripe', { timeout: 30000 });
  await p.evaluate(() => window.scrollTo(0, 0));
  await photo('code-7-paiements');
  await p.check('[data-champ="confirme"]');
  await photo('code-8-paiements-confirme');
  // Demandes de livraison : filtrer, changer un statut.
  await p.click('.btq [data-act="onglet"][data-v="demandes"]'); await p.waitForSelector('.btq [data-champ="statut"]', { timeout: 30000 });
  await p.selectOption('.btq [data-champ="statut"][data-id="31"]', 'contacted');
  await p.waitForSelector('.btq .cai-msg.cai-ok', { timeout: 30000 });
  await photo('code-9-demandes');
  await p.click('.btq [data-act="filtre"][data-v="new"]');
  await photo('code-10-demandes-nouvelles');

  // Sans le compte du magasin : l'écran le demande, rien ne part.
  await p.context().close();
  p = await contexte(false);
  await ouvrir('boutique'); await p.waitForSelector('.btq .cai-refus', { timeout: 60000 });
  await photo('code-11-sans-compte');
  await p.context().close();
  await b.close();
  if (err.length) { console.log('ERREURS :\n' + err.join('\n')); process.exitCode = 1; }
})().catch(e => { console.error(e); process.exit(1); });
