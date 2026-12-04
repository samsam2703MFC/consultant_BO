/* Franchisés Master — le scoring (03/12/2026, v2), partagé par le cockpit (Rémunération) et la page du Master (/masterzone/).
 * Quatre critères, chacun par paliers : la note Google (sur 5), le % de l'objectif de CA (CA TTC du mois sur son budget),
 * la note des tâches de la marque (moyenne sur 5 des notes du contrôle, une tâche pas faite vaut 0), le résultat de la
 * dernière visite de marque (score du protocole sur 100, valable 3 mois). Serveur : consultant/src/masters.php. */

export const CRIT = { google: 'Note Google', objectif: 'Objectif CA', taches: 'Notes des tâches', visites: 'Visite de marque' };
export const CLES = ['google', 'objectif', 'taches', 'visites'];
export const UNITE = { google: ' / 5', objectif: ' %', taches: ' / 5', visites: ' / 100' };
export const MESURE = { google: 'la note de la fiche Google', objectif: 'le CA du mois sur son budget',
  taches: 'la note moyenne des tâches de la marque (une tâche pas faite vaut 0)', visites: 'le score de la dernière visite de marque (protocole), sur les 3 derniers mois' };
const virg = v => String(v).replace('.', ',');
const MOIS3 = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
export const moisCourt = m => m ? MOIS3[+m.slice(5, 7) - 1] : '';

/** « ≥ 4,5 → 100 % · ≥ 4,3 → 80 % … » ; un seul palier à 100 % : « ≥ 4,5 ». */
export function paliersTxt(c){
  const u = c.k === 'objectif' ? ' %' : '';
  if (c.paliers.length === 1 && c.paliers[0][1] === 100) { return '≥ ' + virg(c.paliers[0][0]) + u; }
  return c.paliers.map(([s, p]) => '≥ ' + virg(s) + u + ' → ' + p + ' %').join(' · ');
}
export const reglesTxt = R => R.criteres.map(c => CRIT[c.k] + ' ' + c.poids + ' % (' + paliersTxt(c) + ')').join(' · ');

/** La mesure d'un critère pour un magasin, en texte. */
export function mesureTxt(m, k){
  if (k === 'google') { return m.google.note == null ? 'pas de note' : virg(m.google.note); }
  if (k === 'objectif') { return m.objectifPct == null ? 'pas de budget' : m.objectifPct + ' %'; }
  if (k === 'taches') { return m.taches.note == null ? 'pas de note' : virg(m.taches.note); }
  return m.visite ? m.visite.score + ' / 100' : 'pas de visite';
}

/** La case d'un critère : la mesure, et dessous les points gagnés sur le poids. ok : tout ; part : un palier ; ko : rien ;
 *  mu : sans mesure, le critère ne compte pas. */
export function caseCrit(m, k){
  const c = m.criteres[k];
  if (!c.compte) { return { txt: mesureTxt(m, k), sous: 'ne compte pas', cls: 'mu', pct: null }; }
  return { txt: mesureTxt(m, k), sous: virg(c.points) + ' / ' + c.poids + ' points', cls: c.obtenu === 100 ? 'ok' : (c.obtenu > 0 ? 'part' : 'ko'), pct: c.obtenu };
}

/** Une jauge : une barre fine de 0 à 100 % à la couleur de l'état, et un trait au seuil s'il y en a un. HTML sûr (des
 *  nombres seulement). */
export function jauge(pct, cls, seuil){
  if (pct == null || isNaN(pct)) { return ''; }
  const w = Math.max(0, Math.min(100, +pct));
  return `<span class="mz-j ${cls || ''}"><i style="width:${w}%"></i>${seuil != null && seuil > 0 ? `<b style="left:${Math.min(100, +seuil)}%"></b>` : ''}</span>`;
}

/** Un score sur 100 : son texte et sa couleur face au seuil du 0,5 %. */
export const scoreTxt = s => s == null ? '—' : virg(s);
export const scoreCls = (s, R) => s == null ? 'mu' : (s >= R.seuilScoring ? 'ok' : 'ko');

/** Le 0,5 % du trimestre d'un magasin (champ `annuel`, nom d'avant) : le montant, son état et pourquoi. */
export function annuelTxt(m, R){
  const A = m.annuel;
  if (A.enJeu == null) { return { montant: '—', etat: '', cls: 'mu' }; }
  if (m.repris) { return { montant: A.enJeu, etat: reprisTxt(m, R) + ' : le bonus revient à la marque', cls: 'ko' }; }
  if (A.scoringOk && A.objectifOk) { return { montant: A.acquis, etat: 'acquis', cls: 'ok' }; }
  const manque = [];
  if (!A.scoringOk) { manque.push(A.scoring == null ? 'pas de scoring' : 'scoring sous ' + R.seuilScoring); }
  if (!A.objectifOk) { manque.push(A.objectifPct == null ? 'pas de budget' : 'objectif sous ' + R.seuilObjectif + ' %'); }
  return { montant: A.enJeu, etat: 'en jeu · ' + manque.join(', '), cls: 'ko' };
}

/** Un magasin repris par la marque (04/12/2026, 3 mois sous 70 : sa redevance revient à la marque jusqu'au retour à 80). */
export function reprisTxt(m, Ro){
  const d = m.reprisDepuis ? ' depuis ' + MOIS[+m.reprisDepuis.slice(5, 7) - 1] + ' ' + m.reprisDepuis.slice(0, 4) : '';
  return 'Repris par la marque' + d + (Ro && Ro.retourSeuil ? ', jusqu’au retour à ' + Ro.retourSeuil + ' / 100' : '');
}

const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

/** Le bonus trimestriel (03/12/2026) : son trimestre (T1…T4), son versement (en une fois, le mois qui suit le
 *  trimestre) et s'il est définitif (au dernier mois du trimestre). */
export function bonusInfo(R, mois){
  const an = +String(mois || '').slice(0, 4) || new Date().getFullYear(), m = +String(mois || '').slice(5, 7) || 1, q = Math.ceil(m / 3);
  return { an, q, tri: 'T' + q + ' ' + an, verse: MOIS[(q * 3) % 12] + ' ' + (q === 4 ? an + 1 : an), definitif: m % 3 === 0 };
}

/** Les conditions du bonus trimestriel, en une phrase courte. */
export function conditionsBonus(R){
  return 'scoring du trimestre ≥ ' + R.seuilScoring + (R.seuilObjectif > 0 ? ' et objectif de CA du trimestre ≥ ' + R.seuilObjectif + ' %' : '');
}

/** La règle de la rémunération, en une phrase. */
export function regleRemu(R, taux){
  const t = virg(taux == null ? R.tauxMensuel : taux);
  return t + ' % du CA HT de chaque magasin chaque mois' + (R.mensuelSelonScoring ? ', multiplié par son score du mois' : '') +
    ' ; en plus, un bonus trimestriel de ' + virg(R.tauxAnnuel) + ' % du CA HT du trimestre, versé en une fois le mois suivant'
    + ', magasin par magasin, si ' + conditionsBonus(R) + '.';
}
