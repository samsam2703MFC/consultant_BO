/* L'écran de l'horaire proposé (panel/public/dashboard/equipe.js), sans navigateur : les propositions de l'étape « Le
 * chiffre », « à revoir », les jours fériés, le recalcul. Lancé par tests_equipe_horaire.php ; code 1 si une épreuve tombe. */
const fs = require('fs'), vm = require('vm'), path = require('path');
let ko = 0; const verif = (nom, ok, vu) => { if (!ok) { ko++; } console.log((ok ? 'ok  ' : 'KO  ') + nom + (ok ? '' : ' — vu : ' + JSON.stringify(vu))); };
const src = fs.readFileSync(path.join(__dirname, '../public/dashboard/equipe.js'), 'utf8');
if (src.split('window.DashEquipe = {').length !== 2) { console.log('KO  equipe.js ne s’ouvre plus à l’épreuve'); process.exit(1); }
const el = () => new Proxy(function () {}, { get: (t, k) => k === 'querySelectorAll' ? () => [] : k === 'isConnected' ? true : k === Symbol.toPrimitive ? () => '' : k === 'classList' ? { add() {}, remove() {}, toggle() {} } : k === 'style' || k === 'dataset' ? {} : k in t ? t[k] : () => null, set: (t, k, v) => { t[k] = v; return true; } });
const w = { location: { search: '', hash: '' }, addEventListener() {}, matchMedia: () => ({ matches: false, addEventListener() {} }), localStorage: { getItem: () => null, setItem() {} } };
const ctx = { window: w, document: { addEventListener() {}, createElement: el, querySelector: () => null, body: el(), activeElement: null }, localStorage: w.localStorage, location: w.location, navigator: {}, console, setTimeout, clearTimeout, setInterval: () => 0, URLSearchParams, Intl, Date, Math, JSON, Promise, fetch: () => new Promise(() => {}) };
vm.createContext(ctx); vm.runInContext(src.replace('window.DashEquipe = {', 'window.__t = { st, asPropositions, asRetenus, asPlanningAbs, asAppliquer, asRefaire, rendAssistant, asProposee, asQuatre, asPlTaches };\n  window.DashEquipe = {'), ctx);
const T = w.__t, st = T.st, J = [...Array(7)].map((_, i) => '2027-01-' + String(4 + i).padStart(2, '0'));
const V = { id: 1, nom: 'Vente', secteur: null }, B = { id: 2, nom: 'Boulanger', secteur: 3 }, pers = (id, nom, postes) => ({ id, nom, actif: true, taux: 15, postes, secteurs: postes.map(p => p.secteur).filter(Boolean), contrat: null, franchise: false });
const sv = (cle, employe, de, a, section) => ({ cle, employe, date: J[0], de, a, section, sectionNom: section, role: 'base' });
const c = (section, x) => Object.assign({ hMin: null, hMax: null, seul: false, ouvrir: true, fermer: true, section }, x);
/** Un lundi à trois personnes au plus, 600 € de CA : il y a toujours des heures de trop. */
function lundi(employes, services, conditions, plus) {
  const P = { du: J[0], au: J[6], aujourdhui: '2026-12-29', employes, secteurs: [{ id: 3, nom: 'Boulangerie' }], jours: J.map((d, i) => ({ date: d, objectif: i ? null : 600, ca: null, services: [], absences: [], lu: true })), budget: { cible: 17, rouge: 20, noir: 22 }, durees: { min: 4, max: 8 }, ouvertures: { 1: [420, 720] }, suites: {}, rechutes: {}, options: {} };
  const H = { services, trous: [], souhaits: [], conditions, fiches: { total: 3, vides: [], illisibles: [] }, sansPoste: [], feries: [], motif: null };
  const A = Object.assign({ du: J[0], base: 'proposition', H, H0: H, H0f: '', fermes: new Set(), etats: {}, choix: {}, hv: 0, hAbs: '|', hSeq: 0, etape: 2, max: 2, coches: new Set(), props: null }, plus);
  st.shop = '4'; st.PS = P; st.as = A; st.opts.proposition = true;
  const props = T.asPropositions(T.asPlanningAbs(A, P), T.asRetenus(A), null, null, H.conditions);
  return { A, P, props, L: T.asAppliquer(T.asRetenus(A), props, new Set(props.map((_, i) => i))) };
}
const Anna = pers(1, 'Anna X', [V]), Bob = pers(2, 'Bob X', [V]), Carl = pers(3, 'Carl X', [B, V]), noms = r => r.L.map(p => p.employe).sort().join();
const trois = [sv('b', 2, '06:45', '12:15', 'c'), sv('r', 1, '06:45', '12:15', 'c'), sv('p', 3, '06:45', '12:15', 's3')];
let r = lundi([Anna, Bob, Carl], trois, { 1: c('c'), 2: c('c', { seul: true }), 3: c('s3') });
verif('Bob peut être seul·e : c’est Anna qu’on retire, jamais Bob ni le fournil', noms(r) === '2,3', r.props.map(p => p.t));
r = lundi([Anna, Bob, Carl], trois, { 1: c('c'), 2: c('c'), 3: c('s3') });
verif('personne ne peut être seul·e : rien ne se retire', noms(r) === '1,2,3' && r.props.length === 0, r.props.map(p => p.t));
r = lundi([Anna, Bob, Carl], [trois[0], trois[2]], { 2: c('c', { seul: true }), 3: c('s3') });
verif('un boulanger qui sait vendre ne tient pas le comptoir', noms(r) === '2,3', r.props.map(p => p.t));
const deux = [trois[0], trois[1]];
r = lundi([Anna, Bob], deux, { 1: c('c', { seul: true, ouvrir: false }), 2: c('c', { seul: true }) });
verif('qui ne peut pas ouvrir ne reste pas à l’ouverture', noms(r) === '2', r.props.map(p => p.t));
r = lundi([Anna, Bob], deux, { 1: c('c', { seul: true }), 2: c('c', { seul: true, fermer: false }) });
verif('qui ne peut pas fermer ne reste pas à la fermeture', noms(r) === '1', r.props.map(p => p.t));
r = lundi([Anna, Bob], deux, { 1: c('c', { seul: true, hMin: 5 }), 2: c('c', { seul: true, hMin: 5 }) });
verif('personne ne passe sous ses heures minimum', r.props.length === 0, r.props.map(p => p.t));
// « À revoir » : ce que ses services laissent au comptoir se dit à l'étape 2 et à la vérification.
r = lundi([Anna, Bob, Carl], trois, { 1: c('c'), 2: c('c', { seul: true }), 3: c('s3') }, { etats: { 2: 'r' } });
let h = T.asProposee(r.A, r.P)[0]; verif('à revoir : Anna seul·e, dit à l’étape 2', /Lundi 4 janvier 06:45–12:15 : Anna seul·e au comptoir/.test(h), h.match(/tant que[^<]*/g));
r.A.props = []; h = T.asQuatre(r.A, r.P)[0]; verif('… et à la vérification', /Anna seul·e/.test(h), h.match(/<tbody>.*?<\/tr>/));
r = lundi([Anna, Bob, Carl], [trois[0], trois[2]], { 1: c('c'), 2: c('c', { seul: true }), 3: c('s3') }, { etats: { 2: 'r' } });
h = T.asProposee(r.A, r.P)[0]; verif('à revoir : personne au comptoir, dit', /Lundi 4 janvier 07:00–12:00 : personne au comptoir/.test(h), h.match(/tant que[^<]*/g));
r.A.etats = {}; h = T.asProposee(r.A, r.P)[0]; verif('sans « à revoir » : rien de plus', !/tant que/.test(h));
// Sans heures d'ouverture connues : les heures d'habitude tiennent lieu d'ouverture, rien n'est « hors de l'ouverture ».
const sansH = (gens, sv, cond, plus) => { const x = lundi(gens, sv, cond, plus); x.P.ouvertures = {}; x.A.PAmemo = null; x.A.Pmemo = null; x.props = T.asPropositions(T.asPlanningAbs(x.A, x.P), T.asRetenus(x.A), null, null, cond); x.L = T.asAppliquer(T.asRetenus(x.A), x.props, new Set(x.props.map((_, i) => i))); return x; };
r = sansH([Anna, Bob, Carl], [sv('b', 1, '06:45', '12:45', 'c'), sv('r', 2, '12:30', '18:30', 'c'), sv('p', 3, '06:45', '12:45', 's3')], { 1: c('c', { seul: true }), 2: c('c', { seul: true }), 3: c('s3') });
verif('sans heures connues : le comptoir ne se vide pas', noms(r) === '1,2,3' && r.props.length === 0, r.props.map(p => p.t));
r = sansH([Anna, Bob], [sv('b', 1, '06:45', '12:45', 'c'), sv('r', 2, '12:30', '18:30', 'c')], { 1: c('c', { seul: true }), 2: c('c', { seul: true }) }, { etats: { 2: 'r' } });
h = T.asProposee(r.A, r.P)[0]; verif('… et « à revoir » dit les heures sans personne', /12:45–18:30 : personne au comptoir/.test(h), h.match(/tant que[^<]*/g));
// Une absence non payée de quelqu'un déjà au planning : plus une présence, son remplacement tient.
r = lundi([Object.assign({}, Anna, { contrat: 'temporary_work' }), Bob], [trois[0]], { 1: c('c', { seul: true }), 2: c('c', { seul: true }) }, { etats: { 1: 'a' }, motifs: { 1: 'nonpaye' } });
r.P.jours[0].services = [{ id: 50, employe: 1, de: '06:45', a: '12:15' }]; r.A.PAmemo = null; r.A.Pmemo = null; r.A.props = T.asPropositions(T.asPlanningAbs(r.A, r.P), T.asRetenus(r.A), null, null, r.A.H.conditions);
h = T.asQuatre(r.A, r.P)[0]; verif('l’absente non payée déjà au planning : son remplaçant reste', r.A.props.length === 0 && /<td class="num">1<\/td>/.test(h) && /à retirer par « Absence ou congé » : Anna X/.test(h), [r.A.props.map(p => p.t), h.match(/eqp-note[^<]*<?/g)]);
verif('… et ne reçoit pas de tâche', T.asPlTaches(r.A, r.P).jours[0].services.length === 0);
r.P.aujourdhui = J[1]; r.A.PAmemo = null; verif('… un jour déjà passé, travaillé, reste compté', T.asPlanningAbs(r.A, r.P).jours[0].services.length === 1 && !/à retirer par/.test(T.asQuatre(r.A, r.P)[0])); r.P.aujourdhui = '2026-12-29'; r.A.PAmemo = null;
r.A.base = 'recopie'; r.A.R = { propositions: [] }; verif('la semaine passée : inchangée', T.asPlanningAbs(r.A, r.P).jours[0].services.length === 1); r.A.base = 'proposition';
// Le recalcul en échec ne ferme pas les autres bases.
r.A.hErr = 'le panel ne répond pas'; r.A.chargement = false; const suite = () => /data-eqp-as-suite="1" disabled/.test(T.rendAssistant());
verif('le recalcul en échec : « Continuer » attend', suite()); r.A.base = 'vide'; verif('une autre base : « Continuer » marche', !suite());
// Le jour férié : dit à l'étape 2, fermé d'un clic ; l'horaire se redemande avec ce jour.
r = lundi([Anna, Bob, Carl], trois, { 1: c('c'), 2: c('c', { seul: true }), 3: c('s3') }); r.A.H0.feries = [{ date: J[1], nom: 'Nouvel An' }];
h = T.asProposee(r.A, r.P)[0]; verif('le férié est dit, avec son geste', /Mardi 5 janvier, férié \(Nouvel An\)/.test(h) && /data-eqp-as-ferme="2027-01-05">Le magasin ferme/.test(h));
const demandes = []; st.api = ''; ctx.fetch = u => { demandes.push(String(u)); return new Promise(() => {}); };
r.P.jours[1].objectif = 500; const pied = () => /1[\s\u00a0\u202f]?100/.test(T.asProposee(r.A, r.P)[0]); verif('ouvert : le CA du jour compte', pied());
r.A.fermes.add(J[1]); verif('fermé : son CA sort du budget de la semaine', !pied()); T.asRefaire(r.A); verif('fermé : l’horaire se redemande avec ce jour', r.A.hCharge && demandes.length === 1 && /fermes=2027-01-05/.test(demandes[0]) && !/absents/.test(demandes[0]), demandes);
r.A.etats = { 1: 'a' }; T.asRefaire(r.A); verif('… et sans l’absente aussi', demandes.length === 3 && demandes.slice(1).every(u => /fermes=/.test(u)) && demandes.filter(u => /absents=1/.test(u)).length === 1, demandes);
process.exit(ko ? 1 : 0);
