# Vendre › Concurrence — mode d'emploi

La page du dashboard magasin, telle qu'elle est codée depuis le 29/12/2026 (PR #804). Elle compare les prix du magasin à
ceux relevés chez ses concurrents dans TF Buddy. Le code : `panel/src/concurrence_tfb.php` (le calcul, les photos, l'A4),
`panel/public/dashboard/dashboard.js` (`rendConcurrence`), `concurrents_tfb.php` et `concurrents.js` (le tiroir
« Concurrents »).

## Lire la liste

Une ligne par produit du magasin qui a au moins un prix de concurrent, le plus vendu du réseau (3 derniers mois) d'abord.

| Colonne | Ce qu'elle dit |
|---|---|
| Nous | notre prix |
| Milieu | la médiane des enseignes |
| Écart | notre prix face au milieu : en or au-dessus de + 5 %, en vert en dessous de − 5 % |
| Rang | notre place parmi les enseignes, 1 = le moins cher |
| Position | un point par enseigne, notre prix en trait bordeaux |
| Min. · Chez | le prix le plus bas, et l'enseigne |

- Les onglets : « Tous », puis un par rayon qui a des prix (Sandwiches, Salades, Plats, Boulangerie, Pâtisserie, Autres),
  puis « Cougnou » et « Galette ».
- « Un produit… » cherche dans tous les produits du magasin, même ceux sans prix relevé.
- Sous la liste, « Les concurrents du magasin, par code postal » se déplie d'un clic.

## Quels prix comptent

- Un prix par enseigne : le dernier vu, promo comprise.
- Les supermarchés ne comptent pas.
- Un prix de plus de 3 ans reste affiché, en gris, sans compter.
- Un prix rattaché à un de nos produits dans TF Buddy ne compte que pour ce produit. Un prix non rattaché est reconnu à son
  nom. Si deux produits du magasin portent le même nom, seul le rattachement compte.

## Ouvrir un produit

Un clic sur une ligne l'ouvre à droite de la liste : nos chiffres, les photos, puis chaque enseigne avec son prix, son
poids et le mois du relevé, notre magasin à sa place.

- **Corriger un prix** : cliquer dessus. Il s'ouvre dans le tiroir « Concurrents ».
- **« + Relevé »** : poser un prix vu chez un concurrent. Il part dans TF Buddy, daté du jour, rattaché au produit ouvert.
- **« … prix proches »** : les relevés au nom voisin, qui ne comptent pas. Cliquer sur le prix pour le corriger.
- **« + Photo »** : choisir l'enseigne (ou notre magasin), puis « Choisir la photo » (JPEG, PNG ou WebP). Une photo par
  produit et par enseigne : la nouvelle remplace l'ancienne. « Retirer » l'enlève.

Notre photo est celle de la recette dans TF Buddy, sauf si on en ajoute une ici. Les photos ajoutées restent au cockpit,
elles ne partent pas dans TF Buddy. Ajouter ou retirer une photo demande le compte TF Buddy du magasin.

## Cougnou et galette des rois

Ils se comparent dans leur onglet : le cougnou au kilo, la galette ramenée à notre diamètre, à surface égale. À droite :
notre prix, le milieu, l'écart, le rang, et « À faire ». Un relevé sans poids ou sans diamètre et ceux des supermarchés
restent affichés, sans compter dans le milieu ni dans le rang.

## Imprimer

« PDF A4 » sort le tableau de l'onglet ouvert (« Tous » : tous les rayons). Pas de PDF pour Cougnou et Galette.

## Au téléphone

La page est dans « Plus ». La liste garde Nous, Écart et Rang ; toucher un produit ouvre sa fiche, « ‹ » ramène à la liste.
« + Relevé » et « + Photo » sont dans la fiche. La recherche, « Concurrents », « PDF A4 » et la liste par code postal ne
sont qu'à l'ordinateur.

## Ce qui a disparu le 29/12/2026

- « Top 10 réseau » et son verdict (« au-dessus », « en dessous », « au prix du marché ») : la liste entière les remplace.
- Le résumé « À corriger », l'échelle par type d'enseigne et la médiane des supermarchés.
- Le bouton « Prix comparés » : c'est un onglet du tiroir « Concurrents » (avant : « Gérer les concurrents »).
