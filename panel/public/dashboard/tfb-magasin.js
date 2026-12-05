/* Le compte TF Buddy du magasin (25/11/2026 ; serveur panel/src/tfb_magasin.php). Sam : « all should work either with
 * admin, consultant or shop token ». Les routes du panel sous /panel/shops/{shop}/… (entreprises B2B, bureaux, analyse,
 * livraisons) ne répondent qu'à un employé du magasin connecté au panel : cette connexion est celle du panel lui-même,
 * téléphone, PIN, puis le code reçu par SMS. La session (12 h) reste dans ce navigateur (localStorage, une par magasin) ;
 * le jeton d'accès, court, se renouvelle tout seul avant d'expirer et part dans l'en-tête `X-TFB-Jeton` des modules
 * qui le demandent (Clients, Commandes). Le cockpit ne garde rien.
 *
 *   window.DashTfb.entetes(shop, api) → Promise<{ 'X-TFB-Jeton': … } | {}>
 *   window.DashTfb.etat(shop)         → { connecte, expireSession }
 *   window.DashTfb.ouvrir(shop, api, apres)   la fenêtre de connexion ; `apres()` une fois connecté
 *   window.DashTfb.deconnecter(shop, api)
 *   window.DashTfb.changerPin(shop, api, {actuel, nouveau, confirmation}) → Promise<{texte}> (03/12/2026, Mon profil : les
 *     PIN ne font que passer vers TF Buddy ; la session continue avec les jetons qu'il rend)
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const cle = shop => 'tfb-magasin:' + shop;
  const maintenant = () => Math.floor(Date.now() / 1000);
  /**
   * L'échéance de session en secondes absolues (26/11/2026, « la session n'a pas pu être gardée ») : une durée (43 200)
   * devient maintenant + durée, des millisecondes deviennent des secondes ; une valeur illisible : pas d'échéance.
   */
  const echeance = v => { const n = Number(v); if (!isFinite(n) || n <= 0) { return null; } if (n > 1e12) { return Math.floor(n / 1000); } if (n < 1e9) { return maintenant() + Math.floor(n); } return Math.floor(n); };
  /** Où la session se garde : localStorage, sinon sessionStorage, sinon la mémoire de la page (perdue au rechargement). */
  const memoire = {};
  const magasins = () => { const l = []; try { l.push(window.localStorage); } catch (e) { /* refusé */ } try { l.push(window.sessionStorage); } catch (e) { /* refusé */ } return l.filter(Boolean); };
  const lireBrut = shop => { for (const m of magasins()) { try { const v = m.getItem(cle(shop)); if (v) { return v; } } catch (e) { /* suivant */ } } return memoire[cle(shop)] || null; };
  const lire = shop => {
    let s = null;
    try { s = JSON.parse(lireBrut(shop) || 'null'); } catch (e) { s = null; }
    if (!s || !s.acces) { return null; }
    if (s.expireSession && s.expireSession > 1e9 && s.expireSession < maintenant()) { ecrire(shop, null); return null; }
    return s;
  };
  const ecrire = (shop, j) => {
    const v = j ? JSON.stringify(Object.assign({}, j, { expireSession: echeance(j.expireSession) })) : null;
    let ok = false;
    for (const m of magasins()) {
      try { if (v) { m.setItem(cle(shop), v); ok = true; break; } m.removeItem(cle(shop)); } catch (e) { /* stockage refusé : le suivant */ }
    }
    if (v && !ok) { memoire[cle(shop)] = v; } else if (!v) { delete memoire[cle(shop)]; }
  };
  const poster = (api, p, corps) => fetch(api + p, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(corps) })
    .then(r => r.json().catch(() => ({})).then(j => { if (!r.ok) { const e = new Error(j.error || ('erreur ' + r.status)); e.code = r.status; e.expire = !!j.expire; e.tfb = j.code || null; e.attente = !!j.attente; throw e; } return j; }));
  const enCours = {};
  /** Le cookie du jeton (tfb_jeton_{shop}) : 5 minutes, même site seulement, HTTPS ; effacé sans jeton. */
  function cuire(shop, j) {
    try {
      const sec = location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = 'tfb_jeton_' + shop + '=' + (j ? encodeURIComponent(j) : '') + '; path=/; SameSite=Strict' + sec + (j ? '; max-age=300' : '; max-age=0');
    } catch (e) { /* cookies refusés : l'en-tête reste */ }
  }

  /** Un jeton d'accès valable (renouvelé s'il expire dans moins de 45 s), ou null : pas de session, ou session finie. */
  function jeton(shop, api) {
    const s = lire(shop);
    if (!s) { return Promise.resolve(null); }
    if ((s.expireAcces || 0) - 45 > maintenant()) { return Promise.resolve(s.acces); }
    if (!s.renouvellement) { return Promise.resolve(s.acces); }
    // Un seul renouvellement à la fois : TF Buddy fait tourner le jeton de renouvellement, deux appels se marcheraient dessus.
    if (!enCours[shop]) {
      enCours[shop] = poster(api, '/dashboard/tfb/renouveler', { shop, renouvellement: s.renouvellement })
        .then(d => { const j = Object.assign({}, s, d.jetons); if (!j.expireSession) { j.expireSession = s.expireSession; } ecrire(shop, j); return j.acces; })
        .catch(e => { if (e.expire) { ecrire(shop, null); return null; } return s.acces; })
        .finally(() => { delete enCours[shop]; });
    }
    return enCours[shop];
  }

  /* Le code SMS en cours (25/11/2026) : gardé 5 minutes dans l'onglet (sessionStorage), il se reprend quand on rouvre
   * la fenêtre au lieu de redemander une connexion — chaque connexion envoie un SMS, et TF Buddy limite les essais par
   * téléphone et par adresse IP (PANEL_AUTH_LIMIT), avec 60 s entre deux SMS (PANEL_AUTH_RESEND_WAIT). */
  const cleCh = shop => 'tfb-challenge:' + shop;
  const chLire = shop => { try { const c = JSON.parse(sessionStorage.getItem(cleCh(shop)) || 'null'); return c && c.t + 300 > maintenant() ? c : null; } catch (e) { return null; } };
  const chEcrire = (shop, c) => { try { if (c) { sessionStorage.setItem(cleCh(shop), JSON.stringify(c)); } else { sessionStorage.removeItem(cleCh(shop)); } } catch (e) { /* stockage refusé */ } };

  /** Le contrôle d'après connexion, dit en clair. */
  function diagTexte(d) {
    if (!d || d.error) { return 'Le contrôle n’a pas répondu' + (d && d.error ? ' : ' + d.error : '') + '.'; }
    if (!d.recu) { return 'Connecté à TF Buddy, mais le serveur du cockpit ne reçoit pas le jeton (ni l’en-tête ni le cookie). Envoyez ce message et le détail ci-dessous.'; }
    const t = d.tfbuddy || {};
    if (t.code === 401) { return 'TF Buddy refuse le jeton qu’il vient de donner (HTTP 401' + (t.erreur ? ' : ' + t.erreur : '') + ').'; }
    return 'TF Buddy refuse les bureaux de ce magasin à ce compte (HTTP ' + t.code + (t.erreur ? ' : ' + t.erreur : '') + ') : l’employé connecté est-il bien de ce magasin ?';
  }

  /* ── La fenêtre de connexion ─────────────────────────────────────────────────────────────────────────────── */
  let fen = null;
  function fermer() { if (fen) { fen.remove(); fen = null; } }  // la minuterie de la fenêtre s'arrête d'elle-même (fen null)
  function ouvrir(shop, api, apres) {
    fermer();
    const enCoursCh = chLire(shop);
    const st = enCoursCh ? { etape: 'sms', challenge: enCoursCh.challenge, busy: false, err: null, info: 'Un code a déjà été envoyé par SMS il y a moins de 5 minutes : saisissez-le.', tel: enCoursCh.tel || '', envoi: enCoursCh.envoi || enCoursCh.t }
      : { etape: 'tel', challenge: null, busy: false, err: null, info: null, tel: '', envoi: 0 };
    let minuterie = null;
    const resteSms = () => Math.max(0, (st.envoi || 0) + 60 - maintenant());
    const renvoi = () => resteSms() ? `<span class="muted" style="font-size:12px">nouveau code possible dans ${resteSms()} s</span>` : '<button type="button" class="linklike" data-tfbm="sms">renvoyer le code</button>';
    // Chaque fenêtre a son élément et sa minuterie : une fenêtre fermée ne redessine jamais la suivante.
    const el = document.createElement('div');
    fen = el;
    el.className = 'confirm tfbm-fen';
    const rendre = () => {
      if (fen !== el) { return; }
      el.innerHTML = `<div class="confirm__box card" role="dialog" aria-modal="true" aria-label="Connecter le compte TF Buddy du magasin" style="width:min(440px,100%)">
        <h3>Connecter le compte TF Buddy du magasin</h3>
        <p class="muted" style="font-size:12.5px;line-height:1.5">La connexion du panel TF Buddy : votre téléphone, votre PIN, puis le code reçu par SMS. La session dure 12 heures sur cet appareil ; le cockpit ne garde ni le PIN ni la session.</p>
        ${st.etape === 'tel' ? `<label class="tfbm-champ">Téléphone<input id="tfbm-tel" type="tel" autocomplete="tel" placeholder="+32 4.. .. .. .." value="${esc(st.tel)}"></label>
          <label class="tfbm-champ">PIN<input id="tfbm-pin" type="password" inputmode="numeric" autocomplete="current-password" maxlength="8"></label>`
        : `<p style="font-size:13px">${esc(st.info || 'Un code a été envoyé par SMS.')}</p><label class="tfbm-champ">Code reçu par SMS<input id="tfbm-code" inputmode="numeric" autocomplete="one-time-code" maxlength="8"></label>
          <div style="display:flex;gap:14px;align-items:center;margin-top:6px"><span class="tfbm-renvoi">${renvoi()}</span>
            <button type="button" class="linklike" data-tfbm="autre">autre téléphone</button></div>`}
        ${st.etape === 'controle' ? `<p class="error">${esc(diagTexte(st.diag))}</p><p class="muted" style="font-size:12px">Détail : ${esc(JSON.stringify({ recu: st.diag.recu, par: st.diag.par, entete: st.diag.entete, cookie: st.diag.cookie, tfbuddy: st.diag.tfbuddy || null }))}</p>` : ''}
        ${st.err ? `<p class="error">${esc(st.err)}</p>` : ''}
        <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-tfbm="fermer">Annuler</button>
          ${st.etape === 'controle' ? '<button type="button" class="btn btn--primary" data-tfbm="garder">Fermer</button>' : `<button type="button" class="btn btn--primary" data-tfbm="ok"${st.busy ? ' disabled' : ''}>${st.etape === 'tel' ? 'Recevoir le code' : 'Se connecter'}</button>`}</div></div>`;
      // Le focus : le PIN si le téléphone est déjà là (après un refus), sinon le premier champ.
      const i = (st.tel && el.querySelector('#tfbm-pin')) || el.querySelector('#tfbm-tel') || el.querySelector('#tfbm-code'); if (i) { i.focus(); }
    };
    const fermerOk = () => { chEcrire(shop, null); clearInterval(minuterie); fermer(); if (apres) { apres(); } };
    /**
     * La session reçue : gardée, puis contrôlée avant de fermer (GET /dashboard/tfb/etat) — le serveur reçoit-il le jeton,
     * TF Buddy l'accepte-t-il pour ce magasin ? Sinon la fenêtre reste ouverte et dit pourquoi.
     */
    const fini = j => {
      ecrire(shop, j);
      if (!lire(shop)) { st.err = 'La session n’a pas pu être gardée dans ce navigateur (détail : ' + JSON.stringify({ expireSession: j && j.expireSession, expireAcces: j && j.expireAcces, maintenant: maintenant(), acces: !!(j && j.acces) }) + ')'; return null; }
      st.info = 'Connecté. Vérification de l’accès au magasin…'; rendre();
      return window.DashTfb.controler(shop, api).then(d => {
        if (d && d.recu && d.tfbuddy && d.tfbuddy.code >= 200 && d.tfbuddy.code < 300) { fermerOk(); return; }
        st.etape = 'controle'; st.diag = d || {}; rendre();
      }).catch(() => { fermerOk(); });
    };
    const versSms = (ch, info) => { st.etape = 'sms'; st.challenge = ch; st.info = info; st.envoi = maintenant(); chEcrire(shop, { challenge: ch, tel: st.tel, t: maintenant(), envoi: st.envoi }); };
    // Le compte à rebours du « renvoyer le code » (60 s, la règle de TF Buddy).
    // Le compte à rebours (26/11/2026) : seul son texte change chaque seconde. Redessiner toute la fenêtre remplaçait le
    // bouton « Se connecter » sous le doigt : un clic tombé pendant le redessin était perdu (« after code it does not connect »).
    minuterie = setInterval(() => {
      if (fen !== el) { clearInterval(minuterie); return; }
      const r = el.querySelector('.tfbm-renvoi');
      if (r && st.etape === 'sms') { const h = renvoi(); if (r.innerHTML !== h) { r.innerHTML = h; } }
    }, 1000);
    const ok = () => {
      if (st.busy || st.etape === 'controle') { return; }
      st.busy = true; st.err = null;
      if (st.etape === 'tel') { st.tel = (el.querySelector('#tfbm-tel') || {}).value || ''; }
      const p = st.etape === 'tel'
        ? poster(api, '/dashboard/tfb/connexion', { shop, phone: st.tel, pin: (el.querySelector('#tfbm-pin') || {}).value || '' })
          .then(d => { if (d.etape === 'ok') { return fini(d.jetons); } versSms(d.challenge, d.texte); })
        : poster(api, '/dashboard/tfb/confirmer', { shop, challenge: st.challenge, code: (el.querySelector('#tfbm-code') || {}).value || '' }).then(d => fini(d.jetons));
      p.catch(e => {
        st.err = e.message;
        // Un code déjà parti (PANEL_AUTH_RESEND_WAIT) et encore en main : on revient à sa saisie.
        const memeTel = c => String(c.tel || '').replace(/\D/g, '') === String(st.tel || '').replace(/\D/g, '');
        if (e.attente && st.etape === 'tel') { const c = chLire(shop); if (c && memeTel(c)) { st.etape = 'sms'; st.challenge = c.challenge; st.envoi = c.envoi || c.t; st.err = null; st.info = 'Un code a déjà été envoyé par SMS : saisissez-le.'; } }
        // Un code épuisé ou expiré : on l'oublie, la prochaine tentative redemande une connexion.
        if (e.tfb === 'PANEL_CODE_INVALID' && e.code === 401) { chEcrire(shop, null); }
        // Le compte d'un autre magasin (409) : la session n'est pas gardée, on revient au téléphone (05/12/2026, audit
        // complet, part 9, A1).
        if (e.code === 409) { chEcrire(shop, null); st.etape = 'tel'; st.challenge = null; st.info = null; }
      }).finally(() => { st.busy = false; rendre(); });
      rendre();
    };
    el.addEventListener('click', ev => {
      if (ev.target === el) { fermer(); return; }
      const a = ev.target.closest('[data-tfbm]'); if (!a) { return; }
      if (a.dataset.tfbm === 'fermer') { fermer(); }
      else if (a.dataset.tfbm === 'ok') { ok(); }
      else if (a.dataset.tfbm === 'garder') { fermerOk(); }
      else if (a.dataset.tfbm === 'sms') { poster(api, '/dashboard/tfb/sms', { shop, challenge: st.challenge }).then(() => { st.info = 'Un nouveau code a été envoyé.'; st.err = null; st.envoi = maintenant(); const c = chLire(shop); if (c) { chEcrire(shop, Object.assign(c, { envoi: st.envoi })); } }).catch(e => { st.err = e.message; }).finally(rendre); }
      // « autre téléphone » : le code en cours reste gardé ; il se reprend si l'on redonne le même numéro avant 60 s.
      else if (a.dataset.tfbm === 'autre') { st.etape = 'tel'; st.challenge = null; st.err = null; st.info = null; rendre(); }
    });
    el.addEventListener('keydown', ev => { if (ev.key === 'Enter' && st.etape !== 'controle') { ev.preventDefault(); ok(); } if (ev.key === 'Escape') { fermer(); } });
    document.body.appendChild(el);
    rendre();
  }

  /* ── Le client commun des écrans repris de TF Buddy (03/12/2026, audit des doublons, partie B) ──────────────────
   * Achats, Caisse, Factures, Produits, Production, Préparation, Rapports, Boutique, Campagnes, Assistance, Redevances,
   * Réglages et la barre avaient chacun leur copie de l'ossature : l'appel avec l'en-tête du jeton, la lecture de la
   * réponse, la session périmée oubliée, « Connecter le compte », les cartes d'attente et de refus. La voici, une fois.
   *   DashTfb.client(st, o) : `st` porte `shop` et `api` (relus à chaque appel : le module les change) ; options :
   *     prefixeGet, prefixePost  le début du chemin de get(p) et de post(p)
   *     shopNombre               le magasin part en nombre dans le corps d'un post
   *     okFaux                   une réponse `{ok: false}` est une erreur, même en 200
   *     expire                   'post' ou 'tout' : une erreur qui dit la session périmée l'oublie aussi
   *   → { esc, maj, json, entetes, vuExpire, get(p, prm), post(p, corps), connecte(), connecter(apres), attente(t, cls),
   *       refus(texte, avecBouton, suite, prefixe), BOUTON, LIEN } */
  const maj = t => { t = String(t || ''); return t.charAt(0).toUpperCase() + t.slice(1); };
  const BOUTON = '<button type="button" class="btn btn--primary" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>';
  const LIEN = ' <button type="button" class="linklike" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>';
  function client(st, o) {
    o = o || {};
    const json = r => r.json().catch(() => ({})).then(j => {
      if (!r.ok || (o.okFaux && j.ok === false)) { const e = new Error(j.error || j.texte || ('erreur ' + r.status)); e.code = r.status; e.corps = j; throw e; }
      return j;
    });
    const entetes = () => window.DashTfb.entetes(st.shop, st.api);
    /** Une réponse qui dit la session du magasin périmée (`magasinExpire`) : on l'oublie. */
    const vuExpire = d => { if (d && d.magasinExpire) { window.DashTfb.oublier(st.shop); } return d; };
    const apres = (p, quand) => (o.expire === 'tout' || o.expire === quand ? p.catch(e => { vuExpire(e && e.corps); throw e; }) : p);
    const get = (p, prm) => apres(entetes().then(h => fetch(st.api + (o.prefixeGet || '') + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(),
      { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(json).then(vuExpire), 'get');
    const post = (p, corps) => apres(entetes().then(h => fetch(st.api + (o.prefixePost || '') + p, { method: 'POST', credentials: 'same-origin',
      headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h), body: JSON.stringify(Object.assign({ shop: o.shopNombre ? +st.shop : st.shop }, corps || {})) })).then(json).then(vuExpire), 'post');
    return {
      esc, maj, json, entetes, vuExpire, get, post, BOUTON, LIEN,
      connecte: () => !!window.DashTfb.etat(st.shop).connecte,
      /** La fenêtre de connexion du compte du magasin ; `suite()` une fois connecté. */
      connecter: suite => window.DashTfb.ouvrir(st.shop, st.api, suite),
      /** La carte « en lecture » (classe `cai-vide` par défaut). */
      attente: (t, cls) => `<div class="${cls || 'cai-vide'} card">${esc(t)}</div>`,
      /** La carte d'un refus : le texte, « Connecter le compte » si `avecBouton`, « Relire », puis `suite` (HTML). */
      refus: (texte, avecBouton, suite, pre) => `<section class="card ${pre || 'cai'}-refus"><p>${esc(texte)}</p><div class="${pre || 'cai'}-acts">${avecBouton ? BOUTON : ''}<button type="button" class="btn" data-act="relire">Relire</button></div>${suite || ''}</section>`,
    };
  }

  /* ── Les fenêtres de confirmation et de saisie (05/12/2026, audit complet, part 9, D11) ─────────────────────────────
   * À la place de window.confirm() et window.prompt() : la fenêtre `.confirm` du design system, en français, aux boutons
   * du dashboard. Annuler, Échap ou un clic à côté : false (null pour une saisie) ; Entrée dans le champ valide.
   *   DashTfb.confirmer({ titre, texte, ok, danger }) → Promise<boolean>
   *   DashTfb.demander({ titre, texte, libelle, valeur, ok }) → Promise<string | null> */
  function fenetre(o, champ) {
    return new Promise(res => {
      const avant = document.activeElement, non = champ ? null : false;
      const el = document.createElement('div');
      el.className = 'confirm dash-fen';
      el.innerHTML = `<div class="confirm__box card" role="dialog" aria-modal="true" aria-label="${esc(o.titre || '')}" style="width:min(440px,100%)">
        <h3>${esc(o.titre || '')}</h3>${o.texte ? `<p style="font-size:13px;line-height:1.5">${esc(o.texte)}</p>` : ''}
        ${champ ? `<label class="tfbm-champ">${esc(o.libelle || '')}<input type="text" data-fen="champ" value="${esc(o.valeur || '')}" autocomplete="off" spellcheck="false"></label>` : ''}
        <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-fen="non">Annuler</button><button type="button" class="btn ${o.danger ? 'confirm__danger' : 'btn--primary'}" data-fen="oui">${esc(o.ok || 'Confirmer')}</button></div></div>`;
      const valeur = () => (champ ? el.querySelector('[data-fen="champ"]').value : true);
      const fin = v => { document.removeEventListener('keydown', cle, true); el.remove(); if (avant && avant.isConnected && avant.focus) { avant.focus(); } res(v); };
      const cle = ev => {
        if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); fin(non); }
        else if (ev.key === 'Enter' && champ && ev.target.matches && ev.target.matches('[data-fen="champ"]')) { ev.preventDefault(); fin(valeur()); }
      };
      el.addEventListener('click', ev => {
        if (ev.target === el) { fin(non); return; }
        const b = ev.target.closest('[data-fen]'); if (!b) { return; }
        if (b.dataset.fen === 'non') { fin(non); } else if (b.dataset.fen === 'oui') { fin(valeur()); }
      });
      document.addEventListener('keydown', cle, true);
      document.body.appendChild(el);
      const f = el.querySelector(champ ? '[data-fen="champ"]' : '[data-fen="oui"]'); if (f) { f.focus(); if (champ) { f.select(); } }
    });
  }

  window.DashTfb = {
    client,
    confirmer: o => fenetre(o || {}, false),
    demander: o => fenetre(o || {}, true),
    esc,
    maj,
    /** L'en-tête du jeton, et le même jeton dans un cookie court (5 min) : il passe même si l'en-tête se perd en route. */
    entetes(shop, api) { return jeton(String(shop), api).then(j => { cuire(String(shop), j); return j ? { 'X-TFB-Jeton': j } : {}; }); },
    /** Le contrôle d'après connexion (GET /dashboard/tfb/etat) : le serveur reçoit-il le jeton, que répond TF Buddy avec lui ? */
    controler(shop, api) {
      return this.entetes(shop, api).then(h => fetch(api + '/dashboard/tfb/etat?shop=' + encodeURIComponent(shop), { credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json' }, h) }))
        .then(r => r.json().catch(() => ({ error: 'réponse illisible' })));
    },
    etat(shop) { const s = lire(String(shop)); return { connecte: !!s, expireSession: s ? s.expireSession || null : null }; },
    ouvrir(shop, api, apres) { ouvrir(String(shop), api, apres); },
    deconnecter(shop, api) {
      const s = lire(String(shop)); ecrire(String(shop), null); cuire(String(shop), null);
      return s && s.renouvellement ? poster(api, '/dashboard/tfb/deconnexion', { shop: String(shop), renouvellement: s.renouvellement }).catch(() => null) : Promise.resolve(null);
    },
    /** Changer le PIN de la personne connectée : après un renouvellement en cours (TF Buddy fait tourner son jeton). */
    changerPin(shop, api, pins) {
      shop = String(shop);
      return Promise.resolve(enCours[shop]).catch(() => null).then(() => {
        const s = lire(shop);
        if (!s || !s.renouvellement) { const e = new Error('La session TF Buddy a expiré : reconnectez le compte du magasin.'); e.expire = true; throw e; }
        return poster(api, '/dashboard/tfb/pin', { shop, renouvellement: s.renouvellement, actuel: pins.actuel, nouveau: pins.nouveau, confirmation: pins.confirmation })
          .then(d => { const j = Object.assign({}, s, d.jetons); if (!j.expireSession) { j.expireSession = s.expireSession; } ecrire(shop, j); cuire(shop, j.acces); return { texte: d.texte }; })
          .catch(e => { if (e.expire) { ecrire(shop, null); cuire(shop, null); } throw e; });
      });
    },
    /** Une réponse du serveur dit la session du magasin périmée : on l'oublie. */
    oublier(shop) { ecrire(String(shop), null); cuire(String(shop), null); },
  };
})();
