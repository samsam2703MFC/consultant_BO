# Audit du CA lu dans TF Buddy — 17/12/2026

Demande de Sam (17/12/2026) : « je dois avoir les mêmes chiffres, fais un audit complet, car les deux viennent de l'API
TF Buddy ». Point de départ : Gosselies, décembre, 43 986 € dans Résultat contre 44 725,10 € dans le tableau P&L de
TF Buddy, le même jour.

Méthode : lecture du code (cockpit, dashboard du franchisé) et lectures GET seules de l'API de TF Buddy depuis une
session cloud, jour par jour, du 01/11 au 17/12, pour les quatre magasins (188 jours-magasin). Rien n'a été écrit.

## 1. Ce que compte le tableau P&L de TF Buddy

« Ventes TVAC » = ventes après remises, avant corrections, **sans les ventes de caisse annulées** : le Z, la somme des
`sales_before_corrections` des rapports de caisse du mois. Vérifié au centime :

| Gosselies, novembre | Montant |
|---|---|
| « Ventes TVAC » du tableau P&L de TF Buddy | 65 824,46 € |
| Somme des Z de chaque jour (`production-planning` › `summary.total_sales`) | 65 824,46 € |
| `sales/kpis` › `ca` (même nombre de tickets, 4 429) | 66 005,85 € |

`/shops/{id}/statistics/production-planning?date_from=J&date_to=J` › `summary.total_sales` rend le Z du jour
(2 938,16 € le 03/12 à Gosselies, 5 819,86 € le 04/12) et répond depuis une session cloud, alors que `daily-summary` y
rend 401.

## 2. Les 739,10 € de Gosselies en décembre

| | Z du 01 au 16/12 | Journée du 17/12 | Total |
|---|---|---|---|
| Tableau P&L de TF Buddy | 42 714,50 € | 2 010,60 € (123 tickets) | 44 725,10 € |
| Résultat | 42 714,50 € | 1 271,50 € (≈ 104 tickets) | 43 986 € |

Tout l'écart est **la journée en cours, lue à deux moments différents**. Le cockpit lit Résultat une fois à l'ouverture
de l'écran (`rpCharge`, `shared/public/assets/js/app.js:10231`) et le garde jusqu'au clic sur ⟳ ; le serveur le garde
5 minutes et le sert périmé jusqu'à 30 minutes pendant qu'il le recalcule (`rcServi`, `RC_PERIME_S`). Les jours clos
sont justes.

## 3. TF Buddy ne rend pas le même CA sur toutes ses routes

Écart entre le Z et `sales/kpis` (le Z est toujours plus bas : les ventes annulées) :

| Magasin | Novembre | Décembre (01 au 16) |
|---|---|---|
| Corbais | −105,31 € sur 7 jours | 0 |
| Gosselies | −181,39 € sur 16 jours | −271,25 € sur 7 jours (dont −199,14 € le 03/12) |
| Halle | 0 | 0 |
| Sombreffe | −1 047,17 € sur 18 jours | 0 |

Depuis le 10/12, le Z et `sales/kpis` sont identiques dans les quatre magasins. `margin-heatmap` › `ca` vaut
`sales/kpis` (3 137,30 € le 03/12, `shared/src/resultat.php:84`) ; `product-category-groups` › `sales_value` donne
encore un autre total (Gosselies novembre : 66 216,86 €).

Le commentaire de `shared/src/ventes_garde.php:8` (« 3 137,30 € gardés le soir même, 2 938,16 € chez TF Buddy le
lendemain ») attribue cet écart à une correction tardive : c'est faux, `sales/kpis` rend encore 3 137,30 € pour le
03/12 aujourd'hui. Ce sont deux définitions, pas deux moments.

## 4. Les écrans, et le CA que chacun lit

Seul le Z donne le chiffre de TF Buddy. Tout écran qui lit une autre route s'écarte les jours de ventes annulées.

| Écran | Route (fichier) | CA lu | Au Z ? |
|---|---|---|---|
| Résultat › Jour (cockpit, dashboard, visites) | `/exploitation/jour` (`endpoints.php:2365`) | Z ; le panier vient de `sales/kpis` (`avg_basket`) | oui, panier non |
| Résultat › Semaine, Mois ; dashboard Semaine, Mois | `/exploitation/periode` (`resultat.php:625`) | Z jour par jour, `margin-heatmap` en repli | oui |
| PDF du mois | `resultat_pdf.php` | Z ; le % N-1 vient de `sales-kpis` N et N-1 | oui, N-1 non |
| Année, 12 mois glissants (case « Tout »), heatmap des mois, leviers, scoring | `/stores/perf` (`endpoints.php:5586`) | Z si tous les jours du mois sont gravés, sinon `sales/kpis` ; mois en cours : `sales-kpis` puis Z | mélangé |
| 12 mois glissants, cases Traiteur, Boulangerie… | `/ventes/groupes-mois` (`ventes_groupes.php:26`) | `product-category-groups` › `sales_value` | non |
| CA du mois en cours par magasin, Rapports | `/exploitation/reseau` (`endpoints.php:1220`) | `sales-kpis` | non |
| Rentabilité ; dashboard Mois en cours | `/exploitation/rentabilite` (`endpoints.php:1328`) | `margin-heatmap` | non |
| Évolution magasin, Trafic clients, dashboard 12 semaines | `/ventes/semaines`, `/reseau`, `/evolution` (`ventes_semaines.php:494`) | `margin-heatmap`, Z gravé à la place quand il existe (pas les 2 derniers jours) ; repli SQL `transaction` | mélangé |
| Clients par jour, ticket moyen | `/stores/kpis-annuels` (`endpoints.php:3014`) | `sales-kpis` | non |
| Valorisation (rail du dashboard) | `/ventes/mensuel` (`consultant/src/ventes.php`) | `sales-kpis` ; repli SQL `transaction` | non |
| Rapports › Efficacité, Année N face à N-1 | `rapports_tfb.php:463` | `monthly-summary` › Z ; B2B = `b2b_total_sales` | oui |
| Rapports › Jour, Mois | `rapports_tfb.php:252` | `daily-summary` / `monthly-summary`, ventes avant et après corrections | oui |
| Mon équipe › Planning (% de personnel) | `equipe.php:698` | `margin-heatmap` les jours passés, Z aujourd'hui | non |
| Assistant de la semaine (N-1) | `equipe_chiffre.php:158` | `margin-heatmap` | non |
| Primes, classement des vendeuses | `primes.php`, `panel_ventes.php` | `sales/kpis`, `sales/employees` | non |
| Export Excel de la veille | `export_ventes.php:494` | somme des tickets, rapprochée du Z | contrôle |

## 5. Le B2B n'est pas compté de la même façon

- TF Buddy (tableau P&L, Efficacité) : `b2b_total_sales`, avec un seuil actif de 100 €.
- Cockpit (Résultat, Évolution) : les tickets `is_client_b2b` dont la fiche client a une TVA valide, quel que soit le
  montant (décision du 11/10/2026, `consultant/src/ventes_pro.php:46`).

Gosselies, décembre : 8 188,09 € sur 24 tickets chez TF Buddy, 9 193 € sur 44 tickets dans Résultat. Le total ne change
pas, la part comptoir / B2B si.

## 6. Ce qui se garde, et combien de temps

- `dsJ:{magasin}:{jour}` (le Z du jour) : gravé à J+2, jamais relu (`resultat.php:52`).
- `vgM` (groupes de catégories d'un mois clos) et `foodCostApi` : gravés dès la première lecture d'un mois clos.
- `pvCa`, `vsP`, `pvMois` : la règle des 7 jours (`ventesGardeValable`).
- Résultat : 5 minutes au serveur (servi périmé jusqu'à 30), et jusqu'au clic sur ⟳ dans le navigateur.

## 7. Plan proposé (à valider, maquettes avant code)

1. **Une seule définition du CA partout : le Z**, comme le tableau P&L de TF Buddy. Un seul accesseur côté serveur,
   par jour (`daily-summary`) et par mois (`monthly-summary`), utilisé par tous les écrans du § 4 ; le panier = Z ÷
   tickets ; plus de `sales/kpis`, `margin-heatmap` ni `sales_value` pour un CA (la heatmap ne sert plus qu'au taux de
   marge). Les replis SQL sur `transaction` partent (règle « tout par l'API de TF Buddy »).
2. **La journée en cours en direct** : relue à chaque ouverture de l'écran et toutes les 5 minutes tant qu'il est
   ouvert (un appel par magasin), avec l'heure de lecture visible ; les jours clos restent gardés.
3. **Le contrôle de nuit** : chaque nuit, le Z gravé des 35 derniers jours est comparé à celui que TF Buddy rend ; un jour
   qui a changé est regravé et noté dans le journal.
4. **Les cases de catégories** se rapportent au Z : leurs parts sont calculées sur la somme des groupes, la case « Tout »
   reste au Z, et l'écart (ventes annulées) est dit au survol.
5. **Le B2B** : à trancher (règle de TF Buddy à 100 € ou règle du cockpit à TVA valide).
6. Le commentaire faux de `ventes_garde.php:8` est corrigé.

## 8. Ce qui est codé (17/12/2026, Sam : « Oui le Z partout », puis « Valider et coder »)

| Point | Fait | Où |
|---|---|---|
| 1. Le Z partout | Résultat (Jour, Semaine, Mois), CA par magasin et son N-1, Rentabilité, `/stores/perf`, KPI annuels, Ventes › mensuel, la série des semaines, Mon équipe (planning, chiffre de l'assistant) | `czMois` (monthly-summary), `czPeriode` (production-planning), `resJoursPanel`, `resZGraves` |
| 2. La journée en direct | Semaine et Mois : la journée relue à chaque lecture (1 min au plus), l'heure « lu à » ; l'écran se relit toutes les 5 min ; le Jour se garde 5 min au lieu de 30 | `resDirect`, `rpCharge` |
| 3. Le contrôle de nuit | Chaque passage de la moisson : 5 semaines par magasin face à TF Buddy, une semaine en écart relue jour par jour, regravée, au journal ; le mois touché perd son Z gardé | `resZControle` |
| 6. `ventes_garde.php` | Commentaire corrigé | |

Pas fait : les cases de catégories (point 4 : une catégorie n'a pas de Z, elles gardent `sales_value`), le B2B (point 5,
à trancher), les replis SQL de `ventes.php` et de la série des semaines (gardés en dernier recours, quand TF Buddy ne
répond pas), les Primes (pas de Z par vendeur). Pas encore vu en ligne : que le compte consultant du cockpit lise
`monthly-summary` et `production-planning` (sans eux, chaque écran garde sa lecture d'avant). Tests :
`php shared/bin/tests_resultat_direct.php`, `php shared/bin/tests_z_controle.php`.
