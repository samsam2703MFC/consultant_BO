# 18 · Réclamation produit : dire le maximum avant l'envoi (part 6, D7)

**Fait le 04/12/2026 : « au plus N » sous « Combien »** (`panel/src/reclamations_magasin.php:255-280` ;
`shared/public/api/index.php:758` ; `panel/public/dashboard/dashboard.js:11029, 11037-11057, 11136`, la sortie de
`rcFormulaire` et `rcMajEnvoi` ; `dashboard.css`, `.rc-max`). Captures : `code.png`, `code-depasse.png`.

**Question** : le formulaire n'affiche pas le maximum réclamable. Le serveur refuse au-delà du livré (`rcLigneLivree`,
`:522`), mais seulement après l'envoi, photos comprises.

**Panel TF Buddy** (`views/order/complaint/from_order.twig:64`) : « (max. X l) » à côté de la quantité, `max=` sur le champ,
un contrôle à l'envoi.
**Options** :
- une lecture de la livraison, une fois le produit et la livraison choisis ;
- le plafond ajouté aux références, ce qui demanderait de lire toutes les livraisons à l'ouverture.
**Recommandation : la lecture**, une seule, au moment où elle sert.
**Code** :
- Une route `GET /fournisseurs/reclamation/plafond?shop&livraison&matiere`, en lecture seule. C'est la même lecture que le
  refus (`rcLigneLivree`) ; elle rend `{plafond, unite, colis, taille, livre}` ou une erreur.
- `rcPlafond` la lit une fois par livraison et par produit (`lireAux`).
- `rcMaxTexte` affiche, en gris, « au plus 24 l, le livré (2 colis de 12 l) ». Au-delà, en bordeaux : « Au plus 24 l : la
  quantité livrée… ». Le texte suit la quantité tapée, sans redessiner l'écran.
- Au-delà, le bouton s'éteint (« Au plus 24 l », `rcManque`).
- Le banc a la route (`banc.php`).
- Tests : `tests_reclamation_refs.php:162-178` (plafond, rien de livré, autre magasin, matière absente, paramètres ; 27 ok).
**Incertain** : la forme réelle de `/deliveries/{id}?include=products` n'a été vue que par les tests et le banc.
