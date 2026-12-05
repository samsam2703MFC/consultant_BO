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
 *   ETAPE=code SITE=… BANC=… node …/capturer.cjs : une fois les lots 1 et 2 codés (05/12/2026), les pages servies telles
 *   quelles (aucune règle injectée), au cadrage de l'après : code-formations.png (la feuille ds.css), code-taches.png
 *   (dashboard.css), et deux autres pages touchées par la même règle : code-commercial.png (Commercial › Leads Meta, la
 *   copie de commercial.css) et code-caisse.png (Caisse du cockpit › Jour, global.css ; la semaine est FICTIVE et vide,
 *   servie par ce script). Le script mesure aussi le filtre choisi de chaque page (texte, fond, bordure calculés) et
 *   échoue si l'un est encore écrit en blanc. Les quatre images de la planche ne sont pas réécrites.
 * Images : formations-avant.png, formations-apres.png, taches-avant.png, taches-apres.png, planche.png ; code-*.png. */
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
  const nom = quoi === 'code' ? 'code-formations' : 'formations-' + quoi;
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: r });
  console.log('✓ ' + nom);
  const m = quoi === 'code' ? await mesurer(p, '.filter.is-on') : null;
  await ctx.close();
  return m;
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
  const nom = quoi === 'code' ? 'code-taches' : 'taches-' + quoi;
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: r, fullPage: true });
  console.log('✓ ' + nom, await p.evaluate(() => [...document.querySelectorAll('.tj-f')].map(e => e.textContent.trim() + (e.classList.contains('on') ? '*' : '')).join(' | ')));
  const m = quoi === 'code' ? { choisi: await mesurer(p, '.tj-f.on'), repos: await p.$$eval('.tj-f:not(.on)', L => L.map(e => {
    const c = getComputedStyle(e), a = getComputedStyle(e, '::before');
    return { texte: e.textContent.trim(), cls: e.className.replace('tj-f ', ''), fond: c.backgroundColor, bordure: c.borderTopColor, couleur: c.color, point: a.content === 'none' ? null : a.width + ' ' + a.backgroundColor };
  })), point: await p.$eval('.tj-f.on', e => { const a = getComputedStyle(e, '::before'); return a.content === 'none' ? null : a.width + ' ' + a.backgroundColor; }) } : null;
  await ctx.close();
  return m;
}

/** Le filtre choisi d'une page, tel que le navigateur le calcule : texte, fond, bordure ; et tout texte blanc dedans. */
function mesurer(p, sel) {
  return p.$$eval(sel, L => L.map(e => {
    const c = getComputedStyle(e);
    return { texte: e.textContent.trim().slice(0, 28), couleur: c.color, fond: c.backgroundColor, bordure: [c.borderTopColor, c.borderRightColor, c.borderBottomColor, c.borderLeftColor].filter((x, i, T) => T.indexOf(x) === i).join(' / '),
      largeur: c.borderTopWidth, blanc: [e, ...e.querySelectorAll('*')].filter(x => getComputedStyle(x).color === 'rgb(255, 255, 255)').length };
  }));
}

/** ETAPE=code · Commercial › Leads Meta (commercial.css) : la barre des filtres par état et les deux onglets de la campagne.
 * La page du site assemblé, sur la base de test : aucun lead, les nombres sont à zéro. */
async function commercial(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(SITE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  const p = await ctx.newPage();
  await p.goto(SITE + '/commercial/#leads', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.filter.is-on', { timeout: 30000 }); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(800);
  const r = await p.evaluate(() => {
    const f = document.querySelector('.filter.is-on'), o = document.querySelector('.campagne-onglets'), page = document.querySelector('.topbar, header') || document.body;
    const F = f.parentElement.getBoundingClientRect(), O = (o ? o.closest('.card') || o : f).getBoundingClientRect(), M = document.querySelector('main, #page, .page').getBoundingClientRect();
    const bas = o ? o.getBoundingClientRect().bottom + 34 : F.bottom + 12;
    return { x: M.left - 20, y: 0, width: Math.min(M.width + 40, innerWidth - M.left + 20), height: Math.min(bas, innerHeight) };
  });
  await p.screenshot({ path: path.join(OUT, 'code-commercial.png'), clip: r });
  console.log('✓ code-commercial');
  const m = await mesurer(p, '.filter.is-on');
  await ctx.close();
  return m;
}

/** ETAPE=code · Caisse du cockpit › Jour (global.css) : la barre des jours. La semaine est FICTIVE et vide (aucune caisse,
 * aucun service, aucun export), servie par ce script : le site n'a pas de compte TF Buddy et n'en cherche pas. */
async function caisse(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(SITE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  const jours = ['2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06'];
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/caisse/semaine') { return r.fulfill({ json: { shop: { id: 3, nom: 'Magasin 3' }, du: jours[0], au: jours[6], jours, caisses: [], services: [], comptable: {}, lacunes: [], lu: '2026-12-05T15:30:00+01:00', sources: { services: 'fictif', comptable: 'fictif', retraits: 'fictif' } } }); }
    if (pa === '/caisse/jour') { return r.fulfill({ json: { tickets: [] } }); }
    if (pa === '/stores') { return r.fulfill({ json: [{ id: 3, nom: 'Magasin 3', status: 'ouvert' }] }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  await p.clock.setFixedTime(HEURE);
  await p.goto(SITE + '/caisse/?shop=3&date=' + JOUR + '&vue=jour&jour=2026-12-03', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.jnav .filter.is-on', { timeout: 30000 }); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(800);
  const r = await p.evaluate(() => { const n = document.querySelector('.jnav').getBoundingClientRect(); return { x: 0, y: 0, width: innerWidth, height: n.bottom + 16 }; });
  await p.screenshot({ path: path.join(OUT, 'code-caisse.png'), clip: r });
  console.log('✓ code-caisse');
  const m = await mesurer(p, '.filter.is-on');
  await ctx.close();
  return m;
}

/** Deux PNG de ce dossier comparés point par point (décodés dans une page). */
async function comparer(b, f1, f2) {
  const a = fs.readFileSync(path.join(OUT, f1)), c = fs.readFileSync(path.join(OUT, f2));
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const r = await p.evaluate(async ([x, y]) => {
    const lire = async u => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, i.width, i.height); };
    const A = await lire(x), B = await lire(y); if (A.width !== B.width || A.height !== B.height) { return { points: -1, total: 0, tailles: [A.width, A.height, B.width, B.height] }; }
    let d = 0; for (let i = 0; i < A.data.length; i += 4) { if (A.data[i] !== B.data[i] || A.data[i + 1] !== B.data[i + 1] || A.data[i + 2] !== B.data[i + 2] || A.data[i + 3] !== B.data[i + 3]) { d++; } }
    return { points: d, total: A.width * A.height };
  }, ['data:image/png;base64,' + a.toString('base64'), 'data:image/png;base64,' + c.toString('base64')]);
  await ctx.close();
  return Object.assign(r, { octets: a.equals(c) });
}

/** ETAPE=code : les quatre pages telles que le site et le banc les servent, les mesures, la comparaison à l'après. */
async function etapeCode(b) {
  const BORDEAUX = 'rgb(141, 29, 44)', TEINTE = 'rgba(141, 29, 44, 0.05)';
  const M = { formations: await formations(b, 'code'), taches: await taches(b, 'code'), commercial: await commercial(b), caisse: await caisse(b) };
  let ko = 0;
  const juge = (page, L) => L.forEach(x => {
    const bon = x.couleur === BORDEAUX && x.fond === TEINTE && x.bordure === BORDEAUX && x.largeur === '1px' && x.blanc === 0;
    console.log((bon ? '  ok  ' : '  KO  ') + page + ' · « ' + x.texte + ' » : texte ' + x.couleur + ', fond ' + x.fond + ', bordure ' + x.largeur + ' ' + x.bordure + (x.blanc ? ', ' + x.blanc + ' texte(s) en blanc' : ''));
    if (!bon) { ko++; }
  });
  for (const page of ['formations', 'commercial', 'caisse']) { if (!M[page].length) { console.log('  KO  ' + page + ' : aucun filtre choisi'); ko++; } juge(page, M[page]); }
  juge('taches', M.taches.choisi);
  if (M.taches.choisi.length !== 1) { console.log('  KO  taches : un seul filtre choisi attendu'); ko++; }
  // Au repos : blanc, bordé de --line (#e6e0d8), le texte en --muted-2 (#5c5852) ; un point de 8 px pour ko, wa, ok seulement.
  const POINT = { ko: '8px rgb(163, 32, 20)', wa: '8px rgb(176, 121, 42)', ok: '8px rgb(63, 122, 82)', mu: null };
  console.log('  ' + (M.taches.point === POINT.ko ? 'ok' : 'KO') + '  taches · le point du filtre choisi (« Pas commencées ») : ' + M.taches.point); if (M.taches.point !== POINT.ko) { ko++; }
  M.taches.repos.forEach(x => {
    const bon = x.fond === 'rgb(255, 255, 255)' && x.bordure === 'rgb(230, 224, 216)' && x.couleur === 'rgb(92, 88, 82)' && x.point === POINT[x.cls];
    console.log((bon ? '  ok  ' : '  KO  ') + 'taches · « ' + x.texte + ' » au repos : fond ' + x.fond + ', bordure ' + x.bordure + ', texte ' + x.couleur + ', point ' + x.point);
    if (!bon) { ko++; }
  });
  for (const n of ['formations', 'taches']) {
    const d = await comparer(b, n + '-apres.png', 'code-' + n + '.png');
    console.log('  ' + n + ' : le code contre l’après de la planche : ' + (d.points < 0 ? 'tailles différentes ' + JSON.stringify(d.tailles) : d.points + ' point(s) différent(s) sur ' + d.total + (d.octets ? ', fichiers identiques à l’octet' : '')));
    // Formations : le catalogue vient du dépôt, l'image doit être celle de la planche. Tâches : la carte se cale au demi-point
    // près selon ce que la base de test met au-dessus d'elle (l'« avant » rejoué sur une autre base bouge de même) : dit, sans échec.
    if (d.points < 0 || (n === 'formations' && d.points !== 0)) { ko++; }
  }
  return ko;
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
  if (process.env.ETAPE === 'code') { const ko = await etapeCode(b); await b.close(); if (ko) { process.exit(1); } return; }
  for (const q of ['avant', 'apres']) { await formations(b, q); await taches(b, q); }
  await planche(b);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
