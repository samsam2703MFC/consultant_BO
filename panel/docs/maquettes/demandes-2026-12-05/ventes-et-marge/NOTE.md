# Rapports › Ventes et marge : le document refait, et l'écran

**Recommandation : B** (le document composé, plus le résumé et les catégories à l'écran). Prototype prêt :
`$SCR/dem-tmp/q1/prototype.diff` (`SCR=/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad`).

## Demande de Sam

05/12/2026 : « refaire l'ux et fix les datas », sur Les chiffres › Rapports › Ventes et marge (`?vue=rapports&rp=marge`),
bouton « Ventes et marge (PDF) ». Sa capture montre l'aperçu avec « Ventes-et-marge_2026-12-01_2026-12-05.pdf · original
TF Buddy » : le PDF de TF Buddy servi tel quel, avec « 262145 » collé à chaque nombre, « financial_summary », la ligne
« NET · LEGACY_RECIPE_COST: 0 · MANUFACTURING_COST_SNAPSHOT… », coût, marge et marge % du résumé vides, des % à 8 décimales,
des produits sans coût gardés dans les totaux.

## Aujourd'hui

- Écran (`ecran-avant.png`) : `panel/public/dashboard/rapports.js`, `pageMarge` : la période, deux boutons, un texte.
  `fichier()` ouvre le PDF dans l'aperçu (`DashDoc.ouvrir`, `original: false`).
- Serveur : `panel/src/rapports_tfb.php`, `ep_rapports_document` → `rptFichierDe` (`marge-pdf`, `marge-csv`) → `dmOriginal`
  (le PDF de `GET /shops/{s}/reports/sales/marge`, tel quel) ou `rptCsvLu` (`…/marge/csv`, qui rend 401 `INVALID_TOKEN`
  par le proxy, constat du 05/12).
- `avant.png` : **reconstruction**. Le banc servait une page vide (« Banc TF Buddy : rapport marge ») et le PDF réel ne
  peut pas entrer dans le dépôt. Le banc du prototype (`rapports_sim.php`, `bancRptMargeOriginal`) refait les défauts
  décrits ci-dessus sur les mêmes données fictives que l'après. La fenêtre d'aperçu (titre, nom, boutons) est celle du
  vrai code, d'aujourd'hui ; seule la page du PDF est posée en image (pdftoppm), Chromium sans tête n'affichant pas un PDF.

## Proposé

**A et B, le PDF** (`apres-A.png`) : `Ventes et marge` au gabarit des documents (version A, Gotham, `doc_magasin.php`),
composé depuis `GET /shops/{s}/statistics/sales/product-category-groups?date_from=&date_to=` (une ligne par produit ;
le CA HT de l'original est son `sales_net`, même source).

- Tuiles : **CA HT** · **Coût matière** (« sur 5 221,41 € de CA » si une partie est au coût inconnu) · **Marge** ·
  **Marge %** · **Coût inconnu** (le CA de ces produits, en ocre ; « 17,5 % du CA · 9 produits »).
- Puis par groupe (titre), catégorie (ligne de groupe) et produit : Qté, CA HT, Coût, Marge, Marge %, et une ligne
  « Total <groupe> ». Groupes, catégories, produits du plus gros CA au plus petit.
- Règle : CA HT = `sales_net` ; coût = `total_cost` ; marge = CA − coût ; marge % = marge ÷ CA. Chaque ligne arrondie au
  cent, les totaux sont la somme des lignes (le document s'additionne) ; % à une décimale. Un produit au **coût inconnu**
  (`cost_unknown` = 1, `margin_status` COST_INCOMPLETE, ou un coût de 0) affiche « coût inconnu », « — », « — » : son CA
  et sa quantité comptent, il sort du coût et de la marge ; coût, marge et marge % d'un total ne portent que sur les
  produits au coût connu. C'est la règle de l'Analyse (`apCondense`).
- Une note en pied : « Coût, marge et marge % sur les seuls produits au coût connu ; un produit au coût inconnu compte dans
  le CA, pas dans la marge. Montants hors TVA. Ventes de TF Buddy lues le 05/12/2026 à 14:51. »
- Nom : `Ventes-et-marge_Gosselies_2026-12-01_2026-12-05.pdf`. « Original TF Buddy » dans l'aperçu ouvre le PDF de TF
  Buddy (`original=1`), téléchargé sous le même nom suffixé `_TF-Buddy` (règle A2 de l'audit). Si TF Buddy ne rend pas
  les ventes, l'original est servi et l'aperçu le dit (« · original TF Buddy »), comme pour les autres pièces.
- **CSV** : je propose de le recomposer depuis les mêmes données (simple : `dmCsv`, une ligne par produit, `Groupe ;
  Catégorie ; Produit ; Quantité ; CA HT ; Coût matière ; Marge ; Marge % ; Coût connu`, vide et « non » pour un coût
  inconnu). Le CSV de TF Buddy reste lisible par `original=1`, sans bouton à l'écran. **À trancher par Sam** : garder le
  CSV de TF Buddy tel quel (il partage les défauts de son PDF, et le proxy le refuse) ou le recomposer.

**B, l'écran** (`apres-B.png`) : la période et les raccourcis dans la tête ; une barre « Du mardi 1 décembre 2026 au
samedi 5 décembre 2026 · 5 jours » avec les deux boutons ; les mêmes cinq chiffres (`.kpi-row` du design system, l'ocre
pour le coût inconnu) ; un tableau par groupe (en petites capitales grises) et catégorie : Qté, CA HT, Coût, Marge,
Marge %, Coût inconnu (le CA, en ocre, ou « — ») ; une ligne : « Coût, marge et marge % sur les seuls produits au coût
connu ; « coût inconnu » : le CA des autres. Hors TVA. Le détail par produit est dans le PDF. » Pas de badge, pas de
bande ; l'état par la couleur du texte.

**A** : le PDF seul, l'onglet ne change pas. Je recommande **B** : le chiffre se lit sans ouvrir de fichier, et la part
au coût inconnu se voit là où on choisit la période.

## À coder (le prototype, `prototype.diff`)

- `panel/src/rapports_tfb.php` : `rptMargeTotal`, `rptMargeDe`, `rptMargeLue` (`achLire` : le compte du magasin, puis le
  cockpit ; délai `RPT_DELAI_MARGE` 60 s), `ep_rapports_marge` (route `GET /dashboard/rapports/marge?du=&au=`, ajoutée à
  `rptRoute`), `rptDocMarge`, `rptMargePeriode`, `rptMargeCsv` ; `ep_rapports_document` compose `marge-pdf` et
  `marge-csv` sauf `original=1`. Le bloc de tête du fichier dit l'exception.
- `panel/public/dashboard/rapports.js` : `R.marge`, `charger` (onglet marge), `pageMarge`, `chiffresMarge` ;
  `original: type === 'marge-pdf'` dans `fichier()` ; les raccourcis et les dates relisent. `rapports.css` : `.rpt-kpis`,
  `.rpt-grp`, `.rpt-cat`.
- TF Buddy : **lecture seule**, `GET /shops/{s}/statistics/sales/product-category-groups` (déjà lue par l'Analyse et le
  consultant) ; l'original `GET /shops/{s}/reports/sales/marge` inchangé. Rien n'est écrit, rien n'est gardé au cockpit.
- Banc : `rapports_sim.php` : la route `product-category-groups` (catalogue fictif, forme réelle : chaînes, 17 et 8
  décimales, COST_INCOMPLETE avec coût partiel ou 0, un coût 0 dit COMPLETE, un COMPLETE_REFERENCE) et l'original
  reconstruit.

## Tests

- `php panel/bin/tests_rapports.php` : 155 ok (13 nouveaux : la règle du coût inconnu, les totaux, l'ordre, les arrondis,
  une réponse illisible, le document sans « 262145 » ni « financial_summary » ni « LEGACY », l'écran lu avec le compte du
  magasin, la période refusée sans lecture, TF Buddy muet → 502, l'original à côté dans `rapports.js`).
- `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`, `tests_rapport_transferts.php`,
  `tests_documents_police.php` : passent.
- Au banc : `capturer.cjs` (en tête : comment lancer les deux bancs) ; aucune erreur de page.

## Incertain

- L'original réel n'a pas été recopié : `avant.png` en est une reconstruction d'après le constat de la session principale.
- La période longue (jusqu'à 366 jours) : le temps de réponse réel de `product-category-groups` sur un an n'est pas mesuré.
- `COMPLETE_REFERENCE` (coût tiré d'un prix de référence) est compté comme connu ; les lignes de portions
  (`product_portion_label`) sont nommées « Produit · portion » mais n'ont pas été vues en lignes séparées dans le réel.
- Deux marges dans le dashboard : l'Analyse calcule CA HT − pièces × coût de la recette du jour (`products/available`) ;
  ce document prend le `total_cost` de TF Buddy pour la période. Les chiffres peuvent différer d'une page à l'autre.
- Le CA HT est celui des ventes par produit, pas le Z (corrections) : il peut s'écarter du CA du rapport du jour.
- wkhtmltopdf peut laisser un titre de groupe seul en bas de page (le gabarit n'a pas de « garder avec la suite »).
