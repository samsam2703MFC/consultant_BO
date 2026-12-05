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
 *   - STOCK : le stock des produits finis, le comptage (le nombre compté, confirmé, jusqu'à quatre décimales), les
 *     mouvements (filtres du panel, pages suivantes, détail d'un mouvement) et leur export ;
 *   - PERTES : ce qui a été jeté sur une période, par catégorie, et pourquoi ; les deux PDF de TF Buddy ; « Déclarer une
 *     perte » (04/12/2026, audit de la reprise : la ligne du rebut du registre de production de TF Buddy).
 * Lot 4 (04/12/2026, le confort de l'audit C) : Tarifs montre la marge attendue du réseau (filtre « Sous la marge
 * attendue ») et, s'il y en a, les prix des concurrents ; « Recalculer les coûts » (confirmé) ; un clic sur un produit
 * ouvre sa fiche (photos, coût HT et TTC, attributs, compétences, allergènes, fiche technique des sous-recettes) ;
 * Périodes : recherche, chaque année / une fois, « sans image » ; Pertes : total vendu, part du coût des recettes,
 * recherche, tri par colonne.
 * Une écriture restée sans réponse de TF Buddy est dite « issue incertaine, relisez » et n'est jamais renvoyée d'ici.
 * Tout se lit et s'écrit dans TF Buddy (panel/src/produits_tfb.php : GET /dashboard/produits/…, POST
 * /dashboard/produits/{prix|portion|stock|perte|recalculer}) ; les écritures avec le compte du magasin connecté (tfb-magasin.js). Mise en
 * page de la Caisse (caisse.css, .cai-*), plus produits.css (.pdt-*). Sobre : la couleur du texte dit l'état.
 *
 * `window.DashProduits.racine(shop, {apiBase, onglet, onOnglet, intention})` rend l'élément du module, gardé d'un rendu
 * à l'autre ; l'onglet « Développement » rend la main au dashboard par onOnglet('developpement') ; `relire()` relit.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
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
  /* Au téléphone (04/12/2026, variante A de docs/maquettes/telephone-pwa) : `lecture` — Tarifs et En caisse seulement, en
   * trois et deux colonnes, rien ne se change (pas de prix à cliquer, pas de fiche, pas de Stock ni de Pertes). Le serveur
   * ne change pas : c'est une décision d'écran, les écritures restent ouvertes à l'ordinateur. */
  const LECTURE = ['tarifs', 'caisse'];
  const miens = () => st.lecture ? LECTURE : MIENS;
  const LANGUES = [['fr', 'FR'], ['nl', 'NL'], ['en', 'EN'], ['it', 'IT'], ['pl', 'PL']];
  /** Le nombre compté (StockService : jusqu'à quatre décimales) et une quantité jetée (au-dessus de 0). */
  const QTE = /^\d{1,8}(?:[.,]\d{1,4})?$/;
  const cleUnique = () => (window.crypto && crypto.randomUUID ? crypto.randomUUID() : (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2))).replace(/[^a-zA-Z0-9_-]/g, '');
  const premierDuMois = j => j.slice(0, 8) + '01';
  const moisAvant = j => { const d = new Date(j.slice(0, 7) + '-15T12:00:00'); d.setMonth(d.getMonth() - 1); const a = ymd(d).slice(0, 7); const f = new Date(+a.slice(0, 4), +a.slice(5, 7), 0); return [a + '-01', ymd(f)]; };
  const joursAvant = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() - n); return ymd(d); };

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'tarifs', onOnglet: null, lecture: false, D: {}, err: {}, lit: {}, msg: null, busy: false, mo: null, lang: 'fr',
    t: { q: '', cat: '', filtre: 'tous', edit: null, date: null, recalc: false }, c: { q: '', filtre: 'non', ouvert: null }, p: { filtre: 'encours', coches: [], q: '', rec: 'toutes' },
    s: { vue: 'stock', q: '', filtre: 'tous', edit: null, du: null, au: null, sens: 'all', type: '', mq: '', raison: '', produit: null, produitNom: '', pile: [], curseur: '', ouvert: null },
    w: { du: null, au: null, filtre: 'tous', decl: null, q: '', tri: 'valeur', sens: -1 } };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { prefixePost: '/dashboard/produits/' });
  const { get, post } = C;
  const tfb = C.entetes;
  function lire(cle, chemin, prm, force) {
    if (!force && (st.D[cle] || st.lit[cle])) { return Promise.resolve(st.D[cle]); }
    st.lit[cle] = true; delete st.err[cle];
    return get(chemin, prm).then(d => { st.D[cle] = d; return d; })
      .catch(e => { st.err[cle] = e.message; delete st.D[cle]; })
      .finally(() => { delete st.lit[cle]; rendre(); });
  }
  const R = {
    tarifs: f => lire('tarifs', '/dashboard/produits/tarifs', st.t.date ? { date: st.t.date } : null, f),
    cout: (id, f) => lire('cout|' + id, '/dashboard/produits/cout', { id }, f),
    fiche: (id, f) => lire('fiche|' + id, '/dashboard/produits/fiche', { id }, f),
    caisse: f => lire('caisse', '/dashboard/produits/caisse', null, f),
    detail: (id, f) => lire('dg|' + id, '/dashboard/produits/caisse-detail', { id }, f),
    periodes: f => lire('periodes', '/dashboard/produits/periodes', null, f),
    stock: f => lire('stock', '/dashboard/produits/stock', null, f),
    mouvements: f => lire(cleMv(), '/dashboard/produits/mouvements', Object.assign(filtresMv(), st.s.curseur ? { curseur: st.s.curseur } : {}), f),
    pertes: f => lire('pertes|' + st.w.du + '|' + st.w.au, '/dashboard/produits/pertes', { du: st.w.du, au: st.w.au }, f),
    perteProduits: f => lire('perteProduits', '/dashboard/produits/perte-produits', null, f),
  };
  // Les filtres des mouvements (movements.twig : q, type, raison, sens, produit) : les mêmes pour l'écran et le CSV.
  function filtresMv() {
    const F = { du: st.s.du, au: st.s.au, sens: st.s.sens };
    if (st.s.type) { F.type = st.s.type; }
    if (st.s.raison) { F.raison = st.s.raison; }
    if (st.s.mq) { F.q = st.s.mq; }
    if (st.s.produit) { F.produit = st.s.produit; }
    return F;
  }
  const cleMv = () => 'mv|' + JSON.stringify(filtresMv()) + '|' + st.s.curseur;
  function charger(force) {
    const o = st.onglet;
    if (o === 'tarifs') { return R.tarifs(force); }
    if (o === 'caisse') { return Promise.all([R.caisse(force), st.c.ouvert ? R.detail(st.c.ouvert, force) : null]); }
    if (o === 'periodes') { return R.periodes(force); }
    if (o === 'stock') { return st.s.vue === 'mouvements' ? R.mouvements(force) : R.stock(force); }
    if (o === 'pertes') { return Promise.all([R.pertes(force), st.w.decl ? R.perteProduits(force) : null]); }
    return Promise.resolve();
  }
  function ecrire(action, corps, texte, apres) {
    st.busy = true; st.msg = null; rendre();
    return post(action, corps).then(d => { st.msg = { texte: typeof texte === 'function' ? texte(d) : texte }; if (apres) { apres(d); } })
      // Sans réponse de TF Buddy : l'issue est incertaine, rien n'est renvoyé ; le formulaire se ferme et la page se relit.
      .catch(e => { st.msg = { err: e.message, corps: e.corps || null }; if (e.corps && e.corps.incertain) { st.s.edit = null; st.w.decl = null; st.t.recalc = false; } if (e.corps && e.corps.relire) { st.D = {}; charger(true); } })
      .finally(() => { st.busy = false; rendre(); });
  }
  // Les documents s'ouvrent dans l'aperçu commun (doc.js) : composés au gabarit des documents, l'original TF Buddy à côté ;
  // les mouvements de stock se téléchargent en CSV.
  const doc = prm => window.DashDoc.ouvrir({ url: st.api + '/dashboard/produits/document?' + new URLSearchParams(Object.assign({ shop: st.shop }, prm)).toString(), entetes: tfb,
    titre: { tarifs: 'Liste des prix', periode: 'Période de vente', periodes: 'Périodes de vente', mouvements: 'Mouvements de stock', pertes: 'Pertes', 'pertes-detail': 'Pertes, le détail',
      allergenes: 'Allergènes', fiche: 'Fiche technique', 'sous-recette': 'Fiche technique de la sous-recette' }[prm.type] || 'Document',
    // L'original de TF Buddy à côté, sauf là où il n'y a que lui (allergènes, fiches techniques, liste en IT/PL ou sans date)
    // ou que le composé (plusieurs périodes).
    original: !(prm.type === 'periodes' || prm.type === 'allergenes' || prm.type === 'fiche' || prm.type === 'sous-recette' || (prm.type === 'tarifs' && (prm.sansdate || ['it', 'pl'].includes(prm.lang)))),
    // Le détail des pertes s'ouvre sur l'original : ses raisons, employés, heures et incidents ne sont que chez TF Buddy (le
    // JSON des pertes n'a que la raison principale de chaque produit) ; « Notre version » à côté (décisions de l'audit, 09).
    debut: prm.type === 'pertes-detail' ? 'original' : undefined, err: m => { st.msg = { err: m }; rendre(); } });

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
    return `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}">${esc(m.err || m.texte)}${m.corps && m.corps.refus ? C.LIEN : ''}</div>`;
  }
  function refus(D, err, quoi) {
    const texte = err || (D && (D.texte || D.motif)) || ('TF Buddy ne donne pas ' + quoi + '.');
    return C.refus(texte, (D && D.refus) || err, `
      <p class="cai-aide">En caisse et le stock ne s’ouvrent qu’au compte TF Buddy du magasin (téléphone, PIN, code SMS), comme la Caisse et Achats.</p>`);
  }
  function pret(cle, quoi) {
    const D = st.D[cle];
    if (!D && !st.err[cle]) { return [null, attente('Lecture ' + quoi + ' dans TF Buddy…')]; }
    if (!D || !D.ok) { return [null, refus(D, st.err[cle], quoi)]; }
    return [D, null];
  }
  function tete(outils) {
    return `<div class="cai-tete"><nav class="page-tabs cai-tabs" aria-label="Produits">${ONGLETS.filter(([k]) => !st.lecture || LECTURE.includes(k)).map(([k, l]) => `<button type="button" class="page-tabs__tab${k === st.onglet ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}</button>`).join('')}</nav>${outils ? `<div class="cai-outils">${outils}</div>` : ''}</div>`;
  }
  const recherche = (id, v, ph) => `<input class="input cai-q" type="search" id="${id}" placeholder="${esc(ph)}" value="${esc(v)}" aria-label="${esc(ph)}">`;
  const langues = () => `<span class="pdt-lang" role="group" aria-label="Langue du PDF">${LANGUES.map(([k, l]) => `<button type="button" class="linklike${k === st.lang ? ' pdt-on' : ''}" data-act="lang" data-v="${k}">${l}</button>`).join(' ')}</span>`;
  const coefTxt = (k, e, cible) => k == null ? '<span class="cai-faible">—</span>' : `<span class="${e === 'ok' ? 'cai-ok' : e === 'att' ? 'cai-att' : 'cai-ko'}" title="coefficient de la catégorie : ${nf(cible, 2)}">${nf(k, 2)}</span>`;
  const margeTxt = m => m == null ? '<span class="cai-faible">—</span>' : `<span class="${m < 0 ? 'cai-ko' : ''}">${fP(m)}</span>`;
  /** La marge attendue (fixée au réseau), sous la marge : grise si elle est tenue, ocre jusqu'à 5 points sous, bordeaux au-delà. */
  const attendueTxt = p => p.margeAttendue == null ? '' : `<span class="sub ${p.margeEcart == null || p.margeEcart >= 0 ? 'cai-faible' : p.margeEcart >= -5 ? 'cai-att' : 'cai-ko'}" title="marge attendue par le réseau${p.margeEcart != null ? ' · écart ' + (p.margeEcart > 0 ? '+' : p.margeEcart < 0 ? '−' : '') + nf(Math.abs(p.margeEcart), 1) + ' point' + (Math.abs(p.margeEcart) >= 2 ? 's' : '') : ''}">attendue ${fP(p.margeAttendue)}</span>`;
  /** Les prix des concurrents : la fourchette ; les relevés au survol. En ocre si le prix du magasin est au-dessus du plus cher. */
  const concTxt = p => {
    const c = p.concurrents;
    if (!c) { return '<span class="cai-faible">—</span>'; }
    const titre = c.releves.map(r => `${r.nom} ${fE(r.prix)}${r.vu ? ' (vu le ' + fD(r.vu) + ')' : ''}`).join(' · ') + (c.n > c.releves.length ? ` · et ${c.n - c.releves.length} autres` : '');
    return `<span class="${p.prix > 0 && p.prix > c.max + 0.005 ? 'cai-att' : ''}" title="${esc(titre)}">${c.min === c.max ? fE(c.min) : nf(c.min, 2) + ' – ' + fE(c.max)}</span>`;
  };

  /* ── Tarifs ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  const T_FILTRES = [['tous', 'Tous', 'n'], ['horsMax', 'Au-dessus du maximum', 'horsMax'], ['sansPrix', 'Sans prix', 'sansPrix'], ['sousCoef', 'Sous le coefficient', 'sousCoef'], ['margeNegative', 'Marge négative', 'margeNegative'], ['sousAttendue', 'Sous la marge attendue', 'sousAttendue'], ['coutManquant', 'Coût à compléter', 'coutManquant'], ['pasEnCaisse', 'Pas en caisse', 'pasEnCaisse']];
  const tGarde = (p, f) => f === 'horsMax' ? p.horsMax != null || p.portions.some(o => o.horsMax != null) : f === 'sansPrix' ? !(p.prix > 0) && !p.portions.length : f === 'sousCoef' ? p.coefEtat === 'ko' : f === 'margeNegative' ? p.marge != null && p.marge < 0
    : f === 'sousAttendue' ? p.margeEcart != null && p.margeEcart < 0 : f === 'coutManquant' ? p.coutEtat !== 'complet' : f === 'pasEnCaisse' ? p.caisse === false : true;
  function prixCase(type, id, produit, prix, max, hors) {
    const e = st.t.edit;
    if (e && e.type === type && e.id === id) {
      return `<span class="pdt-edit"><input class="input pdt-prix" id="pdt-prix" inputmode="decimal" value="${esc(e.val)}" aria-label="Nouveau prix TTC"${max ? ` title="maximum du réseau : ${fE(max)}"` : ''}><button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="prix-ok"${st.busy ? ' disabled' : ''}>OK</button><button type="button" class="linklike" data-act="prix-annuler">annuler</button></span>`;
    }
    // Un prix que TF Buddy porte au-dessus du maximum du réseau : en bordeaux, la phrase du serveur au survol (pxpHorsMaxTexte).
    return `<button type="button" class="linklike pdt-px${prix > 0 && !hors ? '' : ' cai-ko'}" data-act="prix" data-type="${type}" data-id="${id}" data-p="${produit}" title="${esc(hors || 'changer le prix')}">${prix > 0 ? fE(prix) : 'sans prix'}</button>`;
  }
  /** L'aperçu d'un prix tapé (POST …/prix, apercu) : la phrase du serveur, la même que dans la fiche produit ; « Confirmer
   *  ce prix » seulement s'il s'écrit (dans les règles, compte du magasin connecté).
   *  Un prix sous le coût de la recette (05/12/2026, audit complet, décision 17) : le serveur dit `perte` et sa phrase
   *  (« marge négative : −0,10 € par pièce », en bordeaux) ; « Confirmer ce prix » reste éteint tant que la case « Je vends
   *  ce produit à perte » n'est pas cochée, et l'écriture la porte (`aPerte` ; sans elle le serveur répond 409). */
  function apercuLigne(type, id) {
    const e = st.t.edit;
    if (!e || e.type !== type || e.id !== id || !e.apercu) { return ''; }
    const A = e.apercu, pret = A.ok && A.magasin, perte = A.ok && A.perte > 0 ? A.perte : null, quoi = e.type === 'portion' ? 'cette portion' : 'ce produit';
    return `<tr class="pdt-apercu-l"><td colspan="${st.t.nc || 9}"><div class="pdt-apercu"><span class="${A.ok ? '' : 'cai-ko'}">${esc(A.texte || A.erreur || A.error || '')}${A.ok && !A.magasin ? ` <span class="cai-att">${esc(A.compte || '')}</span>` : ''}${perte ? `<span class="pdt-perte"><span class="cai-ko">${esc(A.perteTexte || 'marge négative')}</span>${pret ? `<label class="cai-case"><input type="checkbox" id="pdt-tperte" data-champ="tperte"${e.aPerte ? ' checked' : ''}> Je vends ${quoi} à perte</label>` : ''}</span>` : ''}</span>
      <span class="cai-btns">${pret ? `<button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="prix-confirmer"${st.busy || (perte && !e.aPerte) ? ' disabled' : ''}>Confirmer ce prix</button>` : ''}${A.ok && !A.magasin && window.DashTfb ? '<button type="button" class="btn btn--sm" data-act="tfb-connecter">Connecter le compte TF Buddy du magasin</button>' : ''}<button type="button" class="btn btn--sm btn--ghost" data-act="prix-annuler">Annuler</button></span></div></td></tr>`;
  }
  /** Tarifs au téléphone : le produit et son coût, le prix TTC, le coefficient ; l'état par la couleur du texte. */
  function pageTarifsLecture() {
    const outils = recherche('pdt-tq', st.t.q, 'Produit ou catégorie');
    const [D, vide] = pret('tarifs', 'les tarifs');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume, q = norm(st.t.q);
    const res = resume(`<b>${S.n} ${pl(S.n, 'produit', 'produits')}</b> en vente le ${fD(D.date)}${S.sansPrix ? ` · <span class="cai-ko">${S.sansPrix} sans prix</span>` : ''}${S.horsMax ? ` · <span class="cai-ko">${S.horsMax} au-dessus du maximum</span>` : ''}${S.sousCoef ? ` · <span class="cai-ko">${S.sousCoef} sous le coefficient de leur catégorie</span>` : ''}${S.coutManquant ? ` · <span class="cai-att">${S.coutManquant} au coût à compléter</span>` : ''}`);
    const sous = (o, max) => o.horsMax != null ? `<span class="sub cai-ko">maximum du réseau ${fE(max)}</span>` : `<span class="sub">coût ${o.cout != null ? fE(o.cout) + (o.coutEtat === 'partiel' ? ' <span class="cai-att">partiel</span>' : '') : '<span class="cai-att">à compléter</span>'}</span>`;
    const prix = (o, portions) => o.prix > 0 ? `<span class="${o.horsMax != null ? 'cai-ko' : ''}">${fE(o.prix)}</span>` : portions ? '<span class="cai-faible">par portion</span>' : '<span class="cai-ko">sans prix</span>';
    let h = '', cat = null;
    D.produits.filter(p => !q || norm(p.nom).includes(q) || norm(p.categorie).includes(q)).forEach(p => {
      if (p.categorie !== cat) { cat = p.categorie; h += `<tr class="pdt-cat"><td colspan="3">${esc(cat)}<span class="cai-faible"> · coefficient ${nf(p.coefCible, 2)}</span></td></tr>`; }
      h += `<tr><td>${esc(p.nom)}${sous(p, p.max)}</td><td class="num">${prix(p, p.portions.length)}</td><td class="num">${coefTxt(p.coef, p.coefEtat, p.coefCible)}</td></tr>`;
      p.portions.forEach(o => { h += `<tr class="pdt-portion"><td>${esc(o.nom)}${sous(o, o.max)}</td><td class="num">${prix(o, false)}</td><td class="num">${coefTxt(o.coef, o.coefEtat, p.coefCible)}</td></tr>`; });
    });
    return tete(outils) + res + carte(`<table class="pdt-t pdt-lec"><thead><tr><th>Produit</th><th class="num">Prix TTC</th><th class="num">Coef.</th></tr></thead><tbody>${h || '<tr><td colspan="3" class="cai-plus">Aucun produit ne correspond.</td></tr>'}</tbody></table>`)
      + '<p class="cai-aide">Lecture seule au téléphone. Le prix se change à l’ordinateur (Vendre › Produits › Tarifs), le coût élément par élément aussi.</p>';
  }
  function pageTarifs() {
    if (st.lecture) { return pageTarifsLecture(); }
    const [D, vide] = pret('tarifs', 'les tarifs');
    const outils = `<input type="date" class="cai-date" data-champ="tdate" value="${esc(st.t.date || AUJ())}" aria-label="Prix au">` + recherche('pdt-tq', st.t.q, 'Produit ou catégorie');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume, L = D.produits;
    const cats = [...new Set(L.map(p => p.categorie))];
    const outils2 = `<select class="input cai-sel" data-champ="tcat" aria-label="Catégorie"><option value="">Toutes les catégories</option>${cats.map(c => `<option${c === st.t.cat ? ' selected' : ''}>${esc(c)}</option>`).join('')}</select>` + outils;
    const res = resume(`<b>${S.n} ${pl(S.n, 'produit', 'produits')}</b> en vente le ${fD(D.date)}/${String(D.date).slice(0, 4)}${S.sansPrix ? ` · <span class="cai-ko">${S.sansPrix} sans prix</span>` : ''}${S.horsMax ? ` · <span class="cai-ko">${S.horsMax} au-dessus du maximum du réseau</span>` : ''}${S.sousCoef ? ` · <span class="cai-ko">${S.sousCoef} sous le coefficient de leur catégorie</span>` : ''}${S.margeNegative ? ` · <span class="cai-ko">${S.margeNegative} à marge négative</span>` : ''}${S.coutManquant ? ` · <span class="cai-att">${S.coutManquant} au coût à compléter</span>` : ''}. Le prix est TTC ; un clic le change dans TF Buddy, pour toutes les périodes, arrondi aux 5 centimes, après un aperçu.`);
    const filtres = `<div class="pdt-filtres">${seg('tfiltre', T_FILTRES.filter(([k, , c]) => k === 'tous' || k === st.t.filtre || S[c] > 0).map(([k, l, c]) => [k, l + ' ' + S[c]]), st.t.filtre)}<span class="cai-btns"><button type="button" class="btn btn--sm" data-act="tarifs-pdf">Liste des prix…</button><button type="button" class="btn btn--sm btn--ghost" data-act="allergenes-pdf">Allergènes</button><button type="button" class="btn btn--sm btn--ghost" data-act="recalc">Recalculer les coûts</button></span></div>`;
    // Recalculer les coûts (lot 4) : une confirmation, le compte du magasin ; les coûts et les marges sont relus après.
    const recalc = st.t.recalc ? `<div class="cai-msg pdt-confirme"><span>Recalculer dans TF Buddy le coût de toutes les recettes du magasin, aux tarifs des matières d’aujourd’hui ? Les coûts, coefficients et marges ci-dessous suivent.</span>
      <span class="cai-btns"><button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="recalc-ok"${st.busy || !magasinConnecte() ? ' disabled' : ''}>Recalculer</button><button type="button" class="btn btn--sm btn--ghost" data-act="recalc-annuler">Annuler</button></span></div>${sansMagasin('recalculer les coûts')}` : '';
    const q = norm(st.t.q), conc = !!D.concurrents, nc = st.t.nc = conc ? 10 : 9;
    const V = L.filter(p => tGarde(p, st.t.filtre) && (!st.t.cat || p.categorie === st.t.cat) && (!q || norm(p.nom).includes(q) || norm(p.categorie).includes(q)));
    let h = '', cat = null;
    V.forEach(p => {
      if (p.categorie !== cat) { cat = p.categorie; h += `<tr class="pdt-cat"><td colspan="${nc}">${esc(cat)}<span class="cai-faible"> · coefficient ${nf(p.coefCible, 2)}</span></td></tr>`; }
      const caisse = p.caisse === true ? '<span class="cai-ok">vendable</span>' : p.caisse === false ? `<button type="button" class="linklike cai-ko" data-act="pourquoi" data-id="${p.id}">pas en caisse</button>` : '<span class="cai-faible">—</span>';
      h += `<tr><td><button type="button" class="linklike pdt-nom" data-act="cout" data-id="${p.id}" title="la fiche du produit">${esc(p.nom)}</button>${p.periodes.length ? `<span class="sub">${esc(p.periodes.join(' · '))}</span>` : ''}</td>
        <td class="num">${p.portions.length && !(p.prix > 0) ? '<span class="cai-faible">par portion</span>' : prixCase('prix', p.id, p.id, p.prix, p.max, p.horsMax)}</td><td class="num cai-faible">${p.max ? fE(p.max) : '—'}</td>${conc ? `<td class="num">${concTxt(p)}</td>` : ''}
        <td class="num">${p.cout != null ? `<button type="button" class="linklike" data-act="cout" data-id="${p.id}">${fE(p.cout)}</button>${p.coutEtat === 'partiel' ? '<span class="sub cai-att">partiel</span>' : ''}` : '<span class="cai-att">à compléter</span>'}</td>
        <td class="num">${coefTxt(p.coef, p.coefEtat, p.coefCible)}</td><td class="num">${p.conseille != null ? fE(p.conseille) : '—'}</td><td class="num">${margeTxt(p.marge)}${attendueTxt(p)}</td><td>${caisse}</td><td class="num">${p.tva} %</td></tr>${apercuLigne('prix', p.id)}`;
      p.portions.forEach(o => {
        h += `<tr class="pdt-portion"><td>${esc(o.nom)}${o.pret ? '' : '<span class="sub cai-att">pas prête à la vente</span>'}${!o.aSonPrix ? '<span class="sub cai-att">prix à fixer</span>' : ''}</td><td class="num">${prixCase('portion', o.id, p.id, o.prix, o.max, o.horsMax)}</td><td class="num cai-faible">${o.max ? fE(o.max) : '—'}</td>${conc ? '<td></td>' : ''}
          <td class="num">${o.cout != null ? fE(o.cout) : '<span class="cai-faible">—</span>'}</td><td class="num">${coefTxt(o.coef, o.coefEtat, p.coefCible)}</td><td class="num">—</td><td class="num">${margeTxt(o.marge)}</td><td></td><td></td></tr>${apercuLigne('portion', o.id)}`;
      });
    });
    if (!V.length) { h = `<tr><td colspan="${nc}" class="cai-plus">Aucun produit ne correspond.</td></tr>`; }
    return tete(outils2) + res + filtres + recalc + carte(`<table class="pdt-t"><thead><tr><th>Produit</th><th class="num">Prix TTC</th><th class="num">Maximum</th>${conc ? '<th class="num" title="les prix relevés chez les concurrents, 180 jours">Concurrents</th>' : ''}<th class="num">Coût</th><th class="num">Coef.</th><th class="num">Conseillé</th><th class="num">Marge</th><th>Caisse</th><th class="num">TVA</th></tr></thead><tbody>${h}</tbody></table>`)
      + `<p class="cai-aide">Coefficient : le prix TTC divisé par le coût TTC, face à celui de la catégorie (vert au-dessus, ocre à 70 % au moins, bordeaux en dessous). Conseillé : le coût × le coefficient de la catégorie. Le maximum et la marge attendue sont fixés par le réseau${conc ? ' ; les concurrents : les prix relevés ces 180 jours (Vendre › Concurrence), le détail au survol' : ''}. Un clic sur un produit ouvre sa fiche.</p>${sansMagasin('changer un prix')}`;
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
    if (st.lecture) {
      const L = V.map(p => `<tr><td>${esc(p.nom)}<span class="sub">${esc(p.categorie)}</span></td><td>${p.dispo ? '<span class="cai-ok">vendable</span>' : `<span class="cai-ko">${p.raisons.length ? esc(p.raisons.map(manque).join(' · ')) : 'pas en caisse'}</span>`}</td></tr>`).join('')
        || '<tr><td colspan="2" class="cai-plus">Aucun produit ne correspond.</td></tr>';
      return tete(outils) + res + filtres + carte(`<table class="pdt-lec"><thead><tr><th>Produit</th><th>Ce qui manque</th></tr></thead><tbody>${L}</tbody></table>`)
        + '<p class="cai-aide">Lecture seule. TF Buddy refait ce contrôle à chaque vente ; le prix, la période ou le stock se règlent à l’ordinateur.</p>';
    }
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
    const per = D.periodes.map(x => `<span class="${x.aujourdhui ? 'cai-ok' : 'cai-faible'}">${esc(x.nom)}${x.quand ? ` (${esc(x.quand)})` : ''}</span>`).join(' · ');
    const p = (st.D.caisse && st.D.caisse.produits || []).find(x => x.id === id) || { nom: D.nom };
    return `<table class="cai-mini"><thead><tr><th></th><th>Contrôle</th><th>Qui le règle</th></tr></thead><tbody>${ctl}</tbody></table>
      <div class="cai-fin cai-sous"><span class="cai-aide">Prix : ${por || '—'} · Stock : ${D.stock.compte ? fQ(D.stock.q) : 'jamais compté'} · Périodes : ${per || 'aucune'}</span>
      <span class="cai-btns"><button type="button" class="btn btn--sm btn--ghost" data-act="vers-tarifs" data-q="${esc(p.nom)}">Changer le prix</button><button type="button" class="btn btn--sm btn--ghost" data-act="vers-stock" data-q="${esc(p.nom)}">Compter le stock</button></span></div>`;
  }

  /* ── Périodes ───────────────────────────────────────────────────────────────────────────────────────────────── */
  const quand = p => p.toujours ? 'toute l’année' : p.recurrente ? `chaque année, du ${fMd(p.du)} au ${fMd(p.au)}` : `du ${fD(p.du)}/${String(p.du || '').slice(0, 4)} au ${fD(p.au)}/${String(p.au || '').slice(0, 4)}`;
  function pagePeriodes() {
    const outils = recherche('pdt-pq', st.p.q, 'Période ou description');
    const [D, vide] = pret('periodes', 'les périodes de vente');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume, q = norm(st.p.q);
    // Lot 4 : la recherche (nom et description, comme le panel) et le filtre récurrentes / une fois.
    const V = D.periodes.filter(p => (st.p.filtre === 'toutes' || p.enCours) && (st.p.rec === 'toutes' || (st.p.rec === 'rec') === p.recurrente)
      && (!q || norm(p.nom).includes(q) || norm(p.description).includes(q)));
    const nRec = D.periodes.filter(p => p.recurrente).length;
    const res = resume(`<b>${S.enCours} ${pl(S.enCours, 'période en cours', 'périodes en cours')}</b> sur ${S.n}. Une période dit quand un produit se vend : toute l’année, chaque année à la même saison, ou une fois. Elles se règlent au réseau ; un produit se vend tant qu’une de ses périodes est en cours.`);
    const n = st.p.coches.length;
    const filtres = `<div class="pdt-filtres">${seg('pfiltre', [['encours', 'En cours ' + S.enCours], ['toutes', 'Toutes ' + S.n]], st.p.filtre)}${seg('prec', [['toutes', 'Tous les types'], ['rec', 'Chaque année ' + nRec], ['une', 'Une fois ' + (S.n - nRec)]], st.p.rec)}<span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="periodes-pdf"${n ? '' : ' disabled'}>PDF des périodes cochées${n ? ' (' + n + ')' : ''}</button></div>`;
    const lignes = V.map(p => `<tr><td><label class="cai-case"><input type="checkbox" data-champ="pcoche" data-id="${p.id}"${st.p.coches.includes(p.id) ? ' checked' : ''} aria-label="Cocher ${esc(p.nom)}"></label> ${esc(p.nom)}${p.description ? `<span class="sub">${esc(p.description)}</span>` : ''}</td><td>${quand(p)}</td>
      <td>${!p.active ? '<span class="cai-faible">inactive</span>' : p.enCours ? '<span class="cai-ok">en cours</span>' : '<span class="cai-faible">pas aujourd’hui</span>'}</td>
      <td class="num">${p.produits == null ? '—' : p.produits}</td><td>${p.webshop ? (p.photo ? 'oui' : 'oui<span class="sub cai-att pdt-nw">sans image</span>') : '<span class="cai-faible">—</span>'}</td>
      <td class="cai-act"><button type="button" class="linklike" data-act="periode-pdf" data-id="${p.id}">PDF</button></td></tr>`).join('') || `<tr><td colspan="6" class="cai-plus">${D.periodes.length ? 'Aucune période ne correspond.' : 'Aucune période.'}</td></tr>`;
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>Période</th><th>Quand</th><th>Aujourd’hui</th><th class="num">Produits du magasin</th><th>Webshop</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`);
  }

  /* ── Stock ──────────────────────────────────────────────────────────────────────────────────────────────────── */
  /* Un comptage hors d'échelle (05/12/2026, audit complet, décision 18) : la case qui confirme le nombre le dit, avec
   * l'écart. Le stock attendu est celui que l'écran a lu (« En stock »). Avec un stock attendu (> 0) : au-delà de dix fois,
   * strictement (30 pour 3 ne change rien, 31 oui). Sans repère (jamais compté, 0 ou négatif) : dès 100 pièces. En
   * dessous, le libellé d'avant (« c'est le nombre compté », compteDit rend ''). Une règle d'écran : le serveur ne change
   * pas. Le nombre au format français, espaces insécables (`nf` remet des espaces ordinaires) ; le retour écrit tient le
   * libellé sur deux lignes, la ligne du tableau garde sa hauteur. */
  const COMPTE_FOIS = 10, COMPTE_SANS_REPERE = 100;
  const nfi = n => Number(n).toLocaleString('fr-BE', { maximumFractionDigits: 4 }).replace(/\s/g, '\u00a0');
  const compteDit = (s, val) => {
    const v = String(val).trim(); if (!s || !QTE.test(v)) { return ''; }
    const n = +v.replace(',', '.');
    if (s.initialise === null || s.stock == null) { return n >= COMPTE_SANS_REPERE ? nfi(n) + ', pour un produit<br>jamais compté' : ''; }
    if (+s.stock <= 0) { return n >= COMPTE_SANS_REPERE ? nfi(n) + ', pour un stock<br>attendu de\u00a0' + nfi(s.stock) : ''; }
    return n > COMPTE_FOIS * s.stock ? nfi(n) + ', soit plus de dix fois<br>le stock attendu\u00a0(' + nfi(s.stock) + ')' : '';
  };
  /** La saisie du comptage : le libellé de la case suit le nombre ; s'il change, la case se décoche (elle confirme le nombre écrit). */
  function saisieCompte(val) {
    const e = st.s.edit, s = ((st.D.stock || {}).produits || []).find(x => x.id === e.id), avant = QTE.test(String(e.val).trim()), dit = compteDit(s, e.val);
    e.val = val;
    if (dit !== compteDit(s, val)) { e.conf = false; rendre(); } else if (avant !== QTE.test(val.trim())) { rendre(); }
  }
  function pageStock() {
    const vue = seg('svue', [['stock', 'Stock'], ['mouvements', 'Mouvements']], st.s.vue);
    if (st.s.vue === 'mouvements') { return pageMouvements(vue); }
    const outils = vue + recherche('pdt-sq', st.s.q, 'Produit ou #numéro');
    const [D, vide] = pret('stock', 'le stock des produits');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume;
    const nonSuivis = D.produits.filter(s => !s.suivi).length;
    const res = resume(`<b>${S.n} ${pl(S.n, 'produit suivi', 'produits suivis')}</b>${S.jamais ? ` · <span class="cai-att">${S.jamais} jamais ${pl(S.jamais, 'compté', 'comptés')} (pas vendables)</span>` : ''}${S.vides ? ` · <span class="cai-ko">${S.vides} sans stock disponible</span>` : ''}${S.reserves ? ` · ${S.reserves} avec des pièces réservées` : ''}. La production et les ventes le font bouger ; le comptage le remet au nombre compté.`);
    const filtres = `<div class="pdt-filtres">${seg('sfiltre', [['tous', 'Suivis ' + S.n], ['jamais', 'Jamais comptés ' + S.jamais], ['vides', 'Sans stock ' + S.vides], ['nonsuivis', 'Non suivis ' + nonSuivis]]
      .filter(([k]) => k === 'tous' || k === st.s.filtre || (k === 'jamais' ? S.jamais : k === 'vides' ? S.vides : nonSuivis) > 0), st.s.filtre)}</div>`;
    // La recherche du panel (editor.twig) : un nom, ou « #123 » pour un produit précis.
    const q = norm(st.s.q), num = /^#\d+$/.test(q) ? +q.slice(1) : null;
    const V = D.produits.filter(s => (st.s.filtre === 'nonsuivis' ? !s.suivi : s.suivi && (st.s.filtre === 'tous' || (st.s.filtre === 'jamais' ? s.initialise === null : s.initialise !== null && (s.dispo || 0) <= 0)))
      && (!q || (num !== null ? s.id === num : norm(s.nom).includes(q))));
    const lignes = V.map(s => {
      const e = st.s.edit && st.s.edit.id === s.id ? st.s.edit : null, dit = e ? compteDit(s, e.val) : '';
      const compter = e ? `<span class="pdt-edit pdt-compte"><input class="input pdt-prix" id="pdt-compte" inputmode="decimal" value="${esc(e.val)}" aria-label="Nombre compté">
          <label class="cai-case${dit ? ' cai-att' : ''}"><input type="checkbox" data-champ="sconf"${e.conf ? ' checked' : ''}> ${dit ? `<span>${dit}</span>` : 'c’est le nombre compté'}</label>
          <button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="compte-ok"${e.conf && QTE.test(String(e.val).trim()) && !st.busy && magasinConnecte() ? '' : ' disabled'}>Enregistrer</button><button type="button" class="linklike" data-act="compte-annuler">annuler</button></span>`
        : s.piece && s.suivi ? `<button type="button" class="linklike" data-act="compter" data-id="${s.id}">compter</button>` : `<span class="cai-faible">${s.suivi ? 'au poids' : 'non suivi'}</span>`;
      const fait = st.s.fait === s.id;
      return `<tr><td>${esc(s.nom)} <span class="cai-faible">#${s.id}</span>${fait ? '<span class="sub cai-ok">compté à l’instant</span>' : ''}</td><td class="num${fait ? ' cai-ok' : ''}">${s.initialise === null ? '<span class="cai-att">jamais compté</span>' : fQ(s.stock)}</td><td class="num">${s.reserve > 0 ? fQ(s.reserve) : '<span class="cai-faible">—</span>'}</td>
        <td class="num ${s.initialise !== null && (s.dispo || 0) <= 0 ? 'cai-ko' : ''}">${s.initialise === null ? '—' : fQ(s.dispo)}</td><td>${s.initialise ? fD(s.initialise) : '<span class="cai-faible">—</span>'}</td>
        <td class="cai-act">${compter}${e ? '' : ` <button type="button" class="linklike cai-faible" data-act="vers-mv" data-id="${s.id}">mouvements</button>`}</td></tr>`;
    }).join('') || `<tr><td colspan="6" class="cai-plus">Aucun produit ne correspond.</td></tr>`;
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>Produit</th><th class="num">En stock</th><th class="num">Réservé</th><th class="num">Disponible</th><th>1er comptage</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`)
      + `<p class="cai-aide">Compter : le nombre sur place, pas un ajout (une pièce entamée : 12,25). Si une vente ou une production a fait bouger le stock entre-temps, TF Buddy refuse et la liste se relit.</p>${sansMagasin('compter le stock')}`;
  }
  const MV_TYPES = [['', 'Tous les types'], ['PRODUCTION', 'Production'], ['SALE', 'Ventes'], ['WASTE', 'Pertes'], ['RETURN', 'Retours'], ['ADJUSTMENT', 'Comptages']];
  function pageMouvements(vue) {
    const outils = vue + `<input type="date" class="cai-date" data-champ="sdu" value="${esc(st.s.du)}" max="${AUJ()}" aria-label="Du"><input type="date" class="cai-date" data-champ="sau" value="${esc(st.s.au)}" max="${AUJ()}" aria-label="Au">`
      + `<input class="input cai-q" type="search" id="pdt-mq" placeholder="Produit ou #numéro, Entrée" value="${esc(st.s.mqTape != null ? st.s.mqTape : st.s.mq)}" aria-label="Chercher un produit">`;
    const [D, vide] = pret(cleMv(), 'les mouvements de stock');
    if (!D) { return tete(outils) + vide; }
    const S = D.resume;
    const res = resume(`Du ${fD(D.du)} au ${fD(D.au)} : ${S.recus != null ? `<b>${fQ(S.recus)} entrés</b>` : ''}${S.vendus != null ? ` · ${fQ(S.vendus)} vendus` : ''}${S.jetes != null ? ` · <span class="${S.jetes ? 'cai-ko' : ''}">${fQ(S.jetes)} jetés</span>` : ''}${S.comptages != null ? ` · ${S.comptages} ${pl(S.comptages, 'comptage', 'comptages')}` : ''}${S.incomplets ? ` · <span class="cai-ko">${S.incomplets} ${pl(S.incomplets, 'mouvement incomplet', 'mouvements incomplets')} (stock avant et après non relevé)</span>` : ''}.`);
    const raisons = Object.entries(D.raisons || {});
    const filtres = `<div class="pdt-filtres">${seg('ssens', [['all', 'Tous'], ['in', 'Entrées'], ['out', 'Sorties']], st.s.sens)}<select class="input cai-sel" data-champ="stype" aria-label="Type">${MV_TYPES.map(([k, l]) => `<option value="${k}"${k === st.s.type ? ' selected' : ''}>${l}</option>`).join('')}</select>`
      + `<select class="input cai-sel" data-champ="sraison" aria-label="Raison"><option value="">Toutes les raisons</option>${raisons.map(([k, l]) => `<option value="${esc(k)}"${k === st.s.raison ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`
      + (st.s.produit ? `<span class="cai-aide">${esc(st.s.produitNom || '#' + st.s.produit)} <button type="button" class="linklike" data-act="mv-tous">tous les produits</button></span>` : '')
      + `<span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="mv-csv">Exporter (CSV)</button></div>`;
    const lignes = D.mouvements.map(m => {
      const o = st.s.ouvert === m.id;
      const det = o ? `<tr class="cai-det"><td colspan="7"><span class="cai-aide">${[m.code ? 'Produit #' + esc(m.code) : '', 'Origine : ' + esc(m.source || '—'), 'Document : ' + esc(m.document || '—'), 'Par : ' + esc(m.qui || 'automatique'), 'Commentaire : ' + esc(m.commentaire || '—')].filter(Boolean).join(' · ')}</span></td></tr>` : '';
      return `<tr class="${o ? 'cai-ouv' : ''}"><td>${fD(m.quand)} ${esc(String(m.quand).slice(11, 16))}</td><td>${esc(m.produit)}</td><td>${esc(m.raison || m.type || '—')}${m.raison && m.type && m.type !== m.raison ? `<span class="sub">${esc(m.type)}</span>` : ''}</td>
        <td class="num ${m.sens === 'out' ? 'cai-ko' : m.sens === 'in' ? 'cai-ok' : ''}">${m.sens === 'in' ? '+' : m.sens === 'out' ? '−' : ''}${fQ(Math.abs(m.q))}${m.historique ? '<span class="sub cai-faible">entrée historique</span>' : ''}</td>
        <td class="num cai-faible">${m.avant != null ? fQ(m.avant) + ' → ' + fQ(m.apres) : '—'}</td><td>${m.qui ? esc(m.qui) : '<span class="cai-faible">—</span>'}</td>
        <td class="cai-act"><button type="button" class="linklike" data-act="mv-det" data-v="${esc(m.id)}">${o ? 'fermer' : 'détail'}</button></td></tr>${det}`;
    }).join('') || `<tr><td colspan="7" class="cai-plus">Aucun mouvement ne correspond.</td></tr>`;
    const pages = st.s.pile.length || D.suite ? `<div class="cai-fin">${st.s.pile.length ? '<button type="button" class="btn btn--sm btn--ghost" data-act="mv-prec">‹ Précédents</button>' : ''}<span class="cai-sp"></span>${D.suite ? `<button type="button" class="btn btn--sm" data-act="mv-suiv" data-v="${esc(D.suite)}">Suivants ›</button>` : ''}</div>` : '';
    return tete(outils) + res + filtres + carte(`<table><thead><tr><th>Quand</th><th>Produit</th><th>Mouvement</th><th class="num">Quantité</th><th class="num">Stock</th><th>Qui</th><th></th></tr></thead><tbody>${lignes}</tbody></table>`) + pages;
  }
  /** Relire les mouvements depuis la première page (un filtre a changé). */
  function mvDuDebut() { st.s.pile = []; st.s.curseur = ''; st.s.ouvert = null; rendre(); R.mouvements(); }

  /* ── Pertes ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  const pctCls = p => p > 5 ? 'cai-ko' : p > 2 ? 'cai-att' : '';
  /** « Déclarer une perte » : la ligne du rebut du registre de production de TF Buddy, pour aujourd'hui. */
  function declaration() {
    const d = st.w.decl;
    if (!d) { return ''; }
    const [P, vide] = pret('perteProduits', 'les produits du jour');
    if (!P) { return `<section class="card cai-carte pdt-decl">${vide}</section>`; }
    if (!P.possible) { return `<section class="card cai-carte pdt-decl"><p class="cai-aide">Pas de perte à déclarer : ${esc(P.pourquoi || 'TF Buddy ne l’ouvre pas')}. <button type="button" class="linklike" data-act="decl-annuler">fermer</button></p></section>`; }
    const p = P.produits.find(x => x.id === +d.id);
    // La perte bornée au stock lu, à l'écran (05/12/2026, audit complet, part 5, A3) : le serveur refusait seul « au plus 3 ».
    const trop = p && p.stock != null && QTE.test(String(d.q).trim()) && +String(d.q).replace(',', '.') > p.stock + 0.00005;
    const pret2 = p && QTE.test(String(d.q).trim()) && +String(d.q).replace(',', '.') > 0 && !trop && d.raison && (d.raison !== 'other_waste' || String(d.com).trim()) && magasinConnecte() && !st.busy;
    return `<section class="card cai-carte pdt-decl"><div class="pdt-filtres"><b>Déclarer une perte</b><span class="cai-faible">aujourd’hui, ${fD(P.date)}</span></div><div class="pdt-filtres">
      <select class="input cai-sel" data-champ="dprod" aria-label="Produit"><option value="">Produit…</option>${P.produits.map(x => `<option value="${x.id}"${x.id === +d.id ? ' selected' : ''}>${esc(x.nom)} · en stock ${fQ(x.stock)}</option>`).join('')}</select>
      <input class="input pdt-prix" id="pdt-dq" inputmode="decimal" value="${esc(d.q)}" placeholder="Quantité" aria-label="Quantité jetée">
      <select class="input cai-sel" data-champ="draison" aria-label="Raison"><option value="">Raison…</option>${Object.entries(P.raisons).map(([k, l]) => `<option value="${k}"${k === d.raison ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>
      <input class="input cai-q" id="pdt-dcom" value="${esc(d.com)}" placeholder="${d.raison === 'other_waste' ? 'Pourquoi (obligatoire)' : 'Commentaire (facultatif)'}" aria-label="Commentaire">
      <button type="button" class="btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}" data-act="decl-ok"${pret2 ? '' : ' disabled'}>Enregistrer</button><button type="button" class="linklike" data-act="decl-annuler">annuler</button></div>
      <p class="cai-aide">La perte sort du stock dans TF Buddy, au nom de la personne connectée ; le stock lu à l’instant fait foi.${p && p.stock != null ? (trop ? ` <span class="cai-ko">Au plus ${fQ(Math.max(0, p.stock))} : le stock lu.</span>` : ` En stock : ${fQ(p.stock)}.`) : ''}</p>${sansMagasin('déclarer une perte')}</section>`;
  }
  function pagePertes() {
    const outils = `${seg('wper', [['jour', 'Aujourd’hui'], ['7', '7 jours'], ['mois', 'Ce mois'], ['avant', 'Mois dernier']], wPer())}<input type="date" class="cai-date" data-champ="wdu" value="${esc(st.w.du)}" max="${AUJ()}" aria-label="Du"><input type="date" class="cai-date" data-champ="wau" value="${esc(st.w.au)}" max="${AUJ()}" aria-label="Au">`
      + (st.w.decl ? '' : '<button type="button" class="btn btn--sm btn--primary" data-act="declarer">Déclarer une perte</button>');
    const [D, vide] = pret('pertes|' + st.w.du + '|' + st.w.au, 'les pertes');
    if (!D) { return tete(outils) + declaration() + vide; }
    const S = D.resume;
    if (!D.categories.length) { return tete(outils) + declaration() + resume(`Aucune perte déclarée du ${fD(D.du)} au ${fD(D.au)}.`); }
    // Lot 4 : le total vendu de la période et la part de TF Buddy (le coût des recettes jetées sur le chiffre d'affaires net).
    const res = resume(`Du ${fD(D.du)} au ${fD(D.au)} : <b>${fQ(S.jetes)} ${pl(S.jetes, 'produit jeté', 'produits jetés')}</b>${S.vendus != null ? ` pour ${fQ(S.vendus)} vendus` : ''}, <span class="cai-ko">${fE(S.valeur)} de ventes perdues (HT)</span>${S.pctCa != null ? `, ${nf(S.pctCa, 1)} % du chiffre d’affaires` : ''} · coût des recettes ${fE(S.cout)}${S.pctRecette != null ? `, ${nf(S.pctRecette, 1)} % du chiffre d’affaires` : ''}${S.raison ? ` · raison la plus fréquente : ${esc(S.raison)}` : ''}.`);
    const filtres = `<div class="pdt-filtres">${seg('wfiltre', [['tous', 'Tous'], ['5', 'Plus de 5 % jetés'], ['2', '2 à 5 %'], ['0', '0 à 2 %']], st.w.filtre)}${recherche('pdt-wq', st.w.q, 'Produit')}<span class="cai-sp"></span><button type="button" class="btn btn--sm" data-act="pertes-pdf" data-v="pertes">Synthèse PDF</button><button type="button" class="btn btn--sm" data-act="pertes-pdf" data-v="pertes-detail">Détail PDF</button></div>`;
    const q = norm(st.w.q);
    const garde = p => (st.w.filtre === '5' ? p.pct > 5 : st.w.filtre === '2' ? p.pct > 2 && p.pct <= 5 : st.w.filtre === '0' ? p.pct != null && p.pct <= 2 : true) && (!q || norm(p.nom).includes(q));
    // Le tri (lot 4) : un clic sur l'en-tête trie les produits de chaque catégorie, un second clic inverse ; les catégories suivent
    // leur total quand la colonne en a un.
    const k = st.w.tri, sens = st.w.sens, cmp = (a, b) => (k === 'nom' ? String(a.nom).localeCompare(String(b.nom), 'fr') : (a[k] || 0) - (b[k] || 0)) * sens;
    const cats = ['jetes', 'valeur', 'cout'].includes(k) ? D.categories.slice().sort(cmp) : D.categories;
    let h = '';
    cats.forEach(c => {
      const P = c.produits.filter(garde).sort(cmp);
      if (!P.length) { return; }
      h += `<tr class="pdt-cat"><td>${esc(c.nom)}</td><td class="num">${fQ(c.jetes)}</td><td></td><td></td><td class="num">${fE(c.valeur)}</td><td class="num">${fE(c.cout)}</td><td></td></tr>`;
      h += P.map(p => `<tr><td>${esc(p.nom)}</td><td class="num">${fQ(p.jetes)}</td><td class="num">${fQ(p.vendus)}</td><td class="num ${pctCls(p.pct)}">${fP(p.pct)}</td><td class="num">${fE(p.valeur)}</td><td class="num">${p.cout ? fE(p.cout) : '<span class="cai-faible">—</span>'}</td><td>${p.raison ? esc(p.raison) : '—'}</td></tr>`).join('');
    });
    const th = (cle, lib, num) => `<th class="${num ? 'num' : ''}"><button type="button" class="linklike pdt-tri${k === cle ? ' pdt-on' : ''}" data-act="wtri" data-v="${cle}" aria-label="Trier par ${esc(lib.toLowerCase())}">${lib}${k === cle ? (sens < 0 ? ' ↓' : ' ↑') : ''}</button></th>`;
    return tete(outils) + declaration() + res + filtres + carte(`<table><thead><tr>${th('nom', 'Produit')}${th('jetes', 'Jetés', 1)}${th('vendus', 'Vendus', 1)}${th('pct', 'Jetés / vendus', 1)}${th('valeur', 'Ventes perdues HT', 1)}${th('cout', 'Coût recette', 1)}<th>Raison principale</th></tr></thead><tbody>${h || '<tr><td colspan="7" class="cai-plus">Aucun produit ne correspond.</td></tr>'}</tbody></table>`)
      + '<p class="cai-aide">Une perte se déclare ici, ou le soir à la Clôture de la Production ; les retours physiques et la caisse en déclarent aussi.</p>';
  }
  function wPer() {
    const a = AUJ(), [md, mf] = moisAvant(a);
    if (st.w.du === a && st.w.au === a) { return 'jour'; }
    if (st.w.du === premierDuMois(a) && st.w.au === a) { return 'mois'; }
    if (st.w.du === md && st.w.au === mf) { return 'avant'; }
    if (st.w.du === joursAvant(a, 6) && st.w.au === a) { return '7'; }
    return '';
  }

  /* ── La fenêtre du coût ─────────────────────────────────────────────────────────────────────────────────────── */
  /** La liste des prix (manage.twig, priceListCategoryForm) : magasin ou entreprises, la langue, le jour ou la liste
   *  générale, les catégories. FR, NL, EN au jour : composée au gabarit (l'original à côté) ; IT, PL ou sans date : l'original. */
  /** Les catégories de la fenêtre, comme le panel : celles qui ont des produits (`/product-categories/used`), plus celles
   *  des produits du jour qui n'y seraient pas. [[id, nom]]. */
  function catsPdf(D) {
    const M = new Map((D && D.categories || []).map(c => [c.id, c.nom]));
    (D ? D.produits : []).forEach(p => { if (p.idCat > 0 && !M.has(p.idCat)) { M.set(p.idCat, p.categorie); } });
    return [...M.entries()];
  }
  function fenPdf() {
    const m = st.mo, D = st.D.tarifs;
    const cats = catsPdf(D);
    const coche = id => !m.cats || m.cats.includes(id);
    return `<div class="confirm cai-fen" data-act="fermer-fond"><div class="confirm__box card" role="dialog" aria-modal="true" aria-label="Liste des prix"><div class="cai-fen-tete"><h3>Liste des prix</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO_X)}</button></div>
      <div class="pdt-filtres">${seg('pdf-public', [['b2b', 'Entreprises (HT et TTC)'], ['shop', 'Magasin (TTC)']], m.public)}</div>
      <div class="pdt-filtres">${langues()}<span class="cai-sp"></span><label class="cai-case"><input type="checkbox" data-champ="pdf-sansdate"${m.sansdate ? ' checked' : ''}> liste générale, sans date</label></div>
      <p class="cai-aide">${m.sansdate ? 'Tous les produits, quelle que soit leur période.' : `Les produits en vente le ${fD((D && D.date) || AUJ())}.`}${m.sansdate || ['it', 'pl'].includes(st.lang) ? ' Le PDF est celui de TF Buddy.' : ''}</p>
      <div class="pdt-cats">${cats.map(([id, nom]) => `<label class="cai-case"><input type="checkbox" data-champ="pdf-cat" data-id="${id}"${coche(id) ? ' checked' : ''}> ${esc(nom)}</label>`).join('')}</div>
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-act="fermer">Annuler</button><button type="button" class="btn btn--primary" data-act="pdf-ouvrir"${m.cats && !m.cats.length ? ' disabled' : ''}>Ouvrir</button></div></div></div>`;
  }
  /** Le haut de la fiche d'un produit (lot 4) : photos, coût HT et TTC (produit, portions, état, source), attributs,
   *  compétences, allergènes, fiches techniques des sous-recettes ; puis le coût élément par élément (fenCourante). */
  function ficheHaut(F, err) {
    if (!F) { return err ? `<p class="cai-aide cai-att">La fiche : ${esc(err)}</p>` : '<p class="cai-aide">Lecture de la fiche dans TF Buddy…</p>'; }
    if (!F.ok) { return `<p class="cai-aide cai-att">${esc(F.motif || F.texte || 'TF Buddy ne rend pas la fiche de ce produit.')}</p>`; }
    const nb = c => c ? `<td class="num">${c.ht != null ? fE(c.ht) : '—'}</td><td class="num">${c.ttc != null ? fE(c.ttc) : '—'}</td>` : '<td class="num">—</td><td class="num">—</td>';
    const K = F.cout, L = [['Recette', K.recette], ['Emballage', K.emballage]].filter(x => x[1]);
    const cout = K.total || L.length ? `<table class="cai-mini"><thead><tr><th>Coût de fabrication</th><th class="num">HT</th><th class="num">TTC</th></tr></thead><tbody>${L.map(([l, c]) => `<tr><td>${l}</td>${nb(c)}</tr>`).join('')}
      ${K.total ? `<tr class="pdt-total"><td>Produit</td>${nb(K.total)}</tr>` : ''}${K.portions.map(o => `<tr><td>${esc(o.nom)}</td>${nb(o.cout)}</tr>`).join('')}</tbody></table>` : '';
    const etat = K.etat === 'complet' ? `coût complet${K.source ? ', ' + esc(K.source) : ''}` : K.etat === 'partiel' || K.etat === 'manquant' ? `<span class="cai-ko">coût ${K.etat === 'partiel' ? 'partiel' : 'incomplet'}${K.manquants.length ? ' : sans prix pour ' + esc(K.manquants.join(', ')) : ''}</span>${K.source ? ' · ' + esc(K.source) : ''}` : '';
    const attr = F.attributs.length ? `<dl class="pdt-attr">${F.attributs.map(([l, v]) => `<div><dt>${esc(l)}</dt><dd>${esc(v)}</dd></div>`).join('')}</dl>` : '';
    const lignes = [
      F.competences.length ? `Compétences demandées : ${esc(F.competences.join(', '))}` : '',
      F.allergenesLus ? (F.allergenes.length ? `Allergènes : <b>${esc(F.allergenes.join(', '))}</b>` : 'Aucun allergène déclaré dans la recette.') : '<span class="cai-att">TF Buddy ne rend pas les allergènes de la recette.</span>',
      F.sousRecettes.length ? `Sous-recettes : ${F.sousRecettes.map(s => `${esc(s.nom)} <button type="button" class="linklike" data-act="srec-pdf" data-id="${s.id}">fiche technique</button>`).join(' · ')}` : '',
    ].filter(Boolean).map(x => `<p class="cai-aide">${x}</p>`).join('');
    const photos = F.photos.length ? `<div class="pdt-photos">${F.photos.map((u, i) => `<img src="${esc(u)}" alt="${esc(F.nom)}, photo ${i + 1}" loading="lazy" referrerpolicy="no-referrer">`).join('')}</div>` : '';
    return `${photos}<div class="pdt-fiche-haut"><div>${cout}${etat ? `<p class="cai-aide">${etat}</p>` : ''}</div><div>${attr}</div></div>${lignes}`;
  }
  function fenCourante() {
    const m = st.mo;
    if (m && m.type === 'pdf') { return fenPdf(); }
    if (!m || m.type !== 'cout') { return ''; }
    const D = st.D['cout|' + m.id], F = st.D['fiche|' + m.id];
    const ligne = e => `<tr><td style="padding-left:${12 + e.niveau * 16}px">${esc(e.nom)}</td><td class="num">${e.q != null ? fQ(e.q) + (e.unite ? ' ' + esc(e.unite) : '') : '—'}</td><td class="num">${e.cout != null ? fE(e.cout) : '—'}</td><td class="${e.prix === 'manquant' ? 'cai-ko' : 'cai-faible'}">${e.prix || ''}</td></tr>`;
    const corps = !D ? '<p class="cai-aide">Lecture du coût dans TF Buddy…</p>' : !D.ok ? `<p class="cai-ko">${esc(D.motif || D.texte || 'TF Buddy ne rend pas ce coût.')}</p>`
      : `<table class="cai-mini"><thead><tr><th>Recette</th><th class="num">Quantité</th><th class="num">Coût TTC</th><th>Prix</th></tr></thead><tbody>${D.recette.map(ligne).join('') || '<tr><td colspan="4">—</td></tr>'}</tbody></table>
        ${D.emballage.length ? `<table class="cai-mini"><thead><tr><th>Emballage</th><th class="num">Quantité</th><th class="num">Coût TTC</th><th>Prix</th></tr></thead><tbody>${D.emballage.map(ligne).join('')}</tbody></table>` : ''}
        <p class="cai-aide">Un prix « manquant » compte à zéro : le coût est alors trop bas. Les tarifs des matières se règlent dans Achats › Matières.</p>`;
    return `<div class="confirm cai-fen" data-act="fermer-fond"><div class="confirm__box card pdt-fiche" role="dialog" aria-modal="true" aria-label="Fiche du produit"><div class="cai-fen-tete"><h3>${esc(m.nom)}</h3><button type="button" class="btn btn--sm btn--icon" data-act="fermer" aria-label="Fermer">${SVG(ICO_X)}</button></div>${ficheHaut(F, st.err['fiche|' + m.id])}${corps}
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-act="fiche-pdf" data-id="${m.id}">Fiche technique</button><button type="button" class="btn btn--ghost" data-act="fermer">Fermer</button></div></div></div>`;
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
    if (!miens().includes(o)) { return; }
    st.onglet = o; st.msg = null; st.mo = null; st.t.edit = null; st.s.edit = null; st.w.decl = null;
    if (st.onOnglet) { st.onOnglet(o); }
    rendre(); charger(false);
  }
  const corpsPrix = e => e.type === 'portion' ? { id: e.id, produit: e.produit, prix: e.val } : { id: e.id, prix: e.val };
  /** Le prix tapé : l'aperçu d'abord (ce qui sera écrit, arrondi, face au maximum), rien n'est écrit. */
  function apercuPrix() {
    const e = st.t.edit; if (!e || st.busy) { return; }
    st.busy = true; st.msg = null; rendre();
    post(e.type === 'portion' ? 'portion' : 'prix', Object.assign(corpsPrix(e), { apercu: 1 }))
      .then(d => { if (st.t.edit === e) { e.apercu = d; e.aPerte = false; } })   // la case confirme CET aperçu
      .catch(x => { if (st.t.edit === e) { e.apercu = { ok: false, texte: x.message }; } })
      .finally(() => { st.busy = false; rendre(); });
  }
  /** « Confirmer ce prix » : l'écriture, le message du serveur (le même que dans la fiche produit). */
  function enregistrerPrix() {
    const e = st.t.edit; if (!e || !e.apercu || !e.apercu.ok || (e.apercu.perte > 0 && !e.aPerte)) { return; }
    ecrire(e.type === 'portion' ? 'portion' : 'prix', Object.assign(corpsPrix(e), e.aPerte ? { aPerte: true } : {}), d => d.message || `Prix de ${d.nom} : ${fE(d.prix)}.`,
      () => { st.t.edit = null; delete st.D.tarifs; delete st.D.caisse; R.tarifs(true); });
  }
  function enregistrerCompte() {
    const e = st.s.edit, D = st.D.stock; if (!e || !D) { return; }
    const s = D.produits.find(x => x.id === e.id); if (!s) { return; }
    ecrire('stock', { id: s.id, compte: String(e.val).trim().replace(',', '.'), confirme: 1, cle: e.cle, attendu: s.stock == null ? 0 : s.stock, attenduInit: s.initialise, attenduMouvement: s.mouvement },
      d => `Stock de ${d.nom} : ${fQ(d.stock)} (avant ${d.avant == null ? 'jamais compté' : fQ(d.avant)}).`, () => { st.s.fait = s.id; st.s.edit = null; delete st.D.caisse; R.stock(true); });
  }

  /** Déclarer une perte : le produit, la quantité, la raison ; une clé d'opération (jamais renvoyée en aveugle). */
  function enregistrerPerte() {
    const d = st.w.decl; if (!d) { return; }
    ecrire('perte', { id: +d.id, quantite: String(d.q).trim().replace(',', '.'), raison: d.raison, commentaire: String(d.com || '').trim(), cle: d.cle },
      x => `Perte enregistrée dans TF Buddy : ${fQ(x.quantite)} × ${x.nom} (${x.raison}).`,
      () => { st.w.decl = null; Object.keys(st.D).filter(k => k.startsWith('pertes|') || k === 'perteProduits' || k === 'stock' || k.startsWith('mv|')).forEach(k => delete st.D[k]); R.pertes(true); });
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────────────────────── */
  function geste(ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a)) { return; }
    const act = a.dataset.act, id = a.dataset.id != null ? +a.dataset.id : null, v = a.dataset.v;
    if (act === 'fermer-fond') { if (ev.target === a) { st.mo = null; rendre(); } return; }
    if (a.tagName === 'LABEL' || a.tagName === 'INPUT') { return; }
    ev.preventDefault();
    // En lecture (le téléphone) : changer d'onglet, filtrer, relire, se connecter ; rien d'autre.
    if (st.lecture && !['onglet', 'relire', 'tfb-connecter', 'cfiltre'].includes(act)) { return; }
    switch (act) {
      case 'fermer': st.mo = null; rendre(); break;
      case 'relire': st.D = {}; st.err = {}; rendre(); charger(true); break;
      case 'tfb-connecter': C.connecter(() => { st.D = {}; st.err = {}; st.msg = null; rendre(); charger(true); }); break;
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
      case 'cout': { const p = (st.D.tarifs.produits || []).find(x => x.id === id); st.mo = { type: 'cout', id, nom: p ? p.nom : '' }; rendre(); R.fiche(id); R.cout(id); break; }
      case 'srec-pdf': doc({ type: 'sous-recette', id }); break;
      // Recalculer les coûts (lot 4) : la confirmation, puis l'écriture ; les tarifs sont relus.
      case 'recalc': st.t.recalc = true; st.msg = null; rendre(); break;
      case 'recalc-annuler': st.t.recalc = false; rendre(); break;
      case 'recalc-ok': ecrire('recalculer', { confirme: 1 }, d => `Coûts des recettes recalculés dans TF Buddy${d.n != null ? ' (' + d.n + ' ' + pl(d.n, 'recette', 'recettes') + ')' : ''} ; les tarifs sont relus.`,
        () => { st.t.recalc = false; Object.keys(st.D).filter(x => x === 'tarifs' || x.startsWith('cout|') || x.startsWith('fiche|')).forEach(x => delete st.D[x]); R.tarifs(true); }); break;
      // La liste des prix : un formulaire (public, langue, date, catégories), comme le panel ; avant le 04/12/2026 le PDF ne
      // partait qu'au magasin et pour une catégorie au plus (erreur 4 de l'audit).
      // Les entreprises d'abord et par défaut, comme le panel (manage.twig, ProductRepository::getPriceList : type b2b ; audit
      // fonctionnel du 04/12/2026, part 5, différent 6).
      case 'tarifs-pdf': { const p = st.t.cat && st.D.tarifs ? (st.D.tarifs.produits.find(x => x.categorie === st.t.cat) || {}).idCat : null; st.mo = { type: 'pdf', public: 'b2b', sansdate: false, cats: p ? [p] : null }; rendre(); break; }
      case 'pdf-public': st.mo.public = v; rendre(); break;
      // Les numéros cochés partent toujours, toutes cochées comprises (le défaut), comme au panel : TF Buddy rend 404 à une
      // liste vide (audit fonctionnel du 04/12/2026, part 5, bloquant 1 : l'original, IT, PL et « sans date »).
      case 'pdf-ouvrir': { const m = st.mo, D = st.D.tarifs; const ids = m.cats || catsPdf(D).map(c => c[0]);
        st.mo = null; rendre();
        doc(Object.assign({ type: 'tarifs', lang: st.lang, public: m.public, categories: ids.join(',') }, m.sansdate ? { sansdate: 1 } : { date: (D && D.date) || AUJ() })); break; }
      case 'allergenes-pdf': doc({ type: 'allergenes' }); break;
      case 'fiche-pdf': doc({ type: 'fiche', id }); break;
      case 'pourquoi': st.c.filtre = 'tous'; st.c.ouvert = id; st.c.q = ''; allerOnglet('caisse'); R.detail(id); break;
      // En caisse.
      case 'cfiltre': st.c.filtre = v; rendre(); break;
      case 'cdet': st.c.ouvert = st.c.ouvert === id ? null : id; rendre(); if (st.c.ouvert) { R.detail(id); } break;
      case 'vers-tarifs': st.t.q = a.dataset.q || ''; st.t.filtre = 'tous'; st.t.cat = ''; allerOnglet('tarifs'); break;
      case 'vers-stock': st.s.q = a.dataset.q || ''; st.s.filtre = 'tous'; st.s.vue = 'stock'; allerOnglet('stock'); break;
      // Périodes.
      case 'pfiltre': st.p.filtre = v; rendre(); break;
      case 'prec': st.p.rec = v; rendre(); break;
      case 'periode-pdf': doc({ type: 'periode', id }); break;
      case 'periodes-pdf': if (st.p.coches.length) { doc({ type: 'periodes', ids: st.p.coches.join(',') }); } break;
      // Stock.
      case 'svue': st.s.vue = v; st.s.edit = null; rendre(); charger(false); break;
      case 'sfiltre': st.s.filtre = v; rendre(); break;
      case 'compter': { const s = (st.D.stock.produits || []).find(x => x.id === id); st.s.edit = { id, val: s && s.stock != null ? String(s.stock) : '', conf: false, cle: cleUnique() }; st.msg = null; rendre();
        const i = st.el.querySelector('#pdt-compte'); if (i) { i.focus(); i.select(); } break; }
      case 'compte-annuler': st.s.edit = null; rendre(); break;
      case 'compte-ok': enregistrerCompte(); break;
      case 'ssens': st.s.sens = v; mvDuDebut(); break;
      case 'mv-csv': doc(Object.assign({ type: 'mouvements' }, filtresMv())); break;
      case 'mv-det': st.s.ouvert = st.s.ouvert === v ? null : v; rendre(); break;
      case 'mv-suiv': st.s.pile.push(st.s.curseur); st.s.curseur = v; st.s.ouvert = null; rendre(); R.mouvements(); break;
      case 'mv-prec': st.s.curseur = st.s.pile.pop() || ''; st.s.ouvert = null; rendre(); R.mouvements(); break;
      case 'mv-tous': st.s.produit = null; st.s.produitNom = ''; mvDuDebut(); break;
      case 'vers-mv': { const s = (st.D.stock.produits || []).find(x => x.id === id); st.s.vue = 'mouvements'; st.s.produit = id; st.s.produitNom = s ? s.nom : ''; st.s.edit = null; mvDuDebut(); break; }
      // Pertes.
      case 'wper': { const j = AUJ(); if (v === 'jour') { st.w.du = j; st.w.au = j; } else if (v === 'mois') { st.w.du = premierDuMois(j); st.w.au = j; } else if (v === 'avant') { [st.w.du, st.w.au] = moisAvant(j); } else { st.w.du = joursAvant(j, 6); st.w.au = j; } rendre(); R.pertes(); break; }
      case 'wfiltre': st.w.filtre = v; rendre(); break;
      case 'wtri': if (st.w.tri === v) { st.w.sens = -st.w.sens; } else { st.w.tri = v; st.w.sens = v === 'nom' ? 1 : -1; } rendre(); break;
      case 'pertes-pdf': doc({ type: v, du: st.w.du, au: st.w.au }); break;
      case 'declarer': st.w.decl = { id: '', q: '', raison: '', com: '', cle: cleUnique() }; st.msg = null; rendre(); R.perteProduits(true); break;
      case 'decl-annuler': st.w.decl = null; rendre(); break;
      case 'decl-ok': enregistrerPerte(); break;
    }
  }
  function saisie(ev) {
    const t = ev.target, c = t.dataset && t.dataset.champ, change = ev.type === 'change', val = t.value;
    // Un champ de texte retiré par le rendu reçoit encore son « change » : seul « input » le lit.
    if (change && t.id && /^pdt-(tq|cq|sq|pq|wq|prix|compte|dq|dcom)$/.test(t.id)) { return; }
    if (t.id === 'pdt-pq') { st.p.q = val; rendre(); return; }
    if (t.id === 'pdt-wq') { st.w.q = val; rendre(); return; }
    if (t.id === 'pdt-mq') { if (change) { st.s.mq = val.trim(); st.s.mqTape = null; mvDuDebut(); } else { st.s.mqTape = val; } return; }
    if (t.id === 'pdt-dq' && st.w.decl) { st.w.decl.q = val; rendreSansPerdre(); return; }
    if (t.id === 'pdt-dcom' && st.w.decl) { st.w.decl.com = val; rendreSansPerdre(); return; }
    if (t.id === 'pdt-tq') { st.t.q = val; rendre(); return; }
    if (t.id === 'pdt-cq') { st.c.q = val; rendre(); return; }
    if (t.id === 'pdt-sq') { st.s.q = val; rendre(); return; }
    if (t.id === 'pdt-prix' && st.t.edit) { st.t.edit.val = val; if (st.t.edit.apercu) { delete st.t.edit.apercu; delete st.t.edit.aPerte; rendre(); } return; }
    if (t.id === 'pdt-compte' && st.s.edit) { saisieCompte(val); return; }
    if (!c) { return; }
    switch (c) {
      case 'tcat': st.t.cat = val; rendre(); break;
      case 'tdate': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val)) { st.t.date = val === AUJ() ? null : val; st.t.edit = null; delete st.D.tarifs; rendre(); R.tarifs(true); } break;
      case 'pdf-sansdate': if (st.mo) { st.mo.sansdate = t.checked; rendre(); } break;
      case 'pdf-cat': if (st.mo) { const tous = catsPdf(st.D.tarifs).map(c => c[0]), id = +t.dataset.id; let L = st.mo.cats || tous.slice();
        L = t.checked ? [...new Set(L.concat(id))] : L.filter(x => x !== id); st.mo.cats = L; rendre(); } break;
      case 'pcoche': { const id = +t.dataset.id; st.p.coches = t.checked ? [...new Set(st.p.coches.concat(id))] : st.p.coches.filter(x => x !== id); rendre(); break; }
      case 'sraison': st.s.raison = val; mvDuDebut(); break;
      case 'dprod': if (st.w.decl) { st.w.decl.id = val; rendre(); } break;
      case 'draison': if (st.w.decl) { st.w.decl.raison = val; rendre(); } break;
      case 'tperte': if (st.t.edit) { st.t.edit.aPerte = t.checked; rendre(); } break;
      case 'sconf': if (st.s.edit) { st.s.edit.conf = t.checked; rendre(); } break;
      case 'sdu': case 'sau': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val)) { st.s[c === 'sdu' ? 'du' : 'au'] = val; if (st.s.du > st.s.au) { [st.s.du, st.s.au] = [st.s.au, st.s.du]; } mvDuDebut(); } break;
      case 'stype': st.s.type = val; mvDuDebut(); break;
      case 'wdu': case 'wau': if (change && /^\d{4}-\d{2}-\d{2}$/.test(val)) { st.w[c === 'wdu' ? 'du' : 'au'] = val; if (st.w.du > st.w.au) { [st.w.du, st.w.au] = [st.w.au, st.w.du]; } rendre(); R.pertes(); } break;
    }
  }
  /** Le bouton « Enregistrer » d'une déclaration suit la saisie sans re-rendre à chaque lettre (le champ garde la main). */
  function rendreSansPerdre() { rendre(); }
  function touche(ev) {
    if (ev.key === 'Enter' && ev.target.id === 'pdt-mq') { ev.preventDefault(); st.s.mq = ev.target.value.trim(); st.s.mqTape = null; mvDuDebut(); return; }
    if (ev.key === 'Enter' && ev.target.id === 'pdt-prix') { ev.preventDefault(); apercuPrix(); }
    if (ev.key === 'Escape' && (st.t.edit || st.s.edit || st.mo || st.w.decl || st.t.recalc)) { st.t.edit = null; st.s.edit = null; st.mo = null; st.w.decl = null; st.t.recalc = false; rendre(); }
  }

  window.DashProduits = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onOnglet = o.onOnglet || st.onOnglet;
      const lecture = !!o.lecture;
      if (lecture !== st.lecture) { st.lecture = lecture; st.mo = null; st.t.edit = null; st.s.edit = null; st.w.decl = null; st.t.recalc = false; st.c.ouvert = null; }
      if (!st.el || st.shop !== String(shop)) {
        const j = AUJ();
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, mo: null, t: { q: '', cat: '', filtre: 'tous', edit: null, date: null, recalc: false }, c: { q: '', filtre: 'non', ouvert: null }, p: { filtre: 'encours', coches: [], q: '', rec: 'toutes' },
          s: { vue: 'stock', q: '', filtre: 'tous', edit: null, du: joursAvant(j, 6), au: j, sens: 'all', type: '', mq: '', mqTape: null, raison: '', produit: null, produitNom: '', pile: [], curseur: '', ouvert: null },
          w: { du: premierDuMois(j), au: j, filtre: 'tous', decl: null, q: '', tri: 'valeur', sens: -1 } });
        if (st.w.du === st.w.au) { [st.w.du, st.w.au] = moisAvant(j); }
        st.el = document.createElement('div'); st.el.className = 'pdt-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('input', saisie); st.el.addEventListener('change', saisie); st.el.addEventListener('keydown', touche);
        // Échap ferme la fiche d'un produit ou la Liste des prix même quand le focus a quitté le module au rendu
        // (05/12/2026, audit complet, part 5, B4) ; un document ouvert par-dessus (.doc-modale) garde son Échap.
        document.addEventListener('keydown', ev => {
          if (ev.key !== 'Escape' || !st.mo || !st.el || !st.el.isConnected || st.el.contains(ev.target) || document.querySelector('.doc-modale')) { return; }
          touche(ev);
        });
      }
      const M = miens();
      const onglet = o.intention && M.includes(o.intention.onglet) ? o.intention.onglet : M.includes(o.onglet) ? o.onglet : (M.includes(st.onglet) ? st.onglet : 'tarifs');
      if (onglet !== st.onglet) { st.msg = null; st.mo = null; st.t.edit = null; st.s.edit = null; st.w.decl = null; }
      st.onglet = onglet;
      rendre(); charger(false);
      return st.el;
    },
    relire() { if (st.el) { st.D = {}; st.err = {}; rendre(); charger(true); } },
    onglets: () => ONGLETS.slice(),
  };
})();
