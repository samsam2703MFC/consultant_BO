# Promotions — plateaux de fromage, pain offert

Demande de Sam (21-22/12/2026) : « 1 plateau fromage - 1 pain tradition ou 1 baguette gratuite, ensuite de 2 à 20
chaque 2 personnes c'est un pain tradition ou une baguette gratuite. Les impairs on arrondit les pains vers le haut, et
on exclut le noten sesam brood. »

## Les deux promotions (`plateau-fromage-pain.json`)

Le plateau de fromage se vend à la personne (une pièce = une personne). Une seule promotion « achetez 2, recevez 1 »
répétable compte les paires entières (5 personnes → 2 pains) : il en faut deux.

| | Achetés | Offert | Répétable | Au plus | Priorité |
|---|---|---|---|---|---|
| A · 1 pain offert pour 2 personnes | 2 plateaux | 1 pain | oui | 10 fois (20 personnes) | 20 |
| B · pain offert pour la personne en plus | 1 plateau | 1 pain | non | 1 fois | 10 |

Attendu : 1 → 1 pain, 2 → 1, 3 → 2, 4 → 2, 5 → 3, 19 → 10, 20 → 10.

- **Plateaux** : Plateau de fromage (2200001), Plateau de fromage & salaisons (2200004).
- **Pains offerts** : Baguette Tradition (1300003) et les « Pain Tradition » 4 Céréales (1210005), Noisettes (1210003),
  Noix et Raisins (1210011), Oignons et Lardons (1210004).
- **Jamais** : Pain au Noix & Sésame (1210001). Ni la ciabatta, les focaccias, le pain aux olives, le pain pauvre en
  gluten (catégorie « Pain Tradition » aussi) : la liste est donnée produit par produit.
- `selection_strategy` : CHEAPEST, seule valeur de l'API : avec plusieurs pains de la liste au panier, le moins cher est
  offert.

## À vérifier au premier essai

L'arrondi suppose que TF Buddy applique A avant B et que B ne voit que le plateau laissé par A. S'il juge chaque
promotion sur tout le panier, un nombre pair reçoit un pain de trop (4 personnes → 3 pains). Rien ne le dit dans le
contrat de l'API : d'abord sur Corbais seul (champ « magasin » = 2, valeur par défaut de l'action), paniers de 1 à 5
plateaux en caisse et au webshop. Si le compte est faux : remettre B en INACTIVE (plan, puis ECRIRE avec REMPLACER).

Aussi :
- au-delà de 20 personnes, A s'arrête à 10 pains ; B peut en ajouter 1 si le nombre est impair ;
- la version de production de l'API n'a pas de champ pour limiter au webshop : les promotions valent aussi en caisse ;
- au webshop, choisir le pain offert dans la fiche du plateau désactive la case « femme enceinte » de l'autre session
  (`pregnancyEnabled` exige `!selectedPromotion`).

## Envoi

Actions › « Promotions — créer une promotion dans TF Buddy » (`.github/workflows/creer-promotion.yml`), après la mise
en ligne du script :
1. `essai`, plan `plateau-fromage-pain`, magasin `2` : lit les produits, dit ce qui serait créé ;
2. `ECRIRE`, magasin `2` : crée les deux promotions pour Corbais, relues ;
3. les paniers d'essai ; puis `ECRIRE`, magasin vide, `REMPLACER` : les deux promotions passent à tous les magasins.

Tests : `php consultant/bin/tests_creer_promotion.php`.
