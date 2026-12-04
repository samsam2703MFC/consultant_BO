# Le dashboard au téléphone : que reprendre de la PWA de TF Buddy ? (maquette, 04/12/2026)

**Question pour Sam** : parmi ce que la PWA de TF Buddy ouvre au téléphone, que doit ouvrir le dashboard ?
**A** (prudente : lire au téléphone, écrire à l'ordinateur) ou **B** (comme la PWA : tout, écritures comprises) — ou un
mélange, entrée par entrée (tableau du §1, dernière colonne).

Travail de maquette seulement : aucun fichier du dashboard n'est modifié. Toutes les données des captures sont
**fictives** (banc : magasin 3 « Gosselies » simulé ; maquettes : produits, montants, sociétés, campagnes inventés).

## Les fichiers

| Fichier | Ce que c'est |
|---|---|
| `avant-0-menu.png` … `avant-12-abonnement.png` | le vrai dashboard au téléphone (iPhone 13, 390 × 844), au banc ; la bande noire dit l'adresse demandée et ce que le dashboard en fait |
| `apres-A-*.png`, `apres-A.html` | variante A, six écrans (+ la fin du feuillet « Plus ») |
| `apres-B-*.png`, `apres-B.html` | variante B, onze écrans (+ la fin du feuillet « Plus ») |
| `maquette.js`, `telephone.css` | les écrans des deux variantes (l'écran se choisit par l'ancre, `apres-A.html#1-produits-tarifs`) ; le cadre est celui du vrai dashboard (`dashboard.css`, balisage de `mbEntete` / `mbOnglets`) |
| `capturer.cjs` | les captures : `devices['iPhone 13']`, toute requête hors de 127.0.0.1 refusée (commandes en tête du fichier) |

## 1. L'inventaire

**Comment le dashboard décide du téléphone** (`panel/public/dashboard/dashboard.js`) :
- `estMobile()` (l. 881-888) : **la largeur de la fenêtre ≤ 560 px** (`MOB_MAX`), forçable par `?mobile=1` / `?mobile=0` ;
  jamais dans un cadre (`EMBED`). Pas de `matchMedia`, pas de détection de l'appareil.
- Le rail n'existe pas au téléphone : `avecRail()` (l. 7849) exige `!estMobile()` et 1 024 px. Le menu du téléphone,
  ce sont les **six onglets du bas** (`mbOnglets`, l. 1571) : Opérationnel, Exploitation, Contrôle, Tâches, Semaine,
  Primes (`avant-0-menu.png`).
- **Une liste de vues** (l. 8679) : au téléphone, seules `ops, jour, semaine, reclamation, primes, taches, coffre,
  formation, equipe, commandes, tournees, sites, bureaux, membres, clients, actions, stock, assistance` s'ouvrent ;
  toute autre adresse **retombe sur `?vue=jour`** (Exploitation). Les pages de module ouvertes au téléphone sont montées
  en une colonne sous l'en-tête (l. 8681-8686).

La PWA de TF Buddy (`/home/user/TFB-Panel`, lecture seule) : `public/index.php` l. 33-75 choisit le mode `pwa` par le
cookie `app_mode`, sinon par l'User-Agent (Android, iPhone, iPad, Mobile, Tablet) ; `views/page_components/sidebar.twig`
l. 1 et la macro de `navigation_items.twig` ne gardent alors que les entrées `"pwa": true`. Ce sont **les pages du panel
elles-mêmes**, avec leurs écritures. À côté, `core/Routes/Pwa/PwaRoutes.php` et `views/pwa/` ont des pages propres
(accueil avec le CA du jour et les alertes de stock, planning, tâches, magasin, moi, employés et compétences,
notifications, comparaison réseau) : elles ont leur équivalent au dashboard ou dans l'app employés (audit F).

| Entrée `"pwa": true` du panel (`navigation_items.twig`) | Au dashboard (ordinateur) | Au téléphone aujourd'hui | Capture | A | B |
|---|---|---|---|---|---|
| Commandes clients `/client-orders` (l. 7) | La journée › Commandes | **ouvert** (`vue=commandes`) mais **aucune entrée** dans le menu du téléphone ; la page fait 517 px de large pour un écran de 390 | `avant-1` | « Plus » | « Plus » |
| Tournées de livraison `/client-orders/delivery-routes` (l. 8) | Livraison › Tournées | **ouvert** (`vue=tournees`), sans entrée au menu | `avant-2` | « Plus » | « Plus » |
| Produits `/products` (l. 22) | Vendre › Produits (Développement, Tarifs, En caisse, Périodes, Stock, Pertes) | **rien** : `produits` n'est pas dans la liste, retombe sur Exploitation (les `!estMobile()` des l. 242, 367, 8800 n'y servent plus) | `avant-3` | Tarifs et En caisse **en lecture** | Tarifs (le prix se change), En caisse, Stock (compter) |
| Campagnes `/franchise/campaigns` (l. 60) | Mon marketing (la liste de TF Buddy sous celles du réseau) | **rien** (`marketing` hors liste) | `avant-4` | — | lire, créer (l'assistant à étapes) |
| Appareils `/shops/devices` (l. 62) | la roue › Réglages TF Buddy › Appareils | **rien** (`reglages` hors liste) | `avant-5` | — | modifiable |
| Imprimante d'étiquettes `/shops/product-label-printer` (l. 63) | Réglages TF Buddy › Imprimante d'étiquettes | **rien** | `avant-6` | — | modifiable |
| Réglages du webshop `/webshop/settings` (l. 64) | Marketing › Boutique en ligne › Réglages | **rien** (`boutique` hors liste ; l. 8089 : « rien au téléphone ») | `avant-7` | **en lecture** (une page avec Paiements) | modifiable |
| Demandes de zone de livraison `/webshop/delivery-interests` (l. 65) | Livraison › Bureaux › Demandes hors zone (doublon 2) | **ouvert** (`vue=bureaux`, en bas de page), sans entrée au menu ; la page fait **672 px** de large | `avant-8` | « Plus » › Bureaux | « Plus » › Bureaux |
| Paiements en ligne `/webshop/payments` (l. 66) | Boutique en ligne › Paiements (Stripe) | **rien** | `avant-9` | en lecture (avec les réglages) | connecter Stripe |
| Redevances `/royalties` (l. 77) | Trésorerie › Redevances | **rien** (`redevances` hors liste) | `avant-10` | lire, PDF, **payer par carte** | idem |
| Base de connaissance `/knowledge-base/resources` (l. 84) | Se former et aide › Assistance › Base de connaissance (`?as=savoir`, reprise du 04/12) | **ouvert** (`assistance` est dans la liste) : on y arrive par « ✉ Demande au bureau » (Contrôle, l. 1416) puis l'onglet | `avant-11` | « Plus » | « Plus » |
| Abonnement `/billing` (l. 95) | Réglages TF Buddy › Abonnement | **rien** | `avant-12` | — | régler le paiement (Stripe) |
| (groupe « Magazyn i surowce », `"pwa": true`, l. 40) | — | — | — | aucun enfant `pwa: true` : la PWA montre un groupe vide | — |

Deux phrases de l'audit du 04/12 sont à corriger : **C** (« au téléphone, seul l'onglet Développement s'affiche ») — en
fait Produits ne s'ouvre pas du tout au téléphone (`avant-3`), et `panel/CLAUDE.md` le dit aussi (« Développement, la
seule au téléphone ») ; **F** (« la base de connaissance n'existe nulle part au dashboard ») — elle existe depuis la
reprise et s'ouvre au téléphone (`avant-11`). Au banc, les cartes d'Exploitation restent grises : le banc ne simule pas
le chiffre du jour ; ce qui compte sur ces captures, c'est l'adresse qui retombe.

## 2. Ce que chaque variante change

**Commun à A et B : un menu « Plus »** (`apres-*-0-menu.png`, `apres-*-0b-menu-fin.png`). Les six onglets du bas restent
tels quels ; un quatrième rond dans l'en-tête (☰, entre le dossier de formation et ↻) ouvre un feuillet par groupes —
La journée, Vendre, Marketing, Argent (B : et Le magasin), Aide — avec, à droite, un mot en couleur quand il y a quelque
chose à faire (« en retard », « 2 demandes »), sans pastille. Il donne enfin une entrée aux pages déjà ouvertes au
téléphone mais introuvables : Commandes, Tournées, Bureaux (et ses demandes hors zone), Base de connaissance.

**A — prudente** : le téléphone lit, l'ordinateur écrit, sauf payer.
- Produits › **Tarifs** (`apres-A-1`) : un tableau de trois colonnes (produit et son coût, prix TTC, coefficient), la
  ligne de résumé du bureau ; l'état par la couleur du texte (au-dessus du maximum, sous le coefficient de la catégorie,
  coût à compléter). Rien ne se change ; une ligne le dit.
- Produits › **En caisse** (`apres-A-2`) : pas en caisse / vendables / tous, et ce qui manque, en deux colonnes.
- **Boutique en ligne** (`apres-A-3`) : Réglages et Paiements en une page de lecture (retrait, livraison, exceptions à
  venir, état de Stripe).
- **Redevances** (`apres-A-4`) : l'état du compte, les factures (période, TTC, statut), le PDF et **« Payer par carte »**
  (Stripe, nouvel onglet), la seule action — elle ne change rien dans TF Buddy.
- **Base de connaissance** (`apres-A-5`) : l'écran d'aujourd'hui, ouvert depuis « Plus ».
- Restent à l'ordinateur : changer un prix, compter le stock, la boutique, Stripe, les campagnes, les appareils,
  l'imprimante, l'abonnement.

**B — comme la PWA** : tout ce qu'elle ouvre, écritures comprises.
- Produits › **Tarifs** : un prix souligné se touche (`apres-B-1`) et s'ouvre dans un feuillet avec l'aperçu de
  `pxpEcrire` — arrondi aux 5 centimes, maximum du réseau, coefficient, marge — puis « Enregistrer dans TF Buddy »
  (`apres-B-2`) ; **Stock** : compter avec − / + (`apres-B-3`), le nombre part avec ce que l'écran a lu.
- **Campagnes** (`apres-B-4`) : la liste de TF Buddy, « Nouvelle campagne » (l'assistant à étapes, une étape par écran).
- **Boutique en ligne** : Réglages modifiables, bloc par bloc (`apres-B-5`) ; Paiements avec la confirmation du vendeur
  et la configuration Stripe (`apres-B-6`).
- **Redevances** (`apres-B-7`) : comme A.
- **Réglages TF Buddy** : Appareils (la caisse qui imprime les commandes, `apres-B-8`), Imprimante d'étiquettes
  (`apres-B-9`), Abonnement (« Régler le paiement », `apres-B-10`). Paramètres de vente, Modèles et Mon profil restent à
  l'ordinateur (la PWA ne les ouvre pas).

## 3. Ce qu'il faudrait coder (après validation)

Commun :
1. `mbEntete` (dashboard.js l. 1534) : le rond « Plus » ; un feuillet `mbPlus()` (entrées selon la variante, les mots à
   droite tirés des mêmes nombres que le rail : `railCompte`, redevances de `/dashboard/barre/alertes`).
2. La liste du téléphone (l. 8679) : ajouter `produits`, `boutique`, `redevances` (B : `reglages`, et une vue
   `campagnes` qui monte la seule liste de TF Buddy de `campagnes.js`) ; leur montage en une colonne dans la branche
   des l. 8681-8686 (`pdMonter`, `btqMonter`, `DashRedevances`, `DashReglages` sur `db-mod-mob`). `redevances` ne doit
   plus passer par la Trésorerie au téléphone (la redirection de la l. ~8697 n'y est pas atteinte, mais à garder hors
   téléphone).
3. Les retours de Stripe (`?stripe=retour`, `?abo=retour`, le paiement des redevances) doivent rouvrir leur page au
   téléphone ; aujourd'hui ils retomberaient sur Exploitation.
4. Une forme « téléphone » des tableaux des modules repris (`produits.js` Tarifs : 9 colonnes → 3 ; En caisse 4 → 2 ;
   `redevances.js` 6 → 3 ; `boutique.js` deux colonnes → une) : soit une option `{ mobile: true }` de chaque module,
   soit des règles `#dash.mob` dans leurs feuilles. Et, au passage, Commandes (517 px) et Bureaux (672 px), qui
   débordent déjà.
5. Les captures : `capturer.cjs` refait l'avant et l'après au banc (les modules ont leur simulateur : `produits_sim.php`,
   `boutique_sim.php`, `redevances_sim.php`, `reglages_sim.php`, `campagnes_sim.php`).

A en plus : une option `lecture: true` de `produits.js` (pas de clic sur le prix, pas d'onglet Stock) et de
`boutique.js` (une page de lecture au lieu des formulaires). Le serveur ne change pas : les routes d'écriture restent
ouvertes à l'ordinateur ; la lecture seule est une décision d'écran.

B en plus : le feuillet du prix (la même phrase et le même aperçu que Tarifs, `pxpEcrire` inchangé), le compteur de
stock au pouce, l'assistant des campagnes en étapes plein écran (la photo depuis l'appareil : taille et type contrôlés
comme aujourd'hui), les formulaires de la boutique et des réglages en une colonne. Aucune route nouvelle : tout existe
pour l'ordinateur, avec le compte TF Buddy du magasin (`btqBonMagasin`, « issue incertaine, relisez »).

## 4. Les risques

- **Une écriture au téléphone** (B) : un prix changé du pouce, debout au comptoir, s'applique à toutes les périodes et
  part en caisse aussitôt ; l'aperçu et le maximum du réseau le limitent, pas l'erreur de bonne foi (4,90 → 9,40). Le
  comptage remplace la valeur de TF Buddy (protégé par la valeur lue, pas par un second regard). Un mauvais choix
  d'**Appareils** arrête l'impression des commandes en ligne à la caisse ; une exception de la boutique ferme le retrait
  pour les clients. La confirmation « je représente le vendeur » de Stripe est un engagement : au téléphone, il se coche
  vite.
- **Qui tient le téléphone** : le compte TF Buddy du magasin reste douze heures dans le navigateur
  (`tfb-magasin.js`) ; sur un téléphone partagé du magasin, B laisse n'importe qui changer un prix ou un réglage.
  A ne laisse que payer, et Stripe redemande la carte.
- **La taille des tableaux** : les écrans repris de TF Buddy sont faits pour 1 440 px (Tarifs : 9 colonnes). Sans forme
  téléphone, ils débordent comme Commandes (517 px) et Bureaux (672 px) aujourd'hui. La maquette tient en 390 px avec
  trois colonnes au plus et le détail en sous-ligne ; cela veut dire choisir ce qui ne se voit plus (Maximum, Conseillé,
  Marge, Caisse, TVA de Tarifs passent dans la fiche du produit).
- **Le menu** : « Plus » ajoute un rond à l'en-tête (quatre au lieu de trois) ; avec B le feuillet défile
  (`apres-B-0b-menu-fin.png`).
- **Les lectures** : Tarifs lit tout le catalogue et les diagnostics de vente (deux appels TF Buddy) ; au téléphone en
  4G, quelques secondes de « lecture… ».

## Code (variante A, 04/12/2026)

Sam, 04/12/2026 : « fait comme tu recommandes » — A : au téléphone on lit, à l'ordinateur on écrit, sauf « Payer par
carte » des redevances. Le serveur ne change pas (aucune route nouvelle ; la lecture seule est une décision d'écran).

- **Le rond « Plus »** (☰, `mbEntete`, `dashboard.js`) ouvre le feuillet `mbPlus` : La journée (Commandes, Tournées,
  Bureaux et demandes hors zone), Vendre (Produits), Marketing (Boutique en ligne), Argent (Redevances), Aide (Base de
  connaissance, Demande au bureau). À droite, un mot en couleur quand il y a à faire, sans badge : « N à préparer » et
  « N sans site » (`railCompte`, connus une fois Commandes ou Bureaux lus), « en retard » des redevances
  (`/dashboard/barre/alertes`, gardé 30 min). Les six onglets du bas ne changent pas. Échap ou le voile le ferme.
- **Produits** (`produits.js`, `lecture: true`) : Tarifs et En caisse seulement (`?pr=stock` retombe sur Tarifs). Tarifs
  en trois colonnes (Produit avec son coût dessous, Prix TTC, Coef.), le prix au-dessus du maximum du réseau en bordeaux ;
  En caisse en deux (Produit, vendable ou ce qui manque). Aucun clic n'écrit (liste blanche des gestes).
- **Boutique en ligne** (`boutique.js`, `lecture: true`) : une page lue, une carte par sujet (retrait, livraison,
  exceptions à venir, paiements Stripe). `?stripe=retour` la rouvre au téléphone.
- **Redevances** (`redevances.js`, `mobile: true`) : plus de détour par la Trésorerie au téléphone (gardé à
  l'ordinateur) ; trois colonnes (Période, TTC, Statut), « Payer X € par carte » pour la facture la plus ancienne à
  payer ; la fiche met le paiement d'abord, puis le PDF et les faits sur deux colonnes. Le retour de Stripe se fait
  dans l'onglet ouvert pour Stripe : revenu au dashboard, la page se relit (`visibilitychange`) et reste sur Redevances.
- **Commandes et Bureaux** ne débordent plus en 390 px (le module en une colonne `minmax(0, 1fr)`, les boutons
  « À corriger » à la ligne) : les tableaux défilent dans leur carte.
- **À l'ordinateur, rien ne change** : le HTML de `#dash` comparé, fichiers de HEAD contre fichiers neufs, sur les 17
  vues et `redevances`, `produits&pr=tarifs|caisse`, `boutique&bo=paiements`, à 1 440 et 800 px : identique, aucune
  erreur de page.

Fichiers : `dashboard.js`, `dashboard.css`, `produits.js` + `.css`, `boutique.js` + `.css`, `redevances.js` + `.css`.
Captures au banc (iPhone 13, données fictives, rien ne s'écrit) : `capturer-code.cjs` → `code-A-0-menu`,
`0b-menu-fin`, `1-produits-tarifs`, `2-produits-en-caisse`, `3-boutique`, `4-redevances`, `4b-redevances-fiche`,
`5-base-connaissance`, `6-commandes`, `7-bureaux`, et `code-A-ordinateur-produits` (1 440 px).

Pas fait : B (écrire au téléphone) ; `?abo=retour` (Abonnement, avec Réglages, qui appartient à B) retombe toujours sur
Exploitation ; Clients reste à 461 px au téléphone (hors du lot).
