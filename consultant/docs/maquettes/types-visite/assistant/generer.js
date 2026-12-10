/* Assistant des types de visite (demande de Sam, 10/12/2026 : « chaque type de visite a-t-il un assistant pour rajouter les
 * checklists et tâches ? » — « les deux, fais les maquettes ») : capture AVANT (l'onglet Types de visite tel que codé au lot 2)
 * et maquettes APRÈS, dessinées par-dessus le vrai écran avec les classes du cockpit. Rien n'est codé : c'est ce qu'on valide.
 * TOUT EST LOCAL, comme ../lot2/reel.js dont l'environnement est repris tel quel (cockpit lu dans ce dépôt, API simulée).
 * Sont des EXEMPLES : les numéros TF Buddy, le type « Hygiène renforcée », la checklist « 1.4.01 · Fermeture du magasin » et ses
 * tâches, les fréquences. Réelle : la checklist « 1.2.03 · Période de Fêtes » et ses trois tâches (consultant/bin/checklist_periode_fetes.php).
 * Régénérer : node consultant/docs/maquettes/types-visite/assistant/generer.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());
const norme = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
const photoDe = p => p.photo ? (p.photoExigee ? 'obligatoire' : 'facultative') : 'aucune';

// Les tâches TF Buddy des contrôles : une par référence, numérotées dans l'ordre (le frigo de la Régulière reçoit 4812).
const FIXES = DEF.types.filter(t => !t.dynamique);
const ID = {}, TACHE = {}, MODNOM = {};
let suivant = 4806;
FIXES.forEach(t => t.checklist.forEach(m => { if (!MODNOM[m.id]) { MODNOM[m.id] = m.nom; }
  m.points.forEach(p => { if (ID[p.ref]) { return; } ID[p.ref] = suivant++;
    const frigo = p.ref === 'frigo';
    TACHE[ID[p.ref]] = { tache: ID[p.ref], ref: p.ref, nom: p.libelle, nomNl: p.libelle_nl || null, module: m.id, moduleNom: null, magasin: false,
      photo: photoDe(p), photoRequise: false, reponse: frigo ? 'nombre' : p.type, choix: p.choix || [], min: frigo ? 0 : null, max: frigo ? 4 : null,
      unite: frigo ? '°C' : null, score: frigo ? true : p.score, poids: p.poids || 1, types: [], introuvable: false }; }); }));
// Deux tâches du magasin gardées par le cockpit (con_controle) : la photo des bons de commande (dans aucun type pour l'instant),
// et une tâche introuvable chez TF Buddy.
TACHE[3920] = { tache: 3920, ref: 't3920', nom: 'Photo des bons de commande imprimés sur le comptoir', nomNl: null, module: 'visuel', moduleNom: null, magasin: true,
  photo: 'obligatoire', photoRequise: true, reponse: 'aucune', choix: [], min: null, max: null, unite: null, score: false, poids: 1, types: [], introuvable: false };
TACHE[3921] = { tache: 3921, ref: 't3921', nom: 'Dégustation de galettes', nomNl: null, module: 'visuel', moduleNom: null, magasin: true,
  photo: 'obligatoire', photoRequise: false, reponse: 'aucune', choix: [], min: null, max: null, unite: null, score: false, poids: 1, types: [], introuvable: true };
Object.values(TACHE).forEach(c => { c.moduleNom = MODNOM[c.module] || c.module; });

// Le cadre : chaque type à liste fixe a son formulaire écrit dans TF Buddy, et sa checklist résolue d'après les tâches.
const point = (c) => Object.assign({ ref: c.ref, libelle: c.nom, photo: c.photo !== 'aucune', pct: c.reponse === 'pct', type: c.reponse, score: c.reponse !== 'aucune' && c.reponse !== 'texte' && c.score, poids: c.poids },
  c.reponse === 'nombre' ? { min: c.min, max: c.max, unite: c.unite } : {}, c.nomNl ? { libelle_nl: c.nomNl } : {}, { photoExigee: c.photo === 'obligatoire', tfb: c.tache, introuvable: c.introuvable });
let cl = 212;
const TYPES = DEF.types.map(t => {
  const o = Object.assign({}, t, t.code === 'reguliere' ? { mode: 'au_choix' } : {});
  if (t.dynamique) { return Object.assign(o, { tfbChecklistId: null, formulaire: [] }); }
  o.formulaire = []; o.tfbChecklistId = cl++;
  o.checklist = t.checklist.map(m => ({ id: m.id, nom: m.nom, nom_nl: m.nom_nl, points: m.points.map(p => { const c = TACHE[ID[p.ref]];
    o.formulaire.push({ tache: c.tache, module: m.id, nom: c.nom }); if (!c.types.includes(t.nom)) { c.types.push(t.nom); } return point(c); }) }));
  return o;
});
const CADRE = { mois: '2026-12', types: TYPES, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard };
const CONTROLES = { controles: Object.values(TACHE).sort((a, b) => norme(a.moduleNom).localeCompare(norme(b.moduleNom)) || norme(a.nom).localeCompare(norme(b.nom)) || a.tache - b.tache), lu: '2026-12-10 07:00:00' };
// Le cache des tâches TF Buddy (sans la tâche introuvable) : les tâches de visite, sous-catégorie = leur module, sans fréquence.
const CATALOGUE = Object.values(TACHE).filter(c => !c.introuvable).map(c => ({ tache: c.tache, nom: c.nom, nomNl: c.nomNl, actif: true, photoRequise: c.photoRequise,
  sousCategorie: c.magasin ? '1.2.03 Période de Fêtes' : c.moduleNom, frequence: c.magasin ? 'chaque jour 11:00' : null, magasin: c.magasin }));
const chercher = u => { const q = u.searchParams.get('q') || '', code = u.searchParams.get('type') || '', t = TYPES.find(x => x.code === code) || null;
  const dans = {}; (t ? t.formulaire : []).forEach(l => { dans[l.tache] = l.module; });
  const taches = CATALOGUE.filter(c => !norme(q) || norme(c.nom).includes(norme(q))).sort((a, b) => norme(a.nom).localeCompare(norme(b.nom)) || a.tache - b.tache).slice(0, 20)
    .map(c => Object.assign({}, c, { dejaDans: dans[c.tache] || null }));
  return { taches, q, type: t ? code : null }; };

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
const json = (r, o) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(o) });
const TYPES_MIME = { '.html': 'text/html', '.js': 'application/javascript', '.mjs': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.webmanifest': 'application/manifest+json' };
// Un fichier du site assemblé : le premier dossier public des domaines qui l'a.
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  const appels = [];
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      appels.push(m + ' ' + u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search);
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (/\/visites\/cadre$/.test(u.pathname)) { return json(r, CADRE); }
      if (/\/visites\/controles$/.test(u.pathname)) { return json(r, CONTROLES); }
      if (/\/visites\/taches-tfb$/.test(u.pathname)) { return json(r, chercher(u)); }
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
  p.on('pageerror', e => console.log('pageerror:', e.message));
  const clic = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('button,a')].find(x => new RegExp(s, 'i').test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  // Une capture du panneau de l'onglet (la liste des types et le type ouvert), à sa hauteur entière.
  const vue = async (f) => { await p.waitForTimeout(300);
    const h = await p.evaluate(() => document.querySelector('.sva-panneau').getBoundingClientRect().bottom + window.scrollY);
    await p.setViewportSize({ width: 1440, height: Math.min(Math.ceil(h) + 40, 8000) }); await p.waitForTimeout(200);
    await (await p.$('.sva-panneau')).screenshot({ path: OUT + f }); await p.setViewportSize({ width: 1440, height: 1000 }); console.log('·', f); };

  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  await p.waitForFunction(() => [...document.querySelectorAll('button')].some(e => /^\s*Types de visite\s*$/.test(e.textContent)), null, { timeout: 30000 });
  await clic('^Types de visite$');
  await p.waitForSelector('.sva-l2-tab', { timeout: 30000 });
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-g tr')].find(e => /Hygiène et/.test(e.textContent)).click());
  await p.waitForFunction(() => /Hygiène et qualité/.test(document.querySelector('.sva-ty-d h3').textContent));
  await p.waitForFunction(() => /visite seulement/.test(document.querySelector('.sva-l2-tab').textContent));

  // ——— AVANT : le type « Hygiène et qualité » tel que codé au lot 2 (ajout tâche par tâche).
  await vue('avant-type.png');

  // Les morceaux communs, aux classes du cockpit.
  await p.evaluate(() => {
    const seg = (a, b, on) => { const s = [...document.querySelectorAll('.sva-ty-d button')].find(e => /^Sur place$/.test(e.textContent.trim())).parentNode.cloneNode(true);
      const bs = [...s.querySelectorAll('button')]; const on1 = bs.find(x => x.className.includes('on')) || bs[2]; const cl = on1.className;
      bs.forEach(x => { x.className = cl.replace(/\bon\b/, '').trim(); }); bs[2].remove(); bs[0].textContent = a; bs[1].textContent = b; bs[on].className = cl; return s.outerHTML; };
    document.head.insertAdjacentHTML('beforeend', '<style>.mq td{white-space:normal!important}.mq th{text-align:left}.mq select.mko-inp{height:32px}</style>');
    window.M = { seg };
  });

  // ——— APRÈS 1 : le type ouvert, avec « Assistant du type » et « Ajouter : une tâche | une checklist TF Buddy ».
  await p.evaluate(() => {
    const h3 = document.querySelector('.sva-ty-d h3');
    h3.style.display = 'flex'; h3.style.justifyContent = 'space-between'; h3.style.alignItems = 'center';
    h3.insertAdjacentHTML('beforeend', '<button class="mko-pied-btn">Assistant du type</button>');
    const aj = document.querySelector('.sva-l2-aj'), t = aj.firstElementChild;
    t.outerHTML = `<div style="display:flex;gap:12px;align-items:center"><b>Ajouter</b>${M.seg('Une tâche', 'Une checklist TF Buddy', 0)}</div>`;
  });
  await vue('apres-type.png');

  // ——— APRÈS 2 : « Une checklist TF Buddy » : la checklist cherchée, ouverte, ses tâches cochées et leur module.
  await p.evaluate(() => {
    const aj = document.querySelector('.sva-l2-aj');
    const modSel = (v) => `<select class="mko-inp" style="height:30px;width:210px"><option>Hygiène</option><option>Qualité</option><option>Nettoyage</option><option ${v ? 'selected' : ''}>Période de Fêtes · nouveau</option></select>`;
    const ligne = (nom) => `<tr><td style="width:1%"><input type="checkbox" checked></td><td>${nom}</td><td>aussi au magasin</td><td>obligatoire</td><td>OK / écart / N/A</td><td>${modSel(true)}</td></tr>`;
    aj.innerHTML = `<div style="display:flex;gap:12px;align-items:center"><b>Ajouter</b>${M.seg('Une tâche', 'Une checklist TF Buddy', 1)}</div>
      <input class="mko-inp" value="fêtes" placeholder="Chercher une checklist TF Buddy…">
      <table class="mko-tab sv-tab sva-ptab sva-ty-tab mq"><tbody>
        <tr class="clic"><td><b style="color:var(--color-primary)">1.2.03 · Période de Fêtes</b></td><td>3 tâches</td><td>samedi, dimanche, chaque jour · 11:00</td><td class="sva-l2-dans">ouverte</td></tr>
      </tbody></table>
      <table class="mko-tab sv-tab sva-ptab sva-ty-tab mq" style="margin-top:8px"><thead><tr><th></th><th>Tâche</th><th>Tâche TF Buddy</th><th>Photo</th><th>Réponse</th><th>Module</th></tr></thead><tbody>
        ${ligne('Dégustation de bûches')}${ligne('Dégustation de galettes')}${ligne('Photo des bons de commande imprimés sur le comptoir')}
      </tbody></table>
      <small class="sva-ty-aide">Tâches du magasin : la visite les contrôle telles quelles, le cockpit ne les change pas dans TF Buddy. Elles entrent dans la checklist « Visite · Hygiène et qualité » à l'enregistrement du type.</small>
      <div class="sva-ty-btns"><button class="cx-btn prim">Ajouter 3 tâches au type</button><button class="mko-pied-btn">Fermer</button></div>`;
  });
  await vue('apres-checklist.png');

  // ——— L'assistant, en 4 étapes, à la place du type ouvert ; un brouillon « Hygiène renforcée » dans la liste.
  const REG_HTML = await p.evaluate(() => document.querySelector('.sva-ty-reg').outerHTML);
  await p.evaluate(() => {
    const rows = [...document.querySelectorAll('.sva-ty-g tbody tr')], sel = rows.find(e => /Hygiène et/.test(e.textContent));
    const cl = sel.className, nv = sel.cloneNode(true); rows.forEach(r => { r.className = r.className.replace(cl, '').trim(); });
    nv.className = cl; const td = nv.querySelectorAll('td'); td[0].textContent = 'Hygiène renforcée'; td[1].textContent = 'sur place'; td[2].textContent = '60'; td[3].innerHTML = '<span style="color:var(--color-text-muted)">brouillon</span>';
    rows[rows.length - 1].after(nv);
  });
  const ETAPES = [['Le type', 'Hygiène renforcée · sur place · 60 min'], ['Partir de', 'Hygiène et qualité, 1 checklist TF Buddy'], ['Les contrôles', '14 contrôles · 4 modules'], ['Vérifier et écrire', 'dans TF Buddy']];
  const assistant = async (n, corps, pied) => {
    await p.evaluate(([n, ET, corps, pied]) => {
      const lis = ET.map((e, i) => `<li class="sva-se ${i < n ? 'fait' : i === n ? 'cur' : ''}"${i === n ? ' aria-current="step"' : ''}><span class="sva-pn">${i < n ? '✓' : i + 1}</span><b>${e[0]}</b>${i < n ? `<small>${e[1]}</small>` : ''}</li>`).join('');
      document.querySelector('.sva-ty-d').innerHTML = `<h3 style="display:flex;justify-content:space-between;align-items:center">Nouveau type <small style="font-weight:400;color:var(--color-text-muted)">assistant · rien n'est écrit dans TF Buddy avant la dernière étape</small></h3>
        <nav class="sva-stepper" style="border:0;padding:4px 0 14px;overflow:visible"><ol class="sva-setapes" style="grid-template-columns:repeat(4,1fr);min-width:0;margin:0">${lis}</ol></nav>
        ${corps}<div class="sva-ty-btns" style="margin-top:16px">${pied}</div>`;
    }, [n, ETAPES, corps, pied]);
  };

  // Étape 1 : le type (les réglages du type, comme dans l'éditeur).
  await assistant(0, REG_HTML, '<button class="cx-btn prim">Suivant</button><button class="mko-pied-btn">Annuler</button>');
  await p.evaluate(() => { const r = document.querySelector('.sva-ty-d .sva-ty-reg'); r.querySelector('input').value = 'Hygiène renforcée';
    const d = r.querySelector('input[type=number]'); if (d) { d.value = '60'; }
    const bs = [...r.querySelectorAll('button')].filter(b => /^(Sur place|Visio|Au choix)$/.test(b.textContent.trim())); const cl = (bs.find(b => /\bon\b/.test(b.className)) || bs[0]).className;
    bs.forEach(b => { b.className = cl.replace(/\bon\b/, '').trim(); }); bs[0].className = cl; });
  await vue('apres-assistant-1.png');

  // Étape 2 : partir de rien, d'un type, de checklists TF Buddy (plusieurs sources à la fois).
  const boite = (coche, titre, aide, plus = '') => `<div style="border:1px solid var(--color-border-secondary,#e3dbd2);border-radius:10px;padding:12px 14px;margin-bottom:10px;background:${coche ? '#FBF8F4' : '#fff'}">
    <label style="display:flex;gap:8px;align-items:center;font-weight:700"><input type="checkbox" ${coche ? 'checked' : ''}>${titre}</label>
    <small class="sva-ty-aide" style="margin-left:24px">${aide}</small>${plus ? `<div style="margin:8px 0 0 24px">${plus}</div>` : ''}</div>`;
  await assistant(1,
    boite(false, 'De rien', 'Les contrôles s\'ajoutent un par un à l\'étape suivante.')
    + boite(true, 'D\'un type de visite', 'Ses contrôles sont repris : les mêmes tâches TF Buddy, rien n\'est recréé.',
      '<select class="mko-inp" style="height:34px;width:280px"><option>Hygiène et qualité · 12 contrôles</option></select>')
    + boite(true, 'De checklists TF Buddy', 'Les tâches que le magasin fait déjà : la visite les contrôle telles quelles.',
      `<input class="mko-inp" value="fêtes" placeholder="Chercher une checklist TF Buddy…" style="width:280px">
       <table class="mko-tab sv-tab sva-ptab sva-ty-tab mq" style="margin-top:8px"><tbody>
         <tr><td style="width:1%"><input type="checkbox" checked></td><td>1.2.03 · Période de Fêtes</td><td>3 tâches</td><td>samedi, dimanche, chaque jour · 11:00</td></tr>
       </tbody></table>`)
    + '<p class="sva-ty-pied">15 contrôles proposés à l\'étape suivante.</p>',
    '<button class="cx-btn prim">Suivant</button><button class="mko-pied-btn">Précédent</button><button class="mko-pied-btn">Annuler</button>');
  await vue('apres-assistant-2.png');

  // Étape 3 : les contrôles proposés, groupés par module, à garder ou non ; les réglages comme dans l'éditeur ; l'ajout d'une tâche.
  const H = DEF.types.find(t => t.code === 'hygiene');
  const ligneC = (coche, nom, de, tfb, photo, rep) => `<tr${coche ? '' : ' style="color:var(--color-text-muted)"'}><td style="width:1%"><input type="checkbox" ${coche ? 'checked' : ''}></td><td class="sva-l2-poi"><span class="sva-l2-h">⋮⋮</span></td><td>${nom}</td><td>${de}</td><td>${tfb}</td><td>${photo}</td><td>${rep}</td><td>×1</td></tr>`;
  const groupe = (nom, n) => `<tr><td colspan="8" style="background:#FBF8F4;font-weight:400">${nom} · ${n}</td></tr>`;
  let rows = '';
  H.checklist.forEach(m => { rows += groupe(m.nom, m.points.length - (m.id === 'qualite' ? 1 : 0));
    m.points.forEach(pt => { rows += ligneC(pt.ref !== 'allergenes', pt.libelle, 'Hygiène et qualité', 'visite seulement', pt.photo ? 'facultative' : 'aucune', 'OK / écart / N/A'); }); });
  rows += groupe('Période de Fêtes <small style="color:var(--color-text-muted)">nouveau module</small>', 3);
  ['Dégustation de bûches', 'Dégustation de galettes', 'Photo des bons de commande imprimés sur le comptoir'].forEach(n => { rows += ligneC(true, n, '1.2.03', 'aussi au magasin', 'obligatoire', 'OK / écart / N/A'); });
  await assistant(2,
    `<table class="mko-tab sv-tab sva-ptab sva-ty-tab mq"><thead><tr><th></th><th></th><th>Contrôle</th><th>Vient de</th><th>Tâche TF Buddy</th><th>Photo</th><th>Réponse</th><th>Score</th></tr></thead><tbody>${rows}</tbody></table>
     <div class="sva-l2-aj"><b>Ajouter un contrôle</b><input class="mko-inp" placeholder="Chercher une tâche TF Buddy, ou taper le nom d'un contrôle à créer…"></div>
     <p class="sva-ty-pied">14 contrôles gardés sur 15 · 4 modules. Une ligne s'ouvre d'un clic pour régler sa photo, sa réponse et son score.</p>`,
    '<button class="cx-btn prim">Suivant</button><button class="mko-pied-btn">Précédent</button><button class="mko-pied-btn">+ Module</button>');
  await vue('apres-assistant-3.png');

  // Étape 4 : ce qui sera écrit, puis le bouton qui écrit.
  const kv = (k, v) => `<tr><td style="width:34%;color:var(--color-text-muted)">${k}</td><td>${v}</td></tr>`;
  await assistant(3,
    `<table class="mko-tab sv-tab sva-ptab sva-ty-tab mq"><tbody>
      ${kv('Type', 'Hygiène renforcée · sur place · 60 min · inopinée · rapport automatique : non')}
      ${kv('Checklist TF Buddy', '« Visite · Hygiène renforcée » — nouvelle')}
      ${kv('Contrôles', '14, dans 4 modules : Hygiène 5, Qualité 3, Nettoyage 3, Période de Fêtes 3')}
      ${kv('Tâches de visite reprises', '11, de « Hygiène et qualité » — aucune recréée')}
      ${kv('Tâches du magasin', '3, de « 1.2.03 · Période de Fêtes » — jamais modifiées')}
      ${kv('Tâches créées', '0')}
    </tbody></table>
    <p style="margin:14px 0 6px;font-weight:700">Ce qui part dans TF Buddy</p>
    <ol style="margin:0;padding-left:20px;line-height:1.7">
      <li>Créer la checklist « Visite · Hygiène renforcée », sans poste ni heure.</li>
      <li>Y ajouter les 14 tâches.</li>
      <li>Les ranger dans l'ordre des contrôles.</li>
      <li>Relire la checklist : le type n'est enregistré que si l'ordre relu est le bon.</li>
    </ol>`,
    '<button class="cx-btn prim">Écrire dans TF Buddy</button><button class="mko-pied-btn">Précédent</button>');
  await vue('apres-assistant-4.png');

  console.log('appels /api/ (tous servis en local) :', appels.length);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
