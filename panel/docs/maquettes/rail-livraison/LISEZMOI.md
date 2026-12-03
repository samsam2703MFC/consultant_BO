# « Livraison » dans le rail

**Statut : validée et codée (03/12/2026).** Sam : « ok valide, 1 oui, 2 lire TF Buddy, code-le ». Le code :
`panel/src/livraison.php`, `panel/public/dashboard/livraison.js` et `.css` ; tests `php panel/bin/tests_livraison.php`.
Les captures `code-*.png` montrent le code (plus bas) ; les captures numérotées, la maquette d'origine.

Demande du 03/12/2026, sur une capture de la page Tournées du panel TF Buddy
(`atelierby.tfbuddy.com/panel/client-orders/delivery-routes?tab=tournees`, magasin de Corbais) : « ceci est la structure,
vérifie dans les API swagger, comprends la structure et adapte pour le rail (Tournée - Site de livraison - Bureau - Client
des bureaux) ».

TF Buddy range la livraison en quatre onglets numérotés, qui forment une chaîne : **1 Tournées · horaires** (arrêts,
fenêtres et fermetures) › **2 Sites de livraison** (adresses et affectation aux tournées) › **3 Bureaux** (rattachés aux
sites) › **4 Clients des bureaux** (personnes, bureaux et départements). La proposition : un groupe **Livraison** dans le
rail, juste sous La journée, avec ces quatre entrées dans le même ordre. Le rail ne montre un nombre que sur ce qui est à
corriger (un site sans tournée active, un bureau sans site).

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | avant / après, côte à côte |
| `1-avant.png` | aujourd'hui : les bureaux sont un onglet de Vendre › Clients ; les tournées, sites et personnes n'ont pas d'écran (les tournées de Commandes sont celles du cockpit, pas celles de TF Buddy) |
| `2-apres-tournees.png` | Livraison › Tournées : le jour de livraison, chaque tournée (départ, jours, créneau, heure limite, arrêts, commandes du jour sur le maximum, active ou non), les fermetures à venir ; « Nouvelle tournée » ouvre l'assistant déjà codé |
| `3-apres-tournee-ouverte.png` | une tournée ouverte : l'itinéraire du jour, les arrêts dans l'ordre, les horaires, la zone et les limites ; Modifier, Calculer l'itinéraire, Feuille de route |
| `4-apres-sites.png` | Livraison › Sites de livraison : adresse, tournée (la changer déplace le site), bureaux, temps sur place |
| `5-apres-bureaux.png` | Livraison › Bureaux : le site de chaque bureau et la tournée qui en découle ; la page Bureaux d'aujourd'hui garde le reste (fiche, formulaire d'inscription, demandes hors zone) |
| `6-apres-clients-des-bureaux.png` | Livraison › Clients des bureaux : chaque personne, son bureau, son département, livrée au bureau ou non, compte B2B ou bloqué |

Les captures sont le vrai dashboard (site assemblé servi en local, lectures relayées vers la production, aucune
écriture), magasin 3. Le module Clients est branché sur le banc (`../clients-panel/banc/`, TF Buddy simulé), et la
proposition est dessinée par-dessus (`maquette.css`, `maquette.js`). **Les tournées, sites et personnes sont fictifs** :
les routes `/panel/…` de TF Buddy ne répondent qu'au compte du magasin (401 depuis ici).

## Ce que lit et écrit chaque entrée (swagger `test.tfbuddy.com/docs/openapi.json`)

Tout passe par l'API de TF Buddy, avec le compte du magasin (comme Clients). Préfixe : `/panel/shops/{s}/franchise/`.

| Entrée | Lit | Écrit |
|---|---|---|
| Tournées | `GET delivery-routes?date=` (`routes`, `sites`, `assignments`, `orders`, `depot_address`) ; `GET delivery-hub` (`schedules`, `closures`) | `delivery-routes/save`, `/delete`, `/wizard`, `/preview`, `/calculate` (l'itinéraire du jour, Google Routes) ; `delivery-hub/schedule-save`, `schedule-delete`, `closure-save`, `closure-delete` ; `delivery-assignments` (affecter une commande) ; la feuille de route : `routes/{r}/offices/{o}/sites/{site}/production-list(.pdf)` et `production-sheet(.pdf)` |
| Sites de livraison | `GET delivery-routes?date=` (`sites`) | `delivery-sites/save` (nom, adresse, accès, `office_id`, et `move_from_route_id` pour changer de tournée), `delivery-sites/delete` ; les adresses : `offices/geo/*` |
| Bureaux | `GET delivery-hub` (`offices`, `office_sites`) ; la liste et la fiche d'aujourd'hui (`offices`, `offices/{o}`) | `delivery-hub/office-site` (`office_id`, `site_id`, `office_site_id`) ; « Ajouter un bureau » : `offices/onboard`, comme aujourd'hui |
| Clients des bureaux | `GET delivery-hub` (`members`, `clients`, `departments`) | `delivery-hub/membership` (ajouter ou retirer d'un bureau, avec son département), `member-save` (nom, e-mail, téléphone, adresse…), `member-status` (`blocked`, `is_b2b`), `office-delivery` (livrée au bureau ou non, sur quel site) |

Le swagger ne décrit pas le détail des lignes (`routes`, `sites`, `offices`, `members` : objets libres). Leurs champs
seront à lire au premier appel réel avec le compte d'un magasin, comme pour « Créer une tournée ».

## Tranché le 03/12/2026, et codé

1. **L'onglet Bureaux de Vendre › Clients** passe dans Livraison › Bureaux : oui. Clients garde Particuliers, Entreprises
   B2B, Analyse B2B. La page Bureaux de Livraison monte le module Clients pour la fiche d'un bureau, « Ajouter un bureau »
   et les bureaux en développement (`DashClients.racine(…, {mode: 'bureaux'})`).
2. **Les tournées de la page Commandes** : Commandes lit les tournées et les affectations de TF Buddy
   (`livTourneesPourCommandes`) ; placer une commande l'affecte dans TF Buddy (`delivery-assignments`). Les tables
   `panel_tournee*` restent en base, ni lues ni écrites ; l'éditeur de tournées de Commandes est retiré (« Gérer les
   tournées » mène à Livraison › Tournées). **La vidéo `25-02-tournees`** (Commandes › Les tournées, et ses chapitres
   Créer, Modifier, Retirer une tournée) montre cet éditeur retiré : à retourner (`node panel/tools/videos/a_refaire.js`).

Les champs des lignes, que le swagger laisse libres, sont ceux que lit le panel TF Buddy lui-même (dépôt ThaiZu/tfb-panel :
`public/assets/js/delivery-hub.js`, `delivery-route-builder.js`, `tests/contract/DeliveryHubRenderTest.php`). Un site
change de tournée par `delivery-routes/wizard` (la tournée et tous ses arrêts, `move_from_route_id` pour le retirer de
l'autre), pas par `delivery-sites/save`.

## Le code, capturé (`capturer-code.cjs`)

Le vrai dashboard (site assemblé servi en local), magasin 3 ; Livraison et Clients branchés sur le banc, où TF Buddy est
simulé avec ses écritures (`../clients-panel/banc/livraison_sim.php`, données fictives, état dans un fichier temporaire,
`GET /banc/livraison-raz` le remet à zéro) ; le reste lu en production, en lecture seule.

| Capture | Ce qu'elle montre |
|---|---|
| `code-1-tournees.png` | Livraison › Tournées, le jeudi : deux tournées actives, la fermée et l'inactive, les fermetures à venir ; le rail compte un site sans tournée et un bureau sans site |
| `code-2-tournee-ouverte.png` | la tournée du midi ouverte : l'itinéraire calculé par `preview` (distance, trajet, retour, coût), les arrêts dans l'ordre avec leur heure d'arrivée, les horaires (le jour regardé en gris), la zone |
| `code-3-modifier.png` | « Modifier » : tous les réglages et les horaires jour par jour |
| `code-4-sites.png`, `code-5-sites-apres-changement.png` | Sites de livraison : l'Atelier numérique sans tournée, puis passé dans la tournée du midi (écrit dans TF Buddy simulé) ; le nombre du rail disparaît |
| `code-6-bureaux.png`, `code-7-bureau-fiche.png` | Bureaux : le site de chaque bureau, la tournée qui en découle ; la fiche d'un bureau (celle de Clients) |
| `code-8-clients-des-bureaux.png`, `code-9-personne.png` | Clients des bureaux, et la fiche d'une personne (coordonnées, bureaux, livraison, compte) |
| `code-10-nouvelle-tournee.png` | « Nouvelle tournée » : l'assistant de « Créer une tournée », ouvert seul |
| `code-11-clients-trois-onglets.png` | Vendre › Clients : trois onglets, Bureaux est parti |
| `code-12-telephone.png` | au téléphone : Tournées (les tableaux défilent de côté) |

Régénérer : le site assemblé et le banc (ci-dessous), puis `node panel/docs/maquettes/rail-livraison/capturer-code.cjs`.

## La maquette d'origine : ce qui était à trancher

1. **L'onglet Bureaux de Vendre › Clients** passe dans Livraison › Bureaux (Clients garde Particuliers, Entreprises B2B,
   Analyse B2B). Proposé : oui, pour qu'il n'y ait qu'un endroit.
2. **Les tournées de la page Commandes** (vue Tournées, tables `panel_tournee*`) n'existent qu'au cockpit. Les garder,
   ou faire lire à Commandes les tournées et affectations de TF Buddy (`delivery-routes?date=`) ?

Régénérer : le site assemblé (`php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &`),
le banc (`BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &`),
puis `node panel/docs/maquettes/rail-livraison/capturer.cjs`.
