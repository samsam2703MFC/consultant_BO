/* Point 16 des décisions de l'audit fonctionnel du 04/12/2026 (part 7, C3) : le nom du PDF d'une facture de redevances.
 * Avant : Trésorerie › une facture › PDF, l'aperçu commun (DashDoc) tel qu'il est au banc ; le nom sous le titre est celui
 * que « Télécharger » enregistre (doc.js, nomDe : l'en-tête Content-Disposition de dmOriginal). Après : le même aperçu,
 * le nom retouché dans la page (rien n'est codé) ; A le nom du panel TF Buddy, B notre nom au format des autres pièces.
 * Facture FICTIVE du banc (n° 112, RB-202611-0003). Les captures sont cadrées sur le haut de l'aperçu.
 * Servir le banc (depuis la racine du dépôt), puis lancer :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8764 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8764 node panel/docs/maquettes/decisions-audit/16-nom-pdf-redevances/capturer.cjs
 * Avec `CODE=1`, seulement `code.png` : le nom tel que le code le donne (option B), au même cadrage. Sans `CODE`, après le
 * code du 04/12/2026, `avant.png` montrerait le nouveau nom : il a été fait avant. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8764', CODE = !!process.env.CODE;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 230, y: 24, width: 980, height: 135 };

/** Les captures l'une sous l'autre (elles sont larges et basses), un titre court au-dessus de chacune. */
async function planche(ctx, nom, titre, pied, imgs) {
  const q = await ctx.newPage();
  const L = CADRE.width, W = L + 48;
  await q.setViewportSize({ width: W, height: 900 });
  const col = imgs.map(([f, t]) => `<figure style="margin:0 0 18px;width:${L}px"><figcaption style="font:600 20px system-ui;margin:0 0 10px;color:#2b2b2b">${t}</figcaption><img src="data:image/png;base64,${fs.readFileSync(path.join(OUT, f)).toString('base64')}" style="width:${L}px;border:1px solid #d8d2c8;border-radius:8px"></figure>`).join('');
  await q.setContent(`<body style="margin:0;background:#f7f3ee"><div style="padding:18px 24px 6px;font:600 22px system-ui;color:#8c1d2c">${titre}</div>${pied ? `<div style="padding:0 24px 14px;font:15px/1.5 system-ui;color:#555;max-width:${W - 48}px">${pied}</div>` : ''}<div style="padding:0 24px 8px">${col}</div></body>`);
  await q.waitForFunction(() => [...document.images].every(i => i.complete && i.naturalWidth > 0));
  await q.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await q.close();
}

(async () => {
  await fetch(BASE + '/banc/redevances-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') || u.startsWith('blob:') ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : rien ne s’écrit' } }); }
    return r.continue();
  });
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=redevances', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-act="pdf"][data-id="112"]', { timeout: 90000 }); await p.waitForTimeout(1200);
  await p.click('[data-act="pdf"][data-id="112"] >> nth=0');
  await p.waitForFunction(() => /\.pdf/.test((document.querySelector('#db-doc .doc-t span') || {}).textContent || ''), null, { timeout: 60000 });
  await p.waitForTimeout(800);
  /* Le cadre PDF reste blanc sans lecteur de PDF : on y écrit, sobrement, le fichier que « Télécharger » enregistre. */
  const nommer = async (nom, fichier) => {
    await p.evaluate(f => {
      document.querySelector('#db-doc .doc-t span').textContent = f;
      const bd = document.querySelector('#db-doc .doc-bd'); let l = bd.querySelector('.mq-fichier');
      if (!l) { l = document.createElement('div'); l.className = 'mq-fichier'; l.style.cssText = 'padding:26px 18px;font:14px system-ui;color:#6b6b6b'; bd.prepend(l); }
      l.innerHTML = `« Télécharger » enregistre le fichier <b style="color:#2b2b2b">${f}</b>`;
    }, fichier);
    await p.waitForTimeout(200); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom);
  };
  const lu = await p.evaluate(() => document.querySelector('#db-doc .doc-t span').textContent);
  if (CODE) { await nommer('code', lu); await b.close(); return; }
  await nommer('avant', lu);
  await nommer('apres-A', 'royalty_invoice_112.pdf');
  await nommer('apres-B', 'Redevances_RB-202611-0003.pdf');
  await p.close();

  await planche(ctx, 'planche', '16 · Le nom du PDF des redevances',
    'Panel TF Buddy (<code>RoyaltyController.php:108-119</code>) : le nom que TF Buddy envoie (<code>Content-Disposition</code>), sinon <code>royalty_invoice_{id}.pdf</code>, '
    + 'toujours en téléchargement. La spécification de TF Buddy documente un nom de fichier pour d’autres PDF, <b>pas pour celui-ci</b> (« Invoice PDF. ») : '
    + 'le panel retombe sans doute sur <code>royalty_invoice_112.pdf</code>. Les autres pièces du dashboard : <code>Facture_…</code>, <code>Bon-de-commande_…</code>, <code>Ticket_…</code> (<code>dmFichier</code>).',
    [['avant.png', 'Aujourd’hui : notre nom, redevances-…'], ['apres-A.png', 'A : comme le panel, le nom de TF Buddy, sinon royalty_invoice_{id}'], ['apres-B.png', 'B : notre nom, au format des autres pièces']]);
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
