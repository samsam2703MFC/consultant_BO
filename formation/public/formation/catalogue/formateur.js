/* Le Formateur de Trooper dans le catalogue des manuels (04/12/2026, Sam : « il faut que l'agent Trooper formation soit dans
 * la vidéo et le Manuel opératoire, pour demander comment il peut aider » ; maquette validée — formation/docs/maquettes/
 * formateur-trooper/ —, puis « ouvrir aux franchisés », « ici »).
 *
 * Fermé : en bas à droite, le Formateur (poste MET-32 de Trooper) et sa bulle « Bonjour ! Comment puis-je t'aider ? » ; ✕
 * referme la bulle pour la visite, le Formateur reste. Un clic : la scène de Trooper, sa bulle dit où l'on est, trois
 * demandes propres à la page, « Écris au Formateur… » et le micro (la dictée du navigateur, quand il en a une).
 * Pages : la Médiathèque (#/videos…) et le Manuel opératoire (#/m/operatoire…). Le catalogue dit où l'on est
 * (window.CtCatalogue.ou(), événement « ct:ou » à chaque page tournée).
 *
 * Il parle par Trooper (trooper/public/trooper/api/formateur.php, src/formateur.php), servi à côté du site : l'adresse est
 * celle de data-trooper (chemin relatif à la page, ../../trooper/ par défaut). Une vraie connexion est exigée : la session
 * de Trooper (identifiants de l'ERP : franchisé, consultant, siège) ou le mot de passe du siège du cockpit ; sinon la bulle
 * propose de se connecter (api/connexion.php). Rien n'est gardé dans le navigateur, sauf « bulle fermée » pour la visite. */
(function () {
  'use strict';
  var script = document.currentScript;
  var BASE = new URL((script && script.getAttribute('data-trooper')) || '../../trooper/', location.href).href;
  var API = BASE + 'api/';
  var PORTRAIT = BASE + 'metiers/trooper_M04-direction_MET-32_formateur_H2-content.svg';
  var MICRO = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg>';
  var Reco = window.SpeechRecognition || window.webkitSpeechRecognition || null;

  var E = { ouvert: false, etat: null, chargement: null, fil: [], enCours: false, nouvelle: false, cx: false, reco: null,
    discret: (function () { try { return sessionStorage.getItem('ctFormateur') === 'discret'; } catch (e) { return false; } })() };

  /* ── petits outils ── */
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ou() { try { return (window.CtCatalogue && window.CtCatalogue.ou()) || { vue: 'catalogue' }; } catch (e) { return { vue: 'catalogue' }; } }
  function nl() { return ou().langue === 'nl'; }
  function T(fr, nlTxt) { return nl() ? nlTxt : fr; }
  /** Il se montre dans la Médiathèque et dans le Manuel opératoire (les pages validées). */
  function ici() { var o = ou(); return o.vue === 'videos' || (o.vue === 'manuel' && o.manuel === 'operatoire'); }
  function prenom() { var p = E.etat && E.etat.moi && E.etat.moi.prenom; return p ? ' ' + p : ''; }

  /** Ce qu'il dit, page par page : la bulle fermée, l'accueil de la scène, trois demandes [libellé, ce qui part]. */
  function textes() {
    var o = ou();
    if (o.vue === 'videos') return {
      bulle: T('Bonjour ! Comment puis-je t’aider ?', 'Hallo! Hoe kan ik je helpen?'),
      accueil: T('Bonjour' + prenom() + ' ! Dis-moi ce que tu veux apprendre, je te trouve la bonne vidéo. Comment puis-je t’aider ?',
        'Hallo' + prenom() + '! Zeg me wat je wilt leren, ik zoek de juiste video. Hoe kan ik je helpen?'),
      // « Corriger un ticket » de la maquette : aucune vidéo ne le montre ; « faire les horaires » en a une (equipe-horaires).
      sug: [[T('Faire les horaires', 'De uurroosters maken'), T('Comment faire les horaires de mon équipe ? Montre-moi la vidéo.', 'Hoe maak ik de uurroosters van mijn team? Toon me de video.')],
        [T('Par où commencer ?', 'Waar begin ik?'), T('Je débute : par quelles vidéos commencer ?', 'Ik ben nieuw: met welke video’s begin ik?')],
        [T('Demander une vidéo', 'Een video vragen'), T('Je cherche une vidéo sur un geste précis.', 'Ik zoek een video over een bepaalde handeling.')]]
    };
    if (o.doc) return {
      bulle: T('Bonjour ! Une question sur cet article ?', 'Hallo! Een vraag over dit artikel?'),
      accueil: T('Bonjour' + prenom() + ' ! Tu lis la page ' + (o.titre || 'ouverte') + '. Comment puis-je t’aider ?',
        'Hallo' + prenom() + '! Je leest de pagina ' + (o.titre || '') + '. Hoe kan ik je helpen?'),
      sug: [[T('Résume-le en 3 points', 'Vat het samen in 3 punten'), T('Résume cet article en 3 points.', 'Vat dit artikel samen in 3 punten.')],
        [T('Pose-moi 3 questions', 'Stel me 3 vragen'), T('Pose-moi 3 questions pour vérifier que j’ai compris cet article.', 'Stel me 3 vragen om te controleren of ik dit artikel begrepen heb.')],
        [T('La vidéo du geste', 'De video van de handeling'), T('Y a-t-il une vidéo qui montre ce qu’explique cet article ?', 'Is er een video die toont wat dit artikel uitlegt?')]]
    };
    return {
      bulle: T('Bonjour ! Comment puis-je t’aider ?', 'Hallo! Hoe kan ik je helpen?'),
      accueil: T('Bonjour' + prenom() + ' ! Tu feuillettes le Manuel opératoire. Comment puis-je t’aider ?', 'Hallo' + prenom() + '! Je bladert door het operationeel handboek. Hoe kan ik je helpen?'),
      sug: [[T('Par où commencer ?', 'Waar begin ik?'), T('Je débute : quels articles du Manuel lire d’abord ?', 'Ik ben nieuw: welke artikels lees ik eerst?')],
        [T('Trouver un article', 'Een artikel zoeken'), T('Je cherche l’article qui explique un geste précis.', 'Ik zoek het artikel dat een bepaalde handeling uitlegt.')],
        [T('Une vidéo', 'Een video'), T('Je préfère une vidéo : laquelle regarder ?', 'Ik heb liever een video: welke bekijk ik?')]]
    };
  }

  /** Un markdown réduit, sûr : titres, listes, gras, et les seuls liens du catalogue (#/…). */
  function md(s) {
    var lignes = String(s || '').split(/\r?\n/), h = '', liste = '';
    function fermer() { if (liste) { h += '</' + liste + '>'; liste = ''; } }
    function enLigne(t) {
      return esc(t).replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>').replace(/\[([^\]]{1,160})\]\((#\/[A-Za-z0-9_\-./%]{1,160})\)/g, function (m, txt, href) {
        return '<a href="' + href + '">' + txt + '</a>';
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
  function monter() {
    if (!racine) {
      racine = document.createElement('div');
      racine.className = 'trf';
      // Les touches tapées ici ne tournent pas les pages du manuel (flèches, Échap du catalogue).
      racine.addEventListener('keydown', function (e) { e.stopPropagation(); if (e.key === 'Escape' && E.ouvert) fermer(); });
      racine.addEventListener('click', clic);
      racine.addEventListener('submit', function (e) { e.preventDefault(); });
      document.body.appendChild(racine);
    }
    return racine;
  }
  function rendre() {
    var r = monter();
    if (!ici()) { r.innerHTML = ''; return; }
    var tx = textes();
    if (!E.ouvert) {
      r.innerHTML = '<div class="trf-ag' + (E.discret ? ' discret' : '') + '">' +
        (E.discret ? '' : '<div class="trf-b" data-trf="ouvrir" role="button" tabindex="0"><span class="trf-qui">Formateur</span>' + esc(tx.bulle) +
          '<button type="button" class="trf-x" data-trf="discret" aria-label="' + esc(T('Fermer la bulle', 'Ballon sluiten')) + '">✕</button></div>') +
        '<button type="button" class="trf-por" data-trf="ouvrir" aria-label="' + esc(T('Parler au Formateur', 'Met de Formateur praten')) + '"><img src="' + esc(PORTRAIT) + '" alt=""></button></div>';
      return;
    }
    r.innerHTML = '<section class="trf-sc" role="dialog" aria-label="' + esc(T('Le Formateur', 'De Formateur')) + '">' +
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
    if (!E.etat.connecte || E.cx) return connexion();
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
    return '<div class="trf-b trf-lui"><span class="trf-qui">Formateur</span>' +
      esc(T('Pour te répondre, je dois savoir qui tu es : connecte-toi avec ton compte de l’ERP.', 'Om je te antwoorden moet ik weten wie je bent: log in met je ERP-account.')) +
      '<div class="trf-cx"><input type="tel" autocomplete="username" data-trf-cx="tel" placeholder="' + esc(T('Téléphone (04…)', 'Telefoon (04…)')) + '">' +
      '<input type="password" autocomplete="current-password" data-trf-cx="mdp" placeholder="' + esc(T('Mot de passe', 'Wachtwoord')) + '">' +
      '<span class="trf-err" role="alert"></span>' +
      '<button type="button" class="trf-ok" data-trf="connecter">' + esc(T('Me connecter', 'Inloggen')) + '</button></div></div>';
  }

  /* ── les gestes ── */
  function clic(e) {
    var b = e.target.closest('[data-trf]'); if (!b) return;
    var q = b.getAttribute('data-trf');
    if (q === 'discret') { e.stopPropagation(); E.discret = true; try { sessionStorage.setItem('ctFormateur', 'discret'); } catch (x) { /* */ } rendre(); return; }
    if (q === 'ouvrir') { ouvrir(); return; }
    if (q === 'fermer') { fermer(); return; }
    if (q === 'nouvelle') { E.fil = []; E.nouvelle = true; rendre(); focus(); return; }
    if (q === 'dire') { dire(b.getAttribute('data-texte')); return; }
    if (q === 'micro') { ecouter(); return; }
    if (q === 'connecter') { connecter(); return; }
  }
  function ouvrir() {
    E.ouvert = true; rendre(); charger().then(function () { rendre(); focus(); });
  }
  function fermer() { arreterReco(); E.ouvert = false; rendre(); }
  function focus() { var i = racine && racine.querySelector(E.etat && !E.etat.connecte ? '[data-trf-cx="tel"]' : '.trf-bas input'); if (i && !i.disabled) i.focus(); }

  function charger() {
    if (E.chargement) return E.chargement;
    E.chargement = fetch(API + 'formateur.php', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' })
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

  function connecter() {
    var tel = racine.querySelector('[data-trf-cx="tel"]'), mdp = racine.querySelector('[data-trf-cx="mdp"]'), err = racine.querySelector('.trf-err'), ok = racine.querySelector('[data-trf="connecter"]');
    if (!tel.value.trim() || !mdp.value) { err.textContent = T('Ton téléphone et ton mot de passe de l’ERP.', 'Je telefoon en je ERP-wachtwoord.'); return; }
    ok.disabled = true; err.textContent = '';
    fetch(API + 'connexion.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1', Accept: 'application/json' },
      body: JSON.stringify({ realm: 'auto', telephone: tel.value, mot_de_passe: mdp.value }) })
      .then(function (r) { return r.json().then(function (j) { return [r.status, j]; }); })
      .then(function (x) {
        if (x[0] !== 200) { ok.disabled = false; err.textContent = (x[1] && x[1].erreur) || T('Connexion refusée.', 'Inloggen geweigerd.'); return; }
        E.cx = false; E.etat = null; rendre();
        return charger().then(function () { rendre(); focus(); });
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
    fetch(API + 'formateur.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1', Accept: 'text/event-stream' }, body: JSON.stringify(corps) })
      .then(function (r) {
        if (r.status === 401) { E.fil.pop(); E.etat = { connecte: false }; E.cx = true; return null; }
        if (!/event-stream/.test(r.headers.get('content-type') || '')) return r.json().then(function (j) { x.erreur = (j && j.erreur) || ('HTTP ' + r.status); x.fini = true; });
        return lireFlux(r, x);
      })
      .then(function () { if (!x.fini && !x.erreur && x.question) return suivre(x, 0); if (!x.fini && !x.erreur) x.erreur = T('La réponse s’est perdue en route. Repose ta question.', 'Het antwoord is onderweg verloren gegaan. Stel je vraag opnieuw.'); },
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
      .then(function () { return fetch(API + 'formateur.php?q=' + x.question, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } }); })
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

  /* ── au départ, et à chaque page ── */
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !racine || !racine.contains(e.target)) return;
    if (e.target.matches('.trf-bas input')) { e.preventDefault(); var v = e.target.value; e.target.value = ''; dire(v); }
    else if (e.target.matches('[data-trf-cx]')) { e.preventDefault(); connecter(); }
    else if (e.target.matches('.trf-ag [data-trf="ouvrir"]')) { e.preventDefault(); ouvrir(); }
  }, true);
  document.addEventListener('ct:ou', function () { if (!E.ouvert || !E.fil.length) rendre(); });
  window.addEventListener('hashchange', function () { setTimeout(function () { if (!E.ouvert || !E.fil.length) rendre(); else if (!ici()) { E.ouvert = false; rendre(); } }, 30); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', rendre); else rendre();
  window.CtFormateur = { ouvrir: ouvrir, fermer: fermer, dire: dire };
})();
