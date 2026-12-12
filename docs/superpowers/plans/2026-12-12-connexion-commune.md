# Connexion commune par téléphone et SMS — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** une connexion par numéro de mobile et SMS pour tous les consultants du siège, une matrice consultant × portail,
et le passage d'un portail à l'autre sans se reconnecter.

**Architecture:** une bibliothèque copiée `erp_connexion.php` (tables `erp_`, session `erp_s`, tickets) dans le cockpit et
le CRM ; le cockpit envoie les SMS (par le CRM, SMSAPI), tient la page de connexion et la matrice, et ferme ses pages et
routes du siège ; le CRM échange un ticket contre sa session ; Troop lit `erp_s` (même hôte que le cockpit).

**Tech Stack:** PHP 8 sans framework (cockpit, Troop), PHP + React/Vite TS (CRM), JavaScript sans dépendance (pages du
cockpit), MySQL 8 en ligne (MariaDB en local pour les essais).

**Spec:** `docs/superpowers/specs/2026-12-12-connexion-commune-design.md` (maquettes : `docs/maquettes/connexion-commune/`).

## Global Constraints

- Six portails, dans cet ordre : `marketing, recrutement, formation, pilotage, agents, commercial`.
- Code à 6 chiffres + lien, valables 15 min, 5 essais par code ; session 24 h ; ticket 60 s, un seul usage.
- Freins : 3 SMS / 15 min et 10 / jour par numéro, 20 / 15 min par adresse IP ; réponse de l'envoi identique que le
  numéro ait un compte ou non.
- Texte du SMS FIXE : « L'Atelier By : votre code de connexion est 481 207. Ou ouvrez : <lien> — valable 15 min, ne le
  partagez pas. »
- Cookie `erp_s` : HttpOnly, Secure (sauf http local), SameSite=Lax, path=/, hôte seul ; la base ne garde que des
  empreintes sha256 (code, lien, session, ticket).
- Siège seulement : les routes des magasins (`accesRouteFranchise`) et les pages sans `data-siege="1"` restent ouvertes.
- La fermeture ne joue que lorsqu'au moins un compte administrateur ACTIF existe (personne n'est enfermé dehors) ;
  l'ancien mot de passe du siège vaut tant que `telephone_seule` = 0.
- Design system v2 ; aucun emoji en couleur ; textes en français.

## Review Focus

- Un numéro saisi « 0471 23 45 67 », « +32471234567 » ou « 0032 471… » désigne le même compte (test dans la tâche 1).
- Un code juste après 5 mauvais essais est refusé (le code est mort) (tâche 2).
- Un lien de SMS ouvert par un antivirus (GET) ne consomme rien (tâche 3 : la page poste le lien, la route est POST).
- Le dernier administrateur actif ne peut pas se retirer le droit ni se désactiver (tâche 4).
- Un compte désactivé perd ses sessions ouvertes au prochain appel, dans le cockpit ET le CRM (tâches 1 et 6).

---

### Task 1: bibliothèque commune `erp_connexion.php`

**Files:**
- Create: `shared/src/erp_connexion.php` (copie identique : `atelier-espace-candidat/app/crm/api/lib/erp_connexion.php`)
- Test: `shared/bin/tests_connexion.php` (SQLite en mémoire)

**Interfaces — Produces:**
- `const ERPC_PORTAILS` (liste ci-dessus), `const ERPC_COOKIE = 'erp_s'`.
- `erpc_schema(PDO $pdo): void` — tables `erp_comptes`, `erp_connexion_codes`, `erp_sessions`, `erp_tickets`,
  `erp_connexion_essais`, `erp_connexion_reglages` (MySQL ou SQLite selon le pilote ; une fois par requête).
- `erpc_telephone(string $t): string` — E.164 ou '' (règle de `tr_telephone_normal`).
- `erpc_compte(PDO $pdo, int $id): ?array` / `erpc_compte_par_tel(PDO $pdo, string $tel): ?array` — `portails` en liste,
  `admin` et `actif` en booléens.
- `erpc_permis(?array $compte, string $portail): bool` (actif ET portail coché).
- `erpc_session_ouvrir(PDO $pdo, int $compteId, int $expire): void` (cookie posé) ; `erpc_session(PDO $pdo): ?array`
  (le compte de `erp_s` + `session_expire`, null si expirée, inconnue ou compte inactif) ; `erpc_sortir(PDO $pdo): void`.
- `erpc_ticket_creer(PDO $pdo, int $compteId, int $sessionExpire): string` ;
  `erpc_ticket_echanger(PDO $pdo, string $ticket): ?array` (`['compte' => …, 'session_expire' => int]`, un seul usage).
- `erpc_reglage(PDO $pdo, string $cle): string`, `erpc_reglage_ecrire(PDO $pdo, string $cle, string $v, string $par)`,
  `erpc_telephone_seule(PDO $pdo): bool`, `erpc_fermeture(PDO $pdo): bool` (un administrateur actif existe).

- [ ] **Step 1: tests** — `telephone` : les trois formes → `+32471234567`, « 12 » → '' ; `session` : ouverte → lue ;
  expirée → null ; compte désactivé → null ; `ticket` : échangé une fois, deuxième échange null, après 61 s null ;
  `permis` : portail non coché → false ; `fermeture` : faux sans admin actif, vrai avec.
- [ ] **Step 2:** `php shared/bin/tests_connexion.php` → échec (fichier absent).
- [ ] **Step 3:** écrire la bibliothèque (heures en PHP, `Y-m-d H:i:s`, SQL portable ; cookie par `setcookie` hors CLI).
- [ ] **Step 4:** tests → « OK — connexion commune ».
- [ ] **Step 5:** commit.

### Task 2: routes de connexion du cockpit

**Files:** Create `shared/src/connexion.php` ; Modify `shared/src/acces.php`, `shared/public/api/index.php` (require) ;
Test `shared/bin/tests_connexion.php` (suite).

**Interfaces — Consumes:** tâche 1. **Produces:**
- `connexionRoute(string $method, string $path): ?array` — appelée par `accesRoute` en tête :
  `POST /acces/telephone {telephone, retour?}`, `POST /acces/code {telephone, code}`, `POST /acces/lien {l}`,
  `GET /acces/aller?vers=<portail>` (302 vers `accesPortails()[…]['url']` + `erp_ticket`, ou vers la connexion).
- `connexionSmsEnvoyer(string $tel, string $texte): bool` — `POST rec_api_url/v1/integration/recrutement/sms-connexion`
  (jeton de service) ; `$GLOBALS['connexion_sms_test']` (callable) le remplace dans les tests.
- `connexionIdentite(): ?array` — `['role' => 'siege', 'source' => 'telephone', 'nom', 'compteId', 'portails', 'admin',
  'shops' => null, 'bo' => null, 'csrf' => null]`.
- `connexionPortailDe(string $path): string` — `/formation/*` formation ; `/commercial/*`, `/prospection/*`,
  `/scouting/demarchage` commercial ; sinon pilotage.
- `acces.php` : `accesIdentite()` lit `connexionIdentite()` d'abord, `authOk()` seulement si `!telephone_seule` ;
  `accesRefus` : identité « telephone » sans le portail de la route → 403 ; mode ouvert + `erpc_fermeture()` : route non
  magasin sans identité siège → 401. `/acces/moi` : `siege` (bool), `compte`, `portails` filtrés (permis), plus le
  portail `commercial` dans `accesPortailsDe` (6e, `/commercial/`). `/acces/sortir` ferme aussi `erp_s`.

- [ ] **Step 1: tests** — envoi pour un numéro inconnu = même réponse, aucun SMS ; 4e envoi en 15 min → freiné (même
  réponse, pas de SMS) ; code juste → session ; 5 faux puis le juste → refusé ; lien posté deux fois → la 2e refusée ;
  `connexionPortailDe` sur les trois familles ; `accesPortailsDe` rend 6 portails (tests_portails mis à jour).
- [ ] **Step 2:** tests → échec. **Step 3:** code. **Step 4:** tests + `tests_portails.php` + `test_chargement.php` +
  `tests_acces_magasin.php` + `tests_noms_globaux.php` → OK. **Step 5:** commit.

### Task 3: pages — connexion par téléphone, choix du portail, garde

**Files:** Modify `shared/public/connexion/connexion.js` (+ `connexion.css` si besoin), `shared/public/assets/js/garde.js`,
`shared/public/assets/js/portails.js` + `formation/public/formation/portails.js` (sigle « C » pour Commercial, liens par
`acces/aller` quand l'adresse est sur un autre hôte), pages `formation` et `commercial` (`data-portail`).

- Volet « Siège » = maquettes 1 à 3 : numéro → « Recevoir mon SMS de connexion » → code (6 cases, « Renvoyer le SMS
  dans 0:42 », « Changer de numéro ») → « Bonjour <prénom>, où allez-vous ? » (portails permis, un seul = on y va ;
  `?retour=` même origine passe avant). `?l=<jeton>` : la page poste le lien au chargement. « Ancien mot de passe du
  siège » reste un lien discret tant que `telephone_seule` = 0. Volet « Magasin » et console : inchangés.
- `garde.js` : page `data-siege="1"` et `!j.siege` → connexion ; `data-portail` (défaut pilotage) hors des portails permis
  → `connexion/?choix=1`.
- [ ] Steps : écrire, `node --check`, Playwright sur MariaDB locale (connexion complète, choix, refus), captures, commit.

### Task 4: matrice des accès `/connexion/comptes/`

**Files:** Create `shared/public/connexion/comptes/index.html`, `comptes.js` ; Modify `shared/src/connexion.php` (routes).

- Routes (administrateur par SMS, ou ancien mot de passe du siège tant que `telephone_seule` = 0) :
  `GET /acces/comptes`, `POST /acces/comptes`, `PUT /acces/comptes/{id}` {nom, telephone, email, portails, admin, actif},
  `POST /acces/comptes/{id}/sms`, `POST /acces/comptes/{id}/sortir`, `PUT /acces/reglages {telephoneSeule}`.
  Dernier administrateur actif protégé (409) ; `telephoneSeule` = 1 refusé tant qu'aucun administrateur ne s'est connecté
  par SMS (409) ; téléphone en double → 409 ; `journalAdd('CEO', 'Sécurité', …)` à chaque changement.
- Écran = maquettes 4 et 5 : onglets Actifs · En attente · Désactivés, recherche, colonnes FIXES (nom, mobile, six cases,
  Administrateur, dernière connexion, état), case enregistrée au clic, fiche latérale, « Retirer les anciennes
  connexions » (interrupteur grisé avec sa raison).
- [ ] Steps : tests des règles (dernier admin, double, interrupteur) dans `tests_connexion.php`, écran, Playwright, commit.

### Task 5: Troop lit la session commune

**Files:** Modify `trooper/src/session.php` (`tr_session_ouvrir`).

- Sans session Troop : `erpc_session(tr_pdo())` permis `agents` → la personne de ce téléphone (créée « consultant »,
  note « créé par la connexion commune ») ; PDG si le téléphone est dans `acces.pdg` ; aucune session ERP (outils ERP
  fermés). Test dans `trooper/tests/acces.php` si le banc le permet, sinon un test PHP isolé.
- [ ] Steps : test, code, tests Troop existants, commit.

### Task 6: CRM — ticket, session, SMS, écran de connexion

**Files (dépôt atelier-espace-candidat):** Create `app/crm/api/lib/erp_connexion.php` (copie) ; Modify
`app/crm/api/index.php`, `app/crm/web/src/LoginGate.tsx`, `App.tsx`, `api.ts`, `Portails.tsx`, `tools/check-traduction.sh`
(compare à `../consultant_bo/shared/src/erp_connexion.php` quand le dépôt voisin est là), `CLAUDE.md`.

- `POST /v1/integration/recrutement/sms-connexion {telephone, texte}` (jeton de service, avant l'authentification) :
  texte commençant par « L'Atelier By : votre code de connexion », `sms_api_send`, sans copie de supervision.
- `GET /connexion-commune` (publique) → `{url}` = page de connexion du cockpit (https, sinon null).
- `POST /erp/ticket {ticket}` : `erpc_ticket_echanger`, portail `recrutement` exigé, compte CRM : `crm_users.erp_compte_id`
  (colonne ajoutée), sinon l'e-mail de la matrice (écrit par un administrateur) d'un compte pas encore relié, sinon créé
  (consultant, mot de passe inutilisable) ; session PHP + `crm_erp`, `crm_erp_expire`. `crm_current_user()` : session
  `crm_erp` expirée, compte inactif ou sans `recrutement` → null. `/login` refusé si `telephone_seule`.
- Écran : « Se connecter avec mon téléphone » (retour = `acces/aller?vers=recrutement`), `?erp_ticket=` échangé au
  chargement puis retiré de l'adresse ; `crm_portails_de` : 6e portail `commercial`, portails filtrés par le compte.
- [ ] Steps : `php -l`, `check-traduction.sh`, `tsc -b`, `vite build`, essai de bout en bout (cockpit + CRM sur MariaDB
  locale, SMSAPI factice), commit, push.

### Task 7: documentation et livraison

- `docs/PORTAILS.md` (règle 4 : connexion commune faite), `shared/CLAUDE.md` / racine (`erp_connexion`, matrice), outil
  `shared/bin/connexion_admin.php <téléphone> "<Nom>"` (premier administrateur, seulement si aucun n'existe).
- [ ] Steps : écrire, relire, commit, push des deux branches (pas de PR, pas de mise en ligne sans Sam).
