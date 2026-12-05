/* Dashboard magasin › Commandes (24/11/2026 ; maquettes panel/docs/maquettes/commandes-tournees/, A et B retenues sur un
 * interrupteur abricot : « A et B on toggle (apricot) »).
 *
 * Les commandes du jour, par canal (webshop, comptoir, bureau), liées aux tournées et aux bureaux à livrer. Deux vues,
 * un interrupteur à l'Abricot de la marque :
 *   - LISTE : le bandeau des canaux, toutes les commandes de la journée avec un filet « Maintenant », la tournée et
 *     l'arrêt de chacune (ou le retrait au magasin), les filtres ; à droite, les tournées du jour et demain (les bureaux
 *     qui n'ont pas encore commandé, avant 16:00) ;
 *   - TOURNÉES : la journée en frise (chaque véhicule, le retrait au magasin, l'heure qu'il est), puis une colonne par
 *     tournée — ses arrêts dans l'ordre, ses bureaux sans commande — et une colonne pour le retrait au magasin ;
 *   - PRÉPARATION (03/12/2026, module 6 du transfert de TF Buddy) : le hub de préparation de TF Buddy, rendu par
 *     preparation.js (`window.DashPrepa`) pour le jour de la barre ; « Nouvelle commande », dans la barre, l'ouvre sur la
 *     saisie. Jour seulement ; pas au téléphone (preparation.css).
 * Un clic sur une commande l'ouvre : sa tournée se choisit parmi celles qui roulent ce jour-là, ou aucune.
 * Les tournées sont celles de TF Buddy (03/12/2026, Sam : « lire TF Buddy ») : lues avec leurs affectations, réglées dans
 * le rail › Livraison › Tournées (`aller('tournees', id)`) ; « Gérer les tournées » et « Modifier » y mènent. Plus de
 * tournée tenue ici.
 * Routes (panel/src/commandes_tournees.php) : GET /dashboard/commandes/jour, GET …/periode, POST …/affecter (→ TF Buddy).
 *
 * `window.DashCommandes.racine(shop, {apiBase, date, onCompte, aller, intention})` rend l'élément du module, gardé d'un rendu à l'autre
 * (`date` : le jour du dashboard, à la première ouverture ; `aller(vue, id)` : ouvrir une page du rail) ;
 * `relire()` relit la journée. `onCompte(n)` reçoit les commandes à préparer aujourd'hui (le compteur du rail) : celles
 * de la vue ouverte, Liste ou Préparation, comptées par la même règle.
 *
 * Un état, un calcul (03/12/2026, audit des doublons, point 5 ; panel/docs/maquettes/commandes-un-etat/) : la Liste lit
 * `client-orders`, la Préparation `franchise/dashboard` ; les deux reçoivent du serveur le même état, avec les mêmes mots
 * et la même couleur (`statut`, `etatTexte`, `ton`, `retard`, `aPreparer` : panel/src/commandes_etat.php). Pas de badge :
 * la couleur du texte dit l'état ; l'heure en rouge, l'heure du retrait passée. L'état ne se change que dans la
 * Préparation : la fenêtre d'une commande y mène (« Changer l'état dans la Préparation »).
 *
 * Refonte du 26/11/2026 (les quatre règles de Sam, style de panel/docs/maquettes/equipe-gestion/semaine-avant-apres/) :
 *   - en tête de chaque vue, un résumé en deux lignes : le chiffre clé, le montant, la répartition par canal (le seul
 *     endroit des nombres et montants par canal), ce qui reste à préparer ; puis « À corriger », un bouton par souci,
 *     qui mène au geste existant (la commande dans la liste, « Placer », la tournée, les bureaux de demain, le jour) ;
 *   - un chiffre, une seule place : plus de compteurs dans les filtres ni sur « Liste », plus de ligne de total quand
 *     elle redit le résumé ;
 *   - la tête des tableaux reste collée en haut au-dessus de 1366 px (commandes.css).
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const fE = n => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/\s/g, ' ') + ' €';
  const mn = t => { const m = /^(\d{1,2}):(\d{2})/.exec(String(t || '')); return m ? 60 * +m[1] + +m[2] : null; };
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const dt = s => new Date(s + 'T12:00:00');
  const plus = (s, n) => { const d = dt(s); d.setDate(d.getDate() + n); return ymd(d); };
  const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const long = s => { const d = dt(s); const j = JOURS[d.getDay()]; return j[0].toUpperCase() + j.slice(1) + ' ' + d.getDate() + ' ' + MOIS[d.getMonth()] + ' ' + d.getFullYear(); };
  const court = s => { const d = dt(s); return JOURS[d.getDay()].slice(0, 3) + '. ' + String(d.getDate()).padStart(2, '0') + '/' + String(d.getMonth() + 1).padStart(2, '0'); };
  const duree = m => m >= 60 ? Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0') : m + ' min';
  // Aujourd'hui à Bruxelles, pas à l'horloge du poste : une tablette mal réglée ne change pas le jour (05/12/2026, audit complet, part 1, A8).
  const AUJ = () => { try { return new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Brussels' }); } catch (e) { return ymd(new Date()); } };
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICO = {
    liste: 'M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01',
    camion: 'M1 5h13v11H1zM14 9h4l4 4v3h-8M5.5 18.5a1.8 1.8 0 1 0 0-.01M17.5 18.5a1.8 1.8 0 1 0 0-.01',
    magasin: 'M3 9l1.5-5h15L21 9M3 9h18v11H3zM9 20v-6h6v6',
    horloge: 'M12 7v5l3 3M3 12a9 9 0 1 0 9-9 9 9 0 0 0-9 9',
    prep: 'M9 4h6v3H9zM7 5.5H5v15h14v-15h-2M8.5 12l2 2 4-4M8.5 17h7',
    plus: 'M12 5v14M5 12h14',
    g: 'M15 18l-6-6 6-6', d: 'M9 18l6-6-6-6', x: 'M18 6L6 18M6 6l12 12',
  };
  // Les couleurs d'identification des canaux : celles de .pco (commandes.css), une seule source (28/11/2026).
  const CANAUX = { webshop: ['Webshop', 'var(--pco-web, #1B6FA8)'], comptoir: ['Comptoir', 'var(--pco-comp, #8D1D2C)'], bureau: ['Bureau', 'var(--pco-bur, #3f7a52)'] };

  const st = { shop: null, api: '../api/cockpit', el: null, onCompte: null, aller: null, date: null, vue: 'liste', canal: '', mode: '', q: '',
    periode: 'jour', D: null, P: null, err: null, lecture: false, mo: null, minuterie: null, vise: null };
  /* Le défilement doux, seulement si le système ne demande pas moins de mouvement. */
  const doux = () => (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');
  /* La période (24/11/2026, « faire une vue semaine et mois (en plus) ») : le jour, la semaine du lundi au dimanche, le mois. */
  const lundiDe = s => { const d = dt(s); d.setDate(d.getDate() - (d.getDay() + 6) % 7); return ymd(d); };
  const moisDe = s => s.slice(0, 8) + '01';
  const finMois = s => { const d = dt(moisDe(s)); return ymd(new Date(d.getFullYear(), d.getMonth() + 1, 0, 12)); };
  const moisPlus = (s, n) => { const d = dt(moisDe(s)); d.setMonth(d.getMonth() + n); return ymd(d).slice(0, 8) + '01'; };
  const bornes = () => st.periode === 'semaine' ? { du: lundiDe(st.date), au: plus(lundiDe(st.date), 6) } : { du: moisDe(st.date), au: finMois(st.date) };
  const isoSem = s => { const d = dt(s), j = (d.getDay() + 6) % 7; d.setDate(d.getDate() - j + 3); const a = new Date(d.getFullYear(), 0, 4, 12); return 1 + Math.round(((d - a) / 864e5 - 3 + (a.getDay() + 6) % 7) / 7); };
  const toutes = () => (st.periode === 'jour' ? st.D : st.P) ? (st.periode === 'jour' ? st.D : st.P).toutes : [];

  const json = r => r.json().catch(() => ({})).then(j => { if (!r.ok) { const e = new Error(j.error || ('erreur ' + r.status)); e.code = r.status; throw e; } return j; });
  // Le jeton TF Buddy du magasin (tfb-magasin.js, 25/11/2026), s'il est connecté : les livraisons du panel n'ont que lui.
  const tfb = () => window.DashTfb ? window.DashTfb.entetes(st.shop, st.api) : Promise.resolve({});
  const lire = (p, prm) => tfb().then(h => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(json);
  const envoyer = (m, p, corps) => tfb().then(h => fetch(st.api + p, { method: m, credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h),
    body: JSON.stringify(Object.assign({ shop: st.shop }, corps || {})) })).then(json);
  /* Les tournées se règlent dans Livraison › Tournées (le rail) : une tournée, ou la liste. */
  const versLivraison = id => { if (st.aller) { st.mo = null; st.aller('tournees', id || null); } };
  /* TF Buddy ne rend pas les tournées : le motif, et la connexion du compte du magasin si c'est elle qui manque. */
  function noteTf(D) {
    const T = D && D.tfb;
    if (!T || T.ok) { return ''; }
    const connecter = T.refus && window.DashTfb ? ' <button type="button" class="linklike" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>' : '';
    return `<div class="pco-err">Les tournées de TF Buddy ne se lisent pas : ${esc(T.motif || 'sans réponse')}. Les commandes restent visibles, sans tournée.${connecter}</div>`;
  }

  /* ── La lecture ─────────────────────────────────────────────────────────────────────────────────────────── */
  const prepa = () => st.vue === 'preparation' && !!window.DashPrepa;
  function charger() {
    // La préparation se lit elle-même (preparation.js), pour le jour de la barre.
    if (prepa()) { rendre(); return Promise.resolve(); }
    if (st.periode !== 'jour') { return chargerPeriode(); }
    const date = st.date; st.lecture = true; rendre();
    return lire('/dashboard/commandes/jour', { date }).then(D => {
      if (date !== st.date) { return; }
      st.D = D; st.err = null; st.lecture = false;
      if (st.onCompte && D.date === AUJ()) { st.onCompte(D.totaux ? D.totaux.aPreparer : 0); }
      rendre();
    }).catch(e => { if (date !== st.date) { return; } st.err = e.message; st.lecture = false; rendre(); });
  }
  function chargerPeriode() {
    const b = bornes(), cle = b.du + '|' + b.au; st.lecture = true; rendre();
    return lire('/dashboard/commandes/periode', b).then(P => {
      const n = bornes(); if (st.periode === 'jour' || n.du + '|' + n.au !== cle) { return; }
      st.P = P; st.err = null; st.lecture = false; rendre();
    }).catch(e => { const n = bornes(); if (st.periode === 'jour' || n.du + '|' + n.au !== cle) { return; } st.err = e.message; st.lecture = false; rendre(); });
  }
  const tourneeDe = id => st.D && st.D.tournees.find(t => t.id === id);
  const cmdDe = id => st.D && st.D.commandes.find(c => c.id === id);
  const maintenant = () => st.D && st.D.maintenant;

  /* ── Petits morceaux ────────────────────────────────────────────────────────────────────────────────────── */
  const canal = k => `<span class="pco-canal"><i class="pco-pt" style="background:${CANAUX[k][1]}"></i>${CANAUX[k][0]}</span>`;
  /** L'état, en texte coloré : les mots et la couleur de la Préparation (la règle commune du serveur). */
  const statut = c => `<span class="pco-etat${c.ton ? ' cai-' + esc(c.ton) : ''}">${esc(c.etatTexte || c.statut)}${c.statut === 'remise' && c.fait ? ' ' + c.fait : ''}</span>`;
  /** L'heure : en rouge quand l'heure du retrait est passée et la commande pas encore prête (comme dans la Préparation). */
  const heure = c => c.retard ? `<span class="cai-ko" title="l’heure du retrait est passée">${c.heure}</span>` : c.heure;
  /** La Préparation existe ici (pas au téléphone) : l'état s'y change. */
  const prepaOuverte = () => !!window.DashPrepa && !(window.matchMedia && window.matchMedia('(max-width: 700px)').matches);
  function livraison(c) {
    if (c.sansTournee) { return `<span class="pco-warn">${c.mode === 'hors' ? 'Hors de ses tournées' : 'Livraison sans tournée'}</span> <button type="button" class="linklike pco-acc" data-act="cmd" data-id="${c.id}">Placer</button>`; }
    if (!c.tournee) { return `<span class="pco-canal">${SVG(ICO.magasin)}Retrait au magasin</span>`; }
    const t = tourneeDe(c.tournee);
    return `<span class="pco-tchip" title="${esc(t ? t.nom : '')}">${SVG(ICO.camion)}<span class="n">${esc(t ? t.nom : 'Tournée')}</span><span class="a">· arrêt ${c.arret}</span></span>`;
  }
  function etatTournee(t) {
    const now = maintenant();
    if (t.etat === 'terminee') { return `<span class="pco-st-ok">Terminée</span>`; }
    if (t.etat === 'route') { return `<span class="pco-st-prep">En route</span>`; }
    if (t.etat === 'vide') { return `<span class="pco-st-neutre">Pas de commande</span>`; }
    const dans = now ? mn(t.depart) - mn(now) : null;
    const lib = dans != null && dans >= 0 ? 'Départ dans ' + duree(dans) : 'Départ ' + t.depart;
    return `<span class="${t.etat === 'prep' ? 'pco-st-prep' : 'pco-st-neutre'}">${lib}</span>`;
  }
  const PAS = { remise: 'fait', prete: 'pret', production: 'prep' };
  const rond = c => `<span class="pco-rond${PAS[c.statut] ? ' is-' + PAS[c.statut] : ''}">${c.arret}</span>`;
  const somme = L => L.reduce((a, c) => a + c.montant, 0);

  // « Liste » ne porte plus de compteur : le nombre de commandes est le chiffre clé du résumé, juste dessous.
  function bascule() {
    const J = st.periode === 'jour', D = J ? st.D : st.P, nT = D ? D.tournees.length : 0;
    return `<div class="pco-bascule" role="tablist" aria-label="Vue des commandes">
      <button type="button" role="tab" aria-selected="${st.vue === 'liste'}" class="${st.vue === 'liste' ? 'is-on' : ''}" data-act="vue" data-v="liste">${SVG(ICO.liste)}Liste</button>
      <button type="button" role="tab" aria-selected="${st.vue === 'tournees'}" class="${st.vue === 'tournees' ? 'is-on' : ''}" data-act="vue" data-v="tournees">${SVG(ICO.camion)}Tournées${D && !prepa() ? ` <em>${nT}</em>` : ''}</button>${window.DashPrepa ? `
      <button type="button" role="tab" aria-selected="${st.vue === 'preparation'}" class="${st.vue === 'preparation' ? 'is-on' : ''}" data-act="vue" data-v="preparation">${SVG(ICO.prep)}Préparation</button>` : ''}</div>`;
  }
  function barre() {
    const P = st.periode, A = AUJ(), now = maintenant();
    let lib, ici, nom;
    if (P === 'jour') { lib = long(st.date); ici = st.date === A; nom = ['Jour d’avant', 'Jour d’après', 'Aujourd’hui']; }
    else if (P === 'semaine') {
      const b = bornes(), d1 = dt(b.du), d2 = dt(b.au);
      lib = 'Semaine du ' + d1.getDate() + (d1.getMonth() !== d2.getMonth() ? ' ' + MOIS[d1.getMonth()] : '') + ' au ' + d2.getDate() + ' ' + MOIS[d2.getMonth()] + ' ' + d2.getFullYear();
      ici = b.du === lundiDe(A); nom = ['Semaine d’avant', 'Semaine d’après', 'Cette semaine'];
    } else { const d = dt(moisDe(st.date)); lib = MOIS[d.getMonth()][0].toUpperCase() + MOIS[d.getMonth()].slice(1) + ' ' + d.getFullYear(); ici = moisDe(st.date) === moisDe(A); nom = ['Mois d’avant', 'Mois d’après', 'Ce mois-ci']; }
    const per = (v, l) => `<button type="button" class="${P === v ? 'is-on' : ''}" data-act="per" data-v="${v}">${l}</button>`;
    return `<div class="pco-barre"><button type="button" class="btn btn--sm btn--icon" data-act="pas" data-pas="-1" aria-label="${nom[0]}">${SVG(ICO.g)}</button>
      <span class="pco-date">${lib}</span><button type="button" class="btn btn--sm btn--icon" data-act="pas" data-pas="1" aria-label="${nom[1]}">${SVG(ICO.d)}</button>
      ${ici ? (P === 'jour' ? `<span class="pco-ici">Aujourd’hui${now ? ' · ' + now : ''}</span>` : '') : `<button type="button" class="btn btn--sm" data-act="auj">${nom[2]}</button>`}
      <span class="pco-sp"></span>${prepa() ? '' : `<span class="seg pco-per">${per('jour', 'Jour')}${per('semaine', 'Semaine')}${per('mois', 'Mois')}</span>
      ${st.aller ? '<button type="button" class="btn btn--sm" data-act="gerer">Gérer les tournées</button>' : ''}`}${window.DashPrepa && !prepa() ? `<button type="button" class="btn btn--sm" data-act="nouvelle">${SVG(ICO.plus)}Nouvelle commande</button>` : ''}${bascule()}</div>`;
  }

  /* ── Le résumé et « À corriger » (26/11/2026) ───────────────────────────────────────────────────────────── */
  const K3 = ['webshop', 'comptoir', 'bureau'];
  const pl = (n, s, p) => n > 1 ? (p || s + 's') : s;
  /** La barre de répartition et sa légende : le seul endroit des nombres et montants par canal. `plus(k)` : une précision. */
  function repartition(T, plus) {
    const tot = T.total.ca || 0;
    return `<div class="pco-res-rep">${tot > 0 ? `<div class="pco-part" aria-hidden="true">${K3.filter(k => T[k].ca > 0).map(k => `<i style="width:${(100 * T[k].ca / tot).toFixed(1)}%;background:${CANAUX[k][1]}"></i>`).join('')}</div>` : ''}
      <div class="pco-res-leg">${K3.map(k => `<span><span class="pco-res-c"><i class="pco-pt" style="background:${CANAUX[k][1]}"></i>${CANAUX[k][0]} <em>${T[k].n}</em></span>
        <span class="pco-res-m">${fE(T[k].ca)}${tot > 0 ? ` · ${Math.round(100 * T[k].ca / tot)} %` : ''}${plus ? plus(k) : ''}</span></span>`).join('')}</div></div>`;
  }
  /** « À corriger » : des boutons .btn--sm (un point d'état ou un carré hachuré, suivi de mots), ou une phrase verte. */
  function corriger(L, ok, reste) {
    const ic = s => s.ic === 'pt' ? '<i class="pco-ic"></i>' : s.ic === 'trou' ? '<i class="pco-ic-trou"></i>' : '';
    return L.length ? `<div class="pco-corr"><span class="pco-corr-t">À corriger</span>${L.map(b => `<button type="button" class="btn btn--sm pco-corr-b" ${b.attrs} title="${esc(b.titre)}">
        ${b.lead ? `<span class="pco-corr-j">${b.lead}</span>` : ''}${b.segs.map(s => `<span class="pco-corr-s">${ic(s)}${s.txt}</span>`).join('')}</button>`).join('')}${reste ? `<span class="pco-compte">${reste}</span>` : ''}</div>`
      : `<p class="pco-ok">${ok}</p>`;
  }
  /** Ce que la journée affiche déjà comme souci : rien de calculé en plus. */
  function aCorrigerJour() {
    const D = st.D, now = maintenant(), L = [];
    // L'heure passée d'une commande pas encore prête (`retard`, la règle commune) et « pas retirée » : les mots de l'état.
    const retard = c => c.sansTournee ? '' : c.statut === 'nonretiree' ? 'pas retirée' : c.retard ? 'en retard, pas encore prête' : '';
    const R = D.commandes.filter(retard);
    if (R.length > 2) { const m = retard(R[0]); L.push({ attrs: `data-act="corr-cmd" data-id="${R[0].id}"`, titre: 'Voir la première dans la liste', lead: `${R.length} commandes`, segs: [{ ic: 'pt', txt: R.every(c => retard(c) === m) ? (m === 'pas retirée' ? 'pas retirées' : 'en retard, pas encore prêtes') : 'en retard ou pas retirées' }] }); }
    else { R.forEach(c => L.push({ attrs: `data-act="corr-cmd" data-id="${c.id}"`, titre: 'Voir la commande dans la liste', lead: `${c.heure} · ${esc(c.client.nom)}`, segs: [{ ic: 'pt', txt: retard(c) }] })); }
    // Une livraison dans aucune tournée : le bouton fait ce que fait « Placer ».
    const S = D.commandes.filter(c => c.sansTournee);
    if (S.length > 2) { L.push({ attrs: `data-act="cmd" data-id="${S[0].id}"`, titre: 'Placer la première', lead: `${S.length} livraisons`, segs: [{ ic: 'pt', txt: 'dans aucune tournée' }, { txt: 'à placer' }] }); }
    else { S.forEach(c => L.push({ attrs: `data-act="cmd" data-id="${c.id}"`, titre: 'Placer la commande dans une tournée', lead: `${c.heure} · ${esc(c.client.nom)}`, segs: [{ ic: 'pt', txt: c.mode === 'hors' ? 'hors de ses tournées' : 'livraison sans tournée' }, { txt: 'à placer' }] })); }
    // La prochaine tournée à partir aujourd'hui (Sam, 26/11/2026 : seulement elle), si toutes ses commandes ne sont pas prêtes.
    if (D.date === AUJ() && now) {
      D.tournees.filter(t => !['terminee', 'route', 'vide'].includes(t.etat) && mn(t.depart) >= mn(now))
        .sort((a, b) => mn(a.depart) - mn(b.depart)).slice(0, 1).forEach(t => {
        const dans = mn(t.depart) - mn(now), C = t.commandes.map(cmdDe).filter(Boolean), pretes = C.filter(c => c.statut === 'prete').length;
        if (!C.some(c => c.statut !== 'prete' && c.statut !== 'remise')) { return; }
        L.push({ attrs: `data-act="corr-tournee" data-id="${t.id}"`, titre: 'Ouvrir la tournée', lead: esc(t.nom), segs: [{ txt: 'départ dans ' + duree(dans) }, { ic: 'pt', txt: `${pretes} ${pl(pretes, 'prête')} sur ${C.length}` }] });
      });
    }
    // Demain : les bureaux qui n'ont pas encore commandé, tant que les commandes sont ouvertes.
    const M = D.demain;
    if (M && M.tournees.length && M.ouvert) {
      const non = M.tournees.flatMap(t => t.bureaux).filter(b => !b.commande).length;
      if (non) { L.push({ attrs: 'data-act="corr-demain"', titre: 'Voir les bureaux qui n’ont pas encore commandé', lead: 'Demain', segs: [{ ic: 'trou', txt: `${non} ${pl(non, 'bureau', 'bureaux')} n’${non > 1 ? 'ont' : 'a'} pas encore commandé` }, { txt: `commandes jusqu’à ${M.coupure}` }] }); }
    }
    return L;
  }
  function resumeJour() {
    const D = st.D, T = D.totaux;
    return `<div class="card pco-res"><div class="pco-res-l1">
        <div class="pco-res-v"><span class="pco-res-n">${T.total.n}</span><span class="pco-res-lib">${pl(T.total.n, 'commande')} du jour</span></div>
        <div class="pco-res-quoi">${fE(T.total.ca)}<span class="pco-res-sous">montant des commandes</span></div>
        ${repartition(T)}
        <div class="pco-res-prep">${D.date >= AUJ() ? `<span>${T.aPreparer} à préparer</span><span class="pco-res-sous">${T.livrer.n} à livrer · ${T.retirer.n} à retirer</span>`
          : `<span>${T.livrer.n} ${pl(T.livrer.n, 'livrée')}</span><span class="pco-res-sous">${T.retirer.n} ${pl(T.retirer.n, 'retirée')} au magasin</span>`}</div></div>
      <div class="pco-res-l2">${corriger(aCorrigerJour(), 'Rien à corriger ce jour.')}</div></div>`;
  }

  /** Les bureaux et les sites d'une commande, pour la recherche : ceux de son arrêt, ceux de son client sur les tournées du jour,
   *  ses bureaux possibles (05/12/2026, audit complet, part 1, A2). */
  const lieux = c => (((st.D && st.D.candidats) || {})[c.id] || []).map(k => k.nom)
    .concat(...((st.D && st.D.tournees) || []).map(t => (t.bureaux || []).filter(b => b.commande === c.id || (c.client.id && b.client === c.client.id)).map(b => b.nom + ' ' + (b.consigne || '')))).join(' ');

  /* ── La vue Liste (A) ───────────────────────────────────────────────────────────────────────────────────── */
  function vueListe() {
    const D = st.D;
    const q = st.q.trim().toLowerCase();
    const L = D.commandes.filter(c => (!st.canal || c.canal === st.canal)
      && (!st.mode || (st.mode === 'livrer' ? (c.tournee || c.sansTournee) : !(c.tournee || c.sansTournee)))
      && (!q || (c.client.nom + ' ' + c.note + ' ' + c.id + ' ' + lieux(c)).toLowerCase().includes(q)));
    const now = maintenant();
    let lignes = '', avant = true;
    for (const c of L) {
      if (now && avant && c.heure > now) { lignes += `<tr class="pco-now"><td colspan="6"><div>Maintenant · ${now}</div></td></tr>`; avant = false; }
      lignes += `<tr class="pco-ligne${c.statut === 'remise' ? ' is-passe' : ''}${c.sansTournee ? ' is-alerte' : ''}${st.vise === c.id ? ' is-vise' : ''}" data-act="cmd" data-id="${c.id}">
        <td>${heure(c)}</td><td>${canal(c.canal)}<span class="sub">n° ${c.id}</span></td>
        <td><span class="pco-nom">${esc(c.client.nom)}</span>${c.note ? `<span class="sub pco-note" title="${esc(c.note)}">${esc(c.note)}</span>` : ''}</td>
        <td>${livraison(c)}</td><td class="num">${fE(c.montant)}<span class="sub">${esc(c.paiement.lib)}</span></td><td>${statut(c)}</td></tr>`;
    }
    if (!L.length) { lignes = `<tr><td colspan="6" class="pco-vide">${D.commandes.length ? 'Aucune commande ne correspond à ces filtres.' : 'Aucune commande au panel pour ce jour.'}</td></tr>`; }
    // La ligne de total : seulement quand la liste est filtrée (sinon elle redit le chiffre clé du résumé).
    else if (L.length !== D.commandes.length) { lignes += `<tr class="pco-total"><td></td><td colspan="3">${L.length} ${pl(L.length, 'commande')}</td><td class="num">${fE(somme(L))}</td><td></td></tr>`; }
    // Les filtres sans compteur : les nombres par canal, à livrer et à retirer sont dans le résumé.
    const seg = (act, v, lib, coul) => `<button type="button" class="${(act === 'canal' ? st.canal : st.mode) === v ? 'is-on' : ''}" data-act="${act}" data-v="${v}">${coul ? `<i class="pco-pt" style="background:${coul}"></i>` : ''}${lib}</button>`;
    const table = `<section class="card pco-tab"><div class="toolbar pco-outils">
        <span class="seg">${seg('canal', '', 'Toutes')}${K3.map(k => seg('canal', k, CANAUX[k][0], CANAUX[k][1])).join('')}</span>
        <span class="seg">${seg('mode', '', 'Tout')}${seg('mode', 'livrer', 'À livrer')}${seg('mode', 'retirer', 'À retirer')}</span>
        <input type="search" id="pco-q" placeholder="Chercher un client, un bureau, un n°" value="${esc(st.q)}"></div>
      <div class="pco-scroll"><table class="pco-table"><thead><tr><th>Heure</th><th>Canal</th><th>Client ou bureau</th><th>Livraison</th><th class="num">Montant</th><th>Statut</th></tr></thead><tbody>${lignes}</tbody></table></div></section>`;
    return resumeJour() + `<div class="pco-grille">${table}<aside class="pco-volet">${voletTournees()}${carteDemain()}</aside></div>`;
  }
  function voletTournees() {
    const D = st.D;
    if (!D.tournees.length) {
      return `<div class="card pco-tcarte"><div class="pco-tnom">Aucune tournée ce jour</div><p class="pco-aide">Les tournées sont celles de TF Buddy : un départ, un livreur, des sites et leurs bureaux dans l’ordre de passage. Elles se règlent dans Livraison › Tournées.</p>
        ${st.aller ? '<button type="button" class="btn btn--sm" data-act="gerer">Ouvrir les tournées</button>' : ''}</div>`;
    }
    return `<h2 class="pco-h2">Tournées du jour</h2>` + D.tournees.map(t => {
      const C = t.commandes.map(cmdDe).filter(Boolean), pretes = C.filter(c => c.statut === 'prete').length;
      return `<div class="card pco-tcarte"><div class="pco-tnom">${esc(t.nom)}</div>
        <div class="pco-tmeta">${etatTournee(t)}<span>${t.depart} → ${t.retour}${t.livreur ? ' · ' + esc(t.livreur) : ''}</span></div>
        <div class="pco-arrets">${C.map(rond).join('')}${Array.from({ length: t.sansCommande }, () => '<span class="pco-rond is-vide">–</span>').join('')}
          <span class="pco-compte">${t.etat === 'terminee' ? 'tout est livré' : C.length ? `${pretes} prête${pretes > 1 ? 's' : ''} sur ${C.length}` : ''}${t.sansCommande ? ` · ${t.sansCommande} sans commande` : ''}</span></div>
        <div class="pco-tpied"><span>${C.length} arrêt${C.length > 1 ? 's' : ''} · ${fE(t.total.ca)}</span><button type="button" class="linklike" data-act="vue" data-v="tournees">Voir la tournée</button></div></div>`;
    }).join('');
  }
  function carteDemain() {
    const M = st.D.demain;
    if (!M || !M.tournees.length) { return ''; }
    const tous = M.tournees.flatMap(t => t.bureaux.map(b => Object.assign({ tournee: t.nom }, b)));
    const oui = tous.filter(b => b.commande).length, non = tous.filter(b => !b.commande);
    const now = maintenant(), reste = now ? mn(M.coupure) - mn(now) : null;
    return `<div class="card pco-demain"><h2 class="pco-h2">Demain · ${court(M.date)}</h2>
      <div class="pco-demain-l">${M.ouvert ? `Commandes jusqu’à ${M.coupure}${reste != null && reste > 0 ? ' · encore ' + duree(reste) : ''}` : `Commandes fermées depuis ${M.coupure}`}.
        ${oui} bureau${oui > 1 ? 'x' : ''} sur ${tous.length} ${oui > 1 ? 'ont' : 'a'} commandé.</div>
      ${non.length ? `<div class="pco-aide">Pas encore commandé :</div><ul class="pco-dliste">${non.map(b => `<li><span>${esc(b.nom)}</span><span class="sub">${esc(b.tournee)}</span></li>`).join('')}</ul>` : ''}</div>`;
  }

  /* ── La vue Tournées (B) ────────────────────────────────────────────────────────────────────────────────── */
  function vueTournees() {
    const D = st.D;
    const retraits = D.commandes.filter(c => !c.tournee && !c.sansTournee), sans = D.commandes.filter(c => c.sansTournee);
    const heures = D.commandes.map(c => mn(c.heure)).concat(D.tournees.flatMap(t => [mn(t.depart), mn(t.retour)])).filter(x => x != null);
    const H0 = Math.min(6, ...heures.map(x => Math.floor(x / 60))), H1 = Math.max(18, ...heures.map(x => Math.ceil(x / 60)));
    const x = m => (100 * (m - H0 * 60) / ((H1 - H0) * 60)).toFixed(2) + '%';
    const pistes = {};
    D.tournees.forEach(t => { const k = t.vehicule || t.livreur || t.nom; (pistes[k] = pistes[k] || []).push(t); });
    const bloc = t => `<button type="button" class="pco-fbloc is-${t.etat}" style="left:${x(mn(t.depart))};width:calc(${x(mn(t.retour))} - ${x(mn(t.depart))})" data-act="col" data-id="${t.id}" title="${esc(t.nom)} · ${t.depart} → ${t.retour}">${esc(t.nom)}</button>`;
    const piste = (lib, inner) => `<div class="pco-fl"><div class="pco-flib">${esc(lib)}</div><div class="pco-fp">${inner}</div></div>`;
    const pt = c => `<button type="button" class="pco-fpt${c.statut === 'remise' ? ' is-passe' : ''}${c.sansTournee ? ' is-sans' : ''}" style="left:${x(mn(c.heure))};background:${CANAUX[c.canal][1]}" data-act="cmd" data-id="${c.id}" title="${c.heure} · ${esc(c.client.nom)} · ${fE(c.montant)}"></button>`;
    const now = maintenant();
    const frise = `<div class="card pco-frise"><h2 class="pco-h2">La journée<small>${String(H0).padStart(2, '0')}:00 – ${H1}:00</small></h2>
      <div class="pco-faxe">${Array.from({ length: H1 - H0 + 1 }, (_, i) => `<span style="left:${(100 * i / (H1 - H0)).toFixed(2)}%">${String(H0 + i).padStart(2, '0')}:00</span>`).join('')}</div>
      <div class="pco-fcorps">${Object.keys(pistes).map(k => piste(k, pistes[k].map(bloc).join(''))).join('')}
        ${piste('Retrait au magasin', retraits.map(pt).join(''))}${sans.length ? piste('Sans tournée', sans.map(pt).join('')) : ''}
        ${now && mn(now) >= H0 * 60 && mn(now) <= H1 * 60 ? `<div class="pco-fnow" style="left:calc(var(--pco-lib) + (100% - var(--pco-lib)) * ${((mn(now) - H0 * 60) / ((H1 - H0) * 60)).toFixed(4)})"><span>${now}</span></div>` : ''}</div>
      <div class="pco-fleg">${Object.keys(CANAUX).map(k => `<span><i class="pco-pt" style="background:${CANAUX[k][1]}"></i>${CANAUX[k][0]}</span>`).join('')}<span><i class="pco-pt pco-pt-fait"></i>Terminée</span><span><i class="pco-pt pco-pt-prep"></i>En préparation, en route</span></div></div>`;
    // L'ancienne alerte « Une livraison n’est dans aucune tournée » est un bouton d'« À corriger », dans le résumé.

    const carte = c => { const t = tourneeDe(c.tournee), b = t && (t.bureaux.find(x => x.commande === c.id) || t.bureaux.find(x => x.client && x.client === c.client.id));
      return `<div class="pco-arret${c.statut === 'remise' ? ' is-passe' : ''}${st.vise === c.id ? ' is-vise' : ''}" data-act="cmd" data-id="${c.id}" role="button" tabindex="0">
        <div class="pco-a1">${rond(c)}<span class="pco-anom">${esc(c.client.nom)}</span><span class="pco-ah">${heure(c)}</span></div>
        ${b && b.consigne ? `<div class="pco-alieu">${esc(b.consigne)}</div>` : ''}
        <div class="pco-a2">${canal(c.canal)}<span class="pco-am">${fE(c.montant)}</span></div>
        ${c.note ? `<div class="pco-anote">${esc(c.note)}</div>` : ''}
        <div class="pco-a3">${statut(c)}<span class="pco-compte">${esc(c.paiement.lib)}</span></div></div>`; };
    const progres = C => `<div class="pco-prog">${C.map(c => `<i class="is-${PAS[c.statut] || 'afaire'}"></i>`).join('')}</div>`;
    const colonne = t => {
      const C = t.commandes.map(cmdDe).filter(Boolean), vides = t.bureaux.filter(b => b.commande == null && !(b.client && C.some(c => c.client.id === b.client)));
      return `<div class="card pco-col" id="pco-col-${t.id}"><div class="pco-coltete"><div class="pco-colnom"><span>${t.couleur ? `<i class="pco-tcoul" style="background:${esc(t.couleur)}"></i>` : ''}${esc(t.nom)}</span>${etatTournee(t)}</div>
        <div class="pco-colmeta">${SVG(ICO.horloge)}<span>${t.depart} → ${t.retour}${t.livreur ? ' · ' + esc(t.livreur) : ''}${t.vehicule ? ' · ' + esc(t.vehicule) : ''}</span></div>${C.length ? progres(C) : ''}</div>
        <div class="pco-colcorps">${C.map(carte).join('')}${vides.map(b => `<div class="pco-arret is-vide"><div class="pco-a1"><span class="pco-rond is-vide">–</span><span class="pco-anom">${esc(b.nom)}</span></div><div class="pco-alieu">Pas de commande ce jour</div></div>`).join('')}
          ${!C.length && !vides.length ? '<div class="pco-aide">Aucun bureau sur cette tournée.</div>' : ''}</div>
        <div class="pco-colpied"><span>${C.length} arrêt${C.length > 1 ? 's' : ''} · ${fE(t.total.ca)}</span>${st.aller ? `<button type="button" class="linklike" data-act="t-modifier" data-id="${t.id}">Voir la tournée</button>` : ''}</div></div>`;
    };
    const colRetrait = `<div class="card pco-col"><div class="pco-coltete"><div class="pco-colnom"><span>Retrait au magasin</span><span class="pco-st-neutre">${retraits.filter(c => c.statut !== 'remise').length} à venir</span></div>
      <div class="pco-colmeta">${SVG(ICO.magasin)}<span>${['comptoir', 'webshop', 'bureau'].map(k => CANAUX[k][0] + ' ' + retraits.filter(c => c.canal === k).length).join(' · ')}</span></div>${retraits.length ? progres(retraits) : ''}</div>
      <div class="pco-colcorps">${retraits.map(c => `<div class="pco-arret${c.statut === 'remise' ? ' is-passe' : ''}${st.vise === c.id ? ' is-vise' : ''}" data-act="cmd" data-id="${c.id}" role="button" tabindex="0">
        <div class="pco-a1">${canal(c.canal)}<span class="pco-ah">${heure(c)}</span></div><div class="pco-anom pco-anom-r">${esc(c.client.nom)}</div>
        ${c.note ? `<div class="pco-anote">${esc(c.note)}</div>` : ''}<div class="pco-a2 pco-a2-r"><span class="pco-compte">${esc(c.paiement.lib)}</span><span class="pco-am">${fE(c.montant)}</span></div>
        <div class="pco-a3 pco-a2-r">${statut(c)}</div></div>`).join('') || '<div class="pco-aide">Aucun retrait au magasin ce jour.</div>'}</div>
      <div class="pco-colpied"><span>${retraits.length} commande${retraits.length > 1 ? 's' : ''} · ${fE(somme(retraits))}</span></div></div>`;
    // Les livraisons sans tournée ont leur colonne, avec le bouton Placer (05/12/2026, audit complet, part 1, A3).
    const colSans = !sans.length ? '' : `<div class="card pco-col"><div class="pco-coltete"><div class="pco-colnom"><span>Sans tournée</span><span class="pco-warn">${sans.length} à placer</span></div>
      <div class="pco-colmeta">${SVG(ICO.camion)}<span>Des livraisons qu’aucune tournée ne prend encore</span></div></div>
      <div class="pco-colcorps">${sans.map(c => `<div class="pco-arret${c.statut === 'remise' ? ' is-passe' : ''}${st.vise === c.id ? ' is-vise' : ''}" data-act="cmd" data-id="${c.id}" role="button" tabindex="0">
        <div class="pco-a1">${canal(c.canal)}<span class="pco-ah">${heure(c)}</span></div><div class="pco-anom pco-anom-r">${esc(c.client.nom)}</div>
        ${c.note ? `<div class="pco-anote">${esc(c.note)}</div>` : ''}<div class="pco-a2 pco-a2-r"><span class="pco-compte">${esc(c.paiement.lib)}</span><span class="pco-am">${fE(c.montant)}</span></div>
        <div class="pco-a3 pco-a2-r">${statut(c)}<button type="button" class="linklike pco-acc" data-act="cmd" data-id="${c.id}">Placer</button></div></div>`).join('')}</div>
      <div class="pco-colpied"><span>${sans.length} commande${sans.length > 1 ? 's' : ''} · ${fE(somme(sans))}</span></div></div>`;
    const vide = !D.tournees.length && (!D.tfb || D.tfb.ok) ? `<div class="card pco-vide-t"><div class="pco-tnom">Aucune tournée ne roule le ${JOURS[dt(D.date).getDay()]}</div><p class="pco-aide">Les tournées sont celles de TF Buddy : leurs jours, leurs fermetures et leurs arrêts se règlent dans Livraison › Tournées.</p>${st.aller ? '<button type="button" class="btn btn--primary" data-act="gerer">Ouvrir les tournées</button>' : ''}</div>` : '';
    return resumeJour() + frise + vide + `<div class="pco-colonnes">${D.tournees.map(colonne).join('')}${colSans}${colRetrait}</div>`;
  }

  /* ── La semaine et le mois ───────────────────────────────────────────────────────────────────────────────── */
  /** L'écart à la période d'avant, en mots et en flèche (jamais par la couleur seule). */
  function ecart(c, a, lib) {
    if (!a) { return c ? `<span class="pco-compte">rien ${lib}</span>` : ''; }
    const p = Math.round(100 * (c - a) / a);
    return `<span class="${p > 0 ? 'pco-up' : p < 0 ? 'pco-down' : 'pco-compte'}">${p > 0 ? '▲ +' : p < 0 ? '▼ ' : '= '}${p} %</span> <span class="pco-compte">${lib}</span>`;
  }
  /** Le résumé de la semaine ou du mois : le chiffre clé et son écart, la répartition, les livraisons ; « À corriger » :
   * les jours qui ont une livraison à placer (le même signe que le tableau et le calendrier), qui ouvrent le jour. */
  function resumePeriode() {
    const P = st.P, T = P.totaux, A = P.avant, S = st.periode === 'semaine', lib = S ? 'face à la semaine d’avant' : 'face au mois d’avant';
    const J = P.jours.filter(j => j.sansTournee), MAX = 6;
    const L = J.slice(0, MAX).map(j => ({ attrs: `data-act="aller-jour" data-d="${j.date}"`, titre: 'Ouvrir ce jour', lead: court(j.date).replace(/^./, c => c.toUpperCase()),
      segs: [{ ic: 'pt', txt: `${j.sansTournee} ${pl(j.sansTournee, 'livraison')} à placer` }] }));
    return `<div class="card pco-res"><div class="pco-res-l1">
        <div class="pco-res-v"><span class="pco-res-n">${T.total.n}</span><span class="pco-res-lib">${pl(T.total.n, 'commande')} ${S ? 'de la semaine' : 'du mois'}</span></div>
        <div class="pco-res-quoi">${fE(T.total.ca)}<span class="pco-res-sous">${ecart(T.total.ca, A.total.ca, lib) || 'montant des commandes'}</span></div>
        ${repartition(T, k => A[k].ca ? `<span class="pco-res-e">${ecart(T[k].ca, A[k].ca, '')}</span>` : '')}
        <div class="pco-res-prep"><span>${T.livrer.n} ${pl(T.livrer.n, 'livraison')} · ${fE(T.livrer.ca)}</span><span class="pco-res-sous">${T.retirer.n} ${pl(T.retirer.n, 'retrait')} au magasin</span></div></div>
      <div class="pco-res-l2">${corriger(L, `Aucune livraison à placer ${S ? 'cette semaine' : 'ce mois-ci'}.`, J.length > MAX ? `et ${J.length - MAX} autres jours, signalés ${S ? 'dans le tableau' : 'dans le calendrier'}` : '')}</div></div>`;
  }
  const nca = (x, vide) => x && x.n ? `${x.n}<span class="sub">${fE(x.ca)}</span>` : `<span class="pco-tiret">${vide || '—'}</span>`;
  const barreCanaux = j => { const t = j.total.ca || 0; return t ? `<span class="pco-mini">${['webshop', 'comptoir', 'bureau'].filter(k => j[k].ca > 0).map(k => `<i style="width:${(100 * j[k].ca / t).toFixed(1)}%;background:${CANAUX[k][1]}"></i>`).join('')}</span>` : ''; };
  function vueSemaineListe() {
    const P = st.P, A = AUJ();
    const lignes = P.jours.map(j => `<tr class="pco-ligne${j.date === A ? ' is-auj' : ''}" data-act="aller-jour" data-d="${j.date}">
      <td>${court(j.date).replace(/^./, c => c.toUpperCase())}${j.date === A ? '<span class="sub">aujourd’hui</span>' : ''}</td>
      <td class="num">${nca(j.total)}</td>${['webshop', 'comptoir', 'bureau'].map(k => `<td class="num">${nca(j[k])}</td>`).join('')}
      <td class="num">${nca(j.livrer)}${j.sansTournee ? `<span class="pco-warn">${j.sansTournee} à placer</span>` : ''}</td><td class="num">${nca(j.retirer)}</td><td>${barreCanaux(j)}</td></tr>`).join('');
    // Pas de ligne « La semaine » : ses totaux sont ceux du résumé, juste au-dessus.
    return resumePeriode() + `<section class="card pco-tab"><div class="pco-scroll"><table class="pco-table pco-per-table"><thead><tr><th>Jour</th><th class="num">Commandes</th>
      ${['webshop', 'comptoir', 'bureau'].map(k => `<th class="num"><i class="pco-pt" style="background:${CANAUX[k][1]}"></i> ${CANAUX[k][0]}</th>`).join('')}<th class="num">Livraisons</th><th class="num">Au magasin</th><th>Canaux</th></tr></thead>
      <tbody>${lignes}</tbody></table></div>
      <p class="pco-aide pco-pied-aide">Un clic sur un jour ouvre ses commandes.</p></section>`;
  }
  function vueMoisListe() {
    const P = st.P, A = AUJ(), parD = {};
    P.jours.forEach(j => { parD[j.date] = j; });
    const debut = lundiDe(P.du), sem = [];
    for (let d = debut; d <= P.au; d = plus(d, 7)) { sem.push(Array.from({ length: 7 }, (_, i) => plus(d, i))); }
    const max = Math.max(1, ...P.jours.map(j => j.total.ca));
    const cellule = d => {
      const j = parD[d];
      if (!j) { return '<td class="pco-cal-hors"></td>'; }
      return `<td class="pco-cal-j${d === A ? ' is-auj' : ''}${j.total.n ? '' : ' is-vide'}" data-act="aller-jour" data-d="${d}">
        <div class="pco-cal-t"><span>${dt(d).getDate()}</span>${j.sansTournee ? `<span class="pco-warn">${j.sansTournee}</span>` : ''}</div>
        ${j.total.n ? `<div class="pco-cal-n">${j.total.n} commande${j.total.n > 1 ? 's' : ''}</div><div class="pco-cal-ca">${fE(j.total.ca)}</div>
        <span class="pco-mini" style="width:${Math.max(12, Math.round(100 * j.total.ca / max))}%">${['webshop', 'comptoir', 'bureau'].filter(k => j[k].ca > 0).map(k => `<i style="width:${(100 * j[k].ca / j.total.ca).toFixed(1)}%;background:${CANAUX[k][1]}"></i>`).join('')}</span>` : '<div class="pco-cal-n pco-tiret">—</div>'}</td>`;
    };
    const totSem = L => { const J = L.map(d => parD[d]).filter(Boolean); const n = J.reduce((a, j) => a + j.total.n, 0), ca = J.reduce((a, j) => a + j.total.ca, 0); return `<td class="pco-cal-s"><div class="pco-cal-t"><span>S${isoSem(L[0])}</span></div>${n ? `<div class="pco-cal-n">${n} cde${n > 1 ? 's' : ''}</div><div class="pco-cal-ca">${fE(ca)}</div>` : '<div class="pco-cal-n pco-tiret">—</div>'}</td>`; };
    return resumePeriode() + `<section class="card pco-cal"><table><thead><tr>${['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'].map(x => `<th>${x}</th>`).join('')}<th>Semaine</th></tr></thead>
      <tbody>${sem.map(L => `<tr>${L.map(cellule).join('')}${totSem(L)}</tr>`).join('')}</tbody></table>
      <p class="pco-aide pco-pied-aide">Un clic sur un jour ouvre ses commandes. La barre : le montant du jour face au plus gros du mois, partagé par canal.</p></section>`;
  }
  /** Les colonnes de la vue Tournées : les jours (semaine) ou les semaines (mois), chacune avec ses jours. */
  function colonnesPeriode() {
    const P = st.P;
    if (st.periode === 'semaine') { return P.jours.map(j => ({ cle: j.date, lib: court(j.date).replace(/^./, c => c.toUpperCase()), jours: [j.date], auj: j.date === AUJ() })); }
    const C = [];
    P.jours.forEach(j => { const k = 'S' + isoSem(j.date); let c = C.find(x => x.cle === k); if (!c) { c = { cle: k, jours: [] }; C.push(c); } c.jours.push(j.date); });
    C.forEach(c => { const a = dt(c.jours[0]), b = dt(c.jours[c.jours.length - 1]); c.lib = c.cle + '<span class="sub">' + (c.jours.length > 1 ? a.getDate() + '–' : '') + b.getDate() + '/' + String(b.getMonth() + 1).padStart(2, '0') + '</span>'; c.auj = c.jours.includes(AUJ()); });
    return C;
  }
  function vuePeriodeTournees() {
    const P = st.P, C = colonnesPeriode(), S = st.periode === 'semaine';
    const pT = P.tournees.map(t => {
      const cases = C.map(c => {
        const J = c.jours.filter(d => t.parJour[d]);
        if (!J.length) { return `<td class="num pco-nr" title="La tournée ne roule pas ${S ? 'ce jour' : 'cette semaine'}"><span class="pco-tiret">—</span></td>`; }
        const n = J.reduce((a, d) => a + t.parJour[d].n, 0), ca = J.reduce((a, d) => a + t.parJour[d].ca, 0), sv = J.reduce((a, d) => a + t.parJour[d].servis, 0);
        return `<td class="num${c.auj ? ' is-auj' : ''}"${S ? ` data-act="aller-jour" data-d="${c.jours[0]}"` : ''}>${n ? `${n} arrêt${n > 1 ? 's' : ''}<span class="sub">${fE(ca)}</span>${S && t.bureaux ? `<span class="sub">${sv}/${t.bureaux} bureaux</span>` : ''}` : '<span class="pco-tiret">0</span>'}</td>`;
      }).join('');
      const pm = t.total.n ? t.total.ca / t.total.n : 0;
      return `<tr><td>${esc(t.nom)}<span class="sub">${t.depart} → ${t.retour}${t.livreur ? ' · ' + esc(t.livreur) : ''} · ${t.roule} jour${t.roule > 1 ? 's' : ''}</span></td>${cases}
        <td class="num">${nca(t.total, '0')}</td><td class="num">${pm ? fE(pm) : '<span class="pco-tiret">—</span>'}</td><td class="num">${st.aller ? `<button type="button" class="linklike" data-act="t-modifier" data-id="${t.id}">Voir</button>` : ''}</td></tr>`;
    }).join('');
    const tabT = P.tournees.length ? `<section class="card pco-tab"><div class="pco-tete-tab"><h2 class="pco-h2">Les tournées<small>${S ? 'arrêts et montant, jour par jour' : 'arrêts et montant, semaine par semaine'}</small></h2></div>
      <div class="pco-scroll"><table class="pco-table pco-per-table"><thead><tr><th>Tournée</th>${C.map(c => `<th class="num${c.auj ? ' is-auj' : ''}">${c.lib}</th>`).join('')}<th class="num">Total</th><th class="num">Panier moyen</th><th></th></tr></thead><tbody>${pT}</tbody></table></div></section>`
      : P.tfb && !P.tfb.ok ? '' : `<div class="card pco-vide-t"><div class="pco-tnom">Pas encore de tournée</div><p class="pco-aide">Les tournées sont celles de TF Buddy, réglées dans Livraison › Tournées ; leurs commandes et leurs bureaux apparaissent ici, ${S ? 'jour par jour' : 'semaine par semaine'}.</p>${st.aller ? '<button type="button" class="btn btn--primary" data-act="gerer">Ouvrir les tournées</button>' : ''}</div>`;
    const nomT = id => { const t = P.tournees.find(x => x.id === id); return t ? t.nom : ''; };
    const roule = (b, d) => b.tournees.some(id => { const t = P.tournees.find(x => x.id === id); return t && t.parJour[d]; });
    const pB = P.bureaux.map(b => {
      const cases = C.map(c => {
        const n = c.jours.reduce((a, d) => a + (b.parJour[d] ? b.parJour[d].n : 0), 0), r = c.jours.some(d => roule(b, d));
        return `<td class="pco-bc${c.auj ? ' is-auj' : ''}"><i class="${n ? 'is-oui' : r ? 'is-non' : 'is-hors'}" title="${n ? n + ' commande' + (n > 1 ? 's' : '') : r ? 'pas de commande' : 'pas de tournée ce jour'}">${n || ''}</i></td>`;
      }).join('');
      const tn = b.tournees.map(nomT).filter(Boolean);
      return `<tr${b.total.n ? '' : ' class="is-passe"'}><td>${esc(b.nom)}<span class="sub">${tn.length ? esc(tn.join(' · ')) : 'commande par le canal bureau, sur aucune tournée'}</span></td>${cases}
        <td class="num">${nca(b.total, '0')}</td><td>${b.dernier ? court(b.dernier) : `<span class="pco-warn">Pas de commande ${S ? 'cette semaine' : 'ce mois'}</span>`}</td></tr>`;
    }).join('');
    const tabB = P.bureaux.length ? `<section class="card pco-tab" style="margin-top:14px"><div class="pco-tete-tab"><h2 class="pco-h2">Les bureaux à livrer<small>${P.bureaux.filter(b => b.total.n).length} sur ${P.bureaux.length} ont commandé</small></h2>
      <div class="pco-bleg"><span><i class="is-oui">2</i>commandes</span><span><i class="is-non"></i>sa tournée roule, pas de commande</span><span><i class="is-hors"></i>pas de tournée</span></div></div>
      <div class="pco-scroll"><table class="pco-table pco-per-table"><thead><tr><th>Bureau</th>${C.map(c => `<th class="pco-bc${c.auj ? ' is-auj' : ''}">${c.lib}</th>`).join('')}<th class="num">Commandes</th><th>Dernière</th></tr></thead><tbody>${pB}</tbody></table></div></section>` : '';
    return resumePeriode() + tabT + tabB;
  }

  /* ── La fenêtre d'une commande ───────────────────────────────────────────────────────────────────────────── */
  function fenetre(titre, corps, pied, large) {
    return `<div class="confirm pco-fen" data-act="fermer-fond"><div class="confirm__box card${large ? ' pco-fen-l' : ''}" role="dialog" aria-modal="true" aria-label="${esc(titre)}">
      <div class="pco-fen-tete"><h3>${titre}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>${corps}
      ${pied ? `<div class="confirm__actions">${pied}</div>` : ''}</div></div>`;
  }
  function fenCommande() {
    const c = cmdDe(st.mo.id);
    if (!c) { return ''; }
    const val = st.mo.aff != null ? String(st.mo.aff) : String(c.tournee || 0);
    const ligne = (k, v) => `<div class="pco-fic"><span class="k">${k}</span><span>${v}</span></div>`;
    // Le site de la tournée où la livrer (04/12/2026, audit A, gênant 5) : par défaut, celui de son bureau (TF Buddy le choisit) ;
    // sinon un arrêt de la tournée choisie, avec ses bureaux.
    const T = st.D.tournees.find(t => String(t.id) === val), S = [];
    if (T) { (T.bureaux || []).forEach(b => { if (!b.site) { return; } let x = S.find(y => y.id === b.site); if (!x) { x = { id: b.site, nom: b.bureau ? b.consigne : b.nom, bureaux: [] }; S.push(x); } if (b.bureau) { x.bureaux.push(b.nom); } }); }
    const site = String(st.mo.site || '0');
    // Les sites du client (ses arrêts dans les tournées du jour, ses bureaux possibles) en tête de liste, sous leur nom ; une ligne
    // grise quand la tournée choisie n'en dessert aucun. Le numéro reste celui de l'arrêt (05/12/2026, audit complet, part 1, A1).
    const aLui = new Set(((st.D.candidats || {})[c.id] || []).flatMap(k => k.sites || []));
    st.D.tournees.forEach(t => (t.bureaux || []).forEach(b => { if (b.site && c.client.id && b.client === c.client.id) { aLui.add(b.site); } }));
    S.forEach((x, i) => { x.n = i + 1; x.lui = aLui.has(x.id); });
    const opt = x => `<option value="${x.id}"${site === String(x.id) ? ' selected' : ''}>${x.n}. ${esc(x.nom || 'site ' + x.id)}${x.bureaux.length ? ' · ' + esc(x.bureaux.join(', ')) : ''}</option>`;
    const siens = S.filter(x => x.lui), autres = S.filter(x => !x.lui);
    const optSites = siens.length && autres.length ? `<optgroup label="Ses bureaux">${siens.map(opt).join('')}</optgroup><optgroup label="Les autres arrêts">${autres.map(opt).join('')}</optgroup>` : S.map(opt).join('');
    const hors = T && S.length && aLui.size && !siens.length ? '<p class="pco-aide pco-aff-hors">Cette tournée ne passe par aucun bureau de ce client.</p>' : '';
    // Chercher un site ou un bureau dans toutes les tournées du jour, et les bureaux possibles de la commande quand TF Buddy
    // en propose plusieurs (`office_candidates`) (04/12/2026, lot 4, audit A gênant 5) : un clic choisit la tournée et le site.
    const arrets = []; st.D.tournees.forEach(t => (t.bureaux || []).forEach(b => { if (b.site) { arrets.push({ t: t.id, tn: t.nom, s: b.site, nom: b.nom, lieu: b.consigne }); } }));
    const pq = String(st.mo.sq || '').trim().toLowerCase();
    const trouves = pq.length >= 2 ? arrets.filter(x => (x.nom + ' ' + x.lieu + ' ' + x.tn).toLowerCase().includes(pq)).slice(0, 8) : [];
    const cands = ((st.D.candidats || {})[c.id] || []).map(k => ({ k, a: arrets.find(x => (k.sites || []).includes(x.s)) }));
    const bouton = (x, lib) => `<button type="button" data-act="aff-site" data-v="${x.t}|${x.s}"${val === String(x.t) && site === String(x.s) ? ' class="is-on"' : ''}>${lib}</button>`;
    const candHtml = cands.length ? `<div class="pco-champ"><span>Ses bureaux possibles (TF Buddy ne choisit pas seul)</span><div class="pco-sugg">${cands.map(({ k, a }) => a ? bouton(a, esc(k.nom) + ' · ' + esc(a.tn)) : `<span class="pco-compte">${esc(k.nom)} : dans aucune tournée de ce jour</span>`).join('')}</div></div>` : '';
    const cherche = arrets.length > 6 ? `<label class="pco-champ"><span>Chercher un site ou un bureau</span><input type="search" class="input" id="pco-sq" value="${esc(st.mo.sq || '')}" placeholder="2 lettres au moins" autocomplete="off"></label>
      ${trouves.length ? `<div class="pco-sugg">${trouves.map(x => bouton(x, esc(x.nom) + (x.lieu && x.lieu !== x.nom ? ' · ' + esc(x.lieu) : '') + ' · ' + esc(x.tn))).join('')}</div>` : pq.length >= 2 ? '<p class="pco-aide">Aucun site ni bureau de ce nom dans les tournées du jour.</p>' : ''}` : '';
    const choix = `${candHtml}${cherche}<label class="pco-champ"><span>Sa tournée dans TF Buddy</span><select id="pco-aff">
      ${st.D.tournees.map(t => `<option value="${t.id}"${val === String(t.id) ? ' selected' : ''}>${esc(t.nom)} · ${t.depart}</option>`).join('')}
      <option value="0"${val === '0' ? ' selected' : ''}>Aucune tournée</option></select></label>
      ${S.length ? `<label class="pco-champ"><span>Le site où la livrer</span><select id="pco-site"><option value="0"${site === '0' ? ' selected' : ''}>Le site de son bureau (TF Buddy le choisit)</option>
      ${optSites}</select></label>${hors}` : ''}`;
    const corps = `${ligne('Client', esc(c.client.nom) + (c.client.pro ? ' <span class="pco-compte">· client pro</span>' : ''))}${ligne('Canal', canal(c.canal))}
      ${ligne('Montant', fE(c.montant) + ' <span class="pco-compte">· ' + esc(c.paiement.lib) + '</span>')}${ligne('État', statut(c) + (c.retard ? ' <span class="cai-ko">· l’heure du retrait est passée</span>' : ''))}${c.note ? ligne('Note', esc(c.note)) : ''}
      ${ligne('Livraison', c.sansTournee ? `<span class="pco-warn">${c.mode === 'hors' ? 'Hors de ses tournées : à placer' : 'Livraison sans tournée : à placer'}</span>` : livraison(c))}
      ${st.D.tournees.length ? choix : `<p class="pco-aide">Aucune tournée de TF Buddy ne roule ce jour${st.aller ? ' : elles se règlent dans Livraison › Tournées' : ''}.</p>`}
      ${prepaOuverte() ? `<p class="pco-aide">L’état se change dans la Préparation, avec l’état lu dans TF Buddy. <button type="button" class="linklike" data-act="vers-prepa" data-id="${c.id}">${['nouvelle', 'production', 'prete'].includes(c.statut) ? 'Changer l’état dans la Préparation' : 'Voir la commande dans la Préparation'}</button></p>` : ''}
      ${st.mo.err ? `<p class="error">${esc(st.mo.err)}</p>` : ''}`;
    return fenetre(`Commande n° ${c.id} · ${c.heure}`, corps, `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button>${st.D.tournees.length ? `<button type="button" class="btn btn--primary${st.mo.busy ? ' is-busy' : ''}" data-act="aff-ok"${st.mo.busy ? ' disabled aria-busy="true"' : ''}>${st.mo.busy ? 'Enregistrement…' : 'Enregistrer'}</button>` : ''}`);
  }
  /* ── Le rendu et les gestes ─────────────────────────────────────────────────────────────────────────────── */
  function rendre() {
    if (!st.el) { return; }
    const garde = document.activeElement && st.el.contains(document.activeElement) && document.activeElement.id === 'pco-q' ? document.activeElement.selectionStart : null;
    let corps;
    const J = st.periode === 'jour', b = J ? null : bornes();
    if (!J) {
      if (st.err && !st.P) { corps = `<div class="pco-err">Les commandes ne se lisent pas : ${esc(st.err)}</div>`; }
      else if (!st.P || st.P.du !== b.du || st.P.au !== b.au) { corps = '<div class="pco-attente">Lecture des commandes…</div>'; }
      else {
        corps = (st.P.panel ? '' : `<div class="pco-err">Les commandes du panel ne se lisent pas${st.P.motif ? ' : ' + esc(st.P.motif) : ''}. Les tournées restent visibles.</div>`) + noteTf(st.P)
          + (st.err ? `<div class="pco-err">${esc(st.err)}</div>` : '') + (st.vue === 'tournees' ? vuePeriodeTournees() : st.periode === 'mois' ? vueMoisListe() : vueSemaineListe());
      }
    }
    else if (st.err && !st.D) { corps = `<div class="pco-err">Les commandes ne se lisent pas : ${esc(st.err)}</div>`; }
    else if (!st.D || st.D.date !== st.date) { corps = '<div class="pco-attente">Lecture des commandes…</div>'; }
    else {
      corps = (st.D.panel ? '' : `<div class="pco-err">Les commandes du panel ne se lisent pas${st.D.motif ? ' : ' + esc(st.D.motif) : ''}. Les tournées restent visibles.</div>`) + noteTf(st.D)
        + (st.err ? `<div class="pco-err">${esc(st.err)}</div>` : '') + (st.vue === 'tournees' ? vueTournees() : vueListe());
    }
    if (prepa()) {
      // La préparation : la barre de Commandes, puis l'élément de preparation.js, gardé d'un rendu à l'autre.
      st.el.innerHTML = barre();
      st.el.appendChild(window.DashPrepa.racine(st.shop, { apiBase: st.api, date: st.date, onCompte: st.onCompte }));
      return;
    }
    const mo = !st.mo || !(J ? st.D : st.P) ? '' : st.mo.type === 'cmd' ? fenCommande() : '';
    st.el.innerHTML = barre() + corps + mo;
    if (garde != null) { const i = st.el.querySelector('#pco-q'); if (i) { i.focus(); i.setSelectionRange(garde, garde); } }
  }
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    // Ce qui se passe dans la préparation est à preparation.js (son élément écoute lui-même).
    if (prepa() && a.closest('.prp-module')) { return; }
    const act = a.dataset.act, id = a.dataset.id ? +a.dataset.id : null;
    if (act === 'fermer-fond') { if (ev.target === a) { st.mo = null; rendre(); } return; }
    ev.preventDefault();
    if (act !== 'corr-cmd') { st.vise = null; }
    if (act === 'fermer') { st.mo = null; rendre(); }
    else if (act === 'pas') { const n = +a.dataset.pas; st.date = st.periode === 'jour' ? plus(st.date, n) : st.periode === 'semaine' ? plus(st.date, 7 * n) : moisPlus(st.date, n); st.D = null; charger(); }
    else if (act === 'auj') { st.date = AUJ(); st.D = null; charger(); }
    else if (act === 'per') { st.periode = a.dataset.v; try { localStorage.setItem('pco-per:' + st.shop, st.periode); } catch (e) { /* sans mémoire */ } charger(); }
    else if (act === 'aller-jour') { st.date = a.dataset.d; st.periode = 'jour'; st.D = null; try { localStorage.setItem('pco-per:' + st.shop, 'jour'); } catch (e) { /* sans mémoire */ } charger(); window.scrollTo(0, 0); }
    else if (act === 'vue') { const avant = st.vue; vue(a.dataset.v); if (prepa()) { st.periode = 'jour'; } if (avant === 'preparation' && st.vue !== 'preparation') { st.D = null; charger(); } else { rendre(); } if (a.closest('.pco-tcarte')) { window.scrollTo(0, 0); } }
    else if (act === 'vers-prepa') {
      // L'état ne se change que dans la Préparation : la commande s'y ouvre, avec ses pas d'état.
      st.mo = null; vue('preparation'); st.periode = 'jour'; rendre(); window.DashPrepa.ouvrirCommande(id); window.scrollTo(0, 0);
    }
    else if (act === 'nouvelle') { vue('preparation'); st.periode = 'jour'; rendre(); window.DashPrepa.nouvelle(); }
    else if (act === 'canal') { st.canal = a.dataset.v; rendre(); }
    else if (act === 'mode') { st.mode = a.dataset.v; rendre(); }
    else if (act === 'col') { const c = st.el.querySelector('#pco-col-' + id); if (c) { c.scrollIntoView({ behavior: doux(), block: 'start' }); } }
    /* « À corriger » : chaque bouton mène au geste existant. */
    else if (act === 'corr-cmd') {
      // La commande, dans la vue ouverte (ligne de la liste ou carte d'un arrêt) ; masquée par un filtre : la liste entière.
      const sel = `.pco-ligne[data-id="${id}"], .pco-arret[data-id="${id}"]`;
      st.vise = id; rendre();
      let el = st.el.querySelector(sel);
      if (!el) { vue('liste'); st.canal = ''; st.mode = ''; st.q = ''; rendre(); el = st.el.querySelector(sel); }
      if (el) { el.scrollIntoView({ behavior: doux(), block: 'center' }); }
    }
    else if (act === 'corr-tournee') { vue('tournees'); rendre(); const c = st.el.querySelector('#pco-col-' + id); if (c) { c.scrollIntoView({ behavior: doux(), block: 'start' }); } }
    else if (act === 'corr-demain') { vue('liste'); rendre(); const c = st.el.querySelector('.pco-demain'); if (c) { c.scrollIntoView({ behavior: doux(), block: 'center' }); } }
    else if (act === 'cmd') { st.mo = { type: 'cmd', id }; rendre(); }
    else if (act === 'aff-site' && st.mo) { const [t, s] = String(a.dataset.v).split('|'); st.mo.aff = t; st.mo.site = s; rendre(); }
    else if (act === 'aff-ok') {
      // Un double clic n'envoie qu'une affectation : le second clic tombe sur le bouton occupé (05/12/2026, audit complet, part 1, B1).
      if (!st.mo || st.mo.busy) { return; }
      const c = cmdDe(st.mo.id), v = st.el.querySelector('#pco-aff').value, si = st.el.querySelector('#pco-site');
      st.mo.busy = true; rendre();
      envoyer('POST', '/dashboard/commandes/affecter', { commande: c.id, date: st.D.date, tournee: +v || 0, site: +v && si ? +si.value || 0 : 0 })
        .then(() => { st.mo = null; return charger(); }).catch(err => { if (st.mo) { st.mo.busy = false; st.mo.err = err.message; } rendre(); });
    }
    else if (act === 'gerer') { versLivraison(null); }
    else if (act === 't-modifier') { versLivraison(id); }
    else if (act === 'tfb-connecter') { window.DashTfb.ouvrir(st.shop, st.api, () => charger()); }
  }
  function vue(v) { st.vue = v; try { localStorage.setItem('pco-vue:' + st.shop, st.vue); } catch (e) { /* sans mémoire */ } }
  function saisie(ev) {
    const t = ev.target;
    if (prepa()) { return; }
    if (t.id === 'pco-q') { st.q = t.value; rendre(); }
    if (t.id === 'pco-aff' && st.mo) { st.mo.aff = t.value; st.mo.site = '0'; rendre(); }
    if (t.id === 'pco-site' && st.mo) { st.mo.site = t.value; }
    if (t.id === 'pco-sq' && st.mo) { st.mo.sq = t.value; const p = t.selectionStart; rendre(); const i = st.el.querySelector('#pco-sq'); if (i) { i.focus(); i.setSelectionRange(p, p); } }
  }
  function clavier(ev) {
    if ((ev.key === 'Enter' || ev.key === ' ') && ev.target.matches && ev.target.matches('.pco-arret[data-act]')) { geste(ev); }
  }
  // Échap ferme la fenêtre ouverte, où que soit le focus (écouté une fois, sur le document).
  document.addEventListener('keydown', ev => {
    if (ev.key === 'Escape' && st.mo && st.el && document.body.contains(st.el)) { st.mo = null; rendre(); }
  });

  window.DashCommandes = {
    racine(shop, o) {
      o = o || {};
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: null, err: null, mo: null, canal: '', mode: '', q: '', date: /^\d{4}-\d{2}-\d{2}$/.test(o.date || '') ? o.date : AUJ() });
        try { const v = localStorage.getItem('pco-vue:' + st.shop); st.vue = v === 'tournees' || (v === 'preparation' && window.DashPrepa && !(window.matchMedia && window.matchMedia('(max-width: 700px)').matches)) ? v : 'liste'; } catch (e) { st.vue = 'liste'; }
        try { const p = localStorage.getItem('pco-per:' + st.shop); st.periode = p === 'semaine' || p === 'mois' ? p : 'jour'; } catch (e) { st.periode = 'jour'; }
        if (st.vue === 'preparation') { st.periode = 'jour'; }
        st.el = document.createElement('div'); st.el.className = 'pco';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('keydown', clavier);
        st.api = o.apiBase || st.api; st.onCompte = o.onCompte || null; st.aller = o.aller || null;
        rendre(); charger();
        // La journée se relit toute seule toutes les deux minutes, tant que la page est ouverte sur aujourd'hui.
        clearInterval(st.minuterie);
        st.minuterie = setInterval(() => { if (st.el && document.body.contains(st.el) && !document.hidden && !st.mo && st.periode === 'jour' && st.date === AUJ() && !st.lecture) { if (prepa()) { if (!window.DashPrepa.occupe()) { window.DashPrepa.relire(); } } else { charger(); } } }, 120000);
      } else { st.onCompte = o.onCompte || st.onCompte; st.aller = o.aller || st.aller; rendre(); }
      // Depuis un agent de l'Assistant IA (05/12/2026) : la liste du jour, sous le filtre donné (« livrer »).
      if (o.intention && ['livrer', 'retirer'].includes(o.intention.mode)) {
        const auj = AUJ(), relire = st.date !== auj || st.periode !== 'jour';
        Object.assign(st, { vue: 'liste', periode: 'jour', date: auj, mode: o.intention.mode, canal: '', q: '' });
        if (relire) { charger(); } rendre();
      }
      return st.el;
    },
    relire() { if (st.el) { if (prepa()) { window.DashPrepa.relire(); } else { charger(); } } },
    /** Ouvrir un jour (preparation.js, après une commande créée pour un autre jour). */
    allerJour(d) { if (st.el && /^\d{4}-\d{2}-\d{2}$/.test(d)) { st.date = d; st.periode = 'jour'; st.D = null; charger(); } },
  };
})();
