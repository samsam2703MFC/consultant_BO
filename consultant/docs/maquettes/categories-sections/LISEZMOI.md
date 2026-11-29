# Catégories et sections : le formulaire de travail vers TF Buddy (maquette, 29/11/2026)

Demande de Sam : « phase 2 : fais un formulaire de travail avec les API vers TF Buddy » — pour rattacher chaque catégorie
de produits à sa section (sa zone de production), avant le planning par section de Mon équipe (« les produits sont reliés
par catégorie et les catégories par secteur »). Validé le 29/11/2026 (« oui ») et codé : `consultant/src/categories_sections.php`.

| Fichier | Ce que c'est |
|---|---|
| `ecran.png` | **l'écran livré** (site assemblé, l'API remplacée par la réponse calculée sur les mêmes données) après un envoi : une catégorie écrite, une refusée (403) et « Réessayer avec le compte administrateur » |
| `apres.png` | Produits › Catégories et sections (cockpit du siège, nouvelle page : pas d'« avant ») : la part des ventes rattachées à une section, les catégories sans zone triées par CA, la zone à choisir, « Enregistrer dans TF Buddy » |

**Données réelles, lues en lecture seule le 29/11/2026** : `/product-categories` (81 catégories, 50 sans zone) et
`/shops/{2,3,4,5}/statistics/sales/product-category-groups` du 05/10 au 29/11/2026 (628 804 € TTC). 24 catégories qui
vendent n'ont pas de zone : 26,5 % du CA. Les trois choix montrés (Plateau Sandwich, Tartes, Entremets 4/6) sont des
exemples, rien n'est écrit.

**Ce que la lecture a montré** : deux noms en double (Cake, Tartes : passer par l'identifiant) ; des zones déjà posées
discutables (le groupe Pâtisserie rangé en Production Boulangerie, Boissons en Production Traiteur) : le groupe n'est
qu'un indice ; la zone « Administartif » est écrite ainsi dans TF Buddy. L'écriture : `PATCH /product-categories/{id}`
(`id_production_area`), sans corps décrit au swagger : chaque catégorie relue après écriture.

**Comment elle est faite.** La coquille du cockpit de `consultant/docs/maquettes/parametrage-produits/a.html`, le contenu
remplacé, servie par le site assemblé ; capture Playwright.
