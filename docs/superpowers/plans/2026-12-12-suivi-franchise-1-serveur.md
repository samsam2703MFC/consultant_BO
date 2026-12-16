# Suivi franchisé — plan 1 sur 4 : le serveur du cockpit Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Porter dans `formation/src/suivi_franchise/` le code serveur du CRM qui sert après la signature (countdown, formation, examen, guides), renommer ses tables `crm_…` → `for_…`, reprendre les données, et ouvrir les routes d'intégration des deux côtés — sans que personne ne voie encore de changement.

**Architecture:** Le code du CRM est recopié TEL QUEL dans l'espace de noms PHP `SuiviFranchise` ; un fichier `socle.php` du même espace redéfinit les fonctions du CRM qu'il appelle (`db()`, `setting()`, `smtp_send()`…) sur les services du cockpit, si bien que le code porté ne change que par ses noms de tables et ses lectures de données du CRM. Un seul point d'entrée `sfRoute()` / `sfRoutePublique()` / `sfRouteIntegration()` retire le préfixe `/formation/suivi-franchise` et passe le reste du chemin, inchangé, aux fonctions de route portées. Tout reste ÉTEINT (réglage `sf.actif`) jusqu'au plan 4.

**Tech Stack:** PHP 8.3 sans framework (cockpit `consultant_BO`), MySQL 8 / MariaDB, base `atelierby_db` partagée ; CRM PHP 8.4 (`atelier-espace-candidat`).

**Spec:** `docs/superpowers/specs/2026-12-12-suivi-franchise-design.md` (dépôt `consultant_BO`). Maquette : `formation/docs/maquettes/suivi-franchise/`.

## Les quatre plans

1. **Ce plan** — serveur du cockpit, tables, reprise, routes d'intégration (cockpit + CRM, additives). Mise en ligne : rien ne change pour personne.
2. Écrans du cockpit (`/suivi-franchise/`, rail, dossiers, dossier avec moteur d'étapes, countdown, formation, examens, renouvellements, équipes, réglages, agenda) — vanilla JS au design system du cockpit.
3. Les deux applications React déménagées dans `formation/apps/suivi-franchise/`, construites, servies aux adresses du CRM (`/crm/app/`, `/crm/formation/`, `/crm/api/app/*`, `/crm/api/formation-app/*`).
4. Bascule au CRM : passage de relais, lectures par l'API, retrait des modules et écrans, `sf.actif` = 1, puis retrait des vues de compatibilité.

## Global Constraints

- Tables du domaine : préfixe `for_` ; nouvelles : `for_sf_*`, `for_fmt_designations`. Création par `CREATE TABLE IF NOT EXISTS … ENGINE=InnoDB DEFAULT CHARSET=utf8mb4` dans une fonction `ensure…()` gardée par un `static`.
- Clés : seulement par `shared/src/erp_cles.php` (`erpCle`, `erpClesLire`, `erpCleEcrire`) ; aucune requête SQL sur `erp_cles` ailleurs (`php shared/bin/tests_cles_acces.php`).
- Tout le code porté est dans `namespace SuiviFranchise;` (exempté de `tests_noms_globaux.php`) ; les fichiers non namespacés (routes branchées dans `index.php`) n'ont que des noms préfixés `sf`.
- Aucun ancien nom renommé (`crm_cdn_*`, `crm_fmt_*`, `crm_exam_ouverture`, `crm_exam_passage`, `crm_gd_*`) ne reste dans `*/src`, `*/bin` (test de `shared/bin/tests.php` §11).
- Le cockpit ne lit des tables du CRM (`crm_candidates`, `crm_stages`, `crm_users`, `crm_doc_valeurs`, `crm_settings`, `crm_translations`) QUE dans la reprise unique (Task 3) ; ensuite, par l'API du CRM (jeton de service).
- Rien d'actif avant le plan 4 : `sf.actif` absent ou `'0'` ⇒ pas de passe (rappels, e-mails « en retard »), pas de création par passage de relais, routes publiques des applications non branchées.
- Textes fixes FR / NL / EN : recopiés tels quels ; aucun texte d'aide ajouté.
- Commits : fin de message `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` + `Claude-Session: https://claude.ai/code/session_01BN39E5RVDhHt4DRHvTLMkV`. Branche `claude/suivi-franchise` (consultant_BO, PR vers `claude/new-session-deedox`) ; `claude/wonderful-wright-g4wx2r` (CRM).

## Review Focus

- **Deux moteurs vivants en même temps** : tant que `sf.actif` ≠ `'1'`, le CRM tourne encore sur les vues ; le cockpit ne doit envoyer AUCUN rappel ni e-mail « en retard » (sinon chaque franchisé reçoit tout en double). Test : `sf_passe()` rend `['actif' => false]` et n'écrit rien.
- **Écritures du CRM à travers les vues** : `INSERT … ON DUPLICATE KEY UPDATE`, `LAST_INSERT_ID()`, `CREATE TABLE IF NOT EXISTS crm_cdn_…` et `SHOW COLUMNS` doivent marcher sur les vues tant que le CRM n'est pas basculé. Test sur le banc (Task 2).
- **Homonymes** : la reprise rattache par nom ; deux fiches du même nom ⇒ dossier NON rattaché et nommé dans le bilan, jamais rattaché au hasard. Test Task 3.
- **Passage de relais rejoué** : le même `candId` envoyé deux fois (double clic, nouvel essai réseau) ⇒ un seul dossier, un seul countdown, le même PIN rendu. Test Task 5.
- **Clés VAPID et `cdn_cle`** : la reprise recopie EXACTEMENT la paire du CRM (pas une nouvelle) ; une paire déjà présente côté `frm` n'est jamais écrasée. Test Task 3.

---

### Task 1: Le socle de l'espace de noms et le schéma des nouvelles tables

**Files:**
- Create: `formation/src/suivi_franchise/socle.php`
- Create: `formation/src/suivi_franchise/schema.php`
- Create: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Produces (namespace `SuiviFranchise`, signatures identiques à celles du CRM pour que le code porté les appelle sans changement) :
  - `db(): \PDO` → `\Db::pdo()`
  - `body(): array` → `\body()`
  - `setting(string $k, $def = null)` / `setting_put(string $k, $v): void` → `\setting('sf.' . $k)` / `\settingEcrire('sf.' . $k, …)` ; exceptions : `crm_public_url` lu par `sf_crm_url()` (Task 4).
  - `audit_log(string $action, string $ref, string $detail = ''): void` → `\journalAdd('suivi-franchise', $action, $ref, $detail)`
  - `smtp_configured(): bool`, `smtp_send(string $to, string $subject, string $html, array $attachments = [], ?string $replyTo = null): bool` → `\Smtp::configured()`, `\Smtp::envoyer(...)` (pièces converties au format de `Smtp::envoyer`)
  - `mail_html_for(string $html, string $lang = 'fr'): string` → `\docMail([...])`
  - `sms_api_send(string $to, string $text): array` → `\smsPartir($to, $text)` ; rend `['ok' => bool, 'id' => ?string, 'error' => ?string]` (clés du CRM)
  - `push_vapid(): ?array`, `webpush_send(array $sub, array $payload): array` → clés `frm` `sf_vapid_public` / `sf_vapid_private` (Task 3) et la mécanique RFC 8291/8292 de `shared/src/push.php` (extraire au besoin une fonction `pushEnvoyerAvec(array $ab, array $charge, array $vapid): array` dans `shared/src/push.php`, `pushEnvoyer` l'appelant avec `pushVapid()`)
  - `docpdf_rendre(string $html, array $o = []): array` → `\rapPdfRendu($html, $o)` ; rend `['pdf' => ?string, 'erreur' => ?string]`
  - `tr_lookup(string $fr, string $lang, string $ctx = ''): ?string`, `tr_store(...)`, `tr_text(...)`, `tr_hash(string $s): string` → table `for_sf_traductions` (même clé que le CRM : empreinte du français) ; `tr_ai_lot` → `\Anthropic::json` (un lot, le reste en français)
- Produces `ensureSuiviFranchise(): void` (schema.php) créant :
  - `for_sf_dossiers` (id, cand_id INT UNIQUE, nom, email, telephone, lang CHAR(2), opp_id INT NULL, ville, consultant, signe_le DATE, etape_idx INT, etape_dates JSON, jalons_etat JSON, statut ENUM('ouvert','arrete','abouti') DEFAULT 'ouvert', motif, cree_le, maj_le)
  - `for_sf_fil` (id, dossier_id, sens ENUM('sortant','entrant','note'), canal ENUM('email','sms','note'), objet, texte, a, statut, par, cree_le, ext_id NULL)
  - `for_sf_etapes` (id, position, nom, couleur_phase, jalons JSON, delai_min, delai_unite, delai_depuis, owner_noms JSON, mail_objet, mail_corps, sms_corps, actif)
  - `for_fmt_designations` (dossier_id, bloc INT, nom, email, PRIMARY KEY(dossier_id, bloc))
  - `for_sf_traductions` (h CHAR(64), lang CHAR(2), txt TEXT, origine, PRIMARY KEY(h, lang))

- [ ] **Step 1: Write the failing test** `formation/bin/tests_suivi_franchise.php` — en tête, si `getenv('SF_TEST_DSN')` est vide : `echo "  (ignoré : SF_TEST_DSN absent)\n"; exit(0);` ; sinon doublure `Db` sur ce PDO MySQL (base de test vide), doublures `setting`, `settingEcrire`, `journalAdd`, `body`, `erpCle`, `erpClesLire`, `erpCleEcrire` comme `tests_mediatheque.php`. Cas :
  - `ensureSuiviFranchise()` deux fois ⇒ les cinq tables existent, aucune erreur ;
  - `SuiviFranchise\setting_put('x', 'y'); SuiviFranchise\setting('x') === 'y'` et la clé écrite est `sf.x` ;
  - `SuiviFranchise\tr_store('Bonjour', 'nl', 'Goeiedag'); tr_lookup('Bonjour', 'nl') === 'Goeiedag'`, `tr_lookup('Bonjour', 'en') === null`.
- [ ] **Step 2: Run** `SF_TEST_DSN='mysql:host=127.0.0.1;dbname=sf_test' SF_TEST_USER=… php formation/bin/tests_suivi_franchise.php` — Expected: KO (fichiers absents).
- [ ] **Step 3: Implement** `socle.php` et `schema.php` (interfaces ci-dessus).
- [ ] **Step 4: Run** le test — Expected: tous `ok`, sortie 0. Puis `php shared/bin/tests_noms_globaux.php` — Expected: ok.
- [ ] **Step 5: Commit** `git add formation/src/suivi_franchise formation/bin/tests_suivi_franchise.php shared/src/push.php && git commit -m "Suivi franchisé : socle de l'espace de noms et schéma"`

### Task 2: Migration 008 — tables renommées, vues de compatibilité

**Files:**
- Create: `shared/db/migrations/008_suivi_franchise_tables.php`
- Modify: `shared/src/reorg_tables.php` (groupe `'SF'`)
- Modify: `shared/bin/tests.php:296` (`'SF' => 'for_'` dans `$prefixes`)
- Test: `formation/bin/tests_suivi_franchise.php` (section « migration »)

**Interfaces:**
- Produces `REORG_TABLES['SF']` = les 18 paires exactes : `crm_cdn_modele, crm_cdn_projets, crm_cdn_points, crm_cdn_pieces, crm_cdn_acces, crm_cdn_pin_essais, crm_cdn_push, crm_cdn_notifs, crm_cdn_events` → `for_cdn_…` ; `crm_fmt_suivis, crm_fmt_formateurs, crm_fmt_validations, crm_fmt_photos` → `for_fmt_…` ; `crm_exam_ouverture` → `for_exam_ouverture`, `crm_exam_passage` → `for_exam_passage` ; `crm_gd_equipe, crm_gd_recyclages, crm_gd_rappels` → `for_gd_…`.
- Produces la migration : `'up'` = `migrationRenommer(REORG_TABLES['SF'])` puis, pour chaque paire renommée, `CREATE OR REPLACE VIEW <ancien> AS SELECT * FROM <nouveau>` ; `'down'` = `DROP VIEW IF EXISTS` de chaque ancien nom puis `migrationRendre(REORG_TABLES['SF'])`. Une table absente (base sans CRM) est passée, dite dans le bilan.

- [ ] **Step 1: Write the failing test** (section « migration », sur la base de test) : créer `crm_cdn_projets (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) UNIQUE, pin CHAR(6) UNIQUE, ouverture DATE NULL)` et une ligne ; exécuter `up` ⇒ `for_cdn_projets` a 1 ligne ; `crm_cdn_projets` est une VUE (`information_schema.VIEWS`) ; à travers la vue : `INSERT INTO crm_cdn_projets (prospect, pin) VALUES ('B','222222') ON DUPLICATE KEY UPDATE pin = VALUES(pin)` réussit et `LAST_INSERT_ID() > 0` ; `CREATE TABLE IF NOT EXISTS crm_cdn_projets (id INT)` ne lève pas ; `SHOW COLUMNS FROM crm_cdn_projets` rend `pin`. `down` ⇒ plus de vue, `crm_cdn_projets` est une table avec 2 lignes.
- [ ] **Step 2: Run** — Expected: KO (migration absente).
- [ ] **Step 3: Implement** la migration et le groupe `SF`.
- [ ] **Step 4: Run** le test, puis `php shared/bin/tests.php` — Expected: ok (préfixes, aucun ancien nom dans le code), `php shared/bin/migrer.php statut` liste `008`.
- [ ] **Step 5: Commit** `git commit -m "Suivi franchisé : migration 008 (tables crm_ → for_, vues de compatibilité)"`

### Task 3: La reprise unique (réglages, clés, étapes, dossiers, formateurs)

**Files:**
- Create: `formation/src/suivi_franchise/reprise.php`
- Test: `formation/bin/tests_suivi_franchise.php` (section « reprise »)

**Interfaces:**
- Consumes: `ensureSuiviFranchise()` (Task 1), tables `for_…` (Task 2).
- Produces `SuiviFranchise\sf_reprise(bool $ecrire): array` — idempotente, drapeau `sf.reprise_2026_12` (posé seulement si `$ecrire` et sans erreur), bilan `sf.reprise_2026_12_bilan`. `$ecrire = false` = simulation (rend le bilan, n'écrit rien). Elle :
  1. recopie les réglages de `crm_settings` vers `sf.<clé>` : `guides_regles`, `formation_poles`, `formation_repere`, `formation_blocs_heures`, `cdn_schema_v`, `cdn_modele_2026_10`, `cdn_bail_2026_10`, `cdn_societe_2026_12`, `formation_schema_v`, `guides_schema_v`, `docs_nl_2026_11` (une clé déjà présente côté `sf.` n'est pas écrasée) ;
  2. clés : `vapid_public` (réglage du CRM) + `vapid_private` et `cdn_cle` (`erpClesLire([...], 'rec')`) → `erpCleEcrire('sf_vapid_public', …, false, 'Suivi franchisé', 'frm')`, `sf_vapid_private` (secret), `sf_cdn_cle` (secret) — jamais par-dessus une valeur `frm` existante ;
  3. étapes : dans `crm_stages` (ordre), celles APRÈS la première dont le nom contient « signature » (insensible à la casse) → `for_sf_etapes` (nom, jalons, délais, `owner_ids` → noms par `crm_users`, objet / e-mail / SMS de l'étape) ; leurs traductions NL / EN (`crm_translations`, par empreinte du français) → `for_sf_traductions` ;
  4. dossiers : une ligne `for_sf_dossiers` par projet `for_cdn_projets` NON archivé (et par candidat `stage_idx` > Signature sans projet) — `cand_id` = l'id de LA fiche `crm_candidates` de même nom ; plusieurs fiches de ce nom ⇒ non rattaché, nommé dans `bilan.homonymes` ; identité (email, phone, lang, opp_id, ville de `crm_cd_opportunities`), `signe_le` = `stage_dates[sig]` (sinon `stageChangedAt`), `etape_idx` = position dans `for_sf_etapes` (0 = première étape d'après la signature ; -1 si le dossier n'y est pas encore), `etape_dates` / `jalons_etat` = les entrées d'après la signature, ré-indexées ; statut `abouti` si `closed` et motif `abouti`, `arrete` si `closed`, sinon `ouvert` ;
  5. formateurs : `crm_doc_valeurs` clés `formateur_<n>` du candidat → `for_fmt_designations` (nom ; e-mail de `for_fmt_formateurs` du même nom).

- [ ] **Step 1: Write the failing test** (base de test semée : `crm_stages` des 14 étapes de production — « Dossier reçu », … « DIP », « Bail », « Signature du contract », « Montage financier », « Formation », « Journée Test & Examen », « Soft Opening », « Ouverture » — ; deux candidats « Marie Dupont » (homonymes) et « Claire Test » `stage_idx` 10 avec `stage_dates {"8":"2026-10-14","9":"2026-11-20"}` ; un projet `for_cdn_projets` pour chacun ; `crm_doc_valeurs` `formateur_7` = « Anne P. » pour Claire ; `crm_settings vapid_public` = `PUB`, clés `rec` `vapid_private` = `PRIV`, `cdn_cle` = `K`). Assertions :
  - simulation : bilan `dossiers = 1`, `homonymes = ['Marie Dupont']`, rien écrit (`for_sf_dossiers` vide) ;
  - écriture : `for_sf_etapes` = 5 lignes, la 1re « Montage financier » ; Claire : `etape_idx = 1`, `signe_le = '2026-10-14'`, `etape_dates = {"0":"2026-11-20"}` ; `for_fmt_designations` (Claire, 7) = « Anne P. » ; `erpCle` doublure : `sf_vapid_public = PUB`, `sf_vapid_private = PRIV`, `sf_cdn_cle = K` ;
  - second appel : rien ne double (5 étapes, 1 dossier), et une clé `frm` déjà différente n'est pas écrasée.
- [ ] **Step 2: Run** — Expected: KO.
- [ ] **Step 3: Implement** `sf_reprise()`.
- [ ] **Step 4: Run** — Expected: ok.
- [ ] **Step 5: Commit** `git commit -m "Suivi franchisé : reprise unique des réglages, clés, étapes, dossiers et formateurs"`

### Task 4: Qui agit, l'équipe, le client de l'API du CRM

**Files:**
- Create: `formation/src/suivi_franchise/qui.php`
- Create: `formation/src/suivi_franchise/crm.php`
- Test: `formation/bin/tests_suivi_franchise.php` (section « qui »)

**Interfaces:**
- Produces `SuiviFranchise\sf_crm(string $methode, string $ressource, ?array $corps = null): ?array` — `rec_api_url` (via `erpCle`) + `/v1/integration/recrutement/` + ressource, en-tête `X-Service-Token: erpCle('erp_jeton_service')`, 8 s, `null` si muet (journalisé).
- Produces `SuiviFranchise\sf_crm_url(): string` — l'adresse publique du CRM (rendue par `sf_crm('GET', 'equipe')['crmUrl']`, gardée dans `sf.crm_public_url`).
- Produces `SuiviFranchise\sf_equipe(): array` — `[{nom, email, telephone, fonction, source: 'crm'|'erp'}]` : comptes actifs du CRM (`sf_crm('GET','equipe')`, gardés 10 min dans `sf.equipe_cache`, dernière lecture si muet) ∪ consultants de l'ERP (la requête de `shared/src/endpoints.php` autour de la ligne 6053 : `user_membership(app='CONSULTANT') ⨝ user_profile`), dédoublonnés par e-mail en minuscules, sinon par nom ; fonction : « Recrutement & développement » (crm) / « Consultant » (erp).
- Produces `SuiviFranchise\sf_qui(): array{nom: string, fonction: string}` — ordre : 1) cookie `sf_qui` (HMAC `hash_hmac('sha256', nom|fonction|exp, erpCle('erp_jeton_service'))`, 30 jours) ; 2) paramètre `?de=<base64url(json{nom,fonction,exp})>.<hmac>` posé par le CRM (même HMAC, `exp` ≤ 10 min) ⇒ vérifie, pose le cookie ; 3) identité de la console de l'ERP (`\accesIdentiteConsole()`, `display_name`) ⇒ fonction « Consultant » ; 4) arrivée par le portail Formation (`HTTP_REFERER` contenant `/formation/`) ⇒ `['nom' => 'Siège', 'fonction' => 'Formation']` ; 5) `['nom' => 'Siège', 'fonction' => '']`.
- Produces `SuiviFranchise\sf_par(): string` — « Pierre B. · Recrutement & développement » (ou « Siège ») : la valeur passée en `$user['name']` aux routes portées.

- [ ] **Step 1: Write the failing test** : doublure de `sf_crm` (variable globale de réponses) ; `sf_equipe()` avec CRM `[{nom:'Pierre B.', email:'PB@x.be'}]` et ERP `[{nom:'Pierre Boseret', email:'pb@x.be'}, {nom:'Nadia K.', email:'nk@x.be'}]` ⇒ 2 personnes, Pierre une seule fois (source crm) ; `sf_qui()` avec `$_GET['de']` signé valide ⇒ nom et fonction lus ; signé expiré (`exp` passé) ou HMAC faux ⇒ « Siège » ; CRM muet ⇒ `sf_equipe()` rend la dernière liste gardée.
- [ ] **Step 2: Run** — Expected: KO.
- [ ] **Step 3: Implement** `qui.php`, `crm.php`.
- [ ] **Step 4: Run** — Expected: ok.
- [ ] **Step 5: Commit** `git commit -m "Suivi franchisé : qui agit, l'équipe réunie, client de l'API du CRM"`

### Task 5: Le code porté — countdown, formation, examens, guides

**Files:**
- Create: `formation/src/suivi_franchise/countdown.php` (depuis `atelier-espace-candidat/app/crm/api/lib/countdown.php`)
- Create: `formation/src/suivi_franchise/formation.php` (depuis `lib/formation.php` : SAUF les fabricants de sections de documents `fmt_*_html`, `doc_nl*`, `fmt_formations_continues_html`, `fmt_qui_forme_html`, `fmt_catalogue_html`, `fmt_competences_html`, `fmt_plans_html`, `fmt_evaluations_html`, qui restent au CRM)
- Create: `formation/src/suivi_franchise/examens.php` (depuis `lib/examens.php` : SAUF `exm_sources_contrat` et sa route `sources-examen`, qui restent au CRM)
- Create: `formation/src/suivi_franchise/guides.php` (depuis `lib/guides.php` : SAUF `gd_html` et `gd_pack`, qui restent au CRM)
- Copy: `lib/cadre-bail-v4.pdf` → `formation/src/suivi_franchise/cadre-bail-v4.pdf`
- Test: `formation/bin/tests_suivi_franchise.php` (section « porté »)

**Interfaces:**
- Consumes: Tasks 1-4.
- Produces, dans `namespace SuiviFranchise`, les fonctions du CRM sous leurs noms d'origine (`countdown_route`, `app_route`, `cdn_*`, `formation_route`, `formation_app_route`, `fmt_*` restants, `examens_route`, `exm_app_route`, `exm_*`, `guides_route`, `gd_*`) avec ces seules modifications :
  - en tête `namespace SuiviFranchise;` ; noms de tables par le registre `SF` (sed sur les 18 noms) ;
  - lectures de `crm_candidates` / `crm_cd_opportunities` ⇒ `for_sf_dossiers` (clé `prospect` = `nom` du dossier ; `name` → `nom`, `phone` → `telephone`) ; `crm_users` ⇒ `sf_equipe()` ; `crm_stages` ⇒ `for_sf_etapes` ; `crm_doc_valeurs` `formateur_<n>` ⇒ `for_fmt_designations` ; `crm_messages` (traces « Countdown », note d'examen `exm_note_fil`) ⇒ `for_sf_fil` + `sf_crm('POST', 'fil', …)` ; `legal_suivi` / `crm_documents` (`gd_docs`, `gd_dossiers`) ⇒ `sf_crm('GET', 'dossier-documents?cand=…')` ;
  - banque des questions : `nl_cockpit_get('/formation/examens/banque')` ⇒ appel direct de la fonction du module `formation/src/examens.php` qui sert cette route (pas d'HTTP) ; `mo_ref_guides()` ⇒ la lecture locale du référentiel du portail Formation (`formation/src/referentiel_guides.php`) ;
  - `cdn_passe()` et `gd_passe()` commencent par `if (setting('actif') !== '1') return ['actif' => false];`.
- Le fichier `formation/bin/sf_port_verifier.php` (Create) : vérifie qu'aucun fichier de `formation/src/suivi_franchise/` ne cite `crm_candidates`, `crm_users`, `crm_stages`, `crm_doc_valeurs`, `crm_messages`, `crm_documents`, `crm_settings`, `crm_translations` HORS de `reprise.php`.

- [ ] **Step 1: Write the failing test** (section « porté ») : après `sf_reprise(true)` de la Task 3 — `countdown_route('POST', '/countdown/projets', ['name' => 'Test'])` avec corps `{prospect: 'Claire Test', ouverture: '2027-02-11'}` ⇒ projet créé, `pin` de 6 chiffres, points datés depuis le modèle (`for_cdn_points` > 0) ; même appel ⇒ `deja = true`, même id ; `cdn_passe(true)` ⇒ `['actif' => false]` et `for_cdn_notifs` vide ; `setting_put('actif','1')` puis `cdn_passe(true)` ⇒ `actif` absent du résultat ; `formation_route('GET', '/formation/suivi', …)` rend Claire avec le formateur du bloc 7 « Anne P. » ; `examens_route('POST', '/examens/ouvrir', …)` puis `GET /examens/dossier?prospect=Claire Test` ⇒ ouvert, 2 essais ; `php formation/bin/sf_port_verifier.php` ⇒ sortie 0.
- [ ] **Step 2: Run** — Expected: KO.
- [ ] **Step 3: Implement** — recopier les quatre fichiers, appliquer les modifications listées, rien d'autre.
- [ ] **Step 4: Run** le test, `php formation/bin/sf_port_verifier.php`, `php -l` sur chaque fichier — Expected: ok.
- [ ] **Step 5: Commit** `git commit -m "Suivi franchisé : code du CRM porté tel quel (countdown, formation, examens, guides)"`

### Task 6: Les routes du cockpit — session, publiques, intégration — et le passage de relais

**Files:**
- Create: `formation/src/suivi_franchise/routes.php` (NON namespacé : `sfRoute`, `sfRoutePublique`, `sfRouteIntegration`, `sfCharger`)
- Create: `formation/src/suivi_franchise/dossiers.php` (namespace : passage de relais et lectures du CRM)
- Modify: `shared/public/api/index.php` (require de `routes.php` à côté des modules de formation, l. 167-180 ; public avant la garde, l. ~408 ; `route()` par préfixe, l. ~621)
- Modify: `shared/src/erp_cles.php:92-99` (`erpRouteIntegration` : chemins d'intégration ci-dessous)
- Modify: `shared/src/trooper_service.php:31,39` (`TROOPER_INTERDITS` et `TROOPER_LIENS` : tout `/formation/suivi-franchise/`)
- Modify: `shared/bin/test_chargement.php` si une liste de fichiers y est tenue
- Test: `formation/bin/tests_suivi_franchise.php` (section « routes »)

**Interfaces:**
- `sfRoute(string $method, string $path): ?array` — préfixe `/formation/suivi-franchise/` ; `foRefus(403, …)` si `accesMode() !== 'ouvert'` et `accesIdentite()['role'] !== 'siege'` ; `ensureSuiviFranchise()` ; puis le reste du chemin (`/countdown…`, `/formation/suivi…`, `/examens…`, `/guides…`) aux routes portées avec `['name' => sf_par()]` ; `GET /formation/suivi-franchise/equipe` → `sf_equipe()` ; `GET /formation/suivi-franchise/qui` → `sf_qui()` ; `POST /formation/suivi-franchise/reprise` (siège) → `sf_reprise(body()['ecrire'] === true)`.
- `sfRoutePublique(string $method, string $path): ?array` — `/formation/suivi-franchise/app/…` → `app_route($method, '/app/…')`, `/formation/suivi-franchise/formation-app/…` → `formation_app_route(…)` ; rend `null` (rien de branché) tant que `setting('actif') !== '1'`.
- `sfRouteIntegration(string $method, string $path): ?array` — exige `erpJetonServiceOk()`, sinon 401 :
  - `POST /formation/suivi-franchise/integration/dossiers` corps `{candId, nom, email, telephone, lang, oppId, ville, consultant, signeLe, ouverture?}` ⇒ `SuiviFranchise\sf_dossier_recevoir(array $c): array{id, cree: bool, pin, lien, countdownId}` : crée `for_sf_dossiers` + `cdn_projet_creer` (PIN) ; même `candId` ⇒ le dossier existant, `cree = false`, rien de neuf ; refusée (409 `inactif`) tant que `actif` ≠ `'1'` ;
  - `GET …/integration/dossiers/{candId}` ⇒ `{etape, etapeNom, etapeIdx, total, ouverture, joursRestants, statut, lien}` ou 404 ;
  - `PUT …/integration/dossiers/{candId}` `{nom?, email?, telephone?, lang?}` ⇒ mise à jour de l'identité (renommage : `for_cdn_projets.prospect`, `for_fmt_*`, `for_exam_*`, `for_gd_*` suivent le nom) ;
  - `DELETE …/integration/dossiers/{candId}` ⇒ efface le dossier et tout ce qui s'y rattache (countdown complet comme `cdn_projet_supprimer`, `for_fmt_*`, `for_exam_*`, `for_gd_*`, `for_fmt_designations`, `for_sf_fil`) ;
  - `GET …/integration/emplacement/{oppId}` ⇒ `{ouverture, countdownId}` (Réseau) ;
  - `GET …/integration/guide/{candId}` ⇒ `{points: [...], lien, pin, ouverture}` (Guide pré-ouverture du CRM) ;
  - `GET …/integration/formateurs/{candId}` ⇒ `{blocs: {n: nom}}` (Guide des formations du CRM).

- [ ] **Step 1: Write the failing test** : `sfRouteIntegration('POST', '/formation/suivi-franchise/integration/dossiers')` sans jeton ⇒ 401 ; avec jeton et `actif` ≠ 1 ⇒ 409 ; `actif` = 1, corps `{candId: 42, nom: 'Karim Benali', …}` deux fois ⇒ même `id`, `cree` true puis false, même `pin` ; `GET …/dossiers/42` ⇒ `etapeIdx = 0`, `etapeNom = 'Montage financier'` ; `PUT …/dossiers/42 {nom: 'Karim Benali-Diallo'}` ⇒ `for_cdn_projets.prospect` suivi ; `DELETE …/dossiers/42` ⇒ plus aucune ligne pour ce dossier dans les `for_cdn_*`, `for_fmt_*`, `for_sf_*` ; `sfRoutePublique('POST', '/formation/suivi-franchise/app/connexion')` avec `actif` = 0 ⇒ `null` ; `php shared/bin/test_chargement.php` ⇒ ok.
- [ ] **Step 2: Run** — Expected: KO.
- [ ] **Step 3: Implement** `routes.php`, `dossiers.php`, branchements dans `index.php`, `erp_cles.php`, `trooper_service.php`.
- [ ] **Step 4: Run** le test, `php shared/bin/test_chargement.php`, `php shared/bin/tests_noms_globaux.php`, `php shared/bin/tests_cles_acces.php` — Expected: ok.
- [ ] **Step 5: Commit** `git commit -m "Suivi franchisé : routes (session, publiques, intégration) et passage de relais"`

### Task 7: Les passes du cockpit (cron)

**Files:**
- Modify: `shared/bin/deploy.sh` (bloc `/etc/cron.d/cockpit-rapports`, l. ~761-803 : une ligne toutes les 5 min, `curl` sur `127.0.0.1` avec `X-Service-Token`, comme `formation/bin/examens_cron.sh`)
- Create: `formation/bin/suivi_franchise_cron.sh`
- Modify: `formation/src/suivi_franchise/routes.php` (`POST /formation/suivi-franchise/integration/passe` ⇒ `cdn_passe()` + `gd_passe()`)
- Test: `formation/bin/tests_suivi_franchise.php` (section « passe »)

**Interfaces:**
- Produces `POST …/integration/passe` ⇒ `{actif: bool, countdown: array, guides: array}`.

- [ ] **Step 1: Write the failing test** : `actif` = 0 ⇒ `{actif: false}` et aucune ligne `for_cdn_notifs` ; `actif` = 1, un point du countdown daté d'hier non fait ⇒ une ligne `for_cdn_notifs`, rejouée ⇒ toujours une (une alerte part une fois).
- [ ] **Step 2: Run** — Expected: KO.
- [ ] **Step 3: Implement** la route, le script, la ligne de cron.
- [ ] **Step 4: Run** — Expected: ok ; `bash -n formation/bin/suivi_franchise_cron.sh` ok.
- [ ] **Step 5: Commit** `git commit -m "Suivi franchisé : passes du countdown et des guides (cron, éteintes jusqu'à la bascule)"`

### Task 8: Côté CRM — les routes d'intégration que le cockpit lit et écrit

**Files (dépôt `atelier-espace-candidat`, branche `claude/wonderful-wright-g4wx2r`):**
- Create: `app/crm/api/lib/suivi_franchise.php`
- Modify: `app/crm/api/index.php` (à côté des routes `v1/integration/recrutement/…` existantes, l. ~13530, sous `cles_jeton_service_ok`)
- Modify: `CLAUDE.md` (section « Suivi franchisé : le cockpit à part (12/12/2026) », courte)

**Interfaces (toutes sous `GET|POST /v1/integration/recrutement/…`, jeton de service, 401 sinon):**
- `GET equipe` ⇒ `{crmUrl: crm_public_url, equipe: [{nom, email, telephone}]}` (comptes `crm_users` actifs) ;
- `GET dossier-documents?cand=<id>` ⇒ `{contratSigneLe, pieces: {…}, documents: [{code, nom, le}]}` (lecture de `legal_suivi` pour ce candidat) ;
- `GET messages?cand=<id>&depuis=<date>` ⇒ messages entrants (e-mail, SMS) de la fiche depuis la date, avec leur statut SMS ;
- `POST fil` `{cand, canal, objet, texte, a, par}` ⇒ une ligne `crm_messages` sortante étiquetée « Suivi franchisé » au fil de la fiche ;
- `POST dossier-statut` `{cand, statut: 'arrete'|'ouvert'|'abouti', motif?, par}` ⇒ fermeture (sans e-mail, note « Arrêt parcours » / « Parcours abouti » au fil), réouverture ; `state_rev` avancé sous le verrou de `write_state`.

- [ ] **Step 1: Write the failing check** : script `app/crm/api/tools/diag-integration-sf.php` (lecture seule) qui appelle chaque route GET en local avec le jeton et affiche les codes ; sans route ⇒ 404.
- [ ] **Step 2: Run** sur le banc local du CRM — Expected: 404.
- [ ] **Step 3: Implement** `lib/suivi_franchise.php` et le branchement.
- [ ] **Step 4: Run** le script (200 avec jeton, 401 sans), `php -l`, `tools/check-traduction.sh`, `npx tsc -b` inchangé — Expected: ok.
- [ ] **Step 5: Commit** (dépôt CRM) `git commit -m "Intégration : routes lues et écrites par le Suivi franchisé"`
