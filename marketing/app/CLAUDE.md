# CLAUDE.md — marketing/app/ (l'application Marketing · L'Atelier By)

Back-office marketing du réseau de franchise. PHP 8.3 + MySQL 8 côté API,
Vite 7 + React 19 + TypeScript strict côté écran. Interface en français.

**Où l'on est** (09/12/2026) : cette application avait son dépôt (`samsam2703MFC/marketing`) ; elle vit maintenant
dans `consultant_BO`, sous `marketing/app/`, avec son historique. Lire d'abord le `CLAUDE.md` de la racine et celui
de `marketing/` (le marketing du cockpit, à côté). Les chemins de ce fichier (`api/`, `db/`, `src/`, `signage/`…)
partent de `marketing/app/` ; les documents communs (`docs/API_STANDARD.md`, `docs/PORTAILS.md`, le registre) sont
ceux de la racine du dépôt.

- **Deux exécutions, un domaine** : `marketing/src` et `marketing/public` sont servis par le cockpit (PHP sans
  framework, `shared/`) ; `marketing/app/` est construite (Vite) et livrée à part, vers `/var/www/html/marketing`
  (`/var/www/social` pour l'API Social). Elles ne se chargent jamais ensemble et ne
  partagent aucun fichier PHP : le cockpit parle à l'application par son API (`mar_api_url`), jamais par ses tables.
- **CI et livraison** : `.github/workflows/marketing-*.yml` (détail : `ci/README.md`). Les tests tournent sur une
  pull request qui touche `marketing/app/`. La mise en ligne suit la règle du dépôt (`shared/CLAUDE.md`) : PR fusionnée
  dans la branche par défaut avec une ligne ajoutée à `marketing/app/deploy.trigger`, puis avance rapide de la branche
  de déploiement. Le cockpit n'emporte pas ce dossier sur son serveur.
- **Clés** : `erp_cles`, par l'accesseur de chaque exécution et lui seul — `api/src/Support/Keys.php` (API),
  `api/social/src/cles.php` (API Social) ; aucune autre requête SQL sur `erp_cles`
  (`php shared/bin/tests_cles_acces.php`, bloquant dans la CI du Marketing). Les lignes `mar.{module}.{nom}` y restent chiffrées (clé
  maîtresse hors base) ; les clés `commun` sont en clair, comme pour le cockpit.

- Le module vit **dans la base de l'ERP** et n'y crée que des tables préfixées
  `mar_`. Il **lit** les tables de l'ERP, il ne les crée, ne les modifie et ne
  les supprime jamais — ni en migration, ni en test, ni pour se dépanner.
- Pas de données inventées : ni jeu de démonstration, ni table imitée, ni
  fixture façonnée pour faire passer un écran. Quand une donnée manque pour
  vérifier quelque chose, on la demande.
- Le module se déplace avec ses réglages : un réglage va dans `mar_variable`, un
  secret dans **`erp_cles`**, la table des clés commune à tout l'ERP (7 nov. 2026 ; ligne
  `mar.{module}.{nom}`, portail `mar`, valeur chiffrée), lus par `Config::get` et
  `Keys::get`. Les clés `commun` (Meta, jeton de service `erp_jeton_service`…) s'y lisent
  par leur nom. Aucune table d'un autre portail n'est lue : on passe par son API. Seuls
  l'accès à la base, la clé maîtresse et l'identité de développement restent dans
  l'environnement. Pas de nouvelle variable d'environnement pour le reste.
- Les migrations vivent dans `db/migrations/`, rejouées deux fois en CI. Les
  fichiers dont le nom contient `_vues` sont **rejoués à chaque passage** : une
  vue n'a donc qu'une seule définition, et elle est dans un fichier `_vues`.
- **Social & Ads est fusionné dans le Marketing** (06/11/2026, le dossier `social/` et le dépôt `social` n'existent
  plus) : ses écrans sont des vues React (`src/views/social/`, routes `social-*`), l'espace boutique des
  franchisés est une seconde application (`franchise/index.html`, `src/views/franchise/`, servie sous
  `/marketing/franchise/`), son API PHP vit dans `api/social/` (recette `api/social/bin/tests.php`, jobs
  « Recette API Social » et « Déploiement API Social » de `marketing-ci.yml`, servie sous `/marketing/social/api/v1/social`).
  Les anciennes adresses (`/social`, `/social_franchisee`, `SA ….dc.html`) restent servies en renvois : Meta,
  les QR codes et l'ERP les appellent encore.
  La réorganisation en domaines et le registre des tables : `docs/PORTAILS.md` de la racine (la copie
  `marketing/app/docs/PORTAILS.md` est l'état du dépôt marketing au 09/12/2026, gardée pour son avancement détaillé).
- **Le signage (régie d'affichage) n'est pas ici** : entré dans le Marketing le 20/11/2026, il en est sorti le
  09/12/2026 pour le dossier `signage/` à la racine de `consultant_BO` (lire `signage/CLAUDE.md` ; livraison
  `.github/workflows/deploy-signage.yml`). Toute modification de la régie se fait là-bas ; ses tables gardent le
  préfixe **`mar_sig_`**. L'application ne lui parle que par HTTP : « Marketing en magasin » l'affiche dans un cadre
  (`VITE_SIGNAGE_BASE`, `/signage/` par défaut), et la régie lit la route de session du module
  (`/api/v1/marketing/session`) pour s'ouvrir sans second mot de passe — ne pas changer cette route sans la régie.
- **Le sélecteur des portails** (12/12/2026, Sam : « manque drop list », maquette `docs/maquettes/selecteur-portails/`) :
  à la place de « Retour à l'ERP » en tête du rail, `src/components/Portails.tsx` (copie de celui du Recrutement, même
  CSS dans `src/styles/global.css`). Il n'apparaît que pour une session ouverte par le ticket du cockpit : le cockpit
  rend avec le ticket les portails permis au compte et l'adresse de son « aller », la session les garde
  (`Session::portails`), `GET …/session` les rend (`portails`, chaque lien par `…/acces/aller?vers=<portail>` du
  cockpit, qui rouvre le portail sans reconnexion). Une connexion par l'ERP n'en a pas.
- **Publication FB / IG par le community manager** (18/12/2026, maquette `docs/maquettes/publication-agent-cm/`, spec
  `docs/superpowers/specs/2026-12-18-publication-fb-ig-agent-cm-design.md` de la racine) : l'agent MET-26 de Troop pose
  une question à la fois (`PanneauCm.tsx`, API `api/social/src/cmpublication.php`, routes `…/siege/publications/…`),
  depuis le calendrier, l'assistant campagne ou la régie (« Publier en story », par `storeName`). Le franchiseur valide
  (`ValidationCm.tsx`, `mar_sa_validation`, échéance = l'heure de publication) ; rien ne part sans approbation
  (garde de `socRunQueue`). La story est rendue par la régie (1080 × 1920), puis versée par le Social dans la
  médiathèque de TF Buddy (compte admin ; Sam : « ovh n'existe pas, tout est via la médiathèque, api tfbuddy ») : le post
  garde `storyTfbId`, les écrans la lisent par `…/siege/publications/medias/{id}/video|apercu` (renvoi vers un lien signé
  15 min) et Meta reçoit un lien signé demandé à la publication. Relevés J+1 / J+7 (`mar_sa_releve`, tâche `cm` du cron). Lot 1 : story seulement, sans boost.
- **Le film au trait d'un magasin, publié en story** (01/01/2027, lot 2 de la spec
  `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md` de la racine) : « Film au trait »
  s'ajoute aux sources d'une publication (`SOC_CMPUB_SOURCES`, `film_trait`), à côté de « Vidéo écran magasin » et de
  « Mon animation ». Le magasin fait son film chez Troop (la régie le rend) et le remet au réseau au clic du franchisé :
  `POST /integration/franchise/films` (`sfAbFilm` de `api/social/src/agentboutique.php`, jeton de service, gate
  « Avec Trooper ») — la vidéo reçue n'est qu'une ADRESSE de la régie (`socCmPubRenduRegie` en tire le numéro du rendu),
  le MP4 est repris **chez la régie** et versé dans la médiathèque de TF Buddy, et la story part « À valider » avec sa
  validation du franchiseur (`mar_sa_validation`), exactement comme celles du siège : `socCmPubStoryPost` et
  `socCmPubValidationDemander` (extraits de `socCmPubSoumettre`) servent les deux. Facebook seul (Instagram reste au
  siège), sans boost, rien dans la file : c'est l'approbation qui l'y met. La clé `film:<n° chez Troop>` est gardée dans
  `post.filmCle` : jamais deux stories pour le même film. Le jour est le premier que le calendrier du réseau ouvre à ce
  magasin, à l'heure du réseau. Côté magasin : `panel/CLAUDE.md` › « Le film au trait du magasin ».
- **La carte du post : textes, place du texte, photo ou animation** (18/12/2026, maquette
  `docs/maquettes/carte-post-textes-animation/`, spec `docs/superpowers/specs/2026-12-18-carte-post-textes-positions-animation-design.md`
  de la racine) : dans `CarteSiege.tsx` (siège et magasin), les quatre textes du visuel (`textes` de la proposition,
  **par magasin** : l'adresse et les heures sont les siennes ; au magasin, un texte changé passe le post « À valider »),
  la place du texte sur La vitrine (`position` haut | gauche | bas, `SOC_VA_POSITIONS` de `visuel_affiche.php`) et
  Photo | Animation (`anime` : entree, zoom, prix, defile ; `api/social/src/anime.php`). Le moteur rend le SVG animé par
  CSS (polices et photos incluses) ; à la programmation il est rangé (`uploads/anime/`, `post.anime`), la régie en fait
  un MP4 1080 × 1350 (route interne `/signage/api/v1/rendus-svg`, depuis ce serveur seulement), le Social le verse dans
  la médiathèque de TF Buddy (catégorie « Posts animés ») jusqu'à 36 h avant (tâche `cm` du cron) et Facebook le reçoit
  par `/{page}/videos` (lien signé). Instagram garde la photo ; sans vidéo à l'heure (150 s d'attente, trois rendus
  manqués), le post part en photo et `anime.erreur` dit pourquoi.
- **Les mouvements de la médiathèque, et ce que le Social en fait** (01/01/2027, demandes de Sam : « récupérer des
  morceaux de film dans la médiathèque et des illustrations dynamiques dans la médiathèque » et « générer dans le
  social des posts et des animations et des mini-films en fonction des films de la médiathèque » ; spec
  `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md` de la racine, §9, lot 3) :
  - **La médiathèque sait ce qui bouge** : une famille d'étiquettes `mouvement` (`mini-film`, `illustration-animee`,
    `morceau`, `image-de-film`, **un seul à la fois**), la durée LUE DANS LE FICHIER au dépôt (`MediaStore::videoInfo`,
    un lecteur ISO BMFF sans ffmpeg ; `php api/bin/mesurer-videos.php` rattrape les vidéos d'avant) et, pour ce qui
    sort d'un autre média, son origine (`origin_media_id`, `clip_from_ms`, `clip_to_ms`). Migration
    `db/migrations/067_mediatheque_mouvements.sql`. L'écran : un filtre « Mouvement » (et « Tout ce qui bouge »), la
    durée sur la vignette, la ligne « Mouvement » des étiquettes, et « En faire… » sur la fiche d'une vidéo
    (`src/views/media/EnFaire.tsx`) — une image du film, un morceau, un mini-film.
  - **Trois sorties dans le Social, et pas une de plus** (`api/social/src/films.php`, routes `/siege/films…` ; le
    client `src/lib/social/api-films.ts`, et nulle part ailleurs) : un POST (l'image d'un instant devient le fond du
    visuel, versée une fois en photo `image-de-film` — on ne la refabrique pas à chaque aperçu), une ANIMATION (le
    film glisse SOUS le SVG animé, la régie le met dessous au rendu ; le post garde sa photo pour Instagram et sa
    vidéo pour Facebook), un MINI-FILM (2 à 4 morceaux bout à bout, 5 s au plus, rendus par la régie et reversés).
    La carte du post porte `fondFilm` (`CarteSiege.tsx`, ligne « Le fond »). Captures des écrans LIVRÉS, avant et
    après, prises le 02/01/2027 : `docs/maquettes/films-mediatheque-social/` — « Créer un post » (images 12 à 19) et
    « Monter un mini-film », le panneau « En faire… » de la fiche d'une vidéo (images 20 à 29, les deux gardes
    comprises : quatre morceaux et cinq secondes à l'écran, le produit refusé en 422 par l'API).
  - **Le produit n'est jamais dans le film** (§9.4) : un montage dont un morceau porte une étiquette `produit` est
    refusé en 422, avec la phrase qui le dit ; le reste est dit à l'écran, parce qu'aucun serveur ne voit ce qu'une
    image montre. Le produit se pose par-dessus, en VRAIE photo (règle du 27/12/2026). **Rien ne part sans le clic** :
    ces routes fabriquent et rangent, elles ne publient pas.
  - La coupe, le montage et l'extraction d'un instant sont faits par la RÉGIE (`signage/`, routes internes
    `/api/v1/films-trait/…`) : il n'y a pas de second moteur vidéo ici. Registre : `docs/API_REGISTRY.md`.
  - **Déposer un film, le morceler, le taguer, l'envoyer** (01/01/2027, Sam : « Rajoute la possibilité de uploader
    une vidéo, de la morceler, la taguer et l'envoyer vers la médiathèque » ; spec §10, maquette
    `docs/maquettes/deposer-un-film/`, qui tient aussi les captures de l'écran LIVRÉ, avant et après, prises le
    02/01/2027) : un bouton « Déposer un film » dans la médiathèque ouvre un assistant à quatre
    étapes (`src/views/media/DeposerFilm.tsx`, la coquille `.imp__*` de l'assistant d'import) — **Le film · Les
    morceaux · Les étiquettes · L'envoi**. Le film entier est rangé SANS mouvement (il n'est ni mini-film ni
    morceau) et remis à la régie comme source (`POST /siege/films/depots`) ; la frise d'une image par seconde
    (`GET /siege/films/{media}/frise`) sert à choisir les bornes ; le lot coupe, tague, range et envoie en une fois
    (`POST /siege/films/lots`), chaque morceau rendant sa ligne — **un refus n'arrête pas les autres**. L'envoi chez
    TF Buddy se fait par `POST /api/v1/marketing/media-assets/{id}/tfbuddy` (`MediaTfbService::pushOne`), la forme qui
    passe depuis le 12/12/2026 ; un refus de TF Buddy est une réponse, pas une panne, et l'écran la montre.
    « Il montre » liste les produits du WEBSHOP, pas une case à cocher : c'est le seul vocabulaire que la médiathèque
    accepte, et sans lui la garde du mini-film (§9.4) n'aurait rien à lire.
  - **La taille d'un film déposé suit le serveur** : `MediaStore::videoMaxBytes()` prend le plus grand des 45 Mio
    historiques et de ce que `post_max_size` accepte, moins une marge. C'est PHP qui refuse un corps trop gros avant
    que le code le voie : pour des films plus lourds on relève `post_max_size` et `memory_limit` dans la configuration
    PHP du serveur, et la médiathèque suit toute seule. TF Buddy, lui, plafonne un fichier à 40 Mo : ce sont les
    morceaux qui partent, pas le film entier.
- **Les campagnes publicitaires montées depuis le module** (01/01/2027, maquettes
  `docs/maquettes/assistant-campagnes-pub/` et `docs/maquettes/agent-marketing-campagnes-pub/`, spec
  `docs/superpowers/specs/2027-01-01-campagnes-pub-agent-cm-design.md` de la racine) : trois chemins à l'étape 1 de
  « Nouvelle publicité » — reprendre une campagne (même une de l'agence, relue chez Meta : `api/social/src/pubreprise.php`),
  la copier telle quelle (duplication native Meta, en pause), ou **partir d'une idée avec l'agent**
  (`api/social/src/pubagent.php`, `src/views/social/PanneauMktPub.tsx`) : sept questions, une à la fois, puis la
  campagne créée **en pause** chez Meta par le chemin de l'assistant (`socAdCreate`, contrôles `socPubControles`,
  `spec.parAgent = MET-22`). **Le siège seul.** Qui parle : le **Spécialiste marketing, MET‑22** — « le marketing
  décide quoi, quand et combien » (Sam, 01/01/2027, corrigeant le lot d'abord codé pour MET‑26) ; le **Community
  manager, MET‑26**, garde les posts, les stories et les visuels au design system, et c'est à lui que l'agent passe
  la main à l'étape 4 quand il n'y a pas de publication à reprendre.
- **« Se connecter avec mon téléphone »** (18/12/2026, maquette `docs/maquettes/passage-portails/`) : sans session,
  `GET …/session` rend `connexion_commune` (l'« aller » du cockpit vers le Marketing, tiré de `pil_api_url` ; null sans
  adresse publiée) et `LoginView` en fait l'action principale, bordeaux ; le compte de l'ERP passe dessous, en blanc.
  L'« aller » mène à la connexion commune (SMS) puis revient avec `?erp_ticket=` ; déjà connecté au cockpit, un clic.
- La suite `api/tests/smoke.php` doit passer deux fois de suite sur la même
  base : un test qui laisse une trace n'est vrai qu'une fois.

## Règles API (normatives)

Toute API de ce repo suit `docs/API_STANDARD.md` (racine du dépôt). Avant d'écrire ou de modifier une route,
lis ce document et applique la checklist §19. Rappels non négociables :

1. Chemin : `{API_BASE_URL}/api/v1/{app}/{domaine}/{ressource}` — app ∈ consultant | franchise |
   erp | pwa | integration | public | admin. Ressource en kebab-case pluriel, pas de verbe.
2. `API_BASE_URL` vient TOUJOURS de la configuration (env ou /config.json). Aucune URL en dur.
   Un seul client HTTP par front, avec interceptors auth/refresh/erreurs.
3. Aucun accès direct à la base depuis un front, une PWA, un script ou un autre repo.
   Si une donnée manque, on crée l'API — on n'ouvre pas la DB.
4. Réponse : `{ "success": true, "data": ..., "meta": {...} }`. Erreur :
   `{ "success": false, "error": { "code", "message", "details": [] }, "meta": {...} }`.
   Le code HTTP fait foi. Codes d'erreur en SCREAMING_SNAKE, catalogue au §7.2.
5. Auth : JWT RS256, access 15 min en `Authorization: Bearer`, refresh opaque 30 j avec
   rotation et détection de réutilisation. `aud` du token == segment `{app}` de l'URL.
6. Autorisation par scope `{ressource}:{action}`, deny-by-default. Le tenant
   (franchiseId/shopIds) est lu DANS LE TOKEN, jamais dans le corps ou la query, et le
   filtrage est appliqué dans la couche repository.
7. Toute collection est paginée (`page`, `perPage` max 100), triable (`sort`) et filtrable
   (`filter[champ][op]`) sur liste blanche.
8. Dates ISO 8601 UTC, montants en centimes + devise, téléphones E.164, JSON camelCase,
   DB snake_case.
9. Couches : routes → controllers (HTTP only) → services (métier) → repositories (seul
   endroit avec du SQL). Validation d'entrée stricte par schéma, sérialisation de sortie explicite.
10. Médias sur Cloudflare R2 via URL présignée ; l'API renvoie une URL R2 absolue.
11. OpenAPI mis à jour avant le code + entrée dans docs/API_REGISTRY.md.
12. Tests obligatoires : 200, 401, 403, isolation tenant, 422, 404, pagination, idempotence.

Si une règle bloque la livraison, ne la contourne pas : signale l'écart et propose une
évolution du standard.

### État de ce dépôt vis-à-vis du standard

Ce module est **antérieur au standard v1.0** et n'y est pas encore conforme.
L'inventaire complet et les écarts, règle par règle, sont dans
`docs/API_REGISTRY.md`. En résumé, et parce que cela décide de ce qu'on a le
droit de faire aujourd'hui :

- Les règles de **sécurité** du standard sont tenues (fermeture par défaut,
  périmètre lu côté serveur et appliqué dans les dépôts, isolation testée) — par
  un mécanisme différent du JWT : l'identité vient d'une connexion par les
  identifiants de l'ERP (cookie de session signé), ou d'un jeton de service pour
  les autres modules du serveur.
- Les écarts restants sont de **forme** : préfixe sans segment `{app}`, absence
  d'enveloppe `{success, data, meta}`, erreurs sans code machine, `snake_case`,
  collections non paginées.

Conséquence pratique, tirée du §20 (« ne jamais casser un endpoint en production
pour une question de style ») :

- **Une route nouvelle** se conforme au standard autant que le permet la
  cohabitation avec l'existant, et l'écart résiduel est noté au registre.
- **Une route existante** ne change ni de chemin, ni d'enveloppe, ni de casse
  sans passer par `v2` et une fenêtre de dépréciation. Le front en dépend, et
  une bascule partielle casserait des écrans sans rien améliorer.
- La bascule `v2` est un chantier à décider explicitement, pas un effet de bord
  d'une autre tâche.
