/* Le CODE de la maquette posts-autres-produits (12/12/2026, Sam : « code liste, chat et brief et mets en ligne ») : les
 * gestes dans le vrai dashboard — « Un autre produit » sous la gamme (vos meilleures ventes, une catégorie du webshop,
 * chercher, « Toute la catégorie » = 1 post « La gamme »), les produits nommés dans le chat de l'agent (cochés à droite,
 * ou proposés quand le nom en couvre plusieurs), et la question « Les produits » du brief avec la même ouverture.
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc. Les routes
 * des posts sont jouées ICI, à la forme du relais (src/assistant_posts.php) ; ce que l'agent a compris dans le chat est
 * calculé par le VRAI `agpComprendre` du relais (php), sur les produits de ce banc. Les produits et leurs photos sont ceux
 * du webshop de Halle lus pour la maquette (img/) ; les ventes sont un ordre écrit ici. Rien ne part au Marketing, chez TF
 * Buddy, chez Troop ni chez Meta. Le relais et le Marketing ont leurs tests (panel/bin/tests_assistant_posts.php,
 * marketing/app/api/social/bin/tests.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/posts-autres-produits/capturer-code.cjs <banc>
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const RACINE = path.join(__dirname, '../../../..');
const METIERS = path.join(RACINE, 'trooper/public/trooper/metiers');
const IMG = path.join(__dirname, 'img');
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
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: GAMME },
  { id: 'w-viennoise', type: 'webshop', titre: 'Viennoiserie', du: null, au: null, detail: null, nombre: VIENN.length, produits: VIENN },
  { id: 'w-boulange', type: 'webshop', titre: 'Boulangerie', du: null, au: null, detail: null, nombre: BOUL.length, produits: BOUL },
  { id: 'w-patisser', type: 'webshop', titre: 'Pâtisserie', du: null, au: null, detail: null, nombre: PATIS.length, produits: PATIS }],
  meilleures: ['w1', 'w2', 'w3', 'w4', 'w5', 'w6', 'w7', 'w8'],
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
  croissants: { reponse: Object.assign({}, VIDE, { titre: 'Des posts sur vos croissants et vos couques', resume: 'Je les ai cochés dans vos posts, sans prix comme vous le voulez. Il reste à cliquer « Créer les posts ».' }),
    produits: comprendre(['croissants', 'couques'], 'sans') },
  pain: { reponse: Object.assign({}, VIDE, { titre: 'Des posts sur votre pain', resume: 'Plusieurs pains sont au webshop : dites-moi lesquels.' }), produits: comprendre(['pain'], 'inchange') },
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
  let p = await contexte(b);
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 });

  /* 1. La liste : la gamme cochée par défaut, « Un autre produit » replié, puis ouvert sur les meilleures ventes. */
  verifie('par défaut, seuls les produits de la gamme sont cochés', JSON.stringify(await coches(p)) === JSON.stringify(['b1', 'b2', 'b3']), await coches(p));
  verifie('« Un autre produit » ouvert d’emblée, sous la gamme', await p.locator('.ipv-autre .ipv-cats').count() === 1, await texte(p, '.ipv-autre'));
  const top = await p.evaluate(() => [...document.querySelectorAll('.ipv-autre .ipv-src:nth-child(2) [data-ipvpr]')].map(e => e.dataset.ipvpr));
  verifie('« Vos meilleures ventes » : les 6 premières, dans l’ordre des ventes', JSON.stringify(top) === JSON.stringify(['w1', 'w2', 'w3', 'w4', 'w5', 'w6']), top);
  verifie('les trois catégories du webshop, avec leur nombre', /Viennoiserie ?7/.test(await texte(p, '.ipv-cats')) && /Boulangerie ?5/.test(await texte(p, '.ipv-cats')) && /Pâtisserie ?5/.test(await texte(p, '.ipv-cats')), await texte(p, '.ipv-cats'));
  await p.locator('.ipv-autre [data-ipvpr="w1"]').first().check();
  await p.locator('.ipv-autre [data-ipvpr="w6"]').first().check();
  const cs = await coches(p);
  verifie('un clic coche : croissant et éclair s’ajoutent à la gamme', ['b1', 'w1', 'w6'].every(x => cs.includes(x)), cs);
  await voir(p, '.ipv-autre', 90); await photo(p, 'code-1-un-autre-produit');

  /* 2. Une catégorie : ses produits, les plus vendus d'abord, « Toute la catégorie » = 1 post « La gamme ». */
  await p.locator('[data-ipvcat="w-viennoise"]').click();
  await p.waitForSelector('.ipv-sous', { timeout: 5000 });
  const cat = await p.evaluate(() => [...document.querySelectorAll('.ipv-sous [data-ipvpr]')].map(e => e.dataset.ipvpr));
  verifie('la Viennoiserie ouverte : ses 7 produits, les plus vendus d’abord', JSON.stringify(cat) === JSON.stringify(['w1', 'w2', 'w5', 'w7', 'w9', 'w11', 'w13']), cat);
  verifie('« Toute la catégorie « Viennoiserie » » : 1 post « La gamme » avec les 3 plus vendus', /1 post « La gamme » avec vos 3 plus vendus : Croissant, Pain au chocolat, Couque au beurre/.test(await texte(p, '.ipv-sous .ipv-tout')), await texte(p, '.ipv-sous .ipv-tout'));
  await p.locator('.ipv-sous [data-ipvgamme="w-viennoise"]').check();
  await voir(p, '.ipv-autre', 90); await photo(p, 'code-2-une-categorie');

  /* 2b. Chercher : la frappe garde le focus, les produits répondent dans l'ordre des ventes. */
  await p.locator('[data-ipvq]').click(); await p.keyboard.type('pain', { delay: 40 });
  const res = await p.evaluate(() => [...document.querySelectorAll('.ipv-sous [data-ipvpr]')].map(e => e.dataset.ipvpr));
  verifie('« pain » : les pains du webshop, le plus vendu d’abord, et la frappe ne s’est pas perdue', res[0] === 'w2' && res.includes('w4') && res.includes('w12') && await p.locator('[data-ipvq]').inputValue() === 'pain', res);
  verifie('« Aussi cochés » ne répète pas un produit visible', !/Aussi cochés : .*Croissant/.test(await texte(p, '.ipv-autre')) || !res.includes('w1'), await texte(p, '.ipv-autre'));
  await p.locator('[data-ipvq]').fill('');

  /* 3. Créer : les produits cochés et la catégorie partent au Marketing. */
  await p.locator('[data-ipvcreer]').click();
  await p.waitForSelector('.ipv-posts .ia-post', { timeout: 15000 });
  const d0 = p.vus.prets[0] || {};
  verifie('la demande porte les bûches, le croissant, l’éclair et `gammes: [w-viennoise]`', ['b1', 'b2', 'b3', 'w1', 'w6'].every(x => (d0.produits || []).includes(x)) && JSON.stringify(d0.gammes) === '["w-viennoise"]', d0);
  verifie('un post « La gamme » de la Viennoiserie parmi les posts prêts', /Catégorie « Viennoiserie » · Croissant, Pain au chocolat, Couque au beurre/.test(await texte(p, '.ipv-posts')), await texte(p, '.ipv-posts'));
  verifie('aucune erreur de script (la liste)', p.err.length === 0, p.err);
  await p.context().close();

  /* 4. Le chat : « croissants et couques, sans prix » → coché à droite, les couques à choisir. */
  p = await contexte(b);
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 });
  p.jeu(REPONSES.croissants);
  await poser(p, 'Fais-moi des posts sur les croissants et les couques, sans prix');
  await p.waitForSelector('.ipv-chat', { timeout: 15000 });
  verifie('« Demandés dans le chat » en tête, sans prix', /Demandés dans le chat ?sans prix/.test(await texte(p, '.ipv-chat h4')), await texte(p, '.ipv-chat'));
  const c1 = await coches(p);
  verifie('le croissant coché à droite, la gamme décochée', c1.includes('w1') && !c1.includes('b1'), c1);
  verifie('« Un autre produit » se replie (« ouvrir › »)', await p.locator('.ipv-autre [data-ipvautre]').count() === 1, await texte(p, '.ipv-autre'));
  verifie('le fil : « J’ai coché à droite » le croissant et les deux couques, « Prix éteint. »', /J’ai coché à droite :\s*Croissant\s*Couque au beurre\s*Couque à la crème\s*Prix éteint\./.test(await texte(p, '#db-ia-page .ag-d')), await texte(p, '#db-ia-page .ag-d'));
  verifie('les trois cochés à droite', ['w1', 'w5', 'w7'].every(x => c1.includes(x)), c1);
  await p.locator('[data-iaprpick="w7"]').first().click();
  verifie('un clic dans le fil décoche la couque à la crème à droite', !(await coches(p)).includes('w7'), await coches(p));
  await p.locator('[data-iaprpick="w7"]').first().click();
  verifie('« Créer les N posts » sous la réponse', await p.locator('[data-iaprcreer]').count() === 1 && /Créer les \d+ posts?/.test(await texte(p, '[data-iaprcreer]')), await texte(p, '[data-iaprcreer]'));
  await photo(p, 'code-3-par-le-chat');

  /* 5. « le pain » : trois pains, le plus vendu d'abord, et « Toute la catégorie « Boulangerie » ». */
  p.jeu(REPONSES.pain);
  await poser(p, 'Et un post sur le pain');
  await p.waitForFunction(() => /« pain » :/.test(document.querySelector('#db-ia-page .ag-d')?.textContent || ''), null, { timeout: 15000 }).catch(() => {});
  const fil = await texte(p, '#db-ia-page .ag-d');
  verifie('« pain » : plusieurs produits répondent, trois boutons et « Toute la catégorie « Boulangerie » »', /« pain » : \d+ produits répondent/.test(fil) && /Toute la catégorie « Boulangerie » : 1 post « La gamme »/.test(fil), fil);
  verifie('ce que le chat avait coché reste montré (croissant, couques)', await p.locator('.ipv-chat [data-ipvpr="w1"]:checked').count() === 1 && await p.locator('.ipv-chat [data-ipvpr="w5"]:checked').count() === 1, await texte(p, '.ipv-chat'));
  verifie('la liste dit que l’agent attend la réponse', /L’agent attend votre réponse : « pain »/.test(await texte(p, '.ipv-chat')), await texte(p, '.ipv-chat'));
  await p.locator('[data-iaprtous="w-boulange"]').last().click();
  verifie('« Toute la catégorie » allume le post « La gamme » de la Boulangerie à droite', await p.locator('.ipv-chat [data-ipvgamme="w-boulange"]:checked').count() === 1, await texte(p, '.ipv-chat'));
  await photo(p, 'code-4-l-agent-demande');
  verifie('aucune erreur de script (le chat)', p.err.length === 0, p.err);
  await p.context().close();

  /* 6. Le brief : « Les produits » avec la même ouverture. */
  p = await contexte(b);
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv [data-iabouvrir]', { timeout: 15000 });
  await p.locator('.ipv [data-iabouvrir]').click();
  await p.waitForSelector('.iab-q [data-iabquestions], [data-iabquestions]', { timeout: 15000 });
  await p.locator('[data-iabquestions]').first().click();
  await p.locator('[data-iabrep="but"][data-v="vendre"]').first().click();
  await p.waitForSelector('[data-iabsrc]', { timeout: 5000 });
  const q = await texte(p, '#db-ia-page .ag-d');
  verifie('« La gamme du moment », « Vos meilleures ventes », « Une catégorie »', /La gamme du moment/.test(q) && /Vos meilleures ventes/.test(q) && /Une catégorie/.test(q), q);
  verifie('« Choisissez pour moi » dit « la gamme et vos meilleures ventes »', /la gamme et vos meilleures ventes/.test(q), q);
  await p.locator('[data-iabpr="w1"]').first().click();
  await p.locator('[data-iabsrc="w-boulange"]').first().click();
  const okB = await texte(p, '[data-iabprodok]');
  verifie('un produit et une catégorie (ses plus vendus) : « C’est bon · 6 produits »', /C’est bon · 6 produits/.test(okB), okB);
  await voir(p, '#db-ia-page .tq-o', 70); await photo(p, 'code-5-brief-produits');
  verifie('aucune erreur de script (le brief)', p.err.length === 0, p.err);
  await p.context().close();

  /* 7. Un nom mal orthographié (12/12/2026, Sam : « canneloni ») : le produit au nom proche, dit et coché. */
  const CAN = P('w18', 'Cannelloni ricotta', '4,20', 'sans-photo', 16); CAN.photo = null;
  PATIS.push(CAN); PRODUITS.sources[3].nombre = PATIS.length; TOUS.w18 = Object.assign({ source: PRODUITS.sources[3] }, CAN);
  p = await contexte(b);
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 });
  p.jeu({ reponse: Object.assign({}, VIDE, { titre: 'Des posts sur vos cannellonis', resume: 'Je les ai cochés dans vos posts. Il reste à cliquer « Créer les posts ».' }), produits: comprendre(['canneloni'], 'inchange') });
  await poser(p, 'Fais un post sur les canneloni');
  await p.waitForSelector('.ipv-chat', { timeout: 15000 });
  const f7 = await texte(p, '#db-ia-page .ag-d');
  verifie('« canneloni » : « j’ai compris « Cannelloni ricotta », coché à droite », sans « Je ne trouve pas »', /« canneloni » : j’ai compris « Cannelloni ricotta », coché à droite\./.test(f7) && !/Je ne trouve pas/.test(f7), f7);
  verifie('le cannelloni coché à droite', (await coches(p)).includes('w18'), await coches(p));
  await p.locator('[data-iaprpick="w18"]').first().click();
  verifie('un clic dans le fil le retire', !(await coches(p)).includes('w18'), await coches(p));
  await p.locator('[data-iaprpick="w18"]').first().click();
  await photo(p, 'code-6-nom-mal-orthographie');
  await p.locator('[data-ipvautre]').first().click().catch(() => {});
  await p.locator('[data-ipvq]').click(); await p.keyboard.type('caneloni', { delay: 40 });
  const r7 = await p.evaluate(() => [...document.querySelectorAll('.ipv-sous [data-ipvpr]')].map(e => e.dataset.ipvpr));
  verifie('« Chercher un produit… » : « caneloni » trouve le Cannelloni', r7.includes('w18'), r7);
  verifie('aucune erreur de script (orthographe)', p.err.length === 0, p.err);
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
