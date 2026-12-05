# Boutique en ligne › Produits — le grand tableau des produits du webshop

**Statut : version 4 validée et codée** (05/12/2026 ; Sam : « parfait, code it, push it online, mais avant fais tous les
tests pour être sûr que si un magasin retire son produit tous les magasins ne retirent pas leurs produits » ; la
section « Code » en bas). L'histoire de la maquette : Sam : « comment je supprime des produits du
webshop ? regarde via les API TF Buddy, avec les produits obligatoires et compagnie ; fais-moi un mock-up à intégrer
dans le dashboard du franchisé ». Devant la version 1 (catégories repliées, « retirés par vous ») : « est-ce qu'on
peut faire un grand tableau pour plus de facilité ? ne garder que les possibilités offertes par les API de TF Buddy »,
et « vérifie le swagger test.tfbuddy.com/docs ». Devant la version 2 (des interrupteurs sur les réglages du réseau) :
« tu ne peux pas donner accès au setup du réseau à un magasin », puis « si c'est obligatoire alors le toggle est
grisé », puis « retravaille le tableau avec les catégories / produits » (version 4). Dans les captures `apres-*`, l'onglet est
dessiné par `capturer.cjs` dans la vraie page ; les captures `code-*` sont celles de l'onglet codé.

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

## À décider avant de coder (état du 05/12/2026 : le 1 et le 3 sont tranchés par la validation, le 2 reste ouvert)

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

## Code (05/12/2026)

`panel/src/boutique_produits.php`, l'onglet `produits` de `panel/public/dashboard/boutique.js` (+ `.css`), routes
`GET /dashboard/boutique/produits` et `POST /dashboard/boutique/produits/vente`. Pas au téléphone.

**La question de Sam : un magasin qui retire un produit ne le retire-t-il qu'à lui ?** Le risque est réel, et il est dans
le contrat de TF Buddy : la route du magasin (`PATCH /shops/{s}/products/{id}`) « peut mettre à jour tous les magasins »
— un `max_portion_price` non nul dans le corps l'envoie à chaque magasin, sans regarder le magasin de l'adresse — et la
route `PATCH /products/{id}/sale-availability` coupe tout magasin qui n'est pas dans sa liste. Ce que fait le code :

1. **Une route, un corps, bâtis au serveur** : `/shops/{magasin de la session}/products/{id}` et `{"sale_enabled": 0|1}`,
   rien d'autre. Ce que le navigateur envoie en plus n'y entre pas ; la seconde route n'est jamais appelée.
2. **Le compte TF Buddy du magasin seul, et le bon** : un jeton d'un autre magasin est refusé avant tout appel.
3. **Les quatre magasins lus avant, relus après** (`GET /products/{id}/sale-availability`). Avant illisible : rien ne
   part. Après : si un autre magasin a changé, le cockpit le remet comme il était, l'écran le dit (« prévenez le
   réseau ») et le journal porte « ALERTE ».
4. **Un produit obligatoire ne se retire pas** (l'interrupteur est grisé, et le serveur refuse) ; la liste des
   obligatoires illisible : rien ne se retire.
5. **Le magasin ne rouvre que ce qu'il a retiré d'ici** (table `panel_vente_coupee`) : il n'ouvre pas ce que le réseau
   lui a fermé.
6. Sans réponse de TF Buddy : « issue incertaine, relisez », jamais renvoyé.

**Ajouts à la maquette**, nécessaires au geste : le filtre « Retirés par vous N » (il n'apparaît que s'il y en a) et la
ligne grisée « retiré par vous le JJ/MM » — la liste de TF Buddy ne rend que les produits en vente, il faut bien un
endroit pour remettre le sien ; et la phrase après chaque geste (« Les 3 autres magasins n'ont pas changé (relu dans TF
Buddy) »).

**Ce qui a été vérifié**

| Quoi | Comment | Résultat |
|---|---|---|
| Le contrat | la spécification de test de TF Buddy, les deux routes | le piège `max_portion_price` et la route « tous les magasins » sont connus et fermés |
| La vente est bien tenue par magasin, en production | lecture seule des quatre listes le 05/12/2026 | 498, 488, 467 et 481 produits ; 466 vendus partout ; chaque magasin a déjà les siens en moins |
| La forme de l'état par magasin, en production | lecture seule depuis le serveur (`tools/essai_vente_magasin.php`, mode `essai`) | une ligne par magasin, `sale_enabled` |
| Le serveur du cockpit | `php panel/bin/tests_boutique_produits.php` : un TF Buddy simulé qui tient l'état des quatre magasins, le bon et le fautif | 75 vérifications |
| Les gestes dans la page | `node panel/docs/maquettes/webshop-produits/capturer-code.cjs`, au banc | 17 vérifications : un seul envoi, un seul PATCH, le magasin 3 seul |
| L'écriture réelle, en production | l'essai `ECRIRE` du 05/12/2026 (ci-dessous) | Gosselies seul coupé, les trois autres inchangés ; tout remis |
| Le reste du dashboard | les 63 suites `panel/bin/tests_*.php`, `tests_noms_globaux`, `test_chargement` | aucune en échec |

**L'essai réel** (05/12/2026, avec l'accord de Sam : « essai réel puis en ligne ») :
`.github/workflows/essai-vente-magasin.yml`, mode `ECRIRE`, depuis le serveur du cockpit, compte du réseau. « Cassonade -
Portion » (n° 6700159), en vente dans les quatre magasins, coupé à Gosselies puis remis. Pendant : Gosselies à
`sale_enabled 0` et sorti de sa liste, son prix, son maximum et son stock inchangés ; Corbais, Halle et Sombreffe à
`sale_enabled 1`, dans leur liste, prix, maximum et stock inchangés (« ISOLATION : OK »). Après : les quatre magasins
comme avant (« RETOUR : OK »). Deux `PATCH`, deux réponses 204.

**Pas encore vu en production** : la même écriture faite avec le compte TF Buddy d'un magasin (l'essai a pris le compte
du réseau ; seul un magasin connecté a ce jeton). Si TF Buddy la refuse à un magasin, rien ne change nulle part et
l'écran le dit ; le premier retrait d'un franchisé le montrera.

| Capture | |
|---|---|
| `code-1-tableau.png` | l'onglet, catégorie › produits ; les obligatoires grisés |
| `code-2-confirmation.png` | la confirmation sur la ligne |
| `code-3-retire.png` | retiré : la phrase, le filtre « Retirés par vous 1 » |
| `code-4-retires-par-vous.png` | la ligne grisée, à remettre en vente |
| `code-5-remis-en-vente.png` | remis en vente |
| `code-6-tout-replie.png`, `code-7-recherche.png` | « Tout replier », la recherche |

Au banc (`clients-panel/banc/boutique_sim.php`), les produits sont ceux du banc ; leurs réglages du webshop et l'état des
autres magasins sont fictifs. `GET /banc/vente-raz` remet tout en vente, `GET /banc/vente-etat` rend l'état.
