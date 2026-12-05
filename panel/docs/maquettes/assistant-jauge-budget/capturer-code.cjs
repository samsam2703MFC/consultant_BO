/* Les gestes du CODE (05/12/2026) : la jauge du budget IA du magasin. Rien n'est dessiné ici : la vraie page, le vrai
 * script. Seules les réponses du serveur sont FICTIVES, à sa forme exacte (agtBudgetDe, panel/src/assistant_agents.php :
 * mois, moisNom, budget, depense, reste, pct, epuise, revient, detail) — ni coefficient ni coût réel n'y figurent.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/assistant-jauge-budget/capturer-code.cjs <banc>
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), assert = require('assert');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <dossier du banc>'); process.exit(2); }

/** Le budget, à la forme du serveur. */
const budget = (depense, detail, epuise) => Object.assign({ mois: '2026-12', moisNom: 'décembre', budget: 500, depense, reste: epuise ? 0 : 500 - depense,
  pct: Math.min(100, Math.round(depense / 5)), epuise: !!epuise, revient: '1ᵉʳ janvier' }, detail ? { detail } : {});
const EPUISE = 'Le budget IA de décembre est épuisé : vos agents répondent de nouveau le 1ᵉʳ janvier.';
const vide = { chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [] };
const DIR = { id: 'assistant-direction', nom: 'Assistant de direction', portrait: '/trooper/metiers/trooper_M04-direction_MET-21_assistant-direction_H3-neutre.svg', humeur: 3, devine: true };
const Q = 'Quel est mon jour le plus faible ?';
const CSS = '.tu-annonce, .db-maj { display: none !important; }';

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  /** Une page neuve : `etat.lu` est ce que GET …/budget rend, `etat.question` ce que POST …/magasin rend ([statut, corps]). */
  async function ouvrir(etat, vp) {
    const { ctx } = await nouveauContexte(b, { viewport: vp || { width: 1440, height: 900 }, dsf: 2 });
    await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
      return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
    await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; }); return r.fulfill({ status: 200, json: E }); });
    etat.lectures = 0; etat.posts = [];
    await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => { etat.lectures++; assert.match(r.request().url(), /[?&]shop=\d+/); return r.fulfill({ status: 200, json: etat.lu }); });
    await ctx.route('**/api/cockpit/assistant/magasin', r => { if (r.request().method() !== 'POST') { return r.fallback(); }
      etat.posts.push(JSON.parse(r.request().postData())); const [code, corps] = etat.question; return r.fulfill({ status: code, json: corps }); });
    const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
    await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 }); await p.addStyleTag({ content: CSS });
    await p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 });
    await p.evaluate(() => document.fonts.ready);
    return p;
  }
  const photo = async (p, nom, h, garder) => { if (!garder) { await p.mouse.move(5, 880); } await p.waitForTimeout(350);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: p.viewportSize().width, height: h || 470 } }); console.log('✓', nom); };
  const jb = p => p.locator('#db-ia-page .jb').first();
  const champ = p => p.locator('#db-ia-page input[placeholder]').first();
  const erreurs = [];

  // 1. L'arrivée : la jauge dans l'en-tête de l'équipe, lue au serveur.
  const A = { lu: { lu: true, ...budget(88, { questions: 31, textes: 22, pub: 35 }) }, question: [200, { reponse: { titre: 'Votre jour le plus faible', resume: 'Le mardi : 1 240 € en moyenne sur quatre semaines.', ...vide, sansReponse: false }, question: 801, luLe: '2026-12-05 15:40', agent: DIR, budget: budget(89) }] };
  let p = await ouvrir(A);
  await p.waitForSelector('#db-ia-page .ag-h .jb');
  assert.match((await jb(p).innerText()).replace(/\s+/g, ' '), /Budget IA reste 412 € sur 500 €/);
  assert.strictEqual(await jb(p).getAttribute('class'), 'jb', 'ni bas ni vide à 412 €');
  assert.strictEqual(await p.locator('#db-ia-page .jb .bulle').isVisible(), false, 'la bulle est fermée sans survol');
  assert.ok(!/coef|réel|reel/i.test(await p.locator('#db-ia-page .ag-h').innerHTML()), 'ni coefficient ni coût réel à l’écran');
  await photo(p, 'code-1-arrivee');
  // 2. Au survol : le détail par usage.
  await jb(p).hover(); await p.waitForSelector('#db-ia-page .jb .bulle', { state: 'visible' });
  const bulle = (await p.locator('#db-ia-page .jb .bulle').innerText()).replace(/\s+/g, ' ');
  assert.match(bulle, /Questions aux agents 31 €/); assert.match(bulle, /Posts écrits avec Trooper 22 €/); assert.match(bulle, /Publicité des posts 35 €/); assert.match(bulle, /Utilisé en décembre 88 €/);
  assert.match(bulle, /repart à 500 € le 1ᵉʳ janvier/);
  await photo(p, 'code-2-survol', 470, true);
  // 3. Une question : sa réponse porte le budget, la jauge suit tout de suite, puis le détail est relu.
  const avant = A.lectures; A.lu = { lu: true, ...budget(89, { questions: 32, textes: 22, pub: 35 }) };
  await champ(p).fill(Q); await champ(p).press('Enter'); await p.waitForSelector('#db-ia-page .ia-rep .ia-res');
  await p.waitForFunction(() => /reste 411/.test(document.querySelector('#db-ia-page .jb')?.innerText || ''));
  await p.waitForTimeout(400);
  assert.ok(A.lectures > avant, 'le détail est relu après la question');
  await jb(p).focus(); assert.match((await p.locator('#db-ia-page .jb .bulle').innerText()).replace(/\s+/g, ' '), /Questions aux agents 32 €/, 'la bulle s’ouvre aussi au clavier, détail à jour');
  erreurs.push(...p.err); await p.context().close();

  // 4. Bientôt épuisé (20 % ou moins) : le montant en or.
  p = await ouvrir({ lu: { lu: true, ...budget(438, { questions: 120, textes: 98, pub: 220 }) }, question: [200, {}] });
  await p.waitForSelector('#db-ia-page .jb.bas');
  assert.match((await jb(p).innerText()).replace(/\s+/g, ' '), /reste 62 € sur 500 €/);
  assert.strictEqual(await champ(p).isDisabled(), false, 'la question reste ouverte tant qu’il reste du budget');
  await photo(p, 'code-3-bientot-epuise');
  erreurs.push(...p.err); await p.context().close();

  // 5. Épuisé à l'arrivée : la question est fermée jusqu'au 1er, les agents et leurs « à faire » restent.
  const E = { lu: { lu: true, ...budget(497, { questions: 150, textes: 107, pub: 240 }, true) }, question: [402, { error: EPUISE, code: 'BUDGET_IA_EPUISE', budget: budget(497, null, true) }] };
  p = await ouvrir(E);
  await p.waitForSelector('#db-ia-page .jb.vide');
  assert.match(await jb(p).innerText(), /Budget IA de décembre épuisé/);
  assert.strictEqual(await champ(p).isDisabled(), true, 'la question est fermée');
  assert.match(await champ(p).getAttribute('placeholder'), /épuisé : vos agents répondent de nouveau le 1ᵉʳ janvier/);
  const rapide = p.locator('#db-ia-page [data-iaq]').first();
  if (await rapide.count()) { await rapide.click({ force: true }).catch(() => {}); await p.waitForTimeout(300); }
  assert.strictEqual(E.posts.length, 0, 'aucune question ne part, par aucun bouton');
  assert.ok(await p.locator('#db-ia-page .ag-g img').count() >= 12, 'les agents restent');
  await photo(p, 'code-4-epuise', 700);
  await p.locator('#db-ia-page [data-iaagent]').first().click();
  await p.waitForTimeout(500);
  await photo(p, 'code-5-epuise-agent-ouvert', 760);
  assert.strictEqual(E.posts.length, 0);
  erreurs.push(...p.err); await p.context().close();

  // 6. Le budget se vide PENDANT la séance : le serveur refuse la question (402), l'écran se ferme sans proposer le bureau.
  const F = { lu: { lu: true, ...budget(496, { questions: 150, textes: 106, pub: 240 }) }, question: [402, { error: EPUISE, code: 'BUDGET_IA_EPUISE', budget: budget(497, null, true) }] };
  p = await ouvrir(F);
  await p.waitForSelector('#db-ia-page .jb.bas'); F.lu = { lu: true, ...budget(497, { questions: 151, textes: 106, pub: 240 }, true) };
  await champ(p).fill(Q); await champ(p).press('Enter');
  await p.waitForSelector('#db-ia-page .jb.vide');
  assert.strictEqual(F.posts.length, 1);
  assert.match(await p.locator('#db-ia-page').innerText(), /Le budget IA de décembre est épuisé : vos agents répondent de nouveau le 1ᵉʳ janvier\./);
  assert.strictEqual(await p.locator('.ia-hd').count(), 0, 'un refus de budget ne se transmet pas au bureau');
  assert.strictEqual(await champ(p).isDisabled(), true);
  await photo(p, 'code-6-refus-402', 900);
  erreurs.push(...p.err); await p.context().close();

  // 7. Troop muet : pas de jauge, la question reste ouverte. Sous 900 px : pas de jauge non plus, la fermeture tient.
  p = await ouvrir({ lu: { lu: false }, question: [200, {}] });
  await p.waitForTimeout(600);
  assert.strictEqual(await p.locator('#db-ia-page .jb').count(), 0, 'Troop muet : pas de jauge');
  assert.strictEqual(await champ(p).isDisabled(), false, 'Troop muet : la question passe');
  erreurs.push(...p.err); await p.context().close();

  console.log(erreurs.length ? 'ERREURS DE PAGE : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
  if (erreurs.length) { process.exit(1); }
})().catch(e => { console.error('ÉCHEC', e.message); process.exit(1); });
