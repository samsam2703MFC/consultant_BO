/* Assistant des types de visite : captures RÉELLES des écrans codés et VÉRIFICATIONS du geste, à comparer aux maquettes validées
 * (generer.js : apres-type.png, apres-checklist.png). Une vérification ratée arrête le script (code 1).
 * TOUT EST LOCAL, comme ../lot2/reel.js dont l'environnement est repris : aucune requête ne quitte la machine. Le cockpit est ouvert à
 * une adresse fictive (http://cockpit.local/consulant_bo/) dont chaque fichier est lu dans ce dépôt, comme le site assemblé
 * (shared/bin/assembler_public.php : le premier dossier public des domaines qui a le fichier) ; la garde (garde.js) est doublée ;
 * toute autre adresse est refusée. L'API est simulée, ses réponses ont la forme exacte du contrat (shared/docs/contrat-api.md) :
 *   GET /visites/cadre, /visites/controles, /visites/taches-tfb — comme ../lot2/reel.js ;
 *   GET /visites/checklists-tfb?q=            — {checklists: [{checklist, nom, taches, quand}], q} ; 424 {error} quand TF Buddy refuse ;
 *   GET /visites/checklists-tfb/{id}/taches   — {checklist, nom, taches: [{tache, nom, nomNl, actif, photoRequise, sousCategorie,
 *                                                frequence, magasin, dejaDans, photo, reponse, introuvable}], type} ; 424, 404 ;
 *   toute écriture rend {ok: true} — et le geste n'en fait aucune (vérifié).
 * Sont des EXEMPLES : les numéros TF Buddy (checklists 501 et 502, tâches 3919…, 4806…), la checklist « 1.4.01 · Fermeture du
 * magasin » et ses tâches (une en pause, une introuvable), l'heure « quand », les magasins et le consultant. Réelle : la checklist
 * « 1.2.03 · Période de Fêtes » et ses trois tâches (consultant/bin/checklist_periode_fetes.php).
 * Le geste : Types de visite › Régulière ; « Ajouter » › « Une checklist TF Buddy » ; « fêtes » tapé ; la checklist ouverte ;
 * « Ajouter 3 tâches au type » ; la même checklist reprise une 2e fois ; « fermeture » (en pause, introuvable, déjà dans le type) ;
 * TF Buddy qui refuse (424) la liste, puis les tâches.
 * Lancer : node consultant/docs/maquettes/types-visite/assistant/reel.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());
const norme = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
const photoDe = p => p.photo ? (p.photoExigee ? 'obligatoire' : 'facultative') : 'aucune';

// Les tâches TF Buddy des contrôles : une par référence, numérotées dans l'ordre (comme ../lot2/reel.js).
const FIXES = DEF.types.filter(t => !t.dynamique);
const ID = {}, TACHE = {}, MODNOM = {};
let suivant = 4806;
FIXES.forEach(t => t.checklist.forEach(m => { if (!MODNOM[m.id]) { MODNOM[m.id] = m.nom; }
  m.points.forEach(p => { if (ID[p.ref]) { return; } ID[p.ref] = suivant++;
    TACHE[ID[p.ref]] = { tache: ID[p.ref], ref: p.ref, nom: p.libelle, nomNl: p.libelle_nl || null, module: m.id, moduleNom: null, magasin: false,
      photo: photoDe(p), photoRequise: false, reponse: p.type, choix: p.choix || [], min: null, max: null, unite: null, score: p.score, poids: p.poids || 1,
      types: [], introuvable: false }; }); }));
Object.values(TACHE).forEach(c => { c.moduleNom = MODNOM[c.module] || c.module; });
const point = (c) => Object.assign({ ref: c.ref, libelle: c.nom, photo: c.photo !== 'aucune', pct: c.reponse === 'pct', type: c.reponse, score: c.reponse !== 'aucune' && c.reponse !== 'texte' && c.score, poids: c.poids },
  c.nomNl ? { libelle_nl: c.nomNl } : {}, { photoExigee: c.photo === 'obligatoire', tfb: c.tache, introuvable: c.introuvable });
let cl = 212;
const TYPES = DEF.types.map(t => {
  const o = Object.assign({}, t, t.code === 'reguliere' ? { mode: 'au_choix' } : {});
  if (t.dynamique) { return Object.assign(o, { tfbChecklistId: null, formulaire: [] }); }
  o.formulaire = []; o.tfbChecklistId = cl++;
  o.checklist = t.checklist.map(m => ({ id: m.id, nom: m.nom, nom_nl: m.nom_nl, points: m.points.map(p => { const c = TACHE[ID[p.ref]];
    o.formulaire.push({ tache: c.tache, module: m.id, nom: c.nom }); if (!c.types.includes(t.nom)) { c.types.push(t.nom); } return point(c); }) }));
  return o;
});
const REG = TYPES.find(t => t.code === 'reguliere');
const CADRE = { mois: '2026-12', types: TYPES, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard };
// Les contrôles gardés par le cockpit : les tâches de visite seulement (les tâches du magasin ci-dessous n'ont jamais servi en visite).
const CONTROLES = { controles: Object.values(TACHE), lu: '2026-12-10 07:00:00' };
const CATALOGUE = Object.values(TACHE).map(c => ({ tache: c.tache, nom: c.nom, nomNl: c.nomNl, actif: true, photoRequise: false, sousCategorie: c.moduleNom, frequence: null, magasin: false }));
const chercher = u => { const q = u.searchParams.get('q') || '', code = u.searchParams.get('type') || '', t = TYPES.find(x => x.code === code) || null;
  const dans = {}; (t ? t.formulaire : []).forEach(l => { dans[l.tache] = l.module; });
  const taches = CATALOGUE.filter(c => !norme(q) || norme(c.nom).includes(norme(q))).slice(0, 20).map(c => Object.assign({}, c, { dejaDans: dans[c.tache] || null }));
  return { taches, q, type: t ? code : null }; };

// Les tâches du magasin dans TF Buddy, et les checklists qui les portent. 3931 est en pause, 3932 n'est plus chez TF Buddy ; la
// checklist « Fermeture » porte aussi une tâche que la Régulière a déjà (la même tâche par deux sources).
const MAG = {
  3919: { nom: 'Dégustation de bûches', actif: true }, 3921: { nom: 'Dégustation de galettes', actif: true },
  3920: { nom: 'Photo des bons de commande imprimés sur le comptoir', actif: true },
  3930: { nom: 'Caisse comptée et fermée', actif: true }, 3931: { nom: 'Alarme enclenchée', actif: false }, 3932: { nom: 'Vitrine éteinte', introuvable: true }
};
const DEJA = REG.formulaire[0];
const CHECKLISTS = [
  { checklist: 501, nom: '1.2.03 · Période de Fêtes', taches: [3919, 3921, 3920], quand: '11:00:00', sc: '1.2.03 Période de Fêtes', freq: 'chaque jour 11:00' },
  { checklist: 502, nom: '1.4.01 · Fermeture du magasin', taches: [3930, 3931, 3932, DEJA.tache], quand: '21:30:00', sc: '1.4.01 Fermeture du magasin', freq: 'chaque jour 21:30' }
];
const REFUS = { liste: false, taches: false };
const listeCl = u => { const q = u.searchParams.get('q') || '';
  return { checklists: CHECKLISTS.filter(c => !norme(q) || norme(c.nom).includes(norme(q))).map(c => ({ checklist: c.checklist, nom: c.nom, taches: c.taches.length, quand: c.quand })), q }; };
const tachesCl = (c, u) => { const code = u.searchParams.get('type') || '', t = TYPES.find(x => x.code === code) || null;
  const dans = {}; (t ? t.formulaire : []).forEach(l => { dans[l.tache] = l.module; });
  return { checklist: c.checklist, nom: c.nom, type: t ? code : null, taches: c.taches.map(id => { const m = MAG[id], v = TACHE[id];
    if (v) { return { tache: id, nom: v.nom, nomNl: v.nomNl, actif: true, photoRequise: false, sousCategorie: v.moduleNom, frequence: null, magasin: false, dejaDans: dans[id] || null, photo: v.photo, reponse: v.reponse, introuvable: false }; }
    if (m.introuvable) { return { tache: id, nom: m.nom, nomNl: null, actif: false, photoRequise: false, sousCategorie: '', frequence: null, magasin: true, dejaDans: null, photo: 'aucune', reponse: 'etat', introuvable: true }; }
    return { tache: id, nom: m.nom, nomNl: null, actif: m.actif, photoRequise: true, sousCategorie: c.sc, frequence: c.freq, magasin: true, dejaDans: dans[id] || null, photo: 'obligatoire', reponse: 'etat', introuvable: false }; }) }; };

const COURTS = TYPES.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique, annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto, points: t.points, nbTaches: t.nbTaches }));
const franchise = (id, court) => ({ id: String(id), court, feu: 'vert', motifs: [], due: null, responsable: 'Consultant A', responsableId: 'c1', langue: 'fr', langueNom: 'Français',
  derniere: { id: id * 10, le: '2026-11-18', typeNom: 'Régulière', checklist: { ok: 20, total: 23 } }, rapport: null,
  points: { n: 0, p0: 0, attente: 0, retard: 0, escalade: 0 }, prochaine: null, cadre: { faites: 1, attendu: 1, planifiees: 0 }, scoring: null });
const TABLEAU = { lu: '2026-12-10 10:00', aujourdhui: '2026-12-10', semaine: { du: '2026-12-07', au: '2026-12-13', decalage: 0 }, consultant: '',
  consultants: [{ id: 'c1', nom: 'Consultant A', email: null }], types: COURTS, delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
  cartes: { preparer: [], tablette: [], adapter: [], envoye: [] },
  kpis: { visitesSemaine: 0, aPreparer: 0, surTablette: 0, aAdapter: 0, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
  franchises: [franchise(1, 'Magasin A'), franchise(2, 'Magasin B'), franchise(3, 'Magasin C')], points: [], corrections: [], nonSignees: [] };
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o, status) => r.fulfill({ status: status || 200, contentType: 'application/json', body: JSON.stringify(o) });
const TYPES_MIME = { '.html': 'text/html', '.js': 'application/javascript', '.mjs': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.webmanifest': 'application/manifest+json' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };

// Une vérification : ratée, le script s'arrête (code 1).
const verif = (ok, quoi, vu) => { if (!ok) { throw new Error('VÉRIFICATION RATÉE : ' + quoi + (vu !== undefined ? ' — vu : ' + JSON.stringify(vu) : '')); } console.log('✓', quoi); };

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  const appels = [], erreurs = [];
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      appels.push(m + ' ' + u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search);
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (/\/visites\/cadre$/.test(u.pathname)) { return json(r, CADRE); }
      if (/\/visites\/controles$/.test(u.pathname)) { return json(r, CONTROLES); }
      if (/\/visites\/taches-tfb$/.test(u.pathname)) { return json(r, chercher(u)); }
      if (/\/visites\/checklists-tfb$/.test(u.pathname)) { return REFUS.liste ? json(r, { error: 'TF Buddy ne rend pas ses checklists.' }, 424) : json(r, listeCl(u)); }
      const t = u.pathname.match(/\/visites\/checklists-tfb\/(\d+)\/taches$/);
      if (t) { const cl0 = CHECKLISTS.find(x => x.checklist === Number(t[1]));
        if (REFUS.taches) { return json(r, { error: 'TF Buddy ne rend pas les tâches de cette checklist.' }, 424); }
        return cl0 ? json(r, tachesCl(cl0, u)) : json(r, { error: 'Checklist n° ' + t[1] + ' inconnue de TF Buddy.' }, 404); }
      if (/\/suivi\/tableau$/.test(u.pathname)) { return json(r, TABLEAU); }
      if (/\/auth\/status$/.test(u.pathname)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi$/.test(u.pathname)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      return json(r, {});
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (TYPES_MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  p.on('pageerror', e => { erreurs.push(e.message); console.log('pageerror:', e.message); });
  const clic = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('button,a')].find(x => new RegExp(s, 'i').test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  // Une capture du panneau de l'onglet (la liste des types et le type ouvert), à sa hauteur entière, comme generer.js.
  // La saisie a pu faire défiler la page (ou son conteneur) : remise en haut, sans focus, avant la mesure (sinon l'en-tête collant couvre le panneau).
  const vue = async (f) => { await p.waitForTimeout(300);
    await p.evaluate(() => { if (document.activeElement) { document.activeElement.blur(); } window.scrollTo(0, 0);
      document.querySelectorAll('*').forEach(e => { if (e.scrollTop) { e.scrollTop = 0; } }); });
    const h = await p.evaluate(() => document.querySelector('.sva-panneau').getBoundingClientRect().bottom + window.scrollY);
    await p.setViewportSize({ width: 1440, height: Math.min(Math.ceil(h) + 40, 8000) }); await p.waitForTimeout(200);
    await p.evaluate(() => window.scrollTo(0, 0));
    await (await p.$('.sva-panneau')).screenshot({ path: OUT + f }); await p.setViewportSize({ width: 1440, height: 1000 }); console.log('·', f); };
  // Le formulaire à l'écran : ses modules (nom · n) et ses lignes (contrôle, tâche TF Buddy, photo).
  const formulaire = () => p.evaluate(() => {
    const t = document.querySelector('.sva-l2-tab'); let mod = '';
    const lignes = []; const modules = [];
    [...t.querySelectorAll('tbody tr')].forEach(tr => { if (tr.classList.contains('mod')) { mod = tr.textContent.trim(); modules.push(mod); return; }
      if (!tr.classList.contains('clic')) { return; } const td = tr.querySelectorAll('td'); lignes.push({ mod, nom: td[1].textContent.trim(), tfb: td[2].textContent.trim(), photo: td[3].textContent.trim() }); });
    return { modules, lignes };
  });
  // Le volet « Une checklist TF Buddy » : le message, les checklists trouvées, les tâches de la checklist ouverte, le bouton.
  const volet = () => p.evaluate(() => {
    const v = document.querySelector('.sva-cl');
    if (!v) { return null; }
    const res = [...v.querySelectorAll('.sva-cl-res tr')].map(tr => [...tr.querySelectorAll('td')].map(td => td.textContent.trim()));
    const taches = [...v.querySelectorAll('.sva-cl-taches tbody tr')].map(tr => { const td = tr.querySelectorAll('td'), cb = tr.querySelector('input[type=checkbox]'), s = tr.querySelector('select');
      return { coche: !!(cb && cb.checked), off: !cb || cb.disabled, nom: td[1].textContent.trim(), tfb: td[2].textContent.trim(), photo: td[3].textContent.trim(), reponse: td[4].textContent.trim(),
        module: s ? s.options[s.selectedIndex].textContent.trim() : td[5].textContent.trim(), gris: tr.classList.contains('off') }; });
    const bt = [...v.querySelectorAll('button')].find(x => /^Ajouter|^Rien à ajouter/.test(x.textContent.trim()));
    return { texte: v.textContent.replace(/\s+/g, ' '), etat: (v.querySelector('.sva-cl-et') || {}).textContent || '', res, taches, aide: (v.querySelector('.sva-ty-aide') || {}).textContent || '',
      bouton: bt ? { txt: bt.textContent.trim(), off: bt.disabled } : null };
  });
  const ecritures = () => appels.filter(a => !/^GET /.test(a));

  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  await p.waitForFunction(() => [...document.querySelectorAll('button')].some(e => /^\s*Types de visite\s*$/.test(e.textContent)), null, { timeout: 30000 });
  await clic('^Types de visite$');
  await p.waitForSelector('.sva-l2-tab', { timeout: 30000 });
  await p.waitForFunction(() => /Régulière/.test(document.querySelector('.sva-ty-d h3').textContent) && /visite seulement/.test(document.querySelector('.sva-l2-tab').textContent));

  // ——— Les calculs purs du module (sans import : chargé tel quel par le navigateur).
  const purs = await p.evaluate(async () => {
    const m = await import('./assets/js/suivi-assistant.js');
    const vus = [];
    const md = m.moduleDeChecklist('1.2.03 · Période de Fêtes', n => { vus.push(n); return 'code(' + n + ')'; });
    const fu = m.fusionnerSources([
      { de: 'Régulière', lignes: [{ k: 't1', tache: 1, module: 'a', nom: 'Un' }, { k: 'n1', tache: null, module: 'a', nom: '', nouvelle: { nom: 'Neuve' } }] },
      { de: '501', lignes: [{ tache: 1, module: 'b', nom: 'Un' }, { tache: 2, module: 'b', nom: 'Deux' }, { tache: 2, module: 'c', nom: 'Deux' }] }]);
    return { md, vus, fu: fu.map(l => [l.k, l.tache, l.module, l.de, l.garde, !!l.nouvelle]) };
  });
  verif(purs.md.nom === 'Période de Fêtes' && purs.md.code === 'code(Période de Fêtes)' && purs.vus.join() === 'Période de Fêtes',
    'moduleDeChecklist : le nom sans son numéro, le code par moduleCode', purs);
  verif(JSON.stringify(purs.fu) === JSON.stringify([['t1', 1, 'a', 'Régulière', true, false], ['n1', null, 'a', 'Régulière', true, true], ['t2', 2, 'b', '501', true, false]]),
    'fusionnerSources : l\'ordre des sources, une tâche vue deux fois garde sa première source (module compris)', purs.fu);

  // ——— Le type ouvert : « Ajouter : Une tâche | Une checklist TF Buddy », « Une tâche » d'abord (l'ajout du lot 2).
  const avant = await formulaire();
  const seg = await p.evaluate(() => [...document.querySelectorAll('.sva-l2-aj .sv-duo button')].map(b => [b.textContent.trim(), b.classList.contains('on')]));
  verif(JSON.stringify(seg) === JSON.stringify([['Une tâche', true], ['Une checklist TF Buddy', false]]), 'Ajouter : « Une tâche | Une checklist TF Buddy », « Une tâche » choisie', seg);
  verif(!!(await p.$('#sva-l2-q')), '« Une tâche » garde la recherche du lot 2');
  await vue('reel-type.png');

  // ——— « Une checklist TF Buddy », « fêtes » tapé, la checklist ouverte.
  await clic('^Une checklist TF Buddy$');
  await p.waitForSelector('#sva-l2-clq', { timeout: 10000 });
  await p.fill('#sva-l2-clq', 'fêtes');
  await p.waitForFunction(() => /Période de Fêtes/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  let v = await volet();
  verif(v.res.length === 1 && v.res[0][0] === '1.2.03 · Période de Fêtes' && v.res[0][1] === '3 tâches' && /11:00/.test(v.res[0][2]), 'la checklist trouvée : son nom, 3 tâches, son heure', v.res);
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  v = await volet();
  verif(v.taches.length === 3 && v.taches.every(t => t.coche && !t.off), 'ses 3 tâches, cochées', v.taches);
  verif(v.taches.map(t => t.nom).join(' | ') === 'Dégustation de bûches | Dégustation de galettes | Photo des bons de commande imprimés sur le comptoir', 'dans l\'ordre de la checklist', v.taches.map(t => t.nom));
  verif(v.taches.every(t => t.tfb === 'aussi au magasin' && t.photo === 'obligatoire' && t.reponse === 'OK / écart / N/A'), 'Tâche TF Buddy « aussi au magasin », photo « obligatoire », réponse OK / écart / N/A', v.taches);
  verif(v.taches.every(t => t.module === 'Période de Fêtes · nouveau'), 'module proposé : « Période de Fêtes · nouveau »', v.taches.map(t => t.module));
  verif(v.bouton && v.bouton.txt === 'Ajouter 3 tâches au type' && !v.bouton.off, '« Ajouter 3 tâches au type »', v.bouton);
  verif(/Tâches du magasin : la visite les contrôle telles quelles, le cockpit ne les change pas dans TF Buddy\. Elles entrent dans la checklist « Visite · Régulière » à l.enregistrement du type\./.test(v.aide), 'le texte d\'aide de la maquette', v.aide);
  await vue('reel-checklist.png');

  // ——— « Ajouter 3 tâches au type » : 3 lignes de plus dans « Période de Fêtes », rien n'est écrit.
  await clic('^Ajouter 3 tâches au type$');
  await p.waitForFunction(n => document.querySelectorAll('.sva-l2-tab tr.clic').length > n, avant.lignes.length, { timeout: 10000 });
  const apres = await formulaire();
  verif(apres.lignes.length === avant.lignes.length + 3, '3 lignes de plus dans le formulaire', [avant.lignes.length, apres.lignes.length]);
  const fetes = apres.lignes.filter(l => /^Période de Fêtes · 3$/.test(l.mod));
  verif(apres.modules.includes('Période de Fêtes · 3') && fetes.length === 3, 'dans un module « Période de Fêtes »', apres.modules);
  verif(fetes.every(l => l.tfb === 'aussi au magasin' && l.photo === 'obligatoire'), 'les lignes ajoutées : aussi au magasin, photo obligatoire', fetes);
  verif(ecritures().length === 0, 'aucune requête autre que GET', ecritures());

  // ——— La même checklist reprise une 2e fois : rien n'est ajouté.
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  v = await volet();
  verif(v.taches.length === 3 && v.taches.every(t => t.off && !t.coche && t.module === 'déjà dans le type' && t.gris), '2e reprise : chaque tâche « déjà dans le type », grisée, non cochable', v.taches);
  verif(v.bouton && v.bouton.off, '2e reprise : rien à ajouter', v.bouton);
  await p.evaluate(() => { const bt = [...document.querySelectorAll('.sva-cl button')].find(x => /^Ajouter|^Rien à ajouter/.test(x.textContent.trim())); if (bt) { bt.click(); } });
  await p.waitForTimeout(200);
  verif((await formulaire()).lignes.length === apres.lignes.length, '2e reprise : le formulaire ne change pas', (await formulaire()).lignes.length);
  await clic('^Fermer$');
  await p.waitForFunction(() => !document.querySelector('.sva-cl-taches'));

  // ——— Une tâche en pause, une introuvable, une déjà dans le type (même tâche par deux sources) : grisées, non cochables.
  await p.fill('#sva-l2-clq', 'fermeture');
  await p.waitForFunction(() => /Fermeture du magasin/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  await p.evaluate(() => [...document.querySelectorAll('.sva-cl-res tr.clic')].find(e => /Fermeture/.test(e.textContent)).click());
  await p.waitForSelector('.sva-cl-taches', { timeout: 10000 });
  v = await volet();
  const par = n => v.taches.find(t => t.nom === n) || {};
  verif(par('Caisse comptée et fermée').coche && !par('Caisse comptée et fermée').off, 'une tâche active : cochée');
  verif(par('Alarme enclenchée').off && !par('Alarme enclenchée').coche && par('Alarme enclenchée').gris && par('Alarme enclenchée').tfb === 'en pause dans TF Buddy', 'une tâche en pause : grisée, non cochable', par('Alarme enclenchée'));
  verif(par('Vitrine éteinte').off && !par('Vitrine éteinte').coche && par('Vitrine éteinte').gris && par('Vitrine éteinte').tfb === 'introuvable chez TF Buddy', 'une tâche introuvable : grisée, non cochable', par('Vitrine éteinte'));
  verif(par(DEJA.nom).off && par(DEJA.nom).module === 'déjà dans le type', 'une tâche que le type a déjà : une seule ligne, « déjà dans le type »', par(DEJA.nom));
  verif(v.bouton && v.bouton.txt === 'Ajouter 1 tâche au type', '« Ajouter 1 tâche au type »', v.bouton);
  await clic('^Fermer$');
  await p.waitForFunction(() => !document.querySelector('.sva-cl-taches'));

  // ——— TF Buddy refuse (424) : la liste, puis les tâches. Le message s'affiche, rien n'est ajouté.
  const n0 = (await formulaire()).lignes.length;
  REFUS.liste = true;
  await p.fill('#sva-l2-clq', 'noël');
  await p.waitForFunction(() => /TF Buddy ne rend pas ses checklists\./.test((document.querySelector('.sva-cl') || {}).textContent || ''), null, { timeout: 10000 });
  v = await volet();
  verif(/TF Buddy ne rend pas ses checklists\./.test(v.etat) && !v.res.length && !v.bouton, 'liste refusée (424) : « TF Buddy ne rend pas ses checklists. », rien à ajouter', v);
  REFUS.liste = false; REFUS.taches = true;
  await p.fill('#sva-l2-clq', 'fêtes');
  await p.waitForFunction(() => /Période de Fêtes/.test((document.querySelector('.sva-cl-res') || {}).textContent || ''), null, { timeout: 10000 });
  await p.evaluate(() => document.querySelector('.sva-cl-res tr.clic').click());
  await p.waitForFunction(() => /TF Buddy ne rend pas les tâches de cette checklist\./.test((document.querySelector('.sva-cl') || {}).textContent || ''), null, { timeout: 10000 });
  v = await volet();
  verif(!v.taches.length && !v.bouton, 'tâches refusées (424) : le message, rien à ajouter', v);
  verif((await formulaire()).lignes.length === n0, 'refus : le formulaire ne change pas');
  verif(ecritures().length === 0, 'tout le geste : aucune requête autre que GET', ecritures());
  verif(erreurs.length === 0, 'aucune erreur de page', erreurs);

  console.log('appels /api/ (tous servis en local) :', appels.length);
  await b.close();
  console.log('TOUT VERT');
})().catch(e => { console.error(e.message || e); process.exit(1); });
