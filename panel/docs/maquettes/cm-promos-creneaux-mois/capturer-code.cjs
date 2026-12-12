/* Le CODE de la maquette cm-promos-creneaux-mois (12/12/2026, Sam : « Coder la maquette, rajouter nombre de post sur le
 * mois et la structure (max 12 posts) ») dans le vrai dashboard : l'ouverture du community manager (les promotions en
 * cours, leurs jours), les cinq questions du mois, la structure du mois, puis les posts proposés.
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos, l'équipe des agents du banc. Les routes des posts sont
 * jouées ICI, à la forme du relais (src/assistant_posts.php) : rien ne part au Marketing. Les promotions #23 et #119
 * et leurs créneaux sont ceux de TF Buddy (Halle, 12/12/2026) ; l'événement est FICTIF ; les visuels sont ceux du vrai
 * moteur (banc/rendre_code.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   php panel/docs/maquettes/cm-promos-creneaux-mois/banc/rendre_code.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/cm-promos-creneaux-mois/capturer-code.cjs <banc> <rendus>
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], REN = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !REN || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <banc> <rendus>'); process.exit(2); }
const img = f => 'data:image/jpeg;base64,' + fs.readFileSync(path.join(REN, f)).toString('base64');

const jour = i => new Date(Date.UTC(2026, 11, 14 + i)).toISOString().slice(0, 10);
const CAL = { lu: true, postsMax: 9, brief: true, styles: [], buts: [], briefs: [], modeles: [], semaine: { quota: 3, programmes: 0 },
  calendrier: { jours: Array.from({ length: 21 }, (_, i) => ({ jour: jour(i), ouvert: true, prevus: 0 })),
    places: { '2026-12-14': 3, '2026-12-21': 3, '2026-12-28': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [1, 2, 3, 4, 5, 6, 7], remiseMax: 30, promoDureeMax: 14, validation: 'modele' } };
const PIST = { id: 23, type: 'bundle', nom: 'Pistolekes en Sandwichke van de weekend', court: '+5 gratis', libelle: '5 pistolets offerts pour 20 achetés', du: '2026-01-01', au: '2027-10-18',
  creneaux: [{ jours: [6, 7], de: '06:00', a: '18:00' }], jours: [6, 7], quand: 'samedi et dimanche, de 6 h à 18 h' };
const CANN = { id: 119, type: 'bundle', nom: 'Cannellonis & Baguette', court: '+1 baguette offerte', du: '2026-11-01', au: '2028-12-05', creneaux: [], jours: [1, 2, 3, 4, 5, 6, 7], quand: 'tous les jours',
  cadeau: { nom: 'Baguette Tradition', phrase: '+1 baguette offerte pour 2 achetés', photo: true } };
const P = (id, nom, prix, x = {}) => Object.assign({ id, nom, prix, promotions: [], menus: [] }, x);
const PRODUITS = { sources: [
  { id: 'g8', type: 'gamme', titre: 'Noël & Nouvel An', du: null, au: '2027-01-15', produits: [P('4100007', 'Bûche Chocolat - 4/6 personnes', '24,90'), P('4100013', 'Galette Frangipane', '24,90')] },
  { id: 'w-plats', type: 'webshop', titre: 'Plats préparés', nombre: 2, produits: [P('2110006', 'Cannelloni - ricotta & épinards', '10,40', { rang: 1, promotions: [CANN] }),
    P('2110005', 'Cannelloni - poulet & estragon', '10,40', { rang: 2, promotions: [CANN] })] },
  { id: 'w-pain', type: 'webshop', titre: 'Pains', nombre: 1, produits: [P('1200040', 'Pistolets & sandwiches', '0,60', { rang: 3, promotions: [PIST] })] }],
  meilleures: ['2110006', '1200040', '2110005'], lus: [], fonds: [], variationsMax: 3, pretsMax: 12 };

// Le plan du mois tel que le relais le rend (agpMois) : 28 jours depuis lundi 14/12, fermé le 25/12 et le 1/1.
const FERME = { '2026-12-25': 'Noël', '2027-01-01': 'Nouvel An' };
const PLAN = [
  ['2026-12-17', 'rdv', 'Cannellonis & Baguette', 'fp-offre', 'cannellonis-jeudi.jpg', '10:30'],
  ['2026-12-19', 'evenement', 'Dégustation de bûches', 'fp-evenement-cm', 'evenement.jpg', '09:00'],
  ['2026-12-20', 'promotion', 'Pistolekes en Sandwichke van de weekend', 'fp-offre', 'pistolets-samedi.jpg', '08:00'],
  ['2026-12-24', 'rdv', 'Cannellonis & Baguette', 'fp-offre', 'cannellonis-jeudi.jpg', '10:30'],
  ['2026-12-27', 'promotion', 'Pistolekes en Sandwichke van de weekend', 'fp-offre', 'pistolets-samedi.jpg', '08:00'],
  ['2026-12-29', 'produit', 'Bûche Chocolat - 4/6 personnes', 'fp-produit', 'cannellonis-jeudi.jpg', '11:00'],
  ['2026-12-31', 'rdv', 'Cannellonis & Baguette', 'fp-offre', 'cannellonis-jeudi.jpg', '10:30'],
  ['2027-01-07', 'rdv', 'Cannellonis & Baguette', 'fp-offre', 'cannellonis-jeudi.jpg', '10:30']];
const plan = apercu => ({ debut: '2026-12-14', fin: '2027-01-10', max: 12, demande: 8, places: 11,
  calendrier: Array.from({ length: 28 }, (_, i) => ({ jour: jour(i), ouvert: !FERME[jour(i)], raison: FERME[jour(i)] || null, prevus: i === 9 ? 1 : 0 })),
  semaines: [{ lundi: '2026-12-14', quota: 3, places: 3, posts: 3 }, { lundi: '2026-12-21', quota: 3, places: 2, posts: 2 },
    { lundi: '2026-12-28', quota: 3, places: 3, posts: 2 }, { lundi: '2027-01-04', quota: 3, places: 3, posts: 1 }],
  propositions: PLAN.map(([j, genre, libelle, modele, f, heure]) => Object.assign({ jour: j, heure, modele, genre, libelle, modeleNom: { 'fp-offre': 'Offre du réseau', 'fp-evenement-cm': 'Événement', 'fp-produit': 'Produit du jour' }[modele],
    produit: genre === 'produit' ? '4100007' : genre === 'evenement' ? null : genre === 'rdv' ? '2110006' : '1200040', promotion: genre === 'rdv' ? 119 : genre === 'promotion' ? 23 : null,
    evenement: genre === 'evenement' ? { quoi: 'Dégustation de bûches', jour: '2026-12-19', de: '10:00', a: '16:00', phrase: 'Venez goûter nos quatre bûches de Noël' } : null,
    titre: libelle, texte: apercu ? 'Le texte du modèle du réseau, en néerlandais à Halle.' : '' }, apercu ? { image: img(f) } : {})),
  structure: { total: 8, evenement: 1, rdv: 4, promotion: 2, produit: 1 },
  notes: ['Fermé le 25 décembre et le 1er janvier : rien n’y est posé.', 'Pistolekes en Sandwichke van de weekend : seulement le samedi et le dimanche.'],
  produits: [{ id: '2110006', nom: 'Cannelloni - ricotta & épinards' }, { id: '4100007', nom: 'Bûche Chocolat - 4/6 personnes' }] });

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.clock.setFixedTime(new Date('2026-12-12T09:40:00+01:00')); // le banc fige le 19/11 ; le mois part de lundi 14/12
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Halle'; return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/briefs*', r => r.fulfill({ status: 200, json: { briefs: [] } }));
  const MOIS = [];
  await ctx.route('**/api/cockpit/assistant/magasin/posts/mois*', r => { const c = JSON.parse(r.request().postData() || '{}'); MOIS.push(c); return r.fulfill({ status: 200, json: plan(c.apercu === true) }); });
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv [data-iabouvrir]', { timeout: 15000 });
  await p.locator('.ipv [data-iabouvrir]').click();
  await p.waitForSelector('.iab-pt', { timeout: 15000 });
  const txt = s => p.locator(s).first().innerText().then(t => t.replace(/[  ]/g, ' ').replace(/\s+/g, ' '));
  const shot = async (nom, sel) => {
    await p.evaluate(s => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -80); } }, sel || '.iab');
    await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(300);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: 900 } });
    console.log('✓', nom);
  };

  const depart = await txt('.iab-q'), table = await txt('.iab-pt');
  verifie('l’ouverture dit les promotions qui valent aujourd’hui et propose trois choix', /Deux promotions valent en ce moment chez vous/.test(depart)
    && /Un post sur les promotions en cours/.test(depart) && /Des posts pour tout le mois/.test(depart) && /Autre chose/.test(depart), depart);
  verifie('le tableau dit leurs jours et leur fin', /samedi et dimanche, de 6 h à 18 h/.test(table) && /tous les jours/.test(table) && /\+1 baguette offerte pour 2 achetés/.test(table), table);
  await shot('code-1-depart');

  await p.locator('[data-iabmois]').first().click();
  await p.locator('[data-iabpr="2110006"]').click();
  await p.locator('[data-iabsrc="g8"]').click();
  await p.locator('[data-iabprodok]').click();
  await p.waitForSelector('[data-iabmpr="119"]');
  await p.locator('[data-iabmpr="119"]').click();
  await p.locator('[data-iabmpr="23"]').click();
  await p.locator('[data-iabmprok]').click();
  await p.waitForSelector('[data-iabmrj="4"]');
  await p.locator('[data-iabmrj="4"]').click();
  const pistJeudi = await p.locator('[data-iabmrq="p:23"]').isDisabled();
  verifie('le jeudi, une promotion du week-end ne se choisit pas', pistJeudi);
  await p.locator('[data-iabmrq="p:119"]').click();
  await shot('code-2-rendez-vous');
  await p.locator('[data-iabmrok]').click();

  await p.waitForSelector('[data-iabmev="quoi"]');
  await p.fill('[data-iabmev="quoi"]', 'Dégustation de bûches');
  await p.fill('[data-iabmev="jour"]', '2026-12-19');
  await p.fill('[data-iabmev="de"]', '10:00');
  await p.fill('[data-iabmev="a"]', '16:00');
  await p.fill('[data-iabmev="phrase"]', 'Venez goûter nos quatre bûches de Noël');
  await shot('code-3-evenement');
  await p.locator('[data-iabmevok]').click();

  await p.waitForSelector('[data-iabmn="8"]');
  await p.locator('[data-iabmn="8"]').click();
  verifie('le nombre de posts : de 1 à 12', await p.locator('[data-iabmn]').count() === 12);
  await p.locator('[data-iabmnok]').click();
  await p.waitForSelector('.iabm-cal', { timeout: 15000 });
  const st = await txt('.iab');
  const b0 = MOIS[0] && MOIS[0].brief;
  verifie('le brief part au relais, sans aperçu', MOIS.length === 1 && MOIS[0].apercu === false && b0.total === 8 && JSON.stringify(b0.promos) === '[119,23]'
    && b0.rdv && b0.rdv.jour === 4 && b0.rdv.promo === 119 && b0.evenement && b0.evenement.quoi === 'Dégustation de bûches' && b0.evenement.de === '10:00', MOIS[0]);
  verifie('la structure : les genres comptés, le calendrier, les jours fermés, les notes', /1 événement/.test(st) && /4 rendez-vous/.test(st) && /2 promotions/.test(st) && /1 produit/.test(st)
    && /Noël/.test(st) && /seulement le samedi et le dimanche/.test(st) && /Proposer les 8 posts/.test(st), st);
  await shot('code-4-structure');

  await p.locator('[data-iabmgo]').click();
  await p.waitForSelector('.ia-post img', { timeout: 20000 });
  await p.waitForTimeout(400);
  const posts = await p.evaluate(() => document.querySelector('.ia-posts').parentElement.innerText.replace(/\s+/g, ' '));
  verifie('les posts proposés, avec leurs visuels : le genre devant chaque post, « Changer le mois », pas d’« Une autre idée »', MOIS.length === 2 && MOIS[1].apercu === true
    && await p.locator('.ia-post').count() === 8 && /Rendez-vous : Cannellonis & Baguette/.test(posts) && /Événement : Dégustation de bûches/.test(posts)
    && /Changer le mois/.test(posts) && !/Une autre idée/.test(posts) && /Programmer les 8 posts/.test(posts), posts.slice(-400));
  await shot('code-5-posts', '.ia-posts');
  verifie('aucune erreur de page', !p.err.length, p.err);
  await b.close();
  if (KO.length) { console.log('\n' + KO.length + ' geste(s) KO'); process.exit(1); }
})();
