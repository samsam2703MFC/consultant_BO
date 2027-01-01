# CLAUDE.md — signage/ (régie d'affichage des écrans des magasins · tables `mar_sig_`)

Lire aussi le `CLAUDE.md` de la racine. Le détail du fonctionnement est dans `README.md` de ce dossier.

- **Ce dossier** (ajouté le 09/12/2026, demande de Sam : « transfère repo signage dans le repo consultant_BO sous le
  dossier signage ») : la régie d'affichage, « Marketing en magasin ». Elle a eu son dépôt (`signage`, arrêté le
  20/11/2026), puis le dossier `signage/` du dépôt `marketing` ; l'historique des deux est repris ici.
- **Ce n'est pas du PHP** : Node.js ≥ 22.5 (`node:http`, `node:sqlite`), front Preact + HTM embarqué, aucun build.
  `signage` n'est pas dans `DEPOT_DOMAINES` et son `public/` n'entre pas dans le site assemblé
  (`shared/bin/assembler_public.php`) : c'est le service Node qui le sert.
- **Tables** : `mar_sig_*`, dans la base SQLite de la régie (`data/signage.db` sur le serveur) et sa copie MariaDB
  (`server/mirror.js`). Le préfixe reste celui du Marketing : on ne le renomme pas en changeant de dépôt
  (`server/prefixe.js` le pose au démarrage, `deploy/prefixe.mjs` sait revenir en arrière).
- **En ligne** : service systemd `signage`, `/var/www/signage`, derrière Apache à `/signage/` (et `/film`, les
  adresses des écrans). Secrets du serveur dans `/etc/signage/signage.env` ; un secret absent du dépôt garde la valeur
  du serveur.
- **Livraison** : `.github/workflows/deploy-signage.yml`, sur la branche de déploiement, dès que `signage/**` change —
  donc par l'avance rapide habituelle, sans ligne dans `shared/deploy.trigger`. Les fichiers déposés
  (`public/media`, `public/surprise`, `public/anim`) et `data/` ne sont jamais touchés par la copie.
- **Avec le module Marketing** (dépôt `marketing`) : par HTTP seulement. Le module affiche la régie dans un cadre
  (`VITE_SIGNAGE_BASE`, `/signage/` par défaut) ; la régie lui demande qui est connecté par sa route de session
  (`server/marketing-sso.js`). Aucun fichier de l'un n'est lu par l'autre.
- **Stories Facebook / Instagram** (18/12/2026, publication par le community manager du Marketing) : la régie
  rend un film à scènes en 1080 × 1920, MP4 H.264 (`server/story-render.js`, page `public/render-story.html`,
  table `mar_sig_story_render`), par `playwright-core` (Chromium dans `/opt/signage-chromium`,
  `PLAYWRIGHT_BROWSERS_PATH` de l'unité ; `SIG_CHROMIUM_PATH` pour un autre binaire) et ffmpeg (4 Mbit/s au plus : 30 Mo pour
  60 s), gardé sur le serveur (`data/stories/`, servi à `/signage/stories/<id>.mp4|jpg`) : le Social l'y reprend et le
  verse dans la médiathèque de TF Buddy (pas d'OVH, 18/12/2026). Routes `/api/v1/story-*`, ouvertes aussi à la session du Marketing. Format Story de l'éditeur et
  « Publier en story » : messages `regie:publier-story` / `regie:animation-prete` au Marketing
  (`public/js/story-link.js`). Détail : `README.md`.
- **Posts animés du Social** (18/12/2026) : `POST /api/v1/rendus-svg {svg, duree, largeur, hauteur}` → 202,
  `GET /api/v1/rendus-svg/<id>` : un SVG animé par CSS rejoué image par image (`currentTime`) et rendu en MP4 par la même
  file et les mêmes fichiers que les stories (`film_id` « svg »). Route **interne** : seulement depuis ce serveur, sans
  Apache (`X-Forwarded-For`, `X-Forwarded-Host`, `Forwarded` : 403). Détail : `README.md`.
- **Les films au trait** (01/01/2027, Sam : « les illustrations animées comme dans Red Bull » ; spec
  `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`, lot 1) : un quatrième genre de calque,
  `trait` (`public/js/scenes.js`, `drawTrait`) — un dessin au trait de la marque dont le PNG ne sert que de MASQUE
  (son alpha porte la ligne) : `color` le recolore, le geste `trace` le fait apparaître comme sous un crayon
  (`TRACE_DUR`, un biseau qui descend), `bouillon` le fait trembler comme un dessin animé à la main (`BOUILLON`).
  Dans l'éditeur : bouton « ＋ Trait », ses réglages (geste, durée, couleur, taille, place) ; dans la timeline, `✎`.
  La manuscrite est **Playwrite NZ** (`public/fonts/PlaywriteNZ-400.woff2`, SIL OFL), avec le « 1 » de Playwrite DE VA
  greffé par un `unicode-range: U+0031` qui SUIT la règle NZ dans `public/css/base.css` (l'ordre décide) ; la famille
  `'Playwrite DEVA'` reste en repli pour les films d'avant.
  **Routes internes** (comme `rendus-svg` : seulement depuis ce serveur, 403 derrière Apache) : `GET
  /api/v1/films-trait/traits` (les dessins que la régie sert), `POST /api/v1/films-trait/apercus {scenes, instants?,
  largeur?}` (des JPEG en base64, un par scène à 75 % d'elle : l'agent REGARDE son film avant de le faire rendre),
  `POST /api/v1/films-trait {scenes, nom}` → 202 et `GET /api/v1/films-trait/<id>` (la file et les fichiers des
  stories, `film_id` « trait »). Le client : `trooper/src/film.php`.
  **La version légère pour Facebook** (règle de Sam) : tout rendu marqué `leger` sort aussi en
  `<id>-leger.mp4` — 720 × 1280, H.264 Main 3.1, CRF 24, son muet AAC 44,1 kHz, `+faststart` —, gardée dans la colonne
  `url_leger` de `mar_sig_story_render` (jamais déduite du nom : si ffmpeg échoue, le rendu principal reste bon et
  l'adresse n'est pas annoncée).
- **Couper, monter, extraire, et le fond d'un post animé** (01/01/2027, lot 3 de la même spec) : quatre routes
  **internes** de plus (`server/story-render.js`, `server/api.js`) — `POST /api/v1/films-trait/sources` (une vidéo à
  travailler, 200 Mo au plus, gardée 24 h puis purgée), `POST …/morceaux` (un extrait, réencodé, jamais `-c copy`),
  `POST …/montages` (2 à 4 morceaux bout à bout ; ce qui manque au format est comblé en **CRÈME**, jamais en noir) et
  `POST …/instants` (l'image d'une seconde, en JPEG). `POST /api/v1/rendus-svg` accepte en plus `fond` : la source
  d'une vidéo que ffmpeg passe SOUS le dessin (le SVG est rendu sur fond transparent, `omitBackground`). Le Social
  s'en sert pour les trois sorties de la médiathèque (`marketing/app/CLAUDE.md`).
  **La frise** (01/01/2027, §10) : `POST /api/v1/films-trait/frises {source, duree, pas?, largeur?}` rend une image
  toutes les N secondes (40 au plus), prise au MILIEU de chaque tranche — à 0 s on tombe souvent sur un fondu
  d'ouverture. Une durée déclarée plus longue que le film ne fait pas tout échouer : la frise s'arrête à la fin et
  rend ce qu'elle a vu. **Le son** : une coupe garde celui du film dont elle sort (`-map 0:a?` — le « ? » laisse
  passer un film muet sans rien inventer) ; un montage reste muet, ses morceaux venant de films différents. Une
  source monte à **200 Mo** : la borne est celle de PHP côté Marketing, pas celle de la régie.
- **Le tiroir « Médiathèque » a une cinquième source** : l'onglet « Mini-films » (`public/js/film-editor.js`), les
  mouvements de la médiathèque du Marketing (`GET /film-media/marketing?mouvement=…`) — des DÉCORS qui se posent sous
  le trait, jamais un produit.
- **« Créer un mini-film »** (maquette validée `docs/maquettes/films-au-trait/8-creer-mini-film.png`,
  `server/minifilm.js`) : un motif, un fond, une durée, et **la consigne est écrite par la régie**, jamais tapée —
  quoi qu'on choisisse, elle se termine par « Aucun objet, aucune personne, aucun texte, aucun logo. » C'est là qu'est
  la garantie. Routes de la session : `GET /api/v1/minifilms/reglages`, `POST /api/v1/minifilms/consigne`.
- **La génération du décor** (01/01/2027, lot 4 de la même spec ; Sam : « Code le je mettrai la clé ») :
  `server/higgsfield.js` appelle Higgsfield, et lui seul. **Le contrat HTTP est celui du SDK officiel**
  `@higgsfield/client` (npm), pas une supposition : base `https://api.higgsfield.ai`, deux en-têtes `hf-api-key` et
  `hf-secret`, dépôt d'une image par `POST /files/generate-upload-url` puis `PUT`, génération par
  `POST <point d'entrée> {params}` → `{id, jobs}`, suivi par `GET /v1/job-sets/<id>`, résultat dans
  `job.results.raw.url` ; 401 = clé, 403 = crédits, 422/400 = demande.
  **LA CLÉ EST DANS L'ENVIRONNEMENT DU SERVICE**, `/etc/signage/signage.env` : `SIG_HIGGSFIELD_KEY`, au format
  `<api_key_id>:<secret>` (celui de la CLI officielle). Pas dans `erp_cles` comme le dit la spec : la régie est du
  Node, et une requête Node sur `erp_cles` casserait `php shared/bin/tests_cles_acces.php`. Sans la clé, `hfPret()`
  est faux, `minifilmEtat().ouvert` aussi, et la route répond 503 en disant ce qui manque — elle n'essaie pas.
  **Le décor seulement** : la première image est un APLAT de la charte fait par la régie (ffmpeg, `color=`), jamais
  le noir ; la consigne est RÉÉCRITE côté serveur à partir des choix (`minifilmDemande`), avec sa clause, parce
  qu'une consigne venue du navigateur peut l'avoir perdue ; `enhance_prompt: false`, pour que le modèle ne la
  réécrive pas. Le MP4 rejoint la file et les fichiers des stories (`film_id` « decor »), **et il doit se LIRE** :
  un fichier tronqué garde sa boîte `ftyp`, donc ffmpeg le décode une fois avant qu'on l'appelle un décor.
  Routes de la session (admin : un compte magasin ou agence est refusé avant) : `POST /api/v1/minifilms` → 202,
  `GET /api/v1/minifilms/<id>`. Le décor posé entre dans la médiathèque de la régie
  (`POST /film-media/import {source:'decor'}`) : il doit SERVIR PLUSIEURS FOIS.
  Le solde reste celui qu'on a RELEVÉ, avec son jour (réglages `minifilm_solde`, `minifilm_solde_le` ; 0,08 crédit
  le 01/01/2027) : il PRÉVIENT, il n'interdit pas — c'est Higgsfield qui tranche, par un 403 que l'écran répète.
  **Ce qui n'est pas fait** : la reprise vidéo → vidéo (`video_extend`, Genjutsu) ; le SDK public n'en publie pas le
  point d'entrée, et on n'en invente pas. Le point d'entrée du décor est un réglage (`minifilm_endpoint`, défaut
  `/v1/image2video/dop`), changeable sans livraison le jour où Higgsfield en ajoute.
- **Tests** : `npm ci && npm test` (115 contrôles, sur une base locale jetable) ; `npm run test:live` contre le
  serveur après livraison.
