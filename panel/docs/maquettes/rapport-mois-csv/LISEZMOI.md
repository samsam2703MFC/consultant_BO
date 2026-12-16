# Maquette : le rapport du mois, ses colonnes et ses calculs (16/12/2026)

Sam, 16/12/2026 : « tout ce qui est ici : /panel/reports/sales/monthly », puis « les colonnes et les calculs ». Le rapport du
mois de TF Buddy (Les chiffres › Rapports › Mois) a été relu colonne par colonne sur un mois réel d'un magasin : le PDF
(21 pages, nouveau et ancien format) et le CSV des ventes. Les montants de ce dossier sont FICTIFS.

## Ce que la vérification a trouvé

- **Le PDF tombe juste partout** : chaque jour (total = comptoir 6 % + 21 % + différés 6 % + 21 % + factures émises),
  chaque colonne (somme des jours = ligne Total), les encaissements d'un jour = ses ventes, le détail par jour = son total,
  la TVA par taux (base × taux), la synthèse.
- **Le CSV, un signe faux** : `total_deferral_gross` est négatif sur chaque ligne de jour (somme des jours = − le total),
  alors que le PDF et le bloc `MONTHLY SUMMARY` du même fichier le disent positif. Avec le signe de TF Buddy, paiements +
  différés ≠ total un jour sur deux.
- **Deux « ventes directes »** : le PDF écrit « dont ventes directes à 6 % » avec un ticket différé facturé le mois suivant ;
  le CSV (`total_direct_vat_6_perc_gross`) donne le comptoir seul. Les colonnes `total_sales_with_invoice_*` valent 0,00
  alors qu'il y a des factures.
- **L'ancien format** : `reports/sales/monthly` rend aujourd'hui le même document que `monthly/new` (même texte, mêmes pages).

## Les décisions de Sam (16/12/2026)

| # | Point | Décision |
|---|---|---|
| 1 | Signe des différés du CSV | **Corriger au dashboard** (et le signaler à TF Buddy) |
| 2 | Colonnes du CSV en codes anglais | Tel quel |
| 3 | Les deux « ventes directes », les colonnes à 0 | Laisser |
| 4 | Le lien « ancien format » du mois | **Le retirer** |

## La maquette (à valider avant le code)

- `avant-apres-csv.png` (`csv.html`) : le CSV avant / après. Mêmes colonnes et mêmes noms ; seule `total_deferral_gross`
  des lignes de jour reprend son signe. La colonne « contrôle » n'est que dans la maquette.
- `avant-apres-mois.png` (`avant-mois.png`, `apres-mois.png`, `capturer.cjs avant|apres`) : l'onglet Mois au banc
  (`rapports_sim.php`). Après : plus de lien « ancien format », et la phrase ne dit plus « tels quels » (le CSV ne l'est plus).

## Ce que le code fera, une fois validé

- Une fonction de `panel/src/rapports_tfb.php`, pour `mois-csv` seulement : sur chaque ligne de jour dont
  `total_deferral_gross` est négatif, le signe est inversé **si et seulement si** paiements + différés retombent alors sur
  `total_gross` au centime ; sinon la ligne part telle quelle. Le bloc `MONTHLY SUMMARY` ne change pas. Le jour où TF Buddy
  corrige son fichier, rien ne change plus.
- `rapports.js` : le lien `mois-pdf-ancien` retiré de l'onglet Mois, la phrase changée. Le type reste servi par le
  serveur pour un onglet pas rechargé. L'onglet Jour garde son « ancien format ».
- Un test dans `php panel/bin/tests_rapports.php`.

## Code (16/12/2026, Sam : « ok code-le »)

- `rptCsvMoisSigne` (`panel/src/rapports_tfb.php`), appelé pour `mois-csv` seulement. Essayé sur le vrai fichier d'un
  mois (hors dépôt) : les 21 jours aux différés négatifs passent en positif, chacun retombe sur son total, la somme des
  jours égale le total du bloc du mois, le bloc et l'en-tête (BOM compris) sont identiques à l'octet, un second passage
  ne change rien.
- `rapports.js` : le lien `mois-pdf-ancien` retiré, la phrase changée. `code-mois.png` (`capturer.cjs code`) est
  identique au pixel près à `apres-mois.png`.
- Tests : `php panel/bin/tests_rapports.php` (le jour corrigé, le jour qui ne retombe pas, l'en-tête et le bloc, un
  fichier déjà juste, un montant illisible, `mois-pdf-ancien` toujours servi).
