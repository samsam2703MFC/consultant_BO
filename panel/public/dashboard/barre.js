/* Dashboard magasin › la barre du haut : Rechercher et Notifications (03/12/2026, module 14 du transfert de TF Buddy ;
 * Sam : « fais tout » ; maquette docs/maquettes/rail-transfert-tfb, variante validée : deux boutons à droite du titre).
 *
 *   - Rechercher : la recherche globale de TF Buddy (clients, offres, tickets), deux lettres au moins, un quart de seconde
 *     après la frappe ; les onglets Tous · Clients · Offres · Tickets ; ↑ ↓ et Entrée ; une ligne ouvre la page du
 *     dashboard (la fiche du client, l'offre, le ticket à son jour), jamais le panel TF Buddy.
 *   - Notifications : celles du magasin à lire (la couleur du titre dit la priorité : bordeaux urgent, ocre important,
 *     vert bonne nouvelle), leur page du dashboard, « Marquer lue » ; l'historique des notifications lues, par pages.
 *     Le bouton dit combien sont à lire (en bordeaux), relu toutes les deux minutes quand la page est visible.
 *
 * Tout se lit dans TF Buddy (panel/src/barre_tfb.php, /dashboard/barre/…), avec le compte du magasin ; sans lui, le
 * panneau propose de le connecter. Le texte des notifications arrive en texte : rien n'est rendu en HTML.
 *
 * `window.DashBarre.monter(place, {shop, apiBase, aller})` met les deux boutons (gardés d'un rendu à l'autre) dans
 * `place` ; le panneau ouvert vit hors de #dash (le dashboard se redessine souvent). `fermer()`.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const maj = window.DashTfb.maj;
  const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const ICO = {
    loupe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
    cloche: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>',
    // Les trois micro-icônes (05/12/2026) : une caisse, un pour-cent, une carte.
    licence: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3.5" width="16" height="10.5" rx="2"/><path d="M12 14v3.5M7.5 20.5h9M3.5 20.5h17M8 17.5h8"/></svg>',
    redevances: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7.5" cy="7.5" r="2.6"/><circle cx="16.5" cy="16.5" r="2.6"/><path d="M19 5 5 19"/></svg>',
    stripe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5.5" width="18" height="13" rx="2.5"/><path d="M3 10h18M7 14.5h4"/></svg>',
  };
  /* Les trois micro-icônes, dans l'ordre : [clé, titre, la page écrite dans la bulle, où mène le clic]. La destination est
   * aussi ici pour que le clic ouvre la page même quand l'état n'a pas été lu. */
  const ETATS = [['licence', 'Système de caisse', 'Réglages › Abonnement', { vue: 'reglages', onglet: 'abonnement' }],
    ['redevances', 'Redevances', 'Trésorerie › Redevances', { vue: 'redevances' }],
    ['stripe', 'Paiements en ligne', 'Boutique en ligne › Paiements', { vue: 'boutique', onglet: 'paiements' }]];
  const TONS = ['ok', 'att', 'ko', 'faible'];
  const TYPES = [['tous', 'Tous'], ['client', 'Clients'], ['offer', 'Offres'], ['transaction', 'Tickets']];
  const TYPE_NOM = { client: 'Client', offer: 'Offre', transaction: 'Ticket' };
  const PRIO = { urgent: ['bar-ko', 'Urgent'], warning: ['bar-att', 'Important'], success: ['bar-ok', ''], info: ['', ''] };

  const st = { shop: null, api: '../api/cockpit', aller: null, el: null, pan: null, ouvert: null,
    r: { q: '', type: 'tous', D: null, err: null, lit: false, actif: 0, seq: 0, minuterie: 0 },
    n: { D: null, err: null, lit: false, msg: null, busy: {}, lues: null, luesErr: null, luesLit: false, page: 0, suite: false, voirLues: false },
    nombre: null, releve: 0, alertes: [], etats: [], etatsLit: false, alertesLe: 0 };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026) ; une
  // erreur qui dit la session périmée l'oublie aussi.
  const C = window.DashTfb.client(st, { shopNombre: true, expire: 'tout' });
  const { get, post, connecte } = C;

  /* ── Les formes ─────────────────────────────────────────────────────────────────────────── */
  /** Aujourd'hui à Bruxelles, AAAA-MM-JJ (05/12/2026, audit complet, part 9, B10 : toISOString donnait le jour UTC, faux
   *  entre minuit et 1 h, 2 h en été). */
  function jourBxl() {
    try { return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Brussels', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date()); }
    catch (e) { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  }
  function quand(d) {
    if (!d) { return ''; }
    const [a, m, j] = d.slice(0, 10).split('-'), auj = jourBxl();
    const h = d.length > 10 ? d.slice(11, 16).replace(':', ' h ') : '';
    return (d.slice(0, 10) === auj ? 'aujourd’hui' : `${+j} ${MOIS[+m - 1]}${a !== auj.slice(0, 4) ? ' ' + a : ''}`) + (h ? ' · ' + h : '');
  }
  function refus(D, err, quoi) {
    if (D && D.refus) {
      const t = D.texte || ('TF Buddy n’ouvre ' + quoi + ' qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS).');
      return `<div class="bar-vide"><p>${esc(maj(t))}</p><button type="button" class="btn btn--primary btn--sm" data-bar="connecter">Connecter le compte TF Buddy du magasin</button></div>`;
    }
    return `<div class="bar-vide bar-ko">${esc(maj((D && (D.texte || D.error)) || err || 'TF Buddy ne répond pas.'))} <button type="button" class="btn btn--sm" data-bar="relire">Relire</button></div>`;
  }

  /* ── Les boutons ────────────────────────────────────────────────────────────────────────── */
  /* Les alertes licence et redevances (04/12/2026, audit A § 10) : une ligne de texte devant les boutons, seulement quand il
   * y a quelque chose à traiter (bordeaux) ; un clic mène à la page. Pas de badge. Depuis le 05/12/2026 ce qui n'est que
   * pour information (une échéance qui approche) ne s'écrit plus : la micro-icône le dit, en or. */
  function alertes() {
    // Une notification urgente à lire (04/12/2026, lot 4, audit A confort 27 : les bandeaux du panel) : son titre, en texte, au
    // même endroit ; un clic ouvre les Notifications. Une seule ligne, quel que soit leur nombre.
    const U = ((st.n.D && st.n.D.ok && st.n.D.notifications) || []).filter(x => x.priorite === 'urgent');
    const urg = U.length ? `<button type="button" class="bar-alerte bar-ko" data-bar="n" title="Ouvrir les notifications">${esc(U[0].titre)}${U.length > 1 ? ` (et ${U.length - 1} autre${U.length > 2 ? 's' : ''} urgente${U.length > 2 ? 's' : ''})` : ''}</button>` : '';
    // `i` reste le rang dans st.alertes (le geste « alerte » le relit).
    return urg + (st.alertes || []).map((a, i) => a.ton === 'ko' ? `<button type="button" class="bar-alerte bar-ko" data-bar="alerte" data-i="${i}" title="Ouvrir ${a.quoi === 'licence' ? 'Réglages › Abonnement' : 'Trésorerie › Redevances'}">${esc(a.texte)}</button>` : '').join('');
  }
  /* Les trois micro-icônes (05/12/2026, Sam : « oui toujours visible (micro icône) » ; maquette barre-micro-icones) : le système
   * de caisse (la licence TF Buddy), les redevances, les paiements en ligne (Stripe Connect), toujours là, devant Rechercher.
   * La couleur de l'icône dit l'état (vert à jour, or bientôt ou à compléter, bordeaux à traiter, gris pas lu) ; le détail
   * dans une bulle au survol et au focus ; un clic ouvre la page. Sans le compte TF Buddy du magasin : grises, et un clic
   * le connecte. Ni badge ni pastille. */
  function etats() {
    const co = connecte();
    return '<span class="bar-ets">' + ETATS.map(([k, titre, ou]) => {
      const e = co ? (st.etats || []).find(x => x && x.quoi === k) : null;
      const ton = e && TONS.includes(e.ton) ? e.ton : 'faible';
      const detail = !co ? 'Pas lu : connectez le compte TF Buddy du magasin' : e && e.detail ? String(e.detail) : st.etatsLit ? 'Lecture…' : 'Pas lu';
      return `<button type="button" class="bar-e bar-${ton}" data-bar="etat" data-k="${k}" aria-label="${esc(titre + ' : ' + detail)}">${ICO[k]}`
        + `<span class="bar-e-b" role="tooltip"><b>${esc(titre)}</b><i class="bar-${ton}">${esc(detail)}</i><small>${co ? 'Un clic ouvre ' + ou : 'Un clic connecte le compte'}</small></span></button>`;
    }).join('') + '</span>';
  }
  function lireAlertes() {
    if (!connecte()) { if (st.alertes.length || st.etats.length) { st.alertes = []; st.etats = []; if (st.el) { boutons(); } } return; }
    st.alertesLe = Date.now(); st.etatsLit = true;
    get('/dashboard/barre/alertes').then(d => {
      st.alertes = d && d.ok && Array.isArray(d.alertes) ? d.alertes : [];
      st.etats = d && d.ok && Array.isArray(d.etats) ? d.etats : [];
    }).catch(() => { st.alertes = []; st.etats = []; }).finally(() => { st.etatsLit = false; if (st.el) { boutons(); } });
  }
  function boutons() {
    const n = st.nombre;
    // Les alertes dans leur rangée, qui passe à la ligne plutôt que de pousser les boutons hors de l'écran (B6).
    const A = alertes();
    st.el.innerHTML = (A ? `<span class="bar-als">${A}</span>` : '') + etats() + `<button type="button" class="bar-b${st.ouvert === 'r' ? ' on' : ''}" data-bar="r" aria-haspopup="dialog" aria-expanded="${st.ouvert === 'r'}" title="Rechercher un client, une offre, un ticket (/)">${ICO.loupe}<span>Rechercher</span></button>`
      + `<button type="button" class="bar-b${st.ouvert === 'n' ? ' on' : ''}" data-bar="n" aria-haspopup="dialog" aria-expanded="${st.ouvert === 'n'}" title="Les notifications de TF Buddy pour ce magasin">${ICO.cloche}<span>Notifications</span>${n ? `<b class="bar-n" aria-label="${n} à lire">${n}</b>` : ''}</button>`;
  }

  /* ── Le panneau ─────────────────────────────────────────────────────────────────────────── */
  function placer() {
    if (!st.pan || !st.el || !st.el.isConnected) { return; }
    const b = st.el.getBoundingClientRect();
    st.pan.style.top = Math.round(b.bottom + 8) + 'px';
    st.pan.style.right = Math.max(12, Math.round(window.innerWidth - b.right)) + 'px';
  }
  function ouvrir(quoi) {
    if (st.ouvert === quoi) { fermer(); return; }
    st.ouvert = quoi;
    if (!st.pan) {
      st.pan = document.createElement('div');
      st.pan.className = 'bar-pan';
      st.pan.setAttribute('role', 'dialog');
      st.pan.addEventListener('click', geste);
      st.pan.addEventListener('input', saisie);
      st.pan.addEventListener('keydown', clavier);
      document.body.appendChild(st.pan);
    }
    st.pan.dataset.quoi = quoi;
    st.pan.setAttribute('aria-label', quoi === 'r' ? 'Rechercher' : 'Notifications');
    boutons();
    if (quoi === 'r') {
      st.pan.innerHTML = `<div class="bar-champ">${ICO.loupe}<input type="search" id="bar-q" autocomplete="off" spellcheck="false" placeholder="Un nom, un téléphone, un numéro de ticket ou d’offre" value="${esc(st.r.q)}" aria-label="Rechercher dans TF Buddy"></div><div class="bar-corps" id="bar-r"></div>`;
      rendreR();
      const i = st.pan.querySelector('#bar-q'); i.focus(); i.setSelectionRange(i.value.length, i.value.length);
    } else {
      st.pan.innerHTML = '<div class="bar-corps" id="bar-nc"></div>';
      rendreN();
      lireN(true);
    }
    placer();
  }
  function fermer() {
    if (!st.ouvert) { return; }
    st.ouvert = null;
    if (st.pan) { st.pan.remove(); st.pan = null; }
    if (st.el) { boutons(); }
  }

  /* ── Rechercher ─────────────────────────────────────────────────────────────────────────── */
  const vus = () => { const D = st.r.D; return !D || !D.resultats ? [] : st.r.type === 'tous' ? D.resultats : D.resultats.filter(x => x.type === st.r.type); };
  function chercher() {
    const q = st.r.q.trim(), seq = ++st.r.seq;
    if (q.length < 2) { st.r.D = null; st.r.err = null; st.r.lit = false; rendreR(); return; }
    // Les résultats d'avant s'effacent : Entrée ne doit jamais ouvrir une ligne d'une autre recherche.
    st.r.lit = true; st.r.D = null; st.r.err = null; rendreR();
    get('/dashboard/barre/recherche', { q }).then(d => { if (seq === st.r.seq) { st.r.D = d; st.r.err = null; st.r.actif = 0; } })
      .catch(e => { if (seq === st.r.seq) { st.r.D = e.corps && e.corps.refus ? e.corps : null; st.r.err = e.message; } })
      .finally(() => { if (seq === st.r.seq) { st.r.lit = false; rendreR(); } });
  }
  function rendreR() {
    const c = st.pan && st.pan.querySelector('#bar-r');
    if (!c) { return; }
    const R = st.r, q = R.q.trim();
    if (q.length < 2) { c.innerHTML = '<p class="bar-aide">Tapez deux lettres au moins. La recherche porte sur les clients, les offres et les tickets de caisse du magasin, dans TF Buddy.</p>'; return; }
    if (R.D && R.D.refus) { c.innerHTML = refus(R.D, R.err, 'la recherche'); return; }
    if (!R.D && R.err) { c.innerHTML = refus(null, R.err); return; }
    if (!R.D) { c.innerHTML = '<p class="bar-aide">Recherche dans TF Buddy…</p>'; return; }
    const N = R.D.nombres || {}, tot = (R.D.resultats || []).length;
    const ong = `<div class="seg bar-seg" role="tablist" aria-label="Type">${TYPES.map(([k, l]) => {
      const n = k === 'tous' ? tot : (N[k] || 0);
      return `<button type="button" role="tab" aria-selected="${R.type === k}" class="${R.type === k ? 'is-on' : ''}" data-bar="type" data-v="${k}"${k !== 'tous' && !n ? ' disabled' : ''}>${l} <span class="bar-faible">${n}</span></button>`;
    }).join('')}</div>`;
    const L = vus();
    if (R.actif >= L.length) { R.actif = 0; }
    const lignes = L.map((x, i) => `<li><button type="button" class="bar-res${i === R.actif ? ' on' : ''}" data-bar="aller" data-i="${i}" id="bar-res-${i}">
        <span class="bar-res-t"><b>${esc(x.titre)}</b>${x.sousTitre ? `<small>${esc(x.sousTitre)}</small>` : ''}${x.par ? `<small class="bar-faible">trouvé par : ${esc(x.par)}</small>` : ''}</span>
        <span class="bar-res-k">${esc(TYPE_NOM[x.type] || '')} ›</span></button></li>`).join('');
    c.innerHTML = ong + (L.length ? `<ul class="bar-liste" role="listbox" aria-label="Résultats">${lignes}</ul>` : `<p class="bar-aide">Rien trouvé pour « ${esc(R.D.q || q)} »${R.type !== 'tous' ? ' dans ' + esc(TYPES.find(t => t[0] === R.type)[1].toLowerCase()) : ''}.</p>`)
      + (R.lit ? '<p class="bar-aide bar-faible">Recherche…</p>' : '');
  }
  function allerA(x) {
    if (!x || !x.aller || !st.aller) { return; }
    const a = Object.assign({}, x.aller), vue = a.vue; delete a.vue; delete a.page;
    fermer();
    st.aller(vue, Object.keys(a).length ? a : null);
  }

  /* ── Notifications ──────────────────────────────────────────────────────────────────────── */
  function lireN(force) {
    const N = st.n;
    if (N.lit || (!force && N.D)) { return Promise.resolve(); }
    N.lit = true; rendreN();
    return get('/dashboard/barre/notifications').then(d => { N.D = d; N.err = null; compte(d.n); })
      .catch(e => { N.D = e.corps && e.corps.refus ? e.corps : null; N.err = e.message; if (e.corps && e.corps.refus) { compte(null); } })
      .finally(() => { N.lit = false; st.releve = Date.now(); rendreN(); if (st.el) { boutons(); } });
  }
  function lireLues(page) {
    const N = st.n;
    N.luesLit = true; rendreN();
    get('/dashboard/barre/notifications/lues', { page }).then(d => { N.lues = page ? (N.lues || []).concat(d.notifications) : d.notifications; N.page = d.page; N.suite = d.suite; N.luesErr = null; })
      .catch(e => { N.luesErr = e.message; })
      .finally(() => { N.luesLit = false; rendreN(); });
  }
  function compte(n) { const v = n == null ? null : +n; if (v !== st.nombre) { st.nombre = v; if (st.el) { boutons(); } } }
  function marquer(id, puis) {
    const N = st.n;
    N.busy[id] = true; N.msg = null; rendreN();
    return post('/dashboard/barre/notifications/lue', { id }).then(d => { N.D = d; compte(d.n); N.lues = null; if (puis) { puis(); } })
      .catch(e => { if (e.corps && e.corps.notifications) { N.D = { ok: true, notifications: e.corps.notifications, n: e.corps.n }; compte(e.corps.n); } N.msg = e.message; if (puis && e.code === 404) { puis(); } })
      .finally(() => { delete N.busy[id]; rendreN(); if (st.el) { boutons(); } });
  }
  const notif = id => ((st.n.D && st.n.D.notifications) || []).find(x => x.id === id);
  function carte(x, lue) {
    const [c, mot] = PRIO[x.priorite] || PRIO.info;
    const busy = !!st.n.busy[x.id];
    const acts = lue ? (x.aller ? `<button type="button" class="bar-lien" data-bar="ouvrirlue" data-id="${x.id}">${esc(x.libelle || 'Ouvrir')} ›</button>` : '')
      : `${x.aller ? `<button type="button" class="btn btn--sm" data-bar="ouvrir" data-id="${x.id}"${busy ? ' disabled' : ''}>${esc(x.libelle)} ›</button>` : ''}<button type="button" class="bar-lien" data-bar="lue" data-id="${x.id}"${busy ? ' disabled' : ''}>${busy ? 'Un instant…' : 'Marquer lue'}</button>`;
    return `<li class="bar-not${lue ? ' bar-not--lue' : ''}"><div class="bar-not-t ${c}">${mot ? `<span class="bar-mot">${mot} · </span>` : ''}${esc(x.titre)}</div>
      ${x.texte ? `<p>${esc(x.texte)}</p>` : ''}
      <div class="bar-not-p"><span class="bar-faible">${esc(lue ? 'lue ' + quand(x.lueLe) + (x.fois > 1 ? ' · ' + x.fois + ' fois' : '') : quand(x.le))}</span><span class="bar-acts">${acts}</span></div></li>`;
  }
  function rendreN() {
    const c = st.pan && st.pan.querySelector('#bar-nc');
    if (!c) { return; }
    const N = st.n;
    let h = `<div class="bar-tete"><b>Notifications</b><span class="bar-faible">${N.D && N.D.ok ? (N.D.n ? N.D.n + ' à lire' : 'rien à lire') : N.lit ? 'lecture…' : ''}</span></div>`;
    if (N.msg) { h += `<p class="bar-msg bar-ko" role="status">${esc(maj(N.msg))}</p>`; }
    if (N.D && N.D.refus) { c.innerHTML = h + refus(N.D, N.err, 'les notifications'); return; }
    if (!N.D && N.err) { c.innerHTML = h + refus(null, N.err); return; }
    if (!N.D) { c.innerHTML = h + '<p class="bar-aide">Lecture dans TF Buddy…</p>'; return; }
    const L = N.D.notifications || [];
    h += L.length ? `<ul class="bar-nots">${L.map(x => carte(x, false)).join('')}</ul>` : '<p class="bar-aide">Rien de nouveau de TF Buddy.</p>';
    h += `<div class="bar-hist"><button type="button" class="bar-lien" data-bar="lues" aria-expanded="${N.voirLues}">${N.voirLues ? 'Masquer les notifications lues' : 'Notifications déjà lues ›'}</button></div>`;
    if (N.voirLues) {
      if (N.luesErr) { h += `<p class="bar-aide bar-ko">${esc(maj(N.luesErr))}</p>`; }
      else if (!N.lues) { h += '<p class="bar-aide">Lecture…</p>'; }
      else if (!N.lues.length) { h += '<p class="bar-aide">Aucune notification lue.</p>'; }
      else {
        h += `<ul class="bar-nots">${N.lues.map(x => carte(x, true)).join('')}</ul>`;
        if (N.suite) { h += `<div class="bar-hist"><button type="button" class="bar-lien" data-bar="plus"${N.luesLit ? ' disabled' : ''}>${N.luesLit ? 'Lecture…' : 'Plus anciennes ›'}</button></div>`; }
      }
    }
    c.innerHTML = h;
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const b = ev.target.closest('[data-bar]');
    if (!b || b.disabled) { return; }
    const id = +b.dataset.id || 0;
    switch (b.dataset.bar) {
      case 'r': case 'n': ouvrir(b.dataset.bar); break;
      case 'alerte': { const a = st.alertes[+b.dataset.i]; if (a && a.aller) { allerA({ aller: a.aller }); } break; }
      case 'etat': {
        // Sans le compte du magasin, rien n'est lu : le clic le connecte, puis tout se relit. Sinon il ouvre la page.
        if (!connecte()) { C.connecter(() => { lireAlertes(); st.n.D = null; lireN(true); }); break; }
        const k = b.dataset.k, e = (st.etats || []).find(x => x && x.quoi === k), d = ETATS.find(x => x[0] === k);
        b.blur(); allerA({ aller: (e && e.aller) || (d && d[3]) });
        break;
      }
      case 'type': st.r.type = b.dataset.v; st.r.actif = 0; rendreR(); break;
      case 'aller': allerA(vus()[+b.dataset.i]); break;
      case 'ouvrir': { const x = notif(id); if (x) { marquer(id, () => allerA(x)); } break; }
      case 'ouvrirlue': { const x = (st.n.lues || []).find(y => y.id === id); allerA(x); break; }
      case 'lue': marquer(id); break;
      case 'lues': st.n.voirLues = !st.n.voirLues; rendreN(); if (st.n.voirLues && !st.n.lues) { lireLues(0); } break;
      case 'plus': lireLues(st.n.page + 1); break;
      case 'relire': if (st.ouvert === 'r') { chercher(); } else { lireN(true); } break;
      case 'connecter': { const q = st.ouvert; C.connecter(() => { lireAlertes(); st.r.D = null; st.n.D = null; st.n.lues = null; if (q === 'r') { chercher(); } else { lireN(true); } if (!st.ouvert && q) { ouvrir(q); } }); } break;
    }
  }
  function saisie(ev) {
    if (ev.target.id !== 'bar-q') { return; }
    st.r.q = ev.target.value;
    clearTimeout(st.r.minuterie);
    st.r.minuterie = setTimeout(chercher, 250);
  }
  function clavier(ev) {
    if (ev.key === 'Escape') { ev.preventDefault(); const b = st.ouvert; fermer(); const x = st.el && st.el.querySelector(`[data-bar="${b}"]`); if (x) { x.focus(); } return; }
    if (st.ouvert !== 'r' || ev.target.id !== 'bar-q') { return; }
    const L = vus();
    if (!L.length) { return; }
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
      ev.preventDefault();
      st.r.actif = (st.r.actif + (ev.key === 'ArrowDown' ? 1 : -1) + L.length) % L.length;
      rendreR();
      const a = st.pan.querySelector('#bar-res-' + st.r.actif); if (a && a.scrollIntoView) { a.scrollIntoView({ block: 'nearest' }); }
    } else if (ev.key === 'Enter') { ev.preventDefault(); allerA(L[st.r.actif]); }
  }
  document.addEventListener('mousedown', ev => {
    if (!st.ouvert) { return; }
    if ((st.pan && st.pan.contains(ev.target)) || (st.el && st.el.contains(ev.target)) || ev.target.closest('.tfbm-fen, .confirm, .modal-backdrop')) { return; }
    fermer();
  });
  window.addEventListener('resize', placer);
  window.addEventListener('scroll', placer, { passive: true });
  // « / » ouvre la recherche, hors d'un champ de saisie. Échap ferme le panneau ouvert où que soit le focus (ouvert à la
  // souris, le focus n'y est pas) et rend le focus au bouton ; une fenêtre ouverte par-dessus garde son Échap
  // (05/12/2026, audit complet, part 9, B5).
  document.addEventListener('keydown', ev => {
    if (ev.key === 'Escape' && st.ouvert && !ev.defaultPrevented && !document.querySelector('.tfbm-fen, .confirm')) {
      ev.preventDefault(); const b = st.ouvert; fermer(); const x = st.el && st.el.querySelector(`[data-bar="${b}"]`); if (x) { x.focus(); } return;
    }
    if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey || !st.el || !st.el.isConnected) { return; }
    const t = ev.target;
    if (t && (t.isContentEditable || /^(input|textarea|select)$/i.test(t.tagName))) { return; }
    ev.preventDefault(); if (st.ouvert !== 'r') { ouvrir('r'); }
  });
  // Le nombre à lire : relu toutes les deux minutes, page visible, compte du magasin connecté.
  setInterval(() => { if (st.el && st.el.isConnected && !document.hidden && connecte() && !st.n.lit && Date.now() - st.releve > 110000) { lireN(true); } }, 30000);
  // Les alertes licence et redevances : relues toutes les trente minutes (elles changent rarement).
  setInterval(() => { if (st.el && st.el.isConnected && !document.hidden && Date.now() - st.alertesLe > 30 * 60000) { lireAlertes(); } }, 60000);

  window.DashBarre = {
    monter(place, o) {
      if (!place) { return; }
      o = o || {};
      const shop = String(o.shop || '');
      st.api = o.apiBase || st.api; st.aller = o.aller || st.aller;
      if (!st.el) { st.el = document.createElement('span'); st.el.className = 'bar'; st.el.addEventListener('click', geste); }
      if (st.shop !== shop) {
        fermer();
        st.shop = shop; st.nombre = null; st.releve = 0; st.alertes = []; st.etats = [];
        st.r = Object.assign(st.r, { q: '', type: 'tous', D: null, err: null, lit: false, actif: 0 });
        st.n = Object.assign(st.n, { D: null, err: null, msg: null, busy: {}, lues: null, luesErr: null, page: 0, suite: false, voirLues: false });
        boutons();
        if (connecte()) { lireN(true); }
        lireAlertes();
      } else if (!st.el.innerHTML) { boutons(); }
      place.replaceWith(st.el);
      placer();
    },
    fermer,
    /** La recherche du rail (04/12/2026, dashboard.js) : « Chercher « … » dans TF Buddy » ouvre cette recherche, le
     * texte déjà tapé, et la lance. Faux quand la barre n'est pas posée. */
    rechercher(q) {
      if (!st.el || !st.el.isConnected) { return false; }
      st.r.q = String(q || ''); st.r.type = 'tous';
      if (st.ouvert !== 'r') { ouvrir('r'); } else { const i = st.pan && st.pan.querySelector('#bar-q'); if (i) { i.value = st.r.q; i.focus(); } }
      chercher();
      return true;
    },
  };
})();
