# Webshop — plateaux fromages : femme enceinte, allergies, remarque et produits liés (maquette, 21/12/2026)

**Statut : maquette à valider.** Rien n'est codé.

Demande de Sam du 21/12/2026 : « rajouter check box allergie (avec les allergènes standard) multi choice » dans la fiche
produit du webshop, « sur certains produits on doit pouvoir mettre une remarque », puis « rajouter un check box femme
enceinte », « intégrer » la case déjà codée par une autre session (ThaiZu/TFB-WebShop, branche
`claude/trusting-ritchie-b5vdmm`, commit 8dedb3b, pas encore fusionnée), « refaire les visuels » « sur les plateaux
fromages » et « rajouter aussi les produits liés ».

## Captures (Plateau de fromage, webshop de Corbais : seul magasin où il est en vente en ligne)

- `avant-bureau.png` : la fiche en ligne, 1280 px.
- `apres-bureau.png` : la nouvelle description (fromages, 250 g par personne, plan `consultant/docs/fiches-portions/`),
  la case **Pour une femme enceinte** (texte et style repris tels quels du commit 8dedb3b), puis **Allergies**
  (14 allergènes du règlement UE 1169/2011, plusieurs choix, facultatif) et **Remarque** (texte libre, facultatif).
- `apres-bureau-bas.png` : le bas de la fiche, **Avec ce plateau** (produits liés) : Baguette Tradition, Pain Tradition
  Noix et Raisins, Pain au Noix & Sésame, Salaisons, pomme de terre & condiments, avec leur prix de Corbais et un « + ».
- `avant-apres-telephone.png` : avant, après (haut), après (bas), sur iPhone 14.
- `rendu.js` : le script Playwright qui pose ces blocs sur la page en ligne (rien n'est écrit sur le webshop).

## Ce qui existe déjà (lu le 21/12/2026)

- Le webshop (dépôt ThaiZu/TFB-WebShop) a la liste des 14 allergènes (`webshop-allergens.jsx`, traduits par `ws_i18n`,
  clés `allergen.<id>`) et un champ « remarque » par ligne du panier, coupé : `lineNotesEnabled = false` dans
  `webshop-full-bundle.jsx` (« No backend configuration for line notes yet »).
- La commande du webshop vers TF Buddy (`POST /api/v1/webshop/orders`) accepte déjà `basket[].note` (texte), et la fiche de
  commande du panel TF Buddy l'affiche (`views/franchise/order-details.twig`, « od_line_note »).
- Les « personnalisations » de produit de TF Buddy (`/admin/products/{id}/personalization`) ne conviennent pas : leurs
  groupes sont liés à la recette (ajouter / retirer une matière) avec des libellés fixes (EXTRAS, BREAD, SAUCES…).

- La case « femme enceinte » de 8dedb3b vaut pour 2200001 Plateau de fromage, 2200003 Plateau Raclette - Classique et
  2200004 Plateau de fromage & salaisons (liste dans `webshop-pregnancy-option.js`) et part dans la note de la commande
  (« Version femme enceinte : … »).
- Le panier a déjà un bloc de suggestions (`CrossSell`, « xsell »), éteint : `crossSellEndpoint = null` dans `api-config.js`.

## Proposition

Les cases cochées et la remarque partent ensemble dans la `note` de la ligne, par exemple
« Allergies : fruits à coque. Remarque : pour 6 personnes, sans noix sur le plateau. » (255 caractères au plus), et la
boutique la lit sur la commande dans le panel. Le bloc ne s'affiche que sur les produits choisis (liste à donner).
Le code se fait dans ThaiZu/TFB-WebShop (pas dans ce dépôt).

Produits liés : une liste par produit tenue dans le webshop (comme la liste des plateaux de 8dedb3b), le « + » ajoute
le produit au panier sans fermer la fiche.

À noter : la photo du plateau en ligne montre d'autres fromages (manchego, brie, chèvre, bleu) que ceux de la description.
