/* Dashboard magasin › Vendre › Offres (15/11/2026, maquette docs/maquettes/rail-franchise/offres.png).
 *
 * Les offres de prix du magasin à ses clients, telles que TF Buddy les garde, lues et écrites par son API « Client
 * offers » et par elle seule (« only api ») : le serveur du cockpit relaie (src/offres_client.php), le navigateur ne voit
 * jamais le jeton de l'ERP.
 *   la liste, les onglets et les chiffres   GET  …/exploitation/offres-client?shop=
 *   nouvelle offre, modifier, archiver,     POST …/exploitation/offres-client {shop, action, …}
 *   supprimer, convertir en commande
 *   le PDF (celui de TF Buddy)              GET  …/exploitation/offres-client/pdf?shop=&id=&lang=
 *   le client de l'offre                    GET  …/exploitation/promos-magasin/clients?shop=&type=&q= (le même que le bon)
 *   les produits du magasin et leur coût    GET  …/exploitation/promos-magasin/produits?shop=   (la marge de l'offre)
 *   qui prépare la commande                 GET  …/exploitation/offres-client/employes?shop=
 *   l'onglet Newsletter                     …/dashboard/marketing/newsletter* (src/franchise/offres_newsletter.php) : le
 *                                           module newsletter du cockpit au rôle du magasin, affiché par son écran
 *                                           (../assets/js/newsletter.js) — mode test tant que la marque n'envoie pas
 * L'aperçu suit le gabarit A4 version A du design system (§13.4) ; le PDF officiel est celui que TF Buddy rend.
 * La mise en page suit le geste (15/11/2026) : on consulte → « mes offres » sur 2/3, l'offre choisie sur 1/3 ; on fait
 * une offre → le formulaire sur 2/3, la liste sur 1/3. Chaque offre dit sa marge, ligne par ligne (ci-dessous).
 *
 * Une page autonome, sans compilation : `window.DashOffres.racine(shop, {apiBase, nomShop, onCompte, aller})` rend l'élément
 * du module, gardé d'un rendu du dashboard à l'autre (son état et ses champs ne se perdent pas).
 * La boîte mail (15/11/2026) : `nouvelle(brouillon)` ouvre une offre pré-remplie depuis un e-mail (le client, le jour, les
 * produits repérés — à vérifier) ; une fois créée, la réponse à l'e-mail part avec son PDF (`aller('boite', …)`) ;
 * `voir(id)` ouvre une offre citée dans un e-mail ; « Envoyer par e-mail » écrit au client, l'offre jointe.
 * Le Spécialiste vente de Troop (04/12/2026, src/offres_agent.php ; maquette docs/maquettes/offres-agent-commercial) :
 * la bande sous le résumé, la colonne Suivi, le fil et « ce qui vous attend » dans l'offre ouverte, ses Réglages.
 */
(function () {
  'use strict';

  const ETATS = { cours: 'en cours', conv: 'convertie', arch: 'archivée' };
  const ONGLETS = [['cours', 'En cours'], ['conv', 'Converties'], ['arch', 'Archivées'], ['tout', 'Toutes'], ['news', 'Newsletter']];
  const MOL = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const nf2 = new Intl.NumberFormat('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const eur = v => (v == null || isNaN(v)) ? '—' : nf2.format(v).replace(/[  ]/g, ' ') + ' €';
  const nq = v => (v == null || isNaN(v)) ? '' : (Math.round(v) === v ? String(v) : String(v).replace('.', ','));
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const auj = () => { const t = new Date(); return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0'); };
  const dFr = s => /^\d{4}-\d{2}-\d{2}/.test(s || '') ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4) : (s || '—');
  const dCourt = s => /^\d{4}-\d{2}-\d{2}/.test(s || '') ? s.slice(8, 10) + '/' + s.slice(5, 7) : (s || '—');
  const hCourt = s => /\d{2}:\d{2}/.test(s || '') ? s.match(/(\d{2}:\d{2})/)[1] : '';
  const lireNombre = t => { const s = String(t == null ? '' : t).trim().replace(/[\s  €]/g, '').replace(',', '.'); if (s === '') { return null; } const v = parseFloat(s); return isNaN(v) ? undefined : v; };
  const ico = d => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"></path></svg>`;
  const I = { plus: 'M12 5v14M5 12h14', pdf: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M12 18v-6M9 15l3 3 3-3', panier: 'M6 6h15l-1.5 9h-12zM6 6L5 3H2M9 20a1 1 0 1 0 0-.01M18 20a1 1 0 1 0 0-.01', chercher: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-5.2-5.2' };

  const st = {
    shop: null, api: '../api/cockpit', nomShop: '', el: null, onCompte: null,
    liste: null, n: null, lu: null, err: null, charge: false,
    onglet: 'cours', q: '', sel: null,
    mode: null,           // null | 'edit' | 'conv' | 'suppr'
    form: null,           // le brouillon de l'offre (nouvelle ou modifiée)
    conv: null,           // {retrait, employe}
    msg: null,            // {ok, texte}
    occupe: false,
    produits: null, prodErr: null, employes: null, empErr: null,
    plafond: 15, accordsErr: false,   // le plafond de remise du réseau et la lecture des accords (src/offres_plafond.php)
    acc: null,            // {id, msg} : le refus d'une demande d'accord à la main, dit dans « Avant d'envoyer » de cette offre
    seuils: { ko: 1.67, att: 2.5, food: 40 },   // ceux de « Recette & marge », relus avec les produits
    cli: { type: 'particulier', q: '', l: null, err: null, enCours: false },
    nl: null,             // l'hôte de l'écran newsletter, gardé d'un rendu à l'autre (sa saisie ne se perd pas)
    aller: null,          // le dashboard : aller('boite', intention)
    source: null,         // l'e-mail d'où vient l'offre en cours d'écriture {dossier, uid, de}
    ag: null,             // le Spécialiste vente (agVide) : son état, le fil de chaque offre, la saisie de « Modifier »
  };

  /* --- lectures et écritures ------------------------------------------------------------------------------------ */
  const url = (p, prm) => st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString();
  function lire(p, prm) {
    return fetch(url(p, prm), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(r => r.json().catch(() => ({})).then(j => r.ok ? j : Promise.reject(new Error((j && (j.error || j.message)) || ('HTTP ' + r.status)))));
  }
  function ecrire(corps) {
    return fetch(st.api + '/exploitation/offres-client', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(Object.assign({ shop: st.shop }, corps)) })
      .then(r => r.json().catch(() => ({})).then(j => r.ok ? j : Promise.reject(new Error((j && (j.error || j.message)) || ('HTTP ' + r.status)))));
  }
  function charger(frais) {
    st.charge = true; st.err = null; rendre();
    lire('/exploitation/offres-client', frais ? { frais: 1 } : null).then(d => {
      st.liste = d.offres || []; st.n = d.n || null; st.lu = d.lu || null;
      st.plafond = d.plafond != null && !isNaN(+d.plafond) ? +d.plafond : 15; st.accordsErr = (d.erreurs || []).indexOf('accords') >= 0;
      if (st.sel != null && !st.liste.some(o => o.id === st.sel)) { st.sel = null; }
      if (st.sel == null) { const v = visibles(); st.sel = v.length ? v[0].id : null; }
      if (st.onCompte) { st.onCompte(st.n ? st.n.cours : null); }
      // Le Spécialiste vente se lit après la liste : sa lecture des offres est alors celle qu'on vient de faire.
      st.ag.fil = {}; st.ag.filLu = {}; chargerAgent();
    }).catch(e => { st.err = e.message; }).finally(() => { st.charge = false; rendre(); });
  }
  function chargerProduits() {
    if (st.produits || st.prodErr === '…') { return; }
    st.prodErr = '…';
    lire('/exploitation/promos-magasin/produits').then(d => { st.produits = (d.produits || []).filter(p => p.id > 0).sort((a, b) => a.nom.localeCompare(b.nom, 'fr')); st.prodErr = null; if (d.seuils) { st.seuils = d.seuils; } })
      .catch(e => { st.prodErr = e.message; }).finally(rendre);
  }
  function chargerEmployes() {
    if (st.employes || st.empErr === '…') { return; }
    st.empErr = '…';
    lire('/exploitation/offres-client/employes').then(d => { st.employes = d.employes || []; st.empErr = null; })
      .catch(e => { st.empErr = e.message; }).finally(rendre);
  }
  let tCli = null;
  function chercherClients() {
    clearTimeout(tCli);
    const c = st.cli;
    if (c.type !== 'b2b' && c.q.trim().length < 2) { c.l = null; c.err = null; rendre(); return; }
    tCli = setTimeout(() => {
      c.enCours = true; rendre();
      const q = c.q.trim();
      lire('/exploitation/promos-magasin/clients', { type: c.type, q }).then(d => { if (c.q.trim() === q) { c.l = d.clients || []; c.err = null; } })
        .catch(e => { c.err = e.message; }).finally(() => { c.enCours = false; rendre(); });
    }, 300);
  }

  /* --- le Spécialiste vente de Troop ------------------------------------------------------------------------------
   * Il suit les offres en cours derrière le verrou de la boîte mail (reliée, ouverte sur cet appareil) : sans elle, la bande
   * le dit et mène à la boîte.
   *   le poste, son humeur, le mode, les chiffres, le suivi   GET  …/dashboard/boite/offres-suivi?shop=
   *   le fil d'une offre et ce qui attend le magasin          GET  …/dashboard/boite/offres-suivi/fil?shop=&id=
   *   le mode ; envoyer, écarter, « appelé »                  POST …/dashboard/boite/offres-suivi
   * Sobre (§7.13) : pas de badge, la couleur du texte dit à qui est le geste — bordeaux à vous, vert le client accepte, gris
   * prévu. Il ne convertit jamais seul : « Envoyer et convertir en commande » envoie, puis ouvre la conversion, le jour et
   * l'heure de l'offre remplis ; le magasin confirme. */
  const AG = '/dashboard/boite/offres-suivi', AG_FIL = '/dashboard/boite/offres-suivi/fil';
  const agVide = () => ({ d: null, err: null, seq: 0, lu: 0, fil: {}, filLu: {}, edit: null, reg: null, occupe: false, msg: null });
  st.ag = agVide();
  function agRepondre(r) {
    return r.json().catch(() => ({})).then(j => {
      if (r.ok) { return j; }
      const e = new Error((j && j.error) || ('HTTP ' + r.status)); e.status = r.status; e.etat = (j && j.etat) || null; e.corps = j || {};
      return Promise.reject(e);
    });
  }
  const agLire = (p, prm) => fetch(url(p, prm), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(agRepondre);
  const agPoster = corps => fetch(st.api + AG, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify(Object.assign({ shop: st.shop }, corps)) }).then(agRepondre);
  /** La boîte fermée sur cet appareil (401) ou pas reliée (409) : le poste ne se lit plus, la bande le dit. */
  function agPorte(A, e) {
    if (e.status !== 401 && e.status !== 409) { return false; }
    A.d = null; A.err = { status: e.status, etat: e.etat, texte: e.message }; A.edit = null; A.reg = null;
    return true;
  }
  function chargerAgent() {
    const A = st.ag, n = ++A.seq;
    agLire(AG).then(d => { if (n === A.seq) { A.d = d; A.err = null; } })
      .catch(e => { if (n === A.seq && !agPorte(A, e)) { A.d = null; A.err = { status: e.status || 0, etat: e.etat, texte: e.message }; } })
      .finally(() => { A.lu = Date.now(); if (A === st.ag && n === A.seq) { rendre(); } });
  }
  function chargerFil(id) {
    const A = st.ag;
    if (!A.d || A.filLu[id]) { return; }
    A.filLu[id] = true;
    agLire(AG_FIL, { id }).then(d => { A.fil[id] = d; })
      .catch(e => { if (!agPorte(A, e)) { A.fil[id] = { erreur: e.message }; } })
      .finally(() => { if (A === st.ag) { rendre(); } });
  }
  /** Un geste sur ce qui attend (envoyer, écarter, appelé) : le fil de l'offre revient avec la réponse, les chiffres sont relus. */
  function agGeste(o, corps, texteOk, apres) {
    const A = st.ag;
    A.occupe = true; A.msg = null; rendre();
    agPoster(corps).then(r => {
      if (r.fil) { A.fil[o.id] = r.fil; }
      A.edit = null; A.msg = { ok: true, texte: texteOk };
      if (apres) { apres(r); }
    }).catch(e => {
      if (agPorte(A, e)) { return; }
      if (e.corps && e.corps.fil) { A.fil[o.id] = e.corps.fil; }
      A.msg = { ok: false, texte: e.message };
    }).finally(() => { A.occupe = false; rendre(); if (A.d) { chargerAgent(); } });
  }
  function agMode(m) {
    const A = st.ag;
    if (!A.d || +m === A.d.mode) { A.reg = null; return rendre(); }
    A.occupe = true; A.msg = null; rendre();
    agPoster({ mode: +m }).then(r => { A.d = r; A.fil = {}; A.filLu = {}; A.reg = null; A.edit = null; })
      .catch(e => { if (!agPorte(A, e)) { A.msg = { ok: false, texte: e.message, bande: true }; } })
      .finally(() => { A.occupe = false; rendre(); });
  }

  const AG_TON = { ac: 'of-ag-ac', ok: 'of-ag-ok', gr: 'of-ag-gr' };
  const AG_HUMEUR = ['', 'très content', 'content', 'neutre', 'pas content', 'pas content du tout'];
  const AG_CANAL = { email: 'e-mail', sms: 'SMS' };
  const AG_ETAPE = { envoi: 'l’offre', relance1: 'première relance', relance2: 'seconde relance', appeler: 'l’appel', reponse: 'la réponse' };
  const AG_MODES = ['Il ne prépare rien et n’envoie rien. Ce qui attend encore reste à valider ici.',
    'Il prépare l’envoi de chaque nouvelle offre, ses relances et vos réponses : rien ne part sans « Envoyer ».',
    'Comme « Prépare », mais les deux relances partent seules, aux heures dites. L’envoi de l’offre et vos réponses attendent toujours « Envoyer ».'];
  const deux = n => String(n).padStart(2, '0');
  /* Les heures sont celles du magasin, telles que le serveur les écrit (« 2026-12-04T08:12:00+01:00 ») : lues dans le texte,
   * pas dans le fuseau du navigateur ; le temps absolu (Date) ne sert qu'à ranger le fil et à dater l'horloge. */
  const agDate = iso => { const t = iso ? new Date(iso) : null; return t && !isNaN(t) ? t : null; };
  const agIso = iso => /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso || '');
  const agQuand = iso => { const m = agIso(iso); return m ? m[3] + '/' + m[2] + ' ' + m[4] + ':' + m[5] : ''; };
  const agJour = iso => { const m = agIso(iso); return m ? ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'][new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])).getUTCDay()] + ' ' + m[3] + '/' + m[2] : ''; };
  const agCite = (t, n) => { t = String(t || '').replace(/\s+/g, ' ').trim(); return t.length > n ? t.slice(0, n - 1) + '…' : t; };
  /** La hauteur d'un champ « Modifier » : le texte entier, coupé à la largeur de la colonne (≈ 48 signes), 18 lignes au plus. */
  const agLignes = (t, min) => Math.min(18, Math.max(min, String(t || '').split('\n').reduce((n, l) => n + Math.max(1, Math.ceil(l.length / 48)), 0) + 1));
  const agHeure = h => { const m = /^(\d{2}):(\d{2})/.exec(h || ''); return m ? (+m[1]) + ' h' + (m[2] !== '00' ? ' ' + m[2] : '') : h; };
  /** Le départ de la conversion : le jour de l'événement et son heure (sinon aujourd'hui, 10:00). */
  const convDepart = o => (/^\d{4}-\d{2}-\d{2}$/.test(o.jour) ? o.jour : auj()) + 'T' + (/^\d{2}:\d{2}/.test(o.heure || '') ? o.heure.slice(0, 5) : '10:00');
  const agPortrait = (d, cls) => d.portrait ? `<img class="${cls}" src="${esc(d.portrait)}" alt="Le Spécialiste vente, ${AG_HUMEUR[d.humeur] || 'neutre'}" title="Son humeur suit la conversion des offres qu’il a suivies sur 30 jours">` : `<span class="${cls}"></span>`;

  /** La bande du poste, sous le résumé : le portrait à son humeur, ce qu'il fait, les chiffres, le mode et ses Réglages. */
  function agBande() {
    const A = st.ag;
    if (!A.d && !A.err) { return ''; }
    if (!A.d) {
      const e = A.err, porte = e.etat === 'non_reliee' ? 'relier' : (e.status === 401 ? 'ouvrir' : null);
      return `<section class="of-ag of-ag--porte" aria-label="Spécialiste vente"><div class="of-ag-n"><span class="of-eyebrow">Troop · Spécialiste vente</span>${porte === 'relier'
        ? 'Il envoie vos offres, les relance et prépare vos réponses depuis la boîte mail du magasin : elle n’est pas encore reliée.'
        : porte === 'ouvrir' ? 'Il travaille dans la boîte mail du magasin : ouvrez-la sur cet appareil pour voir ce qu’il a fait et ce qui vous attend.'
          : 'Son suivi ne se lit pas : ' + esc(e.texte)}</div>${porte && st.aller ? `<button type="button" class="db-btn" data-ofagboite="0">${porte === 'relier' ? 'Relier la boîte' : 'Ouvrir la boîte'}</button>` : ''}</section>`;
    }
    const d = A.d, c = d.chiffres || {}, on = d.mode > 0;
    const modes = Object.entries(d.modes || {}).map(([k, l]) => `<option value="${k}"${+k === d.mode ? ' selected' : ''}>${esc(l)}</option>`).join('');
    const sous = on ? ['e-mail du magasin' + (d.sms ? ' et SMS' : ''), d.sms ? '' : 'pas de SMS : aucun fournisseur au cockpit', d.ia ? '' : 'sans IA : une réponse est signalée, pas préparée'].filter(Boolean).join(' · ')
      : 'éteint : il ne prépare rien et n’envoie rien';
    const h = agDate(d.horloge), arretee = on && (!h || Date.now() - h.getTime() > 30 * 60000);
    const chif = on || c.aValider || c.aAppeler ? `<table class="of-ag-chif"><thead><tr><th>À valider</th><th>Relances prévues</th><th>À appeler</th><th>Converties · 30 j</th></tr></thead>
        <tbody><tr><td${c.aValider ? ' class="of-ag-ac"' : ''}>${c.aValider || 0}</td><td>${c.relances || 0}</td><td${c.aAppeler ? ' class="of-ag-ac"' : ''}>${c.aAppeler || 0}</td>
        <td title="Les offres à qui il a écrit ces 30 jours, et celles qui sont devenues des commandes${c.converties ? ' (' + eur(c.convertiesTotal) + ')' : ''}">${c.converties || 0} <small>sur ${c.suivies || 0}</small></td></tr></tbody></table>`
      : `<p class="of-ag-off">Choisissez « ${esc((d.modes || {})[1] || 'Prépare, vous validez')} » : il prépare l’envoi de chaque nouvelle offre, ses relances et vos réponses ; rien ne part sans vous.</p>`;
    return `<section class="of-ag" aria-label="Spécialiste vente">${agPortrait(d, 'of-ag-p')}
      <div class="of-ag-n"><span class="of-eyebrow">Troop · ${esc(d.poste || 'Spécialiste vente')}</span>Il envoie, relance et prépare vos réponses<small>${esc(sous)}</small></div>
      ${chif}
      <div class="of-ag-mode"><select id="of-ag-mode" aria-label="Mode du Spécialiste vente"${A.occupe ? ' disabled' : ''}>${modes}</select><button type="button" class="of-lien" data-ofagreg="1">Réglages</button></div>
      ${arretee ? `<p class="of-ag-alerte">L’horloge de la boîte ne tourne pas${h ? ' depuis le ' + agQuand(d.horloge) : ''} : les relances ne partent pas seules et les réponses des clients ne se lisent pas. Ce que vous validez part quand même.</p>` : ''}
      ${A.msg && A.msg.bande ? `<p class="of-ag-alerte">${esc(A.msg.texte)}</p>` : ''}</section>`;
  }

  /** La colonne Suivi d'une offre (le texte en couleur, le sous-texte en gris). */
  const agVoitSuivi = () => !!(st.ag.d && (st.ag.d.mode > 0 || Object.keys(st.ag.d.suivi || {}).length));
  function agSuivi(o) {
    const s = st.ag.d && st.ag.d.suivi ? st.ag.d.suivi[o.id] : null;
    return `<td class="c-sv">${s ? `<span class="${AG_TON[s.ton] || ''}">${esc(s.texte)}</span>${s.sous ? `<small>${esc(s.sous)}</small>` : ''}` : '<span class="of-ag-gr">—</span>'}</td>`;
  }

  /** Le fil : ce qui est parti, ce que le client a répondu, ce qui est prévu ou annulé ; ensuite, ce qui vient. */
  function agEvenements(F) {
    const E = [], ligne = (t, canal, html, ton) => E.push({ t: agDate(t) ? agDate(t).getTime() : 0, quand: agQuand(t), canal, html, ton: ton || '' });
    (F.fil || []).forEach(p => {
      const canal = AG_CANAL[p.canal] || '';
      if (p.etape === 'reponse') {
        if (p.recu) { ligne(p.recu, 'réponse', (p.nom ? esc(p.nom) + ' : ' : '') + (p.resume ? '« ' + esc(agCite(p.resume, 170)) + ' »' : 'le client a répondu'), p.accepte ? 'ok' : ''); }
        if (p.etat === 'envoye') { ligne(p.fait, canal, 'votre réponse envoyée' + (p.texte ? ' : « ' + esc(agCite(p.texte, 90)) + ' »' : '')); }
        if (p.etat === 'annule') { ligne(p.recu || p.cree, '', p.raison === 'écarté par le magasin' ? 'vous y répondez vous-même' : 'réponse préparée annulée' + (p.raison ? ' : ' + esc(p.raison) : ''), 'gr'); }
        return;
      }
      if (p.etat === 'envoye') {
        ligne(p.fait, canal, p.etape === 'envoi' ? (p.canal === 'email' ? 'offre envoyée avec le PDF' : '« ' + esc(agCite(p.texte, 120)) + ' »')
          : AG_ETAPE[p.etape] + (p.canal === 'sms' ? ' : « ' + esc(agCite(p.texte, 100)) + ' »' : ', le PDF joint'));
      } else if (p.etat === 'fait') { ligne(p.fait, 'appel', 'client appelé'); }
      else if (p.etat === 'prevu') { ligne(p.prevu, canal, AG_ETAPE[p.etape] + ' prévue ' + agJour(p.prevu) + ' : elle part seule', 'gr'); }
      else if (p.etat === 'envoi') { ligne(p.cree, canal, AG_ETAPE[p.etape] + ' : envoi en cours', 'gr'); }
      else if (p.etat === 'annule') { ligne(p.prevu || p.cree, canal, (p.etape === 'envoi' ? 'envoi de l’offre' : AG_ETAPE[p.etape]) + ' annulé' + (p.etape === 'relance1' || p.etape === 'relance2' ? 'e' : '') + (p.raison ? ' : ' + esc(p.raison) : ''), 'gr'); }
    });
    E.sort((a, b) => a.t - b.t);
    if (F.prochain) {
      const k = F.prochain.etape, seul = F.mode >= 2 && k !== 'appeler';
      E.push({ quand: agJour(F.prochain.le), canal: '', ton: 'gr', html: k === 'appeler' ? 'ensuite : il vous demandera d’appeler le client'
        : 'ensuite : ' + AG_ETAPE[k] + (seul ? ', elle partira seule' : ', préparée pour vous') });
    }
    if (F.ecartee) { E.push({ quand: '', canal: '', ton: 'gr', html: 'suivi arrêté par le magasin' }); }
    return E;
  }

  /** Ce qui attend le magasin, en blocs : l'envoi de l'offre (e-mail et SMS ensemble), une relance, une réponse, un appel. */
  function agBlocs(F) {
    const B = [], par = {};
    (F.attend || []).forEach(p => {
      const cle = p.etape === 'reponse' || p.etape === 'appeler' ? p.etape + ':' + p.id : p.etape;
      if (!par[cle]) { par[cle] = { cle, etape: p.etape, pas: [] }; B.push(par[cle]); }
      par[cle].pas.push(p);
    });
    // Celle où le client accepte d'abord, puis les autres réponses, puis l'envoi, les relances, l'appel.
    const rang = b => b.etape === 'reponse' ? (b.pas[0].accepte ? 0 : 1) : { envoi: 2, relance1: 3, relance2: 3, appeler: 4 }[b.etape];
    return B.sort((a, b) => rang(a) - rang(b));
  }
  function agBloc(o, b, prim) {
    const A = st.ag, ed = A.edit && A.edit.cle === b.cle ? A.edit : null, dis = A.occupe ? ' disabled' : '';
    const p0 = b.pas[0], echec = b.pas.some(p => p.etat === 'echec'), canaux = b.pas.map(p => AG_CANAL[p.canal] || '').filter(Boolean).join(' et ');
    const texteDe = p => ed && ed.textes[p.id] ? ed.textes[p.id].texte : p.texte;
    const aCompleter = b.pas.some(p => /\[à compléter/i.test(texteDe(p) || ''));
    const P = (cls, attr, txt) => `<button type="button" class="db-btn${cls}" ${attr}${dis}>${txt}</button>`;
    const pr = prim ? ' prim' : '';
    let titre, corps = '', boutons = '', note = '';
    if (b.etape === 'appeler') {
      titre = 'À appeler';
      corps = `<p class="of-ag-txt">${esc(p0.texte)}</p>`;
      boutons = P(pr, `data-ofagappele="${b.cle}"`, 'Appelé') + P('', `data-ofagecarter="${b.cle}" title="Le suivi de cette offre s’arrête : vous vous en chargez."`, 'Ne plus suivre');
    } else {
      const reponse = b.etape === 'reponse', vide = reponse && !p0.texte;
      titre = echec ? 'Pas parti · ' + canaux : reponse ? (vide ? 'Le client a répondu' : 'Réponse prête · ' + canaux) : b.etape === 'envoi' ? 'L’offre est prête à partir · ' + canaux : AG_ETAPE[b.etape][0].toUpperCase() + AG_ETAPE[b.etape].slice(1) + ' prête · ' + canaux;
      corps = b.pas.map(p => {
        const t = ed && ed.textes[p.id] ? ed.textes[p.id] : { objet: p.objet, texte: p.texte };
        const qui = `<span class="of-ag-a">${p.canal === 'sms' ? 'SMS au ' : 'à '}${esc(p.a)}${p.etat === 'echec' && p.raison ? ` · <span class="of-ag-ac">${esc(p.raison)}</span>` : ''}</span>`;
        if (ed) {
          return `<div class="of-ag-ed">${qui}${p.canal === 'email' ? `<input class="of-in" id="of-ag-o-${p.id}" data-ofagobj="${p.id}" value="${esc(t.objet)}" aria-label="Objet">` : ''}
            <textarea class="of-in" id="of-ag-t-${p.id}" data-ofagtxt="${p.id}" rows="${agLignes(t.texte, p.canal === 'sms' ? 3 : 5)}" aria-label="Message"${p.canal === 'sms' ? ' maxlength="306"' : ''}>${esc(t.texte)}</textarea></div>`;
        }
        return vide ? '' : `<div class="of-ag-msg">${qui}${p.canal === 'email' && t.objet ? `<span class="of-ag-obj">${esc(t.objet)}</span>` : ''}<pre>${esc(t.texte)}</pre></div>`;
      }).join('');
      if (reponse && p0.garde) { note += `<p class="of-ag-garde">À vérifier avant d’envoyer : le client ${esc(p0.garde)}.</p>`; }
      if (aCompleter) { note += `<p class="of-ag-garde">Un « [à compléter …] » reste dans le message${ed ? '' : ' : « Modifier » pour l’écrire'}.</p>`; }
      const ids = b.cle, bloque = aCompleter && !ed ? ' disabled title="Complétez d’abord le message : « Modifier »."' : '';
      const boite = reponse && p0.mail && st.aller ? `<button type="button" class="of-lien" data-ofagboite="${p0.id}">Ouvrir l’e-mail dans la boîte</button>` : '';
      if (vide) {
        boutons = (boite ? `<button type="button" class="db-btn${pr}" data-ofagboite="${p0.id}"${dis}>Répondre dans la boîte</button>` : '') + P('', `data-ofagecarter="${ids}"`, 'C’est fait');
        note += '<p>L’IA n’a pas préparé de réponse : répondez depuis la boîte mail.</p>';
      } else if (ed) {
        boutons = (reponse && p0.accepte && o.etat === 'cours' ? `<button type="button" class="db-btn${pr}" data-ofagenvoyer="${ids}" data-conv="1"${dis}${bloque}>Envoyer et convertir en commande</button>` + P('', `data-ofagenvoyer="${ids}"${bloque}`, 'Envoyer seulement')
          : `<button type="button" class="db-btn${pr}" data-ofagenvoyer="${ids}"${dis}${bloque}>Envoyer</button>`) + P('', 'data-ofagedx="1"', 'Annuler');
      } else if (reponse && p0.accepte && o.etat === 'cours') {
        boutons = `<button type="button" class="db-btn${pr}" data-ofagenvoyer="${ids}" data-conv="1"${dis}${bloque}>Envoyer et convertir en commande</button>` + P('', `data-ofagenvoyer="${ids}"${bloque}`, 'Envoyer seulement') + P('', `data-ofagmod="${ids}"`, 'Modifier');
        note += '<p>Il ne convertit jamais seul : le jour et l’heure de l’offre sont remplis, vous confirmez.</p>';
      } else {
        boutons = `<button type="button" class="db-btn${pr}" data-ofagenvoyer="${ids}"${dis}${bloque}>${echec ? 'Réessayer' : 'Envoyer'}</button>` + P('', `data-ofagmod="${ids}"`, 'Modifier')
          + (reponse ? '' : P('', `data-ofagecarter="${ids}" title="Le suivi de cette offre s’arrête : vous vous en chargez."`, 'Ne plus suivre'));
      }
      if (reponse && !vide && !ed) { boutons += `<button type="button" class="of-lien" data-ofagecarter="${ids}" title="La réponse préparée est écartée ; l’offre reste suivie.">Je réponds moi-même</button>` + boite; }
    }
    return `<div class="of-ag-rep${b.pas.some(p => p.accepte) ? ' of-ag-rep--ok' : ''}" data-ofagbloc="${b.cle}"><h3>${esc(titre)}</h3>${corps}<div class="of-actions">${boutons}</div>${note}</div>`;
  }
  /** Le suivi d'une offre dans le détail : le fil, puis ce qui attend le magasin. */
  function agDetail(o) {
    const A = st.ag;
    if (!A.d) { return ''; }
    chargerFil(o.id);
    const F = A.fil[o.id];
    if (!F) { return A.d.mode > 0 ? '<section class="of-ag-suivi"><p class="of-mu">Lecture du suivi…</p></section>' : ''; }
    if (F.erreur) { return `<section class="of-ag-suivi"><p class="of-ko">Le suivi de cette offre ne se lit pas : ${esc(F.erreur)}</p></section>`; }
    const E = agEvenements(F), blocs = agBlocs(F);
    let vide = '';
    if (!E.length && !blocs.length) {
      if (A.d.mode === 0 || o.etat !== 'cours') { return ''; }
      vide = `<p class="of-mu">${!o.client || (!o.client.email && !o.client.tel) ? 'Ni e-mail ni téléphone sur le client : il ne peut pas suivre cette offre.' : 'Rien de prévu pour cette offre.'}</p>`;
    }
    const msg = A.msg && !A.msg.bande ? `<div class="${A.msg.ok ? 'of-ok' : 'db-err'} of-ag-m">${esc(A.msg.texte)}</div>` : '';
    return `<section class="of-ag-suivi" id="of-ag-suivi"><div class="of-ag-tete">${agPortrait(A.d, 'of-ag-pp')}<span class="of-eyebrow">Suivi du ${esc(A.d.poste || 'Spécialiste vente')}</span></div>
      ${E.length ? `<table class="of-ag-fil"><tbody>${E.map(e => `<tr><td${e.ton ? ` class="${AG_TON[e.ton]}"` : ''}>${e.quand}</td><td${e.ton ? ` class="${AG_TON[e.ton]}"` : ''}>${esc(e.canal)}</td><td${e.ton === 'gr' ? ' class="of-ag-gr"' : ''}>${e.html}</td></tr>`).join('')}</tbody></table>` : ''}
      ${vide}${msg}${blocs.map((b, i) => agBloc(o, b, i === 0)).join('')}</section>`;
  }

  /** Les Réglages : le mode, les cinq moments, les garde-fous. */
  function agReglages() {
    const A = st.ag, d = A.d, R = A.reg;
    if (!d || !R) { return ''; }
    const g = d.regles || {}, hh = g.heures || ['09:00', '19:00'];
    const seul = s => s === 'valider' ? '<td class="of-ag-ac">vous validez</td>' : s === 'relance' ? '<td class="of-ag-ok">oui*</td>' : '<td class="of-ag-gr">—</td>';
    return `<div class="confirm of-ag-fen" data-ofagfond="1"><div class="confirm__box card" role="dialog" aria-modal="true" aria-label="Réglages du Spécialiste vente">
      <div class="of-ag-tete">${agPortrait(d, 'of-ag-pr')}<div><span class="of-eyebrow">Troop · ${esc(d.poste || 'Spécialiste vente')}</span><h3>Ce qu’il fait dans vos offres</h3></div></div>
      <div class="of-ag-modes" role="radiogroup" aria-label="Mode">${Object.entries(d.modes || {}).map(([k, l]) => `<label><input type="radio" name="of-ag-m" value="${k}" data-ofagm="${k}"${+k === R.mode ? ' checked' : ''}> ${esc(l)}</label>`).join('')}</div>
      <p class="of-ag-mdesc">${esc(AG_MODES[R.mode] || '')}</p>
      <table class="of-ag-regt"><thead><tr><th>Quand</th><th>Ce qu’il fait</th><th>Par</th><th>Seul ?</th></tr></thead><tbody>
        ${(d.moments || []).map(m => `<tr><td>${esc(m.quand)}</td><td>${esc(m.quoi)}</td><td>${esc(m.par)}</td>${seul(m.seul)}</tr>`).join('')}</tbody></table>
      <p class="of-ag-pied">* en mode « ${esc((d.modes || {})[2] || 'Relance seul')} ». Jamais seul : un prix, une remise, un produit, une conversion. Envois de ${agHeure(hh[0])} à ${agHeure(hh[1])}, pas le dimanche,
        plus rien à ${g.margeEvenement != null ? g.margeEvenement : 2} jours de l’événement ; il s’arrête dès que le client répond. Les e-mails partent de la boîte du magasin, les SMS au nom du magasin.${d.sms ? '' : ' Pas de fournisseur SMS au cockpit : l’e-mail remplace le SMS.'}${d.ia ? '' : ' Sans IA, une réponse du client est signalée, sans réponse préparée.'}</p>
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-ofagregx="1">Annuler</button><button type="button" class="btn btn--primary" data-ofagregok="1"${A.occupe ? ' disabled' : ''}>Enregistrer</button></div></div></div>`;
  }

  /* --- ce qui se voit ------------------------------------------------------------------------------------------- */
  const offre = id => (st.liste || []).find(o => o.id === id) || null;
  function visibles() {
    const q = st.q.trim().toLowerCase();
    return (st.liste || []).filter(o => (st.onglet === 'tout' || o.etat === st.onglet) && (!q
      || [String(o.id), o.nom, o.description, o.client ? o.client.nom : '', ...(o.lignes || []).map(l => l.nom)].join(' ').toLowerCase().includes(q)));
  }
  const lieu = o => o.retrait ? 'retrait en magasin' : 'livraison' + (o.livraison && (o.livraison.cp || o.livraison.ville) ? ' · ' + [o.livraison.cp, o.livraison.ville].filter(Boolean).join(' ') : '');
  const etat = o => `<span class="of-etat ${o.etat}">${ETATS[o.etat] || o.etat}</span>`;

  /**
   * Le résumé (26/11/2026, DESIGN_SYSTEM.md §7.13, la forme de .chr et .pco-res recopiée sous le préfixe) : il remplace les
   * quatre tuiles. Ligne 1 : le montant des offres en cours (la valeur clé, 700 : le seul gras), ce qu'il mesure ; les
   * converties et le taux de conversion. Ligne 2 : « À corriger », ce qui demande un geste à partir d'aujourd'hui, avec ce que
   * l'écran sait déjà : une offre en cours dont l'événement est passé (à convertir ou à archiver), le prochain événement d'une
   * offre encore en cours (l'ancienne tuile « Prochain événement »), une offre en cours sans client ou sans produit (TF Buddy
   * n'en rend pas le PDF). Chaque bouton ouvre l'offre — le geste du clic sur sa ligne — et l'encadre un instant.
   */
  function kpis() {
    const L = st.liste || [];
    const som = e => L.filter(o => o.etat === e).reduce((t, o) => t + (o.total || 0), 0);
    const nb = e => L.filter(o => o.etat === e).length;
    const faites = nb('conv') + nb('cours') + nb('arch');
    const datee = o => o.etat === 'cours' && /^\d{4}-\d{2}-\d{2}$/.test(o.jour);
    const prochain = L.filter(o => datee(o) && o.jour >= auj()).sort((a, b) => a.jour.localeCompare(b.jour))[0];
    const A = [], b = (o, sig, txt, titre) => A.push(`<button type="button" class="btn btn--sm of-res-b" data-ofac="${o.id}" title="${esc(titre)}"><i class="of-pt of-pt--${sig}" aria-hidden="true"></i><span class="of-res-j">n° ${o.id}</span>${txt}</button>`);
    L.filter(o => datee(o) && o.jour < auj()).sort((x, y) => x.jour.localeCompare(y.jour))
      .forEach(o => b(o, 'stop', `événement passé le ${dCourt(o.jour)} : à convertir ou à archiver`, 'Ouvrir l’offre : « Convertir en commande » ou « Archiver »'));
    if (prochain) { b(prochain, 'prize', `${esc(prochain.nom)} : événement le ${dCourt(prochain.jour)}, à convertir en commande`, 'Le prochain événement d’une offre en cours : ouvrir l’offre'); }
    L.filter(o => o.etat === 'cours' && (!o.client || !(o.lignes || []).length))
      .forEach(o => b(o, 'prize', !o.client ? 'pas de client : pas de PDF' : 'pas de produit : pas de PDF', 'Ouvrir l’offre : « Modifier »'));
    // L'accord du siège (12/12/2026) : une offre qui l'attend, qu'il a refusé, ou au-dessus du plafond sans accord qui la
    // couvre ne part pas. « Ne couvre plus » seulement s'il a accordé moins ; jamais demandé (une offre faite au-dessus du
    // plafond dans TF Buddy) : à demander.
    const aCorriger = a => a.etat === 'attente' ? 'attend l’accord du siège' : a.etat === 'refuse' ? 'accord du siège refusé' + NB + ': baissez la remise ou demandez de nouveau'
      : a.accord && a.accord.etat === 'accorde' ? 'l’accord du siège ne couvre plus la remise' + NB + ': à redemander' : 'remise au-dessus du plafond' + NB + ': accord du siège à demander';
    L.filter(o => o.etat === 'cours' && o.accord && (o.accord.etat === 'attente' || o.accord.etat === 'refuse' || (o.accord.etat === 'a_demander' && o.accord.bloquee)))
      .forEach(o => b(o, o.accord.etat === 'attente' ? 'prize' : 'stop', aCorriger(o.accord), 'Ouvrir l’offre' + NB + ': « Demander l’accord du siège » ou « Modifier »'));
    const l2 = A.length ? `<div class="of-res-l2" role="region" aria-label="À corriger"><span class="of-res-t">À corriger</span><span class="of-res-l">${A.join('')}</span></div>`
      : `<div class="of-res-l2"><p class="of-res-ok">${nb('cours') ? 'Rien à corriger : aucune offre en cours n’attend un geste.' : 'Rien à corriger : aucune offre en cours.'}</p></div>`;
    return `<section class="of-res" aria-label="Résumé des offres"><div class="of-res-l1">
        <div class="of-res-v"><span class="of-res-kv">${eur(som('cours'))}</span></div>
        <div class="of-res-q">${nb('cours')} offre${nb('cours') > 1 ? 's' : ''} en cours<span>envoyées ou à envoyer, dans TF Buddy</span></div>
        <div class="of-res-c of-res-sep">${nb('conv')} converti${nb('conv') > 1 ? 'es' : 'e'} en commande · ${eur(som('conv'))}<span>taux de conversion ${faites ? Math.round(100 * nb('conv') / faites) + ' %' : '—'} : ${nb('conv')} sur ${faites} offre${faites > 1 ? 's' : ''}</span></div></div>${l2}</section>`;
  }

  function liste() {
    const v = visibles(), sv = agVoitSuivi();
    const lignes = v.map(o => `<tr data-ofsel="${o.id}"${o.id === st.sel ? ' class="on"' : ''}><td class="n">${o.id}</td>
        <td>${esc(o.nom || 'Offre sans nom')}<small>${o.client ? esc(o.client.nom) + (o.client.b2b ? ' · B2B' : '') : 'sans client'}${o.cree ? ' · créée le ' + dCourt(o.cree) : ''}</small></td>
        <td class="c-ev">${o.jour ? dCourt(o.jour) : '—'}<small>${esc(lieu(o))}</small></td>${sv ? agSuivi(o) : ''}<td class="n">${eur(o.total)}</td><td>${etat(o)}</td></tr>`).join('');
    return `<div class="of-g" id="of-liste"><div class="of-outils"><label class="of-q">${ico(I.chercher)}<input id="of-q" type="search" placeholder="Chercher une offre, un client, un produit…" value="${esc(st.q)}"></label></div>
      <table class="of-t"><thead><tr><th>N°</th><th>Offre · client</th><th class="c-ev">Événement</th>${sv ? '<th class="c-sv">Suivi</th>' : ''}<th class="n">Total TTC</th><th>État</th></tr></thead><tbody>
      ${lignes || `<tr><td colspan="${sv ? 6 : 5}" class="of-vide">${st.q ? 'Aucune offre ne répond à cette recherche.' : 'Aucune offre ' + ({ cours: 'en cours', conv: 'convertie', arch: 'archivée', tout: '' }[st.onglet]) + '.'}</td></tr>`}
      </tbody></table><div class="of-pied">${(st.liste || []).length} offre${(st.liste || []).length > 1 ? 's' : ''} dans TF Buddy${st.lu ? ' · lues à ' + st.lu : ''} · <button type="button" class="of-lien" data-ofrelire="1">relire</button></div></div>`;
  }

  /* --- le plafond de remise et « Avant d'envoyer » (12/12/2026, src/offres_plafond.php) -----------------------------------
   * Une remise de ligne au-dessus du plafond du réseau demande l'accord du siège : le serveur envoie la demande tout seul à la
   * création ou à la modification, et refuse alors le PDF, l'envoi et l'e-mail (409) tant que l'accord manque. L'écran le dit
   * avant : le pourcentage d'une ligne se calcule comme le serveur (oplRemisePct), et « Avant d'envoyer » dit ce qui reste à
   * faire (client, coûts, remise, marge). Seule la remise bloque ; le reste informe. */
  const NB = ' ';
  const pctT = v => String(Math.round(v * 100) / 100).replace('.', ',') + NB + '%';
  const pct1 = v => String(Math.round(v * 10) / 10).replace('.', ',') + NB + '%';
  const depasse = pct => pct != null && pct > st.plafond + 0.005;
  /** La remise d'une ligne du formulaire, en pour cent (la règle du serveur) ; null sans quantité ou sans prix : elle ne bloque jamais. */
  function remisePct(l) {
    const q = lireNombre(l.qte), pu = lireNombre(l.pu);
    if (!(q > 0) || !(pu > 0)) { return null; }
    const v = lireNombre(l.remiseValeur), t = totalLigne(l);
    if (l.remiseType === 1 && v != null && v !== undefined) { return Math.round(Math.min(100, Math.max(0, v)) * 100) / 100; }
    return t ? Math.round(Math.min(100, Math.max(0, t.rm / (q * pu) * 100)) * 100) / 100 : null;
  }
  /** Le refus du serveur (409), dit d'avance : le même texte que lui. */
  function raisonAccord(o) {
    const a = o.accord;
    if (!a || !a.bloquee) { return ''; }
    const chiffres = '(remise de ' + pctT(a.pct) + ', plafond ' + pctT(st.plafond) + ')';
    if (a.etat === 'a_demander') { return 'La remise dépasse le plafond ' + chiffres + NB + ': demandez l’accord du siège.'; }
    return a.etat === 'refuse' ? 'L’accord du siège a été refusé ' + chiffres + NB + ': baissez la remise ou demandez de nouveau.' : 'L’offre attend l’accord du siège ' + chiffres + '.';
  }
  /** Le client est-il complet pour une offre ? B2B : TVA et adresse ; particulier : e-mail ou téléphone. */
  function avClient(c) {
    if (!c) { return { sig: 'prize', ton: 'att', l: 'Pas de client', d: 'TF Buddy ne rend pas de PDF sans client' }; }
    const adr = [c.rue, [c.cp, c.ville].filter(Boolean).join(' ')].filter(Boolean).join(', ');
    if (c.b2b) {
      const m = [!c.tva ? 'la TVA' : '', !adr ? 'l’adresse' : ''].filter(Boolean);
      return m.length ? { sig: 'prize', ton: 'att', l: 'Client incomplet', d: 'il manque ' + m.join(' et ') }
        : { sig: 'green', ton: 'ok', l: 'Client complet', d: 'TVA ' + c.tva + ' · ' + adr };
    }
    const j = c.email || c.tel || c.contact;
    return j ? { sig: 'green', ton: 'ok', l: 'Client complet', d: c.email || c.tel || 'contact renseigné' }
      : { sig: 'prize', ton: 'att', l: 'Client incomplet', d: 'ni e-mail ni téléphone' };
  }
  function avLigne(sig, ton, l, d, extra) {
    return `<li><i class="of-pt of-pt--${sig}" aria-hidden="true"></i><span class="of-av-l ${ton}${extra && extra.cls ? ' ' + extra.cls : ''}">${l}</span><span class="of-mu">${d}</span>${extra && extra.bouton ? extra.bouton : ''}</li>`;
  }
  /** Les coûts et la marge de l'offre, face à l'objectif du réseau (st.seuils.food, 40 %). */
  function avMarge(M) {
    if (!st.produits) { return avLigne('prize', 'mu', 'Coûts', st.prodErr && st.prodErr !== '…' ? 'ne se lisent pas' + NB + ': ' + esc(st.prodErr) : 'lecture du catalogue…'); }
    if (!M || !M.n) { return ''; }
    const food = st.seuils.food, r = [];
    r.push(M.nOk === M.n ? avLigne('green', 'ok', 'Chaque produit a son coût', `la marge se calcule sur les ${M.n} ligne${M.n > 1 ? 's' : ''}`)
      : avLigne('prize', 'att', `${M.n - M.nOk} produit${M.n - M.nOk > 1 ? 's' : ''} sans coût`, 'hors du calcul de la marge'));
    if (M.nOk && M.pct != null) {
      const bon = M.pct >= food;
      r.push(avLigne(bon ? 'green' : 'prize', bon ? 'ok' : 'att', 'Marge de l’offre ' + pct1(M.pct), (bon ? 'dans' : 'sous') + ' l’objectif de ' + pctT(food) + ' du réseau'));
    }
    return r.join('');
  }
  const avCadre = (lignes, note) => `<div class="of-avant" aria-label="Avant d’envoyer"><div class="of-eyebrow">Avant d’envoyer</div><ul>${lignes}</ul>${note || ''}</div>`;
  /** Le formulaire : la remise face au plafond (la demande part toute seule à l'enregistrement), les coûts, la marge. */
  function avantForm(f, ms) {
    const pcts = f.lignes.map(l => (remiseHors(l) ? null : remisePct(l)));
    const sur = f.lignes.map((l, i) => ({ l, p: pcts[i] })).filter(x => depasse(x.p)).sort((a, b) => b.p - a.p);
    const max = Math.max(0, ...pcts.filter(p => p != null));
    const bouton = f.id == null ? 'Créer l’offre' : 'Enregistrer l’offre';
    const rem = sur.length
      ? avLigne('prize', 'att', 'Remise de ' + pctT(sur[0].p) + ' sur ' + esc(sur[0].l.nom || 'une ligne') + (sur.length > 1 ? ' et ' + (sur.length - 1) + ' autre' + (sur.length > 2 ? 's' : '') : ''),
        'au-dessus du plafond de ' + pctT(st.plafond) + ' du réseau' + NB + ': la demande d’accord part avec « ' + bouton + ' »')
      : f.lignes.length ? avLigne('green', 'ok', 'Remises dans le plafond', (max > 0 ? 'la plus forte' + NB + ': ' + pctT(max) + ' · ' : '') + 'plafond de ' + pctT(st.plafond) + ' du réseau') : '';
    const M = f.lignes.some(l => l.idProduit) ? margeOffre(ms.filter((m, i) => f.lignes[i].idProduit)) : null;
    const c = avClient(f.client);
    return avCadre(avLigne(c.sig, c.ton, c.l, esc(c.d)) + avMarge(M) + rem,
      sur.length ? '<p class="of-av-note">L’offre se crée dans TF Buddy' + NB + '; elle part au client une fois l’accord du siège reçu.</p>' : '');
  }
  /** La fiche d'une offre en cours : l'état de l'accord du siège, ou la demande à faire. */
  function avantFiche(o) {
    const c = avClient(o.client), a = o.accord, dis = st.occupe ? ' disabled' : '';
    const dem = `<button type="button" class="db-btn" data-ofaccord="${o.id}"${dis}>Demander l’accord du siège</button>`;
    const chiffres = a ? 'remise de ' + pctT(a.pct) + ', plafond de ' + pctT(st.plafond) : '';
    let rem = '';
    if (a) {
      const d = a.accord || {};
      if (a.etat === 'dans_plafond') { rem = avLigne('green', 'ok', 'Remises dans le plafond', 'la plus forte' + NB + ': ' + pctT(a.pct) + ' · plafond de ' + pctT(st.plafond) + ' du réseau'); }
      else if (a.etat === 'attente') { rem = avLigne('prize', 'att', 'Accord du siège demandé le ' + dCourt(d.demande) + (hCourt(d.demande) ? ' à ' + hCourt(d.demande) : '') + ', en attente', chiffres, { cls: 'of-av-acc' }); }
      else if (a.etat === 'accorde') { rem = avLigne('green', 'ok', 'Accord du siège accordé pour ' + pctT(d.pct != null ? d.pct : a.pct), chiffres, { cls: 'of-av-acc' }); }
      else if (a.etat === 'refuse') { rem = avLigne('stop', 'ko', 'Accord du siège refusé', esc(d.motif ? d.motif + ' (' + chiffres + ')' : chiffres), { cls: 'of-av-acc', bouton: dem }); }
      else { rem = avLigne('prize', 'att', 'Remise de ' + pctT(a.pct) + ' au-dessus du plafond', d.etat === 'accorde' ? 'l’accord du siège ne couvre que ' + pctT(d.pct) : 'plafond de ' + pctT(st.plafond) + ' du réseau' + NB + ': pas encore demandé', { cls: 'of-av-acc', bouton: dem }); }
    }
    const L = (o.lignes || []).map(l => margeLigne(l.idProduit, l.qte, l.total, l.totalNet, l.tva));
    chargerProduits();
    const msg = st.acc && st.acc.id === o.id ? `<p class="db-err of-av-m">${esc(st.acc.msg)}</p>` : '';
    const q = !a && st.accordsErr ? '<p class="of-mu of-av-q">L’accord du siège ne se lit pas pour le moment.</p>' : '';
    return avCadre(avLigne(c.sig, c.ton, c.l, esc(c.d)) + avMarge(st.produits ? margeOffre(L) : null) + rem, msg + q);
  }
  /** « Demander l'accord du siège » : à la main, après un refus ou quand l'accord ne couvre plus la remise. */
  function demanderAccord(o) {
    st.occupe = true; st.acc = null; rendre();
    fetch(url('/dashboard/offres-accord'), { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ shop: st.shop, id: o.id, offre: o.id }) })
      .then(r => r.json().catch(() => ({})).then(j => r.ok ? j : Promise.reject(new Error((j && (j.error || j.message)) || ('HTTP ' + r.status)))))
      .then(r => { if (r.accord) { o.accord = r.accord; } })
      .catch(e => { st.acc = { id: o.id, msg: e.message }; })
      .finally(() => { st.occupe = false; rendre(); });
  }

  /* --- la marge de l'offre (15/11/2026, « dans les offres je dois avoir le calcul de la marge de l'offre ») --------
   * Ligne par ligne : ce que le client paie HT (le total de la ligne, remise déduite, sans la TVA) moins le coût de
   * recette de la pièce × la quantité — le coût du jour que le panel calcule pour ce magasin, sinon celui du réseau,
   * le même que Produits › Recette & marge et l'assistant des promotions. Les frais de livraison n'y entrent pas. Les
   * couleurs suivent l'échelle de la marge brute du design system (26/11/2026, DESIGN_SYSTEM.md §7.13) : sous 40 % --stop
   * « faible », 40–60 % --prize « à surveiller », 60 % et plus --green « bonne » — les mêmes bornes que les anciens × 1,67
   * et × 2,5 de « Recette & marge », lues sur le pourcentage qu'on lit ; l'objectif du réseau est une matière à 32 % du
   * prix HT (st.seuils.food). */
  const produitDe = id => (st.produits || []).find(p => p.id === id) || null;
  const pc1 = v => v == null || isNaN(v) ? '—' : String(Math.round(v * 10) / 10).replace('.', ',') + ' %';
  function margeLigne(idProduit, qte, totalTtc, totalHt, tvaLigne) {
    const p = produitDe(idProduit);
    const tva = tvaLigne != null ? tvaLigne : (p && p.tva != null ? p.tva : null);
    const ht = totalHt != null ? totalHt : (totalTtc != null && tva != null ? totalTtc / (1 + tva / 100) : null);
    const cout = p && p.cout != null && qte > 0 ? qte * p.cout : null;
    const marge = ht != null && cout != null ? ht - cout : null;
    return { ht, cout, marge, pct: marge != null && ht > 0 ? 100 * marge / ht : null, reseau: !!(p && p.source === 'reseau' && cout != null) };
  }
  function margeOffre(ms) {
    const ok = ms.filter(m => m.marge != null), som = (L, k) => L.reduce((s, m) => s + m[k], 0);
    const ht = som(ok, 'ht'), cout = som(ok, 'cout'), marge = ht - cout;
    return { ht, cout, marge, pct: ht > 0 ? 100 * marge / ht : null, food: ht > 0 ? 100 * cout / ht : null, coef: cout > 0 ? ht / cout : null,
      n: ms.length, nOk: ok.length, nReseau: ok.filter(m => m.reseau).length };
  }
  const zoneMarge = pct => pct == null || isNaN(pct) ? 'mu' : pct < 40 ? 'ko' : pct < 60 ? 'att' : 'ok';
  const ZONES_MARGE = { ok: 'marge brute bonne : 60 % ou plus', att: 'marge brute à surveiller : 40 à 60 %', ko: 'marge brute faible : sous 40 %', mu: 'pas de coût de recette' };
  const LEGENDE_MARGE = 'marge brute : <span class="of-mz ko">sous 40 % faible</span> · <span class="of-mz att">40 à 60 % à surveiller</span> · <span class="of-mz ok">60 % et plus bonne</span>';
  /** Le bloc « Marge de l'offre » : prix HT, coût matière, marge brute, et l'écart à l'objectif du réseau. */
  function margeBloc(M, lignesHtml) {
    if (!st.produits) {
      return `<div class="of-marge of-marge--mu"><span class="of-eyebrow">Marge de l’offre</span><p class="of-mu">${st.prodErr && st.prodErr !== '…' ? 'Les coûts de recette ne se lisent pas : ' + esc(st.prodErr) : 'Lecture des coûts de recette du magasin…'}</p></div>`;
    }
    if (!M.n) { return ''; }
    const z = zoneMarge(M.pct), food = st.seuils.food;
    const objectif = M.nOk && M.food != null && M.food > food + 0.05 ? M.cout * 100 / food : null;
    const notes = [];
    if (M.nOk < M.n) { notes.push(`${M.n - M.nOk} ligne${M.n - M.nOk > 1 ? 's' : ''} sans coût de recette au panel : hors du calcul`); }
    if (M.nReseau) { notes.push(`${M.nReseau} coût${M.nReseau > 1 ? 's' : ''} du réseau (le panel n’a pas encore calculé celui du magasin)`); }
    notes.push('livraison hors marge');
    return `<div class="of-marge of-marge--${z}">
      <div class="of-marge-h"><span class="of-eyebrow">Marge de l’offre</span>${M.nOk ? `<span class="of-marge-z"><i class="of-pt of-pt--${{ ok: 'green', att: 'prize', ko: 'stop' }[z]}" aria-hidden="true"></i>${ZONES_MARGE[z]}</span>` : ''}</div>
      ${M.nOk ? `<div class="of-marge-k">
        <div><span class="k">Prix HT</span><span class="v">${eur(M.ht)}</span><span class="s">payé par le client, remises déduites</span></div>
        <div><span class="k">Coût matière</span><span class="v">${eur(M.cout)}</span><span class="s">${pc1(M.food)} du prix HT</span></div>
        <div class="du"><span class="k">Marge brute</span><span class="v">${eur(M.marge)}</span><span class="s">${pc1(M.pct)} · coefficient × ${M.coef != null ? String(Math.round(M.coef * 100) / 100).replace('.', ',') : '—'}</span></div></div>
        <p class="of-marge-o">${objectif != null ? `Objectif du réseau, matière à ${pc1(food)} : il faudrait ${eur(objectif)} HT, soit ${eur(objectif - M.ht)} de plus.` : `Dans l’objectif du réseau : matière à ${pc1(food)} du prix HT au plus.`}</p>`
        : '<p class="of-mu">Aucun produit de l’offre n’a de coût de recette au panel : la marge ne se calcule pas.</p>'}
      ${lignesHtml || ''}
      <p class="of-marge-n">${notes.join(' · ')}.${lignesHtml ? '<br>' + LEGENDE_MARGE : ''}</p></div>`;
  }
  /** La marge d'une offre de TF Buddy, ligne par ligne (le détail, à droite de la liste). */
  function margeDetail(o) {
    chargerProduits();
    const L = (o.lignes || []).map(l => Object.assign({ nom: l.nom }, margeLigne(l.idProduit, l.qte, l.total, l.totalNet, l.tva)));
    if (!st.produits) { return margeBloc(null); }
    const M = margeOffre(L);
    const t = L.length ? `<table class="of-marge-t"><thead><tr><th>Produit</th><th class="n">HT</th><th class="n">Coût</th><th class="n">Marge</th></tr></thead><tbody>
      ${L.map(m => `<tr><td>${esc(m.nom)}${m.reseau ? ' <small>coût réseau</small>' : ''}</td><td class="n">${eur(m.ht)}</td><td class="n">${m.cout != null ? eur(m.cout) : '<span class="of-mu">—</span>'}</td>
        <td class="n">${m.marge != null ? `<span class="of-mz ${zoneMarge(m.pct)}">${pc1(m.pct)}</span>` : '<span class="of-mu">sans coût</span>'}</td></tr>`).join('')}</tbody></table>` : '';
    return margeBloc(M, t);
  }

  /* L'aperçu, au gabarit A4 version A (§13.4) : les champs de l'offre, rien d'autre. */
  function apercu(o) {
    const c = o.client;
    const ht = o.totalNet, tva = ht != null ? o.totalProduits - ht : null;
    const refs = [['Date', dFr(o.cree)], ['Jour de l’événement', o.jour ? dFr(o.jour) + (o.heure ? ' à ' + o.heure.replace(':', ' h ') : '') : '—'],
      [o.retrait ? 'Retrait' : 'Livraison', o.retrait ? 'en magasin' : [o.livraison.rue, [o.livraison.cp, o.livraison.ville].filter(Boolean).join(' ')].filter(Boolean).join(', ') || '—'],
      ['Conditions', o.conditions || '—']];
    return `<div class="doc-a4">
      <div class="doc__head"><img class="doc__logo" src="../assets/img/logo.png" alt="L’Atelier By"><div class="doc__type"><b>Offre de prix</b>N° ${o.id} · ${dFr(o.cree)}</div></div>
      <div class="doc__parties"><div><div class="doc__label">Émetteur</div><p><b>${esc(st.nomShop || 'L’Atelier By')}</b></p></div>
        <div><div class="doc__label">Destinataire</div>${c ? `<p><b>${esc(c.nom)}</b></p>${c.contact ? `<p>${esc(c.contact)}</p>` : ''}${c.rue || c.cp || c.ville ? `<p>${esc([c.rue, [c.cp, c.ville].filter(Boolean).join(' ')].filter(Boolean).join(', '))}</p>` : ''}${c.tva ? `<p>TVA ${esc(c.tva)}</p>` : ''}` : '<p class="doc__manque">pas de client sur l’offre</p>'}</div></div>
      <div class="doc__refs">${refs.map(([k, v]) => `<div><div class="doc__label">${k}</div><div class="v">${esc(v)}</div></div>`).join('')}</div>
      ${o.description ? `<div class="doc__objet"><div class="doc__label">Objet</div><p>${esc(o.description)}</p></div>` : ''}
      <table><thead><tr><th>Désignation</th><th class="num">Qté</th><th class="num">PU TTC</th><th class="num">TVA</th><th class="num">Total TTC</th></tr></thead><tbody>
        ${(o.lignes || []).map(l => `<tr><td><b>${esc(l.nom)}</b>${l.remiseMontant > 0 ? `<span class="sub">remise ${l.remiseValeur != null && l.remiseType !== 2 ? nq(l.remiseValeur) + ' % · ' : ''}${eur(l.remiseMontant)}</span>` : ''}</td><td class="num">${nq(l.qte)}</td><td class="num">${eur(l.pu)}</td><td class="num">${l.tva != null ? nq(l.tva) + ' %' : ''}</td><td class="num">${eur(l.total)}</td></tr>`).join('') || '<tr><td colspan="5" class="doc__manque">pas de produit sur l’offre</td></tr>'}
        ${!o.retrait && o.livraison.frais > 0 ? `<tr><td><b>Livraison</b></td><td class="num">1</td><td class="num">${eur(o.livraison.frais)}</td><td class="num"></td><td class="num">${eur(o.livraison.frais)}</td></tr>` : ''}
      </tbody></table>
      <table class="doc__totals"><tbody>
        ${ht != null ? `<tr><td>Total HT des produits</td><td class="num">${eur(ht)}</td></tr><tr><td>TVA</td><td class="num">${eur(tva)}</td></tr>` : ''}
        ${!o.retrait && o.livraison.frais > 0 ? `<tr><td>Livraison</td><td class="num">${eur(o.livraison.frais)}</td></tr>` : ''}
        <tr class="is-due"><td>Total TTC</td><td class="num">${eur(o.total)}</td></tr></tbody></table>
      <div class="doc__box"><div class="doc__label">Bon pour accord</div><div class="doc__sign"><div>Date</div><div>Nom</div><div>Signature</div></div></div>
      <div class="doc__foot"><span>Aperçu à l’écran. Le document officiel est le PDF que TF Buddy rend (bouton PDF).</span><span>Page 1 / 1</span></div>
    </div>`;
  }

  function detail(o) {
    if (!o) { return `<div class="of-d of-d--vide">${st.liste && st.liste.length ? 'Choisissez une offre dans la liste.' : 'Pas encore d’offre : « Nouvelle offre » en crée une dans TF Buddy.'}</div>`; }
    const conv = o.etat === 'conv', pdfOk = !!o.client && (o.lignes || []).length > 0;
    const raison = raisonAccord(o);
    const pdf = l => `${url('/exploitation/offres-client/pdf', { id: o.id, lang: l })}`;
    const dis = st.occupe ? ' disabled' : '';
    return `<div class="of-d" id="of-detail">
      <div class="of-d-h"><div><span class="of-eyebrow">Offre n° ${o.id} · ${etat(o)}</span><h2>${esc(o.nom || 'Offre sans nom')}</h2>
        <p>${o.client ? esc(o.client.nom) + (o.client.b2b ? ' · B2B' : '') : 'sans client'}${o.cree ? ' · créée le ' + dFr(o.cree) + (hCourt(o.cree) ? ' à ' + hCourt(o.cree) : '') : ''}${o.client && o.client.email ? ' · ' + esc(o.client.email) : ''}${o.client && o.client.tel ? ' · ' + esc(o.client.tel) : ''}</p></div></div>
      <div class="of-gestes">
        <button type="button" class="db-btn" data-ofgeste="modifier"${conv ? ' disabled title="Une offre convertie en commande ne se modifie plus."' : dis}>Modifier</button>
        ${pdfOk && raison ? `<button type="button" class="db-btn" data-ofpdf="1" disabled title="${esc(raison)}">${ico(I.pdf)}PDF</button>` : pdfOk ? `<span class="of-pdf">${ico(I.pdf)}PDF <a href="${pdf('fr')}" target="_blank" rel="noopener">FR</a><a href="${pdf('nl')}" target="_blank" rel="noopener">NL</a><a href="${pdf('en')}" target="_blank" rel="noopener">EN</a><a href="${pdf('it')}" target="_blank" rel="noopener">IT</a><a href="${pdf('pl')}" target="_blank" rel="noopener">PL</a></span>`
          : `<button type="button" class="db-btn" disabled title="TF Buddy ne rend le PDF qu’avec un client et au moins un produit.">${ico(I.pdf)}PDF</button>`}
        ${st.aller && o.client && o.client.email && pdfOk ? `<button type="button" class="db-btn" data-ofmail="1"${raison ? ` disabled title="${esc(raison)}"` : ''}>Envoyer par e-mail</button>` : ''}
        <button type="button" class="db-btn" data-ofgeste="convertir"${conv || !(o.lignes || []).length ? ' disabled' : dis}>${ico(I.panier)}Convertir en commande</button>
        ${o.etat === 'arch' ? `<button type="button" class="db-btn" data-ofgeste="reactiver"${dis}>Remettre en cours</button>` : `<button type="button" class="db-btn" data-ofgeste="archiver"${dis}>Archiver</button>`}
        <button type="button" class="db-btn" data-ofgeste="supprimer"${conv ? ' disabled title="Une offre convertie en commande s’archive, elle ne se supprime pas."' : dis}>Supprimer</button>
      </div>
      ${raison ? `<div class="of-note of-note--acc">${esc(raison)}</div>` : ''}
      ${!pdfOk ? `<div class="of-note">${!o.client ? 'Pas de client sur l’offre : TF Buddy ne rend pas de PDF sans client. « Modifier » permet d’en choisir un.' : 'Pas de produit sur l’offre : ajoutez-en un avec « Modifier ».'}</div>` : ''}
      ${st.mode === 'conv' ? convForm(o) : ''}${st.mode === 'suppr' ? supprForm(o) : ''}
      ${o.etat === 'cours' ? avantFiche(o) : ''}
      ${agDetail(o)}
      ${(o.lignes || []).length ? `<div class="of-marge-p">${margeDetail(o)}</div>` : ''}
      <div class="of-apercu"><div class="of-apercu-l">Aperçu · gabarit A4</div><div class="of-apercu-c">${apercu(o)}</div></div>
    </div>`;
  }

  function convForm(o) {
    chargerEmployes();
    const c = st.conv;
    const emps = st.employes ? st.employes.map(e => `<option value="${e.id}"${String(e.id) === String(c.employe) ? ' selected' : ''}>${esc(e.nom)}</option>`).join('') : '';
    return `<section class="of-panneau"><h3>Convertir l’offre n° ${o.id} en commande</h3>
      <p>La commande se crée dans TF Buddy avec les produits de l’offre ; l’offre passe en « convertie ».</p>
      <div class="of-ch2"><label>Retrait ou départ de la livraison<input class="of-in" type="datetime-local" id="of-conv-quand" value="${esc(c.retrait)}"></label>
        <label>Préparée par${st.employes ? `<select class="of-in" id="of-conv-emp"><option value="">choisir…</option>${emps}</select>` : `<span class="of-in of-in--ro">${st.empErr && st.empErr !== '…' ? esc(st.empErr) : 'lecture de l’équipe…'}</span>`}</label></div>
      <div class="of-actions"><button type="button" class="db-btn" data-ofannuler="1">Annuler</button><button type="button" class="db-btn prim" data-ofconvertir="1"${st.occupe ? ' disabled' : ''}>${ico(I.panier)}Convertir en commande</button></div></section>`;
  }
  function supprForm(o) {
    return `<section class="of-panneau of-panneau--stop"><h3>Supprimer l’offre n° ${o.id} ?</h3><p>Elle disparaît de TF Buddy avec ses lignes. Pour la garder sans la voir, archivez-la plutôt.</p>
      <div class="of-actions"><button type="button" class="db-btn" data-ofannuler="1">Annuler</button><button type="button" class="db-btn of-stop" data-ofsupprimer="1"${st.occupe ? ' disabled' : ''}>Supprimer</button></div></section>`;
  }

  /* --- le formulaire : les champs de OfferInput ----------------------------------------------------------------- */
  function brouillon(o) {
    if (!o) {
      return { id: null, nom: '', description: '', client: null, jour: '', heure: '', retrait: true, livraison: { rue: '', cp: '', ville: '', frais: '' }, conditions: '',
        lignes: [], lignesDepart: '[]' };
    }
    const lignes = (o.lignes || []).map(l => ({ idProduit: l.idProduit, nom: l.nom, qte: l.qte, pu: l.pu, remiseValeur: l.remiseValeur, remiseMontant: l.remiseMontant, remiseType: l.remiseType }));
    return { id: o.id, nom: o.nom, description: o.description, client: o.client ? { id: o.client.id, nom: o.client.nom, b2b: o.client.b2b, ville: o.client.ville, cp: o.client.cp, rue: o.client.rue, tva: o.client.tva, email: o.client.email, tel: o.client.tel, contact: o.client.contact } : null,
      jour: /^\d{4}-\d{2}-\d{2}$/.test(o.jour) ? o.jour : '', heure: o.heure || '', retrait: o.retrait,
      livraison: { rue: o.livraison.rue || '', cp: o.livraison.cp || '', ville: o.livraison.ville || '', frais: o.livraison.frais ? String(o.livraison.frais).replace('.', ',') : '' },
      conditions: o.conditions, lignes, lignesDepart: JSON.stringify(lignes), clientDepart: !!o.client };
  }
  /** Au centime comme le panel TF Buddy : toFixed(2), sur la valeur binaire exacte (0,285 → 0,28 ; 0,125 → 0,13). */
  const centimes = x => +(+x).toFixed(2);
  /** Une ligne, calculée comme le panel TF Buddy (offer.view.php, updateCalculated et updateFinal ; audit fonctionnel du
   *  04/12/2026, bloquant) : la remise d'UNE pièce — un pourcentage du prix (type 1) ou des euros (type 2) — arrondie au
   *  centime, puis multipliée par la quantité ; le total est (prix − remise d'une pièce) × quantité. Calculée sur la ligne
   *  entière, elle ratait 20 des 55 lignes remisées de TF Buddy (35 × 5,50 € à 5 % : 9,63 € au lieu de 9,80 €). La valeur
   *  est au centime, comme le champ du panel (step 0.01) et le discount_value qu'il envoie. Le serveur refait ce calcul
   *  (ocRemiseLigne) avant d'écrire. Une remise d'origine sans valeur garde son montant. Jamais plus que la ligne. */
  /** (05/12/2026, audit complet, part 6, B8) Une remise de 0 à 100 %, ou en euros au plus le prix d'une pièce : au-delà, la
   *  ligne tombait à 0 € sans un mot, et TF Buddy recevait la valeur telle quelle. Le texte du refus, ou ''. */
  function remiseHors(l) {
    const v = lireNombre(l.remiseValeur), pu = lireNombre(l.pu);
    if (v == null) { return ''; }
    if (v < 0) { return 'pas de remise négative'; }
    if (l.remiseType === 2) { return pu != null && v > pu ? 'au plus le prix d’une pièce' : ''; }
    return v > 100 ? 'de 0 à 100 %' : '';
  }
  function totalLigne(l) {
    const q = lireNombre(l.qte), pu = lireNombre(l.pu);
    if (q == null || q === undefined || pu == null || pu === undefined) { return null; }
    const brut = centimes(q * pu), v = lireNombre(l.remiseValeur);
    if (v == null || v === undefined) {
      const rm = Math.min(Math.max(0, l.remiseMontant || 0), brut);
      return { brut, piece: null, rm, total: centimes(brut - rm) };
    }
    const val = centimes(v);
    const piece = val <= 0 ? 0 : Math.min(centimes(l.remiseType === 2 ? val : pu * val / 100), pu);
    return { brut, piece, rm: centimes(piece * q), total: centimes((pu - piece) * q) };
  }
  function formulaire() {
    chargerProduits();
    const f = st.form, nouveau = f.id == null;
    const ms = f.lignes.map(l => { const t = totalLigne(l); return margeLigne(l.idProduit, lireNombre(l.qte), t ? t.total : null, null, null); });
    const L = f.lignes.map((l, i) => { const t = totalLigne(l), m = ms[i]; return `<tr><td><input class="of-in" list="of-produits" data-ofl="${i}" data-ofc="nom" value="${esc(l.nom)}" placeholder="produit du catalogue du magasin">${l.idProduit ? '' : '<small class="of-ko">choisissez un produit de la liste</small>'}</td>
      <td class="n"><input class="of-in of-in--n" data-ofl="${i}" data-ofc="qte" value="${esc(nq(l.qte))}" inputmode="decimal"></td>
      <td class="n"><input class="of-in of-in--n" data-ofl="${i}" data-ofc="pu" value="${esc(l.pu == null ? '' : String(l.pu).replace('.', ','))}" inputmode="decimal"></td>
      <td class="n"><span class="of-rem"><input class="of-in of-in--n" data-ofl="${i}" data-ofc="remiseValeur" value="${esc(l.remiseValeur == null ? '' : String(l.remiseValeur).replace('.', ','))}" inputmode="decimal" placeholder="0" aria-label="Remise"><select class="of-in of-in--u" data-ofl="${i}" data-ofc="remiseType" aria-label="Remise en"><option value="1"${l.remiseType !== 2 ? ' selected' : ''}>%</option><option value="2"${l.remiseType === 2 ? ' selected' : ''}>€ / pièce</option></select></span>${remiseHors(l) ? `<small class="of-ko">${remiseHors(l)}</small>` : t && t.rm > 0 ? `<small class="of-mu">− ${eur(t.rm)}</small>` : ''}${!remiseHors(l) && depasse(remisePct(l)) ? `<small class="of-plaf">plafond ${pctT(st.plafond)}${NB}: accord du siège</small>` : ''}</td><td class="n">${t ? eur(t.total) : '—'}</td>
      <td class="n">${m.marge != null ? `${eur(m.marge)}<small class="of-mz ${zoneMarge(m.pct)}">${pc1(m.pct)}</small>` : `<span class="of-mu">${l.idProduit && st.produits ? 'sans coût' : '—'}</span>`}</td>
      <td><button type="button" class="of-x" data-oflx="${i}" title="Retirer la ligne" aria-label="Retirer la ligne">×</button></td></tr>`; }).join('');
    const totP = f.lignes.reduce((s, l) => s + ((totalLigne(l) || {}).total || 0), 0);
    const frais = f.retrait ? 0 : (lireNombre(f.livraison.frais) || 0);
    const c = st.cli;
    const res = c.l ? c.l.map(x => `<button type="button" class="of-cli" data-ofcli="${x.id}"><span>${esc(x.nom)}${x.b2b ? ' · B2B' : ''}</span><small>${esc([x.ville, x.tva ? 'TVA ' + x.tva : '', x.contact].filter(Boolean).join(' · '))}</small></button>`).join('') : '';
    return `<section class="of-d of-f"><div class="of-d-h"><div><span class="of-eyebrow">${nouveau ? 'Nouvelle offre · TF Buddy' : 'Offre n° ' + f.id + ' · modifier'}</span><h2>${nouveau ? 'Nouvelle offre' : esc(f.nom || 'Offre sans nom')}</h2></div></div>
      <div class="of-form">
        <div class="of-ch2">
          <label class="large">Nom de l’offre<input class="of-in" data-off="nom" value="${esc(f.nom)}" placeholder="ex. Anniversaire 21/11"></label>
          <div class="large of-client"><span class="of-lab">Client <small>(TF Buddy ne rend pas de PDF sans client)</small></span>
            ${f.client ? `<div class="of-cli-choisi"><span>${esc(f.client.nom)}${f.client.b2b ? ' · B2B' : ''}${f.client.ville ? ' · ' + esc(f.client.ville) : ''}</span><button type="button" class="of-lien" data-ofclix="1">changer</button></div>`
              : `<div class="of-cli-q"><span class="seg"><button type="button" data-oftype="particulier" class="${c.type === 'particulier' ? 'is-on' : ''}">Particulier</button><button type="button" data-oftype="b2b" class="${c.type === 'b2b' ? 'is-on' : ''}">B2B</button></span>
                <input class="of-in" id="of-cli-q" type="search" value="${esc(c.q)}" placeholder="${c.type === 'b2b' ? 'société, TVA… (vide : toutes)' : 'nom, e-mail, téléphone, ville…'}"></div>
                <div class="of-cli-l">${c.enCours ? '<span class="of-mu">lecture…</span>' : ''}${c.err ? `<span class="of-ko">${esc(c.err)}</span>` : ''}${res}${c.l && !c.l.length ? '<span class="of-mu">aucun client trouvé dans TF Buddy</span>' : ''}</div>`}</div>
          <div class="of-quand"><label>Jour de l’événement<input class="of-in" type="date" data-off="jour" value="${esc(f.jour)}"></label><label>Heure<input class="of-in" type="time" data-off="heure" value="${esc(f.heure || '')}"></label></div>
          <div><span class="of-lab">Retrait ou livraison</span><span class="seg"><button type="button" data-ofretrait="1" class="${f.retrait ? 'is-on' : ''}">Retrait en magasin</button><button type="button" data-ofretrait="0" class="${f.retrait ? '' : 'is-on'}">Livraison</button></span></div>
          ${f.retrait ? '' : `<label class="large">Adresse de livraison<input class="of-in" data-ofliv="rue" value="${esc(f.livraison.rue)}"></label>
            <label>Code postal<input class="of-in" data-ofliv="cp" value="${esc(f.livraison.cp)}"></label><label>Ville<input class="of-in" data-ofliv="ville" value="${esc(f.livraison.ville)}"></label>
            <label>Frais de livraison (€ TTC)<input class="of-in" data-ofliv="frais" value="${esc(f.livraison.frais)}" inputmode="decimal"></label>`}
          <label class="large">Conditions<input class="of-in" data-off="conditions" value="${esc(f.conditions)}" placeholder="ex. acompte de 30 % · offre valable jusqu’au 20/11"></label>
          <label class="large">Description<textarea class="of-in" data-off="description" rows="2" placeholder="ce que le client demande">${esc(f.description)}</textarea></label>
        </div>
        <datalist id="of-produits">${(st.produits || []).map(p => `<option value="${esc(p.nom)}"></option>`).join('')}</datalist>
        <table class="of-lignes"><thead><tr><th>Produit du catalogue</th><th class="n">Quantité</th><th class="n">Prix TTC</th><th class="n">Remise</th><th class="n">Total TTC</th><th class="n">Marge HT</th><th></th></tr></thead><tbody>
          ${L || '<tr><td colspan="7" class="of-mu">Pas encore de produit.</td></tr>'}
          <tr><td colspan="7"><button type="button" class="of-lien" data-ofajout="1">${ico(I.plus)} Ajouter un produit</button>${st.prodErr && st.prodErr !== '…' ? ` <span class="of-ko">les produits ne se lisent pas : ${esc(st.prodErr)}</span>` : (!st.produits ? ' <span class="of-mu">lecture du catalogue…</span>' : '')}</td></tr></tbody></table>
        <div class="of-tot"><span class="k">Produits</span><span>${eur(totP)}</span>${f.retrait ? '' : `<span class="k">Livraison</span><span>${eur(frais)}</span>`}<span class="k du">Total TTC</span><span class="du">${eur(totP + frais)}</span></div>
        ${f.lignes.some(l => l.idProduit) ? margeBloc(margeOffre(ms.filter((m, i) => f.lignes[i].idProduit))) : ''}
        ${avantForm(f, ms)}
        <div class="of-actions"><button type="button" class="db-btn" data-ofannuler="1">Annuler</button><button type="button" class="db-btn prim" data-ofenregistrer="1"${st.occupe ? ' disabled' : ''}>${nouveau ? 'Créer l’offre dans TF Buddy' : 'Enregistrer l’offre'}</button></div>
      </div></section>`;
  }

  function html() {
    const n = st.n || {};
    const edition = st.mode === 'edit' && st.form;
    const news = st.onglet === 'news';
    const enTete = `<div class="of-onglets"><div class="page-tabs">${ONGLETS.map(([k, l]) => `<button type="button" class="page-tabs__tab${st.onglet === k ? ' is-on' : ''}" data-ofong="${k}">${l}${st.liste && k !== 'news' ? ` <span class="page-tabs__count">${n[k] != null ? n[k] : 0}</span>` : ''}</button>`).join('')}</div>
      <span style="flex:1"></span>${news ? '' : `<button type="button" class="db-btn${st.mode ? '' : ' prim'}" data-ofnouvelle="1">${ico(I.plus)}Nouvelle offre</button>`}</div>`;
    // La newsletter : l'écran du module, monté dans sa place après le rendu (monterNewsletter).
    if (news) { return enTete + '<div class="of-nl-place"></div>'; }
    const msg = st.msg ? `<div class="${st.msg.ok ? 'of-ok' : 'db-err'}">${esc(st.msg.texte)}${st.msg.repondre ? ` <button type="button" class="db-btn prim of-msg-b" data-ofrepondre="1">Répondre à l’e-mail avec l’offre n° ${st.msg.repondre.offre} (PDF)</button>` : ''}</div>` : '';
    // Une offre en cours d'écriture (née d'un e-mail, par exemple) s'affiche même si la liste n'est pas encore lue.
    if (st.err && !st.liste && !edition) { return enTete + msg + `<div class="db-err">Les offres ne se lisent pas : ${esc(st.err)}</div>`; }
    if (!st.liste && !edition) { return enTete + '<div class="of-charge"><div class="db-sk" style="height:60px;margin-bottom:12px"></div><div class="db-sk" style="height:320px"></div></div>'; }
    // On consulte : « mes offres » sur 2/3. On fait une offre : le formulaire sur 2/3, la liste se resserre sur 1/3.
    return enTete + msg + kpis() + agBande() + `<div class="of${edition ? ' of--edition' : ''}">${liste()}${edition ? formulaire() : detail(offre(st.sel))}</div>` + agReglages();
  }

  /* --- les gestes ----------------------------------------------------------------------------------------------- */
  function finir(p, texte, apres) {
    st.occupe = true; st.msg = null; rendre();
    return p.then(r => { st.msg = { ok: true, texte }; if (apres) { apres(r); } charger(true); })
      .catch(e => { st.msg = { ok: false, texte: e.message }; })
      .finally(() => { st.occupe = false; rendre(); });
  }
  function enregistrer() {
    const f = st.form;
    const lignes = f.lignes.map(l => { const t = totalLigne(l); return { idProduit: l.idProduit, nom: l.nom, qte: lireNombre(l.qte), pu: lireNombre(l.pu), remiseValeur: l.remiseValeur, remiseMontant: t ? t.rm : 0, remiseType: l.remiseType }; });
    if (!f.nom.trim()) { st.msg = { ok: false, texte: 'Donnez un nom à l’offre.' }; return rendre(); }
    if (!lignes.length || lignes.some(l => !l.idProduit || !(l.qte > 0) || l.pu == null || l.pu === undefined || l.pu < 0)) { st.msg = { ok: false, texte: 'Chaque ligne demande un produit du catalogue, une quantité et un prix.' }; return rendre(); }
    if (f.heure && !f.jour) { st.msg = { ok: false, texte: 'Une heure demande aussi le jour de l’événement.' }; return rendre(); }
    const hors = f.lignes.find(l => remiseHors(l));   // B8
    if (hors) { st.msg = { ok: false, texte: 'La remise de « ' + (hors.nom || 'une ligne') + ' » : ' + remiseHors(hors) + '.' }; return rendre(); }
    // Le client d'une offre ne se retire pas (05/12/2026, audit complet, part 6, B6) : « changer » vidé puis Enregistrer
    // disait « Offre enregistrée » et TF Buddy gardait l'ancien client. Comme au panel, on en choisit un autre.
    if (f.id != null && f.clientDepart && !f.client) { st.msg = { ok: false, texte: 'Le client d’une offre ne se retire pas : choisissez-en un autre.' }; return rendre(); }
    const corps = { nom: f.nom, description: f.description, conditions: f.conditions, jour: f.jour, heure: f.heure || '', retrait: f.retrait,
      livraison: { rue: f.livraison.rue, cp: f.livraison.cp, ville: f.livraison.ville, frais: lireNombre(f.livraison.frais) || 0 } };
    if (f.client) { corps.clientId = f.client.id; }
    // Une modification ne renvoie les produits que s'ils ont changé : TF Buddy remplace alors toutes les lignes.
    const depart = JSON.stringify(f.lignes);
    if (f.id == null || depart !== f.lignesDepart) { corps.lignes = lignes; }
    const nouveau = f.id == null;
    finir(ecrire(nouveau ? { action: 'creer', offre: corps } : { action: 'modifier', id: f.id, offre: corps }),
      nouveau ? 'Offre créée dans TF Buddy.' : 'Offre enregistrée dans TF Buddy.',
      r => {
        st.mode = null; st.form = null;
        if (r && r.id) { st.sel = r.id; st.onglet = 'cours'; }
        // Née d'un e-mail : la réponse, l'offre en PDF, est à un geste.
        if (r && r.id && st.source && st.aller) { const s = st.source; setTimeout(() => { st.msg = { ok: true, texte: 'Offre n° ' + r.id + ' créée dans TF Buddy.', repondre: { dossier: s.dossier, uid: s.uid, offre: r.id } }; rendre(); }, 0); }
        st.source = null;
      });
  }

  function brancher() {
    const el = st.el;
    const on = (sel, ev, fn) => el.querySelectorAll(sel).forEach(n => n.addEventListener(ev, fn));
    on('[data-ofong]', 'click', e => { st.onglet = e.currentTarget.dataset.ofong; if (st.onglet === 'news') { st.msg = null; return rendre(); } const v = visibles(); if (!v.some(o => o.id === st.sel)) { st.sel = v.length ? v[0].id : null; } if (st.mode !== 'edit') { st.mode = null; } rendre(); });
    on('[data-ofac]', 'click', e => {
      if (st.mode === 'edit') { return; }
      const id = +e.currentTarget.dataset.ofac;
      if (!visibles().some(o => o.id === id)) { st.onglet = 'cours'; st.q = ''; }
      st.sel = id; st.mode = null; st.msg = null; st.ag.msg = null; st.ag.edit = null; rendre(); montrer('#of-detail');
    });
    on('[data-ofsel]', 'click', e => { if (st.mode === 'edit') { return; } const id = +e.currentTarget.dataset.ofsel; if (id !== st.sel) { st.ag.msg = null; st.ag.edit = null; } st.sel = id; st.mode = null; st.msg = null; rendre(); });
    on('[data-ofrelire]', 'click', () => charger(true));
    on('[data-ofrepondre]', 'click', () => { const r = st.msg && st.msg.repondre; if (r && st.aller) { st.msg = null; st.aller('boite', { repondre: r }); } });
    on('[data-ofmail]', 'click', () => { const o = offre(st.sel); if (o && o.client && st.aller) { st.aller('boite', { ecrire: { a: o.client.email, nom: o.client.contact || o.client.nom, objet: 'Notre offre n° ' + o.id, offre: o.id } }); } });
    on('[data-ofaccord]', 'click', () => { const o = offre(st.sel); if (o) { demanderAccord(o); } });
    on('[data-ofnouvelle]', 'click', () => { st.form = brouillon(null); st.mode = 'edit'; st.msg = null; st.cli = { type: 'particulier', q: '', l: null, err: null, enCours: false }; rendre(); });
    on('[data-ofannuler]', 'click', () => { st.mode = null; st.form = null; st.conv = null; st.source = null; rendre(); });
    on('[data-ofgeste]', 'click', e => {
      const g = e.currentTarget.dataset.ofgeste, o = offre(st.sel);
      if (!o) { return; }
      st.msg = null;
      if (g === 'modifier') { st.form = brouillon(o); st.mode = 'edit'; st.cli = { type: o.client && o.client.b2b ? 'b2b' : 'particulier', q: '', l: null, err: null, enCours: false }; return rendre(); }
      if (g === 'convertir') { st.mode = 'conv'; st.conv = { retrait: convDepart(o), employe: '' }; return rendre(); }
      if (g === 'supprimer') { st.mode = 'suppr'; return rendre(); }
      if (g === 'archiver' || g === 'reactiver') { finir(ecrire({ action: g, id: o.id }), g === 'archiver' ? 'Offre n° ' + o.id + ' archivée.' : 'Offre n° ' + o.id + ' remise en cours.'); }
    });
    on('[data-ofsupprimer]', 'click', () => { const o = offre(st.sel); if (o) { finir(ecrire({ action: 'supprimer', id: o.id }), 'Offre n° ' + o.id + ' supprimée de TF Buddy.', () => { st.mode = null; st.sel = null; }); } });
    on('[data-ofconvertir]', 'click', () => {
      const o = offre(st.sel), q = el.querySelector('#of-conv-quand'), em = el.querySelector('#of-conv-emp');
      st.conv.retrait = q ? q.value : st.conv.retrait; st.conv.employe = em ? em.value : st.conv.employe;
      if (!st.conv.retrait) { st.msg = { ok: false, texte: 'La date et l’heure de retrait sont obligatoires.' }; return rendre(); }
      if (!st.conv.employe) { st.msg = { ok: false, texte: 'Choisissez qui prépare la commande.' }; return rendre(); }
      if (o) { finir(ecrire({ action: 'convertir', id: o.id, retrait: st.conv.retrait, employe: +st.conv.employe }), 'Offre n° ' + o.id + ' convertie en commande dans TF Buddy.', () => { st.mode = null; st.conv = null; }); }
    });
    const cq = el.querySelector('#of-conv-quand'); if (cq) { cq.addEventListener('change', () => { st.conv.retrait = cq.value; }); }
    const ce = el.querySelector('#of-conv-emp'); if (ce) { ce.addEventListener('change', () => { st.conv.employe = ce.value; }); }
    brancherAgent(el, on);
    const q = el.querySelector('#of-q');
    if (q) { q.addEventListener('input', () => { st.q = q.value; const p = q.selectionStart; rendre(); const q2 = st.el.querySelector('#of-q'); if (q2) { q2.focus(); q2.setSelectionRange(p, p); } }); }
    if (st.mode !== 'edit' || !st.form) { return; }
    const f = st.form;
    on('[data-off]', 'input', e => { f[e.currentTarget.dataset.off] = e.currentTarget.value; });
    on('[data-ofliv]', 'input', e => { f.livraison[e.currentTarget.dataset.ofliv] = e.currentTarget.value; });
    on('[data-ofliv="frais"]', 'change', rendre);
    on('[data-ofretrait]', 'click', e => { f.retrait = e.currentTarget.dataset.ofretrait === '1'; rendre(); });
    on('[data-ofl]', 'change', e => {
      const i = +e.currentTarget.dataset.ofl, c = e.currentTarget.dataset.ofc, v = e.currentTarget.value, l = f.lignes[i];
      if (c === 'nom') {
        const p = (st.produits || []).find(x => x.nom === v);
        l.nom = v; l.idProduit = p ? p.id : 0;
        if (p && (l.pu == null || l.pu === '') && p.prixTtc != null) { l.pu = p.prixTtc; }
        if (p && p.prixTtc != null && l.pu !== p.prixTtc && !l.puTouche) { l.pu = p.prixTtc; }
        l.remiseMontant = 0; l.remiseValeur = null; l.remiseType = null;
      } else if (c === 'remiseValeur') { const x = lireNombre(v); l.remiseValeur = x == null || x === undefined ? null : centimes(x); if (l.remiseValeur == null) { l.remiseMontant = 0; } if (!l.remiseType) { l.remiseType = 1; } }
      else if (c === 'remiseType') { l.remiseType = +v === 2 ? 2 : 1; }
      else { l[c] = v; if (c === 'pu') { l.puTouche = true; } }
      rendre();
    });
    on('[data-oflx]', 'click', e => { f.lignes.splice(+e.currentTarget.dataset.oflx, 1); rendre(); });
    on('[data-ofajout]', 'click', () => { f.lignes.push({ idProduit: 0, nom: '', qte: 1, pu: null, remiseValeur: null, remiseMontant: 0, remiseType: null }); rendre(); const n = st.el.querySelectorAll('[data-ofc="nom"]'); if (n.length) { n[n.length - 1].focus(); } });
    on('[data-oftype]', 'click', e => { st.cli.type = e.currentTarget.dataset.oftype; st.cli.l = null; chercherClients(); rendre(); });
    const cliq = el.querySelector('#of-cli-q');
    if (cliq) { cliq.addEventListener('input', () => { st.cli.q = cliq.value; const p = cliq.selectionStart; chercherClients(); const c2 = st.el.querySelector('#of-cli-q'); if (c2 && c2 !== cliq) { c2.focus(); c2.setSelectionRange(p, p); } }); }
    on('[data-ofcli]', 'click', e => { const x = (st.cli.l || []).find(c => String(c.id) === e.currentTarget.dataset.ofcli); if (x) { f.client = { id: x.id, nom: x.nom, b2b: x.b2b, ville: x.ville, tva: x.tva, contact: x.contact }; rendre(); } });
    on('[data-ofclix]', 'click', () => { f.client = null; st.cli.q = ''; st.cli.l = null; if (st.cli.type === 'b2b') { chercherClients(); } rendre(); });
    on('[data-ofenregistrer]', 'click', enregistrer);
  }

  function brancherAgent(el, on) {
    const A = st.ag;
    const bloc = cle => { const F = A.fil[st.sel]; return F ? agBlocs(F).find(b => b.cle === cle) : null; };
    const sm = el.querySelector('#of-ag-mode');
    if (sm) { sm.addEventListener('change', () => agMode(sm.value)); }
    on('[data-ofagreg]', 'click', () => { if (A.d) { A.reg = { mode: A.d.mode }; rendre(); } });
    on('[data-ofagm]', 'change', e => { A.reg.mode = +e.currentTarget.dataset.ofagm; rendre(); });
    on('[data-ofagregx]', 'click', () => { A.reg = null; rendre(); });
    on('[data-ofagfond]', 'click', e => { if (e.target === e.currentTarget) { A.reg = null; rendre(); } });
    on('[data-ofagregok]', 'click', () => agMode(A.reg.mode));
    on('[data-ofagboite]', 'click', e => {
      if (!st.aller) { return; }
      const id = +e.currentTarget.dataset.ofagboite, F = A.fil[st.sel], p = F && id ? (F.fil || []).find(x => x.id === id) : null;
      st.aller('boite', p && p.mail ? { repondre: { dossier: p.mail.dossier, uid: p.mail.uid } } : undefined);
    });
    on('[data-ofagmod]', 'click', e => {
      const b = bloc(e.currentTarget.dataset.ofagmod);
      if (!b) { return; }
      A.edit = { cle: b.cle, textes: {} };
      b.pas.forEach(p => { A.edit.textes[p.id] = { objet: p.objet, texte: p.texte }; });
      A.msg = null; rendre();
      const t = st.el.querySelector('[data-ofagtxt]'); if (t) { t.focus(); }
    });
    on('[data-ofagedx]', 'click', () => { A.edit = null; rendre(); });
    on('[data-ofagobj]', 'input', e => { const t = A.edit && A.edit.textes[e.currentTarget.dataset.ofagobj]; if (t) { t.objet = e.currentTarget.value; } });
    on('[data-ofagtxt]', 'input', e => { const t = A.edit && A.edit.textes[e.currentTarget.dataset.ofagtxt]; if (t) { t.texte = e.currentTarget.value; } });
    on('[data-ofagenvoyer]', 'click', e => {
      const o = offre(st.sel), b = bloc(e.currentTarget.dataset.ofagenvoyer), conv = e.currentTarget.dataset.conv === '1';
      if (!o || !b) { return; }
      const corps = { action: 'envoyer', ids: b.pas.map(p => p.id) };
      if (A.edit && A.edit.cle === b.cle) { corps.textes = A.edit.textes; }
      // Pas de redessin pendant la saisie (le clic se perdrait) : un « [à compléter » restant se voit ici.
      if (b.pas.some(p => /\[à compléter/i.test((corps.textes && corps.textes[p.id] ? corps.textes[p.id].texte : p.texte) || ''))) { A.msg = { ok: false, texte: 'Un « [à compléter …] » reste dans le message : écrivez-le avant d’envoyer.' }; return rendre(); }
      const canaux = b.pas.map(p => AG_CANAL[p.canal]).filter(Boolean).join(' et ');
      agGeste(o, corps, (b.etape === 'reponse' ? 'Réponse envoyée' : b.etape === 'envoi' ? 'Offre envoyée' : 'Relance envoyée') + (canaux ? ' : ' + canaux : '') + '.' + (conv ? ' La conversion est ouverte, le jour et l’heure de l’offre remplis : à vous de la confirmer.' : ''), () => {
        if (conv && o.etat === 'cours') { st.mode = 'conv'; st.conv = { retrait: convDepart(o), employe: '' }; st.msg = null; setTimeout(() => montrer('.of-panneau'), 0); }
      });
    });
    on('[data-ofagecarter]', 'click', e => {
      const o = offre(st.sel), b = bloc(e.currentTarget.dataset.ofagecarter);
      if (!o || !b) { return; }
      agGeste(o, { action: 'ecarter', ids: b.pas.map(p => p.id) }, b.etape === 'reponse' ? 'Réponse préparée écartée : vous y répondez vous-même.' : 'Le Spécialiste vente ne suit plus l’offre n° ' + o.id + '.');
    });
    on('[data-ofagappele]', 'click', e => {
      const o = offre(st.sel), b = bloc(e.currentTarget.dataset.ofagappele);
      if (o && b) { agGeste(o, { action: 'appele', ids: b.pas.map(p => p.id) }, 'Appel noté.'); }
    });
  }

  /** L'onglet Newsletter : l'écran du module newsletter du cockpit, au rôle du magasin, sur les routes du dashboard. */
  function monterNewsletter() {
    const place = st.el && st.el.querySelector('.of-nl-place');
    if (!place) { return; }
    if (!window.CockpitNewsletter) { place.innerHTML = '<div class="db-err">L’écran de la newsletter n’est pas chargé.</div>'; return; }
    const neuf = !st.nl;
    if (neuf) { st.nl = document.createElement('div'); st.nl.className = 'of-nl'; }
    place.appendChild(st.nl);
    if (neuf) {
      // apiBase …/api/cockpit/dashboard : l'écran appelle « /marketing/newsletter… », servi par /dashboard/marketing/newsletter….
      window.CockpitNewsletter.mount(st.nl, { role: st.shop, apiBase: st.api + '/dashboard', imgDir: '../assets/img/newsletter/' });
    }
  }

  /** Le bloc où mène un point de « À corriger » : à l'écran (défilement doux seulement sans prefers-reduced-motion: reduce),
   *  encadré de --accent un instant (§7.13). */
  function montrer(sel) {
    const el = st.el && st.el.querySelector(sel);
    if (!el) { return; }
    const doux = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    el.style.scrollMarginTop = '16px';
    el.scrollIntoView({ behavior: doux ? 'smooth' : 'auto', block: 'start' });
    el.classList.remove('of-vu'); void el.offsetWidth; el.classList.add('of-vu');
    setTimeout(() => el.classList.remove('of-vu'), 1800);
  }
  /** L'aperçu A4 se réduit à la largeur de sa colonne (1/3 quand on consulte). */
  function echelle() {
    const c = st.el && st.el.querySelector('.of-apercu-c');
    if (!c || !c.parentElement.clientWidth) { return; }
    const k = Math.max(0.3, Math.min(0.64, (c.parentElement.clientWidth - 28) / 794));
    c.style.width = Math.round(794 * k) + 'px'; c.style.height = Math.round(1123 * k) + 'px';
    const d = c.querySelector('.doc-a4'); if (d) { d.style.transform = 'scale(' + k + ')'; }
  }
  window.addEventListener('resize', echelle);

  function rendre() {
    if (!st.el) { return; }
    // Le champ qui a la main la garde (une lecture qui arrive ne doit pas faire perdre la saisie).
    const a = document.activeElement, dans = a && st.el.contains(a) && a.id ? a.id : null, pos = dans && a.selectionStart != null ? a.selectionStart : null;
    st.el.innerHTML = html();
    brancher();
    monterNewsletter();
    echelle(); requestAnimationFrame(echelle);
    if (dans) { const b = st.el.querySelector('#' + dans); if (b) { b.focus(); if (pos != null && b.setSelectionRange) { try { b.setSelectionRange(pos, pos); } catch (e) { /* champ sans curseur */ } } } }
  }

  window.DashOffres = {
    /** L'élément du module pour ce magasin, gardé d'un rendu du dashboard à l'autre. */
    racine(shop, o) {
      o = o || {};
      if (o.apiBase) { st.api = o.apiBase; }
      // Le nom du magasin arrive avec la liste des magasins : l'aperçu (l'émetteur) se redessine quand il change.
      if (o.nomShop && o.nomShop !== st.nomShop) { st.nomShop = o.nomShop; if (st.el && st.mode !== 'edit') { setTimeout(rendre, 0); } }
      if (o.onCompte) { st.onCompte = o.onCompte; }
      if (o.aller) { st.aller = o.aller; }
      if (!st.el || String(st.shop) !== String(shop)) {
        st.shop = String(shop); st.el = document.createElement('div'); st.el.className = 'of-racine';
        Object.assign(st, { liste: null, n: null, sel: null, mode: null, form: null, msg: null, produits: null, prodErr: null, employes: null, empErr: null, nl: null, ag: agVide() });
        charger(false);
      } else if (st.liste && st.ag.lu && Date.now() - st.ag.lu > (st.ag.d ? 120000 : 15000)) {
        // De retour sur la page (la boîte ouverte entre-temps, par exemple) : le Spécialiste vente se relit.
        st.ag.fil = {}; st.ag.filLu = {}; chargerAgent();
      }
      return st.el;
    },
    relire() { if (st.el) { charger(true); } },
    /** Une offre pré-remplie depuis un e-mail (boite.js) : {nom, description, jour, retrait, client, clientQ, lignes, note, source}. */
    nouvelle(p) {
      if (!st.el || !p) { return; }
      const f = brouillon(null);
      Object.assign(f, { nom: p.nom || '', description: p.description || '', jour: p.jour || '', retrait: p.retrait !== false, client: p.client || null,
        lignes: (p.lignes || []).map(l => ({ idProduit: l.idProduit, nom: l.nom, qte: l.qte, pu: l.pu, remiseValeur: null, remiseMontant: 0, remiseType: null })) });
      st.form = f; st.mode = 'edit'; st.source = p.source || null;
      st.msg = p.note ? { ok: true, texte: p.note } : null;
      st.cli = { type: 'particulier', q: p.clientQ || '', l: null, err: null, enCours: false };
      if (!p.client && p.clientQ) { chercherClients(); }
      rendre();
    },
    /** Ouvre une offre (citée dans un e-mail) : l'onglet « Toutes », l'offre choisie. */
    voir(id) {
      if (!st.el) { return; }
      st.onglet = 'tout'; st.sel = +id; st.mode = null; st.form = null;
      if (st.liste && !st.liste.some(o => o.id === +id)) { st.msg = { ok: false, texte: 'L’offre n° ' + id + ' n’est pas une offre de ce magasin dans TF Buddy.' }; }
      rendre();
    },
  };
})();
