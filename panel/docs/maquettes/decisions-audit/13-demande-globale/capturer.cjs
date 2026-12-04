/* Point 13 des décisions de l'audit fonctionnel du 04/12/2026 (part 6, D11) : la demande d'achat globale du panel.
 * Avant : Nouvelle commande, par fournisseur, telle qu'elle est au banc. Après : deux maquettes, l'écran réel retouché
 * dans la page (rien n'est codé, rien n'est écrit) ; données FICTIVES.
 *   A — une demande globale (tous les fournisseurs), avec les colonnes du panel (material-requisitions/list) ;
 *   B — Nouvelle commande gardée par fournisseur, « dont N commandes clients » sous le besoin (order_by_client).
 * Servir le banc (depuis la racine du dépôt), puis lancer :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8764 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8764 node panel/docs/maquettes/decisions-audit/13-demande-globale/capturer.cjs
 * Avec `CODE=1`, seulement `code.png` : l'option B telle qu'elle est codée (le banc rend `order_by_client` pour le beurre et
 * les œufs depuis le 04/12/2026), au même cadrage. Sans `CODE`, `avant.png` montre l'écran codé lui aussi. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8764', CODE = !!process.env.CODE;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';

/** Les captures côte à côte, un titre court au-dessus de chaque colonne. */
async function planche(ctx, nom, titre, pied, imgs) {
  const q = await ctx.newPage();
  const L = 980, W = imgs.length * L + (imgs.length + 1) * 24;
  await q.setViewportSize({ width: W, height: 900 });
  const col = imgs.map(([f, t]) => `<figure style="margin:0;width:${L}px"><figcaption style="font:600 20px system-ui;margin:0 0 10px;color:#2b2b2b">${t}</figcaption><img src="data:image/png;base64,${fs.readFileSync(path.join(OUT, f)).toString('base64')}" style="width:${L}px;border:1px solid #d8d2c8;border-radius:8px"></figure>`).join('');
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
  const photo = async nom => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.ach-module .ach', { timeout: 90000 }); await p.waitForFunction(() => !document.querySelector('.ach-module .ach-fil') && !/Lecture /.test((document.querySelector('.ach-module .ach-vide') || {}).innerText || ''), null, { timeout: 60000 }); await p.waitForTimeout(800); };

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=cmdfour', { waitUntil: 'domcontentloaded' });
  await lu(); await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('.ach-module [data-act="onglet"][data-v="nouvelle"]'); await lu();
  await p.waitForSelector('.ach-module [data-act="nv-commander"]', { timeout: 60000 });
  if (CODE) { await photo('code'); console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page'); await b.close(); return; }
  await photo('avant');

  /* B : la même page, « dont N commandes clients » sous le besoin, en gris (order_by_client de stock-minimum-items). */
  await p.evaluate(() => {
    const clients = { 'Beurre AOP 82 %': '3', 'Œufs frais calibre M': '60', 'Crème 35 %': '1,20' };
    document.querySelectorAll('.ach-module table tbody tr').forEach(tr => {
      const nom = (tr.querySelector('td') || {}).firstChild; const n = nom && nom.textContent ? nom.textContent.trim() : '';
      if (clients[n]) { const td = tr.children[3]; td.innerHTML += `<span class="sub" style="display:block;font-size:11px;color:var(--muted)">dont ${clients[n]} commandes clients</span>`; }
    });
    const r = document.querySelector('.ach-module .ach-res');
    if (r) { r.innerHTML = r.innerHTML.replace('la consommation prévue et le minimum', 'la consommation prévue, les commandes clients et le minimum'); }
  });
  await photo('apres-B');

  /* A : Demandes d'achat › « Nouvelle demande, tous fournisseurs », les colonnes du panel (requisiton/new.view.php). */
  await p.click('.ach-module [data-act="onglet"][data-v="demandes"]'); await lu();
  await p.evaluate(() => {
    const ach = document.querySelector('.ach-module .ach'), tete = ach.querySelector('.ach-tete');
    const L = [
      ['Produits laitiers', [['Beurre AOP 82 %', 'SLFood', 'kg', 21, 12.4, 3, 6, 0, 30.4, 8.9], ['Crème 35 %', 'SLFood', 'l', 8.4, 6.6, 1.2, 0, 2, 14.2, 4.2], ['Lait entier', 'SLFood', 'l', 28, 19, 0, 9, 0, 38, 1.05]]],
      ['Farines', [['Farine T65', 'Moulins de Wallonie', 'kg', 50, 74, 0, 40, 25, 59, 0.62], ['Farine de seigle', 'Moulins de Wallonie', 'kg', 10, 6, 0, 12, 0, 4, 0.95]]],
      ['Œufs', [['Œufs frais calibre M', 'SLFood', 'pièce', 630, 330, 60, 240, 0, 780, 0.21]]],
    ];
    const n = (v, d) => v == null ? '—' : Number(v).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d == null ? 2 : d });
    let tot = 0, lignes = 0;
    const corps = L.map(([cat, M]) => `<tr class="ach-gr"><td colspan="9">${cat} <span>${M.length}</span></td></tr>` + M.map(m => {
      const v = m[8] * m[9]; tot += v; lignes++;
      return `<tr><td>${m[0]}<span class="sub">${m[1]}</span></td><td class="num">${n(m[3])} <span class="ach-u">${m[2]}</span></td><td class="num">${n(m[4])}</td><td class="num ach-faible">0</td>
        <td class="num">${m[5] ? n(m[5]) : '<span class="ach-faible">0</span>'}</td><td class="num">${n(m[6])}${m[7] ? ` <span class="ach-faible">(+${n(m[7])})</span>` : ''}</td><td class="num"><b>${n(m[8])}</b></td><td class="num">${n(m[9], 2)} €</td><td class="num">${n(v, 2)} €</td></tr>`;
    }).join('')).join('');
    const barre = `<div class="ach-barre"><label class="field">Pour <input type="number" value="7" class="ach-court"> jours</label>
      <label class="field">dès le <input type="date" value="2026-12-07"></label>
      <label class="field">Type <select class="input ach-sel"><option selected>Demande standard</option><option>Remplir le stock minimum</option></select></label>
      <label class="field">Ventes prévues <input type="number" value="100" class="ach-court"> %</label>
      <span class="ach-aide">tous les fournisseurs du magasin, en une liste</span></div>`;
    ach.innerHTML = tete.outerHTML.replace('Clôturer celles de plus d’un mois', 'Clôturer celles de plus d’un mois') + barre
      + `<p class="ach-res">Ce que TF Buddy calcule pour 7 jours dès le 07/12, à 100 % des ventes, <b>pour tous les fournisseurs</b> : le minimum, la consommation, le supplément (« + prévision », 0 dans les vraies données), les commandes clients, moins le stock et ce qui est déjà en commande. La demande se commande ensuite fournisseur par fournisseur.</p>`
      + `<section class="card table-card ach-carte"><div class="table-scroll"><table><thead><tr><th>Matière</th><th class="num">Minimum</th><th class="num">Utilisé</th><th class="num">+ prévision</th><th class="num">Commandes clients</th><th class="num">En stock (+ en commande)</th><th class="num">À commander</th><th class="num">Prix unitaire HT</th><th class="num">Valeur HT</th></tr></thead><tbody>${corps}
        <tr class="ach-tot"><td colspan="8"><b>Total HT estimé · ${lignes} lignes</b></td><td class="num"><b>${n(tot, 2)} €</b></td></tr></tbody></table></div></section>`
      + `<div class="ach-fin"><span class="ach-sp"></span><button type="button" class="btn btn--ghost">Annuler</button><button type="button" class="btn btn--primary">Enregistrer la demande d’achat</button></div>`;
    ach.querySelectorAll('.page-tabs__tab').forEach(t => t.classList.toggle('is-on', /Demandes/.test(t.textContent)));
    const o = ach.querySelector('.ach-outils'); if (o) { o.innerHTML = '<button type="button" class="btn btn--sm btn--primary">Nouvelle demande · tous les fournisseurs</button>'; }
  });
  await photo('apres-A');
  await p.close();

  await planche(ctx, 'planche', '13 · La demande d’achat globale du panel : la reprendre, ou rester par fournisseur ?',
    'Panel TF Buddy : « Nouvelle commande » passe par fournisseur (<code>new_by_supplier.twig</code>, <code>stock-minimum-items</code>), comme le dashboard ; la demande globale '
    + '(<code>/materials/requisitions/new</code>, <code>material-requisitions/list</code>) existe encore mais n’est plus dans son menu. Vraies données (GET, 7 jours dès le 07/12) : '
    + '<code>markup_qty</code> vaut 0 sur toutes les lignes des magasins 2, 3, 4 ; <code>order_by_client</code> est rempli (magasin 2 : 84 lignes sur 207) et '
    + '<code>stock-minimum-items</code> le rend aussi, déjà compté dans le besoin.',
    [['avant.png', 'Aujourd’hui : Nouvelle commande, par fournisseur'], ['apres-A.png', 'A — une demande globale, colonnes du panel'], ['apres-B.png', 'B — par fournisseur, « dont … commandes clients »']]);
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
