# Le Spécialiste vente et les offres dans l'Assistant IA — maquette (05/12/2026)

Sam, devant `dashboard/?shop=4&vue=assistant&date=2026-12-05` : « est-ce que cet agent est disponible dans la
bibliothèque agent IA ? », puis « oui fais-le » (la maquette avant / après).

**Rien n'est codé.** L'« après » est la vraie page où la réponse de `GET /assistant/magasin/equipe` est retouchée pour le
seul Spécialiste vente (`capturer.cjs`).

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
