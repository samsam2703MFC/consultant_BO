# Caisse › Tickets › « reçu PDF » : le reçu d'un ticket (demande de Sam du 05/12/2026)

## Demande de Sam

« Refaire l'ux du fichier. » Sa capture : dashboard › Caisse › Tickets (Halle), un ticket ouvert, « reçu PDF ». L'aperçu
s'ouvre sur « Ticket_1040142612050001.pdf · original TF Buddy » : la page de TF Buddy telle quelle (Times, grand titre
« Ticket de caisse », Date / N° ticket, « Émetteur » et l'adresse, tableau # · Produit · Qté · Rém. · Net · TVA · Total
net · Total brut plein de « 0.00 », points décimaux, puis Total HT, Total TVA avec base / taux / taxe en tout petit,
Total brut).

## Aujourd'hui (`avant.png`)

**Pourquoi l'original s'ouvre** : ce n'est pas un repli ni une panne. Le cockpit n'a **pas** de reçu composé pour un
ticket non facturé. Dans `ep_caisse_document()` (`panel/src/caisse.php`), un ticket sans `id_invoice` part tout droit
sur `dmOriginal('/transactions/{id}/receipt', 'Ticket_<clé>')` : c'est la décision 3 du 03/12/2026
(`docs/maquettes/documents/LISEZMOI.md` : « le ticket de caisse reste celui de TF Buddy […] il ne se recompose pas »,
prise parmi les réponses recommandées, sans Sam). Le « reçu composé, version A » n'existe que pour un ticket **facturé** :
c'est sa facture (`facDocFacture`). La réponse n'a donc pas d'en-tête `X-Document: compose` ; `doc.js` la marque
`seulOriginal` : « · original TF Buddy » sous le titre, et pas de bouton « Notre version ». Le nom du fichier n'a pas
non plus le suffixe `_TF-Buddy` (A2 ne l'a mis qu'aux originaux de la facture, de la correction et du Contrôle).

Reproduit au banc (ticket fictif 479679, magasin 3) : `GET /dashboard/caisse/document?shop=3&type=recu&id=479679` →
200 `application/pdf`, `filename="Ticket_3202612050479679.pdf"`, sans `X-Document`. Le banc rend un PDF vide à la place
de l'original : sa page est redessinée dans le cadre d'après la capture de Sam (police, colonnes, points décimaux), avec
les chiffres du ticket du banc.

## Proposé (`apres-A.png`, recommandé ; `apres-B.png`)

Un ticket non facturé ouvre un **reçu composé** au gabarit des documents (version A : Gotham Light / Medium, le Ruby au
filet d'en-tête et au total, virgules décimales, « € ») ; le bouton **« Original TF Buddy »** est à côté (`original=1`,
fichier `Ticket_<clé>_TF-Buddy.pdf`, `original-A.png`).

- En-tête : « REÇU », « Ticket 3202612050479679 ».
- Émetteur : la fiche du magasin par liste blanche (`dmMagasin`) ; « Client » en face seulement si un client est rattaché.
- Une rangée : **Date** « 05/12/2026 à 12:12 » · **Paiement** « espèces ».
- Les lignes : **Produit · Qté · Prix · Montant**. La colonne **Remise** n'apparaît que si une ligne a une remise
  (« −2,90 € » sur cette ligne seule) ; la colonne **TVA** (le taux) que si le ticket a plusieurs taux.
- Les totaux : **Total HT** 28,96 € · **TVA 6 %** 1,74 € (une ligne par taux) · **Total payé** 30,70 € (« Total » si le
  ticket n'est pas payé).
- Un ticket corrigé depuis : une ligne, « Ce ticket a été corrigé depuis : les corrections sont dans Caisse ›
  Corrections. »
- Règle de la TVA : refaite par taux sur le TTC des lignes, base = TTC × 100 ÷ (100 + taux) au centime, TVA = TTC − base.
  `total_tax_value_after_discount` de TF Buddy n'est pas lu (il y écrit TTC × taux : 1,83 € ici, ligne à ligne, au lieu de 1,74 €, B2).
- L'original est servi à la place (comme pour une facture incomplète) si le ticket n'a pas de ligne, si une ligne n'a
  de taux ni dans le ticket ni dans `correction-state`, ou si les lignes ne retombent pas sur le total à 2 cents près.

**B** : la même pièce, la TVA en petit tableau **Taux · Base HT · TVA · TTC**, puis le seul **Total payé**. Plus complet
quand il y a plusieurs taux, mais un tableau de plus pour un ticket à un seul taux (le cas courant d'une boulangerie) :
**A recommandé**.

Données : le ticket fictif du banc (6 lignes, 6 %, 30,70 € en espèces), le même dans les trois images.

## À coder

Prototype complet, essayé au banc : `$SCR/dem-tmp/q3/prototype.diff`
(`SCR=/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad`), à appliquer tel quel (`git apply`).

- `panel/src/caisse.php` : `ep_caisse_document()` (branche `recu`, ticket sans facture : le ticket lu avec ses lignes,
  `original=1` → l'original suffixé `_TF-Buddy`, sinon `caiRecu` → `caiDocRecu` → `dmSortie`, l'original en repli) ;
  nouvelles `caiTauxDesLignes()`, `caiRecu()` (pure), `caiDocRecu()`. Le docblock de la route dit la nouvelle règle.
- Rien à changer à l'écran : `caisse.js` ouvre déjà la pièce avec `original: true` ; `X-Document: compose` (posé par
  `dmSortie`) fait paraître « Original TF Buddy ».
- Banc (`panel/docs/maquettes/clients-panel/banc/caisse_sim.php`) : les lignes d'un ticket portent `id`,
  `item_tax_perc` (6) et `total_tax_value_after_discount` (TTC × taux, comme TF Buddy).
- Routes de TF Buddy, en lecture seule : `GET /transactions/{id}?include=products` (déjà lue pour le détail du ticket),
  `GET /transactions/{id}/correction-state` (seulement si une ligne n'a pas `item_tax_perc`), `GET /shops/{s}` (la fiche,
  liste blanche), `GET /transactions/{id}/receipt` (l'original). Le compte du magasin d'abord, le consultant sinon
  (`achLire`, comme aujourd'hui) ; aucune écriture.
- À mettre à jour après accord : la décision 3 de `docs/maquettes/documents/LISEZMOI.md` et une ligne dans
  `panel/CLAUDE.md` (Caisse, documents).

## Tests

- `php panel/bin/tests_documents.php` (102 ok) : nouvelle partie « Reçu d'un ticket non facturé » — six lignes à 6 % :
  base 28,96 €, TVA 1,74 € (pas TTC × 6 %) ; « Reçu », numéro, date à l'heure, paiement ; virgules, « € », aucun point
  décimal ; pas de colonne Remise ni TVA sans remise et à un taux ; une remise → la colonne et « −2,90 € » sur sa ligne
  seule ; deux taux → une ligne de TVA par taux (21 % : base 11,49 €, TVA 2,41 €) et le taux par ligne ; ligne sans taux
  → null, sauf si `correction-state` le donne ; lignes ≠ total, ou sans ligne → null ; client nommé, « corrigé depuis » ;
  pas de mot de passe de la fiche ; la route (composé, original à côté et en repli).
- `php panel/bin/tests_caisse.php` (179 ok) : A2 compte désormais six originaux suffixés `_TF-Buddy`.
- `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php` : verts ; tous les
  `panel/bin/tests_*.php` verts (sauf `tests_boite_pilote.php`, non lancé sans base de test IMAP, comme avant).
- Au banc (`capturer.cjs`) : le script échoue si l'avant n'est pas l'original seul, ou si l'après n'a pas
  `X-Document: compose` et le bouton « Original TF Buddy ».

## Incertain

- **Le réel n'a pas été lu** (consigne) : que `GET /transactions/{id}?include=products` rende bien `item_tax_perc` et
  `id` pour chaque ligne (le modèle du panel TF Buddy, `TransactionProductModel`, les a ; sinon `correction-state`
  prend le relais, et sans lui l'original est servi) ; que la somme des lignes retombe sur
  `total_gross_amount_after_discount` (une remise au niveau du ticket, hors lignes, ferait servir l'original). À vérifier
  sur le ticket 1040142612050001 de Halle, en lecture.
- La page « avant » est une **reconstitution** de l'original d'après la description de la capture : sa TVA y est la juste ;
  si l'original de TF Buddy écrit lui aussi TTC × taux, l'écart est un défaut de plus de l'original, non vérifié.
- **À trancher par Sam (et son comptable)** : le ticket de TF Buddy est la pièce de la caisse ; la décision 3 du
  03/12/2026 le gardait pour cette raison. Le reçu composé est une copie lisible, l'original restant à un clic. Si un
  système de caisse enregistreur certifié (SCE) impose des mentions sur le ticket remis au client, le reçu composé ne
  doit pas le remplacer au comptoir ; il n'y prétend pas (titre « Reçu », pas « Ticket de caisse »).
