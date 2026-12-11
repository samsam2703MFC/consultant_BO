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

## Code (10/12/2026, Sam : « Coder les six »)

> L'arche est remplacée par L'étiquette le 11/12/2026 (maquette `posts-prix-promos`) : les captures `code-*.png` et
> `capturer-code.cjs` de ce dossier sont celles du 10/12/2026 ; les gestes d'aujourd'hui sont dans `posts-prix-promos`.

Réponses prises pour les questions (Sam n'a pas tranché, les choix dessinés) : 1. les six ; 2. la mise en page se choisit
sur chaque post (un clic) et à l'étape des produits (toutes cochées), « Plus de variations » change la mise en page et le
fond ; 3. « La gamme » est un modèle du réseau, `fp-gamme`, au texte du réseau ; 4. « Créer un post » ne change pas.

- **Le Marketing** (`marketing/app/api/social/src/`) : `visuel_affiche.php` (`SOC_VA_MISES`, `socVaMise`, `socVaSvgMise`,
  le bord du détourage nettoyé sur fond foncé), `franchise.php` (`sfModeleGamme`, semé une fois ; refusé par `sfPostCreer`
  hors de l'Assistant IA), `assistant.php` (`mise`, `produits`), `agentboutique.php` (`mises` des produits et des posts
  prêts, clé `modele|produit|fond|mise`, le post « La gamme » d'une même gamme ou campagne, `sfAbGammeSource`) ; Troop,
  le kit et l'espace boutique ne voient pas `fp-gamme`.
- **Le cockpit** : le relais (`panel/src/assistant_posts.php`, `AGP_MISES`, `mise` et `produits` des propositions) et
  l'écran (`dashboard.js`, bloc `IPV` : la section « Mises en page » des produits, les schémas sur chaque post et dans le
  tiroir, le post « La gamme » dit par ses produits) ; les aperçus `panel/public/dashboard/img/posts-mises/*.jpg`.
- **Tests** : `marketing/app/api/social/bin/tests.php` (1051 ok, deux fois), `panel/bin/tests_assistant_posts.php`.

| Écran codé | Capture |
|---|---|
| Les produits et les six mises en page, cochées ; le compte dit le post « La gamme » | `code-1-mises-en-page.png` |
| Les posts prêts : la mise en page et le fond d'un clic (le premier passé en Arche) | `code-2-posts-prets.png` |
| Le post « La gamme » parmi les posts prêts | `code-3-la-gamme.png` |
| Le tiroir de « La gamme » : ses produits, ni modèle ni mise en page à choisir | `code-4-tiroir-gamme.png` |
| Le tiroir d'un autre post : la mise en page se change dans « Visuel » | `code-5-tiroir-mise.png` |
| Les deux programmés | `code-6-programmes.png` |

Gestes au banc (les routes jouées à la forme du relais, rien ne part) :

    php panel/docs/maquettes/posts-gabarits/banc/rendre_code.php marketing/app/api/social <rendus>
    node panel/docs/maquettes/posts-gabarits/capturer-code.cjs <banc> <rendus>

Au banc, un visuel est le rendu d'une mise en page et d'un fond (24 rendus du vrai dessin), pas celui du produit du
post : le texte et le visuel d'une carte ne parlent donc pas toujours du même produit. En ligne, chaque visuel est
dessiné pour son produit.
