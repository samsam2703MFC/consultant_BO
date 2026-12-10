/* Demande de Sam du 06/12/2026, devant dashboard › Assistant IA (Corbais) : « l'agent doit être capable de créer des posts
 * en nombre, de les poster », « il doit travailler de la même façon [que Troop], mais bloqué sur le shop en question et
 * les directives de la marque », « les agents doivent rester dans leur spécialisation, sinon transfert vers un autre
 * agent », « un magasin ne peut influer sur les règles des agents », « les actions n'engagent que des actions ou
 * fonctions spécifiques des agents ». L'avant et l'après, RIEN N'EST CODÉ : l'après est dessiné dans la vraie page (HTML
 * et CSS injectés).
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc
 * (assistant-boutons/fabriquer.php). Les réponses de l'agent sont FICTIVES, à la forme exacte du serveur ; les visuels
 * des posts sont des rendus de la maquette du Marketing (docs/maquettes/trooper-cm/rendus), pas des posts réels.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/assistant-cm-posts/capturer.cjs <banc> [dossier des rendus du Marketing]
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const RENDUS = process.argv[3] || path.join(__dirname, '../../../../marketing/app/docs/maquettes/trooper-cm/rendus');
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer.cjs <dossier du banc> [rendus]'); process.exit(2); }
const { APRES, CSS_APRES } = require('./apres');

const CM = { id: 'community-manager', nom: 'Community manager', portrait: '/trooper/metiers/trooper_M04-direction_MET-26_community-manager_H5-pas-content-du-tout.svg', humeur: 5, devine: false };
/* Avant : la réponse d'aujourd'hui à « Quels produits mettre en avant sur mes réseaux ? » (la forme du serveur ; les
 * chiffres sont fictifs). La priorité 2 renvoie à « Voir mes produits » : une page qui n'est pas du community manager. */
const Q_AVANT = 'Quels produits mettre en avant sur mes réseaux ?';
const R_AVANT = { titre: 'Votre champion : le cougnou sucre et chocolat', resume: 'C’est le sucre et chocolat qui gagne, mais de très peu : le cougnou au sucre le talonne, et pas un seul post n’en parle.',
  chiffres: [{ valeur: '≈ 770', libelle: 'Sucre et chocolat vendus en deux semaines' }, { valeur: '≈ 710', libelle: 'Cougnous au sucre vendus en deux semaines' }, { valeur: '≈ 200', libelle: 'Cougnous à la cannelle, loin derrière' }],
  points: [{ titre: 'Le premier', texte: 'Le sucre et chocolat est en tête, avec environ 1 950 € de ventes en deux semaines.' }, { titre: 'La cannelle traîne', texte: 'Elle se vend presque quatre fois moins que le champion : c’est elle qu’il faut mettre en avant.' }],
  priorites: [{ titre: 'Mettre le sucre et chocolat en tête du post 1', constat: 'C’est votre cougnou le plus vendu, et pourtant vous êtes à 0 % de votre quota de posts cette semaine.', gain: '', ecran: 'aucun' },
    { titre: 'Faire découvrir la cannelle avec le post 3', constat: 'Il s’en est vendu à peine 200 en deux semaines : le sondage en commentaire peut la sortir de l’ombre.', gain: '', ecran: 'produits' }],
  conclusion: 'Demain, vous photographiez le sucre et chocolat pour le post 1, sans attendre.', suites: ['Quel cougnou se vend le mieux le week-end ?', 'Combien de 4+1 cougnous ai-je vendus ?'], visuels: [], sources: [], sansReponse: false };

const CSS = `.tu-annonce, .db-maj { display: none !important; }` + CSS_APRES;

async function contexte(b, reponse) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const f = path.join(RENDUS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin', r => r.request().method() === 'POST'
    ? r.fulfill({ status: 200, json: { reponse: reponse.r, question: 731, luLe: '2026-11-19 15:40', agent: reponse.agent || CM } }) : r.fallback());
  return ctx;
}
const photo = async (p, nom, h) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: h || 900 } }); console.log('✓', nom, p.err.length ? p.err : ''); };

/** Ouvre l'Assistant IA, clique le community manager, pose la question ; rend la page, la réponse à l'écran. */
async function poser(b, question, reponse) {
  const ctx = await contexte(b, reponse);
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: CSS });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  if (question) {
    const champ = p.locator('#db-ia-page input[placeholder^="Posez votre question"]').first();
    await champ.fill(question); await champ.press('Enter');
    await p.waitForSelector('#db-ia-page .ia-rep .ia-res', { timeout: 30000 });
  }
  await p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 });
  await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880);
  return p;
}
const voir = (p, sel, fin) => p.evaluate(([s, fin]) => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: fin ? 'end' : 'start' }); window.scrollBy(0, fin ? 24 : -70); } }, [sel, !!fin]);

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const seul = process.argv[4] || '';
  // --- Avant ---
  if (!seul || seul === 'avant') {
    let p = await poser(b, null, { r: R_AVANT });
    await photo(p, 'avant-1-agent', 620); await p.context().close();
    p = await poser(b, Q_AVANT, { r: R_AVANT });
    await voir(p, '#db-ia-page .ia-rep'); await photo(p, 'avant-2-reponse'); await p.context().close();
  }
  // --- Après (dessiné) ---
  for (const e of APRES) {
    if (seul && seul !== 'apres' && seul !== e.nom) { continue; }
    const p = await poser(b, e.question || null, { r: e.reponse || R_AVANT, agent: e.agent });
    // dans tous les écrans d'après : le bouton du community manager lance sa fonction, plus la page « Créer un post »
    await p.evaluate(() => { const b = document.querySelector('#db-ia-page .ag-d-k tr .db-btn'); if (b) { b.textContent = 'Préparer mes posts ›'; } });
    await p.evaluate(e.dessiner, e.donnees || {});
    await p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
    if (e.voir) { await voir(p, e.voir, e.fin); }
    await photo(p, e.nom, e.hauteur); await p.context().close();
  }
  await b.close();
})();
