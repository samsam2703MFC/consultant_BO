/* Cockpit — la visio à l'étape 2 de « Créer une visite » (18/12/2026, docs/maquettes/visio-sujets, écran 1) : les
 * participants (chacun reçoit son lien par courriel) et les sujets de la visio (les demandes du helpdesk du magasin,
 * cochées). Lu par GET /visio/preparer, gardé par PUT /visites/{id}/visio ; « + Ajouter un sujet » crée une demande du
 * helpdesk au nom du magasin (POST /visio/sujet). Aucun lien de participant n'arrive jamais ici (R31). */

import { readOne, write } from './api.js';

const ROLES = [['franchise', 'Franchisé'], ['copie', 'En copie'], ['consultant', 'Consultant'], ['invite', 'Invité']];
const STATUT_CLS = { NEW: 'ko', IN_PROGRESS: 'att', RESOLVED: 'ok', CLOSED: 'mu', CANCELLED: 'mu' };
const emailOk = e => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(e || '').trim());

/** L'état de l'écran pour une clé (nouvelle visite : magasin + consultant ; visite : son id), rempli depuis le serveur une fois. */
function etat(app, cle, path){
  const S = app.state;
  const E = S.svVio && S.svVio.cle === cle ? S.svVio : null;
  if (E && E.pret) { return E; }
  if (!E || E.path !== path) {
    app.setState({ svVio: { cle, path, pret: false } });
    readOne(path).then(d => {
      if (!app.state.svVio || app.state.svVio.cle !== cle) { return; }
      if (!d || d.error) { app.setState({ svVio: { cle, path, pret: true, erreur: 'Les participants et les sujets ne se lisent pas : ' + ((d && d.error) || 'injoignable'), participants: [], sujets: [], domaines: {} } }); return; }
      app.setState({ svVio: { cle, path, pret: true, erreur: d.erreur || null, participants: d.participants || [], sujets: d.sujets || [], domaines: d.domaines || {},
        court: (d.magasin && d.magasin.court) || '', odjEnvoye: d.odjEnvoye || null, ajout: { nom: '', email: '', role: 'invite' }, sujet: null } });
    });
  }
  return null;
}

/**
 * Les valeurs du bloc (pour suivi-visio-tpl.js) : null tant que le mode n'est pas la visio. o : {cle, shop, visite, consultant,
 * consultants}. « + Un consultant » (18/12/2026, Sam : « rajouter la liste des consultants dans les ajouts ») : les consultants
 * du cockpit à adresse lisible, pas encore dans la liste ; en choisir un l'ajoute (rôle Consultant, son adresse du cockpit).
 */
export function visioVals(app, o){
  if (!o.shop) { return null; }
  const path = o.visite ? '/visio/preparer?visite=' + encodeURIComponent(o.visite) : '/visio/preparer?shop=' + encodeURIComponent(o.shop) + '&consultant=' + encodeURIComponent(o.consultant || '');
  const E = etat(app, o.cle, path);
  if (!E) { return { chargement: true }; }
  const maj = patch => app.setState({ svVio: Object.assign({}, app.state.svVio, patch) });
  // Le consultant changé après la lecture (nouvelle visite) : sa ligne « la visite » change, les ajouts restent.
  if (!o.visite && E.consultant === undefined) { E.consultant = o.consultant || ''; }
  if (!o.visite && (o.consultant || '') !== E.consultant) {
    const autres = E.participants.filter(p => !(p.role === 'consultant' && p.vient === 'la visite'));
    const lui = o.consultant ? [{ nom: o.consultantNom || 'Le consultant', email: o.consultantEmail || '', role: 'consultant', roleNom: 'Consultant', vient: 'la visite' }] : [];
    const parts = autres.concat(lui.filter(l => !l.email || !autres.some(p => String(p.email).toLowerCase() === l.email.toLowerCase())));
    E.consultant = o.consultant || ''; E.participants = parts;
    maj({ participants: parts, consultant: E.consultant });
  }
  const A = E.ajout || { nom: '', email: '', role: 'invite' };
  const majA = patch => maj({ ajout: Object.assign({}, A, patch) });
  const parts = E.participants.map((p, i) => ({ nom: p.nom, roleNom: p.roleNom || (ROLES.find(r => r[0] === p.role) || [])[1] || 'Invité', email: p.email || '', sansAdresse: !emailOk(p.email),
    vient: p.vient || '', envoye: !!p.envoyeLe, retirer: () => maj({ participants: E.participants.filter((_, j) => j !== i) }) }));
  const valides = E.participants.filter(p => emailOk(p.email));
  const sujets = E.sujets.map((s, i) => ({ ref: s.ref || 'nouveau', domaine: s.domaineNom || '', titre: s.titre, statut: s.statutNom || '', statutCls: STATUT_CLS[s.statut] || '',
    age: s.age == null ? '—' : s.age + ' j', coche: !!s.coche, ajout: s.source === 'ajout',
    basculer: () => maj({ sujets: E.sujets.map((x, j) => j === i ? Object.assign({}, x, { coche: !x.coche }) : x) }) }));
  const F = E.sujet;
  const domaines = Object.keys(E.domaines || {}).map(k => ({ v: k, nom: E.domaines[k], on: F && F.domaine === k }));
  return {
    erreur: E.erreur, court: E.court, participants: parts, nParticipants: valides.length, nSujets: E.sujets.filter(s => s.coche).length,
    odjParti: !!E.odjEnvoye,
    ajout: { nom: A.nom, email: A.email, roles: ROLES.map(r => ({ v: r[0], nom: r[1], on: A.role === r[0] })),
      setNom: e => majA({ nom: e.target.value }), setEmail: e => majA({ email: e.target.value }), setRole: e => majA({ role: e.target.value }),
      ajouter: () => {
        const email = String(A.email || '').trim().toLowerCase();
        if (!emailOk(email)) { maj({ note: 'Une adresse de courriel lisible, s’il vous plaît.' }); return; }
        if (E.participants.some(p => String(p.email).toLowerCase() === email)) { maj({ note: 'Cette adresse est déjà dans la liste.' }); return; }
        maj({ participants: E.participants.concat([{ nom: String(A.nom || '').trim() || email, role: A.role || 'invite', roleNom: (ROLES.find(r => r[0] === A.role) || [])[1] || 'Invité', email, vient: 'ajouté' }]),
          ajout: { nom: '', email: '', role: 'invite' }, note: null });
      } },
    ajoutCons: (() => {
      const dans = new Set(E.participants.map(p => String(p.email || '').toLowerCase()));
      const C = (o.consultants || []).filter(c => emailOk(c.email) && !dans.has(String(c.email).trim().toLowerCase()));
      return { options: [{ v: '', nom: '+ Un consultant', on: true }].concat(C.map(c => ({ v: String(c.id), nom: c.nom, on: false }))), n: C.length,
        choisir: e => {
          const c = C.find(x => String(x.id) === e.target.value);
          if (!c) { return; }
          maj({ participants: E.participants.concat([{ nom: c.nom, role: 'consultant', roleNom: 'Consultant', email: String(c.email).trim().toLowerCase(), vient: 'ajouté' }]), note: null });
        } };
    })(),
    note: E.note || null,
    sujets,
    sujetForm: F ? { domaines: [{ v: '', nom: 'Le sujet', on: !F.domaine }].concat(domaines), titre: F.titre || '', description: F.description || '', busy: !!F.busy,
      setDomaine: e => maj({ sujet: Object.assign({}, F, { domaine: e.target.value }) }), setTitre: e => maj({ sujet: Object.assign({}, F, { titre: e.target.value }) }),
      setDescription: e => maj({ sujet: Object.assign({}, F, { description: e.target.value }) }), annuler: () => maj({ sujet: null }),
      envoyer: () => {
        if (!F.domaine || !String(F.titre || '').trim() || !String(F.description || '').trim()) { maj({ note: 'Le sujet, le titre et la demande sont requis.' }); return; }
        maj({ sujet: Object.assign({}, F, { busy: true }), note: null });
        write('api', 'POST', '/visio/sujet', { shop: o.shop, visite: o.visite || null, domaine: F.domaine, titre: F.titre, description: F.description, qui: 'Cockpit' }).then(r => {
          const cur = app.state.svVio;
          if (!cur || cur.cle !== o.cle) { return; }
          if (!r || r.ok === false || r.error || !r.sujet) {
            app.setState({ svVio: Object.assign({}, cur, { sujet: Object.assign({}, cur.sujet, { busy: false }), note: 'Refusé : ' + ((r && r.error) || 'sans réponse') }) });
            return;
          }
          app.setState({ svVio: Object.assign({}, cur, { sujet: null, note: null, sujets: cur.sujets.concat([r.sujet]) }) });
        });
      } } : null,
    ouvrirSujet: () => maj({ sujet: { domaine: '', titre: '', description: '' }, note: null })
  };
}

/** Le corps de PUT /visites/{id}/visio : les participants à adresse lisible, les sujets (cochés ou non). */
export function visioCorps(app, cle){
  const E = app.state.svVio;
  if (!E || E.cle !== cle || !E.pret) { return null; }
  return { participants: E.participants.filter(p => emailOk(p.email)).map(p => ({ nom: p.nom, email: p.email, role: p.role, vient: p.vient })),
    sujets: E.sujets.map(s => ({ id: s.id, ref: s.ref, titre: s.titre, domaine: s.domaine, coche: !!s.coche, source: s.source })) };
}

/** Garde participants et sujets d'une visite (après sa création ou son enregistrement). Rend la promesse de la réponse. */
export function visioSauver(app, cle, visiteId){
  const corps = visioCorps(app, cle);
  if (!corps) { return Promise.resolve({ ok: true, rien: true }); }
  return write('api', 'PUT', '/visites/' + encodeURIComponent(visiteId) + '/visio', corps).then(r => {
    if (r && r.ok !== false && !r.error) { app.setState({ svVio: null }); }
    return r;
  });
}
