# Publication Facebook et Instagram par l'agent Community manager (maquette, 18/12/2026)

Spec de Sam du 18/12/2026 (« Module Marketing : publication FB et IG par l'agent Community manager ») et ses choix du
même jour : `docs/superpowers/specs/2026-12-18-publication-fb-ig-agent-cm-design.md` à la racine du dépôt.

**Maquette, rien n'est codé.** Il faut « Coder la maquette » pour le faire.

`planche.jpg` : chaque écran d'aujourd'hui à gauche, son après à droite.

**Les animations.** Le but est de publier des stories animées, pas des images fixes. `a3-validation.mp4` et
`a6-suivi.mp4` montrent la validation et le suivi avec les films qui tournent, `a9-editeur-story.mp4` une animation
créée dans l'éditeur, jouée au format Story : la vidéo écran 640 × 384 et la story
1080 × 1920, 7,5 s, deux scènes. Les deux films (`img/feest-*.mp4`, MP4 H.264, 30 images/s) sont rendus image par
image depuis le projet Claude Design par `rendre-film.cjs`. C'est le principe du rendu prévu sur le serveur : un
navigateur sans écran rejoue la scène à chaque instant, ffmpeg en fait le MP4.

## Les écrans

| Avant | Après | Ce qui change |
|---|---|---|
| `v1-calendrier.png` | `a1-questions.png` | **Calendrier marketing** : « + Nouvelle publication » dans la barre, et un clic sur un jour. Le community manager s'ouvre dans un panneau à droite, d'après l'écran 1j. Il pose une question à la fois : quoi, à partir de quoi, quelle vidéo, quel magasin. Les réponses rapides sont des rectangles aux coins arrondis, on peut aussi écrire ou dicter. La date du jour cliqué est déjà connue et n'est pas redemandée. |
| `v5-regie.png` | `a5-regie.png`, puis `a2-questions-suite.png` | **Affichage dynamique** : « Publier en story » à côté de « Voir la diffusion ». Le panneau s'ouvre avec la story, la vidéo et le magasin déjà connus, et commence aux réseaux, d'après l'écran 1k. Questions : réseaux, quand (le meilleur créneau des 4 dernières semaines de la Page), boost (non, 20 €, 50 €, autre), puis « Voir l'aperçu ». |
| `v4-calendrier-editorial.png` | `a3-validation.png` | **La validation du franchiseur**, d'après l'écran 1i. La vidéo écran 640 × 384 et la story 1080 × 1920 côte à côte, avec les 250 px du haut et les 300 px du bas hachurés. On voit aussi où, sur quel compte, quand, le boost, la campagne et l'heure d'expiration (l'heure de publication). Trois actions : Approuver et programmer, Corriger, Refuser. Refus ou expiration : rien n'est publié, rien n'est payé. Le franchisé du magasin est prévenu, il ne valide pas. |
| `v2-campagne.png` | `a4-campagne.png` | **Assistant campagne** : une étape « Publications » (6 sur 9, entre Contenus et Budget & validation). On y trouve la liste des publications de la campagne et « + Nouvelle publication ». Le community manager connaît déjà le type (Fêtes), les magasins et la période, et commence au type de publication. |
| `v4-calendrier-editorial.png` | `a6-suivi.png` | **Après l'envoi** : l'état rendu par Meta, réseau par réseau. Relancer ne renvoie que ce qui a échoué. Puis les relevés J+1 et J+7 (portée, interactions, clics, dépense), qui comptent aussi dans le retour de la campagne. |
| `v1-calendrier.png` | `a8-mon-animation.png` | **Mes animations** (demande de Sam du 18/12/2026, « très important ») : « Mon animation » s'ajoute aux sources d'une story. Le community manager propose les animations faites dans l'éditeur de film, ou « Créer une animation ». |
| `v6-editeur-film.png` | `a9-editeur-story.png`, `a9-editeur-story.mp4` | **L'éditeur de film de la régie** (assistant vidéo de campagne, étape 6) sert à créer ses animations : scènes, photo, texte, prix, entrées animées (machine à écrire, fondu, glissé…). Il a déjà Paysage et Portrait ; il gagne **Story** (1080 × 1920, les bandes de 250 px et 300 px hachurées, export MP4) et « Publier en story », qui ouvre le community manager avec l'animation déjà choisie. |
| `v3-creer-post.png` | `a7-reprise.png` | **Une conversation interrompue** reprend à la dernière question. Ce qui était déjà répondu est résumé en tête. |

## Ce qui est vrai, ce qui est un exemple

**Vrai**
- **Les écrans d'aujourd'hui** sont servis en local sur une base de test vide :
  - le Marketing (application construite, API, API Social) ;
  - la régie (base SQLite neuve).
  
  C'est pourquoi les « avant » sont vides et disent « connexion à Meta non faite ».
- **Les après** sont posés dans ces mêmes pages (même rail, même en-tête).
- **La vidéo écran et la story** sont rendues depuis le projet Claude Design « Écrans LED Promotions Néerlandaises » : films `Video Feest 04` et `Story Feest 04`, Kerststronk Praliné & Hazelnoot à 24,90 €, 4 à 6 personen, deux scènes, 7,5 s.
- **Les écrans de référence** viennent du projet « Trooper : assistant IA mobile » (fichier `Trooper SaaS Maquettes`, écrans 1j, 1k et 1i).
- **Le portrait** est celui du community manager de Troop (MET-26, humeur neutre).

**Exemples**
- le lundi 21 décembre 11:30 comme meilleur créneau (repris de l'écran 1k) ;
- la liste des vidéos de Halle ;
- la campagne « Fêtes de fin d'année 2026 » et ses dates ;
- l'échec Instagram « jeton de la Page expiré » ;
- les chiffres J+1 (1 240, 37, 12).

## Comment ça marcherait (rappel des choix du 18/12/2026)

- **Les tables du Social sont reprises.** La publication garde sa file (`mar_sa_content`, `mar_sa_publication` : une ligne par magasin et par canal, donc pas de double envoi), ses Pages (`mar_sa_boutique`) et son boost (`mar_sa_pub_post`). Trois ajouts seulement :
  - la conversation de l'agent ;
  - la validation (valideur, échéance, décision, motif) ;
  - les relevés J+1 / J+7.
- **La validation** vaut pour les publications de cet agent dans le Marketing. L'espace boutique ne change pas.
- **La story** est rendue sur le serveur de la régie : la scène rejouée en 1080 × 1920, navigateur sans écran et ffmpeg, MP4 H.264 à 30 images/s, versé dans la médiathèque de TF Buddy (18/12/2026 : pas d'OVH).
- **Aucun prix ni texte d'offre n'est inventé** : le prix est celui du magasin ou de la promotion du réseau en ligne. Une donnée qui manque est demandée.

## À valider

1. **Où s'ouvre l'agent** : un panneau à droite de la page (proposé ici), ou une page à lui.
2. **L'étape « Publications » de l'assistant campagne** : une étape à part (proposé, 9 étapes), ou un bloc dans « Supports ».
3. **Où le franchiseur valide** : la fenêtre ouverte depuis le Calendrier éditorial (proposé), une liste « À valider », ou les deux.
4. **Le rôle marketing désigné par le franchiseur** pour valider : dans « Paramètres & connexions › Droits ».
5. **Mes animations** : l'éditeur de film de la régie avec un format Story (proposé), ouvert depuis le community
   manager ou depuis la régie. La story est rendue sur le serveur par le même moteur de dessin que les écrans
   (`signage/public/js/scenes.js`), image par image, en MP4 H.264.
6. **« Événement »** : l'API de Meta ne permet plus, à notre connaissance, de créer un événement de Page. Ce sera à vérifier au moment du code. Si c'est confirmé, l'agent fait un post qui annonce l'événement (date, heure, lieu).

## Régénérer

`node capturer.cjs tout` dans ce dossier (`SEUL=a3-validation node capturer.cjs apres` pour un seul écran), puis
`node capturer.cjs anime` pour les trois vidéos. L'en-tête du script dit quels serveurs locaux lancer. Les films de
`img/` se refont avec `rendre-film.cjs`, le projet Claude Design servi en local (exemple dans l'en-tête de
`capturer.cjs`) ; les images fixes de `img/` et le portrait ne se refont pas.
