/* Le CODE de la maquette posts-promos-tfb (11/12/2026, Sam : « Coder et mettre en ligne ») : les gestes dans le vrai
 * dashboard — plus de modèle à promotion propre dans les variations, les menus de TF Buddy (sous le produit, un post de
 * plus, « Promo ▾ », le tiroir, la programmation par leur seul n°), le tiroir sans remise tapée, et la question de la
 * promotion du brief qui ne liste que ce que TF Buddy a pour les produits choisis.
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc. Les
 * routes des posts sont jouées ICI, à la forme du relais (src/assistant_posts.php) et du Marketing (sfAbPrets,
 * sfAbRelire, sfAbMenus) : rien ne part au Marketing, chez TF Buddy ni chez Meta. Les promotions 901 et 903 et le menu 4
 * sont écrits ici pour le banc (le menu 4 est celui que TF Buddy rend pour le sandwich « Brie, Pommes & Miel » de Halle,
 * lu le 11/12/2026). Les visuels : ceux du vrai dessin (bûches : posts-prix-promos/banc/rendre_code.php ; sandwich :
 * img/rendus de cette maquette). Le relais et le Marketing ont leurs tests (panel/bin/tests_assistant_posts.php,
 * marketing/app/api/social/bin/tests.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   php panel/docs/maquettes/posts-prix-promos/banc/rendre_code.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/posts-promos-tfb/capturer-code.cjs <banc> <rendus>
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], RENDUS = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
const GABARITS = path.join(__dirname, '../posts-gabarits/img');
const ICI = path.join(__dirname, 'img');
if (!DOS || !RENDUS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <banc> <rendus>'); process.exit(2); }

const jour = i => new Date(Date.UTC(2026, 10, 19 + i)).toISOString().slice(0, 10);
const MODELES = [
  { id: 'fp-produit', nom: 'Produit du jour', type: 'produit', promo: { kind: 'aucune', min: 5, max: 30, offres: [] }, periode: false, produit: 'choix' },
  { id: 'fp-remise', nom: 'Promotion', type: 'promo', promo: { kind: 'remise', min: 5, max: 30, offres: [] }, periode: true, produit: 'choix' },
  { id: 'fp-offre', nom: 'Offre spéciale', type: 'promo', promo: { kind: 'offre', min: 5, max: 30, offres: ['2+1', '1+1 gratuit'] }, periode: true, produit: 'choix' },
];
const STYLES = [
  { id: 'vitrine', nom: 'Vitrine', dit: 'Centré, le produit au milieu, le prix en pastille.' }, { id: 'plein', nom: 'Plein cadre', dit: 'Le produit en très grand.' },
  { id: 'prix', nom: 'Le prix', dit: 'Le prix en géant.' }, { id: 'promotion', nom: 'La promotion', dit: 'La promotion ou le menu de TF Buddy en très grand.' },
  { id: 'etiquette', nom: 'L’étiquette', dit: 'Le nom et le prix sur une étiquette.' }, { id: 'rdv', nom: 'Le rendez-vous', dit: 'Un jour, des heures.' }];
const BUTS = [{ id: 'venir', nom: 'faire venir du monde en magasin', ouvert: true }, { id: 'vendre', nom: 'vendre plus d’un produit', ouvert: true },
  { id: 'promo', nom: 'faire connaître une promotion', ouvert: true }, { id: 'gamme', nom: 'montrer la gamme du moment', ouvert: true },
  { id: 'evenement', nom: 'annoncer un événement', ouvert: false }, { id: 'calme', nom: 'remplir les jours calmes', ouvert: true }];
// « La promo de la semaine » (−15 %) est devenue « Les promos du réseau » : ce que TF Buddy a (`reseau`).
const BRIEFS = [{ id: 'promo-semaine', nom: 'Les promos du réseau', brief: { but: 'promo', produits: [], prix: true, promo: 'reseau', semaines: 1, rythme: 3, styles: [] } }];
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 1 }, brief: true, styles: STYLES, buts: BUTS, briefs: BRIEFS,
  calendrier: { jours: Array.from({ length: 22 }, (_, i) => ({ jour: jour(i), ouvert: i > 1, raison: i > 1 ? null : 'trop proche', prevus: 0 })),
    places: { '2026-11-16': 2, '2026-11-23': 3, '2026-11-30': 3, '2026-12-07': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'modele' },
  modeles: MODELES };
const FONDS = [{ id: 'creme', nom: 'Crème', couleur: '#F5EFE4' }, { id: 'ruby', nom: 'Ruby', couleur: '#8D1D2C' }, { id: 'abricot', nom: 'Abricot', couleur: '#F2C9A0' }, { id: 'noir', nom: 'Noir', couleur: '#232220' }];
const MISES = [{ id: 'vitrine', nom: 'Vitrine', detail: 'Centré.' }, { id: 'plein', nom: 'Plein cadre', detail: 'Le produit en très grand.' },
  { id: 'etiquette', nom: 'L’étiquette', detail: 'Le nom et le prix sur une étiquette de vitrine.' }];
// 901 vaut maintenant, 903 commence après les trois semaines des posts ; le menu 4 se déclenche avec le sandwich.
const P901 = { id: 901, type: 'bundle', nom: '2+1 sur les bûches', court: '2+1', libelle: '2 achetées, la 3e offerte', du: jour(0), au: jour(12), portee: 'Catégorie Bûches' };
const P903 = { id: 903, type: 'remise', nom: '−20 % fin d’année', court: '−20 %', libelle: '−20 % sur la bûche', du: jour(26), au: jour(32), portee: 'Produit' };
const M4 = { id: 4, nom: 'Menu Lunch · & Boisson', court: '7,80 €', detail: 'Une boisson · Dessert', libelle: 'Menu Lunch · & Boisson : 7,80 €', libelleSansPrix: 'Menu Lunch · & Boisson' };
const PROD = { p1: { id: 'p1', nom: 'Bûche chocolat', prix: '19,90', photo: '/maquette-rendus/photo-p1.png', promotions: [P901, P903], menus: [] },
  p4: { id: 'p4', nom: 'Brie, Pommes & Miel', prix: '5,80', photo: '/maquette-rendus/photo-p4.png', promotions: [], menus: [{ id: M4.id, nom: M4.nom, court: M4.court, detail: M4.detail }] },
  p3: { id: 'p3', nom: 'Saint Nicolas lait', prix: '7,90', photo: '/maquette-rendus/photo-p3.png', promotions: [], menus: [] } };
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: [PROD.p1, PROD.p4] },
  { id: 'c12', type: 'campagne', titre: 'Saint-Nicolas', du: '2026-11-28', au: '2026-12-06', detail: 'campagne du réseau', produits: [PROD.p3] }],
  lus: [{ nom: 'Gamme en cours', lu: true }, { nom: 'Campagnes du réseau', lu: true }, { nom: 'Promotions du réseau', lu: true }, { nom: 'Menus TF Buddy', lu: true }],
  fonds: FONDS, mises: MISES, variationsMax: 3, pretsMax: 12 };
const SOURCE = { p1: 'gamme « Fêtes de fin d’année »', p4: 'gamme « Fêtes de fin d’année »', p3: 'campagne « Saint-Nicolas »' };

/** Une proposition relue, à la forme de sfAbPrete / sfAbRelire du Marketing puis d'agpVue du relais. */
function prete(c) {
  const n = Object.assign({}, c), fond = FONDS.some(f => f.id === n.fond) ? n.fond : 'creme', p = PROD[n.produit] || PROD.p1, erreurs = [];
  let m = MODELES.find(x => x.id === n.modele) || MODELES[0], promotion = null, menu = null;
  if (n.promotion) {
    const x = p.promotions.find(y => y.id === +n.promotion), j = n.jour || jour(2);
    if (!x) { erreurs.push('Cette promotion du réseau ne vaut plus pour ce produit, ou ne se lit pas.'); }
    else if (x.du > j) { erreurs.push(`La promotion « ${x.nom} » ne commence que le ${x.du}.`); }
    else { promotion = x; if (m.promo.kind === 'remise' || m.promo.kind === 'prix') { m = MODELES[2]; } }
  } else if (n.menu) {
    // sfAbRelireMenu : relu ; un modèle qui a sa promotion propre passe au modèle sans promotion
    const x = p.menus.find(y => y.id === +n.menu);
    if (!x) { erreurs.push('Ce menu n’est plus ouvert pour ce produit dans TF Buddy.'); } else { menu = { id: M4.id, nom: M4.nom, court: M4.court, detail: M4.detail }; m = MODELES[0]; }
  } else if (m.promo.kind !== 'aucune') { m = MODELES[0]; }   // sfCmNormaliser : rien d'inventé
  const sansPrix = n.sansPrix === true;
  const mise = MISES.some(x => x.id === n.mise) ? n.mise : 'vitrine';
  const offre = promotion ? promotion.court : null;
  const sw = p.id === 'p4';
  const image = erreurs.length ? null : sw ? `/maquette-ici/${menu ? (mise === 'etiquette' ? 'brie-menu-etiquette-abricot' : 'brie-menu-promotion-ruby') : 'brie-vitrine-creme'}.jpg`
    : `/maquette-rendus/${mise}-${fond}${promotion ? '-promo' : sansPrix ? '-sans' : ''}.jpg`;
  const base = `${p.nom}${sansPrix ? '' : ' : ' + p.prix + ' €'} chez L’Atelier By Halle.`;
  const q = { jour: n.jour || null, heure: n.heure || '11:00', modele: m.id, modeleNom: m.nom, produit: p.id, remise: null, offre, prixPromo: null,
    du: promotion ? promotion.du : null, au: promotion ? promotion.au : null, fond, mise, titre: m.nom, canaux: { fb: true, ig: true }, erreurs,
    sansPrix: sansPrix || undefined, promotion, menu, image,
    texte: base + (promotion ? ' ' + promotion.libelle + '. Offre du réseau, dans la limite des stocks.' : menu ? ' ' + (sansPrix ? M4.libelleSansPrix : M4.libelle) + '.' : ' En vitrine, ouvert de 7 h à 18 h.') };
  q.cle = `${m.id}|${p.id}|${fond}|${mise}${promotion ? '|p' + promotion.id : ''}${menu ? '|m' + menu.id : ''}`; return q;
}

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { prets: [], apercu: [], programmer: [], propositions: [], questions: [] };
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const nom = path.basename(new URL(r.request().url()).pathname);
    const m = nom.match(/^photo-(p\d)\.png$/), f = m ? (m[1] === 'p4' ? path.join(ICI, 'sandwich-brie.png') : path.join(GABARITS, { p1: 'buche-choco', p3: 'stnicolas' }[m[1]] + '.png')) : path.join(RENDUS, nom);
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: f.endsWith('.png') ? 'image/png' : 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-ici/*', r => { const f = path.join(ICI, 'rendus', path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/briefs*', r => r.fulfill({ status: 200, json: { briefs: [] } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/pub?*', r => r.fulfill({ status: 200, json: { ouvert: true, raison: null, conseil: 2,
    options: [{ n: 2, nom: 'Coup de pouce', montant: 15, jours: 3, rayon: 5, portee: 2400 }], budget: { montant: 500, depense: 88, epuise: false } } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/prets', r => {
    const c = r.request().postDataJSON(); vus.prets.push(c);
    // sfAbPrets : les variations au seul modèle sans promotion propre ; puis, avec `promos`, un post par produit qui a une
    // promotion, et avec `menus`, un post par produit qui déclenche un menu (le premier).
    const mises = (c.mises || MISES.map(m => m.id)), out = [], F = FONDS.length; let reste = 0;
    c.produits.forEach((pid, i) => {
      const vues = new Set(); let n = 0;
      for (let k = 0; k < F * mises.length; k++) {
        const q = prete({ modele: 'fp-produit', produit: pid, fond: FONDS[(i + k) % F].id, mise: mises[(i + k) % mises.length], sansPrix: c.sansPrix });
        if (vues.has(q.cle) || c.exclure.includes(q.cle)) { continue; } vues.add(q.cle);
        if (n < c.variations) { out.push(Object.assign(q, { source: SOURCE[pid] })); n++; } else { reste++; }
      }
      const x = c.promos && PROD[pid].promotions.find(y => y.au >= jour(2) && y.du <= jour(21));
      if (x) { const ja = x.du > jour(2) ? x.du : jour(2), q = prete({ modele: 'fp-offre', produit: pid, fond: FONDS[(i + c.variations) % F].id, mise: mises[(i + c.variations) % mises.length], promotion: x.id, jour: ja, sansPrix: c.sansPrix });
        if (!c.exclure.includes(q.cle)) { out.push(Object.assign(q, { jour: null, source: SOURCE[pid], jourApercu: ja })); } }
      const mn = c.menus && PROD[pid].menus[0];
      if (mn) { const q = prete({ modele: 'fp-produit', produit: pid, fond: FONDS[(i + c.variations + 1) % F].id, mise: mises[(i + c.variations + 1) % mises.length], menu: mn.id, sansPrix: c.sansPrix });
        if (!c.exclure.includes(q.cle)) { out.push(Object.assign(q, { source: SOURCE[pid] })); } }
    });
    return r.fulfill({ status: 200, json: { prets: out, reste, jourApercu: jour(2), promotionsLues: true, menusLus: true } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/apercu', r => { const c = r.request().postDataJSON(); vus.apercu.push(c); return r.fulfill({ status: 200, json: { proposition: prete(c.proposition) } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/programmer', r => {
    const c = r.request().postDataJSON(); vus.programmer.push(c);
    return r.fulfill({ status: 200, json: { resultats: c.propositions.map(p => ({ jour: p.jour, ok: true, deja: false, statut: 'Programmé', heure: p.heure, titre: 'Post', erreur: null, dark: false, pub: null })),
      programmes: c.propositions.length, semaines: [] } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/propositions', r => {
    const c = r.request().postDataJSON(); vus.propositions.push(c);
    const B = c.brief || {}, J = c.jours || [];
    return r.fulfill({ status: 200, json: { propositions: J.map((j, k) => Object.assign(prete({ modele: 'fp-produit', produit: 'p4', fond: 'ruby', mise: 'vitrine', menu: B.promo === 'menu' ? B.promoId : null, jour: j }), { jour: j })),
      phrase: '', semaines: [], calcul: { jours: J } } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin', r => { if (r.request().method() !== 'POST') { return r.fallback(); } vus.questions.push(r.request().postDataJSON()); return r.fulfill({ status: 500, json: { error: 'pas ici' } }); });
  const p = await ctx.newPage(); p.err = []; p.vus = vus;
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g, #db-ia-page .ia-eqb', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  return p;
}
const images = p => p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img, .ipv-tiroir img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
const photo = async (p, nom) => { await images(p); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: 900 } }); console.log('✓', nom, p.err.length ? p.err : ''); };
const voir = (p, sel, dy) => p.evaluate(([s, d]) => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -(d || 70)); } }, [sel, dy]);
const texte = (p, sel) => p.locator(sel).first().textContent().then(t => t.replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ')).catch(() => '');
const tout = l => l.textContent().then(t => t.replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ')).catch(() => '');
const calme = p => p.waitForFunction(() => !document.querySelector('.ipv .refait, .ipv-tiroir img.refait'), null, { timeout: 15000 }).catch(() => {});
const carte = (p, debut) => p.locator('.ipv-posts .ia-post').filter({ has: p.locator(`[data-ipvretirer^="${debut}"]`) }).first();
const rep = (p, cle, v) => p.locator(`[data-iabrep="${cle}"][data-v="${v}"]`).first().click();

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const p = await contexte(b);
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 });

  /* 1. L'étape des produits : le menu sous le sandwich, l'interrupteur dit « la promotion ou le menu », le compte. */
  verifie('« 1 menu TF Buddy » sous le sandwich, la promotion sous la bûche',
    /1 menu TF Buddy/.test(await texte(p, 'label.ipv-pr:has([data-ipvpr="p4"]) .pr-promo')) && /2\+1 du réseau/.test(await texte(p, 'label.ipv-pr:has([data-ipvpr="p1"]) .pr-promo')),
    await texte(p, 'label.ipv-pr:has([data-ipvpr="p4"])'));
  verifie('« Un post avec la promotion ou le menu de TF Buddy » : 2 posts de plus, la bûche et le sandwich',
    /promotion ou le menu de TF Buddy/.test(await texte(p, '.pp-ligne:has([data-ipvpromos])')) && /2 posts de plus : Bûche chocolat \(2\+1\), Brie, Pommes & Miel \(/.test(await texte(p, '.pp-ligne:has([data-ipvpromos])')),
    await texte(p, '.pp-ligne:has([data-ipvpromos])'));
  verifie('le compte : 3 produits × 2 = 6, plus 2 en promotion ou en menu : 8', /6 posts et 2 posts en promotion ou en menu : 8 posts prêts/.test(await texte(p, '.ipv-var')), await texte(p, '.ipv-var'));
  await voir(p, '.ipv-src', 120); await photo(p, 'code-1-etape-des-produits');

  /* 2. Les posts prêts : aucun modèle à promotion propre tiré ; le post avec le menu ; « Sans promo » éteint. */
  await p.locator('[data-ipvcreer]').click();
  await p.waitForSelector('.ipv-posts .ia-post', { timeout: 15000 });
  const d0 = p.vus.prets[0] || {};
  verifie('la demande porte promos et menus', d0.promos === true && d0.menus === true, d0);
  const cles = await p.evaluate(() => [...document.querySelectorAll('.ipv-posts [data-ipvretirer]')].map(e => e.dataset.ipvretirer));
  verifie('huit posts : aucune « Promotion en % », un post |p901, un post |m4', cles.length === 8 && !cles.some(c => /^fp-remise/.test(c)) && cles.filter(c => /\|p901$/.test(c)).length === 1
    && cles.filter(c => /^fp-produit\|p4\|.*\|m4$/.test(c)).length === 1, cles);
  const cm = p.locator('.ipv-posts .ia-post').filter({ has: p.locator('[data-ipvretirer$="|m4"]') }).first();
  verifie('le post au menu : « 7,80 € ▾ » en bordeaux, la ligne « Menu TF Buddy », le texte du menu',
    /7,80 €/.test(await texte(cm, '[data-ipvpromomenu]')) && await cm.locator('[data-ipvpromomenu].on').count() === 1
    && /Menu TF Buddy « Menu Lunch · & Boisson » · 7,80 €/.test(await texte(cm, '.pp-pro')) && /Menu Lunch · & Boisson : 7,80 €/.test(await texte(cm, 'p.t')), await tout(cm));
  const sansP = p.locator('.ipv-posts .ia-post').filter({ has: p.locator('[data-ipvretirer*="|p3|"]') }).first();
  verifie('le Saint Nicolas (ni promotion ni menu) : « Sans promo », éteint', await sansP.locator('button.pp-promo[disabled]').count() === 1);
  await voir(p, '.ipv-posts', 120); await photo(p, 'code-2-posts-prets');

  /* 3. « Promo ▾ » d'un post du sandwich : la section « Menus TF Buddy » ; le menu choisi part par son n°. */
  const c4 = p.locator('.ipv-posts .ia-post').filter({ has: p.locator('[data-ipvretirer^="fp-produit|p4|"]:not([data-ipvretirer$="|m4"])') }).first();
  const cle4 = await c4.locator('[data-ipvretirer]').getAttribute('data-ipvretirer');
  await c4.locator('[data-ipvpromomenu]').click();
  await p.waitForSelector('.pp-menu', { timeout: 5000 });
  verifie('le menu : « Aucune promotion », puis « Menus TF Buddy » et le Menu Lunch avec son prix',
    await p.locator('.pp-menu [data-ipvpromo]').count() === 1 && /Menus TF Buddy/.test(await texte(p, '.pp-menu')) && await p.locator('.pp-menu [data-ipvmenu="4"]').count() === 1
    && /7,80 € · Une boisson · Dessert/.test(await texte(p, '.pp-menu [data-ipvmenu="4"]')), await texte(p, '.pp-menu'));
  await voir(p, '.pp-menu', 260); await photo(p, 'code-3-promo-menus');
  await p.locator('.pp-menu [data-ipvmenu="4"]').click(); await calme(p);
  const a1 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  verifie('le menu choisi : seul son n° part (ni promotion, ni remise, ni offre)', a1.proposition.menu === 4 && !('promotion' in a1.proposition) && !('remise' in a1.proposition) && !('offre' in a1.proposition), a1);
  // il devient le même post que celui au menu déjà prêt (même clé) ou un autre fond : dans les deux cas, la ligne du menu
  const dit = await p.evaluate(() => document.querySelector('.ipv')?.textContent || '');
  verifie('le post redessiné au menu, ou « déjà prêt » s’il existe à l’identique', /Menu TF Buddy « Menu Lunch/.test(dit) || /déjà prêt/.test(dit));
  // « Aucune promotion » le rend tel qu'il était
  const c4b = p.locator('.ipv-posts .ia-post').filter({ has: p.locator(`[data-ipvretirer^="${cle4.split('|').slice(0, 4).join('|')}"]`) }).first();
  await c4b.locator('[data-ipvpromomenu]').click(); await p.waitForSelector('.pp-menu');
  await p.locator('.pp-menu [data-ipvpromo="0"]').click(); await calme(p);
  const a2 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  verifie('« Aucune promotion » : ni menu ni promotion ne part', !('menu' in a2.proposition) && !('promotion' in a2.proposition), a2);
  await p.keyboard.press('Escape');

  /* 4. Le tiroir : plus de remise tapée, la promotion ou le menu de TF Buddy dans une liste, pas de modèle à remise. */
  await p.locator('[data-ipvecran="cal"]').click();
  await p.waitForSelector('.ipv-cal .ipv-j', { timeout: 15000 });
  await p.locator(`[data-ipvjour="${jour(5)}"]`).click();
  await p.waitForSelector('.ipv-choisir', { timeout: 5000 });
  const vm = p.locator('.ipv-choisir [data-ipvchoisir$="|m4"]').first();
  verifie('au calendrier, le post au menu se dit par son prix', /7,80 €/.test(await texte(vm, 'small')), await texte(vm, 'small'));
  await vm.click(); await p.waitForSelector('.ipv-tiroir', { timeout: 5000 }); await calme(p);
  const a3 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  verifie('posé, il est relu à ce jour-là avec son menu', a3.proposition.jour === jour(5) && a3.proposition.menu === 4, a3);
  verifie('le tiroir : « Promotion ou menu de TF Buddy », le menu choisi, aucune remise à taper, aucun modèle à remise',
    /Promotion ou menu de TF Buddy/.test(await texte(p, '.ipv-tiroir')) && await p.locator('.ipv-tiroir select[data-ipvpromosel]').inputValue() === 'm:4'
    && await p.locator('.ipv-tiroir [data-ipvchamp="remise"], .ipv-tiroir [data-ipvchamp="offre"]').count() === 0
    && await p.locator('.ipv-tiroir [data-ipvchamp="modele"]').count() === 1, await texte(p, '.ipv-tiroir'));
  await photo(p, 'code-4-tiroir');
  await p.locator('.ipv-tiroir [data-ipvok]').click();
  await p.locator(`[data-ipvjour="${jour(7)}"]`).click();
  await p.locator('.ipv-choisir [data-ipvchoisir$="|p901"]').first().click(); await p.waitForSelector('.ipv-tiroir'); await calme(p);
  verifie('le tiroir de la bûche : la 903 éteinte (elle commence après ce post)', await p.locator('.ipv-tiroir select[data-ipvpromosel] option[value="p:903"][disabled]').count() === 1
    && await p.locator('.ipv-tiroir select[data-ipvpromosel]').inputValue() === 'p:901');
  await p.locator('.ipv-tiroir [data-ipvok]').click();

  /* 5. Programmer : le menu et la promotion par leur seul n°. */
  await p.locator('[data-ipvprog]').click();
  await p.waitForSelector('.ipv-cal .ipv-j .ok', { timeout: 15000 });
  const pr = p.vus.programmer[0] || { propositions: [] };
  const ch = ['jour', 'heure', 'modele', 'produit', 'produits', 'remise', 'offre', 'du', 'au', 'fond', 'mise', 'fb', 'ig', 'type', 'pub', 'sansPrix', 'promotion', 'menu'];
  const qm = pr.propositions.find(q => q.menu) || {}, qp = pr.propositions.find(q => q.promotion) || {};
  verifie('un clic programme les deux : le menu 4 par son n°, la promotion 901 par son n° ; aucun autre champ', pr.propositions.length === 2
    && pr.propositions.every(q => Object.keys(q).every(k => ch.includes(k))) && qm.menu === 4 && !('promotion' in qm) && qp.promotion === 901 && !('menu' in qp), pr);

  /* 6. Le brief : la question de la promotion liste ce que TF Buddy a pour les produits choisis. */
  const p2 = await contexte(b);
  await p2.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p2.waitForSelector('.ipv [data-iabouvrir]', { timeout: 15000 });
  await p2.locator('.ipv [data-iabouvrir]').click();
  await p2.waitForSelector('.iab .iab-m', { timeout: 15000 });
  verifie('le modèle « Les promos du réseau », ouvert (TF Buddy a de quoi)', /Les promos du réseau/.test(await texte(p2, '.iab-ms')) && await p2.locator('.iab-m[disabled]').count() === 0, await texte(p2, '.iab-ms'));
  await p2.locator('.iab-q [data-iabquestions]').click();
  await rep(p2, 'but', 'vendre');
  await p2.waitForSelector('[data-iabsrc]', { timeout: 5000 });
  await p2.locator('[data-iabsrc="g7"]').click(); await p2.locator('[data-iabprodok]').click();
  await rep(p2, 'prix', '1');
  await p2.waitForSelector('[data-iabrep="tfb"]', { timeout: 5000 });
  const q = await texte(p2, '.iab-q');
  verifie('« Une promotion ? » : Non, les promotions de TF Buddy, le menu ; ni remise ni offre à choisir', await p2.locator('[data-iabrep="remise"], [data-iabrep="offre"]').count() === 0
    && await p2.locator('[data-iabrep="tfb"][data-v="p:901"]').count() === 1 && await p2.locator('[data-iabrep="tfb"][data-v="m:4"]').count() === 1
    && await p2.locator('[data-iabrep="promo"][data-v="non"]').count() === 1 && /Je regarde dans TF Buddy/.test(q), q);
  verifie('la 903, qui commence après les posts, est grisée et le dit', await p2.locator('[data-iabrep="tfb"][data-v="p:903"][disabled]').count() === 1 && /après vos posts/.test(q), q);
  await voir(p2, '#db-ia-page .tq-o'); await photo(p2, 'code-5-brief-promotion');
  await rep(p2, 'tfb', 'm:4');
  await p2.waitForSelector('[data-iabsem]', { timeout: 5000 });
  await p2.locator('[data-iabquandok]').click();
  await p2.waitForSelector('[data-iabsty]', { timeout: 5000 });
  await p2.locator('[data-iabstyok]').click();
  await p2.waitForSelector('.iab-n', { timeout: 5000 });
  verifie('le brief se relit : « Oui : Menu Lunch · & Boisson — 7,80 € »', /Menu Lunch · & Boisson — 7,80 €/.test(await texte(p2, '.iab-tb')), await texte(p2, '.iab-tb'));
  await p2.locator('[data-iabgo]').click();
  await p2.waitForFunction(() => document.querySelectorAll('.ia-posts .ia-post').length > 0, null, { timeout: 15000 }).catch(() => {});
  const bp = (p2.vus.propositions[0] || {}).brief || {};
  verifie('le brief part avec promo « menu », promoId 4, et ni remise ni offre', bp.promo === 'menu' && bp.promoId === 4 && bp.remise === null && bp.offre === null, bp);
  verifie('aucune question n’est partie au modèle', p.vus.questions.length === 0 && p2.vus.questions.length === 0);
  verifie('aucune erreur dans la page', p.err.length === 0 && p2.err.length === 0, p.err.concat(p2.err));
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
