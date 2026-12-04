# Part 3, Ventes, caisse, commandes : les points « Différent » et « Confort »

Compte rendu du 04/12/2026. Il couvre la section « À corriger » de `3-ventes-caisse-commandes.md` : « 2. Différent du
panel » (1 à 8) et « 3. Confort » (1 à 8).

Les captures sont faites au banc (127.0.0.1:8433, `deviceScaleFactor: 1`, données fictives). Les simulateurs ont d'abord
été alignés sur ce que TF Buddy rend vraiment, pour que les captures « avant » montrent les défauts :

- `banc/caisse_sim.php` : un différé non facturé (479834) ; `product_portion_label` ; les codes `CASH` / `CARD` sans
  numéro dans `correction-state` et `payment_snapshot`.
- `banc/livraison_sim.php` : `pick_up_datetime` et `stale` sur les affectations ; `depot_address` sur la tournée 1.

| Point | Titre | État | Où / pourquoi | Captures |
|---|---|---|---|---|
| D1 | Reçu d'un différé | **fait** | `caisse.js:193` : pas de « reçu PDF » pour un différé non facturé. `caisse.php:678` : le serveur le refuse (409, « sa pièce sera la facture »). Sur les vraies données, le ticket 479121 (différé du 01/12, non facturé) sort aujourd'hui en reçu PDF (GET, 200). Au banc : 409. | `3-caisse-recu-differe-avant/apres.png` |
| D2 | Rapport du Contrôle | **fait** | `caisse.js:465-469` : le rapport part avec le segment et les filtres de l'écran. `caisse.php:404-447` : filtres lus, paires filtrées comme l'écran, filtres dits à TF Buddy pour l'original (`status`, `match_type`, `payment_mismatch`, `id_employee`, `min_severity_score`). `caisse.php:700-711` : le composé ne garde que ces paires, et son en-tête dit le filtre. Au banc : 8 paires au lieu de 13. | `3-caisse-controle-rapport-avant/apres.png` |
| D3 | PDF de correction composé | **fait** | `caisse.php:723-750` : « Faite par », « Rendu en », « Le produit » ; colonnes TVA et HT ; « Offert » seulement s'il y en a. `caisse.php:99-108` (`caiPaiementDe`) : le mode de paiement par son numéro, sinon par son code (`CASH` : espèces), sinon son nom en minuscules. Pas `caiPaiement(id)` seul : `payment_snapshot` n'a pas de numéro (vrai `correction-state` : « CARD », sans id). | `3-caisse-correction-pdf-avant/apres.png`, `3-caisse-detail-correction-avant/apres.png` |
| D4 | Feuille de route | **fait** | `livraison.js:385-396` : l'heure de retrait de chaque commande (et sa date si ce n'est pas ce jour). En rouge, « date de la commande changée : affectation à corriger » (`stale`). En tête, « Départ 11:15 de <dépôt> » ou « du magasin ». Le plan imprimé en profite. | `3-livraison-feuille-avant/apres.png` |
| D5 | Quantité d'un produit à la pièce | **à décider** | Le rapport propose deux corrections : 3 décimales comme le panel (`preparation_tfb.php:507`), ou noter l'entier comme voulu. C'est un choix de produit, et `LISEZMOI.md` n'est pas dans ma liste. | — |
| D6 | Facture composée ouverte depuis Caisse | **pas fait** | La correction est dans `factures.php` (`facDocFacture`), tenu par un autre correcteur. | — |
| D7 | Refus nommés | **fait** | `caisse.php:54-67` : les 7 codes du panel, en clair (409, « relisez »). Côté serveur seul : pas de capture. | — |
| D8 | Corriger : la TVA | **fait** | `caisse.js:217, 223` : colonne « TVA » (`l.tva`). | `3-caisse-corriger-avant/apres.png` |
| C1 | Erreur de page dans la recherche | **fait** | `caisse.js:490-491` : la recherche se rend à la frappe ; le `change` du blur ne relance plus le rendu. Au banc : 1 erreur de page avant, 0 après. Rien ne change à l'écran : pas de capture. | — |
| C2 | Portion répétée | **fait** | `caisse.php:88-92` (`caiNomPortion`), utilisé `:178, 205, 317`. Sur les vraies données, 4 tickets du 03/12 avaient « Quiche … — 1/4 · 1/4 » dans « ce qui reste à rendre ». | `3-caisse-detail-correction-avant/apres.png` |
| C3 | Valeur estimée d'une correction | **fait** | `caisse.php:277` (`caiValeur`), `caisse.js:211-212` : valeur restante × unités / reste, sans arrondir l'unité. Au banc, Cougnou × 3 : 5,79 € devient 5,80 €. | `3-caisse-corriger-avant/apres.png` |
| C4 | Rattacher un client | **fait** | `caisse.php:809-844` : `id_client` seul, puis `will_be_invoiced` à part, s'il change (comme `transaction.view.php`). Pour retirer le client, « facture requise » tombe d'abord. Si la seconde écriture échoue, l'écran le dit, à relire, sans rien rejouer. Côté serveur seul : pas de capture. | — |
| C5 | Modifier une commande | **fait** | `preparation.js:247, 260, 299-301` : les lignes ne partent que si elles ont changé (id, quantité, prix). Vérifié au banc : l'heure seule changée part sans `lignes`. Rien ne change à l'écran : pas de capture. | — |
| C6 | Plan imprimé | **fait** (le titre) | `livraison.js:744-745` : « Les tournées qui roulent le vendredi 04/12/2026 ». Imprimer aussi les autres tournées ajouterait une fonction : à décider. | `3-livraison-plan-avant/apres.png` |
| C7 | Message de refus de la Préparation | **fait** | `preparation_tfb.php:356-358` : un refus de droit dit de connecter le compte TF Buddy du magasin (`pclRefusDit`), pas « HTTP 401 : INVALID_TOKEN ». | `3-preparation-refus-fiche-avant/apres.png` |
| C8 | Fiche de production | **fait** | `preparation_tfb.php:397-399` : la note dit qu'une commande payée dont l'heure de retrait est passée compte comme remise et n'est pas sur la fiche. | `3-preparation-fiche-production-avant/apres.png` |

## Remarques

- **Remboursement par défaut.** Liée à D3 : `correction-state` ne numérote pas le paiement. Le choix par défaut de
  « Rembourser en » tombait donc sur « Carte », même pour un ticket payé en espèces. `caisse.js:438` prend maintenant
  le mode du ticket (capture `3-caisse-corriger-apres.png` : « Espèces »).
- **D2, l'original.** Pour TF Buddy, `payment_mismatch` veut dire « mêmes produits et quantités, autre paiement ». Le
  segment « Paiement différent » de l'écran compte aussi les paires « un produit d'écart ». L'original peut donc porter
  moins de paires que le composé. Changer le sens du segment serait un choix de produit.
- **Payonic.** Le moyen de paiement 7 s'affiche « autre (7) » dans Tickets : 6 tickets les 02 et 04/12 au magasin 3.
  Non changé : rien ne dit son nom pour le numéro 7.
- **Capture « avant » du refus (C7).** Elle a été prise en remettant l'ancienne ligne le temps de la capture. La
  réponse est refaite sans jeton ni cookie : Chromium remet le cookie `tfb_jeton_3` après l'interception.
- **Tests.**
  - `tests_caisse.php` : 149 ok. Les attentes de rattacher, du libellé de paiement et de « rendu » suivent le
    nouveau comportement.
  - `tests_preparation.php` : 112 ok. `tests_livraison.php` : 226 ok. `tests_commandes.php` : 90 ok.
  - `tests_noms_globaux.php` et `test_chargement.php` passent. `node --check` passe sur `caisse.js`,
    `preparation.js` et `livraison.js`.

## Non vérifié

- **Contrôle sur les vraies données.** Il exige le compte du magasin. Le cockpit en ligne répond « connectez-le ». Les
  filtres passés à `report.pdf` n'ont pas été essayés chez TF Buddy.
- **Rattacher en deux écritures.** Ce que le vrai TF Buddy fait des deux PATCH n'a été vu qu'au banc. Le panel fait de
  même.
- **PDF d'une correction réelle.** Le magasin 3 n'en a aucune en décembre.
- **Feuille de route réelle.** Les tournées exigent le compte du magasin.
