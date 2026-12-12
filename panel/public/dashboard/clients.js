/* Dashboard magasin › Vendre › Clients (25/11/2026 ; maquettes panel/docs/maquettes/clients-panel/). Le module « Klienci »
 * du panel TF Buddy dans le dashboard franchisé : une entrée de rail, trois onglets (Particuliers, Entreprises B2B, Analyse
 * B2B). L'onglet Bureaux est passé dans le rail › Livraison › Bureaux le 03/12/2026 (Sam : « 1 oui ») : livraison.js y monte
 * ce module en mode « bureaux » (ci-dessous, ce qui en reste : les bureaux en développement, le formulaire, les demandes hors
 * zone, la fiche d'un bureau, « Ajouter un bureau »), et en mode « tournee » pour l'assistant « Nouvelle tournée » seul.
 *   - PARTICULIERS : la recherche d'abord (le téléphone en partie dans la liste ; le compte en ligne et son filtre, 28/11/2026 ;
 *     la fidélité, le profil du client scanné en caisse, et son radar dans la fiche, 28/11/2026), la fiche à côté ; ajouter,
 *     modifier, passer en entreprise (la TVA vérifiée par TF Buddy, puis VIES), supprimer (un client né dans ce magasin) ;
 *   - ENTREPRISES B2B : les entreprises à compléter en tête, les filtres (score, CA 12 mois, fréquence), la fiche à côté
 *     (le crédit, ses bureaux, ses factures), le profil commercial (score, type, mode, crédit), ajouter par la TVA ;
 *   - BUREAUX (mode « bureaux », dans Livraison › Bureaux) : la liste est celle de livraison.js ; la fiche en onglets
 *     (Livraison, Catalogue, Offres, Personnes, Documents), « Ajouter un bureau » en sept étapes (l'assistant du panel) ;
 *   - ANALYSE B2B : un mois, six chiffres face au mois d'avant et au même mois l'an dernier, l'année mois par mois.
 * Reprise de l'audit B (04/12/2026, panel/docs/audit-reprise-2026-12-04/B-clients.md) : les conditions d'une fiche
 * (différé, délai, remise) se changent après la création ; la fiche d'une entreprise montre ses coordonnées et son
 * identifiant Peppol (« à compléter » : rue, numéro, code postal, ville ; un identifiant Peppol mal écrit, pas un absent),
 * ses dernières commandes, « Supprimer » ;
 * la fiche d'un bureau se modifie entière (bureau, réglages, catalogue, offres, sites, départements, contacts, personnel,
 * bons, affiche, cartes de bienvenue et leur historique, brochure). Une écriture restée sans réponse est dite
 * « issue incertaine, relisez » : rien n'est renvoyé en aveugle. Sobre : la couleur du texte dit l'état, pas de badge.
 * `client` peut être un numéro (un particulier, la recherche du haut) ou `{id, entreprise: true, completer: true}` (une
 * entreprise ; `completer` ouvre « Données de base » : le lien « compléter la fiche » de Factures).
 * « Préparer une offre » ouvre la page Offres (offres.js) sur ce client. Tout se lit et s'écrit dans TF Buddy par les
 * comptes du cockpit (panel/src/clients_panel.php) ; ce que TF Buddy leur refuse se dit à l'écran.
 *
 * `window.DashClients.racine(shop, {apiBase, nomShop, aller, mode, onChange, client})` rend l'élément du module, gardé d'un rendu à
 * l'autre (`mode` : complet, le défaut, Vendre › Clients | bureaux | tournee ; `onChange()` : après l'écriture d'un bureau
 * ou d'une tournée, pour que Livraison se relise) ; `relire()` relit l'onglet ouvert. Pour Livraison : `ajouterBureau()`,
 * `bureau(id)` (sa fiche), `nouvelleTournee({points, depot, apres})` (l'assistant sans bureau en cours).
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ');
  const fE = n => nf(n, 2) + ' €';
  const fE0 = n => nf(Math.round(Number(n) || 0)) + ' €';
  const fD = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4) : '—';
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const MC = ['jan', 'fév', 'mar', 'avr', 'mai', 'juin', 'juil', 'août', 'sep', 'oct', 'nov', 'déc'];
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICO = {
    plus: 'M12 5v14M5 12h14', x: 'M18 6L6 18M6 6l12 12', alerte: 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
    camion: 'M1 5h13v11H1zM14 9h4l4 4v3h-8M5.5 18.5a1.8 1.8 0 1 0 0-.01M17.5 18.5a1.8 1.8 0 1 0 0-.01', g: 'M15 18l-6-6 6-6', d: 'M9 18l6-6-6-6',
    cadenas: 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4', doc: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6',
    corbeille: 'M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14',
  };
  const TYPES = [['standard', 'Standard'], ['vip', 'VIP'], ['restaurant', 'Restaurant'], ['hotel', 'Hôtel'], ['wholesale', 'Gros'], ['other', 'Autre']];
  const MODES = [['delivery', 'Livraison'], ['pickup', 'Magasin'], ['both', 'Les deux']];
  const lib = (L, v) => (L.find(x => x[0] === v) || [null, v || '—'])[1];
  // Ce qui manque à une entreprise (04/12/2026 : chaque morceau de l'adresse et l'identifiant Peppol, que Peppol exige).
  const MANQUE = { nom: 'le nom', rue: 'la rue', numero: 'le numéro', cp: 'le code postal', ville: 'la ville', adresse: 'l’adresse', tva: 'la TVA', contact: 'un e-mail ou un téléphone', peppol_forme: 'l’identifiant Peppol (mal écrit)' };
  const manque = L => L.map(m => MANQUE[m] || m).join(', ');
  /** Un état « à traiter » : le texte en bordeaux, sans badge (§ sobriété, 04/12/2026). */
  const ko = t => `<span class="pcl-ko">${t}</span>`;
  /** L'écriture restée sans réponse : jamais renvoyée en aveugle, l'écran le dit (04/12/2026). */
  const INCERTAIN = 'Issue incertaine : TF Buddy n’a pas répondu. Relisez avant de recommencer.';
  const ETAPES = ['Société', 'Contacts', 'Sites', 'Départements', 'Webshop', 'Personnes', 'Récapitulatif'];
  const JOURS = [[1, 'L'], [2, 'M'], [3, 'M'], [4, 'J'], [5, 'V'], [6, 'S'], [7, 'D']];

  const st = { shop: null, api: '../api/cockpit', el: null, aller: null, nomShop: '', onglet: 'b2b', mode: 'complet', onChange: null, mo: null,
    p: { q: '', filtre: '', compte: '', d: null, err: null, lecture: false, sel: null, fiche: null, ficheErr: null },
    f: { shop: null, d: null, err: null, lecture: false, vue: 'recurrence', sel: null, tk: {} },
    e: { d: null, err: null, lecture: false, q: '', score: '', ca: '', freq: '', incompl: false, sel: null, fiche: null, ficheErr: null, tri: null, cmd: {}, cmdOuv: null },
    b: { d: null, err: null, lecture: false, q: '', statut: '', sel: null, ong: 'livraison', det: {}, options: null, w: null },
    a: { annee: null, mois: null, d: null, err: null, lecture: false, metrique: 'ventes', anG: null, dG: null } };

  const json = r => r.json().catch(() => ({})).then(j => { if (!r.ok) { const e = new Error(j.error || j.texte || ('erreur ' + r.status)); e.code = r.status; e.corps = j; throw e; } return j; });
  // Le jeton TF Buddy du magasin, s'il est connecté (tfb-magasin.js), part avec chaque appel : les routes du panel n'ont
  // que lui ; sans lui, les comptes consultant et admin du cockpit.
  const tfb = () => window.DashTfb ? window.DashTfb.entetes(st.shop, st.api) : Promise.resolve({});
  const lire = (p, prm) => tfb().then(h => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(json).then(vuExpire);
  const envoyer = (p, corps) => tfb().then(h => fetch(st.api + p, { method: 'POST', credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h),
    body: JSON.stringify(Object.assign({ shop: st.shop }, corps || {})) })).then(json).then(vuExpire);
  /** Le serveur dit la session TF Buddy du magasin périmée : on l'oublie (le bouton « Connecter » revient). */
  function vuExpire(d) { const x = d && (d.panel || d); if (x && x.magasinExpire && window.DashTfb) { window.DashTfb.oublier(st.shop); } return d; }
  const tfbEtat = () => window.DashTfb ? window.DashTfb.etat(st.shop) : { connecte: false };
  /** Livraison se relit après l'écriture d'un bureau ou d'une tournée (mode « bureaux » ou « tournee »). */
  const change = () => { if (st.onChange) { try { st.onChange(); } catch (e) { /* Livraison n'est plus à l'écran */ } } };
  // Une seule action principale par écran (§7.4, 28/11/2026) : « Ajouter une entreprise » ; la connexion du compte est un .btn.
  const tfbBouton = (lib) => window.DashTfb ? `<button type="button" class="btn btn--sm" data-act="tfb-connecter">${lib || 'Connecter le compte TF Buddy du magasin'}</button>` : '';
  /** Après une connexion ou une déconnexion : tout se relit avec les nouveaux droits. */
  function toutRelire() {
    st.p.d = null; st.e.d = null; st.e.fiche = null; st.b.d = null; st.b.det = {}; st.b.options = null; st.a.d = null; st.tfbDiag = null;
    charger(true);
    // Juste après la connexion : le serveur reçoit-il le jeton, et TF Buddy l'accepte-t-il pour ce magasin ? (26/11/2026)
    if (window.DashTfb && tfbEtat().connecte && window.DashTfb.controler) { window.DashTfb.controler(st.shop, st.api).then(d => { st.tfbDiag = d; rendre(); }).catch(() => null); }
  }
  /** Le résultat du contrôle, dit au magasin (rien quand tout va bien). */
  function tfbDiagTexte() {
    const d = st.tfbDiag;
    if (!d || !tfbEtat().connecte) { return ''; }
    if (d.error) { return 'contrôle impossible : ' + d.error; }
    if (!d.recu) { return 'le serveur du cockpit ne reçoit pas le jeton (ni en-tête ni cookie) : rechargez la page ; si cela continue, dites-le'; }
    const t = d.tfbuddy;
    if (!t) { return ''; }
    if (t.code >= 200 && t.code < 300) { return ''; }
    if (t.code === 401) { return 'TF Buddy refuse le jeton (session terminée) : reconnectez le compte'; }
    return 'TF Buddy refuse ce magasin à ce compte (HTTP ' + t.code + (t.erreur ? ' : ' + t.erreur : '') + ') : connectez un employé de ce magasin';
  }
  const memo = (k, v) => { try { if (v === undefined) { return localStorage.getItem(k); } localStorage.setItem(k, v); } catch (e) { /* sans mémoire */ } return null; };

  /* ── Les lectures ─────────────────────────────────────────────────────────────────────────────────────────── */
  let tRech = null;
  /** La fidélité des particuliers (28/11/2026, GET /fidelite/profils/clients, marketing/src/fidelite_profils.php) : le profil
   *  et les radars de chaque client reconnu en caisse sur 90 jours, lus une fois par magasin et relus avec « relire ». */
  function lireFidelite(frais) {
    const F = st.f, shop = st.shop;
    if (!frais && F.shop === shop && (F.d || F.lecture || F.err)) { return; }
    F.shop = shop; F.lecture = true; F.err = null;
    lire('/fidelite/profils/clients').then(d => { if (F.shop === shop) { F.d = d; } })
      .catch(e => { if (F.shop === shop) { F.err = e.message; } }).finally(() => { if (F.shop === shop) { F.lecture = false; rendre(); } });
  }
  /** Le ticket d'un passage (28/11/2026, maquette 2 : sous la frise) : GET /fidelite/ticket, lu une fois par client et jour. */
  function lireTicket(client, jour) {
    const F = st.f, k = client + '|' + jour;
    F.sel = { client, jour };
    if (!F.tk[k] || F.tk[k].err) {
      F.tk[k] = { lecture: true };
      lire('/fidelite/ticket', { client, jour }).then(d => { F.tk[k] = { d }; }).catch(e => { F.tk[k] = { err: e.message }; }).finally(rendre);
    }
    rendre();
  }
  function lireParticuliers(frais) {
    lireFidelite(false);
    const P = st.p, q = P.q, f = P.filtre, cpt = P.compte; P.lecture = true; rendre();
    return lire('/dashboard/clients/particuliers', Object.assign({ q, filtre: f, compte: cpt }, frais ? { frais: 1 } : {}))
      .then(d => { if (P.q === q && P.filtre === f && P.compte === cpt) { P.d = d; P.err = null; } })
      .catch(e => { P.err = e.message; }).finally(() => { P.lecture = false; rendre(); });
  }
  function lireEntreprises(frais) {
    const E = st.e; E.lecture = true; rendre();
    return lire('/dashboard/clients/entreprises', frais ? { frais: 1 } : {}).then(d => { E.d = d; E.err = null; })
      .catch(e => { E.err = e.message; }).finally(() => { E.lecture = false; rendre(); });
  }
  function lireBureaux() {
    const B = st.b; B.lecture = true; rendre();
    return lire('/dashboard/clients/bureaux', { chemin: '' }).then(d => { B.d = d; B.err = null; })
      .catch(e => { B.err = e.message; }).finally(() => { B.lecture = false; rendre(); });
  }
  /** Les bureaux en développement (bureaux_dev.php) : les demandes, le questionnaire du magasin, les promotions à bon. */
  function lireDev() {
    const B = st.b;
    // Les tournées que le webshop publie (27/11/2026) : lues une fois par magasin, relues avec « relire ».
    if (!B.tour || B.tour.shop !== st.shop) {
      const shop = st.shop; B.tour = { shop, lecture: true };
      lire('/dashboard/bureaux-dev/tournees').then(d => { B.tour = Object.assign({ shop }, d); })
        .catch(e => { B.tour = { shop, ok: false, motif: e.message, tournees: [] }; }).finally(rendre);
    }
    lireHz();
    return lire('/dashboard/bureaux-dev').then(d => { B.dev = d; B.devErr = null; }).catch(e => { B.devErr = e.message; }).finally(rendre);
  }
  /** Les demandes hors zone, un seul endroit (03/12/2026, doublon 2) : l'original de TF Buddy et la copie du cockpit réunis
   *  (bureaux_dev.php, `/dashboard/bureaux-dev/hors-zone`). */
  function lireHz() {
    const B = st.b;
    return lire('/dashboard/bureaux-dev/hors-zone').then(d => { B.hz = d; B.hzErr = null; }).catch(e => { B.hzErr = e.message; }).finally(rendre);
  }
  function lireOptions() {
    if (st.b.options) { return Promise.resolve(st.b.options); }
    return lire('/dashboard/clients/bureaux', { chemin: '/options' }).then(d => { st.b.options = d.ok ? (d.data || {}) : {}; return st.b.options; }).catch(() => ({}));
  }
  function lireAnalyse() {
    const A = st.a, cle = A.annee + '-' + A.mois; A.lecture = true; rendre();
    return lire('/dashboard/clients/analyse', { annee: A.annee, mois: A.mois }).then(d => { if (A.annee + '-' + A.mois === cle) { A.d = d; A.err = null; } })
      .catch(e => { A.err = e.message; }).finally(() => { A.lecture = false; rendre(); });
  }
  function lireFiche(X, id) {
    if (X === st.p && st.f.sel && st.f.sel.client !== id) { st.f.sel = null; }   // le ticket ouvert reste à son client
    X.sel = id; X.fiche = null; X.ficheErr = null; rendre();
    // Sur un écran étroit, la fiche est sous la liste : on y descend.
    if (window.innerWidth <= 1100) { const f = st.el.querySelector('.pcl-fiche'); if (f && f.scrollIntoView) { f.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }
    return lire('/dashboard/clients/fiche', { id }).then(d => { if (X.sel === id) { X.fiche = d; } })
      .catch(e => { if (X.sel === id) { X.ficheErr = e.message; } }).finally(rendre);
  }
  /** Le détail d'un bureau, onglet par onglet : chaque chemin lu une fois. */
  function lireDet(chemin) {
    const B = st.b, k = B.sel + chemin;
    if (B.det[k]) { return; }
    B.det[k] = { lecture: true };
    lire('/dashboard/clients/bureaux', { chemin: '/' + B.sel + chemin }).then(d => { B.det[k] = d; }).catch(e => { B.det[k] = { ok: false, motif: e.message }; }).finally(rendre);
  }
  function charger(frais) {
    if (st.mode === 'tournee') { rendre(); return Promise.resolve(); }
    if (st.onglet === 'b2c') { lireFidelite(frais); return lireParticuliers(frais); }
    if (st.onglet === 'b2b') { if (!st.b.d && !st.b.lecture) { lireBureaux(); } return lireEntreprises(frais); }
    if (st.onglet === 'bur') { st.b.det = {}; if (frais) { st.b.tour = null; } lireBxd(); lireDev(); return lireBureaux(); }
    return lireAnalyse();
  }

  /* ── Les morceaux ─────────────────────────────────────────────────────────────────────────────────────────── */
  const note = (t, cl) => `<div class="pcl-note${cl ? ' ' + cl : ''}">${SVG(ICO.alerte)}<div>${t}</div></div>`;
  const attente = t => `<div class="pcl-attente">${esc(t)}</div>`;
  const ligneF = (k, v) => `<div class="pcl-lf"><span>${esc(k)}</span><span>${v == null || v === '' ? '<span class="muted">—</span>' : v}</span></div>`;
  const seg = (act, on, L) => `<span class="seg">${L.map(([v, l]) => `<button type="button" class="${on === v ? 'is-on' : ''}" data-act="${act}" data-v="${esc(v)}">${l}</button>`).join('')}</span>`;
  const score = s => s ? `<span class="pcl-score pcl-s${esc(s)}">${esc(s)}</span>` : '<span class="muted">—</span>';
  /** Le crédit utilisé, une échelle (26/11/2026, DESIGN_SYSTEM.md §7.13) : sous 80 % --green, 80–100 % --prize « proche de la
   *  limite », 100 % et plus --stop « dépassé » ; le mot est écrit dans la colonne (l'alerte vient de TF Buddy : ok, moyen,
   *  attention, danger ; le bleu de « moyen » quitte l'écran, c'était la couleur d'identification de l'objectif). */
  const CREDIT = { danger: ['var(--stop)', 'dépassé'], attention: ['var(--prize)', 'proche de la limite'], moyen: ['var(--green)', ''], ok: ['var(--green)', ''] };
  function credit(c) {
    if (!c || c.limite == null) { return '<span class="muted">—</span>'; }
    const p = c.pct == null ? 0 : c.pct, x = CREDIT[c.alerte] || (p >= 100 ? CREDIT.danger : CREDIT.ok);
    return `<div class="pcl-credit"><div class="b"><i style="width:${Math.min(100, p)}%;background:${x[0]}"></i></div><div class="t">${c.utilise != null ? fE0(c.utilise) + ' / ' : ''}${fE0(c.limite)}${c.pct != null ? ' · ' + nf(c.pct) + ' %' : ''}${x[1] ? ` · <span class="pcl-credit-m pcl-credit-${esc(c.alerte)}">${x[1]}</span>` : ''}</div></div>`;
  }
  /**
   * Le résumé d'un onglet (26/11/2026, DESIGN_SYSTEM.md §7.13, la forme de .chr et .pco-res recopiée sous le préfixe) : ligne 1,
   * la valeur clé (700, le seul gras), son état en mots derrière un point, ce qu'elle mesure, le contexte ; ligne 2, sous un
   * filet, « À corriger » : un bouton par élément, qui mène au geste qui existe déjà (ouvrir la fiche, le tiroir) — ou une
   * phrase verte. Rien n'y est calculé : chaque onglet passe ce qu'il compte déjà.
   * o : { aria, v, et: {sig, mot}, q, q2, ctx: [html], L: [{sig, txt, attr, titre}], ok, apres }.
   */
  const pt = s => `<i class="pcl-pt pcl-pt--${s}" aria-hidden="true"></i>`;
  function resume(o) {
    const L = o.L || [];
    const l2 = L.length ? `<div class="pcl-res-l2" role="region" aria-label="À corriger"><span class="pcl-res-t">À corriger</span><span class="pcl-res-l">${L.map(x => `<button type="button" class="btn btn--sm pcl-res-b" ${x.attr}${x.titre ? ` title="${esc(x.titre)}"` : ''}>${pt(x.sig)}${x.txt}</button>`).join('')}${o.apres || ''}</span></div>`
      : o.ok ? `<div class="pcl-res-l2"><p class="pcl-res-ok">${esc(o.ok)}</p>${o.apres || ''}</div>` : '';
    return `<section class="card pcl-res" aria-label="${esc(o.aria)}"><div class="pcl-res-l1${o.ctx && o.ctx.length ? '' : ' pcl-res-l1--court'}">
        <div class="pcl-res-v"><span class="pcl-res-kv">${o.v}</span>${o.et ? `<span class="pcl-res-et">${o.et.sig ? pt(o.et.sig) : ''}${esc(o.et.mot)}</span>` : ''}</div>
        <div class="pcl-res-q">${esc(o.q)}${o.q2 ? `<span>${o.q2}</span>` : ''}</div>
        ${(o.ctx || []).map((c, i) => `<div class="pcl-res-c${i ? ' pcl-res-sep' : ''}">${c}</div>`).join('')}</div>${l2}</section>`;
  }
  /** Le bloc où mène un point de « À corriger » : à l'écran (défilement doux seulement sans prefers-reduced-motion: reduce),
   *  encadré de --accent un instant. Les rendus suivants (la fiche qui arrive) gardent l'encadré là où en est son animation. */
  const doux = () => !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  function montrer(sel) { st.vu = { sel, t0: Date.now(), defiler: true }; vuAppliquer(); }
  function vuAppliquer() {
    const v = st.vu;
    if (!v || !st.el) { return; }
    const ecoule = Date.now() - v.t0;
    if (ecoule > 1800) { st.vu = null; return; }
    const el = st.el.querySelector(v.sel);
    if (!el) { return; }
    if (v.defiler) { v.defiler = false; el.style.scrollMarginTop = '16px'; el.scrollIntoView({ behavior: doux() ? 'smooth' : 'auto', block: 'nearest' }); }
    el.classList.add('pcl-vu'); el.style.animationDelay = (-ecoule) + 'ms';
    clearTimeout(v.tm); v.tm = setTimeout(() => { const e2 = st.el.querySelector(v.sel); if (e2) { e2.classList.remove('pcl-vu'); } if (st.vu === v) { st.vu = null; } }, 1800 - ecoule);
  }
  function fenetre(titre, corps, pied, large) {
    return `<div class="confirm pcl-fen" data-act="fermer-fond"><div class="confirm__box card${large ? ' pcl-fen-l' : ''}" role="dialog" aria-modal="true" aria-label="${esc(titre)}">
      <div class="pcl-fen-tete"><h3>${esc(titre)}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>${corps}
      ${st.mo && st.mo.err ? `<p class="error">${esc(st.mo.err)}</p>` : ''}${st.mo && st.mo.ok ? `<p class="pcl-ok">${esc(st.mo.ok)}</p>` : ''}
      ${pied ? `<div class="confirm__actions">${pied}</div>` : ''}</div></div>`;
  }
  /** Un champ d'un formulaire : sa valeur vit dans st.mo.f[k] (ou l'objet `o`), écrite à la saisie sans rendre. Un champ
   *  de l'assistant (`src`) garde le préfixe « f » même sous une fenêtre ouverte : deux champs au même id, et le focus rendu
   *  après un rendu partait dans le champ caché de l'assistant (relecture du 27/11/2026). */
  function champ(k, l, o) {
    o = o || {}; const src = o.src || (st.mo && st.mo.f) || {}, v = src[k] == null ? '' : src[k];
    const attr = `id="pcl-c-${esc(o.ou || (o.src || !st.mo ? 'f' : 'm'))}-${esc(k)}" data-f="${esc(k)}"${o.ou ? ` data-ou="${esc(o.ou)}"` : ''}${o.liste ? ` list="${esc(o.liste)}"` : ''}`;
    let w;
    if (o.choix) { w = `<select ${attr}>${o.choix.map(([cv, cl]) => `<option value="${esc(cv)}"${String(v) === String(cv) ? ' selected' : ''}>${esc(cl)}</option>`).join('')}</select>`; }
    else if (o.type === 'case') { return `<label class="pcl-case${o.plein ? ' plein' : ''}"><input type="checkbox" ${attr}${v ? ' checked' : ''}> ${esc(l)}</label>`; }
    else if (o.type === 'zone') { w = `<textarea rows="${o.lignes || 3}" ${attr} placeholder="${esc(o.aide || '')}">${esc(v)}</textarea>`; }
    else { w = `<input type="${o.type || 'text'}" ${attr} value="${esc(v)}"${o.aide ? ` placeholder="${esc(o.aide)}"` : ''}${o.lecture ? ' readonly' : ''}>`; }
    return `<label class="pcl-champ${o.plein ? ' plein' : ''}"><span>${esc(l)}${o.requis ? ' <em>*</em>' : ''}</span>${w}</label>`;
  }
  /** Le délai de paiement d'une entreprise, lu (décision 07 de l'audit du 04/12/2026) : TF Buddy ne le prend sur aucune route
   *  de modification, et le nouvel écran Entreprises du panel le montre sans le modifier ; il se choisit à chaque facture
   *  différée (Factures, prérempli de ce délai). */
  const delaiLu = d => `<div class="pcl-champ"><span>Délai de paiement</span><p class="pcl-lu">${+d > 0 ? esc(String(+d)) + ' jours' : 'non fixé'} <span class="pcl-aide">· se choisit à chaque facture différée</span></p></div>`;
  /** « Préparer une offre » : la page Offres, sur ce client. */
  function offre(c) {
    if (!st.aller) { return; }
    st.aller('offres', { offre: { client: { id: c.id, nom: c.nom, b2b: !!c.b2b, ville: c.ville || '' }, note: 'Offre pour ' + c.nom + ' (depuis Clients).', source: 'clients' } });
  }

  function tete() {
    const n = (o, k) => o && o.d ? ` <span class="page-tabs__count">${nf(o.d[k])}</span>` : '';
    // Les bureaux : rail › Livraison › Bureaux (03/12/2026).
    const ong = [['b2c', 'Particuliers', n(st.p, 'total')], ['b2b', 'Entreprises B2B', n(st.e, 'total')], ['an', 'Analyse B2B', '']];
    const act = st.onglet === 'b2c' ? `<button type="button" class="btn" data-act="n-ouvrir">Nettoyer la base</button><button type="button" class="btn btn--primary" data-act="p-ajouter">${SVG(ICO.plus)}Ajouter un client</button>`
      : st.onglet === 'b2b' ? `<button type="button" class="btn btn--primary" data-act="e-ajouter">${SVG(ICO.plus)}Ajouter une entreprise</button>` : '';
    // Le titre : le dashboard met déjà le sien (le magasin, « Clients ») ; le module ne garde que son action (26/11/2026).
    return `<div class="pcl-tete">${st.titre ? `<div><p class="pcl-kicker">${esc(st.nomShop || 'Magasin ' + st.shop)}</p><h1>Clients</h1></div>` : ''}<span class="pcl-sp"></span>${act}</div>
      <nav class="page-tabs pcl-tabs" aria-label="Clients">${ong.map(([k, l, c]) => `<button type="button" class="page-tabs__tab${st.onglet === k ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}${c}</button>`).join('')}
      <span class="pcl-sp"></span>${window.DashTfb ? (tfbEtat().connecte ? `<span class="pcl-tfb" title="Les données du panel se lisent avec le compte TF Buddy du magasin, connecté sur cet appareil">TF Buddy : compte du magasin connecté${tfbDiagTexte() ? ' — <span class="pcl-tfb-ko">' + esc(tfbDiagTexte()) + '</span>' : ''} · <button type="button" class="linklike" data-act="tfb-deconnecter">déconnecter</button></span>` : `<button type="button" class="linklike" data-act="tfb-connecter">connecter TF Buddy</button>`) : ''}<button type="button" class="linklike" data-act="aller-offres">Les offres : Vendre › Offres</button></nav>`;
  }

  /* ── Particuliers ─────────────────────────────────────────────────────────────────────────────────────────── */
  /** Le compte en ligne d'un particulier (28/11/2026, Sam : « rajoute dans la liste si le client a un compte online ») : TF Buddy
   *  note sa dernière connexion au webshop (last_login_at), qui n'existe que s'il a un mot de passe. */
  function compteEnLigne(c) {
    return c.enLigne ? `<span class="pcl-et-ok">En ligne</span><span class="sub">connecté le ${fD(c.connexion)}</span>`
      : `<span class="pcl-et-off">Pas de compte</span>${c.email ? '<span class="sub">e-mail connu</span>' : ''}`;
  }
  /** La part des particuliers qui ont un compte en ligne (le webshop), une jauge. */
  function jaugeEnLigne(d) {
    if (d.enLigne == null || !d.total) { return ''; }
    const p = Math.round(100 * d.enLigne / d.total);
    return `<div class="pcl-jauge"><div class="pcl-jauge-t">Compte en ligne <span class="pcl-jauge-v">${p} %</span></div>
      <div class="pcl-jauge-b" role="progressbar" aria-label="Part des particuliers avec un compte en ligne" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${p}"><i style="width:${p}%"></i></div>
      <div class="pcl-jauge-s">${nf(d.enLigne)} sur ${nf(d.total)} clients</div></div>`;
  }
  /* ── La fidélité (28/11/2026, Sam : « dans clients rajouter un indicateur de fidélité du client, rien si pas de fidélité ;
   *    on clique, et dans le tiroir avec le détail, le spider ») ──────────────────────────────────────────────────────────
   * Le profil de fréquence du client (Fidélité › Profils clients : Découverte … Fanbase, réglés au cockpit), lu sur ses
   * tickets reconnus en caisse ; rien pour un client que la caisse n'a pas reconnu sur la mémoire (90 jours). */
  function fidDe(id) {
    const d = st.f.d;
    if (!d || st.f.shop !== st.shop || !d.clients) { return null; }
    const c = d.clients[id], p = c && (d.profils || []).find(x => String(x.id) === String(c.profil));
    return p ? { c, p, d } : null;
  }
  const fidDepuis = j => j == null ? '' : j === 0 ? 'passé aujourd’hui' : j === 1 ? 'passé hier' : 'passé il y a ' + j + ' j';
  /** L'indicateur de la liste : la pastille et le nom du profil, le dernier passage dessous ; un clic ouvre la fiche sur le radar. */
  function fidelite(id) {
    const x = fidDe(id);
    if (!x) { return ''; }
    return `<button type="button" class="pcl-fid" data-act="p-fid" data-id="${esc(id)}" title="${esc(x.p.nom + ' : ' + x.p.condition + ' — voir son radar')}"><i style="background:${esc(x.p.couleur)}" aria-hidden="true"></i>${esc(x.p.nom)}</button><span class="sub">${esc(fidDepuis(x.c.depuis))}</span>`;
  }
  /** Sa fidélité dans la fiche : le profil sur une ligne, quatre chiffres, la frise de ses passages et le radar
   *  (récurrence ou type d'achat) face à la moyenne du magasin. */
  function blocFidelite(id) {
    const F = st.f;
    if (!F.d || F.shop !== st.shop) { return F.lecture ? `<div class="pcl-bloc" id="pcl-fid"><h4>Fidélité</h4>${attente('Lecture des passages en caisse…')}</div>` : ''; }
    const x = fidDe(id);
    if (!x) { return ''; }
    const { c, p, d } = x, M = d.moyenne || {}, R = window.DashFidelite;
    const achat = F.vue === 'achat' && !!c.familles;
    const serie = { c: p.couleur, lib: p.nom }, moy = 'Moyenne des ' + nf(d.scannes) + ' clients scannés';
    const radar = !R ? '' : achat
      ? R.radar([{ v: M.familles, c: 'var(--color-text-muted)', fond: 0.06, w: 1.2 }, { v: c.familles, c: p.couleur, fond: 0.16, w: 2.2 }], d.familles, 310, 80) + R.legende(serie, moy)
      : R.radar([{ v: M.radar, c: 'var(--color-text-muted)', fond: 0.06, w: 1.2 }, { v: c.radar, c: p.couleur, fond: 0.16, w: 2.2 }], d.axes, 310) + R.legende(serie, moy);
    const choix = c.familles ? seg('p-fid-vue', achat ? 'achat' : 'recurrence', [['recurrence', 'Récurrence'], ['achat', 'Type d’achat']]) : '';
    const tk = Math.max(1, c.tk), k = (v, l, t) => `<div title="${esc(t)}"><div class="v">${v}</div><div class="k">${l}</div></div>`;
    return `<div class="pcl-bloc pcl-fid-bloc" id="pcl-fid"><h4>Fidélité<span>reconnu en caisse sur ${nf(d.memoire)} jours</span></h4>
      <div class="pcl-fid-tete"><span><span class="pcl-fid"><i style="background:${esc(p.couleur)}" aria-hidden="true"></i>${esc(p.nom)}</span> <small>${esc(p.condition)}</small></span><small>${esc(fidDepuis(c.depuis))}</small></div>
      <div class="pcl-fid-k">${k(nf(c.rythme, 1), 'par mois', nf(c.passagesFenetre) + ' passages sur les ' + nf(d.fenetre) + ' derniers jours, ramenés à un mois')}${k(nf(c.passages), 'en ' + nf(d.memoire) + ' j', 'passages (jours avec un ticket) sur ' + nf(d.memoire) + ' jours')}
        ${k(fE(c.eur / tk), 'panier', 'panier moyen sur ' + nf(c.tk) + ' ticket' + (c.tk > 1 ? 's' : ''))}${k(nf(Math.round(100 * c.cmd / tk)) + ' %', 'commande', 'part de ses tickets passés en commande')}</div>
      ${friseFid(c, d, p, id)}
      <div class="pcl-fid-radar" title="${achat ? 'La part de ses articles par famille, en % (80 au bord).' : '0 au centre, 100 au bord : fréquence, récence, ancienneté, panier, diversité et achats au comptoir.'}">${choix ? `<div class="pcl-fid-seg">${choix}</div>` : ''}${radar}</div>
      ${st.aller ? '<button type="button" class="linklike" data-act="p-fid-historique" data-id="' + esc(id) + '">Son historique : Fidélité ›</button>' : ''}</div>`;
  }
  /** « Quand il vient » (28/11/2026, maquette A choisie par Sam : « la frise des 90 jours ») : un trait par jour de la
   *  mémoire, plein le jour d'un passage, à la couleur de son profil ; les mois dessous ; le plus long creux en mots. */
  const isoPlus = (iso, n) => { const t = new Date(iso + 'T12:00:00Z'); t.setUTCDate(t.getUTCDate() + n); return t.toISOString().slice(0, 10); };
  const ecartJ = (a, b) => Math.round((Date.parse(b + 'T12:00:00Z') - Date.parse(a + 'T12:00:00Z')) / 86400000);
  const fJM = iso => +iso.slice(8, 10) + ' ' + MOIS[+iso.slice(5, 7) - 1];
  const JSEM = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'], JSEML = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const jourC = iso => JSEM[new Date(iso + 'T12:00:00Z').getUTCDay()] + ' ' + iso.slice(8, 10) + '/' + iso.slice(5, 7);
  function friseFid(c, d, p, id) {
    if (!Array.isArray(c.jours) || !d.au) { return ''; }
    const n = Math.max(7, +d.memoire || 90), debut = isoPlus(d.au, -(n - 1)), vu = {};
    c.jours.forEach((j, i) => { vu[j] = Array.isArray(c.montants) ? c.montants[i] : null; });
    const sel = st.f.sel && st.f.sel.client === id ? st.f.sel.jour : null;
    const jours = Array.from({ length: n }, (_, i) => isoPlus(debut, i));
    const traits = jours.map(j => { const we = (new Date(j + 'T12:00:00Z').getUTCDay() + 6) % 7 >= 5;
      return j in vu ? `<i class="on${sel === j ? ' sel' : sel ? ' pale' : ''}" style="background:${esc(p.couleur)}" title="${esc(jourC(j) + (vu[j] != null ? ' · ' + fE(vu[j]) : ''))}"></i>` : `<i${we ? ' class="we"' : ''}></i>`; }).join('');
    const mois = jours.map((j, i) => j.slice(8) === '01' && i < n - 8 ? `<span style="left:${(100 * i / n).toFixed(1)}%">${MC[+j.slice(5, 7) - 1]}</span>` : '').join('');
    // Le plus long creux : entre deux passages, ou depuis le dernier (en cours).
    const L = c.jours.filter(j => j >= debut && j <= d.au).sort();
    let creux = { n: 0 };
    L.forEach((j, i) => { if (i) { const e = ecartJ(L[i - 1], j); if (e > creux.n) { creux = { n: e, du: L[i - 1], au: j }; } } });
    const enCours = L.length ? ecartJ(L[L.length - 1], d.au) : 0;
    const dit = L.length <= 1 ? `<b>1 passage</b>${L.length ? ', le ' + esc(fJM(L[0])) : ''}`
      : `<b>${nf(L.length)} passages</b> · ` + (enCours > creux.n ? `<b>aucun depuis ${nf(enCours)} jours</b>` : `le plus long creux : <b>${nf(creux.n)} jours</b>, du ${esc(creux.du.slice(0, 7) === creux.au.slice(0, 7) ? String(+creux.du.slice(8, 10)) : fJM(creux.du))} au ${esc(fJM(creux.au))}`);
    // Un clic sur la frise ouvre le ticket du passage le plus proche (un trait ne fait que 3 px) ; Entrée, le dernier.
    return `<div class="pcl-fid-quand"><div class="lab">Ses passages<span>${nf(n)} jours · un clic sur un trait : son ticket</span></div>
      <div class="pcl-frise" id="pcl-frise" role="button" tabindex="0" data-act="p-fid-frise" data-id="${esc(id)}" data-n="${n}" data-debut="${esc(debut)}" aria-label="${esc(nf(L.length) + ' passages sur ' + n + ' jours : ouvrir le ticket du dernier passage')}">${traits}</div><div class="pcl-frise-m">${mois}<span class="auj">auj.</span></div>
      ${sel ? ticketFid(id, sel, L) : ''}<p class="dit">${dit}</p></div>`;
  }
  const CANAUX_TK = { comptoir: 'Comptoir', commande: 'Commande', webshop: 'Webshop' };
  /** Le ticket du passage choisi, sous la frise : le jour, le canal, l'heure et le n°, les lignes, la remise, le total ;
   *  ‹ › le passage d'avant ou d'après, × ferme. Plusieurs tickets le même jour : l'un sous l'autre. */
  function ticketFid(id, jour, L) {
    const x = st.f.tk[id + '|' + jour] || { lecture: true }, i = L.indexOf(jour), av = L[i - 1], ap = L[i + 1];
    const nav = `<div class="pcl-tk-nav">${av ? `<button type="button" class="linklike" data-act="p-fid-jour" data-id="${esc(id)}" data-v="${esc(av)}">‹ ${esc(jourC(av))}</button>` : '<span></span>'}${ap ? `<button type="button" class="linklike" data-act="p-fid-jour" data-id="${esc(id)}" data-v="${esc(ap)}">${esc(jourC(ap))} ›</button>` : '<span></span>'}</div>`;
    const tete = `<div class="pcl-tk-h"><b>${esc(JSEML[new Date(jour + 'T12:00:00Z').getUTCDay()] + ' ' + fJM(jour))}</b><button type="button" class="x" data-act="p-fid-fermer" aria-label="Fermer le ticket">×</button></div>`;
    let corps;
    if (x.lecture) { corps = `<p class="pcl-tk-m">Lecture du ticket dans TF Buddy…</p>`; }
    else if (x.err) { corps = `<p class="pcl-tk-m error">${esc(x.err)}</p>`; }
    else {
      corps = x.d.tickets.map(t => {
        const lignes = t.lignes.length ? `<div class="pcl-tk-l">${t.lignes.map(l => `<span class="q">${nf(l.q, l.q % 1 ? 2 : 0)}×</span><span class="n">${esc(l.nom)}${l.portion ? ` <small>portion ${esc(l.portion)}</small>` : ''}</span><span class="t">${l.total != null ? fE(l.total) : l.pu != null ? fE(l.pu * l.q) : ''}</span>`).join('')}</div>`
          : `<p class="pcl-tk-m">${t.lu ? 'Ticket sans article.' : 'Les articles de ce ticket ne se lisent pas dans TF Buddy pour l’instant.'}</p>`;
        return `<div class="pcl-tk-un"><div class="pcl-tk-h2"><span class="pcl-tk-c">${esc(CANAUX_TK[t.canal] || 'Commande')}</span>${esc(t.heure)} · ticket n° ${esc(t.id)}</div>${lignes}
          ${t.remise ? `<div class="pcl-tk-s"><span>dont remise</span><span>− ${fE(t.remise)}</span></div>` : ''}<div class="pcl-tk-s tot"><span>Total</span><span>${fE(t.montant)}</span></div></div>`;
      }).join('');
    }
    return `<div class="pcl-tk" id="pcl-tk">${tete}${corps}${nav}</div>`;
  }
  /* ── Nettoyer la base (28/11/2026, panel/src/clients_nettoyage.php) ─────────────────────────────────────────── */
  function ouvrirNettoyage() {
    ouvrir('n-nettoyer', {}, { d: null, exclus: {}, prog: null, fin: null });
    const m = st.mo;
    lire('/dashboard/clients/nettoyage').then(d => { if (st.mo === m) { m.d = d; } }).catch(e => { if (st.mo === m) { m.err = e.message; } }).finally(rendre);
  }
  function fenNettoyage(m) {
    const d = m.d;
    if (!d) { return fenetre('Nettoyer la base', m.err ? '' : attente('Lecture des particuliers dans TF Buddy…'), '', true); }
    const P = d.propositions, choisis = P.filter(x => !m.exclus[x.id]).length, enCours = m.prog && !m.fin;
    const regle = `<p class="pcl-aide">Les prénoms et les noms écrits TOUT EN MAJUSCULES ou tout en minuscules passent en Nom Propre
      (« JEAN-PIERRE » → « Jean-Pierre », « VAN DEN BERGHE » → « Van den Berghe ») ; les espaces en trop partent ; l’e-mail passe en minuscules.
      Une casse déjà mêlée (« McDonald ») ne bouge pas, ni le téléphone, ni « ... » : un nom incomplet se complète à la main. Rien ne s’efface, et le nettoyage s’annule.</p>`;
    const cellule = (x, cote) => esc(cote === 'apres' ? x.nomApres : x.nom) + (x.apres.email != null ? `<span class="sub">${esc(cote === 'apres' ? x.apres.email : x.avant.email)}</span>` : '');
    const lignes = P.map(x => `<tr${m.exclus[x.id] ? ' class="pcl-n-off"' : ''}><td class="pcl-n-case"><input type="checkbox" data-n-id="${x.id}"${m.exclus[x.id] ? '' : ' checked'}${enCours || m.fin ? ' disabled' : ''} aria-label="Mettre en forme ${esc(x.nom)}"></td>
      <td class="pcl-n-avant">${cellule(x, 'avant')}${x.incomplet ? ' <span class="pcl-et-att">nom incomplet</span>' : ''}</td><td class="pcl-n-fl" aria-hidden="true">→</td><td>${cellule(x, 'apres')}</td></tr>`).join('');
    const dernier = d.dernier && d.dernier.restants > 0 && !m.fin ? `<p class="pcl-n-dernier">Dernier nettoyage le ${fD(String(d.dernier.le).slice(0, 10))} : ${nf(d.dernier.restants)} fiche${d.dernier.restants > 1 ? 's' : ''} mise${d.dernier.restants > 1 ? 's' : ''} en forme. <button type="button" class="linklike" data-act="n-annuler" data-v="${esc(d.dernier.lot)}"${enCours ? ' disabled' : ''}>Annuler ce nettoyage</button></p>` : '';
    const prog = m.prog ? `<div class="pcl-n-prog"><div class="pcl-jauge-b"><i style="width:${m.prog.total ? Math.round(100 * m.prog.fait / m.prog.total) : 0}%"></i></div>
      <div class="pcl-n-prog-t">${m.prog.annulation ? 'Annulation' : 'Mise en forme'} : ${nf(m.prog.fait)} / ${nf(m.prog.total)}${m.prog.echecs.length ? ` · ${nf(m.prog.echecs.length)} refusée${m.prog.echecs.length > 1 ? 's' : ''}` : ''}${m.prog.laisses ? ` · ${nf(m.prog.laisses)} laissée${m.prog.laisses > 1 ? 's' : ''} (modifiée${m.prog.laisses > 1 ? 's' : ''} depuis)` : ''}</div></div>` : '';
    const fin = m.fin ? `<p class="pcl-ok">${esc(m.fin)}</p>${m.prog && m.prog.echecs.length ? `<ul class="pcl-n-echecs">${m.prog.echecs.slice(0, 12).map(e => `<li>${esc(e.nom || 'client n° ' + e.id)} : ${esc(e.motif)}</li>`).join('')}</ul>` : ''}
      ${m.lot && !m.prog.annulation ? `<p class="pcl-n-dernier"><button type="button" class="linklike" data-act="n-annuler" data-v="${esc(m.lot)}">Annuler ce nettoyage</button> : les fiches reprennent leur forme d’avant.</p>` : ''}` : '';
    const corps = !P.length ? `${regle}<p class="pcl-ok">Les ${nf(d.total)} fiches du magasin sont déjà en forme.</p>${dernier}`
      : `${regle}<div class="pcl-n-tete"><span><b>${nf(P.length)}</b> fiche${P.length > 1 ? 's' : ''} sur ${nf(d.total)} à mettre en forme · ${nf(d.regles.noms)} nom${d.regles.noms > 1 ? 's' : ''} · ${nf(d.regles.emails)} e-mail${d.regles.emails > 1 ? 's' : ''}</span>
          ${enCours || m.fin ? '' : `<button type="button" class="linklike" data-act="n-tous">${choisis === P.length ? 'Tout décocher' : 'Tout cocher'}</button>`}</div>
        ${dernier}${prog}${fin}<div class="pcl-n-liste"><table class="ds-table pcl-n-table"><thead><tr><th></th><th>Avant</th><th></th><th>Après</th></tr></thead><tbody>${lignes}</tbody></table></div>`;
    const pied = m.fin ? `<button type="button" class="btn btn--primary" data-act="fermer">Fermer</button>`
      : `<button type="button" class="btn btn--ghost" data-act="fermer"${enCours ? ' disabled' : ''}>Annuler</button><button type="button" class="btn btn--primary${enCours ? ' is-busy' : ''}" data-act="n-appliquer"${enCours || !choisis ? ' disabled' : ''}>${enCours ? 'Mise en forme…' : `Mettre en forme ${nf(choisis)} fiche${choisis > 1 ? 's' : ''}`}</button>`;
    return fenetre('Nettoyer la base', corps, P.length || m.fin ? pied : `<button type="button" class="btn btn--primary" data-act="fermer">Fermer</button>`, true);
  }
  /** Les fiches cochées, par lots de `lotMax` (25), l'un après l'autre : l'avancement se voit, un refus ne bloque pas le reste. */
  function appliquerNettoyage() {
    const m = st.mo, d = m.d, ids = d.propositions.filter(x => !m.exclus[x.id]).map(x => x.id), n = d.lotMax || 25;
    if (!ids.length) { return; }
    const noms = {}; d.propositions.forEach(x => { noms[x.id] = x.nom; });
    m.prog = { fait: 0, total: ids.length, echecs: [], laisses: 0, nonNotes: 0 }; m.err = null; m.lot = null; rendre();
    const lot = i => {
      if (i >= ids.length || st.mo !== m) { return Promise.resolve(); }
      return envoyer('/dashboard/clients/nettoyage', { action: 'appliquer', ids: ids.slice(i, i + n), lot: m.lot || undefined }).then(r => {
        m.lot = r.lot; m.prog.nonNotes += r.nonNotes || 0; m.prog.fait += r.faits.length + r.echecs.length + (r.ignores || 0); m.prog.echecs = m.prog.echecs.concat(r.echecs.map(e => Object.assign({ nom: noms[e.id] }, e))); rendre();
        return lot(i + n);
      });
    };
    // Les fiches dont l'annulation n'a pas pu être notée sont dites (05/12/2026, audit complet, part 6, A3).
    lot(0).then(() => { const ok = m.prog.total - m.prog.echecs.length, nn = m.prog.nonNotes; m.fin = `${nf(ok)} fiche${ok > 1 ? 's' : ''} mise${ok > 1 ? 's' : ''} en forme dans TF Buddy.${nn ? ` ${nf(nn)} ne ${nn > 1 ? 'pourront' : 'pourra'} pas être annulée${nn > 1 ? 's' : ''} : ${nn > 1 ? 'leur' : 'sa'} forme d’avant n’a pas été notée.` : ''}`; })
      .catch(e => { m.err = e.message + ' — ce qui est déjà fait le reste, et s’annule.'; m.fin = `${nf(m.prog.fait)} fiche${m.prog.fait > 1 ? 's' : ''} traitée${m.prog.fait > 1 ? 's' : ''} avant l’arrêt.`; })
      .finally(() => { rendre(); lireParticuliers(true); });
  }
  function annulerNettoyage(lotId) {
    const m = st.mo; if (!m || !lotId) { return; }
    const total = m.d && m.d.dernier && m.d.dernier.lot === lotId ? m.d.dernier.restants : (m.prog ? m.prog.total - m.prog.echecs.length : 0);
    m.prog = { fait: 0, total, echecs: [], laisses: 0, annulation: true }; m.fin = null; m.err = null; rendre();
    const tour = () => envoyer('/dashboard/clients/nettoyage', { action: 'annuler', lot: lotId }).then(r => {
      m.prog.fait += r.annules + r.laisses; m.prog.laisses += r.laisses; m.prog.echecs = m.prog.echecs.concat(r.echecs); rendre();
      return r.reste > 0 && st.mo === m ? tour() : null;
    });
    tour().then(() => { m.fin = `Nettoyage annulé : ${nf(m.prog.fait - m.prog.laisses)} fiche${m.prog.fait - m.prog.laisses > 1 ? 's' : ''} remise${m.prog.fait - m.prog.laisses > 1 ? 's' : ''} comme avant.`; m.lot = null; })
      .catch(e => { m.err = e.message; m.fin = 'L’annulation s’est arrêtée.'; }).finally(() => { rendre(); lireParticuliers(true); });
  }
  function vueParticuliers() {
    const P = st.p, d = P.d;
    const barre = `<div class="pcl-filtres"><input id="pcl-pq" type="search" placeholder="Nom, téléphone, e-mail" value="${esc(P.q)}" autocomplete="off">
      <span class="pcl-grp">Avec ${seg('p-filtre', P.filtre, [['', 'Tous'], ['remise', 'Une remise' + (d ? ' · ' + nf(d.avecRemise) : '')], ['incomplet', 'Nom incomplet' + (d && d.incomplets != null ? ' · ' + nf(d.incomplets) : '')]])}</span>
      <span class="pcl-grp">Compte en ligne ${seg('p-compte', P.compte, [['', 'Tous'], ['en_ligne', 'En ligne' + (d && d.enLigne != null ? ' · ' + nf(d.enLigne) : '')], ['sans_compte', 'Pas de compte' + (d && d.enLigne != null ? ' · ' + nf(d.total - d.enLigne) : '')]])}</span>
      <span class="pcl-sp"></span><button type="button" class="linklike" data-act="relire">relire</button></div>`;
    let corps;
    if (P.err && !d) { corps = `<div class="pcl-vide error">${esc(P.err)}</div>`; }
    else if (!d) { corps = attente('Lecture des particuliers du magasin…'); }
    else if (!d.clients.length) { corps = `<div class="pcl-vide">${d.q ? 'Aucun particulier ne répond à « ' + esc(d.q) + ' ».' : 'Aucun particulier.'}</div>`; }
    else {
      const F = st.f, thFid = `<th${F.err ? ` title="${esc('Fidélité illisible : ' + F.err)}"` : ''}>Fidélité${F.lecture && !F.d ? '<span class="sub">lecture…</span>' : F.err ? '<span class="sub">illisible</span>' : ''}</th>`;
      corps = `<div class="table-scroll"><table class="ds-table pcl-table"><thead><tr><th>Client</th><th>Téléphone</th><th>Compte en ligne</th>${thFid}<th class="num">Remise</th><th></th></tr></thead><tbody>
        ${d.clients.map(c => `<tr class="pcl-ligne${P.sel === c.id ? ' is-sel' : ''}" data-act="p-sel" data-id="${c.id}"><td>${esc(c.nom)}${c.incomplet ? ' <span class="pcl-et-att" title="La caisse a tapé « ... » à la place du prénom ou du nom : à compléter au comptoir">nom incomplet</span>' : ''}<span class="sub">${[c.cp, c.ville].filter(Boolean).map(esc).join(' ') || (c.cree ? 'depuis ' + fD(c.cree) : '')}</span></td>
          <td>${esc(c.tel) || '<span class="muted">—</span>'}</td><td>${compteEnLigne(c)}</td><td>${fidelite(c.id)}</td><td class="num">${c.remise ? nf(c.remise, 1).replace(',0', '') + ' %' : '<span class="muted">—</span>'}</td>
          <td class="num"><button type="button" class="btn btn--sm" data-act="p-offre" data-id="${c.id}">Offre</button></td></tr>`).join('')}</tbody></table></div>
        <div class="pcl-pied">${d.trouves > d.clients.length ? nf(d.trouves) + ' trouvés, les ' + d.clients.length + ' premiers montrés : précisez la recherche.' : nf(d.trouves) + (d.q ? ' trouvé' + (d.trouves > 1 ? 's' : '') : ' — les derniers créés d’abord ; cherchez par le nom, le téléphone ou l’e-mail.')}</div>`;
    }
    // Le résumé (26/11/2026, §7.13) : le nombre de particuliers, une liste à lire — pas de « À corriger ».
    // La jauge du compte en ligne et « À corriger » (28/11/2026, Sam : « rajouter une jauge avec le % de clients en ligne
    // par rapport à tous les clients », « un bouton nettoyage de la base », les noms incomplets signalés, jamais effacés).
    const res = d ? resume({ aria: 'Résumé des particuliers', v: nf(d.total), q: 'particuliers dans TF Buddy', q2: `${nf(d.avecRemise)} avec une remise personnelle${d.lu ? ' · lus à ' + esc(d.lu) : ''}`,
      ctx: [jaugeEnLigne(d), d.incomplets != null ? `<p>${nf(d.incomplets)} nom${d.incomplets > 1 ? 's' : ''} incomplet${d.incomplets > 1 ? 's' : ''}<span>« ... » tapé à la caisse : à compléter au comptoir</span></p>` : ''],
      L: [d.aMettreEnForme ? { sig: 'prize', txt: `${nf(d.aMettreEnForme)} fiche${d.aMettreEnForme > 1 ? 's' : ''} à mettre en forme`, attr: 'data-act="n-ouvrir"', titre: 'Nettoyer la base : les noms en MAJUSCULES passent en Nom Propre' } : null,
        d.incomplets && P.filtre !== 'incomplet' ? { sig: 'prize', txt: `${nf(d.incomplets)} nom${d.incomplets > 1 ? 's' : ''} incomplet${d.incomplets > 1 ? 's' : ''}`, attr: 'data-act="p-filtre" data-v="incomplet"', titre: 'Voir les fiches à compléter' } : null].filter(Boolean),
      ok: 'Les fiches sont en forme.' }) : '';
    return `<div class="pcl-2"><div>${res}<section class="card pcl-carte">${barre}${P.lecture && d ? '<div class="pcl-fil"></div>' : ''}${corps}</section></div>${ficheParticulier()}</div>`;
  }
  function ficheParticulier() {
    const P = st.p;
    if (!P.sel) { return `<aside class="card pcl-fiche pcl-fiche-vide">Choisissez un client dans la liste : sa fiche s’ouvre ici.</aside>`; }
    if (P.ficheErr) { return `<aside class="card pcl-fiche"><div class="pcl-bloc error">${esc(P.ficheErr)}</div></aside>`; }
    const F = P.fiche;
    if (!F) { return `<aside class="card pcl-fiche">${attente('Lecture de la fiche…')}</aside>`; }
    const c = F.client, adr = [[c.street, c.street_number].filter(Boolean).join(' '), [c.zip, c.city].filter(Boolean).join(' ')].filter(Boolean).join(', ');
    const mien = +c.id_main_shop === +st.shop;
    // La fiche serrée (28/11/2026, Sam : « compresser légèrement le drawer », maquette A de
    // panel/docs/maquettes/clients-fidelite-fiche) : la remise et le paiement différé dans la ligne sous le nom (la ville
    // est dans l'adresse), l'aide « Passer en entreprise » dans le titre du bouton ; le radar tient sur un écran 1080p.
    const meta = [c.create_timestamp ? 'client depuis ' + fD(String(c.create_timestamp).slice(0, 10)) : '',
      // Le texte courant, sans <b> (05/12/2026, audit complet, part 6, D5) : le poids ne marque pas une valeur.
      c.personal_discount_percent ? 'remise ' + nf(c.personal_discount_percent, 1).replace(',0', '') + ' %' : 'sans remise',
      c.can_deferral ? 'paiement différé' : 'pas de paiement différé', mien ? '' : 'créé par un autre magasin'].filter(Boolean).join(' · ');
    return `<aside class="card pcl-fiche pcl-fiche-defile pcl-serre"><div class="pcl-ft"><div class="pcl-fnom">${esc(c.nom)}</div><div class="pcl-fmeta">${meta}</div></div>
      <div class="pcl-bloc"><h4>Coordonnées</h4>${ligneF('Téléphone', c.phone ? `<a href="tel:${esc(String(c.phone).replace(/\s/g, ''))}">${esc(c.phone)}</a>` : '')}${ligneF('E-mail', c.email ? `<a href="mailto:${esc(c.email)}">${esc(c.email)}</a>` : '')}${ligneF('Adresse', esc(adr))}${c.comment ? ligneF('Note', esc(c.comment)) : ''}
        ${ligneF('Compte en ligne', c.connexion ? `<span class="pcl-et-ok" title="Dernière connexion au webshop">En ligne</span> ${fD(c.connexion)}` : '<span class="pcl-et-off">Pas de compte</span>')}</div>
      <div class="pcl-bloc pcl-acts"><button type="button" class="btn btn--primary btn--sm" data-act="p-offre" data-id="${c.id}">Préparer une offre</button><button type="button" class="btn btn--sm" data-act="p-modifier">Modifier</button>
        <button type="button" class="btn btn--sm" data-act="p-entreprise" title="Le numéro de TVA se vérifie dans TF Buddy puis dans VIES et remplit la société et l’adresse ; la fiche passe dans Entreprises B2B avec ses conditions de paiement et sa remise.">Passer en entreprise</button>${mien ? '<button type="button" class="btn btn--sm btn--danger" data-act="p-supprimer">Supprimer</button>' : ''}</div>
      ${blocFidelite(c.id)}</aside>`;
  }

  /* ── Entreprises B2B ──────────────────────────────────────────────────────────────────────────────────────── */
  /** Les tranches du panel TF Buddy (lot 4, audit B 19) : le CA sur 12 mois en six, les commandes en quatre. */
  const TRANCHES_CA = [['', 'Tous'], ['lt1k', '< 1 000 €', 0, 1000], ['1-2.5k', '1 000 – 2 500 €', 1000, 2500], ['2.5-5k', '2 500 – 5 000 €', 2500, 5000], ['5-7.5k', '5 000 – 7 500 €', 5000, 7500], ['7.5-10k', '7 500 – 10 000 €', 7500, 10000], ['gt10k', '10 000 € et plus', 10000, Infinity]];
  const TRANCHES_N = [['', 'Tous'], ['1-5', '1–5', 1, 5], ['6-10', '6–10', 6, 10], ['11-19', '11–19', 11, 19], ['20+', '20 +', 20, Infinity]];
  /** Le tri d'une colonne (lot 4, audit B 19) : sa valeur, et le sens d'un premier clic (les nombres du plus grand au plus petit). */
  const SCORES_ORDRE = { A: 0, B: 1, C: 2, D: 3 };
  const TRI = { nom: [c => c.nom.toLowerCase(), 1], score: [c => SCORES_ORDRE[c.score] != null ? SCORES_ORDRE[c.score] : 4, 1], type: [c => lib(TYPES, c.type).toLowerCase(), 1], n12: [c => c.n12 || 0, -1], ca12: [c => c.ca12 || 0, -1], credit: [c => c.credit && c.credit.pct != null ? c.credit.pct : -1, -1] };
  const filtreActif = E => !!(E.q.trim() || E.score || E.ca || E.freq || E.incompl || E.tri);
  function entreprisesVisibles() {
    const E = st.e, L = E.d ? E.d.entreprises : [];
    const q = E.q.trim().toLowerCase(), qn = q.replace(/[\s.]/g, ''), qd = q.replace(/\D+/g, '');
    // Un numéro de téléphone tapé (des chiffres, des espaces, « + », « / ») se cherche dans les chiffres du téléphone.
    const tel = qd.length >= 4 && /^[\d\s.+/-]+$/.test(q);
    const ca = TRANCHES_CA.find(x => x[0] === E.ca), fq = TRANCHES_N.find(x => x[0] === E.freq);
    const V = L.filter(c => {
      if (E.incompl && !c.manques.length) { return false; }
      // La recherche : société, TVA, ville, et (comme le panel) l'e-mail et le téléphone.
      if (q && !(c.nom.toLowerCase().includes(q) || (c.tva || '').toLowerCase().replace(/[\s.]/g, '').includes(qn) || (c.ville || '').toLowerCase().includes(q)
        || (c.cherche || '').includes(q) || (tel && (c.cherche || '').includes(qd)))) { return false; }
      if (E.score && c.score !== E.score) { return false; }
      if (ca && ca[0] && !(c.ca12 >= ca[2] && c.ca12 < ca[3])) { return false; }
      if (fq && fq[0] && !(c.n12 >= fq[2] && c.n12 <= fq[3])) { return false; }
      return true;
    });
    const t = E.tri && TRI[E.tri.k];
    if (t) { const f = t[0], sens = E.tri.sens; V.sort((a, b) => { const x = f(a), y = f(b); return (x < y ? -1 : x > y ? 1 : 0) * sens || a.nom.localeCompare(b.nom, 'fr'); }); }
    return V;
  }
  /** Un en-tête qui trie (lot 4) : le sens choisi en flèche, un second clic l'inverse. */
  function thTri(k, l, num) {
    const T = st.e.tri, on = T && T.k === k;
    return `<th${num ? ' class="num"' : ''}${on ? ` aria-sort="${T.sens > 0 ? 'ascending' : 'descending'}"` : ''}><button type="button" class="pcl-tri${on ? ' is-on' : ''}" data-act="e-tri" data-v="${k}">${l}${on ? (T.sens > 0 ? ' ↑' : ' ↓') : ''}</button></th>`;
  }
  /** La fréquence d'une entreprise expliquée au survol (lot 4 ; le panel : freqHtml) : son rythme, ou pourquoi elle est inactive. */
  function freqTitre(c) {
    if (c.recurrence === 'inactif' || (c.minCommandes && c.n12 < c.minCommandes)) {
      const r = c.depuis != null && c.seuilInactif && c.depuis > c.seuilInactif ? `pas de commande depuis ${c.depuis} jours (plus de ${c.seuilInactif})`
        : c.minCommandes && c.n12 < c.minCommandes ? `moins de ${c.minCommandes} commandes en 12 mois (${c.n12})` : 'TF Buddy ne la compte pas comme régulière';
      return 'Inactive dans TF Buddy : ' + r + '.';
    }
    return `${c.n12} commande${c.n12 > 1 ? 's' : ''} sur 12 mois${c.cycle ? ', environ une tous les ' + nf(c.cycle) + ' jours' : ''}${c.depuis != null ? '. Dernière il y a ' + c.depuis + ' j' : ''}.`;
  }
  function vueEntreprises() {
    const E = st.e, d = E.d;
    if (E.err && !d) { return `<div class="pcl-vide error card">${esc(E.err)}</div>`; }
    if (!d) { return attente('Lecture des entreprises du magasin…'); }
    // Le compte dit est celui qui a lu (05/12/2026, audit complet, part 6, B5) : le consultant peut lire la liste quand le
    // magasin n'est pas connecté ; l'écran ne dit plus « le compte du magasin » à sa place.
    const riche = d.source === 'panel', L = entreprisesVisibles();
    // Le résumé (26/11/2026, §7.13) : le nombre d'entreprises ; « À corriger » : les fiches incomplètes (leurs factures et leurs
    // offres ne partent pas) et le crédit dépassé ou proche de sa limite (ce que la colonne Crédit dit déjà) — chaque bouton
    // ouvre la fiche, le geste du clic sur la ligne. Le filtre des incomplètes reste, au bout de la ligne.
    const T = d.entreprises, MAXE = 8;
    const AC = T.filter(c => c.manques.length).map(c => ({ c, sig: 'prize', txt: `${esc(c.nom)} : manque ${esc(manque(c.manques))}`, titre: 'Fiche incomplète : ses factures et ses offres ne peuvent pas partir. Ouvrir la fiche.' }))
      .concat(T.filter(c => c.credit && c.credit.alerte === 'danger').map(c => ({ c, sig: 'stop', txt: `${esc(c.nom)} : crédit dépassé (${nf(c.credit.pct)} %)`, titre: 'Ouvrir la fiche : le crédit, les factures' })))
      .concat(T.filter(c => c.credit && c.credit.alerte === 'attention').map(c => ({ c, sig: 'prize', txt: `${esc(c.nom)} : crédit proche de la limite (${nf(c.credit.pct)} %)`, titre: 'Ouvrir la fiche : le crédit, les factures' })));
    const filtreInc = d.incompletes ? `<button type="button" class="linklike" data-act="e-incompl">${E.incompl ? 'afficher toutes les entreprises' : 'n’afficher que les ' + nf(d.incompletes) + ' incomplète' + (d.incompletes > 1 ? 's' : '')}</button>` : '';
    const haut = resume({ aria: 'Résumé des entreprises', v: nf(d.total), q: 'entreprises B2B du magasin', q2: `${d.incompletes ? nf(d.incompletes) + ' à compléter · ' : ''}${d.lu ? 'lues à ' + esc(d.lu) : (riche ? 'lues avec le compte ' + ({ magasin: 'du magasin', consultant: 'consultant', admin: 'admin' }[d.compte] || 'du cockpit') : 'la liste de base et le relevé des tickets pro')}`,
      L: AC.slice(0, MAXE).map(x => ({ sig: x.sig, txt: x.txt, titre: x.titre, attr: `data-act="ac-e" data-id="${x.c.id}"` })),
      apres: (AC.length > MAXE ? `<span class="pcl-res-reste">et ${AC.length - MAXE} autres</span>` : '') + filtreInc,
      ok: 'Rien à corriger : chaque fiche est complète, aucun crédit n’approche sa limite.' })
      + (riche ? '' : note(`${esc(d.panel ? d.panel.texte : '')}<br>${esc(d.releve ? d.releve.texte : '')}${d.panel && (!d.panel.magasin || d.panel.magasinExpire) ? '<div style="margin-top:8px">' + tfbBouton() + '</div>' : ''}`, 'pcl-note-doux'));
    // La barre (lot 4, audit B 19) : la recherche prend aussi le téléphone et l'e-mail ; le CA en six tranches dans un menu
    // (le panel en a six, en boutons la barre ne tiendrait plus) ; « réinitialiser » quand un filtre ou un tri est posé.
    const barre = `<div class="pcl-filtres"><input id="pcl-eq" type="search" placeholder="Société, TVA, ville, téléphone, e-mail" value="${esc(E.q)}" autocomplete="off">
      ${riche ? `<span class="pcl-grp">Score ${seg('e-score', E.score, [['', 'Tous'], ['A', 'A'], ['B', 'B'], ['C', 'C'], ['D', 'D']])}</span>` : ''}
      <label class="pcl-grp">CA 12M <select class="pcl-sel" data-chg="e-ca" aria-label="Chiffre d’affaires sur 12 mois">${TRANCHES_CA.map(x => `<option value="${x[0]}"${E.ca === x[0] ? ' selected' : ''}>${esc(x[1])}</option>`).join('')}</select></label>
      <span class="pcl-grp">${riche ? 'Commandes' : 'Tickets'} ${seg('e-freq', E.freq, TRANCHES_N.map(x => [x[0], x[1]]))}</span>
      <span class="pcl-sp"></span>${filtreActif(E) ? '<button type="button" class="linklike" data-act="e-raz">réinitialiser</button>' : ''}<button type="button" class="linklike" data-act="relire">relire</button></div>`;
    const lignes = L.map(c => `<tr class="pcl-ligne${E.sel === c.id ? ' is-sel' : ''}" data-act="e-sel" data-id="${c.id}"><td>${esc(c.nom)}${c.manques.length ? ` <span class="pcl-ko" title="Manque ${esc(manque(c.manques))}">à compléter</span>` : ''}<span class="sub">${esc(c.tva || 'pas de TVA')}${c.ville ? ' · ' + esc(c.ville) : ''}</span></td>
      ${riche ? `<td>${score(c.score)}</td><td>${esc(lib(TYPES, c.type))}<span class="sub">${esc(lib(MODES, c.mode))}</span></td>` : ''}
      <td class="num"${riche ? ` title="${esc(freqTitre(c))}"` : ''}>${c.n12 ? nf(c.n12) : '<span class="muted">0</span>'}<span class="sub">${riche && c.recurrence === 'inactif' ? 'inactive · ' : ''}${c.dernier ? 'dernier ' + fD(c.dernier) : 'rien en 12 mois'}</span></td>
      <td class="num">${c.ca12 ? fE0(c.ca12) : '<span class="muted">—</span>'}</td>${riche ? `<td>${credit(c.credit)}</td>` : ''}
      <td class="num"><button type="button" class="btn btn--sm" data-act="e-offre" data-id="${c.id}">Offre</button></td></tr>`).join('');
    const table = L.length ? `<div class="table-scroll"><table class="ds-table pcl-table"><thead><tr>${thTri('nom', 'Société')}${riche ? thTri('score', 'Score') + thTri('type', 'Type · mode') : ''}${thTri('n12', (riche ? 'Commandes' : 'Tickets') + ' 12M', true)}${thTri('ca12', 'CA 12M', true)}${riche ? thTri('credit', 'Crédit') : ''}<th></th></tr></thead><tbody>${lignes}</tbody></table></div>`
      : `<div class="pcl-vide">Aucune entreprise ne répond à ces filtres.</div>`;
    return `<div class="pcl-2"><div>${haut}<section class="card pcl-carte">${barre}${E.lecture ? '<div class="pcl-fil"></div>' : ''}${table}<div class="pcl-pied">${nf(L.length)} sur ${nf(d.total)} entreprises</div></section></div>${ficheEntreprise()}</div>`;
  }
  /** Les bureaux d'une société (la liste des bureaux, si TF Buddy la donne). */
  const bureauxDe = id => st.b.d && st.b.d.ok ? st.b.d.data.bureaux.filter(b => b.idSociete === id) : null;
  /**
   * Les impayés d'une entreprise (03/12/2026, audit des doublons, doublon 8 ; docs/maquettes/impayes-une-lecture) : la
   * lecture et le calcul de Factures (facImpayees, facImpayesResume, côté serveur), l'échu en bordeaux et l'à échoir à
   * part ; « Relancer… » ouvre la relance de Factures (POST /dashboard/factures/relance), « Ouvrir dans Factures » les
   * impayés de ce client dans Factures. Sobre : la couleur du texte dit l'état.
   */
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  function impayesBloc(F) {
    const I = F.impayes, S = I && I.resume;
    const liens = st.aller ? `<div class="pcl-imp-acts">${S && S.n ? '<button type="button" class="btn btn--sm" data-act="e-relancer">Relancer…</button>' : ''}<button type="button" class="linklike" data-act="e-factures">Ouvrir dans Factures</button></div>` : '';
    if (!I) { return `<div class="pcl-bloc"><h4>Impayés</h4><div class="pcl-aide">${esc(F.impayesMotif || 'non lus')}</div>${liens}</div>`; }
    if (!S.n) { return `<div class="pcl-bloc"><h4>Impayés<span>aucun</span></h4><div class="pcl-aide">Aucune facture à payer.</div>${liens}</div>`; }
    const res = `<div class="pcl-imp-res">${S.echu.n ? `<span class="cai-ko">${S.echu.n} ${pl(S.echu.n, 'échue', 'échues')} · ${fE(S.echu.montant)}</span>` : '<span>rien d’échu</span>'} · <span>${S.aEchoir.n} à échoir · ${fE(S.aEchoir.montant)}</span></div>`;
    const lignes = I.factures.slice(0, 6).map(x => `<tr><td>${esc(x.numero)}</td><td class="num">${fE(x.montant)}</td><td class="num${x.retard ? ' cai-ko' : ''}">${x.echeance ? (x.retard ? 'échue le ' : 'à payer le ') + fD(x.echeance) : '—'}</td></tr>`).join('');
    return `<div class="pcl-bloc"><h4>Impayés<span>${S.n} ${pl(S.n, 'facture', 'factures')} · ${fE(S.montant)}</span></h4>${res}<table class="pcl-mini"><tbody>${lignes}</tbody></table>${I.factures.length > 6 ? `<div class="pcl-aide">et ${I.factures.length - 6} de plus, dans Factures</div>` : ''}${liens}</div>`;
  }
  function ficheEntreprise() {
    const E = st.e;
    if (!E.sel) { return `<aside class="card pcl-fiche pcl-fiche-vide">Choisissez une entreprise : sa fiche s’ouvre ici (le crédit, ses bureaux, ses factures).</aside>`; }
    if (E.ficheErr) { return `<aside class="card pcl-fiche"><div class="pcl-bloc error">${esc(E.ficheErr)}</div></aside>`; }
    const F = E.fiche, L = E.d ? E.d.entreprises.find(x => x.id === E.sel) : null;
    if (!F) { return `<aside class="card pcl-fiche">${attente('Lecture de la fiche…')}</aside>`; }
    const c = F.client, p = F.profil || {}, r = F.releve || {}, k = F.credit || (L && L.credit) || null;
    const n12 = L && L.n12 != null ? L.n12 : r.n, ca12 = L && L.ca12 != null ? L.ca12 : r.ca, cy = L && L.cycle != null ? L.cycle : r.cycle;
    const B = bureauxDe(c.id);
    const meta = [c.tax_number || 'pas de TVA', p.depuis ? 'client depuis ' + fD(p.depuis) : '', c.can_deferral ? 'paiement différé' + (c.payment_terms ? ' à ' + nf(c.payment_terms) + ' jours' : '') : 'comptant', c.personal_discount_percent ? 'remise ' + nf(c.personal_discount_percent, 1).replace(',0', '') + ' %' : ''].filter(Boolean);
    const mien = +c.id_main_shop === +st.shop, M = F.manques || [];
    return `<aside class="card pcl-fiche"><div class="pcl-ft"><div class="pcl-fnom">${esc(c.nom)} ${p.score ? score(p.score) : ''}</div><div class="pcl-fmeta">${meta.map(esc).join(' · ')}</div>
        ${M.length ? `<div class="pcl-fmeta">${ko('À compléter : ' + esc(manque(M)))} · <button type="button" class="linklike" data-act="e-base">compléter la fiche</button></div>` : ''}</div>
      <div class="pcl-kpis"><div><div class="v">${nf(n12 || 0)}</div><div class="k">${E.d && E.d.source === 'panel' ? 'Commandes' : 'Tickets'} 12M</div></div><div><div class="v">${fE0(ca12 || 0)}</div><div class="k">CA 12M</div></div><div><div class="v">${cy != null ? '~ ' + nf(cy) + ' j' : '—'}</div><div class="k">Cycle d’achat</div></div>
        <div><div class="v">${esc(lib(TYPES, p.type))}</div><div class="k">Type</div></div><div><div class="v">${esc(lib(MODES, p.mode))}</div><div class="k">Mode</div></div><div><div class="v">${k && k.pct != null ? nf(k.pct) + ' %' : '—'}</div><div class="k">Crédit utilisé</div></div></div>
      ${k ? `<div class="pcl-bloc"><h4>Crédit<span>${k.utilise != null ? fE0(k.utilise) + ' impayés sur ' : 'limite '}${fE0(k.limite || 0)}</span></h4>${credit(k)}</div>` : ''}
      ${coordEntreprise(c, M)}
      ${classementBloc(F, p, L)}
      <div class="pcl-bloc"><h4>Ses bureaux<span>livrés par une tournée</span></h4>${B === null ? '<div class="pcl-aide">TF Buddy ne donne pas les bureaux au cockpit.</div>' : B.length ? B.map(b => `<div class="pcl-chaine"><span>${esc(c.nom)}</span><i>›</i><span>${esc(b.nom)}</span>${b.ville ? `<i>›</i><span>${esc(b.ville)}</span>` : ''}</div>`).join('') : '<div class="pcl-aide">Aucun bureau pour cette société.</div>'}</div>
      ${commandesBloc(F)}
      ${impayesBloc(F)}
      <div class="pcl-bloc pcl-acts"><button type="button" class="btn btn--primary btn--sm" data-act="e-offre" data-id="${c.id}">Préparer une offre</button><button type="button" class="btn btn--sm" data-act="e-base">Données de base</button><button type="button" class="btn btn--sm" data-act="e-profil">Profil commercial</button>${mien ? '<button type="button" class="btn btn--sm btn--danger" data-act="e-supprimer">Supprimer</button>' : ''}</div></aside>`;
  }
  /** Les coordonnées d'une entreprise (04/12/2026) : ce que Peppol exige, chaque manque en bordeaux, « modifier » mène à
   *  « Données de base ». */
  function coordEntreprise(c, M) {
    const a = k => M.includes(k), part = (v, k, l) => v ? esc(v) : (a(k) ? ko(l) : '');
    const adr = [[part(c.street, 'rue', 'rue ?'), part(c.street_number, 'numero', 'n° ?')].filter(Boolean).join(' '), [part(c.zip, 'cp', 'code postal ?'), part(c.city, 'ville', 'ville ?')].filter(Boolean).join(' ')].filter(Boolean).join(', ');
    // Sans identifiant, Factures envoie par la TVA (audit fonctionnel du 04/12/2026) : rien à compléter ; mal écrit, à corriger.
    const pep = !c.peppol_identifier ? '<span class="muted">aucun · Peppol par la TVA</span>'
      : a('peppol_forme') ? esc(c.peppol_identifier) + ' · ' + ko('mal écrit') : esc(c.peppol_identifier) + (c.peppol_verified ? ' <span class="muted">· vérifié</span>' : '');
    return `<div class="pcl-bloc"><h4>Coordonnées<button type="button" class="linklike" data-act="e-base">modifier</button></h4>${ligneF('Adresse', adr || ko('à compléter'))}
      ${ligneF('Téléphone', c.phone ? esc(c.phone) : '')}${ligneF('E-mail', c.email ? esc(c.email) : '')}${ligneF('Identifiant Peppol', pep)}${c.comment ? ligneF('Note', esc(c.comment)) : ''}</div>`;
  }
  /**
   * Le classement de l'entreprise dans TF Buddy et la note de son profil (lot 4, audit B 16 et 19) : seulement ce qui est
   * rempli, en lignes ; rien si rien n'est rempli (« modifier » ouvre le profil commercial, où il se change).
   */
  function classementBloc(F, p, L) {
    const A = F.attributs, ch = A && A.ok ? A.choix : null, nom = (T, id) => (T.find(x => x.id === id) || {}).nom || '';
    const noms = (T, ids) => ids.map(i => nom(T, i)).filter(Boolean).join(', ');
    const note = p.notes || (L && L.notes) || '';
    const rows = (ch ? [['Type B2B', nom(A.types, ch.type)], ['Secteur', nom(A.secteurs, ch.secteur)], ['Centres d’intérêt', noms(A.interets, ch.interets)], ['Départements', noms(A.departements, ch.departements)]] : [])
      .concat([['Note du profil', note]]).filter(x => x[1]);
    if (!rows.length) { return ''; }
    return `<div class="pcl-bloc"><h4>Classement<button type="button" class="linklike" data-act="e-profil">modifier</button></h4>${rows.map(x => ligneF(x[0], esc(x[1]))).join('')}</div>`;
  }
  /**
   * Les dernières commandes d'une entreprise (`recent[]` de TF Buddy, 04/12/2026 : n°, jour, ticket, montant, état). Le
   * confort (lot 4, audit B 20) : un clic ouvre la commande sur place (retrait, commentaire, produits ; GET
   * /dashboard/clients/commande) ; son ticket s'ouvre dans Caisse › Tickets, l'écran du ticket qui existe déjà.
   */
  function commandesBloc(F) {
    const L = F.commandes, E = st.e;
    if (!L) { return F.commandesMotif ? `<div class="pcl-bloc"><h4>Dernières commandes</h4><div class="pcl-aide">${esc(F.commandesMotif)}</div></div>` : ''; }
    if (!L.length) { return '<div class="pcl-bloc"><h4>Dernières commandes<span>aucune</span></h4></div>'; }
    const ticket = o => !o.ticket ? '' : o.transaction && st.aller ? `<button type="button" class="linklike" data-act="e-ticket" data-id="${o.transaction}" title="Ouvrir le ticket dans Caisse › Tickets">${esc(o.ticket)}</button>` : esc(o.ticket);
    const ligne = o => `<tr class="pcl-ligne${E.cmdOuv === o.id ? ' is-sel' : ''}" data-act="e-cmd" data-id="${o.id}" title="Voir la commande"><td>n° ${esc(o.id)}<span class="muted"> · ${fD(o.date)}</span></td><td class="muted">${ticket(o)}</td><td class="num">${o.montant != null ? fE(o.montant) : ''}</td><td class="num${o.statut === 'pas retirée' ? ' pcl-ko' : ' muted'}">${esc(o.statut || '')}</td></tr>`
      + (E.cmdOuv === o.id ? `<tr class="pcl-cmd-det"><td colspan="4">${commandeDetail(o)}</td></tr>` : '');
    return `<div class="pcl-bloc"><h4>Dernières commandes<span>${L.length > 8 ? 'les 8 dernières' : L.length}</span></h4><table class="pcl-mini"><tbody>${L.slice(0, 8).map(ligne).join('')}</tbody></table></div>`;
  }
  /** Une commande ouverte sous sa ligne : lue dans TF Buddy à la demande, jamais gardée au cockpit. */
  function commandeDetail(o) {
    const x = st.e.cmd[o.id];
    if (!x || x.lecture) { return '<div class="pcl-aide">Lecture de la commande…</div>'; }
    if (x.err) { return `<div class="pcl-aide error">${esc(x.err)}</div>`; }
    const d = x.d, qte = q => nf(q, Number.isInteger(+q) ? 0 : 3);
    return `${d.retrait ? ligneF('Retrait', fD(d.retrait.slice(0, 10)) + (d.retrait.length > 10 ? ' à ' + esc(d.retrait.slice(11, 16)) : '')) : ''}${d.commentaire ? ligneF('Commentaire', esc(d.commentaire)) : ''}
      ${d.lignes.length ? `<table class="pcl-mini pcl-cmd-l"><tbody>${d.lignes.map(l => `<tr><td>${esc(l.nom)}${l.portion ? ' <span class="muted">· ' + esc(l.portion) + '</span>' : ''}</td><td class="num muted">${qte(l.quantite)} × ${l.prix != null ? fE(l.prix) : '—'}</td><td class="num">${l.montant != null ? fE(l.montant) : ''}</td></tr>`).join('')}</tbody></table>` : '<div class="pcl-aide">Pas de produit lu sur cette commande.</div>'}
      ${d.montant != null ? `<div class="pcl-cmd-tot">Total ${fE(d.montant)}</div>` : ''}`;
  }
  function lireCommande(id) {
    const E = st.e, cl = E.sel;
    if (E.cmd[id] && !E.cmd[id].err) { return; }
    E.cmd[id] = { lecture: true };
    lire('/dashboard/clients/commande', { client: cl, id }).then(d => { E.cmd[id] = { d }; }).catch(e => { E.cmd[id] = { err: e.message }; }).finally(rendre);
  }

  /* ── Bureaux ──────────────────────────────────────────────────────────────────────────────────────────────── */
  /**
   * Ce que dit un refus (26/11/2026, « Réponse : HTTP 404 : ORDER_NOT_FOUND · consultant (404) puis admin (404) ») : quels
   * comptes ont été essayés, et l'état du compte du magasin — pas connecté sur cet appareil (le cas de ce message), connecté
   * mais son jeton n'est pas arrivé au serveur, session périmée, ou connecté sans droit sur ce magasin.
   */
  function etatMagasin(d) {
    const ici = tfbEtat().connecte;
    if (d.magasinExpire) { return 'la session a expiré : reconnectez-le'; }
    if (d.magasin) { return 'connecté, mais TF Buddy lui refuse ce magasin (est-ce bien un employé de ce magasin ?)'; }
    if (ici) { return 'connecté sur cet appareil, mais son jeton n’est pas arrivé au serveur : rechargez la page, puis réessayez'; }
    return 'pas connecté sur cet appareil';
  }
  function refus(d, quoi) {
    const btn = !d.magasin || d.magasinExpire ? tfbBouton(d.magasinExpire ? 'Reconnecter le compte TF Buddy du magasin' : '') : '';
    const comptes = String(d.comptes || '').replace(/\((\d+)\)/g, (m, c) => c === '404' || c === '401' || c === '403' ? '(refusé, ' + c + ')' : m);
    return `<section class="card pcl-refus">${SVG(ICO.cadenas)}<div><h3>${esc(quoi)} ne se lisent pas</h3><p>${esc(d.texte || d.motif || '')}</p>${btn ? `<p>${btn}</p>` : ''}
      <p class="muted">Compte TF Buddy du magasin : ${esc(etatMagasin(d))}.${comptes ? ' Comptes essayés : ' + esc(comptes) + '.' : ''}${d.motif ? ' Réponse de TF Buddy : ' + esc(d.motif) + '.' : ''}</p></div></section>`;
  }
  // L'état d'un bureau, d'une fiche, d'une demande : la couleur du texte, plus de badge (05/12/2026, audit complet, part 6,
  // D3 ; règle de Sam) : pcl-et-ok, pcl-et-att, pcl-et-off (clients.css).
  const STATUTS = { active: ['Actif', 'pcl-et-ok'], pending: ['En attente', 'pcl-et-att'], inactive: ['Inactif', 'pcl-et-off'], archived: ['Archivé', 'pcl-et-off'] };
  const statut = s => { const x = STATUTS[s] || [s || '—', 'pcl-et-off']; return `<span class="${x[1]}">${esc(x[0])}</span>`; };
  /** Livraison › Bureaux (03/12/2026, mode « bureaux ») : la liste des bureaux, leur site et leur tournée sont celles de
   *  livraison.js, au-dessus ; ici, le reste de l'ancien onglet : les bureaux en développement (le formulaire d'inscription,
   *  ce que voient vos clients, les demandes hors zone), l'assistant « Ajouter un bureau », la fiche d'un bureau. */
  function vueBureauxLiv() {
    const B = st.b, d = B.d;
    const tir = B.w ? vueAssistant() : B.devSel ? tiroirDemande() : B.bxdSel ? tiroirLead() : d && d.ok ? tiroirBureau(d.data.bureaux) : '';
    const err = B.sel && !B.w && !B.devSel && d && !d.ok ? refus(d, 'Les bureaux du magasin') : B.sel && B.err && !d ? `<div class="pcl-vide error card">${esc(B.err)}</div>` : '';
    return blocDem() + blocDev() + err + tir;
  }
  const detDe = ch => st.b.det[st.b.sel + ch];
  const detCorps = (ch, f) => { const x = detDe(ch); if (!x || x.lecture) { lireDet(ch); return attente('Lecture…'); } if (!x.ok) { return `<div class="pcl-aide error">${esc(x.texte || x.motif || 'illisible')}</div>`; } return f(x.data || {}); };
  /* ── L'adresse d'un site : les suggestions de TF Buddy (26/11/2026) ─────────────────────────────────────────
   * GET …/offices/geo/autocomplete {query, country, lang} → {available, suggestions: [{id, label}]} ; une suggestion
   * choisie → geo/place {id, lang} → {place: {verified, street, street_number, postal_code, city, country, place_id,
   * lat, lng}} ; le code postal → geo/postcodes {postal_code, country} → {localities: [{city}]}. `cle` : « s0 », « s1 »…
   * (les sites de l'assistant) ou « m » (la fenêtre « Ajouter un site »). */
  st.geo = {};
  let tGeo = null, tCp = null;
  const geoCible = cle => cle === 'm' ? (st.mo && st.mo.f) : (st.b.w ? st.b.w.sites[+cle.slice(1)] : null);
  function geoBloc(cle, src) {
    const g = st.geo[cle] || {};
    const etat = g.lecture ? 'recherche des adresses…' : g.statut === 'verifie' ? '✓ adresse vérifiée par TF Buddy' : g.statut === 'manuel' ? 'suggestions indisponibles : saisissez l’adresse à la main' : '';
    return `<div class="pcl-geo plein" id="pcl-geo-${esc(cle)}">${etat ? `<span class="pcl-geo-etat${g.statut === 'verifie' ? ' ok' : ''}">${esc(etat)}</span>` : ''}${(g.liste || []).map(x => `<button type="button" data-act="geo-place" data-cle="${esc(cle)}" data-id="${esc(x.id)}">${esc(x.label)}</button>`).join('')}</div>`;
  }
  const villes = cle => `<datalist id="pcl-villes-${esc(cle)}">${((st.geo[cle] || {}).villes || []).map(v => `<option value="${esc(v)}"></option>`).join('')}</datalist>`;
  function geoMaj(cle) { const el = st.el.querySelector('#pcl-geo-' + cle); if (el) { el.outerHTML = geoBloc(cle); } const dl = st.el.querySelector('#pcl-villes-' + cle); if (dl) { dl.outerHTML = villes(cle); } }
  function geoChercher(cle, q) {
    clearTimeout(tGeo);
    const c = geoCible(cle); if (c) { delete c.place_id; }
    if (q.trim().length < 3) { st.geo[cle] = {}; geoMaj(cle); return; }
    tGeo = setTimeout(() => {
      const t = geoCible(cle), pays = (t && t.country) || 'BE';
      st.geo[cle] = Object.assign({}, st.geo[cle], { lecture: true, statut: '' }); geoMaj(cle);
      lire('/dashboard/clients/bureaux', { chemin: '/geo/autocomplete', query: q.trim(), country: pays, lang: 'fr' }).then(d => {
        const x = d.ok ? (d.data || {}) : {};
        st.geo[cle] = Object.assign({}, st.geo[cle], { lecture: false, liste: (x.suggestions || []).slice(0, 6), statut: !d.ok || x.available === false ? 'manuel' : '' });
      }).catch(() => { st.geo[cle] = { lecture: false, statut: 'manuel' }; }).finally(() => geoMaj(cle));
    }, 350);
  }
  function geoCodePostal(cle, cp) {
    clearTimeout(tCp);
    if (cp.trim().length < 4) { return; }
    tCp = setTimeout(() => {
      const t = geoCible(cle), pays = (t && t.country) || 'BE';
      lire('/dashboard/clients/bureaux', { chemin: '/geo/postcodes', postal_code: cp.trim(), country: pays }).then(d => {
        const L = d.ok ? ((d.data || {}).localities || []).map(x => x.city).filter(Boolean) : [];
        st.geo[cle] = Object.assign({}, st.geo[cle], { villes: L });
        const t2 = geoCible(cle);
        if (t2 && L.length === 1 && !String(t2.city || '').trim()) { t2.city = L[0]; const i = st.el.querySelector('#pcl-c-' + cle + '-city'); if (i) { i.value = L[0]; } }
        geoMaj(cle);
      }).catch(() => null);
    }, 300);
  }
  function geoChoisir(cle, id) {
    st.geo[cle] = Object.assign({}, st.geo[cle], { lecture: true }); geoMaj(cle);
    lire('/dashboard/clients/bureaux', { chemin: '/geo/place', id, lang: 'fr' }).then(d => {
      const p = d.ok ? ((d.data || {}).place || null) : null, t = geoCible(cle);
      if (!p || !p.verified || !t) { st.geo[cle] = { lecture: false, statut: 'manuel' }; geoMaj(cle); return; }
      Object.assign(t, { address: [p.street, p.street_number].filter(Boolean).join(' ') || p.formatted_address || t.address, postal_code: p.postal_code || t.postal_code, city: p.city || t.city,
        country: p.country || t.country, place_id: p.place_id || id, street: p.street || '', street_number: p.street_number || '', latitude: p.lat != null ? p.lat : null, longitude: p.lng != null ? p.lng : null });
      st.geo[cle] = { lecture: false, statut: 'verifie', liste: [] };
      rendre(); if (st.b.w) { majResume(); }
    }).catch(() => { st.geo[cle] = { lecture: false, statut: 'manuel' }; geoMaj(cle); });
  }
  /** Le logo : redimensionné à 600 px au plus dans le navigateur, en PNG (WebP s'il dépasse 800 ko), comme le panel. */
  function logoLire(fichier) {
    const w = st.b.w; if (!w || !fichier) { return; }
    w.logoErr = null;
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(fichier.type) || fichier.size > 8 * 1024 * 1024) { w.logoErr = 'Un logo PNG, JPEG ou WebP de 8 Mo au plus.'; rendre(); return; }
    createImageBitmap(fichier).then(bm => {
      const k = Math.min(1, 600 / Math.max(bm.width, bm.height)), c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(bm.width * k)); c.height = Math.max(1, Math.round(bm.height * k));
      c.getContext('2d').drawImage(bm, 0, 0, c.width, c.height); if (bm.close) { bm.close(); }
      let u = c.toDataURL('image/png'); if (u.length > 800000) { u = c.toDataURL('image/webp', 0.85); }
      if (u.length > 800000) { throw new Error('trop lourd'); }
      w.logo = u; rendre();
    }).catch(() => { w.logoErr = 'Ce logo ne se lit pas (ou reste trop lourd).'; rendre(); });
  }

  /* ── Les bureaux en développement (26/11/2026, bureaux_dev.php) ─────────────────────────────────────────────
   * « Relier directement une nouvelle personne et un nouveau bureau (development) ou par après je peux valider le
   * bureau » ; « un questionnaire directement (1 par magasin) qui crée directement aussi un voucher ». */
  const SOURCES = { questionnaire: 'formulaire', dashboard: 'saisi ici' };
  const SECTEURS_DEV = { corporate: 'entreprise, bureaux', retail: 'commerce', horeca: 'horeca', event: 'événementiel' };
  const etiquetteDev = t => t === 'cree' ? '<span class="pcl-et-ok">Créé</span>' : t === 'rejoint' ? '<span class="pcl-et-ok">A rejoint son bureau</span>' : t === 'refuse' ? '<span class="pcl-et-off">Refusé</span>' : '<span class="pcl-et-att">À valider</span>';
  /** Le générateur de liens (26/11/2026, Sam : « le générateur de lien par shop dans l'onglet bureau ») : le lien du
   *  formulaire d'un magasin (…/bureau/?m={shop}), son QR à télécharger ; le siège choisit n'importe quel magasin. */
  function blocLien() {
    const B = st.b, D = B.dev, q = D.questionnaire, M = D.magasins || [];
    const shop = String(B.lienShop || D.shop), lien = lienCourt(shop), ici = shop === String(D.shop);
    const nomM = (M.find(m => String(m.id) === shop) || {}).nom || (ici ? 'ce magasin' : 'magasin ' + shop);
    const promo = q.promo ? (D.promos.find(p => p.id === q.promo) || null) : null;
    return `<div class="pcl-lien"><div class="pcl-lien-qr" title="QR code du formulaire">${qrSvg(lien)}</div>
      <div class="pcl-lien-corps"><div class="pcl-lien-titre">Le formulaire d’inscription des bureaux</div>
        <div class="pcl-aide">Six étapes pour le client : son compte webshop, sa société, la livraison, son équipe, puis son bon. À mettre sur une affiche, un e-mail, une carte de visite.</div>
        <div class="pcl-lien-ligne">${M.length > 1 ? `<label class="pcl-champ pcl-lien-mag"><span>Magasin</span><select data-lien-shop>${M.map(m => `<option value="${esc(m.id)}"${String(m.id) === shop ? ' selected' : ''}>${esc(m.nom)} (n° ${esc(m.id)})</option>`).join('')}</select></label>` : ''}
          <label class="pcl-champ pcl-lien-url"><span>Le lien de ${esc(nomM)}</span><input id="pcl-q-url" value="${esc(lien)}" readonly></label></div>
        <div class="pcl-acts"><button type="button" class="btn btn--sm btn--primary" data-act="dev-copier">${B.lienCopie === shop ? 'Lien copié' : 'Copier le lien'}</button><a class="btn btn--sm" href="${esc(lien)}" target="_blank" rel="noopener">Ouvrir</a>
          <button type="button" class="btn btn--sm" data-act="lien-qr" data-shop="${esc(shop)}">Télécharger le QR</button>${ici ? '<button type="button" class="btn btn--sm btn--ghost" data-act="dev-questionnaire">Réglages et bon</button>' : ''}</div>
        <div class="pcl-aide" style="margin-top:6px">${ici ? `Formulaire ${q.actif ? '<span class="pcl-vert">ouvert</span>' : 'fermé'}${promo ? ' · bon de bienvenue : ' + esc(promo.nom) : ' · sans bon de bienvenue'} · au plus 40 inscriptions par jour.` : 'Son ouverture et son bon se règlent dans le dashboard de ce magasin.'}</div></div></div>`;
  }
  /** Le QR d'un lien en PNG (1024 px), pour une affiche. */
  function telechargerQr(shop) {
    const lien = lienCourt(shop), svg = qrSvg(lien);
    if (!svg) { return; }
    const img = new Image(), url = URL.createObjectURL(new Blob([svg.replace('<svg ', '<svg width="1024" height="1024" ')], { type: 'image/svg+xml' }));
    img.onload = () => { const c = document.createElement('canvas'); c.width = c.height = 1024; const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, 1024, 1024); g.drawImage(img, 0, 0, 1024, 1024); URL.revokeObjectURL(url);
      c.toBlob(b => { const a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = 'qr-formulaire-bureau-magasin-' + shop + '.png'; document.body.appendChild(a); a.click(); a.remove(); }, 'image/png'); };
    img.src = url;
  }
  function blocDev() {
    const B = st.b, D = B.dev;
    if (!D) { return B.devErr ? note('Les bureaux en développement ne se lisent pas : ' + esc(B.devErr), 'pcl-note-doux') : ''; }
    const R = D.demandes.filter(x => x.source !== 'hors_zone');
    const A = R.filter(x => x.statut === 'a_valider'), T = R.filter(x => x.statut !== 'a_valider'), q = D.questionnaire;
    const promo = q.promo ? (D.promos.find(p => p.id === q.promo) || null) : null;
    const tab = L => `<div class="table-scroll"><table class="ds-table pcl-table"><thead><tr><th>Bureau</th><th>Personne</th><th>Reçu</th><th>Bon</th><th>Statut</th><th></th></tr></thead><tbody>${L.map(x => `<tr class="pcl-ligne${B.devSel === x.id ? ' is-sel' : ''}" data-act="dev-sel" data-id="${x.id}">
      <td>${esc(x.bureau)}${x.erreurs.length ? ' <span class="pcl-et-att" title="' + esc(x.erreurs.join(' · ')) + '">à reprendre</span>' : ''}<span class="sub">${esc([x.societe, x.tva, x.ville].filter(Boolean).join(' · '))}</span></td>
      <td>${esc(x.personne)}<span class="sub">${esc(x.fonction || x.email)}</span></td><td>${fD(x.le.slice(0, 10))} ${esc(x.le.slice(11, 16))}<span class="sub">${esc(SOURCES[x.source] || x.source)}</span></td>
      <td>${x.bon ? `<span class="pcl-bon">${esc(x.bon.code)}</span>` : '<span class="muted">—</span>'}</td>
      <td>${etiquetteDev(x.statut)}</td><td class="num">${x.statut === 'a_valider' ? '<span class="btn btn--sm">Valider</span>' : ''}</td></tr>`).join('')}</tbody></table></div>`;
    return `<section class="card pcl-carte pcl-dev" id="pcl-dev"><div class="pcl-dev-tete"><div><div class="pcl-dev-titre">Bureaux en développement</div>
        <div class="pcl-aide">Chaque inscription crée le compte webshop de la personne${promo ? ', son bon' : ''} et la société dans TF Buddy ; si le bureau de sa société existe déjà, elle le rejoint aussitôt. Sinon, le bureau attend ici votre validation.</div></div></div>
      ${blocLien()}${blocTournees()}${A.length ? tab(A) : ''}${T.length ? `<div class="pcl-pied"><button type="button" class="linklike" data-act="dev-traitees">${B.devTraitees ? 'masquer' : 'voir'} les ${T.length} demande${T.length > 1 ? 's' : ''} traitée${T.length > 1 ? 's' : ''}</button></div>${B.devTraitees ? tab(T) : ''}` : ''}${blocHorsZone()}</section>`;
  }
  /* ── Vos demandes de bureaux (12/12/2026, repris de l'agent Commercial de Trooper) ───────────────────────────────
   * GET /dashboard/bureaux-demandes → {comptes, phrase, groupes: {a_traiter, en_cours, en_ligne}, erreurs?} : les leads Meta et
   * les demandes du formulaire en une liste ; chaque ligne : source (meta | questionnaire), id, entreprise, cp, recu, etape
   * (0 perdue ou refusée, 1 reçue, 2 contactée, 3 bureau créé, 4 en ligne), sous {texte, retard}, lien (leads). « Ouvrir » :
   * un lead s'ouvre dans un tiroir (GET …/meta/{id}), une demande du formulaire dans le tiroir qui existe déjà. Lu à chaque
   * lecture de la page Bureaux, relu avec « relire ». */
  function lireBxd() {
    const B = st.b, shop = st.shop;
    B.bxd = { shop, lecture: true, d: B.bxd && B.bxd.shop === shop ? B.bxd.d : null, err: null };
    return lire('/dashboard/bureaux-demandes').then(d => { if (B.bxd && B.bxd.shop === shop) { B.bxd = { shop, d, err: null }; } })
      .catch(e => { if (B.bxd && B.bxd.shop === shop) { B.bxd = { shop, d: null, err: e.message }; } }).finally(rendre);
  }
  const BXD_ETAPES = ['Perdue', 'Reçue', 'Contactée', 'Bureau créé', 'En ligne'];
  const BXD_GROUPES = [['a_traiter', 'À traiter'], ['en_cours', 'En cours'], ['en_ligne', 'En ligne depuis 30 jours']];
  /** « 12/12, 9 h 40 » depuis « AAAA-MM-JJ HH:MM:SS » (heure du serveur). */
  const bxdQuand = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) + ', ' + (+s.slice(11, 13)) + ' h ' + s.slice(14, 16) : '';
  /** Les quatre traits d'une ligne : verts jusqu'à l'étape atteinte ; en retard, le trait attendu est en --prize. */
  function bxdTraits(x) {
    const n = Math.max(0, Math.min(4, x.etape | 0)), r = x.retard && n >= 1 && n < 4;
    return `<span class="pcl-dem-pas" aria-hidden="true">${[0, 1, 2, 3].map(i => `<i class="${i < n ? 'f' : i === n && r ? 'r' : ''}"></i>`).join('')}</span>`;
  }
  function bxdLigne(x) {
    const meta = x.source === 'meta', s = x.sous || {}, perdue = !x.etape;
    const lib = perdue ? (meta ? 'Perdue' : 'Refusée') : BXD_ETAPES[x.etape] || '';
    return `<tr data-bxd="${esc(x.source)}:${x.id}"><td>${esc(x.entreprise || 'Sans nom')}${x.cp ? `<small>${esc(x.cp)}</small>` : ''}</td>
      <td class="pcl-dem-src">${meta ? 'Publicité Meta' : 'Formulaire'}</td><td>${esc(bxdQuand(x.recu))}</td>
      <td class="${perdue ? 'pcl-dem-off' : ''}">${bxdTraits(x)}${esc(lib)}${s.texte ? `<small class="pcl-dem-sous${s.retard ? ' att' : ''}">${esc(s.texte)}</small>` : ''}</td>
      <td class="a"><button type="button" class="btn btn--sm" data-act="bxd-ouvrir" data-src="${esc(x.source)}" data-id="${x.id}">Ouvrir</button></td></tr>`;
  }
  /** « dont 1 pas vue depuis 26 h » : le plus ancien retard, dit avec le texte du serveur. */
  function bxdRetard(D) {
    const n = D.comptes.retard | 0;
    if (n < 1) { return ''; }
    const L = (D.groupes.a_traiter || []).filter(x => x.retard).sort((a, b) => String(a.recu).localeCompare(String(b.recu)));
    const m = L.length ? /depuis (.+)$/.exec((L[0].sous || {}).texte || '') : null;
    return `dont ${n} pas ${n > 1 ? 'vues' : 'vue'}${m ? ' depuis ' + esc(m[1]) : ''}`;
  }
  function blocDem() {
    const X = st.b.bxd;
    if (!X) { return ''; }
    if (X.err) { return note('Les demandes ne se lisent pas : ' + esc(X.err), 'pcl-note-doux pcl-dem-err'); }
    const D = X.d;
    if (!D || !D.comptes) { return ''; }
    const G = D.groupes || {}, c = D.comptes, vide = BXD_GROUPES.every(([k]) => !(G[k] || []).length);
    const retard = bxdRetard(D);
    const corps = vide ? '<p class="pcl-dem-vide">Aucune demande de bureau depuis 60 jours.</p>'
      : BXD_GROUPES.filter(([k]) => (G[k] || []).length).map(([k, l]) => `<div class="pcl-dem-grp">${l}</div><table class="pcl-dem-t"><colgroup><col class="c1"><col class="c2"><col class="c3"><col><col class="c5"></colgroup><tbody>${G[k].map(bxdLigne).join('')}</tbody></table>`).join('');
    return `<section class="card pcl-carte pcl-dem" aria-label="Vos demandes de bureaux"><div class="pcl-dev-tete"><div><div class="pcl-dev-titre">Vos demandes de bureaux</div>
        <div class="pcl-aide">Les publicités « Lunch au bureau » et le formulaire d’inscription, au même endroit.</div></div></div>
      ${(D.erreurs || []).includes('leads') ? note('Les leads Meta ne se lisent pas pour le moment : seules les demandes du formulaire sont affichées.', 'pcl-note-doux pcl-dem-err-leads') : ''}
      <div class="pcl-dem-k"><div><b>${nf(c.a_traiter)}</b><span>à traiter</span>${retard ? `<small class="att">${retard}</small>` : ''}</div>
        <div><b>${nf(c.en_cours)}</b><span>en cours</span><small>contactées, bureau créé, en attente de la mise en ligne</small></div>
        <div><b>${nf(c.en_ligne)}</b><span>en ligne depuis 30 jours</span></div></div>
      ${D.phrase ? `<p class="pcl-dem-troop"><i>Troop · Spécialiste vente</i>${esc(D.phrase)}</p>` : ''}${corps}</section>`;
  }
  /** Ouvrir une demande : un lead dans son tiroir (lu), une demande du formulaire dans le tiroir existant. */
  function ouvrirDemande(src, id) {
    const B = st.b;
    B.sel = null; B.devMsg = null; B.entre = true;
    if (src === 'meta') {
      B.devSel = null; B.bxdSel = { id, lecture: true };
      rendre();
      lire('/dashboard/bureaux-demandes/meta/' + id).then(d => { if (B.bxdSel && B.bxdSel.id === id) { B.bxdSel = { id, d: d.lead }; } })
        .catch(e => { if (B.bxdSel && B.bxdSel.id === id) { B.bxdSel = { id, err: e.code === 404 ? 'Cette demande est introuvable\u00A0: elle n’est plus à ce magasin.' : e.message }; } }).finally(rendre);
      return;
    }
    B.bxdSel = null; B.devSel = id; rendre();
    if (B.d && B.d.ok) { lireOptions().then(rendre); }
  }
  /** « Ouvrir » d'une demande du questionnaire que la liste des bureaux en développement ne donne pas (pas encore lue, en
   *  échec, ou plus dedans) : le tiroir le dit en une ligne discrète, au lieu de ne rien ouvrir. */
  function tiroirDemandeAbsente() {
    const B = st.b;
    const note = !B.dev && !B.devErr ? attente('Lecture du questionnaire…') : `<div class="pcl-aide">${B.dev ? 'Cette demande n’est plus dans le questionnaire.' : 'Le questionnaire ne se lit pas pour le moment.'}</div>`;
    return `<div class="pcl-tir-voile" data-act="dev-fermer-fond"></div>
      <aside class="pcl-tir${entree()}" role="dialog" aria-modal="true" aria-label="Demande du questionnaire">
        <div class="pcl-tir-tete"><div><div class="pcl-tir-nom">Demande du questionnaire</div></div>
          <button type="button" class="btn btn--sm btn--icon" data-act="dev-fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>
        <div class="pcl-tir-corps">${note}</div>
        <div class="pcl-tir-pied"><span class="pcl-sp"></span><button type="button" class="btn btn--ghost btn--sm" data-act="dev-fermer">Fermer</button></div>
      </aside>`;
  }
  /** Le tiroir d'un lead Meta : l'entreprise, la personne à rappeler, ses réponses, le lien vers l'ERP. */
  function tiroirLead() {
    const S = st.b.bxdSel;
    if (!S) { return ''; }
    const x = S.d || {}, nom = x.entreprise || 'Demande';
    const tel = x.telephone ? `<a href="tel:${esc(String(x.telephone).replace(/[^\d+]/g, ''))}">${esc(x.telephone)}</a>` : '';
    const mail = x.email ? `<a href="mailto:${esc(x.email)}">${esc(x.email)}</a>` : '';
    const rep = (x.reponses || []).filter(r => r.question || r.reponse);
    const corps = S.lecture ? attente('Lecture de la demande…') : S.err ? `<div class="pcl-aide error">${esc(S.err)}</div>`
      : `<div class="pcl-tir-2"><section class="pcl-tir-sec"><h4>La personne</h4>${ligneF('Entreprise', esc(x.entreprise)) + ligneF('Nom', esc(x.contact)) + ligneF('Téléphone', tel) + ligneF('E-mail', mail)
          + ligneF('Code postal', esc(x.cp)) + ligneF('Reçue le', esc(bxdQuand(x.recu)))}</section>
        <section class="pcl-tir-sec"><h4>Ses réponses</h4>${rep.length ? rep.map(r => ligneF(r.question, esc(r.reponse))).join('') : '<div class="pcl-aide">Aucune réponse au formulaire.</div>'}</section></div>`;
    return `<div class="pcl-tir-voile" data-act="bxd-fermer-fond"></div>
      <aside class="pcl-tir${entree()}" role="dialog" aria-modal="true" aria-label="${esc(nom)}">
        <div class="pcl-tir-tete"><div><div class="pcl-tir-nom">${esc(nom)}</div>
          <div class="pcl-fmeta">Publicité Meta${x.form ? ' · ' + esc(x.form) : ''}</div></div>
          <button type="button" class="btn btn--sm btn--icon" data-act="bxd-fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>
        <div class="pcl-tir-corps">${corps}</div>
        <div class="pcl-tir-pied">${x.lien ? `<a class="btn btn--sm" href="${esc(x.lien)}" target="_blank" rel="noopener noreferrer">Ouvrir dans l’ERP</a>` : ''}<span class="pcl-sp"></span><button type="button" class="btn btn--ghost btn--sm" data-act="bxd-fermer">Fermer</button></div>
      </aside>`;
  }
  /** Ce que voient vos clients (27/11/2026, Sam : « la base sont les tournées webshop ») : les tournées que le webshop
   *  publie pour ce magasin. Les deux pages Livraison au bureau (celle d'atelierby.be, celle du webshop) n'affichent
   *  qu'elles : jours, créneau et heure limite viennent de TF Buddy, sans aucun chiffre écrit ailleurs. */
  function blocTournees() {
    const T = st.b.tour, titre = '<div class="pcl-lien-titre">Ce que voient vos clients</div>';
    if (!T || T.lecture) { return `<div class="pcl-tz">${titre}<div class="pcl-aide">Lecture des tournées publiées…</div></div>`; }
    const L = T.tournees || [];
    const jours = t => t.jours.length ? `<span class="pcl-jours7">${JOURS.map(j => `<i class="${t.jours.includes(j[0]) ? 'on' : ''}">${j[1]}</i>`).join('')}</span>` : '<span class="muted">—</span>';
    const corps = !T.ok ? `<div class="pcl-aide">${esc(T.motif || 'TF Buddy ne donne pas les tournées.')}</div>`
      : !L.length ? `<div class="pcl-manque">${SVG(ICO.alerte)}<div>Aucune tournée publiée. Ce magasin n’apparaît pas dans la liste des zones des pages Livraison au bureau : un bureau de votre région ne peut que laisser une demande « Ma zone n’est pas dans la liste ». Les tournées se créent dans TF Buddy.</div></div>`
      : `<div class="table-scroll"><table class="ds-table pcl-table"><thead><tr><th>Tournée</th><th>Jours livrés</th><th>Créneaux de livraison</th><th>Heure limite de commande</th></tr></thead><tbody>${L.map(t => `<tr>
          <td>${esc(t.nom)}${t.zone ? `<span class="sub">${esc(t.zone)}</span>` : ''}</td><td>${jours(t)}</td>
          <td>${esc((t.creneaux.length ? t.creneaux.join(' / ') : t.de && t.a ? t.de + '–' + t.a : '') || '—')}</td>
          <td>${esc(t.limite || '—')}${t.preavis ? `<span class="sub">préavis minimum ${nf(t.preavis)} h</span>` : ''}</td></tr>`).join('')}</tbody></table></div>`;
    return `<div class="pcl-tz">${titre}<div class="pcl-aide">Les tournées que le webshop publie pour ce magasin. La page Livraison au bureau d’atelierby.be et celle du webshop n’affichent que celles-ci.</div>${corps}</div>`;
  }
  const ORI_HZ = { landing: 'page atelierby.be', webshop: 'page du webshop' };
  const HZ_STATUTS = [['new', 'Nouvelle'], ['reviewing', 'En analyse'], ['contacted', 'Contacté'], ['closed', 'Clôturée']];
  const HZ_MAIL = { sent: ['notification envoyée', 'pcl-hz-faible'], failed: ['notification non envoyée', 'pcl-hz-ko'], pending: ['notification en attente', 'pcl-hz-att'] };
  const hzCle = l => l.tfb ? 't' + l.tfb.id : 'c' + l.copie.id;
  const hzNorm = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
  /** Les demandes hors zone, UN SEUL ENDROIT (03/12/2026, audit des doublons, doublon 2 ; Sam : « Un seul endroit :
   *  Livraison »). Chaque « Ma zone n'est pas dans la liste » des deux pages Livraison au bureau (atelierby.be, webshop),
   *  rangée à la boutique la plus proche choisie par le visiteur. La liste est celle de TF Buddy (l'original, lu avec le
   *  compte du magasin) ; la copie du cockpit y ajoute la page d'origine, la distance, « pas reçue » (Renvoyer) et la
   *  reprise en bureau. Le statut est celui de TF Buddy, un seul, changé sur la ligne ; « Créer le bureau » (l'assistant
   *  « Ajouter un bureau », pré-rempli) clôture l'original et reprend la copie. La poubelle n'efface qu'une copie que TF
   *  Buddy n'a pas (il n'a pas de route pour effacer l'original : on le clôture). L'onglet « Demandes de livraison » de la
   *  Boutique en ligne est retiré. Sobre : pas de badge, la couleur du texte dit l'état. */
  function blocHorsZone() {
    const B = st.b, Z = B.hz;
    const titre = n => `<div class="pcl-lien-titre">Demandes hors zone${n ? ` <span class="page-tabs__count">${nf(n)}</span>` : ''}</div>`;
    if (!Z) { return `<div class="pcl-tz">${titre(0)}<div class="pcl-aide">${B.hzErr ? 'Les demandes hors zone ne se lisent pas : ' + esc(B.hzErr) : 'Lecture des demandes hors zone…'}</div></div>`; }
    const L = Z.lignes || [], O = L.filter(l => l.ouverte), lu = Z.tfbuddy === 'ok';
    const msg = B.hzMsg ? `<p class="pcl-hz-msg ${B.hzMsg.err ? 'error' : 'pcl-ok'}" style="margin:6px 0">${esc(B.hzMsg.err || B.hzMsg.texte)}</p>` : '';
    const etat = lu ? 'Le statut est celui de TF Buddy : il se change ici, sur la ligne, et s’y écrit.'
      : Z.tfbuddy === 'sans' ? `Le statut de traitement est dans TF Buddy, lu et changé avec le compte du magasin : <button type="button" class="linklike" data-act="tfb-connecter">le connecter</button>. En attendant, les copies du cockpit.`
      : esc(Z.texte || 'TF Buddy ne donne pas les demandes.') + ' En attendant, les copies du cockpit.';
    const tete = `${titre(O.length)}<div class="pcl-aide">Les bureaux qui ne trouvent pas leur zone sur une page Livraison au bureau et choisissent ce magasin comme le plus proche. ${etat}</div>`;
    // Le filtre par statut, avec les nombres, et la recherche (04/12/2026, lot 4, confort 9 ; comme le panel TF Buddy) :
    // ouvertes par défaut, chacun des quatre statuts de TF Buddy (quand sa liste est lue), toutes ; la recherche porte sur
    // le code postal, la commune, la société et l'e-mail. Plus de lien « voir les clôturées » : le filtre le fait.
    const f = B.hzF || '', q = hzNorm(B.hzQ);
    const stDe = l => l.tfb && lu ? l.tfb.statut : null;
    const nbS = k => L.filter(l => stDe(l) === k).length;
    const parF = l => f === 'toutes' || (f === '' ? l.ouverte : stDe(l) === f);
    const parQ = l => !q || hzNorm([l.cp, l.ville, l.societe, l.email].join(' ')).includes(q);
    const lib = (t, n) => `${t} <span class="muted">${nf(n)}</span>`;
    const filtres = L.length > 1 ? `<div class="pcl-filtres pcl-hz-filtres">${seg('hz-f', f, [['', lib('Ouvertes', O.length)]].concat(lu ? HZ_STATUTS.map(([k, n]) => [k, lib(n, nbS(k))]) : [], [['toutes', lib('Toutes', L.length)]]))}
      <input id="pcl-hzq" type="search" placeholder="Code postal, commune, société, e-mail" value="${esc(B.hzQ || '')}" autocomplete="off" aria-label="Rechercher une demande hors zone"></div>` : '';
    const V = L.filter(l => parF(l) && parQ(l));
    if (!V.length) { return `<div class="pcl-tz">${tete}${msg}${filtres}<div class="pcl-aide">${L.length ? (q || f ? 'Aucune demande ne correspond.' : 'Aucune demande ouverte.') : 'Aucune demande.'}</div></div>`; }
    const km = v => v != null ? String(v).replace('.', ',') + ' km du magasin' : '';
    const occupe = l => B.hzBusy === hzCle(l) ? ' disabled' : '';
    // L'assistant crée le bureau avec le compte TF Buddy du magasin : grisé sans lui. Le compte connecté, plus « la liste des
    // bureaux se lit » (elle se lit aussi avec le compte du cockpit) (05/12/2026, audit complet, part 6, A2).
    const peut = tfbEtat().connecte, creer = l => peut ? occupe(l) : ' disabled title="Le bureau se crée avec le compte TF Buddy du magasin : connectez-le (en haut à droite)."';
    const choix = l => `<select class="cai-date pcl-hz-st${l.tfb.statut === 'new' ? ' pcl-hz-att' : l.tfb.statut === 'closed' ? ' pcl-hz-faible' : ''}" data-hz-statut data-id="${l.tfb.id}"${occupe(l)} aria-label="Statut de la demande dans TF Buddy">${HZ_STATUTS.map(([k, n]) => `<option value="${k}"${k === l.tfb.statut ? ' selected' : ''}>${n}</option>`).join('')}</select>`;
    const statut = l => {
      const c = l.copie;
      // Reprise en bureau : l'original encore ouvert dans TF Buddy garde son menu, pour le clôturer (un seul statut).
      if (c && c.statut === 'reprise') { const r = `reprise en bureau${c.officeId ? ' n° ' + nf(c.officeId) : ''}`; return l.tfb && lu && l.tfb.statut !== 'closed' ? `${choix(l)}<span class="sub">${r}</span>` : `<span class="pcl-hz-faible">${r}</span>`; }
      if (l.tfb && lu) { return choix(l); }
      if (c && !c.recue) { return `<span class="pcl-hz-ko" title="${esc(c.erreurs.join(' · '))}">pas reçue par TF Buddy</span>${c.erreurs.length ? `<span class="sub">${esc(c.erreurs[0])}</span>` : ''}`; }
      return lu ? '<span class="pcl-hz-faible">reçue</span><span class="sub">absente de la liste de TF Buddy</span>' : '<span class="pcl-hz-faible">reçue par TF Buddy</span>';
    };
    const actions = l => {
      const c = l.copie, k = hzCle(l), b = [];
      if (c && c.statut === 'reprise') { if (c.officeId) { b.push(`<button type="button" class="btn btn--sm" data-act="dev-bureau" data-id="${c.officeId}">Ouvrir le bureau</button>`); } }
      else {
        if (c && !c.recue) { b.push(`<button type="button" class="btn btn--sm" data-act="hz-renvoyer" data-id="${c.id}" data-cle="${k}"${occupe(l)}>Renvoyer</button>`); }
        if (l.ouverte) { b.push(`<button type="button" class="btn btn--sm" data-act="hz-creer" data-cle="${k}"${creer(l)}>Créer le bureau</button>`); }
      }
      // La poubelle : une copie sans original connu (TF Buddy n'efface pas l'original : il se clôture).
      if (c && !l.tfb) { b.push(`<button type="button" class="btn btn--sm btn--icon btn--ghost" data-act="hz-effacer" data-id="${c.id}" data-cle="${k}" aria-label="Effacer la copie" title="Effacer la copie du cockpit"${occupe(l)}>${SVG(ICO.corbeille)}</button>`); }
      return `<span class="pcl-hz-acts">${b.join('')}</span>`;
    };
    const ligne = l => {
      const c = l.copie, m = l.tfb && HZ_MAIL[l.tfb.mail];
      return `<tr${l.ouverte ? '' : ' class="pcl-hz-reprise"'}><td>${l.le ? fD(l.le.slice(0, 10)) + ' ' + esc(l.le.slice(11, 16)) : '—'}<span class="sub">${esc(c && c.origine ? ORI_HZ[c.origine] : (l.tfb ? 'TF Buddy' : ''))}</span></td>
        <td>${esc([l.cp, l.ville].filter(Boolean).join(' '))}${c && c.distance != null ? `<span class="sub">${esc(km(c.distance))}</span>` : ''}</td>
        <td>${esc(l.societe || '—')}${l.personnes ? `<span class="sub">${nf(l.personnes)} personne${l.personnes > 1 ? 's' : ''}</span>` : ''}</td>
        <td>${l.email ? `<a href="mailto:${esc(l.email)}">${esc(l.email)}</a>` : '—'}${m ? `<span class="sub ${m[1]}">${m[0]}</span>` : ''}</td>
        <td>${statut(l)}</td><td class="num">${actions(l)}</td></tr>`;
    };
    return `<div class="pcl-tz">${tete}${msg}${filtres}<div class="table-scroll"><table class="ds-table pcl-table"><thead><tr><th>Reçue</th><th>Code postal · commune</th><th>Société</th><th>E-mail</th><th>Statut</th><th></th></tr></thead><tbody>${V.map(ligne).join('')}</tbody></table></div></div>`;
  }
  /** Le statut de l'original, changé sur sa ligne : écrit dans TF Buddy, puis relu. */
  function hzStatut(id, v, sel) {
    const B = st.b, l = B.hz && B.hz.lignes.find(x => x.tfb && x.tfb.id === id);
    if (!l || l.tfb.statut === v) { return; }
    B.hzBusy = hzCle(l); B.hzMsg = null; if (sel) { sel.disabled = true; }
    envoyer('/dashboard/bureaux-dev/hors-zone/statut', { id, statut: v }).then(r => { B.hzMsg = { texte: r.texte || 'Statut enregistré dans TF Buddy.' }; return lireHz(); })
      .catch(e => { B.hzMsg = { err: e.message }; }).finally(() => { B.hzBusy = null; rendre(); });
  }
  /** Le tiroir d'une demande : ce qu'elle a créé dans TF Buddy, et la validation (le bureau créé, la personne reliée). */
  function tiroirDemande() {
    const B = st.b, D = B.dev, x = D && D.demandes.find(y => y.id === B.devSel);
    if (!x) { return tiroirDemandeAbsente(); }
    const d = x.d || {};
    const o = B.options || {}, R = [['', 'Aucune tournée pour l’instant'], ...(o.routes || []).map(r => [r.id, r.name + (r.start_time ? ' (' + String(r.start_time).slice(0, 5) + ')' : '')])];
    const sec = (titre, corps) => `<section class="pcl-tir-sec"><h4>${titre}</h4>${corps}</section>`;
    const tfbId = (id, l) => id ? `<span class="pcl-et-ok">client TF Buddy n° ${id}</span>` : `<span class="pcl-et-att">${l}</span>`;
    const jours = x.jours.length ? `<span class="pcl-jours7">${JOURS.map(j => `<i class="${x.jours.includes(j[0]) ? 'on' : ''}">${j[1]}</i>`).join('')}</span>` : '';
    // Valider crée le bureau avec le compte TF Buddy du magasin seul (05/12/2026, audit complet, part 6, A1) : des bureaux
    // lisibles par le compte du cockpit ne suffisent plus.
    const connecte = tfbEtat().connecte;
    // La saisie gardée pendant l'envoi (05/12/2026, audit complet, part 6, B2) : le rendu ne remet pas les valeurs d'origine.
    const vf = B.devF && B.devF.id === x.id ? B.devF : null;
    const ouverte = x.statut === 'a_valider';
    const form = ouverte ? `<section class="pcl-tir-sec pcl-dev-valider"><h4>Valider : créer le bureau dans TF Buddy</h4>
        ${connecte ? '' : `<div class="pcl-manque">${SVG(ICO.alerte)}<div>Le bureau se crée avec le compte TF Buddy du magasin.<div style="margin-top:8px">${tfbBouton()}</div></div></div>`}
        <div class="pcl-form2" style="padding:8px 0 0"><label class="pcl-champ"><span>Nom du bureau</span><input id="pcl-dv-nom" value="${esc(vf ? vf.nom : x.bureau)}"></label>
          <label class="pcl-champ"><span>TVA de la société${x.societeId ? '' : ' <em>*</em>'}</span><input id="pcl-dv-tva" value="${esc(vf ? vf.tva : x.tva)}" placeholder="BE0123456789"${x.societeId ? ' readonly' : ''}></label>
          <label class="pcl-champ"><span>Livré par</span><select id="pcl-dv-route">${R.map(([v, l]) => `<option value="${esc(v)}"${vf && String(vf.route_id) === String(v) ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></label>
          <div class="pcl-champ"><span>Statut dans TF Buddy</span><div class="pcl-dv-statut"><label><input type="radio" name="pcl-dv-statut" value="active"${vf && vf.statut === 'pending' ? '' : ' checked'}> Actif : livrable, ouvert au webshop</label><label><input type="radio" name="pcl-dv-statut" value="pending"${vf && vf.statut === 'pending' ? ' checked' : ''}> En attente : en développement</label></div></div></div>
        ${B.devMsg ? `<p class="${B.devMsg.err ? 'error' : 'pcl-ok'}">${esc(B.devMsg.err || B.devMsg.texte)}</p>` : ''}</section>` : `${B.devMsg ? `<p class="${B.devMsg.err ? 'error' : 'pcl-ok'}">${esc(B.devMsg.err || B.devMsg.texte)}</p>` : ''}`;
    return `<div class="pcl-tir-voile" data-act="dev-fermer-fond"></div>
      <aside class="pcl-tir${entree()}" role="dialog" aria-modal="true" aria-label="${esc(x.bureau)}">
        <div class="pcl-tir-tete"><div><div class="pcl-tir-nom">${esc(x.bureau)} ${etiquetteDev(x.statut)}</div>
          <div class="pcl-fmeta">Bureau en développement · reçu le ${fD(x.le.slice(0, 10))} à ${esc(x.le.slice(11, 16))} · ${esc(SOURCES[x.source] || x.source)}${x.traite ? ' · traité le ' + fD(x.traite.slice(0, 10)) : ''}</div></div>
          <button type="button" class="btn btn--sm btn--icon" data-act="dev-fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>
        <div class="pcl-tir-corps">
          ${x.erreurs.length ? `<div class="pcl-manque">${SVG(ICO.alerte)}<div><b>À reprendre dans TF Buddy :</b> ${x.erreurs.map(esc).join(' · ')}</div></div>` : ''}
          <div class="pcl-tir-2">${sec('La personne', ligneF('Nom', esc(x.personne)) + ligneF('Fonction', esc(x.fonction)) + ligneF('E-mail', x.email ? `<a href="mailto:${esc(x.email)}">${esc(x.email)}</a>` : '') + ligneF('Téléphone', x.tel ? `<a href="tel:${esc(x.tel)}">${esc(x.tel)}</a>` : '')
              + ligneF('Langue', esc({ fr: 'français', nl: 'néerlandais', en: 'anglais' }[d.langue] || '')) + ligneF('Compte webshop', x.compte === 'cree' ? '<span class="pcl-et-ok">créé</span> <span class="muted">mot de passe choisi par e-mail</span>' : x.compte === 'existant' ? '<span class="pcl-et-off">existait déjà</span>' : '')
              + ligneF('Dans TF Buddy', tfbId(x.clientId, 'pas encore créée')) + ligneF('Accords', [d.recontact ? 'peut être appelé' : '', d.nouvelles ? 'veut les nouvelles' : ''].filter(Boolean).join(' · ')))}
            ${sec('La société', ligneF('Nom', esc(x.societe)) + ligneF('TVA', esc(x.tva)) + ligneF('Secteur', esc(SECTEURS_DEV[d.secteur] || '')) + ligneF('Facturation', esc([[d.factRue, d.factNum].filter(Boolean).join(' ') + (d.factBoite ? ' bte ' + d.factBoite : ''), [d.factCp, d.factVille].filter(Boolean).join(' ')].filter(Boolean).join(', ')))
              + ligneF('E-mail de facturation', d.emailFact && d.emailFact !== x.email ? esc(d.emailFact) : '') + ligneF('Qui paie', d.paiement ? (d.paiement === 'company' ? 'la société (facture)' : 'chacun sa commande') : '') + ligneF('Bon de commande', esc(d.bonCommande || ''))
              + ligneF('Logo', x.logo ? 'fourni, repris à la création' : '') + ligneF('Dans TF Buddy', tfbId(x.societeId, x.tva ? 'pas encore créée' : 'sans TVA : à donner pour valider')))}</div>
          <div class="pcl-tir-2">${sec('La livraison', ligneF('Adresse', esc([x.adresse, [x.cp, x.ville].filter(Boolean).join(' ')].filter(Boolean).join(', '))) + ligneF('Bâtiment, étage', esc([d.batiment, d.etage].filter(Boolean).join(' · '))) + ligneF('Personnes', x.personnes ? nf(x.personnes) : '') + ligneF('Jours souhaités', jours)
              + ligneF('Créneau', d.de && d.a ? esc(d.de + ' – ' + d.a) : '') + ligneF('À la livraison', esc({ qr: 'scan du QR code', signature: 'signature', dropoff: 'dépôt' }[d.remise] || '')) + (x.remarque ? `<div class="pcl-aide" style="margin-top:6px">« ${esc(x.remarque)} »</div>` : '')
              + ((d.services || []).length || (d.collegues || []).length ? `<h4 style="margin-top:14px">L’équipe</h4>${ligneF('Services', esc((d.services || []).join(', ')))}${(d.collegues || []).length ? ligneF('Collègues invités à la validation', (d.collegues || []).map(c => esc(c.nom ? c.nom + ' · ' + c.email : c.email)).join('<br>')) : ''}` : ''))}
            ${sec('Le bon de bienvenue', x.bon ? ligneF('Code', `<span class="pcl-bon">${esc(x.bon.code)}</span>`) + (x.bon.texte ? `<div class="pcl-aide" style="margin-top:6px">${esc(x.bon.texte)}</div>` : '') : '<div class="pcl-aide">Pas de bon pour cette demande.</div>')}</div>
          ${form}
        </div>
        <div class="pcl-tir-pied">${ouverte ? `<button type="button" class="btn btn--primary btn--sm${B.devBusy ? ' is-busy' : ''}" data-act="dev-valider"${B.devBusy || !connecte ? ' disabled' : ''}>Créer le bureau dans TF Buddy</button>
          <button type="button" class="btn btn--ghost btn--sm" data-act="dev-refuser">Refuser</button>` : x.officeId ? `<button type="button" class="btn btn--sm" data-act="dev-bureau" data-id="${x.officeId}">Ouvrir le bureau</button>` : ''}<span class="pcl-sp"></span><button type="button" class="btn btn--ghost btn--sm" data-act="dev-fermer">Fermer</button></div>
      </aside>`;
  }
  /** Le QR d'une adresse (assets/vendor/qrcode, chargé à la demande). */
  let qrCharge = null;
  function qrSvg(texte) {
    if (typeof window.qrcode === 'function') { try { const q = window.qrcode(0, 'M'); q.addData(texte); q.make(); return q.createSvgTag({ cellSize: 4, margin: 2, scalable: true, alt: 'QR code du questionnaire' }); } catch (e) { return ''; } }
    if (!qrCharge) { qrCharge = new Promise(res => { const sc = document.createElement('script'); sc.src = (st.api.replace(/api\/cockpit\/?$/, '') || '../') + 'assets/vendor/qrcode/qrcode.js'; sc.onload = res; sc.onerror = res; document.head.appendChild(sc); }).then(rendre); }
    return '';
  }
  const lienQuestionnaire = j => new URL(st.api.replace(/api\/cockpit\/?$/, '') + 'bureau/?j=' + j, location.href).href;
  /** Le lien court du magasin (« …/bureau/?m=2 », son numéro) : se devine, plafonné à quelques dizaines de réponses par jour. */
  const lienCourt = m => new URL(st.api.replace(/api\/cockpit\/?$/, '') + 'bureau/?m=' + encodeURIComponent(m), location.href).href;

  /** Le nom de la société d'un bureau : celui de la liste, sinon celui de l'entreprise B2B du même numéro. */
  function societeDe(b) {
    if (b.societe) { return b.societe; }
    const e = st.e.d && st.e.d.entreprises ? st.e.d.entreprises.find(x => x.id === b.idSociete) : null;
    return e ? e.nom : (b.idSociete ? 'entreprise n° ' + b.idSociete : '—');
  }
  /** L'animation d'entrée du tiroir : au premier rendu après l'ouverture seulement. */
  const entree = () => { if (st.b.entre) { st.b.entre = false; return ' pcl-tir-entre'; } return ''; };
  const SECTIONS = [['livraison', 'Livraison'], ['reglages', 'Réglages'], ['catalogue', 'Catalogue et offres'], ['personnes', 'Personnes'], ['documents', 'Documents']];
  /* ── La fiche d'un bureau, entière (04/12/2026, reprise de l'audit B, 5 à 10, 13, 14, 22) ──────────────────────────
   * Tout se lit dans le détail du bureau (GET …/offices/{id} : office, catalog, offers, sites, departments, contacts,
   * staff, vouchers), le catalogue (…/assortment : full | custom, les produits par catégorie), les options (les produits
   * {id, id_product, id_product_portion, name, base_price}, les bons) et l'historique des cartes (…/print-batches). Chaque
   * écriture : le compte du magasin seul (clients_panel.php, pclEcrireMagasin), puis le détail se relit. */
  const FACTURATION = [['company', 'facturé à la société'], ['person', 'chaque personne paie']];
  const SEGMENTS = [['', '—'], ['corporate', 'Entreprise'], ['horeca', 'Horeca'], ['retail', 'Commerce'], ['event', 'Événement']];
  const STATUT_B = { active: ['actif', 'muted'], pending: ['en attente', 'pcl-ko'], inactive: ['inactif', 'muted'], archived: ['archivé', 'muted'] };
  const statutB = s => { const x = STATUT_B[s] || [s || '', 'muted']; return x[0] ? `<span class="pcl-tir-st ${x[1]}">${esc(x[0])}</span>` : ''; };
  /** Les ressources d'un bureau qui se gèrent après sa création (audit B 10) : leurs champs, comme le panel. */
  const RES = {
    departments: { titre: 'Département', champs: [['name', 'Nom', { requis: true }], ['headcount', 'Personnes', { type: 'number' }], ['active', 'Actif', { type: 'case' }]], vide: { name: '', headcount: '', active: true } },
    contacts: { titre: 'Contact', champs: [['name', 'Nom', { requis: true }], ['function', 'Fonction'], ['email', 'E-mail', { type: 'email', requis: true }], ['phone', 'Téléphone', { type: 'tel' }], ['active', 'Actif', { type: 'case' }]], vide: { name: '', function: '', email: '', phone: '', active: true } },
    staff: { titre: 'Personnel', champs: [['name', 'Nom', { requis: true }], ['email', 'E-mail', { type: 'email', requis: true }]], vide: { name: '', email: '' } },
    vouchers: { titre: 'Bon', champs: [], vide: { id_voucher_code: '' } },
  };
  const detB = () => { const x = detDe(''); return x && x.ok ? (x.data || {}) : null; };
  const pKey = p => (p.id_product != null ? p.id_product : p.id) + '|' + (p.id_product_portion == null ? '' : p.id_product_portion);
  const pNom = p => [p.name || p.product_name || ('produit n° ' + (p.id_product || p.id)), p.portion_name].filter(Boolean).join(' · ');
  /** Une ligne d'une liste du tiroir : le nom, le détail en gris, les liens à droite. */
  const ligneR = (nom, sous, acts) => `<div class="pcl-lr"><div><span>${nom}</span>${sous ? `<small>${sous}</small>` : ''}</div><span class="pcl-lr-a">${acts || ''}</span></div>`;
  const lienB = (act, l, attrs) => `<button type="button" class="linklike" data-act="${act}"${attrs || ''}>${l}</button>`;
  /**
   * Le tiroir d'un bureau (26/11/2026, Sam : « A, even larger ») : un panneau large sur la droite, par-dessus la liste,
   * toutes les rubriques visibles en défilant — livraison et sites, réglages, catalogue et offres, personnes (départements,
   * contacts, personnel, bons) et invitation, documents. Les onglets du haut font défiler jusqu'à la rubrique ; bureau
   * précédent / suivant ; Échap ferme. « Modifier » et « Supprimer » en tête (04/12/2026).
   */
  /**
   * La fidélité de la société (lot 4, audit B 22 ; `company_loyalty` du détail d'un bureau : {balance, history[{office_name,
   * id_client_order, earned_at, points}]}) : le solde, commun aux bureaux de la société, et les derniers points gagnés.
   * Rien si TF Buddy ne la donne pas.
   */
  function fideliteSociete(F) {
    if (!F || typeof F !== 'object' || F.balance == null) { return ''; }
    const H = Array.isArray(F.history) ? F.history.slice(0, 5) : [];
    return ligneF('Fidélité de la société', nf(F.balance) + ' points') + (H.length ? `<table class="pcl-mini"><tbody>${H.map(x => `<tr><td>${fD(String(x.earned_at || '').slice(0, 10))}</td><td class="muted">${esc(x.office_name || '')}${x.id_client_order ? ' · commande n° ' + esc(x.id_client_order) : ''}</td><td class="num">${+x.points < 0 ? '−' : '+'}${nf(Math.abs(+x.points || 0))}</td></tr>`).join('')}</tbody></table>` : '');
  }
  function tiroirBureau(L) {
    const B = st.b;
    if (!B.sel) { return ''; }
    const b = B.d.data.bureaux.find(x => x.id === B.sel);
    if (!b) { return ''; }
    const pos = L.findIndex(x => x.id === b.id), n = L.length;
    const dj = (k) => detDe(k);
    const D = detB(), O = (D && D.office) || {};
    if (!detDe('')) { lireDet(''); }
    // Livraison : un bureau sans site rend 422 OFFICE_DELIVERY_SITE_REQUIRED — dit en clair, avec le geste.
    const liv = dj('/delivery-settings');
    if (!liv) { lireDet('/delivery-settings'); }
    const sansSite = !b.sites || (liv && !liv.ok && /OFFICE_DELIVERY_SITE_REQUIRED/.test(String(liv.motif || '')));
    let sLiv;
    if (sansSite) {
      sLiv = `<div class="pcl-manque">${SVG(ICO.alerte)}<div><b>Pas de site de livraison.</b> Aucune tournée ne peut livrer ce bureau tant qu’il n’a pas d’adresse.<div style="margin-top:8px"><button type="button" class="btn btn--sm btn--primary" data-act="b-site">${SVG(ICO.plus)}Ajouter un site</button></div></div></div>`;
    } else {
      sLiv = detCorps('/delivery-settings', s => {
        const r = s.route || {};
        return ligneF('Tournée', r.name ? `<span class="pcl-tchip">${SVG(ICO.camion)}${esc(r.name)}</span>` : ko('aucune tournée'))
          + ligneF('Créneau', s.delivery_window_start ? esc(String(s.delivery_window_start).slice(0, 5) + ' – ' + String(s.delivery_window_end || '').slice(0, 5)) : '')
          + ligneF('Commandes jusqu’à', s.cutoff_time ? esc(String(s.cutoff_time).slice(0, 5)) + ' ' + (+s.cutoff_days_before === 1 ? 'la veille' : +s.cutoff_days_before > 1 ? s.cutoff_days_before + ' jours avant' : 'le jour même') : '')
          + ligneF('Remise sur place', s.drop_minutes ? nf(s.drop_minutes) + ' min' : '')
          + ligneF('Jours', b.jours.length ? `<span class="pcl-jours7">${JOURS.map(j => `<i class="${b.jours.includes(j[0]) ? 'on' : ''}">${j[1]}</i>`).join('')}</span>` : '');
      });
    }
    // Les sites : modifier, retirer (audit B 13).
    const sSites = detCorps('', d => { const S = d.sites || []; return S.length ? S.map(x => ligneR(esc(x.name || 'Site') + (+x.is_default ? ' <span class="muted">· par défaut</span>' : '') + (x.active === 0 || x.active === false ? ' <span class="muted">· inactif</span>' : ''),
      esc([x.address, x.postal_code, x.city].filter(Boolean).join(' ')) + (x.access_minutes ? ' · accès ' + nf(x.access_minutes) + ' min' : ''),
      lienB('b-site-mod', 'modifier', ` data-id="${x.id}"`) + lienB('b-retirer', 'retirer', ` data-chemin="/${b.id}/sites/${x.id}" data-texte="${esc('Retirer le site « ' + (x.name || x.address || '') + ' » ? Ses livraisons à venir ne s’y feront plus.')}"`))).join('') : '<div class="pcl-aide">Aucun site.</div>'; });
    // Les réglages (audit B 9) : facturation, prix, conditions, profil commercial du bureau.
    const sReg = D ? ligneF('Facturation', esc(lib(FACTURATION, O.billing_mode || b.facturation))) + ligneF('Prix affichés', O.show_prices === 0 || O.show_prices === false ? 'non' : 'oui')
      + ligneF('Segment', O.segment ? esc(lib(SEGMENTS, O.segment)) : '') + ligneF('Paiement', esc(O.payment_terms || '')) + ligneF('Limite de crédit', O.credit_limit != null && O.credit_limit !== '' ? fE0(O.credit_limit) : '')
      + ligneF('Remise du webshop', O.webshop_discount_percent ? nf(O.webshop_discount_percent, 1).replace(',0', '') + ' %' : '') + ligneF('Livraison offerte', esc(O.free_shipping_terms || '')) + (O.conditions ? ligneF('Conditions', esc(O.conditions)) : '')
      + fideliteSociete(D.company_loyalty)
      : detCorps('', () => '');
    // Le catalogue (E9, audit B 7) : TF Buddy dit `full` (tous les produits) ou `custom` (une sélection).
    const sCat = detCorps('/assortment', a => { const o = a.office || {}, mode = o.assortment_mode || a.assortment_mode || b.catalogue, C = a.categories || [];
      const nSel = C.reduce((s2, c) => s2 + (c.products || []).filter(p => p.selected).length, 0), nTot = C.reduce((s2, c) => s2 + (c.products || []).length, 0);
      return ligneF('Catalogue', mode === 'custom' ? 'choisi · ' + nf(nSel) + ' produit' + (nSel > 1 ? 's' : '') + (nTot ? ' sur ' + nf(nTot) : '') : 'complet · tous les produits du webshop')
        + ligneF('Prix affichés', (o.show_prices != null ? o.show_prices : b.prix) ? 'oui' : 'non'); });
    // Les offres du bureau (E9, audit B 8) : la remise est par produit (`discount_amount`, en € par pièce).
    const sOff = detCorps('', d => { const Of = d.offers || [];
      return Of.length ? Of.map(x => { const I = x.items || [], rem = I.filter(i => +i.discount_amount > 0).length;
        return ligneR(esc(x.name || 'Offre n° ' + x.id) + (x.status === 'active' ? '' : ' <span class="muted">· brouillon</span>'),
          esc([I.length ? nf(I.length) + ' produit' + (I.length > 1 ? 's' : '') + (rem ? ', ' + nf(rem) + ' avec remise' : '') : 'aucun produit', x.valid_from || x.valid_to ? (x.valid_from ? 'du ' + fD(String(x.valid_from).slice(0, 10)) + ' ' : '') + (x.valid_to ? 'jusqu’au ' + fD(String(x.valid_to).slice(0, 10)) : '') : '', x.billing_mode ? lib(FACTURATION, x.billing_mode) : ''].filter(Boolean).join(' · ')),
          lienB('b-offre', 'modifier', ` data-id="${x.id}"`) + lienB('b-retirer', 'retirer', ` data-chemin="/${b.id}/offers/${x.id}" data-texte="${esc('Retirer l’offre « ' + (x.name || '') + ' » du bureau ?')}"`)); }).join('')
        : '<div class="pcl-aide">Aucune offre pour ce bureau.</div>'; });
    const sPers = detCorps('/members', m => { const M = Array.isArray(m) ? m : (m.members || []); return M.length ? `<div class="pcl-membres">${M.slice(0, 80).map(x => `<div><span>${esc([x.name, x.surname].filter(Boolean).join(' ') || 'Membre n° ' + (x.id || ''))}</span><small>${esc(x.department_name || x.department || '')}</small></div>`).join('')}</div>${M.length > 80 ? `<div class="pcl-aide">et ${nf(M.length - 80)} de plus</div>` : ''}` : '<div class="pcl-aide">Personne encore.</div>'; });
    // Départements, contacts, personnel, bons (audit B 10).
    const sous = (res, titre, rows, l) => `<div class="pcl-sous"><h5>${titre}${lienB('b-res', 'ajouter', ` data-res="${res}"`)}</h5>${rows.length ? rows.map(l).join('') : '<div class="pcl-aide">Aucun.</div>'}</div>`;
    const ret = (res, x, nom) => lienB('b-retirer', 'retirer', ` data-chemin="/${b.id}/${res}/${x.id}" data-texte="${esc('Retirer « ' + nom + ' » du bureau ?')}"`);
    const sRes = D ? `<div class="pcl-tir-2">${sous('departments', 'Départements', D.departments || [], x => ligneR(esc(x.name), [x.headcount ? nf(x.headcount) + ' pers.' : '', x.active === 0 || x.active === false ? 'inactif' : ''].filter(Boolean).join(' · '), lienB('b-res', 'modifier', ` data-res="departments" data-id="${x.id}"`) + ret('departments', x, x.name)))}
      ${sous('contacts', 'Contacts', D.contacts || [], x => ligneR(esc(x.name), esc([x.function, x.email, x.phone].filter(Boolean).join(' · ')), lienB('b-res', 'modifier', ` data-res="contacts" data-id="${x.id}"`) + ret('contacts', x, x.name)))}</div>
      <div class="pcl-tir-2">${sous('staff', 'Personnel', D.staff || [], x => ligneR(esc(x.name), esc(x.email || ''), lienB('b-res', 'modifier', ` data-res="staff" data-id="${x.id}"`) + ret('staff', x, x.name)))}
      ${sous('vouchers', 'Bons', D.vouchers || [], x => ligneR(esc(x.code || x.name || 'Bon n° ' + x.id), esc([x.usage_count != null ? nf(x.usage_count) + ' utilisé' + (x.usage_count > 1 ? 's' : '') + (x.usage_limit ? ' sur ' + nf(x.usage_limit) : '') : '', x.valid_to ? 'jusqu’au ' + fD(String(x.valid_to).slice(0, 10)) : ''].filter(Boolean).join(' · ')), ret('vouchers', x, x.code || '')))}</div>` : '';
    const sInv = detCorps('/invite', i => { const v = i.invite || null; return v ? `<div class="pcl-aide">Lien d’invitation actif${v.expires_at ? ' jusqu’au ' + fD(String(v.expires_at).slice(0, 10)) : ''}${v.uses != null ? ' · ' + nf(v.uses) + ' inscrits' : ''}. <button type="button" class="linklike" data-act="b-lien-retirer">retirer le lien</button></div>${v.url ? `<div class="pcl-lien">${esc(v.url)}</div>` : ''}` : '<div class="pcl-aide">Pas de lien d’invitation. <button type="button" class="linklike" data-act="b-lien">créer un lien</button></div>'; });
    // L'historique des cartes de bienvenue (audit B 22) : chaque lot se réimprime.
    const sLots = detCorps('/print-batches', p => { const T = p.batches || []; return T.length ? T.slice(0, 6).map(x => ligneR(esc(x.product_name || 'Cartes'), esc([fD(String(x.created_at || '').slice(0, 10)), nf(x.card_count) + ' carte' + (x.card_count > 1 ? 's' : ''), x.mode === 'blank' ? 'vierges' : 'nominatives', x.valid_to ? 'valables jusqu’au ' + fD(String(x.valid_to).slice(0, 10)) : ''].filter(Boolean).join(' · ')), lienB('b-lot', 'réimprimer', ` data-id="${x.id}"`))).join('') : '<div class="pcl-aide">Aucune carte imprimée.</div>'; });
    const msg = B.pdf ? `<p class="${B.pdf.err ? 'error' : 'pcl-ok'}" style="margin:0 0 4px">${esc(B.pdf.err || B.pdf.texte)}</p>` : '';
    const sec = (id, titre, lien, corps) => `<section class="pcl-tir-sec" id="pcl-sec-${id}"><h4>${titre}${lien || ''}</h4>${corps}</section>`;
    const lien = (act, l) => `<button type="button" class="linklike" data-act="${act}">${l}</button>`;
    return `<div class="pcl-tir-voile" data-act="b-fermer-fond"></div>
      <aside class="pcl-tir${entree()}" role="dialog" aria-modal="true" aria-label="${esc(b.nom)}">
        <div class="pcl-tir-tete"><div><div class="pcl-tir-nom">${esc(b.nom)} ${statutB(b.statut)}</div>
          <div class="pcl-fmeta">${esc([societeDe(b), b.ville, b.contact ? 'contact : ' + b.contact : '', b.tva].filter(Boolean).join(' · '))}</div></div>
          <span class="pcl-sp"></span><button type="button" class="btn btn--sm" data-act="b-modifier"${D ? '' : ' disabled'}>Modifier</button><button type="button" class="btn btn--sm btn--danger" data-act="b-supprimer">Supprimer</button>
          <button type="button" class="btn btn--sm btn--icon" data-act="b-fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>
        <nav class="pcl-tir-nav">${SECTIONS.map(([k, l]) => `<button type="button" data-act="b-aller" data-v="${k}">${l}</button>`).join('')}<span class="pcl-sp"></span>
          <button type="button" class="btn btn--icon btn--sm" data-act="b-pas" data-v="-1"${pos <= 0 ? ' disabled' : ''} aria-label="Bureau précédent">${SVG(ICO.g)}</button><span class="pcl-tir-pos">${pos + 1} / ${n}</span>
          <button type="button" class="btn btn--icon btn--sm" data-act="b-pas" data-v="1"${pos >= n - 1 ? ' disabled' : ''} aria-label="Bureau suivant">${SVG(ICO.d)}</button></nav>
        <div class="pcl-tir-corps">${msg}
          <div class="pcl-tir-2">${sec('livraison', 'Livraison', sansSite ? '' : lien('b-livraison', 'modifier'), sLiv)}${sec('sites', 'Sites', lien('b-site', 'ajouter'), sSites)}</div>
          ${sec('reglages', 'Réglages', D ? lien('b-reglages', 'modifier') : '', sReg)}
          <div class="pcl-tir-2">${sec('catalogue', 'Catalogue', lien('b-catalogue', 'choisir les produits'), sCat)}${sec('offres', 'Offres', lien('b-offre', 'nouvelle offre'), sOff)}</div>
          ${sec('personnes', 'Personnes', '', sPers + sRes)}
          <div class="pcl-tir-2">${sec('inviter', 'Inviter', '', `<div class="pcl-ligne-in"><input id="pcl-inv" type="email" placeholder="prenom.nom@societe.be"><button type="button" class="btn btn--sm btn--primary" data-act="b-inviter">Envoyer l’invitation</button></div>${sInv}`)}
            ${sec('documents', 'Documents', '', `<div class="pcl-acts"><button type="button" class="btn btn--sm" data-act="b-poster">${SVG(ICO.doc)}Affiche A2…</button><button type="button" class="btn btn--sm" data-act="b-cartes">${SVG(ICO.doc)}Cartes de bienvenue…</button><button type="button" class="btn btn--sm" data-act="b-brochure">${SVG(ICO.doc)}Brochure…</button></div><div class="pcl-aide" style="margin-top:6px">Les PDF que TF Buddy fabrique pour le bureau.</div><div class="pcl-sous"><h5>Cartes imprimées</h5>${sLots}</div>`)}</div>
        </div>
        <div class="pcl-tir-pied">${sansSite ? `<button type="button" class="btn btn--primary btn--sm" data-act="b-site">${SVG(ICO.plus)}Ajouter un site</button>` : `<button type="button" class="btn btn--primary btn--sm" data-act="b-livraison">Modifier la livraison</button>`}
          <button type="button" class="btn btn--sm" data-act="b-aller" data-v="inviter">Inviter des personnes</button><span class="pcl-sp"></span>
          <button type="button" class="btn btn--ghost btn--sm" data-act="b-pas" data-v="-1"${pos <= 0 ? ' disabled' : ''}>Bureau précédent</button><button type="button" class="btn btn--ghost btn--sm" data-act="b-pas" data-v="1"${pos >= n - 1 ? ' disabled' : ''}>Bureau suivant</button></div>
      </aside>`;
  }

  /* ── Les fenêtres d'un bureau (04/12/2026) ─────────────────────────────────────────────────────────────────────── */
  const joursB = m => `<label class="pcl-champ plein"><span>Jours de livraison</span><span class="pcl-jours">${JOURS.map(([nj, l]) => `<button type="button" class="${m.jours.includes(nj) ? 'is-on' : ''}" data-act="bm-jour" data-v="${nj}">${l}</button>`).join('')}</span></label>`;
  /** Les produits qu'on peut mettre dans une offre ou sur une carte (les options du bureau : le webshop du magasin). */
  const produitsB = () => ((st.b.options || {}).products || []);
  function fenBureau(m, pied) {
    const D = detB() || {};
    if (m.type === 'b-modifier') {
      return fenetre('Modifier le bureau', `<div class="pcl-form2">${champ('name', 'Nom du bureau', { requis: true, plein: true })}${champ('tax_number', 'TVA', { requis: true })}${champ('billing_mode', 'Facturation', { choix: FACTURATION })}${joursB(m)}
        <h4 class="pcl-fen-h plein">Contact du bureau</h4>${champ('c_name', 'Nom', { requis: true })}${champ('c_phone', 'Téléphone', { type: 'tel' })}${champ('c_email', 'E-mail', { type: 'email', plein: true, requis: true })}</div>
        <p class="pcl-aide">Les sites se modifient un par un, dans la rubrique Sites.</p>`, pied('Enregistrer', 'b-modifier-ok'));
    }
    if (m.type === 'b-reglages') {
      return fenetre('Réglages du bureau', `<div class="pcl-form2">${champ('billing_mode', 'Facturation', { choix: FACTURATION })}${champ('segment', 'Segment', { choix: SEGMENTS })}${champ('show_prices', 'Prix affichés aux personnes', { type: 'case', plein: true })}
        ${champ('payment_terms', 'Conditions de paiement', { aide: '30 jours fin de mois' })}${champ('credit_limit', 'Limite de crédit (€)', { type: 'number' })}${champ('webshop_discount_percent', 'Remise du webshop (%)', { type: 'number' })}${champ('free_shipping_terms', 'Livraison offerte', { aide: 'à partir de 50 €' })}
        ${joursB(m)}${champ('conditions', 'Conditions', { type: 'zone', plein: true, lignes: 3 })}</div>`, pied('Enregistrer', 'b-reglages-ok'), true);
    }
    if (m.type === 'b-catalogue') {
      const q = String(m.f.q || '').trim().toLowerCase(), C = m.categories || [];
      const nSel = Object.keys(m.sel).filter(k => m.sel[k]).length;
      const cats = m.mode === 'full' ? '<p class="pcl-aide">Tous les produits du webshop du magasin, ceux d’aujourd’hui et ceux qui viendront.</p>'
        : C.map(c => { const P = (c.products || []).filter(p => !q || String(p.name || '').toLowerCase().includes(q)); return P.length ? `<div class="pcl-cat"><h5>${esc(c.name || 'Sans catégorie')}</h5>${P.map(p => `<label class="pcl-case"><input type="checkbox" data-bc-p="${p.id}"${m.sel[p.id] ? ' checked' : ''}> ${esc(p.name)}</label>`).join('')}</div>` : ''; }).join('') || '<p class="pcl-aide">Aucun produit ne répond.</p>';
      return fenetre('Le catalogue du bureau', `<div class="pcl-fen-barre">${seg('bc-mode', m.mode, [['full', 'Complet'], ['custom', 'Choisi']])}${m.mode === 'custom' ? `<span class="muted">${nf(nSel)} produit${nSel > 1 ? 's' : ''} choisi${nSel > 1 ? 's' : ''}</span>` : ''}<span class="pcl-sp"></span>${champ('show_prices', 'Prix affichés', { type: 'case' })}</div>
        ${m.mode === 'custom' ? champ('q', 'Chercher un produit', { aide: 'nom du produit' }) : ''}<div class="pcl-cats">${cats}</div>`, pied('Enregistrer le catalogue', 'b-catalogue-ok'), true);
    }
    if (m.type === 'b-offre') {
      const q = String(m.f.q || '').trim().toLowerCase(), P = produitsB().filter(p => !q || pNom(p).toLowerCase().includes(q) || m.items[pKey(p)]);
      const lignes = P.slice(0, 80).map(p => { const k = pKey(p), it = m.items[k] || {}, base = Number(p.base_price || 0), r = Number(String(it.r || '0').replace(',', '.')) || 0;
        return `<tr><td><label class="pcl-case"><input type="checkbox" data-bo-p="${esc(k)}"${it.on ? ' checked' : ''}> ${esc(pNom(p))}</label></td><td class="num muted">${base ? fE(base) : ''}</td>
          <td class="num"><input class="pcl-in-n" data-bo-r="${esc(k)}" value="${esc(it.r == null ? '' : it.r)}" inputmode="decimal" placeholder="0,00"${it.on ? '' : ' disabled'}></td><td class="num">${it.on && base ? fE(Math.max(0, base - r)) : ''}</td></tr>`; }).join('');
      const nOn = Object.keys(m.items).filter(k => m.items[k].on).length;
      return fenetre(m.oid ? 'Modifier l’offre du bureau' : 'Nouvelle offre du bureau', `<div class="pcl-form2">${champ('name', 'Nom de l’offre', { requis: true, plein: true })}${champ('billing_mode', 'Facturation', { choix: FACTURATION })}${champ('status', 'État', { choix: [['draft', 'Brouillon'], ['active', 'Active']] })}
        ${champ('valid_from', 'Du', { type: 'date' })}${champ('valid_to', 'Au', { type: 'date' })}${champ('conditions', 'Conditions', { type: 'zone', plein: true, lignes: 2 })}</div>
        <div class="pcl-fen-barre"><b>Produits de l’offre</b><span class="muted">${nf(nOn)} choisi${nOn > 1 ? 's' : ''} · la remise est en € par pièce</span><span class="pcl-sp"></span>${champ('q', 'Chercher', { aide: 'nom du produit' })}</div>
        <div class="pcl-prod"><table class="pcl-mini"><thead><tr><th>Produit</th><th class="num">Prix</th><th class="num">Remise (€)</th><th class="num">Prix final</th></tr></thead><tbody>${lignes || '<tr><td colspan="4" class="muted">' + (produitsB().length ? 'Aucun produit ne répond.' : 'Les produits du webshop ne se lisent pas.') + '</td></tr>'}</tbody></table></div>`, pied(m.oid ? 'Enregistrer l’offre' : 'Créer l’offre', 'b-offre-ok'), true);
    }
    if (m.type === 'b-res') {
      const R = RES[m.res];
      if (m.res === 'vouchers') {
        const V = ((st.b.options || {}).vouchers || []), ici = new Set((D.vouchers || []).map(x => String(x.code || '')));
        const C = [['', 'Choisir un bon'], ...V.filter(v => !ici.has(String(v.code || ''))).map(v => [v.id, [v.code, v.name].filter(Boolean).join(' · ')])];
        return fenetre('Ajouter un bon', `<div class="pcl-form2">${champ('id_voucher_code', 'Bon du magasin', { choix: C, plein: true })}</div>${V.length ? '' : '<p class="pcl-aide">Le magasin n’a pas de bon : créez-en un dans Vendre › Promotions.</p>'}`, pied('Ajouter', 'b-res-ok'));
      }
      return fenetre((m.rid ? 'Modifier : ' : 'Ajouter : ') + R.titre.toLowerCase(), `<div class="pcl-form2">${R.champs.map(([k, l, o]) => champ(k, l, o)).join('')}</div>`, pied(m.rid ? 'Enregistrer' : 'Ajouter', 'b-res-ok'));
    }
    if (m.type === 'b-confirmer') { return fenetre(m.titre || 'Retirer', `<p>${esc(m.texte)}</p>`, pied(m.bouton || 'Retirer', 'b-confirmer-ok', true)); }
    if (m.type === 'b-poster') {
      const C = [['', 'Le catalogue du bureau'], ...(D.offers || []).map(o => [o.id, 'L’offre « ' + (o.name || o.id) + ' »'])];
      return fenetre('Affiche A2', `<div class="pcl-form2">${champ('offer_id', 'Ce que montre l’affiche', { choix: C, plein: true })}</div><p class="pcl-aide">Avec le QR qui mène au webshop du bureau.</p>`, pied('Télécharger', 'b-poster-ok'));
    }
    if (m.type === 'b-brochure') {
      const Of = D.offers || [];
      return fenetre('Brochure', `<div class="pcl-form2">${champ('catalog', 'Le catalogue du bureau', { type: 'case', plein: true })}</div>
        <div class="pcl-sous"><h5>Ses offres</h5>${Of.length ? Of.map(o => `<label class="pcl-case"><input type="checkbox" data-bb-o="${o.id}"${m.offres[o.id] ? ' checked' : ''}> ${esc(o.name || 'Offre n° ' + o.id)}</label>`).join('') : '<div class="pcl-aide">Le bureau n’a pas d’offre.</div>'}</div>`, pied('Télécharger', 'b-brochure-ok'));
    }
    if (m.type === 'b-cartes') {
      const cat = new Set(((D.catalog || {}).product_ids || []).map(Number)), custom = (D.office || {}).assortment_mode === 'custom';
      const P = produitsB().filter(p => p.id_product_portion == null && (!custom || cat.has(Number(p.id_product != null ? p.id_product : p.id))));
      const C = [['', 'Choisir le produit offert'], ...P.map(p => [p.id_product != null ? p.id_product : p.id, pNom(p)])];
      const rows = m.rows.map((r, i) => `<tr><td class="muted">${i + 1}</td><td>${m.f.mode === 'blank' ? '<span class="muted">carte vierge</span>' : `<input class="pcl-in" data-carte="${i}" data-k="name" value="${esc(r.name)}" maxlength="100" placeholder="Prénom Nom">`}</td>
        <td><input class="pcl-in pcl-in-code" data-carte="${i}" data-k="code" value="${esc(r.code)}" maxlength="6"></td><td class="num">${m.rows.length > 1 ? `<button type="button" class="linklike" data-act="bk-moins" data-i="${i}">retirer</button>` : ''}</td></tr>`).join('');
      return fenetre('Cartes de bienvenue', `<div class="pcl-form2">${champ('mode', 'Cartes', { choix: [['personalized', 'nominatives'], ['blank', 'vierges']] })}${champ('valid_to', 'Valables jusqu’au', { type: 'date' })}${champ('product_id', 'Produit offert', { choix: C, plein: true })}</div>
        <div class="pcl-prod"><table class="pcl-mini"><thead><tr><th></th><th>${m.f.mode === 'blank' ? '' : 'Nom sur la carte'}</th><th>Code</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>
        <div class="pcl-fen-barre">${m.rows.length < 60 ? '<button type="button" class="linklike" data-act="bk-plus">ajouter une carte</button>' : '<span class="muted">60 cartes au plus</span>'}<span class="muted">${nf(m.rows.length)} carte${m.rows.length > 1 ? 's' : ''}</span></div>
        <p class="pcl-aide">Chaque code (6 lettres ou chiffres) est tiré au hasard et vaut une fois. Le lot imprimé reste dans l’historique : il se réimprime sans nouveau code.</p>`, pied('Enregistrer et télécharger', 'b-cartes-ok'), true);
    }
    return '';
  }
  /** Un code de carte au hasard (l'alphabet du panel, sans 0, O, 1, I : 32 signes, tirage sans biais). */
  function codeCarte() {
    const A = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', o = new Uint8Array(6);
    (window.crypto || {}).getRandomValues ? crypto.getRandomValues(o) : o.forEach((x, i) => { o[i] = Math.floor(Math.random() * 256); });
    return Array.from(o).map(x => A[x % 32]).join('');
  }
  const cleEnvoi = () => (window.crypto && crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2)).replace(/-/g, '');
  /** Après une écriture d'un bureau : son détail se relit, la liste aussi (Livraison se relit, change()). */
  function relireBureau(texte) {
    const B = st.b; Object.keys(B.det).forEach(k => { if (k.startsWith(String(B.sel))) { delete B.det[k]; } });
    st.mo = null; B.pdf = texte ? { texte } : null; lireBureaux();
  }
  /** Une écriture d'un bureau qui rend une promesse (les offres en deux temps) ; l'incertain se dit dans la fenêtre. */
  function envoyerBureau(methode, chemin, corps) { return envoyer('/dashboard/clients/bureaux', { methode, chemin, corps }); }
  function erreurBureau(e) {
    const m = st.mo, inc = !!(e && e.corps && e.corps.incertain);
    if (e && e.corps && e.corps.magasinExpire) { vuExpire(e.corps); }
    if (m) { m.busy = false; m.err = inc ? INCERTAIN : e.message; m.incertain = inc; } else { st.b.pdf = { err: inc ? INCERTAIN : e.message }; }
    rendre();
  }
  /** Les gestes des fenêtres d'un bureau ; vrai si le geste est le sien. */
  function gesteBureau(act, a, v) {
    const B = st.b, m = st.mo, D = detB() || {}, O = D.office || {}, id = B.sel;
    const occupe = () => { m.busy = true; m.err = null; rendre(); };
    switch (act) {
      // Le contact du bureau : l'actif dont le rôle est « contact », comme l'éditeur du panel (offices-edit.js:6, audit
      // fonctionnel du 04/12/2026, Clients 6), sinon le responsable noté sur le bureau ; TVA, nom et e-mail sont attendus.
      case 'b-modifier': { const c = (D.contacts || []).find(x => !(x.active === 0 || x.active === false) && x.role === 'contact') || {};
        ouvrir('b-modifier', vide({ name: O.name, tax_number: O.tax_number, billing_mode: O.billing_mode || 'company', c_name: c.name || O.contact_person, c_email: c.email || O.contact_email, c_phone: c.phone }), { jours: (O.delivery_days || []).map(Number), cid: c.id || null }); return true; }
      case 'bm-jour': { const nj = +v; m.jours = m.jours.includes(nj) ? m.jours.filter(x => x !== nj) : m.jours.concat(nj).sort(); rendre(); return true; }
      case 'b-modifier-ok': { const f = m.f, t = k => String(f[k] || '').trim();
        m.err = !t('name') ? 'Le nom du bureau est attendu.' : !t('tax_number') ? 'La TVA du bureau est attendue.' : !t('c_name') ? 'Le nom du contact est attendu.'
          : !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(t('c_email')) ? 'Un e-mail valide du contact est attendu.' : null;
        if (m.err) { rendre(); return true; } occupe();
        envoyerBureau('PATCH', '/' + id + '/editor', { office: { name: f.name, tax_number: f.tax_number, delivery_days: m.jours, billing_mode: f.billing_mode }, contact: { id: m.cid, name: f.c_name, email: f.c_email, phone: f.c_phone }, site: null })
          .then(() => { relireBureau('Bureau enregistré.'); change(); }).catch(erreurBureau); return true; }
      case 'b-reglages': ouvrir('b-reglages', vide({ billing_mode: O.billing_mode || 'company', segment: O.segment || '', show_prices: !(O.show_prices === 0 || O.show_prices === false), payment_terms: O.payment_terms, credit_limit: O.credit_limit,
        webshop_discount_percent: O.webshop_discount_percent, free_shipping_terms: O.free_shipping_terms, conditions: O.conditions }), { jours: (O.delivery_days || []).map(Number) }); return true;
      case 'b-reglages-ok': { const f = m.f; occupe();
        envoyerBureau('PUT', '/' + id + '/settings', { billing_mode: f.billing_mode, show_prices: !!f.show_prices, conditions: f.conditions, segment: f.segment, payment_terms: f.payment_terms,
          credit_limit: f.credit_limit === '' ? null : Number(f.credit_limit), webshop_discount_percent: f.webshop_discount_percent === '' ? null : Number(f.webshop_discount_percent), free_shipping_terms: f.free_shipping_terms, delivery_days: m.jours })
          .then(() => { relireBureau('Réglages enregistrés.'); change(); }).catch(erreurBureau); return true; }
      case 'b-catalogue': { const x = detDe('/assortment'); const go = d => { const o = d.office || {}, sel = {}; (d.categories || []).forEach(c => (c.products || []).forEach(p => { if (p.selected) { sel[p.id] = true; } }));
          ouvrir('b-catalogue', { q: '', show_prices: o.show_prices != null ? !!o.show_prices : true }, { mode: o.assortment_mode === 'custom' ? 'custom' : 'full', sel, categories: d.categories || [] }); };
        if (x && x.ok) { go(x.data || {}); } else { lire('/dashboard/clients/bureaux', { chemin: '/' + id + '/assortment' }).then(d => { if (d.ok) { go(d.data || {}); } else { B.pdf = { err: d.texte || d.motif || 'catalogue illisible' }; rendre(); } }).catch(e => { B.pdf = { err: e.message }; rendre(); }); }
        return true; }
      case 'bc-mode': m.mode = v; rendre(); return true;
      case 'b-catalogue-ok': { const ids = Object.keys(m.sel).filter(k => m.sel[k]).map(Number);
        if (m.mode === 'custom' && !ids.length) { m.err = 'Choisissez au moins un produit, ou le catalogue complet.'; rendre(); return true; } occupe();
        envoyerBureau('PUT', '/' + id + '/assortment', { assortment_mode: m.mode, show_prices: !!m.f.show_prices, product_ids: m.mode === 'custom' ? ids : [] }).then(() => { relireBureau('Catalogue enregistré.'); change(); }).catch(erreurBureau); return true; }
      case 'b-offre': { const oid = a.dataset.id ? +a.dataset.id : null, o = (D.offers || []).find(x => x.id === oid) || {}, items = {};
        (o.items || []).forEach(i => { items[pKey(i)] = { on: true, r: String(Number(i.discount_amount || 0).toFixed(2)).replace('.', ',') }; });
        lireOptions().then(() => ouvrir('b-offre', vide({ name: o.name, billing_mode: o.billing_mode || 'person', status: o.status || 'draft', valid_from: String(o.valid_from || '').slice(0, 10), valid_to: String(o.valid_to || '').slice(0, 10), conditions: o.conditions, q: '' }), { oid, items, statutDepart: o.status || 'draft' })); return true; }
      case 'b-offre-ok': { const f = m.f;
        if (!String(f.name || '').trim()) { m.err = 'Donnez un nom à l’offre.'; rendre(); return true; }
        const lignes = []; let bad = false;
        Object.keys(m.items).forEach(k => { const it = m.items[k]; if (!it.on) { return; } const [pid, por] = k.split('|'), r = Number(String(it.r || '0').replace(',', '.')); if (isNaN(r) || r < 0) { bad = true; } lignes.push({ id_product: +pid, id_product_portion: por === '' ? null : +por, discount_amount: (isNaN(r) ? 0 : r).toFixed(2) }); });
        if (bad) { m.err = 'Une remise est illisible : un montant en euros par pièce.'; rendre(); return true; }
        occupe();
        // Comme le panel : l'offre (créée en brouillon), puis ses produits, puis son état si elle naît active.
        const corps = { name: f.name, billing_mode: f.billing_mode, status: f.status, valid_from: f.valid_from || null, valid_to: f.valid_to || null, conditions: f.conditions };
        const neuve = !m.oid;
        const p1 = m.oid ? envoyerBureau('PATCH', '/' + id + '/offers/' + m.oid, corps).then(() => m.oid) : envoyerBureau('POST', '/' + id + '/offers', Object.assign({}, corps, { status: 'draft' })).then(d => { const x = d.data || {}; const n2 = +(x.id || (x.offer || {}).id || 0); if (!n2) { throw new Error('TF Buddy n’a pas rendu le numéro de l’offre.'); } m.oid = n2; return n2; });
        p1.then(oid => envoyerBureau('PUT', '/' + id + '/offers/' + oid + '/products', { items: lignes }).then(() => oid))
          .then(oid => neuve && f.status === 'active' ? envoyerBureau('PATCH', '/' + id + '/offers/' + oid, { status: 'active' }) : null)
          .then(() => { relireBureau('Offre enregistrée.'); change(); })
          .catch(e => { if (m.oid && !e.corps) { e.message = 'L’offre est enregistrée, pas tous ses produits : ' + e.message; } erreurBureau(e); });
        return true; }
      case 'b-res': { const res = a.dataset.res, rid = a.dataset.id ? +a.dataset.id : null, L = { departments: D.departments, contacts: D.contacts, staff: D.staff }[res] || [], x = L.find(r => r.id === rid) || null;
        const f = Object.assign({}, RES[res].vide); if (x) { Object.keys(f).forEach(k => { if (x[k] != null) { f[k] = typeof f[k] === 'boolean' ? !(x[k] === 0 || x[k] === false) : x[k]; } }); }
        (res === 'vouchers' ? lireOptions() : Promise.resolve()).then(() => ouvrir('b-res', f, { res, rid })); return true; }
      case 'b-res-ok': { const f = Object.assign({}, m.f), R = RES[m.res];
        const vide1 = R.champs.find(([k, , o]) => o && o.requis && !String(f[k] == null ? '' : f[k]).trim());
        if (vide1 || (m.res === 'vouchers' && !f.id_voucher_code)) { m.err = vide1 ? vide1[1] + ' : attendu.' : 'Choisissez un bon.'; rendre(); return true; }
        if (f.headcount !== undefined) { f.headcount = f.headcount === '' ? null : Number(f.headcount); }
        if (m.res === 'vouchers') { f.id_voucher_code = Number(f.id_voucher_code); }
        occupe();
        envoyerBureau(m.rid ? 'PATCH' : 'POST', '/' + id + '/' + m.res + (m.rid ? '/' + m.rid : ''), f).then(() => { relireBureau(R.titre + (m.rid ? ' enregistré.' : ' ajouté.')); change(); }).catch(erreurBureau); return true; }
      case 'b-retirer': ouvrir('b-confirmer', {}, { chemin: a.dataset.chemin, texte: a.dataset.texte }); return true;
      case 'b-supprimer': { const b = B.d.data.bureaux.find(x => x.id === id) || {};
        ouvrir('b-confirmer', {}, { chemin: '/' + id, titre: 'Supprimer le bureau', bouton: 'Supprimer le bureau', fin: true, texte: 'Supprimer « ' + (b.nom || '') + ' » de TF Buddy ? Ses sites, ses offres et ses invitations partent avec lui ; ses personnes gardent leur compte client.' }); return true; }
      case 'b-confirmer-ok': occupe();
        envoyerBureau('DELETE', m.chemin, null).then(() => { if (m.fin) { st.mo = null; B.sel = null; B.det = {}; B.pdf = null; lireBureaux(); } else { relireBureau('Retiré.'); } change(); }).catch(erreurBureau); return true;
      case 'b-site-mod': { const s = (D.sites || []).find(x => x.id === +a.dataset.id); if (!s) { return true; }
        const f = vide({ name: s.name, address: s.address, postal_code: s.postal_code, city: s.city, building: s.building, floor: s.floor, access_minutes: s.access_minutes, route_id: s.route_id, notes: s.notes, country: s.country || 'BE' });
        lireOptions().then(() => ouvrir('b-site', f, { id, sid: s.id, depart: Object.assign({}, f), defaut: +s.is_default === 1, actif: !(s.active === 0 || s.active === false) })); return true; }
      case 'b-poster': ouvrir('b-poster', { offer_id: '' }); return true;
      case 'b-poster-ok': telechargerPdf('poster', { offer_id: m.f.offer_id ? +m.f.offer_id : null }); return true;
      case 'b-brochure': ouvrir('b-brochure', { catalog: true }, { offres: {} }); return true;
      case 'b-brochure-ok': { const ids = Object.keys(m.offres).filter(k => m.offres[k]).map(Number);
        if (!m.f.catalog && !ids.length) { m.err = 'Le catalogue ou au moins une offre.'; rendre(); return true; }
        telechargerPdf('brochure', { catalog: !!m.f.catalog, offer_ids: ids }); return true; }
      case 'b-cartes': { const fin = new Date(); fin.setDate(fin.getDate() + 30);
        lireOptions().then(() => ouvrir('b-cartes', { mode: 'personalized', product_id: '', valid_to: fin.toISOString().slice(0, 10) }, { rows: [{ name: '', code: codeCarte() }], cle: cleEnvoi(), signature: '' })); return true; }
      case 'bk-plus': if (m.rows.length < 60) { m.rows.push({ name: '', code: codeCarte() }); } rendre(); return true;
      case 'bk-moins': m.rows.splice(+a.dataset.i, 1); rendre(); return true;
      case 'b-cartes-ok': { const f = m.f, cards = m.rows.map(r => ({ name: f.mode === 'blank' ? '' : String(r.name || '').trim(), code: String(r.code || '').trim().toUpperCase() }));
        if (!f.product_id || !f.valid_to || cards.some(c => (f.mode === 'personalized' && !c.name) || !/^[A-Z0-9]{6}$/.test(c.code)) || new Set(cards.map(c => c.code)).size !== cards.length) {
          m.err = 'Un produit, une date, un nom sur chaque carte nominative et des codes de 6 lettres ou chiffres, tous différents.'; rendre(); return true; }
        // La même clé pour le même envoi (TF Buddy n'imprime pas deux fois le même lot) ; une nouvelle si l'envoi change.
        const corps = { mode: f.mode, product_id: +f.product_id, valid_to: f.valid_to, cards }, sig = JSON.stringify(corps);
        if (m.signature && m.signature !== sig) { m.cle = cleEnvoi(); } m.signature = sig;
        telechargerPdf('cards', Object.assign(corps, { request_key: m.cle })); return true; }
      case 'b-lot': telechargerPdf('lot', null, +a.dataset.id); return true;
    }
    return false;
  }

  /* L'assistant « Ajouter un bureau » : les sept étapes du panel (offices-onboarding.js), envoyées d'un coup (POST /onboard). */
  /** La société de l'assistant choisie : par son id (une société qu'on vient d'ajouter), sinon par le nom pré-rempli d'une
   *  demande hors zone (accents, casse et ponctuation ignorés) ; sa TVA suit. Rien ne change si l'on a déjà choisi. Une
   *  société qu'on vient d'ajouter et que TF Buddy ne liste pas encore y est ajoutée (`neuve` : {name, tax_number}). */
  function choisirSociete(w, id, neuve) {
    const norme = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
    w.opt = w.opt || {}; w.opt.companies = w.opt.companies || [];
    const L = w.opt.companies, nom = norme(w.societe);
    let c = id ? L.find(x => String(x.id) === String(id)) : (!w.f.id_company_client && nom ? L.find(x => norme(x.name || x.company_name) === nom) : null);
    if (!c && id && neuve) { c = { id: Number(id), name: neuve.name, tax_number: neuve.tax_number }; L.push(c); }
    if (!c) { return; }
    w.f.id_company_client = String(c.id);
    if (c.tax_number) { w.f.tax_number = c.tax_number; }
  }
  // Le résumé au responsable part seulement si on le coche, comme au panel (offices-onboarding.js:39) et comme la
  // validation d'un bureau en développement (bureaux_dev.php) : audit fonctionnel du 04/12/2026, Clients 9.
  function nouvelAssistant(opt) {
    const cle = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'pcl-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    return { etape: 0, cle, opt: opt || {}, err: null, busy: false, ok: null,
      f: { id_company_client: '', name: '', tax_number: '', segment: '', payment_terms: 'Comptant', credit_limit: '', contact_name: '', contact_function: '', contact_email: '', contact_phone: '',
        delivery_window_start: '', delivery_window_end: '', delivery_validation: '', webshop_discount_percent: '', free_shipping_terms: '', show_prices: true, billing_mode: 'person',
        send_summary: false, send_membership: false, dep_nom: '', dep_n: '', st_nom: '', st_mail: '', csv: '', voucher: '', site_existant: '' },
      sites: [{ name: '', address: '', postal_code: '', city: '', building: '', floor: '', country: 'BE', route_id: '', access_minutes: '', notes: '', delivery_site_id: null }],
      jours: [1, 2, 3, 4, 5], deps: [], staff: [], vouchers: [] };
  }
  function vueAssistant() {
    const w = st.b.w, f = w.f, o = w.opt, E = w.etape;
    const src = { src: f };
    let corps = '';
    if (E === 0) {
      corps = `<div class="pcl-form2">${champ('id_company_client', 'Société (client B2B du magasin)', { src: f, requis: true, plein: true, choix: [['', 'Choisir…'], ...(o.companies || []).map(c => [c.id, [c.name || c.company_name, c.tax_number].filter(Boolean).join(' · ')])] })}
        <div class="plein pcl-w-societe"><span class="pcl-aide">La société est une entreprise B2B du magasin. Pas encore dans la liste ?</span><button type="button" class="btn btn--sm" data-act="w-societe">${SVG(ICO.plus)}Ajouter la société</button></div>
        ${champ('name', 'Nom du bureau', { src: f, requis: true })}${champ('tax_number', 'TVA', { src: f, requis: true, aide: 'BE0123456789' })}
        ${champ('segment', 'Segment', { src: f, choix: [['', '—'], ['horeca', 'Horeca'], ['retail', 'Commerce'], ['corporate', 'Entreprise'], ['event', 'Événement']] })}${champ('payment_terms', 'Paiement', { src: f, choix: [['Comptant', 'Comptant'], ['Différé', 'Différé']] })}
        ${champ('credit_limit', 'Limite de crédit (€)', { src: f, type: 'number' })}
        <div class="pcl-champ plein"><span>Logo de la société (facultatif, PNG, JPEG ou WebP)</span><div class="pcl-logo">${w.logo ? `<img src="${esc(w.logo)}" alt="Logo"><button type="button" class="linklike" data-act="w-logo-retirer">retirer</button>` : ''}<input type="file" accept="image/png,image/jpeg,image/webp" data-logo="1"></div>${w.logoErr ? `<span class="error">${esc(w.logoErr)}</span>` : ''}</div></div>
`;
    } else if (E === 1) {
      corps = `<div class="pcl-form2">${champ('contact_name', 'Responsable', { src: f, requis: true })}${champ('contact_function', 'Fonction', { src: f, aide: 'Office manager' })}${champ('contact_email', 'E-mail', { src: f, requis: true, type: 'email' })}${champ('contact_phone', 'Téléphone', { src: f, type: 'tel' })}</div>`;
    } else if (E === 2) {
      const R = [['', 'Aucune tournée'], ...(o.routes || []).map(r => [r.id, r.name + (r.start_time ? ' (' + String(r.start_time).slice(0, 5) + ')' : '')])];
      corps = `<div class="pcl-pad"><div class="pcl-h">Où livrer ?</div>${(o.delivery_sites || []).length ? `<div class="pcl-ligne-in">${champ('site_existant', 'Un point de livraison existant', { src: f, choix: [['', 'Choisir…'], ...(o.delivery_sites || []).map(s => [s.id, [s.name, s.address].filter(Boolean).join(' · ')])] })}<button type="button" class="btn btn--sm" data-act="w-site-existant">Ajouter</button></div>` : ''}</div>
        ${w.sites.map((s, i) => `<div class="pcl-site"><div class="pcl-h">Site ${i + 1}${s.delivery_site_id ? ' · point existant' : ''}${i ? ` <button type="button" class="linklike" data-act="w-site-retirer" data-i="${i}">retirer</button>` : ''}</div><div class="pcl-form2">
          ${champ('name', 'Nom du site', { src: s, ou: 's' + i })}${champ('country', 'Pays', { src: s, ou: 's' + i, choix: [['BE', 'Belgique'], ['PL', 'Pologne'], ['FR', 'France'], ['NL', 'Pays-Bas'], ['LU', 'Luxembourg']] })}
          ${champ('address', 'Adresse', { src: s, ou: 's' + i, requis: true, plein: true, aide: 'Commencez à taper : TF Buddy propose les adresses' })}${geoBloc('s' + i, s)}${champ('postal_code', 'Code postal', { src: s, ou: 's' + i })}${champ('city', 'Ville', { src: s, ou: 's' + i, liste: 'pcl-villes-s' + i })}${villes('s' + i)}
          ${champ('building', 'Bâtiment', { src: s, ou: 's' + i })}${champ('floor', 'Étage', { src: s, ou: 's' + i })}${champ('access_minutes', 'Temps d’accès sur place (min)', { src: s, ou: 's' + i, type: 'number' })}${champ('route_id', 'Livré par', { src: s, ou: 's' + i, choix: R })}
          <span></span><div class="pcl-t-bt"><button type="button" class="btn btn--sm" data-act="t-ouvrir" data-i="${i}">${SVG(ICO.plus)}Créer une tournée</button></div></div></div>`).join('')}
        <div class="pcl-pad"><button type="button" class="btn btn--sm" data-act="w-site-plus">${SVG(ICO.plus)}Un autre site</button></div>
        <div class="pcl-form2">${champ('delivery_window_start', 'Créneau : de', { src: f, type: 'time' })}${champ('delivery_window_end', 'à', { src: f, type: 'time' })}${champ('delivery_validation', 'Validation de la remise', { src: f, choix: [['', '—'], ['qr', 'QR'], ['signature', 'Signature'], ['dropoff', 'Dépôt']] })}
          <label class="pcl-champ plein">Jours desservis<span class="pcl-jours">${JOURS.map(([n, l]) => `<button type="button" class="${w.jours.includes(n) ? 'is-on' : ''}" data-act="w-jour" data-v="${n}">${l}</button>`).join('')}</span></label></div>`;
    } else if (E === 3) {
      const pre = o.department_presets || [];
      corps = `<div class="pcl-pad">${pre.length ? `<div class="pcl-h">Départements courants</div><div class="pcl-chips">${pre.map(n => { const nom = typeof n === 'string' ? n : (n.name || ''); return `<button type="button" class="${w.deps.some(d => d.name === nom) ? 'is-on' : ''}" data-act="w-dep-pre" data-v="${esc(nom)}">${esc(nom)}</button>`; }).join('')}</div>` : ''}</div>
        <div class="pcl-form2">${champ('dep_nom', 'Département', src)}${champ('dep_n', 'Personnes', { src: f, type: 'number' })}</div><div class="pcl-pad"><button type="button" class="btn btn--sm" data-act="w-dep">${SVG(ICO.plus)}Ajouter</button>
        ${w.deps.length ? `<div class="pcl-chips" style="margin-top:10px">${w.deps.map((d, i) => `<span class="pcl-chip">${esc(d.name)}${d.headcount != null ? ' · ' + d.headcount : ''} <button type="button" class="linklike" data-act="w-dep-retirer" data-i="${i}" aria-label="Retirer">×</button></span>`).join('')}</div>` : '<div class="pcl-aide">Facultatif.</div>'}</div>`;
    } else if (E === 4) {
      corps = `<div class="pcl-form2">${champ('webshop_discount_percent', 'Remise webshop (%)', { src: f, type: 'number' })}${champ('free_shipping_terms', 'Livraison offerte', { src: f, aide: 'dès 60 €' })}${champ('show_prices', 'Prix affichés aux personnes', { src: f, type: 'case', plein: true })}
        ${(o.vouchers || []).length ? `<div class="pcl-ligne-in plein">${champ('voucher', 'Bon à rattacher', { src: f, choix: [['', 'Choisir…'], ...(o.vouchers || []).map(v => [v.id, [v.code, v.name].filter(Boolean).join(' · ')])] })}<button type="button" class="btn btn--sm" data-act="w-bon">Ajouter</button></div>` : ''}</div>
        ${w.vouchers.length ? `<div class="pcl-pad pcl-chips">${w.vouchers.map((id, i) => { const v = (o.vouchers || []).find(x => +x.id === id) || {}; return `<span class="pcl-chip">${esc(v.code || 'bon ' + id)} <button type="button" class="linklike" data-act="w-bon-retirer" data-i="${i}">×</button></span>`; }).join('')}</div>` : ''}`;
    } else if (E === 5) {
      corps = `<div class="pcl-form2">${champ('st_nom', 'Nom', src)}${champ('st_mail', 'E-mail', { src: f, type: 'email' })}</div><div class="pcl-pad"><button type="button" class="btn btn--sm" data-act="w-pers">${SVG(ICO.plus)}Ajouter</button></div>
        <div class="pcl-form2">${champ('csv', 'Ou collez une liste « nom;email », une personne par ligne', { src: f, type: 'zone', plein: true, aide: 'Marie Dupont;marie.dupont@societe.be' })}</div><div class="pcl-pad"><button type="button" class="btn btn--sm" data-act="w-csv">Lire la liste</button>
        ${w.staff.length ? `<table class="pcl-mini" style="margin-top:10px"><tbody>${w.staff.map((p, i) => `<tr><td>${esc(p.name)}</td><td>${esc(p.email)}</td><td class="num"><button type="button" class="linklike" data-act="w-pers-retirer" data-i="${i}">retirer</button></td></tr>`).join('')}</tbody></table>` : '<div class="pcl-aide">Facultatif : les personnes peuvent aussi s’inscrire par le lien d’invitation.</div>'}</div>`;
    } else {
      corps = `<div class="pcl-form2">${champ('billing_mode', 'Facturation', { src: f, choix: [['person', 'Chaque personne paie'], ['company', 'Facturé à la société']] })}<span></span>
        ${champ('send_summary', 'Envoyer le résumé au responsable', { src: f, type: 'case', plein: true })}${champ('send_membership', 'Envoyer l’invitation aux personnes', { src: f, type: 'case', plein: true })}</div>
        <div class="pcl-pad pcl-aide">Tout part d’un coup vers TF Buddy (une clé de requête évite le double envoi si l’on clique deux fois).</div>`;
    }
    const resume = resumeAssistant();
    // L'assistant dans le même tiroir large que la fiche d'un bureau (26/11/2026) ; un clic à côté ne le ferme pas (la saisie se perdrait).
    return `<div class="pcl-tir-voile"></div>
      <aside class="pcl-tir pcl-tir-ass${entree()}" role="dialog" aria-modal="true" aria-label="Ajouter un bureau">
        <div class="pcl-tir-tete"><div><div class="pcl-tir-nom">Ajouter un bureau${f.name ? ' · ' + esc(f.name) : ''}</div><div class="pcl-fmeta">Étape ${E + 1} sur 7 · ce qui est saisi se garde si l’on revient en arrière</div></div>
          <button type="button" class="btn btn--sm btn--icon" data-act="w-fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>
        <div class="pcl-stepper">${ETAPES.map((x, i) => `<button type="button" class="${i < E ? 'fait' : i === E ? 'on' : ''}" data-act="w-aller" data-v="${i}"${i > E ? ' disabled' : ''}><i></i>${i + 1} · ${x}</button>`).join('')}</div>
        <div class="pcl-tir-corps"><div class="pcl-ass-grille"><div class="pcl-ass-form">${corps}${w.err ? `<p class="error pcl-pad">${esc(w.err)}</p>` : ''}${w.ok ? `<p class="pcl-ok pcl-pad">${esc(w.ok)}</p>` : ''}</div>${resume}</div></div>
        <div class="pcl-tir-pied"><button type="button" class="btn btn--ghost" data-act="${E ? 'w-retour' : 'w-fermer'}">${E ? 'Retour' : 'Annuler'}</button><span class="pcl-aide" style="flex:1;text-align:center">${['La société, le nom du bureau, la TVA', 'Le responsable et son e-mail', 'Au moins un site avec une adresse, pour pouvoir livrer', 'Les départements, facultatifs', 'Les conditions du webshop', 'Les personnes, facultatives', 'Relisez, puis créez'][E]}</span>
          <button type="button" class="btn btn--primary${w.busy ? ' is-busy' : ''}" data-act="${E === 6 ? 'w-creer' : 'w-suivant'}"${w.busy ? ' disabled' : ''}>${E === 6 ? 'Créer le bureau' : 'Suivant · ' + ETAPES[E + 1]}</button></div>
      </aside>`;
  }
  /** « Ce que l’on crée » : la chaîne société › bureau › site › tournée, refaite à chaque saisie (saisie()). */
  function resumeAssistant() {
    const w = st.b.w, f = w.f, o = w.opt, soc = (o.companies || []).find(c => String(c.id) === String(f.id_company_client));
    return `<aside class="card pcl-fiche" id="pcl-ass-resume"><div class="pcl-ft"><div class="pcl-fnom">Ce que l’on crée</div><div class="pcl-fmeta">mis à jour à chaque étape</div></div>
      <div class="pcl-bloc"><h4>La chaîne</h4><div class="pcl-chaine"><span>${esc(soc ? (soc.name || soc.company_name) : 'Société ?')}</span><i>›</i><span>Bureau · ${esc(f.name || '?')}</span><i>›</i><span>${esc(w.sites[0].name || w.sites[0].address || 'Site ?')}</span>${(() => { const r = (o.routes || []).find(x => String(x.id) === String(w.sites[0].route_id)); return r ? `<i>›</i><span>${SVG(ICO.camion)} ${esc(r.name)}</span>` : ''; })()}</div></div>
      <div class="pcl-bloc"><h4>Société</h4>${ligneF('TVA', esc(f.tax_number))}${ligneF('Paiement', esc(f.payment_terms))}${f.credit_limit ? ligneF('Crédit', fE0(f.credit_limit)) : ''}</div>
      <div class="pcl-bloc"><h4>Contact</h4>${ligneF('Responsable', esc(f.contact_name))}${ligneF('E-mail', f.contact_email ? 'renseigné' : '')}</div>
      <div class="pcl-bloc"><h4>Ensuite</h4>${ligneF('Sites', nf(w.sites.filter(s => s.address).length))}${ligneF('Départements', nf(w.deps.length))}${ligneF('Personnes', nf(w.staff.length))}${ligneF('Jours', w.jours.map(n => ['lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim'][n - 1]).join(', '))}</div></aside>`;
  }
  function assistantValide(w) {
    const f = w.f;
    if (w.etape === 0 && (!f.id_company_client || !f.name.trim() || !/^[A-Za-z]{2}[0-9A-Za-z]{6,14}$/.test(f.tax_number.replace(/[\s.\-]/g, '')))) { return 'Choisissez la société, nommez le bureau et donnez une TVA (BE0123456789).'; }
    if (w.etape === 1 && (!f.contact_name.trim() || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.contact_email.trim()))) { return 'Le responsable et un e-mail valide sont attendus.'; }
    if (w.etape === 2) {
      if (!w.sites.some(s => s.address.trim())) { return 'Au moins un site avec une adresse, pour pouvoir livrer.'; }
      if ((f.delivery_window_start || f.delivery_window_end) && !(f.delivery_window_start && f.delivery_window_end && f.delivery_window_start < f.delivery_window_end)) { return 'Le créneau : une heure de début avant l’heure de fin.'; }
    }
    return null;
  }
  function creerBureau() {
    const w = st.b.w, f = w.f, num = v => v === '' || v == null ? null : Number(v);
    const office = { id_company_client: Number(f.id_company_client), name: f.name.trim(), tax_number: f.tax_number.replace(/[\s.\-]/g, '').toUpperCase(), status: 'active', segment: f.segment || null,
      payment_terms: f.payment_terms || null, credit_limit: f.credit_limit === '' ? null : f.credit_limit, billing_mode: f.billing_mode, show_prices: !!f.show_prices,
      webshop_discount_percent: f.webshop_discount_percent === '' ? null : f.webshop_discount_percent, free_shipping_terms: f.free_shipping_terms || null, logo_data_url: w.logo || null,
      delivery_window_start: f.delivery_window_start || null, delivery_window_end: f.delivery_window_end || null, delivery_validation: f.delivery_validation || null, delivery_days: w.jours.slice().sort() };
    const sites = w.sites.filter(s => s.address.trim()).map((s, i) => ({ name: s.name.trim() || office.name, address: s.address.trim(), postal_code: s.postal_code.trim(), city: s.city.trim(), building: s.building.trim(),
      floor: s.floor.trim(), country: s.country, notes: s.notes, route_id: num(s.route_id), access_minutes: num(s.access_minutes), delivery_site_id: s.delivery_site_id, is_default: i === 0, active: true,
      ...(s.place_id ? { place_id: s.place_id, street: s.street, street_number: s.street_number, latitude: s.latitude, longitude: s.longitude } : {}) }));
    const corps = { office, contact: { name: f.contact_name.trim(), email: f.contact_email.trim(), phone: f.contact_phone.trim(), function: f.contact_function.trim(), role: 'contact' },
      sites, departments: w.deps, staff: w.staff, voucher_ids: w.vouchers, request_key: w.cle, send_summary: !!f.send_summary, send_membership: !!f.send_membership, locale: 'fr' };
    w.busy = true; w.err = null; rendre();
    const hz = w.horsZone, hzT = w.horsZoneTfb;
    envoyer('/dashboard/clients/bureaux', { methode: 'POST', chemin: '/onboard', corps }).then(d => {
      const id = Number((d.data && (d.data.office && d.data.office.id || d.data.id)) || 0);
      st.b.w = null; st.b.d = null; st.b.sel = id || null; st.b.ong = 'livraison'; st.b.det = {};
      // Créé depuis une demande hors zone : elle passe « reprise », avec le bureau (bureaux_dev.php, …/reprendre).
      // Et l'original de TF Buddy clôturé (doublon 2 : un seul statut, celui de TF Buddy).
      const reprise = (hz || hzT) && id ? Promise.all([hz ? envoyer('/dashboard/bureaux-dev/reprendre', { id: hz, office_id: id }) : null, hzT ? envoyer('/dashboard/bureaux-dev/hors-zone/statut', { id: hzT, statut: 'closed' }) : null])
        .then(() => { st.b.hzMsg = { texte: 'Bureau créé : la demande hors zone est reprise' + (hzT ? ' et clôturée dans TF Buddy.' : '.') }; return lireDev(); })
        .catch(e => { st.b.hzMsg = { err: 'Le bureau est créé, mais la demande hors zone reste ouverte : ' + e.message }; return lireDev(); }) : null;
      change();
      return Promise.all([lireBureaux(), reprise]);
    }).catch(e => { w.busy = false; w.err = e.message; rendre(); });
  }

  /* ── « Créer une tournée » (03/12/2026, maquette panel/docs/maquettes/bureau-creer-tournee/) ───────────────────
   * Depuis « Livré par » de l'assistant « Ajouter un bureau » : quatre étapes par-dessus l'assistant (sa saisie reste
   * derrière), tous les réglages d'une tournée de TF Buddy ; créée, elle s'ajoute à « Livré par » et y est choisie.
   * Seul (03/12/2026, Livraison › Tournées › « Nouvelle tournée ») : `m.assistant` est null, `m.seul` = {points, apres} —
   * les arrêts se choisissent parmi les sites sans tournée active, et `apres(d)` reçoit la tournée créée. */
  const T_ETAPES = ['La tournée', 'Jours et horaires', 'Zone et coûts', 'Itinéraire'];
  const T_AIDES = ['Le nom et l’heure de départ', 'Au moins un jour où la tournée roule', 'Facultatif', 'Rien n’est envoyé avant « Créer la tournée »'];
  const T_COULEURS = ['#8d1d2c', '#c8692b', '#e0a526', '#3f7d4e', '#2f6690', '#6b4c9a'];
  const T_JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
  const T_AVANT = [['0', '0 (le jour même)'], ['1', '1 (la veille)'], ['2', '2'], ['3', '3']];
  const T_FERMETURES = [['holiday', 'Jour férié'], ['driver', 'Livreur absent'], ['maintenance', 'Entretien'], ['other', 'Autre']];
  const heureOk = v => /^([01]\d|2[0-3]):[0-5]\d$/.test(String(v || ''));
  /** Les codes postaux d'une saisie (« 6040 Jumet, 6041 Gosselies » → « 6040, 6041 ») : ce que reçoit TF Buddy. */
  // Les codes postaux, découpés comme au panel TF Buddy (`/[,;\s]+/`) : chaque code qui porte un chiffre, une fois ; un code
  // d'un autre format n'est plus écarté (04/12/2026, audit A, erreur 4 ; le même que pclCodesPostaux).
  const codesDe = t => Array.from(new Set(String(t || '').split(/[,;\s]+/).filter(c => c && /\d/.test(c) && c.length <= 20))).join(', ');
  function ouvrirTournee(i, seul) {
    const w = seul ? null : st.b.w, f = w ? w.f : {}, H = {}, jours = w ? w.jours : [1, 2, 3, 4, 5];
    // `plus` : les créneaux suivants du jour (04/12/2026, lot 4 : jusqu'à six par jour, comme Livraison › Modifier).
    JOURS.forEach(([n]) => { H[n] = { on: jours.includes(n), de: f.delivery_window_start || '', a: f.delivery_window_end || '', lim: f.delivery_window_start ? '16:00' : '', avant: '1', cap: '', plus: [] }; });
    const s = w ? w.sites[i] || {} : {};
    ouvrir('t-tournee', { name: '', short_name: '', start_time: '', color: T_COULEURS[4], vehicle: '', driver: '', depot_address: seul && seul.depot || '', return_to_depot: true, active: true,
      postcodes: s.postal_code ? s.postal_code + (s.city ? ' ' + s.city : '') : '', max_orders: '', max_offices: '', base_cost: '', cost_per_km: '', optimiser: false, point: '' },
      { assistant: w, seul: seul || null, site: i, etape: 1, jours: H, fermetures: [], arrets: [], apercu: null, cp: null, entre: true });
    // L'adresse de départ des tournées du magasin (le dépôt de TF Buddy), pour pré-remplir.
    const m = st.mo;
    if (!m.f.depot_address) { lire('/dashboard/clients/tournees/depart').then(d => { if (st.mo === m && d.ok && d.depot && !m.f.depot_address) { m.f.depot_address = d.depot; rendre(); } }).catch(() => null); }
  }
  /** Les points qu'on peut ajouter à la tournée : ceux de l'assistant (`delivery_sites`), ou ceux que Livraison passe. */
  const tPoints = m => m.assistant ? (m.assistant.opt.delivery_sites || []) : (m.seul && m.seul.points) || [];
  const tJoursOn = m => JOURS.map(([n]) => n).filter(n => m.jours[n].on);
  /** Les créneaux d'un jour : le premier, puis les suivants. */
  const tCreneaux = H => [H].concat(H.plus || []);
  const tRoute = m => { const f = m.f; return { name: f.name, short_name: f.short_name, start_time: f.start_time, weekdays: tJoursOn(m), color: f.color, vehicle: f.vehicle, driver: f.driver,
    depot_address: f.depot_address, return_to_depot: !!f.return_to_depot, active: !!f.active, postcodes: codesDe(f.postcodes), max_orders: f.max_orders, max_offices: f.max_offices,
    base_cost: f.base_cost, cost_per_km: f.cost_per_km, site_ids: m.arrets.map(p => p.id) }; };
  /** Ce qui manque pour passer l'étape (le serveur revérifie tout) ; null si l'étape est bonne. */
  function tValide(m) {
    const f = m.f;
    if (m.etape === 1) {
      if (!String(f.name || '').trim()) { return 'Le nom de la tournée est attendu.'; }
      if (!heureOk(f.start_time)) { return 'L’heure de départ du magasin est attendue (11:15).'; }
    }
    if (m.etape === 2) {
      const on = tJoursOn(m);
      if (!on.length) { return 'Cochez au moins un jour où la tournée roule.'; }
      for (const n of on) {
        const C = tCreneaux(m.jours[n]).filter(H => H.de || H.a || H.lim);
        for (const H of C) {
          if (!heureOk(H.de) || !heureOk(H.a) || !heureOk(H.lim)) { return T_JOURS[n - 1] + ' : le créneau (de, à) et l’heure limite de commande, ou rien.'; }
          if (H.de >= H.a) { return T_JOURS[n - 1] + ' : le début du créneau doit précéder sa fin.'; }
        }
        const tri = C.slice().sort((x, y) => x.de < y.de ? -1 : 1);
        for (let i = 1; i < tri.length; i++) { if (tri[i].de < tri[i - 1].a) { return T_JOURS[n - 1] + ' : deux créneaux se chevauchent (' + tri[i - 1].de + '–' + tri[i - 1].a + ' et ' + tri[i].de + '–' + tri[i].a + ').'; } }
      }
      if (m.fermetures.some(x => !x.date)) { return 'Une fermeture sans date : donnez-la, ou retirez la ligne.'; }
    }
    if (m.etape === 3) {
      for (const [k, l] of [['max_orders', 'le nombre de commandes'], ['max_offices', 'le nombre de bureaux']]) { const v = String(f[k] || '').trim(); if (v && !(/^\d+$/.test(v) && +v >= 1)) { return 'Un nombre entier, 1 ou plus, pour ' + l + '.'; } }
      for (const [k, l] of [['base_cost', 'le coût fixe'], ['cost_per_km', 'le coût au km']]) { const v = String(f[k] || '').trim().replace(',', '.'); if (v && !(/^\d+(\.\d+)?$/.test(v))) { return 'Un montant en euros pour ' + l + ' (5,00).'; } }
    }
    return null;
  }
  /** Les arrêts de l'aperçu : le site du bureau en cours (pas encore dans TF Buddy, par son adresse), puis les points ajoutés. */
  function tArrets(m) {
    if (!m.assistant) { return m.arrets.map(p => ({ id: p.id, name: p.name, address: p.address })); }
    const w = m.assistant, s = w.sites[m.site] || {}, L = [];
    if (s.delivery_site_id) { L.push({ id: s.delivery_site_id, name: s.name, address: s.address }); }
    else if (String(s.address || '').trim()) { L.push({ name: String(s.name || '').trim() || w.f.name, address: s.address.trim(), postal_code: s.postal_code, city: s.city, place_id: s.place_id || '', latitude: s.latitude, longitude: s.longitude, access_minutes: s.access_minutes }); }
    return L.concat(m.arrets.map(p => ({ id: p.id, name: p.name, address: p.address })));
  }
  /** L'ordre optimisé d'un aperçu (04/12/2026, audit A, erreur 5) : ses chiffres sont ceux de l'ordre proposé ; la tournée se
   *  crée dans l'ordre de la liste tant qu'il n'est pas appliqué. Sous un bureau en cours, son site rejoint la tournée à la
   *  création du bureau : l'ordre se règle ensuite dans Livraison › Tournées. */
  function tOrdreBloc(m, A) {
    if (!A.optimise) { return ''; }
    const O = Array.isArray(A.ordre) ? A.ordre : null, id = O && O.every((x, i) => x === i);
    if (m.assistant || !O) { return `<p class="pcl-aide">Ces chiffres sont ceux de l’ordre proposé par TF Buddy ; ${m.assistant ? 'l’ordre des arrêts se règle ensuite dans Livraison › Tournées' : 'la tournée est créée dans l’ordre de la liste'}.</p>`; }
    if (id) { return '<p class="pcl-aide">L’ordre de la liste est déjà le plus court selon TF Buddy.</p>'; }
    return `<p class="pcl-aide">Ordre proposé : ${O.map((x, i) => esc((i + 1) + '. ' + ((m.arrets[x] || {}).name || 'arrêt ' + (x + 1)))).join(' · ')}. Les chiffres ci-dessus sont les siens ; la tournée est créée dans l’ordre de la liste tant que vous ne l’appliquez pas.
      <button type="button" class="linklike" data-act="t-ordre">Appliquer cet ordre</button></p>`;
  }
  function tApercu() {
    const m = st.mo; if (!m || m.type !== 't-tournee') { return; }
    const arrets = tArrets(m);
    if (!arrets.length) { m.apercu = { err: m.assistant ? 'Donnez l’adresse du site du bureau (étape Sites) pour calculer l’itinéraire.' : 'Ajoutez un site de livraison pour calculer l’itinéraire ; la tournée peut aussi être créée sans arrêt.' }; rendre(); return; }
    const n = m.apercuN = (m.apercuN || 0) + 1;
    m.apercu = { lecture: true }; rendre();
    envoyer('/dashboard/clients/tournees/apercu', { tournee: tRoute(m), arrets, optimiser: !!m.f.optimiser })
      .then(d => { if (m.apercuN === n) { m.apercu = d.ok ? Object.assign({ ok: true }, d.apercu) : { err: 'L’itinéraire ne se calcule pas : ' + (d.motif || 'TF Buddy ne répond pas') + '. La tournée peut être créée quand même.' }; } })
      .catch(e => { if (m.apercuN === n) { m.apercu = { err: e.message }; } }).finally(() => { if (st.mo === m) { rendre(); } });
  }
  let tCp2 = null;
  function tCodes(txt) {
    const m = st.mo; clearTimeout(tCp2);
    const q = String(txt || '').split(',').pop().trim();
    if (q.length < 2) { m.cp = null; tCodesMaj(); return; }
    tCp2 = setTimeout(() => { lire('/dashboard/clients/tournees/codes', { q }).then(d => { if (st.mo === m) { m.cp = d.ok ? d.codes : []; tCodesMaj(); } }).catch(() => null); }, 300);
  }
  function tCodesBloc(m) {
    const pris = codesDe(m.f.postcodes).split(', ');
    return `<div class="pcl-geo plein" id="pcl-t-cp">${(m.cp || []).filter(x => x.cp && !pris.includes(x.cp)).map(x => `<button type="button" data-act="t-cp" data-v="${esc(x.cp + (x.ville ? ' ' + x.ville : ''))}">${esc(x.cp)} ${esc(x.ville)}</button>`).join('')}</div>`;
  }
  function tCodesMaj() { const el = st.el.querySelector('#pcl-t-cp'); if (el && st.mo && st.mo.type === 't-tournee') { el.outerHTML = tCodesBloc(st.mo); } }
  const hPlus = (h, min) => { if (!heureOk(h) || min == null) { return null; } const t = (+h.slice(0, 2)) * 60 + (+h.slice(3)) + Math.round(min); return String(Math.floor(t / 60) % 24).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0'); };
  function fenTournee(m) {
    const f = m.f, E = m.etape, w = m.assistant, s = w ? w.sites[m.site] || {} : {};
    const pas = `<div class="pcl-stepper pcl-st4">${T_ETAPES.map((x, i) => `<button type="button" class="${i + 1 < E ? 'fait' : i + 1 === E ? 'on' : ''}" data-act="t-aller" data-v="${i + 1}"${i + 1 > E ? ' disabled' : ''}><i></i>${i + 1} · ${x}</button>`).join('')}</div>`;
    let corps = '';
    if (E === 1) {
      corps = `<div class="pcl-form2">${champ('name', 'Nom de la tournée', { requis: true, aide: 'Midi · Jumet – Gosselies' })}${champ('short_name', 'Nom court', { aide: 'sur la feuille de route' })}
        ${champ('start_time', 'Départ du magasin', { requis: true, type: 'time' })}
        <div class="pcl-champ"><span>Couleur</span><span class="pcl-coul">${T_COULEURS.map(c => `<button type="button" class="${f.color === c ? 'is-on' : ''}" style="background:${c}" data-act="t-couleur" data-v="${c}" aria-label="Couleur ${c}"></button>`).join('')}</span></div>
        ${champ('vehicle', 'Véhicule', { aide: 'Camionnette 1' })}${champ('driver', 'Livreur', { aide: 'Prénom' })}
        ${champ('depot_address', 'Adresse de départ', { plein: true, aide: 'L’adresse du magasin' })}<span class="pcl-aide plein" style="margin-top:-6px">Le magasin, sauf si la tournée part d’un autre dépôt.</span>
        ${champ('return_to_depot', 'Retour au magasin en fin de tournée', { type: 'case', plein: true })}${champ('active', 'Active : proposée aux clients du webshop', { type: 'case', plein: true })}</div>`;
    } else if (E === 2) {
      // Plusieurs créneaux par jour (04/12/2026, lot 4, audit A : la seconde fenêtre horaire de l'assistant) : « + créneau »
      // ajoute une ligne sous le jour, six au plus ; TF Buddy refuse deux créneaux qui se chevauchent, l'écran le dit avant.
      const cel = (n, j, H, off) => { const id = `pcl-t-${n}${j ? '-' + j : ''}`, d = `data-tj="${n}"${j ? ` data-hi="${j}"` : ''}`;
        return `<td><input type="time" id="${id}-de" ${d} data-k="de" value="${esc(H.de)}"${off} aria-label="Début du créneau"></td><td><input type="time" id="${id}-a" ${d} data-k="a" value="${esc(H.a)}"${off} aria-label="Fin du créneau"></td>
          <td><input type="time" id="${id}-lim" ${d} data-k="lim" value="${esc(H.lim)}"${off} aria-label="Commander avant"></td>
          <td><select id="${id}-avant" ${d} data-k="avant"${off} aria-label="Jours avant">${T_AVANT.map(([v, l]) => `<option value="${v}"${String(H.avant) === v ? ' selected' : ''}>${l}</option>`).join('')}</select></td>
          <td><input type="number" min="1" id="${id}-cap" ${d} data-k="cap" value="${esc(H.cap)}" placeholder="—"${off} aria-label="Commandes max."></td>`; };
      const lig = JOURS.map(([n], i) => { const H = m.jours[n], off = H.on ? '' : ' disabled', P = H.plus || [];
        const plus = H.on && P.length < 5 ? `<button type="button" class="linklike" data-act="t-creneau-plus" data-v="${n}" title="Ajouter un créneau ce jour-là" aria-label="Ajouter un créneau ce jour-là">+ un</button>` : '';
        return `<tr class="${H.on ? '' : 'is-off'}"><td>${T_JOURS[i]}</td><td><input type="checkbox" id="pcl-t-${n}-on" data-tj="${n}" data-k="on"${H.on ? ' checked' : ''} aria-label="${T_JOURS[i]} : la tournée roule"></td>
          ${cel(n, 0, H, off)}<td>${plus}</td></tr>`
          + P.map((X, j) => `<tr class="${H.on ? '' : 'is-off'}"><td></td><td></td>${cel(n, j + 1, X, off)}<td><button type="button" class="linklike" data-act="t-creneau-moins" data-v="${n}|${j}">retirer</button></td></tr>`).join(''); }).join('');
      const ferm = m.fermetures.map((x, i) => `<div class="pcl-t-ferm"><input type="date" id="pcl-tf-${i}-date" data-tf="${i}" data-k="date" value="${esc(x.date)}" aria-label="Date">
          <select id="pcl-tf-${i}-kind" data-tf="${i}" data-k="kind" aria-label="Raison">${T_FERMETURES.map(([v, l]) => `<option value="${v}"${x.kind === v ? ' selected' : ''}>${l}</option>`).join('')}</select>
          <input type="text" id="pcl-tf-${i}-reason" data-tf="${i}" data-k="reason" value="${esc(x.reason)}" maxlength="500" placeholder="Précision (facultatif)" aria-label="Précision">
          <button type="button" class="btn btn--sm btn--icon" data-act="t-ferm-retirer" data-i="${i}" aria-label="Retirer">${SVG(ICO.x)}</button></div>`).join('');
      const on1 = tJoursOn(m)[0];
      corps = `<div class="table-scroll"><table class="pcl-thor"><thead><tr><th>Jour</th><th>Roule</th><th>Créneau : de</th><th>à</th><th>Commander avant</th><th>Jours avant</th><th>Commandes max.</th><th></th></tr></thead><tbody>${lig}</tbody></table></div>
        <p class="pcl-aide" style="margin:8px 0 14px">${on1 ? `<button type="button" class="linklike" data-act="t-recopier">Recopier ${T_JOURS[on1 - 1].toLowerCase()} sur les jours cochés</button> · ` : ''}au départ, les jours du bureau ; un jour sans heure reste sans horaire.</p>
        <div class="pcl-h">Fermetures</div>${ferm || '<p class="pcl-aide" style="margin:0 0 8px">Aucune. Un jour férié, un livreur absent, un entretien : la tournée ne roule pas ce jour-là.</p>'}
        <button type="button" class="btn btn--sm pcl-t-plus" data-act="t-ferm-plus">${SVG(ICO.plus)}Ajouter une date</button>`;
    } else if (E === 3) {
      corps = `<div class="pcl-form2">${champ('postcodes', 'Codes postaux desservis', { plein: true, aide: 'Tapez un code ou une ville : TF Buddy propose les codes belges' })}${tCodesBloc(m)}
        ${champ('max_orders', 'Commandes au plus, par tournée', { type: 'number' })}${champ('max_offices', 'Bureaux au plus', { type: 'number' })}
        ${champ('base_cost', 'Coût fixe (€)', { aide: '5,00' })}${champ('cost_per_km', 'Coût au km (€)', { aide: '0,50' })}</div>
        <p class="pcl-aide" style="margin:4px 0 0">Les limites et les coûts sont facultatifs ; les coûts servent à l’aperçu de l’itinéraire.</p>`;
    } else {
      const libre = tPoints(m).filter(p => !p.route_id && (!w || +p.id !== +s.delivery_site_id) && !m.arrets.some(x => x.id === +p.id));
      const ad = [s.address, [s.postal_code, s.city].filter(Boolean).join(' ')].filter(x => String(x || '').trim()).join(', ');
      const lignes = (w ? `<tr><td class="pcl-t-n">1</td><td><b>${esc(s.name || w.f.name || 'Le site du bureau')}</b><span class="pcl-aide">${esc(w.f.name || 'Le bureau')}, le bureau en cours</span></td><td>${ad ? esc(ad) : '<span class="pcl-et-att">adresse à donner (étape Sites)</span>'}</td><td class="num">${s.access_minutes ? esc(s.access_minutes) + ' min sur place' : ''}</td><td></td></tr>` : '')
        + m.arrets.map((p, i) => `<tr><td class="pcl-t-n">${i + (w ? 2 : 1)}</td><td><b>${esc(p.name || 'Point ' + p.id)}</b></td><td>${esc(p.address || '')}</td><td></td><td class="num"><button type="button" class="linklike" data-act="t-point-retirer" data-i="${i}">retirer</button></td></tr>`).join('');
      const A = m.apercu || {}, fin = A.ok ? hPlus(A.depart || f.start_time, A.total != null ? A.total : (A.minutes || 0) + (A.surPlace || 0) + (A.attente || 0)) : null;
      const nb = (v, u, d) => v == null ? '—' : nf(v, d || 0) + (u ? ' ' + u : '');
      const ap = A.lecture ? '<p class="pcl-aide">TF Buddy calcule l’itinéraire…</p>' : A.err ? `<p class="pcl-aide">${esc(A.err)}</p>`
        : A.ok ? `<table class="pcl-mini pcl-t-ap"><thead><tr><th>Distance</th><th>Trajet</th><th>Sur place</th><th>Attente</th><th>${f.return_to_depot ? 'Retour au magasin' : 'Fin de tournée'}</th><th>Coût</th></tr></thead>
            <tbody><tr><td>${nb(A.km, 'km', 1)}</td><td>${nb(A.minutes, 'min')}</td><td>${nb(A.surPlace, 'min')}</td><td>${nb(A.attente, 'min')}</td><td>${fin || '—'}</td><td>${A.cout == null ? '—' : fE(A.cout)}</td></tr></tbody></table>
            <p class="pcl-aide" style="margin-top:8px">Calculé par TF Buddy (Google), rien n’est enregistré.${A.complet === false ? ' Des jours cochés n’ont pas encore d’horaire.' : A.complet ? ' Les horaires sont complets.' : ''} <button type="button" class="linklike" data-act="t-apercu">recalculer</button></p>${tOrdreBloc(m, A)}` : '';
      corps = `<div class="pcl-h">Les arrêts</div>${lignes ? `<table class="pcl-mini pcl-t-arrets"><tbody>${lignes}</tbody></table>` : '<p class="pcl-aide" style="margin:0">Aucun arrêt pour l’instant.</p>'}
        ${libre.length ? `<div class="pcl-ligne-in" style="margin-top:10px">${champ('point', w ? 'Ajouter un point de livraison sans tournée' : 'Ajouter un site de livraison sans tournée active', { choix: [['', 'Choisir…'], ...libre.map(p => [p.id, [p.name, p.address].filter(Boolean).join(' · ')])] })}<button type="button" class="btn btn--sm" data-act="t-point">Ajouter</button></div>` : ''}
        <div style="margin:10px 0 14px">${champ('optimiser', 'Optimiser l’ordre des arrêts', { type: 'case' })}</div>
        <div class="pcl-h">Aperçu de l’itinéraire</div>${ap}
        <p class="pcl-aide" style="margin-top:10px">${w ? 'Le site du bureau rejoint la tournée quand le bureau est créé.' : m.seul && m.seul.pour ? 'Le nouveau site rejoint la tournée, en dernier arrêt, quand il est créé.' : 'Un site déjà livré par une autre tournée y passe depuis Livraison › Sites de livraison (changer sa tournée l’y déplace).'}</p>`;
    }
    const pied = `<button type="button" class="btn btn--ghost" data-act="${E === 1 ? 'fermer' : 't-retour'}">${E === 1 ? 'Annuler' : 'Retour'}</button><span class="pcl-aide" style="flex:1;text-align:center">${esc(T_AIDES[E - 1])}</span>
      <button type="button" class="btn btn--primary${m.busy ? ' is-busy' : ''}" data-act="${E === 4 ? 't-creer' : 't-suivant'}"${m.busy ? ' disabled' : ''}>${E === 4 ? 'Créer la tournée' : 'Suivant · ' + T_ETAPES[E]}</button>`;
    const pour = w ? s.name || s.address || 'Site ' + (m.site + 1) : m.seul && m.seul.pour;
    const sous = pour ? `créée dans TF Buddy, puis choisie pour « ${esc(pour)} »` : 'créée dans TF Buddy, avec ses horaires et ses arrêts';
    // Un tiroir à droite, qui glisse vers la gauche (validé le 03/12/2026, panel/docs/maquettes/livraison-assistants/) ; sur
    // un autre tiroir (« Ajouter un bureau », « Nouveau site » de Livraison), il s'ouvre par-dessus, un peu plus étroit.
    const dessus = !!(w || (m.seul && m.seul.dessus)), entre = m.entre ? ' pcl-tir-entre' : '';
    m.entre = false;
    return `<div class="pcl-tir-voile pcl-tir-voile-t"></div>
      <aside class="pcl-tir pcl-tir-ass pcl-tir-t${dessus ? ' pcl-tir-dessus' : ''}${entre}" role="dialog" aria-modal="true" aria-label="Nouvelle tournée">
        <div class="pcl-tir-tete"><div><div class="pcl-tir-nom">Nouvelle tournée${f.name ? ' · ' + esc(f.name) : ''}</div><div class="pcl-fmeta">Étape ${E} sur 4 · ${sous}</div></div>
          <button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>
        ${pas}
        <div class="pcl-tir-corps">${corps}${m.err ? `<p class="error">${esc(m.err)}</p>` : ''}</div>
        <div class="pcl-tir-pied">${pied}</div></aside>`;
  }
  function tCreer() {
    const m = st.mo, w = m.assistant;
    const horaires = [].concat.apply([], tJoursOn(m).map(n => tCreneaux(m.jours[n]).filter((H, j) => j === 0 || H.de || H.a || H.lim)
      .map(H => ({ weekday: n, start_time: H.de, end_time: H.a, cutoff_time: H.lim, cutoff_days_before: H.avant, capacity: H.cap }))));
    m.busy = true; m.err = null; rendre();
    envoyer('/dashboard/clients/tournees', { tournee: tRoute(m), horaires, fermetures: m.fermetures }).then(d => {
      if (!w) { const apres = m.seul && m.seul.apres; st.mo = null; rendre(); if (apres) { apres(d); } else { change(); } return; }
      change();
      const r = { id: d.id, name: d.nom, start_time: d.depart };
      // w.opt et st.b.options sont souvent le même objet : la tournée s'y ajoute une fois.
      [w.opt, st.b.options].forEach(o => { if (o && !(o.routes || []).some(x => +x.id === +d.id)) { o.routes = (o.routes || []).concat(r); } });
      if (w.sites[m.site]) { w.sites[m.site].route_id = String(d.id); }
      w.ok = 'Tournée « ' + d.nom + ' » créée dans TF Buddy et choisie pour ce site.'; w.err = d.avertissement || null;
      st.mo = null; rendre();
    }).catch(e => { if (st.mo === m) { m.busy = false; m.err = e.message; } rendre(); });
  }

  /* ── Analyse B2B ──────────────────────────────────────────────────────────────────────────────────────────── */
  function vueAnalyse() {
    const A = st.a, d = A.d, auj = new Date();
    const dernier = A.annee === auj.getFullYear() && A.mois === auj.getMonth() + 1;
    const barre = `<div class="pcl-barre"><button type="button" class="btn btn--icon btn--sm" data-act="a-pas" data-v="-1" aria-label="Mois précédent">${SVG(ICO.g)}</button><span class="pcl-date">${MOIS[A.mois - 1][0].toUpperCase() + MOIS[A.mois - 1].slice(1)} ${A.annee}</span>
      <button type="button" class="btn btn--icon btn--sm" data-act="a-pas" data-v="1" aria-label="Mois suivant"${dernier ? ' disabled' : ''}>${SVG(ICO.d)}</button><span class="pcl-ici">${dernier ? 'mois en cours, jusqu’au ' + auj.getDate() : ''}</span></div>`;
    if (A.err && !d) { return barre + `<div class="pcl-vide error card">${esc(A.err)}</div>`; }
    if (!d || d.annee !== A.annee || d.mois !== A.mois) { return barre + attente('Lecture de l’analyse B2B…'); }
    if (!d.kpi) { return barre + refus(d.panel || {}, 'Le tableau de bord B2B'); }
    const mo = MC[(A.mois + 10) % 12] + (d.memesJours ? ' (1–' + d.memesJours + ')' : ''), an = MC[A.mois - 1] + '. ' + (A.annee - 1);
    const fl = (x, pts) => x == null ? '<span class="muted">—</span>' : `<span class="${x >= 0 ? 'pcl-up' : 'pcl-down'}">${x >= 0 ? '▲ +' : '▼ '}${nf(x, 1).replace(',0', '')}${pts ? ' pt' : ' %'}</span>`;
    const K = d.kpi, ecarts = k => `${fl(K[k].mom, k === 'part')} vs ${mo} · ${fl(K[k].yoy, k === 'part')} vs ${an}`;
    const v = (k, f) => K[k].v == null ? '—' : f(K[k].v);
    // Le résumé (26/11/2026, §7.13) remplace les six cartes : les ventes B2B (la valeur clé) et leur écart au même mois l'an
    // dernier en mots (vert au-dessus, or en dessous) ; les tickets, le panier, les clients, les factures en contexte. La part
    // du chiffre vit dans sa carte, à côté du graphique (un chiffre, une place). Un onglet de lecture : pas de « À corriger ».
    const yv = K.ventes.yoy, mot = yv == null ? null : yv >= 0 ? { sig: 'green', mot: 'au-dessus de ' + an } : { sig: 'prize', mot: 'sous ' + an };
    const ctx = (k, l, f) => `<p>${l} ${v(k, f)}<span>${ecarts(k)}</span></p>`;
    const kpis = resume({ aria: 'Résumé de l’analyse B2B', v: v('ventes', fE0), et: mot, q: 'de ventes B2B en ' + MOIS[A.mois - 1] + ' ' + A.annee, q2: ecarts('ventes'),
      ctx: [ctx('tickets', 'Tickets', x => nf(x)) + ctx('panier', 'Panier moyen', fE), ctx('clients', 'Clients uniques', x => nf(x)) + ctx('factures', 'Factures', x => nf(x) + (K.factures.ca ? ' · ' + fE0(K.factures.ca) : ''))] });
    // Le graphique se relit à chaque mois et chaque métrique (le panel gardait les données du premier affichage). Son année
    // se choisit à part (lot 4, audit B 23) : N-2..N, relue dans A.dG ; sans choix, l'année du mois affiché.
    const gy = A.anG || A.annee, autre = gy !== A.annee, dG = autre ? (A.dG && A.dG.annee === gy ? A.dG : null) : d;
    const m = A.metrique, G = dG ? dG.graphique || [] : [], max = Math.max(1, ...G.map(x => Math.max(x[m][0] || 0, x[m][1] || 0)));
    const T = tendance(G, m, gy, auj), unite = m === 'ventes' ? ' €' : m === 'part' ? ' pt' : '';
    const barres = !dG ? (A.errG ? `<div class="pcl-aide error">${esc(A.errG)}</div>` : attente('Lecture de ' + gy + '…'))
      : `<div class="pcl-barres">${G.map(x => `<div class="m${!autre && x.mois === A.mois ? ' is-mois' : ''}" title="${MOIS[x.mois - 1]} : ${gy} ${x[m][0] == null ? '—' : nf(x[m][0], m === 'part' ? 1 : 0)} · ${gy - 1} ${x[m][1] == null ? '—' : nf(x[m][1], m === 'part' ? 1 : 0)}">
      <i class="a" style="height:${100 * (x[m][0] || 0) / max}%"></i><i class="p" style="height:${100 * (x[m][1] || 0) / max}%"></i></div>`).join('')}${T ? tendanceSvg(T, max) : ''}</div><div class="pcl-mois12">${MC.map(x => `<span>${x}</span>`).join('')}</div>`;
    const ans = [auj.getFullYear() - 2, auj.getFullYear() - 1, auj.getFullYear()].map(y => [y, String(y)]);
    const part = K.part.v, ca = d.ca;
    const donut = part == null ? '<div class="pcl-aide">La part du chiffre ne se calcule pas pour ce mois.</div>' : `<svg viewBox="0 0 120 120" class="pcl-donut"><circle cx="60" cy="60" r="44" fill="none" stroke="#EDE7DE" stroke-width="18"/><circle cx="60" cy="60" r="44" fill="none" stroke="#B03048" stroke-width="18" stroke-dasharray="${2 * Math.PI * 44 * Math.min(100, part) / 100} 999" transform="rotate(-90 60 60)"/><text x="60" y="65" text-anchor="middle" font-family="Gotham, system-ui" font-size="16" fill="#1c1a17">${nf(part, 1)} %</text></svg>
      <div class="pcl-part-e">${ecarts('part')}</div>${ca != null && K.ventes.v != null ? ligneF('Le reste du chiffre', fE0(ca - K.ventes.v)) : ''}`;
    const notes = (d.source === 'releve' ? note(esc(d.texte) + (d.memesJours ? ` Le mois en cours se compare aux ${d.memesJours} premiers jours du mois d’avant et de ${MOIS[A.mois - 1]} ${A.annee - 1}.` : '') + (d.couverture && d.couverture.lus < d.couverture.jours ? ` ${d.couverture.lus} jours lus sur ${d.couverture.jours} : les autres seront relus par le relevé de nuit.` : '') + (d.panel ? '<br>' + esc(d.panel.texte) + (!d.panel.magasin || d.panel.magasinExpire ? '<div style="margin-top:8px">' + tfbBouton() + '</div>' : '') : ''), 'pcl-note-doux') : '');
    const seuil = d.source === 'panel' && d.seuil != null ? ` TF Buddy fixe à ${fE(d.seuil)} le montant minimal d’une transaction B2B.` : '';
    return barre + notes + kpis + `<div class="pcl-an2"><section class="card"><h2 class="pcl-h2">Ventes B2B, mois par mois<small>${seg('a-metrique', m, [['ventes', 'Ventes'], ['tickets', 'Tickets'], ['clients', 'Clients'], ['part', 'Part du CA']])} ${seg('a-an', gy, ans)}</small></h2>${barres}
      <div class="pcl-leg"><span><i style="background:var(--chart-real)"></i>${gy}</span><span><i style="background:#EBD3D8"></i>${gy - 1}</span>${T ? `<span><i class="pcl-leg-t"></i>tendance ${gy} : ${T.pente >= 0 ? '+' : '−'}${nf(Math.abs(T.pente), m === 'part' ? 1 : 0)}${unite} par mois</span>` : ''}</div></section>
      <section class="card"><h2 class="pcl-h2">Part B2B du chiffre</h2>${donut}<div class="pcl-aide" style="margin-top:8px">Un pro = une fiche avec une TVA valide, comme la jauge B2B de l’Opérationnel.${seuil}</div></section></div>`;
  }
  /**
   * La tendance de l'année du graphique (lot 4, audit B 23) : une droite des moindres carrés sur les mois clos de l'année
   * (le mois en cours, incomplet, n'y entre pas), dès trois mois. Le panel trace une ligne sur toutes les valeurs ; ici
   * le mois commencé tirerait la droite vers le bas.
   */
  function tendance(G, m, gy, auj) {
    const P = G.filter(x => x[m][0] != null && (gy < auj.getFullYear() || x.mois < auj.getMonth() + 1)).map(x => [x.mois, +x[m][0]]);
    if (P.length < 3) { return null; }
    const n = P.length, sx = P.reduce((s, p) => s + p[0], 0), sy = P.reduce((s, p) => s + p[1], 0), sxx = P.reduce((s, p) => s + p[0] * p[0], 0), sxy = P.reduce((s, p) => s + p[0] * p[1], 0);
    const den = n * sxx - sx * sx; if (!den) { return null; }
    const pente = (n * sxy - sx * sy) / den, o = (sy - pente * sx) / n;
    return { pente, de: P[0][0], a: P[n - 1][0], y: k => o + pente * k };
  }
  /** La droite, tiretée, par-dessus les barres (douze colonnes de même largeur). */
  function tendanceSvg(T, max) {
    const y = k => Math.max(0, Math.min(100, 100 - 100 * T.y(k) / max)).toFixed(2), x = k => ((k - 0.5) * 10).toFixed(2);
    return `<svg class="pcl-tend" viewBox="0 0 120 100" preserveAspectRatio="none" aria-hidden="true"><line x1="${x(T.de)}" y1="${y(T.de)}" x2="${x(T.a)}" y2="${y(T.a)}"/></svg>`;
  }
  /** Le graphique d'une autre année : le dernier mois de l'année (ou le mois en cours), relu à part. */
  function lireAnneeGraphique(y) {
    const A = st.a, auj = new Date(); A.errG = null;
    return lire('/dashboard/clients/analyse', { annee: y, mois: y === auj.getFullYear() ? auj.getMonth() + 1 : 12 }).then(d => { if (A.anG === y) { A.dG = { annee: y, graphique: d.graphique || [] }; } })
      .catch(e => { A.errG = e.message; }).finally(rendre);
  }

  /* ── Les fenêtres ─────────────────────────────────────────────────────────────────────────────────────────── */
  function fenCourante() {
    const m = st.mo;
    if (!m) { return ''; }
    if (m.type === 'n-nettoyer') { return fenNettoyage(m); }
    if (m.type === 't-tournee') { return fenTournee(m); }
    // Une écriture restée sans réponse (04/12/2026) : plus de bouton d'envoi, seulement relire (rien n'est renvoyé en aveugle).
    const pied = (lib, act, danger) => m.incertain ? '<button type="button" class="btn btn--primary" data-act="relire-apres">Fermer et relire</button>'
      : `<button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn ${danger ? 'confirm__danger' : 'btn--primary'}${m.busy ? ' is-busy' : ''}" data-act="${act}"${m.busy ? ' disabled' : ''}>${lib}</button>`;
    const pepAide = 'schéma:identifiant — 0208:0123456789 (n° d’entreprise) ou 9925:BE0123456789 (TVA)';
    const tvaBloc = `<div class="pcl-ligne-in plein">${champ('tax_number', 'Numéro de TVA', { requis: true, aide: 'BE0123456789' })}<button type="button" class="btn btn--sm" data-act="tva">Vérifier</button></div>
      ${m.tva ? `<p class="${m.tva.trouve ? 'pcl-ok' : 'error'} plein">${m.tva.trouve ? 'Trouvée' + (m.tva.source ? ' (' + esc(m.tva.source) + ')' : '') + (m.tva.existe ? ' · déjà cliente dans TF Buddy' + (m.tva.rattache ? ', déjà rattachée à ce magasin' : ' : elle sera rattachée à ce magasin') : '') : 'Introuvable : vérifiez le numéro.'}</p>` : ''}`;
    if (m.type === 'p-form') {
      const c = `<div class="pcl-form2">${champ('name', 'Prénom')}${champ('surname', 'Nom', { requis: true })}${champ('phone', 'Téléphone', { requis: true, type: 'tel' })}${champ('email', 'E-mail', { type: 'email' })}
        ${champ('street', 'Rue')}${champ('street_number', 'Numéro')}${champ('zip', 'Code postal')}${champ('city', 'Ville')}${m.id ? champ('remise', 'Remise personnelle (%)', { type: 'number', aide: '0' }) + '<span></span>' : ''}${champ('comment', 'Note', { plein: true })}</div>
        ${m.id ? '<p class="pcl-aide">La remise s’écrit avec le compte TF Buddy du magasin ; elle vaut en caisse et sur le webshop.</p>' : ''}`;
      return fenetre(m.id ? 'Modifier le client' : 'Ajouter un client', c, pied(m.id ? 'Enregistrer' : 'Ajouter', 'p-ok'));
    }
    // (05/12/2026, audit complet, part 6, B1) Plus de délai ici (décision 07) ; le différé et la remise partent par la route
    // du panel, avec le compte du magasin : le formulaire le dit.
    if (m.type === 'p-entreprise') {
      return fenetre('Passer en entreprise', `<div class="pcl-form2">${tvaBloc}${champ('company_name', 'Société', { requis: true, plein: true })}${champ('street', 'Rue')}${champ('street_number', 'Numéro')}${champ('zip', 'Code postal')}${champ('city', 'Ville')}
        ${champ('peppol_identifier', 'Identifiant Peppol', { plein: true, aide: pepAide })}${champ('phone', 'Téléphone', { type: 'tel' })}${champ('email', 'E-mail', { type: 'email' })}
        ${champ('differe', 'Paiement différé', { type: 'case' })}${champ('remise', 'Remise personnelle (%)', { type: 'number', aide: '0 à 100' })}${champ('comment', 'Note', { plein: true })}</div>
        <p class="pcl-aide">Comme au panel, la fiche devient une entreprise : le nom de la personne s’efface au profit de la société. Sans adresse complète, ses factures Peppol seront refusées.</p>
        <p class="pcl-aide">Le différé et la remise s’écrivent avec le compte TF Buddy du magasin. Le délai de paiement se choisit à chaque facture différée.</p>`, pied('Passer en entreprise', 'p-entreprise-ok'));
    }
    if (m.type === 'p-supprimer') {
      return fenetre(m.entreprise ? 'Supprimer l’entreprise' : 'Supprimer le client', `<p>${esc(m.nom)} sera supprimé${m.entreprise ? 'e' : ''} de TF Buddy. Ses tickets, ses commandes et ses factures restent.</p>${m.entreprise ? '<p class="pcl-aide">Ses bureaux et leurs personnes ne se suppriment pas avec elle : retirez-les d’abord dans Livraison › Bureaux.</p>' : ''}`, pied('Supprimer', 'p-supprimer-ok', true));
    }
    if (m.type === 'e-ajouter') {
      return fenetre('Ajouter une entreprise', `<div class="pcl-form2">${tvaBloc}${champ('company_name', 'Société', { plein: true })}${champ('street', 'Rue')}${champ('street_number', 'Numéro')}${champ('zip', 'Code postal')}${champ('city', 'Ville')}
        ${champ('phone', 'Téléphone', { type: 'tel' })}${champ('email', 'E-mail', { type: 'email' })}</div><p class="pcl-aide">TF Buddy complète la société depuis VIES ; une entreprise déjà cliente d’un autre magasin est rattachée à celui-ci.</p>`, pied('Ajouter', 'e-ajouter-ok'));
    }
    if (m.type === 'e-base') {
      const M = (st.e.fiche && st.e.fiche.manques) || [];
      // « Reprendre de VIES » (lot 4, audit B 17) : la société et l'adresse que VIES donne pour ce numéro remplissent les
      // champs ; rien ne part avant « Enregistrer » (seuls les champs changés).
      const vies = `<p class="plein pcl-aide"><button type="button" class="linklike" data-act="e-vies"${m.busy ? ' disabled' : ''}>Reprendre la société et l’adresse de VIES</button>${m.vies ? ` · <span class="${m.vies.ok ? 'pcl-ok' : 'error'}">${esc(m.vies.ok || m.vies.ko)}</span>` : ''}</p>`;
      return fenetre('Données de base', `<div class="pcl-form2">${champ('company_name', 'Société', { plein: true })}${champ('tax_number', 'TVA')}${champ('peppol_identifier', 'Identifiant Peppol', { aide: pepAide })}${vies}
        ${champ('street', 'Rue')}${champ('street_number', 'Numéro')}${champ('zip', 'Code postal')}${champ('city', 'Ville')}${champ('phone', 'Téléphone', { type: 'tel' })}${champ('email', 'E-mail', { type: 'email' })}${champ('comment', 'Note', { plein: true })}
        <h4 class="pcl-fen-h plein">Conditions</h4>${champ('differe', 'Paiement différé', { type: 'case' })}<span></span>${delaiLu(m.f.delai)}${champ('remise', 'Remise personnelle (%)', { type: 'number' })}</div>
        ${M.length ? `<p class="pcl-aide">${ko('À compléter : ' + esc(manque(M)))} — sans eux, ses factures Peppol sont refusées.</p>` : ''}<p class="pcl-aide">Les conditions s’écrivent avec le compte TF Buddy du magasin ; seuls les champs changés partent.</p>`, pied('Enregistrer', 'e-base-ok'), true);
    }
    if (m.type === 'e-profil') {
      // Le classement de TF Buddy (lot 4, audit B 16) : type B2B, secteur, centres d'intérêt, départements, tirés de ses
      // dictionnaires ; il s'écrit avec le compte du magasin seul, et seulement s'il a changé.
      const A = st.e.fiche && st.e.fiche.attributs, opt = L => [['', '—'], ...L.map(x => [x.id, x.nom])];
      const cases = (k, L) => L.length ? L.map(x => `<label class="pcl-case"><input type="checkbox" data-at="${k}" data-v="${x.id}"${m.at[k].includes(x.id) ? ' checked' : ''}> ${esc(x.nom)}</label>`).join('') : '<span class="muted">aucun dans TF Buddy</span>';
      const cl = A && A.ok && m.at ? `<h4 class="pcl-fen-h plein">Classement</h4>${champ('attrType', 'Type B2B', { choix: opt(A.types) })}${champ('attrSecteur', 'Secteur', { choix: opt(A.secteurs) })}
        <div class="plein pcl-at"><span>Centres d’intérêt</span>${cases('interets', A.interets)}</div><div class="plein pcl-at"><span>Départements</span>${cases('departements', A.departements)}</div>`
        : A && !A.ok ? `<p class="plein pcl-aide">Classement : ${esc(A.motif)}</p>` : '';
      return fenetre('Profil commercial', `<div class="pcl-form2">${champ('score', 'Score', { choix: [['', '—'], ['A', 'A'], ['B', 'B'], ['C', 'C'], ['D', 'D']] })}${champ('type', 'Type de client', { choix: [['', '—'], ...TYPES] })}
        ${champ('mode', 'Mode de service', { choix: [['', '—'], ...MODES] })}<span></span>${champ('creditActif', 'Crédit accordé', { type: 'case' })}${champ('creditLimite', 'Limite de crédit (€)', { type: 'number' })}${cl}</div>`, pied('Enregistrer', 'e-profil-ok'), !!cl);
    }
    if (m.type === 'dev-questionnaire') {
      const D = st.b.dev, prive = lienQuestionnaire(D.questionnaire.jeton), lien = D.lienCourt ? lienCourt(D.lienCourt) : prive;
      const P = [['', 'Aucun bon'], ...D.promos.map(p => [p.id, p.nom + (p.enCaisse ? '' : ' (pas encore en caisse)')])];
      return fenetre('Le questionnaire du magasin', `<div class="pcl-q-lien"><div class="pcl-q-qr">${qrSvg(lien)}</div><div style="flex:1;min-width:0">
          <label class="pcl-champ"><span>Le lien à partager (e-mail, affiche, réseaux)</span><input id="pcl-q-url" value="${esc(lien)}" readonly></label>
          <div class="pcl-acts" style="margin-top:8px"><button type="button" class="btn btn--sm" data-act="dev-copier">Copier le lien</button><a class="btn btn--sm" href="${esc(lien)}" target="_blank" rel="noopener">Ouvrir</a></div>
          ${m.copie ? '<p class="pcl-ok">Lien copié.</p>' : ''}
          ${D.lienCourt ? `<p class="pcl-aide" style="margin-top:8px">Le lien court porte le numéro du magasin : facile à écrire, il se devine (au plus 40 réponses par jour). Le lien privé, lui, ne se devine pas : <a href="${esc(prive)}" target="_blank" rel="noopener">${esc(prive)}</a></p>` : ''}</div></div>
        <div class="pcl-form2">${champ('actif', 'Questionnaire ouvert', { type: 'case', plein: true })}${champ('titre', 'Titre', { plein: true })}${champ('message', 'Message d’accueil', { type: 'zone', plein: true, lignes: 3 })}
          ${champ('promo', 'Bon de bienvenue (une promotion du magasin avec un bon)', { plein: true, choix: P })}${champ('regenerer', D.lienCourt ? 'Changer le lien privé (l’ancien ne marchera plus ; le lien court reste, il se ferme avec le questionnaire)' : 'Changer le lien (l’ancien ne marchera plus)', { type: 'case', plein: true })}</div>
        <p class="pcl-aide">${D.promos.length ? 'Un bon avec un code commun : chacun reçoit ce code. Un bon à codes personnels : chaque réponse reçoit son code, d’une utilisation, à son nom.' : 'Aucune promotion du magasin n’a de bon : créez-en une dans Vendre › Promotions (avec un bon), elle apparaîtra ici.'}</p>`, pied('Enregistrer', 'dev-questionnaire-ok'), true);
    }
    if (m.type === 'b-site') {
      const o = st.b.options || {}, R = [['', 'Aucune tournée pour l’instant'], ...(o.routes || []).map(r => [r.id, r.name + (r.start_time ? ' (' + String(r.start_time).slice(0, 5) + ')' : '')])];
      return fenetre(m.sid ? 'Modifier le site' : 'Ajouter un site de livraison', `<div class="pcl-form2">${champ('name', 'Nom du site', { aide: 'Accueil, lunchroom, salle 2…' })}${champ('access_minutes', 'Temps d’accès sur place (min)', { type: 'number' })}
        ${champ('address', 'Adresse', { requis: true, plein: true, aide: 'Commencez à taper : TF Buddy propose les adresses', ou: 'm' })}${geoBloc('m', m.f)}${champ('postal_code', 'Code postal', { ou: 'm' })}${champ('city', 'Ville', { ou: 'm', liste: 'pcl-villes-m' })}${villes('m')}${champ('building', 'Bâtiment')}${champ('floor', 'Étage')}
        ${champ('route_id', 'Livré par', { choix: R, plein: true })}${m.sid ? champ('notes', 'Note pour le livreur', { plein: true }) : ''}</div><p class="pcl-aide">${m.sid ? 'Une adresse changée se revérifie : TF Buddy la replace sur la carte.' : 'Le premier site devient le site par défaut du bureau ; la tournée choisie le livre.'}</p>`, pied(m.sid ? 'Enregistrer le site' : 'Ajouter le site', 'b-site-ok'));
    }
    if (m.type === 'b-livraison') {
      const o = st.b.options || {}, R = [['', 'Aucune tournée'], ...(o.routes || []).map(r => [r.id, r.name])];
      return fenetre('Livraison du bureau', `<div class="pcl-form2">${champ('route_id', 'Tournée', { choix: R, plein: true })}${champ('delivery_window_start', 'Créneau : de', { type: 'time' })}${champ('delivery_window_end', 'à', { type: 'time' })}
        ${champ('cutoff_time', 'Commandes jusqu’à', { type: 'time' })}${champ('cutoff_days_before', 'Le', { choix: [['0', 'jour même'], ['1', 'la veille'], ['2', '2 jours avant'], ['3', '3 jours avant']] })}
        ${champ('drop_minutes', 'Remise sur place', { choix: [['5', '5 min'], ['10', '10 min'], ['15', '15 min']] })}</div><p class="pcl-aide">Ce que la page Commandes et l’appli du livreur lisent.</p>`, pied('Enregistrer', 'b-livraison-ok'));
    }
    if (m.type.startsWith('b-')) { return fenBureau(m, pied); }
    return '';
  }

  /* ── Le rendu et les gestes ───────────────────────────────────────────────────────────────────────────────── */
  function rendre() {
    if (!st.el) { return; }
    const actif = document.activeElement, id = actif && st.el.contains(actif) && actif.id ? actif.id : null, pos = id && actif.selectionStart != null ? actif.selectionStart : null;
    // Le mode (03/12/2026) : Vendre › Clients (les onglets), Livraison › Bureaux (ce qui reste des bureaux), ou les seules
    // fenêtres (l'assistant « Nouvelle tournée » de Livraison › Tournées).
    const corps = st.mode === 'tournee' ? '' : st.mode === 'bureaux' ? vueBureauxLiv() : st.onglet === 'b2c' ? vueParticuliers() : st.onglet === 'b2b' ? vueEntreprises() : vueAnalyse();
    const tc = st.el.querySelector('.pcl-tir-corps'), haut = tc ? tc.scrollTop : null;
    const defile = ['.pcl-fen .confirm__box', '.pcl-fen .pcl-prod', '.pcl-fen .pcl-cats'].map(q => { const e = st.el.querySelector(q); return e ? e.scrollTop : 0; });
    st.el.innerHTML = (st.mode === 'complet' ? tete() : '') + corps + fenCourante();
    // Le tiroir garde son défilement d'un rendu à l'autre, sauf quand on change de bureau (hautTiroir = 0).
    const tc2 = st.el.querySelector('.pcl-tir-corps'); if (tc2 && haut != null) { if (st.b.hautTiroir === 0) { st.b.hautTiroir = null; } else { tc2.scrollTop = haut; } }
    ['.pcl-fen .confirm__box', '.pcl-fen .pcl-prod', '.pcl-fen .pcl-cats'].forEach((q, k) => { const e = st.el.querySelector(q); if (e && defile[k]) { e.scrollTop = defile[k]; } });
    if (id) { const i = st.el.querySelector('#' + id); if (i) { i.focus(); if (pos != null && i.setSelectionRange) { try { i.setSelectionRange(pos, pos); } catch (e) { /* champ sans curseur */ } } } }
    vuAppliquer();
  }
  const ouvrir = (type, f, plus) => { st.mo = Object.assign({ type, f: Object.assign({}, f || {}), err: null, busy: false }, plus || {}); rendre(); };
  const vide = o => { const r = {}; Object.keys(o).forEach(k => { r[k] = o[k] == null ? '' : o[k]; }); return r; };
  function ecrire(corps, apres) {
    const m = st.mo; m.busy = true; m.err = null; rendre();
    return envoyer('/dashboard/clients/client', corps).then(d => { st.mo = null; return apres ? apres(d) : null; })
      .catch(e => { if (st.mo) { m.busy = false; m.err = e.corps && e.corps.incertain ? INCERTAIN : e.message; m.incertain = !!(e.corps && e.corps.incertain); } if (e.corps && e.corps.magasinExpire) { vuExpire(e.corps); } rendre(); });
  }
  /** Les champs changés depuis l'ouverture de la fenêtre (une case, un nombre : comparés en texte). */
  function change2(f, depart) {
    const r = {}, t = v => v == null ? '' : String(v);
    Object.keys(f).forEach(k => { if (!depart || t(f[k]) !== t(depart[k])) { r[k] = f[k]; } });
    return r;
  }
  /** « Données de base » d'une entreprise (et « compléter la fiche ») : coordonnées, Peppol, conditions. */
  function ouvrirBase() {
    const E = st.e; if (!E.fiche) { return; }
    const c = E.fiche.client, f = vide({ company_name: c.company_name, tax_number: c.tax_number, peppol_identifier: c.peppol_identifier, street: c.street, street_number: c.street_number, zip: c.zip, city: c.city,
      phone: c.phone, email: c.email, comment: c.comment, differe: !!c.can_deferral, delai: c.payment_terms || 0, remise: c.personal_discount_percent || 0 });
    ouvrir('e-base', f, { id: E.sel, depart: Object.assign({}, f) });
  }
  /** « Profil commercial » : le profil du cockpit et, quand TF Buddy le donne, le classement de l'entreprise (lot 4). */
  function ouvrirProfil() {
    const E = st.e, p = E.fiche.profil || {}, A = E.fiche.attributs, ch = A && A.ok ? A.choix : null;
    const f = { score: p.score || '', type: p.type || '', mode: p.mode || '', creditActif: !!p.creditActif, creditLimite: p.creditLimite == null ? '' : p.creditLimite };
    const at = ch ? { interets: ch.interets.slice(), departements: ch.departements.slice() } : null;
    ouvrir('e-profil', Object.assign({}, f, ch ? { attrType: ch.type == null ? '' : String(ch.type), attrSecteur: ch.secteur == null ? '' : String(ch.secteur) } : {}),
      { id: E.sel, departP: f, at, at0: ch ? classementCle(ch.type, ch.secteur, at) : null });
  }
  const classementCle = (t, s, at) => JSON.stringify([t == null || t === '' ? null : +t, s == null || s === '' ? null : +s, at.interets.slice().sort((a, b) => a - b), at.departements.slice().sort((a, b) => a - b)]);
  /**
   * Enregistre le profil (s'il a changé), puis le classement (s'il a changé). Le profil passé, il ne repart pas si le
   * classement échoue ; une issue incertaine ferme l'envoi (« Fermer et relire »).
   */
  function enregistrerProfil(m) {
    const E = st.e, pf = {}; Object.keys(m.departP).forEach(k => { pf[k] = m.f[k]; });
    const chP = Object.keys(change2(pf, m.departP)).length > 0;
    const corpsA = m.at ? { type: m.f.attrType, secteur: m.f.attrSecteur, interets: m.at.interets, departements: m.at.departements } : null;
    const chA = !!corpsA && classementCle(corpsA.type, corpsA.secteur, m.at) !== m.at0;
    if (!chP && !chA) { st.mo = null; rendre(); return; }
    m.busy = true; m.err = null; rendre();
    (chP ? envoyer('/dashboard/clients/client', { action: 'profil', id: m.id, champs: pf }).then(() => { m.departP = Object.assign({}, pf); m.profilFait = true; }) : Promise.resolve())
      .then(() => chA ? envoyer('/dashboard/clients/client', { action: 'attributs', id: m.id, champs: corpsA }) : null)
      .then(() => { if (st.mo === m) { st.mo = null; } return lireEntreprises(true).then(() => lireFiche(E, m.id)); })
      .catch(e => { const inc = !!(e.corps && e.corps.incertain);
        if (st.mo === m) { m.busy = false; m.incertain = inc; m.err = (m.profilFait ? 'Profil enregistré. Classement : ' : '') + (inc ? INCERTAIN : e.message); }
        if (e.corps && e.corps.magasinExpire) { vuExpire(e.corps); } rendre(); });
  }
  /** « Reprendre de VIES » dans « Données de base » : remplit la société et l'adresse, sans rien écrire. */
  function reprendreVies() {
    const m = st.mo, tva = String(m.f.tax_number || '').trim();
    if (!tva) { m.vies = { ko: 'Donnez d’abord le numéro de TVA.' }; rendre(); return; }
    m.busy = true; m.err = null; m.vies = null; rendre();
    envoyer('/dashboard/clients/tva', { tva, vies: 1 }).then(d => {
      const s = d.societe || {}, pris = [];
      if (!d.trouve) { m.vies = { ko: 'VIES ne connaît pas ce numéro.' }; return; }
      ['company_name', 'street', 'street_number', 'zip', 'city'].forEach(k => { if (s[k] && String(s[k]) !== String(m.f[k] || '')) { m.f[k] = String(s[k]); pris.push(k); } });
      m.vies = { ok: pris.length ? 'Repris de VIES : vérifiez, puis Enregistrer.' : 'VIES donne la même société et la même adresse.' };
    }).catch(e => { m.vies = { ko: e.message }; }).finally(() => { m.busy = false; rendre(); });
  }
  function verifierTva() {
    const m = st.mo, tva = String(m.f.tax_number || '').trim();
    if (!tva) { m.err = 'Donnez un numéro de TVA.'; rendre(); return; }
    m.busy = true; m.err = null; m.tva = null; rendre();
    envoyer('/dashboard/clients/tva', { tva }).then(d => {
      m.tva = d; const s = d.societe || {};
      ['company_name', 'street', 'street_number', 'zip', 'city', 'phone', 'email'].forEach(k => { if (s[k] && !m.f[k]) { m.f[k] = s[k]; } });
      if (s.tax_number) { m.f.tax_number = s.tax_number; }
    }).catch(e => { m.err = e.message; }).finally(() => { m.busy = false; rendre(); });
  }
  /** Un PDF d'un bureau (04/12/2026) : l'affiche, la brochure, les cartes de bienvenue (`corps` de la fenêtre) ou la
   *  réimpression d'un lot (`lot`). Depuis une fenêtre : elle se ferme au téléchargement ; des cartes restées sans réponse
   *  disent « issue incertaine » et ne se renvoient pas. */
  function telechargerPdf(type, corps, lot) {
    const B = st.b, b = B.d.data.bureaux.find(x => x.id === B.sel), m = st.mo;
    if (m) { m.busy = true; m.err = null; } else { B.pdf = { texte: 'TF Buddy fabrique le document…' }; }
    rendre();
    tfb().then(h => fetch(st.api + '/dashboard/clients/bureaux/pdf', { method: 'POST', credentials: 'same-origin', headers: Object.assign({ 'Content-Type': 'application/json' }, h), body: JSON.stringify({ shop: st.shop, bureau: B.sel, type, corps: corps || {}, lot: lot || null }) }))
      .then(r => { const t = r.headers.get('Content-Type') || ''; if (r.ok && t.includes('pdf')) { return r.blob(); } return r.json().catch(() => ({})).then(j => { const e = new Error(j.error || 'erreur ' + r.status); e.corps = j; throw e; }); })
      .then(bl => { const u = URL.createObjectURL(bl), x = document.createElement('a'); x.href = u; x.download = 'bureau-' + (b ? b.nom.replace(/[^\w-]+/g, '-') : B.sel) + '-' + (type === 'lot' ? 'cartes-' + lot : type) + '.pdf'; document.body.appendChild(x); x.click(); x.remove(); setTimeout(() => URL.revokeObjectURL(u), 4000);
        if (st.mo === m) { st.mo = null; } if (type === 'cards') { delete B.det[B.sel + '/print-batches']; } B.pdf = { texte: 'Document téléchargé.' }; })
      .catch(e => { if (m && st.mo === m) { erreurBureau(e); } else { B.pdf = { err: e.message }; } }).finally(rendre);
  }
  /** Une écriture d'un bureau (le compte du magasin, clients_panel.php) ; l'incertain se dit, sans bouton de renvoi. */
  function ecrireBureau(methode, chemin, corps, ok) {
    return envoyerBureau(methode, chemin, corps).then(d => { ok && ok(d); change(); }).catch(erreurBureau);
  }
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id ? +a.dataset.id : null, v = a.dataset.v;
    if (act === 'fermer-fond') { if (ev.target === a && !(st.mo && ((st.mo.prog && !st.mo.fin) || st.mo.type === 't-tournee'))) { st.mo = null; rendre(); } return; }
    if (act === 'b-fermer-fond') { if (ev.target === a) { st.b.sel = null; st.b.pdf = null; rendre(); } return; }
    if (act === 'bxd-fermer-fond') { if (ev.target === a) { st.b.bxdSel = null; rendre(); } return; }
    if (act === 'dev-fermer-fond') { if (ev.target === a) { st.b.devSel = null; st.b.devMsg = null; rendre(); } return; }
    if (a.tagName === 'TR' && ev.target.closest('button')) { return; }
    ev.preventDefault();
    const P = st.p, E = st.e, B = st.b, A = st.a, m = st.mo;
    if (gesteBureau(act, a, v)) { return; }
    switch (act) {
      case 'fermer': if (st.mo && st.mo.prog && !st.mo.fin) { break; } st.mo = null; rendre(); break;
      case 'n-ouvrir': ouvrirNettoyage(); break;
      case 'n-tous': { const m = st.mo; if (!m || !m.d) { break; } const tous = m.d.propositions.every(x => !m.exclus[x.id]); m.exclus = {}; if (tous) { m.d.propositions.forEach(x => { m.exclus[x.id] = true; }); } rendre(); break; }
      case 'n-appliquer': appliquerNettoyage(); break;
      case 'n-annuler': annulerNettoyage(v); break;
      case 'onglet': st.onglet = v; memo('pcl-onglet:' + st.shop, v); st.mo = null; if (v === 'b2c' && !P.d) { lireParticuliers(); } else if (v === 'b2b' && !E.d) { charger(); } else if (v === 'bur') { if (!B.d) { lireBureaux(); } lireDev(); } /* les bureaux en développement se lisent même si Entreprises B2B a déjà lu les bureaux (26/11/2026) */ else if (v === 'an' && !A.d) { lireAnalyse(); } else { rendre(); } break;
      case 'aller-offres': if (st.aller) { st.aller('offres'); } break;
      case 'tfb-connecter': if (window.DashTfb) { window.DashTfb.ouvrir(st.shop, st.api, toutRelire); } break;
      case 'tfb-deconnecter': if (window.DashTfb) { window.DashTfb.deconnecter(st.shop, st.api).then(toutRelire); } break;
      case 'relire': charger(true); break;
      // Particuliers
      case 'p-filtre': P.filtre = v; lireParticuliers(); break;
      case 'p-compte': P.compte = v; lireParticuliers(); break;
      case 'p-sel': lireFiche(P, id); break;
      // La fidélité (28/11/2026) : l'indicateur ouvre la fiche et y montre le radar ; le radar bascule ; l'historique complet.
      case 'p-fid': if (P.sel !== id) { lireFiche(P, id).then(() => montrer('#pcl-fid')); } else { montrer('#pcl-fid'); } break;
      case 'p-fid-vue': st.f.vue = v; rendre(); break;
      // Le ticket d'un passage (28/11/2026) : la frise (le passage le plus proche du clic, à 4 jours près ; le même : ferme),
      // ‹ › d'un passage à l'autre, ×.
      case 'p-fid-frise': { const x = fidDe(id); if (!x) { break; }
        const r = a.getBoundingClientRect(), n = +a.dataset.n, k = Math.max(0, Math.min(n - 1, Math.floor((ev.clientX - r.left) / r.width * n)));
        const vise = isoPlus(a.dataset.debut, k), proche = x.c.jours.filter(j => Math.abs(ecartJ(j, vise)) <= 4).sort((u, w) => Math.abs(ecartJ(u, vise)) - Math.abs(ecartJ(w, vise)))[0];
        if (!proche) { break; }
        if (st.f.sel && st.f.sel.client === id && st.f.sel.jour === proche) { st.f.sel = null; rendre(); } else { lireTicket(id, proche); }
        break; }
      case 'p-fid-jour': lireTicket(id, v); break;
      case 'p-fid-fermer': st.f.sel = null; rendre(); break;
      case 'p-fid-historique': if (st.aller) { st.aller('fidelite', { fdClient: id }); } break;
      case 'p-offre': { const c = (P.fiche && P.fiche.id === id ? { id, nom: P.fiche.client.nom, ville: P.fiche.client.city } : (P.d.clients.find(x => x.id === id) || {})); offre(Object.assign({ b2b: false }, c, { id })); break; }
      case 'p-ajouter': ouvrir('p-form', { name: '', surname: '', phone: '', email: '', street: '', street_number: '', zip: '', city: '', comment: '' }); break;
      case 'p-modifier': { const c = P.fiche.client, f = vide({ name: c.name, surname: c.surname, phone: c.phone, email: c.email, street: c.street, street_number: c.street_number, zip: c.zip, city: c.city, comment: c.comment, remise: c.personal_discount_percent || 0 }); ouvrir('p-form', f, { id: P.sel, depart: Object.assign({}, f) }); break; }
      case 'p-ok': { const ch = m.id ? change2(m.f, m.depart) : m.f; if (m.id && !Object.keys(ch).length) { st.mo = null; rendre(); break; }
        ecrire(m.id ? { action: 'modifier', id: m.id, champs: ch } : { action: 'creer', champs: m.f }, d => { const nid = m.id || d.id; P.q = m.id ? P.q : (m.f.surname || ''); return lireParticuliers(true).then(() => nid ? lireFiche(P, nid) : null); }); break; }
      case 'p-entreprise': { const c = P.fiche.client; ouvrir('p-entreprise', vide({ tax_number: '', company_name: '', street: c.street, street_number: c.street_number, zip: c.zip, city: c.city, peppol_identifier: '', phone: c.phone, email: c.email, comment: c.comment, differe: false, remise: c.personal_discount_percent }), { id: P.sel }); break; }
      case 'p-entreprise-ok': ecrire({ action: 'entreprise', id: m.id, champs: m.f }, () => { P.sel = null; P.fiche = null; E.d = null; st.onglet = 'b2b'; memo('pcl-onglet:' + st.shop, 'b2b'); lireParticuliers(true); return lireEntreprises(true).then(() => lireFiche(E, m.id)); }); break;
      case 'p-supprimer': ouvrir('p-supprimer', {}, { id: P.sel, nom: P.fiche.client.nom }); break;
      case 'p-supprimer-ok': ecrire({ action: 'supprimer', id: m.id }, () => { if (m.entreprise) { E.sel = null; E.fiche = null; return lireEntreprises(true); } P.sel = null; P.fiche = null; return lireParticuliers(true); }); break;
      case 'e-supprimer': ouvrir('p-supprimer', {}, { id: E.sel, nom: E.fiche.client.nom, entreprise: true }); break;
      // Après une écriture incertaine : la fenêtre se ferme, tout se relit (ce qui est passé se voit).
      case 'relire-apres': st.mo = null; st.b.det = {};
        if (st.onglet === 'b2c' && P.sel) { lireParticuliers(true).then(() => lireFiche(P, P.sel)); } else if (st.onglet === 'b2b' && E.sel) { lireEntreprises(true).then(() => lireFiche(E, E.sel)); } else { charger(true); }
        break;
      case 'tva': verifierTva(); break;
      // Entreprises
      case 'e-incompl': E.incompl = !E.incompl; rendre(); break;
      case 'e-score': E.score = v; rendre(); break;
      case 'e-tri': { const d0 = TRI[v] ? TRI[v][1] : 1; E.tri = E.tri && E.tri.k === v ? { k: v, sens: -E.tri.sens } : { k: v, sens: d0 }; rendre(); break; }
      case 'e-raz': Object.assign(E, { q: '', score: '', ca: '', freq: '', incompl: false, tri: null }); rendre(); break;
      case 'e-freq': E.freq = v; rendre(); break;
      case 'e-sel': lireFiche(E, id); break;
      case 'ac-e': lireFiche(E, id); montrer('.pcl-fiche'); break;   // « À corriger » : la fiche, encadrée un instant
      // Les impayés de la fiche : Factures, la même lecture ; la relance y est celle de Factures (doublon 8, 03/12/2026).
      case 'e-relancer': case 'e-factures': if (st.aller && E.fiche) { st.aller('factures', { onglet: 'emises', client: { id: E.fiche.client.id, nom: E.fiche.client.nom }, relancer: act === 'e-relancer' }); } break;
      case 'e-offre': { const c = E.d.entreprises.find(x => x.id === id) || {}; offre({ id, nom: c.nom || (E.fiche && E.fiche.client.nom), b2b: true, ville: c.ville }); break; }
      case 'e-ajouter': ouvrir('e-ajouter', { tax_number: '', company_name: '', street: '', street_number: '', zip: '', city: '', phone: '', email: '' }); break;
      case 'e-ajouter-ok': { const w = m.assistant;
        // Depuis l'étape 1 de l'assistant : la société créée y est choisie (la liste des sociétés se relit), l'assistant reste ouvert.
        if (w) { ecrire({ action: 'creer', entreprise: true, champs: m.f }, d => { lireEntreprises(true); B.options = null; return lireOptions().then(o => { if (B.w === w) { w.opt = o; choisirSociete(w, d.id, { name: m.f.company_name, tax_number: String(m.f.tax_number || '').replace(/[\s.\-]+/g, '').toUpperCase() }); } rendre(); }); }); break; }
        ecrire({ action: 'creer', entreprise: true, champs: m.f }, d => lireEntreprises(true).then(() => d.id ? lireFiche(E, d.id) : null)); break; }
      case 'e-base': ouvrirBase(); break;
      // Seuls les champs changés partent : les conditions (compte du magasin seul) ne partent que si on les a changées.
      case 'e-base-ok': { const ch = change2(m.f, m.depart); if (!Object.keys(ch).length) { st.mo = null; rendre(); break; }
        ecrire({ action: 'modifier', id: m.id, champs: ch }, () => lireEntreprises(true).then(() => lireFiche(E, m.id))); break; }
      case 'e-profil': ouvrirProfil(); break;
      case 'e-profil-ok': enregistrerProfil(m); break;
      case 'e-vies': reprendreVies(); break;
      case 'e-cmd': if (E.cmdOuv === id) { E.cmdOuv = null; rendre(); } else { E.cmdOuv = id; rendre(); lireCommande(id); } break;
      case 'e-ticket': if (st.aller) { st.aller('caisse', { onglet: 'tickets', ticket: id }); } break;
      // Bureaux
      case 'b-statut': B.statut = v; rendre(); break;
      case 'b-sel': B.entre = !B.sel; B.sel = id; B.pdf = null; B.hautTiroir = 0; rendre(); break;
      case 'b-fermer': B.sel = null; B.pdf = null; rendre(); break;
      case 'b-pas': { const q = B.q.trim().toLowerCase(), L = B.d.data.bureaux.filter(b => (!B.statut || b.statut === B.statut) && (!q || [b.nom, b.societe, b.tva, b.ville, b.contact].join(' ').toLowerCase().includes(q)));
        const k = L.findIndex(x => x.id === B.sel) + (+v); if (L[k]) { B.sel = L[k].id; B.pdf = null; B.hautTiroir = 0; rendre(); } break; }
      case 'b-aller': { const c = st.el.querySelector('.pcl-tir-corps'), x = st.el.querySelector('#pcl-sec-' + v); if (c && x) { c.scrollTo({ top: x.offsetTop - c.offsetTop - 8, behavior: 'smooth' }); } if (v === 'inviter') { setTimeout(() => { const i = st.el.querySelector('#pcl-inv'); if (i) { i.focus(); } }, 350); } break; }
      case 'b-site': lireOptions().then(() => ouvrir('b-site', { name: '', address: '', postal_code: '', city: '', building: '', floor: '', access_minutes: '', route_id: '' }, { id: B.sel })); break;
      case 'b-site-ok': { const f = m.f; if (!String(f.address || '').trim()) { m.err = 'L’adresse est attendue.'; rendre(); break; } m.busy = true; m.err = null; rendre();
        const b = B.d.data.bureaux.find(x => x.id === m.id) || {};
        if (m.sid) {
          // Modifier un site (audit B 13) : seuls les champs changés ; une adresse changée perd sa place sur la carte (comme le panel).
          const ch = {}; ['name', 'address', 'postal_code', 'city', 'building', 'floor', 'notes', 'country'].forEach(k => { if (String(f[k] == null ? '' : f[k]).trim() !== String(m.depart[k] == null ? '' : m.depart[k]).trim()) { ch[k] = String(f[k] == null ? '' : f[k]).trim(); } });
          if (String(f.access_minutes) !== String(m.depart.access_minutes)) { ch.access_minutes = f.access_minutes === '' ? null : Number(f.access_minutes); }
          if (String(f.route_id) !== String(m.depart.route_id)) { ch.route_id = f.route_id ? Number(f.route_id) : null; }
          if (['address', 'postal_code', 'city', 'country'].some(k => k in ch)) { Object.assign(ch, f.place_id ? { place_id: f.place_id, street: f.street, street_number: f.street_number, latitude: f.latitude, longitude: f.longitude } : { place_id: '', latitude: null, longitude: null, street: '', street_number: '' }); }
          if (!Object.keys(ch).length) { st.mo = null; rendre(); break; }
          ecrireBureau('PATCH', '/' + m.id + '/sites/' + m.sid, ch, () => relireBureau('Site enregistré.')); break;
        }
        ecrireBureau('POST', '/' + m.id + '/sites', { name: String(f.name || '').trim() || b.nom, address: String(f.address).trim(), postal_code: String(f.postal_code || '').trim(), city: String(f.city || '').trim(), building: String(f.building || '').trim(), floor: String(f.floor || '').trim(),
          country: f.country || 'BE', access_minutes: f.access_minutes === '' ? null : Number(f.access_minutes), route_id: f.route_id ? Number(f.route_id) : null, is_default: !b.sites, active: true,
          ...(f.place_id ? { place_id: f.place_id, street: f.street, street_number: f.street_number, latitude: f.latitude, longitude: f.longitude } : {}) },
          () => { st.mo = null; B.det = {}; B.pdf = { texte: 'Site ajouté.' }; lireBureaux(); }); break; }
      case 'b-livraison': { const s = (detDe('/delivery-settings') || {}).data || {}; lireOptions().then(() => ouvrir('b-livraison', { route_id: s.route && s.route.id || s.route_id || '', delivery_window_start: String(s.delivery_window_start || '').slice(0, 5), delivery_window_end: String(s.delivery_window_end || '').slice(0, 5),
        cutoff_time: String(s.cutoff_time || '').slice(0, 5), cutoff_days_before: String(s.cutoff_days_before || 0), drop_minutes: String(s.drop_minutes || 5) }, { id: B.sel })); break; }
      case 'b-livraison-ok': { const f = m.f; m.busy = true; m.err = null; rendre();
        ecrireBureau('PUT', '/' + m.id + '/delivery-settings', { route_id: f.route_id ? Number(f.route_id) : null, delivery_window_start: f.delivery_window_start || null, delivery_window_end: f.delivery_window_end || null,
          cutoff_time: f.cutoff_time || null, cutoff_days_before: Number(f.cutoff_days_before), drop_minutes: Number(f.drop_minutes) }, () => { st.mo = null; delete B.det[B.sel + '/delivery-settings']; rendre(); }); break; }
      case 'b-inviter': { const i = st.el.querySelector('#pcl-inv'), mail = i ? i.value.trim() : ''; if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(mail)) { B.pdf = { err: 'Une adresse e-mail valide est attendue.' }; rendre(); break; }
        ecrireBureau('POST', '/' + B.sel + '/members/invite', { email: mail, locale: 'fr' }, () => { B.pdf = { texte: 'Invitation envoyée à ' + mail + '.' }; delete B.det[B.sel + '/invite']; delete B.det[B.sel + '/members']; rendre(); }); break; }
      case 'b-lien': ecrireBureau('POST', '/' + B.sel + '/invite', {}, () => { delete B.det[B.sel + '/invite']; rendre(); }); break;
      case 'b-lien-retirer': if (window.confirm('Retirer le lien d’invitation ? Les personnes déjà inscrites le restent.')) { ecrireBureau('DELETE', '/' + B.sel + '/invite', null, () => { delete B.det[B.sel + '/invite']; rendre(); }); } break;
      // L'assistant
      case 'w-ouvrir': B.w = nouvelAssistant({}); B.entre = true; rendre(); lireOptions().then(o => { if (B.w) { B.w.opt = o; rendre(); } }); break;
      case 'w-fermer': { const w = B.w, f = w.f; if ((f.name || f.contact_name || w.sites.some(x => x.address)) && !window.confirm('Abandonner ce bureau ? Ce qui est saisi sera perdu.')) { break; } B.w = null; st.geo = {}; rendre(); break; }
      case 'w-retour': B.w.etape--; B.w.err = null; B.w.ok = null; B.hautTiroir = 0; rendre(); break;
      case 'w-aller': if (+v <= B.w.etape) { B.w.etape = +v; B.w.err = null; B.w.ok = null; B.hautTiroir = 0; rendre(); } break;
      case 'w-suivant': { const e = assistantValide(B.w); B.w.err = e; B.w.ok = null; if (!e) { B.w.etape++; B.hautTiroir = 0; } rendre(); break; }
      // « Créer une tournée » (03/12/2026)
      case 't-ouvrir': ouvrirTournee(+a.dataset.i); break;
      case 't-aller': if (+v < m.etape) { m.etape = +v; m.err = null; rendre(); } break;
      case 't-retour': m.etape--; m.err = null; rendre(); break;
      case 't-suivant': { const e = tValide(m); m.err = e; if (!e) { m.etape++; if (m.etape === 4) { tApercu(); break; } } rendre(); break; }
      case 't-couleur': m.f.color = v; rendre(); break;
      case 't-recopier': { const on = tJoursOn(m), H0 = on.length ? m.jours[on[0]] : null; if (H0) { on.slice(1).forEach(n => { Object.assign(m.jours[n], { de: H0.de, a: H0.a, lim: H0.lim, avant: H0.avant, cap: H0.cap, plus: (H0.plus || []).map(X => Object.assign({}, X)) }); }); } rendre(); break; }
      case 't-creneau-plus': { const H = m.jours[+v]; if (H && (H.plus || []).length < 5) { const D = tCreneaux(H).slice(-1)[0]; H.plus = (H.plus || []).concat({ de: '', a: '', lim: D.lim, avant: D.avant, cap: '' }); } rendre(); break; }
      case 't-creneau-moins': { const [n, j] = String(v).split('|').map(Number), H = m.jours[n]; if (H && H.plus) { H.plus.splice(j, 1); } rendre(); break; }
      case 't-ferm-plus': m.fermetures.push({ date: '', kind: 'holiday', reason: '' }); rendre(); break;
      case 't-ferm-retirer': m.fermetures.splice(+a.dataset.i, 1); rendre(); break;
      case 't-cp': { const L = String(m.f.postcodes || '').split(','); L[L.length - 1] = ' ' + v; m.f.postcodes = L.join(',').replace(/^\s+/, '') + ', '; m.cp = null; rendre();
        const i = st.el.querySelector('#pcl-c-m-postcodes'); if (i) { i.focus(); i.setSelectionRange(i.value.length, i.value.length); } break; }
      case 't-point': { const p = tPoints(m).find(x => String(x.id) === String(m.f.point)); if (p) { m.arrets.push({ id: +p.id, name: p.name || '', address: p.address || '' }); m.f.point = ''; tApercu(); } break; }
      case 't-point-retirer': m.arrets.splice(+a.dataset.i, 1); tApercu(); break;
      case 't-apercu': tApercu(); break;
      case 't-ordre': { const O = m.apercu && m.apercu.ordre; if (Array.isArray(O) && !m.assistant && O.length === m.arrets.length) { m.arrets = O.map(i => m.arrets[i]); m.f.optimiser = false; tApercu(); } break; }
      case 't-creer': tCreer(); break;
      case 'w-logo-retirer': B.w.logo = null; B.w.logoErr = null; rendre(); break;
      case 'geo-place': geoChoisir(a.dataset.cle, a.dataset.id); break;
      case 'dev-traitees': B.devTraitees = !B.devTraitees; rendre(); break;
      case 'hz-f': B.hzF = v; rendre(); break;
      case 'hz-creer': { const x = B.hz && B.hz.lignes.find(l => hzCle(l) === a.dataset.cle); if (!x) { break; }
        // L'assistant « Ajouter un bureau », pré-rempli de la demande ; la société se choisit seule si elle est déjà cliente.
        const w = nouvelAssistant({});
        Object.assign(w.f, { name: x.societe || '', segment: 'corporate', contact_email: x.email || '' });
        Object.assign(w.sites[0], { postal_code: x.cp || '', city: x.ville || '' });
        w.horsZone = x.copie && x.copie.statut !== 'reprise' ? x.copie.id : null; w.horsZoneTfb = x.tfb && x.tfb.statut !== 'closed' ? x.tfb.id : null; w.societe = x.societe || '';
        B.w = w; B.devSel = null; B.sel = null; B.entre = true; rendre();
        lireOptions().then(o => { if (B.w === w) { w.opt = o; choisirSociete(w); rendre(); } }); break; }
      case 'w-societe': { const w = B.w, f = w.f, s0 = w.sites[0] || {};
        ouvrir('e-ajouter', { tax_number: f.tax_number || '', company_name: w.societe || f.name || '', street: '', street_number: '', zip: s0.postal_code || '', city: s0.city || '', phone: f.contact_phone || '', email: f.contact_email || '' }, { assistant: w }); break; }
      case 'hz-effacer': if (window.confirm('Effacer cette copie du cockpit ? Si TF Buddy a reçu l’original, il y reste.')) {
        B.hzBusy = a.dataset.cle; B.hzMsg = null; rendre();
        envoyer('/dashboard/bureaux-dev/effacer', { id }).then(() => { B.hzMsg = { texte: 'Copie effacée du cockpit.' }; return lireDev(); })
          .catch(e => { B.hzMsg = { err: e.message }; }).finally(() => { B.hzBusy = null; rendre(); }); } break;
      case 'hz-renvoyer': B.hzBusy = a.dataset.cle; B.hzMsg = null; rendre();
        envoyer('/dashboard/bureaux-dev/renvoyer', { id }).then(() => { B.hzMsg = { texte: 'Demande remise à TF Buddy.' }; return lireDev(); })
          .catch(e => { B.hzMsg = { err: e.message }; }).finally(() => { B.hzBusy = null; rendre(); }); break;
      case 'bxd-ouvrir': ouvrirDemande(a.dataset.src, id); break;
      case 'bxd-fermer': B.bxdSel = null; rendre(); break;
      case 'dev-sel': B.devSel = id; B.entre = true; B.devMsg = null; B.sel = null; rendre(); if (B.d && B.d.ok) { lireOptions().then(rendre); } break;
      case 'dev-fermer': B.devSel = null; B.devMsg = null; rendre(); break;
      case 'dev-bureau': B.devSel = null; B.sel = id; B.entre = true; rendre(); break;
      case 'dev-valider': { const v2 = sel => (st.el.querySelector(sel) || {}).value || '', r = st.el.querySelector('input[name="pcl-dv-statut"]:checked');
        // Les champs lus AVANT le rendu (05/12/2026, audit complet, part 6, B2) : le rendu remettait le nom, la TVA et la
        // tournée d'origine, et c'est eux qui partaient. La saisie est gardée (B.devF) tant que la demande est ouverte.
        const corpsV = { id: B.devSel, nom: v2('#pcl-dv-nom'), tva: v2('#pcl-dv-tva'), route_id: v2('#pcl-dv-route'), statut: r ? r.value : 'active' };
        B.devF = corpsV; B.devBusy = true; B.devMsg = null; rendre();
        envoyer('/dashboard/bureaux-dev/valider', corpsV)
          .then(d => { B.devMsg = { texte: 'Bureau créé dans TF Buddy' + (d.statut === 'pending' ? ' (en attente)' : '') + (d.notes && d.notes.length ? ' — ' + d.notes.join(' ; ') : '') + '.' }; B.det = {}; change(); return Promise.all([lireDev(), lireBureaux()]).then(() => { if (d.officeId) { B.devSel = null; B.sel = d.officeId; B.entre = true; B.pdf = { texte: 'Bureau créé depuis la demande.' }; } }); })
          .catch(e => { B.devMsg = { err: e.message }; }).finally(() => { B.devBusy = false; rendre(); }); break; }
      case 'dev-refuser': if (window.confirm('Refuser ce bureau ? La personne et la société restent dans TF Buddy ; le bureau ne sera pas créé.')) {
        envoyer('/dashboard/bureaux-dev/refuser', { id: B.devSel }).then(() => { B.devSel = null; return lireDev(); }).catch(e => { B.devMsg = { err: e.message }; rendre(); }); } break;
      case 'dev-questionnaire': { const q = B.dev.questionnaire; ouvrir('dev-questionnaire', { actif: q.actif, titre: q.titre, message: q.message, promo: q.promo || '', regenerer: false }); break; }
      case 'dev-copier': { const tous = st.el.querySelectorAll('#pcl-q-url'), i = st.mo ? tous[tous.length - 1] : tous[0]; const t = i ? i.value : ''; (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).catch(() => { if (i) { i.select(); document.execCommand('copy'); } }).finally(() => { if (st.mo) { st.mo.copie = true; } else { st.b.lienCopie = String(st.b.lienShop || (st.b.dev && st.b.dev.shop)); } rendre(); }); break; }
      case 'lien-qr': telechargerQr(a.dataset.shop); break;
      case 'dev-questionnaire-ok': { m.busy = true; m.err = null; rendre();
        envoyer('/dashboard/bureaux-dev/questionnaire', { actif: !!m.f.actif, titre: m.f.titre, message: m.f.message, promo: m.f.promo ? Number(m.f.promo) : null, regenerer: !!m.f.regenerer })
          .then(d => { B.dev = d; st.mo = null; rendre(); }).catch(e => { if (st.mo) { m.busy = false; m.err = e.message; } rendre(); }); break; }
      case 'w-creer': creerBureau(); break;
      case 'w-jour': { const n = +v, J = B.w.jours; B.w.jours = J.includes(n) ? J.filter(x => x !== n) : J.concat(n).sort(); rendre(); break; }
      case 'w-site-plus': B.w.sites.push({ name: '', address: '', postal_code: '', city: '', building: '', floor: '', country: 'BE', route_id: '', access_minutes: '', notes: '', delivery_site_id: null }); rendre(); break;
      case 'w-site-retirer': B.w.sites.splice(+a.dataset.i, 1); rendre(); break;
      case 'w-site-existant': { const s = (B.w.opt.delivery_sites || []).find(x => String(x.id) === String(B.w.f.site_existant)); if (s) { const vide0 = B.w.sites.length === 1 && !B.w.sites[0].address; const n = { name: s.name || '', address: s.address || '', postal_code: s.postal_code || '', city: s.city || '', building: '', floor: '', country: s.country || 'BE', route_id: s.route_id || '', access_minutes: s.access_minutes == null ? '' : s.access_minutes, notes: '', delivery_site_id: +s.id }; if (vide0) { B.w.sites[0] = n; } else { B.w.sites.push(n); } rendre(); } break; }
      case 'w-dep-pre': { const i = B.w.deps.findIndex(d => d.name === v); if (i >= 0) { B.w.deps.splice(i, 1); } else { B.w.deps.push({ name: v, headcount: null }); } rendre(); break; }
      case 'w-dep': { const f = B.w.f; if (f.dep_nom.trim()) { B.w.deps.push({ name: f.dep_nom.trim(), headcount: f.dep_n === '' ? null : Number(f.dep_n) }); f.dep_nom = ''; f.dep_n = ''; rendre(); } break; }
      case 'w-dep-retirer': B.w.deps.splice(+a.dataset.i, 1); rendre(); break;
      case 'w-bon': { const n = Number(B.w.f.voucher); if (n && !B.w.vouchers.includes(n)) { B.w.vouchers.push(n); rendre(); } break; }
      case 'w-bon-retirer': B.w.vouchers.splice(+a.dataset.i, 1); rendre(); break;
      case 'w-pers': { const f = B.w.f; if (f.st_nom.trim() && /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.st_mail.trim())) { B.w.staff.push({ name: f.st_nom.trim(), email: f.st_mail.trim(), client_id: null }); f.st_nom = ''; f.st_mail = ''; B.w.err = null; } else { B.w.err = 'Un nom et un e-mail valide.'; } rendre(); break; }
      case 'w-pers-retirer': B.w.staff.splice(+a.dataset.i, 1); rendre(); break;
      case 'w-csv': { const L = String(B.w.f.csv || '').split(/\r?\n/).map(l => l.trim()).filter(Boolean).map(l => l.split(/[;,]/).map(x => x.trim().replace(/^"|"$/g, '')));
        const bad = L.filter(x => x.length !== 2 || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(x[1]));
        if (bad.length) { B.w.err = bad.length + ' ligne(s) illisible(s) : « nom;email » attendu.'; } else { L.forEach(([n, e]) => { if (!B.w.staff.some(p => p.email.toLowerCase() === e.toLowerCase())) { B.w.staff.push({ name: n, email: e, client_id: null }); } }); B.w.f.csv = ''; B.w.err = null; }
        rendre(); break; }
      // Analyse
      case 'a-pas': { const d = new Date(A.annee, A.mois - 1 + (+v), 1), auj = new Date(); if (d > auj) { break; } A.annee = d.getFullYear(); A.mois = d.getMonth() + 1; A.d = null; lireAnalyse(); break; }
      case 'a-metrique': A.metrique = v; rendre(); break;
      case 'a-an': { const y = +v; A.anG = y === A.annee ? null : y; if (A.anG && !(A.dG && A.dG.annee === y)) { A.dG = null; rendre(); lireAnneeGraphique(y); } else { rendre(); } break; }
    }
  }
  function majResume() { const r = st.el.querySelector('#pcl-ass-resume'); if (r && st.b.w) { r.outerHTML = resumeAssistant(); } }
  function saisie(ev) {
    const t = ev.target;
    if (t.dataset && t.dataset.nId !== undefined) { if (ev.type === 'change' && st.mo && st.mo.exclus) { st.mo.exclus[t.dataset.nId] = !t.checked; rendre(); } return; }
    if (t.id === 'pcl-pq') { st.p.q = t.value; clearTimeout(tRech); tRech = setTimeout(() => lireParticuliers(), 300); return; }
    if (t.id === 'pcl-eq') { st.e.q = t.value; rendre(); return; }
    if (t.dataset && t.dataset.chg === 'e-ca') { if (ev.type === 'change') { st.e.ca = t.value; rendre(); } return; }
    // Le classement d'une entreprise (lot 4) : les cases des centres d'intérêt et des départements.
    if (t.dataset && t.dataset.at && st.mo && st.mo.at) { if (ev.type === 'change') { const L = st.mo.at[t.dataset.at], n = +t.dataset.v; st.mo.at[t.dataset.at] = t.checked ? L.concat(n) : L.filter(x => x !== n); } return; }
    if (t.id === 'pcl-bq') { st.b.q = t.value; rendre(); return; }
    if (t.id === 'pcl-hzq') { if (ev.type === 'input') { st.b.hzQ = t.value; rendre(); } return; }   // pas au « change » d'un blur : il arrive pendant le rendu
    if (t.dataset && t.dataset.hzStatut !== undefined) { if (ev.type === 'change') { hzStatut(+t.dataset.id, t.value, t); } return; }
    if (t.dataset && t.dataset.lienShop !== undefined && ev.type === 'change') { st.b.lienShop = t.value; st.b.lienCopie = null; rendre(); return; }
    if (t.dataset && t.dataset.logo && ev.type === 'change') { logoLire(t.files && t.files[0]); return; }
    if (st.mo && st.mo.type === 't-tournee' && t.dataset) {
      const m = st.mo;
      if (t.dataset.tj) { const J = m.jours[+t.dataset.tj], H = J && t.dataset.hi ? (J.plus || [])[+t.dataset.hi - 1] : J; if (H) { H[t.dataset.k] = t.type === 'checkbox' ? t.checked : t.value; if (t.dataset.k === 'on') { rendre(); } } return; }
      if (t.dataset.tf != null) { const F = m.fermetures[+t.dataset.tf]; if (F) { F[t.dataset.k] = t.value; } return; }
      if (t.dataset.f === 'postcodes' && ev.type === 'input') { m.f.postcodes = t.value; tCodes(t.value); return; }
      if (t.dataset.f === 'optimiser' && ev.type === 'change') { m.f.optimiser = t.checked; tApercu(); return; }
    }
    if (st.mo && t.dataset && /^b-/.test(st.mo.type)) {
      const m = st.mo, d = t.dataset;
      if (d.bcP !== undefined) { m.sel[d.bcP] = t.checked; rendre(); return; }
      if (d.boP !== undefined) { m.items[d.boP] = Object.assign(m.items[d.boP] || { r: '' }, { on: t.checked }); rendre(); return; }
      if (d.boR !== undefined) { (m.items[d.boR] = m.items[d.boR] || { on: true }).r = t.value; if (ev.type === 'change') { rendre(); } return; }
      if (d.bbO !== undefined) { m.offres[d.bbO] = t.checked; return; }
      if (d.carte !== undefined) { const r = m.rows[+d.carte]; if (r) { r[d.k] = d.k === 'code' ? t.value.toUpperCase() : t.value; } return; }
      if (d.f === 'q' && (m.type === 'b-catalogue' || m.type === 'b-offre')) { m.f.q = t.value; rendre(); return; }
      if (d.f === 'mode' && m.type === 'b-cartes' && ev.type === 'change') { m.f.mode = t.value; rendre(); return; }
    }
    if (!t.dataset || !t.dataset.f) { return; }
    const val = t.type === 'checkbox' ? t.checked : t.value;
    const ou = t.dataset.ou;
    if (ou && ev.type === 'input') { if (t.dataset.f === 'address') { geoChercher(ou, val); } else if (t.dataset.f === 'postal_code') { geoCodePostal(ou, val); } }
    if (ou && ou[0] === 's' && st.b.w) { const s = st.b.w.sites[+ou.slice(1)]; if (s) { s[t.dataset.f] = val; } majResume(); return; }
    if (st.onglet === 'bur' && st.b.w && !st.mo) {
      st.b.w.f[t.dataset.f] = val;
      // Une société choisie à la main : sa TVA suit (la TVA d'une société choisie d'office ne doit pas rester).
      if (t.dataset.f === 'id_company_client' && val) { choisirSociete(st.b.w, val); rendre(); return; }
      majResume(); return;
    }
    if (st.mo) { st.mo.f[t.dataset.f] = val; }
  }
  /** La frise au clavier (28/11/2026) : Entrée ou Espace ouvre le ticket du dernier passage, puis ‹ › s'y promènent. */
  function clavierFrise(ev) {
    const a = ev.target.closest && ev.target.closest('[data-act="p-fid-frise"]');
    if (!a || (ev.key !== 'Enter' && ev.key !== ' ')) { return; }
    const id = +a.dataset.id, x = fidDe(id);
    if (!x || !x.c.jours.length) { return; }
    ev.preventDefault(); lireTicket(id, x.c.jours[x.c.jours.length - 1]);
  }
  document.addEventListener('keydown', ev => {
    if (ev.key !== 'Escape' || !st.el || !document.body.contains(st.el)) { return; }
    if (st.mo && st.mo.prog && !st.mo.fin) { return; }   // un nettoyage en cours ne se ferme pas d'un geste
    if (st.mo && st.mo.type === 't-tournee' && st.mo.etape > 1) { return; }   // ni une tournée saisie sur plusieurs étapes (la croix la ferme)
    if (st.mo) { st.mo = null; rendre(); } else if (st.onglet === 'b2c' && st.f.sel) { st.f.sel = null; rendre(); } else if (st.onglet === 'bur' && st.b.bxdSel && !st.b.w) { st.b.bxdSel = null; rendre(); } else if (st.onglet === 'bur' && st.b.devSel && !st.b.w) { st.b.devSel = null; st.b.devMsg = null; rendre(); } else if (st.onglet === 'bur' && st.b.sel && !st.b.w) { st.b.sel = null; st.b.pdf = null; rendre(); }
  });

  /** Vendre › Clients : l'onglet gardé, ou Entreprises B2B (« bur », l'ancien onglet Bureaux, n'en est plus un). */
  const ongletGarde = o => { const on = o.onglet || memo('pcl-onglet:' + st.shop); return ['b2c', 'b2b', 'an'].includes(on) ? on : 'b2b'; };
  window.DashClients = {
    racine(shop, o) {
      o = o || {};
      st.aller = o.aller || st.aller; st.nomShop = o.nomShop || st.nomShop; st.api = o.apiBase || st.api; st.titre = o.titre !== false;
      const mode = ['bureaux', 'tournee'].includes(o.mode) ? o.mode : 'complet', neuf = !st.el || st.shop !== String(shop), avant = st.mode;
      st.onChange = o.onChange || null;
      if (neuf) {
        const auj = new Date();
        Object.assign(st, { shop: String(shop), mo: null });
        st.p = { q: '', filtre: '', compte: '', d: null, err: null, lecture: false, sel: null, fiche: null, ficheErr: null };
        st.f = { shop: null, d: null, err: null, lecture: false, vue: st.f.vue, sel: null, tk: {} };
        st.e = { d: null, err: null, lecture: false, q: '', score: '', ca: '', freq: '', incompl: false, sel: null, fiche: null, ficheErr: null, tri: null, cmd: {}, cmdOuv: null };
        st.b = { d: null, err: null, lecture: false, q: '', statut: '', sel: null, ong: 'livraison', det: {}, options: null, w: null, pdf: null, dev: null, devErr: null, bxd: null, bxdSel: null, devSel: null, devMsg: null, devBusy: false, devTraitees: false };
        st.a = { annee: auj.getFullYear(), mois: auj.getMonth() + 1, d: null, err: null, lecture: false, metrique: 'ventes', anG: null, dG: null };
        st.el = document.createElement('div'); st.el.className = 'pcl';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie); st.el.addEventListener('keydown', clavierFrise);
      }
      st.mode = mode;
      if (mode === 'bureaux') { st.onglet = 'bur'; } else if (mode === 'complet' && (neuf || st.onglet === 'bur' || avant !== 'complet')) { st.onglet = ongletGarde(o); }
      // Changer de page ferme les fenêtres et l'assistant de l'autre page (pas la fiche d'un bureau ouverte depuis Livraison).
      if (!neuf && mode !== avant) { st.mo = null; if (mode !== 'bureaux') { st.b.w = null; st.b.devSel = null; st.b.bxdSel = null; } }
      if (neuf || mode !== avant) { rendre(); charger(); } else { rendre(); }
      // Un client trouvé par la recherche de la barre du haut (module 14, 03/12/2026) : Particuliers, sa fiche ouverte.
      if (mode === 'complet' && o.client && /^\d+$/.test(String(o.client))) { st.onglet = 'b2c'; lireFiche(st.p, +o.client); }
      // Une entreprise (04/12/2026 ; le lien « compléter la fiche » de Factures) : {id, entreprise: true, completer: true} —
      // Entreprises B2B, sa fiche ouverte ; `completer` ouvre « Données de base ».
      else if (mode === 'complet' && o.client && typeof o.client === 'object' && o.client.entreprise && /^\d+$/.test(String(o.client.id))) {
        const id = +o.client.id, E = st.e;
        st.onglet = 'b2b'; memo('pcl-onglet:' + st.shop, 'b2b');
        if (!E.d && !E.lecture) { lireEntreprises(); }
        lireFiche(E, id).then(() => { if (o.client.completer && E.sel === id && E.fiche) { ouvrirBase(); } });
      }
      return st.el;
    },
    relire() { if (st.el) { charger(true); } },
    /** Livraison › Bureaux › « Ajouter un bureau » : l'assistant en sept étapes. */
    ajouterBureau() {
      if (!st.el || st.mode !== 'bureaux') { return; }
      const B = st.b; B.w = nouvelAssistant({}); B.sel = null; B.devSel = null; B.entre = true; rendre();
      lireOptions().then(op => { if (B.w) { B.w.opt = op; rendre(); } });
    },
    /** Livraison › Bureaux : la fiche d'un bureau (le tiroir), lue s'il le faut. */
    bureau(id) {
      if (!st.el || st.mode !== 'bureaux') { return; }
      const B = st.b; if (B.w) { return; }
      B.devSel = null; B.entre = B.sel !== +id; B.sel = +id; B.pdf = null; B.hautTiroir = 0; rendre();
      if (!B.d && !B.lecture) { lireBureaux(); }
    },
    /** Livraison › Tournées › « Nouvelle tournée » : l'assistant en quatre étapes, sans bureau en cours. `points` : les sites
     *  qu'on peut y mettre ({id, name, address, route_id}) ; `apres(d)` : la tournée créée ({id, nom, depart, avertissement}).
     *  Depuis « Nouveau site » : `dessus` (le tiroir s'ouvre sur celui du site), `pour` (le nom du site, qui la prendra). */
    nouvelleTournee(o) {
      if (!st.el) { return; }
      o = o || {};
      ouvrirTournee(0, { points: o.points || [], depot: o.depot || '', apres: o.apres || null, dessus: !!o.dessus, pour: o.pour || '' });
    },
  };
})();
