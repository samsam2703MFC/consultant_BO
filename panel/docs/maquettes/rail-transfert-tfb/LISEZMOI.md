# Le rail et ses onglets pour reprendre TF Buddy (étape 1)

**Statut : validée le 03/12/2026** (« B, reprendre, 3 ok 4 ok ») : le rail B, tout le plan (Abonnement et le paiement des
redevances compris), la réorganisation codée tout de suite, l'ordre des modules. **L'étape 1 est codée** (03/12/2026) ;
les modules suivent, une maquette et une validation chacun.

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

## L'étape 1, codée (03/12/2026)

| Capture | Ce qu'elle montre |
|---|---|
| `code-1-ops.png` | le rail la première fois : La journée ouverte (Production après Commandes), les autres groupes fermés, leur nombre d'entrées |
| `code-2-production.png` | Production : les quatre pages de l'application `/production` en onglets (Paramètres · Plan de production · Clôture · Fours), l'application dans son cadre, sa barre des jours |
| `code-3-reclamations.png` | Achats › Réclamations au bureau : le formulaire du téléphone à gauche, la liste du magasin à droite ; le groupe Achats ouvert, car c'est la page regardée |
| `code-4-livraison-ouverte.png` | un groupe ouvert à la main (Livraison) reste ouvert ; Achats se referme quand on quitte Réclamations |

Pour refaire les captures : `capturer-code.cjs`.

Deux écarts avec la maquette :
- Les onglets de Production sont les **pages de l'application** `/production` (Paramètres, Plan de production, Clôture,
  Fours), et non ceux de l'ancienne vue du dashboard (Plan du jour, Suivi et recuissons, Paramètres) : c'est l'application
  que le rail ouvre. Modèle de la semaine et Retours sont venus avec le module 5 (03/12/2026, `../production-tfb/`). La vue Préparation de Commandes et « Nouvelle commande » sont venues avec le module 6
  (03/12/2026, `../preparation-tfb/`). Rapports (Jour · Mois · Période · Ventes et marge · Objectifs) est venu avec le
  module 7 (03/12/2026, `../rapports-tfb/`), entre Année et Caisse. « Nouvelle personne », désactiver et réactiver (Mon
  équipe) et le rappel des tâches en retard (Tâches, avec son nombre au rail) sont venus avec le module 8 (03/12/2026,
  `../personnel-tfb/`). Boutique en ligne (Réglages · Paiements · Demandes de livraison) est venue avec le module 9
  (03/12/2026, `../boutique-tfb/`), après Mon marketing ; les demandes de zone de livraison du panel y ont leur onglet. Campagnes locales (onglet
  de Mon marketing) et Supports marketing (onglet de Mon catalogue) sont venus avec le module 10 (03/12/2026,
  `../campagnes-tfb/`), sans entrée nouvelle au rail. Assistance (Mes demandes · Demandes au réseau · Consultants ·
  Réunions) est venue avec le module 11 (03/12/2026, `../assistance-tfb/`), dans Se former et aide. Redevances est
  venue avec le module 12 (03/12/2026, `../redevances-tfb/`), en onglet de la Trésorerie. Les réglages de la roue (Appareils · Imprimante d'étiquettes · Paramètres de vente ·
  Modèles · Mon profil · Abonnement) sont venus avec le module 13 (03/12/2026, `../reglages-tfb/`), une page ouverte
  depuis la roue. Rechercher et Notifications sont venus avec le module 14 (03/12/2026,
  `../barre-tfb/`), deux boutons de la barre du haut, sans entrée au rail.
- Un groupe fermé qui cache quelque chose à traiter (des commandes à préparer, des offres, un site sans tournée…) montre
  ce compte en bordeaux, à la place de son nombre d'entrées.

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

## Tranché le 03/12/2026 (« B, reprendre, 3 ok 4 ok »)

1. **Le rail** : B, les groupes repliables (A, à plat, 36 entrées, défilait au bureau).
2. **Le plan** : tout est repris, Abonnement et le paiement des redevances par carte compris.
3. **Ce qui se code tout de suite** : la réorganisation de ce qui existe déjà. Production entre dans le rail,
   Réclamations passe dans Achats, le groupe devient « Se former et aide ». Les autres entrées arrivent avec leur module,
   sans page vide entre-temps.
4. **L'ordre** des modules : celui ci-dessus.

Toutes les données passent par l'API de TF Buddy, jamais par la base (voir le `CLAUDE.md` de `panel/`). Les routes
`/panel/shops/{s}/…` ne répondent qu'au compte du magasin : les maquettes des modules seront faites sur le banc (TF Buddy
simulé), comme Livraison.
