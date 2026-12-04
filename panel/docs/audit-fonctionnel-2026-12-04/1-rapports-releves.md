# 1 · Rapports et relevés : audit fonctionnel du 04/12/2026

Demande de Sam : « impression des relevés mensuels, journaliers ». Ce rapport compare le dashboard au menu « Analyses et
rapports » du panel TF Buddy (`views/page_components/navigation_items.twig:46-58`).

## Méthode et repères

- **Vu, données réelles.** Toutes les lectures sont des GET, sans aucune écriture :
  - les originaux TF Buddy, lus par le proxy (`atelierby.tfbuddy.com/api/v1`) ;
  - les mêmes documents servis par le cockpit en ligne (`/dashboard/rapports/*`, `/dashboard/analyse/*`,
    `/dashboard/caisse/resume-jour`).
- **Échantillon des données réelles :**
  - magasins 2, 3 et 4 ;
  - jours du 01/12 au 03/12/2026 ;
  - mois d'octobre et de novembre 2026.
- **Compte utilisé.** Le compte du cockpit, sans jeton de magasin. Ce que seul le compte du magasin peut lire est dans
  « Non vérifié ».
- **Vu au banc.** Port 8411, magasin 3, données fictives du simulateur.
- **Captures sur données réelles.** L'écran du banc reçoit, en GET, les réponses du cockpit en ligne pour le magasin 3,
  avec les noms des clients masqués.
- **Déduit.** Le code du dashboard et celui du panel TF Buddy (`TFB-Panel`). Je n'ai pas ouvert le panel lui-même
  (pas de session) : les colonnes « panel » citent son code.
- **Verdicts :**
  - **pareil** : comme le panel ;
  - **différent** : pas comme le panel ;
  - **manquant** : le panel l'a, le dashboard non ;
  - **cassé** : ne marche pas ou donne un faux chiffre.

## En bref

- **Les relevés se tirent du dashboard, identiques à TF Buddy.** Tous les fichiers ont été comparés :
  - 9 jours × 4 fichiers (rapport du jour au nouveau format, à l'ancien format, CSV des ventes, CSV du flux de caisse) ;
  - 6 mois × 4 fichiers.

  Le texte des PDF est identique (même taille, seule la date de génération change). Les CSV sont identiques à l'octet.
  Les PDF sont toujours en français.
- **Trois points bloquants :**
  1. Vendre › Analyse donne un faux chiffre d'affaires pour le magasin 3 (cache périmé).
  2. Les CSV du mois du plus gros magasin peuvent échouer : délai de 30 s, erreur « HTTP 0 ».
  3. La TVA et le net affichés à l'écran (Jour, Mois) ne sont pas ceux du rapport officiel. Le défaut vient du résumé
     TF Buddy, et le panel affiche les mêmes chiffres.

## Relevés comparés chiffre par chiffre (vu, données réelles)

### Jours

« Écran » désigne Rapports › Jour, qui lit le `daily-summary`. « PDF » désigne le rapport du jour de TF Buddy, à
l'identique dans le dashboard. Le CSV des ventes donne les mêmes tickets et le même TTC que le PDF dans les 9 cas.

| Magasin, jour | Tickets PDF = CSV | TTC PDF = brut écran | TVA du PDF | TVA écran | Écart | Fichiers dashboard = TF Buddy |
|---|---|---|---|---|---|---|
| 2, 01/12 | 281 | 4 246,66 € | 240,38 € | 253,02 € | +12,64 € | 4/4 |
| 2, 02/12 | 294 | 4 342,57 € | 248,79 € | 263,05 € | +14,26 € | 4/4 |
| 2, 03/12 | 279 | 5 166,50 € | 292,44 € | 308,47 € | +16,03 € | 4/4 |
| 3, 01/12 | 161 | 2 280,56 € | 131,50 € | 138,81 € | +7,31 € | 4/4 |
| 3, 02/12 | 158 | 2 050,82 € | 116,43 € | 121,76 € | +5,33 € | 4/4 |
| 3, 03/12 | 147 | 2 938,16 € | 169,76 € | 176,70 € | +6,94 € | 4/4 |
| 4, 01/12 | 150 | 2 756,75 € | 156,04 € | 160,76 € | +4,72 € | 4/4 |
| 4, 02/12 | 160 | 1 793,60 € | 101,52 € | 105,45 € | +3,93 € | 4/4 |
| 4, 03/12 | 150 | 2 486,65 € | 140,75 € | 144,40 € | +3,65 € | 4/4 |

**Points vérifiés et égaux entre le PDF et le CSV :**

- TVA par taux : bloc « SUMMARY » du CSV, `total_vat_6_perc_value` et `total_vat_21_perc_value`.
- Modes de paiement : espèces, cartes, Sodexo, Monizze, Payonic, boutique en ligne, SumUp, différés.
- Ventes directes et ventes liées aux factures.
- Flux de caisse : RECETCAIS = ventes directes.

**Cause de l'écart de TVA.** La TVA de l'écran (et du `daily-summary`) vaut à peu près TTC × taux. Exemple : 253,02 €
= 4 246,66 € × 5,96 %. Le rapport, lui, calcule TTC × 6/106 = 240,38 €. Sur le CSV, 507 lignes sur 566 du
01/12 (magasin 2) portent une TVA = TTC × taux. Le net de l'écran (TTC − TVA) est donc faux d'autant.

### Mois

| Magasin, mois | Tickets du PDF | TTC du PDF = brut avant corrections | Corrections : écran = PDF | TVA du PDF | TVA écran | Fichiers dashboard = TF Buddy |
|---|---|---|---|---|---|---|
| 2, 10/2026 | 9 314 | 154 797,40 € | 0 = 0,00 € | 8 768,64 € | 9 247,68 € (+479,04) | 4/4 |
| 2, 11/2026 | 8 942 | 163 291,22 € | 0 = 0,00 € | 9 260,94 € | 9 719,16 € (+458,22) | 4/4, voir note 1 |
| 3, 10/2026 | 4 178 | 60 493,47 € | 0 = 0,00 € | 3 453,93 € | 3 624,27 € (+170,34) | 4/4 |
| 3, 11/2026 | 4 429 | 65 824,46 € | 3 corrections, −61,10 € = « Impact comptable des corrections −61,10 € » | 3 751,27 € | 3 921,94 € (+170,67) | 4/4 |
| 4, 10/2026 | 4 712 | 58 895,11 € | 1 correction, −21,90 € = −21,90 € | 3 333,69 € | 3 501,47 € (+167,78) | 4/4 |
| 4, 11/2026 | 4 603 | 60 018,17 € | 0 = 0,00 € | 3 397,25 € | 3 548,54 € (+151,29) | 4/4 |

**Note 1, magasin 2, novembre.** Au premier passage, le CSV des ventes et le CSV du flux de caisse ont rendu 502 après
30,3 s, avec « TF Buddy ne rend pas ce fichier (HTTP 0). ». Au second passage, ils ont rendu 200 en 14,8 s et 14,6 s,
identiques à l'octet. TF Buddy, lu en direct, met 15 à 21 s.

**Autres constats :**

- Le « brut après corrections » de l'écran est égal au `total_sales` du résumé mensuel. Exemple : magasin 3, novembre,
  65 763,36 € = 65 824,46 € − 61,10 €.
- Tickets du résumé mensuel, que lit l'onglet Efficacité. Ils sont égaux au PDF, sauf pour le magasin 2 en octobre :
  9 158 dans le résumé, 9 314 sur le PDF. C'est le résumé de TF Buddy, que le panel lit aussi.

## Rapports › Jour

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Choix du jour, borné à aujourd'hui | `views/report/sale/daily.twig:48` (`max` = aujourd'hui), route `/reports/sales/daily` (`core/Routes/Document/ReportRoutes.php:20`) | `panel/public/dashboard/rapports.js:176-187` ; serveur `panel/src/rapports_tfb.php:61-82` | pareil | Banc : `max` = aujourd'hui, › désactivé aujourd'hui, une date future saisie est ignorée. En ligne : date future, 2026-02-30 et format faux renvoient tous 400 avec un message clair. |
| Rapport du jour, PDF au nouveau format | `ReportRoutes.php:57`, API `daily/new` | `rapports_tfb.php:365` → `doc_magasin.php:387` (`dmOriginal`) | pareil | Réel, 9 jours sur 9 : texte identique. Banc : l'aperçu s'ouvre. |
| PDF à l'ancien format | `ReportRoutes.php:51`, API `daily` | `rapports_tfb.php:366` | pareil | Réel, 9 sur 9. Chez TF Buddy, le nouveau et l'ancien format donnent aujourd'hui le même texte. |
| CSV des ventes | `ReportRoutes.php:62` | `rapports_tfb.php:367` | pareil | Réel, 9 sur 9, identique à l'octet. Banc : `Ventes-2026-12-03.csv`. |
| CSV du flux de caisse | `ReportRoutes.php:82` | `rapports_tfb.php:368` | pareil | Réel, 9 sur 9, identique à l'octet. |
| Résumé des corrections : brut, nombre créé et annulé | `daily.twig:91-127`, `SalesReportController.php:119` (`daily-summary`) | `rapports_tfb.php:85-102`, `:142-153` | pareil | Réel : le brut est égal au TTC du PDF, 9 sur 9 ; 0 correction ces jours-là. |
| TVA et net du résumé | mêmes champs (`daily.twig:91-127`) | `rapports_tfb.php:89-90` (`correction_financials.tax` et `net`) | **cassé** (pareil au panel) | Réel : TVA de +3,65 à +16,03 € au-dessus du rapport, voir le tableau. Capture `captures/rapports-jour-tva-du-resume.png` (magasin 3, 03/12 : 176,70 € au lieu de 169,76 €). |
| Une seule TVA, sans détail par taux | idem | idem | pareil | Le PDF et le CSV donnent le détail par taux. |
| Par mode de remboursement | `daily.twig:172-177` (`name` ou `code`) | `rapports_tfb.php:95` | pareil | Réel (mois) : « CASH », « CARD » en code brut. |
| Lien vers Caisse › Corrections | `daily.twig:96`, `:182`, toujours présent (`created_from` = `created_to` = le jour) | `rapports.js:185` (seulement si une correction a été créée ou annulée), `:416` | différent | Banc, 3 corrections fictives : le lien ouvre Caisse › Corrections, « Les corrections faites le 03/12/2026 : 3 ». Réel, magasin 3, 03/12, 0 correction : pas de lien (même capture). |
| Langue des documents | `core/ApiClient.php:49` (`Accept-Language`) | `shared/src/panel_api.php:376-395` (sans `Accept-Language`) | pareil | Réel, magasin 4 : PDF identique en `nl`, `en` et `pl`, toujours en français. |

## Rapports › Mois

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Choix du mois, borné à ce mois-ci | `monthly.twig:48` | `rapports.js:137`, `:427` ; `rapports_tfb.php:61-82` | pareil | Banc : ‹ et ›. En ligne : mois futur ou invalide renvoie 400. |
| Rapport du mois, PDF au nouveau format et à l'ancien | `ReportRoutes.php:72`, `:67` | `rapports_tfb.php:376-377` | pareil | Réel, 6 mois sur 6 : texte identique (4 à 24 pages, 4 à 10 s). |
| CSV du mois | `ReportRoutes.php:77` | `rapports_tfb.php:378`, `:436-440` | **cassé** (par moments) | Réel : identique à l'octet, 6 sur 6. Magasin 2, novembre : 502 après 30,3 s au premier essai (note 1). |
| CSV du flux de caisse du mois | pas de bouton dans `monthly.twig` | `rapports_tfb.php:379` | en plus | Réel : identique à l'octet, 6 sur 6 ; même échec au premier essai pour le magasin 2 en novembre. |
| Résumé des corrections : brut, nombre, par mode | `monthly.twig`, `SalesReportController.php:127` | `rapports_tfb.php:156-198` | pareil | Réel : magasin 3, novembre, 3 corrections, −61,10 € (CASH) ; magasin 4, octobre, 1 correction, −21,90 € (CARD). Égal à la « SYNTHÈSE DES CORRECTIONS » du PDF. |
| TVA et net du résumé | idem | `rapports_tfb.php:89-90` | **cassé** (pareil au panel) | Réel : de +151 à +479 € par mois au-dessus du PDF. |
| Liens « corrections du mois » et « ventes du mois corrigées plus tard » | `monthly.twig:86`, `:123`, `:317-318` | aucun (`rapports.js:190-199`) | **manquant** | Banc et réel : pas de lien au niveau du mois. Capture `captures/rapports-mois-sans-lien-corrections.png`. |
| Corrections faites plus tard | `monthly.twig:123`, `:361` ; `SalesReportController.php:139-153` | `rapports_tfb.php:163`, `:173-185` ; `rapports.js:203`, `:207` | non vérifié en réel, message trompeur | Réel : `tard` = null pour les 6 mois (compte du cockpit, 401 en direct). L'écran dit « TF Buddy ne rend pas les corrections faites plus tard sur ce mois. », sans la raison. Banc : une ligne ouvre `caisse/correction?id=880`. |
| Factures reportées : montants | `monthly.twig:163-195`, `:274-310` | `rapports_tfb.php:186-196` ; `rapports.js:213-224` | pareil | Réel : magasin 2, octobre, sorties 3 / 225,20 € ; novembre, entrées 3 / 225,20 € ; magasin 3, novembre, entrées 26 / 6 189,57 € ; magasin 4, octobre, entrées 1 / 127,50 €. Égal aux « Documents de transfert » du PDF. |
| Factures reportées : nombre | `monthly.twig:288-292` (`invoices_count`, `transactions_count`) | `rapports.js:221` (nombre de lignes) | différent | Réel, magasin 3, octobre, entrées : l'écran dit « 25 factures · 3 230,10 € » ; le PDF dit « Factures : 19 \| Transactions : 40 », pour le même TTC. Une facture couvrant plusieurs mois source compte plusieurs fois. |
| PDF des factures reportées | `InvoicePeriodTransferReportRoutes.php` | `rapports_tfb.php:380-381` | pareil (déduit) | Réel, magasin 3, novembre, entrées : 200, « Factures : 26 \| Transactions : 47 », 6 189,57 €, comme la section du rapport mensuel. L'original direct renvoie 401. |

Le « PDF des factures du mois » n'est pas lié à cet écran : seules les factures reportées le sont. Il est laissé à la
part Factures.

## Rapports › Période

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Du / au | `range.twig:48`, `:54` ; `ReportService.php:50-70` (inverse les dates sans le dire si du > au) | `rapports.js:229-263` ; `rapports_tfb.php:61-82` (au plus 366 jours) | différent (plus strict, voulu) | Banc : « La date de début vient après celle de fin. » et « Une période d'au plus 366 jours. ». En ligne : 400 pour du > au, plus de 366 jours, fin dans le futur. |
| Flux de caisse, CSV | `ReportRoutes.php:88` | `rapports_tfb.php:390` | pareil | Réel, magasin 3, du 01/12 au 03/12 : identique à l'octet. |
| Flux de caisse réparti (`splitted`), CSV | `ReportRoutes.php:95` | `rapports_tfb.php:391` | pareil | Réel, idem : identique à l'octet. |
| Raccourcis (mois d'avant…) | aucun | `rapports.js:229-263` | en plus | Banc : « mois d'avant » remplit du et au. |

## Rapports › Ventes et marge

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Deux dates obligatoires | `margin.twig:9-10` (`required`) | `rapports.js:229-263` ; `rapports_tfb.php:61-82` | pareil | Banc. |
| PDF | `ReportRoutes.php:6`, `:14` → API `marge` (`SalesReportController.php:30-59`) | `rapports_tfb.php:392` | pareil (déduit) | Réel : le dashboard rend 200 (magasin 3, du 01/12 au 03/12). L'original direct renvoie 401, donc pas de comparaison. Le document de TF Buddy porte lui-même des défauts (voir « Côté TF Buddy »). |
| CSV | `ReportRoutes.php:10`, `SalesReportController.php:61-87` | `rapports_tfb.php:393` | pareil (déduit) | Réel : 117 lignes ; la somme de `sales_net`, 4 070,81 €, est égale au « Montant » du PDF. L'original direct renvoie 401. |

## Rapports › Objectifs

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Objectifs du mois | `/analysis/targets` | `rapports_tfb.php:201-211` ; `rapports.js:281-297` | non vérifié en réel | Banc : mesures, niveaux, sources. Réel avec le compte du cockpit : `mesures: []`, donc l'écran dirait « TF Buddy n'a pas d'objectif pour … » (`rapports.js:287`). |
| PDF composé et CSV | aucun PDF dans le panel | `rapports_tfb.php:458-496`, `:429-430` | différent | Banc : `Objectifs-Gosselies-2026-12.csv` (BOM UTF-8, « ; »). Réel : le titre porte la raison sociale (« Objectifs <raison sociale> 2026-11 », magasins 2 et 4), pas le libellé « Atelier by … - <ville> » des rapports TF Buddy. |

## Rapports › Efficacité

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Mois par mois : CA, tickets, panier, B2B, webshop, personnel | `/analysis/revenue` (`RevenueController.php`, `revenue_dashboard.twig`) | `rapports_tfb.php:270-350` ; `rapports.js:319-354` | pareil | Réel, magasin 3, octobre et novembre : CA 60 493 € et 65 763 €, tickets 4 178 et 4 429, égaux au résumé mensuel. En ligne : plus de 24 mois ou bornes inversées renvoient 400. |
| Pertes inconnues comptées 0 | `revenue_dashboard.twig:679`, `:1094` (absent = 0) | `rapports_tfb.php:348` ; `rapports.js:330`, `:349` | pareil au panel, trompeur | Réel : chaque mois affiche « — », mais le résumé dit « pertes 0,0 % » et le total « 0,0 % ». Capture `captures/rapports-efficacite-pertes-zero.png`. |
| Valeur estimée du magasin | méthode du panel | `rapports_tfb.php:290-305` | pareil (déduit) | Réel : « trois mois complets au moins… », car TF Buddy ne donne pas `net_income`. |

## Rapports › Réseau

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Libellés des mesures | `/analysis/insights`, libellés dans la langue de l'utilisateur (`ApiClient.php:49`) | `rapports_tfb.php:48-54` (`RPT_MESURES`), `:244` | **différent** | Réel, novembre : 4 mesures, dont « Śr. produktów na paragon » (en polonais). Capture `captures/rapports-reseau-libelle-polonais.png`. |
| Articles par ticket | décimales | `rapports.js:267` (`nf(v, 0)` pour `count`) | différent | Réel, magasin 3 : 4,46 / 4,35 / 4,46 affichés « 4 / 4 / 4 », écart « + 0 » (+2,6 %). Même capture. |
| Écart arrondi compté « moins bien » | — | `rapports_tfb.php:242-249` | différent (confort) | Banc : « Clients pro + 0 » et « Pertes + 0,0 pt » rangés en « moins bien ». |
| Les autres magasins ne sont pas nommés | — | `rapports_tfb.php:233` | pareil (voulu) | Réel : seuls la moyenne et le meilleur sont montrés. |

## Vendre › Analyse

Le banc ne sert pas `/dashboard/analyse/*`. Ce qui suit vient des réponses JSON et de l'export lus en ligne (GET), pas
de l'écran.

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Le Jour : CA par produit | `statistics/sales/product-category-groups` (même source que le panel) | `panel/src/dashboard_analyse.php:134-145` → `consultant/src/analyse_produits.php:99-128` | **cassé** (magasin 3) | Voir le tableau qui suit. Capture `captures/rapports-analyse-cache-perime.png` (nom légal masqué). |
| Tous les produits, autres périodes | idem | `dashboard_analyse.php:228`, `:332`, `:376` (même cache) | **cassé** (magasin 3) | Tranche du 30/11 au 03/12 : 9 591,60 € contre 9 371,84 € chez TF Buddy. Une tranche jamais mise en cache (du 01/12 au 03/12) donne exactement 7 284,44 €, comme TF Buddy. |
| Export PDF | aucun export dans le panel | `dashboard_analyse.php:471-525` | différent | Réel, magasin 3, 03/12 : les chiffres sont ceux de l'écran (CA TTC 3 137 €, donc faux). L'en-tête et le nom du fichier portent la raison sociale (`doc_magasin.php:93`, `:319`), soit pour le magasin 3 des noms de personnes, au lieu du libellé du magasin. |

| Magasin, jour | Analyse (dashboard) | `product-category-groups` lu à neuf | Rapport du jour (Z) |
|---|---|---|---|
| 3, 01/12 | 2 287,35 € | 2 280,56 € | 2 280,56 € |
| 3, 02/12 | 2 079,55 € | 2 065,72 € | 2 050,82 € |
| 3, 03/12 | 3 137,30 € | 2 938,16 € | 2 938,16 € |
| 2, du 01/12 au 03/12 | = lu à neuf | 4 246,66 € / 4 342,57 € / 5 181,40 € | 4 246,66 € / 4 342,57 € / 5 166,50 € |
| 4, du 01/12 au 03/12 | = lu à neuf | 2 786,55 € / 1 823,40 € / 2 531,35 € | 2 756,75 € / 1 793,60 € / 2 486,65 € |

**Cause (déduite).** `apTranches2` tient pour définitive toute tranche dont la fin est passée (`$close = $au <
date('Y-m-d')`). Une tranche écrite avant un changement fait plus tard chez TF Buddy reste donc figée pour toujours.
L'écart principal du 03/12 est « Plateau mini sandwiches – 20 pièces » : 484,00 € dans le cache, 305,80 € chez TF
Buddy aujourd'hui, ce qui ressemble à une remise de facture faite après coup.

Les écarts entre le `product-category-groups` lu à neuf et le Z (magasins 2 et 4) sont du côté de TF Buddy : voir
« Côté TF Buddy ».

## Opérationnel › résumé du jour (`/dashboard/caisse/resume-jour`)

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Sur place, à emporter, livraison | `statistics/sales/hourly-distribution` | `panel/src/caisse.php:874-883` | pareil | Réel, magasin 3, 03/12 : 17 + 130 + 0 = 147, égal aux tickets du rapport du jour. |
| Coût incomplet | `daily-summary` | `caisse.php:874-883` | pareil | Réel : 351 lignes, égal aux lignes du CSV ; 259 lignes au coût connu, 92 sans. |
| Première et dernière vente par vendeur | `statistics/sales/employees` | idem | pareil | Réel : 3 vendeurs. |

## Côté TF Buddy (à signaler à TF Buddy ; le dashboard ne fait que relayer)

- `daily-summary` et `monthly-summary` calculent la TVA comme TTC × taux. Le net qui s'en déduit est faux, et le panel
  affiche les mêmes chiffres.
- Magasin 2, octobre : `monthly-summary` donne 9 158 tickets et un panier de 16,90 €, le rapport 9 314 tickets et
  16,62 €.
- `product-category-groups` ne donne pas le même total que le Z. Exemples :
  - magasin 2, 03/12 : +14,90 € (« Bombe Chocolat » 29,80 € contre 14,90 € dans le CSV) ;
  - magasin 4, 01/12 et 02/12 : +29,80 € ;
  - magasin 4, 03/12 : +44,70 €.

  Le dashboard et le panel lisent tous deux ces statistiques.
- Le PDF de « Ventes et marge » :
  - porte la clé brute « financial_summary » ;
  - affiche chaque montant suivi de « 262145 » (par exemple « 37.60262145 »).

  Son « Montant » (4 070,81 € HT, magasin 3, du 01/12 au 03/12) ne correspond pas au HT des trois rapports du jour
  (6 851,85 €) ; je n'en ai pas trouvé la raison.
- Les PDF au nouveau et à l'ancien format donnent aujourd'hui le même texte.

## À corriger

### 1 · Bloquant

1. **Analyse : les tranches passées restent en cache pour toujours, d'où un faux CA** (magasin 3 : 3 137,30 € au lieu
   de 2 938,16 € le 03/12).
   - Où : `consultant/src/analyse_produits.php:105-107`.
   - Correctif : ne tenir une tranche pour définitive que si le cache a été écrit plus de 7 jours après `au`, sinon la
     relire au plus toutes les heures, et purger les clés `apB*` existantes.
2. **CSV du mois et flux de caisse du mois : 502 après 30 s, avec « HTTP 0 »**, pour le magasin 2 (TF Buddy met 15 à
   21 s).
   - Où : `shared/src/panel_api.php:376` (`binaire`, `$timeout = 30`), appelé par `panel/src/tfb_appel.php:103`,
     `:106` et `panel/src/rapports_tfb.php:437`.
   - Correctif : passer 120 s pour les rapports, et dire « TF Buddy met trop de temps, réessayez » quand le code est 0.
3. **TVA et net de Rapports › Jour et › Mois faux face au rapport officiel** (de +3,65 € à +16,03 € par jour, de
   +151 € à +479 € par mois ; le panel affiche les mêmes).
   - Où : `panel/src/rapports_tfb.php:89-90`.
   - Correctif : prendre la TVA par taux du bloc « SUMMARY » du CSV (`total_vat_*_perc_value`, `total_vat_*_perc_net`)
     ou n'afficher que le brut, et signaler le défaut à TF Buddy.

### 2 · Différent

4. **Mois : pas de liens « corrections du mois » ni « ventes du mois corrigées plus tard »** (le panel les a dans
   `monthly.twig:317-318`).
   - Où : `panel/public/dashboard/rapports.js:190-199`.
   - Correctif : deux liens vers Caisse › Corrections, comme `corr-jour` (`rapports.js:416`), sur le mois entier.
5. **Réseau : un libellé en polonais.**
   - Où : `panel/src/rapports_tfb.php:48-54` et `:244`.
   - Correctif : ajouter `avg_products_per_transaction` à `RPT_MESURES` (« Articles par ticket ») et envoyer
     `Accept-Language: fr` (`shared/src/panel_api.php:101`).
6. **Réseau : les articles par ticket sont arrondis à l'unité** (4,46 affiché « 4 », écart « + 0 »).
   - Où : `panel/public/dashboard/rapports.js:267`.
   - Correctif : afficher une décimale pour cette mesure.
7. **Factures reportées : le nombre de lignes est présenté comme un nombre de factures** (25 au lieu de 19 factures et
   40 transactions).
   - Où : `panel/public/dashboard/rapports.js:221`, `panel/src/rapports_tfb.php:186-196`.
   - Correctif : reprendre `summary.invoices_count` et `transactions_count` de TF Buddy.
8. **Documents composés (Objectifs PDF et CSV, export Analyse) : la raison sociale au lieu du libellé du magasin**,
   avec des noms de personnes pour le magasin 3.
   - Où : `panel/src/doc_magasin.php:93`, `:319` ; `panel/src/dashboard_analyse.php:521-524`.
   - Correctif : nommer le document d'après le libellé TF Buddy du magasin ou sa ville, et garder la raison sociale
     pour le pied légal.
9. **« Corrections faites plus tard » : l'écran dit « TF Buddy ne rend pas » sans dire que l'accès est refusé.**
   - Où : `panel/src/rapports_tfb.php:173-175`, `panel/public/dashboard/rapports.js:203`.
   - Correctif : distinguer le refus (401 ou 403) de l'absence, et le dire.

### 3 · Confort

10. **Jour : le lien vers Corrections n'apparaît que s'il y a des corrections** (le panel le montre toujours).
    - Où : `panel/public/dashboard/rapports.js:185`.
    - Correctif : le montrer toujours, ou garder ce choix en l'assumant.
11. **Mode de remboursement en code brut** (« CASH », « CARD »).
    - Où : `panel/src/rapports_tfb.php:95`.
    - Correctif : une table de libellés (Espèces, Carte…).
12. **Efficacité : « pertes 0,0 % » quand TF Buddy ne donne pas les pertes.**
    - Où : `panel/src/rapports_tfb.php:348`, `panel/public/dashboard/rapports.js:330`, `:349`.
    - Correctif : `pertes` = null si aucun mois n'a de `pertesMontant`.
13. **Réseau : un écart arrondi à « + 0 » est compté « moins bien ».**
    - Où : `panel/src/rapports_tfb.php:242-249`.
    - Correctif : `moinsBien` seulement si l'écart affiché n'est pas nul.
14. **La date du jour est celle du navigateur, pas celle de Bruxelles** (déduit).
    - Où : `panel/public/dashboard/rapports.js:39`.
    - Correctif : `Intl.DateTimeFormat` avec `timeZone: 'Europe/Brussels'`.
15. **Le jour et le mois choisis se perdent au rechargement** (déduit : seul `rp` est dans l'URL).
    - Où : `panel/public/dashboard/dashboard.js:363`.
    - Correctif : écrire aussi le jour et le mois dans l'URL.

## Non vérifié

- **Corrections faites plus tard, objectifs, `daily-summary` en direct.** Il faut le jeton TF Buddy d'un magasin. En
  direct, le proxy renvoie 401 pour `original-period-later-corrections`, `statistics/daily-summary` et
  `monthly/invoice-period-transfers`.
- **Objectifs vides.** Avec le compte du cockpit, `mesures: []` : je ne sais pas si le magasin n'a pas d'objectif ou si
  l'accès manque.
- **Ventes et marge, PDF et CSV.** L'original renvoie 401 en direct. Ils sont pareils par déduction : même route API
  que le panel.
- **Les écrans du panel TF Buddy eux-mêmes.** Je n'avais pas de session : le côté panel vient de son code.
  - Je ne sais pas si le mode de remboursement y est traduit grâce à `Accept-Language`.
  - Je ne sais pas combien de mesures « Comparaison des magasins » y montre.
- **Vendre › Analyse à l'écran.** Le banc ne sert pas `/dashboard/analyse/*` : l'écran n'a pas été vu.
- **Concurrence et Comparaison des prix.** Elles sont dans le même menu du panel, mais le dashboard les traite ailleurs
  (`panel/src/concurrents_tfb.php`) : hors de cette part.
- **La tenue de TF Buddy avec un délai de 120 s.** Le correctif n'a pas été essayé, et je ne sais pas à quelle
  fréquence le délai de 30 s est dépassé.
- **Une erreur de page au banc**, « Failed to read the 'localStorage' property … Access is denied », sans doute venue
  de l'aperçu du document : l'origine n'est pas localisée.
- **Le PDF des factures du mois.** Il n'est pas lié à Rapports : il est laissé à la part Factures.
