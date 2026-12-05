/* Dashboard magasin › La journée › Production, les onglets repris de TF Buddy (03/12/2026, module 5 du transfert ; Sam :
 * « fais tout »). Paramètres, Plan de production, Clôture et Fours restent l'application /production (dashboard.js, son
 * cadre) ; ce module rend les deux autres :
 *   - MODÈLE DE LA SEMAINE : la quantité de chaque produit du lundi au dimanche, et celle des jours d'événement de la
 *     semaine (l'exception) ; un produit se modifie sur sa ligne, avec ses ventes des six dernières semaines et la
 *     proposition de TF Buddy (qui remplit les cases vides, à la demande) ; la liste de production en PDF ;
 *   - RETOURS : le rapprochement du jour de TF Buddy (ouverture, production, ventes, retours, attendu, compté, écart) à
 *     confirmer puis valider en une fois ; le retour physique d'une vente du jour (revendable ou jeté, avec la raison) ;
 *     et le REGISTRE DE PRODUCTION DU JOUR de TF Buddy (audit du 04/12/2026) : recevoir une cuisson, corriger ou affecter
 *     une réception, relancer les ventes en attente, le journal. La page des cuissons du cockpit est retirée (23/10/2026) :
 *     ces écritures n'ont pas d'autre écran. La perte se déclare dans Produits › Pertes, la clôture dans Clôture.
 * Le modèle se filtre comme au panel (groupe, catégorie, secteur, période ou « sans période », obligatoires ou
 * optionnels, plusieurs durées de vie) ; une case vide prend la proposition de TF Buddy au serveur (jamais `null`).
 * Tout se lit et s'écrit dans TF Buddy (panel/src/production_tfb.php : GET /dashboard/production/…, POST
 * /dashboard/production/{modele|approuver|retour|reception|correction|affectation|ventes}) ; les écritures avec le
 * compte du magasin connecté (tfb-magasin.js). Une écriture sans réponse est incertaine : l'écran le dit, relit, ne
 * renvoie rien.
 * Mise en page de la Caisse (caisse.css, .cai-*), plus production-tfb.css (.ptf-*). Sobre : la couleur du texte dit l'état.
 * Lot 4 (04/12/2026) : Retours cherche un produit (nom, code, #numéro), s'ouvre sur les produits « avec activité » (ou
 * tout), montre le code et l'heure du comptage en cuisine, lit les ventes au-delà de cent (« Ventes suivantes ») ; les
 * documents du modèle s'ouvrent d'une fenêtre (la liste : jours, durées de vie, obligatoires ; de TF Buddy : l'analyse de
 * planification en PDF et le planogramme en CSV, sur une période).
 *
 * `window.DashProdTfb.racine(shop, {apiBase, onglet: 'modele'|'retours', date})` rend l'élément du module, gardé d'un
 * rendu à l'autre ; les onglets sont ceux de la page Production (dashboard.js) ; `relire()` relit.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d == null ? 4 : d }).replace(/\s/g, ' ');
  const fQ = n => n == null ? '—' : nf(n, Number.isInteger(+n) ? 0 : null);
  const fS = n => n == null ? '—' : (n > 0 ? '+' : n < 0 ? '−' : '') + fQ(Math.abs(n));
  const fD = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '—';
  const fDA = s => s ? fD(s) + '/' + String(s).slice(0, 4) : '—';
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  // Aujourd'hui à Bruxelles, pas à l'horloge du poste (05/12/2026, audit complet, part 1, A8).
  const AUJ = () => { try { return new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Brussels' }); } catch (e) { return ymd(new Date()); } };
  const decaler = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() + n); return ymd(d); };
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  const norm = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  const cleUnique = () => (window.crypto && crypto.randomUUID ? crypto.randomUUID() : (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2))).replace(/[^a-zA-Z0-9_-]/g, '');
  const JOURS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
  const JOURS_L = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
  const DUREES = [['SSL', 'courte'], ['MSL', 'moyenne'], ['LSL', 'longue']];
  const nombre = v => { const t = String(v == null ? '' : v).trim().replace(',', '.'); return t === '' ? null : (/^\d{1,10}(\.\d{1,4})?$/.test(t) ? +t : NaN); };

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'modele', D: {}, err: {}, lit: {}, msg: null, busy: false, mo: null,
    m: mVide(null), r: rVide(null) };
  function mVide(date) { return { date, q: '', filtre: 'tous', durees: [], groupe: '', cat: '', secteur: '', periode: '', edit: null }; }
  // Lot 4 : q et vue (« activite » par défaut, comme le panel, ou « tout ») ; vPlus, vSuite : les ventes au-delà des cent premières.
  function rVide(date) { return { date, filtre: 'tous', q: '', vue: 'activite', saisie: null, version: null, revue: null, retour: null, reg: null, plus: [], suite: undefined, vPlus: [], vSuite: undefined }; }

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { prefixePost: '/dashboard/production/' });
  const { get, post } = C;
  const tfb = C.entetes;
  function lire(cle, chemin, prm, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    return get(chemin, prm).then(d => { st.D[cle] = d; return d; })
      .catch(e => { st.err[cle] = e.message; delete st.D[cle]; })
      .finally(() => { delete st.lit[cle]; rendre(); });
  }
  const cleM = () => 'modele|' + st.m.date, cleR = () => 'retours|' + st.r.date, cleG = () => 'registre|' + st.r.date;
  const R = {
    modele: f => lire(cleM(), '/dashboard/production/modele', { date: st.m.date }, f),
    stats: (id, f) => lire('stats|' + st.m.date + '|' + id, '/dashboard/production/suggestions', { date: st.m.date, ids: id }, f),
    retours: f => { if (f) { st.r.vPlus = []; st.r.vSuite = undefined; } return lire(cleR(), '/dashboard/production/retours', { date: st.r.date }, f); },
    registre: f => { if (f) { st.r.plus = []; st.r.suite = undefined; } return lire(cleG(), '/dashboard/production/registre', { date: st.r.date }, f); },
  };
  function charger(force) { return st.onglet === 'retours' ? Promise.all([R.retours(force), R.registre(force)]) : R.modele(force); }
  function ecrire(action, corps, texte, apres) {
    st.busy = true; st.msg = null; rendre();
    return post(action, corps).then(d => { st.msg = { texte: typeof texte === 'function' ? texte(d) : texte }; if (apres) { apres(d); } })
      .catch(e => {
        st.msg = { err: e.message, corps: e.corps || null };
        // Sans réponse de TF Buddy (incertain) ou état bougé : on ferme la saisie et on relit ; rien n'est renvoyé.
        if (e.corps && (e.corps.relire || e.corps.incertain)) { st.r.revue = null; st.r.reg = null; st.r.retour = null; delete st.D[cleR()]; delete st.D[cleM()]; delete st.D[cleG()]; charger(true); }
      })
      .finally(() => { st.busy = false; rendre(); });
  }
  // La liste de production est composée (l'original de TF Buddy à côté) ; l'analyse de planification et le planogramme
  // sont ceux de TF Buddy, tels quels (lot 4).
  const doc = prm => { const p = Object.assign({ shop: st.shop, type: 'liste' }, prm);
    window.DashDoc.ouvrir({ url: st.api + '/dashboard/production/document?' + new URLSearchParams(p).toString(), entetes: tfb,
      titre: { liste: 'Liste de production', planification: 'Analyse de planification', planogramme: 'Planogramme' }[p.type], original: p.type === 'liste', err: m => { st.msg = { err: m }; rendre(); } }); };

  /* ── Les morceaux de page ───────────────────────────────────────────────────────────────────────────────────── */
  const carte = h => `<section class="card table-card cai-carte"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="cai-res">${h}</p>`;
  const attente = t => C.attente(t);
  const seg = (act, L, on) => `<div class="seg cai-seg" role="group">${L.map(([k, l]) => `<button type="button" class="${String(k) === String(on) ? 'is-on' : ''}" data-act="${act}" data-v="${esc(k)}">${l}</button>`).join('')}</div>`;
  const magasinConnecte = C.connecte;
  const sansMagasin = quoi => magasinConnecte() ? '' : `<p class="cai-aide cai-att">Pour ${quoi}, connectez le compte TF Buddy du magasin : TF Buddy l’inscrit au nom de la personne connectée. <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button></p>`;
  function message() {
    const m = st.msg;
    if (!m) { return ''; }
    return `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}">${esc(m.err || m.texte)}${m.corps && m.corps.incertain ? ' L’écran a été relu.' : ''}${m.corps && m.corps.refus ? C.LIEN : ''}</div>`;
  }
  function refus(D, err, quoi) {
    const texte = err || (D && (D.texte || D.motif)) || ('TF Buddy ne donne pas ' + quoi + '.');
    return C.refus(texte, !magasinConnecte(), `
      <p class="cai-aide">Le modèle de la semaine et le rapprochement ne s’ouvrent qu’au compte TF Buddy du magasin (téléphone, PIN, code SMS), comme la Caisse et les Produits.</p>`);
  }
  function pret(cle, quoi) {
    const D = st.D[cle];
    if (!D && !st.err[cle]) { return [null, attente('Lecture ' + quoi + ' dans TF Buddy…')]; }
    if (!D || !D.ok) { return [null, refus(D, st.err[cle], quoi)]; }
    return [D, null];
  }
  const barre = (gauche, droite) => `<div class="ptf-barre">${gauche}<span class="cai-sp"></span>${droite || ''}</div>`;

  /* ── Modèle de la semaine ───────────────────────────────────────────────────────────────────────────────────── */
  const quantiteDu = (p, D, i) => { const d = D.semaine[i]; return p.exceptions && p.exceptions[d] != null ? p.exceptions[d] : p.jours[i]; };
  const M_FILTRES = [['tous', 'Tous', 'n'], ['aCompleter', 'À compléter', 'aCompleter'], ['obligatoires', 'Obligatoires', 'obligatoires'], ['optionnels', 'Optionnels', 'optionnels'], ['saison', 'Saisonniers', 'saison']];
  const mGarde = (p, f) => f === 'aCompleter' ? p.aCompleter : f === 'obligatoires' ? p.obligatoire : f === 'optionnels' ? !p.obligatoire : f === 'saison' ? p.saison : true;
  /** Les filtres du panel (production-weekly-template.js) : groupe, catégorie, secteur, période (ou « sans »), durées. */
  const mPasse = (p, m) => (!m.durees.length || m.durees.includes(p.duree)) && (!m.groupe || (p.groupes || []).includes(+m.groupe))
    && (!m.cat || p.idCat === +m.cat) && (!m.secteur || p.idSecteur === +m.secteur)
    && (!m.periode || (m.periode === 'sans' ? !(p.periodes || []).length : (p.periodes || []).includes(+m.periode)));
  const mFiltre = m => !!(m.durees.length || m.groupe || m.cat || m.secteur || m.periode || m.q || m.filtre !== 'tous');
  function choix(champ, tous, L, val, plus) {
    if (!L.length && !plus) { return ''; }
    return `<select class="input cai-sel" data-champ="${champ}" aria-label="${esc(tous)}"><option value="">${esc(tous)}</option>${plus || ''}${L.map(x => `<option value="${x.id}"${String(x.id) === String(val) ? ' selected' : ''}>${esc(x.nom)}</option>`).join('')}</select>`;
  }
  function filtresModele(D) {
    const F = D.filtres || {}, m = st.m;
    const cats = (F.categories || []).filter(c => !m.groupe || (c.groupes || []).includes(+m.groupe));
    const durees = `<span class="ptf-durees">durée de vie ${DUREES.map(([k, l]) => `<label class="cai-case"><input type="checkbox" data-champ="mduree" value="${k}"${m.durees.includes(k) ? ' checked' : ''}> ${l}</label>`).join('')}</span>`;
    return `<div class="pdt-filtres ptf-filtres">${choix('mgroupe', 'Tous les groupes', F.groupes || [], m.groupe)}${choix('mcat', 'Toutes les catégories', cats, m.cat)}${choix('msecteur', 'Tous les secteurs', F.secteurs || [], m.secteur)}
      ${choix('mperiode', 'Toutes les périodes', F.periodes || [], m.periode, `<option value="sans"${m.periode === 'sans' ? ' selected' : ''}>Sans période</option>`)}${durees}
      ${mFiltre(m) ? '<button type="button" class="linklike" data-act="m-effacer">tout effacer</button>' : ''}</div>`;
  }
  function pageModele() {
    const sem = st.D[cleM()] && st.D[cleM()].semaine;
    const nav = `<span class="ptf-nav"><button type="button" class="btn btn--sm btn--ghost" data-act="msem" data-v="-7" aria-label="Semaine précédente">‹</button>
      <b>${sem ? `Semaine du ${fD(sem[0])} au ${fDA(sem[6])}` : 'Semaine'}</b><button type="button" class="btn btn--sm btn--ghost" data-act="msem" data-v="7" aria-label="Semaine suivante">›</button>
      ${sem && !(AUJ() >= sem[0] && AUJ() <= sem[6]) ? '<button type="button" class="linklike" data-act="msem" data-v="0">cette semaine</button>' : ''}</span>`;
    const [D, vide] = pret(cleM(), 'le modèle de la semaine');
    const outils = `<input class="input cai-q" type="search" id="ptf-mq" placeholder="Produit ou catégorie" value="${esc(st.m.q)}" aria-label="Produit ou catégorie">`;
    if (!D) { return barre(nav, outils) + vide; }
    const S = D.resume, E = D.evenements;
    const res = resume(`<b>${S.n} ${pl(S.n, 'produit', 'produits')}</b> au modèle${S.aCompleter ? ` · <span class="cai-att">${S.aCompleter} à compléter</span>` : ''}${S.obligatoires ? ` · ${S.obligatoires} ${pl(S.obligatoires, 'obligatoire', 'obligatoires')} (au moins 1 pièce chaque jour)` : ''}${E.length ? ` · ${E.length > 1 ? 'événements' : 'événement'} : ${E.map(e => `${esc(e.nom)} le ${fD(e.date)}`).join(', ')}` : ''}. La quantité de chaque jour revient chaque semaine ; un jour d’événement a la sienne.`);
    const SN = Object.assign({ optionnels: S.n - (S.obligatoires || 0) }, S);
    const filtres = `<div class="pdt-filtres">${seg('mfiltre', M_FILTRES.filter(([k, , c]) => k === 'tous' || k === st.m.filtre || SN[c] > 0).map(([k, l, c]) => [k, l + ' ' + SN[c]]), st.m.filtre)}
      <span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="liste-pdf">Liste de production…</button></div>` + filtresModele(D);
    const q = norm(st.m.q);
    const V = D.produits.filter(p => mGarde(p, st.m.filtre) && mPasse(p, st.m) && (!q || norm(p.nom).includes(q) || norm(p.categorie).includes(q)));
    const nCol = 9 + E.length;
    const tete = `<tr><th>Produit</th>${D.semaine.map((d, i) => `<th class="num">${JOURS[i]}<span class="sub">${fD(d)}</span></th>`).join('')}${E.map(e => `<th class="num ptf-ev">${esc(e.nom)}<span class="sub">${fD(e.date)}</span><span class="sub" title="la date de référence de TF Buddy">réf. ${fDA(e.comparaison)}</span></th>`).join('')}<th></th></tr>`;
    let h = '', cat = null;
    V.forEach(p => {
      if (p.categorie !== cat) { cat = p.categorie; h += `<tr class="pdt-cat"><td colspan="${nCol}">${esc(cat)}</td></tr>`; }
      const ed = st.m.edit && st.m.edit.id === p.id;
      const sub = [p.obligatoire ? 'obligatoire' : '', p.saison ? 'saisonnier' : ''].filter(Boolean).join(' · ');
      if (ed) {
        const e = st.m.edit;
        h += `<tr class="cai-ouv ptf-edit"><td>${esc(p.nom)}${sub ? `<span class="sub">${sub}</span>` : ''}</td>
          ${e.jours.map((v, i) => `<td class="num"><input class="input ptf-q${nombre(v) == null || (p.obligatoire && nombre(v) < 1) ? ' ptf-vide' : ''}" id="ptf-j${i}" inputmode="numeric" value="${esc(v)}" aria-label="${JOURS_L[i]}"></td>`).join('')}
          ${E.map(ev => `<td class="num"><input class="input ptf-q" id="ptf-e-${ev.date}" data-ev="${ev.date}" inputmode="numeric" value="${esc(e.ex[ev.date])}" placeholder="${esc(fQ(e.jours[ev.jour] === '' ? null : e.jours[ev.jour]))}" aria-label="${esc(ev.nom)}"></td>`).join('')}
          <td></td></tr>
          <tr class="cai-det"><td colspan="${nCol}">${statsHtml(p, D)}</td></tr>`;
        return;
      }
      h += `<tr><td>${esc(p.nom)}${sub ? `<span class="sub">${sub}</span>` : ''}</td>${D.semaine.map((d, i) => {
        const v = p.jours[i];
        return `<td class="num">${v == null ? '<span class="cai-att" title="à compléter">vide</span>' : (p.obligatoire && v < 1 ? `<span class="cai-ko">${v}</span>` : (v === 0 ? '<span class="cai-faible">0</span>' : v))}</td>`;
      }).join('')}${E.map(ev => { const x = p.exceptions && p.exceptions[ev.date]; return `<td class="num">${x != null ? `<b>${x}</b>` : `<span class="cai-faible" title="pas d’exception : la quantité du ${JOURS_L[ev.jour] || 'jour'}">${fQ(ev.jour !== false ? p.jours[ev.jour] : null)}</span>`}</td>`; }).join('')}
        <td class="cai-act"><button type="button" class="linklike" data-act="m-edit" data-id="${p.id}">modifier</button></td></tr>`;
    });
    if (!V.length) { h = `<tr><td colspan="${nCol}" class="cai-plus">Aucun produit ne correspond.</td></tr>`; }
    else {
      const tot = D.semaine.map((d, i) => V.reduce((s, p) => s + (+quantiteDu(p, D, i) || 0), 0));
      h += `<tr class="ptf-tot"><td>Pièces${V.length < D.produits.length ? ` <span class="cai-faible">(${V.length} ${pl(V.length, 'produit affiché', 'produits affichés')})</span>` : ''}</td>${tot.map(t => `<td class="num">${nf(t, 0)}</td>`).join('')}${E.map(() => '<td></td>').join('')}<td></td></tr>`;
    }
    return barre(nav, outils) + res + filtres + carte(`<table class="ptf-t"><thead>${tete}</thead><tbody>${h}</tbody></table>`)
      + `<p class="cai-aide">Pièces : le total de chaque jour de cette semaine, l’exception d’un événement comprise. En gras : une quantité d’événement ; en gris, le jour garde la quantité de son jour de la semaine. Le plan de production part de ce modèle.</p>${sansMagasin('changer le modèle')}`;
  }
  function statsHtml(p, D) {
    const S = st.D['stats|' + st.m.date + '|' + p.id], err = st.err['stats|' + st.m.date + '|' + p.id];
    if (!S && !err) { return '<span class="cai-aide">Lecture des ventes des six dernières semaines…</span>'; }
    if (!S || !S.produits || !S.produits[String(p.id)]) { return `<div class="cai-fin cai-sous"><span class="cai-aide cai-att">${esc(err || 'TF Buddy ne donne pas les ventes de ce produit.')}</span><span class="cai-btns"><button type="button" class="btn btn--sm btn--ghost" data-act="m-annuler">Annuler</button><button type="button" class="btn btn--sm btn--primary" data-act="m-ok">Enregistrer</button></span></div>`; }
    const X = S.produits[String(p.id)], E = D.evenements;
    const cel = m => m ? `<td class="num">${m.moyenne != null ? fQ(m.moyenne) : '—'}<span class="sub">${m.vus}/${m.attendus} j</span></td>` : '<td class="num cai-faible">—</td>';
    const prop = m => `<td class="num">${m && m.propose != null ? `<b>${m.propose}</b>` : '<span class="cai-faible">—</span>'}</td>`;
    const vides = st.m.edit.jours.some(v => nombre(v) == null) || E.some(ev => st.m.edit.ex[ev.date] === '' || st.m.edit.ex[ev.date] == null);
    return `<table class="cai-mini ptf-stats"><thead><tr><th>Six dernières semaines</th>${JOURS.map(j => `<th class="num">${j}</th>`).join('')}${E.map(e => `<th class="num">${esc(e.nom)}</th>`).join('')}</tr></thead><tbody>
      <tr><td>Vendus en moyenne</td>${X.jours.map(cel).join('')}${E.map(e => cel(X.evenements[e.date])).join('')}</tr>
      <tr><td>Proposition de TF Buddy</td>${X.jours.map(prop).join('')}${E.map(e => prop(X.evenements[e.date])).join('')}</tr></tbody></table>
      <div class="cai-fin cai-sous"><span class="cai-aide">La moyenne des mêmes jours sur six semaines (jours vus / attendus) ; un jour d’événement se compare à sa date de référence. Une case laissée vide prend la proposition de TF Buddy à l’enregistrement.${p.obligatoire ? ' Produit obligatoire : au moins 1 pièce chaque jour.' : ''}</span>
      <span class="cai-btns">${vides ? '<button type="button" class="btn btn--sm btn--ghost" data-act="m-proposer">Compléter les cases vides</button>' : ''}<button type="button" class="btn btn--sm btn--ghost" data-act="m-annuler">Annuler</button><button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="m-ok"${st.busy ? ' disabled' : ''}>Enregistrer</button></span></div>`;
  }
  function editerModele(id) {
    const D = st.D[cleM()], p = D && D.produits.find(x => x.id === id);
    if (!p) { return; }
    const ex = {};
    D.evenements.forEach(e => { ex[e.date] = p.exceptions && p.exceptions[e.date] != null ? String(p.exceptions[e.date]) : ''; });
    st.m.edit = { id, revision: p.revision, jours: p.jours.map(v => v == null ? '' : String(v)), ex };
    st.msg = null; rendre(); R.stats(id);
    const i = st.el.querySelector('#ptf-j0'); if (i) { i.focus(); i.select(); }
  }
  function proposer() {
    const D = st.D[cleM()], e = st.m.edit, S = e && st.D['stats|' + st.m.date + '|' + e.id], X = S && S.produits && S.produits[String(e.id)];
    if (!X) { return; }
    const p = D.produits.find(x => x.id === e.id);
    e.jours = e.jours.map((v, i) => nombre(v) != null ? v : (X.jours[i] && X.jours[i].propose != null ? String(p.obligatoire ? Math.max(1, X.jours[i].propose) : X.jours[i].propose) : v));
    D.evenements.forEach(ev => { if (!e.ex[ev.date] && X.evenements[ev.date] && X.evenements[ev.date].propose != null) { e.ex[ev.date] = String(X.evenements[ev.date].propose); } });
    rendre();
  }
  function enregistrerModele() {
    const D = st.D[cleM()], e = st.m.edit, p = D && e && D.produits.find(x => x.id === e.id);
    if (!p || st.busy) { return; }
    const J = e.jours.map(v => nombre(v));
    const mal = J.findIndex(v => Number.isNaN(v) || (v != null && !Number.isInteger(v)));
    if (mal >= 0) { st.msg = { err: JOURS_L[mal] + ' : un nombre entier de pièces, 0 ou plus.' }; rendre(); return; }
    // Une case vide n'est jamais envoyée vide : le serveur prend la proposition de TF Buddy (au moins 1 pour un
    // obligatoire) ou refuse en nommant le jour (E16, audit du 04/12/2026).
    if (p.obligatoire && J.some(v => v != null && v < 1)) { st.msg = { err: 'Produit obligatoire : au moins 1 pièce chaque jour.' }; rendre(); return; }
    const ex = {};
    for (const ev of D.evenements) {
      const v = nombre(e.ex[ev.date]);
      if (Number.isNaN(v) || (v != null && !Number.isInteger(v))) { st.msg = { err: ev.nom + ' : un nombre entier de pièces, ou vide pour garder la quantité du jour.' }; rendre(); return; }
      if (v != null || (p.exceptions && p.exceptions[ev.date] != null)) { ex[ev.date] = v; }
    }
    const vides = J.filter(v => v == null).length;
    ecrire('modele', { date: st.m.date, id: p.id, revision: e.revision, jours: J, exceptions: ex }, d => `Modèle de ${d.nom} enregistré dans TF Buddy${vides ? ` (${vides} ${pl(vides, 'case vide remplie', 'cases vides remplies')} par sa proposition)` : ''}.`, d => {
      p.jours = d.jours; p.revision = d.revision; p.exceptions = Object.assign({}, Array.isArray(p.exceptions) ? {} : p.exceptions);
      (d.exceptions || []).forEach(x => { if (x.quantity == null) { delete p.exceptions[x.date]; } else { p.exceptions[x.date] = x.quantity; } });
      p.aCompleter = p.jours.some(v => v == null) || (p.obligatoire && p.jours.some(v => v < 1));
      D.resume.aCompleter = D.produits.filter(x => x.aCompleter).length;
      st.m.edit = null;
    });
  }

  /* ── Retours ────────────────────────────────────────────────────────────────────────────────────────────────── */
  /** La saisie du rapprochement : le confirmé de chaque ligne (déjà validé, sinon compté, sinon vide). */
  function saisieDe(D) {
    if (st.r.version === D.version && st.r.saisie) { return; }
    const S = {};
    D.lignes.forEach(l => { const v = l.confirmeAvant != null ? l.confirmeAvant : l.compte; S[l.id] = { q: v == null ? '' : String(v), recompte: false, raison: l.raisonAvant || '' }; });
    st.r.saisie = S; st.r.version = D.version; st.r.revue = null;
  }
  /** Le stock après validation, et l'ajustement : comme le panel (confirmé + mouvements après le comptage ; recompté : confirmé). */
  function cible(l, s) { const q = nombre(s.q); if (q == null || Number.isNaN(q)) { return [null, null]; } const t = s.recompte ? q : q + (l.apres || 0); return [t, l.stock == null ? null : Math.round((t - l.stock) * 10000) / 10000]; }
  const R_FILTRES = [['tous', 'Tous', 'n'], ['ecart', 'Écarts', 'ecarts'], ['manque', 'Données manquantes', 'manques'], ['recompter', 'À recompter', 'recompter']];
  function pageRetours() {
    const j = st.r.date;
    const nav = `<span class="ptf-nav"><button type="button" class="btn btn--sm btn--ghost" data-act="rjour" data-v="-1" aria-label="Jour précédent">‹</button>
      <input class="input cai-date" type="date" data-champ="rdate" value="${esc(j)}" max="${AUJ()}" aria-label="Jour"><button type="button" class="btn btn--sm btn--ghost" data-act="rjour" data-v="1" aria-label="Jour suivant"${j >= AUJ() ? ' disabled' : ''}>›</button>
      ${j !== AUJ() ? '<button type="button" class="linklike" data-act="rjour" data-v="0">aujourd’hui</button>' : ''}</span>`;
    const [D, vide] = pret(cleR(), 'le rapprochement du jour');
    if (!D) { return barre(nav) + vide + registreHtml(); }
    saisieDe(D);
    const S = D.resume, ed = D.peutValider && magasinConnecte();
    const etat = D.statut === 'approved' ? 'cai-ok' : D.statut === 'disabled' ? 'cai-faible' : 'cai-att';
    const res = resume(`Rapprochement du ${fDA(D.date)} : <b class="${etat}">${esc(D.statutTexte)}</b>${D.validation ? ` le ${esc(D.validation.le || '—')}${D.validation.par ? ' par ' + esc(D.validation.par) : ''}` : ''}
      · ${S.n} ${pl(S.n, 'produit', 'produits')}${S.ecarts ? ` · <span class="cai-ko">${S.ecarts} ${pl(S.ecarts, 'écart', 'écarts')}</span>` : ''}${S.manques ? ` · <span class="cai-att">${S.manques} sans donnée complète</span>` : ''}${S.recompter ? ` · <span class="cai-ko">${S.recompter} à recompter</span>` : ''}.`);
    const alertes = D.alertes.length ? `<div class="cai-msg cai-att">${D.alertes.map(esc).join(' · ')}</div>` : '';
    if (!D.pilote) { return barre(nav) + res + `<section class="card cai-refus"><p>Le rapprochement du jour n’est pas ouvert à ce magasin dans TF Buddy : il s’ouvre au réseau.</p></section>` + ventesHtml(D) + registreHtml(); }
    // Lot 4 : « avec activité » (le panel s'ouvre ainsi : produit, vendu, remboursé ce jour) ; une ligne à traiter reste
    // toujours visible. La recherche : le nom, le code (sku) ou « #numéro ».
    const act = l => l.activite || l.etat !== 'ok', nAct = D.lignes.filter(act).length;
    const filtres = `<div class="pdt-filtres">${seg('rvue', [['activite', 'Avec activité ' + nAct], ['tout', 'Tout ' + S.n]], st.r.vue)}${seg('rfiltre', R_FILTRES.filter(([k, , c]) => k === 'tous' || k === st.r.filtre || S[c] > 0).map(([k, l, c]) => [k, l + ' ' + S[c]]), st.r.filtre)}</div>`;
    const q = norm(st.r.q), num = /^#\d+$/.test(q) ? +q.slice(1) : null;
    const V = D.lignes.filter(l => (st.r.filtre === 'tous' || l.etat === st.r.filtre) && (st.r.vue === 'tout' || act(l))
      && (!q || (num !== null ? l.id === num : norm(l.nom).includes(q) || norm(l.sku).includes(q) || String(l.id) === q)));
    const lignes = V.map(l => {
      const s = st.r.saisie[l.id] || { q: '', recompte: false, raison: '' };
      const [t, aj] = cible(l, s);
      const confirme = ed ? `<input class="input ptf-q${nombre(s.q) == null || Number.isNaN(nombre(s.q)) ? ' ptf-vide' : ''}" id="ptf-c-${l.id}" data-ligne="${l.id}" inputmode="decimal" value="${esc(s.q)}" aria-label="Confirmé · ${esc(l.nom)}">` : fQ(nombre(s.q));
      const ecart = l.ecart == null ? '<span class="cai-faible">—</span>' : `<span class="${Math.abs(l.ecart) > 0.00005 ? 'cai-ko' : 'cai-faible'}">${fS(l.ecart)}</span>`;
      const note = [l.recompter ? '<span class="cai-ko">à recompter maintenant</span>' : '', ...l.alertes.map(a => `<span class="cai-att">${esc(a)}</span>`)].filter(Boolean).join(' · ');
      const recompte = ed && (l.peutRecompter || l.recompter) ? `<label class="cai-case"><input type="checkbox" data-champ="recompte" data-ligne="${l.id}"${s.recompte ? ' checked' : ''}> recompté maintenant</label>` : '';
      const raison = ed && (s.recompte || (l.ecart != null && Math.abs(l.ecart) > 0.00005) || s.raison) ? `<input class="input ptf-raison" id="ptf-r-${l.id}" data-ligne="${l.id}" maxlength="500" value="${esc(s.raison)}" placeholder="${s.recompte ? 'raison (obligatoire)' : 'raison (facultative)'}" aria-label="Raison · ${esc(l.nom)}">` : (l.raisonAvant && !ed ? `<span class="cai-faible">${esc(l.raisonAvant)}</span>` : '');
      return `<tr><td>${esc(l.nom)}<span class="sub">${esc(l.sku || '#' + l.id)}${note ? ' · ' + note : ''}</span></td><td class="num">${fQ(l.ouverture)}</td><td class="num">${fQ(l.production)}</td>
        <td class="num">${fQ(l.vendus)}${l.rembourses || l.retournes ? `<span class="sub">${l.rembourses ? `remb. ${fQ(l.rembourses)}` : ''}${l.rembourses && l.retournes ? ' · ' : ''}${l.retournes ? `repris ${fQ(l.retournes)}` : ''}</span>` : ''}</td>
        <td class="num">${fQ(l.attendu)}</td><td class="num">${l.compte == null ? '<span class="cai-att">—</span>' : fQ(l.compte)}${l.compteA ? `<span class="sub" title="l’heure du comptage en cuisine">à ${esc(l.compteA)}</span>` : ''}</td><td class="num">${ecart}</td>
        <td class="num">${confirme}</td><td class="num">${t == null ? '—' : fQ(t)}${aj ? `<span class="sub ${aj < 0 ? 'cai-ko' : ''}">${fS(aj)}</span>` : ''}</td><td>${recompte}${raison}</td></tr>`;
    }).join('') || `<tr><td colspan="10" class="cai-plus">${D.lignes.length ? (st.r.vue === 'activite' && !q && st.r.filtre === 'tous' ? 'Aucun produit avec activité ce jour. <button type="button" class="linklike" data-act="rvue" data-v="tout">voir tout</button>' : 'Aucun produit ne correspond.') : 'Aucun article à rapprocher ce jour.'}</td></tr>`;
    const table = carte(`<table class="ptf-t ptf-rap"><thead><tr><th>Produit</th><th class="num">Ouverture</th><th class="num">Production</th><th class="num">Vendus</th><th class="num">Attendu</th><th class="num">Compté</th><th class="num">Écart</th><th class="num">Confirmé</th><th class="num">Stock après</th><th>Recomptage, raison</th></tr></thead><tbody>${lignes}</tbody></table>`);
    const pied = ed && D.lignes.length ? (st.r.revue ? revueHtml(D) : `<div class="cai-fin"><span class="cai-aide">Le confirmé de chaque produit devient son stock du soir ; le stock d’après tient compte des ventes enregistrées après le comptage.</span><span class="cai-btns"><button type="button" class="btn btn--primary" data-act="r-revoir">${D.statut === 'approved' ? 'Valider à nouveau…' : 'Valider le rapprochement…'}</button></span></div>`)
      : (!D.peutValider && D.lignes.length ? '<p class="cai-aide">TF Buddy ne laisse pas valider ce jour (droit du compte, ou journée pas encore close).</p>' : '');
    return barre(nav, `<input class="input cai-q" type="search" id="ptf-rsq" placeholder="Produit, code ou #numéro" value="${esc(st.r.q)}" aria-label="Chercher un produit"><button type="button" class="btn btn--sm btn--ghost" data-act="relire">Relire</button>`) + res + alertes + filtres + table + pied + sansMagasin('valider le rapprochement ou reprendre un retour') + ventesHtml(D) + registreHtml();
  }
  function revueHtml(D) {
    const L = D.lignes.map(l => { const s = st.r.saisie[l.id]; const [t, aj] = cible(l, s); return { l, t, aj }; }).filter(x => x.aj);
    return `<section class="card ptf-revue"><h3>Avant de valider</h3>
      <p class="cai-aide">${L.length ? `${L.length} ${pl(L.length, 'produit verra son stock ajusté', 'produits verront leur stock ajusté')} dans TF Buddy :` : 'Aucun stock ne change : le rapprochement se valide tel quel.'}</p>
      ${L.length ? `<table class="cai-mini"><thead><tr><th>Produit</th><th class="num">Stock enregistré</th><th class="num">Stock après</th><th class="num">Ajustement</th></tr></thead><tbody>${L.map(x => `<tr><td>${esc(x.l.nom)}</td><td class="num">${fQ(x.l.stock)}</td><td class="num">${fQ(x.t)}</td><td class="num ${x.aj < 0 ? 'cai-ko' : ''}">${fS(x.aj)}</td></tr>`).join('')}</tbody></table>` : ''}
      <div class="cai-acts"><button type="button" class="btn btn--primary${st.busy ? ' is-busy' : ''}" data-act="r-valider"${st.busy ? ' disabled' : ''}>Valider dans TF Buddy</button><button type="button" class="btn btn--ghost" data-act="r-revue-annuler">Revenir à la saisie</button></div></section>`;
  }
  function revoir() {
    const D = st.D[cleR()];
    for (const l of D.lignes) {
      const s = st.r.saisie[l.id], q = nombre(s.q);
      const err = q == null || Number.isNaN(q) ? 'le confirmé (0 ou plus, au plus quatre décimales)' : l.recompter && !s.recompte ? 'à recompter maintenant : cochez « recompté maintenant »'
        : s.recompte && !String(s.raison).trim() ? 'dites pourquoi il a été recompté' : cible(l, s)[0] < 0 ? 'le stock qui en résulte serait négatif' : '';
      if (err) { st.r.filtre = 'tous'; st.r.vue = 'tout'; st.r.q = ''; st.msg ={ err: l.nom + ' : ' + err + '.' }; rendre(); const i = st.el.querySelector('#ptf-c-' + l.id); if (i) { i.focus(); } return; }
    }
    st.r.revue = { cle: cleUnique() }; st.msg = null; rendre();
  }
  function valider() {
    const D = st.D[cleR()];
    if (!D || !st.r.revue || st.busy) { return; }
    const lignes = D.lignes.map(l => { const s = st.r.saisie[l.id]; return { id: l.id, confirme: String(s.q).replace(',', '.'), recompte: !!s.recompte, raison: String(s.raison || '').trim() }; });
    ecrire('approuver', { date: D.date, version: D.version, cle: st.r.revue.cle, lignes }, d => `Rapprochement du ${fDA(d.date)} validé dans TF Buddy (${d.n} ${pl(d.n, 'produit', 'produits')}).`,
      () => { st.r.revue = null; st.r.saisie = null; st.r.version = null; delete st.D[cleR()]; R.retours(true); });
  }

  /* ── Les retours physiques ──────────────────────────────────────────────────────────────────────────────────── */
  function ventesHtml(D) {
    if (D.ventes == null) { return `<h3 class="ptf-h">Ventes à reprendre</h3><p class="cai-aide cai-att">TF Buddy ne donne pas les ventes du jour à reprendre.</p>`; }
    const ed = magasinConnecte(), r = st.r.retour;
    // Les ventes au-delà des cent premières (lot 4) : « Ventes suivantes » lit la page d'après (curseur de TF Buddy).
    const suite = st.r.vSuite !== undefined ? st.r.vSuite : D.ventesSuite, lit = !!st.lit['ventes|' + D.date];
    const lignes = ventesToutes(D).map(v => {
      const o = r && r.vente === v.id;
      return `<tr class="${o ? 'cai-ouv' : ''}"><td>${esc(v.heure || '—')}</td><td>${esc(v.nom)}</td><td class="num">${fQ(v.vendu)}</td><td class="num">${v.repris ? fQ(v.repris) : '<span class="cai-faible">0</span>'}</td><td class="num">${fQ(v.reste)}</td>
        <td class="cai-act">${ed ? `<button type="button" class="linklike" data-act="ret" data-v="${esc(v.id)}">${o ? 'fermer' : 'reprendre'}</button>` : ''}</td></tr>` + (o ? `<tr class="cai-det"><td colspan="6">${retourForm(v)}</td></tr>` : '');
    }).join('') || `<tr><td colspan="6" class="cai-plus">Aucune vente du ${fDA(D.date)} à reprendre.</td></tr>`;
    return `<h3 class="ptf-h">Ventes à reprendre</h3><p class="cai-aide">Un client rapporte un produit vendu ce jour : il revient en stock s’il est revendable, sinon il est jeté. Le remboursement se fait en caisse.</p>`
      + carte(`<table><thead><tr><th>Heure</th><th>Produit</th><th class="num">Vendu</th><th class="num">Déjà repris</th><th class="num">Reste</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`)
      + (suite ? `<div class="cai-fin"><span class="cai-aide">${ventesToutes(D).length} ventes lues ; TF Buddy en a d’autres ce jour.</span><span class="cai-btns"><button type="button" class="btn btn--sm${lit ? ' is-busy' : ''}" data-act="ventes-suite"${lit ? ' disabled' : ''}>Ventes suivantes ›</button></span></div>` : '');
  }
  const ventesToutes = D => (D.ventes || []).concat(st.r.vPlus);
  /** La page suivante des ventes : ajoutée sous les précédentes, le curseur suivant gardé. */
  function ventesSuivantes() {
    const D = st.D[cleR()], cur = st.r.vSuite !== undefined ? st.r.vSuite : D && D.ventesSuite, k = 'ventes|' + (D && D.date);
    if (!D || !cur || st.lit[k]) { return; }
    st.lit[k] = true; rendre();
    get('/dashboard/production/ventes', { date: D.date, curseur: cur })
      .then(x => { if (st.D[cleR()] !== D) { return; } const vus = new Set(ventesToutes(D).map(v => v.id)); st.r.vPlus = st.r.vPlus.concat((x.ventes || []).filter(v => !vus.has(v.id))); st.r.vSuite = x.suite || null; })
      .catch(e => { st.msg = { err: e.message }; })
      .finally(() => { delete st.lit[k]; rendre(); });
  }
  function retourForm(v) {
    const r = st.r.retour;
    return `<div class="ptf-ret"><label>Quantité <input class="input ptf-q" id="ptf-rq" inputmode="decimal" value="${esc(r.q)}" aria-label="Quantité reprise"></label>
      ${seg('ret-sort', [['revendable', 'Revendable — remis en stock'], ['jete', 'Jeté — pas remis en stock']], r.sort)}
      <input class="input ptf-raison" id="ptf-rr" maxlength="500" value="${esc(r.raison)}" placeholder="Pourquoi la vente revient (obligatoire)" aria-label="Raison du retour">
      <button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="ret-ok"${st.busy || !r.sort ? ' disabled' : ''}>Enregistrer le retour</button>
      <span class="cai-aide">au plus ${fQ(v.reste)}</span></div>`;
  }
  function enregistrerRetour() {
    const D = st.D[cleR()], r = st.r.retour, v = D && r && ventesToutes(D).find(x => x.id === r.vente);
    if (!v || st.busy) { return; }
    const q = nombre(r.q);
    if (q == null || Number.isNaN(q) || q <= 0) { st.msg = { err: 'La quantité reprise : au-dessus de 0, au plus quatre décimales.' }; rendre(); return; }
    if (q > v.reste + 0.00005) { st.msg = { err: 'Au plus ' + fQ(v.reste) + ' : le reste de cette vente.' }; rendre(); return; }
    if (!String(r.raison).trim()) { st.msg = { err: 'Dites pourquoi la vente revient.' }; rendre(); return; }
    ecrire('retour', { date: D.date, vente: v.id, quantite: String(r.q).replace(',', '.'), sort: r.sort, raison: String(r.raison).trim(), cle: r.cle },
      d => `Retour de ${fQ(d.quantite)} × ${d.nom} enregistré : ${d.sort === 'revendable' ? 'remis en stock' + (d.stock != null ? ' (stock ' + fQ(d.stock) + ')' : '') : 'jeté'}.`,
      () => { st.r.retour = null; st.r.saisie = null; st.r.version = null; st.r.vPlus = []; st.r.vSuite = undefined; delete st.D[cleR()]; R.retours(true); });
  }

  /* ── Le registre de production du jour (TF Buddy) ───────────────────────────────────────────────────────────────
   * Ce que le panel fait dans son suivi de production (shop-production-workspace.js) et que le cockpit ne fait nulle
   * part ailleurs : recevoir une cuisson, corriger ou affecter une réception, relancer les ventes, lire le journal. La
   * perte se déclare dans Produits › Pertes ; la clôture (comptage, écarts, événements à rapprocher) dans Clôture. */
  function registreHtml() {
    const G = st.D[cleG()], err = st.err[cleG()], titre = '<h3 class="ptf-h">Registre de production du jour</h3>';
    if (!G && !err) { return titre + '<p class="cai-aide">Lecture du registre de TF Buddy…</p>'; }
    if (!G || !G.ok) { return titre + `<p class="cai-aide cai-att">${esc(err || 'TF Buddy ne donne pas le registre du jour.')}</p>`; }
    if (!G.actif) { return titre + '<p class="cai-aide">Le registre de production de TF Buddy n’est pas actif dans ce magasin : rien à enregistrer ici.</p>'; }
    const ed = G.peutEcrire && magasinConnecte(), o = st.r.reg;
    const aide = `<p class="cai-aide">Ce que la production a sorti du four, cuisson par cuisson ; les ventes, retours et pertes s’y inscrivent seuls. Une perte se déclare dans Produits › Pertes, la journée se clôture dans Clôture.${G.pourquoi ? ` <span class="cai-att">Rien ne s’enregistre : ${esc(G.pourquoi)}.</span>` : ''}</p>`
      + (G.blocages.length ? `<p class="cai-aide cai-ko">${G.blocages.map(esc).join(' · ')}</p>` : '');
    // Les cuissons du plan du jour.
    const cuis = G.cuissons.map(c => {
      const ouv = o && o.type === 'reception' && o.id === c.id, sansCompte = c.lignes.filter(l => l.reste > 0 && !l.compte);
      const prevu = c.lignes.reduce((s, l) => s + l.prevu, 0), fait = c.lignes.reduce((s, l) => s + l.fait, 0);
      const act = ed && c.reste > 0 ? `<button type="button" class="linklike" data-act="reg" data-t="reception" data-v="${esc(c.id)}">${ouv ? 'fermer' : 'recevoir…'}</button>` : '';
      let h = `<tr class="${ouv ? 'cai-ouv' : ''}"><td>${esc(c.nom)}${sansCompte.length ? `<span class="sub cai-ko">pas encore compté : ${sansCompte.map(l => esc(l.nom)).join(', ')}</span>` : ''}</td><td>${esc(c.debut || '—')}${c.fin ? '–' + esc(c.fin) : ''}</td>
        <td class="num">${fQ(prevu)}</td><td class="num">${fQ(fait)}</td><td class="num">${c.reste > 0 ? `<span class="cai-ko">${fQ(c.reste)}</span>` : '<span class="cai-faible">0</span>'}</td><td class="cai-act">${act}</td></tr>`;
      if (ouv) {
        const L = c.lignes.filter(l => l.reste > 0);
        h += `<tr class="cai-det"><td colspan="6"><div class="cai-fin cai-sous"><span class="cai-aide">Reçu maintenant : ${L.map(l => `${fQ(l.reste)} × ${esc(l.nom)}`).join(', ')}.${sansCompte.length ? ' <span class="cai-ko">Comptez d’abord ' + sansCompte.map(l => esc(l.nom)).join(', ') + ' (Produits › Stock).</span>' : ''}</span>
          <span class="cai-btns"><button type="button" class="btn btn--sm btn--ghost" data-act="reg-fermer">Annuler</button><button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="reg-ok"${st.busy || sansCompte.length ? ' disabled' : ''}>Enregistrer la réception</button></span></div></td></tr>`;
      }
      return h;
    }).join('') || '<tr><td colspan="6" class="cai-plus">Aucune cuisson au plan du jour de TF Buddy.</td></tr>';
    // Les réceptions : celles qui attendent une cuisson, puis les affectées.
    const recs = G.aAffecter.concat(G.receptions).map(r => {
      const ouv = o && (o.type === 'correction' || o.type === 'affectation') && o.id === r.id;
      const acts = ed ? [r.affectee ? '' : `<button type="button" class="linklike" data-act="reg" data-t="affectation" data-v="${esc(r.id)}">affecter…</button>`,
        `<button type="button" class="linklike" data-act="reg" data-t="correction" data-v="${esc(r.id)}">corriger…</button>`].filter(Boolean).join(' · ') : '';
      let h = `<tr class="${ouv ? 'cai-ouv' : ''}"><td>${esc(r.quand || '—')}</td><td>${esc(r.nom)}</td><td class="num">${fQ(r.q)}${r.origine != null && r.q !== r.origine ? `<span class="sub">reçu ${fQ(r.origine)}</span>` : ''}</td>
        <td>${r.affectee ? esc(r.cuisson || '—') : '<span class="cai-ko">à affecter</span>'}</td><td class="cai-act">${acts}</td></tr>`;
      if (ouv) { h += `<tr class="cai-det"><td colspan="5">${o.type === 'affectation' ? affecterForm(r) : corrigerForm(r)}</td></tr>`; }
      return h;
    }).join('') || '<tr><td colspan="5" class="cai-plus">Aucune réception aujourd’hui.</td></tr>';
    // Le journal des événements.
    const E = G.evenements.concat(st.r.plus), suite = st.r.suite === undefined ? G.suite : st.r.suite, aTraiter = E.filter(e => e.aTraiter && e.type === 'vente').length;
    const evs = E.map(e => `<tr><td>${esc(e.quand || '—')}</td><td>${esc(e.nom)}</td><td>${esc(e.type)}</td><td class="num">${fQ(e.q)}</td><td class="${e.aTraiter ? 'cai-ko' : 'cai-faible'}">${esc(e.etat)}</td></tr>`).join('')
      || '<tr><td colspan="5" class="cai-plus">Aucun événement aujourd’hui.</td></tr>';
    const relance = ed && aTraiter ? `<div class="cai-fin"><span class="cai-aide"><span class="cai-ko">${aTraiter} ${pl(aTraiter, 'vente n’est pas encore appliquée', 'ventes ne sont pas encore appliquées')}</span> au registre.</span><span class="cai-btns"><button type="button" class="btn btn--sm${st.busy ? ' is-busy' : ''}" data-act="reg-ventes"${st.busy ? ' disabled' : ''}>Relancer les ventes</button></span></div>` : '';
    return titre + aide
      + carte(`<table class="ptf-t"><thead><tr><th>Cuisson</th><th>Heures</th><th class="num">Prévu</th><th class="num">Reçu</th><th class="num">Reste</th><th></th></tr></thead><tbody>${cuis}</tbody></table>`)
      + carte(`<table class="ptf-t"><thead><tr><th>Reçue à</th><th>Produit</th><th class="num">Quantité</th><th>Cuisson</th><th></th></tr></thead><tbody>${recs}</tbody></table>`)
      + carte(`<table class="ptf-t"><thead><tr><th>Heure</th><th>Produit</th><th>Événement</th><th class="num">Quantité</th><th>État</th></tr></thead><tbody>${evs}</tbody></table>`)
      + (suite ? '<p class="cai-plus"><button type="button" class="linklike" data-act="reg-suite">événements suivants</button></p>' : '') + relance
      + (G.pourquoi ? '' : sansMagasin('enregistrer au registre'));
  }
  function corrigerForm(r) {
    const o = st.r.reg;
    const borne = r.borne ? `<span class="ptf-borne">Un comptage a eu lieu à ${esc(r.borne.quand || '—')}, après cette réception. Comprenait-il déjà la correction ?
      ${seg('reg-inclus', [['oui', 'oui'], ['non', 'non']], o.inclus == null ? '' : (o.inclus ? 'oui' : 'non'))}</span>` : '';
    return `<div class="ptf-ret"><label>Quantité reçue <input class="input ptf-q" id="ptf-gq" inputmode="decimal" value="${esc(o.q)}" aria-label="Quantité corrigée"></label>
      <input class="input ptf-raison" id="ptf-gr" maxlength="500" value="${esc(o.raison)}" placeholder="Pourquoi la réception est corrigée (obligatoire)" aria-label="Raison de la correction">${borne}
      <button type="button" class="btn btn--sm btn--ghost" data-act="reg-fermer">Annuler</button><button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="reg-ok"${st.busy || (r.borne && o.inclus == null) ? ' disabled' : ''}>Corriger</button></div>`;
  }
  function affecterForm(r) {
    const o = st.r.reg;
    if (!r.choix.length) { return '<p class="cai-aide cai-att">Aucune cuisson du jour ne prévoit ce produit : TF Buddy ne peut pas l’y affecter.</p>'; }
    return `<div class="ptf-ret"><label>Cuisson <select class="input cai-sel" data-champ="reg-ligne" aria-label="Cuisson">${r.choix.map(c => `<option value="${esc(c.ligne)}"${c.ligne === o.ligne ? ' selected' : ''}>${esc(c.nom)}</option>`).join('')}</select></label>
      <button type="button" class="btn btn--sm btn--ghost" data-act="reg-fermer">Annuler</button><button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="reg-ok"${st.busy ? ' disabled' : ''}>Affecter</button></div>`;
  }
  function ouvrirReg(type, id) {
    const G = st.D[cleG()];
    if (st.r.reg && st.r.reg.type === type && st.r.reg.id === id) { st.r.reg = null; rendre(); return; }
    const r = G && G.aAffecter.concat(G.receptions).find(x => x.id === id);
    st.r.reg = { type, id, cle: cleUnique(), q: r && r.q != null ? String(r.q) : '', raison: '', inclus: null, ligne: r && r.choix && r.choix[0] ? r.choix[0].ligne : '' };
    st.msg = null; rendre();
  }
  function enregistrerReg() {
    const o = st.r.reg, G = st.D[cleG()];
    if (!o || !G || st.busy) { return; }
    const fini = () => { st.r.reg = null; R.registre(true); };
    const base = { date: G.date, cle: o.cle };
    if (o.type === 'reception') { ecrire('reception', Object.assign(base, { cuisson: o.id }), d => d.texte, fini); return; }
    if (o.type === 'affectation') { ecrire('affectation', Object.assign(base, { reception: o.id, ligne: o.ligne }), d => d.texte, fini); return; }
    const q = nombre(o.q);
    if (q == null || Number.isNaN(q)) { st.msg = { err: 'La quantité reçue : 0 ou plus, au plus quatre décimales.' }; rendre(); return; }
    if (!String(o.raison).trim()) { st.msg = { err: 'Dites pourquoi la réception est corrigée.' }; rendre(); return; }
    const r = G.aAffecter.concat(G.receptions).find(x => x.id === o.id);
    if (r && r.borne && o.inclus == null) { st.msg = { err: 'Dites si le comptage d’après comprenait déjà la correction.' }; rendre(); return; }
    ecrire('correction', Object.assign(base, { reception: o.id, quantite: String(o.q).replace(',', '.'), raison: String(o.raison).trim() }, r && r.borne ? { comptageInclus: o.inclus } : {}), d => d.texte, fini);
  }
  function suiteJournal() {
    const G = st.D[cleG()], c = st.r.suite === undefined ? G && G.suite : st.r.suite;
    if (!c) { return; }
    get('/dashboard/production/registre', { date: st.r.date, curseur: c }).then(d => { st.r.plus = st.r.plus.concat(d.evenements || []); st.r.suite = d.suite || null; })
      .catch(e => { st.msg = { err: e.message }; }).finally(rendre);
  }

  /* ── Les documents du modèle (lot 4) ─────────────────────────────────────────────────────────────────────────────
   * La liste de production : les jours, les durées de vie et les obligatoires choisis (le panel, weekly-template/pdf :
   * days, shelf_lives, mandatory) ; de TF Buddy, tels quels : l'analyse de planification (PDF, ces jours de la semaine
   * sur la période) et le planogramme brut (CSV). La fenêtre part des filtres du modèle. */
  function fenetre() {
    const m = st.mo;
    if (!m) { return ''; }
    const X = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>';
    const jours = JOURS.map((l, i) => `<label class="cai-case"><input type="checkbox" data-champ="dj" value="${i + 1}"${m.jours.includes(i + 1) ? ' checked' : ''}> ${l}</label>`).join('');
    const durees = DUREES.map(([k, l]) => `<label class="cai-case"><input type="checkbox" data-champ="dd" value="${k}"${m.durees.includes(k) ? ' checked' : ''}> ${l}</label>`).join('');
    const okL = m.jours.length && m.durees.length, okP = m.jours.length && m.du && m.au;
    return `<div class="confirm cai-fen" data-act="fermer-fond"><div class="confirm__box card ptf-docs" role="dialog" aria-modal="true" aria-label="Documents du modèle"><div class="cai-fen-tete"><h3>Documents du modèle</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${X}</button></div>
      <div class="pdt-filtres"><span class="cai-aide">Jours</span>${jours}</div>
      <h4 class="ptf-h4">Liste de production · semaine du ${fD((st.D[cleM()] || {}).semaine ? st.D[cleM()].semaine[0] : st.m.date)}</h4>
      <div class="pdt-filtres"><span class="cai-aide">Durée de vie</span>${durees}</div>
      <div class="pdt-filtres">${seg('d-oblig', [['all', 'Tous les produits'], ['mandatory', 'Obligatoires'], ['optional', 'Optionnels']], m.oblig)}<span class="cai-sp"></span><button type="button" class="btn btn--sm btn--primary" data-act="d-liste"${okL ? '' : ' disabled'}>Ouvrir la liste</button></div>
      <h4 class="ptf-h4">Ventes passées, de TF Buddy</h4>
      <div class="pdt-filtres"><input type="date" class="cai-date" data-champ="ddu" value="${esc(m.du)}" max="${AUJ()}" aria-label="Du"><input type="date" class="cai-date" data-champ="dau" value="${esc(m.au)}" max="${AUJ()}" aria-label="Au">
        <span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="d-plan"${okP ? '' : ' disabled'}>Analyse de planification</button><button type="button" class="btn btn--sm btn--ghost" data-act="d-csv"${m.du && m.au ? '' : ' disabled'}>Planogramme (CSV)</button></div>
      <p class="cai-aide">Les deux documents sont ceux de TF Buddy, tels quels : l’analyse de planification par produit, sur les jours cochés de la période ; le planogramme brut, pour Excel.</p></div></div>`;
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  function rendre() {
    if (!st.el) { return; }
    const actif = document.activeElement, id = actif && st.el.contains(actif) ? actif.id : null, pos = id && actif.selectionStart != null ? [actif.selectionStart, actif.selectionEnd] : null;
    const corps = st.onglet === 'retours' ? pageRetours() : pageModele();
    st.el.innerHTML = `<div class="cai pdt ptf">${Object.keys(st.lit).length ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>${fenetre()}`;
    if (id) { const n = st.el.querySelector('#' + CSS.escape(id)); if (n) { n.focus(); if (pos && n.setSelectionRange) { try { n.setSelectionRange(pos[0], pos[1]); } catch (e) { /* champ sans sélection */ } } } }
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id != null ? +a.dataset.id : null, v = a.dataset.v;
    if (act === 'fermer-fond') { if (ev.target === a) { st.mo = null; rendre(); } return; }
    if (a.tagName === 'LABEL' || a.tagName === 'INPUT') { return; }
    ev.preventDefault();
    switch (act) {
      case 'fermer': st.mo = null; rendre(); break;
      case 'relire': st.D = {}; st.err = {}; st.r.saisie = null; st.r.version = null; st.r.revue = null; st.r.reg = null; rendre(); charger(true); break;
      case 'tfb-connecter': C.connecter(() => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); break;
      // Le modèle.
      case 'msem': st.m.date = +v === 0 ? AUJ() : decaler(st.m.date, +v); st.m.edit = null; st.msg = null; rendre(); R.modele(); break;
      case 'mfiltre': st.m.filtre = v; rendre(); break;
      case 'm-edit': editerModele(id); break;
      case 'm-annuler': st.m.edit = null; rendre(); break;
      case 'm-ok': enregistrerModele(); break;
      case 'm-proposer': proposer(); break;
      // Les documents du modèle (lot 4) : la fenêtre part des filtres du modèle ; avant, la liste partait toujours des sept jours.
      case 'liste-pdf': st.mo = { jours: [1, 2, 3, 4, 5, 6, 7], durees: st.m.durees.length ? st.m.durees.slice() : DUREES.map(([k]) => k),
        oblig: st.m.filtre === 'obligatoires' ? 'mandatory' : st.m.filtre === 'optionnels' ? 'optional' : 'all', du: decaler(AUJ(), -7), au: decaler(AUJ(), -1) }; rendre(); break;
      case 'd-oblig': if (st.mo) { st.mo.oblig = v; rendre(); } break;
      case 'd-liste': if (st.mo) { const m = st.mo; st.mo = null; rendre(); doc({ date: st.m.date, jours: m.jours.join(','), durees: m.durees.join(','), obligatoire: m.oblig }); } break;
      case 'd-plan': if (st.mo) { const m = st.mo; doc({ type: 'planification', du: m.du, au: m.au, jours: m.jours.join(',') }); } break;
      case 'd-csv': if (st.mo) { const m = st.mo; doc({ type: 'planogramme', du: m.du, au: m.au }); } break;
      case 'm-effacer': Object.assign(st.m, { q: '', filtre: 'tous', durees: [], groupe: '', cat: '', secteur: '', periode: '' }); rendre(); break;
      // Les retours.
      case 'rjour': { const j = +v === 0 ? AUJ() : decaler(st.r.date, +v); st.r = Object.assign(rVide(j > AUJ() ? AUJ() : j), { filtre: st.r.filtre, vue: st.r.vue, q: st.r.q }); st.msg = null; rendre(); charger(false); break; }
      case 'rfiltre': st.r.filtre = v; rendre(); break;
      case 'rvue': st.r.vue = v; rendre(); break;
      case 'ventes-suite': ventesSuivantes(); break;
      case 'r-revoir': revoir(); break;
      case 'r-revue-annuler': st.r.revue = null; rendre(); break;
      case 'r-valider': valider(); break;
      case 'ret': st.r.retour = st.r.retour && st.r.retour.vente === v ? null : { vente: v, q: '1', sort: null, raison: '', cle: cleUnique() }; st.msg = null; rendre(); break;
      case 'ret-sort': if (st.r.retour) { st.r.retour.sort = v; rendre(); } break;
      case 'ret-ok': enregistrerRetour(); break;
      // Le registre.
      case 'reg': ouvrirReg(a.dataset.t, v); break;
      case 'reg-fermer': st.r.reg = null; rendre(); break;
      case 'reg-inclus': if (st.r.reg) { st.r.reg.inclus = v === 'oui'; rendre(); } break;
      case 'reg-ok': enregistrerReg(); break;
      case 'reg-ventes': ecrire('ventes', { date: st.r.date, cle: cleUnique() }, d => d.texte, () => R.registre(true)); break;
      case 'reg-suite': suiteJournal(); break;
    }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ, change = ev.type === 'change', val = t.value;
    if (change && t.id && /^ptf-/.test(t.id)) { return; }
    if (t.id === 'ptf-mq') { st.m.q = val; rendre(); return; }
    if (t.id === 'ptf-rsq') { st.r.q = val; rendre(); return; }
    if (/^ptf-j\d$/.test(t.id) && st.m.edit) { const i = +t.id.slice(5); const avant = nombre(st.m.edit.jours[i]) == null; st.m.edit.jours[i] = val; if (avant !== (nombre(val) == null)) { rendre(); } return; }
    if (t.dataset.ev && st.m.edit) { st.m.edit.ex[t.dataset.ev] = val; return; }
    if (/^ptf-c-\d+$/.test(t.id) && st.r.saisie) { const s = st.r.saisie[t.dataset.ligne]; if (s) { s.q = val; st.r.revue = null; rendre(); } return; }
    if (/^ptf-r-\d+$/.test(t.id) && st.r.saisie) { const s = st.r.saisie[t.dataset.ligne]; if (s) { s.raison = val; st.r.revue = null; } return; }
    if (t.id === 'ptf-rq' && st.r.retour) { st.r.retour.q = val; return; }
    if (t.id === 'ptf-rr' && st.r.retour) { st.r.retour.raison = val; return; }
    if (t.id === 'ptf-gq' && st.r.reg) { st.r.reg.q = val; return; }
    if (t.id === 'ptf-gr' && st.r.reg) { st.r.reg.raison = val; return; }
    if (!c) { return; }
    switch (c) {
      case 'mduree': st.m.durees = DUREES.map(([k]) => k).filter(k => k === val ? t.checked : st.m.durees.includes(k)); rendre(); break;
      case 'mgroupe': st.m.groupe = val; st.m.cat = ''; rendre(); break;
      case 'mcat': st.m.cat = val; rendre(); break;
      case 'msecteur': st.m.secteur = val; rendre(); break;
      case 'mperiode': st.m.periode = val; rendre(); break;
      case 'reg-ligne': if (st.r.reg) { st.r.reg.ligne = val; } break;
      case 'dj': if (st.mo) { const n = +val; st.mo.jours = [1, 2, 3, 4, 5, 6, 7].filter(x => x === n ? t.checked : st.mo.jours.includes(x)); rendre(); } break;
      case 'dd': if (st.mo) { st.mo.durees = DUREES.map(([k]) => k).filter(k => k === val ? t.checked : st.mo.durees.includes(k)); rendre(); } break;
      case 'ddu': case 'dau': if (st.mo && change && /^\d{4}-\d{2}-\d{2}$/.test(val)) { st.mo[c === 'ddu' ? 'du' : 'au'] = val > AUJ() ? AUJ() : val; if (st.mo.du > st.mo.au) { [st.mo.du, st.mo.au] = [st.mo.au, st.mo.du]; } rendre(); } break;
      case 'recompte': { const s = st.r.saisie && st.r.saisie[t.dataset.ligne]; if (s) { s.recompte = t.checked; st.r.revue = null; rendre(); } break; }
      case 'rdate': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val) && val <= AUJ()) { st.r = Object.assign(rVide(val), { filtre: st.r.filtre, vue: st.r.vue, q: st.r.q }); rendre(); charger(false); } break;
    }
  }
  function touche(ev) {
    if (ev.key === 'Enter' && /^ptf-(j\d|e-)/.test(ev.target.id)) { ev.preventDefault(); enregistrerModele(); }
    if (ev.key === 'Enter' && /^ptf-r[qr]$/.test(ev.target.id)) { ev.preventDefault(); enregistrerRetour(); }
    if (ev.key === 'Enter' && /^ptf-g[qr]$/.test(ev.target.id)) { ev.preventDefault(); enregistrerReg(); }
    if (ev.key === 'Escape' && (st.m.edit || st.r.retour || st.r.revue || st.r.reg || st.mo)) { st.mo = null; st.m.edit = null; st.r.retour = null; st.r.revue = null; st.r.reg = null; rendre(); }
  }

  window.DashProdTfb = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api;
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null,
          m: mVide(AUJ()), r: rVide(AUJ()) });
        st.el = document.createElement('div'); st.el.className = 'pdt-module ptf-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie); st.el.addEventListener('keydown', touche);
      }
      if (o.date && /^\d{4}-\d{2}-\d{2}$/.test(o.date) && o.date !== st.dateVue) { st.dateVue = o.date; st.m.date = o.date; st.r.date = o.date > AUJ() ? AUJ() : o.date; }
      const onglet = o.onglet === 'retours' ? 'retours' : 'modele';
      if (onglet !== st.onglet) { st.msg = null; st.mo = null; st.m.edit = null; st.r.retour = null; st.r.revue = null; st.r.reg = null; }
      st.onglet = onglet;
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; st.r.saisie = null; st.r.version = null; st.r.revue = null; rendre(); charger(true); } },
    onglets: () => [['modele', 'Modèle de la semaine'], ['retours', 'Retours']],
  };
})();
