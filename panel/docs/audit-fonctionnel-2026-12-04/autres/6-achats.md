# Part 6, Achats et stock : « Différent du panel » et « Confort »

Le 04/12/2026. Source : `6-achats-stock.md`, « À corriger › 2 » et « 3 ».
Bilan : 13 faits, 3 pas faits, 2 à décider.

Les captures ont été prises au banc (port 8436, `deviceScaleFactor: 1`, données fictives), dans ce dossier :
`6-<sujet>-avant.png` / `-apres.png`.

| N° | Point | Statut | Où, ou pourquoi | Capture |
|---|---|---|---|---|
| D1 | PDF d'inventaire : emballages, valeur par ligne | **fait** | achats.php:1443-1500. Les emballages (somme des colis des codes) ont une colonne et une tuile, au scanner seulement. La valeur par ligne vaut le compté × le prix HT du jour. Elle ne s'affiche que si elle retombe sur le total de TF Buddy (à 2 cents près). Sinon une note renvoie à l'original : TF Buddy garde les prix du jour du comptage. Revu hors ligne avec les vrais n° 233 et 235 (lus en GET). Le 233 donne 185 emballages, comme l'original, et pas de valeur (6 879,75 € ≠ 6 961,16 €). Le 235 a une valeur (76,73 €). | `6-inventaire-pdf-scanner`, `6-inventaire-pdf-saisi` |
| D2 | PDF du tarif : la matière (franchise) | **fait** | achats.php:267-283 et 1504-1530. La matière vient de `franchisee_material_name` du tarif, puis de `catalog-mappings` (par produit ou par SKU). La colonne n'apparaît que si une matière est connue. Un prix rendu deux fois par la jointure n'est compté qu'une fois. | `6-tarif-pdf` |
| D3 | En-tête des documents | **pas fait** | En-tête commun, fait par la part 2 (`doc_magasin.php`). | — |
| D4 | Ville en double dans l'adresse | **pas fait** | En-tête commun, fait par la part 2 (`doc_magasin.php`). | — |
| D5 | Scanner : `total_quantity` de `verify-codes` | **fait** | achats.php:543 (`achQuantiteLue`), repris par `achScannerElements` et `achCodes`. Le total de TF Buddy est pris quand il est rendu, sinon colis × taille. | serveur seul, pas de capture |
| D6 | Modifier le dernier inventaire : la case du stock | **fait** | achats.php:1849 ; achats.js:557. La case « Mettre aussi le stock à jour » est cochée par défaut. Décochée, la requête envoie `override_inventory: false`, rien ne passe à 0, et le message dit « stock inchangé ». | `6-inventaire-modifier` |
| D7 | Réclamation produit : maximum invisible | **pas fait** | Dans `dashboard.js` (`rcFormulaire`), hors de mes fichiers. Le plafond existe déjà côté serveur (`rcLigneLivree`). | — |
| D8 | Réclamation produit : livraisons à venir proposées | **fait** (serveur) | reclamations_magasin.php:333. Quand les commandes livrées ont été lues avec le compte du magasin, celles « en cours » sortent de la liste. Sans ce compte (cockpit, invendus), rien ne change. | `6-reclamation-livraisons` |
| D9 | Évolution des tarifs : taille et prix à l'unité par ligne | **fait** (avec le bloquant 3), vérifié | achats.js (`pageTarifs`). Vu au banc : les œufs passent de 360 à 180 pièces au même prix à la pièce, la variation est de 0,0 %. Sur les vraies données (fournisseur 700), TF Buddy donne le même colis (8) aux deux prix : −50,01 % reste. | `../correctifs/achats-tarif-variation-*.png` |
| D10 | Téléphone d'un contact | **fait** | achats.php:739-740. Le motif est celui du panel : 5 à 20 caractères, chiffres, espaces, `+ - ( )`, avec un message clair. Un contact existant écrit avec `/` ou `.` doit être corrigé pour être enregistré à nouveau. | `6-contact-telephone` |
| D11 | Demande d'achat : `markup_qty`, `order_by_client` | **à décider** | Le panel les lit dans `material-requisitions/list` (demande globale `stock_minimum`). Le dashboard n'a pas ce parcours : il passe par fournisseur, par `stock-minimum-items`. Le Swagger ne dit pas comment ces champs se calculent. Les ajouter, c'est ajouter ce parcours : un choix de produit. | — |
| D12 | Fournisseur libre : IBAN, site, main-d'œuvre | **fait** | achats.php:653 et 1760-1775 ; achats.js:756. Les champs facultatifs du panel sont ajoutés, avec une note. L'IBAN est contrôlé (clé modulo 97). Il part à TF Buddy, et ne revient jamais au navigateur ni au journal. | `6-libre-fournisseur` |
| D13 | Réclamation produit : `finalize-export` toujours appelé | **à décider** | Écart voulu. Reste à confirmer avec TF Buddy, car le panel ne l'appelle pas pour un produit. | — |
| C1 | Livraison libre : le premier clic se perd | **fait** | achats.js:714 (`libreEtat`) et 992-995. Le bouton et le prix géré se mettent à jour à la frappe, sans redessiner la fenêtre. | `6-libre-bouton` |
| C2 | « À zéro » : le résumé et le message diffèrent | **fait** | achats.php:1856 ; message dans achats.js:915. Un seul compte, à la saisie comme au scanner : les matières pas comptées dont le stock n'était pas 0. Au banc, à la saisie, on passe de « 13 » puis « 19 » à « 13 » puis « 13 ». Au scanner, de « 2 » puis rien à « 2 » puis « 2 ». | `6-inventaire-saisi-valide`, `6-inventaire-scanner-valide` |
| C3 | PDF ouvert après un inventaire | **fait** | achats.js:916. L'aperçu de l'inventaire s'ouvre après validation. | les mêmes que C2 |
| C4 | Livraison libre : fenêtre de confirmation | **fait** | achats.js:721-737 et 877. Elle montre les lignes et les commandes créées (une par fournisseur et par date). On peut revenir à la saisie ou enregistrer. | `6-libre-confirmation` |
| C5 | Banc : `/deliveries/{id}` rendait les lignes de la commande | **fait** | achats_sim.php:367 (`array_merge`). | banc seul, pas de capture |

## Banc

`achats_sim.php` a changé sur quatre points :

- **Inventaires.** Le n° 604 a des colis comptés 2 ou 3 fois. La valeur du n° 612 retombe sur ses prix ; celle des autres, non. Un inventaire validé au banc est valorisé à ses prix.
- **`catalog-mappings`.** SLFood a ses liaisons, avec un second produit relié aux œufs.
- **`verify-codes`.** Il rend `total_quantity`.
- **`/deliveries/{id}`.** La correction C5.

## Tests

- `php panel/bin/tests_achats.php` : 185 ok, 0 KO. 21 tests ajoutés : D1, D2, D5, D6, D10, D12 et C2.
- `php panel/bin/tests_reclamation_refs.php` : 22, tout passe. Un test ajouté, pour D8.
- `php shared/bin/tests_noms_globaux.php` : aucune en double.
- `php shared/bin/test_chargement.php` : tous les points d'entrée se chargent.
- `node --check panel/public/dashboard/achats.js` : ok.

## Non vérifié

- **D5.** On ne sait pas si TF Buddy rend `total_quantity` dans `verify-codes` : c'est un POST, et il est absent du Swagger.
- **D6.** On ne sait pas si TF Buddy accepte `override_inventory: false` (PATCH, non essayé).
- **D2.** `franchisee_material_name` n'a pas été vu dans un vrai tarif : l'API passe par un proxy qui répond 401. La forme de `catalog-mappings` est celle du Swagger.
- **D12.** On ne sait pas si TF Buddy accepte `iban`, `website_url` et `labor_*` (POST, non essayé).
- **Captures.** Note de mémoire « maquette avant/après, puis attendre la validation » : le brief demandait de coder, avec des captures. Le code est fait ; la validation par Sam reste à venir.
