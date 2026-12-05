/* Frais fixes v2 — les chiffres des maquettes (05/12/2026).
   - Le CA HORS TVA de novembre 2026 de chaque magasin est RÉEL : somme de sales_net de
     /shops/{id}/statistics/sales/product-category-groups, lue en lecture seule le 05/12/2026.
   - Les POSTES et les MONTANTS sont des EXEMPLES : /costs et /shops/{id}/costs rendent 401 depuis la session cloud. La vraie
     liste de départ (les lignes de Halle, complétées par celles de Sombreffe) se lira sur le serveur du cockpit.
   - Les repères sont ceux du modèle de charges d'origine du cockpit (shared/src/installer.php), regroupés. */
const MAG = [
  { id: 2, nom: 'Corbais', ca: 155583.16, verif: 'vérifié le 02/12', hors: 3850, manque: 0 },
  { id: 3, nom: 'Gosselies', ca: 62271.48, verif: 'vérifié le 02/12', hors: 1190, manque: 1 },
  { id: 4, nom: 'Halle', ca: 57422.75, verif: 'en cours' },
  { id: 5, nom: 'Sombreffe', ca: 66180.65, verif: 'à vérifier', hors: 2760, manque: 1 }
];
// [clé, groupe, repère en % du CA HT, hors TVA retenu de Corbais, Gosselies, Sombreffe (null : rien de rempli)] ; Halle se calcule de ses lignes
const GROUPES = [
  ['loyer', 'Loyer et charges locatives', 7, 9800, 4950, 4600],
  ['energie', 'Énergie', 5, 5700, 2880, 2600],
  ['credit', 'Crédit et leasing du matériel', 5, 7200, 3100, null],
  ['gestion', 'Gestion et assurances', 3, 3900, 1210, 1890],
  ['redev', 'Redevances de marque', 3.5, 5445.41, 2179.5, 2316.32],
  ['mkt', 'Marketing du réseau', 1.5, 2333.75, 934.07, 992.71],
  ['entretien', 'Entretien et maintenance', 1, 1390, 560, 1240]
];
// La structure : [groupe, poste, type TF Buddy, TVA comprise ?, taux, vu chez, saisi à Halle en novembre (null : pas rempli), retenu HT si corrigé]
const POSTES = [
  ['loyer', 'Loyer', 'Loyer', false, 0, 'Halle, Sombreffe', 4800],
  ['loyer', 'Charges locatives', 'Loyer', false, 0, 'Halle', 650],
  ['energie', 'Électricité et gaz', 'Énergie', true, 21, 'Halle, Sombreffe', 1850],
  ['energie', 'Eau', 'Énergie', true, 6, 'Halle, Sombreffe', 120],
  ['credit', 'Crédit d’investissement', 'Banque', false, 0, 'Halle, Sombreffe', 1640, 2150],
  ['credit', 'Leasing four et vitrines', 'Leasing', false, 0, 'Halle', 1640],
  ['gestion', 'Comptable', 'Honoraires', true, 21, 'Halle, Sombreffe', 780],
  ['gestion', 'Secrétariat social', 'Honoraires', true, 21, 'Sombreffe', null],
  ['gestion', 'Assurances', 'Assurances', false, 0, 'Halle, Sombreffe', null],
  ['gestion', 'Téléphone, internet, caisse', 'Télécom', true, 21, 'Halle, Sombreffe', 285],
  ['gestion', 'Frais bancaires et terminaux', 'Banque', false, 0, 'Sombreffe', 187.65],
  ['redev', 'Royalties et assistance', 'Redevances', true, 21, 'Halle, Sombreffe', 2431.86],
  ['mkt', 'Cotisation marketing réseau', 'Marketing', true, 21, 'Halle, Sombreffe', 1042.22],
  ['entretien', 'Entretien et nettoyage', 'Entretien', true, 21, 'Halle, Sombreffe', 520],
  ['entretien', 'Maintenance du matériel', 'Entretien', true, 21, 'Sombreffe', 180]
];
// Hors structure : [poste, type, TVA comprise ?, taux, vu chez, saisi à Halle (null : Halle ne l'a pas)]
const LIBRES = [
  ['Leasing voiture', 'Leasing', true, 21, 'Halle', 695],
  ['Carburant', 'Divers', true, 21, 'Halle, Sombreffe', 240],
  ['Restaurants et représentation', 'Divers', true, 12, 'Halle', 310],
  ['Rémunération de gestion', 'Honoraires', true, 21, 'Halle', 2500],
  ['Publicité locale', 'Marketing', true, 21, 'Halle', 300],
  ['Sponsoring local', 'Marketing', true, 21, 'Sombreffe', null]
];
const ht = (m, tva, taux) => Math.round(100 * (tva ? m / (1 + taux / 100) : m)) / 100;
const HALLE = MAG[2];
// Halle : par poste, le hors TVA du saisi et ce qui est retenu
const H_POSTES = POSTES.map((p) => ({ g: p[0], nom: p[1], type: p[2], tva: p[3], taux: p[4], saisi: p[6], ht: p[6] == null ? null : ht(p[6], p[3], p[4]), retenu: p[6] == null ? null : (p[7] != null ? p[7] : ht(p[6], p[3], p[4])), corr: p[7] != null }));
const H_LIBRES = LIBRES.filter((l) => l[5] != null).map((l) => ({ nom: l[0], type: l[1], tva: l[2], taux: l[3], saisi: l[5], ht: ht(l[5], l[2], l[3]) }));
const hGroupe = (k) => H_POSTES.filter((p) => p.g === k && p.retenu != null).reduce((s, p) => s + p.retenu, 0);
HALLE.hors = H_LIBRES.reduce((s, l) => s + l.ht, 0);
HALLE.manque = H_POSTES.filter((p) => p.saisi == null).length;
const REPERE = GROUPES.reduce((s, g) => s + g[2], 0);
/* v3 (décisions du 05/12/2026) : le franchisé ne remplit que les postes retenus ; ce qui est hors structure, ce sont des lignes
   de TF Buddy que Sam efface à la main depuis le cockpit (montants tels que saisis, exemples). */
MAG[0].horsLignes = [4, 4650]; MAG[1].horsLignes = [2, 1420]; MAG[3].horsLignes = [3, 3310];
HALLE.horsLignes = [H_LIBRES.length, H_LIBRES.reduce((s, l) => s + l.saisi, 0)];
const tvaTxt = (p) => (p.tva ? p.taux + ' % comprise' : 'sans TVA');
