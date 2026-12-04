/* Les captures du CODE, la suite (04/12/2026, après la maquette validée — Sam : « ok valide, 1 oui, 2 A, 3 oui ; toujours
 * éviter les pastilles, mettre des rectangles aux coins arrondis ») : le vrai Formateur de Trooper
 * (trooper/public/trooper/formateur/formateur.js et .css) dans le vrai lecteur des vidéos du dashboard
 * (panel/public/dashboard/tutos.js) et dans le vrai onglet Manuel de la tablette (formation/public/formation/sop/tablette.js),
 * qui parle au vrai Trooper (trooper/public/trooper/api/formateur.php, src/formateur.php). Rien n'est posé par-dessus.
 *
 *   node formation/docs/maquettes/formateur-trooper/suite/code.cjs
 *
 * Le banc, sans réseau ni base :
 *   - le site est assemblé (shared/bin/assembler_public.php) et servi par `php -S` ;
 *   - Trooper tourne sur SQLite (TROOPER_CONFIG), avec le faux ERP (un franchisé : 0470000003), le FAUX Claude des tests
 *     (trooper/tests/faux_claude.php : les RÉPONSES sont écrites d'avance, le vrai Claude écrira autre chose) et le faux
 *     cockpit (trooper/tests/faux_cockpit.php : la Formation reconnaît le jeton de la tablette du magasin « Halle ») ;
 *   - le dashboard : la fausse API du tournage des vidéos (panel/tools/videos/mock.js : « Magasin démo », données fictives) ;
 *   - la tablette : ses lectures servies depuis les documents du dépôt (../banc.cjs : formation/data/formation). */
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawn, execFileSync } = require('child_process');
const { chromium } = require('playwright');
const { documents, DEPOT } = require('../banc.cjs');
const { nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock'));

const SORTIE = __dirname;
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'formateur-suite-code-'));
const [PS, PE, PC, PK] = [8141, 8142, 8143, 8144];
const SITE = `http://127.0.0.1:${PS}`;
const JETON = 'jeton-tablette-halle-0123456789';   // la tablette « Halle » du faux cockpit

fs.mkdirSync(path.join(TMP, 'donnees'));
fs.writeFileSync(path.join(TMP, 'config.php'), `<?php return ['dsn' => 'sqlite:${TMP}/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '${TMP}/donnees', 'boutiques' => '${TMP}/aucune'];\n`);
const env = Object.assign({}, process.env, {
  TROOPER_CONFIG: path.join(TMP, 'config.php'), TROOPER_ERP_URL: `http://127.0.0.1:${PE}/api/v1`, TROOPER_ANTHROPIC_URL: `http://127.0.0.1:${PC}`,
  TROOPER_COCKPIT_URL: `http://127.0.0.1:${PK}`, FAUX_JOURNAL: path.join(TMP, 'claude.jsonl'), FAUX_ERP_JOURNAL: path.join(TMP, 'erp.jsonl'),
  FAUX_COCKPIT_JOURNAL: path.join(TMP, 'cockpit.jsonl'), TROOPER_SANS_SYNCHRO_AUTO: '1',
});
delete env.ANTHROPIC_API_KEY;
execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), path.join(TMP, 'site')], { stdio: 'ignore' });
execFileSync('php', ['-r', `require '${DEPOT}/trooper/src/tout.php'; tr_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);`], { env });
const serveurs = [
  spawn('php', ['-S', `127.0.0.1:${PE}`, path.join(DEPOT, 'trooper/tests/faux_erp.php')], { env, stdio: 'ignore' }),
  spawn('php', ['-S', `127.0.0.1:${PC}`, path.join(DEPOT, 'trooper/tests/faux_claude.php')], { env, stdio: 'ignore' }),
  spawn('php', ['-S', `127.0.0.1:${PK}`, path.join(DEPOT, 'trooper/tests/faux_cockpit.php')], { env, stdio: 'ignore' }),
  spawn('php', ['-S', `127.0.0.1:${PS}`, '-t', path.join(TMP, 'site')], { env, stdio: 'ignore', cwd: path.join(TMP, 'site') }),
];
const finir = () => { serveurs.forEach(s => s.kill()); fs.rmSync(TMP, { recursive: true, force: true }); };
const echecs = [];
const verifier = (ok, quoi) => { console.log(ok ? '  ✓' : '  ✗', quoi); if (!ok) echecs.push(quoi); };

(async () => {
  await new Promise(r => setTimeout(r, 800));
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const espionner = (p, nom) => {
    p.on('pageerror', e => { console.log('ERREUR JS', nom, e.message); echecs.push(nom + ' : ' + e.message); });
    p.on('response', r => { if (r.status() >= 400 && /trooper/.test(r.url())) console.log('HTTP', r.status(), r.url().replace(/^https?:\/\/[^/]+/, '')); });
  };
  const photo = async (p, nom) => { await p.waitForTimeout(400); await p.evaluate(() => document.fonts.ready); await p.screenshot({ path: path.join(SORTIE, nom + '.png') }); console.log('✓', nom); };
  const reponse = p => p.waitForFunction(() => !document.querySelector('.trf-bas input[disabled]') && document.querySelectorAll('.trf-toi').length > 0
    && !document.querySelector('.trf-attente'), null, { timeout: 60000 });
  const boite = (p, sel) => p.evaluate(s => { const e = document.querySelector(s); return e ? e.getBoundingClientRect().toJSON() : null; }, sel);

  // ── Le lecteur des vidéos du dashboard magasin ──
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const d = await ctx.newPage();
  espionner(d, 'dashboard');
  await d.goto(`${SITE}/dashboard/?shop=4&vue=equipe`);
  await d.waitForSelector('.db-vt h1', { timeout: 30000 });
  await d.addStyleTag({ content: '.tu-annonce{display:none!important}' });
  await d.waitForTimeout(1500);
  verifier(!(await d.$('.trf-ag')), 'dashboard : pas de Formateur hors du lecteur');
  await d.evaluate(() => window.DashTutos.ouvrir('equipe-horaires'));
  await d.waitForSelector('.tu-trf .trf-ag', { timeout: 15000 });
  await d.waitForTimeout(1200);
  await d.evaluate(() => { const v = document.querySelector('.tu-video'); if (v) { v.pause(); } });
  let f = await boite(d, '.tu-fen'), v = await boite(d, '.tu-video'), a = await boite(d, '.trf-ag');
  verifier(Math.round(f.width) === 1276, 'lecteur fermé : la fenêtre s’élargit à 1276 px (' + Math.round(f.width) + ')');
  verifier(a.left >= v.right + 10 && Math.abs(a.bottom - v.bottom) < 2, 'lecteur fermé : le Formateur à côté de la vidéo, les pieds à son bas');
  await photo(d, 'code-1-lecteur');
  await d.click('.trf-ag .trf-por');
  await d.waitForSelector('[data-trf-cx="tel"]');
  await photo(d, 'code-2-lecteur-connexion');
  await d.fill('[data-trf-cx="tel"]', '0470000003');
  await d.fill('[data-trf-cx="mdp"]', 'franchise-secret');
  await d.click('[data-trf="connecter"]');
  await d.waitForSelector('.trf-puce');
  f = await boite(d, '.tu-fen'); v = await boite(d, '.tu-video'); const sc = await boite(d, '.trf-sc');
  verifier(f.width > 1300 && sc.left >= v.right + 10 && Math.abs(sc.top - v.top) < 2 && Math.abs(sc.height - Math.max(v.height, 400)) < 3,
    'lecteur ouvert : la conversation à côté de la vidéo, à sa hauteur ; la vidéo entière (' + Math.round(v.width) + ' × ' + Math.round(v.height) + ')');
  verifier(/Tu regardes « Mon équipe : faire ses horaires »/.test(await d.textContent('.trf-fil')), 'lecteur ouvert : il sait quelle vidéo est ouverte');
  await photo(d, 'code-3-lecteur-ouvert');
  await d.click('.trf-puce >> text=Résume la vidéo');
  await reponse(d);
  await photo(d, 'code-4-lecteur-reponse');
  const journal = () => fs.readFileSync(env.FAUX_JOURNAL, 'utf8').split('\n').filter(Boolean).map(l => { try { return JSON.stringify(JSON.parse(l)); } catch (e) { return l; } }).join('\n');
  const ctxClaude = journal();
  verifier(/lecteur des vidéos du dashboard du magasin, la vidéo « Mon équipe : faire ses horaires » ouverte \(id equipe-horaires/.test(ctxClaude), 'Trooper : le contexte dit la vidéo ouverte');
  // Une vidéo qu'il cite s'ouvre dans ce lecteur, la conversation reste ouverte à côté.
  const lien = await d.$('.trf-fil a[data-trf-lien^="#/videos/v/"]');
  verifier(!!lien && !(await lien.getAttribute('target')), 'une vidéo citée : un lien vers ce lecteur');
  if (lien) {
    await lien.click();
    await d.waitForTimeout(800);
    verifier(/Les responsabilités/.test(await d.textContent('.tu-f-h h3')) && !!(await d.$('.tu-trf .trf-sc')) && (await d.$$('.trf-toi')).length === 1,
      'le lien ouvre la vidéo dans le lecteur ; la conversation reste');
    await d.evaluate(() => { const v = document.querySelector('.tu-video'); if (v) { v.pause(); } });
    await photo(d, 'code-5-lecteur-autre-video');
  }
  // Échap dans la conversation la ferme, sans fermer le lecteur ; Échap ensuite ferme le lecteur, et le Formateur avec.
  await d.focus('.trf-bas input');
  await d.keyboard.press('Escape');
  await d.waitForTimeout(200);
  verifier(!!(await d.$('.tu-fen')) && !(await d.$('.trf-sc')) && !!(await d.$('.tu-trf .trf-ag')), 'Échap : la conversation se ferme, le lecteur reste');
  await d.keyboard.press('Escape');
  await d.waitForTimeout(200);
  verifier(!(await d.$('.tu-fen')) && !(await d.$('.trf-ag')) && !(await d.evaluate(() => document.body.classList.contains('trf-la'))), 'Échap : le lecteur se ferme, le Formateur aussi');
  // Moins de 1000 px : la colonne passe sous la vidéo.
  await d.setViewportSize({ width: 900, height: 900 });
  await d.evaluate(() => window.DashTutos.ouvrir('equipe-horaires'));
  await d.waitForSelector('.tu-trf .trf-ag');
  await d.waitForTimeout(500);
  v = await boite(d, '.tu-video'); a = await boite(d, '.trf-ag');
  verifier(a.top >= v.bottom, 'écran étroit : le Formateur sous la vidéo');
  await d.close();
  await ctx.close();

  // ── La tablette du magasin, onglet Manuel ──
  // Ses lectures (../api/cockpit/formation/sop/tablette/*) : les documents du dépôt ; le PIN du magasin « 123456 » ouvre
  // l'appareil de la tablette Halle (le jeton que le faux cockpit reconnaît, côté Trooper).
  const DOCS = documents();
  const entetesTab = [];
  const tctx = await b.newContext({ viewport: { width: 1180, height: 820 }, deviceScaleFactor: 2, hasTouch: true, locale: 'fr-BE' });
  await tctx.route('**/api/cockpit/**', r => {
    const req = r.request(), pth = new URL(req.url()).pathname.replace(/^.*\/api\/cockpit/, '');
    const ouvert = req.headers()['x-tablette'] === JETON;
    if (pth === '/formation/sop/tablette/init') {
      return r.fulfill({ json: { magasin: ouvert ? { id: '12', nom: 'Halle' } : null, poste: null, postes: ['cuisson', 'production', 'vente', 'nettoyage'], personnes: [],
        sops: [...DOCS.values()].map(x => x.ligne).filter(s => s.statut !== 'brouillon'), pinPanel: false } });
    }
    if (pth === '/formation/sop/tablette/appareil/ouvrir') {
      return (req.postDataJSON() || {}).pin === '123456' ? r.fulfill({ json: { jeton: JETON, magasin: { id: 7, nom: 'Halle', shop: '12' } } })
        : r.fulfill({ status: 403, json: { error: 'PIN du magasin inconnu.', code: 'pin' } });
    }
    const m = pth.match(/^\/formation\/sop\/tablette\/sop\/([\w-]{1,40})$/);
    if (m && DOCS.get(m[1])) { const x = DOCS.get(m[1]); return r.fulfill({ json: Object.assign({}, x.ligne, { contenu: x.contenu }) }); }
    return r.fulfill({ status: 404, json: { erreur: 'absent du banc' } });
  });
  await tctx.route('**/trooper/api/formateur.php*', r => { entetesTab.push(r.request().headers()['x-tablette'] || ''); return r.continue(); });
  const t = await tctx.newPage();
  espionner(t, 'tablette');
  await t.goto(`${SITE}/formation/sop/tablette.html`);
  await t.waitForSelector('text=Manuel', { timeout: 30000 });
  await t.waitForTimeout(800);
  verifier(!(await t.$('.trf-ag')), 'tablette : pas de Formateur dans Ouverture, Journée, Fermeture');
  await t.click('text=Manuel');
  await t.waitForTimeout(300);
  await t.click('[data-mansous="fr"]');
  await t.waitForTimeout(300);
  verifier(!(await t.$('.trf-ag')), 'tablette : pas de Formateur dans Manuel › Franchisé (ni Consultant)');
  await t.click('text=Manuel opératoire');
  await t.waitForSelector('.trf-ag.ligne');
  await t.waitForTimeout(600);
  await photo(t, 'code-6-tablette-manuel');

  // Un article ouvert (le lien direct de la tablette : ?sop=<id>) : en petit, dans la bande au-dessus des deux gros boutons.
  await t.goto(`${SITE}/formation/sop/tablette.html?sop=art-photos-qualite`);
  await t.waitForSelector('.tb-carte');
  await t.waitForSelector('.trf-ag.ligne');
  await t.waitForTimeout(1000);
  let carte = await boite(t, '.tb-carte'), pied = await boite(t, '.tb-pied'), ag = await boite(t, '.trf-ag');
  verifier(ag.top >= carte.bottom - 1 && ag.bottom <= pied.top, 'article : le Formateur entre la carte et les boutons, rien ne les couvre');
  await photo(t, 'code-7-tablette-article');
  await t.click('.trf-ag .trf-por');
  await t.waitForSelector('[data-trf-cx="pin"]');
  verifier(entetesTab.length > 0 && entetesTab.every(h => h === 'aucun'), 'sans appareil ouvert : la tablette envoie « aucun », jamais la session de quelqu’un');
  await photo(t, 'code-8-tablette-pin');
  await t.fill('[data-trf-cx="pin"]', '111111');
  await t.click('[data-trf="connecter"]');
  await t.waitForFunction(() => (document.querySelector('.trf-err') || {}).textContent);
  verifier(/PIN du magasin inconnu/.test(await t.textContent('.trf-err')), 'un PIN faux : refusé, dit dans la bulle');
  await t.fill('[data-trf-cx="pin"]', '123456');
  await t.click('[data-trf="connecter"]');
  await t.waitForSelector('.trf-puce');
  await t.waitForTimeout(600);
  verifier(await t.evaluate(j => localStorage.getItem('foTablette') === j, JETON), 'le PIN du magasin a ouvert l’appareil (jeton gardé sur la tablette)');
  verifier(/Tu lis « Les photos de contrôle », partie 1 sur \d+/.test(await t.textContent('.trf-fil')), 'il sait quel article et quelle partie on lit');
  carte = await boite(t, '.tb-carte'); const scT = await boite(t, '.trf-sc'); const zone = await boite(t, '.tb-zone');
  verifier(carte.right <= scT.left - 8 && Math.abs(scT.top - zone.top - 16) < 2, 'ouvert : la carte se replie à gauche, la conversation à droite, à sa hauteur');
  await photo(t, 'code-9-tablette-ouvert');
  await t.click('.trf-puce >> text=Explique-moi cette étape');
  await reponse(t);
  verifier(entetesTab[entetesTab.length - 1] === JETON, 'la question part avec le jeton de l’appareil');
  await photo(t, 'code-10-tablette-reponse');
  // Changer d'étape (flèche du clavier hors de la saisie) : la conversation reste ouverte et à sa place.
  await t.evaluate(() => document.activeElement && document.activeElement.blur());
  await t.keyboard.press('ArrowRight');
  await t.waitForTimeout(500);
  verifier(/Partie 2/.test(await t.textContent('.tb-ou')) && !!(await t.$('.trf-sc')) && (await t.$$('.trf-toi')).length === 1, 'étape suivante : la conversation reste ouverte');
  // Le néerlandais : la tablette en NL, une nouvelle conversation ; il répond en néerlandais.
  await t.click('.tb-bascule [data-l="nl"]');
  await t.waitForTimeout(300);
  await t.click('[data-trf="nouvelle"]');
  await t.waitForSelector('.trf-puce >> text=Leg deze stap uit');
  await t.click('.trf-puce >> text=Leg deze stap uit');
  await reponse(t);
  verifier(/Deze stap in het kort/.test(await t.textContent('.trf-fil')), 'en néerlandais : il répond en néerlandais');
  await photo(t, 'code-11-tablette-nl');
  const ctxT = journal();
  verifier(/la tablette du magasin, onglet Manuel, « Operationeel handboek », le document « [^»]+ » ouvert, partie 2 sur/.test(ctxT) && /réponds en néerlandais/.test(ctxT),
    'Trooper : le contexte dit l’article, la partie et la langue');
  // Le lien de l'article dans sa réponse s'ouvre sur la tablette.
  const lienArt = await t.$('.trf-fil a[data-trf-lien^="#/m/"]');
  verifier(!!lienArt && !(await lienArt.getAttribute('target')), 'un article cité : un lien vers la tablette');
  // En portrait : la conversation en bas, la carte garde une marge de sa hauteur.
  await t.setViewportSize({ width: 820, height: 1180 });
  await t.waitForTimeout(500);
  const scP = await boite(t, '.trf-sc'), zP = await boite(t, '.tb-zone');
  verifier(scP.left < 20 && scP.right > 800 && scP.bottom <= zP.bottom, 'portrait : la conversation en bas de l’écran, au-dessus des boutons');
  await photo(t, 'code-12-tablette-portrait');
  // Échap la ferme ; « Toutes les parties » le cache.
  await t.setViewportSize({ width: 1180, height: 820 });
  await t.focus('.trf-bas input');
  await t.keyboard.press('Escape');
  await t.waitForTimeout(200);
  verifier(!(await t.$('.trf-sc')) && !!(await t.$('.trf-ag')), 'Échap : la conversation se ferme, il reste là');
  await t.click('[data-a="sommaire"]');
  await t.waitForTimeout(300);
  verifier(!(await t.$('.trf-ag')), 'le tiroir « Toutes les parties » ouvert : il s’efface');
  await t.close();

  // Dix minutes sans geste : la conversation est oubliée (la tablette est partagée). L'horloge de la page est avancée.
  const t2 = await tctx.newPage();
  espionner(t2, 'tablette (10 min)');
  await t2.clock.install();
  await t2.goto(`${SITE}/formation/sop/tablette.html?sop=art-photos-qualite`);
  await t2.waitForSelector('.trf-ag.ligne', { timeout: 30000 });
  await t2.click('.trf-ag .trf-por');
  await t2.waitForSelector('.trf-puce');
  await t2.click('.trf-puce >> nth=1');   // « Pose-moi 3 questions » (la tablette est restée en néerlandais : « Stel me 3 vragen »)
  await t2.waitForSelector('.trf-toi');
  await t2.clock.runFor(10 * 60 * 1000 + 2000);
  await t2.waitForTimeout(300);
  verifier(!(await t2.$('.trf-sc')) && !!(await t2.$('.trf-ag')), 'dix minutes sans geste : la conversation est oubliée');
  await t2.click('.trf-ag .trf-por');
  await t2.waitForSelector('.trf-puce');
  verifier((await t2.$$('.trf-toi')).length === 0, '… la suivante part d’une conversation neuve');
  await tctx.close();

  await b.close();
  finir();
  if (echecs.length) { console.log('\n' + echecs.length + ' échec(s)'); process.exit(1); }
  console.log('\nTout est vérifié.');
})().catch(e => { console.error(e); finir(); process.exit(1); });
