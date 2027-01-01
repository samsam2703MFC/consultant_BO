/* Cockpit CEO — Résultat › Mois : le CA net de la boulangerie-pâtisserie face à ce que le magasin achète chez le
 * producteur (01/01/2027, Sam). Le chiffre : CA hors TVA des groupes Boulangerie, Viennoiserie, Pâtisserie, Tartes et
 * Quiches — le traiteur dehors, ses quiches dedans — divisé par les achats de l'année chez SL Food ou Atelier Vro.
 *
 * Une lecture, /coef-producteur (consultant/src/coef_producteur.php) : le CA vient du panel, les achats de la copie en
 * base (aucune route d'API ne les rend). La route lit par passes ; tant qu'il reste des relevés, on la rappelle.
 * Le coefficient ne porte que sur les mois couverts par les deux sources, et la ligne grise dit ce qui manque.
 * Gabarit : coef-producteur-tpl.js. */
import { readOne } from './api.js';

/** La lecture, gardée dans `D.cfp` : une fois par session du cockpit (un mois clos est déjà gravé au serveur). */
function lire(app){
  const D = app.D;
  if (D.cfp) { return D.cfp; }
  const e = D.cfp = { etat: 'lecture', r: null, reste: null };
  const un = () => readOne('/coef-producteur').then(p => {
    if (!p || p.error || p.indispo) {
      e.etat = 'erreur';
      e.motif = (p && (p.motif || p.error)) || 'le coefficient producteur n’a pas pu être lu';
      app.setState({}); return;
    }
    const avance = e.reste == null || p.reste < e.reste;
    e.r = p; e.reste = p.reste || 0;
    if (e.reste > 0 && avance) { app.setState({}); un(); return; }
    e.etat = 'ok'; app.setState({});
  });
  un();
  return e;
}

const coefTxt = v => (v == null) ? '—' : '× ' + v.toFixed(2).replace('.', ',');
const jour = d => !d ? '' : String(d).slice(8, 10) + '/' + String(d).slice(5, 7) + '/' + String(d).slice(0, 4);
const mois = ym => !ym ? '' : new Date(ym + '-01T12:00:00').toLocaleDateString('fr-BE', { month: 'long', year: 'numeric' });

/** Les valeurs de la carte. Null tant que la période du mois n'est pas lue (la carte suit le reste de l'écran). */
export function valsCoefProducteur(app, r){
  if (!r || !r.du) { return null; }
  const e = lire(app), fE = n => app.fE(n);
  const base = { titre: 'Coefficient producteur', periode: '', lignes: [], reseau: null, note: '' };
  if (e.etat === 'erreur') { return { ...base, attente: e.motif }; }
  if (!e.r) { return { ...base, attente: 'Lecture du CA et des achats…', enCours: true }; }
  const d = e.r;
  const n = (d.mois || []).length;
  const periode = n + ' mois clos · ' + mois(d.du) + ' – ' + mois(d.au);
  const lignes = (d.magasins || []).map(m => ({
    nom: m.nom,
    ca: m.caHtCommun > 0 ? fE(m.caHtCommun) : (m.caHt > 0 ? fE(m.caHt) : '—'),
    achats: m.achatsIndispo ? 'pas lus' : (m.achatsCommun > 0 ? fE(m.achatsCommun) : '—'),
    coef: coefTxt(m.coef),
    // Les montants portent sur les mois couverts des deux côtés : quand ce n'est pas toute la fenêtre, la ligne le dit
    // (le coefficient, lui, est un rapport : il reste juste).
    sur: (m.moisCommuns > 0 && m.moisCommuns < n) ? m.moisCommuns + ' mois sur ' + n : '',
  }));
  const caR = (d.magasins || []).reduce((a, m) => a + (m.caHtCommun || 0), 0);
  const acR = (d.magasins || []).reduce((a, m) => a + (m.achatsCommun || 0), 0);
  const reseau = acR > 0 ? { nom: 'Réseau', ca: fE(caR), achats: fE(acR), coef: coefTxt(caR / acR), sur: '' } : null;
  // Ce qui manque, en une ligne : d'abord pourquoi les achats ne sont pas là, puis jusqu'où la copie va.
  const bouts = [];
  const indispo = (d.magasins || []).find(m => m.achatsIndispo);
  if (indispo) { bouts.push('achats : ' + indispo.achatsMotif); }
  const courts = (d.magasins || []).filter(m => !m.achatsIndispo && m.moisCommuns < n)
    .map(m => m.nom + ' ' + m.moisCommuns + '/' + n);
  if (courts.length) { bouts.push('mois couverts des deux côtés : ' + courts.join(', ')); }
  const dernier = (d.magasins || []).map(m => m.achatsDernier).filter(Boolean).sort().pop();
  if (dernier) { bouts.push('dernière livraison en base le ' + jour(dernier)); }
  const autres = (d.magasins || []).flatMap(m => Object.keys(m.achatsAutres || {}));
  if (!acR && autres.length) { bouts.push('autres fournisseurs en base : ' + [...new Set(autres)].slice(0, 4).join(', ')); }
  const sansTaux = (d.magasins || []).reduce((a, m) => a + (m.caSansTaux || 0), 0);
  if (sansTaux > 0) { bouts.push(fE(sansTaux) + ' sans taux de TVA lisible, hors du CA'); }
  return { ...base, periode, lignes, reseau, note: bouts.join(' · '),
    attente: e.reste > 0 ? 'Lecture du CA, ' + e.reste + ' relevé' + (e.reste > 1 ? 's' : '') + ' à lire…' : null,
    enCours: e.reste > 0 };
}
