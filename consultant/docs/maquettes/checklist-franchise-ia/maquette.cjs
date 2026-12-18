/* La checklist entière au franchisé, « Corriger via IA » au consultant — MAQUETTE (18/12/2026, Sam : « du côté franchisé
 * ils doivent aussi pouvoir voir l'entière checklist et tâches et les réponses données ; côté consultant avec un bouton
 * corriger via IA »). Rien du code n'est changé : les vraies pages sont ouvertes au banc, l'« après » y est posé par le
 * script.
 *   1. Le franchisé : le vrai dashboard (Plan d'action › le rapport de visite, banc des vidéos, panel/tools/videos/mock.js).
 *      avant-franchise.png (la checklist n'est qu'un compte), apres-1-franchise.png (toute la checklist, module par module, et
 *      la revue du contrôle qualité : la photo, le score sur 5 et la note du contrôleur de chaque produit).
 *   2. Le consultant : la vraie étape 5 « Le rapport » du cockpit (banc de ../types-visite/lot3/reel-rapport.js, le vrai
 *      code sur SQLite). avant-consultant.png (la carte « La checklist » : les écarts), apres-2-consultant.png (tous les
 *      points et leur réponse, « Corriger via IA », la revue du contrôle qualité : photo et score lus, « Pourquoi ? », Corriger via IA, Valider), apres-3-ia.png
 *      (les propositions de l'IA, à accepter une par une).
 * Sont des EXEMPLES : Magasin A, Consultant A, les points, les réponses et les commentaires.
 *   node consultant/docs/maquettes/checklist-franchise-ia/maquette.cjs */
const { chromium } = require('playwright');
const fs = require('fs'), os = require('os'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', L3 = path.join(__dirname, '../types-visite/lot3'), R = path.join(__dirname, '../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(L3, '../defauts.php')]).toString());
const PREP = JSON.parse(execFileSync('php', [path.join(L3, 'rapport.php')], { stdio: ['ignore', 'pipe', 'ignore'] }).toString()).preparation;

/* ——— Le vrai code de l'étape 5, sur une base SQLite par état (reel-rapport.php). ——— */
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'reel-rapport-'));
let DB = null;
const php = (args, entree) => execFileSync('php', [path.join(L3, 'reel-rapport.php'), ...args], { input: entree == null ? '' : entree, stdio: ['pipe', 'pipe', 'inherit'] }).toString();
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
    await p.waitForFunction(() => [...document.querySelectorAll('[data-screen] tr')].some(e => /Adapter le rapport/.test(e.textContent)), null, { timeout: 30000 });
    await p.evaluate(() => { [...document.querySelectorAll('[data-screen] tr')].find(x => /Adapter le rapport/.test(x.textContent)).click(); });
    await p.waitForTimeout(800);
    const suite = await p.$('.sva-act button.prim'); if (suite && /Adapter le rapport/.test(await suite.textContent())) { await suite.click(); }
    await p.waitForSelector('.sva-rap', { timeout: 30000 }); await p.waitForTimeout(400);
  };
  const coupe = async (sel, f, marge) => {
    const bb = await p.evaluate(s => { const e = document.querySelector(s); e.scrollIntoView({ block: 'start' }); const r = e.getBoundingClientRect(); return { x: r.x + scrollX, y: r.y + scrollY, w: r.width, h: r.height }; }, sel);
    const m = marge || 12; const v = p.viewportSize();
    if (bb.y + bb.h + m > v.height) { await p.setViewportSize({ width: v.width, height: Math.ceil(bb.y + bb.h + m + 20) }); await p.waitForTimeout(200); }
    await p.screenshot({ path: OUT + f, clip: { x: Math.max(0, bb.x - m), y: Math.max(0, bb.y - m), width: bb.w + 2 * m, height: bb.h + 2 * m }, fullPage: true });
    console.log('·', f);
  };

  /* ——— 2. Le consultant : l'étape 5, la carte « La checklist ». ——— */
  etat('sans'); await ouvrir();
  await p.evaluate(() => { const c = [...document.querySelectorAll('.mko-carte')].find(x => /La checklist/i.test(x.querySelector('.mko-lab').textContent)); c.id = 'ck-carte'; c.parentElement.id = 'ck-col'; });
  await coupe('#ck-col', 'avant-consultant.png');
  const PTS = [
    ['Vitrine', 'Tartes — aspect, fraîcheur', 'ko', 'Écart', 'deux tartes de la veille en vitrine', 'Deux tartes de la veille étaient encore en vitrine.'],
    ['Vitrine', 'Viennoiserie — vitrine pleine à 16 h', 'ko', 'Écart', 'vitrine a moitie vide a 16h', 'La vitrine des viennoiseries était à moitié vide à 16 h.'],
    ['Vitrine', 'Pains — rangés par famille', 'ok', 'Conforme', '', ''],
    ['Prix', 'Étiquettes et prix conformes au référentiel', 'ko', 'Écart', 'etiquettes manquent sur 3 produit, voir photo', 'Trois produits n’avaient pas d’étiquette (voir la photo).'],
    ['Prix', 'Affiche de la gamme en place', 'ok', 'Conforme', 'ok', ''],
    ['Hygiène', 'Plans de travail propres', 'ok', 'Conforme', 'propre mais le frigo 2 est sale derière', '!'],
    ['Hygiène', 'Relevé des températures à jour', 'ok', 'Oui · 3 °C', '', ''],
  ];
  const mods = [...new Set(PTS.map(x => x[0]))];
  const css = `<style>
    #ck-carte .ck-ia{margin-left:auto;height:28px;padding:0 12px;border:1px solid var(--line);border-radius:8px;background:#fff;font:inherit;font-size:12.5px;color:var(--ink);cursor:pointer}
    #ck-carte .ck-ia b{color:var(--accent);font-weight:400}
    #ck-carte .ck-m{margin:10px 0 2px;font-size:10.5px;letter-spacing:.12em;text-transform:uppercase;color:var(--muted)}
    #ck-carte .ck-p{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:2px 10px;padding:6px 0;border-bottom:1px solid var(--row-line,#eee);font-size:12.5px}
    #ck-carte .ck-p .r{text-align:right;white-space:nowrap}.ok{color:var(--green)}.ko{color:var(--stop,#9b1324)}.mu{color:var(--muted)}
    #ck-carte .ck-p small{grid-column:1/-1;color:var(--muted);font-size:12px}
    #ck-carte .ck-pr{grid-column:1/-1;margin-top:4px;padding:6px 8px;border:1px solid var(--line);border-radius:8px;background:#fff;font-size:12px}
    #ck-carte .ck-pr s{color:var(--muted)}#ck-carte .ck-pr .n{display:block;margin-top:2px;color:var(--ink)}
    #ck-carte .ck-pr .b{display:flex;gap:6px;margin-top:6px}#ck-carte .ck-pr .b button{height:24px;padding:0 10px;border:1px solid var(--line);border-radius:6px;background:#fff;font:inherit;font-size:11.5px;cursor:pointer}
    #ck-carte .ck-pr .b button.p{border-color:var(--accent);background:var(--accent);color:#fff}
    #ck-carte .ck-pr .q{display:block;color:var(--prize-ink,#8a6d1c)}
    #ck-carte .ck-note{margin-top:8px;font-size:11.5px;color:var(--muted)}
  </style>`;
  const liste = ia => mods.map(m => `<div class="ck-m">${m}</div>` + PTS.filter(x => x[0] === m).map(x => {
    const cls = x[2] === 'ok' ? 'ok' : 'ko';
    let pr = '';
    if (ia && x[5] === '!') { pr = `<div class="ck-pr"><span class="q">Conforme, mais le commentaire parle d’un problème : à vérifier.</span><div class="b"><button type="button">Passer en écart</button><button type="button">Laisser conforme</button></div></div>`; }
    else if (ia && x[5]) { pr = `<div class="ck-pr"><s>${x[4]}</s><span class="n">${x[5]}</span><div class="b"><button type="button" class="p">Accepter</button><button type="button">Garder le mien</button></div></div>`; }
    const com = x[4] && !(ia && x[5] && x[5] !== '!') ? `<small>« ${x[4]} »</small>` : '';
    return `<div class="ck-p"><span>${x[1]}</span><span class="r ${cls}">${x[3]}</span>${com}${pr}</div>`;
  }).join('')).join('');
  const poser = async ia => p.evaluate(([css, h, ia]) => {
    const c = document.getElementById('ck-carte');
    c.querySelector('.mko-ct').innerHTML = `<span class="mko-lab">La checklist</span><span class="mko-mini">4 / 7 conformes · le franchisé la lit en entier</span>`
      + `<button type="button" class="ck-ia">${ia ? '<b>4 propositions</b> · Tout accepter' : 'Corriger via IA'}</button>`;
    c.querySelector('.mko-ct').style.cssText = 'display:flex;align-items:center;gap:10px;flex-wrap:wrap';
    c.querySelector('.mko-corps').innerHTML = css + h + (ia ? '<div class="ck-note">L’IA corrige l’orthographe et la tournure, et signale une réponse qui contredit son commentaire. Elle ne change ni une réponse ni une note : rien ne change sans votre clic.</div>' : '');
  }, [css, liste(ia), ia]);
  // La revue du contrôle qualité (18/12/2026, Sam : « rajouter une revue des contrôles qualité 1 - 2 - 3 / 5 », « il faut
  // seulement la photo, le score et la note du contrôleur », puis « le but n'est pas de changer la note des contrôles qualité,
  // c'est demander au franchisé pourquoi ça a été fait comme ça, rajouter une note (bouton corriger l'orthographe et mettre en
  // forme via IA), valider, c'est tout ») : pour chaque produit, la photo et le score de la tablette d'autocontrôle, LUS (le
  // consultant ne les change pas) ; dessous, la note : la réponse du franchisé à « pourquoi ? », « Corriger via IA » (orthographe
  // et mise en forme, dans la case) et « Valider ».
  const IMG = path.join(R, 'panel/docs/maquettes/posts-autres-produits/img/');
  const photo = f => 'data:image/webp;base64,' + fs.readFileSync(IMG + f).toString('base64');
  const QC = [[photo('buche-praline.webp'), 4, 'Pâte bien cuite, garniture régulière.'], [photo('eclair-chocolat.webp'), 2, 'Éclairs faits la veille au soir par l’apprenti, le pâtissier était absent. Glaçage refait ce matin.'], [photo('buche-chocolat.webp'), 5, '']];
  // La note telle que le consultant l'a tapée, puis telle que l'IA la rend (orthographe et mise en forme ; le sens ne change pas).
  const BRUT = ['', 'eclair fait hier soir par l aprenti , patissier absent. glacage refait ce matin', ''];
  const cssQc = `<style>
    #qc-carte .qc-l{display:grid;grid-template-columns:72px minmax(0,1fr);gap:12px;align-items:start;padding:10px 0;border-bottom:1px solid var(--row-line,#eee);font-size:12.5px}
    #qc-carte .qc-l:last-child{border-bottom:0}
    #qc-carte img{width:72px;height:72px;object-fit:cover;border-radius:6px;background:#f2f0ec}
    #qc-carte .qc-s{display:flex;align-items:baseline;gap:8px}#qc-carte .qc-s b{font-weight:400;font-size:14px}
    #qc-carte .qc-s small{color:var(--muted);font-size:11.5px}
    #qc-carte .qc-ok{color:#2e7d4f}#qc-carte .qc-ko{color:var(--accent)}
    #qc-carte .qc-q{margin-top:6px;color:var(--muted);font-size:11.5px}
    #qc-carte .qc-t{margin-top:4px;min-height:40px;padding:7px 9px;border:1px solid var(--line);border-radius:8px;background:#fff;line-height:1.4}
    #qc-carte .qc-t.vide{color:var(--muted)}
    #qc-carte .qc-b{display:flex;gap:8px;align-items:center;margin-top:6px}
    #qc-carte .qc-b button{height:28px;padding:0 12px;border:1px solid var(--line);border-radius:8px;background:#fff;font:inherit;font-size:12.5px;color:var(--ink)}
    #qc-carte .qc-b button.prim{background:var(--accent);border-color:var(--accent);color:#fff}
    #qc-carte .qc-b small{color:var(--muted);font-size:11.5px}
    #qc-carte .qc-v{margin-top:4px;line-height:1.4}#qc-carte .qc-v small{color:#2e7d4f;font-size:11.5px}
  </style>`;
  const ligneQc = (q, i, etat) => {
    const sc = `<div class="qc-s"><b class="${q[1] >= 3 ? 'qc-ok' : 'qc-ko'}">${q[1]} / 5</b><small>score du contrôle</small></div>`;
    if (i === 0) { return `<div class="qc-l"><img src="${q[0]}" alt="">${'<div>' + sc}<div class="qc-q">Pourquoi ? La réponse du franchisé</div><div class="qc-v">${q[2]} <small>· validée</small></div></div></div>`; }
    const ia = etat === 'ia' && BRUT[i];
    const txt = ia ? q[2] : BRUT[i];
    return `<div class="qc-l"><img src="${q[0]}" alt=""><div>${sc}<div class="qc-q">Pourquoi ? La réponse du franchisé${ia ? ' · corrigée par l’IA' : ''}</div>`
      + `<div class="qc-t${txt ? '' : ' vide'}">${txt || 'Demandez au franchisé pourquoi c’est fait comme ça…'}</div>`
      + `<div class="qc-b"><button type="button">Corriger via IA</button><button type="button" class="prim">Valider</button></div></div></div>`;
  };
  const poserQc = etat => p.evaluate(h => {
    const v = document.getElementById('qc-carte'); if (v) { v.remove(); }
    document.getElementById('ck-carte').insertAdjacentHTML('afterend', h);
  }, cssQc + `<div class="mko-carte" id="qc-carte"><div class="mko-ct"><span class="mko-lab">Revue du contrôle qualité</span><span class="mko-mini">3,7 / 5</span></div><div class="mko-corps">`
    + QC.map((q, i) => ligneQc(q, i, etat)).join('') + `</div></div>`);
  await poser(false); await poserQc('brut'); await coupe('#ck-col', 'apres-2-consultant.png');
  await poser(true); await poserQc('ia'); await coupe('#ck-col', 'apres-3-ia.png');
  await b.close();

  /* ——— 1. Le franchisé : le rapport dans le fil du Plan d'action. ——— */
  const { spawn } = require('child_process');
  const { DEMO, nouveauContexte } = require(path.join(R, 'panel/tools/videos/mock.js'));
  const PORT = +(process.env.FILM_PORT || 8116);
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'ckf-site-'));
  execFileSync('php', [path.join(R, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const srv = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { if ((await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html')).ok) { break; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  const b2 = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b2, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/api/cockpit/dashboard/assistance/demandes**', r => r.fulfill({ json: { demandes: [] } }));
  const q = await ctx.newPage();
  await q.goto('http://127.0.0.1:' + PORT + '/dashboard/?shop=' + DEMO.shop + '&vue=actions');
  await q.waitForSelector('.paf-module .paf-e', { timeout: 15000 }); await q.waitForTimeout(800);
  await q.evaluate(() => document.querySelectorAll('[data-tu="tard"]').forEach(b => { const a = b.closest('.tu-a') || b.parentElement.parentElement; a.remove(); }));
  await q.click('[data-paf="lire"][data-v="11"]'); await q.waitForSelector('.paf-rap');
  await q.evaluate(() => { document.querySelector('.paf-rap').closest('.paf-c, .paf-e > div, .paf-e') .id = 'rap-carte'; });
  const coupeQ = async (f) => {
    const bb = await q.evaluate(() => { const e = document.getElementById('rap-carte'); const r = e.getBoundingClientRect(); return { x: r.x + scrollX, y: r.y + scrollY, w: r.width, h: r.height }; });
    await q.screenshot({ path: OUT + f, clip: { x: bb.x - 12, y: bb.y - 12, width: bb.w + 24, height: bb.h + 24 }, fullPage: true }); console.log('·', f);
  };
  await coupeQ('avant-franchise.png');
  const MODS = [
    ['Vitrine sucrée', 7, 9, [['Bûches — aspect, fraîcheur', 'ok', 'Conforme', ''], ['Éclairs — glaçage net', 'ko', 'Écart', 'Glaçage terne sur les éclairs café.'], ['Tartes — fraîcheur', 'ok', 'Conforme', ''], ['Vitrine pleine à 16 h', 'ko', 'Écart', 'À moitié vide à 16 h.'], ['… 5 autres points conformes', 'x', '', '']]],
    ['Froid', 4, 6, [['Frigo boissons sous 7 °C', 'ko', '9 °C', 'Relevé à 15 h, thermostat pas relevé.'], ['Feuille des températures à jour', 'ko', 'Non', 'Pas de relevé depuis lundi.'], ['… 4 autres points conformes', 'x', '', '']]],
    ['Prix et étiquettes', 6, 8, [['Étiquettes en vitrine sucrée', 'ko', 'Écart', 'Trois produits sans étiquette (voir la photo).'], ['Prix conformes au référentiel', 'ko', 'Écart', 'Éclair café affiché 3,20 € au lieu de 3,40 €.'], ['… 6 autres points conformes', 'x', '', '']]],
    ['Hygiène', 9, 9, null], ['Réserve', 7, 7, null], ['Accueil et équipe', 9, 9, null],
  ];
  const hF = `<style>
    .ckf-h{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap}.ckf-h .paf-f{margin:6px 0 4px}
    .ckf-m{display:flex;justify-content:space-between;align-items:baseline;margin-top:10px;padding:6px 0;border-bottom:1px solid var(--line);font-size:13px;cursor:pointer}
    .ckf-m .n{font-size:12.5px;color:var(--color-text-muted)}.ckf-m .n b{font-weight:400}
    .ckf-m.ferme .n:after{content:" ›";color:var(--color-text-muted)}
  </style>
  <h4>La checklist · 42 / 48 conformes</h4>
  <div class="paf-f" role="group" style="margin:6px 0 4px"><button type="button" class="filter is-on">Tout <span class="paf-n">48</span></button><button type="button" class="filter">Écarts <span class="paf-n">6</span></button><button type="button" class="filter">Conformes <span class="paf-n">42</span></button></div>
  ${MODS.map(([m, ok, t, P]) => `<div class="ckf-m${P ? '' : ' ferme'}"><span>${m}</span><span class="n"><b class="${ok === t ? 'paf-ok' : 'paf-ko'}">${ok} / ${t}</b> conformes</span></div>`
    + (P ? P.map(([l, c, v, com]) => c === 'x' ? `<div class="paf-a"><div class="paf-x">${l}</div><div></div></div>` : `<div class="paf-a"><div>${l}${com ? `<small>${com}</small>` : ''}</div><div class="${c === 'ok' ? 'paf-ok' : 'paf-ko'}">${v}</div></div>`).join('') : '')).join('')}`;
  await q.evaluate(([h, QCF]) => {
    const g = document.querySelector('.paf-rap .paf-grid'); g.insertAdjacentHTML('afterend', h);
    // La revue du contrôle qualité : la case « Contrôle qualité » dit la moyenne sur 5, chaque produit sa note.
    const x = document.querySelector('#rap-carte .paf-x'); if (x) { x.innerHTML = x.innerHTML.replace('contrôle qualité 2 produits conformes sur 3', 'contrôle qualité 3,7 / 5'); }
    const cq = [...g.children].find(d => /Contrôle qualité/.test(d.textContent));
    if (cq) { cq.querySelector('b').textContent = '3,7 / 5'; cq.querySelector('.paf-x').textContent = 'revue de 3 produits'; }
    const h4 = [...document.querySelectorAll('.paf-rap h4')].find(x => /^Contrôle qualité$/i.test(x.textContent.trim()));
    if (h4) {
      h4.textContent = 'Revue du contrôle qualité · 3,7 / 5';
      while (h4.nextElementSibling && h4.nextElementSibling.classList.contains('paf-a')) { h4.nextElementSibling.remove(); }
      h4.insertAdjacentHTML('afterend', QCF.map(([src, n, note]) => `<div class="paf-a" style="grid-template-columns:64px minmax(0,1fr) auto;align-items:start"><img src="${src}" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:6px;background:#f2f0ec"><div style="color:${note ? 'inherit' : 'var(--color-text-muted)'}">${note || 'Pas de note du contrôleur.'}</div><div class="${n >= 3 ? 'paf-ok' : 'paf-ko'}">${n} / 5</div></div>`).join(''));
    }
  }, [hF, QC]);
  await coupeQ('apres-1-franchise.png');
  await b2.close(); srv.kill();
  fs.rmSync(TMP, { recursive: true, force: true });
  console.log('ok');
})().catch(e => { console.error(e); process.exit(1); });
