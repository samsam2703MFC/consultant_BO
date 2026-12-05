/* Décision 09 de l'audit complet du 05/12/2026 (part 3, A2) : sous le CA du Mois, de la Semaine et de l'Opérationnel, une
 * ligne grise quand un jour de la période reste sans rapport de caisse (le Z) ; rien quand tous l'ont.
 * Le banc ne sert pas ces vues (`/exploitation/periode`, `/exploitation/jour`) : le vrai dashboard est ouvert sur le site
 * assemblé, servi en fichiers seuls, devant l'API fictive des vidéos (panel/tools/videos, « Magasin démo », le jeudi
 * 19/11/2026 à 15 h 40). Les deux routes sont réécrites ici : la réponse des mocks, plus `caSource` (ce que le serveur dit
 * déjà, resCaSource) et `joursSansZ` (proposé) pour les jours choisis sans Z. L'après est une maquette : la ligne est
 * ajoutée dans la page par ce script, à partir du `joursSansZ` de la réponse. Le code du dashboard n'est pas touché.
 *   php shared/bin/assembler_public.php <dossier>/site && (cd <dossier>/site && php -S 127.0.0.1:8830 -t . &)
 *   node panel/docs/maquettes/decisions-audit-complet/09-source-ca-sans-z/capturer.cjs   (depuis la racine du dépôt)
 * Images : avant.png, apres.png (le Mois, 2 jours sans Z), apres-1-jour.png, apres-sans.png (tous les jours ont leur Z :
 * rien), apres-semaine.png, apres-operationnel.png, planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, DEPOT = path.resolve(__dirname, '../../../../..'), SITE = process.env.SITE || 'http://127.0.0.1:8830';
const { DEMO, installer } = require(path.join(DEPOT, 'panel/tools/videos/mock.js'));
const chiffres = require(path.join(DEPOT, 'panel/tools/videos/mocks/15_chiffres.js')), ops = require(path.join(DEPOT, 'panel/tools/videos/mocks/10_ops.js'));

/** Les mots proposés : le pluriel juste ; pour un seul jour (l'Opérationnel), sans le compte. */
const ligneSansZ = (n, unJour) => !(n > 0) ? '' : (unJour ? 'sans rapport de caisse : chiffre provisoire' : `${n} jour${n > 1 ? 's' : ''} sans rapport de caisse : chiffre provisoire`);
/** Ce que le serveur dit déjà (resCaSource, shared/src/resultat.php), que l'écran ne montre pas. */
const caSource = (z, hm) => { const j = n => n + ' jour' + (n > 1 ? 's' : ''); return hm === 0 ? 'rapport de caisse de TF Buddy (Z)' : (z === 0 ? 'mesure du panel (margin-heatmap) : rapport de caisse sans réponse' : `rapport de caisse de TF Buddy (Z) sur ${j(z)}, mesure du panel (margin-heatmap) sur ${j(hm)}`); };

/* ETAPE=code (05/12/2026) : `joursSansZ` tel que le serveur codé le compte (resJoursSansZ, shared/src/resultat.php, appelé
 * par php sur les jours de la réponse, aujourd'hui compris), et la ligne écrite par le dashboard codé (chrResume), rien
 * d'ajouté dans la page. Images : code.png (le Mois, 2 jours), code-1-jour.png, code-sans.png, code-semaine.png,
 * code-operationnel.png ; mêmes cadres que l'après. */
const CODE = process.env.ETAPE === 'code';
function joursSansZCode(J, sansZ) {
  const jours = {}; J.forEach(d => { jours[d] = !sansZ.includes(d); });
  return +require('child_process').execFileSync('php', ['-r', 'require $argv[1]; echo resJoursSansZ(json_decode($argv[2], true), $argv[3]);', path.join(DEPOT, 'shared/src/resultat.php'), JSON.stringify(jours), DEMO.date]).toString();
}
/** Le dashboard d'une vue ; `sansZ` : les jours fictifs restés sans rapport de caisse. */
async function vue(b, nom, date, sansZ) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.clock.setFixedTime(new Date(DEMO.now));
  await installer(ctx);   // l'API fictive des vidéos : toute `/api/cockpit/**`
  const vu = { n: null };
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET' || (pa !== '/exploitation/periode' && pa !== '/exploitation/jour')) { return r.fallback(); }
    const R = pa === '/exploitation/periode' ? chiffres('GET', pa, u.searchParams, null) : ops('GET', pa, u.searchParams, null);
    (R.magasins || []).forEach(l => {
      if (String(l.shopId) !== DEMO.shop) { return; }
      const J = pa === '/exploitation/periode' ? (l.jours || []).filter(j => j.passe && j.ca != null).map(j => j.date) : [R.date];
      const hm = J.filter(d => sansZ.includes(d)).length;
      l.caSource = caSource(J.length - hm, hm); l.joursSansZ = CODE ? joursSansZCode(J, sansZ) : hm;
      if ((pa === '/exploitation/periode') === (nom !== 'ops') && (pa === '/exploitation/jour' || u.searchParams.get('vue') === nom)) { vu.n = hm; }
    });
    return r.fulfill({ json: R });
  });
  // Rien ne sort de 127.0.0.1.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/index.html?shop=${DEMO.shop}&vue=${nom}${date ? '&date=' + date : ''}`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('section.chr .chr-q', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(1500);
  p.vu = vu;
  return p;
}
/** La ligne proposée, écrite comme chrResume l'écrirait : un second <span> gris sous « de chiffre d'affaires… ». */
const ajouter = (p, texte) => p.evaluate(t => { if (!t) { return; } const q = document.querySelector('section.chr .chr-q'), s = document.createElement('span'); s.textContent = t; q.appendChild(s); }, texte);
/** Le cadre : la première ligne du résumé (la valeur, ce qu'elle mesure, la jauge, ce qui reste). */
async function photo(p, nom) {
  await p.waitForTimeout(250);
  const c = await p.evaluate(() => { const s = document.querySelector('section.chr').getBoundingClientRect(), l = document.querySelector('section.chr .chr-l1').getBoundingClientRect(); return { x: Math.floor(s.left) - 6, y: Math.floor(s.top) - 6, width: Math.ceil(s.width) + 12, height: Math.ceil(l.bottom - s.top) + 14 }; });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c });
  console.log('✓', nom, '·', await p.evaluate(() => document.querySelector('section.chr .chr-q').innerText.replace(/\n/g, ' | ')));
  return c;
}
/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [], DEUX = ['2026-11-05', '2026-11-17'], UN = ['2026-11-17'];
  const fin = async p => { erreurs.push(...p.err); await p.context().close(); };
  if (CODE) {
    let q = await vue(b, 'mois', '', DEUX); await photo(q, 'code'); await fin(q);
    q = await vue(b, 'mois', '', UN); await photo(q, 'code-1-jour'); await fin(q);
    q = await vue(b, 'mois', '', []); await photo(q, 'code-sans'); await fin(q);
    q = await vue(b, 'semaine', '', DEUX); await photo(q, 'code-semaine'); await fin(q);
    q = await vue(b, 'ops', '2026-11-17', DEUX); await photo(q, 'code-operationnel'); await fin(q);
    // Aujourd'hui sans Z : rien (sa journée est ouverte).
    q = await vue(b, 'ops', '', [DEMO.date]); console.log('aujourd’hui sans Z :', await q.evaluate(() => document.querySelector('section.chr .chr-q').innerText.replace(/\n/g, ' | '))); await fin(q);
    console.log(erreurs.length ? 'erreurs de page : ' + [...new Set(erreurs)].join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // Le Mois : deux jours de novembre sans rapport de caisse (le 5 et le 17). Aujourd'hui, puis la ligne.
  let p = await vue(b, 'mois', '', DEUX); const cadre = await photo(p, 'avant');
  await ajouter(p, ligneSansZ(p.vu.n, false)); await photo(p, 'apres'); await fin(p);
  // Un seul jour : le singulier.
  p = await vue(b, 'mois', '', UN); await ajouter(p, ligneSansZ(p.vu.n, false)); await photo(p, 'apres-1-jour'); await fin(p);
  // Tous les jours ont leur Z : rien (la même image qu'aujourd'hui).
  p = await vue(b, 'mois', '', []); await ajouter(p, ligneSansZ(p.vu.n, false)); await photo(p, 'apres-sans'); await fin(p);
  // La Semaine (du 16 au 22/11) : le mardi 17 sans Z.
  p = await vue(b, 'semaine', '', DEUX); await ajouter(p, ligneSansZ(p.vu.n, false)); await photo(p, 'apres-semaine'); await fin(p);
  // L'Opérationnel du mardi 17 : un seul jour, pas de compte.
  p = await vue(b, 'ops', '2026-11-17', DEUX); await ajouter(p, ligneSansZ(p.vu.n, true)); await photo(p, 'apres-operationnel'); await fin(p);

  await planche(b, {
    titre: '09 · Mois, Semaine, Opérationnel : dire qu’un jour reste sans rapport de caisse',
    question: 'Le CA est celui du rapport de caisse (le Z). Un jour dont TF Buddy n’a pas rendu le Z garde la mesure du panel : le serveur le sait (caSource), l’écran ne le dit pas. Proposé : une ligne grise sous le CA, seulement dans ce cas. Magasin de démonstration, novembre 2026 ; le 5 et le 17 sans Z.',
    largeur: cadre.width,
    lignes: [
      [{ t: 'Aujourd’hui · Mois', s: 'deux jours sans rapport de caisse : rien ne le dit', f: 'avant.png' }, { t: 'Proposé · Mois, 2 jours sans Z', s: '« 2 jours sans rapport de caisse : chiffre provisoire »', f: 'apres.png' }],
      [{ t: 'Proposé · Mois, tous les jours ont leur Z', s: 'rien : la même image qu’aujourd’hui', f: 'apres-sans.png' }, { t: 'Proposé · Mois, 1 jour sans Z', s: 'le singulier', f: 'apres-1-jour.png' }],
      [{ t: 'Proposé · Semaine du 16 au 22/11', s: 'le mardi 17 sans Z', f: 'apres-semaine.png' }, { t: 'Proposé · Opérationnel du mardi 17/11', s: 'un seul jour : pas de compte', f: 'apres-operationnel.png' }],
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + [...new Set(erreurs)].join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
