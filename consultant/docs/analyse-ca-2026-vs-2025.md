# CA 2026 vs 2025 — l'année et le mois de décembre

Lu le 30/12/2026 par l'API TF Buddy (lecture seule) : `GET /shops/{s}/statistics/monthly-summary` (le Z mensuel,
« Ventes TVAC » du P&L) et `GET /shops/{s}/statistics/sales/kpis?date_from&date_to` (jour par jour).
Tous les montants sont **TVAC**.

## Précautions de lecture

- **Périodes alignées** : 2026 n'est pas fini. Toutes les comparaisons s'arrêtent au **29 décembre** des deux années
  (le 30/12/2026 est en cours, le 31 reste à faire).
- **Bug connu** : à Gosselies, le Z du 15 au 30/06/2025 est doublé dans `monthly-summary` (77 227,90 € au lieu de
  52 028,05 €). Les chiffres ci-dessous viennent de `sales/kpis`, qui n'a pas ce défaut ; le −33 % de juin est donc
  un artefact, la réalité est −0,6 %.
- **Périmètre** : Halle a ouvert en février 2026 (pas de N-1), Sombreffe fin avril 2025 (N-1 partiel). D'où une
  lecture « réseau » et une lecture « à périmètre comparable ».

## 1. L'année (1er janvier → 29 décembre)

| Magasin | 2025 | 2026 | Écart | % | Tickets 25 → 26 | Panier 25 → 26 |
|---|---:|---:|---:|---:|---:|---:|
| Corbais | 1 790 452 | 1 836 188 | +45 735 | **+2,6 %** | 106 115 → 102 987 (−2,9 %) | 16,87 → 17,83 (+5,7 %) |
| Gosselies | 651 068 | 693 156 | +42 088 | **+6,5 %** | 44 937 → 49 009 (+9,1 %) | 14,49 → 14,14 (−2,4 %) |
| Sombreffe | 436 680 | 656 314 | +219 634 | +50,3 %* | 37 728 → 53 747 | 11,57 → 12,21 |
| Halle | — | 556 195 | +556 195 | nouveau | — → 44 532 | — → 12,49 |
| **Réseau** | **2 878 200** | **3 741 852** | **+863 651** | **+30,0 %** | 188 780 → 250 275 | 15,25 → 14,95 |

\* Sombreffe n'a ouvert que fin avril 2025 : les +50 % mélangent croissance et montée en puissance.

**À périmètre comparable** (mêmes magasins, mêmes mois) :

| Périmètre | 2025 | 2026 | % |
|---|---:|---:|---:|
| Corbais + Gosselies (12 mois des deux côtés) | 2 441 520 | 2 529 343 | **+3,6 %** |
| Sombreffe, mai → 29/12 seulement | 432 015 | 454 682 | **+5,2 %** |
| **Total comparable** | **2 873 536** | **2 984 025** | **+3,8 %** |

Donc : **+30 % de CA réseau, dont +3,8 % de croissance réelle** ; le reste vient de Halle (556 k€) et des quatre
premiers mois de Sombreffe (202 k€).

### D'où vient la croissance comparable

- **Corbais** : la fréquentation baisse (−3 128 tickets sur l'année, en recul 9 mois sur 12), le panier la compense
  largement (+0,96 €, +5,7 %). Croissance de valeur, pas de trafic.
- **Gosselies** : l'inverse — +4 072 tickets (+9,1 %) et un panier qui cède 2,4 %. Le rattrapage se concentre sur
  juillet (+38 %, un mois 2025 très faible : 81 tickets/jour contre 119 cette année), octobre (+15 %) et janvier
  (+13 %) ; septembre recule nettement (−17,6 %).
- **Sombreffe**, sur mai→décembre : −3,2 % de tickets, +8,8 % de panier (11,60 → 12,62).
- **B2B** : 171 889 € → 268 687 € (**+56 %**), soit 7,2 % du CA réseau 2026. Sombreffe (5 145 → 54 154) et
  Gosselies (33 819 → 59 789) font l'essentiel de la progression.

### Mois par mois (Z mensuel, écart % 2026/2025)

| Mois | Corbais | Gosselies | Sombreffe |
|---|---:|---:|---:|
| Janvier | +1,6 % | +13,1 % | n/a |
| Février | −3,9 % | +5,7 % | n/a |
| Mars | +9,8 % | +4,8 % | n/a |
| Avril | +5,7 % | +10,9 % | n/a |
| Mai | +3,5 % | +5,9 % | −7,1 % |
| Juin | +5,7 % | −0,6 % (corrigé) | +2,2 % |
| Juillet | +0,6 % | +38,3 % | −8,9 % |
| Août | +1,6 % | +7,6 % | −16,8 % |
| Septembre | −5,6 % | −17,6 % | +14,1 % |
| Octobre | +1,8 % | +15,3 % | +11,3 % |
| Novembre | +5,5 % | +0,2 % | +18,1 % |
| Décembre (1–29) | +2,1 % | +8,5 % | +23,3 % |

## 2. Décembre (1er → 29 décembre)

| Magasin | 2025 | 2026 | Écart | % | Tickets | Panier |
|---|---:|---:|---:|---:|---:|---:|
| Corbais | 167 759 | 171 339 | +3 579 | **+2,1 %** | 9 088 → 9 030 (−0,6 %) | 18,46 → 18,97 |
| Gosselies | 69 453 | 75 322 | +5 869 | **+8,5 %** | 4 363 → 4 622 (+5,9 %) | 15,92 → 16,30 |
| Sombreffe | 57 324 | 70 667 | +13 343 | **+23,3 %** | 4 856 → 5 140 (+5,8 %) | 11,80 → 13,75 |
| Halle | — | 69 507 | +69 507 | nouveau | — → 4 956 | — → 14,02 |
| **Réseau** | **294 537** | **386 835** | **+92 299** | **+31,3 %** | 18 307 → 23 748 | 16,09 → 16,29 |
| **Comparable (3 magasins)** | **294 537** | **317 328** | **+22 791** | **+7,7 %** | 18 307 → 18 792 (+2,6 %) | 16,09 → 16,89 (+5,0 %) |

Décembre comparable fait donc **deux fois mieux que l'année** (+7,7 % contre +3,8 %), porté autant par le trafic
(+2,6 %) que par le panier (+5,0 %).

### Le détail des blocs (périmètre comparable)

| Bloc | 2025 | 2026 | Écart | % | Tickets |
|---|---:|---:|---:|---:|---:|
| 1–7 déc. | 70 702 | 79 569 | +8 867 | +12,5 % | +1,0 % |
| 8–14 déc. | 70 589 | 77 207 | +6 618 | +9,4 % | +2,6 % |
| 15–21 déc. | 71 652 | 77 002 | +5 350 | +7,5 % | +0,4 % |
| 22–23 déc. | 19 949 | 22 795 | +2 846 | +14,3 % | +5,2 % |
| **24 déc. (réveillon)** | **17 134** | **14 986** | **−2 147** | **−12,5 %** | **+3,5 %** |
| 25–27 déc. | 25 950 | 28 401 | +2 451 | +9,4 % | +8,1 % |
| 28–29 déc. | 18 560 | 17 368 | −1 193 | −6,4 % | +7,4 % |

### Le point noir : le 24 décembre

C'est le seul jour vraiment en recul, et il l'est **partout**, avec un trafic pourtant stable ou en hausse : ce n'est
pas la clientèle qui a manqué, c'est le montant de chaque passage.

| Magasin | 24/12/2025 | 24/12/2026 | Panier 2025 → 2026 |
|---|---:|---:|---:|
| Corbais | 7 469 € (383 tk) | 7 131 € (400 tk) | 19,50 → 17,83 (−8,6 %) |
| Gosselies | 5 080 € (247 tk) | 4 428 € (260 tk) | 20,57 → 17,03 (−17,2 %) |
| Sombreffe | 4 585 € (252 tk) | 3 427 € (253 tk) | 18,19 → 13,55 (−25,5 %) |
| Halle | — | 3 130 € (218 tk) | — → 14,36 |

Le 28–29 décembre est dans le même cas (−6,4 % de CA avec +7,4 % de tickets). Autrement dit : en 2026, les clients
des jours de fête sont venus au moins aussi nombreux mais ont acheté plus petit — moins de grosses commandes
(bûches, plateaux, commandes de fête) ou un report vers des produits moins chers. C'est la piste à creuser, par
produit, sur ces trois jours.

À noter aussi un décalage de calendrier : le 1er décembre 2025 tombait un lundi, celui de 2026 un mardi ; 2025 avait
cinq lundis (jours faibles) et 2026 cinq mardis — l'effet est à peu près neutre sur le mois.

## 3. Ce qui reste à faire

Les 30 et 31 décembre 2025 avaient pesé **24 635 €** sur les trois magasins comparables (7 911 € le 30, 16 724 € le
31). À 16 h ce 30/12/2026, le réseau est à 12 293 € sur la journée (dont 10 116 € sur le périmètre comparable).
En prolongeant la tendance du mois, décembre 2026 devrait atterrir autour de **415 à 420 k€** pour le réseau,
contre 319 172 € en 2025 — soit environ **+30 % réseau et +7 % à périmètre comparable**.
