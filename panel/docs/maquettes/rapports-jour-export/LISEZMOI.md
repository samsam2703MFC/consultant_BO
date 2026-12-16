# Rapports › Jour : l'export complet du jour (maquette)

**Statut : validée et codée le 16/12/2026** (Sam : « Fais la maquette du point 4, Rapports › Jour », puis « Coder avec les recos » :
les trois recommandations ci-dessous). Écran codé : `code-jour.png` (après un clic, le fichier téléchargé), `code-aujourdhui-jour.png`. C'est le point 4 de la
maquette `../export-ventes-jour/` : le même fichier que l'e-mail du matin, à télécharger depuis Les chiffres › Rapports › Jour.

Planche : `0-planche-avant-apres.png` (avant, après, aujourd'hui, et ce qui se télécharge).

## Ce qui change à l'écran

- Dans la barre des fichiers du Jour, un bouton de plus, **« Export complet (Excel) »**, juste après « Rapport du jour (PDF) ».
  Il télécharge le fichier du jour choisi, `Ventes-<magasin>-<jour>.xlsx`, avec les huit onglets de l'e-mail du matin :
  Résumé, Tickets, Lignes, Par vendeuse, Par heure, Par produit, Par client, Mouvements de caisse.
- La phrase de la barre devient : « Les rapports de TF Buddy, tels quels, et l'export complet du jour (Excel, 8 onglets). »
- **Aujourd'hui**, le bouton est éteint et la phrase dit : « L'export complet de ce jour se télécharge demain : la journée
  n'est pas finie. »
- Rien d'autre ne bouge. Le Mois, la Période et les autres onglets restent comme ils sont.

## Ce que le code fera (pas d'effet visible)

- Une route `GET /dashboard/rapports/export-jour?shop=&date=` dans Rapports, **sans le verrou de la boîte mail** :
  télécharger un rapport ne demande pas la boîte, comme les autres fichiers de Rapports. Elle reprend la fabrique de l'export
  (`evjLire`, `evjFichiers` de `src/export_ventes.php`) : même lecture de TF Buddy par son API, même fichier, rien de gardé.
- Le jour : passé et dans l'année écoulée (`evjJourDemande`) ; sinon 422, et l'écran le dit.
- Le téléchargement suit celui des CSV de la page (le bouton « travaille » pendant la lecture, quelques secondes).

## À décider

1. La place du bouton, juste après le rapport PDF, et son nom « Export complet (Excel) » : oui ?
2. Le CSV des lignes aussi sur cet écran ? **Recommandation : non.** Le CSV des ventes de TF Buddy y est déjà ; le CSV des
   lignes reste une option de l'e-mail du matin.
3. Aujourd'hui : bouton éteint jusqu'à demain ? **Recommandation : oui.** L'autre voie serait le fichier de la journée en
   cours, à l'heure du clic, mais il ne serait pas rapproché du rapport de caisse (Z).

## Captures

`node panel/docs/maquettes/rapports-jour-export/capturer.cjs avant|apres|aujourdhui|planche`, le site assemblé servi sur
127.0.0.1:8098. Toutes les réponses sont fictives (`resume.json` de `../export-ventes-jour/`) ; rien n'est lu en ligne.
