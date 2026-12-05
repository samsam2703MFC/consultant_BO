/* Décision 05 de l'audit complet du 05/12/2026 (part 2, la rechute de B1) : « même maladie ? » dans la fenêtre d'absence
 * de Mon équipe › Planning. Captures au banc, TF Buddy simulé, personnes et chiffres FICTIFS ; rien ne sort de 127.0.0.1.
 *
 * Le banc (depuis la racine du dépôt ; les absences vont dans une base de TEST, jamais la vraie) :
 *   TMPDIR=<dossier> COCKPIT_DB_NAME=<base de TEST> COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=… COCKPIT_DB_HOST=127.0.0.1 \
 *   HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 BANC_ACCES=panel \
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8720 panel/docs/maquettes/decisions-audit-complet/05-maladie-rechute/banc-absences.php &
 * Le script :
 *   BANC=http://127.0.0.1:8720 node panel/docs/maquettes/decisions-audit-complet/05-maladie-rechute/capturer.cjs
 * (les dates des deux cas, décembre 2026, se posent tant que le banc tourne avant le 07/01/2027 : une absence se pose
 * d'un mois avant à quatre mois après aujourd'hui.)
 *
 * Ce que fait le script :
 *   1. il remet le TF Buddy simulé à zéro, retire les maladies de Camille (61) de la base de TEST par la route du
 *      dashboard, garde son statut « ouvrier·ère » ;
 *   2. cas 1 : il pose pour de bon (route du dashboard, base de TEST) la maladie du 07 au 09/12, puis ouvre la fenêtre
 *      sur la rechute du 16 au 20/12 → avant.png (le code d'aujourd'hui : aucune question, un salaire garanti entier) ;
 *   3. l'après est une MAQUETTE sur le vrai écran : la réponse du planning est réécrite avec le rang de départ que la
 *      règle proposée donnerait (rechute(), plus bas ; l'écran recalcule lui-même les coûts avec son absPart), et la
 *      question, ses deux réponses et la phrase du salaire garanti sont posées dans la page → apres.png (« Oui »),
 *      apres-non.png (« Non ») ; le code du dashboard n'est pas touché ;
 *   4. cas 2 (maladie du 07 au 20/12, rechute du 28/12 au 03/01) : cas2-avant.png, cas2-apres.png (« Oui ») ;
 *   5. calcul.png : les deux cas au centime, recalculés avec l'absPart d'equipe.js (aujourd'hui) et la règle proposée ;
 *   6. planche.png ; les images sont ensuite allégées (palette de 256 couleurs, python3 + Pillow s'ils sont là).
 *
 * ETAPE=code (le code du 05/12/2026, plus de maquette) : le cas 1 sur le vrai écran, la question posée par le dashboard
 * lui-même → code-sans-reponse.png (rien coché, « Poser l'absence » grisé), code.png (« Oui »), code-non.png (« Non ») ;
 * puis un envoi sans réponse (422), la rechute posée « Oui » par le bouton, relue au planning (le 16 : 4e jour), et la
 * base de TEST remise propre. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), BASE = process.env.BANC || 'http://127.0.0.1:8720';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { throw new Error('le banc est sur 127.0.0.1'); }
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const SHOP = 3, EMP = 61;   // Camille Dubois, pâtissière FICTIVE du banc : 06:30–14:30, repos le mardi
const CAS = [
  { nom: 'cas 1', avant: ['2026-12-07', '2026-12-09'], du: '2026-12-16', au: '2026-12-20' },
  { nom: 'cas 2', avant: ['2026-12-07', '2026-12-20'], du: '2026-12-28', au: '2027-01-03' },
];
const RECHUTE_JOURS = 14;   // la fenêtre de la rechute (loi du 3 juillet 1978) : la borne exacte reste à confirmer
const jour = s => new Date(s + 'T12:00:00Z'), ecart = (a, b) => Math.round((jour(a) - jour(b)) / 864e5);
const plus = (s, n) => new Date(jour(s).getTime() + n * 864e5).toISOString().slice(0, 10);
const jjmm = s => s.slice(8, 10) + '/' + s.slice(5, 7);
const eur = x => x.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' €';

/** LA RÈGLE PROPOSÉE, en prototype (rien de ceci n'est dans le dashboard). `periodes` : les maladies déjà posées de la
 *  personne ([du, au]). La dernière qui finit de 2 à 14 jours avant `du` est une rechute possible : la question se pose.
 *  « Oui » : les jours d'incapacité déjà comptés (les jours de calendrier de cette maladie et des certificats collés
 *  avant elle) restent comptés ; le premier jour de la rechute est le suivant. → {du, au, deja} ou null. */
function rechute(periodes, du) {
  const P = periodes.filter(p => p[1] < du).sort((a, b) => a[1].localeCompare(b[1])), der = P[P.length - 1];
  if (!der) { return null; }
  const trou = ecart(du, der[1]);                 // 1 : collée (déjà la suite, sans question) ; 2 à 14 : la question
  if (trou < 2 || trou > RECHUTE_JOURS) { return null; }
  let debut = der[0];                             // les certificats collés avant elle sont la même incapacité (eqaDebutChaine)
  for (let n = 0; n < 50; n++) { const av = P.find(p => p[0] < debut && ecart(debut, p[1]) <= 1); if (!av) { break; } debut = av[0]; }
  return { du: debut, au: der[1], deja: ecart(der[1], debut) + 1 };
}

/** Un appel au banc (le cockpit du banc), avec le compte fictif du magasin. */
async function api(m, chemin, corps) {
  const r = await fetch(BASE + '/api/cockpit' + chemin, { method: m, headers: { 'Content-Type': 'application/json', 'X-TFB-Jeton': JETON }, body: corps ? JSON.stringify(corps) : undefined });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) { throw new Error(m + ' ' + chemin + ' : HTTP ' + r.status + ' ' + JSON.stringify(j).slice(0, 200)); }
  return j;
}
const planning = (du, n) => api('GET', `/dashboard/equipe/planning?shop=${SHOP}&du=${du}&jours=${n}`);
/** Les maladies et congés de Camille retirés de la base de TEST (la route du dashboard), le TF Buddy simulé remis à zéro. */
async function propre() {
  await fetch(BASE + '/banc/personnel-raz');
  for (const du of ['2026-11-20', '2026-12-21']) {
    const P = await planning(du, 31), ids = P.jours.flatMap(J => (J.absences || []).filter(a => a.employe === EMP).map(a => a.id));
    if (ids.length) { await api('DELETE', '/dashboard/equipe/absence', { shop: SHOP, ids, remplacants: false }); }
  }
  await api('POST', '/dashboard/equipe/statut', { shop: SHOP, employe: EMP, statut: 'ouvrier' });
}

async function page(b, etat) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1400 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Rien ne sort de 127.0.0.1 ; hors de Mon équipe, le banc ne répond pas (404, sans appel).
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(BASE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { mode: 'ouvert', connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (!/^\/dashboard\/(equipe|personnel|tfb|taches\/retard)/.test(pa)) { return r.fulfill({ status: 404, json: { error: 'banc : hors de Mon équipe' } }); }
    // LA MAQUETTE de « Oui » : le planning de la fenêtre est rendu avec le rang de départ de la règle proposée (le premier
    // jour compté = le début de la rechute − les jours déjà comptés) ; l'écran calcule les coûts lui-même.
    if (pa === '/dashboard/equipe/planning' && etat.oui && u.searchParams.get('du') === etat.oui.du) {
      const rep = await r.fetch(), P = await rep.json();
      P.suites = Object.assign({}, P.suites, { [EMP]: { debut: plus(etat.oui.du, -etat.oui.r.deja), du: etat.oui.r.du, au: etat.oui.r.au } });
      return r.fulfill({ status: 200, json: P });
    }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=equipe', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForSelector('.eqp [data-eqp-onglet="planning"]', { timeout: 60000 });
  await p.click('[data-eqp-onglet="planning"]');
  await p.waitForSelector('[data-eqp-abs-nouv]', { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready);
  return p;
}
/** La fenêtre « Absence ou congé » de Camille, en maladie, sur la période donnée. */
async function fenetre(p, du, au) {
  if (await p.locator('.eqp-ab-fo').count()) { await p.click('.eqp-ab-fo [data-eqp-ab-fermer] >> nth=0'); await p.waitForTimeout(300); }
  const pose = (sel, v) => p.evaluate(([s, v]) => { const e = document.querySelector(s); e.value = v; e.dispatchEvent(new Event('change', { bubbles: true })); }, [sel, v]);
  await p.click('[data-eqp-abs-nouv]'); await p.waitForSelector('.eqp-ab-fo [data-eqp-ab-emp]');
  await p.selectOption('[data-eqp-ab-emp]', String(EMP)); await p.waitForTimeout(200);
  // La fin d'abord quand elle recule n'existe pas ici : le début avance, la fin le suit, puis la fin est posée.
  await pose('[data-eqp-ab-du]', du); await p.waitForTimeout(200);
  await pose('[data-eqp-ab-au]', au); await p.waitForTimeout(200);
  await p.click('[data-eqp-ab-motif="maladie"]');
  await p.waitForFunction(() => document.querySelector('.eqp-ab-fo .eqp-ab-t') && !document.querySelector('.eqp-ab-fo .eqp-attente'), null, { timeout: 60000 });
  await p.waitForTimeout(400);
}
/** LA MAQUETTE, dans la page : la question sous la période, ses deux réponses (.choice-pill du design system), et la
 *  phrase du salaire garanti qui suit la réponse. `rep` : 'oui' | 'non'. */
async function question(p, r, du, rep) {
  await p.addStyleTag({ content: `.eqp-ab-mm{flex:1 1 100%;display:flex;align-items:center;gap:8px;margin-top:2px;font-size:12.5px;color:var(--ink)}
    .eqp-ab-mm span{margin-right:4px}.eqp-ab-mm .choice-pill{padding:6px 14px}.eqp-ab-mm .choice-pill.is-on{padding:5px 13px}` });
  await p.evaluate(([txt, rep]) => {
    const q = document.querySelector('.eqp-ab-fo .eqp-ab-q'), per = q.querySelector('.eqp-ab-per'), sg = q.querySelector('.eqp-ab-sg');
    const l = document.createElement('div'); l.className = 'eqp-ab-mm'; l.setAttribute('role', 'radiogroup'); l.setAttribute('aria-label', txt.q);
    const b = (k, t) => `<button type="button" class="choice-pill${rep === k ? ' is-on' : ''}" role="radio" aria-checked="${rep === k}">${t}</button>`;
    l.innerHTML = `<span>${txt.q}</span>${b('oui', 'Oui')}${b('non', 'Non')}`;
    per.after(l);
    // La phrase d'aujourd'hui (« Suite de la maladie commencée le … ») ne vaut que pour un certificat collé : remplacée.
    const i = sg.innerHTML.indexOf(' <b>Suite de la maladie');
    sg.innerHTML = (i < 0 ? sg.innerHTML : sg.innerHTML.slice(0, i)) + ' ' + txt[rep];
  }, [{ q: `Même maladie que du ${jjmm(r.du)} au ${jjmm(r.au)} ?`,
    oui: `<b>Suite de la maladie du ${jjmm(r.du)} au ${jjmm(r.au)}</b> : le ${nomJour(du)} est son ${r.deja + 1}e jour, le salaire garanti continue.`,
    non: `<b>Autre maladie</b> : un nouveau salaire garanti commence le ${nomJour(du)}.` }, rep]);
  await p.waitForTimeout(200);
}
const nomJour = s => ['dim', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam'][jour(s).getUTCDay()] + ' ' + (+s.slice(8, 10));
/** Ce que dit la fenêtre : chaque jour (le libellé, le coût) et le total. */
const lu = p => p.evaluate(() => ({
  jours: [...document.querySelectorAll('.eqp-ab-fo .eqp-ab-t tbody tr')].map(tr => [...tr.children].slice(0, 5).map((td, i) => i === 1 ? '' : td.innerText.replace(/\s+/g, ' ').trim()).filter(Boolean).join(' · ')),
  total: document.querySelector('.eqp-ab-fo .eqp-fo-effs > div').innerText.replace(/\s+/g, ' ').trim(),
  carte: document.querySelector('.eqp-ab-fo .eqp-ab-m.on .prix').innerText.replace(/\s+/g, ' ').trim(),
  note: document.querySelector('.eqp-ab-fo .eqp-ab-sg').innerText.replace(/\s+/g, ' ').trim() }));
/** La fenêtre entière, ou seulement du haut de la période au bas des effets (`serre`, pour le cas 2). */
async function photo(p, nom, serre) {
  await p.waitForTimeout(300);
  const f = path.join(OUT, nom + '.png');
  if (!serre) { await p.locator('.eqp-ab-fo').screenshot({ path: f }); }
  else {
    const c = await p.evaluate(() => { const r = s => (s ? document.querySelector('.eqp-ab-fo ' + s) : document.querySelector('.eqp-ab-fo')).getBoundingClientRect(), w = r(''), a = r('.eqp-ab-q'), z = r('.eqp-fo-effs');
      return { x: w.x, y: a.y - 14, width: w.width, height: z.bottom + 14 - (a.y - 14) }; });
    await p.screenshot({ path: f, clip: c });
  }
  console.log('✓', nom);
}

/** Les images allégées (une palette de 256 couleurs, sans tramage : le rendu ne change pas à l'œil). Demande python3 et
 *  Pillow ; sans eux, les images restent telles quelles. */
function alleger(noms) {
  const py = 'import sys\nfrom PIL import Image\nfor f in sys.argv[1:]:\n    Image.open(f).convert("RGB").quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE).save(f, optimize=True)\n';
  try { require('child_process').execFileSync('python3', ['-c', py, ...noms.map(n => path.join(OUT, n))], { stdio: 'pipe' }); console.log('✓ images allégées'); }
  catch (e) { console.log('images non allégées (python3 et Pillow absents)'); }
}

/** Un bloc de texte sobre, rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur) {
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13.5px/1.6 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${esc(titre)}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}

/** La planche : des rangées de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur * 2}px}
    h2{font-size:17px;font-weight:650;margin:6px 0 12px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => typeof l === 'string' ? `<h2>${l}</h2>` : `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: r.largeur * r.colonnes + 24 * (r.colonnes - 1) + 64, height: 600 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(400);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie); await ctx.close();
}

/** ETAPE=code : la décision codée, le cas 1, au banc. */
async function etapeCode(b) {
  const c = CAS[0];
  await propre();
  await api('POST', '/dashboard/equipe/absence', { shop: SHOP, employe: EMP, du: c.avant[0], au: c.avant[1], motif: 'maladie', certificat: true, remplacements: [] });
  const p = await page(b, { oui: null });
  await fenetre(p, c.du, c.au);
  const bouton = () => p.evaluate(() => { const x = document.querySelector('.eqp-ab-fo [data-eqp-ab-ok]'); return { off: x.disabled, txt: x.innerText.trim() }; });
  const sans = Object.assign(await lu(p), { question: await p.locator('.eqp-ab-fo .eqp-ab-mm').innerText(), bouton: await bouton(),
    erreur: await p.evaluate(() => (document.querySelector('.eqp-ab-fo .eqp-fo-err') || {}).innerText || '') });
  await photo(p, 'code-sans-reponse');
  await p.click('.eqp-ab-fo [data-eqp-ab-mm="oui"]'); await p.waitForTimeout(200);
  const oui = Object.assign(await lu(p), { bouton: await bouton() });
  await photo(p, 'code');
  await p.click('.eqp-ab-fo [data-eqp-ab-mm="non"]'); await p.waitForTimeout(200);
  const non = await lu(p);
  await photo(p, 'code-non');
  // Le serveur : sans réponse, 422 ; puis « Oui » posé par le bouton de la fenêtre, relu au planning.
  const r422 = await fetch(BASE + '/api/cockpit/dashboard/equipe/absence', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-TFB-Jeton': JETON },
    body: JSON.stringify({ shop: SHOP, employe: EMP, du: c.du, au: c.au, motif: 'maladie', certificat: true, remplacements: [] }) });
  const j422 = await r422.json().catch(() => ({}));
  await p.click('.eqp-ab-fo [data-eqp-ab-mm="oui"]'); await p.waitForTimeout(200);
  await p.click('.eqp-ab-fo [data-eqp-ab-ok]');
  await p.waitForFunction(() => !document.querySelector('.eqp-ab-fo'), null, { timeout: 60000 });
  const P = await planning(c.du, 5), lignes = P.jours.flatMap(J => (J.absences || []).filter(a => a.employe === EMP).map(a => [a.date, a.jour, a.memeMaladie]));
  console.log(JSON.stringify({ sans, oui, non, refus: [r422.status, j422.error], pose: lignes, erreursPage: p.err }, null, 1));
  await p.context().close();
  await propre();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  // La part du magasin d'un jour de maladie, TELLE QUE L'ÉCRAN LA CALCULE AUJOURD'HUI : absPart, lu dans equipe.js.
  const src = fs.readFileSync(path.join(RACINE, 'panel/public/dashboard/equipe.js'), 'utf8');
  const absPart = new Function(/const ABS_GARANTI = \d+;/.exec(src)[0] + /const absPart = .+;/.exec(src)[0] + 'return absPart;')();
  if (process.env.ETAPE === 'code') { await etapeCode(b); alleger(['code.png', 'code-non.png', 'code-sans-reponse.png']); await b.close(); return; }
  const etat = { oui: null }, erreurs = [], R = [];
  for (const [i, c] of CAS.entries()) {
    await propre();
    const pose = await api('POST', '/dashboard/equipe/absence', { shop: SHOP, employe: EMP, du: c.avant[0], au: c.avant[1], motif: 'maladie', certificat: true, remplacements: [] });
    const n = ecart(c.au, c.du) + 1, P = await planning(c.du, n), e = P.employes.find(x => x.id === EMP);
    // Ce que le serveur d'aujourd'hui en dit : aucune suite (la maladie d'avant n'est pas collée).
    const suiteAuj = (P.suites || {})[EMP] || null;
    const periodes = (await planning(plus(c.du, -30), 30)).jours.flatMap(J => (J.absences || []).filter(a => a.employe === EMP && a.motif === 'maladie').map(a => [a.du, a.au]));
    const r = rechute([...new Map(periodes.map(x => [x.join(), x])).values()], c.du);
    if (!r) { throw new Error(c.nom + ' : la règle ne voit pas de rechute'); }
    const sv = P.jours.flatMap(J => J.services.filter(s => s.employe === EMP).map(s => ({ date: J.date, h: (new Date('2000-01-01T' + s.a) - new Date('2000-01-01T' + s.de)) / 36e5 })));
    const cout = deja => sv.reduce((t, s) => t + s.h * e.taux * absPart(e.statut, 'maladie', deja + ecart(s.date, c.du) + 1), 0);
    const calc = { nom: c.nom, posee: pose.absences, statut: e.statut, services: sv.length, heures: sv.reduce((t, s) => t + s.h, 0), parJour: sv[0].h * e.taux, suiteAuj, r,
      auj: cout(0), oui: cout(r.deja), non: cout(0), rangs: [r.deja + ecart(sv[0].date, c.du) + 1, r.deja + ecart(sv[sv.length - 1].date, c.du) + 1] };
    R.push(calc);

    // AVANT : le vrai écran, le code d'aujourd'hui.
    etat.oui = null;
    let p = await page(b, etat);
    await fenetre(p, c.du, c.au);
    calc.ecranAuj = await lu(p);
    await photo(p, i ? 'cas2-avant' : 'avant', !!i);
    if (!i) {
      // APRÈS « Non » : les chiffres d'aujourd'hui, la question répondue « Non ».
      await question(p, r, c.du, 'non');
      await photo(p, 'apres-non');
    }
    erreurs.push(...p.err); await p.context().close();
    // APRÈS « Oui » : le planning réécrit, la question répondue « Oui ».
    etat.oui = { du: c.du, r };
    p = await page(b, etat);
    await fenetre(p, c.du, c.au);
    calc.ecranOui = await lu(p);
    await question(p, r, c.du, 'oui');
    await photo(p, i ? 'cas2-apres' : 'apres', !!i);
    erreurs.push(...p.err); await p.context().close();
  }
  await propre();   // la base de TEST est laissée sans les maladies des deux cas
  console.log(JSON.stringify(R, null, 1));

  const tot = t => t.replace(/^.*?(\d[\d  ]* €).*$/, '$1');
  const li = (quoi, jours, somme, cl, suite) => '  ' + quoi.padEnd(35) + jours.padEnd(15) + `<span class="${cl}">${eur(somme).padStart(9)}</span>   ` + suite + '\n';
  const l = c => `<b>${c.nom === 'cas 1' ? 'Cas 1' : 'Cas 2'}</b> · maladie du ${jjmm(c.r.du)} au ${jjmm(c.r.au)} (${c.r.deja} jours), rechute : ${c.services} services de ${String(c.heures / c.services).replace('.', ',')} h\n`
    + li('aujourd’hui (aucune question)', `jours 1 à ${c.rangs[1] - c.r.deja}`, c.auj, 'ko', 'à l’écran : ' + tot(c.ecranAuj.total))
    + li('proposé, « Oui » (la suite)', `jours ${c.rangs[0]} à ${c.rangs[1]}`, c.oui, 'ok', 'à l’écran : ' + tot(c.ecranOui.total))
    + li('proposé, « Non » (autre maladie)', `jours 1 à ${c.rangs[1] - c.r.deja}`, c.non, '', 'comme aujourd’hui');
  await texte(b, 'calcul', 'Les deux cas du rapport, recalculés (ouvrier·ère, 8 h par jour, ' + eur(R[0].parJour) + ' par jour : 100 % les jours 1 à 7, 85,88 % les jours 8 à 14, 25,88 % ensuite)',
    R.map(l).join('\n') + '\n<span class="g">La part de chaque jour est celle de l’écran d’aujourd’hui (absPart, equipe.js). « Oui » compte les jours d’incapacité déjà pris :\nle premier jour de la rechute est le suivant. Ce compte reste à confirmer par le secrétariat social.</span>', 1120);

  await planche(b, {
    titre: '05 · Mon équipe › Absence ou congé : la rechute d’une maladie dans les 14 jours',
    question: 'Aujourd’hui, seul un certificat collé au précédent est une suite : après quelques jours de reprise, la fenêtre rouvre un salaire garanti entier. Proposé : la fenêtre demande « Même maladie que du … au … ? ». Oui : le salaire garanti continue où il s’était arrêté. Non : il recommence, comme aujourd’hui. Camille (fictive), ouvrière : malade du 07 au 09/12, de nouveau du 16 au 20/12.',
    largeur: 1120, colonnes: 2,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'aucune question ; les 5 services à 100 % : ' + tot(R[0].ecranAuj.total), f: 'avant.png' },
        { t: 'Proposé · « Oui »', s: 'le mer 16 est son 4e jour ; le dim 20, son 8e, passe à 85,88 % : ' + tot(R[0].ecranOui.total), f: 'apres.png' }],
      [{ t: 'Proposé · « Non »', s: 'une autre maladie : un nouveau salaire garanti, les chiffres d’aujourd’hui', f: 'apres-non.png' },
        { t: 'Les deux cas, au centime', s: 'recalculés avec la part de l’écran d’aujourd’hui et la règle proposée', f: 'calcul.png' }],
      'Cas 2 · malade du 07 au 20/12 (14 jours), de nouveau du 28/12 au 03/01',
      [{ t: 'Aujourd’hui', s: 'les 6 services à 100 % : ' + tot(R[1].ecranAuj.total), f: 'cas2-avant.png' },
        { t: 'Proposé · « Oui »', s: 'jours 15 à 21, à 25,88 % : ' + tot(R[1].ecranOui.total), f: 'cas2-apres.png' }],
    ],
  }, 'planche.png');
  alleger(['avant.png', 'apres.png', 'apres-non.png', 'cas2-avant.png', 'cas2-apres.png', 'calcul.png', 'planche.png']);
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
