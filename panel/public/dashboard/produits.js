/* Dashboard magasin › Vendre › Produits, les onglets repris de TF Buddy (03/12/2026, module 4 du transfert ; Sam :
 * « fais tout »). Développement reste la page du dashboard (dashboard.js, rendProduits) ; ce module rend les cinq autres :
 *   - TARIFS : le prix de chaque produit et de chaque portion, à changer sur place (un aperçu d'abord : l'arrondi aux 5
 *     centimes, le maximum du réseau, la même phrase que « Adapter mon prix de vente » de la fiche produit — un seul
 *     écrivain du prix, pxpEcrire, audit des doublons du 03/12/2026, doublon 4) ; le coût, le coefficient face à celui
 *     de la catégorie (vert au-dessus, ocre à 70 % au moins, bordeaux en dessous), le prix conseillé, la marge, l'état en
 *     caisse ; le coût élément par élément ; la liste des prix en PDF ;
 *   - EN CAISSE : ce que la caisse peut vendre aujourd'hui, et pour les autres, pourquoi (prix, période, stock…), qui peut
 *     le régler (le magasin ou le réseau) ;
 *   - PÉRIODES : les gammes du réseau (toute l'année, chaque année du … au …), celles en cours, combien de produits du
 *     magasin chacune ouvre, leur PDF ;
 *   - STOCK : le stock des produits finis, le comptage (le nombre compté, confirmé), les mouvements et leur export ;
 *   - PERTES : ce qui a été jeté sur une période, par catégorie, et pourquoi ; les deux PDF de TF Buddy.
 * Tout se lit et s'écrit dans TF Buddy (panel/src/produits_tfb.php : GET /dashboard/produits/…, POST
 * /dashboard/produits/{prix|portion|stock}) ; les écritures avec le compte du magasin connecté (tfb-magasin.js). Mise en
 * page de la Caisse (caisse.css, .cai-*), plus produits.css (.pdt-*). Sobre : la couleur du texte dit l'état.
 *
 * `window.DashProduits.racine(shop, {apiBase, onglet, onOnglet, intention})` rend l'élément du module, gardé d'un rendu
 * à l'autre ; l'onglet « Développement » rend la main au dashboard par onOnglet('developpement') ; `relire()` relit.
 */
(function () {
  'use strict';
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, ' ');
  const fE = n => n == null ? '—' : nf(n, 2) + ' €';
  const fQ = n => n == null ? '—' : nf(n, Number.isInteger(+n) ? 0 : 2);
  const fP = n => n == null ? '—' : nf(n, 1) + ' %';
  const fD = s => s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) : '—';
  const fMd = s => s ? String(s).slice(3, 5) + '/' + String(s).slice(0, 2) : '—';
  const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const AUJ = () => ymd(new Date());
  const pl = (n, un, plusieurs) => n > 1 ? plusieurs : un;
  const norm = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  const SVG = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICO_X = 'M18 6L6 18M6 6l12 12';
  const ONGLETS = [['developpement', 'Développement'], ['tarifs', 'Tarifs'], ['caisse', 'En caisse'], ['periodes', 'Périodes'], ['stock', 'Stock'], ['pertes', 'Pertes']];
  const MIENS = ONGLETS.slice(1).map(x => x[0]);
  const LANGUES = [['fr', 'FR'], ['nl', 'NL'], ['en', 'EN']];
  const cleUnique = () => (window.crypto && crypto.randomUUID ? crypto.randomUUID() : (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2))).replace(/[^a-zA-Z0-9_-]/g, '');
  const premierDuMois = j => j.slice(0, 8) + '01';
  const moisAvant = j => { const d = new Date(j.slice(0, 7) + '-15T12:00:00'); d.setMonth(d.getMonth() - 1); const a = ymd(d).slice(0, 7); const f = new Date(+a.slice(0, 4), +a.slice(5, 7), 0); return [a + '-01', ymd(f)]; };
  const joursAvant = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() - n); return ymd(d); };

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'tarifs', onOnglet: null, D: {}, err: {}, lit: {}, msg: null, busy: false, mo: null, lang: 'fr',
    t: { q: '', cat: '', filtre: 'tous', edit: null }, c: { q: '', filtre: 'non', ouvert: null }, p: { filtre: 'encours' },
    s: { vue: 'stock', q: '', filtre: 'tous', edit: null, du: null, au: null, sens: 'all', type: '' }, w: { du: null, au: null, filtre: 'tous' } };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  const json = r => r.json().catch(() => ({})).then(j => { if (!r.ok) { const e = new Error(j.error || j.texte || ('erreur ' + r.status)); e.code = r.status; e.corps = j; throw e; } return j; });
  const tfb = () => window.DashTfb ? window.DashTfb.entetes(st.shop, st.api) : Promise.resolve({});
  function vuExpire(d) { if (d && d.magasinExpire && window.DashTfb) { window.DashTfb.oublier(st.shop); } return d; }
  const get = (p, prm) => tfb().then(h => fetch(st.api + p + '?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm || {})).toString(), { headers: Object.assign({ Accept: 'application/json' }, h), credentials: 'same-origin' })).then(json).then(vuExpire);
  const post = (action, corps) => tfb().then(h => fetch(st.api + '/dashboard/produits/' + action, { method: 'POST', credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h),
    body: JSON.stringify(Object.assign({ shop: st.shop }, corps || {})) })).then(json).then(vuExpire);
  function lire(cle, chemin, prm, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    return get(chemin, prm).then(d => { st.D[cle] = d; return d; })
      .catch(e => { st.err[cle] = e.message; delete st.D[cle]; })
      .finally(() => { delete st.lit[cle]; rendre(); });
  }
  const R = {
    tarifs: f => lire('tarifs', '/dashboard/produits/tarifs', null, f),
    cout: (id, f) => lire('cout|' + id, '/dashboard/produits/cout', { id }, f),
    caisse: f => lire('caisse', '/dashboard/produits/caisse', null, f),
    detail: (id, f) => lire('dg|' + id, '/dashboard/produits/caisse-detail', { id }, f),
    periodes: f => lire('periodes', '/dashboard/produits/periodes', null, f),
    stock: f => lire('stock', '/dashboard/produits/stock', null, f),
    mouvements: f => lire('mv|' + st.s.du + '|' + st.s.au + '|' + st.s.sens + '|' + st.s.type, '/dashboard/produits/mouvements', { du: st.s.du, au: st.s.au, sens: st.s.sens, type: st.s.type }, f),
    pertes: f => lire('pertes|' + st.w.du + '|' + st.w.au, '/dashboard/produits/pertes', { du: st.w.du, au: st.w.au }, f),
  };
  function charger(force) {
    const o = st.onglet;
    if (o === 'tarifs') { return R.tarifs(force); }
    if (o === 'caisse') { return Promise.all([R.caisse(force), st.c.ouvert ? R.detail(st.c.ouvert, force) : null]); }
    if (o === 'periodes') { return R.periodes(force); }
    if (o === 'stock') { return st.s.vue === 'mouvements' ? R.mouvements(force) : R.stock(force); }
    if (o === 'pertes') { return R.pertes(force); }
    return Promise.resolve();
  }
  function ecrire(action, corps, texte, apres) {
    st.busy = true; st.msg = null; rendre();
    return post(action, corps).then(d => { st.msg = { texte: typeof texte === 'function' ? texte(d) : texte }; if (apres) { apres(d); } })
      .catch(e => { st.msg = { err: e.message, corps: e.corps || null }; if (e.corps && e.corps.relire) { st.D = {}; charger(true); } })
      .finally(() => { st.busy = false; rendre(); });
  }
  // Les documents s'ouvrent dans l'aperçu commun (doc.js) : composés au gabarit des documents, l'original TF Buddy à côté ;
  // les mouvements de stock se téléchargent en CSV.
  const doc = prm => window.DashDoc.ouvrir({ url: st.api + '/dashboard/produits/document?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm)).toString(), entetes: tfb,
    titre: { tarifs: 'Liste des prix', periode: 'Période de vente', mouvements: 'Mouvements de stock', pertes: 'Pertes', 'pertes-detail': 'Pertes, le détail' }[prm.type] || 'Document',
    original: true, err: m => { st.msg = { err: m }; rendre(); } });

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
    const connecter = ((D && D.refus) || err) && window.DashTfb ? `<button type="button" class="btn btn--primary" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>` : '';
    return `<section class="card cai-refus"><p>${esc(texte)}</p><div class="cai-acts">${connecter}<button type="button" class="btn" data-act="relire">Relire</button></div>
      <p class="cai-aide">En caisse et le stock ne s’ouvrent qu’au compte TF Buddy du magasin (téléphone, PIN, code SMS), comme la Caisse et Achats.</p></section>`;
  }
  function pret(cle, quoi) {
    const D = st.D[cle];
    if (!D && !st.err[cle]) { return [null, attente('Lecture ' + quoi + ' dans TF Buddy…')]; }
    if (!D || !D.ok) { return [null, refus(D, st.err[cle], quoi)]; }
    return [D, null];
  }
  function tete(outils) {
    return `<div class="cai-tete"><nav class="page-tabs cai-tabs" aria-label="Produits">${ONGLETS.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === st.onglet ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}</button>`).join('')}</nav>${outils ? `<div class="cai-outils">${outils}</div>` : ''}</div>`;
  }
  const recherche = (id, v, ph) => `<input class="input cai-q" type="search" id="${id}" placeholder="${esc(ph)}" value="${esc(v)}" aria-label="${esc(ph)}">`;
  const langues = () => `<span class="pdt-lang" role="group" aria-label="Langue du PDF">${LANGUES.map(([k, l]) => `<button type="button" class="linklike${k === st.lang ? ' pdt-on' : ''}" data-act="lang" data-v="${k}">${l}</button>`).join(' ')}</span>`;
  const coefTxt = (k, e, cible) => k == null ? '<span class="cai-faible">—</span>' : `<span class="${e === 'ok' ? 'cai-ok' : e === 'att' ? 'cai-att' : 'cai-ko'}" title="coefficient de la catégorie : ${nf(cible, 2)}">${nf(k, 2)}</span>`;
  const margeTxt = m => m == null ? '<span class="cai-faible">—</span>' : `<span class="${m < 0 ? 'cai-ko' : ''}">${fP(m)}</span>`;

  /* ── Tarifs ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  const T_FILTRES = [['tous', 'Tous', 'n'], ['horsMax', 'Au-dessus du maximum', 'horsMax'], ['sansPrix', 'Sans prix', 'sansPrix'], ['sousCoef', 'Sous le coefficient', 'sousCoef'], ['margeNegative', 'Marge négative', 'margeNegative'], ['coutManquant', 'Coût à compléter', 'coutManquant'], ['pasEnCaisse', 'Pas en caisse', 'pasEnCaisse']];
  const tGarde = (p, f) => f === 'horsMax' ? p.horsMax != null || p.portions.some(o => o.horsMax != null) : f === 'sansPrix' ? !(p.prix > 0) && !p.portions.length : f === 'sousCoef' ? p.coefEtat === 'ko' : f === 'margeNegative' ? p.marge != null && p.marge < 0
    : f === 'coutManquant' ? p.coutEtat !== 'complet' : f === 'pasEnCaisse' ? p.caisse === false : true;
  function prixCase(type, id, produit, prix, max, hors) {
    const e = st.t.edit;
    if (e && e.type === type && e.id === id) {
      return `<span class="pdt-edit"><input class="input pdt-prix" id="pdt-prix" inputmode="decimal" value="${esc(e.val)}" aria-label="Nouveau prix TTC"${max ? ` title="maximum du réseau : ${fE(max)}"` : ''}><button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="prix-ok"${st.busy ? ' disabled' : ''}>OK</button><button type="button" class="linklike" data-act="prix-annuler">annuler</button></span>`;
    }
    // Un prix que TF Buddy porte au-dessus du maximum du réseau : en bordeaux, la phrase du serveur au survol (pxpHorsMaxTexte).
    return `<button type="button" class="linklike pdt-px${prix > 0 && !hors ? '' : ' cai-ko'}" data-act="prix" data-type="${type}" data-id="${id}" data-p="${produit}" title="${esc(hors || 'changer le prix')}">${prix > 0 ? fE(prix) : 'sans prix'}</button>`;
  }
  /** L'aperçu d'un prix tapé (POST …/prix, apercu) : la phrase du serveur, la même que dans la fiche produit ; « Confirmer
   *  ce prix » seulement s'il s'écrit (dans les règles, compte du magasin connecté). */
  function apercuLigne(type, id) {
    const e = st.t.edit;
    if (!e || e.type !== type || e.id !== id || !e.apercu) { return ''; }
    const A = e.apercu, pret = A.ok && A.magasin;
    return `<tr class="pdt-apercu-l"><td colspan="9"><div class="pdt-apercu"><span class="${A.ok ? '' : 'cai-ko'}">${esc(A.texte || A.erreur || A.error || '')}${A.ok && !A.magasin ? ` <span class="cai-att">${esc(A.compte || '')}</span>` : ''}</span>
      <span class="cai-btns">${pret ? `<button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="prix-confirmer"${st.busy ? ' disabled' : ''}>Confirmer ce prix</button>` : ''}${A.ok && !A.magasin && window.DashTfb ? '<button type="button" class="btn btn--sm" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>' : ''}<button type="button" class="btn btn--sm btn--ghost" data-act="prix-annuler">Annuler</button></span></div></td></tr>`;
  }
  function pageTarifs() {
    const [D, vide] = pret('tarifs', 'les tarifs');
    const outils = recherche('pdt-tq', st.t.q, 'Produit ou catégorie');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume, L = D.produits;
    const cats = [...new Set(L.map(p => p.categorie))];
    const outils2 = `<select class="input cai-sel" data-champ="tcat" aria-label="Catégorie"><option value="">Toutes les catégories</option>${cats.map(c => `<option${c === st.t.cat ? ' selected' : ''}>${esc(c)}</option>`).join('')}</select>` + outils;
    const res = resume(`<b>${S.n} ${pl(S.n, 'produit', 'produits')}</b> en vente le ${fD(D.date)}${S.sansPrix ? ` · <span class="cai-ko">${S.sansPrix} sans prix</span>` : ''}${S.horsMax ? ` · <span class="cai-ko">${S.horsMax} au-dessus du maximum du réseau</span>` : ''}${S.sousCoef ? ` · <span class="cai-ko">${S.sousCoef} sous le coefficient de leur catégorie</span>` : ''}${S.margeNegative ? ` · <span class="cai-ko">${S.margeNegative} à marge négative</span>` : ''}${S.coutManquant ? ` · <span class="cai-att">${S.coutManquant} au coût à compléter</span>` : ''}. Le prix est TTC ; un clic le change dans TF Buddy, pour toutes les périodes, arrondi aux 5 centimes, après un aperçu.`);
    const filtres = `<div class="pdt-filtres">${seg('tfiltre', T_FILTRES.filter(([k, , c]) => k === 'tous' || k === st.t.filtre || S[c] > 0).map(([k, l, c]) => [k, l + ' ' + S[c]]), st.t.filtre)}<span class="cai-sp"></span>PDF ${langues()}<button type="button" class="btn btn--sm" data-act="tarifs-pdf">Liste des prix</button></div>`;
    const q = norm(st.t.q);
    const V = L.filter(p => tGarde(p, st.t.filtre) && (!st.t.cat || p.categorie === st.t.cat) && (!q || norm(p.nom).includes(q) || norm(p.categorie).includes(q)));
    let h = '', cat = null;
    V.forEach(p => {
      if (p.categorie !== cat) { cat = p.categorie; h += `<tr class="pdt-cat"><td colspan="9">${esc(cat)}<span class="cai-faible"> · coefficient ${nf(p.coefCible, 2)}</span></td></tr>`; }
      const caisse = p.caisse === true ? '<span class="cai-ok">vendable</span>' : p.caisse === false ? `<button type="button" class="linklike cai-ko" data-act="pourquoi" data-id="${p.id}">pas en caisse</button>` : '<span class="cai-faible">—</span>';
      h += `<tr><td>${esc(p.nom)}${p.periodes.length ? `<span class="sub">${esc(p.periodes.join(' · '))}</span>` : ''}</td>
        <td class="num">${p.portions.length && !(p.prix > 0) ? '<span class="cai-faible">par portion</span>' : prixCase('prix', p.id, p.id, p.prix, p.max, p.horsMax)}</td><td class="num cai-faible">${p.max ? fE(p.max) : '—'}</td>
        <td class="num">${p.cout != null ? `<button type="button" class="linklike" data-act="cout" data-id="${p.id}">${fE(p.cout)}</button>${p.coutEtat === 'partiel' ? '<span class="sub cai-att">partiel</span>' : ''}` : '<span class="cai-att">à compléter</span>'}</td>
        <td class="num">${coefTxt(p.coef, p.coefEtat, p.coefCible)}</td><td class="num">${p.conseille != null ? fE(p.conseille) : '—'}</td><td class="num">${margeTxt(p.marge)}</td><td>${caisse}</td><td class="num">${p.tva} %</td></tr>${apercuLigne('prix', p.id)}`;
      p.portions.forEach(o => {
        h += `<tr class="pdt-portion"><td>${esc(o.nom)}${o.pret ? '' : '<span class="sub cai-att">pas prête à la vente</span>'}${!o.aSonPrix ? '<span class="sub cai-att">prix à fixer</span>' : ''}</td><td class="num">${prixCase('portion', o.id, p.id, o.prix, o.max, o.horsMax)}</td><td class="num cai-faible">${o.max ? fE(o.max) : '—'}</td>
          <td class="num">${o.cout != null ? fE(o.cout) : '<span class="cai-faible">—</span>'}</td><td class="num">${coefTxt(o.coef, o.coefEtat, p.coefCible)}</td><td class="num">—</td><td class="num">${margeTxt(o.marge)}</td><td></td><td></td></tr>${apercuLigne('portion', o.id)}`;
      });
    });
    if (!V.length) { h = `<tr><td colspan="9" class="cai-plus">Aucun produit ne correspond.</td></tr>`; }
    return tete(outils2) + res + filtres + carte(`<table class="pdt-t"><thead><tr><th>Produit</th><th class="num">Prix TTC</th><th class="num">Maximum</th><th class="num">Coût</th><th class="num">Coef.</th><th class="num">Conseillé</th><th class="num">Marge</th><th>Caisse</th><th class="num">TVA</th></tr></thead><tbody>${h}</tbody></table>`)
      + `<p class="cai-aide">Coefficient : le prix TTC divisé par le coût TTC, face à celui de la catégorie (vert au-dessus, ocre à 70 % au moins, bordeaux en dessous). Conseillé : le coût × le coefficient de la catégorie. Le maximum est fixé par le réseau.</p>${sansMagasin('changer un prix')}`;
  }

  /* ── En caisse ──────────────────────────────────────────────────────────────────────────────────────────────── */
  function pageCaisse() {
    const outils = recherche('pdt-cq', st.c.q, 'Produit ou catégorie');
    const [D, vide] = pret('caisse', 'ce que la caisse peut vendre');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume, R2 = Object.entries(S.raisons).slice(0, 3);
    const res = resume(`<b>${S.vendables} ${pl(S.vendables, 'produit vendable', 'produits vendables')}</b> sur ${S.n} le ${fD(D.date)}${S.non ? ` · <span class="cai-ko">${S.non} pas en caisse</span>${R2.length ? ` : ${R2.map(([t, n]) => `${esc(manque(t))} (${n})`).join(', ')}` : ''}` : ''}. TF Buddy refait ce contrôle à chaque vente.`);
    const filtres = `<div class="pdt-filtres">${seg('cfiltre', [['non', 'Pas en caisse ' + S.non], ['oui', 'Vendables ' + S.vendables], ['tous', 'Tous ' + S.n]], st.c.filtre)}</div>`;
    const q = norm(st.c.q);
    const V = D.produits.filter(p => (st.c.filtre === 'tous' || (st.c.filtre === 'oui') === p.dispo) && (!q || norm(p.nom).includes(q) || norm(p.categorie).includes(q)));
    const lignes = V.map(p => {
      const o = st.c.ouvert === p.id;
      return `<tr class="${o ? 'cai-ouv' : ''}"><td>${esc(p.nom)}</td><td>${esc(p.categorie)}</td><td>${p.dispo ? '<span class="cai-ok">vendable</span>' : '<span class="cai-ko">pas en caisse</span>'}</td>
        <td>${p.raisons.length ? esc(p.raisons.map(manque).join(' · ')) : '<span class="cai-faible">—</span>'}</td><td class="cai-act"><button type="button" class="linklike" data-act="cdet" data-id="${p.id}">${o ? 'fermer' : 'détail'}</button></td></tr>`
        + (o ? `<tr class="cai-det"><td colspan="5">${detailCaisse(p.id)}</td></tr>` : '');
    }).join('') || `<tr><td colspan="5" class="cai-plus">Aucun produit ne correspond.</td></tr>`;
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>Produit</th><th>Catégorie</th><th>Caisse</th><th>Ce qui manque</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`)
      + `<p class="cai-aide">Ouvrir un produit à la vente se règle au réseau ; le magasin règle le prix (Tarifs) et le stock (Stock).</p>`;
  }
  /** Un contrôle raté, dit par ce qui manque. */
  const manque = t => ({ 'il a un prix': 'pas de prix', 'une de ses périodes de vente couvre aujourd’hui': 'pas de période en cours', 'il en reste en stock': 'plus de stock',
    'son stock a été compté une première fois': 'stock jamais compté', 'le réseau l’ouvre à la vente dans ce magasin': 'pas ouvert à la vente par le réseau', 'le produit est actif au réseau': 'inactif au réseau' }[t] || t);
  function detailCaisse(id) {
    const [D, vide] = pret('dg|' + id, 'les contrôles du produit');
    if (!D) { return vide; }
    const ctl = D.controles.map(c => `<tr><td class="${c.ok ? 'cai-ok' : 'cai-ko'}">${c.ok ? 'oui' : 'non'}</td><td>${esc(c.texte)}</td><td class="cai-faible">${c.qui}</td></tr>`).join('');
    const por = D.portions.map(v => `${esc(v.nom)} ${v.prix != null ? fE(v.prix) : '—'}${v.pret ? '' : ' (pas prête)'}`).join(' · ');
    const per = D.periodes.map(x => `<span class="${x.aujourdhui ? 'cai-ok' : 'cai-faible'}">${esc(x.nom)}</span>`).join(' · ');
    const p = (st.D.caisse && st.D.caisse.produits || []).find(x => x.id === id) || { nom: D.nom };
    return `<table class="cai-mini"><thead><tr><th></th><th>Contrôle</th><th>Qui le règle</th></tr></thead><tbody>${ctl}</tbody></table>
      <div class="cai-fin cai-sous"><span class="cai-aide">Prix : ${por || '—'} · Stock : ${D.stock.compte ? fQ(D.stock.q) : 'jamais compté'} · Périodes : ${per || 'aucune'}</span>
      <span class="cai-btns"><button type="button" class="btn btn--sm btn--ghost" data-act="vers-tarifs" data-q="${esc(p.nom)}">Changer le prix</button><button type="button" class="btn btn--sm btn--ghost" data-act="vers-stock" data-q="${esc(p.nom)}">Compter le stock</button></span></div>`;
  }

  /* ── Périodes ───────────────────────────────────────────────────────────────────────────────────────────────── */
  const quand = p => p.toujours ? 'toute l’année' : p.recurrente ? `chaque année, du ${fMd(p.du)} au ${fMd(p.au)}` : `du ${fD(p.du)}/${String(p.du || '').slice(0, 4)} au ${fD(p.au)}/${String(p.au || '').slice(0, 4)}`;
  function pagePeriodes() {
    const [D, vide] = pret('periodes', 'les périodes de vente');
    if (!D) { return tete('') + vide; }
    const S = D.resume;
    const V = D.periodes.filter(p => st.p.filtre === 'toutes' || p.enCours);
    const res = resume(`<b>${S.enCours} ${pl(S.enCours, 'période en cours', 'périodes en cours')}</b> sur ${S.n}. Une période dit quand un produit se vend : toute l’année, chaque année à la même saison, ou une fois. Elles se règlent au réseau ; un produit se vend tant qu’une de ses périodes est en cours.`);
    const filtres = `<div class="pdt-filtres">${seg('pfiltre', [['encours', 'En cours ' + S.enCours], ['toutes', 'Toutes ' + S.n]], st.p.filtre)}<span class="cai-sp"></span></div>`;
    const lignes = V.map(p => `<tr><td>${esc(p.nom)}${p.description ? `<span class="sub">${esc(p.description)}</span>` : ''}</td><td>${quand(p)}</td>
      <td>${!p.active ? '<span class="cai-faible">inactive</span>' : p.enCours ? '<span class="cai-ok">en cours</span>' : '<span class="cai-faible">pas aujourd’hui</span>'}</td>
      <td class="num">${p.produits == null ? '—' : p.produits}</td><td>${p.webshop ? 'oui' : '<span class="cai-faible">—</span>'}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="periode-pdf" data-id="${p.id}">PDF</button></td></tr>`).join('') || `<tr><td colspan="6" class="cai-plus">Aucune période.</td></tr>`;
    return tete('') + res + filtres + carte(`<table><thead><tr><th>Période</th><th>Quand</th><th>Aujourd’hui</th><th class="num">Produits du magasin</th><th>Webshop</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`);
  }

  /* ── Stock ──────────────────────────────────────────────────────────────────────────────────────────────────── */
  function pageStock() {
    const vue = seg('svue', [['stock', 'Stock'], ['mouvements', 'Mouvements']], st.s.vue);
    if (st.s.vue === 'mouvements') { return pageMouvements(vue); }
    const outils = vue + recherche('pdt-sq', st.s.q, 'Produit');
    const [D, vide] = pret('stock', 'le stock des produits');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume;
    const res = resume(`<b>${S.n} ${pl(S.n, 'produit suivi', 'produits suivis')}</b>${S.jamais ? ` · <span class="cai-att">${S.jamais} jamais ${pl(S.jamais, 'compté', 'comptés')} (pas vendables)</span>` : ''}${S.vides ? ` · <span class="cai-ko">${S.vides} sans stock disponible</span>` : ''}${S.reserves ? ` · ${S.reserves} avec des pièces réservées` : ''}. La production et les ventes le font bouger ; le comptage le remet au nombre compté.`);
    const filtres = `<div class="pdt-filtres">${seg('sfiltre', [['tous', 'Tous ' + S.n], ['jamais', 'Jamais comptés ' + S.jamais], ['vides', 'Sans stock ' + S.vides]].filter(([k]) => k === 'tous' || k === st.s.filtre || (k === 'jamais' ? S.jamais : S.vides) > 0), st.s.filtre)}</div>`;
    const q = norm(st.s.q);
    const V = D.produits.filter(s => s.suivi && (st.s.filtre === 'tous' || (st.s.filtre === 'jamais' ? s.initialise === null : s.initialise !== null && (s.dispo || 0) <= 0)) && (!q || norm(s.nom).includes(q)));
    const lignes = V.map(s => {
      const e = st.s.edit && st.s.edit.id === s.id ? st.s.edit : null;
      const compter = e ? `<span class="pdt-edit pdt-compte"><input class="input pdt-prix" id="pdt-compte" inputmode="numeric" value="${esc(e.val)}" aria-label="Nombre compté">
          <label class="cai-case"><input type="checkbox" data-champ="sconf"${e.conf ? ' checked' : ''}> c’est le nombre compté</label>
          <button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="compte-ok"${e.conf && /^\d{1,8}$/.test(String(e.val).trim()) && !st.busy && magasinConnecte() ? '' : ' disabled'}>Enregistrer</button><button type="button" class="linklike" data-act="compte-annuler">annuler</button></span>`
        : s.piece ? `<button type="button" class="linklike" data-act="compter" data-id="${s.id}">compter</button>` : '<span class="cai-faible">au poids</span>';
      const fait = st.s.fait === s.id;
      return `<tr><td>${esc(s.nom)}${fait ? '<span class="sub cai-ok">compté à l’instant</span>' : ''}</td><td class="num${fait ? ' cai-ok' : ''}">${s.initialise === null ? '<span class="cai-att">jamais compté</span>' : fQ(s.stock)}</td><td class="num">${s.reserve > 0 ? fQ(s.reserve) : '<span class="cai-faible">—</span>'}</td>
        <td class="num ${s.initialise !== null && (s.dispo || 0) <= 0 ? 'cai-ko' : ''}">${s.initialise === null ? '—' : fQ(s.dispo)}</td><td>${s.initialise ? fD(s.initialise) : '<span class="cai-faible">—</span>'}</td><td class="cai-act">${compter}</td></tr>`;
    }).join('') || `<tr><td colspan="6" class="cai-plus">Aucun produit ne correspond.</td></tr>`;
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>Produit</th><th class="num">En stock</th><th class="num">Réservé</th><th class="num">Disponible</th><th>1er comptage</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`)
      + `<p class="cai-aide">Compter : le nombre de pièces sur place, pas un ajout. Si une vente ou une production a fait bouger le stock entre-temps, TF Buddy refuse et la liste se relit.</p>${sansMagasin('compter le stock')}`;
  }
  const MV_TYPES = [['', 'Tous les types'], ['PRODUCTION', 'Production'], ['SALE', 'Ventes'], ['WASTE', 'Pertes'], ['RETURN', 'Retours'], ['ADJUSTMENT', 'Comptages']];
  function pageMouvements(vue) {
    const outils = vue + `<input type="date" class="cai-date" data-champ="sdu" value="${esc(st.s.du)}" max="${AUJ()}" aria-label="Du"><input type="date" class="cai-date" data-champ="sau" value="${esc(st.s.au)}" max="${AUJ()}" aria-label="Au">`;
    const [D, vide] = pret('mv|' + st.s.du + '|' + st.s.au + '|' + st.s.sens + '|' + st.s.type, 'les mouvements de stock');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume;
    const res = resume(`Du ${fD(D.du)} au ${fD(D.au)} : ${S.recus != null ? `<b>${fQ(S.recus)} entrés</b>` : ''}${S.vendus != null ? ` · ${fQ(S.vendus)} vendus` : ''}${S.jetes != null ? ` · <span class="${S.jetes ? 'cai-ko' : ''}">${fQ(S.jetes)} jetés</span>` : ''}${S.comptages != null ? ` · ${S.comptages} ${pl(S.comptages, 'comptage', 'comptages')}` : ''}.`);
    const filtres = `<div class="pdt-filtres">${seg('ssens', [['all', 'Tous'], ['in', 'Entrées'], ['out', 'Sorties']], st.s.sens)}<select class="input cai-sel" data-champ="stype" aria-label="Type">${MV_TYPES.map(([k, l]) => `<option value="${k}"${k === st.s.type ? ' selected' : ''}>${l}</option>`).join('')}</select><span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="mv-csv">Exporter (CSV)</button></div>`;
    const lignes = D.mouvements.map(m => `<tr><td>${fD(m.quand)} ${esc(String(m.quand).slice(11, 16))}</td><td>${esc(m.produit)}</td><td>${esc(m.type)}${m.raison ? `<span class="sub">${esc(m.raison)}</span>` : ''}</td>
      <td class="num ${m.q < 0 ? 'cai-ko' : 'cai-ok'}">${m.q > 0 ? '+' : ''}${fQ(m.q)}</td><td class="num cai-faible">${m.avant != null ? fQ(m.avant) + ' → ' + fQ(m.apres) : '—'}</td><td>${m.qui ? esc(m.qui) : '<span class="cai-faible">—</span>'}</td></tr>`).join('')
      || `<tr><td colspan="6" class="cai-plus">Aucun mouvement sur cette période.</td></tr>`;
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>Quand</th><th>Produit</th><th>Mouvement</th><th class="num">Quantité</th><th class="num">Stock</th><th>Qui</th></tr></thead><tbody>${lignes}</tbody></table>`)
      + (D.suite ? '<p class="cai-aide">La liste continue : resserrez la période pour voir le reste.</p>' : '');
  }

  /* ── Pertes ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  const pctCls = p => p > 5 ? 'cai-ko' : p > 2 ? 'cai-att' : '';
  function pagePertes() {
    const outils = `${seg('wper', [['mois', 'Ce mois'], ['avant', 'Mois dernier'], ['7', '7 jours']], wPer())}<input type="date" class="cai-date" data-champ="wdu" value="${esc(st.w.du)}" max="${AUJ()}" aria-label="Du"><input type="date" class="cai-date" data-champ="wau" value="${esc(st.w.au)}" max="${AUJ()}" aria-label="Au">`;
    const [D, vide] = pret('pertes|' + st.w.du + '|' + st.w.au, 'les pertes');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume;
    if (!D.categories.length) { return tete(outils) + resume(`Aucune perte déclarée du ${fD(D.du)} au ${fD(D.au)}.`); }
    const res = resume(`Du ${fD(D.du)} au ${fD(D.au)} : <b>${fQ(S.jetes)} ${pl(S.jetes, 'produit jeté', 'produits jetés')}</b>, <span class="cai-ko">${fE(S.valeur)} de ventes perdues (HT)</span>${S.pctCa != null ? `, ${nf(S.pctCa, 1)} % du chiffre d’affaires` : ''} · coût des recettes ${fE(S.cout)}${S.raison ? ` · raison la plus fréquente : ${esc(S.raison)}` : ''}.`);
    const filtres = `<div class="pdt-filtres">${seg('wfiltre', [['tous', 'Tous'], ['5', 'Plus de 5 % jetés'], ['2', '2 à 5 %']], st.w.filtre)}<span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="pertes-pdf" data-v="pertes">Synthèse PDF</button><button type="button" class="btn btn--sm" data-act="pertes-pdf" data-v="pertes-detail">Détail PDF</button></div>`;
    const garde = p => st.w.filtre === '5' ? p.pct > 5 : st.w.filtre === '2' ? p.pct > 2 && p.pct <= 5 : true;
    let h = '';
    D.categories.forEach(c => {
      const P = c.produits.filter(garde);
      if (!P.length) { return; }
      h += `<tr class="pdt-cat"><td>${esc(c.nom)}</td><td class="num">${fQ(c.jetes)}</td><td></td><td></td><td class="num">${fE(c.valeur)}</td><td class="num">${fE(c.cout)}</td><td></td></tr>`;
      h += P.map(p => `<tr><td>${esc(p.nom)}</td><td class="num">${fQ(p.jetes)}</td><td class="num">${fQ(p.vendus)}</td><td class="num ${pctCls(p.pct)}">${fP(p.pct)}</td><td class="num">${fE(p.valeur)}</td><td class="num">${p.cout ? fE(p.cout) : '<span class="cai-faible">—</span>'}</td><td>${p.raison ? esc(p.raison) : '—'}</td></tr>`).join('');
    });
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>Produit</th><th class="num">Jetés</th><th class="num">Vendus</th><th class="num">Jetés / vendus</th><th class="num">Ventes perdues HT</th><th class="num">Coût recette</th><th>Raison principale</th></tr></thead><tbody>${h || '<tr><td colspan="7" class="cai-plus">Aucun produit ne correspond.</td></tr>'}</tbody></table>`)
      + '<p class="cai-aide">Une perte se déclare à la production (Production) ou à la caisse ; cette page la lit.</p>';
  }
  function wPer() {
    const a = AUJ(), [md, mf] = moisAvant(a);
    if (st.w.du === premierDuMois(a) && st.w.au === a) { return 'mois'; }
    if (st.w.du === md && st.w.au === mf) { return 'avant'; }
    if (st.w.du === joursAvant(a, 6) && st.w.au === a) { return '7'; }
    return '';
  }

  /* ── La fenêtre du coût ─────────────────────────────────────────────────────────────────────────────────────── */
  function fenCourante() {
    const m = st.mo;
    if (!m || m.type !== 'cout') { return ''; }
    const D = st.D['cout|' + m.id];
    const ligne = e => `<tr><td style="padding-left:${12 + e.niveau * 16}px">${esc(e.nom)}</td><td class="num">${e.q != null ? fQ(e.q) + (e.unite ? ' ' + esc(e.unite) : '') : '—'}</td><td class="num">${e.cout != null ? fE(e.cout) : '—'}</td><td class="${e.prix === 'manquant' ? 'cai-ko' : 'cai-faible'}">${e.prix || ''}</td></tr>`;
    const corps = !D ? '<p class="cai-aide">Lecture du coût dans TF Buddy…</p>' : !D.ok ? `<p class="cai-ko">${esc(D.motif || D.texte || 'TF Buddy ne rend pas ce coût.')}</p>`
      : `<table class="cai-mini"><thead><tr><th>Recette</th><th class="num">Quantité</th><th class="num">Coût TTC</th><th>Prix</th></tr></thead><tbody>${D.recette.map(ligne).join('') || '<tr><td colspan="4">—</td></tr>'}</tbody></table>
        ${D.emballage.length ? `<table class="cai-mini"><thead><tr><th>Emballage</th><th class="num">Quantité</th><th class="num">Coût TTC</th><th>Prix</th></tr></thead><tbody>${D.emballage.map(ligne).join('')}</tbody></table>` : ''}
        <p class="cai-aide">Un prix « manquant » compte à zéro : le coût est alors trop bas. Les tarifs des matières se règlent dans Achats › Matières.</p>`;
    return `<div class="confirm cai-fen" data-act="fermer-fond"><div class="confirm__box card" role="dialog" aria-modal="true" aria-label="Coût"><div class="cai-fen-tete"><h3>Coût · ${esc(m.nom)}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO_X)}</button></div>${corps}
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-act="fermer">Fermer</button></div></div></div>`;
  }

  /* ── Le rendu ───────────────────────────────────────────────────────────────────────────────────────────────── */
  let enRendu = false;
  function rendre() {
    if (!st.el || enRendu) { return; }
    enRendu = true;
    try { rendre1(); } finally { enRendu = false; }
  }
  function rendre1() {
    const actif = document.activeElement, id = actif && st.el.contains(actif) && actif.id ? actif.id : null, pos = id && actif.selectionStart != null ? actif.selectionStart : null;
    const corps = st.onglet === 'caisse' ? pageCaisse() : st.onglet === 'periodes' ? pagePeriodes() : st.onglet === 'stock' ? pageStock() : st.onglet === 'pertes' ? pagePertes() : pageTarifs();
    const lecture = Object.keys(st.lit).length > 0;
    st.el.innerHTML = `<div class="cai pdt">${lecture ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${message()}${corps}</div>${fenCourante()}`;
    const re = id ? st.el.querySelector('#' + id) : null;
    if (re) { re.focus(); if (pos != null && re.setSelectionRange) { try { re.setSelectionRange(pos, pos); } catch (e) { /* champ sans curseur */ } } }
  }
  function allerOnglet(o) {
    if (o === 'developpement') { if (st.onOnglet) { st.onOnglet(o); } return; }
    if (!MIENS.includes(o)) { return; }
    st.onglet = o; st.msg = null; st.mo = null; st.t.edit = null; st.s.edit = null;
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }
  const corpsPrix = e => e.type === 'portion' ? { id: e.id, produit: e.produit, prix: e.val } : { id: e.id, prix: e.val };
  /** Le prix tapé : l'aperçu d'abord (ce qui sera écrit, arrondi, face au maximum), rien n'est écrit. */
  function apercuPrix() {
    const e = st.t.edit; if (!e || st.busy) { return; }
    st.busy = true; st.msg = null; rendre();
    post(e.type === 'portion' ? 'portion' : 'prix', Object.assign(corpsPrix(e), { apercu: 1 }))
      .then(d => { if (st.t.edit === e) { e.apercu = d; } })
      .catch(x => { if (st.t.edit === e) { e.apercu = { ok: false, texte: x.message }; } })
      .finally(() => { st.busy = false; rendre(); });
  }
  /** « Confirmer ce prix » : l'écriture, le message du serveur (le même que dans la fiche produit). */
  function enregistrerPrix() {
    const e = st.t.edit; if (!e || !e.apercu || !e.apercu.ok) { return; }
    ecrire(e.type === 'portion' ? 'portion' : 'prix', corpsPrix(e), d => d.message || `Prix de ${d.nom} : ${fE(d.prix)}.`,
      () => { st.t.edit = null; delete st.D.tarifs; delete st.D.caisse; R.tarifs(true); });
  }
  function enregistrerCompte() {
    const e = st.s.edit, D = st.D.stock; if (!e || !D) { return; }
    const s = D.produits.find(x => x.id === e.id); if (!s) { return; }
    ecrire('stock', { id: s.id, compte: String(e.val).trim(), confirme: 1, cle: e.cle, attendu: s.stock == null ? 0 : s.stock, attenduInit: s.initialise, attenduMouvement: s.mouvement },
      d => `Stock de ${d.nom} : ${fQ(d.stock)} (avant ${d.avant == null ? 'jamais compté' : fQ(d.avant)}).`, () => { st.s.fait = s.id; st.s.edit = null; delete st.D.caisse; R.stock(true); });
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
      case 'relire': st.D = {}; st.err = {}; rendre(); charger(true); break;
      case 'tfb-connecter': if (window.DashTfb) { window.DashTfb.ouvrir(st.shop, st.api, () => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); } break;
      case 'onglet': allerOnglet(v); break;
      case 'lang': st.lang = v; rendre(); break;
      // Tarifs.
      case 'tfiltre': st.t.filtre = v; rendre(); break;
      case 'prix': { const D = st.D.tarifs, p = D && D.produits.find(x => x.id === +a.dataset.p), o = a.dataset.type === 'portion' && p ? p.portions.find(x => x.id === id) : null;
        const val = o ? o.prix : p ? p.prix : null; st.t.edit = { type: a.dataset.type, id, produit: +a.dataset.p, val: val > 0 ? String(val.toFixed(2)) : '' }; st.msg = null; rendre();
        const i = st.el.querySelector('#pdt-prix'); if (i) { i.focus(); i.select(); } break; }
      case 'prix-annuler': st.t.edit = null; rendre(); break;
      case 'prix-ok': apercuPrix(); break;
      case 'prix-confirmer': enregistrerPrix(); break;
      case 'cout': { const p = (st.D.tarifs.produits || []).find(x => x.id === id); st.mo = { type: 'cout', id, nom: p ? p.nom : '' }; rendre(); R.cout(id); break; }
      case 'tarifs-pdf': doc({ type: 'tarifs', lang: st.lang, date: (st.D.tarifs && st.D.tarifs.date) || AUJ(), categories: st.t.cat && st.D.tarifs ? String((st.D.tarifs.produits.find(p => p.categorie === st.t.cat) || {}).idCat || '') : '' }); break;
      case 'pourquoi': st.c.filtre = 'tous'; st.c.ouvert = id; st.c.q = ''; allerOnglet('caisse'); R.detail(id); break;
      // En caisse.
      case 'cfiltre': st.c.filtre = v; rendre(); break;
      case 'cdet': st.c.ouvert = st.c.ouvert === id ? null : id; rendre(); if (st.c.ouvert) { R.detail(id); } break;
      case 'vers-tarifs': st.t.q = a.dataset.q || ''; st.t.filtre = 'tous'; st.t.cat = ''; allerOnglet('tarifs'); break;
      case 'vers-stock': st.s.q = a.dataset.q || ''; st.s.filtre = 'tous'; st.s.vue = 'stock'; allerOnglet('stock'); break;
      // Périodes.
      case 'pfiltre': st.p.filtre = v; rendre(); break;
      case 'periode-pdf': doc({ type: 'periode', id }); break;
      // Stock.
      case 'svue': st.s.vue = v; st.s.edit = null; rendre(); charger(false); break;
      case 'sfiltre': st.s.filtre = v; rendre(); break;
      case 'compter': { const s = (st.D.stock.produits || []).find(x => x.id === id); st.s.edit = { id, val: s && s.stock != null ? String(s.stock) : '', conf: false, cle: cleUnique() }; st.msg = null; rendre();
        const i = st.el.querySelector('#pdt-compte'); if (i) { i.focus(); i.select(); } break; }
      case 'compte-annuler': st.s.edit = null; rendre(); break;
      case 'compte-ok': enregistrerCompte(); break;
      case 'ssens': st.s.sens = v; rendre(); R.mouvements(); break;
      case 'mv-csv': doc({ type: 'mouvements', du: st.s.du, au: st.s.au }); break;
      // Pertes.
      case 'wper': { const j = AUJ(); if (v === 'mois') { st.w.du = premierDuMois(j); st.w.au = j; } else if (v === 'avant') { [st.w.du, st.w.au] = moisAvant(j); } else { st.w.du = joursAvant(j, 6); st.w.au = j; } rendre(); R.pertes(); break; }
      case 'wfiltre': st.w.filtre = v; rendre(); break;
      case 'pertes-pdf': doc({ type: v, du: st.w.du, au: st.w.au }); break;
    }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ, change = ev.type === 'change', val = t.value;
    // Un champ de texte retiré par le rendu reçoit encore son « change » : seul « input » le lit.
    if (change && t.id && /^pdt-(tq|cq|sq|prix|compte)$/.test(t.id)) { return; }
    if (t.id === 'pdt-tq') { st.t.q = val; rendre(); return; }
    if (t.id === 'pdt-cq') { st.c.q = val; rendre(); return; }
    if (t.id === 'pdt-sq') { st.s.q = val; rendre(); return; }
    if (t.id === 'pdt-prix' && st.t.edit) { st.t.edit.val = val; if (st.t.edit.apercu) { delete st.t.edit.apercu; rendre(); } return; }
    if (t.id === 'pdt-compte' && st.s.edit) { const avant = /^\d{1,8}$/.test(String(st.s.edit.val).trim()); st.s.edit.val = val; if (avant !== /^\d{1,8}$/.test(val.trim())) { rendre(); } return; }
    if (!c) { return; }
    switch (c) {
      case 'tcat': st.t.cat = val; rendre(); break;
      case 'sconf': if (st.s.edit) { st.s.edit.conf = t.checked; rendre(); } break;
      case 'sdu': case 'sau': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val)) { st.s[c === 'sdu' ? 'du' : 'au'] = val; if (st.s.du > st.s.au) { [st.s.du, st.s.au] = [st.s.au, st.s.du]; } rendre(); R.mouvements(); } break;
      case 'stype': st.s.type = val; rendre(); R.mouvements(); break;
      case 'wdu': case 'wau': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val)) { st.w[c === 'wdu' ? 'du' : 'au'] = val; if (st.w.du > st.w.au) { [st.w.du, st.w.au] = [st.w.au, st.w.du]; } rendre(); R.pertes(); } break;
    }
  }
  function touche(ev) {
    if (ev.key === 'Enter' && ev.target.id === 'pdt-prix') { ev.preventDefault(); apercuPrix(); }
    if (ev.key === 'Escape' && (st.t.edit || st.s.edit || st.mo)) { st.t.edit = null; st.s.edit = null; st.mo = null; rendre(); }
  }

  window.DashProduits = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onOnglet = o.onOnglet || st.onOnglet;
      if (!st.el || st.shop !== String(shop)) {
        const j = AUJ();
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, mo: null, t: { q: '', cat: '', filtre: 'tous', edit: null }, c: { q: '', filtre: 'non', ouvert: null }, p: { filtre: 'encours' },
          s: { vue: 'stock', q: '', filtre: 'tous', edit: null, du: joursAvant(j, 6), au: j, sens: 'all', type: '' }, w: { du: premierDuMois(j), au: j, filtre: 'tous' } });
        if (st.w.du === st.w.au) { [st.w.du, st.w.au] = moisAvant(j); }
        st.el = document.createElement('div'); st.el.className = 'pdt-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie); st.el.addEventListener('keydown', touche);
      }
      const onglet = o.intention && MIENS.includes(o.intention.onglet) ? o.intention.onglet : MIENS.includes(o.onglet) ? o.onglet : (MIENS.includes(st.onglet) ? st.onglet : 'tarifs');
      if (onglet !== st.onglet) { st.msg = null; st.mo = null; st.t.edit = null; st.s.edit = null; }
      st.onglet = onglet;
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; rendre(); charger(true); } },
    onglets: () => ONGLETS.slice(),
  };
})();
