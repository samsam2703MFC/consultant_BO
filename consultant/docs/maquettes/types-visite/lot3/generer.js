/* Lot 3 « Rapport automatique » : captures AVANT (les écrans tels que le code de ce dépôt les dessine aujourd'hui) et maquettes
 * APRÈS (le même écran, où le contenu changé est dessiné par-dessus avec les classes de l'écran). Rien n'est codé : c'est ce
 * qu'on valide. Conception : docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md (§5.3, §7 lot 3).
 * TOUT EST LOCAL : aucune requête ne quitte la machine. La tablette (consultant/public/controle/, visites.js) et le cockpit
 * (#/franchises, suivi-vals.js, suivi-tpl.js) sont ouverts à une adresse fictive (http://cockpit.local/consulant_bo/) dont chaque
 * fichier est lu dans ce dépôt, comme le site assemblé ; la garde (garde.js) est doublée ; toute autre adresse est refusée.
 * L'API est simulée :
 *   GET /visites/app          — la forme de ep_visites_app : les types livrés (../defauts.php), une visite régulière d'exemple ;
 *   GET /suivi/tableau        — réduit à ce que l'écran lit, la visite faite dans « rapport à adapter » ;
 *   GET /suivi/preparation, GET /suivi/rapport — rendus par le code (rapport.php : suPreparationVue, suRapportVue) ;
 *   tout autre GET rend {}, toute écriture {ok: true} (la capture n'en fait pas).
 * Le courriel « annonce » est celui que rend le code (../lot2/reel-franchise.php : suRendre).
 * Sont des EXEMPLES : Magasin A, Consultant A, Franchisé A, les dates et heures, la durée enregistrée, les tranches, les écarts
 * de checklist, les points, et surtout la transcription, le brouillon et les plans proposés (écrits pour la maquette).
 * Régénérer : node consultant/docs/maquettes/types-visite/lot3/generer.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = 'http://cockpit.local/consulant_bo/';
const SOURCES = ['shared', 'marketing', 'formation', 'consultant', 'panel', 'commercial', 'trooper', 'pilotage-reseau'];
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());
const CODE = JSON.parse(execFileSync('php', [path.join(__dirname, 'rapport.php')], { stdio: ['ignore', 'pipe', 'ignore'] }).toString());
const ANNONCE = JSON.parse(execFileSync('php', [path.join(__dirname, '../lot2/reel-franchise.php')]).toString());

/* ——— La tablette : une visite régulière de Magasin A, la checklist livrée. ——— */
const REG = DEF.types.find(t => t.code === 'reguliere');
const JOUR = '2026-12-10', VID = 501, SHOP = '1';
const visite = (o) => Object.assign({ id: VID, client_id: 'v501', shop: SHOP, consultant: 'c1', consultantNom: 'Consultant A', prevu_le: JOUR, debut_h: '09:00', duree_min: 90,
  motif: null, statut: 'en_cours', commence_a: JOUR + ' 09:04:00', termine_a: null, sentiment: null, positif: null, notes: null, meteo: null, execution: null,
  clients: null, causes: [], diagnostic: null, reco: null, type: 'reguliere', ics_seq: 0, maj_le: JOUR + ' 09:30:00', mode: 'sur_place', visioLien: null,
  checklist: REG.checklist, score: null, annoncee: true, prep: null, prepEnvoyeeLe: null, odjEnvoyeLe: null, rapportStatut: null, rapportEnvoyeLe: null,
  rapportLuLe: null, budgetCa: null, evaluation: null, personnel: null, outils: null }, o);
// Les étapes ne bloquent pas, pour aller droit à celle qu'on montre ; sauf le constat, bloquant comme le code le livre (BLOQUE_DEFAUT).
const LIBRE = { photos_ext: false, photos_int: false, 'mod:*': false, pistes: false, constat: true, meteo: false, evaluation: false, outils: false };
const app = (v) => ({ role: 'consultant', id: 'c1', shop: null, maintenant: JOUR + ' 10:12',
  boutiques: [{ id: SHOP, nom: 'Atelier - Magasin A', court: 'Magasin A', feu: 'vert', motifs: [], visiteEnCours: v.statut === 'en_cours' ? VID : null }],
  consultants: [{ id: 'c1', nom: 'Consultant A', profil: '', profilNom: '' }], visites: [v], points: [], photos: [], plans: [], msp: {}, equipe: {},
  checklist: REG.checklist, types: DEF.types, cadre: [], taches: [], delaisPoints: { P0: 2, P1: 7, P2: 14 }, causes: {}, causesDiag: {},
  seuils: { etapesBloquantes: LIBRE }, reperesNiveaux: [], langues: {}, frequence: {}, rayons: [] });
let APP = app(visite({ statut: 'confirmee', commence_a: null }));

/* ——— Le cockpit : la même visite, faite la veille, dans « rapport à adapter ». ——— */
const RAP = CODE.rapport, PREP = CODE.preparation;
// Ce que la doublure n'a pas : une adresse, l'envoi réglé, un délai fixe (le code le calcule sur l'heure de la capture).
Object.assign(RAP.envoi, { a: 'Franchisé A · adresse de Qui fait quoi', smtp: true, sms: Object.assign(RAP.envoi.sms, { actif: false }) });
RAP.roles.envoieNom = 'Consultant A'; RAP.roles.adapteNom = 'Consultant A';
RAP.delai = { limite: '2026-12-11 10:41', heures: 48, resteH: 24.5, depasse: false };
const COURTS = DEF.types.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique, annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto, points: t.points, nbTaches: t.nbTaches }));
const franchise = (id, court) => ({ id: String(id), court, feu: 'vert', motifs: [], due: null, responsable: 'Consultant A', responsableId: 'c1', langue: 'fr', langueNom: 'Français',
  derniere: { id: 41, le: '2026-12-09', typeNom: 'Régulière', checklist: { ok: 4, total: 7 } }, rapport: null,
  points: { n: 0, p0: 0, attente: 0, retard: 0, escalade: 0 }, prochaine: null, cadre: { faites: 1, attendu: 1, planifiees: 0 }, scoring: null });
const TABLEAU = { lu: JOUR + ' 10:00', aujourdhui: JOUR, semaine: { du: '2026-12-07', au: '2026-12-13', decalage: 0 }, consultant: '',
  consultants: [{ id: 'c1', nom: 'Consultant A', email: null }], types: COURTS, delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
  cartes: { preparer: [], tablette: [], adapter: [{ id: 41, court: 'Magasin A', le: '2026-12-09', h: '09:00', delai: RAP.delai }], envoye: [] },
  kpis: { visitesSemaine: 1, aPreparer: 0, surTablette: 0, aAdapter: 1, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
  franchises: [franchise(1, 'Magasin A'), franchise(2, 'Magasin B'), franchise(3, 'Magasin C')], points: [], corrections: [], nonSignees: [] };

const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(o) });
const MIME = { '.html': 'text/html', '.js': 'application/javascript', '.mjs': 'application/javascript', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ico': 'image/x-icon', '.webmanifest': 'application/manifest+json' };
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
      if (/\/suivi\/tableau$/.test(u.pathname)) { return json(r, TABLEAU); }
      if (/\/suivi\/preparation$/.test(u.pathname)) { return json(r, PREP); }
      if (/\/suivi\/rapport$/.test(u.pathname)) { return json(r, RAP); }
      if (/\/auth\/status$/.test(u.pathname)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi$/.test(u.pathname)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      return json(r, {});
    }
    if (/\/assets\/js\/garde\.js$/.test(u.pathname)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const rel = decodeURIComponent(u.pathname.replace(/^\/consulant_bo\//, '').replace(/^\//, '')) || 'index.html';
    const f = fichier(rel.endsWith('/') ? rel + 'index.html' : rel);
    if (!f) { return r.fulfill({ status: 404, contentType: 'text/plain', body: 'absent du dépôt : ' + rel }); }
    return r.fulfill({ status: 200, contentType: (MIME[path.extname(f)] || 'application/octet-stream') + '; charset=utf-8', body: fs.readFileSync(f) });
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  const plein = async (f) => { await p.waitForTimeout(500);
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, ...[...document.querySelectorAll('*')].filter(e => /(auto|scroll)/.test(getComputedStyle(e).overflowY)).map(e => e.scrollHeight + e.getBoundingClientRect().top)));
    const v = p.viewportSize(); if (h > v.height) { await p.setViewportSize({ width: v.width, height: Math.min(Math.ceil(h) + 20, 8000) }); await p.waitForTimeout(300); }
    await p.screenshot({ path: OUT + f, fullPage: true }); await p.setViewportSize(v); console.log('·', f); };
  const etape = re => p.evaluate(s => { const e = [...document.querySelectorAll('[data-a="etape"]')].find(x => new RegExp(s).test(x.textContent)); if (!e) { throw new Error('étape introuvable : ' + s); } e.click(); }, re);
  const tablette = async (v, w, h) => { APP = app(v); await p.setViewportSize({ width: w, height: h });
    await p.goto('about:blank'); await p.goto(BASE + 'controle/?id=c1#controle/' + VID, { waitUntil: 'load' });
    await p.waitForSelector('.tb-ctl', { timeout: 30000 }); await p.waitForTimeout(600); };

  // Le style commun des maquettes de la tablette (préfixe tb3-) : rectangles aux coins arrondis, un point de 8 px, pas de bande.
  const STYLE_TAB = `.vi .tb3{background:var(--color-surface);border:1px solid var(--color-border-secondary);border-radius:12px;padding:16px 18px;margin-bottom:12px}
    .vi .tb3 h3{margin:0 0 6px;font:400 20px var(--font-display)}.vi .tb3 p{margin:0 0 10px;font-size:13.5px;line-height:1.5;color:var(--color-text)}
    .vi .tb3 .mu{color:var(--color-text-muted)}.vi .tb3-l{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
    .vi .tb3-ck{display:flex;align-items:center;gap:10px;font-size:14px}.vi .tb3-ck i{width:22px;height:22px;border-radius:6px;border:1.5px solid var(--color-text);display:inline-flex;align-items:center;justify-content:center;font-style:normal;font-size:14px}
    .vi .tb3-ck i.on{background:var(--color-text);color:#fff}.vi .tb3 input.tb3-nom{height:44px;border-radius:10px;border:1px solid var(--color-border-secondary);padding:0 12px;font:400 14px var(--font-ui);width:260px;background:#fff}
    .vi .tb3-rec{display:flex;align-items:center;gap:14px;padding:10px 16px;margin-bottom:12px;background:var(--color-surface);border:1px solid var(--color-border-secondary);border-radius:12px}
    .vi .tb3-rec .tb3-pt{width:8px;height:8px;border-radius:4px;background:#B3261E;flex:0 0 8px}.vi .tb3-rec b{font:600 18px var(--font-ui);font-variant-numeric:tabular-nums}
    .vi .tb3-rec .tb-b{height:42px}.vi .tb3-rec small{font-size:12.5px;color:var(--color-text-muted)}.vi .tb3-rec .att{color:#9A5B00}
    .vi .tb3-l .tb-b{flex:0 0 auto}.vi .tb3-fac{font-size:13px;color:var(--color-text-muted);margin:0 0 12px}`;
  const style = (css) => p.evaluate(css => { const s = document.createElement('style'); s.textContent = css; document.head.appendChild(s); }, css);

  // ——— 1. La tablette, au début de la visite : AVANT « Démarrer la visite » ; APRÈS l'accord avant l'enregistrement.
  await tablette(visite({ statut: 'confirmee', commence_a: null }), 1180, 820);
  await plein('avant-tablette-accord.png');
  await style(STYLE_TAB);
  await p.evaluate(() => {
    const d = document.querySelector('.tb-dem');
    d.outerHTML = `<div class="tb3"><h3>Enregistrer la visite ?</h3>
      <p>Le son sert à écrire le brouillon du rapport. Les membres de l’équipe présents sont enregistrés aussi. Il est transcrit par ElevenLabs, qui le garde selon ses conditions habituelles ; chez nous, il est effacé dès la transcription faite.</p>
      <div class="tb3-l" style="margin-bottom:14px"><label class="tb3-ck"><i class="on">✓</i>J’accepte l’enregistrement de la visite</label><input class="tb3-nom" value="Franchisé A" aria-label="Nom de qui accepte"><span class="mu" style="font-size:12.5px">accepté à 09:02</span></div>
      <div class="tb3-l"><button class="tb-b p">▶ Démarrer et enregistrer</button><button class="tb-b">Démarrer sans enregistrer</button><span class="mu" style="font-size:12.5px">sans accord, la visite se fait comme aujourd’hui</span></div></div>`;
  });
  await plein('apres-tablette-accord.png');

  // ——— 2. La tablette, visite en cours, l'étape « Vu sur place et recommandation » : AVANT bloquante ; APRÈS l'enregistrement en cours
  // (durée, tranches envoyées ou en attente, Pause, Arrêter) et l'étape facultative.
  await tablette(visite({}), 1180, 820);
  await etape('Développement');
  await p.waitForFunction(() => [...document.querySelectorAll('[data-a="etape"]')].some(x => /Constat/.test(x.textContent)), null, { timeout: 10000 });
  await etape('Constat');
  await p.waitForFunction(() => /Vu sur place et recommandation/.test(document.querySelector('.tb-h').textContent), null, { timeout: 10000 });
  await plein('avant-tablette-enregistrement.png');
  await style(STYLE_TAB);
  await p.evaluate(() => {
    const m = document.querySelector('.tb-ctl');
    m.insertAdjacentHTML('afterbegin', `<div class="tb3-rec"><span class="tb3-pt"></span><span>Enregistrement</span><b>1:08:24</b>
      <small>68 tranches envoyées · <span class="att">1 en attente de réseau</span></small><span style="flex:1"></span>
      <button class="tb-b">❚❚ Pause</button><button class="tb-b">■ Arrêter</button></div>`);
    const st = document.querySelector('.tb-step');
    st.insertAdjacentHTML('afterbegin', '<p class="tb3-fac">Facultatif : le brouillon viendra de l’enregistrement. Ce que vous écrivez ici l’emporte sur la proposition.</p>');
    // L'étape n'arrête plus « Suivant » : plus de « Reste : … » en rouge, le bouton redevient normal.
    const s = document.querySelector('.tb-suiv'); const r = s && s.querySelector('span.xs'); if (r) { r.remove(); }
    const bt = s && s.querySelector('.tb-b'); if (bt) { bt.classList.remove('bloque'); }
    [...document.querySelectorAll('.tb-sous button')].forEach(x => { if (/Constat/.test(x.textContent)) { const sm = x.querySelector('small'); if (sm) { sm.textContent = 'facultatif'; } } });
  });
  await plein('apres-tablette-enregistrement.png');

  // ——— 3. Au bureau, la visite en visio ouverte dans le navigateur (le même écran que la tablette) : AVANT tel quel ; APRÈS le lien de
  // la visio, l'accord coché au début de l'appel, « Enregistrer l'appel » (onglet + micro) et le repli « Déposer un fichier audio ».
  await tablette(visite({ mode: 'visio', visioLien: 'https://meet.google.com/abc-defg-hij', commence_a: JOUR + ' 09:31:00', debut_h: '09:30' }), 1440, 900);
  await plein('avant-bureau-visio.png');
  await style(STYLE_TAB + `.vi .tb3-v{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:18px;align-items:start}.vi .tb3-v>div+div{border-left:1px solid var(--color-border-tertiary);padding-left:18px}
    .vi .tb3 a{color:var(--color-primary)}`);
  await p.evaluate(() => {
    document.querySelector('.tb-ctl').insertAdjacentHTML('afterbegin', `<div class="tb3"><div class="tb3-l" style="margin-bottom:12px"><h3 style="margin:0">Visio</h3><a href="#">meet.google.com/abc-defg-hij</a><span style="flex:1"></span><button class="tb-b">Ouvrir la visio ↗</button></div>
      <div class="tb3-v"><div><div class="tb3-l" style="margin-bottom:8px"><label class="tb3-ck"><i class="on">✓</i>Accord pour l’enregistrement</label><input class="tb3-nom" value="Franchisé A" aria-label="Nom de qui accepte"><span class="mu" style="font-size:12.5px">09:31</span></div>
        <p class="mu" style="font-size:12.5px;margin:0">Annoncé dans l’ordre du jour, coché au début de l’appel. Les personnes à l’écran sont enregistrées aussi ; le son est transcrit par ElevenLabs, qui le garde selon ses conditions habituelles.</p></div>
      <div><div class="tb3-l" style="margin-bottom:6px"><button class="tb-b p">Enregistrer l’appel</button></div>
        <p class="mu" style="font-size:12.5px;margin:0 0 14px">Le son de l’onglet de la visio et votre micro. Chrome et Edge.</p>
        <div class="tb3-l" style="margin-bottom:6px"><button class="tb-b">Déposer un fichier audio</button></div>
        <p class="mu" style="font-size:12.5px;margin:0">Sinon : le fichier exporté de l’outil de visio (Meet, Teams, Zoom…).</p></div></div></div>`);
  });
  await plein('apres-bureau-visio.png');

  await cockpit(p, plein, style);
  await courriel(p, plein);
  await cotes(p);
  console.log('appels /api/ (tous servis en local) :', appels.length);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });

/* ——— L'étape 5 : les EXEMPLES écrits pour la maquette (une boulangerie-pâtisserie de franchise belge). ——— */
// La transcription, par locuteur (Scribe distingue les voix ; le consultant les nomme). Les passages marqués « vu » justifient
// le champ « Vu sur place », celui qu'on a cliqué.
const TRANS = [
  ['c', '00:02:10', 'On commence par la vitrine. À quelle heure vous remettez des croissants l’après-midi ?'],
  ['f', '00:02:18', 'Vers 15 h, une plaque. Après, on attend la fin de journée pour ne pas avoir d’invendus.', 'vu'],
  ['c', '00:02:31', 'Hier à 16 h, la vitrine viennoiserie était à moitié vide. À la sortie de l’école, les clients ne trouvent plus rien.', 'vu'],
  ['e', '00:12:05', 'Les tartes d’hier, on les a remises devant, elles étaient encore belles.', 'vu'],
  ['c', '00:12:14', 'Je comprends, mais c’est jour J. Celles d’hier partent en invendus, on les note.'],
  ['f', '00:24:40', 'Le pain sort bien, la cuisson est régulière depuis qu’on a changé le programme du four.'],
  ['c', '00:24:52', 'Oui, la croûte est belle, c’est un des meilleurs pains blancs de mes dernières visites.'],
  ['c', '00:41:03', 'Les étiquettes des tartes ne sont plus celles du référentiel : il faut reprendre le planogramme de décembre.', 'vu'],
  ['f', '00:41:15', 'On les a imprimées nous-mêmes en novembre, je ne savais pas qu’il y avait les nouvelles.'],
  ['c', '01:02:30', 'On se met d’accord : deux plaques de croissants à 15 h 30, et on regarde les invendus du soir pendant deux semaines.'],
  ['f', '01:02:44', 'D’accord. Et si ça reste, on revient à une plaque.']];
const VOIX = { c: ['Consultant A', 'var(--color-primary)'], f: ['Franchisé A', '#2F5D8A'], e: ['Voix 3', '#6B5A2E'] };
const CHAMPS = {
  phrase: 'Belle cuisson du pain ; la vitrine viennoiserie se vide trop tôt l’après-midi.',
  positifConsultant: 'Pain très bien cuit, belle croûte.',
  positifPropose: 'Pain blanc régulier depuis le nouveau programme du four ; accueil souriant.',
  diagnostic: 'À 16 h, vitrine viennoiserie à moitié vide : une seule plaque à 15 h, par peur des invendus. Deux tartes de la veille remises en vitrine. Étiquettes des tartes imprimées sur place, hors référentiel.',
  reco: 'Deux plaques de croissants à 15 h 30, invendus du soir notés pendant deux semaines. Tartes en jour J. Étiquettes reprises du planogramme de décembre.' };
const PLANS_IA = [['P1', 'Tartes de la veille retirées de la vitrine', '2026-12-11'], ['P2', 'Invendus du soir notés chaque jour, deux semaines', '2026-12-24']];

async function cockpit(p, plein, style) {
  const ouvrir = async () => {
    await p.setViewportSize({ width: 1600, height: 1000 });
    await p.goto('about:blank'); await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
    await p.waitForFunction(() => [...document.querySelectorAll('[data-screen="suivi-assistant"] button')].some(e => /rapport à adapter/.test(e.textContent)), null, { timeout: 30000 });
    await p.evaluate(() => { [...document.querySelectorAll('[data-screen="suivi-assistant"] button')].find(x => /rapport à adapter/.test(x.textContent)).click(); });
    await p.waitForSelector('.sva-rap', { timeout: 30000 }); await p.waitForTimeout(400);
    await style(`.sva-l3-t .mko-corps{display:flex;flex-direction:column;gap:2px}.sva-l3-seg{padding:7px 9px;border-radius:8px;font-size:12.5px;line-height:1.45}
      .sva-l3-seg.vu{background:#FBF1E1}.sva-l3-seg:not(.vu){color:#5d5852}.sva-l3-seg b{font-weight:600;font-size:11.5px}.sva-l3-seg small{color:var(--color-text-muted);font-size:10.5px;margin-left:6px}
      .sva-l3-sel{font-size:12px;margin:0 0 6px;display:flex;gap:8px;align-items:baseline}.sva-l3-sel a{color:var(--color-primary);margin-left:auto;font-size:11.5px}
      .sva-l3-lab{display:flex;align-items:baseline;gap:6px}.sva-l3-lab .pr{color:#9A5B00;text-transform:none;letter-spacing:0;font-size:11px;font-weight:400}.sva-l3-lab .va{color:var(--green);text-transform:none;letter-spacing:0;font-size:11px;font-weight:400}
      .sva-l3-sous{display:flex;align-items:center;gap:10px;margin-top:5px;font-size:11px;color:var(--color-text-muted)}.sva-l3-sous a{color:var(--color-primary)}
      .sva-l3-btn{font:400 11px var(--font-ui);padding:3px 10px;border-radius:7px;border:1px solid var(--color-border-secondary);background:var(--color-surface);color:var(--color-text)}
      .sva-l3-foc{border-color:var(--color-primary)!important;box-shadow:0 0 0 2px rgba(141,29,44,.12)}
      .sva-l3-duo{display:grid;grid-template-columns:1fr 1fr;gap:8px}.sva-l3-ia{font-size:12px;line-height:1.45;background:#F6F1EC;border-radius:8px;padding:7px 9px;color:#4a4a4a}
      .sva-l3-ia small{display:block;color:#9A5B00;font-size:10.5px;margin-bottom:2px}
      .sva-l3-pl{display:grid;grid-template-columns:auto 26px minmax(0,1fr);gap:8px;align-items:center;padding:8px 0;border-top:1px solid var(--color-border-tertiary);font-size:12.5px}
      .sva-l3-pl:first-child{border-top:none;padding-top:0}.sva-l3-pl .pr{font-weight:600}.sva-l3-pl .p0,.sva-l3-pl .p1{color:var(--stop)}.sva-l3-pl b{font-weight:400;display:block}.sva-l3-pl small{display:block;color:var(--color-text-muted);font-size:11px}.sva-l3-pl small.ia{color:#9A5B00}
      .sva-l3-pl.off b{color:#6e6862;font-weight:400}.sva-l3-att{font-size:12px;color:#9A5B00}.sva-l3-ko{font-size:12.5px;color:var(--stop)}
      .sva-l3-etat p{margin:0 0 6px;font-size:12.5px;line-height:1.5}.sva-l3-etat .mu{color:var(--color-text-muted)}`);
  };
  await ouvrir();
  await plein('avant-rapport.png');

  // Ce qui se dessine par-dessus, selon l'état : 'brouillon' (le brouillon proposé), 'attente' (transcription en cours),
  // 'sans' (pas de brouillon : à rédiger à la main).
  const dessiner = (etat) => p.evaluate(({ etat, TRANS, VOIX, CHAMPS, PLANS_IA }) => {
    const esc = s => String(s).replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[ch]);
    const carte = (titre, mini, corps, cls) => `<div class="mko-carte ${cls || ''}"><div class="mko-ct"><span class="mko-lab">${titre}</span>${mini ? `<span class="mko-mini">${mini}</span>` : ''}</div><div class="mko-corps">${corps}</div></div>`;
    const rap = document.querySelector('.sva-rap'); const [gauche, droite] = rap.querySelectorAll(':scope > .sv-pile');
    const lead = document.querySelector('.sva-lead'); const act = rap.nextElementSibling;
    const envoyer = [...act.querySelectorAll('button')].find(x => /Envoyer au franchisé/.test(x.textContent));
    const envoi = [...droite.querySelectorAll('.mko-carte')].find(x => /L’envoi/.test(x.textContent));
    const delai = envoi.querySelector('.mko-corps > div:last-child');
    if (etat === 'brouillon') {
      lead.textContent = 'Le brouillon écrit d’après l’enregistrement (1 h 08), relu au bureau : validez ou corrigez chaque champ proposé, puis envoyez.';
      const lab = (nom, st) => `<label class="sva-l3-lab">${nom}${st === 'p' ? '<span class="pr">&nbsp;· proposé</span>' : st === 'v' ? '<span class="va">&nbsp;· validé</span>' : ''}</label>`;
      const sous = (st, n, qui) => `<div class="sva-l3-sous">${st === 'p' ? '<button class="sva-l3-btn">Valider</button>' : ''}${st === 'v' ? `<span>${esc(qui)}</span>` : ''}<a href="#">${n} passage${n > 1 ? 's' : ''}</a></div>`;
      const champ = (nom, val, st, n, rows, qui, foc) => `<div class="f sv-f1">${lab(nom, st)}<textarea class="mko-inp sv-ta${foc ? ' sva-l3-foc' : ''}" rows="${rows}">${esc(val)}</textarea>${sous(st, n, qui)}</div>`;
      const puces = (l, on) => `<div class="cx-puces">${l.map(n => `<button class="cx-pu${on.includes(n) ? ' on' : ''}">${esc(n)}</button>`).join('')}</div>`;
      const texte = gauche.querySelector('.mko-carte');
      texte.querySelector('.mko-corps').innerHTML = champ('En une phrase', CHAMPS.phrase, 'v', 2, 2, 'Consultant A · 10/12 10:18')
        + `<div class="f sv-f1">${lab('Ce qui va bien', '')}<div class="sva-l3-duo"><textarea class="mko-inp sv-ta" rows="3">${esc(CHAMPS.positifConsultant)}</textarea>
            <div class="sva-l3-ia"><small>proposé à côté · le vôtre est gardé</small>${esc(CHAMPS.positifPropose)}<div class="sva-l3-sous"><button class="sva-l3-btn">Reprendre</button><a href="#">2 passages</a></div></div></div></div>`
        + `<div class="gc-form sv-f2"><div class="f"><label>Ressenti</label>${puces(['1', '2', '3', '4', '5'], ['4'])}<div class="sva-l3-sous">de la tablette</div></div>
            <div class="f">${lab('Exécution', 'p')}${puces(['Standards appliqués', 'Quelques raccourcis', 'Écarts fréquents'], ['Quelques raccourcis'])}${sous('p', 2)}</div>
            <div class="f">${lab('Clients', 'v')}${puces(['Clients satisfaits', 'Clients mitigés', 'Clients insatisfaits'], ['Clients satisfaits'])}${sous('v', 1, 'Consultant A · 10:19')}</div></div>`
        + `<div class="f sv-f1">${lab('Le vrai problème · causes', 'p')}${puces(['Production mal synchronisée', 'Équipe démotivée', 'Décor, ambiance qui n’invite pas', 'Prix mal positionnés', 'Approvisionnement, ruptures', 'Accueil, vente', 'Hygiène, propreté', 'Autre'], ['Production mal synchronisée'])}${sous('p', 2)}</div>`
        + champ('Vu sur place', CHAMPS.diagnostic, 'p', 4, 4, '', true) + champ('Recommandation', CHAMPS.reco, 'p', 2, 3);
      const plans = [...gauche.querySelectorAll('.mko-carte')][1];
      const tab = [['P1', 'Vitrine pleine à 16 h', '16/12', 'tablette', true], ['P2', 'Étiquettes des tartes', '23/12', 'tablette', true]]
        .concat(PLANS_IA.map(x => [x[0], x[1], x[2].slice(8, 10) + '/' + x[2].slice(5, 7), 'proposé d’après l’enregistrement', false]));
      plans.querySelector('.mko-mini').textContent = '2 partent au franchisé · 2 proposés, à cocher';
      plans.querySelector('.mko-corps').innerHTML = tab.map(([pr, t, e, src, on]) => `<div class="sva-l3-pl${on ? '' : ' off'}"><button class="sv-bas${on ? ' on' : ''}"><i></i></button><span class="pr ${pr.toLowerCase()}">${pr}</span><span><b>${esc(t)}</b><small class="${on ? '' : 'ia'}">${esc(src)} · échéance ${e}</small></span></div>`).join('');
      const seg = TRANS.map(([v, h, t, k]) => `<div class="sva-l3-seg${k === 'vu' ? ' vu' : ''}"><b style="color:${VOIX[v][1]}">${VOIX[v][0]}</b><small>${h}</small><div>${esc(t)}</div></div>`).join('');
      droite.insertAdjacentHTML('afterbegin', carte('La transcription', '1 h 08 · 3 voix · français',
        `<div class="sva-l3-sel"><b>Vu sur place</b><span class="mko-mu">4 passages</span><a href="#">toute la transcription</a></div>${seg}
         <div class="mko-mu" style="margin-top:6px;font-size:11px">Le son a été effacé le 09/12 à 10:52, la transcription faite.</div>`, 'sva-l3-t'));
      delai.insertAdjacentHTML('afterend', '<div class="sva-l3-att" style="margin-top:4px">Ne part pas seul tant qu’un champ proposé n’est pas validé : relance à Consultant A.</div>');
      envoyer.disabled = true;
      envoyer.insertAdjacentHTML('afterend', '<span class="sva-l3-att">4 champs proposés à valider</span>');
    } else if (etat === 'attente') {
      lead.textContent = 'La visite a été enregistrée : le brouillon arrive de la transcription. En attendant, vous pouvez relire celui de la tablette.';
      droite.insertAdjacentHTML('afterbegin', carte('La transcription', 'en cours', `<div class="sva-l3-etat"><p><b>Transcription en cours</b></p>
        <p class="mu">Son reçu : 1 h 08, la dernière tranche à 10:41. Chez ElevenLabs depuis 10:43 ; le brouillon suit.</p>
        <p class="mu">Sans brouillon le jeu 10/12 à 10:41, l’envoi se débloque.</p></div>`, 'sva-l3-t'));
      delai.insertAdjacentHTML('afterend', '<div class="sva-l3-att" style="margin-top:4px">Pas d’envoi automatique pendant la transcription.</div>');
      envoyer.disabled = true;
      envoyer.insertAdjacentHTML('afterend', '<span class="sva-l3-att">transcription en cours</span>');
    } else {
      droite.insertAdjacentHTML('afterbegin', carte('La transcription', '', `<div class="sva-l3-etat"><p class="sva-l3-ko">Pas de brouillon : à rédiger à la main</p>
        <p class="mu">ElevenLabs n’a pas répondu, deux essais (10:43, 11:13). Noté au journal.</p></div>`, 'sva-l3-t'));
    }
    if (envoyer.disabled) { envoyer.style.opacity = '.45'; }
  }, { etat, TRANS, VOIX, CHAMPS, PLANS_IA });

  await dessiner('brouillon'); await plein('apres-rapport.png');
  await ouvrir(); await dessiner('attente'); await plein('apres-rapport-transcription.png');
  await ouvrir(); await dessiner('sans'); await plein('apres-rapport-sans-brouillon.png');
}

/* ——— Le courriel « annonce » d'une visite en visio : AVANT tel que le code le rend (../lot2/reel-franchise.php) ; APRÈS le paragraphe
 * de l'enregistrement, ajouté sous la ligne de visio. ——— */
async function courriel(p, plein) {
  const page = (html) => `<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><style>body{margin:0;padding:24px;background:#F6F1EC;font:15px/1.5 system-ui,sans-serif;color:#1d1a17}
    .m{background:#fff;border:1px solid #e5ddd5;border-radius:12px;padding:20px 24px}.s{font-weight:700;margin:0 0 14px}.n{background:#FBF1E1;border-radius:6px}</style></head><body><div class="m"><p class="s">${ANNONCE.sujet}</p>${html}</div></body></html>`;
  await p.setViewportSize({ width: 760, height: 900 });
  await p.setContent(page(ANNONCE.html)); await plein('avant-courriel.png');
  const para = '<p style="margin:0 0 12px" class="n">Avec votre accord, la visio sera enregistrée pour écrire le rapport : nous vous le demanderons au début de l’appel. Les personnes présentes à l’écran sont enregistrées aussi. Le son est transcrit par ElevenLabs, qui le garde selon ses conditions habituelles ; chez nous, il est effacé dès la transcription faite. Sans accord, rien n’est enregistré.</p>';
  const i = ANNONCE.html.indexOf('</p>', ANNONCE.html.indexOf('visioconférence')) + 4;
  if (i < 4) { throw new Error('ligne de visio introuvable dans le courriel'); }
  await p.setContent(page(ANNONCE.html.slice(0, i) + para + ANNONCE.html.slice(i))); await plein('apres-courriel.png');
}

/* ——— Côte à côte : chaque avant à gauche, son après à droite (cote-*.png). ——— */
async function cotes(p) {
  const paires = [['tablette-accord', 'avant-tablette-accord.png', 'apres-tablette-accord.png', 'Tablette : l’accord avant l’enregistrement, au début de la visite'],
    ['tablette-enregistrement', 'avant-tablette-enregistrement.png', 'apres-tablette-enregistrement.png', 'Tablette : la visite enregistrée, l’étape « Vu sur place et recommandation » facultative'],
    ['bureau-visio', 'avant-bureau-visio.png', 'apres-bureau-visio.png', 'Au bureau : la visite en visio, enregistrer l’appel ou déposer un fichier audio'],
    ['rapport', 'avant-rapport.png', 'apres-rapport.png', 'Étape 5 « Le rapport » : le brouillon proposé, la transcription à droite'],
    ['rapport-transcription', 'avant-rapport.png', 'apres-rapport-transcription.png', 'Étape 5 « Le rapport » : transcription en cours'],
    ['rapport-sans-brouillon', 'avant-rapport.png', 'apres-rapport-sans-brouillon.png', 'Étape 5 « Le rapport » : pas de brouillon, à rédiger à la main'],
    ['courriel', 'avant-courriel.png', 'apres-courriel.png', 'Ordre du jour d’une visite en visio (courriel « annonce »)']];
  await p.setViewportSize({ width: 1800, height: 900 });
  for (const [n, a, z, titre] of paires) {
    const img = f => 'data:image/png;base64,' + fs.readFileSync(OUT + f).toString('base64');
    await p.setContent(`<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#EAE4DC;font:600 15px -apple-system,'Segoe UI',sans-serif;color:#222;padding:18px}
      h1{font-size:18px;margin:0 0 12px}.g{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}.g div b{display:block;margin-bottom:6px;letter-spacing:.1em;text-transform:uppercase;font-size:12px;color:#777}
      img{width:100%;border-radius:8px;border:1px solid #d8cfc6;background:#fff}</style></head><body><h1>${titre}</h1><div class="g"><div><b>Avant</b><img src="${img(a)}"></div><div><b>Après</b><img src="${img(z)}"></div></div></body></html>`);
    await p.waitForTimeout(300); await p.screenshot({ path: OUT + 'cote-' + n + '.png', fullPage: true }); console.log('·', 'cote-' + n + '.png');
  }
}
