/* Dashboard magasin › Se former et aide › Assistance (03/12/2026, module 11 du transfert de TF Buddy ; Sam : « fais tout »).
 * L'assistance du panel TF Buddy, en quatre onglets :
 *   - MES DEMANDES : les demandes du magasin aux consultants (sujet, statut, consultant, réponse du siège, réunion associée,
 *     pièces jointes), filtrées et cherchées ; « Nouvelle demande » (sujet, titre, description, contexte, réunion, fichiers) ;
 *   - DEMANDES AU RÉSEAU : l'Espace Demandes (réseaux sociaux, nouveau produit, développement de l'application), le fil des
 *     commentaires, l'historique des statuts, les pièces ; « Nouvelle demande » par type ;
 *   - CONSULTANTS : l'équipe, ses domaines et ses missions ; « Soumettre une demande » ouvre le formulaire sur le domaine ;
 *   - RÉUNIONS : à venir (lien, lieu, ordre du jour du magasin, « Ajouter à Google Agenda ») et passées.
 * Tout se lit et s'écrit dans TF Buddy (panel/src/assistance_tfb.php, GET|POST /dashboard/assistance/…). Les classes de
 * mise en page sont celles de la Caisse (caisse.css, .cai-*), plus assistance.css (.ast-*). Sobre : pas de badge, la
 * couleur du texte dit l'état.
 *
 * Une seule voie vers le bureau (03/12/2026, audit des doublons) : une demande aux consultants part par le helpdesk du
 * cockpit — « urgent », « un passage du consultant », jusqu'à quatre photos (réduites à 1 600 px, vues par le consultant),
 * le suivi du consultant (urgente, réponse prévue, visite) dans la liste. Sans compte TF Buddy du magasin, Mes demandes
 * se lit et s'écrit avec le compte du cockpit ; les pièces jointes (PDF, vidéo) demandent le compte du magasin. La
 * « Demande au bureau » de l'Assistant IA ouvre cet onglet.
 *
 * `window.DashAssistance.racine(shop, {apiBase, onglet, onOnglet, intention, onEnvoi})` rend l'élément du module, gardé
 * d'un rendu à l'autre ; `relire()` relit l'onglet ouvert ; `onEnvoi()` après chaque demande envoyée.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const maj = window.DashTfb.maj;
  // La base de connaissance (04/12/2026, audit de reprise F, gênant 5) : le cinquième onglet, lu dans TF Buddy.
  const ONGLETS = [['demandes', 'Mes demandes'], ['reseau', 'Demandes au réseau'], ['consultants', 'Consultants'], ['reunions', 'Réunions'], ['savoir', 'Base de connaissance']];
  // « En cours » dit à l'encre, sans le bleu ajouté hors des jetons (05/12/2026, audit complet, part 9, D4).
  const C_STATUT = { NEW: 'cai-att', IN_PROGRESS: '', RESOLVED: 'cai-ok', CLOSED: 'cai-faible', CANCELLED: 'cai-faible' };
  const R_STATUT = { NEW: 'cai-att', IN_PROGRESS: '', IN_REVIEW: '', APPROVED: 'cai-ok', PUBLISHED: 'cai-ok', REJECTED: 'cai-ko' };
  const FICHIERS = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf', 'video/mp4'];
  // Word, Excel, texte et ZIP (04/12/2026, audit de reprise F, gênant 8 : ce que le panel accepte) : reconnus à leur
  // extension (le navigateur ne donne pas toujours leur type) ; le serveur lit le vrai type dans les octets (astTypeDe).
  const BUREAU = ['.doc', '.docx', '.xls', '.xlsx', '.txt', '.zip'];
  const ACCEPTE = FICHIERS.concat(BUREAU).join(',');
  const FORMATS = 'JPEG, PNG, GIF, WebP, PDF, MP4, Word, Excel, texte ou ZIP';
  // Une demande au réseau : la liste du panel, images, PDF et MP4 (audit fonctionnel du 04/12/2026, 7, Différent 6).
  const FORMATS_RESEAU = 'JPEG, PNG, GIF, WebP, PDF ou MP4';
  const admis = (f, reseau) => FICHIERS.includes(f.type) || (!reseau && BUREAU.includes((String(f.name).match(/\.[^.]+$/) || [''])[0].toLowerCase()));
  const FICHIER_MAX = 6 * 1024 * 1024;
  const PHOTOS = ['image/jpeg', 'image/png', 'image/webp'];   // réduites, puis envoyées par le helpdesk (4 au plus)
  const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'demandes', onOnglet: null, onEnvoi: null, D: {}, err: {}, lit: {}, msg: null,
    vue: { demandes: 'liste', reseau: 'liste' }, fiche: { demandes: null, reseau: null }, fid: { demandes: 0, reseau: 0 },
    f: { statut: 'tous', domaine: '', q: '', rstatut: 'tous', type: '', rq: '', cdom: '', cq: '', kcat: '', kq: '', mtype: '' }, F: null, R: null, fichiers: [], occ: false, com: '' };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { shopNombre: true, expire: 'post' });
  const { get, post } = C;

  const CH = { demandes: '/dashboard/assistance/demandes', reseau: '/dashboard/assistance/reseau', consultants: '/dashboard/assistance/consultants',
    reunions: '/dashboard/assistance/reunions', formulaire: '/dashboard/assistance/formulaire', savoir: '/dashboard/assistance/savoir' };
  function lire(cle, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    return get(CH[cle]).then(d => { st.D[cle] = d; return d; })
      .catch(e => { st.err[cle] = e.message; st.D[cle] = e.corps && e.corps.refus ? e.corps : undefined; if (!st.D[cle]) { delete st.D[cle]; } })
      .finally(() => { delete st.lit[cle]; rendre(); });
  }
  function charger(force) {
    lire(st.onglet, force);
    if (st.onglet === 'demandes' && st.vue.demandes === 'nouvelle') { lire('formulaire', force); }
    if (st.vue[st.onglet] === 'fiche' && (force || !st.fiche[st.onglet])) { ouvrir(st.onglet, st.fid[st.onglet]); }
  }
  function ouvrir(quoi, id) {
    st.vue[quoi] = 'fiche'; st.fid[quoi] = id; st.fiche[quoi] = null; st.com = '';
    // Lue avec le compte du cockpit : la fiche vient de la liste (la relire, et ses pièces, demande le compte du magasin).
    const D = st.D.demandes;
    if (quoi === 'demandes' && D && D.compte === 'cockpit') {
      const d = (D.demandes || []).find(x => x.id === id);
      st.fiche.demandes = d ? Object.assign({ cockpit: true }, d) : { erreur: 'Cette demande n’est plus dans la liste.' };
      rendre(); return;
    }
    rendre();
    get(quoi === 'reseau' ? '/dashboard/assistance/reseau/fiche' : '/dashboard/assistance/demande', { id })
      .then(d => { st.fiche[quoi] = d.demande; })
      .catch(e => { st.fiche[quoi] = { erreur: e.message, refus: e.corps && e.corps.refus }; })
      .finally(rendre);
  }

  /* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */
  function date(d) { if (!d) { return '—'; } const [a, m, j] = d.slice(0, 10).split('-'); return `${+j} ${MOIS[+m - 1]} ${a}`; }
  function quand(d) { if (!d) { return '—'; } return date(d) + (d.length > 10 ? ' · ' + d.slice(11, 16).replace(':', ' h ') : ''); }
  function jourLong(d) { const x = new Date(d + 'T12:00:00'); return maj(JOURS[x.getDay()]) + ' ' + date(d); }
  function taille(n) { return n == null ? '' : n < 1024 * 1024 ? Math.max(1, Math.round(n / 1024)) + ' Ko' : (n / 1048576).toFixed(1).replace('.', ',') + ' Mo'; }
  function dans(d) {
    const j = Math.round((new Date(d + 'T12:00:00') - new Date(new Date().toISOString().slice(0, 10) + 'T12:00:00')) / 86400000);
    return j === 0 ? 'aujourd’hui' : j === 1 ? 'demain' : j > 1 ? 'dans ' + j + ' jours' : '';
  }
  const attente = t => C.attente(t);
  const texte = t => `<p class="ast-txt">${esc(t)}</p>`;
  function message() { const m = st.msg; return m ? `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}" role="status">${esc(maj(m.err || m.texte))}</div>` : ''; }
  function refus(D, err, quoi) {
    const t = D && D.refus ? (D.texte || `TF Buddy n’ouvre ${quoi} qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS).`) : (D && (D.texte || D.error)) || err || ('TF Buddy ne donne pas ' + quoi + '.');
    return C.refus(maj(t), D && D.refus);
  }
  function pret(cle, quoi) {
    const D = st.D[cle];
    if (!D && !st.err[cle]) { return [null, attente('Lecture ' + quoi + ' dans TF Buddy…')]; }
    if (!D || !D.ok) { return [null, refus(D, st.err[cle], quoi)]; }
    return [D, null];
  }
  function tete(outils) {
    return `<div class="cai-tete"><nav class="page-tabs cai-tabs" aria-label="Assistance">${ONGLETS.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === st.onglet ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}</button>`).join('')}</nav><div class="cai-outils">${outils || ''}</div></div>`;
  }
  const seg = (lab, act, on, L) => `<div class="seg cai-seg" role="group" aria-label="${esc(lab)}">${L.map(([k, l, n]) => `<button type="button" class="${on === k ? 'is-on' : ''}" data-act="${act}" data-v="${esc(k)}">${esc(l)}${n != null ? ` <span class="cai-faible">${n}</span>` : ''}</button>`).join('')}</div>`;
  const champ = (lab, corps, aide, cls) => `<label class="cai-f ast-f${cls ? ' ' + cls : ''}"><span class="cai-lab">${lab}</span>${corps}${aide ? `<span class="cai-aide">${aide}</span>` : ''}</label>`;
  const saisie = (f, v, attrs) => `<input class="field cai-date ast-in" data-f="${f}" value="${esc(v || '')}"${attrs || ''}>`;
  const zone = (f, v, attrs) => `<textarea class="field ast-ta" data-f="${f}"${attrs || ''}>${esc(v || '')}</textarea>`;
  const choix = (f, v, L, vide, cls) => `<select class="field cai-sel ${cls == null ? 'ast-in' : cls}" data-f="${f}">${vide != null ? `<option value="">${esc(vide)}</option>` : ''}${L.map(o => `<option value="${esc(o.cle)}"${String(v) === String(o.cle) ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>`;
  function pieces(L, quoi, id, ajout) {
    const l = L && L.length ? `<ul class="ast-pieces">${L.map(p => `<li><span>${esc(p.nom)}</span> <span class="cai-faible">${esc(taille(p.taille))}</span> <button type="button" class="linklike" data-act="piece" data-quoi="${quoi}" data-id="${id}" data-p="${p.id}">Ouvrir</button></li>`).join('')}</ul>` : '<p class="cai-faible ast-txt">Aucune pièce jointe.</p>';
    const R = quoi === 'reseau';
    const plus = ajout && (L || []).length < 10 ? `<label class="btn btn--sm ast-fic">Joindre un fichier<input type="file" hidden data-act="joindre" data-quoi="${quoi}" data-id="${id}" accept="${R ? FICHIERS.join(',') : ACCEPTE}" multiple></label>
      <span class="cai-aide">${R ? FORMATS_RESEAU : FORMATS} · 6 Mo au plus · 10 fichiers par demande</span>` : '';
    return l + (plus ? `<div class="ast-joindre">${plus}</div>` : '');
  }
  function aJoindre(compte) {
    const aide = st.onglet === 'demandes' && st.vue.demandes === 'nouvelle'
      ? `Photos JPEG, PNG ou WebP : 4 au plus, réduites, vues par le consultant · ${compte === 'cockpit' ? 'un autre fichier (PDF, vidéo, Word, Excel, texte, ZIP) demande le compte TF Buddy du magasin' : 'PDF, GIF, MP4, Word, Excel, texte ou ZIP : joints dans TF Buddy, 6 Mo au plus'}`
      : (st.onglet === 'reseau' ? FORMATS_RESEAU : FORMATS) + ' · 6 Mo au plus · 10 fichiers';
    return `<div class="ast-f ast-large"><span class="cai-lab">Photos et pièces jointes</span>
      <div class="ast-joindre"><label class="btn btn--sm ast-fic">Choisir des fichiers<input type="file" hidden data-act="ajouter" accept="${st.onglet === 'reseau' ? FICHIERS.join(',') : ACCEPTE}" multiple></label>
      <span class="cai-aide">${aide}</span></div>
      ${st.fichiers.length ? `<ul class="ast-pieces">${st.fichiers.map((f, i) => `<li><span>${esc(f.nom)}</span> <span class="cai-faible">${esc(taille(f.taille))}</span> <button type="button" class="linklike" data-act="retirer" data-i="${i}">Retirer</button></li>`).join('')}</ul>` : ''}</div>`;
  }

  /* ── Mes demandes ───────────────────────────────────────────────────────────────────────────── */
  function pageDemandes() {
    if (st.vue.demandes === 'nouvelle') { return pageNouvelle(); }
    if (st.vue.demandes === 'fiche') { return pageFiche(); }
    const [D, x] = pret('demandes', 'les demandes du magasin');
    if (!D) { return tete() + x; }
    const f = st.f;
    const L0 = D.demandes;
    const q = f.q.trim().toLowerCase();
    const L = L0.filter(d => (f.statut === 'tous' || d.statut === f.statut) && (!f.domaine || d.domaine === f.domaine) && (!q || (d.titre + ' ' + d.ref + ' ' + d.description).toLowerCase().includes(q)));
    const outils = `${seg('Statut', 'filtre', f.statut, [['tous', 'Toutes', L0.length]].concat(D.statuts.map(s => [s.cle, s.nom, L0.filter(d => d.statut === s.cle).length])))}
      ${choix('filtre.domaine', f.domaine, D.domaines, 'Tous les sujets', 'ast-filtre')}
      <input type="search" class="field cai-q" data-f="filtre.q" value="${esc(f.q)}" placeholder="Titre ou numéro" aria-label="Rechercher une demande">
      <span class="cai-sp"></span><button type="button" class="btn btn--primary btn--sm" data-act="nouvelle">Nouvelle demande</button>`;
    const lignes = L.map(d => `<tr><td>${d.urgent ? '<span class="cai-ko ast-urg">Urgente</span> ' : ''}<button type="button" class="linklike ast-nom" data-act="fiche" data-id="${d.id}">${esc(d.titre)}</button><div class="cai-faible ast-ref">${esc(d.ref)}</div></td>
      <td>${esc(d.domaineNom)}</td><td class="${C_STATUT[d.statut] || ''}">${esc(d.statutNom)}</td><td>${d.consultant ? esc(d.consultant) : '<span class="cai-faible">Pas encore assigné</span>'}</td>
      <td>${d.reunion ? `${esc(d.reunionTitre || 'Réunion')}${d.reunionLe ? ` <span class="cai-faible ast-nw">${esc(date(d.reunionLe))}</span>` : ''}` : '<span class="cai-faible">—</span>'}</td>
      <td>${suivi(d)}</td><td class="num ast-nw">${esc(date(d.cree))}</td></tr>`).join('');
    const corps = L0.length ? (L.length ? `<section class="card table-card cai-carte"><div class="table-scroll"><table><thead><tr><th>Demande</th><th>Sujet</th><th>Statut</th><th>Consultant</th><th>Réunion</th><th>Suivi</th><th class="num">Créée le</th></tr></thead><tbody>${lignes}</tbody></table></div></section>`
      : attente('Aucune demande ne correspond aux filtres.'))
      : `<section class="card cai-vide"><p>Aucune demande aux consultants pour l’instant.</p><div class="cai-acts"><button type="button" class="btn btn--primary" data-act="nouvelle">Soumettre une première demande</button></div></section>`;
    return tete(outils) + cockpit(D) + corps;
  }
  /** Le suivi d'une demande, en une ligne : la réponse du siège, la visite qui la reprend, ou la réponse prévue. */
  function suivi(d) {
    if (d.reponse) { return '<span class="cai-ok">Réponse du siège</span>'; }
    const ouverte = d.statut === 'NEW' || d.statut === 'IN_PROGRESS';
    if (ouverte && d.visite) { return `<span>Reprise à la visite${d.visite.le ? ' du ' + esc(date(d.visite.le)) : ''}</span>${d.visite.consultant ? `<div class="cai-faible">${esc(d.visite.consultant)}</div>` : ''}`; }
    if (ouverte && d.echeance) { return `<span class="cai-att">Réponse prévue d’ici le ${esc(date(d.echeance))}</span>`; }
    return '<span class="cai-faible">—</span>';
  }
  /** Lue avec le compte du cockpit : une ligne le dit, et propose le compte du magasin (pièces jointes, réunions). */
  function cockpit(D) {
    return D && D.compte === 'cockpit' ? `<p class="cai-aide ast-cockpit">Lues avec le compte du cockpit. Les pièces jointes s’ouvrent avec le compte TF Buddy du magasin${window.DashTfb ? ` : <button type="button" class="linklike" data-act="tfb-connecter">le connecter</button>` : ''}.</p>` : '';
  }
  function pageFiche() {
    const d = st.fiche.demandes;
    const retour = '<button type="button" class="linklike cai-retour" data-act="liste">← Mes demandes</button>';
    if (!d) { return tete(retour) + attente('Lecture de la demande dans TF Buddy…'); }
    if (d.erreur) { return tete(retour) + refus(d.refus ? { refus: true } : null, d.erreur, 'la demande'); }
    const faits = [['Numéro', d.ref], ['Sujet', d.domaineNom], ['Statut', `<span class="${C_STATUT[d.statut] || ''}">${esc(d.statutNom)}</span>${d.urgent ? ' · <span class="cai-ko">urgente</span>' : ''}`, 1], ['Consultant', d.consultant || 'Pas encore assigné : le siège le décide'],
      ['Suivi', suivi(d), 1], ['Demandeur', d.demandeur || '—'], ['Créée le', quand(d.cree)], ['Mise à jour', quand(d.maj)]];
    return tete(retour) + `<div class="ast-fiche">
      <section class="card ast-carte"><h2 class="ast-h2">${esc(d.titre)}</h2>
        <dl class="ast-faits">${faits.map(([k, v, html]) => `<div><dt>${k}</dt><dd>${html ? v : esc(v)}</dd></div>`).join('')}</dl>
        <h3 class="cai-titre2">Description</h3>${texte(d.description)}
        ${d.contexte ? `<h3 class="cai-titre2">Contexte</h3>${texte(d.contexte)}` : ''}</section>
      <div class="ast-pile">
        <section class="card ast-carte"><h3 class="cai-titre2">Réponse du siège</h3>${d.reponse ? `${texte(d.reponse)}<p class="cai-faible ast-txt">${esc(quand(d.reponseLe))}</p>` : '<p class="cai-faible ast-txt">Pas encore de réponse.</p>'}</section>
        <section class="card ast-carte"><h3 class="cai-titre2">Réunion associée</h3>${d.reunion ? `<p class="ast-txt">${esc(d.reunionTitre || 'Réunion')}${d.reunionLe ? ' · ' + esc(jourLong(d.reunionLe)) : ''}</p><button type="button" class="linklike" data-act="onglet" data-v="reunions">Voir les réunions</button>` : '<p class="cai-faible ast-txt">Aucune : le siège décide si le sujet passe en réunion.</p>'}</section>
        <section class="card ast-carte"><h3 class="cai-titre2">Pièces jointes</h3>${d.cockpit ? `<p class="cai-faible ast-txt">Les pièces jointes s’ouvrent avec le compte TF Buddy du magasin.</p>${window.DashTfb ? '<button type="button" class="linklike" data-act="tfb-connecter">Connecter le compte du magasin</button>' : ''}` : pieces(d.pieces, 'demande', d.id, true)}</section>
      </div></div>`;
  }
  function pageNouvelle() {
    const retour = '<button type="button" class="linklike cai-retour" data-act="liste">← Mes demandes</button>';
    const [D, x] = pret('formulaire', 'les sujets');
    if (!D) { return tete(retour) + x; }
    const F = st.F;
    const dom = D.domaines.find(d => d.cle === F.domaine);
    const qui = dom ? (dom.consultants.length ? `Consultants de ce sujet : ${dom.consultants.map(c => c.nom + (c.poste ? ' (' + c.poste + ')' : '')).join(', ')}. Le siège assigne la demande à l’un d’eux.` : 'Aucun consultant n’a encore ce sujet : le siège assignera la demande.') : '';
    const reunions = [{ cle: '', nom: 'Ne pas associer à une réunion' }].concat(D.reunions.map(r => ({ cle: r.id, nom: `${date(r.date)}${r.heure ? ' · ' + r.heure.replace(':', ' h ') : ''} — ${r.titre}` })));
    return tete(retour) + `<section class="card ast-carte ast-form"><h2 class="ast-h2">Nouvelle demande aux consultants</h2>
      <p class="cai-aide">Choisissez un sujet, décrivez le problème et, si vous le souhaitez, indiquez une réunion pour en discuter. La demande part au bureau ; la réponse revient ici.</p>
      <div class="ast-grille">
        ${champ('Sujet', choix('F.domaine', F.domaine, D.domaines, '— Choisir —'), esc(qui))}
        ${champ('Réunion pour en discuter', choix('F.reunion', F.reunion, reunions), D.reunions.length ? 'Sans réunion, le siège décide si le sujet passe en réunion.' : 'Aucune réunion à venir au calendrier.', 'ast-double')}
        ${champ('Titre', saisie('F.titre', F.titre, ' maxlength="255" placeholder="En une phrase"'), '', 'ast-large')}
        ${champ('Description', zone('F.description', F.description, ' rows="6" placeholder="Ce que vous souhaitez : la portée, vos attentes, vos questions…"'), '', 'ast-large')}
        ${champ('Contexte <em>facultatif</em>', zone('F.contexte', F.contexte, ' rows="3" placeholder="Pourquoi cette demande ? Quel problème ou quelle occasion ?"'), '', 'ast-large')}
        <div class="ast-f ast-large ast-choix">
          <label class="cai-case ast-case${F.passage ? ' is-on' : ''}"><input type="checkbox" data-f="F.passage"${F.passage ? ' checked' : ''}> Un passage du consultant à la prochaine visite</label>
          <label class="cai-case ast-case${F.urgent ? ' is-on' : ''}"><input type="checkbox" data-f="F.urgent"${F.urgent ? ' checked' : ''}> Urgent <span class="cai-aide">le bureau est prévenu tout de suite par SMS</span></label>
        </div>
        ${aJoindre(D.compte)}
      </div>
      <div class="btq-pied"><span></span><span class="cai-btns"><button type="button" class="btn" data-act="liste">Annuler</button><button type="button" class="btn btn--primary${st.occ ? ' is-busy' : ''}" data-act="envoyer"${st.occ ? ' disabled' : ''}>Envoyer la demande</button></span></div></section>`;
  }

  /* ── Demandes au réseau ─────────────────────────────────────────────────────────────────────── */
  function pageReseau() {
    if (st.vue.reseau === 'nouvelle') { return pageNouvelleReseau(); }
    if (st.vue.reseau === 'fiche') { return pageFicheReseau(); }
    const [D, x] = pret('reseau', 'les demandes au réseau');
    if (!D) { return tete() + x; }
    const f = st.f;
    const L0 = D.demandes;
    const q = f.rq.trim().toLowerCase();
    const L = L0.filter(d => (f.rstatut === 'tous' || d.statut === f.rstatut) && (!f.type || d.type === f.type) && (!q || (d.titre + ' ' + d.ref).toLowerCase().includes(q)));
    const outils = `${seg('Statut', 'rfiltre', f.rstatut, [['tous', 'Toutes', L0.length]].concat(D.statuts.map(s => [s.cle, s.nom, L0.filter(d => d.statut === s.cle).length])))}
      ${choix('filtre.type', f.type, D.types, 'Tous les types', 'ast-filtre')}
      <input type="search" class="field cai-q" data-f="filtre.rq" value="${esc(f.rq)}" placeholder="Sujet ou numéro" aria-label="Rechercher une demande au réseau">
      <span class="cai-sp"></span><button type="button" class="btn btn--primary btn--sm" data-act="rnouvelle">Nouvelle demande</button>`;
    const lignes = L.map(d => `<tr><td><button type="button" class="linklike ast-nom" data-act="rfiche" data-id="${d.id}">${esc(d.titre)}</button><div class="cai-faible ast-ref">${esc(d.ref)}</div></td>
      <td>${esc(d.typeNom)}${d.plateformes.length ? `<div class="cai-faible">${esc(d.plateformes.join(', '))}</div>` : ''}</td><td class="${R_STATUT[d.statut] || ''}">${esc(d.statutNom)}</td>
      <td class="num ast-nw">${d.echeance ? esc(date(d.echeance)) : '<span class="cai-faible">—</span>'}</td><td>${d.priorite ? esc(d.priorite) : '<span class="cai-faible">—</span>'}</td><td class="num ast-nw">${esc(date(d.cree))}</td></tr>`).join('');
    const corps = L0.length ? (L.length ? `<section class="card table-card cai-carte"><div class="table-scroll"><table><thead><tr><th>Demande</th><th>Type</th><th>Statut</th><th class="num">Échéance</th><th>Priorité</th><th class="num">Créée le</th></tr></thead><tbody>${lignes}</tbody></table></div></section>`
      : attente('Aucune demande ne correspond aux filtres.'))
      : `<section class="card cai-vide"><p>Aucune demande au réseau pour l’instant : une publication, un nouveau produit, une amélioration de l’application.</p><div class="cai-acts"><button type="button" class="btn btn--primary" data-act="rnouvelle">Nouvelle demande</button></div></section>`;
    return tete(outils) + corps;
  }
  function pageFicheReseau() {
    const d = st.fiche.reseau;
    const retour = '<button type="button" class="linklike cai-retour" data-act="rliste">← Demandes au réseau</button>';
    if (!d) { return tete(retour) + attente('Lecture de la demande dans TF Buddy…'); }
    if (d.erreur) { return tete(retour) + refus(d.refus ? { refus: true } : null, d.erreur, 'la demande'); }
    const faits = [['Numéro', esc(d.ref)], ['Type', esc(d.typeNom)], ['Statut', `<span class="${R_STATUT[d.statut] || ''}">${esc(d.statutNom)}</span>`], ['Demandeur', esc(d.demandeur || '—')],
      ['Créée le', esc(quand(d.cree))], ['Mise à jour', esc(quand(d.maj))]].concat(Object.entries(d.details || {}).map(([k, v]) => [esc(k), esc(k === 'Échéance' ? date(v) : v), true]));
    const coms = d.commentaires.length ? `<ul class="ast-fil">${d.commentaires.map(c => `<li><div class="ast-qui"><b>${esc(c.auteur)}</b> <span class="cai-faible">${esc(quand(c.le))}</span></div>${texte(c.texte)}</li>`).join('')}</ul>` : '<p class="cai-faible ast-txt">Aucun commentaire.</p>';
    const hist = d.historique.length ? `<ul class="ast-fil">${d.historique.map(h => `<li><div class="ast-qui">${h.de ? esc(h.de) + ' → ' : ''}<b>${esc(h.vers)}</b> <span class="cai-faible">${esc(quand(h.le))}</span></div>${h.note ? texte(h.note) : ''}</li>`).join('')}</ul>` : '<p class="cai-faible ast-txt">Pas encore de changement de statut.</p>';
    return tete(retour) + `<div class="ast-fiche">
      <section class="card ast-carte"><h2 class="ast-h2">${esc(d.titre)}</h2>
        <dl class="ast-faits">${faits.map(([k, v, long]) => `<div${long && String(v).length > 60 ? ' class="ast-fait-l"' : ''}><dt>${k}</dt><dd>${v}</dd></div>`).join('')}</dl>
        ${d.description ? `<h3 class="cai-titre2">Description</h3>${texte(d.description)}` : ''}
        <h3 class="cai-titre2">Pièces jointes</h3>${pieces(d.pieces, 'reseau', d.id, true)}</section>
      <div class="ast-pile">
        <section class="card ast-carte"><h3 class="cai-titre2">Commentaires</h3>${coms}
          <div class="ast-f"><textarea class="field ast-ta" data-f="com" rows="3" maxlength="4000" placeholder="Ajouter un commentaire pour le réseau…" aria-label="Commentaire">${esc(st.com)}</textarea></div>
          <div class="btq-pied"><span class="cai-aide">Le statut est changé par le siège.</span><span class="cai-btns"><button type="button" class="btn btn--sm btn--primary${st.occ ? ' is-busy' : ''}" data-act="commenter"${st.occ ? ' disabled' : ''}>Envoyer</button></span></div></section>
        <section class="card ast-carte"><h3 class="cai-titre2">Historique des statuts</h3>${hist}</section>
      </div></div>`;
  }
  function pageNouvelleReseau() {
    const retour = '<button type="button" class="linklike cai-retour" data-act="rliste">← Demandes au réseau</button>';
    const [D, x] = pret('reseau', 'les demandes au réseau');
    if (!D) { return tete(retour) + x; }
    const R = st.R;
    const cases = (f, L, on) => `<div class="ast-cases">${L.map(o => `<label class="cai-case ast-case${on.includes(o.cle) ? ' is-on' : ''}"><input type="checkbox" data-f="${f}" value="${esc(o.cle)}"${on.includes(o.cle) ? ' checked' : ''}> ${esc(o.nom)}</label>`).join('')}</div>`;
    let corps;
    if (R.type === 'SOCIAL_MEDIA') {
      corps = `${champ('Sujet', saisie('R.titre', R.titre, ' maxlength="255" placeholder="Sujet de la publication"'), '', 'ast-large')}
        ${champ('Type de contenu', choix('R.contenu', R.contenu, D.contenus, '— Choisir —'))}
        ${champ('Échéance <em>facultatif</em>', saisie('R.echeance', R.echeance, ' type="date"'))}
        <div class="ast-f ast-large"><span class="cai-lab">Plateformes</span>${cases('R.plateformes', D.plateformes.map(p => ({ cle: p, nom: p })), R.plateformes)}</div>
        ${champ('Description', zone('R.description', R.description, ' rows="4" placeholder="Le contenu souhaité…"'), '', 'ast-large')}
        ${champ('Notes visuelles <em>facultatif</em>', zone('R.notesVisuelles', R.notesVisuelles, ' rows="3" placeholder="Consignes pour le studio : couleurs, style…"'), '', 'ast-large')}`;
    } else if (R.type === 'NEW_PRODUCT') {
      corps = `${champ('Nom du produit', saisie('R.titre', R.titre, ' maxlength="255" placeholder="Nom commercial"'), '', 'ast-large')}
        ${champ('Catégorie <em>facultatif</em>', choix('R.categorie', R.categorie, D.categories, '— Choisir —'))}
        ${champ('Volume attendu <em>facultatif</em>', saisie('R.volume', R.volume, ' maxlength="200" placeholder="ex. 300 pièces par semaine"'))}
        ${champ('Prix estimé TTC (€) <em>facultatif</em>', saisie('R.prix', R.prix, ' type="number" min="0" step="0.01"'))}
        ${champ('Description du produit', zone('R.description', R.description, ' rows="4" placeholder="Ingrédients, présentation, usage…"'), '', 'ast-large')}
        ${champ('Contexte / motivation <em>facultatif</em>', zone('R.motivation', R.motivation, ' rows="3" placeholder="Pourquoi ce produit ? Quel besoin client ?"'), '', 'ast-large')}`;
    } else {
      corps = `${champ('Rôle <em>facultatif</em>', choix('R.role', R.role, D.roles, '— Choisir —'))}
        ${champ('Priorité', choix('R.priorite', R.priorite, D.priorites))}
        <div class="ast-f ast-large"><span class="cai-lab">Type(s) de demande</span>${cases('R.besoins', D.besoins, R.besoins)}</div>
        ${champ('Titre', saisie('R.titre', R.titre, ' maxlength="255" placeholder="Titre court"'), '', 'ast-large')}
        ${champ('Description', zone('R.description', R.description, ' rows="4"'), '', 'ast-large')}
        ${champ('Bénéfice attendu <em>facultatif</em>', zone('R.benefice', R.benefice, ' rows="2" placeholder="Quel gain attendez-vous ?"'), '', 'ast-large')}
        ${champ('Notes <em>facultatif</em>', zone('R.notes', R.notes, ' rows="2"'), '', 'ast-large')}`;
    }
    return tete(retour) + `<section class="card ast-carte ast-form"><h2 class="ast-h2">Nouvelle demande au réseau</h2>
      ${seg('Type de demande', 'rtype', R.type, D.types.map(t => [t.cle, t.nom]))}
      <div class="ast-grille">${corps}${aJoindre()}</div>
      <div class="btq-pied"><span></span><span class="cai-btns"><button type="button" class="btn" data-act="rliste">Annuler</button><button type="button" class="btn btn--primary${st.occ ? ' is-busy' : ''}" data-act="renvoyer"${st.occ ? ' disabled' : ''}>Envoyer la demande</button></span></div></section>`;
  }

  /* ── Consultants ────────────────────────────────────────────────────────────────────────────── */
  function pageConsultants() {
    const [D, x] = pret('consultants', 'l’équipe des consultants');
    if (!D) { return tete() + x; }
    const f = st.f;
    const q = f.cq.trim().toLowerCase();
    const L = D.consultants.filter(c => (!f.cdom || c.domaines.some(d => d.cle === f.cdom)) && (!q || (c.nom + ' ' + c.email + ' ' + c.poste).toLowerCase().includes(q)));
    const outils = `${seg('Domaine', 'cfiltre', f.cdom, [['', 'Tous', D.consultants.length]].concat(D.domaines.map(d => [d.cle, d.nom, D.consultants.filter(c => c.domaines.some(x => x.cle === d.cle)).length])))}
      <input type="search" class="field cai-q" data-f="filtre.cq" value="${esc(f.cq)}" placeholder="Nom ou e-mail" aria-label="Rechercher un consultant">`;
    if (!D.consultants.length) { return tete(outils) + attente('Aucun consultant n’est encore assigné au réseau.'); }
    const cartes = L.map(c => `<section class="card ast-carte ast-cons"><div class="ast-cons-t"><h3 class="ast-h3">${esc(c.nom)}</h3><span class="cai-faible">${esc([c.poste, c.niveau].filter(Boolean).join(' · '))}</span></div>
      ${c.email || c.telephone ? `<p class="ast-contact">${c.email ? `<a href="mailto:${esc(c.email)}">${esc(c.email)}</a>` : ''}${c.telephone ? `<a href="tel:${esc(c.telephone.replace(/[^+0-9]/g, ''))}">${esc(c.telephone)}</a>` : ''}</p>` : ''}
      ${c.domaines.length ? c.domaines.map(d => `<div class="ast-dom"><div class="ast-dom-t"><b>${esc(d.nom)}</b><button type="button" class="linklike" data-act="demander" data-v="${esc(d.cle)}">Soumettre une demande</button></div>
        ${d.description ? `<p class="cai-faible ast-txt">${esc(d.description)}</p>` : ''}${d.missions.length ? `<ul class="ast-missions">${d.missions.map(m => `<li>${esc(m)}</li>`).join('')}</ul>` : ''}</div>`).join('') : '<p class="cai-faible ast-txt">Aucun domaine de responsabilité assigné.</p>'}</section>`).join('');
    const note = D.compte === 'cockpit' ? '<p class="cai-aide ast-note">Lu avec le compte du cockpit : connectez le compte TF Buddy du magasin pour envoyer des demandes.</p>' : '';
    return tete(outils) + note + (L.length ? `<div class="ast-equipe">${cartes}</div>` : attente('Aucun consultant ne correspond aux filtres.'));
  }

  /* ── Réunions ───────────────────────────────────────────────────────────────────────────────── */
  function agenda(r) {
    if (!r.heure || r.annulee) { return ''; }
    const d = new Date(r.date + 'T' + r.heure + ':00');
    const f = (x) => x.getFullYear() + String(x.getMonth() + 1).padStart(2, '0') + String(x.getDate()).padStart(2, '0') + 'T' + String(x.getHours()).padStart(2, '0') + String(x.getMinutes()).padStart(2, '0') + '00';
    const fin = new Date(d.getTime() + (r.duree || 60) * 60000);
    const u = 'https://calendar.google.com/calendar/render?' + new URLSearchParams({ action: 'TEMPLATE', text: r.titre, dates: f(d) + '/' + f(fin), details: (r.agenda || '') + (r.lien ? '\n' + r.lien : ''), location: r.lieu || r.lien || '', ctz: 'Europe/Brussels' }).toString();
    return `<a href="${esc(u)}" target="_blank" rel="noopener noreferrer">Ajouter à Google Agenda</a>`;
  }
  function reunion(r) {
    const quand = `${esc(jourLong(r.date))}${r.heure ? ' · ' + esc(r.heure.replace(':', ' h ')) : ''}${r.duree ? ` · ${r.duree} min` : ''}`;
    const etat = r.annulee ? '<span class="cai-ko">Annulée</span>' : (dans(r.date) ? `<span class="cai-att">${esc(maj(dans(r.date)))}</span>` : '');
    return `<section class="card ast-carte ast-reu${r.annulee ? ' is-annulee' : ''}"><div class="ast-reu-t"><div><h3 class="ast-h3">${esc(r.titre)}</h3><p class="ast-txt">${quand} <span class="cai-faible">· ${esc(r.typeNom)}</span></p></div>${etat}</div>
      ${r.agenda ? `<div><span class="cai-lab">Ordre du jour</span>${texte(r.agenda)}</div>` : ''}
      ${r.points.length ? `<div><span class="cai-lab">Vos demandes à l’ordre du jour</span><ul class="ast-missions">${r.points.map(p => `<li>${esc(p.titre)} <span class="cai-faible">${esc(p.ref)} · ${esc(p.domaineNom)}</span></li>`).join('')}</ul></div>` : ''}
      ${r.lieu || r.lieuNote ? `<div><span class="cai-lab">Lieu</span><p class="ast-txt">${esc(r.lieu)}${r.lieuNote ? `<br><span class="cai-faible">${esc(r.lieuNote)}</span>` : ''}</p></div>` : ''}
      ${r.participants.length ? `<p class="ast-txt cai-faible">Avec ${esc(r.participants.map(p => p.nom).join(', '))}</p>` : ''}
      ${!r.annulee && (r.lien || r.heure) ? `<p class="ast-liens">${r.lien ? `<a href="${esc(r.lien)}" target="_blank" rel="noopener noreferrer">Ouvrir le lien de la réunion</a>` : ''}${agenda(r)}</p>` : ''}</section>`;
  }
  function pageReunions() {
    const [D, x] = pret('reunions', 'les réunions');
    if (!D) { return tete() + x; }
    // Toutes / de groupe / individuelles, avec leur nombre (04/12/2026, lot 4, confort 10 ; les cartes-filtres du panel),
    // dans la barre, seulement quand les deux sortes existent ; le filtre vaut pour les réunions à venir et passées.
    const T = D.avenir.concat(D.passees), n = k => T.filter(r => r.type === k).length;
    const mt = n('group') && n('individual') ? st.f.mtype : '';
    const garde = r => !mt || r.type === mt;
    const Av = D.avenir.filter(garde), Pa = D.passees.filter(garde);
    const outils = n('group') && n('individual') ? seg('Type de réunion', 'mfiltre', mt, [['', 'Toutes', T.length], ['group', 'De groupe', n('group')], ['individual', 'Individuelles', n('individual')]]) : '';
    const av = Av.length ? `<div class="ast-reus">${Av.map(reunion).join('')}</div>` : attente(mt ? 'Aucune réunion de ce type à venir.' : 'Aucune réunion à venir : celles que le siège planifie apparaîtront ici.');
    const pa = Pa.length ? `<section class="card table-card cai-carte"><div class="table-scroll"><table><thead><tr><th class="num">Date</th><th>Réunion</th><th>Type</th><th></th></tr></thead><tbody>${Pa.map(r => `<tr><td class="num ast-nw">${esc(date(r.date))}${r.heure ? ' · ' + esc(r.heure.replace(':', ' h ')) : ''}</td><td>${esc(r.titre)}</td><td>${esc(r.typeNom)}</td><td>${r.annulee ? '<span class="cai-faible">Annulée</span>' : ''}</td></tr>`).join('')}</tbody></table></div></section>` : attente('Aucune réunion passée.');
    const note = D.compte === 'cockpit' ? '<p class="cai-aide ast-note">Lu avec le compte du cockpit.</p>' : '';
    return tete(outils) + note + `<h2 class="ast-h2 ast-sec">À venir</h2>${av}<h2 class="ast-h2 ast-sec">Passées</h2>${pa}`;
  }

  /* ── Base de connaissance ───────────────────────────────────────────────────────────────────── */
  // Les ressources que le magasin peut voir aujourd'hui (le serveur écarte les expirées, les brouillons, celles d'un autre
  // magasin, et celles qui sont déjà dans la médiathèque de Se former) ; un lien en https seulement, ouvert à côté.
  function ressource(r) {
    const titre = r.url ? `<a href="${esc(r.url)}" target="_blank" rel="noopener noreferrer">${esc(r.titre)}</a>` : esc(r.titre);
    return `<li class="ast-k"><div class="ast-k-t">${titre}${r.au ? ` <span class="cai-faible">· jusqu’au ${esc(date(r.au))}</span>` : ''}</div>
      ${r.resume ? `<p class="cai-faible ast-txt">${esc(r.resume)}</p>` : ''}${r.url ? '' : '<p class="cai-faible ast-k-sans">Sans lien</p>'}</li>`;
  }
  function pageSavoir() {
    const [D, x] = pret('savoir', 'la base de connaissance');
    if (!D) { return tete() + x; }
    const f = st.f;
    const q = f.kq.trim().toLowerCase();
    const cats = D.categories.map(c => ({ cle: c.nom, nom: `${c.nom} (${c.n})` }));
    const outils = `${choix('filtre.kcat', f.kcat, cats, `Toutes les catégories (${D.ressources.length})`, 'cai-sel')}
      <input type="search" class="field cai-q" data-f="filtre.kq" value="${esc(f.kq)}" placeholder="Titre ou résumé" aria-label="Rechercher dans la base de connaissance">`;
    const L = D.ressources.filter(r => (!f.kcat || r.categorie === f.kcat) && (!q || (r.titre + ' ' + r.resume + ' ' + r.categorie).toLowerCase().includes(q)));
    const groupes = [];
    L.forEach(r => { const g = groupes.find(x => x.nom === r.categorie); if (g) { g.L.push(r); } else { groupes.push({ nom: r.categorie, L: [r] }); } });
    const notes = [D.compte === 'cockpit' ? 'Lu avec le compte du cockpit.' : '',
      D.dansSeFormer ? `${D.dansSeFormer === 1 ? 'Une ressource renvoie' : D.dansSeFormer + ' ressources renvoient'} à la médiathèque de Se former : ${D.dansSeFormer === 1 ? 'elle n’est pas répétée' : 'elles ne sont pas répétées'} ici.` : '']
      .filter(Boolean).map(t => `<p class="cai-aide ast-note">${esc(t)}</p>`).join('');
    const corps = !D.ressources.length ? attente('Aucune ressource n’est publiée pour le magasin : celles que le siège publie apparaîtront ici.')
      : !L.length ? attente('Aucune ressource ne correspond à la recherche.')
      : groupes.map(g => `<section class="card ast-carte"><h3 class="cai-titre2">${esc(g.nom || 'Sans catégorie')}</h3><ul class="ast-klist">${g.L.map(ressource).join('')}</ul></section>`).join('');
    return tete(outils) + `<div class="ast-savoir">${corps}</div>` + notes;
  }

  /* ── Le rendu, les gestes ───────────────────────────────────────────────────────────────────── */
  let rend = false;
  function rendre() {
    if (!st.el || rend) { return; }
    rend = true;
    try {
      const a = document.activeElement;
      const garde = a && st.el.contains(a) && a.dataset ? a.dataset.f : null;
      const pos = garde && typeof a.selectionStart === 'number' ? a.selectionStart : null;
      const corps = st.onglet === 'reseau' ? pageReseau() : st.onglet === 'consultants' ? pageConsultants() : st.onglet === 'reunions' ? pageReunions() : st.onglet === 'savoir' ? pageSavoir() : pageDemandes();
      const lecture = Object.keys(st.lit).length > 0;
      st.el.innerHTML = `<div class="cai ast">${lecture ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>`;
      const re = garde ? st.el.querySelector(`[data-f="${garde}"]:not([type="checkbox"])`) : null;
      if (re) { re.focus(); if (pos != null) { try { re.setSelectionRange(pos, pos); } catch (e) { /* champ sans curseur */ } } }
    } finally { rend = false; }
  }
  function aller(o) {
    if (!ONGLETS.some(x => x[0] === o)) { return; }
    st.onglet = o; st.msg = null;
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }
  const neufF = dom => ({ domaine: dom || '', reunion: '', titre: '', description: '', contexte: '', passage: false, urgent: false });
  const neufR = type => ({ type: type || 'SOCIAL_MEDIA', titre: '', description: '', contenu: '', echeance: '', plateformes: [], notesVisuelles: '', categorie: '', volume: '', prix: '', motivation: '',
    role: '', besoins: [], benefice: '', priorite: 'MEDIUM', notes: '' });
  function nouvelle(dom) { st.onglet = 'demandes'; st.vue.demandes = 'nouvelle'; st.F = neufF(dom); st.fichiers = []; st.msg = null; if (st.onOnglet) { st.onOnglet('demandes'); } rendre(); lire('formulaire', false); }

  /** Une photo réduite à 1 600 px de côté, en JPEG (comme le helpdesk) : la demande part vite, même du téléphone. */
  function reduire(data) {
    return new Promise(res => {
      const img = new Image();
      img.onerror = () => res(null);
      img.onload = () => {
        const k = Math.min(1, 1600 / Math.max(img.width, img.height)), c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        res(c.toDataURL('image/jpeg', 0.85));
      };
      img.src = data;
    });
  }
  /** Les fichiers choisis (FileReader), contrôlés avant tout envoi : type, 6 Mo, 10 au plus ; les photos réduites. */
  function lireFichiers(liste, deja, reseau) {
    const L = Array.from(liste || []);
    const refus = [];
    const ok = L.filter(f => {
      if (!admis(f, reseau)) { refus.push(f.name + ' (format refusé)'); return false; }
      if (f.size > FICHIER_MAX && !PHOTOS.includes(f.type)) { refus.push(f.name + ' (plus de 6 Mo)'); return false; }
      return true;
    }).slice(0, Math.max(0, 10 - deja));
    if (L.length - refus.length > ok.length) { refus.push('dix fichiers au plus'); }
    const lire = f => new Promise(res => { const r = new FileReader(); r.onload = () => res(r.result); r.onerror = () => res(null); r.readAsDataURL(f); });
    return Promise.all(ok.map(f => lire(f).then(data => {
      if (!data) { refus.push(f.name + ' (illisible)'); return null; }
      if (!PHOTOS.includes(f.type)) { return { nom: f.name, taille: f.size, data }; }
      return reduire(data).then(r => {
        const t = r ? Math.round((r.length - r.indexOf(',') - 1) * 3 / 4) : 0;
        if (!r || t > FICHIER_MAX) { refus.push(f.name + (r ? ' (plus de 6 Mo)' : ' (photo illisible)')); return null; }
        return { nom: f.name.replace(/\.(png|webp|jpe?g)$/i, '') + '.jpg', taille: t, data: r, photo: true };
      });
    }))).then(X => ({ fichiers: X.filter(Boolean), refus }));
  }
  /** Les fichiers envoyés un à un à la demande créée : [envoyés, refusés]. */
  function envoyerFichiers(quoi, id, L) {
    let n = 0; const ko = [];
    return L.reduce((p, f) => p.then(() => post('/dashboard/assistance/piece', { quoi, id, nom: f.nom, fichier: f.data }).then(() => { n++; }).catch(e => { ko.push(f.nom + ' : ' + e.message); })), Promise.resolve())
      .then(() => [n, ko]);
  }
  function envoyer() {
    const F = st.F;
    const faute = !F.domaine ? 'Choisissez un sujet.' : !F.titre.trim() ? 'Saisissez un titre.' : !F.description.trim() ? 'Saisissez une description.' : null;
    if (faute) { st.msg = { err: faute }; rendre(); return; }
    // Les photos (4 au plus) partent avec la demande, par le helpdesk ; le reste se joint ensuite dans TF Buddy.
    const photos = st.fichiers.filter(f => f.photo).slice(0, 4);
    const autres = st.fichiers.filter(f => !photos.includes(f));
    st.occ = true; st.msg = null; rendre();
    post('/dashboard/assistance/demande', { domaine: F.domaine, titre: F.titre, description: F.description, contexte: F.contexte, reunion: F.reunion ? +F.reunion : null,
      passage: !!F.passage, urgent: !!F.urgent, photos: photos.map(f => f.data) })
      .then(d => (d.compte === 'cockpit' ? Promise.resolve([0, autres.map(f => f.nom + ' : le compte TF Buddy du magasin est requis')]) : envoyerFichiers('demande', d.id, autres)).then(([n, ko]) => {
        n += photos.length;
        st.msg = ko.length ? { err: d.texte + ' Fichiers non joints : ' + ko.join(' ; ') + '.' } : { texte: d.texte + (n ? ` ${n} fichier${n > 1 ? 's' : ''} joint${n > 1 ? 's' : ''}.` : '') };
        st.fichiers = []; st.F = null; delete st.D.demandes;
        if (st.onEnvoi) { try { st.onEnvoi(); } catch (e) { /* le compte du rail se relira */ } }
        if (d.compte === 'cockpit') { st.vue.demandes = 'liste'; lire('demandes', true); } else { lire('demandes', true); ouvrir('demandes', d.id); }
      }))
      .catch(e => { st.msg = { err: e.message }; })
      .finally(() => { st.occ = false; rendre(); });
  }
  function renvoyer() {
    const R = st.R;
    const faute = !R.titre.trim() ? (R.type === 'NEW_PRODUCT' ? 'Saisissez le nom du produit.' : R.type === 'SOCIAL_MEDIA' ? 'Saisissez le sujet.' : 'Saisissez un titre.')
      : R.type === 'SOCIAL_MEDIA' && !R.contenu ? 'Choisissez le type de contenu.' : R.type !== 'SOCIAL_MEDIA' && !R.description.trim() ? (R.type === 'NEW_PRODUCT' ? 'Décrivez le produit.' : 'Saisissez une description.') : null;
    if (faute) { st.msg = { err: faute }; rendre(); return; }
    st.occ = true; st.msg = null; rendre();
    post('/dashboard/assistance/reseau', R)
      .then(d => envoyerFichiers('reseau', d.id, st.fichiers).then(([n, ko]) => {
        st.msg = ko.length ? { err: d.texte + ' Fichiers non joints : ' + ko.join(' ; ') + '.' } : { texte: d.texte + (n ? ` ${n} fichier${n > 1 ? 's' : ''} joint${n > 1 ? 's' : ''}.` : '') };
        st.fichiers = []; st.R = null; lire('reseau', true); ouvrir('reseau', d.id);
      }))
      .catch(e => { st.msg = { err: e.message }; })
      .finally(() => { st.occ = false; rendre(); });
  }
  function commenter() {
    const t = st.com.trim();
    if (!t) { st.msg = { err: 'Écrivez le commentaire.' }; rendre(); return; }
    st.occ = true; st.msg = null; rendre();
    post('/dashboard/assistance/reseau/commentaire', { id: st.fid.reseau, texte: t })
      .then(d => { st.msg = { texte: d.texte }; st.com = ''; ouvrir('reseau', st.fid.reseau); })
      .catch(e => { st.msg = { err: e.message }; })
      .finally(() => { st.occ = false; rendre(); });
  }
  function piece(quoi, id, p) {
    // La fenêtre s'ouvre au clic (sinon le navigateur la bloque), puis reçoit l'adresse de TF Buddy, en https seulement.
    const w = window.open('about:blank', '_blank');
    if (w) { w.opener = null; }
    get('/dashboard/assistance/piece', { quoi, id, piece: p })
      .then(d => { if (w && /^https:\/\//.test(d.url)) { w.location.href = d.url; } else if (w) { w.close(); } })
      .catch(e => { if (w) { w.close(); } st.msg = { err: e.message }; rendre(); });
  }
  function joindre(quoi, id, liste) {
    const f = st.fiche[quoi === 'reseau' ? 'reseau' : 'demandes'];
    lireFichiers(liste, (f && f.pieces || []).length, quoi === 'reseau').then(({ fichiers, refus }) => {
      if (!fichiers.length) { st.msg = { err: 'Aucun fichier joint' + (refus.length ? ' : ' + refus.join(', ') : '') + '.' }; rendre(); return; }
      st.msg = { texte: 'Envoi des fichiers à TF Buddy…' }; rendre();
      envoyerFichiers(quoi, id, fichiers).then(([n, ko]) => {
        const k = ko.concat(refus);
        st.msg = k.length ? { err: (n ? `${n} fichier${n > 1 ? 's' : ''} joint${n > 1 ? 's' : ''}. ` : '') + 'Non joints : ' + k.join(' ; ') + '.' } : { texte: `${n} fichier${n > 1 ? 's' : ''} joint${n > 1 ? 's' : ''}.` };
        ouvrir(quoi === 'reseau' ? 'reseau' : 'demandes', id);
      });
    });
  }
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a) || a.tagName === 'INPUT') { return; }
    const v = a.dataset.v;
    switch (a.dataset.act) {
      case 'onglet': aller(v); break;
      case 'relire': st.D = {}; st.err = {}; rendre(); charger(true); break;
      case 'tfb-connecter': C.connecter(() => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); break;
      case 'filtre': st.f.statut = v; rendre(); break;
      case 'rfiltre': st.f.rstatut = v; rendre(); break;
      case 'cfiltre': st.f.cdom = v; rendre(); break;
      case 'mfiltre': st.f.mtype = v; rendre(); break;
      case 'nouvelle': nouvelle(''); break;
      case 'demander': nouvelle(v); break;
      case 'liste': st.vue.demandes = 'liste'; st.fiche.demandes = null; st.msg = null; rendre(); lire('demandes', false); break;
      case 'fiche': st.msg = null; ouvrir('demandes', +a.dataset.id); break;
      case 'envoyer': envoyer(); break;
      case 'rnouvelle': st.vue.reseau = 'nouvelle'; st.R = neufR(); st.fichiers = []; st.msg = null; rendre(); break;
      case 'rtype': st.R = Object.assign(neufR(v), { titre: st.R.titre, description: st.R.description }); rendre(); break;
      case 'rliste': st.vue.reseau = 'liste'; st.fiche.reseau = null; st.msg = null; rendre(); lire('reseau', false); break;
      case 'rfiche': st.msg = null; ouvrir('reseau', +a.dataset.id); break;
      case 'renvoyer': renvoyer(); break;
      case 'commenter': commenter(); break;
      case 'piece': piece(a.dataset.quoi, +a.dataset.id, +a.dataset.p); break;
      case 'retirer': st.fichiers.splice(+a.dataset.i, 1); rendre(); break;
    }
  }
  /** Les champs écrivent dans le modèle ; seuls les filtres et les cases redessinent. */
  function entree(ev) {
    const t = ev.target;
    if (t.dataset && (t.dataset.act === 'ajouter' || t.dataset.act === 'joindre')) {
      if (ev.type !== 'change') { return; }
      if (t.dataset.act === 'joindre') { joindre(t.dataset.quoi, +t.dataset.id, t.files); return; }
      lireFichiers(t.files, st.fichiers.length, st.onglet === 'reseau').then(({ fichiers, refus }) => { st.fichiers = st.fichiers.concat(fichiers); st.msg = refus.length ? { err: 'Non retenus : ' + refus.join(', ') + '.' } : null; rendre(); });
      return;
    }
    const f = t.dataset && t.dataset.f;
    if (!f) { return; }
    if (f === 'com') { st.com = t.value; return; }
    const [o, k] = f.split('.');
    if (o === 'filtre') { if (ev.type === 'input' || t.tagName === 'SELECT') { st.f[k] = t.value; rendre(); } return; }
    const M = o === 'F' ? st.F : o === 'R' ? st.R : null;
    if (!M) { return; }
    if (t.type === 'checkbox') {
      if (ev.type !== 'change') { return; }
      M[k] = typeof M[k] === 'boolean' ? t.checked : (t.checked ? M[k].concat([t.value]) : M[k].filter(x => x !== t.value)); rendre(); return;
    }
    M[k] = t.value;
    if (o === 'F' && k === 'domaine' && ev.type === 'change') { rendre(); }
  }

  window.DashAssistance = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onOnglet = o.onOnglet || st.onOnglet; st.onEnvoi = o.onEnvoi || st.onEnvoi;
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, vue: { demandes: 'liste', reseau: 'liste' }, fiche: { demandes: null, reseau: null }, fid: { demandes: 0, reseau: 0 },
          f: { statut: 'tous', domaine: '', q: '', rstatut: 'tous', type: '', rq: '', cdom: '', cq: '', kcat: '', kq: '', mtype: '' }, F: null, R: null, fichiers: [], occ: false, com: '' });
        st.el = document.createElement('div'); st.el.className = 'ast-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('change', entree); st.el.addEventListener('input', entree);
      }
      const L = ONGLETS.map(x => x[0]);
      const i = o.intention || {};
      st.onglet = L.includes(i.onglet) ? i.onglet : L.includes(o.onglet) ? o.onglet : (L.includes(st.onglet) ? st.onglet : 'demandes');
      if (st.onOnglet) { st.onOnglet(st.onglet); }
      if (i.nouvelle) { nouvelle(i.domaine || ''); }
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); } },
    onglets: () => ONGLETS.map(x => x[0]),
  };
})();
