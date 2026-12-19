# Maquette : Ventes et marge, en Excel, filtré, jour par jour (18/12/2026)

Sam, 18/12/2026 : « récupérer en Excel un fichier entre deux dates trié par secteur, catégorie et produit », puis « rajouter
un rapport jour par jour (check box : pas une somme par catégorie et produit mais bien jour par jour, un en dessous de
l'autre, le détail des ventes), un check box avec ou sans prix et marge (les colonnes existantes), et un multi check box
(drop list) pour les secteurs, catégories, produits ; fais une maquette », puis « rajoute les poubelles du jour si
encodées ».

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

## L'A4 en grand, pour l'atelier

Sam, 18/12/2026 : « faire aussi un print A4 PDF aux couleurs de la marque (écrit en grand) dans le fichier, car c'est pour
un atelier ». Un bouton « A4 en grand » à côté du PDF. La première version (bande Ruby, Vank, Abricot) est écartée. `generer-a4.php` → `a4-*.html`, `capturer-a4.cjs` → `a4-*.pdf` et
`a4-*-1.png`, `-2.png`.

- Puis (Sam, 18/12/2026) : « pas exagérer : fond blanc, logo, et font 20 % plus grand qu'un rapport ». C'est donc le
  gabarit des documents de gestion (DESIGN_SYSTEM §13.4, `doc_magasin.php`) : fond blanc, le logo, le filet Ruby sous
  l'en-tête, Gotham Light et Medium, le Ruby pour le total des pièces seulement. Tout le texte est 20 % plus grand que
  dans un rapport : 13,2 px au lieu de 11, les intitulés 10,2 au lieu de 8,5, le total 15,6 au lieu de 13.
- Il suit les mêmes choix que l'Excel. Jour par jour : une page par jour (`a4-atelier-jour-par-jour.pdf`, 4 pages).
  Sinon : la somme de la période. Prix et marge coché : une colonne CA HT, plus petite (`a4-periode-avec-prix.pdf`). La
  marge reste dans l'Excel : sur une feuille d'atelier, elle prendrait trop de place.
- Une page trop longue continue sur la suivante (« la suite page 2 › », « (suite) » au titre). Le total est sur la dernière
  page du jour. La maquette coupe à 24 lignes ; le code remplira chaque page jusqu'en bas.
- Le PDF passe par le moteur des documents du cockpit (`rapPdfRendu`, wkhtmltopdf), comme les autres documents composés.

## Les poubelles du jour

Sam, 18/12/2026 : « rajoute les poubelles du jour si encodées ».

- À côté des pièces vendues (« Quantité » devient **Vendus**), une colonne **Jetés** : les pertes que le magasin a encodées
  dans TF Buddy ce jour-là (péremption, casse, qualité, dégustation, autre ; toutes raisons ensemble). 0 : la case reste vide.
- **Un jour sans aucune perte encodée** n'est pas un jour à 0 jeté : l'Excel le dit « pas encodé » dans « Total par jour »,
  l'A4 écrit « — » et une ligne sous le titre. La rangée 2 du fichier dit quels jours sont encodés (« Pertes encodées le 14,
  15 et 17/12 ; rien d'encodé le 16/12 »). Dans la maquette, le 16/12 est ce jour-là.
- Avec « Prix et marge » : **Coût des jetés** (pièces jetées × coût matière d'une pièce ; vide si la recette n'a pas de
  coût). « Total par jour » ajoute **Jetés / vendus** (le `pct_waste_to_sold` de TF Buddy).
- **La marge reste celle des ventes** de TF Buddy : le coût des jetés est à côté, il n'est pas retiré.
- Un produit jeté mais pas vendu ce jour-là aura sa ligne, avec 0 vendu (la maquette n'en montre pas).
- La source : `GET /shops/{s}/products/waste?date_from=J&date_to=J`, un appel par jour (avec le jour par jour) ou un pour la
  période. **Cette réponse porte aussi la fiche du magasin (mot de passe de la boîte mail, banque) : seuls les chiffres
  sortent, par `pdtPertes` / `pdtPerte` (`panel/src/produits_tfb.php`)**, comme pour Produits › Pertes. Le rapprochement se
  fait sur le n° du produit.

## Ce que fait l'écran

1. **Trois listes à cocher** : Secteurs, Catégories, Produits. Chacune a une recherche, « Tout cocher » et « Tout décocher ».
   Elle ne montre que ce que la précédente laisse (les catégories des secteurs cochés, et ainsi de suite). Rien de coché :
   tout est pris. Les choix valent pour l'écran (chiffres et tableau) et pour les trois fichiers.
2. **Jour par jour** (décoché par défaut) : chaque jour l'un sous l'autre au lieu de la somme. Vaut pour le CSV et l'Excel ;
   le PDF reste la somme de la période.
3. **Prix et marge** (coché par défaut) : décoché, les colonnes CA HT, Coût matière, Marge, Marge % et Coût connu partent ;
   il reste les quantités.
4. **Excel** (.xlsx, l'action principale) et **A4 en grand** à côté du PDF et du CSV. Tri : date, puis secteur (« Sans secteur » en dernier),
   catégorie, produit, dans l'ordre alphabétique. La rangée 2 du fichier dit la période et les choix. Le volet est figé et
   le filtre automatique est posé.

## D'où viennent les données

Tout se lit par l'API de TF Buddy : `statistics/sales/product-category-groups`, la route que l'onglet lit déjà. Chaque
ligne y porte `sector_name`, `group_name`, `category_name` et `product_name`. Jour par jour : un appel par jour
(`date_from = date_to = J`). Rien n'est gardé.

## Tranché, puis codé (18/12/2026)

Sam, 18/12/2026 : « Coder avec les recos ». Les cinq points, tels que recommandés :

1. Le secteur de TF Buddy, « Sans secteur » quand il manque (en dernier dans la liste et dans les fichiers), et le groupe
   en colonne.
2. Jour par jour : 62 jours au plus (`RVF_JOURS_MAX`), une lecture des ventes et une des pertes par jour, 4 à la fois.
   Au-delà, la case est éteinte et dit « 62 jours au plus » (le détail au survol) ; le serveur refuse aussi (400).
3. Le PDF reste la somme de la période ; il suit les choix (ils sont écrits en tête).
4. Le tableau de l'écran suit les choix, groupé par groupe et catégorie.
5. Les jetés dans les fichiers seulement (Excel, CSV, A4).

## Le code

- `panel/src/rapport_ventes_fichiers.php` (préfixe `rvf`) : les choix (`choix` en JSON : `{s: [secteurs], c: [catégories],
  p: [n° de produits]}`), la lecture (`rvfDonnees`), l'Excel, le CSV et l'A4. Des pertes (`products/waste`), seuls le n°,
  le nom, la catégorie et les pièces jetées sont lus : la réponse porte la fiche du magasin.
- `panel/src/rapports_tfb.php` : `GET /dashboard/rapports/marge` rend en plus `produits` (à plat) et `joursMax` ;
  `…/document?type=marge-xlsx | marge-a4` (nouveaux), `marge-csv` (les colonnes de l'Excel), `marge-pdf` (filtré), avec
  `du`, `au`, `choix`, `jour`, `prix`. Un onglet pas rechargé : tout, la somme, avec les prix.
- `panel/src/xlsx.php` : le format `date` (jj/mm/aaaa). `panel/src/doc_magasin.php` : `dmDoc` prend une feuille de plus (`css`).
- `panel/public/dashboard/rapports.js` + `rapports.css` : la carte des choix, filtrée et recomptée dans le navigateur.
- Le banc : des secteurs et des pertes par jour (`rapports_sim.php`, `bancRptPertesJour`, un jour sur sept sans perte encodée,
  un « Pain d'épices » jeté sans être vendu).

Les captures du code : `code-1-ecran.png` … `code-5-62-jours.png` (`capturer-code.cjs`, qui vérifie aussi les gestes et sort
en code 1 si l'un rate), `code-6-a4-jour.png`, `code-7-a4-pas-encode.png` (l'A4, jour par jour, sans prix, trois catégories).
Tests : `php panel/bin/tests_rapports.php`.
