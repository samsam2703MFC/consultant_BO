# Part 5, Produits et production : les points « Différent » et « Confort »

Compte rendu du 04/12/2026. Il couvre la section « À corriger » de `5-produits-production.md`, sauf les trois points
bloquants, déjà corrigés : la liste des prix originale, le prix entier des portions, et les écritures du prix et du
rapprochement.

Les captures sont faites au banc (127.0.0.1:8435, `deviceScaleFactor: 1`). Les lectures sur les vraies données sont
des GET seulement.

| Point | Titre | État | Où / pourquoi | Captures |
|---|---|---|---|---|
| D1 | Prix et rapprochement sans repli | — | Bloquant 3, déjà corrigé, hors de cette part. | — |
| D2 | Synthèse des pertes : les chiffres de TF Buddy | **fait** | `produits_tfb.php:440, 463` (`pctRecette`), `:995-1016` (`pdtDocPertes`) : « Chiffre d'affaires net », « Ventes perdues / CA », « Coût de production / CA », et une colonne « Coût / CA » par catégorie. | `5-pertes-synthese-avant/apres.png` |
| D3 | Détail des pertes : top 5 | **fait** | `produits_tfb.php:445-464` (top 5 par pièces, dans l'ordre de TF Buddy), `:1011-1012`. La note renvoie à l'original pour les incidents. | `5-pertes-detail-avant/apres.png` |
| D3 bis | Détail des pertes : raisons, employés, heures, incidents | **à décider** | Le JSON ne donne que la raison principale de chaque produit, d'où 1002 / 36 / 13 au lieu de 1008 / 38 / 14. Deux options : ouvrir l'original par défaut, ou recomposer depuis les mouvements de pertes (compte du magasin seul, non vérifiable). | — |
| D4 | Liste des prix : produits manquants | **fait** (la mention) | `produits_tfb.php:72, 944` : « Seulement les produits en vente le … ». Aucune route ne donne la sélection du PDF de TF Buddy. | `5-tarifs-liste-bas-avant/apres.png` |
| D5 | Fiche : allergènes en codes bruts | **fait** | `produits_tfb.php:109` (`PDT_ALLERGENES`), `:251` (`pdtAllergene`), `:309`. | `5-fiche-allergenes-avant/apres.png` |
| D6 | Fenêtre de la liste des prix : entreprises d'abord | **fait** | `produits.js:423` (ordre des choix), `:550` (`public: 'b2b'`). | `5-tarifs-fenetre-avant/apres.png` |
| D7 | Liste des prix : en-tête et validité | **fait en partie** | La mention de validité est ajoutée (`produits_tfb.php:72, 944`). Le nom du magasin et le code postal répété dépendent de `doc_magasin.php`, qui est tenu par un autre correcteur. | `5-tarifs-liste-bas-avant/apres.png` |
| C1 | Planogramme (CSV) dans la visionneuse | **à décider** | La correction se fait dans `doc.js:93`, hors de ma liste : télécharger `type=planogramme`, ou tout `text/csv`, directement. | — |
| C2 | Marge des produits divisibles | **fait** | `produits_tfb.php:165` reprend `calcMarge` du panel. Un produit à coût quasi nul (sous 0,005 €) reste caché. | `5-tarifs-marge-poids-avant/apres.png` |
| C3 | Période : seulement les produits avec un prix | **fait** | `produits_tfb.php:975, 984`. Au banc, la période 19 passe de 16 lignes à 12. | `5-periode-avant/apres.png` |
| C4 | Pertes : s'ouvre sur « Ce mois » | **à décider** | Le code ouvre « Ce mois » volontairement, et le mois précédent le 1er (`produits.js:373`). Le panel ouvre « Aujourd'hui ». | — |
| C5 | Original du PDF de plusieurs périodes | **à décider** | La correction dit « si on le veut » : c'est un choix de produit. Elle demande aussi une lecture en POST vers TF Buddy. | — |

## Vérifié sur les vraies données (GET, magasin 3, novembre 2026)

- **Coût / CA** : la synthèse composée donne la même valeur que le PDF général de TF Buddy pour les 19 catégories et
  pour le total (CA net 59 973,69 €, coût 1 015,88 €, 1,69 %).
- **Top 5** : le même que TF Buddy (Sandwich 146, Couque au Beurre 84, Pistolet à l'Ancienne 48, Tortillon 43, Huit
  41). Au banc, la cinquième ligne diffère (Croissant au lieu de Huit), parce que le simulateur n'a pas de liste à plat
  et prend le repli par catégories.
- **Marges des divisibles**, selon la formule du panel : 62 %, 59 % et 42 %.

## Non vérifié

- **Le cockpit en ligne** : le GET a été refusé, et je ne l'ai pas retenté.
- **Le texte de la mention de validité** :
  - le FR vient d'un original déjà relevé ;
  - le NL et l'EN sont ma traduction, car le proxy répond 401 sur la liste originale.
- **Les écritures en ligne** : aucune n'a été faite.

## Banc et tests

- **Simulateur** (`banc/produits_sim.php`) :
  - les allergènes sont des codes, comme sur les vraies données ;
  - un produit divisible sans coût reçoit un coût fictif.
- **Tests** :
  - `tests_produits` : nouvelle section, 160 ok, 0 KO ;
  - `tests_prix_produit` 40 / 0, `tests_production` 159 / 0, `tests_recette_produit` 17 / 0, `tests_documents` 56 / 0 ;
  - `tests_noms_globaux` et `test_chargement` passent, et `node --check produits.js` aussi.
