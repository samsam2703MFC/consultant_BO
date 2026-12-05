/* Frais fixes — les chiffres des maquettes (05/12/2026).
   - Le CA de novembre 2026 de chaque magasin est RÉEL : /shops/{id}/statistics/sales/kpis, lu en lecture seule le 05/12/2026 (TTC).
   - Les LIGNES de frais sont des EXEMPLES : /costs et /shops/{id}/costs rendent 401 depuis la session cloud.
   - Les repères (% du CA) sont ceux du modèle de charges d'origine du cockpit (shared/src/installer.php) ; en ligne, le modèle vient du CRM. */
const MAG = [
  { id: 2, nom: 'Corbais', ca: 163396.53, verif: 'vérifié le 02/12' },
  { id: 3, nom: 'Gosselies', ca: 66005.85, verif: 'vérifié le 02/12' },
  { id: 4, nom: 'Halle', ca: 60018.17, verif: 'en cours' },
  { id: 5, nom: 'Sombreffe', ca: 70821.62, verif: 'à vérifier' }
];
// [poste obligatoire, repère % du CA, [Corbais, Gosselies, Halle, Sombreffe]] ; null = non saisi par le franchisé
const STRUCTURE = [
  ['Loyer et charges locatives', 7, [9800, 4950, 5450, 4600]],
  ['Énergie (électricité, gaz, eau)', 5, [6900, 3480, 1970, 3150]],
  ['Crédit et leasing du matériel', 5, [7200, 3100, 3790, null]],
  ['Comptable et secrétariat social', 1.5, [1450, null, 780, 820]],
  ['Assurances', 1, [980, 430, null, 445]],
  ['Redevances de marque', 3.5, [5718.88, 2310.2, 2100.64, 2478.76]],
  ['Marketing du réseau', 1.5, [2450.95, 990.09, 900.27, 1062.32]],
  ['Entretien et maintenance', 1, [1390, 610, 520, 1240]]
];
const HORS = [4150, 1290, 3745, 2980];      // frais du franchisé, hors exploitation type
const A_CLASSER = [0, 0, 250, 610];         // lignes que personne n'a encore classées

// Halle, ligne par ligne : [poste saisi, type au panel, saisi, retenu, classement ('s' structure, 'h' hors, null à classer), poste de la structure, note]
const HALLE = [
  ['Loyer', 'Loyer', 4800, 4800, 's', 0, ''],
  ['Charges locatives', 'Loyer', 650, 650, 's', 0, ''],
  ['Électricité et gaz', 'Énergie', 1850, 1850, 's', 1, ''],
  ['Eau', 'Énergie', 120, 120, 's', 1, ''],
  ['Leasing four et vitrines', 'Leasing', 1640, 1640, 's', 2, ''],
  ['Crédit d’investissement', 'Banque', 1640, 2150, 's', 2, 'corrigé le 03/12 · tableau d’amortissement'],
  ['Comptable et secrétariat social', 'Honoraires', 780, 780, 's', 3, ''],
  ['Royalties et assistance', 'Redevances', 2100.64, 2100.64, 's', 5, ''],
  ['Cotisation marketing réseau', 'Marketing', 900.27, 900.27, 's', 6, ''],
  ['Entretien et nettoyage', 'Entretien', 520, 520, 's', 7, ''],
  ['Leasing voiture', 'Leasing', 695, 695, 'h', null, ''],
  ['Carburant', 'Divers', 240, 240, 'h', null, ''],
  ['Restaurants et représentation', 'Divers', 310, 310, 'h', null, ''],
  ['Rémunération de gestion', 'Honoraires', 2500, 2500, 'h', null, ''],
  ['Sponsoring club de football', 'Marketing', 250, 250, null, null, '']
];
