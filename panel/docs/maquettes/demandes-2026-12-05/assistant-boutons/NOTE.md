# Assistant IA : chaque bouton d'agent mène à sa fonction (demande de Sam, 05/12/2026)

## Demande de Sam

« répondre au message doit ouvrir l'onglet message… et ainsi de suite pour tous les agents ai trooper (le bouton doit aller
directement vers la fonction désirée) ». Sa capture : dashboard › Assistant IA › « Votre équipe aujourd'hui », agent
Community manager, « À faire à Halle, dans l'ordre » : 1 « Publier les posts de la semaine » → « Créer un post › » ;
2 « Répondre aux messages en retard » et 3 « Répondre aux commentaires et aux messages » → tous deux « Ouvrir les réseaux
sociaux › » (surlignés), qui ouvrent la page sur son premier onglet (Calendrier).

## Aujourd'hui

- Les « à faire » viennent de règles, sans modèle : `panel/src/assistant_agents.php`, `AGT_ACTIONS` (questions de Troop),
  `AGT_ACTIONS_OUINON` (contrôles oui / non), `AGT_ROUTES` (question ajoutée au back office, d'après sa route), `agtRegle`,
  `agtAFaire`. S'y ajoutent les à-faire locaux : `stkAFaire` (`panel/src/stock_theorique.php`, la réception de l'acheteur),
  `oaAFaire` (`panel/src/offres_agent.php`, les offres), et ceux des rapports (`panel/src/assistant_rapports.php` :
  `agrVenteBureaux`, `agrVente`, `agrQualite`, `agrFormation`, `agrMarketing`).
- Chacun porte `vue` et `bouton`. L'écran (`panel/public/dashboard/dashboard.js`, `iaAgentQuoi`, `agAllerLier`) fait
  `allerVers(vue, {onglet})` à partir de `vue:onglet`. Seul « Créer un post » (`social:publier`, 04/12/2026) nomme un onglet ;
  les autres boutons ouvrent la page nue : son premier onglet, ou le dernier filtre choisi.
- `inventaire.png` : les 36 lignes (toutes les actions des douze agents, colonne « Aujourd'hui »).

## Proposé

`apres.png` (Community manager, les mêmes données) : « Créer un post › », « Répondre aux messages › »,
« Répondre aux commentaires › ». `planche.png` ajoute le Contrôle qualité et le Spécialiste R.H. ; `planche-arrivees.png`
montre trois arrivées (Messages privés ouvert, Commentaires ouvert, Réclamations filtrées « En attente »).

La règle : la destination d'un bouton s'écrit `vue[:onglet[:filtre]]` ; l'écran la passe à `allerVers(vue, {onglet,
filtre})`, qui pose l'onglet ou le filtre **une fois** à l'arrivée (ensuite le franchisé choisit). Le libellé dit où il va.

| Agent | À faire | Bouton proposé | Arrivée |
|---|---|---|---|
| Community manager | Répondre aux messages en retard | Répondre aux messages › | Réseaux sociaux › Messages privés |
| Community manager | Répondre aux commentaires et aux messages | Répondre aux commentaires › | Réseaux sociaux › Commentaires |
| Community manager, Spécialiste marketing | Répondre aux avis Google… | Répondre aux avis › | Réseaux sociaux › Avis Google |
| Contrôle qualité, Assistant de direction | Faire les tâches (obligatoires, du jour) | Voir les tâches à faire › | Tâches d'aujourd'hui, filtre « Pas commencées » |
| Contrôle qualité | Rendre les photos de contrôle demandées | Voir les photos non rendues › | Opérationnel › Contrôles en photo, filtre « Non rendues » |
| Contrôle qualité | Suivre / relancer les réclamations | Voir les réclamations en attente › | Réclamations, filtre « En attente » |
| Contrôle qualité (rapport), Assistant technique | Reprendre / refaire les contrôles non conformes | Voir les non-conformités › | Tâches › Chercher une tâche (notes sous 4, 30 jours) |
| Spécialiste R.H. | Planning, heures, heures creuses | Ouvrir le planning › | Mon équipe › Planning |
| Acheteur | Réceptionner les commandes arrivées | Réceptionner les commandes › | Commandes fournisseurs › En cours |
| Acheteur | Commander sous le minimum | Voir le stock sous le minimum › | Stock, filtre « Sous le minimum » |
| Responsable production | Ajuster le plan de production | Ouvrir le plan de production › | Production › Plan de production |
| Directeur financier | Ramener le food cost à la cible | Voir le food cost par produit › | Analyse › Mois › Tous les produits |
| Spécialiste vente (rapport) | Placer N commandes dans une tournée | Voir les commandes à livrer › | Commandes du jour, filtre « À livrer » |
| Formateur (rapport) | Terminer la formation « … », déposer sa photo | Ouvrir la formation › | la formation elle-même (une seule en cours ; plusieurs : la page) |
| Spécialiste marketing (rapport, lignes) | Carte de fidélité · Récurrence | Voir les cartes › · Voir mes clients › | Fidélité › Cartes · › Profils |

Inchangés, déjà à leur fonction ou sans entrée plus précise : Voir ma journée (Opérationnel), Voir ma semaine, Ouvrir le plan
d'action, Créer un post, Ouvrir les offres, Ouvrir les bureaux.

**Sans entrée directe, le plus proche** :
- Panier moyen, articles par ticket (Spécialiste vente) : l'Analyse n'a pas d'ancre « panier » ; « Voir mon panier moyen › »
  ouvre l'essentiel, où le panier est en tête.
- « Répondre aux messages *en retard* » : l'espace boutique du Marketing (dans un cadre) s'ouvre par page, pas par filtre :
  Messages privés, sans tri « en retard » (sa pastille dit combien attendent).
- Offres : la bande du suivi (à valider, à appeler) est en haut de la page Offres ; pas de filtre « à valider ».
- Bureaux : « Valider les demandes », « Relier à un site » ouvrent Livraison › Bureaux ; les demandes y sont plus bas, sans ancre.
- « Relancer N bureaux pour demain » : pas de filtre « demain » dans Commandes ; la page reste.
- Une question du Social sans règle écrite : « Ouvrir les réseaux sociaux › », la page.

## À coder

Prototype complet : `$SCR/dem-tmp/q4/prototype.diff` (scratchpad de la session, hors dépôt ; 9 fichiers, +163 −59), essayé
au banc. Aucune lecture ni écriture nouvelle de TF Buddy : seule la navigation de l'écran change.
- `panel/src/assistant_agents.php` : `AGT_ACTIONS`, `AGT_ACTIONS_OUINON`, `AGT_ROUTES` (destinations et libellés),
  `AGT_DESTINATIONS` (ce que l'écran sait ouvrir), `agtDestinationConnue()`.
- `panel/src/stock_theorique.php` `stkAFaire` : `cmdfour:cours`, « Réceptionner les commandes ».
- `panel/src/assistant_rapports.php` : `agrVenteBureaux` (`commandes::livrer`), `agrMarketing` (`fidelite:c`, `fidelite:p`),
  `agrQualite` (`taches::retours`), `agrFormation` (`formation::<id>` s'il n'y en a qu'une).
- `panel/public/dashboard/dashboard.js` : `agAller` (lit `vue:onglet:filtre`), `allerVers` (taches, ops, reclamation,
  equipe, production, fidelite, formation), `agVers` (montre le bloc visé quand il est lu), `eqpMonter` (onglet Planning),
  `fcMonter` (la formation), `pcoMonter` (le filtre des commandes) ; au bureau, Tâches lit enfin `S.tjAllerRet`.
- `panel/public/dashboard/analyse.js` `DashAnalyse.ouvrir` : `{onglet: 'tous', filtre: 'mois'}`.
- `panel/public/dashboard/commandes.js` `racine` : `intention.mode` (« livrer »).
- Tests : `panel/bin/tests_assistant_agents.php` (destinations connues, l'écran les sait ouvrir, Messages / Commentaires /
  Avis Google), `tests_assistant_rapports.php`, `tests_stock_theorique.php`.

## Tests

- Au banc, prototype appliqué : `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`, les 62
  `panel/bin/tests_*.php` : verts (assistant agents 58, rapports 57, stock théorique 111).
- Les arrivées cliquées dans le vrai dashboard (site assemblé, magasin 3) : Messages, Commentaires, Avis Google demandés à
  l'espace ; Réclamations « En attente » ; Mon équipe › Planning ; Analyse `per=mois&an=tous` ; Production `pf=plan` ;
  Commandes « À livrer » ; Formation `fc=41` ; Stock › Stock ; aucune erreur de page.
- Images : `fabriquer.php` (le vrai code du serveur sur une fausse réponse de Troop et des sources fictives) puis
  `capturer.cjs` (mode d'emploi en tête).

## Incertain

- Tâches « Pas commencées » et Opérationnel « Non rendues » : le banc n'a ni tâches ni photos, le filtre posé ne s'est pas vu
  à l'écran (le chemin est essayé, pas le rendu). Le contrôle de Troop parle d'**hier** ; le bouton ouvre **aujourd'hui**
  (on ne rend plus les photos d'hier) : à confirmer par Sam.
- L'espace boutique du Marketing n'est pas joignable d'ici : la page demandée (`messages`, `commentaires`, `avis-google`) est
  vérifiée, pas l'écran de l'espace lui-même.
- « Ouvrir le planning » pour « Resserrer le planning des heures creuses » : Temps morts serait l'autre choix (le constat) ;
  le planning est le geste. À trancher par Sam.
- Le numéro d'une formation (`formation::41`) est celui du dossier du magasin (`for_fc_dossier.id`, que lit
  `/formation/continue/magasin/formation`) ; l'ouvrir la marque « ouverte » comme un clic du franchisé.
