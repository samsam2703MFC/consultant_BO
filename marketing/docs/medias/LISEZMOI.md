# Médias — verser des vidéos et des photos étiquetées dans la médiathèque de TF Buddy

Demande de Sam (27/12/2026) : la raclette, à étiqueter et à verser dans la médiathèque. Un plan par versement dans ce
dossier (`<nom>.json`), ses fichiers dans le dossier qu'il nomme ; `marketing/bin/verser_medias.php` les envoie à TF
Buddy avec le compte admin du cockpit.

## Ce qui s'écrit dans TF Buddy

1. **Les médias qui manquent**, rattachés au produit du plan : fichier, titre, description, catégorie, usages. Une vidéo
   part avec son image et ses dimensions.
2. **Les étiquettes** : celles du plan, puis celles du média. Une étiquette qui n'existe pas est créée ; celles qu'un
   média porte déjà restent.
3. **La saison** du plan, si elle y est.

Tout est relu après l'écriture. Ce qui ne s'écrit pas :
- **un média déjà versé** : il est reconnu à son titre, parmi ceux du produit. Son fichier n'est pas renvoyé ; seules les
  étiquettes qui manquent sont ajoutées ;
- **un fichier que TF Buddy a déjà sous un autre titre** : son classement est gardé tel quel.

Rien ne s'écrit si le nom du produit dans TF Buddy n'est pas celui du plan.

## Le plan `raclette.json`

Produit n° 2200003, « Plateau Raclette - Classique », catégorie « Fromages & Salaisons », saison `winter`. Dix médias,
tirés de la vidéo de Sam, sans le son : six plans d'une seconde, trois photos et un montage de 13 secondes, étiqueté
« à valider ». Tous portent « raclette », « vertical 9:16 » et « sans visage ».

## Écrire un plan

| Champ | Contenu |
|---|---|
| `produit`, `nom` | le numéro du produit et son nom exact dans TF Buddy |
| `categorie` | la catégorie des médias |
| `dossier` | où sont les fichiers, depuis la racine du dépôt |
| `etiquettes` | facultatif : les étiquettes de tous les médias |
| `saison`, `usages` | facultatifs ; sans `usages`, `social` |
| `medias` | pour chacun : `fichier`, `titre`, et si besoin `description` et `etiquettes` |

- Fichiers : mp4, jpg, png ou webp, 40 Mo au plus ; nom en minuscules, chiffres et tirets.
- À côté de `film.mp4`, son image `film.poster.jpg` est obligatoire.
- Titre : 100 signes au plus, jamais deux fois le même dans un plan. Description : 300 au plus. Étiquette : 48 au plus.
- **Le dépôt est public** : `.gitignore` écarte les vidéos et les photos de ce dossier. Elles n'y entrent qu'avec
  l'accord de Sam (`git add -f`).

## Envoi

Actions › « Marketing — verser des vidéos et photos étiquetées dans TF Buddy »
(`.github/workflows/marketing-verser-medias.yml`) › Run workflow, à la main, une fois le script, le plan et les fichiers
en ligne sur le serveur (la mise en ligne seule n'écrit rien dans TF Buddy) :
1. `action` = `essai`, `plan` = `raclette` : lit TF Buddy et dit ce qui serait versé ou étiqueté ;
2. `action` = `ECRIRE` : verse, étiquette et relit.

L'action finit en rouge si un média ou une étiquette est refusé, ou si la relecture diffère : le journal dit lequel, et
les autres médias sont versés quand même. Elle finit aussi en rouge, sans rien écrire, si le plan, un fichier, le compte
admin, le produit ou la médiathèque ne se lit pas. Relancer ne refait que ce qui manque.

Tests : `php marketing/bin/tests_verser_medias.php`.
