# 12 · Produits et Production : le nom de fichier de l'original de TF Buddy

**Codé le 05/12/2026 : l'original de TF Buddy sous le nom du composé, sans suffixe** (`panel/src/produits_tfb.php:851`
`pdtNomFichier`, `:875` `pdtNomPeriode`, `:886` `pdtDocumentOriginal` ; `panel/src/production_tfb.php:505` `ptfNomListe`,
`:530` ; `panel/src/caisse.php:700` ; `panel/src/factures.php:914` ; `panel/src/rapports_tfb.php:779`).

**Décision de Sam : non, pas de suffixe** (« 12 non, retire TF Buddy des noms de fichier »). Ce qui est codé :

- Produits : le composé et l'original prennent leur nom à `pdtNomFichier` (liste des prix, prix entreprises, période,
  pertes, détail des pertes, et les mouvements de stock en CSV, même règle). Pour la période, son nom est lu dans
  `GET /product-availability-periods` (compte du magasin d'abord) ; illisible : son numéro (`Periode_14_Gosselies`),
  l'original part quand même. Le magasin : `dmMagasin` (liste blanche). Sans composé (IT, PL, liste générale,
  allergènes, fiches) : le nom d'aujourd'hui (`Tarifs_2026-12-05_IT.pdf`).
- Production : `Liste-de-production_<magasin>_semaine-du-<lundi>`, composé comme original.
- Caisse, Factures, Ventes et marge : le suffixe `_TF-Buddy` d'A2 retiré.
- Tests : `tests_produits` (171 ok), `tests_production` (173 ok), `tests_caisse`, `tests_factures`, `tests_documents`
  (aucun « TF-Buddy » dans le PHP et le JS servis de tous les domaines).
- `code.png` : les noms lus au banc après le code (`ETAPE=code node capturer.cjs`). Composé et original portent le même
  nom : téléchargés tous deux, le navigateur numérote le second.

**Décision de Sam.** `| 12 | 4 | reste d'A2 : noms de fichier des Produits et de la Production | oui : la même règle, `_TF-Buddy` |`

**Aujourd'hui.** L'original de TF Buddy se télécharge sous un nom à lui, sans le magasin, parfois sans rapport avec le
nom du composé. Noms lus au banc (`Content-Disposition`, le composé puis `original=1`), le 05/12/2026 :

| Document | Le composé | L'original aujourd'hui |
|---|---|---|
| 11 · Liste des prix, FR | `Liste-des-prix_Gosselies_2026-12-05_FR.pdf` | `Tarifs_2026-12-05_FR.pdf` |
| 12 · Prix entreprises, FR | `Prix-entreprises_Gosselies_2026-12-05_FR.pdf` | `Tarifs_2026-12-05_FR.pdf` |
| 12 · Prix entreprises, NL | `Bedrijfsprijzen_Gosselies_2026-12-05_NL.pdf` | `Tarifs_2026-12-05_NL.pdf` |
| 13 · Période de vente | `Periode_Gamme-Standard_Gosselies.pdf` | `Periode_14.pdf` |
| 15 · Pertes | `Pertes_Gosselies_2026-11-06_2026-12-05.pdf` | `Pertes_2026-11-06_2026-12-05.pdf` |
| 16 · Pertes, détail | `Pertes-detail_Gosselies_2026-11-06_2026-12-05.pdf` | `Pertes_2026-11-06_2026-12-05.pdf` |
| 17 · Liste de production | `Liste-de-production_Gosselies_semaine-du-2026-11-30.pdf` | `Liste-de-production_TF-Buddy_2026-12-05.pdf` |

Deux documents différents portent le même nom d'original : la liste des prix et les prix entreprises d'une même langue ;
les pertes et leur détail. Dans le code : `pdtDocumentOriginal` (`panel/src/produits_tfb.php` : `'Tarifs_…'`,
`'Periode_' . $id`, `'Pertes_…'`) et `ep_production_document` (`panel/src/production_tfb.php` :
`dmFichier('Liste-de-production', 'TF-Buddy', $date)`).

**Proposé.** `apres.png` : le même tableau, l'original sous le nom du composé suffixé `_TF-Buddy`, la règle de la Caisse
et des Factures. Le nom du composé ne change pas. Un nom par document ; les deux fichiers se rangent côte à côte.

| Document | L'original proposé |
|---|---|
| 11 | `Liste-des-prix_Gosselies_2026-12-05_FR_TF-Buddy.pdf` |
| 12, FR | `Prix-entreprises_Gosselies_2026-12-05_FR_TF-Buddy.pdf` |
| 12, NL | `Bedrijfsprijzen_Gosselies_2026-12-05_NL_TF-Buddy.pdf` |
| 13 | `Periode_Gamme-Standard_Gosselies_TF-Buddy.pdf` |
| 15 | `Pertes_Gosselies_2026-11-06_2026-12-05_TF-Buddy.pdf` |
| 16 | `Pertes-detail_Gosselies_2026-11-06_2026-12-05_TF-Buddy.pdf` |
| 17 | `Liste-de-production_Gosselies_semaine-du-2026-11-30_TF-Buddy.pdf` |

**À coder.**

- `panel/src/produits_tfb.php` : le nom du composé calculé à un seul endroit (une fonction que `ep_produits_document` et
  `pdtDocumentOriginal` appellent toutes deux), l'original y ajoutant `_TF-Buddy`. `pdtDocumentOriginal` a pour cela besoin
  du magasin (`dmMagasin($shop)`, lu aujourd'hui après elle), des mots de la langue (`dmT`) et, pour la période, de son
  nom.
- `panel/src/production_tfb.php`, `ep_production_document` : `dmFichier('Liste-de-production', dmCourt(dmMagasin($shop)),
  'semaine-du-' . ptfSemaine($date)[0]) . '_TF-Buddy'` (le lundi se calcule sans TF Buddy).
- Lectures de plus, sur le chemin de l'original seulement, avec le compte du magasin d'abord (`tfaLire`) :
  `GET /shops/{s}?include=peppol_identifiers` (le nom court du magasin, par la liste blanche `dmMagasinDe`) et, pour la
  période, `GET /product-availability-periods` (son nom). Aucune écriture.

**Tests.** `panel/bin/tests_produits.php` et le test de la Production : le nom du composé et celui de l'original sortent
de la même fonction, l'original finit par `_TF-Buddy`, plus de `'Tarifs_'`, `'Periode_' . $id` ni `'Pertes_'` dans
`pdtDocumentOriginal` (ces routes sortent par `exit` : lu dans le source, comme `tests_factures` et `tests_caisse` pour
A2). Au banc : `node capturer.cjs` relit les sept paires de noms ; aucun nom d'original en double.

**Incertain.**

- **15 · Pertes** n'est pas dans la liste de la décision mais partage la ligne de code de 16 : proposé avec elle (sinon
  les deux originaux gardent le même nom).
- **Sans composé** (l'original est le seul document) : la liste des prix en italien ou en polonais
  (`Tarifs_2026-12-05_IT.pdf`), la liste générale sans date (`Tarifs_general_FR.pdf`), l'analyse de planification
  (`Analyse-de-planification_2026-11-29_2026-12-05.pdf`), les allergènes, les fiches techniques. La règle ne dit rien
  d'eux. Proposition : le même gabarit de nom avec le magasin et le suffixe pour les listes des prix
  (`Liste-des-prix_Gosselies_2026-12-05_IT_TF-Buddy.pdf`), le reste inchangé. À trancher.
- **14 · Périodes** (plusieurs en un PDF) n'a pas d'original : rien à nommer.
- **Si la lecture de plus échoue** (le magasin ou la liste des périodes ne répond pas) : servir quand même l'original,
  sous `Periode_<id>_TF-Buddy.pdf` ou sans le nom du magasin, plutôt que refuser le PDF. À confirmer.
- **17** : l'original de TF Buddy est le modèle de la semaine (`weekly-template/pdf`) ; son nom d'aujourd'hui porte la
  date du jour, le nom proposé le lundi de la semaine, comme le composé.
- Les noms viennent du banc (magasin 3, données fictives) ; les routes réelles donnent les mêmes noms puisque c'est le
  cockpit qui les pose, pas TF Buddy.
