# 13 · Documents composés : les émojis et « ⌀ » des libellés de TF Buddy

**Codé le 05/12/2026 : les émojis retirés, « ⌀ » écrit « Ø »** (`panel/src/doc_magasin.php:73` `dmTexte`, `:72`
`DM_EMOJIS` ; `:86` `dmE` et `:296` `dmCssTexte` l'appellent).

**Décision de Sam du 05/12/2026 devant la planche : laisser seulement Ø.** Pas de « diam. » : « ⌀ » (U+2300) devient la
lettre « Ø » (U+00D8, que Gotham a), à la même place, sans espace ajoutée, comme dans les libellés qui l'écrivent déjà :
« 180⌀ » donne « 180Ø », « ⌀28 cm » donne « Ø28 cm », « Tarte (⌀ 28) » donne « Tarte (Ø 28) » ; un « Ø » déjà là ne change
pas. Au banc, « ENTREMETS - 190Ø » et « Duo Framboise & Passion - 180Ø » s'écrivent maintenant de la même façon. Les émojis
et pictogrammes : tels que proposés ci-dessous. `planche.png` et `apres.png` restent celles que Sam a vues (« 180 diam. ») ;
`code.png` (`capturer.cjs code`, banc) est le code : mêmes cadres, « 180Ø », les trois PDF en `Gotham-Light` et
`Gotham-Medium` seuls.

- Les espaces : seules celles que le retrait d'un émoji laisse sont retirées (en début ou en fin de ligne, après « ( » ou
  « [ », avant « ) », « ] » ou « , » ; entre deux mots il en reste une). Le prototype resserrait les espaces de tout le
  texte dès qu'il portait un émoji ; le code ne touche qu'autour de l'émoji, et pas du tout pour « ⌀ ».
- Tests : `panel/bin/tests_documents.php` (134 ok, 28 de plus : les cas ci-dessous, « Ø » pour « ⌀ », nulle part
  « diam. », `dmE`, `dmCssTexte`, un document entier et son pied) ; `panel/bin/tests_documents_police.php` (11 ok, trois
  de plus : une pièce dont le titre, une ligne et le pied portent un émoji et « ⌀ » ne sort qu'en `Gotham-Light` et
  `Gotham-Medium`, « 180Ø » dans le texte du PDF) ; `tests_produits` 171 ok.
- Vérifié le 05/12/2026 : aucun document composé n'écrit lui-même un caractère des plages retirées (« ✓ », « ★ »,
  « ☎ », « ☐ »…). Les dix modules de `panel/src` qui composent au gabarit (`dm…`) n'en portent que dans deux commentaires
  (« ☐ », la case à cocher est dessinée en CSS : `.c-case`) ; ni échappement `\u{…}`, ni entité. Les « ★ », « ✓ » et « ✗ »
  des documents du consultant et du marketing ne passent pas par `dmE` (leurs propres gabarits) : rien n'y change. Un test
  le garde (`tests_documents.php` : le code, hors commentaires, de chaque module qui compose).
- Des « Incertain » du bas : le premier est tranché (« Ø » partout) ; les trois autres restent.

---

*Ce qui suit est la note d'avant la décision (la proposition « diam. »), gardée telle quelle.*

**Décision de Sam.** `| 13 | 4 | D2, émojis et « ⌀ » des libellés de TF Buddy | oui : retirés à la composition, « diam. » |`

**Aujourd'hui.** Les libellés de TF Buddy sont écrits tels quels dans les documents composés : `dmE`
(`panel/src/doc_magasin.php`) ne fait qu'échapper le texte. Gotham n'a ni émojis ni « ⌀ » (U+2300) : wkhtmltopdf les
prend dans une police de repli. Lu par `pdffonts` sur les PDF du banc : la période de vente (document 13) et les périodes
(14) sortent avec `UnifontUpper` et `DejaVuSans` en plus de Gotham, les pertes · détail (16) avec `DejaVuSans`. L'émoji
paraît dans l'en-tête, la description et le pied de page de 13, dans le titre et la description de chaque période de 14 ;
« ⌀ » dans une ligne de produit de 16. Les autres documents composés du banc sont déjà en Gotham seul.

**Proposé.** `apres.png` : les mêmes extraits, les mêmes données, sans émoji, « 180⌀ » écrit « 180 diam. » ; les trois PDF
ne portent plus que `Gotham-Light` et `Gotham-Medium`. La règle, à la composition seulement :

- retirés : U+2300–23FF, U+2600–27BF, U+2B00–2BFF, U+1F000–1FAFF (pictogrammes et émojis, drapeaux et teintes de peau
  compris), avec ce qui les accompagne : sélecteurs de variante U+FE00–FE0F, liant U+200D, touche U+20E3, étiquettes
  U+E0020–E007F ;
- « ⌀ » (U+2300) devient « diam. », séparé par une espace de ce qui le touche : « 180⌀ » donne « 180 diam. », « ⌀28 cm »
  donne « diam. 28 cm » ;
- les espaces que le retrait laisse sont retirées : doubles, en début ou en fin de ligne, après « ( » ou « [ », avant
  « ) », « ] » ou « , » ;
- un texte sans aucun de ces caractères sort tel quel, à l'octet près.

Elle vaut pour tous les documents composés (PDF et page `format=html`), puisque tout leur texte passe par `dmE`. L'écran
du dashboard garde les libellés tels quels (il lit le JSON, pas `dmE`) ; l'original de TF Buddy n'est pas touché ; les noms
de fichier n'ont déjà plus d'émoji (`dmFichier`).

**À coder.** `panel/src/doc_magasin.php` : une fonction pure `dmTexte(string): string` et la constante de ses plages ;
`dmE` l'appelle avant d'échapper, `dmCssTexte` aussi (le pied `@page` de la page `format=html`). Rien d'autre : ni route de
TF Buddy, ni écriture, ni compte. Le prototype qui a rendu `apres.png` (hors dépôt, 41 lignes) :
`/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad/dec-tmp/p4/prototype-13.diff`.

**Tests.** `panel/bin/tests_documents.php` : `dmTexte` sur « 🥖 Gamme Standard », « ❄️ Gamme Hivernale (Décembre à
Février) » (U+FE0F), « 180⌀ », « Tarte (⌀ 28) », un émoji en fin de ligne, « 1️⃣ », une famille liée par U+200D, un
drapeau, et un texte sans émoji rendu identique (« © ® ™ → ≥ ½ », « 190Ø »). `panel/bin/tests_documents_police.php` : une
pièce au gabarit dont le titre, une ligne et le pied portent « 🥖 » et « ⌀ » ne sort qu'en `Gotham-Light` et
`Gotham-Medium` (aujourd'hui le test ne refuse que les autres Gotham, pas une police de repli). Avec le prototype :
`tests_documents` 91 ok, `tests_produits` 165 ok, `tests_documents_police` 3 ok.

**Incertain.**

- « Ø » (U+00D8, une lettre que Gotham a) reste : au banc, « ENTREMETS - 190Ø » voisine avec « 180 diam. ». L'écrire
  aussi « diam. » après un chiffre est à trancher par Sam ; la décision ne parle que de « ⌀ ».
- Un émoji qui tenait lieu de ponctuation la retire avec lui : « …la crêpe maison 😍 À l'occasion… » devient « …la crêpe
  maison À l'occasion… » (visible dans `apres.png`). La règle n'ajoute rien.
- Hors de la décision, donc laissés : les flèches (U+2190–21FF), « ≥ », « ∅ » (U+2205), les formes géométriques
  (U+25A0–25FF). Gotham ne les a pas non plus : un libellé qui en porte garde une police de repli.
- Les libellés réels des autres magasins n'ont pas été lus (aucune lecture réelle ici) : la règle est essayée sur les
  données du banc et sur les cas ci-dessus.
