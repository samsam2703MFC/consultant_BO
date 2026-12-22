# Maquette : l'export « Ventes et marge » du dashboard dans TFB-Panel (22/12/2026)

Sam, 22/12/2026 : mettre dans le TFB-Panel l'export des produits fait dernièrement dans le dashboard franchisé. Compris
comme l'export du 18/12/2026 (`../rapport-ventes-excel`), à porter sur la page `/reports/sales/margin` de ThaiZu/TFB-Panel.
**Abandonnée le 22/12/2026, rien n’est codé** : Sam parlait de l’Export des ventes du jour (`../export-ventes-jour-tfb-panel`). `planche.png` : avant, après, la liste Secteurs ouverte (chiffres fictifs).

- Secteurs, catégories, produits à cocher ; jour par jour (62 jours au plus) ; avec ou sans prix et marge ; les jetés dans les fichiers.
- Excel, CSV et A4 en grand suivent les choix. Le PDF reste celui de TF Buddy, non filtré : le panel n'a pas de moteur de PDF.
  L'A4 est donc une page à imprimer, comme les autres feuilles du panel.
- Mêmes routes de TF Buddy que le dashboard ; textes en FR, NL, EN, IT, PL.

`php generer.php <TFB-Panel> <sortie> [vendor avec Twig]`, puis `node capturer.cjs <sortie>`.
