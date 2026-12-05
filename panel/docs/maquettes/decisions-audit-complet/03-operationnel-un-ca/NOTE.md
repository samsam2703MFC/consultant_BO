# 03 · Un seul chiffre d'affaires du jour sur l'Opérationnel

**Codé le 05/12/2026** (Sam : « ok c'est bon une source »). `opDonnees` prend le CA et les clients du rapport de caisse
(`m.ca`, `m.tickets`), `/ventes/stats` en repli (`panel/public/dashboard/dashboard.js:3178`) ; les heures raccordées
une fois (`opRaccordHeures`, `:3194`), lues par `opDuelHeures` (`:3596`) ; « lu à 11 h 07 » en gris dans le résumé du
jour (`cache.le`, `opLuA` `:3206`, la phrase `:4068`, `.chr-lu` dans `dashboard.css`) ; la case du jour de la semaine
(`:10663`). Tests : `panel/bin/tests_stats_ventes.php` (24 ok ; le raccord tiré de dashboard.js et joué par node).
Capture : `code.png` (et `code-*.png`), `ETAPE=code node capturer.cjs` : `/ventes/stats` garde son ticket de plus
(790 €, 60 clients) et toutes les cartes écrivent 785 € et 59 clients, le comptoir 710 €, la courbe finit à 710 €.
Laissés tels quels : « en direct » du rail (Objectif du jour) et l'heure de la barre du haut (`S.luA`) ; les
promotions (leur poids se calcule dans les tickets) ; le panier heure par heure divise le CA raccordé par les clients
non raccordés.

**Décision de Sam.** « oui : une lecture pour toutes les cartes, avec son heure » (part 1, A6).

**Aujourd'hui.** L'Opérationnel lit le CA du jour dans deux réponses du cockpit, qui ne viennent pas de la même route de
TF Buddy ni du même instant :

- `/ventes/stats?vue=jour` (`ep_stats_ventes`, `svHeuresJours`, `panel/src/stats_ventes.php`) : `totaux` et `heures[]`,
  de `GET /shops/{id}/statistics/sales/hourly-distribution/{date}` (`income`, `transactions_qty`), gardés 10 minutes ;
- `/exploitation/jour` (`exJourCalcul`, `shared/src/endpoints.php`) : `ca` = le rapport de caisse (`resZ`, `resCaAuZ`,
  `shared/src/resultat.php` : `correction_financials.gross.sales_before_corrections` du daily-summary), `tickets` =
  `/shops/{id}/statistics/sales/kpis`, gardés 3 minutes.

`opDonnees()` (`panel/public/dashboard/dashboard.js:3154`) prend `/ventes/stats` d'abord ; d'autres cartes lisent la
ligne du magasin de `/exploitation/jour` (`m`).

| Carte | Fonction (`dashboard.js`) | Lit aujourd'hui |
|---|---|---|
| Rail, « Objectif du jour » | `railObjectif` (8415) | `m.ca` : le rapport de caisse |
| Semaine, la case du jour | ligne 10588 | `/ventes/stats` `totaux.ca`, sinon `m.ca` |
| Résumé du jour (« en direct ») | `opACorriger` (3984), `chrResume` | `/ventes/stats`, sinon `m` |
| Ta place dans le réseau | `rendBench` (10614) | `m.ca`, `m.tickets` |
| Objectif comptoir | `opDuelSplit` (3262), `opDuel` | `/ventes/stats` moins `m.caPro` : les deux mêlées |
| Objectif B2B | `opDuelPro` (3277) | `m.caPro` |
| Heure par heure | `opDuelHeures` (3542) | `/ventes/stats` `heures[]`, sinon `m.heures` (margin-heatmap) ; moins `m.heuresPro` |
| Le duel, chiffre par chiffre | `opDuelTable` (3696) | `/ventes/stats` (CA, clients), sinon `m` |
| Le P&L court | `cascade` (9196) | `m.ca`, `m.tickets` |
| Ventes par catégorie | `jourPieces` | `/ventes/stats` `categories` (tickets lus un à un), total `m.ca` |

`avant.png` : 790 € et 60 clients d'un côté, 785 € et 59 de l'autre, 715 € au comptoir. À l'audit, en réel : 1 247 €,
1 246 € et 1 242 € sur la même page, 82 et 83 clients.

**Proposé.** `apres.png`.
- Le CA et le nombre de clients du jour viennent de `/exploitation/jour` (le rapport de caisse) pour toutes les cartes
  de l'Opérationnel ; `/ventes/stats` ne sert plus qu'à ce que le rapport de caisse n'a pas.
- Ce qui ne vient pas du rapport de caisse : la répartition heure par heure (et les clients par heure) reste celle de
  `/ventes/stats`, sinon de margin-heatmap ; les catégories restent celles des tickets. Le raccord : chaque heure ×
  (CA du rapport de caisse ÷ somme des heures), la dernière heure prend le centime d'arrondi. La courbe finit ainsi
  sur le chiffre du jour (comme `resCaAuZ` le fait déjà pour la marge).
- L'heure de lecture, une fois, en gris, dans le résumé du jour, à la place de « , en direct » : « de chiffre
  d'affaires aujourd'hui · lu à 11 h 07 ». C'est `cache.le` de la réponse (posé par `rcServi`, `endpoints.php:1831`),
  à l'heure de Bruxelles. Une date passée : pas d'heure.

**À coder.**
- `dashboard.js` : `opDonnees` (3154) : `ca` et `tk` = `m.ca` et `m.tickets` d'abord, `/ventes/stats` en repli tant que
  `/exploitation/jour` n'a pas répondu ; la case du jour de la semaine (10588) de même ; le raccord des heures, une fois,
  dans `opDonnees` (lu ensuite par `opDuelHeures`) ; la phrase du résumé (ligne 4016) et l'heure (`JD.cache.le`).
- Aucune route de TF Buddy en plus, aucune écriture, rien de gardé au cockpit.

**Tests.** Le raccord en fonction pure, testée dans `panel/bin/tests_stats_ventes.php` : la somme des heures raccordées
vaut le CA du jour au centime ; sans heures ou sans CA, rien ne change. À l'écran : `capturer.cjs` avec `/ventes/stats`
réécrite (un ticket de plus) : toutes les cartes doivent écrire le même montant et le même nombre de clients.

**Incertain.**
- Les deux routes de TF Buddy ne disent pas le même montant (`income` et `sales_before_corrections`, voir
  `../../audit-complet-2026-12-05/LISEZMOI.md`). Le rapport de caisse est le chiffre retenu ailleurs (décision 08).
  En cours de journée il peut avoir quelques euros de retard sur `/ventes/stats` : la page l'écrira partout, avec
  son heure.
- Les clients par heure ne se raccordent pas (des entiers) : leur somme peut différer d'un client du total.
- La barre du haut dit déjà « Relire · lu à 11 h 07 » : c'est l'heure où la page a lu le cockpit (`S.luA`), pas celle
  où le cockpit a lu TF Buddy. Les deux peuvent différer de 3 minutes. À trancher : garder les deux, ou donner à la
  barre la même heure.
- « Le résumé du jour (TF Buddy) » (`opResumeJour`, `/dashboard/caisse/resume-jour`) et « La journée »
  (`/production/flux/suivi`) sont d'autres lectures ; elles n'écrivent pas le CA du jour et ne changent pas.
- Les images : dans la fausse API des vidéos les deux réponses portent le même chiffre ; l'avant réécrit
  `/ventes/stats` avec un ticket de plus (4,90 €, un client) pour montrer l'écart. `avant.png` et `apres.png` empilent
  les mêmes morceaux de la page (un fichier par morceau à côté) ; ils pèsent un peu plus de 500 Ko.
