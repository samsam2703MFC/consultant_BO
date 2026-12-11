/* Lot 3, Task 7 : l'étape 5 « Le rapport » RÉELLE — la transcription à côté du rapport et la validation champ par champ du
 * brouillon de l'IA — vérifiée et photographiée, à comparer aux maquettes (generer.js) :
 *   reel-rapport.png                le brouillon proposé (4 champs proposés, 2 validés, 1 à côté), « Vu sur place » cliqué : ses
 *                                   4 passages surlignés dans la transcription ; à comparer à apres-rapport.png ;
 *   reel-rapport-transcription.png  la transcription en cours : l'envoi grisé ; à comparer à apres-rapport-transcription.png ;
 *   reel-rapport-sans-brouillon.png pas de brouillon, à rédiger à la main : l'envoi libre ; à comparer à apres-rapport-sans-brouillon.png.
 * TOUT EST LOCAL, comme ../lot2/reel.js : le cockpit (#/franchises, suivi-vals.js, suivi-tpl.js) est ouvert à une adresse fictive
 * (http://cockpit.local/consulant_bo/) dont chaque fichier est lu dans ce dépôt ; la garde est doublée ; toute autre adresse est
 * refusée. GET /suivi/rapport et PUT /suivi/rapport/{id} sont rendus par le VRAI code (reel-rapport.php : suRapportVue et
 * wr_suivi_rapport sur une base SQLite gardée entre deux appels) ; l'adresse du franchisé, le nom de qui envoie et le délai sont
 * fixés comme dans generer.js ; /suivi/tableau et /suivi/preparation sont ceux de la maquette ; aucun envoi n'est fait.
 * Une visite sans enregistrement est aussi rendue avec le code de la branche par défaut d'avant cette tâche (REF, lu par git) :
 * la carte du rapport doit avoir le même HTML.
 * Sont des EXEMPLES : Magasin A, Consultant A, Franchisé A, les dates et heures, la transcription, le brouillon et les points.
 * Sortie 0 si toutes les vérifications passent, 1 sinon.
 * Lancer : node consultant/docs/maquettes/types-visite/lot3/reel-rapport.js   (php, git et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), os = require('os'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
// La branche par défaut (claude/new-session-deedox) telle qu'elle était avant cette tâche : l'étape 5 d'aujourd'hui.
const REF = 'e9605430';
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());
const PREP = JSON.parse(execFileSync('php', [path.join(__dirname, 'rapport.php')], { stdio: ['ignore', 'pipe', 'ignore'] }).toString()).preparation;

/* ——— Le vrai code de l'étape 5, sur une base SQLite par état (reel-rapport.php). ——— */
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'reel-rapport-'));
let DB = null;
const php = (args, entree) => execFileSync('php', [path.join(__dirname, 'reel-rapport.php'), ...args], { input: entree == null ? '' : entree, stdio: ['pipe', 'pipe', 'inherit'] }).toString();
const etat = e => { DB = path.join(TMP, e + '.sqlite'); php([DB, 'init', e]); };
// Ce que la doublure n'a pas (comme generer.js) : une adresse, qui envoie, un délai fixe (le code le calcule sur l'heure de la capture).
const exemple = v => { if (!v || !v.envoi) { return v; }
  v.envoi.a = 'Franchisé A · adresse de Qui fait quoi'; v.roles.envoieNom = 'Consultant A'; v.roles.adapteNom = 'Consultant A';
  v.delai = { limite: '2026-12-11 10:41', heures: 48, resteH: 24.5, depasse: false }; return v; };

/* ——— Le tableau du cockpit : la visite faite la veille, dans « rapport à adapter » (generer.js). ——— */
const JOUR = '2026-12-10';
const COURTS = DEF.types.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique, annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto, points: t.points, nbTaches: t.nbTaches }));
const franchise = (id, court) => ({ id: String(id), court, feu: 'vert', motifs: [], due: null, responsable: 'Consultant A', responsableId: 'c1', langue: 'fr', langueNom: 'Français',
  derniere: { id: 41, le: '2026-12-09', typeNom: 'Régulière', checklist: { ok: 4, total: 7 } }, rapport: null,
  points: { n: 0, p0: 0, attente: 0, retard: 0, escalade: 0 }, prochaine: null, cadre: { faites: 1, attendu: 1, planifiees: 0 }, scoring: null });
const DELAI = { limite: '2026-12-11 10:41', heures: 48, resteH: 24.5, depasse: false };
const TABLEAU = { lu: JOUR + ' 10:00', aujourdhui: JOUR, semaine: { du: '2026-12-07', au: '2026-12-13', decalage: 0 }, consultant: '',
  consultants: [{ id: 'c1', nom: 'Consultant A', email: null }], types: COURTS, delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
  cartes: { preparer: [], tablette: [], adapter: [{ id: 41, court: 'Magasin A', le: '2026-12-09', h: '09:00', delai: DELAI }], envoye: [] },
  kpis: { visitesSemaine: 1, aPreparer: 0, surTablette: 0, aAdapter: 1, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
  franchises: [franchise(1, 'Magasin A'), franchise(2, 'Magasin B'), franchise(3, 'Magasin C')], points: [], corrections: [], nonSignees: [] };

// Le chargement du cockpit (shared/public/assets/js/api.js, ENDPOINTS) : la structure vide d'emptyPayload(), sans aucune donnée
// (comme ../assistant/reel.js). Le cockpit est ainsi en mode API : sans elle, write() ne fait rien et aucun PUT ne partirait.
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
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o, status) => r.fulfill({ status: status || 200, contentType: 'application/json', body: JSON.stringify(o) });
const MIME = { '.html': 'text/html', '.js': 'application/javascript', '.mjs': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.webmanifest': 'application/manifest+json' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };
// Le code de la branche par défaut, pour les deux fichiers de l'écran : lu par git, jamais écrit sur le disque.
const REF_JS = {};
['suivi-vals.js', 'suivi-tpl.js'].forEach(f => { REF_JS[f] = execFileSync('git', ['-C', R, 'show', REF + ':consultant/public/assets/js/' + f]); });
let VERSION = 'actuel';

const resultats = [];
const verifier = (nom, ok, detail) => { resultats.push([nom, !!ok]); console.log((ok ? '  ✓ ' : '  ✗ ') + nom + (ok || !detail ? '' : ' — ' + detail)); };

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 2 });
  const PUTS = [], ENVOIS = [];
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      if (m === 'PUT' && /\/suivi\/rapport\/41$/.test(u.pathname)) {
        const corps = r.request().postData() || '{}'; PUTS.push(JSON.parse(corps));
        const x = JSON.parse(php([DB, 'put'], corps));
        return json(r, exemple(x.r), x.code);
      }
      if (m === 'POST' && /\/suivi\/rapport\/41\/envoyer$/.test(u.pathname)) { ENVOIS.push(r.request().postData()); return json(r, { error: 'pas d’envoi dans la capture' }, 409); }
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (/\/suivi\/tableau$/.test(u.pathname)) { return json(r, TABLEAU); }
      if (/\/suivi\/preparation$/.test(u.pathname)) { return json(r, PREP); }
      if (/\/suivi\/rapport$/.test(u.pathname)) { return json(r, exemple(JSON.parse(php([DB, 'vue'])))); }
      if (/\/auth\/status$/.test(u.pathname)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi$/.test(u.pathname)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      const vide = CHARGEMENT[u.pathname.replace(/^.*\/api\/cockpit/, '')];
      if (vide !== undefined) { return json(r, vide); }
      return json(r, {});
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const nom = path.basename(rel);
    if (VERSION === 'ref' && REF_JS[nom] && /assets\/js\//.test(rel)) { return r.fulfill({ status: 200, contentType: 'application/javascript; charset=utf-8', body: REF_JS[nom] }); }
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  const erreurs = [];
  p.on('pageerror', e => { erreurs.push(e.message); console.log('pageerror:', e.message); });
  const plein = async (f) => { await p.waitForTimeout(500);
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, ...[...document.querySelectorAll('*')].filter(e => /(auto|scroll)/.test(getComputedStyle(e).overflowY)).map(e => e.scrollHeight + e.getBoundingClientRect().top)));
    const v = p.viewportSize(); if (h > v.height) { await p.setViewportSize({ width: v.width, height: Math.min(Math.ceil(h) + 20, 8000) }); await p.waitForTimeout(300); }
    await p.screenshot({ path: OUT + f, fullPage: true }); await p.setViewportSize(v); console.log('·', f); };
  const ouvrir = async () => {
    await p.setViewportSize({ width: 1600, height: 1000 });
    await p.goto('about:blank'); await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
    await p.waitForFunction(() => [...document.querySelectorAll('[data-screen="suivi-assistant"] button')].some(e => /rapport à adapter/.test(e.textContent)), null, { timeout: 30000 });
    await p.evaluate(() => { [...document.querySelectorAll('[data-screen="suivi-assistant"] button')].find(x => /rapport à adapter/.test(x.textContent)).click(); });
    await p.waitForSelector('.sva-rap', { timeout: 30000 }); await p.waitForTimeout(400);
  };
  // L'étape 5 telle que le navigateur la dessine : la carte du rapport (les deux colonnes) et ses boutons.
  const htmlRapport = () => p.evaluate(() => { const r = document.querySelector('.sva-rap'); return r.outerHTML + (r.nextElementSibling ? r.nextElementSibling.outerHTML : ''); });
  const texte = sel => p.evaluate(s => [...document.querySelectorAll(s)].map(e => e.textContent.replace(/\s+/g, ' ').trim()), sel);
  const actTxt = () => p.evaluate(() => document.querySelector('.sva-rap').nextElementSibling.textContent.replace(/\s+/g, ' ').trim());
  const envoyerOff = () => p.evaluate(() => { const e = [...document.querySelectorAll('.sva-act button')].find(x => /Envoyer au franchisé/.test(x.textContent)); return e ? e.disabled : null; });
  // Le bloc d'un champ du rapport, par son libellé.
  const champ = (lib, fn) => p.evaluate(({ lib, fn }) => {
    const l = [...document.querySelectorAll('.sva-rap label')].find(x => x.firstChild && x.firstChild.textContent.trim() === lib);
    if (!l) { throw new Error('champ introuvable : ' + lib); }
    return new Function('f', fn)(l.closest('.f'));
  }, { lib, fn });
  const clicDans = (lib, re) => champ(lib, `const e = [...f.querySelectorAll('button')].find(x => new RegExp(${JSON.stringify(re)}).test(x.textContent.trim())); if (!e) { throw new Error('bouton introuvable : ${re}'); } e.click();`);
  const attendrePut = async (n) => { await p.waitForFunction(() => true); const t0 = Date.now(); while (PUTS.length < n && Date.now() - t0 < 10000) { await p.waitForTimeout(100); } await p.waitForTimeout(500); };
  const cles = o => Object.keys(o || {}).sort().join(',');

  // ——— 1. Une visite sans enregistrement : l'écran d'aujourd'hui, au HTML près ; « Enregistrer » n'envoie que ce qui a changé.
  console.log('Sans enregistrement');
  etat('aucune'); VERSION = 'actuel'; await ouvrir();
  const htmlActuel = await htmlRapport(), leadActuel = (await texte('.sva-lead'))[0];
  VERSION = 'ref'; await ouvrir();
  const htmlRef = await htmlRapport(), leadRef = (await texte('.sva-lead'))[0];
  VERSION = 'actuel';
  const diff = (() => { let i = 0; while (i < htmlActuel.length && htmlActuel[i] === htmlRef[i]) { i++; } return i < Math.max(htmlActuel.length, htmlRef.length) ? '« ' + htmlActuel.slice(Math.max(0, i - 80), i + 80) + ' » / « ' + htmlRef.slice(Math.max(0, i - 80), i + 80) + ' »' : ''; })();
  verifier('sans transcription : la carte du rapport a le même HTML que la branche par défaut (' + REF + ')', htmlActuel === htmlRef && htmlActuel.length > 1000, diff);
  verifier('… et la même phrase d’introduction', leadActuel === leadRef, leadActuel + ' / ' + leadRef);
  await ouvrir();
  await champ('Recommandation', `const t = f.querySelector('textarea'); t.value = 'Reco écrite au bureau.'; t.dispatchEvent(new Event('input', { bubbles: true }));`);
  let n = PUTS.length;
  await p.evaluate(() => [...document.querySelectorAll('.sva-act button')].find(x => /^Enregistrer$/.test(x.textContent.trim())).click());
  await attendrePut(n + 1);
  verifier('« Enregistrer » n’envoie que le champ changé (Ruling P) : {reco, qui}', cles(PUTS[n]) === 'qui,reco' && PUTS[n].reco === 'Reco écrite au bureau.', JSON.stringify(PUTS[n]));

  // ——— 2. Le brouillon proposé : la maquette apres-rapport.png.
  console.log('Le brouillon proposé');
  etat('brouillon'); await ouvrir();
  verifier('4 champs « · proposé »', (await texte('.sva-rap .sva-l3-lab .pr')).length === 4, JSON.stringify(await texte('.sva-rap .sva-l3-lab .pr')));
  verifier('2 champs « · validé », avec qui et quand', (await texte('.sva-rap .sva-l3-lab .va')).length === 2 && (await texte('.sva-l3-sous')).some(t => /^Consultant A · 10\/12 10:18 2 passages$/.test(t)),
    JSON.stringify(await texte('.sva-l3-sous')));
  verifier('« 4 champs proposés à valider » à côté de l’envoi, grisé', /Envoyer au franchisé → 4 champs proposés à valider Enregistrer/.test(await actTxt()) && await envoyerOff() === true, await actTxt());
  verifier('la carte de l’envoi : « Ne part pas seul… relance à Consultant A. »', (await texte('.sva-l3-att')).includes('Ne part pas seul tant qu’un champ proposé n’est pas validé : relance à Consultant A.'), JSON.stringify(await texte('.sva-l3-att')));
  verifier('la phrase d’introduction de la maquette', (await texte('.sva-lead'))[0] === 'Le brouillon écrit d’après l’enregistrement (1 h 08), relu au bureau : validez ou corrigez chaque champ proposé, puis envoyez.', (await texte('.sva-lead'))[0]);
  verifier('« Ce qui va bien » : la proposition à côté, « Reprendre »', (await texte('.sva-l3-ia')).some(t => t.startsWith('proposé à côté · le vôtre est gardé Pain blanc régulier') && /Reprendre 2 passages$/.test(t)), JSON.stringify(await texte('.sva-l3-ia')));
  verifier('« de la tablette » sous le ressenti', (await texte('.sva-l3-sous')).includes('de la tablette'));
  verifier('la transcription en tête de la colonne de droite : « 1 h 08 · 3 voix · français »', await p.evaluate(() => { const d = document.querySelector('.sva-rap > .sv-pile:last-child > .mko-carte');
    return !!d && d.classList.contains('sva-l3-t') && d.querySelector('.mko-lab').textContent === 'La transcription' && d.querySelector('.mko-mini').textContent === '1 h 08 · 3 voix · français'; }));
  const voix = await p.evaluate(() => [...new Set([...document.querySelectorAll('.sva-l3-seg b')].map(e => e.textContent))]);
  verifier('les voix nommées : le consultant, le franchisé par son nom (celui du magasin), « Voix 3 »', JSON.stringify(voix) === JSON.stringify(['Consultant A', 'Franchisé A', 'Voix 3']), JSON.stringify(voix));
  verifier('11 passages, l’heure de chacun', (await texte('.sva-l3-seg')).length === 11 && (await texte('.sva-l3-seg small'))[0] === '00:02:10', JSON.stringify(await texte('.sva-l3-seg small')));
  verifier('« Le son a été effacé le 09/12 à 10:52, la transcription faite. »', (await texte('.sva-l3-t .mko-mu')).includes('Le son a été effacé le 09/12 à 10:52, la transcription faite.'), JSON.stringify(await texte('.sva-l3-t .mko-mu')));
  verifier('les points proposés d’après l’enregistrement : décochés', await p.evaluate(() => { const l = [...document.querySelectorAll('.sva-l3-pl')].filter(e => /proposé d’après l’enregistrement · échéance/.test(e.textContent));
    return l.length === 2 && l.every(e => e.querySelector('.sv-bas') && !e.querySelector('.sv-bas').classList.contains('on')); }));
  verifier('« 2 partent au franchisé · 2 proposés, à cocher »', (await texte('.mko-mini')).includes('2 partent au franchisé · 2 proposés, à cocher'), JSON.stringify(await texte('.mko-mini')));
  verifier('aucune pastille ni badge dans la carte du rapport et la transcription', await p.evaluate(() => !document.querySelector('.sva-rap .gc-pill, .sva-rap .gc-st, .sva-rap .badge')));
  await clicDans('Vu sur place', '^4 passages$');
  await p.waitForTimeout(300);
  const vus = await p.evaluate(() => [...document.querySelectorAll('.sva-l3-seg')].map((e, i) => e.classList.contains('vu') ? i : -1).filter(i => i >= 0));
  verifier('« 4 passages » surligne ses 4 passages (1, 2, 3, 7)', JSON.stringify(vus) === '[1,2,3,7]', JSON.stringify(vus));
  verifier('… « Vu sur place · 4 passages · toute la transcription » en tête', (await texte('.sva-l3-sel'))[0] === 'Vu sur place 4 passages toute la transcription', JSON.stringify(await texte('.sva-l3-sel')));
  verifier('… le champ est marqué', await champ('Vu sur place', `return f.querySelector('textarea').classList.contains('sva-l3-foc');`));
  await plein('reel-rapport.png');
  await p.evaluate(() => [...document.querySelectorAll('.sva-l3-sel button')].find(x => /toute la transcription/.test(x.textContent)).click());
  await p.waitForTimeout(200);
  verifier('« toute la transcription » : plus rien de surligné', (await texte('.sva-l3-seg.vu')).length === 0 && (await texte('.sva-l3-sel')).length === 0);

  n = PUTS.length; await clicDans('Exécution', '^Valider$'); await attendrePut(n + 1);
  verifier('« Valider » : le PUT porte valides: [execution], rien d’autre', cles(PUTS[n]) === 'qui,valides' && JSON.stringify(PUTS[n].valides) === '["execution"]', JSON.stringify(PUTS[n]));
  verifier('… 3 proposés, « 3 champs proposés à valider »', (await texte('.sva-rap .sva-l3-lab .pr')).length === 3 && /3 champs proposés à valider/.test(await actTxt()), await actTxt());
  verifier('… « Exécution · validé », par qui', await champ('Exécution', `return /· validé/.test(f.querySelector('label').textContent) && /^Cockpit · \\d\\d\\/\\d\\d \\d\\d:\\d\\d/.test(f.querySelector('.sva-l3-sous').textContent.trim());`));
  n = PUTS.length; await clicDans('Ce qui va bien', '^Reprendre$'); await attendrePut(n + 1);
  verifier('« Reprendre » : le PUT porte repris: [positif], rien d’autre', cles(PUTS[n]) === 'qui,repris' && JSON.stringify(PUTS[n].repris) === '["positif"]', JSON.stringify(PUTS[n]));
  verifier('… la proposition entre dans le champ, validée', await champ('Ce qui va bien', `return f.querySelector('textarea').value.startsWith('Pain blanc régulier') && /· validé/.test(f.querySelector('label').textContent) && !f.querySelector('.sva-l3-ia');`));
  await champ('Recommandation', `const t = f.querySelector('textarea'); t.value = 'Deux plaques de croissants à 15 h 30.'; t.dispatchEvent(new Event('input', { bubbles: true }));`);
  verifier('corriger un champ proposé le compte comme validé : « 2 champs proposés à valider »', /2 champs proposés à valider/.test(await actTxt()), await actTxt());
  n = PUTS.length; await clicDans('Le vrai problème · causes', '^Valider$'); await attendrePut(n + 1);
  verifier('« Valider » sur les causes emporte la recommandation corrigée, rien d’autre', cles(PUTS[n]) === 'qui,reco,valides' && PUTS[n].reco === 'Deux plaques de croissants à 15 h 30.' && JSON.stringify(PUTS[n].valides) === '["causes"]', JSON.stringify(PUTS[n]));
  verifier('… la recommandation corrigée est validée par le serveur : « 1 champ proposé à valider »', /1 champ proposé à valider/.test(await actTxt()) && await champ('Recommandation', `return /· validé/.test(f.querySelector('label').textContent);`), await actTxt());
  verifier('… l’envoi toujours grisé', await envoyerOff() === true);
  // Le piège du champ vidé puis « Valider » (Sam, 11/12/2026) : vidé et validé, le champ reste vide.
  await champ('Vu sur place', `const t = f.querySelector('textarea'); t.value = ''; t.dispatchEvent(new Event('input', { bubbles: true }));`);
  n = PUTS.length; await clicDans('Vu sur place', '^Valider$'); await attendrePut(n + 1);
  verifier('« Vu sur place » vidé puis « Valider » : le PUT porte le champ vide et valides', Object.values(PUTS[n]).includes('') && /valides/.test(cles(PUTS[n])), JSON.stringify(PUTS[n]));
  verifier('… le champ reste vide à l’écran, « · validé » (le texte de l’IA ne revient pas)', await champ('Vu sur place', `return f.querySelector('textarea').value === '' && /· validé/.test(f.querySelector('label').textContent);`));
  verifier('tout est validé : l’envoi redevient actif, plus de raison ni de relance', await envoyerOff() === false && !/proposés? à valider/.test(await actTxt()) && (await texte('.sva-rap .sva-l3-lab .pr')).length === 0
    && !(await texte('.sva-l3-att')).some(t => /Ne part pas seul/.test(t)), await actTxt());
  verifier('aucun envoi tenté pendant la relecture', ENVOIS.length === 0, JSON.stringify(ENVOIS));
  // Revue finale 4 : l'envoi refusé (409) garde à l'écran le rapport que le PUT d'avant l'envoi vient d'écrire.
  await champ('Recommandation', `const t = f.querySelector('textarea'); t.value = 'Reco changée juste avant l’envoi.'; t.dispatchEvent(new Event('input', { bubbles: true }));`);
  n = PUTS.length;
  await p.evaluate(() => [...document.querySelectorAll('.sva-act button')].find(x => /Envoyer au franchisé/.test(x.textContent)).click());
  await attendrePut(n + 1);
  { const t0 = Date.now(); while (ENVOIS.length < 1 && Date.now() - t0 < 5000) { await p.waitForTimeout(100); } await p.waitForTimeout(500); }
  verifier('envoi refusé (409) : l’écran garde ce que le PUT vient d’écrire', ENVOIS.length === 1 && PUTS[n] && PUTS[n].reco === 'Reco changée juste avant l’envoi.'
    && await champ('Recommandation', `return f.querySelector('textarea').value === 'Reco changée juste avant l’envoi.';`), JSON.stringify([ENVOIS.length, PUTS[n]]));

  // ——— 3. La transcription en cours : apres-rapport-transcription.png.
  console.log('La transcription en cours');
  etat('attente'); await ouvrir();
  verifier('« transcription en cours » à côté de l’envoi, grisé', /Envoyer au franchisé → transcription en cours Enregistrer/.test(await actTxt()) && await envoyerOff() === true, await actTxt());
  verifier('la carte : « Transcription en cours », « en cours »', await p.evaluate(() => { const d = document.querySelector('.sva-rap > .sv-pile:last-child > .mko-carte');
    return !!d && d.querySelector('.mko-mini').textContent === 'en cours' && /^Transcription en cours/.test(d.querySelector('.mko-corps').textContent.trim()); }));
  verifier('… quand l’envoi se débloque (24 h après la dernière tranche)', (await texte('.sva-l3-etat p')).some(t => /^Sans brouillon le \w{3} \d\d\/\d\d à \d\d:\d\d, l’envoi se débloque\.$/.test(t)), JSON.stringify(await texte('.sva-l3-etat p')));
  verifier('la carte de l’envoi : « Pas d’envoi automatique pendant la transcription. »', (await texte('.sva-l3-att')).includes('Pas d’envoi automatique pendant la transcription.'), JSON.stringify(await texte('.sva-l3-att')));
  verifier('la phrase d’introduction de la maquette', (await texte('.sva-lead'))[0] === 'La visite a été enregistrée : le brouillon arrive de la transcription. En attendant, vous pouvez relire celui de la tablette.', (await texte('.sva-lead'))[0]);
  verifier('les champs du rapport sans marque (rien de proposé)', (await texte('.sva-rap .sva-l3-lab .pr, .sva-rap .sva-l3-lab .va, .sva-l3-sous')).length === 0);
  await plein('reel-rapport-transcription.png');

  // ——— 4. Pas de brouillon : apres-rapport-sans-brouillon.png.
  console.log('Pas de brouillon');
  etat('sans'); await ouvrir();
  verifier('« Pas de brouillon : à rédiger à la main » et la raison', (await texte('.sva-l3-etat p')).join(' | ') === 'Pas de brouillon : à rédiger à la main | ElevenLabs n’a pas répondu, deux essais. Noté au journal.', JSON.stringify(await texte('.sva-l3-etat p')));
  verifier('l’envoi est libre', await envoyerOff() === false && !/transcription en cours|à valider/.test(await actTxt()), await actTxt());
  verifier('la phrase d’introduction d’aujourd’hui', (await texte('.sva-lead'))[0] === leadRef, (await texte('.sva-lead'))[0]);
  await plein('reel-rapport-sans-brouillon.png');

  verifier('aucune erreur dans la page', erreurs.length === 0, JSON.stringify(erreurs));
  await b.close();
  fs.rmSync(TMP, { recursive: true, force: true });
  const ko = resultats.filter(x => !x[1]).length;
  console.log(`\n${resultats.length - ko} / ${resultats.length} vérifications passent`);
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); fs.rmSync(TMP, { recursive: true, force: true }); process.exit(1); });
