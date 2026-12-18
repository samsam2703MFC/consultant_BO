# Retirer les phrases de résumé au-dessus des tableaux (18/12/2026)

Sam : « retirer dans l'ensemble du dashboard tous les [textes] de type : Décembre 2026 : 4 magasins comparés par TF Buddy.
1 mesure moins bien que la moyenne : articles par ticket. Le mois n'est pas fini : les chiffres sont ceux d'aujourd'hui,
pour tous. »

**Statut : maquette, en attente de validation.** Rien n'est codé.

Ce type de phrase est le `resume(…)` des écrans repris de TF Buddy : un paragraphe gris (`.cai-res`, `.ach-res` dans
Achats) qui redit en une phrase les chiffres du tableau juste dessous.

`planche.png` : sept écrans, avant à gauche, après à droite (banc, données FICTIVES ; l'« après » cache les phrases par
CSS, il montre ce que donnera le code). Captures : `avant-*.png`, `apres-*.png` ; `node capturer.cjs avant`,
`node capturer.cjs apres maquette`, puis `node planche.cjs`.

## Où elles sont (36 phrases chiffrées)

| Module | Fichier | Écrans |
|---|---|---|
| Rapports | `rapports.js` | Jour, Objectifs, Efficacité, Réseau |
| Caisse | `caisse.js` | Tickets, Corrections, Contrôle |
| Factures | `factures.js` | À facturer, Émises (et celles d'un client), Impayés, Documents |
| Produits | `produits.js` | Tarifs, En caisse, Périodes, Stock, Mouvements, Pertes |
| Production | `production-tfb.js` | Modèle de la semaine, Retours |
| Achats | `achats.js` | Matières, Tarifs, Commandes en cours, Reçues, Demandes d'achat, Stock |
| Commandes | `preparation.js` | Préparation |

## À trancher

1. **Les phrases « vides »** (« Aucun ticket le 18/12. », « Aucune facture en décembre 2026. ») : les garder — sans
   elles l'écran serait blanc — ou les retirer aussi.
2. **Les explications collées à une phrase chiffrée** (Tarifs : « Le prix est TTC ; un clic le change dans TF Buddy… » ;
   Commandes fournisseurs : « Une commande à un fournisseur libre part par e-mail… ») : elles partent avec la phrase, ou
   elles restent seules.
3. **Les autres lignes grises du même genre** : « Valeur estimée du magasin… » (Efficacité), les notes fixes (« Lu dans
   TF Buddy. Lecture seule au téléphone… », Boutique ; Campagnes ; Supports) : les garder ou les retirer.
