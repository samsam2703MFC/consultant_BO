/* Dashboard magasin › Se former › Formations et suivi (22/11/2026, maquettes formation/docs/maquettes/formation-continue/,
 * écrans 03 à 05). La page Formation du franchisé, où mène le bouton abricot « Mon dossier de formation » :
 *   - les NOUVEAUTÉS : les formations continues reçues ces deux derniers mois, la plus récente d'abord — titre, catégorie,
 *     date, lien direct ; « nouveau » tant que le magasin ne l'a pas ouverte ;
 *   - le DOSSIER DE FORMATION : ses formations continues (sa version, adaptée par le consultant), statut, avancement,
 *     échéance ; une formation s'ouvre ici (étapes, points critiques, ce qu'il reste à faire) ;
 *   - le SUIVI DE L'ÉQUIPE : qui a lu, réussi le quiz, été vu faire (déclaré par le franchisé) ;
 *   - la PHOTO DU JOUR : pour un nouveau produit, une photo qualité par jour pendant 14 jours, relue par le consultant ;
 *   - le PROFESSEUR, relié au dossier : ses questions toutes prêtes viennent des formations du magasin ; il répond à
 *     partir d'elles (outils dossier_formation, formation_lire, panel/src/assistant_ia.php).
 *   Routes (formation/src/formation_continue.php) : GET …/formation/continue/magasin, …/magasin/formation,
 *   POST …/magasin/avancement, …/magasin/mise-en-place, …/magasin/photo, GET …/magasin/photo.
 *
 * v2 (22/11/2026, Sam : « tomber sur l'accueil de la formation, sans le rail, avec une méga search bar ») : la page
 * s'ouvre sur l'ACCUEIL — la méga-barre et l'accueil du module Formation (seformer.js, window.DashSeFormer) — le dossier
 * de formation (ci-dessus) reste à un clic, en haut à droite, avec ses quatre nombres.
 *
 * v3 (05/12/2026, Sam : « rajouter dans un onglet ou une icône qui donne les manuels à feuilleter » ; maquette
 * panel/docs/maquettes/formation-manuels/, B validée) : deux onglets de page — « Formation » (l'accueil et le dossier,
 * comme avant) et « MANUELS À FEUILLETER » : les manuels du catalogue (formation/public/formation/catalogue/), leur
 * couverture ; « Feuilleter » ouvre le manuel page par page, « PDF » sa version à imprimer, dans un autre onglet du
 * navigateur. Rien n'est lu pour les dessiner. Une formation ouverte n'a pas d'onglets (elle a son retour).
 *
 * `window.DashFormation.racine(shop, {apiBase, aller, professeur, fc, onglet, onOnglet})` rend l'élément du module, gardé d'un rendu à
 * l'autre ; `professeur(question)` ouvre l'assistant sur le Formateur, l'agent du manuel (le Professeur jusqu'au 04/12/2026 ; dashboard.js) ; `portrait` : son portrait ; `fc` : un dossier à ouvrir ;
 * `onglet` : 'formation' ou 'manuels' (?fo=manuels) ; `onOnglet(o)` : l'onglet choisi, pour l'adresse.
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const dfr = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) + '/' + String(s).slice(0, 4) : '—';
  const dm = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '';
  const CAT = { technique: 'tech', connaissance: 'conn', nouveau_produit: 'prod', nouvelle_technique: 'ntech' };
  const ST = { en_cours: 'brou', a_valider: 'aval', validee: 'val' };
  const PH = { conforme: ['ok', 'conforme'], a_refaire: ['ko', 'à refaire'], en_attente: ['att', 'envoyée, pas encore relue'], manquante: ['manq', 'pas de photo'], a_faire: ['faire', 'à faire aujourd’hui'], a_venir: ['venir', 'à venir'] };

  const st = { shop: null, api: '../api/cockpit', el: null, aller: null, prof: null, d: null, err: null, fc: null, f: null, fErr: null, occupe: false, flash: null, personne: '', q: '', vue: 'accueil', onglet: 'formation', surOnglet: null };

  /* --- lectures et écritures ------------------------------------------------------------------------------------ */
  const json = r => r.json().catch(() => ({})).then(j => (r.ok ? j : Promise.reject(new Error((j && j.error) || ('HTTP ' + r.status)))));
  const lire = (p, prm) => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(json);
  const ecrire = (p, corps) => fetch(st.api + p, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify(Object.assign({ shop: st.shop }, corps)) }).then(json);
  const photoUrl = id => st.api + '/formation/continue/magasin/photo?shop=' + encodeURIComponent(st.shop) + '&id=' + id;
  const etapePhoto = p => String(p).startsWith('u/') ? st.api + '/formation/sop/photo/' + encodeURIComponent(String(p).slice(2)) : '../formation/sop/photos/' + encodeURIComponent(String(p));
  function flash(ok, texte) { st.flash = { ok, texte }; rendre(); }
  function charger() { return lire('/formation/continue/magasin').then(d => { st.d = d; st.err = null; }).catch(e => { st.err = e.message; }).finally(rendre); }
  function ouvrir(id) {
    st.fc = id; st.f = null; st.fErr = null; st.flash = null; rendre(); window.scrollTo(0, 0);
    lire('/formation/continue/magasin/formation', { id }).then(f => { st.f = f; const n = (st.d && st.d.nouveautes || []).find(x => x.id === id); if (n) { n.nouveau = false; } })
      .catch(e => { st.fErr = e.message; }).finally(rendre);
    try { const u = new URL(location.href); u.searchParams.set('fc', id); history.replaceState(null, '', u.toString()); } catch (e) { /* adresse inchangée */ }
  }
  function fermer() {
    st.fc = null; st.f = null; st.flash = null; rendre(); charger();
    try { const u = new URL(location.href); u.searchParams.delete('fc'); history.replaceState(null, '', u.toString()); } catch (e) { /* adresse inchangée */ }
  }
  /** Une écriture sur la formation ouverte : la réponse rend le dossier à jour ; le contenu ne change pas. */
  function agir(p, corps, ok) {
    if (st.occupe) { return; }
    st.occupe = true; rendre();
    ecrire(p, Object.assign({ id: st.fc }, corps)).then(r => { if (st.f && r.dossier) { st.f = Object.assign({}, st.f, r.dossier, { contenu: st.f.contenu }); } if (ok) { flash(true, ok(r)); } })
      .catch(e => flash(false, e.message)).finally(() => { st.occupe = false; rendre(); });
  }
  function envoyerPhoto(fichier) {
    if (!fichier || st.occupe) { return; }
    if (fichier.size > 12 * 1048576) { return flash(false, 'Photo trop lourde : 12 Mo au plus.'); }
    const fd = new FormData(); fd.append('shop', st.shop); fd.append('id', st.fc); fd.append('photo', fichier, fichier.name || 'photo.jpg');
    st.occupe = true; rendre();
    fetch(st.api + '/formation/continue/magasin/photo', { method: 'POST', body: fd, credentials: 'same-origin' }).then(json)
      .then(r => { if (st.f && r.dossier) { st.f = Object.assign({}, st.f, r.dossier, { contenu: st.f.contenu }); } flash(true, 'Photo du jour envoyée : votre consultant la relit.'); })
      .catch(e => flash(false, 'La photo n’est pas partie : ' + e.message)).finally(() => { st.occupe = false; rendre(); });
  }

  /* Les icônes linéaires du design system (§7.12, §8.4) : la toque de la formation, une pièce (le document). */
  const svg = d => `<svg class="fs-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICO_FO = svg('M2 9l10-5 10 5-10 5zM6 11v5c0 1.5 2.7 3 6 3s6-1.5 6-3v-5M22 9v6');
  const ICO_DOC = svg('M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5');

  const ICO_LIVRE = svg('M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2zM22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z');

  /* --- les onglets de page et les manuels à feuilleter (v3, 05/12/2026) ---------------------------------------------
   * Les manuels sont ceux du catalogue : mêmes clés (#/m/<cle>), titres, couleurs de couverture et illustrations de
   * la marque que MANUELS et ILLUS de formation/public/formation/catalogue/catalogue.js (panel/bin/tests_formation_manuels.php
   * le vérifie : un manuel ajouté au catalogue s'ajoute ici). Pas de tranche sombre au bord de la couverture : pas de
   * bande sur le bord d'une vignette (docs/DESIGN_SYSTEM.md §2). */
  const CATALOGUE = '../formation/catalogue/';
  const MANUELS = [
    { cle: 'operatoire', couleur: '#8D1D2C', encre: 'var(--color-creme)', titre: 'Manuel opératoire', sous: 'Le pourquoi : les articles, partie par partie', illu: '../tablette/img/p/croissant.png' },
    { cle: 'standards', couleur: '#222222', encre: 'var(--color-creme)', titre: 'Standards (SOP)', sous: 'Le comment : les gestes, étape par étape', illu: '../tablette/img/p/bread-1.png' },
    { cle: 'checklists', couleur: '#78554B', encre: 'var(--color-creme)', titre: 'Checklists', sous: 'Le quand : ce qu’on contrôle, et à quel moment', illu: '../tablette/img/p/sweet-tart-small.png' },
    { cle: 'reseau', couleur: '#F2C9A0', encre: '#222222', titre: 'Manuel du réseau', sous: 'Le classeur : les domaines et les postes', illu: '../assets/img/newsletter/cake.png' },
    { cle: 'preouverture', couleur: '#EAE4DC', encre: '#222222', titre: 'Pré-ouverture', sous: 'Le compte à rebours : de J-90 à l’ouverture', illu: '../tablette/img/p/rolls.png' },
    { cle: 'fiches', couleur: 'var(--color-creme)', encre: '#8D1D2C', titre: 'Fiches techniques', sous: 'Les recettes : une fiche par produit', illu: '../tablette/img/p/sandwiches.png' },
    // L'équipe IA (05/12/2026) : pas d'illustration de la marque, quatre portraits d'agents comme sur sa couverture au
    // catalogue (robotsIa : un agent sur trois de la rangée, aux humeurs 2, 1, 2, 3), lus là où le dashboard lit ses agents.
    { cle: 'equipe-ia', couleur: '#F2C9A0', encre: '#8D1D2C', titre: 'L’équipe IA', sous: 'Qui fait quoi : ce que chaque agent mesure, propose et fait',
      robots: ['MET-23_controle-qualite_H2-content', 'MET-24_recruteur_H1-tres-content', 'MET-25_directeur-financier_H2-content', 'MET-30_acheteur_H3-neutre'] },
  ];
  const ROBOTS = '/trooper/metiers/trooper_M04-direction_';
  function onglets() {
    const o = (k, l) => `<button type="button" class="page-tabs__tab${st.onglet === k ? ' is-on' : ''}" data-fs-onglet="${k}"${st.onglet === k ? ' aria-current="page"' : ''}>${l}</button>`;
    return `<nav class="page-tabs fs-tabs" aria-label="Formations et suivi">${o('formation', 'Formation')}${o('manuels', ICO_LIVRE + 'Manuels à feuilleter')}</nav>`;
  }
  function manuels() {
    return `<div class="fs-man">${MANUELS.map(m => {
      const lien = CATALOGUE + '#/m/' + m.cle;
      return `<div class="fs-man-m"><a class="fs-man-c" href="${lien}" target="_blank" rel="noopener" style="background:${m.couleur};color:${m.encre}" aria-label="Feuilleter : ${esc(m.titre)}">
          <span class="n">Manuel</span>${m.robots ? `<span class="rob" aria-hidden="true">${m.robots.map(r => `<img src="${ROBOTS}${r}.svg" alt="">`).join('')}</span>`
            : `<span class="ill" aria-hidden="true" style="-webkit-mask-image:url(${m.illu});mask-image:url(${m.illu})"></span>`}
          <span class="bas"><span class="t">${esc(m.titre)}</span><span class="s">${esc(m.sous)}</span></span></a>
        <div class="fs-man-a"><a class="db-btn p" href="${lien}" target="_blank" rel="noopener">Feuilleter</a><a class="db-btn" href="${lien}/imprimer" target="_blank" rel="noopener" title="Imprimer ou enregistrer en PDF">PDF</a></div></div>`;
    }).join('')}</div>`;
  }
  function choisir(o) {
    st.onglet = o === 'manuels' ? 'manuels' : 'formation'; st.flash = null; rendre(); window.scrollTo(0, 0);
    if (st.surOnglet) { st.surOnglet(st.onglet); }
  }

  /* --- morceaux communs ------------------------------------------------------------------------------------------ */
  const tagCat = x => `<span class="fs-tag ${CAT[x.categorie] || ''}"><i></i>${esc(x.categorieLib)}</span>`;
  const statut = x => `<span class="fs-st ${x.retard ? 'ret' : (ST[x.statut] || 'brou')}">${esc(x.statutLib)}</span>`;
  const barre = pct => `<span class="fs-av"><span class="b"><i class="${pct >= 100 ? '' : 'o'}" style="width:${Math.max(0, Math.min(100, pct || 0))}%"></i></span><span>${pct == null ? '—' : pct + ' %'}</span></span>`;
  function professeur(questions) {
    if (!st.prof) { return ''; }
    return `<aside class="fs-carte fs-prof"><div class="fs-prof-t"><img src="${esc(st.portrait || 'avatars/professeur.svg')}" alt=""><div><b>Le Formateur</b><span>Il répond à partir de <b>votre dossier de formation</b> — vos formations continues, avec les adaptations faites pour votre magasin — et du Manuel opératoire.</span></div></div>
      <div class="fs-k">Questions toutes prêtes</div>${questions.map((q, i) => `<button type="button" class="fs-qp" data-fs-prof="${i}">${esc(q[0])}<small>${esc(q[1] || '')}</small></button>`).join('')}
      <div class="fs-q"><input class="db-sel" data-fs-q="1" value="${esc(st.q)}" placeholder="Posez votre question au Formateur…"><button type="button" class="db-btn" data-fs-prof="q">Demander</button></div>
      <p class="fs-n">Il ne voit que le dossier de votre magasin. Il cite la formation et l’étape qu’il a lues.</p></aside>`;
  }
  let questions = [];

  /* --- l'accueil (v2) : le dossier en quatre nombres, le Professeur, puis la méga-barre et l'accueil du module -------- */
  function accueil() {
    const R = (st.d && st.d.reperes) || {}, nv = ((st.d && st.d.nouveautes) || []).filter(n => n.nouveau).length;
    const k = (v, l, c) => `<span class="k${c ? ' ' + c : ''}"><b>${st.d ? v || 0 : '…'}</b><small>${l}</small></span>`;
    return `<div class="fs-acc-h"><button type="button" class="fs-mini" data-fs-vue="dossier"><span class="t">${ICO_FO}<b>Mon dossier de formation</b>${nv ? `<em class="fs-nv">${nv} nouveau${nv > 1 ? 'x' : ''}</em>` : ''}</span>
        ${k(R.enRetard, 'en retard', R.enRetard ? 'ret' : '')}${k(R.enCours, 'en cours')}${k(R.aValider, 'à valider')}${k(R.validees, 'validée' + ((R.validees || 0) > 1 ? 's' : ''))}<span class="o">Ouvrir ›</span></button>
        ${st.prof ? '<button type="button" class="db-btn fs-abr fs-prof-b" data-fs-prof="q">Demander au Formateur</button>' : ''}</div><div class="fs-sf"></div>`;
  }
  /** Une formation continue trouvée par la méga-barre : celle du dossier du magasin, s'il l'a (sinon le lecteur l'ouvre). */
  function formationContinue(code) {
    const x = ((st.d && st.d.dossiers) || []).find(d => d.code === code);
    if (!x) { return false; }
    st.vue = 'dossier'; ouvrir(x.id); return true;
  }

  /* --- le résumé et « À corriger » (27/11/2026, DESIGN_SYSTEM.md §7.13) ----------------------------------------------
   * Le résumé remplace la rangée des quatre repères : le nombre de formations du dossier, son état en mots, puis la
   * répartition (validées, à valider, en cours, en retard : la seule place de ces nombres). « À corriger » : ce que le
   * dossier dit déjà — une échéance passée, la photo du jour à faire (la règle de reperes.photoDuJour), une nouveauté pas
   * encore ouverte ; chaque bouton ouvre la formation (data-fs-ouvrir, le geste qui existe). Rien : une phrase verte. */
  function aCorriger(D) {
    const L = D.dossiers || [], A = [], vus = new Set();
    const pousse = (x, sig, txt) => { if (vus.has(x.id + sig)) { return; } vus.add(x.id + sig); A.push({ id: x.id, sig, titre: x.titre, txt }); };
    L.filter(x => x.retard).forEach(x => pousse(x, 'stop', 'échéance passée' + (x.echeance ? ' le ' + dm(x.echeance) : '')));
    L.filter(x => x.statut === 'en_cours' && x.photos && (x.photos.grille || []).some(g => g.etat === 'a_faire')).forEach(x => pousse(x, 'prize', 'photo du jour à faire'));
    (D.nouveautes || []).filter(n => n.nouveau).forEach(n => pousse(n, 'prize', 'nouvelle, pas encore ouverte'));
    return A;
  }
  function resume(D) {
    const R = D.reperes || {}, L = D.dossiers || [], A = aCorriger(D);
    const part = (n, mot, c) => n ? `<span class="fs-res-p"><i class="fs-pt ${c}"></i>${n} ${mot}</span>` : '';
    const etat = R.enRetard ? ['stop', 'en retard'] : ['green', 'à jour'];
    return `<section class="fs-res" role="region" aria-label="Mon dossier de formation en bref"><div class="fs-res-l1">
        <div class="fs-res-v"><span class="fs-res-n">${L.length}</span><span class="fs-res-et"><i class="fs-pt ${etat[0]}"></i>${etat[1]}</span></div>
        <div class="fs-res-q">${L.length > 1 ? 'formations continues' : 'formation continue'} dans votre dossier<span>la version adaptée pour votre magasin, à suivre avec l’équipe</span></div>
        <div class="fs-res-rep">${part(R.validees, R.validees > 1 ? 'validées' : 'validée', 'green')}${part(R.aValider, 'à valider chez votre consultant', 'prize')}${part(R.enCours, 'en cours', 'neutre')}${part(R.enRetard, 'en retard', 'stop')}</div></div>
      <div class="fs-res-l2">${A.length ? `<span class="fs-res-t">À corriger</span><span class="fs-res-l">${A.map(x => `<button type="button" class="btn btn--sm fs-res-b" data-fs-ouvrir="${x.id}" title="Ouvrir la formation"><i class="fs-pt ${x.sig}" aria-hidden="true"></i><span class="fs-res-j">${esc(x.titre)}</span>${esc(x.txt)}</button>`).join('')}</span>`
        : '<p class="fs-res-ok">Rien à corriger : votre dossier est à jour.</p>'}</div></section>`;
  }

  /* --- la page : Nouveautés, dossier, équipe ---------------------------------------------------------------------- */
  function page() {
    const D = st.d, L = D.dossiers || [];
    const nouv = (D.nouveautes || []).length ? `<section class="fs-nouv"><div class="fs-nouv-h"><b>Nouveautés</b><span>les nouvelles formations continues de votre magasin, la plus récente d’abord</span></div>
      <div class="fs-cartes">${D.nouveautes.map(n => `<button type="button" class="fs-nc" data-fs-ouvrir="${n.id}"><span class="fs-nc-b ${CAT[n.categorie] || ''}">${esc(n.categorieLib)}${n.nouveau ? '<em>NOUVEAU</em>' : ''}</span>
        <span class="fs-nc-c">${tagCat(n)}<b>${esc(n.titre)}</b><span class="d">reçue le ${esc(dfr(n.date))}${n.code ? ' · ' + esc(n.code) : ''}</span><span class="go">Ouvrir la formation →</span></span></button>`).join('')}</div></section>` : '';
    const ligne = x => `<button type="button" class="fs-l" data-fs-ouvrir="${x.id}"><span class="c"><b>${esc(x.titre)}${x.nouveau ? ' <em class="fs-nv">nouveau</em>' : ''}</b>
        <small>${tagCat(x)}${x.adapte ? ` <span class="fs-tag adapt">adaptée pour votre magasin${x.adaptation.par ? ' par ' + esc(x.adaptation.par) : ''}</span>` : ''}${x.photos.jours ? ' · photos ' + x.photos.conformes + '/' + x.photos.jours : ''}${x.validation ? ' · validée par ' + esc(x.validation.par) + ' le ' + esc(dfr(x.validation.le)) : ''}</small></span>
        <span class="s">${statut(x)}</span>${barre(x.avancement.pct)}<span class="e${x.retard ? ' ret' : ''}">${esc(x.echeance ? dm(x.echeance) : '—')}</span><span class="o">Ouvrir</span></button>`;
    const dossier = `<section class="fs-carte"><div class="fs-tete-c"><b>Mon dossier de formation</b><span>formation continue</span></div>
      <div class="fs-th"><span class="c">Formation</span><span class="s">Statut</span><span class="fs-av">Avancement</span><span class="e">Échéance</span><span class="o"></span></div>
      ${L.length ? L.map(ligne).join('') : '<div class="fs-vide">Aucune formation continue pour l’instant : elles arrivent ici dès que le réseau les diffuse.</div>'}</section>`;
    // Le suivi de l'équipe : une ligne par personne, une colonne par formation pas encore validée.
    const cols = L.filter(x => x.statut !== 'validee' && x.equipe.length);
    const pers = [...new Set(cols.flatMap(x => x.assignes))];
    const pt = (x, p) => { const e = x.equipe.find(q => q.personne === p); if (!e) { return '<i class="pt x" title="pas concerné"></i>'; } return `<i class="pt ${e.vu ? 'v' : (e.quiz ? 'q' : (e.lu ? 'l' : ''))}" title="${e.vu ? 'vu faire' : (e.quiz ? 'quiz réussi' : (e.lu ? 'lue' : 'pas commencé'))}"></i>`; };
    const equipe = cols.length ? `<section class="fs-carte fs-eq"><div class="fs-k">Le suivi de l’équipe <i><i class="pt v"></i> vu faire · <i class="pt q"></i> quiz · <i class="pt l"></i> lue · <i class="pt"></i> pas commencé</i></div>
      <table><tr><th></th>${cols.map(x => `<th title="${esc(x.titre)}">${esc(x.titre.length > 22 ? x.titre.slice(0, 21) + '…' : x.titre)}</th>`).join('')}</tr>
      ${pers.map(p => `<tr><td>${esc(p)}</td>${cols.map(x => `<td>${pt(x, p)}</td>`).join('')}</tr>`).join('')}</table></section>` : '';
    const coffre = st.aller ? `<button type="button" class="fs-coffre" data-fs-coffre="1">${ICO_DOC}<span><b>Mon document de formation</b> — l’archive de chaque formation validée (qui, quand, l’équipe, les photos), dans votre coffre-fort, onglet Formation</span><span class="go">Ouvrir →</span></button>` : '';
    // Les questions toutes prêtes du Professeur, tirées du dossier.
    const enCours = L.filter(x => x.statut === 'en_cours'), prod = L.find(x => x.categorie === 'nouveau_produit' && x.statut !== 'validee');
    questions = [['Qu’est-ce que je dois terminer en premier ?', 'd’après les échéances de mon dossier']];
    if (enCours[0]) { questions.push(['Résume-moi la formation « ' + enCours[0].titre + ' »', enCours[0].categorieLib]); }
    if (prod) { questions.push(['Quels allergènes et quels points critiques pour « ' + prod.titre + ' » ?', 'Nouveau produit']); }
    if (enCours[1] || enCours[0]) { const x = enCours[1] || enCours[0]; questions.push(['Prépare 3 questions pour vérifier l’équipe sur « ' + x.titre + ' »', x.categorieLib]); }
    return `<div class="fs-retour"><button type="button" class="db-btn" data-fs-vue="accueil">← Accueil de la formation</button><span>Mon dossier de formation : la formation continue de votre magasin</span></div>${resume(D)}${nouv}<div class="fs-lay"><div>${dossier}${equipe}${coffre}</div>${professeur(questions)}</div>`;
  }

  /* --- une formation : sa version, ce qu'il reste à faire --------------------------------------------------------- */
  function fiche() {
    const f = st.f;
    if (st.fErr) { return `<div class="db-err">La formation ne s’ouvre pas : ${esc(st.fErr)}</div><button type="button" class="db-btn" data-fs-fermer="1">← Mon dossier</button>`; }
    if (!f) { return '<div class="db-attente">Ouverture de la formation…</div>'; }
    const t = v => v && typeof v === 'object' ? (v.fr || v.nl || '') : String(v || '');
    const C = f.contenu || {};
    const etapes = (C.sections || []).map(s => `${(C.sections || []).length > 1 ? `<div class="fs-sec">${esc(t(s.titre))}</div>` : ''}${(s.etapes || []).map(e => `<div class="fs-et${e.critique ? ' crit' : ''}"><span class="n">${esc(e.numero)}</span><div class="x">${e.titre ? `<b>${esc(t(e.titre))}</b>` : ''}${esc(t(e.texte)).replace(/\n/g, '<br>')}${e.critique ? '<em>point critique</em>' : ''}${e.video ? `<a class="fs-lien" href="${esc(e.video)}" target="_blank" rel="noopener">▶ la vidéo</a>` : ''}</div>${e.photo ? `<img src="${esc(etapePhoto(e.photo))}" alt="" loading="lazy">` : ''}</div>`).join('')}`).join('');
    const crit = (C.points_critiques || []).length ? `<div class="fs-crit">${C.points_critiques.map(p => `<div><b>Point critique</b>${esc(t(p))}</div>`).join('')}</div>` : '';
    const adapt = f.adapte ? `<div class="fs-adapt">Adaptée pour votre magasin${f.adaptation.par ? ' par ' + esc(f.adaptation.par) : ''}${f.adaptation.le ? ' le ' + esc(dfr(f.adaptation.le)) : ''}${f.adaptation.note ? ' : « ' + esc(f.adaptation.note) + ' »' : ''}. C’est cette version que vous suivez.</div>` : '';
    const fini = f.statut === 'validee';
    // La photo du jour.
    const P = f.photos;
    const photos = P.jours ? `<div class="fs-bloc"><div class="fs-k">Photo qualité du produit <i>${P.conformes}/${P.jours} conformes${P.fin ? ' · jusqu’au ' + esc(dm(P.fin)) : ''}</i></div>
      <div class="fs-grille">${P.grille.map(g => `<span class="fs-j ${PH[g.etat][0]}" title="${esc(dfr(g.jour) + ' · ' + PH[g.etat][1] + (g.commentaire ? ' · « ' + g.commentaire + ' »' : ''))}">${g.photo ? `<img src="${esc(photoUrl(g.photo))}" alt="" loading="lazy">` : ''}<small>${esc(dm(g.jour))}</small></span>`).join('')}</div>
      ${P.grille.some(g => g.etat === 'a_refaire') ? `<p class="fs-n ko">${P.grille.filter(g => g.etat === 'a_refaire').map(g => esc(dm(g.jour)) + (g.commentaire ? ' : « ' + esc(g.commentaire) + ' »' : '')).join(' · ')} — à refaire.</p>` : ''}
      ${!fini ? `<label class="db-btn fs-photo${st.occupe ? ' occ' : ''}">${P.grille.some(g => g.etat === 'a_faire') ? 'Envoyer la photo du jour' : (P.grille.some(g => g.jour === new Date().toISOString().slice(0, 10) && g.etat !== 'conforme') ? 'Refaire la photo du jour' : 'Photo du jour envoyée')}<input type="file" accept="image/*" capture="environment" data-fs-photo="1" hidden${P.grille.some(g => g.jour === new Date().toISOString().slice(0, 10) && g.etat === 'conforme') ? ' disabled' : ''}></label>` : ''}
      <p class="fs-n">Une photo par jour, photo obligatoire ; un jour manqué ou une photo à refaire ajoute un jour.</p></div>` : '';
    // L'équipe et la mise en place.
    const eq = `<div class="fs-bloc"><div class="fs-k">Qui la suit <i>déclaré par vous</i></div>
      <div class="fs-pers fs-pers-h"><span></span><span>Lu</span><span>Quiz</span><span>Vu faire</span></div>
      ${f.equipe.map(p => `<div class="fs-pers"><span>${esc(p.personne)}</span>${['lu', 'quiz', 'vu'].map(k => `<label><input type="checkbox" data-fs-eq="${esc(p.personne)}" data-k="${k}"${p[k] ? ' checked' : ''}${fini ? ' disabled' : ''}></label>`).join('')}</div>`).join('') || '<p class="fs-n">Personne de nommé : ajoutez les personnes qui suivent la formation.</p>'}
      ${!fini ? `<div class="fs-q"><input class="db-sel" data-fs-personne="1" value="${esc(st.personne)}" placeholder="Ajouter une personne (prénom N.)"><button type="button" class="db-btn" data-fs-ajout="1">Ajouter</button></div>` : ''}
      <div class="fs-mep">${f.miseEnPlace ? `✓ Mise en place en magasin déclarée le ${esc(dfr(f.miseEnPlace.le))}${!fini ? ' <button type="button" class="fs-lien" data-fs-mep="0">annuler</button>' : ''}` : (!fini ? '<button type="button" class="db-btn" data-fs-mep="1">✓ Mise en place en magasin : c’est fait</button>' : '')}</div></div>`;
    const etat = fini ? `<div class="fs-ok">✓ Validée par ${esc(f.validation.par)} le ${esc(dfr(f.validation.le))} à ${esc(String(f.validation.le).slice(11, 16))}${f.validation.mot ? ' — « ' + esc(f.validation.mot) + ' »' : ''}. L’archive est dans votre coffre-fort, onglet Formation.</div>`
      : (f.statut === 'a_valider' ? '<div class="fs-att">Tout est fait : votre consultant relit et valide.</div>' : '');
    questions = [['Résume-moi cette formation en 5 lignes', f.titre], ['Quels sont les points critiques et pourquoi ?', f.titre], ['Prépare 3 questions pour vérifier l’équipe', f.titre]];
    if (f.categorie === 'nouveau_produit') { questions.push(['Quels allergènes mettre sur l’étiquette ?', f.titre]); }
    // Le titre part avec la question (le Professeur sait de quelle formation on parle) ; il n'est pas répété dessous.
    questions = questions.map(q => [q[0] + ' (« ' + f.titre + ' »)', '']);
    return `<div class="fs-fh"><button type="button" class="db-btn" data-fs-fermer="1">← Mon dossier</button><div><div class="fs-kk">${esc(f.code)} · ${esc(f.categorieLib)} · version ${esc(f.version)}</div><h2>${esc(f.titre)}</h2></div><span style="flex:1"></span>${statut(f)}${barre(f.avancement.pct)}</div>
      <div class="fs-lay"><section class="fs-carte fs-cont">${adapt}${t(C.objectif) ? `<p class="fs-obj">${esc(t(C.objectif))}</p>` : ''}${etapes || '<div class="fs-vide">Pas encore d’étape.</div>'}${crit}</section>
        <div class="fs-droite"><section class="fs-carte">${etat}${photos}${eq}${f.echeance ? `<p class="fs-n" style="padding:0 16px 12px">À terminer avant le ${esc(dfr(f.echeance))}.</p>` : ''}</section>${professeur(questions)}</div></div>`;
  }

  function rendre() {
    if (!st.el) { return; }
    const foc = document.activeElement && st.el.contains(document.activeElement) ? document.activeElement : null;
    const garde = foc && (foc.dataset.fsQ || foc.dataset.fsPersonne) ? [foc.dataset.fsQ ? 'fs-q' : 'fs-personne', foc.selectionStart] : null;
    let h = (st.fc ? '' : onglets()) + (st.flash ? `<div class="fs-flash ${st.flash.ok ? 'ok' : 'ko'}">${esc(st.flash.texte)}</div>` : '');
    if (st.fc) { h += fiche(); }
    else if (st.onglet === 'manuels') { h += manuels(); }
    else if (st.vue === 'accueil') { h += accueil(); }
    else if (st.err && !st.d) { h += `<div class="db-err">Le dossier de formation ne se lit pas : ${esc(st.err)}</div>`; }
    else if (!st.d) { h += '<div class="db-attente">Ouverture du dossier de formation…</div>'; }
    else { h += page(); }
    st.el.innerHTML = h;
    // La méga-barre et l'accueil du module : un élément gardé d'un rendu à l'autre (la recherche en cours ne se perd pas).
    const sf = st.el.querySelector('.fs-sf');
    if (sf) { sf.appendChild(window.DashSeFormer ? window.DashSeFormer.racine(st.shop, { apiBase: st.api, professeur: st.prof ? q => st.prof(q, 'libre') : null, formationContinue })
      : Object.assign(document.createElement('div'), { className: 'db-err', textContent: 'Le module de recherche de la formation n’a pas été chargé.' })); }
    brancher();
    if (garde) { const i = st.el.querySelector(garde[0] === 'fs-q' ? '[data-fs-q]' : '[data-fs-personne]'); if (i) { i.focus(); try { i.setSelectionRange(garde[1], garde[1]); } catch (e) { /* sans curseur */ } } }
  }
  function brancher() {
    const E = st.el, on = (sel, ev, fn) => E.querySelectorAll(sel).forEach(n => n.addEventListener(ev, fn));
    on('[data-fs-ouvrir]', 'click', e => ouvrir(+e.currentTarget.dataset.fsOuvrir));
    on('[data-fs-fermer]', 'click', fermer);
    on('[data-fs-onglet]', 'click', e => choisir(e.currentTarget.dataset.fsOnglet));
    on('[data-fs-vue]', 'click', e => { st.vue = e.currentTarget.dataset.fsVue; st.flash = null; rendre(); window.scrollTo(0, 0); });
    on('[data-fs-coffre]', 'click', () => { if (st.aller) { st.aller('coffre'); } });
    on('[data-fs-q]', 'input', e => { st.q = e.currentTarget.value; });
    on('[data-fs-q]', 'keydown', e => { if (e.key === 'Enter' && st.q.trim() && st.prof) { st.prof(st.q.trim(), 'libre'); st.q = ''; } });
    on('[data-fs-prof]', 'click', e => { const k = e.currentTarget.dataset.fsProf; if (!st.prof) { return; } if (k === 'q') { if (st.q.trim()) { st.prof(st.q.trim(), 'libre'); st.q = ''; } else { st.prof('', 'libre'); } } else if (questions[+k]) { st.prof(questions[+k][0], 'tuile'); } });
    on('[data-fs-personne]', 'input', e => { st.personne = e.currentTarget.value; });
    const ajouter = () => { const p = st.personne.trim(); if (!p) { return; } st.personne = ''; agir('/formation/continue/magasin/avancement', { personne: p }, () => p + ' suit la formation.'); };
    on('[data-fs-ajout]', 'click', ajouter);
    on('[data-fs-personne]', 'keydown', e => { if (e.key === 'Enter') { ajouter(); } });
    on('[data-fs-eq]', 'change', e => { const c = e.currentTarget; agir('/formation/continue/magasin/avancement', { personne: c.dataset.fsEq, [c.dataset.k]: c.checked }); });
    on('[data-fs-mep]', 'click', e => agir('/formation/continue/magasin/mise-en-place', { annuler: e.currentTarget.dataset.fsMep === '0' }, r => r.dossier && r.dossier.statut === 'a_valider' ? 'Tout est fait : votre consultant relit et valide.' : 'Noté.'));
    on('[data-fs-photo]', 'change', e => { const f = e.currentTarget.files && e.currentTarget.files[0]; if (f) { envoyerPhoto(f); } });
  }

  window.DashFormation = {
    racine(shop, o) {
      o = o || {};
      if (o.apiBase) { st.api = o.apiBase; }
      if (o.aller) { st.aller = o.aller; }
      if (o.professeur) { st.prof = o.professeur; }
      if (o.portrait) { st.portrait = o.portrait; }
      if (o.onOnglet) { st.surOnglet = o.onOnglet; }
      const ong = o.onglet === 'manuels' ? 'manuels' : (o.onglet === 'formation' ? 'formation' : st.onglet), change = ong !== st.onglet;
      st.onglet = ong;
      if (!st.el || String(st.shop) !== String(shop)) {
        st.shop = String(shop); st.el = document.createElement('div'); st.el.className = 'fs-racine';
        Object.assign(st, { d: null, err: null, fc: null, f: null, flash: null });
        rendre(); charger();
      } else if (change) { rendre(); }
      if (o.fc && +o.fc !== st.fc) { st.vue = 'dossier'; ouvrir(+o.fc); }
      return st.el;
    },
    relire() { if (!st.el) { return; } charger(); if (st.fc) { ouvrir(st.fc); } },
  };
})();
