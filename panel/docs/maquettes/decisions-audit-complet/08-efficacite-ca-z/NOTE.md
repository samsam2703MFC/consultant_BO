# 08 · Rapports › Efficacité : le CA du rapport de caisse, comme ailleurs

**Codé le 05/12/2026 : le CA de chaque mois au Z du monthly-summary, sans lui `total_sales` ; TVA au prorata, panier =
CA ÷ tickets** (`panel/src/rapports_tfb.php:463-474`). Le banc rendu cohérent (`bancRptMoisZ`,
`panel/docs/maquettes/clients-panel/banc/rapports_sim.php`). Tests : `panel/bin/tests_rapports.php`, section « Le CA au
rapport de caisse (Z) » (12 ok). Capture du code au banc : `code.png` (`ETAPE=code node capturer.cjs`).

**Décision de Sam.** `| 08 | 3 | Efficacité | oui : au CA du rapport de caisse, comme ailleurs |`

**Aujourd'hui.** `rptMoisVentes` (`panel/src/rapports_tfb.php:411`) prend `total_sales` de chaque mois du
`monthly-summary` : le CA après corrections. `ep_rapports_efficacite` (`:456`) en tire les écarts, le total et la
valorisation ; `pageEfficacite` (`panel/public/dashboard/rapports.js:371`) les écrit. Les chiffres › Mois, la Semaine et
le PDF du mois sont au Z (avant corrections). L'audit a relevé pour un mois réel 61,10 € entre les deux.

**Proposé.** Le CA de chaque mois est le Z : `correction_financials.gross.sales_before_corrections` du même
`monthly-summary` (le champ que lit `resZ`, `shared/src/resultat.php`). Sans ce champ, le CA après corrections, comme
aujourd'hui. Aucun mot ne change à l'écran, seulement des chiffres (`apres.png`, `chiffres.png`) :

| Dans la page | Suit le CA | Pourquoi |
|---|---|---|
| CA TTC du mois, « L'an dernier », les deux écarts (mois d'avant, an dernier) | oui | calculés par le cockpit |
| Total : CA, écart à l'an dernier, panier, part du B2B, marge nette, part des pertes | oui | calculés par le cockpit |
| Valorisation : CA annuel hors TVA, valeur à 15 % de marge | oui | calculés par le cockpit |
| Panier du mois | oui, proposé | aujourd'hui `avg_ticket_value` de TF Buddy ; proposé : CA ÷ tickets, comme le total |
| Valeur estimée du magasin | non | CA annuel × (résultat ÷ CA) × 4,5 : le CA s'y simplifie |
| Tickets, B2B, webshop, matière, personnel, pertes, résultat et marge du mois | non | rendus tels quels par TF Buddy |

Sur les mois fictifs des captures (juin à novembre 2026) : novembre passe de 68 043,10 € à 68 342,50 € (299,40 € de
corrections), le total de 371 016,49 € à 372 100,49 €, l'écart à l'an dernier de +7,5 % à +7,4 %.

**À coder.** Trois lignes de `rptMoisVentes`, rien d'autre (ni `rapports.js`, ni route) :
- `$ca` : le Z s'il est là et positif, sinon `total_sales` (gardé dans `$apres`) ;
- `tva` : `$tvaTfb × $ca ÷ ($apres + $tvaTfb)`. La TVA de TF Buddy porte sur le CA après corrections : ramenée au vrai
  taux, puis au CA retenu ;
- `panier` : `$ca ÷ tickets` (sinon `avg_ticket_value`).

Les lignes exactes sont dans `REGLE_Z` de `donnees.php` et dans le prototype, essayé puis retiré de l'arbre :
`/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad/dec-tmp/p3/prototype-08.diff` (même réponse,
octet pour octet, que `donnees.php?regle=z`). TF Buddy : la même lecture qu'aujourd'hui,
`GET /shops/{s}/statistics/monthly-summary?date_from&date_to` (la période et la même un an plus tôt), le compte du magasin
d'abord, celui du cockpit ensuite (`tfaParallele`). Aucune lecture de plus, rien de gardé, rien d'écrit.

**Tests.**
- `panel/bin/tests_rapports.php` (143 ok avec le prototype, mais son mois de test n'a pas de Z) : ajouter un mois avec
  corrections (CA = Z, écarts, total, TVA au prorata, panier), un mois sans le champ (CA = `total_sales`), la valeur
  estimée inchangée.
- Le banc : `bancRptMoisVentes` et `bancRptResume` (`rapports_sim.php`) tirent `total_sales` et
  `sales_before_corrections` chacun de son côté (novembre 2026 : 68 043 € et 77 481 €). À rendre cohérents comme dans
  `donnees.php` (`total_sales` = `sales_after_corrections`), sinon l'Efficacité et Rapports › Mois ne se recoupent pas.

**Incertain.**
- À vérifier par une lecture réelle : `monthly-summary` rend-il `correction_financials` pour chaque mois d'une période
  de plusieurs mois, et pour les mois de l'an dernier ? Rapports › Mois ne le lit que mois par mois. Sans le champ, le
  mois reste au CA après corrections sans le dire.
- Le Z du mois de `monthly-summary` est-il au centime la somme des Z des jours (le chiffre de Les chiffres › Mois) ?
  Non vérifié ici.
- `b2b_total_sales`, les parts (matière, personnel, pertes), `net_income` et `profit_margin` sont ceux de TF Buddy,
  sans doute sur son CA après corrections. L'écart est sous la décimale affichée. Les recalculer sur le Z éloignerait
  l'écran du panel : non proposé.
- Le panier du mois recalculé (CA ÷ tickets) est un choix ; garder celui de TF Buddy laisserait la ligne « Total » et
  les mois sur deux bases.
- Les captures : la réponse de la route vient de `donnees.php` (le vrai `ep_rapports_efficacite`, un `monthly-summary`
  fictif cohérent), pas du banc, pour la raison dite sous « Tests ».
