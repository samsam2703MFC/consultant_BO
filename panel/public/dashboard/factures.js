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
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ');
  const fE = n => n == null ? '—' : nf(n, 2) + ' €';
  const fQ = n => nf(n, Number.isInteger(+n) ? 0 : 3);
  const fD = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '—';
  const fDA = s => s ? fD(s) + '/' + String(s).slice(0, 4) : '—';
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const fM = m => /^\d{4}-\d{2}$/.test(m || '') ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : (/^\d{4}$/.test(m || '') ? 'l’année ' + m : '—');
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const AUJ = () => ymd(new Date());
  /** Le mois d'avant (AAAA-MM) : celui dont le comptable attend le récapitulatif. */
  const moisAvant = j => { const d = new Date(j.slice(0, 7) + '-15T12:00:00'); d.setMonth(d.getMonth() - 1); return ymd(d).slice(0, 7); };
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  const norm = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICO_X = 'M18 6L6 18M6 6l12 12';
  const ONGLETS = [['afacturer', 'À facturer'], ['emises', 'Émises'], ['differes', 'Paiements différés'], ['documents', 'Documents'], ['peppol', 'Peppol']];
  const LANGUES = [['fr', 'FR'], ['nl', 'NL'], ['en', 'EN']];

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'afacturer', onCompte: null, onOnglet: null,
    D: {}, err: {}, lit: {}, msg: null, busy: false, mo: null, lang: 'fr',
    att: { facture: { client: null, coches: null, date: null, conf: false }, differe: { client: null, coches: null, date: null, conf: false, delai: null, remise: true } },
    pType: 'mois', mois: null, annee: null, filtre: 'tous', q: '', ouvert: null, avoir: null, client: null, relancer: false,
    dMois: null, pAnnee: null, pFiltre: 'non' };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  const json = r => r.json().catch(() => ({})).then(j => { if (!r.ok) { const e = new Error(j.error || j.texte || ('erreur ' + r.status)); e.code = r.status; e.corps = j; throw e; } return j; });
  const tfb = () => window.DashTfb ? window.DashTfb.entetes(st.shop, st.api) : Promise.resolve({});
  function vuExpire(d) { if (d && d.magasinExpire && window.DashTfb) { window.DashTfb.oublier(st.shop); } return d; }
  const get = (p, prm) => tfb().then(h => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(json).then(vuExpire);
  const post = (action, corps) => tfb().then(h => fetch(st.api + '/dashboard/factures/' + action, { method: 'POST', credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h),
    body: JSON.stringify(Object.assign({ shop: st.shop }, corps || {})) })).then(json).then(vuExpire);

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
  };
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
      return Promise.all([R.impayees(c.id, force).then(D => { if (st.relancer && st.client === c && D && D.ok) { st.relancer = false; ouvrirRelance(c.id, c.nom, null, false); } }), st.ouvert ? R.facture(st.ouvert, force) : null]);
    }
    if (st.onglet === 'emises') { return st.avoir ? R.avoir(st.avoir.id, force) : Promise.all([R.emises(periode(), force), st.ouvert ? R.facture(st.ouvert, force) : null]); }
    if (st.onglet === 'documents') { return R.emises(st.dMois, force); }
    if (st.onglet === 'peppol') { return R.emises(st.pAnnee, force); }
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
      st.msg = { texte: typeof texte === 'function' ? texte(d) : texte };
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
  const attente = t => `<div class="cai-vide card">${esc(t)}</div>`;
  const seg = (act, L, on) => `<div class="seg cai-seg" role="group">${L.map(([k, l]) => `<button type="button" class="${String(k) === String(on) ? 'is-on' : ''}" data-act="${act}" data-v="${esc(k)}">${l}</button>`).join('')}</div>`;
  const magasinConnecte = () => !!(window.DashTfb && window.DashTfb.etat && window.DashTfb.etat(st.shop).connecte);
  const sansMagasin = quoi => magasinConnecte() ? '' : `<p class="cai-aide cai-att">Pour ${quoi}, connectez le compte TF Buddy du magasin : TF Buddy l’inscrit au nom de la personne connectée. <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button></p>`;
  function message() {
    const m = st.msg;
    if (!m) { return ''; }
    const pdfBtn = m.pdf ? ` <button type="button" class="linklike" data-act="fpdf" data-id="${m.pdf}">PDF</button> <button type="button" class="linklike" data-act="aller-emises">voir dans Émises</button>` : '';
    return `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}">${esc(m.err || m.texte)}${pdfBtn}${m.corps && m.corps.refus && window.DashTfb ? ' <button type="button" class="linklike" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>' : ''}</div>`;
  }
  function refus(D, err, quoi) {
    const texte = err || (D && (D.texte || D.motif)) || ('TF Buddy ne donne pas ' + quoi + '.');
    const connecter = ((D && D.refus) || err) && window.DashTfb ? `<button type="button" class="btn btn--primary" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>` : '';
    return `<section class="card cai-refus"><p>${esc(texte)}</p><div class="cai-acts">${connecter}<button type="button" class="btn" data-act="relire">Relire</button></div>
      <p class="cai-aide">Les factures s’établissent, se paient et s’envoient avec le compte TF Buddy du magasin (téléphone, PIN, code SMS), comme la Caisse et Achats.</p></section>`;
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
  const etatPaiement = f => f.payee ? `<span class="cai-ok">payée${f.payeeLe ? ' le ' + fD(f.payeeLe) : ''}</span>` : f.retard ? '<span class="cai-ko">en retard</span>' : '<span class="cai-att">à payer</span>';
  const etatPeppol = (p, err) => p === 'envoyee' ? '<span class="cai-ok">envoyée</span>' : p === 'erreur' ? `<span class="cai-ko">refusée</span>${err ? `<span class="sub cai-ko">${esc(err)}</span>` : ''}` : p === 'non' ? '<span class="cai-faible">pas envoyée</span>' : '<span class="cai-faible">—</span>';

  /* ── À facturer et Paiements différés ───────────────────────────────────────────────────────────────────────── */
  function pageAttente() {
    const type = typeDe(st.onglet), diff = type === 'differe', a = st.att[type];
    const [D, vide] = pret('att|' + type, diff ? 'les paiements différés' : 'les clients à facturer');
    if (!D) { return tete('') + vide; }
    const S = D.resume;
    if (!D.clients.length) {
      return tete('') + resume(diff ? 'Aucun paiement différé à facturer : les tickets non payés à la caisse par une entreprise apparaissent ici.' : 'Aucun ticket à facturer. Un ticket rattaché à un client avec « Facture requise » (Caisse › Tickets) apparaît ici.');
    }
    const res = resume(`<b>${S.clients} ${pl(S.clients, 'client', 'clients')}</b> · ${S.tickets} ${pl(S.tickets, 'ticket', 'tickets')} · ${fE(S.montant)} ${diff ? 'non payés à la caisse' : 'à facturer'}. Choisissez un client, cochez ses tickets, établissez ${diff ? 'la facture : le client la paie dans son délai' : 'la facture'}.`);
    const lignes = D.clients.map(c => `<tr class="fac-cl${String(c.id) === String(a.client) ? ' cai-ouv' : ''}" data-act="client" data-id="${c.id}"><td>${esc(c.nom)}<span class="sub">${esc([c.tva, c.ville].filter(Boolean).join(' · ') || 'sans TVA')}</span></td>
      <td class="num">${c.tickets == null ? '—' : c.tickets}</td><td class="num">${fE(c.montant)}</td><td>${c.depuis ? fD(c.depuis) : '—'}</td></tr>`).join('');
    const gauche = carte(`<table><thead><tr><th>Client</th><th class="num">Tickets</th><th class="num">Montant</th><th>Depuis</th></tr></thead><tbody>${lignes}</tbody></table>`);
    return tete('') + res + `<div class="fac-2"><div>${gauche}</div><div class="cai-col">${panneauClient(type)}</div></div>`;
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
        <td>${t.webshop ? '<span class="cai-att">demande du webshop : facturée seule</span>' : t.commande ? 'commande' : ''}${t.remarque ? `<span class="sub">${esc(t.remarque)}</span>` : ''}</td></tr>`;
    }).join('');
    const total = pris.reduce((s, t) => s + t.total, 0);
    const date = a.date || AUJ();
    const hors = pris.filter(t => t.jour && t.jour.slice(0, 7) !== date.slice(0, 7));
    const tete2 = `<div class="cai-barre fac-tete"><span class="cai-titre2">${esc(c.nom)}</span><span class="cai-aide">${esc([c.tva, c.ville].filter(Boolean).join(' · '))}${diff ? ` · délai du client : ${c.delai ? c.delai + ' jours' : 'non fixé (14 jours)'}${c.remisePerso ? ' · remise personnelle ' + nf(c.remisePerso, 1) + ' %' : ''}` : ''}${c.peppol ? ' · reçoit par Peppol' : ''}</span></div>`;
    const table = carte(`<table><thead><tr><th class="fac-c"><input type="checkbox" data-champ="tous"${tous ? ' checked' : ''} aria-label="Tout cocher"></th><th>Ticket</th><th class="num">Montant</th>${diff ? '<th>Bon de commande</th>' : ''}<th></th></tr></thead><tbody>${lignes}</tbody></table>`);
    const conf = hors.length ? `<label class="cai-case cai-att fac-conf"><input type="checkbox" data-champ="conf"${a.conf ? ' checked' : ''}> ${hors.length} ${pl(hors.length, 'ticket n’est pas', 'tickets ne sont pas')} de ${esc(fM(date.slice(0, 7)))} : je ${pl(hors.length, 'le', 'les')} mets dans cette facture</label>` : '';
    const pret2 = pris.length > 0 && (!hors.length || a.conf) && magasinConnecte();
    const form = `<section class="card cai-form fac-form">
      <div class="fac-champs"><label class="field cai-champ">Date de la facture <input type="date" class="cai-date" data-champ="date" value="${esc(date)}" max="${AUJ()}"></label>
      ${diff ? `<label class="field cai-champ">Délai de paiement <input type="number" class="cai-date fac-delai" data-champ="delai" min="1" max="120" step="1" value="${esc(a.delai || c.delai || 14)}"> jours</label>
        ${c.remisePerso ? `<label class="cai-case"><input type="checkbox" data-champ="remise"${a.remise ? ' checked' : ''}> Remise personnelle de ${nf(c.remisePerso, 1)} %</label>` : ''}` : ''}</div>
      ${diff && poPris ? `<p class="cai-aide">Bon de commande ${esc(poPris)} : il figure sur la facture ; les tickets d’un autre bon se facturent à part.</p>` : ''}
      ${conf}
      <div class="cai-fin cai-sous"><span class="cai-aide"><b>${pris.length} ${pl(pris.length, 'ticket', 'tickets')}</b> · ${fE(total)}${diff && a.remise && c.remisePerso ? ' avant la remise personnelle' : ''}${diff ? ` · à payer le ${fDA(plusJours(date, +(a.delai || c.delai || 14)))}` : ''}</span>
      <button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="etablir"${pret2 && !st.busy ? '' : ' disabled'}>${diff ? 'Établir la facture différée' : 'Établir la facture'}</button></div>
      ${sansMagasin('établir une facture')}</section>`;
    return tete2 + table + form;
  }
  const plusJours = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() + (n || 0)); return ymd(d); };

  /* ── Émises ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  const FILTRES = [['tous', 'Toutes'], ['apayer', 'À payer'], ['retard', 'En retard'], ['payees', 'Payées'], ['differees', 'Différées']];
  const garde = (f, k) => k === 'apayer' ? !f.payee : k === 'retard' ? f.retard : k === 'payees' ? f.payee : k === 'differees' ? f.differee : true;
  const trouve = f => { const q = norm(st.q); return !q || norm(f.numero).includes(q) || norm(f.client.nom).includes(q) || (/^\d+([.,]\d+)?$/.test(q) && Math.abs(f.montant - +q.replace(',', '.')) < 0.005); };
  const annees = () => { const a = +AUJ().slice(0, 4), L = []; for (let y = a; y >= 2024; y--) { L.push(String(y)); } return L; };
  function choixPeriode() {
    return seg('ptype', [['mois', 'Mois'], ['annee', 'Année']], st.pType) + (st.pType === 'annee'
      ? `<select class="input cai-sel" data-champ="annee" aria-label="Année">${annees().map(y => `<option${y === st.annee ? ' selected' : ''}>${y}</option>`).join('')}</select>`
      : `<input type="month" class="cai-date" data-champ="mois" value="${esc(st.mois)}" max="${AUJ().slice(0, 7)}" aria-label="Mois">`);
  }
  /** Échu, à échoir : la phrase des impayés d'un client, la même que sa fiche dans Clients (facImpayesResume). */
  const echuTexte = S => `${S.echu.n ? `<span class="cai-ko">${S.echu.n} ${pl(S.echu.n, 'échue', 'échues')} · ${fE(S.echu.montant)}</span>` : 'rien d’échu'} · ${S.aEchoir.n} à échoir · ${fE(S.aEchoir.montant)}`;
  /** Les impayés d'un client (depuis sa fiche) : la lecture de la relance, ses factures, « Relancer le client… ». */
  function pageClient() {
    const c = st.client;
    const barre = `<div class="cai-barre"><button type="button" class="linklike cai-retour" data-act="client-retour">‹ Toutes les factures</button><span class="cai-titre2">${esc(c.nom)}</span><span class="cai-aide">les factures à payer</span></div>`;
    const [D, vide] = pret('imp|' + c.id, 'les factures non payées de ce client');
    if (!D) { return tete('') + barre + vide; }
    const S = D.resume;
    if (!S.n) { return tete('') + `<div class="fac-client">${barre}${resume('Aucune facture à payer pour ce client.')}</div>`; }
    const res = resume(`<b>${S.n} ${pl(S.n, 'facture', 'factures')} à payer</b> · ${fE(S.montant)} : ${echuTexte(S)}.`);
    const outils = `<div class="fac-filtres"><button type="button" class="btn btn--sm" data-act="relancer-client"${st.busy ? ' disabled' : ''}>Relancer le client…</button><span class="cai-sp"></span>${langues()}</div>`;
    return tete('') + `<div class="fac-client">${barre}${res}${outils}${carte(`<table><thead><tr><th>N°</th><th>Client</th><th>Date</th><th>Échéance</th><th class="num">Montant TTC</th><th>Paiement</th><th>Peppol</th><th></th></tr></thead><tbody>${D.factures.map(f => ligneFacture(f)).join('')}</tbody></table>`)}</div>`;
  }
  function pageEmises() {
    if (st.avoir) { return pageAvoir(); }
    if (st.client) { return pageClient(); }
    const outils = choixPeriode() + `<input class="input cai-q" type="search" id="fac-q" placeholder="N°, client ou montant" value="${esc(st.q)}" aria-label="Rechercher une facture">`;
    const [D, vide] = pret('em|' + periode(), 'les factures');
    if (!D) { return tete(outils) + vide; }
    const F = D.factures, S = D.resume;
    const cpt = { tous: S.n, apayer: S.aPayer, retard: S.enRetard, payees: S.payees, differees: S.differees };
    const V = F.filter(f => garde(f, st.filtre) && trouve(f));
    const res = S.n ? resume(`<b>${S.n} ${pl(S.n, 'facture', 'factures')}</b> en ${esc(fM(D.periode))} · ${fE(S.total)}${S.aPayer ? ` · <span class="cai-att">${S.aPayer} à payer (${fE(S.montantAPayer)})</span>` : ' · toutes payées'}${S.enRetard ? `, <span class="cai-ko">dont ${S.enRetard} en retard (${fE(S.montantEnRetard)})</span>` : ''}${S.peppolErreur ? ` · <span class="cai-ko">${S.peppolErreur} refusée${S.peppolErreur > 1 ? 's' : ''} par Peppol</span>` : ''}.`)
      : resume(`Aucune facture en ${esc(fM(D.periode))}.`);
    const filtres = S.n ? `<div class="fac-filtres">${seg('filtre', FILTRES.filter(([k]) => k === 'tous' || k === st.filtre || cpt[k] > 0).map(([k, l]) => [k, l + ' ' + cpt[k]]), st.filtre)}<span class="cai-sp"></span>${langues()}</div>` : '';
    if (!S.n) { return tete(outils) + res; }
    const lignes = V.map(f => ligneFacture(f)).join('') || `<tr><td colspan="8" class="cai-plus">Aucune facture ne correspond.</td></tr>`;
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>N°</th><th>Client</th><th>Date</th><th>Échéance</th><th class="num">Montant TTC</th><th>Paiement</th><th>Peppol</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`);
  }
  function ligneFacture(f) {
    const o = st.ouvert === f.id;
    const l = `<tr class="${o ? 'cai-ouv' : ''}"><td>${esc(f.numero)}${f.differee ? '<span class="sub">paiement différé</span>' : ''}</td><td>${esc(f.client.nom)}${f.client.tva ? `<span class="sub">${esc(f.client.tva)}</span>` : ''}</td>
      <td>${fD(f.date)}</td><td class="${f.retard ? 'cai-ko' : ''}">${fD(f.echeance)}</td><td class="num">${fE(f.montant)}${Math.abs(f.montant - f.avant) > 0.004 ? `<span class="sub cai-bleu">avant note : ${fE(f.avant)}</span>` : ''}</td>
      <td>${etatPaiement(f)}</td><td>${f.b2b ? etatPeppol(f.peppol, null) : '<span class="cai-faible">—</span>'}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="fdet" data-id="${f.id}">${o ? 'fermer' : 'détail'}</button><button type="button" class="linklike" data-act="fpdf" data-id="${f.id}">PDF</button></td></tr>`;
    return l + (o ? `<tr class="cai-det"><td colspan="8">${detailFacture(f)}</td></tr>` : '');
  }
  function detailFacture(f) {
    const [D, vide] = pret('fa|' + f.id, 'le détail de la facture');
    if (!D) { return vide; }
    const g = D.facture;
    const lignes = D.lignes.map(l => `<tr><td>${esc(l.nom)}</td><td class="num">${fE(l.pu)}</td><td class="num">${l.avant != null && Math.abs(l.avant - l.q) > 1e-9 ? `<span class="cai-faible">${fQ(l.avant)} →</span> ` : ''}${fQ(l.q)}</td><td class="num">${l.tva} %</td><td class="num">${fE(l.total)}</td></tr>`).join('');
    const tk = D.tickets.length ? `<p class="cai-aide">${D.tickets.length} ${pl(D.tickets.length, 'ticket', 'tickets')} : ${D.tickets.map(t => `${fD(t.jour)} ${esc(t.h)} (${fE(t.total)})`).join(', ')}.</p>` : '';
    const notes = g.corrections.length ? `<table class="cai-mini fac-notes"><thead><tr><th>Note de crédit</th><th>Date</th><th class="num">Montant</th><th>Peppol</th><th></th></tr></thead><tbody>${g.corrections.map(c => `<tr><td>${esc(c.numero)}</td><td>${fD(c.date)}</td><td class="num cai-bleu">${fE(c.montant)}</td><td>${g.b2b ? etatPeppol(c.peppol) : '—'}</td>
      <td class="num"><button type="button" class="linklike" data-act="npdf" data-id="${c.id}" data-f="${g.id}">PDF</button>${g.b2b && c.peppol !== 'envoyee' ? ` <button type="button" class="linklike" data-act="npeppol" data-id="${c.id}" data-f="${g.id}">envoyer par Peppol</button>` : ''}</td></tr>`).join('')}</tbody></table>` : '';
    const infos = [g.ht != null ? 'HT ' + fE(g.ht) + ' · TVA ' + fE(g.tva) : '', g.reference ? esc(g.reference) : '', g.emailLe ? 'envoyée par e-mail le ' + fD(g.emailLe) : '', g.peppolErreur ? `<span class="cai-ko">Peppol : ${esc(g.peppolErreur)}</span>` : ''].filter(Boolean).join(' · ');
    const btn = (act, lib, cls) => `<button type="button" class="btn btn--sm ${cls || ''}" data-act="${act}" data-id="${g.id}"${st.busy ? ' disabled' : ''}>${lib}</button>`;
    return `<table class="cai-mini"><thead><tr><th>Produit</th><th class="num">Prix TTC</th><th class="num">Qté</th><th class="num">TVA</th><th class="num">Total</th></tr></thead><tbody>${lignes}</tbody></table>${notes}
      <div class="cai-fin cai-sous"><span class="cai-aide">${infos}</span>${tk}</div>
      <div class="cai-fin cai-sous"><span class="cai-btns">${!g.payee ? btn('relancer', 'Relancer le client', 'btn--ghost') : ''}${btn('femail', g.emailLe ? 'Renvoyer par e-mail' : 'Envoyer par e-mail', 'btn--ghost')}${g.b2b && g.peppol !== 'envoyee' ? btn('fpeppol', 'Envoyer par Peppol', 'btn--ghost') : ''}
      ${btn('favoir', 'Note de crédit', 'btn--ghost')}${!g.payee ? btn('fpayer', 'Marquer payée', 'btn--primary') : ''}</span></div>${sansMagasin('payer, envoyer ou corriger une facture')}`;
  }

  /* ── La note de crédit ──────────────────────────────────────────────────────────────────────────────────────── */
  function pageAvoir() {
    const a = st.avoir;
    const retour = `<button type="button" class="linklike cai-retour" data-act="avoir-retour">‹ Factures</button>`;
    const [D, vide] = pret('av|' + a.id, 'les lignes de la facture');
    if (!D) { return tete('') + vide; }
    const f = D.facture;
    const q = l => a.lignes[l.cle] != null ? a.lignes[l.cle] : l.q;
    let retire = 0;
    const lignes = D.lignes.map(l => {
      const nq = q(l), rem = l.q > 0 ? l.remise * nq / l.q : 0, nt = Math.round((l.pu * nq - rem) * 100) / 100;
      retire += l.total - nt;
      return `<tr><td>${esc(l.nom)}</td><td class="num">${fE(l.pu)}</td><td class="num">${fQ(l.q)}</td>
        <td class="num"><span class="cai-qte"><button type="button" data-act="aq" data-k="${esc(l.cle)}" data-v="-1" aria-label="Un de moins"${nq <= 0 ? ' disabled' : ''}>−</button><input type="number" min="0" max="${l.q}" step="1" value="${fQ(nq).replace(',', '.')}" data-champ="aq" data-k="${esc(l.cle)}" aria-label="Quantité gardée"><button type="button" data-act="aq" data-k="${esc(l.cle)}" data-v="1" aria-label="Un de plus"${nq >= l.q ? ' disabled' : ''}>+</button></span></td>
        <td class="num ${nt < l.total ? 'cai-bleu' : ''}">${nt < l.total ? '− ' + fE(l.total - nt) : '—'}</td></tr>`;
    }).join('');
    retire = Math.round(retire * 100) / 100;
    const pret2 = retire > 0 && a.motif.trim().length >= 3 && magasinConnecte();
    return tete('') + `<div class="cai-barre">${retour}<span class="cai-titre2">Note de crédit sur la facture ${esc(f.numero)}</span><span class="cai-aide">${esc(f.client.nom)} · ${fDA(f.date)} · ${fE(f.montant)}</span></div>`
      + carte(`<table><thead><tr><th>Produit</th><th class="num">Prix TTC</th><th class="num">Facturé</th><th class="num">Garder</th><th class="num">Note de crédit</th></tr></thead><tbody>${lignes}
        <tr class="cai-tot"><td colspan="4">À créditer</td><td class="num">${retire > 0 ? '− ' + fE(retire) : '—'}</td></tr></tbody></table>`)
      + `<div class="cai-2"><section class="card cai-form"><div class="cai-f"><label class="cai-lab" for="fac-motif">Motif <em>obligatoire</em></label><textarea id="fac-motif" class="input cai-txt" data-champ="motif" placeholder="Ce qui est retiré de la facture, et pourquoi">${esc(a.motif)}</textarea></div></section>
        <div class="cai-col"><p class="cai-aide">La note de crédit retire de la facture ce qui n’est pas dû : baissez la quantité gardée, ligne par ligne. Elle a son numéro et son PDF${f.b2b ? ' et s’envoie par Peppol comme la facture' : ''}.</p>${sansMagasin('établir une note de crédit')}</div></div>`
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
    const barre = `<div class="cai-barre"><span class="cai-titre2">Récapitulatif de ${esc(fM(st.dMois))}</span><span class="cai-aide">${tot.n} ${pl(tot.n, 'facture', 'factures')} · ${fE(tot.total)} : le relevé que TF Buddy prépare pour le comptable.</span><span class="cai-sp"></span>${langues()}<button type="button" class="btn btn--sm" data-act="recap"${tot.n ? '' : ' disabled'}>Récapitulatif PDF</button></div>`;
    if (!docs.length) { return tete(outils) + barre + resume(`Aucun document en ${esc(fM(st.dMois))}.`); }
    const lignes = docs.map(d => `<tr><td>${d.t}</td><td>${esc(d.numero)}</td><td>${esc(d.client)}</td><td>${fD(d.date)}</td><td class="num${d.montant < 0 ? ' cai-bleu' : ''}">${fE(d.montant)}</td><td>${d.peppol ? etatPeppol(d.peppol) : '<span class="cai-faible">—</span>'}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="${d.type === 'facture' ? 'fpdf' : 'npdf'}" data-id="${d.id}" data-f="${d.f}">PDF</button></td></tr>`).join('');
    return tete(outils) + barre + carte(`<table><thead><tr><th>Document</th><th>N°</th><th>Client</th><th>Date</th><th class="num">Montant TTC</th><th>Peppol</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`);
  }

  /* ── Peppol ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  function docsPeppol(D) {
    const L = [];
    D.factures.filter(f => f.b2b).forEach(f => {
      L.push({ id: f.id, f: f.id, cor: 0, t: 'facture', numero: f.numero, client: f.client.nom, tva: f.client.tva, date: f.date, montant: f.montant, etat: f.peppol, err: f.peppolErreur });
      f.corrections.forEach(c => L.push({ id: c.id, f: f.id, cor: c.id, t: 'note de crédit', numero: c.numero, client: f.client.nom, tva: f.client.tva, date: c.date, montant: c.montant, etat: c.peppol, err: c.peppolErreur || null }));
    });
    return L.sort((a, b) => (b.date || '').localeCompare(a.date || '') || b.id - a.id);
  }
  function pagePeppol() {
    const outils = `<select class="input cai-sel" data-champ="pannee" aria-label="Année">${annees().map(y => `<option${y === st.pAnnee ? ' selected' : ''}>${y}</option>`).join('')}</select>`;
    const [D, vide] = pret('em|' + st.pAnnee, 'les factures de l’année');
    if (!D) { return tete(outils) + vide; }
    const L = docsPeppol(D);
    const c = { non: L.filter(x => x.etat === 'non').length, erreur: L.filter(x => x.etat === 'erreur').length, envoyee: L.filter(x => x.etat === 'envoyee').length };
    const V = L.filter(x => st.pFiltre === 'tout' || x.etat === st.pFiltre);
    const res = resume(L.length ? `<b>${L.length} ${pl(L.length, 'document', 'documents')}</b> pour des entreprises en ${st.pAnnee} · <span class="cai-ok">${c.envoyee} ${pl(c.envoyee, 'envoyé', 'envoyés')}</span>${c.non ? ` · <span class="cai-att">${c.non} à envoyer</span>` : ''}${c.erreur ? ` · <span class="cai-ko">${c.erreur} ${pl(c.erreur, 'refusé', 'refusés')}</span>` : ''}. Peppol remet la facture électronique directement au logiciel comptable de l’entreprise.`
      : `Aucune facture à une entreprise en ${st.pAnnee}.`);
    if (!L.length) { return tete(outils) + res; }
    const filtres = `<div class="fac-filtres">${seg('pfiltre', [['non', 'À envoyer ' + c.non], ['erreur', 'Refusés ' + c.erreur], ['envoyee', 'Envoyés ' + c.envoyee], ['tout', 'Tous ' + L.length]], st.pFiltre)}<span class="cai-sp"></span>${c.non && st.pFiltre === 'non' ? `<button type="button" class="btn btn--sm btn--primary" data-act="ptout"${st.busy || !magasinConnecte() ? ' disabled' : ''}>Envoyer les ${c.non}</button>` : ''}</div>`;
    const lignes = V.map(x => `<tr><td>${esc(x.numero)}<span class="sub">${x.t}</span></td><td>${esc(x.client)}${x.tva ? `<span class="sub">${esc(x.tva)}</span>` : ''}</td><td>${fD(x.date)}</td><td class="num${x.montant < 0 ? ' cai-bleu' : ''}">${fE(x.montant)}</td><td>${etatPeppol(x.etat, x.err)}</td>
      <td class="cai-act">${x.etat !== 'envoyee' ? `<button type="button" class="linklike" data-act="${x.cor ? 'npeppol' : 'fpeppol'}" data-id="${x.cor || x.f}" data-f="${x.f}"${st.busy ? ' disabled' : ''}>${x.etat === 'erreur' ? 'renvoyer' : 'envoyer'}</button>` : ''}</td></tr>`).join('') || `<tr><td colspan="6" class="cai-plus">Rien ici.</td></tr>`;
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>Document</th><th>Entreprise</th><th>Date</th><th class="num">Montant TTC</th><th>Peppol</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`) + sansMagasin('envoyer par Peppol');
  }

  /* ── Les fenêtres ───────────────────────────────────────────────────────────────────────────────────────────── */
  function fen(titre, corps, actions) {
    const m = st.mo;
    return `<div class="confirm cai-fen" data-act="fermer-fond"><div class="confirm__box card" role="dialog" aria-modal="true" aria-label="${esc(titre)}">
      <div class="cai-fen-tete"><h3>${esc(titre)}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO_X)}</button></div>${corps}
      ${m && m.err ? `<div class="cai-msg cai-ko">${esc(m.err)}${m.corps && m.corps.refus && window.DashTfb ? ' <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button>' : ''}</div>` : ''}<div class="confirm__actions">${actions}</div></div></div>`;
  }
  const pied = (lib, act, ok) => `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn btn--primary${st.mo && st.mo.busy ? ' is-busy' : ''}" data-act="${act}"${ok && !(st.mo && st.mo.busy) ? '' : ' disabled'}>${lib}</button>`;
  function fenCourante() {
    const m = st.mo;
    if (!m) { return ''; }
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
    if (m.type === 'ptout') {
      return fen('Envoyer par Peppol', `<p class="cai-aide">${m.n} ${pl(m.n, 'document part', 'documents partent')} l’un après l’autre vers les entreprises. Un refus (entreprise pas inscrite sur Peppol) est dit sur sa ligne ; les autres partent quand même.</p>`, pied(`Envoyer les ${m.n}`, 'ptout-ok', true));
    }
    return '';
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
  function factureChange(id) { oublier(/^(em|fa|av|imp)\|/); if (id) { delete st.D['fa|' + id]; } charger(true); }
  /** Les documents Peppol à envoyer, l'un après l'autre. */
  function envoyerTout(L) {
    st.busy = true; st.mo = null; rendre();
    let ok = 0, ko = 0;
    const suite = i => i >= L.length ? Promise.resolve() : post('peppol', L[i].cor ? { id: L[i].f, correction: L[i].cor } : { id: L[i].f }).then(() => { ok++; }, () => { ko++; }).then(() => suite(i + 1));
    suite(0).then(() => {
      st.msg = ko ? { err: `${ok} ${pl(ok, 'document envoyé', 'documents envoyés')} par Peppol, ${ko} ${pl(ko, 'refusé', 'refusés')} : la raison est sur la ligne.` } : { texte: `${ok} ${pl(ok, 'document envoyé', 'documents envoyés')} par Peppol.` };
      st.busy = false; factureChange(null);
    });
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
      case 'tfb-connecter': if (window.DashTfb) { window.DashTfb.ouvrir(st.shop, st.api, () => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); } break;
      case 'onglet': allerOnglet(v); break;
      case 'lang': st.lang = v; rendre(); break;
      case 'aller-emises': { const f = st.msg && st.msg.date; st.pType = 'mois'; st.mois = (f || AUJ()).slice(0, 7); st.filtre = 'tous'; st.ouvert = st.msg && st.msg.pdf; allerOnglet('emises', true); break; }
      // À facturer, Paiements différés.
      case 'client': if (String(at.client) !== String(id)) { at.client = id; at.coches = null; at.conf = false; st.msg = null; rendre(); R.tickets(type, id); } break;
      case 'etablir': {
        const D = st.D['tk|' + type + '|' + at.client]; if (!D || !D.ok) { break; }
        const tickets = D.tickets.filter(t => at.coches[t.id]).map(t => t.id);
        const corps = { type, client: at.client, tickets, date: at.date, confirmeMois: at.conf ? 1 : 0 };
        if (type === 'differe') { corps.delai = +at.delai || 14; corps.remisePerso = at.remise ? 1 : 0; }
        const date = at.date;
        ecrire('etablir', corps, d => `Facture ${d.facture && d.facture.numero ? d.facture.numero + ' ' : ''}établie pour ${d.client} : ${fE(d.montant)}${type === 'differe' && corps.remisePerso ? ' avant la remise personnelle' : ''}.`, d => {
          st.msg.pdf = d.facture && d.facture.id; st.msg.date = date;
          at.coches = null; at.conf = false; oublier(/^(att|tk|em)\|/); R.compte(true); charger(true);
        });
        break;
      }
      // Émises.
      case 'ptype': st.pType = v; st.ouvert = null; rendre(); R.emises(periode()); break;
      case 'filtre': st.filtre = v; rendre(); break;
      case 'fdet': st.ouvert = st.ouvert === id ? null : id; rendre(); if (st.ouvert) { R.facture(id); } break;
      case 'fpdf': pdf({ type: 'facture', id }); break;
      case 'npdf': pdf({ type: 'correction', id, facture: a.dataset.f }); break;
      case 'fpayer': { const f = factureDe(id) || {}; st.mo = { type: 'payer', id, numero: f.numero || '', client: (f.client || {}).nom || '', montant: f.montant, date: AUJ(), min: f.date || '' }; rendre(); break; }
      case 'payer-ok': ecrire('payee', { id: m.id, date: m.date }, d => `Facture ${d.numero} payée le ${fDA(d.date)}.`, () => factureChange(m.id)); break;
      case 'femail': ecrire('email', { id }, d => `Facture ${d.numero} envoyée par e-mail au client.`, () => factureChange(id)); break;
      case 'fpeppol': ecrire('peppol', { id }, d => `Facture ${d.numero} envoyée par Peppol.`, () => factureChange(id)).then(() => { if (!st.msg || st.msg.err) { factureChange(id); } }); break;
      case 'npeppol': ecrire('peppol', { id: +a.dataset.f, correction: id }, d => `Note de crédit ${d.numero} envoyée par Peppol.`, () => factureChange(+a.dataset.f)); break;
      case 'favoir': st.avoir = { id, lignes: {}, motif: '' }; st.msg = null; rendre(); R.avoir(id, true); break;
      case 'avoir-retour': st.avoir = null; rendre(); charger(false); break;
      case 'aq': {
        const D = st.D['av|' + st.avoir.id], l = D && D.ok ? D.lignes.find(x => x.cle === a.dataset.k) : null;
        if (l) { const cur = st.avoir.lignes[l.cle] != null ? st.avoir.lignes[l.cle] : l.q; st.avoir.lignes[l.cle] = Math.max(0, Math.min(l.q, Math.round(cur + +v))); rendre(); }
        break;
      }
      case 'avoir-ok': {
        const av = st.avoir;
        ecrire('avoir', { id: av.id, motif: av.motif.trim(), lignes: av.lignes }, d => `Note de crédit établie sur la facture ${d.numero} : − ${fE(d.montant)}.`, () => { st.ouvert = av.id; st.avoir = null; factureChange(av.id); });
        break;
      }
      case 'relancer': { const f = factureDe(id) || {}; const cl = (f.client || {}).id; if (cl) { ouvrirRelance(cl, f.client.nom, id, f.retard); } break; }
      case 'relancer-client': if (st.client) { ouvrirRelance(st.client.id, st.client.nom, null, false); } break;
      case 'client-retour': st.client = null; st.ouvert = null; st.msg = null; rendre(); charger(false); break;
      case 'ton': m.ton = v; rendre(); break;
      case 'relance-ok': ecrire('relance', { client: m.client, ton: m.ton, factures: Object.keys(m.choix).filter(k => m.choix[k]).map(Number) }, d => `Relance ${d.ton} envoyée à ${m.nom} (${d.n} ${pl(d.n, 'facture', 'factures')}).`); break;
      // Documents, Peppol.
      case 'recap': pdf({ type: 'recap', periode: st.dMois }); break;
      case 'pfiltre': st.pFiltre = v; rendre(); break;
      case 'ptout': { const D = st.D['em|' + st.pAnnee]; if (D && D.ok) { st.mo = { type: 'ptout', n: docsPeppol(D).filter(x => x.etat === 'non').length }; rendre(); } break; }
      case 'ptout-ok': { const D = st.D['em|' + st.pAnnee]; if (D && D.ok) { envoyerTout(docsPeppol(D).filter(x => x.etat === 'non')); } break; }
    }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ, m = st.mo, change = ev.type === 'change';
    if (t.id === 'fac-q') { st.q = t.value; rendre(); return; }
    if (!c) { return; }
    const val = t.value, type = typeDe(st.onglet), at = st.att[type];
    switch (c) {
      case 'coche': if (change) { at.coches = at.coches || {}; if (t.checked) { at.coches[t.dataset.id] = true; } else { delete at.coches[t.dataset.id]; } at.conf = false; rendre(); } break;
      case 'tous': if (change) {
        const D = st.D['tk|' + type + '|' + at.client]; if (!D || !D.ok) { break; }
        at.coches = {};
        if (t.checked) { const po = type === 'differe' ? ((D.tickets.find(x => !x.webshop && x.po) || {}).po || null) : null; D.tickets.forEach(x => { if (!x.webshop && (type !== 'differe' || (x.po || null) === po)) { at.coches[x.id] = true; } }); }
        at.conf = false; rendre();
      } break;
      case 'date': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val) && val <= AUJ()) { at.date = val; at.conf = false; rendre(); } break;
      case 'conf': at.conf = t.checked; rendre(); break;
      case 'delai': if (change) { at.delai = Math.max(1, Math.min(120, Math.round(+val) || 14)); rendre(); } break;
      case 'remise': at.remise = t.checked; rendre(); break;
      case 'mois': if (change && /^\d{4}-\d{2}$/.test(val)) { st.mois = val; st.ouvert = null; rendre(); R.emises(periode()); } break;
      case 'annee': if (change) { st.annee = val; st.ouvert = null; rendre(); R.emises(periode()); } break;
      case 'dmois': if (change && /^\d{4}-\d{2}$/.test(val)) { st.dMois = val; rendre(); R.emises(val); } break;
      case 'pannee': if (change) { st.pAnnee = val; rendre(); R.emises(val); } break;
      case 'aq': if (change && val !== '') { const D = st.D['av|' + st.avoir.id], l = D && D.ok ? D.lignes.find(x => x.cle === t.dataset.k) : null; if (l) { st.avoir.lignes[l.cle] = Math.max(0, Math.min(l.q, +val)); rendre(); } } break;
      case 'motif': { const avant = st.avoir.motif.trim().length >= 3; st.avoir.motif = val; if (avant !== (val.trim().length >= 3)) { rendre(); } break; }
      case 'moDate': if (/^\d{4}-\d{2}-\d{2}$/.test(val)) { m.date = val; } break;
      case 'moF': m.choix[t.dataset.id] = t.checked; rendre(); break;
    }
  }

  window.DashFactures = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onCompte = o.onCompte || st.onCompte; st.onOnglet = o.onOnglet || st.onOnglet;
      const neuf = !st.el || st.shop !== String(shop);
      if (neuf) {
        const a = AUJ();
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, mo: null,
          att: { facture: { client: null, coches: null, date: null, conf: false }, differe: { client: null, coches: null, date: null, conf: false, delai: null, remise: true } },
          pType: 'mois', mois: a.slice(0, 7), annee: a.slice(0, 4), filtre: 'tous', q: '', ouvert: null, avoir: null, dMois: moisAvant(a), pAnnee: a.slice(0, 4), pFiltre: 'non' });
        st.el = document.createElement('div'); st.el.className = 'fac-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie);
      }
      const L = ONGLETS.map(x => x[0]);
      const onglet = o.intention && L.includes(o.intention.onglet) ? o.intention.onglet : L.includes(o.onglet) ? o.onglet : (L.includes(st.onglet) ? st.onglet : 'afacturer');
      if (onglet !== st.onglet) { st.msg = null; st.mo = null; st.client = null; if (onglet !== 'emises') { st.avoir = null; } }
      st.onglet = onglet;
      // Depuis la fiche d'une entreprise (Clients) : ses impayés, et la relance si elle est demandée (doublon 8).
      const ic = o.intention && o.intention.client;
      if (ic && +ic.id > 0 && onglet === 'emises') {
        st.client = { id: +ic.id, nom: String(ic.nom || 'client n° ' + ic.id) }; st.relancer = !!o.intention.relancer;
        st.avoir = null; st.ouvert = null; st.msg = null; st.mo = null;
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
      return (window.DashTfb ? window.DashTfb.entetes(String(shop), api) : Promise.resolve({}))
        .then(h => fetch(api + '/dashboard/factures/compte?' + new URLSearchParams({ shop: String(shop) }).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' }))
        .then(r => r.ok ? r.json() : {}).then(d => (d && d.ok ? d.aFacturer : null)).catch(() => null);
    },
  };
})();
