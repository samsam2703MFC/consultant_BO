# Audit complet · part 5 · Vendre : Analyse, Produits, Promotions, Concurrence (05/12/2026)

Toutes les fonctions de la part essayées dans le vrai dashboard (site assemblé, port 8650), piloté par Playwright à
1440×940 et 390×844, et le code relu. Produits, Concurrence et l'écriture du prix vont au banc (port 8550, base de test
`cockpit_test_p5`, données fictives, écritures lues à leur arrivée). Analyse, Développement, la fiche et Promotions se
lisent sur le cockpit en ligne en GET seulement (quelques dizaines, toute autre méthode bloquée en 403). Trois GET de
TF Buddy `/shops/3/statistics/sales/product-category-groups` (01-04/12, 04/12, 27/11) contrôlent les chiffres de
l'Analyse. Captures du dépôt : banc seulement ; captures réelles dans le dossier de travail.

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 208 | 167 | 19 | 7 | 5 | 10 |

Bugs : bloquants 2 (B1, B2) · majeurs 1 (B3) · mineurs 7 (B4 à B10). Ce sont 10 bugs distincts, cités sur 19 lignes.
Design : 5 écarts (D1 à D5), cités sur 7 lignes. Améliorations : 5 propositions (A1 à A5). Les correctifs du 04/12 de
cette part tiennent tous (CA de l'Analyse égal à TF Buddy produit par produit, D2, D5, D6, catégories de la Liste des
prix, types des concurrents) : aucune régression.

## 1. Analyse › Périodes et navigation

Réel, magasin 3.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture de la page | Ouvrir Vendre › Analyse | 13 semaines, L'essentiel (`per=sem13`), › éteint | ok | vu en réel |
| Jour | Clic | Le 04/12 (dernier jour clos), comparé au vendredi 27/11 ; GET `du=au=2026-12-04&prec=2026-11-27` | ok | vu en réel |
| Semaine | Clic | 30/11 au 06/12, face au 23/11 ; › éteint | ok | vu en réel |
| Mois | Clic | Décembre face à novembre, « au jour » ; › éteint | ok | vu en réel |
| Trimestre | Clic | 4e trimestre face au 01/07 ; › éteint | ok | vu en réel |
| Année | Clic | 2026 face à 2025, au jour ; › éteint | ok | vu en réel |
| 13 semaines | Clic | 07/09 au 04/12, face au 08/06 | ok | vu en réel |
| Du … au | Clic | Reprend la période affichée (07/09 au 04/12), deux dates bornées à aujourd'hui | ok | vu en réel |
| ‹ (période d'avant) | Clic sur un jour | Recule d'un jour, relit la période | ok | vu en réel |
| › sur la période en cours | Lire | Éteint (Semaine, Mois, Trimestre, Année, 13 semaines) | ok | vu en réel |
| › sur une plage | Code | La plage avance de sa longueur sans borne : la fin passe dans le futur | bug | code p/public/dashboard/analyse.js:79 (B5) |
| Plage de plus de 400 jours | Du 01/01/2024 | Ramené au 31/10/2025 ; GET `du=2025-10-31&au=2026-12-04` | ok | vu en réel, code p/public/dashboard/analyse.js:693 |
| Dates inversées | Du 04/12, au 01/12 | L'autre date suit : 01/12 au 01/12 | ok | vu en réel, code p/public/dashboard/analyse.js:692 |
| Date future | Lire | Champs bornés à aujourd'hui ; le serveur refuse un début futur et rabat la fin | ok | code p/src/dashboard_analyse.php:98-99 |
| Lectures d'une période | Compter | Une GET `/dashboard/analyse/periode` par période ; L'essentiel ajoute ventes/mensuel et invendus | ok | vu en réel |

## 2. Analyse › L'essentiel et le Jour

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| CA TTC et évolution, 13 semaines | Lire | 183,4 k€, +29,4 % face aux 13 semaines d'avant ; 52 665 pièces | ok | vu en réel |
| Jour 04/12 face au 27/11 (J−7) | Comparer à TF Buddy | 5 819,86 € contre 2 209,51 € : +163,4 % ; 2 186 et 626 pièces ; mêmes chiffres que TF Buddy | ok | vu en réel |
| Panier moyen du jour | Calcul | 38,80 € = 5 819,86 € ÷ 150 tickets | ok | vu en réel |
| Panier moyen d'un mois en cours | Lire | « — le mois en cours se lit à sa clôture » | ok | vu en réel |
| Marge réalisée, « connue sur N % du CA » | Jour 04/12 | 60,0 % du CA HT, « connue sur 98 % » : 15 produits au coût de recette incomplet comptés comme connus | bug | vu en réel (B1) |
| À corriger : coût de recette manquant | Lire, clic | Les produits au coût 0 listés, « et 11 autres » ; un clic ouvre le produit | ok | vu en réel |
| Références en hausse, en baisse, nouvelles | Lire | Comptées sur la période d'avant | ok | vu en réel |
| Frise des 14 jours | Lire | 22/11 au 05/12, aujourd'hui hachuré « en cours », une seule GET | ok | vu en réel |
| Clic sur un jour de la frise | Clic sur le 05/12 | Ouvre le jour, face au 28/11 | ok | vu en réel |
| Zones de marge et de food cost | Code | JS (`zoneMarge(100 − fc)`) et PHP (`daZoneFc`) ont les mêmes bornes, 40 et 60 % | ok | code p/public/dashboard/analyse.js:119, :361 ; p/src/dashboard_analyse.php:417 |
| Point d'état | Lire | Point de 8 px (`.an-pt`) | ok | code p/public/dashboard/analyse.css:157 |
| Couleurs de la frise | Code | Couleurs en dur hors jetons | design | code p/public/dashboard/analyse.css:188-191 (D4) |

## 3. Analyse › Tous les produits

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Interrupteur L'essentiel · Tous les produits | Clic | `an=tous` dans l'adresse, pour toute période | ok | vu en réel |
| Rangement famille › catégorie › produit | Mois de décembre | Du plus gros CA au plus petit à chaque niveau ; totaux par niveau | ok | vu en réel, code p/src/dashboard_analyse.php:426 |
| Food cost en couleur | Lire | Vert ≤ 40 %, or ≤ 60 %, rouge au-delà | ok | vu en réel |
| « coût manquant » | Lire | 22 cellules ; ces produits sortent du food cost et de la marge | ok | vu en réel |
| Coût incomplet compté comme complet | Cougnou - Sucre | Food cost 37,4 % en vert alors que sa recette est COST_INCOMPLETE | bug | vu en réel (B1) |
| Tout replier, Tout déplier | Clic | 211 lignes → 47 → 211 | ok | vu en réel |
| Clic sur une famille | Fêtes & Occasions | Vue famille, 5 références, marge, retour | ok | vu en réel |
| Largeur du tableau à 1440 px | Lire | La dernière colonne « Face à novembre, mêmes jours » est coupée, il faut défiler | design | vu en réel (D1) |
| CA HT | Comparer à TF Buddy | Estimé du catalogue : 12 361,99 € contre `sales_net` 12 331,87 € (0,24 %) | amélioration | vu en réel (A1) |
| Recherche d'un produit ou d'une famille | — | Non essayée | pas testé | — |

## 4. Analyse › Un produit

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir un produit | Clic sur Cougnou - Sucre (Jour 04/12) | GET `analyse/reseau`, `mois`, `jours` ; adresse `produit=4100001` | ok | vu en réel |
| Ce qu'il faut retenir | Lire | « 1re vente sur 99 références : 41,0 % du chiffre et 43,9 % de la marge » | ok | vu en réel |
| Marge du produit | Lire | « marge brute 63,3 % : bonne » sur un coût incomplet | bug | vu en réel (B1) |
| Numéros des questions | Lire | Cercles numérotés (`.an-qn`) | design | code p/public/dashboard/analyse.css:98 (D3) |
| Retour à la liste | Clic | L'adresse perd `produit`, la période reste | ok | vu en réel |

## 5. Analyse › Exporter en PDF

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Exporter en PDF | Clic (Tous les produits, Jour 04/12) | `GET /dashboard/analyse/document?shop=3&du=…&au=…&prec=…`, application/pdf « Ventes-par-produit_Gosselies_… » | ok | vu en réel |
| Totaux du PDF | Comparer à l'écran | Pièces, CA TTC et HT égaux à l'écran | ok | vu en réel |
| Food cost du PDF | Lire (01 au 04/12) | 40,8 % au lieu d'au moins 46,4 % | bug | vu en réel (B1) |
| Aperçu : Imprimer, Télécharger, Fermer | Clic | Ouvert dans l'aperçu commun, fermé | ok | vu en réel |

## 6. Analyse › Les chiffres face à TF Buddy

Réel, magasin 3, du 01 au 04/12 : `/dashboard/analyse/periode` contre `product-category-groups` (`margin_status` par produit).

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| CA TTC | Produit par produit | 13 104,30 € des deux côtés, 155 produits égaux | ok | vu en réel |
| Pièces | Produit par produit | 4 262 des deux côtés | ok | vu en réel |
| Produits au coût 0 (le piège) | 8 produits COST_INCOMPLETE à coût 0 | « coût manquant », hors du food cost | ok | vu en réel, code consultant/src/analyse_produits.php:620 |
| Produits au coût incomplet non nul | 15 produits COST_INCOMPLETE (43 % du CA) | Comptés avec un food cost et une marge | bug | vu en réel (B1) |
| Coût matière et food cost totaux | Comparer | Cockpit 4 860,20 € et 40,8 % ; TF Buddy `total_cost` 5 726,07 € et 46,4 % | bug | vu en réel (B1) |
| Produits au coût complet (124) | Comparer | 2 740 € contre 2 843 € (−3,6 %) : méthode des pièces ou du taux, pas d'erreur | ok | vu en réel, code p/src/dashboard_analyse.php:33-46 |
| Tarifs et Analyse sur les mêmes produits | GET Tarifs | Tarifs met 19 produits COST_INCOMPLETE « au coût à compléter » ; l'Analyse les compte | bug | vu en réel, code p/src/produits_tfb.php:135-136 (B1) |
| Catalogue de plus de 500 lignes | Code | `products/available` lu page par page | ok | code shared/src/panel_api.php:1418 |

## 7. Produits › Développement

Réel, lecture.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Ouvrir Produits | GET `ventes/mensuel`, `analyse/developpement/magasin` | ok | vu en réel |
| Résumé des 12 semaines | Lire | « ▲ +14 % de chiffre d'affaires par semaine… » | ok | vu en réel |
| Catégories | Lire | 12 catégories | ok | vu en réel |
| Fenêtre d'une catégorie | Clic sur Biscuiterie | S37 à S49 (en cours), 6 dernières semaines face aux 6 d'avant (−17 %) | ok | vu en réel |
| Produit déplié | Clic | Prix, quantité par semaine, marge, pièces chaque semaine, « Fiche complète ↗ » | ok | vu en réel |
| Échap | Touche | Ferme la fenêtre | ok | vu en réel |

## 8. Produits › Développement › Fiche complète et « Adapter mon prix de vente »

Lectures réelles ; l'écriture du prix routée au banc.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir la fiche | Croissant | Prix encaissé, prix réseau, marge, coefficient ; GET `analyse/produits/magasin`, `recette` | ok | vu en réel |
| Onglet Ventes · 12 semaines | Clic | Le magasin et la moyenne du réseau, sans magasin nommé | ok | vu en réel |
| Onglet Prix face au réseau | Clic | Dernier mois, 3 mois, 12 mois ; les quatre quadrants | ok | vu en réel |
| Onglet Recette & marge | Clic | Coefficient, objectif × 2,5, la recette pièce par pièce | ok | vu en réel |
| « + » ou « − » du prix | Clic | Le prix simulé passe à 0,05 € (« × 0,07, sous le coût acceptable ») | bug | vu en réel, code p/public/dashboard/dashboard.js:9719 (B3) |
| Prix tapé | Taper 5 | « enregistre 5,00 € hors TVA » | ok | vu en réel |
| Adapter mon prix de vente : aperçu | Clic après « + » | « En caisse : 1,70 € → 0,05 € TTC » avec « Confirmer ce prix » | bug | vu au banc (B3) |
| Adapter mon prix de vente : confirmer | Clic | PATCH `/shops/3/products/1610006/price {portion_price: "0.05"}` arrivé au banc | bug | vu au banc (B3) |
| Écrivain et compte | Code | `pxpEcrire`, compte du magasin seul, comme Tarifs | ok | code p/src/prix_produit.php:239 |
| Demander au réseau | — | Non essayé : POST d'assistance sur les vraies données | pas testé | — |
| Échap | Touche | Ferme la fiche | ok | vu en réel |

## 9. Produits › Tarifs

Banc, magasin 3. Captures : `captures/5-tarifs-apercu.png`, `captures/5-tarifs-prix-ecrit.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | Lire | 45 produits, 11 sans prix, 1 au-dessus du maximum, 4 sous le coefficient, 2 à marge négative, 5 au coût à compléter | ok | vu au banc |
| Filtres | Chaque filtre | 1 · 11 · 4 · 2 · 8 · 5 · 22 · 45, égaux au résumé | ok | vu au banc |
| Catégorie | Soupes | 4 produits ; « Aucun produit ne correspond » avec un filtre vide | ok | vu au banc |
| Recherche | « CROISSANT sucre » | Accents et casse ignorés | ok | vu au banc |
| Date | 24/12 | GET `tarifs?shop=3&date=2026-12-24` | ok | vu au banc |
| Ligne de catégorie | Lire | `font-weight: 600` | design | code p/public/dashboard/produits.css:10 (D2) |
| Prix : saisies fausses | « », « abc », « -1 », « 1,234 », « 1 80 » | « un prix en euros, deux décimales au plus (ex. 4.90) » | ok | vu au banc |
| Prix : 0 | « 0 » | « Ce prix est trop bas pour être écrit. » | ok | vu au banc |
| Prix : arrondi | « 1,83 » | « 1,70 € → 1,85 € TTC (1,83 € arrondi aux 5 centimes), soit 1,75 € hors TVA » | ok | vu au banc |
| Prix : le même | « 1.7 » | « TF Buddy porte déjà ce prix », sans Confirmer | ok | vu au banc |
| Prix : au-dessus du maximum | « 2,50 », « 99999 » | Refusé, « 2,20 € TTC au plus » | ok | vu au banc |
| Entrée, Échap dans le champ | Touches | Entrée montre l'aperçu ; Échap ferme le champ | ok | vu au banc |
| Confirmer ce prix | Double clic | Un seul PATCH `/shops/3/products/1610006/price {portion_price: "1.85"}` ; message ; prix relu 1,85 € | ok | vu au banc |
| Prix d'une portion | 1/4 de quiche à 7,20 € | PATCH `/shops/3/product-portions/64/price {price: "7.20"}` | ok | vu au banc |
| Prix très bas accepté | Quiche entière 13,90 € → 3,33 € | Aperçu « 13,90 € → 3,35 € TTC », Confirmer offert | amélioration | vu au banc (A2) |
| Prix déjà au-dessus du maximum | Spaghetti | En bordeaux, l'infobulle le dit ; 9,90 € accepté | ok | vu au banc |
| Marge attendue, concurrents, conseillé | Lire | Colonnes remplies ; « attendue 65,0 % » en couleur du texte | ok | vu au banc |

## 10. Produits › Tarifs › Fiche, Liste des prix, Allergènes, Recalculer

Banc. Captures : `captures/5-fiche-produit.png`, `captures/5-liste-des-prix.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Fiche d'un produit | Clic sur Croissant Amandes | Coût HT et TTC (recette, emballage), attributs, compétences, recette et emballage ligne à ligne | ok | vu au banc |
| Allergènes de la fiche (correctif D5 du 04/12) | Lire | « Gluten, Lait, Œufs », en français | ok | vu au banc |
| Fiche au coût incomplet | Une quiche | « coût incomplet · tarifs du magasin » | ok | vu au banc |
| Fiche d'un produit divisible | Blanquette | Attributs, « Vendu au poids ou à la découpe : oui » | ok | vu au banc |
| Fiche technique d'une sous-recette | Clic | PDF dans l'aperçu | ok | vu au banc |
| Fiche technique du produit (PDF) | Clic | 404 : le banc ne la simule pas | pas testé | vu au banc |
| Fermer la fiche par le fond | Clic | Fermée | ok | vu au banc |
| Fermer la fiche par Échap | Touche | Reste ouverte | bug | vu au banc, code p/public/dashboard/produits.js:649 (B4) |
| Liste des prix : fenêtre | Ouvrir | Entreprises (HT et TTC) par défaut (correctif D6 du 04/12), FR NL EN IT PL, sans date, catégories | ok | vu au banc |
| Liste des prix : catégories envoyées (bloquant du 04/12) | Ouvrir en NL | `categories=51000,34000,…` dans la GET | ok | vu au banc |
| Liste des prix : une catégorie filtrée | Quiches | Seule Quiches est cochée | ok | vu au banc |
| Liste des prix : IT, magasin, sans date | Ouvrir | GET `lang=it&public=shop&categories=14100&sansdate=1` ; pas d'original (IT, sans date) | ok | vu au banc |
| Liste des prix : Échap | Touche | Reste ouverte | bug | vu au banc (B4) |
| Allergènes (PDF) | Clic | 404 : le banc ne le simule pas ; Échap ferme l'aperçu | pas testé | vu au banc |
| Recalculer les coûts | Clic, confirmer | POST `/shops/3/recipes/recalculate` ; « Coûts des recettes recalculés dans TF Buddy (45 recettes) » ; tarifs relus | ok | vu au banc |
| Recalculer sans compte du magasin | Clic | Bouton éteint | ok | vu au banc |

## 11. Produits › En caisse

Banc. Capture : `captures/5-en-caisse.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | Lire | 23 vendables sur 45 ; 22 pas en caisse : pas de prix (11), pas de période (11), plus de stock (10) | ok | vu au banc |
| Filtres | Pas en caisse, Vendables, Tous | 22 · 23 · 45 | ok | vu au banc |
| Recherche | « quiche » | 2 lignes | ok | vu au banc |
| Détail | Clic | Les 6 contrôles, oui ou non en couleur du texte, « qui le règle » | ok | vu au banc |
| Changer le prix | Clic | Tarifs, recherche sur le produit | ok | vu au banc |
| Compter le stock | Clic | Stock, recherche sur le produit | ok | vu au banc |
| Fermer le détail | Clic | Fermé | ok | vu au banc |

## 12. Produits › Périodes

Banc. Capture : `captures/5-periodes.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | Lire | 7 périodes en cours sur 15 | ok | vu au banc |
| En cours, Toutes | Clic | 7 · 15 | ok | vu au banc |
| Chaque année, Une fois | Clic | 14 · 1 | ok | vu au banc |
| Recherche | « noel » | Noël & Nouvel An (accents ignorés) | ok | vu au banc |
| PDF des périodes cochées | Sans case, puis 2 cases | Éteint, puis GET `type=periodes&ids=14,17` ; pas d'original (décision 12) | ok | vu au banc |
| PDF d'une période | Clic | Notre version et « Original TF Buddy » | ok | vu au banc |

## 13. Produits › Stock

Banc. Capture : `captures/5-stock-compter.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | Lire | 44 suivis, 5 jamais comptés, 6 sans stock, 9 avec des pièces réservées | ok | vu au banc |
| Filtres | Suivis, Jamais comptés, Sans stock, Non suivis | 44 · 5 · 6 · 1 | ok | vu au banc |
| Recherche par numéro | « #1610006 » | 1 ligne | ok | vu au banc |
| Compter : saisie | « », « -2 », « abc », « 1,23456 » | Enregistrer éteint ; 4 décimales au plus | ok | vu au banc |
| Compter : la case « c'est le nombre compté » | 12 sans, puis avec | Éteint, puis allumé ; la valeur reste | ok | vu au banc |
| Compter : nombre énorme | « 99999999 » | Accepté | amélioration | vu au banc (A3) |
| Compter : enregistrer | 12 | POST `/panel/shops/3/inventory/6700238 {in_stock, expected_in_stock, expected_initialized_at, expected_movement_id, idempotency_key}` ; « Stock de Abricot & Cerise : 12 (avant jamais compté) » | ok | vu au banc |
| Compter : Échap | Touche | Ferme le comptage | ok | vu au banc |

## 14. Produits › Stock › Mouvements

Banc.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | Lire | 168 entrés, 42 vendus, 3 jetés, 4 comptages, 1 incomplet | ok | vu au banc |
| Sens | Entrées, Sorties, Tous | 12 · 16 · 20 ; `sens=in`, `out`, `all` | ok | vu au banc |
| Type | Production | 8 lignes, `type=PRODUCTION` | ok | vu au banc |
| Raisons | Lire | Les raisons du panel, en français | ok | vu au banc |
| Dates inversées | Du après au | Remises dans l'ordre (20/11 au 04/12) | ok | vu au banc |
| Recherche (Entrée) | « Croissant » | 6 lignes, `q=Croissant` | ok | vu au banc |
| Détail | Clic | Produit, origine, document, par qui, commentaire | ok | vu au banc |
| Pages | Suivants, puis retour | 20 → 8 → 20 | ok | vu au banc |
| Exporter (CSV) | Clic | Téléchargé, sans aperçu (décision 10) | ok | vu au banc |
| Mouvements d'un produit, puis tous | Clic | `produit=1610008`, puis la liste entière | ok | vu au banc |

## 15. Produits › Pertes

Banc. Capture : `captures/5-pertes.png`. Le banc rend les mêmes pertes quelle que soit la période : seules les GET
sont vérifiées.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Ouvrir l'onglet | Ce mois, 01/12 au 05/12 (décision 11) | ok | vu au banc |
| Résumé (correctif D2 du 04/12) | Lire | Ventes perdues HT et coût des recettes, chacun en % du CA | ok | vu au banc |
| Aujourd'hui, 7 jours, Mois dernier | Clic | GET `du=au=2026-12-05` ; `2026-11-29…2026-12-05` ; `2026-11-01…2026-11-30` | ok | vu au banc |
| Filtres | Plus de 5 %, 2 à 5 %, 0 à 2 %, Tous | 22 · 30 · 38 · 90 | ok | vu au banc |
| Tri | Chaque colonne, deux fois | Trie, puis inverse, dans chaque catégorie | ok | vu au banc |
| Recherche | « croissant » | 4 lignes | ok | vu au banc |
| Dates inversées | Du après au | Remises dans l'ordre | ok | vu au banc |
| Synthèse PDF | Clic | Notre version, « Original TF Buddy » à côté | ok | vu au banc |
| Détail PDF | Clic | L'original de TF Buddy, « Notre version » à côté (décision 09) | ok | vu au banc |
| Fiche du magasin dans la réponse | GET `/dashboard/produits/pertes` | Ni mot de passe ni IBAN du banc dans la réponse (0 occurrence) | ok | vu au banc |

## 16. Produits › Pertes › Déclarer une perte

Banc. Capture : `captures/5-declarer-perte.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | Clic | « aujourd'hui, 05/12 », les produits suivis avec leur stock, les cinq raisons | ok | vu au banc |
| Enregistrer éteint | Vide, produit seul | Éteint | ok | vu au banc |
| Quantité décimale | « 2,5 » | Éteint : un entier (décision 06) | ok | vu au banc |
| Raison « autre » | Sans commentaire, puis avec | Éteint, puis allumé ; le focus reste dans le champ | ok | vu au banc |
| Quantité 0 | « 0 » | Éteint | ok | vu au banc |
| Quantité au-delà du stock | « 99999 » (stock 3) | Allumé ; le serveur refuse « au plus 3 : le stock lu » | amélioration | vu au banc, code p/src/produits_tfb.php:1104 (A3) |
| Enregistrer | 1 × Abricot, autre | POST `/panel/shops/3/production/waste {request_id, date, expected_day_revision, comment, lines[{id_product, quantity, reason, expected_stock, expected_last_movement_id}]}` ; message ; formulaire fermé | ok | vu au banc |
| Compte de l'écriture | Code | Compte du magasin seul, et le bon | ok | code p/src/produits_tfb.php:1044, :1109 |

## 17. Produits › Le compte du magasin

Banc. Capture : `captures/5-sans-compte-caisse.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Sans compte : Tarifs | Ouvrir | Lisible | ok | vu au banc |
| Sans compte : aperçu d'un prix | 1,80 € | « …connectez-le (téléphone, PIN, code SMS) » et « Connecter le compte » | ok | vu au banc |
| Sans compte : écriture forcée | POST sans jeton | 403, rien au banc | ok | vu au banc |
| Sans compte : En caisse, Stock | Ouvrir | Carte de refus, « Connecter le compte », « Relire » | ok | vu au banc |
| Sans compte : Pertes | Ouvrir | Lisible (compte du cockpit) ; la déclaration exige le compte du magasin | ok | vu au banc |
| Jeton d'un autre magasin : écritures | Prix, recalcul, suppression d'un concurrent | 403 « Le compte TF Buddy connecté est celui d'un autre magasin » | ok | vu au banc |
| Jeton d'un autre magasin : lecture du stock | GET | 200 au banc : la lecture s'en remet à TF Buddy | pas testé | vu au banc (à vérifier en réel) |
| Jeton expiré | POST d'un prix | Accepté au banc, qui ne lit pas `exp` ; TF Buddy répond 401 en réel | pas testé | vu au banc |

## 18. Produits au téléphone (390×844)

Banc, lecture. Capture : `captures/5-telephone-tarifs.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Onglets | Lire | Tarifs et En caisse seuls | ok | vu au banc |
| Largeur | Mesurer | 390 px, pas de défilement horizontal | ok | vu au banc |
| Tarifs en lecture | Lire | Prix et coefficient, pas de bouton de prix | ok | vu au banc |
| Recherche | « croissant » | 3 lignes | ok | vu au banc |
| En caisse en lecture | Lire, filtre Tous | Ce qui manque, pas de détail ; 45 | ok | vu au banc |

## 19. Promotions (`vue=promos`)

Réel, lecture ; l'aperçu du bundle (POST) bloqué.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Ouvrir | GET `promos-magasin/canaux` (30 jours), `assistant/magasin/bundles`, `promos-magasin&frais=1` (relu à l'ouverture, décision du 21/10) | ok | vu en réel |
| ↻ relire le panel | Clic | Une GET `&frais=1`, « relu au panel à 11:41 » | ok | vu en réel |
| Phrase des promotions reconnues | Lire | « 1 promotions reconnues dans les tickets » | bug | vu en réel, code p/public/dashboard/dashboard.js:4328 (B9) |
| En nombre, En remise €, 7 et 30 jours | — | Gestes présents, non cliqués | pas testé | vu en réel |
| Coach Vente : le constat → les couples | Clic | Couples « le produit qui attire + le produit qui rapporte », marge du ticket | ok | vu en réel |
| Coach Vente : le prix | Clic | « Séparés, ils font 4,30 €. À 3,90 €… » ; la marge selon le prix | ok | vu en réel |
| Coach Vente : la fiche | Clic | Nom, « 1 × … + 1 × … », 3,90 € au lieu de 4,30 €, en caisse lundi 7 décembre | ok | vu en réel |
| Coach Vente : numéros des étapes | Lire | Cercles numérotés | design | code p/public/dashboard/bundles.css:12, :86, :110 (D3) |
| Couleurs du Coach Vente | Code | Couleurs en dur | design | code p/public/dashboard/bundles.css:34, :93 (D4) |
| Marge de base des bundles | GET `assistant/magasin/bundles` | Compte un coût 0 (100 %) et 7 marges négatives | bug | vu en réel, code p/src/bundles.php:85 (B10) |
| Voir la fiche (aperçu), lancer | Clic | POST bloqué (403) | pas testé | vu en réel |
| En discuter avec le Coach Vente | — | Non essayé (IA) | pas testé | — |

## 20. Concurrence › La page

Réel, lecture.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Ouvrir | « + Relevé terrain », « Gérer les concurrents », « Prix comparés » ; GET `benchmarks/magasin`, `promos-magasin/produits`, `analyse/produits` | ok | vu en réel |
| + Relevé terrain : compte de l'écriture | Code | `wr_benchmark_releve` écrit avec le compte du cockpit (`BenchmarkApi`), sans le jeton du magasin | bug | code consultant/src/benchmark.php:1101-1144 (B2) |
| + Relevé terrain : types du panel (correctif du 04/12) | Code | `benchmarkTypePanel` : bakery, confectionery, market, other | ok | code consultant/src/benchmark.php:1089 |
| + Relevé terrain : envoyer | — | POST en ligne interdit, route absente du banc | pas testé | — |

## 21. Concurrence › Gérer les concurrents

Banc (concurrents fictifs). Captures : `captures/5-concurrents.png`, `captures/5-releve-taille.png`,
`captures/5-releve-prix-1000.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir le tiroir | Clic | « Les concurrents du magasin » | ok | vu au banc |
| Filtres | Actifs, À mettre à jour, Inactifs, Tous | 3 · 1 · 1 · 4 ; la ligne « à mettre à jour » en gris | ok | vu au banc |
| Concurrent d'un autre magasin | Lire | Jamais montré | ok | vu au banc |
| Ancien type « Artisan » | Lire | Montré « Boulangerie » | ok | vu au banc, code p/src/concurrents_tfb.php:45-56 |
| Ombre du tiroir | Lire | `box-shadow` | design | code p/public/dashboard/concurrents.css:4 (D5) |
| Ouvrir un concurrent | Clic | Ses relevés, « Voir les prix » | ok | vu au banc |
| Nouveau relevé : date | Date future | Bornée à aujourd'hui ; « La date du relevé : aujourd'hui ou un jour passé. » | ok | vu au banc |
| Nouveau relevé : créer | 05/12, « Audit banc » | « Relevé du 5 déc. 2026 créé dans TF Buddy : 3 prix recopiés » (décision 15) | ok | vu au banc |
| Modifier un concurrent : contrôles | Distance −3, nom vide | « La distance : un nombre de kilomètres, 0 ou plus. » ; « Le nom est attendu. » | ok | vu au banc |
| Modifier un concurrent : enregistrer | Type Pâtisserie | `confectionery` écrit ; « … est enregistré dans TF Buddy. » | ok | vu au banc |
| Corriger un prix : formulaire | Ouvrir | Les valeurs relues, catégorie, mon produit, unité, taille, qualité, note | ok | vu au banc |
| Corriger un prix : taille décimale | 0,5 kg | Enregistré 0,5, montré « 1 kg » | bug | vu au banc, code p/public/dashboard/concurrents.js:165 (B6) |
| Corriger un prix : 1 000 € ou plus | 1 234,50 €, puis la note seule | « Rien n'est changé : Le prix : un montant plus grand que 0. » | bug | vu au banc, code p/public/dashboard/concurrents.js:60 (B7) |
| Corriger un prix : promo plus haute | Promo 5 > 2,90 | « Le prix promo : plus grand que 0 et pas plus que le prix. » | ok | vu au banc |
| Corriger un prix : qualité | 11 | « La qualité : un nombre entier de 0 à 10. » | ok | vu au banc |
| Supprimer un prix, un relevé, un concurrent | Clic | Confirmation avant | ok | vu au banc |
| Échap | Touche | Ferme le tiroir | ok | vu au banc |

## 22. Concurrence › Prix comparés

Banc. Capture : `captures/5-prix-compares.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | Lire | 5 produits, 2 concurrents, 8 prix, écart moyen + 4,6 % | ok | vu au banc |
| Fraîcheur du dernier relevé | Relevé du jour | « (il y a 0 jour) » | bug | vu au banc, code p/public/dashboard/concurrents.js:186 (B8) |
| Écart invraisemblable | Pain gris 800 g | 3,10 € face à 32,00 € : −90,3 %, compté dans la moyenne | amélioration | vu au banc (A5) |
| Filtres | Plus cher, Moins cher, Égal, Tous | 4 · 1 · 0 · 5 | ok | vu au banc |
| Au moins N prix | 2 | 3 produits | ok | vu au banc |
| Recherche | « croi » | 1 ligne, le focus reste | ok | vu au banc |
| Raccourcis | 30 jours, 90 jours, 12 mois | GET `du=2026-11-06`, `2026-09-07`, `2025-12-06`, `au=2026-12-05` | ok | vu au banc |
| Détail d'un produit | Clic | Chaque concurrent, son prix, sa date | ok | vu au banc |
| Du après au | Saisie | Refusé, l'erreur est dite | ok | vu au banc |

## Bugs

### B1 · Analyse : le food cost et la marge comptent des coûts de recette incomplets — bloquant
- Où : `consultant/src/analyse_produits.php:619-620` (le coût pris dans `recipe_cost_net`, seul le 0 devient « coût
  manquant ») ; `p/src/dashboard_analyse.php:33-46` (`daMarge`) ; `p/public/dashboard/analyse.js:228-230` et `:315`
  (couverture) ; le PDF (`daProduits`, `daTotaux`).
- Reproduire : GET `/dashboard/analyse/periode?shop=3&du=2026-12-01&au=2026-12-04` sur le cockpit, et GET TF Buddy
  `/shops/3/statistics/sales/product-category-groups` sur les mêmes jours ; comparer produit par produit avec
  `margin_status`.
- Constaté : TF Buddy classe 23 produits COST_INCOMPLETE. Les 8 au coût 0 sont bien « coût manquant ». Les 15 autres
  (43 % du CA) gardent un coût partiel, compté comme connu : coût matière 4 860,20 € au cockpit contre 5 726,07 € chez TF
  Buddy, food cost 40,8 % (écran et PDF) contre au moins 46,4 % ; « connue sur 98 % du CA » (Jour 04/12). Cougnou - Sucre
  a un food cost de 37,4 % en vert et « marge brute 63,3 % : bonne ». Tarifs, lui, met ces produits « au coût à
  compléter » (`p/src/produits_tfb.php:135-136`).
- Attendu : un coût incomplet n'entre ni dans le food cost, ni dans la marge, ni dans la couverture ; il est dit « coût
  incomplet », comme dans Tarifs.
- Correction proposée : garder `margin_status` (ou `cost_unknown`) de la réponse déjà lue (`apCondense`,
  `consultant/src/analyse_produits.php:60-70`) et le traiter comme « coût manquant » ; un test dans
  `p/bin/tests_analyse.php`.

### B2 · « + Relevé terrain » écrit avec le compte du cockpit — bloquant
- Où : `consultant/src/benchmark.php:1101-1144` (`wr_benchmark_releve` : `BenchmarkApi::creerConcurrent`,
  `creerObservation`, `creerItem` par `PanelApi::sonde`), ouvert aux magasins par `shared/src/acces.php:43`.
- Reproduire : Vendre › Concurrence › « + Relevé terrain » › un prix › envoyer (POST `/benchmarks/releve`). Par le code :
  non rejoué (POST en ligne interdit, route absente du banc).
- Constaté : le concurrent, le relevé et le prix sont écrits dans TF Buddy avec le compte consultant du cockpit, sans
  `X-TFB-Jeton` ni `btqBonMagasin`. Le tiroir de la même page écrit, lui, avec le compte du magasin seul (jeton d'un autre
  magasin refusé, vu au banc).
- Attendu : une écriture du magasin avec le compte du magasin seul, et le bon, comme le tiroir.
- Correction proposée : faire passer le relevé terrain par `concurrents_tfb.php` (`pdtEcrireMagasin` ou
  `tfaEcrireMagasin`), ou le retirer au profit de « Nouveau relevé » du tiroir.

### B3 · Fiche ouverte depuis Développement : « + » et « − » mettent le prix à 0,05 €, que « Adapter » écrit — majeur
- Où : `p/public/dashboard/dashboard.js:5940` (le bouton « Fiche complète ↗ » porte `data-fq=""` et `data-fv=""`),
  `:9708` (`prixEnc` nul), `:9719` (le pas part de `prixEnc || 0`).
- Reproduire : Produits › Développement › Viennoiserie › Croissant › « Fiche complète ↗ » › Recette & marge › « + ».
- Constaté : prix simulé 0,05 € (« × 0,07, sous le coût acceptable, marge brute −1 298 % ») ; « Adapter mon prix de
  vente » montre « En caisse : 1,70 € → 0,05 € TTC » ; Confirmer envoie au banc PATCH
  `/shops/3/products/1610006/price {portion_price: "0.05"}`, message « … 0,05 € TTC au lieu de 1,70 €, marge −1 381,7 % ».
- Attendu : « + » donne 1,65 € HT (le prix du catalogue plus 5 centimes), « − » 1,55 €.
- Correction proposée : partir du prix HT du catalogue (`data-fp`, déjà sur le bouton) quand le prix encaissé manque, ou
  remplir `data-fq` et `data-fv` depuis la ligne de Développement ; plus le plancher de A2.

### B4 · Échap ne ferme ni la fiche d'un produit ni la Liste des prix (Produits) — mineur
- Où : `p/public/dashboard/produits.js:649` (l'écoute du clavier est sur le module seul) et `:633` (Échap y ferme bien
  `st.mo`).
- Reproduire : Tarifs › clic sur un coût (fiche) ou « Liste des prix… », puis Échap.
- Constaté : la fenêtre reste ouverte ; le focus est perdu au rendu, l'événement n'atteint pas le module. Le clic sur le
  fond la ferme.
- Attendu : Échap ferme la fenêtre, comme ailleurs (fiche de Développement, tiroir des concurrents).
- Correction proposée : écouter Échap sur `document` tant qu'une fenêtre est ouverte, ou donner le focus à la fenêtre.

### B5 · Analyse, Du … au : › mène à une plage qui finit dans le futur — mineur
- Où : `p/public/dashboard/analyse.js:79` (`decaler` avance les deux dates de la longueur de la plage), `:621` (›
  allumé tant que le nouveau début est passé), `:68` (le libellé).
- Reproduire : Analyse › 13 semaines › Du … au (07/09 au 04/12) › ›.
- Constaté par le code : la plage devient du 05/12/2026 au 03/03/2027, dite « face aux 89 jours d'avant » ; le serveur
  rabat la fin à aujourd'hui et compare un jour à un jour (`p/src/dashboard_analyse.php:99-103`).
- Attendu : la fin jamais après aujourd'hui, la période d'avant de même longueur, dite telle quelle.
- Correction proposée : dans `decaler`, borner `au` à aujourd'hui ; éteindre › si la plage décalée dépasse aujourd'hui.

### B6 · Relevé d'un concurrent : une taille décimale est arrondie à l'affichage — mineur
- Où : `p/public/dashboard/concurrents.js:165` (`nf(i.taille, 0)`).
- Reproduire : tiroir › Boulangerie du Centre › relevé du 2 déc. › Pain gris 800 g › Corriger › kg, 0,5.
- Constaté : enregistré 0,5 (relu dans le formulaire), montré « 1 kg » (`captures/5-releve-taille.png`).
- Attendu : « 0,5 kg ».
- Correction proposée : jusqu'à trois décimales, sans zéros de fin.

### B7 · Relevé d'un concurrent : un prix de 1 000 € ou plus bloque la correction suivante — mineur
- Où : `p/public/dashboard/concurrents.js:60` (`formEl` remet le prix en `nf(x.prix, 2)`, « 1 234,50 » avec une espace
  fine) ; `p/src/concurrents_tfb.php:72` (`cnqNombre` n'ôte que l'espace ordinaire).
- Reproduire : corriger un prix à 1 234,50 €, puis rouvrir et ne changer que la note.
- Constaté : 422, « Rien n'est changé : Le prix : un montant plus grand que 0. » (`captures/5-releve-prix-1000.png`).
- Attendu : la note enregistrée ; un message juste si le prix est illisible.
- Correction proposée : ôter toute espace (`\s`, U+00A0, U+202F) dans `cnqNombre`, ou remplir le champ sans séparateur
  de milliers.

### B8 · Prix comparés : « il y a 0 jour » — mineur
- Où : `p/public/dashboard/concurrents.js:186`.
- Reproduire : un relevé daté d'aujourd'hui, onglet Prix comparés.
- Constaté : « dernier relevé le 5 déc. 2026 (il y a 0 jour) » (`captures/5-prix-compares.png`).
- Attendu : « (aujourd'hui) », « (hier) » à 1.
- Correction proposée : traiter 0 et 1 à part.

### B9 · Promotions : « 1 promotions reconnues » — mineur
- Où : `p/public/dashboard/dashboard.js:4328` (le pluriel suit `P.length`, le nombre `P.filter(p => p.id !== 'x').length`).
- Reproduire : Vendre › Promotions, magasin 3, en ligne.
- Constaté : « 1 promotions reconnues dans les tickets ».
- Attendu : « 1 promotion reconnue ».
- Correction proposée : calculer le nombre une fois et accorder sur lui.

### B10 · Bundles : la marge de base compte des coûts nuls et des coûts plus hauts que le prix — mineur
- Où : `p/src/bundles.php:85` (seul un coût numérique est exigé) et `:95` (la marge).
- Reproduire : GET `/assistant/magasin/bundles?shop=3` en ligne.
- Constaté : Sauce Vinaigrette au coût 0 compte 100 % ; 7 produits ont une marge négative (jusqu'à −349,9 %) ; Bombe
  Chocolat Ind. 97,6 % (« coût manquant » dans l'Analyse). Base 57,2 % au lieu de 57,4 % sans eux ; les couples proposés
  ne changent pas.
- Attendu : les mêmes exclusions que l'Analyse (`daMarge` : coût nul, sous 5 % du prix HT ou au-dessus).
- Correction proposée : reprendre ce filtre dans `bndProduits`.

## Design system

### D1 · Tous les produits plus large que sa carte à 1440 px — (§7.8, §12)
- Où : `p/public/dashboard/analyse.js:385-388` (`.an-defile`, dix colonnes sans retour à la ligne).
- Constaté : la colonne « Face à novembre, mêmes jours » est coupée au bord de la carte, il faut défiler (vu en réel).
- Attendu : le tableau tient à 1440 px ; un en-tête plus court (« face à nov. ») ou le prix moyen en `.sub`.

### D2 · Graisse 600 dans Tarifs — (§4.1, §4.3)
- Où : `p/public/dashboard/produits.css:10` (ligne de catégorie), `:36` (total de la fiche).
- Constaté : `font-weight: 600`, hors des deux graisses (`captures/5-tarifs-apercu.png`, « Viennoiserie Ind. »).
- Attendu : 400, ou 700 si c'est un accent de la liste du §4.3.

### D3 · Numéros dans des cercles — (règle de Sam : pas de pastille ; §12, aucune pilule)
- Où : `p/public/dashboard/analyse.css:98` (`.an-qn`), `p/public/dashboard/bundles.css:12`, `:86`, `:110`.
- Constaté : les questions du produit et les étapes du Coach Vente sont numérotées dans des ronds.
- Attendu : le numéro en texte, ou un rectangle aux coins de 4 à 8 px.

### D4 · Couleurs en dur — (§3)
- Où : `p/public/dashboard/analyse.css:188-191` (barres de la frise), `p/public/dashboard/bundles.css:34` (#1B6FA8),
  `:93` (#6f1622).
- Attendu : les jetons du §3.

### D5 · Ombre du tiroir des concurrents — (§2, pas d'ombre ; §12)
- Où : `p/public/dashboard/concurrents.css:4` (`box-shadow: -12px 0 40px …`).
- Attendu : une bordure `--line` à gauche du tiroir.

## Améliorations

### A1 · Le CA HT de TF Buddy dans l'Analyse — effort petit
- Pourquoi : le CA HT est estimé par le prix du catalogue (`p/src/dashboard_analyse.php:36`) ; 30 € d'écart sur 4 jours
  (0,24 %), plus sur une période où un prix a changé.
- Quoi : garder `sales_net` de `product-category-groups`, déjà lu ; l'estimation seulement s'il manque.

### A2 · Un plancher au prix écrit — effort petit
- Pourquoi : `pxpEcrire` ne refuse qu'un prix nul (`p/src/prix_produit.php:135`) ; 0,05 € (B3) et une quiche entière de
  13,90 € à 3,35 € passent après un simple aperçu.
- Quoi : sous le coût de recette, ou à moins de la moitié du prix actuel, une seconde confirmation qui dit la marge.

### A3 · Les saisies de quantité bornées à l'écran — effort petit
- Pourquoi : le comptage accepte 99 999 999 ; « Déclarer une perte » allume Enregistrer pour 99 999 pièces quand le
  stock lu est 3, le serveur seul refuse.
- Quoi : borner la perte au stock lu (« au plus 3 ») et demander une confirmation au-delà de dix fois le stock attendu.

### A4 · Des tests pour ces cas — effort petit
- Pourquoi : aucun test ne couvre `margin_status` (B1), le pas de la fiche sans prix encaissé (B3), ni une espace fine
  dans `cnqNombre` (B7).
- Quoi : un cas par bug dans `p/bin/tests_analyse.php`, `tests_prix_produit.php`, `tests_concurrents.php`.

### A5 · Prix comparés : signaler un écart invraisemblable — effort petit
- Pourquoi : un relevé à une autre unité (Pain gris 800 g : 3,10 € face à 32,00 €, −90,3 %) fausse l'écart moyen, calculé
  par TF Buddy (+4,6 % au lieu d'environ +28 % sans lui).
- Quoi : au-delà de ±50 %, l'écart en gris avec « unité à vérifier », et la moyenne dite sans lui.

## Pas testé

- Toute écriture sur les vraies données (prix, comptage, perte, relevé, bundle) : interdit. Elles sont faites au banc
  quand il les simule.
- « + Relevé terrain » : POST en ligne interdit et route absente du banc ; B2 est établi par le code.
- « Demander au réseau » de la fiche : POST d'assistance sur les vraies données.
- Aperçu, lancement et Coach Vente en conversation (Promotions) : POST bloqués ; IA.
- Fiche technique PDF d'un produit et Allergènes PDF : 404 au banc, qui ne les simule pas.
- Jeton expiré : le banc ne lit pas `exp` ; en réel, TF Buddy répond 401 (le module l'oublie alors, `magasinExpire`).
- Lecture du stock avec le jeton d'un autre magasin : 200 au banc, TF Buddy décide en réel ; à vérifier.
- Recherche de Tous les produits ; « En nombre », « En remise € », 7 et 30 jours des Promotions : non cliqués.
- Le jour près de minuit (le serveur prend `date('Y-m-d')`, le navigateur son heure) : pas d'horloge truquée.
- Téléphone : seuls Tarifs et En caisse y sont (variante A) ; Analyse, Promotions et Concurrence n'y sont pas.

## Tests existants

| Commande | Résultat |
|---|---|
| `php shared/bin/tests_noms_globaux.php` | 340 fichiers, 5 430 fonctions, 1 073 constantes globales, aucune en double ; code 0 |
| `php shared/bin/test_chargement.php` | tous les points d'entrée se chargent ; code 0 |
| `php panel/bin/tests_analyse.php` | 40 ok, 0 KO |
| `php panel/bin/tests_produits.php` | 162 ok, 0 KO |
| `php panel/bin/tests_prix_produit.php` | 40 réussis, 0 échecs |
| `php panel/bin/tests_recette_produit.php` | 17 ok, 0 KO |
| `php panel/bin/tests_bundles.php` | Tout est vert : 35 vérifications |
| `php panel/bin/tests_concurrents.php` | 81 ok, 0 KO |
| `php marketing/bin/tests_promos.php` | 127 ok, 0 KO |
| `php marketing/bin/tests_promos_reseau.php` | 37 ok, 0 KO |
| `node --check` sur `analyse.js`, `produits.js`, `concurrents.js`, `bundles.js` | sans erreur |
