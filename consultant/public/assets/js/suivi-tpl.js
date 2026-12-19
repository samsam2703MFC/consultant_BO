/* Cockpit CEO — gabarits des écrans « Suivi des franchisés » (24/10/2026) : Tableau de bord, Visite sur
 * tablette, Client mystère, Page du franchisé, Qui fait quoi. Mêmes conventions que templates.js :
 * x = { A, C, I, esc } ; les valeurs viennent de suivi-vals.js (`c.sv`). */

import { tplChecklist, tplAssistant } from './suivi-assistant-tpl.js';
import { tplVisioPrep } from './suivi-visio-tpl.js';

const kpi = (esc, k) => `<div class="gc-kpi"><div class="k">${esc(k[0])}</div><div class="v ${k[3] || ''}">${esc(k[1])}</div><div class="s">${esc(k[2] || '')}</div></div>`;
const sel = (x, esc, fn, opts, style) => `<select ${x.C(fn)} class="mko-sel" style="${style || ''}">${opts.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>`;
const msgDe = (esc, m) => m ? `<div class="gc-msg ${m.ko ? 'ko' : ''}">${esc(m.txt)}</div>` : '';
const attente = (esc, t) => `<div class="mko-carte" style="padding:20px 22px;font-size:13px;color:var(--color-text-muted)">${esc(t)}</div>`;
const panne = (esc, t) => `<div class="mko-carte" style="padding:20px 22px;font-size:13px;color:var(--accent)">${esc(t)}</div>`;
const bascule = (x, on, fn, lib) => `<button ${x.A(fn)} class="sv-bas${on ? ' on' : ''}" role="switch" aria-checked="${on ? 'true' : 'false'}"><i></i>${lib || ''}</button>`;
const duo = (x, esc, a, b) => `<span class="sv-duo"><button ${x.A(a.fn)} class="${a.on ? 'on' : ''}">${esc(a.nom)}</button><button ${x.A(b.fn)} class="${b.on ? 'on ko' : ''}"${b.off ? ` disabled title="${esc(b.off)}"` : ''}>${esc(b.nom)}</button></span>`;
const carte = (titre, mini, corps, plus) => `<div class="mko-carte"${plus || ''}><div class="mko-ct"><span class="mko-lab">${titre}</span>${mini ? `<span class="mko-mini">${mini}</span>` : ''}</div><div class="mko-corps">${corps}</div></div>`;

/* --- 1. Visites : l'assistant (26/10/2026, maquette C, docs/maquettes/franchises-wizard) --------------------
 * Les étapes en haut, sur une ligne (19/11/2026 : la barre de la maquette A) ; dessous, l'étape en cours et la fiche
 * vivante à droite ; un onglet par visite qui attend le bureau, et un pour les visites non signées. */
const IC = {
  tab: '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M10 18h4"/>',
  mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
  lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
  plus: '<path d="M12 5v14M5 12h14"/>', ok: '<path d="M5 12l5 5 9-10"/>'
};
const ic = (k, cls) => `<svg viewBox="0 0 24 24" class="sva-ic ${cls || ''}">${IC[k]}</svg>`;
const PHASES = { avant: 'Avant la visite · au bureau', pendant: 'Pendant la visite', apres: 'Après la visite · au bureau' };
const NB_ETAPES = 6;

/* La barre des étapes : les trois temps au-dessus, chaque étape en colonne — son rond (numéro, coche, tablette), son
 * nom, ce qui a été choisi, et « Modifier » / « Ouvrir » quand elle se rouvre. o : {sansPhases, cls, label} (l'assistant des types :
 * ses 4 étapes, sans les temps). */
function stepperHtml(etapes, x, o){
  o = o || {};
  const { esc } = x;
  const phases = []; etapes.forEach(e => { const l = phases[phases.length - 1]; if (l && l.k === e.phase) { l.n++; } else { phases.push({ k: e.phase, n: 1 }); } });
  const tete = phases.map(ph => `<span class="sva-sph${ph.k === 'pendant' ? ' tab' : ''}" style="grid-column:span ${ph.n}">${esc(PHASES[ph.k])}</span>`).join('');
  const lis = etapes.map(e => {
    const pn = e.etat === 'fait' ? ic('ok') : (e.n ? String(e.n) : ic('tab'));
    const resume = e.titre && e.titre !== e.nom ? e.titre : e.sous;
    const plein = [e.titre !== e.nom ? e.titre : '', e.sous].filter(Boolean).join(' — ');
    return `<li class="sva-se ${e.etat}${e.n ? '' : ' tab'}${e.modifier ? ' clic' : ''}"${e.modifier ? ' ' + x.A(e.modifier) : ''}${e.etat === 'cur' ? ' aria-current="step"' : ''} title="${esc(plein)}">
      <span class="sva-pn">${pn}</span><b>${esc(e.nom)}</b>${resume ? `<small>${esc(resume)}</small>` : ''}${e.modifier ? `<span class="sva-lien">${e.etat === 'fait' ? 'Modifier' : 'Ouvrir'}</span>` : ''}</li>`;
  }).join('');
  return `<nav class="sva-stepper${o.cls ? ' ' + o.cls : ''}" aria-label="${esc(o.label || 'Les étapes de la visite')}">${o.sansPhases ? '' : `<div class="sva-sphases">${tete}</div>`}<ol class="sva-setapes">${lis}</ol></nav>`;
}

export function tplSvTableau(c, x){
  const { esc } = x, s = c.sv;
  const apercu = s.apercu ? `<div class="sv-voile" ${x.A(s.fermerApercu)}><div class="sv-modal" ${x.A(() => {})}><div class="mko-ct"><span class="mko-lab">${esc(s.apercu.titre)}</span><button ${x.A(s.fermerApercu)} class="mko-pied-btn" style="margin-left:auto">Fermer</button></div>
      ${s.apercu.chargement ? '<div class="mko-corps mko-mu">Mise en page du rapport…</div>' : `<iframe class="sv-ifr" srcdoc="${esc(s.apercu.html)}" title="Aperçu du rapport"></iframe>`}</div></div>` : '';
  if (s.indispo && !s.seg) { return `<div data-screen="suivi-assistant">${panne(esc, s.indispo)}</div>`; }
  if (s.chargement) { return `<div data-screen="suivi-assistant">${attente(esc, 'Lecture des visites et de ce qui attend le bureau…')}</div>`; }
  const tete = `<div class="sva-tete"><div><h1 class="sva-h1">${esc(s.titre || 'À traiter')}</h1><p class="sva-chapo">${esc(s.chapo || '')}</p></div>
    ${s.effacer ? `<span class="sva-tete-act"><button ${x.A(s.effacer)} class="mko-pied-btn sva-effacer" title="Effacer cette visite et tout ce qu’elle a produit">Effacer la visite</button></span>` : ''}</div>`;
  // La barre (17/12/2026, maquette visites-visuel) : un sélecteur segmenté sur une ligne, puis Relire (« relu à » au survol) et « + Créer une visite ».
  const onglets = `<div class="sva-barre"><div class="seg sva-barre-seg">${s.seg.map(o => `<button ${x.A(o.ouvrir)} class="${o.on ? 'is-on' : ''}"${o.titre ? ` title="${esc(o.titre)}"` : ''}>${esc(o.nom)}${o.n != null ? `<small class="${o.ko ? 'ko' : ''}">${esc(o.n)}</small>` : ''}${o.fermer ? `<span ${x.A(o.fermer)} class="sva-barre-x" role="button" aria-label="Fermer la visite" title="Fermer">×</span>` : ''}</button>`).join('')}</div>
    <span class="sva-barre-esp"></span><button ${x.A(s.relire)} class="btn" title="${esc(s.lu)}">Relire</button>
    <button ${x.A(s.creer.ouvrir)} class="btn btn--primary sva-creer${s.creer.on ? ' is-on' : ''}">+ Créer une visite</button></div>`;
  if (s.traiter) { return `<div data-screen="suivi-assistant">${tete}${msgDe(esc, s.msg)}${onglets}<div class="sva-panneau sva-pts sva-traiter">${tplTraiter(s.traiter, x)}</div>${apercu}</div>`; }
  if (s.pointsDecides) { return `<div data-screen="suivi-assistant">${tete}${msgDe(esc, s.msg)}${onglets}<div class="sva-panneau sva-pts">${tplPointsDecides(s.pointsDecides, x)}</div>${apercu}</div>`; }
  if (s.types) { return `<div data-screen="suivi-assistant">${tete}${msgDe(esc, s.msg)}${onglets}<div class="sva-panneau sva-pts">${tplTypes(s.types, x)}</div>${apercu}</div>`; }
  if (s.controles) { return `<div data-screen="suivi-assistant">${tete}${msgDe(esc, s.msg)}${onglets}<div class="sva-panneau sva-pts">${tplControles(s.controles, x)}</div>${apercu}</div>`; }
  if (s.nonSignees) { return `<div data-screen="suivi-assistant">${tete}${msgDe(esc, s.msg)}${onglets}<div class="sva-panneau sva-pts">${tplNonSignees(s.nonSignees, x)}</div>${apercu}</div>`; }
  let gauche, barre = '';
  if (s.indispo) { gauche = panne(esc, s.indispo); }
  else if (s.pasChargement) { gauche = `<div class="mko-mu" style="padding:20px">${esc(s.pasChargement)}</div>`; }
  else {
    const e = s.etapes.find(y => y.etat === 'cur');
    barre = stepperHtml(s.etapes, x);
    gauche = `<div class="sva-ouvert"><div class="sva-pl">${e.n ? 'Étape ' + e.n + ' sur ' + NB_ETAPES : 'Sur la tablette'} · ${esc(e.nom)}</div>${pasHtml(s.pas, x)}</div>`;
  }
  return `<div data-screen="suivi-assistant">${tete}${msgDe(esc, s.msg)}${onglets}<div class="sva-panneau sva-h">${barre}<div class="sva-gauche">${gauche}</div><div class="sva-droite">${s.fiche ? ficheHtml(s.fiche, x) : ''}</div></div>${apercu}</div>`;
}

/* « À traiter » (17/12/2026, maquette docs/maquettes/visites-visuel) : un tableau groupé par étape ; la couleur du texte dit
 * l'urgence (rouge : délai court, retard, pas faite ; vert : en visite), le point de 8 px le feu du magasin. Pas de badge. */
function tplTraiter(T, x){
  const { esc } = x;
  if (!T.groupes.length) { return `<div class="sva-tr-vide">Rien n’attend le bureau.<button ${x.A(T.creer)} class="btn">+ Créer une visite</button></div>`; }
  return `<div style="overflow-x:auto"><table class="mko-tab sv-tab sva-tr-tab"><thead><tr><th>Magasin</th><th>Visite</th><th>Où elle en est</th><th>Échéance</th><th>Consultant</th><th></th></tr></thead><tbody>
    ${T.groupes.map(g => `<tr class="g"><td colspan="6">${esc(g.nom)} · ${g.lignes.length}</td></tr>${g.lignes.map(l => `<tr class="clic" ${x.A(l.ouvrir)}>
      <td><i class="sva-feu ${esc(l.feu)}"></i>${esc(l.court)}</td><td>${esc(l.visite)}</td><td class="${esc(l.etatCls)}">${esc(l.etat)}</td>
      <td class="${esc(l.echCls)}">${esc(l.ech)}</td><td class="mu">${esc(l.consultant || '—')}</td><td class="act">${esc(l.action)} ›</td></tr>`).join('')}`).join('')}
  </tbody></table></div><div class="sva-tr-pied">La plus pressée d’abord. Une ligne ouverte prend sa place dans la barre, fermée par ×.</div>`;
}

/* L'onglet des visites non signées (19/11/2026) : par groupe, chaque visite s'ouvre dans l'assistant ou s'efface. */
function tplNonSignees(N, x){
  const { esc } = x;
  const filtres = `<div class="sva-ptf">${sel(x, esc, N.setShop, N.magasins, 'height:34px;max-width:260px')}<span class="sva-aide">Une visite se signe sur la tablette, quand le consultant la termine.</span></div>`;
  if (!N.groupes.length) { return filtres + `<div class="mko-mu" style="padding:18px 2px">${N.total ? 'Aucune visite non signée pour ce magasin.' : 'Aucune visite non signée : toutes celles qui ont eu lieu sont signées, et aucune n’est prévue.'}</div>`; }
  return filtres + N.groupes.map(g => `<div class="sva-sect"><h3 class="${esc(g.cls)}">${esc(g.nom)}</h3><span class="sva-aide-g">${esc(g.aide)}</span><span class="mini">${g.lignes.length}</span></div>
    <div style="overflow-x:auto"><table class="mko-tab sv-tab sva-ptab sva-nstab"><thead><tr><th>Magasin</th><th>Prévue le</th><th>Type</th><th>Consultant</th><th>Où elle en est</th><th>Déjà saisi</th><th></th></tr></thead>
    <tbody>${g.lignes.map(l => `<tr><td><b>${esc(l.court)}</b></td><td>${esc(l.le)}${l.quand ? `<small>${esc(l.quand)}</small>` : ''}</td><td>${esc(l.type)}</td><td>${esc(l.qui)}</td>
      <td>${esc(l.etat)}</td><td><small class="${l.saisi === 'rien de saisi' ? '' : 'att'}" style="margin:0">${esc(l.saisi)}</small></td>
      <td class="sva-nsact"><button ${x.A(l.ouvrir)} class="mko-pied-btn">Ouvrir</button><button ${x.A(l.effacer)} class="mko-pied-btn sva-effacer" ${N.busy ? 'disabled' : ''} title="Effacer cette visite et tout ce qu’elle a produit">Effacer</button></td></tr>`).join('')}</tbody></table></div>`).join('');
}

/* L'onglet des types de visite (09/12/2026, maquette types-visite, écran 1 ; lot 2 le 10/12/2026, maquette types-visite/lot2) : les types
 * à gauche, les réglages du type choisi et son formulaire à droite. Pas de badge : un type inactif s'écrit en gris, une tâche
 * introuvable en rouge, ce qui ne compte pas en gris. */
function tplTypes(T, x){
  const { esc } = x;
  if (T.chargement) { return `<div class="mko-mu" style="padding:18px 2px">${esc(T.chargement)}</div>`; }
  if (T.indispo) { return panne(esc, T.indispo); }
  const E = T.edite;
  const liste = `<div class="sva-ty-g"><h3>Les types <small>${T.liste.filter(t => !t.brouillon).length} · siège seulement</small></h3>
    <table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-ty-liste"><thead><tr><th>Type</th><th>Mode</th><th>Durée</th><th>Contrôles</th></tr></thead><tbody>
    ${T.liste.map(t => `<tr class="${t.choisir ? 'clic' : 'brouillon'}${t.on ? ' on' : ''}${t.actif ? '' : ' off'}" ${x.A(t.choisir)}><td>${esc(t.nom)}${t.actif ? '' : ' <small>inactif</small>'}</td><td>${esc(t.mode)}</td><td>${esc(t.duree)}</td><td class="${t.dynamique ? 'mu' : ''}">${esc(t.controles)}</td></tr>`).join('')}</tbody></table>
    <div class="sva-ty-btns"><button ${x.A(T.nouveau)} class="mko-pied-btn">+ Nouveau type</button>${E ? `<button ${x.A(T.dupliquer)} class="mko-pied-btn">Dupliquer « ${esc(E.nom)} »</button>` : ''}</div></div>`;
  // L'assistant, à la place du type ouvert : il reprend les morceaux de l'écran (réglages, barre des étapes, contrôle ouvert, ajout).
  if (T.assistant) {
    const xa = Object.assign({}, x, { sv: { reglages: (R, id) => reglagesHtml(R, R.profils, R.setProfil, x, id), ed: e => edHtml(e, x), refus: r => refusHtml(r, x),
      stepper: e => stepperHtml(e, x, { sansPhases: true, cls: 'sva-as-st', label: 'Les étapes de l’assistant' }),
      barre: B => barreHtml(B, x), panneau: P => panneauHtml(P, x), liste: (G, L, o) => listeHtml(G, L, x, o) } });
    return `<div class="sva-ty">${liste}${tplAssistant(T.assistant, xa)}</div>`;
  }
  if (!E) { return `<div class="sva-ty">${liste}<div class="sva-ty-d"><div class="mko-mu">Aucun type.</div></div></div>`; }
  const reglages = reglagesHtml(E, T.profils, T.setProfil, x);
  const Fo = T.formulaire;
  let groupes = '';
  if (T.dynamique) { groupes = `<div class="mko-mu" style="padding:12px 2px">${esc(T.dynamique)}</div>`; }
  else if (Fo) { groupes = formulaireHtml(Fo, x); }
  else if (!T.controles.length) { groupes = '<div class="mko-mu" style="padding:12px 2px">Aucun contrôle pour ce type.</div>'; }
  else {
    let dernier = null; const lignes = [];
    T.controles.forEach(c => { if (c.module !== dernier) { dernier = c.module; lignes.push(`<tr class="mod"><td colspan="3">${esc(c.module)} · ${T.controles.filter(y => y.module === c.module).length}</td></tr>`); }
      lignes.push(`<tr><td>${esc(c.libelle)}</td><td class="${c.photo === 'aucune' ? 'mu' : ''}">${esc(c.photo)}</td><td class="${c.sansReponse ? 'mu' : ''}">${esc(c.reponse)}</td></tr>`); });
    groupes = `<table class="mko-tab sv-tab sva-ptab sva-ty-tab"><thead><tr><th>Contrôle</th><th>Photo</th><th>Réponse</th></tr></thead><tbody>${lignes.join('')}</tbody></table>`;
  }
  const pied = Fo ? Fo.pied : T.lecture;
  const detail = `<div class="sva-ty-d"><h3 class="sva-as-h${E.actif ? '' : ' mu'}"><span>${esc(E.nom)}${E.actif ? '' : ' <small>inactif</small>'}</span>${E.assistant ? `<button ${x.A(E.assistant)} class="mko-pied-btn">Assistant du type</button>` : ''}</h3>${reglages}${groupes}
    ${T.erreur ? `<div class="ko sva-ty-err">${esc(T.erreur)}</div>` : ''}${Fo && Fo.erreur ? refusHtml(Fo.erreur, x) : ''}
    <div class="sva-ty-btns"><button ${x.A(T.enregistrer)} class="cx-btn prim" ${T.busy || T.enregistrerOff ? 'disabled' : ''}>${T.busy ? 'Enregistrement…' : 'Enregistrer le type'}</button><button ${x.A(T.desactiver)} class="mko-pied-btn">${E.actif ? 'Désactiver' : 'Réactiver'}</button></div>
    ${Fo && Fo.retires ? `<p class="sva-ty-pied sva-ty-ret"><b>${esc(Fo.retires.n)}</b>${Fo.retires.quoi ? ' (' + esc(Fo.retires.quoi) + ')' : ''} : ${esc(Fo.retires.txt)} <button ${x.A(Fo.retires.remettre)} class="sva-ty-rem">Tout remettre</button></p>` : ''}
    ${pied && !(Fo && Fo.vide) ? `<p class="sva-ty-pied">${esc(pied)}</p>` : ''}</div>`;
  return `<div class="sva-ty">${liste}${detail}</div>`;
}

// Les réglages d'un type (le type ouvert, l'étape 1 de l'assistant) : nom, mode, durée, annoncée ou inopinée, rapport automatique, profil.
function reglagesHtml(E, profils, setProfil, x, nomId){
  const { esc } = x;
  const seg = (opts) => segHtml(opts, x);
  const mode = seg([{ nom: 'Sur place', on: E.mode === 'sur_place', fn: E.setMode('sur_place') }, { nom: 'Visio', on: E.mode === 'visio', fn: E.setMode('visio') }, { nom: 'Au choix', on: E.mode === 'au_choix', fn: E.setMode('au_choix') }]);
  return `<div class="sva-ty-reg">
    <div class="f"><label>Nom</label><input class="mko-inp"${nomId ? ` id="${esc(nomId)}"` : ''} value="${esc(E.nom)}" ${x.I(E.setNom)}></div>
    <div class="f"><label>Mode</label>${mode}</div>
    <div class="f"><label>Durée (min)</label><input type="number" min="15" max="480" step="5" class="mko-inp" value="${esc(E.duree)}" ${x.C(E.setDuree)}><small class="sva-ty-aide">${esc(E.dureeAide)}</small></div>
    <div class="f"><label>Le franchisé</label>${seg([{ nom: 'Annoncée', on: E.annoncee, fn: E.annoncer }, { nom: 'Inopinée', on: !E.annoncee, fn: E.inopiner, off: E.inopineeOff }])}</div>
    <div class="f"><label>Rapport automatique</label>${seg([{ nom: 'Oui', on: E.rapportAuto, fn: E.auto }, { nom: 'Non', on: !E.rapportAuto, fn: E.manuel }])}</div>
    <div class="f"><label>Profil</label>${sel(x, esc, setProfil, profils, 'height:34px')}</div>
    ${E.helpdeskOui ? `<div class="f"><label>Formulaire du helpdesk</label>${seg([{ nom: 'Oui', on: E.formulaireHelpdesk, fn: E.helpdeskOui, off: E.helpdeskOff }, { nom: 'Non', on: !E.formulaireHelpdesk, fn: E.helpdeskNon, off: E.helpdeskOff }])}<small class="sva-ty-aide">${esc(E.helpdeskOff ? 'visio seulement' : 'sur la page du lien de la visio')}</small></div>` : ''}</div>`;
}

// Le sélecteur segmenté du design system (§7.6) : [{nom, on, fn, off}] ; `off` grise le choix et dit pourquoi.
const segHtml = (opts, x) => `<div class="seg">${opts.map(o => `<button ${x.A(o.fn)} class="${o.on ? 'is-on' : ''}"${o.off ? ` disabled title="${x.esc(o.off)}"` : ''}>${x.esc(o.nom)}</button>`).join('')}</div>`;

// « Ajouter un contrôle » : la recherche dans les tâches TF Buddy, ses résultats, et la création d'une tâche de visite.
function rechercheHtml(R, x, ph){
  const { esc } = x;
  return `<input class="mko-inp" id="sva-l2-q" placeholder="${esc(ph || 'Chercher une tâche TF Buddy')}" value="${esc(R.q)}" ${x.I(R.setQ)}>
    ${R.etat ? `<div class="mko-mu sva-l2-et">${esc(R.etat)}</div>` : ''}
    ${R.resultats.length ? `<table class="mko-tab sv-tab sva-ptab sva-ty-tab"><tbody>${R.resultats.map(t => `<tr><td>${esc(t.nom)}</td><td class="mu">${esc(t.ou)}</td>
      <td class="mu sva-l2-dans">${t.ajouter ? `<button ${x.A(t.ajouter)} class="mko-pied-btn">Ajouter</button>` : esc(t.dans)}</td></tr>`).join('')}</tbody></table>` : ''}
    ${R.creer ? `<div class="sva-ty-btns"><button ${x.A(R.creer.fn)} class="mko-pied-btn">+ Créer « ${esc(R.creer.nom)} » comme tâche de visite</button></div>` : ''}`;
}

// Un refus du serveur, en clair : le message, puis chaque opération refusée par TF Buddy.
const refusHtml = (R, x) => `<div class="ko sva-ty-err">${x.esc(R.txt)}</div>${R.ops && R.ops.length ? `<ul class="sva-l2-ops">${R.ops.map(o => `<li>${x.esc(o)}</li>`).join('')}</ul>` : ''}`;

/* Les contrôles d'un type (17/12/2026, maquette docs/maquettes/checklists-visuel) : la barre « Contrôles » et ses trois ajouts, le
 * panneau de l'ajout ouvert juste dessous (au-dessus de la liste), puis la liste par module. Un module se replie d'un clic, « + ici »
 * ajoute une tâche dedans. La valeur habituelle s'écrit en gris, l'exception en noir ; « aussi au magasin » sous le nom. Servis au
 * type ouvert et à l'étape 3 de l'assistant (x.sv). Pas de badge. */
function barreHtml(B, x){
  const b = (k, nom, fn) => `<button ${x.A(fn)} class="btn sva-cb-b${B.on === k ? ' is-on' : ''}" aria-pressed="${B.on === k ? 'true' : 'false'}">${nom}</button>`;
  return `<div class="sva-cbar"><h4>${x.esc(B.titre)}<small>${x.esc(B.sous)}</small></h4>${B.toutRetirer ? `<button ${x.A(B.toutRetirer)} class="sva-cb-ret">Tout retirer</button>` : ''}${b('tache', '+ Tâche', B.tache)}${b('checklist', '+ Checklist TF Buddy', B.checklist)}${b('module', '+ Module', B.module)}</div>`;
}
function panneauHtml(P, x){
  if (!P) { return ''; }
  const { esc } = x;
  let corps = '';
  if (P.quoi === 'module') {
    const M = P.module;
    corps = `<div class="sva-cb-mod"><input class="mko-inp" id="sva-l2-mod" placeholder="Nom du module" value="${esc(M.nom)}" ${x.I(M.setNom)}><button ${x.A(M.ajouter)} class="btn btn--primary">Ajouter le module</button></div>`;
  } else if (P.quoi === 'checklist') { corps = tplChecklist(P.checklist, x); }
  else { corps = rechercheHtml(P.recherche, x, 'Chercher une tâche TF Buddy, ou taper le nom d’un contrôle à créer…'); }
  return `<div class="sva-cb-p"><div class="sva-cb-pt"><span>${esc(P.titre)}</span><button ${x.A(P.fermer)} class="btn">Fermer</button></div>${corps}</div>`;
}
/* La liste : G les modules {module, nom, n, src, plie, basculer, ici, vide, deposer}, L les lignes {k, module, libelle, sous, introuvable,
 * photo, photoMu, reponse, reponseMu, score, scoreMu, ouvert, off, ouvrir, monter, descendre, glisser, deposer, ed, garde, basculer} ;
 * o.cases : une case par ligne (l'assistant). */
function listeHtml(G, L, x, o){
  const { esc } = x, cases = !!(o && o.cases), ret = L.some(l => l.retirer) || G.some(g => g.retirer), n = (cases ? 6 : 5) + (ret ? 1 : 0);
  const rangs = [];
  G.forEach(g => {
    rangs.push(`<tr class="mod sva-cm${g.plie ? ' plie' : ''}" ${x.DP(g.deposer)}><td colspan="${n}"><button ${x.A(g.basculer)} class="sva-cm-t" aria-expanded="${g.plie ? 'false' : 'true'}" title="${g.plie ? 'Déplier' : 'Replier'}"><i>${g.plie ? '›' : '⌄'}</i>${esc(g.nom)} · ${esc(g.n)}${g.src ? `<span class="sva-cm-src">${esc(g.src)}</span>` : ''}</button>${g.plie ? '' : `<button ${x.A(g.ici)} class="sva-cm-ici" title="Ajouter une tâche dans « ${esc(g.nom)} »">+ ici</button>${g.retirer ? `<button ${x.A(g.retirer)} class="sva-cm-ret" title="Retirer « ${esc(g.nom)} » et ses contrôles du type">Retirer le module</button>` : ''}`}</td></tr>`);
    if (g.plie) { return; }
    if (g.vide) { rangs.push(`<tr ${x.DP(g.deposer)}><td colspan="${n}" class="mu">Glissez un contrôle ici.</td></tr>`); }
    L.filter(l => l.module === g.module).forEach(l => {
      rangs.push(`<tr class="clic${l.ouvert ? ' on' : ''}${l.off ? ' off' : ''}" ${x.A(l.ouvrir)} ${x.DP(l.deposer)}>
        ${cases ? `<td class="sva-cl-case"><input type="checkbox" aria-label="Garder « ${esc(l.libelle)} »"${l.garde ? ' checked' : ''} ${x.A(l.basculer)}></td>` : ''}
        <td class="sva-l2-poi"><span class="sva-l2-h" draggable="true" ${x.DS(l.glisser)} ${x.A(() => {})} title="Glisser pour changer l’ordre ou le module">⋮⋮</span><button ${x.A(l.monter)} class="sva-l2-mv" title="Monter" aria-label="Monter « ${esc(l.libelle)} »">↑</button><button ${x.A(l.descendre)} class="sva-l2-mv" title="Descendre" aria-label="Descendre « ${esc(l.libelle)} »">↓</button></td>
        <td class="${l.introuvable ? 'ko' : ''}">${esc(l.libelle)}${l.sous ? `<small class="sva-sous${l.introuvable ? ' ko' : ''}">${esc(l.sous)}</small>` : ''}</td>
        <td class="sva-nw${l.photoMu ? ' mu' : ''}">${esc(l.photo)}</td><td class="sva-nw${l.reponseMu ? ' mu' : ''}">${esc(l.reponse)}</td><td class="sva-nw${l.scoreMu ? ' mu' : ''}">${esc(l.score)}</td>${ret ? `<td class="sva-l2-x">${l.retirer ? `<button ${x.A(l.retirer)} class="sva-l2-ret" title="Retirer du type" aria-label="Retirer « ${esc(l.libelle)} » du type">×</button>` : ''}</td>` : ''}</tr>`);
      if (l.ed) { rangs.push(`<tr class="sva-l2-edr"><td colspan="${cases ? 2 : 1}"></td><td colspan="${ret ? 5 : 4}">${edHtml(l.ed, x)}</td></tr>`); }
    });
  });
  return `<table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-l2-tab${cases ? ' sva-as-tab' : ''}"><thead><tr>${cases ? '<th></th>' : ''}<th></th><th>Contrôle</th><th>Photo</th><th>Réponse</th><th>Score</th>${ret ? '<th></th>' : ''}</tr></thead><tbody>${rangs.join('')}</tbody></table>`;
}
function formulaireHtml(F, x){
  const vide = F.vide && !F.groupes.length ? '<div class="sva-ty-vide"><b>Aucun contrôle</b>+ Tâche, + Checklist TF Buddy ou + Module pour reconstruire le type.</div>' : '';
  return barreHtml(F.barre, x) + panneauHtml(F.panneau, x) + listeHtml(F.groupes, F.lignes, x) + vide;
}

/* Un contrôle ouvert : néerlandais, photo, réponse (unité et bornes d'un nombre, choix), score ; grisé pour une tâche du magasin. */
function edHtml(E, x){
  const { esc } = x;
  const f = (lab, corps, cls) => `<div class="f${cls ? ' ' + cls : ''}"><label>${esc(lab)}</label>${corps}</div>`;
  const inp = (v, fn, off, ph) => `<input class="mko-inp" value="${esc(v == null ? '' : v)}"${ph ? ` placeholder="${esc(ph)}"` : ''} ${off ? 'disabled' : x.I(fn)}>`;
  const liste = (opts, fn, off) => `<select class="mko-inp" ${off ? 'disabled' : x.C(fn)}>${opts.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>`;
  const photo = segHtml(E.photos, x);
  const champs = [
    E.nom ? f('Nom', inp(E.nom.v, E.nom.set, E.nom.off) + (E.nom.aide ? `<small class="sva-ty-aide">${esc(E.nom.aide)}</small>` : ''), 'sva-l2-nom') : '',
    f('Néerlandais', inp(E.nl, E.setNl, E.nlOff)),
    f('Photo', photo),
    f('Réponse', liste(E.reponses, E.setReponse)),
    E.nombre ? f('Unité, de, à', `<span>${inp(E.nombre.unite, E.nombre.setUnite, false, 'unité')}${inp(E.nombre.min, E.nombre.setMin, false, 'de')}${inp(E.nombre.max, E.nombre.setMax, false, 'à')}</span>`, 'sva-l2-n') : '',
    f('Score', liste(E.scores, E.setScore, E.scoreOff)),
    E.modules ? f('Module', liste(E.modules, E.setModule)) : '',
    E.choix ? f('Choix', E.choix.lignes.map(c => `<div class="sva-l2-ch">${inp(c.fr, c.setFr, false, 'En français')}${inp(c.nl, c.setNl, false, 'En néerlandais')}<label><input type="checkbox"${c.ko ? ' checked' : ''} ${x.C(c.basculeKo)}> écart</label><button ${x.A(c.retirer)} class="mko-pied-btn">Retirer</button></div>`).join('')
      + `<button ${x.A(E.choix.ajouter)} class="mko-pied-btn"${E.choix.plein ? ' disabled' : ''}>+ Choix</button>`, 'sva-l2-plein') : ''
  ].join('');
  return `<div class="sva-l2-ed">${champs}${E.aide ? `<small class="sva-ty-aide">${esc(E.aide)}</small>` : ''}
    ${E.err ? `<div class="sva-l2-plein">${refusHtml(E.err, x)}</div>` : ''}
    ${E.actions.length ? `<div class="sva-ty-btns sva-l2-plein">${E.actions.map(a => `<button ${x.A(a.fn)} class="${a.prim ? 'cx-btn prim' : 'mko-pied-btn'}"${E.busy ? ' disabled' : ''}>${esc(a.nom)}</button>`).join('')}</div>` : ''}</div>`;
}

/* L'onglet « Contrôles » (10/12/2026, lot 2, maquette types-visite/lot2) : toutes les tâches utilisées en visite, filtrées ; une ligne
 * s'ouvre comme dans un type ; une tâche introuvable chez TF Buddy en rouge. */
function tplControles(C, x){
  const { esc } = x;
  if (C.chargement) { return `<div class="mko-mu" style="padding:18px 2px">${esc(C.chargement)}</div>`; }
  if (C.indispo) { return panne(esc, C.indispo); }
  const liste = (opts, fn) => `<select class="mko-inp" ${x.C(fn)}>${opts.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>`;
  const Fi = C.filtres;
  const filtres = `<div class="sva-l2-fi"><input class="mko-inp" id="sva-l2-cq" placeholder="Chercher un contrôle" value="${esc(Fi.q)}" ${x.I(Fi.setQ)}>${liste(Fi.modules, Fi.setModule)}${liste(Fi.types, Fi.setType)}</div>`;
  const rangs = C.lignes.map(l => {
    const tete = `<td class="${l.introuvable ? 'ko' : ''}">${esc(l.nom)}</td><td class="${l.magasin ? '' : 'mu'}">${esc(l.tache)}</td><td>${esc(l.module)}</td>`;
    if (l.introuvable) { return `<tr>${tete}<td colspan="4" class="ko">tâche introuvable chez TF Buddy · les visites déjà créées gardent leur copie</td></tr>`; }
    return `<tr class="clic${l.ouvert ? ' on' : ''}" ${x.A(l.ouvrir)}>${tete}<td class="${l.photo === 'aucune' ? 'mu' : ''}">${esc(l.photo)}</td><td class="${l.sansReponse ? 'mu' : ''}">${esc(l.reponse)}</td>
      <td class="${l.score === '—' ? 'mu' : ''}">${esc(l.score)}</td><td class="${l.types ? '' : 'mu'}">${esc(l.types || 'aucun type')}</td></tr>`
      + (l.ed ? `<tr class="sva-l2-edr"><td colspan="7">${edHtml(l.ed, x)}</td></tr>` : '');
  }).join('');
  const table = C.vide ? `<div class="mko-mu" style="padding:12px 2px">${esc(C.vide)}</div>`
    : `<table class="mko-tab sv-tab sva-ptab sva-ty-tab"><thead><tr><th>Contrôle</th><th>Tâche TF Buddy</th><th>Module</th><th>Photo</th><th>Réponse</th><th>Score</th><th>Utilisé dans</th></tr></thead><tbody>${rangs}</tbody></table>`;
  const N = C.creation;
  let creation = '';
  if (N) {
    const corps = N.ed ? (N.choisi ? `<div class="sva-l2-choisi">${esc(N.choisi)}</div>` : '') + edHtml(N.ed, x)
      : `<input class="mko-inp" id="sva-l2-mq" placeholder="Chercher une tâche TF Buddy" value="${esc(N.q)}" ${x.I(N.setQ)}>
        ${N.etat ? `<div class="mko-mu sva-l2-et">${esc(N.etat)}</div>` : ''}
        ${N.resultats.length ? `<table class="mko-tab sv-tab sva-ptab sva-ty-tab"><tbody>${N.resultats.map(t => `<tr><td>${esc(t.nom)}</td><td class="mu">${esc(t.ou)}</td>
          <td class="mu sva-l2-dans">${t.choisir ? `<button ${x.A(t.choisir)} class="mko-pied-btn">Choisir</button>` : esc(t.dans)}</td></tr>`).join('')}</tbody></table>` : ''}
        <div class="sva-ty-btns"><button ${x.A(N.annuler)} class="mko-pied-btn">Annuler</button></div>`;
    creation = `<div class="sva-l2-aj"><b>${esc(N.titre)}</b>${corps}</div>`;
  }
  const btns = N ? '' : `<div class="sva-ty-btns"><button ${x.A(C.nouvelle)} class="cx-btn prim">+ Nouvelle tâche de visite</button><button ${x.A(C.tacheMagasin)} class="mko-pied-btn">+ Tâche du magasin</button></div>`;
  return `<div class="sva-ty-d sva-l2-ct"><h3>Contrôles <small>${esc(C.compte)}</small></h3>${filtres}${table}${creation}${btns}
    <p class="sva-ty-pied">Une tâche se règle une fois ici et vaut dans tous les types qui l’utilisent.</p></div>`;
}

/* L'onglet des points décidés : filtres, puis un tableau par échéance. */
function tplPointsDecides(P, x){
  const { esc } = x;
  const filtres = `<div class="sva-ptf">${sel(x, esc, P.setShop, P.magasins, 'height:34px;max-width:260px')}<span class="sva-seg">${P.filtres.map(f => `<button ${x.A(f.choisir)} class="${f.on ? 'on lu' : ''}">${esc(f.nom)}</button>`).join('')}</span></div>`;
  if (!P.groupes.length) { return filtres + `<div class="mko-mu" style="padding:18px 2px">${P.total ? 'Aucun point pour ce filtre.' : 'Aucun point ouvert : tout ce qui a été décidé est fait.'}</div>`; }
  return filtres + P.groupes.map(g => `<div class="sva-sect"><h3 class="${esc(g.cls)}">${esc(g.nom)}</h3><span class="mini">${g.lignes.length}</span></div>
    <div style="overflow-x:auto"><table class="mko-tab sv-tab sva-ptab"><thead><tr><th>Prio</th><th>Le point décidé</th><th>Magasin</th><th>Qui le fait</th><th>Pour quand</th><th>Statut</th></tr></thead>
    <tbody>${g.lignes.map(l => `<tr${l.ouvrir ? ' class="clic" ' + x.A(l.ouvrir) + ' title="Ouvrir la visite"' : ''}><td><span class="gc-st ${l.prio === 'P0' ? 'p0' : ''}">${esc(l.prio)}</span></td>
      <td><b>${esc(l.titre)}</b>${l.piste ? ' <span class="gc-pill info">piste CA</span>' : ''}${l.detail ? `<small>${esc(l.detail)}</small>` : ''}</td>
      <td>${esc(l.court)}<small>${esc(l.origine)}</small></td><td>${esc(l.qui)}</td>
      <td><b>${esc(l.echeance)}</b><small class="${l.delaiKo ? 'ko' : ''}">${esc(l.delai)}</small></td><td><span class="gc-pill ${esc(l.statutCls)}">${esc(l.statut)}</span></td></tr>`).join('')}</tbody></table></div>`).join('');
}

/* Le mode de la visite : le duo si le type est au choix, sinon une ligne ; en visio, le lien. */
function modeHtml(M, x, esc){
  if (!M) { return ''; }
  const choix = M.fixe ? `<p class="sva-lead">${M.fixe === 'visio' ? 'En visio' : 'Sur place'}</p>` : `<div class="sva-duo">${duo(x, esc, { nom: 'Sur place', on: M.on === 'sur_place', fn: M.choisirSurPlace }, { nom: 'Visio', on: M.on === 'visio', fn: M.choisirVisio })}</div>`;
  const lien = M.on === 'visio' ? `<div class="gc-form sva-lienv"><div class="f"><label>Lien de la visio</label><input type="url" class="mko-inp" placeholder="https://" value="${esc(M.lien)}" ${x.C(M.setLien)}></div></div><small>${esc(M.sous)}</small>${M.odjParti ? `<small class="sva-ln">${esc(M.odjParti)}</small>` : ''}` : '';
  return `<div class="sva-sect"><h3>Le mode</h3></div>${choix}${lien}`;
}

/* L'étape ouverte. */
function pasHtml(P, x){
  const { esc } = x;
  if (!P) { return ''; }
  const tete = `<h2 class="sva-q">${esc(P.question)}</h2>${P.lead ? `<p class="sva-lead">${esc(P.lead)}</p>` : ''}`;
  if (P.cle === 'magasin') {
    return tete + `<div class="sva-mags">${P.magasins.map(m => `<button ${x.A(m.choisir)} class="sva-mag${m.on ? ' on' : ''}"><span class="t"><i class="gc-feu ${esc(m.feu)}"></i>${esc(m.court)}</span><span class="l">${esc(m.l1)}</span>
      <span class="l mu">${esc(m.derniere)}</span><span class="l ${m.pointsKo ? 'ko' : 'mu'}">${esc(m.points)}</span>${m.prochaine ? `<span class="l mu">${esc(m.prochaine)}</span>` : ''}</button>`).join('')}</div>`;
  }
  if (P.cle === 'visite') {
    return tete + `<div class="sva-sect"><h3>Le type de visite</h3></div><div class="sva-liste">${P.types.map(t => `<button ${x.A(t.choisir)} class="sva-ln${t.on ? ' on' : ''}"><span class="sva-rad${t.on ? ' on' : ''}"></span><span><b>${esc(t.nom)}</b><small>${esc(t.sous)}</small></span><span class="r">${esc(t.defaut)}</span></button>`).join('')}</div>
      ${modeHtml(P.mode, x, esc)}${P.visio ? tplVisioPrep(P.visio, x) : ''}
      <div class="sva-sect"><h3>Le franchisé</h3></div><div class="sva-duo">${duo(x, esc, { nom: 'Annoncée', on: P.annoncee, fn: P.annoncer }, { nom: 'Inopinée', on: !P.annoncee, fn: P.inopiner, off: P.inopineeOff })}<small>${esc(P.annonceeSous)}</small></div>
      <div class="sva-sect"><h3>Quand, et qui y va</h3></div><div class="gc-form sva-f4">
        <div class="f"><label>Date</label><input type="date" class="mko-inp" value="${esc(P.date)}" ${x.C(P.setDate)}></div>
        <div class="f"><label>Heure</label><input type="time" class="mko-inp" value="${esc(P.heure)}" ${x.C(P.setHeure)}></div>
        <div class="f"><label>Durée (min)</label><input type="number" class="mko-inp" value="${esc(P.duree)}" ${x.C(P.setDuree)}></div>
        <div class="f"><label>Consultant</label>${sel(x, esc, P.setCons, P.consultants)}</div></div>
      <div class="sva-act"><button ${x.A(P.valider)} class="cx-btn prim sva-lg" ${P.busy ? 'disabled' : ''}>${P.busy ? 'Un instant…' : esc(P.action) + ' →'}</button>${P.nouvelle ? '<span class="sva-aide">Rien n’est créé avant ce bouton.</span>' : ''}</div>`;
  }
  if (P.cle === 'dossier') {
    const p = P.prep;
    if (!p || p.chargement) { return tete + '<div class="mko-mu">Assemblage du dossier…</div>'; }
    if (p.indispo) { return tete + `<div class="ko">${esc(p.indispo)}</div>`; }
    return tete + `<div class="sva-sect"><h3>Le dossier du magasin</h3><span class="mini">${p.dossier.filter(b => b.inclus).length} sur ${p.dossier.filter(b => !b.cockpit).length} partent</span></div>
      <div class="sva-liste">${p.dossier.map(b => `<button ${x.A(b.basculer)} class="sva-ln${b.inclus ? '' : ' off'}${b.interne ? ' int' : ''}"><span class="sva-cb${b.inclus ? ' on' : ''}"></span><span><b>${esc(b.titre)}</b>${b.interne ? ' <span class="sva-int">interne</span>' : ''}${b.alerte ? ` <span class="gc-pill ko">${esc(b.alerte)}</span>` : ''}
        <small>${esc(b.lignes.length ? b.lignes.slice(0, 2).join(' · ') : (b.motif || 'rien à signaler'))}</small></span><span class="r">${b.cockpit ? 'reste au cockpit, ne part pas sur la tablette' : (b.inclus ? (b.interne ? 'jamais montré au franchisé' : '') : 'retiré')}</span></button>`).join('')}</div>
      <div class="sva-sect"><h3>Vos demandes à ${esc(P.consultant)}</h3><span class="mini">elles ouvrent sa checklist · le franchisé lit celles de l’ordre du jour</span></div>
      <div class="sva-liste">${p.points.map(q => `<div class="sva-dm"><input class="mko-inp" value="${esc(q.libelle)}" ${x.I(q.setLib)} placeholder="Ce que ${esc(P.consultant)} doit regarder">
          <span class="sva-seg"><button ${q.odj ? '' : x.A(q.basculerOdj)} class="${q.odj ? 'on lu' : ''}">${ic('mail')}Ordre du jour</button><button ${q.odj ? x.A(q.basculerOdj) : ''} class="${q.odj ? '' : 'on in'}">${ic('lock')}Interne</button></span>
          <button ${x.A(q.retirer)} class="sva-x" title="retirer">✕</button></div>`).join('')}
        <div class="sva-ajout"><button ${x.A(p.ajouter)} class="mko-pied-btn">+ Ajouter une demande</button></div></div>
      <div class="sva-sect"><h3>Un mot pour ${esc(P.consultant)}</h3><span class="sva-int">interne</span><span class="mini">facultatif</span></div>
      <textarea class="mko-inp sv-ta" rows="2" ${x.I(p.setNote)} placeholder="Le contexte, ce qu’il faut savoir avant d’entrer">${esc(p.note)}</textarea>
      <div class="sva-act"><button ${x.A(P.continuer)} class="cx-btn prim sva-lg" ${P.busy ? 'disabled' : ''}>${P.busy ? 'Enregistrement…' : 'Continuer : l’envoi →'}</button><button ${x.A(P.enregistrer)} class="cx-btn" ${P.busy ? 'disabled' : ''}>Finir plus tard</button><span class="sva-aide">Rien ne part avant l’étape 4.</span></div>`;
  }
  if (P.cle === 'envoi') {
    return tete + `<div class="sva-liste">${P.recap.map(r => `<div class="sva-ln"><span class="sva-di">${ic(r.ic)}</span><span><b>${esc(r.t)}</b><small class="${r.ko ? 'ko' : ''}">${esc(r.s)}</small></span><span></span></div>`).join('')}</div>
      ${P.sansAdresse ? '<div class="ko" style="margin-top:8px;font-size:12px">Aucune adresse pour le franchisé : réglez-la dans Qui fait quoi.</div>' : ''}
      <div class="sva-act"><button ${x.A(P.envoyer)} class="cx-btn prim sva-lg" ${P.busy ? 'disabled' : ''}>${P.busy ? 'Envoi…' : esc(P.libelle) + ' →'}</button>${P.odjMaintenant ? `<button ${x.A(P.odjMaintenant)} class="cx-btn" ${P.busy ? 'disabled' : ''}>Envoyer l’ordre du jour maintenant</button>` : ''}</div>`;
  }
  if (P.cle === 'tablette') {
    return tete.replace('class="sva-lead"', `class="sva-lead${P.ko ? ' ko' : ''}"`) + `<div class="sva-act">${P.suite ? `<button ${x.A(P.suite)} class="cx-btn prim sva-lg">Adapter le rapport →</button>` : ''}<button ${x.A(P.tablette)} class="cx-btn">Ouvrir la visite sur tablette</button></div>`;
  }
  if (P.cle === 'rapport') { return tete + tplRapport(P.rap, x); }
  return tete + tplCorrections(P.corrections || [], P.points || [], x);
}

/* La fiche vivante. */
function ficheHtml(F, x){
  const { esc } = x;
  const puces = F.puces.map(p => typeof p === 'string' ? `<span>${esc(p)}</span>` : `<span class="${p.neuf ? 'neuf' : ''}">${esc(p.t)}</span>`).join('');
  const dest = F.dest.length ? `<div class="sva-fsec"><h4>Qui reçoit quoi</h4>${F.dest.map(d => `<div class="sva-dest${d.off ? ' off' : ''}"><span class="sva-di ${d.ic}">${ic(d.ic)}</span><span><b>${esc(d.qui)}</b><small class="${d.ko ? 'ko' : ''}">${esc(d.quoi)}</small></span><span class="q">${esc(d.quand || '')}</span></div>`).join('')}</div>` : '';
  let odj = '';
  if (F.odj && F.odj.texte) {
    let t = esc(F.odj.texte);
    (F.odj.sujets || []).filter(Boolean).forEach(su => { const e = esc(su); if (e && t.includes(e)) { t = t.split(e).join('<mark>' + e + '</mark>'); } });
    odj = `<div class="sva-fsec"><h4>L’ordre du jour, tel qu’il partira<span class="lang">${esc(F.odj.langue || '')}</span></h4><div class="sva-mail"><b>${esc(F.odj.sujet)}</b><pre>${t}</pre></div></div>`;
  }
  const suite = F.suite.length ? `<div class="sva-fsec"><h4>Et ensuite</h4>${F.suite.map(l => `<div class="sva-tl${l.fait ? ' fait' : ''}${l.cur ? ' cur' : ''}"><i></i><b>${esc(l.quand)}</b><span>${esc(l.quoi)}</span></div>`).join('')}</div>` : '';
  const Q = F.qr;
  const qr = Q ? `<div class="sva-fsec"><h4>Sur la tablette · visite n° ${esc(Q.id)}</h4><div class="sva-qr"><div class="sva-qrc">${Q.svg || '<span class="mko-mu">QR…</span>'}</div>
      <div><b>Scannez avec la tablette</b><small>${Q.faite ? 'elle ouvre cette visite : la review et le plan d’action.' : 'elle ouvre directement le contrôle de cette visite, sans chercher le magasin.'}</small>
      <button ${x.A(Q.copier)} class="sva-lien" title="${esc(Q.lien)}">Copier le lien</button></div></div></div>` : '';
  return `<div class="sva-fiche"><div class="sva-fh"><div class="sva-fk">Fiche de la visite<em>se remplit à chaque étape</em></div><div class="sva-ft">${esc(F.titre)}</div><div class="sva-fs">${esc(F.sous)}</div>${puces ? `<div class="sva-fb">${puces}</div>` : ''}</div>
    ${qr}${dest}${odj}${suite}<div class="sva-fpied">${ic('ok')}${esc(F.pied)}</div></div>`;
}

/* L'étape 5 : le brouillon de la tablette, relu au bureau, puis envoyé. */
function tplRapport(r, x){
  const { esc } = x;
  if (!r || r.chargement) { return '<div class="mko-mu">Lecture du brouillon…</div>'; }
  if (r.indispo) { return `<div class="ko">${esc(r.indispo)}</div>`; }
  const ro = r.envoye ? 'readonly' : '';
  const puces = l => `<div class="cx-puces">${l.map(o => `<button ${r.envoye ? '' : x.A(o.choisir)} class="cx-pu${o.on ? ' on' : ''}"${r.envoye ? ' disabled' : ''}>${esc(o.nom != null ? o.nom : o.n)}</button>`).join('')}</div>`;
  const champ = (lab, val, fn, rows) => `<div class="f sv-f1"><label>${lab}</label><textarea class="mko-inp sv-ta" rows="${rows}" ${ro} ${x.I(fn)}>${esc(val)}</textarea></div>`;
  // Le rapport automatique (lot 3) : null pour une visite sans enregistrement, l'écran est alors celui d'aujourd'hui.
  const L = r.l3, C = L && L.champs;
  const corpsTexte = C ? rapAutoChamps(r, x, ro, puces) : `${champ('En une phrase', r.phrase, r.setPhrase, 2)}${champ('Ce qui va bien', r.positif, r.setPositif, 2)}
    <div class="gc-form sv-f2"><div class="f"><label>Ressenti</label>${puces(r.sentiment)}</div><div class="f"><label>Exécution</label>${puces(r.execution)}</div><div class="f"><label>Clients</label>${puces(r.clients)}</div></div>
    <div class="f sv-f1"><label>Le vrai problème · causes</label>${puces(r.causes)}</div>
    ${champ('Vu sur place', r.diagnostic, r.setDiagnostic, 3)}${champ('Recommandation', r.reco, r.setReco, 3)}`;
  const texte = carte('Le rapport, partie par partie', r.langueFr ? 'en français' : 'rédigez en ' + esc(r.langue.toLowerCase()) + ' : le franchisé le lit tel quel', corpsTexte);
  const plans = L && r.plansIa ? rapAutoPlans(r, x) : carte('Les points', r.nInclus + ' partent au franchisé · ' + r.nInternes + ' restent internes',
    r.plans.length ? r.plans.map(p => `<div class="sv-plan${p.inclus ? '' : ' off'}"><div class="h">${p.modifiable ? bascule(x, p.inclus, p.basculer) : ''}<span class="gc-st ${p.priorite === 'P0' ? 'p0' : ''}">${esc(p.priorite)}</span>
        ${p.modifiable ? `<input class="mko-inp" value="${esc(p.titre)}" ${x.I(p.setTitre)}>` : `<b>${esc(p.titre)}</b>`}<span class="gc-pill ${p.statutCls}">${esc(p.statut)}</span></div>
      ${p.modifiable ? `<div class="sv-plan-d"><input class="mko-inp" value="${esc(p.detail)}" placeholder="Le détail, ce qui est attendu" ${x.I(p.setDetail)}>${sel(x, esc, p.setPrio, p.prios, 'width:70px')}<input type="date" class="mko-inp" style="width:140px" value="${esc(p.echeance)}" ${x.C(p.setEcheance)}></div>` : (p.detail ? `<div class="mko-mu">${esc(p.detail)}</div>` : '')}</div>`).join('')
      : '<div class="mko-mu">Aucun point proposé par la tablette.</div>');
  const photos = carte('Les photos', 'cochées = dans le rapport',
    r.photos.length ? `<div class="sv-photos">${r.photos.map(p => `<button ${x.A(p.basculer)} class="sv-ph${p.inclus ? ' on' : ''}"${p.basculer ? '' : ' disabled'}><img src="${esc(p.src)}" alt="" loading="lazy"><span>${esc(p.genre)}</span>${p.reperes ? `<em class="sv-rp" title="repères posés à la tablette">✎ ${esc(p.reperes)}</em>` : ''}</button>`).join('')}</div>` : '<div class="mko-mu">Aucune photo prise pendant la visite.</div>');
  const B = r.budget;
  const budget = B ? carte('Le chiffre face au budget', esc(B.ecarts + (B.arrete ? ' · ' + B.arrete : '')),
    `${B.pourquoi ? `<div class="f sv-f1"><label>Pourquoi · noté avec le franchisé</label><div class="sv-com">${esc(B.pourquoi)}</div></div>` : ''}
    ${B.pistes.length ? `<div class="f sv-f1"><label>Ses trois pistes de développement · ${esc(B.horizon)} ${esc(B.echeance)}</label><ol class="sv-ul">${B.pistes.map(p => `<li>${esc(p)}</li>`).join('')}</ol></div>` : ''}
    ${B.complet ? '' : '<div class="gc-pill att">incomplet à la tablette</div>'}<div class="mko-mu">Dans le rapport tel quel ; les pistes sont aussi parmi les points proposés.</div>`) : '';
  const S = r.score;
  const score = S ? carte('Le score de la visite', 'dans le rapport · la tablette ne le montre qu’avant la signature',
    `<div class="sv-sc"><b>${esc(S.score)}</b><span>/ 100</span><em>${esc(S.prec)}</em>${S.ecart ? `<i class="${esc(S.ecart.cls)}">${esc(S.ecart.txt)}</i>` : ''}</div>
    <div class="sv-scb"><i class="${esc(S.ton)}" style="width:${Math.max(0, Math.min(100, S.score))}%"></i></div>
    <div class="sv-scm">${S.modules.map(m => `<span>${esc(m.nom)}</span><div class="sv-scb"><i class="${esc(m.ton)}" style="width:${m.score}%"></i></div><b>${esc(m.score)}</b><em class="${m.ecart ? esc(m.ecart.cls) : ''}">${m.ecart ? esc(m.ecart.txt) : ''}</em>`).join('')}</div>
    <div class="mko-mu" style="margin-top:6px">Sur ${esc(S.n)} questions notées : chaque point conforme compte selon son poids (Réglages › Checklist). Hors score : N/A, texte libre, questions qui ne comptent pas.</div>`) : '';
  // L'évaluation rapide (05/11/2026) : notée à la tablette avec le franchisé, dans le rapport telle quelle.
  const Ev = r.evaluation;
  const evaluation = Ev ? carte('L’évaluation rapide', 'dans le rapport · notée avec le franchisé en fin de visite',
    `<div class="sv-sc"><b>${esc(Ev.moyenne)}</b><span>/ 5 · moyenne</span><em>${esc(Ev.prec)}</em>${Ev.ecart ? `<i class="${esc(Ev.ecart.cls)}">${esc(Ev.ecart.txt)}</i>` : ''}</div>
    <div class="sv-ev-radar">${Ev.svg}</div>
    <div class="sv-ev">${Ev.axes.map(a => `<span class="nom">${esc(a.nom)}</span><b class="${esc(a.ton)}">${esc(a.note)}</b><em class="${a.ecart ? esc(a.ecart.cls) : ''}">${a.ecart ? esc(a.ecart.txt) : ''}</em><span class="com">${esc(a.com)}</span>`).join('')}</div>`) : '';
  // Les outils de gestion (17/11/2026) : l'audit de la tablette et le rappel, dans le rapport et le courriel.
  const Og = r.outils;
  const outils = Og ? carte('Les outils de gestion', 'dans le rapport et le courriel, avec le rappel · ' + esc(Og.rappelLu),
    `<div class="sv-sc"><b class="${esc(Og.ton)}">${esc(Og.score)}</b><span>/ 100</span><em>${esc(Og.prec)}</em>${Og.ecart ? `<i class="${esc(Og.ecart.cls)}">${esc(Og.ecart.txt)}</i>` : ''}</div>
    <div class="sv-og">${Og.lignes.map(l => `<span class="nom">${esc(l.nom)}</span><b class="${esc(l.cls)}">${esc(l.verdict)}</b><span class="com">${esc(l.com)}${l.lu ? `<small>lu : ${esc(l.lu)}</small>` : ''}</span>`).join('')}</div>
    <div class="sv-og-rap"><b>(i)</b> ${esc(Og.rappel)}</div>`) : '';
  // La revue du contrôle qualité (18/12/2026, maquette docs/maquettes/checklist-franchise-ia) : la photo et le score, lus ;
  // la note « Pourquoi ? » du franchisé, corrigée par l'IA (orthographe, mise en forme), validée.
  const Aq = r.qualite;
  const qualite = Aq ? carte(esc(Aq.titre), Aq.moyenne ? 'moyenne ' + esc(Aq.moyenne) : '',
    Aq.lignes.map(l => `<div class="sv-rq">${l.src ? `<img src="${esc(l.src)}" alt="" loading="lazy">` : '<span class="sv-rq-sans">sans photo</span>'}
      <div class="sv-rq-d"><div class="sv-rq-h"><b class="${esc(l.cls)}">${esc(l.score)}</b><span class="mko-mu">${esc(l.produit || '')}</span></div>
      ${l.edition ? `<label class="sv-rq-l">Pourquoi ? La réponse du franchisé${l.ia ? '<span class="va">&nbsp;· corrigée par l’IA</span>' : ''}</label>
        <textarea class="mko-inp sv-ta" rows="2" ${x.I(l.setVal)}>${esc(l.val)}</textarea>
        <div class="sv-rq-a"><button ${x.A(l.corriger)} class="cx-btn"${l.corriger && !l.busy ? '' : ' disabled'}>Corriger via IA</button><button ${x.A(l.valider)} class="cx-btn prim"${l.busy ? ' disabled' : ''}>Valider</button></div>`
      : l.note ? `<div class="sv-rq-n">${esc(l.note)}<span class="va">&nbsp;· validée</span>${l.modifier ? ` <button ${x.A(l.modifier)} class="sva-l3-lien">Modifier</button>` : ''}</div>`
      : '<div class="mko-mu">Pas de note.</div>'}</div></div>`).join('')) : '';
  // L'équipe en poste (05/11/2026) : notée à la tablette, interne — elle ne part pas au franchisé.
  const Pe = r.personnel;
  const personnel = Pe ? carte('L’équipe en poste', 'interne · ne part pas au franchisé',
    `<div class="sv-sc"><b>${esc(Pe.moyenne)}</b><span>/ 5 · moyenne</span><em>${esc(Pe.nVus + ' personne' + (Pe.nVus > 1 ? 's' : '') + ' notée' + (Pe.nVus > 1 ? 's' : '') + (Pe.nPasVus ? ' · ' + Pe.nPasVus + ' pas vue' + (Pe.nPasVus > 1 ? 's' : '') : ''))}</em></div>
    <div class="sv-eq">${Pe.personnes.map(p => `<div class="r${p.pasVu ? ' pv' : ''}"><span class="nom">${esc(p.nom)}<small>${esc(p.heures)}</small></span>${p.pasVu ? '<em class="mko-mu">pas vue</em>' : `<b class="${esc(p.ton)}">${esc(p.note)}</b>`}
      <span class="ck">${p.checks.map(c => `<i class="${esc(c.cls)}">${esc(c.txt)}</i>`).join('')}</span>${p.com ? `<span class="com">${esc(p.com)}</span>` : ''}</div>`).join('')}</div>`) : '';
  // La checklist entière (18/12/2026) : chaque point, sa réponse, son commentaire ; « Corriger via IA » propose, « Valider » garde.
  const K = r.ck;
  const ck = carte('La checklist', esc(r.checklist), K && K.modules.length ? `${K.modules.map(m => `<div class="sv-ck-m">${esc(m.nom)}</div>${m.points.map(p => `<div class="sv-ck">
      <span class="sv-ck-l">${esc(p.libelle)}</span><b class="${esc(p.cls)}">${esc(p.rep)}</b>
      ${p.prop != null ? `<div class="sv-ck-c"><label class="sv-rq-l">Commentaire<span class="va">&nbsp;· corrigé par l’IA</span></label><textarea class="mko-inp sv-ta" rows="2" ${x.I(p.setProp)}>${esc(p.prop)}</textarea></div>`
        : p.com ? `<div class="sv-ck-c mko-mu">${esc(p.com)}${p.corrige ? '<span class="va">&nbsp;· relu</span>' : ''}</div>` : ''}</div>`).join('')}`).join('')}
    <div class="sv-rq-a">${K.nProp ? `<button ${x.A(K.annuler)} class="cx-btn">Annuler</button><button ${x.A(K.valider)} class="cx-btn prim"${K.occupe ? ' disabled' : ''}>Valider</button>`
      : K.ia ? `<button ${x.A(K.ia)} class="cx-btn"${K.busy ? ' disabled' : ''}>${K.busy ? 'Correction…' : 'Corriger via IA'}</button>` : ''}</div>`
    : r.ecarts.length ? `<ul class="sv-ul">${r.ecarts.map(e => `<li>${esc(e)}</li>`).join('')}</ul>` : '<div class="mko-mu">Aucun point relevé.</div>');
  const envoi = carte('L’envoi', esc(r.statut),
    `<div class="sv-kv"><span>À</span><b class="${r.a ? '' : 'ko'}">${esc(r.a || 'aucune adresse — réglez-la dans Qui fait quoi')}</b><span>Langue</span><b>${esc(r.langue)}</b><span>En copie</span><b>${esc(r.copies)}</b>${r.sms ? `<span>SMS</span><b class="${r.sms.ko ? 'ko' : ''}">${esc(r.sms.a)}</b>` : ''}<span>Envoie</span><b>${esc(r.envoie || '—')}</b></div>
    ${r.delai ? `<div class="${r.delaiKo ? 'ko' : 'att'}" style="font-weight:400;font-size:12.5px;margin-top:8px">${esc(r.delai)}</div>` : ''}${L && L.envoiNote ? `<div class="sva-l3-att" style="margin-top:4px">${esc(L.envoiNote)}</div>` : ''}
    ${!r.smtp ? '<div class="gc-pill att" style="margin-top:8px">SMTP non configuré : le rapport ira sur la page du franchisé, sans courriel</div>' : ''}
    ${r.sms && r.sms.sansFournisseur ? '<div class="gc-pill att" style="margin-top:8px">Aucun fournisseur SMS réglé (MétaDonnée › Alertes SMS) : le SMS ne partira pas</div>' : ''}
    ${r.dernier ? `<div class="mko-mu" style="margin-top:8px">${esc(r.dernier)}</div>` : ''}${r.sms && r.sms.dernier ? `<div class="mko-mu" style="margin-top:4px">${esc(r.sms.dernier)}</div>` : ''}`);
  // Une fonction : ses x.A s'enregistrent à leur place dans la page (après « Voir le rapport »), comme avant.
  const envoyer = () => L && L.bloque
    ? `<button ${x.A(r.envoyer)} class="cx-btn prim sva-lg sva-l3-off" disabled>Envoyer au franchisé →</button> <span class="sva-l3-att">${esc(L.bloque)}</span> `
    : `<button ${x.A(r.envoyer)} class="cx-btn prim sva-lg" ${r.busy ? 'disabled' : ''}>${r.busy ? 'Envoi…' : 'Envoyer au franchisé →'}</button>`;
  return `<div class="sva-rap"><div class="sv-pile">${texte}${plans}</div><div class="sv-pile">${L && L.carte ? rapAutoCarte(L, x) : ''}${envoi}${score}${evaluation}${outils}${qualite}${budget}${photos}${ck}${personnel}</div></div>
    <div class="sva-act"><button ${x.A(r.voir)} class="cx-btn">Voir le rapport</button>
      ${r.envoye ? `<button ${x.A(r.renvoyer)} class="cx-btn" ${r.busy ? 'disabled' : ''}>Renvoyer le courriel</button>`
        : `${envoyer()}<button ${x.A(r.enregistrer)} class="cx-btn" ${r.busy ? 'disabled' : ''}>Enregistrer</button>`}</div>`;
}

/* Le rapport automatique (lot 3, 10/12/2026, maquettes consultant/docs/maquettes/types-visite/lot3) : l'état de chaque champ
 * en texte coloré (« · proposé », « · validé »), sans pastille ; « Valider », les passages, la proposition à côté. */
function rapAutoChamps(r, x, ro, puces){
  const { esc } = x, C = r.l3.champs;
  const lab = (nom, i) => `<label class="sva-l3-lab">${nom}${i && i.st === 'propose' ? '<span class="pr">&nbsp;· proposé</span>' : i && i.st === 'valide' ? '<span class="va">&nbsp;· validé</span>' : ''}</label>`;
  const passages = i => i.passages ? (i.voir ? `<button ${x.A(i.voir)} class="sva-l3-lien">${esc(i.passages)}</button>` : `<span>${esc(i.passages)}</span>`) : '';
  const sous = i => {
    if (!i) { return ''; }
    if (i.tablette) { return '<div class="sva-l3-sous">de la tablette</div>'; }
    const l = [i.valider ? `<button ${x.A(i.valider)} class="sva-l3-btn"${r.busy ? ' disabled' : ''}>Valider</button>` : '', i.st === 'valide' && i.qui ? `<span>${esc(i.qui)}</span>` : '', passages(i)].filter(Boolean);
    return l.length ? `<div class="sva-l3-sous">${l.join(' ')}</div>` : '';
  };
  const aCote = i => `<div class="sva-l3-ia"><small>proposé à côté · le vôtre est gardé</small> ${esc(i.propose)} <div class="sva-l3-sous">${[i.reprendre ? `<button ${x.A(i.reprendre)} class="sva-l3-btn"${r.busy ? ' disabled' : ''}>Reprendre</button>` : '', passages(i)].filter(Boolean).join(' ')}</div></div>`;
  const texte = (k, nom, val, fn, rows) => { const i = C[k];
    if (i && i.st === 'a_cote') { return `<div class="f sv-f1">${lab(nom, null)}<div class="sva-l3-duo"><textarea class="mko-inp sv-ta" rows="${rows + 1}" ${ro} ${x.I(fn)}>${esc(val)}</textarea>${aCote(i)}</div></div>`; }
    return `<div class="f sv-f1">${lab(nom, i)}<textarea class="mko-inp sv-ta${i && i.foc ? ' sva-l3-foc' : ''}" rows="${rows}" ${ro} ${x.I(fn)}>${esc(val)}</textarea>${sous(i)}</div>`; };
  const choix = (k, nom, l, cls) => { const i = C[k];
    return `<div class="f${cls || ''}">${lab(nom, i && i.st !== 'a_cote' ? i : null)}${puces(l)}${i && i.st === 'a_cote' ? aCote(i) : sous(i)}</div>`; };
  return `${texte('phrase', 'En une phrase', r.phrase, r.setPhrase, 2)}${texte('positif', 'Ce qui va bien', r.positif, r.setPositif, 2)}
    <div class="gc-form sv-f2">${choix('sentiment', 'Ressenti', r.sentiment)}${choix('execution', 'Exécution', r.execution)}${choix('clients', 'Clients', r.clients)}</div>
    ${choix('causes', 'Le vrai problème · causes', r.causes, ' sv-f1')}
    ${texte('diagnostic', 'Vu sur place', r.diagnostic, r.setDiagnostic, 4)}${texte('reco', 'Recommandation', r.reco, r.setReco, 3)}`;
}
/** Les points quand l'IA en a proposé : la priorité et l'origine en texte coloré ; un clic sur le titre ouvre l'édition. */
function rapAutoPlans(r, x){
  const { esc } = x;
  const mini = r.nInclus + ' partent au franchisé · ' + (r.nIa ? r.nIa + ' proposé' + (r.nIa > 1 ? 's' : '') + ', à cocher' : r.nInternes + ' restent internes');
  return carte('Les points', esc(mini), r.plans.map(p => `<div class="sva-l3-pl${p.inclus ? '' : ' off'}">${p.modifiable ? bascule(x, p.inclus, p.basculer) : '<span></span>'}<span class="sva-l3-pr ${esc(String(p.priorite).toLowerCase())}">${esc(p.priorite)}</span>
      <span>${p.modifiable ? `<button ${x.A(p.ouvrir)} class="sva-l3-ti">${esc(p.titre)}</button>` : `<b>${esc(p.titre)}</b>`}<small class="${p.ia ? 'ia' : ''}">${esc(p.origine)}</small></span>
      ${p.ouvert && p.modifiable ? `<div class="sva-l3-ed"><input class="mko-inp" value="${esc(p.titre)}" ${x.I(p.setTitre)}><div class="sv-plan-d"><input class="mko-inp" value="${esc(p.detail)}" placeholder="Le détail, ce qui est attendu" ${x.I(p.setDetail)}>${sel(x, esc, p.setPrio, p.prios, 'width:70px')}<input type="date" class="mko-inp" style="width:140px" value="${esc(p.echeance)}" ${x.C(p.setEcheance)}></div></div>` : ''}</div>`).join(''));
}
/** La carte « La transcription », en tête de la colonne de droite : les passages par voix, ou où en est le son. */
function rapAutoCarte(L, x){
  const { esc } = x, K = L.carte;
  let corps;
  if (K.segments) {
    corps = `${K.sel ? `<div class="sva-l3-sel"><b>${esc(K.sel.nom)}</b> <span class="mko-mu">${esc(K.sel.n)}</span> <button ${x.A(K.tout)} class="sva-l3-lien">toute la transcription</button></div>` : ''}
      <div class="sva-l3-segs">${K.segments.map(g => `<div class="sva-l3-seg${g.vu ? ' vu' : ''}"><b class="${g.cls}">${esc(g.nom)}</b><small>${esc(g.h)}</small><div>${esc(g.texte)}</div></div>`).join('')}</div>
      ${K.efface ? `<div class="mko-mu sva-l3-eff">${esc(K.efface)}</div>` : ''}`;
  } else {
    corps = `<div class="sva-l3-etat">${K.lignes.map(l => l.b ? `<p><b>${esc(l.b)}</b></p>` : l.ko ? `<p class="sva-l3-ko">${esc(l.ko)}</p>` : `<p class="mu">${esc(l.mu)}</p>`).join('')}</div>`;
  }
  return `<div class="mko-carte sva-l3-t"><div class="mko-ct"><span class="mko-lab">La transcription</span>${K.mini ? `<span class="mko-mini">${esc(K.mini)}</span>` : ''}</div><div class="mko-corps">${corps}</div></div>`;
}

/* L'étape 6 : les photos de correction du magasin, puis ses points encore ouverts. */
function tplCorrections(corrections, points, x){
  const { esc } = x;
  const corr = corrections.length ? '<div class="sv-corrs">' + corrections.map(p => `<div class="sv-corr"><div class="h"><span class="gc-st ${p.priorite === 'P0' ? 'p0' : ''}">${esc(p.priorite)}</span><b>${esc(p.titre)}</b><span class="${p.horsDelai ? 'ko' : 'mko-mu'}">${esc(p.recu)}</span></div>
      <div class="sv-av"><figure>${p.avant ? `<img src="${esc(p.avant)}" alt="">` : '<div class="sv-noimg">pas de photo</div>'}<figcaption>${esc(p.avantLib)}</figcaption></figure><figure>${p.apres ? `<img src="${esc(p.apres)}" alt="">` : '<div class="sv-noimg">pas de photo</div>'}<figcaption>${esc(p.apresLib)}</figcaption></figure></div>
      ${p.commentaire ? `<div class="sv-com">« ${esc(p.commentaire)} »</div>` : ''}<div class="mko-mu">${esc(p.valide)}</div>
      ${p.rep ? `<div class="sv-rep"><input class="mko-inp" placeholder="Ce qui ne va pas encore" value="${esc(p.rep.retour)}" ${x.I(p.rep.setRetour)}><input type="date" class="mko-inp" style="width:150px" value="${esc(p.rep.echeance)}" ${x.C(p.rep.setEcheance)}><button ${x.A(p.rep.renvoyer)} class="cx-btn prim">Renvoyer au franchisé</button><button ${x.A(p.rep.annuler)} class="mko-pied-btn">Annuler</button></div>`
        : `<div class="sv-pied"><button ${x.A(p.reprendre)} class="cx-btn">À reprendre</button><button ${x.A(p.accepter)} class="cx-btn prim">Accepter</button></div>`}</div>`).join('') + '</div>' : '';
  const tous = `<div class="sva-sect"><h3>Les points encore ouverts</h3><span class="mini">les escaladés, puis par urgence</span></div><div style="overflow-x:auto"><table class="mko-tab sv-tab">
      <thead><tr><th>Prio</th><th>Point</th><th>Échéance</th><th>Statut</th></tr></thead>
      <tbody>${points.length ? points.map(p => `<tr><td><span class="gc-st ${p.priorite === 'P0' ? 'p0' : ''}">${esc(p.priorite)}</span></td><td>${esc(p.titre)}<small>${esc(p.sous)}</small></td>
        <td>${esc(p.echeance)}${p.retard ? `<small class="ko">${esc(p.retard)}</small>` : ''}</td><td><span class="gc-pill ${p.statutCls}">${esc(p.statut)}</span></td></tr>`).join('') : '<tr><td colspan="4" class="mu">Aucun point ouvert.</td></tr>'}</tbody></table></div>`;
  return corr + tous;
}

/* --- 2. Visite sur tablette ---------------------------------------------------------- */
export function tplSvTablette(c, x){
  const { esc } = x, s = c.sv;
  const circuit = [['Préparer', 'au bureau, sur l’ordinateur : dossier, points du bureau, type de visite'], ['Ordre du jour', 'part tout seul au franchisé si la visite est annoncée'],
    ['Visiter', 'sur la tablette, même hors ligne : photo du jour, checklist, charte de communication (une photo et Oui / Non par support), contrôles, points, météo, signature'], ['Brouillon', 'à la fin de la visite, il part au bureau avec les points proposés'],
    ['Adapter et envoyer', 'au bureau, sous le délai réglé : le franchisé reçoit son rapport et ses points'], ['Corriger', 'le franchisé envoie sa photo, le bureau valide, le consultant ferme sur place']];
  return `<div data-screen="suivi-tablette"><div class="mko-hd sv-hd"><span class="mko-mu">Tablette de</span>${sel(x, esc, s.setCons, s.consultants)}
      <span class="sv-hd-d"><button ${x.A(s.copier)} class="cx-btn">Copier le lien d’installation</button><a class="cx-btn prim" href="${esc(s.src)}" target="_blank" rel="noopener">Ouvrir en plein écran</a></span></div>
    <div class="sv-tab2"><div class="sv-tabl"><iframe src="${esc(s.src)}" title="Application Visites${s.nom ? ' de ' + esc(s.nom) : ''}"></iframe></div>
    <div class="sv-pile">${carte('Installer sur la tablette', '', `<ol class="sv-ol"><li>Ouvrez ce lien sur la tablette du consultant :<input class="mko-inp" readonly value="${esc(s.lien)}" style="font-size:11px;margin-top:4px"></li><li>Dans le navigateur : « Ajouter à l’écran d’accueil ».</li><li>L’application garde les visites de la semaine : sans réseau, les photos et les réponses attendent dans la file et partent au retour du signal.</li></ol>`)}
      ${carte('Le circuit d’une visite', '', `<ol class="sv-circ">${circuit.map(([t, d]) => `<li><b>${t}</b><span>${d}</span></li>`).join('')}</ol>`)}
      ${carte('Les validations', '', `<div style="font-size:12.5px">Les photos de correction se valident au tableau de bord, onglet « Points et corrections ». La vue admin de l’application reste là : <a class="gc-lien" href="${esc(s.admin)}" target="_blank" rel="noopener">visites/?role=admin ›</a></div>`)}</div></div></div>`;
}

/* --- 3. Client mystère -------------------------------------------------------------------- */
export function tplSvMsp(c, x){
  const { esc } = x, s = c.sv;
  const entete = `<div class="mko-hd sv-hd"><span class="sv-hd-d"><button ${x.A(s.relire)} class="mko-pied-btn">Relire</button></span></div>`;
  if (s.indispo) { return `<div data-screen="suivi-client-mystere">${entete}${panne(esc, s.indispo)}</div>`; }
  if (s.chargement) { return `<div data-screen="suivi-client-mystere">${entete}${attente(esc, 'Lecture des passages du client mystère…')}</div>`; }
  const tab = `<div class="mko-carte"><div class="mko-ct"><span class="mko-lab">Magasin par magasin</span><span class="mko-mini">les rubriques sur 20 · en rouge sous le seuil d’alerte</span></div><div style="overflow-x:auto"><table class="mko-tab sv-tab">
      <thead><tr><th>Magasin</th><th>Dernier passage</th><th class="n">Note</th>${s.rubriques.map(r => `<th class="n">${esc(r)}</th>`).join('')}<th>Précédent</th><th>Ce qui a suivi</th><th></th></tr></thead>
      <tbody>${s.lignes.map(l => `<tr><td class="nom">${esc(l.court)}<small>${esc(l.sous)}</small></td><td>${esc(l.passage)}<small>${esc(l.passageSous)}</small></td><td class="n"><b>${esc(l.note)}</b><small>${esc(l.noteSous)}</small></td>
        ${l.rub.map(r => `<td class="n ${r.cls}">${esc(r.v)}</td>`).join('')}<td class="${l.precCls}">${esc(l.prec)}<small>${esc(l.precSous)}</small></td><td>${esc(l.suite)}<small>${esc(l.suiteSous)}</small></td>
        <td class="sv-act">${l.pdf ? `<a class="gc-lien" href="${esc(l.pdf)}" target="_blank" rel="noopener">PDF</a>` : ''}${l.reencoder ? `<button ${x.A(l.reencoder)} class="mko-pied-btn">Réencoder</button>` : ''}</td></tr>`).join('')}</tbody></table></div></div>`;
  const f = s.form;
  const enc = carte('Encoder un passage', 'réencoder le même trimestre remplace le précédent',
    `<div class="gc-form sv-f3"><div class="f"><label>Magasin</label>${sel(x, esc, f.setShop, f.magasins)}</div><div class="f"><label>Date du passage</label><input type="date" class="mko-inp" value="${esc(f.passage)}" ${x.C(f.setPassage)}></div>
      <div class="f"><label>Note obtenue</label><span class="cx-ligne"><input class="mko-inp" inputmode="decimal" style="width:80px" value="${esc(f.obtenu)}" ${x.I(f.setObtenu)}> / <input class="mko-inp" inputmode="numeric" style="width:70px" value="${esc(f.maximum)}" ${x.I(f.setMaximum)}></span><small>${f.sur5 ? esc(f.sur5) + ' / 5 au scoring' : 'le maximum du rapport reçu'}</small></div></div>
    <div class="gc-form sv-f4">${f.rubriques.map(r => `<div class="f"><label>${esc(r.nom)}</label><input class="mko-inp${r.ko ? ' ko' : ''}" inputmode="decimal" placeholder="/ 20" value="${esc(r.v)}" ${x.I(r.set)}></div>`).join('')}</div>
    ${f.somme ? `<div class="mko-mu" style="margin:-4px 0 8px">rubriques : ${esc(f.somme)}</div>` : ''}
    <div class="f sv-f1"><label>Commentaire du rapport</label><textarea class="mko-inp sv-ta" rows="2" ${x.I(f.setCommentaire)}>${esc(f.commentaire)}</textarea></div>
    <div class="f sv-f1"><label>Le rapport reçu (PDF)</label><input type="file" accept="application/pdf" ${x.C(f.setFichier)}><small>${esc(f.fichierNom || 'facultatif')}</small></div>
    <div class="sv-ligne">${bascule(x, f.montrer, f.basculerMontrer, 'Montré au franchisé sur sa page')}</div>`);
  const suites = carte('Ce qui le suit', esc(f.delais),
    `<div class="gc-mod"><b>Points à travailler</b><span>ouverts chez le franchisé</span></div>
    ${f.points.map(p => `<div class="sv-pt">${sel(x, esc, p.setPrio, p.prios, 'width:70px')}<input class="mko-inp" value="${esc(p.titre)}" ${x.I(p.setTitre)} placeholder="Ce qu’il doit corriger"><button ${x.A(p.retirer)} class="mko-pied-btn">✕</button></div>`).join('')}
    <div class="cx-ligne" style="margin:6px 0 10px"><button ${x.A(f.ajouterPoint)} class="mko-pied-btn">+ Ajouter un point</button><button ${x.A(f.proposer)} class="mko-pied-btn">Proposer depuis les rubriques faibles</button></div>
    <div class="sv-ligne">${bascule(x, f.controle, f.basculerControle, 'Contrôle à la visite suivante')}<small class="mko-mu">${esc(f.prochaine ? 'visite du ' + f.prochaine : 'pas de visite planifiée : le contrôle attendra la prochaine')}</small></div>
    <div class="sv-ligne">${bascule(x, f.tache, f.basculerTache, 'Tâche au consultant responsable')}<small class="mko-mu">${esc(f.responsable || 'pas de responsable au cadre')}</small></div>
    <div class="sv-pied"><button ${x.A(f.vider)} class="cx-btn">Vider</button><button ${x.A(f.enregistrer)} class="cx-btn prim" ${f.busy ? 'disabled' : ''}>${f.busy ? 'Encodage…' : 'Encoder le passage'}</button></div>`);
  const ou = carte('Où il se lit ensuite', '', `<ul class="sv-ul"><li>Le feu du magasin et le dossier de la visite suivante.</li><li>Le scoring du trimestre (note ramenée sur 5).</li><li>Sur la tablette : le module « Client mystère » contrôle les rubriques relevées.</li><li>Sur la page du franchisé, s’il est montré.</li></ul>`);
  return `<div data-screen="suivi-client-mystere">${entete}${msgDe(esc, s.msg)}<div class="gc-kpis">${s.kpis.map(k => kpi(esc, k)).join('')}</div>${tab}<div class="cx-deux" style="margin-top:12px">${enc}<div class="sv-pile">${suites}${ou}</div></div></div>`;
}

/* --- 4. Page du franchisé ----------------------------------------------------------------- */
export function tplSvFranchise(c, x){
  const { esc } = x, s = c.sv;
  const entete = `<div class="mko-hd sv-hd">${sel(x, esc, s.setShop, s.magasins)}${s.url ? `<span class="sv-hd-d"><button ${x.A(s.copier)} class="cx-btn">Copier son lien</button><button ${x.A(s.envoyer)} class="cx-btn prim" ${s.busy ? 'disabled' : ''}>Lui envoyer le lien</button></span>` : ''}</div>`;
  if (s.indispo) { return `<div data-screen="suivi-franchise">${entete}${panne(esc, s.indispo)}</div>`; }
  if (s.chargement) { return `<div data-screen="suivi-franchise">${entete}${attente(esc, 'Lecture de la page du franchisé…')}</div>`; }
  const voit = carte('Ce qu’il voit', '<button ' + x.A(s.regler) + ' class="gc-lien">régler dans Qui fait quoi ›</button>', `<ul class="sv-voit">${s.voit.map(v => `<li class="${v.on ? 'ok' : 'off'}">${v.on ? '✓' : '—'} ${esc(v.l)}</li>`).join('')}</ul>`);
  const pas = carte('Ce qu’il ne voit pas', '', `<ul class="sv-ul"><li>Les brouillons : un rapport n’apparaît qu’une fois envoyé par le bureau.</li><li>Les points gardés en interne et les points proposés pas encore envoyés.</li><li>Les visites inopinées, les notes du bureau, le dossier de préparation.</li><li>La météo du franchisé notée par le consultant.</li><li>Le fil du franchisé : notes, photos, captures, étiquettes — il ne se lit qu’au cockpit.</li></ul>`);
  const retour = carte('Ce qui revient au bureau', '', `<ul class="sv-ul"><li>Sa photo de correction : au tableau de bord, « Points et corrections », pour validation.</li><li>Le rapport lu : la date s’affiche au tableau de bord ; sinon une relance part au bout du délai réglé.</li></ul>`);
  const lien = carte('Son lien', esc(s.langue), `<input class="mko-inp" readonly value="${esc(s.url)}" style="font-size:11px"><div class="mko-mu" style="margin-top:6px">Sans mot de passe : le lien porte une clé propre au magasin. Courriel : ${esc(s.adresse || 'aucune adresse')}${s.source ? ' (' + esc(s.source) + ')' : ''}${s.smtp ? '' : ' · SMTP non configuré'}.</div>
    <button ${x.A(s.basculer)} class="gc-lien" style="margin-top:6px">${s.ouvert ? 'Masquer le courriel' : 'Voir le courriel'}</button>${s.ouvert ? `<div class="sv-mail"><b>${esc(s.sujet)}</b><pre>${esc(s.texte)}</pre></div>` : ''}`);
  return `<div data-screen="suivi-franchise">${entete}${msgDe(esc, s.msg)}<div class="sv-tab2"><div class="sv-tel"><iframe src="${esc(s.src)}" title="Page du franchisé (aperçu)"></iframe></div><div class="sv-pile">${lien}${voit}${pas}${retour}</div></div></div>`;
}

/* --- 5. Qui fait quoi ---------------------------------------------------------------------- */
export function tplSvAdmin(c, x){
  const { esc } = x, s = c.sv;
  if (s.indispo) { return `<div data-screen="suivi-qui-fait-quoi">${panne(esc, s.indispo)}</div>`; }
  if (s.chargement) { return `<div data-screen="suivi-qui-fait-quoi">${attente(esc, 'Lecture des règles du suivi…')}</div>`; }
  const barre = `<div class="sv-barre${s.modifie ? ' on' : ''}"><span>${s.modifie ? 'Modifications non enregistrées.' : 'Les règles valent pour tout le réseau ; un magasin peut avoir les siennes.'}</span>
    ${s.annuler ? `<button ${x.A(s.annuler)} class="cx-btn">Annuler</button>` : ''}<button ${x.A(s.enregistrer)} class="cx-btn prim" ${s.busy || !s.modifie ? 'disabled' : ''}>${s.busy ? 'Enregistrement…' : 'Enregistrer'}</button></div>`;
  const mags = `<div class="mko-carte"><div class="mko-ct"><span class="mko-lab">Par magasin — qui fait quoi</span><span class="mko-mini">sous chaque magasin : son responsable et son cadre de visite</span></div><div style="overflow-x:auto"><table class="mko-tab sv-tab sv-qfq">
      <thead><tr><th>Magasin</th><th>Prépare</th><th>Adapte le rapport</th><th>Envoie</th><th>Valide les corrections</th><th>En copie</th><th>Courriel du franchisé</th><th>GSM du franchisé</th><th>Langue</th></tr></thead>
      <tbody>${s.magasins.map(m => `<tr><td class="nom">${esc(m.court)}<small>${esc(m.responsable)}</small><small>${esc(m.cadre)}</small></td>
        <td>${sel(x, esc, m.setPrepare, m.prepare)}</td><td>${sel(x, esc, m.setAdapte, m.adapte)}</td><td>${sel(x, esc, m.setEnvoie, m.envoie)}</td><td>${sel(x, esc, m.setCorrections, m.corrections)}</td>
        <td><div class="sv-cc">${m.copie.map(p => `<button ${x.A(p.basculer)} class="cx-pu${p.on ? ' on' : ''}">${esc(p.nom)}</button>`).join('')}</div></td>
        <td><input class="mko-inp" type="email" style="min-width:190px" placeholder="adresse du franchisé" value="${esc(m.email)}" ${x.C(m.setEmail)}><small class="${m.emailKo ? 'ko' : ''}">${esc(m.emailAide)}</small></td>
        <td><input class="mko-inp" type="tel" style="min-width:130px" placeholder="0470 12 34 56" value="${esc(m.tel)}" ${x.C(m.setTel)}><small class="${m.telKo ? 'ko' : ''}">${esc(m.telAide)}</small></td>
        <td>${sel(x, esc, m.setLangue, m.langues)}</td></tr>`).join('')}</tbody></table></div></div>`;
  const types = carte('Les types de visite — annoncée ou inopinée', 'annoncée : l’ordre du jour part au franchisé',
    `<div class="sv-types">${s.types.map(t => `<div class="sv-type"><b>${esc(t.nom)}</b>${duo(x, esc, { nom: 'Annoncée', on: t.annoncee, fn: t.annoncer }, { nom: 'Inopinée', on: !t.annoncee, fn: t.inopiner, off: t.inopineeOff })}</div>`).join('')}</div>
    <div class="mko-mu" style="margin-top:8px">Une visite inopinée n’envoie rien et n’apparaît pas sur la page du franchisé. Le réglage se change visite par visite au moment de la préparer.</div>`);
  const pers = `<div class="mko-carte"><div class="mko-ct"><span class="mko-lab">Les personnes et leurs droits</span><span class="mko-mini">les consultants viennent du panel</span></div><div style="overflow-x:auto"><table class="mko-tab sv-tab" style="min-width:640px">
      <thead><tr><th>Personne</th>${s.droits.map(d => `<th class="c">${esc(d)}</th>`).join('')}<th></th></tr></thead>
      <tbody>${s.personnes.map(p => `<tr><td class="nom">${esc(p.nom)}<small>${esc(p.sous)}</small></td>${p.droits.map(d => `<td class="c"><input type="checkbox" ${d.on ? 'checked' : ''} ${x.C(d.basculer)}></td>`).join('')}<td>${p.retirer ? `<button ${x.A(p.retirer)} class="mko-pied-btn">Retirer</button>` : ''}</td></tr>`).join('')}
      ${s.nouveauxAdmins.map(n => `<tr><td class="nom mu" colspan="${s.droits.length + 2}">${esc(n)}</td></tr>`).join('')}</tbody></table></div>
    <div class="mko-corps sv-nouv"><input class="mko-inp" placeholder="Nom (admin, responsable réseau…)" value="${esc(s.nouvelAdmin.nom)}" ${x.I(s.nouvelAdmin.setNom)}><input class="mko-inp" type="email" placeholder="Courriel" value="${esc(s.nouvelAdmin.email)}" ${x.I(s.nouvelAdmin.setEmail)}><input class="mko-inp" placeholder="Rôle" value="${esc(s.nouvelAdmin.role)}" ${x.I(s.nouvelAdmin.setRole)}><button ${x.A(s.nouvelAdmin.ajouter)} class="cx-btn">Ajouter</button></div></div>`;
  const D = s.delais;
  const num = (v, fn, u) => `<span class="cx-ligne"><input class="mko-inp" type="number" min="0" style="width:72px" value="${esc(v)}" ${x.C(fn)}><span class="mko-mu">${u}</span></span>`;
  const regle = (lab, aide, ctrl) => `<div class="sv-regle"><div><b>${lab}</b><small>${aide}</small></div><div>${ctrl}</div></div>`;
  const delais = carte('Les règles et les délais', '',
    regle('Dossier de visite', 'prêt avant la visite', num(D.prepJours, D.setPrepJours, 'jours avant'))
    + regle('Ordre du jour au franchisé', 'visites annoncées seulement', `${duo(x, esc, { nom: 'Tout seul', on: D.odjAuto, fn: D.setOdjAuto(true) }, { nom: 'À la main', on: !D.odjAuto, fn: D.setOdjAuto(false) })} ${D.odjAuto ? num(D.odjJours, D.setOdjJours, 'jours avant') : ''}`)
    + regle('Rapport envoyé', 'après la fin de la visite', num(D.rapportHeures, D.setRapportHeures, 'heures'))
    + regle('Délai dépassé', 'si le rapport n’est pas parti', duo(x, esc, { nom: 'Rappel au bureau', on: D.rapportTard === 'rappel', fn: D.setRapportTard('rappel') }, { nom: 'Envoyé tel quel', on: D.rapportTard === 'tel_quel', fn: D.setRapportTard('tel_quel') }))
    + regle('Délais des points', 'échéance proposée selon la priorité', `<span class="cx-ligne">P0 ${num(D.p0, D.setP0, 'j')} P1 ${num(D.p1, D.setP1, 'j')} P2 ${num(D.p2, D.setP2, 'j')}</span>`)
    + regle('Photo de correction validée', 'par la personne réglée au magasin', num(D.validationHeures, D.setValidationHeures, 'heures'))
    + regle('Escalade', 'point en retard remonté à l’admin', num(D.escaladeJours, D.setEscaladeJours, 'jours de retard'))
    + regle('Relance du rapport pas lu', 'un courriel au franchisé', num(D.relanceLuJours, D.setRelanceLuJours, 'jours après l’envoi')));
  const Sm = s.sms;
  const sms = carte('Les SMS', 'au franchisé quand son rapport part',
    regle('SMS au franchisé', 'à l’envoi du rapport : dans sa langue, avec le lien de sa page', duo(x, esc, { nom: 'Envoyé', on: Sm.actif, fn: Sm.allumer }, { nom: 'Coupé', on: !Sm.actif, fn: Sm.couper }))
    + `<div class="sv-regle" style="display:block"><div><b>Copie de chaque SMS</b><small>à ces numéros, une fois le SMS du franchisé parti</small></div>
      <div class="sv-pile" style="gap:6px;margin-top:8px">${Sm.copie.map(c => `<div class="cx-ligne"><input class="mko-inp" placeholder="Nom" style="width:120px" value="${esc(c.nom)}" ${x.C(c.setNom)}><input class="mko-inp" type="tel" placeholder="0470 12 34 56" style="flex:1;min-width:130px" value="${esc(c.tel)}" ${x.C(c.setTel)}><button ${x.A(c.retirer)} class="mko-pied-btn">Retirer</button></div>`).join('')}
      <div><button ${x.A(Sm.ajouter)} class="mko-pied-btn">+ Ajouter un numéro</button></div></div></div>`
    + (Sm.fournisseur ? '' : '<div class="gc-pill att" style="margin-top:8px">Aucun fournisseur SMS réglé : réglez SMSAPI dans MétaDonnée › Alertes SMS. Rien ne part en attendant.</div>')
    + (Sm.actif && Sm.sansGsm.length ? `<div class="mko-mu" style="margin-top:8px">Sans GSM, pas de SMS : ${esc(Sm.sansGsm.join(', '))}.</div>` : ''));
  const voit = carte('Ce que voit le franchisé', 'sur sa page', `<div class="sv-pile" style="gap:8px">${s.voit.map(v => `<div class="sv-ligne">${bascule(x, v.on, v.basculer, esc(v.l))}</div>`).join('')}</div>`);
  const M = s.modele;
  const modeles = `<div class="mko-carte" style="margin-top:12px"><div class="mko-ct"><span class="mko-lab">Les courriels aux franchisés</span><span class="mko-mini">un modèle par langue · la langue suit le magasin</span></div>
    <div class="mko-corps sv-mod"><div class="sv-modl">${s.modeles.map(m => `<button ${x.A(m.choisir)} class="${m.on ? 'on' : ''}">${esc(m.nom)}${m.modifie ? ' <i title="modifié">•</i>' : ''}</button>`).join('')}</div>
    <div class="sv-pile"><div class="cx-vues">${s.langues.map(l => `<button ${x.A(l.choisir)} class="${l.on ? 'on' : ''}">${esc(l.nom)}${l.modifie ? ' •' : ''}</button>`).join('')}</div>
      <div class="mko-mu">Part ${esc(M.quand)}. Variables : ${M.vars.map(v => `<code>${esc(v)}</code>`).join(' ')}</div>
      <div class="f sv-f1"><label>Objet</label><input class="mko-inp" value="${esc(M.sujet)}" ${x.I(M.setSujet)}></div>
      <div class="f sv-f1"><label>Texte</label><textarea class="mko-inp sv-ta" rows="12" ${x.I(M.setCorps)}>${esc(M.corps)}</textarea><small>Une ligne vide sépare les paragraphes. {sujets} et {points} seuls sur leur ligne deviennent une liste.</small></div>
      <div class="sv-pied" style="justify-content:flex-start"><button ${x.A(M.voir)} class="cx-btn">Aperçu</button>${M.remettre ? `<button ${x.A(M.remettre)} class="cx-btn">Remettre le texte livré</button>` : ''}<button ${x.A(M.enregistrer)} class="cx-btn prim" ${M.change ? '' : 'disabled'}>Enregistrer le modèle</button>
        <span class="cx-ligne" style="margin-left:auto"><input class="mko-inp" type="email" placeholder="adresse d’essai" style="width:200px" value="${esc(M.essaiA)}" ${x.I(M.setEssaiA)}><button ${x.A(M.essai)} class="cx-btn" ${M.smtp ? '' : 'disabled title="SMTP non configuré"'}>Envoyer un essai</button></span></div>
      ${M.apercu ? `<div class="sv-mail"><b>${esc(M.apercu.sujet)}</b><iframe class="sv-ifr court" srcdoc="${esc(M.apercu.html)}" title="Aperçu du courriel"></iframe></div>` : ''}</div></div></div>`;
  // La remise à zéro des visites (19/11/2026) : compter, taper EFFACER, effacer. Personne n'est prévenu.
  const Z = s.remise;
  const zc = Z && Z.compte;
  const remise = Z ? `<div class="mko-carte sv-remise" style="margin-top:12px"><div class="mko-ct"><span class="mko-lab">Remettre les visites à zéro</span><span class="mko-mini">toutes les visites · personne n’est prévenu · irréversible</span></div><div class="mko-corps">
    <p class="sv-remise-t">Efface <b>toutes</b> les visites du réseau, quel que soit leur état, avec ce qu’elles ont produit : réponses, photos, points de plan d’action et leur historique, tâches du consultant, missions du helpdesk, rapports envoyés. Ni l’agenda du consultant ni le franchisé ne sont prévenus. Restent : les points nés hors visite, le client mystère, le fil du franchisé, les réglages et le journal.</p>
    ${Z.fait ? `<div class="gc-msg">${esc(Z.fait)}</div>` : ''}
    ${!zc ? `<button ${x.A(Z.compter)} class="cx-btn" ${Z.chargement ? 'disabled' : ''}>${Z.chargement ? 'Comptage…' : 'Compter ce qui serait effacé'}</button>`
      : !zc.visites ? `<div class="mko-mu">Aucune visite à effacer.</div><button ${x.A(Z.compter)} class="cx-btn" style="margin-top:8px">Recompter</button>`
      : `<div class="sv-remise-c"><b>${esc(zc.titre)}</b><small>${esc(zc.statuts)}</small><small>avec ${esc(zc.avec)}</small>${zc.rapports ? `<small class="ko">${esc(zc.rapports)}</small>` : ''}</div>
        <div class="sv-remise-a"><label>Tapez <b>EFFACER</b> pour confirmer</label><input class="mko-inp" value="${esc(Z.saisie)}" ${x.I(Z.setSaisie)} placeholder="EFFACER" autocomplete="off" spellcheck="false">
          <button ${x.A(Z.effacer)} class="cx-btn sv-remise-b" ${Z.busy || Z.saisie.trim() !== 'EFFACER' ? 'disabled' : ''}>${Z.busy ? 'Effacement…' : 'Effacer les ' + esc(zc.titre.split(' de ')[0])}</button>
          <button ${x.A(Z.compter)} class="cx-btn" ${Z.busy || Z.chargement ? 'disabled' : ''}>Recompter</button></div>`}
  </div></div>` : '';
  return `<div data-screen="suivi-qui-fait-quoi">${msgDe(esc, s.msg)}<div class="gc-kpis">${s.kpis.map(k => kpi(esc, k)).join('')}</div>${barre}${mags}<div class="cx-deux" style="margin-top:12px"><div class="sv-pile">${types}${pers}</div><div class="sv-pile">${delais}${sms}${voit}</div></div>${modeles}${remise}</div>`;
}

/* --- 6. Sources et API ---------------------------------------------------------------------- */
const ssNf = n => Number(n).toLocaleString('fr-BE');
const ssPl = (n, u) => ssNf(n) + ' ' + u + (n > 1 ? 's' : '');
const ssVerbe = (esc, m) => `<span class="ss-v ${esc(String(m).toLowerCase())}">${esc(m)}</span>`;
const ssChips = (esc, l, cls) => l.length ? l.map(t => `<span class="ss-t ${cls || ''}">${esc(t.nom)}${t.mode ? ` <i>${esc(t.mode)}</i>` : ''}</span>`).join('') : '<span class="mko-mu">—</span>';
export function tplSvSources(c, x){
  const { esc } = x, s = c.sv;
  if (s.indispo) { return `<div data-screen="suivi-sources">${panne(esc, s.indispo)}</div>`; }
  if (s.chargement) { return `<div data-screen="suivi-sources">${attente(esc, 'Lecture du code et de la base : routes, appels au panel, tables…')}</div>`; }
  const tete = `<div class="ss-barre"><span class="mko-mu">Lu dans le code et dans la base ${esc(s.base || '')} le ${esc(s.genereLib)} — rien n’est gardé, chaque ouverture relit tout.</span>
    <div class="ss-act"><button ${x.A(s.relire)} class="mko-pied-btn">${s.enCours ? 'Lecture…' : 'Relire'}</button><button ${x.A(s.copierTout)} class="cx-btn">Copier la spec (Markdown)</button><button ${x.A(s.telecharger)} class="cx-btn prim">Télécharger .md</button></div></div>`;
  const onglets = `<div class="ss-og">${s.onglets.map(o => `<button ${x.A(o.ouvrir)} class="${o.on ? 'on' : ''}">${esc(o.nom)}${o.n !== '' ? ` <b>${esc(o.n)}</b>` : ''}</button>`).join('')}</div>`;
  const filtre = s.og === 'ensemble' ? '' : `<div class="ss-filtre"><input class="mko-inp" placeholder="Filtrer : une route, une table, un chemin…" value="${esc(s.q)}" ${x.I(s.setQ)}></div>`;
  let corps = '';
  if (s.og === 'ensemble') {
    const E = s.ensemble;
    const panelC = carte(`Panel ${esc(s.hote)}/api/v1`, s.panelConfigure ? 'compte consultant configuré' : 'compte non configuré ici',
      `<div class="ss-liste">${E.panel.map(p => `<div>${ssVerbe(esc, p.m)}<code>${esc(p.chemin)}</code><small>${esc(ssPl(p.n, 'route'))}</small></div>`).join('')}</div>
      ${E.panelReste ? `<button ${x.A(E.allerPanel)} class="gc-lien">+ ${esc(E.panelReste)} autres chemins ›</button>` : ''}${E.erp.length ? `<div class="mko-mu" style="margin-top:8px">ERP admin : ${E.erp.map(p => esc(p.m + ' ' + p.chemin)).join(', ')}</div>` : ''}`);
    const conC = carte('Tables locales <code>con_</code>', 'lues et écrites par le cockpit, sans API',
      `${E.familles.map(f => `<div class="ss-fam"><b>${esc(f.nom)}</b><div>${f.tables.map(t => `<span class="ss-t con">${esc(t.nom)} <i>${t.existe === false ? 'pas créée' : esc(ssNf(t.lignes || 0))}</i></span>`).join('')}</div></div>`).join('')}
      <div class="mko-mu" style="margin-top:8px">${esc(s.migration)} ${E.autres ? esc(ssPl(E.autres, 'autre table') + ' du cockpit (réglages, journal, rapports, autres modules) sont lues ou écrites au passage.') : ''}</div>
      <button ${x.A(E.allerTables)} class="gc-lien" style="margin-top:6px">Structure des tables ›</button>`);
    const tfbC = carte('Base TFBuddy, lue sans API', 'à remplacer par une lecture du panel',
      `<div class="ss-liste">${E.directes.map(t => `<div><span class="ss-t tfb">${esc(t.nom)}</span><span class="ss-q">${esc(t.quoi)}</span>${t.vers ? `<small class="${t.existe ? 'ok' : 'att'}">${esc(t.existe ? 'existe : ' : 'à ouvrir : ')}${esc(t.vers)}</small>` : ''}</div>`).join('')}</div>
      ${E.directesReste ? `<div class="mko-mu">+ ${esc(ssPl(E.directesReste, 'autre table'))}</div>` : ''}`);
    const cible = carte('Pour que tout passe par l’API', '', `<ol class="sv-ol"><li>Le panel ouvre les <b>ressources des tables <code>con_</code></b>, en lecture et en écriture (liste, lecture, création, modification, suppression) : onglet « API manquantes », spécification prête à envoyer.</li>
      <li>Les <b>tables TFBuddy lues en direct</b> passent par une lecture du panel : la route existe déjà pour certaines, il faut l’ouvrir pour les autres.</li>
      <li>Le cockpit bascule route par route : chaque table dit les routes qui changeraient.</li></ol>
      <button ${x.A(E.allerManquantes)} class="cx-btn prim" style="margin-top:8px">Voir les API manquantes</button>`);
    corps = `<div class="ss-g2">${panelC}${conC}${tfbC}${cible}</div><div class="mko-mu" style="margin-top:10px">${esc(s.limites)}</div>`;
  } else if (s.og === 'ecrans') {
    corps = s.ecrans.map(e => `<div class="mko-carte ss-bloc"><div class="mko-ct"><span class="mko-lab">${esc(e.nom)}</span><span class="mko-mini">${esc(ssPl(e.routes.length, 'route'))}</span></div>
      <div style="overflow-x:auto"><table class="mko-tab ss-tab"><thead><tr><th>Route du cockpit</th><th>Ce qu’elle fait</th><th class="c">Source</th><th class="n">Panel</th><th class="n">con_</th><th class="n">TFBuddy direct</th><th class="n">Cockpit</th><th>Autres</th></tr></thead>
      <tbody>${e.routes.map(r => `<tr class="ss-ligne${r.ouvert ? ' on' : ''}" ${x.A(r.basculer)}><td class="nom">${ssVerbe(esc, r.m)}<code>${esc(r.chemin)}</code>${r.existe ? '' : ' <span class="ko">absente</span>'}</td><td>${esc(r.quoi)}</td>
        <td class="c"><span class="ss-src ${esc(r.source)}">${esc({ panel: 'panel', locale: 'locale', mixte: 'panel + locale' }[r.source])}</span></td><td class="n">${r.nPanel || '·'}</td><td class="n">${r.nCon || '·'}</td><td class="n${r.nTfb ? ' att' : ''}">${r.nTfb || '·'}</td><td class="n">${r.nCk || '·'}</td><td>${esc(r.externes.join(', '))}</td></tr>
        ${r.detail ? `<tr class="ss-det"><td colspan="8"><div class="ss-det-g"><div><b>Panel</b>${r.detail.panel.length ? r.detail.panel.map(p => `<div>${ssVerbe(esc, p.m)}<code>${esc(p.chemin)}</code>${p.erp ? ' <small>ERP</small>' : ''}</div>`).join('') : '<div class="mko-mu">aucun appel</div>'}</div>
          <div><b>Tables con_</b><div>${ssChips(esc, r.detail.con, 'con')}</div><b>Base TFBuddy, sans API</b><div>${ssChips(esc, r.detail.tfbuddy, 'tfb')}</div><b>Autres tables du cockpit</b><div>${ssChips(esc, r.detail.cockpit)}</div>
          ${r.detail.installe.length ? `<small class="mko-mu">Créées au besoin (installation) : ${esc(r.detail.installe.join(', '))}</small>` : ''}<small class="mko-mu">${esc(r.fonction)} · ${esc(r.fichier || '')}</small></div></div></td></tr>` : ''}`).join('')}</tbody></table></div></div>`).join('') || attente(esc, 'Aucune route ne correspond au filtre.');
  } else if (s.og === 'panel') {
    corps = `<div class="mko-carte"><div class="mko-ct"><span class="mko-lab">Ce que le module appelle au panel ${esc(s.hote)}/api/v1</span><span class="mko-mini">${s.panelConfigure ? 'compte consultant configuré' : 'compte non configuré sur ce serveur'}</span></div>
      <div style="overflow-x:auto"><table class="mko-tab ss-tab"><thead><tr><th>Chemin</th><th>Usage</th><th class="n">Routes</th></tr></thead><tbody>
      ${s.chemins.map(p => `<tr class="ss-ligne${p.ouvert ? ' on' : ''}" ${x.A(p.basculer)}><td class="nom">${ssVerbe(esc, p.m)}<code>${esc(p.chemin)}</code>${p.erp ? ' <small>ERP admin</small>' : ''}</td><td>${p.ecriture ? '<span class="att">écriture</span>' : 'lecture'}</td><td class="n">${esc(p.n)}</td></tr>
        ${p.ouvert ? `<tr class="ss-det"><td colspan="3">${p.routes.map(r => `<code class="ss-r">${esc(r)}</code>`).join(' ')}</td></tr>` : ''}`).join('')}</tbody></table></div></div>`;
  } else if (s.og === 'tables') {
    corps = `<div class="mko-carte"><div class="mko-ct"><span class="mko-lab">Les tables du module, sous <code>con_</code></span><span class="mko-mini">${esc(s.migration)}</span></div>
      <div style="overflow-x:auto"><table class="mko-tab ss-tab"><thead><tr><th>Table</th><th>Famille</th><th>Ce qu’elle porte</th><th class="n">Lignes</th><th>Ancien nom</th><th class="n">Routes</th></tr></thead><tbody>
      ${s.tables.map(t => `<tr class="ss-ligne${t.ouvert ? ' on' : ''}" ${x.A(t.basculer)}><td class="nom"><code>${esc(t.nom)}</code></td><td>${esc(t.famille)}</td><td>${esc(t.quoi)}</td><td class="n">${t.lignes == null ? '—' : esc(ssNf(t.lignes))}</td>
        <td><code class="mu">${esc(t.ancien)}</code> <small class="${esc(t.etatCls)}">${esc(t.etat)}</small></td><td class="n">${esc(t.n)}</td></tr>
        ${t.ouvert ? `<tr class="ss-det"><td colspan="6"><div class="ss-det-g"><div><b>Colonnes</b>${t.champs.length ? `<table class="ss-cols"><tr><th>Champ</th><th>Type</th><th>Obligatoire</th><th>Défaut</th></tr>${t.champs.map(ch => `<tr><td><code>${esc(ch.nom)}</code>${ch.cle === 'PRI' ? ' <small>clé</small>' : ''}${ch.auto ? ' <small>auto</small>' : ''}</td><td>${esc(ch.sql)}</td><td>${ch.requis ? 'oui' : ''}</td><td>${ch.defaut == null ? '' : (ch.defaut === '' ? '<span class="mko-mu">chaîne vide</span>' : `<code>${esc(ch.defaut)}</code>`)}</td></tr>`).join('')}</table>` : '<div class="mko-mu">table pas encore créée sur ce serveur</div>'}</div>
          <div><b>Routes</b><div>${t.routes.map(r => `<code class="ss-r">${esc(r)}</code>`).join(' ') || '—'}</div>${t.ddl ? `<b>CREATE TABLE</b><pre class="ss-pre">${esc(t.ddl)}</pre>` : ''}</div></div></td></tr>` : ''}`).join('')}</tbody></table></div></div>
      <div class="mko-carte" style="margin-top:12px"><div class="mko-ct"><span class="mko-lab">Autres tables du cockpit touchées au passage</span><span class="mko-mini">réglages, journal, rapports, autres modules — locales aussi</span></div>
      <div class="mko-corps"><div class="ss-chips">${s.autres.map(t => `<span class="ss-t">${esc(t.nom)} <i>${t.ecrite ? 'écrite' : 'lue'} · ${esc(ssPl(t.n, 'route'))}</i></span>`).join('')}</div></div></div>`;
  } else {
    const verbe = e => `<div class="ss-ep">${ssVerbe(esc, e.m)}<code>${esc(e.chemin)}</code><span>${esc(e.dit)}</span></div>`;
    corps = `<div class="ss-intro mko-carte"><div class="mko-corps"><b>Pour que tout passe par le panel, en lecture et en écriture :</b> chaque table <code>con_</code> devient une ressource du panel (cinq verbes, le corps JSON tiré de ses colonnes), et chaque table TFBuddy lue en direct, une lecture. « Copier la spec » donne le Markdown d’une ressource ; « Télécharger .md », tout.</div></div>
      ${s.manquantes.map(m => `<div class="mko-carte ss-bloc"><div class="mko-ct"><span class="mko-lab"><code>${esc(m.ressource)}</code></span><span class="mko-mini">table <code>${esc(m.table)}</code> · ${esc(m.famille)} · ${esc(ssPl(m.n, 'route'))} du cockpit</span>
          <span class="ss-ct-d"><button ${x.A(m.copier)} class="mko-pied-btn">Copier la spec</button><button ${x.A(m.basculer)} class="mko-pied-btn">${m.ouvert ? 'Replier' : 'Structure'}</button></span></div>
        <div class="mko-corps"><div class="mko-mu" style="margin-bottom:6px">${esc(m.quoi)}.</div>${m.endpoints.length ? m.endpoints.map(verbe).join('') : '<div class="mko-mu">La table n’existe pas encore sur ce serveur : sa structure se lira quand elle aura servi.</div>'}
        ${m.ouvert ? `<div class="ss-det-g" style="margin-top:10px">${m.corps ? `<div><b>Corps JSON (création)</b><pre class="ss-pre">${esc(m.corps)}</pre></div>` : ''}<div><b>Champs</b><table class="ss-cols"><tr><th>Champ</th><th>Type</th><th>Obligatoire</th></tr>${m.champs.map(ch => `<tr><td><code>${esc(ch.nom)}</code>${ch.auto ? ' <small>auto</small>' : ''}</td><td>${esc(ch.type)} <small class="mko-mu">${esc(ch.sql)}</small></td><td>${ch.requis ? 'oui' : ''}</td></tr>`).join('')}</table>${m.ddl ? `<b>Structure actuelle</b><pre class="ss-pre">${esc(m.ddl)}</pre>` : ''}</div></div>` : ''}</div></div>`).join('')}
      <div class="mko-carte ss-bloc"><div class="mko-ct"><span class="mko-lab">Lectures à ouvrir — la base TFBuddy lue sans API</span><span class="mko-mini">${esc(ssPl(s.directes.length, 'table'))}</span></div>
        <div style="overflow-x:auto"><table class="mko-tab ss-tab"><thead><tr><th>Table</th><th>Ce qu’elle porte</th><th>Au panel aujourd’hui</th><th>À ouvrir</th><th class="n">Routes</th></tr></thead><tbody>
        ${s.directes.map(t => `<tr class="ss-ligne${t.ouvert ? ' on' : ''}" ${x.A(t.basculer)}><td class="nom"><code>${esc(t.nom)}</code></td><td>${esc(t.quoi)}</td><td>${t.existe ? `<code class="ok">${esc(t.existe)}</code>` : '<span class="mko-mu">—</span>'}</td><td>${t.propose ? `<code class="att">${esc(t.propose)}</code>` : '<span class="mko-mu">basculer sur la route existante</span>'}</td><td class="n">${esc(t.n)}</td></tr>
          ${t.ouvert ? `<tr class="ss-det"><td colspan="5"><div class="ss-det-g"><div><b>Routes du cockpit</b><div>${t.routes.map(r => `<code class="ss-r">${esc(r)}</code>`).join(' ')}</div></div><div><b>Colonnes${t.lignes != null ? ' · ' + esc(ssNf(t.lignes)) + ' lignes (estimées)' : ''}</b><div class="ss-chips">${t.colonnes.length ? t.colonnes.map(ch => `<span class="ss-t">${esc(ch.nom)} <i>${esc(ch.sql)}</i></span>`).join('') : '<span class="mko-mu">pas dans la base de ce serveur</span>'}</div></div></div></td></tr>` : ''}`).join('')}</tbody></table></div></div>`;
  }
  return `<div data-screen="suivi-sources">${tete}${msgDe(esc, s.msg)}<div class="gc-kpis">${s.kpis.map(k => kpi(esc, k)).join('')}</div>${onglets}${filtre}${corps}</div>`;
}
