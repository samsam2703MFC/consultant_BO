/* Cockpit CEO — valeurs des écrans « Suivi des franchisés » (24/10/2026).
 * Tableau de bord (/suivi/tableau, /suivi/preparation, /suivi/rapport), Visite sur tablette (visites/),
 * Client mystère (/suivi/msp), Page du franchisé (/suivi/lien, suivi/), Qui fait quoi (/suivi/regles).
 * Chaque fonction reçoit l'application (état, setState, api) et remplit `common.sv`. */
import { readOne, write, API_BASE } from './api.js';
import { checklistVals, assistantVals, assistantOuvrir } from './suivi-assistant.js';
import { visioVals, visioSauver } from './suivi-visio.js';

const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const JC = ['dim', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam'];
const PLAN_ST = { ouvert: 'ouvert', attente: 'photo reçue', valide: 'validé', reprendre: 'à reprendre', ferme: 'fermé', escalade: 'escaladé', propose: 'proposé', interne: 'interne' };
const PLAN_CLS = { ouvert: 'att', attente: 'info', valide: 'ok', reprendre: 'vio', ferme: '', escalade: 'ko', propose: 'att', interne: '' };
const EXEC = { standards: 'Standards appliqués', raccourcis: 'Quelques raccourcis', ecarts: 'Écarts fréquents' };
const CLIENTS = { satisfaits: 'Clients satisfaits', mitiges: 'Clients mitigés', insatisfaits: 'Clients insatisfaits' };
const DROITS = { preparer: 'Préparer', visiter: 'Visiter', adapter: 'Adapter', envoyer: 'Envoyer', valider: 'Valider', regler: 'Régler' };
// Ce que voit le franchisé sur sa page (réglage `voit`) ; « chaque jour » et le journal viennent de l'ancienne page « Mon suivi ».
const VOIT = [['points', 'ses points à travailler et leurs photos'], ['journalier', 'ses chiffres de chaque jour : tâches, notes, infractions, invendus, réclamations, objectifs, avis, comptoir'],
  ['rapports', 'ses rapports de visite'], ['prochaine', 'sa prochaine visite annoncée'], ['msp', 'ses rapports client mystère'], ['scoring', 'son scoring du trimestre'], ['journal', 'le journal des 60 jours']];
const BLOCS_LIB = { sante: 'Fiche franchisé · santé', points: 'Plans d’action', taches: 'Tâches et contrôles photo', scoring: 'Scoring du trimestre', msp: 'Client mystère · comptoir', meteo: 'Fin de visite · météo', fil: 'Fil du franchisé · épinglé' };
const auj = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
const fmtD = d => d ? String(d).slice(8, 10) + '/' + String(d).slice(5, 7) : '';
const fmtDJ = d => { if (!d) { return ''; } const t = new Date(String(d).slice(0, 10) + 'T12:00:00'); return JC[t.getDay()] + ' ' + fmtD(d); };
const fmtDH = d => d ? fmtDJ(d) + ' ' + String(d).slice(11, 16) : '';
const plusJours = (d, n) => { const t = new Date(d + 'T12:00:00'); t.setDate(t.getDate() + n); return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0'); };
const nf = (n, dd) => n == null ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: dd || 0, maximumFractionDigits: dd || 0 });
const pl = (n, u, p) => nf(n) + ' ' + u + (n > 1 ? (p || 's') : '');
const duree = h => h == null ? '' : (Math.abs(h) < 1 ? Math.round(Math.abs(h) * 60) + ' min' : nf(Math.abs(h), Math.abs(h) < 10 ? 1 : 0) + ' h');
const racine = () => API_BASE.replace(/api\/cockpit\/?$/, '');
const fin = t => /\.$/.test(String(t)) ? String(t) : t + '.';
const ASSIGNE = { franchise: 'le franchisé', equipe: 'l’équipe', consultant: 'le consultant', admin: 'le bureau' };

/* Le QR code d'une visite (26/10/2026) : scanné avec la tablette, il ouvre le contrôle de CETTE visite
 * (controle/#controle/{id}). Dessiné en SVG par qrcode-generator (assets/vendor/qrcode, MIT), chargé à la
 * première fiche qui en a besoin ; l'écran se redessine quand il arrive. */
let qrCharge = null;
function qrSvg(app, texte){
  if (typeof window !== 'undefined' && typeof window.qrcode === 'function') {
    try { const q = window.qrcode(0, 'M'); q.addData(texte); q.make(); return q.createSvgTag({ cellSize: 4, margin: 2, scalable: true, alt: 'QR code : ' + texte }); } catch (e) { return null; }
  }
  if (!qrCharge && typeof document !== 'undefined') {
    qrCharge = new Promise(res => { const sc = document.createElement('script'); sc.src = racine() + 'assets/vendor/qrcode/qrcode.js'; sc.onload = res; sc.onerror = res; document.head.appendChild(sc); })
      .then(() => app.setState({ svQr: Date.now() }));
  }
  return null;
}
function lienControle(id){
  const base = typeof location !== 'undefined' ? new URL(racine(), location.href).href : racine();
  return base.replace(/\/?$/, '/') + 'controle/#controle/' + encodeURIComponent(String(id));
}

/* --- lectures et messages ------------------------------------------------------------ */
function charge(app, cle, path, force){
  const b = app.state[cle];
  if (!force && b && b.path === path && (b.d || b.chargement)) { return; }
  app._svEnCours = app._svEnCours || {};
  if (!force && app._svEnCours[cle] === path) { return; }
  app._svEnCours[cle] = path;
  app.setState({ [cle]: { path, chargement: true, d: b && b.path === path ? b.d : null } });
  readOne(path).then(d => { if (app._svEnCours[cle] === path) { app._svEnCours[cle] = null; } app.setState({ [cle]: { path, chargement: false, d: d || { error: 'injoignable' } } }); });
}
// Une lecture qui garde le message d'un refus (un 424 de TF Buddy) : `write` rend {ok, status, error, …} sans jamais rejeter.
const lireRefus = path => write('api', 'GET', path);
function lu(app, cle, path){ const b = app.state[cle]; return b && b.path === path ? b.d : null; }
function message(app, txt, ko){ app.setState({ svMsg: { txt, ko: !!ko } }); setTimeout(() => { if (app.state.svMsg && app.state.svMsg.txt === txt) { app.setState({ svMsg: null }); } }, 8000); }
function relireTableau(app){ const t = app.state.svT; if (t && t.path) { charge(app, 'svT', t.path, true); } }

/* --- 1. Visites : l'assistant (26/10/2026, maquette C choisie par Sam ; horizontal le 19/11/2026) ----------------
 * Une seule page (17/12/2026 : on arrive sur « À traiter », le tableau de ce qui attend le bureau ; avant, sur « Créer une
 * visite »). Dans « Créer une visite », en haut, les étapes sur une ligne (19/11,
 * Sam : « le wizard en mode horizontal », la barre de la maquette A) — avant la visite (1 le magasin, 2 la visite,
 * 3 le dossier, 4 l'envoi), pendant (la tablette), après (5 le rapport, 6 les corrections) ; sous chacune, ce qui a
 * été choisi ; une étape faite se rouvre d'un clic. Dessous, l'étape en cours ; à droite, la fiche de la visite se
 * remplit à chaque choix : qui reçoit quoi, l'ordre du jour tel qu'il partira, la suite. Chaque visite qui attend
 * quelque chose du bureau a sa ligne dans « À traiter » (dossier à finir, sur la tablette, rapport à adapter, corrections) ;
 * ouverte, elle prend sa place dans la barre ; les visites non signées ont leur vue, pour les effacer. Mêmes routes qu'avant : /suivi/tableau, POST /visites,
 * PUT /visites/{id}, DELETE /visites/{id}, /suivi/preparation, /suivi/rapport, PUT /plans/{id}. */
const ETAPES = [['magasin', 'Le magasin', 'avant'], ['visite', 'La visite', 'avant'], ['dossier', 'Le dossier', 'avant'], ['envoi', 'L’envoi', 'avant'],
  ['tablette', 'La visite sur place', 'pendant'], ['rapport', 'Le rapport', 'apres'], ['corrections', 'Les corrections', 'apres']];
const NUMERO = { magasin: 1, visite: 2, dossier: 3, envoi: 4, tablette: null, rapport: 5, corrections: 6 };
const typeSous = t => t ? t.duree + ' min · ' + (t.dynamique === 'plans' ? 'checklist : les plans ouverts' : t.dynamique === 'ko' ? 'checklist : les non-conformes de la dernière visite' : 'checklist de ' + pl(t.points, 'point')) + (t.mode === 'visio' ? ' · en visio' : t.mode === 'au_choix' ? ' · au choix' : '') : '';

/* Le mode d'une visite (sur place ou visio) : celui du type, ou le choix du bureau si le type est « au choix ». Une visio est toujours annoncée ;
 * une inopinée est sur place. Même objet pour la création et pour la modification (sv.pas.mode). */
function modeVals(t, choix, lien, maj){
  const fixe = t && (t.mode === 'visio' || t.mode === 'sur_place') ? t.mode : null;
  const on = fixe || (choix === 'visio' ? 'visio' : 'sur_place');
  return { fixe, on, choisirSurPlace: () => maj({ mode: 'sur_place' }), choisirVisio: () => maj({ mode: 'visio', annoncee: true }), lien: lien || '', setLien: e => maj({ lien: e.target.value }),
    sous: on === 'visio' ? 'Le lien part dans l’ordre du jour et l’invitation.' : '' };
}
const lienEnvoye = (on, lien) => on === 'visio' ? String(lien || '').trim() : '';

export function valsSvTableau(app, common){
  const S = app.state;
  const path = '/suivi/tableau?consultant=&semaine=0';
  charge(app, 'svT', path, false);
  const d = lu(app, 'svT', path);
  const sv = { msg: S.svMsg || null, chargement: !d, indispo: d && d.error ? 'Les visites ne se lisent pas : ' + d.error : null };
  sv.apercu = S.svApercu || null; sv.fermerApercu = () => app.setState({ svApercu: null });
  common.sv = sv;
  if (!d || d.error) { return; }
  const shops = d.franchises || []; const types = (d.types || []).filter(t => t.actif !== false);
  const shopDe = id => shops.find(f => String(f.id) === String(id)) || null;
  const consNom = id => ((d.consultants || []).find(c => c.id === id) || {}).nom || '';
  // Les visites qui attendent le bureau (17/12/2026, maquette docs/maquettes/visites-visuel) : le tableau « À traiter », par étape
  // (rapports, corrections, dossiers, tablette), la plus pressée en haut de chaque groupe. Seule la couleur du texte dit l'urgence.
  const corrPar = {}; (d.corrections || []).forEach(p => { (corrPar[p.shop] = corrPar[p.shop] || []).push(p); });
  const jour = d.aujourdhui || auj();
  const ecart = j => Math.round((new Date(String(j).slice(0, 10) + 'T12:00:00') - new Date(jour + 'T12:00:00')) / 864e5);
  const leJour = j => ecart(j) === 0 ? 'aujourd’hui' : fmtDJ(j);
  const visiteDe = (nom, le, h) => (nom || 'Visite') + (le ? ' · ' + leJour(le) + (h && ecart(le) >= 0 ? ' ' + h : '') : '');
  const avantLe = lim => 'avant ' + (ecart(lim) === 0 ? String(lim).slice(11, 16) + ' aujourd’hui' : fmtDH(lim));
  const quandVisite = le => { const n = ecart(le); return n === 0 ? 'visite aujourd’hui' : n === 1 ? 'visite demain' : n > 1 ? 'visite dans ' + n + ' j' : 'visite passée'; };
  const feuDe = (shop, feu) => feu || ((shopDe(shop) || {}).feu) || '';
  const attente = [];
  d.cartes.adapter.forEach(c => { const urgent = !!(c.delai && (c.delai.depasse || c.delai.resteH < 12));
    attente.push({ id: c.id, court: c.court, quoi: 'rapport à adapter', urgent, pas: 'rapport', groupe: 'Rapports à adapter', feu: feuDe(c.shop, c.feu), visite: visiteDe(c.typeNom, c.le), consultant: c.consultantNom || consNom(c.consultant),
      etat: 'rapport à adapter', etatCls: '', ech: c.delai ? (c.delai.depasse ? 'délai dépassé' : avantLe(c.delai.limite)) : '—', echCls: urgent ? 'ko' : 'mu', action: 'Adapter le rapport' }); });
  Object.keys(corrPar).forEach(shop => { const l = corrPar[shop]; const p0 = l.find(p => p.visite_id); if (!p0) { return; } const urgent = l.some(p => p.horsDelai); const f = shopDe(shop);
    attente.push({ id: p0.visite_id, court: l[0].court, quoi: pl(l.length, 'correction'), urgent, pas: 'corrections', groupe: 'Corrections à valider', feu: feuDe(shop), visite: visiteDe(p0.visiteType, p0.visiteLe), consultant: f ? f.responsable || '' : '',
      etat: pl(l.length, 'correction') + ' à valider', etatCls: '', ech: urgent ? 'hors délai' : '—', echCls: urgent ? 'ko' : 'mu', action: 'Valider les corrections' }); });
  d.cartes.preparer.forEach(c => attente.push({ id: c.id, court: c.court, quoi: c.prepRetard ? 'dossier en retard' : 'dossier à finir', urgent: !!c.prepRetard, pas: 'dossier', groupe: 'Dossiers à préparer', feu: feuDe(c.shop, c.feu),
    visite: visiteDe(c.typeNom, c.le, c.h), consultant: c.consultantNom || consNom(c.consultant), etat: c.prepRetard ? 'dossier en retard' : 'dossier à finir', etatCls: c.prepRetard ? 'ko' : '',
    ech: quandVisite(c.le), echCls: c.prepRetard ? 'ko' : 'mu', action: 'Finir le dossier' }));
  d.cartes.tablette.filter(c => c.nonFaite || c.statut === 'en_cours').forEach(c => { const n = -ecart(c.le);
    attente.push({ id: c.id, court: c.court, quoi: c.statut === 'en_cours' ? 'en visite' : 'pas encore faite', urgent: !!c.nonFaite, pas: 'tablette', groupe: 'Sur la tablette', feu: feuDe(c.shop, c.feu),
      visite: visiteDe(c.typeNom, c.le, c.h), consultant: c.consultantNom || consNom(c.consultant), etat: c.statut === 'en_cours' ? 'en visite' : 'pas encore faite', etatCls: c.statut === 'en_cours' ? 'ok' : 'ko',
      ech: c.nonFaite ? (n > 1 ? 'prévue il y a ' + n + ' j' : 'prévue hier') : '—', echCls: c.nonFaite ? 'ko' : 'mu', action: 'Ouvrir' }); });
  const vus = {}; const tabs = attente.filter(a => { const k = String(a.id); if (vus[k]) { return false; } vus[k] = true; return true; });
  const VUES = ['traiter', 'nouvelle', 'points', 'nonSignees', 'types', 'controles'];
  const sel = S.svSel && (VUES.includes(S.svSel.kind) || tabs.some(t => String(t.id) === String(S.svSel.id)) || S.svSel.garde) ? S.svSel : { kind: 'traiter' };
  const N = S.svNouv || {};
  // Une visite ouverte reste ouverte, même quand elle change d'étape et quitte la liste de ce qui attend.
  const ouvrir = (s, pas) => app.setState({ svSel: s.kind === 'visite' ? Object.assign({ garde: true }, s) : s, svPas: pas || null, svPrepF: null, svRapF: null, svVisF: null, svRep: null });
  // La barre (17/12/2026) : un sélecteur segmenté, sur une ligne. « À traiter » d'abord ; une visite ouverte et une création en
  // cours y prennent leur place ; puis les vues du bureau. « + Créer une visite » est un bouton à droite.
  const pts = d.points || [];
  const nRetard = pts.filter(q => q.retard > 0).length;
  const ns = d.nonSignees || [];
  const nsPassees = ns.filter(v => v.groupe === 'passee').length;
  sv.seg = [{ nom: 'À traiter', n: tabs.length, ko: tabs.some(t => t.urgent), on: sel.kind === 'traiter', ouvrir: () => ouvrir({ kind: 'traiter' }) }];
  if (N.shop) { const nf2 = shopDe(N.shop); sv.seg.push({ nom: 'Nouvelle visite' + (nf2 ? ' · ' + nf2.court : ''), on: sel.kind === 'nouvelle', ouvrir: () => ouvrir({ kind: 'nouvelle' }) }); }
  if (sel.kind === 'visite') {
    const ET = { preparer: 'dossier à finir', tablette: 'sur la tablette', adapter: 'rapport à adapter', envoye: 'rapport envoyé' };
    const t = tabs.find(y => String(y.id) === String(sel.id));
    let c = null, et = '';
    Object.keys(d.cartes).forEach(k => { const x = d.cartes[k].find(y => String(y.id) === String(sel.id)); if (x && !c) { c = x; et = k; } });
    const v = (d.nonSignees || []).find(y => String(y.id) === String(sel.id));
    const court = t ? t.court : c ? c.court : v ? v.court : 'Visite';
    const quoi = t ? t.quoi : c ? ET[et] : v ? 'non signée · ' + fmtDJ(v.le) : '';
    sv.seg.push({ nom: court + (quoi ? ' · ' + quoi : ''), on: true, ouvrir: () => {}, fermer: () => ouvrir({ kind: 'traiter' }) });
    sv.titre = court; sv.chapo = '';   // le temps de lire la visite (visiteVals les remplace)
  }
  sv.seg.push({ nom: 'Points décidés', n: pts.length, ko: nRetard > 0, titre: nRetard ? nRetard + ' en retard' : '', on: sel.kind === 'points', ouvrir: () => ouvrir({ kind: 'points' }) });
  // Les visites non signées (19/11/2026) : de quoi effacer une visite sans la chercher.
  sv.seg.push({ nom: 'Non signées', n: ns.length, ko: nsPassees > 0, titre: nsPassees ? nsPassees + ' passée' + (nsPassees > 1 ? 's' : '') : '', on: sel.kind === 'nonSignees', ouvrir: () => ouvrir({ kind: 'nonSignees' }) });
  // Les types de visite (09/12/2026) et les contrôles (10/12/2026, lot 2).
  sv.seg.push({ nom: 'Types de visite', on: sel.kind === 'types', ouvrir: () => ouvrir({ kind: 'types' }) });
  sv.seg.push({ nom: 'Contrôles', on: sel.kind === 'controles', ouvrir: () => ouvrir({ kind: 'controles' }) });
  sv.creer = { on: sel.kind === 'nouvelle' && !N.shop, ouvrir: () => app.setState({ svSel: { kind: 'nouvelle' }, svNouv: null, svPas: null }) };
  sv.relire = () => { charge(app, 'svT', path, true); if (sel.kind === 'types' || sel.kind === 'controles') { charge(app, 'svCadre', CADRE, true); charge(app, 'svCtrl', CTRL, true); } if (S.svPrep && S.svPrep.path) { charge(app, 'svPrep', S.svPrep.path, true); } if (S.svRap && S.svRap.path) { charge(app, 'svRap', S.svRap.path, true); } };
  sv.lu = d.lu ? 'relu à ' + d.lu.slice(11, 16) : '';
  if (sel.kind === 'points') { pointsDecidesVals(app, sv, d, vid => ouvrir({ kind: 'visite', id: vid }, 'corrections')); }
  else if (sel.kind === 'nonSignees') { nonSigneesVals(app, sv, d, vid => ouvrir({ kind: 'visite', id: vid })); }
  else if (sel.kind === 'types') { typesVals(app, sv); }
  else if (sel.kind === 'controles') { controlesVals(app, sv); }
  else if (sel.kind === 'traiter') { traiterVals(sv, tabs, () => app.setState({ svSel: { kind: 'nouvelle' }, svNouv: null, svPas: null }), t => ouvrir({ kind: 'visite', id: t.id }, t.pas)); }
  else if (sel.kind === 'nouvelle') { nouvelleVals(app, sv, d, { shopDe, types, consNom }); }
  else { visiteVals(app, sv, d, sel.id, { shopDe, types, consNom, corrPar }); }
}

/* L'onglet « Types de visite » (09/12/2026, maquette docs/maquettes/types-visite, écran 1 ; lot 2 le 10/12/2026, maquette
 * docs/maquettes/types-visite/lot2) : à gauche les types, à droite les réglages du type choisi — nom, mode, durée, annonce, rapport
 * automatique, profil, actif — puis son formulaire.
 * GET /visites/cadre ; PUT /visites/cadre { types } avec TOUS les types, sans `checklist`, `taches` ni `formulaire` (le serveur garde
 * les siens ; un type nouveau avec `copieDe` prend ceux de sa source). Une copie éditable vit dans `svTypesF` ; un refus (422)
 * s'affiche tel quel et garde les modifications.
 * Lot 2 : le formulaire d'un type est une checklist TF Buddy « Visite · <type> », chaque contrôle une tâche TF Buddy (« visite
 * seulement » ou « aussi au magasin », lu par GET /visites/controles). L'ordre et les modules se changent à la poignée
 * (glisser-déposer) ou aux flèches ↑ ↓ ; « Ajouter un contrôle » cherche une tâche (GET /visites/taches-tfb) ou crée une tâche de
 * visite ; « + Module ». La liste, par type, vit dans `svFormF` et part entière en un appel, PUT /visites/types/{code}/formulaire,
 * à « Enregistrer le type » (après PUT /visites/cadre). Un refus (424 ; 409 tant que la porte du lot n'a pas conclu) écrit en
 * clair son message et les opérations refusées, et garde la liste.
 * Les réglages d'un contrôle (nom, néerlandais, photo, réponse, score) partent à sa fermeture, PUT /visites/controles/{tache},
 * puis la liste des contrôles est relue. Un type sans formulaire montre ses points d'aujourd'hui, en lecture ; un type
 * dynamique, son texte du lot 1. */
const CADRE = '/visites/cadre';
const CTRL = '/visites/controles';
const REPONSE_LIB = { etat: 'OK / écart / N/A', ouinon: 'oui / non', note: 'note 1 à 5', pct: '% conforme', texte: 'texte', aucune: 'sans réponse' };
const reponseLib = p => {
  const t = p.type || (p.pct ? 'pct' : 'etat');
  if (t === 'nombre') { const m = p.min != null && p.max != null ? nf(p.min, 0) + ' à ' + nf(p.max, 0) : p.min != null ? 'min ' + nf(p.min, 0) : p.max != null ? 'max ' + nf(p.max, 0) : ''; return ['nombre', p.unite || '', m].filter(Boolean).join(' · '); }
  if (t === 'choix' || t === 'multi') { return (t === 'multi' ? 'plusieurs choix' : 'choix') + ' · ' + pl((p.choix || []).length, 'réponse'); }
  return REPONSE_LIB[t] || t;
};
const MODE_LIB = { sur_place: 'sur place', visio: 'visio', au_choix: 'au choix' };
const typeBrut = t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil || '', actif: t.actif !== false, dynamique: t.dynamique || null, annoncee: t.annoncee !== false, mode: t.mode || 'sur_place', rapportAuto: !!t.rapportAuto, formulaireHelpdesk: t.formulaireHelpdesk !== false });
// Les types de réponse (VI_TYPES_REPONSE, consultant/src/visites_questions.php) et les trois photos d'un contrôle.
const REPONSES = [['etat', 'OK / Écart / N/A'], ['ouinon', 'Oui / Non'], ['note', 'Note de 1 à 5'], ['pct', 'Pourcentage'], ['nombre', 'Nombre'], ['choix', 'Choix unique'], ['multi', 'Choix multiples'], ['texte', 'Texte libre'], ['aucune', 'Sans réponse']];
const PHOTOS = [['aucune', 'Aucune'], ['facultative', 'Facultative'], ['obligatoire', 'Obligatoire']];
const SANS_SCORE = r => r === 'aucune' || r === 'texte';
const MAGASIN_AIDE = 'Tâche du magasin : nom et photo se changent dans TF Buddy.';
// La tablette n'exige la photo que des points `photoExigee` : les autres points à photo l'ont facultative.
const photoDuPoint = p => p.photo ? (p.photoExigee ? 'obligatoire' : 'facultative') : 'aucune';
const scoreLib = v => !SANS_SCORE(v.reponse) && v.score ? '×' + (v.poids || 1) : '—';
const norme = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
const num = v => { if (v === '' || v == null) { return null; } const n = Number(String(v).replace(',', '.')); return isFinite(n) ? n : null; };
// Un code de module ([a-z0-9_], 12 caractères au plus), d'après le nom tapé.
const moduleCode = nom => norme(nom).replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 12).replace(/_+$/, '');
// Un contrôle en champs de saisie, d'après ce que lit GET /visites/controles.
const reglageDe = c => ({ nom: c.nom || '', nomNl: c.nomNl || '', photo: c.photo || 'aucune', reponse: c.reponse || 'etat', choix: (c.choix || []).map(x => Object.assign({}, x)),
  min: c.min == null ? '' : String(c.min), max: c.max == null ? '' : String(c.max), unite: c.unite || '', score: !!c.score, poids: c.poids || 1 });
// Le même d'après un point résolu du cadre, tant que la liste des contrôles n'est pas lue.
const reglageDuPoint = p => reglageDe({ nom: p.libelle, nomNl: p.libelle_nl, photo: photoDuPoint(p), reponse: p.type, choix: p.choix, min: p.min, max: p.max, unite: p.unite, score: p.score, poids: p.poids });
// Ce qui part au serveur : nombres lus, choix sans ligne vide ; sans réponse ni texte, ni score ni poids.
const reglageCorps = v => ({ photo: v.photo, reponse: v.reponse,
  choix: v.reponse === 'choix' || v.reponse === 'multi' ? v.choix.filter(c => String(c.fr || '').trim() !== '').map(c => { const o = { fr: String(c.fr).trim() }; if (c.code) { o.code = c.code; } if (String(c.nl || '').trim()) { o.nl = String(c.nl).trim(); } if (c.ko) { o.ko = true; } return o; }) : [],
  min: v.reponse === 'nombre' ? num(v.min) : null, max: v.reponse === 'nombre' ? num(v.max) : null, unite: v.reponse === 'nombre' && String(v.unite || '').trim() ? String(v.unite).trim() : null,
  score: !SANS_SCORE(v.reponse) && !!v.score, poids: SANS_SCORE(v.reponse) ? 1 : (Number(v.poids) || 1) });
// Ce qui a changé dans un contrôle ouvert, pour PUT /visites/controles/{tache} (un champ absent garde sa valeur). Une tâche du magasin
// n'envoie ni nom ni néerlandais (ils se changent dans TF Buddy) ; sa photo, seulement entre aucune et facultative.
function reglageEcart(avant, apres, magasin){
  const a = reglageCorps(avant), b = reglageCorps(apres), o = {};
  Object.keys(b).forEach(k => { if (JSON.stringify(a[k]) !== JSON.stringify(b[k])) { o[k] = b[k]; } });
  if ('score' in o || 'poids' in o) { o.score = b.score; o.poids = b.poids; }
  if (magasin) { return o; }
  if (apres.nom.trim() && apres.nom.trim() !== avant.nom.trim()) { o.nom = apres.nom.trim(); }
  if (apres.nomNl.trim() !== avant.nomNl.trim()) { o.nomNl = apres.nomNl.trim(); }
  return o;
}
// Un refus du serveur : son message et, en clair, les opérations que TF Buddy a refusées.
const refusDe = (r, defaut) => ({ txt: (r && r.error) || defaut, ops: (r && Array.isArray(r.operations) ? r.operations : []).filter(o => o && o.ok === false).map(o => (o.quoi ? o.quoi + ' : ' : '') + (o.erreur || 'HTTP ' + o.code)) });
// Les contrôles lus (GET /visites/controles), par tâche.
const ctrlParDe = ctrl => { const o = {}; (ctrl && Array.isArray(ctrl.controles) ? ctrl.controles : []).forEach(c => { o[c.tache] = c; }); return o; };
// Les noms des modules : ceux que rend le serveur (moduleNom), sinon ceux des checklists du cadre.
function modulesNoms(cadre, ctrl){
  const n = {};
  (ctrl && Array.isArray(ctrl.controles) ? ctrl.controles : []).forEach(c => { if (c.module && c.moduleNom && !n[c.module]) { n[c.module] = c.moduleNom; } });
  (cadre && Array.isArray(cadre.types) ? cadre.types : []).forEach(t => (t.checklist || []).forEach(m => { if (m.id && m.nom && !n[m.id]) { n[m.id] = m.nom; } }));
  return n;
}

/* Un contrôle ouvert (un seul à la fois), dans un type ou dans l'onglet Contrôles : `svCtrlEd` = {cle, tache, magasin, photoRequise,
 * avant, v, err, busy} pour une tâche TF Buddy ; {cle, code} pour une tâche nouvelle d'un formulaire (ses réglages vivent dans sa
 * ligne et partent avec le formulaire). Fermer une tâche TF Buddy envoie ce qui a changé, puis relit les contrôles et le cadre ;
 * refusé, le contrôle reste ouvert avec le refus. */
const brouillonTache = (tache, c, p) => { const v = c ? reglageDe(c) : p ? reglageDuPoint(p) : reglageDe({});
  return { cle: 't' + tache, tache, magasin: !!(c && c.magasin), photoRequise: !!(c && c.photoRequise), avant: v, v: Object.assign({}, v, { choix: v.choix.map(x => Object.assign({}, x)) }), err: null, busy: false }; };
function ctrlFermer(app){
  const E = app.state.svCtrlEd;
  if (!E) { return Promise.resolve(true); }
  if (!E.tache) { app.setState({ svCtrlEd: null }); return Promise.resolve(true); }
  if (E.busy) { return Promise.resolve(false); }
  const corps = reglageEcart(E.avant, E.v, E.magasin);
  if (!Object.keys(corps).length) { app.setState({ svCtrlEd: null }); return Promise.resolve(true); }
  app.setState({ svCtrlEd: Object.assign({}, E, { busy: true, err: null }) });
  return app.api('PUT', CTRL + '/' + encodeURIComponent(E.tache), corps).then(r => {
    if (!r || r.ok === false) {
      const cur = app.state.svCtrlEd;
      if (cur && cur.cle === E.cle) { app.setState({ svCtrlEd: Object.assign({}, cur, { busy: false, err: refusDe(r, 'Le contrôle ne s’enregistre pas : le serveur ne répond pas.') }) }); }
      return false;
    }
    app.setState({ svCtrlEd: null });
    message(app, 'Contrôle enregistré');
    charge(app, 'svCtrl', CTRL, true); charge(app, 'svCadre', CADRE, true);
    return true;
  });
}
function ctrlOuvrir(app, cle, brouillon){
  const E = app.state.svCtrlEd;
  if (E && E.cle === cle) { ctrlFermer(app); return; }
  ctrlFermer(app).then(ok => { if (ok) { app.setState({ svCtrlEd: brouillon() }); } });
}
// Change le brouillon du contrôle ouvert (un objet, ou une fonction de ses valeurs).
const majEdDe = app => patch => { const E = app.state.svCtrlEd; if (!E || !E.v) { return; } const p = typeof patch === 'function' ? patch(E.v) : patch; app.setState({ svCtrlEd: Object.assign({}, E, { v: Object.assign({}, E.v, p) }) }); };

/* Les champs d'un contrôle ouvert. o : nom ('edit' | 'gris' | null), nomAide (sous le nom), nlOff (néerlandais grisé), magasin,
 * photoRequise, modules et setModule (création), aide, err {txt, ops}, busy, actions [{nom, fn, prim}]. */
function editeurVals(v, set, o){
  const magasin = !!o.magasin;
  const choixMaj = (i, p) => set(cur => ({ choix: cur.choix.map((y, j) => j === i ? Object.assign({}, y, typeof p === 'function' ? p(y) : p) : y) }));
  return {
    nom: o.nom ? { v: v.nom, off: o.nom === 'gris', aide: o.nomAide || '', set: e => set({ nom: e.target.value }) } : null,
    nl: v.nomNl, nlOff: magasin || !!o.nlOff, setNl: e => set({ nomNl: e.target.value }),
    // Une tâche de visite : le cockpit décide de sa photo requise, tout se choisit. Une tâche du magasin : la photo requise est celle
    // de TF Buddy — qui la demande ne descend pas sous « obligatoire », qui ne la demande pas n'y monte pas.
    photos: PHOTOS.map(([c, nom]) => ({ nom, on: v.photo === c, fn: () => set({ photo: c }),
      off: !magasin ? '' : o.photoRequise ? (c !== 'obligatoire' ? 'La tâche TF Buddy demande la photo' : '') : (c === 'obligatoire' ? MAGASIN_AIDE : '') })),
    reponses: REPONSES.map(([c, nom]) => ({ v: c, nom, on: v.reponse === c })),
    setReponse: e => { const r = e.target.value; set(cur => SANS_SCORE(r) ? { reponse: r, score: false, poids: 1 } : { reponse: r, score: SANS_SCORE(cur.reponse) ? true : cur.score }); },
    nombre: v.reponse === 'nombre' ? { unite: v.unite, min: v.min, max: v.max, setUnite: e => set({ unite: e.target.value }), setMin: e => set({ min: e.target.value }), setMax: e => set({ max: e.target.value }) } : null,
    choix: v.reponse === 'choix' || v.reponse === 'multi' ? { plein: v.choix.length >= 12, ajouter: () => set(cur => ({ choix: cur.choix.concat([{ fr: '' }]) })),
      lignes: v.choix.map((c, i) => ({ fr: c.fr || '', nl: c.nl || '', ko: !!c.ko, setFr: e => choixMaj(i, { fr: e.target.value }), setNl: e => choixMaj(i, { nl: e.target.value }),
        basculeKo: () => choixMaj(i, y => ({ ko: !y.ko })), retirer: () => set(cur => ({ choix: cur.choix.filter((y, j) => j !== i) })) })) } : null,
    scoreOff: SANS_SCORE(v.reponse),
    scores: SANS_SCORE(v.reponse) ? [{ v: '0', nom: '—', on: true }] : [['1', '×1'], ['2', '×2'], ['3', '×3'], ['0', 'ne compte pas']].map(([c, nom]) => ({ v: c, nom, on: v.score ? String(v.poids || 1) === c : c === '0' })),
    setScore: e => set(e.target.value === '0' ? { score: false } : { score: true, poids: Number(e.target.value) }),
    modules: o.modules || null, setModule: o.setModule || null,
    aide: o.aide || '', err: o.err || null, busy: !!o.busy, actions: o.actions || []
  };
}
// Les champs d'une tâche TF Buddy ouverte (`svCtrlEd`), avec ses actions.
function edTacheVals(app, E, plus){
  return editeurVals(E.v, majEdDe(app), { nom: E.magasin ? 'gris' : 'edit', magasin: E.magasin, photoRequise: E.photoRequise, err: E.err, busy: E.busy,
    aide: E.magasin ? MAGASIN_AIDE : 'Le nom, la photo et le néerlandais sont ceux de la tâche TF Buddy n° ' + E.tache + ' : les changer ici les change chez TF Buddy.',
    actions: [{ nom: E.busy ? 'Enregistrement…' : 'Fermer', fn: () => ctrlFermer(app) }].concat(plus || []) });
}

/* Une ligne de contrôle à l'écran (17/12/2026, maquette docs/maquettes/checklists-visuel) : la valeur habituelle en gris (pas de photo
 * « — », « OK / écart / N/A », « sans réponse », « ×1 », « — »), l'exception en noir ; sous le nom, « aussi au magasin » ou « introuvable ». */
const cellules = (v, magasin, introuvable) => {
  const score = v ? scoreLib(v) : '';
  return { photo: !v ? '' : v.photo === 'aucune' ? '—' : v.photo, photoMu: !v || v.photo === 'aucune',
    reponse: v ? reponseLib({ type: v.reponse, unite: v.unite, min: num(v.min), max: num(v.max), choix: v.choix }) : '', reponseMu: !v || v.reponse === 'etat' || v.reponse === 'aucune',
    score, scoreMu: score === '×1' || score === '—', sous: introuvable ? 'introuvable chez TF Buddy' : magasin ? 'aussi au magasin' : '' };
};

/* La barre « Contrôles » d'un type ou de l'assistant : + Tâche, + Checklist TF Buddy, + Module, un seul ajout ouvert à la fois (le même
 * bouton le referme), dans son panneau au-dessus de la liste ; un module se replie (`svTyPlie`[code]), « + ici » ouvre l'ajout d'une
 * tâche dans ce module. États : `svTyAj` = {code, quoi: 'tache', module?}, `svTyCl` (la checklist), `svTyMod` (le module). o = {F
 * (modules, lignes à l'écran), nomMod, sous (le compte de la barre), recherche: {ctrlPar, ajouter(t, m), creer(q, m)}, checklist()
 * (les valeurs du panneau de la checklist), moduleAjouter(code, nom)}. Rend {barre, panneau, groupe(m) → {plie, basculer, ici}}. */
function ajoutUi(app, code, o){
  const S = app.state;
  const aj = S.svTyAj && S.svTyAj.code === code ? S.svTyAj : null;
  const mo = S.svTyMod && S.svTyMod.code === code ? S.svTyMod : null;
  const on = mo ? 'module' : S.svTyCl && S.svTyCl.code === code ? 'checklist' : aj ? 'tache' : null;
  const fermer = () => app.setState({ svTyAj: null, svTyCl: null, svTyMod: null });
  const ouvrir = quoi => () => {
    if (on === quoi && !(quoi === 'tache' && aj && aj.module)) { fermer(); return; }
    app.setState({ svTyAj: quoi === 'tache' ? { code, quoi } : null, svTyCl: quoi === 'checklist' ? { code, q: '', ouverte: null, coches: {}, module: null } : null,
      svTyMod: quoi === 'module' ? { code, nom: '' } : null });
  };
  const plies = () => Object.assign({}, (app.state.svTyPlie || {})[code] || {});
  const poserPlies = p => app.setState({ svTyPlie: Object.assign({}, app.state.svTyPlie || {}, { [code]: p }) });
  const deplier = m => { const p = plies(); if (p[m]) { delete p[m]; poserPlies(p); } };
  const groupe = m => ({ plie: !!(((S.svTyPlie || {})[code] || {})[m]),
    basculer: () => { const p = plies(); if (p[m]) { delete p[m]; } else { p[m] = true; } poserPlies(p); },
    ici: () => app.setState({ svTyAj: { code, quoi: 'tache', module: m }, svTyCl: null, svTyMod: null }) });
  let panneau = null;
  if (on === 'module') {
    panneau = { quoi: 'module', titre: 'Nouveau module', fermer, module: { nom: mo.nom, setNom: e => app.setState({ svTyMod: { code, nom: e.target.value } }),
      ajouter: () => { const nom = String((app.state.svTyMod || {}).nom || '').trim(), c = moduleCode(nom); if (!c) { return; } o.moduleAjouter(c, nom); app.setState({ svTyMod: null }); } } };
  } else if (on === 'checklist') {
    panneau = { quoi: 'checklist', titre: 'Ajouter une checklist TF Buddy', fermer, checklist: o.checklist() };
  } else if (on === 'tache') {
    const m = aj.module && o.F.modules.includes(aj.module) ? aj.module : null;
    const R = o.recherche;
    panneau = { quoi: 'tache', titre: m ? 'Ajouter une tâche dans « ' + o.nomMod(m) + ' »' : 'Ajouter une tâche', fermer,
      recherche: tachesRecherche(app, code, o.F, { nomMod: o.nomMod, ctrlPar: R.ctrlPar, module: m,
        ajouter: (t, mm) => { deplier(mm); R.ajouter(t, mm); }, creer: (q, mm) => { deplier(mm); R.creer(q, mm); } }) };
  }
  return { barre: { titre: 'Contrôles', sous: o.sous, on, tache: ouvrir('tache'), checklist: ouvrir('checklist'), module: ouvrir('module') }, panneau, groupe };
}

/* Le formulaire d'un type, éditable : {modules: [code…], noms: {code: nom tapé}, lignes: [{k, tache|null, module, nom, nouvelle|null}]},
 * les lignes rangées module par module, dans l'ordre des modules. */
const formInitial = t => {
  const lignes = (t && Array.isArray(t.formulaire) ? t.formulaire : []).map(l => ({ k: 't' + l.tache, tache: l.tache, module: l.module, nom: l.nom || '', nouvelle: null }));
  const modules = []; lignes.forEach(l => { if (!modules.includes(l.module)) { modules.push(l.module); } });
  return { modules, noms: {}, lignes };
};
const formOrdonne = f => {
  const mods = f.modules.slice(); f.lignes.forEach(l => { if (!mods.includes(l.module)) { mods.push(l.module); } });
  const lignes = f.lignes.map((l, i) => [l, i]).sort((a, b) => (mods.indexOf(a[0].module) - mods.indexOf(b[0].module)) || (a[1] - b[1])).map(x => x[0]);
  return Object.assign({}, f, { modules: mods, lignes });
};
const formEmpreinte = f => JSON.stringify(formOrdonne(f).lignes.map(l => [l.tache, l.module, l.nouvelle]));
// Monter / descendre d'un cran ; au bord de son module, le contrôle passe au module voisin.
function formDeplacer(f0, k, sens){
  const f = formOrdonne(f0), L = f.lignes.slice(), i = L.findIndex(l => l.k === k);
  if (i < 0) { return f; }
  const l = L[i], mi = f.modules.indexOf(l.module), j = i + sens, voisin = L[j];
  if (voisin && voisin.module === l.module) { L[i] = voisin; L[j] = l; return Object.assign({}, f, { lignes: L }); }
  const m = f.modules[mi + sens];
  if (!m) { return f; }
  L[i] = Object.assign({}, l, { module: m });
  return formOrdonne(Object.assign({}, f, { lignes: L }));
}
// Lâché sur un contrôle : il prend sa place et son module ; lâché sur un module : il en devient le premier.
function formDeposer(f0, k, cible, module){
  const f = formOrdonne(f0), l = f.lignes.find(x => x.k === k);
  if (!l) { return f; }
  const L = f.lignes.filter(x => x.k !== k);
  let i = cible ? L.findIndex(x => x.k === cible) : L.findIndex(x => x.module === module);
  if (i < 0) { i = L.length; }
  L.splice(i, 0, Object.assign({}, l, { module }));
  return formOrdonne(Object.assign({}, f, { lignes: L }));
}
// Un module créé à l'écran part avec son nom tapé (`moduleNom`, accents compris) : TF Buddy nomme sa sous-catégorie ainsi.
const formCorps = f => formOrdonne(f).lignes.map(l => Object.assign({ tache: l.tache || null, module: l.module }, f.noms[l.module] ? { moduleNom: f.noms[l.module] } : {},
  { nouvelle: l.nouvelle ? Object.assign({ nom: l.nouvelle.nom.trim(), nomNl: l.nouvelle.nomNl.trim() || null }, reglageCorps(l.nouvelle)) : null }));

function typesVals(app, sv){
  const S = app.state;
  charge(app, 'svCadre', CADRE, false);
  charge(app, 'svCtrl', CTRL, false);
  const d = lu(app, 'svCadre', CADRE);
  sv.titre = 'Types de visite';
  sv.chapo = 'Chaque type porte son mode, sa durée et ses contrôles. Le changer ne touche que les visites créées ensuite.';
  if (!d) { sv.types = { chargement: 'Lecture des types de visite…' }; return; }
  if (d.error || !d.types) { sv.types = { indispo: 'Les types de visite ne se lisent pas : ' + (d.error || 'réponse vide') }; return; }
  // Sans copie éditable, la liste est celle du cadre lu ; `svTyChoix` y garde le type choisi (posé par l'assistant après l'écriture).
  const F = S.svTypesF || { choisi: S.svTyChoix || (d.types.length ? d.types[0].code : ''), types: d.types.map(typeBrut) };
  const maj = patch => app.setState({ svTypesF: Object.assign({}, F, patch), svTyChoix: null });
  // Pendant l'écriture de l'assistant, la liste ne le quitte pas (ni choisir, ni dupliquer, ni ouvrir un autre assistant).
  const ecrit = () => !!(app.state.svAssistant && app.state.svAssistant.busy);
  const majType = (code, patch) => maj({ types: F.types.map(t => t.code === code ? Object.assign({}, t, patch) : t) });
  const stocke = code => d.types.find(t => t.code === code) || null;
  // Les contrôles d'un type : les siens, ou ceux de sa source quand c'est une copie encore non enregistrée.
  const sourceDe = t => stocke(t.code) || (t.copieDe ? stocke(t.copieDe) : null);
  const nbDe = t => { const s0 = sourceDe(t); return s0 ? s0.points : 0; };
  const cur = F.types.find(t => t.code === F.choisi) || F.types[0] || null;
  const busy = !!S.svTypesBusy;
  const nouveauCode = () => { let c = 't' + Date.now().toString(36); while (F.types.some(t => t.code === c)) { c += 'x'; } return c.slice(0, 20); };
  // Ouvrir l'assistant ferme d'abord le contrôle ouvert du type, comme le formulaire le fait (ses réglages partent, PUT /visites/controles) ;
  // refusé, le contrôle reste ouvert avec le refus et l'assistant ne s'ouvre pas.
  // Sur un type existant, l'assistant part du type tel qu'il est à l'écran : ses réglages (`svTypesF`) et son formulaire (`svFormF`) non
  // enregistrés, lus au moment d'ouvrir ; ils partent avec son écriture.
  const ouvrirAssistant = code => ecrit() ? null : ctrlFermer(app).then(ok => { if (!ok) { return; }
    const s0 = code ? stocke(code) : null;
    const edite = code ? (((app.state.svTypesF || {}).types || []).find(t => t.code === code) || null) : null;
    const form = s0 ? formOrdonne((app.state.svFormF || {})[code] || formInitial(s0)) : null;
    assistantOuvrir(app, d, code, { nouveauCode, edite, form }); });
  // L'assistant (10/12/2026, maquettes types-visite/assistant) : il prend la place du type ouvert. Sur un type nouveau, la liste montre
  // un brouillon grisé ; rien n'est enregistré, « Annuler » ou choisir un autre type le fait disparaître.
  const As = S.svAssistant || null;
  const choisi = As ? As.code : cur ? cur.code : '';
  const liste = F.types.map(t => ({ code: t.code, nom: t.nom, mode: MODE_LIB[t.mode] || t.mode, duree: t.duree,
    controles: t.dynamique === 'plans' ? 'plans ouverts' : t.dynamique === 'ko' ? 'non-conformes' : String(nbDe(t)), dynamique: !!t.dynamique,
    actif: t.actif, on: t.code === choisi, choisir: () => { if (ecrit()) { return; } app.setState({ svAssistant: null, svTyMod: null }); maj({ choisi: t.code }); } }));
  // Un type nouveau que le cadre a déjà enregistré (« Écrire » refusé ensuite) est dans la liste : plus de brouillon.
  if (As && !As.existant && !F.types.some(t => t.code === As.code)) {
    liste.push({ code: As.code, nom: As.type.nom.trim() || 'Nouveau type', mode: MODE_LIB[As.type.mode] || As.type.mode, duree: As.type.duree, controles: 'brouillon',
      dynamique: false, actif: true, on: true, brouillon: true, choisir: null });
  }
  const src = cur ? sourceDe(cur) : null;
  const controles = [];
  (src && Array.isArray(src.checklist) ? src.checklist : []).forEach(m => (m.points || []).forEach(p => controles.push({ module: m.nom || m.id, libelle: p.libelle, photo: photoDuPoint(p), reponse: reponseLib(p), sansReponse: p.type === 'aucune' })));
  const profils = [{ v: '', nom: 'Tous les profils', on: !cur || !cur.profil }].concat((d.profils || []).map(p => ({ v: p.code, nom: p.nom, on: !!cur && cur.profil === p.code })));
  // Le formulaire TF Buddy du type choisi : éditable s'il est écrit (lot 2), en lecture sinon.
  const stoc = cur ? stocke(cur.code) : null;
  const editable = !!(cur && !cur.dynamique && stoc && !stoc.dynamique && Array.isArray(stoc.formulaire) && stoc.formulaire.length);
  // Pendant l'assistant, le type ouvert n'est pas à l'écran : son formulaire n'est pas calculé (ni ses lectures).
  const formulaire = editable && !As ? formulaireVals(app, cur, stoc, d) : null;
  const sale = code => { const f = (app.state.svFormF || {})[code], s0 = stocke(code); return !!f && !!s0 && formEmpreinte(f) !== formEmpreinte(formInitial(s0)); };
  const enregistrer = () => {
    if (app.state.svTypesBusy || (formulaire && formulaire.vide)) { return; }
    app.setState({ svTypesBusy: true, svTypesErr: null, svFormErr: null });
    const code = cur ? cur.code : '';
    // Le contrôle ouvert se ferme d'abord (ses réglages partent) ; refusé, rien d'autre ne part.
    ctrlFermer(app).then(okEd => {
      if (!okEd) { app.setState({ svTypesBusy: false }); return; }
      // Tous les types, sans `checklist`, `taches` ni `formulaire` ; `copieDe` seulement pour un type nouveau.
      const corps = F.types.map(t => { const o = Object.assign({}, t); if (stocke(t.code)) { delete o.copieDe; } return o; });
      const relire = () => { charge(app, 'svCadre', CADRE, true); charge(app, 'svCtrl', CTRL, true); relireTableau(app); };
      app.api('PUT', CADRE, { types: corps }).then(r => {
        if (!r || r.error) { app.setState({ svTypesBusy: false, svTypesErr: (r && r.error) || 'Le type ne s’enregistre pas : le serveur ne répond pas.' }); return; }
        app.setState({ svTypesF: null });
        if (!code || !sale(code)) { app.setState({ svTypesBusy: false }); message(app, 'Type enregistré'); relire(); return; }
        // Le formulaire, en un appel avec la liste entière : TF Buddy l'écrit, le relit, et le type ne change que si l'ordre relu est le bon.
        app.api('PUT', '/visites/types/' + encodeURIComponent(code) + '/formulaire', { controles: formCorps(app.state.svFormF[code]) }).then(r2 => {
          if (!r2 || r2.ok === false) {
            app.setState({ svTypesBusy: false, svFormErr: Object.assign({ code }, refusDe(r2, 'Le formulaire ne s’écrit pas dans TF Buddy : le serveur ne répond pas.')) });
            relire(); return;
          }
          const reste = Object.assign({}, app.state.svFormF || {}); delete reste[code];
          app.setState({ svTypesBusy: false, svFormF: reste, svFormErr: null });
          message(app, 'Type enregistré, formulaire écrit dans TF Buddy');
          relire();
        });
      });
    });
  };
  sv.types = {
    liste, busy, erreur: S.svTypesErr || null, profils, setProfil: e => cur && majType(cur.code, { profil: e.target.value }),
    edite: cur ? { code: cur.code, nom: cur.nom, mode: cur.mode, duree: cur.duree, annoncee: cur.annoncee, rapportAuto: cur.rapportAuto, actif: cur.actif, dynamique: cur.dynamique,
      // Le formulaire du helpdesk sur la page du lien d'une visio (18/12/2026) : sans objet sur place.
      formulaireHelpdesk: cur.formulaireHelpdesk !== false, helpdeskOff: cur.mode === 'sur_place' ? 'Visio seulement' : '',
      helpdeskOui: () => majType(cur.code, { formulaireHelpdesk: true }), helpdeskNon: () => majType(cur.code, { formulaireHelpdesk: false }),
      nouveau: !stocke(cur.code),
      // « Assistant du type » : un type enregistré, à liste fixe (un type dynamique n'a pas d'assistant).
      assistant: stoc && !cur.dynamique && !stoc.dynamique ? () => ouvrirAssistant(cur.code) : null,
      setNom: e => majType(cur.code, { nom: e.target.value }),
      setMode: m => () => majType(cur.code, m === 'visio' ? { mode: m, annoncee: true } : { mode: m }),
      // Une durée vidée ou hors de 15 à 480 min ne part jamais : le champ reprend la dernière valeur valable.
      dureeAide: '15 à 480 min',
      setDuree: e => { const n = e.target.value === '' ? NaN : Number(e.target.value); if (!Number.isInteger(n) || n < 15 || n > 480) { e.target.value = cur.duree; return; } majType(cur.code, { duree: n }); },
      annoncer: () => majType(cur.code, { annoncee: true }), inopiner: () => majType(cur.code, { annoncee: false }), inopineeOff: cur.mode === 'visio' ? 'Une visio est toujours annoncée' : '',
      auto: () => majType(cur.code, { rapportAuto: true }), manuel: () => majType(cur.code, { rapportAuto: false }) } : null,
    controles, dynamique: !cur || !cur.dynamique ? '' : cur.dynamique === 'plans' ? 'Ce type n’a pas de liste fixe : il contrôle les plans ouverts du magasin.' : 'Ce type n’a pas de liste fixe : il reprend les non-conformes de la dernière visite.',
    formulaire, enregistrerOff: !!(formulaire && formulaire.vide),
    // Un type à liste fixe pas encore écrit dans TF Buddy : ses points d'aujourd'hui, en lecture.
    lecture: cur && !cur.dynamique && !editable ? 'Pas encore dans TF Buddy : le passage des types l’y écrira.' : '',
    // « + Nouveau type » ouvre l'assistant, à l'étape 1.
    nouveau: () => ouvrirAssistant(null),
    assistant: As ? assistantVals(app, d, { lire: lireRefus, moduleCode, norme, reponseLib, pl, num, scoreLib, reglageDe, editeurVals, formOrdonne, formDeplacer, cellules,
      ajoutUi: (code, o) => ajoutUi(app, code, o), checklistVals: (code, F, hh) => checklistVals(app, code, F, hh),
      formDeposer, MODE_LIB, ctrlPar: ctrlParDe(lu(app, 'svCtrl', CTRL)), nomsModules: modulesNoms(d, lu(app, 'svCtrl', CTRL)), profils: d.profils || [],
      // L'écriture (étape 4) : les mêmes routes et le même corps du cadre qu'« Enregistrer le type ».
      formCorps, reglageCorps, reglageEcart, refusDe, message: t => message(app, t),
      // Les questions écrites (étape 2, 17/12/2026) : POST /visites/questions-ia, rien n'est écrit ; un refus garde son message (pas de toast).
      envoyer: (path, corps) => write('api', 'POST', path, corps),
      relire: () => { charge(app, 'svCadre', CADRE, true); charge(app, 'svCtrl', CTRL, true); relireTableau(app); },
      typesCadre: () => ((app.state.svTypesF || {}).types || d.types.map(typeBrut)).map(t => { const o = Object.assign({}, t); if (stocke(t.code)) { delete o.copieDe; } return o; }),
      stocke: code => !!stocke(code),
      // La porte des écritures dans TF Buddy, lue avec les contrôles (`ecrituresOuvertes` de GET /visites/controles) : vrai, faux, ou
      // null si la lecture a échoué ou n'est pas encore là (alors rien ne change : le serveur refuse de toute façon en 409).
      ecritures: () => { const c = lu(app, 'svCtrl', CTRL); return c && typeof c.ecrituresOuvertes === 'boolean' ? c.ecrituresOuvertes : null; },
      // Les autres types que le cadre emporterait avec des modifications non enregistrées (ou une copie pas encore enregistrée).
      autresModifies: code => ((app.state.svTypesF || {}).types || []).filter(t => t.code !== code
        && (!stocke(t.code) || JSON.stringify(typeBrut(t)) !== JSON.stringify(typeBrut(stocke(t.code))))).map(t => t.nom) }) : null,
    // Dupliquer pendant l'assistant le quitte (comme choisir un type) : la copie devient le type ouvert, sans brouillon à côté.
    dupliquer: () => { if (!cur || ecrit()) { return; } const c = nouveauCode(); const s0 = sourceDe(cur);
      app.setState({ svAssistant: null, svTyMod: null });
      maj({ choisi: c, types: F.types.concat([Object.assign({}, cur, { code: c, nom: cur.nom + ' (copie)', copieDe: s0 ? s0.code : undefined })]) }); },
    dupliqueNom: cur ? cur.nom : '',
    desactiver: () => cur && majType(cur.code, { actif: !cur.actif }),
    enregistrer
  };
}

/* « Ajouter un contrôle » (lot 2 ; l'assistant des types, étape 3) : les tâches TF Buddy dont le nom contient ce qui est tapé (le
 * cache du serveur, sans réseau), ou un contrôle à créer. F : {modules, lignes} à l'écran ; o : {nomMod, ctrlPar, ajouter(t, module),
 * creer(q, module)}. Le module proposé : celui du contrôle s'il est dans F, sinon celui qui porte le nom de sa sous-catégorie, sinon le dernier. */
function tachesRecherche(app, code, F, o){
  const S = app.state, ctrlPar = o.ctrlPar || {}, nomMod = o.nomMod;
  const R = S.svTyRech && S.svTyRech.code === code ? S.svTyRech : { code, q: '' };
  const q = R.q.trim();
  const chemin = qq => '/visites/taches-tfb?q=' + encodeURIComponent(qq) + '&type=' + encodeURIComponent(code);
  if (q.length >= 2 && !lu(app, 'svTfb', chemin(q)) && !app._svRechT) { charge(app, 'svTfb', chemin(q), false); }
  const rd = q.length >= 2 ? lu(app, 'svTfb', chemin(q)) : null;
  const taches = rd && Array.isArray(rd.taches) ? rd.taches : [];
  const dans = {}; F.lignes.forEach(l => { if (l.tache) { dans[l.tache] = l.module; } });
  const dernier = () => F.modules[F.modules.length - 1] || 'visuel';
  const moduleDe = t => { if (o.module) { return o.module; } const c = ctrlPar[t.tache]; if (c && F.modules.includes(c.module)) { return c.module; }
    return F.modules.find(m => norme(nomMod(m)) === norme(t.sousCategorie)) || dernier(); };
  return {
    q: R.q,
    setQ: e => { const v = e.target.value; app.setState({ svTyRech: { code, q: v } }); clearTimeout(app._svRechT); app._svRechT = null;
      if (v.trim().length >= 2) { app._svRechT = setTimeout(() => { app._svRechT = null; charge(app, 'svTfb', chemin(v.trim()), false); }, 300); } },
    etat: q.length < 2 ? '' : !rd ? 'Recherche dans les tâches TF Buddy…' : rd.error ? 'La recherche ne répond pas : ' + rd.error : !taches.length ? 'Aucune tâche TF Buddy ne contient « ' + q + ' ».' : '',
    resultats: taches.map(t => ({ nom: t.nom, ou: t.magasin ? ['aussi au magasin', t.sousCategorie, t.frequence].filter(Boolean).join(' · ') : 'visite seulement',
      dans: dans[t.tache] ? 'dans « ' + nomMod(dans[t.tache]) + ' »' : !t.actif ? 'en pause dans TF Buddy' : '',
      ajouter: dans[t.tache] || !t.actif ? null : () => o.ajouter(t, moduleDe(t)) })),
    creer: q ? { nom: q, fn: () => { app.setState({ svTyRech: { code, q: '' } }); o.creer(q, o.module || dernier()); } } : null
  };
}

/* Le formulaire d'un type écrit dans TF Buddy : la barre d'ajout (+ Tâche, + Checklist TF Buddy, + Module) et son panneau, ses contrôles
 * module par module (un module se replie, poignée, ↑ ↓, une ligne s'ouvre), le refus du dernier envoi et le pied (la checklist, son
 * numéro, ses tâches). */
function formulaireVals(app, cur, stoc, d){
  const S = app.state, code = cur.code;
  const ctrl = lu(app, 'svCtrl', CTRL);
  const ctrlPar = {}; (ctrl && Array.isArray(ctrl.controles) ? ctrl.controles : []).forEach(c => { ctrlPar[c.tache] = c; });
  const pointPar = {}, nomsType = {};
  (stoc.checklist || []).forEach(m => { if (m.id && m.nom) { nomsType[m.id] = m.nom; } (m.points || []).forEach(p => { if (p.tfb) { pointPar[p.tfb] = p; } }); });
  const noms = modulesNoms(d, ctrl);
  const F = formOrdonne((S.svFormF || {})[code] || formInitial(stoc));
  const nomMod = m => F.noms[m] || nomsType[m] || noms[m] || m;
  const majForm = fn => { const tous = app.state.svFormF || {}; const f0 = formOrdonne(tous[code] || formInitial(stoc)); app.setState({ svFormF: Object.assign({}, tous, { [code]: formOrdonne(fn(f0)) }) }); };
  const retirer = k => () => { if (app.state.svCtrlEd && app.state.svCtrlEd.cle === k) { app.setState({ svCtrlEd: null }); } majForm(f => Object.assign({}, f, { lignes: f.lignes.filter(x => x.k !== k) })); };
  // Tout retirer (18/12/2026, Sam : « je dois pouvoir tout retirer si nécessaire ») : un module avec ses lignes, ou tout ; rien n'est
  // écrit avant « Enregistrer le type », qui ne part pas tant que le type n'a aucun contrôle. « Tout remettre » rend la liste enregistrée.
  const fermerSi = garde => { const E0 = app.state.svCtrlEd; if (E0 && !F.lignes.some(x => x.k === E0.cle && garde(x))) { return; } if (E0) { app.setState({ svCtrlEd: null }); } };
  const retirerModule = m => () => { fermerSi(x => x.module === m); majForm(f => Object.assign({}, f, { modules: f.modules.filter(x => x !== m), lignes: f.lignes.filter(x => x.module !== m) })); };
  const toutRetirer = () => { fermerSi(() => true); majForm(f => Object.assign({}, f, { modules: [], noms: {}, lignes: [] })); };
  const toutRemettre = () => { fermerSi(() => true); const tous = Object.assign({}, app.state.svFormF || {}); delete tous[code]; app.setState({ svFormF: tous, svFormErr: null }); };
  const majNouvelle = k => patch => majForm(f => Object.assign({}, f, { lignes: f.lignes.map(x => x.k === k && x.nouvelle ? Object.assign({}, x, { nouvelle: Object.assign({}, x.nouvelle, typeof patch === 'function' ? patch(x.nouvelle) : patch) }) : x) }));
  const deposer = (cible, module) => e => { if (e && e.preventDefault) { e.preventDefault(); } const g = app._svGlisse; app._svGlisse = null; if (g && g !== cible) { majForm(f => formDeposer(f, g, cible, module)); } };
  const E = S.svCtrlEd;
  const lignes = F.lignes.map(l => {
    // Une tâche reprise d'une checklist et que la liste des contrôles ne connaît pas encore : ce qu'en a dit la checklist (`vu`).
    const c = l.tache ? (ctrlPar[l.tache] || l.vu || null) : null, p = l.tache ? pointPar[l.tache] : null;
    const ouvert = !!E && E.cle === l.k;
    const v = l.nouvelle || (ouvert && E.v ? E.v : c ? reglageDe(c) : p ? reglageDuPoint(p) : null);
    const magasin = !l.nouvelle && !!(c && c.magasin);
    const introuvable = !l.nouvelle && !!(c ? c.introuvable : p && p.introuvable);
    const vue = Object.assign({ k: l.k, module: l.module, ouvert, nouvelle: !!l.nouvelle, magasin,
      libelle: (v && v.nom) || (p && p.libelle) || l.nom || 'Tâche n° ' + l.tache, introuvable }, cellules(v, magasin, introuvable), {
      ouvrir: () => ctrlOuvrir(app, l.k, () => l.nouvelle ? { cle: l.k, code } : brouillonTache(l.tache, c, p)),
      monter: () => majForm(f => formDeplacer(f, l.k, -1)), descendre: () => majForm(f => formDeplacer(f, l.k, 1)),
      // Le geste ne passe pas par l'état : redessiner l'écran au milieu ferait lâcher la ligne au navigateur.
      glisser: e => { app._svGlisse = l.k; if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', l.k); } catch (x) { /* certains navigateurs refusent */ } } },
      deposer: deposer(l.k, l.module), retirer: retirer(l.k) });
    if (ouvert && l.nouvelle) {
      vue.ed = editeurVals(l.nouvelle, majNouvelle(l.k), { nom: 'edit', aide: 'Tâche de visite à créer : elle part dans TF Buddy avec le formulaire, à « Enregistrer le type ».',
        actions: [{ nom: 'Fermer', fn: () => ctrlFermer(app) }, { nom: 'Retirer du type', fn: retirer(l.k) }] });
    } else if (ouvert && E.v) { vue.ed = edTacheVals(app, E, [{ nom: 'Retirer du type', fn: retirer(l.k) }]); }
    return vue;
  });
  // L'ajout (17/12/2026) : la barre au-dessus de la liste, un seul panneau ouvert. « + Module » : un nom, dont le code ([a-z0-9_])
  // devient la sous-catégorie TF Buddy du module à l'écriture. « + Checklist TF Buddy » (`svTyCl`) : les tâches d'une checklist
  // entrent d'un coup, rien n'est écrit avant « Enregistrer le type ».
  const h = { lire: lireRefus, moduleCode, norme, reponseLib, pl, nomMod, majForm, message: t => message(app, t), typeNom: stoc.nom };
  const U = ajoutUi(app, code, { F, nomMod, sous: lignes.length + ' · ' + pl(F.modules.length, 'module'),
    recherche: { ctrlPar,
      ajouter: (t, m) => majForm(f => Object.assign({}, f, { lignes: f.lignes.concat([{ k: 't' + t.tache, tache: t.tache, module: m, nom: t.nom, nouvelle: null }]) })),
      creer: (q, m) => { const k = 'n' + Date.now().toString(36);
        majForm(f => Object.assign({}, f, { lignes: f.lignes.concat([{ k, tache: null, module: m, nom: '', nouvelle: { nom: q, nomNl: '', photo: 'facultative', reponse: 'etat', choix: [], min: '', max: '', unite: '', score: true, poids: 1 } }]) }));
        ctrlOuvrir(app, k, () => ({ cle: k, code })); } },
    checklist: () => checklistVals(app, code, F, h),
    moduleAjouter: (c, nom) => { if (!F.modules.includes(c)) { majForm(f => Object.assign({}, f, { modules: f.modules.concat([c]), noms: Object.assign({}, f.noms, { [c]: nom }) })); } } });
  const groupes = F.modules.map(m => { const n = lignes.filter(x => x.module === m).length;
    return Object.assign({ module: m, nom: nomMod(m), n, vide: !n, deposer: deposer(null, m), retirer: retirerModule(m) }, U.groupe(m)); });
  if (F.lignes.length || F.modules.length) { U.barre.toutRetirer = toutRetirer; }
  // Ce qui est retiré de la liste enregistrée : un module entier s'écrit « module … », sinon le nom de la tâche.
  const I = formInitial(stoc), gardees = new Set(F.lignes.map(x => x.tache).filter(Boolean));
  const partis = I.lignes.filter(x => !gardees.has(x.tache));
  const nomTache = x => (pointPar[x.tache] && pointPar[x.tache].libelle) || x.nom || 'tâche n° ' + x.tache;
  const quoi = []; I.modules.forEach(m => { const L0 = I.lignes.filter(x => x.module === m), P0 = L0.filter(x => !gardees.has(x.tache));
    if (!P0.length) { return; } if (P0.length === L0.length && L0.length > 1) { quoi.push('module ' + nomMod(m)); } else { P0.forEach(x => quoi.push(nomTache(x))); } });
  const vide = !F.lignes.length;
  const retires = partis.length ? { n: pl(partis.length, 'retiré'), quoi: quoi.length > 4 ? quoi.slice(0, 4).join(', ') + '…' : quoi.join(', '),
    txt: vide ? 'rien n’est écrit tant que le type n’a pas au moins un contrôle. Pour ne plus utiliser ce type : Désactiver.'
      : 'ils sortent de la checklist « Visite · ' + stoc.nom + ' »' + (stoc.tfbChecklistId ? ' n° ' + stoc.tfbChecklistId : '') + ' à l’enregistrement et restent dans TF Buddy.',
    remettre: toutRemettre } : null;
  const err = S.svFormErr && S.svFormErr.code === code ? S.svFormErr : null;
  const n = stoc.formulaire.length;
  return { groupes, lignes, barre: U.barre, panneau: U.panneau, erreur: err, vide, retires,
    // L'heure d'écriture n'est pas gardée par le serveur : le pied ne l'invente pas.
    pied: 'Checklist TF Buddy « Visite · ' + stoc.nom + ' »' + (stoc.tfbChecklistId ? ' n° ' + stoc.tfbChecklistId : '') + ' · ' + pl(n, 'tâche') + ' dans l’ordre.' };
}

/* L'onglet « Contrôles » (10/12/2026, lot 2, maquette docs/maquettes/types-visite/lot2, apres-controles.png) : toutes les tâches TF Buddy
 * utilisées en visite (GET /visites/controles), leur module, leurs réglages et les types qui les utilisent ; filtres texte, module,
 * type. Une ligne s'ouvre et se règle comme dans un type (PUT /visites/controles/{tache} à la fermeture). « + Nouvelle tâche de
 * visite » la crée dans TF Buddy (POST /visites/controles) ; « + Tâche du magasin » en reprend une que les magasins font déjà
 * (GET /visites/taches-tfb, puis PUT /visites/controles/{tache} avec son module). Siège seul. */
function controlesVals(app, sv){
  const S = app.state;
  charge(app, 'svCtrl', CTRL, false);
  charge(app, 'svCadre', CADRE, false);
  sv.titre = 'Types de visite';
  sv.chapo = 'Chaque type porte son mode, sa durée et ses contrôles. Le changer ne touche que les visites créées ensuite.';
  const d = lu(app, 'svCtrl', CTRL), cadre = lu(app, 'svCadre', CADRE);
  if (!d) { sv.controles = { chargement: 'Lecture des contrôles…' }; return; }
  if (d.error || !Array.isArray(d.controles)) { sv.controles = { indispo: 'Les contrôles ne se lisent pas : ' + (d.error || 'réponse vide') }; return; }
  const cadreOk = cadre && !cadre.error && Array.isArray(cadre.types) ? cadre : null;
  const noms = modulesNoms(cadreOk, d);
  const tous = d.controles;
  const VIDE = { q: '', module: '', type: '' };
  const Fi = S.svCtrlFi || VIDE;
  const majFi = p => app.setState({ svCtrlFi: Object.assign({}, app.state.svCtrlFi || VIDE, p) });
  const mods = []; tous.forEach(c => { if (c.module && !mods.includes(c.module)) { mods.push(c.module); } });
  const tousMods = mods.slice(); (cadreOk && Array.isArray(cadreOk.modulesStandard) ? cadreOk.modulesStandard : []).forEach(m => { if (!tousMods.includes(m)) { tousMods.push(m); } });
  const typesNoms = []; (cadreOk ? cadreOk.types.filter(t => !t.dynamique).map(t => t.nom) : []).concat(...tous.map(c => c.types || [])).forEach(t => { if (t && !typesNoms.includes(t)) { typesNoms.push(t); } });
  const qn = norme(Fi.q);
  const vus = tous.filter(c => (!qn || norme(c.nom).includes(qn) || norme(c.nomNl).includes(qn)) && (!Fi.module || c.module === Fi.module) && (!Fi.type || (c.types || []).includes(Fi.type)));
  const E = S.svCtrlEd;
  const lignes = vus.map(c => {
    const cle = 't' + c.tache, ouvert = !!E && E.cle === cle && !!E.v;
    const v = ouvert ? E.v : reglageDe(c);
    const l = { cle, ouvert, nom: v.nom || c.nom, magasin: !!c.magasin, tache: c.magasin ? 'aussi au magasin' : 'visite seulement', module: c.moduleNom || noms[c.module] || c.module || '',
      photo: v.photo, reponse: reponseLib({ type: v.reponse, unite: v.unite, min: num(v.min), max: num(v.max), choix: v.choix }), sansReponse: v.reponse === 'aucune', score: scoreLib(v),
      types: (c.types || []).join(', '), introuvable: !!c.introuvable, ouvrir: () => ctrlOuvrir(app, cle, () => brouillonTache(c.tache, c, null)) };
    if (ouvert) { l.ed = edTacheVals(app, E, []); }
    return l;
  });
  // La création : une tâche de visite nouvelle, ou une tâche du magasin reprise (`svCtrlNouv`).
  const N = S.svCtrlNouv || null;
  const majN = patch => { const n = app.state.svCtrlNouv; if (!n || !n.v) { return; } const p = typeof patch === 'function' ? patch(n.v) : patch; app.setState({ svCtrlNouv: Object.assign({}, n, { v: Object.assign({}, n.v, p), err: null }) }); };
  const modOpts = m => tousMods.map(c => ({ v: c, nom: noms[c] || c, on: c === m }));
  const defMod = tousMods[0] || 'visuel';
  const creer = () => {
    const n = app.state.svCtrlNouv;
    if (!n || !n.v || n.busy) { return; }
    const visite = n.kind === 'visite';
    if (visite && !n.v.nom.trim()) { app.setState({ svCtrlNouv: Object.assign({}, n, { err: { txt: 'Donnez un nom au contrôle.', ops: [] } }) }); return; }
    const corps = Object.assign(visite ? { nom: n.v.nom.trim(), nomNl: n.v.nomNl.trim() || null } : {}, { module: n.v.module }, reglageCorps(n.v));
    app.setState({ svCtrlNouv: Object.assign({}, n, { busy: true, err: null }) });
    const appel = visite ? app.api('POST', CTRL, corps) : app.api('PUT', CTRL + '/' + encodeURIComponent(n.choisi.tache), corps);
    appel.then(r => {
      const m = app.state.svCtrlNouv;
      if (!r || r.ok === false) { if (m) { app.setState({ svCtrlNouv: Object.assign({}, m, { busy: false, err: refusDe(r, 'Le contrôle ne s’enregistre pas : le serveur ne répond pas.') }) }); } return; }
      app.setState({ svCtrlNouv: null });
      message(app, visite ? 'Tâche de visite créée dans TF Buddy' : 'Tâche du magasin ajoutée aux contrôles');
      charge(app, 'svCtrl', CTRL, true);
    });
  };
  const annuler = () => app.setState({ svCtrlNouv: null });
  let creation = null;
  if (N && N.kind === 'visite') {
    creation = { titre: 'Nouvelle tâche de visite', ed: editeurVals(N.v, majN, { nom: 'edit', modules: modOpts(N.v.module), setModule: e => majN({ module: e.target.value }), err: N.err, busy: N.busy,
      aide: 'Créée dans TF Buddy comme tâche de visite, sans fréquence ; elle n’entre dans aucun type tant qu’on ne l’y ajoute pas.',
      actions: [{ nom: N.busy ? 'Création…' : 'Créer la tâche de visite', fn: creer, prim: true }, { nom: 'Annuler', fn: annuler }] }) };
  } else if (N && N.kind === 'magasin') {
    const q = String(N.q || '').trim();
    const chemin = qq => '/visites/taches-tfb?q=' + encodeURIComponent(qq);
    if (!N.choisi && q.length >= 2 && !lu(app, 'svTfbM', chemin(q)) && !app._svRechM) { charge(app, 'svTfbM', chemin(q), false); }
    const rd = !N.choisi && q.length >= 2 ? lu(app, 'svTfbM', chemin(q)) : null;
    const taches = rd && Array.isArray(rd.taches) ? rd.taches : [];
    const connus = {}; tous.forEach(c => { connus[c.tache] = true; });
    const moduleDe = t => tousMods.find(m => norme(noms[m] || m) === norme(t.sousCategorie)) || defMod;
    creation = { titre: 'Tâche du magasin', choisi: N.choisi ? N.choisi.nom : '',
      q: N.q || '', setQ: e => { const v = e.target.value; app.setState({ svCtrlNouv: Object.assign({}, app.state.svCtrlNouv, { q: v }) }); clearTimeout(app._svRechM); app._svRechM = null;
        if (v.trim().length >= 2) { app._svRechM = setTimeout(() => { app._svRechM = null; charge(app, 'svTfbM', chemin(v.trim()), false); }, 300); } },
      etat: N.choisi || q.length < 2 ? '' : !rd ? 'Recherche dans les tâches TF Buddy…' : rd.error ? 'La recherche ne répond pas : ' + rd.error : !taches.length ? 'Aucune tâche TF Buddy ne contient « ' + q + ' ».' : '',
      resultats: taches.map(t => ({ nom: t.nom, ou: [t.magasin ? 'aussi au magasin' : 'visite seulement', t.sousCategorie, t.frequence].filter(Boolean).join(' · '),
        dans: connus[t.tache] ? 'déjà dans les contrôles' : !t.actif ? 'en pause dans TF Buddy' : '',
        choisir: connus[t.tache] || !t.actif ? null : () => app.setState({ svCtrlNouv: { kind: 'magasin', q: N.q, choisi: t, err: null,
          v: Object.assign(reglageDe({ nom: t.nom, nomNl: t.nomNl, photo: t.photoRequise ? 'obligatoire' : 'facultative', reponse: 'aucune', score: false, poids: 1 }), { module: moduleDe(t) }) } }) })),
      annuler,
      ed: N.choisi && N.v ? editeurVals(N.v, majN, { nom: 'gris', magasin: true, photoRequise: !!N.choisi.photoRequise, modules: modOpts(N.v.module), setModule: e => majN({ module: e.target.value }),
        err: N.err, busy: N.busy, aide: MAGASIN_AIDE,
        actions: [{ nom: N.busy ? 'Ajout…' : 'Ajouter la tâche du magasin', fn: creer, prim: true }, { nom: 'Annuler', fn: annuler }] }) : null };
  }
  sv.controles = {
    compte: pl(tous.length, 'tâche') + ' utilisée' + (tous.length > 1 ? 's' : '') + ' en visite · siège seulement',
    filtres: { q: Fi.q, setQ: e => majFi({ q: e.target.value }),
      modules: [{ v: '', nom: 'Tous les modules', on: !Fi.module }].concat(mods.map(m => ({ v: m, nom: noms[m] || m, on: Fi.module === m }))), setModule: e => majFi({ module: e.target.value }),
      types: [{ v: '', nom: 'Tous les types', on: !Fi.type }].concat(typesNoms.map(t => ({ v: t, nom: t, on: Fi.type === t }))), setType: e => majFi({ type: e.target.value }) },
    lignes, vide: !tous.length ? 'Aucune tâche TF Buddy n’est encore utilisée en visite.' : !vus.length ? 'Aucun contrôle pour ces filtres.' : '',
    creation,
    nouvelle: () => app.setState({ svCtrlNouv: { kind: 'visite', err: null, v: Object.assign(reglageDe({ photo: 'facultative', reponse: 'etat', score: true, poids: 1 }), { module: defMod }) } }),
    tacheMagasin: () => app.setState({ svCtrlNouv: { kind: 'magasin', q: '', choisi: null, v: null, err: null } })
  };
}

/* « À traiter » (17/12/2026, maquette docs/maquettes/visites-visuel, Sam : « améliorer le visuel de la gestion des visites ») :
 * la vue qui s'ouvre d'abord. Les visites qui attendent le bureau, groupées par étape dans l'ordre de la liste (rapports,
 * corrections, dossiers, tablette), la plus pressée en haut de chaque groupe ; une ligne ouvre la visite à son étape. */
function traiterVals(sv, tabs, creer, ouvrir){
  sv.titre = 'À traiter';
  sv.chapo = 'Les visites qui attendent le bureau.';
  const groupes = [];
  tabs.forEach(t => { let g = groupes.find(x => x.nom === t.groupe); if (!g) { g = { nom: t.groupe, lignes: [] }; groupes.push(g); } g.lignes.push(t); });
  groupes.forEach(g => { g.lignes = g.lignes.filter(t => t.urgent).concat(g.lignes.filter(t => !t.urgent)).map(t => Object.assign({}, t, { ouvrir: () => ouvrir(t) })); });
  sv.traiter = { groupes, creer };
}

/* Les points décidés (26/10/2026, demande de Sam) : tout point envoyé au franchisé avec le rapport et pas encore
 * fermé — ouvert, à reprendre, escaladé, photo reçue — groupé par échéance : en retard, cette semaine (jusqu'au
 * dimanche), d'ici la fin du mois, plus tard. Les pistes de développement notées quand le CA est sous le budget
 * (référence budget:1…3) se filtrent à part. Une ligne ouvre sa visite, à l'étape des corrections. */
function pointsDecidesVals(app, sv, d, ouvrirVisite){
  const S = app.state; const F = S.svPtF || { shop: '', filtre: 'tout' };
  const maj = patch => app.setState({ svPtF: Object.assign({}, F, patch) });
  const t = auj(); const td = new Date(t + 'T12:00:00');
  const finSem = plusJours(t, (7 - td.getDay()) % 7);
  const finMois = plusJours(t.slice(0, 7) + '-01', 40).slice(0, 7) + '-01'; // le 1er du mois suivant
  const piste = q => /^budget:/.test(q.ref || '');
  const tous = d.points || [];
  const duMag = tous.filter(q => !F.shop || String(q.shop) === String(F.shop));
  const garde = { tout: () => true, retard: q => q.retard > 0, semaine: q => q.retard > 0 || (!!q.echeance && q.echeance <= finSem), pistes: piste };
  const vus = duMag.filter(garde[F.filtre] || garde.tout);
  const groupe = q => q.retard > 0 ? 'retard' : !q.echeance ? 'sans' : q.echeance <= finSem ? 'semaine' : q.echeance < finMois ? 'mois' : 'plus';
  const G = [['retard', 'En retard', 'ko'], ['semaine', 'À faire d’ici dimanche', 'att'], ['mois', 'D’ici la fin du mois', ''], ['plus', 'Plus tard', ''], ['sans', 'Sans échéance', '']];
  const jours = e => Math.round((new Date(e + 'T12:00:00') - td) / 86400000);
  const mags = {}; tous.forEach(q => { mags[q.shop] = q.court || q.shop; });
  sv.titre = 'Les points décidés';
  sv.chapo = 'Tout ce qui a été décidé en visite et envoyé au franchisé, avec son échéance — les plus en retard d’abord. Les pistes de développement notées quand le CA est sous le budget sont marquées.';
  sv.pointsDecides = {
    total: tous.length,
    magasins: [{ v: '', nom: 'Tous les magasins · ' + tous.length, on: !F.shop }].concat(Object.keys(mags).sort((a, b) => String(mags[a]).localeCompare(String(mags[b]))).map(k => ({ v: k, nom: mags[k] + ' · ' + tous.filter(q => String(q.shop) === String(k)).length, on: String(F.shop) === String(k) }))),
    setShop: e => maj({ shop: e.target.value }),
    filtres: [['tout', 'Tous'], ['retard', 'En retard'], ['semaine', 'D’ici dimanche'], ['pistes', 'Pistes CA']].map(([k, nom]) => ({ nom: nom + ' · ' + duMag.filter(garde[k]).length, on: (F.filtre || 'tout') === k, choisir: () => maj({ filtre: k }) })),
    groupes: G.map(([k, nom, cls]) => ({ nom, cls, lignes: vus.filter(q => groupe(q) === k).sort((a, b) => b.retard - a.retard || String(a.echeance || '9').localeCompare(String(b.echeance || '9')) || String(a.priorite).localeCompare(String(b.priorite))).map(q => ({
      prio: q.priorite, titre: q.titre, detail: q.detail || '', court: q.court || q.shop, piste: piste(q),
      origine: q.visiteLe ? 'visite du ' + fmtD(q.visiteLe) + (q.visiteType ? ' · ' + q.visiteType : '') : (/^msp/.test(q.ref || '') ? 'client mystère' : 'hors visite'),
      qui: ASSIGNE[q.assigne] || q.assigne || '', echeance: q.echeance ? fmtDJ(q.echeance) : '—',
      delai: q.retard > 0 ? 'retard ' + pl(q.retard, 'jour') : q.echeance ? (jours(q.echeance) === 0 ? 'aujourd’hui' : 'dans ' + pl(jours(q.echeance), 'jour')) : '', delaiKo: q.retard > 0,
      statut: PLAN_ST[q.statut] || q.statut, statutCls: PLAN_CLS[q.statut] || '', ouvrir: q.visite_id ? () => ouvrirVisite(q.visite_id) : null })) })).filter(g => g.lignes.length)
  };
}

/* La remise à zéro des visites (19/11/2026, Sam : « mettre à zéro, effacer toutes les visites, c'étaient des tests »), dans
 * Qui fait quoi : compter (GET /visites/remise-a-zero), taper EFFACER, effacer (POST, avec le nombre compté). Toutes les
 * visites partent, avec ce qu'elles ont produit ; personne n'est prévenu. */
function remiseVals(app){
  const R = app.state.svRemise || {};
  const maj = patch => app.setState({ svRemise: Object.assign({}, app.state.svRemise || {}, patch) });
  const c = R.compte || null;
  const statuts = { planifiee: ['planifiée', 'planifiées'], confirmee: ['confirmée', 'confirmées'], en_cours: ['en cours', 'en cours'], terminee: ['terminée', 'terminées'], annulee: ['annulée', 'annulées'] };
  return {
    chargement: !!R.chargement, busy: !!R.busy, saisie: R.saisie || '', fait: R.fait || null,
    compte: c ? {
      visites: c.visites,
      titre: pl(c.visites, 'visite') + (c.visites ? ' de ' + pl(c.magasins, 'magasin') + (c.du ? ', du ' + fmtD(c.du) + ' au ' + fmtD(c.au) : '') : ''),
      statuts: Object.keys(c.parStatut || {}).map(k => nf(c.parStatut[k]) + ' ' + (statuts[k] ? statuts[k][c.parStatut[k] > 1 ? 1 : 0] : k)).join(' · '),
      avec: [pl(c.reponses, 'réponse'), pl(c.photos, 'photo'), pl(c.points, 'point') + ' de plan d’action', pl(c.taches, 'tâche') + ' du consultant', pl(c.missions, 'mission') + ' du helpdesk'].join(' · '),
      rapports: c.rapports ? pl(c.rapports, 'rapport') + ' déjà envoyé' + (c.rapports > 1 ? 's' : '') + ' : ' + (c.rapports > 1 ? 'ils disparaissent' : 'il disparaît') + ' de la page du franchisé' : ''
    } : null,
    setSaisie: e => maj({ saisie: e.target.value }),
    compter: () => {
      maj({ chargement: true, fait: null });
      readOne('/visites/remise-a-zero').then(r => maj(r && r.compte ? { chargement: false, compte: r.compte, saisie: '' } : { chargement: false }))
        .then(() => { if (!(app.state.svRemise || {}).compte) { message(app, 'Le compte des visites ne se lit pas.', true); } });
    },
    effacer: () => {
      if (!c || R.busy || (R.saisie || '').trim() !== 'EFFACER') { return; }
      if (typeof window === 'undefined' || !window.confirm('Effacer les ' + pl(c.visites, 'visite') + ' et tout ce qu’elles ont produit ?\n\nPersonne n’est prévenu. Impossible de revenir en arrière.')) { return; }
      maj({ busy: true });
      app.api('POST', '/visites/remise-a-zero', { confirmer: 'EFFACER', attendu: c.visites, qui: 'Cockpit' }).then(r => {
        if (!r || r.ok === false || !r.efface) {
          maj({ busy: false, compte: r && r.compte ? r.compte : c, saisie: '' });
          message(app, 'Rien n’a été effacé : ' + ((r && r.error) || 'sans réponse'), true); return;
        }
        const e = r.efface;
        const txt = pl(e.visites, 'visite') + ' effacée' + (e.visites > 1 ? 's' : '') + ' · ' + [pl(e.reponses, 'réponse'), pl(e.photos, 'photo'), pl(e.points, 'point'), pl(e.taches, 'tâche'), pl(e.missions, 'mission')].join(', ') + ' · personne n’a été prévenu.';
        app.setState({ svRemise: { fait: txt, compte: r.reste || null }, svSel: { kind: 'traiter' }, svNouv: null, svPas: null, svPrep: null, svRap: null, svPrepF: null, svRapF: null, svVisF: null });
        message(app, 'Remise à zéro faite : ' + txt);
        relireTableau(app);
      });
    }
  };
}

/* Effacer une visite (11/11/2026 ; 19/11/2026 : aussi depuis la liste des non signées) : DELETE /visites/{id}, après
 * confirmation. `w` dit ce que la question doit rappeler ; `apres`, l'écran où revenir. */
function effacerVisite(app, w){
  if (app.state.svBusy) { return; }
  const q = ['Effacer la visite de ' + w.court + ' du ' + fmtDJ(w.le) + ' ?', '',
    (w.nonSignee ? 'Elle n’est pas signée. ' : '') + 'Tout part avec elle : ses réponses, ses photos, les points nés pendant la visite et les tâches de ' + w.consN + '.'];
  if (w.enCours) { q.push(w.consN + ' l’a commencée sur sa tablette : ce qu’il y saisit encore sera refusé.'); }
  if (w.rapportEnvoye) { q.push('Le rapport est déjà parti : ses points disparaissent aussi de la page du franchisé.'); }
  if (w.aVenir) { q.push('L’agenda de ' + w.consN + ' reçoit l’annulation' + (w.annoncee && w.odjEnvoye ? ' ; le franchisé, qui a reçu l’ordre du jour, est prévenu par courriel.' : '.')); }
  q.push('', 'Impossible de revenir en arrière.');
  if (typeof window === 'undefined' || !window.confirm(q.join('\n'))) { return; }
  app.setState({ svBusy: true });
  app.api('DELETE', '/visites/' + w.id, { qui: 'Cockpit' }).then(r => {
    const ok = r && r.ok !== false && !r.error && r.efface;
    app.setState({ svBusy: false });
    if (!ok) { message(app, 'Visite non effacée : ' + ((r && r.error) || 'sans réponse'), true); return; }
    const n = r.efface; const su = r.suite || {};
    const prev = [su.invitation && su.invitation.envoye ? 'annulation envoyée à l’agenda de ' + w.consN : '', su.franchise && su.franchise.envoye ? 'franchisé prévenu' : ''].filter(Boolean);
    message(app, 'Visite effacée : ' + w.court + ' du ' + fmtDJ(w.le) + ' · ' + [pl(n.reponses, 'réponse'), pl(n.photos, 'photo'), pl(n.points, 'point'), pl(n.taches, 'tâche')].join(', ') + (prev.length ? ' · ' + prev.join(', ') : '') + '.');
    app.setState(Object.assign({ svPas: null, svPrep: null, svRap: null, svPrepF: null, svRapF: null, svVisF: null }, w.apres || { svSel: { kind: 'traiter' } }));
    relireTableau(app);
  });
}

/* Les visites non signées (19/11/2026, demande de Sam) : à venir, en cours sur la tablette, jamais faites, terminées
 * sans signature et dont le rapport n'est pas parti (suNonSignees). Chacune s'ouvre dans l'assistant ou s'efface. */
const NS_GROUPES = [['cours', 'En cours sur la tablette', 'att', 'le consultant est en train de la faire'], ['passee', 'Date passée, jamais faite', 'ko', 'prévues, mais personne ne les a ouvertes sur la tablette'],
  ['avenir', 'À venir', '', 'pas encore faites : les effacer prévient l’agenda du consultant'], ['terminee', 'Terminées sans signature', '', 'fermées sur la tablette sans signer ; le rapport n’est pas parti']];
function nonSigneesVals(app, sv, d, ouvrirVisite){
  const S = app.state; const F = S.svNsF || { shop: '' };
  const tous = d.nonSignees || []; const t = auj();
  const vus = tous.filter(v => !F.shop || String(v.shop) === String(F.shop));
  const mags = {}; tous.forEach(v => { mags[v.shop] = v.court || v.shop; });
  const etat = v => v.groupe === 'cours' ? 'commencée ' + fmtDH(v.commenceLe)
    : v.groupe === 'terminee' ? 'terminée ' + fmtDH(v.termineLe) + ' · rapport à adapter'
    : v.groupe === 'passee' ? 'pas faite' + (v.prepEnvoyeeLe ? ' · dossier envoyé' : '')
    : (v.prepEnvoyeeLe ? 'dossier sur la tablette' : 'dossier à préparer') + (v.annoncee ? (v.odjEnvoyeLe ? ' · ordre du jour envoyé' : ' · annoncée') : ' · inopinée');
  sv.titre = 'Les visites non signées';
  sv.chapo = 'Une visite se signe sur la tablette, quand le consultant la termine. Tant qu’elle ne l’est pas, elle s’efface d’ici : à venir, en cours, jamais faite, ou terminée sans signature et dont le rapport n’est pas parti.';
  sv.nonSignees = {
    total: tous.length, busy: !!S.svBusy,
    magasins: [{ v: '', nom: 'Tous les magasins · ' + tous.length, on: !F.shop }].concat(Object.keys(mags).sort((a, b) => String(mags[a]).localeCompare(String(mags[b]))).map(k => ({ v: k, nom: mags[k] + ' · ' + tous.filter(v => String(v.shop) === String(k)).length, on: String(F.shop) === String(k) }))),
    setShop: e => app.setState({ svNsF: Object.assign({}, F, { shop: e.target.value }) }),
    groupes: NS_GROUPES.map(([k, nom, cls, aide]) => ({ nom, cls, aide, lignes: vus.filter(v => v.groupe === k)
      .sort((a, b) => k === 'avenir' ? String(a.le + a.h).localeCompare(String(b.le + b.h)) : String(b.le + b.h).localeCompare(String(a.le + a.h))).map(v => ({
        court: v.court, le: fmtDJ(v.le) + (v.h ? ' · ' + v.h : ''), quand: v.le === t ? 'aujourd’hui' : '', type: v.typeNom || v.type, qui: v.consultantNom || 'sans consultant', etat: etat(v),
        saisi: v.reponses || v.photos ? [v.reponses ? pl(v.reponses, 'réponse') : '', v.photos ? pl(v.photos, 'photo') : ''].filter(Boolean).join(' · ') : 'rien de saisi',
        ouvrir: () => ouvrirVisite(v.id),
        effacer: () => effacerVisite(app, { id: v.id, court: v.court, le: v.le, consN: v.consultantNom || 'le consultant', nonSignee: true, enCours: v.groupe === 'cours',
          aVenir: v.groupe === 'avenir', annoncee: v.annoncee, odjEnvoye: !!v.odjEnvoyeLe, apres: { svSel: { kind: 'nonSignees' } } }) })) })).filter(g => g.lignes.length)
  };
}

/* La pile d'étapes : l'état de chacune (fait, en cours, à venir), sa ligne repliée, l'étape ouverte. */
function etapesDe(app, faits, lignes, defaut, ouvrables){
  const S = app.state;
  const ouverte = S.svPas && ouvrables.includes(S.svPas) ? S.svPas : defaut;
  return ETAPES.map(([cle, nom, phase], i) => ({ cle, nom, phase, n: NUMERO[cle], der: i === ETAPES.length - 1,
    etat: cle === ouverte ? 'cur' : (faits[cle] ? 'fait' : 'avenir'), titre: (lignes[cle] || [])[0] || nom, sous: (lignes[cle] || [])[1] || '',
    modifier: cle !== ouverte && ouvrables.includes(cle) ? () => app.setState({ svPas: cle }) : null }));
}

/* Une nouvelle visite : le magasin, puis la visite (type, annoncée, date, consultant) — créée au bout de l'étape 2. */
function nouvelleVals(app, sv, d, h){
  const S = app.state; const N = S.svNouv || {};
  const maj = patch => app.setState({ svNouv: Object.assign({}, N, patch) });
  const f = h.shopDe(N.shop);
  const t = h.types.find(x => x.code === N.type) || h.types.find(x => x.code === 'reguliere') || h.types[0] || null;
  const mode = modeVals(t, N.mode, N.lien, maj);
  const annoncee = mode.on === 'visio' ? true : (N.annoncee != null ? N.annoncee : (t ? t.annoncee !== false : true));
  const cons = N.consultant != null ? N.consultant : (f ? f.responsableId || '' : '');
  const date = N.date || plusJours(auj(), 3); const heure = N.heure || '09:30'; const duree = Number(N.duree || (t ? t.duree : 90));
  const faits = { magasin: !!f };
  const lignes = { magasin: f ? [f.court, (f.responsable ? 'consultant ' + f.responsable : 'sans consultant responsable') + ' · courriels en ' + String(f.langueNom || 'français').toLowerCase()] : null,
    visite: ['La visite', 'le type, annoncée ou inopinée, le jour et qui y va'], dossier: ['Le dossier', 'ce qui part sur la tablette, vos demandes'], envoi: ['L’envoi', 'sur la tablette, et l’ordre du jour au franchisé'],
    tablette: ['La visite sur place', 'sur la tablette du consultant : rien à faire ici'], rapport: ['Le rapport', 'à adapter et envoyer sous ' + d.delais.rapportHeures + ' h'], corrections: ['Les corrections', 'les photos du franchisé, à valider'] };
  sv.etapes = etapesDe(app, faits, lignes, f ? 'visite' : 'magasin', f ? ['magasin', 'visite'] : ['magasin']);
  sv.titre = 'Créer une visite';
  sv.chapo = 'En haut les étapes, dessous une seule à la fois ; à droite, la fiche de la visite.';
  const ouverte = sv.etapes.find(e => e.etat === 'cur').cle;
  let visio = null;
  if (ouverte === 'magasin') {
    sv.pas = { cle: 'magasin', question: 'Quel magasin allez-vous visiter ?', lead: 'Le feu, la dernière visite et les points ouverts aident à choisir. Le consultant responsable et la langue du franchisé suivent.',
      magasins: d.franchises.map(x => ({ court: x.court, feu: x.feu, on: String(x.id) === String(N.shop), l1: (x.responsable || 'sans consultant') + (x.due ? ' · ' + x.due : ''),
        derniere: x.derniere ? 'vu le ' + fmtD(x.derniere.le) + ' · ' + x.derniere.checklist.ok + ' / ' + x.derniere.checklist.total + ' conformes' : 'jamais visité',
        points: x.points.n ? pl(x.points.n, 'point') + ' ouvert' + (x.points.n > 1 ? 's' : '') + (x.points.p0 ? ' · ' + x.points.p0 + ' P0' : '') : 'aucun point ouvert', pointsKo: !!(x.points.p0 || x.points.retard),
        prochaine: x.prochaine ? 'prochaine visite ' + fmtDJ(x.prochaine.le) : '',
        choisir: () => app.setState({ svNouv: { shop: String(x.id) }, svPas: 'visite' }) })) };
  } else {
    // En visio : les participants et les sujets (18/12/2026, docs/maquettes/visio-sujets), gardés après la création.
    // La clé suit le magasin seul : changer de consultant ne perd pas les participants ajoutés (suivi-visio.js change sa ligne).
    const cleVio = 'n:' + N.shop;
    const consX = (d.consultants || []).find(c => c.id === cons) || {};
    visio = mode.on === 'visio' ? visioVals(app, { cle: cleVio, shop: N.shop, consultant: cons, consultantNom: h.consNom(cons), consultantEmail: consX.email || '', consultants: d.consultants || [] }) : null;
    sv.pas = { cle: 'visite', nouvelle: true, question: 'Quelle visite, quand, et qui y va ?', visio, lead: 'Le type charge sa checklist, ses tâches et sa durée. Annoncée, le franchisé reçoit l’ordre du jour ; inopinée, il n’est pas prévenu.',
      types: h.types.map(x => ({ nom: x.nom, sous: typeSous(x), defaut: x.annoncee === false ? 'inopinée d’office' : 'annoncée d’office', on: t && x.code === t.code, choisir: () => maj({ type: x.code, annoncee: null, duree: '', mode: null }) })),
      mode,
      annoncee, annoncer: () => maj({ annoncee: true }), inopiner: () => maj({ annoncee: false, mode: 'sur_place' }), inopineeOff: mode.on === 'visio' ? 'Une visio est toujours annoncée' : '',
      annonceeSous: annoncee ? 'il reçoit l’ordre du jour ' + d.delais.prepJours + ' jours avant et voit la visite sur sa page' : 'il n’est pas prévenu : la visite n’apparaît pas sur sa page',
      date, setDate: e => maj({ date: e.target.value }), heure, setHeure: e => maj({ heure: e.target.value }), duree, setDuree: e => maj({ duree: e.target.value }),
      consultants: [{ v: '', nom: 'Choisir le consultant', on: !cons }].concat((d.consultants || []).map(c => ({ v: c.id, nom: c.nom + (f && c.id === f.responsableId ? ' · responsable' : ''), on: c.id === cons }))),
      setCons: e => maj({ consultant: e.target.value }), busy: !!S.svBusy,
      action: 'Créer la visite et préparer le dossier',
      valider: () => {
        if (!cons) { message(app, 'Choisissez le consultant qui fera la visite.', true); return; }
        app.setState({ svBusy: true });
        app.api('POST', '/visites', { client_id: 'sv-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6), shop: N.shop, consultant: cons, consultant_nom: h.consNom(cons),
          type: t ? t.code : 'reguliere', prevu_le: date, debut_h: heure, duree_min: duree, motif: 'reguliere', annoncee, mode: mode.on, visio_lien: lienEnvoye(mode.on, mode.lien), qui: 'Cockpit' }).then(r => {
          const ok = r && r.ok !== false && !r.error && r.visite; const su = (r && r.suite) || {};
          if (!ok) { app.setState({ svBusy: false }); message(app, 'Refusé : ' + ((r && r.error) || 'sans réponse'), true); return; }
          const fini = vr => {
            const vioKo = vr && (vr.ok === false || vr.error);
            app.setState({ svBusy: false });
            message(app, 'Visite créée : ' + (f ? f.court : '') + ', ' + fmtDJ(date) + ' à ' + heure + (su.taches ? ' · ' + pl(su.taches, 'tâche') + ' dans la liste du consultant' : '') + (su.invitation && su.invitation.envoye ? ' · invitation envoyée à ' + su.invitation.a : '')
              + (vioKo ? ' · participants et sujets non gardés : ' + (vr.error || 'sans réponse') + ' (reprenez-les à l’étape 2)' : '') + '.', !!vioKo);
            app.setState({ svNouv: null, svSel: { kind: 'visite', id: r.visite.id, garde: true }, svPas: 'dossier', svPrepF: null });
            relireTableau(app);
          };
          if (mode.on === 'visio') { visioSauver(app, cleVio, r.visite.id).then(fini); } else { fini(null); }
        });
      } };
  }
  // La fiche : ce qu'on sait déjà.
  sv.fiche = { titre: f ? f.court + (t && ouverte === 'visite' ? ' · ' + t.nom : '') : 'Nouvelle visite', sous: f && ouverte === 'visite' ? fmtDJ(date) + ' · ' + heure + ' – ' + finH(heure, duree) + (cons ? ' · ' + h.consNom(cons) : '') + (mode.on === 'visio' ? ' · en visio' : '') : 'choisissez le magasin',
    puces: f && ouverte === 'visite' ? [annoncee ? 'annoncée' : 'inopinée'].concat([duree + ' min' + (t && t.points ? ' · ' + t.points + ' points' : ''), { t: 'à créer', neuf: true }]) : [],
    dest: f ? [
      { ic: 'tab', qui: (cons ? h.consNom(cons) : 'Le consultant') + ', sur sa tablette', quoi: 'le dossier du magasin et vos demandes, en tête de sa checklist', quand: 'à l’envoi · étape 4' },
      mode.on === 'visio' && visio && visio.participants ? { ic: 'mail', qui: 'Les ' + pl(visio.nParticipants, 'participant') + ', par courriel', quoi: 'l’ordre du jour et le lien de la réunion : le lien de la visio, ' + pl(visio.nSujets, 'sujet') + ', leur réponse, et le formulaire du helpdesk', quand: d.delais.prepJours + ' j avant' }
      : annoncee ? { ic: 'mail', qui: 'Le franchisé de ' + f.court + ', courriel et sa page', quoi: 'l’ordre du jour' + (mode.on === 'visio' ? ', avec le lien de la visio,' : '') + ' en ' + String(f.langueNom || 'français').toLowerCase() + ' : le jour, l’heure, le consultant, les sujets', quand: d.delais.prepJours + ' j avant' }
        : { ic: 'mail', qui: 'Le franchisé de ' + f.court, quoi: 'rien : la visite est inopinée, elle n’apparaît pas sur sa page', quand: '', off: true },
      { ic: 'lock', qui: 'Le bureau et le consultant seulement', quoi: 'la météo du franchisé, votre mot au consultant, les demandes internes', quand: '' }] : [],
    odj: null, suite: f && ouverte === 'visite' ? suiteDe(d, { annoncee, date, heure, consultant: h.consNom(cons) }) : [],
    pied: f ? (ouverte === 'visite' ? 'Magasin choisi · reste la visite' : 'Magasin choisi') : 'Rien n’est créé tant que la visite n’est pas validée à l’étape 2.' };
}

/* Le calendrier de la visite, du dossier au rapport. */
function suiteDe(d, v){
  const l = [];
  if (v.annoncee) { l.push({ quand: v.odjLe ? fmtDH(v.odjLe) : fmtDJ(plusJours(v.date, -d.delais.prepJours)) + ' · 08:00', quoi: v.odjLe ? 'l’ordre du jour est parti' : 'l’ordre du jour part tout seul', fait: !!v.odjLe }); }
  l.push({ quand: fmtDJ(v.date) + ' · ' + v.heure, quoi: 'la visite, sur la tablette de ' + (v.consultant || 'du consultant'), cur: true, fait: !!v.faite });
  l.push({ quand: v.rapportLe ? fmtDH(v.rapportLe) : 'sous ' + d.delais.rapportHeures + ' h', quoi: v.rapportLe ? 'rapport envoyé' : 'dernier délai pour le rapport', fait: !!v.rapportLe });
  l.push({ quand: 'ensuite', quoi: 'ses photos de correction, à valider' });
  return l;
}

/* Une visite qui existe : le dossier (/suivi/preparation), puis le rapport (/suivi/rapport) et les corrections. */
function visiteVals(app, sv, d, id, h){
  const S = app.state;
  const pathP = '/suivi/preparation?visite=' + id;
  charge(app, 'svPrep', pathP, false);
  const P = lu(app, 'svPrep', pathP);
  if (!P) { sv.pasChargement = 'Lecture de la visite…'; return; }
  if (P.error) { sv.indispo = 'La visite ne se lit pas : ' + P.error; return; }
  const v = P.visite; const f = h.shopDe(v.shop) || { court: P.magasin.court, langueNom: P.odj.langueNom };
  prepVals(app, sv, id);
  const p = sv.prep; const F = S.svPrepF && String(S.svPrepF.id) === String(id) ? S.svPrepF : null;
  const t = P.types.find(x => x.code === (F ? F.type : v.type)) || P.type;
  const faite = v.statut === 'terminee'; const envoyeeLe = P.tablette.envoyeeLe;
  const rapportEnvoye = v.rapportStatut === 'envoye' || !!v.rapportEnvoyeLe;
  const corr = (h.corrPar[String(v.shop)] || []);
  const inclus = p.dossier.filter(b => b.inclus); const internes = p.dossier.filter(b => b.inclus && b.interne);
  const dem = p.points.filter(q => (q.libelle || '').trim()); const demOdj = dem.filter(q => q.odj);
  const faits = { magasin: true, visite: true, dossier: !!envoyeeLe || faite, envoi: !!envoyeeLe || faite, tablette: faite, rapport: rapportEnvoye, corrections: rapportEnvoye && !corr.length };
  const consN = v.consultantNom || 'le consultant';
  const lignes = {
    magasin: [f.court, (f.responsable ? 'consultant ' + f.responsable + ' · ' : '') + 'courriels en ' + String(f.langueNom || P.odj.langueNom || 'français').toLowerCase()],
    visite: [(t ? t.nom : 'Visite') + ' · ' + (p.annoncee ? 'annoncée' : 'inopinée') + ' · ' + fmtDJ(v.prevu_le) + ', ' + v.debut_h + ' – ' + finH(v.debut_h, v.duree_min) + ' · ' + consN, typeSous(t) + (p.annoncee ? ' · le franchisé est prévenu ' + d.delais.prepJours + ' jours avant' : ' · personne n’est prévenu')],
    dossier: [inclus.length + ' bloc' + (inclus.length > 1 ? 's' : '') + ' sur ' + p.dossier.length + ' partent · ' + pl(dem.length, 'demande'), p.note ? '« ' + p.note.slice(0, 90) + (p.note.length > 90 ? '…' : '') + ' »' : 'aucun mot pour le consultant'],
    envoi: envoyeeLe ? ['Envoyé sur la tablette de ' + consN + ' le ' + fmtDH(envoyeeLe), P.odj.envoyeLe ? 'ordre du jour envoyé le ' + fmtDH(P.odj.envoyeLe) : (p.annoncee ? 'ordre du jour : ' + (P.odj.auto ? 'part le ' + fmtDJ(P.odj.prevuLe) : 'à envoyer à la main') : 'inopinée : rien au franchisé')]
      : ['Sur la tablette de ' + consN + (p.annoncee ? ', et l’ordre du jour au franchisé' : ''), 'un seul bouton ; l’ordre du jour peut aussi partir tout seul'],
    tablette: ['La visite sur la tablette de ' + consN, faite ? 'faite le ' + fmtDH(v.termine_a) : (v.statut === 'en_cours' ? 'en cours depuis ' + fmtDH(v.commence_a) : fmtDJ(v.prevu_le) + ' à ' + v.debut_h)],
    rapport: ['Le rapport', rapportEnvoye ? 'envoyé' + (v.rapportEnvoyeLe ? ' le ' + fmtDH(v.rapportEnvoyeLe) : '') : (faite ? 'brouillon de la tablette, à adapter et envoyer' : 'à adapter et envoyer sous ' + d.delais.rapportHeures + ' h après la visite')],
    corrections: ['Les corrections', corr.length ? pl(corr.length, 'photo') + ' à valider' : (rapportEnvoye ? 'aucune photo en attente' : 'les photos du franchisé, après le rapport')] };
  const defaut = !faits.dossier ? 'dossier' : !faits.tablette ? 'tablette' : !faits.rapport ? 'rapport' : 'corrections';
  const ouvrables = ['visite', 'dossier', 'envoi', 'tablette'].concat(faite ? ['rapport', 'corrections'] : []);
  sv.etapes = etapesDe(app, faits, lignes, defaut, faite ? ['rapport', 'corrections', 'tablette'] : ouvrables);
  sv.titre = f.court + ' · ' + (t ? t.nom : 'visite');
  sv.chapo = 'La visite du ' + fmtDJ(v.prevu_le) + ' à ' + v.debut_h + ' avec ' + fin(consN) + ' Reprenez là où elle en est ; une étape faite se rouvre d’un clic.';
  // Effacer la visite (11/11/2026, demande de Sam), à n'importe quelle étape : DELETE /visites/{id}, après confirmation.
  sv.effacer = () => effacerVisite(app, { id, court: f.court, le: v.prevu_le, consN, rapportEnvoye, enCours: v.statut === 'en_cours',
    nonSignee: (d.nonSignees || []).some(x => String(x.id) === String(id)), aVenir: ['planifiee', 'confirmee'].includes(v.statut) && v.prevu_le >= auj(),
    annoncee: p.annoncee, odjEnvoye: !!P.odj.envoyeLe });
  const ouverte = sv.etapes.find(e => e.etat === 'cur').cle;
  const enregistrerVisite = (G, puis) => {
    app.setState({ svBusy: true });
    app.api('PUT', '/visites/' + id, { prevu_le: G.date, debut_h: G.heure, duree_min: Number(G.duree), consultant: G.consultant, type: G.type, annoncee: G.annoncee, mode: G.mode, visio_lien: lienEnvoye(G.mode, G.lien), qui: 'Cockpit' })
      .then(r => r && r.ok !== false && !r.error && G.mode === 'visio' ? visioSauver(app, 'v:' + id, id).then(vr => vr && (vr.ok === false || vr.error) ? { ok: false, error: 'participants et sujets : ' + (vr.error || 'sans réponse') } : r) : r).then(r => {
      const ok = r && r.ok !== false && !r.error;
      app.setState({ svBusy: false, svVisF: ok ? null : app.state.svVisF, svPrepF: ok ? null : app.state.svPrepF, svPas: ok ? puis : app.state.svPas });
      message(app, ok ? 'Visite mise à jour.' : 'Refusé : ' + ((r && r.error) || 'sans réponse'), !ok);
      if (ok) { charge(app, 'svPrep', pathP, true); relireTableau(app); }
    });
  };
  if (ouverte === 'visite') {
    const G = S.svVisF && String(S.svVisF.id) === String(id) ? S.svVisF : { id, type: v.type, annoncee: P.annoncee, date: v.prevu_le, heure: v.debut_h, duree: v.duree_min, consultant: v.consultant, mode: v.mode || 'sur_place', lien: v.visioLien || '' };
    const maj = patch => app.setState({ svVisF: Object.assign({}, G, patch) });
    const tG = P.types.find(x => x.code === G.type) || t;
    const modeG = modeVals(tG, G.mode, G.lien, maj);
    const annonceeG = modeG.on === 'visio' ? true : !!G.annoncee;
    sv.pas = { cle: 'visite', question: 'Quelle visite, quand, et qui y va ?', lead: 'Changer le jour prévient l’agenda du consultant ; changer le type recharge sa checklist.',
      types: P.types.filter(x => x.actif !== false).map(x => ({ nom: x.nom, sous: typeSous(x), defaut: x.annoncee === false ? 'inopinée d’office' : 'annoncée d’office', on: tG && x.code === tG.code, choisir: () => maj({ type: x.code, annoncee: x.annoncee !== false || x.mode === 'visio', mode: x.mode === 'au_choix' ? G.mode : (x.mode || 'sur_place') }) })),
      mode: Object.assign(modeG, { odjParti: modeG.on === 'visio' && !!P.odj.envoyeLe ? 'L’ordre du jour est déjà parti : s’il change, il repart aux participants avec le nouveau lien.' : '' }),
      visio: modeG.on === 'visio' ? visioVals(app, { cle: 'v:' + id, shop: v.shop, visite: id, consultants: d.consultants || [] }) : null,
      annoncee: annonceeG, annoncer: () => maj({ annoncee: true }), inopiner: () => maj({ annoncee: false, mode: 'sur_place' }), inopineeOff: modeG.on === 'visio' ? 'Une visio est toujours annoncée' : '',
      annonceeSous: annonceeG ? 'il reçoit l’ordre du jour et voit la visite sur sa page' : 'il n’est pas prévenu : la visite n’apparaît pas sur sa page',
      date: G.date, setDate: e => maj({ date: e.target.value }), heure: G.heure, setHeure: e => maj({ heure: e.target.value }), duree: G.duree, setDuree: e => maj({ duree: e.target.value }),
      consultants: (d.consultants || []).map(c => ({ v: c.id, nom: c.nom, on: c.id === G.consultant })), setCons: e => maj({ consultant: e.target.value }),
      busy: !!S.svBusy, action: 'Enregistrer et revenir au dossier', valider: () => enregistrerVisite(Object.assign({}, G, { annoncee: annonceeG, mode: modeG.on }), 'dossier') };
  } else if (ouverte === 'dossier') {
    sv.pas = { cle: 'dossier', question: 'Que doit emporter ' + (v.consultantNom || 'le consultant') + ' sur la tablette ?', lead: 'Tout s’est assemblé seul depuis la fiche de ' + f.court + '. Décochez ce qui ne doit pas partir, ajoutez vos demandes : la fiche à droite suit chaque choix.',
      prep: p, consultant: v.consultantNom || 'le consultant', busy: !!S.svBusy,
      continuer: () => prepSauver(app, id, prepForm(app, id, P), false, false, 'envoi'), enregistrer: p.enregistrer };
  } else if (ouverte === 'envoi') {
    sv.pas = { cle: 'envoi', question: envoyeeLe ? 'Le dossier est sur la tablette' : 'Tout est prêt : on envoie ?', lead: envoyeeLe ? 'Envoyé le ' + fmtDH(envoyeeLe) + '. Un nouvel envoi remplace le dossier sur la tablette.' : 'Un seul bouton : le dossier part sur la tablette de ' + fin(consN) + (p.annoncee ? ' L’ordre du jour part tout seul au franchisé, ou maintenant si vous préférez.' : ''),
      recap: [{ ic: 'tab', t: 'Sur la tablette de ' + consN, s: inclus.length + ' bloc' + (inclus.length > 1 ? 's' : '') + ' du dossier · ' + pl(dem.length, 'demande') + ' en tête de sa checklist' + (p.note ? ' · votre mot' : '') },
        { ic: 'mail', t: p.annoncee ? 'Au franchisé de ' + f.court : 'Au franchisé : rien', s: p.odj, ko: !!p.sansAdresse }],
      sansAdresse: p.sansAdresse, odjMaintenant: p.odjMaintenant, busy: !!S.svBusy,
      envoyer: p.envoyer, libelle: envoyeeLe ? 'Renvoyer le dossier sur la tablette' : 'Envoyer sur la tablette' };
  } else if (ouverte === 'tablette') {
    const nonFaite = ['planifiee', 'confirmee'].includes(v.statut) && v.prevu_le < auj();
    sv.pas = { cle: 'tablette', question: faite ? 'La visite est faite' : (v.statut === 'en_cours' ? 'La visite est en cours' : 'Rien à faire ici pendant la visite'),
      lead: faite ? 'Le brouillon du rapport est revenu de la tablette le ' + fmtDH(v.termine_a) + '. Il attend à l’étape 5.'
        : v.statut === 'en_cours' ? consN + ' contrôle ' + f.court + ' depuis ' + fmtDH(v.commence_a) + '. Le brouillon du rapport reviendra tout seul.'
        : nonFaite ? 'La date est passée et la visite n’a pas été faite. Reprogrammez-la à l’étape 2, ou ouvrez la tablette du consultant.'
        : consN + ' ouvrira la visite sur sa tablette le ' + fmtDJ(v.prevu_le) + ' à ' + v.debut_h + '. Le brouillon du rapport reviendra tout seul ici.',
      ko: nonFaite, tablette: () => app.setState({ screen: 'suiviTablette', svTabCons: v.consultant }), suite: faite ? () => app.setState({ svPas: 'rapport' }) : null };
  } else if (ouverte === 'rapport') {
    rapVals(app, sv, id);
    sv.pas = { cle: 'rapport', question: rapportEnvoye ? 'Le rapport est parti' : 'Adapter le rapport et l’envoyer', lead: rapportEnvoye ? 'Il est sur la page du franchisé ; vous pouvez le relire ou renvoyer le courriel.' : (sv.rap && sv.rap.lead) || 'Le brouillon de la tablette, relu au bureau : choisissez ce qui part au franchisé, ce qui reste interne, puis envoyez.', rap: sv.rap };
  } else {
    sv.pas = { cle: 'corrections', question: corr.length ? 'Les photos de correction de ' + f.court : 'Aucune correction en attente', lead: corr.length ? 'La photo du franchisé, à côté de celle de la visite : acceptez, ou renvoyez avec un nouveau délai.' : 'Les photos du franchisé arriveront ici, une par point ouvert.' };
    pointsVals(app, sv, { corrections: corr, points: (d.points || []).filter(q => String(q.shop) === String(v.shop)) });
    sv.pas.corrections = sv.corrections; sv.pas.points = sv.points;
  }
  // La fiche vivante.
  const rapLe = v.rapportEnvoyeLe || null;
  sv.fiche = { titre: f.court + ' · ' + (t ? t.nom : ''), sous: fmtDJ(v.prevu_le) + ' · ' + v.debut_h + ' – ' + finH(v.debut_h, v.duree_min) + ' · ' + consN,
    puces: [p.annoncee ? 'annoncée' : 'inopinée', v.duree_min + ' min' + (t && t.points ? ' · ' + t.points + ' points' : ''),
      { t: rapportEnvoye ? 'rapport envoyé' : faite ? 'rapport à adapter' : envoyeeLe ? 'sur la tablette' : 'dossier en cours', neuf: true }],
    dest: [
      { ic: 'tab', qui: consN + ', sur sa tablette', quoi: 'le dossier (' + inclus.length + ' bloc' + (inclus.length > 1 ? 's' : '') + '), ' + pl(dem.length, 'demande') + ' en tête de sa checklist' + (p.note ? ', votre mot' : ''), quand: envoyeeLe ? 'envoyé ' + fmtD(envoyeeLe) : 'à l’envoi · étape 4' },
      p.annoncee ? { ic: 'mail', qui: 'Le franchisé de ' + f.court + ', courriel et sa page', quoi: 'l’ordre du jour en ' + String(P.odj.langueNom || 'français').toLowerCase() + ' : le jour, l’heure, ' + consN + (demOdj.length ? ' et ' + pl(demOdj.length, 'sujet') : ''), quand: P.odj.envoyeLe ? 'envoyé ' + fmtD(P.odj.envoyeLe) : (P.odj.auto ? fmtDJ(P.odj.prevuLe) : 'à la main'), ko: !!p.sansAdresse }
        : { ic: 'mail', qui: 'Le franchisé de ' + f.court, quoi: 'rien : la visite est inopinée, elle n’apparaît pas sur sa page', quand: '', off: true },
      { ic: 'lock', qui: 'Le bureau et ' + consN + ' seulement', quoi: [internes.map(b => b.titre.toLowerCase()).join(', '), p.note ? 'votre mot' : '', dem.length - demOdj.length ? pl(dem.length - demOdj.length, 'demande') + ' interne' + (dem.length - demOdj.length > 1 ? 's' : '') : ''].filter(Boolean).join(', ') || 'rien de plus', quand: '' }],
    odj: p.annoncee ? { sujet: P.odj.sujet, texte: P.odj.texte, langue: P.odj.langueNom, sujets: demOdj.map(q => q.libelle) } : null,
    suite: suiteDe(d, { annoncee: p.annoncee, date: v.prevu_le, heure: v.debut_h, consultant: consN, odjLe: P.odj.envoyeLe, faite, rapportLe: rapLe }),
    qr: v.statut === 'annulee' ? null : (() => { const lien = lienControle(v.id); return { id: v.id, lien, svg: qrSvg(app, lien), faite,
      copier: () => { const ok = () => message(app, 'Lien du contrôle copié.'); try { navigator.clipboard.writeText(lien).then(ok, () => message(app, lien)); } catch (e) { message(app, lien); } } }; })(),
    pied: rapportEnvoye ? 'Rapport envoyé' + (corr.length ? ' · ' + pl(corr.length, 'correction') + ' à valider' : '') : faite ? 'Visite faite · reste le rapport' : envoyeeLe ? 'Dossier sur la tablette · la visite suit' : 'Magasin, visite' + (inclus.length ? ' et dossier' : '') + ' prêts · reste l’envoi' };
}
/* Le formulaire du dossier tel qu'il est à l'écran (repris de prepVals). */
function prepForm(app, id, d){
  const S = app.state;
  return S.svPrepF && String(S.svPrepF.id) === String(id) ? S.svPrepF
    : { id, blocs: Object.fromEntries(d.dossier.map(b => [b.cle, !!b.inclus])), points: d.prep.points.map(p => ({ libelle: p.libelle, odj: p.odj, source: p.source })), annoncee: d.annoncee, type: d.visite.type, note: d.prep.note || '' };
}

/* Préparer : le dossier, ce que la tablette emportera, l'ordre du jour. */
function prepVals(app, sv, id){
  const S = app.state; const path = '/suivi/preparation?visite=' + id;
  charge(app, 'svPrep', path, false);
  const d = lu(app, 'svPrep', path);
  if (!d) { sv.prep = { chargement: true }; return; }
  if (d.error) { sv.prep = { indispo: 'La préparation ne se lit pas : ' + d.error }; return; }
  const F = S.svPrepF && String(S.svPrepF.id) === String(id) ? S.svPrepF
    : { id, blocs: Object.fromEntries(d.dossier.map(b => [b.cle, !!b.inclus])), points: d.prep.points.map(p => ({ libelle: p.libelle, odj: p.odj, source: p.source })), annoncee: d.annoncee, type: d.visite.type, note: d.prep.note || '' };
  const maj = patch => app.setState({ svPrepF: Object.assign({}, F, patch) });
  const majPt = (i, patch) => { const pts = F.points.slice(); pts[i] = Object.assign({}, pts[i], patch); maj({ points: pts }); };
  const t = d.types.find(x => x.code === F.type) || d.type;
  const v = d.visite;
  sv.prep = {
    titre: d.magasin.court + ' · ' + (t ? t.nom : '') + ' · ' + fmtDJ(v.prevu_le) + ' · ' + v.debut_h + '–' + finH(v.debut_h, v.duree_min) + ' · ' + (v.consultantNom || 'consultant à choisir'),
    roles: 'Prépare : ' + (d.roles.prepareNom || '—') + ' · dossier attendu le ' + fmtDJ(d.prepDu) + ' · adapte le rapport : ' + (d.roles.adapteNom || '—'),
    envoyee: d.tablette.envoyeeLe ? 'Envoyé sur la tablette le ' + fmtDH(d.tablette.envoyeeLe) + '. Un nouvel envoi remplace le dossier.' : null,
    // Le bloc du fil du franchisé (b.cockpit) reste au cockpit : pas de case, il ne part jamais sur la tablette.
    dossier: d.dossier.map(b => ({ titre: b.titre, source: BLOCS_LIB[b.cle] || '', lignes: b.lignes, motif: b.motif, alerte: b.alerte, interne: b.interne, cockpit: !!b.cockpit, inclus: !b.cockpit && !!F.blocs[b.cle],
      basculer: b.cockpit ? null : () => maj({ blocs: Object.assign({}, F.blocs, { [b.cle]: !F.blocs[b.cle] }) }) })),
    types: d.types.filter(x => x.actif !== false).map(x => ({ v: x.code, nom: x.nom + (x.annoncee ? '' : ' · inopiné'), on: x.code === F.type })),
    setType: e => { const x = d.types.find(y => y.code === e.target.value); maj({ type: e.target.value, annoncee: x ? x.annoncee : F.annoncee }); },
    typeSous: t ? t.duree + ' min · ' + (t.dynamique === 'plans' ? 'checklist : les plans ouverts' : t.dynamique === 'ko' ? 'checklist : les non-conformes de la dernière visite' : pl(t.points, 'point')) : '',
    annoncee: !!F.annoncee, annoncer: () => maj({ annoncee: true }), inopiner: () => maj({ annoncee: false }),
    points: F.points.map((p, i) => ({ libelle: p.libelle, odj: !!p.odj, source: p.source, setLib: e => majPt(i, { libelle: e.target.value }), basculerOdj: () => majPt(i, { odj: !p.odj }), retirer: () => maj({ points: F.points.filter((_, j) => j !== i) }) })),
    ajouter: () => maj({ points: F.points.concat([{ libelle: '', odj: true, source: 'bureau' }]) }),
    note: F.note, setNote: e => maj({ note: e.target.value }),
    odj: d.odj.envoyeLe ? 'Envoyé le ' + fmtDH(d.odj.envoyeLe) + ' à ' + (d.odj.adresse || '—') + '.'
      : (!F.annoncee ? 'Visite inopinée : rien ne part au franchisé, il ne la voit pas sur sa page.'
        : (d.odj.auto ? 'Part tout seul le ' + fmtDJ(d.odj.prevuLe) + ' (' + (d.odj.adresse || 'adresse inconnue') + ', ' + d.odj.langueNom.toLowerCase() + ').' : 'Envoi à la main (réglage de Qui fait quoi).')),
    odjSujet: d.odj.sujet, odjTexte: d.odj.texte, odjOuvert: !!S.svOdjOuvert, odjBasculer: () => app.setState({ svOdjOuvert: !S.svOdjOuvert }),
    langue: d.odj.langueNom, sansAdresse: F.annoncee && !d.odj.adresse,
    busy: !!S.svBusy,
    enregistrer: () => prepSauver(app, id, F, false, false), envoyer: () => prepSauver(app, id, F, true, false),
    odjMaintenant: F.annoncee && !d.odj.envoyeLe ? () => prepSauver(app, id, F, false, true) : null
  };
}
function finH(h, min){ const [a, b] = String(h || '09:00').split(':').map(Number); const t = a * 60 + b + Number(min || 0); return String(Math.floor(t / 60) % 24).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0'); }
function prepSauver(app, id, F, envoyer, odj, puis){
  app.setState({ svBusy: true });
  app.api('PUT', '/suivi/preparation/' + id, { blocs: F.blocs, points: F.points.filter(p => (p.libelle || '').trim()), annoncee: F.annoncee, type: F.type, note: F.note, envoyer, odj, qui: 'Cockpit' }).then(r => {
    const ok = r && r.ok !== false && !r.error && r.visite;
    app.setState({ svBusy: false, svPrepF: ok ? null : app.state.svPrepF, svPrep: ok ? { path: '/suivi/preparation?visite=' + id, chargement: false, d: r } : app.state.svPrep,
      svPas: ok ? (puis || (envoyer ? 'tablette' : app.state.svPas)) : app.state.svPas });
    let t = ok ? (envoyer ? 'Dossier envoyé sur la tablette de ' + fin(r.visite.consultantNom || 'consultant') : 'Préparation enregistrée.') : 'Refusé : ' + ((r && r.error) || 'sans réponse');
    if (ok && r.odjEnvoi) { t += r.odjEnvoi.envoye ? ' Ordre du jour envoyé à ' + r.odjEnvoi.a + '.' : ' Ordre du jour non envoyé : ' + r.odjEnvoi.motif + '.'; }
    message(app, t, !ok || !!(r.odjEnvoi && !r.odjEnvoi.envoye));
    relireTableau(app);
  });
}

/* Adapter et envoyer : le brouillon de la tablette, relu au bureau. */
function rapVals(app, sv, id){
  const S = app.state; const path = '/suivi/rapport?visite=' + id;
  charge(app, 'svRap', path, false);
  const d = lu(app, 'svRap', path);
  if (!d) { sv.rap = { chargement: true }; return; }
  if (d.error) { sv.rap = { indispo: 'Le rapport ne se lit pas : ' + d.error }; return; }
  const c = d.contenu;
  // `base` : le formulaire tel qu'il s'est ouvert. Seul ce qui en diffère part au serveur (rapCorps) : un écran ouvert avant
  // que le brouillon de l'IA n'arrive ne l'efface pas en renvoyant ses champs vides.
  const ouvert = () => { const o = { phrase: c.phrase, positif: c.positif, sentiment: c.sentiment, execution: c.execution, clients: c.clients, causes: c.causes.slice(), diagnostic: c.diagnostic, reco: c.reco,
    plans: Object.fromEntries(d.plans.map(p => [p.id, { inclus: p.inclus, titre: p.titre, detail: p.detail || '', priorite: p.priorite, echeance: p.echeance || '' }])),
    photos: Object.fromEntries(d.photos.map(p => [p.id, p.inclus])) }; return Object.assign({ id, base: JSON.parse(JSON.stringify(o)) }, o); };
  const F = S.svRapF && String(S.svRapF.id) === String(id) ? S.svRapF : ouvert();
  const maj = patch => app.setState({ svRapF: Object.assign({}, F, patch) });
  const majPl = (pid, patch) => maj({ plans: Object.assign({}, F.plans, { [pid]: Object.assign({}, F.plans[pid], patch) }) });
  const envoye = d.statut === 'envoye';
  const v = d.visite; const dl = d.delai;
  const inclus = d.plans.filter(p => F.plans[p.id] && F.plans[p.id].inclus);
  sv.rap = {
    titre: d.magasin.court + ' · ' + d.typeNom + ' · ' + fmtDJ(v.prevu_le) + ' · ' + (v.consultantNom || ''),
    envoye, statut: envoye ? 'envoyé le ' + fmtDH(d.envoi.envoyeLe) + (d.envoi.envoyePar ? ' par ' + d.envoi.envoyePar : '') + (d.envoi.luLe ? ' · lu le ' + fmtDH(d.envoi.luLe) : ' · pas encore lu') : 'brouillon de la tablette · ' + fmtDH(v.termine_a),
    delai: !envoye && dl ? (dl.depasse ? 'délai dépassé de ' + duree(dl.resteH) : 'à envoyer avant ' + fmtDH(dl.limite) + ' (reste ' + duree(dl.resteH) + ')') : null, delaiKo: !envoye && dl && (dl.depasse || dl.resteH < 12),
    langue: d.envoi.langueNom, langueFr: d.envoi.langue === 'fr',
    phrase: F.phrase, setPhrase: e => maj({ phrase: e.target.value }),
    positif: F.positif, setPositif: e => maj({ positif: e.target.value }),
    sentiment: [1, 2, 3, 4, 5].map(n => ({ n, on: F.sentiment === n, choisir: () => maj({ sentiment: F.sentiment === n ? null : n }) })),
    execution: Object.keys(EXEC).map(k => ({ nom: EXEC[k], on: F.execution === k, choisir: () => maj({ execution: F.execution === k ? '' : k }) })),
    clients: Object.keys(CLIENTS).map(k => ({ nom: CLIENTS[k], on: F.clients === k, choisir: () => maj({ clients: F.clients === k ? '' : k }) })),
    causes: Object.keys(d.causesDiag).map(k => ({ nom: d.causesDiag[k], on: F.causes.includes(k), choisir: () => maj({ causes: F.causes.includes(k) ? F.causes.filter(x => x !== k) : F.causes.concat([k]) }) })),
    diagnostic: F.diagnostic, setDiagnostic: e => maj({ diagnostic: e.target.value }),
    reco: F.reco, setReco: e => maj({ reco: e.target.value }),
    plans: d.plans.map(p => { const f = F.plans[p.id] || {}; const ia = p.cree_par === VA_IA_PAR; return { id: p.id, modifiable: p.modifiable && !envoye, statut: PLAN_ST[p.statut] || p.statut, statutCls: PLAN_CLS[p.statut] || '', inclus: !!f.inclus,
      titre: f.titre, detail: f.detail, priorite: f.priorite, echeance: f.echeance,
      // Le rapport automatique : l'origine du point en texte (« proposé d'après l'enregistrement » pour ceux de l'IA), le
      // titre qui ouvre l'édition.
      ia, origine: (ia ? 'proposé d’après l’enregistrement' : 'tablette') + (f.echeance ? ' · échéance ' + fmtD(f.echeance) : '') + (p.modifiable ? '' : ' · ' + (PLAN_ST[p.statut] || p.statut)),
      ouvert: S.svRapPlan === p.id, ouvrir: () => app.setState({ svRapPlan: S.svRapPlan === p.id ? null : p.id }),
      basculer: () => majPl(p.id, { inclus: !f.inclus }), setTitre: e => majPl(p.id, { titre: e.target.value }), setDetail: e => majPl(p.id, { detail: e.target.value }),
      setEcheance: e => majPl(p.id, { echeance: e.target.value }), prios: ['P0', 'P1', 'P2'].map(x => ({ v: x, nom: x, on: f.priorite === x })), setPrio: e => majPl(p.id, { priorite: e.target.value }) }; }),
    photos: d.photos.map(p => ({ src: racine() + p.chemin, genre: p.genre, inclus: !!F.photos[p.id], reperes: (p.reperes || []).length, basculer: envoye ? null : () => maj({ photos: Object.assign({}, F.photos, { [p.id]: !F.photos[p.id] }) }) })),
    checklist: d.checklist.ok + ' / ' + d.checklist.total + ' conformes' + (d.checklist.na ? ' · ' + d.checklist.na + ' sans objet' : ''),
    ecarts: d.checklist.ecarts.map(e => e.libelle + (e.reponse ? ' : ' + e.reponse : '') + (e.commentaire ? ' — ' + e.commentaire : '')),
    ck: ckVals(app, id, d, envoye),
    nInclus: inclus.length, nInternes: d.plans.length - inclus.length,
    nIa: d.plans.filter(p => p.cree_par === VA_IA_PAR && p.modifiable && !(F.plans[p.id] && F.plans[p.id].inclus)).length, plansIa: d.plans.some(p => p.cree_par === VA_IA_PAR),
    budget: budgetDe(v.budgetCa),
    score: scoreVals(d.score),
    evaluation: evalVals(d.evaluation),
    outils: outilsVals(d.outils),
    qualite: qualiteVals(d.qualite, app, id, envoye),
    personnel: equipeVals(v.personnel),
    a: d.envoi.a, source: d.envoi.source, copies: d.envoi.copies.map(x => x.nom + (x.email ? '' : ' (sans adresse)')).join(', ') || 'personne',
    envoie: d.roles.envoieNom, adapte: d.roles.adapteNom, smtp: d.envoi.smtp,
    sms: smsVals(d.envoi.sms),
    dernier: d.envoi.dernier ? (d.envoi.dernier.envoye ? 'Dernier courriel : envoyé à ' + d.envoi.dernier.a + ' (' + (d.envoi.dernier.langue || '') + ')' + (d.envoi.dernier.pdf ? ', PDF joint' : ', sans PDF (moteur PDF muet)') + '.' : 'Dernier courriel non parti : ' + d.envoi.dernier.motif + '.') : null,
    sujet: d.apercu.sujet, texte: d.apercu.texte,
    busy: !!S.svBusy,
    enregistrer: () => rapSauver(app, id, F, false), envoyer: () => rapSauver(app, id, F, true),
    l3: rapAuto(app, id, d, F, envoye),
    renvoyer: envoye ? () => rapRenvoyer(app, id) : null,
    voir: () => { app.setState({ svApercu: { chargement: true, titre: 'Le rapport tel que le franchisé le reçoit' } }); readOne('/suivi/rapport/apercu?visite=' + id).then(r => app.setState({ svApercu: { titre: 'Le rapport tel que le franchisé le reçoit · ' + ((r && r.langue) || '').toUpperCase(), html: r && r.html ? r.html : '<p>Aperçu indisponible.</p>' } })); }
  };
  if (sv.rap.l3) { sv.rap.lead = sv.rap.l3.lead; }
}

/* Le rapport automatique (lot 3, 10/12/2026, maquettes consultant/docs/maquettes/types-visite/lot3, apres-rapport*.png) :
 * la transcription à côté du rapport, le brouillon de l'IA validé champ par champ. Null pour une visite sans enregistrement :
 * l'écran est alors celui d'aujourd'hui. Trois états : `brouillon` (la transcription et les champs proposés), `attente` (la
 * transcription en cours : l'envoi attend), `sans` (pas de brouillon : à rédiger à la main, l'envoi est libre). */
const VA_IA_PAR = 'IA (enregistrement)';
const RAP_CHAMPS = { phrase: 'En une phrase', positif: 'Ce qui va bien', sentiment: 'Ressenti', execution: 'Exécution', clients: 'Clients', causes: 'Le vrai problème · causes', diagnostic: 'Vu sur place', reco: 'Recommandation' };
const LANGUES_SON = { fr: 'français', fra: 'français', nl: 'néerlandais', nld: 'néerlandais', dut: 'néerlandais', en: 'anglais', eng: 'anglais', de: 'allemand', deu: 'allemand', ger: 'allemand' };
const dureeSon = s => { if (s == null) { return ''; } const m = Math.round(s / 60); return m < 60 ? m + ' min' : Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0'); };
const hms = s => [Math.floor(s / 3600), Math.floor(s % 3600 / 60), Math.floor(s % 60)].map(n => String(n).padStart(2, '0')).join(':');
const hm = d => String(d || '').slice(11, 16);
function rapAuto(app, id, d, F, envoye){
  const S = app.state, T = d.transcription || null, B = d.brouillon || {};
  const enCours = !!T && ['enregistrement', 'a_transcrire', 'transcrite'].includes(T.statut) && !d.sansBrouillon;
  const etat = enCours ? 'attente' : d.sansBrouillon ? 'sans' : (T || d.brouillon || d.envoiBloque) ? 'brouillon' : null;
  if (!etat) { return null; }
  // Ce qui bloque l'envoi : la raison du serveur ; un champ proposé corrigé ici sera validé par l'enregistrement (Ruling L),
  // il ne compte donc plus.
  const change = k => JSON.stringify(F[k]) !== JSON.stringify((F.base || {})[k]);
  const restants = Object.keys(RAP_CHAMPS).filter(k => B[k] && B[k].statut === 'propose' && !change(k)).length;
  let bloque = envoye ? null : d.envoiBloque || null;
  if (bloque && / à valider$/.test(bloque)) { bloque = !restants ? null : restants === 1 ? '1 champ proposé à valider' : restants + ' champs proposés à valider'; }
  const segs = T && Array.isArray(T.segments) ? T.segments : [];
  const L = { etat, bloque, carte: null, champs: null, lead: null,
    envoiNote: !bloque ? null : etat === 'attente' ? 'Pas d’envoi automatique pendant la transcription.' : 'Ne part pas seul tant qu’un champ proposé n’est pas validé : relance à ' + (d.roles.envoieNom || 'qui envoie') + '.' };
  if (etat === 'attente') {
    L.lead = 'La visite a été enregistrée : le brouillon arrive de la transcription. En attendant, vous pouvez relire celui de la tablette.';
    const der = T.derniereTrancheLe || null;
    const quand = x => (String(x).slice(0, 10) === auj() ? 'à ' : 'le ' + fmtDJ(x) + ' à ') + hm(x);
    let deblocage = '';
    if (der) { const t = new Date(String(der).replace(' ', 'T')); t.setDate(t.getDate() + 1);
      const iso = t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0') + ' ' + String(t.getHours()).padStart(2, '0') + ':' + String(t.getMinutes()).padStart(2, '0');
      deblocage = 'Sans brouillon le ' + fmtDJ(iso) + ' à ' + hm(iso) + ', l’envoi se débloque.'; }
    L.carte = { mini: 'en cours', lignes: [{ b: 'Transcription en cours' },
      { mu: T.statut === 'transcrite' ? 'Son transcrit' + (T.duree ? ' : ' + dureeSon(T.duree) : '') + ' ; le brouillon suit.' : 'Son reçu' + (der ? ', la dernière tranche ' + quand(der) : '') + ' ; le brouillon suit.' }]
      .concat(deblocage ? [{ mu: deblocage }] : []) };
    return L;
  }
  if (etat === 'sans') {
    const raison = !T ? 'Aucun son reçu.' : T.statut === 'echec' ? (segs.length ? 'L’IA n’a pas répondu' : 'ElevenLabs n’a pas répondu') + ', deux essais. Noté au journal.' : 'Aucun brouillon 24 h après la dernière tranche.';
    L.carte = { mini: '', lignes: [{ ko: 'Pas de brouillon : à rédiger à la main' }, { mu: raison }] };
    return L;
  }
  // Le brouillon : chaque champ, son état, ses passages dans la transcription.
  const dureeT = T ? dureeSon(T.duree) : '';
  L.lead = 'Le brouillon écrit d’après l’enregistrement' + (dureeT ? ' (' + dureeT + ')' : '') + ', relu au bureau : validez ou corrigez chaque champ proposé, puis envoyez.';
  const sel = S.svRapSel && String(S.svRapSel.id) === String(id) && B[S.svRapSel.champ] ? S.svRapSel.champ : null;
  const vus = new Set(sel ? (B[sel].passages || []) : []);
  const voir = k => () => { app.setState({ svRapSel: { id, champ: k } }); setTimeout(() => { if (typeof document === 'undefined') { return; }
    const box = document.querySelector('.sva-l3-segs'), e = box && box.querySelector('.vu'); if (box && e && box.scrollHeight > box.clientHeight) { box.scrollTop = e.offsetTop - box.offsetTop - 8; } }, 50); };
  const valeurTxt = (k, x) => k === 'execution' ? EXEC[x] || '' : k === 'clients' ? CLIENTS[x] || '' : k === 'causes' ? (Array.isArray(x) ? x.map(c => d.causesDiag[c] || c).join(', ') : '')
    : k === 'sentiment' ? (x ? x + ' / 5' : '') : String(x == null ? '' : x);
  const rempli = x => x != null && x !== '' && x !== 0 && !(Array.isArray(x) && !x.length);
  L.champs = {};
  Object.keys(RAP_CHAMPS).forEach(k => {
    const e = B[k];
    if (!e) { L.champs[k] = k !== 'phrase' && rempli(F[k]) ? { tablette: true } : null; return; }
    const n = Array.isArray(e.passages) ? e.passages.length : 0;
    L.champs[k] = { st: e.statut, foc: sel === k, passages: n ? pl(n, 'passage') : '', voir: n && segs.length ? voir(k) : null,
      qui: e.statut === 'valide' ? [e.par || '', e.le ? fmtD(e.le) + ' ' + hm(e.le) : ''].filter(Boolean).join(' · ') : '',
      propose: e.statut === 'a_cote' ? valeurTxt(k, e.valeur) : '',
      valider: e.statut === 'propose' && !envoye ? () => rapSauver(app, id, F, false, { valides: [k] }, 'Champ validé.') : null,
      reprendre: e.statut === 'a_cote' && !envoye ? () => rapSauver(app, id, F, false, { repris: [k] }, 'Proposition reprise.') : null };
  });
  if (T) {
    const roles = T.locuteurs || {}, ordre = [];
    segs.forEach(g => { if (!ordre.includes(g.locuteur)) { ordre.push(g.locuteur); } });
    // Le franchisé par son nom, celui du magasin (`magasin.fr`, l'exploitant) ; « Franchisé » quand le magasin n'en a pas.
    const v = d.visite || {}, franchise = (d.magasin && d.magasin.fr) || 'Franchisé';
    const voix = l => roles[l] === 'consultant' ? { nom: v.consultantNom || 'Consultant', cls: 'c' } : roles[l] === 'franchise' ? { nom: franchise, cls: 'f' } : { nom: 'Voix ' + (ordre.indexOf(l) + 1), cls: 'e' };
    const langue = T.langue ? LANGUES_SON[String(T.langue).toLowerCase()] || T.langue : '';
    L.carte = { mini: [dureeT, ordre.length ? ordre.length + ' voix' : '', langue].filter(Boolean).join(' · '),
      sel: sel ? { nom: RAP_CHAMPS[sel], n: pl(vus.size, 'passage') } : null, tout: () => app.setState({ svRapSel: null }),
      segments: segs.map((g, i) => Object.assign({ h: hms(Number(g.debut) || 0), texte: g.texte || '', vu: vus.has(i) }, voix(g.locuteur))),
      efface: T.audioEffaceLe ? 'Le son a été effacé le ' + fmtD(T.audioEffaceLe) + ' à ' + hm(T.audioEffaceLe) + ', la transcription faite.' : '' };
  }
  return L;
}
/** Le score de la visite (maquette A) et l'écart à la précédente comparable, module par module. */
function scoreVals(sc){
  if (!sc || !sc.actuel || sc.actuel.score == null) { return null; }
  const a = sc.actuel, p = sc.precedent ? sc.precedent.score : null;
  const avant = {}; ((p && p.modules) || []).forEach(m => { avant[m.id] = m.score; });
  const ec = d => d == null ? null : { txt: (d > 0 ? '+' : d < 0 ? '−' : '±') + Math.abs(d), cls: d > 0 ? 'ok' : d < 0 ? 'ko' : 'mu' };
  const ton = x => x >= 85 ? 'ok' : x >= 70 ? 'att' : 'ko';
  return { score: a.score, n: a.n, ton: ton(a.score),
    prec: p ? 'visite du ' + fmtD(sc.precedent.le) + ' : ' + p.score : 'première visite notée', ecart: p ? ec(a.score - p.score) : null,
    modules: a.modules.map(m => ({ nom: m.nom, score: m.score, ton: ton(m.score), ecart: avant[m.id] != null ? ec(m.score - avant[m.id]) : null })) };
}
/** L'équipe en poste notée à la tablette (05/11/2026) : interne au bureau. Chaque personne, sa note, ses trois contrôles, sa remarque. */
function equipeVals(pe){
  const L = pe && Array.isArray(pe.personnes) ? pe.personnes : [];
  if (!L.length) { return null; }
  const ton = x => x == null ? 'mu' : x >= 4 ? 'ok' : x === 3 ? 'att' : 'ko';
  const ck = (x, nom) => x === 1 ? { nom, cls: 'ok', txt: '✓ ' + nom } : x === 0 ? { nom, cls: 'ko', txt: '✗ ' + nom } : null;
  const vus = L.filter(p => p.vu !== false), n = vus.map(p => p.note).filter(x => x >= 1);
  return { moyenne: n.length ? (n.reduce((a, b) => a + b, 0) / n.length).toFixed(1).replace('.', ',') : '—', nVus: vus.length, nPasVus: L.length - vus.length,
    personnes: L.map(p => ({ nom: p.nom, heures: p.heures || '', pasVu: p.vu === false, note: p.note ? p.note + ' / 5' : '—', ton: ton(p.note), com: p.com || '',
      checks: [ck(p.tenue, 'tenue'), ck(p.sbam, 'SBAM'), ck(p.xp, 'XP client')].filter(Boolean) })) };
}
/**
 * L'évaluation rapide de fin de visite (05/11/2026) : le radar dessiné par le serveur (le même que dans le PDF), la moyenne
 * face à la précédente, chaque axe avec sa note, l'écart et le commentaire.
 */
/* La relecture au bureau (18/12/2026, maquette consultant/docs/maquettes/checklist-franchise-ia, src/rapport_relecture.php). */
/** La réponse d'un point lue : le choix ou le nombre, sinon la note, la valeur, l'état. */
function ckReponse(p){
  if (p.reponse) { return p.reponse; }
  if (p.note != null) { return p.note + ' / 5'; }
  if (p.valeur != null) { return p.valeur + ' %'; }
  return p.etat === 'ok' ? 'Conforme' : p.etat === 'ko' ? 'Écart' : p.etat === 'na' ? 'Sans objet' : '';
}
/** Un appel de la relecture : le rapport relu remplace l'écran ; `fait` dit ce qui s'est passé. */
function rrlAppel(app, id, chemin, corps, fait, puis){
  app.setState({ svRrlBusy: chemin });
  return app.api('POST', '/suivi/rapport/' + id + '/' + chemin, corps).then(r => {
    const ok = r && r.ok !== false && !r.error;
    app.setState({ svRrlBusy: null });
    if (!ok) { message(app, (chemin === 'corriger' ? 'L’IA n’a pas corrigé : ' : 'Refusé : ') + ((r && r.error) || 'sans réponse'), true); return null; }
    if (r.visite) { app.setState({ svRap: { path: '/suivi/rapport?visite=' + id, chargement: false, d: r } }); }
    if (puis) { puis(r); }
    if (fait) { message(app, fait); }
    return r;
  });
}
/**
 * La carte « La checklist » : tous les points, module par module, avec la réponse et le commentaire ; « Corriger via IA »
 * (orthographe et mise en forme des commentaires, Sam : « valider, c'est tout ») propose dans des cases, « Valider » les garde.
 */
function ckVals(app, id, d, envoye){
  const S = app.state, pts = d.checklist.points || [];
  const P = S.svCkIa && String(S.svCkIa.id) === String(id) ? S.svCkIa : null;
  const coms = {}; pts.forEach(p => { if ((p.commentaire || '').trim()) { coms[p.ref] = p.commentaire; } });
  const mods = []; const par = {};
  pts.forEach(p => {
    if (!par[p.module]) { par[p.module] = { nom: p.moduleNom || p.module, points: [] }; mods.push(par[p.module]); }
    const prop = P && Object.prototype.hasOwnProperty.call(P.textes, p.ref) ? P.textes[p.ref] : null;
    par[p.module].points.push({ libelle: p.libelle, rep: ckReponse(p), cls: p.etat === 'na' ? 'mu' : p.nc ? 'ko' : p.fait ? 'ok' : 'mu', com: p.commentaire || '', corrige: !!p.corrige,
      prop, setProp: prop == null ? null : e => app.setState({ svCkIa: Object.assign({}, P, { textes: Object.assign({}, P.textes, { [p.ref]: e.target.value }) }) }) });
  });
  const busy = S.svRrlBusy === 'corriger' && !!S.svCkIaEnCours;
  return { modules: mods, nProp: P ? Object.keys(P.textes).length : 0, busy, occupe: !!S.svRrlBusy,
    ia: !envoye && !P && Object.keys(coms).length ? () => {
      app.setState({ svCkIaEnCours: true });
      rrlAppel(app, id, 'corriger', { textes: coms }, null, r => {
        const ch = {}; Object.keys(r.textes || {}).forEach(k => { if (r.textes[k] !== coms[k]) { ch[k] = r.textes[k]; } });
        app.setState({ svCkIaEnCours: false, svCkIa: Object.keys(ch).length ? { id, textes: ch } : null });
        message(app, Object.keys(ch).length ? pl(Object.keys(ch).length, 'commentaire') + ' corrigé' + (Object.keys(ch).length > 1 ? 's' : '') + ' : relisez, puis validez.' : 'Rien à corriger.');
      }).then(r => { if (!r) { app.setState({ svCkIaEnCours: false }); } });
    } : null,
    valider: P && !envoye ? () => rrlAppel(app, id, 'commentaires', { commentaires: P.textes, qui: 'Cockpit' }, 'Commentaires validés.', () => app.setState({ svCkIa: null })) : null,
    annuler: P ? () => app.setState({ svCkIa: null }) : null };
}
/**
 * La revue du contrôle qualité (18/12/2026, Sam : « le but n'est pas de changer la note des contrôles qualité, c'est demander
 * au franchisé pourquoi ça a été fait comme ça, rajouter une note (corriger l'orthographe et mettre en forme via IA), valider,
 * c'est tout ») : pour chaque produit, sa photo et son score (lus), la note « Pourquoi ? », « Corriger via IA », « Valider ».
 */
function qualiteVals(q, app, id, envoye){
  if (!q || !q.controles || !q.controles.length) { return null; }
  const S = app ? app.state : {};
  const F = S.svQcF && String(S.svQcF.id) === String(id) ? S.svQcF : { id, txt: {}, edit: {} };
  const maj = patch => app.setState({ svQcF: Object.assign({}, F, patch) });
  const nf = x => String(x).replace('.', ',');
  return { titre: q.titre || 'Revue du contrôle qualité', moyenne: q.moyenne != null ? nf(q.moyenne) + ' / 5' : '',
    lignes: q.controles.map(k => {
      const cid = String(k.id), note = k.note || '';
      const edition = !envoye && (!note || !!F.edit[cid]);
      const val = Object.prototype.hasOwnProperty.call(F.txt, cid) ? F.txt[cid] : note;
      const fin = () => { const t = Object.assign({}, F.txt), e = Object.assign({}, F.edit); delete t[cid]; delete e[cid]; app.setState({ svQcF: Object.assign({}, F, { txt: t, edit: e }) }); };
      return { src: k.photoUrl ? API_BASE + k.photoUrl : null, produit: k.produit, score: k.score != null ? k.score + ' / 5' : '—', cls: k.score == null ? 'mu' : k.score >= 3 ? 'ok' : 'ko',
        note, edition, val, ia: !!F.ia && F.ia[cid], busy: S.svRrlBusy === 'qualite' || S.svRrlBusy === 'corriger',
        setVal: e => maj({ txt: Object.assign({}, F.txt, { [cid]: e.target.value }) }),
        corriger: edition && val.trim() ? () => rrlAppel(app, id, 'corriger', { textes: { ['q:' + cid]: val } }, null, r => {
          const t = (r.textes || {})['q:' + cid];
          if (t && t !== val) { maj({ txt: Object.assign({}, F.txt, { [cid]: t }), ia: Object.assign({}, F.ia || {}, { [cid]: true }) }); message(app, 'Note corrigée : relisez, puis validez.'); } else { message(app, 'Rien à corriger.'); }
        }) : null,
        valider: edition ? () => rrlAppel(app, id, 'qualite', { controle: k.id, texte: val, qui: 'Cockpit' }, val.trim() ? 'Note validée.' : 'Note retirée.', fin) : null,
        modifier: !envoye && note && !F.edit[cid] ? () => maj({ edit: Object.assign({}, F.edit, { [cid]: true }) }) : null };
    }) };
}
/** Les outils de gestion (17/11/2026) : le score, l'écart à l'audit précédent, chaque outil jugé, le rappel. */
function outilsVals(o){
  if (!o || !o.lignes) { return null; }
  const P = o.precedent; const d = o.score != null && P && P.score != null ? o.score - P.score : null;
  const CLS = { ok: 'ok', part: 'att', ko: 'ko', na: 'mu' };
  return { score: o.score == null ? '—' : o.score, ton: o.score == null ? 'mu' : o.score >= 80 ? 'ok' : o.score >= 50 ? 'att' : 'ko',
    prec: P ? 'audit du ' + fmtD(P.le) + ' : ' + (P.score == null ? '—' : P.score + ' / 100') : 'premier audit du magasin',
    ecart: d == null ? null : { txt: (d > 0 ? '+' : d < 0 ? '−' : '±') + Math.abs(d), cls: d > 0 ? 'ok' : d < 0 ? 'ko' : 'mu' },
    rappelLu: o.rappelLu ? 'rappel lu avec le franchisé à ' + String(o.rappelLu).slice(11, 16) : 'rappel pas coché à la tablette',
    rappel: o.rappel || '', lignes: o.lignes.map(l => ({ nom: l.nom, verdict: l.verdict, cls: CLS[l.v] || 'mu', com: l.com || '', lu: l.lu || '' })) };
}
function evalVals(ev){
  if (!ev || !ev.axes) { return null; }
  const nf = x => x == null ? '—' : Number(x).toFixed(1).replace('.', ',');
  const ec = (d, entier) => d == null ? null : { txt: (d > 0 ? '+' : d < 0 ? '−' : '±') + (entier ? Math.abs(d) : nf(Math.abs(Math.round(d * 10) / 10))), cls: d > 0 ? 'ok' : d < 0 ? 'ko' : 'mu' };
  const ton = x => x == null ? 'mu' : x >= 4 ? 'ok' : x === 3 ? 'att' : 'ko';
  const P = ev.precedent;
  return { svg: ev.svg, moyenne: nf(ev.moyenne),
    prec: P ? 'visite du ' + fmtD(P.le) + ' : ' + nf(P.moyenne) + ' / 5' : 'première évaluation',
    ecart: P && P.moyenne != null && ev.moyenne != null ? ec(ev.moyenne - P.moyenne) : null,
    axes: ev.axes.map(a => ({ nom: a.nom, note: a.note == null ? '—' : a.note + ' / 5', ton: ton(a.note), com: a.com || '',
      ecart: a.note != null && a.avant != null ? ec(a.note - a.avant, true) : null })) };
}
/** Le CA sous le budget, noté à la tablette avec le franchisé : les écarts, le pourquoi, ses trois pistes et l'échéance. */
function budgetDe(bc){
  if (!bc || (!bc.pourquoi && !(bc.pistes || []).some(p => p && p.trim()))) { return null; }
  const NOM = { semaine: 'Semaine', mois: 'Mois', trimestre: 'Trimestre', annee: 'Année' };
  const pct = e => (e > 0 ? '+' : e < 0 ? '−' : '') + String(Math.abs(e)).replace('.', ',') + ' %';
  const jm = d => d ? d.slice(8, 10) + '/' + d.slice(5, 7) : '';
  return { ecarts: Object.keys(bc.ecarts || {}).map(k => NOM[k] + ' ' + pct(bc.ecarts[k])).join(' · '), arrete: bc.arrete ? 'arrêté au ' + jm(bc.arrete) : '',
    pourquoi: bc.pourquoi || '', pistes: (bc.pistes || []).filter(p => p && p.trim()),
    horizon: bc.horizon === 'trimestre' ? 'pour la fin du trimestre' : bc.horizon === 'mois' ? 'pour le mois prochain' : '', echeance: bc.echeance ? 'd’ici le ' + jm(bc.echeance) : '',
    complet: !!bc.complet, qui: bc.qui || '' };
}
/**
 * Le SMS de la validation (11/11/2026) : au franchisé quand le rapport part, en copie à Sam. Ce qui partira (le GSM, d'où il
 * vient, la copie) et ce qui est parti.
 */
function smsVals(s){
  if (!s) { return null; }
  const copie = s.copies && s.copies.length ? ' · copie à ' + s.copies.join(', ') : '';
  const D = s.dernier;
  return { a: !s.actif ? 'coupé dans Qui fait quoi' : s.tel ? s.tel + (s.source && s.source !== 'Qui fait quoi' ? ' (' + s.source + ')' : '') + copie : 'aucun GSM — réglez-le dans Qui fait quoi',
    ko: !!s.actif && !s.tel, sansFournisseur: !!s.actif && !s.fournisseur,
    dernier: D ? (D.envoye ? 'SMS parti au ' + D.lisible + (D.le ? ' le ' + fmtDH(D.le) : '') + smsCopiesTxt(D.copies) + '.' : 'SMS non parti : ' + (D.motif || '—') + '.') : null };
}
function smsCopiesTxt(c){
  return c && c.length ? ', copie à ' + c.map(x => x.nom + (x.envoye ? '' : ' (non partie : ' + (x.motif || '—') + ')')).join(', ') : '';
}
/**
 * Le corps du PUT /suivi/rapport : seulement ce qui a changé depuis l'ouverture de l'écran (`F.base`, Ruling P) — les champs,
 * les points et les photos touchés —, plus `plus` (`valides`, `repris` du brouillon de l'IA). Le serveur n'écrit que ce
 * qu'il reçoit : un brouillon arrivé pendant que l'écran était ouvert n'est pas effacé par des champs restés vides.
 */
function rapCorps(F, plus){
  const B = F.base || {}, o = {};
  const diff = (a, b) => JSON.stringify(a) !== JSON.stringify(b);
  ['phrase', 'positif', 'sentiment', 'execution', 'clients', 'causes', 'diagnostic', 'reco'].forEach(k => { if (diff(F[k], B[k])) { o[k] = F[k]; } });
  const plans = Object.keys(F.plans).filter(id => diff(F.plans[id], (B.plans || {})[id])).map(id => Object.assign({ id: Number(id) }, F.plans[id]));
  if (plans.length) { o.plans = plans; }
  const photos = {}; Object.keys(F.photos).forEach(id => { if (F.photos[id] !== (B.photos || {})[id]) { photos[id] = F.photos[id]; } });
  if (Object.keys(photos).length) { o.photos = photos; }
  return Object.assign(o, plus || {}, { qui: 'Cockpit' });
}
function rapSauver(app, id, F, envoyer, plus, fait){
  app.setState({ svBusy: true });
  app.api('PUT', '/suivi/rapport/' + id, rapCorps(F, plus)).then(r => {
    const ok = r && r.ok !== false && !r.error && r.visite;
    if (!ok) { app.setState({ svBusy: false }); message(app, 'Refusé : ' + ((r && r.error) || 'sans réponse'), true); return; }
    if (!envoyer) { app.setState({ svBusy: false, svRapF: null, svRap: { path: '/suivi/rapport?visite=' + id, chargement: false, d: r } }); message(app, fait || 'Rapport enregistré.'); relireTableau(app); return; }
    app.api('POST', '/suivi/rapport/' + id + '/envoyer', { qui: 'Cockpit' }).then(e => {
      const ok2 = e && e.ok !== false && !e.error && e.visite;
      // Refusé (409 : un champ proposé, la transcription en cours) : l'écran montre le rapport tel que le PUT vient de l'écrire.
      app.setState({ svBusy: false, svRapF: null, svRap: { path: '/suivi/rapport?visite=' + id, chargement: false, d: ok2 ? e : r } });
      if (!ok2) { message(app, 'Envoi refusé : ' + ((e && e.error) || 'sans réponse'), true); return; }
      const en = e.envoi || {};
      message(app, 'Rapport envoyé : ' + pl(e.ouverts, 'point') + ' ouvert' + (e.ouverts > 1 ? 's' : '') + ' chez le franchisé' + (e.internes ? ', ' + e.internes + ' gardé' + (e.internes > 1 ? 's' : '') + ' en interne' : '') + '. '
        + (en.envoye ? 'Courriel parti à ' + en.a + (en.copies && en.copies.length ? ', copie à ' + en.copies.join(', ') : '') + (en.pdf ? ', PDF joint.' : ', sans PDF.') : 'Courriel non parti : ' + (en.motif || '—') + ' — le rapport est sur sa page.')
        + (e.sms ? (e.sms.envoye ? ' SMS au ' + e.sms.lisible + smsCopiesTxt(e.sms.copies) + '.' : ' SMS non parti : ' + (e.sms.motif || '—') + '.') : ''), !en.envoye || !!(e.sms && !e.sms.envoye));
      relireTableau(app);
    });
  });
}
function rapRenvoyer(app, id){
  app.setState({ svBusy: true });
  app.api('POST', '/suivi/rapport/' + id + '/envoyer', { qui: 'Cockpit', renvoyer: true }).then(e => {
    app.setState({ svBusy: false });
    const en = (e && e.envoi) || {};
    message(app, en.envoye ? 'Courriel renvoyé à ' + en.a + '.' : 'Courriel non parti : ' + (en.motif || (e && e.error) || '—') + '.', !en.envoye);
    if (e && e.visite) { app.setState({ svRap: { path: '/suivi/rapport?visite=' + id, chargement: false, d: e } }); }
  });
}

/* Points et corrections : les photos à valider, tous les points ouverts. */
function pointsVals(app, sv, d){
  const S = app.state;
  sv.corrections = d.corrections.map(p => {
    const rep = S.svRep && S.svRep.id === p.id ? S.svRep : null;
    return { titre: p.court + ' · ' + p.titre, priorite: p.priorite, recu: 'photo du ' + fmtDH(p.recuLe) + (p.horsDelai ? ' · en attente depuis ' + duree(p.attenteH) : ''), horsDelai: p.horsDelai,
      avant: p.avant ? racine() + p.avant.chemin : null, avantLib: p.visiteLe ? 'visite · ' + fmtD(p.visiteLe) : 'avant', apres: p.apres ? racine() + p.apres.chemin : null, apresLib: 'correction · ' + fmtD(p.recuLe),
      commentaire: p.commentaire, valide: 'Valide les corrections : ' + p.valide,
      accepter: () => corrStatut(app, p.id, 'valide', {}), reprendre: () => app.setState({ svRep: { id: p.id, retour: '', echeance: plusJours(auj(), 2) } }),
      rep: rep ? { retour: rep.retour, echeance: rep.echeance, setRetour: e => app.setState({ svRep: Object.assign({}, rep, { retour: e.target.value }) }), setEcheance: e => app.setState({ svRep: Object.assign({}, rep, { echeance: e.target.value }) }),
        renvoyer: () => corrStatut(app, p.id, 'reprendre', { retour: rep.retour, echeance: rep.echeance }), annuler: () => app.setState({ svRep: null }) } : null };
  });
  sv.points = d.points.map(p => ({ priorite: p.priorite, court: p.court, titre: p.titre, sous: p.ref && String(p.ref).startsWith('msp') ? 'client mystère' : (p.visiteLe ? (p.visiteType || 'visite').toLowerCase() + ' du ' + fmtD(p.visiteLe) : ''),
    echeance: p.echeance ? fmtD(p.echeance) : '—', retard: p.retard ? 'retard ' + p.retard + ' j' : '', statut: PLAN_ST[p.statut] || p.statut, statutCls: PLAN_CLS[p.statut] || '' }));
}
function corrStatut(app, id, statut, plus){
  app.api('PUT', '/plans/' + id, Object.assign({ statut, role: 'admin', qui: 'Cockpit' }, plus)).then(r => {
    const ok = r && r.ok !== false && !r.error;
    app.setState({ svRep: null });
    message(app, ok ? (statut === 'valide' ? 'Correction acceptée : le consultant la fermera sur place.' : 'Renvoyé au franchisé, avec le nouveau délai.') : 'Refusé : ' + ((r && r.error) || 'sans réponse'), !ok);
    relireTableau(app);
  });
}

/* --- 2. Visite sur tablette ------------------------------------------------------------- */
export function valsSvTablette(app, common){
  const S = app.state;
  charge(app, 'svConsList', '/consultants', false);
  const L = lu(app, 'svConsList', '/consultants');
  const cons = Array.isArray(L) ? L : [];
  const id = S.svTabCons != null ? S.svTabCons : ((cons[0] || {}).id || '');
  // L'application de contrôle sur tablette (controle/, mode tablette de l'app Visites).
  const chemin = 'controle/' + (id ? '?id=' + encodeURIComponent(id) : '');
  const abs = (() => { try { return new URL(racine() + chemin, window.location.href).href; } catch (e) { return racine() + chemin; } })();
  common.sv = {
    consultants: [{ v: '', nom: 'Choisir le consultant', on: !id }].concat(cons.map(c => ({ v: c.id, nom: c.nom, on: c.id === id }))),
    setCons: e => app.setState({ svTabCons: e.target.value }),
    src: racine() + chemin, lien: abs, nom: (cons.find(c => c.id === id) || {}).nom || '',
    copier: () => app.tbCopier(abs, 'Lien copié : ouvrez-le sur la tablette, puis « Ajouter à l’écran d’accueil ».'),
    admin: racine() + 'visites/?role=admin'
  };
}

/* --- 3. Client mystère ------------------------------------------------------------------- */
export function valsSvMsp(app, common){
  const S = app.state;
  charge(app, 'svMsp', '/suivi/msp', false);
  const d = lu(app, 'svMsp', '/suivi/msp');
  const sv = { msg: S.svMsg || null, chargement: !d, indispo: d && d.error ? 'Le client mystère ne répond pas : ' + d.error : null, relire: () => charge(app, 'svMsp', '/suivi/msp', true) };
  if (!d || d.error) { common.sv = sv; return; }
  const K = d.kpis; const rub = d.rubriques.slice(0, 4);
  sv.kpis = [
    ['Réseau · derniers passages', K.moyenne != null ? nf(K.moyenne, 1) + ' / ' + nf(K.sur) : '—', (K.sur5 != null ? nf(K.sur5, 1) + ' / 5 au scoring' : 'aucun rapport') + (K.moyennePrec != null ? ' · passages précédents : ' + nf(K.moyennePrec, 1) : '')],
    ['Rubriques en alerte', nf(K.alertes.length), K.alertes.length ? K.alertes.map(a => a.court + ' · ' + a.rubrique.toLowerCase() + ' ' + nf(a.note) + ' / 20').join(' · ') : 'aucune sous ' + nf(d.seuil) + ' / 20', K.alertes.length ? 'ko' : 'ok'],
    ['Points issus du client mystère', nf(K.points), K.points ? 'ouverts · ' + K.p0 + ' P0' : 'aucun ouvert', K.p0 ? 'att' : ''],
    ['Relevés corrigés sur place', K.releves ? K.corriges + ' / ' + K.releves : '—', K.releves ? 'contrôlés à la visite suivante' : 'pas encore de visite après un passage', K.releves && K.corriges >= K.releves ? 'ok' : '']
  ];
  sv.rubriques = rub;
  sv.lignes = d.magasins.map(m => {
    const x = m.dernier; const p = m.precedent;
    const delta = x && p ? x.sur20 - p.sur20 : null;
    return { court: m.court, sous: m.responsable || '', a: !!x,
      passage: x ? fmtD(x.passage) + ' · ' + x.trimestre.replace('-T', ' T') : 'aucun passage', passageSous: x ? (x.montrer ? 'montré au franchisé' : 'pas montré au franchisé') : '',
      note: x ? nf(x.obtenu) + ' / ' + nf(x.maximum) : '—', noteSous: x && x.v != null ? nf(x.v, 1) + ' / 5' : '',
      rub: rub.map(k => { const n = x ? x.rub[k] : null; return { v: n == null ? '—' : nf(n, n % 1 ? 1 : 0), cls: n == null ? '' : (n < d.seuil ? 'ko' : (n < 16 ? 'att' : '')) }; }),
      prec: p ? nf(p.obtenu) + ' / ' + nf(p.maximum) : '—', precSous: delta != null ? (delta >= 0 ? '+' : '−') + nf(Math.abs(delta), 1) + ' / 20 · ' + p.trimestre.replace('-T', ' T') : '', precCls: delta == null ? '' : delta < 0 ? 'ko' : 'ok',
      suite: x ? (m.plans.length ? pl(m.plans.length, 'point') + ' (' + m.plans.filter(q => !['ferme', 'valide'].includes(q.statut)).length + ' ouvert' + (m.plans.filter(q => !['ferme', 'valide'].includes(q.statut)).length > 1 ? 's' : '') + ')' : 'aucun point') : '',
      suiteSous: !x ? '' : m.suiteVisite ? 'visite du ' + fmtD(m.suiteVisite.le) + ' : ' + m.suiteVisite.corriges + ' / ' + m.suiteVisite.points + ' corrigés' : (m.prochaine ? 'contrôle à la visite du ' + fmtDJ(m.prochaine.le) : 'pas encore de visite après le passage'),
      pdf: x && x.fichier ? racine() + x.fichier : null,
      reencoder: x ? () => app.setState({ svMspF: mspFormDe(d, m.id, x) }) : null };
  });
  // L'encodage d'un passage, et ce qui le suit. La fiche franchisé y mène, son magasin choisi (svMspShop, 19/11/2026).
  const choisi = S.svMspShop != null ? d.magasins.find(m => String(m.id) === String(S.svMspShop)) : null;
  const F = S.svMspF || mspFormDe(d, (choisi || d.magasins[0] || {}).id || '', null);
  const maj = patch => app.setState({ svMspF: Object.assign({}, F, patch) });
  const mag = d.magasins.find(m => m.id === F.shop) || {};
  const somme = rub.reduce((a, k) => a + (F.rub[k] !== '' && F.rub[k] != null ? Number(String(F.rub[k]).replace(',', '.')) || 0 : 0), 0);
  sv.form = {
    magasins: d.magasins.map(m => ({ v: m.id, nom: m.court, on: m.id === F.shop })), setShop: e => maj({ shop: e.target.value }),
    passage: F.passage, setPassage: e => maj({ passage: e.target.value }),
    obtenu: F.obtenu, setObtenu: e => maj({ obtenu: e.target.value }), maximum: F.maximum, setMaximum: e => maj({ maximum: e.target.value }),
    sur5: F.obtenu !== '' && Number(F.maximum) > 0 ? nf(Number(String(F.obtenu).replace(',', '.')) / Number(F.maximum) * 5, 1) : null,
    somme: somme ? nf(somme, 1) + ' / ' + rub.length * 20 : '',
    rubriques: rub.map(k => ({ nom: k, v: F.rub[k] == null ? '' : F.rub[k], ko: F.rub[k] !== '' && F.rub[k] != null && Number(String(F.rub[k]).replace(',', '.')) < d.seuil, set: e => maj({ rub: Object.assign({}, F.rub, { [k]: e.target.value }) }) })),
    commentaire: F.commentaire, setCommentaire: e => maj({ commentaire: e.target.value }),
    fichierNom: F.fichierNom, setFichier: e => { const f = e.target.files && e.target.files[0]; if (!f) { return; } const r = new FileReader(); r.onload = () => app.setState({ svMspF: Object.assign({}, app.state.svMspF || F, { fichier: r.result, fichierNom: f.name + ' · ' + nf(f.size / 1048576, 1) + ' Mo' }) }); r.readAsDataURL(f); },
    montrer: F.montrer, basculerMontrer: () => maj({ montrer: !F.montrer }),
    points: F.points.map((p, i) => ({ titre: p.titre, prios: ['P0', 'P1', 'P2'].map(x => ({ v: x, nom: x, on: p.priorite === x })), setPrio: e => maj({ points: F.points.map((q, j) => j === i ? Object.assign({}, q, { priorite: e.target.value }) : q) }),
      setTitre: e => maj({ points: F.points.map((q, j) => j === i ? Object.assign({}, q, { titre: e.target.value }) : q) }), retirer: () => maj({ points: F.points.filter((_, j) => j !== i) }) })),
    ajouterPoint: () => maj({ points: F.points.concat([{ titre: '', priorite: 'P2' }]) }),
    proposer: () => maj({ points: F.points.concat(rub.filter(k => F.rub[k] !== '' && F.rub[k] != null && Number(String(F.rub[k]).replace(',', '.')) < 16)
      .map(k => ({ titre: k + ' : ' + F.rub[k] + ' / 20 au client mystère — à corriger', priorite: Number(String(F.rub[k]).replace(',', '.')) < d.seuil ? 'P1' : 'P2' }))) }),
    controle: F.controle, basculerControle: () => maj({ controle: !F.controle }), prochaine: mag.prochaine ? fmtDJ(mag.prochaine.le) + ', ' + mag.prochaine.consultant : null,
    tache: F.tache, basculerTache: () => maj({ tache: !F.tache }), responsable: mag.responsable || '',
    delais: 'P0 ' + d.delais.p0 + ' j · P1 ' + d.delais.p1 + ' j · P2 ' + d.delais.p2 + ' j (Qui fait quoi)',
    busy: !!S.svBusy, enregistrer: () => mspSauver(app, F, rub), vider: () => app.setState({ svMspF: mspFormDe(d, F.shop, null) })
  };
  common.sv = sv;
}
function mspFormDe(d, shop, x){
  const rub = {}; d.rubriques.slice(0, 4).forEach(k => { rub[k] = x && x.rub[k] != null ? String(x.rub[k]) : ''; });
  return { shop, passage: x ? x.passage : auj(), obtenu: x ? String(x.obtenu) : '', maximum: x ? String(x.maximum) : '80', rub, commentaire: x ? (x.commentaire || '') : '', fichier: null, fichierNom: x && x.fichier ? x.fichier.split('/').pop() + ' (déjà déposé)' : '',
    montrer: x ? x.montrer : true, points: [], controle: true, tache: false };
}
function mspSauver(app, F, rub){
  const rubriques = {}; rub.forEach(k => { if (F.rub[k] !== '' && F.rub[k] != null) { rubriques[k] = Number(String(F.rub[k]).replace(',', '.')); } });
  app.setState({ svBusy: true });
  app.api('POST', '/suivi/msp', { shop: F.shop, passage_le: F.passage, obtenu: F.obtenu !== '' ? Number(String(F.obtenu).replace(',', '.')) : null, maximum: F.maximum !== '' ? Number(F.maximum) : null,
    rubriques, commentaire: F.commentaire, fichier: F.fichier || null, montrer: F.montrer, qui: 'Cockpit',
    suites: { points: F.points.filter(p => (p.titre || '').trim()), controle: F.controle, tache: F.tache } }).then(r => {
    const ok = r && r.ok !== false && !r.error && r.msp;
    app.setState({ svBusy: false });
    if (!ok) { message(app, 'Refusé : ' + ((r && r.error) || 'sans réponse'), true); return; }
    const s = r.suites || {};
    message(app, 'Passage encodé : ' + nf(r.msp.obtenu) + ' / ' + nf(r.msp.maximum) + '. ' + (s.points && s.points.length ? pl(s.points.length, 'point') + ' ouvert' + (s.points.length > 1 ? 's' : '') + ' chez le franchisé. ' : '')
      + (s.controle ? (s.controle.visite ? 'Contrôle ajouté à la visite du ' + fmtDJ(s.controle.le) + '. ' : 'Contrôle : ' + s.controle.motif + '. ') : '') + (s.tache ? (s.tache.consultant ? 'Tâche donnée à ' + s.tache.consultant + '.' : 'Tâche : ' + s.tache.motif + '.') : ''));
    app.setState({ svMspF: null }); charge(app, 'svMsp', '/suivi/msp', true);
  });
}

/* --- 4. Page du franchisé ---------------------------------------------------------------- */
export function valsSvFranchise(app, common){
  const S = app.state;
  const mags = app.open().map(s => ({ id: String(s.id), court: String(s.nom).split(' - ').pop() }));
  const shop = String(S.svFrShop || (mags[0] || {}).id || '');
  const path = '/suivi/lien?shop=' + encodeURIComponent(shop);
  if (shop) { charge(app, 'svLien', path, false); }
  const d = shop ? lu(app, 'svLien', path) : null;
  const sv = { msg: S.svMsg || null, magasins: mags.map(m => ({ v: m.id, nom: 'Aperçu comme ' + m.court, on: m.id === shop })), setShop: e => app.setState({ svFrShop: e.target.value }),
    chargement: !d, indispo: d && d.error ? 'Le lien ne se lit pas : ' + d.error : null };
  if (d && !d.error) {
    const V = d.voit || {};
    Object.assign(sv, { url: d.url, src: racine() + d.chemin + '&apercu=1', adresse: d.adresse, source: d.source, langue: d.langueNom, sujet: d.sujet, texte: d.texte, smtp: d.smtp,
      ouvert: !!S.svLienOuvert, basculer: () => app.setState({ svLienOuvert: !S.svLienOuvert }),
      copier: () => app.tbCopier(d.url, 'Lien copié : il ouvre la page du franchisé sans mot de passe.'),
      envoyer: () => { app.setState({ svBusy: true }); app.api('POST', '/suivi/lien/envoyer', { shop, qui: 'Cockpit' }).then(r => { app.setState({ svBusy: false }); const en = (r && r.envoi) || {}; message(app, en.envoye ? 'Lien envoyé à ' + en.a + ' (' + (en.langue || '') + ').' : 'Lien non envoyé : ' + (en.motif || (r && r.error) || '—') + '.', !en.envoye); }); },
      busy: !!S.svBusy,
      voit: VOIT.map(([k, l]) => ({ l, on: !!V[k] })),
      regler: () => app.setState({ screen: 'suiviAdmin' }) });
  }
  common.sv = sv;
}

/* --- 5. Qui fait quoi ------------------------------------------------------------------------ */
export function valsSvAdmin(app, common){
  const S = app.state;
  charge(app, 'svRegles', '/suivi/regles', false);
  const d = lu(app, 'svRegles', '/suivi/regles');
  const sv = { msg: S.svMsg || null, chargement: !d, indispo: d && d.error ? 'Les règles ne se lisent pas : ' + d.error : null };
  if (!d || d.error) { common.sv = sv; return; }
  const R = d.regles;
  const F = S.svReglesF || { magasins: Object.fromEntries(d.magasins.map(m => [m.id, Object.assign({}, m.regle)])), droits: Object.fromEntries(d.personnes.map(p => [p.id, Object.assign({}, p.droits)])),
    admins: R.admins.map(a => Object.assign({}, a)), delais: Object.assign({}, R.delais), voit: Object.assign({}, R.voit), types: Object.fromEntries(d.types.map(t => [t.code, t.annoncee])),
    sms: { actif: !R.sms || R.sms.actif !== false, copie: ((R.sms && R.sms.copie) || []).map(c => Object.assign({}, c)) }, modifie: false };
  const maj = patch => app.setState({ svReglesF: Object.assign({}, F, patch, { modifie: true }) });
  const majMag = (id, patch) => maj({ magasins: Object.assign({}, F.magasins, { [id]: Object.assign({}, F.magasins[id], patch) }) });
  const pers = d.personnes.map(p => ({ id: p.id, nom: p.nom })).concat(F.admins.filter(a => !d.personnes.some(p => p.id === a.id)).map(a => ({ id: a.id, nom: a.nom })));
  const peut = (pid, droit) => { const x = F.droits[pid]; return x ? !!x[droit] : true; };
  const opts = (val, base, droit) => base.concat(pers.filter(p => !droit || peut(p.id, droit)).map(p => ({ v: p.id, nom: p.nom }))).map(o => Object.assign(o, { on: o.v === val }));
  sv.kpis = [
    ['Magasins couverts', d.kpis.couverts + ' / ' + d.kpis.magasins, d.kpis.couverts === d.kpis.magasins ? 'chacun a un consultant responsable' : 'un responsable se règle au cadre de visite', d.kpis.couverts < d.kpis.magasins ? 'att' : ''],
    ['Cadre de ' + MOIS[new Date().getMonth()], d.kpis.cadre.attendu ? d.kpis.cadre.faites + ' / ' + d.kpis.cadre.attendu : '—', d.kpis.cadre.planifiees + ' planifiée' + (d.kpis.cadre.planifiees > 1 ? 's' : '') + ' · visites faites'],
    ['Délai moyen d’envoi', d.kpis.envoiMoyenH != null ? duree(d.kpis.envoiMoyenH) : '—', 'règle : ' + R.delais.rapportHeures + ' h · ' + (d.kpis.envois ? d.kpis.horsDelai + ' hors délai sur ' + d.kpis.envois : 'aucun rapport envoyé'), d.kpis.horsDelai ? 'att' : (d.kpis.envois ? 'ok' : '')],
    ['Corrections validées en', d.kpis.validationMoyenneH != null ? duree(d.kpis.validationMoyenneH) : '—', 'en moyenne · règle : ' + R.delais.validationHeures + ' h']
  ];
  sv.magasins = d.magasins.map(m => { const r = F.magasins[m.id] || {}; return { court: m.court, responsable: m.regle.responsableNom ? 'responsable ' + m.regle.responsableNom : 'pas de responsable au cadre', cadre: m.cadre.join(' · ') || '—',
    prepare: opts(r.prepare, [{ v: '', nom: 'le responsable' }], 'preparer'), setPrepare: e => majMag(m.id, { prepare: e.target.value }),
    adapte: opts(r.adapte, [{ v: 'visite', nom: 'le consultant de la visite' }, { v: 'responsable', nom: 'le responsable' }], 'adapter'), setAdapte: e => majMag(m.id, { adapte: e.target.value }),
    envoie: opts(r.envoie, [{ v: 'visite', nom: 'le consultant de la visite' }, { v: 'responsable', nom: 'le responsable' }], 'envoyer'), setEnvoie: e => majMag(m.id, { envoie: e.target.value }),
    corrections: opts(r.corrections, [{ v: 'admin', nom: 'l’admin réseau' }, { v: 'responsable', nom: 'le responsable' }], 'valider'), setCorrections: e => majMag(m.id, { corrections: e.target.value }),
    copie: pers.map(p => ({ nom: p.nom, on: (r.copie || []).includes(p.id), basculer: () => majMag(m.id, { copie: (r.copie || []).includes(p.id) ? r.copie.filter(x => x !== p.id) : (r.copie || []).concat([p.id]) }) })),
    email: r.email || '', setEmail: e => majMag(m.id, { email: e.target.value.trim() }), emailAide: !r.email && m.adresse.email ? 'sinon ' + m.adresse.email + ' (' + m.adresse.source + ')' : (!r.email ? 'aucune adresse : rien ne partira' : ''), emailKo: !r.email && !m.adresse.email,
    // Le GSM du franchisé (11/11/2026) : il reçoit un SMS quand son rapport part ; sinon, celui des alertes de leads.
    tel: r.tel || '', setTel: e => majMag(m.id, { tel: e.target.value.trim() }),
    telAide: !r.tel && m.telephone && m.telephone.tel ? 'sinon ' + m.telephone.tel + ' (' + m.telephone.source + ')' : (!r.tel ? 'aucun GSM : pas de SMS' : ''), telKo: !r.tel && !(m.telephone && m.telephone.tel),
    langues: [{ v: '', nom: 'auto · ' + d.langues[m.langueDefaut] }].concat(Object.keys(d.langues).map(k => ({ v: k, nom: d.langues[k] }))).map(o => Object.assign(o, { on: o.v === (r.langue || '') })), setLangue: e => majMag(m.id, { langue: e.target.value }) }; });
  sv.types = d.types.filter(t => t.actif !== false).map(t => ({ nom: t.nom, inopineeOff: t.mode === 'visio' ? 'Une visio est toujours annoncée' : '', annoncee: !!F.types[t.code], annoncer: () => maj({ types: Object.assign({}, F.types, { [t.code]: true }) }), inopiner: () => maj({ types: Object.assign({}, F.types, { [t.code]: false }) }) }));
  sv.droits = Object.keys(DROITS).map(k => DROITS[k]);
  sv.personnes = d.personnes.map(p => ({ nom: p.nom, sous: p.profilNom + (p.email ? '' : ' · sans adresse'), admin: p.genre === 'admin',
    droits: Object.keys(DROITS).map(k => ({ on: peut(p.id, k), basculer: () => maj({ droits: Object.assign({}, F.droits, { [p.id]: Object.assign({}, F.droits[p.id] || p.droits, { [k]: !peut(p.id, k) }) }) }) })),
    retirer: p.genre === 'admin' ? () => maj({ admins: F.admins.filter(a => a.id !== p.id) }) : null }));
  const nA = S.svNouvelAdmin || { nom: '', email: '', role: '' };
  sv.nouvelAdmin = { nom: nA.nom, email: nA.email, role: nA.role, setNom: e => app.setState({ svNouvelAdmin: Object.assign({}, nA, { nom: e.target.value }) }), setEmail: e => app.setState({ svNouvelAdmin: Object.assign({}, nA, { email: e.target.value }) }), setRole: e => app.setState({ svNouvelAdmin: Object.assign({}, nA, { role: e.target.value }) }),
    ajouter: () => { if (!nA.nom.trim()) { message(app, 'Donnez un nom à la personne.', true); return; } const id = 'a' + Date.now().toString(36).slice(-5); app.setState({ svNouvelAdmin: null, svReglesF: Object.assign({}, F, { admins: F.admins.concat([{ id, nom: nA.nom.trim(), email: nA.email.trim(), role: nA.role.trim() }]), modifie: true }) }); } };
  sv.nouveauxAdmins = F.admins.filter(a => !d.personnes.some(p => p.id === a.id)).map(a => a.nom + ' (à enregistrer)');
  const De = F.delais; const setD = (k, num) => e => maj({ delais: Object.assign({}, De, { [k]: num ? Number(e.target.value) : e.target.value }) });
  sv.delais = { prepJours: De.prepJours, setPrepJours: setD('prepJours', true), odjAuto: !!De.odjAuto, setOdjAuto: v => () => maj({ delais: Object.assign({}, De, { odjAuto: v }) }),
    odjJours: De.odjJours, setOdjJours: setD('odjJours', true), rapportHeures: De.rapportHeures, setRapportHeures: setD('rapportHeures', true),
    rapportTard: De.rapportTard, setRapportTard: v => () => maj({ delais: Object.assign({}, De, { rapportTard: v }) }),
    p0: De.p0, setP0: setD('p0', true), p1: De.p1, setP1: setD('p1', true), p2: De.p2, setP2: setD('p2', true),
    validationHeures: De.validationHeures, setValidationHeures: setD('validationHeures', true), escaladeJours: De.escaladeJours, setEscaladeJours: setD('escaladeJours', true),
    relanceLuJours: De.relanceLuJours, setRelanceLuJours: setD('relanceLuJours', true) };
  sv.voit = VOIT.map(([k, l]) => ({ l, on: !!F.voit[k], basculer: () => maj({ voit: Object.assign({}, F.voit, { [k]: !F.voit[k] }) }) }));
  // Les SMS (11/11/2026) : au franchisé quand son rapport part, et la copie de chacun à ces numéros (Sam).
  const Sm = F.sms; const majSms = patch => maj({ sms: Object.assign({}, Sm, patch) });
  const majCopie = (i, patch) => { const l = Sm.copie.slice(); l[i] = Object.assign({}, l[i], patch); majSms({ copie: l }); };
  sv.sms = { actif: !!Sm.actif, allumer: () => majSms({ actif: true }), couper: () => majSms({ actif: false }), fournisseur: d.smsFournisseur || null,
    copie: Sm.copie.map((c, i) => ({ nom: c.nom || '', tel: c.tel || '', setNom: e => majCopie(i, { nom: e.target.value }), setTel: e => majCopie(i, { tel: e.target.value }), retirer: () => majSms({ copie: Sm.copie.filter((_, j) => j !== i) }) })),
    ajouter: () => majSms({ copie: Sm.copie.concat([{ nom: '', tel: '' }]) }),
    sansGsm: d.magasins.filter(m => !(F.magasins[m.id] || {}).tel && !(m.telephone && m.telephone.tel)).map(m => m.court) };
  sv.modifie = !!F.modifie; sv.busy = !!S.svBusy;
  sv.enregistrer = () => reglesSauver(app, F);
  sv.annuler = F.modifie ? () => app.setState({ svReglesF: null }) : null;
  // Les courriels aux franchisés : un modèle, une langue, l'aperçu, l'essai.
  const codes = Object.keys(d.modeles); const code = codes.includes(S.svModCode) ? S.svModCode : codes[0];
  const langs = Object.keys(d.langues); const lg = langs.includes(S.svModLang) ? S.svModLang : 'fr';
  const M = d.modeles[code];
  const MF = S.svModF && S.svModF.code === code && S.svModF.lang === lg ? S.svModF : { code, lang: lg, sujet: M.textes[lg].sujet, corps: M.textes[lg].corps, change: false };
  const majM = patch => app.setState({ svModF: Object.assign({}, MF, patch, { change: true }), svModApercu: null });
  sv.modeles = codes.map(k => ({ nom: d.modeles[k].nom, on: k === code, modifie: Object.values(d.modeles[k].modifie).some(Boolean), choisir: () => app.setState({ svModCode: k, svModF: null, svModApercu: null }) }));
  sv.langues = langs.map(k => ({ nom: d.langues[k], on: k === lg, modifie: !!M.modifie[k], choisir: () => app.setState({ svModLang: k, svModF: null, svModApercu: null }) }));
  sv.modele = { nom: M.nom, quand: M.quand, vars: M.vars.map(v => '{' + v + '}'), sujet: MF.sujet, corps: MF.corps, setSujet: e => majM({ sujet: e.target.value }), setCorps: e => majM({ corps: e.target.value }),
    change: !!MF.change, modifie: !!M.modifie[lg], apercu: S.svModApercu || null, smtp: d.smtp,
    essaiA: S.svEssaiA || '', setEssaiA: e => app.setState({ svEssaiA: e.target.value }),
    voir: () => app.api('POST', '/suivi/modeles/apercu', { code, langue: lg, sujet: MF.sujet, corps: MF.corps }).then(r => app.setState({ svModApercu: r && r.html ? { sujet: r.sujet, html: r.html } : { sujet: '', html: '<p>Aperçu indisponible.</p>' } })),
    enregistrer: () => modeleSauver(app, code, lg, { sujet: MF.sujet, corps: MF.corps }),
    remettre: M.modifie[lg] ? () => modeleSauver(app, code, lg, { reset: true }) : null,
    essai: () => { if (!S.svEssaiA) { message(app, 'Donnez l’adresse d’essai.', true); return; } app.api('POST', '/suivi/modeles/essai', { code, langue: lg, a: S.svEssaiA }).then(r => message(app, r && r.ok && r.a && !r.motif ? 'Essai envoyé à ' + r.a + ' (le texte enregistré, avec des valeurs d’exemple).' : 'Essai non envoyé : ' + ((r && (r.motif || r.error)) || '—') + '.', !(r && r.ok && !r.motif))); } };
  sv.remise = remiseVals(app);
  common.sv = sv;
}
function reglesSauver(app, F){
  const delais = Object.assign({}, F.delais);
  app.setState({ svBusy: true });
  const sms = { actif: !!F.sms.actif, copie: F.sms.copie.filter(c => (c.tel || '').trim()) };
  app.api('PUT', '/suivi/regles', { magasins: F.magasins, droits: F.droits, admins: F.admins, delais, voit: F.voit, types: F.types, sms, qui: 'Cockpit' }).then(r => {
    const ok = r && r.ok !== false && !r.error && r.regles;
    app.setState({ svBusy: false, svReglesF: ok ? null : app.state.svReglesF, svRegles: ok ? { path: '/suivi/regles', chargement: false, d: r } : app.state.svRegles });
    message(app, ok ? 'Règles enregistrées : elles valent pour les visites planifiées à partir de maintenant.' : 'Refusé : ' + ((r && r.error) || 'sans réponse'), !ok);
  });
}
function modeleSauver(app, code, lg, texte){
  app.api('PUT', '/suivi/regles', { modeles: { [code]: { [lg]: texte } }, qui: 'Cockpit' }).then(r => {
    const ok = r && r.ok !== false && !r.error && r.regles;
    app.setState({ svModF: null, svModApercu: null, svRegles: ok ? { path: '/suivi/regles', chargement: false, d: r } : app.state.svRegles });
    message(app, ok ? (texte.reset ? 'Modèle remis au texte livré.' : 'Modèle enregistré.') : 'Refusé : ' + ((r && r.error) || 'sans réponse'), !ok);
  });
}

/* --- 6. Sources et API (26/10/2026, Sam : « quelles API viennent d'atelier.tfbuddy.com, quelles viennent de table
 * locale, et la liste des API manquantes avec la structure nécessaire et la structure de la table. Tout doit être API
 * en lecture et en écriture ») — GET /suivi/sources (src/suivi_sources.php), lu dans le code et dans la base à chaque
 * ouverture. Cinq onglets : l'ensemble, par écran, le panel, les tables locales, les API manquantes (avec leur
 * spécification à copier ou à télécharger en Markdown pour TFBuddy). ------------------------------------------- */
const SS_ONGLETS = [['ensemble', 'Vue d’ensemble'], ['ecrans', 'Par écran'], ['panel', 'Panel TFBuddy'], ['tables', 'Tables locales'], ['manquantes', 'API manquantes']];
const SS_MODE = { lecture: 'lu', ecriture: 'écrit' };
function ssSpecTable(m, t){
  const l = ['## ' + m.ressource + ' — table `' + m.table + '`', '', m.quoi + '.', '', '| Verbe | Chemin | Rôle |', '|---|---|---|'];
  m.endpoints.forEach(e => l.push('| ' + e.m + ' | `' + e.chemin + '` | ' + e.dit + ' |'));
  const corps = (m.endpoints.find(e => e.corps && (e.m === 'POST' || e.m === 'PUT')) || {}).corps;
  if (corps) { l.push('', 'Corps (JSON) :', '', '```json', JSON.stringify(corps, null, 2), '```'); }
  if (t && t.champs.length) {
    l.push('', '| Champ | Type SQL | Obligatoire | Défaut |', '|---|---|---|---|');
    t.champs.forEach(c => l.push('| `' + c.nom + '`' + (c.cle === 'PRI' ? ' (clé)' : '') + (c.auto ? ' (auto)' : '') + ' | ' + c.sql + ' | ' + (c.requis ? 'oui' : 'non') + ' | ' + (c.defaut == null ? '' : (c.defaut === '' ? 'chaîne vide' : '`' + c.defaut + '`')) + ' |'));
  }
  if (t && t.ddl) { l.push('', 'Structure actuelle (cockpit) :', '', '```sql', t.ddl, '```'); }
  if (m.routes.length) { l.push('', 'Remplacerait, côté cockpit : ' + m.routes.map(r => '`' + r + '`').join(', ') + '.'); }
  return l.join('\n');
}
function ssSpecTout(d){
  const reg = {}; d.registre.forEach(t => { reg[t.nom] = t; });
  const tete = ['# API à ouvrir au panel TFBuddy — consultants et visites', '', 'Généré par le cockpit le ' + d.genere + ' (lu dans le code et dans la base ' + (d.base || '') + ').',
    'Hôte : ' + ((d.hotes.panel || {}).hote || 'atelierby.tfbuddy.com') + '/api/v1. Chaque ressource en lecture ET en écriture ; listes paginées `{ data, meta: { total, page, per_page } }`.', ''];
  const directes = ['', '## Lectures à ouvrir — tables TFBuddy lues aujourd’hui directement dans la base', '', '| Table | Ce qu’elle porte | Au panel aujourd’hui | À ouvrir |', '|---|---|---|---|']
    .concat(d.directes.map(t => '| `' + t.nom + '` | ' + t.quoi + ' | ' + (t.existe ? '`' + t.existe + '`' : '—') + ' | ' + (t.propose ? '`' + t.propose + '`' : (t.existe ? 'basculer sur la route existante' : '—')) + ' |'));
  return tete.concat(d.manquantes.map(m => ssSpecTable(m, reg[m.table]) + '\n')).concat(directes).join('\n');
}
export function valsSvSources(app, common){
  const S = app.state;
  const path = '/suivi/sources';
  charge(app, 'svSrc', path, false);
  const b = S.svSrc && S.svSrc.path === path ? S.svSrc : null;
  const d = lu(app, 'svSrc', path);
  const sv = { msg: S.svMsg, relire: () => charge(app, 'svSrc', path, true), enCours: !!(b && b.chargement) };
  common.sv = sv;
  if (!d) { sv.chargement = true; return; }
  if (d.error) { sv.indispo = 'Le rapport n’a pas pu être lu : ' + d.error + '.'; return; }
  const og = SS_ONGLETS.some(o => o[0] === S.svSrcOg) ? S.svSrcOg : 'ensemble';
  const ouv = S.svSrcOuv || '';
  const basculer = k => () => app.setState({ svSrcOuv: ouv === k ? '' : k });
  const q = String(S.svSrcQ || '').trim().toLowerCase();
  const garde = txt => !q || String(txt).toLowerCase().indexOf(q) >= 0;
  const reg = {}; d.registre.forEach(t => { reg[t.nom] = t; });
  const panel = d.chemins.filter(c => c.source === 'panel'), erp = d.chemins.filter(c => c.source === 'erp');
  const lignes = d.registre.reduce((a, t) => a + (t.lignes || 0), 0);
  const verbes = d.manquantes.reduce((a, m) => a + m.endpoints.length, 0);
  const hote = (d.hotes.panel || {}).hote || 'atelierby.tfbuddy.com';
  sv.genere = d.genere; sv.genereLib = fmtDH(d.genere); sv.base = d.base; sv.limites = d.limites; sv.hote = hote;
  sv.panelConfigure = !!(d.hotes.panel || {}).configure;
  sv.kpis = [
    ['Panel ' + hote, pl(panel.length, 'chemin'), panel.filter(c => c.ecriture).length + ' en écriture · ' + (sv.panelConfigure ? 'compte configuré' : 'compte non configuré ici'), ''],
    ['Tables locales con_', pl(d.registre.length, 'table'), nf(lignes) + ' lignes · lues et écrites par le cockpit', ''],
    ['Base TFBuddy, sans API', pl(d.directes.length, 'table'), 'lues directement dans la base partagée', d.directes.length ? 'att' : 'ok'],
    ['API à ouvrir au panel', pl(d.manquantes.length + d.directes.filter(t => t.propose).length, 'ressource'), verbes + ' verbes pour les ' + d.manquantes.length + ' tables con_ · ' + d.directes.filter(t => t.propose).length + ' lectures · ' + d.directes.filter(t => t.existe && !t.propose).length + ' routes existantes à employer', 'att']
  ];
  sv.onglets = SS_ONGLETS.map(([k, nom]) => ({ nom, on: k === og, n: { ensemble: '', ecrans: d.routes.length, panel: d.chemins.length, tables: d.registre.length, manquantes: d.manquantes.length + d.directes.length }[k],
    ouvrir: () => app.setState({ svSrcOg: k, svSrcOuv: '' }) }));
  sv.og = og;
  sv.q = S.svSrcQ || ''; sv.setQ = e => app.setState({ svSrcQ: e.target.value });
  const md = () => ssSpecTout(d);
  sv.copierTout = () => app.tbCopier(md(), 'La liste des API manquantes est copiée (Markdown) : à coller dans un courriel ou un ticket pour TFBuddy.');
  sv.telecharger = () => { try { const u = URL.createObjectURL(new Blob([md()], { type: 'text/markdown' })); const a = document.createElement('a'); a.href = u; a.download = 'api-manquantes-consultants-' + d.genere.slice(0, 10) + '.md'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(u), 1000); } catch (e) { message(app, 'Téléchargement impossible : ' + e.message, true); } };
  const mig = d.migration;
  sv.migration = mig ? 'Renommées sous con_ le ' + fmtDH(mig.le) + ' : ' + pl(Object.keys(mig.renommees || {}).length, 'table') + (mig.conflits && mig.conflits.length ? ' · à trancher : ' + mig.conflits.join(' ; ') : '') + '.'
    : (d.registre.some(t => t.ancienExiste) ? 'Des tables portent encore leur ancien nom : la migration se fera au prochain appel après déploiement.' : 'Tables créées directement sous con_.');
  // Vue d'ensemble
  const parUsage = panel.slice().sort((a, x) => x.routes.length - a.routes.length);
  sv.ensemble = {
    panel: parUsage.slice(0, 10).map(c => ({ m: c.m, chemin: c.chemin, n: c.routes.length })), panelReste: Math.max(0, parUsage.length - 10),
    erp: erp.map(c => ({ m: c.m, chemin: c.chemin, n: c.routes.length })),
    familles: Object.values(d.registre.reduce((o, t) => { (o[t.famille] = o[t.famille] || { nom: t.famille, tables: [] }).tables.push({ nom: t.nom, lignes: t.lignes, existe: t.existe }); return o; }, {})),
    directes: d.directes.slice(0, 8).map(t => ({ nom: t.nom, quoi: t.quoi, vers: t.existe || t.propose || '', existe: !!t.existe })), directesReste: Math.max(0, d.directes.length - 8),
    allerManquantes: () => app.setState({ svSrcOg: 'manquantes', svSrcOuv: '' }), allerPanel: () => app.setState({ svSrcOg: 'panel', svSrcOuv: '' }), allerTables: () => app.setState({ svSrcOg: 'tables', svSrcOuv: '' }),
    autres: d.autres.length
  };
  // Par écran
  sv.ecrans = Object.keys(d.ecrans).map(e => ({ nom: d.ecrans[e], routes: d.routes.filter(r => r.ecran === e && garde(r.methode + ' ' + r.chemin + ' ' + r.quoi + ' ' + r.fonction)).map(r => {
    const k = 'r:' + r.methode + r.chemin;
    return { m: r.methode, chemin: r.chemin, quoi: r.quoi, fonction: r.fonction, fichier: r.fichier, existe: r.existe,
      nPanel: r.panel.length + r.erp.length, nCon: r.con.length, nTfb: r.tfbuddy.length, nCk: r.cockpit.length, externes: r.externes,
      source: r.panel.length || r.erp.length ? (r.con.length || r.tfbuddy.length || r.cockpit.length ? 'mixte' : 'panel') : 'locale',
      ouvert: ouv === k, basculer: basculer(k),
      detail: ouv === k ? { panel: r.panel.concat(r.erp.map(c => Object.assign({ erp: true }, c))), con: r.con.map(t => ({ nom: t.nom, mode: SS_MODE[t.mode] })), tfbuddy: r.tfbuddy.map(t => ({ nom: t.nom, mode: SS_MODE[t.mode] })), cockpit: r.cockpit.map(t => ({ nom: t.nom, mode: SS_MODE[t.mode] })), installe: r.installe || [] } : null };
  }) })).filter(e => e.routes.length);
  // Panel
  sv.chemins = d.chemins.filter(c => garde(c.m + ' ' + c.chemin + ' ' + c.routes.join(' '))).map(c => { const k = 'p:' + c.source + c.m + c.chemin;
    return { m: c.m, chemin: c.chemin, erp: c.source === 'erp', ecriture: c.ecriture, n: c.routes.length, routes: c.routes, ouvert: ouv === k, basculer: basculer(k) }; });
  // Tables locales
  sv.tables = d.registre.filter(t => garde(t.nom + ' ' + t.ancien + ' ' + t.quoi + ' ' + t.famille)).map(t => { const k = 't:' + t.nom;
    return { nom: t.nom, ancien: t.ancien, famille: t.famille, quoi: t.quoi, lignes: t.lignes, existe: t.existe, ancienExiste: t.ancienExiste, n: t.routes.length, ecrite: t.ecrite,
      etat: t.existe === false ? 'pas encore créée' : (t.ancienExiste ? 'l’ancien nom existe encore' : 'renommée'), etatCls: t.existe === false ? 'mu' : (t.ancienExiste ? 'att' : 'ok'),
      ouvert: ouv === k, basculer: basculer(k), champs: t.champs, ddl: t.ddl, routes: t.routes }; });
  sv.autres = d.autres.filter(t => garde(t.nom)).map(t => ({ nom: t.nom, ecrite: t.ecrite, n: t.routes.length, lignes: t.lignes }));
  // API manquantes
  sv.manquantes = d.manquantes.filter(m => garde(m.table + ' ' + m.ressource + ' ' + m.quoi)).map(m => { const k = 'm:' + m.table; const t = reg[m.table] || { champs: [] };
    const corps = (m.endpoints.find(e => e.corps && (e.m === 'POST' || e.m === 'PUT')) || {}).corps;
    return { table: m.table, ressource: m.ressource, famille: m.famille, quoi: m.quoi, endpoints: m.endpoints, n: m.routes.length, lue: m.structureLue,
      corps: corps ? JSON.stringify(corps, null, 2) : '', champs: t.champs || [], ddl: t.ddl || '', ouvert: ouv === k, basculer: basculer(k),
      copier: () => app.tbCopier(ssSpecTable(m, t), 'Spécification de ' + m.ressource + ' copiée (Markdown).') }; });
  sv.directes = d.directes.filter(t => garde(t.nom + ' ' + t.quoi)).map(t => ({ nom: t.nom, quoi: t.quoi, existe: t.existe, propose: t.propose, n: t.routes.length, routes: t.routes, colonnes: t.colonnes, lignes: t.lignes, ouvert: ouv === 'd:' + t.nom, basculer: basculer('d:' + t.nom) }));
}
