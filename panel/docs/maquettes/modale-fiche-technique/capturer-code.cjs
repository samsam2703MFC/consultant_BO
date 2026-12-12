/* L'onglet « Fiche technique » de la modale produit, tel que le dashboard le dessine (code du 12/12/2026), au banc
 * seulement (TF Buddy simulé, données FICTIVES : clients-panel/banc/produits_sim.php, produit 2300016 « Club »).
 *   PHP_CLI_SERVER_WORKERS=4 BANC_ACCES=panel php -S 127.0.0.1:8098 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/modale-fiche-technique/capturer-code.cjs 8098
 * → code-produit.png, code-3-pieces.png, code-sous-recette.png (1440 px) et code-produit-tel.png, code-sous-recette-tel.png (390 px).
 * Pour ouvrir la modale sans les ventes du jour (le banc n'a pas de base), le script expose ficheOuvrir dans SA copie de
 * dashboard.js (window.__ftOuvrir) ; le code servi ne change pas. La modale est posée à plat pour être capturée en entier.
 * Aucune requête hors du banc local ; aucune écriture. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const PORT = process.argv[2] || '8098';
const BASE = 'http://127.0.0.1:' + PORT;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
const JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, panel_session_id: 'banc' }) + '.banc-magasin';
const A_PLAT = `html.db-fiche-ouverte,html.db-fiche-ouverte body{overflow:visible!important;height:auto!important}
#db-fiche .fi-modale{position:absolute!important;max-height:none!important;height:auto!important;overflow:visible!important}
#db-fiche .fi-voile{position:absolute!important;height:var(--ft-h,100vh)!important}.tu-annonce{display:none!important}`;

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const prise = async (vp, nom, faire) => {
    const ctx = await b.newContext({ viewport: vp, deviceScaleFactor: 2, locale: 'fr-BE' });
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') || u.startsWith('blob:') ? r.continue() : r.abort(); });
    await ctx.route('**/dashboard/dashboard.js*', async r => {
      const rep = await r.fetch(); let js = await rep.text();
      js = js.replace('  function ficheOuvrir(b) {', '  window.__ftOuvrir = b => ficheOuvrir(b);\n  function ficheOuvrir(b) {');
      return r.fulfill({ response: rep, body: js });
    });
    await ctx.route('**/api/cockpit/**', r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
      if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
      return r.continue();
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(nom + ' : ' + e.message));
    await p.goto(BASE + '/dashboard/index.html?shop=3&vue=produits', { waitUntil: 'domcontentloaded' });
    await p.waitForFunction(() => typeof window.__ftOuvrir === 'function', null, { timeout: 90000 });
    await p.evaluate(() => document.fonts.ready);
    await p.evaluate(() => { const b = document.createElement('button'); Object.assign(b.dataset, { fprod: '2300016', fnom: 'Club', fq: '', fv: '', ft: '', fc: '', fp: '', fcat: 'Sandwiches garnis' }); window.__ftOuvrir(b); });
    await p.click('#db-fiche [data-fong="4"]');
    await p.waitForSelector('#db-fiche .ft-carte', { timeout: 60000 });
    await faire(p);
    await p.waitForTimeout(300);
    await p.addStyleTag({ content: A_PLAT });
    const haut = await p.evaluate(() => { const m = document.querySelector('#db-fiche .fi-modale'); m.scrollTop = 0; window.scrollTo(0, 0);
      if (innerWidth <= 760) { m.style.setProperty('top', '0px', 'important'); }
      document.documentElement.style.setProperty('--ft-h', (m.getBoundingClientRect().bottom + scrollY + 60) + 'px'); return m.getBoundingClientRect().top + scrollY; });
    if (haut < 0) { err.push(nom + ' : modale au-dessus de la page (' + haut + ')'); }
    const deb = await p.evaluate(() => document.documentElement.scrollWidth > innerWidth);
    await p.screenshot({ path: path.join(__dirname, nom + '.png'), fullPage: true });
    console.log(nom, 'débordement', deb);
    await ctx.close();
  };
  const sous = async p => { await p.click('#db-fiche [data-ftsr="902"]'); await p.waitForSelector('#db-fiche .ft-tsous', { timeout: 60000 }); await p.waitForSelector('#db-fiche .ft-carte'); };
  const trois = async p => { await p.click('#db-fiche [data-ftq="1"]'); await p.click('#db-fiche [data-ftq="1"]'); };
  await prise({ width: 1440, height: 940 }, 'code-produit', async () => {});
  await prise({ width: 1440, height: 940 }, 'code-3-pieces', trois);
  await prise({ width: 1440, height: 940 }, 'code-sous-recette', sous);
  await prise({ width: 390, height: 844 }, 'code-produit-tel', async () => {});
  await prise({ width: 390, height: 844 }, 'code-sous-recette-tel', sous);
  await b.close();
  console.log('erreurs', err.length ? err : 'aucune');
})();
