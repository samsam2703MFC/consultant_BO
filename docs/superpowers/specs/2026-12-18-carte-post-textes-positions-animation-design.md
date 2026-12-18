# La carte du post : changer les textes, placer le texte, photo ou animation — conception courte

18/12/2026. Demande de Sam devant Marketing › Créer un post › Trooper : « je dois pouvoir 1. changer les textes
2. avoir des templates de positionnement de texte 3. à ce niveau décider si le post est une photo ou une animation
(templates d'animation) ». Conception proposée puis approuvée (« Faire la maquette ») ; maquette :
`marketing/app/docs/maquettes/carte-post-textes-animation/` (à valider avant tout code).

## Pourquoi

Le siège (et le magasin) doit pouvoir corriger ce que Trooper écrit sur le visuel — un nom du webshop trop long, une
accroche — choisir où va le texte et faire d'un post une courte vidéo, sans quitter la carte.

## Ce qui est décidé

- **Ordre** : trois lots, dans cet ordre — textes, place du texte, animation.
- **Textes** : quatre champs sous le visuel (Accroche, Titre, Bandeau, Pied), pré-remplis par Trooper, dans la langue
  de la Page regardée (FR / NL ; la version NL va aux magasins néerlandophones). Chaque changement redessine le visuel.
  La photo garde sa taille et sa place : la hauteur d'un titre sur deux lignes reste réservée.
- **Place du texte** : En haut / À gauche / En bas, avec chaque mise en page. (« Au milieu, sur la photo », proposé
  d'abord, a été écarté à la maquette : sur une photo détourée le titre cache le produit.)
- **Photo ou animation** : « Le post : Photo | Animation » au-dessus de la mise en page. Quatre modèles : le texte
  entre, zoom sur le produit, le prix apparaît, les produits défilent (ce dernier avec « Plusieurs d'une catégorie »).
  Une vidéo de 6 à 8 s au format du post (4:5, 1080 × 1350, H.264, ≤ 4 Mbit/s), publiée en vidéo sur la Page
  (`/{page}/videos` avec `file_url`, déjà dans `socPublishFb`).
- **Les deux éditeurs** : la carte (`CarteSiege.tsx`) est aussi l'éditeur du magasin (`auMagasin`) ; les deux restent
  identiques. Au magasin, un texte changé fait passer le post « À valider », comme la phrase aujourd'hui.
- **Non-buts** : pas de film à plusieurs scènes (c'est la régie, format Story) ; pas d'animation libre image par image.
  Anti-but : une photo qui change de taille ou de place selon la longueur d'un texte.

## Approches pour rendre l'animation (choix du constructeur, à confirmer avec la maquette)

1. **Par la régie** (retenue) : elle a déjà Chromium et ffmpeg en ligne (`signage/server/story-render.js`) ; le Social
   lui envoie le SVG du moteur, groupes nommés (`<g id>`), et le modèle ; elle rend le MP4 comme la maquette
   (`rendre-animations.cjs`), le Social le verse dans la médiathèque de TF Buddy comme une story. Un seul moteur de
   dessin (le SVG du Social), une seule chaîne vidéo.
2. **Par le Social seul** : rsvg-convert image par image + ffmpeg en PHP. Pas de navigateur, mais chaque image se
   recalcule en PHP (180 à 240 SVG par post) et les animations s'écrivent à la main au lieu du CSS.
3. **Dans le navigateur** (MediaRecorder) : rien sur le serveur, mais du WebM de qualité inégale, et l'onglet doit rester
   ouvert pendant le rendu ; le magasin et le siège n'auraient pas la même vidéo.

## Laissé au constructeur

Le stockage des textes dans la proposition (`prop.textes[langue]`), la route d'aperçu animé (une image fixe tant que la
vidéo n'est pas rendue), les limites de longueur de chaque champ, la copie du dashboard du magasin
(`panel/public/dashboard/dashboard.js`) qui doit suivre.

## Ce qui a été construit (18/12/2026, après « Maquette validée » puis « Coder la maquette »)

Écarts et choix du constructeur, par rapport à ce qui précède :

- **Les textes sont gardés par magasin** (`proposition.textes = {magasin: {accroche?, titre?, bandeau?, pied?}}`), pas
  par langue : le bandeau (les heures) et le pied (l'adresse) sont ceux de chaque magasin. Le sélecteur FR | NL de la
  maquette disparaît : la ligne des magasins (Halle · NL, Wavre · FR…) change déjà la langue et le magasin regardé.
  Un texte vidé, ou remis comme celui de Trooper, n'est plus « changé ». Nettoyés comme la phrase (ni lien, ni @, ni #),
  bornés à 40 / 45 / 48 / 70 signes.
- **La place du texte vaut pour La vitrine** (le dessin des autres mises en page a déjà la sienne) : la ligne
  « Le texte » est grisée ailleurs. À gauche, le titre garde ses deux lignes réservées et la photo toute sa largeur.
- **Une animation impose La vitrine** ; « Les produits défilent » impose la sélection, dessinée en vitrine où les
  produits passent l'un après l'autre (2,7 s chacun). Pas d'animation pour « La gamme », un événement, un dark post,
  une story ou un carrousel de Trooper.
- **La vidéo** : le moteur rend le SVG animé par CSS (polices et photos incluses, `api/social/src/anime.php`) ; la carte
  le montre tel quel. À la programmation, il est rangé (`uploads/anime/<sha>.svg`, `post.anime`). La tâche `cm` du cron
  le fait rendre par la régie (`POST /signage/api/v1/rendus-svg`, interne) dès 36 h avant l'heure, puis verse le MP4
  dans la médiathèque de TF Buddy (catégorie « Posts animés »). À la publication : `/{page}/videos` avec le lien signé.
  **Instagram garde la photo** (lot 1). Sans vidéo à l'heure (150 s d'attente, ou trois rendus manqués), le post part en
  photo : jamais de post perdu, la raison reste dans `anime.erreur`.
