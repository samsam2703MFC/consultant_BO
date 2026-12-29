/* Dashboard magasin › Mon équipe (23/11/2026, étape 1 ; maquettes panel/docs/maquettes/equipe-gestion/).
 *
 * La gestion de l'équipe du panel TF Buddy, reprise pour le cockpit (le paquet panel-team-files : la carte des
 * responsabilités et le planning). Trois onglets :
 *   - RESPONSABILITÉS : qui a quel poste, et les produits qui en dépendent (le secteur du poste) ; la fiche de la personne
 *     choisie ; « Modifier les affectations » (ce que le changement donne avant d'enregistrer) ;
 *   - PLANNING : le planogramme des horaires — vue Jour (une ligne par personne, ses services en barres ; dessous, les
 *     linéaires : la présence quart d'heure par quart d'heure face aux tickets habituels, les temps morts, une ligne par
 *     secteur et le comptoir), vue Semaine (la grille des heures, une petite barre par service, les linéaires
 *     de chaque jour dessous), vue Mois (les heures de chacun jour par jour, chaque jour et chaque semaine face au budget) ;
 *     le BUDGET D'HEURES : les frais de personnel du planning face au CA du jour (la caisse, comptoir + B2B, pour un jour
 *     passé ; la projection aujourd'hui ; l'objectif du magasin pour un jour à venir), cible du réseau
 *     17 %, or (--prize) au-dessus, rouge au-dessus de 20 %, noir au-dessus de 22 % (personnelPaliers, réglables), et ce qu'il
 *     faut retirer pour revenir à la cible ; au jour, la souris suffit : tirer une ligne sur celle d'une personne lui
 *     crée un service, glisser ou étirer une barre le change ; la fenêtre montre l'effet sur le comptoir, les secteurs et
 *     le budget avant d'enregistrer ; les ETP planifiés (jour, semaine, mois) et, au mois seulement, le CA par ETP face
 *     à la cible du réseau (13 000 €, la jauge sous celle du budget ; 24/11/2026 : « seulement par mois, pas par
 *     semaine ») ;
 *   - PRIMES (24/11/2026, « mettre les primes dans l'icône Mon équipe, après le planning ») : la page des primes du
 *     dashboard (?vue=primes, rendPrimes de dashboard.js), qui reprend cette rangée d'onglets ; l'onglet n'est là que si
 *     le dashboard passe `primes` (le geste qui l'ouvre).
 * LA FICHE D'UNE PERSONNE (24/11/2026, variante A de la maquette fiche-personne) : « Fiche complète » dans
 * Responsabilités, ou un clic sur un nom (semaine, mois) ; six onglets (identité et contrat, heures et coût, évaluations,
 * ventes des 12 semaines, compétences et postes, primes) ; routes de panel/src/equipe_fiche.php.
 * Routes (panel/src/equipe.php) : GET /dashboard/equipe/carte, POST …/postes, GET …/planning, GET …/planning/pdf,
 * POST|PATCH|DELETE …/service.
 *
 * `window.DashEquipe.racine(shop, {apiBase, aller, bureau, primes})` rend l'élément du module, gardé d'un rendu à l'autre ;
 * `relire()` relit tout ; `onglet('resp' | 'planning')` choisit l'onglet (le retour depuis la page des primes) ;
 * `bureau()` ouvre la demande au bureau du dashboard.
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const fE = n => (Math.round(n) || 0).toLocaleString('fr-BE').replace(/\s/g, ' ') + ' €';
  const fH = n => { const r = Math.round(n * 2) / 2; return (Number.isInteger(r) ? String(r) : r.toFixed(1).replace('.', ',')) + ' h'; };
  const fP = x => x.toFixed(1).replace('.', ',') + ' %';
  const fEh = x => x.toFixed(2).replace('.', ',') + ' €/h';
  const mn = t => { const m = /^(\d{1,2}):(\d{2})/.exec(String(t || '')); return m ? 60 * +m[1] + +m[2] : null; };
  const hh = x => String(Math.floor(x / 60)).padStart(2, '0') + ':' + String(x % 60).padStart(2, '0');
  const hc = x => Math.floor(x / 60) + 'h' + (x % 60 ? String(x % 60).padStart(2, '0') : '');
  const dm = m => m >= 60 ? Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0') : m + ' min';
  // « de Emma », « de octobre » → « d’Emma », « d’octobre » : l'élision devant une voyelle ou un h muet (05/12/2026, audit
  // complet, part 2, B17).
  const deNom = n => (/^[aeiouhàâäéèêëîïôöùûüœæ]/i.test(String(n || '')) ? 'd’' : 'de ') + n;
  const ini = n => String(n || '?').split(/\s+/).filter(Boolean).map(x => x[0]).slice(0, 2).join('').toUpperCase();
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const dt = s => new Date(s + 'T12:00:00');
  const plus = (s, n) => { const d = dt(s); d.setDate(d.getDate() + n); return ymd(d); };
  const lundiDe = s => { const d = dt(s); d.setDate(d.getDate() - (d.getDay() + 6) % 7); return ymd(d); };
  const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const long = s => { const d = dt(s); const j = JOURS[d.getDay()]; return j[0].toUpperCase() + j.slice(1) + ' ' + d.getDate() + ' ' + MOIS[d.getMonth()] + ' ' + d.getFullYear(); };
  const court = s => { const d = dt(s); return JOURS[d.getDay()].slice(0, 3).replace(/^./, c => c.toUpperCase()) + ' ' + d.getDate(); };
  const wd = s => { const g = dt(s).getDay(); return String(g === 0 ? 7 : g); };
  const AUJ = ymd(new Date());
  const moisDe = s => s.slice(0, 8) + '01';
  const moisPlus = (s, n) => { const d = dt(moisDe(s)); d.setMonth(d.getMonth() + n); return ymd(d).slice(0, 8) + '01'; };
  const nbJours = s => { const d = dt(moisDe(s)); return new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate(); };
  const LETTRE = ['D', 'L', 'M', 'M', 'J', 'V', 'S'];
  // Un poste de comptoir : un poste général dont le nom dit la vente (fr, nl, pl, en).
  const COMPTOIR = /vente|vendeu|comptoir|caisse|verkoop|kassa|sprzeda|kasa|sales|counter/i;
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;

  const st = { shop: null, api: '../api/cockpit', el: null, aller: null, bureau: null, primes: null, onglet: 'resp',
    R: null, Rerr: null, sel: null, q: '', secteur: '', tousProduits: false, mod: null,
    PJ: null, PS: null, PM: null, Perr: null, vue: 'tableau', ouvrir: null, jour: AUJ, lundi: lundiDe(AUJ), mois: moisDe(AUJ), edit: null, edSection: null, as: null, glisse: null,
    opts: { assistant: false, taches: false, matrice: false, recopie: false, proposition: false }, propDu: null, O: null, optMod: false,
    pdf: null, rec: null, M: null, mat: null, flash: null, occupe: false, fp: null, des: null, desOuv: false,
    // La vue Liste de Responsabilités (04/12/2026, audit E, gênants 3 et 7) : toute l'équipe, lue par personnel.js.
    L: null, Lerr: null, rv: 'carte', lStatut: 'actives', lTri: 'nom', lSens: 1 };

  /* ── L'API ──────────────────────────────────────────────────────────────────────────────────────────────────── */
  const json = r => r.json().catch(() => ({})).then(j => (r.ok ? j : Promise.reject(Object.assign(new Error((j && j.error) || ('HTTP ' + r.status)), { j, code: r.status }))));
  const lire = (p, prm) => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(json);
  const envoyer = (m, p, corps) => fetch(st.api + p, { method: m, credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify(Object.assign({ shop: +st.shop }, corps)) }).then(json);
  /** Une écriture nouvelle (04/12/2026 : supprimer une note) : avec le jeton du compte TF Buddy du magasin, lui seul. */
  const envoyerMagasin = (m, p, corps) => (window.DashTfb ? window.DashTfb.entetes(st.shop, st.api) : Promise.resolve({}))
    .then(h => fetch(st.api + p, { method: m, credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h), body: JSON.stringify(Object.assign({ shop: +st.shop }, corps)) }))
    .then(json).catch(e => { if (e.j && e.j.magasinExpire && window.DashTfb) { window.DashTfb.oublier(st.shop); } throw e; });
  /**
   * L'échec d'une écriture au panel (postes, services, semaines, fiche, notes, absences), qui part avec le compte TF Buddy
   * du magasin seul (04/12/2026, audit fonctionnel, 7, Différent 2) : son texte. Un refus de droits : `o.connecter`, pour
   * proposer de connecter le compte du magasin ; sans réponse, l'issue est incertaine : relire, ne pas recommencer.
   */
  const point = t => (/[.!?)]$/.test(t) ? t : t + '.');
  const echec = (o, e, debut) => {
    o.connecter = !!(e.j && e.j.refus);
    if (e.j && e.j.incertain) { return 'Issue incertaine : TF Buddy n’a pas répondu. Relisez le planning avant de recommencer.'; }
    return o.connecter ? point(e.message) : debut + point(e.message + (e.j && e.j.detail ? ' (' + e.j.detail + ')' : ''));
  };
  /** La question avant un geste qui efface ou perd ce qui est saisi (05/12/2026, audit complet, part 2, D3) : la fenêtre
   *  `.confirm` du design system au lieu de window.confirm, au-dessus des fenêtres du module, hors de st.el (un rendu ne
   *  l'efface pas). Annuler, Échap ou un clic à côté : non. `texte` en clair (les retours à la ligne gardés). Promise<boolean>. */
  let confHote = null;
  function confirmer(titre, texte, oui, danger) {
    return new Promise(res => {
      if (!confHote) { confHote = document.createElement('div'); confHote.className = 'eqp-conf'; document.body.appendChild(confHote); }
      const cle = e => { if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); fin(false); } };
      const fin = v => { confHote.innerHTML = ''; document.removeEventListener('keydown', cle, true); res(v); };
      confHote.innerHTML = `<div class="confirm" data-eqp-conf-voile="1"><div class="confirm__box card" role="alertdialog" aria-modal="true" aria-labelledby="eqp-conf-t"><h3 id="eqp-conf-t">${esc(titre)}</h3>${texte ? `<p class="eqp-conf-p">${esc(texte).replace(/\n/g, '<br>')}</p>` : ''}<div class="confirm__actions"><button type="button" class="btn btn--ghost" data-eqp-conf-non="1">Annuler</button><button type="button" class="btn ${danger ? 'confirm__danger' : 'btn--primary'}" data-eqp-conf-oui="1">${esc(oui)}</button></div></div></div>`;
      confHote.querySelector('[data-eqp-conf-non]').addEventListener('click', () => fin(false));
      confHote.querySelector('[data-eqp-conf-oui]').addEventListener('click', () => fin(true));
      confHote.querySelector('[data-eqp-conf-voile]').addEventListener('click', e => { if (e.target === e.currentTarget) { fin(false); } });
      document.addEventListener('keydown', cle, true);
      confHote.querySelector('[data-eqp-conf-non]').focus();
    });
  }
  const lienConnecter = o => (o && o.connecter ? ' <button type="button" class="linklike" data-eqp-connecter="1">Connecter le compte TF Buddy du magasin</button>' : '');
  /** Une lecture avec le jeton du magasin s'il est connecté (lot 4 : la fiche d'une personne chez TF Buddy, ses postes et niveaux). */
  const lireMagasin = (p, prm) => (window.DashTfb ? window.DashTfb.entetes(st.shop, st.api).catch(() => ({})) : Promise.resolve({}))
    .then(h => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(json);
  if (window.DashApi && window.DashApi.noter) { /* l'index de l'API compte ses appels lui-même */ }

  function lireCarte() {
    st.Rerr = null;
    return lire('/dashboard/equipe/carte').then(r => { st.R = r; if (!st.sel || !r.employes.some(e => e.id === st.sel)) { st.sel = r.employes[0] ? r.employes[0].id : null; } })
      .catch(e => { st.Rerr = e.message; st.R = null; }).finally(rendre);
  }
  function lirePlanning(quoi) {
    st.Perr = null;
    const prm = quoi === 'jour' ? { du: st.jour, jours: 1 } : quoi === 'mois' ? { du: st.mois, jours: nbJours(st.mois) } : { du: st.lundi, jours: 7 };
    return lire('/dashboard/equipe/planning', prm)
      .then(r => { if (quoi === 'jour') { st.PJ = r; } else if (quoi === 'mois') { st.PM = r; } else { st.PS = r; } rouvrirSi(); })
      .catch(e => { st.Perr = e.message; }).finally(rendre);
  }
  function relireTout() { lireCarte(); lireOptions(); lireDesactives(); lireListe(); lirePlanning('semaine'); if (st.onglet === 'planning' && (st.vue === 'jour' || st.vue === 'mois')) { lirePlanning(st.vue); } }
  /** Les options du magasin (23/11/2026, « ces modules doivent être dans une option, pas dans le module principal ») :
   *  éteintes par défaut ; la matrice ne se lit que si son option est allumée. */
  function lireOptions() {
    return lire('/dashboard/equipe/options').then(r => { st.O = r.liste || []; st.opts = Object.assign({ assistant: false, taches: false, matrice: false, recopie: false, coupes: false, proposition: false }, r.options || {}); st.coupes = r.coupes || null; if (st.opts.matrice) { lireMatrice(); } else { st.M = null; } })
      .catch(() => { st.O = null; }).finally(() => { rendre(); ouvrirPropose(); });
  }
  /** Le planning affiché : le jour, le mois, sinon la semaine. */
  const planVue = () => st.vue === 'jour' ? st.PJ : st.vue === 'mois' ? st.PM : st.PS;

  /* ── Le calcul d'un jour : services (avec la modification en cours), coût, présence, linéaires ──────────────── */
  function equipeDe(P) { const m = new Map(); (P.employes || []).forEach(e => m.set(e.id, e)); return m; }
  const comptoir = e => (e.postes || []).some(p => !p.secteur && COMPTOIR.test(p.nom || ''));
  const secteurNom = (P, id) => ((P.secteurs || []).find(s => s.id === id) || {}).nom || ('Secteur ' + id);
  const fusion = L => { const r = []; L.slice().sort((a, b) => a[0] - b[0]).forEach(([a, b]) => { const d = r[r.length - 1]; if (d && a <= d[1]) { d[1] = Math.max(d[1], b); } else { r.push([a, b]); } }); return r; };
  const trous = (L, a, b) => { const r = []; let c = a; fusion(L).forEach(([x, y]) => { if (x > c) { r.push([c, Math.min(x, b)]); } c = Math.max(c, y); }); if (c < b) { r.push([c, b]); } return r.filter(([x, y]) => y > x); };

  /** Les absences d'un jour (27/11/2026, panel/src/equipe_absences.php) : par service absent (payée : son service est au
   *  planning ; non payée : il en est retiré), les services des remplaçants, les extérieurs. Une absence payée dont le
   *  service a quitté le panel est oubliée ; un remplaçant dont le service a quitté le panel ne compte plus. */
  function absJour(J) {
    if (J._abs) { return J._abs; }
    const ids = new Set((J.services || []).map(s => s.id)), parSv = new Map(), sans = [], remp = new Map(), ext = [];
    (J.absences || []).forEach(a => {
      if (ids.has(a.service)) { parSv.set(a.service, a); } else if (!a.payee) { sans.push(a); } else { return; }
      if (a.remplacantService && ids.has(a.remplacantService)) { remp.set(a.remplacantService, a); } else if (a.externe) { ext.push(a); }
    });
    return (J._abs = { parSv, sans, remp, ext, ids });
  }
  /** Les services d'un jour, la modification `edit` appliquée ({id, employe, de, a, suppr}). Une personne absente n'y est
   *  pas (elle n'est pas là) ; son remplaçant y est, marqué ; un extérieur y entre aux heures de l'absence. */
  function servicesDe(J, edit) {
    const A = absJour(J);
    let L = (J.services || []).filter(s => !A.parSv.has(s.id)).map(s => ({ id: s.id, employe: s.employe, de: mn(s.de), a: mn(s.a), remplace: A.remp.get(s.id) || null }));
    A.ext.forEach(a => { const s = (J.services || []).find(x => x.id === a.service); L.push({ id: 'x' + a.id, employe: -a.id, de: mn(s ? s.de : a.de), a: mn(s ? s.a : a.a), ext: a, remplace: a }); });
    if (edit && edit.date === J.date && edit.lignes) {
      // La fenêtre d'un service (09/12/2026) : les lignes de la personne (modifiées, retirées, ajoutées).
      const par = new Map(edit.lignes.filter(l => l.id).map(l => [l.id, l])), ret = new Set(edit.retires || []);
      L = L.filter(s => !ret.has(s.id)).map(s => par.has(s.id) ? Object.assign({}, s, { de: par.get(s.id).de, a: par.get(s.id).a, edite: true }) : s);
      if (edit.employe) { edit.lignes.filter(l => !l.id).forEach(l => L.push({ id: 0, employe: edit.employe, de: l.de, a: l.a, edite: true })); }
    } else if (edit && edit.date === J.date) {
      if (edit.id) { L = L.map(s => s.id === edit.id ? Object.assign({}, s, { de: edit.de, a: edit.a, edite: true }) : s).filter(s => !(edit.suppr && s.id === edit.id)); }
      else if (!edit.suppr && edit.employe) { L.push({ id: 0, employe: edit.employe, de: edit.de, a: edit.a, edite: true }); }
    }
    return L;
  }
  /** Les linéaires d'une équipe : les secteurs tenus par quelqu'un, puis le comptoir s'il existe. */
  function lineaires(P) {
    const E = P.employes || [];
    const L = (P.secteurs || []).filter(s => E.some(e => (e.secteurs || []).includes(s.id))).map(s => ({ nom: s.nom, f: e => (e.secteurs || []).includes(s.id), comptoir: false }));
    if (E.some(comptoir)) { L.push({ nom: 'Comptoir', f: comptoir, comptoir: true }); }
    return L;
  }
  /** La personne d'un service : un extérieur prend le rôle de l'absente (ses postes, ses secteurs) et son propre taux. */
  const persSv = (eq, s) => s.ext ? Object.assign({}, eq.get(s.ext.employe) || {}, { id: s.employe, nom: s.ext.externe.nom, taux: s.ext.externe.taux, franchise: false, externe: true }) : (eq.get(s.employe) || { nom: 'Employé ' + s.employe });
  function calculJour(P, J, edit) {
    const eq = equipeDe(P), sv = servicesDe(J, edit), A = absJour(J);
    let h = 0, cout = 0, sansTaux = 0, hP = 0;
    // hP : les heures payées (taux > 0), les seules que le levier du budget peut retirer ; le franchisé et un stage à
    // 0 €/h ne coûtent rien (05/12/2026, audit complet, part 2, B6).
    sv.forEach(s => { const e = persSv(eq, s); const d = (s.a - s.de) / 60; h += d; if (e.taux > 0) { hP += d; } if (e.taux == null && !e.franchise) { sansTaux += d; } cout += d * (e.taux || 0); });
    // Les absences : payée, son coût reste (sans présence) ; non payée, rien. Avec son remplaçant, s'il y en a un.
    const abs = [];
    const rpDe = a => a.remplacantService && A.ids.has(a.remplacantService) ? { nom: (eq.get(a.remplacant) || {}).nom || 'Employé ' + a.remplacant, service: a.remplacantService } : a.externe ? { nom: a.externe.nom, externe: true } : null;
    (J.services || []).forEach(s => { const a = A.parSv.get(s.id); if (!a) { return; } const e = eq.get(s.employe) || {}, d = (mn(s.a) - mn(s.de)) / 60, part = a.payee ? absPart(e.statut, a.motif, a.jour) : 0;
      abs.push({ id: s.id, employe: s.employe, de: mn(s.de), a: mn(s.a), abs: a, h: d, part, cout: d * (e.taux || 0) * part, rp: rpDe(a) }); });
    A.sans.forEach(a => abs.push({ id: 0, employe: a.employe, de: mn(a.de), a: mn(a.a), abs: a, h: (mn(a.a) - mn(a.de)) / 60, part: 0, cout: 0, rp: rpDe(a) }));
    const coutAbs = abs.reduce((x, y) => x + y.cout, 0), hAbs = abs.reduce((x, y) => x + (y.part > 0 ? y.h : 0), 0);
    cout += coutAbs;
    const ouv = (P.ouvertures || {})[wd(J.date)] || null;
    const lin = lineaires(P).map(l => {
      const cv = sv.filter(s => l.f(persSv(eq, s))).map(s => [s.de, s.a]);
      return Object.assign({}, l, { cv: fusion(cv), n: new Set(sv.filter(s => l.f(persSv(eq, s))).map(s => s.employe)).size,
        trous: l.comptoir && ouv && cv.length ? trous(cv, ouv[0], ouv[1]) : [], vide: !cv.length });
    });
    // Le CA des % (23/11/2026, Sam : « le chiffre du jour complet, comptoir + B2B ») : la caisse d'un jour passé, la
    // projection aujourd'hui (J.ca, J.caSource), sinon l'objectif. `objectif` reste le nom du CA de base dans les calculs.
    const base = J.ca > 0 ? J.ca : J.objectif;
    return { sv, eq, h, cout, sansTaux, ouv, lin, objectif: base, prevu: J.objectif, caSource: J.ca > 0 ? J.caSource : (J.objectif ? 'prevu' : null), pct: base ? cout / base * 100 : null,
      presents: new Set(sv.map(s => s.employe)).size, abs, coutAbs, hAbs, hP, nAbs: new Set(abs.map(x => x.employe)).size, pctSans: base && coutAbs ? (cout - coutAbs) / base * 100 : null };
  }
  // Le niveau se lit sur le pourcentage tel qu'il s'affiche, au dixième (25/11/2026 : 17,03 % s'affichait « 17,0 % » en
  // orange, à côté de « dans la cible »).
  const niveau = (P, x) => { const b = P.budget || { cible: 17, rouge: 20, noir: 22 }; x = Math.round(x * 10) / 10; return x <= b.cible ? 'ok' : x <= b.rouge ? 'orange' : x <= b.noir ? 'rouge' : 'noir'; };
  const marq = (P, x, cl) => x == null ? '<span class="eqp-tiret">—</span>' : `<span class="eqp-m eqp-m-${niveau(P, x)}${cl ? ' ' + cl : ''}" title="${esc(NIV[niveau(P, x)](P))}">${fP(x)}</span>`;
  /** Les heures du budget (05/12/2026, audit complet, part 2, B6) : la cible moins le coût des absences payées, au coût
   *  moyen des heures payées (`hP`, taux > 0) ; les heures à 0 €/h (franchisé, stage) n'y coûtent rien et s'y ajoutent.
   *  null sans CA ou sans heure payée. */
  const heuresBudget = (P, ca, cAbs, cout, h, hP) => ca && hP > 0 && cout - cAbs > 0 ? (h - hP) + Math.max(0, P.budget.cible / 100 * ca - cAbs) / ((cout - cAbs) / hP) : null;
  /** D'où vient le CA d'un jour, en clair. */
  const SRC_CA = { reel: 'de CA (caisse : comptoir + B2B)', projection: 'de CA projeté (comptoir + B2B)', encours: 'de CA à cette heure (comptoir + B2B)', prevu: 'de CA prévu (l’objectif)' };
  /** Le CA de plusieurs jours : la caisse pour les jours passés, l'objectif pour les autres. */
  const srcCaJours = CJ => { const r = CJ.filter(c => c.objectif && c.caSource !== 'prevu').length, p = CJ.filter(c => c.objectif && c.caSource === 'prevu').length; return r && p ? 'de CA (caisse comptoir + B2B les jours passés, objectif ensuite)' : r ? 'de CA (caisse : comptoir + B2B)' : 'de CA prévu'; };
  const NIV = { ok: P => 'dans la cible de ' + P.budget.cible + ' %', orange: P => 'au-dessus de la cible (' + P.budget.cible + ' %)', rouge: P => 'au-dessus de ' + P.budget.rouge + ' %', noir: P => 'au-dessus de ' + P.budget.noir + ' %' };

  /* ── Le cadre ────────────────────────────────────────────────────────────────────────────────────────────────── */
  function rendre() {
    if (!st.el) { return; }
    const garde = st.el.querySelector('.eqp-pg-defil'), x = garde ? garde.scrollLeft : 0, gAb = st.el.querySelector('.eqp-ab-fo'), yAb = gAb ? gAb.scrollTop : 0;
    // Primes (24/11/2026) : après le planning ; la page est celle du dashboard (st.primes l'ouvre).
    const tabs = [['resp', 'Responsabilités'], ['planning', 'Planning']].concat(st.primes ? [['primes', 'Primes']] : []).map(([k, l]) => `<button type="button" class="page-tabs__tab${st.onglet === k ? ' is-on' : ''}" data-eqp-onglet="${k}">${l}</button>`).join('');
    const nOpt = Object.values(st.opts).filter(Boolean).length;
    st.el.innerHTML = `<nav class="page-tabs eqp-tabs" aria-label="Mon équipe">${tabs}<span class="eqp-sp"></span><button type="button" class="btn btn--sm btn--ghost eqp-opt-btn" data-eqp-options="1"${st.O ? '' : ' disabled'}>Options${nOpt ? ' · ' + nOpt + ' allumée' + (nOpt > 1 ? 's' : '') : ''}</button></nav>${st.flash ? `<div class="eqp-flash ${st.flash[0]}" role="status">${esc(st.flash[1])}</div>` : ''}`
      + (st.onglet === 'resp' ? rendResp() : rendPlanning()) + rendModale() + rendRecopie() + rendMatrice() + rendEditeurModal() + rendAbsence() + rendAssistant() + rendOptions() + rendFichePersonne();
    const g2 = st.el.querySelector('.eqp-pg-defil'); if (g2) { g2.scrollLeft = x; }
    const gAb2 = st.el.querySelector('.eqp-ab-fo'); if (gAb2) { gAb2.scrollTop = yAb; }
    brancher();
  }
  function flash(type, msg) { st.flash = [type, msg]; rendre(); setTimeout(() => { if (st.flash && st.flash[1] === msg) { st.flash = null; rendre(); } }, 5000); }

  /* ── Responsabilités ─────────────────────────────────────────────────────────────────────────────────────────── */
  function rendResp() {
    if (st.Rerr) { return `<div class="eqp-err">Impossible de lire la carte de l’équipe : ${esc(st.Rerr)}. <button type="button" class="linklike" data-eqp-relire="1">Réessayer</button></div>`; }
    const R = st.R;
    if (!R) { return '<div class="eqp-attente">Lecture de l’équipe…</div>'; }
    const r = R.resume, sec = new Map(R.secteurs.map(s => [s.id, s]));
    const kpis = `<section class="card eqp-kpis"><div class="kpi-row">
      <div class="kpi"><div class="kpi__value">${r.employes}</div><div class="kpi__label">Employés actifs</div><div class="kpi__note">${r.sansPoste ? 'dont ' + r.sansPoste + ' sans poste' : 'chacun a un poste'}</div></div>
      <div class="kpi"><div class="kpi__value">${r.postesOccupes}</div><div class="kpi__label">Postes occupés</div><div class="kpi__note">sur ${r.postes} au panel</div></div>
      <div class="kpi"><div class="kpi__value">${r.couverts}</div><div class="kpi__label">Produits affectés</div><div class="kpi__note">sur ${r.produits} de l’assortiment</div></div>
      <div class="kpi"><div class="kpi__value${r.nonCouverts ? ' eqp-kpi-ko' : ''}">${r.nonCouverts}</div><div class="kpi__label">Produits sans responsable</div><div class="kpi__note">${r.nonCouverts ? '<span class="eqp-kpi-ko">à compléter</span> · ' : ''}${r.secteursVides} secteur${r.secteursVides > 1 ? 's' : ''} vide${r.secteursVides > 1 ? 's' : ''}, ${R.produitsSansSecteur.length} sans secteur</div></div>
    </div></section>`;
    const q = st.q.trim().toLocaleLowerCase();
    const visible = e => !q || [e.nom, ...(e.fonctions || []), ...e.postes.map(p => p.nom), ...e.secteurs.flatMap(id => (sec.get(id) || { produits: [] }).produits.map(p => p.nom))].join(' ').toLocaleLowerCase().includes(q);
    const cols = R.secteurs.filter(s => !st.secteur || String(s.id) === st.secteur);
    // Le filtre secteur garde aussi les seules personnes qui y ont un poste (05/12/2026, audit complet, part 2, A2).
    const duSecteur = e => !st.secteur || e.postes.some(p => String(p.secteur) === st.secteur);
    const lignes = R.employes.filter(e => visible(e) && duSecteur(e)).map(e => {
      const cell = s => { const ps = e.postes.filter(p => p.secteur === s.id); return `<td>${ps.length ? ps.map(p => `<span class="chip chip--neutral">${esc(p.nom)}</span>`).join('') + `<span class="sub">${s.produits.length} produits</span>` : '<span class="eqp-tiret" aria-label="Aucune affectation">—</span>'}</td>`; };
      return `<tr class="eqp-ligne${e.id === st.sel ? ' is-sel' : ''}" data-eqp-sel="${e.id}"><td><div class="eqp-pers"><span class="eqp-av">${esc(ini(e.nom))}</span><span><b>${esc(e.nom)}</b>${lettreChip(e)}<span class="sub">${esc((e.fonctions || []).join(', ') || '—')}${e.postes.length ? '' : ' · <span class="eqp-vide">aucun poste</span>'}</span></span></div></td>${cols.map(cell).join('')}<td>${e.autres.length ? e.autres.map(n => `<span class="chip chip--draft">${esc(n)}</span>`).join('') : '<span class="eqp-tiret">—</span>'}</td></tr>`;
    }).join('') || `<tr><td colspan="${cols.length + 2}" class="eqp-vide-l">${R.employes.length ? 'Aucun résultat pour ces filtres.' : 'Aucun employé actif dans ce magasin.'}</td></tr>`;
    const th = cols.map(s => `<th class="${s.employes.length ? '' : 'eqp-gap'}">${esc(s.nom)}<span class="sub">${s.produits.length} produits${s.employes.length ? '' : ' · vide'}</span></th>`).join('');
    // Le bloc « À compléter » (secteurs sans personne, produits et postes sans secteur) est retiré le 23/11/2026, à la
    // demande de Sam : il ne servait pas à faire les horaires. Reste l'assortiment vide, sans quoi la carte ne dit rien.
    const alerte = r.produits ? '' : '<div class="eqp-err">Aucun produit dans l’assortiment actif du magasin : la carte ne peut rien dire.</div>';
    const nTel = st.L ? st.L.sansTelephone : 0;
    const alerteTel = nTel ? `<p class="eqp-tel-alerte">${nTel} personne${nTel > 1 ? 's' : ''} sans téléphone valide : ${nTel > 1 ? 'elles ne peuvent' : 'elle ne peut'} pas se connecter à l’app employés. <button type="button" class="linklike" data-eqp-sanstel="1">${nTel > 1 ? 'Les voir' : 'La voir'}</button></p>` : '';
    const seg = window.DashPersonnel ? `<div class="seg" role="group" aria-label="Affichage">${[['carte', 'Carte'], ['liste', 'Liste']].map(([k, l]) => `<button type="button" class="${st.rv === k ? 'is-on' : ''}" data-eqp-rv="${k}">${l}</button>`).join('')}</div>` : '';
    if (st.rv === 'liste' && window.DashPersonnel) { return `<p class="eqp-sous">Toute l’équipe du magasin, comme TF Buddy la tient : rôle, contrat, langue, taux, note moyenne et accès.</p>${kpis}${alerteTel}${rendListe(seg)}${alerte}`; }
    return `<p class="eqp-sous">Qui s’occupe de quoi : les postes de chacun et les produits qui en dépendent, dans l’assortiment actif du magasin.</p>${kpis}${alerteTel}
      <div class="eqp-grille"><section class="card" aria-label="Responsabilités de l’équipe">
        <div class="toolbar"><input type="search" placeholder="Rechercher un employé, un poste ou un produit…" aria-label="Rechercher" value="${esc(st.q)}" data-eqp-q="1"><select aria-label="Secteur" data-eqp-secteur="1"><option value="">Tous les secteurs</option>${R.secteurs.map(s => `<option value="${s.id}"${String(s.id) === st.secteur ? ' selected' : ''}>${esc(s.nom)}</option>`).join('')}</select>${seg}<span class="eqp-sp"></span>${window.DashPersonnel ? '<button type="button" class="btn" data-eqp-nouvelle="1">Nouvelle personne</button>' : ''}<button type="button" class="btn btn--primary" data-eqp-postes="${st.sel || ''}"${st.sel ? '' : ' disabled'}>Modifier les affectations</button></div>
        <div class="eqp-table"><table><thead><tr><th>Employé</th>${th}<th>Autres postes<span class="sub">sans produits</span></th></tr></thead><tbody>${lignes}</tbody></table></div>
        <p class="eqp-note">Les produits suivent le secteur du poste. La carte montre les affectations permanentes, ni les qualifications ni la présence : la présence est dans l’onglet Planning.</p>${rendDesactives()}
      </section>${rendFiche(R, sec)}</div>${alerte}`;
  }
  function rendFiche(R, sec) {
    const e = R.employes.find(x => x.id === st.sel);
    if (!e) { return '<aside class="card eqp-fiche"><p class="eqp-note">Choisissez une personne dans le tableau.</p></aside>'; }
    const prods = e.secteurs.flatMap(id => (sec.get(id) || { produits: [] }).produits);
    const semaine = st.PS && st.PS.du === lundiDe(AUJ) ? st.PS.jours.reduce((a, j) => { j.services.filter(s => s.employe === e.id).forEach(s => { a.h += (mn(s.a) - mn(s.de)) / 60; a.n++; }); return a; }, { h: 0, n: 0 }) : null;
    return `<aside class="card eqp-fiche" aria-label="Responsabilités ${esc(deNom(e.nom))}">
      <div class="eqp-fiche-tete"><span class="eqp-av">${esc(ini(e.nom))}</span><div><div class="nm">${esc(e.nom)}${lettreChip(e)}</div><span class="sub">${esc((e.fonctions || []).join(', ') || '—')}</span></div></div>
      <h3>Son périmètre</h3>
      ${e.postes.length ? `<div class="eqp-flux">${e.postes.map(p => { const s = p.secteur ? sec.get(p.secteur) : null; return `<div><span>${esc(p.nom)}</span><span class="fl">→</span><span>${s ? esc(s.nom) : (p.secteur ? 'aucun produit de ce secteur ici' : 'sans secteur')}</span><span class="n">${s ? s.produits.length + ' produits' : '—'}</span></div>`; }).join('')}</div>` : '<p class="eqp-note">Aucun poste n’est affecté à cette personne.</p>'}
      <h3>Ses produits · ${prods.length}</h3>
      ${prods.length ? `<ul class="eqp-prods${st.tousProduits ? ' tous' : ''}">${(st.tousProduits ? prods : prods.slice(0, 18)).map(p => `<li>${esc(p.nom)}</li>`).join('')}</ul>${prods.length > 18 ? `<button type="button" class="linklike" data-eqp-tous="1">${st.tousProduits ? 'Replier' : 'Voir les ' + prods.length + ' produits'}</button>` : ''}` : '<p class="eqp-note">Aucun produit lié dans l’assortiment du magasin.</p>'}
      ${semaine ? `<button type="button" class="eqp-sem" data-eqp-aller-planning="semaine">${SVG('M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z')}<span>Semaine : <b>${fH(semaine.h)}</b> · ${semaine.n} service${semaine.n > 1 ? 's' : ''}</span><span class="eqp-sp"></span><span aria-hidden="true">›</span></button>` : ''}
      ${st.opts.matrice ? rendRoulement(e) : ''}
      <div class="eqp-actions"><button type="button" class="btn btn--sm" data-eqp-fiche="${e.id}">Fiche complète</button><button type="button" class="btn btn--sm" data-eqp-postes="${e.id}">Modifier ses postes</button></div>
    </aside>`;
  }

  /* ── La liste de l'équipe (04/12/2026, reprise de l'audit E, gênants 3 et 7 ; personnel.js) ────────────────────
   * Toute l'équipe de TF Buddy en tableau : rôle, contrat, langue, taux, note moyenne, accès (téléphone à corriger,
   * PIN manquant), filtrée et triée ; une ligne ouvre la fiche. Pas de badge : le bordeaux dit ce qui est à corriger. */
  function lireListe() {
    if (!window.DashPersonnel || !window.DashPersonnel.liste) { return; }
    st.Lerr = null;
    window.DashPersonnel.liste(st.shop, st.api).then(r => { st.L = r; }).catch(e => { st.Lerr = e.message; }).finally(() => { if (st.onglet === 'resp') { rendre(); } });
  }
  function rendListe(seg) {
    const L = st.L;
    const statuts = [['actives', 'Actives'], ['a_corriger', 'Téléphone à corriger'], ['sans_pin', 'Sans PIN'], ['desactivees', 'Désactivées'], ['toutes', 'Toutes']];
    const barre = `<div class="toolbar"><input type="search" placeholder="Rechercher une personne ou une fonction…" aria-label="Rechercher" value="${esc(st.q)}" data-eqp-q="1"><select aria-label="Statut" data-eqp-lstatut="1">${statuts.map(([k, l]) => `<option value="${k}"${st.lStatut === k ? ' selected' : ''}>${l}</option>`).join('')}</select>${seg}<span class="eqp-sp"></span><button type="button" class="btn" data-eqp-nouvelle="1">Nouvelle personne</button></div>`;
    if (st.Lerr && !L) { return `<section class="card eqp-liste">${barre}<div class="eqp-err">L’équipe ne se lit pas dans TF Buddy : ${esc(st.Lerr)}. <button type="button" class="linklike" data-eqp-relire="1">Réessayer</button></div></section>`; }
    if (!L) { return `<section class="card eqp-liste">${barre}<div class="eqp-attente">Lecture de l’équipe dans TF Buddy…</div></section>`; }
    const q = st.q.trim().toLocaleLowerCase();
    const garde = p => ({ actives: p.actif, a_corriger: p.actif && p.telephone === 'a_corriger', sans_pin: p.actif && p.pin === false, desactivees: !p.actif, toutes: true })[st.lStatut] !== false;
    const cle = { nom: p => p.nom, role: p => L.roles[p.role] || '', contrat: p => L.contrats[p.contrat] || '', langue: p => p.langue || '', taux: p => p.taux == null ? -1 : p.taux, note: p => p.note ? p.note.moyenne : -1 }[st.lTri] || (p => p.nom);
    const vus = L.personnes.filter(p => garde(p) && (!q || [p.nom, p.affiche, ...(p.fonctions || [])].join(' ').toLocaleLowerCase().includes(q)))
      .sort((a, b) => { const x = cle(a), y = cle(b); return (typeof x === 'number' ? x - y : String(x).localeCompare(String(y), 'fr')) * st.lSens || a.nom.localeCompare(b.nom, 'fr'); });
    const th = (k, l, n) => `<th${n ? ' class="num"' : ''}><button type="button" class="eqp-tri${st.lTri === k ? ' on' : ''}" data-eqp-tri="${k}">${l}${st.lTri === k ? (st.lSens > 0 ? ' ↑' : ' ↓') : ''}</button></th>`;
    const acces = p => { if (!p.actif) { return `<span class="mu">désactivée</span> <button type="button" class="btn btn--sm" data-eqp-reactiver="${p.id}">Réactiver</button>`; }
      const k = [p.telephone === 'a_corriger' ? '<span class="eqp-l-ko">téléphone à corriger</span>' : '', p.pin === false ? '<span class="eqp-l-ko">sans PIN</span>' : ''].filter(Boolean);
      return k.length ? k.join(' · ') : (p.telephone == null && p.pin == null ? '<span class="mu">—</span>' : '<span class="mu">prêt</span>'); };
    const lignes = vus.map(p => `<tr class="eqp-ligne${p.actif ? '' : ' eqp-l-des'}"${p.actif ? ` data-eqp-lfiche="${p.id}"` : ''}><td><b>${esc(p.nom)}</b><span class="sub">${esc((p.fonctions || []).join(', ') || '—')}</span></td>
      <td>${esc(L.roles[p.role] || '—')}</td><td>${esc(L.contrats[p.contrat] || '—')}</td><td>${esc(p.langue ? (L.langues[p.langue] || p.langue.toUpperCase()) : '—')}</td>
      <td class="num">${p.taux != null ? fD(p.taux, 2) + ' €/h' : '—'}</td><td class="num">${p.note ? fD(p.note.moyenne, 1) + ' <span class="mu">· ' + p.note.n + '</span>' : '<span class="mu">—</span>'}</td><td>${acces(p)}</td></tr>`).join('')
      || `<tr><td colspan="7" class="eqp-vide-l">${L.personnes.length ? 'Aucune personne pour ces filtres.' : 'Aucune personne dans l’équipe de ce magasin.'}</td></tr>`;
    return `<section class="card eqp-liste" aria-label="Liste de l’équipe">${barre}
      <div class="eqp-table"><table><thead><tr>${th('nom', 'Personne')}${th('role', 'Rôle')}${th('contrat', 'Contrat')}${th('langue', 'Langue')}${th('taux', 'Taux', 1)}${th('note', 'Note', 1)}<th>Accès</th></tr></thead><tbody>${lignes}</tbody></table></div>
      <p class="eqp-note">Affichées : ${vus.length} / ${L.personnes.length}${L.notesLues ? ' · la note : moyenne des services notés, et leur nombre' : ' · les notes ne se lisent pas'}${L.telephoneLu ? '' : ' · TF Buddy ne dit pas ici si les téléphones sont valables'}. Une ligne ouvre la fiche.</p></section>`;
  }

  /* ── Nouvelle personne, désactiver, réactiver (03/12/2026, module 8 du transfert de TF Buddy ; personnel.js) ───── */
  function lireDesactives() {
    if (!window.DashPersonnel) { return; }
    window.DashPersonnel.desactives(st.shop, st.api).then(r => { st.des = r.personnes || []; }).catch(() => { st.des = null; }).finally(() => { if (st.onglet === 'resp') { rendre(); } });
  }
  function rendDesactives() {
    const L = st.des; if (!L || !L.length) { return ''; }
    return `<div class="pst-des"><button type="button" class="linklike" data-eqp-des-voir="1" aria-expanded="${st.desOuv}">${st.desOuv ? 'Replier' : 'Voir'} les personnes désactivées · ${L.length}</button>
      ${st.desOuv ? L.map(p => `<div class="pst-des-l"><span>${esc(p.nom)}<span class="sub">${esc(p.contrat || '')}</span></span><button type="button" class="btn btn--sm" data-eqp-reactiver="${p.id}">Réactiver</button></div>`).join('') : ''}</div>`;
  }
  /** Après une création ou un changement d'activité : la carte, la fiche ouverte et la liste se relisent. */
  function apresPersonnel(type, msg) {
    if (st.fp) { st.fp = null; }
    flash(type, msg); st.PM = null; relireTout();
  }
  function nouvellePersonne() { if (window.DashPersonnel) { window.DashPersonnel.nouvelle(st.shop, st.api, apresPersonnel); } }
  function changerActivite(p) { if (window.DashPersonnel) { window.DashPersonnel.activer(st.shop, st.api, p, apresPersonnel); } }

  /* ── La fenêtre des postes ───────────────────────────────────────────────────────────────────────────────────── */
  function ouvrirPostes(id) {
    const R = st.R, e = R && R.employes.find(x => x.id === id);
    if (!e) { return; }
    st.mod = { id, coches: new Set(e.postes.map(p => p.id)), attendus: e.postes.map(p => p.id).sort((a, b) => a - b), err: null, occupe: false };
    rendre();
    const b = st.el.querySelector('.eqp-mod input'); if (b) { b.focus(); }
  }
  function rendModale() {
    if (!st.mod || !st.R) { return ''; }
    const R = st.R, e = R.employes.find(x => x.id === st.mod.id), sec = new Map(R.secteurs.map(s => [s.id, s]));
    if (!e) { return ''; }
    const connus = new Map(R.postes.map(p => [p.id, p]));
    e.postes.forEach(p => { if (!connus.has(p.id)) { connus.set(p.id, p); } });
    const opt = p => { const s = p.secteur ? sec.get(p.secteur) : null, on = st.mod.coches.has(p.id), neuf = on && !e.postes.some(x => x.id === p.id);
      return `<label class="eqp-opt${on ? ' on' : ''}${neuf ? ' neuf' : ''}"><input type="checkbox" data-eqp-coche="${p.id}"${on ? ' checked' : ''}${st.mod.occupe ? ' disabled' : ''}><span>${esc(p.nom)}</span><span class="s">${s ? esc(s.nom) + ' · ' + s.produits.length + ' produits' + (!s.employes.length ? ' · personne aujourd’hui' : '') : (p.secteur ? 'aucun produit de ce secteur ici' : 'sans secteur')}</span></label>`; };
    const tous = [...connus.values()].sort((a, b) => String(a.nom).localeCompare(String(b.nom), 'fr'));
    const apres = [...new Set([...st.mod.coches].map(id => (connus.get(id) || {}).secteur).filter(id => id && sec.has(id)))];
    const nApres = apres.reduce((a, id) => a + sec.get(id).produits.length, 0), delta = nApres - e.produits;
    const nouveaux = apres.filter(id => !sec.get(id).employes.length).map(id => sec.get(id).nom);
    const change = [...st.mod.coches].sort((a, b) => a - b).join() !== st.mod.attendus.join();
    return `<div class="eqp-voile" data-eqp-fermer="1"><div class="eqp-mod card" role="dialog" aria-modal="true" aria-labelledby="eqp-mod-t" data-eqp-garde="1">
      <h3 id="eqp-mod-t">Modifier les affectations</h3><p class="qui">${esc(e.nom)}${(e.fonctions || []).length ? ' · ' + esc(e.fonctions.join(', ')) : ''} — cochez ses postes ; ses produits suivent leurs secteurs. Tout décocher retire ses affectations.</p>
      ${tous.some(p => p.secteur) ? `<div class="eqp-opt-g">Postes de production</div>${tous.filter(p => p.secteur).map(opt).join('')}` : ''}
      ${tous.some(p => !p.secteur) ? `<div class="eqp-opt-g">Postes généraux</div>${tous.filter(p => !p.secteur).map(opt).join('')}` : ''}
      ${!tous.length ? '<p class="eqp-note">Aucun poste au panel : ils se créent dans Admin.</p>' : ''}
      ${change ? `<div class="eqp-apres">Avec ces postes : ${apres.length ? apres.map(id => esc(sec.get(id).nom)).join(', ') : 'aucun secteur'} · <b>${nApres} produits</b> (${delta >= 0 ? '+' : ''}${delta}).${nouveaux.length ? '<br>' + nouveaux.map(esc).join(', ') + ' n’avai' + (nouveaux.length > 1 ? 'en' : '') + 't personne : ' + (nouveaux.length > 1 ? 'ils seront couverts.' : 'il sera couvert.') : ''}</div>` : ''}
      ${st.mod.err ? `<p class="error" role="alert">${esc(st.mod.err)}${lienConnecter(st.mod)}</p>` : ''}
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-eqp-fermer="1"${st.mod.occupe ? ' disabled' : ''}>Annuler</button><button type="button" class="btn btn--primary${st.mod.occupe ? ' is-busy' : ''}" data-eqp-enregistrer-postes="1"${change && !st.mod.occupe ? '' : ' disabled'}>${st.mod.occupe ? 'Enregistrement…' : 'Enregistrer'}</button></div>
    </div></div>`;
  }
  function enregistrerPostes() {
    const m = st.mod; if (!m || m.occupe) { return; }
    m.occupe = true; m.err = null; rendre();
    envoyerMagasin('POST', '/dashboard/equipe/postes', { employe: m.id, postes: [...m.coches].sort((a, b) => a - b), attendus: m.attendus })
      .then(r => { st.R = r; st.mod = null; flash('ok', 'Postes enregistrés au panel.'); })
      .catch(e => { m.occupe = false; m.err = e.j && e.j.motif === 'conflit' ? 'Les postes de cette personne ont changé entre-temps. Fermez la fenêtre : la carte se relit.' : echec(m, e, 'Rien n’est enregistré : ');
        if (e.j && e.j.motif === 'conflit') { lireCarte(); } rendre(); });
  }

  /* ── Le planning ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function rendPlanning() {
    const P = planVue();
    const nav = st.vue === 'mois'
      ? `<button type="button" class="btn btn--icon" data-eqp-pas="-1" aria-label="Mois précédent">‹</button><span>${MOIS[dt(st.mois).getMonth()].replace(/^./, c => c.toUpperCase())} ${dt(st.mois).getFullYear()}</span><button type="button" class="btn btn--icon" data-eqp-pas="1" aria-label="Mois suivant">›</button>${st.mois !== moisDe(AUJ) ? '<button type="button" class="btn btn--sm btn--ghost" data-eqp-auj="1">Ce mois</button>' : ''}`
      : st.vue === 'jour'
      ? `<button type="button" class="btn btn--icon" data-eqp-pas="-1" aria-label="Jour précédent">‹</button><span>${esc(long(st.jour))}</span><button type="button" class="btn btn--icon" data-eqp-pas="1" aria-label="Jour suivant">›</button>${st.jour !== AUJ ? '<button type="button" class="btn btn--sm btn--ghost" data-eqp-auj="1">Aujourd’hui</button>' : ''}`
      : `<button type="button" class="btn btn--icon" data-eqp-pas="-7" aria-label="Semaine précédente">‹</button><span>Semaine du ${dt(st.lundi).getDate()} au ${esc(long(plus(st.lundi, 6)).replace(/^\S+ /, ''))}</span><button type="button" class="btn btn--icon" data-eqp-pas="7" aria-label="Semaine suivante">›</button>${st.lundi !== lundiDe(AUJ) ? '<button type="button" class="btn btn--sm btn--ghost" data-eqp-auj="1">Cette semaine</button>' : ''}`;
    const barre = `<div class="eqp-pbar"><span class="eqp-nav">${nav}</span><span class="eqp-sp"></span>
      <div class="seg" role="group" aria-label="Affichage">${[['jour', 'Jour'], ['tableau', 'Semaine'], ['mois', 'Mois']].map(([k, l]) => `<button type="button" class="${st.vue === k ? 'is-on' : ''}" data-eqp-vue="${k}">${l}</button>`).join('')}</div>
      ${st.vue === 'tableau' ? menuSemaine() : ''}
      <button type="button" class="btn" data-eqp-abs-nouv="1">Absence ou congé</button>
      <button type="button" class="btn btn--primary" data-eqp-ajouter="1">Ajouter un service</button>
      <button type="button" class="btn" data-eqp-pdf="1" aria-expanded="${st.pdf ? 'true' : 'false'}">Imprimer le planning</button></div>${rendPdf()}`;
    if (st.Perr && !P) { return barre + `<div class="eqp-err">Impossible de lire le planning : ${esc(st.Perr)}. <button type="button" class="linklike" data-eqp-relire="1">Réessayer</button></div>`; }
    if (!P || P.du !== (st.vue === 'jour' ? st.jour : st.vue === 'mois' ? st.mois : st.lundi)) { return barre + '<div class="eqp-attente">Lecture du planning…</div>'; }
    const non = (P.nonLus || []).length ? `<div class="eqp-err">Le panel n’a pas rendu le planning de ${P.nonLus.map(court).join(', ')} : ces jours sont vides ici, pas au panel.</div>` : '';
    return barre + non + (st.vue === 'jour' ? rendJour(P) : st.vue === 'mois' ? rendMois(P) : rendTableau(P));
  }
  /** « Préparer la semaine » : les outils des options allumées ; aucun, pas de menu. */
  function menuSemaine() {
    const L = [st.opts.assistant || st.opts.proposition ? '<button type="button" class="btn btn--sm" data-eqp-assistant="1">Assistant de la semaine</button>' : '',
      st.opts.recopie ? '<button type="button" class="btn btn--sm" data-eqp-recopier="1">Recopier la semaine précédente</button>' : '',
      st.opts.matrice ? `<button type="button" class="btn btn--sm" data-eqp-generer="1">Shift maker <span class="eqp-essai">(test)</span></button><button type="button" class="btn btn--sm" data-eqp-matrice="1"${st.M ? '' : ' disabled'}>Matrice A B C D</button>` : ''].join('');
    return L ? `<details class="eqp-menu"><summary class="btn">Préparer la semaine ▾</summary><div class="eqp-menu-l">${L}</div></details>` : '';
  }
  /** La fenêtre des options : chacune s'allume ou s'éteint pour ce magasin. */
  function rendOptions() {
    if (!st.optMod || !st.O) { return ''; }
    return `<div class="eqp-voile" data-eqp-fermer-opt="1"><div class="eqp-mod eqp-opts card" role="dialog" aria-modal="true" aria-label="Options de Mon équipe" data-eqp-garde="1"><h3>Options de Mon équipe</h3><p class="qui">Le module principal : les responsabilités, le planning (jour, semaine, mois), la fenêtre d’un service, l’impression. Le reste s’allume ici, pour ce magasin ; éteint, il ne se montre pas.</p>
      ${st.O.map(o => `<div class="eqp-opt-l"><div><b>${esc(o.nom)}</b><span>${esc(o.dit)}</span>${o.cle === 'coupes' && st.opts.coupes ? coupesReglages() : ''}</div><button type="button" class="eqp-switch${st.opts[o.cle] ? ' on' : ''}" role="switch" aria-checked="${!!st.opts[o.cle]}" aria-label="${esc(o.nom)}" data-eqp-opt="${esc(o.cle)}"${st.optOccupe ? ' disabled' : ''}><i></i></button></div>`).join('')}
      ${st.optErr ? `<p class="error" role="alert">${esc(st.optErr)}</p>` : ''}<div class="eqp-actions" style="justify-content:flex-end"><button type="button" class="btn btn--sm" data-eqp-options-fermer="1">Fermer</button></div></div></div>`;
  }
  /** Les seuils des horaires coupés (29/11/2026, « libre pour les franchisés ») : le magasin les règle, à la demi-heure. */
  const COUPES_BORNES = { partie: [2, 6], coupure: [0.5, 4], amplitude: [8, 14] };
  const coupesDe = () => Object.assign({ partie: 3, coupure: 1, amplitude: 12 }, st.coupes || {});
  function coupesReglages() {
    const C = coupesDe(), sel = (k, lib) => { const [a, b] = COUPES_BORNES[k], o = []; for (let v = a; v <= b + 1e-9; v += 0.5) { o.push(`<option value="${v}"${v === C[k] ? ' selected' : ''}>${fHn(v)} h</option>`); } return `<label>${lib}<select data-eqp-coupe="${k}"${st.optOccupe ? ' disabled' : ''}>${o.join('')}</select></label>`; };
    return `<p class="eqp-opt-cp">${sel('partie', 'Chaque partie, au moins')}${sel('coupure', 'Coupure, au moins')}${sel('amplitude', 'Amplitude de la journée, au plus')}</p>`;
  }
  function reglerCoupes(k, v) {
    st.optOccupe = true; st.optErr = null; rendre();
    envoyer('POST', '/dashboard/equipe/coupes', Object.assign(coupesDe(), { [k]: v }))
      .then(r => { st.coupes = r.coupes || st.coupes; if (st.as) { st.as.sig = ''; } })
      .catch(e => { st.optErr = 'Rien n’est enregistré : ' + e.message + '.'; })
      .finally(() => { st.optOccupe = false; rendre(); });
  }
  function basculerOption(k) {
    if (st.optOccupe) { return; }
    st.optOccupe = true; st.optErr = null; rendre();
    envoyer('POST', '/dashboard/equipe/options', { options: { [k]: !st.opts[k] } })
      .then(r => { st.opts = Object.assign({}, st.opts, r.options || {}); st.optOccupe = false; st.PS = null; st.PJ = null; st.PM = null; st.R = null; relireTout(); chargerVue(); })
      .catch(e => { st.optOccupe = false; st.optErr = 'Rien n’a changé : ' + e.message + '.'; rendre(); });
  }
  function rendPdf() {
    if (!st.pdf) { return ''; }
    const p = st.pdf;
    return `<section class="card eqp-pdf" aria-label="Imprimer le planning"><strong>Imprimer le planning</strong>
      <label class="eqp-f">À partir du <input type="date" value="${esc(p.du)}" data-eqp-pdfdu="1"></label>
      <label class="eqp-f">Période <select data-eqp-pdfjours="1"><option value="7"${p.jours === 7 ? ' selected' : ''}>Une semaine</option><option value="14"${p.jours === 14 ? ' selected' : ''}>Deux semaines</option></select></label>
      <label class="eqp-f">Présentation <select data-eqp-pdfpres="1"><option value="magasin"${p.pres === 'magasin' ? ' selected' : ''}>Tout le magasin, groupé par section</option><option value="departements"${p.pres === 'departements' ? ' selected' : ''}>Une page par section</option></select></label>
      <span class="eqp-sp"></span><span class="eqp-note" style="margin:0">A4 paysage · composé au cockpit, avec les absences</span>
      <button type="button" class="btn btn--sm${p.occupe ? ' is-busy' : ''}" data-eqp-pdfok="1"${p.occupe ? ' disabled' : ''}>${p.occupe ? 'Préparation…' : 'Télécharger le PDF'}</button>${p.err ? `<p class="error" style="flex-basis:100%">${esc(p.err)}</p>` : ''}</section>`;
  }
  function telechargerPdf() {
    const p = st.pdf; if (!p || p.occupe) { return; }
    p.occupe = true; p.err = null; rendre();
    fetch(st.api + '/dashboard/equipe/planning/pdf?' + new URLSearchParams({ shop: st.shop, du: p.du, jours: p.jours, presentation: p.pres }), { credentials: 'same-origin' })
      .then(r => (r.headers.get('content-type') || '').includes('pdf') ? r.blob() : r.json().catch(() => ({})).then(j => Promise.reject(new Error(j.error || ('HTTP ' + r.status)))))
      .then(b => { const u = URL.createObjectURL(b), a = document.createElement('a'); a.href = u; a.download = 'Planning_' + p.du + '.pdf'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(u), 4000); p.occupe = false; rendre(); })
      .catch(e => { p.occupe = false; p.err = 'Le PDF n’est pas venu : ' + e.message + '.'; rendre(); });
  }

  /* « Ce style » (26/11/2026, Sam : « adapte ce style à tout le dashboard », la maquette
   * docs/maquettes/equipe-gestion/semaine-avant-apres) : en haut de chaque vue du planning, le budget en deux lignes — la
   * part du personnel et son palier en mots, la jauge, ce qu'il faut retirer, les heures — puis « À corriger » : ce qui
   * demande un geste, chacun menant à ce geste (ouvrir le jour, la semaine, la ligne). Les tuiles et la jauge d'avant y
   * sont fondues : chaque chiffre à une seule place. */
  const motPalier = (P, n) => n === 'ok' ? 'dans la cible' : 'au-dessus de ' + String(n === 'orange' ? P.budget.cible : n === 'rouge' ? P.budget.rouge : P.budget.noir).replace('.', ',') + ' %';
  /** Une heure à lire dans une phrase : 13 h 45, 14 h. */
  const hcl = x => Math.floor(x / 60) + ' h' + (x % 60 ? ' ' + String(x % 60).padStart(2, '0') : '');
  /** La jauge du budget : ses paliers (la cible, rouge, noir) et le curseur. */
  function jaugeG(P, pct) {
    const b = P.budget, A = 10, B = Math.max(26, b.noir + 4), x = v => ((Math.min(B, Math.max(A, v)) - A) / (B - A) * 100).toFixed(2) + '%';
    const zone = (a, c, cl) => `<span class="eqp-bj-z ${cl}" style="left:${x(a)};width:calc(${x(c)} - ${x(a)})"></span>`;
    return `<div class="eqp-bj-g"><div class="eqp-bj-piste">${zone(A, b.cible, 'ok')}${zone(b.cible, b.rouge, 'orange')}${zone(b.rouge, b.noir, 'rouge')}${zone(b.noir, B, 'noir')}<span class="eqp-bj-k" style="left:${x(pct)}"><i></i></span></div>
      <div class="eqp-bj-ech"><span style="left:${x(A)}">${A} %</span><span class="c" style="left:${x(b.cible)}">${String(b.cible).replace('.', ',')} % cible</span><span style="left:${x(b.rouge)}">${String(b.rouge).replace('.', ',')} %</span><span style="left:${x(b.noir)}">${String(b.noir).replace('.', ',')} %</span></div></div>`;
  }
  /** Le résumé d'une période. o : { quoi (« cette semaine »), h, cout, ca, src (d'où vient le CA), meta (les heures),
   *  corriger (la liste d'aCorriger, ou null), ok (la phrase quand il n'y a rien), titreL, sansCa }. */
  function resume(P, o) {
    const b = P.budget, ci = String(b.cible).replace('.', ','), ac = aCorriger(o.corriger, o.ok, o.titreL);
    if (!o.ca) { return `<section class="card eqp-rs" aria-label="Budget d’heures"><div class="eqp-rs-sans"><span>Pas de CA ${esc(o.sansCa || '')}${P.objectif && P.objectif.motif ? ' : ' + esc(P.objectif.motif) : ''} : le budget ne se calcule pas.</span><p class="eqp-rs-meta">${o.meta}</p></div>${ac}</section>`; }
    // Le levier se compte sur les heures payées `o.hP` (05/12/2026, audit complet, part 2, B6) : retirer une heure à 0 €/h
    // n'économise rien. Leur coût moyen, les heures à retirer, ou le coût moyen qu'elles devraient avoir.
    const cA = o.coutAbs || 0, hP = o.hP != null ? o.hP : o.h, pct = o.cout / o.ca * 100, n = niveau(P, pct), moy = hP > 0 ? (o.cout - cA) / hP : 0, bH = moy > 0 ? (o.h - hP) + (b.cible / 100 * o.ca - cA) / moy : 0, bC = hP > 0 ? (b.cible / 100 * o.ca - cA) / hP : 0;
    const lev = pct > b.cible && moy > 0
      ? `<span class="eqp-rs-lh">−${fH(o.h - bH)} pour revenir à ${ci} %</span><span>au coût moyen des heures payées, ${fEh(moy)} ; ou ${fEh(bC)} de coût moyen pour les mêmes heures</span>`
      : `<span class="eqp-rs-lh">Dans la cible</span><span>${moy > 0 ? 'encore ' + fH(bH - o.h) + ' possibles au coût moyen des heures payées, ' + fEh(moy) : 'aucune heure payée au planning'}</span>`;
    return `<section class="card eqp-rs" aria-label="Budget d’heures ${esc(o.quoi)}"><div class="eqp-rs-l1">
        <div class="eqp-rs-v"><span class="eqp-rs-pct">${fP(pct)}</span><span class="eqp-rs-niv"><i class="eqp-pt0 ${n}" aria-hidden="true"></i>${motPalier(P, n)}</span></div>
        <div class="eqp-rs-q">de frais de personnel ${esc(o.quoi)}<span>${fE(o.cout)} de personnel pour ${fE(o.ca)} ${esc(o.src || 'de CA')}${P.objectif && P.objectif.source === 'theorique' ? ', au CA théorique faute de budget' : ''}</span></div>
        <div class="eqp-rs-g">${jaugeG(P, pct)}<p class="eqp-rs-meta">${o.meta}</p></div>
        <div class="eqp-rs-lev">${lev}</div></div>${o.absHtml || ''}${ac}</section>`;
  }
  /** « À corriger » : un bouton par jour (ou semaine, ou ligne) qui a un souci ; chacun porte l'attribut du geste qui
   *  existe déjà (data-eqp-jour ouvre le jour, data-eqp-semaine la semaine, data-eqp-voir fait défiler jusqu'à la ligne).
   *  Le signe d'état est toujours suivi de mots. */
  function aCorriger(L, ok, titre) {
    if (L == null) { return ''; }
    if (!L.length) { return ok ? `<div class="eqp-rs-l2"><p class="eqp-rs-ok">${esc(ok)}</p></div>` : ''; }
    const ic = it => it.abs ? '<i class="eqp-ic-abs" aria-hidden="true"></i>' : it.trou ? '<i class="eqp-ic-trou" aria-hidden="true"></i>' : it.creux ? '<i class="eqp-ic-creux" aria-hidden="true"></i>' : it.niv ? `<i class="eqp-pt0 ${it.niv}" aria-hidden="true"></i>` : '';
    return `<div class="eqp-rs-l2"><span class="eqp-rs-ct">${esc(titre || 'À corriger')}</span>${L.map(c => `<button type="button" class="btn btn--sm eqp-rs-b" ${c.attr}${c.title ? ` title="${esc(c.title)}"` : ''}>${c.titre ? `<span class="j">${esc(c.titre)}</span>` : ''}${c.items.map(it => `<span class="s"${it.long ? ` title="${esc(it.long)}"` : ''}>${ic(it)}${esc(it.txt)}</span>`).join('')}</button>`).join('')}</div>`;
  }
  /** Les jours d'aujourd'hui et à venir qui ont un souci : au-dessus de la cible, un secteur sans personne, le comptoir
   *  vide (un trou d'aujourd'hui déjà passé ne se corrige plus). Un bouton par jour : il ouvre le jour en grand. */
  function corrigerJours(P, L) {
    const now = mn(P.maintenant) || 0;
    return L.map(([J, C]) => {
      if (J.date < P.aujourdhui) { return null; }
      const it = [], n = C.pct != null && C.h > 0 ? niveau(P, C.pct) : null;
      if (n && n !== 'ok') { it.push({ niv: n, txt: fP(C.pct) + ' de frais de personnel' }); if (C.pctSans != null) { it.push({ txt: fP(C.pctSans) + ' sans les absences' }); } }
      // Une absence sans remplaçant (27/11/2026) : le trou qu'elle laisse est dit par les linéaires, elle par son nom.
      C.abs.filter(x => !x.rp && (J.date > P.aujourdhui || x.a > now)).forEach(x => it.push({ abs: true, txt: prenomDe(C.eq, x.employe) + ' ' + ABS_MOTIFS[x.abs.motif].court + ' : à remplacer' }));
      C.lin.forEach(l => {
        if (!l.comptoir && l.vide) { it.push({ trou: true, txt: l.nom.toLowerCase() + ' sans personne' }); }
        if (l.comptoir) { l.trous.filter(([, b]) => J.date > P.aujourdhui || b > now).forEach(([a, b]) => it.push({ trou: true, txt: 'comptoir vide de ' + hcl(a) + ' à ' + hcl(b) })); }
      });
      return it.length ? { attr: `data-eqp-jour="${J.date}"`, titre: JOURS[dt(J.date).getDay()].replace(/^./, c => c.toUpperCase()), title: 'Ouvrir le ' + long(J.date).toLowerCase() + ' en grand', items: it } : null;
    }).filter(Boolean);
  }

  /** Les ETP et le CA par ETP (24/11/2026, Sam : « rajouter comme info les ETP et le CA par ETP », « mettre une jauge
   *  pour le 13 000 », puis « seulement par mois, pas par semaine » : la jauge n'est plus qu'à la vue Mois) : la règle du réseau (eqpEtp, panel/src/equipe.php) — 1 ETP = heuresMois heures planifiées par
   *  mois (168 h) ; le CA par ETP est le CA ÷ les heures × heuresMois, ramené au mois pour un jour ou une semaine (ce
   *  qu'un temps plein rapporte en un mois à ce rythme) ; cible du réseau 13 000 €, grave sous 10 000 €. */
  const ETP0 = { heuresMois: 168, caCible: 13000, caCritique: 10000 };
  const etpDe = P => Object.assign({}, ETP0, P.etp || {});
  /** Les heures d'un temps plein sur la période vue : le mois, la semaine (× 12 / 52) ou le jour (× 12 / 365). */
  const heuresEtp = (P, quoi) => { const H = etpDe(P).heuresMois; return quoi === 'mois' ? H : quoi === 'semaine' ? H * 12 / 52 : H * 12 / 365; };
  const fN1 = x => (Math.round(x * 10) / 10).toFixed(1).replace('.', ',');
  /** Le niveau d'un CA par ETP : dans la cible, en dessous (or, classe « orange »), sous le seuil critique (rouge). */
  const niveauEtp = (E, v) => v >= E.caCible ? 'ok' : v >= E.caCritique ? 'orange' : 'rouge';
  function jaugeEtp(P, quoi, titre, h, ca) {
    const E = etpDe(P), he = heuresEtp(P, quoi);
    if (!ca || !(h > 0)) { return ''; }
    const v = ca / h * E.heuresMois, etp = h / he, niv = niveauEtp(E, v);
    const A = Math.max(0, E.caCritique - (E.caCible - E.caCritique)), B = Math.max(E.caCible * 1.5, v * 1.06);
    const x = w => ((Math.min(B, Math.max(A, w)) - A) / (B - A) * 100).toFixed(2) + '%';
    const zone = (a, c, cl) => `<span class="eqp-bj-z ${cl}" style="left:${x(a)};width:calc(${x(c)} - ${x(a)})"></span>`;
    const hMax = ca * E.heuresMois / E.caCible, caMin = E.caCible * h / E.heuresMois;
    const etat = { ok: 'dans la cible de ' + fE(E.caCible), orange: 'sous la cible de ' + fE(E.caCible), rouge: 'sous ' + fE(E.caCritique) }[niv];
    const lev = v < E.caCible
      ? `<span class="eqp-rs-lh">−${fH(h - hMax)} au planning pour atteindre ${fE(E.caCible)}</span><span>${fH(hMax)} au lieu de ${fH(h)} pour ce CA, ou +${fE(caMin - ca)} de CA pour les mêmes heures</span>`
      : `<span class="eqp-rs-lh">Dans la cible</span><span>encore ${fH(hMax - h)} possibles pour rester à ${fE(E.caCible)} par ETP</span>`;
    return `<section class="card eqp-rs eqp-rs-etp" aria-label="${esc(titre)}"><div class="eqp-rs-l1">
        <div class="eqp-rs-v"><span class="eqp-rs-pct">${fE(v)}</span><span class="eqp-rs-niv"><i class="eqp-pt0 ${niv}" aria-hidden="true"></i>${esc(etat)}</span></div>
        <div class="eqp-rs-q">de CA par ETP ${quoi === 'mois' ? 'ce mois' : quoi === 'jour' ? 'à ce rythme' : 'à ce rythme'}<span>le CA ÷ les ETP planifiés, ramené au mois ; 1 ETP = ${fH(E.heuresMois)} par mois</span></div>
        <div class="eqp-rs-g"><div class="eqp-bj-g"><div class="eqp-bj-piste">${zone(A, E.caCritique, 'rouge g')}${zone(E.caCritique, E.caCible, 'orange')}${zone(E.caCible, B, 'ok d')}<span class="eqp-bj-k" style="left:${x(v)}"><i></i></span></div>
          <div class="eqp-bj-ech"><span style="left:${x(A)}">${fE(A)}</span><span style="left:${x(E.caCritique)}">${fE(E.caCritique)}</span><span class="c" style="left:${x(E.caCible)}">${fE(E.caCible)} cible</span></div></div></div>
        <div class="eqp-rs-lev">${lev}</div></div></section>`;
  }

  /* — Vue Jour : le planogramme — */
  function bornes(P, sv) {
    let a = 4 * 60, b = 20 * 60;
    sv.forEach(s => { a = Math.min(a, Math.floor(s.de / 60) * 60); b = Math.max(b, Math.ceil(s.a / 60) * 60); });
    const o = (P.ouvertures || {})[wd(st.jour)]; if (o) { a = Math.min(a, Math.floor(o[0] / 60) * 60); b = Math.max(b, Math.ceil(o[1] / 60) * 60); }
    return [a, Math.min(24 * 60, b)];
  }
  function groupes(P, eq) {
    const g = new Map(), sect = new Map((P.secteurs || []).map(s => [s.id, s.nom]));
    const ordre = [...(P.secteurs || []).map(s => s.nom), 'Comptoir'];
    (P.employes || []).forEach(e => {
      const nom = (e.secteurs || []).length ? (sect.get(e.secteurs[0]) || 'Secteur ' + e.secteurs[0]) : comptoir(e) ? 'Comptoir' : (e.postes || []).length ? e.postes[0].nom : 'Sans poste';
      if (!g.has(nom)) { g.set(nom, []); }
      g.get(nom).push(e);
    });
    return [...g.entries()].sort((a, b) => { const i = ordre.indexOf(a[0]), j = ordre.indexOf(b[0]); return (a[0] === 'Sans poste') - (b[0] === 'Sans poste') || (i < 0 ? 99 : i) - (j < 0 ? 99 : j) || a[0].localeCompare(b[0], 'fr'); });
  }
  function rendJour(P) {
    const J = P.jours[0], edJ = st.edit && st.edit.date === J.date ? st.edit : null, C = calculJour(P, J, edJ), C0 = edJ ? calculJour(P, J, null) : C;
    const [H0, H1] = bornes(P, C.sv), X = m => ((m - H0) / (H1 - H0) * 100).toFixed(3) + '%', W = (a, b) => ((b - a) / (H1 - H0) * 100).toFixed(3) + '%';
    const TM = P.tempsMorts || {}, creux = (TM.habitude && TM.habitude.creux) || [], tk = (TM.habitude && TM.habitude.ticketsHeure) || {};
    const maintenant = J.date === P.aujourdhui ? mn(P.maintenant) : null;
    const q = []; for (let t = H0; t < H1; t += 15) { q.push([t, C.sv.filter(s => s.de <= t && s.a > t).length]); }
    const pic = Math.max(0, ...q.map(x => x[1])), picQ = q.filter(x => x[1] === pic && pic > 0);
    const tmMin = creux.reduce((a, [x, y]) => a + y - x, 0), tmPers = creux.reduce((a, [x, y]) => a + q.filter(([t]) => t >= x && t < y).reduce((b, [, n]) => b + n * 15, 0), 0);
    const bJ = heuresBudget(P, C.objectif, C.coutAbs, C.cout, C.h, C.hP), budgetJ = bJ != null ? ' pour un budget de ' + fH(bJ) : '';
    const metaJ = `${C.hAbs ? fH(C.h) + ' au magasin, ' + fHq(C.hAbs) + ' d’absence payée' : fH(C.h) + ' planifiées'}${budgetJ}, soit ${fN1(C.h / heuresEtp(P, 'jour'))} ETP${C.sansTaux ? ' (' + fH(C.sansTaux) + ' sans taux)' : ''}${TM.habitude && TM.habitude.jours >= 2 && tmMin ? ' ; ' + fH(tmPers / 60) + ' de personnel pendant les creux habituels' : ''}`;
    // Le fond : l'ouverture, les heures, les creux habituels, maintenant.
    let fond = C.ouv ? `<span class="eqp-ouv" style="left:${X(C.ouv[0])};width:${W(C.ouv[0], C.ouv[1])}"></span>` : '';
    for (let t = H0 + 60; t < H1; t += 60) { fond += `<span class="eqp-g${t % 240 === 0 ? ' f' : ''}" style="left:${X(t)}"></span>`; }
    fond += creux.map(([a, b]) => `<span class="eqp-tmz" style="left:${X(a)};width:${W(a, b)}"></span>`).join('');
    if (maintenant !== null && maintenant > H0 && maintenant < H1) { fond += `<span class="eqp-now" style="left:${X(maintenant)}"></span>`; }
    let axe = ''; for (let t = H0; t <= H1; t += 60) { axe += `<span class="eqp-t" style="left:${X(t)}">${String(t / 60).padStart(2, '0')}</span>`; }
    if (maintenant !== null && maintenant > H0 && maintenant < H1) { axe += `<span class="eqp-nowax" style="left:${X(maintenant)}">${hh(maintenant)}</span>`; }
    axe += creux.map(([a, b]) => `<span class="eqp-tmax" style="left:${X(a)};width:${W(a, b)}" title="Temps mort habituel ${hh(a)}–${hh(b)}"></span>`).join('');
    const ed = edJ;
    const ligne = e => {
      const L = C.sv.filter(s => s.employe === e.id), orig = ed && ed.id ? C0.sv.find(s => s.id === ed.id && s.employe === e.id) : null;
      const barres = L.map(s => {
        const en = !ed && maintenant !== null && s.de <= maintenant && s.a > maintenant, sel = ed && s.edite;
        return `<span class="eqp-bar${en ? ' en' : ''}${sel ? ' sel' : ''}${s.remplace ? ' rp' : ''} mobile" style="left:${X(s.de)};width:${W(s.de, s.a)}" data-eqp-bar="${s.id}" data-emp="${e.id}" title="${hh(s.de)}–${hh(s.a)}"><span class="eqp-poi g" data-bord="g"></span><b>${hh(s.de)}–${hh(s.a)}</b><i>${fH((s.a - s.de) / 60)}${en ? ' · en poste' : ''}${s.remplace ? ' · remplace ' + esc(prenomDe(C.eq, s.remplace.employe)) : ''}</i><span class="eqp-poi d" data-bord="d"></span></span>`;
      }).join('') + C.abs.filter(x => x.employe === e.id).map(x => `<span class="eqp-absbar${x.abs.payee ? '' : ' np'}" style="left:${X(x.de)};width:${W(x.de, x.a)}" data-eqp-abs="${x.abs.id}" title="${esc(absLibelle(x.abs, x.part))} · ${hh(x.de)}–${hh(x.a)}"><b>${hh(x.de)}–${hh(x.a)}</b><i>${esc(absLibelle(x.abs, x.part))}${x.rp ? ' · ' + esc(x.rp.nom.split(' ')[0]) + ' remplace' : ' · à remplacer'}</i></span>`).join('');
      const fant = orig && ed && ed.id && orig ? `<span class="eqp-fant" style="left:${X(orig.de)};width:${W(orig.de, orig.a)}"></span>` : '';
      const vide = !L.length && !C.abs.some(x => x.employe === e.id) ? `<span class="eqp-repos">${e.actif === false ? 'plus dans l’équipe' : 'repos'}${e.actif !== false ? ' · <u>tirez une ligne sur les heures voulues pour ajouter un service</u>' : ''}</span>` : '';
      return `<div class="eqp-l${L.length ? '' : ' repos'}"><div class="eqp-n"><span class="eqp-av">${esc(ini(e.nom))}</span><span><b>${esc(e.nom)}</b>${lettreChip(e)}<span class="sub">${esc((e.postes || []).map(p => p.nom).join(', ') || 'aucun poste')}${e.taux == null && !e.franchise ? ' · <span class="eqp-vide">taux inconnu</span>' : ''}</span></span></div><div class="eqp-tl" data-eqp-tl="${e.id}">${fant}${barres}${vide}</div></div>`;
    };
    const extJ = C.sv.filter(s => s.ext);
    const corps = groupes(P, C.eq).map(([g, L]) => `<div class="eqp-gr"><div class="eqp-n">${esc(g)} · ${L.filter(e => C.sv.some(s => s.employe === e.id)).length}/${L.length}</div><div></div></div>${L.map(ligne).join('')}`).join('')
      + (extJ.length ? `<div class="eqp-gr"><div class="eqp-n">Extérieurs · ${extJ.length}</div><div></div></div>${extJ.map(s => `<div class="eqp-l"><div class="eqp-n"><span class="eqp-av">+</span><span><b>${esc(s.ext.externe.nom)}</b><span class="sub">remplace ${esc(prenomDe(C.eq, s.ext.employe))} · ${fEh(s.ext.externe.taux)}</span></span></div><div class="eqp-tl"><span class="eqp-bar rp ext" style="left:${X(s.de)};width:${W(s.de, s.a)}" data-eqp-abs="${s.ext.id}" title="${hh(s.de)}–${hh(s.a)}"><b>${hh(s.de)}–${hh(s.a)}</b><i>${fH((s.a - s.de) / 60)} · extérieur</i></span></div></div>`).join('')}` : '');
    // Le linéaire de présence : la marche des personnes, et les tickets d'un jour habituel.
    const maxP = Math.max(4, pic), yP = n => (64 - n / maxP * 56).toFixed(1);
    let d = `M0 ${yP(q[0] ? q[0][1] : 0)}`; q.forEach(([t, n]) => { d += ` H${((t - H0) / (H1 - H0) * 1000).toFixed(1)} V${yP(n)}`; }); d += ' H1000';
    const tkE = Object.entries(tk).map(([k, n]) => [+k.slice(1), n]).filter(([h, n]) => n != null && h * 60 >= H0 && h * 60 < H1);
    const maxT = Math.max(1, ...tkE.map(x => x[1])), pT = tkE.reduce((a, b) => b[1] > a[1] ? b : a, [0, 0]);
    const tkB = tkE.map(([h, n]) => { const x0 = (h * 60 - H0) / (H1 - H0) * 1000, l = 60 / (H1 - H0) * 1000; return `<rect x="${(x0 + l * 0.14).toFixed(1)}" y="${(64 - n / maxT * 56).toFixed(1)}" width="${(l * 0.72).toFixed(1)}" height="${(n / maxT * 56).toFixed(1)}" rx="2"></rect>`; }).join('');
    const piste = l => `<div class="eqp-l eqp-li" data-eqp-lin="${esc(l.nom)}"><div class="eqp-n">${esc(l.nom)}<span class="sub">${l.cv.length ? l.n + ' pers. · ' + l.cv.map(([a, b]) => hc(a) + '–' + hc(b)).join(', ') : 'personne ce jour'}</span></div><div class="eqp-tl">${l.cv.length ? l.cv.map(([a, b]) => `<span class="eqp-cv" style="left:${X(a)};width:${W(a, b)}"></span>`).join('') : '<span class="eqp-trou plein" style="left:0;width:100%"><b>personne de ce secteur ce jour</b></span>'}${l.trous.map(([a, b]) => `<span class="eqp-trou" style="left:${X(a)};width:${W(a, b)}"><b>${hh(a)}–${hh(b)} · personne</b></span>`).join('')}</div></div>`;
    const jourTM = TM.jour ? `<div class="eqp-l eqp-li eqp-tml"><div class="eqp-n">${TM.jour.etat === 'encours' ? 'Aujourd’hui' : 'Ce jour-là'}<span class="sub">${TM.jour.trous.length} temps mort${TM.jour.trous.length > 1 ? 's' : ''} · ${dm(TM.jour.mort)}${TM.jour.etat === 'encours' ? ' jusqu’ici' : ''}</span></div><div class="eqp-tl">${TM.jour.trous.filter(([a, b]) => b > H0 && a < H1).map(([a, b]) => `<span class="eqp-tmb jour" style="left:${X(Math.max(a, H0))};width:${W(Math.max(a, H0), Math.min(b, H1))}" title="${hh(a)}–${hh(b)} · ${b - a} min sans client">${b - a >= 20 ? `<b>${b - a} min</b>` : ''}</span>`).join('')}</div></div>` : '';
    const tmL = TM.habitude ? `<div class="eqp-l eqp-li eqp-tml"><div class="eqp-n">Temps morts habituels<span class="sub">${TM.habitude.jours >= 2 ? creux.length + ' · ' + dm(tmMin) + ' sans client · ' + TM.habitude.jours + ' ' + JOURS[dt(J.date).getDay()] + 's d’avant' : 'pas assez de jours mesurés'}</span></div><div class="eqp-tl">${creux.map(([a, b]) => `<span class="eqp-tmb" style="left:${X(a)};width:${W(a, b)}" title="${hh(a)}–${hh(b)} · ${b - a} min sans client">${b - a >= 20 ? `<b>${b - a} min</b>` : ''}</span>`).join('')}</div></div>` : '';
    const ins = ed ? null : constats(P, J, C, creux, tk, q), passe = J.date < P.aujourdhui;
    return resume(P, { quoi: 'ce jour', h: C.h, hP: C.hP, cout: C.cout, coutAbs: C.coutAbs, absHtml: absBloc(P, [C]), ca: C.objectif, src: C.objectif ? SRC_CA[C.caSource || 'prevu'] + (C.caSource !== 'prevu' && C.prevu ? ', objectif ' + fE(C.prevu) : '') : '', meta: metaJ, corriger: ins, ok: passe ? '' : 'Rien à corriger ce jour.', titreL: passe ? 'Ce jour-là' : 'À corriger', sansCa: 'ce jour' })
      + `<div class="eqp-pg-defil"><section class="card eqp-pg edition" aria-label="Planogramme du ${esc(long(J.date))}"><div class="eqp-fond">${fond}</div>
        <div class="eqp-l eqp-axe"><div class="eqp-n">${esc(court(J.date))} · ${C.presents} pers. au planning</div><div class="eqp-tl">${axe}</div></div>${corps}
        <div class="eqp-sep"><div class="eqp-n">Les linéaires</div><div class="eqp-leg"><span><i class="l"></i>personnes au planning</span>${tkE.length ? `<span><i class="b"></i>tickets, moyenne des ${TM.habitude.jours} ${JOURS[dt(J.date).getDay()]}s d’avant</span>` : ''}${creux.length ? '<span><i class="m"></i>temps mort (10 min et plus sans ticket)</span>' : ''}${C.ouv ? `<span><i class="o"></i>ouvert ${hh(C.ouv[0])}–${hh(C.ouv[1])} (d’après les tickets)</span>` : ''}</div></div>
        <div class="eqp-l eqp-pres"><div class="eqp-n">Présence<span class="sub">${pic ? 'pic ' + pic + ' pers.' + (picQ.length ? ' de ' + hh(picQ[0][0]) : '') : 'personne'}${pT[1] ? ' · ' + pT[0] + ' h : ' + String(pT[1]).replace('.', ',') + ' tickets' : ''}</span></div><div class="eqp-tl"><svg viewBox="0 0 1000 66" preserveAspectRatio="none" aria-hidden="true"><g class="tk">${tkB}</g><path class="ar" d="${d} V66 H0 Z"></path><path class="ln" d="${d}"></path></svg></div></div>
        ${tmL}${jourTM}${ligneTaches(P, J, C, X, W, H0, H1)}${C.lin.map(piste).join('')}
      </section></div>
      <p class="eqp-note">À la souris : tirez une ligne sur la ligne d’une personne, de l’heure de début à l’heure de fin, pour lui créer un service ; glissez une barre pour la déplacer, ses bords pour changer ses heures (au quart d’heure) ; un clic ouvre le service. Rien n’est écrit au panel avant « Enregistrer » ou « Ajouter le service ». ${'Les barres sont les services du planning du panel. Les temps morts viennent de l’onglet Temps morts (10 minutes et plus sans ticket) ; les heures d’ouverture, des premiers et derniers tickets des 4 dernières semaines. Les linéaires disent qui est là d’après les postes de chacun : une présence planifiée ne garantit pas que la production est faite.'}</p>`;
  }
  /** Les constats du jour, en éléments d'« À corriger » : le comptoir vide aux heures chargées (et qui est là pour le
   *  tenir), le personnel pendant le plus long creux habituel, les secteurs vides. Chacun fait défiler jusqu'à sa ligne. */
  function constats(P, J, C, creux, tk, q) {
    const L = [], voir = sel => `data-eqp-voir="${esc(sel)}"`;
    const cpt = C.lin.find(l => l.comptoir);
    if (cpt) {
      cpt.trous.forEach(([a, b]) => {
        const n = Object.entries(tk).filter(([k]) => { const h = +k.slice(1) * 60; return h < b && h + 60 > a; }).reduce((s2, [, v]) => Math.max(s2, v || 0), 0);
        const la = [...new Set(C.sv.filter(s2 => s2.de < b && s2.a > a).map(s2 => (C.eq.get(s2.employe) || {}).nom).filter(Boolean).map(n2 => n2.split(' ')[0]))];
        L.push({ attr: voir(`[data-eqp-lin="${cpt.nom}"]`), items: [{ trou: true, txt: 'Comptoir vide de ' + hcl(a) + ' à ' + hcl(b) + (la.length ? ' (' + la.join(', ') + (la.length > 1 ? ' sont là)' : ' est là)') : ''), long: n ? 'D’habitude, jusqu’à ' + String(n).replace('.', ',') + ' tickets à l’heure à ce moment.' : '' }] });
      });
    }
    const grand = creux.slice().sort((x, y) => (y[1] - y[0]) - (x[1] - x[0]))[0];
    if (grand) { const n = Math.max(0, ...q.filter(([t]) => t >= grand[0] && t < grand[1]).map(x => x[1])); if (n >= 2) { L.push({ attr: voir('.eqp-tml'), items: [{ creux: true, txt: n + ' personnes pendant le creux habituel de ' + hcl(grand[0]) + ' à ' + hcl(grand[1]), long: (grand[1] - grand[0]) + ' min sans client, d’habitude.' }] }); } }
    C.lin.filter(l => !l.comptoir && l.vide).forEach(l => L.push({ attr: voir(`[data-eqp-lin="${l.nom}"]`), items: [{ trou: true, txt: l.nom + ' sans personne ce jour' }] }));
    return L;
  }
  function enregistrerService(suppr, suivant) {
    const ed = st.edit; if (!ed || ed.occupe) { return; }
    const [, J] = ctxEdition(ed), sv = J ? servicesDe(J, null) : [];
    if (suppr) {
      const ids = ed.lignes.filter(l => l.id).map(l => l.id).concat(ed.retires);
      ecrireShifts(ids.map(id => ({ m: 'DELETE', corps: { id, date: ed.date }, lib: 'le retrait' })), ids.length > 1 ? 'Services retirés du planning.' : 'Service retiré du planning.', null); return;
    }
    const suite = suivant ? { mode: 'modal', employe: suivant, date: ed.date, suivre: true } : null;
    if (!ed.employe) { ed.err = 'Choisissez la personne.'; rendre(); return; }
    if (ed.lignes.some(l => l.a <= l.de)) { ed.err = 'La fin doit venir après le début.'; rendre(); return; }
    if (lignesChev(ed.lignes)) { ed.err = 'Deux lignes se recoupent : adaptez les heures.'; rendre(); return; }
    const ops = edOps(ed.lignes, ed.retires, sv.filter(s => s.employe === ed.employe)).map(o => ({ m: o.m, lib: hh(o.de != null ? o.de : 0) + '–' + hh(o.a != null ? o.a : 0),
      corps: o.m === 'DELETE' ? { id: o.id, date: ed.date } : Object.assign(o.m === 'PATCH' ? { id: o.id } : { employe: ed.employe }, { date: ed.date, de: hh(o.de), a: hh(o.a) }) }));
    if (!ops.length) { if (suivant) { ouvrirPersonne(suivant, ed.date); } return; }
    ecrireShifts(ops, 'Planning enregistré au panel.', suite);
  }

  /* — Vue Semaine — */
  /* — Vue Semaine (la maquette 03, 23/11/2026 : « fais celui-là » ; le planogramme de la semaine y est fondu le même
   * jour : « fusionner tableau et semaine ») : une ligne par personne, une case par jour ; chaque service porte sa
   * petite barre sur la journée (de 4 h à 20 h) ; un clic sur un service l'ouvre (adapter, ajouter une personne sur le
   * shift, la retirer), un clic sur une case vide en ajoute un. Dessous : par jour, les personnes, les heures et le
   * budget ; puis les linéaires (le comptoir, chaque secteur : qui le tient, où sont les trous).
   * Depuis le 26/11/2026 (« ce style ») : le budget de chaque jour (un ruban, son mot) et les linéaires sont dans la tête
   * du tableau, qui reste collée en haut ; le résumé et « À corriger » remplacent les tuiles et la jauge. — */
  function rendTableau(P) {
    const eq = equipeDe(P), CJ = P.jours.map(J => calculJour(P, J, null));
    const h = CJ.reduce((a, c) => a + c.h, 0), cout = CJ.reduce((a, c) => a + c.cout, 0), ca = CJ.reduce((a, c) => a + (c.objectif || 0), 0);
    const coutCa = CJ.reduce((a, c) => a + (c.objectif ? c.cout : 0), 0), hCa = CJ.reduce((a, c) => a + (c.objectif ? c.h : 0), 0);
    const nSv = CJ.reduce((a, c) => a + c.sv.length, 0);
    // La petite barre d'un service sur sa journée, et le fond des linéaires : de 4 h à 20 h, élargi aux services de la semaine.
    const H0 = Math.min(4 * 60, ...CJ.flatMap(c => c.sv.map(x => Math.floor(x.de / 60) * 60))), H1 = Math.max(20 * 60, ...CJ.flatMap(c => c.sv.map(x => Math.ceil(x.a / 60) * 60)));
    const X = m => ((Math.min(H1, Math.max(H0, m)) - H0) / (H1 - H0) * 100).toFixed(2) + '%', W = (a, b) => ((Math.min(H1, b) - Math.max(H0, a)) / (H1 - H0) * 100).toFixed(2) + '%';
    const ouv = i => { const o = CJ[i].ouv; return o ? `<span class="eqp-ouv" style="left:${X(o[0])};width:${W(o[0], o[1])}"></span>` : ''; };
    const zone = e => (e.secteurs || []).length ? secteurNom(P, e.secteurs[0]) : ((e.postes || [])[0] || {}).nom || 'sans poste';
    const lignes = (P.employes || []).filter(e => e.actif !== false || CJ.some(c => c.sv.some(s => s.employe === e.id) || c.abs.some(x => x.employe === e.id))).map(e => {
      let hp = 0, cp = 0;
      const cells = CJ.map((C, i) => {
        const L = C.sv.filter(s => s.employe === e.id), Ab = C.abs.filter(x => x.employe === e.id), d = P.jours[i].date;
        L.forEach(s => { hp += (s.a - s.de) / 60; cp += (s.a - s.de) / 60 * (e.taux || 0); });
        // Une absence payée : ses heures et son coût restent sur sa ligne (elle est payée), pas dans la présence du jour.
        Ab.forEach(x => { if (x.abs.payee) { hp += x.h; cp += x.cout; } });
        const ouvert = st.edit && st.edit.mode === 'modal' && st.edit.date === d && (st.edit.employe === e.id);
        const html = Ab.map(x => absBouton(P, x, d, ouv(i), X, W)).join('') + L.map(s => `<button type="button" class="eqp-sv${s.remplace ? ' rp' : ''}${st.edit && st.edit.id === s.id ? ' on' : ''}" data-eqp-svc="${s.id}" title="Ouvrir le service">${hh(s.de)}–${hh(s.a)}<small>${esc(zone(e))}</small>${s.remplace ? `<span class="eqp-rp-t">remplace ${esc(prenomDe(C.eq, s.remplace.employe))}</span>` : ''}<span class="eqp-mini" aria-hidden="true">${ouv(i)}<i style="left:${X(s.de)};width:${W(s.de, s.a)}"></i></span></button>`).join('');
        return `<td class="eqp-c${d === P.aujourdhui ? ' auj' : ''}${ouvert ? ' on' : ''}${e.actif === false ? '' : ' cliquable'}" data-eqp-cell="${d}" data-emp="${e.id}">${html || `<span class="eqp-tiret">—</span>${e.actif === false ? '' : '<span class="eqp-plus">+ Ajouter</span>'}`}</td>`;
      }).join('');
      return `<tr><td><div class="eqp-pers"><span class="eqp-av">${esc(ini(e.nom))}</span><span><b class="eqp-fp-lien" data-eqp-fiche="${e.id}" role="button" tabindex="0" title="Ouvrir la fiche">${esc(e.nom)}</b>${lettreChip(e)}<span class="sub">${esc((e.postes || []).map(p => p.nom).join(', ') || 'aucun poste')}</span>${absSousLigne(P, CJ, e.id)}</span></div></td>${cells}<td class="num">${hp ? fH(hp) : '—'}</td><td class="num">${hp ? fE(cp) : '—'}</td></tr>`;
    }).join('') + ligneExterieurs(P, CJ, X, W, ouv) || `<tr><td colspan="10" class="eqp-vide-l">Aucun employé actif.</td></tr>`;
    // Le résumé : le budget de la semaine, puis les jours d'aujourd'hui et à venir qui ont un souci.
    // Les absences payées (27/11/2026) : leurs heures sont payées sans présence ; le budget d'heures se compte sur les présents.
    const cAbs = CJ.reduce((a, c) => a + (c.objectif ? c.coutAbs : 0), 0), hAbs = CJ.reduce((a, c) => a + c.hAbs, 0), hPCa = CJ.reduce((a, c) => a + (c.objectif ? c.hP : 0), 0), bS = heuresBudget(P, ca, cAbs, coutCa, hCa, hPCa);
    const meta = `${hAbs ? fHq(h + hAbs) + ' payées, dont ' + fHq(hAbs) + ' d’absence : ' + fH(h) + ' au magasin' : fH(h) + ' planifiées'}${bS != null ? ' pour un budget de ' + fH(bS) : ''}, soit ${fN1(h / heuresEtp(P, 'semaine'))} ETP`;
    const res = nSv || CJ.some(c => c.abs.length) ? resume(P, { quoi: 'cette semaine', h: hCa || h, hP: hPCa, cout: coutCa, coutAbs: cAbs, absHtml: absBloc(P, CJ), ca, src: srcCaJours(CJ), meta, corriger: P.jours.some(J => J.date >= P.aujourdhui) ? corrigerJours(P, P.jours.map((J, i) => [J, CJ[i]])) : null, ok: 'Rien à corriger d’ici dimanche.', sansCa: 'pour ces jours' }) : '';
    // La tête : les jours ; le ruban des paliers (une couleur par palier, toujours avec son mot), les personnes et les
    // heures ; puis les linéaires (qui tient chaque section, les trous). Elle reste en haut quand on descend.
    const auj = J => J.date === P.aujourdhui ? ' auj' : '';
    const tete = `<tr><th>Employé</th>${P.jours.map(J => `<th class="${auj(J).trim()}"><button type="button" class="eqp-jb" data-eqp-jour="${J.date}" title="Ouvrir le planogramme du jour">${esc(court(J.date))}</button>${J.date === P.aujourdhui ? '<span class="sub">aujourd’hui</span>' : ''}</th>`).join('')}<th class="num">Heures</th><th class="num">Coût</th></tr>`;
    const pal = `<tr class="eqp-pal"><th class="eqp-pal-t">Budget du jour<span>personnes et heures</span></th>${CJ.map((C, i) => { const n = C.pct != null && C.h > 0 ? niveau(P, C.pct) : null;
      return `<th class="eqp-pd${auj(P.jours[i])}"><i class="eqp-rib ${n || 'vide'}" aria-hidden="true"></i><span class="eqp-pd-in">${n ? `<span class="v">${fP(C.pct)}</span><span class="w${n === 'ok' ? '' : ' hors'}">${motPalier(P, n)}</span>${C.coutAbs && C.objectif ? `<span class="a">dont ${fPt(C.coutAbs / C.objectif * 100)} d’absence</span>` : ''}` : '<span class="v">—</span>'}<span class="s">${C.presents} pers.${C.nAbs ? ` (+${C.nAbs} abs.)` : ''}, ${fH(C.h)}</span></span></th>`; }).join('')}<th class="num eqp-pd-tot">${fH(h)}</th><th class="num eqp-pd-tot">${fE(cout)}</th></tr>`;
    const lin = nSv && CJ[0] ? CJ[0].lin : [];
    const pistes = lin.map((l, k) => `<tr class="eqp-lin${k ? '' : ' prem'}"><td>${esc(l.nom)}</td>${P.jours.map((J, i) => { const x = CJ[i].lin[k] || { cv: [], trous: [], vide: false };
        return `<td class="${auj(J).trim()}${x.vide || x.trous.length ? ' trou-c' : ''}"><span class="eqp-mini l">${ouv(i)}${x.cv.map(([a, b]) => `<span class="eqp-cv" style="left:${X(a)};width:${W(a, b)}"></span>`).join('')}${x.vide ? '<span class="eqp-trou" style="left:0;width:100%"></span>' : ''}${x.trous.map(([a, b]) => `<span class="eqp-trou" style="left:${X(a)};width:${W(a, b)}" title="${hh(a)}–${hh(b)}"></span>`).join('')}</span>${x.vide ? '<span class="eqp-tr">personne</span>' : x.trous.length ? `<span class="eqp-tr">${x.trous.map(([a, b]) => hcl(a) + '–' + hcl(b)).join(', ')}</span>` : ''}</td>`; }).join('')}<td></td><td></td></tr>`).join('');
    const vide = nSv ? '' : (() => {
      const taux = (P.employes || []).filter(e => e.actif && e.taux > 0).map(e => e.taux), moy = taux.length ? taux.reduce((a, b) => a + b, 0) / taux.length : 0, bud = ca ? P.budget.cible / 100 * ca : 0;
      return `<div class="eqp-vide7"><b>Aucun service au planning cette semaine.</b> ${st.opts.assistant || st.opts.proposition ? '<button type="button" class="btn btn--sm" data-eqp-assistant="1">Lancer l’assistant de la semaine</button> Il part de la semaine passée et l’ajuste au chiffre prévu ; ou cliquez' : 'Cliquez'} une case pour ajouter un service${st.opts.recopie ? ', ou recopiez la semaine précédente (« Préparer la semaine »)' : ''}.${bud ? `<div class="eqp-vide7-b">Budget de la semaine à ${String(P.budget.cible).replace('.', ',')} % : <b>${fE(bud)}</b> de personnel pour ${fE(ca)} de CA prévu${moy ? `, soit environ <b>${fH(bud / moy)}</b> au taux moyen de l’équipe (${fEh(moy)})` : ''}.</div>` : ''}</div>`;
    })();
    const leg = lin.length ? '<span class="eqp-leg">' + (CJ.some(c => c.abs.length) ? '<span><i class="ab"></i>absence payée : le coût reste</span><span><i class="rp"></i>remplaçant·e : son coût s’ajoute</span>' : '') + '<span><i class="c"></i>quelqu’un du secteur est là</span><span><i class="t"></i>trou : comptoir vide pendant l’ouverture, ou secteur vide</span><span><i class="o"></i>ouverture (d’après les tickets)</span></span>' : '';
    return vide + res + `<section class="card eqp-tab eqp-sem"><div class="eqp-table"><table><thead>${tete}${nSv ? pal + pistes : ''}</thead><tbody>${lignes}</tbody></table></div></section>
      <p class="eqp-note eqp-note-l"><span>Un clic sur un service l’ouvre, sur une case vide en ajoute un, sur un jour l’ouvre en grand pour tracer les services à la souris. Le coût suit le taux horaire du panel.</span>${leg}</p>`;
  }

  /* — Vue Mois (23/11/2026, « rajouter mois ») : une ligne par personne, une colonne par jour du mois (ses heures, le
   * matin ou l'après-midi), son total du mois ; dessous, chaque jour et chaque semaine face au budget. Un clic sur une
   * case ouvre le service ou en ajoute un ; sur un jour, l'ouvre en grand ; sur une semaine, la montre.
   * Groupé par section (24/11/2026, « dans le tableau mensuel, groupé par section ») : les sections du planogramme du
   * jour (groupes : le secteur de la personne, le comptoir, sinon son premier poste) ; la ligne de la section dit ses
   * personnes, ses heures du mois et, chaque jour, combien d'entre elles sont au planning — 0 un jour d'ouverture : la
   * section est vide ce jour-là (marquée). — */
  function rendMois(P) {
    const CJ = P.jours.map(J => calculJour(P, J, null)), b = P.budget;
    const somme = f => CJ.reduce((a, c) => a + f(c), 0);
    const h = somme(c => c.h), cout = somme(c => c.cout), ca = somme(c => c.objectif || 0), coutCa = somme(c => c.objectif ? c.cout : 0), hCa = somme(c => c.objectif ? c.h : 0);
    const nSv = somme(c => c.sv.length);
    const nb = x => { const r = Math.round(x * 2) / 2; return Number.isInteger(r) ? String(r) : r.toFixed(1).replace('.', ','); };
    const cl = (J, base) => { const g = dt(J.date).getDay(); return [base, g === 0 || g === 6 ? 'we' : '', J.date === P.aujourdhui ? 'auj' : ''].filter(Boolean).join(' '); };
    const semaines = []; P.jours.forEach((J, i) => { const l = lundiDe(J.date), w = semaines[semaines.length - 1]; if (w && w.lundi === l) { w.i.push(i); } else { semaines.push({ lundi: l, i: [i] }); } });
    const tete = `<tr><th>Employé</th>${P.jours.map(J => { const d = dt(J.date); return `<th class="${cl(J, 'eqp-mj')}"><button type="button" class="eqp-jb" data-eqp-jour="${J.date}" title="Ouvrir le ${esc(long(J.date))}"><span>${LETTRE[d.getDay()]}</span><b>${d.getDate()}</b></button></th>`; }).join('')}<th class="num">Heures</th><th class="num">Coût</th></tr>`;
    const visible = e => e.actif !== false || CJ.some(c => c.sv.some(x => x.employe === e.id) || c.abs.some(x => x.employe === e.id));
    const G = groupes(P, equipeDe(P)).map(([g, L]) => [g, L.filter(visible)]).filter(([, L]) => L.length);
    const ligneSec = (g, L) => {
      const ids = new Set(L.map(e => e.id)), hs = CJ.reduce((a, C) => a + C.sv.filter(x => ids.has(x.employe)).reduce((b, x) => b + (x.a - x.de) / 60, 0), 0);
      const cs = CJ.reduce((a, C) => a + C.sv.filter(x => ids.has(x.employe)).reduce((b, x) => b + (x.a - x.de) / 60 * ((L.find(e => e.id === x.employe) || {}).taux || 0), 0), 0);
      const cells = CJ.map((C, i) => { const n = new Set(C.sv.filter(x => ids.has(x.employe)).map(x => x.employe)).size, J = P.jours[i], trou = !n && g !== 'Sans poste' && C.ouv;
        return `<td class="${cl(J, 'eqp-mc')}${trou ? ' trou' : ''}"${trou ? ` title="${esc(g)} : personne au planning ce jour-là"` : ''}>${n || (trou ? '0' : '')}</td>`; }).join('');
      return `<tr class="eqp-msec"><td><b>${esc(g)}</b><span class="sub">${L.length} personne${L.length > 1 ? 's' : ''}</span></td>${cells}<td class="num">${hs ? fH(hs) : '—'}</td><td class="num">${hs ? fE(cs) : '—'}</td></tr>`;
    };
    const ligne = e => {
      let hp = 0, cp = 0;
      const cells = CJ.map((C, i) => {
        const J = P.jours[i], L = C.sv.filter(x => x.employe === e.id), Ab = C.abs.filter(x => x.employe === e.id);
        L.forEach(x => { hp += (x.a - x.de) / 60; cp += (x.a - x.de) / 60 * (e.taux || 0); });
        Ab.forEach(x => { if (x.abs.payee) { hp += x.h; cp += x.cout; } });
        const ouvert = st.edit && st.edit.mode === 'modal' && st.edit.date === J.date && st.edit.employe === e.id;
        return `<td class="${cl(J, 'eqp-mc')}${e.actif === false ? '' : ' cliquable'}${ouvert ? ' on' : ''}" data-eqp-cell="${J.date}" data-emp="${e.id}">${Ab.map(x => `<button type="button" class="eqp-ms abs${x.abs.payee ? '' : ' np'}" data-eqp-abs="${x.abs.id}" title="${esc(court(J.date))} · ${esc(absLibelle(x.abs, x.part))} ${hh(x.de)}–${hh(x.a)}${x.rp ? ' · remplacement : ' + esc(x.rp.nom) : ''}">${ABS_MOTIFS[x.abs.motif].lettre}</button>`).join('')}${L.map(x => `<button type="button" class="eqp-ms ${x.de < 12 * 60 ? 'm' : 'a'}" data-eqp-svc="${x.id}" title="${esc(court(J.date))} · ${hh(x.de)}–${hh(x.a)}">${nb((x.a - x.de) / 60)}</button>`).join('')}</td>`;
      }).join('');
      return `<tr><td><div class="eqp-pers"><span class="eqp-av">${esc(ini(e.nom))}</span><span><b class="eqp-fp-lien" data-eqp-fiche="${e.id}" role="button" tabindex="0" title="Ouvrir la fiche">${esc(e.nom)}</b>${lettreChip(e)}<span class="sub">${esc((e.postes || []).map(x => x.nom).join(', ') || 'aucun poste')}</span></span></div></td>${cells}<td class="num">${hp ? fH(hp) : '—'}</td><td class="num">${hp ? fE(cp) : '—'}</td></tr>`;
    };
    const lignes = G.map(([g, L]) => ligneSec(g, L) + L.map(ligne).join('')).join('') || `<tr><td colspan="${P.jours.length + 3}" class="eqp-vide-l">Aucun employé actif.</td></tr>`;
    const parJour = `<tr class="tot"><td>Par jour<span class="sub">heures · budget</span></td>${CJ.map((C, i) => `<td class="${cl(P.jours[i], 'eqp-mc')}">${C.h ? nb(C.h) : '<span class="eqp-tiret">—</span>'}${C.pct != null && C.h > 0 ? `<i class="eqp-pt eqp-m-${niveau(P, C.pct)}" title="${fP(C.pct)} du CA prévu"></i>` : ''}</td>`).join('')}<td class="num">${fH(h)}</td><td class="num">${fE(cout)}</td></tr>`;
    const parSem = `<tr class="tot eqp-msem"><td>Par semaine</td>${semaines.map(w => {
      const C = w.i.map(i => CJ[i]), hw = C.reduce((a, c) => a + c.h, 0), caw = C.reduce((a, c) => a + (c.objectif || 0), 0), cw = C.reduce((a, c) => a + (c.objectif ? c.cout : 0), 0);
      return `<td colspan="${w.i.length}"><button type="button" class="linklike" data-eqp-semaine="${w.lundi}" title="Voir la semaine du ${esc(long(w.lundi))}">${w.i.length < 7 ? '' : 'Sem. du '}${dt(w.lundi).getDate()}/${dt(w.lundi).getMonth() + 1}</button>${hw ? ' · ' + fH(hw) + (caw && cw ? ' ' + marq(P, cw / caw * 100, 'eqp-m-j') : '') : ''}</td>`;
    }).join('')}<td></td><td></td></tr>`;
    const vide = nSv ? '' : `<div class="eqp-vide7"><b>Aucun service au planning ce mois.</b> Préparez-le semaine par semaine : un clic sur une semaine l’ouvre, puis « Préparer la semaine » (recopier la précédente, ou le shift maker).</div>`;
    // « À corriger » du mois : une entrée par semaine qui a, aujourd'hui ou plus tard, un jour au-dessus de la cible ou une
    // section sans personne ou le comptoir vide (les linéaires de la semaine ; une semaine encore vide le dit) ; elle ouvre la semaine.
    const corrM = P.jours.some(J => J.date >= P.aujourdhui) ? semaines.map(w => {
      const fut = w.i.filter(i => P.jours[i].date >= P.aujourdhui); if (!fut.length) { return null; }
      const it = [];
      if (!fut.some(i => CJ[i].sv.length)) { it.push({ trou: true, txt: 'pas encore de planning' }); }
      else {
        fut.forEach(i => { const C = CJ[i], n = C.pct != null && C.h > 0 ? niveau(P, C.pct) : null; if (n && n !== 'ok') { it.push({ niv: n, txt: court(P.jours[i].date).toLowerCase() + ' ' + fP(C.pct) }); } });
        const now = mn(P.maintenant) || 0;
        fut.forEach(i => { const J = P.jours[i], j = court(J.date).toLowerCase();
          CJ[i].lin.forEach(l => {
            if (!l.comptoir && l.vide) { it.push({ trou: true, txt: l.nom.toLowerCase() + ' sans personne ' + j }); }
            if (l.comptoir && l.trous.some(([, b2]) => J.date > P.aujourdhui || b2 > now)) { it.push({ trou: true, txt: 'comptoir vide ' + j }); }
          }); });
      }
      return it.length ? { attr: `data-eqp-semaine="${w.lundi}"`, titre: 'Semaine du ' + dt(w.lundi).getDate() + '/' + (dt(w.lundi).getMonth() + 1), title: 'Voir la semaine du ' + long(w.lundi).toLowerCase(), items: it.length > 4 ? it.slice(0, 3).concat({ txt: 'et ' + (it.length - 3) + ' de plus' }) : it } : null;
    }).filter(Boolean) : null;
    const hPCa = somme(c => c.objectif ? c.hP : 0), bM = heuresBudget(P, ca, somme(c => c.objectif ? c.coutAbs : 0), coutCa, hCa, hPCa);
    const metaM = `${fH(h)} planifiées${bM != null ? ' pour un budget de ' + fH(bM) : ''}, soit ${fN1(h / heuresEtp(P, 'mois'))} ETP`;
    return vide + (nSv ? resume(P, { quoi: 'ce mois', h: hCa || h, hP: hPCa, cout: coutCa, coutAbs: somme(c => c.objectif ? c.coutAbs : 0), absHtml: absBloc(P, CJ), ca, src: srcCaJours(CJ), meta: metaM, corriger: corrM, ok: 'Rien à corriger d’ici la fin du mois.', sansCa: 'pour ces jours' }) + jaugeEtp(P, 'mois', 'CA par ETP du mois', hCa, ca) : '') + `<section class="card eqp-tab eqp-moi"><div class="eqp-table"><table><thead>${tete}${parJour}${parSem}</thead><tbody>${lignes}</tbody></table></div></section>
      <p class="eqp-note">Groupé par section : sur la ligne de chaque section, le nombre de ses personnes au planning ce jour-là ; un <b class="eqp-trou-n">0</b> : personne de la section un jour d’ouverture. Dans chaque case, les heures du service : <span class="eqp-ms m">8</span> le matin (avant midi), <span class="eqp-ms a">6</span> l’après-midi. Un clic sur une case l’ouvre (adapter, retirer, ajouter quelqu’un sur le shift) ou ajoute un service ; un clic sur un jour l’ouvre en grand ; sur une semaine, la montre. Les points sous chaque jour suivent les paliers du budget (cible ${String(b.cible).replace('.', ',')} %, orange au-dessus, rouge au-dessus de ${String(b.rouge).replace('.', ',')} %, noir au-dessus de ${String(b.noir).replace('.', ',')} %).</p>`;
  }

  /* ── La fenêtre d'un service (23/11/2026, « on clic je dois pouvoir adapter, rajouter et effacer une personne du
   * shift ») : la même à la semaine et au mois (une fenêtre) et au jour (sous la barre). ───────── */
  /** Le planning qui porte la date d'une modification : le jour ouvert en grand, sinon la semaine. */
  function ctxEdition(ed) {
    for (const P of st.vue === 'jour' ? [st.PJ, st.PS, st.PM] : st.vue === 'mois' ? [st.PM, st.PS, st.PJ] : [st.PS, st.PJ, st.PM]) { const J = P && P.jours.find(x => x.date === ed.date); if (J) { return [P, J]; } }
    return [null, null];
  }
  /** Les heures proposées pour un nouveau service : le créneau de sa lettre ce jour-là (matrice A B C D), sinon le matin. */
  function defautCreneau(emp, date) {
    const M = st.M && st.M.matrice;
    if (!M) { return [8 * 60, 12 * 60]; }
    const l = emp ? (lettreDe(emp) || null) : null, i = (dt(date).getDay() + 6) % 7;
    const code = l ? M.lettres[l][cycleDe(M, lundiDe(date))][i] : 'M';
    const c = M.creneaux[code === 'R' ? 'M' : code];
    return [mn(c.de), mn(c.a)];
  }
  /* ── Plusieurs lignes dans la fenêtre : l'horaire coupé (09/12/2026, Sam : « je peux mettre 2 lignes dans l'éditeur, il
   * compte alors comme 2 blocs (horaire coupé) » ; maquette panel/docs/maquettes/editeur-deux-lignes, « ok valide, 1 oui 2
   * oui »). La fenêtre porte toutes les lignes de la personne ce jour-là : ses services au planning et les blocs ajoutés,
   * chacun un service au panel. Tirer dans un espace libre ajoute une ligne (MAX_LIGNES au plus) ; « retirer » en enlève
   * une. Avec deux lignes ou plus, la couleur juge le total du jour. ───────────────────────────────────────────────── */
  const MAX_LIGNES = 3;
  /** L'état de la fenêtre. `lignes` : [{ id, de, a, prop }] triées (id 0 : un bloc à créer ; prop : le créneau proposé à
   *  l'ouverture, que la première ligne tirée remplace tant qu'on n'y a pas touché) ; `act` : la ligne des gestes à une
   *  ligne (un créneau, « Sur ce shift », noter) ; `retires` : les services retirés, supprimés à l'enregistrement.
   *  ed.id, ed.de et ed.a sont ceux de la ligne active. */
  function edition(o, lignes, act) {
    const ed = Object.assign({ err: null, occupe: false, ajout: null }, o, { lignes, act: Math.max(0, act || 0), retires: [] });
    ['id', 'de', 'a'].forEach(k => Object.defineProperty(ed, k, { enumerable: true, get() { return (ed.lignes[ed.act] || {})[k]; }, set(v) { if (ed.lignes[ed.act]) { ed.lignes[ed.act][k] = v; } } }));
    return ed;
  }
  /** Les services d'une personne un jour, en lignes (sans ceux d'une absence, qui ne se tirent pas). */
  const lignesDe = (J, emp) => servicesDe(J, null).filter(s => s.employe === emp && typeof s.id === 'number').map(s => ({ id: s.id, de: s.de, a: s.a })).sort((x, y) => x.de - y.de);
  const lignesTri = L => L.slice().sort((x, y) => x.de - y.de || x.a - y.a);
  /** La première ligne qui en recoupe une autre : [celle d'avant, elle], ou null. */
  const lignesChev = L => { const T = L.slice().sort((x, y) => x.de - y.de || x.a - y.a); for (let i = 1; i < T.length; i++) { if (T[i].de < T[i - 1].a) { return [T[i - 1], T[i]]; } } return null; };
  /** L'espace d'une ligne entre ses voisines (ou d'un point `q` entre les lignes), dans [H0, H1] : un quart d'heure reste
   *  entre deux lignes (deux lignes qui se touchent ont leurs bords l'un sur l'autre, et ne font pas une coupure) ; une
   *  ligne déjà plus près de sa voisine au planning garde sa place. */
  const lignesBornes = (L, l, q, H0, H1) => { const A = L.filter(x => x !== l), d = l ? l.de : q, f = l ? l.a : q, lo = Math.max(H0, ...A.filter(x => x.a <= d).map(x => x.a + 15)), hi = Math.min(H1, ...A.filter(x => x.de >= f).map(x => x.de - 15)); return l ? [Math.min(lo, l.de), Math.max(hi, l.a)] : [lo, hi]; };
  const lignesH = L => L.reduce((x, l) => x + l.a - l.de, 0) / 60;
  const lignesTxt = L => lignesTri(L).map(l => hh(l.de) + '–' + hh(l.a)).join(' + ');
  /** Ce qui change par rapport au planning lu (`sv` : les services du jour). `prop` : compter aussi le créneau proposé. */
  const edChange = (ed, sv, prop) => ed.retires.length > 0 || ed.lignes.some(l => { if (l.prop && !prop) { return false; } const o = l.id ? sv.find(s => s.id === l.id) : null; return !o || o.de !== l.de || o.a !== l.a; });
  /**
   * Les écritures d'un enregistrement, dans un ordre que le panel accepte (il refuse un service qui en recoupe un autre de
   * la personne) : les retraits, puis les services déplacés — chacun quand sa place est libre, celui qui s'éloigne avant
   * celui qui prend sa place —, puis les blocs ajoutés. `sv` : les services de la personne au planning lu.
   */
  const edOps = (lignes, retires, sv) => { const ops = retires.map(id => { const o = sv.find(s => s.id === id) || {}; return { m: 'DELETE', id, de: o.de, a: o.a }; }), pos = new Map(sv.filter(s => !retires.includes(s.id)).map(s => [s.id, [s.de, s.a]])); let att = lignes.filter(l => { const o = l.id ? pos.get(l.id) : null; return l.id && (!o || o[0] !== l.de || o[1] !== l.a); }); while (att.length) { let k = att.findIndex(l => ![...pos].some(([id, [d, f]]) => id !== l.id && l.de < f && l.a > d)); if (k < 0) { k = 0; } const l = att.splice(k, 1)[0]; ops.push({ m: 'PATCH', id: l.id, de: l.de, a: l.a }); pos.set(l.id, [l.de, l.a]); } lignes.filter(l => !l.id).sort((x, y) => x.de - y.de).forEach(l => ops.push({ m: 'POST', de: l.de, a: l.a })); return ops; };
  function ouvrirEdition(o) {
    const [P, J] = ctxEdition(o); if (!P) { return; }
    let emp = o.employe || null, err = null;
    const s = o.id ? (J.services || []).find(x => x.id === o.id) : null;
    if (o.id) { if (!s) { return; } emp = s.employe; }
    const L = emp ? lignesDe(J, emp) : [];
    let act = o.id ? L.findIndex(l => l.id === o.id) : -1;
    if (o.id) {
      if (act < 0) { L.push({ id: s.id, de: mn(s.de), a: mn(s.a) }); act = L.length - 1; }
      if (o.de != null) { L[act].de = o.de; L[act].a = o.a; }
    } else {
      // Un nouveau bloc : les heures données (une ligne tracée au jour), sinon le créneau proposé s'il est libre.
      const [de, a] = o.de != null ? [o.de, o.a] : defautCreneau(emp, o.date);
      if (L.length >= MAX_LIGNES) { act = 0; if (o.de != null) { err = MAX_LIGNES_DIT; } }
      else if (o.de != null || !L.some(l => de < l.a && a > l.de)) { const l = { id: 0, de, a }; if (o.de == null) { l.prop = true; } L.push(l); L.sort((x, y) => x.de - y.de); act = L.indexOf(l); }
      else { act = 0; }
    }
    st.edit = edition({ mode: o.mode, employe: emp, choisir: !o.id && !o.employe, date: J.date, err }, L, act);
    rendre();
  }
  const MAX_LIGNES_DIT = 'Trois lignes au plus par jour : retirez-en une pour en tirer une autre.';
  /** La personne ou le jour changés dans « Ajouter un service » : ses services de ce jour redeviennent les lignes. */
  function edRecharger(ed, ch) {
    Object.assign(ed, ch);
    const [, J] = ctxEdition(ed), neufs = ed.lignes.filter(l => !l.id && (ed.toucheHeures || !ed.employe)), L = ed.employe && J ? lignesDe(J, ed.employe) : [];
    if (!ed.toucheHeures && ed.employe) { const [de, a] = defautCreneau(ed.employe, ed.date); if (L.length < MAX_LIGNES && !L.some(l => de < l.a && a > l.de)) { neufs.push({ id: 0, de, a, prop: true }); } }
    ed.lignes = lignesTri(L.concat(neufs)); ed.retires = []; ed.act = Math.max(0, ed.lignes.findIndex(l => !l.id));
    if (!ed.lignes.length) { const [de, a] = defautCreneau(ed.employe, ed.date); ed.lignes = [{ id: 0, de, a, prop: true }]; ed.act = 0; }
    rendre();
  }
  /** Rouvre la fenêtre du service gardé dans st.ouvrir, une fois le planning relu (ou la personne suivante). */
  function rouvrirSi() {
    const o = st.ouvrir; if (!o) { return; }
    const [P] = ctxEdition(o); if (!P) { return; }
    st.ouvrir = null;
    if (o.suivre) { ouvrirPersonne(o.employe, o.date); } else { ouvrirEdition(o); }
    if (o.err && st.edit) { st.edit.err = o.err; rendre(); }
  }
  /** Une personne, ce jour : son premier service s'il y en a un, sinon un nouveau au créneau de sa lettre. */
  function ouvrirPersonne(emp, date) {
    const [P, J] = ctxEdition({ date }); if (!P) { return; }
    const s = (J.services || []).filter(x => x.employe === emp).sort((x, y) => mn(x.de) - mn(y.de))[0];
    ouvrirEdition({ mode: 'modal', id: s ? s.id : 0, employe: emp, date });
  }
  /** Passer à une autre personne dans la fenêtre ; une modification non enregistrée est d'abord confirmée. */
  function allerPersonne(emp) {
    const ed = st.edit; if (!ed || ed.occupe || !emp || emp === ed.employe) { return; }
    const [P, J] = ctxEdition(ed); if (!P) { return; }
    const modifie = edChange(ed, servicesDe(J, null), false);
    if (modifie) { confirmer('Passer à une autre personne ?', 'Les heures en cours ne sont pas enregistrées.', 'Passer quand même').then(ok => { if (ok && st.edit === ed) { ouvrirPersonne(emp, ed.date); } }); return; }
    ouvrirPersonne(emp, ed.date);
  }
  /* ── La fenêtre d'un service (23/11/2026, la proposition 2 bis choisie par Sam : « au lieu de faire un input, tirer
   * une ligne horizontale sur un axe qui représente les heures de la journée, en rouge si plus court que 4 et si plus
   * que 8 ») : les créneaux de la matrice en haut, chacun avec son effet ; la ligne de la personne, à tirer sur l'axe des
   * heures, au-dessus de qui est là ce jour (même échelle) ; l'effet (comptoir, budget du jour, de la semaine, ses
   * heures) ; ceux du même shift. Une seule fenêtre, au jour, à la semaine et au mois. ──────────────────────────────── */
  const DUREES = P => P.durees || { min: 4, max: 8 };
  /** 'court' sous la durée minimale, 'long' au-dessus de la maximale (P.durees, réglage equipeDureesService), sinon ''. */
  const horsDuree = (P, de, a) => { const d = (a - de) / 60, D = DUREES(P); return d < D.min ? 'court' : d > D.max ? 'long' : ''; };
  const motifDuree = (P, h) => h === 'court' ? 'moins de ' + fH(DUREES(P).min) : h === 'long' ? 'plus de ' + fH(DUREES(P).max) : '';
  /** La durée jugée dans la fenêtre : une ligne seule, la sienne ; un horaire coupé (deux lignes ou plus), le total du jour
   *  — une partie seule n'est pas « trop courte » (09/12/2026, Sam : « 1 oui »). `min`, `max` : P.durees. */
  const horsLignes = (L, min, max) => { const d = L.reduce((x, l) => x + l.a - l.de, 0) / 60; return !L.length ? '' : d < min ? 'court' : d > max ? 'long' : ''; };
  const horsEd = (P, L) => horsLignes(L, DUREES(P).min, DUREES(P).max);
  const motifEd = (P, h, L) => motifDuree(P, h) + (h && L.length > 1 ? ' au total' : '');
  const signeE = x => (Math.round(x) >= 0 ? '+' : '−') + fE(Math.abs(x));
  /** L'échelle de la fenêtre : de 4 h à 20 h, élargie à l'ouverture et aux services du jour. */
  function echelleEd(C, ed) {
    let a = 4 * 60, b = 20 * 60;
    [...C.sv, ...(ed.lignes || [ed])].forEach(s => { a = Math.min(a, Math.floor(s.de / 60) * 60); b = Math.max(b, Math.ceil(s.a / 60) * 60); });
    if (C.ouv) { a = Math.min(a, Math.floor(C.ouv[0] / 60) * 60); b = Math.max(b, Math.ceil(C.ouv[1] / 60) * 60); }
    return [Math.max(0, a), Math.min(24 * 60, b)];
  }
  /** Ce qu'un horaire fait au comptoir : { ok, txt } ou null (rien ne change, ou pas de comptoir). */
  function effetComptoir(C0, C) {
    const a0 = C0.lin.find(l => l.comptoir), a1 = C.lin.find(l => l.comptoir); if (!a0 || !a1) { return null; }
    const tot = L => L.reduce((x, [a, b]) => x + b - a, 0), liste = L => L.map(([a, b]) => hc(a) + ' à ' + hc(b)).join(', ');
    if (a0.vide && !a1.vide) { return { ok: true, txt: 'quelqu’un au comptoir ce jour' + (a1.trous.length ? ' ; vide de ' + liste(a1.trous) : '') }; }
    if (tot(a1.trous) < tot(a0.trous)) { return { ok: true, txt: a1.trous.length ? 'réduit le trou du comptoir ; reste ' + liste(a1.trous) : 'comble le comptoir de ' + liste(a0.trous) }; }
    if (tot(a1.trous) > tot(a0.trous) || (!a0.vide && a1.vide)) { return { ok: false, txt: a1.vide ? 'plus personne au comptoir ce jour' : 'ouvre un trou au comptoir : ' + liste(a1.trous) }; }
    if (a1.trous.length) { return { ok: false, txt: 'le comptoir reste vide de ' + liste(a1.trous) }; }
    return null;
  }
  /** La semaine de la date, si un planning lu la porte en entier : le budget et les heures de la personne, avant et après. */
  function semaineEd(ed) {
    const l = lundiDe(ed.date), src = [st.PS, st.PM, st.PJ].find(P => P && P.jours.filter(J => lundiDe(J.date) === l).length === 7);
    if (!src) { return null; }
    const Js = src.jours.filter(J => lundiDe(J.date) === l), r = { c0: 0, c1: 0, ca: 0, h0: 0, h1: 0, jours: new Set() };
    Js.forEach(J => {
      const A = calculJour(src, J, null), B = calculJour(src, J, ed);
      if (A.objectif) { r.ca += A.objectif; r.c0 += A.cout; r.c1 += B.cout; }
      A.sv.filter(s => s.employe === ed.employe).forEach(s => { r.h0 += (s.a - s.de) / 60; });
      B.sv.filter(s => s.employe === ed.employe).forEach(s => { r.h1 += (s.a - s.de) / 60; r.jours.add(J.date); });
    });
    return Object.assign(r, { P: src, pct0: r.ca ? r.c0 / r.ca * 100 : null, pct1: r.ca ? r.c1 / r.ca * 100 : null,
      repos: Js.filter(J => !r.jours.has(J.date)).map(J => JOURS[dt(J.date).getDay()]) });
  }
  /** Les services d'une personne la semaine d'une date, d'après un planning lu qui la porte en entier ; null sinon. */
  /** Ses services de la semaine ; `aVenir` : ceux qui ne sont pas encore commencés (05/12/2026, audit complet, part 2, B5 :
   *  « Retirer de l'horaire de la semaine » ne touche plus aux services passés, comme le serveur, eqpAVenir). */
  const svAVenir = (P, J, s) => { const auj = P.aujourdhui || AUJ; return J.date > auj || (J.date === auj && mn(s.de) >= (mn(P.maintenant) || 0)); };
  function servicesSemaine(emp, date, aVenir) {
    const l = lundiDe(date), src = [st.PS, st.PM, st.PJ].find(P => P && P.jours.filter(J => lundiDe(J.date) === l).length === 7);
    return src ? src.jours.filter(J => lundiDe(J.date) === l).reduce((x, J) => x + (J.services || []).filter(s => s.employe === emp && (!aVenir || svAVenir(src, J, s))).length, 0) : null;
  }
  /** Retirer quelqu'un de l'horaire de la semaine (23/11/2026, « retire de l'horaire ») : tous ses services, après confirmation.
   *  Pour une erreur de planning ou quelqu'un qui ne vient plus, pas pour une absence (29/11/2026, audit du dashboard) : une
   *  absence payée garde son service au panel (« Absente ou en congé », equipe_absences.php) ; l'infobulle et la
   *  confirmation y renvoient (maquette panel/docs/maquettes/audit-lot1-defauts/planche-2-absence.png). */
  function retirerSemaine(emp) {
    const ed = st.edit; if (!ed || ed.occupe) { return; }
    const l = lundiDe(ed.date), n = servicesSemaine(emp, ed.date, true), nT = servicesSemaine(emp, ed.date), P = ctxEdition(ed)[0];
    const nom = (((P && equipeDe(P).get(emp)) || {}).nom) || 'cette personne', pr = nom.split(' ')[0], passes = n != null && nT != null ? nT - n : 0;
    confirmer(`Retirer ${nom} de l’horaire de la semaine du ${dt(l).getDate()} ${MOIS[dt(l).getMonth()]} au ${long(plus(l, 6)).replace(/^\S+ /, '').replace(/ \d{4}$/, '')} ?`, `${n != null ? n + ' service' + (n > 1 ? 's à venir sont supprimés' : ' à venir est supprimé') : 'Ses services à venir de la semaine sont supprimés'} du planning du panel${passes ? ' ; ' + (passes > 1 ? 'ses ' + passes + ' services passés restent' : 'son service passé reste') : ''}.\n\nMalade ou en congé ? Annulez et choisissez « Absente ou en congé » : ses heures payées restent au planning.`, 'Retirer de l’horaire', true).then(ok => {
      if (!ok || st.edit !== ed || ed.occupe) { return; }
      ed.occupe = true; ed.err = null; rendre();
      envoyerMagasin('POST', '/dashboard/equipe/semaine/retirer', { du: l, employe: emp })
        .then(r => apresEcriture(`${pr} est retiré(e) de l’horaire de la semaine : ${r.retires} service${r.retires > 1 ? 's' : ''} à venir supprimé${r.retires > 1 ? 's' : ''}${r.passes ? ' ; ' + r.passes + (r.passes > 1 ? ' services passés gardés' : ' service passé gardé') : ''}.${r.echecs && r.echecs.length ? ' ' + r.echecs.length + ' refusé' + (r.echecs.length > 1 ? 's' : '') + ' par le panel.' : ''}`, null))
        .catch(e => { ed.occupe = false; ed.err = echec(ed, e, 'Rien n’est retiré : '); rendre(); });
    });
  }
  /** Le corps de la fenêtre. */
  /** Un service fini (04/12/2026 : « Noter ce service » depuis le planning). */
  const servicePasse = (date, a) => { const n = new Date(); return date < AUJ || (date === AUJ && a <= n.getHours() * 60 + n.getMinutes()); };
  function editeur(P, J, ed) {
    const eq = equipeDe(P), e = ed.employe ? (eq.get(ed.employe) || { nom: 'Employé ' + ed.employe, postes: [] }) : null;
    const C0 = calculJour(P, J, null), C = calculJour(P, J, ed), jourNom = JOURS[dt(ed.date).getDay()];
    const Ls = ed.lignes, coupe = Ls.length > 1, origDe = l => l.id ? C0.sv.find(s => s.id === l.id) : null;
    // Ses services au planning que la fenêtre porte (les lignes et les retirés), et ce qui change.
    const origs = lignesTri(Ls.filter(l => l.id).map(l => l.id).concat(ed.retires).map(id => C0.sv.find(s => s.id === id)).filter(Boolean));
    const orig = origDe(Ls[ed.act] || {}), change = edChange(ed, C0.sv, true);
    const prenom = e ? esc(e.nom.split(' ')[0]) : '', hors = horsEd(P, Ls);
    const chev = lignesChev(Ls);
    // Les créneaux : ceux de la matrice A B C D, puis « Sur mesure » (la ligne tirée), chacun avec son effet.
    const M = st.M && st.M.matrice;
    const opts = M ? ['M', 'P'].map(k => ({ k, nom: CRENEAU[k], de: mn(M.creneaux[k].de), a: mn(M.creneaux[k].a) })) : [];
    const choisi = coupe ? null : opts.find(o => o.de === ed.de && o.a === ed.a);
    // Un créneau s'applique à la ligne active ; les autres lignes restent.
    const avec = o => ({ date: ed.date, employe: ed.employe, retires: ed.retires, lignes: Ls.map((l, i) => i === ed.act ? Object.assign({}, l, { de: o.de, a: o.a }) : l) });
    const carte = (o, sur) => {
      const Lk = sur ? Ls : avec(o).lignes, Ck = sur ? C : calculJour(P, J, avec(o)), on = sur ? !choisi : choisi === o, hk = horsEd(P, Lk);
      const cp = e ? effetComptoir(C0, Ck) : null, dC = Ck.cout - C0.cout;
      const lignes = [hk ? `<span class="ko">${esc(motifEd(P, hk, Lk))}</span>` : '', cp ? `<span class="${cp.ok ? 'bon' : ''}">${cp.ok ? '✓ ' : ''}${esc(cp.txt)}</span>` : '',
        e && Ck.objectif ? `<span>${jourNom} ${marq(P, Ck.pct)}${sur ? ' · la ligne ci-dessous' : ''}</span>` : (sur ? '<span>la ligne ci-dessous</span>' : '')].filter(Boolean).join('');
      const t = `<span class="eqp-fo-radio"></span><span class="t">${sur ? 'Sur mesure' + (coupe ? ' · horaire coupé' : '') : esc(o.nom)}<span>${sur ? lignesTxt(Ls) : hh(o.de) + '–' + hh(o.a)} · <i${hk ? ' class="r"' : ''}>${fH(sur ? lignesH(Ls) : (o.a - o.de) / 60)}</i></span></span><span class="prix">${e ? signeE(dC) : ''}</span><span class="d">${lignes}</span>`;
      return sur ? `<div class="eqp-fo-carte${on ? ' on' : ''}${on && hk ? ' rouge' : ''}">${t}</div>`
        : `<button type="button" class="eqp-fo-carte${on ? ' on' : ''}${on && hk ? ' rouge' : ''}" data-eqp-cren="${o.k}">${t}</button>`;
    };
    const cartes = `<div class="eqp-fo-cartes${opts.length ? '' : ' seule'}">${opts.map(o => carte(o, false)).join('')}${carte(null, true)}</div>`;
    // La ligne à tirer, et qui est là ce jour, à la même échelle.
    const [H0, H1] = echelleEd(C0, ed), X = m => ((Math.min(H1, Math.max(H0, m)) - H0) / (H1 - H0) * 100).toFixed(2) + '%', W = (a, b) => ((Math.min(H1, b) - Math.max(H0, a)) / (H1 - H0) * 100).toFixed(2) + '%';
    const ouv = C.ouv ? `<span class="eqp-fo-ouv" style="left:${X(C.ouv[0])};width:${W(C.ouv[0], C.ouv[1])}"></span>` : '';
    let grille = ''; for (let t = H0 + 60; t < H1; t += 60) { grille += `<span class="h" style="left:${X(t)}"></span>`; } for (let t = H0 + 30; t < H1; t += 60) { grille += `<span class="hh" style="left:${X(t)}"></span>`; }
    let axe = ''; for (let t = H0; t <= H1; t += 60) { axe += `<i style="left:${X(t)}">${t / 60} h</i>`; }
    const fant = origs.filter(o => { const l = Ls.find(x => x.id === o.id); return !l || l.de !== o.de || l.a !== o.a; }).map(o => `<span class="eqp-fo-fant" style="left:${X(o.de)};width:${W(o.de, o.a)}" title="Avant : ${hh(o.de)}–${hh(o.a)}"></span>`).join('');
    const trace = `<div class="eqp-fo-trace${coupe ? ' pl' : ''}" data-eqp-trace="1" data-h0="${H0}" data-h1="${H1}">${ouv}${grille}${fant}<span data-eqp-lg="1">${traceLignes(P, Ls, H0, H1)}</span></div>`;
    const D = DUREES(P);
    const autresL = C0.sv.filter(s => s.employe !== ed.employe).sort((x, y) => x.de - y.de || x.a - y.a);
    const dansSec = id => { if (!st.edSection) { return false; } const g = groupes(P, eq).find(([n]) => n === st.edSection); return !!g && g[1].some(x => x.id === id); };
    const lignesQui = autresL.map(s => { const p2 = persSv(eq, s); return `<div class="eqp-fo-l${dansSec(s.employe) ? ' sec' : ''}"><span>${esc(p2.nom)}</span><div class="eqp-fo-p">${ouv}<span class="eqp-fo-b" style="left:${X(s.de)};width:${W(s.de, s.a)}">${hh(s.de)}–${hh(s.a)}</span></div></div>`; }).join('');
    const c0 = C0.lin.find(l => l.comptoir), c1 = C.lin.find(l => l.comptoir);
    const comble = c0 && c1 ? c0.trous.flatMap(([x, y]) => trous(c1.trous, x, y)) : [];
    const ligneCpt = c1 ? `<div class="eqp-fo-l cpt"><span>Comptoir</span><div class="eqp-fo-p">${ouv}${c1.cv.map(([a, b]) => `<span class="eqp-fo-b cv" style="left:${X(a)};width:${W(a, b)}"></span>`).join('')}${comble.map(([a, b]) => `<span class="eqp-fo-b comble" style="left:${X(a)};width:${W(a, b)}">comblé</span>`).join('')}${c1.trous.map(([a, b]) => `<span class="eqp-fo-b trou" style="left:${X(a)};width:${W(a, b)}" title="Personne au comptoir ${hh(a)}–${hh(b)}"></span>`).join('')}</div></div>` : '';
    const lS = st.edSection ? C.lin.find(l => !l.comptoir && l.nom === st.edSection) : null;
    const ligneSec = lS ? `<div class="eqp-fo-l cpt"><span>${esc(lS.nom)}</span><div class="eqp-fo-p">${ouv}${lS.vide ? `<span class="eqp-fo-b trou" style="left:0;width:100%" title="Personne de ce secteur ce jour"></span>` : lS.cv.map(([a, b]) => `<span class="eqp-fo-b cv" style="left:${X(a)};width:${W(a, b)}"></span>`).join('')}</div></div>` : '';
    const plan = `<div class="eqp-fo-plan"><div class="eqp-fo-axe">${axe}</div>
      <div class="eqp-fo-tl"><span class="nom">${e ? prenom : 'La personne'}<small>tirez sa ligne</small></span>${trace}</div>
      <p class="eqp-fo-regle" title="Au clavier : les flèches sur un bord (Maj : à l’heure)">Tirez du début à la fin, au quart d’heure ; tirez un bord pour ajuster. <span title="Chaque ligne est un service au planning, ${MAX_LIGNES} au plus par jour ; avec plusieurs lignes, la couleur juge le total du jour.">Une autre ligne dans un espace libre : horaire coupé.</span> <b>Verte de ${fH(D.min)} à ${fH(D.max)}</b> · <b class="r">rouge sous ${fH(D.min)} ou au-dessus de ${fH(D.max)}</b></p>
      ${lignesQui || '<p class="eqp-note" style="margin:4px 0 0">Personne d’autre au planning ce jour.</p>'}${ligneCpt}${ligneSec}</div>`;
    // L'effet : le comptoir et les secteurs, le budget du jour, celui de la semaine, ses heures.
    const cp = e && change ? effetComptoir(C0, C) : null;
    const secteurs = change ? C.lin.filter(l => !l.comptoir).map(l => { const l0 = C0.lin.find(x => x.nom === l.nom); return l0 && l0.vide && !l.vide ? `<em class="bon">${esc(l.nom)} : quelqu’un ce jour</em>` : l0 && !l0.vide && l.vide ? `<em class="ko">${esc(l.nom)} : plus personne ce jour</em>` : ''; }).join('') : '';
    const S = e ? semaineEd(ed) : null, dC = C.cout - C0.cout, dH = lignesH(Ls) - lignesH(origs);
    const effs = e ? `<div class="eqp-fo-effs">
      <div class="${cp ? (cp.ok ? 'ok' : 'ko') : ''}"><span>Comptoir</span><b>${cp ? (cp.ok ? '<i class="eqp-fo-ok">✓</i>' : '') + esc(cp.txt) : (c1 && c1.trous.length ? 'vide de ' + c1.trous.map(([a, b]) => hc(a) + ' à ' + hc(b)).join(', ') : 'rien ne change')}</b>${secteurs}</div>
      <div><span>Budget du ${jourNom}</span>${C.objectif ? `<b>${marq(P, C0.pct)} → ${marq(P, C.pct)}</b><em>${signeE(dC)} · cible ${String(P.budget.cible).replace('.', ',')} %</em>` : '<b>—</b><em>pas de CA ce jour</em>'}</div>
      <div><span>Budget de la semaine</span>${S && S.ca ? `<b>${marq(P, S.pct0)} → ${marq(P, S.pct1)}</b><em>${dH >= 0 ? '+' : '−'}${fH(Math.abs(dH))} au planning</em>` : `<b>—</b><em>${S ? 'pas de CA prévu cette semaine' : 'la semaine n’est pas lue ici'}</em>`}</div>
      <div><span>${prenom} cette semaine</span>${S ? `<b class="eqp-num">${fH(S.h0)} → ${fH(S.h1)}</b><em>${S.jours.size} jour${S.jours.size > 1 ? 's' : ''}${S.repos.length ? ', repos ' + esc(S.repos.join(', ')) : ', aucun repos'}</em>` : '<b>—</b>'}</div></div>` : '';
    // Ceux du même shift (un service ouvert) : les ouvrir, les retirer, ajouter quelqu'un sur ces heures.
    const meme = C0.sv.filter(s => s.id !== ed.id && s.employe !== ed.employe && s.de < ed.a && s.a > ed.de).sort((x, y) => x.de - y.de);
    const libres = (P.employes || []).filter(x => x.actif !== false && x.id !== ed.employe && !C0.sv.some(s => s.employe === x.id && s.de < ed.a && s.a > ed.de) && !C0.abs.some(a => a.employe === x.id));
    let ajoutEffet = '';
    if (ed.ajout) { const Ca = calculJour(P, J, { id: 0, employe: ed.ajout, date: J.date, de: ed.de, a: ed.a }); ajoutEffet = `<span class="mu">+${fH((ed.a - ed.de) / 60)} · +${fE(Ca.cout - C0.cout)}${Ca.objectif ? ' · budget du jour ' + marq(P, Ca.pct) : ''}</span>`; }
    const shift = ed.id ? `<div class="eqp-fo-sec eqp-shift"><div class="eqp-opt-g">Sur ce shift · ${hh(ed.de)}–${hh(ed.a)}</div>
        ${meme.length ? meme.map(x => { const p2 = persSv(eq, x); if (x.ext) { return `<div class="eqp-shift-l"><span><b>${esc(p2.nom)}</b> <span class="mu">${hh(x.de)}–${hh(x.a)} · extérieur, remplace ${esc(prenomDe(eq, x.ext.employe))}</span></span><span class="eqp-sp"></span><button type="button" class="linklike" data-eqp-abs="${x.ext.id}">Ouvrir l’absence</button></div>`; } return `<div class="eqp-shift-l"><span><b>${esc(p2.nom)}</b>${lettreChip(p2)} <span class="mu">${hh(x.de)}–${hh(x.a)}</span></span><span class="eqp-sp"></span><button type="button" class="linklike" data-eqp-ouvrir-svc="${x.id}">Ouvrir</button><button type="button" class="btn btn--sm btn--danger" data-eqp-retirer="${x.id}" data-nom="${esc(p2.nom)}"${ed.occupe ? ' disabled' : ''}>Retirer</button></div>`; }).join('') : '<p class="eqp-note" style="margin:4px 0 0">Personne d’autre sur ces heures.</p>'}
        <div class="eqp-shift-aj"><select data-eqp-ajout-sel="1"${libres.length ? '' : ' disabled'}><option value="">${libres.length ? '+ Ajouter une personne sur ce shift' : 'Toute l’équipe est déjà là'}</option>${libres.map(x => `<option value="${x.id}"${x.id === ed.ajout ? ' selected' : ''}>${esc(x.nom)}${(x.postes || []).length ? ' · ' + esc(x.postes[0].nom) : ''}</option>`).join('')}</select>${ed.ajout ? `<button type="button" class="btn btn--sm" data-eqp-ajout-ok="1"${ed.occupe ? ' disabled' : ''}>Ajouter ${esc(((eq.get(ed.ajout) || {}).nom || '').split(' ')[0])} ${hh(ed.de)}–${hh(ed.a)}</button>` : ''}</div>${ajoutEffet ? `<div class="eqp-shift-ef">${ajoutEffet}</div>` : ''}</div>` : '';
    const choisir = ed.choisir ? `<div class="eqp-fo-sec eqp-ed-ch"><label class="eqp-f">Qui <select data-eqp-ed-emp="1"><option value="">— choisir —</option>${(P.employes || []).filter(x => x.actif !== false).map(x => `<option value="${x.id}"${x.id === ed.employe ? ' selected' : ''}>${esc(x.nom)}</option>`).join('')}</select></label><label class="eqp-f">Jour <select data-eqp-ed-date="1">${P.jours.map(x => `<option value="${x.date}"${x.date === ed.date ? ' selected' : ''}>${esc(long(x.date).replace(/ \d{4}$/, ''))}</option>`).join('')}</select></label></div>` : '';
    // Parcourir le jour (23/11/2026, « je dois pouvoir switcher personne par personne et section par section pour être
    // sûr que tout soit bon ») : les sections (secteurs, comptoir, postes), et dans la section chacun avec ses heures.
    const G = groupes(P, eq).map(([g, L]) => [g, L.filter(x => x.actif !== false || C0.sv.some(s2 => s2.employe === x.id))]).filter(([, L]) => L.length);
    const sec = st.edSection && G.some(([g]) => g === st.edSection) ? st.edSection : null;
    const file = (sec ? G.filter(([g]) => g === sec) : G).flatMap(([, L]) => L), iF = file.findIndex(x => x.id === ed.employe);
    const suivant = iF >= 0 && iF < file.length - 1 ? file[iF + 1] : null, avant = iF > 0 ? file[iF - 1] : null;
    const auPl = id => C0.sv.filter(s2 => s2.employe === id).sort((x, y) => x.de - y.de);
    const nav = e ? `<div class="eqp-fo-nav">
      <div class="eqp-fo-secs" role="group" aria-label="Sections"><button type="button" class="eqp-fo-sc${sec ? '' : ' on'}" data-eqp-fo-section="">Toute l’équipe <span>${new Set(C0.sv.map(x => x.employe)).size}/${G.reduce((a, [, L]) => a + L.length, 0)}</span></button>${G.map(([g, L]) => `<button type="button" class="eqp-fo-sc${sec === g ? ' on' : ''}" data-eqp-fo-section="${esc(g)}">${esc(g)} <span>${L.filter(x => auPl(x.id).length).length}/${L.length}</span></button>`).join('')}</div>
      <div class="eqp-fo-pers"><button type="button" class="btn btn--icon" data-eqp-fo-aller="${avant ? avant.id : ''}"${avant ? '' : ' disabled'} aria-label="Personne précédente">‹</button>
        <div class="eqp-fo-pl">${file.map(x => { const L = auPl(x.id); return `<button type="button" class="eqp-fo-pc${x.id === ed.employe ? ' on' : ''}${L.length ? ' a' : ''}" data-eqp-fo-aller="${x.id}"><b>${esc(x.nom.split(' ')[0])}</b><small>${L.length ? L.map(y => hc(y.de) + '–' + hc(y.a)).join(', ') : 'repos'}</small></button>`; }).join('')}</div>
        <button type="button" class="btn btn--icon" data-eqp-fo-aller="${suivant ? suivant.id : ''}"${suivant ? '' : ' disabled'} aria-label="Personne suivante">›</button><span class="eqp-fo-pos">${iF + 1}/${file.length}</span></div></div>` : '';
    const res = `${e ? '<b>' + prenom + '</b> · ' : ''}${esc(court(ed.date))} · ${lignesTxt(Ls)} · ${fH(lignesH(Ls))}${e ? ' · ' + signeE(dC) : ''}${hors ? `<span class="tag-r">${esc(motifEd(P, hors, Ls))}</span>` : ''}`;
    return `<div class="eqp-fo-tete">${e ? `<span class="eqp-av">${esc(ini(e.nom))}</span>` : ''}<div><b>${e ? esc(e.nom) + lettreChip(e) : 'Ajouter un service'}</b><span class="sub">${e ? esc((e.postes || []).map(x => x.nom).join(', ') || 'aucun poste') + ' · ' : ''}${esc(long(ed.date).replace(/ \d{4}$/, ''))}${origs.length ? ' · ' + lignesTxt(origs) + ' au planning' : ed.id ? '' : ' · nouveau service'}</span></div>${e && (ed.id || origs.length) ? `<button type="button" class="btn btn--sm eqp-fo-hor" data-eqp-absente="1" title="Malade, en congé, absente : ses heures restent payées (contrat de travail) ; un remplaçant aux mêmes heures">Absente ou en congé</button>` : ''}${e && servicesSemaine(ed.employe, ed.date, true) ? `<button type="button" class="btn btn--sm btn--ghost eqp-fo-hor" data-eqp-retirer-semaine="${ed.employe}"${ed.occupe ? ' disabled' : ''} title="Une erreur de planning, ou quelqu’un qui ne vient plus : ses services à venir de la semaine sont supprimés du panel ; les passés restent. Malade ou en congé : « Absente ou en congé », ses heures payées restent au planning.">Retirer de l’horaire de la semaine</button>` : ''}${e && ed.id && orig && servicePasse(ed.date, orig.a) ? `<button type="button" class="btn btn--sm btn--ghost eqp-fo-hor" data-eqp-noter-sv="${ed.id}" data-emp="${ed.employe}" data-date="${esc(ed.date)}" data-de="${hh(orig.de)}" data-a="${hh(orig.a)}" title="Sa note de 1 à 5, avec un mot, dans sa fiche">Noter ce service</button>` : ''}<button type="button" class="eqp-fo-x" data-eqp-annuler="1" aria-label="Fermer">×</button></div>
      ${nav}${choisir}${cartes}${plan}${effs}
      ${chev ? `<p class="eqp-fo-err" role="alert">${hh(chev[1].de)}–${hh(chev[1].a)} chevauche son service de ${hh(chev[0].de)} à ${hh(chev[0].a)} : adaptez les heures.</p>` : ''}${ed.err ? `<p class="eqp-fo-err" role="alert">${esc(ed.err)}${lienConnecter(ed)}</p>` : ''}
      <div class="eqp-fo-pied"><span class="eqp-fo-res">${res}</span>${ed.id && !coupe ? `<button type="button" class="btn btn--danger" data-eqp-suppr="1"${ed.occupe ? ' disabled' : ''}>Retirer ${prenom} du shift</button>` : ''}<button type="button" class="btn btn--ghost" data-eqp-annuler="1"${ed.occupe ? ' disabled' : ''}>${!change ? 'Fermer' : 'Annuler'}</button><button type="button" class="btn btn--primary${ed.occupe ? ' is-busy' : ''}" data-eqp-ok="1"${ed.occupe || !change || !ed.employe || chev ? ' disabled' : ''}>${ed.occupe ? 'Enregistrement…' : origs.length || ed.id ? 'Enregistrer' : coupe ? 'Ajouter les ' + Ls.length + ' blocs' : 'Ajouter le service'}</button>${suivant ? `<button type="button" class="btn btn--primary" data-eqp-ok-suivant="${suivant.id}"${ed.occupe || !ed.employe || chev ? ' disabled' : ''}>${change ? (origs.length || ed.id ? 'Enregistrer' : 'Ajouter') + ' et suivant' : 'Suivant'} : ${esc(suivant.nom.split(' ')[0])} ›</button>` : ''}</div>
      ${shift}`;
  }
  /** La fenêtre, au jour, à la semaine et au mois. */
  function rendEditeurModal() {
    const ed = st.edit; if (!ed || ed.mode !== 'modal') { return ''; }
    const [P, J] = ctxEdition(ed); if (!P) { return ''; }
    return `<div class="eqp-voile" data-eqp-fermer="1"><div class="eqp-fo card" role="dialog" aria-modal="true" aria-label="Le service" data-eqp-garde="1">${editeur(P, J, ed)}</div></div>`;
  }
  /** Les lignes de la piste : le trait, ses deux bords, ses heures, sa durée ; entre deux lignes, la coupure ; avec deux
   *  lignes ou plus, « retirer » sous chacune. Rendu à l'ouverture, et pendant un geste (seule la piste bouge). */
  function traceLignes(P, lignes, H0, H1) {
    const L = lignesTri(lignes), X = m => ((Math.min(H1, Math.max(H0, m)) - H0) / (H1 - H0) * 100).toFixed(2) + '%', W = (a, b) => ((Math.min(H1, b) - Math.max(H0, a)) / (H1 - H0) * 100).toFixed(2) + '%';
    const h = horsEd(P, L), r = h ? ' rouge' : '', n = L.length;
    return L.map((l, k) => {
      const i = lignes.indexOf(l), p = k ? L[k - 1] : null, s = L[k + 1] || null, trou = p ? l.de - p.a : 0, qui = n > 1 ? ' du bloc ' + (k + 1) : '';
      const coup = trou > 0 ? `<span class="eqp-fo-coup" style="left:${X(p.a)};width:${W(p.a, l.de)}" title="Coupure de ${fH(trou / 60)}"></span>${trou >= 120 ? `<span class="eqp-fo-coup-t" style="left:${X((p.a + l.de) / 2)}">coupure ${fH(trou / 60)}</span>` : ''}` : '';
      return `${coup}<span class="eqp-fo-trait${r}" data-l="${i}" style="left:${X(l.de)};width:${W(l.de, l.a)}"></span>
      <span class="eqp-fo-poi${r}" style="left:${X(l.de)}" role="slider" tabindex="0" aria-label="Début${qui}" aria-valuetext="${hh(l.de)}" data-eqp-poignee="de" data-l="${i}"></span>
      <span class="eqp-fo-poi${r}" style="left:${X(l.a)}" role="slider" tabindex="0" aria-label="Fin${qui}" aria-valuetext="${hh(l.a)}" data-eqp-poignee="a" data-l="${i}"></span>
      <span class="eqp-fo-bul de${r}${p && trou < 60 ? ' dr' : ''}" style="left:${X(l.de)}">${hh(l.de)}</span><span class="eqp-fo-bul a${r}${s && s.de - l.a < 60 ? ' ga' : ''}" style="left:${X(l.a)}">${hh(l.a)}</span>
      ${n > 1 && l.a - l.de < 105 ? '' : `<span class="eqp-fo-dur${r}" style="left:${X((l.de + l.a) / 2)}">${esc(fH((l.a - l.de) / 60) + (h && n === 1 ? ' · ' + motifDuree(P, h) : ''))}</span>`}${n > 1 ? `<button type="button" class="eqp-fo-ret" style="left:${X((l.de + l.a) / 2)}" data-eqp-ligne-retirer="${i}" aria-label="Retirer le bloc ${hh(l.de)}–${hh(l.a)}">retirer</button>` : ''}`;
    }).join('');
  }
  /** Tirer dans la fenêtre : un bord pour ajuster une ligne, la ligne (ou sa colonne) pour la déplacer, un espace libre
   *  pour en ajouter une — elle remplace le créneau proposé tant qu'on n'y a pas touché. Une ligne reste entre ses
   *  voisines. Au quart d'heure. Pendant le geste, seule la piste bouge ; au lâcher, la fenêtre se recalcule (l'effet). */
  function traceDebut(ev) {
    const ed = st.edit; if (ev.button !== 0 || !ed || ed.occupe || ev.target.closest('[data-eqp-ligne-retirer]')) { return; }
    const [P] = ctxEdition(ed); if (!P) { return; }
    const tr = ev.currentTarget, H0 = +tr.dataset.h0, H1 = +tr.dataset.h1, r = tr.getBoundingClientRect(), lg = tr.querySelector('[data-eqp-lg]');
    const aMin = x => H0 + (x - r.left) / r.width * (H1 - H0), q15 = m => Math.max(H0, Math.min(H1, Math.round(m / 15) * 15));
    const poi = ev.target.closest('[data-eqp-poignee]'), surTrait = ev.target.closest('.eqp-fo-trait'), x0 = aMin(ev.clientX);
    let L = ed.lignes.map(l => Object.assign({}, l)), i = poi ? +poi.dataset.l : surTrait ? +surTrait.dataset.l : -1;
    // Dans la colonne d'une ligne qu'on a déjà tirée (au-dessus ou en dessous du trait) : c'est elle qu'on déplace.
    if (i < 0) { i = L.findIndex(l => !l.prop && l.de < x0 && x0 < l.a); }
    let g, l, lo, hi;
    if (i >= 0) {
      l = L[i]; [lo, hi] = lignesBornes(L, l, null, H0, H1);
      g = { mode: poi ? poi.dataset.eqpPoignee : 'deplacer', de0: l.de, a0: l.a };
    } else {
      L = L.filter(x => !x.prop);
      if (L.length >= MAX_LIGNES) { ed.err = MAX_LIGNES_DIT; rendre(); return; }
      [lo, hi] = lignesBornes(L, null, q15(x0), H0, H1);
      if (hi - lo < 15) { return; }
      const q = Math.max(lo, Math.min(hi, q15(x0))); l = { id: 0, de: q, a: q }; L.push(l); g = { mode: 'nouveau', q };
    }
    ev.preventDefault();
    if (tr.setPointerCapture) { try { tr.setPointerCapture(ev.pointerId); } catch (x) { /* rien */ } }
    let bouge0 = false;
    const borne = m => Math.max(lo, Math.min(hi, q15(m)));
    const bouge = e2 => {
      const m = aMin(e2.clientX); bouge0 = true;
      if (g.mode === 'de') { l.de = Math.max(lo, Math.min(l.a - 15, q15(m))); }
      else if (g.mode === 'a') { l.a = Math.min(hi, Math.max(l.de + 15, q15(m))); }
      else if (g.mode === 'deplacer') { const w = g.a0 - g.de0; l.de = Math.max(lo, Math.min(hi - w, g.de0 + Math.round((m - x0) / 15) * 15)); l.a = l.de + w; }
      else { const x = borne(m); l.de = Math.min(g.q, x); l.a = Math.max(g.q, x); }
      if (lg && l.a > l.de) { lg.innerHTML = traceLignes(P, L, H0, H1); }
    };
    const fin = () => {
      document.removeEventListener('pointermove', bouge); document.removeEventListener('pointerup', fin);
      // Un simple clic ne change rien ; sur une ligne, il la choisit (« Sur ce shift » parle d'elle).
      if (!bouge0 || l.a - l.de < 15) { if (i >= 0) { ed.act = i; } rendre(); return; }
      delete l.prop; ed.lignes = lignesTri(L); ed.act = ed.lignes.indexOf(l); ed.toucheHeures = true; ed.err = null; rendre();
    };
    document.addEventListener('pointermove', bouge); document.addEventListener('pointerup', fin);
  }
  /** Après une écriture : relire, et rouvrir la fenêtre du service si on reste sur le shift. */
  function apresEcriture(msg, rouvrir) {
    st.edit = null; st.ouvrir = rouvrir || null;
    if (st.vue === 'jour') { st.PJ = null; lirePlanning('jour'); }
    if (st.vue === 'mois') { st.PM = null; lirePlanning('mois'); } else { st.PM = null; }
    st.PS = null; lirePlanning('semaine');
    if (msg) { flash('ok', msg); }
  }
  /** Les écritures d'une fenêtre à plusieurs lignes, l'une après l'autre (la route d'un service, inchangée). Un refus :
   *  la suite ne part pas ; si une écriture est déjà passée, le planning est relu et la fenêtre rouverte, avec ce qui est
   *  enregistré et ce qui ne l'est pas. Une issue incertaine n'est jamais renvoyée. */
  function ecrireShifts(ops, msg, suite) {
    const ed = st.edit; if (!ed || ed.occupe || !ops.length) { return; }
    ed.occupe = true; ed.err = null; rendre();
    let fait = 0;
    const suivante = () => fait < ops.length ? envoyerMagasin(ops[fait].m, '/dashboard/equipe/service', ops[fait].corps).then(() => { fait++; return suivante(); }) : null;
    Promise.resolve().then(suivante).then(() => apresEcriture(msg, suite || null))
      .catch(e => {
        if (!fait) { ed.occupe = false; ed.err = echec(ed, e, 'Rien n’est enregistré : '); rendre(); return; }
        const o = ops[fait], txt = echec(ed, e, `${fait} écriture${fait > 1 ? 's' : ''} sur ${ops.length} enregistrée${fait > 1 ? 's' : ''} ; pas ${o.m === 'DELETE' ? 'le retrait de ' : ''}${o.lib} : `);
        apresEcriture(null, { mode: 'modal', employe: ed.employe, date: ed.date, suivre: true, err: txt });
      });
  }
  function ecrireShift(methode, corps, msg, rester, suite) {
    const ed = st.edit; if (!ed || ed.occupe) { return; }
    ed.occupe = true; ed.err = null; rendre();
    envoyerMagasin(methode, '/dashboard/equipe/service', corps)
      .then(() => apresEcriture(msg, suite || (rester && ed.id ? { mode: ed.mode, id: ed.id, date: ed.date } : null)))
      .catch(e => { ed.occupe = false; ed.err = echec(ed, e, 'Rien n’est enregistré : '); rendre(); });
  }

  /* ── L'assistant de la semaine (23/11/2026, Sam : « en faire un assistant pour les horaires de la semaine (reprendre
   * semaine passée oui ou non), qui adapter ?, le chiffre d'affaires planifié est de … euros, tu as xxx heures de trop » ;
   * maquette panel/docs/maquettes/equipe-gestion/assistant/). Quatre étapes : partir de quoi (la semaine passée, la
   * matrice A B C D, rien) ; qui adapter (comme proposé, absent, à revoir) ; le chiffre (le CA planifié, le budget à la
   * cible, les heures de trop, des propositions chiffrées à cocher) ; vérifier et créer (POST …/semaine/creer). Rien n'est
   * écrit au panel avant « Créer ». Les propositions ne touchent que ce que l'assistant crée, jamais ce qui est déjà au
   * planning ; chacune garde la section tenue (quelqu'un de la même section sur les heures retirées ; au comptoir, pendant
   * l'ouverture) et un service d'au moins la durée minimale. ────────────────────────────────────────────────────────── */
  const AS_DEF = { base: ['Partir de quoi ?', 'la semaine passée, la matrice, rien'], qui: ['Qui adapter ?', 'absents, à revoir'], chiffre: ['Le chiffre', 'le CA planifié, les heures de trop'], taches: ['Les temps morts', 'les tâches des creux'], verif: ['Vérifier et créer', 'le comptoir, les durées, le panel'] };
  /** Les étapes de l'assistant : « Les temps morts » seulement avec son option. */
  const asEtapes = () => ['base', 'qui', 'chiffre', ...(st.opts.taches ? ['taches'] : []), 'verif'];
  const fHn = x => { const r = Math.round(x * 2) / 2; return (Number.isInteger(r) ? String(r) : r.toFixed(1).replace('.', ',')); };
  /** Les deux premières étapes changent de nom avec l'option « Proposer un horaire » (29/12/2026). */
  const asDef = (A, id) => id === 'base' && st.opts.proposition ? ['Partir de quoi ?', 'un horaire proposé, la semaine passée, rien'] : id === 'qui' && A.base === 'proposition' ? ['L’horaire proposé', 'qui, quand ; absents, à revoir'] : AS_DEF[id];
  /** L'horaire proposé (29/12/2026, option « proposition » ; panel/src/equipe_horaire.php ; maquette
   *  panel/docs/maquettes/proposition-horaire/) : le serveur calcule, l'assistant montre. `A.H` l'horaire en cours, `A.H0`
   *  celui d'avant tout absent (les services d'un absent payé viennent de lui) ; un absent marqué refait `A.H`.
   *  `A.choix` : les créneaux vides donnés à quelqu'un par « Choisir quelqu'un » (clé du créneau → personne). `A.fermes` :
   *  les jours fériés où le magasin ferme ; `A.H0f` : ceux avec lesquels `A.H0` a été calculé. */
  const asAbsIds = A => Object.keys(A.etats).filter(k => A.etats[k] === 'a').map(Number).sort((a, b) => a - b).join(',');
  function asRefaire(A) {
    const abs = asAbsIds(A), f = [...A.fermes].sort().join(','), cle = abs + '|' + f;
    if (A.base !== 'proposition' || !A.H0 || cle === A.hAbs) { return; }
    const n = ++A.hSeq, q = Object.assign({ du: A.du }, f ? { fermes: f } : {}); A.hAbs = cle; A.hErr = null;
    const poser = H => { A.H = H; A.hv++; A.hCharge = false;
      // Un choix qui ne vaut plus (créneau tenu ou disparu, personne prise ce jour-là) s'efface.
      Object.keys(A.choix).forEach(k => { const t = H.trous.find(x => x.cle === k); if (!t || !t.choix.some(c => c.id === A.choix[k])) { delete A.choix[k]; } }); };
    if (!abs && A.H0f === f) { poser(A.H0); return; }
    A.hCharge = true;
    Promise.all([A.H0f === f ? A.H0 : lire('/dashboard/equipe/semaine/proposer', q), abs ? lire('/dashboard/equipe/semaine/proposer', Object.assign({ absents: abs }, q)) : null])
      .then(([H0, H]) => { if (st.as === A && n === A.hSeq) { A.H0 = H0; A.H0f = f; poser(H || H0); } })
      .catch(e => { if (st.as === A && n === A.hSeq) { A.hCharge = false; A.hAbs = null; A.hErr = e.message; } }).finally(rendre);
  }
  /** Les personnes à qui donner un créneau vide : celles du serveur, sans celles déjà choisies ce jour-là. */
  const asChoix = (A, t) => t.choix.filter(c => A.etats[c.id] !== 'a' && !A.H.trous.some(x => x.cle !== t.cle && x.date === t.date && A.choix[x.cle] === c.id));
  /** Ouvrir l'assistant sur l'horaire proposé d'une semaine (le Spécialiste R.H.), dès que les options sont lues. */
  function ouvrirPropose() {
    if (!st.propDu || !st.el || !st.O) { return; }
    const du = st.propDu; st.propDu = null; st.onglet = 'planning'; st.vue = 'tableau'; st.edit = null; st.lundi = lundiDe(du);
    if (st.opts.proposition) { ouvrirAssistant(2); } else { chargerVue(); rendre(); }
  }
  function ouvrirAssistant(etape) {
    const du = st.lundi, A = { du, etape: 1, max: 1, H: null, H0: null, H0f: '', fermes: new Set(), Herr: null, hAbs: '|', hSeq: 0, hv: 0, hCharge: false, hErr: null, choix: {}, choisir: null, base: null, R: null, G: null, T: null, N: null, Rerr: null, Gerr: null, Terr: null, Nerr: null, chargement: true, etats: {}, props: null, coches: new Set(), tOff: new Set(), sig: '', occupe: false, err: null, res: null };
    st.as = A;
    if (!st.PS || st.PS.du !== du) { st.PS = null; lirePlanning('semaine'); }
    Promise.all([
      lire('/dashboard/equipe/semaine/recopie', { du }).then(r => { A.R = r; }).catch(e => { A.Rerr = e.message; }),
      st.opts.proposition ? lire('/dashboard/equipe/semaine/proposer', { du }).then(r => { A.H = A.H0 = r; }).catch(e => { A.Herr = e.message; }) : null,
      // Le chiffre N-1 (29/11/2026) : sans lui, l'assistant garde le budget du mois.
      lire('/dashboard/equipe/semaine/chiffre', { du }).then(r => { A.N = r && Array.isArray(r.jours) ? r : null; }).catch(e => { A.Nerr = e.message; }),
      st.opts.matrice ? lire('/dashboard/equipe/semaine/generer', { du }).then(r => { A.G = r; }).catch(e => { A.Gerr = e.message; }) : null,
      st.opts.taches ? lire('/dashboard/equipe/semaine/taches', { du }).then(r => { A.T = r; }).catch(e => { A.Terr = e.message; }) : null,
    ]).then(() => {
      if (st.as !== A) { return; }
      A.chargement = false;
      A.base = A.H && A.H.services.length ? 'proposition' : A.R && A.R.propositions.length ? 'recopie' : A.G && A.G.propositions.length ? 'matrice' : 'vide';
      if (etape === 2 && A.base === 'proposition') { A.etape = 2; A.max = 2; }
      rendre();
    });
    rendre();
  }
  /**
   * Le planning que l'assistant mesure (29/11/2026, Sam : « reprendre n-1 + le coefficient de développement ») : une copie
   * où chaque jour à venir qui a un N-1 prend pour CA le même jour l'an passé × le coefficient ; les autres gardent le
   * budget du mois (et un jour passé, sa caisse). `chiffre` : 'n1' si un jour au moins a pris le N-1, sinon 'mois'.
   */
  function asPlanning(A, P) {
    // Un férié où le magasin ferme (l'horaire proposé) : ni CA ni budget ce jour-là.
    const fermes = A.base === 'proposition' ? A.fermes : new Set(), f = [...fermes].sort().join();
    if (A.Pmemo && A.Pmemo.P === P && A.Pmemo.N === A.N && A.Pmemo.f === f) { return A.Pmemo.Q; }
    const N = A.N, v = N && N.coef ? N.coef.valeur : 1, par = new Map(((N && N.jours) || []).map(x => [x.date, x]));
    let n = 0;
    const jours = P.jours.map(J => { if (fermes.has(J.date) && !(J.ca > 0)) { return Object.assign({}, J, { objectif: null }); } const x = par.get(J.date); if (!x || x.caN1 == null || J.ca > 0) { return J; } n++; return Object.assign({}, J, { objectif: Math.round(x.caN1 * v * 100) / 100, n1: { ca: x.caN1, coef: v, date: x.dateN1, commandes: x.commandes || [] } }); });
    const Q = Object.assign({}, P, { jours, chiffre: n ? 'n1' : 'mois' });
    A.Pmemo = { P, N: A.N, f, Q };
    return Q;
  }
  /** « N-1 +6 % » : le coefficient en clair (sans coefficient : « N-1 »). */
  const coefTxt = N => { const c = N && N.coef; if (!c || c.motif) { return 'N-1'; } const p = Math.round((c.valeur - 1) * 100); return p ? `N-1 ${p > 0 ? '+' : '−'}${Math.abs(p)} %` : 'N-1'; };
  const coefTitre = N => { const c = N && N.coef; return !c ? '' : c.motif ? `Sans coefficient : ${c.motif}.` : `Le même jour l’an passé × ${String(c.valeur).replace('.', ',')} : l’évolution du magasin face au N-1 sur ses ${c.semaines} dernières semaines.`; };
  /** La fourchette de budget d'un CA : de la cible au palier rouge, en heures au coût moyen `moy` des heures payées (null
   *  sans coût moyen) et en euros ; `hL` les heures à 0 €/h, qui s'y ajoutent, `cA` le coût des absences payées, qui s'en
   *  retire (05/12/2026, audit complet, part 2, B6). */
  const fourchette = (P, ca, moy, hL, cA) => { const h = p => moy ? (hL || 0) + Math.max(0, p / 100 * ca - (cA || 0)) / moy : null;
    return { e0: P.budget.cible / 100 * ca, e1: P.budget.rouge / 100 * ca, h0: h(P.budget.cible), h1: h(P.budget.rouge) }; };
  /** Le pied de l'étape 1 : le CA de la semaine et, au N-1, sa fourchette de budget. */
  function asPied(A, P, L) {
    const Q = asPlanning(A, P), B = asBilan(Q, L);
    if (!B.ca) { return 'Pas de CA planifié pour cette semaine : le budget ne se calculera pas.'; }
    if (Q.chiffre !== 'n1') { return `Le CA planifié de la semaine : <b>${fE(B.ca)}</b> (comptoir + B2B)${A.N && A.N.n1Motif ? ` · <span title="${esc(A.N.n1Motif)}">pas de N-1</span>` : ''}`; }
    const F = fourchette(Q, B.ca, B.moy, B.hCa - B.hPCa, B.cAbsCa);
    return `CA de la semaine : <b>${fE(B.ca)}</b> (<span title="${esc(coefTitre(A.N))}">${coefTxt(A.N)}</span>) · budget <b title="${fE(F.e0)} – ${fE(F.e1)} de personnel (${fP(Q.budget.cible)} → ${fP(Q.budget.rouge)})">${F.h0 != null ? fHn(F.h0) + '–' + fHn(F.h1) + ' h' : fE(F.e0) + ' – ' + fE(F.e1)}</b>`;
  }
  /** Les services que la base propose : {k, employe, date, de, a} (minutes). */
  function asBase(A) {
    if (A.base === 'recopie' && A.R) { return A.R.propositions.map(p => ({ k: 'r' + p.source, employe: p.employe, date: p.date, de: mn(p.de), a: mn(p.a) })); }
    if (A.base === 'proposition' && A.H) {
      const l = (p, k, id) => ({ k: k + p.cle, employe: id, date: p.date, de: mn(p.de), a: mn(p.a), section: p.section }), abs = id => A.etats[id] === 'a';
      return [...A.H.services.filter(p => !abs(p.employe)).map(p => l(p, 'h', p.employe)), ...A.H.trous.filter(t => A.choix[t.cle] && !abs(A.choix[t.cle])).map(t => l(t, 'h', A.choix[t.cle])),
        ...A.H0.services.filter(p => abs(p.employe)).map(p => l(p, 'h0', p.employe))];
    }
    if (A.base === 'matrice' && A.G) { return A.G.propositions.map(p => ({ k: String(p.cle), employe: p.employe, date: p.date, de: mn(p.de), a: mn(p.a) })); }
    return [];
  }
  /** La section que tient un service de l'horaire proposé : celle de son créneau ; déjà au planning, la première de la
   *  personne (comme le calcul). Un boulanger qui sait vendre ne tient pas le comptoir pendant qu'il est au fournil. */
  const asSection = (cond, L, s) => { const p = L.find(x => 'as' + x.k === s.id); return p && p.section != null ? p.section : (cond[s.employe] || {}).section || ''; };
  /** Aucune heure d'ouverture connue (aucun ticket lu) : rien ne dit alors qu'une heure est « hors de l'ouverture ». */
  const sansHeures = P => !Object.keys(P.ouvertures || {}).length;
  /** Le comptoir d'un jour de l'horaire proposé : `trous`, les heures d'ouverture sans personne ; `seuls`, qui y est sans
   *  personne d'autre alors que sa fiche ne dit pas que c'est possible. `C` : le jour calculé (calculJour), `d` sa date.
   *  Sans heures d'ouverture connues : les heures des créneaux du comptoir que le calcul a bâtis sur l'habitude. */
  function asComptoir(A, P, L, C, d) {
    const cond = A.H.conditions, S = C.sv.filter(s => asSection(cond, L, s) === 'c'), pts = [...new Set(S.flatMap(s => [s.de, s.a]))].sort((a, b) => a - b), seuls = [];
    pts.slice(1).forEach((b, i) => { const a = pts[i], l = S.filter(s => s.de <= a && s.a >= b), id = l.length === 1 ? l[0].employe : 0, der = seuls[seuls.length - 1];
      if (!id || !cond[id] || cond[id].seul) { return; }
      if (der && der.employe === id && der.a === a) { der.a = b; } else { seuls.push({ employe: id, de: a, a: b }); } });
    const cv = S.map(s => [s.de, s.a]), tenir = C.ouv ? [C.ouv] : sansHeures(P) ? [...A.H.services, ...A.H.trous].filter(t => t.date === d && t.section === 'c' && t.role === 'base').map(t => [mn(t.de), mn(t.a)]) : [];
    return { trous: fusion(tenir.flatMap(([a, b]) => trous(cv, a, b))), seuls };
  }
  /** Ce dont dépendent les étapes d'après : la base, les états, les motifs, l'horaire proposé et ses choix. */
  const asSig = A => [A.base, JSON.stringify(A.etats), JSON.stringify(A.motifs || {}), A.hv, JSON.stringify(A.choix)].join('|');
  /** Ce que l'assistant ajuste après « qui adapter » : la base sans les absents ni les « à revoir ». */
  const asRetenus = A => asBase(A).filter(p => (A.etats[p.employe] || 'c') === 'c');
  /** Le motif d'un « Absent·e » de l'étape 2 : congé payé tant qu'on ne l'a pas changé (05/12/2026, audit complet, part 2,
   *  B2 et A6). */
  const asMotif = (A, id) => (A.motifs && A.motifs[id]) || 'cp';
  /** Les absents dont l'absence est payée (congé, maladie : la règle du 27/11/2026, leur coût reste) : leurs services de la
   *  base sont créés, puis l'absence est posée sur la semaine. Une absence non payée ne crée rien. */
  const asPayes = (A, P) => { const eq = equipeDe(P); return new Set(Object.keys(A.etats).filter(k => A.etats[k] === 'a' && absPayee(asMotif(A, +k), eq.get(+k))).map(Number)); };
  const asAbsents = (A, P) => { const S = asPayes(A, P); return asBase(A).filter(p => S.has(p.employe)); };
  /** Le planning que l'assistant mesure aux étapes 3 et 4 : asPlanning, plus les absences payées de l'étape 2, sur la
   *  semaine entière (les services de la base et ceux déjà au planning), le jour de maladie compté depuis le début de
   *  l'incapacité (`P.suites`, la suite d'une maladie). Leur coût reste ; elles ne sont pas des présences. */
  function asPlanningAbs(A, P) {
    const Q = asPlanning(A, P), S = asPayes(A, P), sig = asSig(A);
    // L'horaire proposé s'est refait sans les absents : un service à venir, déjà au planning, d'un absent non payé n'est plus une présence.
    const np = id => A.base === 'proposition' && A.etats[id] === 'a' && !S.has(id);
    if (A.PAmemo && A.PAmemo.Q === Q && A.PAmemo.sig === sig) { return A.PAmemo.R; }
    const LA = asAbsents(A, P), au = plus(A.du, 6);
    const ligne = (J, id, emp, de, a) => { const mo = asMotif(A, emp), s = (P.suites || {})[emp];
      return { id, service: id, employe: emp, motif: mo, payee: true, jour: jourDe(J.date, mo === 'maladie' && s ? s.debut : A.du), du: A.du, au, de, a }; };
    const R = !S.size && !(Q.employes || []).some(e => np(e.id)) ? Q : Object.assign({}, Q, { jours: Q.jours.map(J0 => {
      const J = J0.date >= (P.aujourdhui || '') && (J0.services || []).some(s => np(s.employe)) ? Object.assign({}, J0, { _abs: null, services: J0.services.filter(s => !np(s.employe)) }) : J0;
      const M = LA.filter(p => p.date === J.date), D = (J.services || []).filter(s => S.has(s.employe));
      if (!M.length && !D.length) { return J; }
      return Object.assign({}, J, { _abs: null, services: [...(J.services || []), ...M.map(p => ({ id: 'aa' + p.k, employe: p.employe, de: hh(p.de), a: hh(p.a) }))],
        absences: [...(J.absences || []), ...D.map(s => ligne(J, s.id, s.employe, s.de, s.a)), ...M.map(p => ligne(J, 'aa' + p.k, p.employe, hh(p.de), hh(p.a)))] });
    }) });
    A.PAmemo = { Q, sig, R };
    return R;
  }
  /** Les propositions cochées appliquées : chaque service raccourci ou retiré. */
  function asAppliquer(L, props, coches) {
    // Dans l'ordre des propositions : une proposition peut viser une partie qu'une coupure précédente a créée.
    return (props || []).reduce((R, x, i) => !coches.has(i) ? R : R.flatMap(p => {
      if (p.k !== x.k) { return [p]; }
      // Un horaire coupé : deux services, le début et la fin ; ils ne se recoupent plus.
      if (x.coupe) { return [Object.assign({}, p, { k: p.k + '·1', a: x.c1, coupe: true }), Object.assign({}, p, { k: p.k + '·2', de: x.c2, coupe: true })]; }
      return [Object.assign({}, p, x.suppr ? { a: p.de } : { de: x.de1, a: x.a1 })];
    }).filter(p => p.a > p.de), L);
  }
  /** Un jour du planning lu, avec les services de l'assistant en plus. */
  const asJour = (J, L) => Object.assign({}, J, { _abs: null, services: [...(J.services || []), ...L.filter(p => p.date === J.date).map(p => ({ id: 'as' + p.k, employe: p.employe, de: hh(p.de), a: hh(p.a) }))] });
  /** Le bilan de la semaine : heures, coût, CA (la base des % de chaque jour), budget à la cible, heures de trop. */
  function asBilan(P, L) {
    const CJ = P.jours.map(J => calculJour(P, asJour(J, L), null)), S = f => CJ.reduce((x, c) => x + f(c), 0);
    const h = S(c => c.h), cout = S(c => c.cout), ca = S(c => c.objectif || 0), coutCa = S(c => c.objectif ? c.cout : 0), hCa = S(c => c.objectif ? c.h : 0);
    // Le coût moyen des heures payées, hors absences ; le budget en heures y ajoute les heures à 0 €/h (05/12/2026, B6).
    const hPCa = S(c => c.objectif ? c.hP : 0), cAbsCa = S(c => c.objectif ? c.coutAbs : 0);
    const moy = hPCa ? (coutCa - cAbsCa) / hPCa : 0, budget = ca ? P.budget.cible / 100 * ca : null, budgetH = heuresBudget(P, ca, cAbsCa, coutCa, hCa, hPCa);
    return { CJ, h, cout, ca, coutCa, hCa, hPCa, cAbsCa, moy, pct: ca ? coutCa / ca * 100 : null, budget, budgetH, trop: budgetH != null ? hCa - budgetH : null };
  }
  /**
   * Les propositions (pur) : tant qu'il y a des heures de trop, sur le jour le plus au-dessus de la cible, le service de
   * l'assistant qui rend le plus d'euros sans découvrir sa section : le retirer si quelqu'un de sa section est là sur
   * toutes ses heures, sinon finir plus tôt ou commencer plus tard sur les heures que d'autres tiennent (au quart d'heure,
   * une heure au moins, jamais sous la durée minimale). Chaque proposition est calculée avec les précédentes appliquées :
   * en décocher une ne découvre jamais une section. Les temps morts d'abord (29/11/2026, Sam : « vérification avec les
   * temps morts ») : `creux` {date: [[de, a]…]} (minutes, les creux habituels du jour) ; un candidat dont les heures
   * retirées tombent le plus dans un creux passe avant ; à temps mort égal, la plus ciblée (la part de ses heures retirées
   * qui est en creux), puis le plus d'euros ; pour raccourcir, le côté le plus en creux.
   * Les horaires coupés (option, `coupes` {partie, coupure, amplitude} en heures, ou null) : garder le début et la fin d'un
   * service, retirer le milieu sur un creux habituel (élargi au quart d'heure, puis jusqu'à la coupure minimale) tenu par
   * d'autres, chaque partie d'au moins `partie` heures, la journée de la personne d'au plus `amplitude` heures.
   * `cond` (l'horaire proposé, 29/12/2026) : les conditions de chacun ({seul, ouvrir, fermer, hMin, section}). Chaque service
   * compte alors dans la section de son créneau, et retirer des heures ne laisse seul·e au comptoir, à l'ouverture ou à la
   * fermeture que quelqu'un dont la fiche le permet, ni personne sous ses heures minimum. null : sans ces règles (la semaine
   * passée, la matrice).
   */
  function asPropositions(P, L0, creux, coupes, cond) {
    const eq = equipeDe(P), sec = new Map(); groupes(P, eq).forEach(([g, Ls]) => Ls.forEach(e => sec.set(e.id, g)));
    const D = DUREES(P), cible = P.budget.cible, props = [];
    const zones = (date, a, b) => ((creux || {})[date] || []).filter(([x, y]) => Math.min(b, y) > Math.max(a, x)).map(([x, y]) => [Math.max(a, x), Math.min(b, y)]);
    const mortDe = (date, a, b) => zones(date, a, b).reduce((m, [x, y]) => m + y - x, 0);
    const mortTxt = (date, a, b) => { const m = mortDe(date, a, b); return m < 15 ? '' : ` Dont ${m < 60 ? m + ' min' : fHq(m / 60)} dans un temps mort habituel (${zones(date, a, b).map(([x, y]) => hh(x) + '–' + hh(y)).join(', ')}).`; };
    let L = L0.map(p => Object.assign({}, p));
    for (let n = 0; n < 14; n++) {
      const B = asBilan(P, L); if (B.trop == null || B.trop <= 0.25) { break; }
      const jours = B.CJ.map((C, i) => [P.jours[i], C]).filter(([, C]) => C.pct != null && C.pct > cible).sort((x, y) => y[1].pct - x[1].pct);
      let best = null;
      for (const [J, C] of jours) {
        const cv = cond && sansHeures(P) ? C.sv.filter(s => asSection(cond, L, s) === 'c') : [], jc = court(J.date);
        const ouv = (P.ouvertures || {})[wd(J.date)] || (cv.length ? [Math.min(...cv.map(s => s.de)), Math.max(...cv.map(s => s.a))] : null);
        for (const p of L.filter(x => x.date === J.date)) {
          const e = eq.get(p.employe) || {}, sp = cond ? asSection(cond, L, { id: 'as' + p.k, employe: p.employe }) : null, taux = e.taux || 0;
          const g = cond ? (sp === 'c' ? 'Comptoir' : secteurNom(P, +sp.slice(1))) : sec.get(p.employe) || 'Sans poste', cpt = cond ? sp === 'c' : comptoir(e);
          if (!taux) { continue; }
          const autres = C.sv.filter(s => s.employe !== p.employe), autresSec = autres.filter(s => cond ? asSection(cond, L, s) === sp : sec.get(s.employe) === g), autresCpt = autres.filter(s => cond ? asSection(cond, L, s) === 'c' : comptoir(eq.get(s.employe) || {}));
          const secReq = !cpt || g !== 'Comptoir', hors = t => !ouv || t + 15 <= ouv[0] || t >= ouv[1];
          const peut = (s, k) => s.employe < 0 || !cond[s.employe] || cond[s.employe][k];
          const seulOk = t => { if (!cond || !cpt) { return true; } const l = autresCpt.filter(s => s.de <= t && s.a >= t + 15);
            return (l.length !== 1 || peut(l[0], 'seul')) && (!ouv || !l.length || ((t > ouv[0] || t + 15 <= ouv[0] || l.some(s => peut(s, 'ouvrir'))) && (t >= ouv[1] || t + 15 < ouv[1] || l.some(s => peut(s, 'fermer'))))); };
          const couvert = t => seulOk(t) && (!cpt || hors(t) || autresCpt.some(s => s.de <= t && s.a >= t + 15)) && (!secReq || autresSec.some(s => s.de <= t && s.a >= t + 15));
          const qui = (a, b) => [...new Set([...(cpt ? autresCpt : []), ...(secReq ? autresSec : [])].filter(s => s.de < b && s.a > a).map(s => ((eq.get(s.employe) || {}).nom || '').split(' ')[0]).filter(Boolean))];
          const lieu = cpt && !secReq ? 'le comptoir' : (cpt ? 'le comptoir et « ' + g + ' »' : '« ' + g + ' »');
          const pr = ((e.nom || '').split(' ')[0]) || 'Employé ' + p.employe;
          let c = null, t;
          let tout = true; for (t = p.de; t < p.a; t += 15) { if (!couvert(t)) { tout = false; break; } }
          if (tout) {
            const q = qui(p.de, p.a);
            c = { k: p.k, employe: p.employe, date: p.date, de: p.de, a: p.a, suppr: true, dh: (p.a - p.de) / 60, mort: mortDe(p.date, p.de, p.a), t: `${jc} : retirer le service ${deNom(pr)} (${hh(p.de)}–${hh(p.a)})`, d: (q.length ? `${q.join(', ')} ${q.length > 1 ? 'tiennent' : 'tient'} ${lieu} sur ces heures.` : `Hors de l’ouverture : ${lieu} n’en a pas besoin.`) + mortTxt(p.date, p.de, p.a) };
          } else if (p.a - p.de > D.min * 60) {
            let fin = p.a; while (fin - 15 >= p.de + D.min * 60 && couvert(fin - 15)) { fin -= 15; }
            let deb = p.de; while (deb + 15 <= p.a - D.min * 60 && couvert(deb)) { deb += 15; }
            const gF = p.a - fin, gD = deb - p.de, mF = mortDe(p.date, fin, p.a), mD = mortDe(p.date, p.de, deb);
            if (Math.max(gF, gD) >= 60) {
              // Le côté le plus en creux, puis le plus long ; une heure au moins de ce côté.
              const finir = gD < 60 || (gF >= 60 && (mF > mD || (mF === mD && gF >= gD)));
              if (finir) { const q = qui(fin, p.a); c = { k: p.k, employe: p.employe, date: p.date, de: p.de, a: p.a, de1: p.de, a1: fin, dh: gF / 60, mort: mF, t: `${pr} : finir à ${hh(fin)} au lieu de ${hh(p.a)} (${jc})`, d: (q.length ? `${q.join(', ')} ${q.length > 1 ? 'tiennent' : 'tient'} ${lieu} de ${hh(fin)} à ${hh(p.a)}` : `${lieu} n’est plus ouvert après ${hh(fin)}`) + `. Reste ${fH((fin - p.de) / 60)}.` + mortTxt(p.date, fin, p.a) }; }
              else { const q = qui(p.de, deb); c = { k: p.k, employe: p.employe, date: p.date, de: p.de, a: p.a, de1: deb, a1: p.a, dh: gD / 60, mort: mD, t: `${pr} : commencer à ${hh(deb)} au lieu de ${hh(p.de)} (${jc})`, d: (q.length ? `${q.join(', ')} ${q.length > 1 ? 'tiennent' : 'tient'} ${lieu} de ${hh(p.de)} à ${hh(deb)}` : `${lieu} n’ouvre pas avant ${hh(deb)}`) + `. Reste ${fH((p.a - deb) / 60)}.` + mortTxt(p.date, p.de, deb) }; }
            }
          }
          const cands = c ? [c] : [];
          if (coupes && !p.coupe) {
            const svP = C.sv.filter(s => s.employe === p.employe), ampl = Math.max(...svP.map(s => s.a)) - Math.min(...svP.map(s => s.de));
            const g0 = p.de + coupes.partie * 60, g1 = p.a - coupes.partie * 60, cmin = coupes.coupure * 60;
            if (ampl <= coupes.amplitude * 60) {
              for (const [x, y] of ((creux || {})[p.date] || [])) {
                let c1 = Math.max(g0, Math.floor(x / 15) * 15), c2 = Math.min(g1, Math.ceil(y / 15) * 15);
                if (c2 <= c1) { continue; }
                while (c2 - c1 < cmin) { if (c2 + 15 <= g1 && couvert(c2)) { c2 += 15; } else if (c1 - 15 >= g0 && couvert(c1 - 15)) { c1 -= 15; } else { break; } }
                if (c2 - c1 < cmin) { continue; }
                let tenu = true; for (t = c1; t < c2; t += 15) { if (!couvert(t)) { tenu = false; break; } }
                if (!tenu) { continue; }
                const q = qui(c1, c2), z = zones(p.date, c1, c2).map(([u, v]) => hh(u) + '–' + hh(v)).join(', ');
                cands.push({ k: p.k, employe: p.employe, date: p.date, de: p.de, a: p.a, coupe: true, c1, c2, dh: (c2 - c1) / 60, mort: mortDe(p.date, c1, c2),
                  t: `${jc} : horaire coupé pour ${pr} — ${hh(p.de)}–${hh(c1)} puis ${hh(c2)}–${hh(p.a)}`,
                  d: `Au lieu de ${hh(p.de)}–${hh(p.a)}. La coupure (${hh(c1)}–${hh(c2)}) couvre le temps mort habituel ${z}${q.length ? ` ; ${q.join(', ')} ${q.length > 1 ? 'tiennent' : 'tient'} ${lieu}` : ''}. Deux services au panel, de ${fHq((c1 - p.de) / 60)} et ${fHq((p.a - c2) / 60)}.` });
              }
            }
          }
          // Le plus de temps mort retiré ; à temps mort égal, la plus ciblée (la part des heures retirées en temps mort) ; puis le plus d'euros.
          // Les heures minimum de la fiche : une proposition ne fait pas passer la personne dessous.
          const hMin = cond && (cond[p.employe] || {}).hMin, hSem = hMin ? B.CJ.reduce((x, c) => x + c.sv.filter(s => s.employe === p.employe).reduce((y, s) => y + (s.a - s.de) / 60, 0), 0) : 0;
          for (const x of cands) { if (hMin && hSem - x.dh < hMin - 1e-9) { continue; } x.euros = x.dh * taux; x.cible = x.mort / (x.dh * 60); if (!best || x.mort > best.mort || (x.mort === best.mort && (x.cible > best.cible + 1e-9 || (Math.abs(x.cible - best.cible) < 1e-9 && x.euros > best.euros)))) { best = x; } }
        }
        if (best) { break; }
      }
      if (!best) { break; }
      props.push(best);
      L = asAppliquer(L, [best], new Set([0]));
    }
    return props;
  }
  function rendAssistant() {
    const A = st.as; if (!A) { return ''; }
    const P = st.PS && st.PS.du === A.du ? st.PS : null;
    const rail = `<aside class="eqp-as-rail"><h2>Assistant de la semaine</h2><span class="sub">du ${dt(A.du).getDate()} ${MOIS[dt(A.du).getMonth()]} au ${esc(long(plus(A.du, 6)).replace(/^\S+ /, '').replace(/ \d{4}$/, ''))}</span>${asEtapes().map(id => asDef(A, id)).map(([t, s], i) => {
      const n = i + 1, cl = n < A.etape ? 'fait' : n === A.etape ? 'ici' : 'apres';
      return `<${n <= A.max && n !== A.etape ? 'button type="button" data-eqp-as-etape="' + n + '"' : 'div'} class="eqp-as-et ${cl}"><i>${n < A.etape ? '✓' : n}</i><b>${t}</b><small>${s}</small></${n <= A.max && n !== A.etape ? 'button' : 'div'}>`;
    }).join('')}</aside>`;
    let corps = '', res = '', suite = 'Continuer ›', suiteOff = false;
    const id = asEtapes()[A.etape - 1];
    if (A.chargement || !P) { corps = '<div class="eqp-attente">Lecture de la semaine passée, de la matrice et du planning…</div>'; suiteOff = true; }
    else if (id === 'base') { [corps, res] = asUne(A, P); }
    else if (id === 'qui') { [corps, res] = A.base === 'proposition' ? asProposee(A, P) : asDeux(A, P); suiteOff = A.base === 'proposition' && (A.hCharge || !!A.hErr); }
    else if (id === 'chiffre') { [corps, res] = asTrois(A, P); suite = st.opts.taches ? 'Continuer ›' : 'Vérifier ›'; }
    else if (id === 'taches') { [corps, res] = asTaches(A, P); suite = 'Vérifier ›'; }
    else { [corps, res, suite, suiteOff] = asQuatre(A, P); }
    const pied = `<div class="eqp-as-pied"><span class="res">${res}</span>${A.err ? `<span class="error" role="alert">${esc(A.err)}${lienConnecter(A)}</span>` : ''}${A.etape > 1 ? '<button type="button" class="btn btn--ghost" data-eqp-as-retour="1"' + (A.occupe ? ' disabled' : '') + '>Retour</button>' : '<button type="button" class="btn btn--ghost" data-eqp-as-fermer="1">Fermer</button>'}<button type="button" class="btn btn--primary${A.occupe ? ' is-busy' : ''}" data-eqp-as-${id === 'verif' ? 'creer' : 'suite'}="1"${suiteOff || A.occupe ? ' disabled' : ''}>${A.occupe ? 'Création au panel…' : suite}</button></div>`;
    return `<div class="eqp-voile eqp-as-voile"><div class="eqp-as" role="dialog" aria-modal="true" aria-label="Assistant de la semaine" data-eqp-garde="1">${rail}<div class="eqp-as-main"><button type="button" class="eqp-fo-x eqp-as-x" data-eqp-as-fermer="1" aria-label="Fermer"${A.occupe ? ' disabled' : ''}>×</button>${corps}</div>${pied}</div></div>`;
  }
  /**
   * Le tableau de l'étape 1 (29/11/2026, variante A choisie, « éviter les badges, c'est surchargé ») : les heures prévues,
   * la fourchette de budget, le CA (N-1 × coefficient) et les grosses commandes N-1, jour par jour et pour la semaine.
   * Aucun badge : les heures en vert dans la fourchette, en rouge au-dessus. Des <span> en grille : la carte est un bouton.
   */
  function asTableau(A, P, L) {
    const Q = asPlanning(A, P), B = asBilan(Q, L), par = new Map(((A.N && A.N.jours) || []).map(x => [x.date, x]));
    const etat = (h, F) => F.h1 == null ? '' : h > F.h1 + 0.25 ? 'trop' : h >= F.h0 - 0.25 ? 'bon' : '';
    const titreF = F => `${fE(F.e0)} – ${fE(F.e1)} de personnel (${fP(Q.budget.cible)} → ${fP(Q.budget.rouge)})`;
    const fourch = F => F.h1 == null ? fE(F.e0) + '–' + fE(F.e1) : fHn(F.h0) + '–' + fHn(F.h1) + ' h';
    const cols = B.CJ.map((C, i) => {
      const J = Q.jours[i], x = par.get(J.date), cdes = (x && x.commandes) || [], F = C.objectif ? fourchette(Q, C.objectif, B.moy, C.h - C.hP, C.coutAbs) : null;
      return { J, h: C.h, ca: C.objectif || 0, F, cdes, d1: x ? x.dateN1 : null };
    });
    const FS = B.ca ? fourchette(Q, B.ca, B.moy, B.hCa - B.hPCa, B.cAbsCa) : null, cdeS = cols.reduce((a, c) => a + c.cdes.reduce((b, k) => b + k.montant, 0), 0);
    const cell = (v, cl, t) => `<span${cl ? ' class="' + cl + '"' : ''}${t ? ' title="' + esc(t) + '"' : ''}>${v}</span>`;
    const ligne = (lib, f, fS) => cell(lib, 'lib') + cols.map(f).join('') + fS;
    const caTitre = c => c.J.n1 ? `N-1 du ${long(c.J.n1.date)} : ${fE(c.J.n1.ca)} × ${String(c.J.n1.coef).replace('.', ',')}` : c.J.ca > 0 ? 'La caisse de ce jour' : 'Pas de N-1 ce jour-là : le budget du mois';
    const cdeTitre = c => c.cdes.length ? `${long(c.d1)} (l’an passé) :\n` + c.cdes.map(k => `${k.heure} · ${k.client || (k.b2b ? 'client pro' : 'client comptoir')} · ${fE(k.montant)}`).join('\n') : '';
    return `<span class="eqp-as-t">${cell('', 'th lib')}${cols.map(c => cell(esc(court(c.J.date)), 'th')).join('')}${cell('Semaine', 'th s')}
      ${ligne('Heures prévues', c => cell(fH(c.h), c.F ? etat(c.h, c.F) : ''), cell(fH(B.h), 's ' + (FS ? etat(B.h, FS) : '')))}
      ${ligne('Budget', c => c.F ? cell(fourch(c.F), '', titreF(c.F)) : cell('—', 'mu'), FS ? cell(fourch(FS), 's', titreF(FS)) : cell('—', 's mu'))}
      ${ligne('CA (' + coefTxt(A.N) + ')', c => c.ca ? cell(fE(c.ca), c.J.n1 ? '' : 'mu', caTitre(c)) : cell('—', 'mu'), cell(B.ca ? fE(B.ca) : '—', 's', coefTitre(A.N)))}
      ${ligne('Commandes N-1', c => c.cdes.length ? cell(fE(c.cdes.reduce((a, k) => a + k.montant, 0)), 'cde', cdeTitre(c)) : cell('·', 'mu'), cell(cdeS ? fE(cdeS) : '·', 's ' + (cdeS ? 'cde' : 'mu'), A.N ? 'Les tickets de ' + fE(A.N.seuilCommande || 250) + ' et plus du même jour l’an passé, pour info : rien n’est retiré du CA' : ''))}</span>`;
  }
  /** 1 — Partir de quoi ? */
  function asUne(A, P) {
    const deja = P.jours.reduce((x, J) => x + (J.services || []).length, 0);
    const jours = L => { const B = asBilan(P, L); return `<span class="eqp-as-jours">${B.CJ.map((C, i) => `<span>${esc(court(P.jours[i].date))}<b>${fH(C.h)}</b>${C.pct != null && C.h ? marq(P, C.pct) : '<span class="eqp-tiret">—</span>'}</span>`).join('')}</span>`; };
    const hL = L => fHn(L.reduce((x, p) => x + (p.a - p.de) / 60, 0));
    const R = A.R, G = A.G, LR = R ? asBase(Object.assign({}, A, { base: 'recopie' })) : [], LG = G ? asBase(Object.assign({}, A, { base: 'matrice' })) : [];
    const carte = (k, t, k2, d, extra, off) => `<button type="button" class="eqp-as-c${A.base === k ? ' on' : ''}" data-eqp-as-base="${k}"${off ? ' disabled' : ''}><span class="eqp-as-r"></span><span class="t">${t}</span><span class="k">${k2}</span><span class="d">${d}</span>${extra || ''}</button>`;
    // L'horaire proposé (29/12/2026) : ce qu'il contient, ce qui reste vide, les fiches qui n'ont rien dit.
    const H = A.H, LH = H ? asBase(Object.assign({}, A, { base: 'proposition' })) : [], sv = n => `${n} service${n > 1 ? 's' : ''}`;
    const carteH = carte('proposition', 'Proposer un horaire', H && !H.motif ? `${sv(LH.length)} · ${hL(LH)} h · ${new Set(LH.map(p => p.employe)).size} personnes` : '—',
      !H ? 'L’horaire ne se calcule pas : ' + esc(A.Herr || '—') : H.motif ? 'Rien à proposer : ' + esc(H.motif) + '.' : `Construit sur le CA de chaque jour et la fiche de chacun : ses jours, ses heures, seul·e ou non au comptoir.${H.trous.length ? ` ${H.trous.length} créneau${H.trous.length > 1 ? 'x' : ''} sans personne, à voir à l’étape suivante.` : ''}${(H.feries || []).map(f => ` ${asJourDit(f.date)} est férié : à l’étape suivante, dites si vous fermez.`).join('')}${asFiches(H)}`, '', !H || !!H.motif);
    const corps = `<p class="eqp-as-q">${st.opts.proposition ? 'Partir de quoi ?' : 'Reprendre la semaine passée ?'}</p><p class="eqp-as-qs">${deja ? `La semaine porte déjà ${deja} service${deja > 1 ? 's' : ''} : ils restent tels quels ; l’assistant ajoute ce qui manque.` : 'La semaine est vide.'} L’assistant part d’une base, puis vous aide à l’ajuster au chiffre prévu. Rien n’est écrit au panel avant la dernière étape.</p>
      <div class="eqp-as-choix">
        ${!st.opts.proposition ? '' : carteH}
        ${carte('recopie', R ? `Oui, reprendre la semaine du ${dt(R.source.du).getDate()} au ${esc(long(R.source.au).replace(/^\S+ /, '').replace(/ \d{4}$/, ''))}` : 'Oui, reprendre la semaine passée', R ? `${LR.length} service${LR.length > 1 ? 's' : ''} · ${hL(LR)} h · ${new Set(LR.map(p => p.employe)).size} personnes` : '—',
          R ? `Chacun garde ses jours et ses heures, sept jours plus tard.${R.ecartes.length ? ' ' + R.ecartes.length + ' écarté' + (R.ecartes.length > 1 ? 's' : '') + ' (déjà au planning, chevauche, plus dans l’équipe).' : ''}` : 'Impossible de lire la semaine passée : ' + esc(A.Rerr || '—'), R && LR.length ? (asPlanning(A, P).chiffre === 'n1' ? asTableau(A, P, LR) : jours(LR)) : '', !R || !LR.length)}
        ${!st.opts.matrice ? '' : carte('matrice', 'Non, partir de la matrice A B C D', G ? `${LG.length} service${LG.length > 1 ? 's' : ''} · ${hL(LG)} h` : '—', G ? `Le shift maker : la semaine ${G.cycle || ''} du roulement, matin ou après-midi selon la lettre de chacun.${(G.sansLettre || []).length ? ' Sans lettre, à placer ensuite : ' + esc(G.sansLettre.map(x => x.nom.split(' ')[0]).join(', ')) + '.' : ''}` : 'La matrice n’est pas lisible : ' + esc(A.Gerr || '—'), '', !G || !LG.length)}
        ${carte('vide', 'Non, partir d’une semaine vide', '0 service', 'Vous placez chacun vous-même, jour par jour, personne par personne, en tirant sa ligne.', '', false)}
      </div>`;
    return [corps, asPied(A, P, asBase(A))];
  }
  /** « Vendredi 1 janvier ». */
  const asJourDit = d => JOURS[dt(d).getDay()].replace(/^./, c => c.toUpperCase()) + ' ' + dt(d).getDate() + ' ' + MOIS[dt(d).getMonth()];
  /** Les fiches qui n'ont rien dit, et les personnes sans poste : pourquoi l'horaire les traite ainsi. */
  const asFiches = H => { const n = H.fiches.vides.length, ill = H.fiches.illisibles || [], liste = L => esc(L.length > 1 ? L.slice(0, -1).join(', ') + ' et ' + L[L.length - 1] : L[0] || '');
    return `${n ? ` ${n === 1 ? 'Une fiche ne dit rien' : n + ' fiches sur ' + H.fiches.total + ' ne disent rien'} (${liste(H.fiches.vides)}) : libre partout, mais jamais seul·e au comptoir.` : ''}${ill.length ? ` ${ill.length > 1 ? 'Des fiches ne se lisent pas' : 'Une fiche ne se lit pas'} (${liste(ill)}) : pas ${ill.length > 1 ? 'placés' : 'placé·e'}. Ouvrez l’onglet « Horaire » de ${ill.length > 1 ? 'leurs fiches' : 'sa fiche'} et enregistrez de nouveau.` : ''}${H.sansPoste.length ? ` Sans poste au comptoir ni en production, pas ${H.sansPoste.length > 1 ? 'placés' : 'placé·e'} : ${liste(H.sansPoste)}.` : ''}`; };
  /** 2 — L'horaire proposé (29/12/2026) : qui travaille quand, ce qui reste vide et pourquoi, ce qui est « à éviter ». */
  function asProposee(A, P) {
    const L = asBase(A), H = A.H, eq = equipeDe(P), Q = asPlanningAbs(A, P), B = asBilan(Q, asRetenus(A)), Lr = asRetenus(A), LA = asAbsents(A, P);
    const gens = (P.employes || []).filter(e => e.actif !== false || L.some(p => p.employe === e.id)), souhait = new Set(H.souhaits.map(s => s.employe + s.date));
    const deux = (cl, de, a, t) => `<span class="${cl}"${t ? ` title="${esc(t)}"` : ''}><i>${hh(de)}</i><i>${hh(a)}</i></span>`, heure = (de, a) => fHn((a - de) / 60) + ' h';
    const veut = id => { const c = H.conditions[id]; if (!c) { return ''; } const f = x => fHn(x); return c.hMin != null && c.hMax != null ? ` · veut ${f(c.hMin)}–${f(c.hMax)}` : c.hMin != null ? ` · veut ${f(c.hMin)} au moins` : c.hMax != null ? ` · ${f(c.hMax)} au plus` : ''; };
    const ligne = e => {
      const s = A.etats[e.id] || 'c', mes = L.filter(p => p.employe === e.id), deja = P.jours.map(J => (J.services || []).filter(x => x.employe === e.id));
      const h = mes.reduce((x, p) => x + (p.a - p.de) / 60, 0) + deja.flat().reduce((x, d) => x + (mn(d.a) - mn(d.de)) / 60, 0);
      const cases = P.jours.map((J, i) => { const p = mes.find(x => x.date === J.date), d = deja[i][0];
        return p ? deux((p.de < 720 ? 'm' : 'a') + (s !== 'a' && souhait.has(e.id + J.date) ? ' so' : ''), p.de, p.a, heure(p.de, p.a)) : d ? deux('deja', mn(d.de), mn(d.a), 'Déjà au planning, gardé tel quel') : '<span>—</span>'; }).join('');
      const motif = s === 'a' ? `<select class="input eqp-as-motif" data-eqp-as-motif="${e.id}" aria-label="Motif de l’absence">${Object.entries(ABS_MOTIFS).map(([k, m]) => `<option value="${k}"${asMotif(A, e.id) === k ? ' selected' : ''}>${esc(m.nom)}${absPayee(k, e) ? '' : ' (non payée)'}</option>`).join('')}</select>` : '';
      return `<div class="eqp-as-p${s === 'a' ? ' abs' : ''}"><span class="eqp-av">${esc(ini(e.nom))}</span><span class="nm"><b>${esc(e.nom)}</b><small>${h ? fHn(h) + ' h' : 'rien de proposé'}${veut(e.id)}</small>${motif}</span><div class="eqp-as-sem">${cases}</div>
        <span class="eqp-as-seg">${[['c', mes.length ? 'Comme proposé' : 'Rien', ''], ['a', 'Absent·e', 'abs'], ['r', 'À revoir', 'rev']].map(([v, l, cl]) => `<button type="button" class="${s === v ? 'on ' + cl : ''}" data-eqp-as-etat="${v}" data-emp="${e.id}">${l}</button>`).join('')}</span></div>`;
    };
    // Les créneaux sans personne : une ligne de plus dès qu'un jour en a deux.
    const vides = H.trous.filter(t => !A.choix[t.cle]), parJour = P.jours.map(J => vides.filter(t => t.date === J.date)), nL = Math.max(0, ...parJour.map(x => x.length)), sect = L => [...new Set(L.map(t => t.sectionNom))].join(', ');
    const personne = Array.from({ length: nL }, (_, k) => { const r = parJour.map(x => x[k]);
      return `<div class="eqp-as-p"><span></span><span class="nm"><b class="ko">Personne</b><small>${esc(sect(r.filter(Boolean)))} à couvrir</small></span><div class="eqp-as-sem">${r.map(t => t ? deux('ko', mn(t.de), mn(t.a), t.sectionNom) : '<span class="nu"></span>').join('')}</div><span></span></div>`; }).join('');
    // Les totaux du jour : les heures dans la fourchette du budget en vert, au-dessus en rouge (comme l'étape 1).
    const F = B.CJ.map(C => C.objectif ? fourchette(Q, C.objectif, B.moy, C.h - C.hP, C.coutAbs) : null), FS = B.ca ? fourchette(Q, B.ca, B.moy, B.hCa - B.hPCa, B.cAbsCa) : null;
    const etat = (h, f) => !f || f.h1 == null ? '' : h > f.h1 + 0.25 ? 'trop' : h >= f.h0 - 0.25 ? 'bon' : '';
    const bud = f => !f ? '—' : f.h1 == null ? fE(f.e0) : fHn(f.h0) + '–' + fHn(f.h1);
    const tot = (lib, cases, fin) => `<div class="eqp-as-p tt"><span></span><span class="nm"><small>${lib}</small></span><div class="eqp-as-sem">${cases.join('')}</div><span class="fin">${fin}</span></div>`;
    const totaux = tot('Heures', B.CJ.map((C, i) => `<span class="${etat(C.h, F[i])}">${fHn(C.h)} h</span>`), `<span class="${etat(B.hCa, FS)}">${fHn(B.h)} h</span>`)
      + tot('Budget', F.map(f => `<span class="mu">${bud(f)}</span>`), FS ? bud(FS) + (FS.h1 != null ? ' h' : '') : '—')
      + tot('CA prévu', B.CJ.map(C => `<span class="mu">${C.objectif ? fE(C.objectif) : '—'}</span>`), B.ca ? fE(B.ca) : '—');
    const jourDit = d => JOURS[dt(d).getDay()].replace(/^./, c => c.toUpperCase()), quoi = t => `${jourDit(t.date)} ${esc(t.de)}–${esc(t.a)}, ${esc(t.sectionNom)}`;
    const trou = t => {
      const id = A.choix[t.cle];
      if (id) { return `<div class="eqp-as-tr"><span><b>${quoi(t)} : ${esc((eq.get(id) || {}).nom || '')}, choisi·e par vous.</b></span><button type="button" class="btn btn--sm" data-eqp-as-dechoisir="${esc(t.cle)}">Retirer</button></div>`; }
      const C = asChoix(A, t);
      return `<div class="eqp-as-tr"><span><b class="ko">${quoi(t)} : personne${t.role === 'renfort' ? ' en renfort' : ''}.</b> ${esc(t.pourquoi)}</span>${!C.length ? '' : A.choisir === t.cle
        ? `<select class="input" data-eqp-as-choisi="${esc(t.cle)}" aria-label="Qui pour ce créneau ?"><option value="">Choisir…</option>${C.map(c => `<option value="${c.id}">${esc(c.nom)}${c.dit ? ' (' + esc(c.dit) + ')' : ''}</option>`).join('')}</select>`
        : `<button type="button" class="btn btn--sm" data-eqp-as-choisir="${esc(t.cle)}">Choisir quelqu’un</button>`}</div>`;
    };
    // Un jour férié : le calcul ne sait pas si le magasin ouvre, il le demande.
    const feries = (A.H0.feries || []).map(f => { const off = A.fermes.has(f.date); return `<div class="eqp-as-tr"><span><b>${asJourDit(f.date)}, férié (${esc(f.nom)}) :</b> ${off ? 'magasin fermé, rien de proposé.' : 'horaire proposé comme si le magasin ouvrait.'}</span><button type="button" class="btn btn--sm" data-eqp-as-ferme="${f.date}">${off ? 'Le magasin ouvre' : 'Le magasin ferme'}</button></div>`; }).join('');
    // « À revoir » n'est pas créé : ce que ses services laissent au comptoir se dit tout de suite.
    const Lrev = L.filter(p => A.etats[p.employe] === 'r'), nomDe = id => esc(((eq.get(id) || {}).nom || '').split(' ')[0]);
    const revoir = B.CJ.map((C, i) => { const d = P.jours[i].date, R = Lrev.filter(p => p.date === d && p.section === 'c'); if (!R.length) { return ''; }
      const K = asComptoir(A, P, Lr, C, d), dans = (a, b) => R.some(p => p.de < b && p.a > a), T = K.trous.filter(([a, b]) => dans(a, b)), S = K.seuls.filter(s => dans(s.de, s.a)), qui = [...new Set(R.map(p => nomDe(p.employe)))].join(', ');
      return [...T.map(([a, b]) => `<b class="ko">${asJourDit(d)} ${hh(a)}–${hh(b)} : personne au comptoir</b> tant que ${qui} est à revoir.`), ...S.map(s => `<b class="ko">${asJourDit(d)} ${hh(s.de)}–${hh(s.a)} : ${nomDe(s.employe)} seul·e au comptoir</b> tant que ${qui} est à revoir ; sa fiche ne le permet pas.`)].map(x => `<div class="eqp-as-tr"><span>${x}</span></div>`).join(''); }).join('');
    const note = asFiches(H).trim(), abs = gens.filter(e => A.etats[e.id] === 'a'), rev = gens.filter(e => A.etats[e.id] === 'r'), noms = X => X.map(e => '<b>' + esc(e.nom.split(' ')[0]) + '</b>').join(', ');
    const corps = `<div class="eqp-as-ho"${A.hCharge ? ' aria-busy="true"' : ''}><p class="eqp-as-q">L’horaire proposé</p><p class="eqp-as-qs">${A.hCharge ? 'L’horaire se refait…' : 'Selon le CA de chaque jour, les postes à tenir et la fiche de chacun. Marquez un absent : l’horaire se refait.'}</p>
      ${A.hErr ? `<div class="eqp-err">L’horaire ne s’est pas refait : ${esc(A.hErr)} <button type="button" class="linklike" data-eqp-as-refaire="1">Réessayer</button></div>` : ''}
      <div class="eqp-as-pers"><div class="eqp-as-tete"><span></span><span>Personne</span><span class="j">${P.jours.map(J => `<span>${esc(court(J.date))}</span>`).join('')}</span><span>Cette semaine</span></div>${personne}${gens.map(ligne).join('')}${totaux}</div>
      ${feries}${H.trous.map(trou).join('')}${revoir}${H.souhaits.filter(s => A.etats[s.employe] !== 'a').map(s => `<div class="eqp-as-tr"><span><b class="so">${esc(s.nom)}, ${esc(s.quand)} : « à éviter ».</b> ${esc(s.dit)}</span></div>`).join('')}
      ${note ? `<p class="eqp-note" style="margin-top:10px">${note}</p>` : ''}</div>`;
    return [corps, [abs.length ? noms(abs) + ' absent' + (abs.length > 1 ? 's' : '') : '', rev.length ? noms(rev) + ' à revoir' : '', `<b>${Lr.length}</b> service${Lr.length > 1 ? 's' : ''} · ${fHn(Lr.reduce((x, p) => x + (p.a - p.de) / 60, 0))} h à créer`, B.pct != null ? `${fE(B.coutCa)}, soit ${fP(B.pct)} du CA prévu` : '', LA.length ? `${fHn(LA.reduce((x, p) => x + (p.a - p.de) / 60, 0))} h d’absence payée` : ''].filter(Boolean).join(' · ')];
  }
  /** 2 — Qui adapter ? */
  function asDeux(A, P) {
    const L = asBase(A), eq = equipeDe(P);
    const gens = (P.employes || []).filter(e => e.actif !== false || L.some(p => p.employe === e.id));
    const ligne = e => {
      const s = A.etats[e.id] || 'c', mes = L.filter(p => p.employe === e.id), h = mes.reduce((x, p) => x + (p.a - p.de) / 60, 0);
      const deja = P.jours.map(J => (J.services || []).filter(x => x.employe === e.id));
      const cases = P.jours.map((J, i) => { const p = mes.find(x => x.date === J.date), d0 = deja[i][0]; return p ? `<span class="${p.de < 12 * 60 ? 'm' : 'a'}" title="${hh(p.de)}–${hh(p.a)}">${fHn((p.a - p.de) / 60)} h</span>` : d0 ? `<span class="deja" title="Déjà au planning : ${esc(d0.de)}–${esc(d0.a)}">✓</span>` : '<span>—</span>'; }).join('');
      // Absent·e : le motif (05/12/2026, audit complet, part 2, A6) ; payée, ses services sont créés et l'absence posée.
      const motif = s === 'a' ? `<select class="input eqp-as-motif" data-eqp-as-motif="${e.id}" aria-label="Motif de l’absence">${Object.entries(ABS_MOTIFS).map(([k, m]) => `<option value="${k}"${asMotif(A, e.id) === k ? ' selected' : ''}>${esc(m.nom)}${absPayee(k, e) ? '' : ' (non payée)'}</option>`).join('')}</select>` : '';
      return `<div class="eqp-as-p${s === 'a' ? ' abs' : ''}"><span class="eqp-av">${esc(ini(e.nom))}</span><span class="nm"><b>${esc(e.nom)}</b>${lettreChip(e)}<small>${esc((e.postes || []).map(x => x.nom).join(', ') || 'aucun poste')} · ${mes.length ? fHn(h) + ' h proposées' : 'rien de proposé'}</small>${motif}</span><div class="eqp-as-sem">${cases}</div>
        <span class="eqp-as-seg">${[['c', mes.length ? 'Comme proposé' : 'Rien', ''], ['a', 'Absent·e', 'abs'], ['r', 'À revoir', 'rev']].map(([v, l, cl]) => `<button type="button" class="${s === v ? 'on ' + cl : ''}" data-eqp-as-etat="${v}" data-emp="${e.id}">${l}</button>`).join('')}</span></div>`;
    };
    const abs = gens.filter(e => A.etats[e.id] === 'a'), rev = gens.filter(e => A.etats[e.id] === 'r'), Lr = asRetenus(A), LA = asAbsents(A, P);
    const corps = `<p class="eqp-as-q">Qui adapter ?</p><p class="eqp-as-qs">La semaine proposée, personne par personne. Un absent payé (congé, maladie) garde ses services, l’absence posée dessus : son coût reste. Non payé, rien n’est créé. « À revoir » n’est pas créé : sa fenêtre s’ouvre après la création, pour placer ses jours à la main.</p>
      <div class="eqp-as-pers"><div class="eqp-as-tete"><span></span><span>Personne</span><span class="j">${P.jours.map(J => `<span>${esc(court(J.date))}</span>`).join('')}</span><span>Cette semaine</span></div>${gens.map(ligne).join('')}</div>
      <p class="eqp-note" style="margin-top:10px">Beige : le matin ; rose : l’après-midi ; ✓ : déjà au planning (gardé tel quel).</p>`;
    return [corps, [abs.length ? abs.map(e => '<b>' + esc(e.nom.split(' ')[0]) + '</b>').join(', ') + ' absent' + (abs.length > 1 ? 's' : '') : '', rev.length ? rev.map(e => '<b>' + esc(e.nom.split(' ')[0]) + '</b>').join(', ') + ' à revoir' : '', `${Lr.length} service${Lr.length > 1 ? 's' : ''} · ${fHn(Lr.reduce((x, p) => x + (p.a - p.de) / 60, 0))} h à créer`, LA.length ? `${fHn(LA.reduce((x, p) => x + (p.a - p.de) / 60, 0))} h d’absence payée` : ''].filter(Boolean).join(' · ')];
  }
  /** 3 — Le chiffre : le budget, les heures de trop, les propositions. */
  function asTrois(A, P) {
    P = asPlanningAbs(A, P);
    const L = asRetenus(A), B0 = asBilan(P, L), L1 = asAppliquer(L, A.props, A.coches), B1 = asBilan(P, L1), c = String(P.budget.cible).replace('.', ',');
    const src = P.chiffre === 'n1' ? `(<span title="${esc(coefTitre(A.N))}">${coefTxt(A.N)}</span>)` : '(comptoir + B2B)';
    let msg;
    if (!B0.ca) { msg = `<div class="eqp-as-msg calme"><span class="big">—<small>pas de CA</small></span><p>Pas de CA planifié pour cette semaine : le budget d’heures ne se calcule pas. Vérifiez l’objectif du mois au Résultat.</p></div>`; }
    else if (B0.trop > 0.25) { msg = `<div class="eqp-as-msg"><span class="big">${fHn(B0.trop)} h<small>de trop</small></span><p>Le chiffre d’affaires planifié est de <b>${fE(B0.ca)}</b> ${src}. À ${c} %, le personnel peut coûter <b>${fE(B0.budget)}</b>${B0.cAbsCa ? ' dont ' + fE(B0.cAbsCa) + ' d’absences payées' : ''}, soit <b>${fHn(B0.budgetH)} h</b> au coût moyen des heures payées (${fEh(B0.moy)}). La semaine en compte <b>${fHn(B0.hCa)} h</b> pour ${fE(B0.coutCa)} : ${marq(P, B0.pct)} — il y a <b>${fHn(B0.trop)} h de trop</b>.</p></div>`; }
    else { msg = `<div class="eqp-as-msg ok"><span class="big">${fHn(-B0.trop)} h<small>encore possibles</small></span><p>Le chiffre d’affaires planifié est de <b>${fE(B0.ca)}</b> ${src}. À ${c} %, le personnel peut coûter <b>${fE(B0.budget)}</b>${B0.cAbsCa ? ' dont ' + fE(B0.cAbsCa) + ' d’absences payées' : ''}, soit <b>${fHn(B0.budgetH)} h</b> au coût moyen des heures payées (${fEh(B0.moy)}). La semaine en compte <b>${fHn(B0.hCa)} h</b> : ${marq(P, B0.pct)} — dans la cible.</p></div>`; }
    const props = A.props || [];
    const liste = props.length ? props.map((x, i) => `<button type="button" class="eqp-as-prop${A.coches.has(i) ? ' on' : ''}" data-eqp-as-prop="${i}" aria-pressed="${A.coches.has(i)}"><span class="eqp-as-cb"></span><span class="t">${esc(x.t)}</span><span class="g">−${fHn(x.dh)} h<small>−${fE(x.euros)}</small></span><span class="d">${esc(x.d)}</span></button>`).join('')
      : `<p class="eqp-note">${B0.trop > 0.25 ? 'Aucune proposition sûre : chaque service restant est seul à tenir sa section sur ses heures. Ajustez à la main après la création, dans la fenêtre d’un service.' : 'Rien à retirer.'}</p>`;
    const nC = props.filter((_, i) => A.coches.has(i)), dh = nC.reduce((x, p) => x + p.dh, 0), de = nC.reduce((x, p) => x + p.euros, 0);
    const bilan = props.length ? `<div class="eqp-as-bilan">Avec ${nC.length} proposition${nC.length > 1 ? 's' : ''} cochée${nC.length > 1 ? 's' : ''} : <b>−${fHn(dh)} h</b> · <b>−${fE(de)}</b> → ${B1.pct != null ? marq(P, B1.pct) : '—'} · ${B1.trop > 0.25 ? 'il reste <b>' + fHn(B1.trop) + ' h</b> de trop' : '<b>dans la cible</b>'}</div>` : '';
    // Le budget d'un jour : ses heures à 0 €/h, plus la cible moins ses absences payées au coût moyen des heures payées (B6).
    const bhJ = C => C.objectif && B1.moy ? (C.h - C.hP) + Math.max(0, P.budget.cible / 100 * C.objectif - C.coutAbs) / B1.moy : null;
    const max = Math.max(1, ...B0.CJ.map(C => C.h), ...B1.CJ.map(C => bhJ(C) || 0)) * 1.05, w = v => (v / max * 100).toFixed(1) + '%';
    const jours = B1.CJ.map((C, i) => { const bh = bhJ(C), ec = bh != null ? C.h - bh : null;
      return `<div class="eqp-as-jl"><span>${esc(court(P.jours[i].date))}</span><span class="barre"><i style="width:${w(C.h)}"></i>${bh != null ? `<em style="left:${w(bh)}" title="budget ${fHn(bh)} h"></em>` : ''}</span><span class="v${ec != null && ec > 1 ? ' trop' : ' bon'}">${ec != null ? (ec > 0 ? '+' : '−') + fHn(Math.abs(ec)) + ' h' : '—'}<small>${fHn(C.h)}${bh != null ? ' / ' + fHn(bh) : ''} h</small></span></div>`; }).join('');
    const corps = `${msg}<div class="eqp-as-cols"><div><p class="eqp-as-h">Où les retirer · des propositions, à cocher</p>${liste}${bilan}</div>
      <div><p class="eqp-as-h">Jour par jour · heures et budget à ${c} %</p><div class="eqp-as-jt">${jours}</div><p class="eqp-note" style="margin-top:8px">La barre : les heures avec les propositions cochées ; le trait vert : le budget du jour. Les propositions ne touchent que ce que l’assistant crée, jamais ce qui est déjà au planning.</p></div></div>`;
    return [corps, `${fHn(B0.hCa || B0.h)} h → <b>${fHn(B1.hCa || B1.h)} h</b>${B0.pct != null ? ` · ${fP(B0.pct)} → <b>${fP(B1.pct)}</b>` : ''}`];
  }
  /** 4 — Vérifier et créer. */
  function asQuatre(A, P) {
    const LA = asAbsents(A, P), Sp = asPayes(A, P), P0 = P;
    P = asPlanningAbs(A, P);
    const L = asAppliquer(asRetenus(A), A.props, A.coches), B = asBilan(P, L), eq = equipeDe(P), nT = L.length + LA.length;
    const longs = L.filter(p => { const h = horsDuree(P, p.de, p.a); return h && !(p.coupe && h === 'court'); });   // une partie d'horaire coupé n'est pas « trop courte »
    const absNp = Object.keys(A.etats).filter(k => A.etats[k] === 'a' && !Sp.has(+k)).map(k => (eq.get(+k) || {}).nom).filter(Boolean);
    const dejaNp = A.base === 'proposition' ? [...eq.values()].filter(e => A.etats[e.id] === 'a' && !Sp.has(e.id) && P0.jours.some(J => J.date >= (P0.aujourdhui || '') && (J.services || []).some(s => s.employe === e.id))).map(e => e.nom) : [];
    const absP = [...Sp].filter(k => eq.get(k)).map(k => eq.get(k).nom + ' (' + ABS_MOTIFS[asMotif(A, k)].nom.toLowerCase() + ')'), rev = Object.keys(A.etats).filter(k => A.etats[k] === 'r').map(k => (eq.get(+k) || {}).nom).filter(Boolean);
    const lignes = B.CJ.map((C, i) => { const K = A.base === 'proposition' ? asComptoir(A, P, L, C, P.jours[i].date) : null, cpt = K ? { trous: K.trous } : C.lin.find(l => l.comptoir), vides = C.lin.filter(l => !l.comptoir && l.vide && C.sv.length);
      return `<tr><td>${esc(court(P.jours[i].date))}</td><td class="num">${C.presents}</td><td class="num">${fH(C.h)}</td><td>${C.pct != null && C.h ? marq(P, C.pct) : '—'}</td><td>${C.sv.length && ((cpt && cpt.trous.length) || (K && K.seuls.length)) ? [...cpt.trous.map(([a, b]) => `<span class="eqp-as-ko"${K ? ' title="Personne au comptoir"' : ''}>${hc(a)}–${hc(b)}</span>`), ...(K ? K.seuls : []).map(s => `<span class="eqp-as-ko" title="Sa fiche ne permet pas d’être seul·e au comptoir">${esc(((eq.get(s.employe) || {}).nom || '').split(' ')[0])} seul·e ${hc(s.de)}–${hc(s.a)}</span>`)].join(', ') : (C.sv.length ? '<span class="eqp-as-ok">✓</span>' : '—')}</td><td>${vides.length ? vides.map(l => `<span class="eqp-as-ko">${esc(l.nom)}</span>`).join(', ') : (C.sv.length ? '<span class="eqp-as-ok">✓</span>' : '—')}</td></tr>`; }).join('');
    const R = A.res;
    const corps = `<p class="eqp-as-q">Vérifier et créer</p><p class="eqp-as-qs">La semaine telle qu’elle sera au panel : ce qui y est déjà, et les ${nT} service${nT > 1 ? 's' : ''} que l’assistant va créer.</p>
      <div class="eqp-as-verif"><div class="eqp-as-kpi"><span>Budget de la semaine</span><b>${B.pct != null ? marq(P, B.pct) : '—'}</b><em>${fE(B.coutCa)} pour ${fE(B.ca)} de CA</em></div><div class="eqp-as-kpi"><span>Heures</span><b>${fH(B.h)}</b><em>${B.trop != null ? (B.trop > 0.25 ? fHn(B.trop) + ' h au-dessus du budget' : 'dans le budget') : '—'}</em></div>
        <div class="eqp-as-kpi"><span>Durées</span><b>${longs.length ? longs.length + ' hors de ' + fHn(DUREES(P).min) + '–' + fHn(DUREES(P).max) + ' h' : '<span class="eqp-as-ok">✓</span> toutes'}</b><em>${longs.length ? esc(longs.slice(0, 3).map(p => ((eq.get(p.employe) || {}).nom || '').split(' ')[0] + ' ' + court(p.date)).join(', ')) : 'entre ' + fHn(DUREES(P).min) + ' et ' + fHn(DUREES(P).max) + ' h'}</em></div></div>
      <table class="eqp-as-tab"><thead><tr><th>Jour</th><th class="num">Pers.</th><th class="num">Heures</th><th>Budget</th><th>Comptoir</th><th>Secteurs</th></tr></thead><tbody>${lignes}</tbody></table>
      ${absP.length || absNp.length || rev.length ? `<p class="eqp-note" style="margin-top:10px">${absP.length ? 'Absence payée posée sur la semaine (ses services créés, son coût reste) : ' + esc(absP.join(', ')) + '. ' : ''}${absNp.length ? 'Absence non payée, rien n’est créé : ' + esc(absNp.join(', ')) + '. ' : ''}${dejaNp.length ? 'Déjà au planning cette semaine, à retirer par « Absence ou congé » : ' + esc(dejaNp.join(', ')) + '. ' : ''}${rev.length ? 'À revoir : la fenêtre ' + esc(deNom(rev[0].split(' ')[0])) + ' s’ouvre après la création, pour placer ses jours à la main' + (rev.length > 1 ? ', puis les autres (' + esc(rev.slice(1).map(x => x.split(' ')[0]).join(', ')) + ')' : '') + '.' : ''}</p>` : ''}
      ${R && R.echecs && R.echecs.length ? `<div class="eqp-err">${R.crees} créé${R.crees > 1 ? 's' : ''} ; refusés par le panel : ${esc(R.echecs.map(x => x.nom.split(' ')[0] + ' ' + x.date.slice(5) + ' ' + x.de + '–' + x.a + ' (' + x.motif + ')').join(' ; '))}${R.arret ? ' — ' + esc(R.arret) : ''}</div>` : ''}`;
    const nA = Sp.size, hT = [...L, ...LA].reduce((x, p) => x + (p.a - p.de) / 60, 0);
    return [corps, `<b>${nT}</b> service${nT > 1 ? 's' : ''} à créer · ${fHn(hT)} h${nA ? ' · ' + nA + ' absence' + (nA > 1 ? 's' : '') + ' à poser' : ''}`, nT ? `Créer ${nT} service${nT > 1 ? 's' : ''} au panel` + (nA ? ' et poser ' + (nA > 1 ? 'les absences' : 'l’absence') : '') : (nA ? 'Poser ' + (nA > 1 ? 'les absences' : 'l’absence') : rev.length ? 'Placer ' + rev[0].split(' ')[0] + ' ›' : 'Rien à créer'), !nT && !nA && !rev.length];
  }
  /** Passer d'une étape à l'autre ; en entrant au chiffre, les propositions se recalculent si la base ou les états ont changé. */
  function asAller(n) {
    const A = st.as; if (!A || A.occupe) { return; }
    const P = st.PS && st.PS.du === A.du ? st.PS : null; if (!P) { return; }
    if (n >= 3) { const sig = asSig(A); if (sig !== A.sig || !A.props) { A.props = asPropositions(asPlanningAbs(A, P), asRetenus(A), A.N ? Object.fromEntries(A.N.jours.map(x => [x.date, x.creux || []])) : null, st.opts.coupes ? coupesDe() : null, A.base === 'proposition' ? A.H.conditions : null); A.coches = new Set(A.props.map((_, i) => i)); A.sig = sig; } }
    A.etape = n; A.max = Math.max(A.max, n); A.err = null; rendre();
  }
  function asCreer() {
    const A = st.as; if (!A || A.occupe) { return; }
    const P = st.PS && st.PS.du === A.du ? st.PS : null; if (!P) { return; }
    const L = asAppliquer(asRetenus(A), A.props, A.coches).sort((x, y) => x.date.localeCompare(y.date) || x.de - y.de);
    // Les absents payés (05/12/2026, audit complet, part 2, B2 et A6) : leurs services sont créés avec les autres, puis
    // l'absence est posée sur la semaine, une personne après l'autre, par la route des absences (compte du magasin).
    const LA = asAbsents(A, P), Sp = [...asPayes(A, P)], eq = equipeDe(P), tout = [...L, ...LA].sort((x, y) => x.date.localeCompare(y.date) || x.de - y.de);
    const rev = Object.keys(A.etats).filter(k => A.etats[k] === 'r').map(Number);
    const ouvrirRev = () => { if (rev.length) { const J = P.jours.find(x => x.objectif) || P.jours[0]; st.edSection = null; st.ouvrir = { mode: 'modal', employe: rev[0], date: J.date, suivre: true }; } };
    const poser = () => Sp.reduce((pr, id) => pr.then(R => envoyerMagasin('POST', '/dashboard/equipe/absence', { employe: id, du: A.du, au: plus(A.du, 6), motif: asMotif(A, id), certificat: false, remplacements: [] })
      .then(() => R, e => R.concat(deNom(((eq.get(id) || {}).nom || 'Employé ' + id).split(' ')[0]) + (e.j && e.j.incertain ? ' : issue incertaine, relisez le planning' : ' : ' + e.message)))), Promise.resolve([]));
    const nonPoses = K => K.length ? ' L’absence ' + K.join(' ; l’absence ') + ' ; posez-la depuis « Absence ou congé ».' : '';
    if (!tout.length) { A.occupe = true; rendre(); poser().then(K => asGarderTaches(A, P, L).then(nT => { st.as = null; if (nT || Sp.length) { st.PJ = null; st.PS = null; st.PM = null; lirePlanning('semaine'); }
      if (nT || Sp.length) { flash(K.length ? 'ko' : 'ok', (Sp.length > K.length ? (Sp.length - K.length) + ' absence' + (Sp.length - K.length > 1 ? 's posées.' : ' posée.') : '') + (nT ? ' ' + nT + ' tâche' + (nT > 1 ? 's' : '') + ' posée' + (nT > 1 ? 's' : '') + ' dans les temps morts.' : '') + nonPoses(K)); }
      ouvrirRev(); rouvrirSi(); rendre(); })); return; }
    A.occupe = true; A.err = null; rendre();
    envoyerMagasin('POST', '/dashboard/equipe/semaine/creer', { du: A.du, services: tout.map(p => ({ employe: p.employe, date: p.date, de: hh(p.de), a: hh(p.a) })) })
      .then(r => {
        if (r.echecs && r.echecs.length) { A.occupe = false; A.res = r; st.PS = null; lirePlanning('semaine'); return; }
        return poser().then(K => asGarderTaches(A, P, L).then(nT => {
          st.as = null; st.PS = null; st.PJ = null; st.PM = null; ouvrirRev(); lirePlanning('semaine');
          flash(K.length ? 'ko' : 'ok', r.crees + ' service' + (r.crees > 1 ? 's' : '') + ' créé' + (r.crees > 1 ? 's' : '') + ' au panel par l’assistant.' + (Sp.length > K.length ? ' ' + (Sp.length - K.length) + (Sp.length - K.length > 1 ? ' absences posées : leur coût reste.' : ' absence posée : son coût reste.') : '') + (nT ? ' ' + nT + ' tâche' + (nT > 1 ? 's' : '') + ' posée' + (nT > 1 ? 's' : '') + ' dans les temps morts.' : '') + nonPoses(K) + (rev.length ? ' Placez maintenant ' + ((equipeDe(P).get(rev[0]) || {}).nom || '').split(' ')[0] + '.' : ''));
        }));
      })
      .catch(e => { A.occupe = false; A.err = echec(A, e, 'Rien n’est créé : '); rendre(); });
  }
  /** Fermer l'assistant : une question s'il y a quelque chose de préparé (05/12/2026, audit complet, part 2, D3 et D6). */
  function asFermer() {
    const A = st.as; if (!A || A.occupe) { return; }
    if (A.etape > 1) { confirmer('Fermer l’assistant ?', 'Ce qui est préparé est perdu ; rien n’a été écrit au panel.', 'Fermer l’assistant').then(ok => { if (ok && st.as === A && !A.occupe) { st.as = null; rendre(); } }); return; }
    st.as = null; rendre();
  }

  /* ── Les tâches dans les temps morts (option « taches », 23/11/2026 ; maquette panel/docs/maquettes/equipe-gestion/
   * temps-morts-taches/). Les checklists sans heure fixe (P.taches.liste, ou A.T.taches dans l'assistant) vont dans les
   * creux habituels du comptoir, à quelqu'un du comptoir présent sur toute la durée ; les fixes gardent leur heure. ── */
  const ZONE_C = { 1: '#8D1D2C', 2: '#B0792A', 3: '#3f7a52', 4: '#1f5f8b', 5: '#6B4FBB' };
  const wdN = d => (dt(d).getDay() + 6) % 7 + 1;
  /** Les creux d'un jour, ramenés à l'ouverture ; dix minutes au moins. */
  const creuxJour = (cr, ouv) => (cr || []).map(([a, b]) => [ouv ? Math.max(a, ouv[0]) : a, ouv ? Math.min(b, ouv[1]) : b]).filter(([a, b]) => b - a >= 10);
  /**
   * Poser les tâches (pur) : jour par jour, les tâches du jour (les hebdomadaires d'abord, puis les plus longues) vont
   * dans le creux le plus proche de leur heure habituelle qui a encore la place, à la personne du comptoir présente sur
   * toute la durée qui en a le moins ce jour-là. Sans creux ni place : la tâche garde son heure.
   */
  function asPoser(P, L, T, off) {   // (le libre d'un creux avance après chaque tâche posée)
    const eq = equipeDe(P), places = [], nonPlaces = [];
    P.jours.forEach(J => {
      const C = calculJour(P, asJour(J, L), null), w = wdN(J.date), cr = (T.creux || {})[J.date];
      const aFaire = (T.taches || []).filter(t => t.jours.includes(w) && !off.has(t.code)).sort((x, y) => (x.jours.length === 7) - (y.jours.length === 7) || y.duree - x.duree || x.code.localeCompare(y.code));
      if (!cr) { aFaire.forEach(t => nonPlaces.push({ date: J.date, code: t.code, motif: 'non mesuré' })); return; }
      const creux = creuxJour(cr, C.ouv).map(([a, b]) => ({ a, b, libre: a })), cpt = C.sv.filter(s => comptoir(eq.get(s.employe) || {})), charge = new Map();
      aFaire.forEach(t => {
        const h = t.heure ? mn(t.heure) : null;
        // Dans un creux, la tâche commence dès que quelqu'un du comptoir est là pour toute sa durée (par 5 minutes).
        const k = creux.filter(c => c.b - c.libre >= t.duree).map(c => {
          for (let de = c.libre; de + t.duree <= c.b; de += 5) {
            const a = de + t.duree, qui = cpt.filter(s => s.de <= de && s.a >= a).sort((x, y) => (charge.get(x.employe) || 0) - (charge.get(y.employe) || 0) || x.employe - y.employe)[0];
            if (qui) { return { c, de, a, qui: qui.employe }; }
          }
          return null;
        }).filter(Boolean).sort((x, y) => (h == null ? 0 : Math.abs(x.de - h) - Math.abs(y.de - h)) || x.de - y.de)[0];
        if (k) { k.c.libre = k.a; charge.set(k.qui, (charge.get(k.qui) || 0) + t.duree); places.push({ date: J.date, code: t.code, de: k.de, a: k.a, employe: k.qui }); }
        else { nonPlaces.push({ date: J.date, code: t.code, motif: creux.length ? 'pas de place' : 'pas de creux' }); }
      });
    });
    return { places, nonPlaces };
  }
  /** L'étape « Les temps morts » de l'assistant. */
  function asTaches(A, P) {
    P = asPlTaches(A, P);
    if (!A.T) { return [`<p class="eqp-as-q">Les temps morts du comptoir</p><div class="eqp-err">Les temps morts ne se lisent pas : ${esc(A.Terr || '—')}. Les tâches gardent leur heure.</div>`, '']; }
    const L = asAppliquer(asRetenus(A), A.props, A.coches), R = asPoser(P, L, A.T, A.tOff), eq = equipeDe(P), cfg = new Map((A.T.taches || []).map(t => [t.code, t]));
    const pr = id => (((eq.get(id) || {}).nom) || '').split(' ')[0];
    const semaine = (A.T.taches || []).filter(t => P.jours.some(J => t.jours.includes(wdN(J.date))));
    const liste = semaine.map(t => {
      const on = !A.tOff.has(t.code), pl = R.places.filter(x => x.code === t.code), np = R.nonPlaces.filter(x => x.code === t.code), n = pl.length + np.length;
      const d = !on ? 'Garde son heure' + (t.heure ? ' (' + esc(t.heure) + ')' : '') + ' : décochée.'
        : `${t.heure ? 'Habituellement à <b>' + esc(t.heure) + '</b>' : 'Sans heure'} → ${pl.length ? 'dans un creux <b>' + pl.length + (n > 1 ? ' jour' + (pl.length > 1 ? 's' : '') + ' sur ' + n : '') + '</b>' : '<span class="ko">aucun creux assez long</span>'}${np.length && pl.length ? ' ; <span class="ko">' + esc(np.map(x => court(x.date)).join(', ')) + ' : garde son heure</span>' : ''}.`;
      return `<button type="button" class="eqp-tc-t${on ? ' on' : ''}" data-eqp-as-tache="${esc(t.code)}" aria-pressed="${on}"><span class="eqp-tc-cb"></span><span class="n"><i>${esc(t.code)}</i>${esc(t.nom)} <span class="q">· ${t.duree} min · ${t.jours.length === 7 ? 'chaque jour' : esc(t.jours.map(j => JOURS[j % 7]).join(', '))}</span></span><span class="d"><span class="eqp-tc-z" style="background:${ZONE_C[t.zone] || '#888'}"></span>${d}</span></button>`;
    }).join('') + ((A.T.fixes || []).length ? `<div class="eqp-tc-t fixe"><span class="eqp-tc-cb"></span><span class="n">Gardent leur heure</span><span class="d">${A.T.fixes.map(f => esc(f.code + ' ' + f.nom + ' ' + f.heure)).join(' · ')} : liées à l’ouverture, à la cuisson, à la fermeture.</span></div>` : '');
    const H0 = 6 * 60 + 30, H1 = 19 * 60, X = m => ((Math.min(H1, Math.max(H0, m)) - H0) / (H1 - H0) * 100).toFixed(2) + '%', W = (a, b) => ((Math.min(H1, b) - Math.max(H0, a)) / (H1 - H0) * 100).toFixed(2) + '%';
    let totC = 0, totP = 0;
    const jours = P.jours.map(J => {
      const C = calculJour(P, asJour(J, L), null), cr = (A.T.creux || {})[J.date], creux = cr ? creuxJour(cr, C.ouv) : null, tch = R.places.filter(x => x.date === J.date);
      const cpt = C.sv.filter(s => comptoir(eq.get(s.employe) || {}));
      if (creux) { totC += creux.reduce((x, [a, b]) => x + b - a, 0); totP += tch.reduce((x, y) => x + y.a - y.de, 0); }
      const cartes = creux == null ? '<span class="eqp-tc-rien">Pas assez de jours mesurés pour dire ses creux : les tâches gardent leur heure.</span>'
        : creux.length ? creux.map(([a, b]) => { const dans = tch.filter(x => x.de >= a && x.de < b), libre = b - a - dans.reduce((x, y) => x + y.a - y.de, 0);
          return `<div class="eqp-tc-cr"><span class="h">${hh(a)}–${hh(b)} <i>${b - a} min</i></span>${dans.map(x => { const t = cfg.get(x.code) || { nom: x.code, zone: 1, duree: (x.a - x.de) }; return `<span class="tk" style="color:${ZONE_C[t.zone] || '#888'}"><b>${esc(x.code)}</b> ${esc(t.nom)}<i>${x.a - x.de} min · ${esc(pr(x.employe))}</i></span>`; }).join('') || `<span class="vide">${cpt.some(s => s.de <= a && s.a >= b) ? 'rien à poser' : 'personne au comptoir'}</span>`}${libre >= 5 ? `<span class="lb">${libre} min libres</span>` : ''}</div>`; }).join('')
        : '<span class="eqp-tc-rien">Pas de creux habituel : les tâches gardent leur heure.</span>';
      return `<div class="eqp-tc-j"><span>${esc(court(J.date))}<small>${creux == null ? 'non mesuré' : creux.length ? creux.reduce((x, [a, b]) => x + b - a, 0) + ' min de creux' : 'pas de creux'}</small></span><div><div class="eqp-tc-bd">${C.ouv ? `<span class="ouv" style="left:${X(C.ouv[0])};width:${W(C.ouv[0], C.ouv[1])}"></span>` : ''}${cpt.map(x => `<span class="cpt" style="left:${X(x.de)};width:${W(x.de, x.a)}"></span>`).join('')}${(creux || []).map(([a, b]) => `<span class="tm" style="left:${X(a)};width:${W(a, b)}"></span>`).join('')}</div><div class="eqp-tc-crs">${cartes}</div></div></div>`;
    }).join('');
    const corps = `<p class="eqp-as-q">Les temps morts du comptoir</p><p class="eqp-as-qs">Les creux habituels (10 minutes et plus sans ticket, les quatre mêmes jours d’avant) : on y pose les tâches qui n’ont pas besoin d’une heure fixe, chacune à quelqu’un du comptoir présent. Le panel garde l’heure de la checklist comme échéance.</p>
      <div class="eqp-tc-cols"><div><p class="eqp-as-h">Les tâches qui peuvent bouger · à cocher</p>${liste || '<p class="eqp-note">Aucune tâche à poser cette semaine.</p>'}</div>
        <div><p class="eqp-as-h">La semaine · le comptoir, ses creux, les tâches posées</p><div class="eqp-tc-sem">${jours}<div class="eqp-tc-leg"><span><i class="c"></i>quelqu’un au comptoir</span><span><i class="t"></i>temps mort habituel</span><span><i style="background:${ZONE_C[1]}"></i>tâche de vente</span><span><i style="background:${ZONE_C[4]}"></i>nettoyage</span></div></div>
          <div class="eqp-as-bilan"><b>${dm(totP)}</b> de tâches passent dans les temps morts : autant de moins pendant les heures de pointe. Il reste <b>${dm(Math.max(0, totC - totP))}</b> de creux libres. Ni heure ni personne en plus : le budget ne bouge pas.</div></div></div>`;
    return [corps, `<b>${R.places.length}</b> tâche${R.places.length > 1 ? 's' : ''} posée${R.places.length > 1 ? 's' : ''} dans les creux · ${R.nonPlaces.length} garde${R.nonPlaces.length > 1 ? 'nt' : ''} leur heure`];
  }
  /** Garder les tâches posées (après la création de la semaine) : leur nombre, ou null. */
  /** Le planning où les tâches se posent : dans l'horaire proposé, un absent n'en reçoit pas. */
  const asPlTaches = (A, P) => A.base === 'proposition' ? asPlanningAbs(A, P) : P;
  const asGarderTaches = (A, P, L) => (st.opts.taches && A.T ? envoyer('POST', '/dashboard/equipe/semaine/taches', { du: A.du, places: asPoser(asPlTaches(A, P), L, A.T, A.tOff).places }).then(r => r.places).catch(() => null) : Promise.resolve(null));
  /** La ligne du jour : les tâches posées dans les creux ; les fixes, et celles restées à leur heure, en pointillé. */
  function ligneTaches(P, J, C, X, W, H0, H1) {
    const TC = P.taches; if (!TC) { return ''; }
    const pl = (TC.places || []).filter(x => x.date === J.date), cfg = new Map((TC.liste || []).map(t => [t.code, t])), w = wdN(J.date);
    const restes = (TC.liste || []).filter(t => t.heure && t.jours.includes(w) && !pl.some(x => x.code === t.code)).map(t => ({ de: mn(t.heure), a: mn(t.heure) + t.duree, t: t.code + ' ' + t.nom + ' · à son heure' }));
    const fixes = (TC.fixes || []).map(f => ({ de: mn(f.heure), a: mn(f.heure) + 15, t: f.code + ' ' + f.nom + ' · heure fixe' }));
    const pointilles = [...fixes, ...restes].filter(x => x.a > H0 && x.de < H1).map(x => `<span class="eqp-tc-ch fixe" style="left:${X(Math.max(H0, x.de))};width:${W(Math.max(H0, x.de), Math.min(H1, x.a))}" title="${esc(x.t)}"></span>`).join('');
    const posees = pl.map((x, i) => { const t = cfg.get(x.code) || { nom: x.code, zone: 1 }, qui = (((C.eq.get(x.employe) || {}).nom) || '').split(' ')[0];
      return `<span class="eqp-tc-ch" style="left:${X(x.de)};width:${W(x.de, x.a)};background:${ZONE_C[t.zone] || '#888'}" title="${hh(x.de)}–${hh(x.a)} · ${esc(x.code + ' ' + t.nom)}${qui ? ' · ' + esc(qui) : ''}"></span><span class="eqp-tc-lb${i % 2 ? ' bas' : ''}" style="left:${X(x.de)}"><b>${hh(x.de)} ${esc(t.nom.split(' ')[0])}</b>${qui ? ' · ' + esc(qui) : ''}</span>`; }).join('');
    const min = pl.reduce((x, y) => x + y.a - y.de, 0);
    return `<div class="eqp-l eqp-li eqp-tcl"><div class="eqp-n">Tâches des creux<span class="sub">${pl.length ? pl.length + ' posée' + (pl.length > 1 ? 's' : '') + ' · ' + dm(min) + ' · heure fixe en pointillé' : 'aucune posée : l’assistant de la semaine les pose'}</span></div><div class="eqp-tl">${pointilles}${posees}</div></div>`;
  }

  /* ── Préparer la semaine : recopier la semaine précédente, ou le shift maker (test, la matrice A B C D) ──────────
   * (23/11/2026 : « le plus important est que ça aide le franchisé à faire ses horaires »). Les deux passent par le
   * même aperçu : ce qui sera créé, jour par jour, à cocher ; ce qui est écarté et pourquoi ; le budget de la semaine
   * avant et après ; puis la création au panel des seuls services cochés, recalculés par le serveur. ──────────────── */
  const PREP = {
    recopie: { route: '/dashboard/equipe/semaine/recopie', titre: 'Recopier la semaine précédente', cle: p => p.source, corps: c => ({ sources: c }), verbe: ['Recopier', 'recopié', 'Recopie au panel…'] },
    generer: { route: '/dashboard/equipe/semaine/generer', titre: 'Shift maker', cle: p => p.cle, corps: c => ({ cles: c }), verbe: ['Créer', 'créé', 'Création au panel…'] },
  };
  const CRENEAU = { M: 'Matin', P: 'Après-midi', R: 'Repos' };
  /** La lettre du roulement d'une personne, à côté de son nom. */
  const lettreChip = e => { const l = lettreDe(e.id) || e.lettre; return l ? ` <i class="eqp-lettre" title="Roulement ${esc(l)} (matrice A B C D)">${esc(l)}</i>` : ''; };
  function ouvrirPrep(type) {
    const du = st.lundi, T = PREP[type];
    st.rec = { type, du, etat: 'lecture', data: null, coches: new Set(), err: null, res: null };
    rendre();
    lire(T.route, { du }).then(r => { if (!st.rec || st.rec.du !== du || st.rec.type !== type) { return; } st.rec.data = r; st.rec.coches = new Set(r.propositions.map(T.cle)); st.rec.etat = 'pret'; })
      .catch(e => { if (st.rec) { st.rec.etat = 'erreur'; st.rec.err = e.message; } }).finally(rendre);
  }
  function rendRecopie() {
    const R = st.rec; if (!R) { return ''; }
    const T = PREP[R.type], fin = plus(R.du, 6), gen = R.type === 'generer';
    const titre = `<h3 id="eqp-rec-t">${T.titre}${gen ? ' <span class="eqp-essai">(test)</span>' : ''}</h3>`;
    const cadre = (corps, actions) => `<div class="eqp-voile" data-eqp-fermer="1"><div class="eqp-mod eqp-rec card" role="dialog" aria-modal="true" aria-labelledby="eqp-rec-t" data-eqp-garde="1">${titre}${corps}<div class="confirm__actions">${actions}</div></div></div>`;
    const fermer = l => `<button type="button" class="btn btn--ghost" data-eqp-fermer="1"${R.etat === 'envoi' ? ' disabled' : ''}>${l}</button>`;
    if (R.etat === 'lecture') { return cadre(`<p class="qui">${gen ? 'La matrice, les lettres de l’équipe et la semaine au panel…' : 'Lecture des deux semaines au panel…'}</p>`, fermer('Annuler')); }
    if (R.etat === 'erreur') { return cadre(`<p class="error" role="alert">L’aperçu n’est pas venu : ${esc(R.err)}.</p>`, fermer('Fermer')); }
    const D = R.data, cle = T.cle;
    if (R.etat === 'fini') {
      const x = R.res;
      return cadre(`<p class="qui">${x.crees} service${x.crees > 1 ? 's' : ''} ${T.verbe[1]}${x.crees > 1 ? 's' : ''} sur ${x.demandes}.${x.arret ? ' Arrêt : ' + esc(x.arret) + '.' : ''}</p>${x.echecs.length ? `<div class="eqp-opt-g">Pas ${T.verbe[1]}s</div><ul class="eqp-rec-ec">${x.echecs.map(f => `<li><b>${esc(f.nom)}</b> · ${esc(court(f.date))} ${esc(f.de)}–${esc(f.a)} <span>${esc(f.motif)}</span></li>`).join('')}</ul>` : ''}`, fermer('Fermer'));
    }
    const P = st.PS && st.PS.du === R.du ? st.PS : null, eq = P ? equipeDe(P) : new Map();
    const choisis = D.propositions.filter(p => R.coches.has(cle(p)));
    const heures = choisis.reduce((a, p) => a + (mn(p.a) - mn(p.de)) / 60, 0);
    const cout = choisis.reduce((a, p) => a + (mn(p.a) - mn(p.de)) / 60 * ((eq.get(p.employe) || {}).taux || 0), 0);
    let budget = '';
    if (P) {
      const CJ = P.jours.map(J => calculJour(P, J, null)), ca = CJ.reduce((a, c) => a + (c.objectif || 0), 0);
      const avant = CJ.reduce((a, c) => a + (c.objectif ? c.cout : 0), 0);
      const ajout = choisis.filter(p => (P.jours.find(J => J.date === p.date) || {}).objectif).reduce((a, p) => a + (mn(p.a) - mn(p.de)) / 60 * ((eq.get(p.employe) || {}).taux || 0), 0);
      if (ca) {
        const apres = (avant + ajout) / ca * 100, moy = heures > 0 ? cout / heures : 0, trop = moy > 0 ? (avant + ajout - P.budget.cible / 100 * ca) / moy : 0;
        budget = `<div class="eqp-rec-b">Budget de la semaine ${marq(P, avant / ca * 100)} → ${marq(P, apres)} <span>cible ${String(P.budget.cible).replace('.', ',')} % · ${fE(ca)} de CA prévu</span>${trop > 0.5 ? `<em>Pour revenir à ${String(P.budget.cible).replace('.', ',')} % : environ ${fH(trop)} de moins (au coût moyen de ${fEh(moy)}) — décochez des services ici, ou raccourcissez-les ensuite jour par jour.</em>` : ''}</div>`;
      }
    }
    const parJour = new Map(); D.propositions.forEach(p => { if (!parJour.has(p.date)) { parJour.set(p.date, []); } parJour.get(p.date).push(p); });
    const ligne = p => `<label class="eqp-opt eqp-rec-l${R.coches.has(cle(p)) ? ' on' : ''}"><input type="checkbox" data-eqp-rec-coche="${esc(cle(p))}"${R.coches.has(cle(p)) ? ' checked' : ''}${R.etat === 'envoi' ? ' disabled' : ''}><span>${esc(p.nom)}${p.lettre ? ` <i class="eqp-lettre">${esc(p.lettre)}</i>` : ''}</span><span class="s">${p.creneau ? esc(CRENEAU[p.creneau]) + ' · ' : ''}${esc(p.de)}–${esc(p.a)} · ${fH((mn(p.a) - mn(p.de)) / 60)}</span></label>`;
    const liste = [...parJour.entries()].map(([d, L]) => `<div class="eqp-opt-g">${esc(long(d).replace(/ \d{4}$/, ''))}${gen ? '' : ` <span>← ${esc(court(plus(d, -7)))}</span>`}</div>${L.map(ligne).join('')}`).join('');
    const ecartes = D.ecartes.length ? `<details class="eqp-rec-d"><summary>${D.ecartes.length} service${D.ecartes.length > 1 ? 's' : ''} écarté${D.ecartes.length > 1 ? 's' : ''}</summary><ul class="eqp-rec-ec">${D.ecartes.map(x => `<li><b>${esc(x.nom)}</b> · ${esc(court(x.date))} ${esc(x.de)}–${esc(x.a)} <span>${esc(x.motif)}</span></li>`).join('')}</ul></details>` : '';
    const deja = D.dejaPrevus ? D.dejaPrevus + ' service' + (D.dejaPrevus > 1 ? 's sont' : ' est') + ' déjà prévu' + (D.dejaPrevus > 1 ? 's' : '') + ' cette semaine : ils restent, et rien ne les chevauche.' : 'La semaine est vide.';
    const intro = gen
      ? `<p class="qui">La semaine du ${dt(R.du).getDate()} au ${esc(long(fin).replace(/^\S+ /, ''))} est la <b>semaine ${D.cycle}</b> du roulement. Matin ${esc(D.matrice.creneaux.M.de)}–${esc(D.matrice.creneaux.M.a)}, après-midi ${esc(D.matrice.creneaux.P.de)}–${esc(D.matrice.creneaux.P.a)}. ${deja}</p>
        ${D.sansLettre.length ? `<p class="eqp-rec-sans">Sans lettre, pas générés : ${D.sansLettre.map(x => esc(x.nom)).join(', ')} — leur lettre se donne dans leur fiche (Responsabilités), ou ils se planifient à la main.</p>` : ''}`
      : `<p class="qui">Les services du ${dt(D.source.du).getDate()} au ${esc(long(D.source.au).replace(/^\S+ /, ''))}, reportés sur la semaine du ${dt(R.du).getDate()} au ${esc(long(fin).replace(/^\S+ /, ''))}. ${deja}</p>`;
    const rien = gen ? (D.sansLettre.length && !D.ecartes.length ? 'Personne n’a encore de lettre : donnez la sienne à chacun dans sa fiche.' : 'Rien à créer : tout est déjà au planning, ou les jours de cette semaine sont en repos.') : 'Rien à recopier : la semaine précédente est vide, ou tout est déjà au planning.';
    const corps = `${intro}
      ${D.propositions.length ? `<div class="eqp-rec-r"><b>${choisis.length} service${choisis.length > 1 ? 's' : ''}</b> · ${fH(heures)} · ${fE(cout)}<span class="eqp-sp"></span><button type="button" class="linklike" data-eqp-rec-tout="1">${R.coches.size === D.propositions.length ? 'Tout décocher' : 'Tout cocher'}</button></div>${budget}<div class="eqp-rec-liste">${liste}</div>` : `<p class="eqp-note">${rien}</p>`}
      ${ecartes}${R.err ? `<p class="error" role="alert">${esc(R.err)}${lienConnecter(R)}</p>` : ''}`;
    return cadre(corps, fermer('Annuler') + (D.propositions.length ? `<button type="button" class="btn btn--primary${R.etat === 'envoi' ? ' is-busy' : ''}" data-eqp-rec-ok="1"${choisis.length && R.etat !== 'envoi' ? '' : ' disabled'}>${R.etat === 'envoi' ? T.verbe[2] : T.verbe[0] + ' ' + choisis.length + ' service' + (choisis.length > 1 ? 's' : '')}</button>` : ''));
  }
  function appliquerRecopie() {
    const R = st.rec; if (!R || R.etat !== 'pret' || !R.coches.size) { return; }
    const T = PREP[R.type];
    R.etat = 'envoi'; R.err = null; rendre();
    envoyerMagasin('POST', T.route, Object.assign({ du: R.du }, T.corps([...R.coches])))
      .then(x => { st.PS = null; lirePlanning('semaine'); st.PJ = null; st.PM = null;
        if (x.echecs && x.echecs.length) { R.etat = 'fini'; R.res = x; rendre(); } else { st.rec = null; flash('ok', x.crees + ' service' + (x.crees > 1 ? 's' : '') + ' ' + T.verbe[1] + (x.crees > 1 ? 's' : '') + ' au panel. Ajustez maintenant jour par jour.'); } })
      .catch(e => { R.etat = 'pret'; R.err = echec(R, e, 'Rien n’est enregistré : '); rendre(); });
  }

  /* ── La matrice A B C D (23/11/2026) : quatre roulements sur deux semaines, matin ou après-midi, un week-end sur
   * deux ; chaque case se change d'un clic (matin → après-midi → repos). La couverture dit, jour par jour, combien de
   * personnes de l'équipe (selon leurs lettres) sont du matin et de l'après-midi. ──────────────────────────────── */
  const LETTRES = ['A', 'B', 'C', 'D'], JC = ['Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa', 'Di'];
  function lireMatrice() { return lire('/dashboard/equipe/matrice').then(r => { st.M = r; }).catch(() => { st.M = null; }).finally(rendre); }
  /** La lettre de chacun : la carte la porte ; la matrice relue aussi (après un changement). */
  function lettreDe(id) { const r = st.M && st.M.roulements; return r && Object.prototype.hasOwnProperty.call(r, id) ? r[id] : null; }
  const cycleDe = (M, lundi) => { const n = Math.round((dt(lundi) - dt(M.reference)) / 86400000 / 7); return ((n % 2) + 2) % 2; };
  /** Ce que donne une lettre une semaine donnée : « matin du mercredi au dimanche · repos lundi, mardi ». */
  function resumeLettre(M, l, cyc) {
    const sem = M.lettres[l][cyc], noms = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    const parts = ['M', 'P'].map(c => { const j = sem.map((x, i) => x === c ? i : -1).filter(i => i >= 0); if (!j.length) { return ''; } const suite = j.every((x, k) => !k || x === j[k - 1] + 1);
      return CRENEAU[c].toLowerCase() + ' ' + (suite && j.length > 2 ? 'du ' + noms[j[0]] + ' au ' + noms[j[j.length - 1]] : j.map(i => noms[i]).join(', ')); }).filter(Boolean);
    const r = sem.map((x, i) => x === 'R' ? noms[i] : '').filter(Boolean);
    return parts.join(' · ') + (r.length ? ' · repos ' + r.join(', ') : '');
  }
  function ouvrirMatrice() { if (!st.M) { return; } st.mat = { m: JSON.parse(JSON.stringify(st.M.matrice)), err: null, occupe: false }; rendre(); }
  function rendMatrice() {
    if (!st.mat || !st.M) { return ''; }
    const m = st.mat.m, equipe = (st.R ? st.R.employes : []), parL = {}; LETTRES.forEach(l => { parL[l] = equipe.filter(e => (lettreDe(e.id) || e.lettre) === l); });
    const cel = (l, w, d) => { const c = m.lettres[l][w][d]; return `<td><button type="button" class="eqp-mx ${c}" data-eqp-mx="${l}${w}${d}" title="${CRENEAU[c]} — un clic change">${c === 'M' ? 'M' : c === 'P' ? 'AP' : '·'}</button></td>`; };
    const couv = w => JC.map((_, d) => { const nM = LETTRES.reduce((a, l) => a + (m.lettres[l][w][d] === 'M' ? parL[l].length : 0), 0), nP = LETTRES.reduce((a, l) => a + (m.lettres[l][w][d] === 'P' ? parL[l].length : 0), 0);
      return `<td class="eqp-mx-c${(!nM || !nP) && equipe.length ? ' ko' : ''}">${nM}<i>·</i>${nP}</td>`; }).join('');
    const cyc = cycleDe(m, lundiDe(AUJ));
    return `<div class="eqp-voile" data-eqp-fermer="1"><div class="eqp-mod eqp-mat card" role="dialog" aria-modal="true" aria-labelledby="eqp-mat-t" data-eqp-garde="1">
      <h3 id="eqp-mat-t">La matrice A B C D</h3><p class="qui">Quatre roulements sur deux semaines : matin ou après-midi, un week-end sur deux. Chacun porte sa lettre (sa fiche, onglet Responsabilités) ; le shift maker en tire la semaine. Un clic sur une case : matin → après-midi → repos.</p>
      <div class="eqp-mat-cr"><span>Matin</span><label class="eqp-f">de <input type="time" step="300" value="${esc(m.creneaux.M.de)}" data-eqp-cr="M.de"></label><label class="eqp-f">à <input type="time" step="300" value="${esc(m.creneaux.M.a)}" data-eqp-cr="M.a"></label>
        <span>Après-midi</span><label class="eqp-f">de <input type="time" step="300" value="${esc(m.creneaux.P.de)}" data-eqp-cr="P.de"></label><label class="eqp-f">à <input type="time" step="300" value="${esc(m.creneaux.P.a)}" data-eqp-cr="P.a"></label></div>
      <div class="eqp-mat-cr"><span>La semaine 1 est la semaine du</span><label class="eqp-f"><input type="date" value="${esc(m.reference)}" data-eqp-ref="1"></label><span class="eqp-note" style="margin:0">cette semaine-ci : semaine ${cyc + 1}</span></div>
      <div class="eqp-mat-t"><table><thead><tr><th></th><th colspan="7" class="${cyc === 0 ? 'on' : ''}">Semaine 1</th><th colspan="7" class="${cyc === 1 ? 'on' : ''}">Semaine 2</th><th>Équipe</th></tr>
        <tr><th></th>${[0, 1].map(() => JC.map(j => `<th>${j}</th>`).join('')).join('')}<th></th></tr></thead>
        <tbody>${LETTRES.map(l => `<tr><th><i class="eqp-lettre">${l}</i></th>${[0, 1].map(w => JC.map((_, d) => cel(l, w, d)).join('')).join('')}<td class="eqp-mx-e">${parL[l].length ? parL[l].map(e => esc(e.nom.split(' ')[0])).join(', ') : '<span class="eqp-tiret">personne</span>'}</td></tr>`).join('')}
        <tr class="tot"><th>Matin · AP</th>${couv(0)}${couv(1)}<td class="eqp-mx-e">personnes de l’équipe</td></tr></tbody></table></div>
      ${st.mat.depart ? '<p class="eqp-note">Les valeurs de départ sont dans la fenêtre : « Enregistrer la matrice » les garde, « Annuler » garde la matrice actuelle.</p>' : ''}${st.mat.err ? `<p class="error" role="alert">${esc(st.mat.err)}</p>` : ''}
      <div class="confirm__actions"><button type="button" class="linklike" data-eqp-mat-depart="1" style="margin-right:auto">Revenir à la matrice de départ</button><button type="button" class="btn btn--ghost" data-eqp-fermer="1">Annuler</button><button type="button" class="btn btn--primary${st.mat.occupe ? ' is-busy' : ''}" data-eqp-mat-ok="1"${st.mat.occupe ? ' disabled' : ''}>Enregistrer la matrice</button></div>
    </div></div>`;
  }
  /** « Revenir à la matrice de départ » remet ses valeurs dans la fenêtre, sans rien écrire : Enregistrer ou Annuler
   *  décide (05/12/2026, audit complet, part 2, B7). La matrice de départ vient du serveur (`matriceDepart`). */
  function departMatrice() {
    const x = st.mat; if (!x || x.occupe || !st.M || !st.M.matriceDepart) { return; }
    x.m = JSON.parse(JSON.stringify(st.M.matriceDepart)); x.depart = true; x.err = null; rendre();
  }
  function enregistrerMatrice(depart) {
    const x = st.mat; if (!x || x.occupe) { return; }
    x.occupe = true; x.err = null; rendre();
    envoyer('POST', '/dashboard/equipe/matrice', depart ? { depart: true } : { matrice: x.m })
      .then(r => { st.M = r; if (depart) { x.m = JSON.parse(JSON.stringify(r.matrice)); x.occupe = false; rendre(); } else { st.mat = null; flash('ok', 'Matrice enregistrée.'); } })
      .catch(e => { x.occupe = false; x.err = 'La matrice n’est pas enregistrée : ' + e.message + '.'; rendre(); });
  }
  function choisirLettre(emp, l) {
    if (st.occupe) { return; }
    st.occupe = true;
    envoyer('POST', '/dashboard/equipe/roulement', { employe: emp, lettre: l })
      .then(r => { if (st.M) { st.M.roulements = r.roulements; } const e = st.R && st.R.employes.find(x => x.id === emp); if (e) { e.lettre = r.lettre; } [st.PS, st.PJ].forEach(P => { const x = P && (P.employes || []).find(y => y.id === emp); if (x) { x.lettre = r.lettre; } });
        st.occupe = false; flash('ok', l ? 'Roulement ' + l + ' enregistré.' : 'Roulement retiré.'); })
      .catch(e => { st.occupe = false; flash('ko', 'Le roulement n’est pas enregistré : ' + e.message + '.'); });
  }
  /** Le bloc « Roulement » de la fiche : la lettre, et ce qu'elle donne cette semaine et la suivante. */
  function rendRoulement(e) {
    const l = lettreDe(e.id) || e.lettre || null, M = st.M && st.M.matrice;
    const seg = `<div class="seg eqp-seg-l" role="group" aria-label="Roulement">${LETTRES.map(x => `<button type="button" class="${l === x ? 'is-on' : ''}" data-eqp-lettre="${x}" data-emp="${e.id}">${x}</button>`).join('')}<button type="button" class="${l ? '' : 'is-on'}" data-eqp-lettre="" data-emp="${e.id}">aucun</button></div>`;
    const c = M ? cycleDe(M, lundiDe(AUJ)) : 0;
    return `<h3>Roulement · matrice A B C D</h3>${seg}${l && M ? `<ul class="eqp-roul"><li><b>Cette semaine</b> (semaine ${c + 1}) : ${esc(resumeLettre(M, l, c))}</li><li><b>La suivante</b> (semaine ${2 - c}) : ${esc(resumeLettre(M, l, 1 - c))}</li></ul>` : `<p class="eqp-note" style="margin-top:6px">${l ? '' : 'Sans lettre, le shift maker ne la planifie pas.'}</p>`}`;
  }

  /* ── La fiche d'une personne (24/11/2026, maquette panel/docs/maquettes/equipe-gestion/fiche-personne/, variante A) ──
   * Une fenêtre à onglets : identité et contrat (modifiables : PATCH /dashboard/equipe/personne), heures et coût (le
   * planning du mois × le taux), évaluations (une note par service : POST …/personne/evaluation), ventes (les 12
   * dernières semaines complètes : vendu, panier moyen, pièces par ticket, face à l'équipe et à la cible du réseau),
   * compétences et postes, primes (la page des primes). Le téléphone, le PIN et la désactivation restent au panel. */
  const fD = (n, d) => (Math.round(n * 10 ** d) / 10 ** d).toFixed(d).replace('.', ',');
  const FP_ONGLETS = [['identite', 'Identité et contrat'], ['cout', 'Heures et coût'], ['evaluations', 'Évaluations'], ['ventes', 'Ventes'], ['competences', 'Compétences et postes'], ['primes', 'Primes']];
  /** Les onglets de la fiche : « Horaire » seulement avec l'option « Proposer un horaire » (29/12/2026). */
  const fpOnglets = () => st.opts.proposition ? [FP_ONGLETS[0], ['horaire', 'Horaire'], ...FP_ONGLETS.slice(1)] : FP_ONGLETS;
  const FP_CHAMPS = ['prenom', 'nomFamille', 'affiche', 'langue', 'contrat', 'role', 'taux'];
  // Les étoiles : une note entière telle quelle ; une moyenne arrondie au plus proche, 4,5 montrant 4 étoiles (pas 5).
  const etoiles = (n, cl) => { const k = Math.max(0, Math.min(5, Math.floor((n || 0) + 0.25))); return `<span class="eqp-fp-et${cl ? ' ' + cl : ''}" aria-label="${k} sur 5">${'★'.repeat(k)}<i>${'★'.repeat(5 - k)}</i></span>`; };
  const tauxLu = v => { const x = parseFloat(String(v == null ? '' : v).replace(/\s|€|\/h/g, '').replace(',', '.')); return Number.isFinite(x) ? x : null; };
  function ouvrirFiche(id, onglet) {
    st.fp = { id, onglet: onglet || 'identite', F: null, Ferr: null, EV: null, EVerr: null, VT: null, VTerr: null, mode: 'euros', tableau: false, survol: null, form: null, envoi: false, msg: null, note: null };
    lireFiche(); fpCharger(); rendre();
  }
  function lireFiche() {
    const f = st.fp; if (!f) { return; }
    f.Ferr = null;
    lire('/dashboard/equipe/personne', { id: f.id }).then(r => { if (st.fp !== f) { return; } f.F = r; f.form = fpForm(r.personne); })
      .catch(e => { if (st.fp === f) { f.Ferr = e.message; } }).finally(rendre);
  }
  const fpForm = p => ({ prenom: p.prenom, nomFamille: p.nomFamille, affiche: p.affiche, langue: p.langue, contrat: p.contrat || '', role: p.role, taux: p.taux != null ? fD(p.taux, 2) : '' });
  /** Ce que l'onglet ouvert doit lire : les évaluations, les ventes, ou le planning du mois (heures, coût, effet du taux). */
  function fpCharger() {
    const f = st.fp; if (!f) { return; }
    if (f.onglet === 'evaluations' && !f.EV && !f.EVerr) { lire('/dashboard/equipe/personne/evaluations', { id: f.id }).then(r => { if (st.fp === f) { f.EV = r; } }).catch(e => { if (st.fp === f) { f.EVerr = e.message; } }).finally(rendre); }
    if (f.onglet === 'horaire' && !f.HO && !f.HOerr) { lire('/dashboard/equipe/personne/horaire', { id: f.id }).then(r => { if (st.fp === f) { f.HO = r; f.ho = hoForm(r); } }).catch(e => { if (st.fp === f) { f.HOerr = e.message; } }).finally(rendre); }
    if (f.onglet === 'competences' && !f.NV && !f.NVerr) { lireMagasin('/dashboard/equipe/personne/niveaux', { id: f.id }).then(r => { if (st.fp === f) { f.NV = r; } }).catch(e => { if (st.fp === f) { f.NVerr = e.message; f.NVrefus = !!(e.j && (e.j.refus || e.j.sansMagasin)); } }).finally(rendre); }
    if (f.onglet === 'ventes' && !f.VT && !f.VTerr) { lire('/dashboard/equipe/personne/ventes', { id: f.id }).then(r => { if (st.fp === f) { f.VT = r; } }).catch(e => { if (st.fp === f) { f.VTerr = e.message; } }).finally(rendre); }
    if ((f.onglet === 'cout' || f.onglet === 'identite') && (!st.PM || st.PM.du !== st.mois) && !st.Perr) { lirePlanning('mois'); }
  }
  /** Le mois au planning pour cette personne : ses heures et son coût par semaine, et les totaux du magasin. */
  function fpMois(id) {
    const P = st.PM; if (!P || P.du !== st.mois) { return null; }
    const CJ = P.jours.map(J => calculJour(P, J, null)), e = equipeDe(P).get(id) || {};
    // Une absence payée garde ses heures et son coût, à la part que paie le magasin (le salaire garanti), comme dans les
    // vues Semaine et Mois : `hEq`, les heures pondérées par cette part (05/12/2026, audit complet, part 2, B3).
    const sem = new Map(); let h = 0, n = 0, hEq = 0, hEqCa = 0, hAbs = 0;
    CJ.forEach((C, i) => { const L = C.sv.filter(s => s.employe === id), hj = L.reduce((a, s) => a + (s.a - s.de) / 60, 0), l = lundiDe(P.jours[i].date);
      const Ab = C.abs.filter(x => x.employe === id && x.abs.payee), ha = Ab.reduce((a, x) => a + x.h, 0), he = hj + Ab.reduce((a, x) => a + x.h * x.part, 0);
      if (!sem.has(l)) { sem.set(l, { lundi: l, h: 0, n: 0, hEq: 0 }); } const w = sem.get(l); w.h += hj + ha; w.hEq += he; w.n += L.length; h += hj + ha; hEq += he; hAbs += ha; n += L.length; if (C.objectif) { hEqCa += he; } });
    const taux = (P.employes || []).filter(x => x.actif !== false && x.taux > 0 && !x.franchise).map(x => x.taux);
    return { P, e, h, hEq, hAbs, n, semaines: [...sem.values()], cout: hEq * (e.taux || 0), coutMag: CJ.reduce((a, C) => a + C.cout, 0),
      ca: CJ.reduce((a, C) => a + (C.objectif || 0), 0), coutCa: CJ.reduce((a, C) => a + (C.objectif ? C.cout : 0), 0),
      hCa: hEqCa,
      moyTaux: taux.length ? taux.reduce((a, b) => a + b, 0) / taux.length : null };
  }
  const moisLib = () => { const d = dt(st.mois); return MOIS[d.getMonth()] + ' ' + d.getFullYear(); };
  /** L'effet d'un nouveau taux sur le mois au planning (avant d'enregistrer). */
  function fpEffet() {
    const f = st.fp, p = f && f.F && f.F.personne; if (!p || !f.form) { return ''; }
    const t = tauxLu(f.form.taux); if (t == null || p.taux == null || Math.abs(t - p.taux) < 0.005) { return ''; }
    const M = fpMois(f.id); if (!M) { return `<span>Le planning ${esc(deNom(moisLib()))} se lit…</span>`; }
    if (!M.h) { return `<span>Pas d’heure au planning ${esc(deNom(moisLib()))} pour cette personne : le taux ne change rien au mois.</span>`; }
    const d = M.hEq * (t - p.taux), avant = M.ca ? M.coutCa / M.ca * 100 : null, apres = M.ca ? (M.coutCa + M.hCa * (t - p.taux)) / M.ca * 100 : null;
    return `<span>Avec <b>${fD(t, 2)} €/h</b> : ${esc(moisLib())} au planning (${fH(M.h)}) coûte <b>${fE(M.cout + d)}</b>, soit <b>${d >= 0 ? '+' : '−'}${fE(Math.abs(d))}</b></span>${avant != null ? `<span>personnel / CA du mois : <b>${fP(avant) === fP(apres) ? fD(avant, 2) + ' % → ' + fD(apres, 2) + ' %' : fP(avant) + ' → ' + fP(apres)}</b> (cible ${String((M.P.budget || {}).cible || 17).replace('.', ',')} %)</span>` : ''}`;
  }
  const fpChange = () => { const f = st.fp, p = f && f.F && f.F.personne; if (!p || !f.form) { return {}; } const o = fpForm(p), c = {};
    FP_CHAMPS.forEach(k => { if (k === 'taux') { const t = tauxLu(f.form.taux); if (t != null && (p.taux == null || Math.abs(t - p.taux) >= 0.005)) { c.taux = t; } } else if (String(f.form[k] || '').trim() !== String(o[k] || '').trim()) { c[k] = String(f.form[k] || '').trim(); } }); return c; };
  function fpEnregistrer() {
    const f = st.fp, p = f && f.F && f.F.personne; if (!p || f.envoi) { return; }
    const c = fpChange(); if (!Object.keys(c).length) { return; }
    if (f.form.taux !== '' && tauxLu(f.form.taux) == null) { f.msg = ['err', 'Le taux horaire doit être un nombre (par exemple 15,80).']; rendre(); return; }
    const avant = {}; Object.keys(c).forEach(k => { avant[k] = p[k]; });
    f.envoi = true; f.msg = null; rendre();
    envoyerMagasin('PATCH', '/dashboard/equipe/personne', { id: f.id, champs: c, avant }).then(r => {
      if (st.fp !== f) { return; }
      f.F = r; f.form = fpForm(r.personne); f.msg = ['ok', r.inchange ? 'Rien n’avait changé.' : 'Enregistré dans TF Buddy.'];
      if (!r.inchange) { st.PM = null; relireTout(); }
    }).catch(e => { if (st.fp === f) { const o = {}; f.msg = ['err', e.code === 409 && !(e.j && e.j.refus) ? 'La fiche a changé au panel entre-temps : elle est relue, recommencez.' : echec(o, e, 'Pas enregistré : '), o.connecter]; if (e.code === 409) { lireFiche(); } } })
      .finally(() => { if (st.fp === f) { f.envoi = false; } rendre(); });
  }
  function fpNoter() {
    const f = st.fp, n = f && f.note; if (!n || !n.note || f.envoi) { return; }
    f.envoi = true; f.msg = null; rendre();
    envoyerMagasin('POST', '/dashboard/equipe/personne/evaluation', { id: f.id, service: n.service, date: n.date, note: n.note, mot: n.mot || '' })
      .then(r => { if (st.fp === f) { f.EV = r; f.msg = ['ok', n.ev ? 'Note modifiée.' : 'Note enregistrée.']; f.note = null; f.evInfo = null; } lireListe(); })
      .catch(e => { if (st.fp === f) { const o = {}; f.msg = ['err', echec(o, e, 'Pas enregistrée : '), o.connecter]; } })
      .finally(() => { if (st.fp === f) { f.envoi = false; } rendre(); });
  }

  /** Supprimer une note (04/12/2026) : `DELETE /evaluations/{id}` de TF Buddy, avec le compte du magasin seul. */
  function fpSupprimer(ev) {
    const f = st.fp; if (!f || f.envoi) { return; }
    f.envoi = true; f.msg = null; f.evInfo = null; rendre();
    envoyerMagasin('DELETE', '/dashboard/equipe/personne/evaluation', { id: f.id, evaluation: ev })
      .then(r => { if (st.fp === f) { f.EV = r; f.suppr = null; f.msg = ['ok', 'Note supprimée dans TF Buddy.']; } lireListe(); })
      .catch(e => { if (st.fp !== f) { return; } f.suppr = null;
        f.evInfo = e.j && e.j.refus ? { texte: e.message, connecter: true } : e.j && e.j.incertain ? { texte: 'Issue incertaine : TF Buddy n’a pas répondu. Relisez les notes avant de recommencer.', relire: true } : { texte: 'Pas supprimée : ' + e.message }; })
      .finally(() => { if (st.fp === f) { f.envoi = false; } rendre(); });
  }
  /** Après « Réinitialiser le PIN » ou « Corriger le téléphone » : la fiche et la liste se relisent. */
  function fpAcces(quoi) {
    const f = st.fp, P = f && f.F && f.F.personne; if (!P || !window.DashPersonnel) { return; }
    window.DashPersonnel.acces(st.shop, st.api, { id: P.id, nom: [P.prenom, P.nomFamille].filter(Boolean).join(' ') || P.affiche || 'cette personne', pays: P.pays, quoi },
      (type, msg) => { if (type !== 'relire') { flash(type, msg); } lireFiche(); lireListe(); });
  }

  function fpIdentite(p, C) {
    const f = st.fp, F = f.form, o = (k, v, l) => `<option value="${esc(k)}"${v === k ? ' selected' : ''}>${esc(l)}</option>`;
    const langues = Object.assign({}, C.langues); if (F.langue && !langues[F.langue]) { langues[F.langue] = F.langue.toUpperCase(); }
    const ch = (k, l, aide) => `<div class="eqp-fp-ch"><label for="eqp-fp-${k}">${l}</label><input class="input" id="eqp-fp-${k}" data-eqp-fp-champ="${k}" value="${esc(F[k] || '')}"${k === 'taux' ? ' inputmode="decimal"' : ''}>${aide ? `<div class="aide">${aide}</div>` : ''}</div>`;
    const M = fpMois(f.id);
    return `<div class="eqp-fp-cols">
      <div><h4>Identité</h4>${ch('prenom', 'Prénom')}${ch('nomFamille', 'Nom')}${ch('affiche', 'Nom affiché', 'sur la caisse, l’app employés et le planning imprimé')}
        <div class="eqp-fp-ch"><label for="eqp-fp-langue">Langue</label><select class="input" id="eqp-fp-langue" data-eqp-fp-champ="langue">${F.langue ? '' : '<option value="">—</option>'}${Object.entries(langues).map(([k, l]) => o(k, F.langue, l)).join('')}</select></div>
        <div class="eqp-fp-ch"><label>Fonction</label><span class="val">${esc((p.fonctions.length ? p.fonctions : p.roles).join(', ') || '—')}</span></div></div>
      <div><h4>Contrat et coût</h4>
        <div class="eqp-fp-ch"><label for="eqp-fp-contrat">Type de contrat</label><select class="input" id="eqp-fp-contrat" data-eqp-fp-champ="contrat">${F.contrat ? '' : '<option value="">— à préciser</option>'}${Object.entries(C.contrats).map(([k, l]) => o(k, F.contrat, l)).join('')}</select></div>
        <div class="eqp-fp-ch"><label for="eqp-fp-statut">Statut (maladie)</label><select class="input" id="eqp-fp-statut" data-eqp-fp-statut="${p.id}"${f.statutEnvoi ? ' disabled' : ''}>${p.statut ? '' : '<option value="">— à préciser (compté employé·e)</option>'}${Object.entries(C.statuts || {}).map(([k, l]) => o(k, p.statut || '', l)).join('')}</select><div class="aide">le salaire garanti d’une maladie : employé·e 100 % les 30 jours ; ouvrier·ère 100 %, 85,88 %, puis 25,88 % · gardé au cockpit</div></div>
        <div class="eqp-fp-ch"><label for="eqp-fp-role">Rôle</label><select class="input" id="eqp-fp-role" data-eqp-fp-champ="role">${Object.entries(C.roles).map(([k, l]) => o(k, F.role, l)).join('')}</select></div>
        ${ch('taux', 'Taux horaire (€/h)', (p.taux != null ? 'au panel : <b>' + fD(p.taux, 2) + ' €/h</b>' : 'pas de taux au panel : son coût ne compte pas') + (M && M.moyTaux ? ' · moyenne de l’équipe ' + fEh(M.moyTaux) : ''))}
        <h4 style="margin-top:14px">Accès</h4>
        <div class="eqp-fp-ch"><label>Téléphone</label><span class="val">${esc(p.telephone || '—')}${p.telValide === false ? ' · <span class="eqp-l-ko">à corriger : TF Buddy ne le reconnaît pas</span>' : ''}</span></div>
        <div class="eqp-fp-ch"><label>PIN de caisse</label><span class="val">${p.pin ? 'défini' : '<span class="eqp-l-ko">pas défini</span>'} · app employés ${p.appPrete ? 'prête' : 'pas prête'}</span></div>
        ${window.DashPersonnel && window.DashPersonnel.acces && p.role !== 'franchisee' && p.role !== 'franchise_partner'
          ? `<div class="eqp-fp-acces"><button type="button" class="linklike" data-eqp-acces="telephone">Corriger le téléphone</button><button type="button" class="linklike" data-eqp-acces="pin">Réinitialiser le PIN</button><span>avec le compte TF Buddy du magasin</span></div>`
          : '<p class="eqp-note" style="margin:4px 0 0">Les accès d’un·e franchisé·e se changent au panel TF Buddy.</p>'}
        ${window.DashPersonnel && p.role !== 'franchisee' && p.role !== 'franchise_partner' ? `<div class="eqp-fp-acces"><button type="button" class="pst-desact" data-eqp-desactiver="${p.id}">Désactiver cette personne</button><span>plus d’accès à la caisse ni à Kitchen ; son historique reste</span></div>` : ''}</div>
      <div class="eqp-fp-effet" data-eqp-fp-effet="1"${fpEffet() ? '' : ' hidden'}>${fpEffet()}</div></div>`;
  }
  function fpCout(p) {
    const M = fpMois(st.fp.id);
    if (!M) { return `<div class="eqp-attente">${st.Perr ? 'Le planning du mois ne se lit pas : ' + esc(st.Perr) : 'Lecture du planning ' + esc(deNom(moisLib())) + '…'}</div>`; }
    const k = (v, l, n) => `<div class="kpi"><div class="kpi__value">${v}</div><div class="kpi__label">${l}</div><div class="kpi__note">${n}</div></div>`;
    return `<section class="card eqp-kpis eqp-fp-kpis"><div class="kpi-row">
        ${k(p.taux != null ? fD(p.taux, 2) + '<span class="u">€/h</span>' : '—', 'Taux horaire', M.moyTaux ? 'moyenne de l’équipe ' + fEh(M.moyTaux) : '—')}
        ${k(fH(M.h), 'Heures ' + esc(deNom(MOIS[dt(st.mois).getMonth()])), M.n + ' service' + (M.n > 1 ? 's' : '') + ' au planning' + (M.hAbs ? ', ' + fHq(M.hAbs) + ' d’absence payée' : ''))}
        ${k(p.taux != null ? fE(M.cout) : '—', 'Coût du mois', M.coutMag && p.taux != null ? fP(100 * M.cout / M.coutMag) + ' du personnel du magasin' : '—')}
        ${k(fD(M.h / heuresEtp(M.P, 'mois'), 2), 'ETP', '1 ETP = ' + fH(etpDe(M.P).heuresMois) + ' par mois')}</div></section>
      <table class="eqp-fp-sem"><thead><tr><th>Semaine</th><th class="num">Services</th><th class="num">Heures</th><th class="num">Coût</th></tr></thead><tbody>
        ${M.semaines.map(w => `<tr><td>du ${esc(long(w.lundi).replace(/^\S+ /, ''))}</td><td class="num">${w.n || '—'}</td><td class="num">${w.h ? fH(w.h) : '—'}</td><td class="num">${w.h && p.taux != null ? fE(w.hEq * p.taux) : '—'}</td></tr>`).join('')}
        <tr class="tot"><td>${esc(moisLib())}</td><td class="num">${M.n}</td><td class="num">${fH(M.h)}</td><td class="num">${p.taux != null ? fE(M.cout) : '—'}</td></tr></tbody></table>
      <p class="eqp-note">Le mois ouvert dans le Planning (vue Mois). Coût = heures du planning × taux horaire ; une absence payée garde ses heures, à la part que paie le magasin (salaire garanti) ; TF Buddy ne garde pas le coût employeur (brut, charges) : il n’est pas ici.</p>`;
  }
  function fpEvaluations() {
    const f = st.fp, E = f.EV;
    if (f.EVerr) { return `<div class="eqp-err">Les évaluations ne se lisent pas : ${esc(f.EVerr)}</div>`; }
    if (!E) { return '<div class="eqp-attente">Lecture des évaluations…</div>'; }
    const notees = E.evaluations.filter(x => x.note != null), compte = [5, 4, 3, 2, 1].map(n => [n, notees.filter(x => x.note === n).length]), max = Math.max(1, ...compte.map(c => c[1]));
    const jl = d => /^\d{4}-\d{2}-\d{2}$/.test(d || '') ? esc(court(d)) + ' ' + esc(MOIS[dt(d).getMonth()]) : '—';
    // Une note ouverte depuis le planning sur un service déjà noté : c'est la modifier (04/12/2026).
    if (f.note && !f.note.ev) { const x = E.evaluations.find(y => y.service === f.note.service); if (x) { Object.assign(f.note, { ev: x.id, note: f.note.note || x.note || 0, mot: f.note.mot || x.mot || '' }); } }
    const form = (s, n) => `<div class="eqp-fp-li ouvert"><div class="d">${jl(s.date)}<small>${esc(s.de)}–${esc(s.a)}</small></div><div class="form"><span class="eqp-fp-et clic" role="group" aria-label="La note">${[1, 2, 3, 4, 5].map(k => `<button type="button" data-eqp-fp-etoile="${k}" aria-label="${k} sur 5" class="${k <= (n.note || 0) ? 'on' : ''}">★</button>`).join('')}</span>
          <textarea data-eqp-fp-mot="1" maxlength="500" placeholder="Un mot (facultatif) : ce qui était bien, ce qui est à reprendre">${esc(n.mot || '')}</textarea>
          <div class="eqp-fp-bt"><button class="btn btn--sm btn--primary" type="button" data-eqp-fp-noter="1"${n.note && !f.envoi ? '' : ' disabled'}>${f.envoi ? 'Envoi…' : (n.ev ? 'Enregistrer la modification' : 'Enregistrer la note')}</button><button class="btn btn--sm" type="button" data-eqp-fp-passer="1">Annuler</button></div></div></div>`;
    // Modifier (le même upsert de TF Buddy) et supprimer une note (04/12/2026, audit E, gênant 4).
    const actes = x => !x.service ? '' : f.suppr === x.id
      ? `<span class="eqp-fp-li-act"><span class="eqp-l-ko">Supprimer cette note ?</span><button class="linklike" type="button" data-eqp-fp-suppr-ok="${x.id}"${f.envoi ? ' disabled' : ''}>${f.envoi ? 'Suppression…' : 'Supprimer'}</button><button class="linklike" type="button" data-eqp-fp-suppr-non="1">Non</button></span>`
      : `<span class="eqp-fp-li-act"><button class="linklike" type="button" data-eqp-fp-modif="${x.id}">Modifier</button>${window.DashTfb ? `<button class="linklike" type="button" data-eqp-fp-suppr="${x.id}">Supprimer</button>` : ''}</span>`;
    const ligne = x => f.note && f.note.ev === x.id ? form(x, f.note) : `<div class="eqp-fp-li"><div class="d">${jl(x.date)}<small>${esc(x.de)}–${esc(x.a)}</small></div><div>${x.note != null ? etoiles(x.note) : '—'}</div><div class="c">${x.mot ? '« ' + esc(x.mot) + ' »' : '—'}${x.par ? `<small>notée par ${esc(x.par)}</small>` : ''}${actes(x)}</div></div>`;
    const aNoter = s => { const n = f.note && f.note.service === s.service ? f.note : null;
      return n ? form(s, n)
        : `<div class="eqp-fp-li"><div class="d">${jl(s.date)}<small>${esc(s.de)}–${esc(s.a)}</small></div><div>${etoiles(0)}</div><div class="c"><button class="linklike" type="button" data-eqp-fp-anoter="${s.service}" data-date="${esc(s.date)}">Noter ce service</button></div></div>`; };
    // Un service passé ouvert depuis le planning, hors des 14 derniers jours : sa note, en tête.
    const hors = f.note && !f.note.ev && !E.aNoter.some(s => s.service === f.note.service) ? `<h4>Noter le service</h4><div class="eqp-fp-liste" style="margin-bottom:14px">${form(f.note, f.note)}</div>` : '';
    const info = f.evInfo ? `<p class="eqp-note eqp-fp-evinfo">${esc(f.evInfo.texte)}${f.evInfo.connecter ? ' <button type="button" class="linklike" data-eqp-fp-connecter="1">Connecter le compte TF Buddy du magasin</button>' : ''}${f.evInfo.relire ? ' <button type="button" class="linklike" data-eqp-fp-relire-ev="1">Relire les notes</button>' : ''}</p>` : '';
    return `<div class="eqp-fp-ev"><div>${E.moyenne != null ? `<div class="eqp-fp-moy">${fD(E.moyenne, 1)}<small>/ 5</small></div><div style="margin-top:6px">${etoiles(E.moyenne, 'gros')}</div>` : '<div class="eqp-fp-moy">—</div>'}
        <div class="eqp-note" style="margin-top:6px">${notees.length} service${notees.length > 1 ? 's' : ''} noté${notees.length > 1 ? 's' : ''} · ${E.aNoter.length} à noter (${EQF_JOURS} derniers jours)</div>
        <div class="eqp-fp-histo">${compte.map(([n, k]) => `<div><span>${n} ★</span><span class="b"><i style="width:${(k / max * 100).toFixed(1)}%"></i></span><span>${k}</span></div>`).join('')}</div>
        <p class="eqp-note" style="margin-top:12px">Une note par service du planning, de 1 à 5, avec un mot.</p></div>
      <div>${info}${hors}${E.aNoter.length ? `<h4>À noter <span class="eqp-fp-tag">${E.aNoter.length} service${E.aNoter.length > 1 ? 's' : ''} passé${E.aNoter.length > 1 ? 's' : ''}</span></h4><div class="eqp-fp-liste" style="margin-bottom:14px">${E.aNoter.map(aNoter).join('')}</div>` : ''}
        <h4>Historique</h4> ${E.evaluations.length ? `<div class="eqp-fp-liste">${E.evaluations.slice(0, 12).map(ligne).join('')}</div>${E.evaluations.length > 12 ? `<p class="eqp-note">Et ${E.evaluations.length - 12} note${E.evaluations.length > 13 ? 's' : ''} plus ancienne${E.evaluations.length > 13 ? 's' : ''} (moyenne ci-contre).</p>` : ''}` : `<p class="eqp-note">${E.lues ? 'Aucune note pour l’instant.' : 'Le panel n’a pas rendu les notes de cette personne.'}</p>`}</div></div>`;
  }
  const EQF_JOURS = 14;
  /** Le graphique des 12 semaines : barres pour les ventes (un total), courbe pour le panier et les pièces (des moyennes). */
  function fpGraphe(V, mode, sel) {
    const S = V.semaines, W = 936, H = 268, g = 62, dr = 156, h = 18, b = 236, pw = W - g - dr, bande = pw / S.length, x = i => g + bande * (i + 0.5);
    const val = S.map(s => mode === 'euros' ? s.ca : mode === 'panier' ? s.panier : s.pieces);
    const refs = mode === 'euros' ? [] : [[V.equipe[mode], 'eq', 'équipe'], [V.cibles[mode], 'ci', 'cible du réseau']].filter(r => r[0] != null);
    const pres = val.filter(v => v != null).concat(refs.map(r => r[0]));
    const fmt = v => mode === 'euros' ? fE(v) : mode === 'panier' ? fD(v, 2) + ' €' : fD(v, 2);
    let lo, hi, pas;
    if (mode === 'euros') { const m = Math.max(100, ...pres) * 1.3, e = 10 ** Math.floor(Math.log10(m / 5)); pas = [1, 2, 2.5, 5, 10].map(k => k * e).find(k => m / k <= 6); lo = 0; hi = Math.ceil(m / pas) * pas; }
    else { const mn = Math.min(...pres), mx = Math.max(...pres), r = Math.max(mx - mn, mode === 'panier' ? 1 : 0.3); pas = mode === 'panier' ? (r > 4 ? 2 : r > 2 ? 1 : 0.5) : (r > 1.2 ? 0.4 : 0.2); lo = Math.floor((mn - r * 0.25) / pas) * pas; hi = Math.ceil((mx + r * 0.35) / pas) * pas; if (lo < 0) { lo = 0; } }
    const y = v => b - (v - lo) / (hi - lo) * (b - h);
    let s = '';
    for (let v = lo; v <= hi + 1e-9; v += pas) { s += `<line class="${Math.abs(v - lo) < 1e-9 ? 'axe' : 'gr'}" x1="${g}" x2="${W - dr}" y1="${y(v).toFixed(1)}" y2="${y(v).toFixed(1)}"/><text x="${g - 8}" y="${(y(v) + 4).toFixed(1)}" text-anchor="end">${mode === 'euros' ? fE(v) : fD(v, mode === 'panier' ? (pas < 1 ? 1 : 0) : 1) + (mode === 'panier' ? ' €' : '')}</text>`; }
    S.forEach((w, i) => { const d = dt(w.du); s += `<text x="${x(i).toFixed(1)}" y="${b + 18}" text-anchor="middle">${d.getDate()}/${d.getMonth() + 1}</text>`; });
    if (mode === 'euros') {
      const bw = bande * 0.56;
      val.forEach((v, i) => { if (!v) { return; } const x0 = x(i) - bw / 2, y0 = y(v), r = Math.min(4, (b - y0) / 2);
        s += `<path class="br${i === sel ? ' on' : ''}" d="M${x0.toFixed(1)},${b} V${(y0 + r).toFixed(1)} Q${x0.toFixed(1)},${y0.toFixed(1)} ${(x0 + r).toFixed(1)},${y0.toFixed(1)} H${(x0 + bw - r).toFixed(1)} Q${(x0 + bw).toFixed(1)},${y0.toFixed(1)} ${(x0 + bw).toFixed(1)},${(y0 + r).toFixed(1)} V${b} Z"/>`; });
      const n = val.filter(v => v > 0), moy = n.length ? n.reduce((a, c) => a + c, 0) / n.length : null;
      if (moy) { s += `<line class="ref eq" x1="${g}" x2="${W - dr}" y1="${y(moy).toFixed(1)}" y2="${y(moy).toFixed(1)}"/><text class="ref eq" x="${W - dr + 8}" y="${(y(moy) + 4).toFixed(1)}">sa moyenne ${fE(moy)}</text>`; }
    } else {
      refs.forEach(([v, cl, l]) => { s += `<line class="ref ${cl}" x1="${g}" x2="${W - dr}" y1="${y(v).toFixed(1)}" y2="${y(v).toFixed(1)}"/><text class="ref ${cl}" x="${W - dr + 8}" y="${(y(v) + 4).toFixed(1)}">${l} ${fmt(v)}</text>`; });
      if (sel != null) { s += `<line class="cx" x1="${x(sel).toFixed(1)}" x2="${x(sel).toFixed(1)}" y1="${h}" y2="${b}"/>`; }
      // La courbe, coupée là où une semaine n'a pas de valeur.
      let seg = []; const tracer = () => { if (seg.length > 1) { s += `<polyline class="ln" points="${seg.join(' ')}"/>`; } seg = []; };
      val.forEach((v, i) => { if (v == null) { tracer(); } else { seg.push(x(i).toFixed(1) + ',' + y(v).toFixed(1)); } }); tracer();
      val.forEach((v, i) => { if (v != null) { s += `<circle class="pt" cx="${x(i).toFixed(1)}" cy="${y(v).toFixed(1)}" r="${i === sel ? 5 : 4}"/>`; } });
    }
    // Les zones de survol : une par semaine, plus larges que la marque.
    S.forEach((w, i) => { s += `<rect class="hit" data-eqp-fp-sem="${i}" x="${(g + bande * i).toFixed(1)}" y="${h}" width="${bande.toFixed(1)}" height="${b - h}"/>`; });
    let tip = '';
    if (sel != null && S[sel]) {
      const w = S[sel], d = dt(w.du), gauche = x(sel) > W / 2;
      // Posée dans une zone vide : au-dessus des barres (ventes) ; sinon, du côté du tracé opposé à la valeur.
      const vy = val[sel] != null ? y(val[sel]) : b, haut = mode === 'euros' ? 2 : (vy < (h + b) / 2 ? b - 58 : h + 2);
      tip = `<div class="eqp-fp-tip" style="${gauche ? 'right:' + ((W - x(sel) + 12) / W * 100).toFixed(2) : 'left:' + ((x(sel) + 12) / W * 100).toFixed(2)}%;top:${(haut / H * 100).toFixed(2)}%"><b>Semaine du ${d.getDate()} ${esc(MOIS[d.getMonth()])} · ${fE(w.ca)}</b><span>${w.tickets} tickets · panier ${w.panier != null ? fD(w.panier, 2) + ' €' : '—'} · ${w.pieces != null ? fD(w.pieces, 2) + ' pièces' : 'pièces —'}</span>${w.jours < 7 ? `<span>${w.jours} jour${w.jours > 1 ? 's' : ''} sur 7 lus</span>` : ''}</div>`;
    }
    return `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="${mode === 'euros' ? 'Ventes en euros' : mode === 'panier' ? 'Panier moyen' : 'Pièces par ticket'}, ${S.length} dernières semaines">${s}</svg>${tip}`;
  }
  function fpVentes() {
    const f = st.fp, V = f.VT;
    if (f.VTerr) { return `<div class="eqp-err">Les ventes ne se lisent pas : ${esc(f.VTerr)}</div>`; }
    if (!V) { return '<div class="eqp-attente">Lecture des ventes des 12 dernières semaines…</div>'; }
    const T = V.total, E = V.equipe, Ci = V.cibles, S = V.semaines, sel = f.survol != null ? f.survol : (() => { for (let i = S.length - 1; i >= 0; i--) { if (S[i].tickets) { return i; } } return null; })();
    const k = (v, l, n) => `<div class="kpi"><div class="kpi__value">${v}</div><div class="kpi__label">${l}</div><div class="kpi__note">${n}</div></div>`;
    const d0 = dt(S[0].du), d1 = dt(S[S.length - 1].du); d1.setDate(d1.getDate() + 6);
    const titre = { euros: 'Ventes en euros, par semaine', panier: 'Panier moyen, par semaine', pieces: 'Pièces par ticket, par semaine' }[f.mode];
    const C = V.couverture, trous = C.ventes < C.jours || C.lignes < C.jours;
    const tableau = `<table class="eqp-fp-sem"><thead><tr><th>Semaine du</th><th class="num">Vendu</th><th class="num">Tickets</th><th class="num">Panier</th><th class="num">Pièces / ticket</th></tr></thead><tbody>${S.map(w => { const d = dt(w.du); return `<tr><td>${d.getDate()} ${esc(MOIS[d.getMonth()])}</td><td class="num">${w.tickets ? fE(w.ca) : '—'}</td><td class="num">${w.tickets || '—'}</td><td class="num">${w.panier != null ? fD(w.panier, 2) + ' €' : '—'}</td><td class="num">${w.pieces != null ? fD(w.pieces, 2) : '—'}</td></tr>`; }).join('')}</tbody></table>`;
    return `<section class="card eqp-kpis eqp-fp-kpis"><div class="kpi-row">
        ${k(fE(T.ca), 'Vendu · 12 semaines', T.part != null ? fP(T.part) + ' des ventes du magasin' : '—')}
        ${k(T.panier != null ? fD(T.panier, 2) + ' €' : '—', 'Panier moyen', (E.panier != null ? 'équipe ' + fD(E.panier, 2) + ' €' : '') + ' · cible ' + fD(Ci.panier, 2) + ' €')}
        ${k(T.pieces != null ? fD(T.pieces, 2) : '—', 'Pièces par ticket', (E.pieces != null ? 'équipe ' + fD(E.pieces, 2) : '') + ' · cible ' + fD(Ci.pieces, 1))}
        ${k(T.tickets.toLocaleString('fr-BE').replace(/\s/g, ' '), 'Tickets', fD(T.tickets / S.length, 0) + ' par semaine')}
        ${k(V.rang ? V.rang.position + '<sup>e</sup><span class="u">/ ' + V.rang.sur + '</span>' : '—', 'Rang au panier moyen', V.rang ? 'dans l’équipe, 30 tickets au moins' : 'moins de 30 tickets sur la période')}</div></section>
      <div class="eqp-fp-gt"><div><h4>${titre}</h4><span class="eqp-note">les 12 dernières semaines complètes, du ${d0.getDate()} ${esc(MOIS[d0.getMonth()])} au ${d1.getDate()} ${esc(MOIS[d1.getMonth()])}</span></div><span class="eqp-sp"></span>
        <div class="seg" role="group" aria-label="La mesure">${[['euros', 'Ventes en €'], ['panier', 'Panier moyen'], ['pieces', 'Pièces par ticket']].map(([m, l]) => `<button type="button" data-eqp-fp-mode="${m}" class="${f.mode === m ? 'is-on' : ''}">${l}</button>`).join('')}</div>
        <button class="linklike" type="button" data-eqp-fp-tableau="1">${f.tableau ? 'Voir le graphique' : 'Voir en tableau'}</button></div>
      ${f.tableau ? tableau : `<div class="eqp-fp-gr" data-eqp-fp-gr="1">${fpGraphe(V, f.mode, sel)}</div>`}
      <p class="eqp-note" style="margin:6px 0 0">${f.mode === 'euros' ? 'Le trait gris : sa moyenne sur les semaines vendues.' : 'Les traits : la moyenne de l’équipe (gris) et la cible du réseau (bleu).'} Pièces par ticket = lignes par ticket, la règle du cockpit (un ticket de 3 croissants compte 1).${trous ? ` Lus : ${C.ventes} jours sur ${C.jours} pour les ventes, ${C.lignes} pour les pièces (la moisson des tickets complète le reste chaque heure).` : ''}</p>`;
  }
  /** Compétences et postes (lot 4 de la reprise de l'audit E, 04/12/2026, confort 8 et 9) : le poste de carrière et son
   *  niveau, ce que le niveau demande (compétences par section, l'acquis en noir, le manquant en bordeaux ; les exigences),
   *  ce qui manque pour le niveau suivant ; « Modifier » attribue un niveau ou retire le poste (le compte du magasin). */
  function fpNiveaux() {
    const f = st.fp, N = f.NV;
    // Sans le compte du magasin : le même lien « Connecter » que les autres refus (05/12/2026, audit complet, part 2, A4).
    if (!N) { return f.NVerr ? `<p class="eqp-err">Les postes et niveaux ne se lisent pas : ${esc(f.NVerr)}${lienConnecter({ connecter: f.NVrefus })}</p>` : '<p class="eqp-note">Lecture des postes et niveaux dans TF Buddy…</p>'; }
    const info = f.nvInfo ? `<p class="${f.nvInfo.ko ? 'eqp-fp-manque' : 'eqp-note'}" role="status">${esc(f.nvInfo.texte)}${f.nvInfo.connecter ? ' <button type="button" class="linklike" data-eqp-fp-connecter="1">Connecter le compte TF Buddy du magasin</button>' : ''}${f.nvInfo.relire ? ' <button type="button" class="linklike" data-eqp-fp-nv-relire="1">Relire</button>' : ''}</p>` : '';
    if (f.nvEdit) {
      const lignes = N.postes.filter(x => !x.horsListe).map(x => { const v = f.nvEdit[x.id];
        return `<tr><td>${esc(x.nom)}</td><td><select class="input" data-eqp-fp-nv="${x.id}"${f.envoi ? ' disabled' : ''}><option value=""${v === '' ? ' selected' : ''}>— pas ce poste</option>${x.niveau === null ? `<option value="0"${v === '0' ? ' selected' : ''}>sans niveau</option>` : ''}${x.niveaux.map(l => `<option value="${l.id}"${String(v) === String(l.id) ? ' selected' : ''}>${esc(l.nom)}</option>`).join('')}</select></td></tr>`; }).join('');
      const n = fpNvChange().length;
      return `<table class="eqp-fp-nvt"><thead><tr><th>Poste</th><th>Niveau</th></tr></thead><tbody>${lignes}</tbody></table>${info}
        <div class="eqp-fp-nva"><button type="button" class="btn btn--sm btn--primary${f.envoi ? ' is-busy' : ''}" data-eqp-fp-nv-enr="1"${n && !f.envoi && !f.nvIncertain ? '' : ' disabled'}>${f.envoi ? 'Envoi…' : 'Enregistrer dans TF Buddy'}</button><button type="button" class="btn btn--sm btn--ghost" data-eqp-fp-nv-annuler="1"${f.envoi ? ' disabled' : ''}>Annuler</button></div>`;
    }
    const A = N.postes.filter(x => x.niveau !== false);
    const comp = L => { const S = new Map(); L.forEach(c => { const k = c.section || 'Autres'; if (!S.has(k)) { S.set(k, []); } S.get(k).push(c); });
      return [...S].map(([k, C]) => `<div class="eqp-fp-sec"><span class="eqp-fp-sec-n">${esc(k)}</span> ${C.map(c => `<span class="${c.acquise ? '' : 'eqp-fp-manque'}">${esc(c.nom)}</span>`).join(' · ')}</div>`).join(''); };
    const bloc = x => {
      const i = x.niveaux.findIndex(l => l.id === x.niveau), l = x.niveaux[i], sv = i >= 0 ? x.niveaux[i + 1] : x.niveaux[0];
      if (!l) { return `<div class="eqp-fp-pos"><b>${esc(x.nom)}</b> · <span class="eqp-fp-manque">niveau à choisir</span></div>`; }
      const ok = l.competences.filter(c => c.acquise).length, manque = sv ? sv.competences.filter(c => !c.acquise) : [];
      return `<div class="eqp-fp-pos"><b>${esc(x.nom)}</b> · ${esc(l.nom)}${x.horsListe ? ' <span class="eqp-note">(hors de l’app employés)</span>' : ''}</div>
        ${l.competences.length ? `<div class="eqp-fp-lv"><span class="eqp-note">Compétences du niveau : ${ok} sur ${l.competences.length}${ok < l.competences.length ? ', le manquant en bordeaux' : ''}</span>${comp(l.competences)}</div>` : ''}
        ${l.exigences.length ? `<div class="eqp-fp-lv eqp-note">Exigences : ${l.exigences.map(e => esc(e.nom)).join(' · ')}</div>` : ''}
        ${sv ? `<div class="eqp-fp-lv eqp-note">Pour « ${esc(sv.nom)} » : ${manque.length ? 'il manque ' + manque.map(c => esc(c.nom)).join(', ') : 'toutes les compétences sont acquises'}${sv.exigences.length ? ' ; ' + sv.exigences.map(e => esc(e.nom)).join(', ') : ''}.</div>` : ''}`;
    };
    return (A.length ? A.map(bloc).join('') : '<p class="eqp-note">Aucun poste de carrière dans TF Buddy.</p>') + info
      + (N.postes.some(x => !x.horsListe) ? `<div style="margin-top:10px"><button class="btn btn--sm" type="button" data-eqp-fp-nv-modif="1"${st.fp.F.personne.actif ? '' : ' disabled'}>Modifier le poste et le niveau</button></div>` : '');
  }
  /** Les lignes changées de « Modifier le poste et le niveau » : [{poste, niveau | null}]. */
  function fpNvChange() {
    const f = st.fp; if (!f || !f.nvEdit || !f.NV) { return []; }
    return f.NV.postes.filter(x => !x.horsListe && f.nvEdit[x.id] !== '0').map(x => ({ poste: x.id, niveau: f.nvEdit[x.id] === '' ? null : +f.nvEdit[x.id], avant: x.niveau }))
      .filter(c => c.niveau === null ? c.avant !== false : c.niveau !== c.avant).map(({ poste, niveau }) => ({ poste, niveau }));
  }
  /** Les changements partent un à un (TF Buddy : un poste par appel) ; le premier refus ou silence arrête la suite. */
  function fpNvEnregistrer() {
    const f = st.fp, L = fpNvChange(); if (!f || f.envoi || !L.length) { return; }
    f.envoi = true; f.nvInfo = null; rendre();
    let fait = 0;
    const suivant = () => { if (!L.length) { return Promise.resolve(); } const c = L.shift();
      return envoyerMagasin('POST', '/dashboard/equipe/personne/niveaux', { id: f.id, poste: c.poste, niveau: c.niveau }).then(r => { fait++; if (st.fp === f) { f.NV = r; } return suivant(); }); };
    suivant().then(() => { if (st.fp !== f) { return; } f.nvEdit = null; f.msg = ['ok', 'Poste et niveau enregistrés dans TF Buddy.']; lireFiche(); lireListe(); })
      .catch(e => { if (st.fp !== f) { return; } const deja = fait ? ` (${fait} changement${fait > 1 ? 's' : ''} déjà enregistré${fait > 1 ? 's' : ''})` : '';
        f.nvInfo = e.j && e.j.refus ? { texte: e.message, connecter: true, ko: true } : e.j && e.j.incertain ? { texte: 'Issue incertaine : TF Buddy n’a pas répondu' + deja + '. Relisez avant de recommencer.', relire: true, ko: true } : { texte: 'Pas enregistré : ' + e.message + deja, ko: true };
        if (e.j && e.j.incertain) { f.nvIncertain = true; } })
      .finally(() => { if (st.fp === f) { f.envoi = false; } rendre(); });
  }
  function fpCompetences(p) {
    return `<div class="eqp-fp-cols"><div><h4>Poste et niveau</h4>${fpNiveaux()}</div>
      <div><h4>Compétences acquises</h4>${p.competences.length ? `<div class="eqp-fp-chips">${p.competences.map(c => `<span class="chip chip--ok">✓ ${esc(c)}</span>`).join('')}</div>` : '<p class="eqp-note">Aucune compétence enregistrée dans TF Buddy.</p>'}
        <h4 style="margin-top:16px">Postes de travail</h4>${p.postes.length ? `<div class="eqp-fp-chips">${p.postes.map(x => `<span class="chip chip--neutral">${esc(x.nom || '#' + x.id)}</span>`).join('')}</div>` : '<p class="eqp-note">Aucun poste de travail.</p>'}
        <div style="margin-top:12px"><button class="btn btn--sm" type="button" data-eqp-fp-postes="1">Modifier ses postes de travail</button></div>
        <p class="eqp-note">Les postes de travail disent ses produits et ses secteurs (onglet Responsabilités). Une compétence s’acquiert par la formation, dans TF Buddy.</p></div></div>`;
  }
  /* L'onglet « Horaire » (29/12/2026, panel/src/equipe_horaire.php) : ce que la personne veut et peut, pour l'horaire proposé.
   * Gardé dans le dashboard, chiffré ; « jamais avec » n'est visible que du magasin. */
  const HO_J = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'], HO_M = { mat: 'matin', am: 'après-midi' };
  const hoDis = () => st.fp && st.fp.envoi ? ' disabled' : '';   // rien ne se change pendant l'envoi : la réponse remplace la saisie
  const HO_V = { O: ['o', 'oui'], E: ['s', 'à éviter'], J: ['x', 'jamais'] }, HO_SUITE = { O: 'E', E: 'J', J: 'O' };
  function hoForm(r) {
    const c = r.conditions, n = v => v == null ? '' : String(v).replace('.', ','), b = v => v == null ? '' : v ? 'oui' : 'non', q = v => (r.equipe || []).some(e => e.id === v) ? String(v) : '';
    return { mat: c.mat, am: c.am, hMin: n(c.hMin), hMax: n(c.hMax), jours: n(c.jours), weekends: n(c.weekends), seul: b(c.seul), ouvrir: b(c.ouvrir), fermer: b(c.fermer), avec: q(c.avec), jamaisAvec: q(c.jamaisAvec), remarque: c.remarque || '' };
  }
  const hoChange = f => !!f.HO && (!!f.HO.illisible || (!!f.HO.appIllisible && !f.HO.gardee) || JSON.stringify(f.ho) !== JSON.stringify(hoForm(f.HO)));
  const hoBouton = (k, j, v) => `<button type="button" class="${HO_V[v][0]}" data-eqp-ho-case="${k}${j}"${hoDis()} aria-label="${HO_J[j]} ${HO_M[k]} : ${HO_V[v][1]}">${HO_V[v][1]}</button>`;
  function fpHoraire(p) {
    const f = st.fp, r = f.HO, F = f.ho;
    if (f.HOerr) { return `<div class="eqp-err">Les conditions ne se lisent pas : ${esc(f.HOerr)} <button type="button" class="linklike" data-eqp-ho-relire="1">Réessayer</button></div>`; }
    if (!r) { return '<div class="eqp-attente">Lecture des conditions…</div>'; }
    const nom = p.prenom || p.nom, ch = (l, v, aide, k) => `<div class="eqp-fp-ch"><label${k ? ` for="eqp-ho-${k}"` : ''}>${l}</label>${v}${aide ? `<div class="aide">${aide}</div>` : ''}</div>`;
    const num = (k, ph, l) => `<input class="input" id="eqp-ho-${k}" data-eqp-ho="${k}" inputmode="decimal" value="${esc(F[k])}" placeholder="${ph}"${l ? ` aria-label="${l}"` : ''}${hoDis()}>`;
    const on = (k, def) => `<select class="input" id="eqp-ho-${k}" data-eqp-ho="${k}"${hoDis()}>${r.conditions[k] == null ? `<option value="">Pas dit (compté ${def})</option>` : ''}<option value="oui"${F[k] === 'oui' ? ' selected' : ''}>Oui</option><option value="non"${F[k] === 'non' ? ' selected' : ''}>Non</option></select>`;
    const qui = k => `<select class="input" id="eqp-ho-${k}" data-eqp-ho="${k}"${hoDis()}><option value="">—</option>${r.equipe.map(e => `<option value="${e.id}"${F[k] === String(e.id) ? ' selected' : ''}>${esc(e.nom)}</option>`).join('')}</select>`;
    const src = r.illisible ? 'Les conditions gardées ne se lisent plus : remettez-les et enregistrez.' : r.gardee ? 'Réglé par le magasin ; un clic change une case.' : r.appIllisible ? 'Ses disponibilités de l’app ne se lisent pas : mettez-les ici et enregistrez.' : r.app ? `Coché par ${esc(nom)} dans l’app employés ; un clic change une case.` : 'Rien de dit : libre partout. Un clic change une case.';
    const app = r.appChange.length ? `<div class="eqp-ho-app"><span>${esc(nom)} a changé ses disponibilités dans l’app : ${esc(r.appChange.map(x => x.dit).join(' ; '))}.</span><button type="button" class="btn btn--sm" data-eqp-ho-app="reprendre"${hoDis()}>Reprendre</button><button type="button" class="linklike" data-eqp-ho-app="garder"${hoDis()}>Garder les miennes</button></div>` : '';
    return `<div class="eqp-fp-cols"><div><h4>Disponibilités</h4>${app}<div class="eqp-ho-g"><span></span>${HO_J.map(x => `<span class="j">${x.slice(0, 3)}</span>`).join('')}${['mat', 'am'].map(k => `<span class="l">${k === 'mat' ? 'Matin' : 'Après-midi'}</span>${[...F[k]].map((v, j) => hoBouton(k, j, v)).join('')}`).join('')}</div>
        <p class="eqp-note" style="margin:0 0 16px">${src} Un service qui commence avant midi est du matin.</p>
        <h4>Avec qui</h4>${ch('De préférence avec', qui('avec'), '', 'avec')}${ch('Jamais avec', qui('jamaisAvec'), 'visible du magasin seulement, jamais dans l’app', 'jamaisAvec')}${ch('Remarque', `<input class="input" id="eqp-ho-remarque" data-eqp-ho="remarque" maxlength="200" value="${esc(F.remarque)}"${hoDis()}>`, 'pour vous : le calcul ne la lit pas', 'remarque')}</div>
      <div><h4>Combien</h4>${ch('Heures par semaine', `<div class="eqp-ho-2">de ${num('hMin', '—', 'Heures par semaine, au moins')} à ${num('hMax', '38', 'Heures par semaine, au plus')} h</div>`)}${ch('Jours par semaine', `<div class="eqp-ho-2">${num('jours', '5')} au plus</div>`, '', 'jours')}${ch('Week-ends par mois', `<div class="eqp-ho-2">${num('weekends', '—')} au plus</div>`, '', 'weekends')}
        <h4 style="margin-top:14px">Ce ${/^[aeiouhàâéèêëîïôöùûü]/i.test(nom) ? 'qu’' : 'que '}${esc(nom)} peut faire</h4>${ch('Seul·e au comptoir', on('seul', 'non'), '', 'seul')}${ch('Ouvrir le magasin', on('ouvrir', 'oui'), '', 'ouvrir')}${ch('Fermer le magasin', on('fermer', 'oui'), '', 'fermer')}</div></div>`;
  }
  /** Garder les conditions ; `F` : le formulaire à envoyer (« Garder les miennes » renvoie ce qui est déjà gardé, et laisse
   *  la saisie en cours, `suite`). `app` : ce que l'écran a montré de l'app ; un changement fait depuis restera signalé. */
  function hoEnregistrer(F, suite) {
    const f = st.fp; if (!f || !f.HO || f.envoi) { return; }
    const n = v => { const t = String(v).trim().replace(',', '.'); return t === '' ? null : /^\d+(\.\d+)?$/.test(t) ? +t : NaN; }, b = v => v === '' ? null : v === 'oui', q = v => v ? +v : null;
    const c = { mat: F.mat, am: F.am, hMin: n(F.hMin), hMax: n(F.hMax), jours: n(F.jours), weekends: n(F.weekends), seul: b(F.seul), ouvrir: b(F.ouvrir), fermer: b(F.fermer), avec: q(F.avec), jamaisAvec: q(F.jamaisAvec), remarque: F.remarque };
    if (['hMin', 'hMax', 'jours', 'weekends'].some(k => Number.isNaN(c[k]))) { f.msg = ['err', 'Les heures, les jours et les week-ends sont des nombres.']; rendre(); return; }
    f.envoi = true; f.msg = null; rendre();
    envoyer('POST', '/dashboard/equipe/personne/horaire', { id: f.id, conditions: c, app: f.HO.app }).then(r => { if (st.fp === f) { f.HO = r; f.ho = suite || hoForm(r); f.msg = ['ok', suite ? 'Vos disponibilités restent ; le reste de votre saisie n’est pas encore enregistré.' : 'Gardé dans le dashboard.']; } })
      .catch(e => { if (st.fp === f) { f.msg = ['err', 'Pas gardé : ' + point(e.message)]; } }).finally(() => { if (st.fp === f) { f.envoi = false; } rendre(); });
  }
  function rendFichePersonne() {
    const f = st.fp; if (!f) { return ''; }
    const F = f.F, p = F && F.personne;
    const tete = p ? `<div class="eqp-fp-tete"><span class="eqp-av eqp-fp-av">${esc(ini(p.nom))}</span><div><div class="eqp-fp-nm">${esc(p.nom)}</div>
        <div class="eqp-fp-chips">${(p.fonctions.length ? p.fonctions : p.roles).slice(0, 2).map(x => `<span class="chip chip--neutral">${esc(x)}</span>`).join('')}${p.contrat ? `<span class="chip chip--neutral">${esc(F.choix.contrats[p.contrat])}</span>` : ''}${p.franchise ? '<span class="chip chip--neutral">Franchisé·e</span>' : ''}<span class="chip ${p.actif ? 'chip--ok' : 'chip--draft'}">${p.actif ? 'Active' : 'Désactivée'}</span></div></div>
        <button type="button" class="eqp-fo-x" data-eqp-fp-fermer="1" aria-label="Fermer">×</button></div>`
      : `<div class="eqp-fp-tete"><div class="eqp-fp-nm">${f.Ferr ? 'La fiche ne se lit pas' : 'Lecture de la fiche…'}</div><button type="button" class="eqp-fo-x" data-eqp-fp-fermer="1" aria-label="Fermer">×</button></div>`;
    const nav = `<nav class="page-tabs eqp-fp-tabs" aria-label="La fiche">${fpOnglets().map(([k, l]) => `<button type="button" class="page-tabs__tab${f.onglet === k ? ' is-on' : ''}" data-eqp-fp-onglet="${k}">${l}${k === 'evaluations' && f.EV && f.EV.aNoter.length ? ` <span class="page-tabs__count">${f.EV.aNoter.length} à noter</span>` : ''}</button>`).join('')}</nav>`;
    let corps = '', pied = '';
    if (f.Ferr) { corps = `<div class="eqp-err">${esc(f.Ferr)} <button type="button" class="linklike" data-eqp-fp-relire="1">Réessayer</button></div>`; }
    else if (!p) { corps = '<div class="eqp-attente">Lecture de la fiche…</div>'; }
    else if (f.onglet === 'identite') {
      corps = fpIdentite(p, F.choix);
      const n = Object.keys(fpChange()).length;
      pied = `<span class="eqp-note">Écrit dans TF Buddy ; rien n’est envoyé avant « Enregistrer ».</span><span class="eqp-sp"></span><button class="btn" type="button" data-eqp-fp-reset="1"${n && !f.envoi ? '' : ' disabled'}>Annuler</button><button class="btn btn--primary" type="button" data-eqp-fp-enr="1"${n && !f.envoi && p.actif ? '' : ' disabled'}>${f.envoi ? 'Enregistrement…' : 'Enregistrer'}</button>`;
    }
    else if (f.onglet === 'horaire') {
      corps = fpHoraire(p);
      const n = hoChange(f) && !f.envoi;
      pied = `<span class="eqp-note">Gardé dans le dashboard, pas dans TF Buddy.</span><span class="eqp-sp"></span><button class="btn" type="button" data-eqp-ho-reset="1"${n ? '' : ' disabled'}>Annuler</button><button class="btn btn--primary" type="button" data-eqp-ho-enr="1"${n ? '' : ' disabled'}>${f.envoi ? 'Enregistrement…' : 'Enregistrer'}</button>`;
    }
    else if (f.onglet === 'cout') { corps = fpCout(p); }
    else if (f.onglet === 'evaluations') { corps = fpEvaluations(); }
    else if (f.onglet === 'ventes') { corps = fpVentes(); }
    else if (f.onglet === 'competences') { corps = fpCompetences(p); }
    else { corps = `<div class="eqp-fp-primes"><p>Les primes ${esc(deNom(p.prenom || p.nom))} sont dans la page des primes de l’équipe : chaque prime, sa place, ce qu’elle a déjà gagné ce mois-ci, comme elle le voit dans « Mes primes ».</p>${p.franchise ? '<p class="eqp-note">Franchisé·e : hors primes (dans les statistiques seulement).</p>' : ''}${st.primes ? '<button class="btn btn--primary" type="button" data-eqp-fp-primes="1">Ouvrir les primes de l’équipe</button>' : ''}</div>`; }
    const msg = f.msg ? `<div class="eqp-flash ${f.msg[0] === 'ok' ? 'ok' : 'ko'}" role="status">${esc(f.msg[1])}${lienConnecter({ connecter: f.msg[2] })}</div>` : '';
    return `<div class="eqp-voile eqp-fp-voile" data-eqp-fp-fermer="1"><div class="eqp-mod eqp-fp card" role="dialog" aria-modal="true" aria-label="Fiche ${esc(p ? deNom(p.nom) : 'de la personne')}" data-eqp-garde="1">${tete}${nav}<div class="eqp-fp-corps">${msg}${corps}</div>${pied ? `<div class="eqp-fp-pied">${pied}</div>` : ''}</div></div>`;
  }
  function fpBrancher(el, on) {
    on('[data-eqp-fiche]', 'click', e => { e.stopPropagation(); ouvrirFiche(+e.currentTarget.dataset.eqpFiche); });
    if (!st.fp) { return; }
    const f = st.fp;
    on('[data-eqp-fp-fermer]', 'click', e => { if (e.target !== e.currentTarget || f.envoi) { return; } st.fp = null; rendre(); });
    on('[data-eqp-fp-onglet]', 'click', e => { f.onglet = e.currentTarget.dataset.eqpFpOnglet; f.msg = null; fpCharger(); rendre(); });
    on('[data-eqp-fp-relire]', 'click', () => { lireFiche(); rendre(); });
    on('[data-eqp-fp-champ]', 'input', e => {
      f.form[e.target.dataset.eqpFpChamp] = e.target.value;
      const z = el.querySelector('[data-eqp-fp-effet]'); if (z) { const h = fpEffet(); z.innerHTML = h; z.hidden = !h; }
      const n = Object.keys(fpChange()).length, b1 = el.querySelector('[data-eqp-fp-enr]'), b2 = el.querySelector('[data-eqp-fp-reset]');
      if (b1) { b1.disabled = !n || f.envoi; } if (b2) { b2.disabled = !n || f.envoi; }
    });
    on('[data-eqp-fp-reset]', 'click', () => { f.form = fpForm(f.F.personne); f.msg = null; rendre(); });
    on('[data-eqp-fp-enr]', 'click', fpEnregistrer);
    // L'onglet Horaire : la case et les boutons du pied changent sur place, le champ en cours garde le curseur.
    const hoPied = () => { const n = hoChange(f) && !f.envoi; ['[data-eqp-ho-enr]', '[data-eqp-ho-reset]'].forEach(s => { const b = el.querySelector(s); if (b) { b.disabled = !n; } }); };
    on('[data-eqp-ho-case]', 'click', e => { const b = e.currentTarget, m = /^(mat|am)(\d)$/.exec(b.dataset.eqpHoCase), k = m[1], j = +m[2], v = HO_SUITE[f.ho[k][j]];
      f.ho[k] = f.ho[k].slice(0, j) + v + f.ho[k].slice(j + 1); b.className = HO_V[v][0]; b.textContent = HO_V[v][1]; b.setAttribute('aria-label', `${HO_J[j]} ${HO_M[k]} : ${HO_V[v][1]}`); hoPied(); });
    on('[data-eqp-ho]', 'input', e => { f.ho[e.target.dataset.eqpHo] = e.target.value; hoPied(); });
    on('[data-eqp-ho-reset]', 'click', () => { f.ho = hoForm(f.HO); f.msg = null; rendre(); });
    on('[data-eqp-ho-enr]', 'click', () => hoEnregistrer(f.ho));
    on('[data-eqp-ho-relire]', 'click', () => { f.HOerr = null; fpCharger(); rendre(); });
    on('[data-eqp-ho-app]', 'click', e => { if (e.currentTarget.dataset.eqpHoApp === 'garder') { hoEnregistrer(hoForm(f.HO), hoChange(f) ? Object.assign({}, f.ho) : null); return; }
      f.HO.appChange.forEach(x => { f.ho[x.moment] = f.ho[x.moment].slice(0, x.jour) + x.valeur + f.ho[x.moment].slice(x.jour + 1); }); rendre(); });
    on('[data-eqp-fp-anoter]', 'click', e => { const b = e.currentTarget; f.note = { service: +b.dataset.eqpFpAnoter, date: b.dataset.date, note: 0, mot: '' }; f.msg = null; rendre(); });
    on('[data-eqp-fp-etoile]', 'click', e => { f.note.note = +e.currentTarget.dataset.eqpFpEtoile; rendre(); });
    on('[data-eqp-fp-mot]', 'input', e => { f.note.mot = e.target.value; });
    on('[data-eqp-fp-passer]', 'click', () => { f.note = null; rendre(); });
    on('[data-eqp-fp-modif]', 'click', e => { const x = (f.EV ? f.EV.evaluations : []).find(y => y.id === +e.currentTarget.dataset.eqpFpModif); if (x) { f.note = { ev: x.id, service: x.service, date: x.date, de: x.de, a: x.a, note: x.note || 0, mot: x.mot || '' }; f.suppr = null; f.msg = null; rendre(); } });
    on('[data-eqp-fp-suppr]', 'click', e => { f.suppr = +e.currentTarget.dataset.eqpFpSuppr; f.note = null; f.msg = null; rendre(); });
    on('[data-eqp-fp-suppr-non]', 'click', () => { f.suppr = null; rendre(); });
    on('[data-eqp-fp-suppr-ok]', 'click', e => fpSupprimer(+e.currentTarget.dataset.eqpFpSupprOk));
    on('[data-eqp-fp-relire-ev]', 'click', () => { f.EV = null; f.EVerr = null; f.evInfo = null; fpCharger(); rendre(); });
    on('[data-eqp-fp-connecter]', 'click', () => { if (window.DashTfb) { window.DashTfb.ouvrir(st.shop, st.api, () => { if (st.fp === f) { f.evInfo = null; f.nvInfo = null; rendre(); } }); } });
    on('[data-eqp-acces]', 'click', e => fpAcces(e.currentTarget.dataset.eqpAcces));
    on('[data-eqp-fp-noter]', 'click', fpNoter);
    on('[data-eqp-fp-mode]', 'click', e => { f.mode = e.currentTarget.dataset.eqpFpMode; f.survol = null; rendre(); });
    on('[data-eqp-fp-tableau]', 'click', () => { f.tableau = !f.tableau; rendre(); });
    // Le survol du graphique : seul le graphique se redessine.
    const gr = el.querySelector('[data-eqp-fp-gr]');
    if (gr && f.VT) {
      gr.addEventListener('mouseover', e => { const r = e.target.closest('[data-eqp-fp-sem]'); if (!r) { return; } const i = +r.dataset.eqpFpSem; if (i !== f.survol) { f.survol = i; gr.innerHTML = fpGraphe(f.VT, f.mode, i); } });
    }
    on('[data-eqp-fp-nv-modif]', 'click', () => { f.nvEdit = Object.fromEntries(f.NV.postes.filter(x => !x.horsListe).map(x => [x.id, x.niveau === false ? '' : x.niveau === null ? '0' : String(x.niveau)])); f.nvInfo = null; f.nvIncertain = false; f.msg = null; rendre(); });
    on('[data-eqp-fp-nv]', 'change', e => { f.nvEdit[+e.target.dataset.eqpFpNv] = e.target.value; const b = el.querySelector('[data-eqp-fp-nv-enr]'); if (b) { b.disabled = !fpNvChange().length || f.envoi || f.nvIncertain; } });
    on('[data-eqp-fp-nv-annuler]', 'click', () => { f.nvEdit = null; f.nvInfo = null; rendre(); });
    on('[data-eqp-fp-nv-enr]', 'click', fpNvEnregistrer);
    on('[data-eqp-fp-nv-relire]', 'click', () => { f.NV = null; f.NVerr = null; f.nvEdit = null; f.nvInfo = null; f.nvIncertain = false; fpCharger(); lireFiche(); rendre(); });
    on('[data-eqp-fp-postes]', 'click', () => { const id = f.id; st.fp = null; st.onglet = 'resp'; ouvrirPostes(id); });
    on('[data-eqp-fp-primes]', 'click', () => { st.fp = null; if (st.primes) { st.primes(); } });
  }

  /* ── Les gestes ──────────────────────────────────────────────────────────────────────────────────────────────── */
  /* ── Absences, congés et remplacements (27/11/2026 ; panel/src/equipe_absences.php ; maquette
   * panel/docs/maquettes/equipe-gestion/absences-remplacements/). Sam : « lorsqu'une personne est engagée sous le régime
   * d'un contrat de travail, lorsqu'elle est absente ou en maladie, les frais doivent rester et on doit pouvoir, aux mêmes
   * heures, rajouter une tierce personne avec les frais supplémentaires que ça apporte. Et congé payé. » Une absence payée
   * garde son service au panel (son coût reste partout) et sort ici de la présence ; le remplaçant est un vrai service au
   * panel (son coût s'ajoute) ou quelqu'un d'extérieur (son nom et son taux, connus du cockpit). ─────────────────────── */
  const ABS_MOTIFS = {
    maladie: { nom: 'Maladie', court: 'malade', paye: true, lettre: 'M', dit: 'Salaire garanti : ses heures restent payées' },
    cp: { nom: 'Congé payé', court: 'en congé payé', paye: true, lettre: 'CP', dit: 'Ses heures restent payées' },
    circ: { nom: 'Congé de circonstance', court: 'en congé de circonstance', paye: true, lettre: 'C', dit: 'Mariage, décès, déménagement… : ses heures restent payées' },
    nonpaye: { nom: 'Absence non payée', court: 'absente', paye: false, lettre: 'A', dit: 'Sans solde, injustifiée : le coût sort, le service quitte le panel' },
  };
  /** Les contrats payés aux heures prestées : une absence n'y coûte rien (le `employment_type` du panel). */
  const ABS_SANS = ['civil_law_contract', 'b2b', 'temporary_work', 'internship', 'volunteer'];
  const ABS_CONTRATS = { employment_contract: 'Contrat de travail', civil_law_contract: 'Contrat civil', b2b: 'B2B', temporary_work: 'Intérim', internship: 'Stage', volunteer: 'Bénévole', other: 'Autre contrat' };
  const absPayee = (motif, e) => !!(ABS_MOTIFS[motif] || {}).paye && !ABS_SANS.includes((e && e.contrat) || '');
  const fPt = x => x.toFixed(1).replace('.', ',') + ' pt' + (x >= 2 ? 's' : '');
  /** LE SALAIRE GARANTI (27/11/2026, Sam : « oui ») : la part du magasin d'une absence payée, le `jour` de sa période (le
   *  premier vaut 1). Une maladie : 30 jours, puis la mutuelle (0) ; employé·e, 100 % ; ouvrier·ère, 100 % la première
   *  semaine, 85,88 % la deuxième, 25,88 % ensuite. Le statut est dans la fiche (sans statut : compté employé·e). Le
   *  congé payé et le congé de circonstance : 100 %. */
  const ABS_GARANTI = 30;
  const absPart = (statut, motif, jour) => motif !== 'maladie' ? 1 : (jour || 1) > ABS_GARANTI ? 0 : statut === 'ouvrier' ? ((jour || 1) <= 7 ? 1 : (jour || 1) <= 14 ? 0.8588 : 0.2588) : 1;
  const fPart = x => String(Math.round(x * 10000) / 100).replace('.', ',') + ' %';
  const jourDe = (date, du) => Math.round((dt(date) - dt(du)) / 864e5) + 1;
  /** Le premier jour de l'incapacité d'une absence de la fenêtre (05/12/2026, audit complet, part 2, B1 et A5) : une maladie
   *  qui suit une autre, collée (`suites` du planning lu, calculées par le serveur comme à la pose), en est la suite ; le
   *  salaire garanti se compte depuis son début, pas depuis le premier jour du nouveau certificat. */
  const absSuite = (A, motif) => ((motif || A.motif) === 'maladie' && A.P && A.P.suites && A.P.suites[A.emp]) || null;
  /** LA RECHUTE (05/12/2026, décision 05 de l'audit complet, Sam : « 5 a ») : une maladie d'une personne payée dont la
   *  précédente a fini de 2 à 14 jours avant le « Du » (`rechutes` du planning lu, calculées par le serveur comme à la pose) :
   *  la fenêtre demande « Même maladie que du … au … ? », sans réponse cochée d'avance (`A.meme` : null, true, false). */
  const absRechute = (A, motif) => ((motif || A.motif) === 'maladie' && !absSuite(A, motif) && A.P && A.P.rechutes && A.P.rechutes[A.emp]) || null;
  /** Le rang du « Du » dans l'incapacité (le premier jour vaut 1) : la suite collée, la rechute « Oui », sinon 1. */
  const absRang = (A, motif) => { const s = absSuite(A, motif), r = absRechute(A, motif); return s ? (s.rang || jourDe(A.du, s.debut)) : r && A.meme === true ? r.deja + 1 : 1; };
  /** Le jour d'incapacité d'une date de la fenêtre. */
  const absJr = (A, date, motif) => absRang(A, motif) - 1 + jourDe(date, A.du);
  const jjmm = d => d.slice(8, 10) + '/' + d.slice(5, 7);
  /** Des heures payées, au quart d'heure (12,75 h et pas « 13 h »). */
  const fHq = n => String(Math.round(n * 4) / 4).replace('.', ',') + ' h';
  const prenomDe = (eq, id) => ((eq.get(id) || {}).nom || 'Employé ' + id).split(' ')[0];
  /** Ce que dit la case d'une absence. */
  const absLibelle = (a, part) => a.motif === 'maladie' && (a.jour || 1) > ABS_GARANTI ? 'Malade · mutuelle'
    : !a.payee ? { maladie: 'Malade · non payée', cp: 'Congé · non payé', circ: 'Circonstance · non payée', nonpaye: 'Absente · non payée' }[a.motif]
    : a.motif === 'maladie' && part != null && part < 1 ? 'Malade · ' + fPart(part)
    : { maladie: 'Malade · payée', cp: 'Congé payé', circ: 'Circonstance · payée', nonpaye: 'Absente' }[a.motif];
  const periodeDe = a => a.du === a.au ? court(a.du).toLowerCase() : 'du ' + court(a.du).toLowerCase() + ' au ' + court(a.au).toLowerCase();

  /** La case d'un service absent : hachurée, le motif, qui la remplace ou « À remplacer ». */
  function absBouton(P, x, d, ouvH, X, W) {
    return `<button type="button" class="eqp-sv eqp-abs${x.abs.payee ? '' : ' np'}" data-eqp-abs="${x.abs.id}" title="${esc(ABS_MOTIFS[x.abs.motif].nom + (x.abs.payee ? ' : ses heures restent payées' : ' : non payée'))} — ouvrir l’absence">${hh(x.de)}–${hh(x.a)}<small>${esc(absLibelle(x.abs, x.part))}</small>${x.rp ? `<span class="eqp-abs-par">→ ${esc(x.rp.nom.split(' ')[0])} remplace</span>` : d >= P.aujourdhui ? '<span class="eqp-abs-ar">à remplacer</span>' : ''}<span class="eqp-mini" aria-hidden="true">${ouvH}<i style="left:${X(x.de)};width:${W(x.de, x.a)}"></i></span></button>`;
  }
  /** Sous le nom d'une personne : ses absences de la période (le motif, quand, ce qui reste payé). */
  function absSousLigne(P, CJ, id) {
    const G = new Map();
    CJ.forEach(C => C.abs.filter(x => x.employe === id).forEach(x => { const k = [x.abs.du, x.abs.au, x.abs.motif, x.abs.payee].join('|'); if (!G.has(k)) { G.set(k, { a: x.abs, h: 0, c: 0 }); } const g = G.get(k); g.h += x.h; g.c += x.cout; }));
    return [...G.values()].map(g => `<span class="sub eqp-abs-sub" data-eqp-abs="${g.a.id}" role="button" tabindex="0" title="Ouvrir l’absence"><i aria-hidden="true"></i>${esc(ABS_MOTIFS[g.a.motif].nom)} ${esc(periodeDe(g.a))} · ${fHq(g.h)}${g.a.payee ? ' payées, ' + fE(g.c) : g.a.motif === 'maladie' && (g.a.jour || 1) > ABS_GARANTI ? ' à la mutuelle' : ' non payées'}</span>`).join('');
  }
  /** La ligne des extérieurs (intérim, extra) de la semaine : connus du cockpit seul. */
  function ligneExterieurs(P, CJ, X, W, ouv) {
    if (!CJ.some(C => C.sv.some(s => s.ext))) { return ''; }
    let h = 0, c = 0;
    const cells = CJ.map((C, i) => {
      const d = P.jours[i].date;
      const html = C.sv.filter(s => s.ext).map(s => { const dh = (s.a - s.de) / 60; h += dh; c += dh * s.ext.externe.taux;
        return `<button type="button" class="eqp-sv rp ext" data-eqp-abs="${s.ext.id}" title="${esc(s.ext.externe.nom)} · ${fEh(s.ext.externe.taux)} — ouvrir l’absence">${hh(s.de)}–${hh(s.a)}<small>${esc(s.ext.externe.nom)}</small><span class="eqp-rp-t">remplace ${esc(prenomDe(C.eq, s.ext.employe))}</span><span class="eqp-mini" aria-hidden="true">${ouv(i)}<i style="left:${X(s.de)};width:${W(s.de, s.a)}"></i></span></button>`; }).join('');
      return `<td class="eqp-c${d === P.aujourdhui ? ' auj' : ''}">${html || '<span class="eqp-tiret">—</span>'}</td>`;
    }).join('');
    return `<tr class="eqp-ext-l"><td><div class="eqp-pers"><span class="eqp-av">+</span><span><b>Extérieurs</b><span class="sub">intérim, extra : connus du cockpit, pas du panel</span></span></div></td>${cells}<td class="num">${fHq(h)}</td><td class="num">${fE(c)}</td></tr>`;
  }
  /** Le bloc du résumé : ce que coûtent les absences, le budget sans elles, chacune et ses remplacements. */
  function absBloc(P, CJ) {
    const L = CJ.flatMap((C, i) => C.abs.map(x => Object.assign({ date: P.jours[i].date }, x)));
    if (!L.length) { return ''; }
    const eq = CJ[0].eq, ca = CJ.reduce((a, c) => a + (c.objectif || 0), 0), cAbsCa = CJ.reduce((a, c) => a + (c.objectif ? c.coutAbs : 0), 0);
    const cAbs = CJ.reduce((a, c) => a + c.coutAbs, 0), coutCa = CJ.reduce((a, c) => a + (c.objectif ? c.cout : 0), 0);
    const G = new Map();
    L.forEach(x => { const k = [x.employe, x.abs.du, x.abs.au, x.abs.motif].join('|'); if (!G.has(k)) { G.set(k, []); } G.get(k).push(x); });
    const lignes = [...G.values()].map(xs => {
      const a = xs[0].abs, e = eq.get(a.employe) || { nom: 'Employé ' + a.employe }, h = xs.reduce((t, x) => t + (x.part > 0 ? x.h : 0), 0), c = xs.reduce((t, x) => t + x.cout, 0);
      const hMut = xs.reduce((t, x) => t + (x.abs.motif === 'maladie' && (x.abs.jour || 1) > ABS_GARANTI ? x.h : 0), 0);
      const jours = xs.map(x => x.rp ? `<span class="eqp-ab-j ok">${esc(court(x.date).toLowerCase())} : ${esc(x.rp.nom.split(' ')[0])}</span>`
        : `<span class="eqp-ab-j${x.date >= P.aujourdhui ? ' ko' : ''}">${esc(court(x.date).toLowerCase())} : ${x.date >= P.aujourdhui ? 'à remplacer' : 'sans remplaçant'}</span>`).join('');
      return `<div class="eqp-ab-l"><span class="eqp-av">${esc(ini(e.nom))}</span><div><button type="button" class="linklike eqp-ab-n" data-eqp-abs="${a.id}" title="Ouvrir l’absence">${esc(e.nom)}</button><span class="chip chip--neutral">${esc(ABS_MOTIFS[a.motif].nom)}${a.certificat ? ' · certificat' : ''}</span>
        <span class="eqp-ab-p">${esc(periodeDe(a))} · ${h ? fHq(h) + ' payées : ' + fE(c) + ' qui restent' : a.motif === 'maladie' ? 'à la mutuelle' : 'non payées : le coût sort'}${h && hMut ? ' · ' + fHq(hMut) + ' à la mutuelle' : ''}</span></div><div class="eqp-ab-r">${jours}</div></div>`;
    }).join('');
    const remps = CJ.reduce((t, C) => t + C.sv.filter(s => s.remplace).reduce((u, s) => u + (s.a - s.de) / 60 * (persSv(C.eq, s).taux || 0), 0), 0);
    return `<div class="eqp-rs-abs"><div class="eqp-rs-abs-t"><span class="k">Absences et congés</span><b>${fE(cAbs)}</b><span>payés sans présence${ca && cAbsCa ? ' · ' + fPt(cAbsCa / ca * 100) + ' du budget' : ''}</span></div>
      <div class="eqp-rs-abs-ls">${lignes}</div>
      <div class="eqp-rs-abs-s">${ca && cAbsCa ? `<span>Sans les absences</span><b>${marq(P, (coutCa - cAbsCa) / ca * 100)}</b>` : ''}<span>Remplacements : ${signeE(remps)}</span></div></div>`;
  }

  /* — La fenêtre « Absence ou congé » : depuis un service (« Absente ou en congé »), une absence (sa case), ou la barre
   * du planning. Le motif, la période, et jour par jour : ce qui reste payé, qui remplace (chacun avec ce qu'il ajoute),
   * le budget du jour avant → après, le comptoir. — */
  function ouvrirAbsence(o) {
    let taux = ''; try { taux = localStorage.getItem('eqpTauxExterieur') || ''; } catch (e) { /* sans stockage */ }
    st.edit = null;
    st.ab = { emp: o.emp || null, du: o.du || AUJ, au: o.au || o.du || AUJ, motif: o.motif || 'maladie', certificat: !!o.certificat, existant: !!o.existant,
      meme: typeof o.meme === 'boolean' ? o.meme : null, remps: {}, ext: { nom: 'Intérim', taux }, P: null, cle: '', err: null, occupe: false, retirerRp: true };
    st.ab.sig0 = absSig(st.ab);
    chargerAbsence(); rendre();
  }
  /** Fermer la fenêtre d'absence d'un clic à côté ou d'Échap : si quelque chose est saisi (motif, période, remplaçants),
   *  la question d'abord (05/12/2026, audit complet, part 2, B13 et D6). « Fermer » ferme sans question. */
  const absSig = A => JSON.stringify([A.emp, A.du, A.au, A.motif, A.certificat, A.meme, A.remps, A.ext.nom, A.ext.taux, A.retirerRp]);
  function absFermer() {
    const A = st.ab; if (!A || A.occupe) { return; }
    if (absSig(A) === A.sig0) { st.ab = null; rendre(); return; }
    confirmer('Fermer sans enregistrer ?', 'Ce qui est saisi (motif, période, remplaçants) est perdu.', 'Fermer sans enregistrer', true).then(ok => { if (ok && st.ab === A && !A.occupe) { st.ab = null; rendre(); } });
  }
  /** Une absence posée, par son numéro : la fenêtre sur sa période. */
  function ouvrirAbsenceId(id) {
    for (const P of [st.PS, st.PJ, st.PM]) {
      for (const J of (P ? P.jours : [])) { const a = (J.absences || []).find(x => x.id === id); if (a) { ouvrirAbsence({ emp: a.employe, du: a.du, au: a.au, motif: a.motif, certificat: a.certificat, meme: a.memeMaladie, existant: true }); return; } }
    }
  }
  const absNbJours = A => Math.round((dt(A.au) - dt(A.du)) / 864e5) + 1;
  /** Le planning de la période de la fenêtre (31 jours au plus). */
  function chargerAbsence() {
    const A = st.ab; if (!A) { return; }
    A.err = null;
    if (!/^\d{4}-\d{2}-\d{2}$/.test(A.du) || !/^\d{4}-\d{2}-\d{2}$/.test(A.au)) { A.P = null; A.err = 'les dates de la période'; return; }
    if (A.au < A.du) { A.P = null; A.err = 'la période finit avant de commencer'; return; }
    const n = absNbJours(A); if (n > 31) { A.P = null; A.err = 'une absence se pose sur 31 jours au plus d’un coup'; return; }
    const cle = A.du + '|' + n; if (A.P && A.cle === cle) { return; }
    A.P = null; A.cle = cle;
    lire('/dashboard/equipe/planning', { du: A.du, jours: n }).then(r => { if (st.ab === A && A.cle === cle) { A.P = r; } })
      .catch(e => { if (st.ab === A) { A.err = 'le planning de la période ne se lit pas : ' + e.message; } }).finally(rendre);
  }
  /** Ses services sur la période, jour par jour (et ses absences non payées, dont le service a quitté le panel). */
  function absItems(A) {
    const P = A.P; if (!P || !A.emp) { return []; }
    const L = [];
    P.jours.forEach(J => {
      (J.services || []).filter(s => s.employe === A.emp).forEach(s => L.push({ J, s: { id: s.id, de: mn(s.de), a: mn(s.a) }, a: (J.absences || []).find(x => x.service === s.id) || null }));
      (J.absences || []).filter(x => x.employe === A.emp && !x.payee && !(J.services || []).some(s => s.id === x.service)).forEach(x => L.push({ J, s: { id: x.service, de: mn(x.de), a: mn(x.a) }, a: x, sorti: true }));
    });
    return L.sort((x, y) => x.J.date.localeCompare(y.J.date) || x.s.de - y.s.de);
  }
  /** Le remplacement déjà posé d'une absence (son service au planning, ou un extérieur), ou null. */
  const absRpDeja = (J, a) => !a ? null : a.remplacantService && (J.services || []).some(s => s.id === a.remplacantService) ? 'equipe' : a.externe ? 'externe' : null;
  /** Le jour tel qu'il serait : ses services absents (le motif choisi), le remplaçant choisi. */
  function absSimJour(J, A, payee, items) {
    const mes = items.filter(x => x.J === J), services = (J.services || []).slice();
    const absences = (J.absences || []).filter(x => x.employe !== A.emp || (!x.payee && !(J.services || []).some(s => s.id === x.service)));
    const choix = A.remps[J.date] || '';
    mes.filter(x => !x.sorti).forEach(x => {
      const jr = absJr(A, J.date), a0 = x.a, deja = absRpDeja(J, a0), n = { id: a0 ? a0.id : 'n' + x.s.id, employe: A.emp, service: x.s.id, de: hh(x.s.de), a: hh(x.s.a), motif: A.motif, payee: payee && absPart(null, A.motif, jr) > 0, jour: jr, du: A.du, au: A.au,
        remplacant: deja ? a0.remplacant : null, remplacantService: deja === 'equipe' ? a0.remplacantService : null, externe: deja === 'externe' ? a0.externe : null };
      if (!deja && choix === 'x') { n.externe = { nom: A.ext.nom || 'Intérim', taux: +String(A.ext.taux).replace(',', '.') || 0 }; }
      else if (!deja && choix.startsWith('e:')) { const id = +choix.slice(2); n.remplacant = id; n.remplacantService = 'r' + x.s.id; services.push({ id: 'r' + x.s.id, employe: id, de: hh(x.s.de), a: hh(x.s.a) }); }
      absences.push(n);
    });
    return Object.assign({}, J, { _abs: null, services, absences });
  }
  /** Qui peut remplacer ce jour-là : l'équipe active, libre à ces heures et pas absente ; ceux du même rôle d'abord
   *  (un secteur commun, ou le comptoir), puis le moins cher. */
  function absCandidats(P, J, A, items) {
    const eq = equipeDe(P), e = eq.get(A.emp) || {}, mes = items.filter(x => x.J === J);
    const absents = new Set((J.absences || []).map(x => x.employe));
    const role = x => (x.secteurs || []).some(id => (e.secteurs || []).includes(id)) || (comptoir(x) && comptoir(e));
    return (P.employes || []).filter(x => x.actif !== false && x.id !== A.emp && !absents.has(x.id)
      && !(J.services || []).some(s => s.employe === x.id && mes.some(m => mn(s.de) < m.s.a && mn(s.a) > m.s.de)))
      .map(x => ({ x, role: role(x), cout: mes.reduce((t, m) => t + (m.s.a - m.s.de) / 60 * (x.taux || 0), 0) }))
      .sort((p, q) => (q.role - p.role) || (p.cout - q.cout) || p.x.nom.localeCompare(q.x.nom, 'fr'));
  }
  function rendAbsence() {
    const A = st.ab; if (!A) { return ''; }
    const base = A.P || planVue() || st.PS, eq = base ? equipeDe(base) : new Map(), e = A.emp ? eq.get(A.emp) || null : null, pr = e ? e.nom.split(' ')[0] : '';
    const payee = absPayee(A.motif, e), M = ABS_MOTIFS[A.motif], P = A.P, items = absItems(A);
    const contrat = e ? (e.contrat ? ABS_CONTRATS[e.contrat] || e.contrat : 'Contrat à préciser') : '';
    const tete = `<div class="eqp-fo-tete">${e ? `<span class="eqp-av">${esc(ini(e.nom))}</span>` : ''}<div><b>${e ? esc(e.nom) : 'Absence ou congé'}</b>${e ? ` <span class="chip chip--neutral eqp-ab-ct">${esc(contrat)}</span>` : ''}<span class="sub">${A.existant ? 'Absence posée' : 'Absence ou congé'}${e ? ' · ' + esc((e.postes || []).map(p => p.nom).join(', ') || 'aucun poste') + ' · ' + (e.taux != null ? fEh(e.taux) : 'taux inconnu') : ''}</span></div><button type="button" class="eqp-fo-x" data-eqp-ab-fermer="1" aria-label="Fermer">×</button></div>`;
    const equipe = ((base && base.employes) || []).filter(x => x.actif !== false || x.id === A.emp);
    const qui = A.existant ? '' : `<label class="eqp-f">Qui <select class="input" data-eqp-ab-emp="1"><option value="">— choisir —</option>${equipe.map(x => `<option value="${x.id}"${x.id === A.emp ? ' selected' : ''}>${esc(x.nom)}</option>`).join('')}</select></label>`;
    const note = !e ? '' : !ABS_SANS.includes(e.contrat || '')
      ? `<b>${e.contrat === 'employment_contract' ? 'Contrat de travail' : esc(contrat) + ' (sa fiche) : compté comme un contrat de travail'} : ses heures restent payées</b> et restent au budget d’heures, sauf absence non payée. ${esc(pr)} ne compte plus comme présence (le comptoir, les linéaires).`
      : `<b>${esc(contrat)} : payé·e aux heures prestées.</b> Une absence ne coûte rien : son service quitte le panel.`;
    const hTot = items.reduce((t, x) => t + (x.s.a - x.s.de) / 60, 0), cTot = hTot * ((e && e.taux) || 0), statut = e ? e.statut || null : null;
    // Ce qui reste au budget pour un motif : chaque service à la part du magasin de son jour (le salaire garanti).
    const coutReste = k => items.reduce((t, x) => t + (x.s.a - x.s.de) / 60 * ((e && e.taux) || 0) * (absPayee(k, e) ? absPart(statut, k, absJr(A, x.J.date, k)) : 0), 0);
    const cartes = Object.entries(ABS_MOTIFS).map(([k, m]) => { const p = absPayee(k, e), r = coutReste(k);
      return `<button type="button" class="eqp-fo-carte eqp-ab-m${k === A.motif ? ' on' : ''}" data-eqp-ab-motif="${k}"><span class="eqp-fo-radio"></span><span class="t">${esc(m.nom)}</span><span class="prix${p ? '' : ' moins'}">${items.length && cTot ? (p ? fE(r) : '−' + fE(cTot)) : ''}<small>${p ? (r < cTot - 0.5 ? 'reste, ' + fE(cTot - r) + ' mutuelle' : 'reste au budget') : 'sort du budget'}</small></span><span class="d"><span>${esc(m.dit)}</span></span></button>`; }).join('');
    // La rechute (décision 05) : la question sous la période ; la phrase du salaire garanti suit la réponse.
    const rch = e && payee ? absRechute(A) : null, leDu = esc(court(A.du).toLowerCase());
    const phrase = absSuite(A) ? ` <b>Suite de la maladie commencée le ${esc(court(absSuite(A).debut).toLowerCase())}</b> : le ${leDu} est son ${absRang(A)}e jour, le salaire garanti continue.`
      : rch && A.meme === true ? ` <b>Suite de la maladie du ${jjmm(rch.du)} au ${jjmm(rch.au)}</b> : le ${leDu} est son ${absRang(A)}e jour, le salaire garanti continue.`
      : rch && A.meme === false ? ` <b>Autre maladie</b> : un nouveau salaire garanti commence le ${leDu}.` : '';
    const garanti = A.motif === 'maladie' && e && payee ? `<p class="eqp-ab-note eqp-ab-sg"><b>Salaire garanti</b> : ${statut === 'ouvrier' ? 'ouvrier·ère (sa fiche) : 100 % la première semaine, 85,88 % la deuxième, 25,88 % jusqu’au 30e jour'
      : (statut === 'employe' ? 'employé·e (sa fiche)' : 'statut à préciser dans sa fiche, compté employé·e') + ' : 100 % les 30 premiers jours'} ; ensuite la mutuelle paie : le service quitte le panel.${phrase}</p>` : '';
    const qMm = rch ? `Même maladie que du ${jjmm(rch.du)} au ${jjmm(rch.au)} ?` : '';
    const pill = (v, t) => `<button type="button" class="choice-pill${A.meme === v ? ' is-on' : ''}" role="radio" aria-checked="${A.meme === v}" data-eqp-ab-mm="${v ? 'oui' : 'non'}">${t}</button>`;
    const periode = `<div class="eqp-ab-per"><label class="eqp-f">Du <input type="date" class="input" data-eqp-ab-du="1" value="${esc(A.du)}"></label><label class="eqp-f">au <input type="date" class="input" data-eqp-ab-au="1" value="${esc(A.au)}"></label>
      ${A.motif === 'maladie' ? `<label class="eqp-ab-cb"><input type="checkbox" data-eqp-ab-cert="1"${A.certificat ? ' checked' : ''}> Certificat médical reçu</label>` : ''}</div>${rch ? `<div class="eqp-ab-mm" role="radiogroup" aria-label="${esc(qMm)}"><span>${esc(qMm)}</span>${pill(true, 'Oui')}${pill(false, 'Non')}</div>` : ''}`;
    // Jour par jour.
    let cRest = 0, hRest = 0, cRemp = 0, nRemp = 0, av = 0, ap = 0, caJ = 0; const trousAp = [], erreurs = [];
    const rows = P ? P.jours.filter(J => items.some(x => x.J === J)).map(J => {
      const mes = items.filter(x => x.J === J), C0 = calculJour(P, J, null), C1 = calculJour(P, absSimJour(J, A, payee, items), null);
      const h = mes.reduce((t, x) => t + (x.s.a - x.s.de) / 60, 0), jr = absJr(A, J.date), part = payee ? absPart(statut, A.motif, jr) : 0, c = h * ((e && e.taux) || 0), cR = c * part;
      if (part > 0) { cRest += cR; hRest += h; }
      const deja = mes.map(x => absRpDeja(J, x.a)).find(Boolean), a0 = mes.map(x => x.a).find(Boolean);
      const choix = A.remps[J.date] || '';
      let rp;
      if (deja) {
        rp = `<span class="eqp-ab-deja">${deja === 'externe' ? esc(a0.externe.nom) + ' · ' + fEh(a0.externe.taux) : esc((eq.get(a0.remplacant) || { nom: 'Employé ' + a0.remplacant }).nom)} · au planning</span>`;
      } else {
        const K = absCandidats(P, J, A, items);
        rp = `<select class="input" data-eqp-ab-rp="${J.date}"><option value="">— personne</option>${K.map((k, i) => `<option value="e:${k.x.id}"${choix === 'e:' + k.x.id ? ' selected' : ''}>${esc(k.x.nom)} · ${signeE(k.cout)}${i === 0 && k.role ? ' (proposé)' : ''}</option>`).join('')}<option value="x"${choix === 'x' ? ' selected' : ''}>Quelqu’un d’extérieur (intérim, extra)…</option></select>`;
        if (choix) { nRemp++; const t = choix === 'x' ? (+String(A.ext.taux).replace(',', '.') || 0) : ((eq.get(+choix.slice(2)) || {}).taux || 0); cRemp += h * t; }
      }
      if (C0.objectif) { av += C0.cout; ap += C1.cout; caJ += C0.objectif; }
      const cp1 = C1.lin.find(l => l.comptoir), tr = cp1 ? cp1.trous : [];
      if (tr.length) { trousAp.push(court(J.date).toLowerCase() + ' ' + tr.map(([a, b]) => hc(a) + '–' + hc(b)).join(', ')); }
      return `<tr><td><b>${esc(court(J.date))}</b></td><td class="mu">${mes.map(x => hh(x.s.de) + '–' + hh(x.s.a)).join(', ')}${mes.some(x => x.a) ? '<span class="sub">absence déjà posée</span>' : ''}</td>
        <td><span class="eqp-ab-chip${part > 0 ? '' : ' np'}">${esc(absLibelle({ motif: A.motif, payee: part > 0, jour: jr }, part))}</span></td><td class="num">${fHq(h)}</td><td class="num">${payee ? (part > 0 ? fE(cR) : '<span class="eqp-ab-moins">0 € · mutuelle</span>') : '<span class="eqp-ab-moins">−' + fE(c) + '</span>'}</td>
        <td>${rp}</td><td class="num">${signeE(C1.cout - C0.cout)}</td><td class="nw">${C0.objectif ? `${marq(P, C0.pct)} → ${marq(P, C1.pct)}` : '—'}</td>
        <td class="${tr.length ? 'eqp-ab-ko' : 'eqp-ab-okc'}">${cp1 ? (tr.length ? 'vide ' + tr.map(([a, b]) => hc(a) + '–' + hc(b)).join(', ') : '✓ tenu') : '—'}</td></tr>`;
    }).join('') : '';
    const repos = P && e ? P.jours.filter(J => !items.some(x => x.J === J)).map(J => court(J.date).toLowerCase()) : [];
    if (!A.emp) { erreurs.push('Choisissez la personne.'); }
    else if (P && !items.length) { erreurs.push(`Aucun service ${deNom(pr)} sur cette période : rien à marquer. Une absence se pose sur ses services (faites d’abord son horaire).`); }
    if (rch && A.meme === null) { erreurs.push('Répondez : même maladie ?'); }
    if (payee && items.some(x => x.sorti)) { erreurs.push('Une absence non payée est déjà posée sur ces jours : annulez-la d’abord, puis posez la nouvelle.'); }
    if (Object.values(A.remps).includes('x') && !(+String(A.ext.taux).replace(',', '.') > 0)) { erreurs.push('Le taux horaire de l’extérieur (la facture de l’agence, par heure).'); }
    const ext = Object.values(A.remps).includes('x') ? `<div class="eqp-ab-ext"><span>Extérieur</span><label class="eqp-f">Nom <input class="input" data-eqp-ab-xnom="1" value="${esc(A.ext.nom)}" maxlength="80"></label><label class="eqp-f">Taux <input class="input" type="number" min="0" step="0.01" data-eqp-ab-xtaux="1" value="${esc(A.ext.taux)}"> €/h</label><em>connu du cockpit seul : son coût s’ajoute ici, sa facture passe par les frais</em></div>` : '';
    const table = !A.emp ? '' : A.err ? `<p class="eqp-fo-err" role="alert">${esc(A.err)}</p>` : !P ? '<div class="eqp-attente">Lecture du planning de la période…</div>' : items.length ? `<div class="eqp-table eqp-ab-t"><table><thead><tr><th>Jour</th><th>Son service</th><th>Devient</th><th class="num">Heures</th><th class="num">${payee ? 'Coût qui reste' : 'Coût qui sort'}</th><th>Remplacer par</th><th class="num">Effet</th><th>Budget du jour</th><th>Comptoir</th></tr></thead><tbody>${rows}</tbody></table></div>${repos.length ? `<p class="eqp-note eqp-ab-rep">Repos sur la période : ${esc(repos.join(', '))} (rien à payer en plus).</p>` : ''}${ext}` : '';
    const effs = A.emp && P && items.length ? `<div class="eqp-fo-effs">
      <div><span>L’absence ${esc(deNom(pr))}</span><b class="eqp-num">${payee ? fE(cRest) : '−' + fE(cTot)}</b><em>${payee ? fHq(hRest) + ' payées sans présence' : 'non payée : le coût sort'}</em></div>
      <div><span>Les remplacements</span><b class="eqp-num">${signeE(cRemp)}</b><em>${nRemp ? nRemp + ' service' + (nRemp > 1 ? 's' : '') + ' aux mêmes heures' : 'aucun nouveau'}</em></div>
      <div><span>Budget de ces jours</span>${caJ ? `<b>${marq(P, av / caJ * 100)} → ${marq(P, ap / caJ * 100)}</b><em>${signeE(ap - av)}</em>` : '<b>—</b><em>pas de CA prévu</em>'}</div>
      <div class="${trousAp.length ? 'ko' : 'ok'}"><span>Comptoir</span><b>${trousAp.length ? 'vide' : '<i class="eqp-fo-ok">✓</i>tenu'}</b><em>${trousAp.length ? esc(trousAp.join(' · ')) : 'pendant l’ouverture, ces jours-là'}</em></div></div>` : '';
    const nAbs = P ? P.jours.reduce((t, J) => t + (J.absences || []).filter(x => x.employe === A.emp).length, 0) : 0;
    const nRpPoses = P ? P.jours.reduce((t, J) => t + (J.absences || []).filter(x => x.employe === A.emp && absRpDeja(J, x) === 'equipe').length, 0) : 0;
    const ok = A.emp && P && items.length && !erreurs.length && !A.occupe;
    const res = e && items.length ? `<b>${esc(pr)}</b> · ${esc(M.court)} ${esc(periodeDe(A))} · ${items.length} service${items.length > 1 ? 's' : ''}${payee ? ', ' + fHq(hRest) + ' payées' : ''}${nRemp ? ' · ' + nRemp + ' remplacement' + (nRemp > 1 ? 's' : '') + ' ' + signeE(cRemp) : ''}` : '';
    const pied = `<div class="eqp-fo-pied"><span class="eqp-fo-res">${res}</span>
      ${A.existant && nAbs ? `${nRpPoses ? `<label class="eqp-ab-cb"><input type="checkbox" data-eqp-ab-rpret="1"${A.retirerRp ? ' checked' : ''}> retirer aussi ${nRpPoses > 1 ? 'ses remplaçants' : 'son remplaçant'}</label>` : ''}<button type="button" class="btn btn--danger" data-eqp-ab-annuler="1"${A.occupe ? ' disabled' : ''}>${esc(pr)} travaille : annuler l’absence</button>` : ''}
      <button type="button" class="btn btn--ghost" data-eqp-ab-fermer="1"${A.occupe ? ' disabled' : ''}>Fermer</button>
      <button type="button" class="btn btn--primary${A.occupe ? ' is-busy' : ''}" data-eqp-ab-ok="1"${ok ? '' : ' disabled'}>${A.occupe ? 'Enregistrement…' : (A.existant ? 'Enregistrer' : 'Poser l’absence') + (nRemp ? ' et ' + nRemp + ' remplacement' + (nRemp > 1 ? 's' : '') : '')}</button></div>`;
    return `<div class="eqp-voile" data-eqp-ab-voile="1"><div class="eqp-fo card eqp-ab-fo" role="dialog" aria-modal="true" aria-label="Absence ou congé" data-eqp-garde="1">${tete}
      <div class="eqp-fo-sec eqp-ab-q">${qui}${periode}${note ? `<p class="eqp-ab-note">${note}</p>` : ''}${garanti}</div>
      ${e ? `<div class="eqp-fo-sec"><div class="eqp-opt-g">Pourquoi</div><div class="eqp-ab-ms">${cartes}</div></div>` : ''}
      ${table ? `<div class="eqp-fo-sec"><div class="eqp-opt-g">Jour par jour <span>chacun avec ce qu’il ajoute ; ses heures ${payee ? 'restent payées' : 'ne sont pas payées'}</span></div>${table}</div>` : ''}
      ${effs}${erreurs.length && A.emp && P ? `<p class="eqp-fo-err" role="alert">${esc(erreurs[0])}</p>` : ''}${A.errEnvoi ? `<p class="eqp-fo-err" role="alert">${esc(A.errEnvoi)}${lienConnecter(A)}</p>` : ''}${pied}</div></div>`;
  }
  function enregistrerAbsence() {
    const A = st.ab; if (!A || A.occupe) { return; }
    const taux = +String(A.ext.taux).replace(',', '.');
    const remps = Object.entries(A.remps).filter(([, v]) => v).map(([date, v]) => v === 'x' ? { date, externe: { nom: (A.ext.nom || '').trim() || 'Intérim', taux } } : { date, employe: +v.slice(2) });
    if (remps.some(r => r.externe)) { try { localStorage.setItem('eqpTauxExterieur', String(A.ext.taux)); } catch (e) { /* sans stockage */ } }
    const base = A.P || planVue(), e = base ? equipeDe(base).get(A.emp) : null, pr = e ? e.nom.split(' ')[0] : 'La personne';
    A.occupe = true; A.errEnvoi = null; rendre();
    const rch = e && absPayee(A.motif, e) ? absRechute(A) : null;
    envoyerMagasin('POST', '/dashboard/equipe/absence', Object.assign({ employe: A.emp, du: A.du, au: A.au, motif: A.motif, certificat: A.motif === 'maladie' && A.certificat, remplacements: remps }, rch ? { memeMaladie: A.meme } : {}))
      .then(r => {
        st.ab = null;
        const ech = (r.echecs || []).length ? ' ' + r.echecs.length + ' écriture' + (r.echecs.length > 1 ? 's' : '') + ' refusée' + (r.echecs.length > 1 ? 's' : '') + ' par le panel' + (r.arret ? ' (' + r.arret + ')' : '') + '.' : '';
        flash(ech ? 'ko' : 'ok', `${pr} ${ABS_MOTIFS[A.motif].court} ${periodeDe(A)} : ${r.absences} service${r.absences > 1 ? 's' : ''}${r.payee ? ', ses heures restent payées' + (r.mutuelle ? ' (dont ' + r.mutuelle + ' à la mutuelle, retiré' + (r.mutuelle > 1 ? 's' : '') + ' du panel)' : '') : ', retiré' + (r.absences > 1 ? 's' : '') + ' du panel'}${r.remplacements ? ', ' + r.remplacements + ' remplacement' + (r.remplacements > 1 ? 's' : '') : ''}${r.debut && r.debut < A.du ? ' (suite de la maladie commencée le ' + court(r.debut).toLowerCase() + ')' : r.rang > 1 ? ' (même maladie : le ' + court(A.du).toLowerCase() + ' est son ' + r.rang + 'e jour)' : ''}.${ech}`);
        relireTout();
      })
      .catch(err => { A.occupe = false; A.errEnvoi = echec(A, err, 'Rien n’est enregistré : '); rendre(); });
  }
  function annulerAbsence() {
    const A = st.ab; if (!A || A.occupe || !A.P) { return; }
    const L = A.P.jours.flatMap(J => (J.absences || []).filter(x => x.employe === A.emp).map(x => Object.assign({ rp: absRpDeja(J, x) }, x)));
    if (!L.length) { return; }
    const e = equipeDe(A.P).get(A.emp), pr = e ? e.nom.split(' ')[0] : 'La personne', nRp = L.filter(x => x.rp === 'equipe').length, np = L.filter(x => !x.payee).length;
    confirmer(`Annuler l’absence ${deNom(pr)} ${periodeDe(A)} ?`, `${L.length} service${L.length > 1 ? 's' : ''} : ${np ? 'les services retirés reviennent au planning du panel' : pr + ' compte de nouveau comme présence'}${A.retirerRp && nRp ? ' ; ' + (nRp > 1 ? 'ses ' + nRp + ' remplaçants sont retirés' : 'son remplaçant est retiré') + ' du planning' : ''}.`, 'Annuler l’absence', true).then(ok => {
      if (!ok || st.ab !== A || A.occupe) { return; }
      A.occupe = true; A.errEnvoi = null; rendre();
      envoyerMagasin('DELETE', '/dashboard/equipe/absence', { ids: L.map(x => x.id), remplacants: !!(A.retirerRp && nRp) })
        .then(r => { st.ab = null; flash((r.echecs || []).length ? 'ko' : 'ok', `L’absence ${deNom(pr)} est annulée (${r.annulees} service${r.annulees > 1 ? 's' : ''}).${(r.echecs || []).length ? ' ' + r.echecs.map(x => x.motif).join(' ; ') + '.' : ''}`); relireTout(); })
        .catch(err => { A.occupe = false; A.errEnvoi = echec(A, err, 'Rien n’est annulé : '); rendre(); });
    });
  }
  /** Le statut d'une personne (sa fiche) : gardé au cockpit, le planning relu (le coût de ses maladies en dépend). */
  function choisirStatut(emp, statut) {
    const f = st.fp; if (!f || !statut || f.statutEnvoi) { return; }
    // Le message va dans la fiche (`f.msg`), pas derrière son voile ; le statut est gardé au cockpit, pas dans TF Buddy
    // (05/12/2026, audit complet, part 2, B12).
    f.statutEnvoi = true; f.msg = null; rendre();
    envoyer('POST', '/dashboard/equipe/statut', { employe: emp, statut })
      .then(() => { if (st.fp === f && f.F && f.F.personne) { f.F.personne.statut = statut; } f.statutEnvoi = false; if (st.fp === f) { f.msg = ['ok', 'Statut gardé au cockpit : ' + (statut === 'ouvrier' ? 'ouvrier·ère' : 'employé·e') + '.']; } rendre(); relireTout(); })
      .catch(e => { f.statutEnvoi = false; if (st.fp === f) { f.msg = ['err', 'Le statut n’est pas enregistré : ' + e.message + '.']; rendre(); } else { flash('ko', 'Le statut n’est pas enregistré : ' + e.message + '.'); } });
  }
  function absBrancher(on) {
    on('[data-eqp-fp-statut]', 'change', e => choisirStatut(+e.target.dataset.eqpFpStatut, e.target.value));
    on('[data-eqp-abs]', 'click', e => { e.stopPropagation(); ouvrirAbsenceId(+e.currentTarget.dataset.eqpAbs); });
    on('[data-eqp-abs][role="button"]', 'keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); ouvrirAbsenceId(+e.currentTarget.dataset.eqpAbs); } });
    on('[data-eqp-absente]', 'click', () => { const ed = st.edit; if (!ed || !ed.employe) { return; } ouvrirAbsence({ emp: ed.employe, du: ed.date, au: ed.date, motif: 'maladie' }); });
    on('[data-eqp-abs-nouv]', 'click', () => { const P = planVue(); const d = P && P.jours.some(J => J.date === AUJ) ? AUJ : (P ? P.jours[0].date : AUJ); ouvrirAbsence({ emp: null, du: d, au: d, motif: 'cp' }); });
    on('[data-eqp-ab-emp]', 'change', e => { st.ab.emp = +e.target.value || null; st.ab.remps = {}; st.ab.meme = null; rendre(); });
    on('[data-eqp-ab-motif]', 'click', e => { st.ab.motif = e.currentTarget.dataset.eqpAbMotif; rendre(); });
    on('[data-eqp-ab-du]', 'change', e => { const A = st.ab; A.du = e.target.value; if (A.au < A.du) { A.au = A.du; } A.remps = {}; A.meme = null; chargerAbsence(); rendre(); });
    on('[data-eqp-ab-mm]', 'click', e => { st.ab.meme = e.currentTarget.dataset.eqpAbMm === 'oui'; rendre(); });
    on('[data-eqp-ab-au]', 'change', e => { const A = st.ab; A.au = e.target.value; A.remps = {}; chargerAbsence(); rendre(); });
    on('[data-eqp-ab-cert]', 'change', e => { st.ab.certificat = e.target.checked; });
    on('[data-eqp-ab-rp]', 'change', e => { st.ab.remps[e.target.dataset.eqpAbRp] = e.target.value; rendre(); });
    on('[data-eqp-ab-xnom]', 'change', e => { st.ab.ext.nom = e.target.value; rendre(); });
    on('[data-eqp-ab-xtaux]', 'change', e => { st.ab.ext.taux = e.target.value; rendre(); });
    on('[data-eqp-ab-rpret]', 'change', e => { st.ab.retirerRp = e.target.checked; });
    on('[data-eqp-ab-ok]', 'click', enregistrerAbsence);
    on('[data-eqp-ab-annuler]', 'click', annulerAbsence);
    on('[data-eqp-ab-fermer]', 'click', () => { if (st.ab && !st.ab.occupe) { st.ab = null; rendre(); } });
    on('[data-eqp-ab-voile]', 'click', e => { if (e.target === e.currentTarget) { absFermer(); } });
  }

  function brancher() {
    const el = st.el, on = (sel, ev, f) => el.querySelectorAll(sel).forEach(n => n.addEventListener(ev, f));
    fpBrancher(el, on);
    // Connecter le compte TF Buddy du magasin depuis le refus d'une écriture ; connecté, le refus s'efface : on recommence.
    on('[data-eqp-connecter]', 'click', () => { if (!window.DashTfb) { return; } window.DashTfb.ouvrir(st.shop, st.api, () => {
      [[st.mod, 'err'], [st.edit, 'err'], [st.as, 'err'], [st.rec, 'err'], [st.ab, 'errEnvoi']].forEach(([o, k]) => { if (o && o.connecter) { o.connecter = false; o[k] = null; } });
      if (st.fp && st.fp.msg && st.fp.msg[2]) { st.fp.msg = null; }
      if (st.fp && st.fp.NVrefus) { st.fp.NV = null; st.fp.NVerr = null; st.fp.NVrefus = false; fpCharger(); }
      rendre(); }); });
    on('[data-eqp-onglet]', 'click', e => { const k = e.currentTarget.dataset.eqpOnglet; if (k === 'primes') { if (st.primes) { st.primes(); } return; } st.onglet = k; st.edit = null; if (st.onglet === 'planning') { chargerVue(); } rendre(); });
    on('[data-eqp-relire]', 'click', () => relireTout());
    on('[data-eqp-sel]', 'click', e => { st.sel = +e.currentTarget.dataset.eqpSel; st.tousProduits = false; rendre(); });
    on('[data-eqp-q]', 'input', e => { st.q = e.target.value; const p = e.target.selectionStart; rendre(); const n = el.querySelector('[data-eqp-q]'); if (n) { n.focus(); n.setSelectionRange(p, p); } });
    on('[data-eqp-secteur]', 'change', e => { st.secteur = e.target.value; rendre(); });
    on('[data-eqp-tous]', 'click', () => { st.tousProduits = !st.tousProduits; rendre(); });
    on('[data-eqp-postes]', 'click', e => { const id = +e.currentTarget.dataset.eqpPostes; if (id) { ouvrirPostes(id); } });
    on('[data-eqp-nouvelle]', 'click', nouvellePersonne);
    on('[data-eqp-des-voir]', 'click', () => { st.desOuv = !st.desOuv; rendre(); });
    on('[data-eqp-reactiver]', 'click', e => { e.stopPropagation(); const id = +e.currentTarget.dataset.eqpReactiver, p = (st.des || []).find(x => x.id === id) || (st.L ? st.L.personnes : []).find(x => x.id === id); if (p) { changerActivite({ id, nom: p.nom, actif: false }); } });
    on('[data-eqp-rv]', 'click', e => { st.rv = e.currentTarget.dataset.eqpRv; if (st.rv === 'liste' && !st.L) { lireListe(); } rendre(); });
    on('[data-eqp-sanstel]', 'click', () => { st.rv = 'liste'; st.lStatut = 'a_corriger'; rendre(); });
    on('[data-eqp-lstatut]', 'change', e => { st.lStatut = e.target.value; rendre(); });
    on('[data-eqp-tri]', 'click', e => { const k = e.currentTarget.dataset.eqpTri; st.lSens = st.lTri === k ? -st.lSens : 1; st.lTri = k; rendre(); });
    on('[data-eqp-lfiche]', 'click', e => ouvrirFiche(+e.currentTarget.dataset.eqpLfiche));
    on('[data-eqp-desactiver]', 'click', e => { const id = +e.currentTarget.dataset.eqpDesactiver, f = st.fp, P = f && f.F && f.F.personne; if (P && P.id === id) { changerActivite({ id, nom: [P.prenom, P.nomFamille].filter(Boolean).join(' ') || P.affiche || 'cette personne', actif: true }); } });
    on('[data-eqp-aller-planning]', 'click', () => { st.onglet = 'planning'; st.vue = 'tableau'; st.lundi = lundiDe(AUJ); chargerVue(); rendre(); });
    on('[data-eqp-coche]', 'change', e => { const id = +e.target.dataset.eqpCoche; if (e.target.checked) { st.mod.coches.add(id); } else { st.mod.coches.delete(id); } rendre(); });
    on('[data-eqp-fermer]', 'click', e => { if (e.target !== e.currentTarget || (st.mod && st.mod.occupe) || (st.rec && st.rec.etat === 'envoi') || (st.mat && st.mat.occupe)) { return; } st.mod = null; st.rec = null; st.mat = null; rendre(); });
    on('[data-eqp-recopier]', 'click', () => ouvrirPrep('recopie'));
    on('[data-eqp-generer]', 'click', () => ouvrirPrep('generer'));
    on('[data-eqp-rec-coche]', 'change', e => { const v = e.target.dataset.eqpRecCoche, id = st.rec.type === 'recopie' ? +v : v; if (e.target.checked) { st.rec.coches.add(id); } else { st.rec.coches.delete(id); } rendre(); });
    on('[data-eqp-rec-tout]', 'click', () => { const R = st.rec; const tous = R.coches.size === R.data.propositions.length; R.coches = new Set(tous ? [] : R.data.propositions.map(PREP[R.type].cle)); rendre(); });
    on('[data-eqp-matrice]', 'click', ouvrirMatrice);
    on('[data-eqp-mx]', 'click', e => { const k = e.currentTarget.dataset.eqpMx, L = st.mat.m.lettres[k[0]][+k[1]], d = +k[2]; L[d] = { M: 'P', P: 'R', R: 'M' }[L[d]]; rendre(); });
    on('[data-eqp-cr]', 'change', e => { const [c, b] = e.target.dataset.eqpCr.split('.'); st.mat.m.creneaux[c][b] = e.target.value; });
    on('[data-eqp-ref]', 'change', e => { if (e.target.value) { st.mat.m.reference = e.target.value; rendre(); } });
    on('[data-eqp-mat-ok]', 'click', () => enregistrerMatrice(false));
    on('[data-eqp-mat-depart]', 'click', departMatrice);
    on('[data-eqp-lettre]', 'click', e => { const b = e.currentTarget; choisirLettre(+b.dataset.emp, b.dataset.eqpLettre || null); });
    on('[data-eqp-rec-ok]', 'click', appliquerRecopie);
    on('[data-eqp-enregistrer-postes]', 'click', enregistrerPostes);
    on('[data-eqp-vue]', 'click', e => {
      // La date qu'on regarde suit d'une vue à l'autre : le jour ouvert, la semaine montrée, ou le mois (aujourd'hui s'il en est).
      const ref = st.vue === 'jour' ? st.jour : st.vue === 'mois' ? (moisDe(AUJ) === st.mois ? AUJ : st.mois) : (st.lundi === lundiDe(AUJ) ? AUJ : st.lundi);
      st.vue = e.currentTarget.dataset.eqpVue; st.edit = null;
      if (st.vue === 'tableau') { st.lundi = lundiDe(ref); } else if (st.vue === 'mois') { st.mois = moisDe(ref); } else { st.jour = ref; }
      chargerVue(); rendre();
    });
    on('[data-eqp-pas]', 'click', e => { const n = +e.currentTarget.dataset.eqpPas; st.edit = null; if (st.vue === 'jour') { st.jour = plus(st.jour, n); } else if (st.vue === 'mois') { st.mois = moisPlus(st.mois, n); } else { st.lundi = plus(st.lundi, n); } chargerVue(); rendre(); });
    on('[data-eqp-auj]', 'click', () => { st.edit = null; st.jour = AUJ; st.lundi = lundiDe(AUJ); st.mois = moisDe(AUJ); chargerVue(); rendre(); });
    on('[data-eqp-semaine]', 'click', e => { st.lundi = e.currentTarget.dataset.eqpSemaine; st.vue = 'tableau'; st.edit = null; chargerVue(); rendre(); });
    on('[data-eqp-voir]', 'click', e => { const t = el.querySelector(e.currentTarget.dataset.eqpVoir); if (!t) { return; }
      t.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
      t.classList.add('eqp-vu'); setTimeout(() => t.classList.remove('eqp-vu'), 1800); });
    on('[data-eqp-jour]', 'click', e => { st.jour = e.currentTarget.dataset.eqpJour; st.vue = 'jour'; st.edit = null; chargerVue(); rendre(); });
    on('[data-eqp-pdf]', 'click', () => { st.pdf = st.pdf ? null : { du: st.vue === 'jour' ? lundiDe(st.jour) : st.vue === 'mois' ? lundiDe(st.mois) : st.lundi, jours: 7, pres: 'magasin' }; rendre(); });
    on('[data-eqp-pdfdu]', 'change', e => { st.pdf.du = e.target.value; });
    on('[data-eqp-pdfjours]', 'change', e => { st.pdf.jours = +e.target.value; });
    on('[data-eqp-pdfpres]', 'change', e => { st.pdf.pres = e.target.value; });
    on('[data-eqp-pdfok]', 'click', telechargerPdf);
    on('[data-eqp-annuler]', 'click', () => { st.edit = null; rendre(); });
    on('[data-eqp-noter-sv]', 'click', e => { const d = e.currentTarget.dataset; st.edit = null; ouvrirFiche(+d.emp, 'evaluations'); st.fp.note = { service: +d.eqpNoterSv, date: d.date, de: d.de, a: d.a, note: 0, mot: '' }; rendre(); });
    on('[data-eqp-cell]', 'click', e => {
      if (e.target.closest('[data-eqp-garde]') || e.target.closest('[data-eqp-abs]')) { return; }
      const c = e.currentTarget, sv = e.target.closest('[data-eqp-svc]'), emp = +c.dataset.emp, P = planVue();
      const x = P && (P.employes || []).find(y => y.id === emp); if (!x || (!sv && x.actif === false)) { return; }
      ouvrirEdition({ mode: 'modal', id: sv ? +sv.dataset.eqpSvc : 0, employe: emp, date: c.dataset.eqpCell });
    });
    on('[data-eqp-ajouter]', 'click', () => {
      const P = planVue(); if (!P) { return; }
      const d = P.jours.some(J => J.date === AUJ) ? AUJ : P.jours[0].date;
      ouvrirEdition({ mode: st.vue === 'jour' ? 'modal' : 'modal', id: 0, employe: null, date: d });
    });
    on('[data-eqp-ed-emp]', 'change', e => edRecharger(st.edit, { employe: +e.target.value || null }));
    on('[data-eqp-ed-date]', 'change', e => edRecharger(st.edit, { date: e.target.value }));
    on('[data-eqp-cren]', 'click', e => { const ed = st.edit, M = st.M.matrice, c = M.creneaux[e.currentTarget.dataset.eqpCren], l = ed.lignes[ed.act]; if (!l) { return; } l.de = mn(c.de); l.a = mn(c.a); delete l.prop; ed.lignes = lignesTri(ed.lignes); ed.act = ed.lignes.indexOf(l); ed.toucheHeures = true; rendre(); });
    // « retirer » sous une ligne (deux lignes ou plus) : un service au planning est supprimé à l'enregistrement.
    on('[data-eqp-ligne-retirer]', 'click', e => { const ed = st.edit, l = ed && ed.lignes[+e.currentTarget.dataset.eqpLigneRetirer]; if (!l || ed.occupe || ed.lignes.length < 2) { return; }
      const cur = ed.lignes[ed.act]; if (l.id) { ed.retires.push(l.id); } ed.lignes = ed.lignes.filter(x => x !== l); ed.act = Math.max(0, ed.lignes.indexOf(cur)); ed.toucheHeures = true; ed.err = null; rendre(); });
    on('[data-eqp-ouvrir-svc]', 'click', e => { const ed = st.edit; ouvrirEdition({ mode: ed.mode, id: +e.currentTarget.dataset.eqpOuvrirSvc, date: ed.date }); });
    on('[data-eqp-retirer]', 'click', e => { const b = e.currentTarget, ed = st.edit; confirmer('Retirer ' + b.dataset.nom + ' de ce shift ?', 'Son service de ce jour est supprimé du planning.', 'Retirer du shift', true).then(ok => { if (ok && st.edit === ed && ed) { ecrireShift('DELETE', { id: +b.dataset.eqpRetirer, date: ed.date }, b.dataset.nom.split(' ')[0] + ' est retiré(e) du shift.', true); } }); });
    on('[data-eqp-ajout-sel]', 'change', e => { st.edit.ajout = +e.target.value || null; rendre(); });
    on('[data-eqp-ajout-ok]', 'click', () => { const ed = st.edit; if (!ed.ajout) { return; } const n = ((equipeDe(ctxEdition(ed)[0]).get(ed.ajout) || {}).nom || '').split(' ')[0];
      ecrireShift('POST', { employe: ed.ajout, date: ed.date, de: hh(ed.de), a: hh(ed.a) }, n + ' est ajouté(e) au shift ' + hh(ed.de) + '–' + hh(ed.a) + '.', true); });
    on('[data-eqp-ok]', 'click', () => enregistrerService(false));
    absBrancher(on);
    on('[data-eqp-retirer-semaine]', 'click', e => retirerSemaine(+e.currentTarget.dataset.eqpRetirerSemaine));
    on('[data-eqp-options]', 'click', () => { st.optMod = true; st.optErr = null; rendre(); });
    on('[data-eqp-options-fermer]', 'click', () => { st.optMod = false; rendre(); });
    on('[data-eqp-fermer-opt]', 'click', e => { if (e.target === e.currentTarget && !st.optOccupe) { st.optMod = false; rendre(); } });
    on('[data-eqp-opt]', 'click', e => basculerOption(e.currentTarget.dataset.eqpOpt));
    on('[data-eqp-coupe]', 'change', e => reglerCoupes(e.target.dataset.eqpCoupe, +e.target.value));
    on('[data-eqp-as-tache]', 'click', e => { const c = e.currentTarget.dataset.eqpAsTache, O = st.as.tOff; if (O.has(c)) { O.delete(c); } else { O.add(c); } rendre(); });
    on('[data-eqp-assistant]', 'click', e => { const d = e.currentTarget.closest('details'); if (d) { d.open = false; } ouvrirAssistant(); });
    on('[data-eqp-as-fermer]', 'click', () => asFermer());
    on('[data-eqp-as-base]', 'click', e => { st.as.base = e.currentTarget.dataset.eqpAsBase; st.as.max = 1; asRefaire(st.as); rendre(); });
    on('[data-eqp-as-etat]', 'click', e => { const b = e.currentTarget; st.as.etats[+b.dataset.emp] = b.dataset.eqpAsEtat; st.as.max = 2; asRefaire(st.as); rendre(); });
    // L'horaire proposé (29/12/2026) : donner un créneau vide à quelqu'un, le reprendre, refaire après un échec.
    on('[data-eqp-as-choisir]', 'click', e => { st.as.choisir = e.currentTarget.dataset.eqpAsChoisir; rendre(); const s = el.querySelector('[data-eqp-as-choisi]'); if (s) { s.focus(); } });
    on('[data-eqp-as-choisi]', 'change', e => { const A = st.as, id = +e.target.value; if (id) { A.choix[e.target.dataset.eqpAsChoisi] = id; A.choisir = null; A.max = 2; rendre(); } });
    on('[data-eqp-as-dechoisir]', 'click', e => { delete st.as.choix[e.currentTarget.dataset.eqpAsDechoisir]; st.as.max = 2; rendre(); });
    on('[data-eqp-as-ferme]', 'click', e => { const A = st.as, d = e.currentTarget.dataset.eqpAsFerme; if (!A.fermes.delete(d)) { A.fermes.add(d); } A.max = 2; asRefaire(A); rendre(); });
    on('[data-eqp-as-refaire]', 'click', () => { asRefaire(st.as); rendre(); });
    // Le motif d'un absent (05/12/2026, audit complet, part 2, A6) : l'état change sans redessiner la fenêtre (le choix
    // n'est pas perdu) ; seul le pied se récrit. Les étapes suivantes se recalculent (la signature compte les motifs).
    on('[data-eqp-as-motif]', 'change', e => { const A = st.as; if (!A) { return; } A.motifs = Object.assign({}, A.motifs, { [+e.target.dataset.eqpAsMotif]: e.target.value });
      const P = st.PS && st.PS.du === A.du ? st.PS : null, r = el.querySelector('.eqp-as-pied .res'); if (P && r) { r.innerHTML = (A.base === 'proposition' ? asProposee : asDeux)(A, P)[1]; } });
    on('[data-eqp-as-prop]', 'click', e => { const i = +e.currentTarget.dataset.eqpAsProp, C = st.as.coches; if (C.has(i)) { C.delete(i); } else { C.add(i); } rendre(); });
    on('[data-eqp-as-suite]', 'click', () => asAller(st.as.etape + 1));
    on('[data-eqp-as-retour]', 'click', () => asAller(st.as.etape - 1));
    on('[data-eqp-as-etape]', 'click', e => asAller(+e.currentTarget.dataset.eqpAsEtape));
    on('[data-eqp-as-creer]', 'click', asCreer);
    on('[data-eqp-ok-suivant]', 'click', e => enregistrerService(false, +e.currentTarget.dataset.eqpOkSuivant));
    on('[data-eqp-fo-aller]', 'click', e => allerPersonne(+e.currentTarget.dataset.eqpFoAller));
    on('[data-eqp-fo-section]', 'click', e => {
      st.edSection = e.currentTarget.dataset.eqpFoSection || null; const ed = st.edit; if (!ed) { return; }
      const [P] = ctxEdition(ed), g = P && st.edSection ? groupes(P, equipeDe(P)).find(([n]) => n === st.edSection) : null;
      const L = g ? g[1].filter(x => x.actif !== false) : [];
      if (g && L.length && !L.some(x => x.id === ed.employe)) { allerPersonne(L[0].id); } else { rendre(); }
    });
    on('[data-eqp-suppr]', 'click', () => { const ed = st.edit; confirmer('Retirer cette personne du shift ?', ed.retires.length ? 'Ses services de ce jour sont supprimés du planning.' : 'Son service de ce jour est supprimé du planning.', 'Retirer du shift', true).then(ok => { if (ok && st.edit === ed) { enregistrerService(true); } }); });
    on('[data-eqp-trace]', 'pointerdown', traceDebut);
    on('[data-eqp-poignee]', 'keydown', e => {
      const k = e.key, ed = st.edit, b = e.currentTarget.dataset.eqpPoignee, i = +e.currentTarget.dataset.l, l = ed && ed.lignes[i], pas = e.shiftKey ? 60 : 15;
      if (!l || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(k)) { return; }
      e.preventDefault(); const s2 = k === 'ArrowLeft' || k === 'ArrowDown' ? -pas : pas, [lo, hi] = lignesBornes(ed.lignes, l, null, 0, 24 * 60);
      if (b === 'de') { l.de = Math.max(lo, Math.min(l.a - 15, l.de + s2)); } else { l.a = Math.min(hi, Math.max(l.de + 15, l.a + s2)); }
      delete l.prop; ed.act = i; ed.toucheHeures = true; rendre(); const n = st.el.querySelector(`[data-eqp-poignee="${b}"][data-l="${i}"]`); if (n) { n.focus(); }
    });
    on('[data-eqp-garde]', 'pointerdown', e => e.stopPropagation());
    on('[data-eqp-tl]', 'pointerdown', glisserDebut);
  }
  function chargerVue() {
    if (st.vue === 'jour') { if (!st.PJ || st.PJ.du !== st.jour) { st.PJ = null; lirePlanning('jour'); } }
    else if (st.vue === 'mois') { if (!st.PM || st.PM.du !== st.mois) { st.PM = null; lirePlanning('mois'); } }
    else if (!st.PS || st.PS.du !== st.lundi) { st.PS = null; lirePlanning('semaine'); }
  }

  /** Glisser sur le linéaire : déplacer une barre, l'étirer par un bord, ou dessiner un nouveau service sur une ligne. */
  function glisserDebut(ev) {
    if (ev.button !== 0 || !st.PJ || st.PJ.du !== st.jour) { return; }
    if (ev.target.closest('button, input, select, textarea, a, label, [data-eqp-abs]')) { return; }
    const tl = ev.currentTarget, emp = +tl.dataset.eqpTl, P = st.PJ, J = P.jours[0];
    const e = (P.employes || []).find(x => x.id === emp); if (!e || e.actif === false) { return; }
    const [H0, H1] = bornes(P, calculJour(P, J, st.edit).sv), r = tl.getBoundingClientRect();
    const aMin = x => H0 + (x - r.left) / r.width * (H1 - H0), q15 = m => Math.round(m / 15) * 15;
    const bar = ev.target.closest('[data-eqp-bar]'), bord = ev.target.dataset.bord || null;
    let g;
    if (bar) {
      const id = +bar.dataset.eqpBar, s = calculJour(P, J, st.edit).sv.find(x => x.id === id && x.employe === emp);
      if (!s) { return; }
      g = { mode: bord || 'deplacer', id, employe: emp, de0: s.de, a0: s.a, x0: aMin(ev.clientX) };
    } else {
      const m = q15(aMin(ev.clientX));
      g = { mode: 'nouveau', id: 0, employe: emp, de0: m, a0: m, x0: m };
    }
    ev.preventDefault();
    st.glisse = g;
    const bouge = e2 => {
      const m = aMin(e2.clientX), d = q15(m - g.x0);
      let de = g.de0, a = g.a0;
      if (g.mode === 'deplacer') { de = g.de0 + d; a = g.a0 + d; if (de < H0) { a += H0 - de; de = H0; } if (a > H1) { de -= a - H1; a = H1; } }
      else if (g.mode === 'g') { de = Math.min(g.a0 - 15, Math.max(H0, g.de0 + d)); }
      else if (g.mode === 'd') { a = Math.max(g.de0 + 15, Math.min(H1, g.a0 + d)); }
      else { const x = q15(m); de = Math.max(H0, Math.min(g.x0, x)); a = Math.min(H1, Math.max(g.x0, x)); }
      g.de = de; g.a = a;
      const n = g.mode === 'nouveau' ? null : tl.querySelector(`[data-eqp-bar="${g.id}"]`);
      const X = v => ((v - H0) / (H1 - H0) * 100).toFixed(3) + '%';
      if (n) { n.style.left = X(de); n.style.width = ((a - de) / (H1 - H0) * 100).toFixed(3) + '%'; const b = n.querySelector('b'); if (b) { b.textContent = hh(de) + '–' + hh(a); } }
      else if (g.mode === 'nouveau') {
        let f = tl.querySelector('.eqp-bar.trace'); if (!f) { f = document.createElement('span'); f.className = 'eqp-bar sel trace'; tl.appendChild(f); }
        f.style.left = X(de); f.style.width = ((a - de) / (H1 - H0) * 100).toFixed(3) + '%'; f.textContent = a > de ? hh(de) + '–' + hh(a) + ' · ' + fH((a - de) / 60) : hh(de);
      }
    };
    const fin = () => {
      document.removeEventListener('pointermove', bouge); document.removeEventListener('pointerup', fin);
      st.glisse = null;
      let de = g.de != null ? g.de : g.de0, a = g.a != null ? g.a : g.a0;
      // Un simple clic sur une ligne vide propose le créneau de sa lettre s'il contient l'heure cliquée, sinon quatre
      // heures ; un clic sur une barre l'ouvre telle quelle.
      if (g.mode === 'nouveau' && a - de < 30) { const c = defautCreneau(g.employe, J.date); if (c[0] <= g.x0 && g.x0 < c[1]) { [de, a] = c; } else { de = q15(g.x0); a = Math.min(H1, de + 240); } }
      ouvrirEdition({ mode: 'modal', id: g.id, employe: g.employe, date: J.date, de, a });
    };
    document.addEventListener('pointermove', bouge); document.addEventListener('pointerup', fin);
  }

  /** Échap ferme la fenêtre du module qui est au-dessus, comme son « Fermer » ou « Annuler » (05/12/2026, audit complet,
   *  part 2, D6). Une question ouverte (confirmer) ou une fenêtre de personnel.js au-dessus répond d'abord. */
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape' || e.defaultPrevented || !st.el || !st.el.isConnected) { return; }
    if (document.querySelector('.eqp.pst [role="dialog"]') || (confHote && confHote.firstChild)) { return; }
    if (st.fp) { if (!st.fp.envoi) { st.fp = null; rendre(); } return; }
    if (st.optMod) { if (!st.optOccupe) { st.optMod = false; rendre(); } return; }
    if (st.as) { asFermer(); return; }
    if (st.ab) { absFermer(); return; }
    if (st.edit && st.edit.mode === 'modal') { if (!st.edit.occupe) { st.edit = null; rendre(); } return; }
    if (st.mat) { if (!st.mat.occupe) { st.mat = null; rendre(); } return; }
    if (st.rec) { if (st.rec.etat !== 'envoi') { st.rec = null; rendre(); } return; }
    if (st.mod && !st.mod.occupe) { st.mod = null; rendre(); }
  });

  window.DashEquipe = {
    racine(shop, o) {
      o = o || {};
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), R: null, PJ: null, PS: null, edit: null, mod: null, sel: null });
        st.el = document.createElement('div'); st.el.className = 'eqp';
        st.api = o.apiBase || st.api; st.aller = o.aller || null; st.bureau = o.bureau || null; st.primes = o.primes || null;
        rendre(); relireTout();
      } else { st.bureau = o.bureau || st.bureau; st.primes = o.primes || st.primes; rendre(); }
      return st.el;
    },
    relire() { if (st.el) { st.PJ = null; st.PS = null; relireTout(); if (st.onglet === 'planning') { chargerVue(); } } },
    /** L'onglet à montrer (24/11/2026) : la page des primes y revient par sa rangée d'onglets. Avant le premier rendu,
     *  l'onglet attend racine() (qui lit la semaine du planning) ; après, la vue du planning se lit si besoin. */
    onglet(k) { if (k !== 'resp' && k !== 'planning') { return; } st.onglet = k; st.edit = null; if (st.el && k === 'planning') { chargerVue(); } },
    /** L'horaire proposé de la semaine du lundi `du` (29/12/2026, le bouton du Spécialiste R.H.) : l'assistant s'ouvre dessus. */
    proposer(du) { if (/^\d{4}-\d{2}-\d{2}$/.test(String(du || ''))) { st.propDu = du; st.onglet = 'planning'; ouvrirPropose(); } },
  };
})();
