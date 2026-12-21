# Webshop — allergies et remarque dans la fiche produit (maquette, 21/12/2026)

**Statut : maquette à valider.** Rien n'est codé.

Demande de Sam du 21/12/2026 : « rajouter check box allergie (avec les allergènes standard) multi choice » dans la fiche
produit du webshop, et « sur certains produits on doit pouvoir mettre une remarque ».

## Captures

- `avant-bureau.png` : la fiche en ligne (webshop.atelierby.be, Halle, tarte Pommes Amandes), 1280 px.
- `apres-bureau.png` : la même fiche avec, sous « Portion », **Allergies** (les 14 allergènes du règlement UE 1169/2011,
  plusieurs choix, facultatif) et **Remarque** (texte libre, facultatif). La description porte « pour 8 à 10 personnes »
  (plan `consultant/docs/fiches-portions/`).
- `avant-apres-telephone.png` : avant / après sur iPhone 14.
- `rendu.js` : le script Playwright qui pose le bloc sur la page en ligne (rien n'est écrit sur le webshop).

## Ce qui existe déjà (lu le 21/12/2026)

- Le webshop (dépôt ThaiZu/TFB-WebShop) a la liste des 14 allergènes (`webshop-allergens.jsx`, traduits par `ws_i18n`,
  clés `allergen.<id>`) et un champ « remarque » par ligne du panier, coupé : `lineNotesEnabled = false` dans
  `webshop-full-bundle.jsx` (« No backend configuration for line notes yet »).
- La commande du webshop vers TF Buddy (`POST /api/v1/webshop/orders`) accepte déjà `basket[].note` (texte), et la fiche de
  commande du panel TF Buddy l'affiche (`views/franchise/order-details.twig`, « od_line_note »).
- Les « personnalisations » de produit de TF Buddy (`/admin/products/{id}/personalization`) ne conviennent pas : leurs
  groupes sont liés à la recette (ajouter / retirer une matière) avec des libellés fixes (EXTRAS, BREAD, SAUCES…).

## Proposition

Les cases cochées et la remarque partent ensemble dans la `note` de la ligne, par exemple
« Allergies : lait, fruits à coque. Remarque : sans amandes sur le dessus, svp. » (255 caractères au plus), et la
boutique la lit sur la commande dans le panel. Le bloc ne s'affiche que sur les produits choisis (liste à donner).
Le code se fait dans ThaiZu/TFB-WebShop (pas dans ce dépôt).
