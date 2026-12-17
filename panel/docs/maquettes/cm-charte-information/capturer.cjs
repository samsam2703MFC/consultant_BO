/* « La charte du réseau, pour information » (17/12/2026, Sam : « la charte réseau doit être information et pas bloquante »,
 * « Assistant IA seulement », « tout en information ») : l'avant et l'après au banc, sur la vraie page du dashboard (le site
 * assemblé), la fausse API des vidéos et un relais simulé à la forme du serveur ; le cas de Corbais (17/12/2026). Rien en ligne.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/cm-charte-information/capturer.cjs <rendus> [code]     (rendus : cm-message-visuel/banc/rendre_code.php)
 *
 * Avec « code » (le code fait) : code-apres.png, le vrai rendu sans retouche, et ses vérifications (code 1 si l'une échoue).
 *
 * avant.png : ce que voit Corbais aujourd'hui ; apres.png : la proposition (le serveur rend programmable, l'écran dit
 * « pour information ») ; planche.png : les deux côte à côte. */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, RACINE = path.join(__dirname, '../../../..'), METIERS = path.join(RACINE, 'trooper/public/trooper/metiers');
const RENDUS = process.argv[2];
if (!RENDUS || !fs.existsSync(path.join(RENDUS, 'code-vitrine.jpg'))) { console.error('usage : node capturer.cjs <rendus>'); process.exit(2); }
const DEF = JSON.parse(execFileSync('php', ['-r', 'require "panel/src/assistant_agents.php"; echo json_encode(AGT_AGENTS, JSON_UNESCAPED_UNICODE);'], { cwd: RACINE }));
const IDS = Object.keys(DEF);
const portrait = id => `/trooper/metiers/trooper_M04-direction_${DEF[id].code}_${id}_H3-neutre.svg`;
const EQUIPE = { magasin: 'Corbais', troop: true, agents: IDS.map(id => ({ id, nom: DEF[id].nom, fonction: DEF[id].fonction, manuel: DEF[id].moteur === 'manuel',
  rapport: false, portee: 'magasin', humeur: 3, humeurNom: 'neutre', score: null, mesureA: '10:25', phrase: '', portrait: portrait(id), questions: DEF[id].questions, aFaire: [] })) };
const CM = { id: 'community-manager', nom: DEF['community-manager'].nom, portrait: portrait('community-manager'), humeur: 3, devine: false };
const BUDGET = { lu: true, mois: '2026-12', moisNom: 'décembre', budget: 500, depense: 6, reste: 494, pct: 1, epuise: false, revient: '1ᵉʳ janvier', detail: { questions: 6, textes: 0, pub: 0 } };
const jour = i => new Date(Date.UTC(2026, 11, 14 + i)).toISOString().slice(0, 10);
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 0 }, brief: true, styles: [], buts: [], briefs: [],
  calendrier: { jours: Array.from({ length: 14 }, (_, i) => ({ jour: jour(i), ouvert: i > 1 && i !== 11, raison: i === 11 ? 'fermé' : 'trop proche', prevus: 0 })),
    places: { '2026-12-14': 3, '2026-12-21': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], validation: 'modele' }, modeles: [] };
const data = f => 'data:image/jpeg;base64,' + fs.readFileSync(path.join(RENDUS, f)).toString('base64');
const REPONSE = { titre: 'Votre message', resume: 'Je vérifie votre message et je l’écris.', chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [], sansReponse: false };
const LIGNE = { regle: 'forme-heures', libelle: 'Heures, adresse et dates exactes', issue: 'majeur', correction: 'Vérifiez les heures et l’adresse sur la fiche de la boutique.',
  constat: 'Les heures (6h-18h30) et l’adresse (Grand Route 20, Corbais) sont citées sans possibilité de vérification avec la fiche officielle de la boutique.' };
/** L'annonce de Corbais, telle qu'agnEcran la rend : avant, pas programmable ; après, programmable, le verdict gardé. */
const annonce = apres => ({ question: 731, message: 'Les bûches sont disponibles en magasin dès vendredi 18 décembre', phrase: 'Voilà ton message, dans le cadre.',
  affirmations: [{ cle: 'a1', dit: 'Les bûches, 24,90 €', statut: 'ok', source: 'TF Buddy, webshop de Corbais', options: [] },
    { cle: 'a2', dit: 'Disponibles dès vendredi 18 décembre', statut: 'magasin', source: 'dit par le magasin', options: [] }],
  titre: 'Nos bûches sont là dès vendredi', bandeau: 'Dès le vendredi 18 décembre', langues: ['fr'], page: ['fr'], complet: true, choix: {},
  textes: { fr: 'Les bûches sont disponibles en magasin dès vendredi 18 décembre. Chocolat, praliné & noisettes ou cheesecake & fruits des bois - passion : trois bûches pour 4 à 6 personnes, à 24,90 € chacune. Nous vous accueillons chez nous, Grand Route 20, 1435 Corbais, de 6h00 à 18h30 🍐' },
  image: data('code-vitrine.jpg'), jour: apres ? jour(4) : '', canaux: { fb: true, ig: true }, reecriture: '', programme: null, cadre: [],
  programmable: apres, raison: apres ? '' : 'Encore hors de la charte du réseau après réécriture : ce post ne part pas. Dites-le autrement.',
  charte: { statut: 'a_corriger', score: 72, message: '', version: 'af8281aacbcc', premier: 'a_corriger', reecrit: true, lignes: [LIGNE], regles: 29 },
  images: { vitrine: data('code-vitrine.jpg'), mot: data('code-mot.jpg'), rdv: data('code-rdv.jpg') } });

const CODE = process.argv[3] === 'code';
let ko = 0;
const verifier = (ok, dit, detail) => { console.log((ok ? '  ok  ' : '  KO  ') + dit + (ok || detail == null ? '' : ' — ' + JSON.stringify(detail))); if (!ok) { ko++; } };
async function capture(b, apres) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => r.fulfill({ status: 200, json: EQUIPE }));
  await ctx.route('**/api/cockpit/assistant/magasin/rapport*', r => r.fulfill({ json: {} }));
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: BUDGET }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin', r => { if (r.request().method() !== 'POST') { return r.fallback(); }
    return r.fulfill({ status: 200, json: { question: 731, luLe: '2026-12-17 10:40', agent: CM, reponse: REPONSE, annonce: { message: 'Les bûches sont disponibles dès vendredi' }, budget: BUDGET } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/annonce', r => r.fulfill({ status: 200, json: { annonce: annonce(apres), budget: BUDGET } }));
  const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g, #db-ia-page .ia-eqb', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  const champ = p.locator('#db-ia-page form[data-iaform] input[type="text"]').first();
  await champ.fill('Fais un post : les bûches sont disponibles dès vendredi 18 décembre'); await champ.press('Enter');
  await p.waitForSelector('.ia-ann-c .ia-afp-b', { timeout: 30000 });
  if (apres && CODE) {
    const t = await p.evaluate(() => { const c = document.querySelector('.ia-ann-c'); return { tout: c.innerText, bouton: c.querySelector('[data-iaanngo2]').disabled }; });
    verifier(!t.bouton, '« Programmer ce post » est allumé malgré l’écart');
    verifier(/pour information · version af8281aacbcc/.test(t.tout), 'le titre dit « pour information »');
    verifier(/Signalé, à votre appréciation/.test(t.tout) && !/Encore hors charte|ne part pas/.test(t.tout), 'l’écart est signalé, plus de « ne part pas »', t.tout);
    verifier(/Les autres règles\s+Conforme/.test(t.tout), '« Les autres règles · Conforme »');
    verifier(/\(un point signalé\)\. Rien ne part sans votre clic\./.test(t.tout), 'le pied dit « un point signalé »');
    verifier(err.length === 0, 'aucune erreur de la page', err);
  } else if (apres) {
    // La proposition, posée sur le rendu d'aujourd'hui : ce que l'écran dira.
    await p.evaluate(() => {
      const t = [...document.querySelectorAll('.ia-ann-c table.ia-ann-t')].pop(); const h = t.previousElementSibling;
      const sp = h.querySelector('span'); sp.textContent = 'pour information · ' + sp.textContent;
      t.querySelector('tr th:last-child').textContent = 'Ce qu’il en reste';
      t.querySelectorAll('td.ko').forEach(td => { td.className = 'at'; td.textContent = 'Signalé, à votre appréciation'; });
      const tr = document.createElement('tr'); tr.innerHTML = '<td>Les autres règles</td><td></td><td class="ok">Conforme</td>'; t.appendChild(tr);
      const m = t.parentElement.querySelector('p.m'); m.textContent = 'Pour information : la charte ne bloque rien. Trooper réécrit une fois ce qui est à corriger ; ce qui reste est signalé, vous décidez.';
      const b = document.querySelector('.ia-ann-c .ia-afp-b .m'); if (b) { b.textContent = 'Écrit par Trooper, relu contre les données et la charte du réseau (un point signalé). Rien ne part sans votre clic.'; }
    });
  }
  await p.waitForFunction(() => [...document.querySelectorAll('.ia-ann-c img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
  await p.evaluate(() => document.fonts.ready);
  const h = await p.evaluate(() => { const t = [...document.querySelectorAll('.ia-ann-c table.ia-ann-t')].pop(); return !!t; });
  if (!h) { throw new Error('pas de tableau de la charte'); }
  await p.evaluate(() => { const t = [...document.querySelectorAll('.ia-ann-c table.ia-ann-t')].pop(); t.previousElementSibling.scrollIntoView({ block: 'start' }); window.scrollBy(0, -20); });
  await p.mouse.move(5, 880); await p.waitForTimeout(300);
  const nom = apres ? (CODE ? 'code-apres' : 'apres') : 'avant';
  const zone = await p.evaluate(() => { const t = [...document.querySelectorAll('.ia-ann-c table.ia-ann-t')].pop(), h = t.previousElementSibling.getBoundingClientRect(),
    c = document.querySelector('.ia-ann-c').getBoundingClientRect(), f = document.querySelector('.ia-ann-c .ia-afp-b').getBoundingClientRect();
    return { x: c.left - 10, y: h.top - 14, width: c.width + 20, height: f.bottom - h.top + 28 }; });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: zone });
  const bouton = await p.locator('.ia-ann-c [data-iaanngo2]').isDisabled();
  console.log('✓', nom, '· Programmer', bouton ? 'éteint' : 'allumé', err.length ? '· erreurs ' + JSON.stringify(err) : '');
  await ctx.close();
}

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  if (CODE) { await capture(b, true); await b.close(); console.log(ko ? `\n${ko} KO` : '\ntout est vert'); process.exit(ko ? 1 : 0); }
  await capture(b, false); await capture(b, true);
  const p = await b.newPage({ viewport: { width: 2400, height: 900 }, deviceScaleFactor: 1 });
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  await p.setContent(`<body style="margin:0;padding:24px;background:#F4F1EC;font:15px system-ui;display:flex;gap:24px;align-items:flex-start">
    <figure style="margin:0;flex:1"><figcaption style="margin:0 0 8px;font-weight:600">Avant : en ligne à Corbais</figcaption><img src="${img('avant.png')}" style="width:100%;background:#fff"></figure>
    <figure style="margin:0;flex:1"><figcaption style="margin:0 0 8px;font-weight:600">Après : la charte pour information</figcaption><img src="${img('apres.png')}" style="width:100%;background:#fff"></figure></body>`);
  await p.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true });
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
