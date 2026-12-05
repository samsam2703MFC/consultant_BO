/* Dashboard magasin › Achats (03/12/2026 ; maquette panel/docs/maquettes/achats/, validée par Sam : « 1 oui 2 oui 3 oui 4 oui,
 * code-le »). Le menu « Matières premières » du panel TF Buddy, en trois entrées du rail et un onglet :
 *   - MATIÈRES : Matières (par catégorie de stock : fournisseur, source, unité, prix unitaire HT, stock, recettes) · Tarifs
 *     (le prix en vigueur, depuis quand, ce qui change) · Fournisseurs (jours de livraison, délai, minimum, frais, contacts,
 *     tarif PDF) ;
 *   - COMMANDES FOURNISSEURS : En cours (et la réception ; la livraison libre, décision 3) · Nouvelle commande (sur une page,
 *     décision 1 ; ou gardée en demande d'achat) · Reçues (le détail, « réclamer ») · Demandes d'achat (commander, PDF,
 *     clôturer ; « Clôturer celles de plus d'un mois », décision 2) ;
 *   - STOCK ET INVENTAIRES : Stock (sous le minimum, à zéro, à corriger — les minimums de remplissage, défaut 5 —, tout ; le
 *     minimum par jour se règle d'ici) · Inventaire (saisir ou scanner, catégorie par catégorie, le résumé avant de valider)
 *     · Historique (le dernier s'annule). « Supprimer le stock » de TF Buddy reste hors du dashboard (décision 4) ;
 *   - RÉCLAMATIONS › HORS PRODUIT : le formulaire et les réclamations hors produit du magasin.
 * Au téléphone (défaut 8), seulement Inventaire et Réclamations. Tout se lit et s'écrit dans TF Buddy (panel/src/achats.php :
 * GET /dashboard/achats/…, POST /dashboard/achats/{action}), avec le compte du magasin connecté depuis le dashboard
 * (tfb-magasin.js). Sobre : pas de badge, la couleur du texte dit l'état (vert : bon ; ocre : à surveiller ; bordeaux : à
 * traiter ; bleu : en trop).
 *
 * Reprise de l'audit D (04/12/2026) : frais de port par tranches (`delivery-terms`), commande bloquée sous le minimum,
 * le suivi chez le fournisseur (transport, comparaison, documents, CMR), les commandes complémentaires, le prix du colis à la
 * réception et ce que TF Buddy en dit, la livraison libre ligne par ligne (fournisseur, date, unité, commentaire ; nouveau
 * fournisseur par sa TVA), Reçues filtrées par matière, l'inventaire comme le panel (non compté : 0 ; au scanner, une ligne
 * par code ; le dernier scanné se modifie), Hors produit (photos renvoyées). Une écriture sans réponse est « incertaine » :
 * l'écran relit et le dit, sans bouton pour la renvoyer.
 *
 * Lot 4, le confort (04/12/2026) : Matières filtrées par source (n°, SKU, allergènes sous le nom) ; Tarifs avec le prix
 * à l'unité et la TVA, et le changement de prix d'une notification (`intention.lot` : ancien, nouveau, variation, dès le ;
 * « J'ai pris connaissance ») ; les contacts d'un fournisseur ajoutés, modifiés, retirés (Fournisseurs, et la fenêtre
 * d'envoi par e-mail, qui montre le téléphone) ; Nouvelle commande sur 90 jours, 50 à 300 % des ventes, sans dépasser le
 * stock d'un fournisseur limité (« N colis disponibles »), un produit qu'il ne propose plus dit en ocre ; l'inventaire
 * saisi cherche une matière dans toutes les catégories et compte « + colis ».
 *
 * Audit fonctionnel du 04/12/2026 (6, « différent » et confort) : la livraison libre se confirme (les commandes créées, par
 * fournisseur et date) et son bouton suit la frappe ; le nouveau fournisseur libre a l'IBAN, le site et la main-d'œuvre du
 * panel ; « modifier le dernier inventaire » peut laisser le stock tel quel ; après un inventaire, le PDF s'ouvre et le
 * message dit le même « passent à 0 » que le résumé.
 *
 * `window.DashAchats.racine(shop, {apiBase, page, onglet, aller, onCompte, onOnglet, telephone, intention})` rend l'élément
 * du module, gardé d'un rendu à l'autre (`page` : matieres | cmdfour | stock | hors) ; `relire()` relit l'onglet ouvert.
 * `onCompte({cmdfour, stock})` : les commandes attendues à réceptionner et les minimums à corriger, les seuls nombres du rail.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ');
  const fE = (n, d) => n == null ? '—' : nf(n, d == null ? 2 : d) + ' €';
  const fQ = n => n == null ? '—' : (Math.abs(n - Math.round(n)) < 0.005 ? nf(Math.round(n)) : nf(n, 2));
  const fD = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) : '';
  const fDA = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4) : '—';
  const fH = s => s && s.length >= 16 ? s.slice(11, 16).replace(':', ' h ') : '';
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const AUJ = () => ymd(new Date());
  const maintenant = () => { const d = new Date(); return ymd(d) + 'T' + String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); };
  const JC = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
  const JISO = ['', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];
  const court = s => { if (!/^\d{4}-\d{2}-\d{2}/.test(String(s || ''))) { return '—'; } const d = new Date(s.slice(0, 10) + 'T12:00:00'); return JC[d.getDay()] + ' ' + fD(s); };
  const norm = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  // `ok` : la coche en icône, et plus en caractère (05/12/2026, audit complet, part 7, D3).
  const ICO = { x: 'M18 6L6 18M6 6l12 12', plus: 'M12 5v14M5 12h14', ok: 'M20 6L9 17l-5-5', cam: 'M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2zM12 17a4 4 0 1 0 0-8 4 4 0 0 0 0 8z' };
  const ONGLETS = {
    matieres: [['matieres', 'Matières'], ['tarifs', 'Tarifs'], ['fournisseurs', 'Fournisseurs'], ['appels', 'Appels d’offres']],
    cmdfour: [['cours', 'En cours'], ['nouvelle', 'Nouvelle commande'], ['recues', 'Reçues'], ['demandes', 'Demandes d’achat']],
    stock: [['stock', 'Stock'], ['inventaire', 'Inventaire'], ['historique', 'Historique']],
    hors: [['hors', 'Hors produit']],
  };
  const PAGES = Object.keys(ONGLETS);
  const JOURS_MAX = 90, VENTES = [50, 300];
  const PAS = 40;
  // NEW, FINALIZED, CANCELLED : en français aussi (05/12/2026, audit complet, part 7, B13).
  const PREP = { NEW: 'Nouvelle', ACCEPTED: 'Acceptée', CONFIRMED: 'Confirmée', IN_PREPARATION: 'En préparation', PREPARING: 'En préparation', PREPARED: 'Prête', SHIPPED: 'Expédiée', FINALIZED: 'Finalisée', REJECTED: 'Refusée', CANCELLED: 'Annulée', PENDING: 'Pas encore vue' };
  const ZX = '../assets/vendor/zxing/';

  const st = { shop: null, api: '../api/cockpit', el: null, page: 'matieres', onglet: 'matieres', aller: null, onCompte: null, onOnglet: null, tel: false,
    D: {}, err: {}, lit: {}, msg: null, busy: false, mo: null,
    q: '', four: '', ouv: {}, plus: {}, recettes: null, tarF: 0, tarVue: null, evo: null,
    rec: null, detail: null, nv: null, stF: 'sous', inv: null, hist: null, hp: null, matF: 0, nR: 50, suivi: null, src: '', lot: 0, lotF: 0, iq: '', ao: null, aoMots: '' };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { prefixePost: '/dashboard/achats/' });
  const { get, post } = C;
  const tfb = C.entetes;

  /** Lit une ressource (une fois ; `force` : relire). La clé range la réponse dans st.D. */
  function lire(cle, chemin, prm, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    return get(chemin, prm).then(d => { st.D[cle] = d; compter(); return d; })
      .catch(e => { st.err[cle] = e.message; delete st.D[cle]; })
      .finally(() => { delete st.lit[cle]; rendre(); });
  }
  const R = {
    matieres: f => lire('matieres', '/dashboard/achats/matieres', null, f),
    fournisseurs: f => lire('fournisseurs', '/dashboard/achats/fournisseurs', null, f),
    tarifs: (fid, f) => lire('tarifs|' + fid, '/dashboard/achats/tarifs', { fournisseur: fid }, f),
    lot: (id, f) => lire('lot|' + id, '/dashboard/achats/lot', { id }, f),
    commandes: f => lire('commandes', '/dashboard/achats/commandes', st.matF ? { matiere: st.matF } : null, f),
    execution: (id, f) => lire('execution|' + id, '/dashboard/achats/execution', { id }, f),
    unites: f => lire('unites', '/dashboard/achats/unites', null, f),
    commande: (id, f) => lire('commande|' + id, '/dashboard/achats/commande', { id }, f),
    livree: (id, f) => lire('livree|' + id, '/dashboard/achats/livree', { id }, f),
    appels: f => lire('appels', '/dashboard/achats/appels-offres', null, f),
    stock: f => lire('stock', '/dashboard/achats/stock', null, f),
    inventaires: f => lire('inventaires', '/dashboard/achats/inventaires', null, f),
    inventaire: (id, f) => lire('inventaire|' + id, '/dashboard/achats/inventaires', { id }, f),
    hors: f => Promise.all([lire('hors', '/dashboard/achats/hors-produit', null, f), lire('rc', '/fournisseurs/reclamations', { mois: 12 }, f)]),
    besoin: f => { const n = st.nv; if (!n || !n.f) { return Promise.resolve(); } return lire(cleBesoin(), '/dashboard/achats/besoin', Object.assign({ fournisseur: n.f, jours: n.jours, debut: n.debut, ventes: n.ventes }, n.demande ? { demande: n.demande } : {}), f); },
  };
  const cleBesoin = () => { const n = st.nv; return 'besoin|' + [n.f, n.jours, n.debut, n.ventes, n.demande || 0].join('|'); };

  /** Ce que l'onglet ouvert doit lire. */
  function charger(force) {
    const o = st.onglet;
    if (st.page === 'hors') { return R.hors(force); }
    if (o === 'matieres') { return R.matieres(force); }
    if (o === 'tarifs') {
      // Un changement de prix ouvert depuis sa notification : les tarifs de son fournisseur, une fois.
      return Promise.all([R.matieres(force), st.lot ? R.lot(st.lot, force) : null]).then(() => {
        const Lt = st.lot ? st.D['lot|' + st.lot] : null;
        if (Lt && Lt.ok && Lt.lot.idFournisseur && st.lotF !== st.lot) { st.lotF = st.lot; st.tarF = Lt.lot.idFournisseur; st.tarVue = null; }
        choisirTarF(); if (st.tarF) { return R.tarifs(st.tarF, force); }
      });
    }
    if (o === 'fournisseurs') { return R.fournisseurs(force); }
    if (o === 'appels') { return R.appels(force); }
    if (o === 'cours') { return Promise.all([R.commandes(force), st.rec ? R.commande(st.rec.id, force) : null, st.suivi ? R.execution(st.suivi, force) : null]); }
    if (o === 'recues' || o === 'demandes') { return Promise.all([R.commandes(force), st.detail && o === 'recues' ? R.livree(st.detail, force) : null]); }
    if (o === 'nouvelle') { nvInit(); return R.matieres(force).then(() => { nvFournisseurParDefaut(); return R.besoin(force); }); }
    if (o === 'stock' || o === 'inventaire') { return R.stock(force); }
    if (o === 'historique') { return Promise.all([R.inventaires(force), st.hist ? R.inventaire(st.hist, force) : null]); }
    return Promise.resolve();
  }
  /** Le rail : les commandes attendues aujourd'hui ou avant (à réceptionner), les minimums à corriger. */
  function compter() {
    if (!st.onCompte) { return; }
    const C = st.D.commandes, S = st.D.stock, n = {};
    if (C && C.ok) { n.cmdfour = C.enCours.filter(o => o.attendue && o.attendue <= AUJ()).length; }
    if (S && S.ok) { n.stock = S.compte.faux; }
    if (Object.keys(n).length) { st.onCompte(n); }
  }
  /** Une écriture : le message, puis ce qu'il faut relire. `apres` : ce qu'il faut faire si TF Buddy accepte. */
  function ecrire(action, corps, texte, apres) {
    st.busy = true; st.msg = null; if (st.mo) { st.mo.busy = true; st.mo.err = null; } rendre();
    return post(action, corps).then(d => {
      // Le message après ce qu'il faut faire : changer d'onglet efface le message d'avant.
      st.mo = null;
      if (apres) { apres(d); }
      const t = typeof texte === 'function' ? texte(d) : texte;
      st.msg = t && typeof t === 'object' ? t : { texte: t };
    }).catch(e => {
      // Sans réponse (TF Buddy, ou le cockpit lui-même) : l'écriture a pu passer. Rien ne se renvoie d'ici ; l'écran relit.
      if (!e.corps || e.corps.incertain) {
        st.mo = null; st.rec = null; st.nv = null; st.hp = null;
        st.msg = { err: e.corps && e.corps.error ? e.corps.error : 'Pas de réponse : issue incertaine, relisez avant de recommencer.', incertain: true };
        st.D = {}; charger(true); return;
      }
      if (st.mo) { st.mo.busy = false; st.mo.err = e.message; st.mo.corps = e.corps || null; } else { st.msg = { err: e.message, corps: e.corps || null }; }
      if (e.corps && e.corps.relire) { st.D = {}; charger(true); }
    }).finally(() => { st.busy = false; rendre(); });
  }
  // Les documents s'ouvrent dans l'aperçu commun (doc.js) : composés au gabarit des documents, l'original TF Buddy à côté.
  const pdf = (type, id, doc) => window.DashDoc.ouvrir({ url: st.api + '/dashboard/achats/document?' + new URLSearchParams(Object.assign({ shop: st.shop, type, id }, doc ? { doc } : {})).toString(), entetes: tfb,
    titre: { commande: 'Bon de commande', demande: 'Demande d’achat', inventaire: 'Inventaire', tarif: 'Tarif fournisseur', complement: 'Commande complémentaire', fournisseur: 'Document du fournisseur' }[type] || 'Document', original: true, err: m => { st.msg = { err: m }; rendre(); } });

  /* ── Les morceaux de page ───────────────────────────────────────────────────────────────────────────────────── */
  const carte = (h, cls) => `<section class="card table-card ach-carte${cls ? ' ' + cls : ''}"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="ach-res">${h}</p>`;
  const attente = t => C.attente(t, 'ach-vide');
  const stepper = (act, id, n, max) => `<span class="ach-qte"><button type="button" data-act="${act}" data-id="${esc(id)}" data-v="-1" aria-label="Un de moins"${n <= 0 ? ' disabled' : ''}>−</button><input type="number" min="0"${max != null ? ' max="' + max + '"' : ''} step="1" value="${n}" data-champ="${act}" data-id="${esc(id)}" aria-label="Quantité"><button type="button" data-act="${act}" data-id="${esc(id)}" data-v="1" aria-label="Un de plus"${max != null && n >= max ? ' disabled' : ''}>+</button></span>`;
  /** Une variation en texte : la hausse en bordeaux, la baisse en vert. */
  // Une variation de prix en %, comptée au serveur au prix à l'unité (achVariation : un colis qui change de taille n'est
  // pas une baisse ; audit fonctionnel du 04/12/2026, 6) ; sous 0,05 %, inchangé.
  const varPct = v => { if (v == null) { return ''; } const z = Math.abs(v) < 0.05; return `<span class="${z ? 'ach-faible' : v > 0 ? 'ach-ko' : 'ach-ok'}">${z ? '' : v > 0 ? '+' : '−'} ${nf(z ? 0 : Math.abs(v), 1)} %</span>`; };
  const ecartTxt = (e, zero) => e === 0 ? `<span class="ach-ok ach-coche" role="img" aria-label="sans écart">${SVG(ICO.ok)}</span>` : `<span class="${e < 0 ? (zero ? 'ach-ko' : 'ach-att') : 'ach-bleu'}">${e > 0 ? '+' : '−'} ${fQ(Math.abs(e))}</span>`;
  const magasinConnecte = C.connecte;
  function message() {
    if (!st.msg) { return ''; }
    return `<div class="ach-msg ${st.msg.err ? 'ach-ko' : st.msg.att ? 'ach-att' : 'ach-ok'}">${esc(st.msg.err || st.msg.texte)}${st.msg.corps && st.msg.corps.refus ? C.LIEN : ''}</div>`;
  }
  /** TF Buddy ne donne pas ce qu'il faut : pourquoi, et la connexion du compte du magasin si c'est elle qui manque. */
  function refus(D, err, quoi) {
    const texte = err || (D && (D.texte || D.motif)) || ('TF Buddy ne donne pas ' + quoi + '.');
    return C.refus(texte, (D && D.refus) || err, `
      <p class="ach-aide">Les commandes, les conditions des fournisseurs et toutes les écritures (commander, réceptionner, inventorier) passent par le compte TF Buddy du magasin (téléphone, PIN, code SMS), comme Vendre › Clients.</p>`, 'ach');
  }
  /** La donnée d'une clé, ou ce qu'il faut montrer à sa place (lecture, refus). */
  function pret(cle, quoi) {
    const D = st.D[cle];
    if (!D && !st.err[cle]) { return [null, attente('Lecture ' + quoi + ' dans TF Buddy…')]; }
    if (!D || !D.ok) { return [null, refus(D, st.err[cle], quoi)]; }
    return [D, null];
  }
  const sansMagasin = quoi => magasinConnecte() ? '' : `<p class="ach-aide ach-att">Pour ${quoi}, connectez le compte TF Buddy du magasin : TF Buddy l’inscrit au nom de la personne connectée. <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button></p>`;
  function tete(outils) {
    const L = ONGLETS[st.page];
    const tabs = st.page === 'hors' || (st.tel && st.page === 'stock') ? '' : `<nav class="page-tabs ach-tabs" aria-label="Onglets">${L.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === st.onglet ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}</button>`).join('')}</nav>`;
    return tabs || outils ? `<div class="ach-tete">${tabs || '<span class="ach-sp"></span>'}${outils ? `<div class="ach-outils">${outils}</div>` : ''}</div>` : '';
  }
  const recherche = ph => `<input class="input ach-q" type="search" id="ach-q" placeholder="${esc(ph)}" value="${esc(st.q)}" aria-label="${esc(ph)}">`;
  const trouve = (...v) => { const q = norm(st.q); return !q || v.some(x => norm(x).includes(q)); };
  /** Des lignes rangées par catégorie : les catégories se plient ; une recherche les ouvre toutes. */
  function parCategorie(L, cols, ligne, ouvertes) {
    const par = {}; L.forEach(x => { (par[x.cat] = par[x.cat] || []).push(x); });
    const cats = Object.keys(par).sort((a, b) => (a === 'Sans catégorie') - (b === 'Sans catégorie') || par[b].length - par[a].length || a.localeCompare(b));
    const ouv = c => st.q ? true : Object.prototype.hasOwnProperty.call(st.ouv, st.onglet + '|' + c) ? st.ouv[st.onglet + '|' + c] : cats.indexOf(c) < ouvertes;
    return cats.map(c => {
      const o = ouv(c), n = st.plus[st.onglet + '|' + c] || PAS, vus = par[c].slice(0, n);
      return `<tr class="ach-gr${o ? '' : ' ferme'}" data-act="cat" data-v="${esc(c)}"><td colspan="${cols}">${o ? '▾' : '▸'} ${esc(c)} <span>${par[c].length}</span></td></tr>`
        + (o ? vus.map(ligne).join('') + (par[c].length > n ? `<tr><td colspan="${cols}" class="ach-plus"><button type="button" class="linklike" data-act="plus" data-v="${esc(c)}">${par[c].length - n} de plus</button></td></tr>` : '') : '');
    }).join('');
  }

  /* ── Matières ───────────────────────────────────────────────────────────────────────────────────────────────── */
  const etatTxt = { ok: 'ach-ok', sous: 'ach-att', zero: 'ach-ko', negatif: 'ach-ko', faux: 'ach-ko' };
  // L'état du stock dit par un mot sous le chiffre, et plus par la seule couleur du chiffre (05/12/2026, audit complet, part 7, D1).
  const ETAT_MOT = { sous: 'sous le minimum', zero: 'à zéro', negatif: 'négatif', faux: 'minimum à corriger' };
  function pageMatieres() {
    const [D, x] = pret('matieres', 'des matières');
    const selSrc = `<select class="input ach-sel" data-champ="src" aria-label="Source"><option value="">Toutes les sources</option>${[['centrale', 'Centrale'], ['libre', 'Libre']].map(([k, l]) => `<option value="${k}"${st.src === k ? ' selected' : ''}>${l}</option>`).join('')}</select>`;
    // Un libellé qui tient dans le champ à 1440 (05/12/2026, audit complet, part 7, D8).
    const outils = recherche('Matière, n° ou SKU') + selFour(D ? D.fournisseurs : [], 'four', st.four, 'Tous les fournisseurs') + selSrc;
    if (!D) { return tete(outils) + x; }
    const L = D.matieres.filter(m => (!st.four || String(m.idFournisseur) === st.four) && (!st.src || m.source === st.src) && trouve(m.nom, m.sku, m.fournisseur, String(m.id)));
    const ligne = m => {
      const r = m.recettes || [], ouvre = st.recettes === m.id, A = m.allergenes || [];
      return `<tr><td>${esc(m.nom)}<span class="sub">n° ${m.id}${m.sku ? ' · SKU ' + esc(m.sku) : ''}</span>${A.length ? `<span class="sub">allergènes : ${A.map(esc).join(', ')}</span>` : ''}</td><td>${esc(m.fournisseur || '—')}</td><td>${m.source}</td><td>${esc(m.unite)}</td>
        <td class="num">${m.prix == null ? '—' : fE(m.prix, 4)}</td><td class="num">${m.stock == null ? '<span class="ach-faible">—</span>' : fQ(m.stock) + (ETAT_MOT[m.etat] ? `<span class="sub ${etatTxt[m.etat]}">${ETAT_MOT[m.etat]}</span>` : '')}</td>
        <td>${r.length ? `<button type="button" class="linklike" data-act="recettes" data-id="${m.id}">${r.length} ${pl(r.length, 'recette', 'recettes')}</button>` : '<span class="ach-faible">aucune recette</span>'}</td></tr>`
        + (ouvre ? `<tr class="ach-det"><td colspan="7">${r.map(esc).join(' · ')}</td></tr>` : '');
    };
    const nF = new Set(D.matieres.map(m => m.idFournisseur).filter(Boolean)).size;
    return tete(outils) + resume(`<b>${nf(D.matieres.length)} matières</b> chez ${nF} ${pl(nF, 'fournisseur', 'fournisseurs')}, rangées par catégorie de stock${st.q || st.four || st.src ? ` · ${nf(L.length)} ${pl(L.length, 'correspond', 'correspondent')}` : ''}. Le prix est le prix HT de l’emballage divisé par sa quantité.${D.stockLu ? '' : ' <span class="ach-att">Le stock ne se lit pas.</span>'}`)
      + (L.length ? carte(`<table><thead><tr><th>Matière</th><th>Fournisseur</th><th>Source</th><th>Unité</th><th class="num">Prix unitaire HT</th><th class="num">En stock</th><th></th></tr></thead><tbody>${parCategorie(L, 7, ligne, 2)}</tbody></table>`) : attente('Aucune matière ne correspond.'));
  }
  function selFour(F, champ, val, tous) {
    return `<select class="input ach-sel" data-champ="${champ}" aria-label="Fournisseur">${tous ? `<option value="">${esc(tous)}</option>` : ''}${(F || []).map(f => `<option value="${f.id}"${String(f.id) === String(val) ? ' selected' : ''}>${esc(f.nom)}</option>`).join('')}</select>`;
  }
  /** Le fournisseur des tarifs : celui qui livre le plus de matières du magasin. */
  function choisirTarF() {
    const D = st.D.matieres;
    if (st.tarF || !D || !D.ok) { return; }
    const n = {}; D.matieres.forEach(m => { if (m.idFournisseur) { n[m.idFournisseur] = (n[m.idFournisseur] || 0) + 1; } });
    const f = Object.keys(n).sort((a, b) => n[b] - n[a])[0] || (D.fournisseurs[0] && D.fournisseurs[0].id);
    st.tarF = f ? +f : 0;
  }
  function pageTarifs() {
    const M = st.D.matieres;
    const outils = recherche('Rechercher une matière ou un SKU') + selFour(M && M.ok ? M.fournisseurs : [], 'tarF', st.tarF, '');
    if (!st.tarF) { const [, x] = pret('matieres', 'des fournisseurs'); return tete(outils) + blocLot() + (x || attente('Aucun fournisseur.')); }
    const [D, x] = pret('tarifs|' + st.tarF, 'des tarifs');
    if (!D) { return tete(outils) + blocLot() + x; }
    const vue = st.tarVue || (D.avenir ? 'avenir' : 'tout');
    const L = D.produits.filter(p => (vue === 'tout' || p.avenir.length) && trouve(p.nom, p.sku));
    const hausses = D.produits.filter(p => p.avenir.length && p.variationAvenir >= 0.05).length;
    const ligne = p => {
      const a = p.avenir[0], o = st.evo === p.id, un = esc(p.unite || 'unité');
      // Le prix à l'unité (l'emballage divisé par sa taille, celle du prix en vigueur) et la variation d'avant, à l'unité, sous le prix.
      const u = p.actuel && p.actuel.unitaire != null ? fE(p.actuel.unitaire, 4) + ' / ' + un : '';
      const sous = [u, p.precedent && p.actuel ? varPct(p.variation) : ''].filter(Boolean).join(' · ');
      return `<tr><td>${esc(p.nom)}<span class="sub">SKU ${esc(p.sku)}</span></td><td>${p.colis ? fQ(p.colis) + ' ' + esc(p.unite) : '—'}${p.tva != null ? `<span class="sub">TVA ${nf(p.tva, p.tva % 1 ? 1 : 0)} %</span>` : ''}</td>
        <td class="num">${p.actuel ? fE(p.actuel.prix, 2) : '<span class="ach-faible">pas encore de prix</span>'}${sous ? `<span class="sub">${sous}</span>` : ''}</td><td>${p.actuel ? fDA(p.actuel.le) : '—'}</td>
        <td>${a ? `${varPct(p.variationAvenir)} le ${fDA(a.le)} : ${fE(a.prix, 2)}${a.colis != null && a.colis !== p.colis ? `<span class="sub">colis de ${fQ(a.colis)} ${un}</span>` : ''}${p.avenir.length > 1 ? `<span class="sub">puis ${p.avenir.length - 1} autre${p.avenir.length > 2 ? 's' : ''}</span>` : ''}` : '<span class="ach-faible">—</span>'}</td>
        <td>${p.histoire.length > 1 ? `<button type="button" class="linklike" data-act="evo" data-id="${esc(p.id)}">${o ? 'replier' : 'évolution'}</button>` : ''}</td></tr>`
        // L'historique : chaque prix avec la taille de son colis et son prix à l'unité, la variation comptée à l'unité.
        + (o ? `<tr class="ach-det"><td colspan="6"><table class="ach-mini"><thead><tr><th>Depuis le</th><th class="num">Emballage</th><th class="num">Prix HT de l’emballage</th><th class="num">Prix à l’unité</th><th class="num">Variation</th></tr></thead><tbody>${p.histoire.map((e, i) => `<tr><td>${fDA(e.le)}${e.le > AUJ() ? ' <span class="ach-att">à venir</span>' : ''}</td><td class="num">${e.colis != null ? fQ(e.colis) + ' ' + un : '—'}</td><td class="num">${fE(e.prix, 2)}</td><td class="num">${e.unitaire != null ? fE(e.unitaire, 4) + ' / ' + un : '—'}</td><td class="num">${i ? varPct(e.variation) : ''}</td></tr>`).join('')}</tbody></table></td></tr>` : '');
    };
    const seg = `<div class="seg ach-seg"><button type="button" class="${vue === 'avenir' ? 'is-on' : ''}" data-act="tarVue" data-v="avenir">À venir ${D.avenir}</button><button type="button" class="${vue === 'tout' ? 'is-on' : ''}" data-act="tarVue" data-v="tout">Tout ${D.produits.length}</button></div>`;
    return tete(seg + outils) + blocLot() + resume(`Le calendrier des prix du fournisseur : le prix en vigueur de chaque emballage, depuis quand, et ce qui change. ${D.avenir ? `<b>${D.avenir} ${pl(D.avenir, 'changement à venir', 'changements à venir')}</b>${hausses ? `, dont <span class="ach-ko">${hausses} ${pl(hausses, 'hausse', 'hausses')}</span>` : ''}.` : 'Aucun changement à venir.'} <button type="button" class="linklike" data-act="pdf" data-type="tarif" data-id="${st.tarF}">tarif PDF</button>`)
      + (L.length ? carte(`<table><thead><tr><th>Produit</th><th>Emballage</th><th class="num">Prix HT</th><th>Depuis</th><th>À venir</th><th></th></tr></thead><tbody>${L.map(ligne).join('')}</tbody></table>`) : attente(vue === 'avenir' ? 'Aucun changement à venir chez ce fournisseur.' : 'Aucun produit ne correspond.'));
  }
  /** Le changement de prix annoncé par une notification (le lot de TF Buddy) : chaque produit, l'ancien et le nouveau prix. */
  function blocLot() {
    if (!st.lot) { return ''; }
    const [D, x] = pret('lot|' + st.lot, 'du changement de prix');
    const fermer = '<button type="button" class="linklike" data-act="lot-fermer">fermer</button>';
    if (!D) { return `<section class="card ach-lot"><div class="ach-lot-tete"><div class="ach-lab">Changement de prix</div><span class="ach-sp"></span>${fermer}</div>${x}</section>`; }
    const L = D.lot, n = L.lignes.length;
    const pct = v => v == null ? '<span class="ach-faible">—</span>' : `<span class="${v > 0 ? 'ach-ko' : v < 0 ? 'ach-ok' : 'ach-faible'}">${v > 0 ? '+' : v < 0 ? '−' : ''} ${nf(Math.abs(v), 1)} %</span>`;
    const periode = L.du && L.au && L.du !== L.au ? `annoncés du ${fDA(L.du)} au ${fDA(L.au)}` : L.du ? `annoncés le ${fDA(L.du)}` : 'annoncés';
    return `<section class="card ach-lot"><div class="ach-lot-tete"><div class="ach-lab">Changement de prix · ${esc(nomFour(L.idFournisseur))}</div><span class="ach-sp"></span>${fermer}</div>
      <p class="ach-aide">${n} ${pl(n, 'produit', 'produits')}${L.hausses ? `, dont <span class="ach-ko">${L.hausses} ${pl(L.hausses, 'hausse', 'hausses')}</span>` : ''}${L.baisses ? `${L.hausses ? ' et' : ', dont'} <span class="ach-ok">${L.baisses} ${pl(L.baisses, 'baisse', 'baisses')}</span>` : ''}, ${periode}. Les prix sont ceux de l’emballage, hors TVA.</p>
      ${n ? `<div class="table-scroll"><table class="ach-mini"><thead><tr><th>Produit</th><th>Matière</th><th>Emballage</th><th class="num">Ancien HT</th><th class="num">Nouveau HT</th><th class="num">Variation</th><th>Dès le</th></tr></thead><tbody>${L.lignes.map(l => `<tr><td>${esc(l.produit || '—')}${l.sku ? `<span class="sub">SKU ${esc(l.sku)}</span>` : ''}</td><td>${l.matiere ? esc(l.matiere) : '<span class="ach-faible">aucune matière</span>'}</td><td>${l.colis ? fQ(l.colis) + ' ' + esc(l.unite) : '—'}</td>
        <td class="num">${l.ancien == null ? '<span class="ach-faible">nouveau</span>' : fE(l.ancien)}</td><td class="num">${fE(l.nouveau)}</td><td class="num">${pct(l.variation)}</td><td>${fDA(l.des)}</td></tr>`).join('')}</tbody></table></div>` : ''}
      <div class="ach-acts">${L.statut === 'read' ? `<span class="ach-faible">Pris connaissance${L.luLe ? ' le ' + fDA(L.luLe) + (fH(L.luLe) ? ' à ' + fH(L.luLe) : '') : ''}.</span>` : `<button type="button" class="btn btn--primary btn--sm${st.busy ? ' is-busy' : ''}" data-act="lot-lu"${st.busy ? ' disabled' : ''}>J’ai pris connaissance</button>${sansMagasin('prendre connaissance d’un changement de prix')}`}</div></section>`;
  }
  const joursTxt = J => J && J.length ? J.map(j => JISO[j]).join(' · ') : 'tous les jours';
  /** Les frais de port, tranche par tranche (`delivery-terms` : de, jusqu'à, frais) ; au-delà de la dernière : offerts. */
  const fraisTxt = c => {
    if (!c || !c.paliers || !c.paliers.length) { return '—'; }
    const T = c.paliers.map(p => (p.des && p.jusque != null ? fE(p.des, 0) + ' à ' + fE(p.jusque, 0) : p.jusque != null ? 'moins de ' + fE(p.jusque, 0) : p.des ? 'dès ' + fE(p.des, 0) : 'toujours') + ' : ' + (p.frais ? fE(p.frais, 2) : 'offerts'));
    const der = c.paliers[c.paliers.length - 1];
    return T.join(' · ') + (der.jusque != null ? ' · dès ' + fE(der.jusque, 0) + ' : offerts' : '');
  };
  function pageFournisseurs() {
    const [D, x] = pret('fournisseurs', 'des fournisseurs');
    if (!D) { return tete('') + x; }
    const ligne = f => {
      const c = f.conditions;
      return `<tr><td>${esc(f.nom)}${f.adresse ? `<span class="sub">${esc(f.adresse)}</span>` : ''}</td><td>${f.source}</td><td class="num">${f.matieres}</td>
        <td>${c ? esc(joursTxt(c.jours)) + (c.delai ? `<span class="sub">commande ${c.delai} h avant</span>` : '') : '<span class="ach-faible">—</span>'}</td>
        <td class="num">${c && c.minimum ? fE(c.minimum, 0) : '—'}</td><td>${esc(fraisTxt(c))}</td>
        <td>${f.contacts.length ? f.contacts.map(k => esc(k.nom || k.email)).join(', ') : f.source === 'libre' && !f.email ? '<span class="ach-ko">aucun contact</span>' : esc(f.email || '—')}<span class="sub"><button type="button" class="linklike" data-act="contacts" data-id="${f.id}">${f.contacts.length ? 'gérer les contacts' : '+ ajouter un contact'}</button></span></td>
        <td class="ach-act"><button type="button" class="linklike" data-act="pdf" data-type="tarif" data-id="${f.id}">tarif PDF</button></td></tr>`;
    };
    return tete('') + resume(`Les fournisseurs du magasin, leurs jours de livraison et leurs conditions. Un fournisseur libre reçoit la commande par e-mail : il lui faut un contact (nom, téléphone, e-mail).${D.conditionsLues ? '' : ' <span class="ach-att">Les conditions ne se lisent qu’avec le compte du magasin.</span>'}`)
      + carte(`<table><thead><tr><th>Fournisseur</th><th>Source</th><th class="num">Matières</th><th>Livraison</th><th class="num">Minimum</th><th>Frais de port</th><th>Contacts</th><th></th></tr></thead><tbody>${D.fournisseurs.map(ligne).join('')}</tbody></table>`);
  }

  /* ── Appels d'offres (04/12/2026) : une demande de prix aux fournisseurs, pour les matières libres ──────────────
   * Gardés au cockpit (panel/src/appels_offres.php). L'assistant ou ce champ prépare un brouillon ; rien ne part sans le
   * bouton « Envoyer », depuis la boîte mail du magasin : les réponses y reviennent. */
  const aoQte = l => l.quantite == null ? '' : String(l.quantite).replace('.', ',');
  function aoOuvrir(a) {
    st.ao = { id: a.id, statut: a.statut, objet: a.objet, message: a.message, repondreAvant: a.repondreAvant || '', lignes: a.lignes.map(l => Object.assign({}, l)),
      destinataires: a.destinataires.map(d => Object.assign({}, d)), nom: '', email: '', sur: false, touche: false };
  }
  const aoCorps = () => ({ id: st.ao.id, objet: st.ao.objet, message: st.ao.message, repondreAvant: st.ao.repondreAvant,
    lignes: st.ao.lignes.map(l => ({ id: l.id, quantite: l.quantite })), destinataires: st.ao.destinataires.map(d => ({ email: d.email, nom: d.nom, idFournisseur: d.idFournisseur || 0 })) });
  /** Après une écriture : la liste relue, et le brouillon rouvert sur ce que le serveur a gardé. */
  function aoApres(d) { delete st.D.appels; R.appels(true); if (d && d.appel) { aoOuvrir(d.appel); } }
  function pageAppels() {
    const [D, x] = pret('appels', 'des appels d’offres');
    if (!D) { return tete('') + x; }
    const boite = D.boite ? '' : ' <span class="ach-att">La boîte mail du magasin n’est pas reliée : rien ne peut partir tant qu’elle ne l’est pas (Boîte mail).</span>';
    if (st.ao) {
      const a = st.ao, brouillon = a.statut === 'brouillon', reste = a.destinataires.filter(d => !d.envoyeLe);
      const lignes = a.lignes.map((l, i) => `<tr><td>${esc(l.nom)}</td>
        <td class="num">${brouillon ? `<input class="ach-saisie" type="text" inputmode="decimal" data-champ="aoQ" data-id="${i}" value="${esc(aoQte(l))}" aria-label="Quantité par semaine"> ` : esc(aoQte(l) || '—') + ' '}<span class="ach-u">${esc(l.unite)}</span></td>
        <td class="ach-act">${brouillon && a.lignes.length > 1 ? `<button type="button" class="linklike" data-act="ao-ligne-x" data-id="${i}">retirer</button>` : ''}</td></tr>`).join('');
      const dest = a.destinataires.map((d, i) => `<tr><td>${esc(d.nom || '—')}</td><td>${esc(d.email)}</td>
        <td class="${d.envoyeLe ? 'ach-ok' : d.erreur ? 'ach-ko' : 'ach-faible'}">${d.envoyeLe ? 'envoyé le ' + fDA(d.envoyeLe) : d.erreur ? esc(d.erreur) : 'pas encore envoyé'}</td>
        <td class="ach-act">${!d.envoyeLe && a.statut !== 'clos' ? `<button type="button" class="linklike" data-act="ao-dest-x" data-id="${i}">retirer</button>` : ''}</td></tr>`).join('');
      const ajout = a.statut === 'clos' ? '' : `<div class="ach-acts ach-ao-ajout"><input class="input" type="text" data-champ="aoNom" value="${esc(a.nom)}" placeholder="Fournisseur" aria-label="Nom du fournisseur">
        <input class="input" type="email" data-champ="aoEmail" value="${esc(a.email)}" placeholder="adresse e-mail" aria-label="Adresse e-mail du fournisseur"><button type="button" class="btn btn--sm" data-act="ao-dest-plus">Ajouter</button></div>`;
      const envoyer = a.statut === 'clos' ? '' : a.sur
        ? `<button type="button" class="linklike" data-act="ao-non">annuler</button><button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="ao-envoyer"${st.busy ? ' disabled' : ''}>Confirmer l’envoi à ${reste.length} ${pl(reste.length, 'fournisseur', 'fournisseurs')}</button>`
        : !reste.length && !brouillon ? ''
          : `<button type="button" class="btn btn--primary" data-act="ao-sur"${reste.length && a.lignes.length && D.boite && !st.busy ? '' : ' disabled'}>${reste.length ? `Envoyer à ${reste.length} ${pl(reste.length, 'fournisseur', 'fournisseurs')}` : 'Envoyer'}</button>`;
      return tete('') + `<button type="button" class="linklike ach-retour" data-act="ao-fermer">‹ Appels d’offres</button>`
        + resume(`Appel d’offres n° ${a.id} · <b>${brouillon ? 'brouillon' : a.statut === 'clos' ? 'clos' : 'envoyé'}</b>. Chaque fournisseur reçoit son propre e-mail, depuis la boîte du magasin ; sa réponse arrive dans Boîte mail.${boite}`)
        + carte(`<table><thead><tr><th>Matière</th><th class="num">Par semaine, environ</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`)
        + carte(`<table><thead><tr><th>Fournisseur</th><th>Adresse</th><th>Envoi</th><th></th></tr></thead><tbody>${dest || '<tr><td colspan="4" class="ach-faible">Aucun destinataire : ajoutez l’adresse d’un fournisseur.</td></tr>'}</tbody></table>`) + ajout
        + (brouillon ? `<div class="ach-ao-msg"><label class="ach-f"><span class="field-label">Objet</span><input class="input" type="text" data-champ="aoObjet" value="${esc(a.objet)}" maxlength="190"></label>
            <label class="ach-f"><span class="field-label">Réponse attendue avant le</span><input class="input ach-ao-date" type="date" data-champ="aoAvant" value="${esc(a.repondreAvant)}"></label>
            <label class="ach-f"><span class="field-label">Message</span><textarea class="input" rows="12" data-champ="aoMessage">${esc(a.message)}</textarea></label></div>`
          : `<pre class="ach-ao-lu">${esc(a.message)}</pre>`)
        + `<div class="ach-fin">${brouillon ? `<button type="button" class="linklike ach-ko" data-act="ao-supprimer">supprimer le brouillon</button>` : a.statut === 'envoye' ? `<button type="button" class="linklike" data-act="ao-clore">clore cet appel d’offres</button>` : ''}
          <span class="ach-sp"></span>${brouillon ? `<button type="button" class="btn btn--ghost" data-act="ao-enregistrer"${st.busy ? ' disabled' : ''}>Enregistrer</button>` : ''}${envoyer}</div>`;
    }
    const etat = a => a.statut === 'brouillon' ? '<span class="ach-att">brouillon, à relire</span>' : a.statut === 'clos' ? '<span class="ach-faible">clos</span>'
      : `<span class="ach-ok">envoyé le ${fDA(a.envoyeLe)} à ${a.envoyes}</span>`;
    const ligne = a => `<tr data-act="ao-ouvrir" data-id="${a.id}" class="ach-clic"><td class="num">${a.id}</td><td>${esc(a.lignes.map(l => l.nom).join(', '))}</td><td class="num">${a.destinataires.length}</td>
      <td>${etat(a)}</td><td>${a.repondreAvant ? fD(a.repondreAvant) : '—'}</td><td class="ach-act"><button type="button" class="linklike" data-act="ao-ouvrir" data-id="${a.id}">ouvrir</button></td></tr>`;
    const nouveau = `<div class="ach-acts ach-ao-nouveau"><input class="input" type="text" id="ach-ao-mots" data-champ="aoMots" value="${esc(st.aoMots)}" placeholder="Matières, séparées par une virgule : salade, tomates" aria-label="Matières à mettre en concurrence">
      <button type="button" class="btn btn--primary btn--sm${st.busy ? ' is-busy' : ''}" data-act="ao-preparer"${st.aoMots.trim() && !st.busy ? '' : ' disabled'}>Préparer un appel d’offres</button></div>`;
    return tete('') + resume(`Une demande de prix envoyée par e-mail à vos fournisseurs, pour vos matières libres. Les matières de la centrale n’y entrent pas : leur prix est négocié par le réseau.${boite}`)
      + nouveau
      + (D.appels.length ? carte(`<table><thead><tr><th class="num">N°</th><th>Matières</th><th class="num">Destinataires</th><th>État</th><th>Réponse avant le</th><th></th></tr></thead><tbody>${D.appels.map(ligne).join('')}</tbody></table>`)
        : '<p class="ach-vide">Aucun appel d’offres pour le moment.</p>');
  }

  /* ── Commandes fournisseurs ─────────────────────────────────────────────────────────────────────────────────── */
  /** Ce qu'en dit le fournisseur : averti ou non, accepté, modifié, en route. */
  function chezFour(o) {
    if (o.statut === 'IN_TRANSIT') { return ['En route', 'ach-ok']; }
    if (!o.integre && !o.email) { return ['Pas encore averti', 'ach-ko']; }
    const p = PREP[o.prep] || (o.prep ? o.prep.toLowerCase().replace(/_/g, ' ') : (o.integre ? 'Transmise' : 'Envoyée par e-mail le ' + fD(o.email)));
    return [p + (o.change ? ', lignes modifiées' : ''), o.change || o.prep === 'REJECTED' ? 'ach-att' : 'ach-ok'];
  }
  function pageCours() {
    if (st.rec) { return pageReception(); }
    const [D, x] = pret('commandes', 'des commandes');
    const outils = `<button type="button" class="btn btn--primary btn--sm" data-act="onglet" data-v="nouvelle">Nouvelle commande</button>`;
    if (!D) { return tete(outils) + x; }
    const L = D.enCours, tot = L.reduce((t, o) => t + (o.valeur || 0), 0);
    const ligne = o => {
      const [t, c] = chezFour(o), retard = o.attendue && o.attendue < AUJ();
      const ouv = st.suivi === o.id;
      return `<tr${ouv ? ' class="ach-ouv"' : ''}><td>${esc(o.fournisseur)}<span class="sub">${esc(o.cle)}</span></td><td>${fD(o.le)}</td><td class="${retard ? 'ach-ko' : ''}">${court(o.attendue)}</td><td class="${c}">${esc(t)}</td><td class="num">${fE(o.valeur)}</td>
        <td class="ach-act">${o.integre ? `<button type="button" class="linklike" data-act="suivi" data-id="${o.id}">${ouv ? 'replier' : 'suivi'}</button>` : ''}<button type="button" class="linklike" data-act="pdf" data-type="commande" data-id="${o.id}">PDF</button>${!o.integre && o.email ? `<button type="button" class="linklike" data-act="email" data-id="${o.id}">renvoyer l’e-mail</button>` : ''}${o.integre ? `<button type="button" class="linklike" data-act="archiver" data-id="${o.id}">archiver</button>` : ''}
        <button type="button" class="btn btn--sm${!o.integre && !o.email ? '' : ' btn--primary'}" data-act="${!o.integre && !o.email ? 'email' : 'receptionner'}" data-id="${o.id}">${!o.integre && !o.email ? 'Envoyer l’e-mail' : 'Réceptionner'}</button></td></tr>`
        + (ouv ? `<tr class="ach-det"><td colspan="6">${detailSuivi(o)}</td></tr>` : '');
    };
    const K = D.complements || [];
    const ligneK = k => `<tr><td>${esc(k.fournisseur || '—')}<span class="sub">${esc(k.cle || 'n° ' + k.id)}</span></td><td>${fD(k.le)}</td><td>${court(k.attendue)}</td>
      <td>${k.lignes.slice(0, 3).map(l => esc(l.nom) + (l.qte != null ? ' × ' + fQ(l.qte) : '')).join(' · ')}${k.lignes.length > 3 ? `<span class="sub">et ${k.lignes.length - 3} autre${k.lignes.length > 4 ? 's' : ''}</span>` : ''}</td><td class="num">${k.valeur ? fE(k.valeur) : '—'}</td>
      <td class="ach-act"><button type="button" class="linklike" data-act="pdf" data-type="complement" data-id="${k.id}">PDF</button><button type="button" class="linklike" data-act="k-archiver" data-id="${k.id}">archiver</button></td></tr>`;
    const complements = K.length ? `<div class="ach-lab">Commandes complémentaires du fournisseur · ${K.length}</div>` + carte(`<table><thead><tr><th>Fournisseur</th><th>Le</th><th>Attendue</th><th>Lignes</th><th class="num">Valeur HT</th><th></th></tr></thead><tbody>${K.map(ligneK).join('')}</tbody></table>`)
      : D.complementsLus === false ? '<p class="ach-pied ach-faible">Les commandes complémentaires du fournisseur ne se lisent qu’avec le compte du magasin.</p>' : '';
    return tete(outils) + resume(L.length ? `<b>${L.length} ${pl(L.length, 'commande en cours', 'commandes en cours')}</b> · ${fE(tot)} HT. Une commande à un fournisseur libre part par e-mail ; celle d’un fournisseur central lui est transmise.` : 'Aucune commande en cours.')
      + (L.length ? carte(`<table><thead><tr><th>Fournisseur</th><th>Commandée le</th><th>Livraison</th><th>Chez le fournisseur</th><th class="num">Valeur HT</th><th></th></tr></thead><tbody>${L.map(ligne).join('')}</tbody></table>`) : '')
      + complements
      + `<p class="ach-pied">Une livraison sans commande (un fournisseur libre, un achat au magasin) : <button type="button" class="linklike" data-act="libre">saisir une livraison libre</button>.</p>`;
  }
  /** Le suivi chez le fournisseur (`supplier-fulfillment`) : l'état, ce qui a changé, le transport, les documents. */
  function detailSuivi(o) {
    const [D, x] = pret('execution|' + o.id, 'du suivi chez le fournisseur');
    if (!D) { return x; }
    const E = D.execution;
    if (!E) { return '<p class="ach-aide">Le fournisseur n’a encore rien dit de cette commande.</p>'; }
    const dates = [['acceptée le', E.acceptee], ['finalisée le', E.finalisee], ['refusée le', E.refusee], ['annulée le', E.annulee]].filter(d => d[1]).map(d => d[0] + ' ' + fDA(d[1]) + (fH(d[1]) ? ' à ' + fH(d[1]) : ''));
    const ko = !!(E.refusee || E.annulee || E.statut === 'REJECTED');
    const T = E.totaux || {}, tr = E.transport;
    const lignes = E.changements.length ? `<table class="ach-mini"><thead><tr><th>Article</th><th class="num">Final</th><th class="num">Écart</th><th>Raison</th></tr></thead><tbody>${E.changements.map(c => `<tr><td>${esc(c.nom)}${c.sku ? `<span class="sub">SKU ${esc(c.sku)}</span>` : ''}</td><td class="num">${fQ(c.final)}</td><td class="num">${c.ecart == null ? '—' : ecartTxt(c.ecart, c.final === 0)}</td><td>${esc(c.raison || '—')}</td></tr>`).join('')}</tbody></table>` : '';
    const docs = E.documents.map(d => `<button type="button" class="linklike" data-act="pdf" data-type="fournisseur" data-id="${o.id}" data-doc="${d.id}">${esc(d.nom || 'Document')}${d.numero ? ' ' + esc(d.numero) : ''}</button>`)   // « Bon de livraison », pas DELIVERY_NOTE (B13)
      .concat(E.cmr ? [`<button type="button" class="linklike" data-act="pdf" data-type="fournisseur" data-id="${o.id}" data-doc="cmr">CMR</button>${E.cmr.manque.length ? ` <span class="ach-faible">(il manque : ${E.cmr.manque.map(esc).join(', ')})</span>` : ''}`] : []);
    // L'écart des totaux avec le signe moins (U+2212) des écarts, plus le trait d'union (05/12/2026, audit complet, part 7, D9).
    return `<div class="ach-suivi"><p><span class="${ko ? 'ach-ko' : 'ach-ok'}">${esc(PREP[E.statut] || (E.statut ? E.statut.toLowerCase().replace(/_/g, ' ') : 'reçue'))}</span>${dates.length ? ' · ' + dates.join(' · ') : ''}${E.livraison ? ' · livraison prévue le ' + fDA(E.livraison) : ''}</p>
      ${E.motif ? `<p class="${ko ? 'ach-ko' : ''}">Motif : ${esc(E.motif)}</p>` : ''}${lignes}
      ${T.commande != null && T.final != null ? `<p class="ach-aide">Commandé ${fE(T.commande)} HT · final ${fE(T.final)} HT${T.ecart ? ` · <span class="${T.ecart < 0 ? 'ach-att' : ''}">écart ${T.ecart < 0 ? '−' : '+'} ${fE(Math.abs(T.ecart))}</span>` : ''}</p>` : ''}
      ${tr ? `<p class="ach-aide">Transport : ${[tr.transporteur, tr.chauffeur, tr.plaque].filter(Boolean).map(esc).join(' · ') || '—'}${tr.enlevement ? ' · enlèvement le ' + fDA(tr.enlevement) : ''}${tr.livraison ? ' · livraison le ' + fDA(tr.livraison) : ''}${tr.consignes ? `<span class="sub">${esc(tr.consignes)}</span>` : ''}</p>` : ''}
      ${docs.length ? `<p class="ach-aide">Documents : ${docs.join(' · ')}</p>` : ''}</div>`;
  }
  function pageReception() {
    const r = st.rec, [D, x] = pret('commande|' + r.id, 'de la commande');
    const retour = `<button type="button" class="linklike ach-retour" data-act="rec-fermer">‹ En cours</button>`;
    if (!D) { return tete('') + `<div class="ach-barre">${retour}</div>` + x; }
    const o = D.commande;
    let tot = 0;
    const lignes = D.lignes.map(l => {
      const k = l.cle || 'm' + l.id, n = r.livres[k] != null ? r.livres[k] : Math.round(l.enRoute), e = n - Math.round(l.commande);
      const px = l.prixModifiable && r.prix[k] != null ? r.prix[k] : l.prixColis, v = n * (px || 0); tot += v;
      const prix = l.prixModifiable ? `<input class="ach-saisie" type="number" min="0" step="0.01" data-champ="prix" data-id="${esc(k)}" value="${px == null ? '' : px}" aria-label="Prix du colis : ${esc(l.nom)}">`
        : fE(px) + (l.prixGere != null ? '<span class="sub">prix du réseau</span>' : '');
      return `<tr><td>${esc(l.nom)}<span class="sub">SKU ${esc(l.sku)}${l.colis !== 1 ? ' · par ' + fQ(l.colis) + ' ' + esc(l.unite) : ''}</span></td><td class="num">${fQ(l.commande)}${l.enRoute !== l.commande ? `<span class="sub">${fQ(l.enRoute)} en route</span>` : ''}</td>
        <td class="num">${stepper('livre', k, n)}</td><td class="num">${ecartTxt(e, n === 0)}</td><td class="num">${prix}</td><td class="num">${fE(v)}</td></tr>`;
    }).join('');
    const nr = st.msg && st.msg.corps && st.msg.corps.nonRelies;
    return tete('') + `<div class="ach-barre">${retour}<b class="ach-titre2">Réception · ${esc(o.fournisseur)} · ${esc(o.cle)}</b><span class="ach-aide">commandée le ${fD(o.le)} · attendue le ${fD(o.attendue)}${o.integre && D.preparation && D.preparation.statut ? ' · chez le fournisseur : ' + esc(PREP[D.preparation.statut] || D.preparation.statut.toLowerCase()) : ''}</span><span class="ach-sp"></span>
        <label class="field">Livrée le <input type="datetime-local" data-champ="quand" value="${esc(r.quand)}" max="${maintenant()}"></label></div>`
      + (D.lignes.length ? carte(`<table><thead><tr><th>Matière</th><th class="num">Commandé</th><th class="num">Livré</th><th class="num">Écart</th><th class="num">Prix colis HT</th><th class="num">Total HT</th></tr></thead><tbody>${lignes}<tr class="ach-tot"><td colspan="5"><b>Valeur reçue</b></td><td class="num"><b>${fE(tot)}</b></td></tr></tbody></table>`) : attente('Rien n’est en route pour cette commande.'))
      + (nr ? `<div class="ach-msg ach-att">Produits de l’envoi sans matière au magasin : ${nr.map(esc).join(', ')}. Ils seront laissés de côté.</div>` : '')
      + sansMagasin('réceptionner')
      + `<div class="ach-fin"><span class="ach-aide">Les quantités livrées partent de ce que le fournisseur a expédié${D.lignes.some(l => l.prixModifiable) ? ' ; le prix du colis se corrige tant que le fournisseur n’a pas révisé l’envoi' : ''}. Un écart se réclame ensuite depuis Reçues.</span><span class="ach-sp"></span><button type="button" class="btn btn--ghost" data-act="rec-fermer">Retour</button>
        <button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="rec-valider"${st.busy || !D.lignes.length ? ' disabled' : ''}>${nr ? 'Réceptionner sans ces produits' : 'Réceptionner la commande'}</button></div>`;
  }
  function pageRecues() {
    const [D, x] = pret('commandes', 'des commandes');
    const M = D && D.matieres ? D.matieres : [];
    const outils = (M.length ? `<select class="input ach-sel" data-champ="matF" aria-label="Matière"><option value="">Toutes les matières</option>${M.map(m => `<option value="${m.id}"${m.id === st.matF ? ' selected' : ''}>${esc(m.nom)}</option>`).join('')}</select>` : '') + recherche('Rechercher un fournisseur ou une commande');
    if (!D) { return tete(outils) + x; }
    const T = D.recues.filter(o => trouve(o.fournisseur, o.cle)), L = T.slice(0, st.nR);
    // La liste de TF Buddy ne porte que la valeur estimée à la commande (`approximate_value_net`) : « estimée » tant que la
    // livraison n'est pas lue, « reçue » une fois le détail ouvert (05/12/2026, audit complet, part 7, B2).
    const ligne = o => {
      const ouv = st.detail === o.id, Dt = st.D['livree|' + o.id];
      const ecarts = Dt && Dt.ok ? Dt.lignes.filter(l => l.ecart).length : null;
      return `<tr${ouv ? ' class="ach-ouv"' : ''}><td>${esc(o.fournisseur)}<span class="sub">${esc(o.cle)}</span></td><td>${fDA(o.le)}</td><td>${fDA(o.livree)}</td><td class="num">${fE(Dt && Dt.ok ? Dt.valeur : o.valeur)}<span class="sub">${Dt && Dt.ok ? 'reçue' : 'estimée'}</span></td>
        <td>${ecarts == null ? '<span class="ach-faible">—</span>' : ecarts ? `<span class="ach-att">${ecarts} ${pl(ecarts, 'écart', 'écarts')}</span>` : '<span class="ach-ok">aucun</span>'}</td>
        <td class="ach-act"><button type="button" class="linklike" data-act="detail" data-id="${o.id}">${ouv ? 'replier' : 'détail'}</button><button type="button" class="linklike" data-act="pdf" data-type="commande" data-id="${o.id}">PDF</button></td></tr>`
        + (ouv ? `<tr class="ach-det"><td colspan="6">${detailRecue(o)}</td></tr>` : '');
    };
    const nomM = st.matF ? (M.find(m => m.id === st.matF) || {}).nom : '';
    return tete(outils) + resume(`${nf(T.length)} ${pl(T.length, 'commande réceptionnée', 'commandes réceptionnées')}${nomM ? ' avec ' + esc(nomM) : ''}, la plus récente en haut ; chaque ligne se réclame d’ici (Réclamations › Produits, la livraison et la matière déjà choisies).`)
      + (L.length ? carte(`<table><thead><tr><th>Fournisseur</th><th>Commandée le</th><th>Livrée le</th><th class="num">Valeur HT</th><th>Écarts</th><th></th></tr></thead><tbody>${L.map(ligne).join('')}${T.length > L.length ? `<tr><td colspan="6" class="ach-plus"><button type="button" class="linklike" data-act="recues-plus">${nf(Math.min(100, T.length - L.length))} de plus (${nf(T.length - L.length)} restantes)</button></td></tr>` : ''}</tbody></table>`) : attente(st.q || st.matF ? 'Aucune commande ne correspond.' : 'Aucune commande reçue.'));
  }
  function detailRecue(o) {
    const [D, x] = pret('livree|' + o.id, 'de la livraison');
    if (!D) { return x; }
    return `<table class="ach-mini"><thead><tr><th>Article</th><th class="num">Commandé</th><th class="num">Livré</th><th class="num">Écart</th><th class="num">Total HT</th><th></th></tr></thead><tbody>${D.lignes.map(l => `<tr><td>${esc(l.nom)}<span class="sub">SKU ${esc(l.sku)}</span></td><td class="num">${fQ(l.commande)}</td><td class="num">${fQ(l.livre)}</td><td class="num">${ecartTxt(l.ecart, l.livre === 0)}</td><td class="num">${fE(l.valeur)}</td>
      <td><button type="button" class="linklike" data-act="reclamer" data-id="${l.id}" data-v="${o.id}">réclamer</button></td></tr>`).join('')}</tbody></table>`;
  }
  function pageDemandes() {
    const [D, x] = pret('commandes', 'des demandes d’achat');
    const nV = D ? D.vieilles : 0;
    const outils = `<button type="button" class="btn btn--sm" data-act="cloturer-vieilles"${nV ? '' : ' disabled title="Aucune demande de plus d’un mois"'}>Clôturer celles de plus d’un mois${nV ? ' (' + nV + ')' : ''}</button>`;
    if (!D) { return tete(outils) + x; }
    if (!D.demandesLues) { return tete(outils) + refus({ refus: true, texte: 'Les demandes d’achat ne se lisent pas avec ce compte TF Buddy.' }, null, 'les demandes d’achat'); }
    const L = D.demandes;
    const ligne = d => `<tr><td>${fDA(d.le)}<span class="sub">${fH(d.le)}</span></td><td>${esc(d.par || '—')}</td><td>${d.jours} jours dès le ${fD(d.debut)}</td><td class="num">${d.ventes} %</td><td class="num">${d.lignes == null ? '—' : d.lignes}</td><td class="num">${fE(d.valeur, 0)}</td>
      <td class="ach-att">en attente</td><td class="ach-act"><button type="button" class="linklike" data-act="dem-commander" data-id="${d.id}">commander</button><button type="button" class="linklike" data-act="pdf" data-type="demande" data-id="${d.id}">PDF</button><button type="button" class="linklike" data-act="dem-cloturer" data-id="${d.id}">clôturer</button></td></tr>`;
    const vieux = L.length ? L[L.length - 1].le : null;
    return tete(outils) + resume(L.length ? `<span class="ach-att"><b>${L.length} ${pl(L.length, 'demande d’achat en attente', 'demandes d’achat en attente')}</b></span>${L.length > 1 ? `, du ${fDA(vieux)} au ${fDA(L[0].le)}` : ''}. Une demande est le calcul de « Nouvelle commande » gardé pour plus tard : la commander ouvre Nouvelle commande avec ses quantités ; la clôturer la retire (« réalisée » dans TF Buddy).` : 'Aucune demande d’achat en attente.')
      + (L.length ? carte(`<table><thead><tr><th>Faite le</th><th>Par</th><th>Période</th><th class="num">Ventes prévues</th><th class="num">Lignes</th><th class="num">Valeur</th><th>Statut</th><th></th></tr></thead><tbody>${L.map(ligne).join('')}</tbody></table>`) : '');
  }

  /* Nouvelle commande, sur une page (décision 1) : les réglages en haut, le besoin modifiable, le total et les boutons. */
  function nvInit() { if (!st.nv) { st.nv = { f: 0, jours: 7, debut: AUJ(), ventes: 100, date: '', colis: {}, tout: false, demande: 0 }; } }
  function nvFournisseurParDefaut() {
    const n = st.nv, M = st.D.matieres;
    if (n.f || !M || !M.ok) { return; }
    choisirTarF(); n.f = st.tarF || 0;
  }
  /** Les colis d'une ligne : ce qu'on a choisi, sinon ce que TF Buddy propose. */
  const nvColis = l => st.nv.colis[l.id] != null ? st.nv.colis[l.id] : l.propose;
  function pageNouvelle() {
    nvInit();
    const n = st.nv, M = st.D.matieres;
    const four = M && M.ok ? M.fournisseurs : [];
    if (!M || !M.ok) { const [, x] = pret('matieres', 'des fournisseurs'); return tete('') + x; }
    const [D, x] = n.f ? pret(cleBesoin(), 'du besoin') : [null, attente('Choisissez un fournisseur.')];
    const c = D ? D.conditions : null;
    if (D && (!n.date || !D.dates.includes(n.date))) { n.date = D.dates[0] || ''; }
    const barre = `<div class="ach-barre"><label class="field">Fournisseur ${selFour(four, 'nvF', n.f, four.length ? '' : 'Aucun fournisseur')}</label>
      <label class="field">Livrée le <select class="input ach-sel" data-champ="nvDate"${D && D.dates.length ? '' : ' disabled'}>${D ? D.dates.map(d => `<option value="${d}"${d === n.date ? ' selected' : ''}>${court(d)}</option>`).join('') : ''}</select></label>
      <label class="field">Pour <input type="number" min="1" max="${JOURS_MAX}" value="${n.jours}" data-champ="nvJours" class="ach-court"> jours</label>
      <label class="field">dès le <input type="date" value="${esc(n.debut)}" data-champ="nvDebut"></label>
      <label class="field">Ventes prévues <input type="number" min="${VENTES[0]}" max="${VENTES[1]}" step="5" value="${n.ventes}" data-champ="nvVentes" class="ach-court"> %</label>
      ${c ? `<span class="ach-aide">${esc(nomFour(n.f))} livre ${esc(joursTxt(c.jours))}${c.delai ? ', commande ' + c.delai + ' h avant' : ''}${c.minimum ? ' · minimum ' + fE(c.minimum, 0) : ''}${c.paliers.length ? ' · frais ' + esc(fraisTxt(c)) : ''}</span>` : ''}</div>`;
    const dem = n.demande ? `<div class="ach-msg ach-att">Depuis la demande d’achat n° ${n.demande} : ses quantités pour ce fournisseur. <button type="button" class="linklike" data-act="nv-sans-demande">repartir du besoin</button></div>` : '';
    if (!D) { return tete('') + barre + dem + x; }
    const L = D.lignes, choisies = L.filter(l => nvColis(l) > 0), autres = L.filter(l => nvColis(l) <= 0);
    let tot = 0;
    const ligne = l => {
      const k = nvColis(l), v = k * (l.prixColis || 0); tot += v;
      // Le fournisseur au stock limité : pas plus de colis qu'il n'en a ; un produit qu'il ne propose plus : en ocre (comme le panel, averti).
      return `<tr${l.faux ? ' class="ach-faux"' : ''}><td>${esc(l.nom)}<span class="sub">${esc(l.cat)}${l.plafond != null ? ' · ' + l.plafond + ' ' + pl(l.plafond, 'colis disponible', 'colis disponibles') : ''}</span>${l.actif === false ? '<span class="sub ach-att">le fournisseur ne le propose plus</span>' : ''}</td><td class="num${l.stock <= 0 ? ' ach-ko' : ''}">${fQ(l.stock)} <span class="ach-u">${esc(l.unite)}</span></td>
        <td class="num">${l.faux ? '<span class="ach-ko">à corriger</span>' : fQ(l.mini)}</td><td class="num">${l.faux ? '<span class="ach-faible">écarté</span>' : fQ(l.aCommander) + (l.clients > 0 ? `<span class="sub">dont ${fQ(l.clients)}${l.unite ? ' ' + esc(l.unite) : ''} pour des clients</span>` : '')}</td><td class="num">${l.sansColis ? '<span class="ach-faible">à l’unité</span>' : 'par ' + fQ(l.colis)}</td>
        <td class="num">${stepper('colis', l.id, k, l.plafond)}</td><td class="num">${fE(l.prixColis)}</td><td class="num">${k ? fE(v) : '<span class="ach-faible">—</span>'}</td></tr>`;
    };
    const corps = choisies.map(ligne).join('') + (n.tout ? (autres.length ? `<tr class="ach-gr ferme"><td colspan="8">Les autres matières de ${esc(nomFour(n.f))} <span>${autres.length}</span></td></tr>` + autres.map(ligne).join('') : '') : '');
    const port = fraisPort(c, tot), total = tot + (port || 0), sousMin = c && c.minimum && tot > 0 && tot < c.minimum;
    const faux = D.faux ? ` <span class="ach-ko">${D.faux} ${pl(D.faux, 'référence a', 'références ont')} un minimum par jour de remplissage (500 et plus)</span> : ${pl(D.faux, 'écartée', 'écartées')} du calcul, à corriger dans <button type="button" class="linklike" data-act="aller-stock-faux">Stock</button>.` : '';
    return tete('') + barre + dem
      // Un début passé se dit (A4) ; « 1 jour », au singulier, depuis que le champ se ramène à 1 (B10) (05/12/2026, audit complet, part 7).
      + resume(`Ce que TF Buddy calcule pour ${n.jours} ${pl(n.jours, 'jour', 'jours')} dès le ${fD(n.debut)}, à ${n.ventes} % des ventes : la consommation prévue, les commandes clients et le minimum, moins le stock, arrondi au colis. Les quantités se changent ligne par ligne.${n.debut < AUJ() ? ' <span class="ach-att">Le début est passé : le calcul compte aussi des jours déjà écoulés.</span>' : ''}${faux}`)
      + (choisies.length || n.tout ? carte(`<table><thead><tr><th>Matière</th><th class="num">Stock</th><th class="num">Minimum</th><th class="num">Besoin ${n.jours} j</th><th class="num">Emballage</th><th class="num">Colis</th><th class="num">Prix colis HT</th><th class="num">Valeur HT</th></tr></thead><tbody>${corps}
          <tr class="ach-tot"><td colspan="7">Sous-total · ${choisies.length} ${pl(choisies.length, 'ligne', 'lignes')}</td><td class="num">${fE(tot)}</td></tr>${port != null ? `<tr class="ach-tot"><td colspan="7">Frais de port</td><td class="num">${port ? fE(port) : 'offerts'}</td></tr>` : ''}<tr class="ach-tot"><td colspan="7"><b>Total HT</b></td><td class="num"><b>${fE(total)}</b></td></tr></tbody></table>`)
        : attente('TF Buddy ne propose rien à commander chez ce fournisseur pour cette période.'))
      + (sousMin ? `<div class="ach-msg ach-ko">Sous le minimum de commande de ${esc(nomFour(n.f))} (${fE(c.minimum, 0)}) : il manque ${fE(c.minimum - tot)}. Complétez la commande, ou gardez-la en demande d’achat.</div>` : '')
      + sansMagasin('commander')
      + `<div class="ach-fin">${autres.length ? `<button type="button" class="linklike" data-act="nv-tout">${n.tout ? 'masquer les autres matières' : '+ ajouter une matière (' + autres.length + ')'}</button>` : ''}<span class="ach-sp"></span>
        <button type="button" class="btn btn--ghost" data-act="nv-demande"${choisies.length && !st.busy ? '' : ' disabled'}>Enregistrer comme demande d’achat</button>
        <button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="nv-commander"${choisies.length && n.date && !st.busy && !sousMin ? '' : ' disabled'}>Passer la commande · ${fE(total)}</button></div>`;
  }
  function nomFour(id) {
    const M = st.D.matieres, f = M && M.ok ? M.fournisseurs.find(x => String(x.id) === String(id)) : null;
    return f ? f.nom : 'le fournisseur';
  }
  /** Les frais de port : la tranche où tombe le sous-total (de ≤ total < jusqu'à) ; au-delà de toutes : 0 ; null si rien n'est dit (achFraisPort). */
  function fraisPort(c, tot) {
    if (!c || !c.paliers || !c.paliers.length || tot <= 0) { return null; }
    const p = c.paliers.find(x => tot >= (x.des || 0) && (x.jusque == null || tot < x.jusque));
    return p ? p.frais || 0 : 0;
  }

  /* ── Stock et inventaires ───────────────────────────────────────────────────────────────────────────────────── */
  function pageStock() {
    const [D, x] = pret('stock', 'du stock');
    if (!D) { return tete(recherche('Rechercher')) + x; }
    const C = D.compte, f = st.stF === 'faux' && !C.faux ? 'sous' : st.stF;
    const filtre = { sous: l => ['sous', 'zero', 'negatif'].includes(l.etat), zero: l => l.etat === 'zero' || l.etat === 'negatif', faux: l => l.etat === 'faux', tout: () => true }[f];
    const L = D.lignes.filter(l => filtre(l) && trouve(l.nom, l.cat));
    const seg = `<div class="seg ach-seg">${[['sous', 'Sous le minimum', C.sous], ['zero', 'À zéro', C.zero]].concat(C.faux ? [['faux', 'À corriger', C.faux]] : []).concat([['tout', 'Tout', C.tout]])
      .map(([k, l, n]) => `<button type="button" class="${f === k ? 'is-on' : ''}${k === 'faux' ? ' ach-ko' : ''}" data-act="stF" data-v="${k}">${l} ${nf(n)}</button>`).join('')}</div>`;
    const ligne = l => `<tr><td>${esc(l.nom)}</td><td class="num ${etatTxt[l.etat] === 'ach-ko' && l.etat !== 'faux' ? 'ach-ko' : ''}">${fQ(l.stock)} <span class="ach-u">${esc(l.unite)}</span></td>
      <td class="num">${l.etat === 'faux' ? `<span class="ach-ko">${fQ(l.mini)} · à corriger</span>` : fQ(l.mini)}</td><td class="num">${l.etat === 'faux' ? '<span class="ach-faible">—</span>' : fQ(l.mini * 7)}</td><td>${fDA(l.modif)}</td>
      <td class="ach-act"><button type="button" class="linklike" data-act="minimum" data-id="${l.id}">minimum</button></td></tr>`;
    const der = D.dernier;
    return tete(seg + recherche('Rechercher')) + resume(`<b>${nf(C.tout)} références</b> · <span class="ach-att">${nf(C.sous)} sous le minimum</span> · ${nf(C.zero)} à zéro${C.faux ? ` · <span class="ach-ko">${C.faux} ${pl(C.faux, 'minimum', 'minimums')} à corriger</span> (500 et plus par jour : un chiffre posé pour remplir, écarté des commandes)` : ''}${der ? ` · dernier inventaire le ${fDA(der.le)} à ${fH(der.le)}` : ''}. Le minimum se règle par jour ; « Nouvelle commande » le multiplie par la période.`)
      + (L.length ? carte(`<table><thead><tr><th>Matière</th><th class="num">En stock</th><th class="num">Minimum / jour</th><th class="num">Minimum 7 jours</th><th>Modifié le</th><th></th></tr></thead><tbody>${parCategorie(L, 6, ligne, 3)}</tbody></table>`) : attente('Aucune référence dans ce filtre.'));
  }

  /* L'inventaire : catégorie par catégorie ; ce qui est compté reste sur l'appareil (localStorage) jusqu'à la validation. */
  const cleInv = () => 'ach.inv.' + st.shop;
  function invInit() {
    if (st.inv) { return st.inv; }
    let g = {}; try { g = JSON.parse(localStorage.getItem(cleInv()) || '{}') || {}; } catch (e) { g = {}; }
    st.inv = { mode: g.mode === 'scanner' ? 'scanner' : 'saisir', cat: g.cat || '', comptes: g.comptes && typeof g.comptes === 'object' ? g.comptes : {}, codes: Array.isArray(g.codes) ? g.codes : [], lus: null, inconnus: [], resume: false, lecture: false, modifier: +g.modifier || 0 };
    return st.inv;
  }
  function invGarder() { try { const v = st.inv; localStorage.setItem(cleInv(), JSON.stringify({ mode: v.mode, cat: v.cat, comptes: v.comptes, codes: v.codes, modifier: v.modifier || 0 })); } catch (e) { /* stockage refusé */ } }
  /** Les matières qui se comptent : celles du stock, puis celles que le magasin ne tient pas encore (« Hors stock », manual.twig). */
  const invLignes = D => D.lignes.concat(D.horsStock || []);
  function invCats(D) {
    const n = {}; invLignes(D).forEach(l => { n[l.cat] = (n[l.cat] || 0) + 1; });
    return Object.keys(n).sort((a, b) => (a === 'Hors stock') - (b === 'Hors stock') || (a === 'Sans catégorie') - (b === 'Sans catégorie') || a.localeCompare(b));
  }
  function pageInventaire() {
    const [D, x] = pret('stock', 'du stock');
    if (!D) { return tete('') + x; }
    const v = invInit(), cats = invCats(D);
    if (!cats.includes(v.cat)) { v.cat = cats[0] || ''; }
    // Une recherche (lot 4) : la matière dans toutes les catégories, sa catégorie dessous.
    const q = norm(st.iq), i = cats.indexOf(v.cat), L = invLignes(D).filter(l => q ? norm(l.nom).includes(q) : l.cat === v.cat), nL = invLignes(D).length;
    const compte = id => v.comptes[id] != null && v.comptes[id] !== '' ? +v.comptes[id] : null;
    const nCat = L.filter(l => compte(l.id) != null).length, nTout = Object.keys(v.comptes).filter(k => v.comptes[k] !== '' && v.comptes[k] != null).length;
    const barre = `<div class="ach-barre"><div class="seg"><button type="button" class="${v.mode === 'saisir' ? 'is-on' : ''}" data-act="invMode" data-v="saisir">Saisir</button><button type="button" class="${v.mode === 'scanner' ? 'is-on' : ''}" data-act="invMode" data-v="scanner">Scanner</button></div>
      ${v.mode === 'saisir' ? `<input class="input ach-q" type="search" id="ach-iq" placeholder="Chercher une matière" value="${esc(st.iq)}" aria-label="Chercher une matière dans toutes les catégories">${q ? `<span class="ach-aide">${L.length} ${pl(L.length, 'matière trouvée', 'matières trouvées')} · ${nTout} sur ${nf(nL)} comptées en tout</span><span class="ach-sp"></span>` : `<label class="field">Catégorie <select class="input ach-sel" data-champ="invCat">${cats.map(c => `<option${c === v.cat ? ' selected' : ''}>${esc(c)}</option>`).join('')}</select></label>
      <span class="ach-aide ach-souple">Catégorie ${i + 1} sur ${cats.length} · ${nCat} ${pl(nCat, 'comptée', 'comptées')} sur ${L.length} · ${nTout} sur ${nf(nL)} en tout</span>
      <span class="ach-nav"><button type="button" class="btn btn--sm" data-act="invCat" data-v="-1"${i > 0 ? '' : ' disabled'}>‹ Précédente</button><button type="button" class="btn btn--sm" data-act="invCat" data-v="1"${i < cats.length - 1 ? '' : ' disabled'}>Suivante ›</button></span>`}`
        : `<span class="ach-aide">${v.codes.length} ${pl(v.codes.length, 'colis scanné', 'colis scannés')}${v.lus ? ' · ' + v.lus.length + ' ' + pl(v.lus.length, 'matière reconnue', 'matières reconnues') + ' sur ' + nf(nL) : ''}</span>`}</div>`;
    let corps;
    if (v.mode === 'saisir') {
      corps = carte(`<table><thead><tr><th>Matière</th><th class="num">${st.tel ? 'Système' : 'Dans le système'}</th><th class="num">Compté</th><th class="num">Écart</th></tr></thead><tbody>${L.map(l => {
        const c = compte(l.id), e = c == null ? null : Math.round((c - l.stock) * 1000) / 1000;
        const k = D.colis && D.colis[l.id];
        return `<tr><td>${esc(l.nom)}${q ? `<span class="sub">${esc(l.cat)}</span>` : ''}</td><td class="num">${fQ(l.stock)} <span class="ach-u">${esc(l.unite)}</span></td><td class="num"><input class="ach-saisie" type="number" min="0" step="any" inputmode="decimal" data-champ="compte" data-id="${l.id}" value="${c == null ? '' : c}" aria-label="Compté : ${esc(l.nom)}">${k ? `<span class="sub"><button type="button" class="linklike" data-act="invColis" data-id="${l.id}">+ 1 colis de ${fQ(k.taille)} ${esc(l.unite)}</button></span>` : ''}</td>
          <td class="num">${e == null ? `<span class="ach-faible">${st.tel ? '—' : 'pas compté'}</span>` : ecartTxt(e, c === 0)}</td></tr>`;
      }).join('')}</tbody></table>`);
    } else { corps = scanner(D); }
    const pret_ = v.mode === 'scanner' ? !!(v.lus && v.lus.length) : nTout > 0;
    return tete('') + barre + corps + sansMagasin('valider un inventaire')
      + `<div class="ach-fin"><span class="ach-aide">${v.mode === 'scanner' ? 'Au scanner, seuls les codes comptent : une ligne par colis.' : 'Comme dans TF Buddy, une matière pas comptée passe à 0.'} Le résumé montre tous les écarts avant de valider.</span><span class="ach-sp"></span>
        ${v.mode === 'saisir' && !q ? `<button type="button" class="btn btn--ghost" data-act="invRaz"${nCat ? '' : ' disabled'}>Recommencer la catégorie</button>` : ''}<button type="button" class="btn btn--ghost" data-act="invToutRaz"${nTout || v.codes.length ? '' : ' disabled'}>Tout effacer</button>
        <button type="button" class="btn btn--primary" data-act="invResume"${pret_ ? '' : ' disabled'}>Résumé et validation</button></div>`;
  }
  /** Le mode Scanner : un lecteur de codes-barres (il tape le code puis Entrée), ou la photo du code ; TF Buddy reconnaît les codes. */
  function scanner(D) {
    const v = st.inv, nom = id => { const l = invLignes(D).find(x => x.id === +id); return l ? l.nom : 'Matière ' + id; };
    const H = v.modifier ? ((st.D.inventaires && st.D.inventaires.inventaires) || []).find(x => x.id === v.modifier) : null;
    return `${v.modifier ? `<div class="ach-msg ach-att">Modification du dernier inventaire${H ? ' (' + fDA(H.le) + ')' : ''} : ses codes, à compléter ou retirer. <button type="button" class="linklike" data-act="invSansModif">abandonner la modification</button></div>` : ''}<section class="card ach-scan"><div class="ach-ligne"><input class="input" id="ach-code" placeholder="Scannez un colis ou tapez son code, puis Entrée" autocomplete="off" inputmode="numeric">
        <label class="btn btn--sm ach-photo">${SVG(ICO.cam)}Photo du code<input type="file" accept="image/*" capture="environment" data-champ="photoCode" hidden></label></div>
      <p class="ach-aide">${v.codes.length ? `<b>${v.codes.length} ${pl(v.codes.length, 'colis scanné', 'colis scannés')}</b> (un code par colis). ` : 'Un code par colis : scannez chaque colis, même deux fois le même produit. '}TF Buddy reconnaît les codes et compte les quantités.</p>
      ${v.codes.length ? `<div class="ach-codes">${v.codes.map((c, i) => `<span class="ach-code">${esc(c)}<button type="button" data-act="codeX" data-v="${i}" aria-label="Retirer ce code">${SVG(ICO.x)}</button></span>`).join('')}</div>` : ''}
      <div class="ach-acts"><button type="button" class="btn btn--primary btn--sm${v.lecture ? ' is-busy' : ''}" data-act="codes"${v.codes.length && !v.lecture ? '' : ' disabled'}>Reconnaître les codes</button>${v.codes.length ? '<button type="button" class="btn btn--ghost btn--sm" data-act="codesRaz">Effacer les codes</button>' : ''}</div>
      ${v.lus ? `<table class="ach-mini"><thead><tr><th>Matière</th><th class="num">Colis</th><th class="num">Compté</th></tr></thead><tbody>${v.lus.map(m => `<tr><td>${esc(m.nom || nom(m.id))}</td><td class="num">${fQ(m.colis)}</td><td class="num">${fQ(m.quantite)}</td></tr>`).join('')}</tbody></table>` : ''}
      ${v.inconnus.length ? `<p class="ach-aide ach-ko">Codes inconnus de TF Buddy : ${v.inconnus.map(esc).join(', ')}. Comptez ces produits en mode Saisir.</p>` : ''}</section>`;
  }
  function invResumeFen() {
    const D = st.D.stock, v = st.inv, tout = invLignes(D);
    // Ce qui part : au scanner, ce que TF Buddy a reconnu ; à la saisie, les quantités comptées.
    const comptes = {};
    if (v.mode === 'scanner') { (v.lus || []).forEach(m => { comptes[m.id] = (comptes[m.id] || 0) + (+m.quantite || 0); }); } else { Object.keys(v.comptes).forEach(k => { if (v.comptes[k] !== '' && v.comptes[k] != null) { comptes[k] = +v.comptes[k]; } }); }
    const L = tout.filter(l => comptes[l.id] != null).map(l => ({ l, c: comptes[l.id], e: Math.round((comptes[l.id] - l.stock) * 1000) / 1000 }));
    const ec = L.filter(x => x.e !== 0).sort((a, b) => Math.abs(b.e) - Math.abs(a.e));
    // Comme le panel : une matière du stock pas comptée passe à 0 ; une matière hors stock pas comptée reste hors du stock.
    // Modifier le dernier (scanné) : « mettre aussi le stock à jour », coché par défaut (override_inventory du panel) ;
    // décoché, le stock de TF Buddy ne bouge pas.
    const stock = !v.modifier || st.mo.stock !== false;
    const aZero = stock ? D.lignes.filter(l => comptes[l.id] == null && l.stock !== 0).length : 0;
    const choix = v.modifier ? `<label class="field ach-case"><input type="checkbox" data-champ="invStock"${stock ? ' checked' : ''}> Mettre aussi le stock à jour</label>${stock ? '' : '<p class="ach-aide">Le stock de TF Buddy ne change pas : seules les lignes de l’inventaire sont corrigées.</p>'}` : '';
    return fen(v.modifier ? 'Modifier le dernier inventaire' : 'Résumé de l’inventaire', `${choix}<p class="ach-aide">${L.length} ${pl(L.length, 'matière comptée', 'matières comptées')} · ${ec.length} ${pl(ec.length, 'écart', 'écarts')}${aZero ? ` · <span class="ach-ko">${nf(aZero)} ${pl(aZero, 'matière non comptée passe', 'matières non comptées passent')} à 0</span>` : ''}.</p>
      ${ec.length ? `<div class="table-scroll ach-fen-table"><table class="ach-mini"><thead><tr><th>Matière</th><th class="num">Système</th><th class="num">Compté</th><th class="num">Écart</th></tr></thead><tbody>${ec.map(x => `<tr><td>${esc(x.l.nom)}<span class="sub">${esc(x.l.cat)}</span></td><td class="num">${fQ(x.l.stock)}</td><td class="num">${fQ(x.c)}</td><td class="num">${ecartTxt(x.e, x.c === 0)}</td></tr>`).join('')}</tbody></table></div>` : '<p>Aucun écart : le stock compté est celui du système.</p>'}`,
      pied(v.modifier ? 'Enregistrer la modification' : 'Valider l’inventaire', 'invValider'), true);
  }
  function pageHistorique() {
    const [D, x] = pret('inventaires', 'des inventaires');
    if (!D) { return tete('') + x; }
    const L = D.inventaires;
    const ligne = (s, i) => {
      const o = st.hist === s.id;
      return `<tr${o ? ' class="ach-ouv"' : ''}><td>${fDA(s.le)}<span class="sub">${fH(s.le)}</span></td><td>${esc(s.par || '—')}</td><td>${s.type === 'SCANNER' ? 'scanné' : 'saisi'}</td><td class="num">${fE(s.valeur)}</td>
        <td class="ach-act"><button type="button" class="linklike" data-act="hist" data-id="${s.id}">${o ? 'replier' : 'détail'}</button><button type="button" class="linklike" data-act="pdf" data-type="inventaire" data-id="${s.id}">PDF</button>${i === 0 && s.type === 'SCANNER' ? `<button type="button" class="linklike" data-act="invModifier" data-id="${s.id}">modifier</button>` : ''}${i === 0 ? '<button type="button" class="btn btn--danger btn--sm" data-act="invAnnuler">Annuler cet inventaire</button>' : ''}</td></tr>`
        + (o ? `<tr class="ach-det"><td colspan="5">${detailInventaire(s.id)}</td></tr>` : '');
    };
    return tete('') + resume('Chaque inventaire validé, le plus récent en haut. Seul le dernier s’annule (le stock d’avant revient) ; scanné, il se modifie aussi.')
      + (L.length ? carte(`<table><thead><tr><th>Le</th><th>Par</th><th>Mode</th><th class="num">Valeur estimée HT</th><th></th></tr></thead><tbody>${L.map(ligne).join('')}</tbody></table>`) : attente('Aucun inventaire validé.'));
  }
  function detailInventaire(id) {
    const [D, x] = pret('inventaire|' + id, 'de l’inventaire');
    if (!D) { return x; }
    // TF Buddy ne rend pas toujours le stock d'avant : sans lui, les quantités comptées seules, sans écart inventé.
    const avant = D.lignes.some(l => l.avant != null);
    if (!D.lignes.length) { return '<p class="ach-aide">Aucune ligne.</p>'; }
    const L = avant ? D.lignes.filter(l => l.ecart) : D.lignes;
    const codes = D.codes && D.codes.length ? `<p class="ach-aide">${D.codes.length} ${pl(D.codes.length, 'code scanné', 'codes scannés')}.</p>` : '';
    if (avant && !L.length) { return `<p class="ach-aide">${D.lignes.length} ${pl(D.lignes.length, 'ligne', 'lignes')}, aucun écart.</p>` + codes; }
    return `<table class="ach-mini"><thead><tr><th>Matière</th>${avant ? '<th class="num">Avant</th>' : ''}<th class="num">Compté</th>${avant ? '<th class="num">Écart</th>' : ''}</tr></thead><tbody>${L.map(l => `<tr><td>${esc(l.nom)}<span class="sub">${esc(l.cat)}</span></td>${avant ? `<td class="num">${fQ(l.avant)}</td>` : ''}<td class="num">${fQ(l.compte)} <span class="ach-u">${esc(l.unite || '')}</span></td>${avant ? `<td class="num">${l.ecart == null ? '—' : ecartTxt(l.ecart, l.compte === 0)}</td>` : ''}</tr>`).join('')}</tbody></table>`
      + (avant ? '' : '<p class="ach-aide ach-faible">TF Buddy ne rend pas le stock d’avant cet inventaire : pas d’écart ici.</p>') + codes;
  }

  /* ── Réclamations › Hors produit ────────────────────────────────────────────────────────────────────────────── */
  /** Les réclamations hors produit du magasin : sans matière, ou au motif brut « delivery_issue » (mêlées jusqu'ici aux produits). */
  const estHors = l => l.type ? l.type === 'hors' : !l.idMatiere || l.motifCode === 'delivery_issue';
  function pageHors() {
    const [D, x] = pret('hors', 'des motifs hors produit');
    if (!D) { return x; }
    const h = st.hp || (st.hp = { f: '', cmd: '', motif: '', texte: '', photos: [], err: null, relance: 0 });
    const RC = st.D.rc, liste = RC && RC.lignes ? RC.lignes.filter(estHors) : null;
    const cmd = h.f ? D.commandes.filter(o => String(o.idFournisseur) === String(h.f)) : [];
    const photos = `<div class="ach-photos">${h.photos.map((p, i) => `<span class="ach-ph"><img src="${p}" alt=""><button type="button" data-act="hpPhotoX" data-v="${i}" aria-label="Retirer la photo">${SVG(ICO.x)}</button></span>`).join('')}${h.photos.length < 2 ? `<label class="ach-ph-plus">${SVG(ICO.plus)} photo<input type="file" accept="image/*" capture="environment" data-champ="hpPhoto" hidden></label>` : ''}</div>`;
    if (h.relance) {
      // Les photos ne sont pas passées : la réclamation reste ouverte dans TF Buddy, on les renvoie puis elle se finalise.
      const formR = `<section class="card ach-form"><h3 class="ach-h3">Réclamation n° ${h.relance} : les photos</h3>
        <p class="ach-aide ach-ko">TF Buddy n’a pas pris les photos : la réclamation reste ouverte. Reprenez-les, puis renvoyez-les.</p>
        <div class="ach-f"><span class="field-label">Photos <em>deux au plus</em></span>${photos}</div>${h.err ? `<div class="ach-msg ach-ko">${esc(h.err)}</div>` : ''}
        <div class="ach-fin"><button type="button" class="linklike" data-act="hpNouvelle">nouvelle réclamation</button><span class="ach-sp"></span><button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="hpRelancer"${h.photos.length && !st.busy ? '' : ' disabled'}>Renvoyer les photos</button></div></section>`;
      return `<div class="ach-2col">${formR}${listeHors(liste, RC)}</div>`;
    }
    const form = `<section class="card ach-form"><h3 class="ach-h3">Signaler un problème hors produit</h3>
      <div class="ach-f"><span class="field-label">Fournisseur</span>${selFour(D.fournisseurs, 'hpF', h.f, 'Choisir')}</div>
      <div class="ach-f"><span class="field-label">Livraison concernée <em>facultatif</em></span><select class="input ach-sel" data-champ="hpCmd"${h.f ? '' : ' disabled'}><option value="">${h.f ? (cmd.length ? 'Aucune' : 'Aucune livraison reçue de ce fournisseur') : 'Choisissez d’abord le fournisseur'}</option>${cmd.map(o => `<option value="${o.id}"${String(o.id) === String(h.cmd) ? ' selected' : ''}>${esc(o.cle)} · livrée le ${fD(o.le)}</option>`).join('')}</select></div>
      <div class="ach-f"><span class="field-label">Le problème</span>${D.motifs.length ? `<div class="ach-motifs">${D.motifs.map(m => `<button type="button" class="btn btn--sm${h.motif === m.code ? ' ach-on' : ''}" data-act="hpMotif" data-v="${esc(m.code)}">${esc(m.nom)}</button>`).join('')}</div>` : '<p class="ach-aide ach-ko">TF Buddy ne donne pas les motifs hors produit à ce compte.</p>'}</div>
      <div class="ach-f"><span class="field-label">Ce qui s’est passé <em>facultatif</em></span><textarea class="input ach-txt" data-champ="hpTexte" rows="3" placeholder="Livrée à 11 h 20 au lieu de 7 h : la vitrine du matin était vide.">${esc(h.texte)}</textarea></div>
      <div class="ach-f"><span class="field-label">Photos <em>facultatif, deux au plus</em></span>${photos}</div>
      ${h.err ? `<div class="ach-msg ach-ko">${esc(h.err)}</div>` : ''}
      <div class="ach-fin"><span class="ach-sp"></span><button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="hpEnvoyer"${h.f && h.motif && !st.busy ? '' : ' disabled'}>Envoyer la réclamation</button></div></section>`;
    return `<div class="ach-2col">${form}${listeHors(liste, RC)}</div>`;
  }
  function listeHors(liste, RC) {
    const statut = s => s === 'ACCEPTED' ? ['acceptée', 'ach-ok'] : s === 'REJECTED' ? ['refusée', 'ach-ko'] : s === 'NEW' || s === 'PENDING' || !s ? ['en attente', 'ach-att'] : [String(s).toLowerCase(), 'ach-faible'];
    // Le libellé du motif quand TF Buddy ne rend que son code (« delivery_issue ») : celui de la liste des motifs
    // (05/12/2026, audit complet, part 7, A6).
    const H = st.D.hors, motifNom = r => { const c = r.motifCode || r.motif, x = H && H.motifs ? H.motifs.find(m => m.code === c) : null; return r.motif && r.motif !== c ? r.motif : x ? x.nom : r.motif || r.motifCode; };
    const carteRc = r => { const s = statut(r.statut); return `<article class="ach-rc"><div class="ach-rc-t"><span>${esc(r.fournisseur || '—')}${r.commande ? ' · ' + esc(r.commande) : ''}</span><span class="ach-faible">${fDA(r.le)} · n° ${esc(r.id)}</span></div>
      <div class="ach-rc-m">${esc(motifNom(r) || 'Hors produit')} · <span class="${s[1]}">${s[0]}</span></div>
      ${r.texte ? `<p class="ach-rc-x">${esc(String(r.texte).replace(/\s+/g, ' ').slice(0, 230))}${String(r.texte).length > 230 ? '…' : ''}</p>` : ''}${r.pieces && r.pieces.length ? `<p class="ach-faible">${r.pieces.length} ${pl(r.pieces.length, 'pièce jointe', 'pièces jointes')}</p>` : ''}${r.reponse ? `<p class="ach-rc-r">${esc(r.fournisseur || '')}${r.reponseLe ? ' · ' + fD(r.reponseLe) : ''} : ${esc(r.reponse)}</p>` : ''}</article>`; };
    const rcErr = st.err.rc || (RC && !RC.lignes ? (RC.motif || 'TF Buddy ne rend pas les réclamations.') : null);
    return `<section class="ach-liste"><div class="ach-lab">Hors produit · 12 derniers mois</div>${liste == null ? (rcErr ? `<p class="ach-res ach-ko">${esc(rcErr)}</p>` : '<p class="ach-res">Lecture…</p>') : liste.length ? liste.map(carteRc).join('') : '<p class="ach-res">Aucune réclamation hors produit.</p>'}</section>`;
  }

  /* ── Les fenêtres ───────────────────────────────────────────────────────────────────────────────────────────── */
  function fen(titre, corps, actions, large) {
    const m = st.mo;
    return `<div class="confirm ach-fen" data-act="fermer-fond"><div class="confirm__box card${large ? ' ach-fen-l' : ''}" role="dialog" aria-modal="true" aria-label="${esc(titre)}">
      <div class="ach-fen-tete"><h3>${esc(titre)}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>${corps}
      ${m && m.err ? `<div class="ach-msg ach-ko">${esc(m.err)}</div>` : ''}<div class="confirm__actions">${actions}</div></div></div>`;
  }
  const pied = (lib, act, danger) => `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn ${danger ? 'btn--danger' : 'btn--primary'}${st.mo && st.mo.busy ? ' is-busy' : ''}" data-act="${act}"${st.mo && st.mo.busy ? ' disabled' : ''}>${lib}</button>`;
  function fenCourante() {
    const m = st.mo;
    if (!m) { return ''; }
    if (m.type === 'resume') { return invResumeFen(); }
    if (m.type === 'confirmer') { return fen(m.titre, `<p>${m.texte}</p>`, pied(m.bouton, 'confirmer', m.danger)); }
    if (m.type === 'minimum') {
      const l = (st.D.stock.lignes || []).find(x => x.id === m.id) || {};
      return fen('Minimum par jour', `<p class="ach-aide">${esc(l.nom || '')} · en stock : ${fQ(l.stock)} ${esc(l.unite || '')}</p><label class="field">Minimum par jour <input type="number" min="0" step="any" data-champ="moMini" value="${esc(m.v)}" class="ach-court"> ${esc(l.unite || '')}</label>
        <p class="ach-aide">0 : pas de minimum. « Nouvelle commande » le multiplie par la période.${l.etat === 'faux' ? ' <span class="ach-ko">' + fQ(l.mini) + ' par jour est un chiffre de remplissage : donnez le vrai minimum.</span>' : ''}</p>`,
        pied('Enregistrer', 'minimum-ok').replace('data-act="minimum-ok"', `data-act="minimum-ok"${String(m.v).trim() === '' && !m.busy ? ' disabled' : ''}`));   // vide : pas d'enregistrement (B11, 05/12/2026)
    }
    if (m.type === 'email') {
      const F = st.D.fournisseurs, o = (st.D.commandes.enCours || []).find(x => x.id === m.id) || {};
      const f = F && F.ok ? F.fournisseurs.find(x => x.id === o.idFournisseur) : null;
      const K = f ? f.contacts : [];
      const ajouter = lib => `<button type="button" class="linklike" data-act="email-contact" data-id="${o.idFournisseur || 0}">${lib}</button>`;
      const corps = !F ? '<p class="ach-aide">Lecture des contacts du fournisseur…</p>' : !K.length ? `<p class="ach-ko">${esc(o.fournisseur || 'Ce fournisseur')} n’a aucun contact dans TF Buddy.</p><p>${ajouter('+ ajouter un contact')}</p>`
        : `<p class="ach-aide">La commande ${esc(o.cle || '')} part par e-mail, en PDF, à :</p><div class="ach-motifs">${K.map(k => `<button type="button" class="btn btn--sm${m.contact === k.id ? ' ach-on' : ''}" data-act="moContact" data-v="${k.id}">${esc(k.nom || k.email)}${k.email && k.nom ? ' · ' + esc(k.email) : ''}${k.tel ? ' · ' + esc(k.tel) : ''}</button>`).join('')}</div><p class="ach-aide">${ajouter('+ un autre contact')}</p>`;
      return fen('Envoyer la commande au fournisseur', corps, `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn btn--primary${m.busy ? ' is-busy' : ''}" data-act="email-ok"${m.contact && !m.busy ? '' : ' disabled'}>Envoyer</button>`);
    }
    if (m.type === 'libre') { return fenLibre(m); }
    if (m.type === 'contacts') { return fenContacts(m); }
    return '';
  }
  /** Les contacts d'un fournisseur (lot 4) : ajouter, modifier, retirer ; le nom, le téléphone et l'e-mail sont demandés. */
  const LANGUES = [['fr', 'Français'], ['nl', 'Néerlandais'], ['en', 'Anglais'], ['pl', 'Polonais']];
  function fenContacts(m) {
    const F = st.D.fournisseurs, f = F && F.ok ? F.fournisseurs.find(x => x.id === m.f) : null;
    const K = f ? f.contacts : [], e = m.edit;
    const champ = (lib, k, cle, type) => `<label class="field">${lib} <input class="input" ${type ? 'type="' + type + '" ' : ''}data-champ="${k}" value="${esc(e[cle] || '')}"></label>`;
    const liste = !F ? '<p class="ach-aide">Lecture des contacts du fournisseur…</p>' : !f ? `<p class="ach-ko">${F.ok ? 'Ce fournisseur n’est pas un fournisseur du magasin.' : esc(F.motif || F.texte || 'Les contacts ne se lisent pas.')}</p>`
      : !K.length ? '<p class="ach-aide">Aucun contact pour l’instant. Une commande à un fournisseur libre part par e-mail au contact choisi.</p>'
      : `<div class="table-scroll"><table class="ach-mini"><thead><tr><th>Nom</th><th>Téléphone</th><th>E-mail</th><th>Langue</th><th></th></tr></thead><tbody>${K.map(k => `<tr><td>${esc(k.nom || '—')}${k.note ? `<span class="sub">${esc(k.note)}</span>` : ''}</td><td>${esc(k.tel || '—')}</td><td>${esc(k.email || '—')}</td><td>${esc((LANGUES.find(x => x[0] === k.langue) || [0, k.langue || '—'])[1])}</td>
        <td class="ach-act">${m.retirer === k.id ? `<span class="ach-ko">Retirer ce contact ?</span><button type="button" class="linklike" data-act="ct-retirer-non">non</button><button type="button" class="btn btn--sm btn--danger${m.busy ? ' is-busy' : ''}" data-act="ct-retirer-ok" data-id="${k.id}"${m.busy ? ' disabled' : ''}>Retirer</button>` : `<button type="button" class="linklike" data-act="ct-modifier" data-id="${k.id}">modifier</button><button type="button" class="linklike" data-act="ct-retirer" data-id="${k.id}">retirer</button>`}</td></tr>`).join('')}</tbody></table></div>`;
    const form = !e ? (f ? '<button type="button" class="linklike" data-act="ct-ajouter">+ ajouter un contact</button>' : '')
      : `<div class="ach-nf"><div class="ach-lab">${e.id ? 'Modifier le contact' : 'Nouveau contact'}</div>
        <div class="ach-ligne">${champ('Nom', 'ctNom', 'nom')}${champ('Téléphone', 'ctTel', 'tel', 'tel')}${champ('E-mail', 'ctEmail', 'email', 'email')}</div>
        <div class="ach-ligne"><label class="field">Langue <select class="input ach-sel" data-champ="ctLangue">${LANGUES.map(([k, l]) => `<option value="${k}"${(e.langue || 'fr') === k ? ' selected' : ''}>${l}</option>`).join('')}</select></label>${champ('Note', 'ctNote', 'note')}<span class="ach-sp"></span>
        <button type="button" class="linklike" data-act="ct-annuler">annuler</button><button type="button" class="btn btn--sm btn--primary${m.busy ? ' is-busy' : ''}" data-act="ct-enregistrer"${m.busy || m.incertain ? ' disabled' : ''}>Enregistrer</button></div></div>`;
    return fen('Contacts · ' + (f ? f.nom : 'fournisseur'), liste + form + (m.info ? `<p class="ach-aide ach-ok">${esc(m.info)}</p>` : '') + sansMagasin('changer les contacts d’un fournisseur'),
      `<button type="button" class="btn btn--ghost" data-act="${m.retour ? 'ct-retour' : 'fermer'}">${m.retour ? 'Revenir à l’envoi' : 'Fermer'}</button>`, true);
  }
  /** Une écriture de contact : la liste relue par TF Buddy revient ; sans réponse, l'issue est incertaine et la liste se relit. */
  function ctAppel(corps, texte) {
    const m = st.mo; if (!m || m.type !== 'contacts') { return; }
    m.busy = true; m.err = null; m.info = null; rendre();
    post('contact', Object.assign({ fournisseur: m.f }, corps)).then(d => {
      const F = st.D.fournisseurs, f = F && F.ok ? F.fournisseurs.find(x => x.id === m.f) : null;
      if (f && d.contacts) { f.contacts = d.contacts; } else { delete st.D.fournisseurs; R.fournisseurs(true); }
      m.edit = null; m.retirer = 0; m.info = texte;
      // Depuis la fenêtre d'envoi : on y revient, le nouveau contact choisi.
      if (m.retour && !corps.supprimer && d.contacts && d.contacts.length) { const n = d.contacts.reduce((a, b) => (b.id > a.id ? b : a)); st.mo = { type: 'email', id: m.retour, contact: n.id }; }
    }).catch(e => {
      m.err = e.message;
      if (!e.corps || e.corps.incertain) { m.incertain = true; m.edit = null; m.err = 'Pas de réponse de TF Buddy : issue incertaine. La liste des contacts se relit : vérifiez-la avant de recommencer.'; delete st.D.fournisseurs; R.fournisseurs(true); }
    }).finally(() => { m.busy = false; rendre(); });
  }
  const MILLE = ['kg', 'l', 'lt'];
  /** Les unités de la famille de celle de la matière (masse, volume, pièce), lues dans TF Buddy (`/units`). */
  function unitesDe(x) {
    const U = st.D.unites && st.D.unites.ok ? st.D.unites.unites : [];
    const sienne = U.find(u => u.id === x.idUnite), fam = sienne ? sienne.famille : null;
    const L = fam ? U.filter(u => u.famille === fam) : [];
    return L.length ? L : [{ id: x.idUnite, nom: x.unite }];
  }
  /** Le prix géré par le réseau d'une matière libre (prix conseillé × quantité du colis ; × 1000 en kg ou l) : imposé. */
  function prixGere(x, l) {
    if (!x || x.prixConseille == null || !(+l.taille > 0)) { return null; }
    const u = unitesDe(x).find(u => String(u.id) === String(l.unite || x.idUnite)) || { nom: x.unite };
    return Math.round(x.prixConseille * +l.taille * (MILLE.includes(String(u.nom).toLowerCase()) ? 1000 : 1) * 100) / 100;
  }
  const ligneLibre = m => ({ matiere: '', fournisseur: m ? m.f : '', date: m ? m.date : AUJ(), unite: '', colis: 1, taille: '', prix: '', commentaire: '' });
  const matLibres = () => { const M = st.D.matieres; return M && M.ok ? M.matieres.filter(x => x.source === 'libre').sort((a, b) => a.nom.localeCompare(b.nom)) : []; };
  /** Au moins une ligne complète : matière, fournisseur, colis, quantité, et le prix (saisi, ou géré par le réseau). */
  function libreOk(m) {
    const parId = {}; matLibres().forEach(x => { parId[x.id] = x; });
    return m.lignes.some(l => l.matiere && l.fournisseur && +l.colis > 0 && +l.taille > 0 && (l.prix !== '' || prixGere(parId[l.matiere], l) != null));
  }
  /** À la frappe (colis, quantité, prix) : le bouton et le prix géré changent sans redessiner la fenêtre. Redessiner au
   * « change » remplaçait le champ qu'on venait de cliquer : le premier clic sur « Enregistrer » se perdait (confort 1). */
  /** « Chercher » et « Ajouter le fournisseur » du nouveau fournisseur, activés en place, sans redessiner (05/12/2026, audit complet, part 7, B5). */
  function nfBoutons(nf_) {
    const c = st.el.querySelector('[data-act="nfChercher"]'), a = st.el.querySelector('[data-act="nfCreer"]');
    if (c) { c.disabled = !(nf_.tva && !nf_.busy); }
    if (a) { a.disabled = !(nf_.nom && nf_.tva && !nf_.busy && !nf_.incertain); }
  }
  function libreEtat(m, i) {
    const b = st.el.querySelector('.ach-fen [data-act="libre-ok"]'); if (b) { b.disabled = !libreOk(m) || !!m.busy; }
    const g = st.el.querySelector(`.ach-fen [data-gere="${i}"] b`), l = m.lignes[i];
    if (g && l) { const v = prixGere(matLibres().find(x => String(x.id) === String(l.matiere)), l); g.textContent = v != null ? fE(v) : '—'; }
  }
  /** La confirmation (confort 4, comme manual_open_delivery du panel) : les lignes, et les commandes que TF Buddy crée, une
   * par fournisseur et par date. */
  function libreResume(m) {
    const F = st.D.matieres && st.D.matieres.ok ? st.D.matieres.fournisseurs : [], parId = {}; matLibres().forEach(x => { parId[x.id] = x; });
    const L = m.lignes.filter(l => l.matiere), cmd = new Set(L.map(l => (l.fournisseur || m.f) + '|' + (l.date || m.date)));
    return `<p class="ach-aide">${L.length} ${pl(L.length, 'ligne', 'lignes')} · ${cmd.size} ${pl(cmd.size, 'commande créée', 'commandes créées')} dans TF Buddy, une par fournisseur et par date. Le stock et le prix d’achat se mettent à jour.</p>
      <div class="table-scroll ach-fen-table"><table class="ach-mini"><thead><tr><th>Matière</th><th>Fournisseur</th><th class="num">Quantité</th><th class="num">Prix HT du colis</th><th>Livrée le</th></tr></thead><tbody>${L.map(l => {
        const x = parId[l.matiere] || {}, f = F.find(y => String(y.id) === String(l.fournisseur || m.f)), u = x.id ? (unitesDe(x).find(y => String(y.id) === String(l.unite || x.idUnite)) || {}).nom : '';
        const g = prixGere(x.id ? x : null, l), prix = g != null ? g : l.prix === '' ? null : +l.prix;
        return `<tr><td>${esc(x.nom || '—')}</td><td>${esc(f ? f.nom : '—')}</td><td class="num">${fQ(+l.colis)} × ${fQ(+l.taille)} ${esc(u || '')}</td><td class="num">${fE(prix)}</td><td>${fDA(l.date || m.date)}</td></tr>`;
      }).join('')}</tbody></table></div>`;
  }
  function fenLibre(m) {
    const M = st.D.matieres, F = M && M.ok ? M.fournisseurs.filter(f => f.source === 'libre') : [];
    const mat = matLibres();
    const parId = {}; mat.forEach(x => { parId[x.id] = x; });
    if (m.confirmer) {
      return fen('Confirmer la livraison libre', libreResume(m) + sansMagasin('enregistrer une livraison libre'), `<button type="button" class="btn btn--ghost" data-act="libre-retour"${m.busy ? ' disabled' : ''}>Revenir</button><button type="button" class="btn btn--primary${m.busy ? ' is-busy' : ''}" data-act="libre-confirmer"${m.busy ? ' disabled' : ''}>Enregistrer la livraison</button>`, true);
    }
    const ligne = (l, i) => {
      const x = parId[l.matiere], g = prixGere(x, l);
      return `<tr><td><select class="input ach-sel" data-champ="liMat" data-id="${i}"><option value="">Choisir</option>${mat.map(y => `<option value="${y.id}"${String(y.id) === String(l.matiere) ? ' selected' : ''}>${esc(y.nom)}</option>`).join('')}</select></td>
          <td>${selFour(F, 'liFl', l.fournisseur, 'Choisir').replace('data-champ="liFl"', `data-champ="liFl" data-id="${i}"`)}</td>
          <td><input type="date" data-champ="liDl" data-id="${i}" value="${esc(l.date)}" max="${AUJ()}"></td>
          <td class="num"><input type="number" min="1" step="1" class="ach-court" data-champ="liColis" data-id="${i}" value="${esc(l.colis)}"></td>
          <td class="num"><input type="number" min="0" step="any" class="ach-court" data-champ="liTaille" data-id="${i}" value="${esc(l.taille)}">${x ? `<select class="input ach-sel ach-u-sel" data-champ="liU" data-id="${i}" aria-label="Unité">${unitesDe(x).map(u => `<option value="${u.id}"${String(u.id) === String(l.unite || x.idUnite) ? ' selected' : ''}>${esc(u.nom)}</option>`).join('')}</select>` : ''}</td>
          <td class="num">${x && x.prixConseille != null ? `<span data-gere="${i}"><b>${g != null ? fE(g) : '—'}</b><span class="sub">prix du réseau</span></span>` : `<input type="number" min="0" step="0.01" class="ach-court" data-champ="liPrix" data-id="${i}" value="${esc(l.prix)}">`}</td>
          <td>${m.lignes.length > 1 ? `<button type="button" class="btn btn--sm btn--icon" data-act="liRetirer" data-v="${i}" aria-label="Retirer la ligne">${SVG(ICO.x)}</button>` : ''}</td></tr>
        <tr class="ach-sous"><td colspan="7"><input class="input" data-champ="liCom" data-id="${i}" maxlength="250" value="${esc(l.commentaire)}" placeholder="Commentaire (facultatif)" aria-label="Commentaire de la ligne ${i + 1}"></td></tr>`;
    };
    const nf_ = m.nf;
    const nouveau = !nf_ ? `<button type="button" class="linklike" data-act="liNouveauF">+ nouveau fournisseur</button>` : `<div class="ach-nf"><div class="ach-lab">Nouveau fournisseur libre</div>
        <div class="ach-ligne"><label class="field">N° de TVA <input class="input" data-champ="nfTva" value="${esc(nf_.tva)}" placeholder="BE0123456789"></label><button type="button" class="btn btn--sm${nf_.busy === 'tva' ? ' is-busy' : ''}" data-act="nfChercher"${nf_.tva && !nf_.busy ? '' : ' disabled'}>Chercher</button>
        <label class="field">Nom <input class="input" data-champ="nfNom" value="${esc(nf_.nom)}"></label></div>
        <div class="ach-ligne"><label class="field">Rue <input class="input" data-champ="nfRue" value="${esc(nf_.rue)}"></label><label class="field">N° <input class="input ach-court" data-champ="nfNumero" value="${esc(nf_.numero)}"></label>
        <label class="field">Code postal <input class="input ach-court" data-champ="nfCp" value="${esc(nf_.cp)}"></label><label class="field">Ville <input class="input" data-champ="nfVille" value="${esc(nf_.ville)}"></label></div>
        <div class="ach-ligne"><label class="field">E-mail <input class="input" type="email" data-champ="nfEmail" value="${esc(nf_.email)}"></label><label class="field">Téléphone <input class="input" data-champ="nfTel" value="${esc(nf_.tel)}"></label><label class="field">Site <input class="input" data-champ="nfSite" value="${esc(nf_.site)}" placeholder="www…"></label></div>
        <div class="ach-ligne"><label class="field">IBAN <input class="input" data-champ="nfIban" value="${esc(nf_.iban)}" autocomplete="off"></label><label class="field">Main-d’œuvre par défaut <input class="input ach-court" type="number" min="0" step="0.01" data-champ="nfMoTemps" value="${esc(nf_.moTemps)}" aria-label="Temps de main-d’œuvre par défaut, en heures"> h à <input class="input ach-court" type="number" min="0" step="0.01" data-champ="nfMoTaux" value="${esc(nf_.moTaux)}" aria-label="Taux de main-d’œuvre par défaut, en euros de l’heure"> €/h</label></div>
        <div class="ach-ligne"><label class="field">Note <input class="input" data-champ="nfNote" value="${esc(nf_.note)}" maxlength="500"></label><span class="ach-sp"></span>
        <button type="button" class="linklike" data-act="nfAnnuler">annuler</button><button type="button" class="btn btn--sm btn--primary${nf_.busy === 'creer' ? ' is-busy' : ''}" data-act="nfCreer"${nf_.nom && nf_.tva && !nf_.busy && !nf_.incertain ? '' : ' disabled'}>Ajouter le fournisseur</button></div>
        ${nf_.err ? `<p class="${nf_.incertain ? 'ach-ko' : 'ach-ko'}">${esc(nf_.err)}</p>` : nf_.info ? `<p class="ach-aide">${esc(nf_.info)}</p>` : ''}</div>`;
    const corps = !M ? '<p class="ach-aide">Lecture des matières…</p>'
      : `<p class="ach-aide">Un achat sans commande : des matières libres, chacune avec son fournisseur libre et sa date. Le stock et le prix d’achat se mettent à jour à l’enregistrement ; le prix d’une matière gérée par le réseau est imposé.</p>
        ${F.length ? '' : '<p class="ach-ko">Le magasin n’a aucun fournisseur libre dans TF Buddy : ajoutez-en un.</p>'}
        <div class="ach-ligne"><label class="field">Fournisseur par défaut ${selFour(F, 'liF', m.f, 'Choisir')}</label><label class="field">Livrée le <input type="date" data-champ="liDate" value="${esc(m.date)}" max="${AUJ()}"></label>${nouveau}</div>
        <div class="table-scroll"><table class="ach-mini ach-libre"><thead><tr><th>Matière</th><th>Fournisseur</th><th>Livrée le</th><th class="num">Colis</th><th class="num">Quantité par colis</th><th class="num">Prix HT du colis</th><th></th></tr></thead><tbody>${m.lignes.map(ligne).join('')}</tbody></table></div>
        <button type="button" class="linklike" data-act="liAjouter">+ une ligne</button>${sansMagasin('enregistrer une livraison libre')}`;
    const ok = libreOk(m);
    return fen('Livraison libre', corps, `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn btn--primary${m.busy ? ' is-busy' : ''}" data-act="libre-ok"${ok && !m.busy ? '' : ' disabled'}>Enregistrer la livraison</button>`, true);
  }
  /** Le nouveau fournisseur libre : la TVA cherchée dans VIES (par TF Buddy), puis créé dans TF Buddy et choisi. */
  function nfAppel(action, corps, quoi) {
    const m = st.mo, n = m && m.nf; if (!n) { return; }
    n.busy = quoi; n.err = null; n.info = null; rendre();
    post(action, corps).then(d => {
      if (action === 'fournisseur-tva') {
        if (d.valide && d.societe) { Object.keys(d.societe).forEach(k => { if (d.societe[k]) { n[k] = d.societe[k]; } }); n.tva = d.tva; n.info = 'Société trouvée dans VIES.'; } else { n.err = 'VIES ne connaît pas ce numéro de TVA.'; }
        return;
      }
      const f = d.fournisseur;
      if (f && st.D.matieres && st.D.matieres.ok) { st.D.matieres.fournisseurs.push(f); }
      if (f) { m.f = String(f.id); m.lignes.forEach(l => { if (!l.fournisseur) { l.fournisseur = m.f; } }); }
      m.nf = null; delete st.D.fournisseurs;
    }).catch(e => {
      n.err = e.message;
      if (!e.corps || e.corps.incertain) { n.incertain = true; n.err = 'Pas de réponse de TF Buddy : issue incertaine. Relisez la liste des fournisseurs avant de recommencer.'; R.matieres(true); }
    }).finally(() => { if (m.nf) { m.nf.busy = null; } rendre(); });
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  function vueHtml() {
    const o = st.onglet;
    const corps = st.page === 'hors' ? pageHors() : o === 'tarifs' ? pageTarifs() : o === 'fournisseurs' ? pageFournisseurs() : o === 'appels' ? pageAppels() : o === 'cours' ? pageCours() : o === 'nouvelle' ? pageNouvelle()
      : o === 'recues' ? pageRecues() : o === 'demandes' ? pageDemandes() : o === 'stock' ? pageStock() : o === 'inventaire' ? pageInventaire() : o === 'historique' ? pageHistorique() : pageMatieres();
    const lecture = Object.keys(st.lit).length > 0;
    return `<div class="ach${st.tel ? ' ach-tel' : ''}">${lecture ? '<div class="ach-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>${fenCourante()}`;
  }
  /*
   * Le rendu sans remplacer les champs (05/12/2026, audit complet, part 7, B4). Au « change » d'un champ (livré, colis,
   * compté), redessiner toute la vue remplaçait le champ que l'on venait de cliquer : le clic tombait sur un nœud retiré, la
   * saisie suivante se perdait. La vue est recalculée hors du document, puis seuls les textes, attributs, valeurs et nœuds
   * qui changent sont repris ; un champ qui reste à sa place reste le même nœud, le focus et le clic qui suivent tiennent.
   */
  const cleNoeud = n => n.nodeType !== 1 ? '#' + n.nodeType : [n.nodeName, n.id, n.getAttribute('data-champ'), n.getAttribute('data-id'), n.getAttribute('data-act')].join('|');
  function reprendre(a, b) {
    if (a.nodeType !== 1) { if (a.nodeValue !== b.nodeValue) { a.nodeValue = b.nodeValue; } return; }
    for (const x of Array.from(a.attributes)) { if (!b.hasAttribute(x.name)) { a.removeAttribute(x.name); } }
    for (const x of Array.from(b.attributes)) { if (a.getAttribute(x.name) !== x.value) { a.setAttribute(x.name, x.value); } }
    if (a.nodeName === 'INPUT' && a.type !== 'file') {
      if (a.type === 'checkbox' || a.type === 'radio') { if (a.checked !== b.checked) { a.checked = b.checked; } } else if (a.value !== b.value) { a.value = b.value; }
    }
    if (a.nodeName === 'TEXTAREA') { if (a.value !== b.value) { a.value = b.value; } return; }
    reprendreEnfants(a, b);
    if (a.nodeName === 'SELECT' && a.value !== b.value) { a.value = b.value; }
  }
  function reprendreEnfants(a, b) {
    const A = Array.from(a.childNodes), B = Array.from(b.childNodes);
    let i = 0;
    for (let j = 0; j < B.length; j++) {
      const n = B[j], k = cleNoeud(n), v = A[i];
      if (v && cleNoeud(v) === k) { reprendre(v, n); i++; }
      else if (A[i + 1] && cleNoeud(A[i + 1]) === k) { v.remove(); reprendre(A[i + 1], n); i += 2; }   // un nœud en moins
      else if (v && B[j + 1] && cleNoeud(B[j + 1]) === cleNoeud(v)) { a.insertBefore(n, v); }   // un nœud en plus
      else if (v) { a.replaceChild(n, v); i++; }
      else { a.appendChild(n); }
    }
    while (i < A.length) { A[i].remove(); i++; }
  }
  function rendreEnPlace() {
    if (!st.el || !st.el.firstElementChild) { rendre(); return; }
    const t = document.createElement('div');
    t.innerHTML = vueHtml();
    reprendreEnfants(st.el, t);
  }
  function rendre() {
    if (!st.el) { return; }
    const actif = document.activeElement, id = actif && st.el.contains(actif) && actif.id ? actif.id : null, pos = id && actif.selectionStart != null ? actif.selectionStart : null;
    const champ = actif && st.el.contains(actif) && actif.dataset && actif.dataset.champ ? [actif.dataset.champ, actif.dataset.id || ''] : null;
    st.el.innerHTML = vueHtml();
    const re = id ? st.el.querySelector('#' + id) : champ ? st.el.querySelector(`[data-champ="${champ[0]}"]${champ[1] ? `[data-id="${champ[1]}"]` : ''}`) : null;
    if (re) { re.focus(); if (pos != null && re.setSelectionRange) { try { re.setSelectionRange(pos, pos); } catch (e) { /* champ sans curseur */ } } }
  }
  function allerOnglet(o) {
    if (!ONGLETS[st.page].some(x => x[0] === o)) { return; }
    st.onglet = o; st.msg = null; st.mo = null; st.q = ''; st.ao = null;
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id != null ? a.dataset.id : null, v = a.dataset.v, m = st.mo;
    if (act === 'fermer-fond') { if (ev.target === a && !(m && m.busy)) { st.mo = null; rendre(); } return; }
    if (a.tagName === 'TR' && ev.target.closest('select, button, a, input')) { return; }
    if (a.tagName === 'LABEL') { return; }
    ev.preventDefault();
    switch (act) {
      case 'fermer': if (!(m && m.busy)) { st.mo = null; rendre(); } break;
      case 'relire': st.D = {}; st.err = {}; rendre(); charger(true); break;
      case 'tfb-connecter': C.connecter(() => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); break;
      case 'onglet': allerOnglet(v); break;
      case 'ao-ouvrir': { const A = st.D.appels, a = A && A.ok ? A.appels.find(x => x.id === +id) : null; if (a) { aoOuvrir(a); st.msg = null; rendre(); window.scrollTo(0, 0); } break; }
      case 'ao-fermer': st.ao = null; st.msg = null; rendre(); break;
      case 'ao-preparer': ecrire('appel-offres', { action: 'preparer', mots: st.aoMots }, d => ({ texte: 'Brouillon prêt : relisez-le avant de l’envoyer.' + (d.ecartees && d.ecartees.length ? ' Écartées (centrale) : ' + d.ecartees.join(', ') + '.' : '') + (d.introuvables && d.introuvables.length ? ' Sans matière libre : ' + d.introuvables.join(', ') + '.' : ''), att: !!((d.ecartees || []).length || (d.introuvables || []).length) }), d => { st.aoMots = ''; aoApres(d); }); break;
      case 'ao-ligne-x': st.ao.lignes.splice(+id, 1); st.ao.sur = false; rendre(); break;
      case 'ao-dest-x': st.ao.destinataires.splice(+id, 1); st.ao.sur = false; rendre(); break;
      case 'ao-dest-plus': { const e = st.ao.email.trim().toLowerCase();
        if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(e)) { st.msg = { err: 'Adresse e-mail illisible.' }; }
        else if (st.ao.destinataires.some(d => d.email === e)) { st.msg = { err: 'Cette adresse est déjà dans la liste.' }; }
        else { st.ao.destinataires.push({ email: e, nom: st.ao.nom.trim(), idFournisseur: 0, envoyeLe: null, erreur: null }); st.ao.nom = ''; st.ao.email = ''; st.ao.sur = false; st.msg = null; }
        rendre(); break; }
      case 'ao-enregistrer': ecrire('appel-offres', Object.assign({ action: 'enregistrer' }, aoCorps()), 'Brouillon enregistré.', aoApres); break;
      case 'ao-sur': st.ao.sur = true; rendre(); break;
      case 'ao-non': st.ao.sur = false; rendre(); break;
      case 'ao-envoyer': ecrire('appel-offres', Object.assign({ action: 'envoyer' }, st.ao.statut === 'brouillon' ? aoCorps() : { id: st.ao.id, destinataires: aoCorps().destinataires }),
        d => ({ texte: d.partis + ' ' + pl(d.partis, 'e-mail parti', 'e-mails partis') + (d.echecs ? ', ' + d.echecs + ' en échec (voir la colonne Envoi)' : '') + '. Les réponses arriveront dans Boîte mail.', att: !!d.echecs }), aoApres); break;
      case 'ao-clore': ecrire('appel-offres', { action: 'clore', id: st.ao.id }, 'Appel d’offres clos.', aoApres); break;
      case 'ao-supprimer': ecrire('appel-offres', { action: 'supprimer', id: st.ao.id }, 'Brouillon supprimé.', () => { st.ao = null; delete st.D.appels; R.appels(true); }); break;
      case 'cat': { const k = st.onglet + '|' + v, ouv = a.classList.contains('ferme'); st.ouv[k] = ouv; rendre(); break; }
      case 'plus': { const k = st.onglet + '|' + v; st.plus[k] = (st.plus[k] || PAS) + PAS * 3; rendre(); break; }
      case 'recettes': st.recettes = st.recettes === +id ? null : +id; rendre(); break;
      case 'evo': st.evo = st.evo === id ? null : id; rendre(); break;
      case 'tarVue': st.tarVue = v; rendre(); break;
      case 'pdf': pdf(a.dataset.type, id, a.dataset.doc); break;
      // En cours, la réception.
      case 'receptionner': st.rec = { id: +id, livres: {}, prix: {}, quand: maintenant() }; st.msg = null; rendre(); R.commande(+id, true); window.scrollTo(0, 0); break;
      case 'rec-fermer': st.rec = null; st.msg = null; rendre(); break;
      case 'livre': { const r = st.rec, D = st.D['commande|' + r.id], l = D && D.lignes.find(x => (x.cle || 'm' + x.id) === id); if (!l) { break; } const n = r.livres[id] != null ? r.livres[id] : Math.round(l.enRoute); r.livres[id] = Math.max(0, n + (+v)); rendre(); break; }
      case 'rec-valider': {
        const r = st.rec, nr = !!(st.msg && st.msg.corps && st.msg.corps.nonRelies);
        ecrire('receptionner', { id: r.id, livres: r.livres, prix: r.prix, quand: r.quand, confirmer: nr }, d => {
          // Ce que TF Buddy dit de la réception : le prix de revient recalculé ou non, les produits laissés de côté.
          const ex = d.exclus || [], att = d.recalcul === false || ex.length > 0;
          return { att, texte: 'Commande réceptionnée' + (d.ecarts ? ', ' + d.ecarts + ' ' + pl(d.ecarts, 'écart', 'écarts') + ' : réclamez-les depuis Reçues' : '') + '.'
            + (d.recalcul === false ? ' TF Buddy n’a pas recalculé le prix de revient des recettes.' : '')
            + (ex.length ? ' Laissés de côté (sans matière au magasin) : ' + ex.join(', ') + '.' : '') };
        },
          () => { st.rec = null; delete st.D.commandes; delete st.D.stock; R.commandes(true); });
        break;
      }
      case 'email': st.mo = { type: 'email', id: +id, contact: 0 }; rendre(); R.fournisseurs().then(() => { const F = st.D.fournisseurs, o = st.D.commandes.enCours.find(x => x.id === +id), f = F && F.ok && o ? F.fournisseurs.find(x => x.id === o.idFournisseur) : null; if (st.mo && st.mo.type === 'email' && f && f.contacts.length === 1) { st.mo.contact = f.contacts[0].id; rendre(); } }); break;
      case 'moContact': m.contact = +v; rendre(); break;
      case 'email-contact': st.mo = { type: 'contacts', f: +id, edit: { nom: '', tel: '', email: '', langue: 'fr', note: '' }, retour: m ? m.id : 0 }; rendre(); R.fournisseurs(); break;
      case 'contacts': st.mo = { type: 'contacts', f: +id, edit: null }; rendre(); R.fournisseurs(); break;
      case 'ct-ajouter': m.edit = { nom: '', tel: '', email: '', langue: 'fr', note: '' }; m.info = null; m.err = null; rendre(); break;
      case 'ct-modifier': { const F = st.D.fournisseurs, f = F && F.ok ? F.fournisseurs.find(x => x.id === m.f) : null, k = f ? f.contacts.find(x => x.id === +id) : null; if (k) { m.edit = Object.assign({}, k); m.info = null; m.err = null; m.retirer = 0; rendre(); } break; }
      case 'ct-annuler': m.edit = null; m.err = null; rendre(); break;
      case 'ct-enregistrer': {
        const e = m.edit; if (!e) { break; }
        if (!String(e.nom || '').trim() || !String(e.tel || '').trim() || !String(e.email || '').trim()) { m.err = 'Il faut le nom, le téléphone et l’e-mail du contact.'; rendre(); break; }
        ctAppel({ id: e.id || 0, nom: e.nom, tel: e.tel, email: e.email, langue: e.langue || 'fr', note: e.note || '' }, e.id ? 'Contact modifié.' : 'Contact ajouté.'); break;
      }
      case 'ct-retirer': m.retirer = +id; m.edit = null; rendre(); break;
      case 'ct-retirer-non': m.retirer = 0; rendre(); break;
      case 'ct-retirer-ok': ctAppel({ id: +id, supprimer: true }, 'Contact retiré.'); break;
      case 'ct-retour': st.mo = { type: 'email', id: m.retour, contact: 0 }; rendre(); break;
      case 'lot-fermer': st.lot = 0; rendre(); break;
      case 'lot-lu': { const id_ = st.lot; st.mo = { type: 'confirmer', titre: 'Prendre connaissance du changement de prix', texte: 'TF Buddy note, à votre nom, que vous avez vu ces nouveaux prix. Les prix eux-mêmes ne changent pas.', bouton: 'J’ai pris connaissance', faire: () => ecrire('lot-lu', { id: id_ }, 'Changement de prix : pris connaissance.', () => R.lot(id_, true)) }; rendre(); break; }
      case 'email-ok': ecrire('email', { id: m.id, contact: m.contact }, 'La commande est partie par e-mail.', () => R.commandes(true)); break;
      case 'suivi': st.suivi = st.suivi === +id ? null : +id; rendre(); if (st.suivi) { R.execution(st.suivi); } break;
      case 'k-archiver': { const k = (st.D.commandes.complements || []).find(x => x.id === +id) || {}; st.mo = { type: 'confirmer', titre: 'Archiver la commande complémentaire', texte: `La commande complémentaire ${esc(k.cle || '')} de ${esc(k.fournisseur || 'votre fournisseur')} sort de la liste.`, bouton: 'Archiver', danger: true, faire: () => ecrire('complement-archiver', { id: +id }, 'Commande complémentaire archivée.', () => R.commandes(true)) }; rendre(); break; }
      case 'recues-plus': st.nR += 100; rendre(); break;
      case 'archiver': { const o = st.D.commandes.enCours.find(x => x.id === +id) || {}; st.mo = { type: 'confirmer', titre: 'Archiver la commande', texte: `La commande ${esc(o.cle || '')} à ${esc(o.fournisseur || '')} sort des commandes en cours, sans être réceptionnée. Le fournisseur n’en est pas averti.`, bouton: 'Archiver', danger: true, faire: () => ecrire('archiver', { id: +id }, 'Commande archivée.', () => R.commandes(true)) }; rendre(); break; }
      case 'confirmer': if (m && m.faire) { m.faire(); } break;
      case 'libre': st.mo = { type: 'libre', f: '', date: AUJ(), lignes: [ligneLibre(null)], nf: null }; rendre(); R.matieres(); R.unites(); break;
      case 'liAjouter': m.lignes.push(ligneLibre(m)); rendre(); break;
      case 'liRetirer': m.lignes.splice(+v, 1); rendre(); break;
      case 'liNouveauF': m.nf = { tva: '', nom: '', rue: '', numero: '', cp: '', ville: '', email: '', tel: '', site: '', iban: '', moTemps: '', moTaux: '', note: '', busy: null, err: null, info: null, incertain: false }; rendre(); break;
      case 'nfAnnuler': m.nf = null; rendre(); break;
      case 'nfChercher': nfAppel('fournisseur-tva', { tva: m.nf.tva }, 'tva'); break;
      case 'nfCreer': { const n = m.nf; nfAppel('fournisseur-libre', { tva: n.tva, nom: n.nom, rue: n.rue, numero: n.numero, cp: n.cp, ville: n.ville, email: n.email, tel: n.tel, site: n.site, iban: n.iban, moTemps: n.moTemps, moTaux: n.moTaux, note: n.note }, 'creer'); break; }
      case 'libre-ok': m.confirmer = true; m.err = null; rendre(); break;
      case 'libre-retour': m.confirmer = false; rendre(); break;
      case 'libre-confirmer': ecrire('livraison-libre', { fournisseur: +m.f || 0, date: m.date, lignes: m.lignes.filter(l => l.matiere).map(l => ({ matiere: +l.matiere, fournisseur: +l.fournisseur || 0, date: l.date, unite: +l.unite || 0, colis: +l.colis, taille: +l.taille, prix: l.prix === '' ? null : +l.prix, commentaire: l.commentaire })) },
        d => 'Livraison libre enregistrée : ' + d.lignes + ' ' + pl(d.lignes, 'ligne', 'lignes') + (d.fournisseurs ? ' chez ' + d.fournisseurs + ' ' + pl(d.fournisseurs, 'fournisseur', 'fournisseurs') : '') + ' ; le stock est à jour.', () => { delete st.D.stock; }); break;
      // Reçues.
      case 'detail': st.detail = st.detail === +id ? null : +id; rendre(); if (st.detail) { R.livree(st.detail); } break;
      case 'reclamer': if (st.aller) { st.aller('reclamation', { matiere: +id, livraison: +v }); } break;
      // Demandes d'achat.
      // La période, le début et les ventes de la demande, et plus « 7 jours à 100 % » (05/12/2026, audit complet, part 7, B15).
      case 'dem-commander': { nvInit(); const C = st.D.commandes, d = C && (C.demandes || []).find(x => x.id === +id) || {}; Object.assign(st.nv, { demande: +id, colis: {}, tout: false, jours: d.jours > 0 ? Math.min(JOURS_MAX, d.jours) : st.nv.jours, debut: /^\d{4}-\d{2}-\d{2}$/.test(d.debut || '') ? d.debut : st.nv.debut, ventes: d.ventes > 0 ? Math.min(VENTES[1], Math.max(VENTES[0], d.ventes)) : st.nv.ventes }); allerOnglet('nouvelle'); break; }
      case 'dem-cloturer': st.mo = { type: 'confirmer', titre: 'Clôturer la demande d’achat', texte: 'La demande passe « réalisée » dans TF Buddy et sort de la liste. Rien n’est commandé.', bouton: 'Clôturer', faire: () => ecrire('demande-cloturer', { id: +id }, 'Demande d’achat clôturée.', () => R.commandes(true)) }; rendre(); break;
      case 'cloturer-vieilles': { const n = st.D.commandes ? st.D.commandes.vieilles : 0; st.mo = { type: 'confirmer', titre: 'Clôturer les demandes de plus d’un mois', texte: `${n} ${pl(n, 'demande d’achat en attente depuis plus de 30 jours passe', 'demandes d’achat en attente depuis plus de 30 jours passent')} « réalisée${n > 1 ? 's' : ''} » dans TF Buddy. Rien n’est commandé.`, bouton: 'Clôturer ' + n, faire: () => ecrire('demandes-cloturer', {}, d => d.cloturees + ' ' + pl(d.cloturees, 'demande clôturée', 'demandes clôturées') + (d.restantes ? ', ' + d.restantes + ' refusée(s) par TF Buddy' : '') + '.', () => R.commandes(true)) }; rendre(); break; }
      // Nouvelle commande.
      case 'colis': { const D = st.D[cleBesoin()], l = D && D.lignes.find(x => x.id === +id); if (!l) { break; } st.nv.colis[l.id] = Math.min(l.plafond != null ? l.plafond : Infinity, Math.max(0, nvColis(l) + (+v))); rendre(); break; }
      case 'nv-tout': st.nv.tout = !st.nv.tout; rendre(); break;
      case 'nv-sans-demande': Object.assign(st.nv, { demande: 0, colis: {} }); rendre(); R.besoin(); break;
      case 'nv-commander': case 'nv-demande': {
        const n = st.nv, D = st.D[cleBesoin()];
        const lignes = D.lignes.filter(l => nvColis(l) > 0).map(l => ({ matiere: l.id, colis: nvColis(l) }));
        const corps = { fournisseur: n.f, jours: n.jours, debut: n.debut, ventes: n.ventes, livraison: n.date, lignes, demande: act === 'nv-commander' ? n.demande || 0 : 0 };
        ecrire(act === 'nv-commander' ? 'commander' : 'demande', corps, act === 'nv-commander' ? 'Commande passée à ' + nomFour(n.f) + ' pour le ' + fDA(n.date) + '.' : 'Demande d’achat enregistrée.',
          () => { st.nv = null; delete st.D.commandes; Object.keys(st.D).filter(k => k.startsWith('besoin|')).forEach(k => delete st.D[k]); allerOnglet(act === 'nv-commander' ? 'cours' : 'demandes'); });
        break;
      }
      case 'aller-stock-faux': st.stF = 'faux'; if (st.aller) { st.aller('stock', { onglet: 'stock', filtre: 'faux' }); } break;
      // Stock et inventaires.
      case 'stF': st.stF = v; rendre(); break;
      case 'minimum': { const l = st.D.stock.lignes.find(x => x.id === +id); st.mo = { type: 'minimum', id: +id, v: l && l.etat !== 'faux' ? l.mini : '' }; rendre(); break; }
      // Un champ vide n'enregistre plus 0 sans le dire : 0 seulement tapé (05/12/2026, audit complet, part 7, B11).
      case 'minimum-ok': if (String(m.v).trim() === '') { m.err = 'Indiquez le minimum par jour (0 : pas de minimum).'; rendre(); break; } ecrire('minimum', { matiere: m.id, minimum: +m.v }, 'Minimum enregistré.', () => R.stock(true)); break;
      case 'invMode': st.inv.mode = v; invGarder(); rendre(); break;
      case 'invColis': { const k = st.D.stock && st.D.stock.colis && st.D.stock.colis[id]; if (!k) { break; } const c = st.inv.comptes[id]; st.inv.comptes[id] = Math.round(((c != null && c !== '' ? +c : 0) + k.taille) * 1000) / 1000; invGarder(); rendre(); break; }
      case 'invCat': { const c = invCats(st.D.stock), i = c.indexOf(st.inv.cat) + (+v); if (c[i]) { st.inv.cat = c[i]; invGarder(); rendre(); window.scrollTo(0, 0); } break; }
      case 'invRaz': invLignes(st.D.stock).filter(l => l.cat === st.inv.cat).forEach(l => { delete st.inv.comptes[l.id]; }); invGarder(); rendre(); break;   // Hors stock aussi (05/12/2026, audit complet, part 7, B7)
      case 'invToutRaz': st.mo = { type: 'confirmer', titre: 'Tout effacer', texte: 'Les quantités comptées et les codes scannés sur cet appareil s’effacent. Rien n’est envoyé à TF Buddy.', bouton: 'Tout effacer', danger: true, faire: () => { Object.assign(st.inv, { comptes: {}, codes: [], lus: null, inconnus: [] }); invGarder(); st.mo = null; rendre(); } }; rendre(); break;
      case 'invResume': st.mo = { type: 'resume' }; rendre(); break;
      case 'invValider': {
        // Au scanner, seuls les codes partent (TF Buddy les relit, une ligne par code) ; à la saisie, les quantités comptées.
        const v_ = st.inv, sc = v_.mode === 'scanner', modif = sc && v_.modifier;
        // Le message reprend le compte du résumé (les matières qui passent à 0 : celles qui changent, confort 2) ; le PDF de
        // l'inventaire s'ouvre ensuite, comme au panel (confort 3).
        ecrire(modif ? 'inventaire-modifier' : 'inventaire', sc ? { type: 'SCANNER', codes: v_.codes, id: v_.modifier || 0, stock: !modif || m.stock !== false } : { type: 'MANUAL', comptes: v_.comptes },
          d => (modif ? 'Dernier inventaire modifié : ' : 'Inventaire validé : ') + d.comptees + ' ' + pl(d.comptees, 'matière comptée', 'matières comptées') + (d.aZero ? ', ' + d.aZero + ' ' + pl(d.aZero, 'passe', 'passent') + ' à 0' : '') + (d.stock === false ? ', stock inchangé' : '') + '.',
          d => { Object.assign(st.inv, { comptes: {}, codes: [], lus: null, inconnus: [], modifier: 0 }); invGarder(); delete st.D.inventaires; R.stock(true); if (d.id) { pdf('inventaire', d.id); } });
        break;
      }
      case 'invModifier': R.inventaire(+id).then(() => {
        const D = st.D['inventaire|' + id]; if (!D || !D.ok) { return; }
        invInit();
        const codes = []; (D.codes || []).forEach(c => { for (let k = 0; k < Math.max(1, Math.round(c.colis || 1)); k++) { codes.push(c.code); } });
        Object.assign(st.inv, { mode: 'scanner', codes, lus: null, inconnus: [], modifier: +id }); invGarder();
        allerOnglet('inventaire');
      }); break;
      case 'invSansModif': Object.assign(st.inv, { codes: [], lus: null, inconnus: [], modifier: 0 }); invGarder(); rendre(); break;
      case 'codeX': st.inv.codes.splice(+v, 1); st.inv.lus = null; st.inv.inconnus = []; invGarder(); rendre(); break;
      case 'codes': codesReconnaitre(); break;
      case 'codesRaz': Object.assign(st.inv, { codes: [], lus: null, inconnus: [] }); invGarder(); rendre(); break;
      case 'hpNouvelle': st.hp = null; rendre(); break;
      case 'hpRelancer': {
        const h = st.hp; h.err = null;
        ecrire('hors-produit', { relance: h.relance, photos: h.photos }, d => d.annexes && d.annexes.finalisee ? 'Photos envoyées : la réclamation n° ' + d.id + ' est finalisée.' : { att: true, texte: 'TF Buddy n’a toujours pas pris les photos.' },
          d => { st.hp = d.annexes && d.annexes.finalisee ? null : Object.assign(h, { photos: [] }); R.hors(true); });
        break;
      }
      case 'hist': st.hist = st.hist === +id ? null : +id; rendre(); if (st.hist) { R.inventaire(st.hist); } break;
      case 'invAnnuler': st.mo = { type: 'confirmer', titre: 'Annuler le dernier inventaire', texte: 'Le stock revient à ce qu’il était avant cet inventaire, dans TF Buddy.', bouton: 'Annuler l’inventaire', danger: true, faire: () => ecrire('inventaire-annuler', {}, 'Dernier inventaire annulé : le stock d’avant est revenu.', () => { R.inventaires(true); delete st.D.stock; }) }; rendre(); break;
      // Hors produit.
      case 'hpMotif': st.hp.motif = v; rendre(); break;
      case 'hpPhotoX': st.hp.photos.splice(+v, 1); rendre(); break;
      case 'hpEnvoyer': {
        const h = st.hp; h.err = null;
        ecrire('hors-produit', { fournisseur: +h.f, commande: +h.cmd || 0, motif: h.motif, texte: h.texte.trim(), photos: h.photos },
          d => d.annexes && !d.annexes.finalisee ? { att: true, texte: 'Réclamation n° ' + d.id + ' enregistrée, mais TF Buddy n’a pas pris les photos : renvoyez-les.' } : 'Réclamation envoyée' + (d.id ? ' (n° ' + d.id + ')' : '') + '.',
          d => { st.hp = d.annexes && !d.annexes.finalisee && d.id ? { f: '', cmd: '', motif: '', texte: '', photos: [], err: null, relance: d.id } : null; R.hors(true); });
        break;
      }
    }
  }
  /** Les champs dont un geste rend « input » et « change » à la fois : seul le « change » compte. */
  const unGeste = t => !!t && (t.tagName === 'SELECT' || ['file', 'checkbox', 'radio'].includes(t.type));
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ;
    // Les recherches se rendent à la frappe ; leur « change » (au remplacement du champ par le rendu, sous Chromium) ne
    // rend pas une seconde fois : il cassait le rendu en cours, la recherche ne gardait que la 1re lettre et perdait le
    // curseur (Matières, Tarifs, Stock ; audit fonctionnel du 04/12/2026, 6).
    if (t.id === 'ach-q') { if (ev.type === 'input') { st.q = t.value; rendre(); } return; }
    if (t.id === 'ach-iq') { if (ev.type === 'input') { st.iq = t.value; rendre(); } return; }
    if (!c) { return; }
    const val = t.value, m = st.mo, change = ev.type === 'change';
    switch (c) {
      case 'four': st.four = val; rendre(); break;
      case 'aoMots': st.aoMots = val; { const b = st.el.querySelector('[data-act="ao-preparer"]'); if (b) { b.disabled = !val.trim() || st.busy; } } break;
      case 'aoQ': if (st.ao) { const n = parseFloat(val.replace(',', '.')); st.ao.lignes[+t.dataset.id].quantite = isFinite(n) && n > 0 ? n : null; st.ao.sur = false; } break;
      case 'aoNom': if (st.ao) { st.ao.nom = val; } break;
      case 'aoEmail': if (st.ao) { st.ao.email = val; } break;
      case 'aoObjet': if (st.ao) { st.ao.objet = val; } break;
      case 'aoAvant': if (st.ao) { st.ao.repondreAvant = val; } break;
      case 'aoMessage': if (st.ao) { st.ao.message = val; } break;
      case 'src': st.src = val; rendre(); break;
      case 'ctNom': case 'ctTel': case 'ctEmail': case 'ctLangue': case 'ctNote': if (m && m.edit) { m.edit[{ ctNom: 'nom', ctTel: 'tel', ctEmail: 'email', ctLangue: 'langue', ctNote: 'note' }[c]] = val; } break;
      case 'tarF': if (change) { st.tarF = +val; st.tarVue = null; st.evo = null; rendre(); R.tarifs(st.tarF); } break;
      case 'quand': if (st.rec) { st.rec.quand = val; } break;
      // Livré, prix, colis, compté : la vue reprise en place, sans remplacer le champ cliqué ensuite (05/12/2026, audit complet, part 7, B4).
      case 'livre': if (change && st.rec && val !== '') { st.rec.livres[t.dataset.id] = Math.max(0, Math.round(+val)); rendreEnPlace(); } break;
      case 'prix': if (change && st.rec && val !== '' && +val >= 0) { st.rec.prix[t.dataset.id] = Math.round(+val * 100) / 100; rendreEnPlace(); } break;
      case 'matF': if (change) { st.matF = +val || 0; st.nR = 50; st.detail = null; rendre(); R.commandes(true); } break;
      case 'colis': if (change && val !== '') { const D = st.D[cleBesoin()], l = D && D.lignes.find(x => x.id === +t.dataset.id); st.nv.colis[+t.dataset.id] = Math.min(l && l.plafond != null ? l.plafond : Infinity, Math.max(0, Math.round(+val))); rendreEnPlace(); } break;
      case 'nvF': if (change) { Object.assign(st.nv, { f: +val, colis: {}, date: '', tout: false }); rendre(); R.besoin(); } break;
      case 'nvDate': st.nv.date = val; rendre(); break;
      // Jours et ventes ramenés dans leurs bornes à chaque changement : 0 ou − 3 jours → 1, 0 % → 50 % ; vide : la valeur
      // d'avant revient dans le champ (05/12/2026, audit complet, part 7, B10).
      case 'nvJours': if (change) { const j = val.trim() === '' || !isFinite(+val) ? st.nv.jours : Math.min(JOURS_MAX, Math.max(1, Math.round(+val))); if (j === st.nv.jours) { t.value = j; } else { Object.assign(st.nv, { jours: j, colis: {} }); rendreEnPlace(); R.besoin(); } } break;
      case 'nvDebut': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val)) { Object.assign(st.nv, { debut: val, colis: {} }); rendre(); R.besoin(); } break;
      case 'nvVentes': if (change) { const v = val.trim() === '' || !isFinite(+val) ? st.nv.ventes : Math.min(VENTES[1], Math.max(VENTES[0], Math.round(+val / 5) * 5)); if (v === st.nv.ventes) { t.value = v; } else { Object.assign(st.nv, { ventes: v, colis: {} }); rendreEnPlace(); R.besoin(); } } break;
      case 'invCat': st.inv.cat = val; invGarder(); rendre(); break;
      case 'compte': { if (val === '') { delete st.inv.comptes[t.dataset.id]; } else if (+val >= 0) { st.inv.comptes[t.dataset.id] = +val; } invGarder(); if (change) { rendreEnPlace(); } break; }
      case 'photoCode': if (t.files && t.files[0]) { codeDePhoto(t.files[0]); } break;
      case 'moMini': { m.v = val; const b = st.el.querySelector('[data-act="minimum-ok"]'); if (b) { b.disabled = !String(val).trim() || !!m.busy; } break; }   // B11 (05/12/2026)
      case 'invStock': if (m) { m.stock = t.checked; rendre(); } break;
      case 'liF': m.lignes.forEach(l => { if (!l.fournisseur || l.fournisseur === m.f) { l.fournisseur = val; } }); m.f = val; rendre(); break;
      case 'liDate': m.lignes.forEach(l => { if (!l.date || l.date === m.date) { l.date = val; } }); m.date = val; if (change) { rendre(); } break;
      case 'liMat': Object.assign(m.lignes[+t.dataset.id], { matiere: val, unite: '' }); rendre(); break;
      case 'liFl': m.lignes[+t.dataset.id].fournisseur = val; rendre(); break;
      case 'liDl': m.lignes[+t.dataset.id].date = val; break;
      case 'liU': m.lignes[+t.dataset.id].unite = val; rendre(); break;
      case 'liCom': m.lignes[+t.dataset.id].commentaire = val; break;
      case 'nfTva': case 'nfNom': case 'nfRue': case 'nfNumero': case 'nfCp': case 'nfVille': case 'nfEmail': case 'nfTel': case 'nfSite': case 'nfIban': case 'nfMoTemps': case 'nfMoTaux': case 'nfNote': {
        const k = { nfTva: 'tva', nfNom: 'nom', nfRue: 'rue', nfNumero: 'numero', nfCp: 'cp', nfVille: 'ville', nfEmail: 'email', nfTel: 'tel', nfSite: 'site', nfIban: 'iban', nfMoTemps: 'moTemps', nfMoTaux: 'moTaux', nfNote: 'note' }[c], avant = !!m.nf[k];
        // « Chercher » et « Ajouter le fournisseur » s'activent en place : redessiner à la première lettre du n° de TVA ou du nom
        // envoyait le curseur au début du champ, la lettre partait à la fin (05/12/2026, audit complet, part 7, B5).
        m.nf[k] = val; if (avant !== !!val && (k === 'tva' || k === 'nom')) { nfBoutons(m.nf); } break;
      }
      case 'liColis': m.lignes[+t.dataset.id].colis = val; libreEtat(m, +t.dataset.id); break;
      case 'liTaille': m.lignes[+t.dataset.id].taille = val; libreEtat(m, +t.dataset.id); break;
      case 'liPrix': m.lignes[+t.dataset.id].prix = val; libreEtat(m, +t.dataset.id); break;
      case 'hpF': st.hp.f = val; st.hp.cmd = ''; rendre(); break;
      case 'hpCmd': st.hp.cmd = val; break;
      case 'hpTexte': st.hp.texte = val; break;
      case 'hpPhoto': if (t.files && t.files[0]) { photoReduite(t.files[0]).then(u => { st.hp.photos.push(u); rendre(); }).catch(e => { st.hp.err = e.message; rendre(); }); } break;
    }
  }
  // Échap ferme la fenêtre ouverte, où que soit le focus, sauf pendant un envoi (comme commandes.js ; écouté une fois, sur le
  // document) (05/12/2026, audit complet, part 7, A1).
  document.addEventListener('keydown', ev => {
    if (ev.key === 'Escape' && st.mo && !st.mo.busy && st.el && document.body.contains(st.el)) { st.mo = null; rendre(); }
  });
  /** Le lecteur de codes-barres tape le code puis Entrée : chaque Entrée ajoute un colis. */
  function touche(ev) {
    if (ev.key === 'Enter' && ev.target && ev.target.id === 'ach-ao-mots') { ev.preventDefault(); const b = st.el.querySelector('[data-act="ao-preparer"]'); if (b && !b.disabled) { b.click(); } return; }
    if (ev.key !== 'Enter' || !ev.target || ev.target.id !== 'ach-code') { return; }
    ev.preventDefault();
    const c = ev.target.value.trim();
    if (c.length >= 3) { st.inv.codes.push(c); st.inv.lus = null; invGarder(); }
    ev.target.value = ''; rendre();
    const i = st.el.querySelector('#ach-code'); if (i) { i.focus(); }
  }
  function codesReconnaitre() {
    const v = st.inv; v.lecture = true; rendre();
    post('codes', { codes: v.codes }).then(d => {
      v.lus = d.matieres; v.inconnus = d.inconnus || [];
      invGarder(); st.msg = { texte: d.matieres.length + ' ' + pl(d.matieres.length, 'matière reconnue', 'matières reconnues') + ' : le résumé les montre avant de valider.' };
    }).catch(e => { st.msg = { err: e.message, corps: e.corps || null }; }).finally(() => { v.lecture = false; rendre(); });
  }
  /* La photo d'un code-barres, lue sur l'appareil par zxing (le lecteur des réclamations, chargé au premier usage). */
  let zx = null;
  function lecteur() {
    if (!zx) {
      zx = new Promise((ok, ko) => {
        if (window.ZXingWASM) { ok(window.ZXingWASM); return; }
        const s = document.createElement('script'); s.src = ZX + 'zxing-reader.js';
        s.onload = () => { try { const Z = window.ZXingWASM; Z.prepareZXingModule({ overrides: { locateFile: (p, pre) => p.endsWith('.wasm') ? new URL(ZX + p, location.href).href : pre + p } }); ok(Z); } catch (e) { ko(e); } };
        s.onerror = () => ko(new Error('Le lecteur de code-barres ne s’est pas chargé.'));
        document.head.appendChild(s);
      });
      zx.catch(() => { zx = null; });
    }
    return zx;
  }
  function pixels(f) {
    return new Promise((ok, ko) => {
      const u = URL.createObjectURL(f), img = new Image();
      img.onload = () => { const k = Math.min(1, 2400 / Math.max(img.naturalWidth, img.naturalHeight)), cv = document.createElement('canvas'); cv.width = Math.max(1, Math.round(img.naturalWidth * k)); cv.height = Math.max(1, Math.round(img.naturalHeight * k)); const x = cv.getContext('2d'); x.drawImage(img, 0, 0, cv.width, cv.height); URL.revokeObjectURL(u); ok(x.getImageData(0, 0, cv.width, cv.height)); };
      img.onerror = () => { URL.revokeObjectURL(u); ko(new Error('photo illisible')); };
      img.src = u;
    });
  }
  function codeDePhoto(f) {
    Promise.all([lecteur(), pixels(f)]).then(([Z, px]) => Z.readBarcodes(px, { tryHarder: true, tryRotate: true, tryDownscale: true, maxNumberOfSymbols: 1 }))
      .then(res => { const r = (res || []).find(x => x && x.text && x.isValid !== false); if (!r) { st.msg = { err: 'Aucun code-barres lu sur la photo : reprenez-la de plus près, bien à plat.' }; } else { st.inv.codes.push(r.text.trim()); st.inv.lus = null; invGarder(); st.msg = { texte: 'Code ' + r.text.trim() + ' ajouté.' }; } rendre(); })
      .catch(e => { st.msg = { err: e.message }; rendre(); });
  }
  /** Une photo réduite (1 600 px, JPEG) en data-URL, pour la réclamation. */
  function photoReduite(f) {
    return new Promise((ok, ko) => {
      const u = URL.createObjectURL(f), img = new Image();
      img.onload = () => { const k = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight)), cv = document.createElement('canvas'); cv.width = Math.round(img.naturalWidth * k); cv.height = Math.round(img.naturalHeight * k); cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height); URL.revokeObjectURL(u); ok(cv.toDataURL('image/jpeg', 0.85)); };
      img.onerror = () => { URL.revokeObjectURL(u); ko(new Error('La photo n’a pas pu être lue.')); };
      img.src = u;
    });
  }

  window.DashAchats = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.aller = o.aller || st.aller; st.onCompte = o.onCompte || st.onCompte; st.onOnglet = o.onOnglet || st.onOnglet;
      const page = PAGES.includes(o.page) ? o.page : 'matieres', neuf = !st.el || st.shop !== String(shop);
      if (neuf) {
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, mo: null, q: '', four: '', ouv: {}, plus: {}, tarF: 0, rec: null, detail: null, nv: null, inv: null, hist: null, hp: null, matF: 0, nR: 50, suivi: null, src: '', lot: 0, lotF: 0, iq: '' });
        st.el = document.createElement('div'); st.el.className = 'ach-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('keydown', touche);
        // Une liste, une case ou un fichier rendent « input » puis « change » pour un même geste : seul le « change » est lu
        // (une photo du code comptait deux colis, une photo hors produit deux vignettes : audit fonctionnel du 04/12/2026, 6).
        // Un champ de texte, de nombre ou de date lit les deux : la frappe, puis la validation.
        st.el.addEventListener('input', ev => { if (!unGeste(ev.target)) { saisie(ev); } }); st.el.addEventListener('change', saisie);
      }
      st.tel = !!o.telephone;
      const L = ONGLETS[page].map(x => x[0]);
      let onglet = st.tel && page === 'stock' ? 'inventaire' : L.includes(o.onglet) ? o.onglet : (page === st.page && L.includes(st.onglet) ? st.onglet : L[0]);
      // Depuis l'Opérationnel ou Nouvelle commande : le filtre du stock à ouvrir.
      if (o.intention && o.intention.filtre) { st.stF = o.intention.filtre; }
      if (o.intention && o.intention.onglet && L.includes(o.intention.onglet)) { onglet = o.intention.onglet; }
      // Depuis la notification « nouveaux prix » (barre du haut) : le changement de prix, dans Tarifs.
      if (o.intention && +o.intention.lot > 0) { st.lot = +o.intention.lot; st.lotF = 0; }
      if (page !== st.page || onglet !== st.onglet) { st.msg = null; st.mo = null; st.q = ''; }
      st.page = page; st.onglet = onglet;
      if (st.onOnglet) { st.onOnglet(onglet); }
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; rendre(); charger(true); } },
    onglets: page => (ONGLETS[page] || []).map(x => x[0]),
  };
})();
