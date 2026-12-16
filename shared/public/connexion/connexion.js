/*
 * La page de connexion du cockpit (13/11/2026, src/acces.php).
 *   - Siège : le mot de passe du cockpit. La première fois (ou « mot de passe oublié »), il se crée en prouvant qu'on
 *     tient le compte ERP du cockpit (« Mon compte » : téléphone et mot de passe), que le serveur compare au sien.
 *   - Magasin : le magasin et son code, que le siège génère ici même, une fois connecté (« Codes des magasins »).
 *   - Console franchisé : seulement quand elle répond sur le serveur (même compte que la page RH).
 * Ensuite la page demandée (?retour=, même origine seulement) se rouvre ; sans retour : le cockpit pour le siège, le
 * dashboard pour un magasin. ?sortir=1 : déconnexion.
 *
 * La connexion commune des consultants (12/12/2026, src/connexion.php, maquettes docs/maquettes/connexion-commune/) :
 * le volet « Siège » demande le numéro de mobile, envoie un SMS (code à 6 chiffres et lien, 15 min), puis montre
 * « Bonjour <prénom>, où allez-vous ? » avec les seuls portails permis (un seul : on y va). ?l=<jeton> : le lien du SMS,
 * POSTÉ par la page (un antivirus qui ouvre le lien ne consomme rien). ?choix=1 : le choix du portail. L'ancien mot de
 * passe du siège reste un lien discret tant que la matrice ne l'a pas retiré.
 */
(function () {
  'use strict';
  var local = /^(localhost|127\.0\.0\.1|\[::1\])$/.test(location.hostname);
  if (location.protocol === 'http:' && !local) {
    location.replace('https://' + location.host + location.pathname + location.search);
    return;
  }
  var API = '../api/cockpit';
  var q = new URLSearchParams(location.search);
  var app = document.getElementById('app');
  var S = { pays: (function () { try { return localStorage.getItem('atelierby.connexion.pays') === '+48' ? '+48' : '+32'; } catch (e) { return '+32'; } })(), tel: '', etape: 'tel', mobile: '', renvoi: 0, connexion: null, volet: 'siege', creer: false, erreur: null, occupe: false, moi: null, cfg: null, shop: '', codes: null, nouveau: null, bo: 'franchisee' };
  try { var dernier = localStorage.getItem('acces.volet'); if (dernier === 'magasin' || dernier === 'siege') { S.volet = dernier; } S.shop = localStorage.getItem('acces.shop') || ''; } catch (e) { /* stockage fermé */ }

  function esc(v) { return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

  /** La page à rouvrir : celle de ?retour= si elle est sur ce serveur, sinon l'accueil de la session. */
  function retour(moi) {
    var r = q.get('retour');
    if (r) {
      try { var u = new URL(r, location.href); if (u.origin === location.origin && !/\/connexion\//.test(u.pathname)) { return u.href; } } catch (e) { /* adresse illisible */ }
    }
    if (moi && moi.role === 'franchise' && moi.shops && moi.shops.length) { return '../dashboard/?shop=' + encodeURIComponent(moi.shops[0]); }
    return '../';
  }

  function appel(methode, chemin, corps) {
    var o = { method: methode, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (corps) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(corps); }
    return fetch(API + chemin, o).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok) { throw new Error(j.error || j.message || ('Erreur ' + r.status)); }
        return j;
      });
    });
  }

  function consoleAppel(bo, action, corps, csrf) {
    var h = { 'Content-Type': 'application/json', Accept: 'application/json' };
    if (csrf) { h['X-CSRF-Token'] = csrf; }
    return fetch(S.cfg.console + '/bo/' + bo + '/' + action, { method: 'POST', credentials: 'same-origin', headers: h, body: JSON.stringify(corps || {}) })
      .then(function (r) {
        return r.json().catch(function () { return null; }).then(function (j) {
          if (!r.ok) { throw new Error(r.status === 401 || r.status === 403 ? 'Adresse e-mail ou mot de passe incorrect.' : ((j && j.error) || ('Erreur ' + r.status))); }
          return j;
        });
      });
  }

  /** Le portail d'où l'on vient (12/12/2026) : « Portail Formation » quand ?retour= vise /formation/, sinon rien. */
  function portailDuRetour() {
    try { var u = new URL(q.get('retour') || '', location.href); if (u.origin === location.origin && /^\/formation\//.test(u.pathname)) { return 'Portail Formation'; } } catch (e) { /* adresse illisible */ }
    return '';
  }
  function carte(titre, contenu, large) {
    var portail = portailDuRetour() || (S.volet === 'siege' ? 'Connexion des consultants' : '');
    return '<div class="hr-login"><div class="hr-login__card' + (large ? ' cx-large' : '') + '"><img src="../hr/img/logo.png" alt="L’Atelier By" />'
      + (portail ? '<div style="font-size:10px;letter-spacing:.2em;text-transform:uppercase;color:var(--accent,#8D1D2C);margin-top:9px">' + esc(portail) + '</div>' : '')
      + '<h1>' + titre + '</h1>' + contenu + '</div></div>';
  }
  function champ(libelle, nom, type, attrs) {
    return '<label class="field field--grow">' + libelle + '<input type="' + type + '" name="' + nom + '" ' + (attrs || '') + ' /></label>';
  }
  function erreur() { return S.erreur ? '<p class="error">' + esc(S.erreur) + '</p>' : ''; }
  function bouton(txt) { return '<button type="submit" class="btn btn--primary"' + (S.occupe ? ' disabled' : '') + '>' + (S.occupe ? 'Un instant…' : txt) + '</button>'; }

  var SIGLES = { marketing: 'M', recrutement: 'R', formation: 'F', ouvertures: 'O', pilotage: 'P', agents: 'IA', commercial: 'C' };
  function quand(d) {
    if (!d) { return 'Jamais'; }
    var t = new Date(String(d).replace(' ', 'T'));
    if (isNaN(t)) { return ''; }
    var h = ('0' + t.getHours()).slice(-2) + ':' + ('0' + t.getMinutes()).slice(-2);
    var j = Math.round((new Date().setHours(0, 0, 0, 0) - new Date(t).setHours(0, 0, 0, 0)) / 86400000);
    return j <= 0 ? 'aujourd’hui ' + h : j === 1 ? 'hier ' + h : 'il y a ' + j + ' jours';
  }
  /** « Bonjour Pierre, où allez-vous ? » : les portails permis, chacun par « aller » (ticket si l'hôte diffère). */
  function rendreChoix() {
    var c = S.connexion || {};
    var m = S.moi || {};
    var compte = m.compte || {};
    var prenom = c.prenom || String(compte.nom || m.nom || '').split(' ')[0];
    var ps = (c.portails || m.portails || []);
    var h = '<div class="cx-ok" role="status">✓ Connecté' + (compte.nom || c.nom ? ' — ' + esc(compte.nom || c.nom) : '') + '</div>'
      + '<h1 style="margin-top:6px">Bonjour ' + esc(prenom) + ', où allez-vous ?</h1>'
      + '<p class="cx-sous">Vos portails. Vous passerez de l’un à l’autre par le menu « Portail » en haut de chaque rail.</p>';
    if (!ps.length) {
      h += '<p class="error">Aucun portail n’est ouvert pour votre compte : demandez-le à un administrateur.</p>';
    } else {
      h += '<div class="cx-grille">' + ps.map(function (p) {
        var href = API + '/acces/aller?vers=' + encodeURIComponent(p.cle);
        return '<a class="cx-pc' + (p.url ? '' : ' is-off') + '" href="' + esc(href) + '"><span class="portails__sigle">' + esc(SIGLES[p.cle] || '·') + '</span>'
          + '<div><b>' + esc(p.nom) + '</b><small>' + esc(p.url ? p.role : 'Adresse inconnue') + '</small>'
          + (c.dernier === p.cle ? '<div class="cx-der">Dernière visite</div>' : '') + '</div></a>';
      }).join('') + '</div>';
    }
    h += '<div class="cx-ligne">' + (compte.admin || c.admin ? '<a class="cx-lien" href="comptes/">Consultants et accès</a>' : '<span></span>')
      + '<button type="button" class="cx-lien" data-act="sortir">Se déconnecter</button></div>' + erreur();
    app.innerHTML = carte('', h, true).replace('<h1></h1>', '');
    var premier = app.querySelector('.cx-pc:not(.is-off)');
    if (premier) { premier.focus(); }
  }

  function rendreConnecte() {
    var m = S.moi;
    if (m.compte || S.connexion) { rendreChoix(); return; }
    var qui = m.role === 'siege' ? 'Siège' : (m.nom || 'Magasin');
    var h = '<p style="margin-top:1rem">Connecté : <strong>' + esc(qui) + '</strong>' + (m.source === 'console' ? ' · console franchisé' : '') + '</p>'
      + '<a class="btn btn--primary" style="margin-top:1rem;width:100%;justify-content:center" href="' + esc(retour(m)) + '">Continuer</a>'
      + '<button type="button" class="btn btn--ghost" style="margin-top:.6rem;width:100%" data-act="sortir">Se déconnecter</button>';
    if (m.role === 'siege') {
      h += '<a class="btn btn--ghost" style="margin-top:.6rem;width:100%;justify-content:center" href="comptes/">Consultants et accès aux portails</a>';
      h += '<h2 style="margin:1.8rem 0 .3rem;font-size:16px;font-weight:400">Codes des magasins</h2>'
        + '<p class="muted" style="font-size:12px">Chaque magasin ouvre son dashboard avec son code, et seulement le sien. Un nouveau code remplace l’ancien et déconnecte les appareils du magasin. Le code s’affiche une seule fois : notez-le.</p>';
      if (!S.codes) { h += '<p class="muted">Chargement…</p>'; }
      else {
        h += '<div style="margin-top:.6rem;display:flex;flex-direction:column;gap:6px">' + S.codes.map(function (c) {
          var neuf = S.nouveau && S.nouveau.shop === c.id ? '<div style="margin-top:6px;padding:10px 12px;border-radius:8px;background:#f6efe9;font:600 20px/1.2 ui-monospace,monospace;letter-spacing:2px;text-align:center" data-code="' + esc(c.id) + '">' + esc(S.nouveau.code) + '</div>' : '';
          return '<div style="border:1px solid var(--line);border-radius:8px;padding:8px 10px"><div style="display:flex;align-items:center;gap:8px">'
            + '<span style="flex:1">' + esc(c.nom) + '<br><span class="muted" style="font-size:11px">' + (c.defini ? 'code depuis le ' + esc((c.le || '').replace(/^(\d{4})-(\d{2})-(\d{2})/, '$3/$2/$1')) : 'pas de code') + '</span></span>'
            + '<button type="button" class="btn btn--sm" data-act="code" data-shop="' + esc(c.id) + '">' + (c.defini ? 'Nouveau code' : 'Créer un code') + '</button>'
            + (c.defini ? '<button type="button" class="btn btn--ghost btn--sm" data-act="retirer" data-shop="' + esc(c.id) + '">Retirer</button>' : '')
            + '</div>' + neuf + '</div>';
        }).join('') + '</div>';
      }
      h += erreur();
    }
    app.innerHTML = carte('Cockpit du réseau', h);
  }

  function rendre() {
    if (S.moi && S.moi.connecte && S.moi.source !== 'ouvert') { rendreConnecte(); return; }
    var c = S.cfg || { magasins: [], motDePasse: true };
    var volets = [['siege', 'Siège'], ['magasin', 'Magasin']].concat(c.console ? [['console', 'Console']] : []);
    var h = S.volet === 'siege' && S.etape === 'code' && !S.creer ? '' : '<div class="hr-login__who" role="radiogroup" aria-label="Qui se connecte">' + volets.map(function (v) {
        return '<button type="button" class="choice-pill' + (S.volet === v[0] ? ' is-on' : '') + '" data-act="volet" data-volet="' + v[0] + '" aria-pressed="' + (S.volet === v[0]) + '">' + v[1] + '</button>';
      }).join('') + '</div>';
    if (S.volet === 'siege' && !S.creer && S.etape === 'tel') {
      h += '<form data-form="telephone" novalidate><p class="cx-sous" style="margin-top:14px">Une seule connexion pour vos portails : Marketing, Recrutement, Formation, Pilotage, Agents IA et Commercial.</p>'
        + '<label class="field field--grow" for="cx-mobile">Numéro de téléphone</label>'
        + '<div class="cx-tel">' + listePays('pays', paysDe(S.mobile) || S.pays) + '<input id="cx-mobile" type="tel" name="mobile" inputmode="tel" autocomplete="tel" placeholder="' + (S.pays === '+48' ? '728 038 049' : '470 12 34 56') + '" value="' + esc(national(S.mobile)) + '" required /></div>'
        + erreur() + bouton('Recevoir mon SMS de connexion').replace('class="btn btn--primary"', 'class="btn btn--primary cx-btn"') + '</form>'
        + '<div class="cx-sep"></div><div class="cx-note">Le SMS contient un lien et un code à 6 chiffres. La connexion reste ouverte 24 heures sur cet appareil.</div>'
        + (c.telephoneSeule ? '' : '<button type="button" class="cx-lien" style="margin-top:10px" data-act="etape" data-e="mdp">Ancien mot de passe du siège</button>');
    } else if (S.volet === 'siege' && !S.creer && S.etape === 'code') {
      var reste = Math.max(0, Math.ceil((S.renvoi - Date.now()) / 1000));
      var cases = '';
      for (var i = 0; i < 6; i++) { cases += '<input type="text" inputmode="numeric" ' + (i === 0 ? 'autocomplete="one-time-code" ' : 'autocomplete="off" ') + 'aria-label="Chiffre ' + (i + 1) + '" data-i="' + i + '" />'; }
      h += '<form data-form="code" novalidate><p class="cx-sous" style="margin-top:14px">SMS envoyé au <span style="color:var(--ink)">' + esc(masque(S.mobile)) + '</span>, si ce numéro a un accès. Ou touchez simplement le lien du SMS.</p>'
        + '<div class="cx-code">' + cases + '</div>' + erreur() + bouton('Se connecter').replace('class="btn btn--primary"', 'class="btn btn--primary cx-btn"') + '</form>'
        + '<div class="cx-ligne"><span class="cx-compte" data-renvoi>' + (reste > 0 ? 'Renvoyer le SMS dans 0:' + ('0' + reste).slice(-2) : '<button type="button" class="cx-lien" data-act="renvoyer">Renvoyer le SMS</button>') + '</span>'
        + '<button type="button" class="btn btn--ghost btn--sm" data-act="etape" data-e="tel">Changer de numéro</button></div>';
    } else if (S.volet === 'siege' && (S.creer || !c.motDePasse)) {
      h += '<form data-form="creer" novalidate>'
        + '<p class="muted" style="font-size:12px;margin:.8rem 0 .2rem">' + (c.motDePasse ? 'Mot de passe oublié : prouvez que vous tenez le compte ERP du cockpit, puis choisissez-en un nouveau. Toutes les sessions ouvertes seront fermées.' : 'Première connexion : prouvez que vous tenez le compte ERP du cockpit (« Mon compte » : son téléphone et son mot de passe), puis choisissez le mot de passe du siège.') + '</p>'
        + champ('Téléphone du compte ERP', 'telephone', 'tel', 'autocomplete="username" required value="' + esc(S.tel) + '"')
        + champ('Mot de passe du compte ERP', 'motDePasseErp', 'password', 'autocomplete="off" required')
        + champ('Nouveau mot de passe du siège', 'motDePasse', 'password', 'autocomplete="new-password" minlength="10" required')
        + champ('Le même, une seconde fois', 'encore', 'password', 'autocomplete="new-password" required')
        + erreur() + bouton(c.motDePasse ? 'Réinitialiser' : 'Créer et se connecter') + '</form>'
        + (c.motDePasse ? '<button type="button" class="btn btn--ghost btn--sm" style="margin-top:.6rem" data-act="creer" data-v="0">Retour</button>' : '');
    } else if (S.volet === 'siege') {
      h += '<form data-form="siege" novalidate>' + champ('Mot de passe du siège', 'motDePasse', 'password', 'autocomplete="current-password" required')
        + erreur() + bouton('Se connecter') + '</form>'
        + '<button type="button" class="btn btn--ghost btn--sm" style="margin-top:.6rem" data-act="creer" data-v="1">Mot de passe oublié ?</button>'
        + '<button type="button" class="btn btn--ghost btn--sm" style="margin:.6rem 0 0 .4rem" data-act="etape" data-e="tel">Avec mon téléphone</button>';
    } else if (S.volet === 'magasin') {
      h += '<form data-form="magasin" novalidate><label class="field field--grow">Magasin<select name="shop" required>'
        + '<option value="">Choisir…</option>' + c.magasins.map(function (m) { return '<option value="' + esc(m.id) + '"' + (String(m.id) === String(S.shop) ? ' selected' : '') + '>' + esc(m.nom) + '</option>'; }).join('')
        + '</select></label>' + champ('Code du magasin', 'code', 'text', 'autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="ABCD-EFGH" required')
        + erreur() + bouton('Ouvrir le dashboard') + '</form>'
        + '<p class="muted hr-login__note">Le code se demande au siège. Il n’ouvre que le dashboard de ce magasin.</p>';
    } else {
      var pil = function (bo, t) { return '<button type="button" class="choice-pill' + (S.bo === bo ? ' is-on' : '') + '" data-act="bo" data-bo="' + bo + '">' + t + '</button>'; };
      h += '<div class="hr-login__who">' + pil('franchisee', 'Franchisé') + pil('franchisor', 'Siège') + '</div>'
        + '<form data-form="console" novalidate>' + champ('Adresse e-mail', 'email', 'email', 'autocomplete="username" required')
        + champ('Mot de passe', 'password', 'password', 'autocomplete="current-password" required') + erreur() + bouton('Se connecter') + '</form>';
    }
    app.innerHTML = carte(S.volet === 'siege' ? (S.etape === 'code' ? 'Entrez le code reçu' : 'Se connecter') : 'Cockpit du réseau', h);
    if (S.volet === 'siege' && S.etape === 'code') { var c0 = app.querySelector('.cx-code input'); if (c0) { c0.focus(); } minuterie(); return; }
    var f = app.querySelector('form input:not([type=hidden]), form select');
    var vide = app.querySelector(S.volet === 'magasin' && S.shop ? 'input[name="code"]' : 'form input, form select');
    if (vide || f) { (vide || f).focus(); }
  }

  /**
   * L'indicatif devant le champ (12/12/2026, Sam : « les numéros de téléphone sont +32 ou +48 ») : Belgique ou Pologne,
   * le dernier choisi retenu sur l'appareil. « 470 12 34 56 » avec BE vaut +32 470 12 34 56 ; un numéro tapé avec son
   * « + » (ou « 00 ») garde le sien.
   */
  var PAYS = [['+32', 'BE'], ['+48', 'PL']];
  function listePays(nom, choisi) {
    return '<select class="cx-pays" name="' + nom + '" aria-label="Indicatif du pays">' + PAYS.map(function (p) {
      return '<option value="' + p[0] + '"' + (p[0] === choisi ? ' selected' : '') + '>' + p[1] + ' ' + p[0] + '</option>';
    }).join('') + '</select>';
  }
  function paysDe(t) {
    var c = String(t || '').replace(/\s/g, '');
    for (var i = 0; i < PAYS.length; i++) { if (c.indexOf(PAYS[i][0]) === 0) { return PAYS[i][0]; } }
    return null;
  }
  /** Le numéro sans son indicatif (quand c'est l'un de la liste), pour le champ. */
  function national(t) {
    var c = String(t || '').trim();
    return paysDe(c) ? c.replace(/^\+\d{2}\s*/, '') : c;
  }
  /** Le numéro tel qu'il part. */
  function numeroComplet(t, pays) {
    var c = String(t || '').trim();
    if (/^\+/.test(c)) { return c; }
    if (/^00/.test(c)) { return '+' + c.slice(2); }
    return (pays || '+32') + c.replace(/^0/, '');
  }
  /** « +32 470 •• •• 56 » : le numéro, sans le montrer en entier. */
  function masque(t) {
    var c = String(t || '').replace(/[^\d+]/g, '');
    if (/^00/.test(c)) { c = '+' + c.slice(2); } else if (/^0/.test(c)) { c = '+32' + c.slice(1); } else if (c && c[0] !== '+') { c = '+' + c; }
    if (c.length < 8) { return c; }
    return c.slice(0, 3) + ' ' + c.slice(3, 6) + ' •• •• ' + c.slice(-2);
  }
  var tic = null;
  function minuterie() {
    clearInterval(tic);
    tic = setInterval(function () {
      var el = app.querySelector('[data-renvoi]');
      if (!el) { clearInterval(tic); return; }
      var reste = Math.max(0, Math.ceil((S.renvoi - Date.now()) / 1000));
      if (reste > 0) { el.textContent = 'Renvoyer le SMS dans 0:' + ('0' + reste).slice(-2); }
      else { clearInterval(tic); el.innerHTML = '<button type="button" class="cx-lien" data-act="renvoyer">Renvoyer le SMS</button>'; }
    }, 1000);
  }
  function envoyerSms() {
    S.occupe = true; S.erreur = null; rendre();
    return appel('POST', '/acces/telephone', { telephone: S.mobile, retour: q.get('retour') || '' })
      .then(function () { S.etape = 'code'; S.renvoi = Date.now() + 45000; S.occupe = false; rendre(); })
      .catch(function (err) { S.erreur = err.message; S.occupe = false; rendre(); });
  }
  /** Connecté par SMS : le retour demandé, sinon le choix du portail (un seul portail : on y va). */
  function apresSms(j) {
    S.connexion = j;
    var r = q.get('retour') || j.retour;
    if (r) { try { var u = new URL(r, location.href); if (u.origin === location.origin && !/\/connexion\//.test(u.pathname)) { location.replace(u.href); return; } } catch (e) { /* adresse illisible */ } }
    if ((j.portails || []).length === 1 && j.portails[0].url && !q.get('choix')) { location.replace(API + '/acces/aller?vers=' + encodeURIComponent(j.portails[0].cle)); return; }
    return lireMoi().then(function (m) { S.moi = m; rendreChoix(); });
  }

  function lireMoi() { return appel('GET', '/acces/moi'); }
  /**
   * Une connexion pour tous les portails (16/12/2026) : la session est un cookie de l'hôte, ouverte sur celui du lien du
   * SMS (`origine` de /acces/moi, ex. atelierby.be). Ouverte par l'adresse IP du serveur, sans session du siège sur l'IP,
   * la page passe sur cet hôte, ?retour= suivant (même chemin) : on ne s'y connecte qu'une fois. Vrai si elle part.
   */
  function versOrigine(m) {
    var ip = function (h) { return /^\d{1,3}(\.\d{1,3}){3}$/.test(h) || /^\[.*\]$/.test(h); };
    var o = '';
    try { o = m && m.origine ? new URL(m.origine).origin : ''; } catch (e) { return false; }
    if (!o || local || !ip(location.hostname) || o === location.origin || ip(new URL(o).hostname)) { return false; }
    if (q.get('sortir') === '1' || (m.connecte && m.source !== 'ouvert' && m.role === 'siege')) { return false; }
    var p = new URLSearchParams(location.search);
    var r = p.get('retour');
    if (r) { try { var u = new URL(r, location.href); if (u.origin === location.origin) { p.set('retour', o + u.pathname + u.search + u.hash); } } catch (e) { p.delete('retour'); } }
    location.replace(o + location.pathname + (p.toString() ? '?' + p.toString() : ''));
    return true;
  }
  function apres(j) {
    S.moi = j;
    if (!j.connecte) { throw new Error('Connexion acceptée, mais la session n’est pas lisible ici : ouvrez la page en https.'); }
    location.replace(retour(j));
  }
  function lireCodes() { return appel('GET', '/acces/codes').then(function (j) { S.codes = j.magasins || []; rendre(); }).catch(function (e) { S.erreur = e.message; rendre(); }); }

  function sortir() {
    var m = S.moi || {};
    return appel('POST', '/acces/sortir', {}).catch(function () {})
      .then(function () { return m.source === 'console' && m.bo && S.cfg && S.cfg.console ? consoleAppel(m.bo, 'logout', {}, m.csrf).catch(function () {}) : null; })
      .then(function () { S.moi = null; S.connexion = null; S.etape = 'tel'; S.codes = null; S.nouveau = null; q.delete('sortir'); history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q.toString() : '')); rendre(); });
  }

  app.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b) { return; }
    var a = b.dataset.act;
    if (a === 'volet') { S.volet = b.dataset.volet; S.erreur = null; S.creer = false; try { localStorage.setItem('acces.volet', S.volet); } catch (x) { /* rien */ } rendre(); }
    if (a === 'creer') { S.creer = b.dataset.v === '1'; S.erreur = null; rendre(); }
    if (a === 'etape') { S.etape = b.dataset.e; S.creer = false; S.erreur = null; rendre(); }
    if (a === 'renvoyer') { envoyerSms(); }
    if (a === 'bo') { S.bo = b.dataset.bo; S.erreur = null; rendre(); }
    if (a === 'sortir') { sortir(); }
    if (a === 'code' || a === 'retirer') {
      if (a === 'retirer' && !confirm('Retirer le code de ce magasin ? Ses appareils seront déconnectés.')) { return; }
      if (a === 'code' && b.textContent === 'Nouveau code' && !confirm('Un nouveau code remplace l’ancien et déconnecte les appareils du magasin. Continuer ?')) { return; }
      S.erreur = null;
      appel('POST', '/acces/codes', { shop: b.dataset.shop, retirer: a === 'retirer' })
        .then(function (j) { S.nouveau = j.code ? { shop: j.shop, code: j.code } : null; return lireCodes(); })
        .catch(function (x) { S.erreur = x.message; rendre(); });
    }
  });

  // Les six cases du code : un chiffre par case, la suivante prend la main ; coller « 481207 » remplit tout.
  app.addEventListener('input', function (e) {
    var t = e.target;
    if (!t.matches || !t.matches('.cx-code input')) { return; }
    var chiffres = t.value.replace(/\D/g, '');
    var cases = app.querySelectorAll('.cx-code input');
    var i = Number(t.dataset.i);
    if (chiffres.length > 1) {
      for (var k = 0; k < chiffres.length && i + k < 6; k++) { cases[i + k].value = chiffres[k]; }
      (cases[Math.min(5, i + chiffres.length)] || t).focus();
    } else {
      t.value = chiffres;
      if (chiffres && i < 5) { cases[i + 1].focus(); }
    }
    var tout = Array.prototype.map.call(cases, function (c) { return c.value; }).join('');
    if (tout.length === 6 && !S.occupe) { app.querySelector('form[data-form="code"]').requestSubmit(); }
  });
  app.addEventListener('keydown', function (e) {
    var t = e.target;
    if (e.key === 'Backspace' && t.matches && t.matches('.cx-code input') && !t.value && Number(t.dataset.i) > 0) {
      app.querySelectorAll('.cx-code input')[Number(t.dataset.i) - 1].focus();
    }
  });

  app.addEventListener('submit', function (e) {
    var f = e.target;
    e.preventDefault();
    var fd = new FormData(f);
    var v = function (k) { return String(fd.get(k) || ''); };
    var envoi;
    if (f.dataset.form === 'telephone') {
      S.pays = v('pays') === '+48' ? '+48' : '+32';
      try { localStorage.setItem('atelierby.connexion.pays', S.pays); } catch (er) { /* stockage fermé */ }
      S.mobile = numeroComplet(v('mobile'), S.pays);
      if (S.mobile.replace(/\D/g, '').length < 8) { S.erreur = 'Entrez votre numéro de mobile.'; rendre(); return; }
      envoyerSms();
      return;
    }
    if (f.dataset.form === 'code') {
      var code = Array.prototype.map.call(f.querySelectorAll('.cx-code input'), function (c) { return c.value; }).join('');
      if (code.length !== 6) { S.erreur = 'Le code a 6 chiffres.'; rendre(); return; }
      S.occupe = true; S.erreur = null;
      appel('POST', '/acces/code', { telephone: S.mobile, code: code }).then(apresSms)
        .catch(function (err) { S.erreur = err.message; S.occupe = false; rendre(); });
      return;
    }
    if (f.dataset.form === 'siege') {
      if (!v('motDePasse')) { S.erreur = 'Le mot de passe est demandé.'; rendre(); return; }
      envoi = appel('POST', '/acces/siege', { motDePasse: v('motDePasse') });
    } else if (f.dataset.form === 'creer') {
      S.tel = v('telephone');
      if (!v('telephone') || !v('motDePasseErp')) { S.erreur = 'Le téléphone et le mot de passe du compte ERP sont demandés.'; rendre(); return; }
      if (v('motDePasse').length < 10) { S.erreur = 'Le mot de passe du siège : 10 caractères au moins.'; rendre(); return; }
      if (v('motDePasse') !== v('encore')) { S.erreur = 'Les deux mots de passe ne sont pas les mêmes.'; rendre(); return; }
      envoi = appel('POST', '/acces/siege/creer', { telephone: v('telephone'), motDePasseErp: v('motDePasseErp'), motDePasse: v('motDePasse') });
    } else if (f.dataset.form === 'magasin') {
      S.shop = v('shop');
      if (!S.shop || !v('code')) { S.erreur = 'Le magasin et son code sont demandés.'; rendre(); return; }
      try { localStorage.setItem('acces.shop', S.shop); } catch (x) { /* rien */ }
      envoi = appel('POST', '/acces/magasin', { shop: S.shop, code: v('code') });
    } else if (f.dataset.form === 'console') {
      envoi = consoleAppel(S.bo, 'login', { email: v('email'), password: v('password') });
    } else { return; }
    S.occupe = true; S.erreur = null; rendre();
    envoi.then(lireMoi).then(apres).catch(function (err) { S.erreur = err.message; S.occupe = false; rendre(); });
  });

  Promise.all([appel('GET', '/acces/config'), lireMoi()]).then(function (r) {
    S.cfg = r[0]; S.moi = r[1];
    // Le lien du SMS : posté une fois, puis retiré de l'adresse (jamais rejoué par un rechargement).
    var l = q.get('l');
    if (l) {
      q.delete('l'); history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q.toString() : ''));
      S.occupe = true; rendre();
      return appel('POST', '/acces/lien', { l: l }).then(apresSms).catch(function (err) { S.occupe = false; S.erreur = err.message; rendre(); });
    }
    if (versOrigine(S.moi)) { return; }
    if (S.moi.compte && (q.get('choix') === '1' || !q.get('retour')) && q.get('sortir') !== '1') { rendreChoix(); return; }
    if (S.moi.mode === 'ouvert' && S.moi.siege && !S.moi.compte && q.get('retour') && q.get('sortir') !== '1') { location.replace(retour(null)); return; }
    if (S.moi.connecte && q.get('sortir') === '1') { sortir(); return; }
    var vrai = S.moi.connecte && S.moi.source !== 'ouvert';   // « ouvert » : personne n'est vraiment connecté
    if (vrai && q.get('retour')) { location.replace(retour(S.moi)); return; }
    rendre();
    if (vrai && S.moi.role === 'siege') { lireCodes(); }
  }).catch(function (err) { S.erreur = err.message; rendre(); });
})();
