/* Demande de Sam du 05/12/2026 (« refaire l'ux du fichier ») : Caisse › Tickets, un ticket ouvert, « reçu PDF ».
 * Aujourd'hui l'aperçu s'ouvre sur l'original TF Buddy (Times, « Ticket de caisse », points décimaux) ; proposé : le reçu
 * composé au gabarit des documents (variante A, recommandée ; B : la TVA en petit tableau), l'original à côté.
 * Données FICTIVES du banc (magasin 3, « SRL Boulangerie Exemple ») : le ticket 479679 du jour, 6 lignes à 6 %, 30,70 €.
 *
 * Deux bancs, depuis la racine du dépôt :
 *   - avant  : l'arbre SANS le prototype (git archive HEAD | tar -x -C <arbre-avant>), sur 9060 ;
 *   - après  : l'arbre AVEC le prototype (git apply prototype.diff), sur 9050.
 *   cd <arbre> && TMPDIR=<dossier> HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 \
 *     BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:<port> panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC_AVANT=http://127.0.0.1:9060 BANC=http://127.0.0.1:9050 node panel/docs/maquettes/demandes-2026-12-05/ticket-de-caisse/capturer.cjs
 *
 * Chromium sans écran n'affiche pas un PDF dans une page. Avant : le banc rend un PDF vide à la place de l'original ; la
 * page de TF Buddy est redessinée ici dans le cadre (reconstitution d'après la capture de Sam : sa police, ses colonnes,
 * ses points décimaux ; les chiffres sont ceux du ticket du banc). Après : la pièce composée est demandée en `format=html`
 * (la page que le moteur PDF imprime), servie avec les en-têtes de la vraie réponse PDF (nom du fichier, X-Document).
 * Toute requête qui ne va pas à 127.0.0.1 est bloquée.
 * Images : avant.png, apres-A.png, apres-B.png, original-A.png (« Original TF Buddy » dans l'aperçu proposé), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, AVANT = process.env.BANC_AVANT || 'http://127.0.0.1:9060', APRES = process.env.BANC || 'http://127.0.0.1:9050';
const TICKET = 479679;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const HAUT = 760;   // le cadrage : la visionneuse, ses 760 premiers pixels (en-tête, lignes, totaux)

/** L'original TF Buddy redessiné (reconstitution d'après la capture de Sam), avec les lignes du ticket du banc. */
function pageTfb(t, L) {
  const p2 = n => (Math.round(n * 100) / 100).toFixed(2);
  const ht = v => v * 100 / 106;
  let base = 0;
  const lignes = L.map((l, i) => { const brut = l.total, net = ht(brut); base += net;
    return `<tr><td>${i + 1}</td><td>${l.nom}</td><td class="n">${p2(l.q)}</td><td class="n">${p2(l.remise)}</td><td class="n">${p2(ht(l.pu))}</td><td class="n">6.00</td><td class="n">${p2(net)}</td><td class="n">${p2(brut)}</td></tr>`; }).join('');
  const tot = L.reduce((s, l) => s + l.total, 0), bHt = Math.round(tot * 100 / 106 * 100) / 100;
  return `<div class="pg" style="width:794px;min-height:1000px;background:#fff;box-shadow:0 1px 6px rgba(0,0,0,.18);padding:56px 60px;box-sizing:border-box;font:13px/1.35 'Times New Roman',Times,'Liberation Serif',serif;color:#000">
    <style>.pg table{border-collapse:collapse}.pg .l td{border:1px solid #000;padding:3px 5px;font-size:12px}.pg .l th{border:1px solid #000;padding:3px 5px;font-size:12px;text-align:left;font-weight:700}.pg .n{text-align:right}</style>
    <div style="font-size:30px;font-weight:700;margin:0 0 18px">Ticket de caisse</div>
    <table style="margin:0 0 16px"><tr><td style="padding:1px 16px 1px 0"><b>Date</b></td><td>${t.jour} ${t.h}:${String(TICKET % 60).padStart(2, '0')}</td></tr><tr><td style="padding:1px 16px 1px 0"><b>N° ticket</b></td><td>${t.cle}</td></tr></table>
    <div style="font-weight:700;margin:0 0 2px">Émetteur</div>
    <div style="margin:0 0 20px">SRL Boulangerie Exemple<br>rue de l’Exemple 12<br>6041 Gosselies<br>TVA : BE0000000097</div>
    <table class="l" style="width:100%"><tr><th>#</th><th>Produit</th><th>Qté</th><th>Rém.</th><th>Net</th><th>TVA</th><th>Total net</th><th>Total brut</th></tr>${lignes}</table>
    <table style="margin:16px 0 0 auto;font-size:13px"><tr><td style="padding:2px 14px"><b>Total HT</b></td><td class="n">${p2(bHt)}</td></tr>
      <tr><td style="padding:2px 14px;vertical-align:top"><b>Total TVA</b><div style="font-size:8px;line-height:1.2;color:#000">base ${p2(bHt)} · taux 6.00 · taxe ${p2(tot - bHt)}</div></td><td class="n" style="vertical-align:top">${p2(tot - bHt)}</td></tr>
      <tr><td style="padding:2px 14px"><b>Total brut</b></td><td class="n">${p2(tot)}</td></tr></table>
    <div style="margin-top:22px">Mode de paiement : ${t.paiement === 'espèces' ? 'Cash' : 'Card'}</div></div>`;
}

async function contexte(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob):/.test(u) ? r.continue() : r.abort(); });
  return ctx;
}

/** Caisse › Tickets, le ticket ouvert, « reçu PDF » : la visionneuse. `html` : la pièce composée servie en page. */
async function ouvrir(b, base, html) {
  const ctx = await contexte(b), vus = [];
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    if (pa === '/dashboard/caisse/document') {
      const rep = await r.fetch(), h = rep.headers();
      vus.push(u.search.replace(/^\?/, '') + ' → ' + rep.status() + ' ' + (h['content-type'] || '') + ' · ' + (h['content-disposition'] || '') + (h['x-document'] ? ' · X-Document: ' + h['x-document'] : ''));
      if (html && h['x-document'] === 'compose') {
        u.searchParams.set('format', 'html');
        const page = await r.fetch({ url: u.toString() });
        return r.fulfill({ status: 200, body: await page.body(), headers: { 'content-type': 'text/html; charset=utf-8', 'content-disposition': h['content-disposition'], 'x-document': 'compose' } });
      }
      return r.fulfill({ response: rep });
    }
    return r.continue();
  });
  const p = await ctx.newPage(); p.err = []; p.vus = vus;
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(base + '/dashboard/index.html?shop=3&vue=caisse&ca=tickets', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-act="ticket"]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  if (!await p.$(`[data-act="ticket"][data-id="${TICKET}"]`)) { await p.click('[data-act="plus"]'); }   // « N de plus » : la journée entière
  await p.waitForSelector(`[data-act="ticket"][data-id="${TICKET}"]`, { timeout: 30000 });
  await p.click(`[data-act="ticket"][data-id="${TICKET}"]`);
  await p.waitForSelector(`[data-act="recu"][data-id="${TICKET}"]`, { timeout: 60000 });
  await p.click(`[data-act="recu"][data-id="${TICKET}"]`);
  await p.waitForSelector('#db-doc .doc-cadre', { timeout: 60000 });
  await p.waitForFunction(() => !document.querySelector('#db-doc [data-doc="telecharger"][disabled]'), null, { timeout: 60000 });
  await p.waitForTimeout(800);
  return p;
}

/** La page composée dans le cadre, posée comme une page A4 dans un visionneur (gris autour, marges de 14 mm). */
const enPage = p => p.evaluate(() => {
  const f = document.querySelector('#db-doc iframe.doc-cadre'), d = f && f.contentDocument;
  if (!d || !d.body || d.body.dataset.mq) { return; }
  d.body.dataset.mq = '1';
  d.documentElement.style.background = '#e9e6e1';
  Object.assign(d.body.style, { width: '794px', boxSizing: 'border-box', minHeight: '1000px', margin: '18px auto', padding: '53px', background: '#fff', boxShadow: '0 1px 6px rgba(0,0,0,.18)' });
});
const photo = async (p, nom) => {
  await p.waitForTimeout(400);
  const r = await p.$eval('#db-doc .doc-modale', e => { const x = e.getBoundingClientRect(); return { x: x.x, y: x.y, width: x.width }; });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: r.x - 10, y: r.y - 10, width: r.width + 20, height: HAUT + 20 } });
  console.log('✓', nom, await p.$eval('#db-doc .doc-t', e => e.innerText.replace(/\n/g, ' · ')));
};

/** La planche : les colonnes titrées, une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 28px 28px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 20px;font-size:15px;max-width:${r.lignes[0].length * (r.largeur + 24)}px}
    .r{display:flex;gap:24px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:17px;margin:0 0 2px} .s{color:#666;font-size:14px;margin:0 0 8px;min-height:40px;width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1.5 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [];

  // Avant : le code d'aujourd'hui. Le serveur sert l'original (ticket non facturé), sans X-Document : « · original TF Buddy »,
  // pas de bascule. Le PDF vide du banc est remplacé par la page de TF Buddy redessinée.
  let p = await ouvrir(b, AVANT, false);
  const D = await p.evaluate(async id => { const j = JSON.parse(localStorage.getItem('tfb-magasin:3')).acces;
    return (await fetch('../api/cockpit/dashboard/caisse/ticket?shop=3&id=' + id, { headers: { 'X-TFB-Jeton': j } })).json(); }, TICKET);
  if (p.vus.length !== 1 || /x-document/i.test(p.vus[0]) || await p.$('#db-doc [data-doc="original"]')) { throw new Error('avant : on attendait l’original seul, sans bascule — ' + p.vus.join(' | ')); }
  await p.evaluate(html => { const c = document.querySelector('#db-doc .doc-cadre'); const d = document.createElement('div');
    d.className = c.className; d.style.cssText = 'overflow:hidden;background:#e9e6e1;display:flex;justify-content:center;padding:18px 0'; d.innerHTML = html; c.replaceWith(d); }, pageTfb(D.ticket, D.lignes));
  await photo(p, 'avant');
  console.log('  avant :', p.vus.join(' | '));
  erreurs.push(...p.err); await p.context().close();

  // A (recommandée) : le prototype. Le reçu composé ; « Original TF Buddy » à côté.
  p = await ouvrir(b, APRES, true);
  if (!/X-Document: compose/.test(p.vus[0] || '') || !await p.$('#db-doc [data-doc="original"]')) { throw new Error('après : le composé n’est pas servi — ' + p.vus.join(' | ')); }
  await enPage(p); await photo(p, 'apres-A');
  console.log('  A :', p.vus.join(' | '));

  // B : la même pièce, la TVA en petit tableau par taux (base, TVA, TTC) ; les totaux réduits au total payé. Dans la page
  // (ce ticket n'a qu'un taux : la base et le TTC de la ligne sont le Total HT et le total ; à plusieurs taux, une ligne chacun).
  await p.evaluate(() => {
    const d = document.querySelector('#db-doc iframe.doc-cadre').contentDocument, tx = d.querySelector('table.tx');
    const L = [...tx.querySelectorAll('tr')].map(r => [...r.children].map(c => c.textContent));
    const ht = L[0][1], tva = L.filter(l => /^TVA /.test(l[0])), tot = L[L.length - 1];
    const t = d.createElement('table'); t.className = 't'; t.setAttribute('cellpadding', '0'); t.setAttribute('cellspacing', '0'); t.style.cssText = 'width:62%;margin:14px 0 0 auto';
    t.innerHTML = '<thead><tr><th>Taux</th><th class="num">Base HT</th><th class="num">TVA</th><th class="num">TTC</th></tr></thead><tbody>'
      + tva.map(l => `<tr><td>${l[0].replace(/^TVA /, '')}</td><td class="num">${ht}</td><td class="num">${l[1]}</td><td class="num">${tot[1]}</td></tr>`).join('') + '</tbody>';
    tx.before(t);
    tx.innerHTML = `<tr class="du"><td>${tot[0]}</td><td class="num">${tot[1]}</td></tr>`;
  });
  await photo(p, 'apres-B');

  // L'original dans l'aperçu proposé : le bouton « Original TF Buddy » (original=1), son nom suffixé _TF-Buddy.
  await p.click('#db-doc [data-doc="original"]');
  await p.waitForSelector('#db-doc [data-doc="compose"]:not([disabled])', { timeout: 60000 }); await p.waitForTimeout(600);
  await p.evaluate(html => { const c = document.querySelector('#db-doc .doc-cadre'); const d = document.createElement('div');
    d.className = c.className; d.style.cssText = 'overflow:hidden;background:#e9e6e1;display:flex;justify-content:center;padding:18px 0'; d.innerHTML = html; c.replaceWith(d); }, pageTfb(D.ticket, D.lignes));
  await photo(p, 'original-A');
  console.log('  original :', p.vus[p.vus.length - 1]);
  erreurs.push(...p.err); await p.context().close();

  await planche(b, {
    titre: 'Caisse › Tickets › « reçu PDF » : le reçu d’un ticket',
    question: 'Ticket fictif du banc : 6 lignes, TVA 6 %, 30,70 € payés en espèces. Aujourd’hui un ticket non facturé ouvre l’original de TF Buddy, seul ; proposé : le reçu composé au gabarit des documents, « Original TF Buddy » à côté.',
    largeur: 820,
    lignes: [[
      { t: 'Aujourd’hui', s: 'l’original de TF Buddy, sans bascule (page redessinée d’après la capture de Sam)', f: 'avant.png' },
      { t: 'Proposé · A (recommandé)', s: 'la TVA par taux dans les totaux ; la remise et le taux par ligne n’apparaissent que s’ils existent', f: 'apres-A.png' },
      { t: 'Proposé · B', s: 'la TVA en petit tableau par taux (base, TVA, TTC), puis le total payé', f: 'apres-B.png' },
    ]],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
