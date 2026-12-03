# « Créer une tournée » depuis l'assistant « Ajouter un bureau » (maquette)

**Statut : maquette, en attente de validation (03/12/2026).** Rien n'est codé.

Demande du 03/12/2026, sur une capture de l'étape 3 (Sites) de l'assistant, le champ « Livré par » surligné :
« rajouter un bouton avec l'assistante de création de tournée ».

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | avant / après, côte à côte |
| `1-avant.png` | aujourd'hui : « Livré par » ne propose que les tournées qui existent déjà ; sinon « Aucune tournée » |
| `2-apres-bouton.png` | « Créer une tournée » sous « Livré par », pour chaque site |
| `3-apres-fenetre.png` | la fenêtre « Nouvelle tournée » par-dessus l'assistant, dont la saisie reste derrière : nom, départ du magasin, véhicule, livreur, jours (repris des jours desservis du bureau) |
| `4-apres-choisie.png` | la tournée créée est choisie dans « Livré par » ; la chaîne de droite la montre |

Les captures « après » sont le vrai écran au banc de Vendre › Clients (`../clients-panel/banc/`, TF Buddy simulé,
données fictives, magasin 3), la proposition dessinée par-dessus.

## Où la tournée est créée

« Livré par » liste les tournées de **TF Buddy** (`GET /panel/shops/{s}/offices/options` › `routes`). Les tournées de
la page Commandes (« Nouvelle tournée », tables `panel_tournee*`) n'existent qu'au cockpit : une tournée créée là
n'apparaîtrait pas dans « Livré par ». La proposition crée donc la tournée dans TF Buddy, avec le compte du magasin
(comme l'assistant lui-même) : `POST /panel/shops/{s}/franchise/delivery-routes/save` (`name`, `start_time`, `weekdays`,
`vehicle`, `driver` ; voir `panel/docs/livreur/CAHIER_DES_CHARGES_TFBUDDY.md`), puis relit les options et la choisit.
Le site du bureau s'y rattache quand le bureau est créé (`route_id` du site, `POST …/offices/onboard`). Cette route n'a
encore jamais été appelée par le cockpit : son contrat est à vérifier au premier essai avec le compte d'un magasin.

Régénérer : `BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &`,
puis `node panel/docs/maquettes/bureau-creer-tournee/capturer.cjs`.
