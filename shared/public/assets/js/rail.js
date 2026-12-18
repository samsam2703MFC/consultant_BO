/*
 * Le rail commun des portails (17/12/2026, Sam : « il faut que la structure et le rail soient les mêmes : logo, nom du
 * module, liste… », puis « ajoute les compteurs »). Spec : docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md ;
 * dessin et contenu de référence : docs/maquettes/rail-unifie/apres.html. Modèle : portails.js.
 *
 * TROIS COPIES IDENTIQUES : shared/public/assets/js/rail.js (cockpit ; le Commercial le charge par son alias),
 * formation/public/formation/rail.js (Formation et Ouvertures), trooper/public/trooper/admin/rail.js (back office de
 * Troop) — shared/bin/tests_portails.php le vérifie. Le Marketing et le CRM ont son équivalent React, Rail.tsx, au même
 * dessin (mêmes classes, même rail.css). Test : node shared/bin/tests_rail.cjs.
 *
 *   - Rail.html(def, actif) : le rail entier en chaîne HTML (un re-rendu le reconstruit tel quel), suivi du voile du
 *     tiroir. def = { portail, logo?, recherche? (HTML fourni), action? {label, href?, attrs?},
 *     groupes: [{titre, items: [{id, label, ico, href?, attrs?, n?, ext?, ecrans?, alias?}]}], compte? {nom, role, attrs?},
 *     version?, quitter? {href?, attrs?} }. Une entrée est active si son id, ou l'un de ses écrans, vaut `actif`.
 *     Un `attrs` est posé tel quel (le cockpit y met son data-h) : il vient du code, jamais d'une saisie.
 *   - Rail.boutonMenu() : le bouton « Menu » du tiroir, à poser en tête de l'en-tête de la page (caché au-dessus de
 *     1023 px).
 *   - Rail.vue(portail, ecran, api, qui?) : compte l'ouverture d'un écran (POST <api>/ecrans/vue), une fois tant qu'on
 *     reste sur cet écran ; en arrière-plan, son échec ne se voit pas.
 *   - Rail.declarer(portail, def, api) : déclare les entrées du rail (POST <api>/ecrans/rail), au plus une fois par jour
 *     et par portail, pour que l'écran « Usage des portails » montre aussi les entrées jamais ouvertes.
 *   - Le tiroir (sous 1024 px) est délégué au document : il survit aux re-rendus. Le bouton Menu l'ouvre ou le ferme ;
 *     Échap, le voile, un choix d'entrée ou une fenêtre élargie au-delà de 1023 px le ferment. Ouvert, le focus va à
 *     l'entrée active ; fermé, il revient au bouton Menu.
 */
(function (racine, fabrique) {
  'use strict';
  var R = racine && racine.Rail ? racine.Rail : fabrique(racine);
  if (racine && !racine.Rail) { racine.Rail = R; }
  if (typeof module === 'object' && module && module.exports) { module.exports = R; }
})(typeof window !== 'undefined' ? window : this, function (racine) {
  'use strict';

  var NOMS = { marketing: 'Marketing', recrutement: 'Recrutement', formation: 'Formation', ouvertures: 'Ouvertures', pilotage: 'Pilotage', agents: 'Agents IA', commercial: 'Commercial' };

  /* Les icônes linéaires du rail (DESIGN_SYSTEM §7.12 et §8.4) : les tracés d'ICO du cockpit (templates.js), puis ceux
     ajoutés par la maquette du rail unifié. Une notion = un tracé. */
  var ICO = {
    // Les tracés du cockpit (shared/public/assets/js/templates.js, ICO).
    board: 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
    cal: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
    calEd: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01',
    camp: 'M3 11l14-7v16L3 13zM7 14v5',
    offres: 'M19 5L5 19M7 7a1.5 1.5 0 1 0 .01 0M17 17a1.5 1.5 0 1 0 .01 0',
    bundles: 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
    ecran: 'M3 4h18v12H3zM8 20h8M12 16v4',
    agences: 'M4 7h16v13H4zM9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 12h18',
    analyse: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
    crm: 'M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M22 21v-2a4 4 0 0 0-3-3.9',
    fonds: 'M3 7h18v12H3zM3 7l3-4h12l3 4M16 13h.5',
    creer: 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z',
    controle: 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11',
    liens: 'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7',
    perf: 'M3 17l6-6 4 4 8-8M15 7h6v6',
    form: 'M4 4h16v16H4zM8 8h8M8 12h8M8 16h5',
    bilan: 'M3 3v18h18M7 15l4-4 3 3 5-6',
    avis: 'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z',
    messages: 'M4 4h16v12H5.17L4 17.17V4zM22 2H2v22l4-4h16V2z',
    recherche: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-5.2-5.2',
    cadenas: 'M7 11V7a5 5 0 0 1 10 0v4M5 11h14v10H5zM12 15v2',
    adresse: 'M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
    droits: 'M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21v-1a6 6 0 0 1 12 0v1M19 8v6M22 11h-6',
    journal: 'M12 8v4l3 3M3 12a9 9 0 1 0 9-9 9 9 0 0 0-9 9',
    modeles: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5',
    retour: 'M19 12H5M12 19l-7-7 7-7',
    reglages: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M14 4v4M8 10v4M16 16v4',
    balance: 'M12 3v18M7 21h10M4 7h16M4 7l-2.5 6a2.5 2.5 0 0 0 5 0zM20 7l-2.5 6a2.5 2.5 0 0 0 5 0z',
    // Ceux de la maquette du rail unifié (docs/maquettes/rail-unifie/apres.html).
    home: 'M3 11l9-8 9 8M5 9v12h14V9M10 21v-6h4v6',
    cap: 'M2 9l10-5 10 5-10 5zM6 11v5c3 2 9 2 12 0v-5M22 9v6',
    groupe: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
    poubelle: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
    euro: 'M18 6.5A7 7 0 1 0 18 17.5M4 10h10M4 14h10',
    coche: 'M4 4h16v16H4zM8 12l3 3 5-6',
    tablette: 'M6 2h12a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM11 18h2',
    etincelle: 'M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6',
    livre: 'M4 4h6a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H4zM20 4h-6a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h7z',
    rapport: 'M4 20V4h16v16zM8 16v-4M12 16V8M16 16v-6',
    aube: 'M3 18h18M7 18a5 5 0 0 1 10 0M12 3v4M4.2 10.2l1.4 1.4M18.4 11.6l1.4-1.4',
    soleil: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4',
    lune: 'M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10z',
    etoile: 'M12 3l2.6 5.6 6.1.6-4.6 4.1 1.3 6-5.4-3.1-5.4 3.1 1.3-6L3.3 9.2l6.1-.6z',
    video: 'M3 5h18v14H3zM10 9l5 3-5 3z',
    photo: 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6M15 9h.01',
    dossier: 'M3 6h6l2 2h10v11H3z',
    horloge: 'M12 7v5l3 2M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0',
    question: 'M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 1-1 1.7v.5M12 17h.01M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0',
    boucle: 'M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3',
    carte: 'M9 4l-6 2v14l6-2 6 2 6-2V4l-6 2zM9 4v14M15 6v14',
    mail: 'M3 5h18v14H3zM3 6l9 7 9-7',
    boite: 'M21 8l-9-5-9 5v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
    humeur: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM8.5 14.5c1.9 2 5.1 2 7 0M9 9.5h.01M15 9.5h.01',
    direct: 'M12 10a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7.8 7.8a6 6 0 0 0 0 8.4M16.2 7.8a6 6 0 0 1 0 8.4M5 5a10 10 0 0 0 0 14M19 5a10 10 0 0 1 0 14',
    grille: 'M3 3h18v18H3zM3 9h18M3 15h18M9 3v18M15 3v18',
    filtre: 'M3 4h18l-7 8v6l-4 2v-8z',
    globe: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18',
    signe: 'M14 3H6v18h12V7zM14 3v4h4M8 17c2-2 3 1 5-1',
    ext: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
    quitter: 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
    plus: 'M12 5v14M5 12h14',
    menu: 'M4 6h16M4 12h16M4 18h16'
  };
  // Les mêmes notions sous un second nom (la maquette dit « maison », les réglages « engrenage »).
  ICO.maison = ICO.home;
  ICO.engrenage = ICO.reglages;

  function esc(v) { return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

  /** L'icône `nom` ; une notion inconnue garde la place de l'icône (alignement des libellés), sans tracé. */
  function ico(nom) {
    var d = Object.prototype.hasOwnProperty.call(ICO, nom) ? ICO[nom] : '';
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">' + (d ? '<path d="' + d + '"/>' : '') + '</svg>';
  }
  function attrs(a) { return a ? ' ' + String(a).trim() : ''; }
  function estActive(it, actif) {
    if (actif == null || actif === '') { return false; }
    return it.id === actif || (Array.isArray(it.ecrans) && it.ecrans.indexOf(actif) >= 0);
  }

  /** Une entrée : un lien si elle a une adresse, sinon un bouton (la page le relie par son `attrs`). */
  function entree(it, actif) {
    var on = estActive(it, actif);
    var cls = 'sidebar__item' + (on ? ' is-active' : '');
    var corps = ico(it.ico) + '<span class="sidebar__item-label">' + esc(it.label) + '</span>'
      + (Number(it.n) > 0 ? '<span class="sidebar__count">' + esc(it.n) + '</span>' : '')
      + (it.ext ? '<svg class="rail__ext" viewBox="0 0 24 24" aria-hidden="true"><path d="' + ICO.ext + '"/></svg>' : '');
    var cur = on ? ' aria-current="page"' : '';
    if (it.href) {
      return '<a class="' + cls + '"' + cur + ' href="' + esc(it.href) + '"'
        + (it.ext ? ' target="_blank" rel="noopener"' : '') + attrs(it.attrs) + '>' + corps + '</a>';
    }
    return '<button type="button" class="' + cls + '"' + cur + attrs(it.attrs) + '>' + corps + '</button>';
  }

  function haut(def) {
    var h = '<div class="rail__haut"><div class="sidebar__head"><img class="sidebar__logo" src="' + esc(def.logo || 'img/logo.png') + '" alt="L’Atelier By"></div>';
    if (racine && racine.Portails && typeof racine.Portails.html === 'function') { h += racine.Portails.html(def.portail); }
    if (def.recherche) { h += def.recherche; }
    var a = def.action;
    if (a && a.label) {
      var corps = ico('plus') + esc(a.label);
      h += a.href
        ? '<a class="sidebar__action rail__action" href="' + esc(a.href) + '"' + attrs(a.attrs) + '>' + corps + '</a>'
        : '<button type="button" class="sidebar__action rail__action"' + attrs(a.attrs) + '>' + corps + '</button>';
    }
    return h + '</div>';
  }

  function bas(def) {
    var c = def.compte;
    var q = def.quitter;
    var h = '<div class="rail__bas">';
    if (c || q) {
      h += '<div class="rail__compte">';
      var txt = '<span class="rail__compte__nom">' + esc(c && c.nom) + '</span><span class="rail__compte__role">' + esc(c && c.role) + '</span>';
      h += c && c.attrs
        ? '<button type="button" class="rail__compte__txt"' + attrs(c.attrs) + '>' + txt + '</button>'
        : '<div class="rail__compte__txt">' + txt + '</div>';
      if (q) {
        var svg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + ICO.quitter + '"/></svg>';
        var lbl = ' data-rail="quitter" title="Se déconnecter" aria-label="Se déconnecter"';
        h += q.href
          ? '<a class="rail__quitter" href="' + esc(q.href) + '"' + lbl + attrs(q.attrs) + '>' + svg + '</a>'
          : '<button type="button" class="rail__quitter"' + lbl + attrs(q.attrs) + '>' + svg + '</button>';
      }
      h += '</div>';
    }
    var nom = NOMS[def.portail] || def.portail || '';
    h += '<span class="rail__version">' + esc(nom + (def.version ? ' · v' + def.version : '')) + '</span>';
    return h + '</div>';
  }

  /** Le rail du portail `def.portail`, l'entrée `actif` allumée, puis le voile du tiroir. */
  function html(def, actif) {
    def = def || {};
    var nom = NOMS[def.portail] || def.portail || '';
    var groupes = (def.groupes || []).map(function (g) {
      return '<div class="sidebar__group"><div class="sidebar__group-label">' + esc(g.titre) + '</div>'
        + (g.items || []).map(function (it) { return entree(it, actif); }).join('') + '</div>';
    }).join('');
    return '<nav class="sidebar rail" data-rail="' + esc(def.portail) + '" aria-label="Navigation ' + esc(nom) + '">'
      + haut(def) + '<div class="sidebar__groups rail__groupes">' + groupes + '</div>' + bas(def) + '</nav>'
      + '<div class="rail-voile" data-rail="voile"></div>';
  }

  /** Le bouton Menu ; rendu pendant que le tiroir est ouvert (un re-rendu de la page), il le dit (aria-expanded). */
  function boutonMenu() {
    var d = racine && racine.document;
    var on = !!(d && d.documentElement && d.documentElement.classList && d.documentElement.classList.contains('rail-ouvert'));
    return '<button type="button" class="rail-menu" data-rail="menu" aria-label="Menu" aria-expanded="' + (on ? 'true' : 'false') + '">'
      + '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + ICO.menu + '"/></svg></button>';
  }

  /* --- Les compteurs ------------------------------------------------------------------------------------------- */

  /** POST JSON en arrière-plan : jamais d'exception, jamais d'attente ; rend la promesse (ou null). */
  function poster(api, route, corps) {
    try {
      if (typeof racine.fetch !== 'function') { return null; }
      var p = racine.fetch(String(api || '').replace(/\/+$/, '') + route, {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(corps)
      });
      return p && typeof p.then === 'function' ? p : null;
    } catch (e) { return null; }
  }

  var derniere = null;
  /** Compte l'écran `ecran` du portail : une fois tant que l'appel précédent portait le même écran. */
  function vue(portail, ecran, api, qui) {
    if (!portail || !ecran) { return; }
    var cle = portail === 'pilotage' ? String(ecran) : portail + '-' + ecran;
    if (derniere === cle) { return; }
    derniere = cle;
    var corps = { ecran: cle };
    if (qui) { corps.qui = String(qui); }
    var p = poster(api, '/ecrans/vue', corps);
    if (p) { p.then(null, function () { /* la mesure ne se voit pas */ }); }
  }

  function jour() {
    var d = new Date();
    return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
  }
  function stock(op, k, v) {
    try {
      var s = racine.localStorage;
      if (!s) { return null; }
      if (op === 'lire') { return s.getItem(k); }
      if (op === 'ecrire') { s.setItem(k, v); } else { s.removeItem(k); }
    } catch (e) { /* stockage fermé (navigation privée) : la mémoire de la page suffit */ }
    return null;
  }

  var declares = {};
  /**
   * Déclare les entrées du rail (sans les liens vers d'autres applications), au plus une fois par jour et par portail.
   * Un échec du réseau ou du serveur (5xx) oublie le jour : la prochaine page redéclare ; jamais deux fois par page.
   */
  function declarer(portail, def, api) {
    if (!portail || declares[portail]) { return; }
    var k = 'rail-declare-' + portail;
    var j = jour();
    if (stock('lire', k) === j) { return; }
    declares[portail] = true;
    var entrees = [];
    ((def && def.groupes) || []).forEach(function (g) {
      (g.items || []).forEach(function (it) {
        if (!it || it.ext || !it.id) { return; }
        var e = { id: String(it.id), label: String(it.label == null ? '' : it.label), groupe: String(g.titre == null ? '' : g.titre) };
        if (Array.isArray(it.ecrans) && it.ecrans.length) { e.ecrans = it.ecrans.map(String); }
        // Les écrans alias (parmi ses écrans, pas des onglets : Catalogue › anaprod) ; l'écran Usage ne leur donne une
        // ligne que s'ils sont ouverts.
        if (Array.isArray(it.alias) && it.alias.length) { e.alias = it.alias.map(String); }
        entrees.push(e);
      });
    });
    stock('ecrire', k, j);
    var oublier = function () { stock('retirer', k); };
    var p = poster(api, '/ecrans/rail', { portail: portail, entrees: entrees });
    if (!p) { oublier(); return; }
    p.then(function (r) { if (r && r.status >= 500) { oublier(); } }, oublier);
  }

  /* --- Le tiroir (sous 1024 px) -------------------------------------------------------------------------------- */

  var doc = racine && racine.document;
  function ouvert() { return doc.documentElement.classList.contains('rail-ouvert'); }
  function boutons() { return Array.prototype.slice.call(doc.querySelectorAll('[data-rail="menu"]')); }
  function basculer(on, rendreFocus) {
    doc.documentElement.classList.toggle('rail-ouvert', on);
    boutons().forEach(function (b) { b.setAttribute('aria-expanded', on ? 'true' : 'false'); });
    if (on) {
      var cible = doc.querySelector('.rail .sidebar__item.is-active') || doc.querySelector('.rail .sidebar__item');
      if (cible) { cible.focus({ preventScroll: true }); }
    } else if (rendreFocus) {
      var b = doc.querySelector('[data-rail="menu"]');
      if (b) { b.focus(); }
    }
  }
  function ferme(t, sel) { return t && typeof t.closest === 'function' ? t.closest(sel) : null; }

  if (doc && typeof doc.addEventListener === 'function') {
    doc.addEventListener('click', function (e) {
      var t = e.target;
      if (ferme(t, '[data-rail="menu"]')) { e.preventDefault(); basculer(!ouvert(), true); return; }
      if (!ouvert()) { return; }
      if (ferme(t, '.rail-voile') || ferme(t, '.rail .sidebar__item, .rail .sidebar__action')) { basculer(false, true); }
    });
    doc.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && ouvert()) { e.preventDefault(); basculer(false, true); }
    });
    if (typeof racine.addEventListener === 'function') {
      racine.addEventListener('resize', function () {
        if (ouvert() && racine.innerWidth > 1023) { basculer(false, false); }
      });
    }
  }

  return { html: html, boutonMenu: boutonMenu, ICO: ICO, ico: ico, vue: vue, declarer: declarer };
});
