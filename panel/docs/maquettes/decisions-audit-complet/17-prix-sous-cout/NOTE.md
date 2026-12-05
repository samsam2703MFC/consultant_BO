# 17 · Vendre › Produits (Tarifs, fiche produit) : un prix sous le coût de la recette

**Décision de Sam.** `| 17 | 5 | reste d'A2, prix sous le coût de recette | oui : « marge négative : −X € par pièce » et une case à cocher avant « Adapter » |`

**Aujourd'hui** (`avant.png`, `avant-fiche.png`). Deux écrans écrivent un prix, par le même écrivain et le même aperçu
(`pxpEcrire`, `panel/src/prix_produit.php:248` ; le plan `pxpPlanTtc` `:129`, le texte `pxpTexte` `:181`) : Produits ›
Tarifs (`apercuLigne`, `panel/public/dashboard/produits.js:180`, « OK » puis « Confirmer ce prix ») et la fiche produit,
Recette & marge (`ficheAdapter`, `panel/public/dashboard/dashboard.js:9647`, « Adapter mon prix de vente » puis
« Confirmer ce prix »). Le plancher refuse un prix sous la moitié du prix en caisse (`PXP_PLANCHER`, `:35`, gardé par
Sam). Au-dessus du plancher, l'aperçu ne dit rien d'un prix sous le coût : au banc, la « Baguette Tradition » (2,50 € en
caisse, coût 1,51 € TTC, 1,42 € hors TVA) à 1,40 € TTC (1,32 € hors TVA) : « En caisse : 2,50 € → 1,40 € TTC, soit
1,32 € hors TVA · maximum du réseau 2,50 €. », et « Confirmer ce prix » est allumé. La fiche montre bien « × 0,93, sous
le coût acceptable » plus haut, mais l'aperçu, lui, se tait.

**Proposé** (`apres.png`, `apres-fiche.png`). Sous la phrase de l'aperçu, une ligne :
- « **marge négative : −0,10 € par pièce** » en bordeaux (l'encre « à traiter » de la page : `.cai-ko` dans Tarifs,
  `--stop` dans la fiche ; pas de badge) ; « par portion » pour une portion ;
- à côté, une case « **Je vends ce produit à perte** » (« cette portion ») ; « Confirmer ce prix » reste éteint tant
  qu'elle n'est pas cochée ; cochée, il s'allume (vérifié par `capturer.cjs`, sans cliquer : rien n'est écrit) ;
- la perte : (coût de la recette TTC − prix écrit TTC ÷ part) ÷ (1 + TVA), hors TVA comme le reste de la fiche, au
  centime ; à partir de 0,01 € ;
- rien quand le prix couvre le coût (1,60 € : rien), quand le coût n'est pas complet (« Lunch », coût inconnu : rien,
  on ne dit pas une perte qu'on ne sait pas), ni sous le plancher (1,20 € : refusé, comme aujourd'hui).
- Le bouton s'appelle « Confirmer ce prix » dans les deux écrans : la case est avant lui (la décision dit « avant
  Adapter », le nom de la fiche).

**À coder.**
- `panel/src/prix_produit.php` : `pxpCible` (`:100`) garde le coût de la recette et son état, lus sur la ligne de
  `products/available` déjà lue par `pxpLigneLue` (`:203`), par `pdtCout` (`panel/src/produits_tfb.php:129`) ; pour une
  portion, le coût de la portion. `pxpPlanTtc` rend `perte` (null sans coût complet). `pxpEcrire` : sans `aPerte: true`
  dans le corps, une écriture dont `perte` > 0 répond 409 « marge négative : … ; cochez la case pour confirmer », et rien
  n'est envoyé. Les deux routes (`/dashboard/produits/{prix|portion}`, `produits_tfb.php:1078` ; `/analyse/produits/prix`,
  `:307`) passent `aPerte`.
- `produits.js` (Tarifs) et `dashboard.js` (`ficheAdapter`, `ficheAdapterAgir` `:9674`) : la ligne, la case, le bouton
  éteint, `aPerte` dans l'écriture ; deux règles de CSS, sans couleur neuve. Les remplacements sont écrits dans
  `capturer.cjs` (`proposerTarifs`, `proposerFiche`, `CSS_PROPOSE`).
- TF Buddy : aucune lecture de plus (le coût est sur la ligne déjà lue), la même écriture qu'aujourd'hui, avec le compte
  du magasin seul (`tfaEcrireMagasin`). Rien de gardé au cockpit.

**Tests.** `panel/bin/tests_prix_produit.php` : `perte` à 1,40 € = 0,10 € ; nulle à 1,60 €, sans coût, avec un coût
partiel ; une portion ; l'écriture sans `aPerte` → 409 et aucun envoi, avec `aPerte` → envoyée ; le plancher garde la
main (1,20 € : 422 comme aujourd'hui). À l'écran : `capturer.cjs` (la case allume le bouton).

**Incertain.**
- La ligne de `products/available?include=portions` (celle de `pxpLigneLue`) porte-t-elle `manufacturing` et
  `recipe_cost_gross` sans `include=economics` ? Tarifs les lit avec `economics` (`produits_tfb.php:486`). Sinon, ajouter
  `economics` à cette lecture.
- La perte est hors TVA et ne compte que la recette (pas l'emballage, pas le personnel). La fiche dit plus haut
  « résultat par pièce − 0,50 € », un autre calcul (avec le personnel) : deux chiffres négatifs différents dans la même
  carte. Garder « marge négative » (la marge brute), ou reprendre le chiffre de la fiche : à trancher.
- Un coût « partiel » (une matière sans prix) : la perte réelle est plus grande ; proposé de ne rien dire, comme pour
  la marge à l'Analyse (part 5, B1).
- **Vu en passant (fiche produit)** : un prix tapé dans « Prix de vente », puis un clic direct sur « Adapter mon prix de
  vente » : le clic est perdu, aucun aperçu (le `blur` du champ redessine la fiche sous la souris, `dashboard.js:9904`,
  le défaut « une saisie suivie d'un clic est perdue » des autres parts). Vérifié au banc ; Entrée, puis le clic, marche.
  `capturer.cjs` appuie sur Entrée pour cette raison. À corriger à part (`rendreApres`).
- Les images : Tarifs au banc seul (`produits_sim.php`) ; la fiche au banc avec ses lectures que le banc ne sert pas
  répondues par les faux des vidéos (au prix et au coût du produit du banc). L'aperçu part au banc, la vraie phrase du
  serveur ; l'après lui ajoute `perte` (la règle proposée, `perteDe`) et sert `produits.js` et `dashboard.js` modifiés.
  Aucune écriture (le script bloque tout POST sans `apercu`). Relues : justes.
