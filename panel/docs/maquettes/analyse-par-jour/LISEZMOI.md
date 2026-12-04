# Vendre › Analyse : le jour, tous les produits, l'export PDF — maquette (04/12/2026)

Demandes de Sam, le 04/12/2026 :

1. « est-il possible d'avoir l'historique par jour et non par période avec détail vente produits (dashboard shop) » ;
2. sur `…/dashboard/?shop=3&vue=analyse&per=plage&du=2026-09-07&au=2026-12-04` : « je dois voir une vue complète des
   produits par catégories, CA et marge, food cost, … avec export en PDF ».

**Statut : maquette, à valider. Rien n'est codé.**

Les captures sont faites sur le vrai écran (site assemblé, servi en local) avec la fausse API des vidéos
(`panel/tools/videos/mocks`) : **données fictives** du « Magasin démo », horloge au jeudi 19/11/2026. Les vraies données
de Gosselies n'ont pas été lues pour cette maquette. Refaire : `node panel/docs/maquettes/analyse-par-jour/capturer.cjs`
(l'en-tête du script dit comment servir le site).

## Avant

| Capture | Ce qu'on voit |
|---|---|
| `avant-1-13-semaines.png` | l'entrée de l'Analyse : les familles, le chiffre semaine par semaine, quatre classements de 8 produits |
| `avant-2-semaine.png` | une semaine : la courbe jour par jour du total, mais aucun produit jour par jour |
| `avant-3-un-jour-par-du-au.png` | un jour ne se choisit que par « Du … au » (du 17 au 17) : comparé à la veille, une courbe d'un seul point |
| `avant-4-du-7-sept.png` | la période de la demande 2 : pas de liste complète des produits, pas de coût matière ni de food cost, pas de PDF |

## Après (planches côte à côte : `0-planche-A.png`, `0-planche-C.png`, `0-planche-B.png`)

**A · « Jour »** (`apres-A-jour.png`) : « Jour » en tête du choix de la période, ‹ › d'un jour à l'autre, comparé au même
jour de la semaine d'avant (mardi 17 face au mardi 10, pas à la veille). Le résumé du jour (CA, pièces, panier moyen,
marge brute et food cost) ; la frise des 14 derniers jours (un clic ouvre le jour, le jour regardé en Ruby, aujourd'hui
hachuré) ; puis la table complète de C pour ce jour.

**C · « Tous les produits »** (`apres-C-tous-les-produits.png`) : un interrupteur **L'essentiel · Tous les produits**
devant la recherche, pour toute période (Jour, Semaine, Mois, Trimestre, Année, 13 semaines, Du … au). La table :
famille › catégorie › produit, chacun avec son total — pièces, CA TTC, CA HT, prix moyen, coût matière, food cost,
marge brute, part du CA, évolution face à la période d'avant. Sobre : pas de badge, la couleur du texte dit l'état (food
cost vert à 40 % et moins, or de 40 à 60 %, rouge au-delà ; « coût manquant » en gris quand la recette n'a pas de coût :
le produit sort du food cost et de la marge). « Tout replier » ne garde que familles et catégories.

**D · « Exporter en PDF »** (`apres-D-export.pdf`, pages `apres-D-export-page-*.png`) : la même table au gabarit A4 des
documents (paysage, version A, `doc_magasin.php`) : les six chiffres clés, « Par famille », puis « Par catégorie et
produit », la note de méthode, « Page n / N ». Composée ici par `pdf.php` avec les fonctions réelles des documents.

**B · option : « Jour par jour » dans une semaine** (`apres-B-semaine-jour-par-jour.png`) : dans Semaine (et toute
période de 31 jours au plus), un produit par ligne, un jour par colonne, en pièces ou en chiffre ; le meilleur jour de
chaque produit en Ruby ; un clic sur un jour l'ouvre (A).

## Ce que le code ferait

- **Aucune nouvelle lecture de TF Buddy** : `GET /dashboard/analyse/periode` rend déjà chaque produit avec sa famille, sa
  catégorie, son prix et le coût de sa recette, jour par jour jusqu'à 31 jours (`daDecoupe`), lus par l'API de TF Buddy
  (`product-category-groups`, `products/available`), sans SQL sur ses tables. Le jour : `du = au` et `prec` = J − 7. La
  frise : la même route sur 14 jours (les jours clos sont gardés, `apTranches2`).
- `analyse.js` : le type « Jour », l'interrupteur, la vue « Tous les produits », la frise ; (B) le tableau jour par jour.
- Une route nouvelle : `GET /dashboard/analyse/document?shop=&du=&au=[&prec=]` (PDF composé, `format=html` pour l'aperçu),
  ouverte dans l'aperçu commun (`DashDoc.ouvrir`).
- Un test à écrire (`panel/bin/tests_analyse_produits.php`) : les calculs (food cost, coût manquant, totaux par catégorie) et le PDF.

## À valider

1. **A** : un jour comparé au même jour de la semaine d'avant (plutôt qu'à la veille) — d'accord ?
2. **C** : les colonnes ; les seuils du food cost (40 % / 60 %, l'échelle de la marge de l'écran), ou la cible du réseau ?
3. **D** : le PDF en A4 paysage, par famille puis par catégorie et produit — d'accord ? Un CSV en plus ?
4. **B** : à faire aussi, ou non ?
