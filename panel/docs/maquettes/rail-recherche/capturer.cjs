/* Recherche dans le rail (04/12/2026, Sam : « rajouter une search box », sur une capture du rail). Captures au banc, TF
 * Buddy simulé, données FICTIVES ; rien ne s'écrit. AVANT : le rail réel. APRÈS : le rail réel, la recherche posée dans
 * le DOM par ce script (le code du dashboard n'est pas touché) : vide, puis « per » tapé.
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8771 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rail-recherche/capturer.cjs        (depuis la racine du dépôt)
 * Images : avant.png, apres.png, apres-saisie.png, apres-rien.png, planche.png.
 * Le code (04/12/2026, « ok code le et met en ligne ») : `node …/capturer.cjs code` tape dans la vraie case, vérifie
 * les gestes (Entrée, flèches, Échap, la recherche TF Buddy) et fait code.png, code-saisie.png, code-rien.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8771';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3 }) + '.banc-magasin';
const CADRE = { x: 0, y: 0, width: 246, height: 780 };

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(r.request().url()) || /^(data|blob):/.test(r.request().url()) ? r.continue() : r.abort());
  await ctx.route('**/api/cockpit/acces/moi', r => r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }));
  const p = await ctx.newPage();
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=ops', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.sidebar__groups', { timeout: 60000 }); await p.waitForTimeout(6000);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  return p;
}

/** La recherche, posée au-dessus de « Boîte mail » ; `q` tapé : la liste des pages et onglets qui commencent par q. */
async function poser(p, q) {
  // Les icônes des pages trouvées : prises sur leurs vraies entrées (groupes ouverts le temps de les lire).
  const ico = await p.evaluate(async () => {
    const out = {};
    for (const lib of ['Les chiffres', 'Vendre']) {
      const btn = [...document.querySelectorAll('.db-rg')].find(x => x.innerText.trim().startsWith(lib.toUpperCase()) || x.innerText.trim().startsWith(lib));
      if (btn && btn.getAttribute('aria-expanded') !== 'true') { btn.click(); await new Promise(r => setTimeout(r, 250)); }
    }
    for (const v of ['produits', 'rapports']) { const e = document.querySelector(`.sidebar__item[data-vue="${v}"] svg`); out[v] = e ? e.outerHTML : ''; }
    // Les groupes ouverts pour lire les icônes reprennent leur état d'origine (seule La journée ouverte).
    document.querySelectorAll('.db-rg').forEach(x => { if (!/journ/i.test(x.innerText) && x.getAttribute('aria-expanded') === 'true') { x.click(); } });
    return out;
  });
  await p.waitForTimeout(500);
  await p.evaluate(([q, ico]) => {
    const css = document.createElement('style');
    css.textContent = `
      .rr{margin:6px 12px 4px;position:relative}
      .rr input{width:100%;box-sizing:border-box;height:34px;border:1px solid #e3ddd5;border-radius:10px;background:#fff;
        padding:0 10px 0 32px;font:13px Gotham,system-ui,sans-serif;color:#2b2b2b;outline:none}
      .rr input:focus{border-color:#c9a99c}
      .rr input::placeholder{color:#a29a90}
      .rr input::-webkit-search-cancel-button{filter:grayscale(1) opacity(.6)}
      .rr svg.l{position:absolute;left:10px;top:9px;width:15px;height:15px;stroke:#8a8178;fill:none;stroke-width:1.8}
      .rr-res{margin:2px 0 0}
      .rr-res .sidebar__item{display:flex;align-items:center}
      .rr-res .sidebar__item small{margin-left:auto;color:#9a9188;font-size:11.5px;font-weight:400}
      .rr-res .sidebar__item.rr-1{background:#f6efe9}
      .rr-res .sidebar__item b{font-weight:600;color:#2b2b2b}
      .rr-tfb{color:#6d655d}
      .rr-tfb .sidebar__item-label{white-space:normal;line-height:1.3}
      .rr-vide{margin:8px 22px 4px;color:#9a9188;font-size:12.5px}`;
    document.head.appendChild(css);
    const groupes = document.querySelector('.sidebar__groups');
    const loupe = '<svg class="l" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-5.2-5.2"/></svg>';
    const champ = document.createElement('div');
    champ.className = 'rr';
    champ.innerHTML = loupe + `<input type="search" placeholder="Aller à une page…" value="${q}" aria-label="Chercher une page du dashboard">`;
    groupes.parentNode.insertBefore(champ, groupes);
    if (!q) { if (document.activeElement) { document.activeElement.blur(); } return; }
    setTimeout(() => {
      const g = document.querySelector('.sidebar__groups');
      const L = [['produits', 'Pertes', 'Produits'], ['produits', 'Périodes', 'Produits'], ['rapports', 'Période', 'Rapports']];
      const trouve = q === 'per';
      const fort = s => '<b>' + s.slice(0, q.length) + '</b>' + s.slice(q.length);
      // La loupe au gabarit des icônes du rail (celle de Produits, ses traits remplacés).
      const pl = ico.produits.replace(/(<svg[^>]*>)[\s\S]*<\/svg>/, '$1<circle cx="11" cy="11" r="7"></circle><path d="M21 21l-5.2-5.2"></path></svg>');
      g.innerHTML = '<div class="rr-res">'
        + (trouve ? L.map((x, i) => `<button type="button" class="sidebar__item${i === 0 ? ' rr-1' : ''}">${ico[x[0]]}<span class="sidebar__item-label">${fort(x[1])}</span><small>${x[2]}</small></button>`).join('')
          : `<div class="rr-vide">Aucune page « ${q} ».</div>`)
        + `<button type="button" class="sidebar__item rr-tfb">${pl}<span class="sidebar__item-label">Chercher « ${q} » dans TF Buddy<br><small style="margin:0;color:#9a9188;font-size:11.5px">clients, tickets, offres</small></span></button>`
        + '</div>';
    }, 0);
  }, [q, ico]);
  await p.waitForTimeout(400);
  if (q) { await p.focus('.rr input'); await p.evaluate(() => { const i = document.querySelector('.rr input'); i.setSelectionRange(i.value.length, i.value.length); }); }
}

async function planche(b, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const C = [['avant.png', 'Avant', 'le rail tel qu’il est'], ['apres.png', 'Après · au repos', 'une case au-dessus de Boîte mail'],
    ['apres-saisie.png', 'Après · « per » tapé', 'les pages et onglets qui commencent par « per » ; Entrée ouvre le premier'],
    ['apres-rien.png', 'Après · rien trouvé', 'la même case cherche aussi dans TF Buddy (la recherche du haut)']];
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    .r{display:flex;gap:26px} .c{flex:0 0 246px} .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13px;margin:0 0 8px;min-height:38px}
    img{display:block;width:246px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>Rail : une recherche des pages</h1><p class="q">Taper quelques lettres pour aller à une page ou à un onglet, même dans un groupe fermé.</p>
    <div class="r">${C.map(c => `<div class="c"><p class="t">${c[1]}</p><p class="s">${c[2]}</p><img src="${img(c[0])}"></div>`).join('')}</div>`;
  const ctx = await b.newContext({ viewport: { width: 1200, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie); await ctx.close();
}

/** Le code : la vraie case, tapée au clavier ; chaque geste vérifié. */
async function code(b) {
  const ok = (c, m) => { if (!c) { throw new Error('KO : ' + m); } console.log('  ok', m); };
  const lignes = p => p.$$eval('#db-rail .db-rq-res .sidebar__item', L => L.map(x => x.innerText.replace(/\s+/g, ' ').trim()));
  const taper = async (p, q) => { await p.fill('#db-rq', ''); await p.type('#db-rq', q, { delay: 30 }); await p.waitForTimeout(150); };
  let p = await page(b);
  ok(await p.$('#db-rq'), 'la case est au-dessus de la Boîte mail');
  await p.evaluate(() => document.activeElement && document.activeElement.blur());
  await p.screenshot({ path: path.join(OUT, 'code.png'), clip: CADRE }); console.log('✓ code.png');
  await taper(p, 'per');
  let L = await lignes(p);
  ok(L.some(x => /^Pertes Produits$/.test(x)) && L.some(x => /^Périodes Produits$/.test(x)) && L.some(x => /^Période Rapports$/.test(x)), 'per : Période, Périodes, Pertes (' + L.join(' | ') + ')');
  ok(/dans TF Buddy/.test(L[L.length - 1]), 'la dernière ligne cherche dans TF Buddy');
  ok(await p.$eval('#db-rq', i => document.activeElement === i && i.value === 'per'), 'la case garde la main pendant la frappe');
  await p.screenshot({ path: path.join(OUT, 'code-saisie.png'), clip: CADRE }); console.log('✓ code-saisie.png');
  await p.keyboard.press('ArrowDown');
  ok(await p.$eval('#db-rail .rq-1', x => x.dataset.rqi === '1'), '↓ choisit la deuxième ligne');
  await p.keyboard.press('Escape');
  ok(await p.$eval('#db-rq', i => i.value === '') && await p.$('#db-rail [data-rg]'), 'Échap efface et rend les groupes');
  await taper(p, 'pert'); await p.keyboard.press('Enter'); await p.waitForTimeout(2500);
  ok(/vue=produits/.test(p.url()) && await p.$eval('#db-rq', i => i.value === ''), 'Entrée sur « pert » ouvre Produits (' + p.url().split('?')[1] + ')');
  ok(await p.evaluate(() => [...document.querySelectorAll('.page-tabs__tab.is-on')].some(x => x.innerText.trim() === 'Pertes')), 'sur l’onglet Pertes');
  await taper(p, 'hors'); await p.keyboard.press('Enter'); await p.waitForTimeout(2500);
  ok(/vue=reclamation/.test(p.url()), 'hors : Réclamations › Hors produit');
  await taper(p, 'boite');
  L = await lignes(p); ok(/^Boîte mail/.test(L[0]), 'boite sans accent : Boîte mail');
  await taper(p, 'commandes four');
  L = await lignes(p); ok(/^Commandes fournisseurs/.test(L[0]), 'deux mots : Commandes fournisseurs');
  await p.context().close();
  p = await page(b);
  await taper(p, 'bûche');
  L = await lignes(p); ok(L.length === 1 && await p.$('#db-rail .db-rq-vide'), 'bûche : aucune page, la ligne TF Buddy seule');
  await p.screenshot({ path: path.join(OUT, 'code-rien.png'), clip: CADRE }); console.log('✓ code-rien.png');
  await p.keyboard.press('Enter'); await p.waitForTimeout(600);
  ok(await p.$eval('#bar-q', i => i.value === 'bûche' && document.activeElement === i), 'Entrée ouvre la recherche du haut avec « bûche »');
  await p.context().close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'] });
  if (process.argv[2] === 'code') { try { await code(b); } finally { await b.close(); } return; }
  for (const [q, f] of [[null, 'avant.png'], ['', 'apres.png'], ['per', 'apres-saisie.png'], ['bûche', 'apres-rien.png']]) {
    const p = await page(b);
    if (q !== null) { await poser(p, q); }
    await p.screenshot({ path: path.join(OUT, f), clip: CADRE }); console.log('✓', f);
    await p.context().close();
  }
  await planche(b, 'planche.png');
  await b.close();
})();
