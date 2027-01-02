# Les films au trait du Community manager — conception (01/01/2027)

Demande de Sam du 01/01/2027, en trois messages :

1. « Dans le Community Manager, toutes les nouveautés réalisées avec Highfields pour la génération de vidéos avec les
   illustrations animées comme dans Red Bull. Rajoute tout ça dans le Community Manager Trooper Agent. »
2. « On va finalement utiliser tous les agents IA Trooper et dans la marque pour les consultants et le PDG et les
   franchisés, avec évidemment des blocages qui doivent être dans le back-office des agents IA. »
3. « Il faut intégrer aussi High Fields dans le module Signage, donc marketing en magasin, pour éditer des films qui
   passeraient sur les écrans dans les magasins. Donc l'intégrer. »

Ses choix du même jour, en réponse aux deux questions posées avant de concevoir :

- **Moteur** : « Trait animé + décor IA ». Les illustrations au trait du design system, animées et rendues en MP4 par la
  régie ; Higgsfield ne fait **que le décor et le mouvement**, la vraie photo détourée et les textes se posent par-dessus.
  C'est sa règle du 27/12/2026 (« toujours utiliser le design system en place et les média de la médiathèque », ne pas
  déformer l'apparence des produits).
- **Qui s'en sert** : les trois — lui dans `/trooper`, les magasins dans l'Assistant IA du dashboard, le siège dans le
  module Marketing. Avec la régie (message 3), cela fait **quatre surfaces**, et les blocages au back office des agents.

## 1. L'état des lieux, vérifié le 01/01/2027

| | Ce qui existe | Où |
|---|---|---|
| Visuels fixes au design system | `design_system_visuels`, `modele_visuel`, `essayer_visuel`, `preparer_post_facebook`, `preparer_affiche` | `trooper/src/visuel.php`, `facebook.php`, `affiches_boutique.php` |
| Post animé (SVG animé par CSS) | 4 modèles (`entree`, `zoom`, `prix`, `defile`) et « Composer… » (PR #786, ouverte) | `marketing/app/api/social/src/anime.php` |
| Rendu d'un film en MP4 | Chromium sans écran + ffmpeg, scène rejouée à l'instant t | `signage/server/story-render.js`, route interne `/api/v1/rendus-svg` |
| Éditeur de film à scènes | calques `photo` (dont `mediaKind: video`, `motion: kenburns`), `text`, `price` ; entrées `none, hand, type, fade, slideUp, slideLeft` ; polices `hand` (Playwrite DEVA), `title` (Vank), `gotham` | `signage/public/js/scenes.js`, `film-editor.js` |
| Story du community manager | rendue 1080 × 1920 par la régie, versée dans la médiathèque de TF Buddy | `marketing/app/api/social/src/cmpublication.php` |

**Higgsfield n'existe nulle part dans le dépôt** (vérifié : 0 occurrence). Le compte contient trois générations, toutes
du 27/12/2026 — une image `nano_banana_3`, deux vidéos `kling_4_5_preview`. Les neuf films galette du 29/12 au 6/01 n'en
viennent donc pas : ils ont été faits **au trait**, hors dépôt, livrés dans la conversation. « Tout ça » n'existe
aujourd'hui ni en code ni en fichier : c'est la **méthode** qu'il faut verser dans l'agent.

## 2. Les nouveautés à verser (« tout ça »)

Relevées dans les sessions du 24 au 29/12/2026. Chacune devient soit une règle de la fiche du poste MET-26, soit un
réglage, soit du code.

| # | La nouveauté | Où elle va |
|---|---|---|
| 1 | **Le décor seul est généré par l'IA.** La vraie photo détourée se pose dessus, puis le logo et les textes aux polices de la charte. Un générateur qui dessine le produit le redessine. | Règle de la fiche + garde serveur |
| 2 | **Pour une vidéo** : partir de l'image sans texte, reporter le mouvement et la lumière de l'IA sur la photo nette, poser les textes après. | Règle de la fiche + grammaire du film |
| 3 | **Films verticaux au trait**, un par jour, FR et NL (série galette du 29/12 au 6/01, validée le 28/12). | Grammaire du film + modèles |
| 4 | **Version légère pour Facebook** : 720 × 1280, 30 i/s, H.264 **Main 3.1**, ~4 Mo, AAC 44,1 kHz, un fichier par film. C'est celle qui passe chez Sam. | Sortie obligatoire du rendu |
| 5 | **Playwrite NZ** (400, un peu agrandie) remplace Playwrite DE VA, jugée peu lisible ; garder le « 1 » de DE VA. | Polices de la régie et des visuels |
| 6 | **Jamais de noir** (fonds ni textes) : crème, abricot, bordeaux Ruby, brun. | Garde serveur (palette) |
| 7 | **Un seul produit, deux au plus** ; trois si chacun porte son nom ; pas de chevauchement. | Règle de la fiche |
| 8 | **Ni prix ni nom de magasin** pour les posts de saison, ni sur le visuel ni dans le texte ; un visuel par langue. | Règle de la fiche |
| 9 | **La galette garde son papier** blanc au détourage. | Garde du détourage |
| 10 | **Logo néerlandais** pour Halle (« ZOET · ZOUT · ALTIJD MEE »), pas le français. | Choix du logo selon la langue |
| 11 | **Rectangles aux coins arrondis**, jamais de pastilles ; jamais de bande de couleur au bord. | Grammaire du film |
| 12 | **Les photos gardent la même taille et la même place**, que le titre tienne sur une ou deux lignes. | Grammaire du film |
| 13 | **L'aperçu Facebook coupe 7 % de la hauteur** : garder 45 px de fond vide en haut et en bas d'un 1080 × 1350 ; pour une story, les bandes de 250 px et 300 px. | Garde de mise en page |
| 14 | **Higgsfield, ce qui passe et ce qui ne passe pas** (27/12) : Kling 2.6 et Seedance 2.0 mini refusés au compte gratuit ; Kling 4.5 en brouillon 480p passe, 5 crédits les 5 s. | Réglages du back office |

## 3. La grammaire du film au trait — « comme dans Red Bull »

Le design system de la marque est **entièrement au trait** : les illustrations (`DS_ILLUS`), les saisonnières
(couronne des rois…) et les photos de démonstration sont des dessins d'un seul trait continu. C'est exactement le
vocabulaire de Red Bull. Six gestes suffisent, tous **rejouables à l'instant t** (la règle de la régie : la même scène
donne toujours le même film, jamais de lecture en temps réel) :

| Geste | Ce qu'il fait | Comment |
|---|---|---|
| `tracer` | le trait apparaît comme sous un crayon | un dégradé à biseau balaye le masque de l'illustration |
| `bouillon` | la main qui tremble | le trait saute entre trois dessins, 10 fois par seconde |
| `ecrire` | le manuscrit s'écrit | découverte de gauche à droite, comme un stylo |
| `entrer` | un texte arrive | il monte en fondu, courbe `easeOutCubic` |
| `respirer` | rien n'est figé | oscillation lente de l'échelle, ±1 % |
| `poser` | un calque se range | interpolation entre deux positions, `easeInOutCubic` |

L'illustration est un **masque** : le PNG porte le trait, la couleur vient du fond — donc toute illustration du design
system se recolore dans la palette (`DS_TRAITS`) sans être redessinée.

**Éprouvé le 01/01/2027** : `galette_trait.mp4`, 1080 × 1920, 8 s, 240 images — couronne et galette du design system,
Vank, Gotham, Playwrite NZ, crème / Ruby / abricot, zéro noir, étiquette en rectangle arrondi, tout entre 250 px et
1620 px. Et sa version légère 720 × 1280 H.264 Main 3.1 + AAC. Code de démonstration :
`film.html` (scène, `window.seek(t)`) et `rendre.cjs` (Chromium + ffmpeg), la méthode de `story-render.js`.

## 4. Où ça vit — les quatre surfaces

Un seul moteur, la régie ; un seul agent, le community manager MET-26. Les quatre surfaces l'appellent.

### a. L'agent dans `/trooper` (le PDG, les consultants, les franchisés)

Une fonction nouvelle au sens de `TR_FONCTIONS` (`trooper/src/acces.php`) :

```
'films' => ['Films au trait', "Composer un film au trait du design system, le faire rendre en MP4 par la régie ;
            un décor IA en option, jamais le produit", ['modele_film', 'essayer_film', 'preparer_film', 'decor_ia'], true]
```

- `modele_film` — les modèles éprouvés (la série galette, l'annonce, le produit), comme `modele_visuel`.
- `essayer_film` — **il voit son film** : trois images rendues (début, milieu, fin) reviennent à Claude dans le résultat
  de l'outil, comme `essayer_visuel` ; trois essais au plus, rien n'est créé.
- `preparer_film` — la scène part à la régie, action `film` en attente ; le MP4 et sa version légère sont rangés ;
  rien n'est publié.
- `decor_ia` — le décor seul par Higgsfield ; le produit n'y est jamais.

Le code : `trooper/src/film.php`, sur le modèle de `affiches_boutique.php`. La fiche du poste MET-26 gagne ses lignes de
savoir-faire et ses règles (§2). `TR_ROLES` et `TR_ROLES_MOTS` apprennent les mots du film (film, vidéo, story, reel,
animation, clip).

### b. Les blocages — back office des agents (message 2)

Rien d'ouvert par défaut : la fonction `films` est **sensible**, donc absente de `TR_PROFILS_DEFAUT`. C'est le PDG qui
ouvre, dans **`/trooper/admin/` → Accès**, déjà bâti pour ça :

| Niveau | Où | Effet |
|---|---|---|
| Par profil | Accès → matrice fonctions × profils | ouvre `films` au consultant, au franchisé, ou à personne |
| Par personne | Personnes → tiroir → fonctions Profil / Oui / Non | une exception pour quelqu'un |
| Budget | Accès (par profil), Personnes (par personne), Budget (réseau) | 0 € = Troop ne répond pas |
| Magasins | Personnes → magasins | un franchisé ne fait un film que pour ses magasins |
| Plafond des films | Budget → carte « Les films » (nouvelle) | films par jour et par personne, durée maximale, décor IA permis ou non |

`tr_outils_permis` filtre les outils envoyés à Claude et `tr_outil_executer` refuse un outil hors droits même appelé :
les deux gardes existantes suffisent, il n'y a rien à inventer.

### c. Les magasins — Assistant IA du dashboard

Comme les affiches du 10/12/2026 : op `film` de `public/trooper/api/boutique.php`, conversation `btq_film`, outils
imposés par `$ctx['permis']`, au budget du mois de la boutique (402 sans appel à Claude quand il est épuisé), 
fichier rendu à la seule boutique qui l'a demandé. Rien n'est publié : le dashboard le remet au Marketing au clic du
franchisé, et **Sam valide chaque post un par un**.

### d. Le siège — module Marketing

« Film au trait » s'ajoute aux sources d'une publication, à côté de « Composer… » et de « Mon animation ». Le film passe
par la validation du franchiseur (`mar_sa_validation`) comme les stories : rien ne part sans approbation.

### e. La régie — « Marketing en magasin » (message 3)

C'est là que Higgsfield s'intègre, parce que la régie est déjà le moteur de rendu **et** l'éditeur de film. Trois ajouts,
petits et ciblés :

1. **Un calque `trait`** (4ᵉ sorte, à côté de `photo`, `text`, `price`) : une illustration du design system en masque,
   une couleur de `DS_TRAITS`, et deux entrées nouvelles dans `ANIMS_IN` — `trace` (le crayon) et `bouillon`.
2. **Un calque de décor IA** : un clip Higgsfield rangé comme média, posé en calque `photo` `mediaKind: video` —
   `story-render.js` sait déjà caler une vidéo sur l'instant de l'image (`currentTime`, attente de `seeked`). Rien à
   réécrire dans le moteur de rendu.
3. **Playwrite NZ** à la place de Playwrite DE VA pour la police `hand` (nouveauté 5) — en gardant le « 1 » de DE VA,
   dont celui de NZ ressemble à une barre oblique. Deux `@font-face` suffisent : Playwrite NZ pour tout, puis
   Playwrite DE VA limitée à `unicode-range: U+0031`. Pas de retouche de fichier de police.
   **L'ordre des deux règles décide du résultat** : à famille égale, la dernière déclarée l'emporte sur les points
   de code communs. La règle étroite (DE VA, `U+0031`) doit donc venir **après** celle de NZ ; déclarée avant, NZ
   la recouvre et le « 1 » reste celui de NZ, sans que rien ne signale l'erreur. Vérifié au rendu le 01/01/2027
   (`signage/docs/maquettes/films-au-trait/4-manuscrite-avant-apres.png`) : première tentative dans le mauvais
   ordre, les deux spécimens sortaient identiques.

## Les maquettes (01/01/2027)

Avant/après de chaque surface, faites sur l'écran réel servi en local puis figé en HTML statique ; **rien n'est
codé**, aucun fichier de `signage/`, `trooper/`, `panel/` ni `marketing/app/` n'a été modifié. Chaque dossier a son
`LISEZMOI.md`, qui dit comment la capture est faite et ce qui est dessiné plutôt que généré.

| Surface | Dossier |
|---|---|
| La régie : éditeur de film, médiathèque, créer un mini-film, décor IA | `signage/docs/maquettes/films-au-trait/` |
| Trooper : accès, budget, la conversation `/trooper` | `trooper/docs/maquettes/films-au-trait/` |
| Le dashboard du franchisé : Assistant IA › Community manager | `panel/docs/maquettes/films-au-trait/` |
| Le Marketing du siège : la carte du post | `marketing/app/docs/maquettes/films-au-trait/` |

Le film de démonstration, lui, est **réellement rendu**, sans aucun appel à Higgsfield :
`docs/maquettes/cm-films/galette_trait.mp4` (1080 × 1920, 8 s) et sa version légère pour Facebook.

L'éditeur de film (`film-editor.js`) gagne donc « + Trait » et « + Décor IA », et les films ainsi composés passent sur
les écrans des magasins comme n'importe quel film de la régie — c'est la demande.

## 5. Higgsfield : ce qu'on lui demande, et ce qui bloque aujourd'hui

**Ce qu'on lui demande** : un décor et un mouvement, 5 s, sans produit, sans texte, sans logo, sans personne
reconnaissable. Le prompt est construit par le serveur à partir de la scène (saison, ambiance, couleurs de la palette) —
jamais écrit librement par le modèle.

### Les modèles, relevés le 01/01/2027

| Besoin | Modèle | Ce qu'il prend |
|---|---|---|
| Créer un mini-film (décor) | `auto` (Happy Wan) ou `seedance_2_6` | texte ; 2–45 s ; 480p / 720p / 1080p ; **9:16** et 16:9 |
| Prolonger ou retoucher un mini-film | les mêmes, modes `video_extend` / `video_edit` | **`video_references`** (jusqu'à 10, 45 s en tout) |
| **Poser le mouvement de l'IA sur la vraie photo** | **`hf_mult_motion_control` (Genjutsu)** | 1 à 49 **images de référence** (la photo détourée) + **exactement une vidéo** de référence (le mini-film) |

La dernière ligne mérite d'être soulignée : **la méthode que Sam a inventée à la main le 27/12/2026** — « partir de
cette image sans texte, puis reporter le mouvement et la lumière de l'IA sur la photo nette » — est exactement ce que
fait Genjutsu, nativement. Le produit n'est donc jamais redessiné : c'est sa vraie photo qui reçoit le mouvement. Cela
règle d'un coup la règle n° 1 et la règle n° 2 du §2.

La boucle du §6 se lit alors ainsi : un mini-film se **crée** au texte, se **prolonge** par `video_extend`, et
s'**applique** à un produit par Genjutsu. Trois usages, une seule bibliothèque.

**Deux obstacles, à lever avant de coder cette partie :**

1. **Le compte est en plan gratuit, 0,08 crédit** (relevé le 01/01/2027) ; les générations illimitées ne sont pas
   ouvertes (`unlim.available: false`), il ne reste que 2 générations gratuites de type `cameo`. Kling 2.6 et
   Seedance 2.0 mini étaient déjà refusés le 27/12 (abonnement) ; Kling 4.5 en brouillon 480p passait, 5 crédits les
   5 s. En l'état, **aucun mini-film ne peut être généré**.
2. **La clé.** Le connecteur de cette session passe par OAuth. Pour que le serveur appelle Higgsfield tout seul, il lui
   faut une clé API durable, rangée dans `erp_cles` (`higgsfield_api_key`) et lue par `erpCle()` comme les autres.
   L'hôte de Higgsfield n'est pas joignable depuis une session cloud : à vérifier depuis le serveur.

**Conséquence de conception, et c'est voulu** : le film au trait **ne dépend pas** de Higgsfield. Le décor IA est une
option. Sans crédits et sans clé, les quatre surfaces fonctionnent quand même — c'est ce que prouve `galette_trait.mp4`,
fait sans aucun appel à l'IA.

## 6. La bibliothèque de mini-films (demande du 01/01/2027)

Quatrième message de Sam : « un module via [Higgsfield] pour pouvoir mettre des films et exporter et taguer dans la
médiathèque. API TFBuddy adapte la médiathèque et adapte l'intégration de [Higgsfield] pour l'export de mini-films qui
seront réutilisés après par le même [Higgsfield] pour créer des films dans Signage. »

C'est **la réponse au problème des crédits** : on ne paie pas un décor par film, on constitue une fois un fonds de
mini-films, on le tague, et on y puise ensuite sans repayer.

### La boucle

```
  Higgsfield ──► mini-film 5 s ──► taguer ──► médiathèque TF Buddy ──► régie (Signage) ──► film sur les écrans
  (décor seul)     sans produit    saison,      (la source de vérité)    calque décor          │
        ▲                          moment,                                                     │
        └──────────── repris en ENTRÉE d'une nouvelle génération ◄───────────────────────────-─┘
```

### Ce qu'est un mini-film

5 s au plus, **un décor et un mouvement** : une ambiance, une lumière, une matière, une texture. Jamais de produit,
jamais de texte, jamais de logo, jamais une personne reconnaissable — la règle du 27/12/2026 tient ici aussi. C'est la
toile de fond sur laquelle le trait, la vraie photo et les textes se posent ensuite.

### Mettre, exporter, taguer — par l'API de TF Buddy

Le dépôt passe par **la voie déjà éprouvée** (stories du community manager, PR #777) : la régie rend ou reçoit le MP4,
le Social le verse avec son compte admin. Aucune voie d'authentification nouvelle, aucun secret de plus.

- `POST /api/v1/admin/media-library`, multipart construit par cURL (`CURLFile` / `CURLStringFile`) : `file`,
  `title` ≤ 100, `description` ≤ 300, `category` ≤ 48, `profile` en JSON, `video_width` / `video_height`, `poster`.
- **Jamais le champ `cutout`** : c'est lui, et lui seul, qui rendait `MEDIA_INVALID` le 11/12/2026 (diagnostic du 12/12).
  Ni `source`, ni rendus à la création.
- Le classement se fait par un **second POST avec `id`**, repris champ par champ s'il est refusé.
- Vocabulaire de TF Buddy, lu dans `GET /admin/media-library/studio/references` : saisons `spring, summer, autumn,
  winter, christmas, easter` ; moments `morning, midday, afternoon` ; usages `screens, social, catalogue, webshop,
  print`. Les fêtes sans code (Épiphanie, Saint-Valentin, Fête des mères, Saint-Nicolas) partent en étiquette libre.
- **Étiquettes propres aux mini-films**, à ajouter : `mini-film`, le geste (`decor`, `lumiere`, `matiere`, `texture`),
  l'orientation (la médiathèque a déjà `orientation`), et le modèle qui l'a fait. Usage : `screens` **et** `social`,
  puisqu'un mini-film sert aux deux.

### Adapter la médiathèque

| Ce qui manque | Ce qu'on fait |
|---|---|
| La médiathèque du Marketing recopie TF Buddy en lecture seule, **photos d'abord** | lui faire porter les vidéos : `kind`, durée, `poster`, `video_width/height` |
| Les liens signés de TF Buddy **expirent en 15 min** | ne jamais ranger un lien signé : toujours le lien stable `GET /api/v1/public/marketing/media-files/{hash}` (302 vers le signé) — règle déjà posée le 10/12/2026 |
| Le tiroir « Médiathèque » de l'éditeur de film a quatre sources | une cinquième : **« Mini-films »**, filtrable par saison, moment, geste et orientation |
| Un média ajouté est **copié chez la régie** (`media-store.js`, `mar_sig_media_sources`) | rien à changer : c'est ce qui fait qu'un mini-film voyage dans le cache hors ligne des écrans |

### Réutiliser — « par le même Higgsfield »

Un mini-film de la médiathèque peut repartir **en entrée** d'une nouvelle génération (vidéo → vidéo : prolonger,
enchaîner, changer la lumière ou la saison) au lieu de repartir d'un texte. Deux gains : la continuité visuelle d'une
série, et le coût — une reprise part d'un acquis au lieu de créer.

Dans la régie, le mini-film est un calque `photo` `mediaKind: video` ; `story-render.js` sait déjà le caler sur
l'instant de l'image. C'est donc la **même brique** qui sert aux écrans des magasins, aux stories et aux posts.

### Où vit le module

Dans la régie — « Marketing en magasin » —, parce que c'est là que les films s'éditent et que Sam a demandé
l'intégration. Son écran : **Mini-films** (la bibliothèque, ses filtres, « Créer un mini-film », « Verser dans la
médiathèque », les étiquettes, le coût en crédits avant de lancer). Le dépôt chez TF Buddy passe par le Social.

## 7. Les règles que l'agent ne franchit jamais

Gardes serveur, pas consignes de prompt (un prompt se contourne) :

- la palette du design system, **jamais de noir** ; les polices de la charte seulement ;
- **le produit n'est jamais dessiné par un modèle** : photo réelle de TF Buddy, détourée, ou illustration du design
  system — rien d'autre ;
- **la galette garde son papier** ;
- ni prix, ni nom de magasin, ni lien, ni @, ni # qui ne soient dans les faits ;
- le logo officiel, jamais déformé ; le logo **néerlandais** pour une Page en néerlandais ;
- la mise en page reste dans les zones sûres (45 px pour un 1080 × 1350 ; 250 / 300 px pour une story) ;
- **rien n'est publié par l'agent** : il prépare, Sam valide un par un.

## 8. Ce qui reste à valider (Sam)

1. **Le film de démonstration** : le style « au trait » tel que rendu est-il celui qu'il veut comme modèle de série ?
2. **Les lots.** Proposé :
   - **lot 1 — le moteur** : calque `trait` (`trace`, `bouillon`) et Playwrite NZ dans la régie, + l'agent dans
     `/trooper` (fonction `films`, fermée par défaut, ouverte au back office). Ne dépend pas de Higgsfield.
   - **lot 2 — les surfaces** : les magasins (Assistant IA) et le siège (Marketing).
   - **lot 3 — la bibliothèque et sa reprise** : l'écran de la régie, le versement et le taguage dans la médiathèque de
     TF Buddy, la cinquième source du tiroir — et, depuis les demandes du 01/01/2027 (§9), la reprise dans le Social :
     un film de la médiathèque fait un post, une animation ou un mini-film.
   - **lot 4 — la génération** (fait le 01/01/2027, Sam : « Code le je mettrai la clé ») : le décor IA, par
     `signage/server/higgsfield.js`, sur le contrat du SDK officiel `@higgsfield/client` (base
     `https://api.higgsfield.ai`, en-têtes `hf-api-key` / `hf-secret`, dépôt puis `POST <point d'entrée>`, suivi par
     `GET /v1/job-sets/<id>`). **La clé est dans `/etc/signage/signage.env` (`SIG_HIGGSFIELD_KEY`,
     `<api_key_id>:<secret>`), et non dans `erp_cles` comme le disait le §5** : la régie est du Node, et une requête
     Node sur `erp_cles` casserait `php shared/bin/tests_cles_acces.php`. La reprise vidéo → vidéo
     (`video_extend`, Genjutsu) n'est PAS branchée : le SDK public n'en publie pas le point d'entrée, et on ne
     l'invente pas ; le point d'entrée du décor est un réglage, donc elle s'ajoutera sans livraison.
3. **Higgsfield** : prend-il un abonnement ? Répondu le 01/01/2027 : « Code le je mettrai la clé. » Le code est là et
   la clé viendra ; au dernier relevé le compte est au plan gratuit avec 0,08 crédit, donc rien ne se générera tant
   que le plan ne change pas — et la régie le dit à l'écran au lieu de l'essayer.
4. **Les maquettes avant / après** de chaque écran touché, avant tout code — sa règle.

## 9. Le film de la médiathèque, repris dans le Social (demandes du 01/01/2027)

Deux messages de Sam, après le lot 2 :

> « en sorte de récupérer des morceaux de film dans la médiathèque et des illustrations dynamiques dans la
> médiathèque, pouvoir générer via la médiathèque des posts. »

> « que je puis générer dans le social des posts et des animations et des mini-films en fonction des films de la
> médiathèque. »

Le §6 posait la bibliothèque **du côté de la régie** : fabriquer un mini-film, le taguer, le verser, le reprendre en
calque de décor sur les écrans. Ces deux messages ferment la boucle **du côté du Social** : ce qui dort dans la
médiathèque doit ressortir en posts. C'est le lot 3 qui s'élargit, pas un lot de plus.

### 9.1 Trois sortes de mouvement dans la médiathèque

Un seul genre de média pour TF Buddy (une vidéo), trois étiquettes qui disent ce que c'est — et ce qu'on a le droit
d'en faire :

| Étiquette | Ce que c'est | Qui le fabrique | Ce que ça coûte |
|---|---|---|---|
| `mini-film` | un décor et un mouvement, 5 s au plus : ambiance, lumière, matière, texture. Jamais de produit, de texte, de logo ni de personne (§6) | la régie (décor IA, lot 4) ou un dépôt à la main | un crédit Higgsfield, ou rien |
| `illustration-animee` | **les « illustrations dynamiques »** : un dessin au trait de la marque animé — `trace` (il s'écrit sous le crayon) ou `bouillon` (il tremble comme un dessin animé) —, sur une couleur de la charte | la régie, avec le moteur du lot 1 | **rien** : ni modèle, ni crédit, ni clé |
| `morceau` | **les « morceaux de film »** : un extrait d'un film déjà versé (film de campagne, story, film au trait), coupé à l'entrée et à la sortie | la régie, qui recoupe le MP4 de la médiathèque | rien |

Les trois partent avec `screens` **et** `social` en usages (§6) : un mouvement sert à l'écran du magasin comme au post.
Un `morceau` garde dans sa description le média dont il sort (`morceauDe: <hash>`) et ses bornes : on sait toujours
d'où vient une image, et on ne recoupe jamais deux fois la même seconde.

**L'illustration animée est la vraie réponse au problème des crédits.** Le moteur du lot 1 dessine déjà le trait au
crayon et le fait trembler, sans rien demander à personne. Une bibliothèque de vingt illustrations animées de la
marque se fabrique aujourd'hui, à coût nul, et couvre la plupart des posts ; le décor IA du lot 4 reste pour ce qu'un
trait ne sait pas faire (la vapeur, la neige, la farine en suspension).

### 9.2 Ce qu'on en fait, dans le Social

D'un film de la médiathèque, trois sorties — et pas une de plus :

1. **Un post.** On choisit un instant du film ; l'image de cet instant devient le FOND du visuel. Par-dessus : la
   vraie photo du produit (jamais redessinée, règle du 27/12/2026), le trait, le logo, les textes de la marque aux
   polices de la charte. C'est le moteur de visuel d'aujourd'hui (`visuel_affiche.php`), avec une image de fond de
   plus. L'image extraite est versée dans la médiathèque comme une photo, étiquetée `image-de-film`, avec son
   instant : on ne la refabrique pas à chaque aperçu.
2. **Une animation.** Le post animé d'aujourd'hui (`anime.php` : entrée, zoom, prix, défilé) est un SVG animé par CSS
   que la régie rend en MP4. Le film de la médiathèque se glisse **sous** ce SVG, en calque de décor : la régie sait
   déjà poser une vidéo sous un dessin (`photo` + `mediaKind: video`, §6). Le post garde sa photo pour Instagram, sa
   vidéo pour Facebook, exactement comme aujourd'hui.
3. **Un mini-film.** Deux à quatre morceaux de la médiathèque bout à bout, rendus par la régie en un film neuf, versé
   dans la médiathèque avec ses étiquettes. C'est la boucle du §6 fermée : ce qui sort de la médiathèque y rentre.

### 9.3 Où ça se passe à l'écran

- **La médiathèque du Marketing** (`src/views/media/`, déjà capable de porter des vidéos : `kind`, `thumbnailUrl`, le
  filtre Vidéos) : sur la fiche d'une vidéo, une rangée **« En faire… »** — Un post · Une animation · Un morceau. Plus
  le filtre des trois étiquettes à côté de Photos / Vidéos / Tout.
- **La carte du post du siège** (`CarteSiege.tsx`, Photo | Animation | Film depuis le lot 2) : la source « Film » gagne
  **« Un film de la médiathèque »**, à côté de « Film au trait », « Vidéo écran magasin » et « Mon animation ». Avec
  elle, le choix de l'instant (une frise de vignettes) et « Sous l'animation » (le film en décor).
- **« Monter un mini-film »**, depuis la médiathèque : deux à quatre morceaux, leur ordre, la durée de chacun, le
  versement et ses étiquettes.

### 9.4 Ce que le Social n'a pas le droit de faire

Les règles du §7 valent ici sans retouche, et deux de plus :

- **Le produit n'est jamais dans le film.** Un film de la médiathèque est un décor : si une image de film montre un
  produit, elle ne sert pas de fond. C'est la règle qui protège l'apparence des produits — on ne la contourne pas en
  passant par la vidéo.
- **Rien ne part sans le clic.** Un post fait depuis la médiathèque suit le chemin d'aujourd'hui : il se programme, il
  passe « À valider » quand la règle le veut, et Sam valide un par un. La médiathèque ne publie pas.

### 9.5 Ce qui est déjà là, et ce qui manque

| Déjà là | Ce qu'il faut |
|---|---|
| La médiathèque porte les vidéos (`kind: video`, poster, filtre) | les trois étiquettes, leur filtre, la durée |
| La régie rend un MP4 d'un SVG animé (`/api/v1/rendus-svg`) et sait poser une vidéo sous un dessin | couper un morceau, monter deux à quatre morceaux, extraire l'image d'un instant |
| Le Social verse dans la médiathèque de TF Buddy (`socCmPubVerserTfb`, stories et films) | verser une image extraite, un morceau, un mini-film monté |
| Le moteur de visuel pose un fond, un trait, une photo, des textes | accepter une image de film comme fond |
| Le post animé part en MP4 sur Facebook et en photo sur Instagram | glisser le film sous le SVG |

---

## 10. Déposer un film, le morceler, le taguer, l'envoyer (01/01/2027)

> Sam : « Rajoute la possibilité de uploader une vidéo, de la morceler, la taguer et l'envoyer vers la médiathèque. »

Le §9 part d'un film **déjà dans la médiathèque**. Cette demande part d'un film **sur l'ordinateur de Sam** : une
vidéo d'agence, un rush de tournage, un film de téléphone. Quatre verbes, et ils forment une seule traversée.

Maquette (en attente de validation) : `marketing/app/docs/maquettes/deposer-un-film/` (avant / après, 8 images).

### 10.1 Ce qui existe déjà, et ce qui manque

| Le verbe | Aujourd'hui | Ce qui manque |
|---|---|---|
| **Uploader** | la médiathèque prend une vidéo par glisser-déposer (MP4, MOV, WebM, 45 Mo) ; sa durée et ses dimensions sont lues au dépôt (§9, lot 3) | le bouton dit « Importer des photos » ; l'assistant d'import refuse les vidéos (`IMAGE_TYPES`) ; une vidéo déposée arrive seule, sans suite |
| **Morceler** | « En faire… › Un morceau » coupe UN morceau (`POST /siege/films/morceaux`, la régie coupe) | les faire en lot, et voir où l'on coupe |
| **Taguer** | la fiche d'un média porte toutes ses familles d'étiquettes, dont `mouvement` | les poser sur plusieurs morceaux à la fois, et hériter de ce qui vaut pour le lot |
| **Envoyer** | `MediaTfbService::send()` verse dans la médiathèque de TF Buddy, par la forme acceptée le 12/12/2026 ; `marketing/bin/verser_medias.php` le fait pour des vidéos étiquetées | **aucun bouton** : un workflow GitHub ou un plan JSON écrit à la main. Sam ne peut pas le faire lui-même |

Rien n'est à réinventer : la coupe est à la régie, le versement est éprouvé. Ce qui manque est le **chemin** qui les
enfile.

### 10.2 L'écran : « Déposer un film », quatre étapes

La coquille est celle de l'assistant d'import des photos (`ImportAssistant.tsx`, classes `.imp__*`), que Sam connaît.
Quatre étapes au lieu de trois.

1. **Le film.** Un fichier, un seul. L'écran dit sa durée, ses dimensions, son poids, et la règle : *le film entier
   reste dans la médiathèque du Marketing ; ce sont ses morceaux qui partent chez TF Buddy.*
2. **Les morceaux.** Le film seconde par seconde (une image par seconde, faite par la régie), les morceaux marqués
   dessus, et sous la frise un tableau : ce qu'on voit, ici ça commence, ici ça finit, la durée. « + Un morceau de
   plus ». Un morceau dure 20 s au plus, comme aujourd'hui.
3. **Les étiquettes.** En haut ce qui vaut pour tout le lot (usage, mouvement, moment, saison, catégorie, boutique,
   étiquettes libres) ; en bas chaque morceau, son nom et son produit s'il en montre un. Sous chaque carte, la
   conséquence, en clair : *un morceau qui montre un produit sert à un post, pas de décor à un mini-film* (§9.4).
4. **L'envoi.** La régie coupe, les morceaux sont rangés ici, puis envoyés chez TF Buddy, chacun avec son résultat et
   son numéro. **Rien n'est publié.**

### 10.3 Les routes

Côté Social (`api/social/src/films.php`, à côté des routes du lot 3) :

| Route | Rôle |
|---|---|
| `POST /siege/films/depots` | le film déposé : il est rangé dans la médiathèque du Marketing (`mar_media`, sans mouvement : ce n'est pas un décor), et remis à la régie comme source à couper |
| `GET /siege/films/{media}/frise?pas=1` | une image par seconde, en JPEG base64, pour la frise de l'étape 2 ; prise à la demande, jamais gardée |
| `POST /siege/films/lots` | `{media, morceaux: [{de, a, nom, produits?}], commun: {usages, moment, saison, categorie, boutique, libres}, envoyer: true}` → les morceaux coupés par la régie, versés ici, puis envoyés chez TF Buddy ; rend ligne par ligne ce qui s'est passé |

Côté régie, rien de neuf : `POST /api/v1/films-trait/sources`, `…/morceaux` et `…/instants` font déjà le travail.
`…/instants` rend la frise si on lui demande plusieurs instants.

### 10.4 Ce que ça n'a pas le droit de faire

- **Le produit n'est jamais dans le film** (§9.4) : un morceau étiqueté produit est accepté et rangé, mais refusé comme
  morceau d'un mini-film, et l'écran le dit au moment où l'on pose l'étiquette, pas après.
- **Rien ne part sans le clic** : cet écran range et verse dans une médiathèque. Il ne publie pas, il ne programme
  pas, il ne touche à aucun réseau.
- **Jamais le champ `cutout`** dans l'envoi à TF Buddy : seule cause du `MEDIA_INVALID` de décembre 2026.
- **Jamais un lien signé gardé** : un lien de TF Buddy vaut 15 minutes ; ce qui est gardé est le lien stable.

### 10.5 Ce qui reste à trancher avec Sam

- **La taille.** 45 Mo par vidéo ici aujourd'hui ; un rush d'agence dépasse souvent. Monter la limite du dépôt (le
  fichier reste sur notre serveur) ? Chez TF Buddy la borne reste 40 Mo pour ce qui part.
- **L'envoi immédiat ou différé.** Le bouton envoie chez TF Buddy dans la foulée (ce que montre la maquette), ou il
  range ici et l'envoi suit la file habituelle.
- **Le son.** Les morceaux gardent le son du film, ou partent muets comme les films des écrans.
