/* Les trois décisions en attente (04/12/2026, Sam : « montre moi les 3 mock ups ») : captures au banc, données FICTIVES.
 * Les variantes sont des maquettes : l'écran réel du banc, retouché dans la page (rien n'est codé, rien n'est écrit).
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8401 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/trois-decisions/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8401';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch(BASE + '/banc/achats-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') || u.startsWith('file:') ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : rien ne s’écrit' } }); }
    return r.continue();
  });
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  const photo = async nom => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  // Le bandeau qui dit ce qu'on regarde (posé sur la capture, pas dans le dashboard).
  const bandeau = (titre, sous) => p.evaluate(([t, s]) => {
    let d = document.getElementById('mq-bandeau'); if (!d) { d = document.createElement('div'); d.id = 'mq-bandeau'; document.body.appendChild(d); }
    d.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:99999;background:#2b2b2b;color:#fff;font:600 15px/1.4 system-ui,sans-serif;padding:10px 22px';
    d.innerHTML = '<span style="color:#f2c4a3">' + t + '</span>' + (s ? ' <span style="font-weight:400;color:#ddd">· ' + s + '</span>' : '');
  }, [titre, sous || '']);
  const lu = async () => { await p.waitForSelector('.ach-module .ach', { timeout: 90000 }); await p.waitForFunction(() => !document.querySelector('.ach-module .ach-fil') && !/Lecture /.test((document.querySelector('.ach-module .ach-vide') || {}).innerText || ''), null, { timeout: 60000 }); };

  /* ── 2. Le plafond d'une réclamation quand rien n'a été livré sur la ligne ─────────────────────────────────────── */
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=cmdfour', { waitUntil: 'domcontentloaded' });
  await lu(); await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('.ach-module [data-act="onglet"][data-v="recues"]'); await lu();
  await p.click('.ach-module [data-act="detail"][data-id="486"]'); await p.waitForSelector('.ach-module tr.ach-det table');
  await p.click('.ach-module [data-act="reclamer"][data-v="486"] >> nth=0'); await p.waitForSelector('.rc-form', { timeout: 60000 }); await p.waitForTimeout(2500);
  await p.click('[data-rcmotif="missing_product"]'); await p.waitForTimeout(300);
  // La ligne de la maquette : Beurre AOP 82 %, 2 colis de 5 kg commandés, rien de livré (fictif).
  const ligne = (qte, note, couleur, bloque) => p.evaluate(([q, n, c, bl]) => {
    const i = document.getElementById('rc-qte'); i.value = q; i.disabled = bl;
    document.querySelectorAll('.rc-qte button').forEach(x => { x.disabled = bl; x.style.opacity = bl ? '.35' : ''; });
    document.getElementById('rc-valeur').innerHTML = bl ? '—' : q + ' × 8,90 € = <b>' + (q * 8.9).toFixed(0) + ' €</b>';
    let el = document.getElementById('mq-note'); if (!el) { el = document.createElement('div'); el.id = 'mq-note'; document.querySelector('.rc-ql').after(el); }
    el.style.cssText = 'margin-top:8px;font-size:14px;line-height:1.45;color:' + c; el.innerHTML = n;
    const liv = document.querySelector('#rc-liv option[value="486"]'); if (liv) { liv.textContent = 'livrée le 27/11 · …6-1188 · Beurre : 0 sur 2 colis'; }
    const env = [...document.querySelectorAll('.rc-form button')].pop();
    if (env && bl) { env.disabled = true; env.textContent = 'Rien à réclamer sur cette ligne'; }
  }, [qte, note, couleur, bloque]);
  await ligne(10, 'Rien n’a été livré sur cette ligne : vous pouvez réclamer <b>jusqu’à 10 kg</b>, le commandé (2 colis de 5 kg).', '#6b6b6b', false);
  await bandeau('2 · A — aujourd’hui au dashboard : plafond = la quantité commandée', '« Produit manquant » se réclame en entier');
  await photo('2-A-commande');
  await ligne(0, 'Rien n’a été livré sur cette ligne : <b>au plus 0 kg</b>, le livré, comme le panel TF Buddy. Un produit qui manque en entier ne se réclame pas ici : il se règle à la réception (« écart », Commandes fournisseurs › En cours).', '#8c1d2c', true);
  await bandeau('2 · B — comme le panel TF Buddy : plafond = la quantité livrée', 'une ligne pas livrée ne se réclame pas');
  await photo('2-B-livre');

  /* ── 3. Nouvelle commande : une date libre ou les seuls jours de livraison ────────────────────────────────────── */
  await p.evaluate(() => { const d = document.getElementById('mq-bandeau'); if (d) { d.remove(); } });
  await p.click('#db-rail [data-vue="cmdfour"]').catch(() => null); await lu();
  await p.click('.ach-module [data-act="onglet"][data-v="nouvelle"]'); await lu();
  await p.selectOption('.ach-module select[data-champ="nvF"]', '11'); await lu();
  await p.waitForSelector('.ach-module [data-act="nv-commander"]', { timeout: 60000 });
  // A : la liste ouverte (dessinée : un menu natif ouvert ne se capture pas).
  const liste = (avecAutre) => p.evaluate(av => {
    const s = document.querySelector('.ach-module select[data-champ="nvDate"]'), r = s.getBoundingClientRect();
    let m = document.getElementById('mq-liste'); if (m) { m.remove(); }
    m = document.createElement('div'); m.id = 'mq-liste';
    m.style.cssText = `position:fixed;left:${r.left}px;top:${r.bottom + 4}px;min-width:${Math.max(r.width, 230)}px;z-index:9999;background:#fff;border:1px solid #d8d2c8;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.14);padding:6px 0;font-size:15px`;
    const o = [...s.options].map((x, i) => `<div style="padding:7px 16px;${i === 0 ? 'background:#f6efe9;font-weight:600' : ''}">${x.textContent}</div>`).join('');
    m.innerHTML = o + (av ? '<div style="border-top:1px solid #eee;margin-top:4px;padding:8px 16px;color:#8c1d2c">Autre date…</div>' : '');
    document.body.appendChild(m);
  }, avecAutre);
  await liste(false);
  await bandeau('3 · A — aujourd’hui (comme le panel TF Buddy) : seulement les jours de livraison du fournisseur', 'SLFood livre mar. · jeu.');
  await photo('3-A-jours-de-livraison');
  await liste(true);
  await bandeau('3 · B — avec une date libre : « Autre date… » au bout de la liste');
  await photo('3-B-liste');
  await p.evaluate(() => {
    document.getElementById('mq-liste').remove();
    const s = document.querySelector('.ach-module select[data-champ="nvDate"]');
    const o = document.createElement('option'); o.textContent = 'Autre date…'; o.selected = true; s.appendChild(o);
    const lab = s.closest('label'); const d = document.createElement('input'); d.type = 'date'; d.value = '2026-12-10'; d.className = s.className; d.style.marginLeft = '8px'; d.style.width = '170px'; lab.appendChild(d);
    const info = [...document.querySelectorAll('.ach-module *')].find(x => /^SLFood livre/.test(x.textContent.trim()) && x.children.length === 0);
    if (info) { const n = document.createElement('div'); n.style.cssText = 'color:#a0671a;margin-top:6px'; n.innerHTML = 'Mer. 10/12 n’est pas un jour de livraison de SLFood (mar. · jeu.) : la commande part à cette date, <b>le fournisseur peut la refuser ou la livrer le jeudi</b>.'; info.after(n); }
  });
  await bandeau('3 · B — une date libre choisie', 'dite en ocre quand ce n’est pas un jour de livraison ; à vérifier au banc : TF Buddy l’accepte-t-il ?');
  await photo('3-B-date-libre');
  await p.close();

  /* ── 1. Le téléphone : avant · A · B côte à côte (les captures de docs/maquettes/telephone-pwa) ───────────────── */
  const tel = path.join(OUT, '..', 'telephone-pwa');
  const planche = async (nom, titre, imgs) => {
    const q = await ctx.newPage();
    await q.setViewportSize({ width: 1440, height: 1000 });
    const col = imgs.map(([f, t]) => `<figure style="margin:0;flex:1;min-width:0;text-align:center"><figcaption style="font:600 17px system-ui;margin:0 0 10px;color:#2b2b2b">${t}</figcaption><img src="data:image/png;base64,${require('fs').readFileSync(path.join(tel, f)).toString('base64')}" style="max-width:100%;max-height:860px;border:1px solid #ddd;border-radius:18px"></figure>`).join('');
    await q.setContent(`<body style="margin:0;background:#f7f3ee;font-family:system-ui"><div style="padding:14px 24px;font:600 18px system-ui;color:#8c1d2c">${titre}</div><div style="display:flex;gap:18px;padding:0 24px">${col}</div></body>`);
    await q.waitForFunction(() => [...document.images].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 20000 });
    await q.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); await q.close();
  };
  await planche('1-telephone-menu', '1 · Le téléphone — le menu', [['avant-0-menu.png', 'Aujourd’hui : six onglets en bas'], ['apres-A-0-menu.png', 'A — « Plus » : lecture'], ['apres-B-0-menu.png', 'B — « Plus » : comme la PWA']]);
  await planche('1-telephone-produits', '1 · Le téléphone — Produits', [['avant-3-produits.png', 'Aujourd’hui : retombe sur Exploitation'], ['apres-A-1-produits-tarifs.png', 'A — Tarifs, en lecture'], ['apres-B-2-produits-prix.png', 'B — changer un prix (aperçu)']]);

  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
