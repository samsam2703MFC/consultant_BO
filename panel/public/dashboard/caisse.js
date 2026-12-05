/* Dashboard magasin › Les chiffres › Caisse (03/12/2026 ; maquette panel/docs/maquettes/caisse/, validée par Sam : « ok fait
 * tout »). Le menu Ventes du panel TF Buddy, en trois onglets :
 *   - TICKETS : les tickets d'un jour (le résumé : nombre, chiffre, panier, paiements ; les filtres Clients · À facturer ·
 *     Différés · Remises · Corrigés), le détail d'un ticket (ses lignes, la personne, le reçu ou la facture en PDF, la
 *     remarque), le rattacher à un client avec « Facture requise » (décision 1), le corriger ;
 *   - CORRECTIONS : rendre une partie d'un ticket (ce qu'on rend ligne par ligne, le motif obligatoire, rembourser en
 *     espèces, carte ou webshop, ce que devient le produit — décision 2), les corrections du mois, leur PDF, les annuler
 *     (motif obligatoire) ;
 *   - CONTRÔLE : les paires de tickets semblables encaissés à quelques minutes d'écart ; s'ouvre sur « Paiement
 *     différent » (décision 3) ; « Analyser » se lance à la main (décision 4) ; chaque paire se compare et se classe
 *     (fausse alerte, vérifiée, confirmée).
 * Le rail compte en bordeaux les paires à vérifier (décision 5). Rien au téléphone (décision 6). Tout se lit et s'écrit
 * dans TF Buddy (panel/src/caisse.php : GET /dashboard/caisse/…, POST /dashboard/caisse/{action}) ; les écritures et le
 * Contrôle avec le compte du magasin connecté depuis le dashboard (tfb-magasin.js). Sobre : pas de badge, la couleur du
 * texte dit l'état.
 *
 * `window.DashCaisse.racine(shop, {apiBase, onglet, aller, onCompte, onOnglet, intention})` rend l'élément du module, gardé
 * d'un rendu à l'autre ; `relire()` relit l'onglet ouvert ; `compte(shop, apiBase)` → Promise du nombre de paires à
 * vérifier (null sans le compte du magasin), pour le rail avant la première visite.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ');
  const fE = n => n == null ? '—' : nf(n, 2) + ' €';
  const fQ = n => nf(n, Number.isInteger(+n) ? 0 : 3);
  const pc = n => n == null ? '—' : nf(n, Number.isInteger(+n) ? 0 : 1) + ' %';
  /** Une quantité rendue : au gramme près (un produit au poids se rend en décimales, 04/12/2026, E13). */
  const q3 = n => Math.round((+n || 0) * 1000) / 1000;
  const fD = s => String(s || '').slice(8, 10) + '/' + String(s || '').slice(5, 7);
  const JC = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
  const fJ = s => /^\d{4}-\d{2}-\d{2}/.test(String(s || '')) ? JC[new Date(s.slice(0, 10) + 'T12:00:00').getDay()] + ' ' + fD(s) : '—';
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const AUJ = () => ymd(new Date());
  const decaler = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() + n); return ymd(d); };
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  const norm = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  const uuid = () => (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => { const r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16); });
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICO_X = 'M18 6L6 18M6 6l12 12';
  const ONGLETS = [['tickets', 'Tickets'], ['corrections', 'Corrections'], ['controle', 'Contrôle']];
  // Entreprises et particuliers séparés (04/12/2026, audit A, confort 19 ; le panel : B2B, B2C).
  const FILTRES = [['tous', 'Tous'], ['pro', 'Entreprises'], ['part', 'Particuliers'], ['facturer', 'À facturer'], ['differes', 'Différés'], ['remises', 'Remises'], ['corriges', 'Corrigés']];
  const REMB = [[1, 'Espèces'], [2, 'Carte'], [15, 'Webshop']];
  const DISP = [['WASTE', 'Mis au rebut'], ['CUSTOMER_KEEPS_PRODUCT', 'Le client le garde'], ['RETURN_TO_STOCK', 'Remis en stock']];
  const TYPE = { exact: 'mêmes produits, mêmes quantités', qte: 'mêmes produits, autres quantités', un: 'un produit de différence', autre: 'tickets semblables' };
  const STATUT = { NEW: ['à vérifier', 'cai-att'], REVIEWED: ['vérifiée', 'cai-ok'], FALSE_POSITIVE: ['fausse alerte', 'cai-faible'], CONFIRMED: ['confirmée', 'cai-ko'], IGNORED: ['ignorée', 'cai-faible'] };
  // Les filtres du Contrôle (04/12/2026, audit A, confort 18) : le statut, la ressemblance, le vendeur, le score.
  const STATUTS_F = [['', 'Tous les statuts'], ['NEW', 'À vérifier'], ['REVIEWED', 'Vérifiées'], ['FALSE_POSITIVE', 'Fausses alertes'], ['CONFIRMED', 'Confirmées'], ['IGNORED', 'Ignorées']];
  const SCORES = [['0', 'Tout score'], ['50', 'Score 50 et plus'], ['70', 'Score 70 et plus'], ['90', 'Score 90 et plus']];
  const FENETRES = [1, 2, 3, 5, 10, 15, 30, 60];
  const DIFF = { pareil: ['pareil', 'cai-faible'], autre: ['autre quantité', 'cai-att'], plus: ['en plus', 'cai-ko'], moins: ['en moins', 'cai-ko'] };
  const PAS = 80;

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'tickets', aller: null, onCompte: null, onOnglet: null,
    D: {}, err: {}, lit: {}, msg: null, busy: false, mo: null,
    jour: null, filtre: 'tous', q: '', ouvert: null, plus: false,
    cor: null, mois: null, cStatut: '', cQ: '', cTicket: null, cOuv: null, cDu: null, cAu: null, cJour: null, cTard: false, cSelon: '', cRendu: '', cPar: '',
    du: null, au: null, fen: 3, cf: 'pm', pOuv: null, fStatut: '', fType: '', fPar: '', fScore: '0' };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { prefixePost: '/dashboard/caisse/' });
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
    tickets: (j, f) => lire('tickets|' + j, '/dashboard/caisse/tickets', { date: j }, f),
    ticket: (id, f) => lire('ticket|' + id, '/dashboard/caisse/ticket', { id }, f),
    aCorriger: (id, f) => lire('acor|' + id, '/dashboard/caisse/a-corriger', { id }, f),
    corrections: f => lire(cleCorr(), '/dashboard/caisse/corrections', Object.assign(st.cDu ? { du: st.cDu, au: st.cAu } : { mois: st.mois }, st.cSelon ? { selon: st.cSelon } : {},
      st.cRendu ? { rendu: st.cRendu } : {}, st.cStatut ? { statut: st.cStatut } : {}, st.cTicket ? { ticket: st.cTicket } : {}), f),
    correction: (id, f) => lire('correction|' + id, '/dashboard/caisse/correction', { id }, f),
    controle: f => lire(cleCtl(), '/dashboard/caisse/controle', { du: st.du, au: st.au }, f),
    compte: f => lire('compte', '/dashboard/caisse/compte', null, f),
  };
  const cleCorr = () => 'corrections|' + (st.cTicket ? 'ticket ' + st.cTicket : st.cDu ? st.cDu + '>' + st.cAu : st.mois) + '|' + st.cSelon + '|' + st.cRendu + '|' + st.cStatut;
  const cleCtl = () => 'controle|' + st.du + '|' + st.au;

  /** Ce que l'onglet ouvert doit lire. */
  function charger(force) {
    R.compte(force);
    if (st.onglet === 'tickets') { return Promise.all([R.tickets(st.jour, force), st.ouvert ? R.ticket(st.ouvert, force) : null]); }
    if (st.onglet === 'corrections') { return st.cor ? R.aCorriger(st.cor.id, force) : Promise.all([R.corrections(force), st.cOuv ? R.correction(st.cOuv, force) : null]); }
    if (st.onglet === 'controle') { return R.controle(force); }
    return Promise.resolve();
  }
  /** Le rail : les paires à vérifier (30 jours). */
  function compter() {
    const C = st.D.compte;
    if (st.onCompte && C && C.ok && C.aVerifier != null) { st.onCompte({ caisse: C.aVerifier }); }
  }
  /** Une écriture : le message, puis ce qu'il faut relire. `apres` : ce qu'il faut faire si TF Buddy accepte. */
  function ecrire(action, corps, texte, apres) {
    st.busy = true; st.msg = null; if (st.mo) { st.mo.busy = true; st.mo.err = null; } rendre();
    return post(action, corps).then(d => {
      st.mo = null;
      if (apres) { apres(d); }
      st.msg = { texte: typeof texte === 'function' ? texte(d) : texte };
    }).catch(e => {
      if (st.mo) { st.mo.busy = false; st.mo.err = e.message; st.mo.corps = e.corps || null; } else { st.msg = { err: e.message, corps: e.corps || null }; }
      if (e.corps && e.corps.relire) { st.D = {}; charger(true); }
    }).finally(() => { st.busy = false; rendre(); });
  }
  // Les documents s'ouvrent dans l'aperçu commun (doc.js) : composés au gabarit des documents, l'original TF Buddy à côté.
  // `titre` (05/12/2026, audit complet, part 4, B7) : « Facture » pour la pièce d'un ticket facturé.
  const pdf = (prm, titre) => window.DashDoc.ouvrir({ url: st.api + '/dashboard/caisse/document?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm)).toString(), entetes: tfb,
    titre: titre || { recu: 'Ticket', correction: 'Correction de vente', controle: 'Contrôle de la caisse' }[prm.type] || 'Document', original: true, err: m => { st.msg = { err: m }; rendre(); } });

  /* ── Les morceaux de page ───────────────────────────────────────────────────────────────────────────────────── */
  const carte = h => `<section class="card table-card cai-carte"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="cai-res">${h}</p>`;
  const attente = t => C.attente(t);
  const seg = (act, L, on) => `<div class="seg cai-seg" role="group">${L.map(([k, l]) => `<button type="button" class="${String(k) === String(on) ? 'is-on' : ''}" data-act="${act}" data-v="${esc(k)}">${l}</button>`).join('')}</div>`;
  const magasinConnecte = C.connecte;
  const sansMagasin = quoi => magasinConnecte() ? '' : `<p class="cai-aide cai-att">Pour ${quoi}, connectez le compte TF Buddy du magasin : TF Buddy l’inscrit au nom de la personne connectée. <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button></p>`;
  function message() {
    if (!st.msg) { return ''; }
    return `<div class="cai-msg ${st.msg.err ? 'cai-ko' : 'cai-ok'}">${esc(st.msg.err || st.msg.texte)}${st.msg.corps && st.msg.corps.refus ? C.LIEN : ''}</div>`;
  }
  function refus(D, err, quoi) {
    const texte = err || (D && (D.texte || D.motif)) || ('TF Buddy ne donne pas ' + quoi + '.');
    return C.refus(texte, (D && D.refus) || err, `
      <p class="cai-aide">Le Contrôle et toutes les écritures (rattacher, corriger, annuler, classer une paire) passent par le compte TF Buddy du magasin (téléphone, PIN, code SMS), comme Vendre › Clients et Achats.</p>`);
  }
  function pret(cle, quoi) {
    const D = st.D[cle];
    if (!D && !st.err[cle]) { return [null, attente('Lecture ' + quoi + ' dans TF Buddy…')]; }
    if (!D || !D.ok) { return [null, refus(D, st.err[cle], quoi)]; }
    return [D, null];
  }
  function tete(outils) {
    return `<div class="cai-tete"><nav class="page-tabs cai-tabs" aria-label="Onglets">${ONGLETS.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === st.onglet ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}</button>`).join('')}</nav>${outils ? `<div class="cai-outils">${outils}</div>` : ''}</div>`;
  }

  /* ── Tickets ────────────────────────────────────────────────────────────────────────────────────────────────── */
  const garde = (t, f) => f === 'pro' ? !!(t.client && t.client.pro) : f === 'part' ? !!(t.client && !t.client.pro) : f === 'facturer' ? t.facture && !t.facturee : f === 'differes' ? t.differe : f === 'remises' ? t.remise > 0 : f === 'corriges' ? !!t.corrige : true;
  function trouveTicket(t) {
    const q0 = norm(st.q), q = q0.replace(/^n°\s*/, '');
    if (!q) { return true; }
    const montant = q.replace(',', '.');
    // (05/12/2026, audit complet, part 4, B2) La clé porte le magasin et la date (3202612050479270) : « 12 » y était presque
    // toujours. Un numéro cherche le n° du jour ; la clé ne se compare qu'entière, ou par sa fin à partir de 6 chiffres.
    const cle = t.cle === q || (/^\d{6,}$/.test(q) && t.cle.endsWith(q));
    if (q !== q0) { return String(t.n) === q || cle; }   // « n° 12 » : le numéro seul
    return String(t.n) === q || cle || (/^\d+([.,]\d+)?$/.test(q) && Math.abs(t.total - +montant) < 0.005) || norm(t.client && t.client.nom).includes(q) || norm(t.remarque).includes(q);
  }
  function pageTickets() {
    const outils = `<span class="cai-jour"><button type="button" class="btn btn--ghost btn--sm" data-act="jour" data-v="-1" aria-label="Jour d’avant">‹</button><input type="date" class="cai-date" data-champ="jour" value="${esc(st.jour)}" max="${AUJ()}" aria-label="Jour"><button type="button" class="btn btn--ghost btn--sm" data-act="jour" data-v="1" aria-label="Jour d’après"${st.jour >= AUJ() ? ' disabled' : ''}>›</button></span>`
      + `<input class="input cai-q" type="search" id="cai-q" placeholder="N°, montant ou client" value="${esc(st.q)}" aria-label="Rechercher un ticket">`;
    const [D, vide] = pret('tickets|' + st.jour, 'les tickets du ' + fD(st.jour));
    if (!D) { return tete(outils) + vide; }
    const T = D.tickets, S = D.resume;
    const cpt = { tous: S.n, pro: T.filter(t => t.client && t.client.pro).length, part: T.filter(t => t.client && !t.client.pro).length, facturer: S.aFacturer, differes: S.differes, remises: S.remises, corriges: S.corriges };
    const V = T.filter(t => garde(t, st.filtre) && trouveTicket(t));
    const vus = st.plus || st.q ? V : V.slice(0, PAS);
    // Payonic (n° 7, décision 20 de l'audit du 04/12/2026) : sa part, après le webshop ; « non payé ou autre » avant.
    const P = S.paiements, parts = [['espèces', P['espèces']], ['carte', P.carte], ['webshop', P.webshop], ['payonic', P.payonic], ['différé', P['différé']], ['non payé ou autre', P.autre]].filter(x => x[1] > 0);
    const res = S.n ? resume(`<b>${S.n} ${pl(S.n, 'ticket', 'tickets')}</b> · ${fE(S.total)} TTC · panier moyen ${fE(S.panier)}${parts.length ? ' · ' + parts.map(x => x[0] + ' ' + fE(x[1])).join(', ') : ''}.${S.corriges ? ` <span class="cai-bleu">${S.corriges} ${pl(S.corriges, 'ticket corrigé', 'tickets corrigés')}.</span>` : ''}`)
      : resume(`Aucun ticket le ${fJ(st.jour)}.`);
    const corps = vus.map(t => ligneTicket(t, t.id === st.ouvert)).join('')
      + (vus.length < V.length ? `<tr><td colspan="9" class="cai-plus"><button type="button" class="linklike" data-act="plus">${V.length - vus.length} de plus</button></td></tr>` : '')
      + (!V.length && S.n ? `<tr><td colspan="9" class="cai-plus">Aucun ticket ${st.q ? 'pour cette recherche' : 'dans ce filtre'}.</td></tr>` : '');
    return tete(outils + seg('filtre', FILTRES.filter(([k]) => k === 'tous' || k === st.filtre || cpt[k] > 0).map(([k, l]) => [k, l + ' ' + cpt[k]]), st.filtre)) + res
      + (S.n ? carte(`<table><thead><tr><th>Heure</th><th>Ticket</th><th class="num">Montant TTC</th><th>Paiement</th><th>Service</th><th>Client</th><th>Facture</th><th></th><th></th></tr></thead><tbody>${corps}</tbody></table>`) : '')
      + `<p class="cai-pied">Un ticket se rattache à un client (pour le facturer) tant qu’il n’est pas facturé. Corriger, c’est rendre une partie du ticket : il reste tel quel, la correction s’ajoute à côté, avec son PDF.</p>`;
  }
  function ligneTicket(t, ouvert) {
    const cl = t.client ? `${esc(t.client.nom)}<span class="sub">${t.client.pro ? 'entreprise' : 'particulier'}</span>` : (t.facturee ? '<span class="cai-faible">—</span>' : `<button type="button" class="linklike cai-faible" data-act="rattacher" data-id="${t.id}">rattacher</button>`);
    const fac = t.facturee ? '<span class="cai-ok">facturé</span>' : t.facture ? '<span class="cai-att">à facturer</span>' : '<span class="cai-faible">—</span>';
    const tr = `<tr class="${ouvert ? 'cai-ouv' : ''}"><td>${esc(t.h)}</td><td title="${esc(t.cle)}">n° ${t.n}</td><td class="num">${fE(t.total)}${t.remise > 0 ? `<span class="sub cai-att">dont − ${fE(t.remise)} de remise</span>` : ''}</td>
      <td>${t.differe ? '<span class="cai-att">différé</span>' : esc(t.paiement)}</td><td>${t.surPlace == null ? '—' : t.surPlace ? 'sur place' : 'à emporter'}</td><td>${cl}</td><td>${fac}</td>
      <td>${t.corrige === 'tout' ? '<span class="cai-bleu">tout rendu</span>' : t.corrige ? '<span class="cai-bleu">corrigé</span>' : ''}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="ticket" data-id="${t.id}">${ouvert ? 'fermer' : 'détail'}</button></td></tr>`;
    return ouvert ? tr + detailTicket(t) : tr;
  }
  function detailTicket(t0) {
    const D = st.D['ticket|' + t0.id];
    const td = h => `<tr class="cai-det"><td colspan="9">${h}</td></tr>`;
    if (!D && !st.err['ticket|' + t0.id]) { return td('<p class="cai-aide">Lecture du ticket…</p>'); }
    if (!D || !D.ok) { return td(`<p class="cai-aide cai-ko">${esc(st.err['ticket|' + t0.id] || (D && (D.motif || D.texte)) || 'TF Buddy ne rend pas ce ticket.')}</p>`); }
    const t = D.ticket, L = D.lignes, e = D.etat;
    const lignes = L.length ? `<table class="cai-mini"><thead><tr><th>Produit</th><th class="num">Prix</th><th class="num">Qté</th><th class="num">Remise</th><th class="num">Total</th></tr></thead><tbody>${L.map(l => `<tr><td>${esc(l.nom)}</td><td class="num">${fE(l.pu)}</td><td class="num">${fQ(l.q)}</td><td class="num">${l.remise > 0 ? '<span class="cai-att">− ' + fE(l.remise) + '</span>' : '—'}</td><td class="num">${fE(l.total)}</td></tr>`).join('')}</tbody></table>`
      : '<p class="cai-aide">TF Buddy ne rend aucune ligne pour ce ticket.</p>';
    const qui = [t.caisse ? 'caisse n° ' + t.caisse : '', e && e.employe ? e.employe : '', L.length + ' ' + pl(L.length, 'ligne', 'lignes'), t.cle ? 'ticket ' + t.cle : ''].filter(Boolean).join(' · ');
    const bloque = e ? e.bloque : (t.facturee ? 'facturé : il se corrige par une note de crédit (Factures)' : t.facture || t.differe ? 'à facturer ou en paiement différé : il se corrige par une note de crédit (Factures)' : null);
    const corriger = bloque ? `<span class="cai-aide">${esc(bloque.charAt(0).toUpperCase() + bloque.slice(1))}</span>` : `<button type="button" class="btn btn--sm" data-act="corriger" data-id="${t.id}">Corriger le ticket</button>`;
    return td(`${lignes}${t.remarque ? `<p class="cai-rem">Remarque : ${esc(t.remarque)}</p>` : ''}
      <div class="cai-fin cai-sous"><span class="cai-aide">${esc(qui)}</span>
        <span class="cai-btns">${t.facturee || !t.differe ? `<button type="button" class="linklike" data-act="recu" data-id="${t.id}">${t.facturee ? 'facture PDF' : 'reçu PDF'}</button>` : ''}<button type="button" class="linklike" data-act="remarque" data-id="${t.id}">remarque</button>${t.facturee ? '' : `<button type="button" class="linklike" data-act="rattacher" data-id="${t.id}">${t.client ? 'changer le client' : 'rattacher à un client'}</button>`}
        ${t.client && !t.facturee ? `<button type="button" class="linklike" data-act="facture" data-id="${t.id}" data-v="${t.facture ? 0 : 1}">${t.facture ? 'pas de facture' : 'facture requise'}</button>` : ''}${corriger}</span></div>`);
  }

  /* ── Corriger un ticket ─────────────────────────────────────────────────────────────────────────────────────── */
  function pageCorriger() {
    const c = st.cor, [D, vide] = pret('acor|' + c.id, 'ce qui reste à rendre du ticket');
    const retour = `<button type="button" class="linklike cai-retour" data-act="cor-retour">‹ Tickets</button>`;
    if (!D) { return tete('') + `<div class="cai-barre">${retour}</div>` + vide; }
    const t = D.ticket, e = D.etat;
    const entete = `<div class="cai-barre">${retour}<b class="cai-titre2">Corriger le ticket n° ${c.n || t.cle}</b><span class="cai-aide">${fJ(t.jour)} à ${esc(t.h)}${e.employe ? ' · ' + esc(e.employe) : ''} · payé ${esc(e.paiement ? e.paiement.toLowerCase() : t.paiement)} · ${fE(t.total)}</span></div>`;
    if (e.bloque) { return tete('') + entete + `<section class="card cai-refus"><p>Ce ticket ne se corrige pas ici : ${esc(e.bloque)}.</p></section>`; }
    const q = id => +(c.lignes[id] || 0);
    // Payé ou offert (04/12/2026, audit A, confort 15) : sur une ligne qui a des unités offertes, le magasin dit combien des
    // unités rendues l'étaient ; sinon les payées d'abord. Une unité offerte rend 0 €.
    const off = l => l.repartition && c.offerts[l.id] != null && c.offerts[l.id] !== '' ? Math.min(+c.offerts[l.id] || 0, q(l.id)) : null;
    const payes = l => off(l) != null ? q(l.id) - off(l) : Math.min(q(l.id), l.paye);
    // La valeur qui reste × les unités payées rendues / les unités payées qui restent, comme le panel et caiValeur.
    const valeur = l => l.paye > 0 ? l.valeurReste * payes(l) / l.paye : 0;
    const val = Math.round(e.lignes.reduce((s, l) => s + valeur(l), 0) * 100) / 100;
    const offerts = e.lignes.some(l => l.repartition && off(l) == null && q(l.id) > l.paye);
    const trop = e.lignes.find(l => l.repartition && off(l) != null && (payes(l) > l.paye + 1e-9 || off(l) > l.offert + 1e-9));
    const choixOff = l => !l.repartition || l.offert <= 0 || q(l.id) <= 0 ? ''
      : `<span class="sub">dont offertes <input type="number" class="cai-off" min="0" max="${Math.min(l.offert, q(l.id))}" step="1" value="${off(l) != null ? off(l) : Math.max(0, q3(q(l.id) - l.paye))}" data-champ="coff" data-id="${l.id}" aria-label="Unités offertes rendues"> sur ${fQ(l.offert)}</span>`;
    const corps = e.lignes.map(l => `<tr><td>${esc(l.nom)}</td><td class="num">${pc(l.tva)}</td><td class="num">${fE(l.parUnite)}</td><td class="num">${fQ(l.vendu)}</td><td class="num ${l.rendu ? 'cai-bleu' : 'cai-faible'}">${fQ(l.rendu)}</td>
      <td class="num">${l.reste > 0 ? `<span class="cai-qte"><button type="button" data-act="cq" data-id="${l.id}" data-v="-1" aria-label="Un de moins"${q(l.id) <= 0 ? ' disabled' : ''}>−</button><input type="number" min="0" max="${l.reste}" step="${Number.isInteger(+l.vendu) ? 1 : 0.001}" value="${q(l.id)}" data-champ="cq" data-id="${l.id}" aria-label="À rendre"><button type="button" data-act="cq" data-id="${l.id}" data-v="1" aria-label="Un de plus"${q(l.id) >= l.reste ? ' disabled' : ''}>+</button></span>` : '<span class="cai-faible">tout rendu</span>'}
      ${choixOff(l)}</td>
      <td class="num">${q(l.id) ? '− ' + fE(valeur(l)) : '—'}</td></tr>`).join('');
    const pret2 = val >= 0 && !trop && Object.values(c.lignes).some(n => n > 0) && c.motif.trim().length >= 3 && magasinConnecte();
    return tete('') + entete
      + carte(`<table><thead><tr><th>Produit</th><th class="num">TVA</th><th class="num">Prix payé</th><th class="num">Vendu</th><th class="num">Déjà rendu</th><th class="num">À rendre</th><th class="num">Valeur</th></tr></thead><tbody>${corps}
        <tr class="cai-tot"><td colspan="6">À rembourser</td><td class="num">${val ? '− ' + fE(val) : '—'}</td></tr></tbody></table>`)
      + `<div class="cai-2"><section class="card cai-form">
          <div class="cai-f"><label class="cai-lab" for="cai-motif">Motif <em>obligatoire</em></label><textarea id="cai-motif" class="input cai-txt" data-champ="motif" placeholder="Ce qui s’est passé, en une phrase">${esc(c.motif)}</textarea></div>
          <div class="cai-f"><div class="cai-lab">Rembourser en</div>${seg('remb', REMB, c.rb)}</div>
          <div class="cai-f"><div class="cai-lab">Le produit</div>${seg('disp', DISP, c.produit)}</div></section>
        <div class="cai-col"><p class="cai-res">Le ticket ne change pas : la correction s’ajoute, avec son numéro et son PDF, et le chiffre du jour baisse d’autant. Un ticket facturé, à facturer ou en paiement différé ne se corrige pas ici (une note de crédit, dans Factures).</p>
          ${offerts ? '<p class="cai-aide cai-att">Le retour d’une unité offerte rembourse 0 € : les unités payées sont rendues d’abord.</p>' : ''}${trop ? `<p class="cai-aide cai-ko">${esc(trop.nom)} : la répartition payées / offertes ne tient pas (${fQ(trop.paye)} payées et ${fQ(trop.offert)} offertes à rendre au plus).</p>` : ''}${sansMagasin('corriger un ticket')}</div></div>`
      + `<div class="cai-fin"><span class="cai-sp"></span><button type="button" class="btn btn--ghost" data-act="cor-retour">Annuler</button><button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="cor-ok"${pret2 && !st.busy ? '' : ' disabled'}>Enregistrer la correction${val ? ' · − ' + fE(val) : ''}</button></div>`;
  }

  /* ── Corrections ────────────────────────────────────────────────────────────────────────────────────────────── */
  const nomMois = m => MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4);
  /** « de novembre 2026 », « d’octobre 2026 » (05/12/2026, audit complet, part 4 : l'élision, règle de Sam). */
  const deM = m => { const t = nomMois(m); return (/^[aeiou]/i.test(t) ? 'd’' : 'de ') + t; };
  const menu = (champ, opts, v, lib) => `<select class="input cai-sel" data-champ="${champ}" aria-label="${esc(lib)}">${opts.map(([k, l]) => `<option value="${esc(k)}"${String(k) === String(v) ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
  /** Une ligne de la liste des corrections ; ouverte, son détail dessous. */
  function ligneCorrection(c) {
    const o = st.cOuv === c.id;
    const tr = `<tr class="${o ? 'cai-ouv' : ''}"><td>${esc(c.numero || '—')}</td><td>${fD(c.le)} ${esc(c.le.slice(11, 16))}</td><td>${esc(c.ticket || '—')}<span class="sub">vendu le ${fD(c.venteLe)} à ${esc(c.venteLe.slice(11, 16))}</span></td><td>${esc(c.par || '—')}</td>
      <td class="num">− ${fE(c.montant)}</td><td>${esc(c.rendu)}</td><td class="${c.statut === 'annulee' ? 'cai-faible' : 'cai-ok'}">${c.statut === 'annulee' ? 'annulée' : c.statut === 'reglee' ? 'réglée' : esc(c.statut)}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="cdet" data-id="${c.id}">${o ? 'fermer' : 'détail'}</button><button type="button" class="linklike" data-act="cpdf" data-id="${c.id}">PDF</button>${c.statut === 'reglee' ? `<button type="button" class="linklike" data-act="cann" data-id="${c.id}">annuler</button>` : ''}</td></tr>`;
    return o ? tr + detailCorrection(c.id) : tr;
  }
  function pageCorrections() {
    if (st.cor) { return pageCorriger(); }
    // La période libre, la date de vente, le mode de remboursement et l'auteur (04/12/2026, audit A, confort 16) : dans la
    // même barre, en menus ; un mois reste le cas courant.
    const D0 = st.D[cleCorr()], noms = D0 && D0.ok ? [...new Set(D0.corrections.map(c => c.par).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'fr')) : [];
    const periode = st.cDu ? `<label class="field cai-champ">Du <input type="date" class="cai-date" data-champ="cdu" value="${esc(st.cDu)}" max="${AUJ()}"></label><label class="field cai-champ">au <input type="date" class="cai-date" data-champ="cau" value="${esc(st.cAu)}" max="${AUJ()}"></label>`
      : `<label class="field cai-champ">Mois <input type="month" class="cai-date" data-champ="mois" value="${esc(st.mois)}" max="${AUJ().slice(0, 7)}"></label>`;
    const outils = menu('cper', [['mois', 'Un mois'], ['libre', 'Période libre']], st.cDu ? 'libre' : 'mois', 'Période') + periode
      + menu('cselon', [['', 'faites dans la période'], ['vente', 'ventes de la période']], st.cSelon, 'Selon la date')
      + menu('crendu', [['', 'Rendu : tous'], ...REMB.map(([k, l]) => [k, 'Rendu en ' + l.toLowerCase()])], st.cRendu, 'Mode de remboursement')
      + (noms.length > 1 || st.cPar ? menu('cpar', [['', 'Par : tous'], ...noms.map(n => [n, n])], st.cPar, 'Faite par') : '')
      + `<input class="input cai-q" type="search" id="cai-cq" placeholder="N° de ticket ou COR" value="${esc(st.cQ)}" aria-label="Rechercher une correction">`
      + seg('cstatut', [['', 'Toutes'], ['SETTLED', 'Réglées'], ['CANCELLED', 'Annulées']], st.cStatut);
    const quand = st.cDu ? `du ${fD(st.cDu)} au ${fD(st.cAu)}` : deM(st.mois);
    const [D, vide] = pret(cleCorr(), st.cTicket ? 'les corrections du ticket n° ' + st.cTicket : 'les corrections ' + quand);
    if (!D) { return tete(outils) + vide; }
    // Un n° de ticket : chercher aussi dans TF Buddy, tous mois confondus (04/12/2026, erreur 10 de l'audit A).
    const q = st.cTicket ? '' : norm(st.cQ), tq = String(st.cQ || '').replace(/\D+/g, '');
    const C = D.corrections.filter(c => (!q || c.ticket.includes(q) || norm(c.numero).includes(q)) && (!st.cPar || c.par === st.cPar)
      // Les corrections d'un jour, venues de Rapports › Jour (04/12/2026, lot 4 de la reprise, confort 15).
      && (st.cTicket || !st.cJour || String(c.le).slice(0, 10) === st.cJour)
      // Les ventes du mois corrigées plus tard, venues de Rapports › Mois (décision 01 de l'audit du 04/12/2026) : par date
      // de vente (`selon=vente`), les seules corrections faites un autre jour que la vente, comme le bloc du Mois.
      && (st.cTicket || !st.cTard || String(c.le).slice(0, 10) > String(c.venteLe).slice(0, 10)));
    if (st.cTard && !st.cTicket) {
      return tete(outils) + `<p class="cai-res">Les ventes ${esc(deM(st.mois))} corrigées plus tard : <b>${C.length}</b>. <button type="button" class="linklike" data-act="c-tout">‹ toutes les corrections des ventes ${esc(deM(st.mois))}</button></p>`
        + (C.length ? tableCorrections(C.map(ligneCorrection).join('')) : attente('Aucune vente de ce mois n’a été corrigée après coup.'));
    }
    if (st.cJour && !st.cTicket) {
      return tete(outils) + `<p class="cai-res">Les corrections faites le ${fD(st.cJour)}/${esc(st.cJour.slice(0, 4))} : <b>${C.length}</b>. <button type="button" class="linklike" data-act="c-tout">‹ tout ${esc(nomMois(st.mois))}</button></p>`
        + (C.length ? tableCorrections(C.map(ligneCorrection).join('')) : attente('Aucune correction faite ce jour-là.'));
    }
    const enP = st.cDu ? `du ${fD(D.du)} au ${fD(D.au)}` : 'en ' + nomMois(D.mois);
    const selon = D.selon === 'vente' ? ' (ventes de la période)' : '';
    const tous = st.cTicket ? `<p class="cai-res">Les corrections du ticket n° <b>${esc(st.cTicket)}</b>, tous mois confondus, lues dans TF Buddy. <button type="button" class="linklike" data-act="c-mois">‹ ${esc(st.cDu ? 'la période' : nomMois(st.mois))}</button></p>`
      : tq.length >= 3 && /^\d+$/.test(String(st.cQ).trim()) ? `<p class="cai-aide">Ce mois-ci seulement. <button type="button" class="linklike" data-act="c-ticket" data-v="${esc(tq)}">Chercher le ticket n° ${esc(tq)} dans tous les mois</button></p>` : '';
    const S = D.resume, modes = Object.entries(S.parMode);
    const res = resume(S.reglees ? `<b>${S.reglees} ${pl(S.reglees, 'correction réglée', 'corrections réglées')}</b> ${enP}${selon} · − ${fE(S.rendu)} rendus${modes.length ? ' (' + modes.map(([k, v]) => k + ' ' + fE(v)).join(', ') + ')' : ''}${S.annulees ? ` · ${S.annulees} ${pl(S.annulees, 'annulée', 'annulées')}` : ''}. Une correction se fait depuis un ticket (Tickets › détail › Corriger) ; l’annuler remet le ticket comme avant.`
      : `Aucune correction réglée ${enP}${selon}. Une correction se fait depuis un ticket (Tickets › détail › Corriger).`);
    const corps = C.map(ligneCorrection).join('');
    // (05/12/2026, audit complet, part 4, B12) TF Buddy rend les corrections par pages : au-delà de 5 pages de 100, ou une page
    // illisible, la liste s'arrête, et le dit.
    const coupe = D.tronque ? `<p class="cai-aide cai-att">Liste incomplète : ${D.corrections.length} ${pl(D.corrections.length, 'correction lue', 'corrections lues')}, le reste n’est pas compté. Resserrez la période.</p>` : '';
    return tete(outils) + (st.cTicket ? tous : res + tous) + coupe + (C.length ? tableCorrections(corps)
      : (D.corrections.length ? attente('Aucune correction pour cette recherche.') : ''));
  }
  const tableCorrections = corps => carte(`<table><thead><tr><th>Correction</th><th>Faite le</th><th>Ticket d’origine</th><th>Par</th><th class="num">Montant</th><th>Rendu en</th><th>Statut</th><th></th></tr></thead><tbody>${corps}</tbody></table>`);
  function detailCorrection(id) {
    const D = st.D['correction|' + id], td = h => `<tr class="cai-det"><td colspan="8">${h}</td></tr>`;
    if (!D && !st.err['correction|' + id]) { return td('<p class="cai-aide">Lecture de la correction…</p>'); }
    if (!D || !D.ok) { return td(`<p class="cai-aide cai-ko">${esc(st.err['correction|' + id] || (D && (D.motif || D.texte)) || 'TF Buddy ne rend pas cette correction.')}</p>`); }
    const c = D.correction;
    // Qui, ce que devient le produit, la TVA, le net, la remise, l'arrondi, l'annulation (04/12/2026, audit A, confort 17).
    const L = `<table class="cai-mini"><thead><tr><th>Produit</th><th class="num">Prix</th><th class="num">TVA</th><th class="num">Vendu</th><th class="num">Rendu</th><th class="num">Montant</th></tr></thead><tbody>${c.lignes.map(l => `<tr><td>${esc(l.nom)}${l.offert ? `<span class="sub">dont ${fQ(l.offert)} ${pl(l.offert, 'offerte', 'offertes')}</span>` : ''}</td><td class="num">${fE(l.pu)}</td><td class="num">${pc(l.tva)}</td><td class="num">${fQ(l.vendu)}</td><td class="num">${fQ(l.rendu)}</td><td class="num">− ${fE(l.montant)}${l.net != null ? `<span class="sub">HT − ${fE(l.net)}</span>` : ''}${l.arrondi ? `<span class="sub">arrondi ${l.arrondi > 0 ? '+' : '−'} ${fE(Math.abs(l.arrondi))}</span>` : ''}</td></tr>`).join('')}</tbody></table>`;
    const H = c.historique.map(e => `${fD(e.le)} ${esc(e.le.slice(11, 16))} : ${e.type === 'CANCELLED' ? 'annulée' : e.type === 'CREATED' ? 'enregistrée' : esc(e.type.toLowerCase())}${e.motif ? ' (« ' + esc(e.motif) + ' »)' : ''}`).join(' · ');
    const disp = c.produit ? (DISP.find(x => x[0] === c.produit) || [0, ''])[1] : '';
    const tot = `Total − ${fE(c.montant)}${c.net != null ? `, HT − ${fE(c.net)}` : ''}, TVA − ${fE(c.tva)}${c.remise ? `, remise reprise ${fE(c.remise)}` : ''}. `;
    const an = c.annulee ? `<span class="cai-ko">Annulée le ${fD(c.annulee.le)} à ${esc(c.annulee.le.slice(11, 16))}${c.annulee.par ? ' par ' + esc(c.annulee.par) : ''}${c.annulee.motif ? ' : « ' + esc(c.annulee.motif) + ' »' : ''}.</span> ` : '';
    return td(`${L}<div class="cai-fin cai-sous"><span class="cai-aide">${an}${c.par ? 'Faite par ' + esc(c.par) + '. ' : ''}${c.motif ? 'Motif : ' + esc(c.motif) + '. ' : ''}${disp ? 'Produit : ' + esc(disp.toLowerCase()) + '. ' : ''}${tot}${c.payeEn ? 'Payé en ' + esc(c.payeEn.toLowerCase()) + ', rendu en ' + esc((c.rendu || '—').toLowerCase()) + '. ' : ''}${H}</span></div>`);
  }

  /* ── Contrôle ───────────────────────────────────────────────────────────────────────────────────────────────── */
  const resumeLignes = L => { const t = L.filter(l => l.q1 > 0 || l.q2 > 0); if (t.length !== 1) { return `${t.length} ${pl(t.length, 'produit', 'produits')}`; } const l = t[0]; return l.q1 === l.q2 ? `${fQ(l.q1)} × ${esc(l.nom)}` : `${esc(l.nom)} : ${fQ(l.q1 || 0)} puis ${fQ(l.q2 || 0)}`; };
  const ecart = s => s == null ? '—' : s < 60 ? 'même minute' : Math.round(s / 60) + ' min';
  const tk = x => `${x.n ? 'n° ' + x.n : 'ticket ' + x.id}${x.h ? ' · ' + esc(x.h) : ''}`;
  function pageControle() {
    const barre = `<div class="cai-barre"><label class="field cai-champ">Du <input type="date" class="cai-date" data-champ="du" value="${esc(st.du)}" max="${AUJ()}"></label><label class="field cai-champ">au <input type="date" class="cai-date" data-champ="au" value="${esc(st.au)}" max="${AUJ()}"></label>
      <label class="field cai-champ">Fenêtre <select class="input cai-sel" data-champ="fen">${FENETRES.map(n => `<option value="${n}"${n === st.fen ? ' selected' : ''}>${n} ${pl(n, 'minute', 'minutes')}</option>`).join('')}</select></label>
      <button type="button" class="btn btn--sm${st.busy ? ' is-busy' : ''}" data-act="analyser"${st.busy || !magasinConnecte() ? ' disabled' : ''}>Analyser</button><span class="cai-aide">TF Buddy cherche les tickets semblables encaissés à quelques minutes d’écart. Une alerte demande une vérification, elle ne prouve rien.</span></div>`;
    const [D, vide] = pret(cleCtl(), 'le Contrôle');
    if (!D) { return tete('') + barre + vide; }
    const P = D.paires;
    const parNoms = [...new Set(P.map(p => p.par).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'fr'));
    const V = P.filter(p => (st.cf === 'nv' ? p.statut === 'NEW' : st.cf === 'pm' ? p.paiementDifferent : st.cf === 'mp' ? !p.paiementDifferent : true)
      && (!st.fStatut || p.statut === st.fStatut) && (!st.fType || p.type === st.fType) && (!st.fPar || p.par === st.fPar) && (+st.fScore === 0 || (p.score || 0) >= +st.fScore));
    const filtres = `<div class="cai-filtres">${menu('fstatut', STATUTS_F, st.fStatut, 'Statut')}${menu('ftype', [['', 'Toute ressemblance'], ...Object.entries(TYPE)], st.fType, 'Ressemblance')}${parNoms.length > 1 || st.fPar ? menu('fpar', [['', 'Tous les vendeurs'], ...parNoms.map(n => [n, n])], st.fPar, 'Vendeur') : ''}${menu('fscore', SCORES, st.fScore, 'Score')}</div>`;
    const sc = n => n == null ? '—' : `<span class="${n >= 90 ? 'cai-ko' : n >= 70 ? 'cai-att' : ''}">${n}</span>`;
    const jours = Math.round((new Date(D.au) - new Date(D.du)) / 864e5) + 1;
    const res = resume(P.length ? `<b>${P.length} ${pl(P.length, 'paire', 'paires')}</b> du ${fD(D.du)} au ${fD(D.au)} (${jours} ${pl(jours, 'jour', 'jours')}), <span class="${D.nouvelles ? 'cai-att' : ''}">${D.nouvelles} à vérifier</span>, <span class="${D.paiementDifferent ? 'cai-ko' : ''}">${D.paiementDifferent} payées autrement</span>. Le plus suspect : les mêmes produits payés autrement (espèces contre carte). La plupart des autres sont deux clients à la suite au coup de feu.`
      : `Aucune paire du ${fD(D.du)} au ${fD(D.au)}. « Analyser » cherche les tickets semblables de la période.`);
    // (05/12/2026, audit complet, part 4, B13) L'heure, le n° et le montant des tickets ne se lisent que sur 14 jours portant
    // des paires (les plus récents) : les autres jours le disent.
    const sans = D.joursSansDetail > 0 ? `<p class="cai-aide cai-att">Heure, n° et montant des tickets lus sur les 14 jours les plus récents qui portent des paires : ${D.joursSansDetail} ${pl(D.joursSansDetail, 'jour plus ancien reste', 'jours plus anciens restent')} sans ce détail. Resserrez la période pour le voir.</p>` : '';
    const corps = V.map(p => {
      const s = STATUT[p.statut] || STATUT.NEW, o = st.pOuv === p.id;
      const tr = `<tr class="${o ? 'cai-ouv' : ''}"><td>${fD(p.jour)}</td><td>${TYPE[p.type]}<span class="sub">${resumeLignes(p.lignes)}</span></td>
        <td>${tk(p.t1)}<span class="sub">${p.t1.total != null ? fE(p.t1.total) + ' · ' : ''}${esc(p.t1.paiement)}</span></td><td>${tk(p.t2)}<span class="sub">${p.t2.total != null ? fE(p.t2.total) + ' · ' : ''}<span class="${p.paiementDifferent ? 'cai-ko' : ''}">${esc(p.t2.paiement)}</span></span></td>
        <td class="num">${ecart(p.ecart)}</td><td class="num">${sc(p.score)}</td><td>${esc(p.par || '—')}${p.caisse ? `<span class="sub">${esc(p.caisse)}</span>` : ''}</td><td class="${s[1]}">${s[0]}</td><td class="cai-act"><button type="button" class="linklike" data-act="paire" data-id="${p.id}">${o ? 'fermer' : 'comparer'}</button></td></tr>`;
      return o ? tr + detailPaire(p) : tr;
    }).join('');
    const filtre = st.fStatut || st.fType || st.fPar || +st.fScore > 0;
    const vides = { nv: 'Aucune paire à vérifier.', pm: 'Aucune paire payée autrement : les mêmes produits ont été payés de la même façon.', mp: 'Aucune paire payée de la même façon.', tout: '' };
    return tete(seg('cf', [['nv', 'À vérifier ' + D.nouvelles], ['tout', 'Toutes ' + P.length], ['pm', 'Paiement différent ' + D.paiementDifferent], ['mp', 'Même paiement ' + (P.length - D.paiementDifferent)]], st.cf) + `<button type="button" class="linklike" data-act="rapport">rapport PDF</button>`)
      + barre + res + sans + (P.length ? filtres : '') + (V.length ? carte(`<table><thead><tr><th>Jour</th><th>Ressemblance</th><th>Premier ticket</th><th>Second ticket</th><th class="num">Écart</th><th class="num">Score</th><th>Par</th><th>Statut</th><th></th></tr></thead><tbody>${corps}</tbody></table>`)
        : (P.length ? attente(filtre ? 'Aucune paire pour ces filtres.' : vides[st.cf]) : ''));
  }
  function detailPaire(p) {
    const cmp = p.lignes.map(l => { const d = DIFF[l.diff] || DIFF.autre; return `<tr><td>${esc(l.nom)}</td><td class="num">${l.q1 ? fQ(l.q1) : '—'}</td><td class="num ${l.diff === 'pareil' ? '' : d[1]}">${l.q2 ? fQ(l.q2) : '—'}</td><td class="${d[1]}">${d[0]}</td></tr>`; }).join('');
    const min = p.ecart == null ? '' : p.ecart < 60 ? 'à moins d’une minute d’écart' : 'à ' + Math.round(p.ecart / 60) + ' ' + pl(Math.round(p.ecart / 60), 'minute', 'minutes') + ' d’écart';
    const meme = p.t1.caisse && p.t2.caisse ? (p.t1.caisse === p.t2.caisse ? ', à la même caisse' : ', à deux caisses') : '';
    const bouton = (s, lib, cls) => p.statut === s ? '' : `<button type="button" class="btn ${cls == null ? 'btn--ghost' : cls} btn--sm" data-act="statut" data-id="${p.id}" data-v="${s}"${st.busy ? ' disabled' : ''}>${lib}</button>`;
    const det = [p.detecteLe ? `Repérée le ${fD(p.detecteLe)} à ${esc(p.detecteLe.slice(11, 16))}` : '', p.score != null ? `score ${p.score} sur 100` : '', p.especes ? 'les deux en espèces' : ''].filter(Boolean).join(', ');
    return `<tr class="cai-det"><td colspan="9">${cmp ? `<table class="cai-mini"><thead><tr><th>Produit</th><th class="num">${tk(p.t1)}</th><th class="num">${tk(p.t2)}</th><th></th></tr></thead><tbody>${cmp}</tbody></table>` : ''}
      <div class="cai-fin cai-sous"><span class="cai-aide">${p.resume ? esc(p.resume) + ' ' : ''}Les deux tickets ont été encaissés ${min}${meme}${p.paiementDifferent ? `, <span class="cai-ko">payés autrement (${esc(p.t1.paiement)}, puis ${esc(p.t2.paiement)})</span>` : ''}. Deux clients qui prennent la même chose, ou un ticket refait ?${det ? ' ' + det + '.' : ''}</span>
      <span class="cai-btns"><button type="button" class="linklike" data-act="voir" data-id="${p.id}">voir les tickets</button>${bouton('NEW', 'À vérifier')}${bouton('FALSE_POSITIVE', 'Fausse alerte')}${bouton('REVIEWED', 'Vérifiée')}${bouton('IGNORED', 'Ignorer')}${bouton('CONFIRMED', 'Confirmer', '')}</span></div>${sansMagasin('classer une paire')}</td></tr>`;
  }

  /* ── Les fenêtres ───────────────────────────────────────────────────────────────────────────────────────────── */
  function fen(titre, corps, actions) {
    const m = st.mo;
    return `<div class="confirm cai-fen" data-act="fermer-fond"><div class="confirm__box card" role="dialog" aria-modal="true" aria-label="${esc(titre)}">
      <div class="cai-fen-tete"><h3>${esc(titre)}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO_X)}</button></div>${corps}
      ${m && m.err ? `<div class="cai-msg cai-ko">${esc(m.err)}${m.corps && m.corps.refus ? ' <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button>' : ''}</div>` : ''}<div class="confirm__actions">${actions}</div></div></div>`;
  }
  // (05/12/2026, audit complet, part 4, A3) Sans le compte du magasin, le bouton de la fenêtre est désactivé (elle le dit).
  const pied = (lib, act, ok, danger) => `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn ${danger ? 'btn--danger' : 'btn--primary'}${st.mo && st.mo.busy ? ' is-busy' : ''}" data-act="${act}"${ok && magasinConnecte() && !(st.mo && st.mo.busy) ? '' : ' disabled'}>${lib}</button>`;
  const ticketDe = id => { const T = st.D['tickets|' + st.jour]; return (T && T.ok && T.tickets.find(t => t.id === id)) || null; };
  function fenCourante() {
    const m = st.mo;
    if (!m) { return ''; }
    if (m.type === 'rattacher') {
      const t = ticketDe(m.id) || {};
      const R2 = m.res, liste = !R2 ? '<p class="cai-aide">Lecture des clients…</p>' : R2.err ? `<p class="cai-ko">${esc(R2.err)}</p>`
        : !R2.clients.length ? `<p class="cai-aide">Aucun ${m.cible === 'b2b' ? 'client entreprise' : 'client particulier'}${m.q ? ' pour « ' + esc(m.q) + ' »' : ''}. Un nouveau client se crée dans Vendre › Clients.</p>`
          : `<div class="cai-choix">${R2.clients.map(c => `<button type="button" class="${m.choix === c.id ? 'cai-on' : ''}" data-act="choix" data-v="${c.id}">${esc(c.nom)}<span>${[c.tva, c.ville, c.differe ? 'paiement différé possible' : ''].filter(Boolean).map(esc).join(' · ') || '&nbsp;'}</span></button>`).join('')}</div>${R2.total > R2.clients.length ? `<p class="cai-aide">${R2.total - R2.clients.length} de plus : précisez la recherche.</p>` : ''}`;
      return fen(`Rattacher le ticket n° ${t.n || ''} à un client`, `<p class="cai-aide">${fJ(st.jour)}${t.h ? ' à ' + esc(t.h) : ''}${t.total != null ? ' · ' + fE(t.total) : ''}. Le client apparaît sur le ticket et, s’il faut une facture, dans Factures › À facturer.</p>
        ${seg('cible', [['b2b', 'Entreprise'], ['b2c', 'Particulier']], m.cible)}
        <input class="input" type="search" id="cai-cl" placeholder="Nom, TVA, ville" value="${esc(m.q)}" aria-label="Rechercher un client">${liste}
        <label class="cai-case"><input type="checkbox" data-champ="moFacture"${m.facture ? ' checked' : ''}> Facture requise pour ce ticket</label>
        ${t.client ? `<p class="cai-aide">Aujourd’hui : ${esc(t.client.nom)}. <button type="button" class="linklike" data-act="detacher">retirer le client</button></p>` : ''}${sansMagasin('rattacher un ticket')}`,
      pied('Rattacher', 'rattacher-ok', !!m.choix));
    }
    if (m.type === 'remarque') {
      return fen('Remarque sur le ticket', `<p class="cai-aide">Elle se lit dans TF Buddy et ici, sur le détail du ticket.</p><textarea class="input cai-txt" data-champ="moTexte" maxlength="255">${esc(m.texte)}</textarea>${sansMagasin('noter une remarque')}`, pied('Enregistrer', 'remarque-ok', true));
    }
    if (m.type === 'annuler') {
      return fen(`Annuler la correction ${m.numero}`, `<p class="cai-aide">Le ticket redevient comme avant cette correction : ce qui avait été rendu compte de nouveau dans le chiffre. Le PDF de la correction garde la trace de l’annulation.</p>
        <label class="cai-lab" for="cai-amotif">Motif <em>obligatoire</em></label><textarea id="cai-amotif" class="input cai-txt" data-champ="moMotif" placeholder="Pourquoi l’annuler">${esc(m.motif)}</textarea>${sansMagasin('annuler une correction')}`,
      pied('Annuler la correction', 'annuler-ok', m.motif.trim().length >= 3, true));
    }
    return '';
  }
  let minuterie = null;
  function chercherClients() {
    const m = st.mo;
    if (!m || m.type !== 'rattacher') { return; }
    const cle = m.cible + '|' + m.q;
    m.cle = cle;
    get('/dashboard/caisse/clients', { type: m.cible, q: m.q }).then(d => { if (st.mo === m && m.cle === cle) { m.res = d.ok ? d : { err: d.motif || 'TF Buddy ne rend pas les clients.' }; rendre(); } })
      .catch(e => { if (st.mo === m && m.cle === cle) { m.res = { err: e.message }; rendre(); } });
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  function rendre() {
    if (!st.el) { return; }
    const actif = document.activeElement, id = actif && st.el.contains(actif) && actif.id ? actif.id : null, pos = id && actif.selectionStart != null ? actif.selectionStart : null;
    const champ = actif && st.el.contains(actif) && actif.dataset && actif.dataset.champ ? [actif.dataset.champ, actif.dataset.id || ''] : null;
    const corps = st.onglet === 'corrections' ? pageCorrections() : st.onglet === 'controle' ? pageControle() : pageTickets();
    const lecture = Object.keys(st.lit).filter(k => k !== 'compte').length > 0;
    st.el.innerHTML = `<div class="cai">${lecture ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>${fenCourante()}`;
    const re = id ? st.el.querySelector('#' + id) : champ ? st.el.querySelector(`[data-champ="${champ[0]}"]${champ[1] ? `[data-id="${champ[1]}"]` : ''}`) : null;
    if (re) { re.focus(); if (pos != null && re.setSelectionRange) { try { re.setSelectionRange(pos, pos); } catch (e) { /* champ sans curseur */ } } }
  }
  /* (05/12/2026, audit complet, part 4, B3) Le « change » d'une quantité part quand le champ perd le focus : au milieu d'un
   * clic (bouton de la souris enfoncé) ou d'une tabulation. Redessiner tout le module à ce moment remplaçait le motif ou le
   * bouton visé : le clic et la frappe se perdaient. L'état est à jour tout de suite ; le rendu attend la fin du geste
   * (bouton relâché, focus posé), et rendre() rend le focus au champ où il est arrivé. */
  let appui = false, aRendre = false, ecoute = false;
  function rendreApres() { aRendre = true; if (!appui) { setTimeout(rendreAttendu, 0); } }
  function rendreAttendu() { if (aRendre && !appui) { aRendre = false; rendre(); } }
  const relache = () => { if (appui) { appui = false; setTimeout(rendreAttendu, 0); } };
  /** (05/12/2026, audit complet, part 4, A1) Échap ferme la fenêtre ouverte, comme la visionneuse ; pas pendant l'envoi. */
  function clavier(ev) {
    if (ev.key !== 'Escape' || ev.defaultPrevented || !st.mo || st.mo.busy || !st.el || !st.el.isConnected || document.getElementById('db-doc')) { return; }
    ev.preventDefault(); st.mo = null; rendre();
  }
  function allerOnglet(o, garder) {
    if (!ONGLETS.some(x => x[0] === o)) { return; }
    st.onglet = o; if (!garder) { st.msg = null; } st.mo = null;
    if (o !== 'corrections') { st.cor = null; }
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }
  /** Après une écriture sur un ticket : la liste du jour et son détail se relisent. */
  function ticketChange(t) {
    const T = st.D['tickets|' + st.jour];
    if (T && T.ok && t) { const i = T.tickets.findIndex(x => x.id === t.id); if (i >= 0) { T.tickets[i] = Object.assign({}, t, { n: T.tickets[i].n }); } }
    if (t) { delete st.D['ticket|' + t.id]; }
    R.tickets(st.jour, true); if (st.ouvert) { R.ticket(st.ouvert, true); }
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id != null ? +a.dataset.id : null, v = a.dataset.v, m = st.mo;
    if (act === 'fermer-fond') { if (ev.target === a && !(m && m.busy)) { st.mo = null; rendre(); } return; }
    if (a.tagName === 'LABEL') { return; }
    ev.preventDefault();
    switch (act) {
      case 'fermer': if (!(m && m.busy)) { st.mo = null; rendre(); } break;
      case 'relire': st.D = {}; st.err = {}; rendre(); charger(true); break;
      case 'tfb-connecter': C.connecter(() => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); break;
      case 'onglet': allerOnglet(v); break;
      // Tickets.
      case 'jour': { const j = decaler(st.jour, +v); if (j <= AUJ()) { st.jour = j; st.ouvert = null; st.plus = false; st.msg = null; rendre(); charger(false); } break; }
      case 'filtre': st.filtre = v; st.plus = false; rendre(); break;
      case 'plus': st.plus = true; rendre(); break;
      case 'ticket': st.ouvert = st.ouvert === id ? null : id; rendre(); if (st.ouvert) { R.ticket(id); } break;
      case 'recu': { const D = st.D['ticket|' + id], t = D && D.ok ? D.ticket : ticketDe(id); pdf({ type: 'recu', id }, t && t.facturee ? 'Facture' : null); break; }
      case 'remarque': { const D = st.D['ticket|' + id]; st.mo = { type: 'remarque', id, texte: (D && D.ok && D.ticket.remarque) || '' }; rendre(); break; }
      case 'rattacher': { const t = ticketDe(id) || {}; st.mo = { type: 'rattacher', id, cible: t.client && !t.client.pro ? 'b2c' : 'b2b', q: '', choix: t.client ? t.client.id : 0, facture: t.client ? !!t.facture : true, res: null }; rendre(); chercherClients(); break; }
      case 'cible': m.cible = v; m.choix = 0; m.res = null; m.facture = v === 'b2b'; rendre(); chercherClients(); break;
      case 'choix': m.choix = +v; rendre(); break;
      case 'rattacher-ok': ecrire('rattacher', { id: m.id, client: m.choix, facture: m.facture }, d => (d.ticket && d.ticket.client ? 'Ticket rattaché à ' + d.ticket.client.nom : 'Ticket rattaché') + (m.facture ? ', facture requise.' : '.'), d => ticketChange(d.ticket)); break;
      case 'detacher': ecrire('rattacher', { id: m.id, client: 0, facture: false }, 'Le ticket n’a plus de client.', d => ticketChange(d.ticket)); break;
      case 'facture': ecrire('facture', { id, facture: v === '1' }, v === '1' ? 'Facture requise : le ticket passe dans Factures › À facturer.' : 'Le ticket ne demande plus de facture.', d => ticketChange(d.ticket)); break;
      case 'remarque-ok': ecrire('remarque', { id: m.id, remarque: m.texte }, m.texte.trim() ? 'Remarque enregistrée.' : 'Remarque effacée.', d => ticketChange(d.ticket)); break;
      case 'corriger': {
        const t = ticketDe(id) || {}, D = st.D['ticket|' + id];
        const pay = D && D.ok && D.etat && D.etat.idPaiement != null ? D.etat.idPaiement : t.idPaiement;
        st.cor = { id, n: t.n || 0, jour: st.jour, lignes: {}, offerts: {}, motif: '', rb: [1, 2, 15].includes(pay) ? pay : 2, produit: 'WASTE', cle: uuid() };
        allerOnglet('corrections'); break;
      }
      case 'cq': { const D = st.D['acor|' + st.cor.id], l = D && D.ok ? D.etat.lignes.find(x => x.id === id) : null; if (l) { st.cor.lignes[id] = q3(Math.max(0, Math.min(l.reste, (+st.cor.lignes[id] || 0) + +v))); rendre(); } break; }
      case 'remb': st.cor.rb = +v; rendre(); break;
      case 'disp': st.cor.produit = v; rendre(); break;
      case 'cor-retour': { const j = st.cor ? st.cor.jour : st.jour; st.cor = null; st.jour = j; allerOnglet('tickets'); break; }
      case 'cor-ok': {
        const c = st.cor;
        ecrire('corriger', { id: c.id, motif: c.motif.trim(), rembourse: c.rb, produit: c.produit, lignes: c.lignes, offerts: c.offerts, cle: c.cle },
          d => `Correction ${d.correction && d.correction.numero ? d.correction.numero + ' ' : ''}enregistrée${d.montant ? ' : − ' + fE(d.montant) + ' à rendre en ' + REMB.find(x => x[0] === c.rb)[1].toLowerCase() : ''}.`,
          () => { st.cor = null; st.mois = AUJ().slice(0, 7); Object.keys(st.D).forEach(k => { if (/^(corrections|ticket|acor|tickets)\|/.test(k)) { delete st.D[k]; } }); R.corrections(true); });
        break;
      }
      // Corrections.
      case 'cstatut': st.cStatut = v; st.cOuv = null; rendre(); R.corrections(); break;
      case 'c-ticket': st.cTicket = v; st.cOuv = null; rendre(); R.corrections(); break;
      case 'c-mois': st.cTicket = null; st.cQ = ''; st.cOuv = null; rendre(); R.corrections(); break;
      case 'c-tout': st.cJour = null; st.cTard = false; rendre(); break;
      case 'cdet': st.cOuv = st.cOuv === id ? null : id; rendre(); if (st.cOuv) { R.correction(id); } break;
      case 'cpdf': pdf({ type: 'correction', id }); break;
      case 'cann': { const D = st.D[cleCorr()], c = D && D.ok ? D.corrections.find(x => x.id === id) : null; st.mo = { type: 'annuler', id, numero: c ? c.numero : '', motif: '' }; rendre(); break; }
      case 'annuler-ok': ecrire('annuler', { id: m.id, motif: m.motif.trim() }, `Correction ${m.numero} annulée : le ticket est revenu comme avant.`, () => { Object.keys(st.D).forEach(k => { if (/^(corrections|correction|ticket|tickets)\|/.test(k)) { delete st.D[k]; } }); R.corrections(true); }); break;
      // Contrôle.
      case 'cf': st.cf = v; st.pOuv = null; rendre(); break;
      case 'paire': st.pOuv = st.pOuv === id ? null : id; rendre(); break;
      case 'rapport': {
        // Le rapport porte les paires que l'écran montre : segment et filtres (04/12/2026, audit fonctionnel, part 3, différent 2).
        const D = st.D[cleCtl()], p = st.fPar && D && D.ok ? D.paires.find(x => x.par === st.fPar && x.idPar) : null;
        const f = { cf: st.cf, statut: st.fStatut, ressemblance: st.fType, par: st.fPar, idPar: p ? p.idPar : '', score: +st.fScore > 0 ? st.fScore : '' };
        pdf(Object.assign({ type: 'controle', du: st.du, au: st.au }, Object.fromEntries(Object.entries(f).filter(([, x]) => x !== '' && x != null)))); break;
      }
      case 'analyser': ecrire('analyser', { du: st.du, au: st.au, fenetre: st.fen },
        d => `Analyse faite du ${fD(d.du)} au ${fD(d.au)} : ${d.trouvees} ${pl(d.trouvees, 'paire trouvée', 'paires trouvées')}, dont ${d.nouvelles} ${pl(d.nouvelles, 'nouvelle', 'nouvelles')}${d.comparees ? ' (' + nf(d.comparees) + ' paires de tickets comparées)' : ''}.`,
        () => { R.controle(true); R.compte(true); }); break;
      case 'statut': ecrire('statut', { id, statut: v }, `Paire classée « ${(STATUT[v] || ['?'])[0]} ».`, () => {
        const D = st.D[cleCtl()];
        if (D && D.ok) { const p = D.paires.find(x => x.id === id); if (p) { p.statut = v; } D.nouvelles = D.paires.filter(x => x.statut === 'NEW').length; }
        st.pOuv = null; R.compte(true);
      }); break;
      case 'voir': {
        const D = st.D[cleCtl()], p = D && D.ok ? D.paires.find(x => x.id === id) : null;
        if (p) { st.jour = p.jour; st.filtre = 'tous'; st.q = ''; st.plus = true; st.ouvert = p.t1.id; allerOnglet('tickets'); R.ticket(p.t1.id); }
        break;
      }
    }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ, m = st.mo, change = ev.type === 'change';
    // La recherche se rend à la frappe ; le `change` qui suit le blur relançait un rendu sur un champ déjà remplacé
    // (04/12/2026, audit fonctionnel, part 3, confort 1).
    if (t.id === 'cai-q') { if (!change) { st.q = t.value; rendre(); } return; }
    if (t.id === 'cai-cq') { if (!change) { st.cQ = t.value; rendre(); } return; }
    if (t.id === 'cai-cl' && m) { m.q = t.value; m.choix = 0; clearTimeout(minuterie); minuterie = setTimeout(chercherClients, 250); return; }
    if (!c) { return; }
    const val = t.value;
    switch (c) {
      case 'jour': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val) && val <= AUJ()) { st.jour = val; st.ouvert = null; st.plus = false; rendre(); charger(false); } break;
      case 'mois': if (change && /^\d{4}-\d{2}$/.test(val)) { st.mois = val; st.cTicket = null; st.cOuv = null; st.cJour = null; st.cTard = false; rendre(); R.corrections(); } break;
      case 'du': case 'au': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val)) {
        st[c] = val; if (st.du > st.au) { if (c === 'du') { st.au = st.du; } else { st.du = st.au; } }
        if (Math.round((new Date(st.au) - new Date(st.du)) / 864e5) > 30) { if (c === 'du') { st.au = decaler(st.du, 30); } else { st.du = decaler(st.au, -30); } }
        if (st.au > AUJ()) { st.au = AUJ(); }
        st.pOuv = null; rendre(); R.controle();
      } break;
      case 'fen': st.fen = +val; break;
      case 'fstatut': if (change) { st.fStatut = val; st.pOuv = null; rendre(); } break;
      case 'ftype': if (change) { st.fType = val; st.pOuv = null; rendre(); } break;
      case 'fpar': if (change) { st.fPar = val; st.pOuv = null; rendre(); } break;
      case 'fscore': if (change) { st.fScore = val; st.pOuv = null; rendre(); } break;
      case 'cper': if (change) { st.cJour = null; st.cTard = false; if (val === 'libre') { const [y, mm] = st.mois.split('-').map(Number); st.cDu = st.mois + '-01'; st.cAu = ymd(new Date(y, mm, 0)); if (st.cAu > AUJ()) { st.cAu = AUJ(); } } else { st.cDu = st.cAu = null; } st.cTicket = null; st.cOuv = null; rendre(); R.corrections(); } break;
      case 'cdu': case 'cau': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val)) { st.cJour = null; st.cTard = false;
        if (c === 'cdu') { st.cDu = val; } else { st.cAu = val; }
        if (st.cDu > st.cAu) { if (c === 'cdu') { st.cAu = st.cDu; } else { st.cDu = st.cAu; } }
        if (Math.round((new Date(st.cAu) - new Date(st.cDu)) / 864e5) > 365) { if (c === 'cdu') { st.cAu = decaler(st.cDu, 365); } else { st.cDu = decaler(st.cAu, -365); } }
        if (st.cAu > AUJ()) { st.cAu = AUJ(); }
        st.cTicket = null; st.cOuv = null; rendre(); R.corrections();
      } break;
      case 'cselon': if (change) { st.cSelon = val; st.cTard = false; st.cOuv = null; rendre(); R.corrections(); } break;
      case 'crendu': if (change) { st.cRendu = val; st.cOuv = null; rendre(); R.corrections(); } break;
      case 'cpar': if (change) { st.cPar = val; st.cOuv = null; rendre(); } break;
      case 'cq': if (change && val !== '') { const D = st.D['acor|' + st.cor.id], l = D && D.ok ? D.etat.lignes.find(x => x.id === +t.dataset.id) : null; if (l) { st.cor.lignes[l.id] = q3(Math.max(0, Math.min(l.reste, +String(val).replace(',', '.') || 0))); rendreApres(); } } break;
      case 'coff': if (change) { st.cor.offerts[+t.dataset.id] = val === '' ? null : Math.max(0, Math.round(+String(val).replace(',', '.') || 0)); rendreApres(); } break;   // B3 : rendreApres
      case 'motif': { const avant = st.cor.motif.trim().length >= 3; st.cor.motif = val; if (avant !== (val.trim().length >= 3)) { rendre(); } break; }
      case 'moFacture': m.facture = t.checked; break;
      case 'moTexte': m.texte = val; break;
      case 'moMotif': { const avant = m.motif.trim().length >= 3; m.motif = val; if (avant !== (val.trim().length >= 3)) { rendre(); } break; }
    }
  }

  window.DashCaisse = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.aller = o.aller || st.aller; st.onCompte = o.onCompte || st.onCompte; st.onOnglet = o.onOnglet || st.onOnglet;
      const neuf = !st.el || st.shop !== String(shop);
      if (neuf) {
        const a = AUJ();
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, mo: null, jour: a, filtre: 'tous', q: '', ouvert: null, plus: false,
          cor: null, mois: a.slice(0, 7), cStatut: '', cQ: '', cTicket: null, cOuv: null, cJour: null, cTard: false, du: decaler(a, -2), au: a, fen: 3, cf: 'pm', pOuv: null });
        st.el = document.createElement('div'); st.el.className = 'cai-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie);
        st.el.addEventListener('pointerdown', () => { appui = true; }, true);   // B3
        if (!ecoute && typeof document.addEventListener === 'function') { ecoute = true; document.addEventListener('pointerup', relache, true); document.addEventListener('pointercancel', relache, true); document.addEventListener('keydown', clavier); }
      }
      const L = ONGLETS.map(x => x[0]);
      const onglet = o.intention && L.includes(o.intention.onglet) ? o.intention.onglet : L.includes(o.onglet) ? o.onglet : (L.includes(st.onglet) ? st.onglet : 'tickets');
      if (onglet !== st.onglet) { st.msg = null; st.mo = null; if (onglet !== 'corrections') { st.cor = null; } }
      st.onglet = onglet;
      if (st.onOnglet) { st.onOnglet(onglet); }
      // Depuis Rapports (04/12/2026, lot 4 de la reprise, confort 15) : les corrections d'un jour, ou une correction faite
      // plus tard, cherchée par son numéro dans le mois où elle a été faite et ouverte ; ou les ventes du mois corrigées
      // plus tard (`selon: 'vente'`, `tard`, décision 01 de l'audit du 04/12/2026 : le filtre n'est plus remis à vide).
      const it = o.intention || {};
      if (onglet === 'corrections' && /^\d{4}-\d{2}$/.test(String(it.mois || '')) && String(it.mois) <= AUJ().slice(0, 7)) {
        const cid = /^\d+$/.test(String(it.correction || '')) ? +it.correction : 0;
        const jour = !cid && /^\d{4}-\d{2}-\d{2}$/.test(String(it.jour || '')) ? String(it.jour) : null, vente = !cid && !jour && it.selon === 'vente';
        Object.assign(st, { cor: null, mois: String(it.mois), cTicket: null, cStatut: '', msg: null, cDu: null, cAu: null, cSelon: vente ? 'vente' : '', cRendu: '', cPar: '', cOuv: cid || null, cQ: cid ? String(it.numero || '').slice(0, 40) : '',
          cJour: jour, cTard: vente && !!it.tard });
      }
      // Un ticket trouvé par la recherche de la barre du haut (module 14, 03/12/2026) : ouvert, à son jour.
      const tk = o.intention && /^\d+$/.test(String(o.intention.ticket || '')) ? +o.intention.ticket : 0;
      if (tk && onglet === 'tickets') {
        Object.assign(st, { ouvert: tk, filtre: 'tous', q: '', plus: true, msg: null });
        R.ticket(tk).then(d => {
          const v = d && d.ticket ? String(d.ticket.jour || d.ticket.le || '') : '', j = /^\d{4}-\d{2}-\d{2}/.test(v) ? v.slice(0, 10) : null;
          if (j && j !== st.jour && j <= AUJ() && st.ouvert === tk) { st.jour = j; rendre(); charger(false); }
        });
      }
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; rendre(); charger(true); } },
    onglets: () => ONGLETS.map(x => x[0]),
    /** Le nombre de paires à vérifier (30 jours) ; null sans le compte du magasin. Pour le rail, avant la première visite. */
    compte(shop, apiBase) {
      const api = apiBase || st.api;
      return window.DashTfb.entetes(String(shop), api)
        .then(h => fetch(api + '/dashboard/caisse/compte?' + new URLSearchParams({ shop: String(shop) }).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' }))
        .then(r => r.ok ? r.json() : {}).then(d => (d && d.ok ? d.aVerifier : null)).catch(() => null);
    },
  };
})();
