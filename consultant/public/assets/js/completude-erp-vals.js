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
}
