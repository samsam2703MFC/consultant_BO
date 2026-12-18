/* Factures › Émises par numéro de TVA : le code (18/12/2026), au banc, sans rien redessiner. 1440 × 940.
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 panel/docs/maquettes/clients-panel/banc/banc.php &   (depuis la racine)
 *   node panel/docs/maquettes/factures-par-tva/capturer-code.cjs 8098
 * code-1-trouvee.png (« be 0412.338.901 » tapé), code-2-ses-factures.png (« Toutes ses factures › »),
 * code-3-inconnue.png (BE0999999999), code-4-nom.png (« Hainaut » : la recherche d'avant, sans ligne).
 * Aucune requête hors du banc local ; toute écriture est refusée. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const [, , PORT] = process.argv;
const BASE = 'http://127.0.0.1:' + PORT;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
const JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, panel_session_id: 'banc' }) + '.banc-magasin';
(async () => {
  await fetch(BASE + '/banc/factures-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') || u.startsWith('blob:') ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    return r.continue();
  });
  const p = await ctx.newPage();
  const err = [], appels = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('response', r => { if (/\/dashboard\/factures\/par-tva\?/.test(r.url())) { appels.push(new URL(r.url()).searchParams.get('tva') + ' ' + r.status()); } });
  const lu = async () => { await p.waitForSelector('.fac-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.fac-module .cai-fil') && !/Lecture |lecture des entreprises/.test(document.querySelector('.fac-module').innerText), null, { timeout: 60000 }); await p.waitForTimeout(300); };
  const clic = async s => { await p.click('.fac-module ' + s); await lu(); };
  const taper = async v => { await p.fill('#fac-q', ''); await p.type('#fac-q', v, { delay: 15 }); await lu(); };
  const prise = async nom => { await p.locator('.fac-module').first().screenshot({ path: path.join(__dirname, nom + '.png') }); console.log('✓', nom); };

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=factures', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await clic('[data-act="onglet"][data-v="emises"]'); await clic('[data-act="ptype"][data-v="annee"]');

  await taper('be 0412.338.901');
  const lignes = await p.$$eval('.fac-module tbody tr:not(.cai-det)', L => L.filter(t => t.querySelector('[data-act="fdet"]')).map(t => t.innerText.includes('BE0412338901')));
  console.log('factures montrées :', lignes.length, lignes.every(Boolean) ? '(toutes de BE0412338901)' : '(AUTRES CLIENTS !)');
  await prise('code-1-trouvee');
  await clic('[data-act="tva-voir"]');
  console.log('vue client :', await p.$eval('.fac-module .cai-barre', e => e.innerText.replace(/\s+/g, ' ')));
  await prise('code-2-ses-factures');
  await clic('[data-act="client-retour"]');
  await taper('BE0999999999'); await prise('code-3-inconnue');
  await taper('Hainaut');
  console.log('« Hainaut » : ligne TVA ?', await p.$('.fac-module .fac-partva') ? 'oui (FAUX)' : 'non');
  await prise('code-4-nom');
  console.log('appels par-tva :', appels.join(', '));
  console.log(err.length ? 'ERREURS : ' + err.join(' | ') : 'sans erreur JS');
  await b.close();
})();
