# Rail : une recherche des pages — maquette (04/12/2026)

Demande de Sam, le 04/12/2026, sur une capture du rail : « rajouter une search box ».

**Statut : maquette, à valider.** Rien n'est codé. Captures au banc (TF Buddy simulé, données fictives) ; l'après est
posé dans le DOM par `capturer.cjs`, le code du dashboard n'est pas touché. Planche : `planche.png`.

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

## À valider
1. La place : au-dessus de Boîte mail (proposé), ou sous le logo.
2. Les onglets aussi (Pertes, Corrections, Émises…), ou les pages seules.
3. La ligne « Chercher dans TF Buddy » : oui (proposé), ou non.
