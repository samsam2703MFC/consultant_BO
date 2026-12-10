/* « L'équipe en menu déroulant », le CODE (10/12/2026, Sam : « Frise et grille ») : les gestes et les captures au banc, sur la
 * vraie page du dashboard (le site assemblé), la fausse API des vidéos (« Magasin démo », chiffres fictifs) et une équipe
 * de démo bâtie sur AGT_AGENTS (src/assistant_agents.php), humeurs fictives. Rien en ligne.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/assistant-equipe-menu/capturer-code.cjs
 *
 * code-1-arrivee.png : sans agent, la grande rangée (inchangée) ; code-2-agent-ouvert.png : la barre ;
 * code-3-menu.png : le menu déroulé ; code-4-etroit.png : à 1100 px (sans frise). Code 1 si un geste échoue. */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, RACINE = path.join(__dirname, '../../../..'), METIERS = path.join(RACINE, 'trooper/public/trooper/metiers');
const DEF = JSON.parse(execFileSync('php', ['-r', 'require "panel/src/assistant_agents.php"; echo json_encode(AGT_AGENTS, JSON_UNESCAPED_UNICODE);'], { cwd: RACINE }));
const NOMS = ['', 'très content', 'content', 'neutre', 'pas content', 'pas content du tout'], FIC = ['', 'tres-content', 'content', 'neutre', 'pas-content', 'pas-content-du-tout'];
// humeurs fictives (le moins content d'abord, comme le serveur les range) ; « r » : l'humeur du réseau
const H = [['controle-qualite', 5], ['animateur-reseau', 4], ['community-manager', 4], ['assistant-direction', 4], ['directeur-financier', 4], ['formateur', 4, 'r'],
  ['assistant-technique', 3], ['specialiste-marketing', 3, 'r'], ['specialiste-vente', 3], ['recruteur', 2], ['acheteur', 2, 'r'], ['responsable-production', 2]];
const EQUIPE = { magasin: 'Magasin démo', troop: true, agents: H.map(([id, h, r]) => ({ id, nom: DEF[id].nom, fonction: DEF[id].fonction, manuel: DEF[id].moteur === 'manuel',
  rapport: false, portee: r ? 'reseau' : 'magasin', humeur: h, humeurNom: NOMS[h], score: null, mesureA: '15:25', phrase: '',
  portrait: `/trooper/metiers/trooper_M04-direction_${DEF[id].code}_${id}_H${h}-${FIC[h]}.svg`, aFaire: [], questions: DEF[id].questions })) };
const BUDGET = { lu: true, mois: '2026-11', moisNom: 'novembre', budget: 500, depense: 6, reste: 494, pct: 1, epuise: false, revient: '1ᵉʳ décembre', detail: { questions: 6, textes: 0, pub: 0 } };

let ko = 0;
const verifier = (ok, dit) => { console.log((ok ? '  ok  ' : '  KO  ') + dit); if (!ok) { ko++; } };
async function page(b, largeur) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: largeur, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => r.fulfill({ status: 200, json: EQUIPE }));
  await ctx.route('**/api/cockpit/assistant/magasin/rapport*', r => r.fulfill({ json: {} }));
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: BUDGET }));
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  return p;
}
const images = p => p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 });
const photo = async (p, nom) => { await images(p); await p.waitForTimeout(400); await p.evaluate(() => window.scrollTo(0, 0)); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
const haut = (p, s) => p.$eval(s, e => Math.round(e.getBoundingClientRect().top));

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  let p = await page(b, 1680);
  await p.mouse.move(5, 880);
  await photo(p, 'code-1-arrivee');
  const avant = await haut(p, '.ag-d.tq');
  verifier(!(await p.$('.ag-m')), 'sans agent : la grande rangée, pas de barre');

  await p.click('[data-iaagent="community-manager"]');
  await p.waitForSelector('.ag-m'); await p.mouse.move(5, 880);
  await photo(p, 'code-2-agent-ouvert');
  verifier(!(await p.$('#db-ia-page .ag-g')), 'agent ouvert : la rangée est repliée');
  const apres = await haut(p, '.ag-d.tq');
  verifier(avant - apres > 50, `les deux boîtes remontent de ${avant - apres} px`);
  verifier((await p.$$('.ag-fr button')).length === 11, 'la frise montre les onze autres');
  verifier(await p.$eval('.ag-sel', e => /Community manager/.test(e.textContent) && /pas content/.test(e.textContent)), 'le bouton dit l’agent et son humeur');
  verifier(await p.$eval('.ag-dd', e => e.hidden), 'le menu est fermé');

  // la question en cours de frappe reste quand le menu s'ouvre et se ferme
  await p.fill('.tq-s input', 'une question en cours');
  await p.click('.ag-sel');
  verifier(!(await p.$eval('.ag-dd', e => e.hidden)), 'un clic sur l’agent déroule le menu');
  verifier((await p.$$('.ag-dd .ag-it')).length === 12, 'les douze agents dans le menu');
  verifier(await p.evaluate(() => document.activeElement && document.activeElement.classList.contains('on')), 'l’agent ouvert a le focus');
  await p.mouse.move(5, 880);
  await photo(p, 'code-3-menu');
  await p.keyboard.press('ArrowLeft');
  verifier(await p.evaluate(() => /Animateur réseau/.test(document.activeElement.textContent)), '← : l’agent d’avant');
  await p.keyboard.press('ArrowDown');
  verifier(await p.evaluate(() => /Directeur financier/.test(document.activeElement.textContent)), '↓ : une rangée plus bas');
  await p.keyboard.press('Escape');
  verifier(await p.$eval('.ag-dd', e => e.hidden), 'Échap ferme le menu');
  verifier(await p.$eval('.tq-s input', e => e.value) === 'une question en cours', 'la question en cours de frappe est restée');
  await p.click('.ag-sel'); await p.mouse.click(1200, 800);
  verifier(await p.$eval('.ag-dd', e => e.hidden), 'un clic à côté ferme le menu');

  await p.click('.ag-sel'); await p.click('.ag-dd [data-iachoisir="community-manager"]');
  verifier(!!(await p.$('.ag-m')) && /Community manager/.test(await p.$eval('.ag-sel', e => e.textContent)), 'choisir l’agent déjà ouvert le garde ouvert');
  await p.click('.ag-sel'); await p.click('.ag-dd [data-iachoisir="directeur-financier"]');
  await p.waitForFunction(() => /Directeur financier/.test(document.querySelector('.ag-sel').textContent));
  verifier(await p.$eval('.tq-a-h b', e => e.textContent) === 'Directeur financier', 'le menu change d’agent');
  await p.click('.ag-fr [data-iachoisir="acheteur"]');
  await p.waitForFunction(() => /Acheteur/.test(document.querySelector('.ag-sel').textContent));
  verifier(true, 'la frise change d’agent');
  await p.click('.ag-sel'); await p.click('[data-iaequipe]');
  await p.waitForSelector('#db-ia-page .ag-g');
  verifier(!(await p.$('.ag-m')), '« Voir toute l’équipe en grand » rend la rangée');
  verifier(!p.err.length, 'aucune erreur dans la page' + (p.err.length ? ' : ' + p.err.join(' | ') : ''));

  // une fenêtre étroite : la frise et le lieu s'effacent, le menu tient dans la page
  p = await page(b, 1100);
  await p.click('[data-iaagent="community-manager"]'); await p.waitForSelector('.ag-m');
  verifier(await p.$eval('.ag-fr', e => getComputedStyle(e).display === 'none'), '1100 px : pas de frise');
  await p.click('.ag-sel'); await p.mouse.move(5, 880);
  verifier(await p.evaluate(() => { const d = document.querySelector('.ag-dd').getBoundingClientRect(); return d.right <= document.documentElement.clientWidth; }), '1100 px : le menu tient dans la page');
  await photo(p, 'code-4-etroit');
  await b.close();
  console.log(ko ? ko + ' KO' : 'tout est ok');
  process.exit(ko ? 1 : 0);
})();
