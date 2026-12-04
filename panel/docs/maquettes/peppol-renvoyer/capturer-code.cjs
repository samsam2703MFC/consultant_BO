/* Renvoyer par Peppol, le code (04/12/2026, maquette validée : « ok fait le ») : captures de l'écran réel au banc, données
 * FICTIVES ; les écritures vont au TF Buddy simulé du banc (factures_sim.php), jamais à l'API réelle.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8401 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/peppol-renvoyer/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8401';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    return r.continue();
  });
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  const photo = async nom => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const bandeau = (t, s) => p.evaluate(([t, s]) => {
    let d = document.getElementById('mq-bandeau'); if (!d) { d = document.createElement('div'); d.id = 'mq-bandeau'; document.body.appendChild(d); }
    d.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:99999;background:#2b2b2b;color:#fff;font:600 15px/1.4 system-ui,sans-serif;padding:10px 22px';
    d.innerHTML = '<span style="color:#f2c4a3">' + t + '</span>' + (s ? ' <span style="font-weight:400;color:#ddd">· ' + s + '</span>' : '');
  }, [t, s || '']);
  const lu = async () => { await p.waitForFunction(() => { const m = document.querySelector('#dash'); return m && !/Lecture |lecture…/.test(m.innerText.slice(0, 4000)); }, null, { timeout: 90000 }); await p.waitForTimeout(1200); };

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=factures', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-act="onglet"][data-v="peppol"]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('[data-act="onglet"][data-v="peppol"]'); await lu();
  // Le magasin du banc n'est pas inscrit : il s'inscrit d'abord (sinon rien ne part, renvoi compris).
  if (await p.$('[data-act="pinscrire"]')) { await p.click('[data-act="pinscrire"]'); await p.click('[data-act="pinscrire-ok"]'); await p.waitForTimeout(3000); await lu(); }
  await p.click('[data-act="pfiltre"][data-v="envoyee"]'); await p.waitForTimeout(800);
  await bandeau('CODE · Factures › Peppol › Envoyés', '« renvoyer… » en gris sur chaque document remis');
  await photo('code-1-onglet-peppol');
  await p.click('[data-act="onglet"][data-v="emises"]'); await lu();
  await p.click('[data-act="ptype"][data-v="annee"]'); await lu();
  const id = await p.evaluate(() => { const tr = [...document.querySelectorAll('tr')].find(t => /(^|[\t\n])envoyée/.test(t.innerText) && t.querySelector('[data-act="fdet"]')); return tr ? tr.querySelector('[data-act="fdet"]').dataset.id : null; });
  if (!id) { throw new Error('pas de facture envoyée au banc'); }
  await p.click(`[data-act="fdet"][data-id="${id}"]`);
  await p.waitForSelector('[data-act="prenvoi"]', { timeout: 30000 });
  await p.evaluate(() => { const d = document.querySelector('.cai-sous .cai-btns'); if (d) { d.scrollIntoView({ block: 'center' }); } });
  await bandeau('CODE · Émises › détail d’une facture remise', '« Renvoyer par Peppol… »');
  await photo('code-2-detail');
  await p.click('.cai-btns [data-act="prenvoi"]'); await p.waitForSelector('[data-act="prenvoi-ok"]');
  const off = await p.$eval('[data-act="prenvoi-ok"]', x => x.disabled);
  await p.check('[data-champ="moRecu"]'); await p.waitForTimeout(300);
  const on = await p.$eval('[data-act="prenvoi-ok"]', x => !x.disabled);
  console.log('bouton désactivé sans la case :', off, '· activé avec :', on);
  await bandeau('CODE · la confirmation', 'le bouton ne s’active qu’avec la case cochée ; le serveur exige « confirme »');
  await photo('code-3-confirmer');
  await p.click('[data-act="prenvoi-ok"]'); await p.waitForTimeout(3500);
  await p.evaluate(() => { const d = document.querySelector('.cai-msg') || document.querySelector('#dash'); d.scrollIntoView({ block: 'center' }); });
  const msg = await p.evaluate(() => [...document.querySelectorAll('.cai-msg')].map(x => x.innerText).join(' | '));
  console.log('message :', msg);
  await bandeau('CODE · après le renvoi', 'le message, la facture relue');
  await photo('code-4-renvoyee');
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
