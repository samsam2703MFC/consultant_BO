# Rapports › Efficacité : les données manquantes

## Demande de Sam

05/12/2026, « fix all the missing datas ». Sa capture : dashboard › Rapports › Efficacité
(`?vue=rapports&rp=efficacite`), Halle, de janvier à décembre 2026. Il a surligné :

- « L'an dernier » vide sur toutes les lignes ;
- « Webshop » qui affiche « 16 · 0 » / « 198 € » ;
- « Matière », « Pertes » et « Résultat » vides partout, sauf janvier : « −20 000 € » en rouge, alors que janvier n'a
  aucune vente.

## Aujourd'hui (`avant.png`)

L'écran reprend tel quel le résumé mensuel de TF Buddy (`GET /shops/{s}/statistics/monthly-summary`, la période et la
même période un an plus tôt) :

- serveur : `panel/src/rapports_tfb.php`, `ep_rapports_efficacite` et `rptMoisVentes` ;
- écran : `panel/public/dashboard/rapports.js`, `pageEfficacite`.

Pour Halle (lecture de la session principale, `reel-marge/constat.md`), TF Buddy rend :

- `material_cost`, `net_income` et `profit_margin` à null de février à décembre (coût de recette incomplet). Les clés
  `waste_cost*` sont même absentes. L'écran affiche donc « — » partout.
- 2025 : douze mois à 0. Halle vend depuis février 2026, d'où la colonne « L'an dernier » entièrement vide.
- Janvier 2026 : aucune vente, mais `net_income` = −20 000 (les frais fixes, `shop_cost`). L'écran montre une ligne
  « 0 € » suivie de « −20 000 € ».
- Webshop : l'écran écrit `retraits · livraisons` sans légende, d'où « 16 · 0 ».
- En passant : « 1 clients » sous le B2B.

Au banc, le « cas de Halle » (`rapports_sim.php`, données fictives) reproduit cette situation. Sur l'image, le serveur et
l'écran sont ceux d'aujourd'hui (refaite sur `ed3b40922` : identique au pixel près à celle d'avant Ventes et marge).

## Proposé (`apres.png`), selon les choix de Sam du 05/12/2026

Même cadre, mêmes données. Les chiffres sont ceux que calcule le prototype ci-dessous ; ils ne sont pas retouchés à la
main. Ce sont les choix tranchés par Sam : pas de résultat estimé par le cockpit, rien de gardé au cockpit, le reste tel
que proposé.

- **Matière** : quand TF Buddy ne la donne pas, le cockpit la calcule mois par mois à partir de
  `GET /shops/{s}/statistics/sales/product-category-groups?date_from=AAAA-MM-01&date_to=fin du mois` (aujourd'hui pour
  le mois en cours).
  - Calcul : Σ `total_cost` ÷ Σ `sales_net`, sur les seules lignes au coût connu (ni `cost_unknown`, ni
    `margin_status` COST_INCOMPLETE, `total_cost` numérique).
  - Sous le pourcentage : « 17 % sans coût » au banc, la part du CA hors TVA dont le produit n'a pas de coût de recette.
    Elle s'affiche à partir de 0,5 %.
  - Au survol : « Coût des recettes ÷ CA hors TVA des produits au coût connu (83 % du CA hors TVA). »
- **Pertes** : le coût des recettes jetées, lu dans `GET /shops/{s}/products/waste?date_from=&date_to=`, dans
  `period_summary.total_recipe_waste_gross` (TTC) et nulle part ailleurs. Sans ce champ, les pertes restent « — ».
  - Affichage : la part du CA TTC (comme le personnel et comme TF Buddy), puis le montant en € dessous.
  - 0 € : « rien déclaré », en gris.
  - La fiche du magasin que contient cette réponse (mot de passe de la boîte, IBAN) ne sort pas de `rptPertesDe` et
    n'est ni gardée ni journalisée. Un test le vérifie.
- **Résultat** : celui de TF Buddy, ou « — » (au survol : « TF Buddy ne donne pas le résultat de ce mois. ») partout
  où `net_income` est null. Le cockpit ne l'estime pas.
- **Un mois sans vente** : la ligne grise « pas de ventes ». Plus de « 0 € », plus de « −20 000 € ».
- **L'an dernier** : quand la période d'un an plus tôt n'a aucune vente, la colonne est masquée et le résumé finit par
  « Pas de ventes en 2025 à comparer. »
- **Webshop** : « 17 retraits » puis le montant dessous. Les livraisons n'apparaissent que s'il y en a
  (« 2 livraisons »). Au total : « 193 retraits » et le montant.
- **Total** : matière, personnel, webshop et pertes (avec le montant) sont remplis. Le résultat total reste « — » tant
  que TF Buddy n'a pas celui de chaque mois. Le résumé ajoute « matière 29,3 %, pertes 1,9 % ».
- **Note sous le tableau** : « Le résumé mensuel de TF Buddy ; sous le CA, l'écart au mois d'avant ; sous le panier, les
  articles par ticket. Matière en part du CA hors TVA, personnel et pertes en part du CA TTC. Quand TF Buddy ne les donne
  pas, le cockpit calcule la matière sur les produits au coût connu et les pertes au coût des recettes jetées. Le
  résultat et la marge nette sont ceux de TF Buddy. La position face aux objectifs est dans l'onglet Objectifs. »
- « 1 client » au singulier.
- **Valorisation** : inchangée, sur le résultat de TF Buddy.

## À coder

Le prototype est prêt et essayé au banc :
`/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad/dem-tmp/q2/prototype-v2.diff`. Il
s'applique avec `git apply` sur `ed3b40922` (Ventes et marge compris, rien n'en est retiré).

- `panel/src/rapports_tfb.php` :
  - nouvelles fonctions `rptMatiereDe`, `rptPertesDe`, `rptBornesMois`, `rptComplements` (les lectures de front, par
    `achParallele`, 40 s) et `rptCompleter` (matière et pertes seulement, jamais le résultat) ;
  - `rptMoisVentes` porte aussi `matiereMontant` et `personnelMontant` (pour les totaux) ;
  - `ep_rapports_efficacite` : un mois sans vente devient vide ; ajout de `n1Ventes` et des totaux matière, personnel,
    webshop et pertes en €.
- `panel/public/dashboard/rapports.js`, `pageEfficacite` : les colonnes ci-dessus, la colonne N-1 conditionnelle, la
  note.
- **Routes de TF Buddy**, en lecture seule (GET), avec le compte du magasin d'abord puis celui du cockpit, comme toutes
  les lectures `achParallele` / `tfaParallele` :
  - `statistics/sales/product-category-groups` : un mois, seulement quand TF Buddy n'a pas la matière ;
  - `products/waste` : un mois, seulement quand il n'a pas les pertes.

  Pour Halle, une année entière fait au plus 2 × 11 lectures à chaque ouverture, faites 4 par 4. Rien n'est gardé au
  cockpit et rien ne s'écrit dans TF Buddy.
- **Banc** (`panel/docs/maquettes/clients-panel/banc/`) :
  - le « cas de Halle », activé par `GET /banc/rapports-halle?on=1` et désactivé par `?on=0` (`bancRptHalle`,
    `bancRptMoisHalle`, `bancRptPertes`) ;
  - `produits_sim.php` laisse les pertes par mois au cas de Halle ;
  - la matière se lit dans la route `product-category-groups` simulée de Ventes et marge (`bancRptMargeLignes`).

  Hors de ce cas, rien ne change pour les autres captures.

## Tests

- `php panel/bin/tests_rapports.php` : 173 ok, 0 KO (155 sur `ed3b40922`). Les 18 vérifications ajoutées couvrent :
  - la matière sur les lignes au coût connu et la part sans coût ;
  - les pertes en part du CA TTC, « rien déclaré », et `period_summary` seul ;
  - le résultat jamais estimé (null tant que TF Buddy ne le donne pas) ;
  - un mois sans vente ; `n1Ventes` ;
  - la fiche du magasin (leurres) qui ne sort pas ;
  - rien d'écrit au cockpit, et tout relu à chaque ouverture ;
  - TF Buddy muet : « — » ;
  - les lectures faites (pas janvier, pas un mois complet) ;
  - à l'écran : « retraits », « à comparer », « rien déclaré », « 1 client ».

  Un test existant change : la matière manquante de février y est maintenant lue par produit.
- `php shared/bin/tests_noms_globaux.php` et `php shared/bin/test_chargement.php` : verts. Tous les
  `panel/bin/tests_*.php` (sauf `tests_boite_pilote`) sont verts sur `ed3b40922` avec le prototype.
- Au banc : `capturer.cjs`. `ETAPE=avant` tourne sur le code d'aujourd'hui, `ETAPE=apres` sur le prototype appliqué.
  Aucune erreur de page dans les deux cas. La réponse de la route ne contient ni « LEURRE » ni « iban ».

## Incertain

- **La réponse réelle de `products/waste`** : la session principale l'a lue sur Halle pour novembre.
  `period_summary.total_recipe_waste_gross` y est rempli (662,48 €), et `net_turnover` aussi. Restent non vérifiés : que
  `date_to` est inclusif, et que le compte du magasin y a accès (le cockpit relit sinon avec son propre compte).
- **La part sans coût de Halle** semble monter en octobre et en novembre (`unknown_line_count` : 2 347 sur 11 605 lignes,
  contre environ 300 avant). La matière de ces mois porte alors sur une part plus petite du CA ; la ligne
  « x % sans coût » le dira.

## Tranché par Sam (05/12/2026)

1. Résultat : « — » tant que TF Buddy ne le donne pas, pas de résultat estimé par le cockpit.
2. Rien de gardé au cockpit : TF Buddy est relu à chaque ouverture, en parallèle, pour les seuls mois qui manquent.
3. Le reste tel que proposé : matière calculée (« x % sans coût »), pertes, « L'an dernier » masqué, « N retraits »,
   « 1 client ».
