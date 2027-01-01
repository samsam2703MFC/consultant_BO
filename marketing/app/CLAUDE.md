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
- **Un post par ligne, FR et NL** (18/12/2026, maquette `docs/maquettes/posts-en-lignes-fr-nl/`) : au siège, Créer un
  post › Trooper range chaque post sur une ligne, une vignette par langue (`langues` de `…/siege/assistant/apercu`,
  `BlocLangue` de `CarteSiege.tsx`) avec son texte et les textes de son visuel, rangés **par langue** (`textes.fr`,
  `textes.nl`, pour tous les magasins de la langue ; ceux d'un magasin les complètent). Plus d'onglets par magasin ; le
  post Instagram de chaque magasin se choisit sous « Instagram · son propre post ». L'heure est en 24 h partout
  (`src/components/Heure24.tsx` : une liste « HH:MM », pas le champ natif qui suit la langue du système).
- **Composer son animation, Mes animations** (19/12/2026, Sam : « développer plus les possibilités d'animations » ; « Oui
  code it ») : sur la carte, « Composer… » choisit le mouvement du texte, de la photo et du prix, une ambiance (neige,
  étoiles dorées, confettis, cœurs, reflet) et la durée (6, 8, 10 s) ; `anime` vaut alors `c:texte.photo.prix.ambiance.duree`
  (`SOC_ANIME_COMPO`, `socAnimeCssCompo`, `socAnimeAmbiance` de `api/social/src/anime.php` ; ambiance tirée toujours
  pareil, le SVG rangé ne change pas). Le siège l'enregistre sous un nom (« Mes animations », réglage `animations_reseau`,
  routes `…/siege/assistant/animations`, `m-<8 hex>`) ; les magasins la choisissent, sans composer ni retirer.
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
