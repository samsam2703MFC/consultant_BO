/* Renvoyer une facture déjà envoyée par Peppol (04/12/2026, Sam : « je dois pouvoir renvoyer à Peppol ») : avant / après,
 * au banc, données FICTIVES. L'après est l'écran réel retouché dans la page : rien n'est codé, rien n'est écrit.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8401 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/peppol-renvoyer/capturer.cjs */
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
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : rien ne s’écrit' } }); }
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
  await p.waitForSelector('[data-act="onglet"][data-v="emises"]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('[data-act="onglet"][data-v="emises"]'); await lu();
  await p.click('[data-act="ptype"][data-v="annee"]'); await lu();
  // Une facture d'entreprise déjà envoyée par Peppol : sa ligne dit « envoyée ».
  const id = await p.evaluate(() => { const tr = [...document.querySelectorAll('tr')].find(t => /(^|[\t\n])envoyée/.test(t.innerText) && t.querySelector('[data-act="fdet"]')); return tr ? tr.querySelector('[data-act="fdet"]').dataset.id : null; });
  if (!id) { throw new Error('pas de facture envoyée par Peppol au banc'); }
  await p.click(`[data-act="fdet"][data-id="${id}"]`); await p.waitForTimeout(2500);
  await p.evaluate(() => { const d = document.querySelector('.cai-sous'); if (d) { d.scrollIntoView({ block: 'center' }); } });
  await bandeau('AVANT · Émises › détail d’une facture envoyée par Peppol', 'aucun moyen de la renvoyer (le panel TF Buddy non plus)');
  await photo('avant-1-detail');
  // Après : « Renvoyer par Peppol… » à côté de l'e-mail, une confirmation.
  const num = await p.evaluate(() => {
    const btns = document.querySelector('.cai-sous .cai-btns');
    const x = document.createElement('button'); x.type = 'button'; x.className = 'btn btn--ghost'; x.textContent = 'Renvoyer par Peppol…'; btns.appendChild(x);
    const t = document.querySelector('tr.cai-ouv'); return t ? (t.innerText.match(/F\S*\d+\S*/) || [''])[0] : '';
  });
  await bandeau('APRÈS · « Renvoyer par Peppol… » pour une facture déjà envoyée', 'à côté de « Envoyer par e-mail »');
  await photo('apres-1-detail');
  await p.evaluate(n => {
    const w = document.createElement('div'); w.className = 'confirm cai-fen'; w.innerHTML = `<div class="confirm__box card" role="dialog" style="max-width:560px">
      <div class="cai-fen-tete"><h3>Renvoyer par Peppol</h3></div>
      <p class="cai-aide">La facture ${n || ''} est déjà partie par Peppol. Renvoyée, l’entreprise la recevra <b>une seconde fois</b> dans son logiciel comptable.</p>
      <p class="cai-aide">À faire seulement si elle ne l’a pas reçue, ou après avoir corrigé son identifiant Peppol.</p>
      <label style="display:flex;gap:8px;align-items:center;margin:12px 0"><input type="checkbox" checked> L’entreprise dit ne pas l’avoir reçue</label>
      <div class="confirm__actions"><button class="btn btn--ghost">Annuler</button><button class="btn btn--primary">Renvoyer par Peppol</button></div></div>`;
    document.body.appendChild(w);
  }, num);
  await bandeau('APRÈS · la confirmation', 'le serveur exige « confirme » ; sans réponse : « issue incertaine, relisez », jamais renvoyé');
  await photo('apres-2-confirmer');
  await p.evaluate(() => document.querySelectorAll('.confirm.cai-fen').forEach(x => x.remove()));

  // L'onglet Peppol : les envoyées, sans action aujourd'hui.
  await p.click('[data-act="onglet"][data-v="peppol"]'); await lu();
  await p.click('[data-act="pfiltre"][data-v="envoyee"]'); await p.waitForTimeout(800);
  await bandeau('AVANT · Factures › Peppol', 'une ligne « envoyée » n’a pas d’action');
  await photo('avant-2-onglet-peppol');
  await p.evaluate(() => {
    document.querySelectorAll('#dash table tbody tr').forEach(tr => {
      if (/(^|[\t\n])envoyée/.test(tr.innerText)) { const c = tr.querySelector('td.cai-act'); if (c && !c.querySelector('button')) { c.innerHTML = '<button type="button" class="linklike" style="color:#8a8a8a">renvoyer…</button>'; } }
    });
  });
  await bandeau('APRÈS · Factures › Peppol', '« renvoyer… » en gris sur une ligne envoyée, avec la même confirmation');
  await photo('apres-2-onglet-peppol');
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
