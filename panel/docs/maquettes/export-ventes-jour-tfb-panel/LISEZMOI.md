# Maquette : l'Export des ventes du jour dans TFB-Panel (22/12/2026)

Sam, 22/12/2026 : « je parle de cet export » (les huit onglets, `../export-ventes-jour`). Remplace `../export-ventes-tfb-panel`,
qui portait le mauvais export. **Validée (« Coder cette maquette ») et codée le 22/12/2026** dans ThaiZu/TFB-Panel, branche `claude/relaxed-bell-ne6md3`.

- Page `/reports/sales/daily` de ThaiZu/TFB-Panel : une carte de plus. Une journée passée (la veille par défaut), l'Excel aux
  huit onglets, le CSV des lignes. Mêmes calculs et mêmes règles que `panel/src/export_ventes.php` (client : nom et numéro
  seulement ; rapproché du rapport de caisse ; retraits d'espèces absents, TF Buddy ne les rend pas).
- L'envoi de chaque matin reste au dashboard : TFB-Panel n'a ni horloge ni accès à la boîte mail du magasin.
- Textes en FR, NL, EN, IT, PL.

`php generer.php <TFB-Panel> <sortie> [vendor avec Twig]`, puis `node capturer.cjs <sortie>`. Chiffres fictifs.

## Code

`services/Report/DailySalesExportService.php` (lecture, calcul), `DailySalesWorkbook.php` (onglets, CSV), `XlsxWriter.php`, route
`GET /ajax/reports/sales/daily/export?date=&format=xlsx|csv`. Test : `tests/contract/DailySalesExportTest.php`. Capture : `code-1920.png`.
Une règle de `panel/src/export_ventes.php` qui change se reporte là-bas. Deux différences voulues : un produit retiré du catalogue
prend sa catégorie dans les statistiques du jour ; des corrections illisibles sont dites illisibles, pas absentes.
