/* Maquette posts-sans-photo (12/12/2026, Sam : « si le produit demandé n'a pas de photo (médiathèque ou webshop),
 * seulement le dire dans le chat »). Le vrai dashboard au banc (comme ../posts-autres-produits/capturer-code.cjs) :
 * l'AVANT est le code en ligne (le produit sans photo est coché et son post part avec un vide au milieu : le rendu du
 * vrai moteur, banc/rendre.php) ; l'APRÈS est dessiné sur la vraie page (le fil et la liste modifiés dans le DOM).
 *
 *   node panel/docs/maquettes/posts-sans-photo/capturer.cjs <banc>
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const RACINE = path.join(__dirname, '../../../..');
const METIERS = path.join(RACINE, 'trooper/public/trooper/metiers');
const IMG = path.join(__dirname, '../posts-autres-produits/img'), ICI = path.join(__dirname, 'img');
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
const BISC = [Object.assign(P('w18', 'Damier - 100 g.', '3,50', 'x', 16), { photo: null }), Object.assign(P('w19', 'Amandes & Cannelles - 100 g', '3,50', 'x', 17), { photo: null })];
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: GAMME },
  { id: 'w-viennoise', type: 'webshop', titre: 'Viennoiserie', du: null, au: null, detail: null, nombre: VIENN.length, produits: VIENN },
  { id: 'w-boulange', type: 'webshop', titre: 'Boulangerie', du: null, au: null, detail: null, nombre: BOUL.length, produits: BOUL },
  { id: 'w-patisser', type: 'webshop', titre: 'Pâtisserie', du: null, au: null, detail: null, nombre: PATIS.length, produits: PATIS },
  { id: 'w-biscuit', type: 'webshop', titre: 'Biscuiterie', du: null, au: null, detail: null, nombre: BISC.length, produits: BISC }],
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
  damier: { reponse: Object.assign({}, VIDE, { titre: 'Des posts sur le croissant et le damier', resume: 'Je les ai cochés dans vos posts. Il reste à cliquer « Créer les posts ».' }),
    produits: comprendre(['croissant', 'damier'], 'inchange') },
};

/** Une proposition prête, à la forme du relais (agpVue). */
function prete(pid, fond, mise, sansPrix, ens) {
  const p = TOUS[pid], gamme = mise === 'gamme';
  const q = { jour: null, heure: '11:00', modele: gamme ? 'fp-gamme' : 'fp-produit', modeleNom: gamme ? 'La gamme' : 'Produit du jour', produit: pid, remise: null, offre: null, prixPromo: null, du: null, au: null,
    fond, mise, titre: 'Post', canaux: { fb: true, ig: true }, erreurs: [], sansPrix: sansPrix || undefined, promotion: null, menu: null, image: p.photo || '/maquette-ici/damier-vitrine-creme.jpg',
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
  await ctx.route('**/maquette-ici/*', r => { const f = path.join(ICI, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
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
  const ouvrir = async () => { const p = await contexte(b); await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click(); await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 }); p.jeu(REPONSES.damier);
    await poser(p, 'Fais-moi des posts sur le croissant et le damier'); await p.waitForSelector('.ipv-chat', { timeout: 15000 }); return p; };

  /* AVANT 1 : le code en ligne — le damier (sans photo) est coché comme le croissant. */
  let p = await ouvrir();
  verifie('avant : le damier est coché à droite', (await coches(p)).includes('w18'), await coches(p));
  await photo(p, 'avant-1-chat');
  /* AVANT 2 : son post part, un vide au milieu. */
  await p.locator('[data-iaprcreer]').click();
  await p.waitForSelector('.ipv-posts .ia-post', { timeout: 15000 });
  await voir(p, '.ipv-posts', 120); await photo(p, 'avant-2-post-sans-photo');
  await p.context().close();

  /* APRÈS : l'agent le dit dans le fil, une phrase ; le damier n'est pas coché, pas de post pour lui. */
  p = await ouvrir();
  await p.locator('.ipv-chat [data-ipvpr="w18"]').first().uncheck();   // le vrai geste : les comptes suivent
  await p.waitForTimeout(300);
  await p.evaluate(() => {
    const fil = [...document.querySelectorAll('#db-ia-page .tq-b.lui.iab-q')].find(e => /J’ai coché à droite/.test(e.textContent));
    if (fil) {
      fil.querySelectorAll('[data-iaprpick="w18"]').forEach(e => e.remove());
      const t = document.createElement('p'); t.className = 'tq-b lui';
      t.textContent = 'Je n’ai pas de photo de « Damier - 100 g. », ni dans la médiathèque ni sur le webshop : pas de post pour lui. Ajoutez une photo dans la médiathèque de TF Buddy, puis redemandez-le-moi.';
      fil.after(t);
    }
    document.querySelectorAll('.ipv-chat label.ipv-pr').forEach(l => { if (l.querySelector('[data-ipvpr="w18"]')) { l.remove(); } });
    const c = document.querySelector('[data-iaprcreer]'); if (c) { c.textContent = 'Créer les 2 posts'; }
    // le fil défile jusqu'en bas, comme après une réponse
    let e = document.querySelector('[data-iaprcreer]');
    while (e && e !== document.body) { if (e.scrollHeight > e.clientHeight + 4 && /(auto|scroll)/.test(getComputedStyle(e).overflowY)) { e.scrollTop = e.scrollHeight; } e = e.parentElement; }
  });
  verifie('après : le damier n’est plus coché, la phrase est dans le fil', !(await coches(p)).includes('w18') && /pas de photo de « Damier/.test(await texte(p, '#db-ia-page .ag-d')), await texte(p, '#db-ia-page .ag-d'));
  await photo(p, 'apres-chat');
  verifie('aucune erreur de script', p.err.length === 0, p.err);
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
