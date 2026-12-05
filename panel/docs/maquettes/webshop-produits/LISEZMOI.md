# Boutique en ligne › Produits — retirer un produit de mon webshop

**Statut : maquette, en attente de validation** (05/12/2026 ; Sam : « comment je supprime des produits du webshop ?
regarde via les API TF Buddy, avec les produits obligatoires et compagnie ; fais-moi un mock-up à intégrer dans le
dashboard du franchisé »). Rien n'est codé : l'onglet est dessiné par `capturer.cjs` dans la vraie page.

| Avant | Après |
|---|---|
| `avant-1-boutique-deux-onglets.png` : Réglages · Paiements | `apres-1-onglet-produits.png` : un troisième onglet, **Produits** |
| | `apres-2-retirer-confirmer.png` : un clic sur l'interrupteur demande confirmation, sur la ligne |
| | `apres-3-retire.png` : retiré, c'est dit, la ligne est grise |
| | `apres-4-retires-par-vous.png` : le filtre « Retirés par vous », pour les remettre |

`planche.png` : avant et après côte à côte.

## Ce que l'API de TF Buddy permet aujourd'hui

Lu le 05/12/2026 dans `atelierby.tfbuddy.com/api/documentation/api.php`, `test.tfbuddy.com/docs/openapi.json` et le
dépôt du panel (ThaiZu/tfb-panel), et par des lectures seules de `/shops/3/products/available`.

Le webshop d'un magasin montre ce que rend `GET /shops/{s}/products/available?include=webshop` avec
`webshop_active = 1`. À Gosselies : 488 produits en vente, 261 au webshop. Un produit en sort de quatre façons :

| Levier | Route | Portée | Qui |
|---|---|---|---|
| `webshop_active = 0` | `PATCH /products/{id}` | **les quatre magasins** | le réseau (compte admin) |
| `click_and_collect`, `office_delivery` | `PATCH /products/{id}` | les quatre magasins, un canal | le réseau |
| `sale_enabled = 0` | `PATCH /shops/{s}/products/{id}` | un magasin, **caisse et webshop ensemble** | le réseau (contrôle `SHOP_SALE_ENABLED`) |
| la période de vente | `PATCH /product-availability-periods/{id}` (`webshop_active`, dates), `PATCH /products/{id}/availability-periods` | les quatre magasins, toute la gamme | le réseau |

`sale_enabled` n'est décrit que dans la spécification de test ; la route existe en production, sans contrat.

**Il manque le levier de la maquette** : retirer un produit du webshop d'un seul magasin en le gardant en caisse.
Aucune des deux spécifications n'a de champ « webshop » sur le produit du magasin, et le panel TF Buddy ne donne au
magasin ni cet interrupteur ni celui de la vente.

## Les produits obligatoires

TF Buddy connaît l'obligation par `is_mandatory_assortment`, rendu avec le modèle de la semaine
(`GET /panel/shops/{s}/production/weekly-template`, compte du magasin seul) : « produit à préparer obligatoirement »,
au moins 1 pièce chaque jour. Le dashboard le lit déjà (Production › Modèle de la semaine). C'est une obligation de
**production** ; rien dans l'API ne la relie au webshop, et rien n'empêche aujourd'hui de couper `webshop_active`
sur un produit obligatoire.

## Ce que la maquette propose

- Un onglet **Produits** dans Marketing › Boutique en ligne : les produits du webshop du magasin par catégorie
  (repliées, avec leur compte), le prix, les canaux (retrait, livraison au bureau), la gamme de saison, et un
  interrupteur par produit.
- Un produit **obligatoire** garde son interrupteur allumé et figé, le mot « obligatoire » en gris ; pas de badge.
- Retirer demande une confirmation sur la ligne ; le produit reste en caisse et dans les autres magasins.
- « Retirés par vous » pour les remettre. Le réseau garde le choix des produits proposés au webshop.

## Vrai et exemple dans les captures

Vrais (lus dans TF Buddy le 05/12/2026) : les catégories, les produits, les prix, les canaux, les gammes, 261 au webshop.
**Exemples** : les quatre produits marqués « obligatoire » (la vraie liste ne se lit qu'avec le compte TF Buddy du
magasin, pas depuis une session cloud) et les produits « retirés » avec leur date (le retrait par magasin n'existe pas).

## À décider avant de coder

1. **Demander le champ à TF Buddy** : un interrupteur webshop par produit et par magasin (par exemple
   `webshop_enabled` dans `PATCH /shops/{s}/products/{id}`), respecté par `products/available` et par la création
   d'une commande du webshop. Sans lui, l'écran ne peut qu'être en lecture.
2. **Un produit obligatoire ne se retire pas du webshop** : c'est l'hypothèse de la maquette. Le refus doit être chez
   TF Buddy (422), pas seulement à l'écran.
3. **Une gamme de saison en cours** (Noël & Nouvel An…) : le magasin peut-il en retirer un produit ?
4. **L'emplacement** : Boutique en ligne › Produits (maquette), ou un onglet « Webshop » de Vendre › Produits.

## Refaire les captures

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/webshop-produits/capturer.cjs
