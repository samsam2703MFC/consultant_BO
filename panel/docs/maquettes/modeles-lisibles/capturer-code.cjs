/* Le CODE de la maquette modeles-lisibles (12/12/2026, Sam : « Coder la maquette ») : « Partir d'un modèle » dans le vrai
 * dashboard — chaque carte dit de quoi il s'agit (la promotion ou le menu de TF Buddy, la gamme, les produits par leurs
 * noms), puis une ligne grise (posts, durée, prix, style).
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos, l'équipe des agents du banc. Les routes des posts sont
 * jouées ICI, à la forme du relais (src/assistant_posts.php, src/assistant_briefs.php) : rien ne part au Marketing.
 * Produits et gamme : les noms réels de Halle (API TF Buddy, 12/12/2026) ; la promotion et le menu sont FICTIFS.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/modeles-lisibles/capturer-code.cjs <banc>
 *
 * Code de sortie 1 si une carte ne dit pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <banc>'); process.exit(2); }

const jour = i => new Date(Date.UTC(2026, 11, 14 + i)).toISOString().slice(0, 10);
const BUTS = [
  { id: 'venir', nom: 'faire venir du monde en magasin', ouvert: true }, { id: 'vendre', nom: 'vendre plus d’un produit', ouvert: true },
  { id: 'promo', nom: 'faire connaître une promotion', ouvert: true }, { id: 'gamme', nom: 'montrer la gamme du moment', ouvert: true },
  { id: 'evenement', nom: 'annoncer un événement', ouvert: false }, { id: 'calme', nom: 'remplir les jours calmes', ouvert: true }];
const STYLES = [{ id: 'plein', nom: 'Plein cadre' }, { id: 'mot', nom: 'Le mot du boulanger' }];
const B = (but, prix, promo, semaines, rythme, styles = []) => ({ but, produits: [], prix, promo, semaines, rythme, styles });
const BRIEFS = [
  { id: 1, nom: 'Le week-end en magasin', brief: B('venir', false, 'non', 2, 2) },
  { id: 2, nom: 'Les promos du réseau', brief: B('promo', true, 'reseau', 1, 3) },
  { id: 3, nom: 'La gamme du moment', brief: B('gamme', true, 'non', 2, 2) },
  { id: 4, nom: 'Les jours calmes', brief: B('calme', false, 'non', 3, 2) },
  { id: 5, nom: 'Le mot du boulanger', brief: B('vendre', false, 'non', 2, 1, ['plein', 'mot']) }];
const CAL = { lu: true, postsMax: 9, brief: true, styles: STYLES, buts: BUTS, briefs: BRIEFS, modeles: [],
  calendrier: { jours: Array.from({ length: 21 }, (_, i) => ({ jour: jour(i), ouvert: true, prevus: 0 })),
    places: { '2026-12-14': 3, '2026-12-21': 3, '2026-12-28': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'modele' } };
const P = (id, nom, prix, x = {}) => Object.assign({ id, nom, prix, promotions: [], menus: [] }, x);
const GAMME = [
  P('4100007', 'Bûche Chocolat - 4/6 personnes', '24,90'), P('6700147', 'Bûche Praliné & Noisettes – 4/6 personnes', '24,90'),
  P('4100013', 'Galette Frangipane', '24,90'),
  P('4100001', 'Cougnou - Sucre', '2,90', { promotions: [{ id: 31, type: 'bundle', nom: '2+1 sur les Cougnous', court: '2+1', du: '2026-11-01', au: '2027-01-06', portee: '' }],
    menus: [{ id: 8, nom: 'Menu Petit-déjeuner', court: 'Cougnou + café, 4,50 €', detail: '' }] }),
  P('4100003', 'Cougnou - Sucre & Chocolat', '2,90'), P('6700139', 'Cougnou Nature - 400 g.', '5,80', { sansPhoto: true })];
const WEB = [P('2110006', 'Cannelloni - ricotta & épinards', '10,40', { rang: 1 }), P('2110005', 'Cannelloni - poulet & estragon', '10,40', { rang: 2 })];
const PRODUITS = { sources: [{ id: 'g8', type: 'gamme', titre: 'Noël & Nouvel An', du: null, au: '2027-01-15', produits: GAMME },
  { id: 'w-plats', type: 'webshop', titre: 'Plats préparés', nombre: 2, produits: WEB }], meilleures: ['2110006', '4100001'], lus: [], fonds: [], variationsMax: 3, pretsMax: 12 };
const MES = [{ id: 7, nom: 'Mes cannellonis', le: '2026-12-11', brief: { but: 'vendre', produits: ['2110006', '2110005'], prix: true, promo: 'non', semaines: 2, rythme: 1, styles: [] } }];

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Halle'; return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/briefs*', r => r.fulfill({ status: 200, json: { briefs: MES } }));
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
  await p.waitForSelector('.iab .iab-m .quoi', { timeout: 15000 });

  const carte = i => p.locator('.iab-m').nth(i).innerText().then(t => t.replace(/[  ]/g, ' ').replace(/\s+/g, ' '));
  const C = []; for (let i = 0; i < 6; i++) { C.push(await carte(i)); }
  verifie('le week-end : où l’agent choisit, et des exemples', /Parmi Noël & Nouvel An et vos meilleures ventes/.test(C[0]) && /Bûche Chocolat/.test(C[0]) && !/But :/.test(C[0]), C[0]);
  verifie('les promos du réseau : la promotion et le menu de TF Buddy par leur nom', /2\+1 sur les Cougnous · jusqu’au 6 janv/.test(C[1]) && /Menu Petit-déjeuner — Cougnou \+ café, 4,50 €/.test(C[1]), C[1]);
  verifie('la ligne grise : posts, durée, prix', /\d posts? · 2 semaines · sans prix/.test(C[0]) && /\d posts? · cette semaine · avec le prix/.test(C[1]), [C[0], C[1]]);
  verifie('un produit sans photo n’est pas donné en exemple', !C.some(c => /Cougnou Nature/.test(c)));
  verifie('le style imposé est dit', /Plein cadre, Le mot du boulanger/.test(C[4]), C[4]);
  verifie('Mes modèles : les produits demandés, par leur nom', /Cannelloni - ricotta & épinards, Cannelloni - poulet & estragon/.test(C[5]) && /enregistré le 11\/12/.test(C[5]), C[5]);
  verifie('aucune erreur de page', !p.err.length, p.err);

  await p.evaluate(() => { const e = document.querySelector('.iab'); e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -80); });
  await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, 'code-modeles.png'), clip: { x: 0, y: 0, width: 1440, height: 900 } });
  console.log('✓ code-modeles');
  await b.close();
  if (KO.length) { console.log('\n' + KO.length + ' geste(s) KO'); process.exit(1); }
})();
