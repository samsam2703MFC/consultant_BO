/* « Un seul écrivain du prix de vente » (03/12/2026, audit des doublons, doublon 4) : avant / après, le vrai dashboard.
 * Le site assemblé servi en local (127.0.0.1:8110) ; les routes de Produits (Tarifs) et du compte TF Buddy du magasin sur
 * le banc (produits_sim.php : prix et maximums lus en production le 03/12/2026, le reste FICTIF), 127.0.0.1:8111 ; la fiche
 * produit lit ses ventes et sa recette en production, en lecture seule. « Adapter mon prix de vente » :
 *   AVANT, POST /analyse/produits/prix est rendu par le code du dernier commit (pxpPlan de HEAD, sur la ligne du produit du
 *   banc), sans rien écrire — l'ancien code passait par le compte du cockpit, que la capture n'utilise pas ;
 *   APRÈS, il va au banc, comme les Tarifs : une seule fonction écrit le prix (pxpEcrire, panel/src/prix_produit.php).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8110 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8111 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/prix-un-ecrivain/capturer.cjs avant|apres */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), { execSync, execFileSync } = require('child_process');
const QUOI = process.argv[2] === 'avant' ? 'avant' : 'apres';
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../..');
const BASE = 'http://127.0.0.1:8110', PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8111/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CROISSANT = '1610006';

/* AVANT : l'aperçu de « Adapter mon prix de vente » tel que le code du dernier commit le calcule (pxpPlan). */
function planAvant(corps) {
  const f = path.join(os.tmpdir(), 'prix_produit_head.php');
  fs.writeFileSync(f, execSync('git show HEAD:panel/src/prix_produit.php', { cwd: RACINE }));
  const code = 'require $argv[1]; $L = json_decode(file_get_contents($argv[2]), true)["produits"]; $l = pxpLigne($L, (int) $argv[3]);'
    + ' $p = pxpPlan($l, (float) $argv[4]); echo json_encode(["ok" => $p["erreur"] === null, "apercu" => true, "shop" => 3, "pid" => (int) $argv[3], "nom" => $l["name"], "prixHt" => (float) $argv[4]] + $p);';
  return JSON.parse(execFileSync('php', ['-r', code, f, path.join(RACINE, 'panel/docs/maquettes/clients-panel/banc/produits-gosselies.json'), String(corps.pid), String(corps.prixHt)]).toString());
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  await fetch('http://127.0.0.1:8111/banc/produits-raz');
  const err = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    if (connecte) { await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]); }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      if (QUOI === 'avant' && m === 'POST' && pa === '/analyse/produits/prix') {
        const c = JSON.parse(r.request().postData() || '{}');
        return c.apercu ? r.fulfill({ json: planAvant(c) }) : r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } });
      }
      const banc = /^\/dashboard\/(produits|tfb)/.test(pa) || (QUOI === 'apres' && pa === '/analyse/produits/prix');
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(60000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    return p;
  };
  const photo = async (p, nom) => { await p.waitForTimeout(500); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const ouvrir = async (p, url, sel) => {
    await p.goto(BASE + url, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector(sel, { timeout: 120000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(800);
  };
  /* Produits › Tarifs : la recherche, puis le prix d'un produit. */
  const tarifs = async (p, q) => {
    await ouvrir(p, '/dashboard/?shop=3&vue=produits&pr=tarifs', '.pdt-t');
    await p.fill('#pdt-tq', q); await p.waitForTimeout(400);
  };
  /* La fiche produit › Recette & marge : un prix testé, puis « Adapter mon prix de vente ». */
  const fiche = async (p, groupe, pid, ht) => {
    await ouvrir(p, '/dashboard/?shop=3&vue=produits', `[data-pdg="${groupe}"]`);
    await p.click(`[data-pdg="${groupe}"]`); await p.waitForSelector(`[data-pdp="${pid}"]`, { timeout: 60000 });
    await p.click(`[data-pdp="${pid}"]`); await p.click(`.pd-fiche[data-fprod="${pid}"]`);
    await p.waitForSelector('[data-fong="3"]', { timeout: 60000 }); await p.click('[data-fong="3"]');
    await p.waitForSelector('[data-fsiminput]', { timeout: 90000 });
    await p.fill('[data-fsiminput]', ht); await p.waitForTimeout(400);
    await p.waitForTimeout(1200);
    await p.evaluate(() => document.querySelector('#db-fiche [data-fadapt="lire"]').click());
    await p.waitForSelector('.fi-radapt.conf, .fi-radapt.fait', { timeout: 60000 });
    await p.locator('.fi-radapt').scrollIntoViewIfNeeded(); await p.waitForTimeout(300);
  };

  let p = await contexte(true);
  // 1. Un prix au-dessus du maximum du réseau, tel que TF Buddy le porte (Spaghetti Bolognaise : 12,90 €, maximum 9,90 €).
  await tarifs(p, 'Spaghetti');
  await photo(p, QUOI + '-1-tarifs-hors-max');
  // 2. Le prix tapé dans les Tarifs : 1,93 € pour un croissant.
  await tarifs(p, 'Croissant');
  await p.click(`[data-act="prix"][data-id="${CROISSANT}"]`); await p.fill('#pdt-prix', '1,93');
  if (QUOI === 'avant') {
    await photo(p, 'avant-2-tarifs-saisie');
    await p.press('#pdt-prix', 'Enter'); await p.waitForSelector('.cai-msg, .cai-ok, [class*="msg"]', { timeout: 30000 }).catch(() => {});
    await p.waitForTimeout(1500);
    await photo(p, 'avant-3-tarifs-enregistre');
  } else {
    await p.press('#pdt-prix', 'Enter'); await p.waitForSelector('.pdt-apercu', { timeout: 30000 });
    await photo(p, 'apres-2-tarifs-apercu');
    await p.click('[data-act="prix-confirmer"]'); await p.waitForTimeout(2500);
    await photo(p, 'apres-3-tarifs-enregistre');
    // Au-dessus du maximum : refusé, le même texte que la fiche.
    await p.click(`[data-act="prix"][data-id="${CROISSANT}"]`); await p.fill('#pdt-prix', '2,40');
    await p.press('#pdt-prix', 'Enter'); await p.waitForSelector('.pdt-apercu', { timeout: 30000 });
    await photo(p, 'apres-5-tarifs-au-dessus-du-max');
    await fetch('http://127.0.0.1:8111/banc/produits-raz');
  }
  // 4. La fiche produit : le même croissant, 1,83 € hors TVA testé (1,94 € TTC).
  p = await contexte(true);
  await fiche(p, 'Viennoiserie', CROISSANT, '1,83');
  await photo(p, QUOI + '-4-fiche-apercu');
  if (QUOI === 'apres') {
    // Sans le compte du magasin : l'aperçu le dit, rien ne s'écrit.
    p = await contexte(false);
    await fiche(p, 'Viennoiserie', CROISSANT, '1,83');
    await photo(p, 'apres-6-fiche-sans-compte');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
