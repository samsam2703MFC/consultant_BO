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
l'écran sont ceux d'aujourd'hui.

## Proposé (`apres.png`)

Même cadre, mêmes données. Les chiffres sont ceux que calcule le prototype ci-dessous ; ils ne sont pas retouchés à la
main.

- **Matière** : quand TF Buddy ne la donne pas, le cockpit la calcule mois par mois à partir de
  `GET /shops/{s}/statistics/sales/product-category-groups?date_from=AAAA-MM-01&date_to=fin du mois` (aujourd'hui pour
  le mois en cours).
  - Calcul : Σ `total_cost` ÷ Σ `sales_net`, sur les seules lignes au coût connu (ni `cost_unknown`, ni
    `margin_status` COST_INCOMPLETE, `total_cost` numérique).
  - Sous le pourcentage : « 9 % sans coût », la part du CA hors TVA dont le produit n'a pas de coût de recette. Elle
    s'affiche à partir de 0,5 %.
  - Au survol : « Coût des recettes ÷ CA hors TVA des produits au coût connu (91 % du CA hors TVA). »
- **Pertes** : le coût des recettes jetées, lu dans `GET /shops/{s}/products/waste?date_from=&date_to=` (champ
  `period_summary.total_recipe_waste_gross`, TTC ; à défaut, la somme des `recipe_waste_gross` des produits).
  - Affichage : la part du CA TTC (comme le personnel et comme TF Buddy), puis le montant en € dessous.
  - 0 € : « rien déclaré », en gris.
  - Rien d'autre n'est lu de cette réponse : la fiche du magasin qu'elle contient (mot de passe de la boîte, IBAN) ne
    sort pas de `rptPertesDe`, n'est ni gardée ni journalisée. Un test le vérifie.
- **Résultat** : il n'est calculé que quand tous les termes sont connus.
  - Formule : CA hors TVA − matière (sa part × CA hors TVA) − personnel (`employee_cost`) − frais du magasin
    (`shop_cost`) − pertes hors TVA (÷ 1,06, la règle de `consultant/src/invendus.php`). Le pourcentage dessous est la
    marge sur le CA hors TVA.
  - Sinon « — », avec la raison en petit et en gris : « trop de ventes sans coût » (moins de 80 % du CA hors TVA a un
    coût : octobre au banc, 23 % sans coût), « mois en cours » (les frais sont ceux du mois entier, les ventes celles
    de 5 jours), « matière inconnue », « personnel inconnu », « frais inconnus », « pertes pas lues ».
  - Ce que TF Buddy donne lui-même est gardé tel quel, et le cockpit ne relit rien pour ce mois.
- **Un mois sans vente** : la ligne grise « pas de ventes ». Plus de « 0 € », plus de « −20 000 € ».
- **L'an dernier** : quand la période d'un an plus tôt n'a aucune vente, la colonne est masquée et le résumé finit par
  « Pas de ventes en 2025 à comparer. »
- **Webshop** : « 17 retraits » puis le montant dessous. Les livraisons n'apparaissent que s'il y en a
  (« 2 livraisons »). Au total : « 193 retraits » et le montant.
- **Total** : matière, personnel, webshop et pertes (avec le montant) sont remplis. Le résultat total reste « — » dès
  qu'un mois n'a pas le sien. Le résumé ajoute « matière 33,6 %, pertes 1,9 % ».
- **Note sous le tableau**, quand le cockpit a calculé quelque chose : « Quand TF Buddy ne les donne pas, le cockpit les
  calcule : la matière sur les produits au coût connu, les pertes au coût des recettes jetées, le résultat = CA hors TVA
  − matière − personnel − frais du magasin − pertes. »
- « 1 client » au singulier.
- **Valorisation** : inchangée. Elle reste calculée sur le seul résultat de TF Buddy (voir « À trancher »).

## À coder

Le prototype est prêt et essayé au banc :
`/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad/dem-tmp/q2/prototype.diff`. Il s'applique
avec `git apply` sur `dem-q2`.

- `panel/src/rapports_tfb.php` :
  - nouvelles fonctions `rptMatiereDe`, `rptPertesDe`, `rptBornesMois`, `rptComplements` (les lectures de front, par
    `achParallele`, 40 s) et `rptCompleter` ;
  - `rptMoisVentes` porte aussi les montants : `matiereMontant`, `personnelMontant`, `fraisMontant` ;
  - `ep_rapports_efficacite` : un mois sans vente devient vide ; ajout de `n1Ventes` et des totaux matière, personnel,
    webshop et pertes en € ;
  - `rptValorisation` ne prend que `netSource` = « tfb » ;
  - nouvelles constantes `RPT_COUVERT_MIN` (80), `RPT_GARDE_MOIS` (12 h) et `RPT_TVA_ALIM` (1,06).
- `panel/public/dashboard/rapports.js`, `pageEfficacite` : les colonnes ci-dessus, la colonne N-1 conditionnelle, la
  note.
- **Routes de TF Buddy**, en lecture seule (GET), avec le compte du magasin d'abord puis celui du cockpit, comme toutes
  les lectures `achParallele` / `tfaParallele` :
  - `statistics/sales/product-category-groups` : un mois, seulement quand TF Buddy n'a pas la matière ;
  - `products/waste` : un mois, seulement quand il n'a pas les pertes.

  Pour Halle, une année entière fait au plus 2 × 11 lectures, faites 4 par 4 à la première ouverture. Ensuite, les mois
  clos sont gardés 12 h et le mois en cours seul est relu (2 lectures). Rien ne s'écrit dans TF Buddy.
- **Garde** : une clé par magasin et par mois clos dans `ceo_app_setting` (`rptEff:<shop>:<AAAA-MM>`,
  `{ts, mat: {net, netConnu, cout}, per: {brut}}`). Ce sont quelques nombres agrégés, ni lignes de produits ni fiche :
  c'est un cache, pas une donnée nouvelle. Il passe par `setting` / `settingEcrire`, protégés : si la base fait défaut,
  la page part quand même.
- **Banc** (`panel/docs/maquettes/clients-panel/banc/`) :
  - le « cas de Halle », activé par `GET /banc/rapports-halle?on=1` et désactivé par `?on=0` (`bancRptHalle`,
    `bancRptMoisHalle`, `bancRptPertes`) ;
  - une route `product-category-groups` simulée (`bancRptVentesProduits`) : 14 produits fictifs, dont 2 sans coût ;
  - `produits_sim.php` laisse les pertes par mois au cas de Halle.

  Hors de ce cas, rien ne change pour les autres captures.

## Tests

- `php panel/bin/tests_rapports.php` : 163 ok, 0 KO (143 avant). Les 20 vérifications ajoutées couvrent :
  - la matière sur les lignes au coût connu et la part sans coût ;
  - les pertes en part du CA TTC, et « rien déclaré » ;
  - le résultat calculé, et refusé sous 80 % de couverture ou pour le mois en cours ;
  - un mois sans vente ; `n1Ventes` ;
  - la valorisation sur le seul résultat de TF Buddy ;
  - la fiche du magasin (leurres) qui ne sort ni ne se garde ;
  - la garde de 12 h : relue sans nouvel appel, relue au-delà ;
  - TF Buddy muet : « — » avec sa raison, rien de gardé ;
  - les lectures faites (pas janvier, pas un mois complet) ;
  - à l'écran : « retraits », « à comparer », « rien déclaré », « 1 client ».

  Un test existant change : la matière manquante de février y est maintenant lue par produit.
- `php shared/bin/tests_noms_globaux.php` (aucun doublon) et `php shared/bin/test_chargement.php` : verts.
  `tests_assistant_rapports.php`, `tests_rapport_transferts.php` et `tests_produits.php` : verts.
- Au banc : `capturer.cjs`. `ETAPE=avant` tourne sur le code d'aujourd'hui, `ETAPE=apres` sur le prototype appliqué.
  Aucune erreur de page dans les deux cas. La réponse de la route ne contient ni « LEURRE » ni « iban ».

## Incertain

- **Rien n'a été lu dans le vrai TF Buddy.** La forme de `products/waste` vient du code du panel (`WasteRepository`,
  `WasteSummaryModel` : `data.period_summary.total_recipe_waste_gross`) et de celui du cockpit (`pdtPertes`). Une
  lecture réelle de Halle sur un mois (GET seulement) le confirmerait :
  - que `total_recipe_waste_gross` est bien rempli pour Halle ;
  - que `date_to` est inclusif ;
  - que la route ne rend pas 401 au compte du magasin.
- **Écart de CA HT entre deux sources.** La matière en % rapporte le coût au CA hors TVA de `product-category-groups`.
  En euros (pour le résultat), elle est appliquée au CA hors TVA du résumé (TTC − TVA ramenée, `rptMoisVentes`). Pour
  Halle en mars, les deux CA hors TVA diffèrent d'environ 0,5 % (45 793 € dans `cost_details.sale_price_net`, 46 020 €
  par la TVA ramenée).
- **Les pertes dans le résultat de TF Buddy.** On ne sait pas si son `net_income` les retire ; ici elles le sont (le
  tableau de bord du panel les montre comme un coût, comme les frais). On ne sait pas non plus si `shop_cost` est hors
  TVA.
- **Le seuil de 80 %** de CA au coût connu est un choix. Pour Halle, la part sans coût semble monter en octobre et en
  novembre (`unknown_line_count` : 2 347 sur 11 605 lignes, contre environ 300 avant). Le résultat de ces mois pourrait
  donc rester « — ».
- **Le cache n'a pas été essayé sur une vraie base** : `cockpit_test_q2` n'a pas la table `ceo_app_setting`. Il ne
  dépend que de `setting` / `settingEcrire`, déjà utilisés partout, et une base absente ne bloque pas la page.

## À trancher par Sam

1. **Le résultat estimé.** Est-ce qu'on l'affiche (recommandé, la formule est dite sous le tableau) ou est-ce qu'on s'en
   tient à matière et pertes, avec le résultat à « — » tant que TF Buddy ne le donne pas ?
2. **La valorisation** (« valeur estimée du magasin ») doit-elle prendre ce résultat estimé ? Aujourd'hui, elle dit
   qu'il lui faut « trois mois au résultat connu de TF Buddy ». Le prototype ne change rien.
3. **Le cache de 12 h** des mois clos : le garder (recommandé), ou relire à chaque ouverture (jusqu'à 22 lectures pour
   l'année).
