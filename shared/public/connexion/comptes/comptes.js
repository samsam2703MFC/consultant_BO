/*
 * La matrice des accès de la connexion commune (12/12/2026, src/connexion.php) : chaque consultant × les six portails,
 * l'administrateur, l'état (Actif · SMS envoyé · Désactivé), la fiche, et « Retirer les anciennes connexions ».
 * Une case se règle au clic (enregistrée tout de suite). Réservée aux administrateurs (connectés par SMS), et à
 * l'ancien mot de passe du siège tant que la matrice ne l'a pas retiré.
 */
(function () {
  'use strict';
  var local = /^(localhost|127\.0\.0\.1|\[::1\])$/.test(location.hostname);
  if (location.protocol === 'http:' && !local) { location.replace('https://' + location.host + location.pathname + location.search); return; }
  var API = '../../api/cockpit';
  var app = document.getElementById('app');
  var S = { d: null, filtre: 'actif', q: '', fiche: null, erreur: null, occupe: false, msg: null };

  function esc(v) { return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  function appel(m, chemin, corps) {
    var o = { method: m, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (corps) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(corps); }
    return fetch(API + chemin, o).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.status === 401) { location.replace('../?retour=' + encodeURIComponent(location.href)); throw new Error('Connexion demandée.'); }
        if (!r.ok) { throw new Error(j.error || ('Erreur ' + r.status)); }
        return j;
      });
    });
  }
  function initiales(n) { return String(n || '?').trim().split(/\s+/).slice(0, 2).map(function (x) { return x[0] || ''; }).join('').toUpperCase(); }
  function tel(t) { var c = String(t || ''); return c.length > 8 ? c.slice(0, 3) + ' ' + c.slice(3, 6) + ' ' + c.slice(6, 8) + ' ' + c.slice(8, 10) + ' ' + c.slice(10) : c; }
  function quand(d) {
    if (!d) { return '—'; }
    var t = new Date(String(d).replace(' ', 'T'));
    if (isNaN(t)) { return '—'; }
    var j = Math.round((new Date().setHours(0, 0, 0, 0) - new Date(t).setHours(0, 0, 0, 0)) / 86400000);
    var h = ('0' + t.getHours()).slice(-2) + ':' + ('0' + t.getMinutes()).slice(-2);
    return j <= 0 ? 'aujourd’hui ' + h : j === 1 ? 'hier ' + h : j < 7 ? 'il y a ' + j + ' j' : t.toLocaleDateString('fr-BE');
  }
  var ETATS = { actif: ['Actif', 'mx-b-actif'], attente: ['SMS envoyé', 'mx-b-attente'], desactive: ['Désactivé', 'mx-b-desactive'] };

  function lire() {
    return appel('GET', '/acces/comptes').then(function (d) { S.d = d; S.erreur = null; rendre(); })
      .catch(function (e) { S.erreur = e.message; rendre(); });
  }

  function rendre() {
    var tete = '<header class="mx-tete"><img src="../../hr/img/logo.png" alt="L’Atelier By" />'
      + (window.Portails ? window.Portails.html('pilotage') : '') + '<a href="../">‹ Connexion</a></header>';
    if (!S.d) { app.innerHTML = tete + '<div class="mx-page">' + (S.erreur ? '<p class="mx-err">' + esc(S.erreur) + '</p>' : '<p class="mx-vide">Chargement…</p>') + '</div>'; return; }
    var d = S.d, ps = d.portails;
    var compte = function (f) { return d.comptes.filter(function (c) { return f === 'tous' || c.etat === f; }).length; };
    var q = S.q.toLowerCase();
    var liste = d.comptes.filter(function (c) {
      return (S.filtre === 'tous' || c.etat === S.filtre) && (!q || (c.nom + ' ' + c.telephone + ' ' + c.email).toLowerCase().indexOf(q) >= 0);
    });
    var inter = '<button type="button" class="mx-inter" role="switch" data-act="seule" aria-checked="' + d.telephoneSeule + '"'
      + (!d.telephoneSeule && !d.adminConnecteParSms ? ' disabled title="Un administrateur doit d’abord s’être connecté par SMS."' : '') + ' aria-label="Retirer les anciennes connexions"></button>';
    var h = tete + '<div class="mx-page"><div class="mx-fil">Paramètres › Consultants et accès</div>'
      + '<div class="mx-titre"><h1 title="Une case cochée : le consultant voit ce portail dans son menu et peut l’ouvrir. Sa connexion : son numéro de mobile, un SMS ; la session dure 24 heures.">Consultants et accès aux portails</h1>'
      + '<button type="button" class="btn btn--primary" data-act="ajouter">＋ Ajouter un consultant</button></div>'
      + '<div class="mx-bandeau">' + inter + '<div>Retirer les anciennes connexions<small>'
      + (d.telephoneSeule ? 'Seul le téléphone ouvre les portails du siège : le mot de passe du siège et celui du CRM sont refusés.'
        : (d.adminConnecteParSms ? 'Le mot de passe du siège et celui du CRM ouvrent encore les portails.' : 'Possible dès qu’un administrateur s’est connecté par SMS.'))
      + '</small></div></div>'
      + (S.msg ? '<p class="cx-ok" role="status">' + esc(S.msg) + '</p>' : '') + (S.erreur ? '<p class="mx-err" role="alert">' + esc(S.erreur) + '</p>' : '')
      + '<div class="mx-filtres">' + [['actif', 'Actifs'], ['attente', 'En attente'], ['desactive', 'Désactivés'], ['tous', 'Tous']].map(function (f) {
        return '<button type="button" class="mx-f' + (S.filtre === f[0] ? ' on' : '') + '" data-act="filtre" data-f="' + f[0] + '">' + f[1] + ' · ' + compte(f[0]) + '</button>';
      }).join('') + '<input type="search" placeholder="Rechercher…" title="Nom, téléphone ou e-mail" value="' + esc(S.q) + '" data-q /></div>'
      + '<div class="mx-table-zone"><table class="mx-table"><thead><tr><th>Consultant</th>' + ps.map(function (p) { return '<th class="mx-c">' + esc(p.nom) + '</th>'; }).join('')
      + '<th class="mx-c">Admin.</th><th style="width:130px">Dernière connexion</th><th style="width:100px">État</th></tr></thead><tbody>';
    if (!liste.length) { h += '<tr><td colspan="' + (ps.length + 4) + '" class="mx-vide">' + (d.comptes.length ? 'Personne ici.' : 'Aucun consultant : ajoutez le premier.') + '</td></tr>'; }
    liste.forEach(function (c) {
      var e = ETATS[c.etat] || ETATS.actif;
      h += '<tr><td class="mx-qui" data-act="fiche" data-id="' + c.id + '"><span class="mx-av">' + esc(initiales(c.nom)) + '</span><b>' + esc(c.nom) + '</b>'
        + (c.admin ? '<span class="mx-role">Admin</span>' : '') + '<small>' + esc(tel(c.telephone)) + '</small></td>'
        + ps.map(function (p) {
          var on = c.portails.indexOf(p.cle) >= 0;
          return '<td class="mx-c"><button type="button" class="mx-case" role="checkbox" aria-checked="' + on + '" aria-label="' + esc(c.nom + ' — ' + p.nom) + '" data-act="case" data-id="' + c.id + '" data-p="' + p.cle + '"' + (c.actif ? '' : ' disabled') + '></button></td>';
        }).join('')
        + '<td class="mx-c"><button type="button" class="mx-case" role="checkbox" aria-checked="' + c.admin + '" aria-label="' + esc(c.nom + ' — administrateur') + '" data-act="admin" data-id="' + c.id + '"' + (c.actif ? '' : ' disabled') + '></button></td>'
        + '<td class="mx-der">' + esc(quand(c.derniereConnexion)) + '</td><td><span class="mx-badge ' + e[1] + '">' + e[0] + '</span></td></tr>';
    });
    h += '</tbody></table></div></div>' + (S.fiche ? fiche() : '');
    var focus = document.activeElement && document.activeElement.matches && document.activeElement.matches('[data-q]');
    app.innerHTML = h;
    if (focus) { var i = app.querySelector('[data-q]'); i.focus(); i.setSelectionRange(i.value.length, i.value.length); }
    if (S.fiche && S.fiche.nouveau) { var n = app.querySelector('.mx-fiche input[name=nom]'); if (n && !n.value) { n.focus(); } }
  }

  function fiche() {
    var f = S.fiche, ps = S.d.portails;
    var opt = function (cle, nom, on, act) {
      return '<button type="button" class="mx-opt" data-act="' + act + '" data-p="' + cle + '"><span class="mx-case" role="checkbox" aria-checked="' + on + '"></span>' + esc(nom) + '</button>';
    };
    return '<div class="mx-fond" data-act="fermer-fond"><div class="mx-fiche" role="dialog" aria-modal="true" aria-label="' + esc(f.nom || 'Nouveau consultant') + '">'
      + '<div style="display:flex;justify-content:space-between;align-items:center"><h2>' + esc(f.nouveau ? 'Nouveau consultant' : f.nom) + '</h2>'
      + '<button type="button" class="cx-lien" data-act="fermer" aria-label="Fermer">✕</button></div>'
      + (f.nouveau ? '' : '<p class="cx-sous" style="margin:6px 0 0">' + esc((ETATS[f.etat] || ETATS.actif)[0]) + ' · dernière connexion : ' + esc(quand(f.derniereConnexion)) + '</p>')
      + '<form data-form="fiche" novalidate><label>Prénom et nom</label><input type="text" name="nom" value="' + esc(f.nom) + '" autocomplete="off" required />'
      + '<label>Téléphone (mobile)</label><div class="cx-tel">' + listePays(paysDe(f.telephone) || '+32')
      + '<input type="tel" name="telephone" value="' + esc(national(f.telephone)) + '" placeholder="470 12 34 56" required /></div>'
      + '<label>E-mail (facultatif)</label><input type="email" name="email" value="' + esc(f.email) + '" title="Relie le compte du CRM de même adresse." />'
      + '<label>Accès aux portails</label><div class="mx-grille">'
      + ps.map(function (p) { return opt(p.cle, p.nom, f.portails.indexOf(p.cle) >= 0, 'f-portail'); }).join('')
      + opt('admin', 'Administrateur (gère les accès)', f.admin, 'f-admin') + '</div>'
      + (S.erreur ? '<p class="mx-err" role="alert">' + esc(S.erreur) + '</p>' : '')
      + '<div class="mx-pied">' + (f.nouveau ? '<span></span>' : '<button type="button" class="btn btn--ghost btn--sm mx-danger" data-act="actif">' + (f.actif ? 'Désactiver' : 'Réactiver') + '</button>')
      + '<div>' + (f.nouveau ? '' : '<button type="button" class="btn btn--ghost btn--sm" data-act="partout" title="Ferme ses sessions ouvertes sur tous ses appareils.">Déconnecter partout</button>'
        + '<button type="button" class="btn btn--ghost btn--sm" data-act="sms"' + (f.actif ? '' : ' disabled') + '>Envoyer un SMS de connexion</button>')
      + '<button type="submit" class="btn btn--primary btn--sm"' + (S.occupe ? ' disabled' : '') + '>' + (f.nouveau ? 'Ajouter et envoyer le SMS' : 'Enregistrer') + '</button></div></div></form></div></div>';
  }

  /** L'indicatif devant le champ (12/12/2026, Sam : « les numéros de téléphone sont +32 ou +48 »). */
  var PAYS = [['+32', 'BE'], ['+48', 'PL']];
  function listePays(choisi) {
    return '<select class="cx-pays" name="pays" aria-label="Indicatif du pays">' + PAYS.map(function (p) {
      return '<option value="' + p[0] + '"' + (p[0] === choisi ? ' selected' : '') + '>' + p[1] + ' ' + p[0] + '</option>';
    }).join('') + '</select>';
  }
  function paysDe(t) {
    var c = String(t || '').replace(/\s/g, '');
    for (var i = 0; i < PAYS.length; i++) { if (c.indexOf(PAYS[i][0]) === 0) { return PAYS[i][0]; } }
    return null;
  }
  function national(t) { var c = String(t || '').trim(); return paysDe(c) ? c.replace(/^\+\d{2}\s*/, '') : c; }

  function compteDe(id) { return S.d.comptes.filter(function (c) { return String(c.id) === String(id); })[0]; }
  function ecrire(chemin, corps, msg, methode) {
    S.occupe = true; S.erreur = null;
    return appel(methode || 'PUT', chemin, corps).then(function (d) {
      S.d = Object.assign(S.d, d); S.occupe = false; S.msg = msg || null;
      if (S.fiche && !S.fiche.nouveau) { var c = compteDe(S.fiche.id); if (c) { S.fiche = Object.assign({}, c); } }
      rendre(); return d;
    }).catch(function (e) { S.occupe = false; S.erreur = e.message; rendre(); throw e; });
  }
  function lireFiche() {
    var f = app.querySelector('form[data-form=fiche]');
    if (!f) { return; }
    S.fiche.nom = f.nom.value; S.fiche.email = f.email.value;
    // L'indicatif choisi devant le champ (+32 ou +48) : « 470 12 34 56 » avec BE vaut +32… ; un « + » tapé garde le sien.
    var t = f.telephone.value.trim(), pays = f.pays.value === '+48' ? '+48' : '+32';
    S.fiche.telephone = !t || /^\+/.test(t) ? t : (/^00/.test(t) ? '+' + t.slice(2) : pays + t.replace(/^0/, ''));
  }

  app.addEventListener('input', function (e) { if (e.target.matches('[data-q]')) { S.q = e.target.value; rendre(); } });
  app.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b) { return; }
    var a = b.dataset.act;
    if (a === 'fermer-fond' && e.target !== b) { return; }
    if (a === 'filtre') { S.filtre = b.dataset.f; rendre(); }
    if (a === 'ajouter') { S.erreur = null; S.fiche = { nouveau: true, nom: '', telephone: '', email: '', portails: [], admin: false, actif: true }; rendre(); }
    if (a === 'fiche') { S.erreur = null; S.fiche = Object.assign({}, compteDe(b.dataset.id)); rendre(); }
    if (a === 'fermer' || a === 'fermer-fond') { S.fiche = null; S.erreur = null; rendre(); }
    if (a === 'case' || a === 'admin') {
      var c = compteDe(b.dataset.id);
      if (a === 'admin') { ecrire('/acces/comptes/' + c.id, { admin: !c.admin }, null).catch(function () {}); return; }
      var ps = c.portails.indexOf(b.dataset.p) >= 0 ? c.portails.filter(function (x) { return x !== b.dataset.p; }) : c.portails.concat([b.dataset.p]);
      ecrire('/acces/comptes/' + c.id, { portails: ps }, null).catch(function () {});
    }
    if (a === 'seule') {
      var oui = b.getAttribute('aria-checked') !== 'true';
      if (oui && !confirm('Retirer les anciennes connexions ? Le mot de passe du siège et celui du CRM ne marcheront plus : seul le téléphone ouvrira les portails.')) { return; }
      ecrire('/acces/reglages', { telephoneSeule: oui }, oui ? 'Anciennes connexions retirées.' : 'Anciennes connexions rétablies.').catch(function () {});
    }
    if (a === 'f-portail') {
      lireFiche();
      var p = b.dataset.p, l = S.fiche.portails;
      S.fiche.portails = l.indexOf(p) >= 0 ? l.filter(function (x) { return x !== p; }) : l.concat([p]);
      rendre();
    }
    if (a === 'f-admin') { lireFiche(); S.fiche.admin = !S.fiche.admin; rendre(); }
    if (a === 'actif') {
      if (S.fiche.actif && !confirm('Désactiver ' + S.fiche.nom + ' ? Ses sessions sont fermées et il ne pourra plus se connecter.')) { return; }
      ecrire('/acces/comptes/' + S.fiche.id, { actif: !S.fiche.actif }, S.fiche.actif ? S.fiche.nom + ' est désactivé.' : S.fiche.nom + ' est réactivé.').catch(function () {});
    }
    if (a === 'partout') { ecrire('/acces/comptes/' + S.fiche.id + '/sortir', {}, null, 'POST').then(function (d) { S.msg = d.fermees + ' session(s) fermée(s).'; rendre(); }).catch(function () {}); }
    if (a === 'sms') { ecrire('/acces/comptes/' + S.fiche.id + '/sms', {}, null, 'POST').then(function (d) { S.msg = d.sms ? 'SMS de connexion envoyé à ' + S.fiche.nom + '.' : 'Le SMS n’est pas parti (SMS du CRM).'; rendre(); }).catch(function () {}); }
  });
  app.addEventListener('submit', function (e) {
    e.preventDefault();
    lireFiche();
    var f = S.fiche;
    var corps = { nom: f.nom, telephone: f.telephone, email: f.email, portails: f.portails, admin: f.admin };
    var p = f.nouveau ? ecrire('/acces/comptes', Object.assign(corps, { envoyerSms: true }), null, 'POST') : ecrire('/acces/comptes/' + f.id, corps, 'Enregistré.');
    p.then(function (d) {
      if (f.nouveau) { S.msg = f.nom + ' ajouté' + (d.sms ? ' : son SMS de connexion est parti.' : ' (le SMS n’est pas parti : envoyez-le depuis sa fiche).'); S.filtre = 'attente'; }
      S.fiche = null; rendre();
    }).catch(function () {});
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && S.fiche) { S.fiche = null; S.erreur = null; rendre(); } });
  lire();
})();
