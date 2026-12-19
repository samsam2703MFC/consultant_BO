/* Cockpit CEO — l'assistant des types de visite (10/12/2026, maquettes consultant/docs/maquettes/types-visite/assistant, validées
 * par Sam ; conception docs/superpowers/specs/2026-12-10-visites-assistant-types-design.md). Les valeurs, sans import : les aides
 * du cockpit arrivent en paramètre `h` (suivi-vals.js importe ce module ; l'inverse ferait une boucle).
 * h = { lire(path) → Promise<{ok, status, error, …}> (une lecture qui garde le message d'un refus), moduleCode, norme, reponseLib,
 *       pl, nomMod(code), majForm(fn), message(txt), typeNom }.
 * D'abord les calculs purs, puis « Une checklist TF Buddy » dans le type ouvert : une checklist de TF Buddy cherchée
 * (GET /visites/checklists-tfb?q=), ouverte (GET /visites/checklists-tfb/{id}/taches?type=), ses tâches cochées entrent d'un coup dans
 * le formulaire à l'écran (`svFormF[code]`). Rien n'est écrit avant « Enregistrer le type ». */

/* --- calculs purs ------------------------------------------------------------------------------------------------------------ */

// Le module proposé pour une checklist : son nom sans le numéro de tête (« 1.2.03 · ») ni « Visite · » (le formulaire d'un type,
// 18/12/2026), son code par moduleCode.
export function moduleDeChecklist(nom, moduleCode){
  const n = String(nom || '').replace(/^[\d.]+\s*·\s*/, '').replace(/^Visite\s*·\s*/, '').trim();
  return { code: moduleCode(n), nom: n };
}

/* Les lignes de plusieurs sources, dans l'ordre des sources puis de leurs lignes. Une tâche déjà vue est sautée : la première
 * source gagne, module compris (la même tâche par deux sources n'est qu'une ligne). Une tâche nouvelle (sans numéro) n'est jamais
 * un doublon. Les autres champs d'une ligne la suivent. */
export function fusionnerSources(sources){
  const vues = {}, out = [];
  let n = 0;
  (sources || []).forEach(s => (s && Array.isArray(s.lignes) ? s.lignes : []).forEach(l => {
    const tache = l.tache == null ? null : l.tache;
    if (tache !== null) { if (vues[tache]) { return; } vues[tache] = true; }
    const k = l.k || (tache !== null ? 't' + tache : 'n' + (n++) + '_' + out.length);
    out.push(Object.assign({}, l, { k, tache, module: l.module, nom: l.nom || '', nouvelle: l.nouvelle || null, de: s.de, garde: true }));
  }));
  return out;
}

/* Les questions écrites (17/12/2026, Sam : « une list box point par point avec mise en forme correcte, avec Claude ; sinon un assistant
 * pour créer les listes de questions »). Le nom au propre : la même règle que le serveur (vqNomPropre, consultant/src/
 * visites_questions_ia.php) — puce ou numéro de tête retirés, espaces resserrés, apostrophe typographique, une espace avant « ? ! : ; »
 * qui terminent un mot, pas de point final, une majuscule en tête, 190 caractères au plus (le nom d'une tâche TF Buddy). */
export function nomPropre(s){
  let t = String(s || '').replace(/[\u00A0\u202F\t]+/g, ' ').replace(/\s+/g, ' ').trim();
  t = t.replace(/^(?:[•·*▪◦►✓☐□]+|[-–—>+]+(?=\s)|\(?\d{1,3}[.)°](?=\s)|\(?[a-zA-Z][.)](?=\s))\s*/, '');
  t = t.replace(/'/g, '’').replace(/\s*([?!:;])(?=\s|$)/g, ' $1').replace(/\s*\.+$/, '').trim();
  return t ? (t.charAt(0).toUpperCase() + t.slice(1)).slice(0, 190) : '';
}
/* La mise en forme sans IA, quand Claude n'est pas branché ou qu'on la choisit : une ligne, une question ; une ligne courte qui finit
 * par « : » (« Hygiène : ») nomme le module des suivantes ; une question fermée (« ? ») se répond oui / non, une température en nombre
 * (°C), une ligne qui parle de photo la demande. Les doublons tombent. */
export function miseEnFormeSimple(texte){
  const out = [], vus = {};
  let module = 'Questions';
  String(texte || '').split('\n').forEach(brut => {
    const l = String(brut).trim();
    if (!l) { return; }
    const titre = l.match(/^(?:#+\s*)?([^:?]{1,40}?)\s*:$/);
    if (titre && titre[1].trim().split(/\s+/).length <= 5) { module = nomPropre(titre[1]) || module; return; }
    const nom = nomPropre(l);
    if (!nom || vus[nom.toLowerCase()]) { return; }
    vus[nom.toLowerCase()] = true;
    const n = norme(nom), temp = /temperature|°\s*c\b/.test(n);
    out.push({ nom, nomNl: '', module, reponse: temp ? 'nombre' : /\?$/.test(nom) ? 'ouinon' : 'etat', photo: /\bphotos?\b/.test(n) ? 'obligatoire' : 'aucune',
      choix: [], unite: temp ? '°C' : '', min: null, max: null });
  });
  return out;
}
const norme = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

/* --- lectures ----------------------------------------------------------------------------------------------------------------- */

/* Une lecture rangée sous `cle` ({path, chargement, d}), ou sous `cle`[`sous`] (une lecture par checklist, à l'assistant) : `d` est
 * la réponse, ou {error} avec le message du serveur (un 424 de TF Buddy se lit tel quel). Une seule lecture par chemin : un refus
 * reste affiché, sans relance à chaque rendu ; `relire` le relit (un geste de l'utilisateur : le même texte retapé). */
function lecture(app, h, cle, path, relire, sous){
  const lu0 = () => { const b = app.state[cle]; return sous == null ? b : b && b[sous]; };
  const poser = v => app.setState({ [cle]: sous == null ? v : Object.assign({}, app.state[cle] || {}, { [sous]: v }) });
  const b = lu0();
  if (b && b.path === path && !(relire && b.d && b.d.error)) { return; }
  poser({ path, chargement: true, d: null });
  h.lire(path).then(r => {
    const cur = lu0();
    if (!cur || cur.path !== path) { return; }
    const d = !r ? { error: 'Le serveur ne répond pas.' } : r.ok === false ? { error: r.error || 'HTTP ' + r.status } : r;
    poser({ path, chargement: false, d });
  });
}
const luDe = (app, cle, path, sous) => { const b0 = app.state[cle], b = sous == null ? b0 : b0 && b0[sous]; return b && b.path === path ? b.d : null; };

/* La recherche des checklists TF Buddy, à part pour servir aussi à l'assistant (plusieurs checklists cochées, Task 3).
 * `checklistsChercher` se branche sur la saisie (lecture 300 ms après la dernière touche, 2 caractères au moins) ;
 * `checklistsTrouvees` rend {etat, ko, checklists: [{checklist, nom, taches, quand}]} pour le texte tapé. */
// Un seul emplacement pour la liste lue : ses deux lecteurs (« Une checklist TF Buddy » du type ouvert, l'étape 2 de l'assistant) ne
// doivent jamais se rendre ensemble — deux textes différents s'y relaieraient sans fin (d'où `!As` devant formulaireVals, suivi-vals.js).
const CL_CLE = 'svTfbCls';
const cheminListe = q => '/visites/checklists-tfb?q=' + encodeURIComponent(q);
export function checklistsChercher(app, h, v){
  clearTimeout(app._svRechCl); app._svRechCl = null;
  const q = String(v || '').trim();
  if (q.length >= 2) { app._svRechCl = setTimeout(() => { app._svRechCl = null; lecture(app, h, CL_CLE, cheminListe(q), true); }, 300); }
}
export function checklistsTrouvees(app, h, v){
  const q = String(v || '').trim();
  if (q.length < 2) { return { etat: '', ko: false, checklists: [] }; }
  if (!app._svRechCl) { lecture(app, h, CL_CLE, cheminListe(q)); }
  const d = luDe(app, CL_CLE, cheminListe(q));
  if (!d) { return { etat: 'Recherche dans les checklists TF Buddy…', ko: false, checklists: [] }; }
  if (d.error) { return { etat: d.error, ko: true, checklists: [] }; }
  const l = Array.isArray(d.checklists) ? d.checklists : [];
  return { etat: l.length ? '' : 'Aucune checklist TF Buddy ne contient « ' + q + ' ».', ko: false, checklists: l };
}
// L'heure telle que TF Buddy la rend, sans ses secondes.
export const quandLib = q => String(q || '').trim().replace(/^(\d{1,2}:\d{2}):\d{2}$/, '$1');

/* --- « + Checklist TF Buddy » dans le type ouvert et à l'étape 3 de l'assistant -------------------------------------------------
 * État : svTyCl = {code, q, ouverte: id|null, coches: {tache: bool}, module: code|null} — UN module pour toute la checklist (17/12/2026,
 * maquette checklists-visuel ; par défaut celui qui porte son nom, nouveau s'il le faut). F : le formulaire à l'écran (svFormF[code], ou
 * les lignes de l'assistant), ordonné. Une tâche en pause, introuvable chez TF Buddy ou déjà là est grisée, non cochable. h.ajouterLignes
 * (l'assistant) reçoit les tâches prises et le module ; sinon elles entrent dans le formulaire (h.majForm). Ajouter ferme le panneau.
 * Une tâche de visite (celles d'une checklist « Visite · … », 18/12/2026, Sam : « je load une checklist et les tâches qui vont avec »)
 * garde son module (`t.module`, `t.moduleNom` du serveur) : la changer la déplacerait dans TF Buddy, sous les autres types aussi. Le
 * module choisi ne vaut que pour les autres ; quand toutes ont le leur, le choix n'est pas montré. */
export function checklistVals(app, code, F, h){
  const T = app.state.svTyCl && app.state.svTyCl.code === code ? app.state.svTyCl : { code, q: '', ouverte: null, coches: {}, module: null };
  const maj = patch => app.setState({ svTyCl: Object.assign({}, app.state.svTyCl && app.state.svTyCl.code === code ? app.state.svTyCl : T, patch) });
  const R = checklistsTrouvees(app, h, T.q);
  const out = {
    q: T.q,
    setQ: e => { const v = e.target.value; maj({ q: v }); checklistsChercher(app, h, v); },
    etat: R.etat, ko: R.ko,
    resultats: R.checklists.map(c => ({ nom: c.nom, taches: h.pl(c.taches || 0, 'tâche'), quand: quandLib(c.quand), on: T.ouverte === c.checklist,
      // Rouvrir relit les tâches (un refus de TF Buddy ne reste pas collé à la checklist).
      ouvrir: () => { app.setState({ svTfbClT: null }); maj({ ouverte: T.ouverte === c.checklist ? null : c.checklist, coches: {}, module: null }); } })),
    ouverte: null
  };
  if (T.ouverte == null) { return out; }
  const chemin = '/visites/checklists-tfb/' + encodeURIComponent(T.ouverte) + '/taches?type=' + encodeURIComponent(code);
  lecture(app, h, 'svTfbClT', chemin);
  const d = luDe(app, 'svTfbClT', chemin);
  const fermer = () => maj({ ouverte: null, coches: {}, module: null });
  if (!d || d.error || !Array.isArray(d.taches)) {
    out.ouverte = { nom: d && d.nom ? d.nom : '', etat: !d ? 'Lecture des tâches de la checklist…' : d.error || 'Réponse illisible.', ko: !!d, lignes: [], ajouter: null, aide: '', fermer };
    return out;
  }
  const M = moduleDeChecklist(d.nom, h.moduleCode);
  const dernier = F.modules[F.modules.length - 1] || 'visuel';
  const nouveau = !!M.code && !F.modules.includes(M.code);
  const module = T.module && (F.modules.includes(T.module) || (nouveau && T.module === M.code)) ? T.module : (M.code || dernier);
  const dans = {}; F.lignes.forEach(l => { if (l.tache) { dans[l.tache] = l.module; } });
  const sienDe = t => t.module ? String(t.module) : null;
  // Une checklist qui liste deux fois la même tâche : une seule ligne.
  const vues = {};
  const lignes = d.taches.filter(t => { if (vues[t.tache]) { return false; } vues[t.tache] = true; return true; }).map(t => {
    const off = t.introuvable ? 'introuvable' : !t.actif ? 'pause' : dans[t.tache] ? 'dans' : '';
    const photo = t.photo || 'aucune';
    return { tache: t.tache, nom: t.nom || 'Tâche n° ' + t.tache, t, off: !!off,
      ou: off === 'introuvable' ? 'introuvable chez TF Buddy' : off === 'pause' ? 'en pause dans TF Buddy' : t.magasin ? 'aussi au magasin'
        : sienDe(t) ? 'visite seulement · ' + (t.moduleNom || h.nomMod(t.module)) : 'visite seulement',
      photo: photo === 'aucune' ? '—' : 'photo ' + photo, photoMu: photo === 'aucune', reponse: h.reponseLib({ type: t.reponse || 'etat' }),
      dans: off === 'dans' ? 'déjà dans « ' + h.nomMod(dans[t.tache]) + ' »' : '',
      coche: !off && T.coches[t.tache] !== false, module: sienDe(t) || module,
      basculer: () => { const c0 = (app.state.svTyCl || T).coches || {}; maj({ coches: Object.assign({}, c0, { [t.tache]: c0[t.tache] === false }) }); } };
  });
  const prises = lignes.filter(l => l.coche);
  // Les modules propres des tâches de visite prises : {code: nom}.
  const siens = {}; prises.forEach(l => { if (sienDe(l.t)) { siens[l.module] = l.t.moduleNom || h.nomMod(l.module); } });
  const sansSien = lignes.filter(l => !l.off && !sienDe(l.t));
  const ajouter = () => {
    // Ce que l'écran montre d'une tâche que la liste des contrôles ne connaît pas encore (une tâche du magasin jamais en visite) :
    // le même `vu` que l'assistant (score compté, ×1), pour que le type, l'assistant et le type enregistré disent la même chose.
    const venues = prises.map(l => ({ tache: l.tache, module: l.module, nom: l.t.nom || '', vu: vuDe(l.t) }));
    if (h.ajouterLignes) { h.ajouterLignes(venues, module, nouveau && module === M.code ? M.nom : null, numeroDe(d.nom), siens); }
    else {
      h.majForm(f => {
        const dejaMods = f.modules.slice(), noms = Object.assign({}, f.noms);
        const lignes2 = fusionnerSources([{ de: 'type', lignes: f.lignes }, { de: String(d.checklist), lignes: venues }])
          .map(l => { const o = Object.assign({}, l); delete o.de; delete o.garde; return o; });
        // Un module nouveau prend son nom dans `noms`, comme « + Module » : il part avec le formulaire (moduleNom).
        lignes2.forEach(l => { if (!dejaMods.includes(l.module)) { dejaMods.push(l.module);
          if (siens[l.module]) { noms[l.module] = siens[l.module]; } else if (l.module === M.code) { noms[l.module] = M.nom; } } });
        return Object.assign({}, f, { modules: dejaMods, noms, lignes: lignes2 });
      });
    }
    app.setState({ svTyCl: null });
    h.message(h.pl(prises.length, 'tâche') + ' ajoutée' + (prises.length > 1 ? 's' : '') + ' : rien n’est écrit dans TF Buddy avant ' + (h.ajouterLignes ? 'la dernière étape.' : '« Enregistrer le type ».'));
  };
  const magasin = lignes.some(l => !l.off && l.t.magasin);
  // Le module d'une tâche du magasin ne vaut que dans le cockpit : TF Buddy ne la déplace jamais (une tâche de visite, si).
  out.ouverte = { nom: d.nom, etat: '', ko: false, lignes, fermer,
    dans: !sansSien.length && lignes.some(l => !l.off) ? null : { opts: F.modules.map(m => ({ v: m, nom: h.nomMod(m), on: m === module })).concat(nouveau ? [{ v: M.code, nom: M.nom + ' · nouveau module', on: module === M.code }] : []),
      set: e => maj({ module: e.target.value }) },
    ajouter: { n: prises.length, fn: prises.length ? ajouter : null },
    aide: !sansSien.length && lignes.some(l => !l.off) ? 'Chaque tâche garde son module : TF Buddy ne les déplace pas.'
      : magasin ? 'La visite contrôle les tâches du magasin telles quelles ; leur module ne vaut que dans le cockpit.'
      : 'Elles entrent dans « Visite · ' + h.typeNom + ' » à l’enregistrement.' };
  return out;
}

/* --- L'assistant d'un type (apres-assistant-1..4.png) ------------------------------------------------------------------------------
 * Il prend la place du type ouvert. État `svAssistant` = {etape: 0..3, code, existant, type: {code, nom, mode, duree, annoncee,
 * rapportAuto, profil, actif}, sources: {rien, type: code|null (case « D'un type » décochée : null), checklists: [id…]|null (case
 * décochée : null)}, lignes: [{k, tache, module, nom, nouvelle, de, garde, manuel?, vu?}], modules, noms: {code: nom}, crees: [code]
 * (« + Module »), reglages: {tache: réglage touché à l'étape 3}, cl: {id: {nom, taches, quand}} (les checklists cochées), q, ouvert: k|null,
 * err, busy, stocke (le cadre l'a enregistré), fait (l'empreinte du formulaire écrit), envoyes: {tache: réglage envoyé}, base (un type
 * existant : ses lignes telles qu'à l'écran à l'ouverture, la source « D'un type » quand c'est lui), nomTfb (le nom du type que porte sa
 * checklist TF Buddy : à l'ouverture, puis le dernier écrit)}. Les tâches d'une checklist cochée se lisent sous `svAsClT`[id]. Rien
 * n'est envoyé avant « Écrire dans TF Buddy » (étape 4, assistantEcrire).
 * h (en plus des aides ci-dessus) = { num, scoreLib, reglageDe, editeurVals, formOrdonne, formDeplacer, formDeposer, MODE_LIB, ctrlPar,
 *   nomsModules, profils, recherche(code, F, {nomMod, ajouter(t, module), creer(q, module)}) }. */
const AS_ETAPES = ['Le type', 'Partir de', 'Les contrôles', 'Vérifier et écrire'];
const typeDe = t => ({ code: t.code, nom: t.nom || '', mode: t.mode || 'sur_place', duree: t.duree || 90, annoncee: t.annoncee !== false,
  rapportAuto: !!t.rapportAuto, formulaireHelpdesk: t.formulaireHelpdesk !== false, profil: t.profil || '', actif: t.actif !== false });
// « Vient de » d'une checklist : son numéro (« 1.2.03 »), sinon son nom.
const numeroDe = nom => { const m = String(nom || '').match(/^([\d.]+)\s*·/); return m ? m[1] : String(nom || ''); };
const lignesDuType = t => (t && Array.isArray(t.formulaire) ? t.formulaire : []).map(l => ({ k: 't' + l.tache, tache: l.tache, module: l.module, nom: l.nom || '' }));
// Ce que la checklist dit d'une tâche, pour l'écran tant que la liste des contrôles ne la connaît pas (le score compte par défaut, comme au serveur).
const vuDe = t => ({ nom: t.nom || '', nomNl: t.nomNl || '', photo: t.photo || (t.photoRequise ? 'obligatoire' : 'aucune'), reponse: t.reponse || 'etat',
  magasin: !!t.magasin, photoRequise: !!t.photoRequise, introuvable: false, score: true, poids: 1 });
const cheminTaches = (id, code) => '/visites/checklists-tfb/' + encodeURIComponent(id) + '/taches?type=' + encodeURIComponent(code);

/* Les lignes déjà là et celles des sources : une ligne déjà là garde sa place, son module, sa coche (et une ligne ajoutée à la main
 * reste) ; celles qui ne viennent plus d'aucune source partent ; les nouvelles suivent, dans l'ordre des sources. */
export function assistantFusion(anciennes, fraiches){
  const par = {}; (fraiches || []).forEach(l => { par[l.k] = l; });
  const gardees = (anciennes || []).filter(l => l.manuel || par[l.k]).map(l => l.manuel ? l : Object.assign({}, l, { de: par[l.k].de, vu: par[l.k].vu || l.vu }));
  const deja = {}; gardees.forEach(l => { deja[l.k] = true; });
  return gardees.concat((fraiches || []).filter(l => !deja[l.k]));
}

/* `null` : un type nouveau (le code de h.nouveauCode(), celui de « Dupliquer »), étape 1 ; un code : ce type, étape 2, ses contrôles
 * dedans (son formulaire, rien s'il n'en a pas : les points du lot 1 ne sont pas des tâches). Le type tel qu'il est à l'écran : ses
 * réglages non enregistrés (h.edite, son entrée de `svTypesF`) et son formulaire non enregistré (h.form, `svFormF`[code] ordonné, ses
 * modules nommés et le `vu` de chaque ligne) entrent dans l'assistant, et partent avec son écriture. h = {nouveauCode, edite, form}. */
export function assistantOuvrir(app, d, code, h){
  const types = d && Array.isArray(d.types) ? d.types : [];
  const t = code ? types.find(x => x.code === code) : null;
  if (code && (!t || t.dynamique)) { return; }
  const c = t ? t.code : h.nouveauCode();
  const F0 = t ? (h.form || { modules: [], noms: {}, lignes: lignesDuType(t) }) : { modules: [], noms: {}, lignes: [] };
  const base = F0.lignes.map(l => Object.assign({ k: l.k || 't' + l.tache, tache: l.tache == null ? null : l.tache, module: l.module, nom: l.nom || '', nouvelle: l.nouvelle || null },
    l.vu ? { vu: l.vu } : {}));
  const lignes = t ? fusionnerSources([{ de: t.nom, lignes: base }]) : [];
  const modules = (F0.modules || []).slice(); lignes.forEach(l => { if (!modules.includes(l.module)) { modules.push(l.module); } });
  // Un module créé dans le type (« + Module ») et encore vide reste, comme ceux créés dans l'assistant.
  const crees = modules.filter(m => !lignes.some(l => l.module === m));
  const ed = t && h.edite ? Object.assign({}, h.edite, { code: c }) : t;
  app.setState({ svAssistant: { etape: t ? 1 : 0, code: c, existant: !!t, type: typeDe(ed || { code: c, nom: '', duree: 90 }),
    sources: { rien: !t, type: t ? t.code : null, checklists: null, questions: null }, lignes, modules, noms: Object.assign({}, F0.noms || {}), crees, reglages: {}, cl: {}, q: '', ouvert: null,
    err: null, busy: false, base: t ? base : null, nomTfb: t ? t.nom : null }, svTyMod: null });
}
// Les lignes d'un type comme source : le type de l'assistant tel qu'à l'écran à l'ouverture, un autre type tel qu'enregistré.
const lignesSource = (A, t) => t.code === A.code && A.base ? A.base : lignesDuType(t);

/* Les lignes que donnent les sources choisies : {lignes (fusionnerSources), refus (une checklist encore en lecture ou refusée),
 * etats: {id: {txt, ko}}, noms: {module: nom} des modules des checklists}. */
function sourcesLignes(app, h, A, d){
  const S = A.sources, listes = [], etats = {}, noms = {};
  let refus = '';
  if (S.type) { const t = (d.types || []).find(x => x.code === S.type); if (t) { listes.push({ de: t.nom, lignes: lignesSource(A, t) }); } }
  (S.checklists || []).forEach(id => {
    const c = A.cl[id] || { nom: 'Checklist n° ' + id }, chemin = cheminTaches(id, A.code);
    lecture(app, h, 'svAsClT', chemin, false, id);
    const r = luDe(app, 'svAsClT', chemin, id);
    if (!r) { etats[id] = { txt: 'Lecture des tâches de « ' + c.nom + ' »…', ko: false }; refus = refus || etats[id].txt; return; }
    if (r.error || !Array.isArray(r.taches)) { etats[id] = { txt: c.nom + ' : ' + (r.error || 'réponse illisible.'), ko: true }; refus = refus || etats[id].txt; return; }
    const M = moduleDeChecklist(r.nom || c.nom, h.moduleCode), mod = M.code || 'checklist';
    // Une tâche en pause ou introuvable chez TF Buddy n'est pas proposée.
    // Une tâche de visite garde son module (18/12/2026) : le changer la déplacerait dans TF Buddy.
    const prises = r.taches.filter(t => t.actif && !t.introuvable);
    prises.forEach(t => { if (t.module && !noms[t.module]) { noms[t.module] = t.moduleNom || t.module; } });
    if (prises.some(t => !t.module) && !noms[mod]) { noms[mod] = M.nom || c.nom; }
    listes.push({ de: numeroDe(r.nom || c.nom), lignes: prises
      .map(t => ({ k: 't' + t.tache, tache: t.tache, module: t.module || mod, nom: t.nom || '', vu: vuDe(t) })) });
  });
  // Les questions écrites, gardées : des tâches de visite à créer (créées à la dernière étape, comme « + Tâche » › créer). Leur clé
  // change quand la question est retouchée ici (`v`) : une ligne déjà réglée à l'étape 3 n'est pas écrasée par l'ancienne version.
  const Q = S.questions;
  if (Q) {
    if (Q.busy) { refus = refus || 'Claude travaille encore sur les questions écrites…'; }
    else if (String(Q.texte || '').trim() && !Q.lignes.length) { refus = refus || 'Les questions écrites ne sont pas encore mises en forme : « Mettre en forme avec Claude » ou « Mise en forme simple ».'; }
    listes.push({ de: 'questions écrites', lignes: Q.lignes.filter(q => q.garde !== false).map(q => {
      const mod = moduleDeNom(q.module, A, h);
      if (!noms[mod]) { noms[mod] = q.module; }
      return { k: 'q' + q.id + '_' + (q.v || 0), tache: null, module: mod, nom: q.nom, nouvelle: nouvelleDe(q) };
    }) });
  }
  return { lignes: fusionnerSources(listes), refus, etats, noms };
}
// Le code du module d'une question : celui d'un module qui porte déjà ce nom (du type, du cockpit), sinon tiré du nom.
function moduleDeNom(nom, A, h){
  const n = norme(nom), connus = Object.assign({}, h.nomsModules || {}, A.noms || {});
  const deja = Object.keys(connus).find(c => norme(connus[c]) === n);
  return deja || h.moduleCode(nom) || 'questions';
}
// Une question écrite en tâche de visite à créer : les champs de l'éditeur des contrôles (reglageDe), le score compté sauf texte et sans réponse.
const nouvelleDe = q => ({ nom: q.nom, nomNl: q.nomNl || '', photo: q.photo || 'aucune', reponse: q.reponse || 'etat',
  choix: (q.choix || []).map(c => Object.assign({}, c)), min: q.min == null ? '' : String(q.min), max: q.max == null ? '' : String(q.max), unite: q.unite || '',
  score: q.reponse !== 'texte' && q.reponse !== 'aucune', poids: 1 });

/* La source « De questions écrites » de l'étape 2 : la zone de texte (une question par ligne), « Mettre en forme avec Claude »,
 * « Mise en forme simple » (sans IA), « Proposer des questions » (Claude, d'après le sujet), puis la liste mise en forme, ligne par
 * ligne : garder, la question, sa réponse, sa photo, son module. État : sources.questions = {texte, sujet, lignes: [{id, v, nom, nomNl,
 * module, reponse, photo, choix, unite, min, max, garde}], par: 'claude'|'simple'|'', busy: ''|'forme'|'proposer', etat: {txt, ko}|null,
 * jeton}. Rien n'est écrit : POST /visites/questions-ia ne fait que proposer. */
const Q_REPONSES = [['etat', 'OK / écart / N/A'], ['ouinon', 'Oui / non'], ['note', 'Note 1 à 5'], ['pct', '% conforme'], ['nombre', 'Nombre'],
  ['choix', 'Choix unique'], ['multi', 'Choix multiples'], ['texte', 'Texte libre'], ['aucune', 'Sans réponse']];
const majuscule = t => t ? String(t).charAt(0).toUpperCase() + String(t).slice(1) : '';
const Q_PHOTOS = [['aucune', 'Sans photo'], ['facultative', 'Photo facultative'], ['obligatoire', 'Photo obligatoire']];
export const questionsVide = () => ({ texte: '', sujet: '', lignes: [], par: '', busy: '', etat: null, jeton: 0 });
let qId = 0;
const avecIds = l => l.map(q => Object.assign({ garde: true }, q, { id: ++qId + '' + Date.now().toString(36), v: 0 }));
// Après un geste qui remplit la liste : la liste à l'écran, le focus dessus (sous l'en-tête collant).
const focusListe = () => setTimeout(() => { const e = document.getElementById('sva-q-res'); if (e) { e.scrollIntoView({ block: 'center', behavior: 'smooth' }); e.focus({ preventScroll: true }); } }, 60);

function questionsVals(app, h, A, T, majA){
  const Q = A.sources.questions;
  const majQ = fn => majA(a => a.sources.questions ? Object.assign({}, a, { sources: Object.assign({}, a.sources, { questions: Object.assign({}, a.sources.questions, fn(a.sources.questions)) }) }) : a);
  const majL = (id, patch) => majQ(q => ({ lignes: q.lignes.map(x => x.id === id ? Object.assign({}, x, patch, 'garde' in patch ? {} : { v: (x.v || 0) + 1 }) : x) }));
  const simple = () => {
    const l = miseEnFormeSimple(Q.texte);
    if (!l.length) { majQ(() => ({ etat: { txt: 'Écrivez au moins une question, une par ligne.', ko: true } })); return; }
    majQ(() => ({ lignes: avecIds(l), par: 'simple', etat: null })); focusListe();
  };
  const modulesType = () => A.modules.map(m => A.noms[m] || (h.nomsModules || {})[m] || m);
  // Un appel à Claude. Sa réponse ne s'applique que si la source est toujours là et qu'aucun autre appel n'est parti depuis (`jeton`).
  const claude = mode => {
    const cur = (app.state.svAssistant || {}).sources || {}, q0 = cur.questions;
    if (!q0 || q0.busy) { return; }
    const texte = mode === 'proposer' ? q0.lignes.filter(x => x.garde !== false).map(x => x.nom).concat(q0.lignes.length ? [] : [q0.texte]).join('\n').trim() : q0.texte.trim();
    if (mode === 'forme' && !texte) { majQ(() => ({ etat: { txt: 'Écrivez au moins une question, une par ligne.', ko: true } })); return; }
    const jeton = (q0.jeton || 0) + 1;
    majQ(() => ({ busy: mode, jeton, etat: { txt: mode === 'forme' ? 'Claude met les questions en forme…' : 'Claude propose des questions…', ko: false } }));
    const corps = { mode, texte, sujet: q0.sujet.trim(), typeNom: T.nom.trim(), modules: modulesType() };
    const fin = r => {
      const a = app.state.svAssistant, q = a && a.sources.questions;
      if (!q || q.jeton !== jeton) { return; }
      if (r && r.ok !== false && Array.isArray(r.questions)) {
        const neuves = avecIds(r.questions);
        if (mode === 'forme') { majQ(() => ({ busy: '', lignes: neuves, par: 'claude', etat: r.remarque ? { txt: r.remarque, ko: false } : null })); }
        else {
          // Proposées : ajoutées à la liste (sans doublon) et au texte, pour qu'une nouvelle mise en forme les garde.
          const vus = {}; q.lignes.forEach(x => { vus[x.nom.toLowerCase()] = true; });
          const plus = neuves.filter(x => !vus[x.nom.toLowerCase()]);
          majQ(q2 => ({ busy: '', lignes: q2.lignes.concat(plus), par: q2.par || 'claude', texte: [q2.texte.trim()].concat(plus.map(x => '- ' + x.nom)).filter(Boolean).join('\n'),
            etat: { txt: h.pl(plus.length, 'question') + ' proposée' + (plus.length > 1 ? 's' : '') + ' par Claude, ajoutée' + (plus.length > 1 ? 's' : '') + ' à la liste : décochez celles à laisser.', ko: false } }));
        }
        focusListe();
        return;
      }
      // Sans clé Anthropic au serveur : la mise en forme se fait quand même, sans IA ; proposer ne se peut pas.
      if (r && r.sansCle && mode === 'forme') {
        majQ(q2 => ({ busy: '', lignes: avecIds(miseEnFormeSimple(q2.texte)), par: 'simple',
          etat: { txt: 'Claude n’est pas branché (aucune clé Anthropic au serveur) : mise en forme simple, sans IA. Vérifiez réponses et modules.', ko: false } }));
        focusListe();
        return;
      }
      majQ(() => ({ busy: '', etat: { txt: ((r && r.error) || 'Claude ne répond pas.') + (mode === 'forme' ? ' « Mise en forme simple » met en forme sans IA.' : ''), ko: true } }));
    };
    (h.envoyer ? h.envoyer('/visites/questions-ia', corps) : Promise.resolve({ ok: false, error: 'Envoi impossible.' })).then(fin, () => fin(null));
  };
  const gardees = Q.lignes.filter(x => x.garde !== false).length;
  return {
    texte: Q.texte, sujet: Q.sujet, busy: Q.busy,
    setTexte: e => { const v = e.target.value; majQ(() => ({ texte: v })); },
    setSujet: e => { const v = e.target.value; majQ(() => ({ sujet: v })); },
    sujetAide: T.nom.trim() ? 'Sans sujet : « ' + T.nom.trim() + ' »' : 'ex. chambre froide, ouverture du matin, vitrine',
    forme: () => claude('forme'), simple, proposer: () => claude('proposer'),
    etat: Q.etat,
    titre: Q.lignes.length ? h.pl(gardees, 'question') + ' gardée' + (gardees > 1 ? 's' : '') + ' sur ' + Q.lignes.length + ' · '
      + (Q.par === 'claude' ? 'mises en forme par Claude' : 'mise en forme simple, sans IA') + ' · rien n’est écrit avant la dernière étape' : '',
    lignes: Q.lignes.map(x => ({ id: x.id, nom: x.nom, nomNl: x.nomNl || '', module: x.module, garde: x.garde !== false,
      reponses: Q_REPONSES.map(([v, nom]) => ({ v, nom: v === x.reponse && (v === 'nombre' || v === 'choix' || v === 'multi') ? majuscule(h.reponseLib({ type: v, unite: x.unite, min: x.min, max: x.max, choix: x.choix })) || nom : nom, on: v === x.reponse })),
      photos: Q_PHOTOS.map(([v, nom]) => ({ v, nom, on: v === (x.photo || 'aucune') })),
      basculer: () => majL(x.id, { garde: x.garde === false }),
      setNom: e => { const v = nomPropre(e.target.value); if (!v) { e.target.value = x.nom; return; } majL(x.id, { nom: v }); },
      setModule: e => { const v = nomPropre(e.target.value) || 'Questions'; majL(x.id, { module: v }); },
      setReponse: e => majL(x.id, { reponse: e.target.value }),
      setPhoto: e => majL(x.id, { photo: e.target.value }) }))
  };
}

export function assistantVals(app, d, h){
  const A0 = app.state.svAssistant;
  if (!A0) { return null; }
  const A = h.formOrdonne(A0), S = A.sources, T = A.type;
  const majA = fn => { const cur = app.state.svAssistant; if (!cur) { return; } app.setState({ svAssistant: Object.assign({}, fn(cur), { err: null }) }); };
  const majT = patch => majA(a => Object.assign({}, a, { type: Object.assign({}, a.type, patch) }));
  const majS = patch => majA(a => Object.assign({}, a, { sources: Object.assign({}, a.sources, patch) }));
  const majLignes = fn => majA(a => h.formOrdonne(fn(h.formOrdonne(a))));
  const refuser = txt => { const cur = app.state.svAssistant; if (cur) { app.setState({ svAssistant: Object.assign({}, cur, { err: { txt, ops: [] } }) }); } };
  const nomMod = m => A.noms[m] || h.nomsModules[m] || m;
  const types = (d.types || []).filter(t => !t.dynamique);
  const gardees = A.lignes.filter(l => l.garde !== false);
  const modsGardes = A.modules.filter(m => gardees.some(l => l.module === m));
  const resumeSources = [S.rien ? 'de rien' : '', S.type ? ((d.types || []).find(t => t.code === S.type) || { nom: S.type }).nom : '',
    S.checklists && S.checklists.length ? h.pl(S.checklists.length, 'checklist') + ' TF Buddy' : '',
    S.questions && S.questions.lignes.length ? h.pl(S.questions.lignes.filter(q => q.garde !== false).length, 'question') + ' écrite' + (S.questions.lignes.filter(q => q.garde !== false).length > 1 ? 's' : '') : ''].filter(Boolean).join(', ') || 'de rien';
  const sous = [T.nom + ' · ' + (h.MODE_LIB[T.mode] || T.mode) + ' · ' + T.duree + ' min', resumeSources, h.pl(gardees.length, 'contrôle') + ' · ' + h.pl(modsGardes.length, 'module'), ''];
  const etapes = AS_ETAPES.map((nom, i) => ({ n: i + 1, nom, phase: 'as', etat: i < A.etape ? 'fait' : i === A.etape ? 'cur' : '', sous: i < A.etape ? sous[i] : '' }));
  const precedent = A.etape > 0 ? () => majA(a => Object.assign({}, a, { etape: a.etape - 1, ouvert: null })) : null;
  const annuler = () => app.setState({ svAssistant: null, svTyMod: null });
  const out = { code: A.code, existant: A.existant, titre: A.existant ? T.nom : 'Nouveau type', etapes, etape: A.etape, corps: null, suivant: null,
    precedent, annuler, erreur: A.err };

  if (A.etape === 0) {
    // Les réglages du type, mêmes champs et mêmes règles que l'éditeur : une visio est annoncée, la durée va de 15 à 480 min.
    const pris = (d.types || []).concat((app.state.svTypesF || {}).types || []).filter(t => t.code !== A.code).map(t => h.norme(t.nom));
    const refus = !T.nom.trim() ? 'Le type a besoin d’un nom' : pris.includes(h.norme(T.nom)) ? 'Un type porte déjà ce nom' : '';
    out.corps = { nom: T.nom, mode: T.mode, duree: T.duree, annoncee: T.annoncee, rapportAuto: T.rapportAuto,
      setNom: e => majT({ nom: e.target.value }),
      setMode: m => () => majT(m === 'visio' ? { mode: m, annoncee: true } : { mode: m }),
      dureeAide: '15 à 480 min',
      setDuree: e => { const n = e.target.value === '' ? NaN : Number(e.target.value); if (!Number.isInteger(n) || n < 15 || n > 480) { e.target.value = T.duree; return; } majT({ duree: n }); },
      annoncer: () => majT({ annoncee: true }), inopiner: () => majT({ annoncee: false }), inopineeOff: T.mode === 'visio' ? 'Une visio est toujours annoncée' : '',
      auto: () => majT({ rapportAuto: true }), manuel: () => majT({ rapportAuto: false }),
      formulaireHelpdesk: T.formulaireHelpdesk !== false, helpdeskOff: T.mode === 'sur_place' ? 'Visio seulement' : '',
      helpdeskOui: () => majT({ formulaireHelpdesk: true }), helpdeskNon: () => majT({ formulaireHelpdesk: false }),
      profils: [{ v: '', nom: 'Tous les profils', on: !T.profil }].concat((h.profils || []).map(p => ({ v: p.code, nom: p.nom, on: T.profil === p.code }))),
      setProfil: e => majT({ profil: e.target.value }) };
    out.suivant = { refus, fn: () => refus ? refuser(refus) : majA(a => Object.assign({}, a, { etape: 1, type: Object.assign({}, a.type, { nom: a.type.nom.trim() }) })) };
    return out;
  }

  if (A.etape === 1) {
    // Partir de rien, d'un type, de checklists TF Buddy (plusieurs) ; le pied compte ce qui sera proposé, sans doublon.
    const F = sourcesLignes(app, h, A, d);
    const n = assistantFusion(A.lignes, F.lignes).length;
    const defautType = A.existant ? A.code : (types.find(t => Array.isArray(t.formulaire) && t.formulaire.length) || types[0] || {}).code || null;
    const cls = S.checklists || [];
    const R = S.checklists ? checklistsTrouvees(app, h, A.q) : { etat: '', ko: false, checklists: [] };
    const basculerCl = c => () => {
      const cur = app.state.svAssistant; if (!cur) { return; }
      const ids = cur.sources.checklists || [], on = ids.includes(c.checklist);
      // Recochée après un refus de TF Buddy, elle est relue.
      const lu0 = app.state.svAsClT || {};
      if (!on && lu0[c.checklist] && lu0[c.checklist].d && lu0[c.checklist].d.error) { const r2 = Object.assign({}, lu0); delete r2[c.checklist]; app.setState({ svAsClT: r2 }); }
      majA(a => Object.assign({}, a, { cl: Object.assign({}, a.cl, { [c.checklist]: { nom: c.nom, taches: c.taches, quand: c.quand } }),
        sources: Object.assign({}, a.sources, { rien: false, checklists: on ? ids.filter(x => x !== c.checklist) : ids.concat([c.checklist]) }) }));
    };
    const ligneCl = (c, coche) => ({ nom: c.nom, taches: h.pl(c.taches || 0, 'tâche'), quand: quandLib(c.quand), coche, basculer: basculerCl(c) });
    out.corps = {
      rien: { on: !!S.rien, basculer: () => majS(S.rien ? { rien: false } : { rien: true, type: null, checklists: null, questions: null }) },
      type: { on: S.type != null, basculer: () => majS(S.type != null ? { type: null } : { type: defautType, rien: false }),
        options: types.map(t => { const nb = lignesSource(A, t).length; return { v: t.code, on: t.code === S.type,
          nom: t.nom + ' · ' + (nb ? h.pl(nb, 'contrôle') : 'pas encore dans TF Buddy') }; }),
        setType: e => majS({ type: e.target.value }) },
      checklists: { on: S.checklists != null, basculer: () => majS(S.checklists != null ? { checklists: null } : { checklists: [], rien: false }),
        q: A.q, setQ: e => { const v = e.target.value; majA(a => Object.assign({}, a, { q: v })); checklistsChercher(app, h, v); },
        etat: R.etat, ko: R.ko,
        // Les checklists cochées d'abord (elles restent quand la recherche change), puis celles trouvées.
        lignes: cls.map(id => ligneCl(Object.assign({ checklist: id }, A.cl[id] || { nom: 'Checklist n° ' + id }), true))
          .concat(R.checklists.filter(c => !cls.includes(c.checklist)).map(c => ligneCl(c, false))),
        etats: cls.filter(id => F.etats[id]).map(id => F.etats[id]) },
      // De questions écrites (17/12/2026) : décochée, son texte et sa liste restent dans `qMemo`, repris si on la recoche. Cochée, le
      // focus va à la zone de texte.
      questions: Object.assign({ on: !!S.questions, basculer: () => {
        if (S.questions) { majA(a => Object.assign({}, a, { qMemo: a.sources.questions, sources: Object.assign({}, a.sources, { questions: null }) })); return; }
        majA(a => Object.assign({}, a, { sources: Object.assign({}, a.sources, { rien: false, questions: Object.assign({}, a.qMemo || questionsVide(), { busy: '', etat: null }) }) }));
        setTimeout(() => { const e = document.getElementById('sva-q-tx'); if (e) { e.scrollIntoView({ block: 'center', behavior: 'smooth' }); e.focus({ preventScroll: true }); } }, 60);
      } }, S.questions ? questionsVals(app, h, A, T, majA) : {}),
      pied: h.pl(n, 'contrôle') + ' proposé' + (n > 1 ? 's' : '') + ' à l’étape suivante.' };
    out.suivant = { refus: F.refus, fn: () => {
      if (F.refus) { refuser(F.refus); return; }
      majA(a => {
        const lignes = assistantFusion(a.lignes, F.lignes);
        const mods = a.modules.filter(m => a.crees.includes(m) || lignes.some(l => l.module === m));
        lignes.forEach(l => { if (!mods.includes(l.module)) { mods.push(l.module); } });
        const noms = Object.assign({}, a.noms);
        Object.keys(F.noms).forEach(m => { if (!noms[m] && !h.nomsModules[m]) { noms[m] = F.noms[m]; } });
        return Object.assign({}, a, { etape: 2, lignes, modules: mods, noms, ouvert: null });
      }); } };
    return out;
  }

  if (A.etape === 2) {
    // Les contrôles : par module, à garder ou non, dans l'ordre ; une ligne s'ouvre pour ses réglages (rien n'est envoyé).
    const fermer = () => majA(a => Object.assign({}, a, { ouvert: null }));
    const retirer = k => () => majLignes(a => Object.assign({}, a, { ouvert: null, lignes: a.lignes.filter(x => x.k !== k) }));
    const majNouvelle = k => patch => majLignes(a => Object.assign({}, a, { lignes: a.lignes.map(x => x.k === k && x.nouvelle
      ? Object.assign({}, x, { nouvelle: Object.assign({}, x.nouvelle, typeof patch === 'function' ? patch(x.nouvelle) : patch) }) : x) }));
    const deposer = (cible, module) => e => { if (e && e.preventDefault) { e.preventDefault(); } const g = app._svGlisse; app._svGlisse = null; if (g && g !== cible) { majLignes(a => h.formDeposer(a, g, cible, module)); } };
    // La barre d'ajout (17/12/2026) : + Tâche (« + ici » dans un module), + Checklist TF Buddy, + Module ; les lignes ajoutées le sont à la
    // main (`manuel`) et restent quand on revient à l'étape 2.
    const moduleNouveau = (a, m, nom) => a.modules.includes(m) ? a : Object.assign({}, a, { modules: a.modules.concat([m]),
      noms: nom ? Object.assign({}, a.noms, { [m]: nom }) : a.noms, crees: a.crees.concat([m]) });
    const U = h.ajoutUi(A.code, { F: A, nomMod,
      sous: gardees.length + ' gardé' + (gardees.length > 1 ? 's' : '') + ' sur ' + A.lignes.length + ' · ' + h.pl(modsGardes.length, 'module'),
      recherche: { ctrlPar: h.ctrlPar,
        ajouter: (t, m) => majLignes(a => Object.assign({}, a, { lignes: a.lignes.concat([{ k: 't' + t.tache, tache: t.tache, module: m, nom: t.nom || '', nouvelle: null,
          de: 'ajouté', garde: true, manuel: true, vu: vuDe(t) }]) })),
        creer: (q, m) => { const k = 'n' + Date.now().toString(36);
          majLignes(a => Object.assign({}, a, { ouvert: k, lignes: a.lignes.concat([{ k, tache: null, module: m, nom: '', de: 'à créer', garde: true, manuel: true,
            nouvelle: { nom: q, nomNl: '', photo: 'facultative', reponse: 'etat', choix: [], min: '', max: '', unite: '', score: true, poids: 1 } }]) })); } },
      checklist: () => h.checklistVals(A.code, A, { lire: h.lire, moduleCode: h.moduleCode, norme: h.norme, reponseLib: h.reponseLib, pl: h.pl, nomMod, message: h.message,
        typeNom: T.nom.trim() || 'Nouveau type',
        ajouterLignes: (venues, m, nomNouveau, de, siens) => majLignes(a => {
          const deja = {}; a.lignes.forEach(x => { if (x.tache) { deja[x.tache] = true; } });
          const neuves = venues.filter(v => !deja[v.tache]).map(v => Object.assign({ k: 't' + v.tache, nouvelle: null, de, garde: true, manuel: true }, v));
          // Le module choisi seulement s'il sert ; ceux des tâches de visite (leur nom connu) entrent aussi.
          let b = neuves.some(v => v.module === m) ? moduleNouveau(a, m, nomNouveau) : a;
          Object.keys(siens || {}).forEach(c => { if (neuves.some(v => v.module === c)) { b = moduleNouveau(b, c, h.nomsModules[c] ? null : siens[c]); } });
          return Object.assign({}, b, { lignes: a.lignes.concat(neuves) });
        }) }),
      moduleAjouter: (c, nom) => majA(a => moduleNouveau(a, c, nom)) });
    const lignes = A.lignes.map(l => {
      const c = l.tache ? (h.ctrlPar[l.tache] || l.vu || null) : null;
      const magasin = !l.nouvelle && !!(c && c.magasin), requise = magasin && !!(c && c.photoRequise);
      // Une tâche du magasin qui demande la photo ne descend pas sous « obligatoire ».
      const plancher = v => v && requise && v.photo !== 'obligatoire' ? Object.assign({}, v, { photo: 'obligatoire' }) : v;
      const base = l.nouvelle ? null : plancher(A.reglages[l.tache] || (c ? h.reglageDe(c) : h.reglageDe({ nom: l.nom })));
      const v = l.nouvelle || base;
      const ouvert = A.ouvert === l.k;
      const introuvable = !!(c && c.introuvable);
      const vue = Object.assign({ k: l.k, module: l.module, garde: l.garde !== false, off: l.garde === false, ouvert, nouvelle: !!l.nouvelle,
        libelle: (v && v.nom) || l.nom || 'Tâche n° ' + l.tache, de: l.de || '', magasin, introuvable }, h.cellules(v, magasin, introuvable), {
        basculer: () => majA(a => Object.assign({}, a, { lignes: a.lignes.map(x => x.k === l.k ? Object.assign({}, x, { garde: x.garde === false }) : x) })),
        ouvrir: () => majA(a => Object.assign({}, a, { ouvert: a.ouvert === l.k ? null : l.k })),
        monter: () => majLignes(a => h.formDeplacer(a, l.k, -1)), descendre: () => majLignes(a => h.formDeplacer(a, l.k, 1)),
        glisser: e => { app._svGlisse = l.k; if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', l.k); } catch (x) { /* certains navigateurs refusent */ } } },
        deposer: deposer(l.k, l.module) });
      if (ouvert && l.nouvelle) {
        vue.ed = h.editeurVals(l.nouvelle, majNouvelle(l.k), { nom: 'edit', aide: 'Tâche de visite à créer : elle part dans TF Buddy à la dernière étape.',
          actions: [{ nom: 'Fermer', fn: fermer }, { nom: 'Retirer', fn: retirer(l.k) }] });
      } else if (ouvert) {
        // Une tâche qui existe : seuls photo, réponse et score se changent ici, gardés jusqu'à l'étape 4.
        const set = patch => majA(a => { const cur = a.reglages[l.tache] || base, p = typeof patch === 'function' ? patch(cur) : patch;
          return Object.assign({}, a, { reglages: Object.assign({}, a.reglages, { [l.tache]: Object.assign({}, cur, p) }) }); });
        vue.ed = h.editeurVals(base, set, { nom: 'gris', nlOff: true, nomAide: 'Se change dans Contrôles.', magasin, photoRequise: requise,
          actions: [{ nom: 'Fermer', fn: fermer }].concat(l.manuel ? [{ nom: 'Retirer', fn: retirer(l.k) }] : []) });
      }
      return vue;
    });
    // D'où vient un module (17/12/2026, maquette checklists-visuel) : écrit une fois dans son en-tête quand ses lignes ont la même
    // source, sinon sous le nom de chaque ligne.
    const deLib = de => de === 'ajouté' || de === 'à créer' ? de : /^[\d.]+$/.test(de) ? 'de la checklist ' + de
      : (/^[aeiouyhàâäéèêëîïôöùûü]/i.test(de) ? 'd’' : 'de ') + de;
    const groupes = A.modules.map(m => {
      const siennes = lignes.filter(x => x.module === m), gardees2 = siennes.filter(x => x.garde);
      const des = siennes.map(x => x.de).filter((x, i2, t) => x && t.indexOf(x) === i2);
      const nouveau = !h.nomsModules[m];
      if (des.length > 1) { siennes.forEach(x => { x.sous = [x.sous, deLib(x.de)].filter(Boolean).join(' · '); }); }
      return Object.assign({ module: m, nom: nomMod(m), nouveau, n: gardees2.length === siennes.length ? String(siennes.length) : gardees2.length + ' sur ' + siennes.length,
        src: [des.length === 1 ? deLib(des[0]) : '', nouveau ? 'nouveau module' : ''].filter(Boolean).join(' · '),
        vide: !siennes.length, deposer: deposer(null, m) }, U.groupe(m));
    });
    out.corps = { groupes, lignes, barre: U.barre, panneau: U.panneau,
      pied: h.pl(gardees.length, 'contrôle') + ' gardé' + (gardees.length > 1 ? 's' : '') + ' sur ' + A.lignes.length + ' · ' + h.pl(modsGardes.length, 'module')
        + '. Une ligne s’ouvre d’un clic pour régler sa photo, sa réponse et son score.' };
    const refus = !gardees.length ? 'Un formulaire a au moins un contrôle'
      : gardees.some(l => l.nouvelle && !String(l.nouvelle.nom || '').trim()) ? 'Un contrôle à créer a besoin d’un nom' : '';
    out.suivant = { refus, fn: () => refus ? refuser(refus) : majA(a => Object.assign({}, a, { etape: 3, ouvert: null })) };
    return out;
  }
  // Étape 4 « Vérifier et écrire » (apres-assistant-4.png) : le résumé, ce qui part dans TF Buddy, puis le seul bouton qui écrit.
  // Porte fermée (apres-porte-fermee.png) : le bouton grisé et l'encadré qui dit pourquoi ; rien n'est écrit, le type non plus.
  out.corps = assistantResume(A, d, h, nomMod);
  out.ecrire = { busy: !!A.busy, ferme: porteFermee(h), fn: () => assistantEcrire(app, d, h) };
  return out;
}

/* --- Étape 4 : vérifier et écrire --------------------------------------------------------------------------------------------- */

// Les écritures dans TF Buddy fermées (la porte n'a pas conclu, `ecrituresOuvertes` faux) ; un état inconnu ne ferme rien.
const porteFermee = h => !!h.ecritures && h.ecritures() === false;

// Une ligne de l'assistant, telle que l'étape 3 la montre : ce que la liste des contrôles en sait, sinon ce qu'en dit sa source.
const ctrlDe = (l, h) => l.tache ? (h.ctrlPar[l.tache] || l.vu || null) : null;
const duMagasin = (l, h) => { const c = ctrlDe(l, h); return !l.nouvelle && !!(c && c.magasin); };
// Le réglage d'une tâche existante avant l'étape 3 (la photo d'une tâche du magasin qui la demande ne descend pas sous « obligatoire »).
function reglageAvant(l, h){
  const c = ctrlDe(l, h), v = c ? h.reglageDe(c) : h.reglageDe({ nom: l.nom });
  return duMagasin(l, h) && c.photoRequise && v.photo !== 'obligatoire' ? Object.assign({}, v, { photo: 'obligatoire' }) : v;
}
// Ce que l'assistant écrit : le type (les champs du cadre) et le formulaire (les lignes gardées, dans l'ordre, comme formCorps) ;
// l'empreinte dit si ce formulaire-là est déjà écrit (une relance n'envoie alors que les réglages restés en attente).
function ecritureDe(A, h){
  const T = A.type;
  const type = { code: A.code, nom: T.nom.trim(), duree: T.duree, profil: T.profil || '', actif: T.actif !== false, dynamique: null, annoncee: T.annoncee !== false,
    mode: T.mode, rapportAuto: !!T.rapportAuto, formulaireHelpdesk: T.formulaireHelpdesk !== false };
  const form = h.formCorps({ modules: A.modules, noms: A.noms, lignes: A.lignes.filter(l => l.garde !== false) });
  return { type, form, empreinte: JSON.stringify([type, form]) };
}
const formEcrit = (A, h) => !!(A.fait && A.fait === ecritureDe(A, h).empreinte);
/* Les réglages changés à l'étape 3 et pas encore envoyés : une tâche gardée, existante, dont un réglage du cockpit diffère de celui
 * d'avant. Part le réglage entier du cockpit (photo, réponse, choix, bornes, unité, score, poids), jamais le nom ni le néerlandais. */
function reglagesEnAttente(A, h){
  const out = [], vus = {};
  A.lignes.filter(l => l.garde !== false && !l.nouvelle && l.tache && A.reglages[l.tache]).forEach(l => {
    if (vus[l.tache]) { return; } vus[l.tache] = true;
    const apres = A.reglages[l.tache];
    if (!Object.keys(h.reglageEcart(reglageAvant(l, h), apres, true)).length) { return; }
    const corps = h.reglageCorps(apres);
    if ((A.envoyes || {})[l.tache] === JSON.stringify(corps)) { return; }
    out.push({ tache: l.tache, nom: apres.nom || l.nom || 'Tâche n° ' + l.tache, corps });
  });
  return out;
}

// Le résumé : {resume: [[libellé, valeur]…], note (les autres types modifiés qui partent avec le cadre), part: [ce qui part dans TF
// Buddy, dans l'ordre]}.
function assistantResume(A, d, h, nomMod){
  const T = A.type, gardees = A.lignes.filter(l => l.garde !== false);
  const stoc = (d.types || []).find(t => t.code === A.code) || null;
  const existe = !!(stoc && stoc.tfbChecklistId);
  const nomCl = 'Visite · ' + T.nom.trim();
  const mods = A.modules.filter(m => gardees.some(l => l.module === m));
  // « Vient de » en clair : le nom d'une checklist cochée pour son numéro ; une tâche ajoutée à l'étape 3 vient d'« Ajouter un contrôle ».
  const nomsCl = {}; Object.keys(A.cl || {}).forEach(id => { const n = A.cl[id].nom || ''; nomsCl[numeroDe(n)] = n; });
  const sourcesDe = ls => { const vus = []; ls.forEach(l => { const s = l.de === 'ajouté' ? 'Ajouter un contrôle' : nomsCl[l.de] || l.de || ''; if (s && !vus.includes(s)) { vus.push(s); } });
    return vus.map(s => '« ' + s + ' »').join(', '); };
  const compte = (ls, fin) => ls.length ? ls.length + (sourcesDe(ls) ? ', de ' + sourcesDe(ls) : '') + ' — ' + fin : '0';
  const visite = gardees.filter(l => l.tache && !duMagasin(l, h)), magasin = gardees.filter(l => l.tache && duMagasin(l, h)), crees = gardees.filter(l => l.nouvelle);
  const resume = [
    ['Type', [T.nom.trim(), h.MODE_LIB[T.mode] || T.mode, T.duree + ' min', T.annoncee ? 'annoncée' : 'inopinée', 'rapport automatique : ' + (T.rapportAuto ? 'oui' : 'non')].concat(T.mode === 'sur_place' ? [] : ['formulaire du helpdesk : ' + (T.formulaireHelpdesk !== false ? 'oui' : 'non')]).join(' · ')],
    ['Checklist TF Buddy', '« ' + nomCl + ' » — ' + (existe ? 'existante' : 'nouvelle')],
    ['Contrôles', gardees.length + ', dans ' + h.pl(mods.length, 'module') + ' : ' + mods.map(m => nomMod(m) + ' ' + gardees.filter(l => l.module === m).length).join(', ')],
    ['Tâches de visite reprises', compte(visite, 'aucune recréée')],
    ['Tâches du magasin', compte(magasin, 'jamais modifiées')],
    ['Tâches créées', crees.length ? crees.length + ' : ' + crees.map(l => '« ' + String(l.nouvelle.nom || '').trim() + ' »').join(', ') : '0']];
  const regl = reglagesEnAttente(A, h);
  const lReg = regl.length ? ['Enregistrer les réglages de ' + h.pl(regl.length, 'contrôle') + ' changés à l’étape 3.'] : [];
  // Le cadre part avec tous les types : les modifications non enregistrées des autres types partent aussi (comme « Enregistrer le type »).
  const autres = formEcrit(A, h) ? [] : h.autresModifies(A.code);
  const note = autres.length ? 'Les modifications non enregistrées des autres types partent aussi : ' + autres.join(', ') + '.' : '';
  // Le formulaire déjà écrit (un réglage refusé ensuite) : il ne reste que les réglages.
  if (formEcrit(A, h)) { return { resume, note, part: lReg }; }
  const part = [];
  if (crees.length) { part.push('Créer ' + (crees.length > 1 ? 'les ' + crees.length + ' tâches de visite nouvelles' : 'la tâche de visite nouvelle') + ', sans fréquence ni heure.'); }
  if (existe) {
    // Le nom que la checklist porte encore dans TF Buddy : celui du type à l'ouverture, ou le dernier écrit (le cadre, lui, a pu déjà
    // enregistrer le nouveau nom avant un formulaire refusé).
    const nomAvant = A.nomTfb != null ? A.nomTfb : stoc.nom;
    part.push('Reprendre la checklist « Visite · ' + nomAvant + ' »' + (nomAvant !== T.nom.trim() ? ', renommée « ' + nomCl + ' »' : '') + '.');
    const avant = (stoc.formulaire || []).map(l => l.tache), voulu = gardees.filter(l => l.tache).map(l => l.tache);
    const ajout = voulu.filter(t => !avant.includes(t)).length + crees.length, retrait = avant.filter(t => !voulu.includes(t)).length;
    if (ajout) { part.push('Y ajouter ' + h.pl(ajout, 'tâche') + '.'); }
    if (retrait) { part.push('En retirer ' + h.pl(retrait, 'tâche') + '.'); }
  } else {
    part.push('Créer la checklist « ' + nomCl + ' », sans poste ni heure.');
    part.push(gardees.length > 1 ? 'Y ajouter les ' + gardees.length + ' tâches.' : 'Y ajouter la tâche.');
  }
  part.push('Les ranger dans l’ordre des contrôles.', 'Relire la checklist : le type n’est enregistré que si l’ordre relu est le bon.');
  return { resume, note, part: part.concat(lReg) };
}

/* « Écrire dans TF Buddy » : PUT /visites/cadre (tous les types, sans checklist, tâches ni formulaire ; `copieDe` tant que le type
 * n'est pas enregistré et qu'il part d'un type), puis PUT /visites/types/{code}/formulaire (les lignes gardées), puis un
 * PUT /visites/controles/{tache} par réglage changé à l'étape 3. Le même code à chaque essai : le cadre d'un type déjà enregistré
 * ne crée rien. Un refus garde tout l'assistant, à l'étape 4, avec son message (refusDe : 409 de la porte tel quel, 424 et ses
 * opérations) ; le cadre écrit, la liste est relue (le type y est, sans formulaire). Le formulaire écrit, une relance n'envoie que
 * les réglages restés en attente. Écrit : l'assistant se ferme, le type est choisi, le cadre et les contrôles sont relus.
 * h (en plus) = { formCorps, reglageCorps, reglageEcart, refusDe, message(txt), relire(), typesCadre() (les types de l'écran, sans
 * `copieDe` pour un type enregistré), stocke(code), autresModifies(code) (noms) }. Écrit (ou le cadre seul) : `svTypesF` est effacé
 * et `svTyChoix` garde le type choisi, la liste vient du cadre relu. */
export function assistantEcrire(app, d, h){
  const A0 = app.state.svAssistant;
  if (!A0 || A0.busy || A0.etape !== 3) { return Promise.resolve(); }
  // Porte fermée : aucun appel, ni le cadre ni le formulaire ni les réglages (le bouton est grisé ; cette garde tient sans lui).
  if (porteFermee(h)) { return Promise.resolve(); }
  const A = h.formOrdonne(A0), code = A.code;
  const pose = patch => { const cur = app.state.svAssistant; if (cur && cur.code === code) { app.setState({ svAssistant: Object.assign({}, cur, patch) }); } };
  const refus = err => { pose({ busy: false, err }); return false; };
  const W = ecritureDe(A, h);
  const stocke = A.existant || !!A.stocke || h.stocke(code);
  const nouveau = Object.assign({}, W.type, !stocke && A.sources.type ? { copieDe: A.sources.type } : {});
  // Le type à sa place dans l'ordre (le serveur garde l'ordre envoyé) ; un type nouveau à la fin.
  const base = h.typesCadre();
  const types = base.some(t => t.code === code) ? base.map(t => t.code === code ? nouveau : t) : base.concat([nouveau]);
  pose({ busy: true, err: null });
  const formulaire = formEcrit(A, h) ? Promise.resolve(true) : app.api('PUT', '/visites/cadre', { types }).then(r => {
    if (!r || r.ok === false || r.error) { return refus(h.refusDe(r, 'Le type ne s’enregistre pas : le serveur ne répond pas.')); }
    // Le type existe : la liste relue le montre (choisi, plus de brouillon) ; une relance ne le recrée pas. La copie éditable est
    // partie avec le cadre : la liste vient désormais du cadre relu.
    // Le nom que la checklist portera si le formulaire la crée à cet essai (un type nouveau) ; déjà connu, il reste jusqu'au formulaire écrit.
    const cur0 = app.state.svAssistant;
    pose({ stocke: true, nomTfb: cur0 && cur0.nomTfb != null ? cur0.nomTfb : W.type.nom });
    app.setState({ svTypesF: null, svTyChoix: code });
    h.relire();
    return app.api('PUT', '/visites/types/' + encodeURIComponent(code) + '/formulaire', { controles: W.form }).then(r2 => {
      if (!r2 || r2.ok === false) { h.relire(); return refus(h.refusDe(r2, 'Le formulaire ne s’écrit pas dans TF Buddy : le serveur ne répond pas.')); }
      pose({ fait: W.empreinte, nomTfb: W.type.nom });
      return true;
    });
  });
  return formulaire.then(ok => {
    if (!ok) { return false; }
    // Les réglages, un par un ; le premier refusé arrête, dit sa tâche, et garde les suivants pour la relance.
    return reglagesEnAttente(h.formOrdonne(app.state.svAssistant || A), h).reduce((pr, x) => pr.then(ok2 => !ok2 ? false
      : app.api('PUT', '/visites/controles/' + encodeURIComponent(x.tache), x.corps).then(r => {
        if (!r || r.ok === false) { const e = h.refusDe(r, 'Le contrôle ne s’enregistre pas : le serveur ne répond pas.'); return refus(Object.assign({}, e, { txt: x.nom + ' : ' + e.txt })); }
        const cur = app.state.svAssistant || {};
        pose({ envoyes: Object.assign({}, cur.envoyes || {}, { [x.tache]: JSON.stringify(x.corps) }) });
        return true;
      })), Promise.resolve(true)).then(ok3 => {
      h.relire();
      if (!ok3) { return false; }
      const formF = Object.assign({}, app.state.svFormF || {}); delete formF[code];
      app.setState({ svAssistant: null, svTyMod: null, svFormF: formF, svFormErr: null, svTypesErr: null, svTypesF: null, svTyChoix: code });
      h.message(A.existant ? 'Type enregistré, formulaire écrit dans TF Buddy' : 'Type créé, formulaire écrit dans TF Buddy');
      return true;
    });
  }).then(() => undefined);
}
