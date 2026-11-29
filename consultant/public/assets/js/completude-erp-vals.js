/* Cockpit CEO — Complétude ERP › les jauges (29/11/2026, maquette consultant/docs/maquettes/completude-erp). Ce que TF
 * Buddy sait de ce qui se vend : huit jauges pondérées par les ventes des 8 dernières semaines du réseau, ce qui manque le
 * plus, l'écran où le compléter. Les formules (groupe « Bundle & Promotion ») sont écartées. Tout par l'API de TF Buddy.
 * Serveur : consultant/src/completude_erp.php. Gabarit : completude-erp-tpl.js. */
import { readOne } from './api.js';

const nf = (n, d) => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d }).replace(/[  ]/g, ' ');
const eur = v => nf(v, 0) + ' €';
const dateFr = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) : '';
/** Vert à 95 % et plus, or de 80 à 95 %, rouge en dessous. */
const ton = p => p == null ? '' : p >= 95 ? 'ok' : p >= 80 ? 'or' : 'ko';

function charger(app, frais){
  const L = app.state.cjL;
  if (!frais && L && (L.d || L.chargement)) { return; }
  app.setState({ cjL: { chargement: true, d: L ? L.d : null } });
  readOne('/produits/completude' + (frais ? '?rafraichir=1' : '')).then(d => app.setState({ cjL: { chargement: false, d: d || { error: 'injoignable' } } }));
}

export function valsCompletude(app, c){
  charger(app, false);
  const LL = app.state.cjL || {};
  const D = LL.d && !LL.d.error ? LL.d : null;
  const v = { chargement: !!LL.chargement && !D, erreur: LL.d && LL.d.error ? (LL.d.error === 'injoignable' ? 'Le serveur du cockpit ou TF Buddy n’a pas répondu : réessayez dans un instant.' : LL.d.error) : null };
  c.cj = v;
  if (!D) { return; }
  const J = D.jauges || [];
  v.entete = { total: eur(D.total), periode: 'du ' + dateFr((D.periode || {}).du) + ' au ' + dateFr((D.periode || {}).au) + ', ' + (D.magasins || 0) + ' magasins',
    bons: J.filter(j => j.pct != null && j.pct >= 95).length, n: J.length, formules: D.formules ? eur(D.formules) : null,
    fiches: D.fichesLues != null && D.fichesLues < 100 ? nf(D.fichesLues, 1) + ' %' : null,
    relire: LL.chargement ? null : () => charger(app, true), relecture: !!LL.chargement };
  const groupes = [];
  J.forEach(j => {
    let g = groupes.find(x => x.nom === j.groupe);
    if (!g) { g = { nom: j.groupe, jauges: [] }; groupes.push(g); }
    const C = j.compte;
    // Le message : les euros qui manquent ; pour la jauge des matières, comptée en matières ; sans mesure, pourquoi.
    const message = j.pct == null ? { gras: '', txt: j.motif || 'pas encore mesuré' }
      : C ? { gras: C.enRecette + ' matières sur ' + C.enStock, txt: 'en stock sont dans une recette vendue · ' + C.jamais + ' jamais · ' + C.doublons + ' doublon' + (C.doublons > 1 ? 's' : '') + ' possible' + (C.doublons > 1 ? 's' : '') }
      : { gras: eur(j.manque), txt: j.txt };
    g.jauges.push({ titre: j.titre, pct: j.pct == null ? '—' : nf(j.pct, 1) + ' %', largeur: j.pct || 0, ton: ton(j.pct), message,
      fiche: j.fiche, top: (j.top || []).map(t => ({ nom: t.nom, ca: t.note || (C ? eur(t.ca) + ' en stock' : eur(t.ca)) })),
      page: ({ catSections: 'Catégories et sections', paramProduits: 'Paramétrage produits', verifRecettes: 'Recettes à corriger', verifMatieres: 'Matières & inventaires' })[j.page] || j.page,
      ouvrir: () => app.setState({ screen: j.page }) });
  });
  v.groupes = groupes;
  v.marges = marges(D.marges);
  v.produits = produits(app, D.marges && D.marges.parProduit, (D.marges && D.marges.categories) || []);
}

/* Les produits, marge technique 2,85 (29/11/2026, maquette produits-coef-apres.png ; « tout HT ») : par produit, le prix de
 * vente HT, la marge technique actuelle, le prix d'achat théorique (vente ÷ 2,85), l'actuel, la différence par pièce et sur
 * 8 semaines ; les plus gros écarts d'abord, un filtre par catégorie ; les coûts au-dessus du prix de vente à part. */
const prix = v => nf(v, 2) + ' €';
const signe = v => (v > 0 ? '+' : v < 0 ? '−' : '') + nf(Math.abs(v), 2) + ' €';
function produits(app, P, cats){
  if (!P || !((P.lignes || []).length + (P.aVerifier || []).length)) { return null; }
  const cat = app.state.cjCat || '', tout = !!app.state.cjTout, coef = P.coef;
  const tonC = c => c >= coef ? 'ok' : c >= 2.5 ? 'or' : 'ko';
  const dans = r => !cat || r.cat === cat;
  const L = P.lignes.filter(dans), V = (P.aVerifier || []).filter(dans);
  const montre = tout ? L : L.slice(0, P.top), reste = tout ? [] : L.slice(P.top);
  const positif = A => A.reduce((a, r) => a + (r.ecart > 0 ? r.ecart : 0), 0);
  const presentes = new Set(P.lignes.concat(P.aVerifier || []).map(r => r.cat));
  return {
    coef: nf(coef, 2), top: String(P.top),
    options: [{ v: '', t: 'Toutes', on: !cat }].concat(cats.filter(c => presentes.has(c.cat)).map(c => ({ v: c.cat, t: c.cat, on: c.cat === cat }))),
    choisir: e => app.setState({ cjCat: e.target.value, cjTout: false }),
    lignes: montre.map(r => ({ nom: r.nom, sous: r.cat + ' · ' + nf(r.q, 0) + ' pièce' + (r.q > 1 ? 's' : ''), pv: prix(r.pv), coef: nf(r.coef, 2), tc: tonC(r.coef),
      th: prix(r.th), pa: prix(r.pa), diff: signe(r.diff), td: r.diff > 0 ? 'ko' : 'ok', ecart: r.ecart > 0 ? nf(r.ecart, 0) + ' €' : '·', te: r.ecart > 0 ? 'g' : 'mu' })),
    reste: reste.length ? { n: reste.length + ' autre' + (reste.length > 1 ? 's' : '') + ' produit' + (reste.length > 1 ? 's' : ''), ecart: nf(positif(reste), 0) + ' €', voir: () => app.setState({ cjTout: true }) } : null,
    reduire: tout && L.length > P.top ? () => app.setState({ cjTout: false }) : null,
    tot: { nom: cat ? cat : 'Tous', sous: L.length + ' produit' + (L.length > 1 ? 's' : '') + ' au coût complet · ' + L.filter(r => r.ecart > 0).length + ' achetés au-dessus du théorique', ecart: nf(positif(L), 0) + ' €' },
    verifier: V.length ? { n: V.length + ' recette' + (V.length > 1 ? 's' : '') + ' à vérifier', liste: V.map(r => ({ nom: r.nom, txt: prix(r.pa) + ' d’achat pour ' + prix(r.pv) + ' de vente' })),
      ouvrir: () => app.setState({ screen: 'verifRecettes' }) } : null
  };
}

/* Les marges brutes par catégorie (29/11/2026, maquette marges-categories.png) : le poids de chaque catégorie (part du CA,
 * part du volume), sa marge pondérée par le CA et par le volume, ce qu'il faut gagner pour 37 % de food cost. La couleur de
 * la barre dit la marge face à l'objectif (la marge technique 2,85, soit 64,9 % de marge) : rouge dessous, gris autour, bleu
 * au-dessus (lisible daltonien). */
const MG_TOP = 16;
const pc = v => v == null ? '—' : nf(v, 1) + ' %';
/** Par pièce, sur les produits sous l'objectif : « +0,38 € » de prix de vente HT, ou « −0,14 € » de coût d'achat HT (tout HT). */
const parPiece = (z, n) => !z || !z.vente ? { vente: '·', achat: '·', aucun: true }
  : { vente: '+' + nf(z.vente.plus, 2) + ' €', venteSous: nf(z.vente.avant, 2) + ' → ' + nf(z.vente.apres, 2) + ' €',
    achat: '−' + nf(z.achat.moins, 2) + ' €', achatSous: nf(z.achat.avant, 2) + ' → ' + nf(z.achat.apres, 2) + ' €',
    titre: 'sur ' + z.nc + (n ? ' des ' + n : '') + ' produit' + (z.nc > 1 ? 's' : '') + ' sous l’objectif : prix de vente moyen ' + nf(z.vente.avant, 2) + ' → ' + nf(z.vente.apres, 2)
      + ' € HT, ou coût d’achat moyen ' + nf(z.achat.avant, 2) + ' → ' + nf(z.achat.apres, 2) + ' € HT, par pièce' };
const couleur = m => m < 30 ? '#7A1C12' : m < 50 ? '#B8432F' : m < 60 ? '#E8907A' : m < 70 ? '#E2DED8' : '#1B6FA8';
function marges(M){
  if (!M || !(M.categories || []).length) { return null; }
  const objectif = Math.round((100 - M.cible) * 10) / 10, coef = nf(M.coef || 100 / M.cible, 2);
  const tonM = m => m == null ? 'mu' : m >= objectif ? 'ok' : m >= 50 ? 'or' : 'ko';
  const tonFc = f => f == null ? '' : f <= M.cible ? 'ok' : f <= M.cible + 5 ? 'or' : 'ko';
  const C = M.categories, maxP = Math.max(...C.map(r => Math.max(r.pca, r.pvol))) || 1;
  const w = v => (v / maxP * 100).toFixed(1) + '%';
  const somme = (L, k) => L.reduce((a, r) => a + (r[k] || 0), 0);
  const ligne = r => ({ cat: r.cat, sous: r.grp + ' · ' + r.n + ' produit' + (r.n > 1 ? 's' : ''), barre: w(r.pca), trait: w(r.pvol), couleur: couleur(r.m),
    pca: pc(r.pca), pvol: pc(r.pvol), m: pc(r.m), tm: tonM(r.m), mv: pc(r.mv), tmv: tonM(r.mv), gain: r.gain > 0 ? eur(r.gain) : '·', g: r.gain > 0,
    titre: r.cat + ' : ' + eur(r.ca) + ' HT, ' + nf(r.vol, 0) + ' pièces', piece: parPiece(r, r.n) });
  const reste = C.slice(MG_TOP), caR = somme(reste, 'ca'), volR = somme(reste, 'vol');
  const mR = caR > 0 ? reste.reduce((a, r) => a + r.ca * r.m, 0) / caR : null, mvR = volR > 0 ? reste.reduce((a, r) => a + r.vol * (r.mv || 0), 0) / volR : null;
  const qR = somme(reste, 'qc'), pieceR = qR > 0 ? { vente: '+' + nf(somme(reste, 'hv') / qR, 2) + ' €', achat: '−' + nf(somme(reste, 'gc') / qR, 2) + ' €' } : { vente: '·', achat: '·', aucun: true };
  return {
    fc: pc(M.fc), tfc: tonFc(M.fc), fcVol: pc(M.fcVol), tfcVol: tonFc(M.fcVol), coef, cible: nf(M.cible, 1) + ' %', objectif: nf(objectif, 1) + ' %', aGagner: eur(M.aGagner),
    magasins: (M.magasins || []).map(m => ({ nom: m.nom, fc: pc(m.fc), ton: tonFc(m.fc), titre: 'par le volume : ' + pc(m.fcVol) })),
    lignes: C.slice(0, MG_TOP).map(ligne),
    reste: reste.length ? { n: reste.length + ' autre' + (reste.length > 1 ? 's' : '') + ' catégorie' + (reste.length > 1 ? 's' : ''), pca: pc(somme(reste, 'pca')), pvol: pc(somme(reste, 'pvol')),
      m: pc(mR == null ? null : Math.round(mR * 10) / 10), tm: tonM(mR), mv: pc(mvR == null ? null : Math.round(mvR * 10) / 10), tmv: tonM(mvR), gain: eur(somme(reste, 'gain')), piece: pieceR } : null,
    tot: { sous: M.produits + ' produits au coût complet', m: pc(M.marge), tm: tonM(M.marge), mv: pc(M.margeVol), tmv: tonM(M.margeVol), gain: eur(M.aGagner),
      piece: Object.assign(parPiece(M.parPiece, 0), M.parPiece && M.parPiece.nc ? { venteSous: M.parPiece.nc + ' produits sous ' + coef, achatSous: '' } : {}) },
    legende: [['#7A1C12', ''], ['#B8432F', ''], ['#E8907A', 'sous 60 %'], ['#E2DED8', '60–70 % (objectif ' + nf(objectif, 1) + ' %)'], ['#1B6FA8', '70 % et plus']]
  };
}
