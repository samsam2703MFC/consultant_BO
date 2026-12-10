/* Cockpit CEO — l'assistant des types de visite (10/12/2026, maquettes consultant/docs/maquettes/types-visite/assistant, validées
 * par Sam ; conception docs/superpowers/specs/2026-12-10-visites-assistant-types-design.md). Les valeurs, sans import : les aides
 * du cockpit arrivent en paramètre `h` (suivi-vals.js importe ce module ; l'inverse ferait une boucle).
 * h = { lire(path) → Promise<{ok, status, error, …}> (une lecture qui garde le message d'un refus), moduleCode, norme, reponseLib,
 *       pl, nomMod(code), majForm(fn), message(txt), typeNom }.
 * D'abord les calculs purs, puis « Une checklist TF Buddy » dans le type ouvert : une checklist de TF Buddy cherchée
 * (GET /visites/checklists-tfb?q=), ouverte (GET /visites/checklists-tfb/{id}/taches?type=), ses tâches cochées entrent d'un coup dans
 * le formulaire à l'écran (`svFormF[code]`). Rien n'est écrit avant « Enregistrer le type ». */

/* --- calculs purs ------------------------------------------------------------------------------------------------------------ */

// Le module proposé pour une checklist : son nom sans le numéro de tête (« 1.2.03 · »), son code par moduleCode.
export function moduleDeChecklist(nom, moduleCode){
  const n = String(nom || '').replace(/^[\d.]+\s*·\s*/, '').trim();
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

/* --- lectures ----------------------------------------------------------------------------------------------------------------- */

/* Une lecture rangée sous `cle` ({path, chargement, d}) : `d` est la réponse, ou {error} avec le message du serveur (un 424 de TF
 * Buddy se lit tel quel). Une seule lecture par chemin : un refus reste affiché, sans relance à chaque rendu. */
function lecture(app, h, cle, path){
  const b = app.state[cle];
  if (b && b.path === path) { return; }
  app.setState({ [cle]: { path, chargement: true, d: null } });
  h.lire(path).then(r => {
    const cur = app.state[cle];
    if (!cur || cur.path !== path) { return; }
    const d = !r ? { error: 'Le serveur ne répond pas.' } : r.ok === false ? { error: r.error || 'HTTP ' + r.status } : r;
    app.setState({ [cle]: { path, chargement: false, d } });
  });
}
const luDe = (app, cle, path) => { const b = app.state[cle]; return b && b.path === path ? b.d : null; };

/* La recherche des checklists TF Buddy, à part pour servir aussi à l'assistant (plusieurs checklists cochées, Task 3).
 * `checklistsChercher` se branche sur la saisie (lecture 300 ms après la dernière touche, 2 caractères au moins) ;
 * `checklistsTrouvees` rend {etat, ko, checklists: [{checklist, nom, taches, quand}]} pour le texte tapé. */
const CL_CLE = 'svTfbCls';
const cheminListe = q => '/visites/checklists-tfb?q=' + encodeURIComponent(q);
export function checklistsChercher(app, h, v){
  clearTimeout(app._svRechCl); app._svRechCl = null;
  const q = String(v || '').trim();
  if (q.length >= 2) { app._svRechCl = setTimeout(() => { app._svRechCl = null; lecture(app, h, CL_CLE, cheminListe(q)); }, 300); }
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

/* --- « Une checklist TF Buddy » dans le type ouvert ------------------------------------------------------------------------------
 * État : svTyCl = {code, q, ouverte: id|null, coches: {tache: bool}, modules: {tache: code}}. F : le formulaire à l'écran
 * (svFormF[code], ordonné). Une tâche en pause, introuvable chez TF Buddy ou déjà dans le formulaire est grisée, non cochable. */
export function checklistVals(app, code, F, h){
  const T = app.state.svTyCl && app.state.svTyCl.code === code ? app.state.svTyCl : { code, q: '', ouverte: null, coches: {}, modules: {} };
  const maj = patch => app.setState({ svTyCl: Object.assign({}, app.state.svTyCl && app.state.svTyCl.code === code ? app.state.svTyCl : T, patch) });
  const R = checklistsTrouvees(app, h, T.q);
  const out = {
    q: T.q,
    setQ: e => { const v = e.target.value; maj({ q: v }); checklistsChercher(app, h, v); },
    etat: R.etat, ko: R.ko,
    resultats: R.checklists.map(c => ({ nom: c.nom, taches: h.pl(c.taches || 0, 'tâche'), quand: quandLib(c.quand), on: T.ouverte === c.checklist,
      // Rouvrir relit les tâches (un refus de TF Buddy ne reste pas collé à la checklist).
      ouvrir: () => { app.setState({ svTfbClT: null }); maj({ ouverte: T.ouverte === c.checklist ? null : c.checklist, coches: {}, modules: {} }); } })),
    ouverte: null
  };
  if (T.ouverte == null) { return out; }
  const chemin = '/visites/checklists-tfb/' + encodeURIComponent(T.ouverte) + '/taches?type=' + encodeURIComponent(code);
  lecture(app, h, 'svTfbClT', chemin);
  const d = luDe(app, 'svTfbClT', chemin);
  const fermer = () => maj({ ouverte: null, coches: {}, modules: {} });
  if (!d || d.error || !Array.isArray(d.taches)) {
    out.ouverte = { nom: d && d.nom ? d.nom : '', etat: !d ? 'Lecture des tâches de la checklist…' : d.error || 'Réponse illisible.', ko: !!d, lignes: [], ajouter: null, aide: '', fermer };
    return out;
  }
  const M = moduleDeChecklist(d.nom, h.moduleCode);
  const dernier = F.modules[F.modules.length - 1] || 'visuel';
  const defaut = M.code || dernier;
  const nouveau = !!M.code && !F.modules.includes(M.code);
  const dans = {}; F.lignes.forEach(l => { if (l.tache) { dans[l.tache] = l.module; } });
  const lignes = d.taches.map(t => {
    const off = t.introuvable ? 'introuvable' : !t.actif ? 'pause' : dans[t.tache] ? 'dans' : '';
    const module = T.modules[t.tache] || defaut;
    const opts = F.modules.map(m => ({ v: m, nom: h.nomMod(m), on: m === module }));
    if (nouveau) { opts.push({ v: M.code, nom: M.nom + ' · nouveau', on: module === M.code }); }
    return { tache: t.tache, nom: t.nom || 'Tâche n° ' + t.tache, t, off: !!off,
      ou: off === 'introuvable' ? 'introuvable chez TF Buddy' : off === 'pause' ? 'en pause dans TF Buddy' : t.magasin ? 'aussi au magasin' : 'visite seulement',
      photo: t.photo || 'aucune', reponse: h.reponseLib({ type: t.reponse || 'etat' }), dans: off === 'dans' ? 'déjà dans le type' : '',
      coche: !off && T.coches[t.tache] !== false, module,
      basculer: () => { const c0 = (app.state.svTyCl || T).coches || {}; maj({ coches: Object.assign({}, c0, { [t.tache]: c0[t.tache] === false }) }); },
      modules: off ? [] : opts,
      setModule: e => { const m0 = (app.state.svTyCl || T).modules || {}; maj({ modules: Object.assign({}, m0, { [t.tache]: e.target.value }) }); } };
  });
  const prises = lignes.filter(l => l.coche);
  const ajouter = () => {
    h.majForm(f => {
      const dejaMods = f.modules.slice(), noms = Object.assign({}, f.noms);
      const venues = prises.map(l => ({ tache: l.tache, module: l.module, nom: l.t.nom || '',
        // Ce que l'écran montre d'une tâche que la liste des contrôles ne connaît pas encore (une tâche du magasin jamais en visite).
        vu: { nom: l.t.nom || '', nomNl: l.t.nomNl || '', photo: l.photo, reponse: l.t.reponse || 'etat', magasin: !!l.t.magasin, photoRequise: !!l.t.photoRequise, introuvable: false } }));
      const lignes2 = fusionnerSources([{ de: 'type', lignes: f.lignes }, { de: String(d.checklist), lignes: venues }])
        .map(l => { const o = Object.assign({}, l); delete o.de; delete o.garde; return o; });
      // Un module nouveau prend son nom dans `noms`, comme « + Module » : il part avec le formulaire (moduleNom).
      lignes2.forEach(l => { if (!dejaMods.includes(l.module)) { dejaMods.push(l.module); if (l.module === M.code) { noms[l.module] = M.nom; } } });
      return Object.assign({}, f, { modules: dejaMods, noms, lignes: lignes2 });
    });
    app.setState({ svTyCl: Object.assign({}, app.state.svTyCl || T, { ouverte: null, coches: {}, modules: {} }) });
    h.message(h.pl(prises.length, 'tâche') + ' ajoutée' + (prises.length > 1 ? 's' : '') + ' au type : rien n’est écrit dans TF Buddy avant « Enregistrer le type ».');
  };
  const magasin = lignes.some(l => !l.off && l.t.magasin);
  out.ouverte = { nom: d.nom, etat: '', ko: false, lignes, fermer,
    ajouter: { n: prises.length, fn: prises.length ? ajouter : null },
    aide: (magasin ? 'Tâches du magasin : la visite les contrôle telles quelles, le cockpit ne les change pas dans TF Buddy. ' : '')
      + 'Elles entrent dans la checklist « Visite · ' + h.typeNom + ' » à l’enregistrement du type.' };
  return out;
}
