# 16 · Le nom du PDF des redevances (part 7, C3)

**Fait le 04/12/2026 : option B** (`panel/src/redevances_tfb.php:169, 177`, `redFichierPdf`). Capture : `code.png`.

**Question** : quel nom donner au PDF d'une facture de redevances ? Celui de TF Buddy, le repli du panel, ou le nôtre ?
Aujourd'hui, c'est `redevances-RB-202611-0003.pdf` (`dmOriginal`, `doc_magasin.php:400`).

**Panel TF Buddy** (`controllers/Royalty/RoyaltyController.php:108-119`, `core/ApiClient.php:125`) : il prend le nom de
l'en-tête `Content-Disposition: attachment` de TF Buddy, sinon `royalty_invoice_{id}.pdf`, toujours en téléchargement.
**Spécification de test** : elle documente un nom de fichier pour d'autres PDF (bons, CMR, tickets), **pas pour celui-ci**
(« Invoice PDF. »). Le panel retombe donc sans doute sur `royalty_invoice_112.pdf`. Le vrai PDF n'a pas pu être lu (401/403).

**Options** :
- A, comme le panel : le nom de TF Buddy, sinon `royalty_invoice_{id}`. Il faudrait capter les en-têtes dans
  `PanelApi::binaire` (`shared/src/panel_api.php:376`), qui ne les garde pas.
- B, notre nom en français, au format des autres pièces (`dmFichier` : `Facture_…`, `Ticket_…`, `Bon-de-commande_…`).

**Recommandation : B.** A donnerait un nom anglais avec l'id interne, pas le numéro de la facture, pour un gain incertain.
B ne change qu'une ligne et aligne le nom sur les autres pièces : `Redevances_RB-202611-0003.pdf`.

**Code** :
- `redFichierPdf` : `dmFichier('Redevances', numéro)`, sinon l'id. `ep_redevances_pdf` l'utilise.
- `doc.js` le montre sous le titre, et « Télécharger » l'enregistre, sans changement.
- Tests : `tests_redevances.php:161-164` (nom normal, caractères spéciaux, sans numéro ; 47 ok).
**Incertain** : le nom que TF Buddy enverrait lui-même (jamais lu).
