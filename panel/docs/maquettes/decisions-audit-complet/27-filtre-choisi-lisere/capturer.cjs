/* Décision 27 de l'audit complet du 05/12/2026 (design system) : le filtre choisi (`.filter.is-on`) en liseré partout
 * (bordure bordeaux, fond à peine teinté), plus d'aplat ; avant / après sur une page d'abord ; les filtres des Tâches
 * suivent. L'après est la page d'aujourd'hui, modifiée dans le navigateur par ce script (les règles APRES ci-dessous) ;
 * rien n'est changé dans le produit.
 *
 *   1. La page d'abord : Portail de formation › Formations (`/formation/#/rfformations`, le filtre « Pour le poste »),
 *      sur le site assemblé (le catalogue de formations du dépôt, aucune personne).
 *   2. Tâches (`/dashboard/?vue=taches`, magasin 3) au banc : les checklists du jour sont FICTIVES, servies par ce script ;
 *      l'heure est fixée au 05/12/2026 à 15 h 30 (Bruxelles), pour que les états ne dépendent pas de l'heure de capture.
 *
 *   le site et le banc : $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site> (proxies morts), puis :
 *     SITE=http://127.0.0.1:8780 BANC=http://127.0.0.1:8770 node panel/docs/maquettes/decisions-audit-complet/27-filtre-choisi-lisere/capturer.cjs
 * Images : formations-avant.png, formations-apres.png, taches-avant.png, taches-apres.png, planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, SITE = process.env.SITE || 'http://127.0.0.1:8780', BANC = process.env.BANC || 'http://127.0.0.1:8770';
for (const u of [SITE, BANC]) { if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(u)) { throw new Error('site et banc sur 127.0.0.1'); } }

/** Les règles proposées, injectées dans la page pour l'après. */
const APRES = {
  // global.css:283 (et ses copies formation/ds.css:159, commercial.css:36) : le liseré de la sélection (§2), comme D3.
  filtre: `.filter.is-on { background: rgba(141, 29, 44, 0.05); border-color: var(--accent); color: var(--accent); }`,
  // dashboard.css:2733-2735 : le filtre neutre, l'état par un point de 8 px, le choisi en liseré.
  taches: `.tj-f, .tj-f.ko, .tj-f.wa, .tj-f.ok { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--line);
      border-radius: 8px; padding: 3px 10px; background: #fff; color: var(--muted-2); }
    .tj-f.ko::before, .tj-f.wa::before, .tj-f.ok::before { content: ''; width: 8px; height: 8px; border-radius: 50%; flex: none; }
    .tj-f.ko::before { background: var(--stop); } .tj-f.wa::before { background: var(--prize); } .tj-f.ok::before { background: var(--green); }
    .tj-f.on { background: rgba(141, 29, 44, 0.05); border-color: var(--accent); color: var(--accent); }`,
};

const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_shop: 3, id_owner: 57 }) + '.banc-magasin';
const JOUR = '2026-12-05', HEURE = new Date('2026-12-05T15:30:00+01:00');
/** Les tâches du jour, FICTIVES : six checklists (faite, en partie, pas commencée, à venir), des prénoms inventés. */
function tachesFictives(date) {
  const cl = [['1.1.01 · Ouverture du magasin', '06:30'], ['1.2.04 · Contrôle des frigos', '11:00'], ['2.2.01 · Mise en place du traiteur', '10:00'],
    ['4.3.02 · Nettoyage de la trancheuse', '14:00'], ['1.3.01 · Réassort de l’après-midi', '15:00'], ['1.4.02 · Fermeture', '19:00']];
  const t = (id, nom, c, statut, h, qui) => ({ id, taskId: id, tache: nom, checklist: cl[c][0], heure: cl[c][1], statut, obligatoire: true, photoRequise: true,
    faitLe: h ? date + ' ' + h + ':00' : null, faitePar: qui || null });
  return { shops: [{ shopId: 3, checklists: cl.map(([nom, heure]) => ({ nom, heure })), taches: date !== JOUR ? [] : [
    t(7001, 'Photo du comptoir - ouverture', 0, 'notee', '06:41', 'Emma L.'), t(7002, 'Allumage des fours', 0, 'notee', '06:35', 'Lucas L.'),
    t(7003, 'Relevé des températures des frigos', 1, 'notee', '11:04', 'Emma L.'), t(7004, 'Contrôle du joint de la chambre froide', 1, 'nonRendue'),
    t(7005, 'Photo de la vitrine traiteur', 2, 'nonRendue'), t(7006, 'Étiquettes des salades', 2, 'nonRendue'),
    t(7007, 'Démontage de la trancheuse', 3, 'nonRendue'), t(7008, 'Réassort des boissons', 4, 'aControler', '15:12', 'Lucas L.'), t(7009, 'Photo des rayons', 4, 'nonRendue'),
    t(7010, 'Photo du comptoir - fermeture', 5, 'nonRendue')] }] };
}

async function formations(b, quoi) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(SITE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  const p = await ctx.newPage();
  await p.goto(SITE + '/formation/#/rfformations', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.filter.is-on', { timeout: 30000 }); await p.waitForTimeout(800);
  if (quoi === 'apres') { await p.addStyleTag({ content: APRES.filtre }); }
  await p.waitForTimeout(200);
  const r = await p.evaluate(() => {
    const f = document.querySelector('.filter.is-on'), rang = f.closest('.filters__row') || f.parentElement, carte = f.closest('.filters') || rang;
    const phase = [...document.querySelectorAll('*')].find(e => e.children.length < 4 && /^\s*32\s*Pré-ouverture/.test(e.textContent || '') && e.getBoundingClientRect().height < 90);
    const H = (phase || f).getBoundingClientRect(), B = rang.getBoundingClientRect(), C = carte.getBoundingClientRect();
    return { x: Math.min(H.left, C.left) - 12, y: H.top - 12, width: Math.max(C.right, B.right) - Math.min(H.left, C.left) + 24, height: B.bottom - H.top + 20 };
  });
  await p.screenshot({ path: path.join(OUT, 'formations-' + quoi + '.png'), clip: r });
  console.log('✓ formations-' + quoi);
  await ctx.close();
}

async function taches(b, quoi) {
  const ctx = await b.newContext({ viewport: { width: 1120, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); localStorage.setItem('db.tutoVu', '1'); localStorage.setItem('db.tjGuide', '0'); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(BANC + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ json: { mode: 'ouvert', connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (pa === '/pwa/tasks') { return r.fulfill({ json: tachesFictives(u.searchParams.get('date')) }); }
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  await p.clock.setFixedTime(HEURE);
  await p.goto(BANC + '/dashboard/index.html?shop=3&vue=taches&date=' + JOUR, { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' }).catch(() => {});
  await p.waitForSelector('.tj-filtres .tj-f', { timeout: 60000 }); await p.waitForTimeout(600);
  await p.click('.tj-f[data-tjf="pas"]'); await p.waitForTimeout(600);
  if (quoi === 'apres') { await p.addStyleTag({ content: APRES.taches }); }
  await p.waitForTimeout(200);
  const r = await p.evaluate(() => {
    const f = document.querySelector('.tj-filtres'), carte = f.closest('.db-card'), tete = f.closest('.ct');
    const C = carte.getBoundingClientRect(), F = f.getBoundingClientRect(), H = tete.getBoundingClientRect();
    let bas = tete, n = 0; while (bas.nextElementSibling && n < 2) { bas = bas.nextElementSibling; n++; }
    return { x: C.left - 8, y: H.top - 8 + scrollY, width: C.width + 16, height: bas.getBoundingClientRect().bottom - H.top + 16 };
  });
  await p.screenshot({ path: path.join(OUT, 'taches-' + quoi + '.png'), clip: r, fullPage: true });
  console.log('✓ taches-' + quoi, await p.evaluate(() => [...document.querySelectorAll('.tj-f')].map(e => e.textContent.trim() + (e.classList.contains('on') ? '*' : '')).join(' | ')));
  await ctx.close();
}

/** La planche : un titre, une phrase, puis une ligne par écran (avant à gauche, après à droite). */
async function planche(b) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const L = 680;
  const lignes = [
    ['Portail de formation › Formations', 'formations', 'le filtre choisi en aplat bordeaux, comme le bouton d’action ; la phase choisie à côté est déjà en liseré', 'le liseré : bordure bordeaux, fond à peine teinté, texte bordeaux ; rien ne bouge'],
    ['Tâches › Les checklists du jour', 'taches', 'des rectangles teintés de l’état ; le choisi a seulement une bordure de sa couleur', 'des filtres blancs, l’état par un point de 8 px ; le choisi en liseré bordeaux'],
  ];
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    h2{font-size:15px;font-weight:650;margin:0 0 8px;color:#4a443e} .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:38px;max-width:${L}px}
    img{display:block;width:${L}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>27 · Le filtre choisi : le liseré partout, plus d’aplat</h1>
    <p class="q">Un filtre choisi se dit comme toute sélection (§2) : bordure bordeaux, fond à peine teinté. Le bordeaux plein reste à l’action principale.</p>
    ${lignes.map(([titre, f, av, ap]) => `<h2>${titre}</h2><div class="r">
      <div><p class="t">Aujourd’hui</p><p class="s">${av}</p><img src="${img(f + '-avant.png')}"></div>
      <div><p class="t">Proposé</p><p class="s">${ap}</p><img src="${img(f + '-apres.png')}"></div></div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 2 * L + 120, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche.png');
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'] });
  for (const q of ['avant', 'apres']) { await formations(b, q); await taches(b, q); }
  await planche(b);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
