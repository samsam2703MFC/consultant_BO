/* « Le message du magasin : écrire mon texte, corrigé, trois versions au choix », le CODE (17/12/2026, Sam : « Coder la
 * maquette ») : les gestes et les captures au banc, sur la vraie page du dashboard (le site assemblé), la fausse API des
 * vidéos (« Magasin démo ») et un relais simulé à la forme du serveur (agnEcran, agnLibreEcran) ; les visuels sont ceux du
 * vrai moteur (cm-message-visuel/banc/rendre_code.php). Rien en ligne.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   php panel/docs/maquettes/cm-message-visuel/banc/rendre_code.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/cm-message-texte-libre/capturer-code.cjs <rendus>
 *
 * code-1-onglets.png : « Texte de Trooper » et « Mon texte » au-dessus du texte ; code-2-saisie.png : la case, le compteur
 * en or ; code-3-versions.png : corrigé, trois versions, la charte de la version ; code-4-programme.png : programmé avec
 * « Plus court ». Code 1 si un geste échoue. */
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


const SAISI = 'venez gouter nos buches de noel ce vendredi 18 decembre, dégustation toute la journé chez nous a corbais !!';
const VERSIONS = [
  { cle: 'corrige', nom: 'Votre texte, corrigé', textes: { fr: 'Venez goûter nos bûches de Noël ce vendredi 18 décembre : dégustation toute la journée chez nous, à Corbais !' }, manque: [], refus: '' },
  { cle: 'court', nom: 'Plus court', textes: { fr: 'Dégustation de nos bûches de Noël ce vendredi 18 décembre, toute la journée, chez nous à Corbais.' }, manque: [], refus: '' },
  { cle: 'chaleureux', nom: 'Plus chaleureux', textes: { fr: 'Ce vendredi 18 décembre, on vous attend chez nous à Corbais : venez goûter nos bûches de Noël, toutes disponibles. Ouvert de 6 h à 18 h 30.' }, manque: ['dégustation'], refus: '' }];
const CORR = [['gouter', 'goûter'], ['buches', 'bûches'], ['noel', 'Noël'], ['decembre', 'décembre'], ['journé', 'journée'], ['a corbais', 'à Corbais'], ['!!', '!']].map(([avant, apres]) => ({ avant, apres }));
const verdict = { statut: 'conforme', score: 95, message: '', version: 'communication-v1', premier: 'conforme', reecrit: false, lignes: [], regles: 14 };
const avecLibre = (a, choisi) => Object.assign({}, a, { libre: { saisi: SAISI, corrections: CORR, choisi, versions: VERSIONS, charte: choisi == null ? null : verdict }, libreMax: 500 });

let ko = 0;
const verifier = (ok, dit, detail) => { console.log((ok ? '  ok  ' : '  KO  ') + dit + (ok || detail == null ? '' : ' — ' + JSON.stringify(detail))); if (!ok) { ko++; } };
async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { programmer: [], texte: [], choisir: [] };
  let a = Object.assign(annonce(true), { libreMax: 500, libre: null });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => r.fulfill({ status: 200, json: EQUIPE }));
  await ctx.route('**/api/cockpit/assistant/magasin/rapport*', r => r.fulfill({ json: {} }));
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: BUDGET }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin', r => { if (r.request().method() !== 'POST') { return r.fallback(); }
    return r.fulfill({ status: 200, json: { question: 731, luLe: '2026-12-17 10:40', agent: CM, reponse: REPONSE, annonce: { message: 'Les bûches sont en dégustation le vendredi' }, budget: BUDGET } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/annonce', r => r.fulfill({ status: 200, json: { annonce: a, budget: BUDGET } }));
  await ctx.route('**/api/cockpit/assistant/magasin/annonce/texte', async r => { vus.texte.push(r.request().postDataJSON()); await new Promise(f => setTimeout(f, 400));
    a = avecLibre(a, 0); return r.fulfill({ status: 200, json: { annonce: a, budget: Object.assign({}, BUDGET, { depense: 7, reste: 493 }) } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/annonce/texte/choisir', r => { const c = r.request().postDataJSON(); vus.choisir.push(c);
    a = avecLibre(a, c.version); return r.fulfill({ status: 200, json: { annonce: a } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/annonce/programmer', r => { const c = r.request().postDataJSON(); vus.programmer.push(c);
    return r.fulfill({ status: 200, json: { programme: Object.assign({ jour: c.jour, heure: '11:00', statut: 'Programmé', titre: PHRASE, canaux: { fb: true, ig: true },
      semaine: { lundi: '2026-12-14', quota: 3, utilises: 1 }, deja: false, texte: a.libre && a.libre.choisi != null ? VERSIONS[a.libre.choisi].cle : undefined }, c.mise ? { mise: c.mise } : {}) } }); });
  const p = await ctx.newPage(); p.err = []; p.vus = vus; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g, #db-ia-page .ia-eqb', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  const champ = p.locator('#db-ia-page form[data-iaform] input[type="text"]').first();
  await champ.fill('Fais un post pour dire que les bûches sont en dégustation le vendredi'); await champ.press('Enter');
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
const bouton = p => p.locator('.ia-ann-c [data-iaanngo2]');

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const p = await contexte(b);
  verifier(await p.locator('.ia-ann-c [data-iaannong]').count() === 2, 'deux onglets : Texte de Trooper, Mon texte');
  verifier(await p.locator('.ia-ann-c [data-iaannong="trooper"]').getAttribute('aria-pressed') === 'true', '« Texte de Trooper » ouvert d’abord');
  await photo(p, 'code-1-onglets', '.ia-ann-c .ia-ann-o');
  await p.locator('.ia-ann-c [data-iaannong="libre"]').click();
  verifier(await p.evaluate(() => document.activeElement && document.activeElement.dataset.iaannlib === '1'), 'la case prend le focus');
  verifier(await bouton(p).isDisabled(), 'sans version choisie, « Programmer » est éteint');
  await p.locator('.ia-ann-c [data-iaannlib]').fill(SAISI + ' ' + 'x'.repeat(460 - SAISI.length));
  verifier(await p.locator('.ia-ann-c [data-iaanncpt]').getAttribute('class') === 'or', 'le compteur passe en or à 450');
  verifier(await p.locator('.ia-ann-c [data-iaannlib]').getAttribute('maxlength') === '500', 'la case s’arrête à 500');
  verifier(p.vus.texte.length === 0, 'rien ne part pendant la frappe');
  await photo(p, 'code-2-saisie', '.ia-ann-c .ia-ann-o');
  await p.locator('.ia-ann-c [data-iaannlib]').fill(SAISI);
  await p.locator('.ia-ann-c [data-iaannlib]').blur();
  await p.waitForSelector('.ia-ann-c .ia-ann-v', { timeout: 15000 });
  verifier(p.vus.texte.length === 1 && p.vus.texte[0].texte === SAISI && p.vus.texte[0].question === 731, 'quitter la case envoie le texte, une fois', p.vus.texte);
  verifier(await p.locator('.ia-ann-c .ia-ann-v').count() === 3, 'trois versions');
  verifier(await p.locator('.ia-ann-c .ia-ann-v.on').innerText().then(x => x.startsWith('Votre texte, corrigé')), '« Votre texte, corrigé » choisie d’office');
  verifier(await p.locator('.ia-ann-c [data-iaannv="2"]').isDisabled() && /Perd « dégustation »/.test(await p.locator('.ia-ann-c [data-iaannv="2"]').innerText()), 'une version qui perd « dégustation » ne se choisit pas, et le dit');
  verifier(/Corrigé : gouter goûter/.test(await p.locator('.ia-ann-c .ia-ann-cr').innerText()), 'les corrections sont dites');
  verifier(/Votre texte, corrigé/.test(await p.locator('.ia-ann-c .ia-ann-t').last().innerText()), 'la charte relit la version choisie');
  verifier(!(await bouton(p).isDisabled()), '« Programmer » s’allume');
  await p.locator('.ia-ann-c [data-iaannv="1"]').click();
  await p.waitForFunction(() => { const e = document.querySelector('.ia-ann-c .ia-ann-v.on'); return e && e.dataset.iaannv === '1'; }, null, { timeout: 10000 });
  verifier(p.vus.choisir.length === 1 && p.vus.choisir[0].version === 1, 'un clic choisit « Plus court »', p.vus.choisir);
  await photo(p, 'code-3-versions', '.ia-ann-c .ia-ann-o');
  await p.locator('.ia-ann-c [data-iaannong="trooper"]').click();
  await p.waitForFunction(() => !document.querySelector('.ia-ann-c .ia-ann-v'), null, { timeout: 10000 });
  verifier(p.vus.choisir.length === 2 && p.vus.choisir[1].version === null, '« Texte de Trooper » rend le sien (version null)', p.vus.choisir);
  await p.locator('.ia-ann-c [data-iaannong="libre"]').click();
  await p.waitForSelector('.ia-ann-c .ia-ann-v.on', { timeout: 10000 });
  verifier(p.vus.choisir.length === 3 && p.vus.choisir[2].version === 1, 'revenir à « Mon texte » reprend « Plus court »', p.vus.choisir);
  await p.locator(`.ia-ann-c [data-iaannj="${jour(4)}"]`).click();
  await bouton(p).click();
  await p.waitForSelector('.ia-ann-c .ia-afp-ok', { timeout: 15000 });
  verifier(p.vus.programmer.length === 1 && !('texte' in p.vus.programmer[0]), 'la programmation n’emporte aucun texte du navigateur', p.vus.programmer);
  verifier(/Votre texte · Plus court/.test(await p.locator('.ia-ann-c').innerText()), 'programmé : le texte parti est dit');
  await photo(p, 'code-4-programme', '.ia-ann-c .ia-afp-b', true);
  verifier(p.err.length === 0, 'aucune erreur de la page', p.err);
  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vert');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
