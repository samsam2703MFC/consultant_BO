/* Décision 11 (audit fonctionnel du 04/12/2026, part 5, C4) : Pertes s'ouvre sur « Ce mois » (le mois d'avant le 1er) ;
 * le panel TF Buddy s'ouvre sur « Aujourd'hui ». Avant : le vrai écran au banc. A : le même écran sur « Aujourd'hui »
 * (le bouton qui existe déjà) ; B : on garde « Ce mois », montré un 1er du mois (horloge de la page au 01/12, 9 h 30).
 * Le simulateur rend les mêmes pertes pour toute période : pour « Aujourd'hui », la réponse du cockpit est remplacée par
 * une réponse d'un seul jour de la forme que TF Buddy rend (vue en GET le 04/12/2026, magasin 3 : pièces jetées, mais ni
 * ventes ni chiffre d'affaires sur un jour seul). Le code du dashboard n'est pas touché. Depuis la racine du dépôt :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8763 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/11-pertes-periode/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8763';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 246, y: 120, width: 1194, height: 640 };   // la page, sans le rail ni la barre du haut
const ICI = new Date(), AUJ = ICI.getFullYear() + '-' + String(ICI.getMonth() + 1).padStart(2, '0') + '-' + String(ICI.getDate()).padStart(2, '0');
// Un jour seul, tel que le cockpit le rend de la réponse de TF Buddy (pdtPertes) : pas de ventes (`sold_qty` 0, `net_turnover` null).
const P = (id, nom, j, cout) => ({ id, nom, jetes: j, vendus: 0, pct: 100, valeur: 0, cout, raison: 'date dépassée', raisonN: j });
const JOUR = { ok: true, du: AUJ, au: AUJ, resume: { jetes: 28, valeur: 0, cout: 28.82, ca: 0, pctCa: null, vendus: 0, pctRecette: 0, produits: 4, raison: 'date dépassée' },
  categories: [{ nom: 'Petite Boulangerie', jetes: 23, valeur: 0, cout: 5.41, pctRecette: 0, produits: [P(1300012, 'Sandwich', 23, 5.41)] },
    { nom: 'Soupes', jetes: 3, valeur: 0, cout: 21.35, pctRecette: 0, produits: [P(2120004, 'Soupe Potiron & Citron', 2, 14.8), P(2120009, 'Soupe Carotte & Gingembre', 1, 6.55)] },
    { nom: 'Viennoiserie Ind.', jetes: 2, valeur: 0, cout: 2.06, pctRecette: 0, produits: [P(1610007, 'Gosette Pomme', 2, 2.06)] }], top: [] };

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [];
  const page = async horloge => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE' });
    if (horloge) { await ctx.clock.setFixedTime(horloge); }
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob):/.test(u) ? r.continue() : r.abort(); });
    await ctx.route('**/api/cockpit/**', r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
      if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
      if (pa === '/dashboard/produits/pertes' && u.searchParams.get('du') === u.searchParams.get('au')) { return r.fulfill({ status: 200, json: Object.assign({}, JOUR, { du: u.searchParams.get('du'), au: u.searchParams.get('au') }) }); }
      return r.continue();
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(e.message));
    await p.goto(BASE + '/dashboard/index.html?shop=3&vue=produits&pr=pertes', { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('.pdt-module [data-act="wper"]', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await lu(p); await p.evaluate(() => document.fonts.ready);
    return p;
  };
  const lu = p => p.waitForFunction(() => { const m = document.querySelector('.pdt-module'); return m && !m.querySelector('.cai-fil') && /jetés|Aucune perte/.test(m.innerText); }, null, { timeout: 60000 });
  const photo = async (p, nom) => { await p.waitForTimeout(500); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom, '·', await p.$eval('.pdt-module .cai-res', x => x.innerText.slice(0, 90))); };

  // Avant (et B, un jour ordinaire) : « Ce mois », du 1er à aujourd'hui.
  const p1 = await page(); await photo(p1, 'avant');
  // A : « Aujourd'hui », comme le panel (le bouton existe déjà : c'est l'écran qu'on verrait en arrivant).
  await p1.click('.pdt-module [data-act="wper"][data-v="jour"]'); await lu(p1); await photo(p1, 'apres-A');
  // B : « Ce mois » gardé ; le 1er du mois, l'écran s'ouvre sur le mois d'avant, complet.
  const p2 = await page(new Date(AUJ.slice(0, 8) + '01T09:30:00')); await photo(p2, 'apres-B');

  // La planche : avant | A | B.
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const col = (t, f) => `<div><div style="margin:0 0 12px">${t}</div><img src="${img(f)}" style="display:block;border:1px solid #d9d4cc"></div>`;
  const q = await (await b.newContext({ deviceScaleFactor: 1 })).newPage(); await q.setViewportSize({ width: 3 * CADRE.width + 4 * 24, height: CADRE.height + 110 });
  await q.setContent(`<html><body style="margin:0;background:#f4f1ec;font:600 20px/1.3 system-ui,sans-serif;color:#2b2b2b"><div style="display:flex;gap:24px;padding:20px 24px">
    ${col('Avant · s’ouvre sur « Ce mois » (du 1er à aujourd’hui)', 'avant.png')}
    ${col('A · s’ouvre sur « Aujourd’hui », comme le panel : TF Buddy ne donne pas les ventes d’un jour seul', 'apres-A.png')}
    ${col('B · on garde « Ce mois » ; le 1er, le mois d’avant entier', 'apres-B.png')}</div></body></html>`);
  await q.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche');
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
