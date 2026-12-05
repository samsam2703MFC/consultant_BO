# Le Spécialiste vente et les offres dans l'Assistant IA — maquette (05/12/2026)

Sam, devant `dashboard/?shop=4&vue=assistant&date=2026-12-05` : « est-ce que cet agent est disponible dans la
bibliothèque agent IA ? », puis « oui fais-le » (la maquette avant / après).

La maquette (ci-dessous) : l'« après » est la vraie page où la réponse de `GET /assistant/magasin/equipe` est retouchée
pour le seul Spécialiste vente (`capturer.cjs`). **Codé le 05/12/2026** : voir « Code », en bas.

## Aujourd'hui

Le Spécialiste vente (MET-27) est dans la rangée des douze agents. Mais ce qu'il fait dans Vendre › Offres
(`src/offres_agent.php`) n'arrive pas dans l'Assistant :

- sa fonction est « Panier, articles par ticket, rayons » ;
- ses « à faire » viennent des seules mesures de Troop (panier, articles par ticket) : une relance à valider ou un client
  à appeler n'y apparaît jamais ;
- ses trois questions toutes prêtes parlent du panier, des prix face à la concurrence et des bundles ;
- interrogé sur ses offres, il ne peut rien dire : son moteur (prix, bundles, objectifs 2026) ne lit ni les offres ni
  leur suivi.

## Avant / après

| Avant | Après |
|---|---|
| `avant-1-clic.png` : le clic sur le Spécialiste vente, à Halle (magasin 4) | `apres-1-clic.png` : la même page, avec la fonction « Panier, rayons, offres aux clients » et « Où en sont mes offres ? » en première question |
| | `apres-2-exemple.png` : **un EXEMPLE, données FICTIVES** : le clic dans un magasin où des offres attendent (deux « à faire » des offres, chacun avec « Ouvrir les offres ») |
| | `apres-3-reponse.png` : la réponse à « Où en sont mes offres ? » |

## Ce que l'après propose

1. **La fonction** : « Panier, rayons, offres aux clients ».
2. **Les « à faire »**, par règles, sans modèle, avant ceux de Troop : les chiffres que la bande de Vendre › Offres calcule
   déjà (`oaLire`) — des messages préparés qui attendent « Envoyer » (« Valider les relances préparées ») et des clients
   à appeler (« Appeler un client »), chacun avec le bouton qui ouvre Vendre › Offres. Rien quand rien n'attend.
3. **Les questions toutes prêtes** : « Où en sont mes offres ? » en premier ; pour rester à trois, comme les autres agents
   (une rangée), elle prend la place de « Mes prix sont-ils bien placés face à la concurrence ? », qui reste posable en
   texte libre.
4. **La réponse** : un outil de plus pour son moteur, la lecture des offres en cours et de leur suivi (le même calcul que
   la bande, en lecture : rien ne part, rien ne se planifie, ni e-mail ni téléphone du client dans ce que lit le modèle).

## Les chiffres : ce qui est lu, ce qui est écrit pour la maquette

- La page, les douze agents, leurs humeurs et le reste de l'écran : lus en production le 05/12/2026 vers 10 h, en
  lecture seule (toute écriture refusée par la capture).
- Halle : 14 offres cette année, toutes devenues des commandes (6 109,67 €), les deux dernières pour le 3/12 (807 €) et
  le 6/12 (1 288 €), lues par `GET /exploitation/offres-client?shop=4`. Rien n'attend : à Halle, aucun « à faire » ne
  viendrait des offres, d'où l'exemple fictif de `apres-2-exemple.png`.
- La rédaction de la réponse (`apres-3-reponse.png`) est écrite pour la maquette à partir de ces chiffres ; en vrai,
  l'agent la rédige.

## Relevé en passant : le poste n'est encore allumé nulle part

`GET /reseau/offres-suivi`, lu en production le 05/12/2026 : `allumes: 0`, `horloge: null`. L'horloge de la boîte
(`panel/bin/boite_cron.sh`) s'arrête tant que son jeton (`boiteJeton`) n'existe pas, et ce jeton ne naît que lorsqu'un
magasin allume une règle de la boîte ou le Spécialiste vente. Donc l'allumage par défaut du 04/12/2026 ne se fait pour
l'instant qu'à l'ouverture de Vendre › Offres, boîte ouverte, et aucun magasin ne l'a encore fait.

## À décider

1. Les quatre points ci-dessus, tels quels ?
2. La question des prix face à la concurrence laisse sa place (comme dessiné), ou quatre questions sur deux rangées ?
3. L'horloge : la démarrer sans attendre un magasin (son jeton posé au déploiement s'il manque), pour que le Spécialiste
   vente s'allume partout où la boîte est reliée ?

## Code (05/12/2026)

Sam : « décide au mieux, mais la concurrence est un point important de la gestion commerciale », et « oui » à l'horloge.

**Décidé**

1. Les quatre points, tels que la maquette les propose.
2. **Quatre questions sur une rangée** : « Où en sont mes offres ? » d'abord, la question des prix face à la concurrence
   gardée. Au bureau, les quatre cases ont la même largeur sur une seule rangée (les autres agents gardent leurs trois) ;
   dans la fenêtre de l'assistant, deux par rangée ; au téléphone, l'une sous l'autre.
3. **L'horloge démarre au déploiement** : `panel/bin/boite_cron.sh` pose le jeton `boiteJeton` s'il manque (une fois, jamais
   remplacé), puis appelle `/dashboard/boite/cron`. À son premier passage, le Spécialiste vente s'allume en « Prépare, vous
   validez » dans chaque magasin dont la boîte est reliée et qui n'a jamais choisi (`oaAllumerReseau`) ; « Éteint » choisi
   reste éteint.

**Ce qui change**

- `src/offres_agent.php` :
  - `oaAFaire($shop)` : les « à faire » des offres, par règles, sans modèle, à partir des chiffres de la bande
    (`oaLire`) ; « Valider les messages préparés » et « Appeler le client », chacun avec « Ouvrir les offres ». Il ne
    rend rien si le poste n'a jamais été allumé dans le magasin, s'il est éteint ou si rien n'attend.
  - `oaOutils()` / `oaOutil()` : l'outil `offres_clients` du moteur de l'assistant. Il lit en lecture seule les offres,
    le suivi, ce qui attend le magasin, les trente derniers jours, les offres en cours (quinze au plus) et les trois
    dernières devenues commandes. Rien ne part et rien ne se planifie. Il ne lit ni e-mail, ni téléphone, ni texte de
    message.
- `src/assistant_agents.php` :
  - la fonction devient « Panier, rayons, offres aux clients » ;
  - les quatre questions ;
  - `agtEquipe` met les « à faire » des offres en tête de ceux du Spécialiste vente, avant ceux de Troop, trois au plus
    (comme `stkAFaire` pour l'acheteur).
- `src/assistant_magasin.php` :
  - l'outil est ajouté à la FIN de `amOutils` (le préfixe gardé en cache ne bouge pas) ;
  - le catalogue `AM_KPIS` reçoit « Offres aux clients » ;
  - une ligne du prompt dit au modèle de répondre avec ce qui attend, de renvoyer à Vendre › Offres, de ne jamais
    envoyer, relancer ou convertir lui-même, et de ne pas confondre avec `appel_offres`.
- `src/assistant_vente.php` : le groupe « Les offres » de questions toutes prêtes.
- `public/dashboard/dashboard.css` : `.ag-d .ia-tqs` en colonnes de même largeur, sur une rangée.
- `bin/boite_cron.sh` : le jeton posé s'il manque (48 caractères hexadécimaux).

**Ce que l'outil rendrait pour Halle**

`outil_halle.php` passe le vrai code sur une base de TEST, avec les offres lues en production le 05/12/2026.

- « à faire » : aucun.
- `offres_clients` :
  - 0 en cours, 14 devenues commandes (6 109,67 €) ;
  - suivi « jamais allumé dans ce magasin » ;
  - dernières commandes : « Sinterklaas Chiro » (6/12, 1 288 €), « ontbijt 100 personen » (3/12, 807 €),
    « Viennoiseries 16/10 » (472,50 €).

**Captures** (`capturer-code.cjs`, le dashboard du dépôt, la production lue en GET, toute écriture refusée)

- `code-1-clic.png` : au bureau, le clic sur le Spécialiste vente à Halle. Il montre la nouvelle fonction et les quatre
  questions sur une rangée ; « Rien à signaler » parce que rien n'attend à Halle.
- `code-2-telephone.png` : au téléphone, les quatre questions l'une sous l'autre.

**Tests**

- `php panel/bin/tests_offres_agent.php` (section « Dans l'Assistant IA »).
- `php panel/bin/tests_assistant_agents.php` (section « Le Spécialiste vente et les offres »).
- `php consultant/bin/tests_historique.php` (la liste des outils).
