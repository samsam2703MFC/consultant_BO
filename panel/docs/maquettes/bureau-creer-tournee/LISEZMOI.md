# « Créer une tournée » depuis l'assistant « Ajouter un bureau » (maquette)

**Statut : maquette, en attente de validation (03/12/2026).** Rien n'est codé.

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

Régénérer : `BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &`,
puis `node panel/docs/maquettes/bureau-creer-tournee/capturer.cjs`.
