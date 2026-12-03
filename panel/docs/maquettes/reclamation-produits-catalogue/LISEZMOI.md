# Réclamation : les produits reliés par le catalogue du fournisseur (03/12/2026)

Le 03/12/2026, une réclamation de Corbais sur les Cinnamon rolls (SLFood, SKU 2580156, matière 763) n'a pas pu partir du
formulaire : le produit n'y était pas. `rcRefsMagasin` (`panel/src/reclamations_magasin.php`) ne liste que les matières
« connectées » au fournisseur (`/material-suppliers/{f}/connected-materials`). Les matières reliées seulement par le
catalogue du fournisseur (`/material-suppliers/{f}/catalog-mappings`) n'y sont pas, alors que le panel accepte une
réclamation sur elles : la réclamation n° 62 (CMP-2-4062EA93D18B702C) a été acceptée avec la matière 763 et le SKU 2580156.

Il en manque au moins 67 parmi les matières des produits vendus ces 30 derniers jours (relevé de
`/verification/recettes/matieres?shop=2`, 03/12/2026) : les tartes 28 Ø, Brownies, Brookie, Cougnou Nature, les sauces en
poche de Berdiff, les Melocake de la centrale, les crèmes glacées Rawette, les chocolats CDT…

| Planche | Avant | Après (validé le 03/12/2026) |
|---|---|---|
| `planche.png` (`avant.png`, `apres.png`) | « cinna » : « Aucun produit ne contient « cinna » » | « cinna » : Cinnamon rolls · SLFood · SKU 2580156 · pcs |

## La correction (faite le 03/12/2026, test : `php panel/bin/tests_reclamation_refs.php`)

Côté serveur seulement, dans `rcRefsMagasin` : pour chaque fournisseur, lire aussi `catalog-mappings` et ajouter les
matières qui n'y sont pas déjà, avec le SKU du catalogue (`catalog_product_sku`), le nom de la matière du magasin
(`/shops/{id}/materials`, sinon le nom du catalogue) et son unité. Rien ne change à l'écran, sinon que ces produits se
trouvent : par leur nom, par leur SKU et au scan de l'étiquette (le scan cherche aussi par SKU). Le même référentiel sert
le formulaire du contrôle au cockpit et la modale des invendus : ils en profitent aussi.

## Refaire les captures

```bash
node panel/docs/maquettes/reclamation-produits-catalogue/generer.js
```

Le vrai dashboard sur la fausse API des vidéos (`panel/tools/videos/mock.js`, magasin de démo), téléphone 390 × 844.
