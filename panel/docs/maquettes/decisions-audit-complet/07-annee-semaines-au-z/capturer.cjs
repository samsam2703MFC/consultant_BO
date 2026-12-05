/* Décision 07 de l'audit complet du 05/12/2026 (part 3, reste de B1) : l'Année et la série des semaines au CA du rapport de
 * caisse (le Z), comme le Jour, la Semaine, le Mois et l'Opérationnel. Aujourd'hui l'Année lit le CA de chaque mois dans
 * `sales/kpis` (ep_perf, /stores/perf, et /plan qui en vient) et la série des semaines (et des douze mois, et le trafic de
 * l'Année) celui de margin-heatmap (/ventes/semaines, vsPanelJours).
 * Le banc ne sert pas ces vues : le vrai dashboard est ouvert sur le site assemblé, servi en fichiers seuls, devant l'API
 * fictive des vidéos (panel/tools/videos, « Magasin démo », jeudi 19/11/2026 à 15 h 40), données FICTIVES. L'AVANT est
 * cette API telle quelle : le CA de chaque jour y est celui de margin-heatmap. L'APRÈS est la même API où chaque jour prend
 * un Z fictif (le CA moins des corrections, un jour sur quatre environ, de 0,6 à 4 % : `corrections` ci-dessous) ; les
 * tickets ne changent pas (margin-heatmap les garde, comme resCaAuZ). Le mois de l'Année vaut la somme des Z de ses jours.
 * Le code du dashboard n'est pas touché ; seules les réponses de l'API fictive changent, et le texte de `source` de
 * /ventes/semaines (celui de vsSourceTexte aujourd'hui, celui proposé ensuite).
 *   php shared/bin/assembler_public.php <dossier>/site && (cd <dossier>/site && php -S 127.0.0.1:8760 -t . router.php &)
 *   SITE=http://127.0.0.1:8760 node panel/docs/maquettes/decisions-audit-complet/07-annee-semaines-au-z/capturer.cjs
 * (depuis la racine du dépôt). Images : avant-*.png, apres-*.png (l'Année : le haut, les douze mois, le détail des mois,
 * le trafic au panier moyen ; la Semaine : les douze dernières semaines au panier moyen), avant.png et apres.png (les
 * morceaux empilés), planche.png.
 * ETAPE=code (05/12/2026, variante B codée) : code-*.png et code.png, mêmes cadres ; chaque mois et chaque jour de la série
 * tels que le code livré les calcule (code.php : vsLireMagasin, vsSourceTexte, resZMois, resCoutsPeriode). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, DEPOT = path.resolve(__dirname, '../../../../..'), SITE = process.env.SITE || 'http://127.0.0.1:8760';
const VIDEOS = path.join(DEPOT, 'panel/tools/videos');
const { DEMO, installer } = require(path.join(VIDEOS, 'mock.js'));
const D = require(path.join(VIDEOS, 'mocks/lib/demo.js'));   // le même module que celui des faux : une seule copie en mémoire
const r2 = v => Math.round(v * 100) / 100;

/** Les corrections fictives d'un jour, en part de son CA : un jour sur quatre environ, de 0,6 à 4 % (annulations, retours). */
function corrections(s) { const r = D.alea('z07' + s), a = r(), b = r(); return a < 0.25 ? 0.006 + 0.034 * b : 0; }
/** L'après : chaque journée de l'API fictive prend le Z (le CA moins ses corrections) ; tickets et clients pro inchangés. */
let AU_Z = false;
const journee0 = D.journee;
/* ETAPE=code : le code livré (05/12/2026), calculé par code.php sur ces mêmes journées avec les vraies fonctions du serveur
 * (vsLireMagasin, vsSourceTexte, resZMois, resCoutsPeriode). CODE.serie : le CA de chaque jour dans la série (le Z gravé,
 * margin-heatmap pour les deux derniers jours, que la moisson n'a pas encore gravés) ; CODE.mois : le CA de chaque mois. */
let CODE = null, SERIE = false;
D.journee = function (s, jusqua) {
  const J = journee0(s, jusqua);
  if (!AU_Z) { return J; }
  const z = CODE && SERIE ? ((CODE.serie[s] || {}).ca ?? J.ca) : r2(J.ca * (1 - corrections(s)));
  return Object.assign({}, J, { ca: z, caComptoir: r2(z - J.caPro) });
};
/** Le calcul du code (code.php) sur les journées fictives depuis juin 2024 ; ses mois vérifiés contre la somme des Z. */
function calculCode() {
  const OUV = '2024-06-14', jours = {};
  for (let d = '2024-06-01'; d <= D.AUJ; d = D.plus(d, 1)) {
    const J = journee0(d, d === D.AUJ ? D.MAINTENANT : null), ca = d < OUV ? 0 : J.ca;
    jours[d] = { ca, tickets: d < OUV ? 0 : J.tickets, z: r2(ca * (1 - corrections(d))) };
  }
  const out = JSON.parse(require('child_process').execFileSync('php', [path.join(__dirname, 'code.php')], { input: JSON.stringify({ shop: +DEMO.shop, auj: D.AUJ, jours }) }).toString());
  const ecarts = [];
  Object.entries(out.mois).forEach(([ym, v]) => {
    const s = Object.entries(jours).filter(([d]) => d.startsWith(ym)).reduce((a, [, x]) => a + x.z, 0);
    if (v == null || Math.abs(v - s) > 0.01) { ecarts.push(ym + ' : ' + v + ' ≠ ' + r2(s)); }
  });
  if (ecarts.length) { throw new Error('les mois du code ne valent pas la somme des Z : ' + ecarts.join(', ')); }
  out.jours = jours;
  return out;
}
/** La source que le code écrit pour une réponse de /ventes/semaines : les jours du panel des mois que ses fenêtres touchent. */
function sourceCode(R, vue) {
  const mois = new Set(), an = d => (+d.slice(0, 4) - 1) + d.slice(4);
  const fen = (a, b) => { for (let d = a; d <= b && d <= D.AUJ; d = D.plus(d, 1)) { mois.add(d.slice(0, 7)); } };
  R.semaines.forEach(p => {
    if (p.futur) { if (vue !== 'semaine') { fen(an(p.du), an(p.au)); } return; }
    const fin = p.au < D.AUJ ? p.au : D.AUJ; fen(p.du, fin);
    if (vue === 'semaine') { fen(D.plus(p.du, -364), D.plus(fin, -364)); } else { fen(an(p.du), an(p.au)); }
  });
  let z = 0, hm = 0;
  Object.entries(CODE.serie).forEach(([d, x]) => { if (mois.has(d.slice(0, 7))) { if (x.z) { z++; } else { hm++; } } });
  return require('child_process').execFileSync('php', [path.join(__dirname, 'code.php'), 'source', vue, String(z), String(hm)]).toString();
}
/** Le texte de `source` de /ventes/semaines : celui de vsSourceTexte aujourd'hui, puis celui proposé. */
const SOURCE = {
  avant: n1 => 'panel (margin-heatmap, par jour) · N-1 = ' + n1 + ', arrêté au même jour servi',
  apres: n1 => 'rapport de caisse (Z), par jour · N-1 = ' + n1 + ', arrêté au même jour servi',
};

async function vue(b, nom, apres) {
  AU_Z = apres;
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.clock.setFixedTime(new Date(DEMO.now));
  // Rien ne sort de 127.0.0.1.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await installer(ctx);   // l'API fictive des vidéos : toute `/api/cockpit/**`
  // /ventes/semaines : la réponse des faux, avec le texte de `source` que le serveur écrit (la carte le montre en haut à droite).
  await ctx.route('**/api/cockpit/ventes/semaines**', r => {
    const u = new URL(r.request().url()), annee = u.searchParams.get('vue') === 'annee';
    const f = path.join(VIDEOS, 'mocks', annee ? '08_annee.js' : '15_chiffres.js'); delete require.cache[require.resolve(f)];
    SERIE = true; let R; try { R = require(f)('GET', '/ventes/semaines', u.searchParams, null); } finally { SERIE = false; }
    R.source = CODE ? sourceCode(R, u.searchParams.get('vue') || 'semaine')
      : SOURCE[apres ? 'apres' : 'avant'](u.searchParams.get('vue') === 'annee' || u.searchParams.get('vue') === 'mois' ? 'même mois un an plus tôt' : 'même semaine décalée de 364 jours');
    return r.fulfill({ json: R });
  });
  // Le panier moyen, dans la série des semaines et dans le trafic de l'Année (le CA y entre ; le nombre de clients, non).
  await ctx.addInitScript(() => { localStorage.setItem('db.s12m', 'panier'); localStorage.setItem('db.anm', 'panier'); });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/index.html?shop=${DEMO.shop}&vue=${nom}`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector(nom === 'annee' ? '.db-an-12' : '.db-s6', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(2500);
  return p;
}
/** Un morceau de la page : l'élément (ou d'un élément au bas d'un autre), avec une marge. */
async function photo(p, nom, haut, bas) {
  await p.mouse.move(5, 5); await p.waitForTimeout(200);
  const c = await p.evaluate(([h, b]) => {
    const H = typeof h === 'string' ? document.querySelector(h) : null, B = document.querySelector(b || h);
    const a = H.getBoundingClientRect(), z = B.getBoundingClientRect();
    return { x: Math.floor(a.left) - 8 + scrollX, y: Math.floor(a.top) - 8 + scrollY, width: Math.ceil(Math.max(a.right, z.right) - a.left) + 16, height: Math.ceil(z.bottom - a.top) + 16 };
  }, [haut, bas]);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c, fullPage: true }); console.log('✓', nom);
  return c;
}
/** Les chiffres lus à l'écran, pour la planche : le CA de l'année, novembre, le panier des douze semaines. */
const lire = {
  annee: p => p.evaluate(() => ({
    an: document.querySelector('section.chr .chr-v, section.chr .v, section.chr b')?.innerText || (document.querySelector('section.chr') || {}).innerText?.split('\n')[0],
    nov: [...document.querySelectorAll('.db-an-12 .m')].map(m => m.innerText.replace(/\s+/g, ' ')).find(t => /^nov/.test(t)) || '',
  })),
  semaine: p => p.evaluate(() => ({ s12: [...document.querySelectorAll('.db-s6t .db-tuile, .db-s6t > *')].map(t => t.innerText.replace(/\s+/g, ' ')).join(' | ') })),
};

/** Les morceaux de l'Année : le haut (résumé, trimestres), les douze mois, le détail des mois ouvert, le trafic. */
async function annee(b, prefixe, apres) {
  const p = await vue(b, 'annee', apres);
  const M = [];
  M.push(['annee-haut', await photo(p, prefixe + '-annee-haut', 'section.chr', '.db-an-q')]);
  await p.evaluate(() => { const c = document.querySelector('.db-an-12').closest('.db-card'); c.id = 'q07-douze'; });
  M.push(['annee-mois', await photo(p, prefixe + '-annee-mois', '#q07-douze')]);
  await p.click('details[data-anpli="mois"] > summary'); await p.waitForTimeout(500);
  await p.evaluate(() => { document.querySelector('details[data-anpli="mois"] table').closest('.db-card').id = 'q07-detail'; });
  M.push(['annee-detail', await photo(p, prefixe + '-annee-detail', '#q07-detail')]);
  await p.evaluate(() => { const c = [...document.querySelectorAll('.db-card')].find(x => /mois par mois/i.test((x.querySelector('.ct') || x).innerText || '') && x.querySelector('svg')); c.id = 'q07-trafic'; });
  M.push(['annee-trafic', await photo(p, prefixe + '-annee-trafic', '#q07-trafic')]);
  const lu = await lire.annee(p); p.lu = lu;
  return { p, M, lu };
}
async function semaines(b, prefixe, apres) {
  const p = await vue(b, 'semaine', apres);
  await p.evaluate(() => { document.querySelector('.db-s6').closest('.db-card').id = 'q07-s12'; });
  const c = await photo(p, prefixe + '-semaines', '#q07-s12');
  return { p, M: [['semaines', c]], lu: await lire.semaine(p) };
}
/** Les morceaux empilés en une image (avant.png, apres.png). */
async function empiler(b, prefixe, noms, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#f7f3ee;width:1180px;padding:8px} img{display:block;width:1160px;margin:0 0 10px}</style>`
    + noms.map(n => `<img src="${img(`${prefixe}-${n}.png`)}">`).join('');
  const ctx = await b.newContext({ viewport: { width: 1196, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie); await ctx.close();
}
/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur + 24}px}
    .r{display:flex;gap:24px;margin-bottom:24px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)) + 32, height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [], fin = async x => { erreurs.push(...x.p.err); await x.p.context().close(); };
  const NOMS = ['annee-haut', 'annee-mois', 'annee-detail', 'annee-trafic', 'semaines'];
  // ETAPE=code : code-*.png et code.png, les mêmes cadres que l'après, le calcul du code livré (code.php).
  if (process.env.ETAPE === 'code') {
    CODE = calculCode();
    const C = await annee(b, 'code', true); await fin(C);
    const Cs = await semaines(b, 'code', true); await fin(Cs);
    await empiler(b, 'code', NOMS, 'code.png');
    const nZ = Object.values(CODE.serie).filter(x => x.z).length;
    console.log(JSON.stringify({ code: [C.lu, Cs.lu], novembre: CODE.mois[D.AUJ.slice(0, 7)], serie: nZ + ' jours au Z, ' + (Object.keys(CODE.serie).length - nZ) + ' à margin-heatmap' }));
    console.log(erreurs.length ? 'erreurs de page : ' + [...new Set(erreurs)].join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }
  const A = await annee(b, 'avant', false); await fin(A);
  const As = await semaines(b, 'avant', false); await fin(As);
  const B = await annee(b, 'apres', true); await fin(B);
  const Bs = await semaines(b, 'apres', true); await fin(Bs);
  await empiler(b, 'avant', NOMS, 'avant.png'); await empiler(b, 'apres', NOMS, 'apres.png');

  // Les chiffres de la planche, tirés des mêmes journées fictives : 2026 jusqu'au 19/11 et novembre, margin-heatmap et Z.
  const somme = (du, au, z) => { AU_Z = z; let s = 0; for (let d = du; d <= au; d = D.plus(d, 1)) { s += D.journee(d, d === D.AUJ ? D.MAINTENANT : null).ca; } AU_Z = false; return s; };
  const k1 = v => (Math.round(v / 100) / 10).toLocaleString('fr-BE').replace(/ | /g, ' ') + ' k€', e0 = v => Math.round(v).toLocaleString('fr-BE').replace(/ | /g, ' ') + ' €';
  const an = [somme('2026-01-01', D.AUJ, false), somme('2026-01-01', D.AUJ, true)], nov = [somme('2026-11-01', D.AUJ, false), somme('2026-11-01', D.AUJ, true)];
  let nZ = 0, nJ = 0; for (let d = '2026-01-01'; d <= D.AUJ; d = D.plus(d, 1)) { nJ++; if (corrections(d) > 0) { nZ++; } }
  const chiffres = { an2026: an.map(r2), novembre: nov.map(r2), joursCorriges: nZ + ' sur ' + nJ };
  console.log(JSON.stringify(chiffres));

  await planche(b, {
    titre: '07 · L’Année et la série des semaines au CA du rapport de caisse (Z)',
    question: `Magasin de démo (fictif), jeudi 19/11/2026. Le Jour, la Semaine, le Mois et l’Opérationnel sont au Z ; l’Année lit le CA de sales/kpis, la série des semaines celui de margin-heatmap. `
      + `Ici, ${nZ} jours sur ${nJ} ont des corrections (fictives) : 2026 passe de ${k1(an[0])} à ${k1(an[1])}, novembre de ${e0(nov[0])} à ${e0(nov[1])} (le chiffre du Mois). Les clients ne changent pas ; le panier moyen, oui. Aucun mot ne change, sauf la source de la série.`,
    largeur: 760,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'Année · le résumé et les trimestres : CA de sales/kpis', f: 'avant-annee-haut.png' }, { t: 'Proposé', s: 'Année · le Z de chaque mois', f: 'apres-annee-haut.png' }],
      [{ t: '', s: 'Année · les douze mois', f: 'avant-annee-mois.png' }, { t: '', s: 'Année · les douze mois, au Z', f: 'apres-annee-mois.png' }],
      [{ t: '', s: 'Année · le détail des mois (CA, atteinte, panier)', f: 'avant-annee-detail.png' }, { t: '', s: 'Année · le détail des mois, au Z ; clients inchangés', f: 'apres-annee-detail.png' }],
      [{ t: '', s: 'Année · le trafic, panier moyen : margin-heatmap', f: 'avant-annee-trafic.png' }, { t: '', s: 'Année · le trafic, panier moyen : le Z de chaque jour', f: 'apres-annee-trafic.png' }],
      [{ t: '', s: 'Semaine · les douze dernières semaines, panier moyen : margin-heatmap', f: 'avant-semaines.png' }, { t: '', s: 'Semaine · le Z de chaque jour ; « rapport de caisse (Z), par jour » en haut à droite', f: 'apres-semaines.png' }],
    ],
  }, 'planche.png');
  console.log(JSON.stringify({ avant: [A.lu, As.lu], apres: [B.lu, Bs.lu] }));
  console.log(erreurs.length ? 'erreurs de page : ' + [...new Set(erreurs)].join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
