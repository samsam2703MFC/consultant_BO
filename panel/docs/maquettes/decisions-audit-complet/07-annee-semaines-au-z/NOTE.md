# 07 · Les chiffres › Année et la série des semaines : le CA du rapport de caisse (Z)

**Codé le 05/12/2026 (variante B) : le mois clos de l'Année à la somme des jours gravés, `resZMois`
(`shared/src/resultat.php:133`, appelé par `ep_perf`, `shared/src/endpoints.php:5571`) ; le mois en cours aux jours gravés
et aux deux derniers lus (`resCoutsPeriode`, `endpoints.php:5608`, repris par l'étape 2quater) ; `caZ` dans la cellule ;
la série au Z gravé de chaque jour (`shared/src/ventes_semaines.php:497`) et sa source comptée (`vsSourceTexte`, `:433`) ;
la moisson regrave un jour sans `z`, ne court-circuite plus un `dsM` sans `z` et remonte à l'avant-dernière année
(`resultat.php:224` et `:282`).** Tests : `panel/bin/tests_pnl_ht.php` (« L'Année et la moisson au Z »),
`consultant/bin/tests_evolution_pro.php` (« La série au Z gravé »). Capture : `code.png` et `code-*.png`
(`ETAPE=code node capturer.cjs` : les mêmes journées fictives, mois et série calculés par le code livré, `code.php`) ;
seule différence avec l'après, la semaine en cours garde margin-heatmap pour ses deux derniers jours, et la source le dit.

**Décision de Sam.** `| 07 | 3 | reste de B1 : Année, série des semaines | oui : l'Année au Z de chaque mois, la série des semaines aussi (la moisson de nuit regrave les jours sans Z) ; l'Analyse reste à part |`

**Aujourd'hui** (`avant.png`). Le Jour, la Semaine, le Mois et l'Opérationnel prennent le Z de chaque jour
(`correction_financials.gross.sales_before_corrections` du daily-summary : `resZ`, `resCaAuZ`, `shared/src/resultat.php:86`
et `:98`). Deux lectures restent à l'ancien CA :

- **L'Année** (`rendAnnee`, `panel/public/dashboard/dashboard.js:12102` : le résumé, les trimestres, les douze mois,
  le détail des mois). Le CA de chaque mois vient de `/stores/perf` (`ep_perf`, `shared/src/endpoints.php:5496`) : le `ca`
  de `GET /shops/{s}/statistics/sales/kpis` par mois (`pvKpisMois`, `pvKpisMoisLot`, `shared/src/panel_ventes.php:654`
  et `:680`), le mois en cours par `shopsSalesKpisEntre` (`endpoints.php:5538`). `/plan` (`consultant/src/plan.php:134`
  et `:146`) en tire le réalisé de l'année et des trimestres. À l'audit, novembre à Gosselies : 66 005,85 € à l'Année,
  65 824,46 € au PDF du mois.
- **La série** : `/ventes/semaines` (`ep_ventes_semaines`, `shared/src/ventes_semaines.php:35`) somme le CA de
  margin-heatmap jour par jour (`vsPanelJours` `:538`, `vsSomme` `:601`). Elle fait la carte « Les douze dernières
  semaines » de la Semaine et « Les douze derniers mois » du Mois (`rendSemaines`, `dashboard.js:10410`), et le trafic
  de l'Année (`cheminAn12`, `:10531`, carte partagée avec la tablette). Le CA n'y est visible qu'au panier moyen (et au
  survol) ; le nombre de clients ne bouge pas. La source écrite en haut à droite : « panel (margin-heatmap, par jour) ».

**Proposé** (`apres.png`, le magasin de démo fictif, 89 jours de 2026 sur 323 avec des corrections fictives). Aucun mot
ne change à l'Année ; seuls les chiffres. 2026 passe de 624,7 k€ à 620,8 k€, novembre de 38 350 € à 38 240 €, le chiffre
du Mois ; mars et juillet passent sous 100 % de leur budget. Le panier de la série baisse de quelques centimes ; sa source
devient « rapport de caisse (Z), par jour ». Les clients restent ceux de margin-heatmap (comme `resCaAuZ`).

- **L'Année, le mois** : deux façons d'avoir « le Z de chaque mois ».
  - **A** (la proposition de l'audit) : `GET /shops/{s}/statistics/monthly-summary?date_from=AAAA-MM&date_to=AAAA-MM`,
    le Z du mois (`resZ` sur la réponse), gardé comme `pvKpisMois` (`ventesGardeValable`). Une lecture de plus par
    magasin et par mois (24 par magasin la première fois, pour tout le réseau de `/stores/perf`).
  - **B, recommandée** : la somme des jours gravés par la moisson (`dsJ:{shop}:{jour}`, le Z, sinon le CA de ce jour), la
    règle de `/exploitation/periode` jour pour jour. Le mois de l'Année vaut alors au centime celui du Mois ; aucune
    lecture de plus pour un mois clos (une requête SQL par magasin). Un mois dont un jour n'est pas encore gravé garde
    le CA de `sales/kpis`, comme aujourd'hui, le temps que la moisson passe. Le mois en cours : les jours gravés, plus
    les deux derniers lus par `resJoursPanel` (les lectures que fait déjà le Mois).
- **La série** : chaque jour de margin-heatmap prend le Z gravé du même jour, le CA seulement (les tickets restent).
  Un jour sans Z gravé garde margin-heatmap, et la source le dit : « rapport de caisse (Z) sur N jours,
  margin-heatmap sur M jours ».
- **La moisson** (`resCoutsMoisson`, `resultat.php:234`, appelée à chaque battement du cron, `svCron`,
  `panel/src/stats_ventes.php:1664`, 400 lectures au plus) : un jour gravé sans clé `z` n'est plus « fait » ; elle le
  relit (le daily-summary qu'elle lit déjà) et le regrave avec son Z. Elle remonte au 1er janvier de l'avant-dernière
  année (aujourd'hui : celle d'avant), pour couvrir les douze mois glissants et leur N-1.

**À coder.**
- `shared/src/endpoints.php`, `ep_perf` (étape 1, `:5514`) : variante B, `resZMois(int $id, string $ym)` (nouvelle,
  `resultat.php`) : la somme `z ?? ca` des `dsJ` du mois en une requête (comme `resZGraves`), null si un jour manque ;
  le `ca` de la cellule la prend, `panierMoyen` = CA ÷ tickets, `caZ` true/false dans la cellule. Étape 2bis (le mois
  en cours) de même. `/plan`, la Trésorerie (`panel/src/tresorerie.php:414`) et les tableaux du consultant qui lisent
  `/stores/perf` suivent sans changement.
- `shared/src/ventes_semaines.php`, `vsLireMagasin` (`:474`) : après `vsPanelJours`, `resZGraves($sid, jours lus)` ; un
  jour gravé prend son Z pour `ca`. `vsSomme` compte les jours au Z ; `vsSourceTexte` (`:426`) écrit la source. Les
  trois routes qui l'appellent suivent (`/ventes/semaines`, `/ventes/reseau`, `/ventes/evolution`). `vsPanelJours`
  ne change pas (la Trésorerie et `equipe_chiffre.php` le lisent aussi).
- `shared/src/resultat.php`, `resCoutsPeriode` (`:198`) : un jour n'est « fait » que si son `dsJ` a la clé `z` ;
  `resJoursPanel(…, true)` ; la somme du mois `dsM` ne court-circuite plus un mois dont un jour n'a pas de `z` (une clé
  `z` dans `dsM`). `resCoutsMoisson` : la borne de départ (`:241`) recule d'un an.
- TF Buddy : `GET /shops/{s}/statistics/daily-summary?date=` (déjà lu par la moisson), rien d'autre en B ;
  `monthly-summary` en A. Aucune écriture. Gardé au cockpit : la clé `z` de `dsJ` (elle existe déjà).

**Tests.** `panel/bin/tests_pnl_ht.php`, section « le Z » : la moisson relit un jour gravé sans `z` et pas un jour qui
l'a ; `dsM` sans `z` ne court-circuite plus ; `resZMois` (un mois complet = Σ Z, un jour sans Z = son CA, un jour non
gravé = null). `consultant/bin/tests_evolution_pro.php` (qui teste déjà `vsPanelJours`) : un jour au Z gravé change le
CA d'une semaine, pas ses tickets ; la source mixte. À l'écran : `capturer.cjs`.

**Incertain.**
- La première passe : environ 1 070 lectures par magasin (trois années civiles, dont les jours déjà gravés sans `z`,
  relus une fois). À 400 par battement, trois battements par magasin. Tant qu'elle n'a pas fini, un mois de l'Année
  reste à `sales/kpis` (B) et la série mêle les deux sources (dit en haut à droite).
- « La moisson de nuit » : aujourd'hui elle passe à chaque battement du cron, de jour comme de nuit. La garder ainsi
  (recommandé, la première passe finit plus tôt) ou la limiter à la nuit.
- A seulement : le Z du mois de `monthly-summary` est-il la somme des Z des jours ? Non vérifié (déjà noté en 08). B
  l'évite.
- `/ventes/evolution` (le consultant, dix ans) : avant la borne de la moisson, les années restent à margin-heatmap,
  sa source le dira.
- Les tickets restent ceux de margin-heatmap et de `sales/kpis` : le panier change, pas le nombre de clients.
- Les images : le banc ne sert ni `/stores/perf` ni `/ventes/semaines` ; le vrai dashboard est ouvert sur le site
  assemblé devant l'API fictive des vidéos. L'après n'est pas le code proposé : `capturer.cjs` donne à chaque jour
  fictif un Z (le CA moins des corrections, `corrections`) et l'API fictive somme ces jours. La source de la série est
  ajoutée à la réponse (les faux ne la donnent pas). L'Analyse n'est pas touchée (décision 15).
