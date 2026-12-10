/* Décision 24b de l'audit complet : la preuve du lot C (09/12/2026). Pour chaque écran, deux captures du MÊME dashboard :
 * l'avant sert à la page les feuilles du lot C (formation, seformer, tutos, barre, doc, api-index) et dashboard.css du
 * commit donné (AVANT), l'après celles de l'arbre ; Playwright les sert à la place (`route`), rien d'autre ne change. Les
 * deux captures sont comparées point par point (comme capturer-lots.cjs de la décision 24).
 *   - Les écrans : Formations et suivi (l'accueil et la méga-barre, la recherche et sa sélection, le lecteur en tiroir,
 *     le dossier, une formation ouverte, le survol de « la photo du jour », les manuels à feuilleter), les vidéos (le carré
 *     au survol, le lecteur, l'icône du titre au survol), la barre du haut (le survol de Rechercher, le panneau et un
 *     résultat, la bulle d'une micro-icône), la fenêtre « API », l'aperçu d'un document, et la journée au téléphone
 *     (les règles mortes .jm-leg, .jm-r, .jm-c, .jm-cl retirées de dashboard.css : rien ne doit bouger).
 *   - La planche (planche-lotC.png, coupée en -a / -b au-delà de 7 000 px de haut) : chaque écran avant / après, puis les
 *     zones qui changent agrandies, puis la valeur laissée pour Sam (aujourd'hui / proposé : le jeton servi à la page).
 * Données : la fausse API du tournage (panel/tools/videos/mock.js, « Magasin démo »), fictive. Rien ne sort de 127.0.0.1.
 *   $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site>
 *   AVANT=<commit> SITE=http://127.0.0.1:8760 OUT=<dossier des captures> node …/capturer-lotC.cjs
 * Écrit comparaison-lotC.json et planche-lotC*.png à côté de lui ; les captures vont dans OUT. */
'use strict';
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const D24 = path.join(__dirname, '../24-couleurs-ombres-en-dur');
const { RACINE } = require(path.join(D24, 'relever.cjs'));
const { regles } = require(path.join(D24, 'css.cjs'));
const mock = require(path.join(RACINE, 'panel/tools/videos/mock.js'));
const SITE = process.env.SITE || 'http://127.0.0.1:8760', AVANT = process.env.AVANT, OUT = process.env.OUT;
if (!AVANT || !OUT) { throw new Error('usage : AVANT=<commit> OUT=<dossier> node capturer-lotC.cjs'); }
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(SITE)) { throw new Error('le site sur 127.0.0.1'); }
fs.mkdirSync(OUT, { recursive: true });

/** Les feuilles servies depuis l'avant ou l'arbre : celles du lot C qui changent, et dashboard.css (les règles mortes). */
const NOMS = ['formation', 'seformer', 'tutos', 'barre', 'doc', 'api-index', 'dashboard'];
const git = f => execFileSync('git', ['-C', RACINE, 'show', AVANT + ':' + f], { encoding: 'utf8', maxBuffer: 64e6 });
const fichier = n => `panel/public/dashboard/${n}.css`;
const FEUILLES = { avant: {}, apres: {} };
NOMS.forEach(n => { FEUILLES.avant[n] = git(fichier(n)); FEUILLES.apres[n] = fs.readFileSync(path.join(RACINE, fichier(n)), 'utf8'); });

const ouvrirSf = async p => { await p.click('[data-sf-q]'); await p.keyboard.type('tourage'); await p.waitForSelector('.sf-l.sel'); await p.waitForTimeout(500); };
const ouvrirDossier = async p => { await p.click('.fs-mini'); await p.waitForSelector('.fs-l[data-fs-ouvrir="31"]'); await p.waitForTimeout(600); };
const ouvrirFormation = async p => { await ouvrirDossier(p); await p.click('.fs-l[data-fs-ouvrir="31"]'); await p.waitForSelector('.fs-photo'); await p.waitForTimeout(800); };
/** Les écrans : la vue, ce qu'on attend, les gestes. `fenetre` : la capture de l'écran visible (sinon la page entière). */
const ECRANS = [
  { nom: 'formation-accueil', titre: 'Formations et suivi : l’accueil, la méga-barre', vue: 'formation', attendre: '.sf-in' },
  { nom: 'seformer-recherche', titre: 'La méga-barre : une recherche, la ligne choisie (.sf-l.sel), le voile léger', vue: 'formation', attendre: '.sf-in', fenetre: true, gestes: ouvrirSf },
  { nom: 'seformer-lecteur', titre: 'Le lecteur en tiroir et son voile (.sf-ombre), les points critiques', vue: 'formation', attendre: '.sf-in', fenetre: true,
    gestes: async p => { await p.click('[data-sf-ex="doc:ouv-mag"]'); await p.waitForSelector('.sf-tir .sf-et'); await p.waitForTimeout(900); } },
  { nom: 'formation-dossier', titre: 'Le dossier de formation : étiquettes, états, « nouveau », le suivi de l’équipe', vue: 'formation', attendre: '.fs-mini', gestes: ouvrirDossier },
  { nom: 'formation-une', titre: 'Une formation ouverte : points critiques, photo du jour, qui la suit', vue: 'formation', attendre: '.fs-mini', gestes: ouvrirFormation },
  { nom: 'formation-ajout', titre: 'Une personne ajoutée : le message vert (.fs-flash.ok)', vue: 'formation', attendre: '.fs-mini',
    gestes: async p => { await ouvrirFormation(p); await p.click('[data-fs-personne]'); await p.keyboard.type('Lucie B.'); await p.click('[data-fs-ajout]'); await p.waitForTimeout(1200); } },
  { nom: 'formation-photo-survol', titre: '« La photo du jour » au survol (.db-btn.fs-photo:hover)', vue: 'formation', attendre: '.fs-mini', fenetre: true,
    gestes: async p => { await ouvrirFormation(p); await p.$eval('.fs-photo', e => e.scrollIntoView({ block: 'center' })); await p.hover('.fs-photo'); await p.waitForTimeout(400); } },
  { nom: 'formation-manuels', titre: 'Les manuels à feuilleter : le bord des couvertures (.fs-man-c)', vue: 'formation', attendre: '.fs-tabs',
    gestes: async p => { await p.click('[data-fs-onglet="manuels"]'); await p.waitForSelector('.fs-man-c'); await p.waitForTimeout(800); } },
  { nom: 'tutos-carre-survol', titre: 'Le carré des vidéos, du nouveau, au survol (.tu-carre.nv:hover)', vue: 'formation', attendre: '.tu-carre.nv', fenetre: true,
    gestes: async p => { await p.hover('.tu-carre.nv'); await p.waitForTimeout(400); } },
  { nom: 'tutos-lecteur', titre: 'Le lecteur des vidéos et son voile (.tu-voile)', vue: 'formation', attendre: '.tu-carre', fenetre: true,
    gestes: async p => { await p.click('.tu-carre'); await p.waitForSelector('.tu-voile .tu-fen'); await p.waitForTimeout(900); await p.evaluate(() => document.querySelectorAll('video').forEach(v => { v.pause(); v.removeAttribute('src'); v.load(); })); await p.waitForTimeout(300); } },
  { nom: 'tutos-titre-survol', titre: 'L’icône de la vidéo du titre au survol (.tu-titre:hover)', vue: 'formation', attendre: '.tu-titre', fenetre: true,
    gestes: async p => { await p.hover('.tu-titre'); await p.waitForTimeout(400); } },
  { nom: 'barre-survol', titre: 'La barre du haut : Rechercher au survol (.bar-b:hover), la bulle d’une micro-icône', vue: 'ops', attendre: '.bar-b', fenetre: true,
    gestes: async p => { await p.hover('.bar-e'); await p.waitForTimeout(300); await p.hover('.bar-b'); await p.waitForTimeout(300); const e = await p.$('.bar-e'); await e.hover(); await p.waitForTimeout(400); } },
  { nom: 'barre-recherche', titre: 'La barre du haut : le panneau, un résultat choisi (.bar-res.on), Rechercher ouvert (.bar-b.on)', vue: 'ops', attendre: '.bar-b', fenetre: true,
    gestes: async p => { await p.click('.bar-b'); await p.waitForSelector('.bar-pan input'); await p.keyboard.type('pro'); await p.waitForTimeout(900); await p.keyboard.press('ArrowDown'); await p.waitForTimeout(400); } },
  { nom: 'api', titre: 'La fenêtre « API » : le voile, un statut réussi (.api-s.ok)', vue: 'ops', attendre: '[data-apiouvrir]', fenetre: true,
    gestes: async p => { await p.click('#dash .db-avs [data-apiouvrir]'); await p.waitForSelector('.api-boite .api-t'); await p.waitForTimeout(900);
      // La durée mesurée d'un appel change d'une ouverture à l'autre : elle est posée à 40 ms des deux côtés (seul texte touché).
      await p.evaluate(() => document.querySelectorAll('.api-t td').forEach(td => { if (/^\d+ ms$/.test(td.textContent.trim())) { td.textContent = '40 ms'; } })); } },
  { nom: 'doc', titre: 'L’aperçu d’un document : son voile (.doc-voile)', vue: 'ops', attendre: '.bar-b', fenetre: true,
    gestes: async p => { await p.evaluate(() => window.DashDoc.ouvrir({ titre: 'Document fictif', err: 'Aperçu fictif du banc : aucun document n’est lu.' })); await p.waitForSelector('#db-doc .doc-modale'); await p.waitForTimeout(500); } },
  { nom: 'telephone-journee', titre: 'Au téléphone, l’Opérationnel et sa journée (.jm) : les règles mortes retirées', vue: 'ops', telephone: true, attendre: '.jm' },
];

async function ouvrir(b, cote, ecran, extra) {
  const tel = ecran.telephone ? pw.devices['iPhone 13'] : null;
  const { ctx } = await mock.nouveauContexte(b, tel ? { viewport: tel.viewport, dsf: tel.deviceScaleFactor, ctx: { serviceWorkers: 'block', isMobile: true, hasTouch: true, userAgent: tel.userAgent } }
    : { viewport: { width: 1280, height: 900 }, dsf: 2, ctx: { serviceWorkers: 'block' } });
  await ctx.addInitScript(() => { localStorage.setItem('db.tutoVu', '1'); });
  await ctx.route('**/*', r => { const u = r.request().url(); return /^http:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  const F = (extra && extra.feuilles) || FEUILLES[cote], servi = {};
  for (const n of NOMS) {
    await ctx.route(`**/dashboard/${n}.css*`, async r => { const rep = await r.fetch(); servi[n] = true; return r.fulfill({ response: rep, body: F[n] }); });
  }
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${mock.DEMO.shop}&vue=${ecran.vue}&date=${mock.DEMO.date}`, { waitUntil: 'networkidle' });
  if (ecran.attendre) { await p.waitForSelector(ecran.attendre, { timeout: 60000 }); }
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(900);
  if (!ecran.telephone) { await p.mouse.move(700, 4); }
  if (ecran.gestes) { await ecran.gestes(p); await p.waitForTimeout(600); }
  const manquent = NOMS.filter(n => !servi[n]); if (manquent.length) { throw new Error('feuilles pas servies (' + manquent.join(', ') + ') : ' + ecran.nom); }
  return p;
}
const capturer = (p, f, e) => p.screenshot({ path: path.join(OUT, f), fullPage: !e.fenetre });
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
/** Les déclarations qui changent entre l'avant et l'après, feuille par feuille (une règle retirée compte pour chacune de
 *  ses déclarations, `apres: null` ; la règle réécrite des cuissons, .jm-cl, compte comme une règle neuve). */
function changees() {
  const L = [];
  for (const n of NOMS) {
    const A = regles(FEUILLES.avant[n]), Z = regles(FEUILLES.apres[n]), cle = r => r.sel + '|' + (r.media || '');
    const zs = new Map(); Z.forEach(r => { const k = cle(r); if (!zs.has(k)) { zs.set(k, []); } zs.get(k).push(r); });
    const vus = new Set();
    A.forEach(r => {
      const z = (zs.get(cle(r)) || []).shift();
      if (!z) { r.decls.forEach(d => L.push({ feuille: n + '.css', ligne: r.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: null, regle_retiree: true })); return; }
      vus.add(z); r.decls.forEach((d, k) => { const y = z.decls[k]; if (!y || y.val !== d.val) { L.push({ feuille: n + '.css', ligne: y ? y.ligne : z.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: y ? y.val : null }); } });
    });
    Z.filter(z => !vus.has(z)).forEach(z => z.decls.forEach(d => L.push({ feuille: n + '.css', ligne: z.ligne, selecteur: z.sel, propriete: d.prop, avant: null, apres: d.val, regle_neuve: true })));
  }
  return L;
}
const sansEtat = s => s.replace(/::?[a-z-]+(\([^)]*\))?/gi, m => /^:(hover|focus|focus-visible|focus-within|active|:before|:after|:placeholder|:-webkit-scrollbar[\w-]*|before|after|placeholder)/i.test(m) ? '' : m);
const touches = (p, sels) => p.evaluate(L => L.map(s => { try { return document.querySelectorAll(s).length; } catch (e) { return -1; } }), sels.map(sansEtat));

/* ---- La planche ---------------------------------------------------------------------------------------------------- */
const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
/** Les zones agrandies : un écran, une zone, avant à gauche, après à droite. */
const ZONES = [
  { ecran: 'formation-manuels', zone: '.fs-man', marge: 8, titre: 'Le bord des couvertures (.fs-man-c) : rgba(0,0,0,.07) → l’encre à 7 %, rgba(28, 26, 23, 0.07) — ΔE 0,8 au plus sur les couvertures' },
];
/** La valeur laissée pour Sam : aujourd'hui / proposé (le jeton servi à la page, rien d'écrit). */
const LAISSES = [
  { ecran: 'formation-manuels', survol: '.fs-man-m:nth-child(2) .fs-man-c', zone: '.fs-man-m:nth-child(2) .fs-man-c', marge: 10,
    regle: '.fs-man-c:hover{border-color:rgba(28, 26, 23, 0.28)}',
    titre: 'Le bord d’une couverture au survol (.fs-man-c:hover, formation.css:175) : rgba(0,0,0,.28) → l’encre à 28 %, rgba(28, 26, 23, 0.28)',
    detail: 'ΔE 2000 : 1,9 sur blanc, 2,6 sur la couverture noire des Standards (montrée ici), 2,4 sur le brun des Checklists, 2,3 sur le pêche, 1,9 sur le bordeaux.',
    reco: 'Recommandé : l’encre à 28 % (le noir pur n’est pas du système, §2). Un filet d’un point, au survol seulement : l’écart ne se voit qu’agrandi.' },
];
async function boite(p, sel, marge) {
  await p.$eval(sel, el => el.scrollIntoView({ block: 'center' }));
  return p.evaluate(([s, m]) => { const a = document.querySelector(s).getBoundingClientRect(); return { x: Math.max(0, Math.round(a.left + scrollX) - m), y: Math.max(0, Math.round(a.top + scrollY) - m), width: Math.round(a.width) + 2 * m, height: Math.round(a.height) + 2 * m }; }, [sel, marge]);
}
async function planche(b, res) {
  for (const z of ZONES) {
    const e = ECRANS.find(x => x.nom === z.ecran);
    for (const cote of ['avant', 'apres']) { const p = await ouvrir(b, cote, e); const r = await boite(p, z.zone, z.marge); await p.screenshot({ path: path.join(OUT, `zone-${z.ecran}-${cote}.png`), clip: r, fullPage: true }); await p.context().close(); }
  }
  for (const l of LAISSES) {
    const e = ECRANS.find(x => x.nom === l.ecran);
    for (const [cote, F] of [['aujourdhui', FEUILLES.apres], ['propose', Object.assign({}, FEUILLES.apres, { formation: FEUILLES.apres.formation + '\n' + l.regle + '\n' })]]) {
      const p = await ouvrir(b, 'apres', e, { feuilles: F }); const r = await boite(p, l.zone, l.marge); await p.hover(l.survol); await p.waitForTimeout(300);
      await p.screenshot({ path: path.join(OUT, `laisse-${cote}.png`), clip: r, fullPage: true }); await p.context().close();
    }
  }
  const resultat = r => r.octets_identiques ? 'identiques à l’octet' : `${r.points} points diffèrent, ${r.ecart_max_canal} / 255 au plus`;
  const blocs = [];
  blocs.push(`<div class="bloc"><h1>24b · lot C — les autres feuilles du dashboard au jeton</h1><p>Avant (${esc(AVANT)}) à gauche, après (l’arbre) à droite. Formations et suivi, les vidéos, la barre du haut, la fenêtre « API », l’aperçu d’un document ; et la journée au téléphone, où trois règles mortes de dashboard.css sont retirées. Données fictives (le Magasin démo du banc).</p></div>`);
  for (const r of res) {
    const e = ECRANS.find(x => x.nom === r.ecran);
    blocs.push(`<div class="bloc"><h2>${esc(e.titre)} <small>${esc(resultat(r))}</small></h2><div class="dd ${e.telephone ? 'tel' : ''}"><figure><img src="${img(r.ecran + '-avant.png')}"><figcaption>avant</figcaption></figure><figure><img src="${img(r.ecran + '-apres.png')}"><figcaption>après</figcaption></figure></div></div>`);
  }
  for (const z of ZONES) {
    blocs.push(`<div class="bloc"><h2>Agrandi : ${esc(z.titre)}</h2><div class="dd z"><figure><img src="${img(`zone-${z.ecran}-avant.png`)}"><figcaption>avant</figcaption></figure><figure><img src="${img(`zone-${z.ecran}-apres.png`)}"><figcaption>après</figcaption></figure></div></div>`);
  }
  for (const l of LAISSES) {
    blocs.push(`<div class="bloc"><h2>Pour Sam, laissé en dur (ΔE &gt; 2) : ${esc(l.titre)}</h2><p>${esc(l.detail)}</p><div class="dd z"><figure><img src="${img('laisse-aujourdhui.png')}"><figcaption>aujourd’hui (au survol)</figcaption></figure><figure><img src="${img('laisse-propose.png')}"><figcaption>proposé (au survol)</figcaption></figure></div><p class="reco">${esc(l.reco)}</p></div>`);
  }
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;padding:24px 28px;font:14px/1.45 system-ui,sans-serif;color:#1c1a17;background:#fff;width:1344px}
    h1{font-size:22px;font-weight:400;margin:0 0 6px}h2{font-size:15px;font-weight:400;margin:0 0 8px}h2 small{color:#7a736a;font-size:12.5px;margin-left:8px}p{margin:0 0 8px;color:#5c5852}
    .bloc{padding:14px 0 18px;border-bottom:1px solid #e6e0d8}.dd{display:grid;grid-template-columns:1fr 1fr;gap:16px}.dd.tel{grid-template-columns:300px 300px;justify-content:start}
    figure{margin:0}figure img{display:block;width:100%;border:1px solid #e6e0d8}.dd.z img{width:auto;max-width:100%;zoom:1}figcaption{font-size:12px;color:#7a736a;margin-top:4px}.reco{color:#1c1a17}</style>${blocs.join('')}`;
  const ctx = await b.newContext({ viewport: { width: 1400, height: 900 } }); const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(300);
  const B = await p.$$eval('.bloc', L => L.map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; }));
  const haut = await p.evaluate(() => document.documentElement.scrollHeight), MAX = 7000, pages = [];
  let debut = 0, fin = 0;
  for (const [t, bas] of B) { if (bas - debut > MAX && fin > debut) { pages.push([debut, fin]); debut = t; } fin = bas; }
  pages.push([debut, Math.max(fin, haut)]);
  const noms = pages.length === 1 ? ['planche-lotC.png'] : pages.map((x, i) => `planche-lotC-${String.fromCharCode(97 + i)}.png`);
  for (let i = 0; i < pages.length; i++) { const [a, z] = pages[i]; await p.screenshot({ path: path.join(__dirname, noms[i]), clip: { x: 0, y: a, width: 1400, height: Math.min(z - a, MAX) }, fullPage: true }); }
  await ctx.close();
  return noms.map((n, i) => ({ fichier: n, hauteur: Math.min(pages[i][1] - pages[i][0], MAX) }));
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const C = changees(), sels = [...new Set(C.map(c => c.selecteur))], vus = {}, res = [], err = [];
  const SEUL = process.env.SEUL ? process.env.SEUL.split(',') : null;
  for (const e of ECRANS.filter(x => !SEUL || SEUL.includes(x.nom))) {
    for (const cote of ['avant', 'apres']) {
      const p = await ouvrir(b, cote, e); await capturer(p, `${e.nom}-${cote}.png`, e);
      if (cote === 'apres') { (await touches(p, sels)).forEach((n, i) => { vus[sels[i]] = Math.max(vus[sels[i]] || 0, n); }); }
      err.push(...p.err.map(x => e.nom + ' : ' + x)); await p.context().close();
    }
    const d = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres.png`);
    res.push(Object.assign({ ecran: e.nom, vue: e.vue }, d));
    console.log(e.nom.padEnd(24), d.octets_identiques ? 'identiques à l’octet' : `${d.points} points diffèrent sur ${d.total} (écart d’un canal : ${d.ecart_max_canal} / 255 au plus ; zone ${JSON.stringify(d.zone)})`);
  }
  if (SEUL) { console.log('essai (SEUL) : rien d’écrit ;', err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page'); await b.close(); return; }
  const sortie = { lot: 'C', decision: '24b', avant: AVANT, site: 'site assemblé, fausse API du tournage (Magasin démo, ' + mock.DEMO.date + ')',
    captures: '1280 × 900, échelle 2 (le téléphone : iPhone 13 de Playwright)', feuilles: NOMS.map(n => n + '.css'),
    declarations_changees: C.length, changements: C, ecrans: res,
    regles_touchees: sels.map(s => ({ selecteur: s, elements_a_l_ecran: vus[s] || 0 })), erreurs_de_page: err };
  sortie.planche = await planche(b, res);
  fs.writeFileSync(path.join(__dirname, 'comparaison-lotC.json'), JSON.stringify(sortie, null, 1) + '\n');
  console.log(`règles changées à l’écran : ${sels.filter(s => vus[s] > 0).length} sur ${sels.length}`);
  console.log('planche :', JSON.stringify(sortie.planche));
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
