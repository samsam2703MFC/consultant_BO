/*
 * Le dashboard et sa session (18/12/2026, shared/src/acces_magasin.php ; maquette docs/maquettes/acces-dashboard-magasin,
 * validée : « Valider et coder »). Deux choses, hors de dashboard.js :
 *
 * 1. La barre du consultant. Sam : « moi du consultant je peux entrer dans tous ». Une identité du siège (connexion
 *    commune, pas le banc ouvert) voit en haut « Vue consultant · <nom> », le magasin ouvert (un menu : le choisir
 *    recharge le dashboard sur ce magasin, à la même page) et « Retour au Pilotage ». Un magasin ne la voit jamais.
 *
 * 2. Les minutes d'usage. Une session de magasin envoie un signe par minute (POST /dashboard/presence {shop, page}) tant
 *    que l'onglet est visible et qu'on s'en est servi dans les deux dernières minutes (souris, clavier, toucher,
 *    défilement) : un dashboard laissé ouvert ne compte pas. Le serveur compte une minute une fois par magasin ; le siège
 *    ne compte rien. Rien dans un cadre (?embed=).
 */
(function () {
  'use strict';
  var API = '../api/cockpit';
  var q = new URLSearchParams(location.search);
  if (q.get('embed')) { return; }
  var PAS = 60000, ACTIF = 120000;

  function esc(v) { return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  function shop() { return new URLSearchParams(location.search).get('shop') || ''; }

  /* ── La barre du consultant ─────────────────────────────────────────────────────────────────────────────── */
  function barre(acces) {
    fetch(API + '/stores?statut=tous', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : []; })
      .catch(function () { return []; })
      .then(function (l) {
        var mags = (Array.isArray(l) ? l : []).filter(function (s) { return !s.status || /ouvert/i.test(s.status); });
        var ici = shop();
        var b = document.createElement('div');
        b.className = 'amc-barre';
        b.setAttribute('role', 'region');
        b.setAttribute('aria-label', 'Vue consultant');
        var pilotage = acces.cockpit || '../';
        b.innerHTML = '<span>Vue consultant · <b>' + esc(acces.nom || 'Siège') + '</b></span>'
          + '<span class="amc-d"><label for="amc-shop">Magasin</label><select id="amc-shop">'
          + mags.map(function (s) { return '<option value="' + esc(s.id) + '"' + (String(s.id) === String(ici) ? ' selected' : '') + '>' + esc(s.nom || s.name || ('Magasin ' + s.id)) + '</option>'; }).join('')
          + '</select><a class="amc-btn" href="' + esc(pilotage) + '">Retour au Pilotage</a></span>';
        document.body.insertBefore(b, document.body.firstChild);
        document.body.classList.add('amc-avec-barre');
        b.querySelector('select').addEventListener('change', function (e) {
          var u = new URL(location.href);
          u.searchParams.set('shop', e.target.value);
          location.assign(u.href);
        });
      });
  }

  /* ── Les minutes ────────────────────────────────────────────────────────────────────────────────────────── */
  var dernierGeste = Date.now();
  function geste() { dernierGeste = Date.now(); }
  function signe() {
    if (document.visibilityState !== 'visible' || Date.now() - dernierGeste > ACTIF) { return; }
    var s = shop();
    if (!s) { return; }
    var page = new URLSearchParams(location.search).get('vue') || 'accueil';
    fetch(API + '/dashboard/presence', { method: 'POST', credentials: 'same-origin', keepalive: true,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ shop: s, page: page }) }).catch(function () { /* hors ligne : cette minute ne compte pas */ });
  }
  function minutes() {
    ['pointerdown', 'keydown', 'wheel', 'touchstart', 'scroll'].forEach(function (t) { window.addEventListener(t, geste, { passive: true, capture: true }); });
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') { geste(); } });
    setTimeout(signe, 5000);
    setInterval(signe, PAS);
  }

  (window.ACCES_PRET || Promise.resolve(null)).then(function (a) {
    if (!a) { return; }
    if (a.role === 'franchise') { minutes(); return; }
    if (a.role === 'siege' && a.source !== 'ouvert') { barre(a); }
  });
})();
