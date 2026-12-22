# Candidatures par magasin (22/12/2026)

Sam : « rajouter un module dans le landing candidature (par magasin), type plein temps, flexi… avec un formulaire, envoyé
ensuite par mail au magasin et qui reste visible via notification dans le dashboard ; fais le full maquette ».

**Statut : maquette, à valider. Rien n'est codé.** Ouvrir `prototype.html` : le parcours entier se clique, du site au
dashboard (« Remplir » complète le formulaire). Les personnes et les adresses sont FICTIVES ; les photos des boutiques
sont des photos de produits, à la place des vraies façades.

| Étape | Capture |
|---|---|
| Le site aujourd'hui, puis avec « Emploi » et « Travailler ici » | `1-site-avant.png`, `1-site-apres.png` |
| Le formulaire, ordinateur et téléphone, puis envoyé | `2-formulaire.png`, `2-formulaire-telephone.png`, `3-envoye.png` |
| L'e-mail au magasin et l'accusé au candidat | `4-mail-magasin.png`, `4-mail-candidat.png` |
| Le dashboard aujourd'hui, la notification, l'onglet, le réglage | `5-dashboard-avant.png`, `5-dashboard-notification.png`, `6-dashboard-candidatures.png`, `7-dashboard-recherche.png` |

## Ce que la maquette propose

- **Site** (dépôt `landing`) : une page Emploi. « Travailler ici » sur une boutique l'ouvre avec cette boutique choisie.
- **Contrats** : temps plein, temps partiel, flexi-job (emploi à 4/5 ou pension ?), étudiant (heures restantes ?).
- **E-mail** : à la boutique choisie seule, CV joint, « Répondre » écrit au candidat.
- **Dashboard** : Mon équipe › Candidatures. La notification reste tant que le suivi est « À rappeler » ; « Marquer lue »
  n'existe pas pour elle. Suivi : À rappeler, Rencontre prévue, Engagée, Refusée.
- **Ce que je recherche** : chaque magasin choisit les contrats de sa page, sans toucher à ceux des autres.

## À décider

1. Les quatre contrats, et le choix par magasin de ceux qu'il propose ?
2. La candidature gardée six mois, puis effacée ?
3. La notification reste jusqu'au changement de suivi (et pas jusqu'à la lecture) ?

## À savoir pour le code

- Deux dépôts : `landing` (la page) et celui-ci (table `panel_`, onglet, notification, e-mails).
- Les notifications de la barre viennent aujourd'hui de TF Buddy : celles des candidatures s'y ajoutent, depuis le cockpit.
- La barre n'existe pas au téléphone : là, c'est l'e-mail qui prévient.
- Le site est en français et en néerlandais : la page et l'accusé seront dans les deux langues (maquette en français).

Refaire : `node construire.cjs`, les deux serveurs locaux démarrés (en tête du script).
