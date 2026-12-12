/* « Plusieurs produits et une phrase à choisir », le CODE (12/12/2026, Sam : « Coder avec les recos ») : les gestes et les
 * captures au banc, sur la vraie page du dashboard (le site assemblé), la fausse API des vidéos (« Magasin démo ») et un
 * relais simulé à la forme du serveur (agpVue) : la phrase relue comme sfCmPhrase du Marketing. Les visuels sont ceux du vrai
 * moteur (banc/rendre_code.php). Rien en ligne.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   php panel/docs/maquettes/posts-phrase-produits/banc/rendre_code.php marketing/app/api/social <rendus>
 *   node panel/docs/maquettes/posts-phrase-produits/capturer-code.cjs <rendus>
 *
 * code-1-post.png : un post « La sélection », la case de la phrase ; code-2-phrases.png : « Phrases du réseau ▾ » ouvert ;
 * code-3-libre.png : une phrase du franchisé (« À valider ») ; code-4-produits.png : « changer », quatre produits ;
 * code-5-tiroir.png : le post posé, son tiroir. Code 1 si un geste échoue. */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, RACINE = path.join(__dirname, '../../../..'), METIERS = path.join(RACINE, 'trooper/public/trooper/metiers'), IMG = path.join(__dirname, 'img');
const RENDUS = process.argv[2];
if (!RENDUS || !fs.existsSync(path.join(RENDUS, 'warm-creme.jpg'))) { console.error('usage : node capturer-code.cjs <rendus>'); process.exit(2); }
const DEF = JSON.parse(execFileSync('php', ['-r', 'require "panel/src/assistant_agents.php"; echo json_encode(AGT_AGENTS, JSON_UNESCAPED_UNICODE);'], { cwd: RACINE }));
const NOMS = ['', 'très content', 'content', 'neutre', 'pas content', 'pas content du tout'], FIC = ['', 'tres-content', 'content', 'neutre', 'pas-content', 'pas-content-du-tout'];
const H = [['community-manager', 3], ['controle-qualite', 3], ['animateur-reseau', 3], ['assistant-direction', 3], ['directeur-financier', 3], ['formateur', 3],
  ['assistant-technique', 3], ['specialiste-marketing', 3], ['specialiste-vente', 3], ['recruteur', 2], ['acheteur', 2], ['responsable-production', 2]];
const EQUIPE = { magasin: 'Magasin démo', troop: true, agents: H.map(([id, h]) => ({ id, nom: DEF[id].nom, fonction: DEF[id].fonction, manuel: DEF[id].moteur === 'manuel',
  rapport: false, portee: 'magasin', humeur: h, humeurNom: NOMS[h], score: null, mesureA: '15:25', phrase: '',
  portrait: `/trooper/metiers/trooper_M04-direction_${DEF[id].code}_${id}_H${h}-${FIC[h]}.svg`, questions: DEF[id].questions,
  aFaire: id === 'community-manager' ? [{ faire: 'Préparer les posts des prochains jours', raison: 'Je vous les propose, aux modèles de la marque ; vous les programmez d’un clic.', vue: 'social:publier', fn: 'posts', bouton: 'Préparer mes posts' }] : [] })) };
const BUDGET = { lu: true, mois: '2026-12', moisNom: 'décembre', budget: 500, depense: 6, reste: 494, pct: 1, epuise: false, revient: '1ᵉʳ janvier', detail: { questions: 6, textes: 0, pub: 0 } };

const jour = i => new Date(Date.UTC(2026, 11, 14 + i)).toISOString().slice(0, 10);
const CAL = { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 0 }, brief: true, styles: [], buts: [], briefs: [],
  calendrier: { jours: Array.from({ length: 22 }, (_, i) => ({ jour: jour(i), ouvert: i > 1, raison: i > 1 ? null : 'trop proche', prevus: 0 })),
    places: { '2026-12-14': 3, '2026-12-21': 3, '2026-12-28': 3, '2027-01-04': 3 }, quota: 3, heureMin: '07:00', heureMax: '20:00' },
  regles: { quotaSemaine: 3, heureMin: '07:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 21, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'modele' },
  modeles: [{ id: 'fp-produit', nom: 'Produit du jour', type: 'produit', promo: { kind: 'aucune', min: 5, max: 30, offres: [] }, periode: false, produit: 'choix' }] };
const FONDS = [{ id: 'creme', nom: 'Crème', couleur: '#F5EFE4' }, { id: 'ruby', nom: 'Ruby', couleur: '#8D1D2C' }, { id: 'abricot', nom: 'Abricot', couleur: '#F2C9A0' }, { id: 'noir', nom: 'Noir', couleur: '#232220' }];
const MISES = [{ id: 'vitrine', nom: 'Vitrine', detail: 'Centré.' }, { id: 'plein', nom: 'Plein cadre', detail: 'Le produit en très grand.' },
  { id: 'selection', nom: 'La sélection', detail: 'Deux à quatre produits et une phrase.' }];
// Les phrases du réseau à Halle (néerlandais ; la française dessous), comme sfCmPhrases les rend en décembre.
const PHRASES = [['selection', 'Toute l’année', 'Onze selectie', '', 'Notre sélection'], ['maison', 'Toute l’année', 'Warm en huisgemaakt', 'Vandaag in de etalage', 'Chaud et fait maison'],
  ['ontbijt', 'Toute l’année', 'Een goed ontbijt begint hier', 'Elke ochtend vers', 'Un bon petit-déjeuner commence ici'], ['duo', 'Toute l’année', 'Ons weekendduo', 'Dit weekend', 'Notre duo du week-end'],
  ['four', 'Toute l’année', 'Vers uit onze oven', 'Vandaag in de etalage', 'Tout frais de notre four'],
  ['buche', 'Décembre', 'Bestel nu uw bûche voor de feestdagen', 'Kerst bij L’Atelier', 'Commandez votre bûche pour les fêtes'], ['noel', 'Décembre', 'Kerst bij L’Atelier', 'Fijne feestdagen', 'Noël chez L’Atelier']]
  .map(([id, groupe, texte, accroche, fr]) => ({ id, groupe, texte, accroche, fr }));
const PROD = { p1: ['Cannelloni ricotta & spinazie', 'cannelloni'], p2: ['Soep van de dag', 'soupe'], p3: ['Focaccia', 'focaccia'], p4: ['Amandelcroissant', 'croissant-amandes'], p5: ['Brioche', 'brioche'] };
const PRODUITS = { sources: [{ id: 'g9', type: 'gamme', titre: 'Winter', du: '2026-12-01', au: '2027-02-28', detail: null,
  produits: Object.entries(PROD).map(([id, [nom, f]]) => ({ id, nom, prix: '6,50', photo: `/maquette-ici/${f}.png`, promotions: [], menus: [] })) }],
  lus: [{ nom: 'Gamme en cours', lu: true }], fonds: FONDS, mises: MISES, variationsMax: 1, pretsMax: 12, phrases: PHRASES, phraseMax: 45, autresMax: 3 };

/** sfCmPhrase du Marketing : vide, la première du réseau ; une du réseau (casse et espaces ignorés) ; sinon celle du franchisé, relue. */
function phrase(v) {
  const cle = x => String(x || '').replace(/'/g, '’').replace(/\s+/g, ' ').trim().toLowerCase(), t = String(v || '').replace(/\s+/g, ' ').trim();
  if (!t) { return [PHRASES[0].texte, '', false, null]; }
  const r = PHRASES.find(x => cle(x.texte) === cle(t));
  if (r) { return [r.texte, r.accroche, false, null]; }
  if ([...t].length > 45) { return [PHRASES[0].texte, '', false, 'La phrase a 45 caractères au plus (deux lignes du titre).']; }
  if (/[0-9€%]/.test(t)) { return [PHRASES[0].texte, '', false, 'Pas de prix, de remise ni de date dans la phrase : ils viennent de TF Buddy.']; }
  return [t, '', true, null];
}
const IMAGE = { 'Onze selectie': 'selectie-creme', 'Warm en huisgemaakt': 'warm-creme', 'Lekker warm deze winter': 'libre-creme' };
/** Une proposition relue, à la forme de sfAbPrete du Marketing puis d'agpVue du relais. */
function prete(c) {
  const n = Object.assign({}, c), [ph, acc, libre, err] = phrase(n.phraseSelection), autres = (n.autres || ['p2', 'p3']).slice(0, 3);
  const noms = [n.produit || 'p1'].concat(autres).map(id => PROD[id][0]);
  const img = autres.length === 3 ? 'ontbijt-ruby' : (IMAGE[ph] || 'libre-creme');
  const q = { jour: n.jour || null, heure: n.heure || '11:00', modele: 'fp-produit', modeleNom: 'Produit du jour', produit: n.produit || 'p1', fond: n.fond || 'creme', mise: 'selection',
    autres, titre: 'Produit du jour', canaux: { fb: true, ig: true }, erreurs: err ? [err] : [], sansPrix: true, promotion: null, menu: null,
    phraseSelection: ph, accrocheSelection: acc, phraseLibre: libre, image: `/maquette-rendus/${img}.jpg`,
    texte: `${ph}\n${noms.slice(0, -1).join(', ')} en ${noms[noms.length - 1]} bij L’Atelier By Halle.\nOpen van 7 u tot 18 u.`, source: 'gamme « Winter »' };
  q.cle = `fp-produit|${q.produit}|${q.fond}|selection`; return q;
}

let ko = 0;
const verifier = (ok, dit, detail) => { console.log((ok ? '  ok  ' : '  KO  ') + dit + (ok || detail == null ? '' : ' — ' + JSON.stringify(detail))); if (!ok) { ko++; } };
(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const vus = { apercu: [], programmer: [] };
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-rendus/*', r => { const f = path.join(RENDUS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/maquette-ici/*', r => { const f = path.join(IMG, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/png', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => r.fulfill({ status: 200, json: EQUIPE }));
  await ctx.route('**/api/cockpit/assistant/magasin/rapport*', r => r.fulfill({ json: {} }));
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: BUDGET }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: CAL }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/produits?*', r => r.fulfill({ status: 200, json: PRODUITS }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/illustrations*', r => r.fulfill({ status: 200, json: { illustrations: [] } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/briefs*', r => r.fulfill({ status: 200, json: { briefs: [] } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/pub?*', r => r.fulfill({ status: 200, json: { ouvert: false, raison: 'pas au banc', options: [], budget: null } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/prets', r => r.fulfill({ status: 200, json: { prets: [prete({ produit: 'p1', fond: 'creme' })], reste: 0, jourApercu: jour(2) } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts/apercu', r => { const c = r.request().postDataJSON(); vus.apercu.push(c); return r.fulfill({ status: 200, json: { proposition: prete(c.proposition) } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/posts/programmer', r => { const c = r.request().postDataJSON(); vus.programmer.push(c);
    return r.fulfill({ status: 200, json: { resultats: c.propositions.map(p => ({ jour: p.jour, ok: true, statut: 'À valider', heure: p.heure, titre: 'Post' })), programmes: c.propositions.length, semaines: [] } }); });
  const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g, #db-ia-page .ia-eqb', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.waitForSelector('#db-ia-page .ag-d', { timeout: 15000 });
  await p.locator('#db-ia-page [data-agaller="fn:posts"]').first().click();
  await p.waitForSelector('.ipv [data-ipvcreer]', { timeout: 15000 });
  await p.locator('[data-ipvcreer]').click();
  await p.waitForSelector('.ipv-posts .ia-post .ipv-ph', { timeout: 15000 });
  const calme = () => p.waitForFunction(() => !document.querySelector('.ipv .refait, .ipv-tiroir .refait'), null, { timeout: 15000 }).catch(() => {});
  const images = () => p.waitForFunction(() => [...document.querySelectorAll('.ipv img, .ipv-tiroir img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 }).catch(() => {});
  const photo = async (nom, sel, dy) => { await calme(); await images(); await p.evaluate(() => document.fonts.ready);
    if (sel) { await p.evaluate(([s, d]) => { const e = document.querySelector(s); if (e) { e.scrollIntoView({ block: 'start' }); window.scrollBy(0, -d); } }, [sel, dy || 60]); }
    await p.waitForTimeout(250); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const val = () => p.locator('.ipv-posts textarea[data-ipvphrase]').inputValue();

  verifier(await val() === 'Onze selectie', 'la case part remplie de la phrase du réseau', await val());
  verifier(/19|13 \/ 45/.test(await p.locator('.ipv-posts .ipv-ph .n').innerText()), 'son compte : 13 / 45', await p.locator('.ipv-posts .ipv-ph .n').innerText());
  verifier(/Les produits · 3 sur 4/.test(await p.locator('.ipv-posts .ipv-ph .h.p').innerText()), 'les produits : 3 sur 4, leurs noms');
  await photo('code-1-post', '.ipv-posts', 110);

  await p.locator('.ipv-posts [data-ipvphmenu]').click();
  const opts = await p.locator('.ipv-ph-menu .o').count();
  verifier(opts === 7 && await p.locator('.ipv-ph-menu .g').count() === 2, '« Phrases du réseau ▾ » : sept phrases en deux groupes', opts);
  verifier(/Chaud et fait maison/.test(await p.locator('.ipv-ph-menu').innerText()), 'la phrase française dessous, à Halle');
  await photo('code-2-phrases', '.ipv-posts', 110);
  await p.locator('.ipv-ph-menu .o', { hasText: 'Warm en huisgemaakt' }).click();
  await calme();
  verifier(vus.apercu.length === 1 && vus.apercu[0].proposition.phraseSelection === 'Warm en huisgemaakt', 'une phrase choisie : le post est redessiné avec elle', vus.apercu);
  verifier(await val() === 'Warm en huisgemaakt' && !/À valider/.test(await p.locator('.ipv-posts .ipv-ph').innerText()), 'une phrase du réseau : pas de « À valider »');

  const ta = p.locator('.ipv-posts textarea[data-ipvphrase]');
  await ta.fill(''); await ta.type('Lekker warm 2 voor 10 euro');
  verifier(/26 \/ 45/.test(await p.locator('.ipv-posts .ipv-ph .n').innerText()), 'le compte suit la frappe sans redessiner');
  await ta.press('Enter'); await calme();
  verifier(await val() === 'Lekker warm 2 voor 10 euro' && /TF Buddy/.test(await p.locator('.ipv-posts .ia-post').first().innerText()), 'une remise tapée : refusée, dite sous le post, ce qui a été tapé reste dans la case');
  await ta.fill(''); await ta.type('Lekker warm deze winter'); await ta.press('Enter'); await calme();
  verifier(await val() === 'Lekker warm deze winter' && /À valider/.test(await p.locator('.ipv-posts .ipv-ph .n').innerText()), 'une phrase du franchisé : « le post passera À valider »');
  verifier(/^Lekker warm deze winter\n/.test(await p.locator('.ipv-posts .ia-post p.t').first().innerText()), 'la phrase ouvre le texte du post');
  await photo('code-3-libre', '.ipv-posts', 110);

  await p.locator('.ipv-posts [data-ipvphprods]').click();
  verifier(await p.locator('.ipv-ph-choix button').count() === 5 && await p.locator('.ipv-ph-choix button[data-ipvphprod="p1"]').isDisabled(), '« changer » : les produits de la gamme, celui du post fixe');
  await p.locator('.ipv-ph-choix [data-ipvphprod="p4"]').click(); await calme();
  const dernier = vus.apercu[vus.apercu.length - 1].proposition;
  verifier(JSON.stringify(dernier.autres) === '["p2","p3","p4"]' && dernier.phraseSelection === 'Lekker warm deze winter', 'un produit ajouté : trois autres, la phrase gardée', dernier);
  verifier(await p.locator('.ipv-ph-choix [data-ipvphprod="p5"]').isDisabled(), 'quatre produits : on n’en ajoute plus');
  await photo('code-4-produits', '.ipv-posts', 110);

  await p.locator('[data-ipvecran="cal"]').click();
  await p.waitForSelector('[data-ipvjour]', { timeout: 15000 });
  await p.locator(`[data-ipvjour="${jour(3)}"]`).click();
  await p.locator('[data-ipvchoisir]').first().click();
  await p.waitForSelector('.ipv-tiroir .ipv-ph', { timeout: 15000 }); await calme();
  verifier(await p.locator('.ipv-tiroir textarea[data-ipvphrase]').inputValue() === 'Lekker warm deze winter', 'le tiroir du post posé : la même case, la phrase gardée');
  await p.evaluate(() => { const e = document.querySelector('.ipv-tiroir .ipv-ph'); if (e) { e.scrollIntoView({ block: 'center' }); } });
  await photo('code-5-tiroir');
  await p.locator('[data-ipvok]').click();
  await p.locator('[data-ipvprog], button:has-text("Programmer")').first().click().catch(() => {});
  await p.waitForTimeout(800);
  const prog = (vus.programmer[0] || {}).propositions || [];
  verifier(prog.length === 1 && prog[0].phraseSelection === 'Lekker warm deze winter' && prog[0].autres.length === 3, 'la programmation emporte la phrase et les trois autres', vus.programmer);
  verifier(err.length === 0, 'aucune erreur de la page', err);
  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vert');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
