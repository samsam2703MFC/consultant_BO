/*
 * La garde des pages du cockpit (13/11/2026, src/acces.php) : l'API demande une session (connexion commune du siège,
 * compte TF Buddy du magasin depuis le 18/12/2026, ou compte siège de la console).
 * Chargé en tête de chaque page, avant ses propres scripts :
 *   <script src="../assets/js/garde.js" data-api="../api/cockpit"></script>
 * - en http, la page repasse en https (les cookies de session sont « Secure ») ;
 * - personne de connecté : la page part sur la page de connexion, qui la rouvre ensuite ;
 * - un franchisé : le magasin de l'adresse (?shop=) doit être l'un des siens, sinon on ouvre le premier ;
 * - le dashboard d'un magasin (et son résultat au téléphone) quand le Pilotage exige la connexion des magasins
 *   (`magasinExige`, 18/12/2026) : sans session (le banc ouvert), la page part vers la connexion, volet Magasin ;
 *   de même une page marquée data-magasin="1" (le catalogue de formation) ou data-magasin="lien" (le suivi des
 *   visites, l'audit des fournisseurs : leur lien porte son magasin, la garde ne le change pas) ; data-tablette="1" (le
 *   catalogue) : un appareil de la tablette du poste ouvert dans ce navigateur (`tablette`) suffit ;
 * - une page du siège (data-siege="1" : le cockpit, les visites, le marketing…) renvoie un franchisé à son dashboard ;
 * - connexion commune (12/12/2026) : une page du siège sans identité du siège part vers la connexion ; data-portail
 *   (formation, commercial ; défaut pilotage) doit être coché pour le compte connecté par téléphone ;
 *   data-portail-chemin="/ouvertures/=ouvertures" (16/12/2026) : quand l'adresse contient ce chemin, c'est ce portail-là
 *   qui est exigé (les mêmes fichiers servis sous deux adresses, /formation/ et /ouvertures/formation/) ;
 * - window.ACCES_CONNEXION (17/12/2026) : l'adresse de la page de connexion du cockpit (celle où la garde renvoie) ;
 *   le rail commun y mène « Se déconnecter », suivie de ?sortir=1 ;
 * - window.ACCES dit qui est connecté (role « siege » ou « franchise », nom, magasins) ; window.ACCES_PRET est une
 *   promesse rendue quand la page s'affiche (ACCES, ou null sans réseau), jamais quand elle repart ailleurs : une page
 *   qui l'attend ne lit rien sur un magasin qui n'est pas celui de la session (/production, 05/12/2026) ;
 * - /dashboard/ et /production/ sans ?shop (ou avec un magasin d'un autre) : l'adresse reçoit le premier de la session
 *   (décision 02 de l'audit complet, 05/12/2026 : /production ne lit plus de magasin refusé avant ce détour).
 * La page reste cachée le temps de la vérification. Sans réseau, elle s'affiche (ses lectures échoueront seules).
 * La page de connexion et le dashboard sont ceux du cockpit : à l'adresse que rend /acces/moi (`cockpit`, config.php
 * `cockpitUrl`), sinon à côté du script (../../). Un portail servi ailleurs (/commercial/, qui charge ce script par
 * /commercial/assets/, 19/11/2026) renvoie ainsi à la connexion du cockpit, qui le rouvre ensuite (?retour=).
 */
(function () {
  var moi = document.currentScript;
  var local = /^(localhost|127\.0\.0\.1|\[::1\])$/.test(location.hostname);
  if (location.protocol === 'http:' && !local) {
    location.replace('https://' + location.host + location.pathname + location.search + location.hash);
    return;
  }
  var api = new URL((moi && moi.getAttribute('data-api')) || 'api/cockpit', location.href).href.replace(/\/$/, '');
  var aCote = new URL('../../', moi ? moi.src : location.href).href;
  // Le cockpit : son adresse rendue par l'API, sinon à côté du script.
  function cockpit(j, chemin) { var c = aCote; try { if (j && j.cockpit) { c = new URL(j.cockpit, location.href).href; } } catch (e) { /* adresse illisible : à côté */ } return new URL(chemin, c).href; }
  var racine = document.documentElement;
  racine.style.visibility = 'hidden';
  function montrer() { racine.style.visibility = ''; }
  function message(texte) {
    montrer();
    var b = document.createElement('div');
    b.setAttribute('role', 'alert');
    b.style.cssText = 'position:fixed;left:16px;right:16px;top:16px;z-index:99999;padding:14px 18px;border-radius:10px;background:#8D1D2C;color:#fff;font:15px/1.4 system-ui,sans-serif';
    b.textContent = texte;
    (document.body || racine).appendChild(b);
  }
  window.ACCES = null;
  var pret;
  window.ACCES_PRET = new Promise(function (r) { pret = r; });
  fetch(api + '/acces/moi', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
    .then(function (r) { return r.json().then(function (j) { return { code: r.status, j: j }; }); })
    .then(function (x) {
      var j = x.j || {};
      // La page de connexion du cockpit, celle où la garde renvoie : le rail commun y mène « Se déconnecter » (?sortir=1).
      window.ACCES_CONNEXION = cockpit(j, 'connexion/');
      if (x.code === 503) { message(j.message || 'Le serveur ne répond pas. Réessayez dans un instant.'); pret(null); return; }
      if (!j.connecte) { location.replace(cockpit(j, 'connexion/') + '?retour=' + encodeURIComponent(location.href)); return; }
      var marque = (moi && moi.getAttribute('data-magasin')) || '';
      var pageDashboard = /\/(dashboard|resultat-mobile)\/(index\.html)?$/.test(location.pathname) || marque === '1' || marque === 'lien';
      var parTablette = moi && moi.getAttribute('data-tablette') === '1' && j.tablette === true;
      if (pageDashboard && j.magasinExige && j.source === 'ouvert' && !parTablette) { location.replace(cockpit(j, 'connexion/') + '?retour=' + encodeURIComponent(location.href)); return; }
      // La connexion commune (12/12/2026, src/connexion.php) : une page du siège demande une identité du siège dès que la
      // matrice des accès a un administrateur (`siege` faux) ; son portail (data-portail, sinon « pilotage ») doit être
      // permis au compte connecté par téléphone, sinon le choix du portail.
      var pageSiege = moi && moi.getAttribute('data-siege') === '1';
      if (pageSiege && j.siege === false && j.role !== 'franchise') { location.replace(cockpit(j, 'connexion/') + '?retour=' + encodeURIComponent(location.href)); return; }
      var portail = moi && (moi.getAttribute('data-portail') || (pageSiege ? 'pilotage' : ''));
      var parChemin = (moi && moi.getAttribute('data-portail-chemin') || '').split('=');
      if (parChemin.length === 2 && parChemin[0] && location.pathname.indexOf(parChemin[0]) >= 0) { portail = parChemin[1]; }
      if (portail && j.compte && (j.compte.portails || []).indexOf(portail) < 0) { location.replace(cockpit(j, 'connexion/') + '?choix=1'); return; }
      window.ACCES = j;
      if (j.role === 'franchise') {
        var shops = (j.shops || []).map(String);
        if (!shops.length) { message('Votre session n’a aucun magasin. Reconnectez-vous avec le compte TF Buddy du magasin.'); return; }
        if (moi && moi.getAttribute('data-siege') === '1') {
          location.replace(cockpit(j, 'dashboard/?shop=' + encodeURIComponent(shops[0])));
          return;
        }
        var q = new URLSearchParams(location.search);
        var s = q.get('shop');
        var pageMagasin = /\/(dashboard|production)\/(index\.html)?$/.test(location.pathname);
        if (marque !== 'lien' && (s !== null || pageMagasin) && shops.indexOf(s) < 0) {
          q.set('shop', shops[0]);
          location.replace(location.pathname + '?' + q.toString() + location.hash);
          return;
        }
      }
      montrer();
      pret(j);
    })
    .catch(function () { montrer(); pret(null); });
})();
