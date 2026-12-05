/* Décision 10 de l'audit complet du 05/12/2026 (part 3, A5) : dire dans l'aperçu que les pages « Document de transfert »
 * du rapport du mois sont restées celles de TF Buddy (le garde-fou de rtrRefaire ne les a pas refaites).
 * Captures au banc, données FICTIVES. Le dashboard est le vrai (Rapports › Mois › « Rapport du mois (PDF) ») ; la réponse
 * de `/dashboard/rapports/document?type=mois-pdf` vient de pieces.php : le VRAI `dmOriginal` + `rtrRefaire` devant trois
 * PDF fictifs (pages refaites, pages laissées telles quelles, pas de page de transfert), le banc ne servant qu'un PDF
 * sans page de transfert. L'après est une maquette : le texte sous le titre est récrit dans la page par ce script, et
 * l'en-tête `X-Document: tel-quel` est écrit à la main dans l'image des en-têtes. Le code du dashboard n'est pas touché.
 *   export TMPDIR=<dossier> HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8730 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   php -S 127.0.0.1:8930 panel/docs/maquettes/decisions-audit-complet/10-pages-tfb-telles-quelles/pieces.php &
 *   node panel/docs/maquettes/decisions-audit-complet/10-pages-tfb-telles-quelles/capturer.cjs   (depuis la racine du dépôt)
 * Images : avant.png (pages laissées telles quelles), avant-sans.png (pas de page de transfert : la même mention),
 * apres-A.png, apres-B.png, entetes-avant.png, entetes-apres.png, planche.png.
 * Après le code (variante B) : `ETAPE=code node …/capturer.cjs`, avec le banc seul (pieces.php inutile) : le banc sert
 * les trois cas selon le mois (rapports_sim.php, bancRptMoisPdf : octobre 2026 refait, novembre tel quel, août sans
 * page de transfert), rien n'est réécrit. Images : code.png (novembre, le cadrage d'apres-B.png), code-sans.png,
 * code-refait.png, code-entetes.png (les en-têtes lus au banc). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const CODE = process.env.ETAPE === 'code', MOIS = { 'tel-quel': '2026-11', sans: '2026-08', refait: '2026-10' };
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8730', PIECES = process.env.PIECES || 'http://127.0.0.1:8930';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 230, y: 24, width: 980, height: 100 };   // l'en-tête de l'aperçu (.doc-hd) et le haut de la pièce
const MOTS = {
  A: ' · pages de TF Buddy telles quelles',
  B: ' · original TF Buddy, pages de transfert telles quelles',
};
const CAS = [['refait', 'Pages de transfert refaites au gabarit'], ['tel-quel', 'Pages de transfert laissées telles quelles (garde-fou)'], ['sans', 'Pas de page de transfert ce mois-là']];

/** La réponse du vrai code pour un cas : { status, entetes, corps }. */
async function piece(cas) {
  const res = await fetch(PIECES + '/?cas=' + cas); const h = {};
  ['content-type', 'content-disposition', 'x-document', 'x-content-type-options'].forEach(k => { if (res.headers.get(k)) { h[k] = res.headers.get(k); } });
  return { status: res.status, entetes: h, corps: Buffer.from(await res.arrayBuffer()) };
}
/** Le dashboard du banc, Rapports › Mois de novembre 2026, l'aperçu du rapport du mois ouvert sur le cas donné. */
async function apercu(b, cas) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Rien ne sort de 127.0.0.1.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (!CODE && pa === '/dashboard/rapports/document' && u.searchParams.get('type') === 'mois-pdf') { const x = await piece(cas); return r.fulfill({ status: x.status, headers: x.entetes, body: x.corps }); }
    return r.continue();
  });
  const p = await ctx.newPage(), M = '.rpt-module';
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  const lu = async () => { await p.waitForTimeout(300); await p.waitForFunction(s => { const e = document.querySelector(s); return e && !/Lecture /.test(e.innerText); }, M, { timeout: 90000 }); await p.waitForTimeout(250); };
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=rapports', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector(M, { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu();
  await p.click(M + ' [data-act="onglet"][data-v="mois"]'); await lu();
  await p.fill(M + ' [data-champ="mois"]', CODE ? MOIS[cas] : '2026-11'); await p.dispatchEvent(M + ' [data-champ="mois"]', 'change'); await lu();
  await p.evaluate(() => document.fonts.ready);
  await p.click(`${M} [data-act="fichier"][data-type="mois-pdf"]`);
  await p.waitForSelector('#db-doc .doc-t span', { timeout: 60000 }); await p.waitForTimeout(1200);
  p.mention = () => p.evaluate(() => document.querySelector('#db-doc .doc-t span').textContent);
  return p;
}
const photo = async (p, nom) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom, '·', await p.mention()); };

/** Un bloc de texte sobre, rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur) {
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13px/1.6 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${titre}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}
/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [], vu = {};
  if (CODE) {
    // Le vrai code, au banc : la mention écrite par doc.js et les en-têtes de la réponse, mois par mois.
    for (const [cas, nom] of [['tel-quel', 'code'], ['sans', 'code-sans'], ['refait', 'code-refait']]) {
      const p = await apercu(b, cas); vu[cas] = await p.mention(); await photo(p, nom); erreurs.push(...p.err); await p.context().close();
    }
    const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
    const J = Math.floor(Date.now() / 1000);
    const lignes = [];
    for (const [c, nom] of CAS) {
      const r = await fetch(BASE + '/api/cockpit/dashboard/rapports/document?shop=3&type=mois-pdf&mois=' + MOIS[c], { headers: { 'X-TFB-Jeton': JETON } }); await r.arrayBuffer();
      const x = r.headers.get('x-document');
      lignes.push(`<b>${esc(nom)}</b>  <span class="g">mois=${MOIS[c]}</span>\n  ${r.status}  Content-Disposition: ${esc(r.headers.get('content-disposition'))}\n       `
        + (x ? `<span class="${x === 'tel-quel' ? 'ok' : ''}">X-Document: ${x}</span>` : '<span class="g">(pas d’en-tête X-Document)</span>')
        + `\n       <span class="${x === 'tel-quel' ? 'ok' : 'g'}">l’aperçu écrit : « ${esc(vu[c].split(' · ').slice(1).join(' · ') || 'rien après le nom du fichier')} »</span>`);
    }
    await texte(b, 'code-entetes', 'Codé : la réponse du cockpit au banc, les trois cas', '<span class="g">GET /api/cockpit/dashboard/rapports/document?shop=3&amp;type=mois-pdf&amp;mois=…</span>\n\n' + lignes.join('\n\n'), 980);
    console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // Aujourd'hui : les pages laissées telles quelles, puis un mois sans page de transfert : la même mention.
  let p = await apercu(b, 'tel-quel'); vu['tel-quel'] = await p.mention(); await photo(p, 'avant');
  // Proposé : la même fenêtre, la mention récrite (ce que doc.js écrirait en lisant `X-Document: tel-quel`).
  const fichier = vu['tel-quel'].replace(/ · original TF Buddy$/, '');
  for (const v of ['A', 'B']) {
    await p.evaluate(t => { document.querySelector('#db-doc .doc-t span').textContent = t; }, fichier + MOTS[v]);
    await photo(p, 'apres-' + v);
  }
  erreurs.push(...p.err); await p.context().close();
  p = await apercu(b, 'sans'); vu.sans = await p.mention(); await photo(p, 'avant-sans'); erreurs.push(...p.err); await p.context().close();
  p = await apercu(b, 'refait'); vu.refait = await p.mention(); erreurs.push(...p.err); await p.context().close();

  // Les en-têtes de la réponse dans les trois cas : ceux du vrai code aujourd'hui, puis avec l'en-tête proposé.
  const R = {}; for (const [c] of CAS) { R[c] = await piece(c); }
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const bloc = (apres) => CAS.map(([c, nom]) => {
    const x = R[c].entetes['x-document'] || (apres && c === 'tel-quel' ? 'tel-quel' : null);
    const neuf = apres && c === 'tel-quel';
    const mention = neuf ? 'A : « ' + MOTS.A.slice(3) + ' »\n                         B : « ' + MOTS.B.slice(3) + ' »' : (vu[c].includes(' · ') ? '« ' + vu[c].split(' · ')[1] + ' »' : 'rien après le nom du fichier');
    return `<b>${esc(nom)}</b>\n  ${R[c].status}  Content-Type: ${esc(R[c].entetes['content-type'])}\n       Content-Disposition: ${esc(R[c].entetes['content-disposition'])}\n       `
      + (x ? `<span class="${neuf ? 'ok' : ''}">X-Document: ${x}</span>` : '<span class="g">(pas d’en-tête X-Document)</span>')
      + `\n       <span class="${neuf ? 'ok' : 'g'}">l’aperçu écrit : ${esc(mention)}</span>`;
  }).join('\n\n');
  const req = '<span class="g">GET /api/cockpit/dashboard/rapports/document?shop=3&amp;type=mois-pdf&amp;mois=2026-11   (le compte du magasin)</span>\n\n';
  await texte(b, 'entetes-avant', 'La réponse du cockpit aujourd’hui : deux cas sur trois se ressemblent', req + bloc(false), 980);
  await texte(b, 'entetes-apres', 'Proposé : le serveur dit « tel-quel » quand il a laissé des pages de transfert', req + bloc(true), 980);

  await planche(b, {
    titre: '10 · Rapports › Mois › Rapport du mois (PDF) : dire que les pages de transfert sont restées celles de TF Buddy',
    question: 'Le cockpit refait au gabarit les pages « Document de transfert » du PDF de TF Buddy. Si elles ne se relisent pas au centime (garde-fou), le PDF part tel quel : l’aperçu écrit alors « original TF Buddy », comme pour un mois sans page de transfert. Rapport fictif de novembre 2026.',
    largeur: 980,
    lignes: [
      [{ t: 'Aujourd’hui · pages laissées telles quelles', s: 'la mention est celle de tout original', f: 'avant.png' },
        { t: 'Proposé A · les mots de la décision', s: '« pages de TF Buddy telles quelles » à la place de « original TF Buddy »', f: 'apres-A.png' }],
      [{ t: 'Aujourd’hui · un mois sans page de transfert', s: 'la même mention : rien ne distingue les deux cas (inchangé après)', f: 'avant-sans.png' },
        { t: 'Proposé B · la mention d’aujourd’hui, complétée (recommandé)', s: '« original TF Buddy » reste vrai ; la suite nomme les pages par le titre qu’elles portent dans le PDF', f: 'apres-B.png' }],
      [{ t: 'Les en-têtes de la réponse · aujourd’hui', s: 'relevés sur le vrai code (dmOriginal, rtrRefaire), trois PDF fictifs', f: 'entetes-avant.png' },
        { t: 'Les en-têtes de la réponse · proposé', s: 'un seul en-tête de plus, dans un seul cas', f: 'entetes-apres.png' }],
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
