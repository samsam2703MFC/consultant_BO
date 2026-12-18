# Retirer les phrases de résumé au-dessus des tableaux (18/12/2026)

Sam : « retirer dans l'ensemble du dashboard tous les [textes] de type : Décembre 2026 : 4 magasins comparés par TF Buddy.
1 mesure moins bien que la moyenne : articles par ticket. Le mois n'est pas fini : les chiffres sont ceux d'aujourd'hui,
pour tous. »

**Statut : codé** (18/12/2026, Sam : « Oui code-le », les trois recommandations ci-dessous).

Ce type de phrase est le `resume(…)` des écrans repris de TF Buddy : un paragraphe gris (`.cai-res`, `.ach-res` dans
Achats) qui redit en une phrase les chiffres du tableau juste dessous.

`planche.png` : sept écrans, avant à gauche, après à droite (banc, données FICTIVES ; l'« après » cache les phrases par
CSS, il montre ce que donnera le code). Captures : `avant-*.png`, `apres-*.png` ; `node capturer.cjs avant`,
`node capturer.cjs apres maquette`, puis `node planche.cjs`.

## Où elles sont (une quarantaine)

| Module | Fichier | Écrans |
|---|---|---|
| Rapports | `rapports.js` | Jour, Objectifs, Efficacité, Réseau |
| Caisse | `caisse.js` | Tickets, Corrections, Contrôle |
| Factures | `factures.js` | À facturer, Émises (et celles d'un client), Impayés, Documents |
| Produits | `produits.js` | Tarifs, En caisse, Périodes, Stock, Mouvements, Pertes |
| Production | `production-tfb.js` | Modèle de la semaine, Retours |
| Achats | `achats.js` | Matières, Tarifs, Commandes en cours, Reçues, Demandes d'achat, Stock |
| Commandes | `preparation.js` | Préparation |

## Tranché (18/12/2026)

1. **Les messages « Aucun… » restent** (« Aucun ticket le 18/12. », « Aucune facture en décembre 2026. ») : sans eux,
   l'écran serait blanc.
2. **Les explications collées à une phrase chiffrée partent avec elle** (Tarifs, Commandes fournisseurs, Stock,
   Contrôle…).
3. **Les notes fixes restent** : elles ne résument pas un tableau (« Valeur estimée du magasin… », Fournisseurs, Appels
   d'offres, Historique, Nouvelle commande, Boutique, Campagnes, Supports).

Gardé aussi, parce que ce n'est pas un résumé du tableau :
- **Production › Retours** : l'état du rapprochement (« Rapprochement du 18/12/2026 : validé le … par … »), sans les comptes ;
- **Commandes › Préparation** : l'heure limite des commandes du lendemain et « changer » ;
- **Achats › Tarifs** : le lien « tarif PDF » ;
- **Rapports › Efficacité** : « Pas de ventes en 2025 à comparer. », sous le tableau, quand la colonne de l'an dernier est masquée ;
- **Caisse › Corrections** : les lignes de filtre avec leur retour (« ‹ toutes les corrections… »).

Captures du code : `code-*.png` (`node capturer.cjs code` ; `ECRANS=8,9,10` pour ce qui reste).
