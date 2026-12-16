/* pub-euros-meta (12/12/2026, Sam : « Oui code la maquette ») : le tiroir du dark post avec la grille de Troop — un
 * montant par jour × une durée, en euros payés à Meta, et le budget pub du mois. Copie des gestes de posts-variations,
 * la route de la pub jouée à la nouvelle forme ; seules les photos du dark post sont prises.
 *
 * Le CODE de la maquette posts-variations (10/12/2026, Sam : « Code A as drawn ») : les quatre écrans des posts prêts du
 * community manager dans le vrai dashboard — les produits de la gamme en cours et des campagnes, les posts prêts et leur
 * fond, « Plus de variations », le calendrier (un clic sur un jour, choisir le post), le tiroir (post ou dark post en
 * dernier), « Programmer ».
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc. Les
 * routes des posts sont jouées ICI, à la forme du relais (src/assistant_posts.php) : rien ne part au Marketing ni chez
 * Meta. Les visuels sont ceux du VRAI dessin du Marketing (socVaPost, quatre fonds), rendus par banc/rendre_code.php sur
 * des illustrations du catalogue — pas des posts réels. Le relais et le Marketing ont leurs tests
 * (panel/bin/tests_assistant_posts.php, marketing/app/api/social/bin/tests.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   php panel/docs/maquettes/posts-variations/banc/rendre_code.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/posts-variations/capturer-code.cjs <banc> <rendus>
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, PHOTOS = ['code-5-dark', 'code-6-dark-petit'], DOS = process.argv[2], RENDUS = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !RENDUS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <banc> <rendus>'); process.exit(2); }

const jour = i => new Date(Date.UTC(2026, 10, 19 + i)).toISOString().slice(0, 10);
const MODELES = [
  { id: 'fp-produit', nom: 'Produit du jour', type: 'produit', promo: { kind: 'aucune', min: 5, max: 30, offres: [] }, periode: false, produit: 'choix' },
  { id: 'fp-remise', nom: 'Promotion', type: 'promo', promo: { kind: 'remise', min: 5, max: 30, offres: [] }, periode: true, produit: 'choix' },
  { id: 'fp-offre', nom: 'Offre spéciale', type: 'promo', promo: { kind: 'offre', min: 5, max: 30, offres: ['1+1 gratuit', '1 acheté = 1 offert'] }, periode: true, produit: 'choix' },
];
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 1 },
  calendrier: { jours: Array.from({ length: 22 }, (_, i) => ({ jour: jour(i), ouvert: i > 1, raison: i > 1 ? null : 'trop proche', prevus: jour(i) === '2026-11-25' ? 1 : 0 })),
    places: { '2026-11-16': 2, '2026-11-23': 3, '2026-11-30': 3, '2026-12-07': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'modele' },
  modeles: MODELES };
const FONDS = [{ id: 'creme', nom: 'Crème', couleur: '#F5EFE4' }, { id: 'ruby', nom: 'Ruby', couleur: '#8D1D2C' }, { id: 'abricot', nom: 'Abricot', couleur: '#F2C9A0' }, { id: 'noir', nom: 'Noir', couleur: '#232220' }];
const MISES = [{ id: 'vitrine', nom: 'Vitrine', detail: 'Centré, le produit au milieu, le prix en pastille.' }, { id: 'plein', nom: 'Plein cadre', detail: 'Le produit en très grand.' }];
const PROD = { p1: { id: 'p1', nom: 'Bûche framboise', nomNl: 'Frambozenstronk', prix: '21,50', photo: '/maquette-rendus/photo-p1.png' },
  p2: { id: 'p2', nom: 'Cougnou', nomNl: 'Cougnou', prix: '6,50', photo: '/maquette-rendus/photo-p2.png' },
  p3: { id: 'p3', nom: 'Tarte aux pommes', nomNl: 'Appeltaart', prix: '18,00', photo: '/maquette-rendus/photo-p3.png' } };
const PRODUITS = { sources: [
  { id: 'g7', type: 'gamme', titre: 'Fêtes de fin d’année', du: '2026-11-15', au: '2026-12-31', detail: null, produits: [PROD.p1, PROD.p2] },
  { id: 'c12', type: 'campagne', titre: 'Saint-Nicolas', du: '2026-11-28', au: '2026-12-06', detail: 'campagne du réseau', produits: [PROD.p3] }],
  lus: [{ nom: 'Gamme en cours', lu: true, detail: null }, { nom: 'Campagnes du réseau', lu: true, detail: null }], fonds: FONDS, mises: MISES, variationsMax: 3, pretsMax: 12 };
const SOURCE = { p1: 'gamme « Fêtes de fin d’année »', p2: 'gamme « Fêtes de fin d’année »', p3: 'campagne « Saint-Nicolas »' };
const TEXTE = (m, p, n) => m === 'fp-remise' ? `${p.nom} : −${n.remise} % chez L’Atelier By Halle, du lundi 14 au dimanche 20 décembre.`
  : m === 'fp-offre' ? `${p.nom} : ${n.offre} chez L’Atelier By Halle, du lundi 14 au dimanche 20 décembre.`
  : `${p.nom} : ${p.prix} € chez L’Atelier By Halle. En vitrine, ouvert de 7 h à 18 h.`;
/** Une proposition normalisée, à la forme de sfAbPrete du Marketing (le visuel : le rendu du vrai dessin pour ce trio). */
function prete(n) {
  const m = MODELES.find(x => x.id === n.modele) || MODELES[0], p = PROD[n.produit] || PROD.p1, fond = FONDS.some(f => f.id === n.fond) ? n.fond : 'creme';
  const remise = m.promo.kind === 'remise' ? Math.min(30, Math.max(5, n.remise || 20)) : null, offre = m.promo.kind === 'offre' ? (m.promo.offres.includes(n.offre) ? n.offre : m.promo.offres[0]) : null;
  const q = { jour: n.jour || null, heure: n.heure || '11:00', modele: m.id, modeleNom: m.nom, produit: p.id, remise, offre, prixPromo: remise ? '—' : null,
    du: m.periode ? (n.du || '2026-12-14') : null, au: m.periode ? (n.au || '2026-12-20') : null, fond, titre: m.nom, canaux: { fb: true, ig: true }, erreurs: [],
    image: `/maquette-rendus/${m.id}-${p.id}-${fond}.jpg` };
  q.texte = TEXTE(m.id, p, q); q.cle = `${m.id}|${p.id}|${fond}`; return q;
}

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { prets: [], apercu: [], programmer: [], questions: [] };
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const f = path.join(RENDUS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: f.endsWith('.png') ? 'image/png' : 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  // la forme de sfAbPub depuis le 12/12/2026 : 1 € à 5 € par jour × 3, 5, 7 jours, dans ce qui reste du mois (30 €)
  const RESTE = 30, opts = [{ n: 1, nom: 'Sans pub', montant: 0, jours: 0, rayon: 0, parJour: 0, portee: null }];
  [1, 2, 3, 4, 5].forEach(m => [3, 5, 7].forEach(j => { if (m * j <= RESTE) { opts.push({ n: m * 10000 + j, nom: `${m} € × ${j} jours`, montant: m * j, jours: j, rayon: 8, parJour: m, portee: 700 * m * j }); } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/pub?*', r => r.fulfill({ status: 200, json: { ouvert: true, raison: null, conseil: 30005, options: opts,
    budget: { montant: 500, depense: 88, epuise: false },
    grille: { montants: [1, 2, 3, 4, 5], durees: [3, 5, 7], joursMax: 7, jourMax: 5, rayon: 8, conseil: { parJour: 3, jours: 5 },
      mois: { mois: '2026-11', plafond: 200, engage: 170, reste: RESTE, posts: 6 } } } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/prets', r => {
    const c = r.request().postDataJSON(); vus.prets.push(c);
    // sfAbPrets : les modèles × les fonds en diagonale, puis les paires manquantes, sans les clés exclues
    const out = []; let reste = 0;
    c.produits.forEach((pid, i) => {
      const paires = []; for (let k = 0; k < MODELES.length * FONDS.length; k++) { paires.push([k % MODELES.length, (i + k) % FONDS.length]); }
      const vues = new Set(); let n = 0;
      paires.forEach(([t, f]) => { const q = prete({ modele: MODELES[t].id, produit: pid, fond: FONDS[f].id }); if (vues.has(q.cle) || c.exclure.includes(q.cle)) { return; } vues.add(q.cle);
        if (n < c.variations) { out.push(Object.assign(q, { source: SOURCE[pid] })); n++; } else { reste++; } });
    });
    return r.fulfill({ status: 200, json: { prets: out, reste, jourApercu: jour(2) } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/apercu', r => { const c = r.request().postDataJSON(); vus.apercu.push(c); return r.fulfill({ status: 200, json: { proposition: prete(c.proposition) } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/programmer', r => {
    const c = r.request().postDataJSON(); vus.programmer.push(c);
    return r.fulfill({ status: 200, json: { resultats: c.propositions.map(p => ({ jour: p.jour, ok: true, deja: false, statut: p.type === 'dark' ? 'Dark post' : 'Programmé', heure: p.heure, titre: 'Post', erreur: null, dark: p.type === 'dark', pub: p.pub || null })),
      programmes: c.propositions.length, semaines: [] } });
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
const images = p => p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img, .ipv-tiroir img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
const photo = async (p, nom) => { if (!PHOTOS.includes(nom)) { return; } await images(p); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: 900 } }); console.log('✓', nom, p.err.length ? p.err : ''); };
const voir = (p, sel) => p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -70); } }, sel);
const texte = (p, sel) => p.locator(sel).first().textContent().then(t => t.replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ')).catch(() => '');
const calme = p => p.waitForFunction(() => !document.querySelector('.ipv .refait, .ipv-tiroir img.refait'), null, { timeout: 15000 }).catch(() => {});

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const p = await contexte(b);
  const bouton = p.locator('#db-ia-page [data-agaller="fn:posts"]').first();
  await bouton.click();
  await p.waitForSelector('.ipv .ipv-pr', { timeout: 15000 });

  /* 1. Les produits : la gamme en cours et la campagne, rien d'autre. */
  verifie('deux sources, dites : la gamme en cours et la campagne du réseau', /Gamme en cours · Fêtes de fin d’année/.test(await texte(p, '.ipv-src h4')) && /Campagne du réseau · Saint-Nicolas/.test(await texte(p, '.ipv-src:nth-of-type(2) h4')), await texte(p, '.ipv'));
  verifie('les trois produits cochés d’abord, deux variations : 6 posts', await p.locator('.ipv-pr input:checked').count() === 3 && /3 produits : 6 posts prêts/.test(await texte(p, '.ipv-var')), await texte(p, '.ipv-var'));
  await p.locator('[data-ipvpr="p2"]').uncheck();
  verifie('décocher un produit refait le compte', /2 produits : 4 posts prêts/.test(await texte(p, '.ipv-var')), await texte(p, '.ipv-var'));
  await p.locator('[data-ipvpr="p2"]').check();
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-1-produits');

  /* 2. Les posts prêts, leur fond, plus de variations. */
  await p.locator('[data-ipvcreer]').click();
  await p.waitForSelector('.ipv-posts .ia-post', { timeout: 15000 });
  const d0 = p.vus.prets[0] || {};
  verifie('six posts prêts, chacun son modèle, son fond, sa source', await p.locator('.ipv-posts .ia-post').count() === 6 && /Modèle « Produit du jour » · Facebook et Instagram/.test(await texte(p, '.ipv-posts .ia-post div > span.m')) && /Gamme « Fêtes/.test(await texte(p, '.ipv-posts .ia-post .i')), await texte(p, '.ipv-posts .ia-post'));
  const avantFond = await p.locator('.ipv-posts .ia-post img').first().getAttribute('src');
  await p.locator('.ipv-posts .ia-post').first().locator('[data-ipvfond="ruby"]').click();
  await calme(p);
  const ap = p.vus.apercu[0] || { proposition: {} };
  verifie('un clic sur Ruby redessine ce post seul : fond ruby, ni texte ni visuel envoyé', ap.proposition.fond === 'ruby' && !('texte' in ap.proposition) && !('image' in ap.proposition) && !('cle' in ap.proposition)
    && /ruby/.test(await p.locator('.ipv-posts .ia-post img').first().getAttribute('src')) && avantFond !== await p.locator('.ipv-posts .ia-post img').first().getAttribute('src'), ap);
  await voir(p, '#db-ia-page .tq-o'); await photo(p, 'code-2-prets');
  await p.locator('[data-ipvplus]').click();
  await p.waitForFunction(() => document.querySelectorAll('.ipv-posts .ia-post').length > 6, null, { timeout: 15000 });
  const d1 = p.vus.prets[1] || { exclure: [] };
  verifie('« Plus de variations » exclut ce qui est montré et ajoute d’autres posts', d1.exclure.length === 6 && await p.locator('.ipv-posts .ia-post').count() === 12, { exclure: d1.exclure.length, n: await p.locator('.ipv-posts .ia-post').count() });
  const cles = await p.evaluate(() => [...document.querySelectorAll('.ipv-posts [data-ipvretirer]')].map(e => e.dataset.ipvretirer));
  verifie('aucun post deux fois', new Set(cles).size === cles.length, cles);
  await p.locator('.ipv-posts [data-ipvretirer]').last().click();
  verifie('« Retirer » ôte un post prêt', await p.locator('.ipv-posts .ia-post').count() === 11);

  /* 3. Le calendrier : un clic sur un jour, choisir le post. */
  await p.locator('[data-ipvecran="cal"]').click();
  await p.waitForSelector('.ipv-cal .ipv-j', { timeout: 15000 });
  verifie('le calendrier : aujourd’hui et demain fermés avec leur raison, le 25 dit « déjà prévu »', await p.locator('.ipv-j.ferme').count() === 2 && /trop proche/.test(await texte(p, '.ipv-j.ferme')) && /déjà prévu/.test(await texte(p, '[data-ipvjour="2026-11-25"]')));
  await p.locator('[data-ipvjour="2026-11-24"]').click();
  await p.waitForSelector('.ipv-choisir', { timeout: 5000 });
  verifie('le jour cliqué demande quel post, parmi les posts prêts', /Mardi 24 novembre : quel post \?/.test(await texte(p, '.ipv-choisir b')) && await p.locator('.ipv-choisir [data-ipvchoisir]').count() === 11, await texte(p, '.ipv-choisir b'));
  await voir(p, '.ipv-cal'); await photo(p, 'code-3-choisir');

  /* 4. Le tiroir, post ou dark post juste avant « Mettre au … ». */
  await p.locator('.ipv-choisir [data-ipvchoisir]').first().click();
  await p.waitForSelector('.ipv-tiroir', { timeout: 5000 }); await calme(p);
  const ap2 = p.vus.apercu[p.vus.apercu.length - 1] || { proposition: {} };
  verifie('posé, le post est relu à ce jour-là', ap2.proposition.jour === '2026-11-24', ap2);
  const secs = await p.locator('.ipv-tiroir .sec h4').allInnerTexts();
  verifie('le tiroir : modèle, produit, texte, visuel, quand et où, puis post ou dark post en dernier', /post ou dark post/i.test(secs[secs.length - 1]) && secs.some(s => /mod[eè]le/i.test(s)) && secs.some(s => /quand/i.test(s)), secs);
  await photo(p, 'code-4-tiroir');
  await p.locator('.ipv-tiroir [data-ipvtype="dark"]').click();
  verifie('dark post : la grille de Troop, le conseil choisi (3 € × 5 jours), Instagram éteint', await p.locator('[data-ipvpubj]').count() === 5 && await p.locator('[data-ipvpubd]').count() === 3
    && /3 €/.test(await texte(p, '[data-ipvpubj].on')) && /5 jours/.test(await texte(p, '[data-ipvpubd].on')) && /15 €/.test(await texte(p, '.ipv-tot b'))
    && await p.locator('[data-ipvcanal="ig"]').isDisabled(), await texte(p, '.ipv-pub'));
  verifie('le budget pub du mois : reste 15 € sur 200 € avec celui-ci, à part du budget IA', /reste 15 € sur 200 €/.test(await texte(p, '.ipv-mois')) && /170 € déjà engagés \(6 dark posts\)/.test(await texte(p, '.ipv-mois')) && /à part du budget IA/.test(await texte(p, '.ipv-pub .regle')), await texte(p, '.ipv-pub'));
  await p.evaluate(() => { const c = document.querySelector('.ipv-tiroir .corps'); c.scrollTop = c.scrollHeight; });
  await photo(p, 'code-5-dark');
  await p.locator('[data-ipvpubj="5"]').click();
  verifie('5 € par jour : 7 jours dépasse ce qui reste, la case est éteinte et dit pourquoi', await p.locator('[data-ipvpubd="7"]').isDisabled() && /budget pub du mois/.test(await p.locator('[data-ipvpubd="7"]').getAttribute('title')) && /25 €/.test(await texte(p, '.ipv-tot b')), await texte(p, '.ipv-pub'));
  await p.locator('[data-ipvpubj="2"]').click(); await p.locator('[data-ipvpubd="3"]').click();
  verifie('2 € × 3 jours : 6 €, il reste 24 €', /6 €/.test(await texte(p, '.ipv-tot b')) && /reste 24 € sur 200 €/.test(await texte(p, '.ipv-mois')), await texte(p, '.ipv-pub'));
  await p.evaluate(() => { const c = document.querySelector('.ipv-tiroir .corps'); c.scrollTop = c.scrollHeight; });
  await photo(p, 'code-6-dark-petit');
  await p.locator('.ipv-tiroir [data-ipvok]').click();
  verifie('« Mettre au 24 nov. » ferme le tiroir, le post est au calendrier en dark post', await p.locator('.ipv-tiroir').count() === 0 && /dark post/.test(await texte(p, '[data-ipvtiroir="2026-11-24"]')), await texte(p, '[data-ipvtiroir="2026-11-24"]'));
  // un second, puis « Annuler » sur un troisième ne le garde pas
  await p.locator('[data-ipvjour="2026-11-27"]').click(); await p.locator('.ipv-choisir [data-ipvchoisir]').nth(3).click(); await p.waitForSelector('.ipv-tiroir'); await calme(p);
  await p.locator('.ipv-tiroir [data-ipvok]').click();
  await p.locator('[data-ipvjour="2026-11-28"]').click(); await p.locator('.ipv-choisir [data-ipvchoisir]').nth(1).click(); await p.waitForSelector('.ipv-tiroir'); await calme(p);
  await p.locator('.ipv-tiroir footer [data-ipvannuler]').click();
  verifie('« Annuler » d’un post qu’on vient de poser le retire', await p.locator('[data-ipvtiroir="2026-11-28"]').count() === 0 && /Programmer les 2 posts/.test(await texte(p, '[data-ipvprog]')), await texte(p, '[data-ipvprog]'));

  /* 5. Programmer : le clic du franchisé. */
  await p.locator('[data-ipvprog]').click();
  await p.waitForSelector('.ipv-cal .ipv-j .ok', { timeout: 15000 });
  const pr = p.vus.programmer[0] || { propositions: [] };
  const ch = ['jour', 'heure', 'modele', 'produit', 'remise', 'offre', 'du', 'au', 'fond', 'fb', 'ig', 'type', 'pub'];
  verifie('un clic programme les deux : les champs d’une proposition seulement, le dark post avec son option', p.vus.programmer.length === 1 && pr.propositions.length === 2
    && pr.propositions.every(q => Object.keys(q).every(k => ch.includes(k))) && pr.propositions[0].type === 'dark' && pr.propositions[0].pub && pr.propositions[0].pub.n === 20003 && pr.propositions[0].ig === false
    && pr.propositions[1].type === 'post' && !('pub' in pr.propositions[1]), pr);
  verifie('le pied dit ce qui est programmé, dont le dark post', /2 posts programmés, dont 1 en dark post/.test(await texte(p, '.ipv .ia-pied-posts')), await texte(p, '.ipv .ia-pied-posts'));
  verifie('aucune question n’est partie au modèle', p.vus.questions.length === 0);
  await voir(p, '.ipv-cal'); await photo(p, 'code-6-programmes');
  verifie('aucune erreur dans la page', p.err.length === 0, p.err);
  await b.close();
  console.log(KO.length ? `\n${KO.length} KO` : '\ntout est vert');
  process.exit(KO.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
