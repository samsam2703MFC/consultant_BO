/* Lot 2, Task 6 : capture RÉELLE de la tablette (reel-tablette.png), à comparer à la maquette apres-tablette.png (generer.js) :
 * l'étape « Visuel » du contrôle guidé, où la photo des bons de commande (contrôle « sans réponse », photo obligatoire) est
 * prise : « vu : la photo suffit », hors score.
 * TOUT EST LOCAL : aucune requête ne quitte la machine. La tablette (consultant/public/controle/index.html, visites.js en mode
 * tablette) est ouverte à une adresse fictive (http://cockpit.local/consulant_bo/controle/) dont chaque fichier est lu dans ce
 * dépôt, comme le site assemblé ; la garde (garde.js) est doublée ; toute autre adresse est refusée.
 * L'API est simulée : GET /visites/app rend la forme de ep_visites_app (src/visites.php) — les types livrés (../defauts.php),
 * une visite régulière en cours dont la checklist gelée est la Visuel livrée, la photo des bons de commande ajoutée en fin de
 * module comme dans reel.js (tâche 3920 : « sans réponse », photo obligatoire, hors score) ; deux photos prises ; le point
 * « Intérieur » noté OK ; les étapes ne bloquent pas (réglage etapesBloquantes), pour aller droit à Visuel. Toute autre lecture
 * rend {} ; aucune écriture n'est faite.
 * Sont des EXEMPLES : le magasin (« Magasin A »), le consultant, la visite (501), le numéro de tâche, les heures et les deux
 * photos (des aplats, pas de vraies photos). Le libellé des bons de commande est réel (consultant/bin/checklist_periode_fetes.php).
 * Régénérer : node consultant/docs/maquettes/types-visite/lot2/reel-tablette.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());

const REG = DEF.types.find(t => t.code === 'reguliere');
const VISUEL = JSON.parse(JSON.stringify(REG.checklist.find(m => m.id === 'visuel')));
const BONS = { ref: 't3920', libelle: 'Photo des bons de commande imprimés sur le comptoir', photo: true, pct: false, type: 'aucune', score: false, poids: 1,
  photoExigee: true, tfb: 3920, introuvable: false };
VISUEL.points.push(BONS);
const VID = 501, SHOP = '1', JOUR = '2026-12-10';
const VISITE = { id: VID, client_id: 'v501', shop: SHOP, consultant: 'c1', consultantNom: 'Consultant A', prevu_le: JOUR, debut_h: '09:00', duree_min: 90,
  motif: null, statut: 'en_cours', commence_a: JOUR + ' 09:05:00', termine_a: null, sentiment: null, positif: null, notes: null, meteo: null, execution: null,
  clients: null, causes: [], diagnostic: null, reco: null, type: 'reguliere', ics_seq: 0, maj_le: JOUR + ' 09:30:00', mode: 'sur_place', visioLien: null,
  checklist: [VISUEL], score: null, annoncee: true, prep: null, prepEnvoyeeLe: null, odjEnvoyeLe: null, rapportStatut: null, rapportEnvoyeLe: null,
  rapportLuLe: null, budgetCa: null, evaluation: null, personnel: null, outils: null };
const photo = (n, ref, h) => ({ id: n, client_id: 'ph' + n, visite_id: VID, shop: SHOP, plan_id: null, ref, genre: 'point', chemin: 'uploads/visites/ph' + n + '.svg',
  prise_a: JOUR + ' ' + h, par: 'Consultant A', reperes: [] });
const APP = { role: 'consultant', id: 'c1', shop: null, maintenant: JOUR + ' 09:30',
  boutiques: [{ id: SHOP, nom: 'Atelier - Magasin A', court: 'Magasin A', feu: 'vert', motifs: [], visiteEnCours: VID }],
  consultants: [{ id: 'c1', nom: 'Consultant A', profil: '', profilNom: '' }],
  visites: [VISITE],
  points: [{ visite_id: VID, module: 'visuel', ref: 'interieur', libelle: '', etat: 'ok', note: null, valeur: null, commentaire: null, causes: [], reponse: null, maj_le: JOUR + ' 09:20:00' }],
  photos: [photo(1, 'interieur', '09:18:00'), photo(2, 't3920', '09:24:00')], plans: [], msp: {}, equipe: {},
  checklist: REG.checklist, types: DEF.types, cadre: [], taches: [], delaisPoints: { P0: 2, P1: 7, P2: 14 }, causes: {}, causesDiag: {},
  // Le réglage « Suivant refuse tant qu'il en reste » levé (Réglages › Contrôle guidé) : la capture va droit à l'étape Visuel.
  seuils: { etapesBloquantes: { photos_ext: false, photos_int: false, 'mod:*': false, pistes: false, constat: false, meteo: false, evaluation: false, outils: false } },
  reperesNiveaux: [], langues: {}, frequence: {}, rayons: [] };
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
// Une photo : un aplat de la couleur des vignettes de la maquette.
const APLAT = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="300"><rect width="400" height="300" fill="#d9d0c7"/></svg>';
const json = (r, o) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(o) });
const TYPES_MIME = { '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.svg': 'image/svg+xml', '.json': 'application/json',
  '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1180, height: 820 }, deviceScaleFactor: 2 });
  const appels = [];
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      appels.push(m + ' ' + u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search);
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (/\/visites\/app$/.test(u.pathname)) { return json(r, APP); }
      return json(r, {});
    }
    if (/\/uploads\/visites\//.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'image/svg+xml', body: APLAT }); }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (TYPES_MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  await p.goto(BASE + 'controle/?id=c1#controle/' + VID, { waitUntil: 'load' });
  const etape = re => p.evaluate(s => { const e = [...document.querySelectorAll('[data-a="etape"]')].find(x => new RegExp(s).test(x.textContent)); if (!e) { throw new Error('étape introuvable : ' + s); } e.click(); }, re);
  // L'intérieur dans la barre du bas, puis son étape Visuel.
  await p.waitForFunction(() => [...document.querySelectorAll('[data-a="etape"]')].some(x => /Intérieur/.test(x.textContent)), null, { timeout: 30000 });
  await etape('Intérieur');
  await p.waitForFunction(() => [...document.querySelectorAll('[data-a="etape"]')].some(x => /Visuel/.test(x.textContent)), null, { timeout: 10000 });
  await etape('Visuel');
  await p.waitForFunction(() => /bons de commande/.test(document.body.textContent), null, { timeout: 10000 });
  await p.waitForTimeout(600);
  // L'écran assez haut pour tout l'étape : la barre du bas, fixe, ne cache plus la photo des bons de commande.
  const h = await p.evaluate(() => document.documentElement.scrollHeight);
  if (h > 820) { await p.setViewportSize({ width: 1180, height: Math.min(h + 20, 4000) }); await p.waitForTimeout(400); }
  await p.screenshot({ path: OUT + 'reel-tablette.png', fullPage: true });
  console.log('· reel-tablette.png');
  console.log('appels /api/ (tous servis en local) :', appels.length); appels.forEach(a => console.log('  ', a));
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
