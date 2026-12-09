/* Factures › Émises : une facture et ses notes de crédit reliées par un liseré vertical (demande du 07/12/2026).
 * Captures au banc seulement (TF Buddy simulé, données fictives : clients-panel/banc/factures_sim.php), 1440 × 940.
 *   node capturer.cjs avant <port>      — l'écran d'aujourd'hui (avant.png)
 *   node capturer.cjs A <port>          — MAQUETTE A : les notes et le solde en lignes sous la facture (apres-A.png)
 *   node capturer.cjs B <port>          — MAQUETTE B : le calcul empilé dans la case du montant (apres-B.png)
 *   node capturer.cjs code <port>       — le code (A validée le 07/12/2026), sans rien redessiner (code-*.png)
 * A et B sont des maquettes : le script redessine les lignes dans la page du banc, le code du dashboard ne change pas.
 * Aucune requête hors du banc local. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const [, , MODE, PORT] = process.argv;
const BASE = 'http://127.0.0.1:' + PORT;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
const JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, panel_session_id: 'banc' }) + '.banc-magasin';
const CSS = `
/* A : le liseré descend de la facture le long de ses notes et s'arrête, en coude, sur le solde. */
.fac tr.fac-lie > td { border-top: 0 !important; padding-top: 5px; padding-bottom: 5px; font-size: 12.5px; }
.fac tr.fac-lie > td:nth-child(2) { position: relative; padding-left: 34px; }
.fac tr.fac-lie > td:nth-child(2)::before { content: ''; position: absolute; left: 18px; top: 0; bottom: 0; width: 2px; background: var(--muted); }
.fac tr.fac-lie.fac-lie-fin > td:nth-child(2)::before { bottom: 50%; }
.fac tr.fac-lie.fac-lie-fin > td:nth-child(2)::after { content: ''; position: absolute; left: 18px; top: 50%; margin-top: -2px; width: 11px; height: 2px; background: var(--muted); }
.fac tr.fac-lie.fac-lie-fin > td { padding-bottom: 10px; }
.fac tr.fac-lie .fac-solde { font-weight: 500; }
/* B : le même calcul, empilé dans la case du montant. */
.fac .fac-calc { display: inline-grid; justify-items: end; gap: 2px; padding-right: 10px; border-right: 2px solid var(--muted); }
.fac .fac-calc .sub { display: block; }
.fac .fac-calc .fac-solde { font-weight: 500; }
`;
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
  const err = [];
  p.on('pageerror', e => err.push(e.message));
  let emises = null;
  p.on('response', async r => { if (/\/dashboard\/factures\/emises\?/.test(r.url()) && /periode=\d{4}(&|$)/.test(r.url())) { try { emises = await r.json(); } catch (e) { /* relue */ } } });
  const lu = async () => { await p.waitForSelector('.fac-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.fac-module .cai-fil') && !/Lecture /.test((document.querySelector('.fac-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); await p.waitForTimeout(250); };
  const clic = async s => { await p.click('.fac-module ' + s); await lu(); };

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=factures', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await clic('[data-act="onglet"][data-v="emises"]'); await clic('[data-act="ptype"][data-v="annee"]');
  await p.waitForTimeout(500);

  if (MODE !== 'avant' && MODE !== 'code') {
    await p.addStyleTag({ content: CSS });
    await p.evaluate(([D, mode]) => {
      const fE = n => new Intl.NumberFormat('fr-BE', { style: 'currency', currency: 'EUR' }).format(n);
      const fD = d => d ? d.slice(8, 10) + '/' + d.slice(5, 7) : '—';
      D.factures.filter(f => f.corrections.length).forEach(f => {
        const c = document.querySelector(`.fac-module input[data-champ="zcoche"][data-id="${f.id}"]`); if (!c) { return; }
        const tr = c.closest('tr'), td = tr.children, etat = td[6].innerHTML;
        if (mode === 'A') {
          td[5].innerHTML = fE(f.avant); td[6].innerHTML = '';
          const notes = f.corrections.map(n => `<tr class="fac-lie"><td class="fac-c"></td><td>${n.numero}<span class="sub">note de crédit</span></td><td></td><td>${fD(n.date)}</td><td></td><td class="num">− ${fE(-n.montant)}</td><td></td><td>${n.peppol === 'envoyee' ? '<span class="cai-ok">envoyée</span>' : '<span class="cai-faible">pas envoyée</span>'}</td><td class="cai-act"><button type="button" class="linklike">PDF</button></td></tr>`).join('');
          const solde = `<tr class="fac-lie fac-lie-fin"><td class="fac-c"></td><td><span class="fac-solde">Solde</span></td><td></td><td></td><td></td><td class="num"><span class="fac-solde">${fE(f.montant)}</span></td><td>${etat}</td><td></td><td></td></tr>`;
          tr.insertAdjacentHTML('afterend', notes + solde);
        } else {
          td[5].innerHTML = `<span class="fac-calc"><span>${fE(f.avant)}</span>${f.corrections.map(n => `<span class="sub">${n.numero} · − ${fE(-n.montant)}</span>`).join('')}<span class="fac-solde">${fE(f.montant)}</span></span>`;
        }
      });
    }, [emises, MODE]);
    await p.waitForTimeout(300);
  }
  // Les deux factures qui ont une note de crédit sont en bas de la liste : la capture est celle du tableau, de sa tête
  // (cachée ici : les lignes d'avant n'apprennent rien) à sa fin, depuis la facture F-3-2026-0108.
  await p.evaluate(() => {
    const c = document.querySelector('.fac-module input[data-champ="zcoche"][data-id="6008"]'); if (!c) { return; }
    let tr = c.closest('tr').previousElementSibling;
    while (tr) { const av = tr.previousElementSibling; tr.remove(); tr = av; }
  });
  await p.waitForTimeout(300);
  const nom = MODE === 'avant' ? 'avant' : MODE === 'code' ? 'code-1-liste' : 'apres-' + MODE;
  await p.locator('.fac-module table').first().screenshot({ path: path.join(__dirname, nom + '.png') });
  if (MODE === 'code') {
    // 2. Le détail de la facture créditée en partie : il s'ouvre sous le solde. 3. La recherche par le n° de la note.
    await clic('[data-act="fdet"][data-id="6002"]');
    await p.locator('.fac-module table').first().screenshot({ path: path.join(__dirname, 'code-2-detail.png') });
    await clic('[data-act="fdet"][data-id="6002"]');
    await p.fill('#fac-q', 'NC-3-2026-0004'); await p.waitForTimeout(400);
    await p.locator('.fac-module table').first().screenshot({ path: path.join(__dirname, 'code-3-recherche-note.png') });
    // 4. Le PDF de la note, depuis sa ligne : la route des notes de crédit est appelée.
    const [rep] = await Promise.all([p.waitForResponse(r => /\/dashboard\/factures\/document\?/.test(r.url()), { timeout: 60000 }), p.click('.fac-module tr.fac-lie [data-act="npdf"]')]);
    const q = new URL(rep.url()).searchParams;
    console.log('PDF de la note :', q.get('type'), q.get('id'), rep.status());
  }
  console.log('✓', nom, err.length ? 'ERREURS : ' + err.join(' | ') : 'sans erreur JS');
  await b.close();
})();
