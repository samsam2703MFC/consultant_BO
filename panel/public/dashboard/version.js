/* Dashboard magasin › « Une nouvelle version est en ligne » (05/12/2026).
 *
 * Le dashboard est une seule page : son code reste en mémoire jusqu'au rechargement. Après une mise en ligne, un onglet
 * déjà ouvert garde l'ancien code face au nouveau serveur, et un écran peut ne plus marcher (le 05/12 : « Réseaux
 * sociaux », « méthode non admise »). Ce script lit l'empreinte du code (GET /dashboard/version, panel/src/
 * dashboard_version.php) à l'ouverture, la relit toutes les cinq minutes quand la page est visible et au retour sur
 * l'onglet ; quand elle a changé, une ligne de texte en bas de l'écran propose de recharger. Rien ne se recharge seul :
 * une saisie en cours serait perdue.
 *
 * Sobre : un rectangle blanc, du texte, un bouton du design system. Aussi au téléphone. Lecture seule.
 */
(function () {
  'use strict';
  const API = (function () {
    const g = document.querySelector('script[data-api]');
    return (g && g.getAttribute('data-api')) || '../api/cockpit';
  })();
  const st = { ref: null, el: null, le: 0, cours: false };

  function lire() {
    if (st.cours || st.el) { return; }
    st.cours = true; st.le = Date.now();
    fetch(API + '/dashboard/version', { credentials: 'same-origin', cache: 'no-store' })
      .then(r => (r.ok ? r.json() : null))
      .then(d => {
        const v = d && typeof d.version === 'string' ? d.version : '';
        if (!v) { return; }
        if (st.ref === null) { st.ref = v; } else if (v !== st.ref) { montrer(); }
      })
      .catch(() => {})
      .finally(() => { st.cours = false; });
  }

  function montrer() {
    if (st.el) { return; }
    st.el = document.createElement('div');
    st.el.className = 'ver-maj';
    st.el.setAttribute('role', 'status');
    st.el.innerHTML = '<span>Une nouvelle version du dashboard est en ligne.</span>'
      + '<button type="button" class="btn btn--primary btn--sm" data-ver="recharger">Recharger</button>'
      + '<button type="button" class="ver-x" data-ver="fermer" aria-label="Plus tard" title="Plus tard">×</button>';
    st.el.addEventListener('click', ev => {
      const b = ev.target.closest('[data-ver]');
      if (!b) { return; }
      if (b.dataset.ver === 'recharger') { location.reload(); } else { st.el.remove(); st.el = null; }   // « Plus tard » : revient à la relecture suivante
    });
    document.body.appendChild(st.el);
  }

  lire();
  setInterval(() => { if (!document.hidden && Date.now() - st.le > 5 * 60000) { lire(); } }, 60000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden && Date.now() - st.le > 60000) { lire(); } });

  window.DashVersion = { lire };
})();
