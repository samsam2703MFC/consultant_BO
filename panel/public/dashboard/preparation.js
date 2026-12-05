/* Dashboard magasin › Commandes › Préparation et Nouvelle commande (03/12/2026, module 6 du transfert de TF Buddy ; Sam :
 * « fais tout »). La troisième vue de Commandes (Liste · Tournées · Préparation), reprise du hub de préparation et de
 * l'éditeur de commande du panel TF Buddy :
 *   - PRÉPARATION : les commandes du jour (magasin et webshop) avec leur état, qui avance ou recule d'un pas (Commencer,
 *     Prête, et le retour en arrière) ; le détail d'une commande (ses lignes, son contact, sa livraison) ; pour une
 *     commande du magasin encore nouvelle ou en production : Modifier, Changer de client, Bon de commande, Supprimer ;
 *     à droite, ce qu'il faut produire et les tournées du jour avec leurs fiches (les originaux de TF Buddy) ;
 *     l'heure limite des commandes du lendemain, qui se change avec la version lue ;
 *   - NOUVELLE COMMANDE (et Modifier) : le client cherché parmi ceux du magasin, le retrait (date, heure), le
 *     commentaire, le bon de commande ; les produits en vente le jour du retrait (le catalogue de TF Buddy : nom, TVA,
 *     prix), le prix se change ligne par ligne.
 * Tout se lit et s'écrit dans TF Buddy (panel/src/preparation_tfb.php : GET /dashboard/preparation/{jour, clients,
 * produits, commande, document}, POST /dashboard/preparation/{statut, creer, modifier, client, bon, supprimer,
 * reglages}) ; les écritures avec le compte du magasin connecté (tfb-magasin.js). Rien n'est gardé au cockpit.
 * Mise en page de la Caisse (caisse.css, .cai-*), plus preparation.css (.prp-*). Sobre : la couleur du texte dit l'état.
 *
 * `window.DashPrepa.racine(shop, {apiBase, date, onCompte})` rend l'élément du module, gardé d'un rendu à l'autre (la date
 * est celle de la barre de Commandes ; `onCompte(n)` reçoit les commandes à préparer aujourd'hui, le nombre du rail) ;
 * `nouvelle()` ouvre la saisie d'une commande ; `relire()` relit ; `ouvrirCommande(id)` ouvre une commande (la Liste y
 * renvoie : « Changer l'état dans la Préparation »).
 *
 * Un état, un calcul (03/12/2026, audit des doublons, point 5 ; docs/maquettes/commandes-un-etat) : l'état, ses mots, sa
 * couleur (`etatTexte`, `ton`), le retard et « à préparer » viennent du serveur (panel/src/commandes_etat.php), la même
 * règle que la Liste ; « À produire » se compte sur les commandes à préparer. Les changements d'état ne se font qu'ici.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d == null ? 3 : d }).replace(/\s/g, ' ');
  const fE = n => nf(n, 2) + ' €';
  const fD = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '—';
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  // Le jour et l'heure de Bruxelles, pas ceux de l'horloge du poste : une tablette mal réglée ne change ni le jour ni le retrait
  // proposé (05/12/2026, audit complet, part 1, A8). → { j: 'AAAA-MM-JJ', h: 'HH:MM' }
  const BXL = t => { const d = t || new Date(); try { const s = d.toLocaleString('sv-SE', { timeZone: 'Europe/Brussels' }); if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(s)) { return { j: s.slice(0, 10), h: s.slice(11, 16) }; } } catch (e) { /* sans Intl : l'horloge du poste */ }
    return { j: ymd(d), h: String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0') }; };
  const AUJ = () => BXL().j;
  const HEURE = () => BXL().h;
  const decaler = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() + n); return ymd(d); };
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  const norm = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  const nombre = v => { const t = String(v == null ? '' : v).trim().replace(',', '.'); return t === '' ? null : (/^\d{1,5}(\.\d{1,3})?$/.test(t) ? +t : NaN); };

  /* Les états de TF Buddy (1 nouvelle, 5 en production, 2 prête, 3 remise, 4 pas retirée) ; « attente » : un paiement en
   * ligne pas encore confirmé. La couleur du texte dit l'état ; pas de badge. Le serveur donne `etatTexte` et `ton` (la
   * règle commune) ; cette table n'est qu'un repli. */
  const ETATS = { nouvelle: ['à préparer', ''], production: ['en production', 'cai-bleu'], prete: ['prête', 'cai-ok'], remise: ['remise', 'cai-faible'],
    nonretiree: ['pas retirée', 'cai-ko'], attente: ['paiement en attente', 'cai-att'], inconnu: ['état inconnu', 'cai-att'] };
  const FILTRES = [['afaire', 'À préparer'], ['pretes', 'Prêtes'], ['remises', 'Remises'], ['toutes', 'Toutes']];
  /* « Non payées » et « inconnues » du panel (04/12/2026, audit A § 7) : deux filtres de plus, montrés seulement s'il y en
   * a ce jour-là (le résumé les compte déjà) ; « Toutes » les garde. */
  const filtres = R => FILTRES.concat(R && R.attente ? [['attente', 'Non payées']] : [], R && R.inconnu ? [['inconnu', 'Inconnues']] : []);
  const garde = (c, f) => f === 'afaire' ? (c.etat === 'nouvelle' || c.etat === 'production') : f === 'pretes' ? c.etat === 'prete'
    : f === 'remises' ? (c.etat === 'remise' || c.etat === 'nonretiree') : f === 'attente' ? c.etat === 'attente' : f === 'inconnu' ? c.etat === 'inconnu' : true;

  const st = { shop: null, api: '../api/cockpit', el: null, date: null, D: null, err: null, lit: 0, msg: null, busy: false,
    filtre: 'afaire', source: '', q: '', ouvert: null, geste: null, coupure: null, saisie: null, onCompte: null, viser: null };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { prefixeGet: '/dashboard/preparation/', prefixePost: '/dashboard/preparation/', okFaux: true });
  const { get, post } = C;
  const tfb = C.entetes;

  function charger() {
    const date = st.date; st.lit++; st.err = null; rendre();
    return get('jour', { date }).then(D => {
      if (date !== st.date) { return; }
      st.D = D;
      // Le nombre du rail : ce que montre « à préparer » ici, le même calcul que la Liste (commandes_etat.php).
      if (st.onCompte && D && D.ok && D.date === AUJ() && D.resume) { st.onCompte(D.resume.aPreparer); }
    })
      .catch(e => { if (date === st.date) { st.err = e.message; st.D = e.corps && e.corps.refus ? e.corps : null; } })
      .finally(() => { st.lit--; rendre(); viser(); });
  }
  /** Une écriture : le message, puis la relecture du jour ; un conflit (relire) relit aussi. */
  function ecrire(action, corps, texte, apres) {
    st.busy = true; st.msg = null; rendre();
    return post(action, corps).then(d => { st.msg = { texte: typeof texte === 'function' ? texte(d) : texte }; if (apres) { apres(d); } return charger(); })
      .catch(e => { st.msg = { err: e.message, corps: e.corps || null }; if (e.corps && e.corps.relire) { st.geste = null; st.coupure = null; charger(); } })
      .finally(() => { st.busy = false; rendre(); });
  }
  const doc = (prm, titre, original) => window.DashDoc.ouvrir({ url: st.api + '/dashboard/preparation/document?' + new URLSearchParams(Object.assign({ shop: st.shop, date: st.date }, prm)).toString(),
    entetes: tfb, titre, original: !!original, err: m => { st.msg = { err: m }; rendre(); } });

  /* ── Les morceaux ───────────────────────────────────────────────────────────────────────────────────────────── */
  const seg = (act, L, on) => `<div class="seg cai-seg" role="group">${L.map(([k, l]) => `<button type="button" class="${String(k) === String(on) ? 'is-on' : ''}" data-act="${act}" data-v="${esc(k)}">${l}</button>`).join('')}</div>`;
  const magasinConnecte = C.connecte;
  const sansMagasin = quoi => magasinConnecte() ? '' : `<p class="cai-aide cai-att">Pour ${quoi}, connectez le compte TF Buddy du magasin : TF Buddy l’inscrit au nom de la personne connectée. <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button></p>`;
  function message() {
    const m = st.msg;
    if (!m) { return ''; }
    const t = String(m.err || m.texte || '');
    return `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}">${esc(t.charAt(0).toUpperCase() + t.slice(1))}${m.corps && m.corps.refus ? C.LIEN : ''}</div>`;
  }
  function refus() {
    const texte = st.err || (st.D && (st.D.texte || st.D.motif)) || 'TF Buddy ne donne pas les commandes du jour.';
    return C.refus(texte, !magasinConnecte(), `
      <p class="cai-aide">La préparation ne s’ouvre qu’au compte TF Buddy du magasin (téléphone, PIN, code SMS), comme la Caisse et les Produits.</p>`);
  }
  const etat = c => { const [t, k] = ETATS[c.etat] || ETATS.inconnu; return c.etatTexte ? `<span class="${c.ton ? 'cai-' + esc(c.ton) : ''}">${esc(c.etatTexte)}</span>` : `<span class="${k}">${t}</span>`; };
  const enRetard = c => c.retard != null ? !!c.retard : st.D.date === AUJ() && (c.etat === 'nouvelle' || c.etat === 'production') && c.heure && c.heure < HEURE();
  /** Une commande demandée par la Liste : ouverte, sous les yeux (une fois la journée lue). */
  function viser() {
    if (st.viser == null || !st.D || !st.el) { return; }
    if (!st.D.ok || !Array.isArray(st.D.commandes)) { st.viser = null; return; }
    if (!commande(st.viser)) { st.msg = { err: `la commande n° ${st.viser} n’est pas dans la préparation de ce jour` }; st.viser = null; rendre(); return; }
    st.ouvert = st.viser; st.viser = null; st.filtre = 'toutes'; st.source = ''; st.q = ''; rendre();
    const l = st.el.querySelector('.cai-ouv'); if (l) { l.scrollIntoView({ block: 'center' }); }
  }
  const quantite = l => l.piece ? nf(l.quantite, 0) : nf(l.quantite, 3) + ' kg';
  const nomLigne = l => esc(l.nom) + (l.portion ? ` <span class="cai-faible">${esc(l.portion)}</span>` : '');
  // Le fuseau de l'heure limite (04/12/2026, lot 4, audit A confort 23) : ceux du réseau, et celui que TF Buddy porte.
  const FUSEAUX = [['Europe/Brussels', 'Bruxelles'], ['Europe/Paris', 'Paris'], ['Europe/Luxembourg', 'Luxembourg'], ['Europe/Amsterdam', 'Amsterdam'], ['Europe/Warsaw', 'Varsovie'], ['Europe/Rome', 'Rome'], ['Europe/London', 'Londres']];
  const nomFuseau = z => (FUSEAUX.find(f => f[0] === z) || [z, z])[1];

  /* ── La préparation du jour ─────────────────────────────────────────────────────────────────────────────────── */
  function pageJour() {
    const D = st.D;
    if (!D && !st.err) { return '<div class="cai-vide card">Lecture des commandes du jour dans TF Buddy…</div>'; }
    if (!D || !D.ok) { return refus(); }
    const R = D.resume, G = D.reglages;
    const coup = !G || !G.configure ? '<span class="cai-att">pas d’heure limite pour les commandes du lendemain</span>'
      : `commandes du lendemain jusqu’à <b>${esc(G.heure)}</b>${G.fuseau && G.fuseau !== 'Europe/Brussels' ? ` <span class="cai-faible">(heure de ${esc(nomFuseau(G.fuseau))})</span>` : ''}${D.date === AUJ() && G.passee ? ' <span class="cai-faible">(passée)</span>' : ''}`;
    const fz = st.coupure ? (FUSEAUX.some(f => f[0] === st.coupure.fuseau) ? FUSEAUX : [...FUSEAUX, [st.coupure.fuseau, st.coupure.fuseau]]) : [];
    const coupForm = st.coupure ? ` <span class="prp-coup"><input class="input prp-h" type="time" id="prp-coup" value="${esc(st.coupure.heure)}" aria-label="Heure limite">
      <select class="input prp-h" id="prp-fuseau" aria-label="Fuseau horaire">${fz.map(([k, l]) => `<option value="${esc(k)}"${k === st.coupure.fuseau ? ' selected' : ''}>heure de ${esc(l)}</option>`).join('')}</select>
      <button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="coup-ok"${st.busy ? ' disabled' : ''}>Enregistrer</button><button type="button" class="linklike" data-act="coup-annuler">annuler</button></span>`
      : ` <button type="button" class="linklike" data-act="coup">changer</button>`;
    // Le total dit à côté de lui la commande qu'il laisse de côté (paiement en ligne en attente), pour que la Liste (qui la compte) et
    // la Préparation ne semblent pas se contredire (05/12/2026, audit complet, part 1, B5).
    const sansAtt = R.attente ? ` <span class="cai-att">(sans ${R.attente} ${pl(R.attente, 'commande', 'commandes')} en attente de paiement)</span>` : '';
    const res = `<p class="cai-res"><b>${R.commandes} ${pl(R.commandes, 'commande', 'commandes')}</b> · ${fE(R.montant)}${sansAtt} · <b>${R.aPreparer}</b> à préparer
      (${R.nouvelle} ${pl(R.nouvelle, 'nouvelle', 'nouvelles')}, ${R.production} en production) · ${R.prete} ${pl(R.prete, 'prête', 'prêtes')} · ${R.remise} ${pl(R.remise, 'remise', 'remises')}${R.nonretiree ? ` · <span class="cai-ko">${R.nonretiree} pas ${pl(R.nonretiree, 'retirée', 'retirées')}</span>` : ''}
      <span class="prp-coupure">· ${coup}${G ? coupForm : ''}</span></p>`;
    const q = norm(st.q);
    const L = D.commandes.filter(c => garde(c, st.filtre) && (!st.source || c.canal === st.source)
      && (!q || norm(c.client + ' ' + (c.payeur || '') + ' ' + (c.bureau || '') + ' ' + c.id + ' ' + (c.ref || '') + ' ' + (c.bon || '')).includes(q)));
    if (!filtres(R).some(([k]) => k === st.filtre)) { st.filtre = 'afaire'; }
    const outils = `<div class="cai-outils prp-outils">${seg('filtre', filtres(R), st.filtre)}${seg('source', [['', 'Tous'], ['magasin', 'Magasin'], ['webshop', 'Webshop']], st.source)}
      <input class="input cai-q" type="search" id="prp-q" placeholder="Client, n°, bon de commande" value="${esc(st.q)}" aria-label="Chercher une commande">
      <span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="doc-production">Fiche de production</button>
      <button type="button" class="btn btn--sm" data-act="doc-fiches"${D.aPreparerIds.length ? '' : ' disabled'}>Fiches de préparation</button>
      <button type="button" class="btn btn--sm btn--primary" data-act="nouvelle">Nouvelle commande</button></div>`;
    let h = '';
    L.forEach(c => {
      const ouv = st.ouvert === c.id;
      const sub = [c.payeur && c.payeur !== c.client ? 'payé par ' + esc(c.payeur) : '', c.bureau ? esc(c.bureau) : '', c.offre ? esc(c.offre) : ''].filter(Boolean).join(' · ');
      h += `<tr class="${ouv ? 'cai-ouv' : ''}${c.etat === 'remise' ? ' prp-passe' : ''}">
        <td>n° ${c.id}<span class="sub">${c.canal === 'webshop' ? 'webshop' + (c.ref ? ' · ' + esc(c.ref) : '') : 'magasin'}</span></td>
        <td>${esc(c.client)}${sub ? `<span class="sub">${sub}</span>` : ''}</td>
        <td class="num">${enRetard(c) ? `<span class="cai-ko" title="l’heure du retrait est passée">${esc(c.heure)}</span>` : esc(c.heure || '—')}<span class="sub">${c.livraison && c.livraison.mode === 'livraison' ? 'livraison' : 'retrait'}</span></td>
        <td class="num">${fE(c.montant)}<span class="sub${c.attente ? ' cai-att' : ''}">${c.attente ? 'en attente' : esc(c.paiement)}${c.payee ? ' · payée' : ''}</span></td>
        <td>${etat(c)}</td>
        <td class="cai-act prp-act">${passages(c)}<button type="button" class="linklike" data-act="ouvrir" data-id="${c.id}">${ouv ? 'fermer' : 'détail'}</button></td></tr>`;
      if (ouv) { h += `<tr class="cai-det"><td colspan="6">${detail(c)}</td></tr>`; }
    });
    if (!L.length) { h = `<tr><td colspan="6" class="cai-plus">${D.commandes.length ? 'Aucune commande ne correspond.' : 'Aucune commande pour ce jour dans TF Buddy.'}</td></tr>`; }
    else if (L.length > 1) { h += `<tr class="cai-tot"><td colspan="3">${L.length} ${pl(L.length, 'commande', 'commandes')}</td><td class="num">${fE(L.reduce((s, c) => s + c.montant, 0))}</td><td colspan="2"></td></tr>`; }
    const table = `<section class="card table-card cai-carte"><div class="table-scroll"><table class="prp-t"><thead><tr><th>N°</th><th>Client</th><th class="num">Retrait</th><th class="num">Montant</th><th>État</th><th></th></tr></thead><tbody>${h}</tbody></table></div></section>`;
    return res + sansMagasin('faire avancer une commande ou en créer une') + outils + `<div class="prp-2"><div>${table}</div><aside class="prp-volet">${volet(D)}</aside></div>`;
  }
  /** Les pas d'état : un en avant, un en arrière, avec l'état lu (TF Buddy refuse si quelqu'un l'a changé : 409). */
  function passages(c) {
    const b = (de, vers, lib, prim) => `<button type="button" class="${prim ? 'btn btn--sm' : 'linklike'}" data-act="statut" data-id="${c.id}" data-de="${de}" data-vers="${vers}"${st.busy ? ' disabled' : ''}>${lib}</button>`;
    if (c.etat === 'nouvelle') { return b(1, 5, 'Commencer', true); }
    if (c.etat === 'production') { return b(5, 2, 'Prête', true) + b(5, 1, 'à préparer'); }
    if (c.etat === 'prete') { return b(2, 5, 'en production'); }
    return '';
  }
  function detail(c) {
    const tvaL = l => l.tva != null ? `<span class="sub">TVA ${nf(l.tva, Number.isInteger(+l.tva) ? 0 : 1)} %${l.tvaMontant != null ? ' · ' + fE(l.tvaMontant) : ''}</span>` : '';
    const lignes = c.lignes.map(l => `<tr><td class="num">${quantite(l)}</td><td>${nomLigne(l)}${l.poids ? `<span class="sub">${nf(l.poids)} g</span>` : ''}${l.options.length ? `<span class="sub">${esc(l.options.join(' · '))}</span>` : ''}${l.note ? `<span class="sub cai-att">${esc(l.note)}</span>` : ''}</td>
      <td class="num">${l.prix != null ? fE(l.prix) : '—'}</td><td class="num">${fE(l.montant)}${l.remise ? `<span class="sub">remise ${fE(l.remise)}</span>` : ''}${tvaL(l)}</td></tr>`).join('');
    const T = c.totaux || {};
    const totaux = [T.remise ? `remise ${fE(T.remise)}${T.remiseSource ? ' (' + esc(T.remiseSource) + ')' : ''}` : '', T.bonAchat ? `bon d’achat ${esc(T.bonAchat)}` : '',
      T.net != null ? `HT ${fE(T.net)}` : '', T.tva != null ? `TVA ${fE(T.tva)}` : ''].filter(Boolean).join(' · ');
    const info = [
      c.commentaire ? ['Commentaire', esc(c.commentaire)] : null,
      c.bon ? ['Bon de commande', esc(c.bon)] : null,
      c.contact && (c.contact.tel || c.contact.email) ? ['Contact', [c.contact.tel, c.contact.email].filter(Boolean).map(esc).join(' · ')] : null,
      // L'adresse du client, le payeur, la source d'achat (04/12/2026, lot 4, audit A confort 22).
      c.contact && c.contact.adresse ? ['Adresse', esc(c.contact.adresse)] : null,
      c.payeur ? ['Payeur', [c.payeur, c.payeurContact && c.payeurContact.email, c.payeurContact && c.payeurContact.adresse].filter(Boolean).map(esc).join(' · ')] : null,
      c.source && c.source !== 'commande ordinaire' ? ['Source', esc(c.source)] : null,
      c.livraison && c.livraison.mode === 'livraison' ? ['Livraison', [c.livraison.creneau, c.livraison.adresse].filter(Boolean).map(esc).join(' · ') || 'à livrer'] : null,
      c.tva ? ['TVA du client', esc(c.tva)] : null,
      ['Paiement', esc(c.attente ? 'en ligne, pas encore confirmé' : c.paiement) + (c.ticket ? ` · ticket n° ${esc(c.ticketN || c.ticket)}` : '') + (c.facture ? ` · facture ${esc(c.facture)}` : '')],
      c.cree ? ['Créée', fD(c.cree.slice(0, 10)) + ' ' + esc(c.cree.slice(11, 16))] : null,
    ].filter(Boolean).map(([k, v]) => `<div><span class="cai-lab">${k}</span><span>${v}</span></div>`).join('');
    const g = st.geste && st.geste.id === c.id ? st.geste : null;
    let actions = `<button type="button" class="btn btn--sm" data-act="doc-fiche" data-id="${c.id}">Fiche de préparation</button>`
      + (c.ticket ? `<button type="button" class="btn btn--sm" data-act="doc-recu" data-id="${c.ticket}">${c.facture ? 'Facture' : 'Reçu'}</button>` : '');
    if (c.modifiable) {
      actions += `<button type="button" class="btn btn--sm" data-act="modifier" data-id="${c.id}">Modifier</button>
        <button type="button" class="btn btn--sm" data-act="g-client" data-id="${c.id}">Changer de client</button>
        <button type="button" class="btn btn--sm" data-act="g-bon" data-id="${c.id}">Bon de commande</button>
        ${c.payee ? '' : `<button type="button" class="btn btn--sm btn--ghost prp-suppr" data-act="g-suppr" data-id="${c.id}">Supprimer</button>`}`;
    }
    const pourquoi = c.modifiable ? (c.payee ? 'Commande payée : la date et le commentaire se changent, pas les lignes ; elle ne se supprime pas (passez par la caisse).' : '')
      : c.canal === 'webshop' ? 'Commande du webshop : elle se lit ici, elle ne se modifie pas.' : 'Seule une commande nouvelle ou en production se modifie.';
    return `<div class="prp-det"><table class="prp-lignes"><tbody>${lignes || '<tr><td class="cai-plus">Aucune ligne.</td></tr>'}</tbody>
        <tfoot><tr><td></td><td>Total${totaux ? `<span class="sub">${totaux}</span>` : ''}</td><td></td><td class="num">${fE(c.montant)}</td></tr></tfoot></table>
      <div class="prp-info">${info}</div></div>
      <div class="cai-acts prp-gestes">${actions}</div>${pourquoi ? `<p class="cai-aide">${pourquoi}</p>` : ''}${g ? gesteHtml(c, g) : ''}`;
  }
  function gesteHtml(c, g) {
    const ok = (lib, prim) => `<button type="button" class="btn btn--sm ${prim || 'btn--primary'}${st.busy ? ' is-busy' : ''}" data-act="g-ok"${st.busy ? ' disabled' : ''}>${lib}</button><button type="button" class="linklike" data-act="g-annuler">annuler</button>`;
    if (g.type === 'bon') {
      return `<div class="prp-geste"><label class="cai-lab" for="prp-gbon">Bon de commande</label><input class="input" id="prp-gbon" maxlength="128" value="${esc(g.bon)}" placeholder="vide : pas de bon">${ok('Enregistrer dans TF Buddy')}</div>`;
    }
    if (g.type === 'suppr') {
      return `<div class="prp-geste"><span class="cai-ko">Supprimer la commande n° ${c.id} de ${esc(c.client)} (${fE(c.montant)}) dans TF Buddy ?</span>${ok('Supprimer', 'prp-btn-ko')}</div>`;
    }
    return `<div class="prp-geste">${clientHtml(g, 'prp-gcq')}${g.client ? ok('Enregistrer dans TF Buddy') : '<button type="button" class="linklike" data-act="g-annuler">annuler</button>'}</div>`;
  }
  /** La recherche d'un client du magasin (particuliers et entreprises de TF Buddy ; le téléphone masqué). */
  function clientHtml(o, id) {
    if (o.client) { return `<span class="prp-client"><b>${esc(o.client.nom)}</b>${o.client.ville ? ` <span class="cai-faible">${esc(o.client.ville)}</span>` : ''} <button type="button" class="linklike" data-act="cl-changer">changer</button></span>`; }
    const R = o.clients || [];
    return `<span class="prp-cherche"><input class="input" type="search" id="${id}" value="${esc(o.cq)}" placeholder="Nom du client, 2 lettres au moins" aria-label="Chercher un client" autocomplete="off">
      ${o.cq.trim().length >= 2 ? `<span class="prp-res">${o.clLit ? '<span class="cai-faible">Recherche…</span>' : R.length ? R.map(r => `<button type="button" data-act="cl-choisir" data-id="${r.id}"><b>${esc(r.nom)}</b><span class="cai-faible">${esc([r.type === 'entreprise' ? 'entreprise' : '', r.ville, r.tel].filter(Boolean).join(' · '))}</span></button>`).join('') : '<span class="cai-faible">Aucun client de ce nom dans TF Buddy.</span>'}</span>` : ''}</span>`;
  }
  function volet(D) {
    const P = D.production.map(p => `<tr><td>${esc(p.nom)}${p.portion ? ` <span class="cai-faible">${esc(p.portion)}</span>` : ''}${p.options.length ? `<span class="sub">${esc(p.options.join(' · '))}</span>` : ''}</td><td class="num">${p.piece ? nf(p.quantite, 0) : nf(p.quantite, 3) + ' kg'}</td></tr>`).join('');
    const prod = `<section class="card prp-carte"><h3>À produire<span class="cai-faible">${D.production.length} ${pl(D.production.length, 'produit', 'produits')}</span></h3>
      ${P ? `<table class="prp-mini"><tbody>${P}</tbody></table>` : '<p class="cai-aide">Rien à produire pour les commandes à préparer.</p>'}</section>`;
    const T = D.tournees.map(t => `<div class="prp-tour"><div class="prp-tour-t"><b>${esc(t.nom)}</b><span class="cai-faible">départ ${esc(t.depart || '—')} · ${t.n} ${pl(t.n, 'commande', 'commandes')}</span></div>
      <button type="button" class="linklike" data-act="doc-tournee" data-t="${t.id}">fiche de la tournée</button>
      ${t.bureaux.length ? `<ul>${t.bureaux.map(b => `<li><span>${esc(b.nom)}${b.adresse ? `<span class="sub">${esc(b.adresse)}</span>` : ''}</span><span class="num">${b.n}</span><button type="button" class="linklike" data-act="doc-bureau" data-t="${t.id}" data-b="${b.id}" data-s="${b.site}">liste</button><button type="button" class="linklike" data-act="doc-bureau-cmd" data-t="${t.id}" data-b="${b.id}" data-s="${b.site}" title="La fiche de production du bureau : ses commandes du jour">commandes</button></li>`).join('')}</ul>` : ''}</div>`).join('');
    const avert = [D.aPlacer ? `<p class="cai-aide cai-att">${D.aPlacer} ${pl(D.aPlacer, 'commande de bureau n’est', 'commandes de bureau ne sont')} dans aucune tournée.</p>` : '',
      D.invalides ? `<p class="cai-aide cai-ko">${D.invalides} ${pl(D.invalides, 'affectation ne tient', 'affectations ne tiennent')} plus (la tournée ne roule pas ce jour).</p>` : ''].join('');
    const tours = `<section class="card prp-carte"><h3>Tournées du jour</h3>${T || '<p class="cai-aide">Aucune tournée ne roule ce jour.</p>'}${avert}
      ${T ? '<p class="cai-aide">Les fiches des tournées et des bureaux sont celles de TF Buddy.</p>' : ''}</section>`;
    return prod + tours;
  }

  /* ── La saisie : nouvelle commande, ou modifier ─────────────────────────────────────────────────────────────── */
  function nouvelleSaisie() {
    const d = st.date >= AUJ() ? st.date : AUJ();
    let h = '';
    if (d === AUJ()) { const t = BXL(new Date(Date.now() + 60 * 60000)), H = +t.h.slice(0, 2), M = +t.h.slice(3, 5); h = M < 30 ? String(H).padStart(2, '0') + ':30' : String((H + 1) % 24).padStart(2, '0') + ':00'; }
    st.saisie = { mode: 'creer', id: null, client: null, cq: '', clients: [], rd: d, rh: h || '10:00', com: '', bon: '', pq: '', cat: null, catErr: null, lignes: [], payee: false };
    st.msg = null; st.ouvert = null; st.geste = null; rendre(); catalogue();
  }
  function modifierSaisie(id) {
    st.msg = null; st.busy = true; rendre();
    get('commande', { id }).then(d => {
      const c = st.D && st.D.commandes.find(x => x.id === id);
      st.saisie = { mode: 'modifier', id, client: { nom: c ? c.client : d.commande.client || '' }, cq: '', clients: [], rd: d.retrait ? d.retrait.slice(0, 10) : st.date, rh: d.retrait ? d.retrait.slice(11, 16) : '10:00',
        com: d.commentaire || '', bon: d.bon || '', pq: '', cat: null, catErr: null, payee: !!d.payee,
        // La remise d'une ligne reste (04/12/2026, E3) : le serveur la renvoie telle que TF Buddy l'a écrite.
        lignes: d.lignes.map(l => ({ id: l.id, cle: null, nom: l.nom, portion: l.portion, piece: l.piece, quantite: String(l.quantite), base: l.prix || 0, prix: '', remise: +l.remise || 0 })) };
      st.saisie.orig = empreinte(st.saisie.lignes);
      catalogue();
    }).catch(e => { st.msg = { err: e.message, corps: e.corps || null }; }).finally(() => { st.busy = false; rendre(); });
  }
  function catalogue() {
    const S = st.saisie;
    if (!S || !/^\d{4}-\d{2}-\d{2}$/.test(S.rd)) { return; }
    const date = S.rd; S.catLit = true; S.catErr = null;
    get('produits', { date }).then(d => { if (st.saisie === S && S.rd === date) { S.cat = d; } })
      .catch(e => { if (st.saisie === S) { S.catErr = e.message; S.cat = null; } }).finally(() => { if (st.saisie === S) { S.catLit = false; rendre(); } });
  }
  const prixDe = l => { const p = nombre(l.prix); return p == null ? l.base : p; };
  /** Les lignes telles qu'elles partent : la ligne, sa quantité, son prix ; pour savoir si elles ont changé. */
  const empreinte = L => JSON.stringify(L.map(l => [l.id || l.cle, nombre(l.quantite), prixDe(l)]));
  const montantDe = l => { const q = nombre(l.quantite); return q > 0 && !isNaN(prixDe(l)) ? Math.max(0, q * prixDe(l) - (l.remise || 0)) : 0; };
  function pageSaisie() {
    const S = st.saisie, M = S.mode === 'modifier', fige = M && S.payee;
    const q = norm(S.pq), C = S.cat && S.cat.produits || [];
    const res = q.length >= 2 ? C.filter(p => norm(p.nom + ' ' + (p.portion || '') + ' ' + p.categorie).includes(q)).slice(0, 12) : [];
    const lignes = S.lignes.map((l, i) => {
      const qn = nombre(l.quantite), pn = nombre(l.prix), mauvais = qn == null || isNaN(qn) || qn <= 0 || (l.piece && !Number.isInteger(qn));
      return `<tr><td>${esc(l.nom)}${l.portion ? ` <span class="cai-faible">${esc(l.portion)}</span>` : ''}${l.id ? '' : '<span class="sub">nouvelle ligne</span>'}</td>
        <td class="num">${fige ? quantite({ piece: l.piece, quantite: qn || 0 }) : `<input class="input prp-n${mauvais ? ' prp-mauvais' : ''}" data-l="${i}" data-champ="q" inputmode="decimal" value="${esc(l.quantite)}" aria-label="Quantité de ${esc(l.nom)}">${l.piece ? '' : ' <span class="cai-faible">kg</span>'}`}</td>
        <td class="num">${fige ? fE(l.base) : `<input class="input prp-p${pn != null && isNaN(pn) ? ' prp-mauvais' : ''}" data-l="${i}" data-champ="p" inputmode="decimal" value="${esc(l.prix)}" placeholder="${esc(nf(l.base, 2))}" aria-label="Prix de ${esc(l.nom)}">`}</td>
        <td class="num">${fE(montantDe(l))}${l.remise ? `<span class="sub">remise ${fE(l.remise)} gardée</span>` : ''}</td><td class="cai-act">${fige ? '' : `<button type="button" class="linklike" data-act="l-retirer" data-l="${i}" aria-label="Retirer ${esc(l.nom)}">retirer</button>`}</td></tr>`;
    }).join('');
    const total = S.lignes.reduce((s, l) => s + montantDe(l), 0);
    const gauche = `<section class="card cai-form">
      <div class="cai-f"><span class="cai-lab">Client</span>${M ? `<span class="prp-client"><b>${esc(S.client.nom)}</b> <span class="cai-faible">(il se change depuis le détail : « Changer de client »)</span></span>` : clientHtml(S, 'prp-cq')}</div>
      <div class="cai-f"><span class="cai-lab">Retrait</span><span class="prp-ligne"><input class="input" type="date" id="prp-rd" min="${AUJ()}" value="${esc(S.rd)}" aria-label="Date du retrait"><input class="input prp-h" type="time" id="prp-rh" step="300" value="${esc(S.rh)}" aria-label="Heure du retrait"></span></div>
      <div class="cai-f"><label class="cai-lab" for="prp-com">Commentaire<em>facultatif</em></label><textarea class="input cai-txt" id="prp-com" maxlength="500" rows="2">${esc(S.com)}</textarea></div>
      ${M ? '' : `<div class="cai-f"><label class="cai-lab" for="prp-bon">Bon de commande<em>facultatif</em></label><input class="input" id="prp-bon" maxlength="128" value="${esc(S.bon)}"></div>`}
      ${sansMagasin(M ? 'modifier une commande' : 'créer une commande')}</section>`;
    const cherche = fige ? '<p class="cai-aide">Commande payée : ses lignes ne changent plus (la date et le commentaire, oui).</p>'
      : `<div class="prp-cherche"><input class="input" type="search" id="prp-pq" value="${esc(S.pq)}" placeholder="${S.catLit ? 'Lecture du catalogue…' : 'Ajouter un produit : nom, 2 lettres au moins'}" aria-label="Chercher un produit" autocomplete="off">
        ${q.length >= 2 ? `<span class="prp-res">${res.length ? res.map(p => `<button type="button" data-act="l-ajouter" data-cle="${esc(p.cle)}"><b>${esc(p.nom)}${p.portion ? ' ' + esc(p.portion) : ''}</b><span class="cai-faible">${esc(p.categorie)} · ${fE(p.prix)}${p.piece ? '' : ' le kg'}</span></button>`).join('') : `<span class="cai-faible">${S.cat ? 'Aucun produit en vente ce jour-là ne correspond.' : 'Le catalogue ne se lit pas.'}</span>`}</span>` : ''}</div>
        ${S.catErr ? `<p class="cai-aide cai-ko">${esc(S.catErr)}</p>` : S.cat ? `<p class="cai-aide">${S.cat.produits.length} produits en vente le ${fD(S.rd)} (nom, TVA et prix de TF Buddy ; le prix se change ligne par ligne).</p>` : ''}`;
    const droite = `<section class="card cai-form prp-panier"><span class="cai-lab">Produits</span>${cherche}
      <table class="prp-t prp-lt"><thead><tr><th>Produit</th><th class="num">Quantité</th><th class="num">Prix</th><th class="num">Montant</th><th></th></tr></thead>
      <tbody>${lignes || '<tr><td colspan="5" class="cai-plus">Aucun produit.</td></tr>'}</tbody>
      <tfoot><tr class="cai-tot"><td colspan="3">Total TVA comprise</td><td class="num">${fE(total)}</td><td></td></tr></tfoot></table>
      <div class="cai-acts"><button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="s-ok"${st.busy ? ' disabled' : ''}>${M ? 'Enregistrer dans TF Buddy' : 'Créer dans TF Buddy'}</button>
        <button type="button" class="btn btn--ghost" data-act="s-annuler">Annuler</button></div></section>`;
    const titre = M ? `Modifier la commande n° ${S.id}` : 'Nouvelle commande';
    return `<div class="prp-tete"><button type="button" class="linklike" data-act="s-annuler">‹ Préparation</button><h2>${titre}</h2></div><div class="cai-2 prp-saisie"><div class="cai-col">${gauche}</div><div class="cai-col">${droite}</div></div>`;
  }
  function enregistrer() {
    const S = st.saisie, M = S.mode === 'modifier';
    if (!M && !S.client) { st.msg = { err: 'Choisissez le client.' }; rendre(); return; }
    if (!/^\d{4}-\d{2}-\d{2}$/.test(S.rd) || !/^\d{2}:\d{2}$/.test(S.rh)) { st.msg = { err: 'La date et l’heure du retrait.' }; rendre(); return; }
    if (!(M && S.payee) && !S.lignes.length) { st.msg = { err: 'Ajoutez au moins un produit.' }; rendre(); return; }
    const corps = { retrait: S.rd + ' ' + S.rh, commentaire: S.com.trim() };
    // Les lignes ne partent que si elles ont changé, comme le panel (customer-order-editor.js, lineValues) : changer
    // l'heure ou le commentaire ne réécrit pas les produits (04/12/2026, audit fonctionnel, part 3, confort 5).
    if (!(M && S.payee) && !(M && empreinte(S.lignes) === S.orig)) {
      corps.lignes = S.lignes.map(l => Object.assign(l.id ? { id: l.id } : { cle: l.cle }, { quantite: String(l.quantite).replace(',', '.') }, String(l.prix).trim() !== '' ? { prix: String(l.prix).replace(',', '.') } : {}));
    }
    if (M) { corps.id = S.id; } else { corps.client = S.client.id; corps.bon = S.bon.trim(); }
    st.busy = true; st.msg = null; rendre();
    post(M ? 'modifier' : 'creer', corps).then(d => {
      st.msg = { texte: M ? `Commande n° ${S.id} enregistrée dans TF Buddy.` : `Commande n° ${d.id || '?'} créée dans TF Buddy : ${d.client || S.client.nom}, retrait le ${fD(S.rd)} à ${S.rh}${d.montant != null ? ', ' + fE(d.montant) : ''}.` };
      st.saisie = null; st.filtre = 'afaire';
      if (S.rd !== st.date && window.DashCommandes && window.DashCommandes.allerJour) { window.DashCommandes.allerJour(S.rd); } else { charger(); }
    }).catch(e => { st.msg = { err: e.message, corps: e.corps || null }; })
      .finally(() => { st.busy = false; rendre(); });
  }
  let minuteClient = null;
  function chercherClients(o) {
    clearTimeout(minuteClient);
    if (o.cq.trim().length < 2) { o.clients = []; return; }
    o.clLit = true;
    minuteClient = setTimeout(() => {
      const q = o.cq.trim();
      get('clients', { q }).then(d => { if (o.cq.trim() === q) { o.clients = d.clients || []; } }).catch(e => { o.clients = []; st.msg = { err: e.message }; })
        .finally(() => { o.clLit = false; rendre(); });
    }, 250);
  }

  /* ── Le rendu et les gestes ─────────────────────────────────────────────────────────────────────────────────── */
  let rend = false;
  function rendre() {
    if (!st.el || rend) { return; }
    rend = true;
    try { rendreVraiment(); } finally { rend = false; }
  }
  function rendreVraiment() {
    const actif = document.activeElement, id = actif && st.el.contains(actif) ? actif.id || (actif.dataset.l != null ? 'l' + actif.dataset.l + actif.dataset.champ : null) : null;
    const pos = id && actif.selectionStart != null ? [actif.selectionStart, actif.selectionEnd] : null;
    st.el.innerHTML = `<div class="cai prp">${st.lit || st.busy ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${st.saisie ? pageSaisie() : pageJour()}</div>`;
    if (id) {
      const n = /^l\d+[qp]$/.test(id) ? st.el.querySelector(`[data-l="${id.slice(1, -1)}"][data-champ="${id.slice(-1)}"]`) : st.el.querySelector('#' + CSS.escape(id));
      if (n) { n.focus(); if (pos && n.setSelectionRange) { try { n.setSelectionRange(pos[0], pos[1]); } catch (e) { /* champ sans sélection */ } } }
    }
  }
  const commande = id => st.D && st.D.commandes.find(c => c.id === id);
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id != null ? +a.dataset.id : null, v = a.dataset.v;
    ev.preventDefault();
    const S = st.saisie;
    switch (act) {
      case 'relire': st.msg = null; charger(); break;
      case 'tfb-connecter': C.connecter(() => { st.msg = null; charger(); }); break;
      case 'filtre': st.filtre = v; rendre(); break;
      case 'source': st.source = v; rendre(); break;
      case 'ouvrir': st.ouvert = st.ouvert === id ? null : id; st.geste = null; rendre(); break;
      case 'statut': {
        const c = commande(id), de = +a.dataset.de, vers = +a.dataset.vers;
        ecrire('statut', { id, de, vers }, () => `Commande n° ${id}${c ? ' (' + c.client + ')' : ''} : ${vers === 5 ? 'en production' : vers === 2 ? 'prête' : 'à préparer'}.`);
        break;
      }
      case 'coup': st.coupure = { heure: st.D.reglages.heure || '16:00', fuseau: st.D.reglages.fuseau || 'Europe/Brussels' }; rendre(); break;
      case 'coup-annuler': st.coupure = null; rendre(); break;
      case 'coup-ok': {
        const G = st.D.reglages, h = st.coupure.heure;
        if (!/^\d{2}:\d{2}$/.test(h)) { st.msg = { err: 'Une heure, HH:MM.' }; rendre(); break; }
        const z = st.coupure.fuseau || G.fuseau || 'Europe/Brussels';
        // Rien de changé : la fenêtre se ferme sans écrire dans TF Buddy ni au journal (05/12/2026, audit complet, part 1, A7).
        if (G.configure && G.heure && h === G.heure && z === (G.fuseau || 'Europe/Brussels')) { st.coupure = null; rendre(); break; }
        ecrire('reglages', { heure: h, fuseau: z, version: G.version }, `Les commandes du lendemain se prennent jusqu’à ${h}${z !== 'Europe/Brussels' ? ' (heure de ' + nomFuseau(z) + ')' : ''}.`, () => { st.coupure = null; });
        break;
      }
      case 'doc-production': doc({ type: 'production' }, 'Fiche de production du ' + fD(st.date)); break;
      case 'doc-fiches': doc({ type: 'fiches' }, 'Fiches de préparation du ' + fD(st.date)); break;
      case 'doc-fiche': doc({ type: 'fiche', id }, 'Fiche de préparation n° ' + id); break;
      // Le reçu (ou la facture) du ticket d'une commande payée (04/12/2026, lot 4, audit A confort 21) : le document de la
      // Caisse, qui relit le ticket et refuse celui d'un autre magasin.
      case 'doc-recu': window.DashDoc.ouvrir({ url: st.api + '/dashboard/caisse/document?' + new URLSearchParams({ shop: st.shop, type: 'recu', id }).toString(), entetes: tfb,
        titre: 'Ticket de la commande', err: m => { st.msg = { err: m }; rendre(); } }); break;
      case 'doc-tournee': doc({ type: 'tournee', tournee: a.dataset.t }, 'Fiche de la tournée'); break;
      case 'doc-bureau': doc({ type: 'bureau', tournee: a.dataset.t, bureau: a.dataset.b, site: a.dataset.s }, 'Liste du bureau'); break;
      case 'doc-bureau-cmd': doc({ type: 'bureau-commandes', tournee: a.dataset.t, bureau: a.dataset.b, site: a.dataset.s }, 'Commandes du bureau'); break;
      case 'nouvelle': nouvelleSaisie(); break;
      case 'modifier': modifierSaisie(id); break;
      case 'g-client': st.geste = { id, type: 'client', client: null, cq: '', clients: [] }; rendre(); break;
      case 'g-bon': { const c = commande(id); st.geste = { id, type: 'bon', bon: c && c.bon || '' }; rendre(); break; }
      case 'g-suppr': st.geste = { id, type: 'suppr' }; rendre(); break;
      case 'g-annuler': st.geste = null; rendre(); break;
      case 'g-ok': {
        const g = st.geste, c = commande(g.id);
        if (g.type === 'bon') { ecrire('bon', { id: g.id, bon: g.bon.trim() }, g.bon.trim() ? `Bon de commande « ${g.bon.trim()} » inscrit sur la commande n° ${g.id}.` : `Bon de commande retiré de la commande n° ${g.id}.`, () => { st.geste = null; }); }
        else if (g.type === 'suppr') { ecrire('supprimer', { id: g.id }, `Commande n° ${g.id}${c ? ' de ' + c.client : ''} supprimée dans TF Buddy.`, () => { st.geste = null; st.ouvert = null; }); }
        else if (g.client) { ecrire('client', { id: g.id, client: g.client.id }, `Commande n° ${g.id} : le client est maintenant ${g.client.nom}.`, () => { st.geste = null; }); }
        break;
      }
      case 'cl-choisir': { const o = S || st.geste; if (o) { o.client = (o.clients || []).find(r => r.id === id) || null; rendre(); } break; }
      case 'cl-changer': { const o = S || st.geste; if (o) { o.client = null; rendre(); } break; }
      case 'l-ajouter': {
        const p = S && S.cat && S.cat.produits.find(x => x.cle === a.dataset.cle);
        if (!p) { break; }
        const deja = S.lignes.find(l => !l.id && l.cle === p.cle);
        if (deja) { const n = nombre(deja.quantite); deja.quantite = String((n > 0 ? n : 0) + 1); }
        else { S.lignes.push({ id: null, cle: p.cle, nom: p.nom, portion: p.portion, piece: p.piece, quantite: '1', base: p.prix, prix: '' }); }
        S.pq = ''; rendre(); const i = st.el.querySelector('#prp-pq'); if (i) { i.focus(); }
        break;
      }
      case 'l-retirer': if (S) { S.lignes.splice(+a.dataset.l, 1); rendre(); } break;
      case 's-ok': enregistrer(); break;
      case 's-annuler': st.saisie = null; st.msg = null; rendre(); break;
    }
  }
  function saisie(ev) {
    const t = ev.target, val = t.value, S = st.saisie, change = ev.type === 'change';
    // Tout se lit à la frappe ; « change » ne sert qu'à la date du retrait (il part aussi quand le rendu retire le champ).
    if (change && t.id !== 'prp-rd') { return; }
    if (t.id === 'prp-q') { st.q = val; rendre(); return; }
    if (t.id === 'prp-coup' && st.coupure) { st.coupure.heure = val; return; }
    if (t.id === 'prp-fuseau' && st.coupure) { st.coupure.fuseau = val; return; }
    if (t.id === 'prp-gbon' && st.geste) { st.geste.bon = val; return; }
    if (t.id === 'prp-gcq' && st.geste) { st.geste.cq = val; chercherClients(st.geste); rendre(); return; }
    if (!S) { return; }
    if (t.id === 'prp-cq') { S.cq = val; chercherClients(S); rendre(); return; }
    if (t.id === 'prp-pq') { S.pq = val; rendre(); return; }
    if (t.id === 'prp-com') { S.com = val; return; }
    if (t.id === 'prp-bon') { S.bon = val; return; }
    if (t.id === 'prp-rh') { S.rh = val; return; }
    if (t.id === 'prp-rd') { if (change && /^\d{4}-\d{2}-\d{2}$/.test(val) && val !== S.rd) { S.rd = val; S.cat = null; catalogue(); rendre(); } return; }
    if (t.dataset.l != null) {
      const l = S.lignes[+t.dataset.l];
      if (l) { if (t.dataset.champ === 'q') { l.quantite = val; } else { l.prix = val; } rendre(); }
    }
  }
  function touche(ev) {
    const t = ev.target;
    if (ev.key === 'Enter' && t.id === 'prp-pq' && st.saisie) {
      const b = st.el.querySelector('.prp-res [data-act="l-ajouter"]'); if (b) { ev.preventDefault(); b.click(); }
    }
    if (ev.key === 'Enter' && (t.id === 'prp-gbon' || t.id === 'prp-coup')) { ev.preventDefault(); const b = st.el.querySelector(t.id === 'prp-coup' ? '[data-act="coup-ok"]' : '[data-act="g-ok"]'); if (b) { b.click(); } }
    if (ev.key === 'Escape' && (st.geste || st.coupure)) { st.geste = null; st.coupure = null; rendre(); }
  }

  window.DashPrepa = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onCompte = o.onCompte || st.onCompte;
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: null, err: null, msg: null, ouvert: null, geste: null, coupure: null, saisie: null, date: null, filtre: 'afaire', source: '', q: '' });
        st.el = document.createElement('div'); st.el.className = 'cai-module prp-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie); st.el.addEventListener('keydown', touche);
      }
      const d = /^\d{4}-\d{2}-\d{2}$/.test(o.date || '') ? o.date : AUJ();
      if (d !== st.date) { st.date = d; st.D = null; st.ouvert = null; st.geste = null; st.coupure = null; rendre(); charger(); } else { rendre(); }
      return st.el;
    },
    nouvelle() { if (st.el) { nouvelleSaisie(); } },
    relire() { if (st.el && !st.saisie) { charger(); } },
    /** Ouvrir une commande du jour regardé (depuis la Liste) : tous les filtres levés, son détail et ses pas d'état. */
    ouvrirCommande(id) { if (st.el) { st.saisie = null; st.geste = null; st.viser = +id; if (!st.lit) { viser(); } } },
    occupe: () => !!(st.saisie || st.geste || st.coupure || st.busy),
  };
})();
