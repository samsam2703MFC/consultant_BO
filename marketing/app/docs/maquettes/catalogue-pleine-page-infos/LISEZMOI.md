# Catalogue · pleine page pour toute la catégorie et informations produit (maquette validée : « Garder les trois »)

Demande de Sam, 16/12/2026, sur la capture de l'étape 3 « Bûches » de l'assistant du catalogue :
« rajouter tous les produits de la catégorie (1 / page) et rajouter avec un toggle les informations produits
(oui ou non) et si oui 2 - 3 templates ».

- `avant-capture.png` : l'écran d'aujourd'hui (la capture de Sam).
- `avant-apres.html` → `avant-apres.png` : la proposition.

Proposé :

1. **« Un produit seul sur une page »** : le menu gagne « Tous les produits de la catégorie · 1 par page ». Chaque
   produit montré a sa page, avec sa promotion quand il en a une ; « Et les autres ? » disparaît.
2. **« Informations produit » Oui / Non** (Non = la page d'aujourd'hui). Avec Oui, trois gabarits :
   - **A · Sous la photo** : nom, description, puis trois repères en ligne (poids et portions, allergènes, conservation) et le prix ;
   - **B · Deux colonnes** : à gauche le nom et la description, à droite le prix et les repères ;
   - **C · Fiche** : une carte blanche posée sur le bas de la photo, nom et prix sur une ligne, description, petit tableau.

Données : la fiche TF Buddy, rien à saisir et rien d'inventé — description `information_1` (FR) / `information_2` (NL),
poids `single_weight`, allergènes `grouped_allergens`, conservation `storage_temperature` (pas encore lue par le
Marketing : à ajouter à la lecture du webshop), portions lues dans le nom. Une donnée absente n'est pas imprimée.

Rendu : `PHOTOS=<dossier des .webp> node rendu.cjs avant-apres.html avant-apres.png 2` (Playwright ; les photos du
webshop, `<id produit>.webp`, sont servies depuis le dossier local).

## Code (16/12/2026, Sam : « Garder les trois »)

- **API du Marketing** : une pleine page porte `info` (`A`, `B`, `C` ou rien ; `CatalogueService::INFO_TEMPLATES`) ;
  refusée hors d'une pleine page ou hors de ces trois valeurs (422, `pages[i].info`). La lecture du webshop rend
  `storageCelsius` (`storage_temperature`, arrondi au degré). « Tous les produits » n'est pas un champ : ce sont
  plusieurs pleines pages de la catégorie, chacune avec son produit (le serveur savait déjà les réserver).
- **Pages** (`CataloguePages.tsx`, `InfoPage`, `.cat-info*` de `catalogue-pages.css`) : la description longue, sinon
  la courte ; les portions = le dernier segment du nom s'il dit des personnes, des parts ou des pièces ; les
  allergènes en toutes lettres ; la conservation dite d'après la température (frais jusqu'à 8 °C, congélateur à
  −10 °C et moins, sinon ambiante). Une donnée absente ne s'imprime pas. FR et NL.
- **Assistant et éditeur du Marketing** (`CatalogueWizard.tsx`, `CatalogueView.tsx`) : « Tous les produits de la
  catégorie · 1 par page » dans le menu de la pleine page, puis « Informations produit » Non / Oui et les trois gabarits.
- **Dashboard franchisé** (`panel/public/dashboard/catalogue.js` + `.css`) : les mêmes choix à l'étape 3 (`mepPleine`,
  `mepInfo`) et le même dessin des pages (`pageInfos`, recopie de `InfoPage`) ; les filets en `--i12` / `--i18`
  (pas de `color-mix`, garde-fou `tests_couleurs_feuilles.php`).
- Captures : `code-dashboard-etape3.png` (les trois bûches, « Tous », gabarit B), `code-dashboard-pages.png` (Non, A, B, C).
- Tests : `api/tests/smoke.php` (champ `info`, refus, `storageCelsius`), en CI ; `php panel/bin/tests_catalogues_magasin.php`.
