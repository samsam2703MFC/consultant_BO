# Correctifs de la part 5 : Vendre (Analyse, Produits, Promotions, Concurrence)

05/12/2026 · part 5 de l'audit complet (`../5-analyse-produits.md`) · **18 faits, 0 pas fait, 2 à décider** (A1, A5). Deux
parties d'améliorations faites (A2, A3) restent aussi à décider. Tous les essais ont été faits au banc (TF Buddy simulé),
avec des données fictives. Rien n'a été écrit dans le vrai TF Buddy.

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 bloquant | fait | Un coût de recette que TF Buddy dit incomplet (`margin_status` COST_INCOMPLETE ou `cost_unknown`) devient « coût à compléter », comme Tarifs. Il sort du coût matière, du food cost, de la marge et de la couverture. Une tranche gardée sans ce statut est relue une fois. Le piège du coût 0 reste. | `consultant/src/analyse_produits.php`, `panel/src/dashboard_analyse.php`, `panel/public/dashboard/analyse.js` | `tests_analyse.php` (14 cas chiffrés), `shared/tests/developpement/run.php` ; `5-B1-analyse-cout-incomplet-avant/apres.png` : « connue sur 94 % du CA », 1 produit à corriger → « 61 % », 5 produits, 4 « coût à compléter » |
| B2 bloquant | fait | « + Relevé terrain » écrit avec le compte TF Buddy du magasin seul, et le bon. Le concurrent est relu dans la liste du magasin, ou créé. Plus jamais le compte consultant (BenchmarkApi). Une écriture sans réponse est « incertaine » et n'est pas rejouée. Tout est vérifié avant le premier envoi. | `consultant/src/benchmark.php`, `panel/src/concurrents_tfb.php` (`cnqPoster`, `cnqReleveTerrain`), `panel/public/dashboard/dashboard.js` (`ecrireTfb`), banc | `tests_concurrents.php` (14 cas) ; extrait HTTP ci-dessous |
| B3 majeur | fait | Ouverte depuis Développement, la fiche part du prix réel (prix encaissé, sinon prix HT du catalogue), jamais de 0. Le serveur refuse un prix sous la moitié du prix en caisse (plancher, voir A2). | `dashboard.js` (fiche), `panel/src/prix_produit.php` | `tests_prix_produit.php` ; `5-B3-fiche-plus-5-centimes-avant/apres.png` : « + » donnait 0,05 €, il donne maintenant 1,37 € (prix encaissé 1,32 €) ; extrait HTTP ci-dessous |
| B4 | fait | Échap ferme la fiche d'un produit et la Liste des prix, même quand le focus a quitté le module. Un document ouvert par-dessus garde son Échap. | `panel/public/dashboard/produits.js` | `tests_produits.php` ; `5-B4-echap-fiche-avant/apres.png` (au banc : « encore ouverte » vrai → faux, pour la fiche et la liste) |
| B5 | fait | Une plage décalée par › ne finit jamais après aujourd'hui, et › s'éteint sur une plage qui finit aujourd'hui. Un jour se dit au singulier : « comparé au jour d'avant ». | `panel/public/dashboard/analyse.js` | `tests_analyse.php` ; `5-B5-plage-suivante-avant/apres.png` : « du 5 déc. au 3 mars » → « du 5 déc. au 5 déc. », › éteint |
| B6 | fait | La taille d'un prix relevé garde ses décimales : 0,5 kg au lieu de 1 kg. | `panel/public/dashboard/concurrents.js` | `tests_concurrents.php` ; `5-B6-releve-taille-avant/apres.png` |
| B7 | fait | Un prix de 1 000 € ou plus se recorrige. Le champ est rempli sans séparateur de milliers. Le serveur relit aussi l'espace fine et l'insécable de « 1 234,50 ». | `concurrents.js`, `panel/src/concurrents_tfb.php` (`cnqNombre`) | `tests_concurrents.php` ; `5-B7-releve-prix-1000-avant/apres.png` : « Rien n'est changé » → « Prix corrigé dans TF Buddy » |
| B8 | fait | « il y a 0 jour » devient « aujourd'hui ». On lit aussi « hier » et « il y a N jours ». | `concurrents.js` | `tests_concurrents.php` ; `5-B8-prix-compares-avant/apres.png` |
| B9 | fait | Le pluriel suit le nombre affiché : « 1 promotion reconnue ». | `dashboard.js` (`pmResume`) | `tests_bundles.php` ; `5-B9-promotions-pluriel-avant/apres.png` |
| B10 | fait | La marge de base des bundles écarte les mêmes coûts que l'Analyse (`daMarge`) : un coût nul, un coût sous 5 % du prix HT, un coût égal ou supérieur au prix HT. | `panel/src/bundles.php` | `tests_bundles.php` (cas dédié ; le cappuccino fictif à 3,4 % sort, les attentes sont ajustées) |
| D1 | fait | L'en-tête de la dernière colonne de « Tous les produits » devient « Évolution ». Le détail (« face à …, au jour ») passe en `title`. Le tableau tient à 1440 px. | `analyse.js` | `tests_analyse.php` ; `5-D1-tous-les-produits-largeur-avant/apres.png` (largeur défilée 1114 → 1112 px pour 1112 visibles) |
| D2 | fait | La ligne de catégorie de Tarifs et le total de la fiche passent en graisse 400 (ce ne sont pas des accents du §4.3). Le total est sur `--total-line`. | `panel/public/dashboard/produits.css` | `tests_produits.php` ; `5-D2-tarifs-categorie-*`, `5-D2-tarifs-fiche-total-*` |
| D3 | fait | Les numéros des questions du produit, des étapes, de l'envoi et du suivi du Coach Vente sont dans des rectangles aux coins de 5 à 6 px, plus dans des ronds. | `analyse.css`, `bundles.css` | `tests_analyse.php`, `tests_bundles.php` ; `5-D3-questions-produit-*`, `5-D3-D4-coach-vente-*` |
| D4 | fait | La frise de l'Analyse utilise `--chip`, `--chart-prev`, `--accent` et `--table-head`. La légende bleue des bundles utilise `--chart-goal`. Le survol `#6f1622` (bundles.css:93) est la couleur de survol de l'action principale fixée au §3 ; il reste tel quel. | `analyse.css`, `bundles.css` | `tests_analyse.php`, `tests_bundles.php` ; `5-D4-frise-*`, `5-D3-D4-coach-vente-*` |
| D5 | fait | Le tiroir des concurrents n'a plus d'ombre : une bordure `--line` à gauche. | `concurrents.css` | `tests_concurrents.php` ; `5-D5-tiroir-bord-*` |
| A1 | à décider | — | — | voir plus bas |
| A2 | fait (en partie) | Le plancher : un prix écrit sous la moitié du prix en caisse est refusé (aperçu : 200 `ok:false`, `bloque: "bas"` ; écriture : 422). Cela vaut pour la fiche et pour Tarifs, qui ont le même écrivain. La moitié exacte passe. | `panel/src/prix_produit.php` (`PXP_PLANCHER`) | `tests_prix_produit.php` (6 cas) |
| A3 | fait (en partie) | Déclarer une perte : la quantité est bornée au stock lu. Au-delà, Enregistrer est éteint et l'écran dit « Au plus 3 : le stock lu. », comme le serveur. | `produits.js` | `tests_produits.php` ; `5-A3-perte-au-dela-du-stock-avant/apres.png` |
| A4 | fait | Un test par correctif (B1, B2, B3, B7, B10…). | `panel/bin/tests_*.php`, `shared/tests/developpement/run.php` | voir « Tests » |
| A5 | à décider | — | — | voir plus bas |

Corrigé en passant, avec B2 : le serveur lisait la promo et la taille du relevé terrain sans la virgule. « 2,90 » partait
à 2 €. Elles sont maintenant lues avec la virgule (`promo_price: 2.9` au banc).

## Extraits (serveur)

**B2, au banc.** Avant : `wr_benchmark_releve` appelait `BenchmarkApi::creerConcurrent`, `creerObservation` et
`creerItem`, qui passent par `PanelApi::sonde`, le compte consultant. Il n'y avait ni `X-TFB-Jeton` ni contrôle du
magasin, et la route manquait au banc. Après (`POST /api/cockpit/benchmarks/releve`) :

| Essai | Réponse |
|---|---|
| sans jeton | 403 `{"ok":false,"refus":true,"magasin":false,"error":"TF Buddy n'ouvre un relevé terrain qu'au compte du magasin : connectez-le (téléphone, PIN, code SMS)."}` ; rien n'est envoyé |
| jeton du magasin 4 pour le magasin 3 | 403 `"Le compte TF Buddy connecté est celui d'un autre magasin : connectez celui de ce magasin."` ; rien n'est envoyé |
| `concurrentId: 90` (concurrent d'un autre magasin) | 404 `"Ce concurrent n'est pas (ou plus) celui de ce magasin."` ; rien n'est envoyé |
| nouveau concurrent, jeton du magasin | 200 `{"ok":true,"concurrentId":91,"observation":891,"element":9091}` |
| même concurrent (nom en minuscules), un second prix | 200, même concurrent 91, même relevé du jour 891 |

Ce que le banc a reçu, uniquement avec le compte du magasin :

```
POST /shops/3/benchmarks/competitors {"name":"Boulangerie Test (fictive)","type":"bakery","city":"Jumet","is_active":true}
POST /shops/3/benchmarks/competitors/91/observations {"observed_at":"2026-12-05","notes":"Relevé terrain (dashboard magasin) [cockpit:terrain:2026-12-05]"}
POST /shops/3/benchmarks/competitors/91/observations/891/items {"name_raw":"Croissant","price":1.3,"is_promo":false,"unit_type":"piece","notes":"terrain"}
POST /shops/3/benchmarks/competitors/91/observations/891/items {"name_raw":"Baguette","price":1.1,"is_promo":false,"notes":"terrain"}
```

Pour créer un concurrent, le banc accepte maintenant `POST /shops/3/benchmarks/competitors`, avec le compte du magasin
seulement, comme le panel TF Buddy (`CompetitorController::ajaxInsert`, avec le compte connecté). Le dashboard envoie le
relevé par `ecrireTfb`, avec l'en-tête du jeton. L'écran dit « Relevé incertain » quand le serveur répond `incertain`.

**B3 et A2, au banc** : `POST /analyse/produits/prix` `{"shop":3,"pid":1610006,"prixHt":0.05}`, avec le jeton du magasin.

- Avant, l'aperçu répondait 200 `{"ok":true,…,"avant":1.7,"ecrit":0.05,"erreur":null,"bloque":null,"texte":"En caisse : 1,70 € → 0,05 € TTC…"}`.
  « Adapter » écrivait ensuite ce prix.
- Après, l'aperçu répond 200 `{"ok":false,…,"bloque":"bas","texte":"Moins de la moitié du prix en caisse : 0,05 € TTC demandé, 1,70 € TTC aujourd'hui. Une baisse aussi forte ne s'écrit pas d'ici : vérifiez le prix."}`.
- Après, l'écriture répond 422, avec la même erreur, et rien n'est envoyé.
- Le plancher est un garde-fou prudent. Une baisse plus forte reste possible dans TF Buddy.

## À décider

- **A1, le CA HT de TF Buddy (`sales_net`) dans l'Analyse.**
  - Pourquoi : le CA HT changerait d'un coup dans l'Analyse, dans Développement et dans la page Marketing du dashboard,
    qui lisent les mêmes tranches gardées. Le chiffre de TF Buddy est net des remises, donc les marges baisseraient.
    Choisir le CA HT de référence revient à Sam.
  - Proposition : garder `sales_net` à l'index 5 d'`apCondense` et le préférer dans `daMarge` quand il est là, avec la
    relecture unique des tranches, comme pour B1.
- **A5, un écart invraisemblable dans les Prix comparés.**
  - Pourquoi : le seuil (±50 %) est à choisir. La moyenne est calculée par TF Buddy, et l'écran montrerait alors une
    moyenne qui n'est plus celle du panel.
  - Proposition : au-delà du seuil, l'écart en gris avec « unité à vérifier », puis « écart moyen sans les écarts à
    vérifier : +X % » à côté de celui de TF Buddy.
- **A2, la partie « seconde confirmation qui dit la marge ».**
  - Pourquoi : le plancher refuse déjà un prix sous la moitié du prix en caisse. Une confirmation sous le coût de recette
    (une vente à perte voulue, comme un déstockage) est un choix d'écran.
  - Proposition : sous le coût de recette HT, l'aperçu dit « marge négative : −X € par pièce » et demande une case à
    cocher avant « Adapter ».
- **A3, la partie comptage au-delà de dix fois le stock attendu.**
  - Pourquoi : le comptage demande déjà de cocher « c'est le nombre compté ». Une seconde confirmation est un choix
    d'écran.
  - Proposition : au-delà de dix fois le stock attendu, la case dit « 99 999 999, soit plus de dix fois le stock
    attendu (3) ».

## À dire à TF Buddy

- `GET /shops/{s}/statistics/sales/product-category-groups` : le cockpit se fie maintenant à `margin_status`
  (COST_INCOMPLETE) et à `cost_unknown` pour écarter un coût de recette. Il faut garder ces champs sur chaque ligne.
- Benchmark, `analysis/my-products` : l'écart moyen (`avg_gap_percent`) compte des relevés à une autre unité (Pain gris
  800 g relevé au kilo : −90,3 %, ce qui fait passer la moyenne d'environ +28 % à +4,6 %). Il faudrait ramener le prix
  à l'unité (`unit_type`, `unit_size`) avant de comparer, ou écarter ces lignes.

## Textes à mettre à jour

- Aucun CLAUDE.md ni le design system. Le survol `#6f1622` gardé dans `bundles.css` est celui du §3.
- Une autre part est concernée : `panel/src/dashboard_marketing.php:155-164` (la marge de la page Marketing du
  dashboard) appelle `apTranches2` et `daMarge` sans le statut de B1. Un coût incomplet y compte encore dans la marge.
  Correction en une ligne : `apTranches2(…, true)`, puis `$prix[$id]['incomplet'] = true` pour les produits
  d'`apCoutsIncomplets`, comme `ep_dashboard_analyse_mois`.

## Tests

| Commande | Résultat |
|---|---|
| `php panel/bin/tests_analyse.php` | 57 ok, 0 KO |
| `php panel/bin/tests_prix_produit.php` | 47 réussis, 0 échec |
| `php panel/bin/tests_concurrents.php` | 100 ok, 0 KO |
| `php panel/bin/tests_bundles.php` | 39 vérifications, vert |
| `php panel/bin/tests_produits.php` | 165 ok, 0 KO |
| `php panel/bin/tests_recette_produit.php` | 17 ok, 0 KO |
| `php marketing/bin/tests_promos.php` | 127 ok, 0 KO |
| `php marketing/bin/tests_promos_reseau.php` | 37 ok, 0 KO |
| `php shared/tests/developpement/run.php` | 16 vérifications, 0 échec |
| `php consultant/bin/tests_benchmark.php` | 39 ok, 0 KO |
| `php consultant/bin/tests_benchmark_import.php` | 75 ok, 0 KO |
| `php shared/bin/tests_noms_globaux.php` | aucune en double |
| `php shared/bin/test_chargement.php` | tous les points d'entrée se chargent |
| `php -l` sur chaque PHP touché | aucune erreur |
| `node --check` sur `analyse.js`, `produits.js`, `dashboard.js`, `concurrents.js` | ok |
| `php pilotage-reseau/tests/hr/run.php` | 141 ok, 0 KO |

Les 108 `*/bin/tests_*.php` ont été lancés : 107 passent. `consultant/bin/tests_ia_assistant.php` échoue aussi sans ces
correctifs (essayé sur l'arbre d'origine) ; il ne relève pas de la part 5.
