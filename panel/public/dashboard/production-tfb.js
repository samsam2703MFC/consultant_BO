/* Dashboard magasin › La journée › Production, les onglets repris de TF Buddy (03/12/2026, module 5 du transfert ; Sam :
 * « fais tout »). Paramètres, Plan de production, Clôture et Fours restent l'application /production (dashboard.js, son
 * cadre) ; ce module rend les deux autres :
 *   - MODÈLE DE LA SEMAINE : la quantité de chaque produit du lundi au dimanche, et celle des jours d'événement de la
 *     semaine (l'exception) ; un produit se modifie sur sa ligne, avec ses ventes des six dernières semaines et la
 *     proposition de TF Buddy (qui remplit les cases vides, à la demande) ; la liste de production en PDF ;
 *   - RETOURS : le rapprochement du jour de TF Buddy (ouverture, production, ventes, retours, attendu, compté, écart) à
 *     confirmer puis valider en une fois ; et le retour physique d'une vente du jour (revendable ou jeté, avec la raison).
 * Tout se lit et s'écrit dans TF Buddy (panel/src/production_tfb.php : GET /dashboard/production/…, POST
 * /dashboard/production/{modele|approuver|retour}) ; les écritures avec le compte du magasin connecté (tfb-magasin.js).
 * Mise en page de la Caisse (caisse.css, .cai-*), plus production-tfb.css (.ptf-*). Sobre : la couleur du texte dit l'état.
 *
 * `window.DashProdTfb.racine(shop, {apiBase, onglet: 'modele'|'retours', date})` rend l'élément du module, gardé d'un
 * rendu à l'autre ; les onglets sont ceux de la page Production (dashboard.js) ; `relire()` relit.
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d == null ? 4 : d }).replace(/\s/g, ' ');
  const fQ = n => n == null ? '—' : nf(n, Number.isInteger(+n) ? 0 : null);
  const fS = n => n == null ? '—' : (n > 0 ? '+' : n < 0 ? '−' : '') + fQ(Math.abs(n));
  const fD = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '—';
  const fDA = s => s ? fD(s) + '/' + String(s).slice(0, 4) : '—';
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const AUJ = () => ymd(new Date());
  const decaler = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() + n); return ymd(d); };
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  const norm = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  const cleUnique = () => (window.crypto && crypto.randomUUID ? crypto.randomUUID() : (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2))).replace(/[^a-zA-Z0-9_-]/g, '');
  const JOURS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
  const JOURS_L = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
  const DUREES = [['', 'Toutes les conservations'], ['SSL', 'Courte conservation'], ['MSL', 'Conservation moyenne'], ['LSL', 'Longue conservation']];
  const nombre = v => { const t = String(v == null ? '' : v).trim().replace(',', '.'); return t === '' ? null : (/^\d{1,10}(\.\d{1,4})?$/.test(t) ? +t : NaN); };

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'modele', D: {}, err: {}, lit: {}, msg: null, busy: false,
    m: { date: null, q: '', filtre: 'tous', duree: '', edit: null }, r: { date: null, filtre: 'tous', saisie: null, version: null, revue: null, retour: null } };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  const json = r => r.json().catch(() => ({})).then(j => { if (!r.ok) { const e = new Error(j.error || j.texte || ('erreur ' + r.status)); e.code = r.status; e.corps = j; throw e; } return j; });
  const tfb = () => window.DashTfb ? window.DashTfb.entetes(st.shop, st.api) : Promise.resolve({});
  function vuExpire(d) { if (d && d.magasinExpire && window.DashTfb) { window.DashTfb.oublier(st.shop); } return d; }
  const get = (p, prm) => tfb().then(h => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(json).then(vuExpire);
  const post = (action, corps) => tfb().then(h => fetch(st.api + '/dashboard/production/' + action, { method: 'POST', credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h),
    body: JSON.stringify(Object.assign({ shop: st.shop }, corps || {})) })).then(json).then(vuExpire);
  function lire(cle, chemin, prm, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    return get(chemin, prm).then(d => { st.D[cle] = d; return d; })
      .catch(e => { st.err[cle] = e.message; delete st.D[cle]; })
      .finally(() => { delete st.lit[cle]; rendre(); });
  }
  const cleM = () => 'modele|' + st.m.date, cleR = () => 'retours|' + st.r.date;
  const R = {
    modele: f => lire(cleM(), '/dashboard/production/modele', { date: st.m.date }, f),
    stats: (id, f) => lire('stats|' + st.m.date + '|' + id, '/dashboard/production/suggestions', { date: st.m.date, ids: id }, f),
    retours: f => lire(cleR(), '/dashboard/production/retours', { date: st.r.date }, f),
  };
  function charger(force) { return st.onglet === 'retours' ? R.retours(force) : R.modele(force); }
  function ecrire(action, corps, texte, apres) {
    st.busy = true; st.msg = null; rendre();
    return post(action, corps).then(d => { st.msg = { texte: typeof texte === 'function' ? texte(d) : texte }; if (apres) { apres(d); } })
      .catch(e => { st.msg = { err: e.message, corps: e.corps || null }; if (e.corps && e.corps.relire) { st.r.revue = null; delete st.D[cleR()]; delete st.D[cleM()]; charger(true); } })
      .finally(() => { st.busy = false; rendre(); });
  }
  const doc = prm => window.DashDoc.ouvrir({ url: st.api + '/dashboard/production/document?' + new URLSearchParams(Object.assign({ shop: st.shop, type: 'liste' }, prm)).toString(), entetes: tfb,
    titre: 'Liste de production', original: true, err: m => { st.msg = { err: m }; rendre(); } });

  /* ── Les morceaux de page ───────────────────────────────────────────────────────────────────────────────────── */
  const carte = h => `<section class="card table-card cai-carte"><div class="table-scroll">${h}</div></section>`;
  const resume = h => `<p class="cai-res">${h}</p>`;
  const attente = t => `<div class="cai-vide card">${esc(t)}</div>`;
  const seg = (act, L, on) => `<div class="seg cai-seg" role="group">${L.map(([k, l]) => `<button type="button" class="${String(k) === String(on) ? 'is-on' : ''}" data-act="${act}" data-v="${esc(k)}">${l}</button>`).join('')}</div>`;
  const magasinConnecte = () => !!(window.DashTfb && window.DashTfb.etat && window.DashTfb.etat(st.shop).connecte);
  const sansMagasin = quoi => magasinConnecte() ? '' : `<p class="cai-aide cai-att">Pour ${quoi}, connectez le compte TF Buddy du magasin : TF Buddy l’inscrit au nom de la personne connectée. <button type="button" class="linklike" data-act="tfb-connecter">se connecter</button></p>`;
  function message() {
    const m = st.msg;
    if (!m) { return ''; }
    return `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}">${esc(m.err || m.texte)}${m.corps && m.corps.refus && window.DashTfb ? ' <button type="button" class="linklike" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>' : ''}</div>`;
  }
  function refus(D, err, quoi) {
    const texte = err || (D && (D.texte || D.motif)) || ('TF Buddy ne donne pas ' + quoi + '.');
    const connecter = window.DashTfb && !magasinConnecte() ? `<button type="button" class="btn btn--primary" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>` : '';
    return `<section class="card cai-refus"><p>${esc(texte)}</p><div class="cai-acts">${connecter}<button type="button" class="btn" data-act="relire">Relire</button></div>
      <p class="cai-aide">Le modèle de la semaine et le rapprochement ne s’ouvrent qu’au compte TF Buddy du magasin (téléphone, PIN, code SMS), comme la Caisse et les Produits.</p></section>`;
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
  const M_FILTRES = [['tous', 'Tous', 'n'], ['aCompleter', 'À compléter', 'aCompleter'], ['obligatoires', 'Obligatoires', 'obligatoires'], ['saison', 'Saisonniers', 'saison']];
  const mGarde = (p, f) => f === 'aCompleter' ? p.aCompleter : f === 'obligatoires' ? p.obligatoire : f === 'saison' ? p.saison : true;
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
    const filtres = `<div class="pdt-filtres">${seg('mfiltre', M_FILTRES.filter(([k, , c]) => k === 'tous' || k === st.m.filtre || S[c] > 0).map(([k, l, c]) => [k, l + ' ' + S[c]]), st.m.filtre)}
      <select class="input cai-sel" data-champ="mduree" aria-label="Conservation">${DUREES.map(([k, l]) => `<option value="${k}"${k === st.m.duree ? ' selected' : ''}>${l}</option>`).join('')}</select>
      <span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="liste-pdf">Liste de production</button></div>`;
    const q = norm(st.m.q);
    const V = D.produits.filter(p => mGarde(p, st.m.filtre) && (!st.m.duree || p.duree === st.m.duree) && (!q || norm(p.nom).includes(q) || norm(p.categorie).includes(q)));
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
      <div class="cai-fin cai-sous"><span class="cai-aide">La moyenne des mêmes jours sur six semaines (jours vus / attendus) ; un jour d’événement se compare à sa date de référence.${p.obligatoire ? ' Produit obligatoire : au moins 1 pièce chaque jour.' : ''}</span>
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
    if (p.obligatoire && J.some(v => v == null || v < 1)) { st.msg = { err: 'Produit obligatoire : au moins 1 pièce chaque jour.' }; rendre(); return; }
    const ex = {};
    for (const ev of D.evenements) {
      const v = nombre(e.ex[ev.date]);
      if (Number.isNaN(v) || (v != null && !Number.isInteger(v))) { st.msg = { err: ev.nom + ' : un nombre entier de pièces, ou vide pour garder la quantité du jour.' }; rendre(); return; }
      if (v != null || (p.exceptions && p.exceptions[ev.date] != null)) { ex[ev.date] = v; }
    }
    ecrire('modele', { date: st.m.date, id: p.id, revision: e.revision, jours: J, exceptions: ex }, d => `Modèle de ${d.nom} enregistré dans TF Buddy.`, d => {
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
    if (!D) { return barre(nav) + vide; }
    saisieDe(D);
    const S = D.resume, ed = D.peutValider && magasinConnecte();
    const etat = D.statut === 'approved' ? 'cai-ok' : D.statut === 'disabled' ? 'cai-faible' : 'cai-att';
    const res = resume(`Rapprochement du ${fDA(D.date)} : <b class="${etat}">${esc(D.statutTexte)}</b>${D.validation ? ` le ${esc(D.validation.le || '—')}${D.validation.par ? ' par ' + esc(D.validation.par) : ''}` : ''}
      · ${S.n} ${pl(S.n, 'produit', 'produits')}${S.ecarts ? ` · <span class="cai-ko">${S.ecarts} ${pl(S.ecarts, 'écart', 'écarts')}</span>` : ''}${S.manques ? ` · <span class="cai-att">${S.manques} sans donnée complète</span>` : ''}${S.recompter ? ` · <span class="cai-ko">${S.recompter} à recompter</span>` : ''}.`);
    const alertes = D.alertes.length ? `<div class="cai-msg cai-att">${D.alertes.map(esc).join(' · ')}</div>` : '';
    if (!D.pilote) { return barre(nav) + res + `<section class="card cai-refus"><p>Le rapprochement du jour n’est pas ouvert à ce magasin dans TF Buddy : il s’ouvre au réseau.</p></section>` + ventesHtml(D); }
    const filtres = `<div class="pdt-filtres">${seg('rfiltre', R_FILTRES.filter(([k, , c]) => k === 'tous' || k === st.r.filtre || S[c] > 0).map(([k, l, c]) => [k, l + ' ' + S[c]]), st.r.filtre)}</div>`;
    const V = D.lignes.filter(l => st.r.filtre === 'tous' || l.etat === st.r.filtre);
    const lignes = V.map(l => {
      const s = st.r.saisie[l.id] || { q: '', recompte: false, raison: '' };
      const [t, aj] = cible(l, s);
      const confirme = ed ? `<input class="input ptf-q${nombre(s.q) == null || Number.isNaN(nombre(s.q)) ? ' ptf-vide' : ''}" id="ptf-c-${l.id}" data-ligne="${l.id}" inputmode="decimal" value="${esc(s.q)}" aria-label="Confirmé · ${esc(l.nom)}">` : fQ(nombre(s.q));
      const ecart = l.ecart == null ? '<span class="cai-faible">—</span>' : `<span class="${Math.abs(l.ecart) > 0.00005 ? 'cai-ko' : 'cai-faible'}">${fS(l.ecart)}</span>`;
      const note = [l.recompter ? '<span class="cai-ko">à recompter maintenant</span>' : '', ...l.alertes.map(a => `<span class="cai-att">${esc(a)}</span>`)].filter(Boolean).join(' · ');
      const recompte = ed && (l.peutRecompter || l.recompter) ? `<label class="cai-case"><input type="checkbox" data-champ="recompte" data-ligne="${l.id}"${s.recompte ? ' checked' : ''}> recompté maintenant</label>` : '';
      const raison = ed && (s.recompte || (l.ecart != null && Math.abs(l.ecart) > 0.00005) || s.raison) ? `<input class="input ptf-raison" id="ptf-r-${l.id}" data-ligne="${l.id}" maxlength="500" value="${esc(s.raison)}" placeholder="${s.recompte ? 'raison (obligatoire)' : 'raison (facultative)'}" aria-label="Raison · ${esc(l.nom)}">` : (l.raisonAvant && !ed ? `<span class="cai-faible">${esc(l.raisonAvant)}</span>` : '');
      return `<tr><td>${esc(l.nom)}${note ? `<span class="sub">${note}</span>` : ''}</td><td class="num">${fQ(l.ouverture)}</td><td class="num">${fQ(l.production)}</td>
        <td class="num">${fQ(l.vendus)}${l.rembourses || l.retournes ? `<span class="sub">${l.rembourses ? `remb. ${fQ(l.rembourses)}` : ''}${l.rembourses && l.retournes ? ' · ' : ''}${l.retournes ? `repris ${fQ(l.retournes)}` : ''}</span>` : ''}</td>
        <td class="num">${fQ(l.attendu)}</td><td class="num">${l.compte == null ? '<span class="cai-att">—</span>' : fQ(l.compte)}${l.compteA ? `<span class="sub">${esc(l.compteA)}</span>` : ''}</td><td class="num">${ecart}</td>
        <td class="num">${confirme}</td><td class="num">${t == null ? '—' : fQ(t)}${aj ? `<span class="sub ${aj < 0 ? 'cai-ko' : ''}">${fS(aj)}</span>` : ''}</td><td>${recompte}${raison}</td></tr>`;
    }).join('') || `<tr><td colspan="10" class="cai-plus">${D.lignes.length ? 'Aucun produit ne correspond.' : 'Aucun article à rapprocher ce jour.'}</td></tr>`;
    const table = carte(`<table class="ptf-t ptf-rap"><thead><tr><th>Produit</th><th class="num">Ouverture</th><th class="num">Production</th><th class="num">Vendus</th><th class="num">Attendu</th><th class="num">Compté</th><th class="num">Écart</th><th class="num">Confirmé</th><th class="num">Stock après</th><th>Recomptage, raison</th></tr></thead><tbody>${lignes}</tbody></table>`);
    const pied = ed && D.lignes.length ? (st.r.revue ? revueHtml(D) : `<div class="cai-fin"><span class="cai-aide">Le confirmé de chaque produit devient son stock du soir ; le stock d’après tient compte des ventes enregistrées après le comptage.</span><span class="cai-btns"><button type="button" class="btn btn--primary" data-act="r-revoir">${D.statut === 'approved' ? 'Valider à nouveau…' : 'Valider le rapprochement…'}</button></span></div>`)
      : (!D.peutValider && D.lignes.length ? '<p class="cai-aide">TF Buddy ne laisse pas valider ce jour (droit du compte, ou journée pas encore close).</p>' : '');
    return barre(nav, `<button type="button" class="btn btn--sm btn--ghost" data-act="relire">Relire</button>`) + res + alertes + filtres + table + pied + sansMagasin('valider le rapprochement ou reprendre un retour') + ventesHtml(D);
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
      if (err) { st.r.filtre = 'tous'; st.msg = { err: l.nom + ' : ' + err + '.' }; rendre(); const i = st.el.querySelector('#ptf-c-' + l.id); if (i) { i.focus(); } return; }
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
    const lignes = D.ventes.map(v => {
      const o = r && r.vente === v.id;
      return `<tr class="${o ? 'cai-ouv' : ''}"><td>${esc(v.heure || '—')}</td><td>${esc(v.nom)}</td><td class="num">${fQ(v.vendu)}</td><td class="num">${v.repris ? fQ(v.repris) : '<span class="cai-faible">0</span>'}</td><td class="num">${fQ(v.reste)}</td>
        <td class="cai-act">${ed ? `<button type="button" class="linklike" data-act="ret" data-v="${esc(v.id)}">${o ? 'fermer' : 'reprendre'}</button>` : ''}</td></tr>` + (o ? `<tr class="cai-det"><td colspan="6">${retourForm(v)}</td></tr>` : '');
    }).join('') || `<tr><td colspan="6" class="cai-plus">Aucune vente du ${fDA(D.date)} à reprendre.</td></tr>`;
    return `<h3 class="ptf-h">Ventes à reprendre</h3><p class="cai-aide">Un client rapporte un produit vendu ce jour : il revient en stock s’il est revendable, sinon il est jeté. Le remboursement se fait en caisse.${D.ventesSuite ? ' Les cent premières ventes seulement.' : ''}</p>`
      + carte(`<table><thead><tr><th>Heure</th><th>Produit</th><th class="num">Vendu</th><th class="num">Déjà repris</th><th class="num">Reste</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`);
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
    const D = st.D[cleR()], r = st.r.retour, v = D && r && (D.ventes || []).find(x => x.id === r.vente);
    if (!v || st.busy) { return; }
    const q = nombre(r.q);
    if (q == null || Number.isNaN(q) || q <= 0) { st.msg = { err: 'La quantité reprise : au-dessus de 0, au plus quatre décimales.' }; rendre(); return; }
    if (q > v.reste + 0.00005) { st.msg = { err: 'Au plus ' + fQ(v.reste) + ' : le reste de cette vente.' }; rendre(); return; }
    if (!String(r.raison).trim()) { st.msg = { err: 'Dites pourquoi la vente revient.' }; rendre(); return; }
    ecrire('retour', { date: D.date, vente: v.id, quantite: String(r.q).replace(',', '.'), sort: r.sort, raison: String(r.raison).trim(), cle: r.cle },
      d => `Retour de ${fQ(d.quantite)} × ${d.nom} enregistré : ${d.sort === 'revendable' ? 'remis en stock' + (d.stock != null ? ' (stock ' + fQ(d.stock) + ')' : '') : 'jeté'}.`,
      () => { st.r.retour = null; st.r.saisie = null; st.r.version = null; delete st.D[cleR()]; R.retours(true); });
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  function rendre() {
    if (!st.el) { return; }
    const actif = document.activeElement, id = actif && st.el.contains(actif) ? actif.id : null, pos = id && actif.selectionStart != null ? [actif.selectionStart, actif.selectionEnd] : null;
    const corps = st.onglet === 'retours' ? pageRetours() : pageModele();
    st.el.innerHTML = `<div class="cai pdt ptf">${Object.keys(st.lit).length ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>`;
    if (id) { const n = st.el.querySelector('#' + CSS.escape(id)); if (n) { n.focus(); if (pos && n.setSelectionRange) { try { n.setSelectionRange(pos[0], pos[1]); } catch (e) { /* champ sans sélection */ } } } }
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id != null ? +a.dataset.id : null, v = a.dataset.v;
    if (a.tagName === 'LABEL' || a.tagName === 'INPUT') { return; }
    ev.preventDefault();
    switch (act) {
      case 'relire': st.D = {}; st.err = {}; st.r.saisie = null; st.r.version = null; st.r.revue = null; rendre(); charger(true); break;
      case 'tfb-connecter': if (window.DashTfb) { window.DashTfb.ouvrir(st.shop, st.api, () => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); } break;
      // Le modèle.
      case 'msem': st.m.date = +v === 0 ? AUJ() : decaler(st.m.date, +v); st.m.edit = null; st.msg = null; rendre(); R.modele(); break;
      case 'mfiltre': st.m.filtre = v; rendre(); break;
      case 'm-edit': editerModele(id); break;
      case 'm-annuler': st.m.edit = null; rendre(); break;
      case 'm-ok': enregistrerModele(); break;
      case 'm-proposer': proposer(); break;
      case 'liste-pdf': { const D = st.D[cleM()]; doc({ date: st.m.date, durees: st.m.duree || 'SSL,MSL,LSL', obligatoire: st.m.filtre === 'obligatoires' ? 'mandatory' : 'all' }); break; }
      // Les retours.
      case 'rjour': st.r.date = +v === 0 ? AUJ() : decaler(st.r.date, +v); if (st.r.date > AUJ()) { st.r.date = AUJ(); } st.r.saisie = null; st.r.version = null; st.r.revue = null; st.r.retour = null; st.msg = null; rendre(); R.retours(); break;
      case 'rfiltre': st.r.filtre = v; rendre(); break;
      case 'r-revoir': revoir(); break;
      case 'r-revue-annuler': st.r.revue = null; rendre(); break;
      case 'r-valider': valider(); break;
      case 'ret': st.r.retour = st.r.retour && st.r.retour.vente === v ? null : { vente: v, q: '1', sort: null, raison: '', cle: cleUnique() }; st.msg = null; rendre(); break;
      case 'ret-sort': if (st.r.retour) { st.r.retour.sort = v; rendre(); } break;
      case 'ret-ok': enregistrerRetour(); break;
    }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ, change = ev.type === 'change', val = t.value;
    if (change && t.id && /^ptf-/.test(t.id)) { return; }
    if (t.id === 'ptf-mq') { st.m.q = val; rendre(); return; }
    if (/^ptf-j\d$/.test(t.id) && st.m.edit) { const i = +t.id.slice(5); const avant = nombre(st.m.edit.jours[i]) == null; st.m.edit.jours[i] = val; if (avant !== (nombre(val) == null)) { rendre(); } return; }
    if (t.dataset.ev && st.m.edit) { st.m.edit.ex[t.dataset.ev] = val; return; }
    if (/^ptf-c-\d+$/.test(t.id) && st.r.saisie) { const s = st.r.saisie[t.dataset.ligne]; if (s) { s.q = val; st.r.revue = null; rendre(); } return; }
    if (/^ptf-r-\d+$/.test(t.id) && st.r.saisie) { const s = st.r.saisie[t.dataset.ligne]; if (s) { s.raison = val; st.r.revue = null; } return; }
    if (t.id === 'ptf-rq' && st.r.retour) { st.r.retour.q = val; return; }
    if (t.id === 'ptf-rr' && st.r.retour) { st.r.retour.raison = val; return; }
    if (!c) { return; }
    switch (c) {
      case 'mduree': st.m.duree = val; rendre(); break;
      case 'recompte': { const s = st.r.saisie && st.r.saisie[t.dataset.ligne]; if (s) { s.recompte = t.checked; st.r.revue = null; rendre(); } break; }
      case 'rdate': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val) && val <= AUJ()) { st.r.date = val; st.r.saisie = null; st.r.version = null; st.r.revue = null; st.r.retour = null; rendre(); R.retours(); } break;
    }
  }
  function touche(ev) {
    if (ev.key === 'Enter' && /^ptf-(j\d|e-)/.test(ev.target.id)) { ev.preventDefault(); enregistrerModele(); }
    if (ev.key === 'Enter' && /^ptf-r[qr]$/.test(ev.target.id)) { ev.preventDefault(); enregistrerRetour(); }
    if (ev.key === 'Escape' && (st.m.edit || st.r.retour || st.r.revue)) { st.m.edit = null; st.r.retour = null; st.r.revue = null; rendre(); }
  }

  window.DashProdTfb = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api;
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null,
          m: { date: AUJ(), q: '', filtre: 'tous', duree: '', edit: null }, r: { date: AUJ(), filtre: 'tous', saisie: null, version: null, revue: null, retour: null } });
        st.el = document.createElement('div'); st.el.className = 'pdt-module ptf-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie); st.el.addEventListener('keydown', touche);
      }
      if (o.date && /^\d{4}-\d{2}-\d{2}$/.test(o.date) && o.date !== st.dateVue) { st.dateVue = o.date; st.m.date = o.date; st.r.date = o.date > AUJ() ? AUJ() : o.date; }
      const onglet = o.onglet === 'retours' ? 'retours' : 'modele';
      if (onglet !== st.onglet) { st.msg = null; st.m.edit = null; st.r.retour = null; st.r.revue = null; }
      st.onglet = onglet;
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; st.r.saisie = null; st.r.version = null; st.r.revue = null; rendre(); charger(true); } },
    onglets: () => [['modele', 'Modèle de la semaine'], ['retours', 'Retours']],
  };
})();
