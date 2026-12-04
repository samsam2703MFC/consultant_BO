/* Les captures du CODE (04/12/2026, après la maquette validée — Sam : « ok valide, 1 oui, 2 ouvrir aux franchisés, 3 ici ») :
 * le vrai Formateur (trooper/public/trooper/formateur/formateur.js et .css ; dans le catalogue jusqu'au 04/12/2026, passé
 * dans Trooper pour servir aussi au dashboard et à la tablette : suite/) dans le vrai catalogue, qui parle au vrai
 * Trooper (trooper/public/trooper/api/formateur.php, src/formateur.php). Rien n'est posé par-dessus la page.
 *
 *   node formation/docs/maquettes/formateur-trooper/code.cjs
 *
 * Le banc, sans réseau ni base :
 *   - le site est assemblé (shared/bin/assembler_public.php) et servi par `php -S` ;
 *   - Trooper tourne sur SQLite (TROOPER_CONFIG), avec le faux ERP (connexion d'un franchisé : 0470000003) et le FAUX
 *     Claude des tests (trooper/tests/faux_claude.php) : les RÉPONSES des captures sont celles du faux serveur, écrites
 *     d'avance — seuls l'appel de l'outil videos_chercher (le vrai registre des vidéos) et le document résumé (les étapes de
 *     l'article tirées de formation/data/formation) viennent du dépôt. Le vrai Claude écrira autre chose ;
 *   - les lectures du catalogue (/formation/api/cockpit/…) : banc.cjs, depuis le dépôt. */
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawn, execFileSync } = require('child_process');
const { chromium } = require('playwright');
const { brancher, DEPOT } = require('./banc.cjs');

const SORTIE = __dirname;
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'formateur-code-'));
const [PS, PE, PC] = [8131, 8132, 8133];
const BASE = `http://127.0.0.1:${PS}/formation/catalogue/`;

fs.mkdirSync(path.join(TMP, 'donnees'));
fs.writeFileSync(path.join(TMP, 'config.php'), `<?php return ['dsn' => 'sqlite:${TMP}/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '${TMP}/donnees', 'boutiques' => '${TMP}/aucune'];\n`);
const env = Object.assign({}, process.env, {
  TROOPER_CONFIG: path.join(TMP, 'config.php'), TROOPER_ERP_URL: `http://127.0.0.1:${PE}/api/v1`, TROOPER_ANTHROPIC_URL: `http://127.0.0.1:${PC}`,
  FAUX_JOURNAL: path.join(TMP, 'claude.jsonl'), FAUX_ERP_JOURNAL: path.join(TMP, 'erp.jsonl'), TROOPER_SANS_SYNCHRO_AUTO: '1',
});
delete env.ANTHROPIC_API_KEY;
execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), path.join(TMP, 'site')], { stdio: 'ignore' });
execFileSync('php', ['-r', `require '${DEPOT}/trooper/src/tout.php'; tr_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);`], { env });
const serveurs = [
  spawn('php', ['-S', `127.0.0.1:${PE}`, path.join(DEPOT, 'trooper/tests/faux_erp.php')], { env, stdio: 'ignore' }),
  spawn('php', ['-S', `127.0.0.1:${PC}`, path.join(DEPOT, 'trooper/tests/faux_claude.php')], { env, stdio: 'ignore' }),
  spawn('php', ['-S', `127.0.0.1:${PS}`, '-t', path.join(TMP, 'site')], { env, stdio: 'ignore', cwd: path.join(TMP, 'site') }),
];
const finir = () => { serveurs.forEach(s => s.kill()); fs.rmSync(TMP, { recursive: true, force: true }); };

(async () => {
  await new Promise(r => setTimeout(r, 800));
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  await brancher(ctx);
  const p = await ctx.newPage();
  p.on('pageerror', e => console.log('ERREUR JS', e.message));
  p.on('response', r => { if (r.status() >= 400) console.log('HTTP', r.status(), r.url().replace(/^https?:\/\/[^/]+/, '')); });
  const photo = async nom => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(SORTIE, nom + '.png') }); console.log('✓', nom); };
  const reponse = async () => {
    await p.waitForFunction(() => !document.querySelector('.trf-bas input[disabled]') && document.querySelectorAll('.trf-toi').length > 0, null, { timeout: 60000 });
  };

  // La Médiathèque : il se présente ; un clic ; pas connecté : il demande qui l'on est ; le franchisé se connecte.
  await p.goto(BASE + '#/videos');
  await p.waitForSelector('.ct-mt-cat', { timeout: 30000 });
  await p.waitForSelector('.trf-ag');
  await p.evaluate(() => document.fonts.ready);
  await photo('code-1-mediatheque');
  await p.click('.trf-ag .trf-por');
  await p.waitForSelector('[data-trf-cx="tel"]');
  await photo('code-2-connexion');
  await p.fill('[data-trf-cx="tel"]', '0470000003');
  await p.fill('[data-trf-cx="mdp"]', 'franchise-secret');
  await p.click('[data-trf="connecter"]');
  await p.waitForSelector('.trf-puce');
  await photo('code-3-mediatheque-ouvert');
  await p.click('.trf-puce >> text=Faire les horaires');
  await reponse();
  await photo('code-4-mediatheque-reponse');

  // Le Manuel opératoire, ouvert sur un article (le lien direct : #/m/operatoire/d/<id>) ; il sait quel article on lit.
  await p.goto('about:blank');
  await p.goto(BASE + '#/m/operatoire/d/art-dash-caisse');
  await p.waitForSelector('#ct-livre', { timeout: 30000 });
  await p.waitForSelector('.trf-ag');
  await p.waitForTimeout(1500);
  await photo('code-5-manuel');
  await p.click('.trf-ag .trf-por');
  await p.waitForSelector('.trf-puce');
  await photo('code-6-manuel-ouvert');
  await p.click('.trf-puce >> text=Résume-le en 3 points');
  await reponse();
  await photo('code-7-manuel-reponse');

  // Au clavier : les flèches et Échap tapées dans le Formateur ne tournent pas les pages et ne quittent pas le manuel ;
  // Échap ferme le Formateur seulement.
  const avant = [await p.evaluate(() => location.hash), await p.textContent('header.ct-barre')];
  await p.focus('.trf-bas input');
  await p.keyboard.type('flèches');
  await p.keyboard.press('ArrowRight'); await p.keyboard.press('ArrowLeft'); await p.keyboard.press('Home');
  await p.waitForTimeout(400);
  const apres = [await p.evaluate(() => location.hash), await p.textContent('header.ct-barre')];
  console.log(avant[0] === apres[0] && avant[1] === apres[1] ? '✓ les flèches dans la saisie ne tournent pas les pages' : '✗ les pages ont tourné : ' + avant + ' → ' + apres);
  await p.keyboard.press('Escape');
  await p.waitForTimeout(300);
  const ferme = await p.evaluate(() => !document.querySelector('.trf-sc') && !!document.querySelector('.trf-ag') && location.hash.indexOf('#/m/operatoire') === 0);
  console.log(ferme ? '✓ Échap ferme le Formateur, le manuel reste ouvert' : '✗ Échap : ' + await p.evaluate(() => location.hash));

  // Ce qu'il a envoyé à Trooper (la page dite par l'écran) et ce que Trooper a demandé à Claude.
  const J = fs.readFileSync(path.join(TMP, 'claude.jsonl'), 'utf8').trim().split('\n').map(l => JSON.parse(l).body);
  console.log('appels à Claude :', J.length, '· modèle', J[0].model, '· outils', J[0].tools.map(t => t.name).join(', '));
  await b.close();
  finir();
})().catch(e => { console.error(e); finir(); process.exit(1); });
