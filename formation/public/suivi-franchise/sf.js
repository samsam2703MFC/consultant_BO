/* Le Suivi franchisé (12/12/2026) — le noyau de la page /suivi-franchise/ : window.SF.
 *
 * Une page autonome du siège (garde.js, data-siege="1"), sans compilation ni framework, au design system du cockpit
 * (ds.css, sf.css). Son API est à côté d'elle : api/cockpit/formation/suivi-franchise/… (formation/src/suivi_franchise/).
 * Aucune adresse écrite ici : le CRM, le cockpit et le portail Formation sont lus dans GET /config.
 *
 * Deux pages partagent ce noyau et les fichiers d'écran (12/12/2026) : le Suivi franchisé (/suivi-franchise/) et la
 * Formation des candidats (/formation-candidats/, qui les charge en ../suivi-franchise/…). Le 16/12/2026, elles se
 * réunissent dans le portail Ouvertures (/ouvertures/, menu commun : formation/public/formation/ouvertures.js) ; les
 * deux anciennes adresses y renvoient, et toutes les vues vivent sur cette page. Une entrée d'un groupe est une vue
 * (« dossiers »), une vue avec son libellé ({vue, libelle}) ou un lien ({libelle, href, ico} : un écran de
 * l'application de Formation, /ouvertures/formation/#/…). Chaque page déclare AVANT ce
 * fichier window.SF_PAGE = {cle (le dossier de la page), kicker (le rail), titre (le document), designation (« le Suivi
 * franchisé » : l'écran d'identité, « Ouvrez … depuis le CRM. »), defaut (la vue d'arrivée),
 * groupes: [{titre, ecrans: [vue…]}] (un groupe sans titre = le pied du rail), liens: [{libelle, href | cfg (une adresse
 * de GET /config), externe, ico, absent}] (au pied du rail), compteurs: [vue…]} ; le noyau en tire son rail, son titre,
 * ses compteurs et ses écrans : les vues de ses groupes et celles qui s'y rattachent (ECRANS : dossier et application
 * relèvent de « dossiers »). Une vue enregistrée par un fichier mais absente de la page n'est pas atteignable (vue
 * inconnue ⇒ l'écran par défaut de la page ; une vue connue de l'AUTRE page ⇒ on y va, location.replace). SF.lien(vue, params) = l'adresse d'un écran, sur cette page (#vue?…) ou sur
 * l'autre (../<page>/#vue?…) : ECRANS dit où vit chaque vue ; un écran n'écrit jamais ce chemin à la main. Même API, même
 * identité (cookie sf_qui, chemin /), mêmes écrans d'état. L'écran affiché est noté sur <body data-vue> (les captures).
 *
 * Démarrage : le jeton ?de= signé par le CRM est relayé à GET /qui (l'API pose alors le cookie sf_qui), puis retiré de
 * l'adresse ; sans identité vérifiée ⇒ « Ouvrez le Suivi franchisé depuis le CRM. » ; puis GET /config : migration 008
 * absente ⇒ « … attend la migration des tables (008). » ; sf.actif ≠ '1' ⇒ « … n'est pas encore en service. » (aucune
 * autre route appelée) ; sinon le rail et l'écran de l'adresse (#vue?cle=val, défaut : SF_PAGE.defaut).
 *
 * Chaque fichier d'écran (ecr-*.js, chargé après celui-ci) s'enregistre : SF.vue('dossiers', params => { … }) ;
 * SF.vue(nom, fn, {large: true}) = une surface de travail (.app__body--wide : sans le plafond de lecture de 1180 px).
 * Rendu périmé : chaque passage de route() (et chaque état) avance la génération ; un écran qui attend une réponse note
 * SF.gen() avant l'appel et n'écrit #page que si SF.encore(gen) (l'utilisateur n'est pas passé à un autre écran).
 * Un écran pose son en-tête (SF.entete), remplit #page, puis ses gestionnaires dans SF.ACT (boutons data-a="nom",
 * listes data-c="nom" ; remis à zéro à chaque écran). data-a="aller" data-v="dossier?id=3" change d'écran.
 * Règle de la délégation : data-a / data-c marchent dans la page ET dans le contenu d'une fenêtre SF.modale (mêmes
 * gestionnaires SF.ACT) ; les boutons d'actions de la fenêtre (sa barre .modal__actions) ne passent que par leur `a`.
 * Changer d'écran ferme les fenêtres ouvertes.
 * SF.api(méthode, chemin, corps) : corps JSON, ou FormData (un fichier déposé, multipart) ; un geste réussi (méthode ≠ GET)
 * relit les compteurs du rail (SF.relireCompteurs, regroupé). SF.dire(erreur, autres) : un code
 * de refus du serveur dit en clair (SF.REFUS, puis les phrases `autres` de l'écran), sinon son message.
 * Partagés par les écrans : SF.e164 / SF.mobile (un numéro, un SMS peut-il y arriver), SF.coutSms (caractères, SMS),
 * SF.copier(texte, message), SF.trait(nom) (un tracé au trait : alerte, mail, telecharger, imprimer, nouveau, voir),
 * SF.teinte(couleur) (la teinte du badge d'une étape). SF.ICI = l'adresse du dossier de ce fichier (les fichiers partagés :
 * img/logo.png…), la même sur les deux pages.
 */
(function () {
  'use strict';
  const API = 'api/cockpit/formation/suivi-franchise';
  const $ = id => document.getElementById(id);
  // Le dossier des fichiers partagés (ce noyau, img/, fonts/…) : ../suivi-franchise/ vu de la Formation des candidats.
  const ICI = new URL('.', (document.currentScript && document.currentScript.src) || location.href).href;
  // La page (SF_PAGE, déclarée par index.html avant ce fichier).
  const PAGE = Object.assign({ cle: '', kicker: 'Suivi franchisé', titre: 'Suivi franchisé', designation: 'le Suivi franchisé', defaut: 'dossiers',
    groupes: [], liens: [], compteurs: [] },
    window.SF_PAGE || {});

  /* --- utilitaires --------------------------------------------------------------------------------------------- */
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  const ymd = d => /^(\d{4})-(\d{2})-(\d{2})/.exec(String(d || ''));
  /** AAAA-MM-JJ… → JJ/MM/AAAA (« — » sans date). */
  const fD = d => { const m = ymd(d); return m ? `${m[3]}/${m[2]}/${m[1]}` : '—'; };
  /** AAAA-MM-JJ… → JJ/MM. */
  const fDc = d => { const m = ymd(d); return m ? `${m[3]}/${m[2]}` : '—'; };
  /** Jours d'aujourd'hui à la date (négatif = passée) ; null sans date. */
  const jours = d => {
    const m = ymd(d);
    if (!m) return null;
    const n = new Date();
    return Math.round((Date.UTC(+m[1], +m[2] - 1, +m[3]) - Date.UTC(n.getFullYear(), n.getMonth(), n.getDate())) / 864e5);
  };
  /** « J-12 » avant la date, « J » le jour même, « J+3 » après. */
  const fJ = d => { const n = jours(d); return n === null ? '—' : n > 0 ? 'J-' + n : n === 0 ? 'J' : 'J+' + (-n); };
  /** La teinte d'une étape (#rgb ou #rrggbb, posée dans les réglages) : {fond, texte} ; sinon le vert de la phase Formation. */
  function teinte(c) {
    const m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(c || '').trim());
    if (!m) return { fond: 'rgba(63,122,82,.12)', texte: 'var(--green)' };
    let h = m[1];
    if (h.length === 3) h = h.split('').map(x => x + x).join('');
    const [r, g, b] = [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16));
    return { fond: `rgba(${r},${g},${b},.12)`, texte: '#' + h };
  }

  /* --- téléphones, SMS, copie, tracés -------------------------------------------------------------------------- */
  /** Numéro → E.164 (la règle sf_e164 / sms_e164) ; '' s'il est illisible. */
  function e164(raw) {
    let t = String(raw || '').trim().replace(/[^\d+]/g, '');
    if (!t) return '';
    if (t.startsWith('+')) return t.length >= 9 ? t : '';
    if (t.startsWith('00')) { t = t.slice(2); return t.length >= 8 ? '+' + t : ''; }
    if (t.startsWith('0')) t = t.slice(1);
    return t.length < 8 ? '' : '+32' + t;
  }
  /** Un SMS peut-il arriver (numéro E.164) ? Belgique, France, Pays-Bas, Luxembourg : les mobiles seulement (la règle sf_mobile). */
  function mobile(n) {
    if (n.startsWith('+32')) return /^\+324\d{8}$/.test(n);
    if (n.startsWith('+33')) return /^\+33[67]\d{8}$/.test(n);
    if (n.startsWith('+31')) return /^\+316\d{8}$/.test(n);
    if (n.startsWith('+352')) return /^\+3526\d{8}$/.test(n);
    return n !== '';
  }
  // Le coût d'un SMS (coutSms du CRM) : 160 caractères en GSM-7, un seul caractère hors de lui ⇒ 70 (UCS-2).
  const GSM7 = new Set([...'@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà']);
  const GSM7_EXT = new Set([...'^{}\\[~]|€']);
  function coutSms(texte) {
    const car = [...String(texte || '')];
    const unicode = car.some(c => !GSM7.has(c) && !GSM7_EXT.has(c));
    const limite = unicode ? 70 : 160;
    const suite = unicode ? 67 : 153;
    const n = unicode ? car.length : car.reduce((t, c) => t + (GSM7_EXT.has(c) ? 2 : 1), 0);
    return { n, unicode, limite, parts: n === 0 ? 0 : n <= limite ? 1 : Math.ceil(n / suite) };
  }
  /** Copie un texte (presse-papiers ; à défaut, une zone de texte sélectionnée) et le dit. */
  function copier(t, msg) {
    const repli = () => {
      const z = document.createElement('textarea');
      z.value = t; z.setAttribute('readonly', ''); z.style.position = 'fixed'; z.style.opacity = '0';
      document.body.appendChild(z); z.select();
      let ok = false; try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
      z.remove();
      toast(ok ? msg : 'Copie impossible : ' + t, !ok);
    };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(() => toast(msg), repli); else repli();
  }
  // Les tracés au trait (§8.4 du design system), dans la couleur du texte : jamais d'emoji en couleur.
  const TRAITS = {
    alerte: '<path d="M8 2.5 14 13H2z"/><path d="M8 6.5v3M8 11.3v.2"/>',
    mail: '<rect x="2" y="3.5" width="12" height="9" rx="1.5"/><path d="m2.5 4.5 5.5 4.5 5.5-4.5"/>',
    telecharger: '<path d="M8 2.5v8M4.5 7.5 8 11l3.5-3.5M3 13.5h10"/>',
    imprimer: '<path d="M4.5 6V2.5h7V6"/><rect x="2" y="6" width="12" height="5.5" rx="1.2"/><path d="M4.5 9.5h7v4h-7z"/>',
    nouveau: '<path d="M12.5 6A4.5 4.5 0 0 0 4 5.2M3.5 10A4.5 4.5 0 0 0 12 10.8"/><path d="M4 2.5v2.8h2.8M12 13.5v-2.8H9.2"/>',
    voir: '<path d="M1.5 8S4 3.5 8 3.5 14.5 8 14.5 8 12 12.5 8 12.5 1.5 8 1.5 8z"/><circle cx="8" cy="8" r="2"/>',
  };
  /** Un tracé (classe .sf-ico : 14 px, aligné sur le texte). */
  const trait = n => `<svg class="sf-ico" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${TRAITS[n]}</svg>`;

  /** L'envoi de SMS est-il réglé au cockpit ? (GET /config → smsPret, la règle de smsPartir). Même règle sur tous les écrans. */
  const smsPret = () => !!(SF.CFG && SF.CFG.smsPret);
  const SMS_NON = 'L’envoi de SMS n’est pas configuré au cockpit.';

  /* --- l'API --------------------------------------------------------------------------------------------------- */
  const PAGE_AU_LIEU = 'Le serveur a renvoyé une page au lieu des données (session expirée ou mauvaise adresse) : rechargez la page.';
  // Les trois états de la page : une route qui les rend, une fois la page démarrée, remplace l'écran par l'état.
  // « la Formation des candidats » → « La Formation des candidats » (la désignation de la page, en tête de phrase).
  const DESIGNE = PAGE.designation.charAt(0).toUpperCase() + PAGE.designation.slice(1);
  const ETATS = {
    identite: 'Ouvrez ' + PAGE.designation + ' depuis le CRM.',
    inactif: DESIGNE + ' n’est pas encore en service.',
    migration: DESIGNE + ' attend la migration des tables (008).',
  };
  function erreur(message, status, code) { const e = new Error(message); e.status = status; e.code = code; return e; }

  /** Appelle l'API ; rend le JSON, ou rejette une Error {status, code (le champ `error`), data}. Un corps FormData part tel
   *  quel (multipart : un fichier déposé), tout autre corps en JSON. */
  function api(method, chemin, corps) {
    const h = { Accept: 'application/json' };
    const fd = typeof FormData !== 'undefined' && corps instanceof FormData;
    if (corps !== undefined && !fd) h['Content-Type'] = 'application/json';
    return fetch(API + chemin, { method, credentials: 'same-origin', headers: h, body: corps === undefined ? undefined : fd ? corps : JSON.stringify(corps) })
      .catch(() => { throw erreur('Le cockpit ne répond pas : vérifiez la connexion, puis réessayez.', 0, 'reseau'); })
      .then(r => r.text().then(t => {
        let j = {};
        if (t.trim()) {
          try { j = JSON.parse(t); } catch (x) { throw erreur(/^\s*</.test(t) ? PAGE_AU_LIEU : 'Réponse illisible du serveur (HTTP ' + r.status + ').', r.status, 'illisible'); }
        }
        if (r.ok) { if (method !== 'GET') relireCompteurs(); return j; }
        const e = j && j.error;
        const code = typeof e === 'string' ? e : (e && e.code) || '';
        const m = ETATS[code] || j.message || (typeof e === 'string' ? e : e && e.message) || j.erreur || 'HTTP ' + r.status;
        const err = erreur(m, r.status, code);
        err.data = j;
        // Une identité perdue en cours de session (cookie expiré) : le même écran qu'au démarrage, avec le lien du CRM.
        if (PRET && ETATS[code]) { if (code === 'identite') etatIdentite(); else etat(code); }
        throw err;
      }));
  }
  // Les codes de refus du serveur, dits en clair (SF.dire) ; `autres` : les phrases propres à un écran, d'abord.
  const REFUS = {
    vers: 'Cette étape ne précède pas l’étape en cours.', motif: 'Le motif de l’arrêt manque.', case: 'Cette case n’existe plus à cette étape.',
    date: 'Date illisible ou à venir.', auto: 'Cette case se coche d’elle-même : elle ne se retire pas d’ici.', mot: 'Le résumé est vide.',
    texte: 'Le message est vide.', mobile: 'Ce numéro ne reçoit pas de SMS.', email: 'Aucune adresse e-mail au dossier.', canal: 'Canal d’envoi inconnu.',
    bloque: 'L’étape ne se valide pas encore.', arrete: 'Le parcours est arrêté.', abouti: 'Le parcours est abouti.', ouvert: 'Le parcours est déjà ouvert.',
    etape: 'Le dossier a changé entre-temps.', introuvable: 'Ce dossier n’existe plus.', sans_smtp: 'L’e-mail n’est pas connecté : rien n’est parti.',
    adresse: 'Adresse e-mail illisible.', formateur: 'Formateur inconnu.', bloc: 'Bloc inconnu.',
    premier_deja: 'Le premier e-mail du suivi est déjà parti, ou ce dossier ne l’attend pas.', occupe: 'Un autre envoi est en cours pour ce dossier : réessayez.',
  };
  const dire = (e, autres) => (autres && autres[e && e.code]) || REFUS[e && e.code] || (e && e.message) || String(e);
  /** L'adresse absolue d'un fichier servi par l'API (PDF, pièce). */
  const url = chemin => new URL(API + chemin, location.href).href;

  /* --- messages, fenêtres -------------------------------------------------------------------------------------- */
  function toast(msg, ko) {
    const d = document.createElement('div');
    d.className = 'toast' + (ko ? ' ko' : '');
    d.setAttribute('role', ko ? 'alert' : 'status');
    d.textContent = msg;
    document.body.appendChild(d);
    setTimeout(() => d.remove(), ko ? 7000 : 3500);
  }

  const PILE = [];   // les fenêtres ouvertes, la dernière au-dessus
  /**
   * Une fenêtre : {titre, corps (HTML, déjà échappé, ou un nœud), actions: [{txt, a, primaire?, danger?}], large?,
   * surFermer?}. `a` = 'fermer', ou une fonction (fenêtre, bouton) ; si elle rend une promesse, le bouton attend.
   * Rend {el, fermer}. Échap ferme la fenêtre du dessus seulement ; un clic sur le voile la ferme aussi — sauf pendant
   * qu'une action rend une promesse en cours (f.occupe).
   */
  function modale(o) {
    const m = document.createElement('div');
    m.className = 'modal';
    const actions = o.actions && o.actions.length ? o.actions : [{ txt: 'Fermer', a: 'fermer' }];
    m.innerHTML = `<div class="modal__box${o.large ? ' modal__box--large' : ''}" role="dialog" aria-modal="true">${o.titre ? `<h3>${esc(o.titre)}</h3>` : ''}`
      + `<div class="modal__corps"></div><div class="modal__actions">${actions.map((x, i) =>
        `<button type="button" class="btn${x.primaire ? ' btn--primary' : ''}${x.danger ? ' confirm__danger' : ''}" data-i="${i}">${esc(x.txt)}</button>`).join('')}</div></div>`;
    const corps = m.querySelector('.modal__corps');
    if (o.corps instanceof Node) corps.appendChild(o.corps); else corps.innerHTML = o.corps || '';
    const f = { el: m, fermer };
    function fermer() {
      // Hors de la pile d'abord : une fenêtre déjà retirée du document n'y reste jamais (etat() vide la pile en boucle).
      const i = PILE.indexOf(f);
      if (i >= 0) PILE.splice(i, 1);
      if (!m.isConnected) return;
      m.remove();
      if (o.surFermer) o.surFermer();
    }
    m.addEventListener('click', e => {
      if (e.target === m) { if (!f.occupe) fermer(); return; }
      const b = e.target.closest('.modal__actions [data-i]');
      if (!b || b.closest('.modal') !== m) return;
      const x = actions[+b.dataset.i];
      if (!x.a || x.a === 'fermer') { fermer(); return; }
      const r = x.a(f, b);
      if (r && typeof r.then === 'function') {
        b.disabled = true; b.classList.add('is-busy');
        f.occupe = true;   // pendant l'envoi : ni Échap ni le clic sur le voile ne ferment la fenêtre (fermer() reste possible)
        r.then(() => {}, e2 => toast(e2.message || String(e2), true)).then(() => { f.occupe = false; b.disabled = false; b.classList.remove('is-busy'); });
      }
    });
    document.body.appendChild(m);
    PILE.push(f);
    const focus = m.querySelector('input, select, textarea') || m.querySelector('.btn--primary, .confirm__danger') || m.querySelector('.btn');
    if (focus) focus.focus();
    return f;
  }
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && PILE.length) { e.preventDefault(); const f = PILE[PILE.length - 1]; if (!f.occupe) f.fermer(); }
  });

  /** Une question oui / non : rend une promesse vraie si l'on confirme. */
  function confirmer(texte, o) {
    o = o || {};
    return new Promise(res => {
      let oui = false;
      modale({
        corps: `<p class="sf-question">${esc(texte)}</p>`,
        actions: [{ txt: 'Annuler', a: 'fermer' }, { txt: o.ok || 'Confirmer', primaire: !o.danger, danger: !!o.danger, a: f => { oui = true; f.fermer(); } }],
        surFermer: () => res(oui),
      });
    });
  }

  /* --- en-tête, écrans, routage -------------------------------------------------------------------------------- */
  function entete(kicker, titre, actionsHtml) {
    $('kicker').textContent = kicker || '';
    $('titre').textContent = titre || '';
    $('actions').innerHTML = actionsHtml || '';
    document.title = (titre || PAGE.titre) + (titre && titre !== PAGE.titre ? ' — ' + PAGE.titre : ' — L’Atelier By');
  }

  // Les écrans connus : [kicker, titre (aussi le libellé du rail), entrée du rail, page où il vit]. Les écrans de CETTE
  // page : ceux dont l'entrée du rail est dans ses groupes (SF_PAGE) ; une vue inconnue ou d'ailleurs ⇒ SF_PAGE.defaut.
  // Toutes les vues vivent au portail Ouvertures (16/12/2026) : les anciennes pages n'y sont plus que des renvois.
  const SUIVI = 'ouvertures', FORMATION = 'ouvertures';
  const ECRANS = {
    dossiers: ['Ouvertures', 'Dossiers en ouverture', 'dossiers', SUIVI],
    dossier: ['Dossiers en ouverture', 'Le dossier', 'dossiers', SUIVI],
    taches: ['Ouvertures', 'Countdown et tâches', 'taches', SUIVI],
    agenda: ['Ouvertures', 'Agenda des ouvertures', 'agenda', SUIVI],
    formation: ['Formation', 'Candidats en formation', 'formation', FORMATION],
    formateurs: ['Formation', 'Formateurs', 'formateurs', FORMATION],
    application: ['Dossiers en ouverture', 'Régler l’application', 'dossiers', SUIVI],
    examens: ['Formation', 'Examens théoriques', 'examens', FORMATION],
    renouvellements: ['Formation', 'Renouvellements', 'renouvellements', FORMATION],
    equipes: ['Après l’ouverture', 'Équipes des magasins', 'equipes', SUIVI],
    reglages: ['Suivi franchisé', 'Réglages', 'reglages', SUIVI],
  };
  // Une entrée de groupe : « vue », {vue, libelle} ou {libelle, href, ico} (un lien, jamais une vue d'ici).
  const vueDe = x => typeof x === 'string' ? x : x && x.vue;
  const RAIL_VUES = PAGE.groupes.reduce((t, g) => t.concat(g.ecrans || []), []).map(vueDe).filter(v => ECRANS[v]);
  const ICI_VUES = new Set(Object.keys(ECRANS).filter(v => RAIL_VUES.includes(ECRANS[v][2])));
  const DEFAUT = ICI_VUES.has(PAGE.defaut) ? PAGE.defaut : RAIL_VUES[0] || 'dossiers';
  /** L'adresse d'un écran : « #vue?cle=val » sur cette page, « ../<page>/#vue?cle=val » sur l'autre. `params` : un objet
   *  ({id: 3}) ou une chaîne déjà faite (« id=3 »). */
  function lien(v, params) {
    const q = params == null ? '' : typeof params === 'string' ? params : new URLSearchParams(params).toString();
    const h = '#' + v + (q ? '?' + q : '');
    return ICI_VUES.has(v) || !ECRANS[v] ? h : '../' + ECRANS[v][3] + '/' + h;
  }
  const VUES = {};
  let PRET = false;       // la page a démarré (identité, migration, service) : le routage est ouvert
  let VUE = DEFAUT;
  let GEN = 0;          // la génération de l'écran affiché (route, état)
  const LARGES = {};    // les vues « surface de travail »
  let QUI = null;
  let COMPTEURS = {};

  function vue(nom, fn, o) { VUES[nom] = fn; LARGES[nom] = !!(o && o.large); }
  const gen = () => GEN;
  const encore = g => g === GEN;
  function aller(hash) {
    const h = String(hash || '').replace(/^#/, '');
    if (location.hash.replace(/^#/, '') === h) route(); else location.hash = h;
  }
  function erreurEcran(e) {
    if (ETATS[e && e.code]) return;   // l'état a déjà remplacé l'écran
    $('page').innerHTML = `<div class="card"><p class="error">${esc(e && e.message ? e.message : e)}</p></div>`;
  }
  // Un écran qui a des changements non enregistrés le dit (SF.retenir) : quitter l'écran (rail, lien, retour du
  // navigateur) demande alors confirmation ; l'adresse reste sur l'écran tant que la réponse n'est pas « Quitter ». Quitter
  // la PAGE (un lien vers l'autre page, « Retour au cockpit », recharger, fermer) : la question du navigateur (beforeunload).
  let RETENIR = null;   // () => bool : vrai quand il reste des changements
  let HASH = null;      // l'adresse de l'écran affiché
  function retenir(f) { RETENIR = typeof f === 'function' ? f : null; }
  window.addEventListener('beforeunload', e => { if (RETENIR && RETENIR()) { e.preventDefault(); e.returnValue = ''; } });
  function route() {
    if (!PRET) return;
    if (RETENIR && HASH !== null && location.hash !== HASH && RETENIR()) {
      const cible = location.hash;
      const garde = RETENIR;
      history.replaceState(null, '', location.pathname + location.search + HASH);
      confirmer('Quitter sans enregistrer ? Les changements seront perdus.', { ok: 'Quitter', danger: true }).then(oui => {
        if (!oui || RETENIR !== garde) return;
        RETENIR = null;
        location.hash = cible;
      });
      return;
    }
    RETENIR = null;
    HASH = location.hash;
    const [v0, qs] = location.hash.replace(/^#\/?/, '').split('?');
    // Une vue connue qui vit sur l'autre page (un ancien favori : /suivi-franchise/#formation) : on y va, l'écran gardé.
    if (!ICI_VUES.has(v0) && ECRANS[v0] && ECRANS[v0][3] !== PAGE.cle) { location.replace(lien(v0, qs || '')); return; }
    VUE = ICI_VUES.has(v0) ? v0 : DEFAUT;
    document.body.dataset.vue = VUE;
    while (PILE.length) PILE[PILE.length - 1].fermer();   // une fenêtre ne survit pas à son écran (ni à ses gestionnaires)
    rail();
    SF.ACT = {};
    const corps = document.querySelector('.app__body');
    if (corps) { corps.scrollTop = 0; corps.classList.toggle('app__body--wide', !!LARGES[VUE]); }
    const g = ++GEN;
    const erreurSiActuel = e => { if (g === GEN) erreurEcran(e); };
    const [kicker, titre] = ECRANS[VUE];
    const fn = VUES[VUE];
    // Une vue de cette page dont le fichier n'est pas chargé (index.html incomplet) : dit, jamais un écran vide (les captures
    // relèvent data-manque).
    if (!fn) { entete(kicker, titre, ''); $('page').innerHTML = '<div class="card"><p class="error" data-manque="1">Cet écran n’est pas chargé sur cette page : rechargez la page.</p></div>'; return; }
    entete(kicker, titre, '');
    $('page').innerHTML = '<div class="vide">Chargement…</div>';
    try { const r = fn(new URLSearchParams(qs || '')); if (r && typeof r.catch === 'function') r.catch(erreurSiActuel); } catch (e) { erreurSiActuel(e); }
  }

  /* --- le rail ------------------------------------------------------------------------------------------------- */
  const ICO = {
    retour: '<path d="M10 4 4 8l6 4M4 8h9"/>',
    dossier: '<path d="M2.5 4.5h4l1.5 1.5h5.5v6.5h-11z"/>',
    horloge: '<circle cx="8" cy="8" r="5.5"/><path d="M8 5v3.2l2 1.3"/>',
    agenda: '<rect x="2.5" y="3.5" width="11" height="10" rx="1.5"/><path d="M2.5 6.5h11M5.5 2v3M10.5 2v3"/>',
    toque: '<path d="M1.5 6 8 3l6.5 3L8 9z"/><path d="M4.5 7.5V11c1 1 2.2 1.5 3.5 1.5s2.5-.5 3.5-1.5V7.5"/>',
    personne: '<circle cx="8" cy="5.5" r="2.5"/><path d="M3 13.5c.6-2.6 2.6-4 5-4s4.4 1.4 5 4"/>',
    examen: '<path d="M4 2.5h6l2.5 2.5v8.5h-8.5z"/><path d="m6 9 1.5 1.5 3-3"/>',
    boucle: '<path d="M12.5 6A4.5 4.5 0 0 0 4 5.2M3.5 10A4.5 4.5 0 0 0 12 10.8"/><path d="M4 2.5v2.8h2.8M12 13.5v-2.8H9.2"/>',
    equipe: '<circle cx="6" cy="6" r="2"/><circle cx="11" cy="6.5" r="1.6"/><path d="M2.5 13c.4-2 1.8-3.2 3.5-3.2s3.1 1.2 3.5 3.2M9.5 10c1.6-.3 3.4.6 4 2.6"/>',
    reglages: '<circle cx="8" cy="8" r="2"/><path d="M8 1.8v2M8 12.2v2M1.8 8h2M12.2 8h2M3.6 3.6 5 5M11 11l1.4 1.4M3.6 12.4 5 11M11 5l1.4-1.4"/>',
    mallette: '<rect x="2.5" y="5" width="11" height="8" rx="1.2"/><path d="M6 5V3.5h4V5M2.5 8.5h11"/>',
    livre: '<path d="M3 3h4a1.5 1.5 0 0 1 1 .4A1.5 1.5 0 0 1 9 3h4v9.5H9a1 1 0 0 0-1 1 1 1 0 0 0-1-1H3z"/><path d="M8 3.4v10"/>',
    competence: '<path d="m5.5 7.5 2 2 4-4"/><path d="M13 8v4.5a1 1 0 0 1-1 1H3.5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1H10"/>',
    guide: '<path d="M3 12.5A1.5 1.5 0 0 1 4.5 11H13V2H4.5A1.5 1.5 0 0 0 3 3.5z"/><path d="M3 12.5A1.5 1.5 0 0 0 4.5 14H13v-3"/>',
    question: '<circle cx="8" cy="8" r="5.5"/><path d="M6.4 6.3a1.7 1.7 0 1 1 2.3 1.6c-.4.2-.7.5-.7 1V9.5M8 11.2v.3"/>',
  };
  const ico = n => `<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICO[n]}</svg>`;
  // Le tracé de chaque entrée du rail (son libellé : le titre de l'écran, ECRANS).
  const ICO_VUE = {
    dossiers: 'dossier', taches: 'horloge', agenda: 'agenda', formation: 'toque', formateurs: 'personne', examens: 'examen',
    renouvellements: 'boucle', equipes: 'equipe', reglages: 'reglages',
  };
  // Le compteur de l'entrée (nombre bordeaux, sans pastille) et ce qu'il compte.
  const COMPTE = {
    dossiers: 'dossiers ouverts', taches: 'points du countdown en retard', examens: 'examens théoriques à ouvrir',
    renouvellements: 'renouvellements dans les 30 jours',
  };

  function teteRail(cockpit) {
    return `<div class="sidebar__head"><img class="sidebar__logo" src="${esc(ICI + 'img/logo.png')}" alt="L’Atelier By"><div class="sidebar__kicker">${esc(PAGE.kicker)}</div></div>`
      // Le sélecteur des portails (assets/js/portails.js) à la place du retour au cockpit, quand la page le charge.
      + (PAGE.portail && window.Portails ? window.Portails.html(PAGE.portail) : cockpit ? `<div class="sidebar__back"><a href="${esc(cockpit)}"><span>${ico('retour')}Retour au cockpit</span></a></div>` : '');
  }
  function rail() {
    const cfg = SF.CFG || {};
    const actif = ECRANS[VUE][2];
    const item = (k, libelle) => {
      const n = PAGE.compteurs.includes(k) ? +COMPTEURS[k] || 0 : 0;
      return `<a class="sidebar__item${actif === k ? ' is-active' : ''}" href="#${k}"${actif === k ? ' aria-current="page"' : ''}>${ico(ICO_VUE[k] || 'dossier')}<span>${esc(libelle || ECRANS[k][1])}</span>`
        + (n > 0 && COMPTE[k] ? `<span class="count" title="${n} ${esc(COMPTE[k])}">${n}</span>` : '') + '</a>';
    };
    // Un lien du pied : une autre page (même onglet) ou une adresse de GET /config (nouvel onglet ; absente : grisé, la raison au survol).
    const lienRail = l => {
      const href = l.href || (l.cfg ? cfg[l.cfg] : '');
      return href
        ? `<a class="sidebar__item" href="${esc(href)}"${l.externe ? ' target="_blank" rel="noopener"' : ''}>${ico(ICO[l.ico] ? l.ico : 'dossier')}<span>${esc(l.libelle)}</span></a>`
        : `<span class="sidebar__item is-off" title="${esc(l.absent || '')}">${ico(ICO[l.ico] ? l.ico : 'dossier')}<span>${esc(l.libelle)}</span></span>`;
    };
    const entree = x => typeof x === 'object' && x && x.href ? lienRail(x) : ECRANS[vueDe(x)] ? item(vueDe(x), x && x.libelle) : '';
    const vues = g => (g.ecrans || []).map(entree);
    const q = QUI || cfg.qui || {};
    const qui = [q.nom, q.fonction].filter(Boolean).join(' · ');
    $('rail').innerHTML = teteRail(cfg.cockpit)
      + `<nav class="sidebar__groups" aria-label="${esc(PAGE.titre)}">${PAGE.groupes.filter(g => g.titre).map(g =>
        `<div class="sidebar__group"><div class="sidebar__group-label">${esc(g.titre)}</div>${vues(g).join('')}</div>`).join('')}`
      + `<div class="sidebar__group sf-rail-pied">${PAGE.groupes.filter(g => !g.titre).map(g => vues(g).join('')).join('')}`
      + (PAGE.liens || []).map(lienRail).join('') + '</div></nav>'
      + (qui ? `<div class="sidebar__account"><span class="sidebar__account-who">${esc(qui)}</span></div>` : '');
  }
  /** Les compteurs du rail ({dossiers, taches, examens, renouvellements}, rendus par GET /dossiers). */
  function compteurs(c) {
    COMPTEURS = Object.assign({}, c || {});
    if (PRET) rail();
  }
  /** Les compteurs relus après tout geste réussi (une validation, un examen ouvert, une tâche cochée… sur n'importe quel
   *  écran) ; regroupés : une seule lecture pour des gestes rapprochés. */
  let compteursT = null;
  function relireCompteurs() {
    if (!PRET || !PAGE.compteurs.length) return;
    clearTimeout(compteursT);
    compteursT = setTimeout(() => { if (PRET) api('GET', '/dossiers?filtre=encours').then(r => compteurs(r.compteurs), () => {}); }, 600);
  }

  /* --- les états (pas d'identité, module éteint, migration absente, panne) ------------------------------------- */
  function etat(code, texte, lien) {
    PRET = false;
    GEN++;
    const corps = document.querySelector('.app__body');
    if (corps) corps.classList.remove('app__body--wide');
    delete document.body.dataset.vue;
    RETENIR = null;   // l'écran est remplacé : plus rien à retenir
    SF.ACT = {};
    while (PILE.length) PILE[PILE.length - 1].fermer();
    const cockpit = (SF.CFG && SF.CFG.cockpit) || (window.ACCES && window.ACCES.cockpit) || '';
    // Un portail (Ouvertures, 16/12/2026) garde dans son rail les liens vers ses autres écrans (l'application de
    // Formation) : le suivi éteint ou sans identité, la pré-ouverture reste atteignable.
    const liens = PAGE.portail ? PAGE.groupes.map(g => [g.titre, (g.ecrans || []).filter(x => x && typeof x === 'object' && x.href)])
      .filter(g => g[1].length) : [];
    $('rail').innerHTML = teteRail(cockpit) + (liens.length ? `<nav class="sidebar__groups" aria-label="${esc(PAGE.titre)}">${liens.map(([t, xs]) =>
      `<div class="sidebar__group">${t ? `<div class="sidebar__group-label">${esc(t)}</div>` : ''}${xs.map(l =>
        `<a class="sidebar__item" href="${esc(l.href)}">${ico(ICO[l.ico] ? l.ico : 'dossier')}<span>${esc(l.libelle)}</span></a>`).join('')}</div>`).join('')}</nav>` : '');
    entete('', PAGE.titre, '');
    const t = texte || ETATS[code] || '';
    $('page').innerHTML = `<div class="card sf-etat" data-etat="${esc(code)}"><p>${esc(t)}</p>${lien || ''}</div>`;
  }
  function etatIdentite() {
    etat('identite');
    // Le lien du CRM, si GET /config répond (il demande lui aussi une identité : en général, il n'y en a pas).
    api('GET', '/config').then(c => {
      if (c && c.crmUrl && !PRET) {
        SF.CFG = c;
        etat('identite', '', `<a class="btn" href="${esc(c.crmUrl)}" target="_blank" rel="noopener">CRM — recrutement ↗</a>`);
      }
    }, () => {});
  }

  /* --- démarrage ----------------------------------------------------------------------------------------------- */
  function demarrer() {
    const q = new URLSearchParams(location.search);
    const de = q.get('de');
    // Le jeton ne sert qu'une fois (l'API pose le cookie sf_qui) : il quitte l'adresse, l'écran (#…) reste.
    const nettoyer = () => {
      if (de === null) return;
      q.delete('de');
      const s = q.toString();
      history.replaceState(history.state, '', location.pathname + (s ? '?' + s : '') + location.hash);
    };
    api('GET', '/qui' + (de ? '?de=' + encodeURIComponent(de) : ''))
      .then(qui => { nettoyer(); QUI = qui; return api('GET', '/config'); })
      .then(cfg => {
        SF.CFG = cfg;
        if (!cfg.migration) return etat('migration');
        if (!cfg.actif) return etat('inactif');
        PRET = true;
        route();
        if (PAGE.compteurs.length) api('GET', '/dossiers?filtre=encours').then(r => compteurs(r.compteurs), () => {});
      })
      .catch(e => {
        nettoyer();
        if (e.code === 'identite') return etatIdentite();
        if (ETATS[e.code]) return etat(e.code);
        etat('panne', e.message, '<button type="button" class="btn" data-a="recharger">Recharger</button>');
        SF.ACT = { recharger: () => location.reload() };
      });
  }

  /* --- les gestes : délégation ------------------------------------------------------------------------------------ */
  // Les boutons d'actions d'une fenêtre (.modal__actions, data-i) ne passent que par SF.modale ; tout le reste — la page
  // ET le contenu d'une fenêtre — par SF.ACT.
  document.addEventListener('click', e => {
    const el = e.target.closest('[data-a]');
    if (!el || el.closest('.modal__actions')) return;
    if (el.dataset.a === 'aller') { e.preventDefault(); aller(el.dataset.v); return; }
    const f = SF.ACT[el.dataset.a];
    if (f) { if (el.tagName === 'BUTTON') e.preventDefault(); f(el, e); }
  });
  document.addEventListener('change', e => {
    const el = e.target.closest('[data-c]');
    if (el && !el.closest('.modal__actions') && SF.ACT[el.dataset.c]) SF.ACT[el.dataset.c](el, e);
  });
  window.addEventListener('hashchange', route);

  const SF = window.SF = {
    API, ICI, PAGE, lien, api, url, esc, fD, fDc, jours, fJ, teinte, toast, modale, confirmer, entete, vue, aller, compteurs, relireCompteurs, gen, encore, dire, REFUS,
    e164, mobile, coutSms, copier, trait, smsPret, SMS_NON, retenir,
    ACT: {}, CFG: null,
  };
  // Les écrans (ecr-*.js) se chargent après ce fichier ; la page démarre quand tout est là et que la garde l'a montrée.
  document.addEventListener('DOMContentLoaded', () => { (window.ACCES_PRET || Promise.resolve()).then(demarrer); });
})();
