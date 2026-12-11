/* Lot 3, Tasks 5 et 6 : la tablette RÉELLE — l'accord, l'enregistrement sur place, l'étape « constat » facultative ; la visio
 * au bureau (Task 6) — vérifiée et photographiée, à comparer aux maquettes apres-tablette-accord.png, apres-tablette-enregistrement.png
 * et apres-bureau-visio.png (generer.js) :
 *   reel-tablette-accord.png          la carte « Enregistrer la visite ? », case cochée et nom donné ;
 *   reel-tablette-enregistrement.png  la bande de l'enregistrement (une tranche en attente de réseau), l'étape « Vu sur place et
 *                                     recommandation » facultative ;
 *   reel-tablette-sans-accord.png     une visite d'un type sans rapport automatique : la tablette d'aujourd'hui (avant-tablette-accord.png) ;
 *   reel-bureau-visio.png             une visio ouverte au bureau : la carte Visio, accord coché et nom donné.
 * TOUT EST LOCAL, comme ../lot2/reel-tablette.js : la tablette (consultant/public/controle/, visites.js, visites-enreg.js) est
 * ouverte à une adresse fictive (http://cockpit.local/consulant_bo/controle/) dont chaque fichier est lu dans ce dépôt ; la garde est
 * doublée ; toute autre adresse est refusée. L'API est simulée et garde ce qu'on lui écrit (la visite démarrée, l'accord) pour la
 * relecture : GET /visites/app (la forme de ep_visites_app, `rapportAuto` et `enreg` compris), PUT /visites/{id}, POST
 * /visites/{id}/accord, POST /visites/{id}/audio?segment=&index=, POST /visites/{id}/audio/fin, POST /visites/{id}/audio/fichier ; « réseau coupé » : les appels à
 * l'API échouent comme sans réseau. Le micro est simulé dans la page (getUserMedia, MediaRecorder) : une tranche part quand le
 * script le dit, au lieu de toutes les 60 s ; son contenu est un en-tête WebM de quelques octets, pas du son. Le partage d'écran
 * (getDisplayMedia, une piste vidéo et, sauf « sans son », une piste audio d'onglet) et le mélange (AudioContext) sont simulés de même.
 * Sont des EXEMPLES : Magasin A, Consultant A, Franchisé A, les visites 501 à 508, le lien de visio, le fichier déposé, les heures.
 * Sortie 0 si toutes les vérifications passent, 1 sinon.
 * Lancer : node consultant/docs/maquettes/types-visite/lot3/reel-tablette.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());

const REG = DEF.types.find(t => t.code === 'reguliere');
const JOUR = '2026-12-10', SHOP = '1';
const SANS = { accordLe: null, accordPar: null, statut: null, tranches: 0 };
const visite = (id, o) => Object.assign({ id, client_id: 'v' + id, shop: SHOP, consultant: 'c1', consultantNom: 'Consultant A', prevu_le: JOUR, debut_h: '09:00', duree_min: 90,
  motif: null, statut: 'confirmee', commence_a: null, termine_a: null, sentiment: null, positif: null, notes: null, meteo: null, execution: null,
  clients: null, causes: [], diagnostic: null, reco: null, type: 'reguliere', ics_seq: 0, maj_le: JOUR + ' 08:30:00', mode: 'sur_place', visioLien: null,
  checklist: REG.checklist, score: null, annoncee: true, prep: null, prepEnvoyeeLe: null, odjEnvoyeLe: null, rapportStatut: null, rapportEnvoyeLe: null,
  rapportLuLe: null, budgetCa: null, evaluation: null, personnel: null, outils: null, rapportAuto: true, enreg: Object.assign({}, SANS) }, o);
// Les étapes ne bloquent pas, pour aller droit au constat ; le constat, lui, est bloquant comme le code le livre (BLOQUE_DEFAUT).
const LIBRE = { photos_ext: false, photos_int: false, 'mod:*': false, pistes: false, constat: true, meteo: false, evaluation: false, outils: false };
let VIS = visite(501);
const app = () => ({ role: 'consultant', id: 'c1', shop: null, maintenant: JOUR + ' 09:02',
  boutiques: [{ id: SHOP, nom: 'Atelier - Magasin A', court: 'Magasin A', feu: 'vert', motifs: [], visiteEnCours: VIS.statut === 'en_cours' ? VIS.id : null }],
  consultants: [{ id: 'c1', nom: 'Consultant A', profil: '', profilNom: '' }], visites: [VIS], points: [], photos: [], plans: [], msp: {}, equipe: {},
  checklist: REG.checklist, types: DEF.types, cadre: [], taches: [], delaisPoints: { P0: 2, P1: 7, P2: 14 }, causes: {}, causesDiag: {},
  seuils: { etapesBloquantes: LIBRE }, reperesNiveaux: [], langues: {}, frequence: {}, rayons: [] });

const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
// Le micro simulé : getUserMedia rend un flux vide ; MediaRecorder garde son état et n'émet une tranche que sur emettre().
const MICRO = `(() => {
  // Chaque getUserMedia : un flux et sa piste (que le script peut « terminer », comme iOS qui coupe le micro) ; __micKO : refusé.
  window.__pistes = []; window.__micKO = false;
  // __gumDelai : l'invite du micro qui tarde (ms), pour un double toucher pendant elle (revue finale 3).
  window.__gumDelai = 0;
  const gum = async () => {
    if (window.__gumDelai) { await new Promise(ok => setTimeout(ok, window.__gumDelai)); }
    if (window.__micKO) { throw new DOMException('Permission refusée', 'NotAllowedError'); }
    const piste = new EventTarget(); piste.kind = 'audio'; piste.stop = () => { piste.stopped = true; }; window.__pistes.push(piste);
    return { getTracks: () => [piste], getAudioTracks: () => [piste] };
  };
  // Le partage d'écran (la visio au bureau, Task 6) : une piste vidéo et, sauf __sansSon (case « partager l'audio »
  // décochée, Firefox, Safari), une piste audio de l'onglet. Chaque appel est gardé (__gdm, __gdmFlux).
  window.__gdm = []; window.__gdmFlux = []; window.__sansSon = false;
  const piste = kind => { const x = new EventTarget(); x.kind = kind; x.stop = () => { x.stopped = true; }; return x; };
  const gdm = async (o) => {
    window.__gdm.push(o);
    const v = piste('video'), a = window.__sansSon ? null : piste('audio');
    const f = { getTracks: () => a ? [v, a] : [v], getVideoTracks: () => [v], getAudioTracks: () => a ? [a] : [] };
    window.__gdmFlux.push(f); return f;
  };
  try { Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: gum, getDisplayMedia: gdm } }); } catch (e) { navigator.mediaDevices.getUserMedia = gum; navigator.mediaDevices.getDisplayMedia = gdm; }
  // Le mélange (AudioContext) : chaque source branchée est gardée, la destination a sa piste ; close() est vu.
  window.__ctx = [];
  class FauxCtx {
    constructor() { this.state = 'running'; this.sources = []; window.__ctx.push(this); }
    createMediaStreamDestination() { const x = piste('audio'); this.dest = { stream: { getTracks: () => [x], getAudioTracks: () => [x], melange: true } }; return this.dest; }
    createMediaStreamSource(f) { const s = { flux: f, connect: d => { s.vers = d; } }; this.sources.push(s); return s; }
    close() { this.state = 'closed'; return Promise.resolve(); }
  }
  window.AudioContext = FauxCtx; window.webkitAudioContext = FauxCtx;
  // __recKO : le MediaRecorder refuse de naître (Task 6, revue b).
  window.__recKO = false;
  // Combien de fois le store « audio » est relu en entier (sons compris) : l'écran ne doit jamais le faire.
  window.__getAllAudio = 0;
  const getAll = IDBObjectStore.prototype.getAll;
  IDBObjectStore.prototype.getAll = function () { if (this.name === 'audio') { window.__getAllAudio++; } return getAll.apply(this, arguments); };
  window.__recs = [];
  class FauxRec extends EventTarget {
    constructor(f, o) { if (window.__recKO) { throw new DOMException('Enregistreur refusé', 'NotSupportedError'); } super(); this.stream = f; this.mimeType = (o && o.mimeType) || 'audio/webm'; this.state = 'inactive'; window.__recs.push(this); }
    static isTypeSupported(t) { return /^audio\\/webm/.test(t); }
    start(t) { this.state = 'recording'; this.timeslice = t; }
    pause() { this.state = 'paused'; }
    resume() { this.state = 'recording'; }
    requestData() { this.emettre(); }
    stop() { if (this.state === 'inactive') { return; } this.emettre(); this.state = 'inactive'; setTimeout(() => { const e = new Event('stop'); this.dispatchEvent(e); if (this.onstop) { this.onstop(e); } }, 0); }
    emettre() {
      const data = new Blob([new Uint8Array([0x1a, 0x45, 0xdf, 0xa3, 0x9f, 0x42, 0x86, 0x81, 0x01])], { type: this.mimeType });
      const e = new Event('dataavailable'); e.data = data; this.dispatchEvent(e); if (this.ondataavailable) { this.ondataavailable(e); }
    }
  }
  window.MediaRecorder = FauxRec;
})();`;
const json = (r, o, s) => r.fulfill({ status: s || 200, contentType: 'application/json', body: JSON.stringify(o) });
const MIME = { '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.svg': 'image/svg+xml', '.json': 'application/json',
  '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon' };
const fichier = rel => { for (const d of SOURCES) { const f = path.join(R, d, 'public', rel); if (fs.existsSync(f) && fs.statSync(f).isFile()) { return f; } } return null; };

const resultats = [];
const verifier = (nom, ok, detail) => { resultats.push([nom, !!ok]); console.log((ok ? '  ✓ ' : '  ✗ ') + nom + (ok || !detail ? '' : ' — ' + detail)); };

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1180, height: 820 }, deviceScaleFactor: 2 });
  await c.addInitScript(MICRO);
  const appels = []; let coupe = false; let refus = null;
  // Revue finale : le refus d'une visite (409 pas d'accord, 404 effacée) ; le dépôt en morceaux (délai, refus d'un morceau).
  const REFUS_VIS = {}; let refusFichier = null; let delaiFichier = 0; let remplaceDes = null; let incomplet = false;
  await c.route('**/*', async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    if (u.host !== 'cockpit.local') { return r.abort(); }
    if (/\/api\//.test(u.pathname)) {
      if (coupe) { return r.abort('internetdisconnected'); }
      const chemin = u.pathname.replace(/^.*\/api\/cockpit/, '');
      const brut = r.request().postDataBuffer();
      // Le nom d'un segment porte une part tirée au sort (s1k2x9, revue finale 3) : gardé dans qBrut, retiré de q pour les
      // vérifications d'ordre (segment=s1&index=0) ; de même pour les clés de la fin (segmentsBruts).
      const sansPart = x => String(x).replace(/^(s\d+)[a-z][a-z0-9]{3}$/, '$1');
      const a = { m, chemin, qBrut: u.search, q: u.search.replace(/(segment=s\d+)[a-z][a-z0-9]{3}(?=&)/, '$1'), type: r.request().headers()['content-type'] || '', octets: brut ? brut.length : 0, corps: null };
      if (brut && /json/.test(a.type)) { try { a.corps = JSON.parse(brut.toString()); } catch (e) { /* illisible */ } }
      if (a.corps && a.corps.segments && /\/audio\/fin$/.test(chemin)) { a.corps.segmentsBruts = a.corps.segments; a.corps.segments = Object.fromEntries(Object.entries(a.corps.segments).map(([k, v]) => [sansPart(k), v])); }
      appels.push(a);
      const vidA = (chemin.match(/^\/visites\/(\d+)\/audio$/) || [])[1];
      if (m === 'POST' && vidA && REFUS_VIS[vidA]) { return json(r, { error: 'refus simulé' }, REFUS_VIS[vidA]); }
      if (m === 'GET' && /\/visites\/app$/.test(chemin)) { return json(r, app()); }
      if (m === 'GET') { return json(r, {}); }
      let mt;
      if (m === 'PUT' && (mt = chemin.match(/^\/visites\/(\d+)$/)) && Number(mt[1]) === VIS.id) {
        const x = Object.assign({}, a.corps || {}); delete x.qui;
        Object.assign(VIS, x); if (x.statut === 'en_cours' && !VIS.commence_a) { VIS.commence_a = JOUR + ' 09:04:00'; }
        return json(r, { ok: true, visite: VIS });
      }
      if (m === 'POST' && /^\/visites\/\d+\/accord$/.test(chemin)) {
        if (!VIS.rapportAuto) { return json(r, { error: 'Cette visite n’a pas de rapport automatique' }, 422); }
        if (!VIS.enreg.accordLe) { VIS.enreg = { accordLe: JOUR + ' 09:02:00', accordPar: (a.corps || {}).par, statut: null, tranches: 0 }; }
        return json(r, { ok: true, deja: false, visite: VIS });
      }
      if (m === 'POST' && /^\/visites\/\d+\/audio$/.test(chemin)) {
        if (refus) { const s = refus; refus = null; return json(r, { error: 'refus simulé ' + s }, s); }
        if (!VIS.enreg.accordLe) { return json(r, { error: 'Pas d’accord d’enregistrement pour cette visite' }, 409); }
        return json(r, { ok: true, fichier: u.searchParams.get('segment') + '-' + String(u.searchParams.get('index')).padStart(5, '0') + '.webm', octets: a.octets });
      }
      if (m === 'POST' && /^\/visites\/\d+\/audio\/fichier$/.test(chemin)) {
        if (!VIS.enreg.accordLe) { return json(r, { error: 'Pas d’accord d’enregistrement pour cette visite' }, 409); }
        if (delaiFichier) { await new Promise(ok => setTimeout(ok, delaiFichier)); }
        if (refusFichier) { const x = refusFichier; refusFichier = null; return json(r, { error: x.error }, x.status); }
        const sp = u.searchParams; const total = Number(sp.get('total')), index = Number(sp.get('index'));
        // Un autre fichier déposé pendant l'envoi : la réponse du vrai serveur (vaDeposerMorceau).
        if (remplaceDes !== null && index >= remplaceDes) { return json(r, { error: 'Un autre fichier a été déposé pour cette visite pendant l’envoi : celui-ci n’est pas gardé.', remplace: true }, 409); }
        return json(r, { ok: true, fichier: 'f1-' + String(index).padStart(5, '0') + '.m4a', octets: a.octets, recus: index + 1, total, complet: !incomplet && index + 1 === total });
      }
      if (m === 'POST' && /^\/visites\/\d+\/audio\/fin$/.test(chemin)) { return json(r, { ok: true, segments: (a.corps || {}).segments }); }
      return json(r, { ok: true });
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  const consoles = [];
  p.on('pageerror', e => console.log('pageerror:', e.message));
  p.on('console', m => { if (m.type() === 'warning' || m.type() === 'error') { consoles.push(m.text()); } });

  const attendre = async (fn, arg, ms) => { try { await p.waitForFunction(fn, arg, { timeout: ms || 8000 }); return true; } catch (e) { return false; } };
  const appel = async (test, ms) => { const fin = Date.now() + (ms || 8000); while (Date.now() < fin) { const x = appels.find(test); if (x) { return x; } await p.waitForTimeout(100); } return null; };
  const texte = () => p.evaluate(() => (document.querySelector('.tb-ctl') || document.body).innerText);
  const plein = async (f) => { await p.waitForTimeout(500);
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, ...[...document.querySelectorAll('*')].filter(e => /(auto|scroll)/.test(getComputedStyle(e).overflowY)).map(e => e.scrollHeight + e.getBoundingClientRect().top)));
    const v = p.viewportSize(); if (h > v.height) { await p.setViewportSize({ width: v.width, height: Math.min(Math.ceil(h) + 20, 8000) }); await p.waitForTimeout(300); }
    await p.screenshot({ path: OUT + f, fullPage: true }); await p.setViewportSize(v); console.log('·', f); };
  const etape = re => p.evaluate(s => { const e = [...document.querySelectorAll('[data-a="etape"]')].find(x => new RegExp(s).test(x.textContent)); if (!e) { throw new Error('étape introuvable : ' + s); } e.click(); }, re);
  const ouvrir = async (v) => { VIS = v; await p.goto('about:blank'); await p.goto(BASE + 'controle/?id=c1#controle/' + v.id, { waitUntil: 'load' }); await p.waitForSelector('.tb-ctl', { timeout: 30000 }); await p.waitForTimeout(600); };
  const auConstat = async () => {
    await etape('Développement');
    await attendre(() => [...document.querySelectorAll('[data-a="etape"]')].some(x => /Constat/.test(x.textContent)));
    await etape('Constat');
    return attendre(() => /Vu sur place et recommandation/.test((document.querySelector('.tb-h h1') || {}).textContent || ''));
  };
  const bouton = (re) => p.evaluate(s => { const x = [...document.querySelectorAll('.tb-ctl button')].find(e => new RegExp(s).test(e.textContent)); return x ? { disabled: x.disabled, cls: x.className, a: x.dataset.a || '' } : null; }, re);
  const clique = (re) => p.evaluate(s => { const x = [...document.querySelectorAll('.tb-ctl button')].find(e => new RegExp(s).test(e.textContent)); if (!x) { throw new Error('bouton introuvable : ' + s); } x.click(); }, re);
  const enAttente = () => p.evaluate(() => new Promise(ok => { const r = indexedDB.open('cockpit-visites'); r.onsuccess = () => { const d = r.result;
    if (!d.objectStoreNames.contains('audio')) { d.close(); return ok(null); } const q = d.transaction('audio').objectStore('audio').getAllKeys(); q.onsuccess = () => { d.close(); ok(q.result.map(k => String(k).replace(/\|(s\d+)[a-z][a-z0-9]{3}\|/, '|$1|'))); }; }; r.onerror = () => ok(null); }));
  const rec = () => p.evaluate(() => { const r = window.__recs[window.__recs.length - 1]; return r ? { state: r.state, timeslice: r.timeslice, mime: r.mimeType, n: window.__recs.length } : null; });
  const emettre = () => p.evaluate(() => window.__recs[window.__recs.length - 1].emettre());
  const audios = () => appels.filter(a => a.m === 'POST' && /\/audio$/.test(a.chemin)).map(a => a.q);

  /* ——— 0. Une tablette qui a déjà la base d'avant (IndexedDB « cockpit-visites » version 1) : la montée en version 2 garde tout. */
  await p.goto(BASE + 'controle/rien.txt');
  await p.evaluate(() => new Promise(ok => { const r = indexedDB.open('cockpit-visites', 1);
    r.onupgradeneeded = () => { r.result.createObjectStore('cache'); r.result.createObjectStore('file', { keyPath: 'id' }); };
    r.onsuccess = () => { const d = r.result; const t = d.transaction('cache', 'readwrite'); t.objectStore('cache').put({ quand: 'avant', val: 1 }, 'temoin'); t.oncomplete = () => { d.close(); ok(); }; }; }));

  /* ——— 1. Un type à rapport automatique, la visite pas encore démarrée : la carte de l'accord. */
  console.log('1. L’accord (visite 501, type à rapport automatique)');
  await ouvrir(visite(501));
  let t = await texte();
  verifier('la carte « Enregistrer la visite ? » remplace « Visite pas encore démarrée »', /Enregistrer la visite \?/.test(t) && !/Visite pas encore démarrée/.test(t));
  verifier('le texte de l’accord est celui de la maquette', t.includes('Le son sert à écrire le brouillon du rapport. Les membres de l’équipe présents sont enregistrés aussi. Il est transcrit par ElevenLabs, qui le garde selon ses conditions habituelles ; chez nous, il est effacé dès la transcription faite.')
    && t.includes('sans accord, la visite se fait comme aujourd’hui') && /Démarrer sans enregistrer/.test(t));
  verifier('… sur place : ni « Enregistrer l’appel » ni « Déposer un fichier audio » (la carte du bureau est pour la visio)', !/Enregistrer l’appel|Déposer un fichier audio/.test(t));
  let bt = await bouton('Démarrer et enregistrer');
  verifier('« Démarrer et enregistrer » grisé sans la case ni le nom', bt && bt.disabled);
  await p.getByText('J’accepte l’enregistrement de la visite').click().catch(() => null);
  await p.waitForTimeout(200);
  bt = await bouton('Démarrer et enregistrer');
  verifier('… encore grisé avec la case seule', bt && bt.disabled);
  await p.fill('input[aria-label="Nom de qui accepte"]', 'Franchisé A').catch(() => null);
  await p.waitForTimeout(200);
  bt = await bouton('Démarrer et enregistrer');
  t = await texte();
  verifier('… actif avec la case et le nom, « accepté à HH:MM » écrit', bt && !bt.disabled && /accepté à \d\d:\d\d/.test(t));
  await p.evaluate(() => document.activeElement && document.activeElement.blur());
  await plein('reel-tablette-accord.png');
  await clique('Démarrer et enregistrer').catch(() => null);
  const acc = await appel(a => a.m === 'POST' && a.chemin === '/visites/501/accord');
  verifier('l’accord part : POST /visites/501/accord {par: « Franchisé A »}', acc && acc.corps && acc.corps.par === 'Franchisé A');
  const dem = await appel(a => a.m === 'PUT' && a.chemin === '/visites/501' && a.corps && a.corps.statut === 'en_cours');
  verifier('la visite démarre (PUT statut en_cours), après l’accord', dem && appels.indexOf(acc) < appels.indexOf(dem));
  const bande = await attendre(() => { const x = document.querySelector('.tb-ctl'); return x && /Enregistrement/.test(x.innerText) && /tranches? envoyées?/.test(x.innerText) && /\d:\d\d:\d\d/.test(x.innerText); });
  verifier('la bande de l’enregistrement : la durée et « tranches envoyées »', bande, (await texte()).slice(0, 200));
  const pt = await p.evaluate(() => { const b = document.querySelector('.tb-ctl').firstElementChild; const x = b && [...b.querySelectorAll('span')].find(e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.width < 20 && !e.textContent.trim(); });
    if (!x) { return null; } const r = x.getBoundingClientRect(); const cs = getComputedStyle(b); return { w: r.width, h: r.height, rond: getComputedStyle(x).borderRadius, bord: cs.borderLeftWidth === cs.borderTopWidth && cs.borderLeftColor === cs.borderTopColor }; });
  verifier('… un point de 8 px, sans bande de couleur au bord de la carte', pt && pt.w === 8 && pt.h === 8 && pt.bord, JSON.stringify(pt));
  let r1 = await rec();
  verifier('un MediaRecorder audio/webm;codecs=opus, une tranche par minute (start(60000))', r1 && r1.state === 'recording' && r1.timeslice === 60000 && /^audio\/webm;codecs=opus$/.test(r1.mime), JSON.stringify(r1));
  const v2 = await p.evaluate(() => new Promise(ok => { const r = indexedDB.open('cockpit-visites'); r.onsuccess = () => { const d = r.result;
    const q = d.transaction('cache').objectStore('cache').get('temoin'); q.onsuccess = () => { const o = { version: d.version, stores: [...d.objectStoreNames].sort(), temoin: !!q.result }; d.close(); ok(o); }; }; }));
  verifier('IndexedDB en version 2 : le store « audio » ajouté, la réserve d’avant gardée', v2.version === 2 && v2.stores.join() === 'audio,cache,file' && v2.temoin, JSON.stringify(v2));

  /* ——— 2. Les tranches : envoyées une à une ; réseau coupé, gardées sur la tablette ; rétabli, envoyées. */
  console.log('2. Les tranches');
  if (r1) { await emettre(); }
  const t0 = await appel(a => a.m === 'POST' && a.chemin === '/visites/501/audio' && a.q === '?segment=s1&index=0');
  verifier('une tranche passe par POST /visites/501/audio?segment=s1&index=0 (corps brut audio/webm)', t0 && /^audio\/webm/.test(t0.type) && t0.octets > 0, JSON.stringify(t0));
  verifier('… et la bande dit « 1 tranche envoyée »', await attendre(() => /1 tranche envoyée/.test(document.querySelector('.tb-ctl').innerText)));
  verifier('… effacée de la tablette une fois reçue', JSON.stringify(await enAttente()) === '[]');
  coupe = true;
  if (r1) { await emettre(); }
  verifier('réseau coupé : « 1 en attente de réseau »', await attendre(() => /1 en attente de réseau/.test(document.querySelector('.tb-ctl').innerText)));
  verifier('… la tranche gardée dans IndexedDB (store audio, clé 501|s1|1)', JSON.stringify(await enAttente()) === '["501|s1|1"]', JSON.stringify(await enAttente()));
  // L'étape « Vu sur place et recommandation » : facultative avec l'accord.
  const auC = await auConstat();
  t = await texte();
  verifier('étape constat : « Facultatif : le brouillon viendra de l’enregistrement… »', auC && t.includes('Facultatif : le brouillon viendra de l’enregistrement. Ce que vous écrivez ici l’emporte sur la proposition.'));
  const onglet = await p.evaluate(() => { const x = [...document.querySelectorAll('.tb-sous button')].find(e => /Constat/.test(e.textContent)); return x ? x.querySelector('small').textContent : null; });
  verifier('… l’onglet d’étape écrit « facultatif »', onglet === 'facultatif', onglet);
  const suiv = await p.evaluate(() => { const s = document.querySelector('.tb-suiv'); return s ? { reste: /Reste :/.test(s.innerText), bloque: !!s.querySelector('.bloque') } : null; });
  verifier('… ni « Reste : … » ni Suivant grisé', suiv && !suiv.reste && !suiv.bloque, JSON.stringify(suiv));
  await plein('reel-tablette-enregistrement.png');
  coupe = false;
  await p.evaluate(() => window.dispatchEvent(new Event('online')));
  const t1 = await appel(a => a.m === 'POST' && a.chemin === '/visites/501/audio' && a.q === '?segment=s1&index=1');
  verifier('réseau rétabli : la tranche part (segment=s1&index=1)', !!t1);
  verifier('… « 2 tranches envoyées », plus rien en attente', await attendre(() => { const x = document.querySelector('.tb-ctl').innerText; return /2 tranches envoyées/.test(x) && !/en attente de réseau/.test(x); }));
  await clique('Suivant').catch(() => null);
  verifier('« Suivant » passe l’étape constat vide (vers « Points à travailler »)', await attendre(() => /Points à travailler/.test((document.querySelector('.tb-h h1') || {}).textContent || '')));
  verifier('l’écran n’a jamais relu les sons pour compter (aucun getAll sur le store audio)', (await p.evaluate(() => window.__getAllAudio)) === 0, String(await p.evaluate(() => window.__getAllAudio)));
  verifier('les tranches sont parties dans l’ordre', JSON.stringify(audios()) === JSON.stringify(['?segment=s1&index=0', '?segment=s1&index=1']), JSON.stringify(audios()));
  const brutsS1 = appels.filter(a => a.m === 'POST' && /\/audio$/.test(a.chemin)).map(a => (/segment=([^&]+)/.exec(a.qBrut) || [])[1]);
  verifier('le segment porte une part tirée au sort (s1 + une lettre et 3 caractères), la même pour la session', brutsS1.length === 2 && /^s1[a-z][a-z0-9]{3}$/.test(brutsS1[0]) && brutsS1[0] === brutsS1[1], JSON.stringify(brutsS1));
  // Quitter la visite pendant l'enregistrement : une ligne le dit sur l'autre écran, et y ramène.
  await p.locator('button', { hasText: '‹ Contrôles' }).first().click().catch(() => null);
  const ligne = await attendre(() => { const x = [...document.querySelectorAll('button')].find(e => /Enregistrement en cours/.test(e.innerText)); return x && !document.querySelector('.tb-ctl'); });
  const lg = await p.evaluate(() => { const x = [...document.querySelectorAll('button')].find(e => /Enregistrement en cours/.test(e.innerText)); if (!x) { return null; }
    const pt = [...x.querySelectorAll('span')].find(e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.width < 20 && !e.textContent.trim(); }); const r = pt ? pt.getBoundingClientRect() : null;
    return { txt: x.innerText, w: r && r.width, h: r && r.height, rouge: pt && getComputedStyle(pt).backgroundColor === 'rgb(179, 38, 30)' }; });
  verifier('visite quittée en enregistrant : « Enregistrement en cours · durée » sur l’autre écran, point rouge de 8 px', ligne && lg && /\d:\d\d:\d\d/.test(lg.txt) && lg.w === 8 && lg.h === 8 && lg.rouge, JSON.stringify(lg));
  r1 = await rec();
  verifier('… l’enregistrement continue', r1 && r1.state === 'recording');
  await p.evaluate(() => [...document.querySelectorAll('button')].find(e => /Enregistrement en cours/.test(e.innerText)).click()).catch(() => null);
  verifier('… un toucher ramène à la visite (sa bande, sans la ligne)', await attendre(() => !!document.querySelector('.tb-ctl') && /tranches envoyées/.test(document.querySelector('.tb-ctl').innerText) && ![...document.querySelectorAll('button')].some(e => /Enregistrement en cours/.test(e.innerText))));
  // Sans la ligne, le script revient à la visite par son adresse, pour vérifier la suite.
  if (!(await p.$('.tb-ctl'))) { await p.evaluate(() => { location.hash = '#controle/501'; }); await p.waitForSelector('.tb-ctl', { timeout: 10000 }).catch(() => null); }

  /* ——— 3. Pause, reprise ; la tablette rechargée ouvre un nouveau segment ; les refus ; Arrêter envoie la fin. */
  console.log('3. Pause, rechargement, refus, fin');
  await clique('Pause').catch(() => null);
  r1 = await rec();
  verifier('Pause : l’enregistreur en pause, « Reprendre » proposé', r1 && r1.state === 'paused' && !!(await bouton('Reprendre')));
  await clique('Reprendre').catch(() => null);
  r1 = await rec();
  verifier('Reprendre : l’enregistreur repart', r1 && r1.state === 'recording' && r1.n === 1);
  await p.reload({ waitUntil: 'load' }); await p.waitForSelector('.tb-ctl', { timeout: 30000 }); await p.waitForTimeout(600);
  verifier('rechargée : la bande reste, « Reprendre » proposé, rien n’enregistre sans un toucher', !!(await bouton('Reprendre')) && (await rec()) === null && /Enregistrement/.test(await texte()));
  await clique('Reprendre').catch(() => null);
  await attendre(() => window.__recs && window.__recs.length === 1 && window.__recs[0].state === 'recording');
  await emettre().catch(() => null);
  verifier('un nouveau segment après le rechargement : segment=s2&index=0', !!(await appel(a => a.q === '?segment=s2&index=0')));
  refus = 409; await emettre().catch(() => null);
  await appel(a => a.q === '?segment=s2&index=1');
  await p.waitForTimeout(400);
  verifier('409 (pas d’accord côté serveur) : la tranche reste sur la tablette', JSON.stringify(await enAttente()) === '["501|s2|1"]', JSON.stringify(await enAttente()));
  await p.evaluate(() => window.dispatchEvent(new Event('online')));
  await p.waitForTimeout(600);
  verifier('… et repart ensuite', audios().filter(q => q === '?segment=s2&index=1').length === 2 && JSON.stringify(await enAttente()) === '[]');
  refus = 413; consoles.length = 0; await emettre().catch(() => null);
  await appel(a => a.q === '?segment=s2&index=2');
  await p.waitForTimeout(400);
  verifier('413 (trop lourde) : la tranche est écartée, dite dans la console, pas renvoyée en boucle', JSON.stringify(await enAttente()) === '[]' && consoles.some(x => /413/.test(x)) && audios().filter(q => q === '?segment=s2&index=2').length === 1, JSON.stringify(consoles));
  // Le système coupe le micro (iOS) : la piste se termine sans que personne ait touché Arrêter.
  await p.evaluate(() => window.__pistes[window.__pistes.length - 1].dispatchEvent(new Event('ended')));
  const coupeOk = await attendre(() => [...document.querySelectorAll('.tb-ctl button')].some(e => /Reprendre/.test(e.textContent)));
  const etatCoupe = await p.evaluate(() => { const b = document.querySelector('.tb-ctl').firstElementChild; const pt = b && [...b.querySelectorAll('span')].find(e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.width < 20 && !e.textContent.trim(); });
    return { rouge: !!pt && getComputedStyle(pt).backgroundColor === 'rgb(179, 38, 30)', rec: window.__recs[window.__recs.length - 1].state }; });
  verifier('micro coupé par le système : point plus rouge, « Reprendre » proposé, la dernière tranche gardée et envoyée (s2&index=3)', coupeOk && !etatCoupe.rouge && etatCoupe.rec === 'inactive' && !!(await appel(a => a.q === '?segment=s2&index=3')), JSON.stringify(etatCoupe));
  verifier('… sans fin de visite envoyée', !appels.some(a => /\/audio\/fin$/.test(a.chemin)));
  // Revue finale 3 : un double toucher sur « Reprendre » pendant l'invite du micro n'ouvre qu'une session.
  const pistes3 = await p.evaluate(() => window.__pistes.length);
  await p.evaluate(() => { window.__gumDelai = 600; });
  await clique('Reprendre').catch(() => null);
  await p.waitForTimeout(150);
  const grise3 = await bouton('Reprendre');
  await p.evaluate(() => { const x = [...document.querySelectorAll('.tb-ctl button')].find(e => /Reprendre/.test(e.textContent)); if (x) { x.disabled = false; x.click(); } });
  await attendre(() => window.__recs.length >= 2 && window.__recs[1].state === 'recording');
  await p.waitForTimeout(900);
  const dbl = await p.evaluate(() => ({ recs: window.__recs.length, micros: window.__pistes.length }));
  verifier('double toucher sur « Reprendre » pendant l’invite du micro : « Reprendre » grisé, une seule session', grise3 && grise3.disabled && dbl.recs === 2 && dbl.micros === pistes3 + 1, JSON.stringify([grise3, dbl, pistes3]));
  await p.evaluate(() => { window.__gumDelai = 0; });
  await emettre().catch(() => null);
  verifier('… « Reprendre » ouvre le segment suivant : segment=s3&index=0', !!(await appel(a => a.q === '?segment=s3&index=0')));
  await clique('Arrêter').catch(() => null);
  const fin = await appel(a => a.m === 'POST' && a.chemin === '/visites/501/audio/fin');
  verifier('… chaque session son segment, chacun sa part tirée au sort', fin && Object.keys(fin.corps.segmentsBruts || {}).length === 3 && Object.keys(fin.corps.segmentsBruts).every(k => /^s[123][a-z][a-z0-9]{3}$/.test(k)), JSON.stringify(fin && fin.corps));
  verifier('Arrêter : la dernière tranche part, puis POST /visites/501/audio/fin {segments: {s1: 2, s2: 4, s3: 2}}', fin && JSON.stringify(fin.corps && fin.corps.segments) === '{"s1":2,"s2":4,"s3":2}' && !!appels.find(a => a.q === '?segment=s3&index=1') && appels.indexOf(fin) > appels.findIndex(a => a.q === '?segment=s3&index=1'), JSON.stringify(fin && fin.corps));
  verifier('… la bande dit « Enregistrement arrêté »', await attendre(() => /Enregistrement arrêté/.test(document.querySelector('.tb-ctl').innerText)));

  /* ——— 4. Un type sans rapport automatique : rien ne change (Review Focus 5). */
  console.log('4. Sans rapport automatique (visite 502)');
  const avant = appels.length;
  await ouvrir(visite(502, { rapportAuto: false }));
  t = await texte();
  verifier('la carte d’aujourd’hui : « Visite pas encore démarrée », « Démarrer la visite », pas d’accord', /Visite pas encore démarrée/.test(t) && /Démarrer la visite/.test(t) && !/Enregistrer la visite/.test(t));
  await plein('reel-tablette-sans-accord.png');
  await clique('Démarrer la visite').catch(() => null);
  await appel(a => a.m === 'PUT' && a.chemin === '/visites/502');
  await p.waitForTimeout(400);
  t = await texte();
  verifier('démarrée : pas de bande, aucun accord ni audio envoyé', !/Enregistrement/.test(t) && !appels.slice(avant).some(a => /accord|audio/.test(a.chemin)));
  await auConstat();
  let s = await p.evaluate(() => { const x = document.querySelector('.tb-suiv'); return { reste: /Reste :/.test(x.innerText), bloque: !!x.querySelector('.bloque'), fac: /Facultatif/.test(document.querySelector('.tb-ctl').innerText) }; });
  verifier('constat bloquant comme aujourd’hui (« Reste : … », Suivant grisé, pas de « Facultatif »)', s.reste && s.bloque && !s.fac, JSON.stringify(s));
  await clique('Suivant').catch(() => null); await p.waitForTimeout(300);
  verifier('… « Suivant » ne passe pas', /Vu sur place et recommandation/.test(await p.evaluate(() => document.querySelector('.tb-h h1').textContent)));

  /* ——— 5. Un type à rapport automatique démarré sans enregistrer : la visite d'aujourd'hui. */
  console.log('5. Démarrée sans enregistrer (visite 503)');
  const avant5 = appels.length;
  await ouvrir(visite(503));
  await clique('Démarrer sans enregistrer').catch(() => null);
  await appel(a => a.m === 'PUT' && a.chemin === '/visites/503');
  await p.waitForTimeout(400);
  t = await texte();
  verifier('démarrée sans accord : pas de bande, aucun accord ni audio envoyé', !/Enregistrement/.test(t) && !/Enregistrer la visite/.test(t) && !appels.slice(avant5).some(a => /accord|audio/.test(a.chemin)) && appels.slice(avant5).some(a => a.m === 'PUT' && a.chemin === '/visites/503'));
  await auConstat();
  s = await p.evaluate(() => { const x = document.querySelector('.tb-suiv'); return { reste: /Reste :/.test(x.innerText), bloque: !!x.querySelector('.bloque') }; });
  verifier('… constat bloquant', s.reste && s.bloque, JSON.stringify(s));

  /* ——— 6. L'accord donné, mais le micro refusé : l'accord reste, rien n'est enregistré, le constat reste à écrire. */
  console.log('6. Micro indisponible (visite 504)');
  const avant6 = appels.length;
  await ouvrir(visite(504));
  await p.evaluate(() => { window.__micKO = true; });
  await p.getByText('J’accepte l’enregistrement de la visite').click().catch(() => null);
  await p.fill('input[aria-label="Nom de qui accepte"]', 'Franchisé A').catch(() => null);
  await clique('Démarrer et enregistrer').catch(() => null);
  const msg = await attendre(() => /Micro indisponible : la visite continue sans enregistrement, le constat reste à écrire\./.test(document.body.innerText));
  verifier('micro refusé : « Micro indisponible : … le constat reste à écrire. »', msg);
  await appel(a => a.m === 'PUT' && a.chemin === '/visites/504');
  await p.waitForTimeout(500);
  t = await texte();
  verifier('… l’accord est gardé (POST accord), pas de bande, aucune tranche', appels.slice(avant6).some(a => a.chemin === '/visites/504/accord') && !/tranches? envoyées?/.test(t) && !appels.slice(avant6).some(a => /audio/.test(a.chemin)));
  await auConstat();
  s = await p.evaluate(() => { const x = document.querySelector('.tb-suiv'); return { reste: /Reste :/.test(x.innerText), bloque: !!x.querySelector('.bloque'), fac: /Facultatif/.test(document.querySelector('.tb-ctl').innerText) }; });
  verifier('… constat bloquant, pas « Facultatif »', s.reste && s.bloque && !s.fac, JSON.stringify(s));

  /* ——— 7. La visio au bureau (Task 6) : le même écran que la tablette, ouvert dans le navigateur. */
  console.log('7. La visio au bureau (visite 505)');
  // Une lecture de la page qui échoue (rien d'enregistré à lire) rend {erreur} : la vérification échoue, le script continue.
  const ev = (fn, arg) => p.evaluate(fn, arg).catch(e => ({ erreur: e.message.split('\n')[0] }));
  const VISIO = { mode: 'visio', visioLien: 'https://meet.google.com/abc-defg-hij', statut: 'en_cours', commence_a: JOUR + ' 09:31:00', debut_h: '09:30' };
  await p.setViewportSize({ width: 1440, height: 900 });
  const avant7 = appels.length;
  await ouvrir(visite(505, VISIO));
  t = await texte();
  verifier('visio : la carte du bureau (« Visio », le lien, « Ouvrir la visio ↗ », « Accord pour l’enregistrement », « Enregistrer l’appel », « Déposer un fichier audio »)',
    /Visio/.test(t) && t.includes('meet.google.com/abc-defg-hij') && t.includes('Ouvrir la visio ↗') && t.includes('Accord pour l’enregistrement') && t.includes('Enregistrer l’appel') && t.includes('Déposer un fichier audio'), t.slice(0, 400));
  verifier('… les textes de la maquette, à la lettre', t.includes('Annoncé dans l’ordre du jour, coché au début de l’appel. Les personnes à l’écran sont enregistrées aussi ; le son est transcrit par ElevenLabs, qui le garde selon ses conditions habituelles.')
    && t.includes('Le son de l’onglet de la visio et votre micro. Chrome et Edge.') && t.includes('Sinon : le fichier exporté de l’outil de visio (Meet, Teams, Zoom…).'));
  verifier('… pas la carte sur place (« Enregistrer la visite ? »)', !/Enregistrer la visite \?/.test(t));
  const lienV = await ev(() => { const a = [...document.querySelectorAll('.tb-ctl a')].find(x => /meet\.google/.test(x.textContent)); return a ? { href: a.getAttribute('href'), cible: a.target, txt: a.textContent } : null; });
  verifier('… le lien ouvre la visio dans un autre onglet', lienV && lienV.href === 'https://meet.google.com/abc-defg-hij' && lienV.cible === '_blank' && lienV.txt === 'meet.google.com/abc-defg-hij', JSON.stringify(lienV));
  const carteV = await ev(() => { const b = [...document.querySelectorAll('.tb-ctl > *')].find(x => /Accord pour l’enregistrement/.test(x.innerText)); if (!b) { return null; } const cs = getComputedStyle(b);
    return { bord: cs.borderLeftWidth === cs.borderTopWidth && cs.borderLeftColor === cs.borderTopColor && cs.borderLeftWidth === cs.borderRightWidth, rond: parseFloat(cs.borderTopLeftRadius) >= 4 && parseFloat(cs.borderTopLeftRadius) <= 12, premier: b === document.querySelector('.tb-ctl').firstElementChild }; });
  verifier('… une carte en tête de l’écran, filet tout autour, coins arrondis, pas de bande au bord', carteV && carteV.bord && carteV.rond && carteV.premier, JSON.stringify(carteV));
  bt = await bouton('Enregistrer l’appel'); let bd = await bouton('Déposer un fichier audio');
  verifier('« Enregistrer l’appel » et « Déposer un fichier audio » grisés sans l’accord ni le nom', bt && bt.disabled && bd && bd.disabled, JSON.stringify([bt, bd]));
  await p.getByText('Accord pour l’enregistrement').click().catch(() => null);
  await p.fill('input[aria-label="Nom de qui accepte"]', 'Franchisé A').catch(() => null);
  await p.waitForTimeout(200);
  bt = await bouton('Enregistrer l’appel'); bd = await bouton('Déposer un fichier audio'); t = await texte();
  verifier('… actifs avec la case et le nom, l’heure écrite (HH:MM, sans « accepté à »)', bt && !bt.disabled && bd && !bd.disabled && /Franchisé A|\b\d\d:\d\d\b/.test(t) && !/accepté à/.test(t), JSON.stringify([bt, bd]));
  await ev(() => document.activeElement && document.activeElement.blur());
  await plein('reel-bureau-visio.png');
  const recs7 = await ev(() => window.__recs.length), pistes7 = await ev(() => window.__pistes.length);
  await clique('Enregistrer l’appel').catch(() => null);
  await attendre(() => window.__recs.length > 0 && window.__recs[window.__recs.length - 1].state === 'recording');
  const cap = await ev(() => { const f = window.__gdmFlux[window.__gdmFlux.length - 1]; const c = window.__ctx[window.__ctx.length - 1]; const r = window.__recs[window.__recs.length - 1];
    return { gdm: window.__gdm[window.__gdm.length - 1], video: f && f.getVideoTracks()[0].stopped, micros: window.__pistes.length, sources: c ? c.sources.length : 0,
      branches: c ? c.sources.every(s => s.vers === c.dest) : false, onglet: c ? c.sources.some(s => s.flux === f) : false, melange: !!(r && c && r.stream === c.dest.stream), n: window.__recs.length }; });
  verifier('« Enregistrer l’appel » : getDisplayMedia({video: true, audio: true}), la piste vidéo arrêtée aussitôt', cap.gdm && cap.gdm.video === true && cap.gdm.audio === true && cap.video === true, JSON.stringify(cap));
  verifier('… le micro ouvert (getUserMedia), l’onglet et le micro mélangés dans un AudioContext', cap.micros === pistes7 + 1 && cap.sources === 2 && cap.branches && cap.onglet, JSON.stringify(cap));
  verifier('… l’Enregistreur enregistre le mélange (MediaStreamDestination)', cap.melange && cap.n === recs7 + 1, JSON.stringify(cap));
  const acc7 = await appel(a => a.m === 'POST' && a.chemin === '/visites/505/accord');
  verifier('… l’accord part : POST /visites/505/accord {par: « Franchisé A »}', acc7 && acc7.corps && acc7.corps.par === 'Franchisé A');
  verifier('… la bande de l’enregistrement sous la carte', await attendre(() => /tranches? envoyées?/.test(document.querySelector('.tb-ctl').innerText) && /\d:\d\d:\d\d/.test(document.querySelector('.tb-ctl').innerText)));
  await emettre().catch(() => null);
  verifier('… une tranche du mélange part : POST /visites/505/audio?segment=s1&index=0', !!(await appel(a => a.chemin === '/visites/505/audio' && a.q === '?segment=s1&index=0')));
  await clique('Arrêter').catch(() => null);
  const fin7 = await appel(a => a.m === 'POST' && a.chemin === '/visites/505/audio/fin');
  const ferme = await ev(() => { const f = window.__gdmFlux[window.__gdmFlux.length - 1]; const c = window.__ctx[window.__ctx.length - 1];
    return { onglet: f.getAudioTracks()[0].stopped === true, micro: window.__pistes[window.__pistes.length - 1].stopped === true, ctx: c.state }; });
  verifier('Arrêter : la fin part, le partage et le micro fermés, l’AudioContext clos', fin7 && JSON.stringify(fin7.corps.segments) === '{"s1":2}' && ferme && ferme.onglet && ferme.micro && ferme.ctx === 'closed', JSON.stringify([fin7 && fin7.corps, ferme]));
  // « Reprendre » repasse par le partage d'écran (un nouveau segment) ; Chrome « Arrêter le partage » coupe la session.
  await clique('Reprendre').catch(() => null);
  await attendre(() => window.__gdm.length === 2 && window.__recs[window.__recs.length - 1].state === 'recording');
  verifier('« Reprendre » rouvre le partage de l’onglet (getDisplayMedia), pas le micro seul', (await ev(() => window.__gdm.length)) === 2);
  await emettre().catch(() => null);
  verifier('… segment suivant : segment=s2&index=0', !!(await appel(a => a.chemin === '/visites/505/audio' && a.q === '?segment=s2&index=0')));
  const fins7 = appels.filter(a => a.chemin === '/visites/505/audio/fin').length;
  await ev(() => window.__gdmFlux[window.__gdmFlux.length - 1].getAudioTracks()[0].dispatchEvent(new Event('ended')));
  const coupe7 = await attendre(() => [...document.querySelectorAll('.tb-ctl button')].some(e => /Reprendre/.test(e.textContent)) && window.__ctx[window.__ctx.length - 1].state === 'closed');
  const etat7 = await ev(() => ({ rec: window.__recs[window.__recs.length - 1].state, micro: window.__pistes[window.__pistes.length - 1].stopped === true }));
  verifier('le partage arrêté dans Chrome : la session s’arrête (« Reprendre »), micro et AudioContext fermés, sans fin', coupe7 && etat7.rec === 'inactive' && etat7.micro && appels.filter(a => a.chemin === '/visites/505/audio/fin').length === fins7, JSON.stringify(etat7));

  /* ——— 7 bis. Sans le son de l'onglet : un message, rien n'enregistre ; le dépôt d'un fichier. */
  console.log('7 bis. Sans son d’onglet, le fichier déposé (visite 506)');
  await ouvrir(visite(506, VISIO));
  await p.getByText('Accord pour l’enregistrement').click().catch(() => null);
  await p.fill('input[aria-label="Nom de qui accepte"]', 'Franchisé A').catch(() => null);
  await ev(() => { window.__sansSon = true; });
  const recs7b = await ev(() => window.__recs.length), gdm7b = await ev(() => window.__gdm.length);
  await clique('Enregistrer l’appel').catch(() => null);
  const dit = await attendre(() => /Pas de son de l’onglet/.test(document.querySelector('.tb-ctl').innerText));
  const s7b = await ev(() => { const f = window.__gdmFlux[window.__gdmFlux.length - 1]; return { gdm: window.__gdm.length, recs: window.__recs.length, video: f.getVideoTracks()[0].stopped === true }; });
  verifier('sans son d’onglet : une ligne le dit, propose le fichier ; rien n’enregistre, le partage fermé', dit && s7b.gdm === gdm7b + 1 && s7b.recs === recs7b && s7b.video
    && (await texte()).includes('Pas de son de l’onglet (Chrome ou Edge, « Partager l’audio » coché) : déposez plutôt le fichier de la visio.')
    && !appels.some(a => a.chemin === '/visites/506/audio'), JSON.stringify(s7b));
  await ev(() => { window.__sansSon = false; });
  // Le sélecteur de fichier s'ouvre au clic (hors de l'écran : un rendu pendant le choix ne le perd pas) ; le script choisit le fichier.
  const choix = await Promise.all([p.waitForEvent('filechooser', { timeout: 5000 }), clique('Déposer un fichier audio')]).then(x => x[0]).catch(e => { console.log(e.message); return null; });
  // Revue finale 2 : un export de visio de 12 Mo part en 3 morceaux de 5 Mo au plus, l'un après l'autre, l'avancement à l'écran.
  delaiFichier = 400;
  const GROS = Buffer.alloc(12 * 1048576, 7);
  if (choix) { await choix.setFiles({ name: 'visio.m4a', mimeType: 'audio/mp4', buffer: GROS }).catch(e => console.log(e.message)); }
  const avance = await attendre(() => /visio\.m4a · envoi… 1 \/ 3/.test(document.querySelector('.tb-ctl').innerText), null, 10000);
  verifier('« Déposer un fichier audio » : l’avancement « visio.m4a · envoi… 1 / 3 »', avance, (await texte()).slice(0, 600));
  verifier('… « reçu, transcription en cours » une fois les 3 morceaux partis', await attendre(() => /visio\.m4a · reçu, transcription en cours/.test(document.querySelector('.tb-ctl').innerText), null, 15000), (await texte()).slice(0, 600));
  const morc = appels.filter(a => a.m === 'POST' && a.chemin === '/visites/506/audio/fichier');
  const qs = morc.map(a => Object.fromEntries(new URLSearchParams(a.qBrut)));
  verifier('12 Mo : 3 morceaux en corps brut audio/mp4 (5 Mo, 5 Mo, 2 Mo), index 0 à 2, total 3, un seul dépôt', morc.length === 3 && morc.every(a => /^audio\/mp4/.test(a.type))
    && JSON.stringify(morc.map(a => a.octets)) === JSON.stringify([5242880, 5242880, 2097152]) && JSON.stringify(qs.map(x => x.index)) === '["0","1","2"]'
    && qs.every(x => x.total === '3' && /^[a-z0-9]{1,16}$/.test(x.depot) && x.depot === qs[0].depot), JSON.stringify(morc.map((a, i) => ({ q: a.qBrut, type: a.type, octets: a.octets }))));
  verifier('… après l’accord', morc.length && appels.findIndex(a => a.chemin === '/visites/506/accord') >= 0 && appels.findIndex(a => a.chemin === '/visites/506/accord') < appels.indexOf(morc[0]));
  // Un morceau refusé : le message du serveur, pas « fichier trop lourd » seul.
  refusFichier = { status: 413, error: 'morceau trop lourd : 5 Mo au plus' };
  const choix2 = await Promise.all([p.waitForEvent('filechooser', { timeout: 5000 }), clique('Déposer un fichier audio')]).then(x => x[0]).catch(e => { console.log(e.message); return null; });
  if (choix2) { await choix2.setFiles({ name: 'autre.m4a', mimeType: 'audio/mp4', buffer: Buffer.from('faux son') }).catch(e => console.log(e.message)); }
  verifier('… un morceau refusé (413) : le message du serveur à l’écran', await attendre(() => /autre\.m4a · morceau trop lourd : 5 Mo au plus/.test(document.querySelector('.tb-ctl').innerText)), (await texte()).slice(0, 600));
  // Deux dépôts en même temps (Sam, 11/12/2026) : un morceau refusé parce qu'un autre fichier l'a remplacé ; le dernier morceau sans « complet ».
  remplaceDes = 1;
  const choix3 = await Promise.all([p.waitForEvent('filechooser', { timeout: 5000 }), clique('Déposer un fichier audio')]).then(x => x[0]).catch(e => { console.log(e.message); return null; });
  if (choix3) { await choix3.setFiles({ name: 'remplace.m4a', mimeType: 'audio/mp4', buffer: Buffer.alloc(6 * 1048576, 3) }).catch(e => console.log(e.message)); }
  verifier('… un autre fichier déposé pendant l’envoi (409) : « Un autre fichier a été déposé… », pas « reçu »', await attendre(() => /remplace\.m4a · Un autre fichier a été déposé pour cette visite pendant l’envoi : celui-ci n’est pas gardé\./.test(document.querySelector('.tb-ctl').innerText)
    && !/remplace\.m4a · reçu/.test(document.querySelector('.tb-ctl').innerText)), (await texte()).slice(0, 600));
  remplaceDes = null; incomplet = true;
  const choix4 = await Promise.all([p.waitForEvent('filechooser', { timeout: 5000 }), clique('Déposer un fichier audio')]).then(x => x[0]).catch(e => { console.log(e.message); return null; });
  if (choix4) { await choix4.setFiles({ name: 'incomplet.m4a', mimeType: 'audio/mp4', buffer: Buffer.from('son') }).catch(e => console.log(e.message)); }
  verifier('… le dernier morceau sans « complet » : « le fichier n’est pas arrivé en entier », pas « reçu »', await attendre(() => /incomplet\.m4a · le fichier n’est pas arrivé en entier : déposez-le de nouveau/.test(document.querySelector('.tb-ctl').innerText)), (await texte()).slice(0, 600));
  incomplet = false;
  // Les formats rares (Sam, 11/12/2026) : un .aiff part en sorte aiff (Chromium la donne lui-même, audio/x-aiff ; sans elle, DEPOT_TYPES), que le serveur garde en .aiff.
  const avantAiff = appels.length;
  const choix5 = await Promise.all([p.waitForEvent('filechooser', { timeout: 5000 }), clique('Déposer un fichier audio')]).then(x => x[0]).catch(e => { console.log(e.message); return null; });
  if (choix5) { await choix5.setFiles({ name: 'appel.aiff', mimeType: '', buffer: Buffer.from('son aiff') }).catch(e => console.log(e.message)); }
  await attendre(() => /appel\.aiff · reçu/.test(document.querySelector('.tb-ctl').innerText));
  const aiff = appels.slice(avantAiff).filter(a => a.m === 'POST' && a.chemin === '/visites/506/audio/fichier');
  verifier('… un .aiff : envoyé en audio/aiff ou audio/x-aiff, « reçu »', aiff.length === 1 && /^audio\/(x-)?aiff/.test(aiff[0].type), JSON.stringify(aiff.map(a => a.type)));
  delaiFichier = 0;

  /* ——— 8. Revue de la Task 5. (a) Arrêter pendant que le système coupe ; (b) l'enregistreur qui ne naît pas. */
  console.log('8. Arrêter pendant une coupure, l’enregistreur refusé');
  await p.setViewportSize({ width: 1180, height: 820 });
  await ouvrir(visite(507));
  await p.getByText('J’accepte l’enregistrement de la visite').click().catch(() => null);
  await p.fill('input[aria-label="Nom de qui accepte"]', 'Franchisé A').catch(() => null);
  await clique('Démarrer et enregistrer').catch(() => null);
  await attendre(() => window.Enregistreur && window.Enregistreur.de('507') && window.Enregistreur.de('507').actif);
  const course = await ev(async () => {
    const x = window.__recs[window.__recs.length - 1]; x.state = 'inactive'; x.dispatchEvent(new Event('stop'));
    const fin = window.Enregistreur.de('507').arreter().then(() => 'fini');
    return Promise.race([fin, new Promise(ok => setTimeout(() => ok('bloque'), 3000))]);
  }).catch(e => 'erreur ' + e.message);
  verifier('arrêter() pendant que le système coupe : il se termine et la fin part', course === 'fini' && !!(await appel(a => a.chemin === '/visites/507/audio/fin', 3000)), course);
  await ouvrir(visite(508));
  await ev(() => { window.__recKO = true; });
  const pistes8 = await ev(() => window.__pistes.length);
  await p.getByText('J’accepte l’enregistrement de la visite').click().catch(() => null);
  await p.fill('input[aria-label="Nom de qui accepte"]', 'Franchisé A').catch(() => null);
  await clique('Démarrer et enregistrer').catch(() => null);
  await attendre(() => /Micro indisponible/.test(document.body.innerText));
  await p.waitForTimeout(300);
  const ko8 = await ev(() => new Promise(ok => { const r = indexedDB.open('cockpit-visites'); r.onsuccess = () => { const d = r.result;
    const q = d.transaction('cache').objectStore('cache').get('enreg:508'); q.onsuccess = () => { d.close(); ok({ meta: q.result ? q.result.val : null, micro: window.__pistes.length, ferme: window.__pistes[window.__pistes.length - 1].stopped === true }); }; }; }));
  verifier('le MediaRecorder refusé : aucun segment compté, le micro refermé', ko8.micro === pistes8 + 1 && ko8.ferme && (!ko8.meta || !ko8.meta.n), JSON.stringify(ko8));
  await ev(() => { window.__recKO = false; });

  /* ——— 9. Revue finale 5 : l'audio ne reste pas sur la tablette au-delà de la promesse. */
  console.log('9. Les tranches refusées (409 au-delà de 7 jours, 404)');
  REFUS_VIS['509'] = 409; REFUS_VIS['510'] = 404;
  const poser = (lignes) => ev(l => new Promise(ok => { const r = indexedDB.open('cockpit-visites'); r.onsuccess = () => { const d = r.result; const t = d.transaction('audio', 'readwrite');
    l.forEach(x => t.objectStore('audio').put(Object.assign({ mime: 'audio/webm', blob: new Blob(['son']) }, x))); t.oncomplete = () => { d.close(); ok(true); }; }; }), lignes);
  const J = 86400000, now = Date.now();
  await poser([{ cle: '509|s1abcd|0', visite: '509', segment: 's1abcd', index: 0, le: now - 8 * J }, { cle: '509|s1abcd|1', visite: '509', segment: 's1abcd', index: 1, le: now - J },
    { cle: '510|s1abcd|0', visite: '510', segment: 's1abcd', index: 0, le: now }, { cle: '510|s2abcd|0', visite: '510', segment: 's2abcd', index: 0, le: now }]);
  await ev(() => window.Enregistreur.envoyer());
  await p.waitForTimeout(500);
  const restent = await ev(() => new Promise(ok => { const r = indexedDB.open('cockpit-visites'); r.onsuccess = () => { const d = r.result;
    const q = d.transaction('audio').objectStore('audio').getAllKeys(); q.onsuccess = () => { d.close(); ok(q.result.filter(k => /^5(09|10)\|/.test(k))); }; }; }));
  verifier('409 : la tranche de plus de 7 jours effacée de la tablette, la récente gardée', Array.isArray(restent) && restent.includes('509|s1abcd|1') && !restent.includes('509|s1abcd|0'), JSON.stringify(restent));
  verifier('404 (visite effacée) : toutes ses tranches effacées de la tablette', Array.isArray(restent) && !restent.some(k => /^510\|/.test(k)), JSON.stringify(restent));
  // Revue finale 3 : deux démarrages de l'enregistreur pendant la même invite du micro — une seule session.
  const deux = await ev(async () => { const E = window.Enregistreur; const a = new E({ visite: '599' }), b = new E({ visite: '599' }); window.__gumDelai = 300;
    const n = window.__recs.length, m = window.__pistes.length; const r = await Promise.all([a.demarrer(), b.demarrer()]); window.__gumDelai = 0;
    const o = { r: r.map(x => x === true), nouveaux: window.__recs.length - n, micros: window.__pistes.length - m };
    for (const x of [a, b]) { if (x.actif) { await x.arreter(); } } return o; });
  verifier('deux démarrages simultanés de l’enregistreur : le second ignoré, un seul micro ouvert', deux && JSON.stringify(deux.r) === '[true,false]' && deux.nouveaux === 1 && deux.micros === 1, JSON.stringify(deux));

  await b.close();
  const ko = resultats.filter(x => !x[1]).length;
  console.log(ko ? `\n${ko} vérification(s) en échec sur ${resultats.length}.` : `\nLes ${resultats.length} vérifications passent.`);
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
