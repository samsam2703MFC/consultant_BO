# Audit du dashboard franchisé — 29/11/2026

Ce qu'on peut simplifier, ce qui est montré plus d'une fois, ce qui peut disparaître.
Lecture du code seulement (`panel/public/dashboard/`, `panel/src/`, `shared/src/`), rien n'a été modifié ni testé dans un
navigateur. Niveaux de certitude : **sûr** (vu dans le code), **probable** (déduit), **à vérifier** (demande une donnée
réelle ou un essai).

Abréviations : `dj` = `panel/public/dashboard/dashboard.js`, `eq` = `equipe.js` (même dossier).

---

## 0. En bref

Le dashboard pèse 3,5 Mo de JavaScript et de CSS (`dashboard.js` seul : 12 261 lignes, 1,27 Mo), 19 modules, 178 routes.
Trois constats dominent :

1. **Le même chiffre revient partout, et pas toujours avec la même valeur.** Le CA du jour face à l'objectif est affiché
   7 fois sur Opérationnel, à partir de deux sources. Le coût du personnel en % du CA est calculé de trois façons, coloré
   selon trois règles et porte six noms. « Marge nette » veut dire deux choses différentes selon la page.
2. **Beaucoup de code ne sert plus.** Environ 1 500 lignes de `dashboard.js` sont mortes ou inatteignables. Opérationnel
   relit toutes les 2 minutes quatre routes qu'il n'affiche pas. `visites.js` (419 Ko) se charge sur toutes les pages pour
   une vue sans entrée dans le dashboard.
3. **Trois défauts à traiter avant toute simplification** (§5) : une session de magasin reçoit les chiffres des autres
   magasins, avec leurs noms ; un bouton de Mon équipe contredit la règle des absences ; l'assistant affirme qu'aucun client
   n'a de carte de fidélité active.

---

## 1. Les données montrées plus d'une fois

### 1.1 Le chiffre d'affaires du jour face à l'objectif — 7 fois sur Opérationnel (sûr)

| Où | Source |
|---|---|
| Rail › « Objectif du jour » (`dj:8093`) | `/exploitation/jour` (`m.ca`) |
| Frise, la case du jour (`dj:10399`) | `/ventes/stats`, sinon `/exploitation/jour` |
| Résumé du jour, « Reste X pour l'objectif » (`dj:3877`) | `/ventes/stats` |
| Jauge « Objectif comptoir » et jauge B2B (`dj:3156`, `dj:3171`) | `/ventes/stats` |
| « Le duel, chiffre par chiffre » (`dj:3590`) | `/ventes/stats` |
| « Ta place dans le réseau » (`dj:10468`) | `/exploitation/jour` |
| « Le P&L court de la journée » (`dj:8648`) | `/exploitation/jour` (`m.ca`) |

La projection de fin de journée est dessinée 3 fois (rail, résumé, jauge). Le rail et le P&L lisent une source, les autres
blocs l'autre : deux CA différents peuvent s'afficher en même temps (à vérifier sur une journée en cours).

Clients et panier se répètent aussi : duel, place dans le réseau, sous-titre du P&L, « Heure par heure ».

### 1.2 Le CA de la période en Semaine et Mois — 5 fois (sûr)

On le trouve dans le résumé, sur la case de la frise, en tête de la cascade, dans le calendrier et dans la place dans le
réseau. En Mois, la frise lit `/stores/perf` et le résumé lit `/exploitation/periode` : deux sources pour le même nombre.

Dans les mêmes pages (sûr) :

- **les jours** : le bloc « Les jours » (`dj:10063`) et le pli « Le calendrier » (`dj:10161`) tracent la même série ;
- **les heures** : elles sont montrées trois fois (`qbHeures` `dj:10088`, le pli « Le détail heure par heure » `dj:11865`,
  les lignes « heures à perte » de « À corriger ») ;
- **la marge brute** : la cascade la lit dans le Résultat, la tuile des heures dans `/ventes/stats` ;
- **le résultat du mois** : la cascade (Résultat) et « Rentabilité » (`/exploitation/rentabilite`) le calculent chacune ;
  leur accord n'a pas été vérifié ;
- **les invendus** : quatre fois (ligne de la cascade, sous-titre du pli, carte Invendus, « À corriger »).

### 1.3 Le coût du personnel en % du CA — 5 endroits, 3 formules, 3 règles de couleur, 6 noms (sûr)

| Où | Règle de couleur | Nom affiché |
|---|---|---|
| Mon équipe › Planning (`eq:349`) | 17 / 20 / 22 %, quatre niveaux | « frais de personnel » |
| Opérationnel › L'équipe du jour (`dj:3766`) | — | « Coût / ventes » |
| Semaine/Mois › cascade (`dj:8653`) | vert jusqu'à 17 %, or jusqu'à × 1,3 | « Main-d'œuvre » |
| Téléphone › verdict (`dj:1209`) | 17 %, puis + 5 | « Main-d'œuvre » |
| Année, Trésorerie | — | « Labour », « Personnel » |

Mon équipe compte la part du salaire garanti payée par le magasin (85,88 % ou 25,88 % pour un ouvrier,
`panel/src/equipe_absences.php:31`). Le Résultat garde le coût entier du service. Le même jour donne donc deux %.
La règle commune existe déjà : `personnelNiveau` (`shared/src/cibles_reseau.php:89`).

### 1.4 Matière, personnel, frais généraux en % — 4 sources, 2 jeux de seuils (sûr)

- **Mois** : la cascade et « À corriger » utilisent les seuils du Résultat. Les Six leviers utilisent `ep_perf` et les
  seuils de la table KPI.
- **Année** : le tableau et le détail du trimestre lisent `/stores/perf`.
- **Trésorerie** : le « P&L réel » lit `ep_perf`.
- **Valeur du magasin** : elle a son propre food cost.

### 1.5 CA face au budget, mois par mois — 6 dessins (sûr)

- La frise de Mois et le bloc « Les 12 mois » d'Année lisent la même clé (`perf|année|magasin`).
- Dans Année, les mêmes mois sont dessinés 4 fois : mini-barres des trimestres, détail du trimestre, bande, tableau.
- Trésorerie › « Budget & étude » les montre une 6e fois, avec le même P&L réel. Son étude de potentiel recoupe aussi
  « Le long terme » d'Année.

Clients, panier et articles par mois face à N-1 sont tracés deux fois, en Mois (12 mois glissants, clé `m12|`) et en Année
(année civile, clé `an12|`), par la même route `/ventes/semaines`.

**Deux « budget de la semaine » différents** : la frise de Semaine répartit l'objectif selon la pondération réseau
(`shared/src/resultat.php:10`). La Trésorerie utilise le profil de l'an dernier (`panel/src/tresorerie.php:131`). La même
semaine a donc deux budgets.

### 1.6 Les ventes et marges par produit — Analyse ≈ Produits (sûr)

Les deux pages ont la même source côté serveur (`apTranches2`, `adPrixCatalogue`, seuil ± 8 %). Le code le dit lui-même
(`panel/src/dashboard_analyse.php:47`, « comme l'onglet Produits »). Ce qui se répète :

- « Le magasin, semaine par semaine » et « Le chiffre, semaine par semaine » ;
- « Vos catégories » et « Les familles » ;
- par produit : le prix, la quantité, l'évolution et la marge.

Les fenêtres diffèrent (6 semaines contre 6 d'un côté, 13 contre 13 de l'autre) : un produit peut monter sur une page et
rester stable sur l'autre.

- **Deux fiches produit** : celle du dashboard (ouverte depuis Produits et Les chiffres) et la page produit d'Analyse.
  Elles font les mêmes comparaisons (ventes face au réseau, prix face au réseau, marge et coefficient) sur
  `/analyse/produits/magasin`, l'une sur 1 mois, l'autre sur 3.
- **La marge d'un produit vient de deux catalogues** :
  - `adPrixCatalogue` (le coût de recette du magasin seulement) pour Produits et Analyse ;
  - `pmProduits` (avec repli sur le coût du réseau) pour Promotions, Bundles, Offres et Concurrence.

  Un produit sans recette au magasin est donc « coût de recette manquant » dans Analyse, mais chiffré dans Bundles.

### 1.7 Le B2B — 5 endroits (sûr)

Tous lisent le même relevé des tickets pro :

- Clients › Analyse B2B ;
- la carte « Clients pro » (`/exploitation/pro`) ;
- la jauge B2B d'Opérationnel ;
- la tuile B2B de la place dans le réseau ;
- le canal « clients pro » de « Commandes et canaux ».

### 1.8 La fidélité d'un client — 2 fiches (sûr)

- **La fiche de Clients** lit `/fidelite/profils/clients` sur 90 jours.
- **La fiche de Fidélité** lit `/fidelite/client` sur 180 jours.

Profil, passages, panier, part en commande et radar se répètent, sur deux fenêtres différentes. Le lien « Voir mes
clients » de l'assistant mène à Fidélité, pas à Clients (`dj:6058`).

### 1.9 L'équipe et les heures (sûr)

- **Le planning du jour est dessiné 3 fois** : Mon équipe › Jour (`eq:437`), la bande « La journée » d'Opérationnel
  (`dj:3950`) et le téléphone (`dj:3689`). Ils lisent deux routes, `/dashboard/equipe/planning` et
  `/exploitation/jour`, et les libellés diffèrent (« h planifiées », « h au planning »).
- **Les heures du mois d'une personne ont trois valeurs** :
  - Planning › Mois compte les absences payées (`eq:597`) ;
  - la fiche › « Heures et coût » ne les compte pas (`eq:1342`) ;
  - Primes les lit en SQL direct, sans les absences (`panel/src/primes.php:570`).
- **Les temps morts existent deux fois.**
  - La page Temps morts laisse choisir le seuil (5, 10 ou 15 min) ; son « habitude » est une moyenne.
  - Mon équipe › Jour fixe le seuil à 10 min ; ses creux habituels sont les quarts d'heure morts un jour sur deux.
  - La note de Mon équipe dit que les données « viennent de l'onglet Temps morts » (`eq:486`), ce qui est faux à 5 ou
    15 min. Les heures d'ouverture diffèrent aussi.
- **Les ventes par vendeuse sont à trois endroits** (fiche sur 12 semaines, Primes sur le mois, Opérationnel sur le jour).
  Une même mesure y porte quatre noms : « Pièces par ticket », « art./ticket », « Articles par ticket », « art./client ».

### 1.10 Les commandes du jour — 4 sources (sûr)

Quatre routes portent les commandes du jour :

- `/exploitation/canaux` (Opérationnel › Par canal) ;
- `/exploitation/commandes/detail` (la fenêtre « Commandes du jour ») ;
- `/ventes/commandes` (la revue du soir) ;
- `/dashboard/commandes/jour` (la page Commandes).

« Comptoir » veut dire « vente directe » sur Opérationnel et « commande prise au comptoir » sur Commandes.

### 1.11 Divers (sûr)

- **Les résultats des promotions** sont sur deux pages : Promotions › « Où les promotions sont utilisées » et Les chiffres
  › « Promotions et bundles — ce qu'elles rapportent ».
- **Le dossier de formation** s'ouvre par six portes : l'entrée du rail, la vignette, la ligne d'« À corriger », le
  bouton sans rail, le téléphone et le Coffre. Les quatre compteurs sont dessinés deux fois dans `formation.js` (`:87` et
  `:114`). Le badge du rail compte les nouveautés, « À corriger » compte le « à faire ».
- **La note Google** s'affiche dans le rail et dans Réseaux sociaux › « Avis Google ».
- **Le rappel de la veille** existe deux fois.
  - Boîte mail propose « Rappel la veille de la commande », Mails « Rappel la veille du retrait ». Le serveur éteint le
    premier quand on allume le second (`panel/src/automatisations.php:163`).
  - Les réglages des mails sont répartis en trois endroits : Boîte, Mails, fenêtre Paramètres.
- **Le ton de l'assistant** se règle à deux endroits : Paramètres et « Votre assistant ».
- **Les produits à manquer et les photos** : « N produits vont manquer · X € à sauver » est écrit dans « À corriger » et
  dans l'en-tête de la vitrine. Les comptes des photos sont dans « À corriger » et sur les filtres du bloc photos.

---

## 2. Ce qui peut disparaître sans rien changer à l'écran (sûr, sauf mention)

| Quoi | Où | Taille |
|---|---|---|
| La vue « jour » au bureau : `rendJourA4`, `a4Lignes`, `a4Points`, `a4Viser`, `A4_CHAP`, `A4_VD`, le gestionnaire `[data-a4]`. « jour » est renvoyé vers Opérationnel (`dj:8516`) avant d'y arriver | `dj:8842-9133`, `dj:12165` | ~290 lignes |
| La fin de `rendre()`, que plus aucune vue n'atteint (sauf `?vue=trimestre` tapé à la main, probable) | `dj:8596-8619` | ~25 lignes |
| `rendPeriode`, appelée seulement depuis cette fin morte | `dj:9948-9984` | ~40 lignes |
| `cascadeVieille`, jamais appelée | `dj:8679` | |
| `murNC`, `murCommandes`, `murLivraisons`, `murInv`, `murNote`, jamais appelées | `dj:1012`, `1046`, `1070`, `2353`, `2513` | |
| Promotions : `pmValeurs`, `PM_COLS`, `pmColsVues`, `pmColsGarder`, `PM_ICO_DOTS`, `pmAchete`, `pmRecoit`, `PM_FILTRES`, `pmSupprimer`, et dix gestionnaires sans balisage (`data-pmf-st`, `-pmsorte`, `-pmq`, `-pmmenu`, `-pmcols`…) | `dj:4001`, `4163-4189`, `5078`, `5177-5225` | |
| L'assistant de création des promotions (~600 lignes) ne sert que l'iframe du cockpit (`?embed=promos`) : à sortir dans son fichier, comme `bundles.js` | `dj:5009-5150` et voisins | ~600 lignes |
| `rendActions(true)` : le téléphone renvoie `actions` et `campagne` vers Jour avant (`dj:8480`) | `dj:8494` | |
| Le lien « posts » du rail, `postsUrl`, et la lecture de `/meta` « pour le lien des posts » | `dj:8147`, `8088`, `155` | |
| La valeur « N à faire » de la vignette formation : la vignette est cachée quand il y a quelque chose à faire | `dj:8448` | |
| Les branches bureau d'`opVitrine` | `dj:3004` | |
| `saison` calculé mais jamais utilisé : Cougnou et Galette restent affichés toute l'année | `dj:5628` | |
| `mq_reseau.html`, une maquette « Analyse réseau » servie mais liée nulle part | `panel/public/dashboard/` | 67 Ko |
| GET `/dashboard/marketing`, l'ancien « tout le marketing », sans appelant (probable) | `panel/src/dashboard_marketing.php:18` | |
| Mon équipe : un `if` vide, un ternaire aux deux branches identiques, les libellés jour et semaine de `jaugeEtp` (appelée pour le mois seulement) | `eq:73`, `eq:1888`, `eq:631` | |

**Lectures inutiles** :

- **Opérationnel** : `opCharger` lit `/ventes/commandes`, `/exploitation/invendus`, `/exploitation/promos` et
  `/pwa/tasks/nc` (`dj:2617-2621`) et les relit toutes les 2 minutes (`dj:12260`). Aucun bloc ne les affiche :
  `rendOps` utilise 7 des 27 champs qu'il déballe.
- **Semaine et Mois** lisent à l'ouverture canaux, offres, invendus, leviers, tâches, NC, rentabilité et stock, alors que
  les plis ne s'ouvrent qu'à la demande (probable : la lecture du stock sert peut-être une alerte).
- **La valeur du magasin** (`valo`) est lue sur Année, Trésorerie, Produits, Temps morts, Semaine et Mois, mais sa
  vignette ne s'affiche que sur Opérationnel.
- **Le Plan d'action** : `visites.js` (419 Ko) se charge sur toutes les pages pour la vue `actions`, que seules les
  notifications poussées ouvrent (et qui retombe sur Jour au téléphone). Il faut le charger à la demande.

**Ce qui n'est plus affiché du tout** : la note du jour. `noteCarte` n'est appelée que depuis `rendJourA4`, qui est morte,
et `murNote` jamais. Elle est pourtant toujours lue au téléphone (`dj:262`). Il faut la remettre quelque part ou la
retirer (décision).

---

## 3. Ce qui peut se simplifier (structure)

### 3.1 Les pages

- **Opérationnel (13 blocs).**
  - Fondre « Le duel » dans le Résumé et la place dans le réseau.
  - Fondre les deux courbes horaires : « Heure par heure », face à J−7, et « Ventes au comptoir », face aux 6 mêmes
    jours.
  - Mettre la tuile B2B de la place dans le réseau dans la jauge B2B.
  - Laisser « À corriger » seul porter la vitrine et les comptes de photos.
- **Semaine et Mois.**
  - Il y a 6 blocs visibles, 8 plis, des plis dans les plis (Périodes, Invendus) et 5 interrupteurs.
  - Retirer le pli Calendrier (il double « Les jours ») et fondre le pli des heures dans « Une journée type ».
  - En Mois, retirer la frise des 12 mois (elle double Année).
- **Année.** Les mini-barres, le détail du trimestre et la bande montrent les mêmes 3 mois : en garder une (probable).
- **Produits dans Analyse.**
  - Le verdict « 6 semaines contre 6 » devient un mode ou le « À corriger » d'Analyse.
  - Une seule fiche produit.
  - Un seul mot, « catégorie » ou « famille ».
- **Trésorerie › Budget & étude.** C'est en lecture seule et presque entièrement Année : garder « Atterrissage » (le seul
  bloc propre) et renvoyer vers Année pour le reste (à discuter).
- **Temps morts dans Mon équipe › Planning › Jour** (probable).
  - Le but de Mon équipe est de faire les horaires, et les temps morts y servent.
  - À défaut, passer le seuil de la page à Mon équipe, ou dire que les 10 min sont fixes.
- **Mon équipe.**
  - La fiche › « Heures et coût » double Planning › Mois et relit tout le mois à l'ouverture.
  - L'onglet « Primes » de la fiche est vide et ne filtre pas sur la personne : le retirer.
  - Les tuiles « Produits affectés / sans responsable » n'aident pas à faire les horaires (probable).
  - Les options éteintes par défaut pèsent environ 420 lignes dans `equipe.js` et 540 dans `equipe.php` : vérifier dans
    `panel_equipe_options` qu'un magasin les a allumées, sinon les charger à la demande ou les retirer.
- **Les deux barres d'onglets de Mon équipe** (`eq:176` et `dj:8083`). La copie de Primes n'a ni « Options » ni le
  message, et au téléphone Primes s'ouvre sans les onglets de Mon équipe.
- **Les réglages.**
  - Le Paramètres (fenêtre), la page Mails et les réglages de la Boîte se recoupent : n'en garder qu'un.
  - La Newsletter (onglet de Vendre › Offres) irait mieux dans Mon marketing.
- **« Demande au bureau »** est dans la fenêtre de l'assistant IA, alors que ce n'est pas de l'IA.

### 3.2 La navigation

- **Il y a trois navigations.**
  - Le rail (1 024 px et plus).
  - Une rangée de 19 onglets entre 561 et 1 023 px, dans un autre ordre que le rail, sans Boîte mail ni Paramètres
    (`dj:8529`).
  - Le téléphone (6 onglets en bas). Mon équipe, Commandes et Clients y sont permis, mais aucun lien n'y mène (à
    vérifier).
- **La liste des vues est réécrite à la main au moins 5 fois** dans `dj` (`:26`, `:8416`, `:8480`, `:8530`, `:8531`,
  plus une condition de 19 `S.vue !== …` à `:8532`). Une seule table des vues suffirait : son libellé, son groupe,
  si elle a une date, si elle existe au téléphone, son module.
- **La vignette « API »**, le journal des appels pour le développeur, est montrée au franchisé (`dj:8452`). La réserver
  au siège.
- **« Relire » n'existe que sur Opérationnel**, qui est aussi la seule page à se relire seule.
- **Les badges** de Commandes et Offres restent vides tant que la page n'a pas été ouverte une fois.
- **Commandes garde sa propre date** : prise du rail à la première ouverture, elle peut ensuite s'en écarter.

### 3.3 Le code commun

- **Des fonctions recopiées dans chaque module** :
  - 19 modules ont leur propre `esc` ;
  - 12 ont leur propre `lire` (et 7 leur `ecrire`) ;
  - les montants en euros sont formatés d'au moins 8 façons (2 décimales ou aucune, « — » ou 0 quand la valeur manque).

  Un même montant peut donc s'afficher « 1 234 € », « 1 234,00 € » ou « — ». Un fichier commun
  (`assets/js/dash-commun.js`) chargé avant les modules réglerait les trois.
- **Les mêmes routes, lues sous plusieurs clés** :
  - `/ventes/mensuel` : `valo|` (30 mois) et `mens` (16 mois) ;
  - `/ventes/stats` : `S.st` et `sv|` ;
  - `/exploitation/promos-magasin/produits` : `dashboard.js`, `offres.js` et `boite.js` ;
  - `/exploitation/promos-magasin` : lue puis relue avec `&frais=1` à chaque ouverture de Promotions ;
  - `/coffre/magasin` et `/formation/continue/magasin` : par `dashboard.js` et par leur module ;
  - `/dashboard/boite` : trois lecteurs.
- **`/dashboard/equipe/planning` est lue jusqu'à 4 fois** (jour, semaine, mois, période d'absence). Chaque appel relit
  employés, postes, produits, margin-heatmap, objectifs et 28 jours d'horaires (`panel/src/equipe.php:593-676`).

---

## 4. Les libellés : une même chose, plusieurs noms (sûr)

| La chose | Les noms trouvés |
|---|---|
| Le rang du magasin | « Ma place » (`dj:10113`), « Ta place dans le réseau » (`dj:10507`), « Place dans le réseau » |
| **La marge nette** | ventes − matière − rémunération dans les heures (`dj:10101`, `dj:11899`), mais le résultat net complet dans Rentabilité, Année et Trésorerie. **Deux sens pour un mot.** |
| Le coût des produits | « Coût matière », « Food cost », « Matière », « Marchandises » |
| Le coût du personnel | « Main-d'œuvre », « Labour », « Personnel », « frais de personnel », « Coût / ventes », « rémunération » |
| L'objectif | le budget ou le CA théorique en Semaine et Mois, l'engagement ou la rampe dans le résumé d'Année, alors qu'Année colore ses mois sur le budget |
| La formation | « Formations et suivi », « Dossier de formation », « Mon dossier de formation », « Se former » |
| Les tâches | « Tâches », « Tâches et checklists », « Tâches et contrôles » |
| « Comptoir » | la vente directe (Opérationnel), une commande prise au comptoir (Commandes) |
| « Offres » | les devis TF Buddy, les promotions et bundles (Les chiffres), les remises d'un bureau |
| « Bundle » | une catégorie du panel, le « X + Y » du Coach Vente |
| Articles par ticket | « Pièces par ticket », « art./ticket », « Articles par ticket », « art./client » |
| L'absence | trois intitulés de boutons différents |
| L'assistant | « Assistant IA », « Assistant », « Assistant du magasin » ; la vidéo « Les deux coachs » alors qu'il y a quatre personas |
| Le tutoiement | Primes dit « tu » (« tes vendeuses »), Mon équipe dit « vous » |

Autres libellés faux :

- « Top 10 réseau » est présenté comme « Nos 10 produits les plus vendus », et « 4 magasins du réseau » est écrit en dur
  (`dj:5690`).
- `offres.js:158` cite « Produits › Recette & marge », qui est un onglet de la fiche produit.
- Le message « reste dans sa vignette » (`dj:6520`) est faux hors d'Opérationnel.

---

## 5. Défauts trouvés en chemin (à traiter en premier)

1. **Une session de magasin reçoit les chiffres des autres magasins, avec leurs noms (sûr, vérifié).** L'écran n'affiche
   rien de nominatif, mais tout se lit dans les outils du navigateur. La garde (`shared/src/acces.php:354`) ouvre la
   route au préfixe et ne vérifie que les magasins que la requête nomme.
   - `GET /analyse/produits?mois=3` (Concurrence › Top 10) rend la grille de tout le réseau : les noms des magasins, les
     ventes de chaque produit par magasin et le CA total de chaque magasin (`tailles`,
     `consultant/src/analyse_produits.php:229-320`).
   - `/exploitation/periode` et `/exploitation/jour` rendent une ligne par magasin, nom compris (`'magasin' => $nom`,
     `shared/src/resultat.php:565`, `shared/src/endpoints.php:2343`). Le dashboard n'en garde que la sienne et calcule le
     rang.
   - `/pwa/tasks?date=` sans `shop` (Opérationnel, `dj:262`, `dj:2616`) construit les tâches de tous les magasins actifs
     (`shared/src/endpoints.php:381-406`).
   - Fidélité › Cartes › « Le réseau » nomme les autres magasins à l'écran (`dj:6807`). La règle de l'assistant et
     d'Analyse est pourtant de ne jamais les nommer (`analyse.js:21`).

   La correction : pour une session de magasin, le serveur rend le magasin et des repères anonymes (rang, médiane), comme
   le fait déjà `/analyse/produits/magasin`. Le Top 10 se calcule côté serveur.

   **Ce que le relevé complet a ajouté (29/11/2026).** Le cockpit tourne en accès « ouvert » depuis le 13/11/2026
   (`shared/bin/deploy.sh:329`). Dans ce mode, la garde de l'API ne s'applique pas : toute personne qui a l'adresse lit
   toute l'API, sans connexion. Cela comprend :
   - le numéro national et l'IBAN d'un employé en clair (`/ventes/equipe/profil?emp=…&voir=1`,
     `panel/src/profil_employe.php:497`) et la photo de sa carte d'identité (`/ventes/equipe/profil/carte`) ;
   - le P&L complet de chaque magasin (`/analyse/pnl/mois?tous=1`) ;
   - le classement des vendeuses avec leur nom, leur magasin et leur CA par heure (`/ventes/classement`) ;
   - les liens publics des rapports mensuels (`/pwa/reports`) ;
   - les sondes de débogage.

   **Décision du 29/11/2026 : l'accès reste ouvert, rien n'est changé.** L'anonymisation (maquette validée,
   `panel/docs/maquettes/audit-lot1-defauts/planche-1-confidentialite.png`) ne servirait qu'en accès fermé
   (`COCKPIT_ACCES=console`, un code par magasin) : elle est à reprendre si l'accès est refermé.
   Routes à anonymiser alors :
   - `/exploitation/jour` et `/exploitation/periode` ;
   - `/analyse/produits/magasin` ;
   - `/analyse/matieres/fiche` ;
   - `/fidelite/cartes` ;
   - `/leviers/magasins` ;
   - `/analyse/produits`.

   Routes à limiter au magasin de la session :
   - `/exploitation/rentabilite` ;
   - `/stores/perf` ;
   - `/pwa/tasks` et `/pwa/tasks/heatmap/mois` ;
   - les routes qui rendent tout le réseau sans `shop` : canaux, offres, invendus, réclamations, remarques de la tablette.

   Le plus simple serait de réduire `ACCES_FRANCHISE` aux chemins que les écrans appellent (`api-index.json`).
2. **« Retirer de l'horaire de la semaine » contredit la règle des absences (sûr, vérifié).**
   - Dans la fenêtre d'un service (`eq:820`), ce bouton a pour infobulle « Absent·e, en congé : tous ses services de la
     semaine sont supprimés ». À côté, « Absente ou en congé » garde les heures payées.
   - Le premier efface le coût d'une absence payée, alors que la règle du 27/11/2026 (`panel/CLAUDE.md`) veut qu'il reste
     au panel.
   - À faire : changer l'infobulle (« pour quelqu'un qui ne travaille plus cette semaine, sans contrat payé ») ou renvoyer
     vers « Absente ou en congé ».
3. **L'assistant affirme qu'aucun client n'a de carte de fidélité active (sûr, vérifié).** La phrase est écrite en dur :
   `'membresCarteActive' => 'aucun : la carte fidélité n'est activée chez aucun client'`
   (`panel/src/assistant_magasin.php:337`). Fidélité › Cartes compte pourtant des inscrits.
4. **La note Google et `/meta` sont refusées à une session de magasin en mode « console »** (déjà signalé dans
   `panel/src/LISEZMOI.md`, toujours vrai : ni `/marketing/avis` ni `/meta` ne sont dans `ACCES_FRANCHISE`). La carte du
   rail affiche alors une erreur, et la valeur du magasin perd ses charges normatives (à vérifier).
5. **La note du jour n'est plus affichée nulle part** (§2).
6. **Deux budgets différents pour la même semaine** (§1.5), et le même % du personnel qui diffère entre Mon équipe et le
   Résultat (§1.3).

---

## 6. Ordre proposé

1. **Le §5** (fait le 29/11/2026, sauf l'accès, laissé ouvert) : le bouton d'absence, la phrase de l'assistant ; la note
   du jour reste à décider (remettre ou retirer).
2. **Le nettoyage sans effet visible** (§2) : le code mort, les lectures inutiles, `visites.js` à la demande, l'assistant
   des promotions dans son fichier. Il retire environ 1 500 lignes de `dashboard.js` et 4 lectures toutes les 2 minutes.
3. **Un vocabulaire et un fichier commun** (§3.3, §4) :
   - une règle et un nom pour le coût du personnel (`personnelNiveau`) ;
   - un sens pour « marge nette » ;
   - un seul format des euros ;
   - une table des vues.
4. **Les fusions, qui changent l'écran et demandent une décision** :
   - Produits dans Analyse ;
   - Temps morts dans Mon équipe ;
   - Opérationnel allégé ;
   - Semaine et Mois sans le calendrier ni la frise des mois ;
   - Année réduite à un dessin par trimestre ;
   - Trésorerie › Budget & étude réduite à l'atterrissage ;
   - un seul endroit pour les réglages des mails ;
   - une fiche client.

---

## 7. Suivi

29/11/2026 : chaque changement a d'abord eu sa maquette avant / après, validée (`panel/docs/maquettes/audit-lot1-defauts/`,
`panel/docs/maquettes/audit-lot2/`).

**Fait :**
- **Le bouton « Retirer de l'horaire de la semaine »** : l'infobulle et la confirmation renvoient vers « Absente ou en
  congé » (§5.2).
- **L'assistant** lit les inscrits et les actifs de la carte de fidélité dans TF Buddy, au lieu de « aucun » écrit en
  dur (§5.3).
- **Le code mort** (§2) : 629 lignes et 51 Ko retirés de `dashboard.js` et `dashboard.css`, sans changement à l'écran
  (35 pages comparées au pixel près).
- **La note du jour** revient dans l'Opérationnel, au bureau, sous « La journée ».
- **Le plan d'action** est rebranché : l'adresse de la notification est acceptée, avec une entrée dans le rail.
- **Le personnel** (lot 3) : une règle de couleur, celle de Mon équipe, et un nom, « Personnel », partout (§1.3).
- **« Marge nette »** (lot 3) garde le sens du résultat ; dans les heures, « marge après personnel » (§4).

**Décidé sans changement :** l'accès au cockpit reste ouvert (§5.1).

**Pas encore fait :**
- les lectures superflues de l'Opérationnel (relues toutes les 2 minutes, peut-être utiles au téléphone, à vérifier) ;
- `visites.js` chargé à la demande ;
- les autres doublons de chiffres (§1) et de libellés (§4) ;
- les fusions de pages (§3).

**À signaler :** le plan de capture de la formation `formation/data/formation/dashboard-onglets/plans/art-dash-promos.json`
vise `.pm-liste` et `[data-pmcols]`, qui n'existaient déjà plus dans le dashboard avant le nettoyage.
