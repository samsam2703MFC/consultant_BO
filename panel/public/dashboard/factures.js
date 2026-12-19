/* Dashboard magasin › Les chiffres › Factures (03/12/2026, module 3 du transfert de TF Buddy ; Sam : « fais tout »). Le
 * menu Finances › Factures et Paiements différés du panel TF Buddy, en cinq onglets :
 *   - À FACTURER : les clients qui ont des tickets « facture requise » ; un client choisi, ses tickets cochés, la date de
 *     la facture (un ticket d'un autre mois demande une confirmation), « Établir la facture » ;
 *   - PAIEMENTS DIFFÉRÉS : de même pour les tickets non payés à la caisse, avec le délai de paiement (celui du client,
 *     sinon 14 jours), la remise personnelle du client et un bon de commande commun ;
 *   - ÉMISES : les factures d'un mois ou d'une année (À payer, En retard, Payées, Différées) ; le détail (lignes, tickets,
 *     notes de crédit), le PDF (français, néerlandais, anglais), « Marquer payée », l'e-mail, Peppol, la note de crédit
 *     (une quantité réduite ligne par ligne, motif obligatoire), la relance du client (aimable ou ferme) ;
 *   - DOCUMENTS : le récapitulatif d'un mois (PDF) et ses documents, factures et notes de crédit ;
 *   - PEPPOL : l'envoi électronique aux entreprises, ce qui reste à envoyer, les erreurs dites en clair.
 * Le rail compte en bordeaux les clients à facturer. Rien au téléphone. Tout se lit et s'écrit dans TF Buddy
 * (panel/src/factures.php : GET /dashboard/factures/…, POST /dashboard/factures/{action}) ; les écritures avec le compte
 * du magasin connecté depuis le dashboard (tfb-magasin.js). Les classes de mise en page sont celles de la Caisse
 * (caisse.css, .cai-*), plus factures.css (.fac-*). Sobre : pas de badge, la couleur du texte dit l'état.
 *
 * Les impayés d'un client (03/12/2026, audit des doublons, doublon 8 ; docs/maquettes/impayes-une-lecture) : la fiche
 * d'une entreprise (Clients) ouvre Émises sur ce client (`intention.client`, et `relancer` pour la fenêtre de relance,
 * l'échu coché) ; la même lecture (`GET /dashboard/factures/impayees`) et le même calcul (`resume` : échu, à échoir).
 * `window.DashFactures.racine(shop, {apiBase, onglet, onCompte, onOnglet, intention})` rend l'élément du module, gardé
 * d'un rendu à l'autre ; `relire()` relit l'onglet ouvert ; `compte(shop, apiBase)` → Promise du nombre de clients à
 * facturer, pour le rail avant la première visite.
 *
 * La reprise du 04/12/2026 (audit, lot 1 ; docs/maquettes/reprise-factures) : Peppol lisible et contrôlé avant l'envoi —
 * l'onglet Peppol dit si le magasin est inscrit (« Inscrire le magasin » sinon) et, sur chaque ligne, ce qui manque à la
 * fiche de l'entreprise (identifiant Peppol, adresse : « compléter la fiche » ouvre Clients › Entreprises B2B) ; un refus
 * est dit en clair, jamais en JSON ; un envoi « en cours » n'a pas de bouton ; une issue incertaine se relit, sans second
 * envoi. Le détail d'une facture corrige le destinataire (VIES par /dashboard/clients/tva) et la référence, et la remarque
 * de ses tickets ; la note de crédit change prix, remise et quantité, retire ou ajoute un produit ; un ticket différé
 * reçoit son bon de commande et ses remises par produit ; Émises montre les entreprises aux impayés, et toutes les
 * factures d'un client ; le PDF s'ouvre après « Établir ».
 *
 * Le lot 4 (le confort, 04/12/2026 ; docs/maquettes/reprise-factures, `lot4-*`) : une case par facture dans Émises et
 * dans les factures d'un client, « Télécharger les n (ZIP) » (le ZIP de TF Buddy tel quel, `POST /dashboard/factures/zip`,
 * dans la langue choisie) ; le PDF aussi en polonais et en italien (l'original de TF Buddy) ; la recherche prend une
 * date (« 24/11 », « 24/11/2026 »).
 *
 * Les bloquants de l'audit fonctionnel du 04/12/2026 : une entreprise sans identifiant Peppol s'envoie et se renvoie (TF
 * Buddy la cherche par son numéro de TVA) ; un avertissement discret le dit, dans le détail et l'onglet Peppol (une ligne,
 * le détail au survol). Bloquent seulement un identifiant mal écrit, l'adresse, et ni identifiant ni TVA. Le montant d'une
 * note de crédit est ce qu'elle retire, en négatif (le serveur le calcule).
 *
 * Le Directeur financier de Troop (09/12/2026, docs/maquettes/rappels-paiement-financier) : dans Émises › Impayés des
 * entreprises, sa bande (humeur, à valider, rappels prévus, à appeler, payé après rappel sur 30 jours, le mode, Réglages)
 * et une colonne Suivi ; dans les factures à payer d'une entreprise, ce qui l'attend (Envoyer · Modifier · Écarter,
 * Appelé), Suspendre et Lever, et son fil. Les rappels partent de la boîte du magasin (et par SMS), derrière son verrou ;
 * les délais (7 · 14 · 7) sont ceux du réseau. Le serveur : panel/src/rappels_agent.php.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ');
  const fE = n => n == null ? '—' : nf(n, 2) + ' €';
  const fQ = n => nf(n, Number.isInteger(+n) ? 0 : 3);
  const fD = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '—';
  const fDA = s => s ? fD(s) + '/' + String(s).slice(0, 4) : '—';
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const fM = m => /^\d{4}-\d{2}$/.test(m || '') ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : (/^\d{4}$/.test(m || '') ? 'l’année ' + m : '—');
  /** « de novembre 2026 », « d’octobre 2026 » (05/12/2026, audit complet, part 4 : l'élision, règle de Sam). */
  const deM = m => { const t = fM(m); return (/^[aeiouéèêâ]/i.test(t) ? 'd’' : 'de ') + t; };
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const AUJ = () => ymd(new Date());
  /** Le mois d'avant (AAAA-MM) : celui dont le comptable attend le récapitulatif. */
  const moisAvant = j => { const d = new Date(j.slice(0, 7) + '-15T12:00:00'); d.setMonth(d.getMonth() - 1); return ymd(d).slice(0, 7); };
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  /** Un numéro de TVA remis en forme, ou null (18/12/2026, maquette `docs/maquettes/factures-par-tva`) : la règle de
   *  `facTvaForme` (factures.php). Belge : « BE » + 10 chiffres, commençant par 0 ou 1 (pas
   *  l'ancien numéro à 9 chiffres : il se lirait pendant qu'on tape les dix). Ailleurs dans l'Union : le préfixe du pays, 8 à 12 signes, 7 chiffres au moins. */
  const TVA_PAYS = ['AT', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI'];
  const tvaForme = q => {
    const s = String(q || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
    let m = /^(?:BE)?([01]\d{9})$/.exec(s);
    if (m) { return 'BE' + m[1]; }
    m = /^([A-Z]{2})[0-9A-Z]{8,12}$/.exec(s);
    return m && TVA_PAYS.includes(m[1]) && (s.match(/\d/g) || []).length >= 7 ? s : null;
  };
  const norm = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICO_X = 'M18 6L6 18M6 6l12 12';
  const ONGLETS = [['afacturer', 'À facturer'], ['emises', 'Émises'], ['differes', 'Paiements différés'], ['documents', 'Documents'], ['peppol', 'Peppol']];
  // PL et IT (lot 4) : l'original de TF Buddy dans cette langue ; FR, NL, EN : la pièce recomposée au gabarit.
  const LANGUES = [['fr', 'FR'], ['nl', 'NL'], ['en', 'EN'], ['pl', 'PL'], ['it', 'IT']];

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'afacturer', onCompte: null, onOnglet: null,
    D: {}, err: {}, lit: {}, msg: null, busy: false, mo: null, lang: 'fr',
    att: { facture: { client: null, coches: null, date: null, conf: false }, differe: { client: null, coches: null, date: null, conf: false, delai: null, remise: true } },
    pType: 'mois', mois: null, annee: null, filtre: 'tous', q: '', ouvert: null, avoir: null, client: null, relancer: false,
    dMois: null, pAnnee: null, pFiltre: 'non', aller: null, emVue: 'factures', cVue: 'apayer', zip: { cle: null, ids: {} }, zipBusy: false };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { prefixePost: '/dashboard/factures/' });
  const { get, post } = C;
  const tfb = C.entetes;

  function lire(cle, chemin, prm, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    return get(chemin, prm).then(d => { st.D[cle] = d; apresLecture(cle, d); compter(); return d; })
      .catch(e => { st.err[cle] = e.message; delete st.D[cle]; })
      .finally(() => { delete st.lit[cle]; rendre(); });
  }
  const typeDe = o => o === 'differes' ? 'differe' : 'facture';
  const R = {
    attente: (type, f) => lire('att|' + type, '/dashboard/factures/a-facturer', { type }, f),
    tickets: (type, cl, f) => lire('tk|' + type + '|' + cl, '/dashboard/factures/tickets', { type, client: cl }, f),
    emises: (p, f) => lire('em|' + p, '/dashboard/factures/emises', { periode: p }, f),
    facture: (id, f) => lire('fa|' + id, '/dashboard/factures/facture', { id }, f),
    avoir: (id, f) => lire('av|' + id, '/dashboard/factures/avoir', { id }, f),
    impayees: (cl, f) => lire('imp|' + cl, '/dashboard/factures/impayees', { client: cl }, f),
    compte: f => lire('compte', '/dashboard/factures/compte', null, f),
    // 04/12/2026 : l'inscription Peppol du magasin et la fiche des entreprises ; les produits en vente ; les entreprises
    // aux impayés ; toutes les factures d'un client.
    peppol: (ids, f) => lire('pp|' + ids, '/dashboard/factures/peppol', { clients: ids }, f),
    produits: f => lire('produits', '/dashboard/factures/produits', null, f),
    impClients: f => lire('ic', '/dashboard/factures/impayes-clients', null, f),
    clientTout: (cl, f) => lire('cf|' + cl, '/dashboard/factures/client', { client: cl }, f),
    // 18/12/2026 : l'entreprise du magasin qui porte un numéro de TVA (la recherche d'Émises).
    parTva: (tva, f) => lire('tva|' + tva, '/dashboard/factures/par-tva', { tva }, f),
  };
  /** Les entreprises des documents Peppol d'une année à contrôler (à envoyer, refusés) : la clé de leur lecture. */
  const idsPeppol = D => [...new Set(docsPeppol(D).filter(x => x.etat === 'non' || x.etat === 'erreur').map(x => x.cl).filter(x => x > 0))].sort((a, b) => a - b).slice(0, 80).join(',');
  const periode = () => st.pType === 'annee' ? st.annee : st.mois;

  /** Un client vient d'être lu : ses tickets sont cochés (sauf une demande du webshop), la date proposée reprise. */
  function apresLecture(cle, d) {
    const m = /^tk\|(facture|differe)\|(\d+)$/.exec(cle);
    if (!m || !d || !d.ok) { return; }
    const a = st.att[m[1]];
    if (String(a.client) !== m[2] || a.coches !== null) { return; }
    a.coches = {}; (d.tickets || []).forEach(t => { if (!t.webshop) { a.coches[t.id] = true; } });
    if (m[1] === 'differe') { const po = (d.tickets.find(t => a.coches[t.id] && t.po) || {}).po; if (po) { d.tickets.forEach(t => { if (a.coches[t.id] && t.po !== po) { delete a.coches[t.id]; } }); } }
    a.date = d.date || AUJ(); a.conf = false;
    if (m[1] === 'differe') { a.delai = d.delai || 14; a.remise = !!(d.client && d.client.remisePerso > 0); }
  }

  function charger(force) {
    R.compte(force);
    if (st.onglet === 'afacturer' || st.onglet === 'differes') {
      const type = typeDe(st.onglet), a = st.att[type];
      return Promise.all([R.attente(type, force), a.client ? R.tickets(type, a.client, force) : null]);
    }
    if (st.onglet === 'emises' && st.client && !st.avoir) {
      const c = st.client;
      if (st.cVue === 'toutes') { return Promise.all([R.clientTout(c.id, force), st.ouvert ? R.facture(st.ouvert, force) : null]); }
      if (force) { st.rp.fil = {}; st.rp.filLu = {}; }
      if (!st.rp.d || force) { rpCharger(); }
      return Promise.all([R.impayees(c.id, force).then(D => { if (st.relancer && st.client === c && D && D.ok) { st.relancer = false; ouvrirRelance(c.id, c.nom, null, false); } }), st.ouvert ? R.facture(st.ouvert, force) : null]);
    }
    if (st.onglet === 'emises' && st.emVue === 'impayes' && !st.avoir) { if (!st.rp.d || force) { rpCharger(); } return R.impClients(force); }
    if (st.onglet === 'emises' && !st.avoir && tvaForme(st.q)) { R.parTva(tvaForme(st.q), force); }
    if (st.onglet === 'emises') { return st.avoir ? R.avoir(st.avoir.id, force) : Promise.all([R.emises(periode(), force), st.ouvert ? R.facture(st.ouvert, force) : null, st.ouvert ? R.peppol('', force) : null]); }
    if (st.onglet === 'documents') { return R.emises(st.dMois, force); }
    if (st.onglet === 'peppol') { return R.emises(st.pAnnee, force).then(D => (D && D.ok ? R.peppol(idsPeppol(D), force) : null)); }
    return Promise.resolve();
  }
  function compter() {
    const C = st.D.compte;
    if (st.onCompte && C && C.ok && C.aFacturer != null) { st.onCompte({ factures: C.aFacturer }); }
  }
  /** Ce qu'une écriture change : les listes se relisent. */
  function oublier(re) { Object.keys(st.D).forEach(k => { if (re.test(k)) { delete st.D[k]; } }); }
  function ecrire(action, corps, texte, apres) {
    st.busy = true; st.msg = null; if (st.mo) { st.mo.busy = true; st.mo.err = null; } rendre();
    return post(action, corps).then(d => {
      st.mo = null;
      // Sans réponse de TF Buddy (202) : l'issue est incertaine ; on relit, on ne renvoie pas.
      if (d && d.incertain) { st.msg = { att: d.texte || 'Issue incertaine : relisez dans un instant avant de recommencer.' }; if (apres) { apres(d); } return; }
      const t = typeof texte === 'function' ? texte(d) : texte;
      st.msg = t && typeof t === 'object' ? t : { texte: t };
      if (apres) { apres(d); }
    }).catch(e => {
      if (st.mo) { st.mo.busy = false; st.mo.err = e.message; st.mo.corps = e.corps || null; } else { st.msg = { err: e.message, corps: e.corps || null }; }
      if (e.corps && e.corps.relire) { st.D = {}; charger(true); }
      return Promise.reject(e);
    }).catch(() => null).finally(() => { st.busy = false; rendre(); });
  }
  // Les documents s'ouvrent dans l'aperçu commun (doc.js) : composés au gabarit des documents, l'original TF Buddy à côté.
  const pdf = prm => window.DashDoc.ouvrir({ url: st.api + '/dashboard/factures/document?' + new URLSearchParams(Object.assign({ shop: st.shop, lang: st.lang }, prm)).toString(), entetes: tfb,
    titre: { facture: 'Facture', correction: 'Note de crédit', recap: 'Factures du mois' }[prm.type] || 'Document', original: true, err: m => { st.msg = { err: m }; rendre(); } });

  /* ── Les morceaux de page ───────────────────────────────────────────────────────────────────────────────────── */
  const carte = (h, cls) => `<section class="card table-card cai-carte${cls ? ' ' + cls : ''}"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="cai-res">${h}</p>`;
  const attente = t => C.attente(t);
  const seg = (act, L, on) => `<div class="seg cai-seg" role="group">${L.map(([k, l]) => `<button type="button" class="${String(k) === String(on) ? 'is-on' : ''}" data-act="${act}" data-v="${esc(k)}">${l}</button>`).join('')}</div>`;
  const magasinConnecte = C.connecte;
  const sansMagasin = quoi => magasinConnecte() ? '' : `<p class="cai-aide cai-att">Pour ${quoi}, connectez le compte TF Buddy du magasin : TF Buddy l’inscrit au nom de la personne connectée. <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button></p>`;
  function message() {
    const m = st.msg;
    if (!m) { return ''; }
    const pdfBtn = m.pdf ? ` <button type="button" class="linklike" data-act="fpdf" data-id="${m.pdf}">PDF</button> <button type="button" class="linklike" data-act="aller-emises">voir dans Émises</button>` : '';
    const c = m.corps || {}, fiche = m.fiche || c.fiche;
    return `<div class="cai-msg ${m.err ? 'cai-ko' : m.att ? 'cai-att' : 'cai-ok'}">${esc(m.err || m.att || m.texte)}${pdfBtn}${c.refus ? C.LIEN : ''}${suites(fiche, c)}</div>`;
  }
  /** Après un refus : la fiche de l'entreprise à compléter, l'inscription du magasin sur Peppol. */
  const suites = (fiche, c) => (fiche && fiche.id ? ` <button type="button" class="linklike" data-act="fiche" data-id="${fiche.id}">compléter la fiche de ${esc(fiche.nom || 'l’entreprise')}</button>` : '')
    + (c && c.magasinPeppol === false ? ' <button type="button" class="linklike" data-act="pinscrire">Inscrire le magasin sur Peppol</button>' : '');
  function refus(D, err, quoi) {
    const texte = err || (D && (D.texte || D.motif)) || ('TF Buddy ne donne pas ' + quoi + '.');
    return C.refus(texte, (D && D.refus) || err, `
      <p class="cai-aide">Les factures s’établissent, se paient et s’envoient avec le compte TF Buddy du magasin (téléphone, PIN, code SMS), comme la Caisse et Achats.</p>`);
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
  const langues = () => `<span class="fac-lang" role="group" aria-label="Langue du PDF">PDF en ${LANGUES.map(([k, l]) => `<button type="button" class="linklike${k === st.lang ? ' fac-on' : ''}" data-act="lang" data-v="${k}">${l}</button>`).join(' ')}</span>`;
  /* Le ZIP des factures cochées (lot 4) : la sélection vaut pour la liste où elle a été faite (une période, un client). */
  const zipCle = () => st.client ? 'c|' + st.client.id + '|' + st.cVue : 'p|' + periode();
  const zipIds = () => (st.zip.cle === zipCle() ? Object.keys(st.zip.ids).filter(k => st.zip.ids[k]).map(Number) : []);
  const zipCoche = id => st.zip.cle === zipCle() && !!st.zip.ids[id];
  function zipMettre(ids, oui) {
    if (st.zip.cle !== zipCle()) { st.zip = { cle: zipCle(), ids: {} }; }
    ids.forEach(id => { if (oui) { st.zip.ids[id] = true; } else { delete st.zip.ids[id]; } });
  }
  const zipBouton = () => { const n = zipIds().length; return n ? `<button type="button" class="btn btn--sm${st.zipBusy ? ' is-busy' : ''}" data-act="zip"${st.zipBusy ? ' disabled' : ''}>${st.zipBusy ? 'Préparation du ZIP…' : `Télécharger ${n > 1 ? 'les ' + n : 'la facture'} (ZIP)`}</button>` : ''; };
  /** La case « tout cocher » d'une liste : les factures montrées. */
  const zipTete = F => { const tous = F.length > 0 && F.every(f => zipCoche(f.id)); return `<th class="fac-c"><input type="checkbox" data-champ="ztous"${tous ? ' checked' : ''} aria-label="Cocher toutes les factures montrées"></th>`; };
  // Entièrement créditée (0 €) : ni à payer ni en retard (Confort 2 de l'audit du 04/12/2026).
  const etatPaiement = f => f.payee ? `<span class="cai-ok">payée${f.payeeLe ? ' le ' + fD(f.payeeLe) : ''}</span>` : f.credite ? `<span class="cai-faible">${f.avant > 0.004 ? 'créditée' : 'à 0 €'}</span>`
    : f.retard ? '<span class="cai-ko">en retard</span>' : '<span class="cai-att">à payer</span>';
  /** L'état Peppol d'un document : envoyée, en cours (pas de bouton), refusée (la raison en clair, la fiche à compléter), pas envoyée. */
  const etatPeppol = (p, err, fiche) => p === 'envoyee' ? '<span class="cai-ok">envoyée</span>' : p === 'encours' ? '<span class="cai-faible">en cours d’envoi</span>'
    : p === 'erreur' ? `<span class="cai-ko">refusée</span>${err ? `<span class="sub cai-ko">${esc(err)}${fiche && fiche.id ? ` <button type="button" class="linklike" data-act="fiche" data-id="${fiche.id}">compléter la fiche</button>` : ''}</span>` : ''}`
    : p === 'non' ? '<span class="cai-faible">pas envoyée</span>' : '<span class="cai-faible">—</span>';

  /* ── À facturer et Paiements différés ───────────────────────────────────────────────────────────────────────── */
  function pageAttente() {
    const type = typeDe(st.onglet), diff = type === 'differe', a = st.att[type];
    const [D, vide] = pret('att|' + type, diff ? 'les paiements différés' : 'les clients à facturer');
    if (!D) { return tete('') + vide; }
    const S = D.resume;
    if (!D.clients.length) {
      return tete('') + resume(diff ? 'Aucun paiement différé à facturer : les tickets non payés à la caisse par une entreprise apparaissent ici.' : 'Aucun ticket à facturer. Un ticket rattaché à un client avec « Facture requise » (Caisse › Tickets) apparaît ici.');
    }
    const lignes = D.clients.map(c => `<tr class="fac-cl${String(c.id) === String(a.client) ? ' cai-ouv' : ''}" data-act="client" data-id="${c.id}"><td>${esc(c.nom)}<span class="sub">${esc([c.tva, c.ville].filter(Boolean).join(' · ') || 'sans TVA')}</span></td>
      <td class="num">${c.tickets == null ? '—' : c.tickets}</td><td class="num">${fE(c.montant)}</td><td>${c.depuis ? fD(c.depuis) : '—'}</td></tr>`).join('');
    const gauche = carte(`<table><thead><tr><th>Client</th><th class="num">Tickets</th><th class="num">Montant</th><th>Depuis</th></tr></thead><tbody>${lignes}</tbody></table>`);
    // A4 (05/12/2026, audit complet, part 4) : la liste s'arrête à 60 clients, et le dit.
    const coupe = D.tronque ? `<p class="cai-aide cai-att">Les 60 premiers clients par ordre alphabétique seulement : les suivants n’apparaissent pas ici.</p>` : '';
    return tete('') + coupe + `<div class="fac-2"><div>${gauche}</div><div class="cai-col">${panneauClient(type)}</div></div>`;
  }
  function panneauClient(type) {
    const diff = type === 'differe', a = st.att[type];
    if (!a.client) { return `<div class="cai-vide card">Choisissez un client à gauche : ses tickets ${diff ? 'non payés' : 'à facturer'} s’affichent ici.</div>`; }
    const [D, vide] = pret('tk|' + type + '|' + a.client, 'les tickets du client');
    if (!D) { return vide; }
    if (!D.client) { return '<div class="cai-vide card">Ce client n’a plus de ticket à facturer.</div>'; }
    const T = D.tickets, c = D.client, coches = a.coches || {};
    const pris = T.filter(t => coches[t.id]);
    const poPris = diff ? (pris.find(t => t.po) || {}).po || null : null;
    const tous = T.filter(t => !t.webshop).length > 0 && T.filter(t => !t.webshop).every(t => coches[t.id]);
    const lignes = T.map(t => {
      const grise = (diff && pris.length && ((t.po || null) !== (poPris || null)) && !coches[t.id]) || (t.webshop && pris.length && !coches[t.id]) || (!t.webshop && pris.some(x => x.webshop) && !coches[t.id]);
      return `<tr class="${coches[t.id] ? '' : 'fac-non'}"><td class="fac-c"><input type="checkbox" data-champ="coche" data-id="${t.id}"${coches[t.id] ? ' checked' : ''}${grise ? ' disabled' : ''} aria-label="Ticket ${esc(t.cle)}"></td>
        <td>${fD(t.jour)} ${esc(t.h)}<span class="sub">${esc(t.cle)}</span></td><td class="num">${fE(t.total)}</td>
        ${diff ? `<td>${t.po ? esc(t.po) : '<span class="cai-faible">—</span>'}</td>` : ''}
        <td>${t.webshop ? '<span class="cai-att">demande du webshop : facturée seule</span>' : t.commande ? 'commande' : ''}${t.remarque ? `<span class="sub">${esc(t.remarque)}</span>` : ''}</td>
        <td class="cai-act">${diff ? `<button type="button" class="linklike" data-act="tkbon" data-id="${t.id}">bon</button>${(t.produits || []).length ? `<button type="button" class="linklike" data-act="tkremise" data-id="${t.id}">remises</button>` : ''}` : ''}<button type="button" class="linklike" data-act="tkrem" data-id="${t.id}">remarque</button></td></tr>`;
    }).join('');
    const total = pris.reduce((s, t) => s + t.total, 0);
    const date = a.date || AUJ();
    const hors = pris.filter(t => t.jour && t.jour.slice(0, 7) !== date.slice(0, 7));
    const tete2 = `<div class="cai-barre fac-tete"><span class="cai-titre2">${esc(c.nom)}</span><span class="cai-aide">${esc([c.tva, c.ville].filter(Boolean).join(' · '))}${diff ? ` · délai du client : ${c.delai ? c.delai + ' jours' : 'non fixé (14 jours)'}${c.remisePerso ? ' · remise personnelle ' + nf(c.remisePerso, 1) + ' %' : ''}` : ''}${c.peppol ? ' · reçoit par Peppol' : ''}</span></div>`;
    const table = carte(`<table><thead><tr><th class="fac-c"><input type="checkbox" data-champ="tous"${tous ? ' checked' : ''} aria-label="Tout cocher"></th><th>Ticket</th><th class="num">Montant</th>${diff ? '<th>Bon de commande</th>' : ''}<th></th><th></th></tr></thead><tbody>${lignes}</tbody></table>`);
    const conf = hors.length ? `<label class="cai-case cai-att fac-conf"><input type="checkbox" data-champ="conf"${a.conf ? ' checked' : ''}> ${hors.length} ${pl(hors.length, 'ticket n’est pas', 'tickets ne sont pas')} ${esc(deM(date.slice(0, 7)))} : je ${pl(hors.length, 'le', 'les')} mets dans cette facture</label>` : '';
    const pret2 = pris.length > 0 && (!hors.length || a.conf) && magasinConnecte();
    const form = `<section class="card cai-form fac-form">
      <div class="fac-champs"><label class="field cai-champ">Date de la facture <input type="date" class="cai-date" data-champ="date" value="${esc(date)}" max="${AUJ()}"></label>
      ${diff ? `<label class="field cai-champ">Délai de paiement <input type="number" class="cai-date fac-delai" data-champ="delai" min="1" max="${delaiMax(c)}" step="1" value="${esc(a.delai || c.delai || 14)}"> jours</label>
        ${c.remisePerso ? `<label class="cai-case"><input type="checkbox" data-champ="remise"${a.remise ? ' checked' : ''}> Remise personnelle de ${nf(c.remisePerso, 1)} %</label>` : ''}` : ''}</div>
      ${diff && poPris ? `<p class="cai-aide">Bon de commande ${esc(poPris)} : il figure sur la facture ; les tickets d’un autre bon se facturent à part.</p>` : ''}
      ${conf}
      <div class="cai-fin cai-sous"><span class="cai-aide"><b>${pris.length} ${pl(pris.length, 'ticket', 'tickets')}</b> · ${fE(total)}${diff && a.remise && c.remisePerso ? ' avant la remise personnelle' : ''}${diff ? ` · à payer le ${fDA(plusJours(date, +(a.delai || c.delai || 14)))}` : ''}</span>
      <button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="etablir"${pret2 && !st.busy ? '' : ' disabled'}>${diff ? 'Établir la facture différée' : 'Établir la facture'}</button></div>
      ${sansMagasin('établir une facture')}</section>`;
    return tete2 + table + form;
  }
  const plusJours = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() + (n || 0)); return ymd(d); };
  /** Le délai saisi : 120 jours au plus, ou le délai du client s'il est plus long (comme le serveur). */
  const delaiMax = c => Math.max(120, (c && +c.delai) || 0);

  /* ── Émises ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  const FILTRES = [['tous', 'Toutes'], ['apayer', 'À payer'], ['retard', 'En retard'], ['payees', 'Payées'], ['differees', 'Différées']];
  /** Émises : les factures des entreprises (la liste par date du panel), et une facture ouverte d'ailleurs ; un serveur
   *  d'avant (sans resumeEntreprises) : toutes (audit fonctionnel du 04/12/2026, part 2, D6). */
  const emisesMontrees = D => D.resumeEntreprises ? D.factures.filter(f => f.b2b || f.id === st.ouvert) : D.factures;
  const garde = (f, k) => k === 'apayer' ? !f.payee && !f.credite : k === 'retard' ? f.retard : k === 'payees' ? f.payee : k === 'differees' ? f.differee : true;
  // Une date (lot 4) : « 24/11 » ou « 24/11/2026 », la date de la facture ou son échéance.
  const jourDe = q => { const m = /^(\d{1,2})[/.-](\d{1,2})(?:[/.-](\d{2}|\d{4}))?$/.exec(q); return m ? [m[1].padStart(2, '0') + '/' + m[2].padStart(2, '0'), m[3] ? (m[3].length === 2 ? '20' + m[3] : m[3]) : null] : null; };
  const leJour = (d, j) => !!d && fD(d) === j[0] && (!j[1] || String(d).slice(0, 4) === j[1]);
  const trouve = f => { const q = norm(st.q); if (!q) { return true; } const tv = tvaForme(st.q); if (tv) { return tvaForme(f.client.tva) === tv; }
    const j = jourDe(q); if (j) { return leJour(f.date, j) || leJour(f.echeance, j); }
    return norm(f.numero).includes(q) || (f.corrections || []).some(c => norm(c.numero).includes(q)) || norm(f.client.nom).includes(q) || (/^\d+([.,]\d+)?$/.test(q) && Math.abs(f.montant - +q.replace(',', '.')) < 0.005); };
  const annees = () => { const a = +AUJ().slice(0, 4), L = []; for (let y = a; y >= 2024; y--) { L.push(String(y)); } return L; };
  function choixPeriode() {
    return seg('ptype', [['mois', 'Mois'], ['annee', 'Année']], st.pType) + (st.pType === 'annee'
      ? `<select class="input cai-sel" data-champ="annee" aria-label="Année">${annees().map(y => `<option${y === st.annee ? ' selected' : ''}>${y}</option>`).join('')}</select>`
      : `<input type="month" class="cai-date" data-champ="mois" value="${esc(st.mois)}" max="${AUJ().slice(0, 7)}" aria-label="Mois">`);
  }
  /** Les factures d'un client (depuis sa fiche ou les impayés des entreprises) : à payer (la lecture de la relance), ou toutes. */
  function pageClient() {
    const c = st.client, toutes = st.cVue === 'toutes';
    const barre = `<div class="cai-barre"><button type="button" class="linklike cai-retour" data-act="client-retour">‹ Toutes les factures</button><span class="cai-titre2">${esc(c.nom)}</span>${seg('cvue', [['apayer', 'À payer'], ['toutes', 'Toutes ses factures']], st.cVue)}</div>`;
    const tableau = F => carte(`<table><thead><tr>${zipTete(F)}<th>N°</th><th>Client</th><th>Date</th><th>Échéance</th><th class="num">Montant TTC</th><th>Paiement</th><th>Peppol</th><th></th></tr></thead><tbody>${F.map(f => ligneFacture(f)).join('')}</tbody></table>`);
    if (toutes) {
      const [D, vide] = pret('cf|' + c.id, 'les factures de ce client');
      if (!D) { return tete('') + barre + vide; }
      const S = D.resume;
      if (!S.n) { return tete('') + `<div class="fac-client">${barre}${resume('Aucune facture pour ce client.')}</div>`; }
      return tete('') + `<div class="fac-client">${barre}<div class="fac-filtres"><span class="cai-sp"></span>${zipBouton()}${langues()}</div>${tableau(D.factures)}</div>`;
    }
    const [D, vide] = pret('imp|' + c.id, 'les factures non payées de ce client');
    if (!D) { return tete('') + barre + vide; }
    const S = D.resume;
    if (!S.n) { return tete('') + `<div class="fac-client">${barre}${resume('Aucune facture à payer pour ce client.')}</div>`; }
    const outils = `<div class="fac-filtres"><button type="button" class="btn btn--sm" data-act="relancer-client"${st.busy ? ' disabled' : ''}>Relancer le client…</button><span class="cai-sp"></span>${zipBouton()}${langues()}</div>`;
    return tete('') + `<div class="fac-client">${barre}${outils}${rpDetail(c)}${tableau(D.factures)}</div>`;
  }
  /** Les entreprises qui ont des factures à payer (comme « Relances » du panel), l'échu d'abord. */
  function pageImpayes() {
    const barre = `<div class="cai-barre"><button type="button" class="linklike cai-retour" data-act="impayes-retour">‹ Toutes les factures</button><span class="cai-titre2">Impayés des entreprises</span><span class="cai-aide">toutes les factures à payer, l’échu d’abord</span></div>`;
    const [D, vide] = pret('ic', 'les entreprises aux factures impayées');
    if (!D) { return tete('') + barre + vide; }
    if (!D.clients.length) { return tete('') + barre + resume('Aucune entreprise n’a de facture à payer.') + rpBande(); }
    const sv = rpVoitSuivi();
    const T = D.total;
    const lignes = D.clients.map(c => {
      const S = c.resume;
      return `<tr><td>${esc(c.nom)}${c.tva ? `<span class="sub">${esc(c.tva)}</span>` : ''}</td>
        ${S ? `<td class="num">${S.n}</td><td class="num">${fE(S.montant)}</td><td class="num${S.echu.n ? ' cai-ko' : ''}">${S.echu.n ? fE(S.echu.montant) : '—'}</td><td class="num">${S.aEchoir.n ? fE(S.aEchoir.montant) : '—'}</td>`
          : '<td colspan="4" class="cai-faible">TF Buddy ne rend pas ses factures</td>'}${sv ? rpSuiviCase(c.id) : ''}
        <td class="cai-act"><button type="button" class="linklike" data-act="ic-voir" data-id="${c.id}" data-nom="${esc(c.nom)}">voir</button>${S ? `<button type="button" class="linklike" data-act="ic-relancer" data-id="${c.id}" data-nom="${esc(c.nom)}"${st.busy ? ' disabled' : ''}>relancer…</button>` : ''}</td></tr>`;
    }).join('');
    return tete('') + barre + rpBande() + carte(`<table><thead><tr><th>Entreprise</th><th class="num">Factures</th><th class="num">À payer</th><th class="num">Échu</th><th class="num">À échoir</th>${sv ? '<th>Suivi</th>' : ''}<th></th></tr></thead><tbody>${lignes}</tbody></table>`);
  }
  /** Sous les outils d'Émises, quand la recherche est un numéro de TVA (18/12/2026, maquette `docs/maquettes/factures-par-tva`) :
   *  l'entreprise du magasin qui le porte (nom, TVA, ville) et « Toutes ses factures › », qui ouvre la vue client, toutes
   *  années ; aucune : une ligne le dit. Pas de badge, pas de phrase de résumé. */
  function ligneTva() {
    const tv = tvaForme(st.q);
    if (!tv) { return ''; }
    const cle = 'tva|' + tv, D = st.D[cle], b = h => `<div class="cai-barre fac-partva">${h}</div>`;
    if (!D && !st.err[cle]) { return b(`<span class="cai-aide">${esc(tv)} : lecture des entreprises du magasin dans TF Buddy…</span>`); }
    if (!D || !D.ok) { return b(`<span class="cai-aide cai-ko">${esc(tv)} : ${esc((D && (D.motif || D.error)) || st.err[cle] || 'TF Buddy ne répond pas.')}</span>`); }
    if (!D.entreprises.length) { return b(`<span class="cai-aide">${esc(tv)} : aucune entreprise du magasin n’a ce numéro de TVA.</span>`); }
    return D.entreprises.map(c => b(`<span class="cai-titre2">${esc(c.nom)}</span><span class="cai-aide">${esc([c.tva, c.ville].filter(Boolean).join(' · '))}</span><span class="cai-sp"></span><button type="button" class="btn btn--sm btn--ghost" data-act="tva-voir" data-id="${c.id}" data-nom="${esc(c.nom)}">Toutes ses factures ›</button>`)).join('');
  }
  function pageEmises() {
    if (st.avoir) { return pageAvoir(); }
    if (st.client) { return pageClient(); }
    if (st.emVue === 'impayes') { return pageImpayes(); }
    const outils = choixPeriode() + `<input class="input cai-q" type="search" id="fac-q" placeholder="N°, client, montant ou date" value="${esc(st.q)}" aria-label="Rechercher une facture"><button type="button" class="btn btn--sm btn--ghost" data-act="impayes">Impayés des entreprises</button>`;
    const [D, vide] = pret('em|' + periode(), 'les factures');
    if (!D) { return tete(outils) + ligneTva() + vide; }
    // Les factures des entreprises (emisesMontrees) ; celles des particuliers restent dans Documents et le récapitulatif du
    // mois, dites d'une ligne sous la liste.
    const S = D.resumeEntreprises || D.resume, P = D.resumeEntreprises ? D.particuliers : null, F = emisesMontrees(D);
    const cpt = { tous: S.n, apayer: S.aPayer, retard: S.enRetard, payees: S.payees, differees: S.differees };
    const V = F.filter(f => garde(f, st.filtre) && trouve(f));
    const res = S.n ? ''
      : resume(`Aucune facture${P && P.n ? ' d’entreprise' : ''} en ${esc(fM(D.periode))}.`);
    const pied = P && P.n ? `<p class="cai-pied">+ ${P.n} ${pl(P.n, 'facture', 'factures')} à des particuliers (${fE(P.total)}${P.aPayer ? `, dont <span class="cai-att">${P.aPayer} à payer</span>` : ''}) : dans Documents et le récapitulatif du mois.</p>` : '';
    const filtres = S.n ? `<div class="fac-filtres">${seg('filtre', FILTRES.filter(([k]) => k === 'tous' || k === st.filtre || cpt[k] > 0).map(([k, l]) => [k, l + ' ' + cpt[k]]), st.filtre)}<span class="cai-sp"></span>${zipBouton()}${langues()}</div>` : '';
    if (!S.n && !V.length) { return tete(outils) + ligneTva() + res + pied; }
    const lignes = V.map(f => ligneFacture(f)).join('') || `<tr><td colspan="9" class="cai-plus">Aucune facture ne correspond.</td></tr>`;
    return tete(outils) + ligneTva() + res + filtres + carte(`<table><thead><tr>${zipTete(V)}<th>N°</th><th>Client</th><th>Date</th><th>Échéance</th><th class="num">Montant TTC</th><th>Paiement</th><th>Peppol</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`) + pied;
  }
  /** Une facture de la liste ; ses notes de crédit et son solde dessous, reliés par un liseré vertical (07/12/2026, Sam :
   *  « un liseré vertical de quelle facture est liée à quelle note de crédit et ce que ça donne » ; maquette
   *  `docs/maquettes/factures-notes-liees`, A validée) : la facture garde son montant d'origine, chaque note dit ce
   *  qu'elle retire (son PDF, son Peppol), le solde porte le montant dû et l'état du paiement. */
  function ligneFacture(f) {
    const o = st.ouvert === f.id, N = f.corrections || [], lie = N.length > 0, ouv = o ? ' cai-ouv' : '';
    const l = `<tr class="${o ? 'cai-ouv' : ''}"><td class="fac-c"><input type="checkbox" data-champ="zcoche" data-id="${f.id}"${zipCoche(f.id) ? ' checked' : ''} aria-label="Facture ${esc(f.numero)}"></td><td>${esc(f.numero)}${f.differee ? '<span class="sub">paiement différé</span>' : ''}</td><td>${esc(f.client.nom)}${f.client.tva ? `<span class="sub">${esc(f.client.tva)}</span>` : ''}</td>
      <td>${fD(f.date)}</td><td class="${f.retard ? 'cai-ko' : ''}">${fD(f.echeance)}</td><td class="num">${lie ? fE(f.avant) : fE(f.montant) + (Math.abs(f.montant - f.avant) > 0.004 ? `<span class="sub cai-bleu">avant note : ${fE(f.avant)}</span>` : '')}</td>
      <td>${lie ? '' : etatPaiement(f)}</td><td>${f.b2b ? etatPeppol(f.peppol, null) : '<span class="cai-faible">—</span>'}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="fdet" data-id="${f.id}">${o ? 'fermer' : 'détail'}</button><button type="button" class="linklike" data-act="fpdf" data-id="${f.id}">PDF</button></td></tr>`;
    const notes = N.map(c => `<tr class="fac-lie${ouv}"><td class="fac-c"></td><td>${esc(c.numero)}<span class="sub">note de crédit</span></td><td></td><td>${fD(c.date)}</td><td></td>
      <td class="num">− ${fE(Math.abs(c.montant))}</td><td></td><td>${f.b2b ? etatPeppol(c.peppol, null) : '<span class="cai-faible">—</span>'}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="npdf" data-id="${c.id}" data-f="${f.id}">PDF</button></td></tr>`).join('');
    const solde = lie ? `<tr class="fac-lie fac-lie-fin${ouv}"><td class="fac-c"></td><td class="fac-solde">Solde</td><td></td><td></td><td></td><td class="num fac-solde">${fE(f.montant)}</td><td>${etatPaiement(f)}</td><td></td><td></td></tr>` : '';
    return l + notes + solde + (o ? `<tr class="cai-det"><td colspan="9">${detailFacture(f)}</td></tr>` : '');
  }
  /** (05/12/2026, audit complet, part 4, A5) L'inscription Peppol du magasin, si elle est lue (onglet Peppol, ou le détail d'une facture) ; null sinon. */
  const magasinPeppol = () => { const k = Object.keys(st.D).find(x => /^pp\|/.test(x) && st.D[x] && st.D[x].ok && st.D[x].magasinPeppol && st.D[x].magasinPeppol.lu); return k ? st.D[k].magasinPeppol : null; };
  function detailFacture(f) {
    const [D, vide] = pret('fa|' + f.id, 'le détail de la facture');
    if (!D) { return vide; }
    const g = D.facture, E = D.entreprise, fiche = { id: g.client.id, nom: g.client.nom };
    const MP = g.b2b ? magasinPeppol() : null, pasInscrit = !!(MP && !MP.actif);   // A5
    // Remise ou en cours d'envoi par Peppol : le destinataire et la référence ne changent plus.
    const fige = g.peppol === 'envoyee' || g.peppol === 'encours';
    // (05/12/2026, audit complet, part 4, B4) La remise de chaque ligne (prix × quantité − total) : la ligne retombe à l'œil.
    const remise = l => Math.round((l.pu * l.q - l.total) * 100) / 100;
    const lignes = D.lignes.map(l => `<tr><td>${esc(l.nom)}</td><td class="num">${fE(l.pu)}</td><td class="num">${l.avant != null && Math.abs(l.avant - l.q) > 1e-9 ? `<span class="cai-faible">${fQ(l.avant)} →</span> ` : ''}${fQ(l.q)}</td><td class="num">${remise(l) > 0.004 ? '− ' + fE(remise(l)) : '<span class="cai-faible">—</span>'}</td><td class="num">${l.tva} %</td><td class="num">${fE(l.total)}</td></tr>`).join('');
    const tk = D.tickets.length ? `<p class="cai-aide">${D.tickets.length} ${pl(D.tickets.length, 'ticket', 'tickets')} : ${D.tickets.map(t => `${fD(t.jour)} ${esc(t.h)} (${fE(t.total)})${t.remarque ? ` « ${esc(t.remarque)} »` : ''} <button type="button" class="linklike" data-act="tkrem" data-id="${t.id}" data-f="${g.id}">remarque</button>`).join(', ')}.</p>` : '';
    const peppolNote = c => g.b2b && !pasInscrit && (c.peppol === 'non' || c.peppol === 'erreur') ? ` <button type="button" class="linklike" data-act="npeppol" data-id="${c.id}" data-f="${g.id}"${st.busy ? ' disabled' : ''}>${c.peppol === 'erreur' ? 'renvoyer' : 'envoyer'} par Peppol</button>`
      : g.b2b && c.peppol === 'envoyee' ? ` <button type="button" class="linklike cai-faible" data-act="prenvoi" data-id="${g.id}" data-c="${c.id}" data-n="${esc(c.numero)}"${st.busy ? ' disabled' : ''}>renvoyer par Peppol…</button>` : '';
    const notes = g.corrections.length ? `<table class="cai-mini fac-notes"><thead><tr><th>Note de crédit</th><th>Date</th><th class="num">Montant</th><th>Peppol</th><th></th></tr></thead><tbody>${g.corrections.map(c => `<tr><td>${esc(c.numero)}</td><td>${fD(c.date)}</td><td class="num cai-bleu">${fE(c.montant)}</td><td>${g.b2b ? etatPeppol(c.peppol, c.peppolErreur, c.peppolFiche ? fiche : null) : '—'}</td>
      <td class="num"><button type="button" class="linklike" data-act="npdf" data-id="${c.id}" data-f="${g.id}">PDF</button>${peppolNote(c)}</td></tr>`).join('')}</tbody></table>` : '';
    const d = g.destinataire || {};
    const dest = [d.nom, d.adresse1, d.adresse2, d.tva].filter(Boolean).map(esc).join(' · ');
    const lien = (act, lib) => fige ? '' : ` <button type="button" class="linklike" data-act="${act}" data-id="${g.id}">${lib}</button>`;
    const lienFiche = ` <button type="button" class="linklike" data-act="fiche" data-id="${fiche.id}">compléter la fiche</button>`;
    // Peppol : ce qui bloque l'envoi (la fiche de l'entreprise), le refus en clair, l'envoi en cours ; sans identifiant Peppol,
    // un avertissement discret seulement (04/12/2026 : TF Buddy envoie quand même, il cherche l'entreprise par sa TVA).
    const pep = !g.b2b ? '' : g.peppol === 'encours' ? '<span class="cai-faible">Peppol : en cours d’envoi, l’état se relit dans un instant.</span>'
      : g.peppol !== 'envoyee' && E && E.manques && E.manques.length ? `<span class="cai-ko">Peppol : ${esc(E.texte)}.</span>${lienFiche}`
      : pasInscrit && g.peppol !== 'envoyee' ? '<span class="cai-att">Peppol : le magasin n’est pas inscrit, rien ne peut partir avant son inscription.</span>'
      : g.peppolErreur ? `<span class="cai-ko">Peppol : ${esc(g.peppolErreur)}</span>${g.peppolFiche ? lienFiche : ''}`
      : g.peppol !== 'envoyee' && E && E.avertissement ? `<span class="cai-faible">${esc(E.avertissement)}.</span>` : '';
    const blocs = [`Destinataire : ${dest || '<span class="cai-ko">vide</span>'}${lien('dest', 'corriger')}`,
      `Référence : ${g.reference ? esc(g.reference) : '<span class="cai-faible">aucune</span>'}${lien('ref', g.reference ? 'changer' : 'ajouter')}`, pep].filter(Boolean).map(x => `<span class="cai-aide">${x}</span>`).join('');
    const infos = [g.ht != null ? 'HT ' + fE(g.ht) + ' · TVA ' + fE(g.tva) : '', g.emailLe ? 'envoyée par e-mail le ' + fD(g.emailLe) : ''].filter(Boolean).join(' · ');
    const btn = (act, lib, cls) => `<button type="button" class="btn btn--sm ${cls || ''}" data-act="${act}" data-id="${g.id}"${st.busy ? ' disabled' : ''}>${lib}</button>`;
    return `<table class="cai-mini"><thead><tr><th>Produit</th><th class="num">Prix TTC</th><th class="num">Qté</th><th class="num">Remise</th><th class="num">TVA</th><th class="num">Total</th></tr></thead><tbody>${lignes}</tbody></table>${notes}
      <div class="fac-dest">${blocs}</div>
      <div class="cai-fin cai-sous"><span class="cai-aide">${infos}</span>${tk}</div>
      <div class="cai-fin cai-sous"><span class="cai-btns">${!g.payee && !g.credite ? btn('relancer', 'Relancer le client', 'btn--ghost') : ''}${btn('femail', g.emailLe ? 'Renvoyer par e-mail' : 'Envoyer par e-mail', 'btn--ghost')}${g.b2b && (g.peppol === 'non' || g.peppol === 'erreur') && !(E && E.manques && E.manques.length) ? (pasInscrit ? btn('pinscrire', 'Inscrire le magasin', 'btn--ghost') : btn('fpeppol', g.peppol === 'erreur' ? 'Renvoyer par Peppol' : 'Envoyer par Peppol', 'btn--ghost')) : ''}${g.b2b && g.peppol === 'envoyee' ? `<button type="button" class="btn btn--sm btn--ghost" data-act="prenvoi" data-id="${g.id}" data-n="${esc(g.numero)}"${st.busy ? ' disabled' : ''}>Renvoyer par Peppol…</button>` : ''}
      ${btn('favoir', 'Note de crédit', 'btn--ghost')}${!g.payee ? btn('fpayer', 'Marquer payée', 'btn--primary') : ''}</span></div>${sansMagasin('payer, envoyer ou corriger une facture')}`;
  }

  /* ── La note de crédit ──────────────────────────────────────────────────────────────────────────────────────── */
  /** Une ligne de la note de crédit : quantité, prix, remise (sans remise saisie, elle suit la quantité), total après. */
  function avLigne(l) {
    const c = st.avoir.lignes[l.cle] || {};
    const q = c.q != null ? c.q : l.q, pu = c.pu != null ? c.pu : l.pu;
    const rem = c.remise != null ? c.remise : (l.q > 0 ? Math.round(l.remise * q / l.q * 100) / 100 : 0);
    return { q, pu, rem, tot: Math.round((pu * q - rem) * 100) / 100 };
  }
  const avAjout = x => Math.round(((+x.pu || 0) * (+x.q || 0)) * 100) / 100;
  const nb = v => { const n = parseFloat(String(v).replace(',', '.')); return isFinite(n) && n >= 0 ? n : null; };
  function pageAvoir() {
    const a = st.avoir;
    const retour = `<button type="button" class="linklike cai-retour" data-act="avoir-retour">‹ Factures</button>`;
    const [D, vide] = pret('av|' + a.id, 'les lignes de la facture');
    if (!D) { return tete('') + vide; }
    const f = D.facture;
    let avant = 0, apres = 0;
    const num = (champ, k, v, w) => `<input type="text" inputmode="decimal" class="input fac-nb${w ? ' ' + w : ''}" data-champ="${champ}" data-k="${esc(k)}" value="${esc(String(v).replace('.', ','))}">`;
    const lignes = D.lignes.map(l => {
      const x = avLigne(l);
      avant += l.total; apres += x.tot;
      const moins = Math.round((l.total - x.tot) * 100) / 100;
      return `<tr class="${x.q <= 0 ? 'fac-non' : ''}"><td>${esc(l.nom)}<span class="sub">facturé : ${fQ(l.q)} × ${fE(l.pu)}${l.remise ? ' − ' + fE(l.remise) : ''}</span></td>
        <td class="num">${num('apu', l.cle, x.pu)}</td>
        <td class="num"><span class="cai-qte"><button type="button" data-act="aq" data-k="${esc(l.cle)}" data-v="-1" aria-label="Un de moins"${x.q <= 0 ? ' disabled' : ''}>−</button><input type="number" min="0" max="${l.q}" step="1" value="${fQ(x.q).replace(',', '.')}" data-champ="aq" data-k="${esc(l.cle)}" aria-label="Quantité gardée"><button type="button" data-act="aq" data-k="${esc(l.cle)}" data-v="1" aria-label="Un de plus"${x.q >= l.q ? ' disabled' : ''}>+</button></span></td>
        <td class="num">${num('arem', l.cle, x.rem)}</td><td class="num">${fE(x.tot)}</td>
        <td class="num ${moins > 0 ? 'cai-bleu' : moins < 0 ? 'cai-ko' : ''}">${moins > 0 ? '− ' + fE(moins) : moins < 0 ? '+ ' + fE(-moins) : '—'}</td>
        <td class="cai-act">${x.q > 0 ? `<button type="button" class="linklike" data-act="asup" data-k="${esc(l.cle)}">retirer</button>` : `<button type="button" class="linklike" data-act="arem-ligne" data-k="${esc(l.cle)}">remettre</button>`}</td></tr>`;
    }).join('');
    const ajouts = a.ajouts.map((x, i) => {
      apres += avAjout(x);
      return `<tr><td>${esc(x.nom)}<span class="sub">ajouté</span></td><td class="num">${num('xpu', i, x.pu)}</td><td class="num">${num('xq', i, x.q, 'fac-q')}</td><td class="num">—</td><td class="num">${fE(avAjout(x))}</td>
        <td class="num cai-ko">+ ${fE(avAjout(x))}</td><td class="cai-act"><button type="button" class="linklike" data-act="xsup" data-k="${i}">retirer</button></td></tr>`;
    }).join('');
    const P = st.D.produits;
    const choix = !P ? (st.err.produits ? `<span class="cai-faible">Les produits en vente ne se lisent pas.</span>` : '<span class="cai-faible">Lecture des produits en vente…</span>')
      : `<select class="input cai-sel fac-prod" data-champ="xprod" aria-label="Produit à ajouter"><option value="">Ajouter un produit…</option>${(P.produits || []).map(p => `<option value="${p.id}"${String(p.id) === String(a.ajout.produit) ? ' selected' : ''}>${esc(p.nom)} · ${fE(p.pu)}</option>`).join('')}</select>
        <button type="button" class="btn btn--sm btn--ghost" data-act="xajout"${a.ajout.produit ? '' : ' disabled'}>Ajouter</button>`;
    const retire = Math.round((avant - apres) * 100) / 100;
    const change = Object.keys(a.lignes).length > 0 || a.ajouts.length > 0;
    const hausse = change && retire <= 0;
    const pret2 = retire > 0 && a.motif.trim().length >= 3 && magasinConnecte();
    return tete('') + `<div class="cai-barre">${retour}<span class="cai-titre2">Note de crédit sur la facture ${esc(f.numero)}</span><span class="cai-aide">${esc(f.client.nom)} · ${fDA(f.date)} · ${fE(f.montant)}</span></div>`
      + carte(`<table class="fac-avoir"><thead><tr><th>Produit</th><th class="num">Prix TTC</th><th class="num">Quantité</th><th class="num">Remise €</th><th class="num">Après</th><th class="num">Note de crédit</th><th></th></tr></thead><tbody>${lignes}${ajouts}
        <tr><td colspan="7" class="fac-ajout">${choix}</td></tr>
        <tr class="cai-tot"><td colspan="5">À créditer</td><td class="num${hausse ? ' cai-ko' : ''}">${retire > 0 ? '− ' + fE(retire) : '—'}</td><td></td></tr></tbody></table>`)
      + (hausse ? '<p class="cai-aide cai-ko">Une note de crédit réduit la facture : pour facturer plus, établissez une nouvelle facture.</p>' : '')
      + `<div class="cai-2"><section class="card cai-form"><div class="cai-f"><label class="cai-lab" for="fac-motif">Motif <em>obligatoire</em></label><textarea id="fac-motif" class="input cai-txt" data-champ="motif" placeholder="Ce qui est retiré de la facture, et pourquoi">${esc(a.motif)}</textarea></div></section>
        <div class="cai-col"><p class="cai-aide">La note de crédit donne l’état final de la facture : baissez une quantité, un prix ou ajoutez une remise, retirez une ligne, ajoutez un produit. Elle a son numéro et son PDF${f.b2b ? ' et s’envoie par Peppol comme la facture' : ''}.</p>${sansMagasin('établir une note de crédit')}</div></div>`
      + `<div class="cai-fin"><span class="cai-sp"></span><button type="button" class="btn btn--ghost" data-act="avoir-retour">Annuler</button><button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="avoir-ok"${pret2 && !st.busy ? '' : ' disabled'}>Établir la note de crédit${retire > 0 ? ' · − ' + fE(retire) : ''}</button></div>`;
  }

  /* ── Documents ──────────────────────────────────────────────────────────────────────────────────────────────── */
  function pageDocuments() {
    const outils = `<label class="field cai-champ">Mois <input type="month" class="cai-date" data-champ="dmois" value="${esc(st.dMois)}" max="${AUJ().slice(0, 7)}"></label>`;
    const [D, vide] = pret('em|' + st.dMois, 'les factures du mois');
    if (!D) { return tete(outils) + vide; }
    const docs = [];
    D.factures.forEach(f => {
      docs.push({ t: 'Facture', id: f.id, f: f.id, numero: f.numero, client: f.client.nom, date: f.date, montant: f.avant, peppol: f.b2b ? f.peppol : null, type: 'facture' });
      f.corrections.forEach(c => docs.push({ t: 'Note de crédit', id: c.id, f: f.id, numero: c.numero, client: f.client.nom, date: c.date, montant: c.montant, peppol: f.b2b ? c.peppol : null, type: 'correction' }));
    });
    docs.sort((a, b) => (b.date || '').localeCompare(a.date || '') || b.id - a.id);
    const tot = D.resume;
    // Le récapitulatif n'a qu'une langue (le français, comme l'original) : le choix de la langue va aux documents dessous.
    const barre = `<div class="cai-barre"><span class="cai-titre2">Récapitulatif ${esc(deM(st.dMois))}</span><span class="cai-aide">${tot.n} ${pl(tot.n, 'facture', 'factures')} · ${fE(tot.total)} : le relevé que TF Buddy prépare pour le comptable.</span><span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="recap"${tot.n ? '' : ' disabled'}>Récapitulatif PDF</button></div>`;
    if (!docs.length) { return tete(outils) + barre + resume(`Aucun document en ${esc(fM(st.dMois))}.`); }
    const lignes = docs.map(d => `<tr><td>${d.t}</td><td>${esc(d.numero)}</td><td>${esc(d.client)}</td><td>${fD(d.date)}</td><td class="num${d.montant < 0 ? ' cai-bleu' : ''}">${fE(d.montant)}</td><td>${d.peppol ? etatPeppol(d.peppol) : '<span class="cai-faible">—</span>'}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="${d.type === 'facture' ? 'fpdf' : 'npdf'}" data-id="${d.id}" data-f="${d.f}">PDF</button></td></tr>`).join('');
    return tete(outils) + barre + `<div class="fac-filtres">${notesNonLues(D)}<span class="cai-sp"></span>${langues()}</div>`
      + carte(`<table><thead><tr><th>Document</th><th>N°</th><th>Client</th><th>Date</th><th class="num">Montant TTC</th><th>Peppol</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`);
  }

  /** Les notes de crédit se lisent facture par facture (la liste de TF Buddy ne les porte pas) : celles qui manquent se disent. */
  const notesNonLues = D => D.notesNonLues > 0 ? `<span class="cai-aide cai-att">Les notes de crédit de ${D.notesNonLues} ${pl(D.notesNonLues, 'facture ne se lisent', 'factures ne se lisent')} pas : relisez.</span>` : '';

  /* ── Peppol ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  function docsPeppol(D) {
    const L = [];
    D.factures.filter(f => f.b2b).forEach(f => {
      L.push({ id: f.id, f: f.id, cor: 0, t: 'facture', numero: f.numero, cl: f.client.id, client: f.client.nom, tva: f.client.tva, date: f.date, montant: f.avant, etat: f.peppol, err: f.peppolErreur, fiche: f.peppolFiche });   // B11 (05/12/2026, audit complet, part 4) : le montant de la pièce qui part
      f.corrections.forEach(c => L.push({ id: c.id, f: f.id, cor: c.id, t: 'note de crédit', numero: c.numero, cl: f.client.id, client: f.client.nom, tva: f.client.tva, date: c.date, montant: c.montant, etat: c.peppol, err: c.peppolErreur || null, fiche: c.peppolFiche }));
    });
    return L.sort((a, b) => (b.date || '').localeCompare(a.date || '') || b.id - a.id);
  }
  /** L'état Peppol lu pour l'onglet : l'inscription du magasin, ce qui manque à chaque entreprise ; les documents envoyables. */
  function peppolLu(D) {
    const L = docsPeppol(D), cle = 'pp|' + idsPeppol(D), P = st.D[cle] && st.D[cle].ok ? st.D[cle] : null;
    const M = P ? P.magasinPeppol : null, bloque = !!(M && M.lu && !M.actif);
    const manque = x => (x.etat === 'non' || x.etat === 'erreur') && P && P.entreprises && P.entreprises[x.cl] && P.entreprises[x.cl].manques.length ? P.entreprises[x.cl] : null;
    // Sans identifiant Peppol, rien ne bloque : TF Buddy cherche l'entreprise par son numéro de TVA (04/12/2026).
    const sansId = x => !manque(x) && (x.etat === 'non' || x.etat === 'erreur') && P && P.entreprises && P.entreprises[x.cl] && P.entreprises[x.cl].avertissement ? P.entreprises[x.cl] : null;
    return { L, cle, P, M, bloque, manque, sansId, envoyables: bloque ? [] : L.filter(x => x.etat === 'non' && !manque(x)) };
  }
  function pagePeppol() {
    const outils = `<select class="input cai-sel" data-champ="pannee" aria-label="Année">${annees().map(y => `<option${y === st.pAnnee ? ' selected' : ''}>${y}</option>`).join('')}</select>`;
    const [D, vide] = pret('em|' + st.pAnnee, 'les factures de l’année');
    if (!D) { return tete(outils) + vide; }
    const { L, cle, P, M, bloque, manque, sansId, envoyables } = peppolLu(D);
    const magasin = !P ? `<p class="cai-aide cai-faible">${st.err[cle] ? 'L’inscription Peppol du magasin ne se lit pas : ' + esc(st.err[cle]) : 'Lecture de l’inscription Peppol du magasin…'}</p>`
      : !M.lu ? '<p class="cai-aide cai-faible">TF Buddy ne rend pas l’inscription Peppol du magasin.</p>'
      : M.actif ? `<p class="cai-aide">Le magasin est inscrit sur Peppol <span class="cai-faible">· ${M.participants.filter(p => p.actif).map(p => esc(p.identifiant)).join(', ')}</span></p>`
      : `<p class="cai-aide fac-insc"><span class="cai-ko">Le magasin n’est pas inscrit sur Peppol : aucune facture ne peut partir.</span> <button type="button" class="btn btn--sm btn--primary" data-act="pinscrire"${st.busy || !magasinConnecte() ? ' disabled' : ''}>Inscrire le magasin</button></p>`;
    const c = { non: 0, encours: 0, erreur: 0, envoyee: 0 };
    L.forEach(x => { if (c[x.etat] != null) { c[x.etat]++; } });
    const V = L.filter(x => st.pFiltre === 'tout' || x.etat === st.pFiltre);
    const res = L.length ? ''
      : resume(`Aucune facture à une entreprise en ${st.pAnnee}.`);
    if (!L.length) { return tete(outils) + magasin + res; }
    // Les entreprises à envoyer sans identifiant Peppol : une ligne discrète, le détail au survol de chaque ligne.
    const nSans = new Set(L.filter(x => sansId(x)).map(x => x.cl)).size;
    const avert = nSans ? `<p class="cai-aide cai-faible">${nSans} ${pl(nSans, 'entreprise n’a', 'entreprises n’ont')} pas d’identifiant Peppol dans ${pl(nSans, 'sa', 'leur')} fiche : TF Buddy ${pl(nSans, 'la', 'les')} cherchera par ${pl(nSans, 'son', 'leur')} numéro de TVA.</p>` : '';
    const segs = [['non', 'À envoyer ' + c.non], ['encours', 'En cours ' + c.encours], ['erreur', 'Refusés ' + c.erreur], ['envoyee', 'Envoyés ' + c.envoyee], ['tout', 'Tous ' + L.length]].filter(([k]) => k !== 'encours' || c.encours || st.pFiltre === 'encours');
    const filtres = `<div class="fac-filtres">${seg('pfiltre', segs, st.pFiltre)}<span class="cai-sp"></span>${envoyables.length && st.pFiltre === 'non' ? `<button type="button" class="btn btn--sm btn--primary" data-act="ptout"${st.busy || !magasinConnecte() ? ' disabled' : ''}>Envoyer les ${envoyables.length}</button>` : ''}</div>`;
    const lignes = V.map(x => {
      const m = manque(x), ok = (x.etat === 'non' || x.etat === 'erreur') && !m && !bloque;
      const s = sansId(x);
      return `<tr><td>${esc(x.numero)}<span class="sub">${x.t}</span></td><td>${esc(x.client)}${x.tva ? `<span class="sub">${esc(x.tva)}</span>` : ''}</td><td>${fD(x.date)}</td><td class="num${x.montant < 0 ? ' cai-bleu' : ''}">${fE(x.montant)}</td>
        <td${s ? ` title="${esc(s.avertissement)}"` : ''}>${etatPeppol(x.etat, x.err, x.fiche && !m ? { id: x.cl, nom: x.client } : null)}${m ? `<span class="sub cai-ko">${esc(m.texte)} <button type="button" class="linklike" data-act="fiche" data-id="${x.cl}">compléter la fiche</button></span>` : ''}</td>
        <td class="cai-act">${ok ? `<button type="button" class="linklike" data-act="${x.cor ? 'npeppol' : 'fpeppol'}" data-id="${x.cor || x.f}" data-f="${x.f}"${st.busy ? ' disabled' : ''}>${x.etat === 'erreur' ? 'renvoyer' : 'envoyer'}</button>`
          : x.etat === 'envoyee' && !bloque ? `<button type="button" class="linklike cai-faible" data-act="prenvoi" data-id="${x.f}"${x.cor ? ` data-c="${x.cor}"` : ''} data-n="${esc(x.numero)}"${st.busy ? ' disabled' : ''}>renvoyer…</button>` : ''}</td></tr>`;
    }).join('') || `<tr><td colspan="6" class="cai-plus">Rien ici.</td></tr>`;
    const nl = notesNonLues(D);
    return tete(outils) + magasin + res + avert + (nl ? `<p class="cai-aide">${nl}</p>` : '') + filtres + carte(`<table><thead><tr><th>Document</th><th>Entreprise</th><th>Date</th><th class="num">Montant TTC</th><th>Peppol</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`) + sansMagasin('envoyer par Peppol');
  }

  /* ── Les fenêtres ───────────────────────────────────────────────────────────────────────────────────────────── */
  function fen(titre, corps, actions) {
    const m = st.mo;
    return `<div class="confirm cai-fen" data-act="fermer-fond"><div class="confirm__box card" role="dialog" aria-modal="true" aria-label="${esc(titre)}">
      <div class="cai-fen-tete"><h3>${esc(titre)}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO_X)}</button></div>${corps}
      ${m && m.err ? `<div class="cai-msg cai-ko">${esc(m.err)}${m.corps && m.corps.refus ? ' <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button>' : ''}${suites(m.corps && m.corps.fiche, m.corps)}</div>` : ''}<div class="confirm__actions">${actions}</div></div></div>`;
  }
  // (05/12/2026, audit complet, part 4, A3) Sans le compte du magasin, le bouton de la fenêtre est désactivé : chaque fenêtre
  // écrit dans TF Buddy, et le dit (sansMagasin).
  const pied = (lib, act, ok) => `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn btn--primary${st.mo && st.mo.busy ? ' is-busy' : ''}" data-act="${act}"${ok && magasinConnecte() && !(st.mo && st.mo.busy) ? '' : ' disabled'}>${lib}</button>`;
  function fenCourante() {
    const m = st.mo;
    if (!m) { return ''; }
    if (m.type === 'rpreg') { return rpFenReglages(); }
    if (m.type === 'rpsusp') { return rpFenSuspendre(); }
    if (m.type === 'payer') {
      return fen(`Facture ${m.numero} payée`, `<p class="cai-aide">${esc(m.client)} · ${fE(m.montant)}. La date du paiement reçu (virement, espèces au comptoir…).</p>
        <label class="field cai-champ">Payée le <input type="date" class="cai-date" data-champ="moDate" value="${esc(m.date)}" max="${AUJ()}" min="${esc(m.min || '')}"></label>${sansMagasin('marquer une facture payée')}`, pied('Marquer payée', 'payer-ok', !!m.date));
    }
    if (m.type === 'relance') {
      const D = st.D['imp|' + m.client];
      const liste = !D ? '<p class="cai-aide">Lecture des factures non payées…</p>' : !D.ok ? `<p class="cai-ko">${esc(D.motif || D.texte || 'TF Buddy ne rend pas ces factures.')}</p>`
        : `<div class="cai-choix fac-choix">${D.factures.map(f => `<label class="cai-case fac-ligne"><input type="checkbox" data-champ="moF" data-id="${f.id}"${m.choix[f.id] ? ' checked' : ''}> <span>${esc(f.numero)} · ${fDA(f.date)} · ${fE(f.montant)}<span class="sub ${f.retard ? 'cai-ko' : 'cai-faible'}">${f.echeance ? (f.retard ? 'échue le ' : 'à payer le ') + fDA(f.echeance) : ''}</span></span></label>`).join('')}</div>`;
      const n = Object.values(m.choix).filter(Boolean).length;
      return fen(`Relancer ${m.nom}`, `<p class="cai-aide">TF Buddy envoie au client un e-mail avec les factures cochées.</p>${seg('ton', [['aimable', 'Aimable'], ['ferme', 'Ferme']], m.ton)}${liste}${sansMagasin('relancer un client')}`,
        pied(n > 1 ? `Relancer (${n} factures)` : 'Relancer', 'relance-ok', n > 0));
    }
    if (m.type === 'prenvoi') {
      const doc = m.cor ? 'La note de crédit' : 'La facture';
      return fen('Renvoyer par Peppol', `<p class="cai-aide">${doc} ${esc(m.numero)} est déjà partie par Peppol. Renvoyée, l’entreprise la recevra <b>une seconde fois</b> dans son logiciel comptable.</p>
        <p class="cai-aide">À faire seulement si elle ne l’a pas reçue, ou après avoir corrigé son identifiant Peppol.</p>
        <label class="cai-case fac-conf"><input type="checkbox" data-champ="moRecu"${m.recu ? ' checked' : ''}> L’entreprise dit ne pas l’avoir reçue</label>${sansMagasin('renvoyer par Peppol')}`, pied('Renvoyer par Peppol', 'prenvoi-ok', !!m.recu));
    }
    if (m.type === 'ptout') {
      return fen('Envoyer par Peppol', `<p class="cai-aide">${m.n} ${pl(m.n, 'document part', 'documents partent')} l’un après l’autre vers les entreprises (jusqu’à deux minutes chacun). Un refus est dit sur sa ligne ; les autres partent quand même. Les entreprises dont la fiche est incomplète ne sont pas comptées.</p>`, pied(`Envoyer les ${m.n}`, 'ptout-ok', true));
    }
    const champ = (lib, k, v, attrs) => `<label class="field cai-champ fac-champ">${lib} <input type="text" class="input" data-champ="${k}" value="${esc(v || '')}"${attrs || ''}></label>`;
    if (m.type === 'dest') {
      const v = m.vies;
      return fen(`Destinataire de la facture ${m.numero}`, `<p class="cai-aide">Le nom, l’adresse et la TVA imprimés sur la facture et envoyés par Peppol. La fiche de l’entreprise ne change pas.</p>
        <div class="fac-fen-champs">${champ('Nom', 'moNom', m.nom, ' maxlength="200"')}${champ('Adresse', 'moA1', m.adresse1, ' maxlength="200" placeholder="Rue et numéro"')}${champ('', 'moA2', m.adresse2, ' maxlength="200" placeholder="Code postal et ville" aria-label="Code postal et ville"')}
        <div class="fac-tva">${champ('TVA', 'moTva', m.tva, ' maxlength="30" placeholder="BE0123456789"')}<button type="button" class="btn btn--sm btn--ghost" data-act="dest-vies"${v && v.busy ? ' disabled' : ''}>Vérifier (VIES)</button></div>
        ${v && (v.texte || v.err) ? `<p class="cai-aide ${v.err ? 'cai-ko' : ''}">${esc(v.err || v.texte)}</p>` : ''}</div>${sansMagasin('corriger une facture')}`, pied('Enregistrer', 'dest-ok', String(m.nom || '').trim() !== ''));
    }
    if (m.type === 'ref') {
      return fen(`Référence de la facture ${m.numero}`, `<p class="cai-aide">La référence de l’acheteur ou son bon de commande : Peppol l’exige pour beaucoup d’entreprises.</p>${champ('Référence', 'moVal', m.valeur, ' maxlength="200"')}${sansMagasin('corriger une facture')}`, pied('Enregistrer', 'ref-ok', true));
    }
    if (m.type === 'tk') {
      const bon = m.champ === 'bon';
      return fen(`${bon ? 'Bon de commande' : 'Remarque'} du ticket ${m.cle || m.ticket}`, `${bon ? '<p class="cai-aide">Le numéro de bon de commande du client : il figure sur la facture ; les tickets d’un autre bon se facturent à part.</p>' : ''}${champ(bon ? 'Bon de commande' : 'Remarque', 'moVal', m.valeur, bon ? ' maxlength="60"' : ' maxlength="500"')}${sansMagasin('modifier un ticket')}`, pied('Enregistrer', 'tk-ok', true));
    }
    if (m.type === 'tkremise') {
      const L = m.produits.map(x => `<tr><td>${esc(x.nom)}</td><td class="num">${fQ(x.q)} × ${fE(x.pu)}</td><td class="num"><input type="text" inputmode="decimal" class="input fac-nb" data-champ="moRem" data-id="${x.id}" value="${esc(String(m.remises[x.id] != null ? m.remises[x.id] : x.remise).replace('.', ','))}" aria-label="Remise en euros"></td></tr>`).join('');
      return fen(`Remises du ticket ${m.cle || m.ticket}`, `<p class="cai-aide">La remise de chaque produit, en euros, de 0 au montant de la ligne. Elle est reprise sur la facture différée.</p>
        <label class="field cai-champ fac-pct">Sur tout le ticket <input type="text" inputmode="decimal" class="input fac-nb" id="fac-pct" data-champ="moPct" value="${esc(m.pct || '')}" aria-label="Remise en pour cent sur tout le ticket"> %</label>
        <table class="cai-mini"><thead><tr><th>Produit</th><th class="num">Ligne</th><th class="num">Remise €</th></tr></thead><tbody>${L}</tbody></table>${sansMagasin('modifier un ticket')}`, pied('Enregistrer', 'tkremise-ok', Object.keys(m.remises).length > 0));
    }
    if (m.type === 'pinscrire') {
      return fen('Inscrire le magasin sur Peppol', `<p class="cai-aide">TF Buddy inscrit le magasin chez son point d’accès Peppol, sous son numéro d’entreprise (comme « Générer les identifiants Peppol » du panel). Ensuite, les factures aux entreprises peuvent partir.</p>${sansMagasin('inscrire le magasin')}`, pied('Inscrire le magasin', 'pinscrire-ok', true));
    }
    return '';
  }

  /* ── Le Directeur financier de Troop : les rappels de paiement (09/12/2026) ────────────────────────────────────
   * Sam : « rappel automatique 7 jours = rappel doux, 14 jours rappel, ensuite mail + SMS tous les 7 jours » ; maquette
   * docs/maquettes/rappels-paiement-financier validée (« ok valide, 1 oui 2 oui 3 oui, code-le »). Le poste MET-25 suit
   * les factures échues des entreprises du magasin, derrière le verrou de la boîte mail (les rappels partent de la boîte
   * du magasin, les SMS au nom du magasin ; rien n'est écrit dans TF Buddy) :
   *   le poste, son humeur, le mode, les délais du réseau, les chiffres, le suivi   GET  …/dashboard/boite/rappels-suivi
   *   le fil d'une entreprise, ses suspensions, ce qui l'attend                      GET  …/dashboard/boite/rappels-suivi/fil?client=
   *   le mode ; envoyer, écarter, « appelé », suspendre, lever                       POST …/dashboard/boite/rappels-suivi
   * Les délais se règlent au siège (back office de Troop) : le magasin les lit, sans interrupteur. Sobre : la couleur du
   * texte dit à qui est le geste (bordeaux à vous, gris prévu ou rien à faire) ; pas de badge. Les classes de la bande et
   * du fil sont celles du Spécialiste vente (offres.css, .of-ag-*). */
  const RP = '/dashboard/boite/rappels-suivi', RP_FIL = '/dashboard/boite/rappels-suivi/fil';
  st.rp = { d: null, err: null, seq: 0, fil: {}, filLu: {}, edit: null, occupe: false, msg: null };
  const RP_HUMEUR = ['', 'très content', 'content', 'neutre', 'pas content', 'pas content du tout'];
  const RP_MODES_TXT = ['Il ne prépare rien et n’envoie rien. Ce qui attend encore reste à valider ici.',
    'Il écrit chaque rappel à son jour : rien ne part sans votre « Envoyer ».',
    'Les rappels partent seuls, aux heures dites. Il vous demande d’appeler le client après trois rappels sans paiement.'];
  const RP_TON = { ac: 'of-ag-ac', gr: 'of-ag-gr', ok: 'of-ag-ok' };
  function rpRepondre(r) {
    return r.json().catch(() => ({})).then(j => {
      if (r.ok) { return j; }
      const e = new Error((j && j.error) || ('HTTP ' + r.status)); e.status = r.status; e.etat = (j && j.etat) || null; e.corps = j || {};
      return Promise.reject(e);
    });
  }
  // Le compte TF Buddy du magasin part avec la lecture : les factures des entreprises se lisent d'abord avec lui.
  const rpLireApi = (p, prm) => C.entetes().then(h => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(),
    { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(rpRepondre);
  const rpPoster = corps => C.entetes().then(h => fetch(st.api + RP, { method: 'POST', credentials: 'same-origin',
    headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h), body: JSON.stringify(Object.assign({ shop: st.shop }, corps)) })).then(rpRepondre);
  /** La boîte fermée sur cet appareil (401) ou pas reliée (409) : le poste ne se lit plus, la bande le dit. */
  function rpPorte(e) {
    if (e.status !== 401 && e.status !== 409) { return false; }
    const A = st.rp; A.d = null; A.err = { status: e.status, etat: e.etat, texte: e.message }; A.edit = null;
    return true;
  }
  function rpCharger() {
    const A = st.rp, n = ++A.seq;
    rpLireApi(RP).then(d => { if (n === A.seq) { A.d = d; A.err = null; } })
      .catch(e => { if (n === A.seq && !rpPorte(e)) { A.d = null; A.err = { status: e.status || 0, texte: e.message }; } })
      .finally(() => { if (n === A.seq) { rendre(); } });
  }
  function rpChargerFil(id, force) {
    const A = st.rp;
    if (!A.d || (A.filLu[id] && !force)) { return; }
    A.filLu[id] = true;
    rpLireApi(RP_FIL, { client: id }).then(d => { A.fil[id] = d; })
      .catch(e => { if (!rpPorte(e)) { A.fil[id] = { erreur: e.message }; } })
      .finally(() => rendre());
  }
  /** Un geste (envoyer, écarter, appelé, suspendre, lever) : le fil revient avec la réponse, la bande se relit. */
  function rpGeste(client, corps, texteOk) {
    const A = st.rp;
    A.occupe = true; A.msg = null; rendre();
    return rpPoster(corps).then(r => {
      if (r.fil) { A.fil[client] = r.fil; }
      A.edit = null; A.msg = { ok: true, texte: texteOk }; st.mo = null;
    }).catch(e => {
      if (rpPorte(e)) { st.mo = null; return; }
      if (e.corps && e.corps.fil) { A.fil[client] = e.corps.fil; }
      if (st.mo) { st.mo.err = e.message; } else { A.msg = { ok: false, texte: e.message }; }
    }).finally(() => { A.occupe = false; rendre(); if (A.d) { rpCharger(); } });
  }
  function rpMode(m) {
    const A = st.rp;
    if (!A.d || m === A.d.mode) { st.mo = null; return rendre(); }
    A.occupe = true; A.msg = null; rendre();
    rpPoster({ mode: m }).then(r => { A.d = r; A.fil = {}; A.filLu = {}; A.edit = null; st.mo = null; })
      .catch(e => { if (!rpPorte(e)) { A.msg = { ok: false, texte: e.message, bande: true }; } })
      .finally(() => { A.occupe = false; rendre(); if (st.client) { rpChargerFil(st.client.id); } });
  }
  const rpIso = iso => /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso || '');
  const rpQuand = iso => { const m = rpIso(iso); return m ? m[3] + '/' + m[2] + ' ' + m[4] + ':' + m[5] : ''; };
  const rpJour = iso => { const m = rpIso(iso); return m ? ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'][new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])).getUTCDay()] + ' ' + m[3] + '/' + m[2] : ''; };
  const rpCite = (t, n) => { t = String(t || '').replace(/\s+/g, ' ').trim(); return t.length > n ? t.slice(0, n - 1) + '…' : t; };
  const rpLignes = (t, min) => Math.min(18, Math.max(min, String(t || '').split('\n').reduce((n, l) => n + Math.max(1, Math.ceil(l.length / 70)), 0) + 1));
  const rpHeure = h => { const m = /^(\d{2}):(\d{2})/.exec(h || ''); return m ? (+m[1]) + ' h' + (m[2] !== '00' ? ' ' + m[2] : '') : h; };
  const rpPortrait = (d, cls) => d.portrait ? `<img class="${cls}" src="${esc(d.portrait)}" alt="Le Directeur financier, ${RP_HUMEUR[d.humeur] || 'neutre'}" title="Son humeur suit les factures échues, les rappels qui attendent et ce qu’ils rapportent">` : `<span class="${cls}"></span>`;
  const rpRegle = d => { const x = d.delais || {}; return `rappel doux à ${x.doux} jours, rappel à ${x.rappel} jours, puis e-mail + SMS tous les ${x.puis} jours · ${x.source === 'reseau' ? 'réglé par le réseau' : 'délais d’origine (le réseau ne répond pas)'}`; };

  /** La bande du poste, sous le résumé des impayés : le portrait à son humeur, la règle du réseau, les chiffres, le mode. */
  function rpBande() {
    const A = st.rp;
    if (!A.d && !A.err) { return ''; }
    if (!A.d) {
      const e = A.err, porte = e.etat === 'non_reliee' ? 'relier' : (e.status === 401 ? 'ouvrir' : null);
      return `<section class="of-ag of-ag--porte" aria-label="Directeur financier"><div class="of-ag-n"><span class="of-eyebrow">Troop · Directeur financier</span>${porte === 'relier'
        ? 'Il rappelle les factures échues depuis la boîte mail du magasin : elle n’est pas encore reliée.'
        : porte === 'ouvrir' ? 'Il travaille dans la boîte mail du magasin : ouvrez-la sur cet appareil pour voir ses rappels et ce qui vous attend.'
          : 'Son suivi ne se lit pas : ' + esc(e.texte)}</div>${porte && st.aller ? `<button type="button" class="db-btn" data-act="rp-boite">${porte === 'relier' ? 'Relier la boîte' : 'Ouvrir la boîte'}</button>` : ''}</section>`;
    }
    const d = A.d, c = d.chiffres || {}, on = d.mode > 0, p = c.payes30;
    const modes = Object.entries(d.modes || {}).map(([k, l]) => `<option value="${k}"${+k === d.mode ? ' selected' : ''}>${esc(l)}</option>`).join('');
    const sous = on ? rpRegle(d) + (d.sms ? '' : ' · pas de SMS : aucun fournisseur au cockpit') : 'éteint : il ne prépare rien et n’envoie rien';
    const h = d.horloge ? new Date(d.horloge) : null, arretee = on && (!h || isNaN(h) || Date.now() - h.getTime() > 30 * 60000);
    const chif = on || c.aValider || c.aAppeler ? `<table class="of-ag-chif"><thead><tr><th>À valider</th><th>Rappels prévus</th><th>À appeler</th><th>Payé après rappel · 30 j</th></tr></thead>
        <tbody><tr><td${c.aValider ? ' class="of-ag-ac"' : ''}>${c.aValider || 0}</td><td>${c.prevus || 0}</td><td${c.aAppeler ? ' class="of-ag-ac"' : ''}>${c.aAppeler || 0}</td>
        <td title="Les factures rappelées ces 30 jours, puis payées ou créditées">${p ? `${p.n}${p.n ? ` <small>· ${fE(p.montant)}</small>` : ''}` : '<small>pas lu</small>'}</td></tr></tbody></table>`
      : `<p class="of-ag-off">Choisissez « ${esc((d.modes || {})[1] || 'Prépare, vous validez')} » : il écrit chaque rappel à son jour ; rien ne part sans vous.</p>`;
    return `<section class="of-ag" aria-label="Directeur financier">${rpPortrait(d, 'of-ag-p')}
      <div class="of-ag-n"><span class="of-eyebrow">Troop · ${esc(d.poste || 'Directeur financier')}</span>Il rappelle les factures échues<small>${esc(sous)}</small></div>
      ${chif}
      <div class="of-ag-mode"><select data-champ="rpMode" aria-label="Mode du Directeur financier"${A.occupe ? ' disabled' : ''}>${modes}</select><button type="button" class="of-lien" data-act="rp-reg">Réglages</button></div>
      ${!d.entreprisesLues ? '<p class="of-ag-alerte">Les factures des entreprises ne se lisent pas dans TF Buddy : il ne prépare rien tant qu’elles ne se lisent pas.</p>' : ''}
      ${arretee ? `<p class="of-ag-alerte">L’horloge de la boîte ne tourne pas${h && !isNaN(h) ? ' depuis le ' + rpQuand(d.horloge) : ''} : les rappels ne partent pas seuls. Ce que vous validez part quand même.</p>` : ''}
      ${A.msg && A.msg.bande ? `<p class="of-ag-alerte">${esc(A.msg.texte)}</p>` : ''}</section>`;
  }
  const rpVoitSuivi = () => !!(st.rp.d && (st.rp.d.mode > 0 || Object.keys(st.rp.d.suivi || {}).length));
  function rpSuiviCase(id) {
    const s = st.rp.d && st.rp.d.suivi ? st.rp.d.suivi[id] : null;
    return `<td class="c-sv">${s ? `<span class="${RP_TON[s.ton] || ''}">${esc(s.texte)}</span>${s.sous ? `<small class="fac-sv">${esc(s.sous)}</small>` : ''}` : '<span class="of-ag-gr">—</span>'}</td>`;
  }

  /** Une ligne du fil : ce qui est parti, prévu, annulé, en échec ; l'appel demandé. */
  function rpLigneFil(p) {
    const canal = p.etape === 'appeler' ? 'appel' : (p.canal === 'sms' ? 'SMS' : 'e-mail');
    const fac = p.factures && p.factures.length ? ' · ' + p.factures.map(f => esc(f.numero || f.id)).join(', ') : '';
    let quand = p.fait || p.cree, txt, ton = '';
    if (p.etape === 'appeler') {
      txt = p.etat === 'fait' ? 'appelé' : p.etat === 'a_valider' ? (p.completer ? 'à appeler : ni e-mail ni téléphone dans sa fiche' : 'à appeler : trois rappels sans paiement') : 'appel ' + (p.raison ? 'annulé : ' + esc(p.raison) : 'annulé');
      ton = p.etat === 'a_valider' ? 'ac' : p.etat === 'fait' ? '' : 'gr';
    } else if (p.etat === 'envoye') { txt = esc(p.nom) + ' envoyé' + (p.a ? ' à ' + esc(p.a) : '') + fac; }
    else if (p.etat === 'prevu') { quand = p.prevu; txt = esc(p.nom) + ' prévu ' + rpJour(p.prevu) + ' : il part seul'; ton = 'gr'; }
    else if (p.etat === 'a_valider') { txt = esc(p.nom) + ' à valider' + fac; ton = 'ac'; }
    else if (p.etat === 'echec') { txt = esc(p.nom) + ' pas parti : ' + esc(p.raison || 'erreur'); ton = 'ac'; }
    else if (p.etat === 'envoi') { txt = esc(p.nom) + ' en cours d’envoi'; ton = 'gr'; }
    else { txt = esc(p.nom) + ' annulé' + (p.raison ? ' : ' + esc(p.raison) : ''); ton = 'gr'; }
    return `<tr><td>${rpQuand(quand)}</td><td>${canal}</td><td${ton ? ` class="${RP_TON[ton]}"` : ''}>${txt}</td></tr>`;
  }
  /** Ce qui attend le magasin pour une entreprise : un bloc par rappel (ses messages, Envoyer · Modifier · Écarter), l'appel. */
  function rpBlocs(F) {
    const att = (F.attend || []), rappels = att.filter(p => p.etape !== 'appeler'), appels = att.filter(p => p.etape === 'appeler');
    const A = st.rp, dis = A.occupe ? ' disabled' : '', out = [];
    if (rappels.length) {
      const ids = rappels.map(p => p.id).join(','), ed = A.edit && A.edit.ids === ids ? A.edit : null;
      const msgs = rappels.map(p => {
        const t = ed ? (ed.textes[p.id] || { objet: p.objet, texte: p.texte }) : { objet: p.objet, texte: p.texte };
        const a = `<span class="of-ag-a">${p.canal === 'sms' ? 'SMS' : 'E-mail'} à ${esc(p.a || '—')}</span>`;
        if (ed) {
          return `<div class="of-ag-ed">${a}${p.canal === 'sms' ? '' : `<input class="of-in" id="fac-rp-o-${p.id}" data-champ="rpObj" data-id="${p.id}" value="${esc(t.objet || '')}" aria-label="Objet" maxlength="250">`}
            <textarea class="of-in" id="fac-rp-t-${p.id}" data-champ="rpTxt" data-id="${p.id}" rows="${rpLignes(t.texte, p.canal === 'sms' ? 3 : 6)}" aria-label="Message"${p.canal === 'sms' ? ' maxlength="306"' : ''}>${esc(t.texte || '')}</textarea></div>`;
        }
        return `<div class="of-ag-msg">${a}${p.objet && p.canal !== 'sms' ? `<span class="of-ag-obj">${esc(p.objet)}</span>` : ''}<pre>${esc(p.texte || '')}</pre></div>`;
      }).join('');
      const p0 = rappels[0], echec = rappels.find(p => p.etat === 'echec');
      out.push(`<div class="of-ag-rep"><h3>${esc(p0.nom.charAt(0).toUpperCase() + p0.nom.slice(1))} à valider${p0.total ? ' · ' + fE(p0.total) + ' échu' : ''}</h3>${msgs}
        ${echec ? `<p class="of-ag-garde">Pas parti : ${esc(echec.raison || 'erreur')}.</p>` : ''}
        <div class="of-actions"><button type="button" class="db-btn prim" data-act="rp-envoyer" data-ids="${ids}"${dis}>Envoyer</button>
          ${ed ? `<button type="button" class="of-lien" data-act="rp-edit-annuler"${dis}>Annuler les changements</button>` : `<button type="button" class="of-lien" data-act="rp-modifier" data-ids="${ids}"${dis}>Modifier</button>`}
          <button type="button" class="of-lien" data-act="rp-ecarter" data-ids="${ids}"${dis} title="Ce rappel ne part pas ; le suivant viendra à son jour. Pour tout arrêter : Suspendre.">Écarter</button></div>
        <p>Si le client a déjà payé, il le dira ; rien ne part sans « Envoyer ». Jamais de remise ni d’échéancier.</p></div>`);
    }
    appels.forEach(p => {
      out.push(`<div class="of-ag-rep"><h3>À appeler</h3><p class="of-ag-txt">${p.completer ? 'Ni e-mail ni téléphone dans la fiche de l’entreprise : aucun rappel ne peut partir. Complétez sa fiche, ou appelez-la.'
        : 'Trois rappels sont partis sans paiement : un appel débloque souvent. Les rappels continuent à leur jour.'}</p>
        <div class="of-actions"><button type="button" class="db-btn prim" data-act="rp-appele" data-ids="${p.id}"${dis}>Appelé</button>${p.completer ? `<button type="button" class="of-lien" data-act="fiche" data-id="${F.client}">compléter la fiche</button>` : ''}</div></div>`);
    });
    return out.join('');
  }
  /** Le suivi d'une entreprise, dans ses factures à payer : ce qui l'attend, ses suspensions, son fil. */
  function rpDetail(c) {
    const A = st.rp;
    if (!A.d) { return ''; }
    const F = A.fil[c.id];
    if (!F) { rpChargerFil(c.id); return `<section class="of-ag-suivi fac-rp"><div class="of-ag-tete">${rpPortrait(A.d, 'of-ag-pp')}<span class="of-eyebrow">Rappels du ${esc(A.d.poste || 'Directeur financier')}</span></div><p class="cai-aide">Lecture de son suivi…</p></section>`; }
    if (F.erreur) { return `<section class="of-ag-suivi fac-rp"><p class="cai-ko">Son suivi ne se lit pas : ${esc(F.erreur)}</p></section>`; }
    const s = (A.d.suivi || {})[c.id], dis = A.occupe ? ' disabled' : '';
    const pauses = (F.pauses || []).map(p => `<li>${p.facture ? 'facture ' + esc(String(p.facture)) : 'toute l’entreprise'} suspendue : ${esc(p.nom)}${p.jusquau ? ' jusqu’au ' + fDA(p.jusquau) : ''} <button type="button" class="of-lien" data-act="rp-lever" data-f="${p.facture || 0}"${dis}>Lever</button></li>`).join('');
    const fil = (F.fil || []).filter(p => p.etat !== 'a_valider' || p.etape === 'appeler').map(rpLigneFil).join('');
    const msg = A.msg && !A.msg.bande ? `<p class="${A.msg.ok ? 'of-ag-ok' : 'cai-ko'} fac-rp-msg">${esc(A.msg.texte)}</p>` : '';
    return `<section class="of-ag-suivi fac-rp"><div class="of-ag-tete">${rpPortrait(A.d, 'of-ag-pp')}<span class="of-eyebrow">Rappels du ${esc(A.d.poste || 'Directeur financier')}</span>
        ${s ? `<span class="${RP_TON[s.ton] || ''} fac-rp-etat">${esc(s.texte)}</span>${s.sous ? `<small class="fac-sv">${esc(s.sous)}</small>` : ''}` : ''}<span class="cai-sp"></span>
        <button type="button" class="of-lien" data-act="rp-suspendre"${dis}>Suspendre…</button></div>
      ${msg}${pauses ? `<ul class="fac-rp-pauses">${pauses}</ul>` : ''}${rpBlocs(F)}
      ${fil ? `<table class="of-ag-fil"><tbody>${fil}</tbody></table>` : (F.attend || []).length ? '' : `<p class="cai-aide">Aucun rappel encore${A.d.mode ? '' : ' : il est éteint'}.</p>`}</section>`;
  }
  /** La fenêtre Réglages : le mode (au magasin), les moments et leurs délais (au réseau : lus). */
  function rpFenReglages() {
    const d = st.rp.d, m = st.mo;
    if (!d) { return ''; }
    const modes = Object.entries(d.modes || {}).map(([k, l]) => `<label><input type="radio" name="fac-rp-mode" data-champ="rpModeFen" value="${k}"${+k === m.mode ? ' checked' : ''}> ${esc(l)}</label>`).join('');
    const lignes = (d.moments || []).map(x => `<tr><td>${esc(x.quand)}</td><td>${esc(x.quoi)}</td><td>${esc(x.par)}</td><td class="${x.seul ? 'of-ag-ok' : 'of-ag-gr'}">${x.seul ? 'oui*' : '—'}</td></tr>`).join('');
    const r = d.regles || {}, hh = r.heures || ['09:00', '19:00'], x = d.delais || {};
    return `<div class="confirm cai-fen of-ag-fen" data-act="fermer-fond"><div class="confirm__box card" role="dialog" aria-modal="true" aria-label="Réglages du Directeur financier">
      <div class="of-ag-tete">${rpPortrait(d, 'of-ag-pr')}<div><span class="of-eyebrow">Troop · ${esc(d.poste || 'Directeur financier')}</span><h3>Ce qu’il fait de vos factures échues</h3></div><span class="cai-sp"></span><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO_X)}</button></div>
      <div class="of-ag-modes" role="radiogroup" aria-label="Mode">${modes}</div>
      <p class="of-ag-mdesc">${esc(RP_MODES_TXT[m.mode] || '')}</p>
      <table class="of-ag-regt"><thead><tr><th>Quand</th><th>Ce qu’il fait</th><th>Par</th><th>Seul ?</th></tr></thead><tbody>${lignes}</tbody></table>
      <p class="of-ag-pied">* en mode « ${esc((d.modes || {})[2] || 'Relance seul')} ». Les délais (${x.doux} · ${x.rappel} · ${x.puis} jours, comptés depuis l’échéance) sont réglés par le réseau, pour tous les magasins. Jamais seul : ${esc(r.jamaisSeul || 'une remise, un échéancier, une note de crédit')}. Envois de ${rpHeure(hh[0])} à ${rpHeure(hh[1])}, pas le dimanche. Vous pouvez suspendre une entreprise ou une facture (« paiement annoncé », « litige »). Les e-mails partent de la boîte du magasin, les SMS au nom du magasin ; les rappels n’apparaissent pas dans TF Buddy.</p>
      ${m.err ? `<div class="cai-msg cai-ko">${esc(m.err)}</div>` : ''}
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn btn--primary${st.rp.occupe ? ' is-busy' : ''}" data-act="rp-reg-ok"${st.rp.occupe ? ' disabled' : ''}>Enregistrer</button></div></div></div>`;
  }
  /** Suspendre : l'entreprise ou une facture, paiement annoncé (jusqu'au jour dit) ou litige (jusqu'à la levée). */
  function rpFenSuspendre() {
    const m = st.mo, D = st.client ? st.D['imp|' + st.client.id] : null, F = D && D.ok ? D.factures : [];
    const auj = AUJ(), max = ymd(new Date(Date.now() + 60 * 86400000));
    return fen(`Suspendre les rappels · ${m.nom}`, `<p class="cai-aide">Les rappels qui attendent s’arrêtent. Levée, la suspension remet les rappels à leur jour.</p>
      ${seg('rp-raison', [['paiement', 'Paiement annoncé'], ['litige', 'Litige']], m.raison)}
      <div class="fac-fen-champs"><label class="field cai-champ fac-champ">Quoi <select class="input" data-champ="rpFac"><option value="0">Toute l’entreprise</option>${F.map(f => `<option value="${f.id}"${String(m.facture) === String(f.id) ? ' selected' : ''}>Facture ${esc(f.numero)} · ${fE(f.montant)}</option>`).join('')}</select></label>
      ${m.raison === 'paiement' ? `<label class="field cai-champ fac-champ">Jusqu’au <input type="date" class="cai-date" data-champ="rpJusq" value="${esc(m.jusquau)}" min="${auj}" max="${max}"></label>` : '<p class="cai-aide">Jusqu’à ce que vous leviez la suspension.</p>'}</div>`,
      `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn btn--primary${st.rp.occupe ? ' is-busy' : ''}" data-act="rp-susp-ok"${st.rp.occupe ? ' disabled' : ''}>Suspendre</button>`);
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  function rendre() {
    if (!st.el) { return; }
    const actif = document.activeElement, id = actif && st.el.contains(actif) && actif.id ? actif.id : null, pos = id && actif.selectionStart != null ? actif.selectionStart : null;
    const champ = actif && st.el.contains(actif) && actif.dataset && actif.dataset.champ ? [actif.dataset.champ, actif.dataset.id || actif.dataset.k || ''] : null;
    const corps = st.onglet === 'emises' ? pageEmises() : st.onglet === 'documents' ? pageDocuments() : st.onglet === 'peppol' ? pagePeppol() : pageAttente();
    const lecture = Object.keys(st.lit).filter(k => k !== 'compte').length > 0;
    st.el.innerHTML = `<div class="cai fac">${lecture ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>${fenCourante()}`;
    const re = id ? st.el.querySelector('#' + id) : champ ? st.el.querySelector(`[data-champ="${champ[0]}"]${champ[1] ? `[data-id="${champ[1]}"],[data-champ="${champ[0]}"][data-k="${champ[1]}"]` : ''}`) : null;
    if (re) { re.focus(); if (pos != null && re.setSelectionRange) { try { re.setSelectionRange(pos, pos); } catch (e) { /* champ sans curseur */ } } }
  }
  /* (05/12/2026, audit complet, part 4, B3) Le « change » d'un nombre part quand le champ perd le focus : au milieu d'un clic
   * (bouton de la souris enfoncé) ou d'une tabulation. Redessiner tout le module à ce moment remplaçait le champ ou le bouton
   * visé : le clic et la frappe se perdaient. L'état est à jour tout de suite ; le rendu attend la fin du geste (bouton
   * relâché, focus posé), et rendre() rend le focus au champ où il est arrivé. */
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
    st.onglet = o; if (!garder) { st.msg = null; } st.mo = null; st.client = null; st.relancer = false;
    if (o !== 'emises') { st.avoir = null; }
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }
  const factureDe = id => { const D = st.D['em|' + periode()], I = st.client ? st.D['imp|' + st.client.id] : null;
    return (D && D.ok && D.factures.find(f => f.id === id)) || (I && I.ok && I.factures.find(f => f.id === id)) || ((st.D['fa|' + id] || {}).facture) || null; };
  /** La fenêtre de relance d'un client : la facture choisie et les échues cochées (toutes, s'il n'y a ni l'une ni les autres). */
  function ouvrirRelance(cl, nom, id, retard) {
    st.mo = { type: 'relance', client: cl, nom, ton: retard ? 'ferme' : 'aimable', choix: id ? { [id]: true } : {} }; rendre();
    R.impayees(cl, true).then(D => {
      const m = st.mo;
      if (!m || m.type !== 'relance' || m.client !== cl || !D || !D.ok) { return; }
      const ech = D.factures.filter(x => x.retard);
      (ech.length || id ? ech : D.factures).forEach(x => { m.choix[x.id] = true; });
      if (!id && ech.length) { m.ton = 'ferme'; }
      rendre();
    });
  }
  /** Après une écriture sur une facture : les listes et le détail se relisent. */
  function factureChange(id) { oublier(/^(em|fa|av|imp|cf|pp)\|/); delete st.D.ic; if (id) { delete st.D['fa|' + id]; } charger(true); }
  /** Le message d'un envoi Peppol, selon l'état relu : remis, en cours (relu dans 10 s), refusé (la raison, la fiche). */
  function peppolFait(quoi, id) {
    return [d => d.etat === 'envoyee' ? `${quoi} ${d.numero} ${d.renvoi ? 'renvoyée' : 'remise'} par Peppol.`
      : d.etat === 'erreur' ? { err: `Peppol refuse ${quoi.toLowerCase()} ${d.numero} : ${d.raison || 'sans raison lisible.'}`, fiche: d.fiche }
      : { att: `${quoi} ${d.numero} partie vers Peppol : en cours de remise ; l’état se relit dans un instant.` },
    d => { factureChange(id); if (d && (d.incertain || d.etat === 'encours')) { setTimeout(() => factureChange(id), 10000); } }];
  }
  /** Un appel hors des Factures (la TVA vue par TF Buddy puis VIES, /dashboard/clients/tva : la même que Clients). */
  const posterAilleurs = (chemin, corps) => C.entetes().then(h => fetch(st.api + chemin, { method: 'POST', credentials: 'same-origin',
    headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h), body: JSON.stringify(Object.assign({ shop: st.shop }, corps)) })).then(C.json);
  const ticketEnAttente = id => { const t = typeDe(st.onglet), a = st.att[t], D = st.D['tk|' + t + '|' + a.client]; return D && D.ok ? D.tickets.find(x => x.id === id) || null : null; };
  /** Les documents Peppol à envoyer, l'un après l'autre. */
  function envoyerTout(L) {
    st.busy = true; st.mo = null; rendre();
    let ok = 0, ko = 0, inc = 0;
    // Un document resté sans réponse n'est jamais renvoyé : il se relit (« issue incertaine »).
    const suite = i => i >= L.length ? Promise.resolve() : post('peppol', L[i].cor ? { id: L[i].f, correction: L[i].cor } : { id: L[i].f })
      .then(d => { if (d && d.incertain) { inc++; } else if (d && d.etat === 'erreur') { ko++; } else { ok++; } }, () => { ko++; }).then(() => suite(i + 1));
    suite(0).then(() => {
      const t = `${ok} ${pl(ok, 'document parti', 'documents partis')} vers Peppol` + (ko ? `, ${ko} ${pl(ko, 'refusé', 'refusés')} (la raison est sur la ligne)` : '') + (inc ? `, ${inc} sans réponse de TF Buddy : relisez dans un instant avant de recommencer` : '') + '.';
      st.msg = ko ? { err: t } : inc ? { att: t } : { texte: t };
      st.busy = false; factureChange(null); setTimeout(() => factureChange(null), 10000);
    });
  }

  /** Les factures montrées (Émises filtrée et cherchée, ou les factures du client) : celles que « tout cocher » prend. */
  function listeMontree() {
    if (st.client) { const D = st.D[(st.cVue === 'toutes' ? 'cf|' : 'imp|') + st.client.id]; return D && D.ok ? D.factures : []; }
    const D = st.D['em|' + periode()];
    return D && D.ok ? emisesMontrees(D).filter(f => garde(f, st.filtre) && trouve(f)) : [];
  }
  /** Le ZIP des factures cochées : celui de TF Buddy, tel quel, téléchargé sous son nom (lot 4). Rien ne s'écrit. */
  function telechargerZip() {
    const ids = zipIds();
    if (!ids.length || st.zipBusy) { return; }
    st.zipBusy = true; st.msg = null; rendre();
    const corps = Object.assign({ shop: st.shop, ids, lang: st.lang }, st.client ? { client: st.client.id } : { periode: periode() });
    C.entetes().then(h => fetch(st.api + '/dashboard/factures/zip', { method: 'POST', credentials: 'same-origin',
      headers: Object.assign({ Accept: 'application/zip, application/json', 'Content-Type': 'application/json' }, h), body: JSON.stringify(corps) }))
      .then(r => (r.ok && !/json/.test(r.headers.get('Content-Type') || '') ? r.blob().then(b => {
        const u = URL.createObjectURL(b);
        window.DashDoc.telecharger(u, window.DashDoc._nomDe(r, 'Factures', b.type).replace(/\.pdf$/, '.zip'));
        setTimeout(() => URL.revokeObjectURL(u), 60000);
        st.msg = { texte: `${ids.length} ${pl(ids.length, 'facture téléchargée', 'factures téléchargées')} en ZIP (le fichier de TF Buddy).` };
      }) : C.json(r).then(() => { throw new Error('TF Buddy ne rend pas le ZIP.'); })))
      .catch(e => { st.msg = { err: e.message || 'Le ZIP ne se télécharge pas.' }; })
      .finally(() => { st.zipBusy = false; rendre(); });
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id != null ? +a.dataset.id : null, v = a.dataset.v, m = st.mo;
    if (act === 'fermer-fond') { if (ev.target === a && !(m && m.busy)) { st.mo = null; rendre(); } return; }
    if (a.tagName === 'LABEL' || a.tagName === 'INPUT') { return; }
    ev.preventDefault();
    const type = typeDe(st.onglet), at = st.att[type];
    switch (act) {
      case 'fermer': if (!(m && m.busy)) { st.mo = null; rendre(); } break;
      case 'relire': st.D = {}; st.err = {}; rendre(); charger(true); break;
      case 'tfb-connecter': C.connecter(() => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); break;
      case 'onglet': allerOnglet(v); break;
      case 'lang': st.lang = v; rendre(); break;
      case 'zip': telechargerZip(); break;
      case 'aller-emises': { const f = st.msg && st.msg.date; st.pType = 'mois'; st.mois = (f || AUJ()).slice(0, 7); st.filtre = 'tous'; st.ouvert = st.msg && st.msg.pdf; allerOnglet('emises', true); break; }
      // À facturer, Paiements différés.
      // (05/12/2026, audit complet, part 4, B1) Un client déjà ouvert : `lire` rend sa lecture gardée sans apresLecture ; ses
      // tickets se recochent ici, et sa date, son délai et sa remise personnelle reviennent, comme au premier choix.
      case 'client': if (String(at.client) !== String(id)) { at.client = id; at.coches = null; at.conf = false; st.msg = null; const k = 'tk|' + type + '|' + id; if (st.D[k]) { apresLecture(k, st.D[k]); } rendre(); R.tickets(type, id); } break;
      case 'etablir': {
        const D = st.D['tk|' + type + '|' + at.client]; if (!D || !D.ok) { break; }
        const tickets = D.tickets.filter(t => at.coches[t.id]).map(t => t.id);
        const corps = { type, client: at.client, tickets, date: at.date, confirmeMois: at.conf ? 1 : 0 };
        if (type === 'differe') { corps.delai = +at.delai || 14; corps.remisePerso = at.remise ? 1 : 0; }
        const date = at.date;
        ecrire('etablir', corps, d => `Facture ${d.facture && d.facture.numero ? d.facture.numero + ' ' : ''}établie pour ${d.client} : ${fE(d.montant)}${type === 'differe' && corps.remisePerso ? ' avant la remise personnelle' : ''}.`, d => {
          if (d.incertain) { at.coches = null; oublier(/^(att|tk|em)\|/); R.compte(true); charger(true); return; }
          st.msg.pdf = d.facture && d.facture.id; st.msg.date = date;
          at.coches = null; at.conf = false; oublier(/^(att|tk|em)\|/); R.compte(true); charger(true);
          // Le PDF s'ouvre tout de suite (04/12/2026), comme au panel.
          if (d.facture && d.facture.id) { pdf({ type: 'facture', id: d.facture.id }); }
        });
        break;
      }
      // Émises.
      case 'ptype': st.pType = v; st.ouvert = null; rendre(); R.emises(periode()); break;
      case 'filtre': st.filtre = v; rendre(); break;
      case 'fdet': st.ouvert = st.ouvert === id ? null : id; rendre(); if (st.ouvert) { R.facture(id); R.peppol(''); } break;
      case 'fpdf': pdf({ type: 'facture', id }); break;
      case 'npdf': pdf({ type: 'correction', id, facture: a.dataset.f }); break;
      case 'fpayer': { const f = factureDe(id) || {}; st.mo = { type: 'payer', id, numero: f.numero || '', client: (f.client || {}).nom || '', montant: f.montant, date: AUJ(), min: f.date || '' }; rendre(); break; }
      case 'payer-ok': ecrire('payee', { id: m.id, date: m.date }, d => `Facture ${d.numero} payée le ${fDA(d.date)}.`, () => factureChange(m.id)); break;
      case 'femail': ecrire('email', { id }, d => `Facture ${d.numero} envoyée par e-mail au client.`, () => factureChange(id)); break;
      case 'fpeppol': { const [t, ap] = peppolFait('Facture', id); ecrire('peppol', { id }, t, ap).then(() => { if (st.msg && st.msg.err) { factureChange(id); } }); break; }
      // Renvoyer un document déjà remis : une confirmation, puis `confirme: true` (le serveur l'exige).
      case 'prenvoi': st.mo = { type: 'prenvoi', id, cor: a.dataset.c ? +a.dataset.c : null, numero: a.dataset.n || '', recu: false }; rendre(); break;
      case 'prenvoi-ok': {
        if (!m || !m.recu) { break; }
        const [t, ap] = peppolFait(m.cor ? 'Note de crédit' : 'Facture', m.id);
        ecrire('peppol', Object.assign({ id: m.id, confirme: true }, m.cor ? { correction: m.cor } : {}), t, ap);
        break;
      }
      case 'npeppol': { const [t, ap] = peppolFait('Note de crédit', +a.dataset.f); ecrire('peppol', { id: +a.dataset.f, correction: id }, t, ap); break; }
      case 'favoir': st.avoir = { id, lignes: {}, ajouts: [], motif: '', ajout: { produit: '' } }; st.msg = null; rendre(); R.avoir(id, true); R.produits(); break;
      case 'avoir-retour': st.avoir = null; rendre(); charger(false); break;
      case 'aq': case 'asup': case 'arem-ligne': {
        const D = st.D['av|' + st.avoir.id], l = D && D.ok ? D.lignes.find(x => x.cle === a.dataset.k) : null;
        if (!l) { break; }
        const c = st.avoir.lignes[l.cle] = st.avoir.lignes[l.cle] || {};
        if (act === 'asup') { c.q = 0; } else if (act === 'arem-ligne') { delete st.avoir.lignes[l.cle]; } else { c.q = Math.max(0, Math.min(l.q, Math.round(avLigne(l).q + +v))); }
        rendre(); break;
      }
      case 'xajout': {
        const P = st.D.produits, p = P && P.ok ? P.produits.find(x => String(x.id) === String(st.avoir.ajout.produit)) : null;
        if (p) { st.avoir.ajouts.push({ produit: p.id, nom: p.nom, pu: p.pu, q: 1 }); st.avoir.ajout.produit = ''; rendre(); }
        break;
      }
      case 'xsup': st.avoir.ajouts.splice(+a.dataset.k, 1); rendre(); break;
      case 'avoir-ok': {
        const av = st.avoir, L = {};
        Object.keys(av.lignes).forEach(k => { const c = av.lignes[k]; L[k] = Object.assign({}, c.q != null ? { q: c.q } : {}, c.pu != null ? { pu: c.pu } : {}, c.remise != null ? { remise: c.remise } : {}); });
        ecrire('avoir', { id: av.id, motif: av.motif.trim(), lignes: L, ajouts: av.ajouts.map(x => ({ produit: x.produit, q: x.q, pu: x.pu })) }, d => `Note de crédit établie sur la facture ${d.numero} : − ${fE(d.montant)}.`, d => {
          st.ouvert = av.id; st.avoir = null; factureChange(av.id);
          // Son PDF s'ouvre tout de suite, comme après Établir ; sans son id, celui de la facture (comme le panel).
          if (d && !d.incertain) { pdf(d.note ? { type: 'correction', id: d.note, facture: av.id } : { type: 'facture', id: av.id }); }
        });
        break;
      }
      // Le destinataire, la référence (04/12/2026).
      case 'dest': { const g = (st.D['fa|' + id] || {}).facture; if (g) { const d = g.destinataire || {}; st.mo = { type: 'dest', id, numero: g.numero, nom: d.nom || g.client.nom, adresse1: d.adresse1, adresse2: d.adresse2, tva: d.tva }; rendre(); } break; }
      case 'dest-vies': {
        if (!String(m.tva || '').trim()) { m.vies = { err: 'Saisissez un numéro de TVA.' }; rendre(); break; }
        m.vies = { busy: true, texte: 'Vérification…' }; rendre();
        posterAilleurs('/dashboard/clients/tva', { tva: m.tva }).then(d => {
          if (st.mo !== m) { return; }
          const so = d.societe || {};
          if (!d.trouve) { m.vies = { err: 'Ce numéro n’est pas connu de VIES.' }; } else {
            if (so.company_name) { m.nom = so.company_name; }
            const rue = [so.street, so.street_number].filter(Boolean).join(' '), ville = [so.zip, so.city].filter(Boolean).join(' ');
            if (rue) { m.adresse1 = rue; } if (ville) { m.adresse2 = ville; } m.tva = d.tva || m.tva;
            m.vies = { texte: `Trouvée (${d.source === 'vies' ? 'VIES' : 'TF Buddy'}) : ${[so.company_name, rue, ville].filter(Boolean).join(', ')}.` };
          }
          rendre();
        }).catch(e => { if (st.mo === m) { m.vies = { err: e.message }; rendre(); } });
        break;
      }
      case 'dest-ok': ecrire('destinataire', { id: m.id, nom: m.nom, adresse1: m.adresse1 || '', adresse2: m.adresse2 || '', tva: m.tva || '' }, d => `Facture ${d.numero} : destinataire corrigé.`, () => factureChange(m.id)); break;
      case 'ref': { const g = (st.D['fa|' + id] || {}).facture; if (g) { st.mo = { type: 'ref', id, numero: g.numero, valeur: g.reference || '' }; rendre(); } break; }
      case 'ref-ok': ecrire('reference', { id: m.id, reference: m.valeur || '' }, d => `Facture ${d.numero} : ${d.reference ? 'référence « ' + d.reference + ' »' : 'référence retirée'}.`, () => factureChange(m.id)); break;
      // Un ticket : son bon de commande, sa remarque, ses remises (04/12/2026).
      case 'tkbon': case 'tkrem': {
        const f = a.dataset.f ? +a.dataset.f : null;
        const t = f ? ((st.D['fa|' + f] || {}).tickets || []).find(x => x.id === id) : ticketEnAttente(id);
        if (!t) { break; }
        const bon = act === 'tkbon';
        st.mo = { type: 'tk', champ: bon ? 'bon' : 'remarque', ticket: id, cle: t.cle, valeur: (bon ? t.po : t.remarque) || '', facture: f, client: f ? null : at.client, typeT: type }; rendre();
        break;
      }
      case 'tk-ok': {
        const corps = Object.assign({ ticket: m.ticket, champ: m.champ, valeur: m.valeur || '' }, m.facture ? { facture: m.facture } : { client: m.client, type: m.typeT });
        ecrire('ticket', corps, d => `Ticket ${m.cle || m.ticket} : ${m.champ === 'bon' ? 'bon de commande' : 'remarque'} ${d.valeur ? '« ' + d.valeur + ' »' : 'retiré' + (m.champ === 'bon' ? '' : 'e')}.`, () => {
          if (m.facture) { factureChange(m.facture); } else { const a2 = st.att[m.typeT]; a2.coches = null; delete st.D['tk|' + m.typeT + '|' + m.client]; R.tickets(m.typeT, m.client, true); }
        });
        break;
      }
      case 'tkremise': { const t = ticketEnAttente(id); if (t) { st.mo = { type: 'tkremise', ticket: id, cle: t.cle, client: at.client, produits: t.produits || [], remises: {} }; rendre(); } break; }
      case 'tkremise-ok': ecrire('ticket-remise', { client: m.client, ticket: m.ticket, remises: m.remises }, d => `Ticket ${m.cle || m.ticket} : remise de ${d.n} ${pl(d.n, 'produit', 'produits')} changée.`, () => { delete st.D['tk|differe|' + m.client]; R.tickets('differe', m.client, true); }); break;
      // Peppol : l'inscription du magasin, la fiche d'une entreprise (Clients › Entreprises B2B).
      case 'pinscrire': st.mo = { type: 'pinscrire' }; rendre(); break;
      case 'pinscrire-ok': ecrire('peppol-inscrire', {}, d => `Le magasin est inscrit sur Peppol${d.magasinPeppol && d.magasinPeppol.participants.length ? ' (' + d.magasinPeppol.participants.map(p => p.identifiant).join(', ') + ')' : ''}.`, () => { oublier(/^pp\|/); charger(true); }); break;
      // L'intention de Clients (branche Clients) : Entreprises B2B, la fiche, puis « Données de base » (Peppol, adresse).
      case 'fiche': if (st.aller && id) { st.aller('clients', { client: { id, entreprise: true, completer: true } }); } break;
      // Les entreprises aux impayés, les factures d'un client.
      case 'impayes': st.emVue = 'impayes'; st.ouvert = null; st.msg = null; rendre(); R.impClients(); break;
      case 'impayes-retour': st.emVue = 'factures'; st.msg = null; rendre(); charger(false); break;
      case 'ic-voir': st.rp.msg = null; st.rp.edit = null; st.client = { id, nom: a.dataset.nom || 'client n° ' + id }; st.cVue = 'apayer'; st.ouvert = null; st.msg = null; rendre(); charger(false); break;
      case 'ic-relancer': ouvrirRelance(id, a.dataset.nom || 'client n° ' + id, null, false); break;
      case 'cvue': st.cVue = v; st.ouvert = null; rendre(); charger(false); break;
      case 'relancer': { const f = factureDe(id) || {}; const cl = (f.client || {}).id; if (cl) { ouvrirRelance(cl, f.client.nom, id, f.retard); } break; }
      case 'relancer-client': if (st.client) { ouvrirRelance(st.client.id, st.client.nom, null, false); } break;
      case 'tva-voir': st.rp.msg = null; st.rp.edit = null; st.client = { id, nom: a.dataset.nom || 'client n° ' + id }; st.cVue = 'toutes'; st.ouvert = null; st.msg = null; rendre(); charger(false); break;
      case 'client-retour': st.rp.msg = null; st.rp.edit = null; st.client = null; st.cVue = 'apayer'; st.ouvert = null; st.msg = null; rendre(); charger(false); break;
      case 'ton': m.ton = v; rendre(); break;
      // Le Directeur financier (09/12/2026) : Réglages, envoyer, modifier, écarter, appelé, suspendre, lever.
      case 'rp-boite': if (st.aller) { st.aller('boite'); } break;
      case 'rp-reg': if (st.rp.d) { st.mo = { type: 'rpreg', mode: st.rp.d.mode }; rendre(); } break;
      case 'rp-reg-ok': if (m && m.type === 'rpreg') { rpMode(+m.mode); } break;
      case 'rp-modifier': {
        const F = st.client ? st.rp.fil[st.client.id] : null, ids = a.dataset.ids || '', T = {};
        ((F && F.attend) || []).forEach(p => { if (ids.split(',').includes(String(p.id))) { T[p.id] = { objet: p.objet || '', texte: p.texte || '' }; } });
        st.rp.edit = { ids, textes: T }; st.rp.msg = null; rendre();
        const prem = st.el.querySelector('[data-champ="rpTxt"]'); if (prem) { prem.focus(); }
        break;
      }
      case 'rp-edit-annuler': st.rp.edit = null; rendre(); break;
      case 'rp-envoyer': {
        if (!st.client) { break; }
        const ids = (a.dataset.ids || '').split(',').map(Number).filter(Boolean), ed = st.rp.edit && st.rp.edit.ids === a.dataset.ids ? st.rp.edit : null;
        rpGeste(st.client.id, Object.assign({ action: 'envoyer', ids }, ed ? { textes: ed.textes } : {}), ids.length > 1 ? 'Rappel envoyé par e-mail et par SMS.' : 'Rappel envoyé.');
        break;
      }
      case 'rp-ecarter': if (st.client) { rpGeste(st.client.id, { action: 'ecarter', ids: (a.dataset.ids || '').split(',').map(Number) }, 'Rappel écarté : le suivant viendra à son jour.'); } break;
      case 'rp-appele': if (st.client) { rpGeste(st.client.id, { action: 'appele', ids: [id || +(a.dataset.ids || 0)] }, 'Noté : le client a été appelé.'); } break;
      case 'rp-suspendre': if (st.client) { st.mo = { type: 'rpsusp', nom: st.client.nom, raison: 'paiement', facture: 0, jusquau: ymd(new Date(Date.now() + 7 * 86400000)) }; rendre(); } break;
      case 'rp-raison': if (m && m.type === 'rpsusp') { m.raison = v; rendre(); } break;
      case 'rp-susp-ok': if (m && m.type === 'rpsusp' && st.client) {
        rpGeste(st.client.id, Object.assign({ action: 'suspendre', client: st.client.id, raison: m.raison, facture: +m.facture || 0 }, m.raison === 'paiement' ? { jusquau: m.jusquau } : {}),
          (+m.facture ? 'Facture' : 'Entreprise') + ' suspendue : ' + (m.raison === 'paiement' ? 'paiement annoncé, jusqu’au ' + fDA(m.jusquau) : 'litige') + '.');
      } break;
      case 'rp-lever': if (st.client) { rpGeste(st.client.id, { action: 'lever', client: st.client.id, facture: +(a.dataset.f || 0) }, 'Suspension levée : les rappels reprennent à leur jour.'); } break;
      case 'relance-ok': ecrire('relance', { client: m.client, ton: m.ton, factures: Object.keys(m.choix).filter(k => m.choix[k]).map(Number) }, d => `Relance ${d.ton} envoyée à ${m.nom} (${d.n} ${pl(d.n, 'facture', 'factures')}).`); break;
      // Documents, Peppol.
      case 'recap': pdf({ type: 'recap', periode: st.dMois }); break;
      case 'pfiltre': st.pFiltre = v; rendre(); break;
      case 'ptout': { const D = st.D['em|' + st.pAnnee]; if (D && D.ok) { st.mo = { type: 'ptout', n: peppolLu(D).envoyables.length }; rendre(); } break; }
      case 'ptout-ok': { const D = st.D['em|' + st.pAnnee]; if (D && D.ok) { envoyerTout(peppolLu(D).envoyables); } break; }
    }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ, m = st.mo, change = ev.type === 'change';
    // La recherche se rend à la frappe ; son « change » (au départ du champ, pendant que le rendu le remplace) est ignoré.
    if (t.id === 'fac-q') { if (!change && st.q !== t.value) { st.q = t.value; const tv = tvaForme(st.q); if (tv) { R.parTva(tv); } rendre(); } return; }
    if (!c) { return; }
    const val = t.value, type = typeDe(st.onglet), at = st.att[type];
    switch (c) {
      case 'zcoche': if (change) { zipMettre([+t.dataset.id], t.checked); rendre(); } break;
      case 'ztous': if (change) { zipMettre(listeMontree().map(f => f.id), t.checked); rendre(); } break;
      case 'coche': if (change) { at.coches = at.coches || {}; if (t.checked) { at.coches[t.dataset.id] = true; } else { delete at.coches[t.dataset.id]; } at.conf = false; rendre(); } break;
      case 'tous': if (change) {
        const D = st.D['tk|' + type + '|' + at.client]; if (!D || !D.ok) { break; }
        at.coches = {};
        if (t.checked) { const po = type === 'differe' ? ((D.tickets.find(x => !x.webshop && x.po) || {}).po || null) : null; D.tickets.forEach(x => { if (!x.webshop && (type !== 'differe' || (x.po || null) === po)) { at.coches[x.id] = true; } }); }
        at.conf = false; rendre();
      } break;
      case 'date': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val) && val <= AUJ()) { at.date = val; at.conf = false; rendre(); } break;
      case 'conf': at.conf = t.checked; rendre(); break;
      // (05/12/2026, audit complet, part 4, B10) « 0 » donne 1 (le minimum du champ), pas 14 ; le repli (le délai du client,
      // sinon 14) seulement pour un champ vide. B3 : le rendu attend la fin du geste (rendreApres).
      case 'delai': if (change) { const D = st.D['tk|' + type + '|' + at.client], n = Math.round(+String(val).replace(',', '.')); at.delai = String(val).trim() === '' || !isFinite(n) ? ((D && D.client && +D.client.delai) || 14) : Math.max(1, Math.min(delaiMax(D && D.client), n)); rendreApres(); } break;
      case 'remise': at.remise = t.checked; rendre(); break;
      case 'mois': if (change && /^\d{4}-\d{2}$/.test(val)) { st.mois = val; st.ouvert = null; rendre(); R.emises(periode()); } break;
      case 'annee': if (change) { st.annee = val; st.ouvert = null; rendre(); R.emises(periode()); } break;
      case 'dmois': if (change && /^\d{4}-\d{2}$/.test(val)) { st.dMois = val; rendre(); R.emises(val); } break;
      case 'pannee': if (change) { st.pAnnee = val; rendre(); R.emises(val); } break;
      case 'aq': case 'apu': case 'arem': if (change && val !== '') {
        const D = st.D['av|' + st.avoir.id], l = D && D.ok ? D.lignes.find(x => x.cle === t.dataset.k) : null, n = nb(val);
        if (l && n != null) { const L = st.avoir.lignes[l.cle] = st.avoir.lignes[l.cle] || {}; if (c === 'aq') { L.q = Math.min(l.q, n); } else if (c === 'apu') { L.pu = Math.round(n * 100) / 100; } else { L.remise = Math.round(n * 100) / 100; } }
        rendreApres();   // (05/12/2026, audit complet, part 4, B3)
      } break;
      case 'xpu': case 'xq': if (change) { const x = st.avoir.ajouts[+t.dataset.k], n = nb(val); if (x && n != null && (c === 'xpu' || n > 0)) { x[c === 'xpu' ? 'pu' : 'q'] = c === 'xpu' ? Math.round(n * 100) / 100 : n; } rendreApres(); } break;
      case 'xprod': st.avoir.ajout.produit = val; rendre(); break;
      case 'moNom': { const avant = String(m.nom || '').trim() !== ''; m.nom = val; if (avant !== (val.trim() !== '')) { rendre(); } break; }
      case 'moA1': m.adresse1 = val; break;
      case 'moA2': m.adresse2 = val; break;
      case 'moTva': m.tva = val; break;
      case 'moVal': m.valeur = val; break;
      case 'moRem': { const n = nb(val), avant = Object.keys(m.remises).length > 0; if (n != null) { m.remises[t.dataset.id] = Math.round(n * 100) / 100; } else { delete m.remises[t.dataset.id]; } if (avant !== Object.keys(m.remises).length > 0) { rendre(); } break; }
      // Un pourcentage sur tout le ticket : la remise de chaque produit, arrondie au cent (comme applyBulkDiscount du panel).
      case 'moPct': {
        m.pct = val; const n = nb(val);
        if (n == null || n <= 0 || n > 100) { break; }
        m.produits.forEach(x => { m.remises[x.id] = Math.round(x.pu * x.q * n) / 100; });
        rendre(); break;
      }
      case 'motif': { const avant = st.avoir.motif.trim().length >= 3; st.avoir.motif = val; if (avant !== (val.trim().length >= 3)) { rendre(); } break; }
      case 'moDate': if (/^\d{4}-\d{2}-\d{2}$/.test(val)) { m.date = val; } break;
      case 'moF': m.choix[t.dataset.id] = t.checked; rendre(); break;
      case 'moRecu': m.recu = t.checked; rendre(); break;
      case 'rpMode': if (change) { rpMode(+val); } break;
      case 'rpModeFen': if (change && m && m.type === 'rpreg') { m.mode = +val; rendre(); } break;
      case 'rpObj': case 'rpTxt': { const E = st.rp.edit, k = t.dataset.id; if (E && E.textes[k]) { E.textes[k][c === 'rpObj' ? 'objet' : 'texte'] = val; } break; }
      case 'rpFac': if (change && m && m.type === 'rpsusp') { m.facture = +val; } break;
      case 'rpJusq': if (m && m.type === 'rpsusp' && /^\d{4}-\d{2}-\d{2}$/.test(val)) { m.jusquau = val; } break;
    }
  }

  window.DashFactures = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onCompte = o.onCompte || st.onCompte; st.onOnglet = o.onOnglet || st.onOnglet; st.aller = o.aller || st.aller;
      const neuf = !st.el || st.shop !== String(shop);
      if (neuf) {
        const a = AUJ();
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, mo: null,
          att: { facture: { client: null, coches: null, date: null, conf: false }, differe: { client: null, coches: null, date: null, conf: false, delai: null, remise: true } },
          pType: 'mois', mois: a.slice(0, 7), annee: a.slice(0, 4), filtre: 'tous', q: '', ouvert: null, avoir: null, dMois: moisAvant(a), pAnnee: a.slice(0, 4), pFiltre: 'non', emVue: 'factures', cVue: 'apayer',
          rp: { d: null, err: null, seq: st.rp.seq + 1, fil: {}, filLu: {}, edit: null, occupe: false, msg: null } });
        st.el = document.createElement('div'); st.el.className = 'fac-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie);
        st.el.addEventListener('pointerdown', () => { appui = true; }, true);   // B3
        if (!ecoute && typeof document.addEventListener === 'function') { ecoute = true; document.addEventListener('pointerup', relache, true); document.addEventListener('pointercancel', relache, true); document.addEventListener('keydown', clavier); }
      }
      const L = ONGLETS.map(x => x[0]);
      const onglet = o.intention && L.includes(o.intention.onglet) ? o.intention.onglet : L.includes(o.onglet) ? o.onglet : (L.includes(st.onglet) ? st.onglet : 'afacturer');
      if (onglet !== st.onglet) { st.msg = null; st.mo = null; st.client = null; if (onglet !== 'emises') { st.avoir = null; } }
      st.onglet = onglet;
      // Depuis la fiche d'une entreprise (Clients) : ses impayés, et la relance si elle est demandée (doublon 8).
      const ic = o.intention && o.intention.client;
      if (ic && +ic.id > 0 && onglet === 'emises') {
        st.client = { id: +ic.id, nom: String(ic.nom || 'client n° ' + ic.id) }; st.relancer = !!o.intention.relancer; st.cVue = 'apayer';
        st.avoir = null; st.ouvert = null; st.msg = null; st.mo = null;
      }
      // Depuis le Directeur financier de l'Assistant IA (« factures:emises:impayes », 09/12/2026) : les impayés des entreprises.
      if (o.intention && o.intention.filtre === 'impayes' && onglet === 'emises' && !(ic && +ic.id > 0)) {
        st.emVue = 'impayes'; st.client = null; st.avoir = null; st.ouvert = null; st.msg = null; st.mo = null;
      }
      if (st.onOnglet) { st.onOnglet(onglet); }
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; rendre(); charger(true); } },
    onglets: () => ONGLETS.map(x => x[0]),
    /** Le nombre de clients à facturer (factures et paiements différés). Pour le rail, avant la première visite. */
    compte(shop, apiBase) {
      const api = apiBase || st.api;
      return window.DashTfb.entetes(String(shop), api)
        .then(h => fetch(api + '/dashboard/factures/compte?' + new URLSearchParams({ shop: String(shop) }).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' }))
        .then(r => r.ok ? r.json() : {}).then(d => (d && d.ok ? d.aFacturer : null)).catch(() => null);
    },
  };
})();
