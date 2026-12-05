/* Décision 24 de l'audit complet : la preuve des lots codés (05/12/2026). Pour chaque écran du lot, deux captures du
 * MÊME dashboard : l'avant sert à la page dashboard.css et global.css du commit donné (AVANT), l'après ceux de l'arbre ;
 * Playwright les sert à la place (`route`), rien d'autre ne change. Les deux captures sont comparées point par point.
 *   lot 1 : 0 point différent attendu partout, sauf sous les deux voiles (#db-pd, #db-pmc), passés à --veil.
 *   lot 2 : les b à ΔE ≤ 2 et l'ombre de l'étiquette d'un agent changent un peu ; la planche du lot (planche-lot2.png)
 *           montre les b agrandis et, à part, ceux à ΔE > 2 laissés pour Sam avec leur jeton proposé.
 * Données : la fausse API du tournage (panel/tools/videos/mock.js, « Magasin démo », 19/11/2026), plus, pour l'Assistant,
 * une équipe d'agents fictive (six humeurs) et un budget bas. Rien ne sort de 127.0.0.1.
 *   $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site>
 *   AVANT=<commit> SITE=http://127.0.0.1:8780 OUT=<dossier des captures> node …/capturer-lots.cjs 1|2
 * Écrit comparaison-lot<N>.json à côté de lui (et planche-lot2.png pour le lot 2) ; les captures vont dans OUT. */
'use strict';
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { RACINE } = require('./relever.cjs');
const { regles, deltaE } = require('./css.cjs');
const mock = require(path.join(RACINE, 'panel/tools/videos/mock.js'));
const LOT = process.argv[2], SITE = process.env.SITE || 'http://127.0.0.1:8780', AVANT = process.env.AVANT, OUT = process.env.OUT;
if (!/^[12]$/.test(LOT) || !AVANT || !OUT) { throw new Error('usage : AVANT=<commit> OUT=<dossier> node capturer-lots.cjs 1|2'); }
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(SITE)) { throw new Error('le site sur 127.0.0.1'); }
fs.mkdirSync(OUT, { recursive: true });
const DASH = 'panel/public/dashboard/dashboard.css', GLOBAL = 'shared/public/assets/ds/global.css';
const git = f => execFileSync('git', ['-C', RACINE, 'show', AVANT + ':' + f], { encoding: 'utf8', maxBuffer: 64e6 });
const FEUILLES = { avant: { dash: git(DASH), global: git(GLOBAL) }, apres: { dash: fs.readFileSync(path.join(RACINE, DASH), 'utf8'), global: fs.readFileSync(path.join(RACINE, GLOBAL), 'utf8') } };

/* L'équipe fictive de l'Assistant : six agents, une humeur chacun (1 à 5, et la grise du réseau). */
const METIERS = [['assistant-direction', 'MET-21', 'Assistant de direction'], ['specialiste-marketing', 'MET-22', 'Spécialiste marketing'], ['controle-qualite', 'MET-23', 'Contrôle qualité'],
  ['recruteur', 'MET-24', 'Recruteur'], ['directeur-financier', 'MET-25', 'Directeur financier'], ['community-manager', 'MET-26', 'Community manager']];
const HUMEURS = [[5, 'H5-pas-content-du-tout', 'pas content du tout'], [4, 'H4-pas-content', 'pas content'], [3, 'H3-neutre', 'neutre'], [2, 'H2-content', 'content'], [1, 'H1-tres-content', 'très content'], [3, 'H3-neutre', 'neutre', 'reseau']];
const EQUIPE = { magasin: 'Magasin démo', troop: true, luLe: '15:40', actif: false, agents: METIERS.map(([id, code, nom], i) => ({ id, nom, fonction: nom, rapport: false, portee: HUMEURS[i][3] || 'magasin',
  humeur: HUMEURS[i][0], humeurNom: HUMEURS[i][2], phrase: 'Exemple fictif pour la capture', mesureA: '15:00', aFaire: [], questions: [],
  portrait: `/trooper/metiers/trooper_M04-direction_${code}_${id}_${HUMEURS[i][1]}.svg` })) };

/** Les écrans d'un lot : la vue, ce qu'on attend, les gestes. `fenetre` : une capture de l'écran (la fenêtre ouverte et son voile). */
const ECRANS = {
  1: [
    { nom: 'produits', vue: 'produits', attendre: '.pd-tuiles [data-pdg]' },
    { nom: 'produits-categorie', vue: 'produits', attendre: '.pd-tuiles [data-pdg]', fenetre: true, gestes: async p => { await p.click('.pd-tuiles [data-pdg]'); await p.waitForSelector('#db-pd .pd-prods [data-pdp]'); await p.click('#db-pd .pd-prods [data-pdp]'); await p.waitForSelector('#db-pd .pd-ddb'); } },
    { nom: 'concurrence', vue: 'concurrence' },
    { nom: 'concurrence-cougnou', vue: 'concurrence', gestes: async p => { await p.click('[data-bmf="cougnou"]'); } },
    { nom: 'fidelite', vue: 'fidelite' },
    { nom: 'fidelite-cartes', vue: 'fidelite', gestes: async p => { await p.click('[data-fdong="c"]'); } },
    { nom: 'fidelite-carte', vue: 'fidelite', gestes: async p => { await p.click('[data-fdong="c"]'); await p.waitForTimeout(600); const c = await p.$('[data-fdcarte]'); if (c) { await c.click(); } } },
    { nom: 'promotions', vue: 'promos' },
    { nom: 'promotions-coefficient', vue: 'promos', fenetre: true, gestes: async p => { await p.click('.pm-coefb.ko'); await p.waitForSelector('#db-pmc .fi-modale'); } },
    { nom: 'frais', vue: 'frais' },
    { nom: 'primes', vue: 'primes' },
    { nom: 'primes-annee', vue: 'primes', gestes: async p => { await p.click('[data-prvue="annee"]'); } },
    { nom: 'temps-morts', vue: 'morts' },
  ],
  2: [
    { nom: 'assistant', vue: 'assistant', attendre: '.ag-c' },
    { nom: 'assistant-survol', vue: 'assistant', attendre: '.ag-c', fenetre: true, gestes: async p => { await p.hover('.ag-c:nth-child(3)'); await p.waitForTimeout(400); } },
    { nom: 'assistant-choisi', vue: 'assistant', attendre: '.ag-c', gestes: async p => { await p.click('.ag-c:nth-child(4)'); await p.mouse.move(700, 4); } },
    { nom: 'assistant-fenetre', vue: 'semaine', fenetre: true, gestes: async p => { await p.click('.db-btn-ia'); await p.waitForSelector('.ia-voile'); } },
    { nom: 'rail-recherche', vue: 'semaine', fenetre: true, gestes: async p => { await p.fill('.db-rq input', 'pro'); await p.waitForSelector('.db-rq-res .sidebar__item.rq-1'); await p.evaluate(() => document.activeElement && document.activeElement.blur()); } },
    { nom: 'operationnel', vue: 'ops' },
    { nom: 'semaine', vue: 'semaine' },
    { nom: 'mois', vue: 'mois' },
    { nom: 'annee', vue: 'annee' },
    { nom: 'reclamations', vue: 'reclamation' },
    { nom: 'reclamations-hors', vue: 'reclamation', gestes: async p => { const b = await p.$('[data-rcong="hors"], .rc-ong [data-v="hors"]'); if (b) { await b.click(); } } },
  ],
};

async function ouvrir(b, cote, ecran, extra) {
  const { ctx } = await mock.nouveauContexte(b, { viewport: { width: 1280, height: 900 }, dsf: 2, ctx: { serviceWorkers: 'block' } });
  await ctx.addInitScript(() => { localStorage.setItem('db.tutoVu', '1'); });
  await ctx.route('**/*', r => { const u = r.request().url(); return /^http:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => r.fulfill({ json: EQUIPE }));
  if (extra && extra.budgetBas) { await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: { lu: true, mois: '2026-11', moisNom: 'novembre', budget: 500, depense: 430, reste: 70, pct: 86, epuise: false, revient: '1ᵉʳ décembre', detail: { questions: 180, textes: 120, pub: 130 } } })); }
  const F = (extra && extra.feuilles) || FEUILLES[cote], servi = {};
  await ctx.route('**/dashboard/dashboard.css*', async r => { const rep = await r.fetch(); servi.dash = true; return r.fulfill({ response: rep, body: F.dash }); });
  await ctx.route('**/assets/ds/global.css*', async r => { const rep = await r.fetch(); servi.global = true; return r.fulfill({ response: rep, body: F.global }); });
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${mock.DEMO.shop}&vue=${ecran.vue}&date=${mock.DEMO.date}`, { waitUntil: 'networkidle' });
  if (ecran.attendre) { await p.waitForSelector(ecran.attendre, { timeout: 60000 }); }
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(900);
  await p.mouse.move(700, 4);
  if (ecran.gestes) { await ecran.gestes(p); await p.waitForTimeout(700); }
  if (!servi.dash || !servi.global) { throw new Error('les feuilles n’ont pas été servies : ' + ecran.nom); }
  return p;
}
async function capturer(p, fichier, ecran) {
  await p.screenshot({ path: path.join(OUT, fichier), fullPage: !ecran.fenetre });
}
/** Deux PNG comparés point par point (décodés dans une page) : les points qui diffèrent, le plus grand écart d'un canal. */
async function comparer(b, f1, f2) {
  const a = fs.readFileSync(path.join(OUT, f1)), c = fs.readFileSync(path.join(OUT, f2));
  if (a.equals(c)) { return { points: 0, octets_identiques: true }; }
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const r = await p.evaluate(async ([x, y]) => {
    const lire = async u => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, i.width, i.height); };
    const A = await lire(x), B = await lire(y); if (A.width !== B.width || A.height !== B.height) { return { points: -1, tailles: [A.width, A.height, B.width, B.height] }; }
    let d = 0, max = 0, x0 = 1e9, y0 = 1e9, x1 = -1, y1 = -1;
    for (let i = 0; i < A.data.length; i += 4) { const m = Math.max(Math.abs(A.data[i] - B.data[i]), Math.abs(A.data[i + 1] - B.data[i + 1]), Math.abs(A.data[i + 2] - B.data[i + 2]), Math.abs(A.data[i + 3] - B.data[i + 3]));
      if (m) { d++; if (m > max) { max = m; } const px = (i / 4) % A.width, py = Math.floor(i / 4 / A.width); x0 = Math.min(x0, px); y0 = Math.min(y0, py); x1 = Math.max(x1, px); y1 = Math.max(y1, py); } }
    return { points: d, total: A.width * A.height, ecart_max_canal: max, zone: d ? [x0, y0, x1, y1] : null };
  }, ['data:image/png;base64,' + a.toString('base64'), 'data:image/png;base64,' + c.toString('base64')]);
  await ctx.close();
  return Object.assign(r, { octets_identiques: false });
}
/** Les sélecteurs dont une déclaration change entre l'avant et l'après (les règles sont dans le même ordre). */
function changees() {
  const A = regles(FEUILLES.avant.dash), Z = regles(FEUILLES.apres.dash);
  if (A.length !== Z.length) { throw new Error('dashboard.css : pas le même nombre de règles'); }
  const L = [];
  A.forEach((r, i) => r.decls.forEach((d, j) => { const z = Z[i].decls[j]; if (!z || z.val !== d.val) { L.push({ ligne: z ? z.ligne : r.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: z ? z.val : null }); } }));
  return L;
}
const touches = (p, sels) => p.evaluate(L => L.map(s => { if (s === ':root') { return 1; } try { return document.querySelectorAll(s.replace(/::?[a-z-]+(\([^)]*\))?/gi, m => /^:(hover|focus|focus-visible|focus-within|active|:before|:after|:placeholder|:-webkit-scrollbar[\w-]*|before|after|placeholder)/i.test(m) ? '' : m)).length; } catch (e) { return -1; } }), sels);

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const C = changees(), sels = [...new Set(C.map(c => c.selecteur))], vus = {}, res = [], err = [];
  for (const e of ECRANS[LOT]) {
    for (const cote of ['avant', 'apres']) {
      const p = await ouvrir(b, cote, e); await capturer(p, `${e.nom}-${cote}.png`, e);
      if (cote === 'apres') { (await touches(p, sels)).forEach((n, i) => { vus[sels[i]] = Math.max(vus[sels[i]] || 0, n); }); }
      err.push(...p.err.map(x => e.nom + ' : ' + x)); await p.context().close();
    }
    const d = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres.png`);
    // Lot 1 : sous une fenêtre, le voile seul change. La preuve : l'après, le voile remis à son ancienne valeur, égale l'avant.
    if (LOT === '1' && e.fenetre) {
      const sansVoile = { dash: FEUILLES.apres.dash.replace(/(fi-voile\{[^}]*background:)var\(--veil\)/g, '$1rgba(34,30,26,.48)'), global: FEUILLES.apres.global };
      const p = await ouvrir(b, 'apres', e, { feuilles: sansVoile }); await capturer(p, `${e.nom}-apres-sans-voile.png`, e); await p.context().close();
      d.sans_le_voile = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres-sans-voile.png`);
      console.log('  (le voile remis à rgba(34,30,26,.48) :', d.sans_le_voile.octets_identiques ? 'identiques à l’octet)' : d.sans_le_voile.points + ' points diffèrent)');
    }
    res.push(Object.assign({ ecran: e.nom, vue: e.vue }, d));
    console.log(e.nom.padEnd(24), d.octets_identiques ? 'identiques à l’octet' : `${d.points} points diffèrent sur ${d.total} (écart d’un canal : ${d.ecart_max_canal} / 255 au plus ; zone ${JSON.stringify(d.zone)})`);
  }
  const sortie = { lot: +LOT, avant: AVANT, site: 'site assemblé, fausse API du tournage (Magasin démo, ' + mock.DEMO.date + ')', captures: '1280 × 900, échelle 2',
    declarations_changees: C.length, ecrans: res,
    regles_touchees: sels.map(s => ({ selecteur: s, elements_a_l_ecran: vus[s] || 0 })), erreurs_de_page: err };
  if (LOT === '2') { sortie.planche = await planche(b); }
  fs.writeFileSync(path.join(__dirname, `comparaison-lot${LOT}.json`), JSON.stringify(sortie, null, 1) + '\n');
  console.log(`règles changées à l’écran : ${sels.filter(s => vus[s] > 0).length} sur ${sels.length}`);
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });

/* ---- La planche du lot 2 ------------------------------------------------------------------------------------------ */
const hex = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16)).concat(1);
const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
/** Les b à ΔE > 2 laissés pour Sam : la valeur, le jeton proposé, où, et l'écran où on peut les voir (s'il y en a un au banc). */
const LAISSES = [
  { sel: '.jb.bas .b i', prop: 'background', v: '#E39A1F', j: '--lev-xp', jv: '#f59e0b', dE: null, ou: 'Assistant IA : la jauge du budget IA, quand il en reste peu', ecran: { vue: 'assistant', attendre: '.ag-c', budgetBas: true, zone: '.jb' }, note: 'le jeton le plus proche identifie le levier XP : --prize (or, attention) serait le rôle, à ΔE 13' },
  { sel: '.ag-p.ag-h4', prop: '--ag-o', v: '#E39A1F', j: '--lev-xp', jv: '#f59e0b', ou: 'Assistant IA : l’ombre sous les pieds d’un agent « pas content »', ecran: { vue: 'assistant', attendre: '.ag-c', zone: '.ag-c:nth-child(2)', marge: 10 }, note: 'même valeur ; même remarque de rôle' },
  { sel: '.db-valoc:hover,.db-valoc.ouv', prop: 'background', v: '#fdf6e3', j: '--prize-soft', jv: '#F6E7CE', ou: 'commun : la valeur du magasin ouverte (pas à l’écran du banc)' },
  { sel: '.db-tui.or', prop: 'background', v: '#fdf6e3', j: '--prize-soft', jv: '#F6E7CE', ou: 'Semaine, Mois : la tuile « or » (pas à l’écran du banc)' },
  { sel: '.db-bt.msg .pri i.info', prop: 'background', v: '#e8eef8', j: '--chart-goal-soft', jv: '#DEEAF3', ou: 'Opérationnel : la priorité « info » d’un message (pas à l’écran du banc)', note: 'jeton d’identification (zone d’objectif d’un graphique)' },
  { sel: '.rc-photos .ph', prop: 'background', v: '#2a2622', j: '--ink', jv: '#1c1a17', ou: 'Réclamations : le fond d’une photo prise (pas à l’écran du banc)' },
  { sel: '.rc-vign a', prop: 'background', v: '#2a2622', j: '--ink', jv: '#1c1a17', ou: 'Réclamations : le fond d’une vignette de photo (pas à l’écran du banc)' },
  { sel: '.rc-direct .pied button[data-photo]', prop: 'color', v: '#111', j: '--ink', jv: '#1c1a17', ou: 'Réclamations : le bouton photo sur l’image de la caméra' },
  { sel: '.rc-direct .pied button.on', prop: 'color', v: '#111', j: '--ink', jv: '#1c1a17', ou: 'Réclamations : le bouton allumé sur l’image de la caméra (fond jaune)' },
  { sel: '.lv-c.m', prop: 'background', v: 'rgba(192,24,43,.1)', j: 'rgba(163, 32, 20, 0.1)', jv: null, compose: [[192, 24, 43], [163, 32, 20], 0.1], ou: 'Semaine, Mois : un levier « mauvais » (pas à l’écran du banc)', note: 'une transparence presque --stop ; le texte est déjà --stop' },
];
/** Les b à ΔE ≤ 2 codés : montrés agrandis, avant / après. */
const CODES = [
  { nom: 'rail-recherche', titre: 'La recherche du rail (commun)', zone: '.db-rq', zoneBas: '.db-rq-res .sidebar__item.rq-1', lignes: [['bordure du champ', '#e3ddd5', '--line', '#e6e0d8'], ['fond de la ligne trouvée', '#f6efe9', '--total-line', '#F8F4EE']] },
  { nom: 'operationnel', titre: 'La jauge d’un message (Opérationnel)', zone: '.db-bt .jg', marge: 14, lignes: [['milieu du dégradé', '#e9e2d8', '--chip', '#EDE7DE']] },
  { nom: 'annee', titre: 'Le rythme du plan (Année)', zone: '.db-rit', marge: 10, lignes: [['un pas à venir', '#e9e2d8', '--chip', '#EDE7DE']] },
  { nom: 'assistant', titre: 'L’ombre d’un agent « neutre » (Assistant IA)', zone: '.ag-c:nth-child(3)', marge: 8, lignes: [['ombre sous les pieds', '#B9B3A9', '--faint', '#B8B2A8']] },
];
async function decouper(b, f, sortie, boite) {
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const data = await p.evaluate(async ([u, r]) => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = r.width; k.height = r.height; k.getContext('2d').drawImage(i, r.x, r.y, r.width, r.height, 0, 0, r.width, r.height); return k.toDataURL('image/png'); }, [img(f), boite]);
  fs.writeFileSync(path.join(OUT, sortie), Buffer.from(data.split(',')[1], 'base64')); await ctx.close();
}
async function boiteDe(b, e, cote) {
  const p = await ouvrir(b, cote, ECRANS[2].find(x => x.nom === e.nom));
  const r = await p.evaluate(([s, s2, m]) => { const a = document.querySelector(s).getBoundingClientRect(), z = s2 ? document.querySelector(s2).getBoundingClientRect() : a;
    return { x: Math.max(0, Math.round(a.left + scrollX) - m), y: Math.max(0, Math.round(a.top + scrollY) - m), width: Math.round(Math.max(a.right, z.right) - a.left) + 2 * m, height: Math.round(z.bottom - a.top) + 2 * m }; }, [e.zone, e.zoneBas || null, e.marge || 6]);
  await p.screenshot({ path: path.join(OUT, `planche-${e.nom}-${cote}.png`), clip: r, fullPage: true }); await p.context().close();
}
async function planche(b) {
  for (const e of CODES) { for (const cote of ['avant', 'apres']) { await boiteDe(b, e, cote); } }
  // Les b laissés qui se voient au banc : l'écran d'aujourd'hui et le même avec le jeton proposé (servi à la page, rien d'écrit).
  for (const l of LAISSES) {
    l.dE = l.compose ? deltaE(l.compose[0].map(v => Math.round(l.compose[2] * v + (1 - l.compose[2]) * 255)).concat(1), l.compose[1].map(v => Math.round(l.compose[2] * v + (1 - l.compose[2]) * 255)).concat(1))
      : deltaE(hex(l.v.length === 4 ? '#' + l.v.slice(1).split('').map(c => c + c).join('') : l.v), hex(l.jv));
    if (!l.ecran) { continue; }
    const regle = `${l.sel}{${l.prop}:${l.compose ? l.j : 'var(' + l.j + ')'}}`;
    l.nom = 'laisse-' + l.sel.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '');
    for (const [cote, F] of [['avant', FEUILLES.apres], ['propose', { dash: FEUILLES.apres.dash + '\n' + regle + '\n', global: FEUILLES.apres.global }]]) {
      const p = await ouvrir(b, 'apres', { vue: l.ecran.vue, attendre: l.ecran.attendre }, { feuilles: F, budgetBas: l.ecran.budgetBas });
      const r = await p.evaluate(([s, m]) => { const a = document.querySelector(s).getBoundingClientRect(); return { x: Math.max(0, Math.round(a.left) - m), y: Math.max(0, Math.round(a.top) - m), width: Math.round(a.width) + 2 * m, height: Math.round(a.height) + 2 * m }; }, [l.ecran.zone, l.ecran.marge || 6]);
      await p.screenshot({ path: path.join(OUT, `${l.nom}-${cote}.png`), clip: r }); await p.context().close();
    }
  }
  const W = 560, pt = n => String(Math.round(n * 10) / 10).replace('.', ',');
  const ligneCode = e => `<div class="r"><div class="c"><p class="t">Aujourd’hui · ${esc(e.titre)}</p><img src="${img(`planche-${e.nom}-avant.png`)}">${e.lignes.map(l => `<p class="v"><i style="background:${l[1]}"></i><code>${l[1]}</code> ${esc(l[0])}</p>`).join('')}</div>
    <div class="c"><p class="t">Codé · au jeton</p><img src="${img(`planche-${e.nom}-apres.png`)}">${e.lignes.map(l => `<p class="v"><i style="background:${l[3]}"></i><code>var(${l[2]})</code> ΔE ${pt(deltaE(hex(l[1]), hex(l[3])))}</p>`).join('')}</div></div>`;
  const ligneLaisse = l => `<tr><td><div class="a"><i style="background:${l.v}"></i><i style="background:${l.jv || 'rgba(163,32,20,.1)'}"></i></div></td><td><code>${esc(l.v)}</code> → <code>${esc(l.compose ? l.j : 'var(' + l.j + ')')}</code></td><td>ΔE ${pt(l.dE)}</td><td>${esc(l.ou)}${l.note ? `<br><span class="n">${esc(l.note)}</span>` : ''}</td></tr>
    ${l.nom ? `<tr><td colspan="4"><div class="r2"><div><p class="t">Aujourd’hui</p><img src="${img(l.nom + '-avant.png')}"></div><div><p class="t">Proposé</p><img src="${img(l.nom + '-propose.png')}"></div></div></td></tr>` : ''}`;
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 26px 28px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b;width:${W * 2 + 22}px}
    h1{font-size:22px;margin:0 0 4px} h2{font-size:18px;margin:26px 0 4px} .q{color:#555;margin:0 0 16px}
    .r{display:flex;gap:22px;margin-bottom:20px;align-items:flex-start} .c{flex:0 0 auto;width:${W}px}
    .t{font-weight:650;font-size:15px;margin:0 0 6px} .v{margin:6px 0 0;font-size:14px} code{font:13px ui-monospace,Menlo,Consolas,monospace}
    .c img{display:block;width:${W}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}
    .v i{display:inline-block;width:40px;height:16px;vertical-align:-3px;margin-right:8px;border:1px solid #bbb}
    table{border-collapse:collapse;width:100%;background:#fff;border-radius:6px} td{padding:8px 10px;vertical-align:middle;border-top:1px solid #e6e0d8;font-size:14px}
    .a{width:150px;height:34px;display:flex} .a i{flex:1} .n{color:#777;font-size:13px}
    .r2{display:flex;gap:22px} .r2 img{display:block;max-width:${W - 20}px;border:1px solid #cfc8c0;border-radius:6px}</style>
    <h1>24 · Lot 2 : Assistant IA, commun, Semaine / Mois / Année, Réclamations</h1>
    <p class="q">Codé : les couleurs égales à un jeton, les teintes du design system et les presque jetons à ΔE ≤ 2 (ci-dessous, agrandis 2 fois). À trancher : ${LAISSES.length} valeurs à ΔE > 2, laissées.</p>
    ${CODES.map(ligneCode).join('')}
    <h2>À trancher : ${LAISSES.length} valeurs à ΔE > 2, laissées en dur</h2>
    <p class="q">À gauche la valeur d’aujourd’hui, à droite le jeton proposé, sans filet entre les deux.</p>
    <table>${LAISSES.map(ligneLaisse).join('')}</table>`;
  const ctx = await b.newContext({ viewport: { width: W * 2 + 74, height: 400 }, deviceScaleFactor: 2 }); const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(__dirname, 'planche-lot2.png'), fullPage: true }); await ctx.close();
  console.log('✓ planche-lot2.png');
  return { codes_agrandis: CODES.map(e => ({ ou: e.titre, valeurs: e.lignes.map(l => ({ role: l[0], avant: l[1], apres: 'var(' + l[2] + ')', deltaE: +deltaE(hex(l[1]), hex(l[3])).toFixed(1) })) })),
    laisses_pour_sam: LAISSES.map(l => ({ selecteur: l.sel, propriete: l.prop, valeur: l.v, propose: l.compose ? l.j : 'var(' + l.j + ')', deltaE: +l.dE.toFixed(1), ou: l.ou, note: l.note, capture: !!l.nom })) };
}
