/* Maquette, suite (04/12/2026) : le Formateur de Trooper dans le LECTEUR VIDÉO du dashboard magasin et dans l'onglet
 * MANUEL de la tablette. Sam : « 1 oui » (aussi ces deux écrans), après la maquette du catalogue ; d'abord les maquettes
 * avant / après, à valider, puis le code.
 *
 *   node formation/docs/maquettes/formateur-trooper/suite/capturer.cjs
 *
 * « Avant » : les vraies pages, servies en local depuis le site assemblé.
 *   - Le dashboard : la fausse API du tournage des vidéos (panel/tools/videos/mock.js : « Magasin démo », données
 *     fictives, horloge figée au 19/11/2026), le lecteur ouvert sur « Mon équipe : faire ses horaires ».
 *   - La tablette (formation/public/formation/sop/tablette.html) : ses lectures servies depuis les documents du dépôt
 *     (banc.cjs : formation/data/formation).
 * « Après » : la même page, le Formateur posé par-dessus avec le DESSIN DU CODE (formation/public/formation/catalogue/
 * formateur.css, tel quel, plus la variante « en ligne » proposée pour la tablette : LIGNE) et le balisage de formateur.js ;
 * les textes sont ceux qu'il dirait à l'accueil. Les deux écrans ne reçoivent que la place qu'on lui ferait (des règles
 * CSS posées ici, à écrire avec le code) : la fenêtre du lecteur s'élargit d'une colonne ; la zone de lecture de la
 * tablette laisse une colonne quand la conversation est ouverte. Leur code n'est pas changé. */
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawn, execFileSync } = require('child_process');
const { chromium } = require('playwright');
const { documents, DEPOT } = require('../banc.cjs');
const { nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock'));

const SORTIE = __dirname;
const PORT = +(process.env.FILM_PORT || 8099);
const SITE = `http://127.0.0.1:${PORT}`;
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'formateur-suite-'));
execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), path.join(TMP, 'site')], { stdio: 'ignore' });
const srv = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', path.join(TMP, 'site')], { stdio: 'ignore', cwd: path.join(TMP, 'site') });
const finir = () => { srv.kill(); fs.rmSync(TMP, { recursive: true, force: true }); };

// Le dessin du code, tel quel (la police du nom du poste : servie par Trooper, à la racine du site).
// (Le dessin est passé dans Trooper avec le code, le 04/12/2026 : trooper/public/trooper/formateur/formateur.css.)
const CSS = fs.readFileSync(path.join(DEPOT, 'trooper/public/trooper/formateur/formateur.css'), 'utf8').replace("url('../fonts/", "url('/trooper/fonts/");
// Ajout proposé pour la tablette (à écrire dans formateur.css avec le code) : fermé, « en ligne », la bulle à gauche du
// portrait, qui pointe vers lui ; 84 px de haut, il tient sous la liste et au-dessus des boutons du bas.
const LIGNE = `.trf-ag.ligne { flex-direction: row; align-items: center; gap: 16px; }
.trf-ag.ligne .trf-b::after { right: -10px; bottom: auto; top: 50%; margin-top: -8px; transform: rotate(-45deg); }`;
const PORTRAIT = '/trooper/metiers/trooper_M04-direction_MET-32_formateur_H2-content.svg';
const MICRO = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg>';

/** Le balisage de formateur.js (rendre) : fermé ou ouvert ; `place` : sa position sur cet écran. */
function poser(p, o) {
  return p.evaluate(([o, CSS, PORTRAIT, MICRO, LIGNE]) => {
    if (!document.getElementById('trf-css')) { const s = document.createElement('style'); s.id = 'trf-css'; s.textContent = CSS + LIGNE; document.head.appendChild(s); }
    document.querySelectorAll('.trf').forEach(x => x.remove());
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const r = document.createElement('div');
    r.className = 'trf';
    const puces = o.sug.map(s => `<button type="button" class="trf-puce">${esc(s)}</button>`).join('');
    r.innerHTML = o.ouvert
      ? `<section class="trf-sc" role="dialog" aria-label="Le Formateur" style="${o.place}"><div class="trf-h"><span class="trf-t">Formateur<small>Trooper · la formation</small></span>
          <button type="button" class="trf-x" aria-label="Fermer">✕</button></div>
          <div class="trf-scene"><span class="trf-por"><img src="${PORTRAIT}" alt=""></span><div class="trf-fil"><div class="trf-b trf-lui"><span class="trf-qui">Formateur</span>${esc(o.accueil)}<div class="trf-puces">${puces}</div></div></div></div>
          <form class="trf-bas"><input type="text" placeholder="Écris au Formateur…"><button type="button" class="trf-micro" aria-label="Parler au Formateur">${MICRO}</button></form></section>`
      : `<div class="trf-ag${o.discret ? ' discret' : ''}${o.ligne ? ' ligne' : ''}" style="${o.place}"><div class="trf-b" role="button" tabindex="0"><span class="trf-qui">Formateur</span>${esc(o.bulle)}<button type="button" class="trf-x" aria-label="Fermer la bulle">✕</button></div>
          <button type="button" class="trf-por" aria-label="Parler au Formateur"><img src="${PORTRAIT}" alt=""></button></div>`;
    document.body.appendChild(r);
    return Promise.all([...r.querySelectorAll('img')].map(i => i.complete ? 0 : new Promise(ok => { i.onload = i.onerror = ok; })));
  }, [o, CSS, PORTRAIT, MICRO, LIGNE]);
}

(async () => {
  await new Promise(r => setTimeout(r, 800));
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const erreurs = [];
  const photo = async (p, nom) => { await p.waitForTimeout(400); await p.evaluate(() => document.fonts.ready); await p.screenshot({ path: path.join(SORTIE, nom + '.png') }); console.log('✓', nom); };

  // ── Le lecteur des vidéos du dashboard magasin (panel/public/dashboard/tutos.js) ──
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const d = await ctx.newPage();
  d.on('pageerror', e => erreurs.push('dashboard : ' + e.message));
  await d.goto(`${SITE}/dashboard/?shop=4&vue=equipe`);
  await d.waitForSelector('.db-vt h1', { timeout: 30000 });
  await d.addStyleTag({ content: '.tu-annonce{display:none!important}' });
  await d.waitForTimeout(1500);
  await d.evaluate(() => window.DashTutos.ouvrir('equipe-horaires'));
  await d.waitForSelector('.tu-fen');
  await d.waitForTimeout(1200);
  await d.evaluate(() => { const v = document.querySelector('.tu-video'); if (v) { v.pause(); } });
  await photo(d, '1-avant-lecteur');
  // Après : la fenêtre du lecteur s'élargit d'une colonne à droite, où se tient le Formateur, les pieds au bas de la vidéo ;
  // la vidéo garde sa taille et rien ne la couvre (ni l'image, ni ses commandes). Ouvert, la colonne s'élargit à la
  // largeur de la conversation, la fenêtre aussi (jusqu'au bord de l'écran) ; la vidéo rapetisse, entière.
  const colonne = async (large, fen) => {
    await d.evaluate(([large, fen]) => {
      let s = document.getElementById('trf-col');
      if (!s) { s = document.createElement('style'); s.id = 'trf-col'; document.head.appendChild(s); }
      s.textContent = `.tu-fen { width: min(${fen}px, 100%); } .tu-video { width: calc(100% - ${large}px); }`;
    }, [large, fen]);
    await d.waitForTimeout(300);
    return d.evaluate(() => ({ f: document.querySelector('.tu-fen').getBoundingClientRect().toJSON(), v: document.querySelector('.tu-video').getBoundingClientRect().toJSON() }));
  };
  let g = await colonne(236, 1276);
  await poser(d, { ouvert: false, bulle: 'Une question sur cette vidéo ?', sug: [],
    place: `z-index:100000;right:${Math.round(1440 - g.f.right + 22)}px;bottom:${Math.round(900 - g.v.bottom)}px` });
  await photo(d, '2-apres-lecteur');
  g = await colonne(478, 1520);
  await poser(d, { ouvert: true, accueil: 'Bonjour ! Tu regardes « Mon équipe : faire ses horaires ». Comment puis-je t’aider ?',
    sug: ['Résume la vidéo', 'Pose-moi 3 questions', 'L’article du Manuel'],
    place: `z-index:100000;width:456px;right:${Math.round(1440 - g.f.right + 21)}px;top:${Math.round(g.v.top)}px;bottom:auto;height:${Math.round(g.v.height)}px` });
  await photo(d, '3-apres-lecteur-ouvert');

  // ── La tablette du magasin, onglet Manuel (formation/public/formation/sop/tablette.js) ──
  const DOCS = documents();
  const tctx = await b.newContext({ viewport: { width: 1180, height: 820 }, deviceScaleFactor: 2, hasTouch: true });
  await tctx.route('**/api/cockpit/**', r => {
    const pth = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pth === '/formation/sop/tablette/init') {
      return r.fulfill({ json: { magasin: null, poste: null, postes: ['cuisson', 'production', 'vente', 'nettoyage'], personnes: [],
        sops: [...DOCS.values()].map(x => x.ligne).filter(s => s.statut !== 'brouillon'), pinPanel: false } });
    }
    const m = pth.match(/^\/formation\/sop\/tablette\/sop\/([\w-]{1,40})$/);
    if (m && DOCS.get(m[1])) { const x = DOCS.get(m[1]); return r.fulfill({ json: Object.assign({}, x.ligne, { contenu: x.contenu }) }); }
    return r.fulfill({ status: 404, json: { erreur: 'absent du banc' } });
  });
  const t = await tctx.newPage();
  t.on('pageerror', e => erreurs.push('tablette : ' + e.message));
  await t.goto(`${SITE}/formation/sop/tablette.html`);
  await t.waitForSelector('text=Manuel', { timeout: 30000 });
  await t.waitForTimeout(800);
  await t.click('text=Manuel');
  await t.waitForTimeout(500);
  await t.click('text=Manuel opératoire');
  await t.waitForTimeout(800);
  await photo(t, '4-avant-tablette-manuel');
  // Fermé, en ligne, dans le coin libre sous la liste (la liste, quand elle est longue, finit plus haut : une marge en bas).
  await poser(t, { ouvert: false, discret: true, ligne: true, bulle: 'Bonjour ! Comment puis-je t’aider ?', sug: [], place: 'z-index:100' });
  await photo(t, '5-apres-tablette-manuel');

  // Un article ouvert (le lien direct de la tablette : ?sop=<id>) ; les deux gros boutons du bas restent libres.
  await t.goto(`${SITE}/formation/sop/tablette.html?sop=art-photos-qualite`);
  await t.waitForTimeout(2500);
  await photo(t, '6-avant-tablette-article');
  const z = await t.evaluate(() => document.querySelector('.tb-zone').getBoundingClientRect().toJSON());
  await poser(t, { ouvert: false, discret: true, ligne: true, bulle: 'Une question sur cette étape ?', sug: [], place: `z-index:100;right:30px;bottom:${Math.round(820 - z.bottom + 30)}px` });
  await photo(t, '7-apres-tablette-article');
  // Ouvert : la zone de lecture laisse une colonne à droite, la carte de l'étape s'y replie (le texte reste entier) ; la
  // conversation tient la hauteur de la carte.
  await t.addStyleTag({ content: '.tb-zone { padding-right: 488px; }' });
  await t.waitForTimeout(300);
  await poser(t, { ouvert: true, place: `z-index:100;right:16px;top:${Math.round(z.top + 16)}px;bottom:${Math.round(820 - z.bottom + 16)}px;max-height:none`,
    accueil: 'Bonjour ! Tu lis « Les photos de contrôle », partie 1 sur 12. Comment puis-je t’aider ?',
    sug: ['Explique-moi cette étape', 'Pose-moi 3 questions', 'La vidéo du geste'] });
  await photo(t, '8-apres-tablette-article-ouvert');

  // ── La planche : avant · après · après ouvert ──
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(SORTIE, n + '.png')).toString('base64');
  const case_ = (n, txt) => `<figure><figcaption>${txt}</figcaption><img src="${img(n)}"></figure>`;
  const q = await tctx.newPage();
  await q.setViewportSize({ width: 1640, height: 900 });
  await q.setContent(`<!doctype html><meta charset="utf-8"><style>
    @font-face{font-family:'Gotham';src:url('${SITE}/formation/fonts/Gotham_Medium.otf')}
    body{margin:0;padding:26px 30px;background:#faf7f2;font:400 14px 'Gotham',system-ui,sans-serif;color:#1c1a17}
    h1{font-size:20px;font-weight:400;margin:0 0 4px} p.s{margin:0 0 20px;color:#7a736a;font-size:13px}
    h2{font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:#8D1D2C;font-weight:400;margin:6px 0 8px}
    .l{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:24px}
    figure{margin:0} figcaption{font-size:11.5px;color:#7a736a;margin-bottom:6px}
    img{width:100%;display:block;border:1px solid #e6e0d8;border-radius:8px}
  </style><h1>Le Formateur de Trooper dans le lecteur vidéo du dashboard et dans le Manuel de la tablette</h1>
  <p class="s">Le même Formateur que dans le catalogue des manuels (son dessin du code) : il demande comment il peut aider ; un clic, la conversation, avec trois demandes propres à l’écran.</p>
  <h2>Dashboard magasin · le lecteur des vidéos</h2><div class="l">${case_('1-avant-lecteur', 'Avant · aujourd’hui')}${case_('2-apres-lecteur', 'Après · la fenêtre s’élargit, il se tient à côté de la vidéo')}${case_('3-apres-lecteur-ouvert', 'Après · un clic, la conversation dans la colonne ; la vidéo reste entière')}</div>
  <h2>Tablette · onglet Manuel</h2><div class="l">${case_('4-avant-tablette-manuel', 'Avant · aujourd’hui')}${case_('5-apres-tablette-manuel', 'Après · il se présente, sous la liste')}${case_('6-avant-tablette-article', 'Avant · un article ouvert')}</div>
  <div class="l">${case_('7-apres-tablette-article', 'Après · plus petit, au-dessus des boutons')}${case_('8-apres-tablette-article-ouvert', 'Après · un clic : l’étape se replie à gauche, la conversation à droite')}</div>`);
  await q.waitForTimeout(500);
  await q.evaluate(() => document.fonts.ready);
  await q.screenshot({ path: path.join(SORTIE, '0-avant-apres.png'), fullPage: true });
  console.log('✓ 0-avant-apres');
  if (erreurs.length) { console.log('ERREURS JS', erreurs); }
  await b.close();
  finir();
})().catch(e => { console.error(e); finir(); process.exit(1); });
