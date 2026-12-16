# Suivi franchisé — plan 4 sur 5 : la bascule au CRM Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Préparer au CRM tout ce qui fait passer un dossier signé dans le Suivi franchisé : passage de relais, lectures et demandes par l'API du cockpit, écrans d'après la signature masqués. Le tout derrière UN interrupteur réversible, avec la procédure de bascule écrite et vérifiable. Le nettoyage définitif est le plan 5.

**Architecture:** Un seul interrupteur au CRM, le réglage `sf_apps_cockpit` du plan 3 (il commande déjà le relais et l'arrêt des passes). Allumé, il commande aussi :
- le passage de relais (`POST …/integration/dossiers`) ;
- les lectures (`GET …/integration/dossiers|guide|formateurs|emplacement`) ;
- les demandes (`PUT|DELETE …/integration/dossiers/{id}`) ;
- le masquage des écrans d'après la signature.

Éteint, le CRM se comporte exactement comme aujourd'hui : il travaille sur les vues `crm_cdn_*`… posées par la migration 008 du cockpit. Les applications restent celles construites par le CRM : leurs sources sont identiques à celles du cockpit, et leurs appels `../api/app/*` passent par le relais. Les servir depuis les fichiers du cockpit est reporté au plan 5.

**Tech Stack:** PHP 8.4 (CRM, `atelier-espace-candidat`), PHP 8.3 (cockpit, `consultant_BO`), React 18 / TypeScript 5.6 (écran du CRM), JavaScript sans compilation (écrans du cockpit), MySQL 8 / MariaDB.

**Spec:** `docs/superpowers/specs/2026-12-12-suivi-franchise-design.md` (§ « Au CRM (maquette 03) », « Décisions prises après la relecture », « La bascule »). Plans faits : `2026-12-12-suivi-franchise-1-serveur.md`, `-2-ecrans.md`, `-3-applications.md` (sa section « Hors de ce plan » est reprise ici ou dans le plan 5).

## Décisions de ce plan

- **Un seul interrupteur, `sf_apps_cockpit`.** Deux interrupteurs (relais / bascule) laisseraient une fenêtre où le cockpit fait foi pour les étapes (`for_sf_dossiers`) pendant que le CRM fait encore avancer `stage_idx`. Le CRM le lit par `sf_bascule_active(): bool` (= `sf_relais_actif()`).
- **Ordre d'allumage :**
  1. reprise du cockpit rejouée (`sf.actif` ≠ 1 : elle rafraîchit étapes, dates et formateurs depuis le CRM) ;
  2. `sf.actif` = '1' au cockpit ;
  3. `sf_apps_cockpit` = '1' au CRM.
  Retour en arrière dans l'ordre inverse (procédure de Task 7).
- **Le CRM s'arrête à « Signature ».** Basculé, « Valider l'étape » sur l'étape Signature devient « Envoyer au Suivi franchisé » (passage de relais). `stage_idx` reste sur Signature, `crm_candidates.suivi_franchise_le` est posé, rien n'est envoyé au candidat par le CRM. Le premier e-mail du suivi (étape 0 du cockpit) part du cockpit, après un aperçu (Task 1).
- **Passage de relais rejoué sans risque** (le cockpit est idempotent sur `candId`) :
  - le navigateur l'appelle à la validation de Signature ;
  - le serveur l'appelle au dépôt du contrat signé (DocuSign) ;
  - `crm_passes` rattrape une fois par heure les dossiers signés pas encore passés.
- **Cockpit injoignable** :
  - passage de relais : dit à l'écran, dossier NON marqué, rejoué plus tard ;
  - effacement RGPD, « Recommencer », « Remettre au DIP » : REFUSÉS en entier (409 `suivi_franchise_injoignable`), jamais à moitié ;
  - renommage : refusé si le cockpit a un dossier pour cette fiche et ne répond pas.
- Les applications restent celles construites par le CRM (sources identiques). Retirer `app` / `formation` des entrées Vite du CRM et servir les fichiers du cockpit attendent le plan 5.

## Global Constraints

- Interrupteur éteint ⇒ AUCUN comportement du CRM ne change : mêmes routes, mêmes réponses, mêmes écrans. Chaque test de Task 2 à 6 vérifie aussi le cas éteint.
- Le CRM ne lit ni n'écrit aucune table `for_` ; basculé, il ne lit plus `crm_cdn_*`, `crm_fmt_*`, `crm_exam_*`, `crm_gd_*` hors des modules qui partent (`lib/countdown.php`, `formation.php`, `examens.php`, `guides.php` sauf `gd_html` et `gd_pack`). Vérification : `grep` de Task 6.
- Appels au cockpit : seulement par `sf_cockpit()` (Task 2), jeton `X-Service-Token` = `cles_jeton_service()`, par le serveur lui-même (`sf_relais_cible`), délai 8 s pour une lecture et 15 s pour une écriture. Jamais de donnée personnelle dans un journal (méthode, chemin sans requête, code).
- Écrans : design system v2 du CRM (`CLAUDE.md` du dépôt CRM) — badges en colonnes fixes, aucun texte d'aide à l'écran (explication en `title=`), pas d'emoji en couleur, une action bordeaux par écran.
- Cockpit : `namespace SuiviFranchise;`, aucune table `crm_` hors `reprise.php` (`php formation/bin/sf_port_verifier.php`), clés par `shared/src/erp_cles.php`.
- Tests :
  - cockpit : `SF_TEST_DSN='mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=sf_test' SF_TEST_USER=sf SF_TEST_PASS=sf php formation/bin/tests_suivi_franchise.php`, `php shared/bin/tests.php` et les contrôles du plan 3 ;
  - CRM : `php app/crm/api/tools/test-sf-relais.php`, `test-sf-passes.php`, le nouveau `test-sf-bascule.php` ; `php -l` de `app/crm/api` ; `bash tools/check-traduction.sh` ; `cd app/crm/web && npx tsc -b`.
- Commits :
  - cockpit sur `claude/suivi-franchise`, CRM sur `claude/wonderful-wright-g4wx2r` ;
  - fin de message `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` + `Claude-Session: https://claude.ai/code/session_01BN39E5RVDhHt4DRHvTLMkV` ;
  - aucun nom de modèle ;
  - AUCUNE mise en ligne ni bascule dans ce plan.

## Review Focus

- **Cockpit muet au passage de relais** : la fiche dit « Pas encore dans le Suivi franchisé · Réessayer », `suivi_franchise_le` reste vide, un second essai ne crée pas de second dossier. Test : Task 3.
- **Homonyme refusé par le cockpit** (409 `homonyme`, `countdown_existant`) : dit en clair avec le remède, dossier non marqué, pas de rattrapage horaire en boucle (une erreur 409 n'est retentée qu'à la main). Test : Task 3.
- **Effacement RGPD avec le cockpit injoignable** : rien n'est effacé au CRM, 409 nommé ; cockpit qui répond 404 (pas de dossier) : l'effacement du CRM continue normalement. Test : Task 5.
- **Retour en arrière** (interrupteur remis à '0') : écrans d'avant revenus, passes du CRM reprises, plus aucun appel au cockpit. Test : chaque cas « éteint » des Tasks 3 à 6.
- **Pack de signature avant le passage** : refusé avec sa raison (« Envoyer d'abord au Suivi franchisé »), jamais envoyé sans lien ni PIN. Test : Task 4.

## Hors de ce plan (plan 5, après une bascule vérifiée en production)

- Retirer du CRM `lib/countdown.php`, `formation.php`, `examens.php`, la partie de `guides.php` qui part, `src/app/*`, `src/formation/*`, leurs routes, écrans (`VueCountdown`, `VueAppMobile`, `VueGuides`, `AssistantApplication`, `PanneauxFranchise` sauf `PanneauBail`) et entrées Vite. Servir `/crm/app/`, `/crm/formation/`, `/crm/apps-assets/` depuis les fichiers du cockpit (en-têtes `no-cache` pour `index.html` / `sw.js`, `immutable` pour les fichiers hachés, 404 pour un fichier absent).
- Retirer de `crm_stages` les étapes d'après « Signature » ; arrêter les phases du CRM à « Contrat ».
- Retirer les vues de compatibilité quand `performance_schema` prouve qu'on ne les lit plus (méthode C11).

---

### Task 1 (cockpit) : l'état d'intégration et le premier e-mail du suivi

**Files:**
- Modify: `formation/src/suivi_franchise/routes.php` (`sfRouteIntegration` : `GET /integration/etat`, servi AVANT le contrôle de migration)
- Modify: `formation/src/suivi_franchise/etapes.php` (`sf_dossiers_route` : `POST /dossiers/{id}/premier-mail`)
- Modify: `formation/src/suivi_franchise/dossiers.php` ou `etapes.php` (`sf_dossier_vue` rend `premierMail`)
- Modify: `formation/public/suivi-franchise/ecr-dossier.js` (ou le fichier de la vue `dossier`) : carte du premier e-mail
- Test: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Consumes: `sf_composer(array $dossier, int $vers, bool $ia = true): array`, `sf_geste(int $id, callable $f, bool $arrete = false): array`, l'envoi de `sf_geste_valider` (même aperçu, mêmes canaux, même trace `sf_fil` avec `etape_idx`), `sf_migration_faite()`, `setting('actif')`.
- Produces:
  - `GET /formation/suivi-franchise/integration/etat` (jeton de service) → `{actif: bool, migration: bool, crmUrl: string}` ; sans jeton : 401 comme les autres routes d'intégration.
  - `POST /formation/suivi-franchise/dossiers/{id}/premier-mail` `{apercu?: bool, email?: bool, sms?: bool, objet?, corps?}` → avec `apercu` : la composition de l'étape 0 (forme rendue par `sf_composer`) ; sinon l'envoi, puis le dossier. Le dossier n'est pas à l'étape 0, ou un e-mail d'`etape_idx` 0 est déjà parti ⇒ 409 `deja`.
  - `sf_dossier_vue()` rend `premierMail: {aEnvoyer: bool, etape: string}`. `aEnvoyer` vaut vrai quand le dossier est à l'étape 0, ouvert, et qu'aucune ligne sortante de `for_sf_fil` d'`etape_idx` 0 n'est `envoye`.

- [ ] **Step 1 :** tests qui échouent.
  - `etat` sans jeton = 401 ; avec jeton, `{actif: false, migration: true}` sur `sf_test`, puis `actif: true` après `setting_put('actif','1')`.
  - `premier-mail` `{apercu: true}` sur un dossier reçu = objet et corps de l'étape 0, dans la langue du dossier ; `{email: true}` écrit une ligne au fil (`etape_idx` 0, canal email) ; un second envoi = 409 `deja` ; un dossier à l'étape 1 = 409 `deja`.
- [ ] **Step 2 :** lancer les tests du cockpit. Attendu : ces cas en échec.
- [ ] **Step 3 :** implémenter les deux routes et `premierMail`. L'envoi reprend le chemin d'envoi de `sf_geste_valider` (aucune seconde copie de l'envoi : extraire la partie commune si besoin).
- [ ] **Step 4 :** écran du dossier. Quand `premierMail.aEnvoyer`, une carte « Premier e-mail du suivi — « <étape> » » apparaît au-dessus de l'étape en cours, avec « Aperçu et envoi » (bordeaux). Elle ouvre la fenêtre d'aperçu de la validation d'étape (mêmes canaux e-mail / SMS, texte modifiable), puis `POST …/premier-mail`. Aucun texte d'aide.
- [ ] **Step 5 :** relancer tous les tests du cockpit, `node --check` des fichiers d'écran, `captures.cjs` sur le banc (le dossier montre la carte). Attendu : tout vert.
- [ ] **Step 6 :** commit `Suivi franchisé : état d'intégration et premier e-mail du suivi`.

### Task 2 (CRM) : le client du cockpit, l'interrupteur et le lien signé

**Files:**
- Create: `app/crm/api/lib/sf_cockpit.php`
- Modify: `app/crm/api/index.php` (colonne `crm_candidates.suivi_franchise_le DATETIME NULL` par la garantie de colonnes `crm_colonnes_garanties` ; `read_state` rend `suiviFranchiseLe` ; `/settings` rend `suiviFranchise: {actif: bool, page: string}` ; routes de Task 2)
- Create: `app/crm/api/tools/test-sf-bascule.php` (CLI seul, refuse hors `PHP_SAPI === 'cli'`) et son faux cockpit `tools/fixtures/faux-cockpit-integration.php` (lancé par `php -S`, comme ceux du plan 3)
- Modify: `app/crm/web/src/api.ts`, `data.ts` (`Candidate.suiviFranchiseLe?: string`)

**Interfaces:**
- Consumes: `sf_relais_actif(): bool`, `sf_relais_requete(string $method, string $url, array $entetes, string $corps, int $delai = 20): array`, `nl_cockpit_base(): string`, `cles_jeton_service(): string`, `crm_current_user()`.
- Produces:
  - `sf_bascule_active(): bool` — `sf_relais_actif()`.
  - `sf_cockpit(string $method, string $chemin, ?array $corps = null, int $delai = 8): array` → `['code' => int, 'json' => ?array, 'erreur' => ?string]`. Adresse = `nl_cockpit_base() . '/formation/suivi-franchise/integration/' . $chemin`. `$chemin` est vérifié par `^[a-z-]+(/\d+)?$`, sinon `InvalidArgumentException`. Jeton vide ⇒ `['code' => 0, 'erreur' => 'jeton']`, rien ne part. Code 0 = injoignable.
  - `sf_page_cockpit(): string` — `preg_replace('#/api/cockpit/?$#', '', rtrim(nl_cockpit_base(), '/')) . '/suivi-franchise/'`.
  - `sf_lien_dossier(int $dossierId, string $nom): string` — `sf_page_cockpit() . '?de=' . <jeton> . '#dossier?id=' . $dossierId`. Le jeton a la forme lue par le cockpit (`formation/src/suivi_franchise/qui.php`, `sf_jeton_lire`) : `base64url(json{nom, fonction: 'Recrutement & développement', exp: time()+300}) . '.' . hash_hmac('sha256', <charge>, cles_jeton_service())`. Avec `$dossierId` 0 : la page des dossiers, sans `#…`.
  - Routes CRM (session exigée) :
    - `GET /suivi-franchise/etat` → `{actif, cockpit: {joignable, actif, migration}}` ;
    - `PUT /suivi-franchise/bascule {actif: bool}` (administrateur, `require_crm_admin`). L'allumage est refusé (409 `cockpit`, avec la raison) tant que `GET integration/etat` ne rend pas `actif: true` et `migration: true`. Il écrit `sf_apps_cockpit`, puis `audit_log('sf_bascule', …)` ;
    - `GET /suivi-franchise/lien?cand=<id>` → `{url}` (404 `pas_passe` si le dossier n'a pas de `suivi_franchise_le`).
  - `api.ts` : `lireEtatSuivi()`, `basculerSuivi(actif)`, `lienSuivi(candId)`, et `Settings.suiviFranchise`.

- [ ] **Step 1 :** écrire `test-sf-bascule.php`. Il lance deux `php -S` : le faux cockpit, et une entrée réduite qui charge les fonctions sans base. Assertions :
  - `sf_cockpit('GET','etat')` envoie `X-Service-Token`, à l'URL `…/formation/suivi-franchise/integration/etat` ;
  - `sf_cockpit('GET','../x')` lève ;
  - jeton vide ⇒ code 0 `jeton`, aucune requête reçue par le faux cockpit ;
  - faux cockpit arrêté ⇒ code 0 en moins de 9 s ;
  - `sf_lien_dossier(12,'Jean Test')` : `?de=` se relit avec l'algorithme de `sf_jeton_lire` (recopié dans le test), `exp` ≤ `time()+300`, finit par `#dossier?id=12`.
- [ ] **Step 2 :** lancer, voir échouer.
- [ ] **Step 3 :** implémenter `sf_cockpit.php`, la colonne, `read_state`, `/settings`, les trois routes, `api.ts`.
- [ ] **Step 4 :** test : `PUT /suivi-franchise/bascule {actif:true}` refusé tant que le faux cockpit répond `actif: false` ; accepté ensuite ; `{actif:false}` toujours accepté. Exécuter la route par une entrée qui ne charge que le nécessaire, ou tester la fonction `sf_bascule_ecrire(bool $actif): array` qu'elle appelle.
- [ ] **Step 5 :** tous les tests du CRM, `php -l`, `npx tsc -b`. Attendu : vert.
- [ ] **Step 6 :** commit `Suivi franchisé : client du cockpit, interrupteur de bascule et lien signé`.

### Task 3 (CRM) : le passage de relais

**Files:**
- Modify: `app/crm/api/lib/sf_cockpit.php` (`sf_passer`, `sf_rattraper`)
- Modify: `app/crm/api/index.php` (route `POST /suivi-franchise/passer` ; `crm_passes` appelle `sf_rattraper()` une fois par heure, drapeau `sf_rattrapage_last`) ; `app/crm/api/lib/legal.php` (dépôt de la pièce `contrat-docusign` : `sf_passer` après l'enregistrement, son échec ne fait pas échouer le dépôt)
- Test: `app/crm/api/tools/test-sf-bascule.php` (cas « passer »), contre une base locale `crm_test` (MariaDB). Le test crée lui-même les seules tables et colonnes dont il a besoin.

**Interfaces:**
- Consumes: `sf_cockpit()`, `sf_bascule_active()`, `proj_etape_signature()`, `legal_suivi()` (date de la pièce `contrat-docusign`), `write_state` et son verrou `state_rev` (`FOR UPDATE`, +1).
- Produces:
  - `sf_passer(int $candId, ?string $par = null): array` →
    - succès : `['ok' => true, 'id' => int, 'pin' => string, 'lien' => string, 'cree' => bool]` ;
    - échec : `['ok' => false, 'code' => int, 'erreur' => string, 'message' => string]`.
  - Comportement de `sf_passer` :
    - basculé seulement (sinon `['ok' => false, 'erreur' => 'eteint']`) ;
    - fiche ouverte, signée (étape Signature validée ou pièce `contrat-docusign`), sinon 409 `pas_signe` ;
    - corps envoyé : `{candId, nom, email, telephone, lang, oppId, ville, consultant: $par ?? nom du compte connecté, signeLe: AAAA-MM-JJ (date de validation de Signature, sinon date de la pièce, sinon aujourd'hui), crmUrl: crm_public_url}` ;
    - succès : `suivi_franchise_le = COALESCE(suivi_franchise_le, NOW())`, `state_rev` + 1, une note au fil « Passé au Suivi franchisé » (étiquette « Suivi franchisé », auteur `$par`) seulement quand `cree` ;
    - messages en clair pour `homonyme`, `countdown_existant`, `crm_url`, `inactif`, injoignable.
  - `POST /suivi-franchise/passer {cand}` → le résultat de `sf_passer` (code HTTP = `code` en échec).
  - `sf_rattraper(): array` → `{passes, echecs}`. Fiches signées, ouvertes, sans `suivi_franchise_le`, 10 au plus, et seulement celles dont le dernier échec n'est pas un 409. Les 409 sont gardés dans le réglage `sf_rattrapage_refus` (`{candId: erreur}`) et retentés seulement par le bouton.

- [ ] **Step 1 :** tests sur `crm_test` + faux cockpit.
  - Éteint : `sf_passer` = `eteint`, aucune requête.
  - Basculé, fiche signée : corps reçu par le faux cockpit = les champs ci-dessus ; `suivi_franchise_le` posé ; note au fil ; `state_rev` + 1.
  - Rejoué : même `id` / `pin`, `cree: false`, pas de seconde note.
  - Faux cockpit en 409 `homonyme` : pas de marque, message « Deux dossiers portent ce nom dans le Suivi franchisé… ».
  - Cockpit arrêté : pas de marque, `erreur: injoignable`.
  - Fiche pas signée : 409 `pas_signe`.
  - `sf_rattraper` : passe une fiche signée, ignore une fiche en refus 409.
- [ ] **Step 2 :** voir échouer. **Step 3 :** implémenter. **Step 4 :** voir passer, plus les tests existants.
- [ ] **Step 5 :** commit `Suivi franchisé : passage de relais du CRM (validation, dépôt DocuSign, rattrapage)`.

### Task 4 (CRM) : ce que le CRM lit chez le cockpit

**Files:**
- Modify: `app/crm/api/lib/guides.php` (`gd_countdown` et `gd_pack` : basculé, lien, PIN, ouverture et points par `GET integration/guide/{candId}`) ; `app/crm/api/lib/formation.php` (les `fmt_*_html` qui restent au CRM, `formateur_<n>`) ou la lecture `/doc-valeurs` ; `app/crm/api/lib/reseau.php` (l. ~222 : l'ouverture par `GET integration/emplacement/{opp}`, mémorisée pour la requête) ; `app/crm/api/lib/recherche.php` (sources `countdown` et `formateur` sautées une fois basculé) ; `app/crm/api/lib/projets.php` (`proj_a_signe`), `app/crm/web/src/data.ts` (`aSigne`) et leurs lecteurs.
- Test: `test-sf-bascule.php` (cas « lire »)

**Interfaces:**
- Consumes: `sf_cockpit()`, `sf_bascule_active()`, `Candidate.suiviFranchiseLe`.
- Produces:
  - `sf_guide_dossier(int $candId): ?array` → la réponse du cockpit `{points, lien, pin, ouverture}`, ou null (404 ou injoignable). Mémorisée pour la requête.
  - `sf_formateurs_dossier(int $candId): ?array` → `{blocs: {n: nom}}` ou null. Basculé, une valeur du cockpit l'emporte sur `crm_doc_valeurs.formateur_<n>`.
  - `gd_pack` basculé sans `suivi_franchise_le` ⇒ `['error' => 'pas_passe', 'message' => 'Envoyez d’abord le dossier au Suivi franchisé.']` (422). Avec un dossier passé, le lien et le PIN viennent du cockpit.
  - `aSigne(c, sig)` et `proj_a_signe` : vrais aussi quand `suiviFranchiseLe` / `suivi_franchise_le` est posé. Leurs lecteurs actuels (newsletters « signés », `legal_suivi`, Candidats franchisés, badge Formulaire) suivent sans autre changement.
  - Éteint : chaque lecture reste celle d'aujourd'hui (tables `crm_cdn_*` par les vues).

- [ ] **Step 1 :** tests (faux cockpit) :
  - `gd_html` basculé = points et QR du faux dossier, sans lire `crm_cdn_projets` (table absente de `crm_test`) ;
  - réseau basculé = ouverture du faux cockpit ;
  - pack refusé sans passage ;
  - éteint = lectures d'aujourd'hui (tables du test).
- [ ] **Step 2–4 :** échouer, implémenter, passer.
- [ ] **Step 5 :** `grep -n "crm_cdn_\|crm_fmt_\|crm_exam_\|crm_gd_" app/crm/api/index.php app/crm/api/lib/{reseau,recherche,projets,legal}.php`. Chaque ligne restante est dans une branche « éteint » (commentaire `// éteint seulement`) ou une reprise passée sous drapeau.
- [ ] **Step 6 :** commit `Suivi franchisé : le CRM lit le cockpit (guides, pack, formateurs, réseau, signés)`.

### Task 5 (CRM) : ce que le CRM demande au cockpit

**Files:**
- Modify: `app/crm/api/index.php` — `candidat_effacement`, `candidat_recommencer`, `candidat_remise_dip`, route `/candidates/rename`
- Test: `test-sf-bascule.php` (cas « demander »)

**Interfaces:**
- Consumes: `sf_cockpit()`, `sf_bascule_active()`.
- Produces:
  - Basculé, pour une fiche qui a `suivi_franchise_le` :
    - les trois fonctions appellent `DELETE integration/dossiers/{candId}` AVANT leur transaction : 200 ou 404 = on continue ; autre chose = rien n'est fait, réponse 409 `suivi_franchise_injoignable` (message nommé) ;
    - elles n'effacent plus elles-mêmes les lignes `crm_cdn_*` / `crm_fmt_*` / `crm_gd_*` / `crm_exam_*` de ce dossier ;
    - la simulation (`$appliquer = false`) liste « Dossier du Suivi franchisé (cockpit) » et n'appelle rien.
  - `candidat_recommencer` et `candidat_remise_dip` vident aussi `suivi_franchise_le`.
  - Renommage basculé : `PUT integration/dossiers/{candId} {nom}` d'abord. 404 = on continue ; 409 `homonyme` = refus 409 du CRM ; injoignable = refus 409 `suivi_franchise_injoignable`. Le CRM ne renomme plus lui-même `crm_fmt_suivis`, `crm_fmt_validations`, `crm_fmt_photos`.
  - Éteint : inchangé.

- [ ] **Step 1 :** tests :
  - effacement basculé, cockpit 200 : la fiche part, une requête DELETE reçue ;
  - cockpit 404 : la fiche part ;
  - cockpit arrêté : la fiche reste, 409 ;
  - renommage basculé, cockpit 409 : nom inchangé au CRM ;
  - éteint : aucune requête.
- [ ] **Step 2–4 :** échouer, implémenter, passer.
- [ ] **Step 5 :** commit `Suivi franchisé : effacement, recommencement, remise au DIP et renommage demandés au cockpit`.

### Task 6 (CRM) : les écrans basculés

**Files:**
- Modify: `app/crm/web/src/App.tsx` (`advanceStage` : basculé, la validation de l'étape Signature appelle `POST /suivi-franchise/passer` et ne change pas `stageIdx`, plus de `creerCountdown` ; les gestes de validation des étapes d'après Signature sont absents) ; `FicheCandidat.tsx` (pastille « Suivi franchisé · <étape> · J-n ↗ » à côté de la formule, colonne fixe ; « Envoyer au Suivi franchisé » quand signé sans `suiviFranchiseLe` ou après un échec) ; `AssistantContrat.tsx` (basculé : s'arrête à l'étape Signature — « Le contrat est signé », « Ouvrir dans le Suivi franchisé ↗ », « ＋ Avenant » ; pas de `creerCountdown`, pas d'étape « Countdown et PIN ») ; `Navigation.tsx` / `App.tsx` (rail SUIVI CANDIDAT FRANCHISÉ : « Suivi franchisé ↗ » = `lienSuivi(0)` ; masqués : Application mobile, Paramètres › Countdown, Candidats franchisés › Countdown et tâches / Pack et examen ; un ancien lien vers eux mène à une carte « Dans le Suivi franchisé » + « Ouvrir ↗ ») ; `CommandBar.tsx` (mêmes entrées) ; `parametres.ts` + `SettingsHub` (Connexions › Données du réseau › « Suivi franchisé » : état, « Basculer » / « Revenir au CRM », administrateur seulement).
- Modify: `app/crm/api/index.php` (`GET /suivi-franchise/dossier?cand=` → `GET integration/dossiers/{id}` mémorisé 60 s pour la pastille ; 404 → `{passe: false}`)

**Interfaces:**
- Consumes: `Settings.suiviFranchise.actif`, `lireEtatSuivi`, `basculerSuivi`, `lienSuivi`, `Candidate.suiviFranchiseLe`, routes des Tasks 2 et 3.
- Produces: `lireDossierSuivi(candId): Promise<{passe: boolean, etape?: number, etapeNom?: string, total?: number, ouverture?: string|null, joursRestants?: number|null, statut?: string}>`.

- [ ] **Step 1 :** implémenter (éteint ⇒ rendu identique : chaque changement est sous `suiviFranchise?.actif`).
- [ ] **Step 2 :** `npx tsc -b` et `npm run build` dans `app/crm/web`. Attendu : sans erreur.
- [ ] **Step 3 :** recette Playwright (1440 × 900 puis 390 × 844, `isMobile`), CRM local avec le faux cockpit. Interrupteur éteint : captures avant/après identiques sur la fiche, le rail, l'assistant. Basculé :
  - la fiche signée montre la pastille ;
  - « Valider l'étape » de Signature dit « Envoyer au Suivi franchisé » ;
  - l'assistant s'arrête à Signature ;
  - le rail montre « Suivi franchisé ↗ » ;
  - `#/application-mobile` montre la carte « Dans le Suivi franchisé ».
  Captures `sf4-*.png` dans le dossier de travail du plan, relues.
- [ ] **Step 4 :** commit `Suivi franchisé : écrans du CRM basculés (pastille, assistant arrêté à la signature, rail)`.

### Task 7 : relais renforcé, diagnostic et procédure de bascule

**Files:**
- Modify: `app/crm/api/lib/sf_relais.php` (constats M4–M8 du plan 3) :
  - `X-Content-Type-Options` transmis ;
  - `session_write_close()` dès que le relais est retenu ;
  - méthodes permises GET, POST, DELETE, HEAD, sinon 405 ;
  - pas de corps ni de `Content-Length` en HEAD ;
  - délai 45 s pour `/app/projet`, `/formation-app/rapport`, `/formation-app/attestation`, 20 s ailleurs.
- Create: `app/crm/api/tools/diag-sf-bascule.php` (CLI, lecture seule, aucune donnée personnelle) + workflow `.github/workflows/diag-sf-bascule.yml` (SSH/stdin comme `diag-agences-mails.yml`). Il affiche :
  - la forme de `pil_api_url` (https par nom ⇒ ok ; https par IP ⇒ « 502 permanent ») ;
  - `GET integration/etat` ;
  - `GET formation/suivi-franchise/app/projet` sans session, par `sf_relais_requete` + jeton : 503 tant que `sf.actif` ≠ 1, 401 `acces` ensuite ;
  - l'état de `sf_apps_cockpit` ;
  - le nombre de fiches signées sans `suivi_franchise_le` ;
  - les limites PHP (`post_max_size`, `upload_max_filesize`, `max_execution_time`).
- Modify: `app/crm/api/index.php` : `GET /suivi-franchise/diag` (administrateur) → `{https: bool, remoteAddr: string, proxy: bool}`. Ce que voit PHP pour la requête : `HTTPS`, `REMOTE_ADDR`, et la présence d'un `X-Forwarded-For`.
- Create: `formation/docs/BASCULE-SUIVI-FRANCHISE.md` (consultant_BO) : la procédure, chaque point avec sa commande et son résultat attendu.
  - Avant :
    - CRM mis en ligne (Tasks 2–7) ;
    - cockpit mis en ligne ;
    - `apache2ctl -t` ;
    - `curl` de `/suivi-franchise/api/app/projet` (503 attendu) ;
    - diagnostic `diag-sf-bascule` ;
    - `GET /suivi-franchise/diag` sur la production : `https: true`, `proxy: false`.
  - Allumage, dans un même créneau calme :
    1. Réglages du cockpit › rejouer la reprise, bilan sans erreur ;
    2. `sf.actif` = 1 ;
    3. CRM › Paramètres › Suivi franchisé › Basculer.
  - Le jour même :
    - un vrai téléphone qui a l'application installée garde son PIN ;
    - une notification de test arrive ;
    - le QR d'un Guide pré-ouverture signé s'ouvre ;
    - l'application des formateurs se recharge ;
    - Examen et Compétences s'ouvrent ;
    - un nouveau contrat signé arrive dans le cockpit ;
    - le premier e-mail du suivi part ;
    - « Arrêter » dans le cockpit ferme la fiche du CRM.
  - Le lendemain : les rappels J-7 / J-1 / matin partent UNE fois, du cockpit (journal du cockpit, rien du côté CRM).
  - Retour en arrière :
    1. CRM › Revenir au CRM ;
    2. `sf.actif` = 0.
    Les dossiers avancés dans le cockpit entre-temps restent sur « Signature » au CRM : les relever avant.
- Test: `php app/crm/api/tools/test-sf-relais.php` (nouveaux cas : HEAD sans corps, méthode PUT = 405, nosniff transmis, délai long choisi pour `/app/projet`).

- [ ] **Step 1 :** nouveaux cas du relais. **Step 2 :** échouer. **Step 3 :** implémenter. **Step 4 :** passer (et les 87 cas existants).
- [ ] **Step 5 :** `diag-sf-bascule.php` lancé en local contre le faux cockpit : chaque ligne lisible, aucun nom ni e-mail.
- [ ] **Step 6 :** la procédure écrite, relue contre la spec (§ « La bascule ») et contre ce plan.
- [ ] **Step 7 :** commits :
  - CRM : `Suivi franchisé : relais renforcé et diagnostic de bascule` ;
  - cockpit : `Suivi franchisé : procédure de bascule`.
