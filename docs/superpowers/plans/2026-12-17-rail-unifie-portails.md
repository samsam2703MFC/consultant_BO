# Un même rail pour les sept portails, et des compteurs partout — plan de réalisation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Les sept portails du siège partagent un même rail (logo, liste des portails, recherche, action, groupes, pied
de compte, tiroir sous 1024 px), et chacun compte l'ouverture de ses écrans dans le registre du cockpit, lu par l'écran
« Usage des portails ».

**Architecture:** Un composant vanilla `rail.js` + `rail.css` (modèle : `portails.js`), copié tel quel là où chaque
portail sert ses fichiers, et son équivalent React `Rail.tsx` pour le Marketing et le CRM. Côté serveur, un module
`shared/src/usage_portails.php` (fonctions pures + gestionnaires) étend les routes `/ecrans/vue` et `/ecrans/vues`,
ajoute `/ecrans/rail`, et ouvre le comptage à tout compte du siège ; le Marketing, le CRM et Troop relaient par leur
API.

**Tech Stack:** PHP ≥ 8.1 sans framework (cockpit, CRM, Troop), PHP 8.3 (API Marketing), JavaScript sans compilation,
React + Vite (Marketing, CRM), tests en scripts PHP/Node du dépôt, Playwright (Chromium préinstallé).

**Spec:** `docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md` ; maquettes et référence du dessin :
`docs/maquettes/rail-unifie/` (`apres.html`, servie depuis la racine du dépôt).

## Global Constraints

- On écrit en français : code commenté, messages de commit, interface. Commits atomiques ; fin de message de commit :
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` puis `Claude-Session: https://claude.ai/code/session_01BN39E3J2hK58sWTfrNfEvB`.
- Rail : 246 px partout ; Gotham, graisses 400 et 700 seulement (700 = l'entrée active, rien d'autre) ; une icône par
  entrée ; compteur = chiffre de 11 px en `--accent` (#8D1D2C), jamais de pastille ni de badge ; aucune bande de couleur
  sur un bord ; boutons en rectangles à coins arrondis (jamais pilule ni disque).
- Le haut (logo, liste des portails, recherche, action) et le pied (compte) restent en place ; seuls les groupes défilent.
- Le contenu de chaque rail = l'annexe de la spec (identique à `P` dans `apres.html`).
- Clés d'écran : `<portail>-<écran>`, `[A-Za-z0-9_-]`, 40 caractères au plus ; portails : `marketing`, `recrutement`,
  `formation`, `ouvertures`, `pilotage`, `agents`, `commercial` ; une clé sans préfixe connu = Pilotage.
- Un même écran ne compte qu'une fois tant qu'on n'en sort pas ; la mesure ne bloque, ne retarde ni n'affiche rien.
- Aucune requête SQL hors des gestionnaires du cockpit ; `erp_cles` par son accesseur seul (`php shared/bin/tests_cles_acces.php`).
- Les copies d'un même fichier restent identiques (vérifié par `shared/bin/tests_portails.php`).
- Tests bloquants à garder verts : `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`,
  `php shared/bin/tests_portails.php`, `php shared/bin/tests_connexion_routes.php`, `php shared/bin/tests_connexion.php`,
  `node formation/bin/tests_portail_ouvertures.cjs`, `php trooper/tests/acces.php`, et le build des deux applications
  React (`npm run build` dans `marketing/app` et `recrutement/app/crm/web`).
- Pas de mise en ligne dans ce plan : la dernière tâche prépare les déclencheurs ; la mise en ligne suit la règle de
  `shared/CLAUDE.md` (PR fusionnée dans la branche par défaut, puis avance rapide de la branche de déploiement), sur
  accord de Sam.

## Review Focus

1. Un signet vers un écran devenu onglet (`#/…` de `masterRemu`, `verifRecettes`, `social-ctrl`, `retours`) ouvre cet
   onglet, entrée allumée → tests en tâches 3, 9 et 10.
2. Un compte du siège qui n'a que Formation ou qu'Ouvertures compte sans 403, et une identité de magasin est refusée →
   test en tâche 1.
3. API du cockpit injoignable ou relais en panne : la page s'affiche et navigue normalement, aucune erreur visible →
   tests en tâches 2, 9 et 10.
4. Tiroir sous 1024 px : Échap, le voile ou un choix d'entrée le ferment ; passer au-dessus de 1024 px le ferme ; le
   focus revient au bouton Menu → test Playwright en tâche 11.
5. Une liste de rail déclarée par un vieil onglet n'efface pas les entrées neuves ; une entrée non redéclarée depuis
   7 jours sort de l'écran Usage → test en tâche 1.

---

### Task 1: Le comptage côté cockpit (routes, accès, fusion des rails déclarés)

**Files:**
- Create: `shared/src/usage_portails.php`
- Modify: `shared/src/writes.php` (`wr_ecran_vue`), `shared/src/endpoints.php` (`ep_ecran_vues`),
  `shared/public/api/index.php` (route `POST /ecrans/rail`), `shared/src/connexion.php` (`connexionPortailDe`),
  `shared/src/acces.php` (`accesRefusPortail`), `shared/src/erp_cles.php` (`erpRouteIntegration`), le chargement de
  `usage_portails.php` là où le routeur charge `writes.php`
- Test: `shared/bin/tests_usage_portails.php` (nouveau), `shared/bin/tests_connexion_routes.php`

**Interfaces:**
- Produces (PHP, `shared/src/usage_portails.php`) :
  - `const USAGE_PORTAILS = ['marketing', 'recrutement', 'formation', 'ouvertures', 'pilotage', 'agents', 'commercial'];`
  - `usageCle(string $brute): string` — garde `[A-Za-z0-9_-]`, tronque à 40.
  - `usagePortailDe(string $cle): string` — le préfixe s'il est dans `USAGE_PORTAILS` (sauf `pilotage`, toujours sans
    préfixe), sinon `'pilotage'`.
  - `usageCleAdmise(string $cle, string $mode): bool` — `$mode` `'siege'` : toute clé ; `'service'` : préfixe
    `marketing-` ou `recrutement-` seulement.
  - `usageRailFusionner(array $ancien, array $entrees, string $jour): array` — `$ancien`/retour :
    `['<id>' => ['label'=>string,'groupe'=>string,'ecrans'=>list<string>,'ordre'=>int,'vu'=>'AAAA-MM-JJ']]` ; chaque
    entrée reçue remplace la sienne avec `vu = $jour` ; les autres gardent leur `vu`.
  - `usageRailActif(array $rail, string $jour, int $jours = 7): array` — les entrées dont `vu` ≥ `$jour - $jours + 1`,
    triées par `ordre`.
  - Routes : `POST /ecrans/vue {ecran, qui?}` → `{ok}` (422 `écran attendu`, 403 `clé refusée`) ;
    `POST /ecrans/rail {portail, entrees:[{id, label, groupe, ecrans?}]}` → `{ok, n}` (≤ 200 entrées ; libellés ≤ 80 ;
    422 si portail inconnu) ; `GET /ecrans/vues?jours=N&portail=<clé>` rend en plus `portail`, `rail`
    (= `usageRailActif`), et par écran `personnes` (acteurs distincts) et `dernier` (dernier jour) ; sans `portail`,
    la réponse d'aujourd'hui est inchangée.
  - Réglage : `ceo_app_setting` clé `rail:<portail>` (lu/écrit par `setting()` / l'écriture habituelle des réglages).

- [ ] **Step 1: Écrire les tests purs** dans `shared/bin/tests_usage_portails.php` (même forme que `tests_portails.php` :
  `verifier($nom, $obtenu, $attendu)`, sortie `OK — usage des portails`, code 1 sinon) :
  - `usageCle('formation-accueil')` === `'formation-accueil'` ; `usageCle('a b:c/d')` === `'abcd'` ;
    `strlen(usageCle(str_repeat('x', 60)))` === 40.
  - `usagePortailDe('formation-accueil')` === `'formation'` ; `usagePortailDe('marketing-social-cal')` === `'marketing'` ;
    `usagePortailDe('resultatJour')` === `'pilotage'` ; `usagePortailDe('pilotage-x')` === `'pilotage'` ;
    `usagePortailDe('inconnu-x')` === `'pilotage'`.
  - `usageCleAdmise('formation-accueil', 'siege')` true ; `usageCleAdmise('marketing-dashboard', 'service')` true ;
    `usageCleAdmise('recrutement-parcours', 'service')` true ; `usageCleAdmise('formation-accueil', 'service')` false ;
    `usageCleAdmise('resultatJour', 'service')` false.
  - Fusion : ancien `{a: vu 2026-12-01, b: vu 2026-12-01}`, reçu `[a (label neuf), c]` le `2026-12-17` → `a.label`
    neuf, `a.vu` et `c.vu` = `2026-12-17`, `b.vu` = `2026-12-01`.
  - Actif : avec ce résultat au `2026-12-17`, `array_keys(usageRailActif($r, '2026-12-17'))` === `['a', 'c']` (b vu il y a
    16 jours) ; une entrée `vu` = `2026-12-11` est gardée (7 jours inclus).
- [ ] **Step 2: Lancer** `php shared/bin/tests_usage_portails.php` — attendu : échec (fichier `usage_portails.php` absent).
- [ ] **Step 3: Écrire `shared/src/usage_portails.php`** (les fonctions ci-dessus, sans base) et les gestionnaires :
  `wr_ecran_vue` garde son corps mais calcule la clé par `usageCle`, le mode (`'service'` si aucune identité et
  `erpJetonServiceOk()`, sinon `'siege'`), refuse 403 `clé refusée` si `!usageCleAdmise`, et prend l'acteur du nom de
  l'identité quand sa source est `telephone`, sinon de `qui` ; `wr_ecran_rail` (nouveau, dans `usage_portails.php`)
  lit, fusionne et réécrit `rail:<portail>` ; `ep_ecran_vues` filtre par `usagePortailDe` quand `portail` est donné et
  ajoute `portail`, `rail`, `personnes`, `dernier`.
- [ ] **Step 4: Ouvrir l'accès** : `connexionPortailDe` rend `'commun'` pour `POST`-agnostique `/ecrans/vue` et
  `/ecrans/rail` (chemins exacts) ; `accesRefusPortail` laisse passer `'commun'` pour toute identité du siège ;
  `erpRouteIntegration` accepte `POST /ecrans/vue` et `POST /ecrans/rail` ; `/ecrans/vues` (lecture) reste Pilotage.
- [ ] **Step 5: Tests d'accès** dans `tests_connexion_routes.php` : un compte téléphone avec `portails = ['formation']`
  → `POST /ecrans/vue` passe (pas de 403 `portail`) ; même compte → `GET /ecrans/vues` refusé 403 `portail` ; une
  session de magasin → `POST /ecrans/vue` refusé ; jeton des portails valide sans identité → `POST /ecrans/vue` passe la
  garde. Ajouter `'/ecrans/vue' => 'commun'` et `'/ecrans/vues' => 'pilotage'` aux cas de `connexionPortailDe`.
- [ ] **Step 6: Lancer** `php shared/bin/tests_usage_portails.php && php shared/bin/tests_connexion_routes.php && php shared/bin/tests_noms_globaux.php && php shared/bin/test_chargement.php` — attendu : tout OK.
- [ ] **Step 7: Commit** — `Compteurs des portails : clés préfixées, accès de tout le siège, rails déclarés`.

### Task 2: Le composant de rail (`rail.js`, `rail.css`) et ses copies

**Files:**
- Create: `shared/public/assets/js/rail.js`, `shared/public/assets/css/rail.css`, copies identiques
  `formation/public/formation/rail.js|rail.css`, `trooper/public/trooper/admin/rail.js|rail.css`
- Modify: `shared/bin/tests_portails.php` (les quatre copies)
- Test: `shared/bin/tests_rail.cjs` (nouveau, Node + `vm`, sans dépendance)

**Interfaces:**
- Produces (`window.Rail`, et `module.exports` quand `module` existe, comme `ouvertures.js`) :
  - `Rail.html(def, actif) → string` avec
    `def = { portail, recherche?: string /* HTML fourni */, action?: {label, href?, attrs?}, groupes: [{titre, items:
    [{id, label, ico, href?, attrs?, n?, ext?, ecrans?: string[]}]}], compte?: {nom, role}, version?: string,
    quitter?: {href?, attrs?} }` ; `actif` = id d'entrée ou d'écran (une entrée est active si `id === actif` ou
    `ecrans` le contient). Rend `<nav class="sidebar rail" data-rail="<portail>">` : `.rail__haut` (logo
    `img/logo.png` relatif à la page, `Portails.html(portail)` si `window.Portails`, recherche, action), `.rail__groupes`
    (défile), `.rail__bas` (compte + bouton carré « Se déconnecter » `data-rail="quitter"`, ligne `<Nom> · v<version>`) ;
    entrée active `is-active` + `aria-current="page"` ; `ext` ajoute `target="_blank" rel="noopener"` et l'icône flèche ;
    `n > 0` rend `<span class="sidebar__count">n</span>` ; un `attrs` est posé tel quel (le cockpit y met son `data-h`).
  - `Rail.boutonMenu() → string` : `<button class="rail-menu" data-rail="menu" aria-label="Menu" aria-expanded="false">`.
  - `Rail.ICO` : le jeu d'icônes (tracés d'`ICO` de `templates.js` + ceux de `apres.html`), `Rail.ico(nom) → string`.
  - `Rail.vue(portail, ecran, api, qui?)` : `POST <api>/ecrans/vue {ecran: '<portail>-<ecran>' (ou ecran seul si
    portail === 'pilotage'), qui}` par `fetch(..., {keepalive: true})`, erreurs avalées ; ne renvoie rien si
    `(portail, ecran)` est le même que l'appel précédent.
  - `Rail.declarer(portail, def, api)` : au plus une fois par jour et par portail (`localStorage`
    `rail-declare-<portail>` = date `AAAA-MM-JJ`), `POST <api>/ecrans/rail {portail, entrees}` avec
    `entrees = [{id, label, groupe, ecrans}]` (sans les `ext`) ; erreurs avalées.
  - Tiroir : délégué au document (survit aux re-rendus) — clic sur `[data-rail="menu"]` bascule
    `document.documentElement.classList` `rail-ouvert` ; Échap, clic sur `.rail-voile`, clic sur une entrée du rail, ou
    `resize` au-delà de 1023 px le referment ; à l'ouverture le focus va à l'entrée active, à la fermeture il revient au
    bouton Menu. `Rail.html` rend aussi `<div class="rail-voile" data-rail="voile"></div>`.
- `rail.css` : le `<style>` de `apres.html` renommé (`ru-rail` → `.rail`, `ru-haut` → `.rail__haut`, `ru-milieu` →
  `.rail__groupes`, `ru-bas` → `.rail__bas`, `ru-compte*` → `.rail__compte*`, `ru-quitter` → `.rail__quitter`,
  `ru-version` → `.rail__version`, `ru-ext` → `.rail__ext`, `ru-kbd` → `.rail__kbd`) avec repli des variables
  (`var(--line, #e6e0d8)`, etc.) pour les pages qui n'ont pas `global.css` ; `.rail-menu` caché au-dessus de 1023 px ;
  sous 1024 px `.rail` fixe, `transform: translateX(-100%)`, `html.rail-ouvert .rail` à 0, voile visible.

- [ ] **Step 1: Écrire `shared/bin/tests_rail.cjs`** (charge `rail.js` dans `vm` avec un `window`/`document`/
  `localStorage`/`fetch` factices qui enregistrent les appels) :
  - `html()` d'un def à 2 groupes : contient `data-rail="formation"`, deux `sidebar__group-label`, une seule
    `is-active` et `aria-current="page"` sur l'entrée `actif` ; une entrée dont `ecrans` contient `actif` est active ;
    `n: 3` → `sidebar__count">3<` ; `n: 0` → aucun `sidebar__count` ; `ext: true` → `target="_blank"` ; `attrs:
    'data-h="7"'` repris tel quel ; un label `<b>` échappé en `&lt;b&gt;`.
  - Sans `window.Portails` : pas de `portails` dans le HTML ; avec un `Portails.html` factice : son retour inclus.
  - `vue('formation','accueil','/api')` deux fois → un seul `fetch`, corps `{"ecran":"formation-accueil",…}` ;
    `vue('pilotage','resultatJour',…)` → `ecran` = `resultatJour` ; `fetch` qui rejette → aucune exception.
  - `declarer` deux fois le même jour → un seul `fetch` ; `entrees` sans les `ext`.
- [ ] **Step 2: Lancer** `node shared/bin/tests_rail.cjs` — attendu : échec (`rail.js` absent).
- [ ] **Step 3: Écrire `rail.js` et `rail.css`**, puis les copier tels quels dans `formation/public/formation/` et
  `trooper/public/trooper/admin/`.
- [ ] **Step 4: Étendre `tests_portails.php`** : paires `rail.js` et `rail.css` (formation, troop) « présente » et
  « identiques ».
- [ ] **Step 5: Lancer** `node shared/bin/tests_rail.cjs && php shared/bin/tests_portails.php` — attendu : OK.
- [ ] **Step 6: Commit** — `Le rail commun des portails : composant, dessin, tiroir, comptage`.

### Task 3: Le rail du Pilotage (cockpit)

**Files:**
- Modify: `shared/public/assets/js/app.js` (`navDef`, `GROUPES`, déclaration du rail), `shared/public/assets/js/templates.js`
  (`render` : le `<nav>` par `Rail.html`, `Rail.boutonMenu()` en tête de l'en-tête de page), `shared/public/index.html`
  (charger `assets/css/rail.css` et `assets/js/rail.js` avant `portails.js`)
- Test: `shared/bin/tests_rail_pilotage.cjs` (nouveau)

**Interfaces:**
- Consumes: `Rail.html`, `Rail.boutonMenu`, `Rail.declarer` (tâche 2) ; `vueEcran` du cockpit reste le compteur du
  Pilotage (clés sans préfixe).
- Produces: `GROUPES.master = ['Franchisés Master', '', [['masterZones','Zones & cheptels'], ['masterRemu','Rémunération'],
  ['masterVue','Vue du Master'], ['masterRole','Le rôle du Master']]]` et `GROUPES.completude = ['Complétude ERP', '',
  [['completude','Jauges'], ['catSections','Catégories et sections'], ['verifRecettes','Recettes à corriger'],
  ['paramProduits','Paramétrage produits']]]` (intro de chaque onglet par `intro(id)`, comme les autres groupes).
- `navDef` = l'annexe de la spec, dans cet ordre de groupes : Aujourd'hui, Franchisés, Produits, Contrôle des données,
  Marque, Outils magasin, Administration, Applications. Compteurs gardés : `demandesFranchises`, la somme de `taches`
  (déjà portée par `entree('taches', …)`), `verifRecettes` remonte dans la somme de `entree('completude', …)`,
  `catalogue`, `planogramme`, `promotions`, `mdFormulaires`, `formationsContinues`. Les libellés des Applications perdent
  « ↗ » (la flèche vient d'`ext`). `assistantParametres` et `ext:/commercial/` quittent `navDef` (l'écran
  `assistantParametres` garde son adresse).
- Le rendu passe à `Rail.html` un def construit depuis `c.nav` : `attrs` = le `data-h` du gestionnaire de l'entrée
  (`x.A(n.go)`), `recherche` = le HTML actuel de `.sidebar__search` (inchangé, avec l'indice `<kbd class="rail__kbd">Ctrl K</kbd>`),
  `compte` = `{nom: c.userNom, role: c.userRole}`, `version` = `c.build`, `quitter.attrs` = `x.A(c.logout)` si
  `c.canLogout`. Le compte reste cliquable (`x.A(c.userOpen)`) par `compte.attrs`.
- Le cockpit appelle `Rail.declarer('pilotage', def, API_BASE)` une fois les données prêtes (`S.ready`), avec pour chaque
  entrée à onglets `ecrans` = les écrans de son groupe.

- [ ] **Step 1: Écrire `shared/bin/tests_rail_pilotage.cjs`** : `app.js` est un module ES lié au DOM, donc le test le
  lit en texte et vérifie (expressions régulières sur le bloc `navDef`) : l'ordre des huit titres de
  groupes ci-dessus ; l'absence de `'assistantParametres'` et de `ext:/commercial/` dans `navDef` ; la présence de
  `entree('master'` et `entree('completude'` ; et dans `GROUPES` les clés `master` et `completude` avec leurs quatre
  écrans dans l'ordre ci-dessus.
- [ ] **Step 2: Lancer** `node shared/bin/tests_rail_pilotage.cjs` — attendu : échec.
- [ ] **Step 3: Modifier `navDef`, `GROUPES`, `render`, `index.html`** selon les Interfaces.
- [ ] **Step 4: Lancer** `node shared/bin/tests_rail_pilotage.cjs && php shared/bin/test_chargement.php` — attendu : OK.
- [ ] **Step 5: Vérifier dans le navigateur** (site assemblé en local, API simulée comme pour les maquettes :
  `php shared/bin/assembler_public.php <dossier>` puis un serveur statique et Playwright qui répond aux `/api/`) :
  `#/` → Résultat actif ; `#/` + adresse de `masterRemu` (sa clé dans la table des adresses d'`app.js`) → entrée
  « Franchisés Master » active, onglet Rémunération ouvert ; idem `verifRecettes` → « Complétude ERP » / Recettes ;
  le rail ressemble à `docs/maquettes/rail-unifie/9-pilotage-ecran-apres.png`. Garder la capture dans
  `docs/maquettes/rail-unifie/reel-pilotage.png`.
- [ ] **Step 6: Commit** — `Pilotage : le rail commun, rangé du quotidien au rare`.

### Task 4: L'écran « Usage des portails »

**Files:**
- Modify: `shared/public/assets/js/app.js` (`ucCharge`, `valsUsageConsole`, titre de `usageConsole`, nom de l'onglet
  dans `GROUPES.journal`), `shared/public/assets/js/templates.js` (`tplUsageConsole`)
- Test: `shared/bin/tests_usage_ecran.cjs` (nouveau)

**Interfaces:**
- Consumes: `GET /ecrans/vues?jours=N&portail=<clé>` (tâche 1).
- Produces: `usageLignes(rail, ecrans) → [{groupe, id, label, total, personnes, dernier, onglets: [{ecran, total}]}]`,
  fonction pure exportée par un petit module `shared/public/assets/js/usage-portails.js` (ES module, importé par
  `app.js`) : le total d'une entrée = somme de ses `ecrans` (ou de son `id` s'il n'en a pas) ; les écrans comptés
  qu'aucune entrée ne porte forment un dernier groupe « Hors du rail ». Pour `pilotage`, la clé d'écran est l'id seul ;
  pour les autres, le préfixe `<portail>-` est retiré avant de rapprocher.
- Écran : titre « Usage des portails », onglet « Usage des portails » ; deux sélecteurs (portail parmi les sept,
  période 30 / 90 jours, état `ucPortail` défaut `pilotage`) ; un tableau par groupe du rail : Entrée, Ouvertures,
  Personnes, Dernière ouverture ; les onglets en lignes décalées sous leur entrée ; total 0 → texte en `--faint` ;
  aucune pastille. Pour `pilotage`, le tableau des boutons (vu / cliqué) d'aujourd'hui reste dessous, inchangé.

- [ ] **Step 1: Écrire `tests_usage_ecran.cjs`** : `usageLignes` avec un rail `[{id:'flux', label:'Flux & poubelle',
  groupe:'Contrôle des données', ecrans:['verifFlux','verifFuites']}, {id:'fraisFixes', …, ecrans:[]}]` et des écrans
  `[{ecran:'verifFlux', total:5, personnes:2}, {ecran:'verifFuites', total:1}, {ecran:'diagnostic', total:3}]` →
  `flux.total` 6, deux onglets, `fraisFixes.total` 0, une ligne « Hors du rail » `diagnostic` 3 ; avec `portail`
  `formation` et l'écran `formation-accueil` → rapproché de l'entrée `accueil`.
- [ ] **Step 2: Lancer** `node shared/bin/tests_usage_ecran.cjs` — attendu : échec.
- [ ] **Step 3: Écrire `usage-portails.js`**, brancher `ucCharge(force, jours, portail)` sur la nouvelle lecture et
  réécrire `tplUsageConsole`.
- [ ] **Step 4: Lancer** `node shared/bin/tests_usage_ecran.cjs` — attendu : OK ; vérifier l'écran dans le navigateur
  (API simulée rendant un `rail` et des `ecrans`), capture `docs/maquettes/rail-unifie/reel-usage.png`.
- [ ] **Step 5: Commit** — `Usage des portails : ce qui sert et ce qui dort, portail par portail`.

### Task 5: Formation et l'application de Formation en mode Ouvertures

**Files:**
- Modify: `formation/public/formation/formation.js` (`sidebar()`, `groupesPortail()`), `formation/public/formation/portail.js`
  (`FormationPortail.rail` : groupes de l'annexe ; les 5 liens de catégories de vidéos retirés), l'`index.html` de
  `formation/public/formation/` (charger `rail.css`, `rail.js`), `formation/public/formation/formation.css` (retirer le
  tiroir propre `.fm-burger` / `.fm-veil`, remplacé par celui du rail)
- Test: `node formation/bin/tests_portail_ouvertures.cjs` (inchangé, doit rester vert), `formation/bin/tests_rail_formation.cjs` (nouveau)

**Interfaces:**
- Consumes: `Rail.html`, `Rail.boutonMenu`, `Rail.vue`, `Rail.declarer` (tâche 2).
- `sidebar()` rend `Rail.html(def, S.route.ecran)` ; `def.portail` = `'ouvertures'` en mode ouvertures, sinon
  `'formation'` ; `compte` depuis `window.ACCES` (nom ; rôle « Administrateur · siège » si `admin`, sinon « Siège ») ;
  `quitter.href` = la page de connexion du cockpit suivie de `?sortir=1` (même adresse que celle où `garde.js` renvoie,
  `cockpit(j, 'connexion/')` à partir du champ `cockpit` de `/acces/moi` ; `connexion.js` déconnecte sur `?sortir=1`).
  Ouvertures (tâche 6) et Commercial (tâche 7) prennent la même adresse.
- Comptage : à chaque changement de `S.route.ecran`, `Rail.vue(def.portail, <écran>[-<sous-adresse>], API)` où la clé
  d'écran est `ecran` + `_` + première partie de la sous-adresse s'il y en a (ex. `operationnel_ouverture`) ; la
  déclaration donne ces mêmes ids.

- [ ] **Step 1: Écrire `tests_rail_formation.cjs`** : charge `portail.js` (il exporte `FormationPortail` quand `module`
  existe — l'ajouter s'il ne le fait pas) et vérifie les titres de groupes du mode formation : `['Formation', 'SOP du
  magasin', 'Rédaction', 'Médiathèque', 'Documents']`, 15 entrées, aucune entrée `catalogue/#/videos` de catégorie ;
  et ceux du mode ouvertures égaux aux titres de `ouvertures.js` `MENU`.
- [ ] **Step 2: Lancer** `node formation/bin/tests_rail_formation.cjs` — attendu : échec.
- [ ] **Step 3: Modifier `portail.js`, `formation.js`, la page et le CSS**.
- [ ] **Step 4: Lancer** `node formation/bin/tests_rail_formation.cjs && node formation/bin/tests_portail_ouvertures.cjs && php shared/bin/tests_portails.php` — attendu : OK ; capture navigateur `reel-formation.png`.
- [ ] **Step 5: Commit** — `Formation : le rail commun et ses compteurs`.

### Task 6: La page Ouvertures (`/ouvertures/`)

**Files:**
- Modify: `formation/public/formation/ouvertures.js` (`MENU` : groupe « Examens » sorti de « Formation du franchisé »,
  « Réglages de l'application » dans un groupe « Administration »), `formation/public/suivi-franchise/sf.js`
  (`teteRail`, `rail()`), `formation/public/ouvertures/index.html` (charger `formation/rail.css`, `formation/rail.js` ;
  retirer le lien `CRM — recrutement` de `PAGE.liens`)
- Test: `node formation/bin/tests_portail_ouvertures.cjs` (étendu)

**Interfaces:**
- Consumes: tâche 2 ; `MENU` partagé avec la tâche 5.
- `rail()` rend `Rail.html(def, actif)` ; compteurs `dossiers`, `taches`, `examens`, `renouvellements` en `n` ; compte
  depuis `QUI` (`nom`, `fonction`) ; comptage `Rail.vue('ouvertures', VUE, API_COCKPIT)` où `API_COCKPIT` = l'API du
  cockpit que la garde utilise (`assets/js/garde.js` `data-api`), pas l'API du suivi.

- [ ] **Step 1: Étendre le test** : `MENU` a les titres `['Ouvertures', 'Formation du franchisé', 'Examens',
  'Après l’ouverture', 'Administration']` ; « Formation du franchisé » a 5 entrées, « Examens » 4 ; `portailDeRoute`
  garde ses résultats.
- [ ] **Step 2: Lancer** — attendu : échec.
- [ ] **Step 3: Modifier `MENU`, `sf.js`, la page**.
- [ ] **Step 4: Lancer** `node formation/bin/tests_portail_ouvertures.cjs && php formation/bin/tests_sf_qui.php` — attendu : OK ; capture `reel-ouvertures.png`.
- [ ] **Step 5: Commit** — `Ouvertures : le rail commun et ses compteurs`.

### Task 7: Commercial

**Files:**
- Modify: `commercial/public/commercial/commercial.js` (`RAIL`, `rail()`, en-tête du Tableau de bord, vue Paramètres),
  `commercial/public/commercial/index.html` (charger `../assets/css/rail.css` et `../assets/js/rail.js` par l'alias
  `/commercial/assets/`), `commercial/public/commercial/commercial.css` (retirer les règles du rail et `.count` du rail)
- Test: `commercial/bin/tests_rail_commercial.cjs` (nouveau ; créer `commercial/bin/` s'il n'existe pas)

**Interfaces:**
- `RAIL` exporté sous `window.CommercialRail` (et `module.exports`) : groupes Terrain (semaine, prospection, suivi,
  gains), Bureaux · webshop (tableau, leads, bureaux, offres, accords, echantillons), Administration (modeles,
  reglages), Applications (mobile, `ext`, href `mobile/`) ; action `{label: 'Nouveau bureau', href: '#nouveau'}`.
- Le bloc « Réseau · N magasins » s'affiche en tête de la vue `tableau` ; l'état SMTP (expéditeur, réglé ou non, en
  rouge s'il ne l'est pas) en tête de la vue `reglages`.
- Comptage `Rail.vue('commercial', vue, 'api/cockpit')` à chaque changement de vue.

- [ ] **Step 1: Test** : titres `['Terrain', 'Bureaux · webshop', 'Administration', 'Applications']`, 13 entrées,
  `mobile` marqué `ext`.
- [ ] **Step 2: Lancer** — attendu : échec.
- [ ] **Step 3: Modifier `commercial.js`, la page, le CSS**.
- [ ] **Step 4: Lancer** le test — attendu : OK ; capture `reel-commercial.png` (sans « Retour au cockpit », sans bloc
  Réseau dans le rail, compteurs en chiffres).
- [ ] **Step 5: Commit** — `Commercial : le rail commun et ses compteurs`.

### Task 8: Agents IA (back office de Troop)

**Files:**
- Modify: `trooper/public/trooper/admin/index.html` (retirer la barre `.barre` et le `<nav id="menu">` statique ; un
  `<nav id="menu">` vide rempli par `Rail.html` ; charger `rail.css`, `rail.js`), `trooper/public/trooper/admin/admin.js`
  (`rendre()` : le rail, l'entrée active = `section`, `Rail.vue`, `Rail.declarer`, la déconnexion par le bouton du
  pied), `trooper/public/trooper/admin/admin.css` (retirer `.barre`, `.menu`, `.rail` ; la bande des postes passe sous
  l'en-tête de la page, `top: 0`), `trooper/public/trooper/api/admin.php` (ops `usage_ecran`, `usage_rail`),
  `trooper/src/outils.php` (`tr_cockpit_api` : domaine `'usage'` qui n'admet que `POST /ecrans/vue` et `POST /ecrans/rail`)
- Test: `trooper/tests/usage.php` (nouveau)

**Interfaces:**
- Consumes: tâches 1 et 2.
- `tr_cockpit_api('POST', '/ecrans/vue', [], ['ecran' => 'agents-<section>', 'qui' => <nom de la session>], 'usage', 5)`
  et de même `/ecrans/rail` ; tout autre chemin ou méthode avec `'usage'` → `InvalidArgumentException`. URL : celle du
  domaine `cockpit` (`TROOPER_COCKPIT_CHEMIN` + `/api/cockpit`).
- `admin.php` : `{"op":"usage_ecran","section":"…"}` et `{"op":"usage_rail","entrees":[…]}`, réservés à une session
  ouverte, réponse `{ok: true}` même si le relais échoue (échec journalisé sans donnée personnelle).
- Côté page : `Rail.vue` n'est PAS utilisé tel quel (il poste au cockpit) ; `admin.js` poste à `../api/admin.php` avec
  la même règle « une fois tant qu'on reste ». Le pied : `S.moi.nom` et `S.moi.profil_nom`.

- [ ] **Step 1: Test** `trooper/tests/usage.php` : `tr_cockpit_api('GET', '/ecrans/vue', [], null, 'usage')` lève
  `InvalidArgumentException` ; `'POST', '/stores'` avec `'usage'` lève ; `'POST', '/ecrans/vue'` passe la validation
  (transport remplacé ou appel vers une adresse injoignable rendant un code 0, sans exception).
- [ ] **Step 2: Lancer** `php trooper/tests/usage.php` — attendu : échec.
- [ ] **Step 3: Modifier `outils.php`, `admin.php`, la page, `admin.js`, `admin.css`**.
- [ ] **Step 4: Lancer** `php trooper/tests/usage.php && php trooper/tests/acces.php && php shared/bin/tests_portails.php` — attendu : OK ; capture `reel-agents.png`.
- [ ] **Step 5: Commit** — `Agents IA : le rail commun ; les ouvertures comptées par l'API de Troop`.

### Task 9: Marketing (application React)

**Files:**
- Create: `marketing/app/src/components/Rail.tsx`, `marketing/app/src/styles/rail.css` (copie identique de
  `shared/public/assets/css/rail.css`), `marketing/app/api/src/Controller/UsageController.php`
- Modify: `marketing/app/src/components/Sidebar.tsx` (rend `<Rail>` à partir de `navFor(role)`), `marketing/app/src/lib/navigation.ts`
  (groupe « Paramètres » → « Administration » ; `social-ctrl` et `social-hors` = une entrée « Contrôle des publications »
  à deux onglets ; une icône par entrée), `marketing/app/src/App.tsx` (bouton Menu du tiroir : celui du rail, l'ancien
  `menuOpen` retiré ; comptage au changement de route), `marketing/app/api/routes.php`, `shared/bin/tests_portails.php`
  (copie `rail.css`)
- Test: `marketing/app/api/tests/smoke.php` (cas ajoutés), `npm run build`

**Interfaces:**
- `Rail.tsx` : `export function Rail(props: { def: RailDef; actif: string; onNavigate: (id: string) => void; onQuitter?: () => void })`
  — même markup et mêmes classes que `rail.js` (`RailDef` = le `def` de la tâche 2, en TypeScript) ; le tiroir par un
  état local (`html.rail-ouvert`), mêmes règles de fermeture ; `Portails` (existant) à la place de `Portails.html`.
- API : `POST /api/v1/marketing/usage/ecran {ecran}` et `POST /api/v1/marketing/usage/rail {entrees}`, session exigée ;
  relaient par `CockpitClient::post('/ecrans/vue', ['ecran' => 'marketing-' . $ecran, 'qui' => <label de la session>], 3)`
  et `'/ecrans/rail'` (`portail` = `marketing`) ; réponse `{ok: true}` même si le cockpit ne répond pas.
- Front : `api.compterEcran(route)` et `api.declarerRail(entrees)` (une fois par jour, `localStorage`), erreurs avalées.
- Le menu du franchisé garde son contenu, prend le dessin du rail.

- [ ] **Step 1: Tests** dans `smoke.php` : `POST /api/v1/marketing/usage/ecran` sans session → 401 ; avec session et
  transport `CockpitClient` remplacé → un appel `…/ecrans/vue` avec `ecran` = `marketing-dashboard` ; transport qui
  échoue → 200 `{ok: true}`. Et : la route `social-hors` (signet) allume l'entrée « Contrôle des publications »
  (`menuRoute`).
- [ ] **Step 2: Lancer** les tests de l'API selon `marketing/app/CLAUDE.md` — attendu : échec des nouveaux cas.
- [ ] **Step 3: Écrire `Rail.tsx`, le CSS, le contrôleur, la route ; brancher `Sidebar`, `navigation.ts`, `App.tsx`**.
- [ ] **Step 4: Lancer** les tests de l'API, `npm ci && npm run build` dans `marketing/app`, `php shared/bin/tests_portails.php` — attendu : OK ; capture `reel-marketing.png` (vite + API simulée, comme les maquettes).
- [ ] **Step 5: Commit** — `Marketing : le rail commun et ses compteurs`.

### Task 10: Recrutement (le CRM)

**Files:**
- Create: `recrutement/app/crm/web/src/Rail.tsx` (copie identique de celui du Marketing), `recrutement/app/crm/web/src/rail.css`
  (copie identique), `recrutement/app/crm/api/lib/usage_relais.php`
- Modify: `recrutement/app/crm/web/src/Navigation.tsx` (`NavLaterale` rend `<Rail>` ; favoris, actions rapides,
  « Rafraîchir », repli des groupes et pastille d'initiales retirés ; la barre d'onglets du téléphone `.crm-tabbar`
  reste), `recrutement/app/crm/web/src/App.tsx` (`navGroupes` = annexe : Candidats, Acquisition, Développement, Dossiers,
  Administration ; « Agences » à trois onglets `agences`, `retours`, `biens` ; liens « Portail de formation ↗ » et
  « Suivi franchisé ↗ » retirés ; action « Nouveau candidat » = l'action Candidat d'aujourd'hui ; comptage au
  changement d'écran), `recrutement/app/crm/web/src/styles.css` (règles `.crm-nav*` du rail retirées),
  `recrutement/app/crm/api/index.php` (routes), `shared/bin/tests_portails.php` (copies `Rail.tsx`, `rail.css`)
- Test: `recrutement/app/crm/api/tools/test-usage-relais.php` (nouveau), `npm run build`

**Interfaces:**
- `usage_cockpit(string $chemin, array $corps): int` (code HTTP, 0 si injoignable) : `nl_cockpit_base()` + `$chemin`,
  en-tête `X-Service-Token` (la clé par `lib/cles.php`), 3 s ; `$chemin` ∈ {`/ecrans/vue`, `/ecrans/rail`} sinon
  `InvalidArgumentException`.
- API : `POST /usage/ecran {ecran}` → `usage_cockpit('/ecrans/vue', ['ecran' => 'recrutement-' . $ecran, 'qui' =>
  <nom du consultant>])` ; `POST /usage/rail {entrees}` → `/ecrans/rail` (`portail` = `recrutement`) ; session exigée ;
  `{ok: true}` même en échec.
- `⌘K` / « Aller à » reste au clavier (le raccourci existant).

- [ ] **Step 1: Test** `test-usage-relais.php` : `usage_cockpit('/stores', [])` lève ; `usage_cockpit('/ecrans/vue', …)`
  vers une base injoignable rend 0 sans exception ; et un test front (s'il y a un banc) ou une vérification au build que
  le signet `#/retours` allume « Agences ».
- [ ] **Step 2: Lancer** `php recrutement/app/crm/api/tools/test-usage-relais.php` — attendu : échec.
- [ ] **Step 3: Écrire `usage_relais.php`, les routes ; `Rail.tsx`, le CSS ; brancher `Navigation.tsx`, `App.tsx`**.
- [ ] **Step 4: Lancer** le test, `npm ci && npm run build` dans `recrutement/app/crm/web`, `php shared/bin/tests_portails.php`,
  `php shared/bin/tests_connexion.php` (la copie `erp_connexion.php` n'a pas bougé) — attendu : OK ; capture `reel-recrutement.png`.
- [ ] **Step 5: Commit** — `Recrutement : le rail commun et ses compteurs`.

### Task 11: Vérification d'ensemble, design system, registre, déclencheurs

**Files:**
- Create: `shared/bin/essai_rails.cjs` (Playwright, site assemblé + vite des deux applications, API simulée)
- Modify: `docs/DESIGN_SYSTEM.md` §8 (le rail commun, `rail.js`/`rail.css`, le tiroir sous 1024 px à la place de
  « N'invente pas de tiroir mobile »), `docs/PORTAILS.md` (le rail commun et les compteurs, sous « Les portails vus du
  siège »), `shared/deploy.trigger` (une ligne), `marketing/app/deploy.trigger` (une ligne)

- [ ] **Step 1: Écrire `essai_rails.cjs`** : pour chacun des sept portails, à 1440×900 : le rail fait 246 px, le haut
  et le pied ne bougent pas quand on fait défiler les groupes (positions avant/après `scrollTop`), une seule entrée
  `aria-current`, aucun élément `.count`/`.pastille` dans le rail ; à 900×800 : le rail est caché, clic sur Menu
  l'ouvre, Échap le ferme et le focus est sur Menu, rouvrir puis cliquer le voile le ferme, rouvrir puis élargir à
  1200 px le ferme ; un `/ecrans/vue` (ou le relais du portail) est appelé une fois à l'ouverture d'un écran, pas au
  redessin ; une API qui rend 500 sur `/ecrans/*` ne laisse aucune erreur de page.
- [ ] **Step 2: Lancer** `node shared/bin/essai_rails.cjs` — attendu : `OK — 7 rails`.
- [ ] **Step 3: Écrire la doc et les déclencheurs**, puis lancer toute la liste des tests bloquants (Global Constraints).
- [ ] **Step 4: Commit** — `Le rail commun : essai des sept portails, design system, registre, déclencheurs`.
