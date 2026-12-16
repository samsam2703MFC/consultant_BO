/*
 * Le sélecteur des portails (12/12/2026, Sam : « Marketing · Recrutement · Formation · Pilotage », « siège seulement,
 * avec une drop list stylée design avec les 4 portails », puis « un portail spécifique pour les Agents AI »).
 * Spec : docs/superpowers/specs/2026-12-12-selecteur-portails-design.md.
 *
 * DEUX COPIES IDENTIQUES : shared/public/assets/js/portails.js (cockpit) et formation/public/formation/portails.js
 * (Formation sert ses fichiers depuis son dossier) — shared/bin/tests_portails.php le vérifie. Le CRM (dépôt
 * atelier-espace-candidat) a son équivalent React, Portails.tsx, au même dessin.
 *
 * Chargement : <script src="…/portails.js" data-api="api/cockpit"></script> (data-api relatif à la page).
 *   - Portails.html(courant) : le sélecteur à poser dans le rail (chaîne HTML ; un re-rendu le reconstruit tel quel) ;
 *   - les adresses viennent de /acces/moi (`portails`, rendu au siège seulement) : window.ACCES_PRET de la garde
 *     quand elle est chargée, sinon un appel. Sans portail (un magasin, une session absente) : rien n'est montré ;
 *   - clic, clavier (Entrée, Espace, ↑ ↓, Échap) et clic dehors sont délégués au document : ils survivent aux
 *     re-rendus. Échap ne ferme que le menu (capture, propagation arrêtée).
 */
(function () {
  'use strict';
  if (window.Portails) { return; }

  var NOMS = { marketing: 'Marketing', recrutement: 'Recrutement', formation: 'Formation', ouvertures: 'Ouvertures', pilotage: 'Pilotage', agents: 'Agents IA', commercial: 'Commercial' };
  var SIGLES = { marketing: 'M', recrutement: 'R', formation: 'F', ouvertures: 'O', pilotage: 'P', agents: 'IA', commercial: 'C' };
  // pos : où poser le menu (sous le bouton, en position fixe : le rail défile et couperait un menu plus large que lui).
  var S = { liste: null, ouvert: null, pos: null };
  var moi = document.currentScript;
  var api = new URL((moi && moi.getAttribute('data-api')) || 'api/cockpit', location.href).href.replace(/\/$/, '');

  function esc(v) { return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  // Un portail sur un autre hôte (le CRM) : par « aller » du cockpit, qui passe la session par un ticket d'une minute
  // (connexion commune, 12/12/2026) ; sur ce serveur, l'adresse telle quelle.
  function lien(p) {
    try { var u = new URL(p.url, location.href); if (u.host !== location.host) { return api + '/acces/aller?vers=' + encodeURIComponent(p.cle); } } catch (e) { /* adresse illisible : telle quelle */ }
    return p.url;
  }
  function sigle(cle, actif) { return '<span class="portails__sigle' + (actif ? ' is-active' : '') + '" aria-hidden="true">' + esc(SIGLES[cle] || '·') + '</span>'; }

  function interieur(courant) {
    var ouvert = S.ouvert === courant;
    var nom = NOMS[courant] || courant;
    var h = '<button type="button" class="portails__btn" aria-haspopup="true" aria-expanded="' + (ouvert ? 'true' : 'false') + '"'
      + ' title="Changer de portail">' + sigle(courant, true)
      + '<span class="portails__txt"><span class="portails__kicker">Portail</span><span class="portails__nom">' + esc(nom) + '</span></span>'
      + '<svg class="portails__chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>';
    if (!ouvert) { return h; }
    var st = S.pos ? ' style="position:fixed;top:' + S.pos.top + 'px;left:' + S.pos.left + 'px;width:' + S.pos.width + 'px"' : '';
    h += '<div class="portails__menu" role="menu" aria-label="Portails"' + st + '>';
    if (S.liste === null) { return h + '<div class="portails__vide">Lecture…</div></div>'; }
    h += S.liste.map(function (p) {
      var actif = p.cle === courant;
      var corps = sigle(p.cle, actif) + '<span class="portails__txt"><span class="portails__item-nom">' + esc(p.nom) + '</span>'
        + '<span class="portails__role">' + esc(p.url ? p.role : 'Adresse inconnue') + '</span></span>'
        + (actif ? '<svg class="portails__coche" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>' : '');
      if (!p.url) { return '<span class="portails__item is-off" role="menuitem" aria-disabled="true">' + corps + '</span>'; }
      return '<a class="portails__item' + (actif ? ' is-active' : '') + '" role="menuitem" href="' + esc(lien(p)) + '"'
        + (actif ? ' aria-current="page"' : '') + '>' + corps + '</a>';
    }).join('');
    return h + '</div>';
  }

  /** Le sélecteur, pour le rail du portail `courant` (marketing · recrutement · formation · pilotage · agents). */
  function html(courant) {
    if (S.liste !== null && !S.liste.length) { return ''; }
    return '<div class="portails' + (S.ouvert === courant ? ' is-open' : '') + '" data-portails="' + esc(courant) + '">' + interieur(courant) + '</div>';
  }

  function rafraichir() {
    var els = document.querySelectorAll('[data-portails]');
    for (var i = 0; i < els.length; i++) {
      var c = els[i].getAttribute('data-portails');
      if (S.liste !== null && !S.liste.length) { els[i].hidden = true; continue; }
      els[i].className = 'portails' + (S.ouvert === c ? ' is-open' : '');
      els[i].innerHTML = interieur(c);
    }
  }

  function items(el) { return el ? Array.prototype.slice.call(el.querySelectorAll('a.portails__item')) : []; }
  function racineOuverte() { return S.ouvert ? document.querySelector('[data-portails="' + S.ouvert + '"]') : null; }

  function ouvrir(courant, focusPremier) {
    var b = document.querySelector('[data-portails="' + courant + '"] .portails__btn');
    if (b) {
      var r = b.getBoundingClientRect();
      var w = Math.max(r.width, 310);
      S.pos = { top: Math.round(r.bottom + 6), left: Math.round(Math.max(8, Math.min(r.left, window.innerWidth - w - 8))), width: Math.round(w) };
    }
    S.ouvert = courant;
    rafraichir();
    var el = racineOuverte();
    var l = items(el);
    if (focusPremier && l.length) { (el.querySelector('a.portails__item.is-active') || l[0]).focus(); }
  }
  function fermer(rendreFocus) {
    var c = S.ouvert;
    if (!c) { return; }
    S.ouvert = null;
    S.pos = null;
    rafraichir();
    if (rendreFocus) { var b = document.querySelector('[data-portails="' + c + '"] .portails__btn'); if (b) { b.focus(); } }
  }

  document.addEventListener('click', function (e) {
    var t = e.target;
    var btn = t && t.closest ? t.closest('.portails__btn') : null;
    if (btn) {
      var c = btn.parentNode.getAttribute('data-portails');
      e.preventDefault();
      if (S.ouvert === c) { fermer(false); } else { ouvrir(c, e.detail === 0); }
      return;
    }
    if (S.ouvert && !(t && t.closest && t.closest('.portails'))) { fermer(false); }
  });

  document.addEventListener('keydown', function (e) {
    var t = e.target;
    var dans = t && t.closest ? t.closest('.portails') : null;
    if (!S.ouvert) {
      if (dans && t.classList.contains('portails__btn') && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
        e.preventDefault();
        ouvrir(dans.getAttribute('data-portails'), true);
      }
      return;
    }
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); fermer(true); return; }
    if (e.key === 'Tab' && !dans) { fermer(false); return; }
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      var l = items(racineOuverte());
      if (!l.length) { return; }
      e.preventDefault();
      var i = l.indexOf(document.activeElement);
      i = e.key === 'ArrowDown' ? (i + 1) % l.length : (i <= 0 ? l.length - 1 : i - 1);
      l[i].focus();
    }
  }, true);

  // Le menu est posé en position fixe : un défilement (hors du menu) ou un redimensionnement le referme.
  window.addEventListener('scroll', function (e) {
    if (S.ouvert && !(e.target && e.target.closest && e.target.closest('.portails__menu'))) { fermer(false); }
  }, true);
  window.addEventListener('resize', function () { fermer(false); });

  function lire() {
    var pret = window.ACCES_PRET && typeof window.ACCES_PRET.then === 'function' ? window.ACCES_PRET : Promise.resolve(null);
    return pret.then(function (j) {
      if (j && Array.isArray(j.portails)) { return j; }
      return fetch(api + '/acces/moi', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; });
    }).then(function (j) {
      S.liste = j && Array.isArray(j.portails) ? j.portails.filter(function (p) { return p && typeof p.cle === 'string'; }) : [];
      rafraichir();
    }, function () { S.liste = []; rafraichir(); });
  }

  window.Portails = { html: html, rafraichir: rafraichir };
  lire();
})();
