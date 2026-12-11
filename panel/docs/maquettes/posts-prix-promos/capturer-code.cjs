/* Le CODE des posts prêts avec ou sans prix et avec les promotions du réseau (11/12/2026, Sam : « Coder avec tes
 * choix » ; maquette de ce dossier, « B L'étiquette ») : les gestes dans le vrai dashboard — la promotion sous un
 * produit, « Prix sur les visuels » et « Un post avec la promotion du réseau » à l'étape des produits, le compte des
 * posts, le post en promotion, l'interrupteur « Prix » d'un post, le menu « Promo ▾ », « Aucune promotion » qui rend le
 * modèle d'avant, L'étiquette, le tiroir et la programmation.
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc. Les
 * routes des posts sont jouées ICI, à la forme du relais (src/assistant_posts.php) et du Marketing (sfAbPrets,
 * sfAbRelire) : rien ne part au Marketing, chez TF Buddy ni chez Meta. Les promotions 901 et 903 sont écrites ici pour le
 * banc (pas des promotions réelles). Les visuels sont ceux du VRAI dessin du Marketing (socVaPost : cinq mises × quatre
 * fonds, avec prix, sans prix, avec la promotion), rendus par banc/rendre_code.php sur la photo de la bûche de Halle.
 * Le relais et le Marketing ont leurs tests (panel/bin/tests_assistant_posts.php, marketing/app/api/social/bin/tests.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   php panel/docs/maquettes/posts-prix-promos/banc/rendre_code.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/posts-prix-promos/capturer-code.cjs <banc> <rendus>
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], RENDUS = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
const GABARITS = path.join(__dirname, '../posts-gabarits/img');
if (!DOS || !RENDUS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <banc> <rendus>'); process.exit(2); }

const jour = i => new Date(Date.UTC(2026, 10, 19 + i)).toISOString().slice(0, 10);
const MODELES = [
  { id: 'fp-produit', nom: 'Produit du jour', type: 'produit', promo: { kind: 'aucune', min: 5, max: 30, offres: [] }, periode: false, produit: 'choix' },
  { id: 'fp-remise', nom: 'Promotion', type: 'promo', promo: { kind: 'remise', min: 5, max: 30, offres: [] }, periode: true, produit: 'choix' },
  { id: 'fp-offre', nom: 'Offre spéciale', type: 'promo', promo: { kind: 'offre', min: 5, max: 30, offres: ['2+1', '1+1 gratuit'] }, periode: true, produit: 'choix' },
];
const GAMME = { id: 'fp-gamme', nom: 'La gamme', type: 'produit', promo: { kind: 'aucune', min: 5, max: 30, offres: [] }, periode: false, produit: 'aucun', gamme: true };
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 1 },
  calendrier: { jours: Array.from({ length: 22 }, (_, i) => ({ jour: jour(i), ouvert: i > 1, raison: i > 1 ? null : 'trop proche', prevus: 0 })),
    places: { '2026-11-16': 2, '2026-11-23': 3, '2026-11-30': 3, '2026-12-07': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'modele' },
  modeles: MODELES.concat([GAMME]) };
const FONDS = [{ id: 'creme', nom: 'Crème', couleur: '#F5EFE4' }, { id: 'ruby', nom: 'Ruby', couleur: '#8D1D2C' }, { id: 'abricot', nom: 'Abricot', couleur: '#F2C9A0' }, { id: 'noir', nom: 'Noir', couleur: '#232220' }];
const MISES = [
  { id: 'vitrine', nom: 'Vitrine', detail: 'Centré, le produit au milieu, le prix en pastille.' },
  { id: 'plein', nom: 'Plein cadre', detail: 'Le produit en très grand, le titre en bas à gauche.' },
  { id: 'prix', nom: 'Le prix', detail: 'Le prix ou la remise en très grand.' },
  { id: 'deux-tons', nom: 'Deux tons', detail: 'Le fond en deux couleurs, le produit à cheval.' },
  { id: 'gamme', nom: 'La gamme', detail: 'Trois produits d’une même gamme.' },
  { id: 'etiquette', nom: 'L’étiquette', detail: 'Le produit en grand, le nom et le prix sur une étiquette de vitrine.' }];
// Deux promotions du réseau sur la bûche chocolat (agpPromo) : 901 vaut maintenant, 903 commence plus tard.
const P901 = { id: 901, type: 'bundle', nom: '2+1 sur les bûches', court: '2+1', libelle: '2 achetées, la 3e offerte', du: jour(0), au: jour(12), portee: 'Catégorie Bûches' };
const P903 = { id: 903, type: 'remise', nom: '−20 % fin d’année', court: '−20 %', libelle: '−20 % sur la bûche', du: jour(15), au: jour(20), portee: 'Produit' };
const PROD = { p1: { id: 'p1', nom: 'Bûche chocolat', nomNl: 'Chocoladestronk', prix: '19,90', photo: '/maquette-rendus/photo-p1.png', promotions: [P901, P903] },
  p2: { id: 'p2', nom: 'Bûche fruits des bois', nomNl: 'Bosvruchtenstronk', prix: '19,90', photo: '/maquette-rendus/photo-p2.png', promotions: [] },
  p3: { id: 'p3', nom: 'Saint Nicolas lait', nomNl: 'Sinterklaas melk', prix: '7,90', photo: '/maquette-rendus/photo-p3.png', promotions: [] } };
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: [PROD.p1, PROD.p2] },
  { id: 'c12', type: 'campagne', titre: 'Saint-Nicolas', du: '2026-11-28', au: '2026-12-06', detail: 'campagne du réseau', produits: [PROD.p3] }],
  lus: [{ nom: 'Gamme en cours', lu: true, detail: null }, { nom: 'Campagnes du réseau', lu: true, detail: null }, { nom: 'Promotions du réseau', lu: true, detail: null }],
  fonds: FONDS, mises: MISES, variationsMax: 3, pretsMax: 12 };
const SOURCE = { p1: 'gamme « Fêtes de fin d’année »', p2: 'gamme « Fêtes de fin d’année »', p3: 'campagne « Saint-Nicolas »' };
const MOIS_FR = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const frJ = j => { const d = new Date(j + 'T00:00:00Z'); return d.getUTCDate() + ' ' + MOIS_FR[d.getUTCMonth()]; };
const SANS = t => t.replace(/[ \t]*(?:[:,–-]|[ \t](?:à|pour|dès))?[ \t]*\d+,\d\d €/u, '');
const TEXTE = (m, p, n) => { const t = m === 'fp-remise' ? `${p.nom} : −${n.remise} % chez L’Atelier By Halle, du lundi 14 au dimanche 20 décembre.`
  : m === 'fp-offre' ? `${p.nom} : ${n.offre} chez L’Atelier By Halle${n.du ? ', du ' + frJ(n.du) + ' au ' + frJ(n.au) : ''}.${n.promotion ? ' ' + n.promotion.libelle + '. Offre du réseau, dans la limite des stocks.' : ''}`
  : `${p.nom} : ${p.prix} € chez L’Atelier By Halle. En vitrine, ouvert de 7 h à 18 h.`; return n.sansPrix ? SANS(t) : t; };
/** Une proposition relue, à la forme de sfAbPrete / sfAbRelire du Marketing puis d'agpVue du relais. */
function prete(c) {
  if (c.modele === 'fp-gamme') {
    const fond = FONDS.some(f => f.id === c.fond) ? c.fond : 'creme', ps = (c.produits || []).filter(x => PROD[x]).slice(0, 3);
    const q = { jour: c.jour || null, heure: c.heure || '11:00', modele: 'fp-gamme', modeleNom: 'La gamme', produit: null, produits: ps, remise: null, offre: null, prixPromo: null,
      du: null, au: null, fond, mise: 'gamme', titre: 'La sélection de Halle', canaux: { fb: true, ig: true }, erreurs: [], image: `/maquette-rendus/gamme-${fond}.jpg`, source: SOURCE[ps[0]],
      texte: `La sélection de Halle : ${ps.map(x => PROD[x].nom).join(', ')}. En vitrine, ouvert de 7 h à 18 h.` };
    q.cle = `fp-gamme|${ps.join('+')}|${fond}|gamme`; return q;
  }
  const n = Object.assign({}, c), fond = FONDS.some(f => f.id === n.fond) ? n.fond : 'creme', p = PROD[n.produit] || PROD.p1, erreurs = [];
  let m = MODELES.find(x => x.id === n.modele) || MODELES[0], promotion = null;
  if (n.promotion) {
    const x = p.promotions.find(y => y.id === +n.promotion), j = n.jour || jour(2);
    if (!x) { erreurs.push('Cette promotion du réseau ne vaut plus pour ce produit, ou ne se lit pas.'); }
    else if (x.du > j) { erreurs.push(`La promotion « ${x.nom} » ne commence que le ${x.du}.`); }
    else { promotion = x; if (m.promo.kind === 'remise' || m.promo.kind === 'prix') { m = MODELES[2]; } }
  }
  const sansPrix = n.sansPrix === true && m.promo.kind !== 'prix';
  let mise = MISES.some(x => x.id === n.mise && x.id !== 'gamme') ? n.mise : 'vitrine';
  const remise = m.promo.kind === 'remise' ? Math.min(30, Math.max(5, n.remise || 20)) : null;
  const offre = m.promo.kind === 'offre' ? (promotion ? promotion.court : m.promo.offres.includes(n.offre) ? n.offre : m.promo.offres[0]) : null;
  if (sansPrix && mise === 'prix' && remise == null && !offre && !promotion) { mise = 'vitrine'; }
  const q = { jour: n.jour || null, heure: n.heure || '11:00', modele: m.id, modeleNom: m.nom, produit: p.id, remise, offre, prixPromo: remise ? '—' : null,
    du: m.periode ? (promotion ? promotion.du : n.du || '2026-12-14') : null, au: m.periode ? (promotion ? promotion.au : n.au || '2026-12-20') : null, fond, mise, titre: m.nom,
    canaux: { fb: true, ig: true }, erreurs, sansPrix: sansPrix || undefined, promotion,
    image: erreurs.length ? null : `/maquette-rendus/${mise}-${fond}${promotion ? '-promo' : sansPrix ? '-sans' : ''}.jpg` };
  q.texte = TEXTE(m.id, p, q); q.cle = `${m.id}|${p.id}|${fond}|${mise}${promotion ? '|p' + promotion.id : ''}`; return q;
}

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { prets: [], apercu: [], programmer: [], questions: [] };
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const nom = path.basename(new URL(r.request().url()).pathname);
    const m = nom.match(/^photo-(p\d)\.png$/), f = m ? path.join(GABARITS, { p1: 'buche-choco', p2: 'buche-fdb', p3: 'stnicolas' }[m[1]] + '.png') : path.join(RENDUS, nom);
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: f.endsWith('.png') ? 'image/png' : 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/pub?*', r => r.fulfill({ status: 200, json: { ouvert: true, raison: null, conseil: 2,
    options: [{ n: 2, nom: 'Coup de pouce', montant: 15, jours: 3, rayon: 5, portee: 2400 }], budget: { montant: 500, depense: 88, epuise: false } } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/prets', r => {
    const c = r.request().postDataJSON(); vus.prets.push(c);
    // sfAbPrets : sans prix, « Le prix » est écartée ; les triplets (modèle, fond, mise) en diagonale, sans les clés
    // exclues ; puis, avec `promos`, un post par produit qui a une promotion (au modèle à promotion).
    const mises = (c.mises || MISES.map(m => m.id)).filter(m => m !== 'gamme' && !(c.sansPrix && m === 'prix')), out = [], F = FONDS.length; let reste = 0;
    c.produits.forEach((pid, i) => {
      const vues = new Set(); let n = 0;
      for (let k = 0; k < MODELES.length * F * mises.length; k++) {
        const q = prete({ modele: MODELES[k % MODELES.length].id, produit: pid, fond: FONDS[(i + k) % F].id, mise: mises[(i + k) % mises.length], sansPrix: c.sansPrix });
        if (vues.has(q.cle) || c.exclure.includes(q.cle)) { continue; } vues.add(q.cle);
        if (n < c.variations) { out.push(Object.assign(q, { source: SOURCE[pid] })); n++; } else { reste++; }
      }
      const x = c.promos && mises.length && PROD[pid].promotions.find(y => y.au >= jour(2) && y.du <= jour(21));
      // le fond et la mise qui suivent ceux des variations (sfAbPrets : ($i + $nv) % F)
      if (x) { const ja = x.du > jour(2) ? x.du : jour(2), q = prete({ modele: 'fp-offre', produit: pid, fond: FONDS[(i + c.variations) % F].id, mise: mises[(i + c.variations) % mises.length], promotion: x.id, jour: ja, sansPrix: c.sansPrix });
        if (!c.exclure.includes(q.cle)) { out.push(Object.assign(q, { jour: null, source: SOURCE[pid], jourApercu: ja })); } }
    });
    if (!c.mises || c.mises.includes('gamme')) {
      const s = PRODUITS.sources.find(x => x.produits.filter(q => c.produits.includes(q.id)).length >= 2);
      if (s) { const q = prete({ modele: 'fp-gamme', produits: s.produits.map(q => q.id).filter(id => c.produits.includes(id)), fond: 'noir' }); if (!c.exclure.includes(q.cle)) { out.push(q); } }
    }
    return r.fulfill({ status: 200, json: { prets: out, reste, jourApercu: jour(2), promotionsLues: true } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/apercu', r => { const c = r.request().postDataJSON(); vus.apercu.push(c); return r.fulfill({ status: 200, json: { proposition: prete(c.proposition) } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/programmer', r => {
    const c = r.request().postDataJSON(); vus.programmer.push(c);
    return r.fulfill({ status: 200, json: { resultats: c.propositions.map(p => ({ jour: p.jour, ok: true, deja: false, statut: 'Programmé', heure: p.heure, titre: 'Post', erreur: null, dark: false, pub: null })),
      programmes: c.propositions.length, semaines: [] } });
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
const photo = async (p, nom, souris) => { await images(p); await p.evaluate(() => document.fonts.ready); if (!souris) { await p.mouse.move(5, 880); } await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: 900 } }); console.log('✓', nom, p.err.length ? p.err : ''); };
const voir = (p, sel, dy) => p.evaluate(([s, d]) => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -(d || 70)); } }, [sel, dy]);
const texte = (p, sel) => p.locator(sel).first().textContent().then(t => t.replace(/[  ]/g, ' ').replace(/\s+/g, ' ')).catch(() => '');
const tout = l => l.textContent().then(t => t.replace(/[  ]/g, ' ').replace(/\s+/g, ' ')).catch(() => '');
const calme = p => p.waitForFunction(() => !document.querySelector('.ipv .refait, .ipv-tiroir img.refait'), null, { timeout: 15000 }).catch(() => {});
const carte = (p, debut) => p.locator('.ipv-posts .ia-post').filter({ has: p.locator(`[data-ipvretirer^="${debut}"]`) }).first();

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const p = await contexte(b);
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 });

  /* 1. L'étape des produits : la promotion sous le produit, L'étiquette, les deux interrupteurs, le compte. */
  verifie('la promotion du réseau sous la bûche chocolat (et « 1 autre »), rien sous les autres',
    /2\+1 du réseau, du 19 novembre au 1 décembre · et 1 autre/.test(await texte(p, 'label.ipv-pr:has([data-ipvpr="p1"]) .pr-promo')) && await p.locator('.pr-promo').count() === 1,
    await texte(p, 'label.ipv-pr:has([data-ipvpr="p1"]) .pr-promo'));
  verifie('L’étiquette parmi les six mises en page, son exemple dessiné, plus de L’arche',
    await p.locator('[data-ipvmp="etiquette"]').count() === 1 && await p.locator('[data-ipvmp="arche"]').count() === 0
    && await p.evaluate(() => { const i = document.querySelector('label.ipv-mp:has([data-ipvmp="etiquette"]) img'); return !!i && i.complete && i.naturalWidth > 0; }));
  verifie('« Prix sur les visuels » allumé, « Un post avec la promotion » allumé, et qui il concerne',
    await p.locator('[data-ipvprixtous]').getAttribute('aria-checked') === 'true' && await p.locator('[data-ipvpromos]').getAttribute('aria-checked') === 'true'
    && /1 post de plus : Bûche chocolat/.test(await texte(p, '.pp-ligne:has([data-ipvpromos])')), await texte(p, '.pp-ligne:has([data-ipvpromos])'));
  verifie('le compte : 6 posts, 1 post « La gamme » et 1 post en promotion : 8', /3 produits : 6 posts, 1 post « La gamme » et 1 post en promotion : 8 posts prêts/.test(await texte(p, '.ipv-var')), await texte(p, '.ipv-var'));
  await p.locator('[data-ipvprixtous]').click();
  verifie('sans prix pour le lot : « Le prix » est laissée de côté, c’est dit, le compte ne change pas',
    await p.locator('[data-ipvprixtous]').getAttribute('aria-checked') === 'false' && /laissé de côté sans prix/.test(await texte(p, 'label.ipv-mp:has([data-ipvmp="prix"])'))
    && /8 posts prêts/.test(await texte(p, '.ipv-var')), await texte(p, 'label.ipv-mp:has([data-ipvmp="prix"])'));
  await p.locator('[data-ipvprixtous]').click();
  await p.locator('[data-ipvpromos]').click();
  verifie('sans le post en promotion : 7', /: 7 posts prêts/.test(await texte(p, '.ipv-var')) && /éteint/.test(await texte(p, '.pp-ligne:has([data-ipvpromos])')), await texte(p, '.ipv-var'));
  await p.locator('[data-ipvpromos]').click();
  await voir(p, '.ipv-src', 120); await photo(p, 'code-1-etape-des-produits');
  await voir(p, '.ipv-mps', 40); await photo(p, 'code-2-mises-et-interrupteurs');

  /* 2. Les posts prêts : le post en promotion, « Sans promo » éteint sur un produit qui n'en a pas. */
  await p.locator('[data-ipvcreer]').click();
  await p.waitForSelector('.ipv-posts .ia-post', { timeout: 15000 });
  const d0 = p.vus.prets[0] || {};
  verifie('la demande : promos, pas de sansPrix, L’étiquette cochée', d0.promos === true && !('sansPrix' in d0) && (d0.mises || []).includes('etiquette'), d0);
  const cles = await p.evaluate(() => [...document.querySelectorAll('.ipv-posts [data-ipvretirer]')].map(e => e.dataset.ipvretirer));
  verifie('huit posts, dont un en promotion (clé |p901, modèle à promotion)', cles.length === 8 && cles.filter(c => /^fp-offre\|p1\|.*\|p901$/.test(c)).length === 1, cles);
  const promoC = carte(p, 'fp-offre|p1|');
  verifie('le post en promotion : « 2+1 ▾ » en bordeaux, la ligne de la promotion, le visuel à la promotion',
    /2\+1/.test(await texte(promoC, '[data-ipvpromomenu]')) && await promoC.locator('[data-ipvpromomenu].on').count() === 1
    && /Promotion du réseau « 2\+1 sur les bûches »/.test(await texte(promoC, '.pp-pro')) && /-promo\.jpg$/.test(await promoC.locator('img').first().getAttribute('src')));
  const sansP = p.locator('.ipv-posts .ia-post').filter({ has: p.locator('[data-ipvretirer*="|p3|"]') }).first();
  verifie('un produit sans promotion : « Sans promo », éteint', await sansP.locator('button.pp-promo[disabled]').count() === 1 && /Sans promo/.test(await texte(sansP, 'button.pp-promo')));
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-3-posts-prets');

  /* 3. L'interrupteur « Prix » d'un post : redessiné sans prix, « Le prix » éteint quand rien ne s'écrit en grand. */
  const c1 = carte(p, 'fp-produit|p1|');
  const cle1 = await c1.locator('[data-ipvretirer]').getAttribute('data-ipvretirer');
  await c1.locator('[data-ipvprix]').click(); await calme(p);
  const a1 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  const c1b = p.locator('.ipv-posts .ia-post').filter({ has: p.locator(`[data-ipvretirer="${cle1}"]`) }).first();
  verifie('« Prix » éteint : l’aperçu part avec sansPrix, ni texte ni visuel ; le post dit « sans prix », son texte n’a plus le prix',
    a1.proposition.sansPrix === true && !('texte' in a1.proposition) && !('image' in a1.proposition)
    && await c1b.locator('[data-ipvprix]').getAttribute('aria-checked') === 'false' && /Modèle « Produit du jour » · sans prix/.test(await tout(c1b)) && !/19,90/.test(await texte(c1b, '.t'))
    && /-sans\.jpg$/.test(await c1b.locator('img').first().getAttribute('src')), a1);
  verifie('… et « Le prix » est éteint sur ce post (rien à écrire en grand)', await c1b.locator('[data-ipvmise="prix"].eteint[disabled]').count() === 1);
  await c1b.locator('[data-ipvmise="etiquette"]').click(); await calme(p);
  const c1c = carte(p, 'fp-produit|p1|');
  verifie('L’étiquette d’un clic, toujours sans prix', /etiquette-.*-sans\.jpg$/.test(await c1c.locator('img').first().getAttribute('src')) && (p.vus.apercu[p.vus.apercu.length - 1].proposition.sansPrix === true));
  await voir(p, '.ipv-posts', 120); await photo(p, 'code-4-sans-prix-etiquette');

  /* 4. Le menu « Promo ▾ » d'un post à remise : choisir la promotion, puis « Aucune promotion ». */
  const c2 = carte(p, 'fp-remise|p1|');
  const cle2 = await c2.locator('[data-ipvretirer]').getAttribute('data-ipvretirer');
  await c2.locator('[data-ipvpromomenu]').click();
  await p.waitForSelector('.pp-menu', { timeout: 5000 });
  verifie('le menu : « Aucune promotion » choisie d’abord, puis les deux promotions (pas de jour : aucune grisée)',
    await p.locator('.pp-menu [data-ipvpromo]').count() === 3 && await p.locator('.pp-menu [data-ipvpromo="0"].on').count() === 1
    && await p.evaluate(() => document.activeElement && document.activeElement.closest('.pp-menu') !== null));
  await voir(p, '.pp-menu', 260); await photo(p, 'code-5-menu-promotion');
  await p.locator('.pp-menu [data-ipvpromo="901"]').click(); await calme(p);
  const a2 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  const c2b = carte(p, 'fp-offre|p1|' + cle2.split('|')[2] + '|' + cle2.split('|')[3] + '|p901');
  verifie('la promotion 901 choisie : seul son n° part ; le post passe au modèle à promotion', a2.proposition.promotion === 901 && a2.proposition.modele === 'fp-remise' && !('remise' in a2.proposition)
    && await c2b.count() === 1 && /Offre spéciale/.test(await tout(c2b)), a2);
  await c2b.locator('[data-ipvpromomenu]').click(); await p.waitForSelector('.pp-menu');
  await p.locator('.pp-menu [data-ipvpromo="0"]').click(); await calme(p);
  const a3 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  verifie('« Aucune promotion » : le modèle d’avant revient (Promotion, à remise)', !('promotion' in a3.proposition) && a3.proposition.modele === 'fp-remise'
    && await p.locator(`.ipv-posts [data-ipvretirer="${cle2}"]`).count() === 1, a3);
  await p.keyboard.press('Escape');

  /* 5. Le calendrier et le tiroir : le post en promotion posé ; la promotion qui commence après est éteinte. */
  await p.locator('[data-ipvecran="cal"]').click();
  await p.waitForSelector('.ipv-cal .ipv-j', { timeout: 15000 });
  await p.locator(`[data-ipvjour="${jour(5)}"]`).click();
  await p.waitForSelector('.ipv-choisir', { timeout: 5000 });
  const vp = p.locator('.ipv-choisir [data-ipvchoisir$="|p901"]');
  verifie('au calendrier, le post en promotion se dit par sa promotion', /2\+1/.test(await texte(vp, 'small')), await texte(vp, 'small'));
  await vp.click(); await p.waitForSelector('.ipv-tiroir', { timeout: 5000 }); await calme(p);
  const a4 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  verifie('posé, il est relu à ce jour-là avec sa promotion', a4.proposition.jour === jour(5) && a4.proposition.promotion === 901, a4);
  verifie('le tiroir : « Promotion du réseau », la 901 choisie, la 903 éteinte (elle commence après ce post)',
    await p.locator('.ipv-tiroir select[data-ipvpromosel]').inputValue() === '901' && await p.locator('.ipv-tiroir select[data-ipvpromosel] option[value="903"][disabled]').count() === 1);
  await photo(p, 'code-6-tiroir-promotion');
  await p.locator('.ipv-tiroir [data-ipvok]').click();
  await p.locator(`[data-ipvjour="${jour(7)}"]`).click();
  await p.locator(`.ipv-choisir [data-ipvchoisir^="fp-produit|p1|"]`).first().click(); await p.waitForSelector('.ipv-tiroir'); await calme(p);
  verifie('le post sans prix, posé : relu sans prix', (p.vus.apercu[p.vus.apercu.length - 1].proposition || {}).sansPrix === true);
  await p.locator('.ipv-tiroir [data-ipvok]').click();

  /* 6. Programmer : la promotion par son n°, « sans prix » s'il est vrai, rien d'autre. */
  await p.locator('[data-ipvprog]').click();
  await p.waitForSelector('.ipv-cal .ipv-j .ok', { timeout: 15000 });
  const pr = p.vus.programmer[0] || { propositions: [] };
  const ch = ['jour', 'heure', 'modele', 'produit', 'produits', 'remise', 'offre', 'du', 'au', 'fond', 'mise', 'fb', 'ig', 'type', 'pub', 'sansPrix', 'promotion'];
  const qp = pr.propositions.find(q => q.promotion) || {}, qs = pr.propositions.find(q => q.sansPrix) || {};
  verifie('un clic programme les deux : la promotion par son n° seul, « sans prix » sur l’autre ; aucun autre champ', pr.propositions.length === 2
    && pr.propositions.every(q => Object.keys(q).every(k => ch.includes(k))) && qp.promotion === 901 && qp.jour === jour(5) && qs.sansPrix === true && !('sansPrix' in qp), pr);
  verifie('aucune question n’est partie au modèle', p.vus.questions.length === 0);
  await voir(p, '.ipv-cal'); await photo(p, 'code-7-programmes');
  verifie('aucune erreur dans la page', p.err.length === 0, p.err);
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
