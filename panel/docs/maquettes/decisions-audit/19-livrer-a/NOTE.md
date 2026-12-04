# 19 · Bon de commande : « Livrer à » le magasin, pas l'adresse de facturation

**Fait le 04/12/2026 : le lieu du magasin dans « Livrer à »** (`panel/src/doc_magasin.php:113-119` ; `panel/src/achats.php:1403-1413`).
Capture : `code.png`.

**Question** : le « Livrer à » imprime l'adresse de facturation du magasin (`billing_address`, via `dmMagasinDe`). Ce n'est pas
la demande d'achat qui l'imprime, mais le **bon de commande** au fournisseur (`achDocCommande`, `achats.php:1398`) ; la demande
n'a pas de « Livrer à ».

**Vraies données** : `/orders/{id}` ne porte aucune adresse. `/shops` (GET, champs seuls) porte `street`, `street_num`, `zip`,
`city`, `billing_address` et `billing_name`. Aux magasins 2, 4 et 5, l'adresse de facturation n'est pas la rue du magasin (au
4, même le code postal diffère) ; au magasin 3, c'est la même.

**Panel TF Buddy** : sa fiche du magasin n'a que la rue, le numéro, le code postal et la ville (`ShopModel`). Son bon de
commande est le PDF de TF Buddy (`/orders/{id}/document`), servi tel quel.

**Options** : garder ; ou « Livrer à » = le lieu du magasin, et l'adresse de facturation dans l'encadré Facturation.
**Recommandation : le lieu du magasin.** Le fournisseur livre à la rue du magasin, et facture à l'autre adresse.
**Code** :
- `dmMagasinDe` ajoute `lieu` (rue et numéro) et `lieuCp` (CP et ville), seulement quand l'adresse retenue (celle de
  facturation) en diffère. Ce sont des champs de la liste blanche, rien d'autre.
- `achDocCommande` met le lieu dans « Livrer à » et ajoute « Adresse » à l'encadré Facturation. Sans lieu distinct, rien ne change.
- Tests : `tests_documents.php:62-63, 79-80, 92-100` (71 ok). Le test « une commune » du bon devient « une commune par bloc ».
**Incertain** : le PDF que TF Buddy compose lui-même pour un bon n'a pas été lu. Les autres pièces (facture, inventaire) gardent
l'adresse de facturation comme adresse du magasin émetteur.
