# « Créer une tournée » depuis l'assistant « Ajouter un bureau » (maquette)

**Statut : validée (« ok valide, code-le ») et codée le 03/12/2026** : `panel/src/clients_panel.php` (routes
`/dashboard/clients/tournees…`), `panel/public/dashboard/clients.js` (`ouvrirTournee`, `fenTournee`), tests dans
`panel/bin/tests_clients.php`. Les captures `code-*.png` sont le vrai écran codé, au banc ; les autres, la maquette
(figée : la regénérer aujourd'hui montrerait le bouton déjà codé dans « avant »).

Demande du 03/12/2026, sur une capture de l'étape 3 (Sites) de l'assistant, le champ « Livré par » surligné :
« rajouter un bouton avec l'assistante de création de tournée », puis « est-ce que ça reprend toutes les
caractéristiques des tournées qui sont dans les API de TF Buddy ? » avec le swagger `https://test.tfbuddy.com/docs/#/`
(il charge `./openapi.json`, 1 325 chemins). D'où la version 2 : un assistant en quatre étapes qui reprend tout.

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | avant / après, côte à côte |
| `1-avant.png` | aujourd'hui : « Livré par » ne propose que les tournées qui existent déjà ; sinon « Aucune tournée » |
| `2-apres-bouton.png` | « Créer une tournée » sous « Livré par », pour chaque site |
| `3-tournee-1-la-tournee.png` | l'assistant par-dessus celui du bureau (sa saisie reste derrière) : nom, nom court, départ, couleur, véhicule, livreur, adresse de départ, retour au magasin, active |
| `3-tournee-2-jours-horaires.png` | jour par jour : roule ou non, créneau, heure limite et jours avant, commandes au plus ; les fermetures |
| `3-tournee-3-zone-couts.png` | codes postaux desservis, commandes et bureaux au plus, coût fixe et au km |
| `3-tournee-4-itineraire.png` | les arrêts (le site du bureau en cours, un point existant à ajouter), l'ordre optimisé, l'aperçu de TF Buddy : distance, trajet, sur place, attente, retour, coût |
| `4-apres-choisie.png` | la tournée créée est choisie dans « Livré par » ; la chaîne de droite la montre |
| `code-1-bouton.png` … `code-3-choisie.png` | **le code** : le bouton, les quatre étapes (le départ pré-rempli par TF Buddy, lundi recopié, une fermeture, deux codes postaux proposés, l'aperçu avec un point sans tournée ajouté), puis la tournée choisie |

Les captures sont le vrai écran au banc de Vendre › Clients (`../clients-panel/banc/`, TF Buddy simulé, données
fictives, magasin 3), la proposition dessinée par-dessus.

## Chaque champ et sa route de TF Buddy

| Étape | Champ de l'écran | TF Buddy |
|---|---|---|
| 1 | Nom *, Nom court, Départ du magasin *, Couleur, Véhicule, Livreur, Adresse de départ, Retour au magasin, Active | `POST /panel/shops/{s}/franchise/delivery-routes/save` : `name`, `short_name`, `start_time`, `color`, `vehicle`, `driver`, `depot_address`, `return_to_depot`, `active` |
| 2 | Jours où elle roule * | `…/delivery-routes/save` : `weekdays` |
| 2 | Créneau de / à, Commander avant, Jours avant, Commandes max. (par jour) | `POST …/franchise/delivery-hub/schedule-save` : `route_id`, `weekday`, `start_time`, `end_time`, `cutoff_time`, `cutoff_days_before`, `capacity` (un appel par jour coché) |
| 2 | Fermetures | `…/delivery-hub/closure-save` : `route_id`, `date`, `kind` (`holiday`, `driver`, `maintenance`, `other`), `reason` |
| 3 | Codes postaux desservis | `…/delivery-routes/save` : `postcodes` ; la recherche : `GET …/delivery-routes/postcodes?query=` |
| 3 | Commandes au plus, Bureaux au plus, Coût fixe, Coût au km | `…/delivery-routes/save` : `max_orders`, `max_offices`, `base_cost`, `cost_per_km` |
| 4 | Les arrêts, un point existant, Optimiser l'ordre | `site_ids` ; les points existants : `GET …/delivery-hub` (`office_sites`) |
| 4 | Aperçu de l'itinéraire | `POST …/delivery-routes/preview` `{route, sites, optimize}` (calcule sans enregistrer, Google Routes) : `km`, `minutes`, `service_minutes`, `wait_minutes`, `cost`, `schedule_complete` |

« Livré par » liste les tournées de **TF Buddy** (`GET /panel/shops/{s}/offices/options` › `routes`) : la tournée se
crée donc dans TF Buddy, avec le compte du magasin (comme l'assistant du bureau). Les tournées de la page Commandes
(« Nouvelle tournée », tables `panel_tournee*`) n'existent qu'au cockpit et n'y paraîtraient pas.

Le site du bureau n'existe pas encore dans TF Buddy à l'étape 3 : l'aperçu le calcule sans l'enregistrer (`preview`
accepte des sites non enregistrés), la tournée est enregistrée sans lui (`save`), et le site s'y rattache quand le bureau
est créé (`route_id` du site, `POST …/offices/onboard`). Rien de ces routes n'a encore été appelé par le cockpit : leur
contrat est celui du swagger de l'environnement de test, à vérifier au premier essai avec le compte d'un magasin.

## Ce que fait le code

- Le bouton « Créer une tournée » sous « Livré par » de chaque site ouvre l'assistant par-dessus celui du bureau ; un
  clic à côté ne le ferme pas, Échap seulement à l'étape 1 (la croix et « Annuler » le ferment toujours).
- Étape 1 : l'adresse de départ est pré-remplie par le dépôt de TF Buddy (`GET …/franchise/delivery-routes?date=`).
  Étape 2 : les jours cochés au départ sont ceux du bureau, le créneau celui du bureau s'il est donné ; un jour coché sans
  heure part sans horaire. Étape 3 : TF Buddy propose les codes postaux à la frappe ; TF Buddy reçoit les codes seuls
  (« 6040, 6041 »). Étape 4 : l'aperçu se calcule en entrant et à chaque changement (le site du bureau, pas encore dans
  TF Buddy, y est par son adresse) ; seuls les points de livraison **sans tournée** s'ajoutent (`site_ids`), pour ne pas
  enlever un point à sa tournée.
- « Créer la tournée » : tout est vérifié au serveur avant le moindre envoi, puis `save`, un `schedule-save` par jour, un
  `closure-save` par fermeture. Un horaire ou une fermeture refusés n'annulent pas la tournée : l'assistant du bureau le
  dit sous le formulaire. La tournée s'ajoute à « Livré par » et y est choisie ; le site s'y rattache à la création du
  bureau (`onboard`).
- Sans le compte TF Buddy du magasin, les comptes du cockpit sont refusés : l'assistant dit de le connecter.
- **À vérifier au premier essai réel** : le cockpit n'a encore jamais appelé ces routes (contrat du swagger de test),
  notamment le format attendu de `postcodes` et la réponse de `preview`.

Régénérer : `BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &`,
puis `node panel/docs/maquettes/bureau-creer-tournee/capturer-code.cjs` (le code ; le banc simule les routes des
tournées) ou `capturer.cjs` (la maquette).
