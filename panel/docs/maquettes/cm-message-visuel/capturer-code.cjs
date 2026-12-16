/* « Le message du magasin sur le visuel, trois mises en page au choix », le CODE (16/12/2026, Sam : « Coder la maquette ») :
 * les gestes et les captures au banc, sur la vraie page du dashboard (le site assemblé), la fausse API des vidéos
 * (« Magasin démo ») et un relais simulé à la forme du serveur (agnEcran) ; les trois visuels sont ceux du vrai moteur
 * (banc/rendre_code.php). Rien en ligne.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   php panel/docs/maquettes/cm-message-visuel/banc/rendre_code.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/cm-message-visuel/capturer-code.cjs <rendus>
 *
 * code-1-trois.png : les trois mises en page, la Vitrine choisie ; code-2-mot.png : « Le mot du boulanger » choisi ;
 * code-3-programme.png : programmé, la mise en page dite ; code-4-avant.png : un Marketing d'avant, un visuel, comme avant.
 * Code 1 si un geste échoue. */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, RACINE = path.join(__dirname, '../../../..'), METIERS = path.join(RACINE, 'trooper/public/trooper/metiers');
const RENDUS = process.argv[2];
if (!RENDUS || !fs.existsSync(path.join(RENDUS, 'code-mot.jpg'))) { console.error('usage : node capturer-code.cjs <rendus>'); process.exit(2); }
const DEF = JSON.parse(execFileSync('php', ['-r', 'require "panel/src/assistant_agents.php"; echo json_encode(AGT_AGENTS, JSON_UNESCAPED_UNICODE);'], { cwd: RACINE }));
const FIC = ['', 'tres-content', 'content', 'neutre', 'pas-content', 'pas-content-du-tout'];
const IDS = ['community-manager', 'controle-qualite', 'animateur-reseau', 'assistant-direction', 'directeur-financier', 'formateur', 'assistant-technique',
  'specialiste-marketing', 'specialiste-vente', 'recruteur', 'acheteur', 'responsable-production'];
const portrait = id => `/trooper/metiers/trooper_M04-direction_${DEF[id].code}_${id}_H3-${FIC[3]}.svg`;
const EQUIPE = { magasin: 'Magasin démo', troop: true, agents: IDS.map(id => ({ id, nom: DEF[id].nom, fonction: DEF[id].fonction, manuel: DEF[id].moteur === 'manuel',
  rapport: false, portee: 'magasin', humeur: 3, humeurNom: 'neutre', score: null, mesureA: '15:25', phrase: '', portrait: portrait(id), questions: DEF[id].questions, aFaire: [] })) };
const CM = { id: 'community-manager', nom: DEF['community-manager'].nom, portrait: portrait('community-manager'), humeur: 3, devine: false };
const BUDGET = { lu: true, mois: '2026-12', moisNom: 'décembre', budget: 500, depense: 6, reste: 494, pct: 1, epuise: false, revient: '1ᵉʳ janvier', detail: { questions: 6, textes: 0, pub: 0 } };
const jour = i => new Date(Date.UTC(2026, 11, 14 + i)).toISOString().slice(0, 10);
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 0 }, brief: true, styles: [], buts: [], briefs: [],
  calendrier: { jours: Array.from({ length: 14 }, (_, i) => ({ jour: jour(i), ouvert: i > 1 && i !== 11, raison: i === 11 ? 'fermé' : 'trop proche', prevus: 0 })),
    places: { '2026-12-14': 3, '2026-12-21': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], validation: 'modele' }, modeles: [] };
const data = f => 'data:image/jpeg;base64,' + fs.readFileSync(path.join(RENDUS, f)).toString('base64');
const PHRASE = 'Nos bûches sont en magasin dès vendredi';
const REPONSE = { titre: 'Votre message', resume: 'Je vérifie votre message et je l’écris.', chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [], sansReponse: false };
/** L'annonce telle qu'agnEcran la rend : un Marketing d'aujourd'hui dessine les trois mises en page, un d'avant une image. */
const annonce = trois => ({ question: 731, message: 'Les bûches sont en magasin à partir de vendredi', phrase: 'Voilà ton message, dans le cadre.',
  affirmations: [{ cle: 'a1', dit: 'Les bûches', statut: 'ok', source: 'Bûche Chocolat – 4/6 personnes, 24,90 €, au webshop de Corbais', options: [] },
    { cle: 'a2', dit: 'En magasin à partir de vendredi', statut: 'ok', source: 'Vendredi 18 décembre : le magasin est ouvert, de 6 h à 18 h 30', options: [] }],
  titre: PHRASE, bandeau: 'Dès le vendredi 18 décembre', langues: ['fr'], page: ['fr'], complet: true, choix: {},
  textes: { fr: 'Nos bûches de Noël arrivent en vitrine. Dès ce vendredi 18 décembre, venez choisir la vôtre chez L’Atelier By Corbais. Ouvert de 6 h à 18 h 30, Grand Route 20.' },
  image: data('code-vitrine.jpg'), jour: jour(4), canaux: { fb: true, ig: true }, reecriture: '', programmable: true, raison: '', programme: null, cadre: [],
  charte: { statut: 'conforme', score: 96, message: '', version: 'communication-v1', premier: 'conforme', reecrit: false, lignes: [], regles: 14 },
  images: trois ? { vitrine: data('code-vitrine.jpg'), mot: data('code-mot.jpg'), rdv: data('code-rdv.jpg') } : [] });

let ko = 0;
const verifier = (ok, dit, detail) => { console.log((ok ? '  ok  ' : '  KO  ') + dit + (ok || detail == null ? '' : ' — ' + JSON.stringify(detail))); if (!ok) { ko++; } };
async function contexte(b, trois) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { programmer: [] };
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => r.fulfill({ status: 200, json: EQUIPE }));
  await ctx.route('**/api/cockpit/assistant/magasin/rapport*', r => r.fulfill({ json: {} }));
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: BUDGET }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin', r => { if (r.request().method() !== 'POST') { return r.fallback(); }
    return r.fulfill({ status: 200, json: { question: 731, luLe: '2026-12-16 10:40', agent: CM, reponse: REPONSE, annonce: { message: 'Les bûches sont en magasin à partir de vendredi' }, budget: BUDGET } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/annonce', r => r.fulfill({ status: 200, json: { annonce: annonce(trois), budget: BUDGET } }));
  await ctx.route('**/api/cockpit/assistant/magasin/annonce/programmer', r => { const c = r.request().postDataJSON(); vus.programmer.push(c);
    return r.fulfill({ status: 200, json: { programme: Object.assign({ jour: c.jour, heure: '11:00', statut: 'Programmé', titre: PHRASE, canaux: { fb: true, ig: true },
      semaine: { lundi: '2026-12-14', quota: 3, utilises: 1 }, deja: false }, c.mise ? { mise: c.mise } : {}) } }); });
  const p = await ctx.newPage(); p.err = []; p.vus = vus; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g, #db-ia-page .ia-eqb', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  const champ = p.locator('#db-ia-page form[data-iaform] input[type="text"]').first();
  await champ.fill('Fais un post pour les bûches, dis qu’elles sont en magasin à partir de vendredi'); await champ.press('Enter');
  await p.waitForSelector('.ia-ann-c .ia-afp-b', { timeout: 30000 });
  return p;
}
const photo = async (p, nom, sel, fin) => {
  await p.waitForFunction(() => [...document.querySelectorAll('.ia-ann-c img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
  await p.evaluate(() => document.fonts.ready);
  await p.evaluate(([s, fin]) => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: fin ? 'end' : 'start' }); window.scrollBy(0, fin ? 30 : -40); } }, [sel, !!fin]);
  await p.mouse.move(5, 880); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom);
};
const bouton = p => p.locator('.ia-ann-c [data-iaanngo2]').innerText();

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  let p = await contexte(b, true);
  verifier(await p.locator('.ia-ann-c [data-iaannmise]').count() === 3, 'trois mises en page sous le message');
  verifier(await p.locator('.ia-ann-c [data-iaannmise="vitrine"]').getAttribute('aria-pressed') === 'true', 'la Vitrine choisie par défaut');
  verifier(await bouton(p) === 'Programmer ce post · Vitrine', '« Programmer ce post · Vitrine »', await bouton(p));
  verifier(/Votre phrase sur l’image : « Nos bûches sont en magasin dès vendredi »/.test((await p.locator('.ia-ann-c').innerText()).replace(/\u00a0/g, ' ')), 'la phrase de l’image est dite');
  verifier(/La phrase de l’image/.test(await p.locator('.ia-ann-c .ia-ann-t').last().innerText()), 'la charte : « La phrase de l’image · Conforme »');
  await photo(p, 'code-1-trois', '.ia-ann-c h4:nth-of-type(2)');
  await p.locator('.ia-ann-c [data-iaannmise="mot"]').click();
  verifier(await p.locator('.ia-ann-c [data-iaannmise="mot"]').getAttribute('aria-pressed') === 'true' && await p.locator('.ia-ann-c .ia-ann-mi.on').count() === 1, 'un clic choisit « Le mot du boulanger », une seule choisie');
  verifier(await bouton(p) === 'Programmer ce post · Le mot du boulanger', 'le bouton dit la mise en page', await bouton(p));
  verifier(await p.evaluate(() => document.activeElement && document.activeElement.dataset.iaannmise) === 'mot', 'le focus reste sur la carte choisie');
  await p.locator(`.ia-ann-c [data-iaannj="${jour(4)}"]`).click();
  await photo(p, 'code-2-mot', '.ia-ann-c h4:nth-of-type(2)');
  await p.locator('.ia-ann-c [data-iaanngo2]').click();
  await p.waitForSelector('.ia-ann-c .ia-afp-ok', { timeout: 15000 });
  const c = p.vus.programmer[0] || {};
  verifier(c.mise === 'mot' && c.jour === jour(4) && !('image' in c) && !('titre' in c), 'la programmation n’emporte que la mise en page et le jour (rien du visuel)', c);
  verifier(/Le mot du boulanger/.test(await p.locator('.ia-ann-c .ia-afp-ok').innerText()), '« Programmé … · Le mot du boulanger »');
  verifier(await p.locator('.ia-ann-c [data-iaannmise]:not([disabled])').count() === 0, 'programmé : les mises en page sont figées');
  await photo(p, 'code-3-programme', '.ia-ann-c .ia-afp-b', true);
  verifier(p.err.length === 0, 'aucune erreur de la page', p.err);
  await p.context().close();

  p = await contexte(b, false);
  verifier(await p.locator('.ia-ann-c [data-iaannmise]').count() === 0 && await p.locator('.ia-ann-c .ia-afp-v img').count() === 1, 'un Marketing d’avant : un visuel, pas de choix');
  verifier(await bouton(p) === 'Programmer ce post', '« Programmer ce post », comme avant', await bouton(p));
  await photo(p, 'code-4-avant', '.ia-ann-c h4:nth-of-type(2)');
  await p.locator('.ia-ann-c [data-iaanngo2]').click();
  await p.waitForSelector('.ia-ann-c .ia-afp-ok', { timeout: 15000 });
  verifier(!('mise' in (p.vus.programmer[0] || {})), 'sans mises en page, rien de plus ne part', p.vus.programmer);
  verifier(p.err.length === 0, 'aucune erreur de la page', p.err);
  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vert');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
