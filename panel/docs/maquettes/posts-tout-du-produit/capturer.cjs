/* Maquette posts-tout-du-produit (12/12/2026, Sam : « il doit montrer tout ce qui est lié au produit (menu, promotion,
 * campagne, illustration) ») : la bûche chocolat a quatre promotions de TF Buddy (dont une qui commence après les posts),
 * un menu, elle est dans la gamme en cours ET dans une campagne du réseau, et a trois illustrations (photo du webshop,
 * médiathèque de TF Buddy, dessin du catalogue).
 *   avant : le code en ligne — une ligne sous le nom (« 2+1 du réseau … · et 3 autres · 1 menu »), rien sur la campagne ni l'illustration ;
 *   après : sous chaque produit coché, « Lié à ce produit » : promotions, menus, campagnes, illustrations, et ce que cela donne en posts.
 * Le vrai dashboard (site assemblé) ; l'« après » est posé dans la page (maquette : le code ne le dit pas encore).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/posts-chaque-promo/banc/rendre.php marketing/app/api/social <rendus>
 *   MODE=avant|apres|code node panel/docs/maquettes/posts-tout-du-produit/capturer.cjs <banc> <rendus>
 *   code : le code en ligne — depuis le 12/12/2026 (maquette lie-toujours-ouvert, « Coder et mettre en ligne ») le bloc est
 *   toujours ouvert sous chaque produit, sans bouton ; le choix d'une illustration, ce qui part.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const MODE = process.env.MODE || 'avant', OUT = __dirname, DOS = process.argv[2], RENDUS = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
const GABARITS = path.join(__dirname, '../posts-gabarits/img');
const PT = path.join(__dirname, '../posts-promos-tfb');
const ILLUS = path.join(__dirname, '../../../../marketing/app/api/social/public/img/illus/products');
const ICI = path.join(PT, 'img');
if (!DOS || !RENDUS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer.cjs <banc> <rendus>'); process.exit(2); }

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
const P902 = { id: 902, type: 'bundle', nom: 'Bûche + 2 cafés', court: '24,00 €', libelle: 'Bundle : la bûche et 2 cafés = 24,00 €', du: jour(0), au: jour(21), portee: 'Votre boutique' };
const P904 = { id: 904, type: 'remise', nom: '−15 % le week-end', court: '−15 %', libelle: '−15 % sur la bûche le week-end', du: jour(2), au: jour(16), portee: 'Toutes les boutiques' };
const M7 = { id: 7, nom: 'Menu Dessert · Bûche + café', court: '6,50 €', detail: 'Une part de bûche · Un café' };
const PROD = { p1: { id: 'p1', nom: 'Bûche chocolat', prix: '19,90', photo: '/maquette-rendus/photo-p1.png', promotions: [P901, P902, P904, P903], menus: [M7] },
  p4: { id: 'p4', nom: 'Brie, Pommes & Miel', prix: '5,80', photo: '/maquette-rendus/photo-p4.png', promotions: [], menus: [{ id: M4.id, nom: M4.nom, court: M4.court, detail: M4.detail }] },
  p3: { id: 'p3', nom: 'Saint Nicolas lait', prix: '7,90', photo: '/maquette-rendus/photo-p3.png', promotions: [], menus: [] } };
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: [PROD.p1, PROD.p4] },
  { id: 'c12', type: 'campagne', titre: 'Saint-Nicolas', du: '2026-11-28', au: '2026-12-06', detail: 'campagne du réseau', produits: [PROD.p3, PROD.p1] }],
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
    : `/maquette-rendus/${mise}-${fond}${promotion ? '-p' + promotion.id : ''}.jpg`;
  const base = `${p.nom}${sansPrix ? '' : ' : ' + p.prix + ' €'} chez L’Atelier By Halle.`;
  const q = { jour: n.jour || null, heure: n.heure || '11:00', modele: m.id, modeleNom: m.nom, produit: p.id, remise: null, offre, prixPromo: null,
    du: promotion ? promotion.du : null, au: promotion ? promotion.au : null, fond, mise, titre: m.nom, canaux: { fb: true, ig: true }, erreurs,
    sansPrix: sansPrix || undefined, promotion, menu, image, illus: n.illus || null,
    texte: base + (promotion ? ' ' + promotion.libelle + '. Offre du réseau, dans la limite des stocks.' : menu ? ' ' + (sansPrix ? M4.libelleSansPrix : M4.libelle) + '.' : ' En vitrine, ouvert de 7 h à 18 h.') };
  q.cle = `${m.id}|${p.id}|${fond}|${mise}${promotion ? '|p' + promotion.id : ''}${menu ? '|m' + menu.id : ''}`; return q;
}

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { prets: [], apercu: [], programmer: [], propositions: [], questions: [], illus: [] };
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const nom = path.basename(new URL(r.request().url()).pathname);
    const m = nom.match(/^photo-(p\d)\.png$/), f = m ? (m[1] === 'p4' ? path.join(ICI, 'sandwich-brie.png') : path.join(GABARITS, { p1: 'buche-choco', p3: 'stnicolas' }[m[1]] + '.png')) : path.join(RENDUS, nom);
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: f.endsWith('.png') ? 'image/png' : 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-illus/*', r => { const n = path.basename(new URL(r.request().url()).pathname), f = n === 'cake.png' ? path.join(ILLUS, 'cake.png') : path.join(GABARITS, n);
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/png', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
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
      // avant : la première promotion qui vaut ; après : chacune.
      const xs = c.promos ? PROD[pid].promotions.filter(y => y.au >= jour(2) && y.du <= jour(21)) : [];
      (MODE !== 'avant' ? xs : xs.slice(0, 1)).forEach((x, k) => { const ja = x.du > jour(2) ? x.du : jour(2), q = prete({ modele: 'fp-offre', produit: pid, fond: FONDS[(i + c.variations) % F].id, mise: mises[(i + c.variations + k) % mises.length], promotion: x.id, jour: ja, sansPrix: c.sansPrix });
        if (!c.exclure.includes(q.cle)) { out.push(Object.assign(q, { jour: null, source: SOURCE[pid], jourApercu: ja })); } });
      const mn = c.menus && PROD[pid].menus[0];
      if (mn) { const q = prete({ modele: 'fp-produit', produit: pid, fond: FONDS[(i + c.variations + 1) % F].id, mise: mises[(i + c.variations + 1) % mises.length], menu: mn.id, sansPrix: c.sansPrix });
        if (!c.exclure.includes(q.cle)) { out.push(Object.assign(q, { source: SOURCE[pid] })); } }
    });
    return r.fulfill({ status: 200, json: { prets: out, reste, jourApercu: jour(2), promotionsLues: true, menusLus: true } });
  });
  // Les illustrations d'un produit (sfAbIllustrations du Marketing, puis agpIllustrations du relais).
  await ctx.route('**/api/cockpit/assistant/magasin/posts/illustrations?*', r => { vus.illus.push(r.request().url());
    return r.fulfill({ status: 200, json: { produit: 'p1', auto: 'mtk:11', mediathequeLue: true, illustrations: [
      { cle: 'webshop', genre: 'webshop', nom: 'photo du webshop', url: '/maquette-rendus/photo-p1.png', detoure: false },
      { cle: 'mtk:11', genre: 'mediatheque', nom: 'médiathèque, la vôtre', url: '/maquette-illus/buche-choco.png', detoure: false },
      { cle: 'mtk:12', genre: 'mediatheque', nom: 'médiathèque du réseau', url: '/maquette-illus/buche-fdb.png', detoure: true },
      { cle: 'dessin', genre: 'dessin', nom: 'dessin du catalogue', url: '/maquette-illus/cake.png', detoure: true }] } }); });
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

// L'« après » : sous la carte cochée, tout ce qui est lié au produit (ce que le Marketing lit déjà, plus les campagnes et
// les illustrations). Sobre : pas de badge ; le gris dit ce qui ne fera pas de post.
const LIE = `<div class="ipv-lie" style="flex-basis:100%;border:1px solid var(--color-border-tertiary);border-radius:8px;padding:12px 16px;background:var(--color-surface);font-size:13px;line-height:1.55">
  <div style="font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:var(--muted);margin-bottom:6px">Lié à « Bûche chocolat » dans TF Buddy</div>
  <div style="display:grid;grid-template-columns:170px 1fr;gap:6px 14px;align-items:baseline">
    <span style="color:var(--muted)">Promotions</span><span><b style="font-weight:500;color:var(--accent)">2+1</b> du réseau, du 19 novembre au 1 décembre · <b style="font-weight:500;color:var(--accent)">Bûche + 2 cafés</b>, bundle à 24,00 €, jusqu’au 10 décembre · <b style="font-weight:500;color:var(--accent)">−15 % le week-end</b>, du 21 novembre au 5 décembre · <span style="color:var(--muted)">−20 % fin d’année : commence le 15 décembre, après vos posts</span></span>
    <span style="color:var(--muted)">Menus</span><span><b style="font-weight:500;color:var(--accent)">Menu Dessert · Bûche + café</b>, 6,50 € (une part de bûche, un café)</span>
    <span style="color:var(--muted)">Gamme et campagnes</span><span>Gamme en cours « Fêtes de fin d’année », jusqu’au 31 décembre · Campagne du réseau « Saint-Nicolas », du 28 novembre au 6 décembre</span>
    <span style="color:var(--muted)">Illustrations</span><span style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
      <span style="display:flex;gap:8px;align-items:center"><img src="/maquette-rendus/photo-p1.png" alt="" style="width:46px;height:46px;object-fit:contain;border:1px solid var(--accent);border-radius:6px"> photo du webshop <small style="color:var(--muted)">· celle des posts</small></span>
      <span style="display:flex;gap:8px;align-items:center"><img src="/maquette-illus/buche-choco.png" alt="" style="width:46px;height:46px;object-fit:cover;border:1px solid var(--color-border-tertiary);border-radius:6px;filter:saturate(.8)"><img src="/maquette-illus/buche-fdb.png" alt="" style="width:46px;height:46px;object-fit:contain;border:1px solid var(--color-border-tertiary);border-radius:6px"> 2 dans la médiathèque de TF Buddy</span>
      <span style="display:flex;gap:8px;align-items:center"><img src="/maquette-illus/cake.png" alt="" style="width:46px;height:46px;object-fit:contain;border:1px solid var(--color-border-tertiary);border-radius:6px"> dessin du catalogue</span></span>
  </div>
  <div style="margin-top:8px;color:var(--muted)">En posts : 2 variations, 3 posts en promotion (2+1, Bûche + 2 cafés, −15 %) et 1 avec le menu · un clic sur une illustration la prend pour les posts de ce produit</div>
</div>`;

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const p = await contexte(b);
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 });
  for (const id of ['p4', 'p3']) { const c = p.locator(`.ipv [data-ipvpr="${id}"]`).first(); if (await c.isChecked().catch(() => false)) { await c.uncheck(); } }
  await p.waitForTimeout(300);
  const ligne = await texte(p, 'label.ipv-pr:has([data-ipvpr="p1"]) .pr-promo');
  verifie('avant : une seule ligne sous la bûche (la première promotion, le reste compté)', /2\+1 du réseau/.test(ligne) && /et 3 autres/.test(ligne) && /1 menu/.test(ligne), ligne);
  if (MODE === 'code') {
    const vus = p.vus;
    const cadre = p.locator('.ipv-prl:has([data-ipvpr="p1"])').first();
    await cadre.locator('.ipv-lie .ipv-il').first().waitFor({ timeout: 15000 });
    const bloc = await tout(cadre.locator('.ipv-lie'));
    const nPr = await p.locator('.ipv .ipv-prl:not(.sans)').count(), nLie = await p.locator('.ipv .ipv-prl .ipv-lie').count();
    verifie('code : plus de bouton ; sous chaque produit, son bloc, dans le même cadre ; la bûche reste cochée',
      await p.locator('[data-ipvlie]').count() === 0 && nLie >= 1 && nLie <= nPr && await p.locator('.ipv [data-ipvpr="p1"]').first().isChecked(), { nPr, nLie });
    await p.waitForTimeout(800);
    verifie('code : les illustrations lues pour chaque produit montré, une fois chacun', vus.illus.some(u => /produit=p1/.test(u))
      && new Set(vus.illus).size === vus.illus.length && vus.illus.length >= Math.min(nLie, 2), vus.illus);
    verifie('code : promotions (celle d’après les posts en gris), menus, gamme et campagne, illustrations, ce que cela donne en posts',
      /Promotions\s*2\+1/.test(bloc) && /Bûche \+ 2 cafés/.test(bloc) && /commence le .*après vos posts/.test(bloc) && /Menu Dessert/.test(bloc)
      && /Gamme en cours « Fêtes de fin d’année »/.test(bloc) && /Campagne du réseau « Saint-Nicolas »/.test(bloc) && await cadre.locator('.ipv-lie .ipv-il').count() === 4
      && /En posts : 2 variations, \d posts? en promotion ou en menu/.test(bloc), bloc);
    verifie('code : le gris dit la promotion d’après les posts', await cadre.locator('.ipv-lie dd .m', { hasText: 'après vos posts' }).count() === 1);
    verifie('code : sans choix, celle d’office (la médiathèque de la boutique) est celle des posts', await cadre.locator('.ipv-il.on').getAttribute('data-cle') === 'mtk:11'
      && /celle des posts/.test(await tout(cadre.locator('.ipv-il.on'))));
    await voir(p, '.ipv-src', 120); await photo(p, 'code-1-lie');
    await cadre.locator('.ipv-il[data-cle="mtk:12"]').click();
    verifie('code : un clic prend l’illustration (cadre et « celle des posts »)', await cadre.locator('.ipv-il.on').getAttribute('data-cle') === 'mtk:12' && await cadre.locator('.ipv-il.on').count() === 1);
    await voir(p, '.ipv-src', 120); await photo(p, 'code-2-choisie');
    await p.locator('[data-ipvcreer]').click();
    await p.waitForSelector('.ipv-posts .ia-post', { timeout: 15000 });
    const dem = vus.prets[vus.prets.length - 1] || {};
    verifie('code : « Créer les posts » envoie le choix du produit, et lui seul', JSON.stringify(dem.illus) === '{"p1":"mtk:12"}', dem);
    await p.locator('[data-ipvecran="produits"]').first().click();
    await p.waitForSelector('.ipv-lie .ipv-il', { timeout: 15000 });
    const avant = vus.apercu.length;
    await p.locator('.ipv-prl:has([data-ipvpr="p1"]) .ipv-il[data-cle="dessin"]').first().click();
    await p.waitForTimeout(600);
    const red = vus.apercu.slice(avant);
    verifie('code : changer d’illustration redessine les posts prêts de la bûche avec elle', red.length >= 2 && red.every(x => x.proposition.produit === 'p1' && x.proposition.illus === 'dessin'), red.map(x => x.proposition));
    verifie('code : aucune erreur de page', p.err.length === 0, p.err);
    await b.close();
    console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
    process.exit(KO.length ? 1 : 0);
  }
  if (MODE === 'apres') {
    await p.evaluate(h => { const l = document.querySelector('.ipv label.ipv-pr:has([data-ipvpr="p1"])'); if (l) { l.insertAdjacentHTML('afterend', h); } }, LIE);
    verifie('après : le bloc « Lié à » est posé sous la bûche', await p.locator('.ipv-lie').count() === 1);
  }
  await voir(p, '.ipv-src', 120); await photo(p, MODE + '-1-produit');
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
