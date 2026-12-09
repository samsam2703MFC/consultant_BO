/* Le CODE de la maquette assistant-cm-posts (09/12/2026, Sam : « oui c'est bon ») : les gestes du community manager dans
 * le vrai dashboard — « Préparer mes posts » sur place, le calendrier, les propositions, « Une autre idée », « Retirer »,
 * « Programmer les N posts », l'issue incertaine, la question passée à un autre poste, le bouton d'une priorité.
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc. Les
 * routes de l'assistant sont jouées ICI, à la forme exacte du serveur (src/assistant_posts.php, src/assistant_magasin.php) :
 * rien ne part au Marketing ni chez Meta. Les visuels sont des rendus de la maquette du Marketing, pas des posts réels.
 * Le relais du serveur et le Marketing ont leurs propres tests (panel/bin/tests_assistant_posts.php, la recette de
 * l'API Social, marketing/app/api/social/bin/tests.php).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/assistant-cm-posts/capturer-code.cjs <banc> [dossier des rendus du Marketing]
 *
 * Code de sortie 1 si un geste ne donne pas ce qui est attendu.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const RENDUS = process.argv[3] || path.join(__dirname, '../../../../marketing/app/docs/maquettes/trooper-cm/rendus');
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <dossier du banc> [rendus]'); process.exit(2); }

const CM = { id: 'community-manager', nom: 'Community manager', portrait: '/trooper/metiers/trooper_M04-direction_MET-26_community-manager_H5-pas-content-du-tout.svg', humeur: 5, devine: false };
const RH = { id: 'recruteur', nom: 'Spécialiste R.H.', portrait: '/trooper/metiers/trooper_M04-direction_MET-24_recruteur_H4-pas-content.svg', humeur: 4, devine: false };
const VIDE = { chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [], sansReponse: false };

/* Le calendrier du magasin, à la forme de GET /assistant/magasin/posts : jeudi 19/11, aujourd'hui et demain trop proches,
 * un post déjà prévu le 25, deux places cette semaine, trois les suivantes. */
const jour = i => new Date(Date.UTC(2026, 10, 19 + i)).toISOString().slice(0, 10);
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 1 },
  calendrier: { jours: Array.from({ length: 22 }, (_, i) => ({ jour: jour(i), ouvert: i > 1, raison: i > 1 ? null : 'trop proche', prevus: jour(i) === '2026-11-25' ? 1 : 0 })),
    places: { '2026-11-16': 2, '2026-11-23': 3, '2026-11-30': 3, '2026-12-07': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'jamais' }, modeles: [] };
const PROP = {
  '2026-11-21': { heure: '11:30', modele: 'evenement', modeleNom: 'Événement en boutique', produit: null, phrase: 'dégustation de bûches et de galettes, samedi et dimanche à 11 h', image: '/maquette-rendus/degustation-annonce-4x5.jpg',
    texte: 'Chez L’Atelier By : dégustation de bûches et de galettes, samedi et dimanche à 11 h.', idee: 'Deux jours de dégustation : l’annoncer le matin même.' },
  '2026-11-24': { heure: '17:30', modele: 'produit', modeleNom: 'Produit du jour', produit: '412', phrase: null, image: '/maquette-rendus/buche-produit-4x5.jpg',
    texte: 'Bûche chocolat : 19,90 € chez L’Atelier By. Ouvert du lundi au dimanche, de 7 h à 18 h 30.', idee: 'La gamme de fêtes vient d’ouvrir, et elle a sa photo du webshop.' },
  '2026-11-27': { heure: '19:00', modele: 'evenement', modeleNom: 'Événement en boutique', produit: null, phrase: 'ce week-end, venez goûter nos bûches et nos galettes, à 11 h', image: '/maquette-rendus/reseau-abricot.jpg',
    texte: 'Chez L’Atelier By : ce week-end, venez goûter nos bûches et nos galettes, à 11 h.', idee: 'Le rappel de la dégustation, la veille au soir, avec un autre visuel.' },
};
const AUTRE = { heure: '17:30', modele: 'produit', modeleNom: 'Produit du jour', produit: '418', phrase: null, image: '/maquette-rendus/sinterklaas-produit-4x5.jpg',
  texte: 'Spéculoos de Saint-Nicolas : 6,50 € chez L’Atelier By. Ouvert du lundi au dimanche, de 7 h à 18 h 30.', idee: 'Saint-Nicolas approche : le spéculoos a sa photo.' };
const proposition = (j, d) => Object.assign({ jour: j, remise: null, offre: null, prixPromo: null, du: null, au: null, titre: d.modeleNom, erreurs: [], canaux: { fb: true, ig: true } }, d);
const lundi = j => { const d = new Date(j + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7)); return d.toISOString().slice(0, 10); };
const semaines = (jours, faits) => [...new Set(['2026-11-16'].concat(jours.map(lundi)))].sort().map(l => ({ lundi: l, quota: 3, utilises: (l === '2026-11-16' ? 1 : 0) + (faits ? jours.filter(j => lundi(j) === l).length : 0) }));

const KO = [];
const verifie = (nom, cond, detail) => { if (cond) { console.log('  ok ', nom); } else { KO.push(nom); console.log('  KO ', nom, detail == null ? '' : JSON.stringify(detail)); } };

/** Un contexte : l'équipe du banc, le calendrier, et les routes de l'assistant jouées par `jeu` (ce que le serveur répondrait). */
async function contexte(b, jeu) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { propositions: [], programmer: [], questions: [] };
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const f = path.join(RENDUS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/propositions', r => {
    const c = r.request().postDataJSON(); vus.propositions.push(c);
    if (c.genre === 'autre') { return r.fulfill({ status: 200, json: { propositions: [proposition(c.jour, AUTRE)], phrase: '', semaines: semaines(c.propositions.map(p => p.jour), false) } }); }
    return r.fulfill({ status: 200, json: { propositions: c.jours.map(j => proposition(j, PROP[j] || PROP['2026-11-24'])), phrase: '', semaines: semaines(c.jours, false) } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/programmer', r => {
    const c = r.request().postDataJSON(); vus.programmer.push(c);
    if (jeu && jeu.incertain) { return r.fulfill({ status: 504, json: { error: 'Pas de réponse du Marketing : issue incertaine. Regardez le calendrier des Réseaux sociaux avant de recommencer.', incertain: true } }); }
    const J = c.propositions.map(p => p.jour);
    return r.fulfill({ status: 200, json: { resultats: c.propositions.map(p => ({ jour: p.jour, ok: true, deja: false, statut: 'Programmé', heure: p.heure, titre: 'Post', erreur: null })), programmes: J.length, semaines: semaines(J, true) } });
  });
  await ctx.route('**/api/cockpit/assistant/magasin', r => {
    if (r.request().method() !== 'POST') { return r.fallback(); }
    const c = r.request().postDataJSON(); vus.questions.push(c);
    return r.fulfill({ status: 200, json: Object.assign({ question: 731, luLe: '2026-11-19 15:40', agent: CM }, jeu && jeu.reponse) });
  });
  const p = await ctx.newPage(); p.err = []; p.vus = vus;
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  return p;
}
const images = p => p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
const photo = async (p, nom, h) => { await images(p); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: h || 900 } }); console.log('✓', nom, p.err.length ? p.err : ''); };
const voir = (p, sel, fin) => p.evaluate(([s, fin]) => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: fin ? 'end' : 'start' }); window.scrollBy(0, fin ? 24 : -70); } }, [sel, !!fin]);
const poser = async (p, q) => { const champ = p.locator('#db-ia-page input[placeholder^="Posez votre question"]').first(); await champ.fill(q); await champ.press('Enter'); await p.waitForSelector('#db-ia-page .ia-rep .ia-res', { timeout: 30000 }); };
/** Le texte d'un élément, les espaces insécables de la typographie (« : », « » ») ramenées à des espaces. */
const texte = (p, sel) => p.locator(sel).first().innerText().then(t => t.replace(/\u00a0/g, ' ')).catch(() => '');

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });

  /* 1 à 3. Le lot : préparer, proposer, changer une idée, retirer, programmer. */
  let p = await contexte(b, null);
  const bouton = p.locator('#db-ia-page .ag-d-k [data-agaller="fn:posts"]').first();
  verifie('le bouton du community manager lance sa fonction (« Préparer mes posts », bouton principal)', /Préparer mes posts/.test(await bouton.innerText()) && /prim/.test(await bouton.getAttribute('class')));
  await bouton.click();
  await p.waitForSelector('#db-ia-page .ia-cal', { timeout: 15000 });
  verifie('la fonction se fait sur place : la page reste l’Assistant IA', /vue=assistant/.test(p.url()) && await p.locator('#db-ia-page .ag-d').count() === 1);
  verifie('trois jours cochés d’abord, espacés, hors du jour qui a déjà un post', (await p.locator('.ia-cal button.on').allInnerTexts()).join(',') === '21,24,27', await p.locator('.ia-cal button.on').allInnerTexts());
  verifie('aujourd’hui et demain sont fermés, et la raison est dite', await p.locator('.ia-cal button.x[title="trop proche"]').count() === 2);
  await p.locator('[data-iapidee]').fill('Les fêtes qui arrivent : bûches et dégustations');
  await photo(p, 'code-1-preparer', 900);
  // le quota : cette semaine n'a que deux places (21 est pris, 22 passe, pas un troisième)
  await p.locator('[data-iapjour="2026-11-22"]').click();
  await p.locator('[data-iapjour="2026-11-21"]').click(); await p.locator('[data-iapjour="2026-11-21"]').click();
  verifie('un jour de plus dans la semaine entre tant que le quota le permet', await p.locator('.ia-cal button.on').count() === 4);
  await p.locator('[data-iapjour="2026-11-22"]').click();
  await p.locator('[data-iapjour="2026-11-23"]').click(); await p.locator('[data-iapjour="2026-11-25"]').click(); await p.locator('[data-iapjour="2026-11-26"]').click();
  verifie('au-delà du quota de la semaine, le jour est refusé et c’est dit', /quota du réseau/.test(await texte(p, '.ia-prep .att')) && await p.locator('[data-iapjour="2026-11-26"].on').count() === 0, await texte(p, '.ia-prep p.s'));
  verifie('l’idée tapée reste quand le calendrier se redessine', await p.locator('[data-iapidee]').inputValue() === 'Les fêtes qui arrivent : bûches et dégustations');
  await p.locator('[data-iapjour="2026-11-23"]').click();
  verifie('le bouton dit le nombre de posts', /Proposer 3 posts/.test(await texte(p, '[data-iapgo]')), await texte(p, '[data-iapgo]'));
  await p.locator('[data-iapgo]').click();
  await p.waitForSelector('#db-ia-page .ia-posts .ia-post', { timeout: 15000 });
  const dem = p.vus.propositions[0] || {};
  verifie('la demande porte le magasin, les jours et l’idée, rien d’autre', JSON.stringify(Object.keys(dem).sort()) === '["genre","idee","jours","shop"]' && dem.jours.join() === '2026-11-21,2026-11-24,2026-11-27' && dem.genre === 'proposer', dem);
  verifie('trois cartes, le jour et l’heure, le modèle et les réseaux', await p.locator('.ia-post').count() === 3 && /sam\. 21\/11 · 11:30/.test(await texte(p, '.ia-post b')) && /Modèle « Événement en boutique » · Facebook et Instagram/.test(await texte(p, '.ia-post .m')), await texte(p, '.ia-post'));
  verifie('le pied dit les semaines après programmation', /Après programmation : 2 posts sur 3 cette semaine, 2 sur 3 la suivante/.test(await texte(p, '.ia-pied-posts')), await texte(p, '.ia-pied-posts'));
  verifie('aucune question n’est partie au modèle pour ce lot', p.vus.questions.length === 0);
  await voir(p, '#db-ia-page .ia-rep'); await photo(p, 'code-2-propositions', 900);
  await p.locator('[data-iapautre][data-j="2026-11-24"]').click();
  await p.waitForFunction(() => /Spéculoos/.test(document.querySelector('.ia-posts').innerText), null, { timeout: 15000 });
  const autre = p.vus.propositions[1] || {};
  verifie('« Une autre idée » refait ce jour seul, les deux autres restent', autre.genre === 'autre' && autre.jour === '2026-11-24' && autre.propositions.length === 3 && await p.locator('.ia-post').count() === 3 && /dégustation/.test(await texte(p, '.ia-post .t')), autre);
  verifie('ni texte ni visuel ne repartent du navigateur', autre.propositions.every(q => !('texte' in q) && !('image' in q) && !('titre' in q) && !('canaux' in q)), autre.propositions && autre.propositions[0]);
  await p.locator('[data-iapretirer][data-j="2026-11-27"]').click();
  verifie('« Retirer » ôte le post du lot, et le bouton suit', await p.locator('.ia-post').count() === 2 && /Programmer les 2 posts/.test(await texte(p, '[data-iapprog]')), await texte(p, '[data-iapprog]'));
  await p.locator('[data-iapprog]').click();
  await p.waitForSelector('.ia-post .ok', { timeout: 15000 });
  const prog = p.vus.programmer[0] || { propositions: [] };
  verifie('un clic programme le lot : les champs de la proposition seulement', p.vus.programmer.length === 1 && prog.propositions.length === 2
    && prog.propositions.every(q => Object.keys(q).every(k => ['jour', 'heure', 'modele', 'produit', 'remise', 'offre', 'prixPromo', 'du', 'au', 'phrase'].includes(k))) && prog.propositions[1].produit === '418', prog);
  verifie('chaque carte dit « Programmé », le pied compte, et mène au calendrier', await p.locator('.ia-post .ok').count() === 2 && /2 posts programmés · cette semaine : 2 sur 3, la suivante : 1 sur 3/.test(await texte(p, '.ia-pied-posts')) && await p.locator('.ia-pied-posts [data-agaller="social:calendrier"]').count() === 1, await texte(p, '.ia-pied-posts'));
  verifie('plus rien à programmer ni à changer sur un lot parti', await p.locator('[data-iapprog], [data-iapautre], [data-iapretirer]').count() === 0);
  await voir(p, '#db-ia-page .ia-rep'); await photo(p, 'code-3-programmes', 900);
  verifie('aucune erreur de script (le lot)', p.err.length === 0, p.err);
  await p.context().close();

  /* 4. Sans réponse à la programmation : issue incertaine, rien n'est renvoyé. */
  p = await contexte(b, { incertain: true });
  await p.locator('#db-ia-page .ag-d-k [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ia-cal'); await p.locator('[data-iapgo]').click();
  await p.waitForSelector('.ia-posts .ia-post'); await p.locator('[data-iapprog]').click();
  await p.waitForSelector('.ia-pied-posts .att', { timeout: 15000 });
  verifie('issue incertaine : c’est dit, le calendrier est proposé, plus de bouton pour renvoyer', /issue incertaine/.test(await texte(p, '.ia-pied-posts .att')) && await p.locator('[data-iapprog]').count() === 0 && p.vus.programmer.length === 1, await texte(p, '.ia-pied-posts'));
  await voir(p, '#db-ia-page .ia-rep'); await photo(p, 'code-4-incertain', 900);
  await p.context().close();

  /* 5. La question passe au poste dont c'est le métier ; son bouton est celui de SON poste. */
  p = await contexte(b, { reponse: { agent: RH, passe: { de: { id: CM.id, nom: CM.nom, portrait: CM.portrait, fonction: 'Facebook, Instagram, avis Google' }, phrase: 'Les horaires ne sont pas mon poste : j’ai passé votre question au Spécialiste R.H., qui vous répond.' },
    reponse: Object.assign({}, VIDE, { titre: 'Jeudi, trop d’heures pour le chiffre', resume: 'C’est jeudi que le planning dépasse : environ 21 % du chiffre attendu partent en salaires.',
      chiffres: [{ valeur: '21 %', libelle: 'Jeudi : salaires sur le chiffre attendu' }, { valeur: '17 %', libelle: 'La cible du magasin' }], points: [{ titre: 'L’après-midi', texte: 'De 14 h à 16 h, deux personnes pour un creux habituel.' }],
      priorites: [{ titre: 'Raccourcir un service jeudi après-midi', constat: 'Deux heures en moins ramènent la journée près de la cible.', gain: '', ecran: 'planning', action: { bouton: 'Ouvrir le planning', dest: 'equipe:planning' } },
        { titre: 'Revoir les prix des viennoiseries', constat: 'Une piste qui n’est pas de son poste : sans bouton.', gain: '', ecran: 'aucun' }], conclusion: 'Ouvrez le planning de jeudi et raccourcissez le service de l’après-midi.' }) } });
  await poser(p, 'Quel jour ai-je trop d’heures cette semaine ?');
  verifie('la ligne de transfert : le premier agent, sa phrase, l’agent qui répond nommé', /j’ai passé votre question au Spécialiste R\.H\./.test(await texte(p, '.ia-passe')) && /Community manager · Facebook, Instagram, avis Google/.test(await texte(p, '.ia-passe .m')) && await texte(p, '.ia-passe b') === 'Spécialiste R.H.', await texte(p, '.ia-passe'));
  verifie('la réponse est signée par l’agent qui répond', /Spécialiste R\.H\./.test(await texte(p, '.ia-rep-h span')), await texte(p, '.ia-rep-h span'));
  verifie('le bouton d’une priorité est celui du poste (« Ouvrir le planning »), l’autre n’en a pas', await p.locator('.ia-prio [data-agaller="equipe:planning"]').count() === 1 && await p.locator('.ia-prio button').count() === 1 && await p.locator('.ia-prio [data-iaaller]').count() === 0);
  await voir(p, '#db-ia-page .ia-rep', true); await photo(p, 'code-5-transfert', 900);
  verifie('aucune erreur de script (le transfert)', p.err.length === 0, p.err);
  await p.context().close();

  /* 6. Le modèle demande des posts : l'agent les propose aussitôt, aux jours que le serveur a choisis. */
  p = await contexte(b, { reponse: { posts: { jours: ['2026-11-21', '2026-11-24', '2026-11-27'], idee: 'Les fêtes : bûches et dégustations', demandes: 4, raison: 'Il ne reste que 3 place(s) dans les trois semaines qui viennent.' },
    reponse: Object.assign({}, VIDE, { titre: 'Des posts pour les fêtes', resume: 'Je vous prépare des posts pour les fêtes, aux modèles de la marque : vous les programmez d’un clic.',
      priorites: [{ titre: 'Annoncer la dégustation de samedi', constat: 'Un post le matin même, au modèle « Événement en boutique ».', gain: '', ecran: 'posts', action: { bouton: 'Préparer ce post', dest: 'fn:posts' } }] }) } });
  await poser(p, 'Prépare-moi 4 posts pour les fêtes');
  await p.waitForSelector('#db-ia-page .ia-posts .ia-post', { timeout: 15000 });
  const auto = p.vus.propositions[0] || {};
  verifie('la demande du modèle lance les propositions, aux jours du serveur, avec son idée', auto.jours && auto.jours.length === 3 && auto.idee === 'Les fêtes : bûches et dégustations' && await p.locator('.ia-post').count() === 3, auto);
  verifie('ce qui manque de place est dit', /Il ne reste que 3 place/.test(await texte(p, '.ia-posts-n')), await texte(p, '.ia-posts-n'));
  verifie('rien n’est programmé sans le clic du franchisé', p.vus.programmer.length === 0 && /Programmer les 3 posts/.test(await texte(p, '[data-iapprog]')));
  await voir(p, '#db-ia-page .ia-rep'); await photo(p, 'code-6-demande', 900);
  // le bouton d'une priorité lance la fonction, l'idée remplie par son titre
  await p.locator('.ia-prio [data-agaller="fn:posts"]').click();
  await p.waitForSelector('.ia-cal', { timeout: 15000 });
  verifie('« Préparer ce post » ouvre le préparateur, l’idée remplie par la priorité', await p.locator('[data-iapidee]').inputValue() === 'Annoncer la dégustation de samedi' && /vue=assistant/.test(p.url()), await p.locator('[data-iapidee]').inputValue());
  // un deuxième tour : le lot posé par l'écran n'est pas renvoyé au modèle comme une réponse à lui
  await p.locator('[data-iapgo]').click();
  await p.waitForFunction(() => document.querySelectorAll('#db-ia-page .ia-rep .ia-post').length > 0 && /pour Magasin démo/.test(document.querySelector('#db-ia-page .ia-rep-h h3').textContent), null, { timeout: 15000 });
  await poser(p, 'Et mes messages en retard ?');
  await p.waitForFunction(() => /Des posts pour les fêtes/.test(document.querySelector('#db-ia-page .ia-rep-h h3').textContent), null, { timeout: 15000 });
  const fil = (p.vus.questions[1] || {}).fil || [];
  verifie('le fil envoyé au modèle ne porte que ses propres réponses', fil.length === 1 && fil[0].q === 'Prépare-moi 4 posts pour les fêtes', fil.map(t => t.q));
  verifie('aucune erreur de script (la demande du modèle)', p.err.length === 0, p.err);
  await p.context().close();

  await b.close();
  console.log(KO.length ? `\n${KO.length} geste(s) en échec` : '\nTous les gestes passent.');
  process.exit(KO.length ? 1 : 0);
})();
