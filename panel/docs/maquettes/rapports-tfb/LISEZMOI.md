# Les chiffres › Rapports et Objectifs, module 7 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; pas de maquette à part, les
captures du code en tiennent lieu).

Le plan validé le 03/12/2026 (`../rail-transfert-tfb/LISEZMOI.md`) donne à Les chiffres une entrée **Rapports**. Le
module 7 y reprend le menu « Analyses et rapports » du panel TF Buddy (dépôt ThaiZu/tfb-panel : `views/report/sale/`
`daily`, `monthly`, `range`, `margin` ; `views/analysis/evaluation`).

| Onglet | Repris de TF Buddy | Ce qu'on y voit |
|---|---|---|
| **Jour** | Rapports › Journalier | le résumé des corrections du jour (avant, créées, annulées, effet net, après ; brut, TVA, net) et par mode de remboursement ; le rapport du jour (PDF au nouveau format, l'ancien à côté), les ventes et le flux de caisse (CSV) |
| **Mois** | Rapports › Mensuel | le même résumé pour le mois ; les corrections faites plus tard sur les ventes du mois ; les factures reportées sur un autre mois (sorties, entrées, chacune son PDF) ; le rapport du mois, ses CSV, le flux de caisse du mois (ajouté : le panel ne le propose pas) |
| **Période** | Rapports › Rapport personnalisé | du… au… (raccourcis : ce mois-ci, le mois d'avant, 7 jours, cette année) ; le flux de caisse et sa répartition (CSV) |
| **Ventes et marge** | Rapports › Marge | du… au… ; le PDF et le CSV de TF Buddy |
| **Objectifs** | Analyse › Objectifs | chaque mesure, en deux groupes (ce qui dépend du magasin ; ce que le réseau fixe) : le réalisé, les trois seuils, le niveau, le mois d'avant, la tendance, qui l'a fixé ; le PDF (composé) et le CSV |

Écrans sobres : pas de badge, la couleur du texte dit l'état (vert : objectif atteint, annulation d'une correction ;
ocre : moyen ou faible ; bordeaux : manqué, correction ; gris : sans objectif, sans donnée).

## Tranché (03/12/2026, « fais tout »)

1. **Une entrée « Rapports » dans Les chiffres**, après Année ; cinq onglets. Pas de nombre au rail ; rien au téléphone.
2. **Les fichiers sont ceux de TF Buddy, tels quels** : ce sont les rapports officiels de la caisse ; le cockpit ne les
   recompose pas. Le nouveau format d'abord, l'ancien à côté.
3. **À l'écran, le résumé des corrections** ; au mois, les corrections faites plus tard et les factures reportées.
4. **Les dates sont contrôlées au cockpit** : jamais à venir, du ≤ au, au plus 366 jours (plusieurs routes de rapports
   de TF Buddy ne contrôlent rien).
5. **Les objectifs se lisent** (`targets/evaluation`, toujours avec le mois : sans lui, TF Buddy rend 500) ; PDF composé
   au gabarit des documents (`doc_magasin.php`), CSV.
6. **Le magasin n'écrit pas ses objectifs** : TF Buddy ne le permet qu'au consultant et à l'administrateur (sans
   version : la dernière écriture gagne). L'écran le dit.
7. **L'« Objectif du jour » reste le budget du cockpit** ; l'onglet Objectifs le dit.

## Ce que chaque écran lit dans TF Buddy

Tout passe par l'API de TF Buddy, jamais par la base. Rien ne s'écrit. Les rapports de ventes s'ouvrent sans le compte
du magasin ; les objectifs le demandent.

| Écran | Lectures |
|---|---|
| Jour | `GET /shops/{s}/statistics/daily-summary?date=` ; fichiers `…/reports/sales/daily/new`, `daily`, `daily/csv`, `daily/cash-flow/csv` |
| Mois | `GET …/statistics/monthly-summary?date_from=&date_to=` (AAAA-MM), `…/reports/sales/original-period-later-corrections`, `…/monthly/invoice-period-transfers?month_year=` ; fichiers `monthly/new`, `monthly`, `monthly/csv`, `monthly/cash-flow/csv?year_month=`, `monthly/invoice-period-transfers/document?direction=out|in` |
| Période | fichiers `…/reports/sales/cash-flow/csv`, `cash-flow/splitted/csv` |
| Ventes et marge | fichiers `…/reports/sales/marge`, `marge/csv` |
| Objectifs | `GET /panel/shops/{s}/targets/evaluation?year=&month=` |

## Le code (03/12/2026)

- **Serveur** : `panel/src/rapports_tfb.php` (routes `/dashboard/rapports/*`, relayées par `shared/public/api/index.php`) :
  `GET /dashboard/rapports/{jour, mois, objectifs}` et `GET …/document?type=…`.
- **Écran** : `panel/public/dashboard/rapports.js` et `rapports.css` (`window.DashRapports`, mise en page `.cai-*` de la
  Caisse), monté par `dashboard.js` (`?vue=rapports`, onglet `?rp=`). Un PDF s'ouvre dans l'aperçu commun (`doc.js`) ; un
  CSV se télécharge.
- **Banc** : `panel/docs/maquettes/clients-panel/banc/rapports_sim.php` (montants FICTIFS tirés de la date, entreprises
  inventées ; les objectifs refusés sans le compte du magasin, 500 sans le mois).
- **Captures** : `capturer-code.cjs` → `code-1-jour.png` … `code-10-objectifs-sans-compte.png` (le vrai dashboard, le module
  branché sur le banc, le reste lu en production, en lecture seule) : le jour, un CSV téléchargé, le mois (résumé,
  corrections faites plus tard, factures reportées), la période et une période refusée, ventes et marge, les objectifs
  (ce mois-ci, le mois d'avant), les objectifs sans le compte du magasin ; `doc-objectifs.png`, le document composé.
- **Tests** : `php panel/bin/tests_rapports.php`.

## Vu dans TF Buddy (pour le rapport final)

- Des routes de rapports de ventes ne vérifient pas que le magasin demandé est celui du compte, ni les dates.
- `GET /panel/shops/{s}/targets` sans le mois rend une erreur 500.
- Les objectifs s'écrivent sans version : la dernière écriture gagne.
