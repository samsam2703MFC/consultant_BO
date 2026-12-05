# Correctifs · part 4 · Caisse et Factures (avec la visionneuse doc.js et les documents composés)

05/12/2026 · part 4 · **24 faits** (13 bugs : 1 bloquant, 4 majeurs, 8 mineurs ; 5 écarts de design ; 6 améliorations),
**0 pas fait**, **6 à décider** (A6, A7, A9, le reste d'A2, deux restes de D2). Rien sur Stripe.

Rapport d'audit : `../4-caisse-factures.md`. Tout essai au banc (TF Buddy simulé, données fictives, magasin 3) et dans la
base de test `cockpit_test_p4` ; aucune requête vers le vrai TF Buddy ni vers le cockpit en ligne. Captures en
`deviceScaleFactor: 2`, avant sur le code d'origine, après sur le code corrigé (préfixe `4-`, ce dossier). Chaque nouveau
test a été rejoué sur le code d'origine : il y échoue (Caisse 23 KO, Factures 27 KO, Documents 13 KO).

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 · revenir sur un client déjà ouvert (bloquant) | fait | Un client rouvert reprend ses tickets cochés, sa date, son délai et sa remise personnelle : `apresLecture` sur sa lecture gardée, comme au premier choix. | `panel/public/dashboard/factures.js` | `4-B1-differes-retour-*` (délai 30, remise cochée, tickets recochés) ; `tests_factures` (B1). |
| B2 · recherche par n° de ticket (majeur) | fait | « n° 12 » cherche le n° du jour seul ; « 12 » le n°, le montant, le client, la remarque ; la clé (magasin + date) ne se compare qu'entière ou par sa fin à partir de 6 chiffres. | `panel/public/dashboard/caisse.js` | `4-B2-recherche-numero-*` (1 ticket au lieu de presque tous) ; `tests_caisse` (B2, harnais node). |
| B3 · saisie suivie d'un clic (majeur) | fait | Le `change` d'un nombre met l'état à jour tout de suite ; le rendu attend la fin du geste (bouton relâché) : `rendreApres()`, `appui` posé au `pointerdown`. Caisse : quantité et offerts d'une correction ; Factures : délai, lignes et ajouts de la note de crédit. | `caisse.js`, `factures.js` | `4-B3-corriger-geste-*` (le motif « Tombé au comptoir » gardé), `4-B3-avoir-geste-*` (« Prix revu » gardé), 0 erreur de page ; `tests_caisse`, `tests_factures` (B3, harnais node). |
| B4 · facture sans PU hors TVA ni remise (majeur) | fait | Le document : colonnes PU HT et Remise (prix × quantité − total, sa part en % dessous) ; 16 × 2,20 € − 5,28 € (15 %) = 29,92 €. L'écran (détail d'une facture émise) : colonne Remise. | `panel/src/factures.php` (`facDocTable`), `factures.js` | `4-B4-facture-remisee-*`, `4-B4-detail-emises-*` ; `tests_factures` (B4). |
| B5 · Contrôle, compte d'un autre magasin (majeur) | fait | `tfaBonMagasin` avant toute lecture : le Contrôle 403 « …celui d'un autre magasin… », le rail sans nombre, le rapport (original et composé) 403. | `panel/src/caisse.php` | Extrait 1 ; `tests_caisse` (B5). |
| B6 · facture ouverte depuis la Caisse (mineur) | fait | Le reçu d'un ticket facturé lit les tickets de la facture (`/invoices/{id}/transactions`) : n°, heure et paiement, comme la même pièce aux Factures. | `panel/src/caisse.php` | `4-B6-facture-caisse-*` (la ligne « Tickets : … » et « Type de paiement ») ; `tests_caisse` (B6). |
| B7 · « Ticket » pour une facture (mineur) | fait | L'aperçu d'un ticket facturé s'intitule « Facture ». | `caisse.js` | `4-B7-titre-facture-*` ; `tests_caisse` (B7). |
| B8 · « Original TF Buddy » offert sur l'original (mineur) | fait | Servi sans `X-Document: compose` (ni `refait`), le PDF est l'original : « · original TF Buddy » sous le titre, pas de bascule vers le même fichier. | `panel/public/dashboard/doc.js` | `4-B8-D4-visionneuse-nl-*` (facture en néerlandais) ; `tests_documents` (B8, harnais node). |
| B9 · motif sous « Référence » (mineur) | fait | Le motif de la note sous « Motif » (« Reden », « Reason ») ; « Référence » reste le champ de l'acheteur. | `factures.php`, `panel/src/doc_magasin.php` (`DM_TEXTES`) | `4-B9-note-motif-*` ; `tests_factures` (B9). |
| B10 · délai « 0 » devient 14 (mineur) | fait | « 0 » ou un négatif donnent 1, le minimum du champ ; le repli (délai du client, sinon 14) pour un champ vide seulement ; « 7,4 » → 7. | `factures.js` | `4-B10-delai-*` ; `tests_factures` (B10, harnais node). |
| B11 · Peppol, facture créditée à 0,00 € (mineur) | fait | La liste Peppol montre le montant de la pièce qui part (`f.avant`), pas celui d'après ses notes. | `factures.js` | `4-B11-peppol-montant-*` ; `tests_factures` (B11). |
| B12 · corrections au-delà de 500 (mineur) | fait | `tronque` (6e page non lue, ou page illisible) ; l'écran : « Liste incomplète : N corrections lues, le reste n'est pas compté. Resserrez la période. » | `caisse.php`, `caisse.js` | `tests_caisse` (B12 : 7 pages, 2 pages, page 2 illisible). |
| B13 · Contrôle au-delà de 14 jours (mineur) | fait | Au-delà de 14 jours portant des paires, les tickets des 14 plus récents sont lus (avant : aucun) ; les autres jours sont comptés (`joursSansDetail`), et l'écran et le rapport le disent. | `caisse.php`, `caisse.js` | `tests_caisse` (B13 : 16 jours, 14 lus, 2 comptés). |
| D1 · Ruby pour « différent », « en retard » | fait | `.c-ko` en encre Medium dans les documents ; le Ruby reste au filet, au total dû, à l'encadré. | `doc_magasin.php` (`dmCss`) | `4-D1-recap-retard-*` ; `tests_documents` (D1). |
| D2 · glyphes hors Gotham | fait (code) | U+00A0 au lieu de U+202F (montants, quantités, objectifs, fiches de préparation) ; « du … au … » au lieu de « → » (Contrôle, demande d'achat) ; « ☐ » remplacé par une case dessinée (`.c-case`). `pdffonts` : 01 à 06, 08, 15, 19, 20, 21 et la facture de Caisse en Gotham seule (avant : Inter ou DejaVu Sans pour 06, 08, 15, 19, 20, 21). Restent les caractères des données (voir « À décider »). | `doc_magasin.php`, `shared/src/doc.php`, `caisse.php`, `achats.php`, `preparation_tfb.php`, `rapports_tfb.php` | `4-D2-controle-periode-*` ; `tests_documents` (D2), `tests_caisse` (D2), `tests_rapports`. |
| D3 · documents en anglais | fait | La ponctuation de la langue (`dp` : « : » insécable en français, « : » collé en anglais et en néerlandais) ; « Invoice date » (`dateFacture`). | `factures.php`, `doc_magasin.php` | `4-D3-facture-en-*`, `4-D3-note-en-*` ; `tests_factures` (D3). |
| D4 · visionneuse | fait | Titre en 400, voile de `.confirm` (`rgba(24,18,20,.42)`), erreur en `--danger` (§3 : le rouge d'erreur n'est pas celui d'arrêt `--stop` que l'audit proposait), × en bouton icône SVG (§7.12), fond `--paper`. | `doc.js`, `panel/public/dashboard/doc.css` | `4-B8-D4-visionneuse-nl-*` ; `tests_documents` (D4). |
| D5 · bleu hors palette | fait | `.cai-bleu` en `--ink` : un montant corrigé n'a pas de couleur à lui. | `panel/public/dashboard/caisse.css` | `4-D5-emises-creditee-*` ; `tests_documents` (D5). |
| A1 · Échap ferme les fenêtres | fait | Échap ferme la fenêtre ouverte de la Caisse et des Factures ; pas pendant l'envoi, pas quand la visionneuse est au-dessus. | `caisse.js`, `factures.js` | `tests_caisse`, `tests_factures` (A1). |
| A2 · un seul nom de fichier | fait (Caisse, Factures) | L'original porte le nom du composé, suffixé `_TF-Buddy` : facture, note de crédit, correction, Contrôle, récapitulatif (`Factures_Gosselies_2026-11_TF-Buddy.pdf`). Produits et Production : voir « À décider ». | `caisse.php`, `factures.php` | `4-B8-D4-visionneuse-nl-apres.png` (`Facture_F-3-2026-0111_TF-Buddy.pdf`) ; `tests_caisse`, `tests_factures` (A2). |
| A3 · sans compte, bouton désactivé | fait | `magasinConnecte()` passé au `pied()` des fenêtres (Marquer payée, Relancer, Référence…). | `caisse.js`, `factures.js` | `4-A3-payer-sans-compte-*` ; `tests_caisse`, `tests_factures` (A3). |
| A4 · À facturer coupé à 60 | fait | `tronque` ; « Les 60 premiers clients par ordre alphabétique seulement : les suivants n'apparaissent pas ici. » | `factures.php`, `factures.js` | `tests_factures` (A4 : 62 clients, 3 clients). |
| A5 · magasin pas inscrit sur Peppol | fait | Le détail d'une facture lit l'inscription ; pas inscrit : « Inscrire le magasin » au lieu d'« Envoyer par Peppol », et « Peppol : le magasin n'est pas inscrit, rien ne peut partir avant son inscription. » | `factures.js` | `4-A5-peppol-emises-*` ; `tests_factures` (A5). |
| A6 · note de crédit pour un prix | à décider | — | — | Voir plus bas. |
| A7 · entier pour une pièce non divisible | à décider | — | — | Voir plus bas. |
| A8 · focus dans la visionneuse | fait | Focus sur × à l'ouverture et après le chargement (le bouton, pas le voile qui porte aussi `data-doc="fermer"`), Tab en boucle, retour au bouton d'origine à la fermeture. | `doc.js` | `tests_documents` (A8, harnais node). |
| A9 · langue selon la fiche du client | à décider | — | — | Voir plus bas. |
| Hors liste · l'élision | fait | « d'octobre », « de novembre » (À facturer, Récapitulatif, Corrections). | `caisse.js`, `factures.js` | `tests_factures`. |

### Extraits (changements serveur)

1. **B5**, banc, `shop=3`, Contrôle du 29/11 au 05/12/2026 :
   - avant, jeton du magasin 2 : `GET /dashboard/caisse/controle` → 200 et les paires ; `/compte` → 200 `{"aVerifier":0}` ;
     `/document?type=controle` → 200, le rapport (« Contrôle 29/11/2026 → 05/12/2026 ») ;
   - après, jeton du magasin 2 : `/controle` → 403 `{"ok":false,"refus":true,"texte":"Le compte TF Buddy connecté est celui
     d'un autre magasin : connectez celui de ce magasin."}` ; `/compte` → 200 `{"ok":true,"aVerifier":null}` ;
     `/document?type=controle` → 403, le même texte ;
   - après, jeton du magasin 3 : 200, 200, 200 (« Contrôle du 29/11/2026 au 05/12/2026 »).

## À décider

- **A6 · note de crédit composée pour un prix ou une remise** : effort moyen, et pas de preuve possible ici (le banc garde
  le total d'origine d'une facture après une telle note, aucune facture réelle de ce genre en GET). Proposition : une ligne
  par écart de total (`total − totalApres`), avec la quantité ou le prix d'avant et d'après dessous.
- **A7 · entier pour une pièce non divisible dans une correction** : on ne sait pas ce que TF Buddy accepte pour une
  correction (la décision 06 porte sur les commandes). Proposition : la règle des commandes (`is_piece_based` sans
  `is_divisible` → entier), une fois TF Buddy d'accord.
- **A9 · langue de la facture selon la fiche du client** : il faut un champ de langue sur la fiche, que ni le banc ni le
  panel de TF Buddy n'ont (la langue d'un PDF y passe en paramètre). Proposition : la langue de la fiche choisie par défaut,
  le choix FR, NL, EN gardé pour forcer.
- **A2, le reste** : les listes des prix (11, 12), les périodes (13), le détail des pertes (16) et la liste de production
  (17) sont dans les fichiers d'autres parts (`panel/src/produits*.php`, production). Proposition : la même règle,
  `<nom du composé>_TF-Buddy.pdf`, par leurs agents.
- **D2, les caractères des données** : les émojis des périodes de vente (13, 14 : Unifont, DejaVu Sans) et « ⌀ » des pertes
  (16 : DejaVu Sans) viennent des libellés de TF Buddy. Proposition : à la composition, retirer les émojis et écrire
  « diam. » pour « ⌀ », plutôt qu'une police de plus.
- **D2, le pied du document 23** (« Factures reportées ») : en Helvetica, voulu (maquette B, `rtrPiedHtml` : le même pied
  que les pages de TF Buddy autour) ; sur le serveur il sort en Liberation Sans. Proposition : le garder en Helvetica dans le
  rapport du mois, et en Gotham quand la page refaite est servie seule.

## À dire à TF Buddy

- `GET /panel/sales-anomalies` (et `report.pdf`) prend le magasin du jeton, sans paramètre : le cockpit refuse maintenant
  le jeton d'un autre magasin (B5), mais l'API ferait mieux de prendre `shop` et de refuser un écart.
- Les lignes d'une facture ne séparent pas la remise du produit de la remise personnelle du client : la colonne Remise du
  composé donne les deux ensemble (B4). Un champ par remise permettrait de les écrire à part, comme l'original.
- Une correction de vente accepte-t-elle une quantité décimale pour une pièce non divisible ? (A7)
- La fiche d'un client porte-t-elle sa langue ? (A9)

## Textes à mettre à jour

- `docs/DESIGN_SYSTEM.md` §13 (« Formats », ligne 839) : « espace fine insécable U+202F pour les milliers » → l'espace
  insécable U+00A0 dans les documents : Gotham n'a pas U+202F, le PDF la prenait dans Inter. Y ajouter : ni « → » ni « ☐ »
  dans un document (« du … au … », une case dessinée), pour la même raison.
- `panel/CLAUDE.md` (la visionneuse, vers la ligne 343) : sans `X-Document: compose` le PDF servi est l'original, dit sous
  le titre, sans bascule ; l'original se télécharge sous le nom du composé suffixé `_TF-Buddy`.

## Tests

| Commande | Résultat |
|---|---|
| `php panel/bin/tests_caisse.php` | 179 ok, 0 KO (156 avant ; 23 nouveaux) |
| `php panel/bin/tests_factures.php` | 241 ok, 0 KO (214 avant ; 27 nouveaux) |
| `php panel/bin/tests_documents.php` | 91 ok, 0 KO (76 avant ; 15 nouveaux, la période de la demande d'achat mise à jour) |
| `php panel/bin/tests_rapports.php` | 133 ok, 0 KO (l'espace des objectifs mise à jour) |
| `php panel/bin/tests_documents_police.php`, `tests_rapport_transferts.php`, `tests_preparation.php`, `tests_achats.php`, `tests_produits.php` | 3, 33, 112, 187, 162 ok, 0 KO |
| les 60 `panel/bin/tests_*.php` | tous en code 0 |
| `consultant/bin/tests_{benchmark,benchmark_import,ca_net,cq_mail,documents,rapports_suspension}.php` (ils chargent `shared/src/doc.php`) | 39, 75, 12, 17, 15, 12 ok, 0 KO |
| `php pilotage-reseau/tests/hr/run.php` | 141 ok, 0 KO |
| `php shared/bin/tests_noms_globaux.php` | 345 fichiers, 5555 fonctions, aucune en double |
| `php shared/bin/test_chargement.php` | tous les points d'entrée se chargent |
| `php -l` (11 fichiers PHP touchés), `node --check` (`caisse.js`, `factures.js`, `doc.js`) | sans erreur |
| `pdffonts` sur les PDF composés du banc | voir D2 |
