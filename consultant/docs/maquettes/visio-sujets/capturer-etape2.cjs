// Visio : l'étape 2 de « Créer une visite » telle qu'elle est codée (18/12/2026) — code-0-etape2.png, à comparer à apres-1.png ;
// code-6-consultant-liste.png et code-7-consultant-ajoute.png : « + Un consultant », la liste ouverte puis le consultant ajouté.
// TOUT EST LOCAL (comme types-visite/lot2/reel.js) : le cockpit ouvert à une adresse fictive (http://cockpit.local/consulant_bo/)
// dont chaque fichier est lu dans ce dépôt, la garde doublée, toute autre adresse refusée ; l'API simulée.
// Les gestes : Créer une visite › Magasin A › Visio, un lien ; les participants lus (franchisé, copie, consultant de la visite) ;
// un invité ajouté ; un consultant ajouté de la liste (« + Un consultant », 18/12/2026) ; un sujet décoché ; le consultant changé (sa ligne change, l'invité reste) ; « Créer la visite… » :
// POST /visites en visio, puis PUT /visites/{id}/visio avec les participants et les sujets. Code 1 si une vérification échoue.
// Sont des EXEMPLES : Magasin A, Consultant A et B, Franchisé A, les demandes, les adresses.
//   node consultant/docs/maquettes/visio-sujets/capturer-etape2.cjs
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const ICI = __dirname, R = path.resolve(ICI, '../../../..');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(R, 'consultant/docs/maquettes/types-visite/defauts.php')]).toString());
const TYPES = DEF.types.map(t => Object.assign({}, t, t.code === 'reguliere' ? { mode: 'au_choix' } : {}));
const CADRE = { mois: '2026-12', types: TYPES, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard };
const COURTS = TYPES.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique, annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto, points: t.points }));
const franchise = (id, court) => ({ id: String(id), court, feu: 'vert', motifs: [], due: null, responsable: 'Consultant A', responsableId: 'c1', langue: 'fr', langueNom: 'Français',
  derniere: { id: id * 10, le: '2026-11-18', typeNom: 'Régulière', checklist: { ok: 20, total: 23 } }, rapport: null,
  points: { n: 0, p0: 0, attente: 0, retard: 0, escalade: 0 }, prochaine: null, cadre: { faites: 1, attendu: 1, planifiees: 0 }, scoring: null });
const TABLEAU = { lu: '2026-12-18 10:00', aujourdhui: '2026-12-18', semaine: { du: '2026-12-14', au: '2026-12-20', decalage: 0 }, consultant: '',
  consultants: [{ id: 'c1', nom: 'Consultant A', email: 'consultant-a@example.test' }, { id: 'c2', nom: 'Consultant B', email: 'consultant-b@example.test' },
    { id: 'c3', nom: 'Consultant C', email: 'consultant-c@example.test' }, { id: 'c4', nom: 'Consultant D', email: '' }], types: COURTS,
  delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 }, cartes: { preparer: [], tablette: [], adapter: [], envoye: [] },
  kpis: { visitesSemaine: 0, aPreparer: 0, surTablette: 0, aAdapter: 0, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
  franchises: [franchise(1, 'Magasin A'), franchise(2, 'Magasin B')], points: [], corrections: [], nonSignees: [] };
const PREPARER = c => ({ magasin: { id: '1', court: 'Magasin A' },
  participants: [{ email: 'franchise-a@example.test', nom: 'Franchisé A', role: 'franchise', roleNom: 'Franchisé', vient: 'Qui fait quoi', envoyeLe: null },
    { email: 'responsable-b@example.test', nom: 'Responsable B', role: 'copie', roleNom: 'En copie', vient: 'Qui fait quoi · copie', envoyeLe: null }]
    .concat(c ? [{ email: c === 'c2' ? 'consultant-b@example.test' : 'consultant-a@example.test', nom: c === 'c2' ? 'Consultant B' : 'Consultant A', role: 'consultant', roleNom: 'Consultant', vient: 'la visite', envoyeLe: null }] : []),
  sujets: [
    { id: 101, ref: '20261012-FB2E3', domaine: 'application', domaineNom: 'Application', titre: 'Prix du brookie à la part', statut: 'NEW', statutNom: 'Nouvelle', age: 67, coche: true, source: 'helpdesk' },
    { id: 102, ref: '20260915-F6D8F', domaine: 'reseaux', domaineNom: 'Réseaux sociaux', titre: 'Quiches et tartes grand format', statut: 'IN_PROGRESS', statutNom: 'En cours', age: 94, coche: true, source: 'helpdesk' },
    { id: 103, ref: '20260901-D392D', domaine: 'reseaux', domaineNom: 'Réseaux sociaux', titre: 'Post « limite viennoiseries »', statut: 'NEW', statutNom: 'Nouvelle', age: 108, coche: true, source: 'helpdesk' }],
  domaines: { application: 'Application', reseaux: 'Réseaux sociaux', autre: 'Autre' }, roles: {}, odjEnvoye: null, erreur: null });
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(o) });
const MIME = { '.html': 'text/html', '.js': 'application/javascript', '.mjs': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.webmanifest': 'application/manifest+json' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };
let ko = 0;
const verifie = (nom, cond, detail) => { console.log((cond ? '  ok  ' : '  KO  ') + nom + (!cond && detail ? ' — ' + detail : '')); if (!cond) { ko++; } };

(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const ecrits = [];
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      const p = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (m !== 'GET') {
        ecrits.push([m, p, r.request().postDataJSON()]);
        if (m === 'POST' && p === '/visites') { return json(r, { ok: true, visite: { id: 77 }, suite: {} }); }
        return json(r, { ok: true });
      }
      if (p === '/visio/preparer') { return json(r, PREPARER(u.searchParams.get('consultant'))); }
      if (/\/visites\/cadre$/.test(p)) { return json(r, CADRE); }
      if (/\/suivi\/tableau$/.test(p)) { return json(r, TABLEAU); }
      if (/\/auth\/status$/.test(p)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi$/.test(p)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      // Le cockpit en ligne (source « api ») : sans /meta, il passe hors ligne et n'écrit rien. Les autres lectures : vides.
      if (p === '/meta') { return json(r, { aujourdhui: '2026-12-18', moisLabels: ['jan', 'fév', 'mar', 'avr', 'mai', 'juin', 'juil', 'août', 'sep', 'oct', 'nov', 'déc'], exercice: 2026 }); }
      return json(r, []);
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  const clic = re => p.evaluate(s => { const e = [...document.querySelectorAll('button,a')].find(x => new RegExp(s, 'i').test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  await p.waitForFunction(() => [...document.querySelectorAll('button,a')].some(e => /Créer une visite/i.test(e.textContent)), null, { timeout: 30000 });
  await clic('Créer une visite'); await p.waitForTimeout(500);
  await clic('Magasin A'); await p.waitForTimeout(600);
  await clic('^Visio'); await p.waitForTimeout(400);
  const lien = await p.$('input[placeholder*="http" i], input[type="url"]');
  if (lien) { await lien.fill('https://meet.example.test/abc-defg-hij'); }
  await p.waitForSelector('.svv-tab', { timeout: 15000 });
  const lignes = () => p.$$eval('.svv-tab', t => [...t[0].querySelectorAll('tbody tr:not(.svv-ajout)')].map(x => x.textContent.replace(/\s+/g, ' ').trim()));
  let L = await lignes();
  verifie('étape 2 : les participants lus (franchisé, copie, consultant de la visite)', L.length === 3 && /Franchisé A/.test(L[0]) && /Consultant A.*la visite/.test(L[2]), JSON.stringify(L));
  verifie('étape 2 : les trois demandes du helpdesk, cochées', await p.locator('.svv-tab .sva-cb.on').count() === 3);
  await p.fill('.svv-ajout input[placeholder="Nom"]', 'Manager A');
  await p.fill('.svv-ajout input[type="email"]', 'manager-a@example.test');
  await p.click('.svv-ajout button');
  await p.waitForTimeout(300);
  // Les participants seuls (titre et tableau) : la liste ouverte, puis le consultant ajouté.
  const capPart = async nom => { await p.$eval('.svv-tabw', e => e.scrollIntoView({ block: 'center' })); await p.waitForTimeout(150);
    const bx = await p.evaluate(() => { const t = document.querySelector('.svv-tabw'), h = t.previousElementSibling, a = h.getBoundingClientRect(), z = t.getBoundingClientRect();
      return { x: z.left - 8, y: a.top - 8, width: z.width + 16, height: z.bottom - a.top + 16 }; });
    await p.screenshot({ path: path.join(ICI, nom + '.png'), clip: bx }); };
  await p.$eval('.svv-cons select', s => { s.size = 3; s.style.height = 'auto'; });
  await capPart('code-6-consultant-liste');
  await p.$eval('.svv-cons select', s => { s.size = 0; s.style.height = ''; });
  const choix = await p.$$eval('.svv-cons select option', o => o.map(x => x.textContent.trim()));
  verifie('« + Un consultant » : les consultants à adresse, pas celui déjà là', JSON.stringify(choix) === JSON.stringify(['+ Un consultant', 'Consultant B', 'Consultant C']), JSON.stringify(choix));
  await p.selectOption('.svv-cons select', 'c3');
  await p.waitForTimeout(300);
  L = await lignes();
  await capPart('code-7-consultant-ajoute');
  verifie('« + Un consultant » : Consultant C ajouté, rôle Consultant, son adresse', L.some(x => /Consultant C.*Consultant.*consultant-c@example\.test.*ajouté/.test(x)), JSON.stringify(L));
  await p.evaluate(() => [...document.querySelectorAll('.svv-tab tr.clic')].find(e => /limite viennoiseries/.test(e.textContent)).click());
  await p.waitForTimeout(300);
  verifie('étape 2 : la fiche dit les 5 participants', /Les 5 participants, par courriel/.test(await p.textContent('body')));
  await p.screenshot({ path: path.join(ICI, 'code-0-etape2.png'), fullPage: true });
  // Le consultant changé : sa ligne change, l'invité ajouté reste.
  await p.evaluate(() => { const s = [...document.querySelectorAll('select')].find(x => !x.closest('.svv-cons') && [...x.options].some(o => o.value === 'c2')); s.value = 'c2'; s.dispatchEvent(new Event('change', { bubbles: true })); s.dispatchEvent(new Event('input', { bubbles: true })); });
  await p.waitForTimeout(600);
  L = await lignes();
  verifie('étape 2 : le consultant changé, l’invité ajouté reste', L.some(x => /Consultant B.*la visite/.test(x)) && !L.some(x => /Consultant A/.test(x)) && L.some(x => /Manager A/.test(x)), JSON.stringify(L));
  await p.click('button:has-text("Créer la visite et préparer le dossier")');
  await p.waitForTimeout(1200);
  const post = (ecrits.find(e => e[0] === 'POST' && e[1] === '/visites') || [])[2] || {};
  const put = (ecrits.find(e => e[0] === 'PUT' && e[1] === '/visites/77/visio') || [])[2] || null;
  verifie('création : POST /visites en visio, avec le lien', post.mode === 'visio' && /meet\.example\.test/.test(post.visio_lien || ''), JSON.stringify(post));
  verifie('création : PUT /visites/77/visio, 5 participants, le sujet décoché', put && put.participants.length === 5 && put.participants.some(x => x.email === 'manager-a@example.test')
    && put.participants.some(x => x.email === 'consultant-c@example.test' && x.role === 'consultant')
    && put.participants.some(x => x.email === 'consultant-b@example.test') && put.sujets.find(s => s.id === 103).coche === false && put.sujets.filter(s => s.coche).length === 2, JSON.stringify(put));
  verifie('aucune erreur de script', !err.length, err.join(' | '));
  await b.close();
  console.log(ko ? ko + ' vérification(s) en échec' : 'toutes les vérifications passent');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
