/* « Les demandes hors zone, un seul endroit » (03/12/2026, audit des doublons, doublon 2) : avant / après, le vrai dashboard.
 * AVANT : le site assemblé depuis le commit b2c0f83 (127.0.0.1:8097) ; APRÈS : le site d'aujourd'hui (127.0.0.1:8098).
 * Les routes de Livraison, des Clients, des bureaux en développement, de la Boutique et du compte TF Buddy du magasin sur le
 * banc (boutique_sim.php, livraison_sim.php, banc.php : sociétés et adresses FICTIVES) ; le reste lu en production, en
 * lecture seule.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   (avant : le banc du commit b2c0f83 aussi, sur 127.0.0.1:8096, pour l'onglet retiré)
 *   node panel/docs/maquettes/hors-zone-un-endroit/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUOI = process.argv[2] === 'avant' ? 'avant' : 'apres', BASE = QUOI === 'avant' ? 'http://127.0.0.1:8097' : 'http://127.0.0.1:8098';
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  for (const r of ['hors-zone-raz', 'boutique-raz', 'livraison-raz']) { await fetch('http://127.0.0.1:8099/banc/' + r); }
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) { await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]); }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = /^\/dashboard\/(bureaux-dev|clients|boutique|tfb|livraison)/.test(pa);
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        // Avant : l'onglet Demandes de livraison de la Boutique lit une route retirée depuis ; le banc du commit b2c0f83 la sert (8096).
        const B = QUOI === 'avant' && /^\/dashboard\/boutique\//.test(pa) ? 'http://127.0.0.1:8096/api/cockpit' : BANC;
        const res = await fetch((banc ? B : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    return p;
  };
  const ouvrir = async (p, vue, sel) => {
    await p.goto(BASE + '/dashboard/?shop=3&vue=' + vue, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector(sel, { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(800);
  };
  // Le bloc des demandes hors zone, dans Livraison › Bureaux › Bureaux en développement : la page, puis le bloc seul.
  const bloc = async (p, nom) => {
    const el = p.locator('.pcl-tz', { hasText: 'Demandes hors zone' });
    await el.scrollIntoViewIfNeeded(); await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom);
  };
  let p = await contexte(true);
  if (QUOI === 'avant') {
    await ouvrir(p, 'bureaux', '#pcl-dev');
    await bloc(p, 'avant-1-livraison-bureaux');
    await ouvrir(p, 'boutique', '.cai-tabs');
    await p.click('.cai-tabs [data-v="demandes"]'); await p.waitForSelector('.btq-st-sel', { timeout: 60000 }); await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(OUT, 'avant-2-boutique-demandes.png') }); console.log('✓ avant-2-boutique-demandes');
  } else {
    await ouvrir(p, 'bureaux', '.pcl-hz-st');
    await bloc(p, 'apres-1-livraison-bureaux');
    // Le statut changé sur la ligne : écrit dans TF Buddy, relu.
    await p.selectOption('.pcl-hz-st[data-id="30"]', 'contacted');
    await p.waitForSelector('.pcl-hz-msg'); await bloc(p, 'apres-2-statut-change');
    await p.click('[data-act="hz-fermees"]'); await bloc(p, 'apres-3-cloturees');
    await ouvrir(p, 'boutique', '.btq-bloc');
    await p.screenshot({ path: path.join(OUT, 'apres-4-boutique-deux-onglets.png') }); console.log('✓ apres-4-boutique-deux-onglets');
    p = await contexte(false);
    await ouvrir(p, 'bureaux', '#pcl-dev');
    await bloc(p, 'apres-5-sans-compte');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
