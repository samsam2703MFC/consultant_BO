/* Demande de Sam du 05/12/2026 : « répondre au message doit ouvrir l'onglet message… et ainsi de suite pour tous les agents
 * ai trooper (le bouton doit aller directement vers la fonction désirée) ». L'avant et l'après des boutons des « à faire »
 * des agents (dashboard › Assistant IA › Votre équipe aujourd'hui), et trois arrivées.
 *
 * Le vrai dashboard, au site assemblé du banc, magasin 3 (Gosselies, fictif). L'équipe et les rapports : la réponse que le
 * VRAI code du serveur calcule (fabriquer.php) sur une fausse réponse de Troop et des sources fictives — sur l'arbre
 * d'aujourd'hui pour l'avant, sur l'arbre du prototype pour l'après. Les réclamations : une réponse fictive. L'espace
 * boutique du Marketing (Réseaux sociaux) n'est pas joignable d'ici : son ouverture est retenue (la page demandée est notée),
 * son cadre reste vide. Rien ne part ailleurs qu'à 127.0.0.1 ; toute écriture est refusée.
 *
 *   BASE_TEST=cockpit_test_q4 $SCR/outils/demarrer.sh <arbre> q4 9070 9080             (le site sur 9080)
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <dossier avant> avant     (arbre d'aujourd'hui)
 *   node panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/capturer.cjs avant <dossier avant>
 *   (prototype.diff appliqué, site relancé)
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <dossier apres> apres
 *   node panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/capturer.cjs apres <dossier apres>
 *   node panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/capturer.cjs inventaire <dossier avant> <dossier apres>
 *   node panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/capturer.cjs planches
 */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.SITE || 'http://127.0.0.1:9080';
const METIERS = path.join(__dirname, '../../../../../trooper/public/trooper/metiers');
const [QUAND, DOS] = process.argv.slice(2);
const URL_PAGE = BASE + '/dashboard/?shop=3&vue=assistant&date=2026-12-05';

/* Les réclamations fictives du magasin (GET /fournisseurs/reclamations) : deux en attente, une réglée, une refusée. */
const RECLAMATIONS = { ouvertes: 2, montantOuvert: 58.9, lignes: [
  { id: 31, type: 'produit', idMatiere: 1, statut: 'NEW', le: '2026-11-24', fournisseur: 'Moulins Fictifs', reference: 'Farine T65 · sac de 25 kg', qte: 1, unite: 'sac', motifCode: 'damaged', motif: 'Sac déchiré', montant: 21.4, photos: [], texte: 'Sac déchiré à la livraison.' },
  { id: 33, type: 'produit', idMatiere: 2, statut: 'NEW', le: '2026-12-02', fournisseur: 'Laiterie Exemple', reference: 'Beurre doux · 10 kg', qte: 2, unite: 'kg', motifCode: 'expired', motif: 'Date dépassée', montant: 37.5, photos: [], texte: 'Date limite dépassée.' },
  { id: 28, type: 'produit', idMatiere: 3, statut: 'ACCEPTED', le: '2026-11-12', fournisseur: 'Moulins Fictifs', reference: 'Sucre glace · 5 kg', qte: 1, unite: 'sac', motifCode: 'missing', motif: 'Manquant', montant: 9.8, photos: [], reponse: 'Bonjour, une note de crédit suit.', reponseLe: '2026-11-14' },
  { id: 25, type: 'produit', idMatiere: 4, statut: 'REJECTED', le: '2026-11-03', fournisseur: 'Fruits Démo', reference: 'Framboises surgelées · 2 kg', qte: 1, unite: 'colis', motifCode: 'quality', motif: 'Qualité', montant: 14.2, photos: [], reponse: 'Bonjour, la chaîne du froid a été respectée.', reponseLe: '2026-11-05' },
] };

async function page(b, dos) {
  const ouvertures = [];
  const ctx = await b.newContext({ locale: 'fr-BE', timezoneId: 'Europe/Brussels', viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/dashboard/social/ouvrir') { ouvertures.push(u.searchParams.get('page')); return r.fulfill({ status: 200, json: { url: 'about:blank' } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/assistant/magasin/equipe') { return r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(dos, 'equipe.json')) }); }
    if (pa === '/assistant/magasin/rapport') { const f = path.join(dos, 'rapport-' + u.searchParams.get('agent') + '.json');
      return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(f) }) : r.fulfill({ status: 200, json: { lignes: [], aFaire: [] } }); }
    if (pa === '/fournisseurs/reclamations') { return r.fulfill({ status: 200, json: RECLAMATIONS }); }
    // Le banc n'a pas de clé du modèle : l'assistant y est fermé. Ses questions toutes prêtes viennent du site, ouvertes.
    if (pa === '/assistant/magasin/questions') { const res = await r.fetch(); const j = await res.json(); return r.fulfill({ status: 200, json: Object.assign(j, { actif: true }) }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.ouvertures = ouvertures; p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(URL_PAGE, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
  return p;
}
/** Ouvre le panneau d'un agent et attend ses portraits et son rapport. */
async function agent(p, id) {
  await p.click(`[data-iaagent="${id}"]`); await p.waitForSelector('.ag-d');
  await p.mouse.move(5, 900);
  await p.waitForFunction(() => !/Je lis les chiffres/.test((document.querySelector('.ag-d-k') || {}).innerText || ''), null, { timeout: 30000 }).catch(() => {});
  await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-d img')]; return I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 30000 });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
}
/** Le cadre serré : le panneau de l'agent, du portrait au bas de sa liste « à faire ». */
async function photoAgent(p, nom) {
  const r = await p.evaluate(() => { const d = document.querySelector('.ag-d').getBoundingClientRect(), t = document.querySelector('.ag-d-k table') || document.querySelector('.ag-d-k');
    const tb = t.getBoundingClientRect(), q = document.querySelector('.ag-d-q').getBoundingClientRect();
    return { x: d.x, y: d.y + window.scrollY, width: d.width, height: Math.max(tb.bottom, q.bottom) - d.y + 14 }; });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: r, fullPage: true }); console.log('✓', nom);
}
const boutons = p => p.$$eval('.ag-d [data-agaller]', B => B.map(x => x.textContent.trim() + ' → ' + x.dataset.agaller));

async function captures(quand, dos) {
  const b = await pw.chromium.launch({ args: ['--proxy-server=direct://', '--proxy-bypass-list=*'] });
  const p = await page(b, dos);
  for (const id of ['community-manager', 'controle-qualite', 'recruteur']) {
    await agent(p, id);
    await photoAgent(p, (id === 'community-manager' ? '' : id + '-') + quand);
    console.log('  ', id, '|', (await boutons(p)).join(' ; '));
  }
  // Les arrivées : le bouton 2 et 3 du community manager, le bouton des réclamations du contrôle qualité.
  const arrivees = [['community-manager', 1, 'messages'], ['community-manager', 2, 'commentaires'], ['controle-qualite', 2, 'reclamations']];
  for (const [id, k, nom] of arrivees) {
    await p.goto(URL_PAGE, { waitUntil: 'domcontentloaded' }); await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
    await agent(p, id);
    p.ouvertures.length = 0;
    await p.locator('.ag-d [data-agaller]').nth(k).click();
    await p.waitForTimeout(1500);
    const vue = new URL(p.url()).searchParams.get('vue');
    // Ce que le franchisé voit en arrivant : la fenêtre, à droite du rail, là où la page l'a menée.
    if (vue === 'social') { await p.waitForSelector('.rx-barre', { timeout: 20000 }); await p.waitForTimeout(500); }
    else { await p.waitForSelector('.rc-hist .rc-filtres', { timeout: 20000 }); await p.waitForTimeout(2500); }
    const clip = await p.evaluate(h => { const r = document.getElementById('db-rail'), x = r ? Math.round(r.getBoundingClientRect().right) : 0;
      return { x, y: window.scrollY, width: 1440 - x, height: h }; }, vue === 'social' ? 230 : 640);
    const actif = await p.evaluate(() => { const a = document.querySelector('.rx-barre .on, .rx-barre [aria-current="page"], .rc-filtres .on'); return a ? a.textContent.trim() : '—'; });
    await p.screenshot({ path: path.join(OUT, `arrivee-${nom}-${quand}.png`), clip, fullPage: true });
    console.log(`✓ arrivee-${nom}-${quand} | vue ${vue} | page demandée à l’espace : ${p.ouvertures.join(', ') || '—'} | actif : ${actif} | défilement ${await p.evaluate(() => Math.round(window.scrollY))}`);
  }
  console.log(p.err.length ? 'ERREURS :\n' + p.err.join('\n') : 'aucune erreur de page');
  await b.close();
}

/** Un tableau sobre (l'inventaire), rendu en image. */
async function tableau(b, nom, titre, tete, lignes, largeur) {
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:13px/1.4 system-ui,sans-serif;color:#2b2b2b}
    .b{padding:18px 22px} h2{font-size:15px;margin:0 0 10px;font-weight:650} table{border-collapse:collapse;width:100%}
    th{text-align:left;font-weight:650;color:#6b635b;border-bottom:1px solid #cfc8c0;padding:5px 8px;font-size:12px}
    td{border-bottom:1px solid #ece7e1;padding:5px 8px;vertical-align:top} td.g{color:#8a8178} td.n{color:#2f6b3a} tr.s td{border-top:1px solid #cfc8c0}</style>
    <div class="b" style="width:${largeur - 44}px"><h2>${esc(titre)}</h2><table><tr>${tete.map(t => `<th>${esc(t)}</th>`).join('')}</tr>
    ${lignes.map(l => `<tr>${l.map((c, i) => `<td class="${i === 2 ? 'g' : i === 3 ? 'n' : ''}">${esc(c)}</td>`).join('')}</tr>`).join('')}</table></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}

/** Une planche : des colonnes titrées, une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 28px 28px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:20px;margin:0 0 4px} .q{color:#555;margin:0 0 18px;font-size:14.5px}
    .r{display:flex;gap:22px;margin-bottom:22px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}" style="width:${c.l || r.largeur}px"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  const t = await p.evaluate(() => ({ w: document.body.scrollWidth, h: document.body.scrollHeight }));
  await p.setViewportSize({ width: t.w, height: t.h });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie); await ctx.close();
}

async function planches() {
  const b = await pw.chromium.launch();
  const INV = JSON.parse(fs.readFileSync(path.join(OUT, 'inventaire.json'), 'utf8'));
  await tableau(b, 'inventaire', 'Les boutons des « à faire » des douze agents : où ils mènent aujourd’hui, où ils mèneraient',
    ['Agent', 'À faire', 'Aujourd’hui', 'Proposé : bouton › destination'], INV, 1500);
  await planche(b, { titre: 'Assistant IA · Community manager : chaque bouton mène à sa fonction', question: 'Sam, 05/12/2026 : « répondre au message doit ouvrir l’onglet message… et ainsi de suite pour tous les agents ai trooper »', largeur: 700,
    lignes: [[{ t: 'Aujourd’hui', s: 'deux boutons identiques : la page Réseaux sociaux, sur son premier onglet', f: 'avant.png' }, { t: 'Proposé', s: 'le libellé dit où il va ; le bouton ouvre l’onglet', f: 'apres.png' }],
      [{ t: 'Aujourd’hui · Contrôle qualité', s: '', f: 'controle-qualite-avant.png' }, { t: 'Proposé · Contrôle qualité', s: 'le filtre est posé à l’arrivée', f: 'controle-qualite-apres.png' }],
      [{ t: 'Aujourd’hui · Spécialiste R.H.', s: '', f: 'recruteur-avant.png' }, { t: 'Proposé · Spécialiste R.H.', s: 'Mon équipe › Planning', f: 'recruteur-apres.png' }]] }, 'planche.png');
  await planche(b, { titre: 'Les arrivées : le clic ouvre la fonction', question: '« Répondre aux messages › », « Répondre aux commentaires › » (Community manager), « Voir les réclamations en attente › » (Contrôle qualité)', largeur: 640,
    lignes: [[{ t: 'Aujourd’hui · « Ouvrir les réseaux sociaux »', s: 'premier onglet (Calendrier)', f: 'arrivee-messages-avant.png' }, { t: 'Proposé · « Répondre aux messages »', s: 'Messages privés ouvert', f: 'arrivee-messages-apres.png' }],
      [{ t: 'Aujourd’hui · « Ouvrir les réseaux sociaux »', s: 'premier onglet (Calendrier)', f: 'arrivee-commentaires-avant.png' }, { t: 'Proposé · « Répondre aux commentaires »', s: 'Commentaires ouvert', f: 'arrivee-commentaires-apres.png' }],
      [{ t: 'Aujourd’hui · « Ouvrir les réclamations »', s: 'le filtre « Toutes » : les réglées et refusées mêlées aux ouvertes', f: 'arrivee-reclamations-avant.png' }, { t: 'Proposé · « Voir les réclamations en attente »', s: 'filtre « En attente » posé, la page descend à la liste', f: 'arrivee-reclamations-apres.png' }]] }, 'planche-arrivees.png');
  await b.close();
}

/** Où mène chaque destination `vue[:onglet[:filtre]]`, dit en mots (l'inventaire). */
const OU = {
  ops: 'Opérationnel', 'ops::ko': 'Opérationnel › Contrôles en photo, filtre « Non rendues »',
  taches: 'Tâches, haut de page', 'taches::pas': 'Tâches du jour, filtre « Pas commencées »', 'taches::retours': 'Tâches › les notes sous 4 des 30 jours',
  semaine: 'Semaine', mois: 'Mois', analyse: 'Analyse, l’essentiel (panier en tête)', 'analyse:tous:mois': 'Analyse › Mois › Tous les produits (food cost)',
  equipe: 'Mon équipe › Responsabilités', 'equipe:planning': 'Mon équipe › Planning',
  social: 'Réseaux sociaux › Calendrier', 'social:publier': 'Réseaux sociaux › Créer un post', 'social:messages': 'Réseaux sociaux › Messages privés',
  'social:commentaires': 'Réseaux sociaux › Commentaires', 'social:avis-google': 'Réseaux sociaux › Avis Google',
  actions: 'Plan d’action', stock: 'Stock, dernier filtre choisi', 'stock:stock:sous': 'Stock, filtre « Sous le minimum »',
  production: 'Production, dernière page ouverte', 'production:plan': 'Production › Plan de production',
  reclamation: 'Réclamations, toutes', 'reclamation::att': 'Réclamations, filtre « En attente »',
  cmdfour: 'Commandes fournisseurs, dernier onglet', 'cmdfour:cours': 'Commandes fournisseurs › En cours',
  offres: 'Offres (la bande du suivi en tête)', bureaux: 'Livraison › Bureaux', commandes: 'Commandes, dernière vue', 'commandes::livrer': 'Commandes du jour, filtre « À livrer »',
  formation: 'Formations et suivi', 'formation::41': 'la formation elle-même',
};
const NOMS = { 'controle-qualite': 'Contrôle qualité', 'community-manager': 'Community manager', formateur: 'Formateur', 'specialiste-marketing': 'Spécialiste marketing',
  'assistant-technique': 'Assistant technique', 'animateur-reseau': 'Animateur réseau', acheteur: 'Acheteur', 'responsable-production': 'Responsable production',
  recruteur: 'Spécialiste R.H.', 'assistant-direction': 'Assistant de direction', 'specialiste-vente': 'Spécialiste vente', 'directeur-financier': 'Directeur financier' };
/** L'inventaire, des deux équipes calculées (avant, après) : agent · à faire · aujourd'hui · proposé. */
function inventaire(av, ap) {
  const lire = d => { const E = JSON.parse(fs.readFileSync(path.join(d, 'equipe.json'), 'utf8')), L = [];
    for (const id of Object.keys(NOMS)) { const a = E.agents.find(x => x.id === id) || { aFaire: [] };
      const f = path.join(d, 'rapport-' + id + '.json'), R = fs.existsSync(f) ? JSON.parse(fs.readFileSync(f, 'utf8')) : { aFaire: [], lignes: [] };
      a.aFaire.concat(R.aFaire).forEach(x => L.push([id, x.faire.replace(/\d+\u00a0/g, 'N ').replace(/les \d+ commandes arrivées/, 'les commandes arrivées').replace('N bureau à', 'N bureaux à'), x])); }
    return L; };
  const A = lire(av), P = lire(ap), rows = [], vu = new Set();
  P.forEach(([id, faire, x], i) => { const k = id + faire; if (vu.has(k)) { return; } vu.add(k); const y = A[i] && A[i][0] === id ? A[i][2] : null;
    const avant = y ? `${y.bouton} › ${OU[y.vue] || y.vue}` : '—', apres = `${x.bouton} › ${OU[x.vue] || x.vue}`;
    rows.push([NOMS[id], faire, avant, y && y.vue === x.vue && y.bouton === x.bouton ? 'inchangé' : apres]); });
  // Les règles que les données fictives n'ont pas fait sortir (même code, autre question ou autre cas).
  const EN_PLUS = [
    ['Contrôle qualité', 'Suivre les réclamations ouvertes', 'Ouvrir les réclamations › Réclamations, toutes', 'Voir les réclamations en attente › Réclamations, filtre « En attente »'],
    ['Community manager', 'Répondre aux avis Google, en demander de nouveaux', 'Ouvrir les réseaux sociaux › Réseaux sociaux › Calendrier', 'Répondre aux avis › Réseaux sociaux › Avis Google'],
    ['Community manager', '(une question du Social sans règle écrite)', 'Ouvrir les réseaux sociaux › Réseaux sociaux › Calendrier', 'inchangé (pas de fonction connue)'],
    ['Spécialiste vente', 'Appeler le client · Relancer les offres en cours', 'Ouvrir les offres › Offres (la bande du suivi en tête)', 'inchangé'],
    ['Spécialiste vente', 'Relancer N bureaux pour demain', 'Ouvrir les commandes › Commandes, dernière vue', 'inchangé (pas de filtre « demain »)'],
    ['Tous', '(question ajoutée au back office de Troop : par sa route)', '/taches, /controles, /fournisseurs/reclamations, /centrale/stock, /exploitation/invendus › la page', 'la même fonction que la règle écrite du même sujet'],
  ];
  EN_PLUS.forEach(r => rows.push(r));
  fs.writeFileSync(path.join(OUT, 'inventaire.json'), JSON.stringify(rows, null, 1)); console.log('✓ inventaire.json', rows.length, 'lignes');
}

(QUAND === 'inventaire' ? Promise.resolve(inventaire(DOS, process.argv[4])) : QUAND === 'planches' ? planches() : (QUAND === 'avant' || QUAND === 'apres') && DOS ? captures(QUAND, DOS) : Promise.reject(new Error('usage : capturer.cjs avant|apres <dossier> | planches')))
  .catch(e => { console.error(e); process.exit(1); });
