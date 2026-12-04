/* Point 18 des décisions de l'audit fonctionnel du 04/12/2026 (part 6, D7) : le maximum d'une réclamation produit n'est
 * pas affiché. Commandes fournisseurs › Reçues › la livraison 486 › Lait entier › « réclamer » : le formulaire, prérempli.
 * Lait entier (FICTIF, banc) : 3 colis de 12 l commandés, 2 livrés ; le serveur plafonne déjà à 24 l (rcLigneLivree).
 * Avant : 30 l saisis, rien n'est dit avant l'envoi. Après : « au plus 24 l » sous « Combien », en gris (apres), en bordeaux
 * au-delà (apres-depasse) ; l'écran réel retouché dans la page (rien n'est codé, rien n'est écrit). Avec `CODE=1`, le
 * script fait `code.png` et `code-depasse.png` : l'écran tel qu'il est codé, au même cadrage.
 * Servir le banc (depuis la racine du dépôt), puis lancer :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8764 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8764 node panel/docs/maquettes/decisions-audit/18-reclamation-maximum/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8764', CODE = !!process.env.CODE;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 262, y: 186, width: 536, height: 660 };

/** Les captures côte à côte, un titre court au-dessus de chaque colonne. */
async function planche(ctx, nom, titre, pied, imgs) {
  const q = await ctx.newPage();
  const L = CADRE.width, W = imgs.length * L + (imgs.length + 1) * 24;
  await q.setViewportSize({ width: W, height: 900 });
  const col = imgs.map(([f, t]) => `<figure style="margin:0;width:${L}px"><figcaption style="font:600 19px system-ui;margin:0 0 10px;color:#2b2b2b">${t}</figcaption><img src="data:image/png;base64,${fs.readFileSync(path.join(OUT, f)).toString('base64')}" style="width:${L}px;border:1px solid #d8d2c8;border-radius:8px"></figure>`).join('');
  await q.setContent(`<body style="margin:0;background:#f7f3ee"><div style="padding:18px 24px 6px;font:600 22px system-ui;color:#8c1d2c">${titre}</div>${pied ? `<div style="padding:0 24px 14px;font:15px/1.5 system-ui;color:#555;max-width:${W - 48}px">${pied}</div>` : ''}<div style="display:flex;gap:24px;padding:0 24px 24px">${col}</div></body>`);
  await q.waitForFunction(() => [...document.images].every(i => i.complete && i.naturalWidth > 0));
  await q.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await q.close();
}

(async () => {
  await fetch(BASE + '/banc/achats-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE' });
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
  const photo = async nom => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.ach-module .ach', { timeout: 90000 }); await p.waitForFunction(() => !document.querySelector('.ach-module .ach-fil') && !/Lecture /.test((document.querySelector('.ach-module .ach-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  const qte = async v => { await p.fill('#rc-qte', String(v)); await p.dispatchEvent('#rc-qte', 'input'); await p.waitForTimeout(400); };

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=cmdfour', { waitUntil: 'domcontentloaded' });
  await lu(); await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('.ach-module [data-act="onglet"][data-v="recues"]'); await lu();
  await p.click('.ach-module [data-act="detail"][data-id="486"]'); await p.waitForSelector('.ach-module tr.ach-det table');
  await p.click('.ach-module [data-act="reclamer"][data-v="486"][data-id="213"]'); await p.waitForSelector('.rc-form #rc-liv', { timeout: 60000 }); await p.waitForTimeout(2500);
  await p.click('[data-rcmotif="broken_packaging"]').catch(() => null); await p.waitForTimeout(300);

  if (CODE) {
    await p.waitForSelector('#rc-max', { timeout: 30000 }); await p.waitForFunction(() => /au plus/.test(document.getElementById('rc-max').textContent), null, { timeout: 30000 });
    await qte(1); await photo('code');
    await qte(30); await photo('code-depasse');
    console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page'); await b.close(); return;
  }
  await qte(30); await photo('avant');
  const maxi = (v, rouge) => p.evaluate(([v, rouge]) => {
    const i = document.getElementById('rc-qte'); i.value = v;
    document.getElementById('rc-valeur').innerHTML = v + ' × 1,05 € = <b>' + Math.round(v * 1.05) + ' €</b>';
    let el = document.getElementById('mq-max'); if (!el) { el = document.createElement('div'); el.id = 'mq-max'; document.querySelector('.rc-ql').after(el); }
    el.style.cssText = 'margin-top:6px;font-size:12px;line-height:1.45;color:' + (rouge ? 'var(--stop)' : 'var(--color-text-muted)');
    el.textContent = rouge ? 'Au plus 24 l : la quantité livrée (2 colis de 12 l).' : 'au plus 24 l, le livré (2 colis de 12 l)';
  }, [v, rouge]);
  await maxi(1, false); await photo('apres');
  await maxi(30, true); await photo('apres-depasse');
  await p.close();

  await planche(ctx, 'planche', '18 · Réclamation produit : dire le maximum avant l’envoi',
    'Panel TF Buddy (<code>views/order/complaint/from_order.twig:64</code>) : « (max. X l) » à côté de la quantité, <code>max=</code> sur le champ et un contrôle à l’envoi. '
    + 'Dashboard : le serveur refuse déjà au-delà du livré (<code>rcLigneLivree</code>, <code>reclamations_magasin.php:497</code> ; « au plus 24 : la quantité livrée »), '
    + 'mais seulement après l’envoi, photos comprises. Lait entier, livraison 486 (fictive) : 3 colis de 12 l commandés, 2 livrés.',
    [['avant.png', 'Aujourd’hui : 30 l saisis, rien n’est dit'], ['apres.png', 'Proposé : « au plus 24 l » sous Combien'], ['apres-depasse.png', '… en bordeaux au-delà']]);
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
