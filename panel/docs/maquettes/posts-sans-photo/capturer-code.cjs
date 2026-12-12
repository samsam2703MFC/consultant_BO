/* Le CODE de la maquette posts-sans-photo (12/12/2026, Sam : « code le sans photo et mets en ligne ») : un produit qui
 * n'a de photo ni dans la médiathèque de TF Buddy ni au webshop (l'illustration du catalogue compte, la bulle décorative
 * non) — dans le chat, l'agent le dit en une phrase et ne le coche pas ; dans la liste et le brief, il est en gris
 * « pas de photo » et ne se coche pas.
 *
 * Même banc que posts-autres-produits (le vrai dashboard, le VRAI `agpComprendre` du relais) ; le Marketing qui marque
 * `sansPhoto` a sa recette (marketing/app/api/social/bin/tests.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   node panel/docs/maquettes/posts-sans-photo/capturer-code.cjs <banc>
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const RACINE = path.join(__dirname, '../../../..');
const METIERS = path.join(RACINE, 'trooper/public/trooper/metiers');
const IMG = path.join(__dirname, '../posts-autres-produits/img');
if (!DOS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <banc>'); process.exit(2); }

const jour = i => new Date(Date.UTC(2026, 10, 19 + i)).toISOString().slice(0, 10);
const CM = { id: 'community-manager', nom: 'Community manager', portrait: '/trooper/metiers/trooper_M04-direction_MET-26_community-manager_H5-pas-content-du-tout.svg', humeur: 5, devine: false };
const MODELES = [{ id: 'fp-produit', nom: 'Produit du jour', type: 'produit', promo: { kind: 'aucune', min: 5, max: 30, offres: [] }, periode: false, produit: 'choix' },
  { id: 'fp-gamme', nom: 'La gamme', type: 'produit', promo: { kind: 'aucune', min: 5, max: 30, offres: [] }, periode: false, produit: 'choix' }];
const STYLES = [{ id: 'vitrine', nom: 'Vitrine', dit: 'Centré.' }, { id: 'plein', nom: 'Plein cadre', dit: 'Le produit en très grand.' }, { id: 'etiquette', nom: 'L’étiquette', dit: 'Le nom et le prix sur une étiquette.' }];
const BUTS = [{ id: 'venir', nom: 'faire venir du monde en magasin', ouvert: true }, { id: 'vendre', nom: 'vendre plus d’un produit', ouvert: true },
  { id: 'gamme', nom: 'montrer la gamme du moment', ouvert: true }, { id: 'calme', nom: 'remplir les jours calmes', ouvert: true }];
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 1 }, brief: true, styles: STYLES, buts: BUTS, briefs: [],
  calendrier: { jours: Array.from({ length: 22 }, (_, i) => ({ jour: jour(i), ouvert: i > 1, raison: i > 1 ? null : 'trop proche', prevus: 0 })),
    places: { '2026-11-16': 2, '2026-11-23': 3, '2026-11-30': 3, '2026-12-07': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'modele' },
  modeles: MODELES };
const FONDS = [{ id: 'creme', nom: 'Crème', couleur: '#F5EFE4' }, { id: 'ruby', nom: 'Ruby', couleur: '#8D1D2C' }, { id: 'abricot', nom: 'Abricot', couleur: '#F2C9A0' }, { id: 'noir', nom: 'Noir', couleur: '#232220' }];
const MISES = [{ id: 'vitrine', nom: 'Vitrine', detail: 'Centré.' }, { id: 'plein', nom: 'Plein cadre', detail: 'Le produit en très grand.' },
  { id: 'gamme', nom: 'La gamme', detail: 'Deux ou trois produits d’une même gamme ou catégorie.' }];

// Les produits : la gamme en cours (les bûches), puis le webshop par catégorie, les plus vendus d'abord (rang).
const P = (id, nom, prix, img, rang) => ({ id, nom, prix, photo: `/maquette-img/${img}.webp`, promotions: [], menus: [], rang });
const GAMME = [P('b1', 'Bûche chocolat', '19,90', 'buche-chocolat', null), P('b2', 'Bûche praliné', '19,90', 'buche-praline', null), P('b3', 'Bûche cheesecake', '21,50', 'buche-cheesecake', null)];
const VIENN = [P('w1', 'Croissant', '1,30', 'croissant', 1), P('w2', 'Pain au chocolat', '1,50', 'pain-chocolat', 2), P('w5', 'Couque au beurre', '1,40', 'couque-beurre', 5),
  P('w7', 'Couque à la crème', '1,90', 'couque-creme', 7), P('w9', 'Suisse', '2,10', 'suisse', 9), P('w11', 'Huit au chocolat', '2,20', 'huit', 11), P('w13', 'Pain au chocolat nappé', '1,90', 'pain-chocolat-nappe', 13)];
const BOUL = [P('w3', 'Baguette', '1,80', 'baguette', 3), P('w4', 'Pain demi-gris', '3,40', 'demi-gris', 4), P('w8', 'Pistolet', '0,60', 'pistolet', 8), P('w12', 'Pain Baulus', '3,90', 'baulus', 12), P('w17', 'Pain gris aux graines', '3,90', 'demi-gris', 15)];
const PATIS = [P('w6', 'Éclair au chocolat', '3,20', 'eclair-chocolat', 6), P('w10', 'Tarte au fromage', '3,50', 'tarte-fromage', 10), P('w14', 'Brownie', '2,80', 'brownies', 14),
  P('w15', 'Galette des rois', '16,90', 'galette', null), P('w16', 'Cougnou', '6,90', 'cougnou', null)];
// Un produit du webshop a ses promotions (bundles compris) et ses menus de TF Buddy comme un produit de la gamme
// (12/12/2026, Sam : « pas été récupérer tous les bundles ou promotions liés au produit »).
VIENN[0].promotions = [{ id: 951, type: 'BUNDLE', nom: 'Bundle croissants', court: '3 pour 3,50 €', libelle: 'Bundle : 3 croissants = 3,50 €', du: jour(0), au: jour(20), portee: 'Toutes les boutiques' }];
VIENN[0].menus = [{ id: 4, nom: 'Petit-déjeuner · Avec café', court: '3,90 €', detail: 'Café' }];
const SP = (id, nom, prix, rang) => Object.assign(P(id, nom, prix, '', rang), { photo: null, sansPhoto: true });
const BISC = [SP('w18', 'Damier - 100 g.', '3,90', 3), P('w20', 'Spéculoos', '3,50', 'brownies', 16), SP('w19', 'Amandes & Cannelles - 100 g', '3,90', 17)];
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: GAMME },
  { id: 'w-viennoise', type: 'webshop', titre: 'Viennoiserie', du: null, au: null, detail: null, nombre: VIENN.length, produits: VIENN },
  { id: 'w-boulange', type: 'webshop', titre: 'Boulangerie', du: null, au: null, detail: null, nombre: BOUL.length, produits: BOUL },
  { id: 'w-patisser', type: 'webshop', titre: 'Pâtisserie', du: null, au: null, detail: null, nombre: PATIS.length, produits: PATIS },
  { id: 'w-biscuit', type: 'webshop', titre: 'Biscuiterie', du: null, au: null, detail: null, nombre: BISC.length, produits: BISC }],
  meilleures: ['w1', 'w2', 'w18', 'w3', 'w4', 'w5', 'w6', 'w7'],
  lus: [{ nom: 'Gamme en cours', lu: true }, { nom: 'Campagnes du réseau', lu: true }, { nom: 'Votre webshop', lu: true }],
  fonds: FONDS, mises: MISES, variationsMax: 3, pretsMax: 12 };
const TOUS = {}; PRODUITS.sources.forEach(s => s.produits.forEach(p => { TOUS[p.id] = Object.assign({ source: s }, p); }));

/** Ce que l'agent a compris : le VRAI agpComprendre du relais, sur ces produits. */
function comprendre(noms, prix) {
  const php = `require ${JSON.stringify(path.join(RACINE, 'panel/src/assistant_posts.php'))}; $e = json_decode(stream_get_contents(STDIN), true); echo json_encode(agpComprendre($e['d'], $e['noms']), JSON_UNESCAPED_UNICODE);`;
  const r = JSON.parse(execFileSync('php', ['-r', php], { input: JSON.stringify({ d: PRODUITS, noms }) }).toString());
  return Object.assign({ lu: true }, r, { sansPrix: prix === 'sans' ? true : prix === 'avec' ? false : null });
}
const VIDE = { chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [], sansReponse: false };
const REPONSES = {
  damier: { reponse: Object.assign({}, VIDE, { titre: 'Des posts sur le croissant et le damier', resume: 'Je les ai cochés dans vos posts. Il reste à cliquer « Créer les posts ».' }),
    produits: comprendre(['croissant', 'damier'], 'inchange') },
  seul: { reponse: Object.assign({}, VIDE, { titre: 'Des posts sur vos biscuits', resume: 'Je regarde ce que j’ai.' }), produits: comprendre(['amandes cannelles'], 'inchange') },
};

/** Une proposition prête, à la forme du relais (agpVue). */
function prete(pid, fond, mise, sansPrix, ens) {
  const p = TOUS[pid], gamme = mise === 'gamme';
  const q = { jour: null, heure: '11:00', modele: gamme ? 'fp-gamme' : 'fp-produit', modeleNom: gamme ? 'La gamme' : 'Produit du jour', produit: pid, remise: null, offre: null, prixPromo: null, du: null, au: null,
    fond, mise, titre: 'Post', canaux: { fb: true, ig: true }, erreurs: [], sansPrix: sansPrix || undefined, promotion: null, menu: null, image: p.photo,
    texte: gamme ? ens.map(x => TOUS[x].nom).join(', ') + ' chez L’Atelier By Halle.' : `${p.nom}${sansPrix ? '' : ' : ' + p.prix + ' €'} chez L’Atelier By Halle.`,
    source: p.source.type === 'webshop' ? `catégorie « ${p.source.titre} »` : `gamme « ${p.source.titre} »` };
  if (gamme) { q.produits = ens; }
  q.cle = `${q.modele}|${pid}|${fond}|${mise}${gamme ? '|' + ens.join('+') : ''}`; return q;
}

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { prets: [], questions: [], propositions: [] };
  let jeu = null;
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-img/*', r => { const f = path.join(IMG, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/webp', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/briefs*', r => r.fulfill({ status: 200, json: { briefs: [] } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/pub?*', r => r.fulfill({ status: 200, json: { ouvert: false, raison: 'banc', conseil: 0, options: [], budget: null } }));
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ status: 200, json: { lu: false } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/prets', r => {
    // sfAbPrets : les variations de chaque produit coché, puis un post « La gamme » par catégorie entière (ses 3 plus vendus).
    const c = r.request().postDataJSON(); vus.prets.push(c);
    const mises = (c.mises || MISES.map(m => m.id)).filter(m => m !== 'gamme'), out = [];
    (c.produits || []).forEach((pid, i) => { for (let k = 0; k < (c.variations || 1); k++) { out.push(prete(pid, FONDS[(i + k) % 4].id, mises[(i + k) % mises.length], c.sansPrix)); } });
    (c.gammes || []).forEach((g, i) => { const s = PRODUITS.sources.find(x => x.id === g); const ens = s.produits.slice(0, 3).map(x => x.id); out.push(prete(ens[0], FONDS[(i + 1) % 4].id, 'gamme', c.sansPrix, ens)); });
    return r.fulfill({ status: 200, json: { prets: out, reste: 0, jourApercu: jour(2), promotionsLues: true, menusLus: true } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/propositions', r => { const c = r.request().postDataJSON(); vus.propositions.push(c);
    return r.fulfill({ status: 200, json: { propositions: [], phrase: '', semaines: [], calcul: { jours: c.jours || [] } } }); });
  await ctx.route('**/api/cockpit/assistant/magasin', r => {
    if (r.request().method() !== 'POST') { return r.fallback(); }
    vus.questions.push(r.request().postDataJSON());
    return r.fulfill({ status: 200, json: Object.assign({ question: 731, luLe: '2026-11-19 15:40', agent: CM }, jeu || { reponse: VIDE }) });
  });
  const p = await ctx.newPage(); p.err = []; p.vus = vus; p.jeu = j => { jeu = j; };
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g, #db-ia-page .ia-eqb', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  return p;
}
const images = p => p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
const photo = async (p, nom) => { await images(p); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: 900 } }); console.log('✓', nom, p.err.length ? p.err : ''); };
const voir = (p, sel, dy) => p.evaluate(([s, d]) => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -(d || 70)); } }, [sel, dy]);
const texte = (p, sel) => p.locator(sel).first().textContent().then(t => t.replace(/[  ]/g, ' ').replace(/\s+/g, ' ')).catch(() => '');
const coches = p => p.evaluate(() => [...document.querySelectorAll('.ipv [data-ipvpr]:checked')].map(e => e.dataset.ipvpr).filter((x, i, a) => a.indexOf(x) === i));
const poser = async (p, q) => { const champ = p.locator('#db-ia-page form[data-iaform] input[type="text"], #db-ia-page form[data-iaform] textarea').first(); await champ.fill(q); await champ.press('Enter');
  await p.waitForFunction(() => !document.querySelector('#db-ia-page .tq-b.attente, #db-ia-page .ia-attente'), null, { timeout: 15000 }).catch(() => {}); await p.waitForTimeout(400); };

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const ouvrir = async () => { const p = await contexte(b); await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click(); await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 }); return p; };

  /* 1. La liste : le Damier parmi les meilleures ventes, en gris « pas de photo », pas cochable ; la Biscuiterie aussi. */
  let p = await ouvrir();
  const lab = p.locator('.ipv-autre label.ipv-pr.sans').filter({ hasText: 'Damier' }).first();
  verifie('« Vos meilleures ventes » : le Damier en gris « pas de photo »', await lab.count() === 1 && /pas de photo/.test(await lab.textContent()), await texte(p, '.ipv-autre'));
  verifie('sa case est éteinte', await lab.locator('input').isDisabled());
  await p.locator('[data-ipvcat="w-biscuit"]').click();
  await p.waitForSelector('.ipv-sous', { timeout: 5000 });
  const sans = await p.evaluate(() => [...document.querySelectorAll('.ipv-sous label.ipv-pr.sans')].map(e => e.textContent));
  verifie('la Biscuiterie : Damier et Amandes & Cannelles en gris, le Spéculoos cochable', sans.length === 2 && await p.locator('.ipv-sous [data-ipvpr="w20"]').count() === 1, sans);
  verifie('pas de « Toute la catégorie » : un seul produit a une photo', await p.locator('.ipv-sous [data-ipvgamme="w-biscuit"]').count() === 0, await texte(p, '.ipv-sous'));
  await voir(p, '.ipv-autre', 90); await photo(p, 'code-1-liste');
  verifie('aucune erreur de script (la liste)', p.err.length === 0, p.err);
  await p.context().close();

  /* 2. Le chat : « croissant et damier » → le croissant coché, une phrase pour le Damier, rien à droite pour lui. */
  p = await ouvrir(); p.jeu(REPONSES.damier);
  await poser(p, 'Fais-moi des posts sur le croissant et le damier');
  await p.waitForSelector('.ipv-chat', { timeout: 15000 });
  const fil = await texte(p, '#db-ia-page .ag-d');
  verifie('le fil : « Je n’ai pas de photo de « Damier - 100 g. », ni dans la médiathèque ni sur le webshop : pas de post pour lui. »',
    /Je n’ai pas de photo de « Damier - 100 g\. », ni dans la médiathèque ni sur le webshop : pas de post pour lui\. Ajoutez une photo dans la médiathèque de TF Buddy, puis redemandez-le-moi\./.test(fil), fil);
  const c2 = await coches(p);
  verifie('le croissant coché à droite, pas le Damier', c2.includes('w1') && !c2.includes('w18'), c2);
  verifie('aucun bouton pour le Damier dans le fil', await p.locator('[data-iaprpick="w18"]').count() === 0);
  verifie('le croissant du webshop dit son bundle et son menu, comme un produit de la gamme', /Croissant ?1,30 €3 pour 3,50 € du réseau, .* · 1 menu/.test(await texte(p, '.ipv-chat')), await texte(p, '.ipv-chat'));
  await photo(p, 'code-2-chat');

  /* 2b. Un seul produit demandé, sans photo : la phrase, rien de coché. */
  p.jeu(REPONSES.seul);
  await poser(p, 'Et les amandes cannelles');
  await p.waitForFunction(() => /Amandes & Cannelles/.test(document.querySelector('#db-ia-page .ag-d')?.textContent || ''), null, { timeout: 15000 }).catch(() => {});
  const fil2 = await texte(p, '#db-ia-page .ag-d');
  verifie('« amandes cannelles » : la phrase, pas « Je ne trouve pas »', /Je n’ai pas de photo de « Amandes & Cannelles - 100 g »/.test(fil2) && !/Je ne trouve pas « amandes/.test(fil2), fil2);
  verifie('rien de plus coché', !(await coches(p)).includes('w19'), await coches(p));
  verifie('aucune erreur de script (le chat)', p.err.length === 0, p.err);
  await p.context().close();

  /* 3. Le brief : le Damier en gris dans « Vos meilleures ventes », la Biscuiterie dit « 1 avec photo ». */
  p = await ouvrir();
  await p.waitForSelector('.ipv [data-iabouvrir]', { timeout: 15000 });
  await p.locator('.ipv [data-iabouvrir]').click();
  await p.waitForSelector('[data-iabquestions]', { timeout: 15000 });
  await p.locator('[data-iabquestions]').first().click();
  await p.locator('[data-iabrep="but"][data-v="vendre"]').first().click();
  await p.waitForSelector('[data-iabsrc]', { timeout: 5000 });
  const bd = p.locator('button.iapr[disabled]').filter({ hasText: 'Damier' });
  verifie('le Damier : un bouton éteint « pas de photo »', await bd.count() === 1 && /pas de photo/.test(await bd.first().textContent()), await texte(p, '#db-ia-page .ag-d'));
  verifie('la Biscuiterie : « 3 produits · 1 avec photo »', /Biscuiterie ?3 produits · 1 avec photo/.test(await texte(p, '[data-iabsrc="w-biscuit"]')), await texte(p, '[data-iabsrc="w-biscuit"]'));
  await p.locator('[data-iabsrc="w-biscuit"]').first().click();
  verifie('un clic sur la Biscuiterie ne prend que le Spéculoos', /C’est bon · 1 produit\b/.test(await texte(p, '[data-iabprodok]')), await texte(p, '[data-iabprodok]'));
  await p.evaluate(() => { const e = document.querySelector('button.iapr[disabled]'); if (e) { e.scrollIntoView({ block: 'center' }); } }); await photo(p, 'code-3-brief');
  verifie('aucune erreur de script (le brief)', p.err.length === 0, p.err);
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
