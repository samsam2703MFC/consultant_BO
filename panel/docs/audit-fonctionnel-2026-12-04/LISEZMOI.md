# Audit fonctionnel du dashboard magasin — 04/12/2026

Demande de Sam (04/12/2026) : « un audit complet de tout le site, formulaires et sous-formulaires, voir si tout
fonctionne comme dans TF Buddy panel (impression des relevés mensuels, journaliers…) », puis « corrige les bloquants ».

Chaque écran a été comparé au panel TF Buddy (dépôt ThaiZu/tfb-panel) :
- au banc, où TF Buddy est simulé : les formulaires, et le corps de chaque requête envoyée ;
- sur les vraies données, en lecture seule (GET) : les chiffres et les documents.

Aucune écriture réelle n'a été faite, et aucune donnée personnelle n'est reprise dans les rapports.

## Les sept parts

| Part | Rapport | Points | Bloquants |
|---|---|---|---|
| 1. Rapports et relevés | `1-rapports-releves.md` | relevés jour et mois identiques à TF Buddy (PDF au texte près, CSV à l'octet) | 3 |
| 2. Factures et Peppol | `2-factures-peppol.md` | 69 : 38 pareil, 16 différent, 8 manquant, 7 cassé | 5 |
| 3. Ventes, caisse, commandes | `3-ventes-caisse-commandes.md` | 65 : 48 pareil, 16 différent, 1 cassé | 2 |
| 4. Clients, bureaux, offres | `4-clients-bureaux-offres.md` | 53 : 43 pareil, 9 différent, 1 cassé | 1 |
| 5. Produits et production | `5-produits-production.md` | 53 | 3 |
| 6. Achats et stock | `6-achats-stock.md` | 79 : 56 pareil, 15 différent, 4 manquant, 4 cassé | 4 |
| 7. Équipe, marketing, réglages | `7-equipe-marketing-reglages.md` | 68 : 55 pareil, 10 différent, 3 cassé | 2 |

Les captures des constats sont dans `captures/`. Celles des correctifs sont dans `correctifs/`, en deux temps : `-avant`
puis `-apres`, prises au banc.

## Les bloquants corrigés (04/12/2026)

**Écritures faites avec le compte du cockpit** (parts 3, 5, 7)
- Caisse, Préparation, Livraison, Nouvelle tournée, Mon équipe, le prix d'un produit et le rapprochement de la Clôture
  reprenaient le compte du consultant ou de l'admin quand TF Buddy refusait le magasin.
- Ils écrivent maintenant avec le compte du magasin seul, et le bon : `tfaBonMagasin` puis `tfaEcrireMagasin`.
- Le compte d'un autre magasin est refusé avant tout envoi. Une session expirée le dit en clair.
- Sans réponse de TF Buddy : « issue incertaine, relisez », jamais renvoyée.

**Rapports** (part 1)
- L'Analyse produits gardait pour toujours une journée finie : au magasin 3, le 03/12, 3 137,30 € contre 2 938,16 €
  chez TF Buddy. Une période finie ne se garde plus qu'une fois lue au moins 7 jours après sa fin ; avant, elle se
  relit au plus toutes les heures.
- La même règle vaut pour les ventes gardées du panel et du N-1 (`shared/src/ventes_garde.php`, `ventesGardeValable` :
  `pvMois`, `pvE`, `pvCa`, `vsP`, `vsA`, `vsPro`). Les lignes de tickets (`pvL`) restent gravées : une correction est un
  document à part, le ticket garde ses lignes.
- Le CSV du mois a maintenant 120 s pour arriver, au lieu de 30.
- Jour : la TVA et le net viennent du résumé du CSV du jour, au centime du PDF officiel (15 cas sur 15).
- Mois : l'écran ne donne plus que le brut, et renvoie au PDF du mois pour la TVA et le net.

**Factures et Peppol** (part 2)
- L'envoi Peppol, et son renvoi, ne demandent plus d'identifiant Peppol : TF Buddy cherche l'entreprise par son numéro
  de TVA. Un avertissement discret le dit.
- Une facture non différée est payée, même quand `/invoices/{id}` ne porte pas `was_paid`.
- Le PDF composé imprime le HT et la TVA de TF Buddy (`vat_groups`).
- Le récapitulatif du mois n'a plus de colonnes HT et TVA vides, et son total est juste.
- Une note de crédit montre ce qu'elle retire.

**Offres** (part 4)
- La remise en % s'arrondit par pièce, comme le panel. Le serveur refait le calcul avant d'écrire (`ocRemiseLigne`).

**Produits** (part 5)
- La liste des prix originale de TF Buddy part avec les catégories cochées. Avant, elle rendait 404.
- Notre liste écrit le prix entier d'un produit à portions, avant ses portions.

**Achats** (part 6)
- Une photo de code-barres ne compte plus deux fois, et une photo « hors produit » ne fait plus deux pièces jointes.
- La recherche garde ce qui est tapé.
- La variation d'un tarif se compte au prix unitaire, chaque prix avec la taille de son colis.

**Réglages** (part 7)
- Les modèles d'e-mail s'ouvrent : TF Buddy écrit le type en majuscules.
- Le `login` n'est plus renvoyé à l'écran (Mon profil).

## Reste à faire

Les sections « Différent » et « Confort » de chaque rapport. Elles passent par une maquette avant/après avant d'être
codées.

Le même défaut de cache reste dans `panel/src/stats_ventes.php` (`svGraveValide`, cache `svH`) : pas encore corrigé.

À vérifier après la mise en ligne :
- **Achats, variation des tarifs (fournisseur 700, magasin 3)** : si TF Buddy ne garde que la taille actuelle du colis
  sur chaque prix, l'écran dira encore −50 %. Il faudrait alors que TF Buddy garde la taille du colis de chaque prix.
- **Liste des prix** : 1, 10 et 14 produits de l'original (magasins 2, 3, 4) ne sont pas dans `products/available`.
  Aucune route JSON ne donne la sélection du PDF : ce n'est pas corrigé.
