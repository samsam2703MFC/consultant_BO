# Boutique en ligne › Produits — le grand tableau des produits du webshop

**Statut : maquette, version 4, en attente de validation** (05/12/2026). Sam : « comment je supprime des produits du
webshop ? regarde via les API TF Buddy, avec les produits obligatoires et compagnie ; fais-moi un mock-up à intégrer
dans le dashboard du franchisé ». Devant la version 1 (catégories repliées, « retirés par vous ») : « est-ce qu'on
peut faire un grand tableau pour plus de facilité ? ne garder que les possibilités offertes par les API de TF Buddy »,
et « vérifie le swagger test.tfbuddy.com/docs ». Devant la version 2 (des interrupteurs sur les réglages du réseau) :
« tu ne peux pas donner accès au setup du réseau à un magasin », puis « si c'est obligatoire alors le toggle est
grisé », puis « retravaille le tableau avec les catégories / produits » (version 4). Rien n'est codé : l'onglet est
dessiné par `capturer.cjs` dans la vraie page.

| Avant | Après |
|---|---|
| `avant-1-boutique-deux-onglets.png` : Réglages · Paiements | `apres-1-grand-tableau.png` : un troisième onglet, **Produits**, un seul tableau, catégorie › produits |
| | `apres-2-ne-plus-vendre-ici.png` : un clic sur « En vente ici » demande confirmation : caisse et webshop de ce magasin |
| | `apres-3-tout-replie.png` : « Tout replier », une ligne par catégorie et ses comptes |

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
spécifications n'a de champ « webshop » sur le produit du magasin. Il n'est donc plus dessiné depuis la version 2.

## Les produits obligatoires

TF Buddy connaît l'obligation par `is_mandatory_assortment`, rendu avec le modèle de la semaine
(`GET /panel/shops/{s}/production/weekly-template`, compte du magasin seul) : « produit à préparer obligatoirement »,
au moins 1 pièce chaque jour. Le dashboard le lit déjà (Production › Modèle de la semaine). C'est une obligation de
**production** ; rien dans l'API ne la relie au webshop, et rien n'empêche aujourd'hui de couper `webshop_active`
sur un produit obligatoire.

## Ce que la maquette propose (version 4)

- Un onglet **Produits** dans Marketing › Boutique en ligne : **un seul tableau**, rangé **catégorie › produits**
  (488 produits en vente à Gosselies), avec la recherche (produit ou catégorie) et quatre filtres.
- **La ligne d'une catégorie** se replie d'un clic (« Tout replier » / « Tout déplier » pour toutes) et porte ses
  comptes, colonne par colonne : « 5 » quand tous ses produits y sont, « 3 sur 4 » sinon, un tiret pour aucun. Elle n'a
  pas d'interrupteur : la vente se règle produit par produit.
- **Réglé par le réseau, les 4 magasins — en lecture** : gamme en cours, obligatoire (`is_mandatory_assortment`),
  Webshop (`webshop_active`), Retrait (`click_and_collect`), Bureau (`office_delivery`). « oui » ou un tiret, pas
  d'interrupteur : un magasin n'écrit pas les réglages du réseau (Sam, 05/12/2026).
- **Votre magasin — un interrupteur** : En vente ici (`sale_enabled`, `PATCH /shops/{s}/products/{id}`), le seul
  réglage que l'API tient par magasin. Il coupe la caisse et le webshop ensemble ; la confirmation, sur la ligne, le dit.
- **Un produit obligatoire reste en vente** : son interrupteur est allumé et grisé, sans geste (Sam, 05/12/2026).
  L'API de TF Buddy ne le refuse pas : c'est l'écran, et le serveur du cockpit avant tout envoi, qui le tiennent.
- Pour retirer un produit du seul webshop (les 4 magasins) : « demande au réseau », le lien du pied vers Se former et
  aide › Assistance › Demandes au réseau, qui existe déjà.
- Pas de badge, pas de pastille.

## Vrai et exemple dans les captures

Vrais (lus dans TF Buddy le 05/12/2026) : les 488 produits, leurs catégories, prix, gammes, et les trois colonnes
Webshop, Retrait, Bureau. « En vente ici » est allumé partout parce que la liste lue ne rend que les produits en vente.
**Exemple** : les « oui » de la colonne Obligatoire (la vraie liste ne se lit qu'avec le compte TF Buddy du magasin,
pas depuis une session cloud).

## À décider avant de coder

1. **« En vente ici » au magasin** : le 03/12/2026 il avait été gardé au réseau (Produits › En caisse, en lecture :
   « la vente s'ouvre magasin par magasin au réseau »). C'est le seul geste que la maquette laisse au magasin ; s'il
   reste au réseau lui aussi, l'onglet est une lecture pure. Ce que TF Buddy accepte du compte d'un magasin sur cette
   route en production n'a pas été essayé (aucune écriture pendant la maquette).
2. **Le côté siège** : les trois réglages du réseau (webshop, retrait, bureau) s'écrivent aujourd'hui dans le panel
   TF Buddy. Un écran au cockpit du siège est une autre maquette, si elle est voulue.
3. **L'emplacement** : Boutique en ligne › Produits (maquette), ou un onglet « Webshop » de Vendre › Produits.

## Refaire les captures

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/webshop-produits/capturer.cjs
