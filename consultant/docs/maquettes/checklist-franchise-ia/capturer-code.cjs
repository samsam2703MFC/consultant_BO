// La checklist entière, « Corriger via IA », la revue du contrôle qualité : le CODE (18/12/2026, « Coder avec les recos »).
// Trois écrans réels, vérifiés à la souris puis photographiés :
//   code-1-consultant.png  le cockpit, étape 5 : tous les points, « Corriger via IA » (la proposition dans la case), la revue
//                          (photo, score lu, « Pourquoi ? », Corriger via IA, Valider) ;
//   code-2-valide.png      après « Valider » : les commentaires relus, la note validée, « Modifier » ;
//   code-3-franchise.png   le dashboard, Plan d'action › le rapport : la checklist par module, la revue (photo, score, note) ;
//   code-4-mon-suivi.png   la page « Mon suivi » (au lien) : la même checklist, filtre « Écarts », la revue sans photo.
// Le cockpit est ouvert à une adresse fictive (http://cockpit.local/consulant_bo/), ses fichiers lus dans ce dépôt ; la vue de
// l'étape 5 est celle du VRAI code (consultant/docs/maquettes/types-visite/lot3/reel-rapport.php, état « aucune »), à laquelle
// sont ajoutés des commentaires à corriger et la revue. Les POST de la relecture sont simulés et vérifiés (rien n'est écrit,
// l'IA n'est pas appelée). Le dashboard : le site assemblé et la fausse API des vidéos (panel/tools/videos/mock.js).
// Sont des EXEMPLES : Magasin A, Consultant A, les produits, les notes et les commentaires.
//   node consultant/docs/maquettes/checklist-franchise-ia/capturer-code.cjs     (php et Playwright requis ; code 1 si un geste échoue)
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path'), fs = require('fs'), os = require('os');
const ICI = __dirname, DEPOT = path.resolve(ICI, '../../../..');
const PORT = +(process.env.FILM_PORT || 8099);
const LOT3 = path.join(DEPOT, 'consultant/docs/maquettes/types-visite/lot3');

let ko = 0;
const verifie = (nom, cond, detail) => { console.log((cond ? '  ok  ' : '  KO  ') + nom + (!cond && detail ? ' — ' + detail : '')); if (!cond) { ko++; } };
const PNG = Buffer.from(fs.readFileSync(path.join(ICI, 'avant-franchise.png')));

/* ——— La vue de l'étape 5 : le vrai code, puis l'exemple. ——— */
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'ckia-'));
execFileSync('php', [path.join(LOT3, 'reel-rapport.php'), path.join(TMP, 'a.sqlite'), 'init', 'aucune']);
const VUE = JSON.parse(execFileSync('php', [path.join(LOT3, 'reel-rapport.php'), path.join(TMP, 'a.sqlite'), 'vue']).toString());
const COMS = { tartes: 'deux tartes de la veille en vitrine,pas retirer a l ouverture', comptoir_viennoiserie: 'vitrine a moitie vide a 16h' };
VUE.checklist.points.forEach(p => { if (COMS[p.ref]) { p.commentaire = p.commentaireTablette = COMS[p.ref]; } });
VUE.envoi.a = 'Franchisé A'; VUE.delai = { limite: '2026-12-19 10:41', heures: 48, resteH: 24.5, depasse: false };
VUE.qualite = { titre: 'Revue du contrôle qualité', moyenne: 3.7, controles: [
  { id: 7, produit: 'Quiche lorraine', niveau: 'ok', niveauTxt: 'conforme', score: 5, note: 'Cuite le matin même, servie à bonne température.', noteLe: '2026-12-18 09:10:00', notePar: 'Consultant A', photoUrl: '/autocontrole/magasin/photos/7' },
  { id: 8, produit: 'Bûche praliné', niveau: 'mineur', niveauTxt: 'à surveiller', score: 4, note: null, photoUrl: '/autocontrole/magasin/photos/8' },
  { id: 9, produit: 'Tarte aux pommes', niveau: 'majeur', niveauTxt: 'non conforme', score: 2, note: null, photoUrl: '/autocontrole/magasin/photos/9' }] };
const PREP = JSON.parse(execFileSync('php', [path.join(LOT3, 'rapport.php')], { stdio: ['ignore', 'pipe', 'ignore'] }).toString()).preparation;
const CORR = { tartes: 'Deux tartes de la veille en vitrine : pas retirées à l’ouverture.', comptoir_viennoiserie: 'Vitrine à moitié vide à 16 h.', 'q:9': 'La pâte a été abaissée trop fine, faute de temps avant le service de midi.' };

const MIME = { '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.otf': 'font/otf', '.ttf': 'font/ttf' };
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const fichier = rel => { for (const d of SOURCES) { const f = path.join(DEPOT, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };
const json = (r, o, status) => r.fulfill({ status: status || 200, contentType: 'application/json', body: JSON.stringify(o) });
const MOIS = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
const CHARGEMENT = {
  '/meta': { reseau: { nom: '', sousTitre: '' }, utilisateur: { initiales: '', nom: '', role: '' }, aujourdhui: null, dateLabel: '', periodeLabel: '', exercice: 2026,
    moisLabels: MOIS, seuils: { food: 40, labour: 17, overhead: 13.5, royalties: 3, financieres: 2.2, caEtp: 13000 }, contribOuverture: 0, notes: {}, familles: [], reportTypes: [] },
  '/referentiels/leviers': [], '/referentiels/kpis': [], '/referentiels/roles': { source: null, roles: [] }, '/referentiels/email-templates': [],
  '/referentiels/project-templates': [], '/stores': [], '/stores/perf': [], '/stores/budgets': [], '/stores/etp': [], '/targets': [], '/consultants': [],
  '/fournisseurs': [], '/projects': [], '/projects/crm': [], '/people': [], '/journal': [], '/products/scoring': [],
  '/pwa/reports': { base: '', magasins: [], partages: [] },
  '/pwa/tasks': { date: '', dates: [], shops: [], consultants: [], totals: { taches: 0, valides: 0, refuses: 0, aValider: 0, noteMoy: null }, indispo: true },
  '/pwa/compte': { base: '', phone: '', motDePasseDefini: false, configure: false },
  '/erp/compte': { base: '', phone: '', motDePasseDefini: false, configure: false, jetonValide: false },
  '/production/catalogue': [], '/production/groupes': { groupes: [] }, '/production/categories': { categories: [] }, '/production/periodes': { periodes: [] }
};
const TABLEAU = { lu: '2026-12-18 10:00', aujourdhui: '2026-12-18', semaine: { du: '2026-12-14', au: '2026-12-20', decalage: 0 }, consultant: '', consultants: [{ id: 'c1', nom: 'Consultant A', email: null }],
  types: [], delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
  cartes: { preparer: [], tablette: [], adapter: [{ id: 41, court: 'Magasin A', le: '2026-12-17', h: '09:00', delai: VUE.delai }], envoye: [] },
  kpis: { visitesSemaine: 1, aPreparer: 0, surTablette: 0, aAdapter: 1, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
  franchises: [], points: [], corrections: [], nonSignees: [] };

async function cockpit(b) {
  console.log('Le cockpit, étape 5');
  const ctx = await b.newContext({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 2 });
  const POSTS = [];
  let D = JSON.parse(JSON.stringify(VUE));
  await ctx.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/autocontrole\/magasin\/photos\/\d+$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'image/png', body: PNG }); }
    if (/\/api\//.test(u.pathname)) {
      const corps = r.request().postDataJSON ? (() => { try { return r.request().postDataJSON(); } catch (e) { return null; } })() : null;
      const mr = /\/suivi\/rapport\/41\/(corriger|commentaires|qualite)$/.exec(u.pathname);
      if (m === 'POST' && mr) {
        POSTS.push([mr[1], corps]);
        if (mr[1] === 'corriger') { const t = {}; Object.keys(corps.textes).forEach(k => { t[k] = CORR[k] || corps.textes[k]; }); return json(r, { ok: true, textes: t, changes: Object.keys(t).filter(k => t[k] !== corps.textes[k]).length, modele: 'exemple' }); }
        D = JSON.parse(JSON.stringify(D));
        if (mr[1] === 'commentaires') { D.checklist.points.forEach(p => { if (corps.commentaires[p.ref] != null) { p.commentaire = corps.commentaires[p.ref]; p.corrige = true; } }); }
        if (mr[1] === 'qualite') { D.qualite.controles.forEach(k => { if (k.id === corps.controle) { k.note = corps.texte || null; k.notePar = 'Cockpit'; } }); }
        return json(r, Object.assign({ ok: true }, D));
      }
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (/\/suivi\/tableau$/.test(u.pathname)) { return json(r, TABLEAU); }
      if (/\/suivi\/preparation$/.test(u.pathname)) { return json(r, PREP); }
      if (/\/suivi\/rapport$/.test(u.pathname)) { return json(r, D); }
      if (/\/auth\/status$/.test(u.pathname)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi$/.test(u.pathname)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      const vide = CHARGEMENT[u.pathname.replace(/^.*\/api\/cockpit/, '')];
      return json(r, vide !== undefined ? vide : (/s$/.test(u.pathname) ? [] : {}));
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);' }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await ctx.newPage();
  const erreurs = []; p.on('pageerror', e => { erreurs.push(e.message); console.log('pageerror:', e.message); });
  await p.goto('http://cockpit.local/consulant_bo/#/franchises');
  await p.waitForFunction(() => /Adapter le rapport/.test(document.body.textContent), null, { timeout: 30000 });
  await p.evaluate(() => [...document.querySelectorAll('tr.clic')].find(x => /Adapter le rapport/.test(x.textContent)).click());
  await p.waitForSelector('.sva-rap', { timeout: 30000 }); await p.waitForTimeout(500);
  // Toute la hauteur : le cockpit défile dans un conteneur, la page s'agrandit le temps de la capture.
  const plein = async f => { await p.waitForTimeout(300);
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, ...[...document.querySelectorAll('*')].filter(e => /(auto|scroll)/.test(getComputedStyle(e).overflowY)).map(e => e.scrollHeight + e.getBoundingClientRect().top)));
    const v = p.viewportSize(); if (h > v.height) { await p.setViewportSize({ width: v.width, height: Math.min(Math.ceil(h) + 20, 8000) }); await p.waitForTimeout(300); }
    await p.screenshot({ path: path.join(ICI, f), fullPage: true }); await p.setViewportSize(v); };
  const carte = titre => p.evaluate(t => { const c = [...document.querySelectorAll('.sva-rap .mko-carte')].find(x => x.querySelector('.mko-lab') && x.querySelector('.mko-lab').textContent === t); return c ? c.innerText : null; }, titre);
  const clic = (titre, re) => p.evaluate(({ t, re }) => { const c = [...document.querySelectorAll('.sva-rap .mko-carte')].find(x => x.querySelector('.mko-lab') && x.querySelector('.mko-lab').textContent === t);
    const b = c && [...c.querySelectorAll('button')].find(x => new RegExp(re).test(x.textContent.trim()) && !x.disabled); if (!b) { throw new Error('bouton introuvable : ' + re); } b.click(); }, { t: titre, re });
  const ck = await carte('La checklist');
  verifie('la checklist liste tous les points (7), par module', ck && ['Pain blanc', 'Croissants', 'Frigo vitrine', 'Façade', 'Étiquettes', 'PRODUIT', 'PLANOGRAMME'].every(s => ck.includes(s)), ck);
  verifie('… la réponse de chaque point (Conforme, Écart)', ck && /Conforme/.test(ck) && /Écart/.test(ck));
  const rq = await carte('Revue du contrôle qualité');
  verifie('la revue : le score de chaque produit, la moyenne, « Pourquoi ? »', rq && /5 \/ 5/.test(rq) && /4 \/ 5/.test(rq) && /2 \/ 5/.test(rq) && /Pourquoi \? La réponse du franchisé/.test(rq), rq);
  verifie('… la note déjà validée : « · validée », « Modifier »', rq && /Cuite le matin même[^]*· validée[^]*Modifier/.test(rq), rq);
  verifie('… les photos chargées', await p.evaluate(() => [...document.querySelectorAll('.sv-rq img')].filter(i => i.complete && i.naturalWidth > 0).length) === 3);
  verifie('aucune pastille dans les deux cartes', await p.evaluate(() => !document.querySelector('.sv-rq .gc-pill, .sv-ck .gc-pill, .sv-ck .gc-st')));

  await clic('La checklist', '^Corriger via IA$'); await p.waitForTimeout(500);
  const pc = POSTS.find(x => x[0] === 'corriger');
  verifie('« Corriger via IA » envoie les commentaires non vides, rien d’autre', pc && Object.keys(pc[1].textes).sort().join(',') === 'comptoir_viennoiserie,tartes', JSON.stringify(pc));
  verifie('… deux propositions, dans des cases, « corrigé par l’IA »', await p.evaluate(() => document.querySelectorAll('.sv-ck textarea').length) === 2 && /corrigé par l’IA/.test(await carte('La checklist')));
  await p.evaluate(() => { const t = document.querySelectorAll('.sv-ck textarea')[1]; t.value = 'La vitrine des viennoiseries était à moitié vide à 16 h.'; t.dispatchEvent(new Event('input', { bubbles: true })); });
  // La note du franchisé pour la tarte (2 / 5) : écrite, corrigée.
  await p.evaluate(() => { const t = document.querySelectorAll('.sv-rq textarea')[1]; t.value = 'pate trop fine, pas le temps avant midi'; t.dispatchEvent(new Event('input', { bubbles: true })); });
  await p.evaluate(() => { const r = document.querySelectorAll('.sv-rq')[2]; [...r.querySelectorAll('button')].find(b => /Corriger via IA/.test(b.textContent)).click(); });
  await p.waitForTimeout(500);
  verifie('« Corriger via IA » de la revue : la note corrigée dans la case', await p.evaluate(() => document.querySelectorAll('.sv-rq textarea')[1].value) === CORR['q:9']);
  verifie('… rien n’est écrit avant « Valider »', !POSTS.some(x => x[0] !== 'corriger'));
  await plein('code-1-consultant.png');

  await clic('La checklist', '^Valider$'); await p.waitForTimeout(500);
  const pv = POSTS.find(x => x[0] === 'commentaires');
  verifie('« Valider » la checklist : les commentaires relus, le corrigé à la main aussi', pv && pv[1].commentaires.tartes === CORR.tartes && pv[1].commentaires.comptoir_viennoiserie === 'La vitrine des viennoiseries était à moitié vide à 16 h.' && pv[1].qui === 'Cockpit', JSON.stringify(pv));
  verifie('… les cases fermées, « relu »', await p.evaluate(() => document.querySelectorAll('.sv-ck textarea').length) === 0 && /relu/.test(await carte('La checklist')));
  await p.evaluate(() => { const r = document.querySelectorAll('.sv-rq')[2]; [...r.querySelectorAll('button')].find(b => /^Valider$/.test(b.textContent.trim())).click(); });
  await p.waitForTimeout(500);
  const pq = POSTS.find(x => x[0] === 'qualite');
  verifie('« Valider » la note : le contrôle, le texte corrigé', pq && pq[1].controle === 9 && pq[1].texte === CORR['q:9'], JSON.stringify(pq));
  verifie('… « · validée » sous la tarte, le score inchangé', /La pâte a été abaissée trop fine[^]*· validée/.test(await carte('Revue du contrôle qualité')) && /2 \/ 5/.test(await carte('Revue du contrôle qualité')));
  await plein('code-2-valide.png');
  verifie('aucune erreur dans la page du cockpit', erreurs.length === 0, erreurs.join(' | '));
  await ctx.close();
}

/* ——— Le côté franchisé : la vue de suRapportFranchiseVue (exemple). ——— */
const pt = (libelle, etat, x) => Object.assign({ libelle, etat, note: null, valeur: null, reponse: '', commentaire: '', ecart: etat === 'ko' }, x || {});
const CK = { ok: 4, total: 7, modules: [
  { nom: 'Produit', ok: 2, total: 3, ecarts: 1, points: [pt('Pain blanc — tête, croûte, cuisson', 'ok'), pt('Croissants — feuilletage, température', 'ok'),
    pt('Tartes — aspect, fraîcheur', 'ko', { commentaire: CORR.tartes })] },
  { nom: 'Hygiène', ok: 1, total: 1, ecarts: 0, points: [pt('Frigo vitrine ≤ 4 °C (photo du thermomètre)', 'ok', { reponse: '3 °C' })] },
  { nom: 'Visuel', ok: 1, total: 1, ecarts: 0, points: [pt('Façade, enseigne, vitrine', 'ok')] },
  { nom: 'Planogramme', ok: 0, total: 2, ecarts: 2, points: [pt('Comptoir viennoiserie', 'ko', { commentaire: 'La vitrine des viennoiseries était à moitié vide à 16 h.' }), pt('Étiquettes et prix conformes au référentiel', 'ko', { reponse: 'Non' })] }] };
const QF = { titre: 'Revue du contrôle qualité', moyenne: 3.7, controles: VUE.qualite.controles.map(k => Object.assign({}, k, { note: k.id === 9 ? CORR['q:9'] : k.id === 8 ? 'Le praliné a été poché la veille, comme la fiche le permet.' : k.note })) };

async function dashboard(b) {
  console.log('Le dashboard, Plan d’action');
  const { DEMO, nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock.js'));
  const filMock = require(path.join(DEPOT, 'panel/tools/videos/mocks/31_plan_fil.js'));
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/api/cockpit/dashboard/assistance/demandes**', r => r.fulfill({ json: { demandes: [] } }));
  await ctx.route('**/api/cockpit/dashboard/plan-action/lu', r => r.fulfill({ json: { ok: true } }));
  await ctx.route('**/api/cockpit/autocontrole/magasin/photos/*', r => r.fulfill({ status: 200, contentType: 'image/png', body: PNG }));
  await ctx.route('**/api/cockpit/dashboard/plan-action/fil**', r => {
    const j = JSON.parse(JSON.stringify(filMock('GET', '/dashboard/plan-action/fil', new URLSearchParams())));
    Object.assign(j.visites[0], { checklist: CK, qualite: QF, evaluation: null, outils: null, photos: [] });
    return r.fulfill({ json: j });
  });
  const p = await ctx.newPage();
  const erreurs = []; p.on('pageerror', e => erreurs.push(e.message));
  await p.goto('http://127.0.0.1:' + PORT + '/dashboard/?shop=' + DEMO.shop + '&vue=actions');
  await p.waitForSelector('.paf-module .paf-e', { timeout: 15000 }); await p.waitForTimeout(600);
  // Le toast « Nouveau » des vidéos (la fausse API du film) n'est pas l'objet de la capture (comme plan-action-fil).
  await p.evaluate(() => document.querySelectorAll('[data-tu="tard"]').forEach(b => { const a = b.closest('.tu-a') || b.parentElement.parentElement; a.remove(); }));
  verifie('l’en-tête du rapport : « contrôle qualité 3,7 / 5 »', /Checklist 4 \/ 7 · contrôle qualité 3,7 \/ 5/.test(await p.textContent('.paf-module')));
  await p.click('[data-paf="lire"][data-v="11"]'); await p.waitForSelector('.paf-rap');
  const t = await p.textContent('.paf-rap');
  verifie('la case « Contrôle qualité » : 3,7 / 5, moyenne de 3 produits', /Contrôle qualité3,7 \/ 5moyenne de 3 produits/.test(t), t.slice(0, 400));
  verifie('la checklist : « Checklist · 4 / 7 conformes », les filtres', t.includes('Checklist · 4 / 7 conformes') && await p.$$eval('[data-paf="ckfiltre"]', l => l.length) === 3);
  verifie('les modules avec écart ouverts, les autres repliés', await p.$$eval('.paf-ckm', l => l.map(b => b.getAttribute('aria-expanded')).join(',')) === 'true,false,false,true');
  verifie('chaque point : sa réponse lue (« 3 °C » est replié, « Non » se lit)', t.includes('Non') && !t.includes('3 °C') && t.includes(CORR.tartes));
  verifie('la revue : « Revue du contrôle qualité · 3,7 / 5 », 3 photos, les notes', t.includes('Revue du contrôle qualité · 3,7 / 5') && t.includes(CORR['q:9'])
    && await p.$$eval('.paf-rq img', l => l.filter(i => i.complete && i.naturalWidth > 0).length) === 3);
  verifie('… ni nom de produit ni écart dans la revue', !(await p.$$eval('.paf-rq', l => l.map(e => e.textContent).join(' '))).includes('Quiche'));
  await p.locator('.paf-rap h4', { hasText: 'Checklist' }).scrollIntoViewIfNeeded();
  await p.screenshot({ path: path.join(ICI, 'code-3-franchise.png'), fullPage: true });
  await p.click('[data-paf="ckfiltre"][data-v="11:ecarts"]'); await p.waitForTimeout(200);
  verifie('« Écarts » : les 3 écarts seuls, modules ouverts', await p.$$eval('.paf-rap .paf-ckm', l => l.length) === 2 && !(await p.textContent('.paf-rap')).includes('Pain blanc'));
  await p.click('[data-paf="ckmod"][data-v="11:0"]'); await p.waitForTimeout(200);
  verifie('… un module se replie d’un clic', !(await p.textContent('.paf-rap')).includes(CORR.tartes));
  verifie('aucune erreur dans le dashboard', erreurs.length === 0, erreurs.join(' | '));
  await ctx.close();
}

async function monSuivi(b) {
  console.log('Mon suivi');
  const ctx = await b.newContext({ viewport: { width: 760, height: 1000 }, deviceScaleFactor: 2 });
  const D = { magasin: { court: 'Magasin A' }, langue: 'fr', lu: '2026-12-18 10:00:00', voit: { rapports: true }, points: [], rapports: [
    { id: 41, le: '2026-12-17', type: 'Régulière', consultant: 'Consultant A', phrase: 'Une vitrine à tenir l’après-midi.', positif: 'Pain blanc régulier.', diagnostic: '', reco: '', causes: [], points: [],
      photos: [], evaluation: null, outils: null, ancien: false, luLe: '2026-12-18 08:00:00', checklist: CK, qualite: QF }] };
  await ctx.route('**/*', r => {
    const u = new URL(r.request().url());
    if (u.host !== 'suivi.local') { return r.abort(); }
    // La garde (18/12/2026) n'est pas l'objet du banc : la connexion des magasins n'est pas exigée.
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: 'window.ACCES = null; window.ACCES_PRET = Promise.resolve(null);' }); }
    if (/\/api\/cockpit\/suivi\/franchise$/.test(u.pathname)) { return json(r, D); }
    if (/\/api\//.test(u.pathname)) { return json(r, { ok: true }); }
    const f = fichier(u.pathname.replace(/^\//, '').replace(/\/$/, '/index.html'));
    if (!f) { return r.fulfill({ status: 404, body: '' }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await ctx.newPage();
  const erreurs = []; p.on('pageerror', e => erreurs.push(e.message));
  await p.goto('http://suivi.local/suivi/?shop=1&jeton=exemple');
  await p.waitForSelector('.fr-rap'); await p.evaluate(() => { document.querySelector('.fr-rap').open = true; });
  const t = await p.textContent('.fr-rap');
  verifie('la checklist : « La checklist · 4 / 7 points conformes », Écarts · 3', t.includes('La checklist · 4 / 7 points conformes') && t.includes('Écarts · 3'));
  verifie('la revue : 3,7 / 5, le score et la note, pas de photo', t.includes('Revue du contrôle qualité · 3,7 / 5') && t.includes(CORR['q:9']) && await p.$('.fr-rap img') === null);
  await p.click('[data-ckf="ecarts"]'); await p.waitForTimeout(200);
  verifie('« Écarts » : les points conformes cachés, sans relire la page', await p.evaluate(() => [...document.querySelectorAll('.fr-ckp')].filter(e => e.offsetParent).length) === 3
    && await p.evaluate(() => document.querySelector('.fr-rap').open));
  await p.screenshot({ path: path.join(ICI, 'code-4-mon-suivi.png'), fullPage: true });
  verifie('aucune erreur dans « Mon suivi »', erreurs.length === 0, erreurs.join(' | '));
  await ctx.close();
}

async function serveur() {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'ckia-site-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { const r = await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); if (r.ok) { return php; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  php.kill(); throw new Error('serveur local muet sur ' + PORT);
}

(async () => {
  const php = await serveur();
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  try { await cockpit(b); await dashboard(b); await monSuivi(b); } finally { await b.close(); php.kill(); fs.rmSync(TMP, { recursive: true, force: true }); }
  console.log(ko ? `\n${ko} en échec` : '\ntout est bon');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
