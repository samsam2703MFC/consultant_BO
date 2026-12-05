/* Dashboard magasin › Livraison (03/12/2026 ; maquette panel/docs/maquettes/rail-livraison/, validée par Sam : « ok valide,
 * 1 oui, 2 lire TF Buddy, code-le »). Les quatre onglets de la page Tournées de TF Buddy (panel/client-orders/delivery-routes),
 * une entrée du rail chacun, dans le même ordre :
 *   - TOURNÉES : le jour de livraison, chaque tournée (départ, jours, créneau du jour, heure limite, arrêts, commandes du
 *     jour sur le maximum, active ou non), les fermetures à venir ; une tournée s'ouvre dans un tiroir (l'itinéraire du jour
 *     calculé par TF Buddy, les arrêts dans l'ordre, les horaires, la zone) ; « Nouvelle tournée » : l'assistant de
 *     clients.js (le même que sous « Livré par ») ; « Imprimer le plan » et « Feuille de route » : une page imprimable ;
 *   - SITES DE LIVRAISON : l'adresse, la tournée (la changer déplace le site d'une tournée à l'autre), les bureaux, le temps
 *     sur place ;
 *   - BUREAUX : le site de chaque bureau et la tournée qui en découle ; dessous, ce que clients.js garde de l'ancien onglet
 *     Vendre › Clients › Bureaux (décision 1 : « oui ») — les bureaux en développement, le formulaire d'inscription, les
 *     demandes hors zone, la fiche d'un bureau, « Ajouter un bureau » ;
 *   - CLIENTS DES BUREAUX : chaque personne, son bureau, son département, livrée au bureau ou non, B2B ou bloquée.
 * Tout se lit et s'écrit dans TF Buddy avec le compte du magasin (panel/src/livraison.php : GET /dashboard/livraison,
 * POST /dashboard/livraison/{action}). Sobre : pas de badge, la couleur du texte dit l'état (rouge : à corriger).
 *
 * `window.DashLivraison.racine(shop, {apiBase, page, aller, onCompte, intention})` rend l'élément du module, gardé d'un rendu
 * à l'autre (`page` : tournees | sites | bureaux | membres ; `intention` : le numéro d'une tournée à ouvrir, depuis
 * Commandes) ; `relire()` relit TF Buddy. `onCompte({sites, bureaux})` : les sites sans tournée active et les bureaux sans
 * site, les seuls nombres du rail.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ');
  const fE = n => nf(n, 2) + ' €';
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const dt = s => new Date(s + 'T12:00:00');
  const plus = (s, n) => { const d = dt(s); d.setDate(d.getDate() + n); return ymd(d); };
  const AUJ = () => ymd(new Date());
  const JC = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
  const JL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];   // 1 = lundi … 7 = dimanche
  const court = (s, an) => { if (!/^\d{4}-\d{2}-\d{2}$/.test(String(s || ''))) { return esc(s || '—'); } const d = dt(s); return JC[d.getDay()] + ' ' + s.slice(8, 10) + '/' + s.slice(5, 7) + (an ? '/' + s.slice(0, 4) : ''); };
  const isoJour = s => (dt(s).getDay() + 6) % 7 + 1;
  const duree = m => { m = Math.round(Number(m) || 0); return m >= 60 ? Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0') : m + ' min'; };
  const heureOk = v => /^([01]\d|2[0-3]):[0-5]\d$/.test(String(v || ''));
  const hPlus = (h, min) => { if (!heureOk(h) || min == null) { return null; } const t = (+h.slice(0, 2)) * 60 + (+h.slice(3)) + Math.round(min); return String(Math.floor(t / 60) % 24).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0'); };
  const avantTxt = n => +n === 0 ? 'le jour même' : +n === 1 ? 'la veille' : n + ' jours avant';
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICO = {
    plus: 'M12 5v14M5 12h14', x: 'M18 6L6 18M6 6l12 12',
    imp: 'M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z',
    haut: 'M18 15l-6-6-6 6', bas: 'M6 9l6 6 6-6',
    g: 'M15 18l-6-6 6-6', d: 'M9 18l6-6-6-6',
  };
  // La palette des tournées : celle de l'assistant « Créer une tournée » (clients.js).
  const COULEURS = ['#8d1d2c', '#c8692b', '#e0a526', '#3f7d4e', '#2f6690', '#6b4c9a'];
  const FERMETURES = [['holiday', 'Jour férié'], ['driver', 'Livreur absent'], ['maintenance', 'Entretien'], ['other', 'Autre']];
  const AVANT = [['0', 'le jour même'], ['1', 'la veille'], ['2', '2 jours avant'], ['3', '3 jours avant']];
  const STATUTS = { active: ['Active', 'ml-ok'], pending: ['En attente', 'ml-faible'], inactive: ['Inactive', 'ml-faible'], archived: ['Archivée', 'ml-faible'] };
  const PAGES = ['tournees', 'sites', 'bureaux', 'membres'];
  const PAS = 50;

  const st = { shop: null, api: '../api/cockpit', el: null, page: 'tournees', aller: null, onCompte: null, date: null, D: null, err: null, lecture: false, n: 0,
    sel: null, iti: {}, opt: {}, ajout: { site: '', pos: '' }, mo: null, msg: null, busy: false, q: '', fb: '', lim: PAS, geo: {}, ft: '', fd: '', fx: '', cps: null };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  // Le jeton TF Buddy du magasin (tfb-magasin.js) : les routes /panel/… de TF Buddy n'ouvrent qu'à lui. Le client commun
  // (DashTfb.client ; 03/12/2026, audit des doublons, partie B).
  const C = window.DashTfb.client(st);
  const lire = C.get, envoyer = C.post;

  /** Relit le jour choisi ; `frais` : après une écriture (les itinéraires calculés ne valent plus). */
  function charger(frais) {
    const n = ++st.n;
    if (frais) { st.iti = {}; st.opt = {}; }
    st.lecture = true; rendre();
    return lire('/dashboard/livraison', { date: st.date }).then(d => { if (n === st.n) { st.D = d; st.err = null; compter(); } })
      .catch(e => { if (n === st.n) { st.err = e.message; } })
      .finally(() => { if (n === st.n) { st.lecture = false; rendre(); const t = st.sel && tDe(st.sel); if (t && t.roule && t.sites.length) { itineraire(t.id); } } });
  }
  /** Le rail : les sites sans tournée active, les bureaux sans site. */
  function compter() {
    const D = st.D;
    if (!st.onCompte || !D || !D.ok) { return; }
    st.onCompte({ sites: sitesSansTournee().length, bureaux: D.bureaux.filter(b => !b.site).length });
  }
  /** Une écriture depuis une fenêtre : la fenêtre se ferme si TF Buddy accepte, sinon elle dit pourquoi. */
  function ecrireMo(action, corps, texte, garder) {
    const m = st.mo; m.busy = true; m.err = null; rendre();
    return envoyer('/dashboard/livraison/' + action, Object.assign({ date: st.date }, corps)).then(d => {
      if (!garder) { st.mo = null; } else { m.busy = false; }
      st.msg = d && d.avertissement ? { err: d.avertissement } : texte ? { texte } : null;
      return charger(true);
    }).catch(e => { if (st.mo === m) { m.busy = false; m.err = e.message; } if (e.corps && e.corps.relire) { charger(true); } else { rendre(); } });
  }
  /** Une écriture depuis la page (un choix dans une liste). */
  function ecrire(action, corps, texte) {
    st.busy = true; st.msg = null; rendre();
    return envoyer('/dashboard/livraison/' + action, Object.assign({ date: st.date }, corps)).then(d => { st.msg = d && d.avertissement ? { err: d.avertissement } : texte ? { texte } : null; return charger(true); })
      .catch(e => { st.msg = { err: e.message }; return charger(true); }).finally(() => { st.busy = false; rendre(); });
  }

  /* ── Ce que les pages se demandent ──────────────────────────────────────────────────────────────────────────── */
  const tDe = id => st.D && st.D.ok ? st.D.tournees.find(t => t.id === +id) || null : null;
  const sDe = id => st.D && st.D.ok ? st.D.sites.find(s => s.id === +id) || null : null;
  const bDe = id => st.D && st.D.ok ? st.D.bureaux.find(b => b.id === +id) || null : null;
  const mDe = id => st.D && st.D.ok ? st.D.membres.find(x => x.id === +id) || null : null;
  const tourneesDuSite = sid => st.D.tournees.filter(t => t.sites.includes(sid));
  /** La tournée d'un site : la première active ; à défaut, une inactive. */
  const tourneeDuSite = sid => { const L = tourneesDuSite(sid); return L.find(t => t.actif) || L[0] || null; };
  const sitesSansTournee = () => st.D.sites.filter(s => !st.D.tournees.some(t => t.actif && t.sites.includes(s.id)));
  const horaireDuJour = t => t.horaires.find(h => h.jour === isoJour(st.date)) || null;
  /** Les créneaux du jour regardé (un jour peut en avoir plusieurs, 04/12/2026) : « 11:30 – 12:30, 17:00 – 18:00 ». */
  const creneauxDuJour = t => t.horaires.filter(h => h.jour === isoJour(st.date)).map(h => h.de + ' – ' + h.a).join(', ');
  const nomPersonne = x => [x.prenom, x.nom].filter(Boolean).join(' ') || x.societe || 'Client ' + x.id;
  const adresse = s => [s.adresse, [s.cp, s.ville].filter(Boolean).join(' ')].filter(x => String(x || '').trim()).join(', ');
  const qui = t => [t.vehicule, t.livreur].filter(Boolean).join(' · ');
  const joursHtml = L => `<span class="jours">${'LMMJVSD'.split('').map((x, i) => L.includes(i + 1) ? `<b>${x}</b>` : `<span>${x}</span>`).join('')}</span>`;
  const leJour = () => st.date === AUJ() ? 'aujourd’hui' : st.date === plus(AUJ(), 1) ? 'demain' : 'le ' + court(st.date);
  const statut = s => { const x = STATUTS[s] || [s || '—', 'ml-faible']; return `<span class="${x[1]}">${esc(x[0])}</span>`; };

  /* ── Le haut de chaque page ─────────────────────────────────────────────────────────────────────────────────── */
  function message() {
    return st.msg ? `<div class="lv-msg ${st.msg.err ? 'ml-ko' : 'ml-ok'}">${esc(st.msg.err || st.msg.texte)}</div>` : '';
  }
  /** TF Buddy ne donne pas les tournées : pourquoi, et la connexion du compte du magasin si c'est elle qui manque. */
  function refus() {
    const D = st.D || {};
    const texte = st.err ? st.err : D.texte || ('TF Buddy ne donne pas les tournées du magasin' + (D.motif ? ' (' + D.motif + ')' : '') + '.');
    return C.refus(texte, D.refus || st.err, `
      <p class="lv-aide">Les tournées, les sites de livraison, les bureaux et leurs personnes se lisent et s’écrivent dans TF Buddy avec le compte du magasin (téléphone, PIN, code SMS), comme Vendre › Clients.</p>`, 'lv');
  }
  const noteHub = () => st.D.hub && !st.D.hub.ok ? `<div class="lv-msg ml-ko">${esc(st.D.hub.motif || 'Les horaires, les fermetures et les personnes ne se lisent pas.')}</div>` : '';

  /* ── Tournées ───────────────────────────────────────────────────────────────────────────────────────────────── */
  function pageTournees() {
    const D = st.D, T = D.tournees, act = T.filter(t => t.actif);
    const arrets = new Set(); act.forEach(t => t.sites.forEach(s => arrets.add(s)));
    const affect = new Set(D.affectations.filter(a => a.tournee > 0).map(a => a.commande));
    const total = new Set(D.commandes.map(c => c.id).concat(Array.from(affect))).size, sans = D.commandes.filter(c => !affect.has(c.id)).length;
    const cmd = !total ? 'aucune commande à livrer' : `${nf(total)} ${pl(total, 'commande', 'commandes')} à livrer, ` + (sans ? `<span class="ml-ko">${nf(sans)} sans tournée</span> <button type="button" class="linklike" data-act="aller-commandes">les placer : Commandes</button>` : pl(total, 'affectée', 'toutes affectées'));
    // Les résumés en texte courant, sans <b> (05/12/2026, audit complet, part 6, D5) : le poids ne marque pas une valeur.
    const res = `<div class="ml-res">${nf(act.length)} ${pl(act.length, 'tournée active', 'tournées actives')} · ${nf(arrets.size)} ${pl(arrets.size, 'arrêt', 'arrêts')} · ${leJour()} : ${cmd}</div>`;
    const ligne = t => {
      const hj = horaireDuJour(t), h0 = hj || t.horaires[0] || null;
      const creneau = !t.horaires.length ? (D.hub.ok && t.actif ? '<span class="ml-ko">horaires à donner</span>' : '<span class="ml-faible">—</span>')
        : !t.actif ? '<span class="ml-faible">—</span>' : t.ferme ? '<span class="ml-ko">fermée ce jour</span>' : !t.roule ? '<span class="ml-faible">ne roule pas ce jour</span>'
        : hj ? esc(creneauxDuJour(t)) : '<span class="ml-ko">pas d’horaire ce jour</span>';
      const cmdT = !t.roule ? '<span class="ml-faible">—</span>' : t.max ? `<span class="${t.commandes > t.max ? 'ml-ko' : ''}">${nf(t.commandes)} / ${nf(t.max)}</span>` : nf(t.commandes);
      return `<tr class="row-link${st.sel === t.id ? ' is-sel' : ''}" data-act="t-ouvrir" data-id="${t.id}"><td><div class="nom"><i style="background:${esc(t.couleur)}"></i><div>${esc(t.nom)}<span class="sub">${esc(qui(t) || 'ni véhicule ni livreur')}</span></div></div></td>
        <td>${esc(t.depart || '—')}</td><td>${joursHtml(t.jours)}</td><td>${creneau}</td><td>${h0 && h0.limite ? esc(h0.limite + ' ' + avantTxt(h0.avant)) : '<span class="ml-faible">—</span>'}</td>
        <td class="num">${t.sites.length ? nf(t.sites.length) : '<span class="ml-faible">0</span>'}</td><td class="num">${cmdT}</td><td>${t.actif ? '<span class="ml-ok">Active</span>' : '<span class="ml-faible">Inactive</span>'}</td></tr>`;
    };
    const liste = T.length ? `<div class="table-scroll"><table class="ds-table"><thead><tr><th>Tournée</th><th>Départ</th><th>Jours</th><th>Créneau</th><th>Commander avant</th><th class="num">Arrêts</th><th class="num">Commandes ce jour</th><th>État</th></tr></thead><tbody>${T.map(ligne).join('')}</tbody></table></div>`
      : '<div class="lv-vide">Aucune tournée dans TF Buddy pour ce magasin. « Nouvelle tournée » en crée une, avec ses horaires et ses arrêts.</div>';
    const F = D.fermetures.filter(f => f.date >= AUJ());
    const ferm = !D.hub.ok ? '' : `<section class="card"><h2>Fermetures à venir</h2>${F.length ? `<div class="table-scroll"><table class="ds-table lv-court"><thead><tr><th>Date</th><th>Tournée</th><th>Raison</th></tr></thead><tbody>${F.map(f => {
        const t = f.tournee ? tDe(f.tournee) : null, type = (FERMETURES.find(x => x[0] === f.type) || [0, 'Autre'])[1];
        return `<tr class="row-link" data-act="f-ouvrir" data-id="${f.id}"><td>${court(f.date, true)}</td><td>${f.tournee ? esc(t ? t.nom : 'Tournée ' + f.tournee) : 'Toutes'}</td><td>${esc(type + (f.raison ? ' · ' + f.raison : ''))}</td></tr>`; }).join('')}</tbody></table></div>`
        : '<div class="lv-vide">Aucune. Un jour férié, un livreur absent, un entretien : la tournée ne roule pas ce jour-là, le webshop ne le propose pas.</div>'}
      <div class="pied"><button type="button" class="linklike" data-act="f-ajouter">Ajouter une fermeture</button></div></section>`;
    return `<div class="ml-tete"><label class="ml-champ">Jour de livraison <button type="button" class="btn btn--sm btn--icon" data-act="jour" data-v="-1" aria-label="Jour précédent">${SVG(ICO.g)}</button><input type="date" id="lv-date" value="${esc(st.date)}"><button type="button" class="btn btn--sm btn--icon" data-act="jour" data-v="1" aria-label="Jour suivant">${SVG(ICO.d)}</button></label>
        ${st.date !== AUJ() ? '<button type="button" class="linklike" data-act="jour" data-v="0">aujourd’hui</button>' : ''}<span class="sp"></span>
        <button type="button" class="btn" data-act="plan"${T.some(t => t.roule) ? '' : ' disabled title="Aucune tournée ne roule ce jour-là"'}>${SVG(ICO.imp)}Imprimer le plan</button>
        <button type="button" class="btn btn--primary" data-act="t-nouvelle"${window.DashClients ? '' : ' disabled'}>${SVG(ICO.plus)}Nouvelle tournée</button></div>
      ${res}${noteHub()}<section class="card">${liste}</section>${ferm}${st.sel ? tiroir() : ''}`;
  }
  /** Les arrêts d'une tournée dans l'ordre : celui de l'itinéraire calculé, sinon celui de TF Buddy. */
  function arretsDe(t, I) {
    const L = t.sites.map(sDe).filter(Boolean);
    if (!I || !I.ok || !I.arrets.length) { return L.map(s => ({ s, a: null })); }
    const vus = new Set(), out = [];
    I.arrets.forEach(a => { const s = L.find(x => x.id === a.id); if (s && !vus.has(s.id)) { vus.add(s.id); out.push({ s, a }); } });
    L.forEach(s => { if (!vus.has(s.id)) { out.push({ s, a: null }); } });
    return out;
  }
  const bureauxDuSite = s => s.bureaux.map(bDe).filter(Boolean);
  const commandesDuSite = (t, s) => st.D.affectations.filter(a => a.tournee === t.id && a.site === s.id);
  function tiroir() {
    const t = tDe(st.sel);
    if (!t) { return ''; }
    const I = st.iti[t.id + '|' + st.date] || null, hj = horaireDuJour(t);
    const sous = `Départ ${esc(t.depart || '—')} ${t.depot ? 'de ' + esc(t.depot) : 'du magasin'}${t.retour ? ', retour au magasin' : ''}${qui(t) ? ' · ' + esc(qui(t)) : ''} · ${joursHtml(t.jours)}`;
    const nb = (v, u, d) => v == null ? '—' : nf(v, d || 0) + (u ? ' ' + u : '');
    const fin = I && I.ok ? hPlus(I.depart || t.depart, I.total != null ? I.total : I.minutes) : null;
    const jourT = (st.date === AUJ() ? 'Aujourd’hui, ' : '') + JL[dt(st.date).getDay()] + ' ' + st.date.slice(8, 10) + '/' + st.date.slice(5, 7);
    const etat = !t.actif ? 'La tournée est inactive : le webshop ne la propose pas.' : t.ferme ? 'La tournée est fermée ce jour-là.' : !t.roule ? 'La tournée ne roule pas ce jour-là.' : '';
    const iti = !t.sites.length ? '<p class="lv-aide">La tournée n’a pas encore d’arrêt : ses sites se choisissent dans Livraison › Sites de livraison.</p>'
      : I && I.lecture ? '<p class="lv-aide">TF Buddy calcule l’itinéraire…</p>'
      : I && I.err ? `<p class="lv-aide ml-ko">${esc(I.err)}</p>`
      : I && I.ok ? `<div class="ml-kv"><div>Distance<b>${nb(I.km, 'km', 1)}</b></div><div>Trajet<b>${I.minutes == null ? '—' : duree(I.minutes)}</b></div><div>${t.retour ? 'Retour' : 'Fin'}<b>${fin || '—'}</b></div><div>Coût<b>${I.cout == null ? '—' : fE(I.cout)}</b></div></div>
          ${I.attente ? `<p class="lv-aide">Dont ${duree(I.attente)} d’attente avant les créneaux.</p>` : ''}${I.complet === false ? '<p class="lv-aide">Des jours où la tournée roule n’ont pas encore d’horaire.</p>' : ''}`
      : `<p class="lv-aide">${etat ? esc(etat) + ' ' : ''}« Calculer l’itinéraire » : distance, trajet, heure de ${t.retour ? 'retour' : 'fin'} et coût, par TF Buddy (Google). Rien n’est enregistré.</p>`;
    const A = arretsDe(t, I), nA = t.sites.length, off = st.busy ? ' disabled' : '';
    // Les arrêts se réordonnent, se retirent de cette tournée seulement, s'ajoutent à une position (04/12/2026, audit A,
    // gênant 4) : chaque geste renvoie la tournée entière à TF Buddy (`wizard`), avec les arrêts lus. « commandes » : la fiche
    // de production du bureau à ce site (ses commandes du jour, l'original de TF Buddy ; gênant 6).
    const btnA = (act, i, ico, lib, non) => `<button type="button" class="btn btn--sm btn--icon" data-act="${act}" data-v="${i}" aria-label="${esc(lib)}" title="${esc(lib)}"${non || st.busy ? ' disabled' : ''}>${SVG(ICO[ico])}</button>`;
    const arrets = A.length ? `<table class="lv-arrets"><thead><tr><th></th><th>Site</th><th>Bureau</th><th class="num">Arrivée</th><th class="num">Commandes</th><th></th></tr></thead><tbody>${A.map((x, i) => {
        const B = bureauxDuSite(x.s), n = commandesDuSite(t, x.s).length, k = t.sites.indexOf(x.s.id);
        const bur = B.length ? B.map(b => `${esc(b.nom)} <button type="button" class="linklike lv-doc" data-act="a-doc" data-b="${b.id}" data-s="${x.s.id}" title="La fiche de production du bureau : ses commandes du ${esc(court(st.date))}">commandes</button>`).join('<br>') : '<span class="ml-faible">—</span>';
        return `<tr><td class="ml-faible">${i + 1}</td><td>${esc(x.s.nom)}<span class="sub">${esc(adresse(x.s))}</span></td><td>${bur}</td>
          <td class="num">${x.a && x.a.arrivee ? `<span class="${x.a.retard ? 'ml-ko' : ''}">${esc(x.a.arrivee)}</span>` : '—'}</td><td class="num">${n ? nf(n) : '<span class="ml-faible">0</span>'}</td>
          <td class="lv-a-act">${k < 0 ? '' : btnA('a-haut', k, 'haut', 'Monter ' + x.s.nom, k === 0) + btnA('a-bas', k, 'bas', 'Descendre ' + x.s.nom, k === nA - 1) + btnA('a-retirer', k, 'x', 'Retirer ' + x.s.nom + ' de cette tournée')}</td></tr>`; }).join('')}</tbody></table>` : '<p class="lv-aide">Aucun arrêt.</p>';
    const libres = st.D.sites.filter(s => s.actif && !t.sites.includes(s.id)).sort((a, b) => a.nom.localeCompare(b.nom, 'fr'));
    const ajout = !t.actif ? '' : `<div class="lv-a-ajout"><label class="ml-champ"><select id="lv-a-site" aria-label="Site à ajouter"${off}><option value="">Ajouter un site existant…</option>${libres.map(s => `<option value="${s.id}"${String(st.ajout.site) === String(s.id) ? ' selected' : ''}>${esc(s.nom + (s.ville ? ' · ' + s.ville : ''))}</option>`).join('')}</select></label>
        <label class="ml-champ"><select id="lv-a-pos" aria-label="Position"${off}><option value="">à la fin</option>${t.sites.map((x, i) => `<option value="${i}"${String(st.ajout.pos) === String(i) ? ' selected' : ''}>avant le ${i + 1}${i ? 'e' : 'er'} arrêt</option>`).join('')}</select></label>
        <button type="button" class="btn btn--sm" data-act="a-ajouter"${st.ajout.site && !st.busy ? '' : ' disabled'}>Ajouter</button></div>`;
    const O = st.opt[t.id + '|' + st.date] || null;
    const optim = nA < 3 ? '' : !O ? `<p class="lv-aide"><button type="button" class="linklike" data-act="a-optimiser"${off}>Optimiser l’ordre</button> : TF Buddy (Google) cherche l’ordre le plus court ; rien n’est enregistré tant que vous ne l’appliquez pas.</p>`
      : O.lecture ? '<p class="lv-aide">TF Buddy cherche l’ordre le plus court…</p>'
      : O.err ? `<p class="lv-aide ml-ko">${esc(O.err)}</p>`
      : !O.ordre ? '<p class="lv-aide">L’ordre actuel est déjà le plus court selon TF Buddy.</p>'
      : `<div class="lv-opt"><p>Ordre proposé par TF Buddy : ${O.ordre.map((id, i) => esc((i + 1) + '. ' + ((sDe(id) || {}).nom || 'site ' + id))).join(' · ')}${O.km != null ? ` <span class="ml-faible">· ${nf(O.km, 1)} km${I && I.ok && I.km != null ? ' au lieu de ' + nf(I.km, 1) + ' km' : ''}${O.minutes != null ? ', ' + duree(O.minutes) + ' de trajet' : ''}</span>` : ''}</p>
          <div class="acts"><button type="button" class="btn btn--sm btn--primary" data-act="a-appliquer"${off}>Appliquer cet ordre</button><button type="button" class="btn btn--sm btn--ghost" data-act="a-garder"${off}>Garder l’ordre actuel</button></div></div>`;
    const hor = t.horaires.length ? `<table><thead><tr><th>Jour</th><th>Créneau</th><th>Commander avant</th><th class="num">Commandes max.</th></tr></thead><tbody>${t.horaires.map(h => `<tr${hj && h.jour === hj.jour ? ' class="lv-jour"' : ''}><td>${JOURS[h.jour - 1]}</td><td>${esc(h.de + ' – ' + h.a)}</td><td>${esc(h.limite ? h.limite + ' ' + avantTxt(h.avant) : '—')}</td><td class="num">${h.max ? nf(h.max) : '—'}</td></tr>`).join('')}</tbody></table>`
      : `<p class="lv-aide${st.D.hub.ok && t.actif ? ' ml-ko' : ''}">${st.D.hub.ok ? 'Aucun horaire : la tournée ne propose pas de créneau aux clients. « Modifier » pour les donner.' : 'Les horaires ne se lisent pas.'}</p>`;
    const zone = [t.codes || 'aucun code postal', [t.maxCommandes ? nf(t.maxCommandes) + ' commandes' : 'sans maximum de commandes', t.maxBureaux ? nf(t.maxBureaux) + ' bureaux au plus' : ''].filter(Boolean).join(', '),
      t.coutFixe || t.coutKm ? fE(t.coutFixe || 0) + ' + ' + fE(t.coutKm || 0) + ' le km' : 'sans coût'].join(' · ');
    return `<div class="ml-fond" data-act="t-fermer-fond"></div><aside class="ml-tir" aria-label="${esc(t.nom)}"><button type="button" class="btn btn--sm btn--icon x" data-act="t-fermer" aria-label="Fermer">${SVG(ICO.x)}</button>
      <div><h3><i style="background:${esc(t.couleur)}"></i>${esc(t.nom)}</h3><div class="sous">${sous}</div></div>
      <div class="acts"><button type="button" class="btn" data-act="t-modifier" data-id="${t.id}">Modifier</button><button type="button" class="btn${I && I.lecture ? ' is-busy' : ''}" data-act="t-iti" data-id="${t.id}"${t.sites.length && !(I && I.lecture) ? '' : ' disabled'}>${I && I.ok ? 'Recalculer' : 'Calculer l’itinéraire'}</button>
        <button type="button" class="btn" data-act="t-feuille" data-id="${t.id}">${SVG(ICO.imp)}Feuille de route</button></div>
      <div><h4>${esc(jourT)}</h4>${iti}</div>
      ${st.msg ? message() : ''}<div><h4>Les arrêts, dans l’ordre</h4>${arrets}${ajout}${optim}</div>
      <div><h4>Horaires</h4>${hor}</div>
      <div class="ligne"><h4>Zone et limites</h4>${esc(zone)}</div></aside>`;
  }
  function ouvrirTournee(id) {
    const t = tDe(id);
    if (!t) { return; }
    st.sel = t.id; rendre();
    if (t.roule && t.sites.length) { itineraire(t.id); }
  }
  function itineraire(id, force) {
    const k = id + '|' + st.date, x = st.iti[k];
    if (x && !force && (x.lecture || x.ok || x.err)) { return; }
    st.iti[k] = { lecture: true }; rendre();
    envoyer('/dashboard/livraison/itineraire', { tournee: id, date: st.date })
      .then(d => { st.iti[k] = d.ok ? Object.assign({ ok: true }, d.itineraire) : { err: d.texte || d.motif || 'L’itinéraire ne se calcule pas.' }; })
      .catch(e => { st.iti[k] = { err: e.message }; }).finally(rendre);
  }
  /** « Optimiser l'ordre » : l'ordre le plus court selon TF Buddy (preview optimize=1), sans rien enregistrer. */
  function optimiser(id) {
    const k = id + '|' + st.date;
    st.opt[k] = { lecture: true }; rendre();
    envoyer('/dashboard/livraison/itineraire', { tournee: id, date: st.date, optimiser: 1 })
      .then(d => { st.opt[k] = d.ok ? { ok: true, ordre: d.ordre || null, avant: d.avant || [], km: d.itineraire.km, minutes: d.itineraire.minutes } : { err: d.texte || d.motif || 'L’ordre ne se calcule pas.' }; })
      .catch(e => { st.opt[k] = { err: e.message }; }).finally(rendre);
  }
  /** Les arrêts d'une tournée dans un nouvel ordre : un seul envoi, avec les arrêts lus (TF Buddy a changé : la page se relit). */
  function ecrireArrets(t, ordre, texte) {
    st.ajout = { site: '', pos: '' };
    return ecrire('arrets', { tournee: t.id, avant: t.sites.slice(), ordre }, texte);
  }
  /** « commandes » d'un bureau : sa fiche de production du jour, l'original de TF Buddy, dans l'aperçu commun. */
  function ficheBureau(t, b, s) {
    if (!window.DashDoc) { return; }
    window.DashDoc.ouvrir({ url: st.api + '/dashboard/preparation/document?' + new URLSearchParams({ shop: st.shop, date: st.date, type: 'bureau-commandes', tournee: t.id, bureau: b, site: s }).toString(),
      entetes: C.entetes, titre: 'Commandes du bureau · ' + ((bDe(b) || {}).nom || 'bureau ' + b), original: true, err: m => { st.msg = { err: m }; rendre(); } });
  }
  /** « Modifier » : tous les réglages de la tournée dans TF Buddy, ses horaires jour par jour (plusieurs créneaux par jour). */
  function ouvrirModifier(t) {
    const H = {};
    for (let j = 1; j <= 7; j++) {
      const L = t.horaires.filter(x => x.jour === j).map(h => ({ id: h.id, de: h.de, a: h.a, lim: h.limite, avant: String(h.avant), cap: h.max == null ? '' : String(h.max) }));
      H[j] = L.length ? L : [creneauVide()];
    }
    const txt = v => v == null ? '' : String(v);
    ouvrir('tournee', { name: t.nom, short_name: t.court, start_time: t.depart, color: t.couleur, vehicle: t.vehicule, driver: t.livreur, depot_address: t.depot, return_to_depot: t.retour, active: t.actif,
      postcodes: t.codes, max_orders: txt(t.maxCommandes), max_offices: txt(t.maxBureaux), base_cost: t.coutFixe ? txt(t.coutFixe).replace('.', ',') : '', cost_per_km: t.coutKm ? txt(t.coutKm).replace('.', ',') : '' },
      { id: t.id, jours: t.jours.slice(), h: H });
  }
  const creneauVide = () => ({ id: 0, de: '', a: '', lim: '', avant: '1', cap: '' });
  function validerTournee(m) {
    const f = m.f;
    if (!String(f.name || '').trim()) { return 'Le nom de la tournée est attendu.'; }
    if (!heureOk(f.start_time)) { return 'L’heure de départ du magasin est attendue (11:15).'; }
    if (!m.jours.length) { return 'Cochez au moins un jour où la tournée roule.'; }
    if (st.D.hub.ok) {
      for (const j of m.jours) {
        const P = [];
        for (const H of m.h[j]) {
          if (!H.de && !H.a && !H.lim) { continue; }
          if (!heureOk(H.de) || !heureOk(H.a) || !heureOk(H.lim)) { return JOURS[j - 1] + ' : le créneau (de, à) et l’heure limite de commande, ou rien.'; }
          if (H.de >= H.a) { return JOURS[j - 1] + ' : le début du créneau doit précéder sa fin.'; }
          if (H.cap && !/^\d+$/.test(String(H.cap).trim())) { return JOURS[j - 1] + ' : un nombre entier de commandes au plus.'; }
          P.push(H);
        }
        P.sort((x, y) => x.de < y.de ? -1 : 1);
        for (let i = 1; i < P.length; i++) { if (P[i].de < P[i - 1].a) { return JOURS[j - 1] + ' : deux créneaux se chevauchent (' + P[i - 1].de + '–' + P[i - 1].a + ' et ' + P[i].de + '–' + P[i].a + ').'; } }
      }
    }
    for (const [k, l] of [['max_orders', 'le nombre de commandes'], ['max_offices', 'le nombre de bureaux']]) { const v = String(f[k] || '').trim(); if (v && !(/^\d+$/.test(v) && +v >= 1)) { return 'Un nombre entier, 1 ou plus, pour ' + l + '.'; } }
    for (const [k, l] of [['base_cost', 'le coût fixe'], ['cost_per_km', 'le coût au km']]) { const v = String(f[k] || '').trim().replace(',', '.'); if (v && !/^\d+(\.\d+)?$/.test(v)) { return 'Un montant en euros pour ' + l + ' (5,00).'; } }
    return null;
  }
  function fenTournee(m) {
    const f = m.f, t = tDe(m.id);
    // Un jour peut avoir plusieurs créneaux (04/12/2026, audit A, bloquant 3) : une ligne par créneau, « + créneau » en ajoute un.
    const lig = JOURS.map((l, i) => { const j = i + 1, on = m.jours.includes(j), off = on && st.D.hub.ok ? '' : ' disabled';
      return m.h[j].map((H, n) => { const d = `data-hj="${j}" data-hi="${n}"`, idp = `lv-h-${j}-${n}-`;
        return `<tr class="${on ? '' : 'is-off'}${n ? ' lv-h-plus' : ''}"><td>${n ? '' : l}</td><td>${n ? '' : `<input type="checkbox" id="lv-h-${j}-on" data-hj="${j}" data-k="on"${on ? ' checked' : ''} aria-label="${l} : la tournée roule">`}</td>
        <td><input type="time" id="${idp}de" ${d} data-k="de" value="${esc(H.de)}"${off} aria-label="${l}, créneau ${n + 1} : de"></td><td><input type="time" id="${idp}a" ${d} data-k="a" value="${esc(H.a)}"${off} aria-label="${l}, créneau ${n + 1} : à"></td>
        <td><input type="time" id="${idp}lim" ${d} data-k="lim" value="${esc(H.lim)}"${off} aria-label="${l}, créneau ${n + 1} : commander avant"></td>
        <td><select id="${idp}avant" ${d} data-k="avant"${off}>${AVANT.map(([v, x]) => `<option value="${v}"${String(H.avant) === v ? ' selected' : ''}>${x}</option>`).join('')}</select></td>
        <td><input type="number" min="1" id="${idp}cap" ${d} data-k="cap" value="${esc(H.cap)}" placeholder="—"${off}></td>
        <td>${!on || !st.D.hub.ok ? '' : n ? `<button type="button" class="linklike" data-act="h-moins" data-v="${j}|${n}">retirer</button>` : m.h[j].length < 6 ? `<button type="button" class="linklike" data-act="h-plus" data-v="${j}">+ créneau</button>` : ''}</td></tr>`; }).join(''); }).join('');
    const corps = `<div class="lv-form2">${champ('name', 'Nom de la tournée', { requis: true, max: 160 })}${champ('short_name', 'Nom court', { aide: 'sur la feuille de route', max: 40 })}
        ${champ('start_time', 'Départ du magasin', { requis: true, type: 'time' })}
        <div class="lv-champ"><span>Couleur</span><span class="lv-coul">${COULEURS.concat(COULEURS.includes(f.color) ? [] : [f.color]).map(c => `<button type="button" class="${f.color === c ? 'is-on' : ''}" style="background:${esc(c)}" data-act="couleur" data-v="${esc(c)}" aria-label="Couleur ${esc(c)}"></button>`).join('')}</span></div>
        ${champ('vehicle', 'Véhicule', { aide: 'Camionnette 1', max: 120 })}${champ('driver', 'Livreur', { aide: 'Prénom', max: 120 })}
        ${champ('depot_address', 'Adresse de départ', { plein: true, aide: 'L’adresse du magasin', max: 500 })}
        ${champ('return_to_depot', 'Retour au magasin en fin de tournée', { type: 'case' })}${champ('active', 'Active : proposée aux clients du webshop', { type: 'case' })}</div>
      <div class="lv-h">Jours et horaires</div>
      ${st.D.hub.ok ? '' : '<p class="lv-aide ml-ko">Les horaires ne se lisent pas : seuls les jours changent ici.</p>'}
      <div class="table-scroll"><table class="lv-thor"><thead><tr><th>Jour</th><th>Roule</th><th>Créneau : de</th><th>à</th><th>Commander avant</th><th>Le</th><th>Commandes max.</th><th></th></tr></thead><tbody>${lig}</tbody></table></div>
      ${m.jours.length > 1 && st.D.hub.ok ? `<p class="lv-aide"><button type="button" class="linklike" data-act="recopier">Recopier ${JOURS[Math.min.apply(null, m.jours) - 1].toLowerCase()} sur les jours cochés</button> · un jour sans heure reste sans horaire.</p>` : ''}
      <div class="lv-h">Zone, limites et coûts</div>
      <div class="lv-form2">${champ('postcodes', 'Codes postaux desservis', { plein: true, aide: '6000, 6040, 6041' })}<div class="lv-geo lv-cps plein" id="lv-cps">${cpsBloc()}</div>
        ${champ('max_orders', 'Commandes au plus, par tournée', { type: 'number' })}${champ('max_offices', 'Bureaux au plus', { type: 'number' })}
        ${champ('base_cost', 'Coût fixe (€)', { aide: '5,00' })}${champ('cost_per_km', 'Coût au km (€)', { aide: '0,50' })}</div>`;
    const retirer = `<button type="button" class="btn btn--ghost lv-danger" data-act="t-effacer"${m.busy ? ' disabled' : ''}>Retirer la tournée</button>`;
    return fenetre('Modifier · ' + (t ? t.nom : 'la tournée'), corps, pied('Enregistrer', 'tournee-ok', retirer), true);
  }
  // Les codes postaux proposés par TF Buddy pendant la saisie (04/12/2026, lot 4, audit A confort 24) : la route des codes de
  // l'assistant « Nouvelle tournée » (clients_panel.php) ; un clic remplace le code en cours de frappe.
  const cpEnCours = v => { const p = String(v || '').split(/[,;\s]+/); return p[p.length - 1] || ''; };
  function cpsBloc() {
    const L = st.cps && st.cps.liste ? st.cps.liste : [], f = st.mo && st.mo.f ? st.mo.f : {};
    const deja = new Set(String(f.postcodes || '').split(/[,;\s]+/).filter(Boolean));
    return L.filter(c => !deja.has(c.cp) || c.cp === cpEnCours(f.postcodes)).slice(0, 8).map(c => `<button type="button" data-act="cp" data-v="${esc(c.cp)}">${esc(c.cp)}${c.ville ? ' ' + esc(c.ville) : ''}</button>`).join('');
  }
  function cpsMaj() { const el = st.el && st.el.querySelector('#lv-cps'); if (el) { el.innerHTML = cpsBloc(); } }
  let tCps = null;
  function cpsChercher(v) {
    clearTimeout(tCps);
    const q = cpEnCours(v);
    if (!/^\d{2,4}$/.test(q)) { st.cps = null; cpsMaj(); return; }
    tCps = setTimeout(() => { lire('/dashboard/clients/tournees/codes', { q }).then(d => { st.cps = { liste: d.ok ? d.codes || [] : [] }; cpsMaj(); }).catch(() => { st.cps = null; cpsMaj(); }); }, 300);
  }
  function cpChoisir(cp) {
    const m = st.mo; if (!m) { return; }
    const p = String(m.f.postcodes || '').split(/[,;\s]+/).filter(Boolean);
    if (p.length && /^\d{2,4}$/.test(p[p.length - 1]) && p[p.length - 1] !== cp && cp.startsWith(p[p.length - 1])) { p.pop(); }
    if (!p.includes(cp)) { p.push(cp); }
    m.f.postcodes = p.join(', ') + ', '; st.cps = null; rendre();
    const i = st.el.querySelector('#lv-c-postcodes'); if (i) { i.focus(); i.setSelectionRange(i.value.length, i.value.length); }
  }
  function enregistrerTournee() {
    const m = st.mo, f = m.f, err = validerTournee(m);
    if (err) { m.err = err; rendre(); return; }
    const tournee = { name: String(f.name).trim(), short_name: f.short_name, start_time: f.start_time, weekdays: m.jours.slice().sort((a, b) => a - b), color: f.color, vehicle: f.vehicle, driver: f.driver,
      depot_address: f.depot_address, return_to_depot: !!f.return_to_depot, active: !!f.active, postcodes: f.postcodes, max_orders: String(f.max_orders || '').trim(), max_offices: String(f.max_offices || '').trim(),
      base_cost: String(f.base_cost || '').trim(), cost_per_km: String(f.cost_per_km || '').trim() };
    const corps = { id: m.id, tournee };
    // Chaque créneau part avec son numéro (s'il en a un) : TF Buddy le modifie au lieu d'en créer un autre.
    if (st.D.hub.ok) { corps.horaires = [].concat.apply([], tournee.weekdays.map(j => m.h[j].map(H => Object.assign(H.id ? { id: H.id } : {}, { weekday: j, start_time: H.de, end_time: H.a, cutoff_time: H.lim, cutoff_days_before: H.avant, capacity: String(H.cap || '').trim() })))); }
    ecrireMo('tournee', corps, 'Tournée « ' + tournee.name + ' » enregistrée dans TF Buddy.');
  }
  /** Une fermeture : un jour où une tournée (ou toutes) ne roule pas. */
  function fenFermeture(m) {
    const T = [['', 'Toutes les tournées']].concat(st.D.tournees.map(t => [t.id, t.nom + (t.actif ? '' : ' (inactive)')]));
    const corps = `<div class="lv-form2">${champ('date', 'Date', { requis: true, type: 'date' })}${champ('tournee', 'Tournée', { choix: T })}${champ('type', 'Type', { choix: FERMETURES })}${champ('raison', 'Raison', { requis: true, aide: 'Noël, entretien du véhicule…', max: 500 })}</div>
      <p class="lv-aide">Ce jour-là, la tournée ne roule pas et le webshop ne le propose pas. TF Buddy refuse une fermeture si des commandes sont déjà affectées à la tournée ce jour-là.</p>`;
    const retirer = m.id ? `<button type="button" class="btn btn--ghost lv-danger" data-act="f-effacer"${m.busy ? ' disabled' : ''}>Retirer la fermeture</button>` : '';
    return fenetre(m.id ? 'La fermeture' : 'Ajouter une fermeture', corps, pied(m.id ? 'Enregistrer' : 'Ajouter', 'f-ok', retirer));
  }
  /** « Nouvelle tournée » : l'assistant en quatre étapes de clients.js, seul (sans bureau en cours) ; les arrêts proposés :
   *  les sites sans tournée active. */
  function nouvelleTournee() {
    if (!window.DashClients || !window.DashClients.nouvelleTournee) { return; }
    st.sel = null; rendre();
    const libres = sitesSansTournee().map(s => ({ id: s.id, name: s.nom, address: adresse(s), route_id: null }));
    window.DashClients.nouvelleTournee({ points: libres, depot: st.D.depot || '', apres: d => { st.msg = { texte: 'Tournée « ' + (d.nom || '') + ' » créée dans TF Buddy.' + (d.avertissement ? ' ' + d.avertissement : '') }; charger(true); } });
  }

  /* ── Imprimer : le plan du jour, la feuille de route d'une tournée ─────────────────────────────────────────── */
  function imprimer(titre, corps) {
    const w = window.open('', '_blank');
    if (!w) { st.msg = { err: 'Le navigateur a bloqué la fenêtre d’impression : autorisez les fenêtres de ce site, puis réessayez.' }; rendre(); return; }
    w.document.write(`<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>${esc(titre)}</title><style>
      body{font:12px/1.4 system-ui,-apple-system,'Segoe UI',sans-serif;margin:24px;color:#211b16}h1{font-size:18px;font-weight:400;margin:0 0 2px}h2{font-size:14px;font-weight:400;margin:20px 0 4px;display:flex;align-items:center;gap:8px}
      h2 i{display:inline-block;width:4px;height:14px;border-radius:2px}p{margin:0 0 8px;color:#6b6259}table{width:100%;border-collapse:collapse;margin-top:4px}th,td{text-align:left;padding:5px 6px;border-bottom:1px solid #e4ddd5;vertical-align:top}
      th{font-weight:400;color:#6b6259;font-size:10.5px;text-transform:uppercase;letter-spacing:.04em}.num{text-align:right}.sub{display:block;color:#6b6259;font-size:11px}.ko{display:block;color:#a8321e;font-size:11px}section{break-inside:avoid}@media print{body{margin:12mm}}</style></head>
      <body>${corps}</body></html>`);
    w.document.close(); w.focus(); setTimeout(() => { try { w.print(); } catch (e) { /* la fenêtre reste ouverte */ } }, 250);
  }
  /** Une tournée sur papier : ses arrêts dans l'ordre, les bureaux, l'heure d'arrivée (si calculée), les commandes affectées. */
  function feuilleHtml(t) {
    const I = st.iti[t.id + '|' + st.date] || null, hj = horaireDuJour(t), C = st.D.commandes;
    const lignes = arretsDe(t, I).map((x, i) => {
      const A = commandesDuSite(t, x.s), B = bureauxDuSite(x.s);
      // L'heure de retrait de chaque commande (sa date si ce n'est pas ce jour) et l'affectation périmée, comme la feuille
      // du panel (franchise_delivery/print.twig ; 04/12/2026, audit fonctionnel, part 3, différent 4).
      const cmd = A.map(a => {
        const c = C.find(y => y.id === a.commande), r = String(a.retrait || ''), j = r.slice(0, 10), h = r.slice(11, 16);
        const quand = h ? ' · ' + (j && j !== st.date ? court(j) + ' ' : '') + esc(h) : '';
        return '<div>n° ' + esc(a.commande) + (c ? ' · ' + esc(c.client) : '') + quand + (a.perime ? '<span class="ko">date de la commande changée : affectation à corriger</span>' : '') + '</div>';
      }).join('');
      return `<tr><td>${i + 1}</td><td>${esc(x.s.nom)}<span class="sub">${esc(adresse(x.s))}${x.s.acces ? ' · ' + nf(x.s.acces) + ' min sur place' : ''}</span></td><td>${B.map(b => esc(b.nom)).join('<br>') || '—'}</td>
        <td class="num">${x.a && x.a.arrivee ? esc(x.a.arrivee) : ''}</td><td>${cmd || '—'}</td></tr>`;
    }).join('');
    const tete = [`Départ ${esc(t.depart || '—')} ${t.depot ? 'de ' + esc(t.depot) : 'du magasin'}`, hj ? `${creneauxDuJour(t).includes(',') ? 'créneaux' : 'créneau'} ${esc(creneauxDuJour(t))}` : '', esc(qui(t)), I && I.ok && I.km != null ? nf(I.km, 1) + ' km' : ''].filter(Boolean).join(' · ');
    return `<section><h2><i style="background:${esc(t.couleur)}"></i>${esc(t.nom)}</h2><p>${tete}</p>${lignes ? `<table><thead><tr><th>#</th><th>Site</th><th>Bureau</th><th class="num">Arrivée</th><th>Commandes</th></tr></thead><tbody>${lignes}</tbody></table>` : '<p>Aucun arrêt.</p>'}</section>`;
  }
  const jourLong = () => { const d = dt(st.date); return JL[d.getDay()][0].toUpperCase() + JL[d.getDay()].slice(1) + ' ' + st.date.slice(8, 10) + '/' + st.date.slice(5, 7) + '/' + st.date.slice(0, 4); };

  /* ── Sites de livraison ─────────────────────────────────────────────────────────────────────────────────────── */
  function pageSites() {
    const D = st.D, S = D.sites, K = sitesSansTournee().length;
    const res = `<div class="ml-res">${nf(S.length)} ${pl(S.length, 'site', 'sites')}${K ? ` · <span class="ml-ko">${nf(K)} sans tournée active</span> : ${pl(K, 'ses bureaux ne sont pas livrés', 'leurs bureaux ne sont pas livrés')}` : S.length ? ' · chacun a sa tournée active' : ''}</div>`;
    const opts = st.D.tournees.map(t => [t.id, t.nom + (t.actif ? '' : ' (inactive)')]);
    const ligne = s => {
      const L = tourneesDuSite(s.id), t = L.find(x => x.actif) || L[0] || null, ko = !t || !t.actif;
      const sel = `<select class="ml-sel${ko ? ' ml-ko' : ''}" data-act-change="site-tournee" data-id="${s.id}" aria-label="Tournée de ${esc(s.nom)}"${st.busy ? ' disabled' : ''}><option value="0"${t ? '' : ' selected'}>Aucune tournée</option>${opts.map(([v, l]) => `<option value="${v}"${t && t.id === v ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
      const B = bureauxDuSite(s);
      return `<tr class="row-link" data-act="s-ouvrir" data-id="${s.id}"><td>${esc(s.nom)}${s.actif ? '' : '<span class="sub ml-faible">inactif</span>'}</td><td>${esc(adresse(s)) || '<span class="ml-ko">adresse à donner</span>'}</td>
        <td>${sel}${L.length > 1 ? `<span class="sub">aussi sur ${esc(L.filter(x => x !== t).map(x => x.nom).join(', '))}</span>` : ''}</td><td>${B.length ? B.map(b => esc(b.nom)).join(', ') : '<span class="ml-faible">—</span>'}</td><td class="num">${s.acces == null ? '<span class="ml-faible">—</span>' : nf(s.acces) + ' min'}</td></tr>`;
    };
    return `<div class="ml-tete">${res}<span class="sp"></span><button type="button" class="btn btn--primary" data-act="s-nouveau">${SVG(ICO.plus)}Nouveau site</button></div>${noteHub()}
      <section class="card">${S.length ? `<div class="table-scroll"><table class="ds-table"><thead><tr><th>Site</th><th>Adresse</th><th>Tournée</th><th>Bureaux</th><th class="num">Sur place</th></tr></thead><tbody>${S.map(ligne).join('')}</tbody></table></div>` : '<div class="lv-vide">Aucun site de livraison. Un site est un point d’arrêt : l’accueil d’un bureau, une lunchroom, une salle.</div>'}
        <div class="pied">Changer la tournée d’un site le déplace d’une tournée à l’autre, dans TF Buddy. Un clic sur un site : son nom, son adresse, son temps sur place.</div></section>`;
  }
  /** Le nom, l'adresse (TF Buddy propose les adresses), le code postal, la ville, le temps sur place. */
  const champsSite = () => `<div class="lv-form2">${champ('nom', 'Nom du site', { requis: true, aide: 'Accueil, lunchroom, salle 2…', max: 160 })}${champ('acces', 'Temps sur place (min)', { type: 'number' })}
      ${champ('adresse', 'Adresse', { requis: true, plein: true, aide: 'Commencez à taper : TF Buddy propose les adresses', max: 500 })}
      <div class="lv-geo plein" id="lv-geo">${geoBloc()}</div>
      ${champ('cp', 'Code postal', { max: 20 })}${champ('ville', 'Ville', { max: 200 })}</div>`;
  /** Un site existant : sa fenêtre (sa tournée se change dans la liste). */
  function fenSite(m) {
    // Le client du site et son bureau (04/12/2026, audit A, gênant 9) : le client se cherche parmi ceux du magasin ; le
    // bureau se pose s'il n'y en a pas, il ne se change pas ensuite (comme au panel TF Buddy).
    const f = m.f, q = String(f.q || '').trim().toLowerCase(), clients = st.D.clients || [];
    const choisi = f.client ? clients.find(c => c.id === +f.client) || { id: +f.client, nom: 'Client n° ' + f.client } : null;
    const L = !choisi && q.length >= 2 ? clients.filter(c => [c.nom, c.email, c.tel].join(' ').toLowerCase().includes(q)).slice(0, 8) : [];
    const cli = choisi ? `<div class="lv-champ plein"><span>Client du site</span><div class="lv-choisi">${esc(choisi.nom)} <button type="button" class="linklike" data-act="s-client-changer">changer</button> · <button type="button" class="linklike" data-act="s-client-retirer">retirer</button></div></div>`
      : `${champ('q', 'Client du site', { plein: true, aide: 'Nom, e-mail ou téléphone (facultatif)', type: 'search' })}<div class="lv-geo plein">${L.map(c => `<button type="button" data-act="s-client" data-v="${c.id}">${esc(c.nom)}</button>`).join('')}${q.length >= 2 && !L.length ? '<span class="lv-geo-etat">aucun client ne correspond</span>' : ''}</div>`;
    const bp = m.bureauPropre ? bDe(m.bureauPropre) : null;
    const bur = m.bureauPropre ? `<div class="lv-champ plein"><span>Bureau du site</span><div class="lv-choisi">${esc(bp ? bp.nom : 'Bureau ' + m.bureauPropre)} <span class="ml-faible">· ne se change pas ici</span></div></div>`
      : champ('bureau', 'Bureau du site', { plein: true, choix: [['', 'Aucun']].concat(st.D.bureaux.map(b => [b.id, b.nom])) });
    const corps = `${champsSite()}<div class="lv-form2 lv-suite">${cli}${bur}</div><p class="lv-aide">Sa tournée se change dans la liste ; les autres bureaux livrés ici, dans Livraison › Bureaux.</p>`;
    const retirer = `<button type="button" class="btn btn--ghost lv-danger" data-act="s-effacer"${m.busy ? ' disabled' : ''}>Retirer le site</button>`;
    return fenetre('Le site de livraison', corps, pied('Enregistrer', 's-ok', retirer));
  }

  /* « Nouveau site » : un assistant en trois étapes, dans un tiroir à droite qui glisse vers la gauche (validé le 03/12/2026,
   * panel/docs/maquettes/livraison-assistants/). Le gabarit est celui de « Ajouter un bureau » (.pcl-tir… de clients.css).
   * Avec une tournée (active seulement), le site en devient le dernier arrêt : un seul envoi à TF Buddy
   * (delivery-routes/wizard) ; sans tournée, delivery-sites/save. « Créer une tournée » ouvre son assistant par-dessus,
   * et la tournée créée y est choisie. */
  const SA_ETAPES = ['Le site', 'Tournée et bureau', 'Récapitulatif'];
  const SA_AIDES = ['Le nom et l’adresse', 'Le site devient le dernier arrêt de la tournée choisie', 'Le site et sa place dans la tournée, en un seul envoi'];
  const tourneesActives = () => st.D.tournees.filter(t => t.actif).sort((a, b) => a.nom.localeCompare(b.nom, 'fr'));
  const joursTexte = t => t.jours.map(j => JC[j % 7]).join(' ');   // jours ISO (1 lundi … 7 dimanche)
  function saValide(m) {
    const f = m.f;
    if (m.etape === 0) {
      if (!String(f.nom || '').trim()) { return 'Le nom du site est attendu.'; }
      if (!String(f.adresse || '').trim()) { return 'L’adresse du site est attendue.'; }
      if (String(f.acces || '').trim() && !/^\d+$/.test(String(f.acces).trim())) { return 'Le temps sur place : un nombre de minutes.'; }
    }
    if (m.etape === 1 && f.tournee && !tourneesActives().some(t => t.id === +f.tournee)) { return 'Cette tournée n’est plus active : choisissez-en une autre.'; }
    return null;
  }
  function tirSite(m) {
    const f = m.f, E = m.etape, t = f.tournee ? tDe(f.tournee) : null, b = f.bureau ? bDe(f.bureau) : null, nom = String(f.nom || '').trim();
    let corps;
    if (E === 0) { corps = champsSite(); }
    else if (E === 1) {
      const ligne = (v, on, cases) => `<tr class="row-link${on ? ' is-on' : ''}" data-act="sa-tournee" data-v="${esc(v)}"><td class="lv-radio"><input type="radio" name="lv-sa-t" data-f="tournee" value="${esc(v)}"${on ? ' checked' : ''} aria-label="Tournée"></td>${cases}</tr>`;
      const T = tourneesActives().map(x => { const h = x.horaires[0];
        return ligne(x.id, +f.tournee === x.id, `<td><span class="nom"><i style="background:${esc(x.couleur)}"></i>${esc(x.nom)}</span></td><td>${esc(joursTexte(x))}</td>
          <td>${h ? esc(h.de + ' – ' + h.a) : '<span class="ml-faible">—</span>'}</td><td class="num">${nf(x.sites.length)} ${pl(x.sites.length, 'arrêt', 'arrêts')}</td>`); }).join('');
      const B = [['', 'Aucun pour l’instant']].concat(st.D.bureaux.map(x => [x.id, x.nom]));
      corps = `<div><div class="lv-sa-h">La tournée</div><table class="lv-choix"><tbody>
          ${ligne('', !f.tournee, '<td colspan="4">Aucune pour l’instant<span class="sub">le site se range ensuite dans une tournée, depuis la liste</span></td>')}${T}</tbody></table>
          <div class="lv-sa-plus"><button type="button" class="btn btn--sm" data-act="sa-tournee-nouvelle"${window.DashClients && window.DashClients.nouvelleTournee ? '' : ' disabled'}>${SVG(ICO.plus)}Créer une tournée</button></div></div>
        <div><div class="lv-sa-h">Le bureau</div><div class="lv-form2">${champ('bureau', 'Bureau livré à ce site', { choix: B, plein: true })}</div></div>`;
    } else {
      const lf = (k, v) => `<div class="lf"><span>${esc(k)}</span><span>${v}</span></div>`;
      corps = `<div class="lv-recap"><div class="bloc"><h4>Le site</h4>${lf('Nom', esc(nom))}${lf('Adresse', esc(adresse({ adresse: f.adresse, cp: f.cp, ville: f.ville })))}${lf('Sur place', String(f.acces || '').trim() ? esc(String(f.acces).trim()) + ' min' : '<span class="ml-faible">—</span>')}</div>
        <div class="bloc"><h4>La tournée</h4>${t ? lf('Tournée', esc(t.nom)) + lf('Arrêt', 'le ' + (t.sites.length + 1) + '<sup>e</sup>, le dernier') + lf('Jours', esc(joursTexte(t))) : lf('Tournée', '<span class="ml-faible">aucune pour l’instant</span>')}</div>
        <div class="bloc"><h4>Le bureau</h4>${lf('Bureau', b ? esc(b.nom) : '<span class="ml-faible">aucun pour l’instant</span>')}</div></div>`;
    }
    const sous = E === 0 ? 'un point d’arrêt : l’accueil d’un bureau, une lunchroom, une salle' : E === 1 ? adresse({ adresse: f.adresse, cp: f.cp, ville: f.ville }) : 'rien n’est encore envoyé à TF Buddy';
    const entre = m.entre ? ' pcl-tir-entre' : '';
    m.entre = false;
    return `<div class="pcl-tir-voile"></div>
      <aside class="pcl-tir pcl-tir-ass lv-tir-ass${entre}" role="dialog" aria-modal="true" aria-label="Nouveau site de livraison">
        <div class="pcl-tir-tete"><div><div class="pcl-tir-nom">Nouveau site de livraison${E && nom ? ' · ' + esc(nom) : ''}</div><div class="pcl-fmeta">Étape ${E + 1} sur 3 · ${esc(sous)}</div></div>
          <button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>
        <div class="pcl-stepper">${SA_ETAPES.map((x, i) => `<button type="button" class="${i < E ? 'fait' : i === E ? 'on' : ''}" data-act="sa-aller" data-v="${i}"${i > E ? ' disabled' : ''}><i></i>${i + 1} · ${x}</button>`).join('')}</div>
        <div class="pcl-tir-corps">${corps}${m.ok ? `<p class="lv-msg ml-ok">${esc(m.ok)}</p>` : ''}${m.err ? `<p class="error">${esc(m.err)}</p>` : ''}</div>
        <div class="pcl-tir-pied"><button type="button" class="btn btn--ghost" data-act="${E ? 'sa-retour' : 'fermer'}">${E ? 'Retour' : 'Annuler'}</button><span class="pcl-aide" style="flex:1;text-align:center">${esc(SA_AIDES[E])}</span>
          <button type="button" class="btn btn--primary${m.busy ? ' is-busy' : ''}" data-act="${E === 2 ? 'sa-creer' : 'sa-suivant'}"${m.busy ? ' disabled' : ''}>${E === 2 ? 'Créer le site' : 'Suivant · ' + SA_ETAPES[E + 1]}</button></div></aside>`;
  }
  function saCreer() {
    const m = st.mo, f = m.f, nom = String(f.nom).trim(), t = f.tournee ? tDe(f.tournee) : null;
    ecrireMo('site', { id: 0, nom, adresse: String(f.adresse).trim(), cp: f.cp, ville: f.ville, acces: String(f.acces || '').trim(), placeId: f.placeId, lat: f.lat, lng: f.lng, bureau: +f.bureau || 0, tournee: t ? t.id : 0 },
      t ? '« ' + nom + ' » créé : dernier arrêt de la tournée « ' + t.nom + ' ».' : '« ' + nom + ' » créé, sans tournée : choisissez-la dans la liste.');
  }
  /** « Créer une tournée » depuis l'étape 2 : l'assistant de Clients, par-dessus ; créée et active, elle est choisie. */
  function saNouvelleTournee() {
    const m = st.mo;
    if (!window.DashClients || !window.DashClients.nouvelleTournee) { return; }
    const libres = sitesSansTournee().map(s => ({ id: s.id, name: s.nom, address: adresse(s), route_id: null }));
    window.DashClients.nouvelleTournee({ points: libres, depot: st.D.depot || '', dessus: true, pour: String(m.f.nom || '').trim() || 'le nouveau site', apres: d => {
      if (st.mo !== m) { charger(true); return; }
      m.f.tournee = String(d.id); m.err = d.avertissement || null; m.ok = 'Tournée « ' + (d.nom || '') + ' » créée dans TF Buddy et choisie.';
      charger(true).then(() => {
        if (st.mo === m && !tourneesActives().some(x => x.id === +d.id)) { m.f.tournee = ''; m.ok = null; m.err = 'La tournée « ' + (d.nom || '') + ' » est créée, mais inactive : elle n’est pas proposée.'; rendre(); }
      });
    } });
  }
  function geoBloc() {
    const g = st.geo, etat = g.lecture ? 'recherche des adresses…' : g.statut === 'verifie' ? '✓ adresse vérifiée par TF Buddy' : g.statut === 'manuel' ? 'suggestions indisponibles : saisissez l’adresse à la main' : '';
    return `${etat ? `<span class="lv-geo-etat${g.statut === 'verifie' ? ' ml-ok' : ''}">${esc(etat)}</span>` : ''}${(g.liste || []).map(x => `<button type="button" data-act="geo" data-v="${esc(x.id)}">${esc(x.label)}</button>`).join('')}`;
  }
  function geoMaj() { const el = st.el.querySelector('#lv-geo'); if (el) { el.innerHTML = geoBloc(); } }
  let tGeo = null;
  /** Les adresses proposées par TF Buddy (offices/geo/*, la route des bureaux de clients_panel.php). */
  function geoChercher(q) {
    clearTimeout(tGeo);
    if (st.mo) { st.mo.f.placeId = ''; st.mo.f.lat = null; st.mo.f.lng = null; }
    if (q.trim().length < 3) { st.geo = {}; geoMaj(); return; }
    tGeo = setTimeout(() => {
      st.geo = { lecture: true }; geoMaj();
      lire('/dashboard/clients/bureaux', { chemin: '/geo/autocomplete', query: q.trim(), country: 'BE', lang: 'fr' }).then(d => {
        const x = d.ok ? (d.data || {}) : {};
        st.geo = { liste: (x.suggestions || []).slice(0, 6), statut: !d.ok || x.available === false ? 'manuel' : '' };
      }).catch(() => { st.geo = { statut: 'manuel' }; }).finally(geoMaj);
    }, 350);
  }
  function geoChoisir(id) {
    const m = st.mo;
    st.geo = { lecture: true }; geoMaj();
    lire('/dashboard/clients/bureaux', { chemin: '/geo/place', id, lang: 'fr' }).then(d => {
      const p = d.ok ? ((d.data || {}).place || null) : null;
      if (!p || !p.verified || st.mo !== m) { st.geo = { statut: 'manuel' }; geoMaj(); return; }
      Object.assign(m.f, { adresse: [p.street, p.street_number].filter(Boolean).join(' ') || p.formatted_address || m.f.adresse, cp: p.postal_code || m.f.cp, ville: p.city || m.f.ville,
        placeId: p.place_id || id, lat: p.lat != null ? p.lat : null, lng: p.lng != null ? p.lng : null });
      st.geo = { statut: 'verifie' }; rendre();
    }).catch(() => { st.geo = { statut: 'manuel' }; geoMaj(); });
  }

  /* ── Bureaux ────────────────────────────────────────────────────────────────────────────────────────────────── */
  function pageBureaux() {
    const D = st.D, B = D.bureaux;
    const sansSite = B.filter(b => !b.site).length, sansT = B.filter(b => b.site && !st.D.tournees.some(t => t.actif && t.sites.includes(b.site))).length;
    const res = `<div class="ml-res">${nf(B.length)} ${pl(B.length, 'bureau', 'bureaux')}${sansSite ? ` · <span class="ml-ko">${nf(sansSite)} sans site</span>` : ''}${sansT ? ` · <span class="ml-ko">${nf(sansT)} dont le site n’a pas de tournée</span>` : ''}${B.length && !sansSite && !sansT ? ' · chacun a son site et sa tournée' : ''}</div>`;
    const opts = D.sites.map(s => [s.id, s.nom + (s.ville ? ' · ' + s.ville : '')]);
    const ligne = b => {
      const t = b.site ? tourneeDuSite(b.site) : null;
      const sel = `<select class="ml-sel${b.site ? '' : ' ml-ko'}" data-act-change="bureau-site" data-id="${b.id}" aria-label="Site de livraison de ${esc(b.nom)}"${st.busy ? ' disabled' : ''}><option value="0"${b.site ? '' : ' selected'}>Choisir un site</option>${opts.map(([v, l]) => `<option value="${v}"${b.site === v ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
      return `<tr class="row-link" data-act="b-ouvrir" data-id="${b.id}"><td>${esc(b.nom)}<span class="sub">${esc([b.societe, b.ville].filter(Boolean).join(' · '))}</span></td><td>${sel}</td>
        <td>${!b.site ? '<span class="ml-faible">—</span>' : t ? (t.actif ? esc(t.nom) : `<span class="ml-ko">${esc(t.nom)} (inactive)</span>`) : '<span class="ml-ko">aucune tournée</span>'}</td>
        <td class="num">${b.personnes ? nf(b.personnes) : '<span class="ml-faible">0</span>'}</td><td>${statut(b.statut)}</td></tr>`;
    };
    return `<div class="ml-tete">${res}<span class="sp"></span><button type="button" class="btn btn--primary" data-act="b-ajouter"${window.DashClients ? '' : ' disabled'}>${SVG(ICO.plus)}Ajouter un bureau</button></div>${noteHub()}
      <section class="card">${B.length ? `<div class="table-scroll"><table class="ds-table"><thead><tr><th>Bureau</th><th>Site de livraison</th><th>Tournée</th><th class="num">Personnes</th><th>Livraison</th></tr></thead><tbody>${B.map(ligne).join('')}</tbody></table></div>` : '<div class="lv-vide">Aucun bureau. « Ajouter un bureau » le crée dans TF Buddy, avec sa société, ses sites et ses personnes.</div>'}
        <div class="pied">Un clic ouvre la fiche du bureau. Plus bas : les bureaux en développement, le formulaire d’inscription, ce que voient vos clients, les demandes hors zone.</div></section>`;
  }

  /* ── Clients des bureaux ────────────────────────────────────────────────────────────────────────────────────── */
  // Les filtres des clients des bureaux (04/12/2026, lot 4, audit A confort 25) : la tournée, le département, et un menu
  // « ce qui manque » avec ses nombres (livrée ou non, B2B, bloquée, sans téléphone, sans e-mail).
  const FX = [['livre', 'Livrées au bureau', x => x.livre], ['nonlivre', 'Sans livraison au bureau', x => x.bureaux.length && !x.livre], ['b2b', 'Comptes B2B', x => x.b2b],
    ['bloque', 'Bloquées', x => x.bloque], ['sanstel', 'Sans téléphone', x => !x.tel], ['sansmail', 'Sans e-mail', x => !x.email]];
  const tourneesDe = x => { const T = new Set(); x.bureaux.forEach(y => { const b = bDe(y.bureau); (b ? b.liens : []).filter(l => l.actif && l.site).forEach(l => st.D.tournees.forEach(t => { if ((t.sites || []).includes(l.site)) { T.add(t.id); } })); }); return T; };
  function membresVisibles(sansFx) {
    const q = st.q.trim().toLowerCase(), fb = +st.fb || 0, fd = +st.fd || 0, ft = +st.ft || 0, fx = !sansFx && FX.find(f => f[0] === st.fx);
    return st.D.membres.filter(x => (!fb || x.bureaux.some(y => y.bureau === fb && (!fd || y.dep === fd))) && (!q || [x.prenom, x.nom, x.email, x.tel, x.societe].join(' ').toLowerCase().includes(q))
      && (!ft || tourneesDe(x).has(ft)) && (!fx || fx[2](x)));
  }
  const depNom = id => { const d = id ? st.D.departements.find(x => x.id === id) : null; return d ? d.nom : ''; };
  function pageMembres() {
    const D = st.D;
    if (!D.hub.ok) { return noteHub() + '<section class="card"><div class="lv-vide">Les personnes des bureaux se lisent dans le centre de livraison de TF Buddy : il ne répond pas pour ce magasin.</div></section>'; }
    const M = D.membres, L = membresVisibles(), nb = new Set(); M.forEach(x => x.bureaux.forEach(y => nb.add(y.bureau)));
    const sansLiv = M.filter(x => x.bureaux.length && !x.livre).length;
    const res = `<div class="ml-res">${nf(M.length)} ${pl(M.length, 'personne', 'personnes')} dans ${nf(nb.size)} ${pl(nb.size, 'bureau', 'bureaux')}${sansLiv ? ' · ' + nf(sansLiv) + ' sans livraison au bureau' : ''}</div>`;
    const fbOpts = [['', 'Tous les bureaux']].concat(D.bureaux.map(b => [b.id, b.nom]));
    const base = membresVisibles(true);
    const fxOpts = [['', 'Toutes les personnes']].concat(FX.map(([k, l, f]) => [k, l + ' · ' + nf(base.filter(f).length)]));
    const ftOpts = [['', 'Toutes les tournées']].concat(D.tournees.map(t => [t.id, t.nom]));
    const deps = st.fb ? D.departements.filter(d => d.bureau === +st.fb) : [];
    const sel = (id, opts, v, lib) => `<label class="ml-champ"><select id="${id}" aria-label="${esc(lib)}">${opts.map(([k, l]) => `<option value="${esc(k)}"${String(v) === String(k) ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></label>`;
    const ligne = x => {
      const b0 = x.bureaux[0], b = b0 ? bDe(b0.bureau) : null;
      return `<tr class="row-link" data-act="m-ouvrir" data-id="${x.id}"><td>${esc(nomPersonne(x))}${x.actif ? '' : ' <span class="ml-faible">(inactive)</span>'}<span class="sub">${esc(x.email || x.tel || '')}</span></td>
        <td>${b0 ? esc(b ? b.nom : 'Bureau ' + b0.bureau) + (x.bureaux.length > 1 ? ` <span class="ml-faible">+${x.bureaux.length - 1}</span>` : '') : '<span class="ml-faible">—</span>'}</td>
        <td>${b0 && b0.dep ? esc(depNom(b0.dep)) : '<span class="ml-faible">—</span>'}</td><td>${x.livre ? 'Oui' : '<span class="ml-faible">Non</span>'}</td>
        <td>${x.bloque ? '<span class="ml-ko">Bloqué</span>' : x.b2b ? 'B2B' : '<span class="ml-faible">—</span>'}</td></tr>`;
    };
    const vus = L.slice(0, st.lim);
    return `<div class="ml-tete"><label class="ml-champ ml-cherche"><input type="search" id="lv-q" placeholder="Nom, e-mail, téléphone" value="${esc(st.q)}" autocomplete="off" aria-label="Chercher une personne"></label>
        <label class="ml-champ"><select id="lv-fb" aria-label="Bureau">${fbOpts.map(([v, l]) => `<option value="${esc(v)}"${String(st.fb) === String(v) ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></label>
        ${deps.length ? sel('lv-fd', [['', 'Tous les départements']].concat(deps.map(d => [d.id, d.nom])), st.fd, 'Département') : ''}${D.tournees.length > 1 ? sel('lv-ft', ftOpts, st.ft, 'Tournée') : ''}${sel('lv-fx', fxOpts, st.fx, 'Filtrer')}<span class="sp"></span>
        <button type="button" class="btn btn--primary" data-act="m-ajouter"${D.bureaux.length ? '' : ' disabled title="Aucun bureau"'}>${SVG(ICO.plus)}Ajouter une personne</button></div>${res}
      <section class="card">${vus.length ? `<div class="table-scroll"><table class="ds-table"><thead><tr><th>Personne</th><th>Bureau</th><th>Département</th><th>Livrée au bureau</th><th>Compte</th></tr></thead><tbody>${vus.map(ligne).join('')}</tbody></table></div>` : `<div class="lv-vide">${M.length ? 'Personne ne correspond.' : 'Aucune personne dans les bureaux. « Ajouter une personne » rattache un client du magasin à un bureau.'}</div>`}
        <div class="pied">${vus.length < L.length ? `${nf(vus.length)} sur ${nf(L.length)} · <button type="button" class="linklike" data-act="m-plus">voir ${nf(Math.min(PAS, L.length - vus.length))} de plus</button> · ` : L.length ? nf(L.length) + ' sur ' + nf(L.length) + ' · ' : ''}un clic : sa fiche (bureau, département, livraison au bureau, compte B2B ou bloqué).</div></section>`;
  }
  const CHAMPS_M = [['name', 'Prénom', 150], ['surname', 'Nom', 150], ['email', 'E-mail', 190], ['phone', 'Téléphone', 40], ['company_name', 'Société', 190], ['tax_number', 'TVA', 40], ['street', 'Rue', 190], ['street_number', 'Numéro', 20], ['zip', 'Code postal', 15], ['city', 'Ville', 150]];
  /** Les sites où une personne peut être livrée : les liens bureau ↔ site de ses bureaux. */
  const liensDe = x => { const L = []; x.bureaux.forEach(y => { const b = bDe(y.bureau); if (b) { b.liens.filter(l => l.actif && l.site && l.id).forEach(l => { const s = sDe(l.site); L.push([l.id, b.nom + ' · ' + (s ? s.nom : 'site ' + l.site)]); }); } }); return L; };
  function ouvrirMembre(x) {
    const f = { name: x.prenom, surname: x.nom, email: x.email, phone: x.tel, company_name: x.societe, tax_number: x.tva, street: x.rue, street_number: x.num, zip: x.cp, city: x.ville,
      b2b: x.b2b, bloque: x.bloque, livre: x.livre, lien: (liensDe(x)[0] || [''])[0], ajBureau: '', ajDep: '' };
    ouvrir('membre', f, { id: x.id, orig: Object.assign({}, f) });
  }
  function fenMembre(m) {
    const x = mDe(m.id);
    if (!x) { return fenetre('La personne', '<p class="lv-aide">Cette personne n’est plus dans les bureaux du magasin.</p>', ''); }
    const f = m.f, L = liensDe(x);
    const bur = x.bureaux.map(y => { const b = bDe(y.bureau); return `<li>${esc(b ? b.nom : 'Bureau ' + y.bureau)}${y.dep ? ' · ' + esc(depNom(y.dep)) : ''} <button type="button" class="linklike" data-act="m-retirer" data-v="${y.bureau}"${m.busy ? ' disabled' : ''}>retirer</button></li>`; }).join('');
    const ajB = [['', 'Ajouter à un bureau…']].concat(st.D.bureaux.filter(b => !x.bureaux.some(y => y.bureau === b.id)).map(b => [b.id, b.nom]));
    const deps = st.D.departements.filter(d => d.bureau === +f.ajBureau);
    const corps = `<div class="lv-form2">${CHAMPS_M.map(([k, l, max]) => champ(k, l, { max, requis: k === 'name', type: k === 'email' ? 'email' : k === 'phone' ? 'tel' : 'text' })).join('')}</div>
      <p class="lv-aide" id="lv-vies">${viesBloc(m)}</p>
      <div class="lv-h">Bureaux</div>${bur ? `<ul class="lv-liste">${bur}</ul>` : '<p class="lv-aide ml-ko">Dans aucun bureau.</p>'}
      ${ajB.length > 1 ? `<div class="lv-ligne">${champ('ajBureau', 'Bureau', { choix: ajB })}${deps.length ? champ('ajDep', 'Département', { choix: [['', 'Aucun']].concat(deps.map(d => [d.id, d.nom])) }) : ''}<button type="button" class="btn btn--sm" data-act="m-bureau"${f.ajBureau && !m.busy ? '' : ' disabled'}>Ajouter</button></div>` : ''}
      <div class="lv-h">Livraison et compte</div>
      <div class="lv-form2">${champ('livre', 'Livrée au bureau', { type: 'case' })}${L.length ? champ('lien', 'Sur le site', { choix: L }) : '<span class="lv-aide">Ses bureaux n’ont pas de site.</span>'}
        ${champ('b2b', 'Compte B2B (factures à la société)', { type: 'case' })}${champ('bloque', 'Bloqué : ne peut plus commander', { type: 'case' })}</div>
      <p class="lv-aide">${x.commandes ? `${nf(x.commandes)} ${pl(x.commandes, 'commande', 'commandes')}, ${fE(x.total)}${x.derniere ? ', la dernière le ' + court(String(x.derniere).slice(0, 10), true) : ''}.` : 'Aucune commande.'} Tout s’enregistre dans TF Buddy.</p>`;
    return fenetre(nomPersonne(x), corps, pied('Enregistrer', 'm-ok'), true);
  }
  // La TVA de la société vérifiée (04/12/2026, lot 4, audit A confort 25) : TF Buddy puis VIES, par la route de Clients ;
  // rien n'est écrit, une société trouvée remplit les champs vides de la fiche.
  function viesBloc(m) {
    const v = m.vies;
    if (!String(m.f.tax_number || '').trim()) { return m.f.b2b ? 'Un compte B2B facture la société : son n° de TVA est attendu.' : ''; }
    if (!v) { return `<button type="button" class="linklike" data-act="m-vies">Vérifier la TVA (VIES)</button>`; }
    if (v.lecture) { return 'Vérification de la TVA…'; }
    if (v.err) { return `<span class="ml-ko">${esc(v.err)}</span>`; }
    return v.trouve ? `<span class="ml-ok">TVA valide${v.nom ? ' : ' + esc(v.nom) : ''}</span>${v.rempli ? ' · les champs vides de la société sont remplis' : ''}` : '<span class="ml-ko">TVA inconnue de VIES : vérifiez le numéro.</span>';
  }
  function verifierTva() {
    const m = st.mo; if (!m || m.type !== 'membre') { return; }
    m.vies = { lecture: true }; rendre();
    envoyer('/dashboard/clients/tva', { tva: String(m.f.tax_number || '').trim() }).then(d => {
      if (st.mo !== m) { return; }
      const S = d.societe || {}, map = { company_name: S.company_name || S.name, street: S.street, street_number: S.street_number, zip: S.zip, city: S.city };
      let rempli = false;
      if (d.trouve) { Object.entries(map).forEach(([k, v]) => { if (v && !String(m.f[k] || '').trim()) { m.f[k] = String(v); rempli = true; } }); }
      m.vies = { trouve: !!d.trouve, nom: map.company_name || '', rempli }; rendre();
    }).catch(e => { if (st.mo === m) { m.vies = { err: e.message }; rendre(); } });
  }
  /** La fiche : les champs changés, puis le compte, puis la livraison au bureau, chacun par sa route. */
  function enregistrerMembre() {
    const m = st.mo, f = m.f, o = m.orig, x = mDe(m.id);
    if (!x) { st.mo = null; rendre(); return; }
    if (!String(f.name || '').trim()) { m.err = 'Le prénom est attendu.'; rendre(); return; }
    if (f.livre && !f.lien) { m.err = 'Choisissez le site où la livrer, ou décochez « Livrée au bureau ».'; rendre(); return; }
    if (f.b2b && !o.b2b && (!String(f.tax_number || '').trim() || !String(f.company_name || '').trim())) { m.err = 'Un compte B2B facture la société : sa raison sociale et son n° de TVA sont attendus.'; rendre(); return; }
    const champs = {}; CHAMPS_M.forEach(([k]) => { if (String(f[k] || '') !== String(o[k] || '')) { champs[k] = String(f[k] || '').trim(); } });
    const etapes = [];
    if (Object.keys(champs).length) { etapes.push(['membre', { client: m.id, champs }]); }
    const stt = {}; if (!!f.b2b !== !!o.b2b) { stt.b2b = f.b2b ? 1 : 0; } if (!!f.bloque !== !!o.bloque) { stt.bloque = f.bloque ? 1 : 0; }
    if (Object.keys(stt).length) { etapes.push(['membre-statut', Object.assign({ client: m.id }, stt)]); }
    if (!!f.livre !== !!o.livre || (f.livre && String(f.lien) !== String(o.lien))) { etapes.push(['membre-livraison', { client: m.id, actif: f.livre ? 1 : 0, lien: f.livre ? +f.lien : 0 }]); }
    if (!etapes.length) { st.mo = null; rendre(); return; }
    m.busy = true; m.err = null; rendre();
    etapes.reduce((p, [a, c]) => p.then(() => envoyer('/dashboard/livraison/' + a, c)), Promise.resolve())
      .then(() => { st.mo = null; st.msg = { texte: nomPersonne(x) + ' : enregistré dans TF Buddy.' }; return charger(true); })
      .catch(e => { if (st.mo === m) { m.busy = false; m.err = e.message; } charger(true); });
  }
  function fenAjoutMembre(m) {
    const f = m.f, q = String(f.q || '').trim().toLowerCase();
    const choisi = f.client ? st.D.clients.find(c => c.id === +f.client) : null;
    const L = !choisi && q.length >= 2 ? st.D.clients.filter(c => [c.nom, c.email, c.tel].join(' ').toLowerCase().includes(q)).slice(0, 8) : [];
    const deps = st.D.departements.filter(d => d.bureau === +f.bureau);
    const qui = choisi ? `<div class="lv-choisi">${esc(choisi.nom)}<span class="sub">${esc(choisi.email || choisi.tel || '')}</span> <button type="button" class="linklike" data-act="ma-changer">changer</button></div>`
      : `${champ('q', 'Client du magasin', { plein: true, aide: 'Nom, e-mail ou téléphone', type: 'search' })}<div class="lv-geo plein">${L.map(c => `<button type="button" data-act="ma-client" data-v="${c.id}">${esc(c.nom)}${c.email || c.tel ? ' · ' + esc(c.email || c.tel) : ''}</button>`).join('')}${q.length >= 2 && !L.length ? '<span class="lv-geo-etat">aucun client ne correspond</span>' : ''}</div>`;
    const corps = `<div class="lv-form2">${qui}${champ('bureau', 'Bureau', { requis: true, choix: [['', 'Choisir…']].concat(st.D.bureaux.map(b => [b.id, b.nom])) })}${deps.length ? champ('dep', 'Département', { choix: [['', 'Aucun']].concat(deps.map(d => [d.id, d.nom])) }) : '<span></span>'}</div>
      <p class="lv-aide">Un client qui n’est pas encore dans TF Buddy s’inscrit par le formulaire d’inscription des bureaux (Livraison › Bureaux).</p>`;
    return fenetre('Ajouter une personne à un bureau', corps, pied('Ajouter', 'ma-ok'));
  }

  /* ── Les fenêtres ───────────────────────────────────────────────────────────────────────────────────────────── */
  // Le message de la page s'efface à l'ouverture d'une fenêtre (05/12/2026, audit complet, part 6, A6) : un succès d'avant
  // ne reste pas affiché sous une fenêtre en erreur.
  const ouvrir = (type, f, plus) => { st.mo = Object.assign({ type, f: Object.assign({}, f || {}), err: null, busy: false }, plus || {}); st.geo = {}; st.cps = null; st.msg = null; rendre(); };
  function fenetre(titre, corps, pied, large) {
    const m = st.mo;
    return `<div class="confirm lv-fen" data-act="fermer-fond"><div class="confirm__box card${large ? ' lv-fen-l' : ''}" role="dialog" aria-modal="true" aria-label="${esc(titre)}">
      <div class="lv-fen-tete"><h3>${esc(titre)}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO.x)}</button></div>${corps}
      ${m && m.err ? `<p class="error">${esc(m.err)}</p>` : ''}${pied ? `<div class="confirm__actions">${pied}</div>` : ''}</div></div>`;
  }
  const pied = (lib, act, gauche) => `${gauche || ''}<span class="lv-sp"></span><button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn btn--primary${st.mo.busy ? ' is-busy' : ''}" data-act="${act}"${st.mo.busy ? ' disabled' : ''}>${lib}</button>`;
  /** Un champ : sa valeur vit dans st.mo.f[k], écrite à la saisie sans rendre. */
  function champ(k, l, o) {
    o = o || {}; const v = st.mo.f[k] == null ? '' : st.mo.f[k], attr = `id="lv-c-${esc(k)}" data-f="${esc(k)}"`;
    if (o.type === 'case') { return `<label class="lv-case${o.plein ? ' plein' : ''}"><input type="checkbox" ${attr}${v ? ' checked' : ''}> ${esc(l)}</label>`; }
    const w = o.choix ? `<select ${attr}>${o.choix.map(([cv, cl]) => `<option value="${esc(cv)}"${String(v) === String(cv) ? ' selected' : ''}>${esc(cl)}</option>`).join('')}</select>`
      : `<input type="${o.type || 'text'}" ${attr} value="${esc(v)}"${o.aide ? ` placeholder="${esc(o.aide)}"` : ''}${o.max ? ` maxlength="${o.max}"` : ''} autocomplete="off">`;
    return `<label class="lv-champ${o.plein ? ' plein' : ''}"><span>${esc(l)}${o.requis ? ' <em>*</em>' : ''}</span>${w}</label>`;
  }
  function fenCourante() {
    const m = st.mo;
    if (!m || !st.D || !st.D.ok) { return ''; }
    if (m.type === 'tournee') { return fenTournee(m); }
    if (m.type === 'fermeture') { return fenFermeture(m); }
    if (m.type === 'site') { return fenSite(m); }
    if (m.type === 'site-ass') { return tirSite(m); }
    if (m.type === 'membre') { return fenMembre(m); }
    if (m.type === 'membre-ajout') { return fenAjoutMembre(m); }
    return '';
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  function rendre() {
    if (!st.el) { return; }
    const zone = st.el.querySelector('.lv-page');
    const actif = document.activeElement, id = actif && zone.contains(actif) && actif.id ? actif.id : null, pos = id && actif.selectionStart != null ? actif.selectionStart : null;
    const TIR = '.ml-tir, .lv-tir-ass .pcl-tir-corps', tir = zone.querySelector(TIR), haut = tir ? tir.scrollTop : null;
    const D = st.D;
    let corps;
    if (!D && !st.err) { corps = '<div class="lv-vide card">Lecture des tournées dans TF Buddy…</div>'; }
    else if (!D || !D.ok) { corps = refus(); }
    else { corps = st.page === 'sites' ? pageSites() : st.page === 'bureaux' ? pageBureaux() : st.page === 'membres' ? pageMembres() : pageTournees(); }
    const dansTiroir = st.page === 'tournees' && st.sel && D && D.ok && tDe(st.sel);   // le tiroir dit lui-même le message
    zone.innerHTML = `<div class="ml">${st.lecture ? '<div class="lv-fil" aria-hidden="true"></div>' : ''}${dansTiroir ? '' : message()}${corps}</div>${fenCourante()}`;
    const tir2 = zone.querySelector(TIR); if (tir2 && haut != null) { tir2.scrollTop = haut; }
    if (id) { const i = zone.querySelector('#' + id); if (i) { i.focus(); if (pos != null && i.setSelectionRange) { try { i.setSelectionRange(pos, pos); } catch (e) { /* champ sans curseur */ } } } }
  }
  /** Le module Clients sous la page : sur Bureaux, ce qu'il garde des bureaux ; ailleurs, seulement ses fenêtres
   *  (l'assistant « Nouvelle tournée »). */
  function clientsMonter() {
    const slot = st.el.querySelector('.lv-pcl');
    if (!window.DashClients) { return; }
    const c = window.DashClients.racine(st.shop, { apiBase: st.api, aller: st.aller, titre: false, mode: st.page === 'bureaux' ? 'bureaux' : 'tournee', onChange: () => charger(true) });
    if (c.parentNode !== slot) { slot.appendChild(c); }
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    if (ev.target.closest('.pcl')) { return; }   // le module Clients a ses propres gestes
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id ? +a.dataset.id : null, v = a.dataset.v, m = st.mo;
    if (act === 'fermer-fond') { if (ev.target === a && !(m && m.busy)) { st.mo = null; rendre(); } return; }
    if (a.tagName === 'TR' && ev.target.closest('select, button, a, input')) { return; }
    ev.preventDefault();
    switch (act) {
      case 'fermer': if (!(m && m.busy)) { st.mo = null; rendre(); } break;
      case 'relire': charger(true); break;
      case 'tfb-connecter': C.connecter(() => charger(true)); break;
      case 'aller-commandes': if (st.aller) { st.aller('commandes'); } break;
      case 'jour': st.date = +v === 0 ? AUJ() : plus(st.date, +v); st.sel = null; st.ajout = { site: '', pos: '' }; charger(); break;
      case 'plan': {
        const T = st.D.tournees.filter(t => t.roule);
        // Seules les tournées qui roulent ce jour-là : le titre le dit (04/12/2026, audit fonctionnel, part 3, confort 6).
        imprimer('Plan des tournées · ' + jourLong(), `<h1>Les tournées qui roulent le ${esc(jourLong().charAt(0).toLowerCase() + jourLong().slice(1))}</h1><p>${nf(T.length)} ${pl(T.length, 'tournée', 'tournées')} · imprimé le ${esc(court(AUJ(), true))}</p>${T.map(feuilleHtml).join('')}`);
        break; }
      case 't-nouvelle': nouvelleTournee(); break;
      case 't-ouvrir': ouvrirTournee(id); break;
      case 't-fermer': case 't-fermer-fond': st.sel = null; st.ajout = { site: '', pos: '' }; rendre(); break;
      case 't-iti': itineraire(id, true); break;
      case 'a-haut': case 'a-bas': case 'a-retirer': {
        const t = tDe(st.sel), k = +v;
        if (!t || st.busy) { break; }
        const L = t.sites.slice(), s = sDe(L[k]), nom = s ? s.nom : 'le site';
        if (act === 'a-retirer') {
          if (!window.confirm('Retirer « ' + nom + ' » de la tournée « ' + t.nom + ' » ? Le site reste dans TF Buddy, et dans ses autres tournées.')) { break; }
          L.splice(k, 1); ecrireArrets(t, L, '« ' + nom + ' » retiré de la tournée « ' + t.nom + ' ».'); break;
        }
        const k2 = act === 'a-haut' ? k - 1 : k + 1;
        if (k2 < 0 || k2 >= L.length) { break; }
        [L[k], L[k2]] = [L[k2], L[k]];
        ecrireArrets(t, L, '« ' + nom + ' » est maintenant le ' + (k2 + 1) + (k2 ? 'e' : 'er') + ' arrêt.'); break; }
      case 'a-ajouter': {
        const t = tDe(st.sel), sid = +st.ajout.site, s = sDe(sid);
        if (!t || !s || st.busy) { break; }
        const L = t.sites.slice(), pos = st.ajout.pos === '' ? L.length : Math.min(L.length, +st.ajout.pos);
        L.splice(pos, 0, sid);
        ecrireArrets(t, L, '« ' + s.nom + ' » ajouté à la tournée « ' + t.nom + ' », ' + (pos + 1) + (pos ? 'e' : 'er') + ' arrêt.'); break; }
      case 'a-optimiser': if (st.sel) { optimiser(st.sel); } break;
      case 'a-garder': delete st.opt[st.sel + '|' + st.date]; rendre(); break;
      case 'a-appliquer': {
        const t = tDe(st.sel), O = st.opt[st.sel + '|' + st.date];
        if (!t || !O || !O.ordre) { break; }
        if (String(O.avant) !== String(t.sites)) { st.msg = { err: 'Les arrêts ont changé depuis le calcul : optimisez à nouveau.' }; delete st.opt[st.sel + '|' + st.date]; rendre(); break; }
        ecrireArrets(t, O.ordre, 'L’ordre proposé par TF Buddy est appliqué à la tournée « ' + t.nom + ' ».'); break; }
      case 'a-doc': { const t = tDe(st.sel); if (t) { ficheBureau(t, +a.dataset.b, +a.dataset.s); } break; }
      case 't-feuille': { const t = tDe(id); if (t) { imprimer('Feuille de route · ' + t.nom, `<h1>Feuille de route · ${esc(jourLong())}</h1>${feuilleHtml(t)}`); } break; }
      case 't-modifier': { const t = tDe(id); if (t) { ouvrirModifier(t); } break; }
      case 'couleur': m.f.color = v; rendre(); break;
      case 'recopier': { const j0 = Math.min.apply(null, m.jours), H0 = m.h[j0];
        // Les créneaux du premier jour, recopiés ; chaque jour garde les numéros de ses créneaux, dans l'ordre (modifiés, pas recréés).
        m.jours.forEach(j => { if (j !== j0) { const ids = m.h[j].map(x => x.id).filter(Boolean); m.h[j] = H0.map((x, n) => Object.assign({}, x, { id: ids[n] || 0 })); } }); rendre(); break; }
      case 'h-plus': if (m.h[+v].length < 6) { m.h[+v].push(creneauVide()); rendre(); } break;
      case 'h-moins': { const [j, n] = String(v).split('|').map(Number); m.h[j].splice(n, 1); if (!m.h[j].length) { m.h[j].push(creneauVide()); } rendre(); break; }
      case 'tournee-ok': enregistrerTournee(); break;
      case 't-effacer': { const t = tDe(m.id); if (t && window.confirm('Retirer la tournée « ' + t.nom + ' » de TF Buddy ? Ses sites restent, sans cette tournée.')) { st.sel = null; ecrireMo('tournee-effacer', { id: m.id }, 'Tournée « ' + t.nom + ' » retirée de TF Buddy.'); } break; }
      case 'f-ajouter': ouvrir('fermeture', { date: st.date >= AUJ() ? st.date : AUJ(), tournee: st.sel || '', type: 'holiday', raison: '' }); break;
      case 'f-ouvrir': { const f = st.D.fermetures.find(x => x.id === id); if (f) { ouvrir('fermeture', { date: f.date, tournee: f.tournee || '', type: f.type, raison: f.raison }, { id: f.id }); } break; }
      case 'f-ok': { const f = m.f; if (!/^\d{4}-\d{2}-\d{2}$/.test(String(f.date || ''))) { m.err = 'La date de la fermeture est attendue.'; rendre(); break; }
        // La raison est obligatoire, comme au panel TF Buddy (04/12/2026, audit A, gênant 10).
        if (!String(f.raison || '').trim()) { m.err = 'La raison de la fermeture est attendue.'; rendre(); break; }
        ecrireMo('fermeture', { id: m.id || 0, date: f.date, tournee: +f.tournee || 0, type: f.type, raison: f.raison }, 'Fermeture du ' + court(f.date, true) + ' enregistrée dans TF Buddy.'); break; }
      case 'f-effacer': if (window.confirm('Retirer cette fermeture ? La tournée roulera ce jour-là.')) { ecrireMo('fermeture-effacer', { id: m.id }, 'Fermeture retirée de TF Buddy.'); } break;
      case 's-nouveau': ouvrir('site-ass', { nom: '', adresse: '', cp: '', ville: '', acces: '', bureau: '', tournee: '', placeId: '', lat: null, lng: null }, { etape: 0, entre: true }); break;
      case 'sa-suivant': { const e = saValide(m); m.err = e; m.ok = null; if (!e) { m.etape += 1; } rendre(); break; }
      case 'sa-retour': m.err = null; m.ok = null; m.etape = Math.max(0, m.etape - 1); rendre(); break;
      case 'sa-aller': if (+v <= m.etape) { m.err = null; m.ok = null; m.etape = +v; rendre(); } break;
      case 'sa-tournee': m.f.tournee = v || ''; m.ok = null; m.err = null; rendre(); break;
      case 'sa-tournee-nouvelle': saNouvelleTournee(); break;
      case 'sa-creer': { m.etape = 1; const e = saValide(m); m.etape = 2; if (e) { m.err = e; rendre(); break; } saCreer(); break; }
      case 's-ouvrir': { const s = sDe(id); if (s) { ouvrir('site', { nom: s.nom, adresse: s.adresse, cp: s.cp, ville: s.ville, acces: s.acces == null ? '' : String(s.acces), placeId: '', lat: s.lat, lng: s.lng, client: s.client || '', q: '', bureau: '' }, { id: s.id, bureauPropre: s.bureauPropre || null }); } break; }
      case 's-client': m.f.client = v; m.f.q = ''; rendre(); break;
      case 's-client-changer': m.f.client = ''; rendre(); break;
      case 's-client-retirer': m.f.client = ''; m.f.q = ''; rendre(); break;
      case 'geo': geoChoisir(v); break;
      case 'cp': cpChoisir(v); break;
      case 'm-vies': verifierTva(); break;
      case 's-ok': { const f = m.f;
        if (!String(f.nom || '').trim()) { m.err = 'Le nom du site est attendu.'; rendre(); break; }
        if (!String(f.adresse || '').trim()) { m.err = 'L’adresse du site est attendue.'; rendre(); break; }
        if (String(f.acces || '').trim() && !/^\d+$/.test(String(f.acces).trim())) { m.err = 'Le temps sur place : un nombre de minutes.'; rendre(); break; }
        ecrireMo('site', { id: m.id || 0, nom: String(f.nom).trim(), adresse: String(f.adresse).trim(), cp: f.cp, ville: f.ville, acces: String(f.acces || '').trim(), placeId: f.placeId, lat: f.lat, lng: f.lng, bureau: +f.bureau || 0, client: +f.client || 0 },
          'Site « ' + String(f.nom).trim() + ' » enregistré dans TF Buddy.'); break; }
      case 's-effacer': { const s = sDe(m.id); if (s && window.confirm('Retirer le site « ' + s.nom + ' » de TF Buddy ? Il quitte ses tournées ; ses bureaux n’ont plus ce point de livraison.')) { ecrireMo('site-effacer', { id: m.id }, 'Site « ' + s.nom + ' » retiré de TF Buddy.'); } break; }
      case 'b-ajouter': if (window.DashClients && window.DashClients.ajouterBureau) { window.DashClients.ajouterBureau(); } break;
      case 'b-ouvrir': if (window.DashClients && window.DashClients.bureau) { window.DashClients.bureau(id); } break;
      case 'm-plus': st.lim += PAS; rendre(); break;
      case 'm-ouvrir': { const x = mDe(id); if (x) { ouvrirMembre(x); } break; }
      case 'm-ok': enregistrerMembre(); break;
      case 'm-retirer': { const x = mDe(m.id), b = bDe(+v); if (x && window.confirm('Retirer ' + nomPersonne(x) + ' du bureau « ' + (b ? b.nom : v) + ' » ?')) { ecrireMo('membre-bureau', { client: m.id, bureau: +v, retirer: 1 }, nomPersonne(x) + ' retiré·e du bureau.', true); } break; }
      case 'm-bureau': { const x = mDe(m.id); if (x && m.f.ajBureau) { const b = +m.f.ajBureau, dep = +m.f.ajDep || 0; m.f.ajBureau = ''; m.f.ajDep = ''; ecrireMo('membre-bureau', { client: m.id, bureau: b, departement: dep }, nomPersonne(x) + ' ajouté·e au bureau.', true); } break; }
      case 'm-ajouter': ouvrir('membre-ajout', { q: '', client: '', bureau: st.fb || '', dep: '' }); break;
      case 'ma-client': m.f.client = v; m.f.q = ''; rendre(); break;
      case 'ma-changer': m.f.client = ''; rendre(); break;
      case 'ma-ok': { const f = m.f; if (!f.client) { m.err = 'Choisissez le client.'; rendre(); break; } if (!f.bureau) { m.err = 'Choisissez le bureau.'; rendre(); break; }
        const c = st.D.clients.find(x => x.id === +f.client);
        ecrireMo('membre-bureau', { client: +f.client, bureau: +f.bureau, departement: +f.dep || 0 }, (c ? c.nom : 'La personne') + ' ajouté·e au bureau dans TF Buddy.'); break; }
    }
  }
  function saisie(ev) {
    const t = ev.target;
    if (t.closest('.pcl')) { return; }
    if (t.id === 'lv-date' && ev.type === 'change') { if (/^\d{4}-\d{2}-\d{2}$/.test(t.value)) { st.date = t.value; st.sel = null; charger(); } return; }
    // Sur la frappe seulement (05/12/2026, audit complet, part 6, B3) : le « change » de la sortie du champ redessinait la
    // vue et perdait le focus ; comme la recherche des demandes hors zone (clients.js).
    if (t.id === 'lv-q') { if (ev.type === 'input') { st.q = t.value; st.lim = PAS; rendre(); } return; }
    if (t.id === 'lv-fb' && ev.type === 'change') { st.fb = t.value; st.fd = ''; st.lim = PAS; rendre(); return; }
    if ((t.id === 'lv-fd' || t.id === 'lv-ft' || t.id === 'lv-fx') && ev.type === 'change') { st[t.id.slice(3)] = t.value; st.lim = PAS; rendre(); return; }
    if ((t.id === 'lv-a-site' || t.id === 'lv-a-pos') && ev.type === 'change') { st.ajout[t.id === 'lv-a-site' ? 'site' : 'pos'] = t.value; rendre(); return; }
    if (t.dataset && t.dataset.actChange && ev.type === 'change') {
      const val = +t.value, id = +t.dataset.id;
      if (t.dataset.actChange === 'site-tournee') { const s = sDe(id), T = tDe(val); ecrire('site-tournee', { site: id, tournee: val }, s ? (val ? '« ' + s.nom + ' » passe dans la tournée « ' + (T ? T.nom : val) + ' ».' : '« ' + s.nom + ' » n’est plus dans aucune tournée.') : null); }
      else if (t.dataset.actChange === 'bureau-site') { const b = bDe(id), S = sDe(val); ecrire('bureau-site', { bureau: id, site: val }, b ? (val ? '« ' + b.nom + ' » est livré au site « ' + (S ? S.nom : val) + ' ».' : '« ' + b.nom + ' » n’a plus de site.') : null); }
      return;
    }
    const m = st.mo;
    if (!m || !t.dataset) { return; }
    if (t.dataset.hj) {
      const j = +t.dataset.hj;
      if (t.dataset.k === 'on') { m.jours = t.checked ? m.jours.concat(j) : m.jours.filter(x => x !== j); rendre(); return; }
      m.h[j][+t.dataset.hi || 0][t.dataset.k] = t.value; return;
    }
    if (!t.dataset.f) { return; }
    const k = t.dataset.f, val = t.type === 'checkbox' ? t.checked : t.value;
    m.f[k] = val;
    if ((m.type === 'site' || m.type === 'site-ass') && k === 'adresse' && ev.type === 'input') { geoChercher(val); }
    if (m.type === 'tournee' && k === 'postcodes' && ev.type === 'input') { cpsChercher(val); }
    // Le bloc VIES suit la frappe, pas la sortie du champ (05/12/2026, audit complet, part 6, B4) : le « change » du départ
    // remplaçait « Vérifier la TVA » sous le pointeur, et le premier clic se perdait.
    if (m.type === 'membre' && ((k === 'tax_number' && ev.type === 'input') || k === 'b2b')) { if (k === 'tax_number') { m.vies = null; } const el = st.el.querySelector('#lv-vies'); if (el) { el.innerHTML = viesBloc(m); } }
    if (m.type === 'site-ass' && k === 'tournee' && ev.type === 'change') { m.ok = null; m.err = null; rendre(); }
    if ((m.type === 'membre' && k === 'ajBureau') || (m.type === 'membre-ajout' && k === 'bureau')) { if (ev.type === 'change') { if (k === 'ajBureau') { m.f.ajDep = ''; } else { m.f.dep = ''; } rendre(); } }
    if ((m.type === 'membre-ajout' || m.type === 'site') && k === 'q' && ev.type === 'input') { rendre(); }
  }
  // Échap ferme la fenêtre, puis le tiroir (pas quand une fenêtre ou l'assistant de tournée du module Clients est ouvert :
  // ils ont leur Échap ; ni l'assistant « Nouveau site » passé sa première étape : la croix le ferme).
  document.addEventListener('keydown', ev => {
    if (ev.key !== 'Escape' || !st.el || !document.body.contains(st.el) || document.querySelector('.pcl .confirm, .pcl .pcl-tir-t')) { return; }
    // L'aperçu d'un document (doc.js) a son Échap : il se ferme seul, le tiroir reste (05/12/2026, audit complet, part 6, B12).
    if (document.getElementById('db-doc')) { return; }
    if (st.mo && st.mo.type === 'site-ass' && st.mo.etape > 0) { return; }
    if (st.mo) { if (!st.mo.busy) { st.mo = null; rendre(); } } else if (st.sel) { st.sel = null; rendre(); }
  }, true);

  window.DashLivraison = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.aller = o.aller || st.aller; st.onCompte = o.onCompte || st.onCompte;
      const page = PAGES.includes(o.page) ? o.page : 'tournees', neuf = !st.el || st.shop !== String(shop);
      if (neuf) {
        Object.assign(st, { shop: String(shop), date: AUJ(), D: null, err: null, sel: null, iti: {}, mo: null, msg: null, q: '', fb: '', lim: PAS, geo: {} });
        st.el = document.createElement('div'); st.el.className = 'lv-module';
        st.el.innerHTML = '<div class="lv-page"></div><div class="lv-pcl"></div>';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie);
      }
      if (page !== st.page) { st.mo = null; st.msg = null; if (page !== 'tournees') { st.sel = null; } }
      st.page = page;
      // Depuis Commandes : la tournée à ouvrir.
      const voir = o.intention != null && typeof o.intention !== 'object' ? +o.intention : o.intention && o.intention.tournee ? +o.intention.tournee : null;
      if (voir && page === 'tournees') { st.sel = voir; }
      clientsMonter();
      if (neuf) { charger(); } else { rendre(); if (voir && tDe(voir)) { ouvrirTournee(voir); } }
      return st.el;
    },
    relire() { if (st.el) { charger(true); if (window.DashClients && st.page === 'bureaux') { window.DashClients.relire(); } } },
  };
})();
