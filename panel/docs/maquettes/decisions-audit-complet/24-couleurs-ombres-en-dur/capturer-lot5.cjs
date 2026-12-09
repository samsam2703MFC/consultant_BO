/* Décision 24 de l'audit complet, lot 5 : le téléphone (cadre, mur, journée), 09/12/2026. Même méthode que le lot 4
 * (capturer-lots.cjs) : pour chaque écran, deux captures du MÊME dashboard, l'avant servi avec dashboard.css et global.css
 * du commit AVANT, l'après avec ceux de l'arbre (Playwright les sert à la place, `route`) ; comparées point par point.
 * Au format téléphone : l'appareil nommé de Playwright (APPAREIL, « iPhone 13 » par défaut), son échelle à lui.
 * L'en-tête du téléphone passe de son ombre portée à un filet (`0 1px 0 var(--line)`, décidé par Sam) : chaque écran
 * change donc en haut. La preuve : l'après, l'ombre remise, ne diffère plus de l'avant que par les b de l'écran.
 * La planche (planche-lot5.png, ou -a / -b… au-delà de 7 000 points de haut) : l'en-tête agrandi, les écrans avant /
 * après, les b codés agrandis, puis les b laissés (ΔE > 2) avec le jeton proposé servi à la page (rien n'est écrit) et
 * la recommandation, et les couleurs gardées (identification). Une valeur qu'aucun écran du banc ne montre est posée à
 * la main sur un élément du banc (dit dans le titre).
 * Données : la fausse API du tournage (panel/tools/videos/mock.js, « Magasin démo », 19/11/2026). Rien ne sort de 127.0.0.1.
 *   $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site>
 *   AVANT=<commit> SITE=http://127.0.0.1:8780 OUT=<dossier des captures> node …/capturer-lot5.cjs
 * Écrit comparaison-lot5.json et planche-lot5*.png à côté de lui ; les captures vont dans OUT. */
'use strict';
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { RACINE } = require('./relever.cjs');
const { regles, deltaE, couleurs } = require('./css.cjs');
const mock = require(path.join(RACINE, 'panel/tools/videos/mock.js'));
const SITE = process.env.SITE || 'http://127.0.0.1:8780', AVANT = process.env.AVANT, OUT = process.env.OUT, APPAREIL = process.env.APPAREIL || 'iPhone 13';
if (!AVANT || !OUT) { throw new Error('usage : AVANT=<commit> OUT=<dossier> node capturer-lot5.cjs'); }
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(SITE)) { throw new Error('le site sur 127.0.0.1'); }
if (!pw.devices[APPAREIL]) { throw new Error('appareil inconnu : ' + APPAREIL); }
fs.mkdirSync(OUT, { recursive: true });
const DASH = 'panel/public/dashboard/dashboard.css', GLOBAL = 'shared/public/assets/ds/global.css';
const git = f => execFileSync('git', ['-C', RACINE, 'show', AVANT + ':' + f], { encoding: 'utf8', maxBuffer: 64e6 });
const FEUILLES = { avant: { dash: git(DASH), global: git(GLOBAL) }, apres: { dash: fs.readFileSync(path.join(RACINE, DASH), 'utf8'), global: fs.readFileSync(path.join(RACINE, GLOBAL), 'utf8') } };
const OMBRE = '0 8px 10px -12px rgba(34,30,26,.35)', FILET = '0 1px 0 var(--line)';
if (!FEUILLES.avant.dash.includes('box-shadow:' + OMBRE) || !FEUILLES.apres.dash.includes('box-shadow:' + FILET)) { throw new Error('l’en-tête : ombre (avant) / filet (après) introuvables'); }
/** L'après, l'ombre de l'en-tête remise : il ne doit plus différer de l'avant que par les b de l'écran. */
const SANS_FILET = { dash: FEUILLES.apres.dash.replace(/(\.mb-hd\{[^}]*box-shadow:)0 1px 0 var\(--line\)/, '$1' + OMBRE), global: FEUILLES.apres.global };
if (SANS_FILET.dash === FEUILLES.apres.dash) { throw new Error('l’ombre n’a pas pu être remise'); }

const REVUE = { par: 'Thomas D.', statut: 'encours', reponses: {} };
/** Les écrans du téléphone : les six onglets, le feuillet « Plus », le rang du réseau ouvert, la revue en cours (le point
 *  rouge sur son rond), l'en-tête sur une page défilée. `fenetre` : la capture de l'écran visible, sinon la page entière. */
const ECRANS = [
  { nom: 'tel-operationnel', titre: 'Opérationnel', vue: 'ops' },
  { nom: 'tel-exploitation', titre: 'Exploitation', vue: 'jour', q: '&mo=exp' },
  { nom: 'tel-controle', titre: 'Contrôle', vue: 'jour', q: '&mo=ctrl' },
  { nom: 'tel-taches', titre: 'Tâches', vue: 'taches' },
  { nom: 'tel-semaine', titre: 'Semaine', vue: 'semaine' },
  { nom: 'tel-semaine-reseau', titre: 'Semaine, le rang du réseau ouvert', vue: 'semaine', gestes: async p => { await p.click('[data-rgdrop]'); await p.waitForSelector('.mb-cl .jg'); } },
  { nom: 'tel-primes', titre: 'Primes', vue: 'primes' },
  { nom: 'tel-plus', titre: 'Le feuillet « Plus » (et son voile)', vue: 'ops', fenetre: true, gestes: async p => { await p.click('.mb-ic-plus'); await p.waitForSelector('.mbp-voile'); } },
  { nom: 'tel-revue', titre: 'La revue du soir en cours : le point sur son rond', vue: 'ops', fenetre: true, revue: REVUE, attendre: '.mb-ic.rv-ic.pt' },
  { nom: 'tel-entete', titre: 'L’en-tête sur une page défilée', vue: 'ops', fenetre: true, gestes: async p => { await p.evaluate(() => scrollTo(0, 760)); } },
];

async function ouvrir(b, F, ecran) {
  const { ctx } = await mock.nouveauContexte(b, { ctx: Object.assign({ serviceWorkers: 'block' }, pw.devices[APPAREIL]) });
  await ctx.addInitScript(() => { localStorage.setItem('db.tutoVu', '1'); });
  await ctx.route('**/*', r => { const u = r.request().url(); return /^http:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  const servi = {};
  await ctx.route('**/dashboard/dashboard.css*', async r => { const rep = await r.fetch(); servi.dash = true; return r.fulfill({ response: rep, body: F.dash }); });
  await ctx.route('**/assets/ds/global.css*', async r => { const rep = await r.fetch(); servi.global = true; return r.fulfill({ response: rep, body: F.global }); });
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  if (ecran.revue) {   // l'instance que mock.js vient de charger (son état) : la revue en cours
    const soir = require(path.join(RACINE, 'panel/tools/videos/mocks/11_barre_soir.js'));
    soir('POST', '/__film/soir', null, { revue: ecran.revue }); await soir.prioritaires(p);
  }
  await p.goto(`${SITE}/dashboard/?shop=${mock.DEMO.shop}&vue=${ecran.vue}&date=${mock.DEMO.date}${ecran.q || ''}`, { waitUntil: 'networkidle' });
  await p.waitForSelector(ecran.attendre || '.ma-tabs', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(1800);
  if (ecran.gestes) { await ecran.gestes(p); await p.waitForTimeout(800); }
  if (!servi.dash || !servi.global) { throw new Error('les feuilles n’ont pas été servies : ' + ecran.nom); }
  return p;
}
/** La page entière se prend du haut (un geste peut l'avoir défilée : l'en-tête collant serait dessiné au milieu). */
const capturer = async (p, f, e) => { if (!e.fenetre) { await p.evaluate(() => scrollTo(0, 0)); await p.waitForTimeout(200); } await p.screenshot({ path: path.join(OUT, f), fullPage: !e.fenetre }); };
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
/** Les déclarations qui changent entre l'avant et l'après (les règles sont dans le même ordre). */
function changees() {
  const A = regles(FEUILLES.avant.dash), Z = regles(FEUILLES.apres.dash);
  if (A.length !== Z.length) { throw new Error('dashboard.css : pas le même nombre de règles avant et après'); }
  const L = [];
  A.forEach((r, i) => { const z = Z[i]; if (z.sel !== r.sel) { throw new Error('règles déplacées : ' + r.sel); } r.decls.forEach((d, k) => { const y = z.decls[k]; if (!y || y.val !== d.val) { L.push({ ligne: y ? y.ligne : z.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: y ? y.val : null }); } }); });
  return L;
}
const touches = (p, sels) => p.evaluate(L => L.map(s => { try { return document.querySelectorAll(s.replace(/::?[a-z-]+(\([^)]*\))?/gi, m => /^:(hover|focus|active|:before|:after|before|after)/i.test(m) ? '' : m)).length; } catch (e) { return -1; } }), sels);
const taillePng = f => { const t = fs.readFileSync(f); return [t.readUInt32BE(16), t.readUInt32BE(20)]; };
async function decouper(b, f, sortie, r) {
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const data = await p.evaluate(async ([u, r]) => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = r.width; k.height = r.height; k.getContext('2d').drawImage(i, r.x, r.y, r.width, r.height, 0, 0, r.width, r.height); return k.toDataURL('image/png'); }, ['data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64'), r]);
  fs.writeFileSync(path.join(OUT, sortie), Buffer.from(data.split(',')[1], 'base64')); await ctx.close();
}

/* ---- Ce que la planche montre ------------------------------------------------------------------------------------ */
const jeton = n => { const m = FEUILLES.apres.global.match(new RegExp('\\s' + n.replace(/-/g, '\\-') + ':\\s*([^;]+);')); if (!m) { throw new Error('jeton inconnu : ' + n); } return m[1].trim(); };
const val = j => /^--/.test(j) ? jeton(j) : j, nomJ = j => /^--/.test(j) ? 'var(' + j + ')' : j;
const surBlanc = t => { const c = couleurs(t)[0].rgba; return c[3] < 1 ? c.slice(0, 3).map(v => Math.round(c[3] * v + (1 - c[3]) * 255)).concat(1) : c; };
const dE = (v, j) => deltaE(surBlanc(v), surBlanc(val(j)));
/** La couleur d'une pastille de la planche : posée sur blanc (une transparence se lirait sur le fond gris de la planche). */
const aff = t => 'rgb(' + surBlanc(val(t)).slice(0, 3).join(',') + ')';
const pt = n => String(Math.round(n * 10) / 10).replace('.', ',');
const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
/** L'en-tête agrandi : le haut de l'écran sur une page défilée. */
const ENTETE = { ecran: 'tel-entete', hauteur: 150 };
/** Les b codés (ΔE ≤ 2, et le point de la revue, décidé), agrandis : l'écran, la zone, [rôle, avant, jeton]. */
const CODES5 = [
  { ecran: 'tel-semaine', titre: 'Semaine : le verdict du héros (« en avance »)', zone: '.ma-hero .top', marge: 8, lignes: [['fond du verdict atteint', '#e9f2ec', '--green-soft']] },
  { ecran: 'tel-semaine', titre: 'Semaine : une tuile à surveiller (Matière)', zone: '.ma-t.o', marge: 8, lignes: [['fond de la tuile', '#fdf9f2', '--paper']] },
  { ecran: 'tel-semaine-reseau', titre: 'Semaine : la jauge du rang dans le réseau', zone: '.mb-clg', marge: 8, lignes: [['milieu du dégradé (la piste)', '#e9e2d8', '--chip']] },
  { ecran: 'tel-revue', titre: 'La revue du soir en cours : le point sur son rond (décidé : le rouge de la revue → --stop)', zone: '.mb-hd .l1', marge: 4, lignes: [['le point', '#C0182B', '--stop']] },
];
/** Les b à ΔE > 2 laissés pour Sam : la valeur, le jeton proposé, où, la recommandation ; `ecran` + `regles` : la capture
 *  « proposé » (le jeton servi à la page, rien n'est écrit) ; `prep` : la classe posée à la main quand le banc ne la montre pas. */
const LAISSES5 = [
  { v: '#F5E3E5', j: '--accent-soft-2', ou: 'L’onglet ouvert de la barre du bas (tous les écrans)', autre: ['--stop-soft', 'plus proche (ΔE 3,1), mais c’est le fond de l’arrêt'],
    reco: 'au jeton --accent-soft-2 : l’onglet ouvert est une sélection, le rôle du fond de l’entrée active du rail ; le rose devient un bordeaux très pâle', regles: ['.ma-tabs button.on i{background:var(--accent-soft-2)}'], ecran: { nom: 'tel-operationnel', zone: '.ma-tabs', marge: 2 } },
  { v: '#F0DCB8', j: '--prize-soft', ou: 'Le bord d’une tuile à surveiller (Semaine : Matière, Poubelle)', reco: 'au jeton --prize-soft : le fond d’avertissement du système, celui du verdict « à surveiller » ; le bord s’éclaircit un peu',
    regles: ['.ma-t.o{border-color:var(--prize-soft)}'], ecran: { nom: 'tel-semaine', zone: '.ma-g', marge: 4 } },
  { v: '#DDD5CA', fois: 2, j: '--chip', ou: 'La journée : la barre d’une personne qui a fini (Opérationnel) ; la légende (règle sans doute morte)', autre: ['--line', 'plus proche (ΔE 2,8), mais c’est le jeton des filets'],
    reco: 'au jeton --chip, la piste neutre du système, avec le texte à --muted (ligne suivante) : la barre s’éclaircit, le nom reste lisible',
    regles: ['.jm-l i.fini{background:var(--chip);color:var(--muted)}'], ecran: { nom: 'tel-operationnel', zone: '.jm-z', marge: 6 } },
  { v: '#6F675E', j: '--muted', ou: 'La journée : le nom d’une personne qui a fini (dans la capture précédente)', reco: 'au jeton --muted, comme la même valeur au bureau (lot 4, fiche de stock)' },
  { v: '#F0C9CF', j: '--chart-prev', ou: 'Le bord d’une tuile à reprendre (pas à l’écran du banc : la classe .r posée à la main sur la tuile Matière, Semaine)',
    reco: 'gardé : --chart-prev est réservé aux graphiques et --stop-soft est loin (ΔE 8,2) ; il va avec son fond #FDF5F6, un rose sans jeton, gardé lui aussi',
    prep: () => { const t = document.querySelector('.ma-t.o'); t.classList.remove('o'); t.classList.add('r'); }, regles: ['.ma-t.r{border-color:var(--chart-prev)}'], ecran: { nom: 'tel-semaine', zone: '.ma-g', marge: 4 } },
  { v: '#D9D3C9', j: '--line', ou: 'Semaine : la barre d’un jour sans verdict (pas à l’écran du banc : la classe du lundi retirée à la main)', autre: ['--chip', 'ΔE 4,6'],
    reco: 'gardé : un gris de graphique ; --line est le jeton des filets, pas d’un fond (même choix que #E6DED3 au lot 4)',
    prep: () => { const i = document.querySelector('.ma-wk i'); i.className = ''; }, regles: ['.ma-wk i{background:var(--line)}'], ecran: { nom: 'tel-semaine', zone: '.ma-wk', marge: 30 } },
  { v: '#D9CFC3', j: '--line', ou: 'Les petites barres d’une tuile (heure par heure, jours de la semaine ; pas à l’écran du banc : le héros les a remplacées)', autre: ['--chip', 'ΔE 5,7'],
    reco: 'gardé, comme la ligne précédente (un gris de graphique) ; la règle est peut-être morte' },
];
/** Les b à ΔE ≤ 2 non codés : le jeton n'a pas le rôle. */
const ROLES5 = [['rgba(34,34,34,.07)', '--row-line', 'Contrôle / Semaine : une case vide du damier (le gris des filets à 7 %)', 'le jeton d’un filet entre deux lignes, pour un fond']];
/** Les couleurs gardées (identification, sans jeton) : notées dans PERMISES. */
const GARDEES5 = [
  ['#D98A0B', 5, 'l’orange du feu « à surveiller » (points, barres, damier, semaine, légende)', '--prize, l’or, est à ΔE 9,6 ; --lev-xp (6,6) est le levier XP'],
  ['rgba(34,34,34,.18)', 1, 'le point neutre (« rien ou en cours ») des tuiles, des onglets, de la légende', 'le gris des filets du système à 18 %'],
  ['#1F5F8B', 1, 'le CA pro en bleu, au téléphone', 'le pro en bleu du bureau, montré à Sam au lot 4 (→ --canal-pro) : à faire avec lui'],
  ['#E5B6BC', 1, 'le bout rose de la jauge du rang', 'le même qu’à Semaine, Mois'], ['#BFDCC6', 1, 'le bout vert de la jauge du rang', 'le même qu’à Semaine, Mois'],
  ['#FDF5F6', 1, 'le fond d’une tuile à reprendre', 'un rose pâle, d’une autre teinte que --table-head'],
  ['#E8B9C2', 1, 'les hachures roses du jour en cours (Semaine)', 'avec --chart-real ; --chart-prev est à ΔE 8,5'],
  ['#CFC7BB', 1, 'le pointillé d’un jour à venir (Semaine)', '--faint est à ΔE 5,7'],
  ['#3B3631', 5, 'la journée : une personne qui arrive, les cuissons', 'un gris sans jeton (ΔE 9,2 de --ink), le même qu’à l’Opérationnel'],
  ['#5F6F86', 2, 'la journée : une personne au planning d’un autre jour', 'un bleu-gris sans jeton'],
];

async function capturerLaisse(b, l, cote) {
  const e = ECRANS.find(x => x.nom === l.ecran.nom);
  const F = cote === 'avant' ? FEUILLES.apres : { dash: FEUILLES.apres.dash + '\n' + l.regles.join('\n') + '\n', global: FEUILLES.apres.global };
  const p = await ouvrir(b, F, e);
  if (l.prep) { await p.evaluate(l.prep); await p.waitForTimeout(200); }
  await zone(p, l.ecran, path.join(OUT, `${l.nom}-${cote}.png`)); await p.context().close();
}
/** Une zone de l'écran : l'élément ramené au milieu, sa boîte et la marge (coordonnées de l'écran visible). */
async function zone(p, z, fichier) {
  await p.$eval(z.zone, el => el.scrollIntoView({ block: 'center' }));
  await p.waitForTimeout(150);
  const r = await p.evaluate(([s, m]) => { const a = document.querySelector(s).getBoundingClientRect(); const x = Math.max(0, Math.round(a.left) - m), y = Math.max(0, Math.round(a.top) - m);
    return { x, y, width: Math.min(innerWidth, Math.round(a.right) + m) - x, height: Math.min(innerHeight, Math.round(a.bottom) + m) - y }; }, [z.zone, z.marge || 6]);
  await p.screenshot({ path: fichier, clip: r });
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const C = changees(), sels = [...new Set(C.map(c => c.selecteur))], vus = {}, res = [], err = [];
  for (const e of ECRANS) {
    for (const [cote, F] of [['avant', FEUILLES.avant], ['apres', FEUILLES.apres], ['apres-sans-filet', SANS_FILET]]) {
      const p = await ouvrir(b, F, e); await capturer(p, `${e.nom}-${cote}.png`, e);
      if (cote === 'apres') { (await touches(p, sels)).forEach((n, i) => { vus[sels[i]] = Math.max(vus[sels[i]] || 0, n); }); }
      err.push(...p.err.map(x => e.nom + ' : ' + x)); await p.context().close();
    }
    const d = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres.png`);
    d.sans_le_filet = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres-sans-filet.png`);
    res.push(Object.assign({ ecran: e.nom, vue: e.vue + (e.q || ''), capture: e.fenetre ? 'l’écran visible' : 'la page entière' }, d));
    console.log(e.nom.padEnd(20), d.octets_identiques ? 'identiques à l’octet' : `${d.points} points (${d.ecart_max_canal} / 255 au plus)`, '· l’ombre remise :',
      d.sans_le_filet.octets_identiques ? 'identiques à l’octet' : `${d.sans_le_filet.points} points (${d.sans_le_filet.ecart_max_canal} / 255 au plus, zone ${JSON.stringify(d.sans_le_filet.zone)})`);
  }
  const planche = await faire(b, res);
  const d = pw.devices[APPAREIL];
  fs.writeFileSync(path.join(__dirname, 'comparaison-lot5.json'), JSON.stringify({ lot: 5, avant: AVANT, site: 'site assemblé, fausse API du tournage (Magasin démo, ' + mock.DEMO.date + ')',
    captures: `${APPAREIL} de Playwright (${d.viewport.width} × ${d.viewport.height}, échelle ${d.deviceScaleFactor}, tactile)`, entete: { avant: 'box-shadow: ' + OMBRE, apres: 'box-shadow: ' + FILET },
    declarations_changees: C.length, changees: C, ecrans: res, regles_touchees: sels.map(s => ({ selecteur: s, elements_a_l_ecran: vus[s] || 0 })), erreurs_de_page: err, planche }, null, 1) + '\n');
  console.log(`règles changées à l’écran : ${sels.filter(s => vus[s] > 0).length} sur ${sels.length}`);
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });

async function faire(b, res) {
  const HAUT = 7000, W = 262;
  // L'en-tête : le haut de l'écran défilé, avant / après.
  const [lw] = taillePng(path.join(OUT, 'tel-entete-avant.png')), k = lw / pw.devices[APPAREIL].viewport.width;
  for (const cote of ['avant', 'apres']) { await decouper(b, `tel-entete-${cote}.png`, `planche5-entete-${cote}.png`, { x: 0, y: 0, width: lw, height: Math.round(ENTETE.hauteur * k) }); }
  // Les écrans : le haut de la page, jusqu'au bas de ce qui change (l'ombre remise), au plus 1 900 points.
  const ecrans = [];
  for (const e of ECRANS.filter(x => x.nom !== 'tel-entete')) {
    const r = res.find(x => x.ecran === e.nom), [w, h] = taillePng(path.join(OUT, `${e.nom}-avant.png`));
    const bas = r.sans_le_filet.zone ? r.sans_le_filet.zone[3] + 60 * k : 0, haut = Math.min(h, Math.max(Math.round(560 * k), Math.round(bas)), 1900);
    for (const cote of ['avant', 'apres']) { await decouper(b, `${e.nom}-${cote}.png`, `planche5-${e.nom}-${cote}.png`, { x: 0, y: 0, width: w, height: haut }); }
    ecrans.push({ e, r, coupe: haut < h });
  }
  // Les b codés agrandis, puis les laissés (aujourd'hui / proposé).
  for (const [i, c] of CODES5.entries()) {
    c.nom = 'planche5-code-' + i;
    for (const [cote, F] of [['avant', FEUILLES.avant], ['apres', FEUILLES.apres]]) { const p = await ouvrir(b, F, ECRANS.find(x => x.nom === c.ecran)); await zone(p, c, path.join(OUT, `${c.nom}-${cote}.png`)); await p.context().close(); }
  }
  for (const l of LAISSES5) { l.dE = dE(l.v, l.j); if (!l.ecran) { continue; } l.nom = 'planche5-laisse-' + l.v.replace(/[^a-z0-9]/gi, ''); for (const cote of ['avant', 'propose']) { await capturerLaisse(b, l, cote); } }

  const im = (f, cls) => `<img class="${cls || ''}" src="${img(f)}">`;
  const blocs = [];
  const identiques = res.filter(x => x.sans_le_filet.octets_identiques).map(x => x.ecran.replace(/^tel-/, ''));
  blocs.push(`<p class="q">Codé : 13 valeurs (2 égales à un jeton, 6 teintes du design system dont le voile, 4 presque jetons, le point rouge de la revue) et l’ombre de l’en-tête, devenue un filet.
    L’ombre remise, l’après égale l’avant à l’octet pour : ${esc(identiques.join(', '))}. Captures : ${esc(APPAREIL)} (Playwright).</p>`);
  blocs.push(`<h2>L’en-tête : l’ombre devient un filet</h2><div class="r"><div class="c2"><p class="t">Avant · ombre portée</p>${im('planche5-entete-avant.png', 'en')}<p class="v"><code>box-shadow: ${esc(OMBRE)}</code></p></div>
    <div class="c2"><p class="t">Après · filet</p>${im('planche5-entete-apres.png', 'en')}<p class="v"><code>box-shadow: ${esc(FILET)}</code> (§7.13)</p></div></div>`);
  blocs.push('<h2>Les écrans : avant à gauche, après à droite</h2>');
  for (let i = 0; i < ecrans.length; i += 2) {
    blocs.push(`<div class="r">${ecrans.slice(i, i + 2).map(({ e, r, coupe }) => `<div class="p"><p class="t">${esc(e.titre)}</p><p class="n">${r.points} points, ${r.ecart_max_canal} / 255 au plus ; l’ombre remise : ${r.sans_le_filet.octets_identiques ? 'identiques' : r.sans_le_filet.points + ' points'}${coupe ? ' · le haut de la page' : ''}</p>
      <div class="r1"><div>${im(`planche5-${e.nom}-avant.png`, 'tel')}<p class="n">Avant</p></div><div>${im(`planche5-${e.nom}-apres.png`, 'tel')}<p class="n">Après</p></div></div></div>`).join('')}</div>`);
  }
  blocs.push('<h2>Les b codés, agrandis</h2>');
  for (const c of CODES5) {
    blocs.push(`<div class="r"><div class="c2"><p class="t">Avant · ${esc(c.titre)}</p>${im(c.nom + '-avant.png', 'z')}${c.lignes.map(l => `<p class="v"><i style="background:${aff(l[1])}"></i><code>${l[1]}</code> ${esc(l[0])}</p>`).join('')}</div>
      <div class="c2"><p class="t">Après · au jeton</p>${im(c.nom + '-apres.png', 'z')}${c.lignes.map(l => `<p class="v"><i style="background:${aff(l[2])}"></i><code>var(${l[2]})</code> ΔE ${pt(dE(l[1], l[2]))}</p>`).join('')}</div></div>`);
  }
  blocs.push(`<p class="q">Rendu inchangé (même valeur) : le fond du rond « Plus » ouvert (--accent-soft), le voile du feuillet (--veil), les filets du mur (--pill-line ×4), l’or d’un chiffre à surveiller (--prize), le rouge des hachures du jour en cours (--chart-real).</p>`);
  const ligne = l => `<table><tr><td><div class="a"><i style="background:${aff(l.v)}"></i><i style="background:${aff(l.j)}"></i></div></td><td><code>${esc(l.v)}</code>${l.fois ? ' ×' + l.fois : ''} → <code>${esc(nomJ(l.j))}</code></td><td>ΔE ${pt(l.dE)}${l.autre ? `<br><span class="n">${esc(l.autre[0])} : ${esc(l.autre[1])}</span>` : ''}</td><td>${esc(l.ou)}<br><b>Recommandé :</b> ${esc(l.reco)}</td></tr>
    ${l.nom ? `<tr><td colspan="4"><div class="r2"><div><p class="t">Aujourd’hui</p>${im(l.nom + '-avant.png')}</div><div><p class="t">Proposé</p>${im(l.nom + '-propose.png')}</div></div></td></tr>` : ''}</table>`;
  blocs.push(`<h2>À trancher : ${LAISSES5.length} valeurs (${LAISSES5.reduce((a, l) => a + (l.fois || 1), 0)} endroits) à ΔE &gt; 2, laissées en dur</h2><p class="q">À gauche la valeur d’aujourd’hui, à droite le jeton proposé ; « Proposé » : le jeton servi à la page, rien n’est écrit.</p>`);
  LAISSES5.forEach(l => blocs.push(ligne(l)));
  blocs.push(`<h2>Presque un jeton (ΔE ≤ 2), gardé : le jeton n’a pas le rôle</h2><table>${ROLES5.map(([v, j, ou, pq]) => `<tr><td><div class="a"><i style="background:${aff(v)}"></i><i style="background:${aff(j)}"></i></div></td><td><code>${esc(v)}</code> ≈ <code>${j}</code></td><td>ΔE ${pt(dE(v, j))}</td><td>${esc(ou)}<br><span class="n">${esc(pq)}</span></td></tr>`).join('')}</table>`);
  blocs.push(`<h2>Gardées : des couleurs d’identification, sans jeton (PERMISES)</h2><table>${GARDEES5.map(([v, n, ou, pq]) => `<tr><td><div class="a"><i style="background:${aff(v)}"></i></div></td><td><code>${esc(v)}</code>${n > 1 ? ' ×' + n : ''}</td><td>gardée</td><td>${esc(ou)}<br><span class="n">${esc(pq)}</span></td></tr>`).join('')}</table>`);
  const style = `<style>
    body{margin:0;padding:24px 26px 28px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b;width:${W * 4 + 3 * 22 + 30}px}
    h1{font-size:22px;margin:0 0 4px} h2{font-size:18px;margin:22px 0 6px} .q{color:#555;margin:0 0 14px}
    .r{display:flex;gap:22px;margin-bottom:18px;align-items:flex-start} .p{flex:0 0 auto;width:${W * 2 + 14}px} .r1{display:flex;gap:14px} .r1>div{width:${W}px}
    .c2{flex:0 0 auto;width:${W * 2 + 14}px} .t{font-weight:650;font-size:15px;margin:0 0 4px} .v{margin:6px 0 0;font-size:14px} code{font:13px ui-monospace,Menlo,Consolas,monospace}
    img{display:block;border:1px solid #cfc8c0;border-radius:6px;background:#fff} img.tel{width:${W}px} img.en{width:${W * 2 + 14}px} img.z{max-width:${W * 2 + 14}px;max-height:300px}
    .v i{display:inline-block;width:40px;height:16px;vertical-align:-3px;margin-right:8px;border:1px solid #bbb}
    table{border-collapse:collapse;width:100%;background:#fff;table-layout:fixed;margin-bottom:6px} td{padding:8px 10px;vertical-align:middle;border-top:1px solid #e6e0d8;font-size:14px}
    td:nth-child(1){width:150px} td:nth-child(2){width:250px} td:nth-child(3){width:190px}
    .a{width:150px;height:34px;display:flex} .a i{flex:1} .n{color:#777;font-size:13px;margin:2px 0 4px}
    .r2{display:flex;gap:22px} .r2>div{flex:1;min-width:0} .r2 img{max-width:100%;max-height:360px}</style>`;
  const titre = (l, N) => `<h1>24 · Lot 5 : le téléphone${N > 1 ? ` (${l} / ${N})` : ''}</h1>`;
  const ctx = await b.newContext({ viewport: { width: W * 4 + 3 * 22 + 82, height: 400 }, deviceScaleFactor: 2 }); const p = await ctx.newPage();
  await p.setContent(`<!doctype html><meta charset="utf-8">${style}${titre('a', 2)}${blocs.map(x => `<div class="blk">${x}</div>`).join('')}`); await p.waitForTimeout(300);
  const h = await p.$$eval('.blk', L => L.map(x => x.getBoundingClientRect().height)), tete = await p.$eval('h1', x => x.getBoundingClientRect().bottom) + 4, limite = HAUT / 2 - tete - 200;
  const pages = []; let cur = [], tot = 0;
  h.forEach((v, i) => { if (v > limite) { throw new Error('un bloc de la planche dépasse 7 000 points : ' + i); }
    const suite = /^<h2>/.test(blocs[i]) && i + 1 < h.length ? h[i + 1] : 0;
    if (cur.length && tot + v + suite > limite) { pages.push(cur); cur = []; tot = 0; } cur.push(i); tot += v; });
  if (cur.length) { pages.push(cur); }
  fs.readdirSync(__dirname).filter(f => /^planche-lot5[a-z]?\.png$/.test(f)).forEach(f => fs.unlinkSync(path.join(__dirname, f)));
  const fichiers = [];
  for (const [i, L] of pages.entries()) {
    const lettre = 'abcdefgh'[i], f = pages.length > 1 ? `planche-lot5${lettre}.png` : 'planche-lot5.png';
    await p.setContent(`<!doctype html><meta charset="utf-8">${style}${titre(lettre, pages.length)}${L.map(k => `<div class="blk">${blocs[k]}</div>`).join('')}`); await p.waitForTimeout(300);
    await p.screenshot({ path: path.join(__dirname, f), fullPage: true });
    const [lw2, lh] = taillePng(path.join(__dirname, f)); if (lh > HAUT) { throw new Error(f + ' : ' + lh + ' points de haut'); }
    console.log(`✓ ${f} (${lw2} × ${lh})`); fichiers.push({ fichier: f, largeur: lw2, hauteur: lh });
  }
  await ctx.close();
  return { planches: fichiers,
    codes_agrandis: CODES5.map(c => ({ ou: c.titre, valeurs: c.lignes.map(l => ({ role: l[0], avant: l[1], apres: 'var(' + l[2] + ')', deltaE: +dE(l[1], l[2]).toFixed(2) })) })),
    laisses_pour_sam: LAISSES5.map(l => ({ valeur: l.v, fois: l.fois || 1, propose: nomJ(l.j), deltaE: +l.dE.toFixed(1), ou: l.ou, recommande: l.reco, capture: !!l.nom })),
    presque_jetons_gardes_pour_le_role: ROLES5.map(([v, j, ou, pq]) => ({ valeur: v, jeton: j, deltaE: +dE(v, j).toFixed(1), ou, pourquoi: pq })),
    gardees: GARDEES5.map(([v, n, ou, pq]) => ({ valeur: v, fois: n, ou, pourquoi: pq })) };
}
