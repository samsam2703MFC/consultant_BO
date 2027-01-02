# Films au trait — la régie (signage)

Maquettes du 01/01/2027. **Rien n'est codé** : ce sont des captures de l'écran réel, servi en local, avec
le calque proposé posé dessus par le DOM. Aucun fichier de `signage/` n'a été modifié.

## Comment elles sont faites

La régie tourne en local (`npm ci && node server/index.js`, base SQLite de test, ignorée par git). Playwright
la conduit jusqu'à l'étape 6 de l'« Assistant vidéo de campagne », puis **fige la page rendue en HTML statique**
(scripts retirés, valeurs des champs épinglées). L'AVANT est cette page figée ; l'APRÈS est la même page plus un
calque qui clone les éléments réels — donc le vrai CSS s'applique. Une troisième passe pose les bulles.

La base de test a reçu deux produits (Galette Frangipane, Éclair), deux magasins (Halle NL portrait, Uccle) et
deux lecteurs : sans eux l'assistant ne passe pas l'étape 2.

## Les images

| Fichier | Ce qu'il montre |
|---|---|
| `1-editeur-avant.png` | L'éditeur de film, étape 6, tel qu'il est aujourd'hui |
| `2-editeur-apres.png` | Le même, avec le calque « Trait » : illustration du design system, couleur, geste |
| `3-editeur-apres-annote.png` | Le même, annoté |
| `4-manuscrite-avant-apres.png` | Spécimen : Playwrite DE VA contre NZ, et le « 1 » greffé |
| `5-mediatheque-avant.png` | Le tiroir Médiathèque d'aujourd'hui (Marketing · Régie · Webshop · Import) |
| `6-mediatheque-apres.png` | Le même, avec la source « Mini-films » |
| `7-mediatheque-apres-annote.png` | Le même, annoté |
| `8-creer-mini-film.png` | « Créer un mini-film » : motif, fond, durée, consigne écrite par la régie |
| `9-creer-mini-film-annote.png` | Le même, annoté |
| `10-decor-ia.png` | Le calque « Décor » dans la frise, et l'ordre des calques dans le panneau |
| `11-decor-ia-annote.png` | Le même, annoté |

## Ce qui est dessiné et non généré

- Les vignettes de la grille « Mini-films » (`6`, `7`) : une seule est une vraie image de film
  (`docs/maquettes/cm-films/galette_trait.mp4`, à 1,6 s). Les cinq autres sont des réserves crème avec un ▶.
  Aucune image n'a été fabriquée pour faire croire à une génération.
- Le bouton « Générer le mini-film » est **éteint** dans `8` et `9` : le compte Higgsfield est en offre gratuite
  avec 0,08 crédit (relevé du 27/12/2026). C'est l'état réel, pas une mise en scène.
- Le panneau du décor (`10`, `11`) cite Genjutsu (`hf_mult_motion_control`) : vérifié par l'API le 01/01/2027,
  il reporte le mouvement d'une vidéo de référence sur des images de référence sans redessiner les sujets.

## La règle que ces écrans rendent visible

Le décor tout en bas, la photo du produit par-dessus **telle quelle**, le trait, puis les textes. Aucun modèle
ne touche au produit. La consigne envoyée au modèle est écrite par la régie à partir de choix fermés, jamais
tapée, et finit toujours par « aucun objet, aucune personne, aucun texte, aucun logo ».

Spécification : `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`.
