# 14 · « Factures reportées » : le pied de page en Gotham

**Codé le 05/12/2026 : le pied des pages refaites en Gotham Light, tel que proposé** (`panel/src/rapport_transferts.php:186`
`rtrPiedHtml` : `dmPolices(true)` en tête, `font:200 8.5px/1.6 'GothamDoc',…`, la même cellule que `dmPiedHtml` ; les deux
commentaires, `:139` et `:181`). Tests : `panel/bin/tests_rapport_transferts.php` (45 ok, deux de plus) et
`panel/bin/tests_documents_police.php` (8 ok, cinq de plus : par le moteur du cockpit, la page refaite ne sort qu'en
`Gotham-Light` et `Gotham-Medium`, seule comme dans un rapport de deux pages, où la page de TF Buddy garde sa police).
`code.png` (`capturer.cjs code`) : le code du dépôt, mêmes cadres ; l'image est celle d'`apres.png`, à l'octet près, et la
page de TF Buddy (1 / 2) a le même rendu qu'avant. Les deux incertitudes du bas restent.

**Décision de Sam.** `| 14 | 4 | D2, pied des « Factures reportées » | Gotham partout |`

**Aujourd'hui.** `rtrPiedHtml` (`panel/src/rapport_transferts.php`) écrit le pied des pages refaites en
`font:400 8.5px/1.6 Helvetica,Arial,sans-serif`, sans charger Gotham : c'était voulu (maquette B, « le même pied que les
pages de TF Buddy autour »). Le serveur n'a pas Helvetica : le pied sort en Liberation Sans. Lu par `pdffonts` sur les deux
PDF rendus par le moteur du cockpit : la page refaite porte `Gotham-Light`, `Gotham-Medium` et `LiberationSans`, dans le
rapport du mois (document 22, page 2 / 2) comme servie seule (document 23).

**Proposé.** `apres.png` : le même pied, le même texte, en Gotham Light (`'GothamDoc'`, graisse 200, 8,5 px), exactement
celui des autres documents composés (`dmPiedHtml`). Partout : dans le rapport du mois et quand la page est servie seule.
La page refaite ne porte plus que `Gotham-Light` et `Gotham-Medium`. Le texte du pied ne change pas (celui que TF Buddy
imprime, « Page n / N » à droite).

Les pages de TF Buddy qui entourent la page refaite ne sont pas refaites : elles gardent leur propre pied (`rtrRefaire` ne
recompose que les pages « Document de transfert », les autres sont reprises telles quelles). `capturer.cjs apres` le
vérifie : la page 1 / 2 du rapport du mois a le même rendu qu'avant, au pixel près. Dans le rapport du mois, le pied de la
dernière page ne sera donc plus dans la même police que celui des pages de caisse : c'est la conséquence de « Gotham
partout ».

**À coder.** `panel/src/rapport_transferts.php`, `rtrPiedHtml` : `dmPolices(true)` en tête de la feuille de style et
`font:200 8.5px/1.6 'GothamDoc',Helvetica,Arial,sans-serif` pour la cellule ; les deux commentaires qui disent « le pied
reste en Helvetica » (celui de `rtrPiedHtml`, celui de `rtrHtml`). Rien d'autre : ni route de TF Buddy, ni écriture, ni
compte (les PDF se lisent comme aujourd'hui, `GET` du rapport du mois et des factures reportées par `dmOriginal`). Le
prototype qui a rendu `apres.png` (hors dépôt, 31 lignes) :
`/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad/dec-tmp/p4/prototype-14.diff`.

**Tests.** `panel/bin/tests_rapport_transferts.php` : le pied de `rtrPiedHtml` porte `'GothamDoc'` en graisse 200 et la
déclaration des polices, plus de `400 8.5px/1.6 Helvetica`. `panel/bin/tests_documents_police.php` (ou le même fichier) :
le PDF de `rtrRefaire` sur une page de transfert seule ne sort qu'en `Gotham-Light` et `Gotham-Medium` (`pdffonts`), et
dans un rapport de deux pages la page de TF Buddy garde sa police. Avec le prototype, `tests_rapport_transferts` : 42 ok.

**Incertain.**

- Le banc ne sert ni le rapport du mois ni les factures reportées : les deux PDF viennent de
  `panel/docs/maquettes/documents-graisse/extras.php`, où la page de TF Buddy est imitée par un PDF fabriqué. La police
  réelle du pied des pages de caisse de TF Buddy n'a pas été vue ici ; l'écart de police entre ses pages et la page
  refaite se jugera sur un vrai rapport du mois (une lecture, à faire par la session principale).
- Gotham Light en 8,5 px est plus clair et un peu plus large que Liberation Sans : sur le texte du banc (71 caractères) le
  pied tient sur une ligne ; un pied de TF Buddy très long passerait à la ligne plus tôt qu'aujourd'hui.
