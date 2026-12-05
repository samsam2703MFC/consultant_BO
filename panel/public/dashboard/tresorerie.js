/* Dashboard magasin › Trésorerie — le plan de trésorerie d'un magasin (14/11/2026).
 *
 * Le modèle : « Plan de trésorerie — L'Atelier By » (Sombreffe, tiré de son fichier Excel), repris écran pour écran :
 * le plan semaine par semaine, les fournisseurs, les paiements récurrents, le mode d'emploi — et la routine du
 * dimanche soir (le solde réel lu dans la banque, l'écart, les quatre semaines à venir, la décision).
 *
 * Ce que le modèle faisait retaper, le module le reprend tout seul (src/tresorerie.php) :
 *   - l'année passée : le CA de la même semaine un an plus tôt ;
 *   - le budget validé : le CA budget de chaque semaine (le mois réparti au profil de l'an passé), les taux de
 *     matière et de personnel, les postes de charges (les paiements proposés d'un plan neuf) ;
 *   - ce qui a été fait : le CA réel de chaque semaine close remplace la prévision.
 * L'onglet « Budget & étude » (lecture seule) les met côte à côte, mois par mois, avec l'étude de marché, les charges du
 * budget et le P&L réel, et règle la base des ventes prévues.
 *
 * Une page autonome, sans compilation : `window.DashTresorerie.mount(el, {shop, apiBase, nomShop})`. Le plan est
 * enregistré au serveur (un par magasin, avec sa version) quelques instants après chaque saisie.
 */
(function () {
  'use strict';

  const DAY = 86400000;
  const CATS = ['Gérant', 'Personnel', 'Frais fixes', 'Crédits & leasing', 'TVA & ONSS', 'Remboursement dettes', 'Investissements'];
  const FREQS = ['Chaque semaine', 'Chaque mois', 'Chaque trimestre'];
  const MO = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const MOL = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const FENETRES = ['8 semaines', '13 semaines', 'Tout'];
  const SEUIL_ECART = 500;   // € : au-delà, un écart réel − prévu se cherche avant lundi

  /* --- formats ------------------------------------------------------------------------------------------------- */
  const nf0 = new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 });
  const n = v => (v == null || isNaN(v)) ? '' : nf0.format(Math.round(v)).replace('-', '−');
  const eur = v => (v == null || isNaN(v)) ? '—' : n(v) + ' €';
  const pct = v => (v == null || !isFinite(v)) ? '—' : (v * 100).toFixed(1).replace('.', ',').replace('-', '−') + ' %';
  const pctS = v => { if (v == null || !isFinite(v)) { return '—'; } const r = Math.round(v * 1000) / 10; return (r > 0 ? '+ ' : (r < 0 ? '− ' : '')) + Math.abs(r).toFixed(1).replace('.', ',') + ' %'; };
  // Un taux arrondi à l'euro (l'estimation d'un fournisseur) dépasse son plafond de quelques centimes : ce n'est pas un dépassement.
  const audela = (v, plafond) => v > plafond + 0.0005;
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  let compteur = 0;
  const uid = () => 'k' + Date.now().toString(36) + (compteur++).toString(36);
  const msDe = s => Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10));
  const isoDe = t => new Date(t).toISOString().slice(0, 10);
  const dm = t => { const d = new Date(t); return String(d.getUTCDate()).padStart(2, '0') + '/' + String(d.getUTCMonth() + 1).padStart(2, '0'); };
  const dLong = t => { const d = new Date(t); return d.getUTCDate() + ' ' + MOL[d.getUTCMonth()] + ' ' + d.getUTCFullYear(); };
  const dCourt = t => { const d = new Date(t); return d.getUTCDate() + ' ' + MO[d.getUTCMonth()]; };
  const jourUTC = () => { const t = new Date(); return Date.UTC(t.getFullYear(), t.getMonth(), t.getDate()); };
  const isoWeek = t => {
    const j = (new Date(t).getUTCDay() + 6) % 7, th = t + (3 - j) * DAY, y = new Date(th).getUTCFullYear();
    const j4 = Date.UTC(y, 0, 4), j4d = (new Date(j4).getUTCDay() + 6) % 7, premJ = j4 - j4d * DAY + 3 * DAY;
    return 1 + Math.round((th - premJ) / (7 * DAY));
  };
  /** Un nombre tapé : espaces, €, %, virgule et signe moins typographique admis. Vide → null ; illisible → undefined.
   *  À la belge (05/12/2026, audit complet, part 3, B3 : « 1.234,56 » devenait 1,234) : avec une virgule, elle est la
   *  décimale et les points des milliers ; sans virgule, « 1.234 » vaut 1 234 et « 1234.56 » garde son point décimal. */
  const lireNombre = t => {
    let s = String(t).trim().replace(/[\s\u00a0\u2009\u202f€%]/g, '').replace(/^\u2212/, '-');
    if (s === '') { return null; }
    if (s.indexOf(',') >= 0) { if (!/^-?\d{1,3}(\.\d{3})*,\d*$|^-?\d+,\d*$/.test(s)) { return undefined; } s = s.replace(/\./g, '').replace(',', '.'); }
    else if (/^-?[1-9]\d{0,2}(\.\d{3})+$/.test(s)) { s = s.replace(/\./g, ''); }
    return /^-?(\d+\.?\d*|\.\d+)$/.test(s) ? parseFloat(s) : undefined;
  };
  /** L'état d'un cash (§7.13, une échelle et ses mots) : découvert --stop, sous le coussin --prize, au-dessus --green. */
  const etatCash = (v, coussin) => v < 0 ? { sig: 'stop', mot: 'découvert' } : (v < coussin ? { sig: 'prize', mot: 'sous le coussin' } : { sig: 'ok', mot: 'au-dessus du coussin' });
  const pl = (k, s, p) => k + ' ' + (k > 1 ? p : s);
  const clone = o => JSON.parse(JSON.stringify(o));
  const objet = v => (v && typeof v === 'object' && !Array.isArray(v)) ? v : {};
  const liste = v => Array.isArray(v) ? v : [];

  /* --- le calcul (le modèle, à l'identique, sur les semaines du serveur) ------------------------------------------- */

  /** Les semaines du plan : celles des repères du serveur, dans l'ordre, chacune avec son lundi et ses repères. */
  function semaines(R) {
    return R.semaines.map((s, i) => {
      const t = msDe(s.du), d = new Date(t);
      return { i, du: s.du, ms: t, dimanche: t + 6 * DAY, date: d.getUTCDate(), mois: d.getUTCMonth(), annee: d.getUTCFullYear(),
        sdm: Math.floor((d.getUTCDate() - 1) / 7) + 1, iso: isoWeek(t), ref: s };
    });
  }

  /** La base d'une semaine à venir : le budget validé ou l'année passée (+ la croissance choisie), l'un à défaut de l'autre. */
  function baseVente(ref, d) {
    const b = ref.budget != null ? { v: +ref.budget, src: 'budget' } : null;
    const a = ref.n1 != null ? { v: +ref.n1 * (1 + (+d.croissance || 0) / 100), src: 'n1' } : null;
    return d.base === 'n1' ? (a || b) : (b || a);
  }

  /** Un paiement récurrent tombe-t-il cette semaine ? (« semaine du mois » 1 à 4 : la 1 est celle du premier lundi.) */
  function paieLaSemaine(p, w) {
    const a = +p.montant || 0; if (!a) { return 0; }
    let oui = p.freq === 'Chaque semaine' || (p.freq === 'Chaque mois' && +p.sem === w.sdm) || (p.freq === 'Chaque trimestre' && +p.sem === w.sdm && (w.mois + 1) % 3 === 1);
    const s = p.debut ? msDe(p.debut) : null, e = p.fin ? msDe(p.fin) : null;
    if (s != null && s > w.ms + 6 * DAY) { oui = false; }
    if (e != null && e < w.ms) { oui = false; }
    return oui ? a : 0;
  }

  function calcul(d, R, auj) {
    const W = semaines(R), N = W.length;
    const anT = W[N - 1].annee, deT = Date.UTC(anT, 0, 1);
    const ventes = [], genre = [], base = [];
    W.forEach((w, i) => {
      const r = w.ref, b = baseVente(r, d), saisi = d.ventes[w.du];
      base[i] = b;
      if (r.complet && r.realise != null) { ventes[i] = +r.realise; genre[i] = 'reel'; }
      else if (saisi != null) { ventes[i] = +saisi; genre[i] = 'saisi'; }
      else if (b) { ventes[i] = Math.round(b.v); genre[i] = b.src; }
      else { ventes[i] = 0; genre[i] = 'vide'; }
    });
    const cats = {}; CATS.forEach(k => { cats[k] = Array(N).fill(0); });
    const payTot = d.paiements.map(p => { let t = 0; if (!cats[p.cat]) { return 0; } W.forEach((w, i) => { const a = paieLaSemaine(p, w); cats[p.cat][i] += a; t += a; }); return t; });
    // L'estimation d'une semaine sans montant tapé (14/11/2026) : un % des ventes prévues, ou un montant fixe par semaine.
    const estime = (s, i) => s.mode === 'fixe' ? (+s.fixe || 0) : (+s.pct || 0) * ventes[i];
    const supEst = d.fournisseurs.map(s => W.map((w, i) => s.montants[w.du] == null ? estime(s, i) : null));
    const march = W.map((w, i) => { let fixe = 0, p = 0; d.fournisseurs.forEach(s => { const a = s.montants[w.du]; if (a != null) { fixe += +a; } else if (s.mode === 'fixe') { fixe += +s.fixe || 0; } else { p += (+s.pct || 0); } }); return fixe + Math.round(p * ventes[i]); });
    const supReel = W.map(w => d.fournisseurs.reduce((t, s) => t + (s.montants[w.du] == null ? 0 : +s.montants[w.du]), 0));
    const supTot = d.fournisseurs.map(s => { let fixe = 0, es = 0; W.forEach((w, i) => { if (s.montants[w.du] != null) { fixe += +s.montants[w.du]; } else if (s.mode === 'fixe') { fixe += +s.fixe || 0; } else { es += ventes[i]; } }); return fixe + Math.round((+s.pct || 0) * es); });
    const ponct = W.map(w => +d.ponct[w.du] || 0);
    const reel = W.map(w => d.reel[w.du] == null ? null : +d.reel[w.du]);
    // Un montant saisi dans le plan pour UNE semaine (double-clic, 14/11/2026) remplace le calcul de cette semaine-là
    // seulement ; le paiement récurrent et les fournisseurs restent ce qu'ils sont pour les autres semaines.
    const forces = objet(d.forces), force = (ligne, i) => { const m = forces[ligne]; return m && m[W[i].du] != null ? +m[W[i].du] : null; };
    const marchCalc = march.slice(), catsCalc = {};
    CATS.forEach(k => { catsCalc[k] = cats[k].slice(); W.forEach((w, i) => { const f = force(k, i); if (f != null) { cats[k][i] = f; } }); });
    W.forEach((w, i) => { const f = force('march', i); if (f != null) { march[i] = f; } });
    const totdec = W.map((w, i) => march[i] + CATS.reduce((t, k) => t + cats[k][i], 0) + ponct[i]);
    const solde = W.map((w, i) => ventes[i] - totdec[i]);
    const debut = [], fin = [], ecart = [];
    W.forEach((w, i) => {
      debut[i] = i === 0 ? (+d.startCash || 0) : (reel[i - 1] != null ? reel[i - 1] : fin[i - 1]);
      fin[i] = debut[i] + solde[i];
      ecart[i] = reel[i] == null ? null : reel[i] - fin[i];
    });
    const tA = arr => arr.reduce((t, v, i) => W[i].ms >= deT ? t + (+v || 0) : t, 0);
    const tAn = (arr, pred) => { let s = 0, k = 0; W.forEach((w, i) => { if (w.ms >= deT && pred(i)) { s += +arr[i]; k++; } }); return { s, k }; };
    const bas = Math.min(...fin), basIdx = fin.indexOf(bas);
    const coussin = +d.coussin || 0;
    const sous = fin.filter(v => v < coussin).length;
    const cur = Math.floor((auj - W[0].ms) / (7 * DAY));
    const dernierDim = Math.min(N - 1, Math.floor((auj - W[0].dimanche) / (7 * DAY)));
    const oublies = W.filter((w, i) => w.dimanche < auj && reel[i] == null).length;
    const sA = tA(ventes);
    const nbA = W.filter(w => w.ms >= deT).length;
    const budA = tAn(W.map(w => w.ref.budget), i => W[i].ref.budget != null), vBud = tAn(ventes, i => W[i].ref.budget != null);
    const n1A = tAn(W.map(w => w.ref.n1), i => W[i].ref.n1 != null), vN1 = tAn(ventes, i => W[i].ref.n1 != null);
    return { W, N, anT, deT, ventes, genre, base, cats, catsCalc, payTot, supEst, march, marchCalc, force, supReel, supTot, ponct, reel, totdec, solde, debut, fin, ecart,
      tA, bas, basIdx, sous, cur, dernierDim, oublies, coussin, nbA,
      budA: budA.k ? budA.s : null, budK: budA.k, vBud: vBud.s, n1A: n1A.k ? n1A.s : null, n1K: n1A.k, vN1: vN1.s,
      matPct: sA ? tA(march) / sA : 0, persPct: sA ? (tA(cats['Gérant']) + tA(cats['Personnel'])) / sA : 0,
      sansBase: genre.filter((g, i) => g === 'vide' && !W[i].ref.complet).length };
  }

  /** Les ventes du plan, mois par mois : chaque semaine répartie sur ses sept jours. */
  function ventesParMois(C) {
    const out = {};
    C.W.forEach((w, i) => { for (let k = 0; k < 7; k++) { const t = new Date(w.ms + k * DAY); const ym = t.getUTCFullYear() + '-' + String(t.getUTCMonth() + 1).padStart(2, '0'); out[ym] = (out[ym] || 0) + C.ventes[i] / 7; } });
    return out;
  }

  /* --- un plan neuf, d'après le budget et l'année passée ------------------------------------------------------------ */

  function catDe(c) {
    const t = (c.categorie + ' ' + c.poste).toLowerCase();
    if (/personnel|salaire|r[ée]mun|main.d|[ée]quipe/.test(t)) { return 'Personnel'; }
    if (/leasing|cr[ée]dit|emprunt|financ/.test(t)) { return 'Crédits & leasing'; }
    if (/tva|onss|imp[ôo]t|taxe/.test(t)) { return 'TVA & ONSS'; }
    return 'Frais fixes';
  }
  const SEM_CAT = { 'Personnel': 1, 'Frais fixes': 2, 'Crédits & leasing': 4, 'TVA & ONSS': 3 };

  /**
   * Un plan neuf : la base des ventes (le budget s'il couvre au moins la moitié des semaines que l'année passée
   * couvre, sinon l'année passée), un coussin de 40 % d'une semaine de ventes, la matière du budget en plafond et en
   * estimation des fournisseurs, un paiement mensuel par poste de charges du budget (hors matière et amortissements),
   * et rien d'inventé : le solde de départ, la TVA, l'ONSS et les dettes restent à saisir.
   */
  function defauts(R, debut) {
    const W = semaines(R);
    const nb = W.filter(w => w.ref.budget != null).length, nn = W.filter(w => w.ref.n1 != null).length;
    const d = { v: 2, debut, base: nb > 0 && nb >= nn / 2 ? 'budget' : 'n1', croissance: 0, startCash: null, coussin: 5000, plafond: 0.4,
      ventes: {}, ponct: {}, reel: {}, fournisseurs: [], paiements: [], hors: [] };
    const bases = W.map(w => { const b = baseVente(w.ref, d); return b ? b.v : null; }).filter(v => v != null && v > 0).sort((a, b) => a - b);
    const med = bases.length ? bases[Math.floor(bases.length / 2)] : 0;
    const moy = bases.length ? bases.reduce((a, b) => a + b, 0) / bases.length : 0;
    if (med > 0) { d.coussin = Math.max(500, Math.round(0.4 * med / 500) * 500); }
    const T = R.taux || {};
    const mat = T.matiere > 0 ? T.matiere / 100 : 0.4;
    d.plafond = +mat.toFixed(3);
    d.fournisseurs = [{ id: uid(), nom: 'Tous fournisseurs', mode: 'pct', pct: +mat.toFixed(3), fixe: 0, montants: {} }];
    const moisCA = moy * 52 / 12;
    const src = d.base === 'budget' ? 'budget validé' : 'année passée';
    if (moisCA > 0) {
      const postes = liste(R.charges).filter(c => !c.matiere && !/amortis/i.test(c.poste + ' ' + c.categorie));
      postes.forEach(c => {
        const cat = catDe(c);
        d.paiements.push({ id: uid(), libelle: c.poste || c.categorie, cat, montant: Math.round(c.pct / 100 * moisCA / 10) * 10, freq: 'Chaque mois', sem: SEM_CAT[cat] || 3, debut: '', fin: '',
          note: `Budget : ${String(c.pct).replace('.', ',')} % du CA (${eur(moisCA)} par mois en moyenne, ${src}). Remplace-le par le montant réel.` });
      });
      if (!d.paiements.some(p => p.cat === 'Personnel') && T.personnel > 0) {
        d.paiements.unshift({ id: uid(), libelle: 'Paie du personnel', cat: 'Personnel', montant: Math.round(T.personnel / 100 * moisCA / 100) * 100, freq: 'Chaque mois', sem: 1, debut: '', fin: '',
          note: `Cible personnel du réseau : ${String(T.personnel).replace('.', ',')} % du CA (${eur(moisCA)} par mois en moyenne). Remplace-le par ta paie réelle.` });
      }
    }
    d.paiements.unshift({ id: uid(), libelle: 'Rémunération du gérant', cat: 'Gérant', montant: 0, freq: 'Chaque mois', sem: 1, debut: '', fin: '',
      note: 'À fixer : ce que tu te verses. Quand le cash est court, c’est la première ligne qui s’ajuste.' });
    d.hors = [
      { id: uid(), libelle: 'Factures fournisseurs impayées', montant: null, note: 'Ce qui reste dû aujourd’hui, hors échéancier déjà dans le plan.' },
      { id: uid(), libelle: 'ONSS, TVA, précompte : arriérés', montant: null, note: 'À demander au comptable.' }
    ];
    return d;
  }

  /** Un plan relu : les tables par semaine en objets, les listes en listes, chaque ligne avec son identifiant. */
  function normaliser(p) {
    const d = clone(objet(p));
    d.v = 2;
    ['ventes', 'ponct', 'reel'].forEach(k => { d[k] = objet(d[k]); });
    d.fournisseurs = liste(d.fournisseurs).map(s => ({ id: s.id || uid(), nom: s.nom || '', mode: s.mode === 'fixe' ? 'fixe' : 'pct', pct: +s.pct || 0, fixe: +s.fixe || 0, montants: objet(s.montants) }));
    d.paiements = liste(d.paiements).map(p2 => ({ id: p2.id || uid(), libelle: p2.libelle || '', cat: CATS.includes(p2.cat) ? p2.cat : 'Frais fixes', montant: +p2.montant || 0,
      freq: FREQS.includes(p2.freq) ? p2.freq : 'Chaque mois', sem: p2.sem == null ? null : +p2.sem, debut: p2.debut || '', fin: p2.fin || '', note: p2.note || '' }));
    d.hors = liste(d.hors).map(h => ({ id: h.id || uid(), libelle: h.libelle || '', montant: h.montant == null ? null : +h.montant, note: h.note || '' }));
    if (d.base !== 'n1') { d.base = 'budget'; }
    d.croissance = +d.croissance || 0;
    // Les montants saisis semaine par semaine : { ligne (« march » ou une catégorie) : { lundi : montant } }.
    const fo = {};
    Object.entries(objet(d.forces)).forEach(([k, m]) => { if (k === 'march' || CATS.includes(k)) { const x = {}; Object.entries(objet(m)).forEach(([du, v]) => { if (v != null && isFinite(+v)) { x[du] = +v; } }); if (Object.keys(x).length) { fo[k] = x; } } });
    d.forces = fo;
    return d;
  }

  /* --- l'état (un par magasin) et le serveur ---------------------------------------------------------------------- */

  const ETATS = {};
  let E = null;            // l'état du magasin monté
  let racine = null;       // l'élément où le module se dessine
  let ctx = { apiBase: '../api/cockpit', nomShop: '' };

  function nouvelEtat(shop) {
    return { shop, data: null, R: null, version: 0, majLe: null, neuf: true, debut: null, err: null, lecture: false,
      onglet: 'plan', fen: '13 semaines', B: null, errB: null, lectB: false, anB: null, decal: null, brouillon: null, annule: false, fmt: {},
      sale: false, envoi: false, reEnvoi: false, errEnr: null, conflit: null, enrA: null, minuteur: null, rendu: null };
  }

  function appel(path, opts) {
    return fetch(ctx.apiBase + path, Object.assign({ headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, credentials: 'same-origin' }, opts || {}))
      .then(r => r.json().catch(() => ({})).then(j => {
        if (r.ok) { return j; }
        const e = new Error((j && j.error) || ('HTTP ' + r.status)); e.status = r.status; e.corps = j; throw e;
      }));
  }

  function charger(force) {
    const S = E; if (!S || S.lecture) { return; }
    S.lecture = true; S.err = null; rendre();
    const garderSaisies = S.data && (S.sale || S.envoi);
    appel('/tresorerie/plan?shop=' + encodeURIComponent(S.shop)).then(p => {
      if (!garderSaisies) {
        S.version = p.version || 0; S.majLe = p.majLe || null;
        S.data = p.plan ? normaliser(p.plan) : null; S.neuf = !p.plan;
        S.debut = p.plan ? p.plan.debut : p.debutPropose;
      }
      return appel('/tresorerie/references?shop=' + encodeURIComponent(S.shop) + '&debut=' + encodeURIComponent(S.debut) + '&_cache=600' + (force ? '&rafraichir=1' : ''));
    }).then(R => {
      if (R.debut !== S.debut) { throw new Error('repères lus pour un autre premier lundi (' + R.debut + ')'); }
      S.R = R;
      if (!S.data) { S.data = defauts(R, S.debut); S.neuf = true; }
      chargerBudget(force);
    }).catch(e => { S.err = e.message; }).finally(() => { S.lecture = false; rendre(); });
  }

  /** Le budget, l'étude, les charges et le P&L du magasin (onglet « Budget & étude ») : une lecture à part, gardée. */
  function chargerBudget(force) {
    const S = E; if (!S || S.lectB || !S.debut) { return; }
    S.lectB = true; S.errB = null;
    const debut = S.debut;
    appel('/tresorerie/budget?shop=' + encodeURIComponent(S.shop) + '&debut=' + encodeURIComponent(debut) + '&_cache=600' + (force ? '&rafraichir=1' : ''))
      .then(B => { if (S.debut === debut) { S.B = B; } })
      .catch(e => { S.errB = e.message; })
      .finally(() => { S.lectB = false; if (E === S && S.onglet === 'budget') { rendre(); } });
  }

  /** Une saisie : le plan change, l'écran se redessine, l'enregistrement part un instant plus tard. */
  function maj(fn) {
    const S = E; if (!S || !S.data) { return; }
    const d = clone(S.data); fn(d); S.data = d; S.sale = true;
    clearTimeout(S.minuteur); S.minuteur = setTimeout(enregistrer, 700);
    planifierRendu();
  }

  function enregistrer() {
    const S = E; if (!S || !S.sale || S.conflit) { return; }
    if (S.envoi) { S.reEnvoi = true; return; }
    S.envoi = true; S.sale = false; S.errEnr = null; rendreEtat();
    const shop = S.shop;
    appel('/tresorerie/plan', { method: 'POST', body: JSON.stringify({ shop, version: S.version, donnees: S.data }) }).then(r => {
      S.version = r.version; S.majLe = r.majLe; S.neuf = false; S.enrA = new Date();
    }).catch(e => {
      if (e.status === 409) { S.conflit = e.corps || {}; } else { S.errEnr = e.message; S.sale = true; }
    }).finally(() => {
      S.envoi = false;
      if (S.reEnvoi) { S.reEnvoi = false; enregistrer(); }
      if (E === S) { if (S.conflit) { rendre(); } else { rendreEtat(); } }
    });
  }

  /* --- le dessin ---------------------------------------------------------------------------------------------------- */

  /** Un champ chiffré : ce qui s'affiche hors saisie, ce qu'on retrouve en cliquant, ce qu'on tape en cours. */
  function champ(cle, valeur, o) {
    o = o || {};
    const edit = o.edit || (v => v == null ? '' : String(v).replace('.', ','));
    const aff = o.aff || (v => v == null ? '' : n(v));
    E.fmt[cle] = edit(valeur);
    const enCours = E.brouillon && E.brouillon.cle === cle;
    return `<input class="${o.cls || 'tr-in'}" inputmode="decimal" data-trn="${esc(cle)}" value="${esc(enCours ? E.brouillon.texte : aff(valeur))}"${o.ph ? ` placeholder="${esc(o.ph)}"` : ''}${o.titre ? ` title="${esc(o.titre)}"` : ''}>`;
  }

  function rendre() {
    if (!racine || !E) { return; }
    clearTimeout(E.rendu); E.rendu = null;
    const a = document.activeElement;
    let garde = null;
    if (a && racine.contains(a) && a.dataset) {
      for (const at of ['trtxt', 'trsel', 'trdate']) { if (a.dataset[at] != null) { garde = { at: 'data-' + at, v: a.dataset[at], s: a.selectionStart }; break; } }
    }
    E.fmt = {};
    // Le défilement de côté des grilles survit au redessin (25/11/2026 : chaque saisie ramenait le tableau à gauche, loin
    // de la case tapée — une remarque, le × d'un paiement).
    // Les grilles défilent aussi de haut en bas dans leur fenêtre (tête collée, 26/11/2026) : la hauteur survit de même.
    // Un geste d'« À corriger » qui déplace la fenêtre de semaines repart de la gauche (E.defil0).
    const ongAvant = E.onglet, defil = [...racine.querySelectorAll('.tr-defil')].map(x => [x.scrollLeft, x.scrollTop]);
    racine.innerHTML = corps();
    if (E.onglet === ongAvant) { racine.querySelectorAll('.tr-defil').forEach((x, i) => { if (defil[i]) { if (!E.defil0) { x.scrollLeft = defil[i][0]; } x.scrollTop = defil[i][1]; } }); }
    E.defil0 = false;
    const X = extraActif(), ext = X && racine.querySelector('[data-trext]');
    if (ext && typeof X.rendre === 'function') {
      try { X.rendre(ext); } catch (e) { ext.innerHTML = `<div class="db-err">${esc(X.nom || X.cle)} : ${esc(e.message)}</div>`; }
    }
    if (E.brouillon) {
      const el = racine.querySelector(`[data-trn="${CSS.escape(E.brouillon.cle)}"]`);
      if (el) { el.focus(); try { el.select(); } catch (x) { /* champ sans sélection */ } } else { E.brouillon = null; }
    } else if (garde) {
      const el = racine.querySelector(`[${garde.at}="${CSS.escape(garde.v)}"]`);
      if (el) { el.focus(); try { if (garde.s != null) { el.setSelectionRange(garde.s, garde.s); } } catch (x) { /* select, date */ } }
    }
  }
  function planifierRendu() { if (E && !E.rendu) { E.rendu = setTimeout(rendre, 0); } }

  /**
   * L'enregistrement ne s'affiche plus quand tout va bien (14/11/2026 : « enlève Enregistré, Repartir de zéro, Importer,
   * Exporter ») ; il se dit quand une saisie n'a pas pu partir — sans quoi elle se perdrait en silence.
   */
  function bandeauEtat() {
    const S = E;
    return S.errEnr ? `<div class="db-err">Ta dernière saisie n’est pas enregistrée : ${esc(S.errEnr)}. <button type="button" class="tr-lien" data-tra="reessayer">Réessayer</button></div>` : '';
  }
  function rendreEtat() { const el = racine && racine.querySelector('[data-tretat]'); if (el) { el.innerHTML = bandeauEtat(); } }

  /**
   * Les onglets prêtés par la page hôte (22/11/2026, Sam : « mettre les Frais dans la Trésorerie pour gagner de la place
   * dans le rail ») : `mount(el, {extras: [{cle, nom, titre, sous, rendre(el)}]})`. Le module dessine l'en-tête et la
   * rangée d'onglets, la page hôte le contenu, dans `[data-trext]` ; il s'affiche même quand le plan n'est pas lu.
   */
  function extraActif() { return E ? (ctx.extras || []).find(x => x && x.cle === E.onglet) || null : null; }
  function navOnglets(libPlan) {
    const L = [['plan', libPlan || 'Plan'], ['fournisseurs', 'Fournisseurs'], ['paiements', 'Paiements'], ['budget', 'Budget & étude']];
    (ctx.extras || []).forEach(x => { if (x && x.cle) { L.push([x.cle, x.nom || x.cle]); } });
    L.push(['guide', 'Mode d’emploi']);
    return `<nav class="tr-ong">${L.map(([k, l]) => `<button type="button" data-tra="onglet:${esc(k)}" class="${E.onglet === k ? 'on' : ''}">${esc(l)}</button>`).join('')}</nav>`;
  }

  /** La vidéo d'explication de la page, à côté du titre (03/12/2026, comme la barre de titre du dashboard) : la place
   * que tutos.js remplit (DashTutos.lien). */
  function titreTuto() { return `<span class="db-tu-vid" data-vue="tresorerie">${window.DashTutos && window.DashTutos.lien ? window.DashTutos.lien('tresorerie') : ''}</span>`; }

  function corps() {
    const S = E;
    const X = extraActif();
    if (X) {
      if (!S.libPlan && S.R && S.data) { const C0 = calcul(S.data, S.R, jourUTC()), a0 = C0.W[0].annee; S.libPlan = 'Plan ' + (a0 === C0.anT ? a0 : a0 + '-' + C0.anT); }
      return `<div class="tr"><header class="tr-hd"><div class="tr-hd-g"><div class="tr-sur">Trésorerie · ${esc(ctx.nomShop || '')}</div>
        <div class="db-vt-l"><h2 class="tr-h1">${esc(X.titre || X.nom || '')}</h2>${titreTuto()}</div>${X.sous ? `<div class="tr-sous">${esc(X.sous)}</div>` : ''}</div></header>
        ${navOnglets(S.libPlan)}<div data-tretat>${bandeauEtat()}</div><div data-trext="${esc(X.cle)}"></div></div>`;
    }
    if (!S.R || !S.data) {
      if (S.err) { return `<div class="db-err">Trésorerie : ${esc(S.err)} <button type="button" class="tr-lien" data-tra="relire">Relire</button></div>`; }
      return '<div class="db-attente">Lecture de l’année passée, du budget et du réalisé…</div>';
    }
    const auj = jourUTC(), d = S.data, R = S.R, C = calcul(d, R, auj), W = C.W, N = C.N;
    const an0 = W[0].annee, an1 = C.anT;
    S.libPlan = 'Plan ' + (an0 === an1 ? an0 : an0 + '-' + an1);
    let h = `<div class="tr">`;
    h += `<header class="tr-hd"><div class="tr-hd-g"><div class="tr-sur">Trésorerie · ${esc(ctx.nomShop || '')}</div>
      <div class="db-vt-l"><h2 class="tr-h1">Plan de trésorerie</h2>${titreTuto()}</div>
      <div class="tr-sous">Semaine par semaine, du lundi ${esc(dLong(W[0].ms))} au dimanche ${esc(dLong(W[N - 1].dimanche))} · Montants en € TTC</div></div></header>`;
    h += navOnglets(S.libPlan);
    h += `<div data-tretat>${bandeauEtat()}</div>`;
    if (S.conflit) {
      const c = S.conflit, t = c.majLe ? new Date(String(c.majLe).replace(' ', 'T')) : null;
      h += `<div class="db-err tr-collant">Le plan a été modifié sur un autre écran${t && !isNaN(t) ? ' le ' + t.toLocaleDateString('fr-BE') + ' à ' + t.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' }) : ''} : tes dernières saisies ici ne sont pas enregistrées. <button type="button" class="tr-lien" data-tra="reprendre">Reprendre le plan enregistré</button></div>`;
    }
    if (S.neuf && !S.sale && !S.envoi) {
      h += `<div class="tr-bandeau">Plan proposé d’après ${d.base === 'budget' ? 'le budget validé' : 'l’année passée'} et les postes du budget. Rien n’est enregistré tant que tu n’as rien modifié : commence par ton solde de départ, puis tes paiements réels (onglet Paiements).</div>`;
    }
    if (auj > W[N - 1].dimanche) { h += `<div class="db-alerte">Ce plan s’est terminé le ${esc(dLong(W[N - 1].dimanche))}. Pour en ouvrir un nouveau, contacte le siège.</div>`; }
    if (S.err) { h += `<div class="db-err">${esc(S.err)}</div>`; }
    if (S.onglet === 'plan') { h += rendPlan(C, d, R, auj); }
    else if (S.onglet === 'fournisseurs') { h += rendFournisseurs(C, d); }
    else if (S.onglet === 'paiements') { h += rendPaiements(C, d); }
    else if (S.onglet === 'budget') { h += rendBudget(C, d, R, auj); }
    else { h += rendGuide(C, d, R); }
    return h + '</div>';
  }

  /** La fenêtre de semaines visible et sa navigation. */
  function fenetre(C) {
    const S = E, N = C.N;
    const nW = S.fen === '8 semaines' ? 8 : (S.fen === '13 semaines' ? 13 : N);
    const borne = o => Math.max(0, Math.min(N - Math.min(nW, N), o));
    const decal = borne(S.decal != null ? S.decal : Math.max(0, C.cur - (C.cur > 0 ? 1 : 0)));
    const vis = []; for (let i = decal; i < Math.min(N, decal + nW); i++) { vis.push(i); }
    return { nW, borne, decal, vis };
  }
  function barreFenetre(C, F, titre) {
    const W = C.W, a = W[F.vis[0]], b = W[F.vis[F.vis.length - 1]];
    return `<div class="tr-cbar"><div class="tr-h3">${titre}</div><div class="tr-ctl">
      ${FENETRES.map(l => `<button type="button" class="tr-pil${E.fen === l ? ' on' : ''}" data-tra="fen:${l}">${l}</button>`).join('')}
      <span class="tr-sep"></span>
      <button type="button" class="tr-nav" data-tra="nav:-1" aria-label="Semaines précédentes">‹</button>
      <button type="button" class="tr-nav tr-nav-t" data-tra="nav:0">Cette semaine</button>
      <button type="button" class="tr-nav" data-tra="nav:1" aria-label="Semaines suivantes">›</button>
      <span class="tr-plage">${esc(dCourt(a.ms) + ' ' + a.annee + ' → ' + dCourt(b.dimanche) + ' ' + new Date(b.dimanche).getUTCFullYear())}</span></div></div>`;
  }
  /**
   * Les deux lignes d'entête des colonnes (le mois, puis le lundi), collées en haut de la fenêtre de la grille
   * (26/11/2026, §7.13 « le statut dans la colonne, la tête collée ») ; `statut(i)` : l'état de la semaine, dit dans sa
   * colonne — un point et un mot ({sig, mot}), ou rien quand tout va bien.
   */
  function entete(C, F, larg, libelle, total, statut) {
    const W = C.W;
    let h = `<div class="tr-tete"><div class="tr-r"><div class="tr-lab tr-lab-vide" style="width:${larg}px"></div>`;
    F.vis.forEach((i, k) => { const w = W[i], prem = k === 0 || W[i - 1].mois !== w.mois; h += `<div class="tr-c tr-mois${i === C.cur ? ' cur' : ''}">${prem ? esc(MO[w.mois] + ' ' + w.annee) : ''}</div>`; });
    h += `<div class="tr-tot"></div></div><div class="tr-r tr-r-hd"><div class="tr-lab tr-lab-hd" style="width:${larg}px">${libelle}</div>`;
    F.vis.forEach(i => {
      const w = W[i], st = statut ? statut(i) : null;
      h += `<div class="tr-c tr-chd${i === C.cur ? ' cur' : ''}" id="tr-col-${i}">${i === C.cur ? '<span class="tr-cette">Cette semaine</span>' : ''}<b>${dm(w.ms)}</b><small>S${w.iso} · sem. ${w.sdm}</small>${st ? `<span class="tr-st"><i class="trs-ic trs-${st.sig}" aria-hidden="true"></i>${esc(st.mot)}</span>` : ''}</div>`;
    });
    return h + `<div class="tr-tot tr-tot-hd">${total}</div></div></div>`;
  }

  /* --- le résumé et « À corriger » (26/11/2026, docs/DESIGN_SYSTEM.md §7.13) -------------------------------------------
   * En haut de chaque onglet qui se corrige : le chiffre clé (24 px, le seul gras), son état en mots, ce qu'il mesure ;
   * puis « À corriger » : ce qui demande un geste aujourd'hui ou plus tard, un bouton par point, qui mène au geste qui
   * existe déjà (l'onglet, la fenêtre de semaines, la case — mise en évidence un instant, et la main donnée au champ s'il
   * y a quelque chose à taper). Rien n'y est calculé : chaque point vient de ce que l'onglet compte déjà.
   * Un point : { sig: 'stop' | 'prize', txt, voir: « onglet,id de la cible,semaine,clé du champ » }. */
  function aCorriger(L, ok) {
    if (!L.length) { return `<div class="trs-l2"><p class="trs-rien">${esc(ok)}</p></div>`; }
    return `<div class="trs-l2" role="region" aria-label="À corriger"><span class="trs-ct">À corriger</span>${L.map(x => `<button type="button" class="btn btn--sm trs-b" data-tra="voir:${esc(x.voir)}"${x.title ? ` title="${esc(x.title)}"` : ''}><i class="trs-ic trs-${x.sig}" aria-hidden="true"></i>${esc(x.txt)}</button>`).join('')}</div>`;
  }
  /** Le résumé court d'un onglet : une ligne (la valeur, son état, ce qu'elle mesure), puis « À corriger ». */
  function resumeCourt(o) {
    return `<section class="tr-carte trs trs-court" aria-label="${esc(o.aria)}"><div class="trs-cle"><span class="trs-v">${esc(o.v)}</span>${o.etat ? `<span class="trs-niv"><i class="trs-ic trs-${o.etat.sig}" aria-hidden="true"></i>${esc(o.etat.mot)}</span>` : ''}<span class="trs-q">${esc(o.q)}<small>${esc(o.s || '')}</small></span></div>${aCorriger(o.L, o.ok)}</section>`;
  }
  /** Le geste d'un point : l'onglet, la fenêtre de semaines qui montre la semaine, la cible à l'écran, encadrée un instant. */
  function voir(a, C, F) {
    const S = E, [ong, id, sem, foc] = a.split(',');
    if (ong) { S.onglet = ong; }
    if (sem !== '' && sem != null) { S.decal = F.borne(+sem - (F.nW >= C.N ? 0 : 1)); S.defil0 = true; }
    S.edition = null;
    rendre();
    const el = id && racine.querySelector('#' + CSS.escape(id)); if (!el) { return; }
    const doux = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    // Une case d'une grille : sa fenêtre défile d'abord jusqu'à elle (sous la tête collée), puis la page jusqu'à la carte.
    const def = el.closest('.tr-defil');
    if (def) {
      const tete = def.querySelector('.tr-tete, .tr-pay-hd, thead'), ht = tete ? tete.offsetHeight : 0;
      const y = el.getBoundingClientRect().top - def.getBoundingClientRect().top + def.scrollTop;
      if (y - ht < def.scrollTop || y + el.offsetHeight > def.scrollTop + def.clientHeight) { def.scrollTop = Math.max(0, y - ht - 8); }
    }
    const bloc = el.closest('.tr-carte') || el;
    bloc.style.scrollMarginTop = '16px';
    bloc.scrollIntoView({ behavior: doux ? 'smooth' : 'auto', block: 'start' });
    [el, sem !== '' && sem != null ? racine.querySelector('#tr-col-' + sem) : null].forEach(x => {
      if (!x) { return; }
      x.classList.remove('trs-vu'); void x.offsetWidth; x.classList.add('trs-vu');
      clearTimeout(x._trsT); x._trsT = setTimeout(() => x.classList.remove('trs-vu'), 1800);
    });
    if (foc) { const f = racine.querySelector(`[data-trn="${CSS.escape(foc)}"]`); if (f) { f.focus({ preventScroll: true }); } }
  }

  function rendPlan(C, d, R, auj) {
    const S = E, W = C.W, N = C.N, F = fenetre(C);
    const statut = v => v < 0 ? 'neg' : (v < C.coussin ? 'bas' : '');
    let h = '';

    /* Le résumé (26/11/2026, §7.13) : le cash prévu à la fin de cette semaine, son état, le point bas de la période, la
     * décision des 4 semaines à venir, les repères de l'année ; puis « À corriger ». Il remplace la carte « La décision »
     * (ses quatre cases sont la ligne « Cash fin de semaine » de la grille et le graphique) et la rangée des cinq chiffres
     * clés (le point bas et les semaines sous le coussin y sont fondus ; les ventes prévues de l'année sont le total de la
     * ligne Encaissements ; leurs écarts, la marchandise et le personnel passent dans la ligne des repères). */
    const ic = Math.max(0, Math.min(N - 1, C.cur)), vC = C.fin[ic], eC = etatCash(vC, C.coussin);
    const s4 = Math.max(0, Math.min(N - 4, C.cur));
    const p4 = [0, 1, 2, 3].map(k => s4 + k).filter(i => i < N);
    const j4n = p4.find(i => C.fin[i] < 0), j4b = p4.find(i => C.fin[i] < C.coussin);
    const lev = j4n != null ? ['Décide tout de suite quoi décaler', `Découvert prévu la semaine du ${dm(W[j4n].ms)} : tu ne peux pas tout payer. Préviens avant l’échéance, pas après.`]
      : (j4b != null ? ['Décide tout de suite quoi décaler', `Sous ton coussin la semaine du ${dm(W[j4b].ms)}. Préviens avant l’échéance, pas après.`]
        : ['Rien à décaler', 'Le cash prévu reste au-dessus de ton coussin sur les 4 semaines à venir.']);
    const depReel = ic > 0 && C.reel[ic - 1] != null;
    const eB = etatCash(C.bas, C.coussin);
    const plaf = +d.plafond || 0, tauxP = R.taux && R.taux.personnel ? R.taux.personnel / 100 : null;
    const ventesRep = (C.budA ? 'budget ' + pctS(C.vBud / C.budA - 1) + (C.budK < C.nbA ? ` (${C.budK} sem.)` : '') : 'pas de budget') + ', ' + (C.n1A ? 'N-1 ' + pctS(C.vN1 / C.n1A - 1) + (C.n1K < C.nbA ? ` (${C.n1K} sem.)` : '') : 'pas de N-1');
    const repMat = audela(C.matPct, plaf) ? { sig: 'prize', mot: 'au-dessus du plafond' } : null;
    const repPers = tauxP && audela(C.persPct, tauxP) ? { sig: 'prize', mot: 'au-dessus de la cible' } : null;
    const rep = (txt, et, titre) => `<span class="trs-rep"${titre ? ` title="${esc(titre)}"` : ''}>${esc(txt)}${et ? `<span class="trs-niv"><i class="trs-ic trs-${et.sig}" aria-hidden="true"></i>${esc(et.mot)}</span>` : ''}</span>`;

    // « À corriger » : le solde du dimanche, les semaines qui passent sous le coussin ou à découvert (à partir de cette
    // semaine), les semaines sans ventes prévues, les dettes hors plan.
    const L = [];
    if (C.dernierDim < 0) {
      if (d.startCash == null || d.startCashNote) { L.push({ sig: 'stop', txt: 'Cash réel de départ à saisir', voir: 'plan,tr-dim,,start#dim', title: 'Tant qu’il est vide, le plan part de 0 €' }); }
    } else {
      const i = C.dernierDim, du = W[i].du, e = C.ecart[i];
      if (d.reel[du] == null) { L.push({ sig: 'prize', txt: `Solde réel du dimanche ${dm(W[i].dimanche)} à saisir`, voir: `plan,tr-dim,,r:${du}#dim` }); }
      else if (e != null && Math.abs(e) > SEUIL_ECART) { L.push({ sig: 'prize', txt: `Écart de ${(e > 0 ? '+' : '') + eur(e)} au dimanche ${dm(W[i].dimanche)} à expliquer`, voir: 'plan,tr-dim,,' }); }
      const autres = W.map((w, k) => k).filter(k => k !== i && W[k].dimanche < auj && C.reel[k] == null);
      if (autres.length) { L.push({ sig: 'prize', txt: `${pl(autres.length, 'autre dimanche', 'autres dimanches')} sans solde réel`, voir: `plan,tr-reel-${autres[0]},${autres[0]},r:${W[autres[0]].du}` }); }
    }
    const aVenir = W.map((w, k) => k).filter(k => k >= ic);
    const neg = aVenir.filter(k => C.fin[k] < 0), bas = aVenir.filter(k => C.fin[k] >= 0 && C.fin[k] < C.coussin);
    if (neg.length) { L.push({ sig: 'stop', txt: `Découvert prévu la semaine du ${dm(W[neg[0]].ms)} · ${eur(C.fin[neg[0]])}${neg.length > 1 ? ' · ' + neg.length + ' semaines' : ''}`, voir: `plan,tr-fin-${neg[0]},${neg[0]},` }); }
    if (bas.length) { L.push({ sig: 'prize', txt: `Sous le coussin la semaine du ${dm(W[bas[0]].ms)} · ${eur(C.fin[bas[0]])}${bas.length > 1 ? ' · ' + bas.length + ' semaines' : ''}`, voir: `plan,tr-fin-${bas[0]},${bas[0]},` }); }
    if (C.sansBase) {
      const k0 = W.findIndex((w, k) => C.genre[k] === 'vide' && !w.ref.complet);
      L.push({ sig: 'prize', txt: `${pl(C.sansBase, 'semaine', 'semaines')} sans ventes prévues`, voir: `plan,tr-ventes-${k0},${k0},s:${W[k0].du}`, title: 'Ni budget ni année passée : leurs ventes sont à 0 tant que tu ne les tapes pas' });
    }
    const horsT = d.hors.reduce((t, x) => t + (+x.montant || 0), 0), horsV = d.hors.filter(x => x.montant == null);
    if (horsT > 0 || horsV.length) {
      L.push({ sig: 'prize', txt: [horsT > 0 ? 'Hors plan : dettes à mettre en échéancier' : 'Hors plan', horsV.length ? pl(horsV.length, 'montant à demander', 'montants à demander') : ''].filter(Boolean).join(' · '),
        voir: 'plan,tr-hors,,' + (horsV.length ? 'h:' + horsV[0].id : ''), title: 'Tant qu’une dette n’est pas dans l’onglet Paiements, ton cash prévu est trop beau' });
    }

    h += `<section class="tr-carte trs" aria-label="Le cash prévu"><div class="trs-l1">
        <div class="trs-vv"><span class="trs-v">${esc(eur(vC))}</span><span class="trs-niv"><i class="trs-ic trs-${eC.sig}" aria-hidden="true"></i>${esc(eC.mot)}</span></div>
        <div class="trs-q">de cash prévu dimanche ${esc(dLong(W[ic].dimanche))}<small>fin de cette semaine, partie de ${esc(eur(C.debut[ic]))} lundi ${depReel ? '(le solde réel du dimanche)' : (ic === 0 ? '(le cash de départ)' : '(le cash prévu)')}</small></div>
        <div class="trs-g"><span class="trs-pb" title="Le moment où ton compte sera le plus bas. Négatif : un problème à régler avant la semaine indiquée.">Point bas de la période : ${esc(eur(C.bas))}, semaine du ${esc(dm(W[C.basIdx].ms) + '/' + W[C.basIdx].annee)}<span class="trs-niv"><i class="trs-ic trs-${eB.sig}" aria-hidden="true"></i>${esc(eB.mot)}</span></span>
          <small>Coussin ${esc(eur(C.coussin))} · ${esc(pl(C.sous, 'semaine', 'semaines'))} sur ${N} en dessous</small></div>
        <div class="trs-lev"><span class="trs-lh">${esc(lev[0])}</span><span>${esc(lev[1])}</span></div>
        <p class="trs-meta">Repères ${C.anT} ·
          ${rep('ventes prévues : ' + ventesRep, null, 'Les ventes du plan sur l’année, face au budget validé et à l’année passée, sur les semaines qui ont l’un ou l’autre. Le total est celui de la ligne Encaissements.')}
          ${rep('marchandises ' + pct(C.matPct) + ' des ventes, plafond ' + pct(plaf), repMat)}
          ${rep('personnel et gérant ' + pct(C.persPct) + (tauxP ? ', cible ' + pct(tauxP) : ''), repPers)}</p></div>
      ${aCorriger(L, 'Rien à corriger : le plan est à jour.')}</section>`;

    // La routine du dimanche (la case du solde réel), à côté du pilotage (le cash de départ, le coussin).
    let dim;
    if (C.dernierDim < 0) {
      const veille = W[0].ms - DAY;
      dim = { titre: 'Cash réel de départ · dimanche ' + dLong(veille), champ: champ('start#dim', d.startCash, { cls: 'tr-in-gros', ph: 'à saisir' }),
        cmpL: 'Premier lundi du plan', cmpV: dCourt(W[0].ms) + ' ' + W[0].annee, cmpC: '',
        note: d.startCashNote || (d.startCash == null ? 'Le solde réel de ton compte ce dimanche-là, lu dans ta banque. Tant qu’il est vide, le plan part de 0 € : tout est faux.' : 'Le vrai chiffre, pas une estimation : tout le plan part de lui.'), noteC: d.startCash == null || d.startCashNote ? 'bas' : '' };
    } else {
      const i = C.dernierDim, e = C.ecart[i], al = e != null && Math.abs(e) > SEUIL_ECART;
      dim = { titre: 'Solde réel · dimanche ' + dLong(W[i].dimanche), champ: champ('r:' + W[i].du + '#dim', d.reel[W[i].du], { cls: 'tr-in-gros', ph: 'à saisir' }),
        cmpL: e == null ? 'Cash prévu ce dimanche' : 'Écart réel − prévu', cmpV: e == null ? eur(C.fin[i]) : (e > 0 ? '+' : '') + eur(e), cmpC: al ? 'bas' : '',
        note: e == null ? 'Le vrai chiffre, pas une estimation. Dès qu’il est saisi, la semaine suivante repart de ce chiffre.' : (al ? `Plus de ${n(SEUIL_ECART)} € : tu trouves la cause avant lundi. Un écart qu’on n’explique pas revient toujours, en plus gros.` : 'Écart sous contrôle. Passe aux 4 semaines à venir.'),
        noteC: al ? 'bas' : '' };
    }
    h += `<div class="tr-g2">
      <div class="tr-carte" id="tr-dim"><div class="tr-carte-hd"><span class="tr-k">Routine du dimanche</span></div>
        <div class="tr-titre">${esc(dim.titre)}</div>
        <div class="tr-dim"><label><span>Solde du compte, lu dans ta banque</span>${dim.champ}</label>
        <div class="tr-cmp"><span>${esc(dim.cmpL)}</span><b class="${dim.cmpC}">${esc(dim.cmpV)}</b></div></div>
        <div class="tr-note ${dim.noteC}">${esc(dim.note)}</div></div>
      <div class="tr-carte"><div class="tr-h3">Pilotage</div>
        <div class="tr-param"><div><span>Cash réel de départ (dimanche ${esc(dLong(W[0].ms - DAY))})</span>${champ('start', d.startCash, { cls: 'tr-in-p', ph: 'à saisir' })}</div><small${d.startCashNote ? ' class="bas-t"' : ''}>${esc(d.startCashNote || 'Le solde réel de ton compte, lu dans ta banque. Sans lui, tout le plan part d’un chiffre faux.')}</small></div>
        <div class="tr-param"><div><span>Coussin de sécurité minimum (€)</span>${champ('coussin', d.coussin, { cls: 'tr-in-p' })}</div><small>Le minimum que tu veux garder en permanence sur le compte. En dessous, la ligne « Cash fin de semaine » passe sur fond or, « sous le coussin ».</small></div></div></div>`;
    if (!liste(R.sources).length) { h += `<div class="db-alerte">Aucune vente lue pour ce magasin, ni au panel ni dans la copie de caisse : ni réalisé, ni année passée.${R.budgets && R.budgets.some(b => b.moisBudget + b.moisTheorique) ? ' Les ventes prévues partent du budget.' : ' Pas de budget non plus : tape tes ventes prévues dans le plan.'}</div>`; }

    // Le graphique du cash de fin de semaine.
    const fin = C.fin, maxV = Math.max(...fin, C.coussin, 0) * 1.08, minV = Math.min(...fin, 0) * 1.08, plage = (maxV - minV) || 1;
    const P = v => ((maxV - v) / plage * 100).toFixed(2) + '%';
    h += `<div class="tr-carte"><div class="tr-cbar"><div class="tr-h3">Cash fin de semaine (prévu)</div><div class="tr-leg">
      <span><i class="tr-b-ok"></i>Au-dessus du coussin</span><span><i class="tr-b-bas"></i>Sous le coussin</span><span><i class="tr-b-neg"></i>Découvert</span></div></div>
      <div class="tr-graph"><div class="tr-ligne-c" style="top:${P(C.coussin)}"></div><div class="tr-ligne-cl" style="top:${P(C.coussin)}">Coussin ${esc(eur(C.coussin))}</div><div class="tr-ligne-z" style="top:${P(0)}"></div>
      ${W.map((w, i) => { const v = fin[i], s = statut(v); return `<button type="button" class="tr-barre" data-tra="barre:${i}" title="${esc('Lundi ' + dm(w.ms) + '/' + w.annee + ' · ' + eur(v) + ' · ' + etatCash(v, C.coussin).mot)}" style="opacity:${F.vis.includes(i) ? 1 : 0.35}"><i class="tr-b-${s || 'ok'}" style="top:${v >= 0 ? P(v) : P(0)};height:${(Math.abs(v) / plage * 100).toFixed(2)}%"></i></button>`; }).join('')}</div>
      <div class="tr-graph-m">${W.map((w, i) => `<span>${(i === 0 || W[i - 1].mois !== w.mois) && (i === 0 || w.mois % 2 === 0) ? MO[w.mois] : ''}</span>`).join('')}</div></div>`;

    // Le plan, semaine par semaine.
    const LARG = 264;
    const lignes = [];
    const ligne = (lab, aide, cellule, o) => { o = o || {}; lignes.push({ lab, aide, cellule, o }); };
    const T = (v, o) => { o = o || {}; const zero = o.tiret && !v; return `<div class="tr-v${o.cls ? ' ' + o.cls : ''}${zero ? ' mu' : ''}"${o.titre ? ` title="${esc(o.titre)}"` : ''}>${v == null ? (o.vide || '') : (zero ? '–' : n(v))}</div>`; };
    // Un repère absent n'est pas une case blanche : un tiret, et pourquoi au survol (14/11/2026, Halle : « je ne vois pas
    // de donnée » — le magasin vend depuis février 2026, il n'a pas d'année passée sur l'hiver).
    const pv = R.premiereVente || null, frD = x => x.split('-').reverse().join('/');
    const motifN1 = w => {
      const fin1 = w.ms - 358 * DAY;
      if (fin1 >= auj) { return 'La même semaine un an plus tôt n’est pas encore passée'; }
      if (!pv) { return 'Aucune vente lue pour ce magasin'; }
      if (isoDe(fin1) < pv) { return 'Un an plus tôt, le magasin ne vendait pas encore (première vente lue le ' + frD(pv) + ')'; }
      return 'Aucune vente lue la même semaine un an plus tôt';
    };
    const visN1 = F.vis.filter(i => W[i].ref.n1 != null).length;
    const noteN1 = visN1 ? '' : (!pv ? 'aucune vente lue pour ce magasin' : (F.vis.some(i => isoDe(W[i].ms - 358 * DAY) < pv) ? 'pas d’année passée : première vente le ' + frD(pv) : 'pas encore passée'));
    const nTape = C.genre.filter(g => g === 'saisi').length;
    const srcLib = { budget: 'budget validé', n1: 'année passée' + (d.croissance ? ' ' + (d.croissance > 0 ? '+ ' : '− ') + String(Math.abs(d.croissance)).replace('.', ',') + ' %' : '') };
    ligne('Cash début de semaine', 'Ce que tu as sur le compte le lundi matin. Calculé tout seul : le solde réel du dimanche précédent s’il est saisi, sinon le cash prévu.', i => T(C.debut[i], { cls: 'mu' }), { bord: 'aucun' });
    ligne('Encaissements (ventes)', 'Tes ventes TTC, semaine par semaine. Une semaine close prend le réel de la caisse. Les autres partent du budget validé (à défaut l’étude de marché, puis l’année passée) ; tu tapes ta prévision par-dessus. Case vidée : retour au budget.', i => {
      const w = W[i], g = C.genre[i];
      if (g === 'reel') { return T(C.ventes[i], { cls: 'reel', titre: 'Réalisé : ventes de la semaine en caisse. Il remplace la prévision.' }); }
      const b = C.base[i], saisi = d.ventes[w.du];
      return champ('s:' + w.du, saisi, { cls: 'tr-in' + (saisi == null ? ' est' : ''), aff: v => v == null ? (b ? '≈ ' + n(b.v) : '') : n(v), ph: b ? '' : 'à saisir', titre: b ? 'Base : ' + srcLib[b.src] + ' ' + eur(b.v) : 'Ni budget ni année passée pour cette semaine' });
    }, { id: 'ventes', total: C.tA(C.ventes), gras: 600, sous: 'Base : ' + (d.base === 'budget' ? 'budget validé' : srcLib.n1) + (nTape ? ` · ${nTape} sem. tapée${nTape > 1 ? 's' : ''}` : ''), versOnglet: 'budget' });
    ligne('Repère · réalisé en caisse', 'Les ventes réellement encaissées (panel). La semaine en cours : à ce jour.', i => { const r = W[i].ref, passe = W[i].ms <= auj; return T(r.realise, { cls: 'ref', vide: passe ? '–' : '', titre: r.complet ? (r.realise != null ? 'Semaine close' : 'Aucune vente lue cette semaine') : (r.realise != null ? 'À ce jour, semaine en cours' : (passe ? 'Aucune vente lue à ce jour' : 'Semaine à venir')) }); }, { total: C.tA(W.map(w => w.ref.realise)), ref: true, note: W.some(w => w.ms <= auj) ? '' : 'semaines à venir' });
    ligne('Repère · budget validé', 'Le budget du mois réparti sur ses jours au profil de l’an passé. Vide : pas de budget pour ce mois.', i => { const r = W[i].ref; return T(r.budget, { cls: 'ref', vide: '–', titre: r.budget == null ? 'Pas de budget pour ce mois (cockpit › Budget), ni de CA théorique de l’étude' : [r.budgetSource === 'theorique' ? 'CA théorique de l’étude (pas de budget encodé)' : '', r.budget != null && r.budgetJours < 7 ? `Extrapolé de ${r.budgetJours} jours budgétés sur 7` : ''].filter(Boolean).join(' · ') }); }, { total: C.budA, ref: true });
    ligne('Repère · même semaine N-1', 'Les ventes de la même semaine un an plus tôt (décalée de 364 jours : un lundi face à un lundi).', i => T(W[i].ref.n1, { cls: 'ref', vide: '–', titre: W[i].ref.n1 == null ? motifN1(W[i]) : '' }), { total: C.n1A, ref: true, note: noteN1 });
    // Une case calculée se saisit au double-clic, pour cette semaine seulement ; vidée, elle revient au calcul.
    const forcable = (ligne, i, src, tiret) => {
      const w = W[i], cle = 'f:' + ligne + ':' + w.du, f = C.force(ligne, i), calc = ligne === 'march' ? C.marchCalc[i] : C.catsCalc[ligne][i];
      if (E.edition === cle) { return champ(cle, f != null ? f : calc, { cls: 'tr-in', titre: 'Le montant de cette semaine seulement. Vide la case pour revenir au calcul (' + n(calc) + ').' }); }
      const v = f != null ? f : calc, zero = tiret && !v && f == null;
      const titre = f != null ? `Saisi pour cette semaine seulement (le calcul de ${src} donnait ${n(calc)}). Double-clic pour modifier ; vide la case pour revenir au calcul.`
        : `Calculé depuis ${src}. Double-clic pour saisir le montant de cette semaine seulement.`;
      return `<div class="tr-v dbl${f != null ? ' force' : ''}${zero ? ' mu' : ''}" data-trdbl="${esc(cle)}" title="${esc(titre)}">${zero ? '–' : n(v)}</div>`;
    };
    ligne('Marchandises (fournisseurs)', 'Calcul automatique : total de l’onglet Fournisseurs. Double-clic sur une case : le montant de cette semaine seulement.', i => forcable('march', i, 'l’onglet Fournisseurs', false), { total: C.tA(C.march), sous: 'Onglet Fournisseurs', versOnglet: 'fournisseurs', bord: 'fort' });
    const aideCat = {
      'Gérant': 'Ce que tu te verses : ligne « Gérant » de l’onglet Paiements. Quand le cash est court, c’est la première ligne qui s’ajuste.',
      'TVA & ONSS': 'Rien n’est prérempli. Demande montants et échéances à ton comptable et encode-les dans Paiements, catégorie « TVA & ONSS ». Tant que c’est vide, ton plan est trop optimiste.'
    };
    CATS.forEach(k => ligne(k, (aideCat[k] || `Calcul automatique : somme des lignes « ${k} » de l’onglet Paiements.`) + ' Double-clic sur une case : le montant de cette semaine seulement.', i => forcable(k, i, 'l’onglet Paiements', true), { total: C.tA(C.cats[k]), sous: 'Onglet Paiements', versOnglet: 'paiements' }));
    ligne('Ponctuels / imprévus', 'Tout ce qui n’est pas récurrent : réparation, prime de fin d’année, pécule de vacances, régularisation d’énergie, matériel. Dans la semaine où l’argent sort.', i => champ('p:' + W[i].du, d.ponct[W[i].du], { aff: v => v ? n(v) : '' }), { total: C.tA(C.ponct) });
    ligne('Total décaissements', '', i => T(C.totdec[i], { cls: 'g6' }), { total: C.tA(C.totdec), gras: 600, bord: 'fort' });
    ligne('Solde de la semaine', '', i => T(C.solde[i], { cls: C.solde[i] < 0 ? 'neg-t' : '' }), { total: C.tA(C.solde) });
    ligne('Cash fin de semaine (prévu)', 'La ligne qui compte. Fond or : sous ton coussin de sécurité. Fond rouge : découvert, tu ne peux pas tout payer. L’état de chaque semaine est dit en mots en tête de sa colonne.', i => T(C.fin[i], { cls: 'g6 ' + statut(C.fin[i]), titre: etatCash(C.fin[i], C.coussin).mot }), { id: 'fin', gras: 600, bord: 'fort' });
    ligne('Cash réel en banque (dimanche)', 'Chaque dimanche soir : le solde réel de ton compte, lu dans ta banque. La semaine suivante repart de ce chiffre. Une case or bordée = un dimanche oublié.', i => {
      const w = W[i], oubli = d.reel[w.du] == null && w.dimanche < auj;
      return champ('r:' + w.du, d.reel[w.du], { cls: 'tr-in reel-in' + (oubli ? ' oubli' : ''), titre: oubli ? 'Dimanche oublié : solde réel à saisir' : '' });
    }, { id: 'reel' });
    ligne('Écart réel − prévu', `Réel moins prévu. Au-delà de ${n(SEUIL_ECART)} € la case passe sur fond or : cherche la cause (ventes surestimées, facture oubliée, paiement décalé) avant lundi.`, i => { const e = C.ecart[i], al = e != null && Math.abs(e) > SEUIL_ECART; return T(e, { cls: al ? 'bas' : '', titre: al ? 'Plus de ' + n(SEUIL_ECART) + ' € : à expliquer avant lundi' : '' }); });

    h += `<div class="tr-carte tr-carte-t" id="tr-grille-plan">${barreFenetre(C, F, 'Plan semaine par semaine')}<div class="tr-defil"><div class="tr-grille">`;
    h += entete(C, F, LARG, 'Lundi du', 'Total ' + C.anT, i => { const e = etatCash(C.fin[i], C.coussin); return e.sig === 'ok' ? null : e; });
    lignes.forEach(L => {
      const o = L.o;
      // Une ligne de total (le total des décaissements, le cash de fin de semaine) : le fond --total-line, pas le gras (§4.3).
      h += `<div class="tr-r${o.ref ? ' tr-r-ref' : ''}${o.gras && o.bord === 'fort' ? ' tr-r-tot' : ''} ${o.bord === 'fort' ? 'b-fort' : (o.bord === 'aucun' ? 'b-aucun' : '')}"><div class="tr-lab" style="width:${LARG}px"><div class="tr-lab-t"><span>${esc(L.lab)}</span>${o.note ? `<small class="tr-lab-note">${esc(o.note)}</small>` : ''}${o.sous ? `<button type="button" class="tr-sous-l" data-tra="onglet:${o.versOnglet}">${esc(o.sous)}</button>` : ''}</div>${L.aide ? `<span class="tr-aide" title="${esc(L.aide)}">?</span>` : ''}</div>`;
      F.vis.forEach(i => { h += `<div class="tr-c${i === C.cur ? ' cur' : ''}"${o.id ? ` id="tr-${o.id}-${i}"` : ''}>${L.cellule(i)}</div>`; });
      h += `<div class="tr-tot">${o.total == null ? '' : n(o.total)}</div></div>`;
    });
    h += '</div></div></div>';

    // Les dettes hors plan (le pilotage est monté à côté de la routine du dimanche, 26/11/2026). Le total de la carte
    // reste en noir : une somme, pas une alerte — ce qui est à faire est dans « À corriger ».
    const hors = d.hors.reduce((t, x) => t + (+x.montant || 0), 0);
    h += `<div class="tr-carte tr-hors-c" id="tr-hors"><div class="tr-hors-g"><div class="tr-hors-hd"><div class="tr-h3">Hors plan, à arbitrer</div><span class="tr-hors-t">${esc(eur(hors))}</span></div>
        <small class="tr-mu">Ce que tu dois mais qui n’est pas dans le plan ci-dessus. Tant que ces montants ne sont pas transformés en échéancier dans l’onglet Paiements, ton cash prévu est trop beau.</small></div>
        <div><div class="tr-hors">${d.hors.map(x => `<div class="tr-hors-l"><div><input class="tr-txt" data-trtxt="h:${esc(x.id)}:libelle" value="${esc(x.libelle)}" aria-label="Dette"><input class="tr-txt tr-txt-mu" data-trtxt="h:${esc(x.id)}:note" value="${esc(x.note)}" placeholder="Remarque"></div>${champ('h:' + x.id, x.montant, { ph: '—' })}<button type="button" class="tr-x" data-tra="delH:${esc(x.id)}" title="Supprimer">×</button></div>`).join('')}</div>
        <button type="button" class="tr-btn" data-tra="addH">+ Ajouter une dette</button></div></div>`;
    return h;
  }

  function rendFournisseurs(C, d) {
    const W = C.W, N = C.N, F = fenetre(C), LARG = 380, plaf = +d.plafond || 0;
    const sV = C.ventes.reduce((a, b) => a + b, 0), sM = C.march.reduce((a, b) => a + b, 0);
    const pS = i => C.ventes[i] ? C.march[i] / C.ventes[i] : 0;
    // Le résumé (26/11/2026, §7.13) : les achats en % des ventes de la période face au plafond ; « À corriger » : les
    // semaines à venir au-dessus du plafond, et la dernière semaine close sans aucun montant réel tapé.
    const ic = Math.max(0, Math.min(N - 1, C.cur)), pT = sV ? sM / sV : 0, Lf = [];
    const hauts = W.map((w, k) => k).filter(k => k >= ic && audela(pS(k), plaf));
    if (hauts.length) { Lf.push({ sig: 'prize', txt: `Achats au-dessus du plafond la semaine du ${dm(W[hauts[0]].ms)} · ${pct(pS(hauts[0]))}${hauts.length > 1 ? ' · ' + hauts.length + ' semaines' : ''}`, voir: `fournisseurs,tr-pct-${hauts[0]},${hauts[0]},` }); }
    const jD = C.dernierDim;
    if (jD >= 0 && d.fournisseurs.length && !C.supReel[jD]) {
      const s0 = d.fournisseurs[0];
      Lf.push({ sig: 'prize', txt: `Montants payés la semaine du ${dm(W[jD].ms)} à taper`, voir: `fournisseurs,tr-fa-0-${jD},${jD},fa:${s0.id}:${W[jD].du}`, title: 'Semaine close : remplace les estimations par ce que tu as réellement payé' });
    }
    let h = resumeCourt({ aria: 'Les achats', v: pct(pT), etat: audela(pT, plaf) ? { sig: 'prize', mot: 'au-dessus du plafond' } : { sig: 'ok', mot: 'sous le plafond' },
      q: 'd’achats sur les ventes prévues de la période', s: 'plafond ' + pct(plaf) + ', du ' + dCourt(W[0].ms) + ' ' + W[0].annee + ' au ' + dCourt(W[N - 1].dimanche) + ' ' + new Date(W[N - 1].dimanche).getUTCFullYear(), L: Lf, ok: 'Rien à corriger : les achats prévus restent sous le plafond.' });
    h += `<p class="tr-intro">Montant à payer à chaque fournisseur, semaine par semaine (€ TTC). Case vide = l’estimation du fournisseur : un % des ventes prévues, ou un montant fixe par semaine. Dès que tu connais le montant réel, tape-le dans la case (0 si tu ne paies rien). Le total alimente la ligne Marchandises du plan.</p>`;
    h += `<div class="tr-carte tr-carte-t" id="tr-grille-fou">${barreFenetre(C, F, 'Achats fournisseurs par semaine')}<div class="tr-defil"><div class="tr-grille">`;
    h += entete(C, F, LARG, '<span class="tr-fl"><span title="Un fournisseur par ligne, 15 au plus.">Fournisseur</span><span title="Ce que tu paies à ce fournisseur les semaines sans montant tapé : un % de tes ventes TTC, ou un montant fixe par semaine. Choisis % ou € sur la ligne.">Estimation</span></span>', 'Total période', i => audela(pS(i), plaf) ? { sig: 'prize', mot: 'au-dessus du plafond' } : null);
    d.fournisseurs.forEach(s => {
      const si = d.fournisseurs.indexOf(s);
      h += `<div class="tr-r"><div class="tr-lab tr-lab-f" style="width:${LARG}px"><button type="button" class="tr-x" data-tra="delF:${esc(s.id)}" title="Supprimer ce fournisseur">×</button><input class="tr-txt" data-trtxt="f:${esc(s.id)}:nom" value="${esc(s.nom)}" placeholder="Nom du fournisseur"><span class="tr-mode" role="group" aria-label="Estimation en % des ventes ou en montant fixe">${[['pct', '%', 'Un % des ventes prévues de la semaine'], ['fixe', '€', 'Un montant fixe chaque semaine']].map(([m, l, t]) => `<button type="button" class="${(m === 'fixe') === (s.mode === 'fixe') ? 'on' : ''}" data-tra="fmode:${esc(s.id)}:${m}" title="${t}">${l}</button>`).join('')}</span>${s.mode === 'fixe'
        ? champ('ff:' + s.id, s.fixe, { cls: 'tr-in tr-in-pct', aff: v => n(+v || 0) + ' €', titre: 'Montant fixe payé chaque semaine (€ TTC)' })
        : champ('fp:' + s.id, s.pct, { cls: 'tr-in tr-in-pct', edit: v => v == null ? '' : String(+(v * 100).toFixed(2)).replace('.', ','), aff: v => pct(+v || 0), titre: 'Part des ventes TTC de la semaine' })}</div>`;
      F.vis.forEach(i => { const du = W[i].du, a = s.montants[du], est = C.supEst[si][i]; h += `<div class="tr-c${i === C.cur ? ' cur' : ''}" id="tr-fa-${si}-${i}">${champ('fa:' + s.id + ':' + du, a, { cls: 'tr-in' + (a == null ? ' est' : ''), aff: v => v == null ? '≈ ' + n(est) : n(v) })}</div>`; });
      h += `<div class="tr-tot">${n(C.supTot[si])}</div></div>`;
    });
    const som = [
      { l: 'Total achats', s: [d.fournisseurs.some(x => x.mode !== 'fixe') ? pct(d.fournisseurs.filter(x => x.mode !== 'fixe').reduce((t, x) => t + (+x.pct || 0), 0)) : '', d.fournisseurs.some(x => x.mode === 'fixe') ? n(d.fournisseurs.filter(x => x.mode === 'fixe').reduce((t, x) => t + (+x.fixe || 0), 0)) + ' €/sem.' : ''].filter(Boolean).join(' + '), cls: 'g6', bord: 'b-fort', t: n(sM), c: i => `<div class="tr-v g6">${n(C.march[i])}</div>` },
      { l: 'En % des ventes', s: '', cls: '', bord: '', t: pct(pT), id: 'pct', c: i => { const p = pS(i); return `<div class="tr-v${audela(p, plaf) ? ' bas' : ''}"${audela(p, plaf) ? ' title="Au-dessus du plafond"' : ''}>${pct(p)}</div>`; } },
      { l: 'dont montants réels saisis', s: '', cls: '', bord: '', t: n(C.supReel.reduce((a, b) => a + b, 0)), c: i => `<div class="tr-v mu">${C.supReel[i] ? n(C.supReel[i]) : '–'}</div>` }
    ];
    som.forEach(r => {
      h += `<div class="tr-r ${r.bord}${r.cls === 'g6' ? ' tr-r-tot' : ''}"><div class="tr-lab tr-lab-s" style="width:${LARG}px"><span class="${r.cls}">${r.l}</span><span class="${r.cls}">${r.s}</span></div>`;
      F.vis.forEach(i => { h += `<div class="tr-c${i === C.cur ? ' cur' : ''}"${r.id ? ` id="tr-${r.id}-${i}"` : ''}>${r.c(i)}</div>`; });
      h += `<div class="tr-tot ${r.cls}">${r.t}</div></div>`;
    });
    h += `</div></div><div class="tr-pied"><button type="button" class="tr-btn" data-tra="addF"${d.fournisseurs.length >= 15 ? ' disabled' : ''}>+ Ajouter un fournisseur</button>
      <label title="Le maximum d’achats que tu t’autorises par rapport à tes ventes. Dépassé plusieurs semaines de suite : tu commandes trop ou tu jettes trop."><span>Plafond à ne pas dépasser (% des ventes)</span>${champ('plafond', d.plafond, { cls: 'tr-in-p tr-in-pct', edit: v => String(+((+v || 0) * 100).toFixed(1)).replace('.', ','), aff: v => pct(+v || 0) })}</label></div></div>`;
    const T = E.R.taux || {};
    h += `<p class="tr-mu tr-p">Plafond et estimation proposés : la cible food cost du réseau, ${String(T.matiere || 40).replace('.', ',')} % du CA. Les factures réellement payées ne sont pas encore lues : tape-les dans les cases.</p>`;
    return h;
  }

  function rendPaiements(C, d) {
    // Le résumé (26/11/2026, §7.13) : le nombre de paiements récurrents (il était au pied de la liste) ; « À corriger » :
    // les paiements à 0 € (la rémunération du gérant d'un plan neuf), et TVA et ONSS quand aucun n'est encodé.
    const Lp = [];
    d.paiements.filter(p => !(+p.montant)).forEach(p => Lp.push({ sig: 'prize', txt: `${p.libelle || 'Paiement sans libellé'} : montant à fixer`, voir: `paiements,tr-pay-${p.id},,pa:${p.id}` }));
    if (!d.paiements.some(p => p.cat === 'TVA & ONSS' && +p.montant)) { Lp.push({ sig: 'prize', txt: 'TVA et ONSS pas encore encodées', voir: 'paiements,tr-pay-pied,,', title: 'Demande montants et échéances à ton comptable ; tant que c’est vide, ton plan est trop optimiste' }); }
    let h = resumeCourt({ aria: 'Les paiements récurrents', v: String(d.paiements.length), q: d.paiements.length > 1 ? 'paiements récurrents' : 'paiement récurrent',
      s: 'chacun tombe dans la ligne de sa catégorie, les semaines où il sort du compte', L: Lp, ok: 'Rien à corriger : chaque paiement a son montant.' });
    h += `<p class="tr-intro">Une ligne par paiement. « Chaque semaine » = toutes les semaines. « Chaque mois » = une fois par mois, la semaine indiquée (1 à 4 ; la semaine 1 est celle du premier lundi du mois). « Chaque trimestre » = janvier, avril, juillet et octobre, la semaine indiquée. Dates de début et de fin facultatives. Le plan se met à jour tout seul.</p>`;
    h += `<div class="tr-carte tr-carte-t"><div class="tr-defil"><div class="tr-pay">
      <div class="tr-pay-l tr-pay-hd"><span>Libellé</span><span title="La catégorie décide dans quelle ligne du plan le montant atterrit.">Catégorie</span><span class="d" title="Montant TTC réellement débité du compte à chaque échéance.">Montant (€)</span><span>Fréquence</span><span title="Pour un paiement mensuel ou trimestriel : la semaine du mois où il sort du compte, de 1 à 4.">Sem.</span><span title="Facultatif : avant cette date, rien n’est compté.">Premier paiement</span><span title="Facultatif : après cette date, rien n’est compté.">Dernier paiement</span><span class="d">Sur la période</span><span>Source / remarque</span><span></span></div>`;
    d.paiements.forEach((p, pi) => {
      const hebdo = p.freq === 'Chaque semaine';
      h += `<div class="tr-pay-l" id="tr-pay-${esc(p.id)}"><input class="tr-txt" data-trtxt="p:${esc(p.id)}:libelle" value="${esc(p.libelle)}" placeholder="Libellé">
        <select class="tr-sel" data-trsel="p:${esc(p.id)}:cat">${CATS.map(c => `<option${c === p.cat ? ' selected' : ''}>${esc(c)}</option>`).join('')}</select>
        ${champ('pa:' + p.id, p.montant, { cls: 'tr-in tr-in-b' })}
        <select class="tr-sel" data-trsel="p:${esc(p.id)}:freq">${FREQS.map(c => `<option${c === p.freq ? ' selected' : ''}>${esc(c)}</option>`).join('')}</select>
        <select class="tr-sel" data-trsel="p:${esc(p.id)}:sem"${hebdo ? ' disabled' : ''}><option value="">–</option>${[1, 2, 3, 4].map(k => `<option value="${k}"${+p.sem === k ? ' selected' : ''}>${k}</option>`).join('')}</select>
        <input class="tr-sel" type="date" data-trdate="p:${esc(p.id)}:debut" value="${esc(p.debut)}">
        <input class="tr-sel" type="date" data-trdate="p:${esc(p.id)}:fin" value="${esc(p.fin)}">
        <b class="d">${n(C.payTot[pi])}</b>
        <input class="tr-txt tr-txt-mu" data-trtxt="p:${esc(p.id)}:note" value="${esc(p.note)}" title="${esc(p.note)}" placeholder="—">
        <button type="button" class="tr-x" data-tra="delP:${esc(p.id)}" title="Supprimer ce paiement">×</button></div>`;
    });
    h += `<div class="tr-pied" id="tr-pay-pied"><button type="button" class="tr-btn" data-tra="addP"${d.paiements.length >= 50 ? ' disabled' : ''}>+ Ajouter un paiement</button></div></div></div></div>`;
    h += '<p class="tr-mu tr-p">Les paiements proposés d’un plan neuf viennent des postes du budget (Budget › Paramètres) : un taux du CA, traduit en euros par mois. Remplace-les par tes montants réels. TVA et ONSS ne sont pas préremplies : tant que tu ne les as pas encodées avec ton comptable, ton plan est trop optimiste.</p>';
    return h;
  }

  /**
   * L'onglet « Budget & étude » (14/11/2026, maquette B retenue, « fonds les deux onglets, lecture seule ») : la base
   * des ventes prévues ; puis, pour un exercice, mois par mois, l'étude de marché (saisonnalité, CA théorique), le budget
   * (CA, réalisé, atteinte, N-1, évolution, atterrissage), les charges du budget en euros jusqu'à la marge brute et au
   * disponible pour la rémunération, et le P&L réel face aux taux du budget ; enfin l'étude en carte.
   * Tout se lit dans le cockpit (src/tresorerie.php, /tresorerie/budget) ; rien ne s'y modifie, les liens y mènent.
   */
  function rendBudget(C, d, R, auj) {
    // Retirés le 14/11/2026 : la ligne « Lu dans le cockpit… » et ses liens, et la carte « Les ventes prévues du plan
    // partent de » (base, croissance, tendance). La base reste celle du plan : le budget validé, à défaut l'étude, puis
    // l'année passée.
    const S = E, B = S.B;
    let h = '';
    if (!B) {
      if (S.errB) { return h + `<div class="db-err">Budget et étude : ${esc(S.errB)} <button type="button" class="tr-lien" data-tra="relireB">Relire</button></div>`; }
      return h + '<div class="db-attente">Lecture du budget, de l’étude et du P&amp;L…</div>';
    }
    if (!Array.isArray(B.annees) || !B.annees.length) { return h + `<div class="db-err">Budget et étude : réponse incomplète du serveur. <button type="button" class="tr-lien" data-tra="relireB">Relire</button></div>`; }
    const anAuj = new Date(auj).getUTCFullYear();
    // Une année à venir sans budget encodé ne se montre pas (14/11/2026, « pour le moment retire 2027 ») : elle revient
    // d'elle-même quand son budget est encodé au cockpit, ou quand elle commence.
    const ans = anneesVisibles(B, anAuj);
    if (!ans.includes(S.anB)) { S.anB = ans.includes(anAuj) ? anAuj : ans[0]; }
    const an = S.anB, ex = (B.exercices || []).find(x => x.annee === an) || { mois: [], moisBudget: 0, moisTheorique: 0 };
    const statut = x => x.valideLe ? 'validé le ' + x.valideLe.split('-').reverse().join('/') : (x.moisBudget ? 'encodé, pas encore validé' : (x.moisTheorique ? 'pas de budget encodé : l’étude' : 'ni budget ni étude'));
    const court = x => x.valideLe ? 'validé' : (x.moisBudget ? 'budget encodé' : (x.moisTheorique ? 'étude (pas de budget)' : 'rien d’encodé'));
    const M = Array.from({ length: 12 }, (_, i) => (R.mois || []).find(m => m.ym === an + '-' + String(i + 1).padStart(2, '0')) || {});
    const X = Array.from({ length: 12 }, (_, i) => (ex.mois || [])[i] || {});
    const base = i => X[i].budget != null ? X[i].budget : (X[i].theorique != null ? X[i].theorique : null);
    const parBudget = ex.moisBudget > 0;
    const reel = {}; (B.reel || []).forEach(r => { reel[r.ym] = r; });
    const pm = ventesParMois(C), cur = isoDe(auj).slice(0, 7), ymI = i => an + '-' + String(i + 1).padStart(2, '0');
    const ratio = (a, b) => a != null && b ? a / b - 1 : null;
    const somme = arr => { let t = 0, vu = false; arr.forEach(v => { if (v != null) { t += +v; vu = true; } }); return vu ? t : null; };
    const att = i => (M[i].avantPlan != null || pm[ymI(i)]) ? (+M[i].avantPlan || 0) + (pm[ymI(i)] || 0) : null;
    const clos = i => !!M[i].complet;
    const lignes = [];
    const sec = t => lignes.push(`<tr><td class="sec" colspan="14">${t}</td></tr>`);
    const L = (lab, vals, tot, cls, tr) => lignes.push(`<tr class="${tr || ''}"><th>${lab}</th>${vals.map((v, i) => `<td class="${typeof cls === 'function' ? cls(i) : (cls || '')}">${v}</td>`).join('')}<td>${tot == null ? '' : tot}</td></tr>`);
    const nn = v => v == null ? '–' : n(v);
    const vert = (r, bon) => r == null ? '' : (bon(r) ? 'g' : 'k');
    // L'étude
    const et = ex.etude, pot = et && et.potentielMaturite, mon = (et && et.monteeEnRegime) || {};
    const pctAnnee = k => k == null ? null : (k >= 4 ? 100 : (mon['a' + k] != null ? +mon['a' + k] : null));
    const pa = et ? pctAnnee(et.anneeExploitation) : null;
    sec('L’étude de marché · ' + (pot ? 'potentiel ' + eur(pot) + ' à maturité' : 'pas d’étude encodée') + (et && et.anneeExploitation ? ' · année ' + et.anneeExploitation + (pa != null ? ', ' + pa + ' %' : '') : ''));
    const sais = ex.saisonnalite;
    L('Saisonnalité ' + (ex.saisonnaliteSource === 'reseau' ? 'du réseau' : 'de l’étude'), sais ? sais.map(v => String(Math.round(+v * 10) / 10).replace('.', ',') + ' %') : Array(12).fill('–'), sais ? '100 %' : '', 'mu');
    L('CA théorique de l’étude', X.map(x => nn(x.theorique)), nn(ex.totalTheorique));
    sec('Le budget · ' + statut(ex));
    L('CA au budget', X.map(x => nn(x.budget)), nn(ex.totalBudget), '', 'fort');
    L('Réalisé (caisse)', M.map((m, i) => m.realise == null ? '–' : n(m.realise) + (clos(i) ? '' : ' *')), nn(somme(M.map(m => m.realise))));
    const att1 = M.map((m, i) => clos(i) ? ratio(m.realise, base(i)) : null);
    const iClos = M.map((m, i) => i).filter(i => clos(i) && M[i].realise != null && base(i));
    L('Atteinte ' + (parBudget ? 'du budget' : 'de l’étude'), att1.map(r => r == null ? '–' : pctS(r)), iClos.length ? pctS(ratio(somme(iClos.map(i => M[i].realise)), somme(iClos.map(base)))) : '', i => vert(att1[i], r => r >= 0));
    // Un mois N-1 où le magasin n'avait pas encore ouvert tout le mois (ouverture en cours de mois) ne se compare pas :
    // six jours de vente face à un mois entier, c'est « + 1 005 % ».
    const pv = R.premiereVente || null, n1Partiel = i => !!(pv && M[i].n1 != null && pv > (an - 1) + '-' + String(i + 1).padStart(2, '0') + '-01');
    lignes.push(`<tr><th>Année passée (N-1)</th>${M.map((m, i) => n1Partiel(i) ? `<td class="mu" title="Mois incomplet : première vente le ${pv.split('-').reverse().join('/')}"><i>${nn(m.n1)}</i> ‡</td>` : `<td class="mu">${nn(m.n1)}</td>`).join('')}<td>${nn(somme(M.map(m => m.n1)))}</td></tr>`);
    const evo = M.map((m, i) => clos(i) && !n1Partiel(i) ? ratio(m.realise, m.n1) : null), iEvo = M.map((m, i) => i).filter(i => clos(i) && !n1Partiel(i) && M[i].realise != null && M[i].n1);
    L('Évolution face à N-1', evo.map(r => r == null ? '–' : pctS(r)), iEvo.length ? pctS(ratio(somme(iEvo.map(i => M[i].realise)), somme(iEvo.map(i => M[i].n1)))) : '', i => vert(evo[i], r => r >= 0));
    const A = M.map((m, i) => att(i)), toutA = A.every(v => v != null);
    L('Atterrissage : réalisé, puis plan', A.map(nn), toutA ? n(somme(A)) : '', 'pl');
    const aB = A.map((v, i) => ratio(v, base(i)));
    L('Atterrissage face ' + (parBudget ? 'au budget' : 'à l’étude'), aB.map(r => r == null ? '–' : pctS(r)), toutA ? pctS(ratio(somme(A), somme(X.map((x, i) => base(i))))) : '', 'mu');
    // Les charges du budget, en euros
    const ch = (B.charges || []).map(c => Object.assign({ pct: c.pctValide > 0 ? c.pctValide : c.pctReseau }, c)).filter(c => c.pct > 0);
    if (ch.length) {
      sec('Les charges au budget · € par mois = taux × ' + (parBudget ? 'CA au budget' : 'CA théorique de l’étude'));
      const bases = X.map((x, i) => base(i)), tB = somme(bases);
      ch.forEach(c => L(`${esc(c.poste)} <small class="tr-mu">${String(c.pct).replace('.', ',')} %${c.pctValide > 0 && c.pctReseau > 0 && c.pctValide !== c.pctReseau ? ' · réseau ' + String(c.pctReseau).replace('.', ',') + ' %' : ''}</small>`, bases.map(b => b == null ? '–' : n(c.pct / 100 * b)), tB == null ? '' : n(c.pct / 100 * tB), 'mu'));
      const pMat = ch.filter(c => c.matiere).reduce((t, c) => t + c.pct, 0), pTot = ch.reduce((t, c) => t + c.pct, 0);
      const nomP = re => ((B.paliers || []).find(p => re.test(p.droite || '')) || {}).nom;
      if (pMat > 0) { L(`${esc(nomP(/^cat:/) || 'Marge brute')} <small class="tr-mu">${pct(1 - pMat / 100)}</small>`, bases.map(b => b == null ? '–' : n((1 - pMat / 100) * b)), tB == null ? '' : n((1 - pMat / 100) * tB), '', 'fort'); }
      L(`${esc(nomP(/^tout$/) || 'Disponible pour la rémunération')} <small class="tr-mu">${pct(1 - pTot / 100)}</small>`, bases.map(b => b == null ? '–' : n((1 - pTot / 100) * b)), tB == null ? '' : n((1 - pTot / 100) * tB), '', 'fort');
    }
    // Le réel du P&L, mois clos
    const T = R.taux || {};
    sec('Le réel du P&amp;L (panel), mois clos · face aux taux du budget');
    const pnl = (k, i) => clos(i) && reel[ymI(i)] && reel[ymI(i)][k] != null ? +reel[ymI(i)][k] : null;
    // Les échelles du design system (§7.13, 26/11/2026) : un taux de charge dans sa cible --green, au-dessus --prize ; la
    // marge nette en perte --stop, de 0 à 20 % --prize, 20 % et plus --green. Les mots sont dans la légende sous le tableau.
    const ligneP = (lab, k, seuil, haut) => { const v = M.map((m, i) => pnl(k, i)); L(lab, v.map(x => x == null ? '–' : p1(x)), '', i => v[i] == null || seuil == null ? '' : (haut ? (v[i] > seuil + 0.05 ? 'o' : 'g') : (v[i] < seuil ? 'k' : (v[i] < 20 ? 'o' : 'g')))); };
    ligneP(`Matière <small class="tr-mu">cible ${p1(T.matiere)}</small>`, 'matiere', T.matiere, true);
    ligneP(`Personnel <small class="tr-mu">cible ${p1(T.personnel)}</small>`, 'personnel', T.personnel, true);
    ligneP(`Frais généraux <small class="tr-mu">repère ${p1(T.fraisGeneraux)}</small>`, 'fraisGeneraux', T.fraisGeneraux, true);
    ligneP('Marge nette', 'marge', 0, false);
    // Ni budget, ni étude, ni vente, ni année passée : une phrase plutôt qu'un mur de tirets.
    const vide = !ex.moisBudget && !ex.moisTheorique && M.every(m => m.realise == null && m.n1 == null);
    const pills = ans.map(y => { const x = (B.exercices || []).find(e => e.annee === y) || {}; return `<button type="button" class="tr-pil${y === an ? ' on' : ''}" data-tra="anb:${y}">${y} · ${court(x)}</button>`; }).join('');
    if (vide) {
      return h + `<div class="tr-carte"><div class="tr-cbar"><div class="tr-h3">Le budget, mois par mois</div><div class="tr-ctl">${pills}</div></div>
        <div class="tr-note">Pour ${an}, ni budget, ni étude de marché, ni vente lue : rien à mettre côte à côte. Le budget et l’étude s’encodent dans le cockpit, avec le consultant ; l’onglet les reprendra tout seul.</div></div>`;
    }
    h += `<div class="tr-carte tr-carte-t"><div class="tr-cbar"><div class="tr-h3">Le budget, mois par mois</div><div class="tr-ctl">${ans.map(y => { const x = (B.exercices || []).find(e => e.annee === y) || {}; return `<button type="button" class="tr-pil${y === an ? ' on' : ''}" data-tra="anb:${y}">${y} · ${court(x)}</button>`; }).join('')}</div></div>
      <div class="tr-defil"><table class="tr-tab tr-tab-b"><thead><tr><th></th>${MO.map((m, i) => `<th class="${ymI(i) === cur ? 'cur' : ''}">${m}</th>`).join('')}<th>Total</th></tr></thead><tbody>${lignes.join('')}</tbody></table></div>
      <div class="tr-note tr-p tr-leg-b">€ TTC · * mois en cours, à ce jour. <span><i class="trs-ic trs-ok" aria-hidden="true"></i>vert : atteint, dans la cible, marge nette de 20 % et plus</span> <span><i class="trs-ic trs-prize" aria-hidden="true"></i>or : au-dessus de la cible, marge nette sous 20 %</span> <span><i class="trs-ic trs-stop" aria-hidden="true"></i>rouge : sous le budget, sous l’année passée, perte</span></div></div>`;
    // La carte « Le budget, exercice par exercice » est retirée (14/11/2026) : la validation est dans l'entête de la
    // section budget et sur le bouton de l'année, les charges dans la grille.
    h += carteEtude(ex, an);
    const src = liste(R.sources);
    h += `<p class="tr-mu tr-p">Ventes : ${src.length ? src.map(x => x === 'panel' ? 'le panel (jour par jour)' : 'la copie de caisse').join(' et ') : 'aucune vente lue'}${R.premiereVente ? ', depuis le ' + R.premiereVente.split('-').reverse().join('/') : ''}.</p>`;
    return h;
  }
  const p1 = v => v == null || !isFinite(v) ? '–' : (Math.round(v * 10) / 10).toFixed(1).replace('.', ',').replace('-', '− ') + ' %';

  /** L'étude de marché d'un exercice : potentiel, montée en régime (l'année de l'exercice entourée), saisonnalité. */
  function carteEtude(ex, an) {
    const et = ex.etude;
    if (!et || !et.potentielMaturite) { return `<div class="tr-carte"><div class="tr-carte-hd"><span class="tr-k">L’étude de marché</span></div><div class="tr-note">Pas d’étude de marché encodée pour ce magasin en ${an} (cockpit › Budget, avec le consultant).</div></div>`; }
    const pot = +et.potentielMaturite, mon = et.monteeEnRegime || {}, k0 = et.anneeExploitation;
    const annexe = et.annexe && /^https?:\/\//.test(String(et.annexe.url || '')) ? `<a href="${esc(et.annexe.url)}" target="_blank" rel="noopener">${esc(et.annexe.nom || 'l’étude jointe')} ↗</a>` : 'aucune annexe jointe';
    const dt = et.date ? 'du ' + String(et.date).slice(0, 10).split('-').reverse().join('/') : 'non datée';
    const cartes = [1, 2, 3, 4].map(k => {
      const pc = k >= 4 ? 100 : (mon['a' + k] != null ? +mon['a' + k] : null), y = k0 ? an - k0 + k : null;
      return `<div class="${k === k0 || (k === 4 && k0 >= 4) ? 'ici' : ''}"><span>Année ${k === 4 ? '4 et +' : k}${y ? ' · ' + y : ''}</span><b>${pc == null ? '–' : eur(pot * pc / 100)}</b><small>${pc == null ? 'non renseignée' : pc + ' % du potentiel'}</small></div>`;
    }).join('');
    const sais = ex.saisonnalite, mx = sais ? Math.max(...sais.map(Number)) || 1 : 1;
    return `<div class="tr-carte"><div class="tr-carte-hd"><span class="tr-k">L’étude de marché</span><span class="tr-mu">${esc(dt)} · ${et.source ? esc(et.source) : 'source non renseignée'} · ${annexe}</span></div>
      <div class="tr-pot"><span class="tr-titre">Potentiel à maturité</span><b>${eur(pot)} par an</b><span class="tr-mu">${et.potentielMenages ? n(et.potentielMenages) + ' ménages' : 'ménages du potentiel : non renseignés'}</span></div>
      <div><div class="tr-mu tr-p">La montée en régime : ce que l’étude attend de chaque année d’exploitation</div><div class="tr-mont">${cartes}</div></div>
      ${sais ? `<div><div class="tr-mu tr-p">La saisonnalité${ex.saisonnaliteSource === 'reseau' ? ' (courbe du réseau, l’étude n’en a pas)' : ''} : la part de l’année de chaque mois</div><div class="tr-sais">${sais.map((v, i) => `<div><span>${String(Math.round(+v * 10) / 10).replace('.', ',')} %</span><i style="height:${Math.round(48 * v / mx)}px"></i><span>${MO[i].replace('.', '')}</span></div>`).join('')}</div></div>` : ''}</div>`;
  }

  /** Les exercices montrés : ceux qui ont commencé, et ceux à venir dont le budget est déjà encodé. */
  function anneesVisibles(B, anAuj) {
    const v = B.annees.filter(y => y <= anAuj || ((B.exercices || []).find(e => e.annee === y) || {}).moisBudget > 0);
    return v.length ? v : [B.annees[0]];
  }

  function rendGuide(C, d, R) {
    const W = C.W, N = C.N;
    const etape = (k, t, s) => `<div class="tr-etape"><span>${k}</span><div><b>${t}</b><p>${s}</p></div></div>`;
    return `<div class="tr-guide">
      <h3>Plan de trésorerie, du ${esc(dLong(W[0].ms))} au ${esc(dLong(W[N - 1].dimanche))} — comment t’en servir</h3>
      <p>Ce tableau répond à une seule question : est-ce que tu peux payer tout le monde dans les semaines qui viennent. Il ne ment pas, à condition que toi non plus.</p>
      <div class="tr-k">La routine du dimanche soir</div>
      ${etape(1, 'Le solde réel', 'Tu ouvres ta banque et tu tapes le solde du compte dans « Routine du dimanche » (ou la ligne « Cash réel en banque (dimanche) » du plan). Le vrai chiffre, pas une estimation.')}
      ${etape(2, 'L’écart', `Juste en dessous, l’écart entre le réel et le prévu. Plus de ${n(SEUIL_ECART)} € : tu trouves la cause avant lundi. Un écart qu’on n’explique pas revient toujours, en plus gros.`)}
      ${etape(3, 'Les 4 semaines à venir', 'Tu corriges tes ventes prévues (onglet Plan), les montants à payer à chaque fournisseur (onglet Fournisseurs) et les paiements exceptionnels. Un montant calculé (marchandises, gérant, personnel, frais…) qui n’est pas le bon cette semaine-là : double-clic sur la case et tu tapes le vrai montant, pour cette semaine seulement. Vider la case revient au calcul.')}
      ${etape(4, 'La décision', 'Tu lis le haut de l’onglet Plan et la ligne « Cash fin de semaine (prévu) » ; l’état de chaque semaine est écrit en tête de sa colonne. Sous le coussin : tu passes sous ton coussin. Découvert : tu ne peux pas tout payer. Tu décides tout de suite quoi décaler et tu préviens avant l’échéance, pas après.')}
      <div class="tr-k">Ce qui est repris tout seul</div>
      <div class="tr-def"><b>Ce qui a été fait</b><span>Une semaine close prend les ventes réelles de la caisse : tu n’as plus à les taper. Le mois en cours et les mois passés sont dans l’onglet « Budget & étude ».</span>
      <b>Le budget validé</b><span>Le CA budget de chaque mois, réparti sur ses semaines au profil de l’an passé : la base des ventes prévues. Ses taux donnent le plafond matière, le repère du personnel et, pour un plan neuf, les paiements proposés.</span>
      <b>L’année passée</b><span>Les ventes de la même semaine un an plus tôt : un repère sous les encaissements, et la base des ventes quand il n’y a ni budget ni étude.</span></div>
      <div class="tr-k">Les couleurs</div>
      <div class="tr-def tr-def-c"><span class="tr-ex abr">6 200</span><span>Un chiffre réel que toi seul connais : solde bancaire du dimanche, cash de départ, coussin de sécurité.</span>
      <span class="tr-ex">14 000</span><span>Une prévision que tu modifies : ventes, montants fournisseurs, paiements ponctuels.</span>
      <span class="tr-ex est">≈ 14 000</span><span>Une estimation : la base (budget ou N-1) ou l’estimation du fournisseur (un % des ventes ou un montant fixe par semaine), tant que tu n’as rien tapé.</span>
      <span class="tr-ex reel">12 840</span><span>Le réel de la caisse : une semaine close.</span>
      <span class="tr-ex nu">8 500</span><span>Un calcul automatique. Double-clic dessus pour le remplacer, cette semaine seulement ; les totaux, eux, se corrigent par les cases saisies.</span>
      <span class="tr-ex force">8 200</span><span>Un montant saisi au double-clic pour cette semaine seulement, à la place du calcul.</span>
      <span class="tr-ex bas">4 210</span><span>Fond or, « sous le coussin » : tu passes sous ton coussin de sécurité.</span>
      <span class="tr-ex neg">−1 250</span><span>Fond rouge, « découvert » : le compte est à découvert, tu ne peux pas tout payer.</span></div>
      <div class="tr-savoir"><div class="tr-k">À savoir</div>
      <span>Tous les montants sont en € TTC : ce qui entre et sort réellement du compte.</span>
      <span>TVA et ONSS ne sont pas préremplies. Tant que tu ne les as pas encodées dans Paiements avec ton comptable, ton plan est trop optimiste.</span>
      <span>Un paiement mensuel tombe la semaine 1, 2, 3 ou 4 du mois. La semaine 1 est celle du premier lundi du mois.</span>
      <span>Le plan est enregistré pour le magasin : ton consultant voit le même. Si vous le modifiez en même temps, le second est prévenu au lieu d’écraser le premier.</span></div></div>`;
  }

  /* --- les gestes --------------------------------------------------------------------------------------------------- */

  /** Une valeur chiffrée validée (sortie du champ ou Entrée). */
  function valider(cle, v) {
    // « #dim » : le même chiffre saisi depuis la carte du dimanche (deux champs, une seule valeur).
    const [k, a, b] = cle.split('#')[0].split(':');
    // Un solde tapé remplace l'avertissement d'un chiffre repris d'un ancien fichier.
    if (k === 'start') { return maj(d => { d.startCash = v; delete d.startCashNote; }); }
    if (k === 'coussin') { return maj(d => { d.coussin = v == null ? 0 : v; }); }
    if (k === 'plafond') { return maj(d => { d.plafond = v == null ? 0 : v / 100; }); }
    if (k === 's') { return maj(d => { if (v == null) { delete d.ventes[a]; } else { d.ventes[a] = v; } }); }
    if (k === 'p') { return maj(d => { if (!v) { delete d.ponct[a]; } else { d.ponct[a] = v; } }); }
    if (k === 'r') { return maj(d => { if (v == null) { delete d.reel[a]; } else { d.reel[a] = v; } }); }
    if (k === 'fp') { return maj(d => { const s = d.fournisseurs.find(x => x.id === a); if (s) { s.pct = v == null ? 0 : v / 100; } }); }
    if (k === 'ff') { return maj(d => { const s = d.fournisseurs.find(x => x.id === a); if (s) { s.fixe = v == null ? 0 : v; } }); }
    if (k === 'fa') { return maj(d => { const s = d.fournisseurs.find(x => x.id === a); if (s) { if (v == null) { delete s.montants[b]; } else { s.montants[b] = v; } } }); }
    if (k === 'pa') { return maj(d => { const p = d.paiements.find(x => x.id === a); if (p) { p.montant = v == null ? 0 : v; } }); }
    if (k === 'h') { return maj(d => { const x = d.hors.find(y => y.id === a); if (x) { x.montant = v; } }); }
    if (k === 'f') {
      return maj(d => {
        const F = d.forces = objet(d.forces), m = F[a] = objet(F[a]);
        if (v == null) { delete m[b]; } else { m[b] = v; }
        if (!Object.keys(m).length) { delete F[a]; }
      });
    }
  }

  function action(cmd) {
    const S = E; if (!S) { return; }
    const [k, a] = [cmd.slice(0, cmd.indexOf(':') < 0 ? cmd.length : cmd.indexOf(':')), cmd.indexOf(':') < 0 ? '' : cmd.slice(cmd.indexOf(':') + 1)];
    if (k === 'onglet') { S.onglet = a; if (a === 'budget' && !S.B && !S.lectB) { chargerBudget(false); } return rendre(); }
    if (k === 'anb') { S.anB = +a; return rendre(); }
    if (k === 'relireB') { S.errB = null; chargerBudget(true); return rendre(); }
    if (k === 'relire') { return charger(true); }
    if (k === 'reessayer') { S.sale = true; return enregistrer(); }
    if (!S.R || !S.data) { return; }
    const C = calcul(S.data, S.R, jourUTC()), F = fenetre(C);
    if (k === 'voir') { return voir(a, C, F); }
    if (k === 'fen') { S.fen = a; S.decal = null; return rendre(); }
    if (k === 'nav') { S.decal = +a === 0 ? null : F.borne(F.decal + (+a) * F.nW); return rendre(); }
    if (k === 'barre') { S.decal = F.borne(+a - (F.nW >= C.N ? 0 : 1)); return rendre(); }
    if (k === 'fmode') { const [id, m] = a.split(':'); return maj(d => { const s = d.fournisseurs.find(x => x.id === id); if (s) { s.mode = m === 'fixe' ? 'fixe' : 'pct'; } }); }
    if (k === 'addF') { return maj(d => { if (d.fournisseurs.length < 15) { d.fournisseurs.push({ id: uid(), nom: '', mode: 'pct', pct: 0, fixe: 0, montants: {} }); } }); }
    if (k === 'delF') { return maj(d => { d.fournisseurs = d.fournisseurs.filter(x => x.id !== a); }); }
    if (k === 'addP') { return maj(d => { if (d.paiements.length < 50) { d.paiements.push({ id: uid(), libelle: '', cat: 'Frais fixes', montant: 0, freq: 'Chaque mois', sem: 1, debut: '', fin: '', note: '' }); } }); }
    if (k === 'delP') { return maj(d => { d.paiements = d.paiements.filter(x => x.id !== a); }); }
    if (k === 'addH') { return maj(d => { if (d.hors.length < 50) { d.hors.push({ id: uid(), libelle: 'Nouvelle dette', montant: null, note: '' }); } }); }
    if (k === 'delH') { return maj(d => { d.hors = d.hors.filter(x => x.id !== a); }); }
    if (k === 'reprendre') {
      const c = S.conflit || {};
      S.conflit = null; S.sale = false; S.version = c.version || 0; S.majLe = c.majLe || null;
      S.data = c.plan ? normaliser(c.plan) : null; S.neuf = !c.plan;
      if (S.data && S.data.debut !== S.debut) { S.debut = S.data.debut; S.R = null; S.B = null; return charger(false); }
      if (!S.data) { S.data = defauts(S.R, S.debut); }
      return rendre();
    }
  }

  /** Les écouteurs d'un élément racine : posés une fois, tout passe par eux (délégation). */
  function brancher(el) {
    if (el.dataset.trBranche) { return; }
    el.dataset.trBranche = '1';
    el.addEventListener('click', e => { const b = e.target.closest('[data-tra]'); if (b && el.contains(b) && !b.disabled) { action(b.dataset.tra); } });
    el.addEventListener('dblclick', e => {
      const c = e.target.closest('[data-trdbl]'); if (!c || !el.contains(c) || !E) { return; }
      e.preventDefault();
      E.edition = c.dataset.trdbl; E.brouillon = null;
      rendre();
      const i = racine.querySelector(`[data-trn="${CSS.escape(E.edition)}"]`);
      if (i) { i.focus(); }
    });
    el.addEventListener('focusin', e => {
      const t = e.target; if (!E || !t.dataset || t.dataset.trn == null) { return; }
      const k = t.dataset.trn; if (E.brouillon && E.brouillon.cle === k) { return; }
      E.brouillon = { cle: k, texte: E.fmt[k] != null ? E.fmt[k] : '' };
      t.value = E.brouillon.texte;
      // Sélectionner un instant plus tard, et seulement si le champ a encore la main : sous Chrome, select() la reprend
      // (une case quittée aussitôt par Tab la volait à la suivante).
      setTimeout(() => { if (document.activeElement === t) { try { t.select(); } catch (x) { /* champ sans sélection */ } } }, 0);
    });
    el.addEventListener('input', e => { const t = e.target; if (E && E.brouillon && t.dataset && t.dataset.trn === E.brouillon.cle) { E.brouillon.texte = t.value; } });
    el.addEventListener('keydown', e => {
      const t = e.target; if (!t.dataset) { return; }
      if (t.dataset.trn != null) {
        if (e.key === 'Enter') { e.preventDefault(); t.blur(); }
        if (e.key === 'Escape') { E.annule = true; t.blur(); }
      } else if (t.dataset.trtxt != null && e.key === 'Enter') { t.blur(); }
    });
    // La sortie d'un champ se juge un instant plus tard : Tab a déjà donné la main au champ suivant (son brouillon
    // a remplacé celui-ci), et un redessin qui retire le champ en saisie (Chrome le fait sortir) le redessine aussitôt
    // avec la même saisie — celle-là ne se valide pas, elle continue.
    el.addEventListener('focusout', e => {
      const t = e.target; if (!E || !t.dataset || t.dataset.trn == null) { return; }
      const k = t.dataset.trn, b = E.brouillon, S = E;
      if (!b || b.cle !== k) { return; }
      setTimeout(() => {
        if (!t.isConnected && S.brouillon === b && racine && racine.querySelector(`[data-trn="${CSS.escape(k)}"]`)) { return; }
        if (S.brouillon === b) { S.brouillon = null; }
        // La case saisie au double-clic redevient une case calculée (ou « saisie ») une fois quittée.
        if (S.edition === k) { S.edition = null; }
        if (S.annule) { S.annule = false; return planifierRendu(); }
        const v = lireNombre(b.texte);
        if (v === undefined || b.texte === S.fmt[k]) { return planifierRendu(); }
        valider(k, v);
      }, 0);
    });
    el.addEventListener('change', e => {
      const t = e.target; if (!E || !t.dataset) { return; }
      const ref = t.dataset.trtxt || t.dataset.trsel || t.dataset.trdate; if (!ref) { return; }
      const [g, id, champ2] = ref.split(':'), v = t.value;
      maj(d => {
        const L = g === 'f' ? d.fournisseurs : (g === 'p' ? d.paiements : d.hors);
        const x = L.find(y => y.id === id); if (!x) { return; }
        if (champ2 === 'sem') { x.sem = v ? +v : null; }
        else if (champ2 === 'freq') { x.freq = v; if (v === 'Chaque semaine') { x.sem = null; } else if (!x.sem) { x.sem = 1; } }
        else { x[champ2] = v; }
      });
    });
  }

  // Une saisie en attente part avant que la page se ferme.
  window.addEventListener('pagehide', () => {
    const S = E; if (!S || !S.sale || S.envoi || S.conflit) { return; }
    try {
      fetch(ctx.apiBase + '/tresorerie/plan', { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ shop: S.shop, version: S.version, donnees: S.data }) });
    } catch (x) { /* la page se ferme */ }
  });

  window.DashTresorerie = {
    /** Monte (ou remonte, après un redessin du dashboard) le module dans `el`, pour `o.shop`. */
    mount(el, o) {
      ctx = Object.assign({}, ctx, o || {});
      const shop = String(o.shop);
      if (!ETATS[shop]) { ETATS[shop] = nouvelEtat(shop); }
      E = ETATS[shop]; racine = el;
      // L'onglet demandé par la page hôte (une adresse « vue=frais » d'avant le 22/11/2026, le lien « Frais ▸ » du P&L).
      if (o.onglet && (['plan', 'fournisseurs', 'paiements', 'budget', 'guide'].includes(o.onglet) || (ctx.extras || []).some(x => x && x.cle === o.onglet))) { E.onglet = o.onglet; }
      brancher(el);
      if (!E.R && !E.lecture) { charger(false); } else { rendre(); }
    },
    /** Relire les repères (le bouton « ↻ Relire » du dashboard) ; les saisies en cours sont gardées. */
    relire() { if (E) { charger(true); } },
    /** L'onglet affiché : la page hôte relit ce qu'un onglet prêté montre. */
    onglet() { return E ? E.onglet : null; },
    // Pour les tests : le calcul et le plan neuf, sans écran.
    _calcul: calcul, _defauts: defauts, _normaliser: normaliser
  };
})();
