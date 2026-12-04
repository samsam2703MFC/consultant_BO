# Rail : une recherche des pages — maquette (04/12/2026)

Demande de Sam, le 04/12/2026, sur une capture du rail : « rajouter une search box ».

**Statut : codé le 04/12/2026** (Sam : « ok code le et met en ligne », la proposition telle quelle). Le code :
`panel/public/dashboard/dashboard.js` (`rqChamp`, `rqTrouver`, `rqListe`, `rqOuvrir`, `RQ_ONGLETS`), `dashboard.css`
(`.db-rq`), `barre.js` (`DashBarre.rechercher`). Captures du code : `code.png` (au repos), `code-saisie.png` (« per »),
`code-rien.png` (« bûche »). `node capturer.cjs code` (banc servi, voir l'en-tête) tape dans la vraie case et vérifie
les gestes : Entrée sur « pert » ouvre Produits › Pertes, « hors » Réclamations › Hors produit, ↓ choisit, Échap
efface, « boite » trouve Boîte mail, « bûche » ouvre la recherche du haut avec le même texte.

La maquette (avant le code) : captures au banc (TF Buddy simulé, données fictives) ; l'après était posé dans le DOM par
`capturer.cjs`. Planche : `planche.png`.

## Ce qui existe déjà
- **Rechercher**, en haut à droite (module 14, `barre.js`) : cherche dans TF Buddy des clients, des offres, des tickets.
  Il ne trouve pas les pages du dashboard. La case du rail n'en fait donc pas un doublon.
- La fenêtre des paramètres (la roue) a sa propre recherche, limitée aux réglages.

## Proposé
- Une case « Aller à une page… » au-dessus de Boîte mail.
- Quelques lettres : les pages et les onglets dont un mot commence par elles (sans les accents), même dans un groupe
  fermé, la page parente en gris à droite (« Pertes · Produits »). Entrée ouvre le premier, Échap vide la case.
- Toujours en dernière ligne : « Chercher « … » dans TF Buddy », qui ouvre la recherche du haut avec le même texte.
- Rien n'est lu au serveur : la liste vient du rail et des onglets de chaque page.
- Pas au téléphone : il a son rond « Plus ».

## Décidé
La place au-dessus de Boîte mail, les onglets aussi, la ligne « Chercher dans TF Buddy » : tout ce qui était proposé.
Dans le code, l'ordre des lignes est celui du rail (ce qui commence par le texte d'abord, les pages avant les onglets) :
« per » donne Période (Rapports), Périodes, Pertes (Produits). Huit lignes au plus.
