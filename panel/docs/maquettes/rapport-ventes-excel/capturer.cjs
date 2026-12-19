/* Rapports › Ventes et marge : avant / après (18/12/2026). Le vrai dashboard (site assemblé servi en local) et le banc
 * (TF Buddy simulé : rapports_sim.php, montants FICTIFS) ; toute autre lecture rend une réponse vide, rien n'est écrit.
 * L'« après » est posé sur la page d'aujourd'hui (la maquette : ce que le code ajoutera), sans rien changer au code.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rapport-ventes-excel/capturer.cjs avant|apres|secteurs|produits|jour */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BANC = 'http://127.0.0.1:8099/api/cockpit', QUOI = process.argv[2] || 'avant';

// Les secteurs de la maquette (le banc n'en a pas) : un par groupe, comme TF Buddy ; les boissons sans secteur.
const SECTEURS = [
  ['Boulangerie & Pâtisserie', [['Pains de tradition', 3], ['Pains spéciaux', 2], ['Pur beurre', 3], ['Garnies', 2], ['Tartes', 2], ['Individuelles', 3], ['Bûches et entremets', 2], ['Spéculoos et massepain', 2], ['Cougnous', 1]]],
  ['Epicerie', [['Confiseries', 2], ['Emballages', 1]]],
  ['Traiteur', [['Sandwichs', 3], ['Salades et soupes', 2]]],
  ['Sans secteur', [['Cafés', 3], ['Thés', 1], ['Softs', 2]]],
];
const PRODUITS = [['Pur beurre', ['Croissant', 'Pain au chocolat', 'Pain aux raisins']]];

const CSS = `
.mq-f { display: grid; gap: 12px; padding: 14px 16px; border: 1px solid var(--line); border-radius: 10px; background: var(--card, #fff); margin: 10px 0 14px; }
.mq-l { display: flex; align-items: center; flex-wrap: wrap; gap: 10px 14px; }
.mq-lab { font-size: 12px; color: var(--muted); min-width: 64px; }
.mq-dd-w { position: relative; }
.mq-dd { display: inline-flex; align-items: center; justify-content: space-between; gap: 10px; min-width: 220px; padding: 7px 10px; border: 1px solid var(--line); border-radius: 8px; background: #fff; font: inherit; font-size: 13px; color: var(--ink); cursor: pointer; }
.mq-dd .v { color: var(--muted); } .mq-dd .v.on { color: var(--accent); } .mq-dd .fl { color: var(--faint); font-size: 11px; }
.mq-dd.ouvert { border-color: var(--accent); }
.mq-pop { position: absolute; top: calc(100% + 4px); left: 0; width: 320px; background: #fff; border: 1px solid var(--line); border-radius: 8px; padding: 8px; z-index: 30; display: grid; gap: 6px; }
.mq-pop input[type=search] { width: 100%; box-sizing: border-box; padding: 6px 8px; border: 1px solid var(--line); border-radius: 6px; font: inherit; font-size: 13px; }
.mq-pop .mq-tout { font-size: 12px; color: var(--muted); display: flex; gap: 12px; padding: 0 2px; }
.mq-pop .mq-tout .linklike { font-size: 12px; }
.mq-pop ul { list-style: none; margin: 0; padding: 0; max-height: 290px; overflow: hidden; }
.mq-pop li { display: flex; align-items: center; gap: 8px; padding: 4px 4px; font-size: 13px; border-radius: 6px; }
.mq-pop li.h { font-size: 11px; letter-spacing: .07em; text-transform: uppercase; color: var(--muted); padding-top: 8px; }
.mq-pop li .n { margin-left: auto; color: var(--faint); font-size: 12px; font-variant-numeric: tabular-nums; }
.mq-pop li.off { color: var(--faint); }
.mq-pop mark { background: none; color: var(--accent); font-weight: 600; }
.mq-pop .mq-pied { border-top: 1px solid var(--line); padding-top: 6px; font-size: 12px; color: var(--muted); }
.mq-cb input, .mq-pop input[type=checkbox] { accent-color: var(--accent); }
.mq-cb { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--ink); cursor: pointer; }
.mq-cb .sub { color: var(--faint); font-size: 12px; }
.mq-sep { flex: 1; }
.mq-eff { font-size: 12px; }
`;

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search;
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (!/^\/dashboard\/rapports/.test(pa)) { return r.fulfill({ status: 200, json: /^\/acces\/moi/.test(pa) ? { mode: 'ouvert', connecte: true, role: 'siege', nom: 'Banc', shops: null, source: 'ouvert', cockpit: '/', fermeture: false, siege: true, compte: null } : {} }); }
    const res = await fetch(BANC + pa, { signal: AbortSignal.timeout(30000) });
    return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
  });
  const p = await ctx.newPage();
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=rapports&rp=marge', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.rpt-module table.rpt-marge', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' + CSS });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);

  if (QUOI !== 'avant') {
    await p.evaluate(([QUOI, SECTEURS, PRODUITS]) => {
      const esc = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
      const f = document.querySelector('.rpt-module .rpt-fichiers');
      const periode = f.querySelector('.cai-aide').textContent;
      const cb = (on, lib, sub) => `<label class="mq-cb"><input type="checkbox"${on ? ' checked' : ''}> ${lib}${sub ? ` <span class="sub">${sub}</span>` : ''}</label>`;
      const secChoisi = QUOI === 'produits' || QUOI === 'secteurs' ? 'Boulangerie & Pâtisserie' : null;
      const dd = (lib, v, on, pop) => `<span class="mq-dd-w"><button type="button" class="mq-dd${pop ? ' ouvert' : ''}"><span>${lib} <span class="v${on ? ' on' : ''}">${esc(v)}</span></span><span class="fl">▾</span></button>${pop || ''}</span>`;
      let popS = '', popP = '';
      if (QUOI === 'secteurs') {
        popS = `<div class="mq-pop"><input type="search" placeholder="Chercher un secteur…"><div class="mq-tout"><button class="linklike">Tout cocher</button><button class="linklike">Tout décocher</button></div><ul>`
          + SECTEURS.map(([s, C], i) => `<li><input type="checkbox"${i === 0 ? ' checked' : ''}> ${esc(s)}<span class="n">${C.reduce((a, c) => a + c[1], 0)} produits</span></li>`).join('')
          + `</ul><div class="mq-pied">« Sans secteur » : les produits auxquels TF Buddy n’a pas donné de secteur.</div></div>`;
      }
      if (QUOI === 'produits') {
        popP = `<div class="mq-pop"><input type="search" value="pain"><div class="mq-tout"><button class="linklike">Cocher les 5 trouvés</button><button class="linklike">Tout décocher</button></div><ul>`
          + '<li class="h">Pains de tradition</li><li><input type="checkbox" checked> <span><mark>Pain</mark> gris</span><span class="n"></span></li><li><input type="checkbox" checked> <span><mark>Pain</mark> aux céréales</span></li>'
          + '<li class="h">Pains spéciaux</li><li><input type="checkbox"> <span><mark>Pain</mark> au levain</span></li>'
          + '<li class="h">Pur beurre</li><li><input type="checkbox"> <span><mark>Pain</mark> au chocolat</span></li><li><input type="checkbox"> <span><mark>Pain</mark> aux raisins</span></li>'
          + `</ul><div class="mq-pied">Seuls les produits du secteur et des catégories choisis. 2 cochés.</div></div>`;
      }
      const sec = secChoisi ? secChoisi : 'tous';
      const cat = QUOI === 'produits' ? 'Pains de tradition, Pains spéciaux, Pur beurre' : 'toutes';
      const pro = QUOI === 'produits' ? '2 produits' : 'tous';
      const jour = QUOI === 'jour';
      const btn = (l, prim) => `<button type="button" class="btn ${prim ? 'btn--primary' : 'btn--ghost'} btn--sm">${l}</button>`;
      const div = document.createElement('div');
      div.className = 'mq-f';
      div.innerHTML = `<div class="mq-l"><span class="mq-lab">Choisir</span>${dd('Secteurs', sec, !!secChoisi, popS)}${dd('Catégories', cat, QUOI === 'produits')}${dd('Produits', pro, QUOI === 'produits', popP)}
          ${QUOI === 'produits' ? '<button type="button" class="linklike mq-eff">Tout effacer</button>' : ''}</div>
        <div class="mq-l"><span class="mq-lab">Période</span><span class="cai-aide">${esc(periode)}</span></div>
        <div class="mq-l"><span class="mq-lab">Le fichier</span>${cb(jour, 'Jour par jour', jour ? 'chaque jour l’un sous l’autre' : '')}${cb(true, 'Prix et marge', 'CA HT, coût, marge')}
          <span class="mq-sep"></span>${btn('PDF')}${btn('A4 en grand')}${btn('CSV')}${btn('Excel', true)}</div>`;
      f.replaceWith(div);
      if (QUOI === 'secteurs' || QUOI === 'produits') { document.querySelectorAll('.rpt-module .rpt-kpis, .rpt-module table.rpt-marge').forEach(x => { x.style.opacity = '.3'; }); }
      const note = document.querySelector('.rpt-module .rpt-note');
      if (note) { note.textContent = 'Les choix valent pour l’écran et les trois fichiers. « Jour par jour » et « Prix et marge » : l’A4 en grand, le CSV et l’Excel ; le PDF reste la somme de la période. Hors TVA.'; }
    }, [QUOI, SECTEURS, PRODUITS]);
    await p.waitForTimeout(250);
  }
  const zone = await p.$('.rpt-module');
  const nom = QUOI + '.png';
  if (QUOI === 'secteurs' || QUOI === 'produits') {
    const bb = await zone.boundingBox();
    await p.screenshot({ path: path.join(OUT, nom), clip: { x: bb.x, y: bb.y, width: bb.width, height: 520 } });
  } else {
    await zone.screenshot({ path: path.join(OUT, nom) });
  }
  console.log('✓', nom);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
