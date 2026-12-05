# Boutique en ligne › Produits — le grand tableau des produits du webshop

**Statut : maquette, version 2, en attente de validation** (05/12/2026). Sam : « comment je supprime des produits du
webshop ? regarde via les API TF Buddy, avec les produits obligatoires et compagnie ; fais-moi un mock-up à intégrer
dans le dashboard du franchisé », puis, devant la version 1 (catégories repliées, « retirés par vous ») : « est-ce
qu'on peut faire un grand tableau pour plus de facilité ? ne garder que les possibilités offertes par les API de TF
Buddy », et « vérifie le swagger test.tfbuddy.com/docs ». Rien n'est codé : l'onglet est dessiné par `capturer.cjs`
dans la vraie page.

| Avant | Après |
|---|---|
| `avant-1-boutique-deux-onglets.png` : Réglages · Paiements | `apres-1-grand-tableau.png` : un troisième onglet, **Produits**, un seul tableau |
| | `apres-2-retirer-du-webshop.png` : un clic sur « Webshop » demande confirmation et dit « les 4 magasins » |
| | `apres-3-ne-plus-vendre-ici.png` : un clic sur « En vente ici » : caisse et webshop de ce magasin |
| | `apres-4-pas-au-webshop.png` : le filtre « Pas au webshop », pour en ajouter |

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

**Relecture du swagger de test** (`test.tfbuddy.com/docs/` charge `./openapi.json`, 1 341 chemins, le même fichier que
lu plus tôt) : tous les chemins et tous les champs qui parlent de produit, de webshop, de vente par magasin, de
visibilité ou d'exclusion ont été repassés. Rien d'autre ne retire un produit du webshop. Une route de plus sert le
tableau : `GET /products/sale-availability` (les comptes), `GET /products/{id}/sale-availability` (chaque magasin et
son `sale_enabled`) et `PATCH /products/{id}/sale-availability` (la liste des magasins qui vendent le produit, en un
appel ; les autres sont coupés). Elles répondent 401 en production par le proxy, comme les routes qui existent (une
route inconnue rend 404). Vus aussi, sans rapport avec le retrait d'un produit : `product-menu-availability` (les jours
des menus), `combined-product-settings` (prix L/XL/XXL), `offices/{o}/assortment` (le catalogue d'un bureau),
`webshop-pickup-cutoffs` (l'heure limite de retrait d'un produit), `admin/webshop-configuration` (l'adresse du webshop).

**Ce que l'API n'a pas** : retirer un produit du webshop d'un seul magasin en le gardant en caisse. Aucune des deux
spécifications n'a de champ « webshop » sur le produit du magasin. La version 2 ne le dessine donc plus.

## Les produits obligatoires

TF Buddy connaît l'obligation par `is_mandatory_assortment`, rendu avec le modèle de la semaine
(`GET /panel/shops/{s}/production/weekly-template`, compte du magasin seul) : « produit à préparer obligatoirement »,
au moins 1 pièce chaque jour. Le dashboard le lit déjà (Production › Modèle de la semaine). C'est une obligation de
**production** ; rien dans l'API ne la relie au webshop, et rien n'empêche aujourd'hui de couper `webshop_active`
sur un produit obligatoire.

## Ce que la maquette propose (version 2)

- Un onglet **Produits** dans Marketing › Boutique en ligne : **un seul tableau**, une ligne par produit en vente dans
  le magasin (488 à Gosselies), trié par catégorie, avec la recherche et quatre filtres.
- Colonnes lues : produit, catégorie, prix TTC, gamme en cours, obligatoire.
- Colonnes à interrupteur, celles de l'API et aucune autre, rangées par portée :
  - **Les 4 magasins** : Webshop (`webshop_active`), Retrait (`click_and_collect`), Bureau (`office_delivery`) ;
  - **Gosselies** : En vente ici (`sale_enabled`, caisse et webshop ensemble).
- Chaque clic demande une confirmation sur la ligne, qui dit la portée (« les 4 magasins », ou « caisse et webshop de
  ce magasin »). Pas de badge, pas de pastille.
- « Obligatoire » est une information (`is_mandatory_assortment`) : l'API ne bloque rien, le tableau non plus.

## Vrai et exemple dans les captures

Vrais (lus dans TF Buddy le 05/12/2026) : les 488 produits, leurs catégories, prix, gammes, et l'état des trois
interrupteurs du réseau. « En vente ici » est allumé partout parce que la liste lue ne rend que les produits en vente.
**Exemple** : les quatre « oui » de la colonne Obligatoire (la vraie liste ne se lit qu'avec le compte TF Buddy du
magasin, pas depuis une session cloud).

## À décider avant de coder

1. **Qui écrit les trois colonnes « Les 4 magasins »** depuis le dashboard d'un franchisé ? Un clic y change le webshop
   des quatre magasins. Recommandé : le magasin les lit, le siège seul les écrit ; le magasin n'écrit que « En vente
   ici ». La spécification ne demande qu'un jeton d'accès pour ces routes : ce que TF Buddy accepte du compte d'un
   magasin en production n'a pas été essayé (aucune écriture pendant la maquette).
2. **« En vente ici » au magasin** : le 03/12/2026 il avait été gardé au réseau (Produits › En caisse, lecture seule).
   La maquette le rouvre au magasin ; à confirmer.
3. **Un produit obligatoire** : le laisser couper (comme l'API), ou le refuser à l'écran ?
4. **L'emplacement** : Boutique en ligne › Produits (maquette), ou un onglet « Webshop » de Vendre › Produits.

## Refaire les captures

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/webshop-produits/capturer.cjs
