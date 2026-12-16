# Suivi franchisé — plan 3 sur 4 : les deux applications Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Déménager TELLES QUELLES l'application du franchisé (rétro-agenda, compétences, examen) et celle des formateurs dans `formation/apps/suivi-franchise/` (consultant_BO), les construire et les servir depuis le cockpit, et préparer au CRM le relais qui fera passer leurs adresses (`/crm/app/`, `/crm/formation/`, `/crm/api/app/*`, `/crm/api/formation-app/*`) au cockpit — sans que rien ne change pour personne avant le plan 4.

**Architecture:** Les sources React du CRM sont recopiées sans réécriture dans un projet Vite du domaine Formation ; le résultat construit est COMMITÉ dans `formation/public/suivi-franchise/` (`app/`, `formation/`, `apps-assets/` ; précédent : `marketing/public/assistant/`), donc servi par l'alias Apache `/suivi-franchise/` déjà en place. Leurs API (`../api/app/*`, `../api/formation-app/*`) répondent aussi à `/suivi-franchise/api/…`, mappées sur les routes publiques déjà portées au plan 1 (`sfRoutePublique`, actives seulement quand `sf.actif` = `'1'`). Au CRM, un relais PHP (`lib/sf_relais.php`), éteint d'office, transmet `/app/*` et `/formation-app/*` à l'API du cockpit en gardant le cookie, l'adresse du client et les fichiers binaires.

**Tech Stack:** React 18.3, Vite 5.4, TypeScript 5.6 (versions du CRM) ; PHP 8.3 (cockpit), PHP 8.4 (CRM) ; Playwright (Chromium installé) pour la recette.

**Spec:** `docs/superpowers/specs/2026-12-12-suivi-franchise-design.md` (§ « Les applications », « La bascule », « Laissé au builder »). Plans faits : `2026-12-12-suivi-franchise-1-serveur.md` (routes publiques `app_route` / `formation_app_route` portées, clés VAPID et `cdn_cle` recopiées), `2026-12-12-suivi-franchise-2-ecrans.md`.

## Décisions de ce plan (laissées au builder par la spec)

- **Construction** : fichiers construits COMMITÉS (pas de Node dans `deploy.yml`) ; `formation/apps/suivi-franchise/construire.sh` reconstruit, `verifier.sh` refuse un commit dont le construit ne correspond pas aux sources.
- **Servir les adresses du CRM** : par un **relais PHP dans l'API du CRM** (la spec : « sinon par un relais PHP minimal »), pas par des alias Apache sur le domaine du CRM — la configuration Apache du serveur n'a pas pu être relue (sonde refusée le 12/12) et un alias mal placé casserait tout le CRM. Le relais vit dans le dépôt du CRM, testé sans serveur.
- **Ce plan ne bascule rien** : le relais est éteint (`sf_apps_cockpit` absent ou ≠ `'1'`), le CRM continue de construire et servir ses propres applications. Le plan 4 allume `sf.actif` PUIS `sf_apps_cockpit`, retire les applications du build du CRM et sert `/crm/app/`, `/crm/formation/` et `/crm/apps-assets/` depuis les fichiers du cockpit (voir « Hors de ce plan »). La recette avec un vrai téléphone installé se fait à cette bascule.

## Global Constraints

- Applications TELLES QUELLES : mêmes écrans, mêmes textes FR / NL / EN, même `const API = '../api'`, mêmes clés `localStorage`, mêmes noms de cookie (`cdn_app`) et d'en-tête (`X-App-Token`), mêmes `manifest.webmanifest` et `sw.js` (scope `./`). Seuls changent : les chemins d'import internes si l'arborescence l'exige, et le dossier des fichiers construits (`apps-assets/` au lieu de `assets/`, déjà pris par la garde du cockpit sous `/suivi-franchise/assets/`).
- Versions figées, celles du CRM (`app/crm/web/package.json`) : `react` / `react-dom` `^18.3.1`, `vite` `^5.4.11`, `@vitejs/plugin-react` `^4.3.4`, `typescript` `^5.6.3`, `@types/react` `^18.3.12`, `@types/react-dom` `^18.3.1` ; `package-lock.json` commité ; `node_modules/` et `dist/` ignorés par git.
- Cockpit : code serveur dans `namespace SuiviFranchise;` ou fonctions globales préfixées `sf` (`php shared/bin/tests_noms_globaux.php`) ; aucune table `crm_` lue hors de `reprise.php` (`php formation/bin/sf_port_verifier.php`) ; clés seulement par `shared/src/erp_cles.php`.
- Routes publiques des applications : rien ne répond tant que `sf.actif` ≠ `'1'` (règle de `sfRoutePublique`) ; depuis la revue finale, cette réponse est un 503 `{"error":"suivi_franchise_eteint"}` (jamais 401, que l'application prend pour une session finie), par les deux adresses (`/suivi-franchise/api/…` et `/api/cockpit/formation/suivi-franchise/…`). Les attentes « 404 éteint » des Tasks 2 et 4 ci-dessous sont devenues 503.
- CRM : relais éteint d'office ; éteint, AUCUN comportement du CRM ne change (mêmes routes, mêmes réponses) ; jamais de donnée personnelle dans un journal du relais (chemin et code seulement).
- Tests cockpit : `SF_TEST_DSN='mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=sf_test' SF_TEST_USER=sf SF_TEST_PASS=sf php formation/bin/tests_suivi_franchise.php` ; aussi `php shared/bin/tests.php`, `test_chargement.php`, `tests_noms_globaux.php`, `tests_cles_acces.php`, `php formation/bin/sf_port_verifier.php`, `bash -n shared/bin/deploy.sh`.
- Commits : cockpit sur `claude/suivi-franchise` (consultant_BO), CRM sur `claude/wonderful-wright-g4wx2r` (atelier-espace-candidat) ; fin de message `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` + `Claude-Session: https://claude.ai/code/session_01BN39E5RVDhHt4DRHvTLMkV` ; aucun nom de modèle dans le code ni les commits. Aucune mise en ligne dans ce plan.

## Review Focus

- **Session d'une application installée** : après la bascule, le téléphone envoie son cookie `cdn_app` (chemin `/crm/api/app/`) au CRM ; le relais doit le transmettre, et réécrire le `Set-Cookie` du cockpit au chemin du CRM — jamais celui du cockpit, sinon le franchisé retape son PIN. Test : Task 5 (`sf_relais_cookie`).
- **Limite des essais de PIN derrière le relais** : vu du cockpit, tout arrive de 127.0.0.1 ; sans l'adresse du client, cinq erreurs d'une seule personne bloqueraient tout le monde. Test : Task 3.
- **Adresse de client forgée** : un `X-Forwarded-For` envoyé directement au cockpit par n'importe qui ne doit jamais contourner la limite. Test : Task 3.
- **Fichiers binaires** : annexes PDF (`/app/pieces/…`), photos (envoi et lecture), rapport et attestation PDF passent à l'octet près, avec leur `Content-Type` et `Content-Disposition`. Test : Task 5 (faux cockpit, empreintes) et Task 4 (photo envoyée dans l'application des formateurs).
- **Cockpit muet** : le relais répond 502 JSON en moins de 20 s, jamais une page blanche ni une attente infinie. Test : Task 5.

## Hors de ce plan (plan 4, à noter au registre)

- Ordre d'allumage : `sf.actif` = '1' (cockpit) D'ABORD, puis `sf_apps_cockpit` = '1' (CRM) ; retour en arrière dans l'ordre inverse (`sf_apps_cockpit` puis `sf.actif`) — le cockpit répond 503 éteint (jamais 401), mais un relais allumé devant un module éteint laisse chaque franchisé sans application.
- À l'allumage du relais, les passes quotidiennes du CRM (`cdn_passe`, `gd_passe`) s'arrêtent d'elles-mêmes (`sf_passes_au_cockpit`, fait) : vérifier le premier jour que les rappels J-7 / J-1 / matin, les retards et les renouvellements partent UNE fois, du cockpit seulement.
- Servir `/crm/app/`, `/crm/formation/` et `/crm/apps-assets/` depuis les fichiers du cockpit ; le build du CRM vide `public/` (`outDir: '../public'`, `emptyOutDir: true`) et le déploiement le recopie : une copie dans `public/` est effacée au déploiement suivant — copier APRÈS le build dans `deploy.yml`, ou un lecteur PHP de `/var/www/consulant_bo/formation/public/suivi-franchise/…` (vérifier `open_basedir` et les droits du pool PHP du CRM).
- À l'adresse du CRM, `index.html` et `sw.js` des deux applications en `Cache-Control: no-cache, no-store, must-revalidate` (le `LocationMatch` du cockpit ne couvre que `/suivi-franchise/…` ; un lecteur PHP les pose lui-même), les fichiers hachés d'`apps-assets/` en `immutable`, un `apps-assets/…` absent = 404, jamais `index.html`.
- Retirer `app` et `formation` des entrées Vite du CRM.
- Poser `sf.crm_public_url` au cockpit (sinon `cdn_app_url()` / `cdn_lien_direct()` rendent des liens relatifs `/app/#pin=` et le QR des guides générés ensuite ne s'ouvre pas).
- En production, vérifier en lecture seule que le CRM voit `HTTPS=on` et le vrai client dans `REMOTE_ADDR`, donc qu'aucun proxy n'est devant lui (sinon tous les téléphones partagent une limite d'essais de PIN et `cdn_app` perd `Secure`) ; `X-Forwarded-Proto` d'un client reste ignoré.
- Sur le serveur : `apache2ctl -t`, puis `curl` de `/suivi-franchise/api/app/projet`, `/suivi-franchise/api/formation-app/vue?t=x` (et, une fois servies, `/crm/app/`, `/crm/formation/`, `/crm/apps-assets/<absent>`) : codes et en-têtes attendus.
- Sonde en lecture seule de la vraie cible du relais (outil CLI par SSH, ex. `app/crm/api/tools/diag-sf-relais.php`) : `pil_api_url` doit être https par NOM (ou http par IP ; https par IP = 502 permanent, http redirigé vers https = 301/302 nu au téléphone) ; `GET /formation/suivi-franchise/app/projet` sans session par `sf_relais_requete` + jeton = 401 `{"error":"acces"}` de l'application (pas `auth`, ni 3xx, 502, 503) ; un appel à une route d'intégration confirme que le cockpit accepte le jeton. Aucune donnée personnelle.
- Limites PHP du pool du cockpit au moins égales à celles du CRM : `post_max_size` / `upload_max_filesize` (photos envoyées en JSON) et `max_execution_time` ≥ le délai du relais (versions de PHP différentes, pools différents).
- Délai du relais (constat M5) : 20 s pour tout ; passer à 45–60 s pour `/app/projet` (passe et traduction possibles), `/formation-app/rapport`, `/formation-app/attestation` (PDF), sous le `max_execution_time` du CRM.
- Relais (constats M4, M6, M8) : transmettre `X-Content-Type-Options: nosniff` des fichiers ; `session_write_close()` en tête de `sf_relais()` une fois le relais retenu ; garde `PHP_SAPI === 'cli'` dans `tools/test-sf-relais.php`, méthodes permises en liste, pas de `Content-Length` sur HEAD.
- Recette avec un vrai téléphone installé (PIN gardé, notification reçue, QR d'un guide signé qui s'ouvre), y compris l'application des formateurs (service worker, rechargement) et Examen / Compétences au-delà de leur affichage (constat M13).
- Retirer `src/app/*`, `src/formation/*` et leurs routes PHP du CRM une fois la bascule vérifiée.

---

### Task 1: Le projet des applications et son construit

**Files:**
- Create: `formation/apps/suivi-franchise/` — `package.json`, `package-lock.json`, `tsconfig.json`, `vite.config.ts`, `app/index.html`, `formation/index.html`, `src/app/{AppOuverture.tsx,Examen.tsx,app.css,main.tsx,textes.ts}`, `src/formation/{AppFormation.tsx,formation.css,main.tsx}`, `src/fonts/` (les seules polices citées par `app.css` / `formation.css`), `public/app/{manifest.webmanifest,sw.js}`, `public/formation/{manifest.webmanifest,sw.js}`, `construire.sh`, `verifier.sh`, `.gitignore` (`node_modules/`, `dist/`), `LISEZMOI.md` (d'où viennent les sources, comment reconstruire)
- Create (construit, commité): `formation/public/suivi-franchise/app/`, `formation/public/suivi-franchise/formation/`, `formation/public/suivi-franchise/apps-assets/`
- Create: `formation/public/suivi-franchise/img/{icone-192.png,icone-512.png,icone-512-maskable.png,apple-touch-icon.png}` (copies de `app/crm/web/public/img/`)
- Modify: `.github/workflows/deploy.yml` (exclure `formation/public/suivi-franchise/apps-assets/*` du `node --check`), `shared/bin/deploy.sh` (même exclusion s'il vérifie les JS)

**Interfaces:**
- Consumes: les sources du CRM, `atelier-espace-candidat/app/crm/web/src/app/*`, `src/formation/*`, `public/app/*`, `public/formation/*`, `public/img/*` (lues dans `/home/user/atelier-espace-candidat`).
- Produces: `formation/public/suivi-franchise/app/index.html` (charge `../apps-assets/app-<hash>.js`, manifeste `../app/manifest.webmanifest`), `…/formation/index.html` (idem `formation-<hash>.js`) ; `construire.sh` (sans argument : `npm ci` si besoin, `vite build` dans `dist/`, puis remplace `app/`, `formation/`, `apps-assets/` de `formation/public/suivi-franchise/` par ceux de `dist/`) ; `verifier.sh` (construit dans un dossier temporaire et `diff -r` avec le commité ; code de sortie ≠ 0 et la liste des écarts sinon).

- [ ] **Step 1: Recopier les sources** — à l'octet près (`cmp`), sauf les commentaires d'en-tête qui nomment un fichier du CRM (« Serveur : app/crm/api/lib/countdown.php ») : remplacés par le fichier porté (`formation/src/suivi_franchise/countdown.php`, `formation.php`, `examens.php`). Aucun autre changement de code.
- [ ] **Step 2: `vite.config.ts`** — `base: './'`, deux entrées (`app/index.html`, `formation/index.html`), `build.outDir: 'dist'`, `build.assetsDir: 'apps-assets'`, `emptyOutDir: true` ; pas de `define` d'horodatage (le construit doit être reproductible).
- [ ] **Step 3: Construire puis vérifier**

Run: `cd formation/apps/suivi-franchise && npm ci && npx tsc -b && ./construire.sh && ./verifier.sh`
Expected: `tsc` sans erreur ; `verifier.sh` affiche « construit conforme aux sources » et sort à 0. Puis `grep -o 'src="[^"]*"\|href="[^"]*manifest[^"]*"' ../../public/suivi-franchise/app/index.html` montre `../apps-assets/app-…js` et `../app/manifest.webmanifest`.

- [ ] **Step 4: Contre-épreuve de `verifier.sh`** — changer un texte dans `src/app/textes.ts` sans reconstruire : `./verifier.sh` doit sortir ≠ 0 en nommant le fichier construit qui diffère ; annuler le changement.
- [ ] **Step 5: Garde-fous du cockpit**

Run: `bash -n shared/bin/deploy.sh && php shared/bin/tests.php | tail -1 && for f in $(find */public -name '*.js' -not -path 'marketing/public/assistant/*' -not -path 'panel/public/tablette/*' -not -path 'formation/public/suivi-franchise/apps-assets/*'); do node --check "$f" || echo "KO $f"; done`
Expected: aucune ligne `KO` (les `sw.js` des applications sont vérifiés) ; tests partagés verts.

- [ ] **Step 6: Commit** (`formation/apps/suivi-franchise`, le construit, les icônes, `deploy.yml`, `deploy.sh`).

### Task 2: Les adresses des API des applications dans le cockpit

**Files:**
- Modify: `shared/public/api/index.php` (dérivation de `$path`), `shared/public/router.php`, `shared/bin/deploy.sh` (bloc Apache), `formation/CLAUDE.md`
- Test: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Consumes: `sfRoutePublique(string $method, string $path): ?array` (plan 1).
- Produces: les URI `/suivi-franchise/api/app/<reste>` et `/suivi-franchise/api/formation-app/<reste>` servies par `shared/public/api/index.php` avec `$path` = `/formation/suivi-franchise/app/<reste>` (resp. `/formation-app/<reste>`) ; Apache : `AliasMatch ^/suivi-franchise/api/(app|formation-app)(/.*)?$ ${TARGET_DIR}/public/api/index.php` placé AVANT `Alias /suivi-franchise/` ; `index.html` et `sw.js` sous `/suivi-franchise/(app|formation)/` servis avec `Cache-Control: no-cache, no-store, must-revalidate` (bloc `<LocationMatch>` + `mod_headers`, comme le `.htaccess` du CRM).

- [ ] **Step 1: Écrire les tests** — par un sous-processus `php -S` sur `shared/public/router.php` (comme les tests de routeur déjà présents) ; assistants du fichier de tests : `$code(string $methode, string $uri): int` et `$setCookie(string $methode, string $uri, array $corps): string` (l'en-tête `Set-Cookie` rendu, '' sinon) ; `$pinBanc` = le PIN d'un dossier semé par le test :

```php
// sf.actif = '0'
ok('app éteinte : /suivi-franchise/api/app/projet → 404', $code('GET', '/suivi-franchise/api/app/projet') === 404);
// sf.actif = '1', migration faite, sans session
ok('app sans session : 401', $code('GET', '/suivi-franchise/api/app/projet') === 401);
ok('formation-app sans jeton : 4xx JSON', in_array($code('GET', '/suivi-franchise/api/formation-app/vue?t=x'), [400, 401, 403, 404], true));
ok('connexion par PIN : cookie au chemin des applications',
   str_contains($setCookie('POST', '/suivi-franchise/api/app/connexion', ['pin' => $pinBanc]), 'path=/suivi-franchise/api/app/'));
ok('une autre adresse sous /suivi-franchise/api/ reste 404', $code('GET', '/suivi-franchise/api/autre') === 404);
```

- [ ] **Step 2: Lancer, voir échouer** — Run: la commande des tests serveur. Expected: les nouvelles lignes `KO`.
- [ ] **Step 3: Mapper le chemin** dans `index.php` (juste après la dérivation `api/cockpit`) et dans `router.php` ; bloc Apache dans `deploy.sh`.
- [ ] **Step 4: Lancer, voir passer** — tous les tests serveur et `bash -n shared/bin/deploy.sh` verts.
- [ ] **Step 5: Documenter** dans `formation/CLAUDE.md` (section Suivi franchisé) : où vivent les applications, comment reconstruire, les deux adresses (cockpit direct, CRM par relais au plan 4).
- [ ] **Step 6: Commit.**

### Task 3: L'adresse du client derrière le relais du CRM

**Files:**
- Modify: `formation/src/suivi_franchise/socle.php`, `formation/src/suivi_franchise/countdown.php` (l. ~941, `$_SERVER['REMOTE_ADDR']`), tout autre `REMOTE_ADDR` du code porté (`grep -rn REMOTE_ADDR formation/src/suivi_franchise`)
- Test: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Consumes: `erpJetonServiceOk(): bool` (`shared/src/erp_cles.php`, en-tête `X-Service-Token`).
- Produces: `SuiviFranchise\sf_ip_client(): string` — `REMOTE_ADDR`, SAUF si `REMOTE_ADDR` ∈ {`127.0.0.1`, `::1`} ET `erpJetonServiceOk()` : alors la PREMIÈRE adresse de `X-Forwarded-For` si c'est une IP valide (`filter_var(…, FILTER_VALIDATE_IP)`), sinon `REMOTE_ADDR`. Même règle pour le protocole : `X-Forwarded-Proto` n'est cru qu'aux mêmes conditions (les deux calculs `$https` de `countdown.php` et `etapes.php` passent par `SuiviFranchise\sf_https(): bool`).

- [ ] **Step 1: Écrire les tests**

```php
ok('IP directe', sf_ip_avec(['REMOTE_ADDR' => '203.0.113.5']) === '203.0.113.5');
ok('XFF forgé depuis Internet ignoré', sf_ip_avec(['REMOTE_ADDR' => '203.0.113.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9']) === '203.0.113.5');
ok('XFF en boucle locale sans jeton ignoré', sf_ip_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9']) === '127.0.0.1');
ok('XFF du relais (boucle locale + jeton) retenu', sf_ip_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9, 10.0.0.1', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === '198.51.100.9');
ok('XFF illisible : REMOTE_ADDR', sf_ip_avec(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'n-importe', 'HTTP_X_SERVICE_TOKEN' => $jeton]) === '127.0.0.1');
// Limite des PIN : 5 erreurs de 198.51.100.9 via le relais ne bloquent pas 198.51.100.10 via le relais
```

(`sf_ip_avec(array $server): string` = petit assistant du fichier de tests qui pose `$_SERVER`, appelle `sf_ip_client()`, restaure.)

- [ ] **Step 2: Lancer, voir échouer.**
- [ ] **Step 3: Implémenter** `sf_ip_client()` et `sf_https()` dans `socle.php` ; remplacer chaque lecture directe dans le code porté.
- [ ] **Step 4: Lancer, voir passer** — tests serveur, `sf_port_verifier.php`, `tests_noms_globaux.php` verts ; `grep -rn "REMOTE_ADDR\|X_FORWARDED" formation/src/suivi_franchise` ne montre plus que `socle.php`.
- [ ] **Step 5: Commit.**

### Task 4: Recette des deux applications contre le cockpit (banc)

**Files:**
- Modify: `formation/tools/suivi_franchise/banc.php` (imprimer, en plus de l'URL de la page : le PIN du dossier « Hugo Essai », l'adresse `…/suivi-franchise/app/#pin=<PIN>`, le lien `#f=<jeton>` d'un formateur et `#c=<jeton>` d'un candidat ; `--actif=1` déjà disponible)
- Create: `formation/tools/suivi_franchise/captures_apps.cjs`
- Create: `formation/docs/maquettes/suivi-franchise/captures/apps-*.png`

**Interfaces:**
- Consumes: Tasks 1 et 2 ; le banc (`sf_banc`, routeur de développement `shared/public/router.php`).
- Produces: `node formation/tools/suivi_franchise/captures_apps.cjs <base>` — sort à 0 quand tout passe, ≠ 0 et la liste des fautes sinon.

- [ ] **Step 1: Écrire la recette** (Playwright, appareil « iPhone 13 », locale `fr-BE`), qui échoue au moindre écart :
  - `…/app/manifest.webmanifest` et `…/formation/manifest.webmanifest` : 200, JSON, `scope` `./` ; `…/app/sw.js` : 200, JavaScript ; une adresse `apps-assets/…` absente : 404 (pas `index.html`).
  - Application du franchisé : `#pin=<PIN>` → connecté sans taper, `#pin=` retiré de l'adresse, frise du rétro-agenda visible ; onglets Frise · Agenda · Documents ; onglet Compétences (blocs par phase) ; Examen ; Paramètres puis « ‹ Retour » ; une annexe s'ouvre (200, `application/pdf`) ; service worker enregistré (`navigator.serviceWorker.getRegistration()` non nul) ; rechargement de la page = toujours connecté (cookie ou `X-App-Token`) ; « Se déconnecter » → écran du PIN ; un PIN faux → message d'erreur, pas d'écran vide.
  - Application des formateurs : `#f=<jeton>` → ses candidats et ses blocs ; ouvrir un bloc, tout cocher Réussi, une photo (fichier JPEG de test), deux signatures tracées à la souris, « Valider le bloc » → « ✓ » ; la photo se relit (200, `image/jpeg`) ; `#c=<jeton>` → vue du candidat, « Mon rapport de formation (PDF) » = 200 `application/pdf`.
  - Aucune erreur console, aucune requête 5xx.
  - Captures : `apps-pin.png`, `apps-frise.png`, `apps-competences.png`, `apps-examen.png`, `apps-parametres.png`, `apps-formateur-bloc.png`, `apps-candidat.png`.
- [ ] **Step 2: Lancer contre le banc éteint** (`banc.php --actif=0`) — Expected: échec explicite « applications éteintes (404) », pas de capture écrite.
- [ ] **Step 3: Lancer contre le banc allumé** (`banc.php --actif=1`) — Expected: sortie 0 ; regarder chaque PNG (écrans identiques à ceux du CRM d'aujourd'hui : mêmes textes, même charte crème).
- [ ] **Step 4: Remettre le banc** (`banc.php --vider`), puis commit (`banc.php`, `captures_apps.cjs`, PNG).

### Task 5: Le relais du CRM (éteint d'office)

**Files (dépôt `atelier-espace-candidat`, branche `claude/wonderful-wright-g4wx2r`):**
- Create: `app/crm/api/lib/sf_relais.php`
- Create: `app/crm/api/tools/test-sf-relais.php`, `app/crm/api/tools/fixtures/faux-cockpit-sf.php`, `app/crm/api/tools/fixtures/crm-relais-entree.php`
- Modify: `app/crm/api/index.php` (un appel AVANT les routes publiques `/app/*` et `/formation-app/*` existantes, avant l'authentification), `CLAUDE.md` (section « Suivi franchisé : routes d'intégration »)

**Interfaces:**
- Consumes: `setting(string)`, `nl_cockpit_base(): string` (`lib/newsletters.php`), `cles_jeton_service(): string` (`lib/cles.php`).
- Produces:
  - `sf_relais_actif(): bool` — `setting('sf_apps_cockpit') === '1'`.
  - `sf_relais_cookie(string $setCookie, string $chemin, bool $https): string` — remplace l'attribut `Path=` par `$chemin`, pose ou retire `Secure` selon `$https`, garde le reste.
  - `sf_relais_requete(string $method, string $url, array $entetes, string $corps, int $delai = 20): array` → `['code' => int, 'entetes' => array<string, list<string>>, 'corps' => string, 'erreur' => ?string]`, cURL, sans suivre les redirections.
  - `sf_relais(string $method, string $path): bool` — `false` si éteint ou si `$path` ne commence ni par `/app/` ni par `/formation-app/` ; sinon transmet à `nl_cockpit_base() . '/formation/suivi-franchise' . $path . (requête d'origine)`, en repli par 127.0.0.1 avec l'en-tête `Host` d'origine (la règle de `nl_http_get`). En-têtes transmis : `Content-Type`, `Cookie` (seulement `cdn_app`), `X-App-Token`, `X-Forwarded-For` (`REMOTE_ADDR` du CRM), `X-Forwarded-Proto`, `X-Service-Token` (`cles_jeton_service()`) ; corps brut (`php://input`). Réponse rendue : code, `Content-Type`, `Content-Disposition`, `Cache-Control`, chaque `Set-Cookie` passé par `sf_relais_cookie` (chemin = `<chemin de l'API du CRM>/app/`, tiré de `REQUEST_URI` comme le fait aujourd'hui `app_route` du CRM), corps tel quel. Cockpit injoignable : 502 `{"error":"suivi_franchise_injoignable"}`. Journal : `crm sf-relais: <méthode> <chemin sans requête> → <code>`.

- [ ] **Step 1: Écrire les tests** (`php app/crm/api/tools/test-sf-relais.php` : charge `lib/sf_relais.php` seul avec un `setting()` de test, lance `php -S 127.0.0.1:<port libre> fixtures/faux-cockpit-sf.php`, qui rend ce qu'il reçoit (méthode, chemin, en-têtes, empreinte du corps) et, sur des chemins réservés, un PDF de 300 Ko, un JPEG, un `Set-Cookie: cdn_app=x; path=/suivi-franchise/api/app/; HttpOnly`, une attente de 30 s) :

```php
ok('éteint : rien n’est relayé', sf_relais('GET', '/app/projet') === false);           // sf_apps_cockpit absent
ok('autre chemin : rien', sf_relais('GET', '/candidates') === false);                    // allumé
ok('cookie au chemin du CRM', sf_relais_cookie('cdn_app=x; path=/suivi-franchise/api/app/; HttpOnly', '/crm/api/app/', true)
   === 'cdn_app=x; path=/crm/api/app/; HttpOnly; Secure');
ok('Secure retiré en http', !str_contains(sf_relais_cookie('cdn_app=x; Path=/a/; Secure', '/crm/api/app/', false), 'Secure'));
$r = sf_relais_requete('POST', "$base/formation/suivi-franchise/app/connexion", ['Content-Type: application/json', 'Cookie: cdn_app=abc'], '{"pin":"123456"}');
ok('méthode, chemin, corps et cookie transmis', $r['code'] === 200 && echo_de($r)['methode'] === 'POST' && echo_de($r)['cookie'] === 'cdn_app=abc');
$p = sf_relais_requete('GET', "$base/formation/suivi-franchise/app/pieces/7?k=a&e=b", [], '');
ok('PDF à l’octet près', hash('sha256', $p['corps']) === $empreintePdf && $p['entetes']['content-type'][0] === 'application/pdf');
$t = microtime(true); $m = sf_relais_requete('GET', "$base/lent", [], '', 2);
ok('cockpit muet : erreur en moins de 3 s', $m['erreur'] !== null && microtime(true) - $t < 3);
```

Plus un test de bout en bout de `sf_relais()` : un second `php -S` sert `tools/fixtures/crm-relais-entree.php` (charge `lib/sf_relais.php`, un `setting()` qui rend `'1'` pour `sf_apps_cockpit`, un `nl_cockpit_base()` qui rend l'adresse du faux cockpit, puis `sf_relais($method, $path) || http_response_code(404)`) et on l'interroge en HTTP : `POST /crm/api/app/connexion` rend un `Set-Cookie` au chemin `/crm/api/app/` ; le PDF arrive à l'octet près ; faux cockpit arrêté ⇒ 502 `{"error":"suivi_franchise_injoignable"}`.

- [ ] **Step 2: Lancer, voir échouer.**
- [ ] **Step 3: Implémenter** `lib/sf_relais.php` ; dans `index.php`, `require_once` puis `if (sf_relais($method, $path)) exit;` juste avant les routes `/app/*` et `/formation-app/*` actuelles.
- [ ] **Step 4: Lancer, voir passer** ; `php -l` de chaque fichier PHP de `app/crm/api` et `tools/check-traduction.sh` verts ; avec `sf_apps_cockpit` absent, `GET /app/projet` du CRM répond exactement comme avant (même code, même corps — essai sur l'API du CRM lancée localement si sa base de test est disponible, sinon par lecture : l'appel rend `false` avant toute autre chose).
- [ ] **Step 5: Documenter** dans `CLAUDE.md` du CRM : le relais, son réglage `sf_apps_cockpit` (éteint ; allumé au plan 4 avec `sf.actif`), ce qu'il transmet, le 502.
- [ ] **Step 6: Commit** sur `claude/wonderful-wright-g4wx2r`.
