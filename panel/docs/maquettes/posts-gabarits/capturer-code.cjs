/* Le CODE des six mises en page (10/12/2026, Sam : « Coder les six ») : les gestes dans le vrai dashboard — les mises en
 * page cochées à l'étape des produits, le compte des posts (dont « La gamme »), une mise en page d'un clic sur un post
 * prêt, le post « La gamme » (deux ou trois produits d'une même gamme), le calendrier et le tiroir.
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc. Les
 * routes des posts sont jouées ICI, à la forme du relais (src/assistant_posts.php) : rien ne part au Marketing ni chez
 * Meta. Les visuels sont ceux du VRAI dessin du Marketing (socVaPost, six mises × quatre fonds), rendus par
 * banc/rendre_code.php sur les photos de Halle — pas des posts réels. Le relais et le Marketing ont leurs tests
 * (panel/bin/tests_assistant_posts.php, marketing/app/api/social/bin/tests.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   php panel/docs/maquettes/posts-gabarits/banc/rendre_code.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/posts-gabarits/capturer-code.cjs <banc> <rendus>
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], RENDUS = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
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
  { id: 'arche', nom: 'L’arche', detail: 'Le produit dans une vitrine en arche.' }];
const PROD = { p1: { id: 'p1', nom: 'Bûche chocolat', nomNl: 'Chocoladestronk', prix: '19,90', photo: '/maquette-rendus/photo-p1.png' },
  p2: { id: 'p2', nom: 'Bûche fruits des bois', nomNl: 'Bosvruchtenstronk', prix: '19,90', photo: '/maquette-rendus/photo-p2.png' },
  p3: { id: 'p3', nom: 'Saint Nicolas lait', nomNl: 'Sinterklaas melk', prix: '7,90', photo: '/maquette-rendus/photo-p3.png' } };
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: [PROD.p1, PROD.p2] },
  { id: 'c12', type: 'campagne', titre: 'Saint-Nicolas', du: '2026-11-28', au: '2026-12-06', detail: 'campagne du réseau', produits: [PROD.p3] }],
  lus: [{ nom: 'Gamme en cours', lu: true, detail: null }, { nom: 'Campagnes du réseau', lu: true, detail: null }], fonds: FONDS, mises: MISES, variationsMax: 3, pretsMax: 12 };
const SOURCE = { p1: 'gamme « Fêtes de fin d’année »', p2: 'gamme « Fêtes de fin d’année »', p3: 'campagne « Saint-Nicolas »' };
const TEXTE = (m, p, n) => m === 'fp-gamme' ? `La sélection de Halle : ${n.produits.map(x => PROD[x].nom).join(', ')}. En vitrine, ouvert de 7 h à 18 h.`
  : m === 'fp-remise' ? `${p.nom} : −${n.remise} % chez L’Atelier By Halle, du lundi 14 au dimanche 20 décembre.`
  : m === 'fp-offre' ? `${p.nom} : ${n.offre} chez L’Atelier By Halle, du lundi 14 au dimanche 20 décembre.`
  : `${p.nom} : ${p.prix} € chez L’Atelier By Halle. En vitrine, ouvert de 7 h à 18 h.`;
/** Une proposition normalisée, à la forme de sfAbPrete du Marketing (le visuel : le rendu du vrai dessin pour cette mise et ce fond). */
function prete(n) {
  const fond = FONDS.some(f => f.id === n.fond) ? n.fond : 'creme';
  if (n.modele === 'fp-gamme') {
    const ps = (n.produits || []).filter(x => PROD[x]).slice(0, 3);
    const q = { jour: n.jour || null, heure: n.heure || '11:00', modele: 'fp-gamme', modeleNom: 'La gamme', produit: null, produits: ps, remise: null, offre: null, prixPromo: null,
      du: null, au: null, fond, mise: 'gamme', titre: 'La sélection de Halle', canaux: { fb: true, ig: true }, erreurs: [], image: `/maquette-rendus/gamme-${fond}.jpg`, source: SOURCE[ps[0]] };
    q.texte = TEXTE('fp-gamme', null, q); q.cle = `fp-gamme|${ps.join('+')}|${fond}|gamme`; return q;
  }
  const m = MODELES.find(x => x.id === n.modele) || MODELES[0], p = PROD[n.produit] || PROD.p1;
  const mise = MISES.some(x => x.id === n.mise && x.id !== 'gamme') ? n.mise : 'vitrine';
  const remise = m.promo.kind === 'remise' ? Math.min(30, Math.max(5, n.remise || 20)) : null, offre = m.promo.kind === 'offre' ? (m.promo.offres.includes(n.offre) ? n.offre : m.promo.offres[0]) : null;
  const q = { jour: n.jour || null, heure: n.heure || '11:00', modele: m.id, modeleNom: m.nom, produit: p.id, remise, offre, prixPromo: remise ? '—' : null,
    du: m.periode ? (n.du || '2026-12-14') : null, au: m.periode ? (n.au || '2026-12-20') : null, fond, mise, titre: m.nom, canaux: { fb: true, ig: true }, erreurs: [],
    image: `/maquette-rendus/${mise}-${fond}.jpg` };
  q.texte = TEXTE(m.id, p, q); q.cle = `${m.id}|${p.id}|${fond}|${mise}`; return q;
}

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { prets: [], apercu: [], programmer: [], questions: [] };
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const nom = path.basename(new URL(r.request().url()).pathname);
    const m = nom.match(/^photo-(p\d)\.png$/), f = m ? path.join(__dirname, 'img', { p1: 'buche-choco', p2: 'buche-fdb', p3: 'stnicolas' }[m[1]] + '.png') : path.join(RENDUS, nom);
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: f.endsWith('.png') ? 'image/png' : 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/pub?*', r => r.fulfill({ status: 200, json: { ouvert: true, raison: null, conseil: 2,
    options: [{ n: 2, nom: 'Coup de pouce', montant: 15, jours: 3, rayon: 5, portee: 2400 }], budget: { montant: 500, depense: 88, epuise: false } } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/prets', r => {
    const c = r.request().postDataJSON(); vus.prets.push(c);
    // sfAbPrets : les triplets (modèle, fond, mise) en diagonale, sans les clés exclues ; puis un post « La gamme »
    const mises = (c.mises || MISES.map(m => m.id)).filter(m => m !== 'gamme'), out = []; let reste = 0;
    if (mises.length) {
      c.produits.forEach((pid, i) => {
        const vues = new Set(); let n = 0;
        for (let k = 0; k < MODELES.length * FONDS.length * mises.length; k++) {
          const q = prete({ modele: MODELES[k % MODELES.length].id, produit: pid, fond: FONDS[(i + k) % FONDS.length].id, mise: mises[(i + k) % mises.length] });
          if (vues.has(q.cle) || c.exclure.includes(q.cle)) { continue; } vues.add(q.cle);
          if (n < c.variations) { out.push(Object.assign(q, { source: SOURCE[pid] })); n++; } else { reste++; }
        }
      });
    }
    if (!c.mises || c.mises.includes('gamme')) {
      const s = PRODUITS.sources.find(x => x.produits.filter(p => c.produits.includes(p.id)).length >= 2);
      if (s) { const q = prete({ modele: 'fp-gamme', produits: s.produits.map(p => p.id).filter(id => c.produits.includes(id)), fond: 'noir' }); if (!c.exclure.includes(q.cle)) { out.push(q); } }
    }
    return r.fulfill({ status: 200, json: { prets: out, reste, jourApercu: jour(2) } });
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
const photo = async (p, nom) => { await images(p); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: 900 } }); console.log('✓', nom, p.err.length ? p.err : ''); };
const voir = (p, sel) => p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -70); } }, sel);
const texte = (p, sel) => p.locator(sel).first().textContent().then(t => t.replace(/[  ]/g, ' ').replace(/\s+/g, ' ')).catch(() => '');
const calme = p => p.waitForFunction(() => !document.querySelector('.ipv .refait, .ipv-tiroir img.refait'), null, { timeout: 15000 }).catch(() => {});

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const p = await contexte(b);
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 });

  /* 1. L'étape des produits : les six mises en page, cochées ; le compte dit le post « La gamme ». */
  verifie('les six mises en page, chacune son aperçu, toutes cochées', await p.locator('.ipv-mp').count() === 6 && await p.locator('.ipv-mp input:checked').count() === 6
    && await p.evaluate(() => [...document.querySelectorAll('.ipv-mp img')].every(i => i.complete && i.naturalWidth > 0)));
  verifie('trois produits, deux variations, et « La gamme » (deux produits de la gamme cochés) : 7 posts', /3 produits : 6 posts, et 1 post « La gamme » : 7 posts prêts/.test(await texte(p, '.ipv-var')), await texte(p, '.ipv-var'));
  await p.locator('[data-ipvpr="p2"]').uncheck();
  verifie('un seul produit de la gamme coché : plus de post « La gamme »', /2 produits : 4 posts prêts/.test(await texte(p, '.ipv-var')) && !/La gamme/.test(await texte(p, '.ipv-var')), await texte(p, '.ipv-var'));
  await p.locator('[data-ipvpr="p2"]').check();
  for (const m of ['vitrine', 'plein', 'deux-tons', 'arche']) { await p.locator(`[data-ipvmp="${m}"]`).uncheck(); }
  verifie('« Le prix » et « La gamme » seuls : le compte suit', /3 produits : 6 posts, et 1 post « La gamme » : 7 posts prêts/.test(await texte(p, '.ipv-var')), await texte(p, '.ipv-var'));
  await p.locator('[data-ipvmp="prix"]').uncheck(); await p.locator('[data-ipvmp="gamme"]').uncheck();
  verifie('aucune mise en page : « Créer les posts » éteint, et c’est dit', await p.locator('[data-ipvcreer]').isDisabled() && /aucune mise en page ne convient/.test(await texte(p, '.ipv-var')), await texte(p, '.ipv-var'));
  for (const m of ['vitrine', 'plein', 'prix', 'deux-tons', 'gamme', 'arche']) { await p.locator(`[data-ipvmp="${m}"]`).check(); }
  await voir(p, '.ipv-mps'); await photo(p, 'code-1-mises-en-page');

  /* 2. Les posts prêts : la mise en page varie ; un clic en change une ; le post « La gamme ». */
  await p.locator('[data-ipvcreer]').click();
  await p.waitForSelector('.ipv-posts .ia-post', { timeout: 15000 });
  const d0 = p.vus.prets[0] || {};
  verifie('la demande porte les mises en page cochées', JSON.stringify(d0.mises) === JSON.stringify(['vitrine', 'plein', 'prix', 'deux-tons', 'gamme', 'arche']), d0);
  const mises = await p.evaluate(() => [...document.querySelectorAll('.ipv-posts [data-ipvretirer]')].map(e => e.dataset.ipvretirer.split('|')[3]));
  verifie('sept posts prêts, de plusieurs mises en page, dont un « La gamme »', mises.length === 7 && new Set(mises).size >= 3 && mises.filter(m => m === 'gamme').length === 1, mises);
  const gamme = p.locator('.ipv-posts .ia-post').filter({ has: p.locator('[data-ipvretirer^="fp-gamme|"]') });
  verifie('le post « La gamme » : ses produits sous la source, pas de choix de mise en page', /Bûche chocolat, Bûche fruits des bois/.test(await texte(gamme, '.i')) && await gamme.locator('[data-ipvmise]').count() === 0, await texte(gamme, '.i'));
  const premier = p.locator('.ipv-posts .ia-post').first();
  verifie('les autres : cinq schémas de mise en page, le choisi en liseré', await premier.locator('[data-ipvmise]').count() === 5 && await premier.locator('[data-ipvmise].on').count() === 1);
  const cle0 = await premier.locator('[data-ipvretirer]').getAttribute('data-ipvretirer');
  const autre = ['arche', 'plein', 'prix'].find(m => !cle0.endsWith('|' + m));
  await premier.locator(`[data-ipvmise="${autre}"]`).click(); await calme(p);
  const ap = p.vus.apercu[0] || { proposition: {} };
  verifie(`un clic sur « ${autre} » redessine ce post seul, à cette mise en page ; ni texte ni visuel envoyé`, ap.proposition.mise === autre && !('texte' in ap.proposition) && !('image' in ap.proposition)
    && new RegExp(autre + '-').test(await p.locator('.ipv-posts .ia-post img').first().getAttribute('src')), ap);
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-2-posts-prets');
  await voir(p, '.ipv-posts .ia-post:last-child'); await photo(p, 'code-3-la-gamme');

  /* 3. Le calendrier et le tiroir du post « La gamme ». */
  await p.locator('[data-ipvecran="cal"]').click();
  await p.waitForSelector('.ipv-cal .ipv-j', { timeout: 15000 });
  await p.locator('[data-ipvjour="2026-11-24"]').click();
  await p.waitForSelector('.ipv-choisir', { timeout: 5000 });
  const vg = p.locator('.ipv-choisir [data-ipvchoisir^="fp-gamme|"]');
  verifie('au calendrier, le post « La gamme » se dit par ses produits', /La gamme · Bûche chocolat, Bûche fruits des bois/.test(await texte(vg, 'small')), await texte(vg, 'small'));
  await vg.click(); await p.waitForSelector('.ipv-tiroir', { timeout: 5000 }); await calme(p);
  const ap2 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  verifie('posé, « La gamme » est relue à ce jour-là avec ses produits', ap2.proposition.jour === '2026-11-24' && JSON.stringify(ap2.proposition.produits) === '["p1","p2"]' && ap2.proposition.modele === 'fp-gamme', ap2);
  verifie('le tiroir : ni choix du modèle ni promotion, les produits écrits, pas de mise en page à choisir',
    await p.locator('.ipv-tiroir [data-ipvchamp="modele"]').count() === 0 && await p.locator('.ipv-tiroir [data-ipvchamp="remise"]').count() === 0
    && /Bûche chocolat, Bûche fruits des bois/.test(await texte(p, '.ipv-tiroir')) && await p.locator('.ipv-tiroir [data-ipvmise]').count() === 0);
  await photo(p, 'code-4-tiroir-gamme');
  await p.locator('.ipv-tiroir [data-ipvok]').click();
  await p.locator('[data-ipvjour="2026-11-26"]').click(); await p.locator('.ipv-choisir [data-ipvchoisir]').first().click(); await p.waitForSelector('.ipv-tiroir'); await calme(p);
  verifie('le tiroir d’un autre post : la mise en page se change dans « Visuel »', await p.locator('.ipv-tiroir [data-ipvmise]').count() === 5);
  await p.locator('.ipv-tiroir [data-ipvmise="deux-tons"]').click(); await calme(p);
  verifie('… et le visuel suit', /deux-tons-/.test(await p.locator('.ipv-tiroir .apercu img').getAttribute('src')));
  await photo(p, 'code-5-tiroir-mise');
  await p.locator('.ipv-tiroir [data-ipvok]').click();

  /* 4. Programmer : la mise et les produits partent, rien d'autre. */
  await p.locator('[data-ipvprog]').click();
  await p.waitForSelector('.ipv-cal .ipv-j .ok', { timeout: 15000 });
  const pr = p.vus.programmer[0] || { propositions: [] };
  const ch = ['jour', 'heure', 'modele', 'produit', 'produits', 'remise', 'offre', 'du', 'au', 'fond', 'mise', 'fb', 'ig', 'type', 'pub'];
  const g = pr.propositions.find(q => q.modele === 'fp-gamme') || {}, a = pr.propositions.find(q => q.modele !== 'fp-gamme') || {};
  verifie('un clic programme les deux : « La gamme » avec ses produits, l’autre avec sa mise en page ; aucun autre champ', pr.propositions.length === 2
    && pr.propositions.every(q => Object.keys(q).every(k => ch.includes(k))) && JSON.stringify(g.produits) === '["p1","p2"]' && a.mise === 'deux-tons', pr);
  verifie('aucune question n’est partie au modèle', p.vus.questions.length === 0);
  await voir(p, '.ipv-cal'); await photo(p, 'code-6-programmes');
  verifie('aucune erreur dans la page', p.err.length === 0, p.err);
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
