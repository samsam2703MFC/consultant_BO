/* Le CODE de la maquette assistant-cm-brief (10/12/2026, Sam : « Code avec les recos », puis « Six modèles en 4:5 ») :
 * le brief des posts du community manager dans le vrai dashboard — partir d'un modèle ou répondre aux questions (le but,
 * les produits, le prix, une promotion, combien et quand, le style), le brief qui se remplit à droite, le nombre de posts
 * calculé, « Enregistrer comme modèle », « Proposer les N posts », puis les posts avec le brief rappelé.
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc. Les routes
 * des posts sont jouées ICI, à la forme du relais (src/assistant_posts.php, src/assistant_briefs.php) : rien ne part au
 * Marketing. Les visuels sont ceux du vrai dessin du Marketing (les mises en page, `<mise>-<fond>.jpg`), rendus par
 * posts-gabarits/banc/rendre_code.php et rendre_quatre.php sur les photos de Halle, pas des posts réels. Le relais et le Marketing ont leurs tests (panel/bin/tests_assistant_posts.php,
 * panel/bin/tests_assistant_briefs.php, marketing/app/api/social/bin/tests.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   php panel/docs/maquettes/posts-gabarits/banc/rendre_code.php marketing/app/api/social <rendus>
 *   php panel/docs/maquettes/posts-gabarits/banc/rendre_quatre.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/assistant-cm-brief/capturer-code.cjs <banc> <rendus>
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], RENDUS = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !RENDUS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <banc> <rendus>'); process.exit(2); }

// le calendrier commence un lundi : 7 décembre 2026 (aujourd'hui et demain fermés), trois semaines
const jour = i => new Date(Date.UTC(2026, 11, 7 + i)).toISOString().slice(0, 10);
const MODELES = [
  { id: 'fp-produit', nom: 'Produit du jour', type: 'produit', promo: { kind: 'aucune', min: 5, max: 30, offres: [] }, periode: false, produit: 'choix' },
  { id: 'fp-remise', nom: 'Promotion', type: 'promo', promo: { kind: 'remise', min: 5, max: 30, offres: [] }, periode: true, produit: 'choix' },
  { id: 'fp-offre', nom: 'Offre spéciale', type: 'promo', promo: { kind: 'offre', min: 5, max: 30, offres: ['1+1 gratuit', '1 acheté = 1 offert'] }, periode: true, produit: 'choix' },
];
// Les mises en page qu'un brief peut demander (fusionné le 11/12/2026 avec les six d'en ligne : toutes sauf « La gamme »)
const STYLES = [
  { id: 'vitrine', nom: 'Vitrine', dit: 'Centré, le produit au milieu, le prix en pastille.', fond: 'creme' }, { id: 'plein', nom: 'Plein cadre', dit: 'Le produit en très grand, le titre en bas à gauche.', fond: 'creme' },
  { id: 'prix', nom: 'Le prix', dit: 'Le prix en géant, le produit qui déborde.', fond: 'creme' }, { id: 'deux-tons', nom: 'Deux tons', dit: 'Deux couleurs de la marque, le produit à cheval.', fond: 'creme' },
  { id: 'arche', nom: 'L’arche', dit: 'Le produit dans une vitrine en arche.', fond: 'creme' },
  { id: 'selection', nom: 'La sélection', dit: 'Trois produits d’une même gamme, côte à côte.', fond: 'creme' }, { id: 'promotion', nom: 'La promotion', dit: 'La remise ou l’offre en très grand.', fond: 'ruby' },
  { id: 'mot', nom: 'Le mot du boulanger', dit: 'Une phrase en grand, le produit en petit.', fond: 'abricot' }, { id: 'rdv', nom: 'Le rendez-vous', dit: 'Un jour, des heures, une raison de venir.', fond: 'noir' }];
const BUTS = [
  { id: 'venir', nom: 'faire venir du monde en magasin', ouvert: true }, { id: 'vendre', nom: 'vendre plus d’un produit', ouvert: true },
  { id: 'promo', nom: 'faire connaître une promotion', ouvert: true }, { id: 'gamme', nom: 'montrer la gamme du moment', ouvert: true },
  { id: 'evenement', nom: 'annoncer un événement', ouvert: false }, { id: 'calme', nom: 'remplir les jours calmes', ouvert: true }];
const BRIEFS = [
  { id: 'fetes', nom: 'Les fêtes, sans prix', brief: { but: 'gamme', produits: [], prix: false, promo: 'non', remise: null, offre: null, semaines: 2, rythme: 2, styles: ['plein', 'mot'] } },
  { id: 'calme', nom: 'Les jours calmes', brief: { but: 'calme', produits: [], prix: true, promo: 'remise', remise: 15, offre: null, semaines: 2, rythme: 2, styles: [] } }];
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 1 }, brief: true, styles: STYLES, buts: BUTS, briefs: BRIEFS,
  calendrier: { jours: Array.from({ length: 21 }, (_, i) => ({ jour: jour(i), ouvert: i > 2 && i !== 20, raison: i > 2 ? null : 'trop proche', prevus: jour(i) === '2026-12-11' ? 1 : 0 })),
    places: { '2026-12-07': 2, '2026-12-14': 3, '2026-12-21': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'modele' },
  modeles: MODELES };
const PROD = { p1: { id: 'p1', nom: 'Bûche framboise', prix: '21,50' }, p2: { id: 'p2', nom: 'Cougnou', prix: '6,50' }, p3: { id: 'p3', nom: 'Tarte aux pommes', prix: '18,00' } };
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: [PROD.p1, PROD.p2] },
  { id: 'c12', type: 'campagne', titre: 'Marché de Noël', du: '2026-12-01', au: '2026-12-24', detail: 'campagne du réseau', produits: [PROD.p3] }],
  lus: [], fonds: [], variationsMax: 3, pretsMax: 12 };
/** agpBriefJours, la règle du serveur (rejouée ici pour répondre comme le relais) */
function calcul(brief) {
  const pref = { venir: [4, 5, 6], vendre: [2, 4, 5], promo: [1, 3, 5], gamme: [2, 4, 6], evenement: [3, 5, 6], calme: [1, 2, 3] }[brief.but] || [];
  const iso = j => ((new Date(j + 'T00:00:00Z').getUTCDay() + 6) % 7) + 1, D = j => new Date(j + 'T00:00:00Z');
  const lundis = Object.keys(CAL.calendrier.places).sort().slice(0, brief.semaines), out = [];
  lundis.forEach(l => {
    const J = CAL.calendrier.jours.filter(j => j.ouvert && j.jour >= l && (D(j.jour) - D(l)) / 864e5 < 7)
      .sort((a, b) => (pref.includes(iso(a.jour)) ? 0 : 1) - (pref.includes(iso(b.jour)) ? 0 : 1) || (a.prevus > 0) - (b.prevus > 0) || a.jour.localeCompare(b.jour));
    const n = Math.min(brief.rythme, CAL.calendrier.places[l], 9 - out.length), pris = [];
    [2, 1, 0].forEach(e => J.forEach(j => { if (pris.length < n && !pris.includes(j.jour) && !pris.some(p => Math.abs(D(j.jour) - D(p)) / 864e5 < e)) { pris.push(j.jour); } }));
    out.push(...pris.sort());
  });
  return out;
}
const IMG = ['vitrine', 'plein', 'arche', 'selection', 'mot'];
function proposition(j, k, brief) {
  const st = brief.styles.length ? brief.styles[k % brief.styles.length] : IMG[k % IMG.length], p = Object.values(PROD)[k % 3];
  const m = brief.promo === 'remise' ? MODELES[1] : brief.promo === 'offre' ? MODELES[2] : MODELES[0];
  return { jour: j, heure: '11:00', modele: m.id, modeleNom: m.nom, produit: p.id, remise: brief.promo === 'remise' ? brief.remise : null, offre: brief.promo === 'offre' ? brief.offre : null,
    mise: st, sansPrix: brief.prix === false, autres: st === 'selection' ? ['p2', 'p3'] : [], titre: m.nom, canaux: { fb: true, ig: true }, erreurs: [],
    texte: brief.prix === false ? `${p.nom}, en vitrine cette semaine chez L’Atelier By Halle.` : `${p.nom} : ${p.prix} € chez L’Atelier By Halle.`, image: `/maquette-rendus/${st}-${(STYLES.find(x => x.id === st) || {}).fond || 'creme'}.jpg` };
}

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { propositions: [], briefs: [], questions: [] };
  let mes = [];
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const f = path.join(RENDUS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/briefs*', r => {
    if (r.request().method() === 'GET') { return r.fulfill({ status: 200, json: { briefs: mes } }); }
    const c = r.request().postDataJSON(); vus.briefs.push(c);
    if (c.action === 'enregistrer') { mes = [{ id: mes.length + 7, nom: c.nom, brief: c.brief, le: '2026-12-10' }].concat(mes); }
    if (c.action === 'supprimer') { mes = mes.filter(m => m.id !== c.id); }
    return r.fulfill({ status: 200, json: { briefs: mes } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/propositions', r => {
    const c = r.request().postDataJSON(); vus.propositions.push(c);
    const J = c.brief ? calcul(c.brief) : c.jours;
    return r.fulfill({ status: 200, json: { propositions: J.map((j, k) => proposition(j, k, c.brief || { styles: [], promo: 'non', prix: true })), phrase: '', semaines: [], calcul: c.brief ? { jours: J } : undefined } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin', r => { if (r.request().method() !== 'POST') { return r.fallback(); } vus.questions.push(r.request().postDataJSON()); return r.fulfill({ status: 500, json: { error: 'pas ici' } }); });
  const p = await ctx.newPage(); p.err = []; p.vus = vus;
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  return p;
}
const images = p => p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
const photo = async (p, nom) => { await images(p); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: 900 } }); console.log('✓', nom, p.err.length ? p.err : ''); };
const voir = (p, sel) => p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -70); } }, sel);
const texte = (p, sel) => p.locator(sel).first().textContent().then(t => t.replace(/[  ]/g, ' ').replace(/\s+/g, ' ')).catch(() => '');
const rep = (p, cle, v) => p.locator(`[data-iabrep="${cle}"][data-v="${v}"]`).first().click();

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const p = await contexte(b);
  // « Préparer mes posts » ouvre les posts prêts ; le lien du brief y est
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv [data-iabouvrir]', { timeout: 15000 });
  verifie('« Préparer mes posts » garde les posts prêts, avec le lien vers le brief', /le brief/.test(await texte(p, '.ipv [data-iabouvrir]')));
  await p.locator('.ipv [data-iabouvrir]').click();
  await p.waitForSelector('.iab .iab-m', { timeout: 15000 });

  /* 0. Partir d'un modèle */
  verifie('à droite : les modèles du réseau, la campagne, Mes modèles (vide)', await p.locator('.iab-ms .iab-m').count() === 3 && /Aucun pour l’instant/.test(await texte(p, '.iab')), await texte(p, '.iab'));
  verifie('à gauche, l’agent demande : un modèle ou mes questions', /Partir d’un modèle/.test(await texte(p, '.iab-q')) && /Posez-moi les questions/.test(await texte(p, '.iab-q')));
  verifie('chaque modèle dit combien de posts cette fois', /4 posts cette fois/.test(await texte(p, '.iab-m')), await texte(p, '.iab-m'));
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-0-modeles');

  /* 1. Les questions, une à la fois */
  await p.locator('.iab-q [data-iabquestions]').click();
  await p.waitForSelector('[data-iabrep="but"]', { timeout: 5000 });
  verifie('le but d’abord ; « un événement » fermé, avec sa raison', await p.locator('[data-iabrep="but"]').count() === 6 && await p.locator('[data-iabrep="but"][data-v="evenement"]').isDisabled(), await texte(p, '.iab-q'));
  verifie('le brief à droite : « je vous le demande » sur Le but', /Le but\s*je vous le demande/.test(await texte(p, '.iab-tb')), await texte(p, '.iab-tb'));
  await rep(p, 'but', 'vendre');
  await p.waitForSelector('[data-iabsrc]', { timeout: 5000 });
  verifie('les produits : la gamme en cours, la campagne, « Choisissez pour moi »', await p.locator('[data-iabsrc]').count() === 3, await texte(p, '.iab-q'));
  await p.locator('[data-iabsrc="g7"]').click();
  verifie('une source cochée en liseré', await p.locator('[data-iabsrc="g7"].on').count() === 1);
  await p.locator('[data-iabprodok]').click();
  await rep(p, 'prix', '0');
  await p.waitForSelector('[data-iabrep="remise"]', { timeout: 5000 });
  verifie('la promotion : Non, les remises du modèle du réseau (au plus −30 %), ses offres', await p.locator('[data-iabrep="remise"]').count() === 5 && await p.locator('[data-iabrep="offre"]').count() === 2, await texte(p, '.iab-q'));
  await rep(p, 'promo', 'non');
  await p.waitForSelector('[data-iabsem]', { timeout: 5000 });
  verifie('combien et quand : la place qui reste cette semaine est dite', /il reste 2 places sur 3/.test(await texte(p, '.iab-q')), await texte(p, '.iab-q'));
  await p.locator('[data-iabsem="2"]').click(); await p.locator('[data-iabryt="3"]').click();
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-1-questions');
  await p.locator('[data-iabquandok]').click();
  await p.waitForSelector('[data-iabsty]', { timeout: 5000 });
  verifie('le style : « Au choix de l’agent » choisi, six mises en page permises (ni rendez-vous, ni promotion sans remise, ni « Le prix » sans prix)', await p.locator('[data-iabsty]').count() === 7 && await p.locator('[data-iabsty=""].on').count() === 1, await texte(p, '.iab-q'));
  await p.locator('[data-iabsty="vitrine"]').click(); await p.locator('[data-iabsty="mot"]').click();
  await p.locator('[data-iabstyok]').click();

  /* 2. Le brief complet, le nombre calculé */
  await p.waitForSelector('.iab-n', { timeout: 5000 });
  const n = await texte(p, '.iab-g b');
  verifie('le calcul : 3 par semaine × 2 = 6, borné par le quota de cette semaine → 5 posts', n === '5' && /3 par semaine × 2 semaines = 6/.test(await texte(p, '.iab-n')) && /une seule place|2 places/.test(await texte(p, '.iab-n')), await texte(p, '.iab-n'));
  verifie('le brief se relit : sans prix, sans promotion, deux styles', /Sans prix/.test(await texte(p, '.iab-tb')) && /Vitrine · Le mot du boulanger/.test(await texte(p, '.iab-tb')), await texte(p, '.iab-tb'));
  verifie('à gauche, la réponse donnée en une ligne et « Ça fait 5 posts »', /Ça fait 5 posts/.test(await texte(p, '.tq-fil')) && /Vendre plus/.test(await texte(p, '.iab-r')), await texte(p, '.tq-fil'));
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-2-brief-calcule');
  // changer une ligne : la question revient, le reste reste
  await p.locator('[data-iabch="quand"]').click();
  await p.locator('[data-iabryt="2"]').click(); await p.locator('[data-iabquandok]').click();
  verifie('« changer » le combien : 2 par semaine × 2 → 4 posts, le reste du brief gardé', await texte(p, '.iab-g b') === '4' && /Vitrine · Le mot du boulanger/.test(await texte(p, '.iab-tb')), await texte(p, '.iab-n'));
  // enregistrer comme modèle
  await p.locator('[data-iabenr]').click();
  await p.locator('[data-iabnom]').fill('Bûches sans prix');
  await p.locator('[data-iabnomok]').click();
  await p.waitForFunction(() => /est dans vos modèles/.test(document.querySelector('.iab')?.textContent || ''), null, { timeout: 5000 }).catch(() => {});
  const eb = p.vus.briefs[0] || {};
  verifie('« Enregistrer comme modèle » : le nom et le brief relu, rien d’autre', eb.action === 'enregistrer' && eb.nom === 'Bûches sans prix' && eb.brief && eb.brief.prix === false && eb.brief.rythme === 2
    && JSON.stringify(Object.keys(eb).sort()) === '["action","brief","nom","shop"]', eb);

  /* 3. Proposer : le brief part, les posts reviennent avec le brief rappelé */
  await p.locator('[data-iabgo]').click();
  await p.waitForSelector('.ia-posts .ia-post', { timeout: 15000 }).catch(async e => { console.log(await texte(p, '.tq-rc'), p.err, JSON.stringify(p.vus.propositions)); throw e; });
  const pr = p.vus.propositions[0] || {};
  verifie('« Proposer les 4 posts » : genre proposer, les jours calculés, le brief', pr.genre === 'proposer' && pr.jours.length === 4 && pr.brief && pr.brief.but === 'vendre' && pr.brief.styles.join() === 'vitrine,mot', pr);
  verifie('quatre posts, le style et « sans prix » sur chaque carte', await p.locator('.ia-posts .ia-post').count() === 4 && /Vitrine · sans prix/.test(await texte(p, '.ia-post div > span.m')), await texte(p, '.ia-post div > span.m'));
  verifie('le brief rappelé au-dessus, « Changer le brief » à la place de « Changer les jours »', /Brief : Vendre plus/.test(await texte(p, '.tq-rc')) && await p.locator('[data-iabchanger]').count() === 1 && await p.locator('[data-iapchanger]').count() === 0, await texte(p, '.tq-rc'));
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-3-posts');
  // « Changer le brief » rouvre le brief rempli
  await p.locator('[data-iabchanger]').click();
  await p.waitForSelector('.iab-n', { timeout: 5000 });
  verifie('« Changer le brief » rouvre le brief rempli, le calcul dessous', await texte(p, '.iab-g b') === '4');
  // Mes modèles : le modèle enregistré, et le retirer
  await p.locator('[data-iabmodeles]').last().click();
  await p.waitForSelector('[data-iabretirer]', { timeout: 5000 });
  verifie('Mes modèles : « Bûches sans prix », avec « retirer »', /Bûches sans prix/.test(await texte(p, '.iab')) && await p.locator('[data-iabretirer]').count() === 1);
  await p.locator('[data-iabchoix="r:calme"]').click();
  verifie('choisir un modèle : « Partir de « Les jours calmes » »', /Partir de « Les jours calmes »/.test(await texte(p, '[data-iabdepuis]')), await texte(p, '[data-iabdepuis]'));
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-4-mes-modeles');
  await p.locator('[data-iabdepuis]').click();
  await p.waitForSelector('.iab-n', { timeout: 5000 });
  verifie('parti d’un modèle complet : le brief est fini, le nombre calculé', /Remplir les jours calmes/.test(await texte(p, '.iab-tb')) && /−15 %/.test(await texte(p, '.iab-tb')), await texte(p, '.iab-tb'));
  verifie('aucune question n’est partie au modèle', p.vus.questions.length === 0);
  verifie('aucune erreur dans la page', p.err.length === 0, p.err);
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
