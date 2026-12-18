# Maquette : Ventes et marge, en Excel, filtré, jour par jour (18/12/2026)

Sam, 18/12/2026 : « récupérer en Excel un fichier entre deux dates trié par secteur, catégorie et produit », puis « rajouter
un rapport jour par jour (check box : pas une somme par catégorie et produit mais bien jour par jour, un en dessous de
l'autre, le détail des ventes), un check box avec ou sans prix et marge (les colonnes existantes), et un multi check box
(drop list) pour les secteurs, catégories, produits ; fais une maquette ».

Le point de départ : Les chiffres › Rapports › **Ventes et marge**. Il donne déjà deux dates, un PDF et un CSV (groupe ›
catégorie › produit, la somme de la période, trié par CA). Montants de ce dossier : FICTIFS (banc, `rapports_sim.php`).

## Les images

- `0-planche-avant-apres.png` (`planche.html`) : tout sur une page.
- `avant.png`, `apres.png` : l'onglet aujourd'hui, puis avec les choix (posés sur la vraie page, `capturer.cjs avant|apres`).
- `secteurs.png`, `produits.png` : une liste ouverte (`capturer.cjs secteurs|produits`).
- `excel.png` (`excel.html`) : les fichiers d'exemple, et les vrais `.xlsx` à côté, à ouvrir dans Excel (`generer.php`).
  - **A** : la somme de la période (comme le CSV), en Excel, avec le secteur.
  - **B** : ☑ Jour par jour, ☑ Prix et marge. Une ligne par produit et par jour, les jours l'un sous l'autre ; un 2e onglet,
    « Total par jour ».
  - **C** : ☑ Jour par jour, ☐ Prix et marge, filtré (un secteur, deux catégories) : les quantités seules.

## Ce que fait l'écran

1. **Trois listes à cocher** : Secteurs, Catégories, Produits. Chacune a une recherche, « Tout cocher » et « Tout décocher ».
   Elle ne montre que ce que la précédente laisse (les catégories des secteurs cochés, et ainsi de suite). Rien de coché :
   tout est pris. Les choix valent pour l'écran (chiffres et tableau) et pour les trois fichiers.
2. **Jour par jour** (décoché par défaut) : chaque jour l'un sous l'autre au lieu de la somme. Vaut pour le CSV et l'Excel ;
   le PDF reste la somme de la période.
3. **Prix et marge** (coché par défaut) : décoché, les colonnes CA HT, Coût matière, Marge, Marge % et Coût connu partent ;
   il reste les quantités.
4. **Excel** (.xlsx, l'action principale) à côté du PDF et du CSV. Tri : date, puis secteur (« Sans secteur » en dernier),
   catégorie, produit, dans l'ordre alphabétique. La rangée 2 du fichier dit la période et les choix. Le volet est figé et
   le filtre automatique est posé.

## D'où viennent les données

Tout se lit par l'API de TF Buddy : `statistics/sales/product-category-groups`, la route que l'onglet lit déjà. Chaque
ligne y porte `sector_name`, `group_name`, `category_name` et `product_name`. Jour par jour : un appel par jour
(`date_from = date_to = J`). Rien n'est gardé.

## À trancher avant le code

1. **Le secteur de TF Buddy est souvent vide.** À Gosselies, lu le 18/12/2026 sur le 15 et le 16 décembre, 56 lignes sur
   124 n'en ont pas (les boissons, par exemple). Elles iraient dans « Sans secteur ». Le groupe, lui, est toujours rempli.
   Recommandé : garder le secteur, ajouter le groupe en colonne (c'est fait dans la maquette), et faire compléter les
   secteurs dans TF Buddy.
2. **La durée du « jour par jour ».** Il faut un appel à TF Buddy par jour (jusqu'à 60 s chacun). Recommandé : 62 jours
   au plus, lus 4 à la fois ; au-delà, la case est grisée et l'écran le dit.
3. **Le PDF** reste la somme de la période (un PDF jour par jour serait très long). Il suit quand même les filtres.
4. **Le tableau de l'écran** suit les filtres et reste groupé par groupe et catégorie. Une autre option : le grouper par
   secteur.

## Ce que le code fera, une fois validé

- `panel/src/rapports_tfb.php` : un type `marge-xlsx` (par `xlsxClasseur`, `panel/src/xlsx.php`), les paramètres
  `secteurs`, `categories`, `produits` (listes), `jour` et `prix` pour `marge`, `marge-pdf`, `marge-csv` et `marge-xlsx`.
  Une vraie date Excel dans la colonne Date : un format `date` à ajouter à `xlsx.php`.
- `panel/public/dashboard/rapports.js` + `rapports.css` : les trois listes, les deux cases, le bouton.
- Le banc : des secteurs dans `rapports_sim.php`. Tests : `php panel/bin/tests_rapports.php`.
