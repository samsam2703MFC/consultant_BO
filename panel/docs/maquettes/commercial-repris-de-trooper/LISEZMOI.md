# Ce que le tableau de bord reprend de l'agent Commercial de Trooper (maquette, 12/12/2026)

Sam : brancher l'agent Commercial de Trooper (Imprimés et catalogues, Devis, Bureaux) dans le tableau de bord et le
cockpit, puis « comparer et maquetter ». **Rien n'est codé** : l'« après » est la vraie page du magasin 4 (Halle), lue en
production en lecture seule, où un bloc est ajouté pour la maquette. Les blocs ajoutés portent des **données fictives**.
Captures : `node panel/docs/maquettes/commercial-repris-de-trooper/capturer.cjs` (le site assemblé servi en local, voir l'en-tête du script).

## La comparaison

Les trois fonctions existent déjà dans le tableau de bord, branchées sur TF Buddy et le Marketing. Le code de Trooper est
copié tel quel dans `trooper/commercial/`. Détail par fonction : `comparaison-catalogues.md`, `comparaison-devis.md`,
`comparaison-bureaux.md`.

| Trooper | Tableau de bord aujourd'hui | Verdict |
|---|---|---|
| Imprimés et catalogues | Mon catalogue, Bon de commande | Rien à reprendre : le moteur de Trooper est une copie du module Marketing que le tableau de bord utilise déjà |
| Devis | Vendre › Offres (TF Buddy) | À reprendre : le plafond de remise et les contrôles avant envoi |
| Bureaux | Livraison › Bureaux (questionnaire seul) | À reprendre : une liste unique des demandes, leads Meta compris |

## Avant / après

| Avant | Après |
|---|---|
| `avant-bureaux.png` : Livraison › Bureaux | `apres-bureaux.png` : « Vos demandes de bureaux » en tête |
| `avant-offre.png` : Vendre › Offres › Nouvelle offre | `apres-offre.png` : le plafond de remise et « Avant d'envoyer » |

### Vos demandes de bureaux (Livraison › Bureaux)

Aujourd'hui, le franchisé ne voit pas ses leads Meta dans le tableau de bord : il les suit dans l'ERP et par SMS. Le bloc
réunit les leads « Lunch au bureau » et les inscriptions du formulaire :

1. trois chiffres : à traiter (dont les demandes pas vues à temps, en orange), en cours, en ligne depuis 30 jours ;
2. une phrase de Troop quand une demande attend ;
3. trois groupes, chaque demande avec sa source, sa date, ses quatre étapes en traits (reçue, contactée, bureau créé, en
   ligne) et « Ouvrir ».

Les données existent déjà au cockpit (MétaDonnée, les demandes du questionnaire). Il manque une lecture limitée au
magasin de la session. Les seuils de retard restent ceux du cockpit (2 h, 24 h) ; le cockpit garde les relances SMS.

### Le plafond de remise et « Avant d'envoyer » (Vendre › Offres)

Aujourd'hui, la remise d'une ligne est libre (0 à 100 %) et le seul contrôle est « un client et un produit ». L'après :

1. sous la remise d'une ligne au-dessus du plafond du réseau : « plafond 15 % : accord du siège » ;
2. sous le total, « Avant d'envoyer » : client complet, chaque produit a son coût, remise dans le plafond (sinon
   « Demander l'accord du siège »), marge de l'offre face à l'objectif de 40 % du réseau ;
3. l'offre se crée dans TF Buddy comme aujourd'hui ; elle part au client une fois l'accord reçu.

Rien ne change dans l'offre de TF Buddy : le plafond et les contrôles vivent dans le cockpit.

## À décider

- La valeur du plafond (15 % dans la maquette) et s'il est le même pour tout le réseau.
- Qui donne l'accord (le siège, le consultant du magasin) et où il le voit (portail Commercial, SMS).
- Le prix pro pré-rempli pour un client B2B, repris de Trooper : à vérifier d'abord dans l'API produits de TF Buddy.
