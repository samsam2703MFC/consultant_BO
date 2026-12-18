# Publication Facebook et Instagram par le community manager — plan de développement

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** une story Facebook / Instagram se prépare avec le community manager (une question à la fois), part d'une vidéo
écran ou d'une animation créée dans l'éditeur de film, est validée par le franchiseur, publiée par la file du Social, puis
relevée à J+1 et J+7.

**Architecture:** le Social (`marketing/app/api/social`, PHP) garde la conversation, la validation, la publication et les
relevés : trois tables `mar_sa_` de plus, un moteur de questions déterministe dans un nouveau fichier. La régie
(`signage/`, Node) rend la story : la scène de l'éditeur de film rejouée en 1080 × 1920 dans un Chromium sans écran, image
par image, en MP4 H.264 par ffmpeg, rangé sur OVH S3. Les deux ne se parlent que par HTTP (le navigateur appelle la régie
avec la session du Marketing, comme `server/marketing-sso.js` le fait déjà) ; l'URL du MP4 entre dans le post.

**Tech Stack:** PHP 8.3 + MySQL 8 (API Social), React 19 + TypeScript (Marketing), Node ≥ 22.5 + Preact/HTM + SQLite
(régie), `playwright-core` + Chromium + ffmpeg (rendu), Graph API Meta.

**Spec:** `docs/superpowers/specs/2026-12-18-publication-fb-ig-agent-cm-design.md` ; maquette validée par Sam le
18/12/2026 (« Coder la maquette ») : `marketing/app/docs/maquettes/publication-agent-cm/` (LISEZMOI, écrans a1 à a9).

## Global Constraints

- Tables du Social : préfixe `mar_sa_`, créées dans `api/social/src/schema.php` (`socInstall`, `CREATE TABLE IF NOT
  EXISTS`), ajoutées à `SOC_TABLES`. Tables de la régie : `mar_sig_`, dans `signage/server/db.js`.
- Aucune table d'un autre portail n'est lue ; Marketing ↔ régie par HTTP seulement. Aucune donnée inventée (ni prix, ni
  texte d'offre, ni vidéo) : ce qui manque est demandé ou dit.
- Clés : `erp_cles` par `api/social/src/cles.php` seul ; S3 de la régie par `server/s3.js` (`s3Config`).
- Rien ne part chez Meta et rien n'est payé sans validation `approuvee` ; refus ou expiration (échéance = heure de
  publication prévue) : rien publié, rien payé.
- La validation ne vaut que pour les publications de cet agent (`mar_sa_content.data.origine = 'cm'`) ; l'espace boutique
  ne change pas. Instagram : siège seulement (règle du 17/12/2026).
- Story : 1080 × 1920, MP4 H.264, 30 images/s, `yuv420p`, `+faststart`. Bandes réservées : 250 px en haut, 300 px en bas.
- Boost proposé : Non / 20 € / 50 € / Autre ; il suit la décision de la story.
- Écrans : rectangles aux coins arrondis (jamais de pilules), pas de badges, pas de bande de couleur au bord d'une carte,
  l'état dit par la couleur du texte ; seul le community manager de Troop (MET-26, portrait
  `trooper_M04-direction_MET-26_community-manager_*`) parle.
- Routes nouvelles : sous `/siege/publications/…` du Social (préfixe antérieur au standard), réponses JSON en camelCase,
  écart noté au registre `docs/API_REGISTRY.md` de la racine.
- Recette : `php api/social/bin/tests.php` (deux passages), `npm run typecheck && npm run build` (Marketing),
  `cd signage && npm test`.

## Review Focus

1. **Double envoi** : approuver deux fois (double clic, deux onglets) ne crée qu'une ligne par magasin et canal
   (`UNIQUE(content_id, shop_id, canal)`) et un seul boost — test dans la tâche 4.
2. **Approbation après l'échéance** : un clic « Approuver » arrivé après l'heure prévue est refusé (409) et la publication
   passe `expiree`, même si le cron d'expiration n'est pas encore passé — test dans la tâche 4.
3. **File qui publierait sans validation** : un post `origine = cm` dont la validation n'est pas `approuvee` n'est jamais
   envoyé par `socRunQueue`, même si une ligne de `mar_sa_publication` existe — test dans la tâche 4.
4. **Rendu impossible** (film sans scène, média absent, Chromium ou ffmpeg manquant, S3 non configuré) : le rendu finit
   en `erreur` avec une phrase claire, jamais une story vide ni un MP4 tronqué — test dans la tâche 7.
5. **Reprise sur un autre poste** : une conversation interrompue reprend à la dernière question sans reposer celles déjà
   répondues, et une réponse à une question déjà dépassée est refusée (409) — test dans la tâche 2.

---

## Fichiers

| Fichier | Rôle |
|---|---|
| `marketing/app/api/social/src/schema.php` | + `mar_sa_cm_conversation`, `mar_sa_validation`, `mar_sa_releve` |
| `marketing/app/api/social/src/cmpublication.php` (nouveau) | questions, conversation, soumission, validation, expiration, relevés, routes `/siege/publications/…` |
| `marketing/app/api/social/src/publish.php` | story Facebook en vidéo ; garde « pas de validation, pas d'envoi » |
| `marketing/app/api/social/src/api.php`, `bin/cron.php` | branchement des routes ; expiration et relevés au cron |
| `marketing/app/api/social/bin/tests.php` | recette (section « Publication par le community manager ») |
| `marketing/app/src/lib/social/api-cm-publication.ts` (nouveau) | types et appels du front |
| `marketing/app/src/views/social/PanneauCm.tsx` + `panneau-cm.css` (nouveaux) | le panneau à droite (a1, a2, a7, a8) |
| `marketing/app/src/views/social/ValidationCm.tsx` (nouveau) | la fenêtre de validation et le suivi (a3, a6) |
| `marketing/app/src/views/CalendarView.tsx` | « + Nouvelle publication », clic sur un jour |
| `marketing/app/src/views/builder/Hub.tsx`, `CampaignBuilder.tsx` | étape « Publications » |
| `marketing/app/src/views/social/CalendrierView.tsx` | ouvre `ValidationCm` pour un post `origine = cm` |
| `marketing/app/src/views/InStoreView.tsx` | reçoit « Publier en story » de la régie (message du cadre) |
| `signage/server/story-render.js` (nouveau) | films proposables, rendu 1080 × 1920, S3 |
| `signage/public/render-story.html` + `public/js/render-story.js` (nouveaux) | la page que Chromium filme (drawScene seul) |
| `signage/server/api.js`, `server/db.js` | routes `/story-films`, `/story-renders` ; table `mar_sig_story_render` |
| `signage/public/js/film-editor.js`, accueil de la régie | format Story, bandes, « Publier en story » |
| `signage/package.json`, `.github/workflows/deploy-signage.yml` | `playwright-core`, Chromium, ffmpeg |
| `docs/API_REGISTRY.md`, `marketing/app/CLAUDE.md`, `signage/CLAUDE.md`, `signage/README.md` | registre et règles |

---

### Task 1: Les trois tables du Social

**Files:**
- Modify: `marketing/app/api/social/src/schema.php`
- Test: `marketing/app/api/social/bin/tests.php`

**Interfaces:**
- Produces (colonnes, utilisées par les tâches 2 à 6) :
  - `mar_sa_cm_conversation(id VARCHAR(40) PK, auteur VARCHAR(120), origine VARCHAR(20) /* calendrier|campagne|regie */,
    contexte LONGTEXT /* JSON : date, campagneId, filmId, magasin */, reponses LONGTEXT /* JSON cle → valeur */,
    statut VARCHAR(12) /* en_cours|soumise|abandonnee */, content_id VARCHAR(64) NULL, cree_le DATETIME, maj, KEY(auteur, statut))`
  - `mar_sa_validation(content_id VARCHAR(64) PK, statut VARCHAR(12) /* en_attente|approuvee|refusee|expiree */,
    demandee_par VARCHAR(120), demandee_le DATETIME, echeance DATETIME, decidee_par VARCHAR(120) NULL, decidee_le DATETIME NULL,
    motif TEXT NULL, boost_centimes INT NOT NULL DEFAULT 0, KEY(statut, echeance))`
  - `mar_sa_releve(id BIGINT AI PK, publication_id BIGINT, jour TINYINT /* 1|7 */, releve_le DATETIME, portee INT NULL,
    interactions INT NULL, clics INT NULL, depense_centimes INT NULL, motif VARCHAR(300) NULL, brut LONGTEXT,
    UNIQUE(publication_id, jour))`

- [ ] **Step 1: Test** — section `echo "Publication par le community manager\n";` : après `socInstall()`,
  `check('tables cm', Db::hasTable('mar_sa_cm_conversation', true) && Db::hasTable('mar_sa_validation', true) && Db::hasTable('mar_sa_releve', true))`.
- [ ] **Step 2:** `php bin/tests.php` → ÉCHEC « tables cm ».
- [ ] **Step 3:** les trois `CREATE TABLE IF NOT EXISTS` dans `socInstall`, et `'cm_conversation', 'releve', 'validation'` dans `SOC_TABLES`.
- [ ] **Step 4:** recette verte, deux passages de suite sur la même base.
- [ ] **Step 5:** commit « Social : tables de la publication par le community manager ».

### Task 2: La conversation, une question à la fois

**Files:**
- Create: `marketing/app/api/social/src/cmpublication.php` (requis par `api.php`, routé avant `socCmSiegeRoute`)
- Test: `bin/tests.php`

**Interfaces:**
- Produces :
  - `socCmPubOuvrir(array $b): array` — `{origine, date?, campagneId?, filmId?, magasin?}` → la conversation (`id`,
    `connu`, `question`). Ce que le contexte donne n'est pas redemandé (calendrier : la date ; régie : type `story`, source
    `video_ecran` ou `animation`, `filmId`, magasin ; campagne : `campagneId`, ses magasins, sa période).
  - `socCmPubQuestion(array $conv): ?array` — la prochaine question `{cle, texte, choix: [{valeur, libelle}], libre: bool, note?}`, `null` quand tout est connu.
  - `socCmPubRepondre(string $id, string $cle, mixed $valeur): array` — 409 si `$cle` n'est pas la question en cours ; 422 si la valeur n'est pas permise.
  - `socCmPubEnCours(): ?array` — la dernière conversation `en_cours` de l'auteur (reprise, écran a7).
  - Routes : `POST /siege/publications/conversations`, `GET /siege/publications/conversations/en-cours`,
    `GET /siege/publications/conversations/{id}`, `POST /siege/publications/conversations/{id}/reponses` `{cle, valeur}`,
    `POST /siege/publications/conversations/{id}/abandon`.
- Ordre des questions (clés et libellés exacts, maquettes a1, a2, a8) :
  1. `type` « On publie quoi ? » : `post` Post photo · `story` Story · `reel` Reel · `carrousel` Carrousel · `evenement` Événement.
     Lot 1 : seule `story` va jusqu'au bout ; les autres répondent « Pas encore : seule la story passe par moi pour
     l'instant. Utilisez Créer un post. » et la conversation s'arrête (`abandonnee`).
  2. `source` « À partir de quoi ? » : `video_ecran` Vidéo écran magasin · `animation` Mon animation.
  3. `magasin` « Pour quel magasin ? » : les magasins dont la Page est reliée (`socCmSiegeMagasins`), un seul en lot 1 ;
     la valeur est l'`id` de la boutique du Social (numéro de caisse de l'ERP, `erpShopId` pour la régie). Posé AVANT le
     film (18/12/2026, écrans du Marketing : la régie liste les vidéos écran d'UN magasin).
  4. `film` « Laquelle ? … » : la liste vient de la régie par le navigateur (tâche 7) ; le serveur garde
     `{filmId, nom, duree, video?}` envoyé en réponse, plus `creer` « Créer une animation » (le front ouvre l'éditeur ;
     jamais enregistré comme réponse).
  5. `reseaux` « Sur quels réseaux ? » : `fb` Facebook · `ig` Instagram · `les_deux` Les deux (seulement les canaux reliés du magasin).
  6. `quand` « Quand ? » : `maintenant` Maintenant · `creneau` le meilleur créneau à venir (libellé « Lundi 21 déc. ·
     11:30 », tiré de `socRecommandations()` ; absent si elle ne rend rien) · `autre` Autre date (valeur `AAAA-MM-JJ HH:MM`, dans le futur).
  7. `boost` « Je la booste ? » : `0` Non · `2000` 20 € · `5000` 50 € · `autre` (centimes, 100 à 15000, en jours égaux de 5 € au plus), note « Un boost passe par la même validation que la story. »
     **Écart à la livraison (18/12/2026)** : pour une story, seul `0` Non est proposé et toute autre réponse rend 422 —
     un boost (`socPpLancer`) ne diffuse qu'un post du fil Facebook, il engagerait le budget Troop sans rien diffuser.
     Le boost d'une story est reporté à une prochaine version.

- [ ] **Step 1: Tests** (une conversation ouverte depuis le calendrier au lundi qui vient) :
  `check('cm question 1', $q['cle'] === 'type')` ; après `story`, `video_ecran`, magasin `hal`, film : `question.cle === 'reseaux'` ;
  ouverte depuis la régie avec `{origine: 'regie', filmId, magasin: 'hal'}` : première question `reseaux` (a2) ;
  répondre `type` à la question `quand` → `HttpError` 409 ; `boost` `'abc'` → 422 ; `en-cours` rend la même conversation
  avec ses réponses ; `type: 'post'` → statut `abandonnee` et la phrase du lot 1.
- [ ] **Step 2:** recette → ÉCHEC (fonctions absentes).
- [ ] **Step 3:** `cmpublication.php` : les fonctions ci-dessus ; `id` par `bin2hex(random_bytes(12))` ; `auteur` = l'identité de la session du Marketing (`socSessionMarketing()`).
- [ ] **Step 4:** recette verte (deux passages).
- [ ] **Step 5:** commit « Social : la conversation du community manager, une question à la fois ».

### Task 3: Soumettre au franchiseur

**Files:** Modify `cmpublication.php`, `bin/tests.php`

**Interfaces:**
- Consumes : tâche 2 ; `socQueue`, `socCanauxPost` (`publish.php`).
- Produces :
  - `socCmPubSoumettre(string $id, array $b): array` — `$b = {video: url MP4 1080×1920 (tâche 7), apercu: url JPG}` ; écrit
    `mar_sa_content` (`type` 'Story', `statut` 'À valider', `date_pub`/`heure`, `boutiques` [magasin], `facebook`/`instagram`,
    `campagne_id`, `data` = `{origine: 'cm', story: 'seule', storyVideo, storyImg: apercu, filmId, conversation: id}`) et
    `mar_sa_validation` (`en_attente`, `echeance` = date et heure prévues ; `maintenant` = +15 min, le temps de valider) ;
    la conversation passe `soumise`. **N'appelle pas `socQueue`.**
  - Route `POST /siege/publications/conversations/{id}/soumettre` → 201 `{contentId}`. 409 si une question reste ; 422 si
    `video` n'est pas une URL https du S3 de la régie (`socSetting('regie_s3_base')`, réglage du Social).
- [ ] **Step 1: Tests** : soumission → `mar_sa_content` 'À valider', `data.origine === 'cm'`, validation `en_attente`,
  échéance = « lundi 11:30 », `mar_sa_publication` vide pour ce post ; vidéo `http://ailleurs/x.mp4` → 422.
- [ ] **Step 2:** ÉCHEC. **Step 3:** implémenter. **Step 4:** vert. **Step 5:** commit « Social : soumettre une story à validation ».

### Task 4: Valider, refuser, expirer

**Files:** Modify `cmpublication.php`, `publish.php` (`socRunQueue`), `bin/cron.php`, `bin/tests.php`

**Interfaces:**
- Produces :
  - `socCmPubDecider(string $contentId, string $decision, string $motif = ''): array` — `approuver` : verrou
    (`SELECT … FOR UPDATE` sur la validation), 409 si déjà décidée ; si `echeance <= NOW()` → `expiree` et 409
    « L'heure prévue est passée : rien n'est publié. » ; sinon `approuvee`, `statut` du post 'Programmé', `socQueue($post)`,
    et le boost (`boost_centimes > 0`) engagé par `socPpEngager` avec le budget en euros. `refuser` : motif obligatoire (422),
    `refusee`, post 'Refusé'. `corriger` : motif obligatoire, post 'Brouillon', la conversation rouverte (`en_cours`, à la question `quand`).
  - `socCmPubExpirer(): int` — les `en_attente` dont l'échéance est passée → `expiree`, post 'Expiré' ; appelé par `bin/cron.php` (`'cm' => …`).
  - `socCmPubValideur(): bool` — session BRAND_ADMIN, et, si le réglage `cm_valideurs` (liste d'identifiants du Marketing,
    éditée dans Paramètres & connexions › Droits) n'est pas vide, l'auteur y figure ; sinon 403.
  - Routes : `GET /siege/publications/validations?statut=en_attente`, `POST /siege/publications/validations/{contentId}/{approuver|refuser|corriger}` `{motif?}`.
  - Garde dans `socRunQueue` : un post dont `data.origine === 'cm'` n'est envoyé que si sa validation est `approuvee`.
  - Le franchisé est prévenu par son calendrier : le post apparaît sur sa Page avec l'état « À valider par le réseau »,
    puis le résultat (lecture seule ; aucune action pour lui) ; une ligne `mar_sa_activite` à chaque décision.
- [ ] **Step 1: Tests** (Review Focus 1–3) : approuver → lignes `fb_story` et `ig_story` pour `hal`, un boost ; approuver une
  seconde fois → 409 et toujours 2 lignes, 1 boost ; échéance forcée dans le passé puis approuver → 409, `expiree`, 0 ligne ;
  une ligne de file insérée à la main pour un post `cm` `en_attente` → `socRunQueue()` n'appelle pas Meta (`$appels` inchangé) ;
  refuser sans motif → 422 ; `socCmPubExpirer()` rend 1 et le post est 'Expiré' ; `cm_valideurs = ['42']` et auteur 7 → 403.
- [ ] **Step 2:** ÉCHEC. **Step 3:** implémenter. **Step 4:** vert, deux passages. **Step 5:** commit « Social : validation des publications du community manager ».

### Task 5: Story Facebook en vidéo

**Files:** Modify `publish.php` (`socPublishFbStory`, `socStoryMedia`), `bin/tests.php`

**Interfaces:**
- `socStoryMedia(array $post): array` rend aussi `storyVideo`. `socPublishFbStory` : avec une vidéo, les trois temps de
  `/{page}/video_stories` (`upload_phase=start` → `video_id` + `upload_url` ; envoi par `file_url` ; `upload_phase=finish`
  avec `video_id`) ; sans vidéo, la photo comme aujourd'hui. `socPublishIgStory` prend déjà `video_url`.
- La durée maximale d'une story vidéo est lue dans la documentation Graph au moment du code et écrite dans une constante
  `SOC_STORY_DUREE_MAX` ; au-delà, la soumission (tâche 3) refuse (422) avec la durée dite.
- [ ] **Step 1: Tests** : le Graph simulé répond aux trois temps ; un post `cm` approuvé et dû → `$appels` contient
  `video_stories` start, puis finish avec le même `video_id`, et la ligne `fb_story` est `publiee` avec ce `meta_id`.
- [ ] **Step 2–5:** ÉCHEC, implémenter, vert, commit « Social : story Facebook en vidéo ».

### Task 6: Suivi et relevés J+1 / J+7

**Files:** Modify `cmpublication.php`, `bin/cron.php`, `bin/tests.php`

**Interfaces:**
- `socCmPubReleves(): int` — pour chaque ligne `publiee` d'un post `cm`, à J+1 puis J+7 de `publie_le` : `socCalStats`
  (la publication et son compte) → `portee` (`personnes`), `interactions`, `clics`, `depense_centimes` (la pub du post,
  `socPpVue`), sinon `motif` ; une ligne par `(publication_id, jour)` (`INSERT IGNORE`). Au cron.
- `socCmPubSuivi(string $contentId): array` — `{validation, canaux: [{canal, libelle, statut, erreur, le}], releves: {j1, j7}}` ;
  route `GET /siege/publications/{contentId}/suivi`. « Relancer » reste `socRetry` (n'envoie que ce qui a échoué).
- Les relevés comptent dans le retour de la campagne : `socResultsSync` additionne les relevés J+7 des posts rattachés
  (`campagne_id`) — ligne ajoutée à ses sommes, sans nouvelle table.
- [ ] **Step 1: Tests** : publication datée de J-2 → `socCmPubReleves()` rend 1 (J+1), relancé → 0 ; datée de J-8 → J+1 et J+7 ;
  insights refusés → ligne avec `motif` ; `suivi` rend l'échec Instagram et son code d'erreur.
- [ ] **Step 2–5:** ÉCHEC, implémenter, vert, commit « Social : suivi et relevés J+1 / J+7 des stories ».

### Task 7: La régie rend la story

**Files:**
- Create: `signage/server/story-render.js`, `signage/public/render-story.html`, `signage/public/js/render-story.js`
- Modify: `signage/server/api.js`, `signage/server/db.js`, `signage/package.json`, `.github/workflows/deploy-signage.yml`, `signage/test/live-test.js`

**Interfaces:**
- `listStoryFilms({ storeId, source }) → [{ id, name, duration, kind }]` — `source = 'video_ecran'` : les films à scènes
  (élément « scenes » de la bibliothèque) des playlists qui passent maintenant sur les écrans du magasin ; `source =
  'animation'` : tous les films à scènes de la bibliothèque, les plus récents d'abord. Un film sans scènes (ancien film à
  modules) n'est jamais proposé.
- `startStoryRender({ filmId, storeId }) → { id }` ; `storyRender(id) → { id, status: 'attente'|'rendu'|'pret'|'erreur', url?, apercu?, error? }`.
  Table `mar_sig_story_render(id TEXT PK, film_id, store_id, status, url, apercu, error, created_at, updated_at)`.
- Rendu : `playwright-core` lance Chromium (`SIG_CHROMIUM_PATH` sinon celui de Playwright), ouvre
  `render-story.html?job=<id>` servi par la régie elle-même ; la page charge `scenes.js`, `preloadScenes`,
  `ensureSceneFonts`, et expose `window.__draw(t)` (drawScene sur un canevas 1080 × 1920, `portrait: true`, les prix du
  magasin résolus comme à la diffusion). Pour chaque image `i` de `0` à `round(durée × 30) - 1` : `__draw(i / 30)`, capture du
  canevas en PNG, envoi à `ffmpeg -f image2pipe -framerate 30 -i - -c:v libx264 -pix_fmt yuv420p -movflags +faststart`. Un
  calque vidéo est calé sur `lt` (`currentTime`, attente de `seeked`) avant chaque image.
  Puis `putObject` (`stories/<id>.mp4`, `video/mp4`) et l'image à 2 s (`stories/<id>.jpg`) ; URL publique par `s3PublicConfig`.
  Un rendu à la fois (file en mémoire) ; plus de 120 s → `erreur`.
- Routes (session de la régie ou du Marketing, comme les autres) : `GET /api/v1/story-films?store=&source=`,
  `POST /api/v1/story-renders` `{filmId, storeId}` → 202, `GET /api/v1/story-renders/:id`.
- Livraison : `playwright-core` (version exacte) dans `dependencies` ; `deploy-signage.yml` installe `ffmpeg` (apt) et
  Chromium (`npx playwright-core install --with-deps chromium`), et le dit s'il échoue (`::error::`).
- [ ] **Step 1: Tests** (`test/live-test.js`, `step('story : …')`) : un film de deux scènes (2,2 s + 5,3 s) créé par l'API →
  `story-films?source=animation` le liste ; rendu → `pret` en moins de 120 s ; le MP4 lu par `ffprobe` : `1080`, `1920`,
  `30/1`, `h264`, `yuv420p`, durée 7,5 s ; film sans scènes → 422 ; `PATH` sans ffmpeg → `erreur` « ffmpeg absent du serveur » (Review Focus 4).
  Sans S3 configuré en local, le fichier reste dans `data/stories/` et l'URL pointe vers `/signage/stories/<id>.mp4`.
- [ ] **Step 2:** `npm test` → ÉCHEC. **Step 3:** implémenter. **Step 4:** `npm test` vert. **Step 5:** commit « Régie : rendu des stories 1080 × 1920 ».

### Task 8: Créer ses animations : l'éditeur au format Story

**Files:** Modify `signage/public/js/film-editor.js`, `signage/public/js/campaign-wizard.js`, `signage/public/css/*.css`
(feuille de l'éditeur), `signage/public/js/i18n.js`, l'accueil de la régie (le module qui rend « Voir la diffusion »)

**Interfaces:**
- `cw.orient` accepte `'story'` : rendu comme `'portrait'` (mêmes cadres `boxP`, positions `p`) ; bouton « Story » après
  « Portrait » ; titre « story 1080 × 1920 · MP4 » ; les bandes hachurées de 250 px et 300 px posées sur l'aperçu, avec
  leurs libellés (« 250 px · barre du profil », « 300 px · champ de réponse ») ; jamais dans le rendu.
- « Publier en story → » (à côté de « Lire ») et, à l'accueil, à côté de « Voir la diffusion » : enregistre le film, puis
  `window.parent.postMessage({ type: 'regie:publier-story', filmId, storeId }, origin du Marketing)` ; hors cadre, ouvre
  `…/marketing/?ecran=calendar&publier=story&film=<id>&magasin=<id>`.
- Arrivée depuis le community manager (`?retour=cm&conv=<id>`) : l'éditeur s'ouvre en vidéo libre, format Story, et
  « Publier en story » renvoie `{type: 'regie:animation-prete', filmId, conv}`.
- [ ] **Step 1:** `npm test` reste vert (les 101 contrôles + tâche 7).
- [ ] **Step 2:** contrôle à l'écran (Playwright, comme `capturer.cjs` de la maquette) : bouton Story, bandes visibles,
  `postMessage` reçu par une page hôte de test ; capture comparée à `a9-editeur-story.png`.
- [ ] **Step 3:** commit « Régie : format Story de l'éditeur de film et « Publier en story » ».

### Task 9: Le panneau du community manager dans le Marketing

**Files:**
- Create: `marketing/app/src/lib/social/api-cm-publication.ts`, `src/views/social/PanneauCm.tsx`, `src/views/social/panneau-cm.css`
- Modify: `src/views/CalendarView.tsx`, `src/views/builder/Hub.tsx`, `src/views/builder/CampaignBuilder.tsx`, `src/views/InStoreView.tsx`

**Interfaces:**
- `api-cm-publication.ts` : types `ConversationCm {id, origine, connu: string, reponses: Record<string, unknown>, question: QuestionCm | null, statut}`,
  `QuestionCm {cle, texte, choix: {valeur: string, libelle: string}[], libre: boolean, note?: string}` ; fonctions
  `ouvrirConversation(corps)`, `conversationEnCours()`, `repondre(id, cle, valeur)`, `abandonner(id)`, `soumettre(id, {video, apercu})`
  par `socialApi` ; `filmsStory(magasin, source)`, `lancerRendu(filmId, magasin)`, `lireRendu(id)` par la régie
  (`VITE_SIGNAGE_BASE` + `api/v1/…`, `credentials: 'include'`).
- `<PanneauCm origine date? campagneId? filmId? magasin? onFerme />` : en-tête (portrait MET-26, « Nouvelle publication »,
  « Étape n sur 3 »), ligne « ce qui est connu », fil des questions (réponses rapides en rectangles 8 px, choisie en bordeaux),
  champ libre et micro (`/siege/assistant/ecoute`), « Voir l'aperçu → » quand `question === null` : lance le rendu, attend
  `pret` (sondage toutes les 2 s, 120 s au plus, l'état dit), puis `soumettre`. `Créer une animation` ouvre la régie
  (`…/signage/?cw=libre&orient=story&retour=cm&conv=<id>`) dans le cadre de « Marketing en magasin » et reprend à la réception
  de `regie:animation-prete`. À l'ouverture, une conversation en cours est reprise (a7).
- `CalendarView` : « + Nouvelle publication » avant « ↻ Relire », et le clic sur un jour ouvre le panneau avec ce jour.
- `HUBS` : `{ label: 'Publications', keys: ['publications'] }` entre « Contenus » et « Budget & validation » ; l'étape
  `publications` de `CampaignBuilder` (jamais bloquante) : le tableau Date · Type · Magasins · Réseaux · État des posts
  `campagne_id` de la campagne, et « + Nouvelle publication » (`origine: 'campagne'`).
- `InStoreView` : à la réception de `regie:publier-story` (origine = celle de la régie), ouvre le panneau `origine: 'regie'`.
- [ ] **Step 1:** `npm run typecheck && npm run build` vert.
- [ ] **Step 2:** contrôle Playwright sur les serveurs locaux de la maquette (API Social réelle sur base de test, Graph
  non appelé) : calendrier → clic lundi → questions jusqu'à « Voir l'aperçu » ; captures comparées à `a1`, `a2`, `a4`, `a7`, `a8`.
- [ ] **Step 3:** commit « Marketing : le community manager prépare les stories (calendrier, campagne, régie) ».

### Task 10: Valider et suivre dans le calendrier éditorial

**Files:** Create `src/views/social/ValidationCm.tsx` ; Modify `src/views/social/CalendrierView.tsx`, la page Droits des Paramètres (réglage `cm_valideurs`), `src/lib/social/api-cm-publication.ts`

**Interfaces:**
- `api-cm-publication.ts` : `validations()`, `decider(contentId, 'approuver'|'refuser'|'corriger', motif?)`, `suivi(contentId)`.
- `<ValidationCm contentId onFerme />` : `en_attente` → écran a3 (vidéo écran ou animation et story côte à côte en
  `<video autoplay loop muted playsInline>`, bandes hachurées, tableau Où · Compte · Quand · Boost · Campagne · Expire en rouge,
  « Approuver et programmer » / « Corriger » / « Refuser », pied « Refus ou expiration : rien n'est publié, rien n'est payé. ») ;
  sinon écran a6 (état par réseau, « Relancer », relevés J+1 / J+7 en tableau, « — » tant qu'ils ne sont pas pris).
- `CalendrierView` : un post `origine === 'cm'` ouvre `ValidationCm` au lieu de la fiche ; l'ancien « Approuver » ne
  s'applique pas à eux.
- [ ] **Step 1:** typecheck + build verts.
- [ ] **Step 2:** contrôle Playwright : approuver → le post passe « Programmé » ; refuser sans motif → message ; captures
  comparées à `a3`, `a6`.
- [ ] **Step 3:** commit « Marketing : validation et suivi des stories du community manager ».

### Task 11: Registre, règles et livraison

**Files:** `docs/API_REGISTRY.md`, `marketing/app/CLAUDE.md`, `signage/CLAUDE.md`, `signage/README.md`, `marketing/app/deploy.trigger`

- [ ] **Step 1:** les routes des tâches 2–7 au registre, avec l'écart au standard (préfixe, enveloppe) ; une ligne par
  `CLAUDE.md` (où vit la publication par le community manager, la garde « pas de validation, pas d'envoi », le rendu des
  stories et ses dépendances).
- [ ] **Step 2:** recette complète : `php api/social/bin/tests.php` deux fois, `npm run typecheck && npm run build`,
  `cd signage && npm test`, `php shared/bin/tests_cles_acces.php`.
- [ ] **Step 3:** commit ; la mise en ligne suit la règle du dépôt (PR dans la branche par défaut, ligne dans
  `marketing/app/deploy.trigger`, avance rapide de la branche de déploiement) — seulement quand Sam la demande.
