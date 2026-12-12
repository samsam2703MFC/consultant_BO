# La modale produit du dashboard : 4e onglet « Fiche technique »

**Statut : validée le 12/12/2026 (« Ceci est à intégrer dans le dashboard franchisés ») et codée.** Côté serveur : `panel/src/fiche_technique_tfb.php`, `GET /dashboard/produits/fiche-technique`. Côté écran : `public/dashboard/dashboard.js`, `ficheTechnique`, avec les styles `#db-fiche .ft-*` dans `dashboard.css`. Tests : `panel/bin/tests_fiche_technique.php`.

Captures du code au banc (TF Buddy simulé, données FICTIVES, `capturer-code.cjs`) :
- `code-produit.png` : la fiche du produit ;
- `code-3-pieces.png` : les quantités pour 3 pièces ;
- `code-sous-recette.png` : la fiche d'une sous-recette ouverte dans l'onglet ;
- `code-produit-tel.png` et `code-sous-recette-tel.png` : les deux au téléphone.

Demande du 12/12/2026 : ajouter dans le dashboard franchisé un onglet « Fiche technique » qui reprend la fiche de
l'application cuisine (Kitchen, `/knowledge/products/{id}`).

## Ce que montre la maquette

Un 4e onglet dans la modale produit, après « Recette & marge ». Les données sont FICTIVES : FlipFlap - Thon, à Halle.

1. **La fiche du produit** (`a.png`, `a-tel.png`) :
   - en haut : la photo, puis six tuiles égales (conservation, poids, stockage, emplacement, étiquette, réchauffage) ;
   - dessous : les allergènes, en texte ;
   - « Quantités et mise en œuvre » : les préparations dans l'ordre du travail, chaque carte avec sa recette
     (quantités pour N pièces) et sa mise en œuvre (étapes, temps) ;
   - un lien « Fiche technique de la sous-recette » sur chaque carte de sous-recette ;
   - en pied : les compétences requises et l'emballage.
2. **La fiche de la sous-recette** (`a-sous.png`, `a-sous-tel.png`) : elle s'ouvre dans le même onglet, avec un
   retour au produit en haut. On y voit le rendement, la conservation, les allergènes et le lot de base.

Au téléphone, la modale devient une feuille plein écran, et les tuiles passent sur deux colonnes.

## Les données

Elles sont lues chez TF Buddy, en lecture seule : ce sont les mêmes que celles de l'application cuisine.

- Pour un produit : `GET /products/{id}/technical-sheet/raw`. Le cockpit la lit déjà dans `marketing/src/ticket_client.php` et dans `GET /formation/ref/fiches`.
- Pour une sous-recette : `GET /subrecipes/{id}/technical-sheet/raw`. Elle a la même forme : objet, recette, préparation, photos, compétences.
- Les quantités se recalculent pour N pièces, à partir du lot de base de chaque sous-recette, comme dans Kitchen.

## Régénérer

```
php -S 127.0.0.1:8099 -t .     # depuis la racine du dépôt
node panel/docs/maquettes/modale-fiche-technique/generer.js
node panel/docs/maquettes/modale-fiche-technique/capturer.js
```
