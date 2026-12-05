/* Décision 27 de l'audit complet du 05/12/2026, lot 3 : les filtres « équivalents » du dashboard et du cockpit, encore en
 * aplat bordeaux quand ils sont choisis (`.db-ong button.on`, `.rc-filtres button.on`, l'application Tâches du cockpit).
 * Sam n'a pas vu ce lot : rien n'est codé. Cette planche montre chaque écran tel qu'il est servi (à gauche), puis le même
 * écran avec les règles APRES ci-dessous injectées dans le navigateur (à droite). Aucun fichier servi n'est touché.
 *
 *   1. Mon équipe › Primes (`/dashboard/?vue=primes`, magasin 3), au banc : les deux barres `.db-ong`.
 *   2. Réclamations (`?vue=reclamation`), au banc : `.rc-filtres`.
 *   3. L'application Tâches du cockpit › Ligne du temps (`/task/?vue=temps`), au site assemblé : le jour choisi (`.tl-j`).
 *      Le cadre des tâches est FICTIF, servi par ce script (le site n'a pas de compte TF Buddy et n'en cherche pas).
 *   4. La question : la barre de navigation du dashboard sous 1 024 px (`?vue=ops`, fenêtre de 1 000 px), qui porte la
 *      même classe `.db-ong` : ce qu'elle devient si la règle s'y applique aussi.
 *   L'heure est fixée au 05/12/2026 à 15 h 30 (Bruxelles). Données du banc : fictives.
 *
 *   le site et le banc : $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site> (proxies morts), puis :
 *     SITE=http://127.0.0.1:8720 BANC=http://127.0.0.1:8710 node panel/docs/maquettes/decisions-audit-complet/27b-filtres-equivalents-lisere/capturer.cjs
 * Images : primes-, reclamations-, taches-cockpit-, navigation- × avant.png / apres.png, et planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, SITE = process.env.SITE || 'http://127.0.0.1:8720', BANC = process.env.BANC || 'http://127.0.0.1:8710';
for (const u of [SITE, BANC]) { if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(u)) { throw new Error('site et banc sur 127.0.0.1'); } }

/** Les règles proposées, injectées dans la page pour l'après. Le liseré de la décision 27 : bordure bordeaux, fond à
 * peine teinté, texte bordeaux. Deux adaptations : sur un plateau gris ou un fond qui n'est pas blanc, le fond teinté est
 * rendu opaque (#f9f4f4, soit rgba .05 sur blanc) ; là où le bouton n'a pas de bordure, le liseré est un box-shadow. */
const APRES = {
  // dashboard.css:13 — les barres de filtres .db-ong (Primes, Temps morts, Benchmark, Moyenne / Total) ; le sélecteur
  // segmenté .db-ong--seg, plus précis, n'est pas touché.
  dbong: `.db-ong button.on { background: #f9f4f4; color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent); }`,
  // dashboard.css:1116 — Réclamations.
  rc: `.rc-filtres button.on { background: rgba(141, 29, 44, 0.05); color: var(--accent); border-color: var(--accent); }
    .rc-filtres button.on b { color: var(--accent); }`,
  // consultant/public/task/task.css:453 (.tl-j) ; de même :81 (.tk-chip) et :307 (.dc-dd-hr), non rendus ici.
  task: `.tl-j.on, .tk-chip.on { background: #f9f4f4; border-color: var(--accent); color: var(--accent); }
    .tk-chip.on small { color: var(--accent); opacity: .8; }
    .dc-dd-hr button.on { background: #f9f4f4; color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent); }`,
};
const L = 420;   // la largeur d'une image, en points CSS : assez étroite pour se lire sur un téléphone

const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_shop: 3, id_owner: 57 }) + '.banc-magasin';
const JOUR = '2026-12-05', HEURE = new Date('2026-12-05T15:30:00+01:00');

/** Une page du dashboard au banc (lecture seule), à la largeur donnée. */
async function dashboard(b, vue, largeur) {
  const ctx = await b.newContext({ viewport: { width: largeur, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); localStorage.setItem('db.tutoVu', '1'); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(BANC + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ json: { mode: 'ouvert', connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  await p.clock.setFixedTime(HEURE);
  await p.goto(BANC + '/dashboard/index.html?shop=3&vue=' + vue + '&date=' + JOUR, { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; }' }).catch(() => {});
  return p;
}

/** Le cadre des tâches du panel, FICTIF : six checklists, huit tâches, aucune personne. */
function cadreFictif() {
  const t = (id, nom, heure, section) => ({ id, nom, description: '', jour: 'SATURDAY', heure, frequence: 'DAILY', obligatoire: true, photo: id % 2 === 1, priorite: null, actif: true, section,
    categorie: '', sousCategorie: '', brut: { id, name: nom, day_of_week: 'SATURDAY', execution_time: heure + ':00', frequency: 'DAILY' } });
  const taches = [t(7001, 'Photo du comptoir - ouverture', '06:30', 'Boulangerie'), t(7002, 'Allumage des fours', '06:30', 'Boulangerie'), t(7003, 'Relevé des températures des frigos', '11:00', 'Hygiène'),
    t(7004, 'Photo de la vitrine traiteur', '10:00', 'Traiteur'), t(7005, 'Étiquettes des salades', '10:00', 'Traiteur'), t(7006, 'Démontage de la trancheuse', '14:00', 'Nettoyage'),
    t(7007, 'Réassort des boissons', '15:00', 'Boulangerie'), t(7008, 'Photo du comptoir - fermeture', '19:00', 'Boulangerie')];
  const c = (id, nom, heure, ids) => ({ id, nom, description: '', poste: '', heure, taches: ids.map((x, i) => ({ taskId: x, ordre: i + 1, note: '' })), brut: { id, name: nom } });
  return { api: { compte: 'cockpit', base: 'fictif', configure: true }, sopLiens: {}, taches, horsChecklist: [], enPause: [], niveaux: [], creees: [], checklistsCreees: [], erreurs: {},
    checklists: [c(11, '1.1.01 · Ouverture du magasin', '06:30', [7001, 7002]), c(12, '1.2.04 · Contrôle des frigos', '11:00', [7003]), c(13, '2.2.01 · Mise en place du traiteur', '10:00', [7004, 7005]),
      c(14, '4.3.02 · Nettoyage de la trancheuse', '14:00', [7006]), c(15, '1.3.01 · Réassort de l’après-midi', '15:00', [7007]), c(16, '1.4.02 · Fermeture', '19:00', [7008])],
    options: { jours: [{ valeur: 'SATURDAY', nb: 8 }], frequences: [{ valeur: 'DAILY', nb: 8 }] } };
}
/** L'application Tâches du cockpit au site assemblé ; tout /task/… de l'API est servi par ce script (rien ne sort). */
async function tachesCockpit(b) {
  const ctx = await b.newContext({ viewport: { width: 1280, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(SITE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/task/cadre') { return r.fulfill({ json: cadreFictif() }); }
    if (/^\/task\//.test(pa)) { return r.request().method() === 'GET' ? r.fulfill({ json: {} }) : r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  await p.clock.setFixedTime(HEURE);
  await p.goto(SITE + '/task/?vue=temps', { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '*, *::before, *::after { transition: none !important; animation: none !important; }' });
  return p;
}

/** Les quatre écrans : comment les ouvrir, ce qu'il faut attendre, les règles de l'après, le cadre de l'image. */
const ECRANS = [
  { cle: 'primes', ouvrir: b => dashboard(b, 'primes', 1280), attendre: '.db-ong-p button.on', apres: APRES.dbong,
    cadre: () => { const O = [...document.querySelectorAll('.db-ong-p')], A = O[0].getBoundingClientRect(), Z = O[O.length - 1].getBoundingClientRect();
      const t = [...document.querySelectorAll('h1, h2, h3, div')].find(e => e.children.length === 0 && /^Où en sont/.test(e.textContent.trim()));
      const haut = t ? t.getBoundingClientRect().top : A.top; return { x: A.left - 12, y: haut - 10, right: Z.right + 5, bottom: A.bottom + 14 }; } },
  { cle: 'reclamations', ouvrir: b => dashboard(b, 'reclamation', 1280), attendre: '.rc-filtres button.on', apres: APRES.rc,
    cadre: () => { const H = document.querySelector('.rc-hist').getBoundingClientRect(), F = document.querySelector('.rc-filtres').getBoundingClientRect();
      return { x: H.left - 12, y: H.top - 10, right: H.right + 12, bottom: F.bottom + 57 }; } },
  { cle: 'taches-cockpit', ouvrir: b => tachesCockpit(b), attendre: '.tl-j.on', apres: APRES.task,
    cadre: () => { const J = document.querySelector('.tl-js').getBoundingClientRect(), B = document.querySelector('.tl-bar').getBoundingClientRect(), C = document.querySelector('.tl-card').getBoundingClientRect();
      return { x: J.left - 14, y: B.top - 10, right: J.right + 12, bottom: C.top + 62 }; } },
  { cle: 'navigation', ouvrir: b => dashboard(b, 'ops', 1000), attendre: '.db-nav > .db-ong button.on', apres: APRES.dbong,
    cadre: () => { const N = document.querySelector('.db-nav > .db-ong').getBoundingClientRect(); return { x: N.left - 12, y: N.top - 12, right: N.left - 12 + 420, bottom: N.bottom + 12 }; } },
];

async function photos(b, e) {
  const mesures = {};
  for (const quoi of ['avant', 'apres']) {
    const p = await e.ouvrir(b);
    await p.waitForSelector(e.attendre, { timeout: 60000 }); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(1200);
    if (quoi === 'apres') { await p.addStyleTag({ content: e.apres }); await p.waitForTimeout(200); }
    await p.evaluate(() => { if (document.activeElement) { document.activeElement.blur(); } }); await p.mouse.move(2, 2);
    const r = await p.evaluate(e.cadre);
    const clip = { x: Math.max(0, Math.round(r.x)), y: Math.max(0, Math.round(r.y + await p.evaluate(() => scrollY))), width: Math.min(L, Math.round(r.right - r.x)), height: Math.round(r.bottom - r.y) };
    await p.screenshot({ path: path.join(OUT, e.cle + '-' + quoi + '.png'), clip, fullPage: true });
    mesures[quoi] = await p.$$eval(e.attendre, M => M.map(x => { const c = getComputedStyle(x); return x.textContent.trim().slice(0, 24) + ' : texte ' + c.color + ', fond ' + c.backgroundColor; }));
    console.log('✓', e.cle + '-' + quoi, clip.width + '×' + clip.height, '|', mesures[quoi].join(' ; '));
    await p.context().close();
  }
}

/** La planche : un titre, une phrase, puis un bloc par écran (son titre, l'avant à gauche, l'après à droite). */
async function planche(b) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const larg = f => fs.readFileSync(path.join(OUT, f)).readUInt32BE(16) / 2;   // la largeur du PNG (pris à 2×), en points CSS
  const blocs = [
    ['primes', 'Mon équipe › Primes', 'les barres de filtres <code>.db-ong</code> (aussi Temps morts, Benchmark, Moyenne / Total)', 'Proposé'],
    ['reclamations', 'Réclamations', 'les filtres de « Mes réclamations » (<code>.rc-filtres</code>)', 'Proposé'],
    ['taches-cockpit', 'Cockpit › Tâches › Ligne du temps', 'le jour choisi (<code>.tl-j</code>) ; données fictives', 'Proposé'],
    ['navigation', 'La question · la barre de navigation sous 1 024 px', 'même classe <code>.db-ong</code> : à séparer du filtre, ou au liseré aussi ?', 'Si la règle s’y applique aussi'],
  ];
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:20px 18px 8px;width:${2 * L + 16}px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:22px;line-height:1.25;margin:0 0 6px} .q{color:#555;margin:0 0 22px;font-size:15.5px}
    h2{font-size:18px;font-weight:650;margin:0 0 2px;color:#2b2b2b} .s{color:#666;font-size:14px;margin:0 0 10px}
    code{font:13px ui-monospace,Menlo,Consolas,monospace;color:#4a443e}
    .r{display:flex;gap:16px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 ${L}px;width:${L}px}
    .t{font-weight:650;font-size:15px;margin:0 0 6px;color:#4a443e} .c + .c .t{color:#8D1D2C}
    img{display:block;border:1px solid #cfc8c0;border-radius:6px;background:#fff;box-sizing:border-box}</style>
    <h1>27, lot 3 · Les autres filtres choisis : le liseré aussi ?</h1>
    <p class="q">Le filtre choisi est passé au liseré (décision 27). Ces filtres-ci sont encore en aplat bordeaux. Rien n’est codé.</p>
    ${blocs.map(([f, titre, sous, ap]) => `<h2>${titre}</h2><p class="s">${sous}</p><div class="r">
      <div class="c"><p class="t">Aujourd’hui</p><img src="${img(f + '-avant.png')}" style="width:${larg(f + '-avant.png')}px"></div>
      <div class="c"><p class="t">${ap}</p><img src="${img(f + '-apres.png')}" style="width:${larg(f + '-apres.png')}px"></div></div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 2 * L + 16 + 36, height: 300 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche.png');
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'] });
  for (const e of ECRANS) { await photos(b, e); }
  await planche(b);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
