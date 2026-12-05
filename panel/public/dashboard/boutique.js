/* Dashboard magasin › Marketing › Boutique en ligne (03/12/2026, module 9 du transfert de TF Buddy ; Sam : « fais tout »).
 * Les pages webshop du panel TF Buddy, en deux onglets, et un troisième (Produits, 05/12/2026) :
 *   - RÉGLAGES : le retrait sur place et la livraison (jours, horaires, heure limite, délai, commandes par créneau, durée,
 *     créneaux, « Créer selon les horaires »), le fuseau horaire, les exceptions par date, les réductions par jour de
 *     retrait, les restrictions de retrait par produit, catégorie ou groupe, la boîte e-mail du magasin (SMTP, e-mail de
 *     test). Chaque bloc s'enregistre seul, comme au panel ;
 *   - PAIEMENTS : le compte Stripe du magasin (vendeur, environnement, statut, encaissement, virements), « Actualiser le
 *     statut », « Connecter Stripe » ou « Poursuivre la configuration » après la confirmation du vendeur ;
 *   - PRODUITS (05/12/2026, maquette docs/maquettes/webshop-produits ; panel/src/boutique_produits.php) : un seul tableau,
 *     catégorie › produits. Le réseau se lit (gamme, obligatoire, Webshop, Retrait, Bureau : « oui » ou un tiret, jamais un
 *     interrupteur) ; le magasin n'a qu'un geste, « En vente ici », qui sort le produit de SA caisse et de SON webshop,
 *     après une confirmation sur la ligne. Un produit obligatoire a son interrupteur grisé. La page n'envoie que le
 *     produit et « vendre ou non » : la route et le corps de l'écriture sont bâtis au serveur, qui relit les autres
 *     magasins avant et après. Pas au téléphone.
 * Les demandes de livraison (le troisième onglet jusqu'au 03/12/2026) sont dans Livraison › Bureaux, avec la copie du
 * cockpit : un seul endroit (audit des doublons, doublon 2 ; clients.js, blocHorsZone).
 * Tout se lit et s'écrit dans TF Buddy avec le compte du magasin (panel/src/boutique_tfb.php, GET /dashboard/boutique/
 * {reglages, paiements, produits}, POST /dashboard/boutique/…). Le mot de passe SMTP n'est lu dans son champ qu'à l'envoi,
 * jamais gardé. Les classes de mise en page sont celles de la Caisse (caisse.css, .cai-*), plus boutique.css (.btq-*).
 * Sobre : pas de badge, la couleur du texte dit l'état.
 *
 * `window.DashBoutique.racine(shop, {apiBase, onglet, onOnglet, intention, aller})` rend l'élément du module, gardé d'un rendu à
 * l'autre ; `relire()` relit l'onglet ouvert.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const maj = window.DashTfb.maj;
  const ONGLETS = [['reglages', 'Réglages'], ['paiements', 'Paiements'], ['produits', 'Produits']];
  const JOURS = [[1, 'lun'], [2, 'mar'], [3, 'mer'], [4, 'jeu'], [5, 'ven'], [6, 'sam'], [7, 'dim']];
  const JOURS_L = { 1: 'lundi', 2: 'mardi', 3: 'mercredi', 4: 'jeudi', 5: 'vendredi', 6: 'samedi', 7: 'dimanche' };
  const MODES = { collect: ['retrait', 'Retrait sur place', 'le retrait'], delivery: ['livraison', 'Livraison', 'la livraison'] };
  const CIBLES = [['product', 'Produit', 'produits'], ['category', 'Catégorie', 'categories'], ['category_group', 'Groupe de catégories', 'groupes']];
  const FUSEAU_REGIONS = { Europe: 'Europe', Africa: 'Afrique', America: 'Amérique', Antarctica: 'Antarctique', Arctic: 'Arctique', Asia: 'Asie', Atlantic: 'Atlantique',
    Australia: 'Australie', Indian: 'Océan Indien', Pacific: 'Pacifique', UTC: 'Temps universel' };
  const STRIPE = { not_started: ['Non connecté', 'cai-faible'], pending: ['Configuration ou vérification en cours', 'cai-att'], ready: ['Compte prêt', 'cai-ok'],
    restricted: ['Compte limité', 'cai-ko'], unavailable: ['Indisponible', 'cai-faible'] };

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'reglages', onOnglet: null, lecture: false,
    D: {}, err: {}, lit: {}, msg: null, B: null, bmsg: {}, occ: {}, rs: null, rsSuppr: null, rsQ: '', confirme: false, relance: false, stripe: null, copie: null,
    Bgarde: null, relireQ: false, aller: null,
    // Produits : la recherche, le filtre, les catégories repliées, la ligne à confirmer, l'écriture en cours, son message.
    P: { q: '', filtre: 'tous', replie: {}, conf: null, occ: null, msg: null } };
  // Le jour à Bruxelles, pas en UTC (05/12/2026, audit complet, part 8, B14).
  const aujBxl = () => new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Brussels' });

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { shopNombre: true, expire: 'post' });
  const { get, post } = C;

  const CH = { reglages: '/dashboard/boutique/reglages', paiements: '/dashboard/boutique/paiements', produits: '/dashboard/boutique/produits' };
  function lire(cle, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    // Après une reconnexion, la saisie gardée revient (05/12/2026, audit complet, part 8, B8).
    return get(CH[cle]).then(d => { st.D[cle] = d; if (cle === 'reglages') { st.B = d && d.ok && st.Bgarde ? st.Bgarde : brouillon(d); if (d && d.ok && st.Bgarde) { st.Bgarde = null; st.msg = { texte: 'Vos saisies sont gardées : enregistrez chaque bloc modifié.' }; } } return d; })
      .catch(e => { st.err[cle] = e.message; st.D[cle] = e.corps && e.corps.refus ? e.corps : undefined; if (!st.D[cle]) { delete st.D[cle]; } })
      .finally(() => { delete st.lit[cle]; rendre(); if (cle === 'paiements' && st.stripe === 'retour') { st.stripe = null; stripe('actualiser'); } });
  }
  // En lecture (le téléphone), les réglages et les paiements, sur une page.
  const charger = force => (st.lecture ? Promise.all([lire('reglages', force), lire('paiements', force)]) : lire(st.onglet, force));

  /** Le brouillon des réglages : une copie que les champs modifient, rendue telle quelle d'un rendu à l'autre. */
  function brouillon(d) {
    if (!d || !d.ok) { return null; }
    const c = x => JSON.parse(JSON.stringify(x));
    const mode = m => Object.assign(c(m), { limite: m.limite || '', debut: m.debut || '', fin: m.fin || '' });
    return { collect: mode(d.retrait), delivery: mode(d.livraison), fuseau: d.fuseau, exceptions: c(d.exceptions || []),
      remises: d.remises ? c(d.remises) : null, mail: d.mail ? c(d.mail) : null };
  }

  /* ── Les morceaux de page ───────────────────────────────────────────────────────────────────── */
  const attente = t => C.attente(t);
  function message() {
    if (st.relireQ) {
      return `<div class="cai-msg cai-att btq-question" role="alertdialog" aria-label="Relire et perdre vos saisies ?"><span>Relire depuis TF Buddy ? Vos saisies pas encore enregistrées seront perdues.</span>
        <span class="cai-btns"><button type="button" class="btn btn--sm" data-act="relire-non">Garder mes saisies</button><button type="button" class="btn btn--ghost btn--sm" data-act="relire-oui">Relire quand même</button></span></div>`;
    }
    const m = st.msg;
    if (!m) { return ''; }
    return `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}">${esc(maj(m.err || m.texte))}</div>`;
  }
  function refus(D, err, quoi) {
    // Le compte d'un autre magasin (04/12/2026, E17) : le serveur le dit, son texte est montré tel quel.
    const texte = D && D.refus && /autre magasin/.test(D.texte || '') ? D.texte : D && D.refus ? `TF Buddy n’ouvre ${quoi} qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS) pour les lire et les modifier ici.`
      : (D && (D.texte || D.error)) || err || ('TF Buddy ne donne pas ' + quoi + '.');
    return C.refus(maj(texte), D && D.refus);
  }
  function pret(cle, quoi) {
    const D = st.D[cle];
    if (!D && !st.err[cle]) { return [null, attente('Lecture ' + quoi + ' dans TF Buddy…')]; }
    if (!D || !D.ok) { return [null, refus(D, st.err[cle], quoi)]; }
    return [D, null];
  }
  function tete(outils) {
    return `<div class="cai-tete"><nav class="page-tabs cai-tabs" aria-label="Onglets">${ONGLETS.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === st.onglet ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}</button>`).join('')}</nav><div class="cai-outils">${outils || ''}</div></div>`;
  }
  /** Le pied d'un bloc : son message, son bouton. */
  function pied(bloc, lib, extra) {
    const m = st.bmsg[bloc];
    const occ = st.occ[bloc];
    return `<div class="btq-pied">${m ? `<p class="cai-aide ${m.err ? 'cai-ko' : 'cai-ok'}" role="status">${esc(maj(m.err || m.texte))}</p>` : '<span></span>'}
      <span class="cai-btns">${extra || ''}<button type="button" class="btn btn--sm${occ ? ' is-busy' : ''}" data-act="enregistrer" data-bloc="${bloc}"${occ ? ' disabled' : ''}>${lib}</button></span></div>`;
  }
  const bloc = (id, titre, etat, corps, large) => `<section class="card btq-bloc${large ? ' btq-large' : ''}" data-bloc="${id}"><div class="btq-bt"><h3 class="cai-titre2">${titre}</h3>${etat ? `<span class="btq-etat">${etat}</span>` : ''}</div>${corps}</section>`;
  const heure = (champ, v, lab, extra) => `<input type="time" class="cai-date btq-h" data-b="${champ}" value="${esc(v || '')}"${lab ? ` aria-label="${esc(lab)}"` : ''}${extra || ''}>`;
  const nombre = (champ, v, min, max, lab) => `<input type="number" class="cai-date btq-n" data-b="${champ}" value="${esc(v == null ? '' : v)}" min="${min}" max="${max}" step="1" aria-label="${esc(lab)}">`;

  /* ── Réglages ───────────────────────────────────────────────────────────────────────────────── */
  function etatMode(m) {
    if (!m.actif) { return '<span class="cai-faible">Coupé tous les jours</span>'; }
    const j = m.jours.map(x => JOURS_L[x]);
    return j.length ? `<span class="cai-ok">Ouvert ${esc(j.join(', '))}</span>${m.debut && m.fin ? ` <span class="cai-faible">· ${esc(m.debut)} – ${esc(m.fin)}</span>` : ''}` : '<span class="cai-att">Aucun jour coché</span>';
  }
  function blocMode(k) {
    const m = st.B[k], [cle, titre, le] = MODES[k];
    const p = k + '.';
    const cr = m.creneaux.map((c, i) => `<div class="btq-cr">${heure(p + 'creneaux.' + i + '.debut', c.debut, 'Début du créneau')}<span class="cai-faible">–</span>${heure(p + 'creneaux.' + i + '.fin', c.fin, 'Fin du créneau')}
      <button type="button" class="linklike btq-x" data-act="cr-ote" data-mode="${k}" data-i="${i}" aria-label="Retirer ce créneau">Retirer</button></div>`).join('');
    const corps = `<label class="cai-case btq-on"><input type="checkbox" data-b="${p}actif"${m.actif ? ' checked' : ''}> Proposer ${le} dans la boutique en ligne</label>
      <div class="btq-f"><span class="cai-lab">Jours</span><div class="btq-jours">${JOURS.map(([n, l]) => `<label class="btq-jour${m.jours.includes(n) ? ' is-on' : ''}"><input type="checkbox" data-b="${p}jour" value="${n}"${m.jours.includes(n) ? ' checked' : ''}>${l}</label>`).join('')}</div>
        <span class="cai-aide">Les jours non cochés sont fermés, sauf exception.</span></div>
      <div class="btq-grille">
        <div class="btq-f"><span class="cai-lab">Remise de … à …</span><span class="btq-ligne">${heure(p + 'debut', m.debut, 'Remise à partir de')}<span class="cai-faible">–</span>${heure(p + 'fin', m.fin, 'Remise jusqu’à')}</span></div>
        <div class="btq-f"><span class="cai-lab">Commandes pour aujourd’hui jusqu’à <em>vide : pas de limite</em></span>${heure(p + 'limite', m.limite, 'Heure limite')}</div>
        <div class="btq-f"><span class="cai-lab">Délai minimum <em>heures</em></span>${nombre(p + 'delai', m.delai, 0, 720, 'Délai minimum en heures')}</div>
        <div class="btq-f"><span class="cai-lab">Commandes par créneau</span>${nombre(p + 'capacite', m.capacite, m.actif ? 1 : 0, 100000, 'Commandes par créneau')}</div>
        <div class="btq-f"><span class="cai-lab">Durée des créneaux <em>minutes</em></span>${nombre(p + 'duree', m.duree, 5, 1440, 'Durée des nouveaux créneaux en minutes')}</div>
      </div>
      <div class="btq-f"><span class="cai-lab">Créneaux proposés <em>${m.creneaux.length}</em></span>
        <div class="btq-crs">${cr || '<span class="cai-faible">Aucun créneau.</span>'}</div>
        <span class="cai-acts"><button type="button" class="linklike" data-act="cr-ajout" data-mode="${k}">Ajouter un créneau</button><span class="cai-faible">·</span><button type="button" class="linklike" data-act="cr-generer" data-mode="${k}">Créer selon les horaires</button></span>
        <span class="cai-aide">Seuls les créneaux compris dans les horaires du jour sont proposés aux clients ; les autres peuvent servir aux exceptions.</span></div>
      ${pied(k, 'Enregistrer ' + le)}`;
    return bloc(k, titre, etatMode(m), corps);
  }
  function blocFuseau(D) {
    const z = st.B.fuseau;
    const L = D.fuseaux.includes(z) ? D.fuseaux : [z].concat(D.fuseaux);
    // Toutes les zones (04/12/2026, lot 4, confort 12), rangées par région dans l'ordre reçu (Europe d'abord).
    const R = [];
    L.forEach(x => { const r = x.includes('/') ? x.split('/')[0] : 'Autres'; let g = R.find(y => y[0] === r); if (!g) { g = [r, []]; R.push(g); } g[1].push(x); });
    // « Europe · Brussels », « Amérique · Toronto » : la région reste lisible quand la liste est fermée.
    const opt = x => { const r = x.includes('/') ? x.split('/')[0] : ''; const v = (r ? x.slice(x.indexOf('/') + 1) : x).replace(/_/g, ' ').replace(/\//g, ' / ');
      return `<option value="${esc(x)}"${x === z ? ' selected' : ''}>${esc(r ? (FUSEAU_REGIONS[r] || r) + ' · ' + v : v)}</option>`; };
    return bloc('fuseau', 'Fuseau horaire', D.fuseauLu ? '' : '<span class="cai-att">Pas encore enregistré</span>',
      `<div class="btq-f"><select class="cai-date" data-b="fuseau" aria-label="Fuseau horaire du magasin">${R.map(([r, X]) => `<optgroup label="${esc(FUSEAU_REGIONS[r] || r)}">${X.map(opt).join('')}</optgroup>`).join('')}</select>
        <span class="cai-aide">Les horaires de la boutique sont à l’heure locale du magasin.</span></div>${pied('fuseau', 'Enregistrer le fuseau')}`);
  }
  function blocExceptions() {
    const E = st.B.exceptions;
    const choix = (champ, v) => `<select class="cai-date" data-b="${champ}"><option value=""${v == null ? ' selected' : ''}>Selon la semaine</option><option value="1"${v === true ? ' selected' : ''}>Ouvert</option><option value="0"${v === false ? ' selected' : ''}>Fermé</option></select>`;
    const lignes = E.map((e, i) => {
      const p = 'exceptions.' + i + '.', ferme = e.type === 'closed';
      const mode = (k, lib) => ferme ? `<td class="cai-faible">${lib} ${k === 'livraison' ? 'fermée' : 'fermé'}</td>` : `<td><span class="btq-ligne">${choix(p + k, e[k])} ${heure(p + k + 'Debut', e[k + 'Debut'], lib + ' à partir de')}<span class="cai-faible">–</span>${heure(p + k + 'Fin', e[k + 'Fin'], lib + ' jusqu’à')}</span></td>`;
      return `<tr><td><input type="date" class="cai-date" data-b="${p}date" value="${esc(e.date)}" min="${esc(e.date && e.date < aujBxl() ? e.date : aujBxl())}" aria-label="Date"></td>
        <td><select class="cai-date" data-b="${p}type"><option value="closed"${ferme ? ' selected' : ''}>Fermé</option><option value="custom"${ferme ? '' : ' selected'}>Réglages du jour</option></select></td>
        <td><input type="text" class="cai-date btq-motif" data-b="${p}motif" value="${esc(e.motif)}" maxlength="200" placeholder="Jour férié, dimanche ouvert…" aria-label="Motif"></td>
        ${mode('retrait', 'Retrait')}${mode('livraison', 'Livraison')}
        <td class="cai-act"><button type="button" class="linklike" data-act="ex-ote" data-i="${i}">Retirer</button></td></tr>`;
    }).join('');
    const corps = `<p class="cai-aide">Fermez un jour férié, ou ouvrez exceptionnellement (un dimanche, par exemple). Les horaires vides reprennent ceux de la semaine.</p>
      ${E.length ? `<div class="table-scroll"><table class="cai-mini btq-ex"><thead><tr><th>Date</th><th>Type</th><th>Motif</th><th>Retrait</th><th>Livraison</th><th></th></tr></thead><tbody>${lignes}</tbody></table></div>` : '<p class="cai-faible btq-rien">Aucune exception.</p>'}
      ${pied('exceptions', 'Enregistrer les exceptions', '<button type="button" class="btn btn--ghost btn--sm" data-act="ex-ajout">Ajouter une exception</button>')}`;
    const a = aujBxl(), n = E.filter(e => e.date >= a).length;
    return bloc('exceptions', 'Exceptions par date', E.length ? `<span class="cai-faible">${n} à venir</span>` : '', corps, true);
  }
  function blocRemises() {
    const R = st.B.remises;
    if (!R) { return bloc('remises', 'Réductions par jour de retrait', '', '<p class="cai-aide cai-ko">TF Buddy ne rend pas les réductions par jour. Relisez dans un instant.</p>'); }
    const n = R.filter(r => +r.pourcent > 0).length;
    const corps = `<table class="cai-mini btq-rem"><thead><tr><th>Jour</th><th class="num">Réduction</th><th class="num">Panier minimum</th></tr></thead><tbody>
      ${R.map((r, i) => `<tr><td>${esc(maj(r.nom))}</td><td class="num"><span class="btq-ligne btq-droite"><input type="number" class="cai-date btq-n" data-b="remises.${i}.pourcent" value="${esc(r.pourcent)}" min="0" max="100" step="0.5" aria-label="Réduction du ${esc(r.nom)} en %"> %</span></td>
        <td class="num"><span class="btq-ligne btq-droite"><input type="number" class="cai-date btq-n" data-b="remises.${i}.minimum" value="${esc(r.minimum)}" min="0" step="0.01" aria-label="Panier minimum du ${esc(r.nom)} en euros"> €</span></td></tr>`).join('')}
      </tbody></table>
      <p class="cai-aide">Le jour est celui du retrait ou de la livraison. Le minimum se calcule sur le panier brut après les autres réductions ; la réduction du jour ne se cumule pas avec les promotions, formules ou bons.</p>
      ${pied('remises', 'Enregistrer les réductions')}`;
    return bloc('remises', 'Réductions par jour de retrait', n ? `<span class="cai-ok">${n} jour${n > 1 ? 's' : ''} avec réduction</span>` : '<span class="cai-faible">Aucune réduction</span>', corps);
  }
  const rsNorm = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
  /** La recherche dans la liste des éléments, appliquée sur place (le champ garde le curseur ; pas de nouveau rendu). */
  function rsFiltrer(champ) {
    st.rsQ = champ.value;
    const q = rsNorm(st.rsQ), sel = st.el.querySelector('[data-rs="cible"]');
    if (!sel) { return; }
    let n = 0, seul = null;
    Array.from(sel.options).forEach(o => { if (!o.value) { return; } const vu = q === '' || rsNorm(o.textContent).includes(q) || o.selected; o.hidden = !vu; if (vu) { n++; seul = o; } });
    // Un seul élément correspond : il est choisi.
    if (q !== '' && n === 1 && seul && !seul.selected) { seul.selected = true; garder(); }
  }
  function blocRestrictions(D) {
    const K = D.restrictions;
    if (!K) { return bloc('restrictions', 'Restrictions de retrait', '', '<p class="cai-aide cai-ko">TF Buddy ne rend pas les restrictions de retrait. Relisez dans un instant.</p>', true); }
    const f = st.rs || { id: null, type: 'product', cible: '', heure: '', creneau: '' };
    const liste = (CIBLES.find(c => c[0] === f.type) || CIBLES[0])[2];
    // Chercher dans la liste (04/12/2026, lot 4, confort 16 : des centaines de produits) : le champ ne retient que les
    // options qui contiennent le texte, sans accents ni casse ; l'élément choisi reste visible.
    const Lc = K[liste] || [], q = rsNorm(st.rsQ);
    const cache = x => q !== '' && !rsNorm(x.nom).includes(q) && String(x.id) !== String(f.cible);
    const chercher = Lc.length > 12 ? `<input type="search" class="cai-date btq-rs-q" data-champ="rsq" value="${esc(st.rsQ)}" placeholder="Chercher parmi ${Lc.length}…" aria-label="Chercher un élément" autocomplete="off">` : '';
    const lignes = K.liste.map(r => `<tr${f.id === r.id ? ' class="cai-ouv"' : ''}><td>${esc(r.typeNom)}</td><td>${esc(r.nom)}</td><td class="num">${esc(r.heure || '—')}</td><td>${esc(r.creneauNom || '—')}</td>
      <td class="cai-act">${st.rsSuppr === r.id ? `<span class="cai-ko">Supprimer ?</span><button type="button" class="linklike" data-act="rs-suppr-oui" data-id="${r.id}">Oui</button><button type="button" class="linklike" data-act="rs-suppr-non">Non</button>`
        : `<button type="button" class="linklike" data-act="rs-modif" data-id="${r.id}">Modifier</button><button type="button" class="linklike" data-act="rs-suppr" data-id="${r.id}">Supprimer</button>`}</td></tr>`).join('');
    const form = `<div class="btq-rs-form">
      <label class="btq-f"><span class="cai-lab">Type</span><select class="cai-date" data-rs="type">${CIBLES.map(([k, l]) => `<option value="${k}"${k === f.type ? ' selected' : ''}>${l}</option>`).join('')}</select></label>
      <div class="btq-f btq-rs-cible"><span class="cai-lab">Élément</span><span class="btq-rs-choix">${chercher}<select class="cai-date" data-rs="cible" aria-label="Élément"><option value="">Choisir…</option>${Lc.map(x => `<option value="${x.id}"${String(x.id) === String(f.cible) ? ' selected' : ''}${cache(x) ? ' hidden' : ''}>${esc(x.nom)}</option>`).join('')}</select></span></div>
      <label class="btq-f"><span class="cai-lab">Heure limite</span><input type="time" class="cai-date btq-h" data-rs="heure" value="${esc(f.heure)}"></label>
      <label class="btq-f"><span class="cai-lab">Premier créneau du lendemain</span><select class="cai-date" data-rs="creneau"><option value="">Choisir…</option>${K.creneaux.map(x => `<option value="${x.id}"${String(x.id) === String(f.creneau) ? ' selected' : ''}>${esc(x.nom)}</option>`).join('')}</select></label>
      </div>`;
    const corps = `<p class="cai-aide">Après l’heure limite, l’élément ne se retire demain qu’à partir du créneau choisi. Les règles se cumulent : le créneau le plus tardif l’emporte. Le retrait le jour même, les dates suivantes et la livraison ne sont pas concernés.</p>
      ${K.liste.length ? `<div class="table-scroll"><table class="cai-mini"><thead><tr><th>Type</th><th>Élément</th><th class="num">Heure limite</th><th>Premier créneau le lendemain</th><th></th></tr></thead><tbody>${lignes}</tbody></table></div>` : '<p class="cai-faible btq-rien">Aucune restriction de retrait.</p>'}
      <p class="cai-lab btq-st">${f.id ? 'Modifier la restriction' : 'Nouvelle restriction'}</p>${form}
      ${pied('restrictions', f.id ? 'Enregistrer la restriction' : 'Ajouter la restriction', f.id ? '<button type="button" class="linklike" data-act="rs-annuler">Annuler</button>' : '')}`;
    return bloc('restrictions', 'Restrictions de retrait', K.liste.length ? `<span class="cai-faible">${K.liste.length} règle${K.liste.length > 1 ? 's' : ''}</span>` : '', corps, true);
  }
  function blocMail(D) {
    const M = st.B.mail;
    if (!M) { return bloc('mail', 'Boîte e-mail du magasin', '', '<p class="cai-aide cai-ko">TF Buddy ne rend pas les réglages de la boîte e-mail. Relisez dans un instant.</p>'); }
    const t = (champ, v, lab, type, extra) => `<label class="btq-f"><span class="cai-lab">${lab}</span><input type="${type || 'text'}" class="cai-date" data-b="mail.${champ}" value="${esc(v)}"${extra || ''}></label>`;
    const etat = M.configuree ? (M.active ? '<span class="cai-ok">Les messages partent de la boîte du magasin</span>' : '<span class="cai-faible">Coupée : la boîte de TF Buddy sert</span>') : '<span class="cai-faible">Pas configurée : la boîte de TF Buddy sert</span>';
    const testable = M.configuree && M.active;
    const corps = `<label class="cai-case btq-on"><input type="checkbox" data-b="mail.active"${M.active ? ' checked' : ''}> Envoyer les messages de la boutique depuis la boîte du magasin</label>
      <div class="btq-grille btq-grille-mail">
        ${t('serveur', M.serveur, 'Serveur SMTP', 'text', ' placeholder="smtp.exemple.be" autocomplete="off"')}
        <label class="btq-f"><span class="cai-lab">Port</span><input type="number" class="cai-date btq-n" data-b="mail.port" value="${esc(M.port)}" min="1" max="65535"></label>
        <label class="btq-f"><span class="cai-lab">Chiffrement</span><select class="cai-date" data-b="mail.chiffrement">${D.chiffrements.map(c => `<option value="${c.cle}"${c.cle === M.chiffrement ? ' selected' : ''}>${esc(c.nom)}</option>`).join('')}</select></label>
        ${t('utilisateur', M.utilisateur, 'Nom d’utilisateur', 'text', ' autocomplete="off"')}
        <label class="btq-f"><span class="cai-lab">Mot de passe SMTP</span><input type="password" class="cai-date" data-mdp="1" value="" autocomplete="new-password" placeholder="${M.configuree ? 'Enregistré (vide : inchangé)' : 'Obligatoire la première fois'}"></label>
        ${t('expediteur', M.expediteur, 'Adresse d’expédition', 'email', ' autocomplete="off"')}
        ${t('nom', M.nom, 'Nom de l’expéditeur')}
        ${t('reponse', M.reponse, 'Adresse de réponse <em>facultative</em>', 'email', ' autocomplete="off"')}
      </div>
      <p class="cai-aide">Le mot de passe est envoyé à TF Buddy ; il n’est ni gardé au cockpit ni réaffiché.</p>
      ${pied('mail', 'Enregistrer la boîte', `<button type="button" class="btn btn--ghost btn--sm${st.occ.test ? ' is-busy' : ''}" data-act="mail-test"${testable && !st.occ.test ? '' : ' disabled'} title="${testable ? 'TF Buddy envoie un e-mail à l’adresse d’expédition' : 'Activez la boîte et enregistrez-la d’abord'}">Envoyer un e-mail de test</button>`)}`;
    return bloc('mail', 'Boîte e-mail du magasin', etat, corps);
  }
  function pageReglages() {
    const [D, x] = pret('reglages', 'les réglages de la boutique en ligne');
    if (!D) { return tete('') + x; }
    if (!st.B) { st.B = brouillon(D); }
    const avert = D.configure ? '' : '<div class="cai-msg cai-att">Le magasin n’a pas encore d’horaires dans TF Buddy : complétez le retrait ou la livraison pour que les clients puissent choisir un créneau.</div>';
    return tete('<span class="cai-aide">Chaque bloc s’enregistre seul, dans TF Buddy.</span>') + avert
      + `<div class="btq-cols">${blocMode('collect')}${blocMode('delivery')}</div>${blocExceptions()}${blocRestrictions(D)}
      <div class="btq-cols">${blocRemises()}<div class="btq-pile">${blocFuseau(D)}${blocMail(D)}</div></div>`;
  }

  /* ── Paiements ──────────────────────────────────────────────────────────────────────────────── */
  function pagePaiements() {
    const [D, x] = pret('paiements', 'les paiements de la boutique en ligne');
    const outils = D ? `<button type="button" class="btn btn--ghost btn--sm${st.occ.stripe === 'actualiser' ? ' is-busy' : ''}" data-act="stripe" data-v="actualiser"${D.peutActualiser && !st.occ.stripe ? '' : ' disabled'}>Actualiser le statut</button>` : '';
    if (!D) { return tete('') + x; }
    const [lib, cls] = STRIPE[D.statut] || STRIPE.unavailable;
    const oui = v => v == null ? '<span class="cai-faible">Non disponible</span>' : (v ? '<span class="cai-ok">Activé</span>' : '<span class="cai-faible">Désactivé</span>');
    const v = D.vendeur || {};
    const env = D.environnement === 'live' ? 'Réel' : D.environnement === 'test' ? '<span class="cai-att">Test — aucun paiement réel</span>' : '<span class="cai-faible">Non disponible</span>';
    const rangs = [['Vendeur', v.nom ? `${esc(v.nom)}<span class="sub">${esc([v.tva, v.pays, v.email].filter(Boolean).join(' · '))}</span>` : '<span class="cai-faible">Non renseigné dans la fiche du magasin</span>'],
      ['Environnement', env], ['Statut du compte', `<span class="${cls}">${lib}</span>`], ['Encaissement des paiements', oui(D.encaissement)], ['Virements Stripe', oui(D.virements)]];
    const notes = [];
    if (D.statut === 'ready') { notes.push(D.caisseEnLigne ? '<p class="cai-aide cai-ok">Les paiements par carte sont ouverts dans la boutique ; Stripe confirme le paiement de chaque commande.</p>' : '<p class="cai-aide">Le compte Stripe est prêt. L’administrateur de TF Buddy doit encore configurer les notifications de paiement pour ouvrir le paiement des commandes.</p>'); }
    if (D.aCompleter) { notes.push('<p class="cai-aide cai-att">Stripe demande des informations supplémentaires : poursuivez la configuration pour les compléter.</p>'); }
    if (D.raison) { notes.push(`<p class="cai-aide cai-ko">${esc(maj(D.raison))}.</p>`); }
    if (D.reprise) { notes.push(`<p class="cai-aide cai-att">Que faire ensuite : ${esc(D.reprise.raison || 'actualisez le statut')}.${D.reprise.reference ? ` <span class="cai-faible">Référence à donner à l’administrateur : ${esc(D.reprise.reference)}.</span>` : ''}</p>`); }
    // « Copier les détails pour le support » (04/12/2026, lot 4, confort 14) : le résumé limité que compose le serveur
    // (magasin, environnement, référence, état, raison), seulement quand il y a quelque chose à reprendre, comme au panel.
    if (D.support) {
      const c = st.copie;
      notes.push(`<p class="cai-aide btq-support"><button type="button" class="linklike" data-act="stripe-copier">Copier les détails pour le support</button>
        ${c === 'ok' ? '<span class="cai-ok">Copiés : transmettez-les à l’administrateur de TF Buddy.</span>' : '<span class="cai-faible">sans clé ni mot de passe ; la copie n’envoie rien</span>'}</p>
        ${c === 'manuel' ? `<textarea class="cai-date btq-support-t" rows="5" readonly aria-label="Détails pour le support">${esc(D.support)}</textarea><p class="cai-aide cai-att">La copie automatique n’a pas marché : sélectionnez le texte et copiez-le.</p>` : ''}`);
    }
    const relancer = D.reprise && /reject|rejet/i.test(D.reprise.type || '');
    const connecter = D.peutConnecter ? `<div class="btq-stripe-go">
        <label class="cai-case"><input type="checkbox" data-champ="confirme"${st.confirme ? ' checked' : ''}> Je confirme représenter le vendeur indiqué et connecter son compte pour recevoir les paiements de ce magasin.</label>
        ${relancer ? `<label class="cai-case"><input type="checkbox" data-champ="relance"${st.relance ? ' checked' : ''}> La cause de l’erreur a été corrigée ; je veux réessayer la connexion.</label>` : ''}
        <span class="cai-acts"><button type="button" class="btn btn--primary btn--sm${st.occ.stripe === 'connecter' ? ' is-busy' : ''}" data-act="stripe" data-v="connecter"${st.confirme && (!relancer || st.relance) && !st.occ.stripe ? '' : ' disabled'}>${D.compte ? 'Poursuivre la configuration' : 'Connecter Stripe'}</button>
        <span class="cai-aide">La configuration se termine sur le site sécurisé de Stripe, qui ramène ensuite à cette page.</span></span></div>` : '';
    return tete(outils) + `<section class="card btq-bloc btq-stripe"><div class="btq-bt"><h3 class="cai-titre2">Compte Stripe du magasin</h3></div>
      <table class="cai-mini btq-fiche"><tbody>${rangs.map(([k, h]) => `<tr><th scope="row">${k}</th><td>${h}</td></tr>`).join('')}</tbody></table>
      ${notes.join('')}${connecter}</section>
      <p class="cai-aide">Le compte Stripe est celui de l’entreprise qui exploite le magasin ; Stripe vérifie ses informations et son compte bancaire.</p>`;
  }

  /* ── Produits (05/12/2026) ──────────────────────────────────────────────────────────────────── */
  const fE = n => n == null ? '<span class="cai-faible">par portion</span>' : n.toLocaleString('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
  const sansAccent = t => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
  const PR_FILTRES = { tous: () => true, webshop: p => p.ici && p.webshop, hors: p => p.ici && !p.webshop, obligatoires: p => p.obligatoire === true, coupes: p => !p.ici };
  /** Les produits que montrent le filtre et la recherche. */
  function prVus(D) {
    const q = sansAccent(st.P.q.trim()), f = PR_FILTRES[st.P.filtre] || PR_FILTRES.tous;
    return D.produits.filter(p => f(p) && (!q || sansAccent(p.nom + ' ' + p.cat).includes(q)));
  }
  /** L'interrupteur « En vente ici » d'une ligne : grisé pour un produit obligatoire, ou tant qu'on ne sait pas s'il l'est. */
  function prInterrupteur(p, D) {
    const piste = '<span class="switch__track" aria-hidden="true"></span>';
    if (p.ici && (p.obligatoire === true || !D.obligatoiresLus)) {
      const t = p.obligatoire === true ? 'Produit obligatoire : il reste en vente dans votre magasin' : 'TF Buddy ne rend pas la liste des produits obligatoires : relisez';
      return `<span class="switch btq-pr-sw is-on is-fixe" role="switch" aria-checked="true" aria-disabled="true" title="${t}">${piste}</span>`;
    }
    const occ = st.P.occ === p.id;
    return `<button type="button" class="switch btq-pr-sw${p.ici ? ' is-on' : ''}${occ ? ' is-busy' : ''}" role="switch" aria-checked="${p.ici}" aria-label="En vente ici : ${esc(p.nom)}" data-act="pr-vente" data-id="${p.id}"${st.P.occ ? ' disabled' : ''}>${piste}</button>`;
  }
  /** La confirmation, sur la ligne : ce que le geste fait, et à qui. */
  function prConfirmation(p, D) {
    const ou = D.nomMagasin ? 'à ' + esc(D.nomMagasin) : 'dans votre magasin';
    const occ = st.P.occ === p.id;
    const texte = p.ici ? `Ne plus vendre « ${esc(p.nom)} » ${ou} ? Il sort de la <b>caisse et du webshop</b> de votre magasin. Les autres magasins ne changent pas.`
      : `Remettre « ${esc(p.nom)} » en vente ${ou} ? Il revient à la caisse de votre magasin, et au webshop si le réseau l’y a mis.`;
    return `<tr class="pdt-apercu-l"><td colspan="8"><div class="pdt-apercu" role="alertdialog" aria-label="Confirmer"><span>${texte}</span>
      <span class="cai-btns"><button type="button" class="btn btn--sm btn--primary${occ ? ' is-busy' : ''}" data-act="pr-oui" data-id="${p.id}"${occ ? ' disabled' : ''}>${p.ici ? 'Ne plus le vendre ' + ou : 'Le remettre en vente'}</button><button type="button" class="btn btn--sm btn--ghost" data-act="pr-non"${occ ? ' disabled' : ''}>Annuler</button></span></div></td></tr>`;
  }
  /** Le corps du tableau : une ligne par catégorie (ses comptes, colonne par colonne), ses produits dessous. */
  function prCorps(D) {
    const V = prVus(D);
    if (!V.length) { return '<tr><td colspan="8" class="cai-faible btq-pr-rien">Aucun produit ne correspond.</td></tr>'; }
    const oui = v => v == null ? '' : v ? 'oui' : '<span class="cai-faible">—</span>';
    const sur = (n, t) => n === t ? String(n) : n === 0 ? '<span class="cai-faible">—</span>' : `${n} sur ${t}`;
    const cats = [];
    V.forEach(p => { let c = cats[cats.length - 1]; if (!c || c.id !== p.idCat || c.nom !== p.cat) { c = { id: p.idCat, nom: p.cat, P: [] }; cats.push(c); } c.P.push(p); });
    // Une recherche ou une ligne à confirmer ouvre sa catégorie.
    const cherche = st.P.q.trim() !== '';
    return cats.map(c => {
      const t = c.P.length, ici = c.P.filter(p => p.ici), nO = c.P.filter(p => p.obligatoire === true).length;
      const cle = c.id + '|' + c.nom;
      const replie = !!st.P.replie[cle] && !cherche && !c.P.some(p => p.id === st.P.conf);
      const tete = `<tr class="pdt-cat" data-act="pr-cat" data-cat="${esc(cle)}" aria-expanded="${!replie}"><td colspan="2"><span class="btq-pr-ch" aria-hidden="true">${replie ? '▸' : '▾'}</span>${esc(c.nom)}<span class="cai-faible"> · ${t} ${t > 1 ? 'produits' : 'produit'}</span></td>
        <td class="btq-pr-b"></td><td class="btq-pr-n">${nO || ''}</td><td class="btq-pr-s btq-pr-n">${sur(ici.filter(p => p.webshop).length, t)}</td><td class="btq-pr-s btq-pr-n">${sur(ici.filter(p => p.retrait).length, t)}</td>
        <td class="btq-pr-s btq-pr-n">${sur(ici.filter(p => p.bureau).length, t)}</td><td class="btq-pr-s btq-pr-n btq-pr-b">${sur(ici.length, t)}</td></tr>`;
      if (replie) { return tete; }
      return tete + c.P.map(p => `<tr class="${p.ici && p.webshop ? '' : 'btq-pr-off'}"><td class="btq-pr-p">${esc(p.nom)}</td><td class="num">${fE(p.prix)}</td>
        <td class="btq-pr-n btq-pr-b">${p.ici ? esc(p.gamme) + (p.fin ? ` · jusqu’au ${esc(p.fin)}` : '') : '<span class="cai-faible">retiré par vous' + (p.coupeLe ? ' le ' + esc(p.coupeLe.slice(8, 10) + '/' + p.coupeLe.slice(5, 7)) : '') + '</span>'}</td>
        <td class="btq-pr-n">${p.obligatoire === true ? 'oui' : p.obligatoire == null && p.ici ? '<span class="cai-faible">?</span>' : ''}</td>
        <td class="btq-pr-s">${oui(p.webshop)}</td><td class="btq-pr-s">${oui(p.retrait)}</td><td class="btq-pr-s">${oui(p.bureau)}</td><td class="btq-pr-s btq-pr-b">${prInterrupteur(p, D)}</td></tr>`
        + (st.P.conf === p.id ? prConfirmation(p, D) : '')).join('');
    }).join('');
  }
  function pageProduits() {
    const [D, x] = pret('produits', 'les produits de la boutique en ligne');
    if (!D) { return tete('') + x; }
    // Plus rien de retiré : le filtre « Retirés par vous » n'a plus de bouton, le tableau revient à « Tous ».
    if (st.P.filtre === 'coupes' && !D.resume.coupes) { st.P.filtre = 'tous'; }
    const R = D.resume, f = st.P.filtre;
    const ou = D.nomMagasin ? 'à ' + esc(D.nomMagasin) : 'dans votre magasin';
    const tous = D.nMagasins ? 'les ' + D.nMagasins + ' magasins' : 'tous les magasins';
    const seg = [['tous', 'Tous ' + D.produits.length], ['webshop', 'Au webshop ' + R.webshop], ['hors', 'Pas au webshop ' + R.hors], ['obligatoires', 'Obligatoires ' + R.obligatoires]]
      .concat(R.coupes ? [['coupes', 'Retirés par vous ' + R.coupes]] : []);
    const cles = [...new Set(D.produits.map(p => p.idCat + '|' + p.cat))];
    const toutReplie = cles.length > 0 && cles.every(k => st.P.replie[k]);
    const m = st.P.msg;
    return tete(`<input class="input cai-q" type="search" data-champ="pq" placeholder="Produit ou catégorie" aria-label="Produit ou catégorie" value="${esc(st.P.q)}">`) + `<div class="pdt btq-pr">
      <p class="cai-res"><b>${R.webshop} produit${R.webshop > 1 ? 's' : ''} au webshop</b> sur ${R.enVente} en vente ${ou}. Le réseau choisit ce qui est au webshop ; vous choisissez ce que votre magasin vend.</p>
      ${m ? `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}" role="status">${esc(maj(m.err || m.texte))}</div>` : ''}
      ${D.obligatoiresLus ? '' : '<div class="cai-msg cai-att">TF Buddy ne rend pas la liste des produits obligatoires : rien ne se retire tant qu’elle ne se lit pas. <button type="button" class="linklike" data-act="relire">Relire</button></div>'}
      <div class="pdt-filtres"><div class="seg cai-seg" role="group" aria-label="Filtrer">${seg.map(([k, l]) => `<button type="button" class="${k === f ? 'is-on' : ''}" data-act="pr-filtre" data-v="${k}">${l}</button>`).join('')}</div>
        <span class="cai-btns"><button type="button" class="btn btn--sm btn--ghost" data-act="pr-tout" data-v="${toutReplie ? 'deplier' : 'replier'}">${toutReplie ? 'Tout déplier' : 'Tout replier'}</button>${D.webshop ? `<a class="btn btn--sm btn--ghost" href="${esc(D.webshop)}" target="_blank" rel="noopener">Voir mon webshop</a>` : ''}</span></div>
      <section class="card table-card cai-carte"><div class="table-scroll"><table class="pdt-t"><colgroup><col><col style="width:96px"><col style="width:176px"><col style="width:104px"><col style="width:84px"><col style="width:84px"><col style="width:84px"><col style="width:118px"></colgroup><thead>
        <tr class="btq-pr-g"><th colspan="2"></th><th colspan="5" class="btq-pr-b">Réglé par le réseau <em>· ${tous}</em></th><th class="btq-pr-s btq-pr-b">Votre magasin</th></tr>
        <tr><th>Catégorie › produit</th><th class="num">Prix TTC</th><th class="btq-pr-b">Gamme</th><th>Obligatoire</th><th class="btq-pr-s">Webshop</th><th class="btq-pr-s">Retrait</th><th class="btq-pr-s">Bureau</th><th class="btq-pr-s btq-pr-b">En vente ici</th></tr>
        </thead><tbody id="btq-pr-corps">${prCorps(D)}</tbody></table></div></section>
      <p class="cai-aide">Webshop, Retrait et Bureau (livraison au bureau) valent pour ${tous} : le réseau les règle, comme la gamme et l’obligation. « En vente ici » ne touche que votre magasin, caisse et webshop ensemble ; pour un produit obligatoire il est grisé. Pour retirer un produit du seul webshop : <button type="button" class="linklike" data-act="pr-demande">demande au réseau</button>.</p></div>`;
  }
  /** « En vente ici » : l'écriture. La page ne dit que le produit et « vendre ou non » ; le serveur bâtit le reste. */
  function prEcrire(id) {
    const D = st.D.produits, p = D && D.ok && D.produits.find(x => x.id === id);
    if (!p || st.P.occ) { return; }
    st.P.occ = id; st.P.msg = null; rendre();
    post('/dashboard/boutique/produits/vente', { id: p.id, vendre: !p.ici, confirme: true })
      .then(r => { st.P.msg = { texte: r.texte || 'Enregistré dans TF Buddy.' }; })
      .catch(e => { st.P.msg = { err: e.message }; if (e.corps && e.corps.refus) { st.D.produits = e.corps; } })
      // Le tableau est relu dans TF Buddy après chaque geste, réussi ou non.
      .finally(() => { st.P.occ = null; st.P.conf = null; rendre(); if (!(st.D.produits && st.D.produits.refus)) { lire('produits', true); } });
  }

  /* ── Au téléphone (04/12/2026, variante A de docs/maquettes/telephone-pwa) : `lecture` ─────────────────────────────
   * Les réglages et les paiements en une page de lecture : le retrait, la livraison, les exceptions à venir, l'état de
   * Stripe. Aucun formulaire : la boutique et Stripe se règlent à l'ordinateur (le serveur ne change pas). */
  const kv = L => `<dl class="btq-kv">${L.filter(Boolean).map(([k, v, c]) => `<dt>${k}</dt><dd${c ? ` class="${c}"` : ''}>${v}</dd>`).join('')}</dl>`;
  const carteLec = (titre, corps) => `<section class="card btq-bloc btq-lec"><h3 class="cai-titre2">${titre}</h3>${corps}</section>`;
  /** Les jours d'ouverture : « mardi → dimanche » quand ils se suivent, sinon la liste. */
  function joursTxt(J) {
    if (!J.length) { return 'aucun jour'; }
    const suite = J.length > 2 && J.every((j, i) => !i || j === J[i - 1] + 1);
    return suite ? JOURS_L[J[0]] + ' → ' + JOURS_L[J[J.length - 1]] : J.map(j => JOURS_L[j]).join(', ');
  }
  function modeLecture(m, f) {
    if (!m.actif) { return kv([[f ? 'Proposée' : 'Proposé', f ? 'non, coupée tous les jours' : 'non, coupé tous les jours', 'cai-faible']]); }
    return kv([[f ? 'Proposée' : 'Proposé', 'oui', 'cai-ok'], ['Jours', esc(joursTxt(m.jours)), m.jours.length ? '' : 'cai-att'],
      ['Remise', m.debut && m.fin ? esc(m.debut + ' – ' + m.fin) : '—'], m.limite ? ['Pour le jour même', 'jusqu’à ' + esc(m.limite)] : null,
      ['Délai minimum', esc(String(m.delai)) + ' h'], ['Créneaux', `${m.creneaux.length} · ${esc(String(m.duree))} min · ${esc(String(m.capacite))} commandes`]]);
  }
  function exceptionTxt(e, D) {
    if (e.type === 'closed') { return ['fermé' + (e.motif ? ' · ' + esc(e.motif) : ''), 'cai-ko']; }
    const P = [['retrait', 'retrait'], ['livraison', 'livraison']].filter(([k]) => e[k] === true || (D[k] && D[k].actif)).map(([k, l]) => e[k] === false ? l + ' fermé' + (k === 'livraison' ? 'e' : '') : e[k + 'Debut'] && e[k + 'Fin'] ? `${l} ${esc(e[k + 'Debut'])} – ${esc(e[k + 'Fin'])}` : e[k] === true ? l + ' ouvert' + (k === 'livraison' ? 'e' : '') : '').filter(Boolean);
    return [(P.join(' · ') || 'réglages du jour') + (e.motif ? ' · ' + esc(e.motif) : ''), ''];
  }
  function pageLecture() {
    const [D, x] = pret('reglages', 'les réglages de la boutique en ligne');
    const [P, y] = pret('paiements', 'les paiements de la boutique en ligne');
    let h = '<p class="cai-res">Lu dans TF Buddy. <b>Lecture seule</b> au téléphone : les réglages et Stripe se changent à l’ordinateur.</p>';
    if (D) {
      const auj = aujBxl(), E = (D.exceptions || []).filter(e => e.date >= auj).sort((a, b) => a.date.localeCompare(b.date)).slice(0, 8);
      const dt = j => { const d = new Date(j + 'T12:00:00'); return d.toLocaleDateString('fr-BE', { weekday: 'short' }) + ' ' + j.slice(8, 10) + '/' + j.slice(5, 7); };
      h += carteLec('Retrait sur place', modeLecture(D.retrait, false)) + carteLec('Livraison', modeLecture(D.livraison, true))
        + carteLec('Exceptions à venir', E.length ? kv(E.map(e => { const [t, c] = exceptionTxt(e, D); return [esc(dt(e.date)), t, c]; })) : '<p class="cai-aide">Aucune.</p>');
    } else { h += x; }
    if (P) {
      const [lib, cls] = STRIPE[P.statut] || STRIPE.unavailable;
      const oui = v => v == null ? ['non disponible', 'cai-faible'] : v ? ['activé', 'cai-ok'] : ['désactivé', 'cai-faible'];
      const env = P.environnement === 'live' ? ['réel', ''] : P.environnement === 'test' ? ['test, aucun paiement réel', 'cai-att'] : ['non disponible', 'cai-faible'];
      h += carteLec('Paiements en ligne', kv([['Compte Stripe', esc(lib.toLowerCase()), cls], ['Encaissement'].concat(oui(P.encaissement)), ['Environnement'].concat(env)])
        + (P.aCompleter || P.raison ? '<p class="cai-aide cai-att">Stripe demande des informations : à compléter à l’ordinateur (Marketing › Boutique en ligne › Paiements).</p>' : ''));
    } else if (D || !x || !(st.D.reglages && st.D.reglages.refus)) { h += y; }
    return h;
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────── */
  let rend = false;
  /** Le rendu. `garde` : les champs des réglages reportés d'abord dans le brouillon (un rendu venu d'ailleurs que d'un geste
   *  qui vient de changer le brouillon lui-même : sinon les anciennes valeurs de la page l'écraseraient). */
  function rendre(garde) {
    if (!st.el || rend) { return; }
    if (garde) { garder(); }
    rend = true;
    try {
      const actif = document.activeElement;
      const champ = actif && st.el.contains(actif) && actif.dataset ? (actif.dataset.champ || actif.dataset.b || null) : null;
      const corps = st.lecture ? pageLecture() : st.onglet === 'paiements' ? pagePaiements() : st.onglet === 'produits' ? pageProduits() : pageReglages();
      const lecture = Object.keys(st.lit).length > 0;
      st.el.innerHTML = `<div class="cai btq">${lecture ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>`;
      const re = champ ? st.el.querySelector(`[data-champ="${champ}"], [data-b="${champ}"]`) : null;
      if (re) { re.focus(); }
    } finally { rend = false; }
  }
  /** Les champs des réglages reportés dans le brouillon (le mot de passe, jamais). */
  function garder() {
    if (!st.el || !st.B) { return; }
    const jours = {};
    st.el.querySelectorAll('[data-b]').forEach(i => {
      const k = i.dataset.b;
      if (/\.jour$/.test(k)) { (jours[k] = jours[k] || []); if (i.checked) { jours[k].push(+i.value); } return; }
      const v = i.type === 'checkbox' ? i.checked : i.value;
      const p = k.split('.'); let o = st.B;
      for (let n = 0; n < p.length - 1; n++) { if (o == null) { return; } o = o[p[n]]; }
      if (o == null) { return; }
      const der = p[p.length - 1];
      if (/^(retrait|livraison)$/.test(der)) { o[der] = v === '' ? null : v === '1'; return; }
      o[der] = v;
    });
    Object.keys(jours).forEach(k => { const m = k.split('.')[0]; if (st.B[m]) { st.B[m].jours = jours[k].sort((a, b) => a - b); } });
    const f = st.rs || { id: null, type: 'product', cible: '', heure: '', creneau: '' };
    st.el.querySelectorAll('[data-rs]').forEach(i => { f[i.dataset.rs] = i.value; });
    if (st.el.querySelector('[data-rs]')) { st.rs = f; }
  }
  /** La saisie des réglages diffère-t-elle de ce que TF Buddy a rendu ? (les nombres comparés en texte et le vide comme « », comme les champs). */
  function modifie() {
    const D = st.D.reglages;
    if (st.Bgarde) { return true; }
    if (!st.B || !D || !D.ok) { return false; }
    garder();
    const plat = o => JSON.stringify(o, (k, v) => (typeof v === 'number' ? String(v) : v == null ? '' : v));
    return plat(st.B) !== plat(brouillon(D));
  }
  /** « Relire » avec une saisie pas enregistrée : la question dans la page d'abord (05/12/2026, audit complet, part 8, A5). */
  function demanderRelire() {
    if (st.lecture || st.relireQ || !modifie()) { return false; }
    st.relireQ = true; rendre(true);
    return true;
  }
  function toutRelire() { st.relireQ = false; st.D = {}; st.err = {}; st.B = null; st.bmsg = {}; st.P.conf = null; st.P.msg = null; rendre(); charger(true); }
  function allerOnglet(o) {
    if (!ONGLETS.some(x => x[0] === o)) { return; }
    garder();
    st.onglet = o; st.msg = null;
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }

  /* ── Les écritures ──────────────────────────────────────────────────────────────────────────── */
  function ecrire(blocId, chemin, corps, apres) {
    if (st.occ[blocId]) { return; }
    st.occ[blocId] = true; delete st.bmsg[blocId]; rendre(true);
    return post(chemin, corps).then(r => { garder(); st.bmsg[blocId] = { texte: r.texte || 'Enregistré dans TF Buddy.' }; if (apres) { apres(r); } })
      .catch(e => { garder(); st.bmsg[blocId] = { err: e.message }; if (e.corps && e.corps.refus) { st.D.reglages = e.corps; st.Bgarde = st.B; st.B = null; } })
      .finally(() => { delete st.occ[blocId]; rendre(); });
  }
  /** Les réglages relus après une écriture, le brouillon des autres blocs gardé. */
  function relireBloc(cle) {
    return get(CH.reglages).then(d => { garder(); const neuf = brouillon(d); st.D.reglages = d; if (neuf && st.B) { st.B[cle] = neuf[cle]; } else { st.B = neuf; } rendre(); }).catch(() => {});
  }
  function enregistrer(b) {
    garder();
    const B = st.B;
    if (b === 'collect' || b === 'delivery') {
      const m = B[b];
      return ecrire(b, '/dashboard/boutique/mode', { mode: b, actif: !!m.actif, jours: m.jours, debut: m.debut, fin: m.fin, limite: m.limite, delai: m.delai, capacite: m.capacite, duree: m.duree, creneaux: m.creneaux },
        () => relireBloc(b === 'collect' ? 'collect' : 'delivery'));
    }
    if (b === 'fuseau') { return ecrire(b, '/dashboard/boutique/fuseau', { fuseau: B.fuseau }, () => { if (st.D.reglages) { st.D.reglages.fuseau = B.fuseau; } }); }
    if (b === 'exceptions') { return ecrire(b, '/dashboard/boutique/exceptions', { exceptions: B.exceptions }, () => relireBloc('exceptions')); }
    if (b === 'remises') { return ecrire(b, '/dashboard/boutique/remises', { remises: B.remises }, r => { if (r.remises) { B.remises = r.remises; if (st.D.reglages) { st.D.reglages.remises = r.remises; } } }); }
    if (b === 'mail') {
      // Le mot de passe : lu dans son champ au moment d'envoyer, jamais gardé dans l'état du module.
      const mdpEl = st.el.querySelector('[data-mdp]');
      const corps = Object.assign({}, B.mail, { motdepasse: mdpEl ? mdpEl.value : '' });
      return ecrire(b, '/dashboard/boutique/mail', corps, r => { if (r.mail) { B.mail = r.mail; if (st.D.reglages) { st.D.reglages.mail = r.mail; } } });
    }
    if (b === 'restrictions') {
      const f = st.rs || {};
      return ecrire(b, '/dashboard/boutique/restriction', { id: f.id || null, type: f.type || 'product', cible: f.cible ? +f.cible : null, heure: f.heure, creneau: f.creneau ? +f.creneau : null },
        r => { st.rs = null; st.rsQ = ''; if (r.restrictions && st.D.reglages) { st.D.reglages.restrictions = r.restrictions; } else { relireBloc('restrictions'); } });
    }
  }
  function supprimerRestriction(id) {
    st.rsSuppr = null;
    return ecrire('restrictions', '/dashboard/boutique/restriction/supprimer', { id }, () => {
      const K = st.D.reglages && st.D.reglages.restrictions;
      if (K) { K.liste = K.liste.filter(r => r.id !== id); }
      if (st.rs && st.rs.id === id) { st.rs = null; }
    });
  }
  function mailTest() {
    if (st.occ.test) { return; }
    st.occ.test = true; delete st.bmsg.mail; rendre(true);
    post('/dashboard/boutique/mail/test', {}).then(r => { st.bmsg.mail = { texte: r.texte }; }).catch(e => { st.bmsg.mail = { err: e.message }; })
      .finally(() => { delete st.occ.test; rendre(true); });
  }
  function stripe(action) {
    if (st.occ.stripe) { return; }
    st.occ.stripe = action; st.msg = null; rendre();
    post('/dashboard/boutique/stripe', { action, confirme: st.confirme === true, relance: st.relance === true }).then(r => {
      if (action === 'connecter') {
        if (r.url && /^https:\/\/(connect|accounts)\.stripe\.com\//.test(r.url)) { st.msg = { texte: 'Ouverture du site sécurisé de Stripe…' }; rendre(); window.location.assign(r.url); return; }
        throw new Error('TF Buddy n’a pas rendu une adresse de Stripe.');
      }
      const D = Object.assign({}, r); delete D.texte;
      st.D.paiements = D; st.copie = null; st.msg = { texte: r.texte || 'Statut relu chez Stripe.' };
    }).catch(e => { st.msg = { err: e.message }; if (e.corps && e.corps.refus) { st.D.paiements = e.corps; } })
      .finally(() => { delete st.occ.stripe; rendre(); });
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────── */
  const hm = m => String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
  const mn = h => /^\d{2}:\d{2}$/.test(h || '') ? (+h.slice(0, 2)) * 60 + (+h.slice(3, 5)) : null;
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a) || a.disabled) { return; }
    if (a.tagName === 'LABEL' || a.tagName === 'INPUT' || a.tagName === 'SELECT') { return; }
    ev.preventDefault();
    const act = a.dataset.act, v = a.dataset.v;
    // En lecture (le téléphone) : relire et se connecter, rien d'autre.
    if (st.lecture && act !== 'relire' && act !== 'tfb-connecter') { return; }
    switch (act) {
      case 'onglet': allerOnglet(v); break;
      case 'relire': if (demanderRelire()) { break; } toutRelire(); break;
      case 'relire-oui': st.Bgarde = null; toutRelire(); break;
      case 'relire-non': st.relireQ = false; rendre(true); break;
      // Le brouillon gardé passe la reconnexion (05/12/2026, audit complet, part 8, B8).
      case 'tfb-connecter': C.connecter(() => { if (st.B) { garder(); st.Bgarde = st.B; } st.D = {}; st.err = {}; st.B = null; st.msg = null; rendre(); charger(true); }); break;
      case 'enregistrer': enregistrer(a.dataset.bloc); break;
      case 'cr-ajout': { garder(); const m = st.B[a.dataset.mode], der = m.creneaux[m.creneaux.length - 1], d = der ? mn(der.fin) : mn(m.debut);
        m.creneaux.push(d != null && d + (+m.duree || 60) <= 1440 ? { debut: hm(d), fin: hm(d + (+m.duree || 60)) } : { debut: '', fin: '' }); delete st.bmsg[a.dataset.mode]; rendre(); break; }
      case 'cr-ote': garder(); st.B[a.dataset.mode].creneaux.splice(+a.dataset.i, 1); delete st.bmsg[a.dataset.mode]; rendre(); break;
      case 'cr-generer': {
        garder();
        const k = a.dataset.mode, m = st.B[k], d0 = mn(m.debut), d1 = mn(m.fin), du = +m.duree;
        if (d0 == null || d1 == null || d0 >= d1 || !(du >= 5 && du <= 1440)) { st.bmsg[k] = { err: 'indiquez des horaires valables et une durée de 5 à 1440 minutes' }; rendre(); break; }
        // Comme le panel (04/12/2026, lot 4, confort 13) : le dernier créneau s'arrête à l'heure de fin.
        const L = []; for (let t = d0; t < d1 && L.length < 288; t += du) { L.push({ debut: hm(t), fin: hm(Math.min(t + du, d1)) }); }
        m.creneaux = L; st.bmsg[k] = { texte: L.length + ' créneau' + (L.length > 1 ? 'x' : '') + ' préparé' + (L.length > 1 ? 's' : '') + ' : vérifiez, puis enregistrez' };
        rendre(); break;
      }
      case 'ex-ajout': garder(); st.B.exceptions.push({ date: '', type: 'closed', motif: '', retrait: null, retraitDebut: '', retraitFin: '', livraison: null, livraisonDebut: '', livraisonFin: '' }); delete st.bmsg.exceptions; rendre(); break;
      case 'ex-ote': garder(); st.B.exceptions.splice(+a.dataset.i, 1); delete st.bmsg.exceptions; rendre(); break;
      case 'rs-modif': { garder(); const r = st.D.reglages.restrictions.liste.find(x => x.id === +a.dataset.id); if (r) { st.rs = { id: r.id, type: r.type, cible: String(r.cible), heure: r.heure || '', creneau: String(r.creneau || '') }; st.rsSuppr = null; delete st.bmsg.restrictions; rendre(); } break; }
      case 'rs-annuler': st.rs = null; st.rsQ = ''; delete st.bmsg.restrictions; rendre(); break;
      case 'rs-suppr': garder(); st.rsSuppr = +a.dataset.id; rendre(); break;
      case 'rs-suppr-non': garder(); st.rsSuppr = null; rendre(); break;
      case 'rs-suppr-oui': supprimerRestriction(+a.dataset.id); break;
      case 'mail-test': mailTest(); break;
      case 'stripe': stripe(v); break;
      // Produits : le filtre, les catégories, « En vente ici » (la confirmation sur la ligne, puis l'écriture).
      case 'pr-filtre': st.P.filtre = PR_FILTRES[v] ? v : 'tous'; st.P.conf = null; rendre(); break;
      case 'pr-cat': { const k = a.dataset.cat; if (st.P.replie[k]) { delete st.P.replie[k]; } else { st.P.replie[k] = true; } rendre(); break; }
      case 'pr-tout': { st.P.replie = {}; if (v === 'replier' && st.D.produits && st.D.produits.ok) { st.D.produits.produits.forEach(p => { st.P.replie[p.idCat + '|' + p.cat] = true; }); } st.P.conf = null; rendre(); break; }
      case 'pr-vente': st.P.conf = +a.dataset.id; st.P.msg = null; rendre(); break;
      case 'pr-non': st.P.conf = null; rendre(); break;
      case 'pr-oui': prEcrire(+a.dataset.id); break;
      case 'pr-demande': if (st.aller) { st.aller('assistance', { onglet: 'reseau' }); } break;
      case 'stripe-copier': {
        const t = st.D.paiements && st.D.paiements.support;
        if (!t) { break; }
        const fait = ok => { st.copie = ok ? 'ok' : 'manuel'; rendre(); if (!ok) { const x = st.el.querySelector('.btq-support-t'); if (x) { x.focus(); x.select(); } } };
        if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t).then(() => fait(true), () => fait(false)); } else { fait(false); }
        break;
      }
    }
  }
  function saisie(ev) {
    const t = ev.target;
    if (t.dataset && t.dataset.b) {
      // Un réglage qui change l'allure du bloc (un mode coupé, un type d'exception, un jour) : redessiner.
      if (ev.type === 'change' && /(\.actif|\.type|\.jour|^exceptions\.\d+\.(retrait|livraison))$/.test(t.dataset.b)) { rendre(true); }
      return;
    }
    if (t.dataset && t.dataset.champ === 'rsq') { if (ev.type === 'input') { rsFiltrer(t); } return; }
    if (t.dataset && t.dataset.champ === 'pq') {
      // La recherche des produits : seul le corps du tableau est redessiné, le champ garde son curseur.
      st.P.q = t.value; st.P.conf = null;
      const c = st.el.querySelector('#btq-pr-corps'), D = st.D.produits;
      if (c && D && D.ok) { c.innerHTML = prCorps(D); }
      return;
    }
    if (t.dataset && t.dataset.rs) { if (ev.type === 'change' && t.dataset.rs === 'type') { garder(); st.rs.cible = ''; st.rsQ = ''; rendre(); } return; }
    const c = t.dataset && t.dataset.champ;
    if (!c) { return; }
    if (ev.type !== 'change') { return; }
    if (c === 'confirme') { st.confirme = t.checked; rendre(); return; }
    if (c === 'relance') { st.relance = t.checked; rendre(); return; }

  }

  window.DashBoutique = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onOnglet = o.onOnglet || st.onOnglet; st.aller = o.aller || st.aller;
      if (!!o.lecture !== st.lecture) { st.lecture = !!o.lecture; st.msg = null; }
      const neuf = !st.el || st.shop !== String(shop);
      if (neuf) {
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, B: null, bmsg: {}, occ: {}, rs: null, rsSuppr: null, rsQ: '', confirme: false, relance: false, copie: null, Bgarde: null, relireQ: false,
          P: { q: '', filtre: 'tous', replie: {}, conf: null, occ: null, msg: null } });
        st.el = document.createElement('div'); st.el.className = 'btq-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('change', saisie); st.el.addEventListener('input', saisie);
      }
      const L = ONGLETS.map(x => x[0]);
      const i = o.intention || {};
      let onglet = L.includes(i.onglet) ? i.onglet : L.includes(o.onglet) ? o.onglet : (L.includes(st.onglet) ? st.onglet : 'reglages');
      // Le retour de Stripe (?stripe=retour) : l'onglet Paiements, le statut relu chez Stripe une fois.
      if (i.stripe === 'retour' || i.stripe === 'relancer') {
        onglet = 'paiements';
        if (i.stripe === 'retour') { st.stripe = 'retour'; delete st.D.paiements; }
        else { st.msg = { texte: 'Le lien Stripe a expiré : confirmez le vendeur et poursuivez la configuration pour en obtenir un nouveau.' }; }
      }
      if (onglet !== st.onglet && !i.stripe) { st.msg = null; }
      st.onglet = onglet;
      if (st.onOnglet) { st.onOnglet(onglet); }
      // Un rendu du dashboard (une lecture de fond) reporte d'abord les champs dans le brouillon : la saisie en cours n'est
      // plus remplacée par la valeur lue (05/12/2026, audit complet, part 8, B7).
      rendre(!neuf); charger(false);
      return st.el;
    },
    relire() { if (st.el) { if (demanderRelire()) { return; } toutRelire(); } },
    onglets: () => ONGLETS.map(x => x[0]),
  };
})();
