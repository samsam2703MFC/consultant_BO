# Maquette « Relier les promotions de TF Buddy à une campagne » (16/12/2026)

Sam : « relier les promotions dans les commandes marketing (rajouter dans le module (api tfbuddy promotions)) », puis
« Relier les existantes » : on relie des promotions qui existent déjà dans TF Buddy, on n'en crée pas d'ici.
Validée et codée le 16/12/2026 (« Coder la maquette », avec les trois choix proposés : voir « Codé » en bas).

| Fichier | Ce qu'il montre |
|---|---|
| `1-avant.png` | Le vrai constructeur, étape « Produits & offre › Offre » de la campagne n° 26 « Galette des rois » (01/01–15/01/2027, 5 boutiques, offre : Galette Frangipane). |
| `2-apres.png` | La même étape avec la partie proposée, « 4 · Promotions de TF Buddy », sous les produits. |
| `planche.png` | Les deux, côte à côte. |
| `generer.cjs` | Les captures : l'application lancée en local (Vite), servie par les réponses relevées en ligne le 16/12/2026. Les relevés (`DONNEES=`) ne sont pas dans le dépôt, qui est public. |

## Avant cette maquette : la lecture réparée (en ligne le 16/12/2026)

En ligne, le Marketing ne lisait aucune promotion de TF Buddy : il attend son propre accès (`MAR_ERP_API_BASE`), qui
n'est pas réglé sur le serveur. Il passe désormais par le compte TF Buddy de Social, comme les médias et les
catalogues ([samsam2703MFC/consultant_BO#725](https://github.com/samsam2703MFC/consultant_BO/pull/725)).
Relevé après la livraison : 176 promotions, dont 25 « X achetés = Y », 66 de quantité, 1 remise programmée, 84 bons
et 0 bundle. La lecture prend **28 secondes**, parce que chaque promotion est relue une par une chez TF Buddy.

## Proposé

1. **L'écran.** Dans l'étape Offre, sous les produits, la partie « 4 · Promotions de TF Buddy » liste les promotions
   actives qui portent sur un produit de l'offre. Pour la galette, deux promotions :
   - **n° 114 « Galette Frangipane »** : 1 pour un prix fixe, avec un bon, sans dates. Elle est cochée, et l'écran dit
     en couleur qu'elle ne vaut pas à Gembloux.
   - **n° 85 « Pré Commande Galette des Rois »** : −5 €. Elle finit le 20/12/2026, avant la campagne : elle est grisée et
     l'écran dit pourquoi.

   Une recherche relie une autre promotion, par exemple « Cougnou 4+1 », qui porte sur une catégorie et non sur un
   produit. Le résumé de l'offre et le résumé de droite comptent les promotions reliées. Comme partout dans le
   Marketing, il n'y a ni badge ni pastille : l'état se dit par la couleur du texte.
2. **Ce qui est gardé.** Une table du module, `mar_campaign_erp_promotion` (migration 066, rejouable) : la campagne, la
   famille, le numéro TF Buddy et une copie du nom. Relier n'écrit rien dans TF Buddy, et délier ne supprime rien. Le
   brouillon (`GET/PUT …/campaigns/{id}/draft`) et la fiche de campagne portent `erp_promotions` (champ ajouté, rien
   de retiré). Une promotion inconnue de TF Buddy au moment de relier est refusée en 422, comme pour les catalogues.
3. **Une lecture plus courte.** Proposé ici : garder les promotions 15 minutes. **Pas retenu au codage** : le Marketing
   lit TF Buddy en direct, sans rien garder (préférence de Sam, « pas de cache, seulement du direct API »). Les
   détails des promotions sont lus en parallèle, par paquets de 20, au lieu d'un par un.
4. **Après la campagne.** Le suivi de la campagne montre ses promotions. Le Social les passe au cadre de Trooper avec
   le message de la campagne (voie 4) : Trooper et le community manager des magasins citent la promotion et ses
   conditions (« avec un bon », les boutiques où elle vaut), sans rien inventer.

## À décider

1. La place : une partie de l'étape Offre (proposé) ou un onglet à côté de « Bons » ?
2. Une promotion qui ne vaut pas dans toutes les boutiques de la campagne (n° 114, pas à Gembloux) : la relier en le
   disant (proposé), ou la refuser ?
3. Trooper cite-t-il les promotions reliées dans les posts de la campagne (proposé) ?

## Données

Réelles, lues en ligne le 16/12/2026 (marketing/tools/campagne_message.php, modes `brut` et `promotions`, lecture
seule) : le brouillon de la campagne n° 26, le catalogue, les boutiques, les référentiels et les 176 promotions. Les
promotions de la partie 4 sont **calculées** par `generer.cjs` sur ces 176, celles qui portent sur un produit de l'offre ;
aucune n'est écrite à la main. Aucun post, aucune publicité et aucun bon ne sont rattachés à la campagne n° 26 (vrai
le 16/12/2026).

## Codé (16/12/2026)

Les trois choix proposés : une partie de l'étape Offre ; une promotion qui ne vaut pas dans toutes les boutiques se
relie, et l'écran dit où elle manque ; Trooper cite les promotions reliées.

- **Marketing.** La migration 066 (`mar_campaign_erp_promotion`), `erp_promotions` sur la fiche, le brouillon et les
  écritures de campagne (`CampaignErpPromotionService`), la partie « 4 · Promotions de TF Buddy »
  (`src/views/builder/OfferErpPromotions.tsx`), le résumé de l'offre, celui de droite et la note de campagne. Contrat :
  `docs/API_REGISTRY.md` §8.1.
- **Social.** `socOperation` → `promotions`, `socTrOperations`, `sfAnCadre` (`campagnes[].promotions`), et les nombres
  des résumés permis au post (`sfAnCampagnesDire`).
- **Dashboard.** `agnCadreVue` garde les promotions (liste blanche, six par campagne) ; « Le cadre : campagne « X » »
  les dit sous le message (« Promotion de TF Buddy : … »).
- **Trooper.** Les faits (« promotion de TF Buddy reliée : « nom » — résumé ») et la règle du prompt : la citer avec
  ses conditions, ne rien changer ni inventer, et la mettre hors du cadre dans un magasin qu'elle ne nomme pas.

Pas encore vu en ligne : la campagne n° 26 n'a aucune promotion reliée tant que personne ne l'a fait à l'écran.
