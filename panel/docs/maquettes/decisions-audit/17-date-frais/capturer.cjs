/* Point 17 des décisions de l'audit fonctionnel du 04/12/2026 (part 7, C4) : la date d'un frais, bornée à décembre de
 * l'année prochaine (frais.php, phMoisMax). Trésorerie › Frais › Les lignes du mois › Modifier, la date mise au 15/01/2028.
 * Avant : le refus tel qu'il est au banc (le POST part au banc local, refusé en 422 avant toute écriture). Après : deux
 * maquettes, le même écran retouché dans la page (rien n'est codé) ; A la borne gardée, la date limite dite ; B la borne
 * levée, comme le panel TF Buddy (la ligne part en janvier 2028). Données FICTIVES du banc. Avec `CODE=1`, le script ne fait
 * que `code.png` : l'écran tel qu'il est codé (option A), au même cadrage.
 * Servir le banc (depuis la racine du dépôt), puis lancer :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8764 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8764 node panel/docs/maquettes/decisions-audit/17-date-frais/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8764', CODE = !!process.env.CODE;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 262, y: 150, width: 1162, height: 292 };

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
  await fetch(BASE + '/banc/frais-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    // Seule la correction d'un frais part, au banc local : refusée par sa date avant toute écriture.
    if (r.request().method() !== 'GET' && pa !== '/exploitation/frais/modifier') { return r.fulfill({ status: 403, json: { error: 'maquette : rien ne s’écrit' } }); }
    return r.continue();
  });
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  const photo = async nom => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom); };
  const haut = () => p.evaluate(() => { const r = document.querySelector('.frl'); window.scrollBy(0, r.getBoundingClientRect().top - 160); });

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=frais', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.frl [data-frl="modifier"]', { timeout: 90000 }); await p.waitForTimeout(1500);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('.frl [data-frl="modifier"] >> nth=0'); await p.waitForTimeout(400);
  await p.fill('.frl [data-frlf="date"]', '2028-01-15');
  await p.click('.frl [data-frl="enregistrer"]');
  await p.waitForSelector('.frl .frl-msg', { timeout: 60000 }); await p.waitForTimeout(500);
  await haut();
  if (CODE) { await photo('code'); await b.close(); return; }
  await photo('avant');

  /* A : la borne gardée ; le refus dit la date limite. */
  await p.evaluate(() => { document.querySelector('.frl .frl-msg').textContent = 'La date : au plus tard le 31/12/2027. Un frais se saisit jusqu’à décembre de l’année prochaine.'; });
  await photo('apres-A');

  /* B : la borne levée, comme le panel ; la ligne passe en janvier 2028 et sort de décembre. */
  await p.evaluate(() => {
    const m = document.querySelector('.frl .frl-msg'); m.className = 'frl-msg ok'; m.textContent = 'Frais modifié dans TF Buddy ; il passe en janvier 2028.';
    const ed = document.querySelector('.frl .frl-ed'); if (ed) { ed.remove(); }
    document.body.style.paddingBottom = '600px'; // garder le cadrage : la page raccourcit d'une ligne
    const tot = document.querySelector('.frl tr.tot td.n'); if (tot) { tot.textContent = '350,00 €'; }
    const mini = document.querySelector('.frl .db-mini'); if (mini) { mini.textContent = mini.textContent.replace(/\d+ lignes?/, '1 ligne'); }
    const aide = document.querySelector('.frl .frl-aide'); if (aide) { aide.textContent = aide.textContent.replace(/des \d+ de/, 'de la ligne de'); }
  });
  await haut();
  await photo('apres-B');
  await p.close();

  await planche(ctx, 'planche', '17 · La date d’un frais, bornée à décembre de l’année prochaine',
    'Panel TF Buddy (<code>views/shop/costs.twig</code>) : la date d’un frais est un <code>&lt;input type="date"&gt;</code> sans borne ; TF Buddy n’en met pas non plus. '
    + 'Dashboard : la date va du 01/01/2020 au 31/12 de l’année prochaine (<code>frais.php:38</code>, <code>phMoisMax</code>) ; les mois se lisent dans les mêmes bornes '
    + '(<code>phMoisDemande</code>) et « Ajouter un frais » ne propose que l’année en cours et la suivante. Exemple : 15/01/2028 au lieu de 15/01/2027.',
    [['avant.png', 'Aujourd’hui : refusé, « jusqu’à décembre de l’année prochaine »'], ['apres-A.png', 'A : la borne gardée, la date limite dite'], ['apres-B.png', 'B : la borne levée, comme le panel']]);
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
