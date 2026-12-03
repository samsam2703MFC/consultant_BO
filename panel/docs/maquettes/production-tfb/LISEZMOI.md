# Production : Modèle de la semaine et Retours, module 5 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; pas de maquette à part, les
captures du code en tiennent lieu).

Le plan validé le 03/12/2026 (`../rail-transfert-tfb/LISEZMOI.md`) fait entrer Production dans La journée (l'étape 1 :
l'application `/production` en cadre, ses quatre pages en onglets). Le module 5 y ajoute les deux écrans du menu
Production du panel TF Buddy (dépôt ThaiZu/tfb-panel) qui manquaient :

| Onglet | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| **Modèle de la semaine** | Production › Modèle hebdomadaire | les pièces de chaque produit, du lundi au dimanche, et les jours d'événement de la semaine (Saint-Nicolas…, avec leur jour de référence) ; filtres À compléter, Obligatoires, Saisonniers et la conservation ; « modifier » un produit : ses sept jours et ses événements sur la ligne, ses ventes des six dernières semaines dessous, « Compléter les cases vides » avec la proposition de TF Buddy ; le total des pièces par jour ; la liste de production en PDF |
| **Retours** | Production › Rapprochement et Retours physiques | le rapprochement d'un jour : chaque produit (ouverture, production, vendus, attendu, compté, écart), la quantité confirmée, le stock qui en résulte, le recomptage et sa raison ; filtres Écarts, Données manquantes, À recompter ; la revue des ajustements, puis « Valider dans TF Buddy » ; les ventes du jour dont un retour peut se reprendre (revendable ou jeté, avec une raison) |

L'ordre des onglets : Paramètres · **Modèle de la semaine** · Plan de production · Clôture · **Retours** · Fours (le
modèle prépare le plan, les retours suivent la clôture).

Écrans sobres : pas de badge, la couleur du texte dit l'état (ocre : une case vide, une donnée qui manque ; bordeaux : un
obligatoire sous 1 pièce, un écart, à recompter ; vert : juste).

## Tranché (03/12/2026, « fais tout »)

1. **Deux onglets dans la page Production**, pas d'entrée de rail à part.
2. **Le modèle se change produit par produit**, sur la ligne, avec la révision lue : si quelqu'un l'a changé entre-temps,
   TF Buddy refuse (409) et l'écran relit. Une case vide reste vide (TF Buddy la garde « à compléter »). Un produit
   obligatoire garde au moins 1 pièce chaque jour, jours d'événement compris : refusé avant d'envoyer.
3. **La proposition de TF Buddy ne remplit que les cases vides**, à la demande (« Compléter les cases vides ») : elle ne
   remplace jamais un nombre saisi ; rien n'est enregistré sans « Enregistrer ».
4. **Le rapprochement se valide en entier**, avec la version lue et une clé unique : toutes les lignes ensemble, un
   recomptage exige sa raison, un stock qui deviendrait négatif est refusé ; si une vente ou un comptage l'a changé
   entre-temps, TF Buddy refuse et l'écran relit. Une revue des ajustements précède l'envoi.
5. **Un retour physique exige une raison** et ne dépasse pas ce qui reste de la vente ; il envoie la révision du jour,
   le stock et le dernier mouvement lus. Un produit dont le stock n'a jamais été compté ne se reprend pas (409).
6. **La liste de production est composée** au gabarit des documents (`doc_magasin.php`, version A) : les jours choisis
   avec leur date, les quantités d'un jour d'événement en gras et marquées d'un astérisque, le total ; l'original de TF
   Buddy reste à côté (`original=1`).
7. **Pas de nombre au rail ; rien au téléphone** (au téléphone, Production garde les pages de l'application).

## Ce que chaque écran lit et écrit dans TF Buddy

Tout passe par l'API de TF Buddy, jamais par la base. Le compte TF Buddy du magasin est exigé pour toute écriture.

| Écran | Lectures | Écritures |
|---|---|---|
| Modèle | `GET /panel/shops/{s}/production/weekly-template?date=`, `GET …/weekly-template/statistics?date=&products=&mode=product` ; PDF `GET …/weekly-template/pdf?days=&shelf_lives=&mandatory=` (l'original) | `PUT /panel/shops/{s}/production/weekly-template/products/{id}` `{expected_revision, weekdays[7], overrides[{date, quantity}]}` |
| Retours | `GET /shops/{s}/production-reconciliation?date=`, `GET /panel/shops/{s}/production/physical-returns/sales?date=&limit=100`, `GET /panel/shops/{s}/production/tracking/workspace?date=` (avant un retour) | `POST /shops/{s}/production-reconciliation/approve` `{date, version, request_id, lines[{product_id, confirmed_quantity, reason?, recounted_now?}]}` ; `POST /panel/shops/{s}/production/physical-returns` `{request_id, date, expected_day_revision, sale_movement_id, quantity, disposition, reason, expected_stock, expected_last_movement_id}` |

## Le code (03/12/2026)

- **Serveur** : `panel/src/production_tfb.php` (routes `/dashboard/production/*`, relayées par
  `shared/public/api/index.php`). Lectures : `GET /dashboard/production/{modele, suggestions, retours}` et
  `GET …/document?type=liste` (la liste de production composée, ou l'original). Écritures :
  `POST /dashboard/production/{modele, approuver, retour}`. Le serveur relit avant d'écrire : le produit dans le modèle
  du magasin, les jours d'événement de la semaine, la version du rapprochement, la vente à reprendre et son reste.
- **Écran** : `panel/public/dashboard/production-tfb.js` et `production-tfb.css` (`window.DashProdTfb`, mise en page
  `.cai-*` de la Caisse), monté par `dashboard.js` dans la page Production (`?vue=production&pf=modele|retours`).
- **Banc** : `panel/docs/maquettes/clients-panel/banc/production_sim.php` (les noms des produits du réseau, les
  quantités fictives ; les conflits de révision, de version et de stock, le minimum obligatoire ; les écritures sont
  notées dans `banc-production-ecrit.json` du dossier temporaire ; `GET /banc/production-raz` remet à zéro).
- **Captures** : `capturer-code.cjs` → `code-1-modele.png` … `code-12-retour-fait.png` (le vrai dashboard, les deux
  onglets branchés sur le banc avec le compte du magasin, le reste lu en production, en lecture seule) : le modèle, le
  filtre À compléter, un produit modifié avec ses six semaines, la proposition, l'enregistrement, un obligatoire à 0
  refusé, le rapprochement, ses écarts, la revue, la validation, un retour saisi puis repris ; `doc-liste-de-production.png`,
  la première page de la liste de production composée (semaine du 30/11/2026, les sept jours).
- **Tests** : `php panel/bin/tests_production.php`.
