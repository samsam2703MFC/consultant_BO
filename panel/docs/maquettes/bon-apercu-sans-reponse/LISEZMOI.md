# Bon de commande : l'aperçu resté sans réponse — maquette

**Statut : validée le 09/12/2026** (Sam : « ok code-le et mets en ligne »). Codé : `panel/src/catalogues_magasin.php`
(`cmEcrit`, `cmSansReponse`, l'aperçu à `CM_DELAI_PRODUITS_BON`) et `panel/public/dashboard/bon.js` (« Réessayer »).

Capture reçue de Sam le 09/12/2026 : sous l'aperçu du bon, un cadre blanc et « Aperçu pas à jour — Le Marketing n'a pas
répondu : l'enregistrement a pu se faire. Relisez la page avant de recommencer. »

## Ce qui se passe

1. À chaque geste, le dashboard demande l'aperçu (`POST /dashboard/catalogues/bon/apercu`), que le relais passe au
   Marketing (`…/order-form/previews`). Le Marketing le compose sur TF Buddy lu en direct (v1.28) : la même lecture
   que les produits à cocher, mesurée à 22 à 25 s le 05/12/2026 (audit complet, part 8, B4).
2. Le relais attend 25 s. Les produits à cocher ont reçu 45 s le 05/12 (`CM_DELAI_PRODUITS_BON`) ; l'aperçu est resté
   à 25 s. Au bord du délai, il tombe.
3. L'aperçu est un POST : le relais le prend pour une écriture restée sans réponse (`ISSUE_INCERTAINE`, règle « jamais
   de renvoi » du 05/12) et dit « l'enregistrement a pu se faire ». Or l'aperçu n'enregistre rien.
4. À l'écran, rien ne relance l'aperçu sans refaire un geste, et la ligne « Aperçu du bon tel qu'il est à l'écran »
   reste écrite sous un aperçu qui n'est justement pas à jour.

TF Buddy n'est pas en cause pour les produits : le 09/12/2026, `products/available` de Gosselies (toutes ses pièces
jointes) répond en 1 s. Le temps se perd dans la composition du Marketing (promotions, fiche par fiche, ou repli d'un
compte sur l'autre) ; où exactement se mesure sur le serveur, pas d'ici.

## Proposition

| | Avant | Après |
|---|---|---|
| Attente de l'aperçu au relais | 25 s | 45 s, comme les produits à cocher |
| Réponse du relais sans réponse du Marketing | 502 `ISSUE_INCERTAINE`, « Le Marketing n'a pas répondu : l'enregistrement a pu se faire. Relisez la page avant de recommencer. » | 502 `DEPENDENCY_UNAVAILABLE`, « Le Marketing n'a pas répondu à temps. » (les vraies écritures gardent leur message) |
| Sous l'aperçu | le message, puis « Aperçu du bon tel qu'il est à l'écran… » | le message et « Réessayer » ; la seconde ligne ne revient qu'avec un aperçu à jour |

`planche.png` : les trois états côte à côte. `avant.png`, `apres.png`, `apres-reessaye.png` : la page entière.

La vraie page (`panel/public/dashboard/bon.js`), des réponses simulées du cockpit ; après : trois remplacements faits en
mémoire par `capturer.cjs` (`source(true)`). Produits : noms et prix du webshop de Gosselies lus dans TF Buddy le
09/12/2026 (`produits.json`). Le cadre de droite est la page d'impression du Marketing, blanche tant qu'elle n'a reçu
aucun bon. Refaire : `node capturer.cjs`, puis `node planche.cjs .`.

## Le code, contrôlé

- `code-apres.png`, `code-apres-detail.png`, `code-apres-reessaye*.png` : la vraie page, `bon.js` du dépôt
  (`node capturer.cjs code`) ; identique à la maquette.
- `php panel/bin/tests_catalogues_magasin.php` : 13 vérifications ajoutées (l'aperçu n'est pas une écriture ; les
  messages des trois cas ; 45 s ; un aperçu sans réponse ne part qu'une fois ; « Réessayer » et la ligne retenue).
- `essai-relais.php` : la vraie route `cmRoute` face à un Marketing qui accepte la connexion et ne répond jamais.
  Le 09/12/2026 : l'aperçu attend 45,0 s et dit « n'a pas répondu à temps », le PUT du bon 25,0 s et « l'enregistrement
  a pu se faire », un seul envoi chacun.
- Un onglet du dashboard ouvert avant la mise en ligne garde l'ancien `bon.js` : il lit le nouveau message, sans
  « Réessayer », jusqu'au rechargement. Aucun appel ne change de forme.

## À part, côté Marketing

Sam, 29/11/2026 : « la visualisation doit être quasi instantanée ». 45 s d'attente font tomber le message, pas la
lenteur. La suite serait de mesurer sur le serveur où partent les 22 à 25 s de `previewShopForm`, puis de les réduire
dans le dépôt `marketing`. Pas dans cette maquette.
