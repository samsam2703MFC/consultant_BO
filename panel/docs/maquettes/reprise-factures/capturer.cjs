/* Captures de la reprise des Factures (04/12/2026), au banc seulement (TF Buddy simulé, données fictives).
 *   node capturer.cjs avant 8302 <dossier>   — le code de départ (8e1d31cc), le même banc des Factures
 *   node capturer.cjs apres 8301 <dossier>   — ce code
 * Rien n'est lu ni écrit hors du banc local. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const [, , MODE, PORT, OUT] = process.argv;
const BASE = 'http://127.0.0.1:' + PORT;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
// Le jeton du magasin dans la forme du panel TF Buddy (`sub`, `id_shop`, `panel_session_id`), valeurs fictives.
const JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, panel_session_id: 'banc' }) + '.banc-magasin';
(async () => {
  await fetch(BASE + '/banc/factures-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Garde-fou : aucune requête hors du banc local.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') ? r.continue() : r.abort(); });
  // La session du cockpit, simulée (un franchisé du magasin 3 fictif) ; les écritures hors des Factures sont refusées.
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET' && !/^\/dashboard\/(factures|tfb|clients\/tva)/.test(pa)) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    return r.continue();
  });
  const p = await ctx.newPage();
  const err = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource|ERR_FAILED/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async (nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, MODE + '-' + nom + '.png'), fullPage: !!plein }); console.log('✓', MODE + '-' + nom); };
  const lu = async () => { await p.waitForSelector('.fac-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.fac-module .cai-fil') && !/Lecture /.test((document.querySelector('.fac-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); await p.waitForTimeout(250); };
  const clic = async s => { await p.click('.fac-module ' + s); await lu(); };
  const onglet = o => clic(`[data-act="onglet"][data-v="${o}"]`);
  const existe = async s => (await p.$('.fac-module ' + s)) !== null;
  const haut = () => p.evaluate(() => window.scrollTo(0, 0));
  const vers = s => p.evaluate(s => { const e = document.querySelector('.fac-module ' + s); if (e) { e.scrollIntoView({ block: 'center' }); } }, s);

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=factures', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);

  // 1. L'onglet Peppol : l'inscription du magasin, ce qui manque aux entreprises, les refus en clair.
  await onglet('peppol');
  await clic('[data-act="pfiltre"][data-v="tout"]');
  await photo('1-peppol');
  if (MODE === 'apres') {
    await clic('[data-act="pfiltre"][data-v="non"]');
    await photo('2-peppol-a-envoyer');
    // Inscrire le magasin.
    await p.click('.fac-module [data-act="pinscrire"]'); await p.waitForSelector('.cai-fen');
    await photo('3-inscrire-magasin');
    await p.click('.cai-fen [data-act="pinscrire-ok"]'); await p.waitForSelector('.fac-module .cai-msg', { timeout: 30000 }); await lu();
    await photo('4-magasin-inscrit');
    // Un envoi : en cours, sans bouton, relu.
    const un = await p.$('.fac-module [data-act="fpeppol"]');
    if (un) { await un.click(); await p.waitForSelector('.fac-module .cai-msg', { timeout: 150000 }); await lu(); await clic('[data-act="pfiltre"][data-v="encours"]'); await photo('5-envoi-en-cours'); }
  } else {
    await clic('[data-act="pfiltre"][data-v="non"]');
    await photo('2-peppol-a-envoyer');
  }

  // 2. Émises : le détail d'une facture refusée (Garage Dumont, l'adresse vide), le destinataire, la référence.
  await onglet('emises'); await clic('[data-act="ptype"][data-v="annee"]');
  const id808 = await p.evaluate(() => { const r = [...document.querySelectorAll('.fac-module tr')].find(tr => /Garage Dumont/.test(tr.innerText)); const b = r && r.querySelector('[data-act="fdet"]'); return b ? b.dataset.id : null; });
  if (id808) { await clic(`[data-act="fdet"][data-id="${id808}"]`); await p.waitForSelector('.fac-module tr.cai-det'); await lu(); await vers('tr.cai-det'); await photo('6-detail-refusee'); }
  if (MODE === 'apres' && id808) {
    await p.click(`.fac-module [data-act="dest"][data-id="${id808}"]`); await p.waitForSelector('.cai-fen');
    await p.fill('.cai-fen [data-champ="moTva"]', 'BE0634551090'); await p.click('.cai-fen [data-act="dest-vies"]'); await p.waitForTimeout(1500);
    await photo('8-destinataire-vies');
    await p.click('.cai-fen [data-act="fermer"]');
  }
  // 3. La note de crédit.
  const idAv = await p.evaluate(() => { const b = document.querySelector('.fac-module [data-act="favoir"]'); return b ? b.dataset.id : null; });
  if (idAv) {
    await clic(`[data-act="favoir"][data-id="${idAv}"]`); await p.waitForSelector('.fac-module [data-act="aq"]');
    if (MODE === 'apres') {
      await p.waitForFunction(() => !/Lecture des produits/.test(document.querySelector('.fac-module').innerText), null, { timeout: 30000 });
      await p.fill('.fac-module [data-champ="apu"] >> nth=0', '1,40'); await p.press('.fac-module [data-champ="apu"] >> nth=0', 'Tab'); await lu();
      await p.click('.fac-module [data-act="asup"] >> nth=1'); await lu();
      const opt = await p.evaluate(() => { const o = document.querySelectorAll('.fac-module [data-champ="xprod"] option'); return o[3] ? o[3].value : null; });
      if (opt) { await p.selectOption('.fac-module [data-champ="xprod"]', opt); await lu(); await p.click('.fac-module [data-act="xajout"]'); await lu(); }
      await p.fill('.fac-module [data-champ="motif"]', 'Prix du plateau revu, café non servi, un jus remplacé.');
    } else {
      await p.click('.fac-module [data-act="aq"][data-v="-1"] >> nth=0');
    }
    await photo('9-note-de-credit');
    await clic('[data-act="avoir-retour"]');
  }
  // 4. Les impayés des entreprises, toutes les factures d'un client.
  if (MODE === 'apres') {
    await clic('[data-act="impayes"]'); await photo('10-impayes-entreprises');
    await clic('[data-act="ic-voir"] >> nth=0'); await clic('[data-act="cvue"][data-v="toutes"]'); await photo('11-client-toutes');
    await clic('[data-act="client-retour"]');
  }
  // 5. Paiements différés : le bon de commande, les remises, la remarque d'un ticket.
  await onglet('differes'); await clic('[data-act="client"][data-id="800"]'); await p.waitForSelector('.fac-module [data-act="etablir"]');
  await photo('12-differes');
  if (MODE === 'apres') {
    await p.click('.fac-module [data-act="tkremise"] >> nth=0'); await p.waitForSelector('.cai-fen');
    await p.fill('.cai-fen [data-champ="moRem"] >> nth=0', '1,50'); await p.press('.cai-fen [data-champ="moRem"] >> nth=0', 'Tab');
    await photo('13-remises-ticket');
    await p.click('.cai-fen [data-act="tkremise-ok"]'); await p.waitForSelector('.fac-module .cai-msg', { timeout: 30000 }); await lu();
    await p.click('.fac-module [data-act="tkbon"] >> nth=2'); await p.waitForSelector('.cai-fen'); await p.fill('.cai-fen [data-champ="moVal"]', 'BC-2026-131');
    await photo('14-bon-ticket');
    await p.click('.cai-fen [data-act="tk-ok"]'); await p.waitForSelector('.fac-module .cai-msg', { timeout: 30000 }); await lu();
    await photo('15-differes-apres');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'sans erreur JS');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
