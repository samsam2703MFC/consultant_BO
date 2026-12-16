# Catalogue · pleine page pour toute la catégorie et informations produit (maquette, à valider)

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
