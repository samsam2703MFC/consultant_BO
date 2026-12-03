# Le rail et ses onglets pour reprendre TF Buddy (étape 1)

**Statut : maquette, à valider (03/12/2026).** Rien n'est codé.

Demande du 03/12/2026, après l'inventaire des écrans du panel TF Buddy qui manquent au dashboard magasin : « fais module
par module : 1. réorganise le rail et les onglets ; ensuite, module par module, une capture et une maquette, on valide, et
ainsi de suite jusqu'au transfert complet ».

Le panel TF Buddy (dépôt ThaiZu/tfb-panel, `views/page_components/navigation_items.twig`) a 64 écrans dans son menu. Le
dashboard en couvre 18. Il en a 11 en partie seulement. Il lui en manque 35, et quelques fonctions hors menu. La proposition
donne une place à chacun : une **entrée** du rail quand c'est un module (Caisse, Factures, Matières…), un **onglet** quand
cela complète une page qui existe (Produits › Tarifs, Trésorerie › Redevances…), un réglage de la **roue** quand c'est un
réglage (Appareils, Imprimante d'étiquettes…).

Ce qui en résulte :
- Le rail passe de **26 à 36 entrées**, dont 10 nouvelles.
- **Achats** est un groupe nouveau.
- « Se former » devient **Se former et aide**.
- Ce qui est nouveau est écrit en bordeaux, sans pastille.

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | avant / après (A), côte à côte |
| `1-avant.png` | aujourd'hui : 26 entrées, Livraison comprise (03/12/2026) |
| `2-apres-A-rail.png` | variante A : le rail à plat, 36 entrées ; Rechercher et Notifications à droite du titre |
| `3-apres-B-replie.png` | variante B : les mêmes groupes, repliables ; ouverts : La journée et le groupe de la page regardée |
| `4-plan.png` | le plan : chaque entrée, ses onglets, ce qu'elle reprend du panel TF Buddy, ce qui y est déjà |

Les captures sont le vrai dashboard : le site assemblé, servi en local, avec les lectures relayées vers la production et
aucune écriture. Magasin 3, l'Opérationnel. Le rail proposé est dessiné par-dessus (`maquette.js`, `maquette.css`).
Pour refaire les captures : `capturer.cjs`.

## Le plan, groupe par groupe

En gras : ce qui est nouveau.

| Groupe | Entrée | Onglets | Repris de TF Buddy |
|---|---|---|---|
| La journée | Commandes | Liste · Tournées · **Préparation** ; + **Nouvelle commande** | Commandes clients : créer, modifier, préparer, fiches de production (PDF) |
| | **Production** | Plan du jour · Suivi et recuissons · **Modèle de la semaine** · **Retours** · Paramètres | Production (la page `/production` du cockpit entre dans le rail) |
| | Tâches | + **rappel des tâches en retard** | le rappel du panel |
| | Mon équipe | Responsabilités · Planning · Primes · Options ; + **Nouvelle personne** | Employés : créer, activer, désactiver |
| Livraison | Tournées, Sites, Bureaux, Clients des bureaux | (fait le 03/12/2026) | Tournées de livraison |
| Les chiffres | **Rapports** | **Journalier · Mensuel · Période · Ventes et marge · Objectifs** | Rapports de vente (CSV, rapport Z), Objectifs de vente |
| | **Caisse** | **Tickets · Corrections · Contrôle** | Transactions, Corrections des ventes, Contrôle des ventes |
| | **Factures** | **À facturer · Émises · Paiements différés · Documents · Peppol** | Finances › Factures, Paiements différés |
| | Trésorerie | Plan · Fournisseurs · Paiements · Budget & étude · Frais · **Redevances** · Mode d'emploi | Redevances de franchise |
| Vendre | Produits | Développement · **Tarifs · En caisse · Périodes · Stock · Pertes** | Tarifs, Vue des ventes, Périodes de disponibilité, Stock des produits, Pertes |
| **Achats** | **Matières** | **Matières · Tarifs · Fournisseurs** | Matières premières, leurs tarifs, les fournisseurs |
| | **Commandes fournisseurs** | **En cours · Nouvelle · Reçues · Demandes d'achat** | Commandes de matières premières |
| | **Stock et inventaires** | **Stock · Inventaire · Historique** | Stock des matières, Inventaires (manuel, scanner, historique) |
| | **Réclamations** | Produits · **Hors produit** | Réclamations matières (le bouton « ✎ Réclamation » de l'Opérationnel devient une entrée) |
| Marketing | Mon marketing | Mon marketing · **Campagnes locales** | Campagnes (celles que le magasin crée) |
| | Mon catalogue | Mon catalogue · **Supports marketing** | Supports marketing |
| | **Boutique en ligne** | **Réglages · Paiements** | Paramètres de la boutique en ligne, Paiements en ligne |
| Se former et aide | **Assistance** | **Mes demandes · Demandes au réseau · Consultants · Réunions** | Assistance, Demandes (post, nouveau produit, développement) |
| Roue (Paramètres) | Magasin | **Appareils · Imprimante d'étiquettes · Paramètres de vente** | ces trois écrans |
| | Messages de TF Buddy | **Facture · Offre · Commande de matières · Relances** | Modèles de messages |
| | Compte | **Mon profil · Abonnement** | Mon profil (PIN), Abonnement |
| Barre du haut | | **Rechercher · Notifications** | la recherche globale, l'historique des notifications |

Les autres entrées ne changent pas : Opérationnel, Plan d'action, Temps morts, Semaine, Mois, Année, Analyse, Promotions,
Clients, Offres, Concurrence, Réseaux sociaux, Fidélité, Bon de commande, Formations et suivi.

## L'ordre proposé du transfert (une maquette, une validation, puis le code, à chaque fois)

1. Achats : Matières, Commandes fournisseurs, Stock et inventaires, Réclamations.
2. Caisse : Tickets, Corrections, Contrôle.
3. Factures : À facturer, Émises, Paiements différés, Documents, Peppol.
4. Produits : Tarifs, En caisse, Périodes, Stock, Pertes.
5. Production : le rail, Modèle de la semaine, Retours.
6. Commandes : Préparation, Nouvelle commande.
7. Rapports, avec les Objectifs.
8. Mon équipe (Nouvelle personne) et Tâches (le rappel).
9. Boutique en ligne.
10. Marketing : Campagnes locales, Supports marketing.
11. Assistance.
12. Trésorerie › Redevances.
13. La roue : Appareils, Imprimante d'étiquettes, Paramètres de vente, Modèles, Mon profil, Abonnement.
14. La barre du haut : Rechercher, Notifications.

## À trancher

1. **Le rail** : A, à plat (36 entrées, il défile au bureau), ou B, avec des groupes repliables ?
2. **Le plan** : une entrée à déplacer, à renommer, ou à ne pas reprendre ? Par exemple Abonnement, ou le paiement des
   redevances par carte.
3. **Ce qui se code tout de suite** : la réorganisation de ce qui existe déjà. Production entre dans le rail, Réclamations
   passe dans Achats, et le groupe devient « Se former et aide ». Les autres entrées arrivent avec leur module, sans page
   vide entre-temps. D'accord ?
4. **L'ordre** des modules ci-dessus.

Toutes les données passent par l'API de TF Buddy, jamais par la base (voir le `CLAUDE.md` de `panel/`). Les routes
`/panel/shops/{s}/…` ne répondent qu'au compte du magasin : les maquettes des modules seront faites sur le banc (TF Buddy
simulé), comme Livraison.
