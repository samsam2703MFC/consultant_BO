# 11 · Factures : la note de crédit composée pour un prix ou une remise

**Codé le 05/12/2026 : variante A** (`panel/src/factures.php:1018` `facDocOrigine`, `:1047` `facDocLignesEmises`,
`:1250` `facDocTableAvoir`, `:1304` `facDocFacture`, `:1357` `facDocAvoir` ; `panel/src/doc_magasin.php:35` `deA` ; le
banc : `panel/docs/maquettes/clients-panel/banc/factures_sim.php:263`).

- Le prototype, sans la variante B ni le paramètre `variante`. De plus : une ligne émise sans produit, quantité, prix ou
  taux lisibles rend `facDocOrigine` vide, donc la composition d'avant (une note de prix part en original).
- Le garde-fou ne change pas : écarts ≠ montant de la note dans TF Buddy (2 cents), ligne qui monte, plusieurs notes,
  mentions incomplètes, lignes émises absentes : l'original.
- Tests : `tests_factures` 256 ok (15 de plus : prix, remise, quantité, les deux, remise de 10 % qui suit le prix,
  clé refaite, `products` par ticket, ligne ajoutée, écarts faux, sans lignes émises, un prix manquant, NL, EN, la
  facture composée) ; `tests_documents` 106 ok, `tests_caisse` 179 ok sans retouche.
- Captures au banc (`ETAPE=code node capturer.cjs`) : `code.png` (NC-3-2026-0006, 16,28 €, cadrage d'`apres-A.png`),
  `code-facture.png` (F-3-2026-0108 de nouveau composée).
- Toujours incertain : la forme réelle de la lecture (lignes émises, clé, lignes de la note) n'a pas été vue ; aucune
  lecture réelle faite ici. Les mentions sont à confirmer avec le comptable.

**Décision de Sam.** `| 11 | 4 | A6, note de crédit composée pour un prix | oui (ne s'essaie qu'au banc) |`

**Aujourd'hui.** Au banc, une note qui baisse un prix, une quantité et accorde une remise (NC-3-2026-0006, 16,28 €, sur
la facture F-3-2026-0108) n'est pas recomposée : le dashboard sert **l'original de TF Buddy**
(`Note-de-credit_NC-3-2026-0006_TF-Buddy.pdf`, sans `X-Document`), pas une composition fausse. La facture qui la porte
part elle aussi en original (`Facture_F-3-2026-0108_TF-Buddy.pdf`). Dans `panel/src/factures.php` :

- `facDocLignesEmises` ne lit que les lignes d'après corrections et refait le total d'origine par la quantité : un prix
  ou une remise changés, le total d'origine est faux ;
- `facDocAvoir` ne garde que les lignes dont la quantité baisse (ici 6,20 € sur 16,28 €).

**Le garde-fou** fait donc son travail, et il reste : la note n'est composée que si la facture n'en porte qu'une, si
les mentions de l'émetteur et du client sont complètes, et si les écarts de ses lignes retombent, à 2 centimes près, sur
le montant de la note dans TF Buddy (la somme de ses propres lignes, `facAvoirCredite`) ; sinon `facDocAvoir` rend
`null` et `ep_factures_document` sert l'original. De même pour la facture (`facDocFacture` : ses lignes retombent sur sa
valeur). `garde-fou.png` le montre avec les chiffres lus : 6,00 + 6,20 + 4,08 = 16,28 €.

**Proposé.** Une ligne par écart de total (le total de la ligne émise moins son total après la note), en positif, et
dessous, en gris, ce qui change :

| Ce qui change | Les mots (FR) | NL | EN |
|---|---|---|---|
| la quantité | `Qté : de 12 à 10` | `Aantal: van 12 naar 10` | `Qty: from 12 to 10` |
| le prix | `Prix TTC : de 6,20 € à 5,70 €` | `Prijs incl.: van … naar …` | `Price incl.: from … to …` |
| la remise | `Remise : de 0,00 € à 4,08 €` | `Korting: van … naar …` | `Discount: from … to …` |

La remise ne se dit que si son taux change (une remise qui suit la quantité ou le prix ne se dit pas). Plusieurs
changements sur une ligne se suivent, séparés par « · ». Les totaux ne changent pas (« Total à déduire », la TVA des
lignes de la note dans TF Buddy). Une ligne que la note fait monter (ligne ajoutée, quantité ou total plus haut) :
l'original, pour ne pas écrire de montant négatif (§13.4). Deux jeux de colonnes :

- **A, recommandée** (`apres-A.png`) : les colonnes de la facture. La ligne se recompte quand elle le peut : quantité
  retirée × prix (comme aujourd'hui), ou quantité × baisse du prix (12 × 0,50 € = 6,00 €) ; sinon « — » et l'écart seul.
  Une note de quantités reste ce qu'elle est aujourd'hui, la ligne grise en plus.
- **B** (`apres-B.png`) : trois colonnes, Désignation, TVA, Total à déduire. Plus sobre, mais sans prix unitaire ni
  quantité en colonnes, et toutes les notes changent de tableau.

Effet de bord voulu : la facture qui porte la note est de nouveau composée (ses lignes émises retombent sur sa valeur).

**À coder.** Prototype (hors dépôt, 230 lignes) :
`/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad/dec-tmp/p4/prototype-11.diff`.

- `panel/src/factures.php` : `facDocOrigine` (nouvelle : les lignes de la facture émise, `grouped_products`, sinon
  `products` regroupées par `group_key`) ; `facDocLignesEmises` (chaque ligne d'après retrouve la sienne par sa clé, sinon
  par son produit s'il n'en reste qu'une de part et d'autre ; `puApres`) ; `facDocFacture` (une ligne ajoutée par une note
  n'est pas de la facture émise) ; `facDocAvoir` (la règle des lignes) ; `facDocTableAvoir` (nouvelle). Sans lignes
  émises, rien ne change : l'original, comme aujourd'hui.
- `panel/src/doc_magasin.php`, `DM_TEXTES` : `deA` (« de %s à %s », « van %s naar %s », « from %s to %s »).
- Le banc, `factures_sim.php`, `bancFacDetail` : avec `include=products`, la facture rend ses lignes émises
  (`grouped_products`).
- TF Buddy : aucune route nouvelle, aucune écriture. La lecture d'aujourd'hui,
  `GET /invoices/{id}?include=products&with_corrections=1`, le compte du magasin d'abord.
- Le paramètre `variante=B` n'existe que dans le prototype.

**Tests.** `panel/bin/tests_factures.php` : prix seul, remise seule, quantité seule (les colonnes d'aujourd'hui et la
ligne grise), les deux ensemble, une remise de 10 % qui suit le prix (pas de mention), la clé refaite par le panel,
`products` par ticket, une ligne ajoutée (`null`), des écarts qui ne retombent pas sur la note (`null`), sans lignes
émises (`null` pour un prix, comme aujourd'hui), NL et EN ; la facture qui porte la note, composée. Au banc :
`capturer.cjs` (la note créée par le cockpit, `X-Document: compose`, Gotham seul). Avec le prototype, les tests
existants passent sans retouche : `tests_factures` 241 ok, `tests_documents` 91 ok, `tests_caisse` 179 ok.

**Incertain.**

- **La forme réelle de la lecture après une note de prix n'a pas été vue** (aucune facture réelle de ce genre, aucune
  lecture réelle ici). À lire par la session principale sur une facture qui en porte une : la facture rend-elle ses
  lignes émises (`grouped_products` ou `products`) à côté d'`after_corrections` ; quelle clé porte la ligne d'après (le
  panel refait `id|prix|tva`, le cockpit garde la clé d'origine) ; que portent les lignes de la note (`products`) pour un
  prix, puisque le garde-fou compare à leur somme. Au banc, les lignes émises sont une hypothèse du prototype. Si TF
  Buddy ne les rend pas, la note de prix reste en original.
- Les mentions d'une note de crédit pour une baisse de prix sont à confirmer avec le comptable ; B n'a ni quantité ni
  prix unitaire en colonnes.
- A : le PU HT de la baisse est arrondi (0,47 €) ; la ligne se recompte en TTC, comme sur la facture.
- Une facture qui porte plusieurs notes reste en original (inchangé).
- Le banc ne garde pas le motif d'une note : l'encadré « Motif » n'est pas dans les images ; il est dans le code.
- L'original du banc est un PDF témoin d'une ligne : `avant.png` ne montre pas la mise en page de TF Buddy.
