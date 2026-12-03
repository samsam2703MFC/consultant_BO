# Trésorerie › Redevances — module 12 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; les captures du code tiennent
lieu de maquette).

Repris de la page « Factures de royalties » du panel TF Buddy (dépôt ThaiZu/tfb-panel : `controllers/Royalty`,
`views/royalties`, libellés de `resources/lang/page/fr/royalties.json`). Serveur : `panel/src/redevances_tfb.php` ;
écran : `panel/public/dashboard/redevances.js` + `.css`, un onglet de la Trésorerie prêté au module de trésorerie comme
les Frais (`?vue=redevances` l'ouvre).

| Partie | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| L'état du compte | `GET /panel/royalties/billing-status` | à jour (vert), échéance proche (ocre), en retard (bordeaux : TF Buddy peut restreindre le panel) ; le total de l'année |
| La liste | `GET /panel/royalties/invoices` | les factures : période, émise, échéance, montant TTC (et HTVA), statut, paiement ; filtres ; PDF ; Payer |
| La fiche | `GET /panel/royalties/invoices/{id}` | le résumé, le règlement (CA net, taux, montant), les lignes, le paiement, l'historique des paiements, le vendeur et le destinataire |
| Le PDF | `GET /panel/royalties/invoices/{id}/pdf` | dans l'aperçu commun (`DashDoc`), tel que TF Buddy le rend |
| Payer | `POST /panel/royalties/invoices/{id}/pay`, `…/reconcile` | « Payer par carte » ouvre Stripe Checkout dans un nouvel onglet ; « Vérifier le paiement » relit le paiement chez Stripe puis la facture |

## Tranché (03/12/2026, « fais tout »)

1. **Pas de doublon** : la Trésorerie n'avait rien sur les redevances (le Plan prévoit des paiements, il ne lit pas les
   factures). Un onglet de plus, pas d'entrée au rail.
2. **Le compte TF Buddy du magasin seul, et le bon** : TF Buddy lit le magasin dans le jeton ; le cockpit vérifie que ce
   jeton est celui du magasin regardé (`btqBonMagasin`, partagé avec l'Assistance), sinon l'écran montrerait les factures
   d'un autre magasin.
3. **Le PDF n'est pas recomposé** au gabarit du dashboard : c'est une pièce émise par le franchiseur (comme le ticket de
   caisse), servie telle quelle.
4. **Payer** : seulement une facture à payer (émise ou en retard, non payée), relue avant ; l'adresse rendue par TF Buddy
   n'est suivie que si elle est chez `checkout.stripe.com`, en https (`btqStripeUrl`, partagé avec la Boutique en ligne).
   Le retour de Stripe va au panel TF Buddy (son adresse de retour est fixée par TF Buddy) : le dashboard propose donc
   « Vérifier le paiement ». Le virement reste possible : l'IBAN du franchiseur et la communication sont rappelés.
5. **Le montant en retard** du bandeau est celui des factures en retard seulement (`amount_due` de TF Buddy compte aussi
   celles à échoir).
6. **Listes blanches** : ni les clés ou notes des instantanés vendeur et destinataire, ni les identifiants Stripe.
7. Pas de nombre au rail, rien au téléphone.

## Captures du code

`capturer-code.cjs` (le vrai dashboard, magasin 3, le module sur le banc `redevances_sim.php`, **sociétés fictives**,
Stripe simulé : rien ne part chez Stripe) : `code-1-liste`, `code-1b-payees`, `code-2-fiche-payee`,
`code-3-fiche-en-retard`, `code-4-paiement-ouvert`, `code-5-payee`, `code-6-liste-apres-paiement`, `code-7-pdf`,
`code-8-sans-compte`.

## Côté TF Buddy (pour le rapport final)

- L'adresse de retour de Stripe Checkout est fixée par TF Buddy (le panel) : un paiement lancé du dashboard revient au
  panel TF Buddy ; il faudrait que `pay` accepte une adresse de retour (liste blanche côté TF Buddy).
- `billing-status` donne `amount_due` tout compris (échu et à échoir) sous l'état « en retard ».

Tests : `php panel/bin/tests_redevances.php`.
