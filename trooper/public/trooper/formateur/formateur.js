/* Le Formateur de Trooper, posé sur les écrans de la Formation et du magasin (04/12/2026).
 *   - le catalogue des manuels : la Médiathèque et le Manuel opératoire (Sam : « il faut que l'agent Trooper formation soit
 *     dans la vidéo et le Manuel opératoire, pour demander comment il peut aider » ; maquette formation/docs/maquettes/
 *     formateur-trooper/) ;
 *   - le lecteur des vidéos du dashboard magasin et l'onglet Manuel de la tablette du magasin (maquette …/suite/, validée :
 *     « 1 oui, 2 A, 3 oui », et « toujours éviter les pastilles, mettre des rectangles aux coins arrondis »).
 *
 * Fermé : le Formateur (poste MET-32 de Trooper) et sa bulle ; ✕ referme la bulle pour la visite, le Formateur reste. Un
 * clic : la scène de Trooper, sa bulle dit où l'on est, trois demandes propres à l'écran, « Écris au Formateur… » et le
 * micro (la dictée du navigateur, quand il en a une).
 *
 * Un seul fichier pour tous les écrans : il charge son dessin (formateur.css, à côté de lui) et parle par l'API de Trooper
 * (../api/formateur.php, à côté de lui aussi). L'écran le branche en lui disant ce qu'il est (son « hôte ») :
 *
 *   TrFormateur.monter({
 *     ou()        la page ouverte, envoyée à Trooper (vue, document, vidéo, langue…) — une indication, jamais un ordre ;
 *     ici()       s'il se montre maintenant (défaut : oui) ;
 *     textes(p)   ce qu'il dit : { bulle, accueil, sug: [[libellé, ce qui part]…] } (p : « Prénom » ou '') ;
 *     conteneur() où le poser (défaut : la page, en bas à droite) ; dans un conteneur, il en prend la place ;
 *     forme       'ligne' : fermé, la bulle à gauche du portrait (la tablette) ;
 *     place(o)    un style pour sa position (o : ouvert ?), recalculé à chaque dessin ;
 *     entetes()   des en-têtes en plus (la tablette : X-Tablette, le jeton de son appareil) ;
 *     connexion   false : pas de connexion (sansConnexion : ce qu'il dit alors) ; un objet : la connexion de l'écran à la
 *                 place de celle de l'ERP — { texte, champs: [{cle, type, placeholder, inputmode, maxlength}], bouton,
 *                 envoyer(valeurs) → Promise<'' | le refus à dire> } (la tablette : le PIN du magasin, une fois) ;
 *     adresse(h)  l'adresse d'un lien du catalogue (#/m/…, #/videos/v/…) sur cet écran ; lien(h) : true s'il l'a ouvert ;
 *     cle         la clé de « bulle fermée » (sessionStorage).
 *   })
 * Un écran qui le charge avant d'avoir monté son hôte le pousse dans window.TrFormateurAttente. L'écran rappelle
 * TrFormateur.rendre() quand il se redessine (TrFormateur.actualiser() quand il change seulement de page : une conversation
 * en cours garde sa saisie, seule sa place se recalcule) ; TrFormateur.oublier() vide la conversation (la tablette,
 * après 10 minutes sans geste). Ouvert, la classe trf-ouvert est posée sur <body> : l'écran lui fait place.
 *
 * Qui parle : la session de Trooper (identifiants de l'ERP : franchisé, consultant, siège) ou le mot de passe du siège du
 * cockpit ; sans elle, la bulle propose de se connecter (api/connexion.php). Sur la tablette, la tablette elle-même (le
 * jeton de son appareil, vérifié par la Formation ; sans lui, la bulle demande le PIN du magasin, une fois). Rien n'est
 * gardé dans le navigateur, sauf « bulle fermée » pour la visite. */
(function () {
  'use strict';
  if (window.TrFormateur) return;
  var script = document.currentScript;
  var BASE = new URL('../', (script && script.src) || location.href).href;
  var API = BASE + 'api/';
  var PORTRAIT = BASE + 'metiers/trooper_M04-direction_MET-32_formateur_H2-content.svg';
  var MICRO = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg>';
  var Reco = window.SpeechRecognition || window.webkitSpeechRecognition || null;

  if (!document.getElementById('trf-css')) {
    var l = document.createElement('link');
    l.id = 'trf-css'; l.rel = 'stylesheet'; l.href = BASE + 'formateur/formateur.css';
    document.head.appendChild(l);
  }

  var H = null;   // l'hôte : l'écran qui l'a monté
  var E = { ouvert: false, etat: null, chargement: null, fil: [], enCours: false, nouvelle: false, cx: false, reco: null, discret: false };

  /* ── petits outils ── */
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ou() { try { return (H && H.ou && H.ou()) || {}; } catch (e) { return {}; } }
  function nl() { return ou().langue === 'nl'; }
  function T(fr, nlTxt) { return nl() ? nlTxt : fr; }
  function ici() { try { return !!H && (!H.ici || !!H.ici()); } catch (e) { return false; } }
  function prenom() { var p = E.etat && E.etat.moi && E.etat.moi.prenom; return p ? ' ' + p : ''; }
  function textes() {
    var t = H && H.textes ? H.textes(prenom()) : null;
    return t || { bulle: T('Bonjour ! Comment puis-je t’aider ?', 'Hallo! Hoe kan ik je helpen?'), accueil: T('Bonjour' + prenom() + ' ! Comment puis-je t’aider ?', 'Hallo' + prenom() + '! Hoe kan ik je helpen?'), sug: [] };
  }
  function cleDiscret() { return (H && H.cle) || 'trFormateur'; }
  function lireDiscret() { try { return sessionStorage.getItem(cleDiscret()) === 'discret'; } catch (e) { return false; } }
  function entetes(h) { var x = H && H.entetes ? H.entetes() : null; if (x) Object.keys(x).forEach(function (k) { if (x[k]) h[k] = x[k]; }); return h; }
  function avecConnexion() { return !H || H.connexion !== false; }
  /** La connexion propre à l'écran (un objet), sinon null : celle de l'ERP. */
  function cxEcran() { return H && H.connexion && typeof H.connexion === 'object' ? H.connexion : null; }

  /** Un markdown réduit, sûr : titres, listes, gras, et les seuls liens du catalogue (#/…), que l'écran traduit. */
  function md(s) {
    var lignes = String(s || '').split(/\r?\n/), h = '', liste = '';
    function fermer() { if (liste) { h += '</' + liste + '>'; liste = ''; } }
    function enLigne(t) {
      return esc(t).replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>').replace(/\[([^\]]{1,160})\]\((#\/[A-Za-z0-9_\-./%]{1,160})\)/g, function (m, txt, href) {
        var a = H && H.adresse ? H.adresse(href) : null;
        return '<a href="' + esc(a || href) + '" data-trf-lien="' + esc(href) + '"' + (a && !/^#/.test(a) ? ' target="_blank" rel="noopener"' : '') + '>' + txt + '</a>';
      });
    }
    lignes.forEach(function (l) {
      var t = l.trim(), m;
      if (!t) { fermer(); return; }
      if ((m = t.match(/^#{1,4}\s+(.*)$/))) { fermer(); h += '<b class="trf-tit">' + enLigne(m[1]) + '</b>'; return; }
      if ((m = t.match(/^[-*•]\s+(.*)$/))) { if (liste !== 'ul') { fermer(); h += '<ul>'; liste = 'ul'; } h += '<li>' + enLigne(m[1]) + '</li>'; return; }
      if ((m = t.match(/^\d+[.)]\s+(.*)$/))) { if (liste !== 'ol') { fermer(); h += '<ol>'; liste = 'ol'; } h += '<li>' + enLigne(m[1]) + '</li>'; return; }
      fermer(); h += '<p>' + enLigne(t) + '</p>';
    });
    fermer();
    return h;
  }
  /** Le texte qui arrive, sans les marques de Trooper ([[…]]), ni une marque encore coupée au bout. */
  function propre(t) { return String(t || '').replace(/\[\[ecran\]\][\s\S]*$/, '').replace(/\[\[[^\]]*\]\]/g, '').replace(/\[\[[^\]]*$/, '').trim(); }

  /* ── le dessin ── */
  var racine = null;
  function monterRacine() {
    if (!racine) {
      racine = document.createElement('div');
      racine.className = 'trf';
      // Les touches tapées ici ne tournent pas les pages de l'écran (flèches, Échap).
      racine.addEventListener('keydown', function (e) { e.stopPropagation(); if (e.key === 'Escape' && E.ouvert) fermer(); });
      racine.addEventListener('click', clic);
      racine.addEventListener('submit', function (e) { e.preventDefault(); });
    }
    var c = (H && H.conteneur && H.conteneur()) || document.body;
    if (racine.parentNode !== c) c.appendChild(racine);
    racine.className = 'trf' + (c !== document.body ? ' dans' : '') + (H && H.forme === 'ligne' ? ' ligne' : '');
    return racine;
  }
  function style(o) { var s = H && H.place ? H.place(o) : ''; return s ? ' style="' + esc(s) + '"' : ''; }
  function rendre() {
    if (!H) return;
    var montre = ici();
    document.body.classList.toggle('trf-ouvert', montre && E.ouvert);
    document.body.classList.toggle('trf-la', montre);
    if (!montre) { if (racine) racine.innerHTML = ''; if (E.ouvert) { arreterReco(); E.ouvert = false; } return; }
    var r = monterRacine(), tx = textes();
    if (!E.ouvert) {
      r.innerHTML = '<div class="trf-ag' + (E.discret ? ' discret' : '') + (H.forme === 'ligne' ? ' ligne' : '') + '"' + style(false) + '>' +
        (E.discret ? '' : '<div class="trf-b" data-trf="ouvrir" role="button" tabindex="0"><span class="trf-qui">Formateur</span>' + esc(tx.bulle) +
          '<button type="button" class="trf-x" data-trf="discret" aria-label="' + esc(T('Fermer la bulle', 'Ballon sluiten')) + '">✕</button></div>') +
        '<button type="button" class="trf-por" data-trf="ouvrir" aria-label="' + esc(T('Parler au Formateur', 'Met de Formateur praten')) + '"><img src="' + esc(PORTRAIT) + '" alt=""></button></div>';
      return;
    }
    r.innerHTML = '<section class="trf-sc" role="dialog" aria-label="' + esc(T('Le Formateur', 'De Formateur')) + '"' + style(true) + '>' +
      '<div class="trf-h"><span class="trf-t">Formateur<small>Trooper · ' + esc(T('la formation', 'de opleiding')) + '</small></span>' +
        (E.fil.length ? '<button type="button" class="trf-x" data-trf="nouvelle" title="' + esc(T('Nouvelle conversation', 'Nieuw gesprek')) + '" aria-label="' + esc(T('Nouvelle conversation', 'Nieuw gesprek')) + '">↺</button>' : '') +
        '<button type="button" class="trf-x" data-trf="fermer" aria-label="' + esc(T('Fermer', 'Sluiten')) + '">✕</button></div>' +
      '<div class="trf-scene"><span class="trf-por"><img src="' + esc(PORTRAIT) + '" alt=""></span><div class="trf-fil" aria-live="polite">' + fil(tx) + '</div></div>' +
      '<form class="trf-bas" data-trf="form"><input type="text" maxlength="2000" autocomplete="off" placeholder="' + esc(T('Écris au Formateur…', 'Schrijf naar de Formateur…')) + '"' +
        (saisieOuverte() ? '' : ' disabled') + '>' +
        (Reco ? '<button type="button" class="trf-micro' + (E.reco ? ' ecoute' : '') + '" data-trf="micro" aria-label="' + esc(T('Parler au Formateur', 'Spreek met de Formateur')) + '"' + (saisieOuverte() ? '' : ' disabled') + '>' + MICRO + '</button>' : '') +
      '</form></section>';
    var f = r.querySelector('.trf-fil'); if (f) f.scrollTop = f.scrollHeight;
  }
  function saisieOuverte() { return !E.enCours && E.etat && E.etat.connecte && !E.etat.refus; }

  /** Le fil : l'accueil (ou la connexion, ou le refus), puis les échanges ; les anciens pâlis. */
  function fil(tx) {
    var h = '';
    if (!E.etat) return '<div class="trf-b trf-lui"><span class="trf-qui">Formateur</span><span class="trf-attente"><i></i><i></i><i></i></span></div>';
    if (!E.etat.connecte || E.cx) return avecConnexion() ? connexion() : '<div class="trf-b trf-lui"><span class="trf-qui">Formateur</span>' +
      esc((H && H.sansConnexion) || T('Je ne sais pas qui me parle : rouvre cet écran.', 'Ik weet niet wie met me praat: open dit scherm opnieuw.')) + '</div>';
    var dernier = E.fil.length - 1;
    if (!E.fil.length || E.etat.refus) {
      h += '<div class="trf-b trf-lui' + (E.fil.length ? ' vieux' : '') + '"><span class="trf-qui">Formateur</span>' + esc(E.etat.refus || tx.accueil) +
        (E.etat.refus || E.fil.length ? '' : '<div class="trf-puces">' + tx.sug.map(function (s) { return '<button type="button" class="trf-puce" data-trf="dire" data-texte="' + esc(s[1]) + '">' + esc(s[0]) + '</button>'; }).join('') + '</div>') + '</div>';
    }
    E.fil.forEach(function (x, i) {
      var vieux = i < dernier ? ' vieux' : '';
      h += '<div class="trf-b trf-toi">' + esc(x.texte) + '</div>';
      h += '<div class="trf-b trf-lui' + vieux + '"><span class="trf-qui">Formateur</span>';
      if (x.erreur) h += esc(x.erreur);
      else if (x.fini) {
        h += md(x.parole) + (x.detail ? '<div class="trf-detail">' + md(x.detail) + '</div>' : '');
        if (!vieux && x.choix && x.choix.length) h += '<div class="trf-puces">' + x.choix.map(function (c) { return '<button type="button" class="trf-puce" data-trf="dire" data-texte="' + esc(c) + '">' + esc(c) + '</button>'; }).join('') + '</div>';
      } else {
        h += propre(x.flux) ? md(propre(x.flux)) : '<span class="trf-attente" aria-label="' + esc(T('Il réfléchit', 'Hij denkt na')) + '"><i></i><i></i><i></i></span>';
        h += '<div class="trf-statut">' + esc(x.statut || '') + '</div>';
      }
      h += '</div>';
    });
    return h;
  }
  function connexion() {
    var c = cxEcran();
    if (c) return '<div class="trf-b trf-lui"><span class="trf-qui">Formateur</span>' + esc(c.texte || '') + '<div class="trf-cx">' +
      (c.champs || []).map(function (x) {
        return '<input type="' + esc(x.type || 'text') + '" autocomplete="off" data-trf-cx="' + esc(x.cle) + '" placeholder="' + esc(x.placeholder || '') + '"' +
          (x.inputmode ? ' inputmode="' + esc(x.inputmode) + '"' : '') + (x.maxlength ? ' maxlength="' + esc(x.maxlength) + '"' : '') + '>';
      }).join('') + '<span class="trf-err" role="alert"></span><button type="button" class="trf-ok" data-trf="connecter">' + esc(c.bouton || 'OK') + '</button></div></div>';
    return '<div class="trf-b trf-lui"><span class="trf-qui">Formateur</span>' +
      esc(T('Pour te répondre, je dois savoir qui tu es : connecte-toi avec ton compte de l’ERP.', 'Om je te antwoorden moet ik weten wie je bent: log in met je ERP-account.')) +
      '<div class="trf-cx"><input type="tel" autocomplete="username" data-trf-cx="tel" placeholder="' + esc(T('Téléphone (04…)', 'Telefoon (04…)')) + '">' +
      '<input type="password" autocomplete="current-password" data-trf-cx="mdp" placeholder="' + esc(T('Mot de passe', 'Wachtwoord')) + '">' +
      '<span class="trf-err" role="alert"></span>' +
      '<button type="button" class="trf-ok" data-trf="connecter">' + esc(T('Me connecter', 'Inloggen')) + '</button></div></div>';
  }

  /* ── les gestes ── */
  function clic(e) {
    var a = e.target.closest('a[data-trf-lien]');
    if (a) { if (H && H.lien && H.lien(a.getAttribute('data-trf-lien')) === true) e.preventDefault(); return; }
    var b = e.target.closest('[data-trf]'); if (!b) return;
    var q = b.getAttribute('data-trf');
    if (q === 'discret') { e.stopPropagation(); E.discret = true; try { sessionStorage.setItem(cleDiscret(), 'discret'); } catch (x) { /* */ } rendre(); return; }
    if (q === 'ouvrir') { ouvrir(); return; }
    if (q === 'fermer') { fermer(); return; }
    if (q === 'nouvelle') { E.fil = []; E.nouvelle = true; rendre(); focus(); return; }
    if (q === 'dire') { dire(b.getAttribute('data-texte')); return; }
    if (q === 'micro') { ecouter(); return; }
    if (q === 'connecter') { connecter(); return; }
  }
  function ouvrir() {
    if (!ici()) return;
    E.ouvert = true; rendre(); charger().then(function () { rendre(); focus(); });
  }
  function fermer() { arreterReco(); E.ouvert = false; rendre(); }
  function focus() { var i = racine && racine.querySelector(E.etat && !E.etat.connecte ? '[data-trf-cx]' : '.trf-bas input'); if (i && !i.disabled) i.focus({ preventScroll: true }); }

  function charger() {
    if (E.chargement) return E.chargement;
    E.chargement = fetch(API + 'formateur.php', { credentials: 'same-origin', headers: entetes({ Accept: 'application/json' }), cache: 'no-store' })
      .then(function (r) {
        // L'adresse finale (un renvoi de /consulant_bo/trooper/ vers /trooper/) : les POST partent là directement.
        if (r.url) API = r.url.replace(/formateur\.php(\?.*)?$/, '');
        return r.json();
      })
      .then(function (j) { E.etat = j && typeof j === 'object' ? j : { connecte: false }; },
        function () { E.etat = { connecte: true, refus: T('Je ne suis pas joignable pour le moment. Réessaie dans un instant.', 'Ik ben nu niet bereikbaar. Probeer het zo meteen opnieuw.') }; })
      .then(function () { E.chargement = null; });
    return E.chargement;
  }

  /** Connecté (par l'ERP ou par l'écran) : l'état se relit, la conversation s'ouvre. */
  function connecte() { E.cx = false; E.etat = null; rendre(); return charger().then(function () { rendre(); focus(); }); }
  function connecter() {
    var c = cxEcran();
    if (c) {
      var v = {}, err0 = racine.querySelector('.trf-err'), ok0 = racine.querySelector('[data-trf="connecter"]');
      racine.querySelectorAll('[data-trf-cx]').forEach(function (i) { v[i.getAttribute('data-trf-cx')] = i.value; });
      if (ok0) ok0.disabled = true; if (err0) err0.textContent = '';
      Promise.resolve().then(function () { return c.envoyer(v); }).then(function (refus) {
        if (!refus) return connecte();
        if (ok0) ok0.disabled = false; if (err0) err0.textContent = refus;
      }, function () { if (ok0) ok0.disabled = false; if (err0) err0.textContent = T('Pas de réseau : réessaie.', 'Geen netwerk: probeer opnieuw.'); });
      return;
    }
    var tel = racine.querySelector('[data-trf-cx="tel"]'), mdp = racine.querySelector('[data-trf-cx="mdp"]'), err = racine.querySelector('.trf-err'), ok = racine.querySelector('[data-trf="connecter"]');
    if (!tel || !mdp) return;
    if (!tel.value.trim() || !mdp.value) { err.textContent = T('Ton téléphone et ton mot de passe de l’ERP.', 'Je telefoon en je ERP-wachtwoord.'); return; }
    ok.disabled = true; err.textContent = '';
    fetch(API + 'connexion.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1', Accept: 'application/json' },
      body: JSON.stringify({ realm: 'auto', telephone: tel.value, mot_de_passe: mdp.value }) })
      .then(function (r) { return r.json().then(function (j) { return [r.status, j]; }); })
      .then(function (x) {
        if (x[0] !== 200) { ok.disabled = false; err.textContent = (x[1] && x[1].erreur) || T('Connexion refusée.', 'Inloggen geweigerd.'); return; }
        return connecte();
      }, function () { ok.disabled = false; err.textContent = T('Pas de réseau : réessaie.', 'Geen netwerk: probeer opnieuw.'); });
  }

  function dire(texte) {
    texte = String(texte || '').trim();
    if (!texte || E.enCours) return;
    if (!E.etat || !E.etat.connecte) { E.cx = true; rendre(); return; }
    var x = { texte: texte, flux: '', statut: '', fini: false, question: 0 };
    E.fil.push(x); if (E.fil.length > 6) E.fil.shift();
    E.enCours = true; rendre();
    var corps = { texte: texte, page: ou(), nouvelle: E.nouvelle };
    E.nouvelle = false;
    fetch(API + 'formateur.php', { method: 'POST', credentials: 'same-origin', headers: entetes({ 'Content-Type': 'application/json', 'X-Trooper': '1', Accept: 'text/event-stream' }), body: JSON.stringify(corps) })
      .then(function (r) {
        if (r.status === 401) { E.fil.pop(); E.etat = { connecte: false }; E.cx = true; return null; }
        if (!/event-stream/.test(r.headers.get('content-type') || '')) return r.json().then(function (j) { x.erreur = (j && j.erreur) || ('HTTP ' + r.status); x.fini = true; });
        return lireFlux(r, x);
      })
      .then(function () { if (!x.fini && !x.erreur && x.question) return suivre(x, 0); if (!x.fini && !x.erreur && E.etat.connecte) x.erreur = T('La réponse s’est perdue en route. Repose ta question.', 'Het antwoord is onderweg verloren gegaan. Stel je vraag opnieuw.'); },
        function () { return x.question ? suivre(x, 0) : (x.erreur = T('Pas de réseau : réessaie.', 'Geen netwerk: probeer opnieuw.')); })
      .then(function () { E.enCours = false; rendre(); focus(); });
  }

  /** Le flux d'événements de la réponse (fetch + lecteur : un EventSource ne sait pas faire de POST). */
  function lireFlux(r, x) {
    var lecteur = r.body.getReader(), dec = new TextDecoder(), reste = '';
    function evenement(bloc) {
      var type = 'message', data = '';
      bloc.split('\n').forEach(function (l) { if (l.indexOf('event:') === 0) type = l.slice(6).trim(); else if (l.indexOf('data:') === 0) data += l.slice(5).trim(); });
      if (!data) return;
      var d; try { d = JSON.parse(data); } catch (e) { return; }
      if (type === 'question') x.question = d.id || 0;
      else if (type === 'texte') { x.flux += d.t || ''; x.statut = ''; majBulle(); }
      else if (type === 'statut') { x.statut = d.texte || ''; majBulle(); }
      else if (type === 'fin') { x.parole = d.parole || ''; x.detail = d.detail || ''; x.choix = d.choix || []; x.fini = true; if (d.refus) E.etat.refus = d.parole; }
      else if (type === 'erreur') { x.erreur = d.message || T('Erreur.', 'Fout.'); x.fini = true; }
    }
    function lire() {
      return lecteur.read().then(function (p) {
        if (p.done) return;
        reste += dec.decode(p.value, { stream: true });
        var blocs = reste.split('\n\n'); reste = blocs.pop();
        blocs.forEach(evenement);
        return lire();
      });
    }
    return lire();
  }
  var majPrevue = false;
  function majBulle() { if (majPrevue) return; majPrevue = true; requestAnimationFrame(function () { majPrevue = false; if (E.ouvert) rendreFil(); }); }
  function rendreFil() {
    var f = racine && racine.querySelector('.trf-fil'); if (!f) return rendre();
    f.innerHTML = fil(textes()); f.scrollTop = f.scrollHeight;
  }

  /** Le flux a coupé (tablette en veille, réseau du magasin) : la réponse finit quand même sur le serveur ; on la suit. */
  function suivre(x, n) {
    x.statut = T('Je finis ma réponse…', 'Ik maak mijn antwoord af…'); majBulle();
    return new Promise(function (ok) { setTimeout(ok, n ? 3000 : 1000); })
      .then(function () { return fetch(API + 'formateur.php?q=' + x.question, { credentials: 'same-origin', cache: 'no-store', headers: entetes({ Accept: 'application/json' }) }); })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.statut && j.statut !== 'en_cours') { x.parole = j.parole || ''; x.detail = j.detail || ''; x.choix = j.choix || []; x.fini = true; return; }
        if (n >= 40) { x.erreur = T('La réponse tarde : repose ta question dans un moment.', 'Het antwoord laat op zich wachten: stel je vraag straks opnieuw.'); return; }
        return suivre(x, n + 1);
      }, function () { if (n >= 40) { x.erreur = T('Pas de réseau : réessaie.', 'Geen netwerk: probeer opnieuw.'); return; } return suivre(x, n + 1); });
  }

  /* ── la dictée du navigateur (Chrome, Edge, Safari) : un toucher écoute, la phrase part seule ── */
  function ecouter() {
    if (!Reco) return;
    if (E.reco) { arreterReco(); return; }
    var rec = new Reco();
    rec.lang = nl() ? 'nl-BE' : 'fr-BE'; rec.interimResults = true; rec.maxAlternatives = 1;
    var entree = racine.querySelector('.trf-bas input'), dit = '';
    rec.onresult = function (ev) {
      dit = ''; for (var i = 0; i < ev.results.length; i++) dit += ev.results[i][0].transcript;
      if (entree) entree.value = dit;
    };
    rec.onend = function () { E.reco = null; var m = racine.querySelector('.trf-micro'); if (m) m.classList.remove('ecoute'); if (dit.trim()) dire(dit); };
    rec.onerror = function () { E.reco = null; };
    E.reco = rec;
    var m = racine.querySelector('.trf-micro'); if (m) m.classList.add('ecoute');
    try { rec.start(); } catch (e) { E.reco = null; }
  }
  function arreterReco() { if (E.reco) { try { E.reco.stop(); } catch (e) { /* */ } } }

  /* ── l'entrée, au clavier ── */
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !racine || !racine.contains(e.target)) return;
    if (e.target.matches('.trf-bas input')) { e.preventDefault(); var v = e.target.value; e.target.value = ''; dire(v); }
    else if (e.target.matches('[data-trf-cx]')) { e.preventDefault(); connecter(); }
    else if (e.target.matches('.trf-ag [data-trf="ouvrir"]')) { e.preventDefault(); ouvrir(); }
  }, true);
  /** Seule la position se recalcule (H.place) : la saisie en cours reste. */
  function placer() { if (!H || !H.place) return; var el = racine && racine.firstElementChild; if (el) el.setAttribute('style', H.place(E.ouvert) || ''); }
  // L'écran change de taille (la tablette tourne).
  var redim = 0;
  window.addEventListener('resize', function () { clearTimeout(redim); redim = setTimeout(placer, 120); });

  /* ── l'écran le branche ── */
  function monter(hote) {
    H = hote || null;
    E.discret = lireDiscret();
    E.etat = null; E.chargement = null;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', rendre, { once: true }); else rendre();
  }
  /** L'écran a changé de page : redessiné s'il est fermé ou sans conversation (une conversation en cours garde sa saisie). */
  function actualiser() { if (!E.ouvert || !E.fil.length || !ici()) rendre(); else placer(); }
  /** La conversation oubliée (la tablette partagée, après 10 minutes sans geste) : la prochaine question en ouvre une neuve. */
  function oublier() { arreterReco(); E.fil = []; E.nouvelle = true; E.ouvert = false; E.cx = false; rendre(); }

  window.TrFormateur = { monter: monter, rendre: rendre, actualiser: actualiser, ouvrir: ouvrir, fermer: fermer, dire: dire, oublier: oublier,
    estOuvert: function () { return E.ouvert; } };
  (window.TrFormateurAttente || []).forEach(monter);
  window.TrFormateurAttente = { push: monter };
})();
