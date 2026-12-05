/* Dashboard magasin › Trésorerie › Redevances (03/12/2026, module 12 du transfert de TF Buddy ; Sam : « fais tout »).
 * La page « Factures de royalties » du panel TF Buddy, en onglet de la Trésorerie (prêté au module de trésorerie comme
 * les Frais) :
 *   - en tête, l'état du compte : à jour (vert), échéance proche (ocre), en retard (bordeaux : TF Buddy peut alors
 *     restreindre le panel), et le total de l'année ;
 *   - la liste des factures (période, émise, échéance, montant TTC, statut, paiement), filtrée par statut et paiement ;
 *   - la fiche : le résumé, le règlement (CA net de la période, taux, montant), les lignes, le vendeur (et son compte
 *     pour un virement), le destinataire, l'historique des paiements ; le PDF ; « Payer par carte » (Stripe, dans un
 *     nouvel onglet) puis « Vérifier le paiement ».
 * Tout se lit dans TF Buddy (panel/src/redevances_tfb.php, GET|POST /dashboard/redevances/…), avec le compte du magasin.
 * Mise en page de la Caisse (caisse.css, .cai-*) et de l'Assistance (assistance.css, .ast-*) ; sobre : pas de badge, la
 * couleur du texte dit l'état.
 *
 * `window.DashRedevances.racine(shop, {apiBase})` rend l'élément du module, gardé d'un rendu à l'autre ; `relire()`.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const maj = window.DashTfb.maj;
  const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const MOIS_L = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const C_STATUT = { issued: 'cai-att', overdue: 'cai-ko', paid: 'cai-ok', void: 'cai-faible' };
  const C_PAIE = { unpaid: '', pending: 'cai-bleu', paid: 'cai-ok', failed: 'cai-ko', expired: 'cai-faible' };
  const C_HISTO = { succeeded: 'cai-ok', failed: 'cai-ko', pending: 'cai-bleu', created: 'cai-faible', expired: 'cai-faible', refunded: 'cai-bleu' };

  const st = { shop: null, api: '../api/cockpit', el: null, mobile: false, D: null, err: null, lit: false, msg: null, f: { statut: 'tous', paiement: '' },
    vue: 'liste', fid: 0, fiche: null, occ: null, ouvertes: {} };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { shopNombre: true, expire: 'post' });
  const { get, post } = C;
  const tfb = C.entetes;

  function charger(force) {
    if (st.vue === 'fiche' && (force || !st.fiche)) { ouvrir(st.fid); }
    if (!force && (st.D || st.lit)) { return; }
    st.lit = true; st.err = null;
    get('/dashboard/redevances/liste').then(d => { st.D = d; })
      .catch(e => { st.err = e.message; st.D = e.corps && e.corps.refus ? e.corps : null; })
      .finally(() => { st.lit = false; rendre(); });
  }
  function ouvrir(id) {
    st.vue = 'fiche'; st.fid = id; st.fiche = null; rendre();
    get('/dashboard/redevances/fiche', { id }).then(d => { st.fiche = d; })
      .catch(e => { st.fiche = { erreur: e.message, refus: e.corps && e.corps.refus }; })
      .finally(rendre);
  }

  /* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */
  const nf = (n, d) => Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d });
  const fE = (n, dev) => n == null ? '—' : nf(n, 2) + (dev && dev !== 'EUR' ? ' ' + dev : ' €');
  function date(d) { if (!d) { return '—'; } const [a, m, j] = d.slice(0, 10).split('-'); return `${+j} ${MOIS[+m - 1]} ${a}`; }
  function quand(d) { if (!d) { return '—'; } return date(d) + (d.length > 10 ? ' · ' + d.slice(11, 16).replace(':', ' h ') : ''); }
  /** La période d'une facture : « novembre 2026 » pour un mois entier, sinon « 1 nov. → 15 nov. 2026 ». */
  function periode(a, b) {
    if (!a) { return '—'; }
    const fin = new Date(+a.slice(0, 4), +a.slice(5, 7), 0).getDate();
    if (b && a.slice(8) === '01' && b.slice(0, 7) === a.slice(0, 7) && +b.slice(8) === fin) { return maj(MOIS_L[+a.slice(5, 7) - 1]) + ' ' + a.slice(0, 4); }
    return date(a) + (b ? ' → ' + date(b) : '');
  }
  // Aujourd'hui à Bruxelles (05/12/2026, audit complet, part 3, B6) : la date UTC décalait « dans N jours » d'un jour
  // entre 0 h et 1 h (2 h en été).
  function aujBxl() {
    try { const t = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Brussels', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date()); if (/^\d{4}-\d{2}-\d{2}$/.test(t)) { return t; } } catch (e) { /* sans Intl : l'heure du navigateur */ }
    const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }
  function jours(d) {
    const j = Math.round((new Date(d + 'T12:00:00') - new Date(aujBxl() + 'T12:00:00')) / 86400000);
    return j === 0 ? 'aujourd’hui' : j === 1 ? 'demain' : j > 1 ? 'dans ' + j + ' jours' : j === -1 ? 'depuis hier' : 'depuis ' + (-j) + ' jours';
  }
  const attente = t => C.attente(t);
  function message() { const m = st.msg; return m ? `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}" role="status">${esc(maj(m.err || m.texte))}</div>` : ''; }
  function refus(D, err) {
    const t = D && D.refus ? (D.texte || 'TF Buddy n’ouvre les redevances qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS).') : (D && (D.texte || D.error)) || err || 'TF Buddy ne donne pas les redevances.';
    return C.refus(maj(t), D && D.refus);
  }
  const seg = (lab, act, on, L) => `<div class="seg cai-seg" role="group" aria-label="${esc(lab)}">${L.map(([k, l, n]) => `<button type="button" class="${on === k ? 'is-on' : ''}" data-act="${act}" data-v="${esc(k)}">${esc(l)}${n != null ? ` <span class="cai-faible">${n}</span>` : ''}</button>`).join('')}</div>`;

  /** L'état du compte, une ligne : la couleur du texte dit l'état. */
  function bandeau(E, A) {
    if (!E) { return ''; }
    let t;
    if (E.etat === 'retard') {
      const n = E.enRetard.length;
      t = `<span class="cai-ko">${fE(E.retardMontant || E.du, E.devise)} ${n > 1 ? 'de redevances en retard' : 'en retard'}${E.depuis ? ' depuis le ' + esc(date(E.depuis)) : ''}${n ? ` (${n} facture${n > 1 ? 's' : ''})` : ''}.</span>
        <span class="cai-faible">${E.bloque ? 'TF Buddy restreint le panel jusqu’au paiement.' : 'Sans paiement, TF Buddy peut restreindre le panel.'}</span>
        ${n ? `<button type="button" class="linklike" data-act="fiche" data-id="${E.enRetard[0]}">Voir la facture</button>` : ''}`;
    } else if (E.etat === 'bientot') {
      t = `<span class="cai-att">Prochaine échéance : ${fE(E.prochaineMontant, E.devise)}${E.prochaineLe ? ' le ' + esc(date(E.prochaineLe)) + ' (' + esc(jours(E.prochaineLe)) + ')' : ''}.</span>
        ${E.prochaine ? `<button type="button" class="linklike" data-act="fiche" data-id="${E.prochaine}">Voir la facture</button>` : ''}`;
    } else {
      t = '<span class="cai-ok">Toutes les redevances sont payées.</span>';
    }
    const an = A && A.n ? `<span class="cai-faible">Redevances ${A.an} : ${fE(A.brut)} TTC sur ${A.n} facture${A.n > 1 ? 's' : ''}${E.delai ? ' · paiement à ' + E.delai + ' jours' : ''}.</span>` : '';
    return `<p class="cai-res red-etat">${t}${an ? '<br>' + an : ''}</p>`;
  }

  /* ── La liste ───────────────────────────────────────────────────────────────────────────────── */
  /** Au téléphone (04/12/2026, variante A de docs/maquettes/telephone-pwa) : trois colonnes (la période, le TTC, le statut),
   *  « Payer … par carte » pour la plus ancienne facture à payer ; une période ouvre sa fiche (le PDF, le paiement). */
  function listeMobile(D) {
    const L = D.factures, P = L.filter(x => x.payable).sort((a, b) => String(a.echeance || '').localeCompare(String(b.echeance || '')))[0];
    const ech = x => x.statut === 'overdue' ? jours(x.echeance) : 'échéance ' + date(x.echeance).split(' ').slice(0, 2).join(' ');
    const lignes = L.map(x => `<tr><td><button type="button" class="linklike ast-nom" data-act="fiche" data-id="${x.id}">${esc(periode(x.debut, x.fin))}</button><span class="sub cai-faible">${esc(x.numero || 'n° ' + x.id)}</span></td>
      <td class="num">${fE(x.brut, x.devise)}</td><td class="${C_STATUT[x.statut] || ''}">${esc(String(x.statutNom).toLowerCase())}${x.payable && x.echeance ? `<span class="sub ${x.statut === 'overdue' ? 'cai-ko' : 'cai-faible'}">${esc(ech(x))}</span>` : ''}</td></tr>`).join('');
    return bandeau(D.etat, D.annee)
      + (P ? `<div class="cai-acts red-payer"><button type="button" class="btn btn--primary${st.occ === 'payer' + P.id ? ' is-busy' : ''}" data-act="payer" data-id="${P.id}"${st.occ ? ' disabled' : ''}>Payer ${fE(P.brut, P.devise)} par carte</button></div>` : '')
      + (L.length ? `<section class="card table-card cai-carte"><div class="table-scroll"><table class="red-mob"><thead><tr><th>Période</th><th class="num">TTC</th><th>Statut</th></tr></thead><tbody>${lignes}</tbody></table></div></section>` : attente('Aucune facture de redevances pour l’instant.'))
      + '<p class="cai-aide">Une période ouvre sa fiche et le PDF de TF Buddy. « Payer par carte » ouvre Stripe dans un nouvel onglet ; au retour, « Vérifier le paiement ».</p>';
  }
  function pageListe() {
    const D = st.D;
    if (!D && !st.err) { return attente('Lecture des redevances dans TF Buddy…'); }
    if (!D || !D.ok) { return refus(D, st.err); }
    if (st.mobile) { return listeMobile(D); }
    const f = st.f, L0 = D.factures;
    // Un seul bouton primaire (05/12/2026, audit complet, part 3, D2) : la plus ancienne facture à payer, comme au
    // téléphone ; les autres « Payer » en bouton ordinaire.
    const P1 = L0.filter(x => x.payable).sort((a, b) => String(a.echeance || '').localeCompare(String(b.echeance || '')))[0];
    const L = L0.filter(x => (f.statut === 'tous' || x.statut === f.statut) && (!f.paiement || x.paiement === f.paiement));
    const outils = `<div class="cai-barre red-outils">${seg('Statut', 'filtre', f.statut, [['tous', 'Toutes', L0.length]].concat(D.statuts.map(s => [s.cle, s.nom, L0.filter(x => x.statut === s.cle).length])))}
      <select class="field cai-sel ast-filtre" data-f="paiement" aria-label="Statut du paiement"><option value="">Tous les paiements</option>${D.paiements.map(p => `<option value="${esc(p.cle)}"${f.paiement === p.cle ? ' selected' : ''}>${esc(p.nom)}</option>`).join('')}</select></div>`;
    const lignes = L.map(x => `<tr><td><button type="button" class="linklike ast-nom" data-act="fiche" data-id="${x.id}">${esc(periode(x.debut, x.fin))}</button><div class="cai-faible ast-ref">${esc(x.numero || 'n° ' + x.id)}</div></td>
      <td class="ast-nw">${esc(date(x.emise))}</td><td class="ast-nw${x.statut === 'overdue' ? ' cai-ko' : ''}">${esc(date(x.echeance))}${x.payable && x.echeance ? `<div class="sub ${x.statut === 'overdue' ? 'cai-ko' : 'cai-faible'}">${esc(jours(x.echeance))}</div>` : ''}</td>
      <td class="num ast-nw">${fE(x.brut, x.devise)}<div class="sub cai-faible">${fE(x.net, x.devise)} HTVA</div></td>
      <td class="${C_STATUT[x.statut] || ''}">${esc(x.statutNom)}</td><td class="${x.statut === 'void' ? 'cai-faible' : C_PAIE[x.paiement] || ''}">${x.statut === 'void' ? '—' : esc(x.paiementNom)}</td>
      <td class="red-acts"><button type="button" class="linklike" data-act="pdf" data-id="${x.id}">PDF</button>${x.payable ? ` <button type="button" class="btn${P1 && P1.id === x.id ? ' btn--primary' : ''} btn--sm${st.occ === 'payer' + x.id ? ' is-busy' : ''}" data-act="payer" data-id="${x.id}"${st.occ ? ' disabled' : ''}>Payer</button>` : ''}</td></tr>`).join('');
    const corps = L0.length ? (L.length ? `<section class="card table-card cai-carte"><div class="table-scroll"><table><thead><tr><th>Période</th><th>Émise</th><th>Échéance</th><th class="num">Montant TTC</th><th>Statut</th><th>Paiement</th><th></th></tr></thead><tbody>${lignes}</tbody></table></div></section>`
      : attente('Aucune facture ne correspond aux filtres.'))
      : attente('Aucune facture de redevances pour l’instant.');
    return bandeau(D.etat, D.annee) + outils + corps;
  }

  /* ── La fiche ───────────────────────────────────────────────────────────────────────────────── */
  function pageFiche() {
    const F = st.fiche;
    const retour = '<div class="cai-barre"><button type="button" class="linklike cai-retour" data-act="liste">← Les factures</button></div>';
    if (!F) { return retour + attente('Lecture de la facture dans TF Buddy…'); }
    if (F.erreur) { return retour + refus(F.refus ? { refus: true } : null, F.erreur); }
    const x = F.facture, R = F.reglement, V = F.vendeur, B = F.destinataire;
    const faits = (L) => `<dl class="ast-faits">${L.filter(l => l[1] !== '' && l[1] != null).map(([k, v, html]) => `<div><dt>${esc(k)}</dt><dd>${html ? v : esc(v)}</dd></div>`).join('')}</dl>`;
    const adr = P => [P.nom, P.adresse, P.ville].filter(Boolean).map(esc).join('<br>') + (P.tva ? `<br><span class="cai-faible">TVA ${esc(P.tva)}</span>` : '');
    const lignes = F.lignes.length ? `<table class="cai-mini"><thead><tr><th>Service</th><th class="num">Net</th><th class="num">TVA</th><th class="num">Brut</th></tr></thead><tbody>${F.lignes.map(l => `<tr><td>${esc(l.libelle)}</td><td class="num">${fE(l.net, l.devise)}</td><td class="num">${fE(l.tva, l.devise)}</td><td class="num">${fE(l.brut, l.devise)}</td></tr>`).join('')}
      <tr class="red-total"><td>Total</td><td class="num">${fE(x.net, x.devise)}</td><td class="num">${fE(x.tva, x.devise)}</td><td class="num">${fE(x.brut, x.devise)}</td></tr></tbody></table>` : '<p class="cai-faible ast-txt">Aucune ligne de redevances à afficher.</p>';
    const histo = F.paiements.length ? `<ul class="ast-fil">${F.paiements.map(p => `<li><div class="ast-qui"><span class="${C_HISTO[p.statut] || ''}">${esc(p.statutNom)}</span> · ${fE(p.montant, p.devise)} · ${esc(quand(p.paye || p.cree))}</div>${p.raison ? `<p class="ast-txt cai-faible">${esc(p.raison)}</p>` : ''}</li>`).join('')}</ul>` : '<p class="cai-faible ast-txt">Aucun paiement enregistré.</p>';
    let payer;
    if (x.paiement === 'paid' || x.statut === 'paid') { payer = '<p class="ast-txt cai-ok">Facture payée. Merci !</p>'; }
    else if (x.statut === 'void') { payer = '<p class="ast-txt cai-faible">Facture annulée par le franchiseur : rien à payer.</p>'; }
    else {
      const ouvert = st.ouvertes[x.id] || x.paiement === 'pending';
      payer = `<p class="ast-txt">${x.statut === 'overdue' ? `<span class="cai-ko">En retard depuis le ${esc(date(x.echeance))}.</span> L’absence de paiement peut limiter les fonctions du panel.` : `À payer avant le ${esc(date(x.echeance))} (${esc(jours(x.echeance))}).`}</p>
        ${x.paiement === 'pending' ? '<p class="ast-txt cai-bleu">Un paiement est en cours de traitement chez Stripe.</p>' : ''}
        <div class="cai-acts"><button type="button" class="btn btn--primary${st.occ === 'payer' + x.id ? ' is-busy' : ''}" data-act="payer" data-id="${x.id}"${st.occ ? ' disabled' : ''}>${x.paiement === 'failed' || x.paiement === 'expired' ? 'Payer à nouveau' : 'Payer par carte'} · ${fE(x.brut, x.devise)}</button>
        ${ouvert ? `<button type="button" class="btn${st.occ === 'verifier' ? ' is-busy' : ''}" data-act="verifier" data-id="${x.id}"${st.occ ? ' disabled' : ''}>Vérifier le paiement</button>` : ''}</div>
        <p class="cai-aide">Paiement par carte chez Stripe, dans un nouvel onglet${V.iban ? ` ; ou par virement au ${esc(V.iban)}${V.banque ? ' (' + esc(V.banque) + ')' : ''}, communication ${esc(x.numero)}` : ''}.</p>`;
    }
    return retour + `<div class="ast-fiche${st.mobile ? ' red-fm' : ''}">
      <div class="ast-pile">
        <section class="card ast-carte"><h2 class="ast-h2">${/* « d’octobre », « d’août » (05/12/2026, audit complet, part 3, B8) */ esc((p => 'Redevances ' + (/^[aeiouéèêâàô]/i.test(p) ? 'd’' : 'de ') + p)(periode(x.debut, x.fin).replace(/^[A-Z]/, c => c.toLowerCase())))}</h2>
          ${faits([['Facture', x.numero], ['Émise le', date(x.emise)], ['Échéance', `<span class="${x.statut === 'overdue' ? 'cai-ko' : ''}">${esc(date(x.echeance))}</span>`, 1], ['Statut', `<span class="${C_STATUT[x.statut] || ''}">${esc(x.statutNom)}</span>`, 1],
            ['Paiement', `<span class="${C_PAIE[x.paiement] || ''}">${esc(x.paiementNom)}</span>`, 1], ['Net', fE(x.net, x.devise)], ['TVA', fE(x.tva, x.devise)], ['Total TTC', `<b>${fE(x.brut, x.devise)}</b>`, 1]])}
          <button type="button" class="btn btn--sm" data-act="pdf" data-id="${x.id}">Ouvrir le PDF</button></section>
        ${R ? `<section class="card ast-carte"><h3 class="cai-titre2">Le règlement</h3>${faits([['Période', periode(R.debut, R.fin)], ['Chiffre d’affaires net', fE(R.ca, R.caDevise)],
          ['Taux de redevances', R.taux != null ? nf(R.taux, R.taux % 1 ? 2 : 0) + ' %' : ''], ['Montant des redevances', fE(R.montant, R.devise)]])}</section>` : ''}
        <section class="card ast-carte"><h3 class="cai-titre2">Le détail</h3>${lignes}</section>
      </div>
      <div class="ast-pile">
        <section class="card ast-carte red-paie"><h3 class="cai-titre2">Le paiement</h3>${payer}</section>
        <section class="card ast-carte"><h3 class="cai-titre2">Les paiements</h3>${histo}</section>
        <section class="card ast-carte"><div class="red-parties"><div><span class="cai-lab">Vendeur</span><p class="ast-txt">${adr(V) || '—'}</p></div><div><span class="cai-lab">Destinataire</span><p class="ast-txt">${adr(B) || '—'}${B.email ? `<br><span class="cai-faible">${esc(B.email)}</span>` : ''}</p></div></div></section>
      </div></div>`;
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────── */
  function pdf(id) {
    window.DashDoc.ouvrir({ url: st.api + '/dashboard/redevances/pdf?' + new URLSearchParams({ shop: st.shop, id }).toString(), entetes: tfb, titre: 'Facture de redevances',
      err: m => { st.msg = { err: m }; rendre(); } });
  }
  function payer(id) {
    if (st.occ) { return; }
    // La fenêtre s'ouvre au clic (sinon le navigateur la bloque), puis reçoit l'adresse de Stripe, en https seulement.
    const w = window.open('about:blank', '_blank');
    if (w) { w.opener = null; }
    st.occ = 'payer' + id; st.msg = null; rendre();
    post('/dashboard/redevances/payer', { id }).then(r => {
      if (!/^https:\/\/checkout\.stripe\.com\//.test(r.url || '')) { throw new Error('TF Buddy n’a pas rendu une adresse de paiement chez Stripe.'); }
      if (w) { w.location.href = r.url; } else { window.open(r.url, '_blank', 'noopener'); }
      st.ouvertes[id] = true; st.msg = { texte: r.texte };
      if (st.vue !== 'fiche' || st.fid !== id) { ouvrir(id); }
    }).catch(e => { if (w) { w.close(); } st.msg = { err: e.message }; })
      .finally(() => { st.occ = null; rendre(); });
  }
  function verifier(id) {
    if (st.occ) { return; }
    st.occ = 'verifier'; st.msg = null; rendre();
    post('/dashboard/redevances/verifier', { id }).then(r => {
      st.fiche = r; st.msg = { texte: r.texte };
      if (r.facture && r.facture.paiement === 'paid') { delete st.ouvertes[id]; st.D = null; charger(false); }
    }).catch(e => { st.msg = { err: e.message }; }).finally(() => { st.occ = null; rendre(); });
  }
  function geste(ev) {
    const b = ev.target.closest('[data-act]');
    if (!b || !st.el.contains(b) || b.disabled) { return; }
    const a = b.dataset.act, id = +b.dataset.id || 0;
    switch (a) {
      case 'fiche': st.msg = null; ouvrir(id); break;
      case 'liste': st.vue = 'liste'; st.fiche = null; st.msg = null; rendre(); charger(false); break;
      case 'filtre': st.f.statut = b.dataset.v; rendre(); break;
      case 'pdf': pdf(id); break;
      case 'payer': payer(id); break;
      case 'verifier': verifier(id); break;
      case 'relire': st.D = null; st.err = null; st.msg = null; charger(true); rendre(); break;
      case 'tfb-connecter': C.connecter(() => { st.D = null; st.err = null; st.msg = null; rendre(); charger(true); }); break;
    }
  }
  function entree(ev) { const t = ev.target; if (t.dataset.f === 'paiement') { st.f.paiement = t.value; rendre(); } }

  function rendre() {
    if (!st.el) { return; }
    st.el.innerHTML = `<div class="cai ast red">${st.lit ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${st.vue === 'fiche' ? pageFiche() : pageListe()}</div>`;
  }

  // Le retour de Stripe au téléphone (04/12/2026) : le paiement s'est fait dans un autre onglet ; revenu sur le dashboard,
  // la page des redevances, restée ouverte, se relit (la fiche de la facture comprise).
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && st.mobile && st.el && st.el.isConnected && Object.keys(st.ouvertes).length && !st.occ) { st.D = null; st.err = null; charger(true); rendre(); }
  });

  window.DashRedevances = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.mobile = !!o.mobile;
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: null, err: null, lit: false, msg: null, f: { statut: 'tous', paiement: '' }, vue: 'liste', fid: 0, fiche: null, occ: null, ouvertes: {} });
        st.el = document.createElement('div'); st.el.className = 'red-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('change', entree);
      }
      if (o.facture) { ouvrir(+o.facture); }
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = null; st.err = null; st.msg = null; rendre(); charger(true); } },
  };
})();
