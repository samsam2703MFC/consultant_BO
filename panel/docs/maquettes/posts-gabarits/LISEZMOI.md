# Les posts prêts : six mises en page (maquette, 10/12/2026)

Sam, devant les posts prêts mis en ligne le même jour (`posts-variations`, « Code A as drawn ») : « c'est pas mal, le
style est correct ; par contre, de cette qualité-là, je devrais avoir 5-6 sortes de templates et de vues (fais un
screenshot mock-up) ». **Rien n'est codé.**

## Ce que montre la maquette

| Fichier | Ce que c'est |
|---|---|
| `avant-posts-prets.png` | Aujourd'hui : une seule mise en page, quatre fonds (capture du code en ligne, `posts-variations/code-2-prets.png`) |
| `apres-0-six-mises-en-page.png` | Les six mises en page sur les quatre fonds, rendues par le moteur du Marketing |
| `apres-1-posts-prets.png` | Les posts prêts : sous chaque post, « Mise en page » (six schémas) puis « Fond » (quatre vignettes), d'un clic |
| `apres-2-produits-et-mises-en-page.png` | L'étape des produits : les mises en page à utiliser, toutes cochées ; chaque variation en prend une autre |

Les six :

1. **Vitrine** : le dessin d'aujourd'hui (centré, cadre, le produit au milieu, le prix en pastille).
2. **Plein cadre** : le produit en très grand, le titre en bas à gauche, le logo en haut à gauche. Pour une belle photo.
3. **Le prix** : le prix en géant (l'ancien barré au-dessus), le produit qui déborde en bas à droite. Pour une promotion.
4. **Deux tons** : deux couleurs de la marque, le produit à cheval sur la ligne, le prix en bas.
5. **La gamme** : trois produits de la gamme sur un seul post, comme une carte (nom, prix).
6. **L'arche** : le produit dans une vitrine en arche, le titre dessous.

Les visuels sont rendus par le vrai moteur du Marketing (`visuel_affiche.php` : polices, détourage, pastille, bandeau,
pied, rendu rsvg), sur de **vraies photos du webshop de Halle** (`img/*.png`, lues le 10/12/2026 par des GET sur TF
Buddy, prix du webshop). La n° 1 est le vrai `socVaPost`. Les cinq autres sont des propositions, écrites dans le banc seulement :

    php panel/docs/maquettes/posts-gabarits/banc/rendre.php marketing/app/api/social <sortie> [--vignettes]
    node panel/docs/maquettes/posts-gabarits/capturer.cjs

Vu au rendu, à corriger au moment du code : sur un fond foncé, le détourage laisse un liseré clair autour des photos à fond gris
(croissant sur Ruby, cougnou sur Noir) ; la galette garde son papier blanc. Le code ajoutera un nettoyage du bord.

## Ce qui ne change pas

Mêmes règles qu'aujourd'hui :

- Aucun modèle d'IA dans le dessin : gratuit, et le même rendu pour les mêmes données.
- Les textes viennent des modèles du réseau.
- Le prix, la remise et les dates viennent du serveur.
- Rien du navigateur n'entre dans un post.
- Le calendrier, le tiroir (post ou dark post) et « Programmer » restent comme en ligne.

## Questions

1. **Les six** : on les garde toutes les six ? Lesquelles retirer, ou en faut-il une autre ? Par exemple une
   **typographique**, sans photo, pour une annonce : « Fermé le 25 », « Nouveaux horaires ».
2. **Où se choisit la mise en page** : comme dessiné, à la fois sur chaque post (un clic) et à l'étape des produits
   (celles à utiliser, toutes cochées par défaut) ? « Plus de variations » change alors à la fois la mise en page et le fond.
3. **La gamme** : un post pour trois produits cochés demande un modèle du réseau de plus, « La gamme ». Son texte serait
   écrit par le réseau, comme les autres modèles. D'accord ?
4. **« Créer un post »** de Réseaux sociaux : on lui donne aussi les six mises en page, ou seulement aux posts prêts du
   community manager ?
