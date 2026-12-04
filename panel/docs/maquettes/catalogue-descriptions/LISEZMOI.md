# La description du webshop au catalogue et au bon de commande — maquette

**Statut : proposée le 04/12/2026, à valider.** Le code est écrit sur la branche `claude/affectionate-bohr-bll6k5` du
dépôt `marketing` (Marketing v1.30), ni fusionné ni en ligne.

Demande du 04/12/2026 (Sam) : « réadapter le fichier catalogue avec les nouvelles infos, et les bons de commande, sur les
champs information_1 et information_2 » — les fiches du webshop qu'une autre session écrit le même jour dans TF Buddy
(`consultant/docs/fiches-noel/plan_fiches.json` : `information_1` = description française, `information_2` = la même en
néerlandais).

| | |
|---|---|
| `grille-avant-apres.png` | page Cougnous, grille 2 × 3 (A5) : la description sous le nom, quatre lignes au plus ; la photo rétrécit d'autant, jamais le prix |
| `vedette-avant-apres.png` | page Bûches, 1 + 4 : la grande vignette prend la description entière, les petites quatre lignes |
| `pleine-page-avant-apres.png` | « 1 image » : la description sous le nom, en plus grand |
| `bon-avant-apres.png` | le bon A4 : la description en petit, gris, sous le nom ; la ligne grandit d'autant et la répartition sur les feuilles en tient compte (ici tout tient sur une feuille) |
| `nl-apres.png` | la version néerlandaise : `information_2`, jamais le français à sa place |

Rendues par la **vraie** page d'impression du Marketing (`catalogue/index.html`), construite deux fois (avant = `main`,
après = la branche), avec les mêmes réponses : les produits de Gosselies lus dans TF Buddy le 04/12/2026 (noms, photos,
prix, poids, allergènes) et les textes de `plan_fiches.json`, mis en forme par le vrai code PHP
(`WebshopCatalogueRepository::products`, `CatalogueOrderFormService::compose`). Refaire : `outils/composer.php` puis
`outils/capturer.js` (chemins de la session du 04/12 à adapter).

## Ce qui change

- **Lecture** : `information_1` et `information_2` se lisent avec le produit (même appel à TF Buddy qu'aujourd'hui), en
  texte simple (balises retirées, espaces resserrés). Vide : rien.
- **Catalogue** : sous le nom dans les vignettes (grille, mosaïque, 1 + 4, 2 images) et en pleine page. **Pas dans la
  liste** (douze lignes par page A5 : pas la place). Un catalogue où une partie seulement des produits a une description
  le signale dans les points à voir (« Des produits sans description (TF Buddy) »), avec le champ à remplir.
- **Bon de commande** : sous le nom, en petit. Le bon de la boutique (hors catalogue) aussi.
- **Mon catalogue du dashboard** : rien à changer au cockpit, il affiche ce que le Marketing compose.

## À savoir

- Tant que les textes ne sont pas dans TF Buddy, rien ne change à l'impression (au 04/12/2026 à 16 h, `information_1` et
  `information_2` étaient vides pour tous les produits de Gosselies).
- Vu en préparant la maquette, dans TF Buddy : des poids d'une pièce à 1 g (Cougnou Sucre & Canelle, Réveillon Chocolat &
  Praliné) qui s'impriment tels quels ; le nom néerlandais de la bûche 4100011 dit « Cheesecake & Frambozen » quand le
  français et sa description disent fruits des bois et passion.
