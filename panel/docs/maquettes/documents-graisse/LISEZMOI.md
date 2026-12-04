# La graisse des documents PDF du dashboard (04/12/2026)

Demande de Sam (04/12/2026), après la page refaite du rapport du mois : « ok fais l'avant/après pour tous les documents ».
Statut : **codé, variante A** (Sam, 04/12/2026 : « A, code le et met en ligne »). Les planches « A » sont le rendu du
code (`proposition.diff` est le changement fait). Tests : `php panel/bin/tests_documents.php` (la feuille : deux faces,
200 et 500, au-dessus du moteur) et `php panel/bin/tests_documents_police.php` (le PDF lui-même, par le wkhtmltopdf du
serveur : Gotham-Light et Gotham-Medium, jamais Gotham-Black ; sauté sans lui).

## Le constat

En ligne, tous les documents composés au gabarit (`panel/src/doc_magasin.php`) sortent épais, presque gras, alors que
leurs maquettes du 03/12 (`docs/maquettes/documents/`) montraient Gotham Light pour le texte et Medium pour les accents,
comme le dit le design system (§13.4, « Dashboard magasin »). Vérifié en ligne, par GET, sur « Ventes par produit » et
sur la page 5 refaite du rapport du mois : leurs polices sont Gotham-Black et Gotham-Medium, sans Gotham-Light.

## Pourquoi

1. Le moteur des PDF du cockpit (`rapPdfRendu` › `rapPdfHtml`, `consultant/src/rapports.php`) ajoute à chaque document
   ses propres polices « Gotham » (`docFontFaces` de `shared/src/doc.php` : 300 = Light, 400 = Medium, 700 = le fichier
   `Gotham_Regular.otf`, dont le dessin est le Black) et impose cette famille à tout le document (`!important`).
2. wkhtmltopdf (celui du serveur : 0.12.6.1, Qt patché) ne tient pas les graisses d'une famille comme un navigateur. Il
   range tous les fichiers chargés sous leur nom interne, « Gotham », quel que soit le nom donné dans la feuille, puis
   choisit le fichier avec ses propres paliers. 300, 400 et 500 lui sont « normal », et « normal » prend le fichier
   Regular (le Black). Le Light n'est choisi qu'à 100 ou 200.
3. Le gras (700) n'a plus de fichier plus épais : wkhtmltopdf le fabrique (faux gras) par-dessus le Black.

D'où le texte en Black et les accents encore plus épais. Reproduit ici avec le même wkhtmltopdf (le paquet jammy que
`shared/bin/deploy.sh` installe) : l'« avant » des planches a les mêmes polices que les PDF en ligne.

## Les deux propositions (A retenue)

Seul `panel/src/doc_magasin.php` change : la feuille du gabarit (`dmCss`), ses polices (`dmPolices`) et le pied
(`dmPiedHtml`, `dmDoc`). Les documents du consultant et de la Formation ne sont pas touchés.

- **A · texte Light, accents Medium** (`proposition.diff`) : le design system des documents et les maquettes du 03/12.
  - Les documents ont leur propre famille (`GothamDoc` : le Light déclaré en 200, le Medium en 500), posée au-dessus de
    celle du moteur. Ces deux graisses sont celles que wkhtmltopdf sait distinguer.
  - Le texte est en 200, les accents en 500 (gras, totaux, chiffres des tuiles, type de pièce), jamais en 700 : plus de
    faux gras.
  - Le rendu est le même dans Chromium (la page `format=html` et le repli de `rapPdfRendu`).
  - Polices du PDF après : Gotham-Light et Gotham-Medium.
- **B · texte Medium, accents en gras** (`proposition-B.diff`) : la même mécanique, mais le texte est en Medium (le trait
  normal de l'interface, §4.1) et les accents en 700. Pour wkhtmltopdf, c'est le Medium en faux gras : les accents se
  distinguent peu du texte. Plus foncé, plus lisible sur une imprimante de cuisine, plus loin du design system des
  documents.

À savoir pour les deux :

- **La taille.** wkhtmltopdf imprime environ 20 % plus petit que Chromium, qui a servi aux maquettes du 03/12. C'est déjà
  le cas aujourd'hui et ça ne change pas ici. A paraît donc plus pâle que ces maquettes.
- **La page 5 refaite.** Sa maquette B validée était dessinée en Helvetica. Elle reste en Gotham, comme les autres
  documents, et son pied reste en Helvetica, comme celui des pages de TF Buddy autour d'elle.
- **Les signes absents de Gotham** (une flèche, un symbole) prennent, comme avant, une police de secours du serveur.

## Les planches (avant | A | B, données fictives du banc)

| Image | Document | Module |
|---|---|---|
| `01-facture.png`, `02-facture-en.png` | facture (le néerlandais reste l'original de TF Buddy) | Factures |
| `03-note-de-credit.png`, `04-factures-du-mois.png` | note de crédit, factures du mois (paysage) | Factures |
| `05-correction-de-vente.png`, `06-controle-caisse.png` | correction de vente, Contrôle (paysage) | Caisse |
| `07-bon-de-commande.png` … `10-tarif-fournisseur.png` | bon de commande, demande d'achat, inventaire, tarif | Achats |
| `11-liste-des-prix.png`, `12-liste-des-prix-b2b-nl.png` | liste des prix (clients ; entreprises en néerlandais) | Produits |
| `13-periode.png`, `14-periodes.png` | période de vente, périodes de vente | Produits |
| `15-pertes.png`, `16-pertes-detail.png` | pertes, pertes · détail | Produits |
| `17-liste-de-production.png` | liste de production | Production |
| `18-fiche-de-production.png`, `19-fiches-de-preparation.png` | fiche de production, fiches de préparation | Commandes |
| `20-objectifs-du-mois.png` | objectifs du mois | Rapports |
| `21-ventes-par-produit.png` | Ventes par produit (paysage) | Vendre › Analyse |
| `22-rapport-du-mois-page-refaite.png`, `23-factures-reportees.png` | la page refaite du rapport du mois, le document seul | Rapports |

## Refaire les planches

```bash
BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
node panel/docs/maquettes/documents-graisse/capturer.cjs rendre /tmp/graisse/avant
git apply panel/docs/maquettes/documents-graisse/proposition.diff
node panel/docs/maquettes/documents-graisse/capturer.cjs rendre /tmp/graisse/A
git checkout panel/src/doc_magasin.php && git apply panel/docs/maquettes/documents-graisse/proposition-B.diff
node panel/docs/maquettes/documents-graisse/capturer.cjs rendre /tmp/graisse/B
git checkout panel/src/doc_magasin.php
node panel/docs/maquettes/documents-graisse/capturer.cjs planches /tmp/graisse/avant /tmp/graisse/A /tmp/graisse/B
```

Il faut wkhtmltopdf 0.12.6.1 (Qt patché) dans `/usr/local/bin`, comme sur le serveur, et poppler-utils. Sans
wkhtmltopdf, `rapPdfRendu` passe par Chromium et l'« avant » ne montre pas le défaut. `extras.php` rend les trois
documents que le banc ne sert pas : Ventes par produit, la page refaite et Factures reportées.
